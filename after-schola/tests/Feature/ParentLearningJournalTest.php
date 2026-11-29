<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\ProgressNote;
use App\Models\Student;
use App\Models\StudentAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/**
 * Parent Portal (ORT-14, BR-19, AC-07): attendance history, streak calculation, and trainer progress notes.
 */
class ParentLearningJournalTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_parent_receives_attendance_summary_streak_and_progress_notes_for_own_child(): void
    {
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram();
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $group = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $branch->id, 'name' => 'Coding Kids A', 'capacity' => 12]);

        $parent = $this->makeUser('parent');
        $trainer = $this->makeUser('trainer');
        $lead = Lead::create([
            'name' => 'Hana',
            'education_level' => 'sd',
            'origin_school' => 'SDN 1 Bandung',
            'parent_email' => $parent->email,
            'parent_id' => $parent->id,
            'branch_id' => $branch->id,
            'program_id' => $program->id,
            'status' => 'trial_scheduled',
        ]);
        $student = Student::create(['name' => 'Hana', 'branch_id' => $branch->id, 'parent_id' => $parent->id]);
        $this->makeRegistration(['status' => 'terverifikasi', 'lead_id' => $lead->id, 'student_id' => $student->id, 'branch_id' => $branch->id], $program);
        Enrollment::create(['class_group_id' => $group->id, 'student_id' => $student->id, 'start_date' => '2026-11-01', 'status' => 'aktif']);

        $s1 = ClassSession::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-05', 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 1, 'mode' => 'onsite']);
        $s2 = ClassSession::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-12', 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 2, 'mode' => 'onsite']);
        $s3 = ClassSession::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-19', 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 3, 'mode' => 'online']);
        $s4 = ClassSession::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-26', 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 4, 'mode' => 'onsite']);

        // Present, Absent, Present, Present => rate 75%, current streak 2, best streak 2.
        StudentAttendance::create(['class_session_id' => $s1->id, 'student_id' => $student->id, 'is_present' => true]);
        StudentAttendance::create(['class_session_id' => $s2->id, 'student_id' => $student->id, 'is_present' => false, 'note' => 'Izin sakit']);
        StudentAttendance::create(['class_session_id' => $s3->id, 'student_id' => $student->id, 'is_present' => true]);
        StudentAttendance::create(['class_session_id' => $s4->id, 'student_id' => $student->id, 'is_present' => true]);

        ProgressNote::create(['class_session_id' => $s4->id, 'student_id' => $student->id, 'trainer_id' => $trainer->id, 'note' => 'Hana antusias menyelesaikan proyek Scratch.']);

        Sanctum::actingAs($parent);
        $this->getJson("/api/parent/children/{$lead->id}/learning-journal")
            ->assertOk()
            ->assertJsonPath('data.summary.total_sessions', 4)
            ->assertJsonPath('data.summary.present_count', 3)
            ->assertJsonPath('data.summary.absent_count', 1)
            ->assertJsonPath('data.summary.attendance_rate', 75)
            ->assertJsonPath('data.summary.current_streak', 2)
            ->assertJsonPath('data.summary.best_streak', 2)
            ->assertJsonCount(4, 'data.attendances')
            ->assertJsonPath('data.attendances.0.meeting_no', 4)
            ->assertJsonCount(1, 'data.progress_notes')
            ->assertJsonPath('data.progress_notes.0.note', 'Hana antusias menyelesaikan proyek Scratch.');
    }

    public function test_unplaced_child_returns_empty_journal_and_foreign_or_non_parent_is_blocked(): void
    {
        $program = $this->makeProgram();
        $parentA = $this->makeUser('parent');
        $parentB = $this->makeUser('parent');

        $lead = Lead::create([
            'name' => 'Raka',
            'education_level' => 'smp',
            'origin_school' => 'SMPN 5 Bandung',
            'parent_email' => $parentA->email,
            'parent_id' => $parentA->id,
            'program_id' => $program->id,
            'status' => 'trial_scheduled',
        ]);

        Sanctum::actingAs($parentA);
        $this->getJson("/api/parent/children/{$lead->id}/learning-journal")
            ->assertOk()
            ->assertJsonPath('data.summary.total_sessions', 0)
            ->assertJsonPath('data.attendances', []);

        Sanctum::actingAs($parentB);
        $this->getJson("/api/parent/children/{$lead->id}/learning-journal")->assertNotFound();

        foreach (['management', 'trainer', 'finance'] as $role) {
            Sanctum::actingAs($this->makeUser($role));
            $this->getJson("/api/parent/children/{$lead->id}/learning-journal")->assertForbidden();
        }
    }
}
