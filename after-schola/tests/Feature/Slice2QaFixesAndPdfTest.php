<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DocumentTemplate;
use App\Models\EmployeeProfile;
use App\Support\OperationalPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class Slice2QaFixesAndPdfTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function makeValidPngBytes(): string
    {
        $img = imagecreatetruecolor(40, 20);
        $bg = imagecolorallocate($img, 255, 255, 255);
        $ink = imagecolorallocate($img, 11, 42, 91);
        imagefilledrectangle($img, 0, 0, 39, 19, $bg);
        imageline($img, 4, 14, 34, 6, $ink);
        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    public function test_document_template_uploads_real_png_renders_all_four_preview_pdfs_and_removes_assets(): void
    {
        Storage::fake('public');
        $png = $this->makeValidPngBytes();

        $hr = $this->makeUser('hr', ['manage payroll']);
        Sanctum::actingAs($hr);

        $this->post('/api/document-templates/payslip', [
            'title' => 'SLIP GAJI RESMI UJI',
            'subtitle' => '',
            'signatory_1_name' => 'Ibu HRD',
            'signatory_1_role' => 'HR Manager',
            'show_stamp' => 1,
            'signature_1' => UploadedFile::fake()->createWithContent('ttd-hr.png', $png),
            'stamp' => UploadedFile::fake()->createWithContent('stempel-hr.png', $png),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.title', 'SLIP GAJI RESMI UJI')
            ->assertJsonPath('data.subtitle', null);

        $tpl = DocumentTemplate::where('doc_type', 'payslip')->firstOrFail();
        $this->assertNotNull($tpl->signature_1_path);
        $this->assertNotNull($tpl->stamp_path);

        // Preview PDF renders valid binary PDF with uploaded signature & stamp.
        $pdfRes = $this->get('/api/document-templates/payslip/preview-pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());

        // Remove signature_1 flag clears the stored asset cleanly.
        $this->post('/api/document-templates/payslip', [
            'title' => 'SLIP GAJI RESMI UJI',
            'remove_signature_1' => 1,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.signature_1_url', null);

        // Finance can preview receipt PDF, Academic/Management can preview report & certificate PDFs.
        $finance = $this->makeUser('finance', ['manage invoices']);
        Sanctum::actingAs($finance);
        $this->get('/api/document-templates/receipt/preview-pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $acad = $this->makeUser('management', ['review reports', 'manage programs']);
        Sanctum::actingAs($acad);
        $this->get('/api/document-templates/report/preview-pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->get('/api/document-templates/certificate/preview-pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_hr_employee_auto_generates_nip_updates_full_profile_and_auto_offboards(): void
    {
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $hr = $this->makeUser('hr', ['manage employees']);
        $manager = $this->makeUser('management');
        $trainer = $this->makeUser('trainer');
        $trainer->createToken('active-device');

        Sanctum::actingAs($hr);

        // Store without employee_code -> auto-generated EMP-BDG-xxxx.
        $created = $this->postJson('/api/hr/employees', [
            'user_id' => $trainer->id,
            'branch_id' => $branch->id,
            'employee_code' => '',
            'employment_type' => 'pkwt',
            'employment_status' => 'aktif',
            'join_date' => '2026-11-01',
            'ptkp_status' => 'TK/0',
        ])->assertCreated();

        $empId = $created->json('data.id');
        $autoCode = $created->json('data.employee_code');
        $this->assertStringStartsWith('EMP-BDG-', $autoCode);

        // HR updates manager, emergency contact & address; attempted NIP override is ignored for non-management; resign auto-offboards.
        $this->putJson("/api/hr/employees/{$empId}", [
            'branch_id' => $branch->id,
            'manager_id' => $manager->id,
            'employee_code' => 'MANUAL-OVERRIDE',
            'employment_type' => 'pkwt',
            'employment_status' => 'resign',
            'join_date' => '2026-11-01',
            'end_date' => '2026-12-01',
            'ptkp_status' => 'K/1',
            'emergency_contact_name' => 'Ibu Sari',
            'emergency_contact_phone' => '081234567899',
            'address' => 'Jl. Cisaranten No. 10 Bandung',
        ])->assertOk()
            ->assertJsonPath('data.employee_code', $autoCode)
            ->assertJsonPath('data.manager.id', $manager->id)
            ->assertJsonPath('data.emergency_contact_name', 'Ibu Sari')
            ->assertJsonPath('data.address', 'Jl. Cisaranten No. 10 Bandung');

        $this->assertFalse((bool) $trainer->fresh()->is_active);
        $this->assertSame(0, $trainer->tokens()->count());
        $this->assertSame('resign', EmployeeProfile::findOrFail($empId)->employment_status);
    }

    public function test_operational_policy_checkin_hours_and_partial_refund_toggle(): void
    {
        $policy = OperationalPolicy::current();
        $policy->update([
            'trainer_checkin_max_hours_after_end' => 6,
            'allow_partial_refund' => false,
        ]);

        $this->assertSame(6, OperationalPolicy::trainerCheckinMaxHours());
        $this->assertFalse(OperationalPolicy::allowPartialRefund());
    }
}
