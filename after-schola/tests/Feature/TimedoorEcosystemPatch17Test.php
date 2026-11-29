<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\ProgressNote;
use App\Models\Student;
use App\Models\TrainerAssignment;
use App\Models\TrialSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Patch 17: Portfolio Showcase, LMS Modules & Grading, B2B School Partnerships, SEO Branch Page & Blog CMS. */
class TimedoorEcosystemPatch17Test extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_public_portfolio_showcase_masks_child_name_and_supports_feature_toggle(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $group = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10]);
        $trainer = $this->makeUser('trainer');
        $student = Student::create(['name' => 'Hana Wijaya', 'branch_id' => $bdg->id]);
        $session = ClassSession::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-20', 'start_time' => '15:00', 'end_time' => '16:30', 'meeting_no' => 1, 'mode' => 'onsite']);

        $note = ProgressNote::create([
            'class_session_id' => $session->id, 'student_id' => $student->id, 'trainer_id' => $trainer->id,
            'note' => 'Game interaktif pakai Scratch.', 'project_title' => 'Space Catcher',
            'project_url' => 'https://scratch.mit.edu/projects/123', 'portfolio_category' => 'game', 'is_featured_portfolio' => true,
        ]);

        $this->getJson('/api/public/portfolios?category=game')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_display_name', 'Hana W.')
            ->assertJsonPath('data.0.project_title', 'Space Catcher');

        // Management unfeatures the portfolio -> disappears from public listing.
        Sanctum::actingAs($this->makeUser('management', ['manage programs']));
        $this->patchJson("/api/progress-notes/{$note->id}/feature", ['is_featured_portfolio' => false])->assertOk();
        $this->getJson('/api/public/portfolios')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_lms_modules_parent_submission_isolation_and_trainer_review(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $group = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10]);

        $admin = $this->makeUser('management', ['manage programs']);
        $trainer = $this->makeUser('trainer');
        $otherTrainer = $this->makeUser('trainer');
        $parent = $this->makeUser('parent');
        $otherParent = $this->makeUser('parent');

        TrainerAssignment::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'role' => 'utama']);
        $student = Student::create(['name' => 'Hana', 'branch_id' => $bdg->id, 'parent_id' => $parent->id]);
        $enrollment = Enrollment::create(['class_group_id' => $group->id, 'student_id' => $student->id, 'start_date' => '2026-10-01', 'status' => 'aktif']);

        Sanctum::actingAs($admin);
        $modId = $this->postJson('/api/lms/modules', [
            'program_level_id' => $level->id, 'sort_order' => 1, 'title' => 'Modul 1: Animasi Scratch',
            'tools_used' => 'Scratch 3.0', 'material_url' => 'https://example.test/modul1',
            'assignment_prompt' => 'Buat animasi roket meluncur.', 'is_published' => true,
        ])->assertCreated()->json('data.id');

        // Foreign parent cannot submit for Hana (404).
        Sanctum::actingAs($otherParent);
        $this->postJson("/api/parent/modules/{$modId}/submissions", [
            'enrollment_id' => $enrollment->id, 'submission_url' => 'https://scratch.mit.edu/projects/777',
        ])->assertNotFound();

        // Owner parent sees module & submits project.
        Sanctum::actingAs($parent);
        $this->getJson('/api/parent/lms')->assertOk()->assertJsonPath('data.0.modules.0.title', 'Modul 1: Animasi Scratch');
        $subId = $this->postJson("/api/parent/modules/{$modId}/submissions", [
            'enrollment_id' => $enrollment->id, 'submission_url' => 'https://scratch.mit.edu/projects/777', 'student_note' => 'Sudah selesai!',
        ])->assertCreated()->json('data.id');

        // Unassigned trainer gets 404 when trying to review; assigned trainer grades 95.
        Sanctum::actingAs($otherTrainer);
        $this->putJson("/api/lms/submissions/{$subId}/review", ['status' => 'reviewed', 'score' => 95, 'trainer_feedback' => 'Hack'])->assertNotFound();

        Sanctum::actingAs($trainer);
        $this->getJson('/api/lms/submissions')->assertOk()->assertJsonCount(1, 'data');
        $this->putJson("/api/lms/submissions/{$subId}/review", ['status' => 'reviewed', 'score' => 95, 'trainer_feedback' => 'Animasi sangat kreatif!'])
            ->assertOk()
            ->assertJsonPath('data.score', 95);
    }

    public function test_school_partnership_branch_seo_page_and_blog_cms(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'address' => 'Jl. Cisaranten 167', 'is_active' => true]);
        $jkt = Branch::create(['name' => 'Cabang Jakarta', 'code' => 'JKT', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $trainer = $this->makeUser('trainer');
        TrialSlot::create(['branch_id' => $bdg->id, 'program_id' => $program->id, 'trainer_id' => $trainer->id, 'starts_at' => now()->addDays(3), 'capacity' => 8, 'is_open' => true]);

        // 1. Public SEO branch page returns live trial slots.
        $this->getJson('/api/public/branches/bdg')->assertOk()
            ->assertJsonPath('data.name', 'Cabang Bandung')
            ->assertJsonCount(1, 'data.upcoming_trial_slots');

        // 2. Public B2B school partnership inquiry & branch isolation.
        $inqId = $this->postJson('/api/public/school-partnerships', [
            'branch_id' => $jkt->id, 'school_name' => 'SD Harapan Bangsa', 'city' => 'Jakarta',
            'education_level' => 'sd', 'contact_name' => 'Pak Anton', 'contact_role' => 'Wakasek',
            'contact_email' => 'anton@sdharapan.sch.id', 'contact_phone' => '081234567890',
            'partnership_type' => 'ekstrakurikuler', 'estimated_students' => 120,
        ])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('communication_logs', ['event' => 'school_partnership_received']);

        $mktBdg = $this->makeUser('management', ['manage leads']);
        $mktBdg->update(['branch_scope' => 'assigned']);
        $mktBdg->branches()->sync([$bdg->id]);
        Sanctum::actingAs($mktBdg);
        $this->getJson('/api/school-partnerships')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson("/api/school-partnerships/{$inqId}", ['status' => 'contacted'])->assertNotFound();

        // 3. Blog CMS: draft hidden publicly, published readable via slug.
        Sanctum::actingAs($this->makeUser('management', ['manage programs']));
        $draftSlug = $this->postJson('/api/articles', [
            'title' => 'Draft Rahasia', 'category' => 'coding', 'excerpt' => 'Ringkas', 'content' => 'Isi draft', 'status' => 'draft',
        ])->assertCreated()->json('data.slug');
        $pubSlug = $this->postJson('/api/articles', [
            'title' => 'Manfaat Belajar Coding Sejak SD', 'category' => 'parenting',
            'excerpt' => 'Melatih logika dan kreativitas anak.', 'content' => 'Artikel lengkap tentang manfaat coding untuk anak.', 'status' => 'published',
        ])->assertCreated()->json('data.slug');

        $this->getJson('/api/public/articles')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/public/articles/{$draftSlug}")->assertNotFound();
        $this->getJson("/api/public/articles/{$pubSlug}")->assertOk()->assertJsonPath('data.title', 'Manfaat Belajar Coding Sejak SD');
    }
}
