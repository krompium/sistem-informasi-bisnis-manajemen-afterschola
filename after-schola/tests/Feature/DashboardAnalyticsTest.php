<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/**
 * Dashboard v2 analytics: 6-month KPI trends (MGT-64 [v2]) and branch-scoped early-warning alerts.
 */
class DashboardAnalyticsTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_trends_and_alerts_respect_branch_scope_and_detect_risks(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $jkt = Branch::create(['name' => 'Cabang Jakarta', 'code' => 'JKT', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);

        // Near-full class in BDG (4/5 = 80%) and a class in JKT (1/1 = 100%, outside BDG scope).
        $bdgGroup = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $bdg->id, 'name' => 'Coding BDG', 'capacity' => 5]);
        $jktGroup = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $jkt->id, 'name' => 'Coding JKT', 'capacity' => 1]);
        $trainer = $this->makeUser('trainer');

        $students = collect(['Hana', 'Budi', 'Siti', 'Raka'])->map(function ($name) use ($bdg, $bdgGroup) {
            $s = Student::create(['name' => $name, 'branch_id' => $bdg->id]);
            Enrollment::create(['class_group_id' => $bdgGroup->id, 'student_id' => $s->id, 'start_date' => now()->subDays(10)->toDateString(), 'status' => 'aktif']);

            return $s;
        });
        $jktStudent = Student::create(['name' => 'Jaya', 'branch_id' => $jkt->id]);
        Enrollment::create(['class_group_id' => $jktGroup->id, 'student_id' => $jktStudent->id, 'start_date' => now()->subDays(10)->toDateString(), 'status' => 'aktif']);

        // Confirmed payment & lead this month in BDG.
        Lead::create(['name' => 'Calon BDG', 'education_level' => 'sd', 'origin_school' => 'SDN 1', 'parent_email' => 'c@test.id', 'branch_id' => $bdg->id, 'program_id' => $program->id, 'status' => 'trial_scheduled']);
        $reg = $this->makeRegistration(['status' => 'terverifikasi', 'branch_id' => $bdg->id], $program);
        $inv = $this->makeInvoice($reg, ['amount' => 500000, 'status' => 'paid', 'paid_at' => now()]);
        Payment::create(['invoice_id' => $inv->id, 'amount' => 500000, 'method' => 'transfer', 'paid_date' => now()->toDateString(), 'status' => 'confirmed', 'confirmed_at' => now()]);

        // Today's session without trainer check-in + 2 consecutive absences for Hana.
        $today = Carbon::now(config('app.display_timezone'))->toDateString();
        $s1 = ClassSession::create(['class_group_id' => $bdgGroup->id, 'trainer_id' => $trainer->id, 'date' => Carbon::parse($today)->subDays(7)->toDateString(), 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 1, 'mode' => 'onsite']);
        $s2 = ClassSession::create(['class_group_id' => $bdgGroup->id, 'trainer_id' => $trainer->id, 'date' => $today, 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 2, 'mode' => 'onsite']);

        StudentAttendance::create(['class_session_id' => $s1->id, 'student_id' => $students[0]->id, 'is_present' => false]);
        StudentAttendance::create(['class_session_id' => $s2->id, 'student_id' => $students[0]->id, 'is_present' => false]);
        StudentAttendance::create(['class_session_id' => $s1->id, 'student_id' => $students[1]->id, 'is_present' => false]);
        StudentAttendance::create(['class_session_id' => $s2->id, 'student_id' => $students[1]->id, 'is_present' => true]);

        $bdgLeader = $this->makeUser('management');
        $bdgLeader->update(['branch_scope' => 'assigned']);
        $bdgLeader->branches()->sync([$bdg->id]);
        $bdgLeader->givePermissionTo('view dashboard');

        Sanctum::actingAs($bdgLeader);
        $trends = $this->getJson('/api/dashboard/trends?months=4')->assertOk()
            ->assertJsonPath('data.months', 4)
            ->assertJsonCount(4, 'data.series')
            ->json('data.series');

        $latestMonth = end($trends);
        $this->assertEquals(500000, $latestMonth['income']);
        $this->assertSame(1, $latestMonth['new_leads']);
        $this->assertSame(4, $latestMonth['active_students']);

        $this->getJson('/api/dashboard/alerts')->assertOk()
            ->assertJsonPath('data.missing_checkins_today', 1)
            ->assertJsonCount(1, 'data.near_full_classes')
            ->assertJsonPath('data.near_full_classes.0.id', $bdgGroup->id)
            ->assertJsonPath('data.near_full_classes.0.occupancy_pct', 80)
            ->assertJsonCount(1, 'data.churn_risk_students')
            ->assertJsonPath('data.churn_risk_students.0.student_name', 'Hana')
            ->assertJsonPath('data.churn_risk_students.0.consecutive_absences', 2);
    }

    public function test_users_without_view_dashboard_permission_are_forbidden(): void
    {
        foreach (['trainer', 'parent', 'finance'] as $role) {
            Sanctum::actingAs($this->makeUser($role));
            $this->getJson('/api/dashboard/trends')->assertForbidden();
            $this->getJson('/api/dashboard/alerts')->assertForbidden();
        }
    }
}
