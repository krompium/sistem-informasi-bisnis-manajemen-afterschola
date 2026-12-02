<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Branch;
use App\Models\BranchRoom;
use App\Models\ClassSession;
use App\Models\CommunicationLog;
use App\Models\Department;
use App\Models\DocumentTemplate;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use App\Models\Enrollment;
use App\Models\Holiday;
use App\Models\Invoice;
use App\Models\InvoiceRefund;
use App\Models\JobApplication;
use App\Models\JobPosition;
use App\Models\JobPosting;
use App\Models\KpiTemplate;
use App\Models\LearningModule;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\MakeupClassCredit;
use App\Models\ModuleSubmission;
use App\Models\OvertimeRequest;
use App\Models\PaymentGatewayTransaction;
use App\Models\PaymentSetting;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PerformanceReview;
use App\Models\Program;
use App\Models\ProgressNote;
use App\Models\ProgressReport;
use App\Models\Project;
use App\Models\PromoBanner;
use App\Models\Reimbursement;
use App\Models\SalaryStructure;
use App\Models\SchoolPartnershipInquiry;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentAbsenceNotice;
use App\Models\StudentAttendance;
use App\Models\Task;
use App\Models\TaskUpdate;
use App\Models\Team;
use App\Models\TrialWaitlist;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WorkShift;
use App\Support\BrandStudio;
use App\Support\OperationalPolicy;
use App\Support\PayrollCalculator;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Enterprise-grade, 100% idempotent demo & UAT showcase seeder for After Schola (Patch 01-23 + PR #7).
 * Populates rich, coherent Indonesian operational data across EVERY role, filter, status badge,
 * branch-isolation boundary (BDG vs JKT), 4 signed PDF templates, and downloadable media assets.
 *
 * Run AFTER RoleSeeder & RegularDemoSeeder on LOCAL / STAGING DEMO environments ONLY.
 */
class CommercialShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        if (Program::count() === 0 && class_exists(RegularDemoSeeder::class)) {
            $this->call(RegularDemoSeeder::class);
        }
        if (class_exists(ReferenceSchoolSeeder::class)) {
            $this->call(ReferenceSchoolSeeder::class);
        }

        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $today = now($tz);
        $year = (int) $today->format('Y');

        // ------------------------------------------------------------------
        // 0. Generate realistic PNG visuals (DomPDF & browser native) + valid PDFs
        // ------------------------------------------------------------------
        $this->seedRichMediaAssets();

        // ------------------------------------------------------------------
        // 1. Branches (Bandung + Jakarta with Rich Photos, Hours, Maps & Geofence)
        // ------------------------------------------------------------------
        $bdg = Branch::where('code', 'BDG')->first()
            ?? Branch::firstOrCreate(['code' => 'BDG'], [
                'name' => 'Cabang Bandung',
                'address' => 'Jl. Cisaranten Wetan No. 167 A, Kec. Cinambo, Kota Bandung',
                'is_active' => true,
            ]);
        $jkt = Branch::where('code', 'JKT')->first()
            ?? Branch::firstOrCreate(['code' => 'JKT'], [
                'name' => 'Cabang Jakarta',
                'address' => 'Jl. Kemang Raya No. 28, Kec. Mampang Prapatan, Jakarta Selatan',
                'is_active' => true,
            ]);

        $bdg->update([
            'latitude' => -6.9218400,
            'longitude' => 107.6947100,
            'geofence_radius_meters' => 200,
            'photo_path' => $bdg->photo_path ?: 'branch-assets/demo-branch-bdg.png',
            'maps_url' => $bdg->maps_url ?: 'https://maps.google.com/?q=-6.92184,107.69471',
            'operating_hours' => $bdg->operating_hours ?: 'Selasa–Minggu, 09:00–18:00 WIB',
            'whatsapp_number' => $bdg->whatsapp_number ?: '6282338089915',
        ]);
        $jkt->update([
            'latitude' => -6.2607100,
            'longitude' => 106.8132900,
            'geofence_radius_meters' => 200,
            'photo_path' => $jkt->photo_path ?: 'branch-assets/demo-branch-jkt.png',
            'maps_url' => $jkt->maps_url ?: 'https://maps.google.com/?q=-6.26071,106.81329',
            'operating_hours' => $jkt->operating_hours ?: 'Selasa–Minggu, 09:00–18:00 WIB',
            'whatsapp_number' => $jkt->whatsapp_number ?: '6282338089916',
        ]);

        // Payment instructions & bank account (so manual transfer box on Parent Portal is never blank)
        $paySetting = PaymentSetting::current();
        if (! $paySetting->bank_account || ! $paySetting->payment_instructions) {
            $paySetting->update([
                'bank_account' => 'BCA 777-8899-001 a.n. Yayasan After Schola Indonesia',
                'payment_instructions' => "1. Utamakan tombol Bayar Instan (QRIS / Virtual Account) untuk verifikasi otomatis.\n2. Bila transfer manual ke BCA di atas, cantumkan Nomor Invoice pada berita transfer lalu unggah bukti foto.\n3. Konfirmasi transfer manual diproses maksimal 4 jam kerja.",
            ]);
        }

        // ------------------------------------------------------------------
        // 2. Demo Internal Accounts (HR HQ, HR Bandung, Developer; password: password)
        // ------------------------------------------------------------------
        $hrHq = User::firstOrCreate(['email' => 'hr@demo.id'], [
            'name' => 'Sinta Dewi (HR Pusat)',
            'phone' => '08121000001',
            'password' => Hash::make('password'),
            'is_active' => true,
            'branch_scope' => 'all',
        ]);
        $hrHq->syncRoles(['hr']);

        $hrBdg = User::firstOrCreate(['email' => 'hr.bdg@demo.id'], [
            'name' => 'Dina Kusuma (HR Bandung)',
            'phone' => '08121000002',
            'password' => Hash::make('password'),
            'is_active' => true,
            'branch_scope' => 'assigned',
        ]);
        $hrBdg->syncRoles(['hr']);
        $hrBdg->branches()->sync([$bdg->id]);

        $dev = User::firstOrCreate(['email' => 'dev@demo.id'], [
            'name' => 'Rizky Pratama (Developer)',
            'phone' => '08121000003',
            'password' => Hash::make('password'),
            'is_active' => true,
            'branch_scope' => 'all',
        ]);
        $dev->syncRoles(['developer']);

        $adminUser = User::where('email', 'admin@demo.id')->first() ?? $hrHq;
        $pimpinanUser = User::where('email', 'pimpinan@demo.id')->first();
        $koordUser = User::where('email', 'koordinator@demo.id')->first();
        $pendaftaranUser = User::where('email', 'pendaftaran@demo.id')->first();
        $financeUser = User::where('email', 'keuangan@demo.id')->first();
        $trainer1 = User::where('email', 'trainer1@demo.id')->first() ?? User::role('trainer')->first();
        $trainer4 = User::where('email', 'trainer4@demo.id')->first();

        // ------------------------------------------------------------------
        // 3. Complete HR Org Structure (4 Depts, 7 Positions, 3 Shifts, 4 Leave Types, 4 KPIs)
        // ------------------------------------------------------------------
        $deptAcad = Department::firstOrCreate(['code' => 'ACAD'], ['name' => 'Akademik & Pengajar', 'description' => 'Tim Trainer Coding, Robotik, Bahasa & Kurikulum']);
        $deptOps = Department::firstOrCreate(['code' => 'OPS'], ['name' => 'Operasional, Keuangan & HR', 'description' => 'Tim Administrasi Cabang, Keuangan & SDM']);
        $deptMkt = Department::firstOrCreate(['code' => 'MKT'], ['name' => 'Marketing & Kemitraan', 'description' => 'Tim Promosi, Event CROC, Leads & Kemitraan Sekolah B2B']);
        $deptTech = Department::firstOrCreate(['code' => 'TECH'], ['name' => 'Teknologi & Produk', 'description' => 'Tim Engineering Platform Digital After Schola']);

        $posTrnSr = JobPosition::firstOrCreate(['code' => 'TRN-SR'], ['department_id' => $deptAcad->id, 'title' => 'Senior Coding Trainer', 'level' => 'senior']);
        $posCoord = JobPosition::firstOrCreate(['code' => 'ACAD-COORD'], ['department_id' => $deptAcad->id, 'title' => 'Koordinator Akademik', 'level' => 'lead']);
        $posHr = JobPosition::firstOrCreate(['code' => 'HR-SPEC'], ['department_id' => $deptOps->id, 'title' => 'HR & Payroll Specialist', 'level' => 'staff']);
        $posFin = JobPosition::firstOrCreate(['code' => 'FIN-STAFF'], ['department_id' => $deptOps->id, 'title' => 'Finance & Accounting Staff', 'level' => 'staff']);
        $posOpsLead = JobPosition::firstOrCreate(['code' => 'OPS-MGR'], ['department_id' => $deptOps->id, 'title' => 'Branch & Operations Manager', 'level' => 'manager']);
        $posMkt = JobPosition::firstOrCreate(['code' => 'MKT-ADM'], ['department_id' => $deptMkt->id, 'title' => 'Admission & Partnership Executive', 'level' => 'staff']);
        $posDev = JobPosition::firstOrCreate(['code' => 'DEV-FS'], ['department_id' => $deptTech->id, 'title' => 'Fullstack Software Engineer', 'level' => 'senior']);

        $shiftPagi = WorkShift::firstOrCreate(['code' => 'SHIFT-PAGI'], ['branch_id' => null, 'name' => 'Shift Reguler Pagi', 'start_time' => '08:30', 'end_time' => '17:00', 'late_tolerance_minutes' => 15]);
        $shiftSiang = WorkShift::firstOrCreate(['code' => 'SHIFT-SIANG'], ['branch_id' => $bdg->id, 'name' => 'Shift Kelas Sore Bandung', 'start_time' => '12:30', 'end_time' => '20:30', 'late_tolerance_minutes' => 15]);
        $shiftJkt = WorkShift::firstOrCreate(['code' => 'SHIFT-JKT'], ['branch_id' => $jkt->id, 'name' => 'Shift Operasional Jakarta', 'start_time' => '09:00', 'end_time' => '17:30', 'late_tolerance_minutes' => 15]);

        $annualLeave = LeaveType::firstOrCreate(['code' => 'ANNUAL'], ['name' => 'Cuti Tahunan', 'default_annual_quota' => 12, 'is_paid' => true, 'requires_attachment' => false]);
        $sickLeave = LeaveType::firstOrCreate(['code' => 'SICK'], ['name' => 'Izin Sakit (Surat Dokter)', 'default_annual_quota' => 0, 'is_paid' => true, 'requires_attachment' => true]);
        $unpaidLeave = LeaveType::firstOrCreate(['code' => 'UNPAID'], ['name' => 'Cuti Tanpa Bayar (Unpaid)', 'default_annual_quota' => 0, 'is_paid' => false, 'requires_attachment' => false]);
        LeaveType::firstOrCreate(['code' => 'MATERNITY'], ['name' => 'Cuti Melahirkan / Keluarga Inti', 'default_annual_quota' => 90, 'is_paid' => true, 'requires_attachment' => true]);

        $kpiTeach = KpiTemplate::firstOrCreate(['code' => 'KPI-TEACH'], ['department_id' => $deptAcad->id, 'name' => 'Kualitas Pengajaran & Proyek Siswa', 'weight_percent' => 40, 'max_score' => 100, 'metric_source' => 'manual']);
        $kpiPunct = KpiTemplate::firstOrCreate(['code' => 'KPI-PUNCT'], ['department_id' => $deptAcad->id, 'name' => 'Ketepatan Check-In Sesi', 'weight_percent' => 30, 'max_score' => 100, 'metric_source' => 'trainer_punctuality']);
        $kpiStudent = KpiTemplate::firstOrCreate(['code' => 'KPI-STUD'], ['department_id' => $deptAcad->id, 'name' => 'Tingkat Kehadiran & Retensi Siswa', 'weight_percent' => 30, 'max_score' => 100, 'metric_source' => 'student_attendance']);
        KpiTemplate::firstOrCreate(['code' => 'KPI-STAFF'], ['department_id' => $deptOps->id, 'name' => 'Kedisiplinan Absensi & SLA Operasional', 'weight_percent' => 100, 'max_score' => 100, 'metric_source' => 'staff_attendance']);

        // ------------------------------------------------------------------
        // 4. Employee Profiles for EVERY Internal Demo Account (Zero empty /ess screens!)
        // ------------------------------------------------------------------
        $staffSpecs = [
            [$trainer1, $bdg, $deptAcad, $posTrnSr, $shiftSiang, 'EMP-BDG-001', 'pkwt', '2025-06-01', 'K/1', 'BCA', '7771234567', 6500000, 1000000, 500000, 500000, 125000, 75000, 150000, 15],
            [$trainer4, $jkt, $deptAcad, $posTrnSr, $shiftJkt, 'EMP-JKT-001', 'mitra_trainer', '2026-02-01', 'TK/0', 'Mandiri', '13000998877', 0, 0, 0, 0, 135000, 80000, 160000, 22],
            [$hrHq, $bdg, $deptOps, $posHr, $shiftPagi, 'EMP-HQ-001', 'pkwtt', '2024-01-15', 'TK/0', 'BCA', '7770001112', 7500000, 1000000, 400000, 400000, 0, 0, 0, null],
            [$hrBdg, $bdg, $deptOps, $posHr, $shiftPagi, 'EMP-BDG-002', 'pkwt', '2025-09-01', 'TK/0', 'BCA', '7770002223', 5500000, 500000, 350000, 350000, 0, 0, 0, 25],
            [$financeUser, $bdg, $deptOps, $posFin, $shiftPagi, 'EMP-FIN-001', 'pkwtt', '2024-06-01', 'K/0', 'BCA', '7770005556', 6800000, 900000, 400000, 400000, 0, 0, 0, null],
            [$koordUser, $bdg, $deptAcad, $posCoord, $shiftPagi, 'EMP-ACD-001', 'pkwtt', '2024-03-01', 'K/1', 'Mandiri', '13000445566', 7200000, 1200000, 450000, 450000, 130000, 80000, 150000, null],
            [$pendaftaranUser, $bdg, $deptMkt, $posMkt, $shiftPagi, 'EMP-MKT-001', 'pkwt', '2025-04-01', 'TK/0', 'BRI', '012301004455', 5200000, 600000, 350000, 350000, 0, 0, 0, null],
            [$adminUser, $bdg, $deptOps, $posOpsLead, $shiftPagi, 'EMP-ADM-001', 'pkwtt', '2023-08-01', 'K/2', 'BCA', '7770008881', 9000000, 1500000, 500000, 500000, 0, 0, 0, null],
            [$pimpinanUser, $bdg, $deptOps, $posOpsLead, $shiftPagi, 'EMP-DIR-001', 'pkwtt', '2023-01-01', 'K/2', 'BCA', '7770000001', 12000000, 2500000, 600000, 600000, 0, 0, 0, null],
            [$dev, $bdg, $deptTech, $posDev, $shiftPagi, 'EMP-DEV-001', 'pkwtt', '2025-01-10', 'TK/0', 'BCA', '7770009998', 8500000, 1000000, 400000, 400000, 0, 0, 0, null],
        ];

        $profiles = [];
        foreach ($staffSpecs as $idx => $sp) {
            [$userObj, $br, $dept, $pos, $shift, $code, $type, $joinDate, $ptkp, $bank, $accNo, $base, $fixed, $trans, $meal, $rUtama, $rAsisten, $rPengganti, $expDays] = $sp;
            if (! $userObj) {
                continue;
            }
            $emp = EmployeeProfile::firstOrCreate(['user_id' => $userObj->id], [
                'branch_id' => $br->id,
                'department_id' => $dept->id,
                'job_position_id' => $pos->id,
                'work_shift_id' => $shift->id,
                'employee_code' => $code,
                'employment_type' => $type,
                'employment_status' => 'aktif',
                'join_date' => $joinDate,
                'nik' => '327301100595'.str_pad((string) ($idx + 1), 4, '0', STR_PAD_LEFT),
                'npwp' => '09.254.294.'.($idx + 1).'-429.000',
                'ptkp_status' => $ptkp,
                'bank_name' => $bank,
                'bank_account_number' => $accNo,
                'bank_account_holder' => $userObj->name,
                'emergency_contact_name' => 'Keluarga '.$userObj->name,
                'emergency_contact_phone' => '081322000'.str_pad((string) ($idx + 10), 3, '0', STR_PAD_LEFT),
                'address' => $br->code === 'JKT' ? 'Jakarta Selatan' : 'Kota Bandung, Jawa Barat',
            ]);
            $profiles[$code] = $emp;

            SalaryStructure::firstOrCreate(['employee_profile_id' => $emp->id], [
                'base_salary' => $base,
                'fixed_allowance' => $fixed,
                'transport_allowance' => $trans,
                'meal_allowance' => $meal,
                'session_rate_utama' => $rUtama,
                'session_rate_asisten' => $rAsisten,
                'session_rate_pengganti' => $rPengganti,
                'bpjs_kesehatan_enrolled' => $type !== 'mitra_trainer',
                'bpjs_tk_enrolled' => $type !== 'mitra_trainer',
            ]);

            EmploymentContract::firstOrCreate(['contract_number' => strtoupper($type).'/'.$br->code.'/'.$year.'/'.str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT)], [
                'employee_profile_id' => $emp->id,
                'contract_type' => $type,
                'start_date' => $joinDate,
                'end_date' => $expDays !== null ? $today->copy()->addDays($expDays)->toDateString() : ($type === 'pkwt' ? $today->copy()->addMonths(8)->toDateString() : null),
                'base_salary' => $base,
                'status' => 'active',
                'document_path' => 'hr-documents/demo-kontrak-kerja.pdf',
                'created_by' => $hrHq->id,
            ]);

            LeaveBalance::firstOrCreate(
                ['employee_profile_id' => $emp->id, 'leave_type_id' => $annualLeave->id, 'year' => $year],
                ['allocated_days' => 12, 'used_days' => $code === 'EMP-BDG-001' ? 3 : 1]
            );
        }

        $empTrainer1 = $profiles['EMP-BDG-001'] ?? null;
        $empTrainerJkt = $profiles['EMP-JKT-001'] ?? null;
        $empHrHq = $profiles['EMP-HQ-001'] ?? null;
        $empHrBdg = $profiles['EMP-BDG-002'] ?? null;
        $empFin = $profiles['EMP-FIN-001'] ?? null;
        $empDev = $profiles['EMP-DEV-001'] ?? null;

        // Private HR documents on trainer1 & HR HQ for instant download demo
        foreach (array_filter([$empTrainer1, $empHrHq]) as $empObj) {
            EmployeeDocument::firstOrCreate(
                ['employee_profile_id' => $empObj->id, 'category' => 'ktp'],
                ['title' => 'Scan e-KTP '.$empObj->employee_code, 'file_path' => 'hr-documents/demo-ktp-karyawan.pdf', 'uploaded_by' => $hrHq->id]
            );
            EmployeeDocument::firstOrCreate(
                ['employee_profile_id' => $empObj->id, 'category' => 'npwp'],
                ['title' => 'Kartu NPWP '.$empObj->employee_code, 'file_path' => 'hr-documents/demo-npwp-karyawan.pdf', 'uploaded_by' => $hrHq->id]
            );
        }

        // ------------------------------------------------------------------
        // 5. Branch Rooms (4 Labs) & Indonesian National Holidays (5 Dates)
        // ------------------------------------------------------------------
        $labBdg1 = BranchRoom::firstOrCreate(['branch_id' => $bdg->id, 'code' => 'LAB-BDG-1'], ['name' => 'Lab Coding & Scratch 1', 'capacity' => 12, 'is_active' => true]);
        BranchRoom::firstOrCreate(['branch_id' => $bdg->id, 'code' => 'LAB-BDG-2'], ['name' => 'Lab Robotika & IoT', 'capacity' => 10, 'is_active' => true]);
        BranchRoom::firstOrCreate(['branch_id' => $jkt->id, 'code' => 'LAB-JKT-1'], ['name' => 'Studio Coding Kemang', 'capacity' => 12, 'is_active' => true]);
        BranchRoom::firstOrCreate(['branch_id' => $jkt->id, 'code' => 'LAB-JKT-2'], ['name' => 'Ruang AI & Python Kemang', 'capacity' => 10, 'is_active' => true]);

        foreach ([
            [$year.'-12-25', null, 'Hari Raya Natal', true],
            [($year + 1).'-01-01', null, 'Tahun Baru Masehi', true],
            [($year + 1).'-02-17', null, 'Tahun Baru Imlek', true],
            [($year + 1).'-05-02', null, 'Hari Pendidikan Nasional (Workshop Internal)', true],
            [$year.'-12-31', $bdg->id, 'Cuti Bersama Tutup Tahun Cabang Bandung', false],
        ] as [$hDate, $hBranch, $hName, $isNat]) {
            $exists = Holiday::whereDate('date', $hDate)
                ->when($hBranch === null, fn ($q) => $q->whereNull('branch_id'), fn ($q) => $q->where('branch_id', $hBranch))
                ->exists();
            if (! $exists) {
                Holiday::create(['date' => $hDate, 'branch_id' => $hBranch, 'name' => $hName, 'is_national' => $isNat]);
            }
        }

        // ------------------------------------------------------------------
        // 6. Rich Programs (Cover PNG + Silabus PDF + Metadata) & LMS Curriculum (6 Modules)
        // ------------------------------------------------------------------
        $programs = Program::with('levels')->orderBy('id')->get();
        $programMeta = [
            ['Coding', '7-12 thn', 'Scratch 3.0 & Blockly', 'Mini Game 2D Interaktif + Demo', 'program-assets/demo-prog-coding.png', 'program-assets/demo-silabus-coding.pdf', 'https://youtu.be/afterschola-coding'],
            ['Robotik', '9-15 thn', 'Arduino UNO, Micro:bit & Sensor', 'Smart Plant Watering IoT Prototype', 'program-assets/demo-prog-robotik.png', 'program-assets/demo-silabus-robotik.pdf', 'https://youtu.be/afterschola-robotik'],
            ['Bahasa Inggris', '7-14 thn', 'Brain-Based Conversation Cards', 'Storytelling Presentation Video', 'program-assets/demo-prog-english.png', 'program-assets/demo-silabus-coding.pdf', 'https://youtu.be/afterschola-english'],
            ['Public Speaking', '8-16 thn', 'Studio Mic & Storytelling Deck', 'Mini Podcast Episode Karya Siswa', 'program-assets/demo-prog-speaking.png', 'program-assets/demo-silabus-robotik.pdf', 'https://youtu.be/afterschola-speaking'],
        ];
        foreach ($programs as $pIdx => $prog) {
            $m = $programMeta[$pIdx % count($programMeta)];
            $prog->update([
                'cluster' => $prog->cluster ?: $m[0],
                'age_range' => $prog->age_range ?: $m[1],
                'tools_used' => $prog->tools_used ?: $m[2],
                'capstone_project' => $prog->capstone_project ?: $m[3],
                'cover_image_path' => $prog->cover_image_path ?: $m[4],
                'syllabus_pdf_path' => $prog->syllabus_pdf_path ?: $m[5],
                'promo_video_url' => $prog->promo_video_url ?: $m[6],
                'duration_minutes' => $prog->duration_minutes ?: 90,
                'sessions_quota' => $prog->sessions_quota ?: 8,
            ]);
        }

        // Find active enrollments so LMS modules & student portal align with Hana / active students
        $activeEnrollments = Enrollment::where('status', 'aktif')
            ->with(['student.parent', 'classGroup.level', 'classGroup.program'])
            ->orderBy('id')
            ->get();
        $activeEnrollment = $activeEnrollments->first();
        $program = $activeEnrollment?->classGroup?->program ?? $programs->first();
        $level = $activeEnrollment?->classGroup?->level ?? $program?->levels?->first();

        $mods = [];
        if ($level) {
            $modDefs = [
                [1, 'Modul 1: Logika Algoritma & Animasi Roket', 'Scratch 3.0', 'Memahami urutan perintah (sequence), loop, dan event lewat animasi roket.', 'https://scratch.mit.edu/ideas', 'lms-materials/demo-slide-modul-1.pdf', 'lms-materials/demo-starter-modul-1.pdf', 'https://youtu.be/afterschola-mod1', 'Buat animasi roket meluncur ke bulan lalu kirim link proyek Scratch kamu!'],
                [2, 'Modul 2: Mini Game Tangkap Bintang', 'Scratch 3.0', 'Menggunakan variabel skor, percabangan if-else, dan deteksi tabrakan objek.', 'https://scratch.mit.edu/explore/projects/games', 'lms-materials/demo-slide-modul-2.pdf', 'lms-materials/demo-starter-modul-2.pdf', 'https://youtu.be/afterschola-mod2', 'Buat game menangkap bintang dengan skor tertinggi lalu kumpulkan link demonya.'],
                [3, 'Modul 3: Sistem Nyawa, Level & Efek Suara', 'Scratch 3.0', 'Menambahkan state game over, multi-level rintangan, dan efek audio interaktif.', 'https://scratch.mit.edu/ideas', 'lms-materials/demo-slide-modul-1.pdf', 'lms-materials/demo-starter-modul-1.pdf', 'https://youtu.be/afterschola-mod3', 'Tambahkan minimal 2 level dan sistem 3 nyawa pada game buatanmu.'],
                [4, 'Modul 4: Proyek Akhir & Presentasi Karya', 'Scratch 3.0 & Canva', 'Menyempurnakan game orisinal untuk ditampilkan di Galeri Karya After Schola.', 'https://scratch.mit.edu/ideas', 'lms-materials/demo-slide-modul-2.pdf', 'lms-materials/demo-starter-modul-2.pdf', 'https://youtu.be/afterschola-mod4', 'Kumpulkan tautan final game orisinalmu untuk dipresentasikan minggu depan!'],
            ];
            foreach ($modDefs as [$order, $title, $tools, $sum, $url, $slide, $starter, $vid, $prompt]) {
                $mods[$order] = LearningModule::firstOrCreate(
                    ['program_level_id' => $level->id, 'sort_order' => $order],
                    [
                        'title' => $title, 'tools_used' => $tools, 'summary' => $sum,
                        'material_url' => $url, 'slide_pdf_path' => $slide, 'starter_file_path' => $starter,
                        'video_url' => $vid, 'assignment_prompt' => $prompt,
                        'estimated_minutes' => 90, 'is_published' => true,
                    ]
                );
            }
        }

        // Ensure EVERY active ProgramLevel has at least 2 published LMS modules so Portal Siswa & /portal/materi are never empty!
        foreach ($programs->flatMap->levels as $anyLevel) {
            if (LearningModule::where('program_level_id', $anyLevel->id)->count() === 0) {
                LearningModule::create([
                    'program_level_id' => $anyLevel->id, 'sort_order' => 1,
                    'title' => 'Modul 1: Dasar & Latihan Mandiri '.$anyLevel->name,
                    'tools_used' => 'Scratch / Web / Worksheet',
                    'summary' => 'Materi pengantar dan latihan proyek pertama untuk level '.$anyLevel->name.'.',
                    'material_url' => 'https://scratch.mit.edu/ideas',
                    'slide_pdf_path' => 'lms-materials/demo-slide-modul-1.pdf',
                    'assignment_prompt' => 'Selesaikan latihan modul 1 dan kumpulkan link/foto hasil karyamu!',
                    'estimated_minutes' => 90, 'is_published' => true,
                ]);
            }
        }

        // Seed 1 demo partner school assigned to trainer1 so Laporan Ekspo has an active school choice.
        if ($trainer1 && class_exists(\App\Models\School::class)) {
            $demoSchool = \App\Models\School::firstOrCreate(
                ['name' => 'SD Salman Al Farisi Bandung'],
                ['address' => 'Jl. Tubagus Ismail VIII, Bandung', 'pic_name' => 'Ibu Ratna', 'pic_phone' => '081277766655']
            );
            $trainer1->assignedSchools()->syncWithoutDetaching([$demoSchool->id]);
        }

        // Add 2 extra modules on a second program level so /management/lms-modul looks like a rich curriculum
        $secondLevel = $programs->flatMap->levels->first(fn ($l) => ! $level || $l->id !== $level->id);
        if ($secondLevel) {
            LearningModule::firstOrCreate(['program_level_id' => $secondLevel->id, 'sort_order' => 1], [
                'title' => 'Modul 1: Pengenalan Sensor Ultrasonik & LED',
                'tools_used' => 'Arduino UNO & Tinkercad',
                'summary' => 'Merakit rangkaian LED dan membaca jarak objek menggunakan sensor HC-SR04.',
                'material_url' => 'https://www.tinkercad.com/circuits',
                'slide_pdf_path' => 'lms-materials/demo-slide-modul-1.pdf',
                'assignment_prompt' => 'Simulasikan lampu peringatan otomatis saat objek berjarak < 20 cm.',
                'estimated_minutes' => 90,
                'is_published' => true,
            ]);
            LearningModule::firstOrCreate(['program_level_id' => $secondLevel->id, 'sort_order' => 2], [
                'title' => 'Modul 2: Smart Plant Watering Otomatis',
                'tools_used' => 'Arduino UNO & Soil Sensor',
                'summary' => 'Mengendalikan pompa air mini berdasarkan pembacaan sensor kelembapan tanah.',
                'material_url' => 'https://www.tinkercad.com/circuits',
                'slide_pdf_path' => 'lms-materials/demo-slide-modul-2.pdf',
                'assignment_prompt' => 'Kumpulkan foto rangkaian atau tautan simulasi penyiram tanaman otomatis.',
                'estimated_minutes' => 90,
                'is_published' => true,
            ]);
        }

        // ------------------------------------------------------------------
        // 7. Student Portal PIN (2 Students), 4-State Attendance, Make-Up Credits,
        //    3 LMS Submission States & 5-Category Portfolio Showcase (/karya)
        // ------------------------------------------------------------------
        $demoStudents = $activeEnrollments->pluck('student')->filter()->unique('id')->take(2)->values();
        if ($demoStudents->isEmpty()) {
            $fallbackStd = Student::whereNotNull('parent_id')->first();
            if ($fallbackStd) {
                $demoStudents = collect([$fallbackStd]);
            }
        }
        foreach ($demoStudents as $sIdx => $stdObj) {
            $desired = 'AS-STD-'.str_pad((string) ($sIdx + 1), 4, '0', STR_PAD_LEFT);
            $taken = Student::where('student_code', $desired)->where('id', '!=', $stdObj->id)->exists();
            $stdObj->update([
                'student_code' => $stdObj->student_code ?: ($taken ? 'AS-STD-'.str_pad((string) $stdObj->id, 4, '0', STR_PAD_LEFT) : $desired),
                'pin_hash' => Hash::make('123456'),
                'pin_enabled' => true,
            ]);
        }
        $demoStudent = $demoStudents->first();

        $upcomingSession = null;
        if ($activeEnrollment && $trainer1) {
            // Ensure at least 1 regular session exists TODAY so Trainer Dashboard & Attendance Today are alive!
            $todaySessExists = ClassSession::where('class_group_id', $activeEnrollment->class_group_id)
                ->whereDate('date', $today->toDateString())
                ->exists();
            if (! $todaySessExists) {
                $nextMeetingToday = (int) ClassSession::where('class_group_id', $activeEnrollment->class_group_id)->max('meeting_no') + 1;
                ClassSession::create([
                    'class_group_id' => $activeEnrollment->class_group_id,
                    'trainer_id' => $trainer1->id,
                    'date' => $today->toDateString(),
                    'start_time' => '15:00',
                    'end_time' => '16:30',
                    'meeting_no' => max(1, $nextMeetingToday),
                    'mode' => 'onsite',
                    'branch_room_id' => $labBdg1->id,
                    'meeting_url' => 'https://meet.google.com/afterschola-today-live',
                    'material_url' => 'https://scratch.mit.edu/ideas',
                    'note' => 'Sesi live hari ini (siap uji absensi 4 status & check-in trainer).',
                ]);
            }
            $upcomingSession = ClassSession::where('class_group_id', $activeEnrollment->class_group_id)
                ->whereDate('date', '>=', $today->copy()->addDays(1)->toDateString())
                ->orderBy('date')
                ->first();

            if (! $upcomingSession) {
                $nextNo = (int) ClassSession::where('class_group_id', $activeEnrollment->class_group_id)->max('meeting_no') + 1;
                $upcomingSession = ClassSession::create([
                    'class_group_id' => $activeEnrollment->class_group_id,
                    'trainer_id' => $trainer1->id,
                    'date' => $today->copy()->addDays(3)->toDateString(),
                    'start_time' => '15:00',
                    'end_time' => '16:30',
                    'meeting_no' => max(1, $nextNo),
                    'mode' => 'onsite',
                    'branch_room_id' => $labBdg1->id,
                    'meeting_url' => 'https://meet.google.com/afterschola-demo-class',
                    'material_url' => 'https://scratch.mit.edu/ideas',
                    'note' => 'Sesi demo terintegrasi (cek badge izin ortu, absensi 4-status & ruangan lab).',
                ]);
            } else {
                $upcomingSession->update([
                    'meeting_url' => $upcomingSession->meeting_url ?: 'https://meet.google.com/afterschola-demo-class',
                    'material_url' => $upcomingSession->material_url ?: 'https://scratch.mit.edu/ideas',
                    'branch_room_id' => $upcomingSession->mode === 'onsite' ? ($upcomingSession->branch_room_id ?: $labBdg1->id) : null,
                ]);
            }

            // 4-state attendance streak-freeze demo (hadir, hadir, sakit [freeze], hadir)
            if ($demoStudent) {
                $pastSessions = ClassSession::where('class_group_id', $activeEnrollment->class_group_id)
                    ->whereDate('date', '<=', $today->toDateString())
                    ->orderBy('date')
                    ->take(4)
                    ->get();
                $statuses = ['hadir', 'hadir', 'sakit', 'hadir'];
                foreach ($pastSessions as $pIdx => $ps) {
                    $st = $statuses[$pIdx % count($statuses)];
                    StudentAttendance::firstOrCreate(
                        ['class_session_id' => $ps->id, 'student_id' => $demoStudent->id],
                        ['is_present' => $st === 'hadir', 'attendance_status' => $st, 'note' => $st === 'sakit' ? 'Izin demam ringan (Streak Freeze aktif)' : null]
                    );
                }
            }

            // Absence notice + 3 Make-Up Class Credits across statuses (available, scheduled, used)
            if ($demoStudent && $demoStudent->parent_id) {
                $notice = StudentAbsenceNotice::firstOrCreate(
                    ['class_session_id' => $upcomingSession->id, 'student_id' => $demoStudent->id],
                    [
                        'parent_id' => $demoStudent->parent_id,
                        'reason_type' => 'sakit',
                        'reason' => 'Izin demam ringan (badge kuning otomatis tampil di layar absensi Trainer).',
                        'status' => 'submitted',
                    ]
                );
                MakeupClassCredit::firstOrCreate(
                    ['absence_notice_id' => $notice->id],
                    [
                        'student_id' => $demoStudent->id,
                        'branch_id' => $activeEnrollment->classGroup->branch_id,
                        'source_session_id' => $upcomingSession->id,
                        'status' => 'available',
                        'expires_at' => $today->copy()->addDays(60)->toDateString(),
                        'notes' => 'Kredit pengganti otomatis dari izin sakit H-4 jam.',
                    ]
                );
                MakeupClassCredit::firstOrCreate(
                    ['student_id' => $demoStudent->id, 'status' => 'scheduled', 'notes' => 'Terjadwal sit-in kelas paralel Sabtu pagi.'],
                    [
                        'branch_id' => $activeEnrollment->classGroup->branch_id,
                        'source_session_id' => $upcomingSession->id,
                        'makeup_session_id' => $upcomingSession->id,
                        'expires_at' => $today->copy()->addDays(45)->toDateString(),
                        'scheduled_by' => $koordUser?->id ?? $adminUser->id,
                    ]
                );
                MakeupClassCredit::firstOrCreate(
                    ['student_id' => $demoStudent->id, 'status' => 'used', 'notes' => 'Sesi pengganti selesai diikuti minggu lalu.'],
                    [
                        'branch_id' => $activeEnrollment->classGroup->branch_id,
                        'source_session_id' => $upcomingSession->id,
                        'expires_at' => $today->copy()->addDays(30)->toDateString(),
                        'scheduled_by' => $koordUser?->id ?? $adminUser->id,
                    ]
                );
            }

            // 3 LMS Submission states (Modul 1: reviewed 95, Modul 2: submitted, Modul 3: needs_revision; Modul 4: open for live submission)
            if ($demoStudent && isset($mods[1], $mods[2], $mods[3])) {
                ModuleSubmission::firstOrCreate(
                    ['learning_module_id' => $mods[1]->id, 'enrollment_id' => $activeEnrollment->id],
                    [
                        'student_id' => $demoStudent->id,
                        'submission_url' => 'https://scratch.mit.edu/projects/10128407/',
                        'student_note' => 'Animasi roket meluncur ke bulan sudah selesai!',
                        'status' => 'reviewed',
                        'score' => 95,
                        'trainer_feedback' => 'Kreatif sekali! Urutan blok event dan efek suara sangat rapi.',
                        'reviewed_by' => $trainer1->id,
                        'reviewed_at' => now()->subDays(4),
                    ]
                );
                ModuleSubmission::firstOrCreate(
                    ['learning_module_id' => $mods[2]->id, 'enrollment_id' => $activeEnrollment->id],
                    [
                        'student_id' => $demoStudent->id,
                        'submission_url' => 'https://scratch.mit.edu/projects/20250101/',
                        'student_note' => 'Game tangkap bintang siap dinilai Kak Trainer!',
                        'status' => 'submitted',
                    ]
                );
                ModuleSubmission::firstOrCreate(
                    ['learning_module_id' => $mods[3]->id, 'enrollment_id' => $activeEnrollment->id],
                    [
                        'student_id' => $demoStudent->id,
                        'submission_url' => 'https://scratch.mit.edu/projects/20250303/',
                        'student_note' => 'Sudah tambah 2 level tapi nyawa belum reset saat klik bendera hijau.',
                        'status' => 'needs_revision',
                        'score' => 78,
                        'trainer_feedback' => 'Bagus! Tinggal tambahkan blok "set nyawa to 3" di bawah "when green flag clicked" ya.',
                        'reviewed_by' => $trainer1->id,
                        'reviewed_at' => now()->subDay(),
                    ]
                );
            }
        }

        // Student Portfolio Showcase (/karya): 5 featured works covering ALL 5 categories + 1 unfeatured draft
        if ($demoStudent) {
            $anySession = $upcomingSession ?? ClassSession::whereNotNull('class_group_id')->first();
            if ($anySession && $trainer1) {
                $portfolioDefs = [
                    ['Space Rocket Catcher v2', 'game', 'https://scratch.mit.edu/projects/10128407/', 'progress-projects/demo-karya-game.png', true, 'Game arcade penangkap meteor lengkap variabel skor, 3 nyawa, dan efek suara mandiri.'],
                    ['Website Profil Eksplorasi Tata Surya', 'website', 'https://afterschola-demo.github.io/tata-surya/', 'progress-projects/demo-karya-web.png', true, 'Halaman web HTML/CSS interaktif yang menjelaskan 8 planet tata surya lengkap dengan kuis mini.'],
                    ['Aplikasi Catatan Tugas Sekolahku', 'mobile_app', 'https://thunkable.site/w/demo-tugas-app', 'progress-projects/demo-karya-app.png', true, 'Prototipe aplikasi mobile pencatat PR harian dengan pengingat jadwal belajar.'],
                    ['Smart Plant Watering IoT Sensor', 'robotik_iot', 'https://www.tinkercad.com/things/demo-iot-plant', 'progress-projects/demo-karya-iot.png', true, 'Rangkaian Arduino UNO & sensor kelembapan tanah yang menyiram tanaman secara otomatis.'],
                    ['Animasi Pendek: Bumi Hijau 2045', 'desain_animasi', 'https://scratch.mit.edu/projects/10128999/', 'progress-projects/demo-karya-desain.png', true, 'Cerita animasi 6 adegan bertema daur ulang sampah karya siswa kelas Creativor.'],
                    ['Kalkulator Pecahan Sederhana (Menunggu Kurasi)', 'game', 'https://scratch.mit.edu/projects/10129000/', 'progress-projects/demo-karya-game.png', false, 'Latihan logika matematika interaktif — siap ditayangkan ke /karya oleh Koordinator.'],
                ];
                foreach ($portfolioDefs as [$pTitle, $pCat, $pUrl, $pImg, $isFeat, $pNote]) {
                    ProgressNote::firstOrCreate(
                        ['class_session_id' => $anySession->id, 'student_id' => $demoStudent->id, 'project_title' => $pTitle],
                        [
                            'trainer_id' => $trainer1->id,
                            'note' => $pNote,
                            'project_url' => $pUrl,
                            'attachment_path' => $pImg,
                            'portfolio_category' => $pCat,
                            'is_featured_portfolio' => $isFeat,
                        ]
                    );
                }
            }
        }

        // Demo Certificate Code on published report
        if ($publishedReport = ProgressReport::where('status', 'terkirim')->first()) {
            if (! $publishedReport->certificate_code) {
                $publishedReport->update(['certificate_code' => 'AS-CERT-DEMO-2026-HANA']);
            }
        }

        // ------------------------------------------------------------------
        // 8. Rich HR Operations: 25 Staff Attendances (incl. Outside Geofence),
        //    4 Leaves, 3 Overtimes, 4 Reimbursements, 4 Payroll Runs (BDG + JKT),
        //    3 KPI Reviews & 4 Jobs + 5 ATS Applicants
        // ------------------------------------------------------------------
        $attStaff = array_values(array_filter([$empTrainer1, $empHrHq, $empHrBdg, $empFin, $empDev]));
        foreach ($attStaff as $sIdx => $empObj) {
            foreach ([5, 4, 3, 2, 1, 0] as $dIdx => $daysAgo) {
                $attDate = $today->copy()->subDays($daysAgo)->toDateString();
                if (StaffAttendance::where('employee_profile_id', $empObj->id)->whereDate('date', $attDate)->exists()) {
                    continue;
                }
                $isLate = ($sIdx === 0 && $dIdx === 2) || ($sIdx === 3 && $dIdx === 1);
                $isOutside = ($sIdx === 4 && $dIdx === 3) || ($sIdx === 2 && $dIdx === 4);
                $mode = $isOutside ? 'dinas_luar' : (($sIdx === 4 && $dIdx === 0) ? 'wfh' : 'onsite');
                StaffAttendance::create([
                    'employee_profile_id' => $empObj->id,
                    'date' => $attDate,
                    'branch_id' => $empObj->branch_id,
                    'work_shift_id' => $empObj->work_shift_id,
                    'work_mode' => $mode,
                    'clock_in_at' => Carbon::parse($attDate.' '.($isLate ? '08:58' : '08:18'), $tz),
                    'clock_out_at' => Carbon::parse($attDate.' 17:08', $tz),
                    'status' => $isLate ? 'terlambat' : 'hadir',
                    'late_minutes' => $isLate ? 28 : 0,
                    'clock_in_lat' => $isOutside ? -6.9050000 : -6.9218400,
                    'clock_in_lng' => $isOutside ? 107.6190000 : 107.6947100,
                    'clock_in_distance_meters' => $isOutside ? 840 : 18,
                    'is_outside_geofence' => $isOutside,
                    'note' => $isOutside ? 'Kunjungan roadshow sekolah mitra di luar radius cabang.' : ($mode === 'wfh' ? 'WFH sprint pengembangan fitur.' : null),
                ]);
            }
        }

        // Leave Requests (whereDate-guarded for SQLite & MySQL parity)
        $seedLeave = static function (int $empId, string $startDate, array $attrs): void {
            if (! LeaveRequest::where('employee_profile_id', $empId)->whereDate('start_date', $startDate)->exists()) {
                LeaveRequest::create(['employee_profile_id' => $empId, 'start_date' => $startDate, ...$attrs]);
            }
        };
        if ($empTrainer1) {
            $conflictDate = $upcomingSession?->date?->toDateString() ?? $today->copy()->addDays(3)->toDateString();
            $seedLeave($empTrainer1->id, $conflictDate, [
                'leave_type_id' => $annualLeave->id,
                'end_date' => $conflictDate,
                'days_count' => 1,
                'reason' => 'Acara wisuda keluarga (demo peringatan bentrok sesi mengajar trainer).',
                'status' => 'pending',
                'has_session_conflict' => (bool) $upcomingSession,
                'conflict_sessions_count' => $upcomingSession ? 1 : 0,
            ]);
            $seedLeave($empTrainer1->id, $today->copy()->subDays(12)->toDateString(), [
                'leave_type_id' => $annualLeave->id,
                'end_date' => $today->copy()->subDays(11)->toDateString(),
                'days_count' => 2,
                'reason' => 'Keperluan keluarga di luar kota.',
                'status' => 'approved',
                'reviewed_by' => $hrHq->id,
                'reviewed_at' => now()->subDays(14),
                'review_note' => 'Disetujui, sudah ada trainer pengganti.',
            ]);
        }
        if ($empFin) {
            $seedLeave($empFin->id, $today->copy()->addDays(1)->toDateString(), [
                'leave_type_id' => $sickLeave->id,
                'end_date' => $today->copy()->addDays(1)->toDateString(),
                'days_count' => 1,
                'reason' => 'Kontrol kesehatan rutin (surat keterangan dokter terlampir).',
                'attachment_path' => 'hr-leave-attachments/demo-surat-dokter.pdf',
                'status' => 'pending',
            ]);
        }
        if ($empTrainerJkt) {
            $seedLeave($empTrainerJkt->id, $today->copy()->addDays(5)->toDateString(), [
                'leave_type_id' => $unpaidLeave->id,
                'end_date' => $today->copy()->addDays(5)->toDateString(),
                'days_count' => 1,
                'reason' => 'Keperluan pribadi cabang Jakarta (uji isolasi HR Bandung).',
                'status' => 'pending',
            ]);
        }

        // Overtime Requests (whereDate-guarded for SQLite & MySQL parity)
        $seedOvertime = static function (int $empId, string $otDate, array $attrs): void {
            if (! OvertimeRequest::where('employee_profile_id', $empId)->whereDate('date', $otDate)->exists()) {
                OvertimeRequest::create(['employee_profile_id' => $empId, 'date' => $otDate, ...$attrs]);
            }
        };
        if ($empTrainer1) {
            $seedOvertime($empTrainer1->id, $today->copy()->subDays(2)->toDateString(), [
                'start_time' => '17:30', 'end_time' => '19:30', 'duration_minutes' => 120,
                'reason' => 'Persiapan peralatan Expo Robotika sekolah mitra.',
                'status' => 'approved', 'reviewed_by' => $hrHq->id, 'reviewed_at' => now()->subDay(),
            ]);
            $seedOvertime($empTrainer1->id, $today->copy()->addDay()->toDateString(), [
                'start_time' => '17:30', 'end_time' => '19:00', 'duration_minutes' => 90,
                'reason' => 'Penyusunan soal latihan kompetisi CROC 2026.',
                'status' => 'pending',
            ]);
        }
        if ($empDev) {
            $seedOvertime($empDev->id, $today->copy()->subDays(4)->toDateString(), [
                'start_time' => '18:00', 'end_time' => '20:00', 'duration_minutes' => 120,
                'reason' => 'Deployment pembaruan integrasi Midtrans & uji beban.',
                'status' => 'approved', 'reviewed_by' => $hrHq->id, 'reviewed_at' => now()->subDays(3),
            ]);
        }

        // 4 Reimbursements across statuses (pending, approved, paid, rejected) with real PDF receipts
        if ($empTrainer1) {
            Reimbursement::firstOrCreate(
                ['employee_profile_id' => $empTrainer1->id, 'description' => 'Transport kunjungan trial SD Salman Al Farisi'],
                ['category' => 'transport', 'expense_date' => $today->copy()->subDays(3)->toDateString(), 'amount' => 125000, 'receipt_path' => 'hr-reimbursements/demo-struk-transport.pdf', 'status' => 'pending']
            );
            Reimbursement::firstOrCreate(
                ['employee_profile_id' => $empTrainer1->id, 'description' => 'Pembelian kabel jumper & baterai 9V Lab Robotika'],
                ['category' => 'alat_mengajar', 'expense_date' => $today->copy()->subDays(8)->toDateString(), 'amount' => 185000, 'receipt_path' => 'hr-reimbursements/demo-struk-alat.pdf', 'status' => 'approved', 'reviewed_by' => $hrHq->id, 'reviewed_at' => now()->subDays(6), 'review_note' => 'Disetujui, masuk payroll bulan ini.']
            );
            Reimbursement::firstOrCreate(
                ['employee_profile_id' => $empTrainer1->id, 'description' => 'Pembelian konsumsi rapat eksternal tanpa nota resmi'],
                ['category' => 'lainnya', 'expense_date' => $today->copy()->subDays(15)->toDateString(), 'amount' => 95000, 'receipt_path' => 'hr-reimbursements/demo-struk-transport.pdf', 'status' => 'rejected', 'reviewed_by' => $hrHq->id, 'reviewed_at' => now()->subDays(13), 'review_note' => 'Mohon lampirkan nota pembelian resmi.']
            );
        }
        if ($empDev) {
            Reimbursement::firstOrCreate(
                ['employee_profile_id' => $empDev->id, 'description' => 'Kuota internet operasional deployment malam'],
                ['category' => 'internet', 'expense_date' => $today->copy()->subDays(20)->toDateString(), 'amount' => 150000, 'receipt_path' => 'hr-reimbursements/demo-struk-internet.pdf', 'status' => 'paid', 'reviewed_by' => $hrHq->id, 'reviewed_at' => now()->subDays(18)]
            );
        }

        // 4 Payroll Runs: 2 months ago (paid), last month BDG (finalized -> Slip PDF in /ess),
        // current month BDG (draft -> ready for demo adjust/finalize), & last month JKT (isolation test!)
        $bdgEmps = array_values(array_filter([$empTrainer1, $empHrHq, $empHrBdg, $empFin, $empDev]));
        $jktEmps = array_values(array_filter([$empTrainerJkt]));
        $this->seedPayrollRun($bdg->id, $today->copy()->subMonths(2), 'paid', $bdgEmps, $hrHq->id, 'Payroll Bandung 2 bulan lalu (sudah dibayar).');
        $this->seedPayrollRun($bdg->id, $today->copy()->subMonth(), 'finalized', $bdgEmps, $hrHq->id, 'Payroll Bandung bulan lalu (final — Slip Gaji PDF aktif di ESS).');
        $this->seedPayrollRun($bdg->id, $today->copy(), 'draft', $bdgEmps, $hrHq->id, 'Draft Payroll bulan berjalan (siap koreksi bonus/potongan & finalisasi).');
        $this->seedPayrollRun($jkt->id, $today->copy()->subMonth(), 'finalized', $jktEmps, $hrHq->id, 'Payroll Cabang Jakarta (uji isolasi HR Bandung).');

        // 3 Performance Reviews (2 finalized -> visible in /ess KPI Saya; 1 draft -> ready to finalize)
        if ($empTrainer1) {
            $rev1 = PerformanceReview::firstOrCreate(
                ['employee_profile_id' => $empTrainer1->id, 'period_label' => $year.'-Q3'],
                [
                    'branch_id' => $bdg->id, 'reviewer_id' => $hrHq->id,
                    'period_start' => $today->copy()->subMonths(3)->startOfMonth()->toDateString(),
                    'period_end' => $today->copy()->subMonth()->endOfMonth()->toDateString(),
                    'status' => 'finalized', 'final_score' => 91.5, 'rating' => 'outstanding',
                    'metric_trainer_sessions' => 28, 'metric_trainer_punctuality_pct' => 96.4,
                    'metric_student_attendance_pct' => 92.0, 'metric_reports_published' => 14,
                    'metric_staff_attendance_days' => 62, 'metric_staff_punctuality_pct' => 95.2,
                    'strengths' => 'Sangat sabar membimbing siswa SD dan menghasilkan banyak proyek Scratch unggulan.',
                    'improvements' => 'Dokumentasikan foto karya siswa maksimal H+1 sesi.',
                    'goals' => 'Bimbing minimal 2 tim siswa masuk final CROC '.$year.'.',
                    'finalized_at' => now()->subDays(10),
                ]
            );
            if ($rev1->scores()->count() === 0) {
                $rev1->scores()->createMany([
                    ['kpi_template_id' => $kpiTeach->id, 'kpi_name' => $kpiTeach->name, 'weight_percent' => 40, 'max_score' => 100, 'score' => 95, 'weighted_score' => 38.0, 'note' => 'Kualitas proyek siswa di atas target.'],
                    ['kpi_template_id' => $kpiPunct->id, 'kpi_name' => $kpiPunct->name, 'weight_percent' => 30, 'max_score' => 100, 'score' => 90, 'weighted_score' => 27.0, 'note' => 'Check-in selalu tepat waktu.'],
                    ['kpi_template_id' => $kpiStudent->id, 'kpi_name' => $kpiStudent->name, 'weight_percent' => 30, 'max_score' => 100, 'score' => 88.3, 'weighted_score' => 26.5, 'note' => 'Retensi siswa 92%.'],
                ]);
            }
        }
        if ($empDev) {
            PerformanceReview::firstOrCreate(
                ['employee_profile_id' => $empDev->id, 'period_label' => $year.'-Q3'],
                [
                    'branch_id' => $bdg->id, 'reviewer_id' => $hrHq->id,
                    'period_start' => $today->copy()->subMonths(3)->startOfMonth()->toDateString(),
                    'period_end' => $today->copy()->subMonth()->endOfMonth()->toDateString(),
                    'status' => 'finalized', 'final_score' => 88.0, 'rating' => 'exceeds',
                    'metric_staff_attendance_days' => 64, 'metric_staff_punctuality_pct' => 98.4,
                    'strengths' => 'Rilis integrasi Midtrans & HR Payroll tepat waktu dengan 0 bug kritis.',
                    'improvements' => 'Tambahkan dokumentasi API untuk tim baru.',
                    'goals' => 'Jaga uptime produksi 99.9% pasca Go-Live.',
                    'finalized_at' => now()->subDays(8),
                ]
            );
        }
        if ($empFin) {
            PerformanceReview::firstOrCreate(
                ['employee_profile_id' => $empFin->id, 'period_label' => $year.'-Q4'],
                [
                    'branch_id' => $bdg->id, 'reviewer_id' => $hrHq->id,
                    'period_start' => $today->copy()->startOfMonth()->toDateString(),
                    'period_end' => $today->copy()->endOfMonth()->toDateString(),
                    'status' => 'draft', 'final_score' => 84.0, 'rating' => 'exceeds',
                    'metric_staff_attendance_days' => 20, 'metric_staff_punctuality_pct' => 95.0,
                    'strengths' => 'SLA konfirmasi pembayaran selalu < 2 jam kerja.',
                    'goals' => 'Otomasi rekonsiliasi mingguan Midtrans.',
                ]
            );
        }

        // 4 Public Job Postings + 5 ATS Applicants across pipeline stages with downloadable CV PDFs
        $jobCodingBdg = JobPosting::firstOrCreate(['slug' => 'trainer-coding-kids-bandung'], [
            'branch_id' => $bdg->id, 'department_id' => $deptAcad->id, 'job_position_id' => $posTrnSr->id,
            'title' => 'Trainer Coding & Robotik Anak (Bandung)', 'employment_type' => 'pkwt', 'work_mode' => 'onsite',
            'salary_min' => 5500000, 'salary_max' => 7500000, 'quota' => 2,
            'description' => 'Membimbing siswa SD dan SMP membangun proyek Scratch, Python, dan robotika dasar secara interaktif.',
            'requirements' => 'Minimal S1 Informatika/Pendidikan/Teknik, menyukai dunia anak, komunikatif, dan bersedia micro-teaching.',
            'benefits' => 'Gaji pokok, tunjangan transport, honor sesi mengajar, BPJS Kesehatan & TK, dan pelatihan kurikulum.',
            'status' => 'published', 'published_at' => now()->subDays(5), 'created_by' => $hrHq->id,
        ]);
        $jobPythonJkt = JobPosting::firstOrCreate(['slug' => 'mitra-trainer-online-python'], [
            'branch_id' => $jkt->id, 'department_id' => $deptAcad->id, 'job_position_id' => $posTrnSr->id,
            'title' => 'Mitra Trainer Online Python & AI Junior', 'employment_type' => 'mitra_trainer', 'work_mode' => 'remote',
            'salary_min' => 3000000, 'salary_max' => 6000000, 'quota' => 3,
            'description' => 'Mengajar kelas online remaja (SMP/SMA) dengan proyek Python, Web Development, dan pengenalan AI.',
            'requirements' => 'Menguasai Python/JavaScript, koneksi internet stabil, pengalaman mengajar nilai plus.',
            'benefits' => 'Honor kompetitif per sesi, bonus weekend, jadwal fleksibel.',
            'status' => 'published', 'published_at' => now()->subDays(2), 'created_by' => $hrHq->id,
        ]);
        $jobAdminBdg = JobPosting::firstOrCreate(['slug' => 'admission-partnership-executive-bandung'], [
            'branch_id' => $bdg->id, 'department_id' => $deptMkt->id, 'job_position_id' => $posMkt->id,
            'title' => 'Admission & Partnership Executive (Bandung)', 'employment_type' => 'pkwt', 'work_mode' => 'hybrid',
            'salary_min' => 4800000, 'salary_max' => 6200000, 'quota' => 1,
            'description' => 'Mengelola konsultasi orang tua calon siswa, konversi trial, dan kemitraan ekstrakurikuler sekolah.',
            'requirements' => 'Komunikatif, rapi mengelola CRM/Leads, terbiasa presentasi ke sekolah.',
            'benefits' => 'Gaji pokok, insentif pencapaian target, BPJS lengkap.',
            'status' => 'published', 'published_at' => now()->subDay(), 'created_by' => $hrHq->id,
        ]);
        JobPosting::firstOrCreate(['slug' => 'finance-officer-jakarta-draft'], [
            'branch_id' => $jkt->id, 'department_id' => $deptOps->id, 'job_position_id' => $posFin->id,
            'title' => 'Finance Officer Cabang Jakarta (Draft Internal)', 'employment_type' => 'pkwtt', 'work_mode' => 'onsite',
            'salary_min' => 6000000, 'salary_max' => 7800000, 'quota' => 1,
            'description' => 'Mengelola verifikasi pembayaran dan laporan keuangan cabang Jakarta.',
            'requirements' => 'S1 Akuntansi, pengalaman minimal 2 tahun.',
            'status' => 'draft', 'created_by' => $hrHq->id,
        ]);

        foreach ([
            [$jobCodingBdg, $bdg->id, 'Nadia Kusuma Putri', 'nadia.kandidat@demo.id', '081288776655', 'S1 Pendidikan Ilmu Komputer UPI', 2, 'https://github.com/nadia-demo', 'Berpengalaman mengajar Scratch & Python anak SD selama 2 tahun.', 'hr-resumes/cv-nadia-demo.pdf', 'offer', 5, 'Micro-teaching sangat memukau! Siap 1-Klik Hire saat demo.'],
            [$jobCodingBdg, $bdg->id, 'Fajar Ramadhan', 'fajar.kandidat@demo.id', '081288770011', 'S1 Teknik Elektro ITB', 3, 'https://github.com/fajar-iot', 'Tertarik mengajar kelas Robotika Arduino & IoT.', 'hr-resumes/cv-bagas-demo.pdf', 'micro_teaching', 4, 'Dijadwalkan micro-teaching hari Kamis pukul 14:00 WIB.'],
            [$jobAdminBdg, $bdg->id, 'Aulia Rahmawati', 'aulia.kandidat@demo.id', '081277665544', 'S1 Ilmu Komunikasi UNPAD', 2, 'https://linkedin.com/in/aulia-demo', 'Pengalaman education consultant di lembaga kursus bahasa.', 'hr-resumes/cv-nadia-demo.pdf', 'screening', 4, 'CV sesuai kualifikasi, lanjut wawancara HR.'],
            [$jobCodingBdg, $bdg->id, 'Rendi Wijaya', 'rendi.kandidat@demo.id', '081266554433', 'D3 Manajemen Informatika', 1, null, 'Ingin bergabung sebagai asisten trainer coding.', 'hr-resumes/cv-bagas-demo.pdf', 'applied', null, null],
            [$jobPythonJkt, $jkt->id, 'Bagas Pratama', 'bagas.kandidat@demo.id', '081299001122', 'S1 Teknik Informatika', 3, 'https://github.com/bagas-py', 'Fullstack & mentor Python bootcamp remaja (cabang Jakarta).', 'hr-resumes/cv-bagas-demo.pdf', 'interview', 5, 'Kandidat cabang Jakarta (uji isolasi HR Bandung).'],
        ] as [$job, $brId, $name, $email, $phone, $edu, $exp, $port, $cover, $cv, $stage, $rating, $note]) {
            JobApplication::firstOrCreate(
                ['job_posting_id' => $job->id, 'email' => $email],
                [
                    'branch_id' => $brId, 'applicant_name' => $name, 'phone' => $phone,
                    'education' => $edu, 'experience_years' => $exp, 'portfolio_url' => $port,
                    'cover_letter' => $cover, 'resume_path' => $cv, 'stage' => $stage,
                    'rating' => $rating, 'notes' => $note, 'reviewed_by' => $rating ? $hrHq->id : null,
                ]
            );
        }

        // ------------------------------------------------------------------
        // 9. Vouchers (4), Brand Global, 3 Promo Banners (PNG + PDF),
        //    4 Signed Document Templates (PNG TTD + Stamp) & Operational Policy
        // ------------------------------------------------------------------
        Voucher::firstOrCreate(['code' => 'EARLYBIRD10'], [
            'name' => 'Diskon Pendaftaran Awal 10%', 'discount_type' => 'percent', 'discount_value' => 10,
            'max_discount_amount' => 100000, 'quota' => 100, 'is_active' => true, 'created_by' => $adminUser->id,
        ]);
        Voucher::firstOrCreate(['code' => 'SIBLING20'], [
            'name' => 'Diskon Kakak-Beradik 20%', 'discount_type' => 'percent', 'discount_value' => 20,
            'is_sibling_only' => true, 'quota' => 50, 'is_active' => true, 'created_by' => $adminUser->id,
        ]);
        Voucher::firstOrCreate(['code' => 'HEMAT50K'], [
            'name' => 'Potongan Langsung Rp50.000', 'discount_type' => 'fixed', 'discount_value' => 50000,
            'min_purchase_amount' => 400000, 'quota' => 40, 'is_active' => true, 'created_by' => $adminUser->id,
        ]);
        Voucher::firstOrCreate(['code' => 'BEASISWA100'], [
            'name' => 'Beasiswa Penuh 100% (Uji Auto-Lunas Rp0)', 'discount_type' => 'percent', 'discount_value' => 100,
            'quota' => 5, 'is_active' => true, 'created_by' => $adminUser->id,
        ]);

        BrandStudio::brand();
        foreach (DocumentTemplate::DOC_TYPES as $dt) {
            $tpl = BrandStudio::template($dt);
            $tpl->update([
                'signature_1_path' => $tpl->signature_1_path ?: 'doc-templates/demo-ttd-1.png',
                'signature_2_path' => in_array($dt, ['report', 'certificate'], true) ? ($tpl->signature_2_path ?: 'doc-templates/demo-ttd-2.png') : null,
                'stamp_path' => $tpl->stamp_path ?: 'doc-templates/demo-stempel-resmi.png',
                'show_stamp' => true,
            ]);
        }

        PromoBanner::updateOrCreate(['title' => 'CROC 2026 — Coding & Robotic Competition Bandung'], [
            'branch_id' => null, 'placement' => 'both', 'badge' => 'EVENT NASIONAL',
            'subtitle' => 'Kompetisi Coding & Robotik tingkat nasional untuk jenjang SD, SMP & SMA di Bandung.',
            'cta_text' => 'Daftar Kompetisi', 'cta_url' => '/daftar-trial', 'bg_color' => '#0B2A5B',
            'poster_path' => 'promo-banners/demo-croc-2026.png',
            'attachment_path' => 'promo-banners/demo-juknis-croc-2026.pdf',
            'attachment_name' => 'Juknis-CROC-2026.pdf',
            'starts_at' => $today->copy()->subDays(5)->toDateString(), 'ends_at' => $today->copy()->addDays(45)->toDateString(),
            'sort_order' => 1, 'is_active' => true, 'created_by' => $adminUser->id,
        ]);
        PromoBanner::updateOrCreate(['title' => 'Promo Kakak-Beradik Hemat 20%'], [
            'branch_id' => null, 'placement' => 'slider', 'badge' => 'PROMO KELUARGA',
            'subtitle' => 'Daftarkan 2 anak berbeda atau ikuti program unggulan dengan kode promo SIBLING20.',
            'cta_text' => 'Lihat Program', 'cta_url' => '/program', 'voucher_code' => 'SIBLING20', 'bg_color' => '#1E3A8A',
            'poster_path' => 'promo-banners/demo-sibling-20.png',
            'attachment_path' => 'promo-banners/demo-brosur-paket.pdf',
            'attachment_name' => 'Brosur-Program-2026.pdf',
            'starts_at' => $today->copy()->subDays(2)->toDateString(), 'ends_at' => $today->copy()->addDays(60)->toDateString(),
            'sort_order' => 2, 'is_active' => true, 'created_by' => $adminUser->id,
        ]);
        PromoBanner::updateOrCreate(['title' => 'Pembukaan Studio AI & Python Kemang Jakarta'], [
            'branch_id' => $jkt->id, 'placement' => 'slider', 'badge' => 'CABANG JAKARTA',
            'subtitle' => 'Dapatkan potongan langsung Rp50.000 dengan kode HEMAT50K khusus pendaftaran cabang Jakarta.',
            'cta_text' => 'Cek Cabang Jakarta', 'cta_url' => '/cabang/JKT', 'voucher_code' => 'HEMAT50K', 'bg_color' => '#0F766E',
            'poster_path' => 'promo-banners/demo-branch-jkt-promo.png',
            'starts_at' => $today->copy()->subDays(1)->toDateString(), 'ends_at' => $today->copy()->addDays(30)->toDateString(),
            'sort_order' => 3, 'is_active' => true, 'created_by' => $adminUser->id,
        ]);

        $op = OperationalPolicy::current();
        if ((float) $op->default_session_rate_utama === 0.0) {
            $op->update([
                'default_session_rate_utama' => 125000,
                'default_session_rate_asisten' => 75000,
                'default_session_rate_pengganti' => 150000,
                'weekend_session_bonus' => 25000,
            ]);
        }

        // ------------------------------------------------------------------
        // 10. Public Marketing Pipeline: 3 Waitlists, 4 B2B School Partnerships, 5 Blog Articles
        // ------------------------------------------------------------------
        if ($program) {
            foreach ([
                ['waitlist.farhan@demo.id', $bdg->id, 'Farhan Pratama', 'sd', 'SD Salman Al Farisi', 'Ibu Farhan', '081299988811', 'Sabtu Pagi', 'waiting', null],
                ['waitlist.keisha@demo.id', $bdg->id, 'Keisha Azzahra', 'smp', 'SMPN 5 Bandung', 'Pak Dani', '081299988822', 'Rabu Sore', 'contacted', 'Sudah di-WA, menunggu konfirmasi jadwal Sabtu.'],
                ['waitlist.dafa@demo.id', $jkt->id, 'Dafa Mahendra', 'sd', 'SD Al-Azhar Kemang', 'Ibu Dafa', '081299988833', 'Minggu Pagi', 'waiting', 'Antrean cabang Jakarta.'],
            ] as [$wEmail, $wBr, $wChild, $wLvl, $wSch, $wPar, $wPhone, $wPref, $wStatus, $wNote]) {
                TrialWaitlist::firstOrCreate(
                    ['parent_email' => $wEmail, 'program_id' => $program->id],
                    ['branch_id' => $wBr, 'child_name' => $wChild, 'education_level' => $wLvl, 'origin_school' => $wSch, 'parent_name' => $wPar, 'parent_phone' => $wPhone, 'preferred_schedule' => $wPref, 'status' => $wStatus, 'notes' => $wNote]
                );
            }
        }

        foreach ([
            ['SD Harapan Cendekia Bandung', $bdg->id, 'Bandung', 'sd', 'Ibu Ratna', 'Wakil Kepala Sekolah', 'ratna@harapancendekia.sch.id', '081277766655', 'ekstrakurikuler', 85, 'new', null],
            ['SMP Taruna Bakti Bandung', $bdg->id, 'Bandung', 'smp', 'Pak Hendra', 'Koordinator Kesiswaan', 'hendra@tarunabakti.sch.id', '081277766644', 'intrakurikuler', 160, 'contacted', 'Presentasi demo kurikulum dijadwalkan Selasa depan.'],
            ['SDIT Al-Irshad Bandung', $bdg->id, 'Bandung', 'sd', 'Ustadzah Lina', 'Kepala Sekolah', 'lina@alirshad.sch.id', '081277766633', 'workshop', 120, 'proposal_sent', 'Proposal workshop 1 hari CROC Mini sudah dikirim via email.'],
            ['SMA Global Mandiri Jakarta', $jkt->id, 'Jakarta Selatan', 'sma', 'Ibu Maya', 'Direktur Akademik', 'maya@globalmandiri.sch.id', '081277766622', 'lisensi_lms', 210, 'won', 'MoU ditandatangani untuk semester genap.'],
        ] as [$sName, $sBr, $sCity, $sLvl, $cName, $cRole, $cEmail, $cPhone, $pType, $est, $sStatus, $sNote]) {
            SchoolPartnershipInquiry::firstOrCreate(
                ['school_name' => $sName],
                ['branch_id' => $sBr, 'city' => $sCity, 'education_level' => $sLvl, 'contact_name' => $cName, 'contact_role' => $cRole, 'contact_email' => $cEmail, 'contact_phone' => $cPhone, 'partnership_type' => $pType, 'estimated_students' => $est, 'status' => $sStatus, 'internal_note' => $sNote, 'handled_by' => $sStatus !== 'new' ? $adminUser->id : null, 'handled_at' => $sStatus !== 'new' ? now()->subDays(2) : null]
            );
        }

        foreach ([
            ['mengapa-anak-sd-perlu-belajar-coding-sejak-dini', 'Mengapa Anak SD Perlu Belajar Berpikir Komputasional Sejak Dini?', 'parenting', 'Belajar coding bukan semata mencetak programmer, melainkan melatih pemecahan masalah terstruktur dan kreativitas anak.', "Di era digital, anak-anak tidak cukup hanya menjadi pengguna gawai (consumer). Melalui pembelajaran coding berbasis proyek seperti Scratch dan robotika, anak dilatih memecah masalah besar menjadi langkah-langkah logis, berani bereksperimen saat terjadi bug, dan bangga menciptakan karya nyata.\n\nDi After Schola, setiap anak memulai dari sesi trial gratis agar level belajar disesuaikan dengan usia dan minatnya.", 'article-covers/demo-article-coding.png', 4, 'published', 6],
            ['panduan-memilih-kelas-coding-vs-robotik', 'Coding vs Robotik: Mana yang Paling Cocok untuk Anak Anda?', 'coding', 'Kenali perbedaan karakter belajar anak kinestetik dan visual untuk memilih jalur kelas teknologi paling tepat.', "Anak yang gemar merakit LEGO dan penasaran bagaimana sensor bekerja biasanya sangat antusias di kelas Robotik & IoT. Sementara anak yang suka bercerita, menggambar karakter, dan merancang game sangat cocok memulai dari jalur Coding & Game Development.\n\nGunakan fitur Pencari Kelas Cepat di halaman depan After Schola untuk mencoba trial gratis terlebih dahulu!", 'article-covers/demo-article-robotik.png', 3, 'published', 4],
            ['tips-orang-tua-mendampingi-proyek-robotik-di-rumah', '5 Tips Orang Tua Mendampingi Anak Merakit Proyek Robotik di Rumah', 'robotik', 'Panduan praktis membangun rasa ingin tahu anak tanpa harus menguasai elektronika terlebih dahulu.', "Orang tua tidak perlu menjadi insinyur untuk mendukung minat robotika anak. Cukup tanyakan bagaimana alur sensor bekerja, beri ruang bagi anak melakukan uji coba, dan apresiasi setiap prototipe kecil yang mereka tampilkan di Jurnal Belajar.", 'article-covers/demo-article-robotik.png', 5, 'published', 3],
            ['siswa-after-schola-raih-juara-kompetisi-robotik-bandung', 'Siswa After Schola Bandung Raih Juara 1 Kategori Junior Coding Challenge', 'prestasi', 'Tim siswa kelas Explorer berhasil menciptakan game edukasi lingkungan dalam waktu 90 menit.', "Selamat kepada tim siswa After Schola Bandung yang berhasil meraih penghargaan terbaik lewat proyek animasi interaktif bertema daur ulang sampah. Karya lengkap mereka kini dapat dilihat di halaman Galeri Karya Siswa (/karya).", 'article-covers/demo-article-coding.png', 3, 'published', 1],
            ['persiapan-pendaftaran-holiday-coding-camp-desember', 'Draft: Persiapan Holiday Coding & AI Bootcamp Liburan Sekolah', 'pengumuman', 'Rancangan pengumuman program intensif 5 hari liburan semester (status draft untuk demo CMS).', 'Artikel ini berstatus draft sehingga tampil di CMS Management (/management/kemitraan-blog) namun belum tayang di halaman publik /blog.', 'article-covers/demo-article-coding.png', 2, 'draft', 0],
        ] as [$aSlug, $aTitle, $aCat, $aEx, $aBody, $aImg, $aMin, $aSt, $daysAgo]) {
            Article::firstOrCreate(
                ['slug' => $aSlug],
                ['title' => $aTitle, 'category' => $aCat, 'excerpt' => $aEx, 'content' => $aBody, 'cover_image_path' => $aImg, 'read_minutes' => $aMin, 'status' => $aSt, 'published_at' => $aSt === 'published' ? now()->subDays($daysAgo) : null, 'author_id' => $adminUser->id]
            );
        }

        // ------------------------------------------------------------------
        // 11. Finance Refund (Gross -> Refund -> Net Income), Midtrans/Comm/Audit Logs & Developer Board (2 Projects, 7 Tasks)
        // ------------------------------------------------------------------
        $paidInvoices = Invoice::where('status', 'paid')->with(['registration', 'payments'])->orderBy('id')->take(2)->get();
        $paidInv = $paidInvoices->first();
        // Ensure at least 1 confirmed payment falls inside the CURRENT calendar month so KPI Income & Laporan Pemasukan are never Rp0 on the 1st of a month!
        $hasCurrentMonthIncome = \App\Models\Payment::where('status', 'confirmed')
            ->whereYear('confirmed_at', $today->year)
            ->whereMonth('confirmed_at', $today->month)
            ->exists();
        if (! $hasCurrentMonthIncome && $paidInv) {
            $pRow = $paidInv->payments->firstWhere('status', 'confirmed');
            if ($pRow) {
                $pRow->update(['confirmed_at' => now(), 'paid_date' => $today->toDateString()]);
            }
        }
        if ($paidInv) {
            if (! InvoiceRefund::where('invoice_id', $paidInv->id)->exists() && (float) $paidInv->amount >= 200000) {
                $refundAmt = 100000;
                InvoiceRefund::create([
                    'invoice_id' => $paidInv->id,
                    'branch_id' => $paidInv->registration?->branch_id ?? $bdg->id,
                    'amount' => $refundAmt,
                    'method' => 'transfer',
                    'reference_no' => 'RF-DEMO-'.$year.'-001',
                    'reason' => 'Penyesuaian diskon promosi khusus (demo Gross -> Refund -> Net Income).',
                    'processed_by' => $financeUser?->id ?? $adminUser->id,
                    'refunded_at' => now()->subDays(2),
                ]);
                $paidInv->update(['refunded_amount' => $refundAmt, 'refunded_at' => now()->subDays(2)]);
            }

            PaymentGatewayTransaction::firstOrCreate(
                ['order_id' => 'AS-DEMO-QRIS-'.$paidInv->id],
                [
                    'invoice_id' => $paidInv->id, 'provider' => 'midtrans', 'mode' => 'sandbox',
                    'payment_type' => 'qris', 'channel_code' => 'qris',
                    'gross_amount' => (float) $paidInv->amount, 'transaction_status' => 'settlement',
                    'status_code' => '200', 'settled_at' => now()->subDays(3), 'created_by' => $adminUser->id,
                ]
            );
        }

        foreach ([
            ['email', 'smtp', 'trial_registered', 'ortu.baru@gmail.com', 'Konfirmasi Jadwal Trial After Schola', 'Jadwal trial Ananda untuk Coding & Game Dev telah tercatat.', 'sent'],
            ['email', 'smtp', 'payment_confirmed', 'ortu10@demo.id', 'Kuitansi Pembayaran Lunas After Schola', 'Pembayaran invoice telah dikonfirmasi lunas. Kuitansi PDF tersedia di portal.', 'sent'],
            ['email', 'smtp', 'report_published', 'ortu10@demo.id', 'Raport & Sertifikat Digital Terbit', 'Raport perkembangan 6-bagian & Sertifikat QR (AS-CERT-DEMO-2026-HANA) sudah terbit.', 'sent'],
            ['whatsapp', 'log', 'payment_confirmed', '6281234567890', null, 'Konfirmasi pelunasan invoice After Schola (dry-run log aman).', 'logged'],
            ['whatsapp', 'log', 'trial_waitlist_joined', '6281299988811', null, 'Ananda Farhan telah masuk daftar tunggu prioritas program Coding.', 'logged'],
            ['whatsapp', 'log', 'school_partnership_received', '6281277766655', null, 'Permintaan kemitraan ekstrakurikuler SD Harapan Cendekia Bandung telah diterima.', 'logged'],
        ] as [$ch, $prov, $ev, $rec, $subj, $prev, $st]) {
            CommunicationLog::firstOrCreate(
                ['channel' => $ch, 'event' => $ev, 'recipient' => $rec],
                ['branch_id' => $bdg->id, 'user_id' => $adminUser->id, 'provider' => $prov, 'subject' => $subj, 'body_preview' => $prev, 'status' => $st, 'sent_at' => now()->subHours(4)]
            );
        }

        foreach ([
            ['brand_settings.updated', 'BrandSetting', 1, 'Memperbarui identitas Brand Global, warna korporat & CMS Landing Page.', $adminUser->id, $bdg->id],
            ['document_template.updated', 'DocumentTemplate', 1, 'Memperbarui template Raport 6-Bagian, TTD PNG & Stempel Akademik.', $koordUser?->id ?? $adminUser->id, $bdg->id],
            ['operational_settings.updated', 'OperationalSetting', 1, 'Mengatur tarif default honor sesi trainer & bonus weekend Rp25.000.', $hrHq->id, $bdg->id],
            ['voucher.created', 'Voucher', 1, 'Menerbitkan kode promo EARLYBIRD10 & SIBLING20.', $adminUser->id, $bdg->id],
            ['payment.confirmed', 'Invoice', $paidInv?->id ?? 1, 'Mengonfirmasi pelunasan pembayaran via Midtrans QRIS.', $financeUser?->id ?? $adminUser->id, $bdg->id],
            ['invoice.refunded', 'Invoice', $paidInv?->id ?? 1, 'Memproses refund parsial Rp100.000 (Net Income terbarui otomatis).', $financeUser?->id ?? $adminUser->id, $bdg->id],
            ['payroll.finalized', 'PayrollRun', 1, 'Memfinalisasi Payroll bulanan Cabang Bandung & menerbitkan Slip Gaji ESS.', $hrHq->id, $bdg->id],
            ['session.unlocked', 'ClassSession', $upcomingSession?->id ?? 1, 'Membuka kunci sesi kelas atas permintaan koreksi kehadiran siswa.', $koordUser?->id ?? $adminUser->id, $bdg->id],
        ] as [$act, $subType, $subId, $sum, $actorId, $brId]) {
            ActivityLog::firstOrCreate(
                ['action' => $act, 'summary' => $sum],
                ['branch_id' => $brId, 'actor_id' => $actorId, 'subject_type' => $subType, 'subject_id' => $subId, 'ip_address' => '127.0.0.1', 'created_at' => now()->subHours(2)]
            );
        }

        // Developer Project Management (2 Projects + 7 Tasks across Kanban, Calendar & Gantt)
        $team = Team::firstOrCreate(['name' => 'Core Platform Engineering']);
        $team->members()->syncWithoutDetaching([$dev->id, $adminUser->id]);

        $proj1 = Project::firstOrCreate(
            ['name' => 'Go-Live Platform Komersial After Schola v3'],
            ['team_id' => $team->id, 'description' => 'Finalisasi integrasi Midtrans Signature Key, Google OAuth, Turnstile, Brand Global & Payroll.', 'start_date' => $today->copy()->subDays(14)->toDateString(), 'due_date' => $today->copy()->addDays(20)->toDateString()]
        );
        $proj2 = Project::firstOrCreate(
            ['name' => 'Kurikulum Digital & Portal Siswa PIN'],
            ['team_id' => $team->id, 'description' => 'Peningkatan LMS Slide PDF, Starter Kit, dan Galeri Karya Publik /karya.', 'start_date' => $today->copy()->subDays(7)->toDateString(), 'due_date' => $today->copy()->addDays(30)->toDateString()]
        );

        foreach ([
            [$proj1, 'Verifikasi Midtrans Sandbox Webhook + Signature Secret Key', 'Selesai diuji end-to-end dengan Cloudflare Tunnel.', -10, -2, 'https://github.com/krompium/sistem-informasi-bisnis-manajemen-afterschola/pull/7'],
            [$proj1, 'Integrasi Cloudflare Turnstile & Rate Limiter public-forms', 'Widget auto-reset aktif pada 5 form publik.', -8, -1, 'https://github.com/krompium/sistem-informasi-bisnis-manajemen-afterschola/pull/7'],
            [$proj1, 'Audit 4 Template PDF Dinamis (Logo Global, TTD & Stempel)', 'Raport 6-bagian, Sertifikat QR, Kuitansi & Slip Gaji.', -4, 3, 'https://github.com/krompium/sistem-informasi-bisnis-manajemen-afterschola'],
            [$proj1, 'Pengaturan Gmail SMTP & Uji Kirim Notifikasi Produksi', 'Verifikasi App Password dan template email.', -2, 5, null],
            [$proj1, 'Persiapan Backup Harian MySQL 8 & Storage VPS', 'Jadwal cron 02:00 WIB sebelum cutover.', 1, 10, null],
            [$proj2, 'Upload Slide PDF & Starter Kit pada Modul LMS', 'Mendukung unduhan langsung oleh siswa & orang tua.', -5, 2, null],
            [$proj2, 'Optimasi Tampilan Mobile 360px Portal Siswa PIN', 'Uji di perangkat Android & iOS.', 0, 8, null],
        ] as [$proj, $tTitle, $tDesc, $sOff, $dOff, $ghUrl]) {
            $task = Task::firstOrCreate(
                ['project_id' => $proj->id, 'title' => $tTitle],
                [
                    'assignee_id' => $dev->id,
                    'description' => $tDesc,
                    'start_date' => $today->copy()->addDays($sOff)->toDateString(),
                    'due_date' => $today->copy()->addDays($dOff)->toDateString(),
                    'github_url' => $ghUrl,
                ]
            );
            TaskUpdate::firstOrCreate(
                ['task_id' => $task->id, 'user_id' => $dev->id],
                ['note' => 'Pembaruan progres demo: implementasi teruji lokal dan siap review tim.']
            );
        }

        // ------------------------------------------------------------------
        // 12. Current-Month Trainer Check-In (Live ESS Honor & Rekap Saya),
        //     Pending Review Report ('ditinjau'), & Real Gmail Alias Demo Accounts
        // ------------------------------------------------------------------
        if ($activeEnrollment && $trainer1) {
            // Completed earlier session TODAY with TrainerAttendance so ESS Honor & Rekap Saya are > 0 even on the 1st!
            $doneToday = ClassSession::where('class_group_id', $activeEnrollment->class_group_id)
                ->whereDate('date', $today->toDateString())
                ->where('start_time', 'like', '08:00%')
                ->first();
            if (! $doneToday) {
                $nextNoDone = (int) ClassSession::where('class_group_id', $activeEnrollment->class_group_id)->max('meeting_no') + 1;
                $doneToday = ClassSession::create([
                    'class_group_id' => $activeEnrollment->class_group_id,
                    'trainer_id' => $trainer1->id,
                    'date' => $today->toDateString(),
                    'start_time' => '08:00',
                    'end_time' => '09:30',
                    'meeting_no' => max(1, $nextNoDone),
                    'mode' => 'onsite',
                    'branch_room_id' => $labBdg1->id,
                    'is_locked' => true,
                    'note' => 'Sesi pagi selesai (tercatat di Rekap Saya & Estimasi Honor ESS bulan ini).',
                ]);
            }
            \App\Models\TrainerAttendance::firstOrCreate(
                ['class_session_id' => $doneToday->id, 'trainer_id' => $trainer1->id],
                [
                    'status' => 'hadir',
                    'check_in_at' => Carbon::parse($today->toDateString().' 07:55', $tz),
                    'photo_path' => 'branch-assets/demo-branch-bdg.png',
                    'latitude' => -6.9218400,
                    'longitude' => 107.6947100,
                    'note' => 'Check-in pagi tepat waktu di Lab Bandung.',
                ]
            );
            if ($demoStudent) {
                StudentAttendance::firstOrCreate(
                    ['class_session_id' => $doneToday->id, 'student_id' => $demoStudent->id],
                    ['is_present' => true, 'attendance_status' => 'hadir', 'note' => 'Aktif menyelesaikan proyek hari ini.']
                );
            }

            // Guarantee 1 ProgressReport waiting in 'ditinjau' queue so /management/raport is immediately actionable!
            $reviewEval = \App\Models\Evaluation::firstOrCreate(
                ['enrollment_id' => $activeEnrollment->id, 'period' => $today->format('Y-m').'-UJI'],
                [
                    'summary' => 'Perkembangan logika dan kreativitas sangat baik, siap naik ke level berikutnya.',
                    'evaluator_id' => $trainer1->id,
                ]
            );
            if ($reviewEval->criteria()->count() === 0 && $program) {
                $criteriaIds = $program->rubricCriteria()->pluck('id');
                $attach = [];
                foreach ($criteriaIds as $cid) {
                    $attach[$cid] = ['score' => 9];
                }
                if ($attach !== []) {
                    $reviewEval->criteria()->sync($attach);
                }
            }
            ProgressReport::firstOrCreate(
                ['evaluation_id' => $reviewEval->id],
                ['status' => 'ditinjau']
            );
        }

        // ------------------------------------------------------------------
        // 13. Non-Empty Real-Life Coverage (7 previously empty tables, live trial slots, & 6-Role Gmail Suite)
        // ------------------------------------------------------------------
        $this->seedSlice5RealLifeCoverage($bdg, $jkt, $today, $tz, $adminUser, $hrHq, $trainer1, $dev, $program, $activeEnrollment, $labBdg1, $proj1, $team, $deptAcad, $deptOps, $deptTech, $posTrnSr, $posCoord, $posHr, $posFin, $posOpsLead, $posDev, $shiftPagi, $shiftSiang, $annualLeave);
        $this->seedSlice6SixProgramsAndRichGmail($bdg, $jkt, $today, $tz, $trainer1, $labBdg1, $activeEnrollment);

        // Real Gmail alias demo accounts (emails land directly in afterscholacreativor@gmail.com Inbox!)
        $demoGmail = trim((string) env('DEMO_GMAIL', 'afterscholacreativor@gmail.com'));
        if (str_contains($demoGmail, '@')) {
            [$gmailUser, $gmailHost] = explode('@', $demoGmail, 2);
            $liveParentEmail = $gmailUser.'+ortu@'.$gmailHost;
            $liveCandEmail = $gmailUser.'+kandidat@'.$gmailHost;

            $liveParent = User::firstOrCreate(['email' => $liveParentEmail], [
                'name' => 'Ibu Ratna (Live Gmail Ortu)',
                'phone' => '+6281234560099',
                'pdp_consented_at' => now(),
                'password' => Hash::make('password'),
                'is_active' => true,
            ]);
            $liveParent->syncRoles(['parent']);

            if ($program) {
                $liveStudent = Student::firstOrCreate(
                    ['parent_id' => $liveParent->id, 'name' => 'Nadia Putri'],
                    [
                        'branch_id' => $bdg->id,
                        'student_code' => 'AS-STD-0099',
                        'pin_hash' => Hash::make('123456'),
                        'pin_enabled' => true,
                    ]
                );
                $liveLead = \App\Models\Lead::firstOrCreate(
                    ['parent_id' => $liveParent->id, 'name' => 'Nadia Putri', 'program_id' => $program->id],
                    [
                        'education_level' => 'sd',
                        'origin_school' => 'SD Salman Al Farisi Bandung',
                        'parent_email' => $liveParentEmail,
                        'branch_id' => $bdg->id,
                        'status' => 'leads',
                        'consented_at' => now(),
                    ]
                );
                $invNumber = 'INV/BDG/'.$today->format('Ym').'/9001';
                if (! Invoice::where('number', $invNumber)->exists()) {
                    $cols = array_flip(\Illuminate\Support\Facades\Schema::getColumnListing('registrations'));
                    $regPayload = array_intersect_key([
                        'lead_id' => $liveLead->id,
                        'student_id' => $liveStudent->id,
                        'branch_id' => $bdg->id,
                        'program_id' => $program->id,
                        'student_name' => 'Nadia Putri',
                        'education_level' => 'sd',
                        'origin_school' => 'SD Salman Al Farisi Bandung',
                        'parent_name' => $liveParent->name,
                        'parent_email' => $liveParentEmail,
                        'parent_phone' => $liveParent->phone,
                        'status' => 'terverifikasi',
                        'verified_at' => now(),
                        'type' => 'baru',
                    ], $cols);
                    $liveReg = \App\Models\Registration::create($regPayload);
                    Invoice::create([
                        'registration_id' => $liveReg->id,
                        'number' => $invNumber,
                        'subtotal' => (float) $program->price,
                        'discount_amount' => 0,
                        'amount' => (float) $program->price,
                        'due_date' => $today->copy()->addDays(7)->toDateString(),
                        'status' => 'unpaid',
                        'issued_at' => now(),
                    ]);
                }
            }

            // Live Gmail ATS Candidate ready for 1-Klik Hire (onboarding email lands directly in real Gmail Inbox!)
            JobApplication::firstOrCreate(
                ['job_posting_id' => $jobCodingBdg->id, 'email' => $liveCandEmail],
                [
                    'branch_id' => $bdg->id,
                    'applicant_name' => 'Salsa Azzahra (Live Gmail Kandidat)',
                    'phone' => '081288990077',
                    'education' => 'S1 Ilmu Komputer UPI',
                    'experience_years' => 2,
                    'portfolio_url' => 'https://github.com/salsa-demo',
                    'cover_letter' => 'Siap diuji 1-Klik Hire agar email atur password masuk ke Inbox Gmail asli.',
                    'resume_path' => 'hr-resumes/cv-nadia-demo.pdf',
                    'stage' => 'offer',
                    'rating' => 5,
                    'notes' => 'Siap 1-Klik Hire saat Live Demo!',
                    'reviewed_by' => $hrHq->id,
                ]
            );
        }
    }


    /**
     * Guarantee zero empty operational tables, live bookable trial slots on current date,
     * and complete 6-role Gmail alias accounts ready for Google Sign-In & SMTP testing.
     */
    private function seedSlice5RealLifeCoverage(
        Branch $bdg,
        Branch $jkt,
        Carbon $today,
        string $tz,
        User $adminUser,
        User $hrHq,
        ?User $trainer1,
        User $dev,
        ?Program $program,
        ?Enrollment $activeEnrollment,
        BranchRoom $labBdg1,
        Project $proj1,
        Team $team,
        Department $deptAcad,
        Department $deptOps,
        Department $deptTech,
        JobPosition $posTrnSr,
        JobPosition $posCoord,
        JobPosition $posHr,
        JobPosition $posFin,
        JobPosition $posOpsLead,
        JobPosition $posDev,
        WorkShift $shiftPagi,
        WorkShift $shiftSiang,
        LeaveType $annualLeave
    ): void {
        $year = (int) $today->format('Y');
        $nowTs = now();

        // A. Ensure bookable TrialSlots exist in the near future for all active programs (wizard /daftar-trial always alive)
        $activePrograms = Program::where('is_active', true)->orderBy('id')->take(4)->get();
        if ($trainer1) {
            foreach ($activePrograms as $pIdx => $prog) {
                $openCount = \App\Models\TrialSlot::bookable()->where('program_id', $prog->id)->count();
                if ($openCount < 2) {
                    foreach ([[2 + $pIdx, '10:00', $bdg->id], [5 + $pIdx, '14:00', $jkt->id]] as [$dayOff, $hhmm, $brId]) {
                        $startsAt = Carbon::parse($today->copy()->addDays($dayOff)->toDateString().' '.$hhmm, $tz);
                        $exists = \App\Models\TrialSlot::where('program_id', $prog->id)
                            ->where('branch_id', $brId)
                            ->where('starts_at', $startsAt)
                            ->exists();
                        if (! $exists) {
                            \App\Models\TrialSlot::create([
                                'branch_id' => $brId,
                                'program_id' => $prog->id,
                                'trainer_id' => $trainer1->id,
                                'starts_at' => $startsAt,
                                'capacity' => 8,
                                'is_open' => true,
                            ]);
                        }
                    }
                }
            }
        }

        // B. Populate Partner School Classrooms (classrooms) & Expo Reports (expo_reports)
        $school = \App\Models\School::firstOrCreate(
            ['name' => 'SD Salman Al Farisi Bandung'],
            ['address' => 'Jl. Tubagus Ismail VIII, Bandung', 'pic_name' => 'Ibu Ratna', 'pic_phone' => '+6281277766655']
        );
        foreach ([['Kelas Ekskul Coding A', 'Beginner'], ['Kelas Ekskul Coding B', 'Intermediate'], ['Kelas Robotika Junior', 'Explorer']] as [$cName, $cLevel]) {
            if (! DB::table('classrooms')->where('school_id', $school->id)->where('name', $cName)->exists()) {
                DB::table('classrooms')->insert([
                    'school_id' => $school->id,
                    'name' => $cName,
                    'level' => $cLevel,
                    'is_active' => true,
                    'created_at' => $nowTs,
                    'updated_at' => $nowTs,
                ]);
            }
        }

        if ($trainer1) {
            $trainer1->assignedSchools()->syncWithoutDetaching([$school->id]);
            foreach ([
                [$today->copy()->subDays(2)->toDateString(), 'Tim Robotika & Coding Bandung', 5, 'ya', 'Sangat antusias — lebih dari 45 siswa mencoba demo game Scratch dan robot line-follower.', 0, null, 'https://afterschola.id/karya'],
                [$today->copy()->subDays(9)->toDateString(), 'Tim Demo Trial CROC Junior', 4, 'sebagian', 'Antusias — siswa dan guru aktif bertanya mengenai jadwal kelas coding.', 1, 'Kabel proyektor ruang aula perlu adaptor HDMI cadangan.', 'https://afterschola.id/karya'],
            ] as [$exDate, $teamName, $rating, $onSched, $enth, $hasIssue, $issueNote, $docUrl]) {
                $expoExists = DB::table('expo_reports')
                    ->where('school_id', $school->id)
                    ->where('trainer_id', $trainer1->id)
                    ->whereDate('date', $exDate)
                    ->exists();
                if (! $expoExists) {
                    DB::table('expo_reports')->insert([
                        'school_id' => $school->id,
                        'trainer_id' => $trainer1->id,
                        'date' => $exDate,
                        'team_name' => $teamName,
                        'rating' => $rating,
                        'on_schedule' => $onSched,
                        'enthusiasm' => $enth,
                        'has_issue' => (int) $hasIssue,
                        'issue_note' => $issueNote,
                        'doc_url' => $docUrl,
                        'photo_paths' => json_encode(['branch-assets/demo-branch-bdg.png']),
                        'created_at' => $nowTs,
                        'updated_at' => $nowTs,
                    ]);
                }
            }
        }

        // C. Populate Priority Announcements (hot_issues) & Dismissal History (hot_issue_dismissals)
        $issueDefs = [
            ['Jadwal Pembukaan Pendaftaran Semester Genap', 'Pastikan seluruh slot trial bulan ini telah dicek kapasitasnya sebelum akhir pekan.', 'info', null, true],
            ['Pemeliharaan Perangkat Lab Robotika Bandung', 'Lab Robotika 2 akan menjalani kalibrasi kit Arduino pada hari Jumat pukul 11:00–13:00 WIB.', 'warning', $bdg->id, true],
        ];
        $firstIssueId = null;
        foreach ($issueDefs as [$hTitle, $hMsg, $hSev, $hBranch, $hActive]) {
            $existingId = DB::table('hot_issues')->where('title', $hTitle)->value('id');
            if (! $existingId) {
                $existingId = DB::table('hot_issues')->insertGetId([
                    'title' => $hTitle,
                    'message' => $hMsg,
                    'severity' => $hSev,
                    'is_active' => $hActive,
                    'branch_id' => $hBranch,
                    'created_by' => $adminUser->id,
                    'created_at' => $nowTs,
                    'updated_at' => $nowTs,
                ]);
            }
            $firstIssueId ??= $existingId;
        }
        if ($firstIssueId && ! DB::table('hot_issue_dismissals')->where('hot_issue_id', $firstIssueId)->where('user_id', $dev->id)->exists()) {
            DB::table('hot_issue_dismissals')->insert([
                'hot_issue_id' => $firstIssueId,
                'user_id' => $dev->id,
                'dismissed_at' => $nowTs,
            ]);
        }

        // D. Populate Developer Task Checklists, Gantt Dependencies & PDF Attachments
        $projTasks = Task::where('project_id', $proj1->id)->orderBy('id')->take(4)->get()->values();
        if ($projTasks->count() >= 3) {
            $t0 = $projTasks[0];
            $t1 = $projTasks[1];
            $t2 = $projTasks[2];

            foreach ([
                [$t0->id, 'Verifikasi signature_key Midtrans dengan secret sandbox', true],
                [$t0->id, 'Uji idempotensi webhook settlement berulang', true],
                [$t1->id, 'Pasang widget Turnstile di 5 formulir publik', true],
                [$t1->id, 'Verifikasi auto-reset token saat validasi 422', true],
                [$t2->id, 'Uji render TTD & Stempel PNG pada 4 template PDF', true],
                [$t2->id, 'Verifikasi pratinjau PDF di tombol studio dokumen', false],
            ] as [$tid, $cTitle, $isDone]) {
                if (! DB::table('task_checklist_items')->where('task_id', $tid)->where('title', $cTitle)->exists()) {
                    DB::table('task_checklist_items')->insert([
                        'task_id' => $tid,
                        'title' => $cTitle,
                        'is_done' => $isDone,
                        'created_at' => $nowTs,
                        'updated_at' => $nowTs,
                    ]);
                }
            }

            foreach ([[$t1->id, $t0->id], [$t2->id, $t1->id]] as [$tid, $depId]) {
                if (! DB::table('task_dependencies')->where('task_id', $tid)->where('depends_on_id', $depId)->exists()) {
                    DB::table('task_dependencies')->insert([
                        'task_id' => $tid,
                        'depends_on_id' => $depId,
                        'created_at' => $nowTs,
                        'updated_at' => $nowTs,
                    ]);
                }
            }

            $loc = Storage::disk('local');
            $attFiles = [
                [$t0->id, 'checklist-verifikasi-midtrans.pdf', 'task-attachments/demo-checklist-midtrans.pdf', 'Checklist Verifikasi Integrasi Midtrans After Schola'],
                [$t2->id, 'audit-layout-template-pdf.pdf', 'task-attachments/demo-audit-template-pdf.pdf', 'Audit Layout TTD dan Stempel 4 Dokumen PDF After Schola'],
            ];
            foreach ($attFiles as [$tid, $origName, $attPath, $pdfHeading]) {
                if (! $loc->exists($attPath)) {
                    $loc->put($attPath, $this->makeMinimalPdf($pdfHeading));
                }
                if (! DB::table('task_attachments')->where('task_id', $tid)->where('original_name', $origName)->exists()) {
                    DB::table('task_attachments')->insert([
                        'task_id' => $tid,
                        'user_id' => $dev->id,
                        'original_name' => $origName,
                        'path' => $attPath,
                        'mime' => 'application/pdf',
                        'size' => strlen((string) $loc->get($attPath)),
                        'created_at' => $nowTs,
                        'updated_at' => $nowTs,
                    ]);
                }
            }
        }

        // E. Complete 6-Role Real-Life Gmail Alias Accounts (ready for Google Sign-In & real Gmail SMTP delivery)
        $demoGmail = trim((string) env('DEMO_GMAIL', 'afterscholacreativor@gmail.com'));
        if (str_contains($demoGmail, '@')) {
            [$gmailUser, $gmailHost] = explode('@', $demoGmail, 2);
            $allPerms = \App\Support\FunctionPermissions::ALL;

            $gmailStaffDefs = [
                ['alias' => 'admin', 'name' => 'Admin Pusat (Gmail)', 'phone' => '+628121001001', 'role' => 'management', 'scope' => 'all', 'perms' => $allPerms, 'dept' => $deptOps, 'pos' => $posOpsLead, 'shift' => $shiftPagi, 'code' => 'EMP-GML-001', 'type' => 'pkwtt', 'base' => 9500000],
                ['alias' => 'koordinator', 'name' => 'Koordinator Bandung (Gmail)', 'phone' => '+628121001002', 'role' => 'management', 'scope' => 'assigned', 'perms' => ['manage trial slots', 'manage leads', 'verify registrations', 'manage classes', 'assign trainers', 'manage schedule', 'review reports', 'view all attendance', 'manage programs'], 'dept' => $deptAcad, 'pos' => $posCoord, 'shift' => $shiftPagi, 'code' => 'EMP-GML-002', 'type' => 'pkwtt', 'base' => 7200000],
                ['alias' => 'keuangan', 'name' => 'Staf Keuangan (Gmail)', 'phone' => '+628121001003', 'role' => 'finance', 'scope' => 'all', 'perms' => [], 'dept' => $deptOps, 'pos' => $posFin, 'shift' => $shiftPagi, 'code' => 'EMP-GML-003', 'type' => 'pkwtt', 'base' => 6800000],
                ['alias' => 'hr', 'name' => 'HR Manager (Gmail)', 'phone' => '+628121001004', 'role' => 'hr', 'scope' => 'all', 'perms' => [], 'dept' => $deptOps, 'pos' => $posHr, 'shift' => $shiftPagi, 'code' => 'EMP-GML-004', 'type' => 'pkwtt', 'base' => 7500000],
                ['alias' => 'trainer', 'name' => 'Trainer Bandung (Gmail)', 'phone' => '+628121001005', 'role' => 'trainer', 'scope' => 'assigned', 'perms' => [], 'dept' => $deptAcad, 'pos' => $posTrnSr, 'shift' => $shiftSiang, 'code' => 'EMP-GML-005', 'type' => 'pkwt', 'base' => 6000000],
                ['alias' => 'dev', 'name' => 'Engineer Platform (Gmail)', 'phone' => '+628121001006', 'role' => 'developer', 'scope' => 'all', 'perms' => [], 'dept' => $deptTech, 'pos' => $posDev, 'shift' => $shiftPagi, 'code' => 'EMP-GML-006', 'type' => 'pkwtt', 'base' => 8500000],
            ];

            foreach ($gmailStaffDefs as $gIdx => $gd) {
                $email = $gmailUser.'+'.$gd['alias'].'@'.$gmailHost;
                $u = User::firstOrCreate(['email' => $email], [
                    'name' => $gd['name'],
                    'phone' => $gd['phone'],
                    'pdp_consented_at' => $nowTs,
                    'password' => Hash::make('password'),
                    'is_active' => true,
                    'branch_scope' => $gd['scope'],
                ]);
                $u->syncRoles([$gd['role']]);
                if ($gd['perms'] !== []) {
                    $u->syncPermissions($gd['perms']);
                }
                if ($gd['scope'] === 'assigned') {
                    $u->branches()->syncWithoutDetaching([$bdg->id]);
                }

                $emp = EmployeeProfile::firstOrCreate(['user_id' => $u->id], [
                    'branch_id' => $bdg->id,
                    'department_id' => $gd['dept']->id,
                    'job_position_id' => $gd['pos']->id,
                    'work_shift_id' => $gd['shift']->id,
                    'employee_code' => $gd['code'],
                    'employment_type' => $gd['type'],
                    'employment_status' => 'aktif',
                    'join_date' => $today->copy()->subMonths(6)->toDateString(),
                    'nik' => '327302150696'.str_pad((string) ($gIdx + 11), 4, '0', STR_PAD_LEFT),
                    'npwp' => '327302150696'.str_pad((string) ($gIdx + 11), 4, '0', STR_PAD_LEFT),
                    'ptkp_status' => 'TK/0',
                    'bank_name' => 'Bank BJB (Bank Jabar Banten)',
                    'bank_account_number' => '0098765432'.str_pad((string) ($gIdx + 1), 2, '0', STR_PAD_LEFT),
                    'bank_account_holder' => $u->name,
                    'emergency_contact_name' => 'Keluarga '.$u->name,
                    'emergency_contact_phone' => '+6281322990'.str_pad((string) ($gIdx + 1), 3, '0', STR_PAD_LEFT),
                    'address' => 'Kota Bandung, Jawa Barat',
                ]);

                SalaryStructure::firstOrCreate(['employee_profile_id' => $emp->id], [
                    'base_salary' => $gd['base'],
                    'fixed_allowance' => 750000,
                    'transport_allowance' => 400000,
                    'meal_allowance' => 400000,
                    'session_rate_utama' => $gd['role'] === 'trainer' ? 125000 : 0,
                    'session_rate_asisten' => $gd['role'] === 'trainer' ? 75000 : 0,
                    'session_rate_pengganti' => $gd['role'] === 'trainer' ? 150000 : 0,
                    'bpjs_kesehatan_enrolled' => true,
                    'bpjs_tk_enrolled' => true,
                ]);

                EmploymentContract::firstOrCreate(['contract_number' => strtoupper($gd['type']).'/GML/'.$year.'/'.str_pad((string) ($gIdx + 1), 3, '0', STR_PAD_LEFT)], [
                    'employee_profile_id' => $emp->id,
                    'contract_type' => $gd['type'],
                    'start_date' => $today->copy()->subMonths(6)->toDateString(),
                    'end_date' => $gd['type'] === 'pkwt' ? $today->copy()->addMonths(6)->toDateString() : null,
                    'base_salary' => $gd['base'],
                    'status' => 'active',
                    'document_path' => 'hr-documents/demo-kontrak-kerja.pdf',
                    'created_by' => $hrHq->id,
                ]);

                LeaveBalance::firstOrCreate(
                    ['employee_profile_id' => $emp->id, 'leave_type_id' => $annualLeave->id, 'year' => $year],
                    ['allocated_days' => 12, 'used_days' => 1]
                );

                if (! StaffAttendance::where('employee_profile_id', $emp->id)->whereDate('date', $today->toDateString())->exists()) {
                    StaffAttendance::create([
                        'employee_profile_id' => $emp->id,
                        'date' => $today->toDateString(),
                        'branch_id' => $bdg->id,
                        'work_shift_id' => $gd['shift']->id,
                        'work_mode' => 'onsite',
                        'clock_in_at' => Carbon::parse($today->toDateString().' 08:20', $tz),
                        'clock_out_at' => null,
                        'status' => 'hadir',
                        'late_minutes' => 0,
                        'clock_in_lat' => -6.9218400,
                        'clock_in_lng' => 107.6947100,
                        'clock_in_distance_meters' => 15,
                        'is_outside_geofence' => false,
                    ]);
                }

                if ($gd['role'] === 'developer') {
                    $team->members()->syncWithoutDetaching([$u->id]);
                }
                if ($gd['role'] === 'trainer' && $activeEnrollment) {
                    $u->assignedSchools()->syncWithoutDetaching([$school->id]);
                    \App\Models\TrainerAssignment::firstOrCreate(
                        ['class_group_id' => $activeEnrollment->class_group_id, 'trainer_id' => $u->id],
                        ['role' => 'asisten']
                    );
                }
            }
        }
    }


    /**
     * Guarantee 6 full Bandung academy programs (with levels, rubrics, open trial slots & LMS modules)
     * plus rich operational records for Gmail +trainer (live today session + check-in) and +ortu (active child + report + QR cert).
     */
    private function seedSlice6SixProgramsAndRichGmail(
        Branch $bdg,
        Branch $jkt,
        Carbon $today,
        string $tz,
        ?User $trainer1,
        BranchRoom $labBdg1,
        ?Enrollment $activeEnrollment
    ): void {
        $sixCatalog = [
            ['Coding & Game Dev Junior', 'SD', 'offline', 650000, 'Coding', '7-12 thn', 'Scratch 3.0 & Blockly', 'Mini Game 2D Interaktif', 'program-assets/demo-prog-coding.png', 'program-assets/demo-silabus-coding.pdf'],
            ['Robotika & Smart IoT', 'SMP', 'offline', 780000, 'Robotik', '10-15 thn', 'Arduino UNO & Sensor', 'Smart Plant Watering IoT', 'program-assets/demo-prog-robotik.png', 'program-assets/demo-silabus-robotik.pdf'],
            ['Creativor Desain & Animasi', 'SD', 'offline', 600000, 'Creativor', '7-13 thn', 'Canva & Scratch Animation', 'Film Animasi Pendek 6 Adegan', 'program-assets/demo-prog-speaking.png', 'program-assets/demo-silabus-coding.pdf'],
            ['Python & Web AI Teen', 'SMA', 'online', 850000, 'Coding', '14-18 thn', 'Python, HTML/CSS & AI Studio', 'Aplikasi Web & Chatbot Mini', 'program-assets/demo-prog-coding.png', 'program-assets/demo-silabus-coding.pdf'],
            ['Public Speaking & Podcast Kids', 'SD', 'offline', 550000, 'Public Speaking', '8-14 thn', 'Studio Mic & Storytelling Deck', 'Mini Podcast Karya Siswa', 'program-assets/demo-prog-speaking.png', 'program-assets/demo-silabus-robotik.pdf'],
            ['English Brain-Based Club', 'SMP', 'online', 575000, 'Bahasa Inggris', '9-15 thn', 'Conversation Cards & Video', 'Presentasi Bahasa Inggris', 'program-assets/demo-prog-english.png', 'program-assets/demo-silabus-coding.pdf'],
        ];

        $demoGmail = trim((string) env('DEMO_GMAIL', 'afterscholacreativor@gmail.com'));
        $gmailTrainer = null;
        $gmailParent = null;
        if (str_contains($demoGmail, '@')) {
            [$gUser, $gHost] = explode('@', $demoGmail, 2);
            $gmailTrainer = User::where('email', $gUser.'+trainer@'.$gHost)->first();
            $gmailParent = User::firstOrCreate(['email' => $gUser.'+ortu@'.$gHost], [
                'name' => 'Ibu Ratna (Live Gmail Ortu)',
                'phone' => '+6281234560099',
                'pdp_consented_at' => now(),
                'password' => Hash::make('password'),
                'is_active' => true,
            ]);
            $gmailParent->syncRoles(['parent']);
        }
        $slotTrainer = $gmailTrainer ?? $trainer1;

        foreach ($sixCatalog as $idx => [$pName, $pJenjang, $pTipe, $pPrice, $pCluster, $pAge, $pTools, $pCap, $pCover, $pSilabus]) {
            if (Program::where('is_active', true)->count() >= 6 && ! Program::where('name', $pName)->exists()) {
                continue;
            }
            $prog = Program::firstOrCreate(
                ['name' => $pName],
                [
                    'jenjang' => $pJenjang,
                    'tipe' => $pTipe,
                    'price' => $pPrice,
                    'description' => "Program unggulan {$pName} berbasis Brain-Based Learning dengan pendampingan proyek mingguan dan raport 6-bagian.",
                    'cluster' => $pCluster,
                    'age_range' => $pAge,
                    'tools_used' => $pTools,
                    'capstone_project' => $pCap,
                    'cover_image_path' => $pCover,
                    'syllabus_pdf_path' => $pSilabus,
                    'duration_minutes' => 90,
                    'sessions_quota' => 8,
                    'is_active' => true,
                ]
            );

            // Ensure >= 2 levels
            $lvl1 = $prog->levels()->firstOrCreate(['name' => 'Beginner'], ['sort_order' => 1]);
            $prog->levels()->firstOrCreate(['name' => 'Explorer'], ['sort_order' => 2]);

            // Ensure >= 3 rubric criteria
            foreach (['Logika & Pemecahan Masalah', 'Kreativitas Karya', 'Presentasi & Kolaborasi'] as $critName) {
                $prog->rubricCriteria()->firstOrCreate(['name' => $critName], ['max_score' => 10]);
            }

            // Ensure >= 2 published LMS modules on level 1
            for ($mNo = 1; $mNo <= 2; $mNo++) {
                LearningModule::firstOrCreate(
                    ['program_level_id' => $lvl1->id, 'sort_order' => $mNo],
                    [
                        'title' => "Modul {$mNo}: {$pName} ({$lvl1->name})",
                        'tools_used' => $pTools,
                        'summary' => "Materi praktik terpandu sesi {$mNo} untuk membangun {$pCap}.",
                        'material_url' => 'https://scratch.mit.edu/ideas',
                        'slide_pdf_path' => 'lms-materials/demo-slide-modul-1.pdf',
                        'starter_file_path' => 'lms-materials/demo-starter-modul-1.pdf',
                        'assignment_prompt' => "Selesaikan latihan modul {$mNo} lalu kirimkan tautan atau foto karyamu!",
                        'estimated_minutes' => 90,
                        'is_published' => true,
                    ]
                );
            }

            // Ensure >= 2 open future trial slots per program
            if ($slotTrainer && \App\Models\TrialSlot::bookable()->where('program_id', $prog->id)->count() < 2) {
                foreach ([[3 + ($idx % 4), '10:00', $bdg->id], [6 + ($idx % 4), '14:00', $jkt->id]] as [$dOff, $hhmm, $brId]) {
                    $startsAt = Carbon::parse($today->copy()->addDays($dOff)->toDateString().' '.$hhmm, $tz);
                    if (! \App\Models\TrialSlot::where('program_id', $prog->id)->where('branch_id', $brId)->where('starts_at', $startsAt)->exists()) {
                        \App\Models\TrialSlot::create([
                            'branch_id' => $brId,
                            'program_id' => $prog->id,
                            'trainer_id' => $slotTrainer->id,
                            'starts_at' => $startsAt,
                            'capacity' => 8,
                            'is_open' => true,
                        ]);
                    }
                }
            }
        }

        // Enrich Gmail +trainer as primary trainer on a live session TODAY + checked-in morning session (for Rekap & ESS honor)
        if ($gmailTrainer && $activeEnrollment) {
            \App\Models\TrainerAssignment::updateOrCreate(
                ['class_group_id' => $activeEnrollment->class_group_id, 'trainer_id' => $gmailTrainer->id],
                ['role' => 'utama']
            );
            $gmailMorning = ClassSession::where('class_group_id', $activeEnrollment->class_group_id)
                ->where('trainer_id', $gmailTrainer->id)
                ->whereDate('date', $today->toDateString())
                ->first();
            if (! $gmailMorning) {
                $nextNo = (int) ClassSession::where('class_group_id', $activeEnrollment->class_group_id)->max('meeting_no') + 1;
                $gmailMorning = ClassSession::create([
                    'class_group_id' => $activeEnrollment->class_group_id,
                    'trainer_id' => $gmailTrainer->id,
                    'date' => $today->toDateString(),
                    'start_time' => '10:00',
                    'end_time' => '11:30',
                    'meeting_no' => max(1, $nextNo),
                    'mode' => 'onsite',
                    'branch_room_id' => $labBdg1->id,
                    'note' => 'Sesi live Trainer Gmail hari ini.',
                ]);
            }
            \App\Models\TrainerAttendance::firstOrCreate(
                ['class_session_id' => $gmailMorning->id, 'trainer_id' => $gmailTrainer->id],
                [
                    'status' => 'hadir',
                    'check_in_at' => Carbon::parse($today->toDateString().' 09:55', $tz),
                    'photo_path' => 'branch-assets/demo-branch-bdg.png',
                    'latitude' => -6.9218400,
                    'longitude' => 107.6947100,
                    'note' => 'Check-in tepat waktu Trainer Gmail.',
                ]
            );
        }

        // Enrich Gmail +ortu with an active enrolled child + attendance + progress artwork + published report & QR cert
        if ($gmailParent && $activeEnrollment && $slotTrainer) {
            $nadia = Student::firstOrCreate(
                ['parent_id' => $gmailParent->id, 'name' => 'Nadia Putri'],
                [
                    'branch_id' => $bdg->id,
                    'student_code' => 'AS-STD-0099',
                    'pin_hash' => Hash::make('123456'),
                    'pin_enabled' => true,
                    'origin_class' => 'Kelas 4 SD',
                ]
            );
            $nadiaEnroll = Enrollment::firstOrCreate(
                ['class_group_id' => $activeEnrollment->class_group_id, 'student_id' => $nadia->id],
                [
                    'start_date' => $today->copy()->subDays(21)->toDateString(),
                    'status' => 'aktif',
                    'sessions_quota' => 8,
                    'sessions_used' => 3,
                ]
            );
            $sampleSession = ClassSession::where('class_group_id', $activeEnrollment->class_group_id)->orderBy('id')->first();
            if ($sampleSession) {
                StudentAttendance::firstOrCreate(
                    ['class_session_id' => $sampleSession->id, 'student_id' => $nadia->id],
                    ['is_present' => true, 'attendance_status' => 'hadir', 'note' => 'Aktif membuat proyek game.']
                );
                if (! ProgressNote::where('student_id', $nadia->id)->where('project_title', 'Game Petualangan Nusantara')->exists()) {
                    ProgressNote::create([
                        'class_session_id' => $sampleSession->id,
                        'student_id' => $nadia->id,
                        'project_title' => 'Game Petualangan Nusantara',
                        'trainer_id' => $slotTrainer->id,
                        'note' => 'Nadia sangat teliti menyusun blok logika animasi dan percaya diri menjelaskan karyanya.',
                        'project_url' => 'https://scratch.mit.edu/projects/10128407/',
                        'attachment_path' => 'progress-projects/demo-karya-game.png',
                        'portfolio_category' => 'game',
                        'is_featured_portfolio' => true,
                    ]);
                }
            }
            $nadiaEval = \App\Models\Evaluation::firstOrCreate(
                ['enrollment_id' => $nadiaEnroll->id, 'period' => $today->copy()->subMonth()->format('Y-m')],
                [
                    'summary' => 'Capaian kompetensi sangat baik pada logika dasar, kreativitas desain game, dan kolaborasi kelompok.',
                    'evaluator_id' => $slotTrainer->id,
                ]
            );
            $progCrit = $activeEnrollment->classGroup?->program?->rubricCriteria()->pluck('id') ?? collect();
            if ($nadiaEval->criteria()->count() === 0 && $progCrit->isNotEmpty()) {
                $sync = [];
                foreach ($progCrit as $cid) {
                    $sync[$cid] = ['score' => 9];
                }
                $nadiaEval->criteria()->sync($sync);
            }
            ProgressReport::firstOrCreate(
                ['evaluation_id' => $nadiaEval->id],
                [
                    'status' => 'terkirim',
                    'sent_at' => now()->subDays(3),
                    'certificate_code' => 'AS-CERT-DEMO-NADIA-'.$today->format('Y'),
                ]
            );
        }
    }

    /** Idempotently create a realistic monthly PayrollRun with full PPh 21 TER & BPJS calculations. */
    private function seedPayrollRun(int $branchId, Carbon $monthDate, string $status, array $employees, int $actorId, string $notes): void
    {
        if ($employees === []) {
            return;
        }
        $period = $monthDate->format('Y-m');
        if (PayrollRun::where('period_month', $period)->where('run_type', 'regular')->where('branch_id', $branchId)->exists()) {
            return;
        }

        $run = PayrollRun::create([
            'branch_id' => $branchId,
            'period_month' => $period,
            'run_type' => 'regular',
            'period_start' => $monthDate->copy()->startOfMonth()->toDateString(),
            'period_end' => $monthDate->copy()->endOfMonth()->toDateString(),
            'status' => $status,
            'generated_by' => $actorId,
            'finalized_by' => in_array($status, ['finalized', 'paid'], true) ? $actorId : null,
            'finalized_at' => in_array($status, ['finalized', 'paid'], true) ? now()->subDays(5) : null,
            'paid_at' => $status === 'paid' ? now()->subDays(3) : null,
            'notes' => $notes,
        ]);

        foreach ($employees as $emp) {
            $st = $emp->salaryStructure;
            $base = (float) ($st?->base_salary ?? 0);
            $fixed = (float) ($st?->fixed_allowance ?? 0);
            $varAllow = round((float) ($st?->transport_allowance ?? 0) + (float) ($st?->meal_allowance ?? 0), 2);
            $isTrainer = str_contains($emp->employee_code, 'BDG-001') || $emp->employment_type === 'mitra_trainer';
            $sUtama = $isTrainer ? 10 : 0;
            $sPengganti = $isTrainer ? 2 : 0;
            $honor = $isTrainer
                ? round($sUtama * (float) ($st?->session_rate_utama ?: 125000) + $sPengganti * (float) ($st?->session_rate_pengganti ?: 150000), 0)
                : 0.0;
            $otMin = $emp->employee_code === 'EMP-BDG-001' ? 120 : 0;
            $otPay = $otMin > 0 ? 115000.0 : 0.0;

            $calc = PayrollCalculator::calculate([
                'employment_type' => $emp->employment_type,
                'ptkp_status' => $emp->ptkp_status,
                'base_salary' => $base,
                'fixed_allowance' => $fixed,
                'variable_allowance' => $varAllow,
                'teaching_honor' => $honor,
                'overtime_pay' => $otPay,
                'bonus_amount' => 0,
                'reimbursement_total' => 0,
                'other_deductions' => 0,
                'bpjs_kesehatan_enrolled' => $emp->employment_type !== 'mitra_trainer',
                'bpjs_tk_enrolled' => $emp->employment_type !== 'mitra_trainer',
            ]);

            PayrollItem::create([
                'payroll_run_id' => $run->id,
                'employee_profile_id' => $emp->id,
                'branch_id' => $emp->branch_id,
                'employee_code' => $emp->employee_code,
                'employee_name' => $emp->user?->name ?? $emp->employee_code,
                'employment_type' => $emp->employment_type,
                'ptkp_status' => $emp->ptkp_status,
                'work_days_present' => 22,
                'late_days' => $emp->employee_code === 'EMP-BDG-001' ? 1 : 0,
                'sessions_utama' => $sUtama,
                'sessions_asisten' => 0,
                'sessions_pengganti' => $sPengganti,
                'overtime_minutes' => $otMin,
                'base_salary' => $base,
                'fixed_allowance' => $fixed,
                'variable_allowance' => $varAllow,
                'teaching_honor' => $honor,
                'overtime_pay' => $otPay,
                'bonus_amount' => 0,
                'reimbursement_total' => 0,
                'other_deductions' => 0,
                'bank_name' => $emp->bank_name,
                'bank_account_number' => $emp->bank_account_number,
                'bank_account_holder' => $emp->bank_account_holder,
                ...$calc,
            ]);
        }

        $run->recalculateTotals();
    }

    /** Generate real PNG images (via GD, DomPDF & Chrome compatible) + standards-compliant minimal PDFs. */
    private function seedRichMediaAssets(): void
    {
        $pub = Storage::disk('public');
        $loc = Storage::disk('local');

        $pngBanners = [
            'promo-banners/demo-croc-2026.png' => ['CROC 2026 BANDUNG', 'Kompetisi Coding & Robotik SD SMP SMA', [11, 42, 91], [248, 178, 27]],
            'promo-banners/demo-sibling-20.png' => ['PROMO KAKAK-BERADIK 20%', 'Gunakan Kode SIBLING20 saat Checkout', [30, 58, 138], [248, 178, 27]],
            'promo-banners/demo-branch-jkt-promo.png' => ['STUDIO AI & PYTHON KEMANG', 'Potongan Rp50.000 Kode HEMAT50K', [15, 118, 110], [248, 178, 27]],
            'program-assets/demo-prog-coding.png' => ['CODING & GAME DEV', 'Scratch 3.0 & Python Project-Based', [29, 78, 216], [248, 178, 27]],
            'program-assets/demo-prog-robotik.png' => ['ROBOTIKA & IOT LAB', 'Arduino, Sensor & Otomasi Pintar', [194, 65, 12], [248, 178, 27]],
            'program-assets/demo-prog-english.png' => ['ENGLISH INTERACTIVE', 'Brain-Based Conversation & Storytelling', [67, 56, 202], [248, 178, 27]],
            'program-assets/demo-prog-speaking.png' => ['PUBLIC SPEAKING STUDIO', 'Percaya Diri, Podcast & Presentasi', [180, 83, 9], [248, 178, 27]],
            'branch-assets/demo-branch-bdg.png' => ['CABANG BANDUNG', 'Cisaranten Wetan - Lab Coding & Robotik', [11, 42, 91], [16, 185, 129]],
            'branch-assets/demo-branch-jkt.png' => ['CABANG JAKARTA', 'Kemang Raya - Studio Coding & AI', [15, 23, 42], [59, 130, 246]],
            'article-covers/demo-article-coding.png' => ['BERPIKIR KOMPUTASIONAL', 'Panduan Orang Tua Memulai Coding Anak', [11, 42, 91], [248, 178, 27]],
            'article-covers/demo-article-robotik.png' => ['CODING VS ROBOTIK', 'Kenali Minat Visual & Kinestetik Anak', [124, 45, 18], [248, 178, 27]],
            'progress-projects/demo-karya-game.png' => ['SPACE ROCKET CATCHER', 'Karya Game 2D Scratch 3.0 Siswa', [37, 99, 235], [248, 178, 27]],
            'progress-projects/demo-karya-web.png' => ['WEB TATA SURYA', 'Proyek HTML CSS Interaktif Siswa', [15, 118, 110], [248, 178, 27]],
            'progress-projects/demo-karya-app.png' => ['APP CATATAN TUGAS', 'Prototipe Mobile App Karya Siswa', [126, 34, 206], [248, 178, 27]],
            'progress-projects/demo-karya-iot.png' => ['SMART PLANT IOT', 'Sensor Kelembapan Arduino Karya Siswa', [4, 120, 87], [248, 178, 27]],
            'progress-projects/demo-karya-desain.png' => ['ANIMASI BUMI HIJAU', 'Ilustrasi & Cerita Digital Creativor', [190, 24, 93], [248, 178, 27]],
        ];

        foreach ($pngBanners as $path => [$title, $sub, $bgRgb, $accRgb]) {
            if (! $pub->exists($path)) {
                $pub->put($path, $this->makePngBanner($title, $sub, $bgRgb, $accRgb));
            }
        }

        // Crisp PNG Signatures & Official Stamp for 4 PDF templates
        if (! $pub->exists('doc-templates/demo-ttd-1.png')) {
            $pub->put('doc-templates/demo-ttd-1.png', $this->makeSignaturePng('Budi Santoso', 0));
        }
        if (! $pub->exists('doc-templates/demo-ttd-2.png')) {
            $pub->put('doc-templates/demo-ttd-2.png', $this->makeSignaturePng('Rina Kartika', 1));
        }
        if (! $pub->exists('doc-templates/demo-stempel-resmi.png')) {
            $pub->put('doc-templates/demo-stempel-resmi.png', $this->makeStampPng());
        }

        // Downloadable Public PDFs
        foreach ([
            'promo-banners/demo-juknis-croc-2026.pdf' => 'Petunjuk Teknis CROC 2026 After Schola Bandung',
            'promo-banners/demo-brosur-paket.pdf' => 'Brosur Program & Promo Kakak-Beradik After Schola 2026',
            'program-assets/demo-silabus-coding.pdf' => 'Silabus Kurikulum Coding & Game Dev After Schola',
            'program-assets/demo-silabus-robotik.pdf' => 'Silabus Kurikulum Robotika & IoT After Schola',
            'lms-materials/demo-slide-modul-1.pdf' => 'Slide LMS Modul 1 - Logika Algoritma & Animasi Roket',
            'lms-materials/demo-starter-modul-1.pdf' => 'Starter Kit Modul 1 After Schola',
            'lms-materials/demo-slide-modul-2.pdf' => 'Slide LMS Modul 2 - Mini Game Catch & Score',
            'lms-materials/demo-starter-modul-2.pdf' => 'Starter Kit Modul 2 After Schola',
        ] as $path => $heading) {
            if (! $pub->exists($path)) {
                $pub->put($path, $this->makeMinimalPdf($heading));
            }
        }

        // Private Local Disk PDFs (HR Resumes, Reimbursements, Contracts, KTP/NPWP, Medical Leave)
        foreach ([
            'hr-resumes/cv-nadia-demo.pdf' => 'CV Nadia Kusuma Putri - Kandidat Trainer Coding Bandung',
            'hr-resumes/cv-bagas-demo.pdf' => 'CV Bagas Pratama - Kandidat Mitra Trainer Python Jakarta',
            'hr-reimbursements/demo-struk-transport.pdf' => 'Bukti Transport Kunjungan Trial Sekolah Rp 125.000',
            'hr-reimbursements/demo-struk-alat.pdf' => 'Nota Pembelian Kabel Jumper & Baterai Robotika Rp 185.000',
            'hr-reimbursements/demo-struk-internet.pdf' => 'Bukti Pembelian Kuota Operasional Deployment Rp 150.000',
            'hr-documents/demo-kontrak-kerja.pdf' => 'Perjanjian Kerja Resmi After Schola Indonesia 2026',
            'hr-documents/demo-ktp-karyawan.pdf' => 'Dokumen Identitas Karyawan (Privat HR Demo)',
            'hr-documents/demo-npwp-karyawan.pdf' => 'Dokumen NPWP Karyawan (Privat HR Demo)',
            'hr-leave-attachments/demo-surat-dokter.pdf' => 'Surat Keterangan Dokter Izin Sakit (Privat HR Demo)',
        ] as $path => $heading) {
            if (! $loc->exists($path)) {
                $loc->put($path, $this->makeMinimalPdf($heading));
            }
        }
    }

    /** Generate a crisp 640x360 PNG graphic using PHP GD (fallback 1x1 PNG if GD unavailable). */
    private function makePngBanner(string $title, string $subtitle, array $bgRgb, array $accRgb): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        }
        $im = imagecreatetruecolor(640, 360);
        $bg = imagecolorallocate($im, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
        $acc = imagecolorallocate($im, $accRgb[0], $accRgb[1], $accRgb[2]);
        $white = imagecolorallocate($im, 255, 255, 255);
        $soft = imagecolorallocate($im, 226, 232, 240);
        $dark = imagecolorallocate($im, 11, 42, 91);

        imagefilledrectangle($im, 0, 0, 640, 360, $bg);
        imagefilledellipse($im, 560, 70, 210, 210, $acc);
        imagefilledrectangle($im, 36, 40, 185, 72, $acc);
        imagestring($im, 3, 56, 49, 'AFTER SCHOLA', $dark);
        imagestring($im, 5, 36, 155, $title, $white);
        imagestring($im, 4, 36, 195, $subtitle, $soft);
        imagefilledrectangle($im, 36, 250, 240, 255, $acc);

        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    /** Generate a clean transparent-background signature PNG for DomPDF templates. */
    private function makeSignaturePng(string $name, int $variant): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        }
        $im = imagecreatetruecolor(220, 72);
        imagesavealpha($im, true);
        $trans = imagecolorallocatealpha($im, 255, 255, 255, 127);
        imagefill($im, 0, 0, $trans);
        $ink = imagecolorallocate($im, 11, 42, 91);
        imagesetthickness($im, 2);

        $pts = $variant === 0
            ? [[20, 50], [45, 18], [62, 46], [92, 22], [122, 42], [158, 25], [195, 38]]
            : [[24, 42], [55, 16], [78, 52], [110, 20], [140, 46], [176, 22], [202, 34]];
        for ($i = 0; $i < count($pts) - 1; $i++) {
            imageline($im, $pts[$i][0], $pts[$i][1], $pts[$i + 1][0], $pts[$i + 1][1], $ink);
        }
        imagestring($im, 2, 52, 54, $name, $ink);

        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    /** Generate an official circular stamp PNG for DomPDF templates. */
    private function makeStampPng(): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        }
        $im = imagecreatetruecolor(120, 120);
        imagesavealpha($im, true);
        $trans = imagecolorallocatealpha($im, 255, 255, 255, 127);
        imagefill($im, 0, 0, $trans);
        $blue = imagecolorallocate($im, 29, 78, 216);
        imagesetthickness($im, 3);
        imageellipse($im, 60, 60, 108, 108, $blue);
        imagesetthickness($im, 1);
        imageellipse($im, 60, 60, 94, 94, $blue);
        imagestring($im, 2, 38, 36, 'RESMI', $blue);
        imagestring($im, 2, 20, 54, 'AFTER SCHOLA', $blue);
        imagestring($im, 2, 34, 72, 'BANDUNG', $blue);

        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    /** Produce a standards-compliant minimal single-page PDF 1.4 binary string. */
    private function makeMinimalPdf(string $heading): string
    {
        $safe = preg_replace('/[^A-Za-z0-9 \-.,:\/]/', '', $heading) ?: 'After Schola Demo Document';
        $stream = "BT /F1 14 Tf 50 750 Td ({$safe}) Tj 0 -24 Td (Dokumen contoh resmi untuk Uji & Demo Lokal After Schola.) Tj ET";
        $len = strlen($stream);

        return "%PDF-1.4\n"
            ."1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
            ."2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n"
            ."3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj\n"
            ."4 0 obj << /Length {$len} >> stream\n{$stream}\nendstream endobj\n"
            ."5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n"
            ."xref\n0 6\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n0000000241 00000 n \n0000000380 00000 n \n"
            ."trailer << /Size 6 /Root 1 0 R >>\nstartxref\n450\n%%EOF\n";
    }
}
