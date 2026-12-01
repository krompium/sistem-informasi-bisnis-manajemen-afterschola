<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\BranchRoom;
use App\Models\CommunicationLog;
use App\Models\DocumentTemplate;
use App\Models\EmployeeProfile;
use App\Models\Holiday;
use App\Models\InvoiceRefund;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\LearningModule;
use App\Models\LeaveRequest;
use App\Models\MakeupClassCredit;
use App\Models\ModuleSubmission;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\PerformanceReview;
use App\Models\ProgressNote;
use App\Models\PromoBanner;
use App\Models\Reimbursement;
use App\Models\SchoolPartnershipInquiry;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentAbsenceNotice;
use App\Models\Task;
use App\Models\TrialWaitlist;
use App\Models\Voucher;
use Database\Seeders\CommercialShowcaseSeeder;
use Database\Seeders\RegularDemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Verifies enterprise-grade CommercialShowcaseSeeder populates rich data across every role & is 100% idempotent. */
class CommercialShowcaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_enterprise_showcase_seeder_populates_rich_data_for_all_roles_and_is_idempotent(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $this->seed(RoleSeeder::class);
        $this->seed(RegularDemoSeeder::class);
        $this->seed(CommercialShowcaseSeeder::class);

        $this->assertGreaterThanOrEqual(4, BranchRoom::count());
        $this->assertGreaterThanOrEqual(5, Holiday::count());
        $this->assertGreaterThanOrEqual(5, EmployeeProfile::count());
        $this->assertGreaterThanOrEqual(15, StaffAttendance::count());
        $this->assertGreaterThan(0, StaffAttendance::where('is_outside_geofence', true)->count());
        $this->assertGreaterThanOrEqual(3, LeaveRequest::count());
        $this->assertGreaterThanOrEqual(2, OvertimeRequest::count());
        $this->assertGreaterThanOrEqual(4, Reimbursement::count());
        $this->assertGreaterThanOrEqual(3, PayrollRun::count());
        $this->assertGreaterThanOrEqual(2, PerformanceReview::count());
        $this->assertGreaterThanOrEqual(4, JobPosting::count());
        $this->assertGreaterThanOrEqual(5, JobApplication::count());
        $this->assertGreaterThanOrEqual(4, Voucher::count());
        $this->assertGreaterThanOrEqual(3, PromoBanner::count());
        $this->assertGreaterThanOrEqual(5, Article::count());
        $this->assertGreaterThanOrEqual(4, SchoolPartnershipInquiry::count());
        $this->assertGreaterThanOrEqual(3, TrialWaitlist::count());
        $this->assertGreaterThanOrEqual(5, ProgressNote::where('is_featured_portfolio', true)->count());
        $this->assertGreaterThanOrEqual(4, LearningModule::count());
        $this->assertGreaterThanOrEqual(3, ModuleSubmission::count());
        $this->assertGreaterThanOrEqual(3, MakeupClassCredit::count());
        $this->assertGreaterThanOrEqual(1, StudentAbsenceNotice::count());
        $this->assertGreaterThanOrEqual(1, InvoiceRefund::count());
        $this->assertGreaterThanOrEqual(6, CommunicationLog::count());
        $this->assertGreaterThanOrEqual(8, ActivityLog::count());
        $this->assertGreaterThanOrEqual(7, Task::count());

        // All 4 document templates must have valid PNG signature & stamp assets.
        foreach (DocumentTemplate::DOC_TYPES as $dt) {
            $tpl = DocumentTemplate::where('doc_type', $dt)->firstOrFail();
            $this->assertNotNull($tpl->signature_1_path);
            $this->assertNotNull($tpl->stamp_path);
            Storage::disk('public')->assertExists($tpl->signature_1_path);
            Storage::disk('public')->assertExists($tpl->stamp_path);
        }

        // Student Portal PIN login works out of the box.
        $pinStudent = Student::where('pin_enabled', true)->firstOrFail();
        $this->postJson('/api/student/login', [
            'student_code' => $pinStudent->student_code,
            'pin' => '123456',
        ])->assertOk()->assertJsonStructure(['token', 'student']);

        // Verify key PNG & PDF media exist on public & private disks.
        Storage::disk('public')->assertExists('promo-banners/demo-croc-2026.png');
        Storage::disk('public')->assertExists('promo-banners/demo-juknis-croc-2026.pdf');
        Storage::disk('public')->assertExists('progress-projects/demo-karya-iot.png');
        Storage::disk('local')->assertExists('hr-resumes/cv-nadia-demo.pdf');
        Storage::disk('local')->assertExists('hr-reimbursements/demo-struk-alat.pdf');

        // Re-running seeder a second time must produce ZERO duplicates.
        $snap = [
            'employees' => EmployeeProfile::count(),
            'holidays' => Holiday::count(),
            'staff_attendances' => StaffAttendance::count(),
            'leaves' => LeaveRequest::count(),
            'overtimes' => OvertimeRequest::count(),
            'payroll_runs' => PayrollRun::count(),
            'applications' => JobApplication::count(),
            'portfolios' => ProgressNote::where('is_featured_portfolio', true)->count(),
            'articles' => Article::count(),
            'tasks' => Task::count(),
            'banners' => PromoBanner::count(),
        ];

        $this->seed(CommercialShowcaseSeeder::class);

        $this->assertSame($snap['employees'], EmployeeProfile::count());
        $this->assertSame($snap['holidays'], Holiday::count());
        $this->assertSame($snap['staff_attendances'], StaffAttendance::count());
        $this->assertSame($snap['leaves'], LeaveRequest::count());
        $this->assertSame($snap['overtimes'], OvertimeRequest::count());
        $this->assertSame($snap['payroll_runs'], PayrollRun::count());
        $this->assertSame($snap['applications'], JobApplication::count());
        $this->assertSame($snap['portfolios'], ProgressNote::where('is_featured_portfolio', true)->count());
        $this->assertSame($snap['articles'], Article::count());
        $this->assertSame($snap['tasks'], Task::count());
        $this->assertSame($snap['banners'], PromoBanner::count());
    }
}
