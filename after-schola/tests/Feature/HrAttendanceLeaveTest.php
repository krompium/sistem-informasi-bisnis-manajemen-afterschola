<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\EmployeeProfile;
use App\Models\LeaveType;
use App\Models\Program;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBranchFixtures;
use Tests\TestCase;

/** HR Slice 2: geofenced staff attendance, shift lateness, leave + trainer conflict detection, overtime & branch isolation. */
class HrAttendanceLeaveTest extends TestCase
{
    use MakesBranchFixtures, RefreshDatabase;

    private Branch $bdg;

    private Branch $jkt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->bdg = $this->makeBranch('Cabang Bandung', 'BDG');
        $this->jkt = $this->makeBranch('Cabang Jakarta', 'JKT');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_geofenced_clock_in_enforces_onsite_radius_calculates_lateness_and_allows_clock_out(): void
    {
        Storage::fake('public');
        $hr = $this->makeStaff('hr', 'all');
        $trainer = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);

        Sanctum::actingAs($hr);
        $this->putJson("/api/hr/branches/{$this->bdg->id}/geofence", [
            'latitude' => -6.8915000,
            'longitude' => 107.6107000,
            'geofence_radius_meters' => 150,
        ])->assertOk();

        $shiftRes = $this->postJson('/api/hr/shifts', [
            'branch_id' => $this->bdg->id,
            'code' => 'REG-PAGI',
            'name' => 'Shift Pagi',
            'start_time' => '08:00',
            'end_time' => '17:00',
            'late_tolerance_minutes' => 15,
        ])->assertCreated();
        $shiftId = $shiftRes->json('data.id');

        EmployeeProfile::create([
            'user_id' => $trainer->id, 'branch_id' => $this->bdg->id, 'work_shift_id' => $shiftId,
            'employee_code' => 'EMP-TRN-01', 'employment_type' => 'pkwt', 'employment_status' => 'aktif',
            'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);

        // Freeze time at 08:30 WIB (30 minutes after 08:00, beyond 15m tolerance => terlambat).
        Carbon::setTestNow(Carbon::create(2026, 11, 28, 8, 30, 0, 'Asia/Jakarta'));
        Sanctum::actingAs($trainer);

        // Onsite outside radius (>150m away) is rejected 422.
        $this->post('/api/ess/clock-in', [
            'work_mode' => 'onsite',
            'latitude' => -6.9200000,
            'longitude' => 107.6107000,
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('location');

        // Onsite inside radius succeeds and marks late.
        $this->post('/api/ess/clock-in', [
            'work_mode' => 'onsite',
            'latitude' => -6.8916000,
            'longitude' => 107.6107500,
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'terlambat')
            ->assertJsonPath('data.late_minutes', 30)
            ->assertJsonPath('data.is_outside_geofence', false);

        // Second clock-in on the same day is rejected.
        $this->post('/api/ess/clock-in', [
            'work_mode' => 'wfh', 'note' => 'Dobel', 'photo' => UploadedFile::fake()->image('s2.jpg'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('clock_in');

        // Clock-out succeeds once.
        Carbon::setTestNow(Carbon::create(2026, 11, 28, 17, 5, 0, 'Asia/Jakarta'));
        $this->postJson('/api/ess/clock-out', ['latitude' => -6.8915, 'longitude' => 107.6107])
            ->assertOk()
            ->assertJsonPath('data.clock_out_at', '17:05');
    }

    public function test_leave_detects_trainer_session_conflicts_deducts_quota_on_approve_and_supports_overtime(): void
    {
        Storage::fake('local');
        $hr = $this->makeStaff('hr', 'all');
        $trainer = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);
        $emp = EmployeeProfile::create([
            'user_id' => $trainer->id, 'branch_id' => $this->bdg->id,
            'employee_code' => 'EMP-TRN-02', 'employment_type' => 'pkwtt', 'employment_status' => 'aktif',
            'join_date' => '2026-01-01', 'ptkp_status' => 'K/0',
        ]);

        $annual = LeaveType::create(['code' => 'ANNUAL', 'name' => 'Cuti Tahunan', 'default_annual_quota' => 12, 'is_paid' => true, 'requires_attachment' => false]);
        $sick = LeaveType::create(['code' => 'SICK', 'name' => 'Izin Sakit', 'default_annual_quota' => 0, 'is_paid' => true, 'requires_attachment' => true]);

        // Schedule a teaching session for the trainer on 2026-12-03.
        $program = Program::create(['name' => 'Coding Kids', 'jenjang' => 'SD', 'tipe' => 'offline', 'price' => 500000, 'is_active' => true]);
        $level = $program->levels()->create(['name' => 'Dasar', 'sort_order' => 1]);
        $group = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $this->bdg->id, 'name' => 'Coding A', 'capacity' => 10]);
        ClassSession::create([
            'class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-12-03',
            'start_time' => '15:00', 'end_time' => '16:30', 'meeting_no' => 1, 'mode' => 'onsite',
        ]);

        Sanctum::actingAs($trainer);

        // Sick leave without attachment is rejected.
        $this->postJson('/api/ess/leaves', [
            'leave_type_id' => $sick->id, 'start_date' => '2026-12-01', 'end_date' => '2026-12-01', 'reason' => 'Demam',
        ])->assertUnprocessable()->assertJsonValidationErrors('attachment');

        // Annual leave across 2026-12-02..2026-12-04 (3 days) flags the 1 conflicting class session.
        $leaveRes = $this->postJson('/api/ess/leaves', [
            'leave_type_id' => $annual->id, 'start_date' => '2026-12-02', 'end_date' => '2026-12-04', 'reason' => 'Acara keluarga',
        ])->assertCreated()
            ->assertJsonPath('data.days_count', 3)
            ->assertJsonPath('data.has_session_conflict', true)
            ->assertJsonPath('data.conflict_sessions_count', 1);
        $leaveId = $leaveRes->json('data.id');

        // Overtime submission computes duration_minutes (120).
        $otRes = $this->postJson('/api/ess/overtimes', [
            'date' => '2026-12-05', 'start_time' => '17:00', 'end_time' => '19:00', 'reason' => 'Persiapan expo',
        ])->assertCreated()->assertJsonPath('data.duration_minutes', 120);
        $otId = $otRes->json('data.id');

        // HR approves leave -> balance deducted from 12 to 9 remaining; approves overtime.
        Sanctum::actingAs($hr);
        $this->postJson("/api/hr/leaves/{$leaveId}/approve", ['review_note' => 'Disetujui, cari pengganti'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('leave_balances', ['employee_profile_id' => $emp->id, 'leave_type_id' => $annual->id, 'year' => 2026, 'used_days' => 3.0]);
        $this->postJson("/api/hr/overtimes/{$otId}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_branch_isolation_returns_404_and_parent_cannot_access_ess(): void
    {
        $hrBdg = $this->makeStaff('hr', 'assigned', [$this->bdg->id]);
        $trainerJkt = $this->makeStaff('trainer', 'assigned', [$this->jkt->id]);
        EmployeeProfile::create([
            'user_id' => $trainerJkt->id, 'branch_id' => $this->jkt->id,
            'employee_code' => 'EMP-JKT-99', 'employment_type' => 'pkwt', 'employment_status' => 'aktif',
            'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);
        $type = LeaveType::create(['code' => 'ANNUAL', 'name' => 'Cuti Tahunan', 'default_annual_quota' => 12]);

        Sanctum::actingAs($trainerJkt);
        $leaveId = $this->postJson('/api/ess/leaves', [
            'leave_type_id' => $type->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'reason' => 'Urusan pribadi',
        ])->assertCreated()->json('data.id');
        $otId = $this->postJson('/api/ess/overtimes', [
            'date' => '2026-12-11', 'start_time' => '18:00', 'end_time' => '19:30', 'reason' => 'Audit modul',
        ])->assertCreated()->json('data.id');

        // Bandung HR gets 404 when trying to touch Jakarta geofence, leave, or overtime.
        Sanctum::actingAs($hrBdg);
        $this->putJson("/api/hr/branches/{$this->jkt->id}/geofence", ['geofence_radius_meters' => 100])->assertNotFound();
        $this->getJson('/api/hr/leaves')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/hr/leaves/{$leaveId}/approve")->assertNotFound();
        $this->postJson("/api/hr/overtimes/{$otId}/approve")->assertNotFound();

        // Parent role cannot access ESS.
        Sanctum::actingAs($this->makeStaff('parent'));
        $this->getJson('/api/ess/overview')->assertForbidden();
    }
}
