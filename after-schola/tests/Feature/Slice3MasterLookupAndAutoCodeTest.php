<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\EmployeeProfile;
use App\Models\ReferenceSchool;
use Database\Seeders\ReferenceSchoolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class Slice3MasterLookupAndAutoCodeTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_reference_schools_seeder_populates_100_plus_bandung_schools_and_supports_search_and_inline_add(): void
    {
        $this->seed(ReferenceSchoolSeeder::class);
        $this->seed(ReferenceSchoolSeeder::class); // idempotent

        $total = ReferenceSchool::count();
        $this->assertGreaterThanOrEqual(100, $total);
        $this->assertGreaterThanOrEqual(30, ReferenceSchool::where('education_level', 'sd')->count());
        $this->assertGreaterThanOrEqual(30, ReferenceSchool::where('education_level', 'smp')->count());
        $this->assertGreaterThanOrEqual(30, ReferenceSchool::where('education_level', 'sma')->count());

        // Public search filtered by level & query.
        $this->getJson('/api/public/reference-schools?education_level=smp&q=Negeri%205')
            ->assertOk()
            ->assertJsonFragment(['name' => 'SMP Negeri 5 Bandung']);

        // Inline add new school creates once, then returns 200 idempotently on duplicate.
        $this->postJson('/api/public/reference-schools', [
            'name' => 'SD Cipta Karya Cisaranten',
            'education_level' => 'sd',
            'district' => 'Cinambo',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'SD Cipta Karya Cisaranten')
            ->assertJsonPath('created', true);

        $this->postJson('/api/public/reference-schools', [
            'name' => '  sd   cipta karya cisaranten ',
            'education_level' => 'sd',
        ])->assertOk()
            ->assertJsonPath('created', false);
    }

    public function test_hr_and_operations_auto_generate_all_codes_and_lock_non_management_override_on_update(): void
    {
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $hr = $this->makeUser('hr', ['manage employees', 'manage hr attendance', 'approve leaves', 'manage performance']);
        $trainer = $this->makeUser('trainer');

        Sanctum::actingAs($hr);

        // 1. Department auto-code
        $dept = $this->postJson('/api/hr/departments', [
            'name' => 'Akademik & Kurikulum',
        ])->assertCreated();
        $deptId = $dept->json('data.id');
        $deptCode = $dept->json('data.code');
        $this->assertNotEmpty($deptCode);

        // Non-management cannot rename existing department code
        $this->putJson("/api/hr/departments/{$deptId}", [
            'code' => 'HACKED',
            'name' => 'Akademik Updated',
        ])->assertOk()
            ->assertJsonPath('data.code', $deptCode);

        // 2. Job Position auto-code
        $pos = $this->postJson('/api/hr/positions', [
            'department_id' => $deptId,
            'title' => 'Senior Coding Trainer',
            'level' => 'senior',
        ])->assertCreated();
        $this->assertStringStartsWith('POS-', $pos->json('data.code'));

        // 3. Work Shift auto-code
        $shift = $this->postJson('/api/hr/shifts', [
            'name' => 'Shift Pagi Bandung',
            'start_time' => '08:00',
            'end_time' => '17:00',
        ])->assertCreated();
        $this->assertStringStartsWith('SHF-', $shift->json('data.code'));

        // 4. Leave Type auto-code
        $leaveType = $this->postJson('/api/hr/leave-types', [
            'name' => 'Cuti Khusus Pernikahan',
            'default_annual_quota' => 3,
        ])->assertCreated();
        $this->assertStringStartsWith('LV-', $leaveType->json('data.code'));

        // 5. Employment Contract auto-number
        $emp = EmployeeProfile::create([
            'user_id' => $trainer->id,
            'branch_id' => $branch->id,
            'employee_code' => 'EMP-BDG-0001',
            'employment_type' => 'pkwt',
            'employment_status' => 'aktif',
            'join_date' => '2026-11-01',
            'ptkp_status' => 'TK/0',
        ]);

        $contract = $this->postJson("/api/hr/employees/{$emp->id}/contracts", [
            'contract_type' => 'pkwt',
            'start_date' => '2026-12-01',
            'end_date' => '2027-11-30',
            'base_salary' => 4500000,
            'status' => 'active',
        ])->assertCreated();
        $this->assertStringStartsWith('PKWT/BDG/', $contract->json('data.contract_number'));

        // 6. Management CAN manually override code on update
        $mgmt = $this->makeUser('management', ['manage employees']);
        Sanctum::actingAs($mgmt);
        $this->putJson("/api/hr/departments/{$deptId}", [
            'code' => 'ACAD-HQ',
            'name' => 'Akademik Pusat',
        ])->assertOk()
            ->assertJsonPath('data.code', 'ACAD-HQ');
    }
}
