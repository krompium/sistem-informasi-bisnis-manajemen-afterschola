<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\TaskCategory;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\EnrollmentDecision;
use App\Models\Lead;
use App\Models\LearningModule;
use App\Models\ModuleSubmission;
use App\Models\Project;
use App\Models\Student;
use App\Models\StudentPortalToken;
use App\Models\Task;
use App\Models\Team;
use App\Models\TrainerAssignment;
use App\Models\TrialEvaluation;
use App\Models\TrialSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class FinalClosureVerificationTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_student_resubmit_notifies_trainer_complete_revokes_pin_transfer_keeps_quota_and_archive_blocked(): void
    {
        $branch = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(600000);
        $program->update(['jenjang' => 'SD', 'sessions_quota' => 8]);
        $lvl1 = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $lvl2 = $program->levels()->create(['name' => 'Explorer', 'sort_order' => 2]);

        $coord = $this->makeUser('management', ['manage classes']);
        $coord->update(['branch_scope' => 'all']);
        $trainer = $this->makeUser('trainer');
        $trainer->branches()->sync([$branch->id]);
        $parent = $this->makeUser('parent');

        $cg1 = ClassGroup::create(['branch_id' => $branch->id, 'program_id' => $program->id, 'level_id' => $lvl1->id, 'name' => 'SD Beg', 'capacity' => 8, 'is_active' => true]);
        $cg2 = ClassGroup::create(['branch_id' => $branch->id, 'program_id' => $program->id, 'level_id' => $lvl2->id, 'name' => 'SD Exp', 'capacity' => 8, 'is_active' => true]);
        TrainerAssignment::create(['class_group_id' => $cg1->id, 'trainer_id' => $trainer->id, 'role' => 'utama']);

        $student = Student::create(['name' => 'Alya', 'branch_id' => $branch->id, 'parent_id' => $parent->id, 'pin_enabled' => true]);
        $enrollment = Enrollment::create([
            'class_group_id' => $cg1->id, 'student_id' => $student->id,
            'start_date' => now()->subDays(10)->toDateString(), 'status' => 'aktif',
            'sessions_quota' => 8, 'sessions_used' => 3,
        ]);

        // 1. MF-45: Student resubmits needs_revision task from /siswa -> Trainer notified!
        $plain = 'std_closure_token_123';
        StudentPortalToken::create(['student_id' => $student->id, 'token_hash' => hash('sha256', $plain), 'expires_at' => now()->addDays(7)]);
        $mod = LearningModule::create(['program_level_id' => $lvl1->id, 'sort_order' => 1, 'title' => 'Animasi', 'is_published' => true]);
        ModuleSubmission::create([
            'learning_module_id' => $mod->id, 'enrollment_id' => $enrollment->id, 'student_id' => $student->id,
            'submission_url' => 'https://scratch.mit.edu/projects/1', 'status' => 'needs_revision',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$plain)
            ->postJson("/api/student/modules/{$mod->id}/submissions", [
                'enrollment_id' => $enrollment->id,
                'submission_url' => 'https://scratch.mit.edu/projects/2',
            ])->assertCreated();

        $this->assertGreaterThanOrEqual(1, $trainer->notifications()->count());

        // 2. MF-33: Archiving ClassGroup with active enrollment is blocked (422)
        Sanctum::actingAs($coord);
        $this->putJson("/api/class-groups/{$cg1->id}", [
            'branch_id' => $branch->id, 'program_id' => $program->id, 'level_id' => $lvl1->id,
            'name' => 'SD Beg', 'capacity' => 8, 'is_active' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('is_active');

        // 3. MF-32: Transferring student carries remaining quota (8 - 3 = 5)
        $movedRes = $this->postJson("/api/enrollments/{$enrollment->id}/transfer", [
            'target_class_group_id' => $cg2->id,
            'reason' => 'Naik level Explorer',
        ])->assertCreated();
        $movedId = $movedRes->json('data.id');
        $this->assertSame(5, (int) Enrollment::findOrFail($movedId)->sessions_quota);

        // 4. MF-43: Completing the last active enrollment revokes student_portal_tokens & disables PIN
        $this->postJson("/api/enrollments/{$movedId}/complete", ['reason' => 'Lulus program'])->assertOk();
        $this->assertFalse((bool) $student->fresh()->pin_enabled);
        $this->assertSame(0, StudentPortalToken::where('student_id', $student->id)->count());
    }

    public function test_switching_program_in_official_registration_resets_stale_trial_level_and_task_dependency_blocks_cycles(): void
    {
        // A. MF-14: Program switch resets level from trial program A to new program B's first level
        $branch = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $progA = $this->makeProgram(500000);
        $progA->update(['jenjang' => 'SD']);
        $lvlA = $progA->levels()->create(['name' => 'Scratch Expert A', 'sort_order' => 2]);

        $progB = $this->makeProgram(550000);
        $progB->update(['jenjang' => 'SD']);
        $progB->levels()->create(['name' => 'Robotik Dasar B', 'sort_order' => 1]);

        $trainer = $this->makeUser('trainer');
        $parent = $this->makeUser('parent');
        $slot = TrialSlot::create(['branch_id' => $branch->id, 'program_id' => $progA->id, 'trainer_id' => $trainer->id, 'starts_at' => now()->subDay(), 'capacity' => 5, 'is_open' => true]);
        $lead = Lead::create([
            'name' => 'Bima', 'education_level' => 'sd', 'origin_school' => 'SDN 035 Soka',
            'parent_email' => $parent->email, 'parent_id' => $parent->id, 'branch_id' => $branch->id,
            'program_id' => $progA->id, 'trial_slot_id' => $slot->id, 'status' => 'trial_scheduled', 'consented_at' => now(),
        ]);
        $eval = TrialEvaluation::create([
            'lead_id' => $lead->id, 'trial_slot_id' => $slot->id, 'branch_id' => $branch->id, 'program_id' => $progA->id,
            'trainer_id' => $trainer->id, 'participant_name' => 'Bima', 'trial_date' => now()->subDay()->toDateString(), 'attendance' => 'hadir',
            'recommended_level_id' => $lvlA->id, 'recommendation' => 'lanjut',
        ]);
        EnrollmentDecision::create(['evaluation_id' => $eval->id, 'decision' => 'lanjut', 'decided_at' => now()->toDateString(), 'decided_by' => $parent->id]);

        Sanctum::actingAs($parent);
        $this->putJson("/api/parent/children/{$lead->id}/registration", [
            'student_name' => 'Bima',
            'program_id' => $progB->id,
            'parent_name' => $parent->name,
            'parent_phone' => '+6281234567890',
        ])->assertOk();

        $reg = $eval->decision->registration()->firstOrFail();
        $this->assertSame('Robotik Dasar B', $reg->level);

        // B. G-04: Circular task dependency (A -> B -> C -> A) is rejected with HTTP 422
        $dev = $this->makeUser('developer');
        $team = Team::create(['name' => 'Core Tech']);
        $team->members()->sync([$dev->id => ['role_in_team' => 'lead']]);
        $project = Project::create([
            'team_id' => $team->id, 'name' => 'Platform', 'status' => ProjectStatus::cases()[0],
            'start_date' => now()->toDateString(), 'due_date' => now()->addMonth()->toDateString(),
            'created_by' => $dev->id,
        ]);

        $mkTask = fn (string $t) => Task::create([
            'project_id' => $project->id, 'title' => $t, 'status' => TaskStatus::cases()[0],
            'priority' => TaskPriority::cases()[0], 'category' => TaskCategory::cases()[0],
            'assignee_id' => $dev->id, 'due_date' => now()->addWeek()->toDateString(),
        ]);
        $tA = $mkTask('Task A');
        $tB = $mkTask('Task B');
        $tC = $mkTask('Task C');

        Sanctum::actingAs($dev);
        $this->postJson("/api/tasks/{$tA->id}/dependencies", ['depends_on_id' => $tB->id])->assertCreated();
        $this->postJson("/api/tasks/{$tB->id}/dependencies", ['depends_on_id' => $tC->id])->assertCreated();
        $this->postJson("/api/tasks/{$tC->id}/dependencies", ['depends_on_id' => $tA->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('depends_on_id');
    }
}
