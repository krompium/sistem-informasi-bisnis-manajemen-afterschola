<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBranchFixtures;
use Tests\TestCase;

/**
 * Operational v2 features: recurring sessions with atomic BR-12 clash check (MGT-34 [v2])
 * and class transfer / level-up without losing history (MGT-32 [v2]).
 */
class RecurringSessionsAndTransferTest extends TestCase
{
    use MakesBranchFixtures, RefreshDatabase;

    private Branch $bdg;

    private Branch $jkt;

    private Program $program;

    private ClassGroup $beginner;

    private ClassGroup $intermediate;

    private ClassGroup $jktClass;

    private User $trainerBdg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->bdg = $this->makeBranch('Cabang Bandung', 'BDG');
        $this->jkt = $this->makeBranch('Cabang Jakarta', 'JKT');
        $this->program = Program::create(['name' => 'Coding Kids', 'jenjang' => 'SD', 'tipe' => 'offline', 'price' => 500000, 'is_active' => true]);
        $lvl1 = $this->program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $lvl2 = $this->program->levels()->create(['name' => 'Intermediate', 'sort_order' => 2]);

        $this->beginner = ClassGroup::create(['program_id' => $this->program->id, 'level_id' => $lvl1->id, 'branch_id' => $this->bdg->id, 'name' => 'Coding BDG A', 'capacity' => 10]);
        $this->intermediate = ClassGroup::create(['program_id' => $this->program->id, 'level_id' => $lvl2->id, 'branch_id' => $this->bdg->id, 'name' => 'Coding BDG B', 'capacity' => 1]);
        $this->jktClass = ClassGroup::create(['program_id' => $this->program->id, 'level_id' => $lvl1->id, 'branch_id' => $this->jkt->id, 'name' => 'Coding JKT A', 'capacity' => 10]);
        $this->trainerBdg = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);
    }

    public function test_creates_recurring_sessions_and_rejects_atomically_on_any_trainer_clash(): void
    {
        $scheduler = $this->makeStaff('management', 'assigned', [$this->bdg->id], ['manage schedule']);
        Sanctum::actingAs($scheduler);

        $res = $this->postJson('/api/class-sessions/recurring', [
            'class_group_id' => $this->beginner->id,
            'start_date' => '2026-12-05',
            'start_time' => '09:00',
            'end_time' => '10:30',
            'start_meeting_no' => 1,
            'count' => 3,
            'interval_days' => 7,
            'mode' => 'onsite',
            'trainer_id' => $this->trainerBdg->id,
        ])->assertCreated()->assertJsonCount(3, 'data');

        $this->assertSame(['2026-12-05', '2026-12-12', '2026-12-19'], collect($res->json('data'))->pluck('date')->all());
        $this->assertSame([1, 2, 3], collect($res->json('data'))->pluck('meeting_no')->all());

        // Overlaps on 2026-12-19 -> entire batch rejected (0 new rows added).
        $this->postJson('/api/class-sessions/recurring', [
            'class_group_id' => $this->intermediate->id,
            'start_date' => '2026-12-12',
            'start_time' => '10:00',
            'end_time' => '11:30',
            'start_meeting_no' => 1,
            'count' => 3,
            'interval_days' => 7,
            'mode' => 'online',
            'trainer_id' => $this->trainerBdg->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('trainer_id');

        $this->assertSame(3, ClassSession::count());

        // Foreign branch class returns 404 before validation.
        $this->postJson('/api/class-sessions/recurring', [
            'class_group_id' => $this->jktClass->id,
            'start_date' => '2026-12-05',
            'start_time' => '13:00',
            'end_time' => '14:00',
            'start_meeting_no' => 1,
            'count' => 2,
            'mode' => 'onsite',
            'trainer_id' => $this->trainerBdg->id,
        ])->assertNotFound();
    }

    public function test_transfers_active_enrollment_and_enforces_capacity_and_branch_isolation(): void
    {
        $coordinator = $this->makeStaff('management', 'assigned', [$this->bdg->id], ['manage classes']);
        $student = Student::create(['name' => 'Hana', 'branch_id' => $this->bdg->id]);
        $enrollment = Enrollment::create([
            'class_group_id' => $this->beginner->id,
            'student_id' => $student->id,
            'start_date' => '2026-11-01',
            'status' => 'aktif',
        ]);

        Sanctum::actingAs($coordinator);

        // Transfer to same class -> 422.
        $this->postJson("/api/enrollments/{$enrollment->id}/transfer", [
            'target_class_group_id' => $this->beginner->id,
            'reason' => 'Sama',
        ])->assertUnprocessable()->assertJsonValidationErrors('target_class_group_id');

        // Transfer to foreign branch class -> 404.
        $this->postJson("/api/enrollments/{$enrollment->id}/transfer", [
            'target_class_group_id' => $this->jktClass->id,
            'reason' => 'Lintas cabang',
        ])->assertNotFound();

        // Valid transfer / level-up.
        $this->postJson("/api/enrollments/{$enrollment->id}/transfer", [
            'target_class_group_id' => $this->intermediate->id,
            'reason' => 'Naik ke Intermediate',
        ])->assertCreated()
            ->assertJsonPath('data.class_group.id', $this->intermediate->id)
            ->assertJsonPath('data.status', 'aktif');

        $this->assertSame('pindah', $enrollment->fresh()->status);
        $this->assertNotNull($enrollment->fresh()->end_date);

        // Second student cannot transfer into full Intermediate class (capacity = 1, BR-11).
        $student2 = Student::create(['name' => 'Raka', 'branch_id' => $this->bdg->id]);
        $enrollment2 = Enrollment::create(['class_group_id' => $this->beginner->id, 'student_id' => $student2->id, 'start_date' => '2026-11-01', 'status' => 'aktif']);

        $this->postJson("/api/enrollments/{$enrollment2->id}/transfer", [
            'target_class_group_id' => $this->intermediate->id,
            'reason' => 'Coba penuh',
        ])->assertUnprocessable()->assertJsonValidationErrors('target_class_group_id');
    }
}
