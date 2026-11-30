<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use App\Models\JobPosition;
use App\Models\JobPosting;
use App\Models\KpiTemplate;
use App\Models\LearningModule;
use App\Models\LeaveType;
use App\Models\Program;
use App\Models\ProgressNote;
use App\Models\ProgressReport;
use App\Models\SalaryStructure;
use App\Models\SchoolPartnershipInquiry;
use App\Models\Student;
use App\Models\TrialWaitlist;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WorkShift;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Idempotent commercial showcase seeder for Patch 09–17.
 * Run after RoleSeeder & RegularDemoSeeder to populate HR, Payroll, Careers, Portfolio, LMS, Vouchers, B2B & Blog.
 */
class CommercialShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        $bdg = Branch::where('code', 'BDG')->first() ?? Branch::firstOrCreate(['code' => 'BDG'], ['name' => 'Cabang Bandung', 'address' => 'Jl. Cisaranten Wetan No. 167 A, Bandung', 'is_active' => true]);
        $jkt = Branch::where('code', 'JKT')->first() ?? Branch::firstOrCreate(['code' => 'JKT'], ['name' => 'Cabang Jakarta', 'address' => 'Jl. Kemang Raya No. 28, Jakarta Selatan', 'is_active' => true]);

        // Branch Geofence Coordinates
        $bdg->update(['latitude' => -6.9218400, 'longitude' => 107.6947100, 'geofence_radius_meters' => 200]);
        $jkt->update(['latitude' => -6.2607100, 'longitude' => 106.8132900, 'geofence_radius_meters' => 200]);

        // Demo HR HQ, HR Bandung, and Developer accounts (password: password)
        $hrHq = User::firstOrCreate(['email' => 'hr@demo.id'], ['name' => 'Sinta HR Pusat', 'phone' => '08121000001', 'password' => Hash::make('password'), 'is_active' => true, 'branch_scope' => 'all']);
        $hrHq->syncRoles(['hr']);

        $hrBdg = User::firstOrCreate(['email' => 'hr.bdg@demo.id'], ['name' => 'Dina HR Bandung', 'phone' => '08121000002', 'password' => Hash::make('password'), 'is_active' => true, 'branch_scope' => 'assigned']);
        $hrBdg->syncRoles(['hr']);
        $hrBdg->branches()->sync([$bdg->id]);

        $dev = User::firstOrCreate(['email' => 'dev@demo.id'], ['name' => 'Rizky Developer', 'phone' => '08121000003', 'password' => Hash::make('password'), 'is_active' => true, 'branch_scope' => 'all']);
        $dev->syncRoles(['developer']);

        // HR Master: Departments, Positions, Shifts, Leave Types, KPI Templates
        $deptAcad = Department::firstOrCreate(['code' => 'ACAD'], ['name' => 'Akademik & Pengajar', 'description' => 'Tim Trainer Coding, Robotik & Kurikulum']);
        $deptOps = Department::firstOrCreate(['code' => 'OPS'], ['name' => 'Operasional & HR', 'description' => 'Tim Administrasi Cabang, Keuangan & SDM']);
        $posTrn = JobPosition::firstOrCreate(['code' => 'TRN-SR'], ['department_id' => $deptAcad->id, 'title' => 'Senior Coding Trainer', 'level' => 'senior']);
        $posHr = JobPosition::firstOrCreate(['code' => 'HR-SPEC'], ['department_id' => $deptOps->id, 'title' => 'HR & Payroll Specialist', 'level' => 'staff']);

        $shiftPagi = WorkShift::firstOrCreate(['code' => 'SHIFT-PAGI'], ['branch_id' => null, 'name' => 'Shift Reguler Pagi', 'start_time' => '08:30', 'end_time' => '17:00', 'late_tolerance_minutes' => 15]);
        LeaveType::firstOrCreate(['code' => 'ANNUAL'], ['name' => 'Cuti Tahunan', 'default_annual_quota' => 12, 'is_paid' => true, 'requires_attachment' => false]);
        LeaveType::firstOrCreate(['code' => 'SICK'], ['name' => 'Izin Sakit', 'default_annual_quota' => 0, 'is_paid' => true, 'requires_attachment' => true]);

        KpiTemplate::firstOrCreate(['code' => 'KPI-TEACH'], ['department_id' => $deptAcad->id, 'name' => 'Kualitas Pengajaran & Proyek Siswa', 'weight_percent' => 50, 'max_score' => 100, 'metric_source' => 'manual']);
        KpiTemplate::firstOrCreate(['code' => 'KPI-PUNCT'], ['department_id' => $deptAcad->id, 'name' => 'Ketepatan Check-In Sesi', 'weight_percent' => 50, 'max_score' => 100, 'metric_source' => 'trainer_punctuality']);

        // Employee Profiles + Expiring Contract H-15 for Dashboard HR Alert
        if ($trainer1 = User::where('email', 'trainer1@demo.id')->first()) {
            $emp1 = EmployeeProfile::firstOrCreate(['user_id' => $trainer1->id], [
                'branch_id' => $bdg->id, 'department_id' => $deptAcad->id, 'job_position_id' => $posTrn->id, 'work_shift_id' => $shiftPagi->id,
                'employee_code' => 'EMP-BDG-001', 'employment_type' => 'pkwt', 'employment_status' => 'aktif',
                'join_date' => '2025-06-01', 'ptkp_status' => 'K/1', 'bank_name' => 'BCA', 'bank_account_number' => '7771234567', 'bank_account_holder' => $trainer1->name,
            ]);
            EmploymentContract::firstOrCreate(['contract_number' => 'PKWT/BDG/2026/001'], [
                'employee_profile_id' => $emp1->id, 'contract_type' => 'pkwt', 'start_date' => '2026-01-01',
                'end_date' => now()->addDays(15)->toDateString(), 'base_salary' => 6500000, 'status' => 'active', 'created_by' => $hrHq->id,
            ]);
            SalaryStructure::firstOrCreate(['employee_profile_id' => $emp1->id], [
                'base_salary' => 6500000, 'fixed_allowance' => 1000000, 'transport_allowance' => 500000, 'meal_allowance' => 500000,
                'session_rate_utama' => 125000, 'session_rate_asisten' => 75000, 'session_rate_pengganti' => 150000,
                'bpjs_kesehatan_enrolled' => true, 'bpjs_tk_enrolled' => true,
            ]);
        }

        if ($trainer4 = User::where('email', 'trainer4@demo.id')->first()) {
            EmployeeProfile::firstOrCreate(['user_id' => $trainer4->id], [
                'branch_id' => $jkt->id, 'department_id' => $deptAcad->id, 'job_position_id' => $posTrn->id, 'work_shift_id' => $shiftPagi->id,
                'employee_code' => 'EMP-JKT-001', 'employment_type' => 'mitra_trainer', 'employment_status' => 'aktif',
                'join_date' => '2026-02-01', 'ptkp_status' => 'TK/0', 'bank_name' => 'Mandiri', 'bank_account_number' => '13000998877', 'bank_account_holder' => $trainer4->name,
            ]);
        }

        EmployeeProfile::firstOrCreate(['user_id' => $hrHq->id], [
            'branch_id' => $bdg->id, 'department_id' => $deptOps->id, 'job_position_id' => $posHr->id, 'work_shift_id' => $shiftPagi->id,
            'employee_code' => 'EMP-HQ-001', 'employment_type' => 'pkwtt', 'employment_status' => 'aktif',
            'join_date' => '2024-01-15', 'ptkp_status' => 'TK/0', 'bank_name' => 'BCA', 'bank_account_number' => '7770001112', 'bank_account_holder' => $hrHq->name,
        ]);

        // Public Careers (/karir)
        JobPosting::firstOrCreate(['slug' => 'trainer-coding-kids-bandung'], [
            'branch_id' => $bdg->id, 'department_id' => $deptAcad->id, 'job_position_id' => $posTrn->id,
            'title' => 'Trainer Coding & Robotik Anak (Bandung)', 'employment_type' => 'pkwt', 'work_mode' => 'onsite',
            'salary_min' => 5500000, 'salary_max' => 7500000, 'quota' => 2,
            'description' => 'Membimbing siswa SD dan SMP membangun proyek Scratch, Python, dan robotika dasar secara interaktif.',
            'requirements' => 'Minimal S1 Informatika/Pendidikan/Teknik, menyukai dunia anak, komunikatif, dan bersedia micro-teaching.',
            'benefits' => 'Gaji pokok, tunjangan transport, honor sesi mengajar, BPJS Kesehatan & TK, dan pelatihan kurikulum.',
            'status' => 'published', 'published_at' => now()->subDays(3), 'created_by' => $hrHq->id,
        ]);

        JobPosting::firstOrCreate(['slug' => 'mitra-trainer-online-python'], [
            'branch_id' => $jkt->id, 'department_id' => $deptAcad->id, 'job_position_id' => $posTrn->id,
            'title' => 'Mitra Trainer Online Python & AI Junior', 'employment_type' => 'mitra_trainer', 'work_mode' => 'remote',
            'salary_min' => 3000000, 'salary_max' => 6000000, 'quota' => 3,
            'description' => 'Mengajar kelas online remaja (SMP/SMA) dengan proyek Python, Web Development, dan pengenalan AI.',
            'requirements' => 'Menguasai Python/JavaScript, memiliki koneksi internet stabil, dan pengalaman mengajar menjadi nilai plus.',
            'status' => 'published', 'published_at' => now()->subDay(), 'created_by' => $hrHq->id,
        ]);

        // Promo Vouchers & Sibling Discount
        Voucher::firstOrCreate(['code' => 'EARLYBIRD10'], [
            'name' => 'Diskon Pendaftaran Awal 10%', 'discount_type' => 'percent', 'discount_value' => 10,
            'max_discount_amount' => 100000, 'quota' => 100, 'is_active' => true, 'created_by' => $hrHq->id,
        ]);
        Voucher::firstOrCreate(['code' => 'SIBLING20'], [
            'name' => 'Diskon Kakak-Beradik 20%', 'discount_type' => 'percent', 'discount_value' => 20,
            'is_sibling_only' => true, 'quota' => 50, 'is_active' => true, 'created_by' => $hrHq->id,
        ]);

        // LMS Modules, Online Meeting URL, Featured Portfolio & Demo Certificate Code
        $program = Program::with('levels')->first();
        if ($program && $level = $program->levels->first()) {
            LearningModule::firstOrCreate(['program_level_id' => $level->id, 'sort_order' => 1], [
                'title' => 'Modul 1: Logika Algoritma & Animasi Interaktif', 'tools_used' => 'Scratch 3.0',
                'summary' => 'Memahami urutan perintah (sequence), perulangan (loop), dan peristiwa (event) lewat cerita animasi.',
                'material_url' => 'https://scratch.mit.edu/ideas',
                'assignment_prompt' => 'Buat animasi karakter bergerak menuju roket lalu kirimkan link proyek Scratch kamu.',
                'estimated_minutes' => 90, 'is_published' => true,
            ]);
            LearningModule::firstOrCreate(['program_level_id' => $level->id, 'sort_order' => 2], [
                'title' => 'Modul 2: Mini Game Catch & Score', 'tools_used' => 'Scratch 3.0',
                'summary' => 'Menggunakan variabel skor, kondisi if-else, dan deteksi tabrakan objek untuk membuat game arcade.',
                'material_url' => 'https://scratch.mit.edu/explore/projects/games',
                'assignment_prompt' => 'Buat game menangkap bintang dengan skor tertinggi dan kirimkan link demonya.',
                'estimated_minutes' => 90, 'is_published' => true,
            ]);
        }

        if ($session = ClassSession::whereNotNull('class_group_id')->latest('date')->first()) {
            $session->update(['meeting_url' => $session->meeting_url ?: 'https://meet.google.com/afterschola-demo-class', 'material_url' => $session->material_url ?: 'https://scratch.mit.edu/ideas']);
        }

        if ($student = Student::first()) {
            $anySession = ClassSession::whereNotNull('class_group_id')->first();
            $anyTrainer = User::role('trainer')->first();
            if ($anySession && $anyTrainer) {
                ProgressNote::firstOrCreate(['class_session_id' => $anySession->id, 'student_id' => $student->id, 'project_title' => 'Space Rocket Catcher'], [
                    'trainer_id' => $anyTrainer->id, 'note' => 'Berhasil merancang game penangkap meteor lengkap dengan skor, nyawa, dan efek suara mandiri.',
                    'project_url' => 'https://scratch.mit.edu/projects/10128407/', 'portfolio_category' => 'game', 'is_featured_portfolio' => true,
                ]);
            }
        }

        if ($publishedReport = ProgressReport::where('status', 'terkirim')->first()) {
            if (! $publishedReport->certificate_code) {
                $publishedReport->update(['certificate_code' => 'AS-CERT-DEMO-2026-HANA']);
            }
        }

        // Sample Waitlist, B2B Partnership & Blog Articles
        if ($program) {
            TrialWaitlist::firstOrCreate(['parent_email' => 'waitlist.demo@gmail.com', 'program_id' => $program->id], [
                'branch_id' => $bdg->id, 'child_name' => 'Farhan', 'education_level' => 'sd', 'origin_school' => 'SD Salman Al Farisi',
                'parent_name' => 'Ibu Farhan', 'parent_phone' => '081299988811', 'preferred_schedule' => 'Sabtu Pagi', 'status' => 'waiting',
            ]);
        }

        SchoolPartnershipInquiry::firstOrCreate(['school_name' => 'SD Harapan Cendekia Bandung'], [
            'branch_id' => $bdg->id, 'city' => 'Bandung', 'education_level' => 'sd', 'contact_name' => 'Ibu Ratna',
            'contact_role' => 'Wakil Kepala Sekolah', 'contact_email' => 'ratna@harapancendekia.sch.id', 'contact_phone' => '081277766655',
            'partnership_type' => 'ekstrakurikuler', 'estimated_students' => 85, 'status' => 'new',
        ]);

        Article::firstOrCreate(['slug' => 'mengapa-anak-sd-perlu-belajar-coding-sejak-dini'], [
            'title' => 'Mengapa Anak SD Perlu Belajar Berpikir Komputasional Sejak Dini?', 'category' => 'parenting',
            'excerpt' => 'Belajar coding bukan semata mencetak programmer, melainkan melatih pemecahan masalah terstruktur dan kreativitas anak.',
            'content' => "Di era digital, anak-anak tidak cukup hanya menjadi pengguna gawai (consumer). Melalui pembelajaran coding berbasis proyek seperti Scratch dan robotika, anak dilatih memecah masalah besar menjadi langkah-langkah logis, berani bereksperimen saat terjadi bug, dan bangga menciptakan karya nyata.\n\nDi After Schola, setiap anak memulai dari sesi trial gratis agar level belajar disesuaikan dengan usia dan minatnya.",
            'read_minutes' => 4, 'status' => 'published', 'published_at' => now()->subDays(5), 'author_id' => $hrHq->id,
        ]);

        Article::firstOrCreate(['slug' => 'panduan-memilih-kelas-coding-vs-robotik'], [
            'title' => 'Coding vs Robotik: Mana yang Paling Cocok untuk Anak Anda?', 'category' => 'coding',
            'excerpt' => 'Kenali perbedaan karakter belajar anak kinestetik dan visual untuk memilih jalur kelas teknologi paling tepat.',
            'content' => "Anak yang gemar merakit LEGO dan penasaran bagaimana sensor bekerja biasanya sangat antusias di kelas Robotik & IoT. Sementara anak yang suka bercerita, menggambar karakter, dan merancang game sangat cocok memulai dari jalur Coding & Game Development.\n\nGunakan fitur Pencari Kelas Cepat di halaman depan After Schola untuk mencoba trial gratis terlebih dahulu!",
            'read_minutes' => 3, 'status' => 'published', 'published_at' => now()->subDays(2), 'author_id' => $hrHq->id,
        ]);

        // Patch 22: Seed Global Brand, 2 Promo Banners, 4 Document Templates & Demo Trainer Honor Defaults
        \App\Support\BrandStudio::brand();
        foreach (\App\Models\DocumentTemplate::DOC_TYPES as $dt) {
            \App\Support\BrandStudio::template($dt);
        }
        \App\Models\PromoBanner::firstOrCreate(['title' => 'CROC 2026 — Coding & Robotic Competition Bandung'], [
            'branch_id' => null, 'placement' => 'both', 'badge' => 'EVENT NASIONAL',
            'subtitle' => 'Kompetisi Coding & Robotik tingkat nasional untuk jenjang SD, SMP & SMA di Bandung.',
            'cta_text' => 'Daftar Kompetisi', 'cta_url' => '/daftar-trial', 'bg_color' => '#0B2A5B',
            'starts_at' => now()->subDays(5)->toDateString(), 'ends_at' => now()->addDays(45)->toDateString(),
            'sort_order' => 1, 'is_active' => true, 'created_by' => $hrHq->id,
        ]);
        \App\Models\PromoBanner::firstOrCreate(['title' => 'Promo Kakak-Beradik Hemat 20%'], [
            'branch_id' => null, 'placement' => 'slider', 'badge' => 'PROMO KELUARGA',
            'subtitle' => 'Daftarkan 2 anak berbeda atau ikuti program unggulan dengan kode promo SIBLING20.',
            'cta_text' => 'Lihat Program', 'cta_url' => '/program', 'voucher_code' => 'SIBLING20', 'bg_color' => '#1E3A8A',
            'starts_at' => now()->subDays(2)->toDateString(), 'ends_at' => now()->addDays(60)->toDateString(),
            'sort_order' => 2, 'is_active' => true, 'created_by' => $hrHq->id,
        ]);
        $op = \App\Support\OperationalPolicy::current();
        if ((float) $op->default_session_rate_utama === 0.0) {
            $op->update([
                'default_session_rate_utama' => 125000,
                'default_session_rate_asisten' => 75000,
                'default_session_rate_pengganti' => 150000,
            ]);
        }
    }
}
