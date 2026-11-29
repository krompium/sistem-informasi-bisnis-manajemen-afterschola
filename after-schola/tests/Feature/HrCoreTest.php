<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\JobPosition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBranchFixtures;
use Tests\TestCase;

/** HR Slice 1: departments, positions, employee profiles, contracts, private documents, and branch isolation. */
class HrCoreTest extends TestCase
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

    public function test_hr_can_manage_departments_and_positions_and_blocks_delete_when_in_use(): void
    {
        $hr = $this->makeStaff('hr', 'all');
        Sanctum::actingAs($hr);

        $deptRes = $this->postJson('/api/hr/departments', [
            'code' => 'ACAD',
            'name' => 'Akademik',
            'description' => 'Tim pengajar dan kurikulum',
        ])->assertCreated()->assertJsonPath('data.code', 'ACAD');
        $deptId = $deptRes->json('data.id');

        $posRes = $this->postJson('/api/hr/positions', [
            'department_id' => $deptId,
            'code' => 'TRN-SR',
            'title' => 'Senior Trainer',
            'level' => 'senior',
        ])->assertCreated()->assertJsonPath('data.title', 'Senior Trainer');
        $posId = $posRes->json('data.id');

        // Department with position cannot be deleted.
        $this->deleteJson("/api/hr/departments/{$deptId}")->assertUnprocessable()->assertJsonValidationErrors('department');

        // Delete unused position, then unused department succeeds with 204.
        $this->deleteJson("/api/hr/positions/{$posId}")->assertNoContent();
        $this->deleteJson("/api/hr/departments/{$deptId}")->assertNoContent();
    }

    public function test_hr_can_create_view_update_employee_and_summary_metrics(): void
    {
        $hr = $this->makeStaff('hr', 'all');
        $trainer = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);
        $dept = Department::create(['code' => 'ACAD', 'name' => 'Akademik']);
        $pos = JobPosition::create(['department_id' => $dept->id, 'code' => 'TRN', 'title' => 'Trainer']);

        Sanctum::actingAs($hr);

        $res = $this->postJson('/api/hr/employees', [
            'user_id' => $trainer->id,
            'branch_id' => $this->bdg->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
            'employee_code' => 'EMP-BDG-001',
            'employment_type' => 'pkwt',
            'employment_status' => 'aktif',
            'join_date' => '2026-01-10',
            'nik' => '3273010101990001',
            'npwp' => '09.254.294.3-407.000',
            'ptkp_status' => 'K/1',
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_holder' => $trainer->name,
        ])->assertCreated()
            ->assertJsonPath('data.employee_code', 'EMP-BDG-001')
            ->assertJsonPath('data.ptkp_status', 'K/1');

        $empId = $res->json('data.id');

        $this->getJson('/api/hr/employees?search=EMP-BDG-001')->assertOk()->assertJsonCount(1, 'data');
        $this->putJson("/api/hr/employees/{$empId}", [
            'branch_id' => $this->bdg->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
            'employee_code' => 'EMP-BDG-001',
            'employment_type' => 'pkwtt',
            'employment_status' => 'aktif',
            'join_date' => '2026-01-10',
            'ptkp_status' => 'K/2',
        ])->assertOk()->assertJsonPath('data.employment_type', 'pkwtt');

        $this->getJson('/api/hr/summary')->assertOk()
            ->assertJsonPath('data.headcount.total', 1)
            ->assertJsonPath('data.headcount.aktif', 1)
            ->assertJsonPath('data.by_employment_type.pkwtt', 1);
    }

    public function test_contracts_enforce_pkwt_end_date_auto_expire_previous_and_surface_expiring_alerts(): void
    {
        Storage::fake('local');
        $hr = $this->makeStaff('hr', 'all');
        $trainer = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);
        $emp = EmployeeProfile::create([
            'user_id' => $trainer->id, 'branch_id' => $this->bdg->id, 'employee_code' => 'EMP-01',
            'employment_type' => 'pkwt', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);

        Sanctum::actingAs($hr);

        // PKWT without end_date is rejected 422.
        $this->postJson("/api/hr/employees/{$emp->id}/contracts", [
            'contract_number' => 'PKWT/2026/001', 'contract_type' => 'pkwt',
            'start_date' => '2026-01-01', 'base_salary' => 5500000, 'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('end_date');

        $in15Days = now(config('app.display_timezone'))->addDays(15)->toDateString();
        $first = $this->post("/api/hr/employees/{$emp->id}/contracts", [
            'contract_number' => 'PKWT/2026/001', 'contract_type' => 'pkwt',
            'start_date' => '2026-01-01', 'end_date' => $in15Days, 'base_salary' => 5500000, 'status' => 'active',
            'document' => UploadedFile::fake()->create('pkwt.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $firstId = $first->json('data.id');
        $this->get("/api/hr/contracts/{$firstId}/download")->assertOk();
        $this->getJson('/api/hr/contracts/expiring?days=30')->assertOk()->assertJsonCount(1, 'data');

        // Creating a new active contract automatically expires the previous active contract.
        $this->postJson("/api/hr/employees/{$emp->id}/contracts", [
            'contract_number' => 'PKWTT/2026/002', 'contract_type' => 'pkwtt',
            'start_date' => now()->toDateString(), 'base_salary' => 7000000, 'status' => 'active',
        ])->assertCreated();

        $this->assertDatabaseHas('employment_contracts', ['id' => $firstId, 'status' => 'expired']);
        $this->getJson('/api/hr/contracts/expiring?days=30')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_hr_can_upload_download_and_delete_private_employee_documents(): void
    {
        Storage::fake('local');
        $hr = $this->makeStaff('hr', 'all');
        $trainer = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);
        $emp = EmployeeProfile::create([
            'user_id' => $trainer->id, 'branch_id' => $this->bdg->id, 'employee_code' => 'EMP-02',
            'employment_type' => 'pkwtt', 'employment_status' => 'aktif', 'join_date' => '2026-02-01', 'ptkp_status' => 'TK/0',
        ]);

        Sanctum::actingAs($hr);
        $upload = $this->post("/api/hr/employees/{$emp->id}/documents", [
            'category' => 'ktp',
            'title' => 'KTP Trainer',
            'file' => UploadedFile::fake()->image('ktp.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $docId = $upload->json('data.id');
        $this->get("/api/hr/documents/{$docId}/download")->assertOk();
        $this->deleteJson("/api/hr/documents/{$docId}")->assertNoContent();
        $this->assertDatabaseMissing('employee_documents', ['id' => $docId]);
    }

    public function test_branch_isolation_returns_404_and_non_hr_roles_are_forbidden(): void
    {
        $hrBdg = $this->makeStaff('hr', 'assigned', [$this->bdg->id]);
        $trainerJkt = $this->makeStaff('trainer', 'assigned', [$this->jkt->id]);
        $trainerBdg = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);

        $empJkt = EmployeeProfile::create([
            'user_id' => $trainerJkt->id, 'branch_id' => $this->jkt->id, 'employee_code' => 'EMP-JKT-01',
            'employment_type' => 'pkwt', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);
        $empBdg = EmployeeProfile::create([
            'user_id' => $trainerBdg->id, 'branch_id' => $this->bdg->id, 'employee_code' => 'EMP-BDG-01',
            'employment_type' => 'pkwt', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);

        Sanctum::actingAs($hrBdg);
        $this->getJson('/api/hr/employees')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $empBdg->id);
        $this->getJson("/api/hr/employees/{$empJkt->id}")->assertNotFound();
        $this->postJson("/api/hr/employees/{$empJkt->id}/contracts", [
            'contract_number' => 'HACK/1', 'contract_type' => 'pkwtt', 'start_date' => '2026-01-01', 'base_salary' => 1000, 'status' => 'active',
        ])->assertNotFound();

        // Non-HR roles without permission receive 403.
        foreach (['trainer', 'parent', 'finance', 'developer'] as $role) {
            Sanctum::actingAs($this->makeStaff($role));
            $this->getJson('/api/hr/summary')->assertForbidden();
            $this->getJson('/api/hr/employees')->assertForbidden();
        }
    }
}
