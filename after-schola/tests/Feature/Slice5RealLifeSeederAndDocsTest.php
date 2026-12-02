<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\EmployeeProfile;
use App\Models\Payment;
use App\Models\PayrollRun;
use App\Models\Program;
use App\Models\ProgressReport;
use App\Models\ReferenceSchool;
use App\Models\TrialSlot;
use App\Models\User;
use Database\Seeders\CommercialShowcaseSeeder;
use Database\Seeders\RegularDemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Slice5RealLifeSeederAndDocsTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_life_seeder_fills_all_tables_six_programs_gmail_six_roles_and_live_dates(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $this->seed(RoleSeeder::class);
        $this->seed(RegularDemoSeeder::class);
        $this->seed(CommercialShowcaseSeeder::class);

        // 1. 6+ active programs, 120 Bandung schools, & zero empty operational tables.
        $this->assertGreaterThanOrEqual(6, Program::where('is_active', true)->count());
        $this->assertGreaterThanOrEqual(100, ReferenceSchool::count());
        $this->assertGreaterThanOrEqual(3, DB::table('classrooms')->count());
        $this->assertGreaterThanOrEqual(2, DB::table('expo_reports')->count());
        $this->assertGreaterThanOrEqual(2, DB::table('hot_issues')->count());
        $this->assertGreaterThanOrEqual(1, DB::table('hot_issue_dismissals')->count());
        $this->assertGreaterThanOrEqual(6, DB::table('task_checklist_items')->count());
        $this->assertGreaterThanOrEqual(2, DB::table('task_dependencies')->count());
        $this->assertGreaterThanOrEqual(2, DB::table('task_attachments')->count());

        // 2. All 6 roles have real-life Gmail alias accounts with HR profiles for staff + rich data for +ortu & +trainer.
        $base = trim((string) env('DEMO_GMAIL', 'afterscholacreativor@gmail.com'));
        [$u, $h] = explode('@', $base, 2);

        $expectedRoles = [
            'admin' => 'management',
            'koordinator' => 'management',
            'keuangan' => 'finance',
            'hr' => 'hr',
            'trainer' => 'trainer',
            'dev' => 'developer',
            'ortu' => 'parent',
        ];
        foreach ($expectedRoles as $alias => $role) {
            $user = User::where('email', "{$u}+{$alias}@{$h}")->first();
            $this->assertNotNull($user, "Gmail user for {$alias} missing");
            $this->assertTrue($user->hasRole($role), "Expected {$alias} to have role {$role}");
            if ($role !== 'parent') {
                $this->assertNotNull(EmployeeProfile::where('user_id', $user->id)->first(), "EmployeeProfile missing for {$alias}");
            } else {
                $this->assertFalse($user->needsProfileCompletion());
            }
        }

        // +trainer has a live checked-in session today; +ortu has a published report with QR certificate.
        $gmailTrainer = User::where('email', "{$u}+trainer@{$h}")->firstOrFail();
        $this->assertGreaterThanOrEqual(1, DB::table('trainer_attendances')->where('trainer_id', $gmailTrainer->id)->count());
        $this->assertGreaterThanOrEqual(1, ProgressReport::where('certificate_code', 'like', 'AS-CERT-DEMO-NADIA-%')->count());

        // 3. Live data on current date/month.
        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $today = now($tz);
        $this->assertGreaterThanOrEqual(6, TrialSlot::bookable()->count());
        $this->assertGreaterThanOrEqual(1, ClassSession::whereDate('date', $today->toDateString())->count());
        $this->assertGreaterThanOrEqual(1, Payment::where('status', 'confirmed')->whereYear('confirmed_at', $today->year)->whereMonth('confirmed_at', $today->month)->count());
        $this->assertGreaterThanOrEqual(1, PayrollRun::where('period_month', $today->format('Y-m'))->count());
        $this->assertGreaterThanOrEqual(1, ProgressReport::where('status', 'ditinjau')->count());

        // 4. Re-running seeder stays 100% idempotent.
        $before = [
            'programs' => Program::count(),
            'schools' => ReferenceSchool::count(),
            'classrooms' => DB::table('classrooms')->count(),
            'expo' => DB::table('expo_reports')->count(),
            'hot_issues' => DB::table('hot_issues')->count(),
            'checklists' => DB::table('task_checklist_items')->count(),
            'deps' => DB::table('task_dependencies')->count(),
            'atts' => DB::table('task_attachments')->count(),
        ];
        $this->seed(CommercialShowcaseSeeder::class);
        $this->assertSame($before['programs'], Program::count());
        $this->assertSame($before['schools'], ReferenceSchool::count());
        $this->assertSame($before['classrooms'], DB::table('classrooms')->count());
        $this->assertSame($before['expo'], DB::table('expo_reports')->count());
        $this->assertSame($before['hot_issues'], DB::table('hot_issues')->count());
        $this->assertSame($before['checklists'], DB::table('task_checklist_items')->count());
        $this->assertSame($before['deps'], DB::table('task_dependencies')->count());
        $this->assertSame($before['atts'], DB::table('task_attachments')->count());
    }

    public function test_exact_four_universal_iso_documents_exist_and_are_strictly_clean(): void
    {
        $repoRoot = dirname(base_path());
        $officialFiles = [
            'README.md',
            'docs/PANDUAN-DEVELOPER-DAN-INSTALASI.md',
            'docs/BUKU-PANDUAN-DAN-SOP-PENGGUNAAN.md',
            'docs/PANDUAN-UJI-DAN-DEMO-SISTEM.md',
        ];

        $legacyRemoved = [
            'docs/PRD-Schola-Platform-Absensi_1.md',
            'docs/Fitur-per-Modul-After-Schola.md',
            'docs/CATATAN-DEVELOPER-AFTERSCHOLA_1.md',
            'docs/01-PRD-dan-Spesifikasi-Kebutuhan.md',
            'docs/02-Arsitektur-Sistem-dan-Spesifikasi-API.md',
            'docs/03-Panduan-Pengguna-dan-Operasional.md',
            'docs/04-Panduan-Deployment-Keamanan-dan-UAT.md',
        ];

        foreach ($legacyRemoved as $oldRel) {
            $this->assertFileDoesNotExist($repoRoot.DIRECTORY_SEPARATOR.$oldRel, "Legacy/duplicate doc should be removed: {$oldRel}");
        }

        $forbiddenPattern = '/(\bPatch\s*\d+|\bPR\s*#\d+|\bSlice\s*\d+|\b(?:BR|MGT|ORT|TRN|KEU|PUB|NFR|OQ|D)-\d{2}\b|\/c\/laragon|C:\\\\laragon|~\/bin\/|ikrombahari|afterscholacreativor|salzaf)/i';

        foreach ($officialFiles as $rel) {
            $path = $repoRoot.DIRECTORY_SEPARATOR.$rel;
            $this->assertFileExists($path, "Missing official doc: {$rel}");
            $content = (string) file_get_contents($path);
            $this->assertGreaterThan(1000, strlen($content), "Doc too short: {$rel}");
            $this->assertDoesNotMatchRegularExpression($forbiddenPattern, $content, "Forbidden internal/personal jargon found in {$rel}");
        }
    }
}
