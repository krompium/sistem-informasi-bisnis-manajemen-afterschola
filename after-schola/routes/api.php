<?php

use App\Http\Controllers\Api\AttendanceImportController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\PublicCertificateController;
use App\Http\Controllers\Api\PublicPortalController;
use App\Http\Controllers\Api\ReferenceSchoolController;
use App\Http\Controllers\Api\TrialWaitlistController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\ClassroomController;
use App\Http\Controllers\Api\ClassSessionController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DashboardExportController;
use App\Http\Controllers\Api\EnrollmentController;
use App\Http\Controllers\Api\EnrollmentDecisionController;
use App\Http\Controllers\Api\EvaluationController;
use App\Http\Controllers\Api\FinanceReportController;
use App\Http\Controllers\Api\IncomeExportController;
use App\Http\Controllers\Api\IntegrationFinanceController;
use App\Http\Controllers\Api\IntegrationHubController;
use App\Http\Controllers\Api\IntegrationTokenController;
use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\GitHubWebhookController;
use App\Http\Controllers\Api\MidtransWebhookController;
use App\Http\Controllers\Api\ArticleController;
use App\Http\Controllers\Api\LmsModuleController;
use App\Http\Controllers\Api\PublicBranchController;
use App\Http\Controllers\Api\PublicPortfolioController;
use App\Http\Controllers\Api\SchoolPartnershipController;
use App\Http\Controllers\Api\VoucherController;
use App\Http\Controllers\Api\IntegrationTrainerController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\ParentChildController;
use App\Http\Controllers\Api\ParentInvoiceController;
use App\Http\Controllers\Api\ParentLearningJournalController;
use App\Http\Controllers\Api\ParentRegistrationController;
use App\Http\Controllers\Api\ParentRenewalController;
use App\Http\Controllers\Api\ParentReportController;
use App\Http\Controllers\Api\ParentScheduleController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PaymentSettingController;
use App\Http\Controllers\Api\RegistrationController;
use App\Http\Controllers\Api\ExpoReportController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\HotIssueController;
use App\Http\Controllers\Api\HrContractDocumentController;
use App\Http\Controllers\Api\HrDashboardController;
use App\Http\Controllers\Api\HrDepartmentController;
use App\Http\Controllers\Api\HrEmployeeController;
use App\Http\Controllers\Api\EssPortalController;
use App\Http\Controllers\Api\HrJobPositionController;
use App\Http\Controllers\Api\HrLeaveOvertimeController;
use App\Http\Controllers\Api\HrPayrollController;
use App\Http\Controllers\Api\HrPerformanceController;
use App\Http\Controllers\Api\HrRecruitmentController;
use App\Http\Controllers\Api\PublicCareerController;
use App\Http\Controllers\Api\HrReimbursementController;
use App\Http\Controllers\Api\HrShiftAttendanceController;
use App\Http\Controllers\Api\SchoolController;
use App\Http\Controllers\Api\BranchOperationsController;
use App\Http\Controllers\Api\ParentDirectEnrollmentController;
use App\Http\Controllers\Api\StudentAbsenceNoticeController;
use App\Http\Controllers\Api\BrandCmsController;
use App\Http\Controllers\Api\DocumentTemplateController;
use App\Http\Controllers\Api\OperationalSettingController;
use App\Http\Controllers\Api\StudentPortalController;
use App\Http\Controllers\Api\StudentAttendanceController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\TrainerAttendanceController;
use App\Http\Controllers\Api\TrainerTrialController;
use App\Http\Controllers\Api\TrialEvaluationController;
use App\Http\Controllers\Api\ClassGroupController;
use App\Http\Controllers\Api\ClassGroupEnrollmentController;
use App\Http\Controllers\Api\ClassGroupSessionController;
use App\Http\Controllers\Api\ClassSessionAttendanceStatusController;
use App\Http\Controllers\Api\ClassSessionAttendanceController;
use App\Http\Controllers\Api\ClassSessionTrainerAttendanceController;
use App\Http\Controllers\Api\PlacementCandidateController;
use App\Http\Controllers\Api\RegularAttendanceExportController;
use App\Http\Controllers\Api\RegularAttendanceReportController;
use App\Http\Controllers\Api\TrainerAssignmentController;
use App\Http\Controllers\Api\TrainerAttendanceRecapController;
use App\Http\Controllers\Api\TrialSlotController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\ManagementDashboardController;
use App\Http\Controllers\Api\LeadExportController;
use App\Http\Controllers\Api\ProgramController;
use App\Http\Controllers\Api\ProgramLevelController;
use App\Http\Controllers\Api\ProgressNoteController;
use App\Http\Controllers\Api\ProgressReportController;
use App\Http\Controllers\Api\RubricCriterionController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TaskUpdateController;
use App\Http\Controllers\Api\ProjectExportController;
use App\Http\Controllers\Api\TaskChecklistItemController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\TaskAttachmentController;
use App\Http\Controllers\Api\ProjectGanttController;
use App\Http\Controllers\Api\TaskDependencyController;

/*
|--------------------------------------------------------------------------
| API — After Schola Platform (modul Absensi)
|--------------------------------------------------------------------------
| Semua otorisasi ditegakkan di backend (Policy), bukan sekadar di UI.
*/

// --- Publik (tanpa token) ---
Route::middleware('throttle:auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    Route::post('/register', [GoogleAuthController::class, 'registerParent']);
    Route::post('/auth/google', [GoogleAuthController::class, 'googleLogin']);
    Route::post('/student/login', [StudentPortalController::class, 'login']);
});
Route::post('/public/trial-registrations', [LeadController::class, 'store'])->middleware('throttle:public-forms');
Route::post('/public/trial-waitlists', [TrialWaitlistController::class, 'publicStore'])->middleware('throttle:public-forms');
Route::post('/public/school-partnerships', [SchoolPartnershipController::class, 'publicStore'])->middleware('throttle:public-forms');
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/public/programs', [ProgramController::class, 'publicIndex']);
    Route::get('/public/trial-slots', [TrialSlotController::class, 'publicIndex']);
    Route::get('/public/programs/{program}', [ProgramController::class, 'publicShow']);
    Route::get('/public/auth-config', [GoogleAuthController::class, 'publicConfig']);
    Route::get('/public/reference-schools', [ReferenceSchoolController::class, 'index']);
    Route::post('/public/reference-schools', [ReferenceSchoolController::class, 'store'])->middleware('throttle:public-forms');
    Route::get('/public/portal-summary', [PublicPortalController::class, 'summary']);
    Route::get('/public/brand', [BrandCmsController::class, 'publicBrand']);
    Route::get('/public/certificates/{code}', [PublicCertificateController::class, 'show']);
    Route::get('/public/portfolios', [PublicPortfolioController::class, 'index']);
    Route::get('/public/branches/{code}', [PublicBranchController::class, 'show']);
    Route::get('/public/articles', [ArticleController::class, 'publicIndex']);
    Route::get('/public/articles/{slug}', [ArticleController::class, 'publicShow']);
    Route::get('/public/careers', [PublicCareerController::class, 'index']);
    Route::get('/public/careers/{slug}', [PublicCareerController::class, 'show']);
});
Route::post('/public/careers/{slug}/apply', [PublicCareerController::class, 'apply'])->middleware('throttle:public-forms');
Route::post('/webhooks/midtrans', MidtransWebhookController::class)->middleware('throttle:60,1');
Route::post('/webhooks/github', GitHubWebhookController::class)->middleware('throttle:60,1');

// --- Butuh autentikasi (Sanctum) ---
// API integrasi Tim Keuangan (SYS-05): hanya token ber-ability finance:read milik akun Keuangan; read-only, dibatasi cabang.
Route::middleware(['auth:sanctum', 'abilities:finance:read', 'permission:view finance reports'])->prefix('integration/v1')->group(function () {
    Route::get('/invoices', [IntegrationFinanceController::class, 'invoices']);
    Route::get('/payments', [IntegrationFinanceController::class, 'payments']);
});

// Absensi trainer reguler untuk honor (KEU-08, PRD 10.4): token ber-ability attendance:read.
Route::middleware(['auth:sanctum', 'abilities:attendance:read', 'permission:export trainer attendance'])->prefix('integration/v1')->group(function () {
    Route::get('/trainers', [IntegrationTrainerController::class, 'trainers']);
    Route::get('/trainer-attendances', [IntegrationTrainerController::class, 'attendances']);
});

// API staf dan portal: token ber-ability terbatas (integrasi) ditolak.
Route::middleware(['auth:sanctum', 'full.token'])->group(function () {
    // Sesi & profil
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me/profile', [AuthController::class, 'updateProfile']);
    Route::post('/me/complete-profile', [GoogleAuthController::class, 'completeProfile']);
    Route::put('/me/password', [AuthController::class, 'updatePassword']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Dashboard KPI, funnel, dan panel operasional jalur reguler (MGT-60 sampai 62)
    Route::middleware('permission:view dashboard')->prefix('dashboard')->group(function () {
        Route::get('/kpi', [ManagementDashboardController::class, 'kpi']);
        Route::get('/funnel', [ManagementDashboardController::class, 'funnel']);
        Route::get('/panel', [ManagementDashboardController::class, 'panel']);
        Route::get('/trends', [ManagementDashboardController::class, 'trends']);
        Route::get('/alerts', [ManagementDashboardController::class, 'alerts']);
    });
    Route::middleware('permission:view dashboard')->prefix('exports/dashboard')->group(function () {
        Route::get('/excel', [DashboardExportController::class, 'excel']);
        Route::get('/pdf', [DashboardExportController::class, 'pdf']);
    });

    // Sekolah + penugasan trainer
    Route::get('/schools', [SchoolController::class, 'index']);
    Route::post('/schools', [SchoolController::class, 'store']);
    Route::get('/schools/{school}', [SchoolController::class, 'show']);
    Route::match(['put', 'patch'], '/schools/{school}', [SchoolController::class, 'update']);
    Route::delete('/schools/{school}', [SchoolController::class, 'destroy']);
    Route::post('/schools/{school}/trainers', [SchoolController::class, 'assignTrainers']);

    // Level (classrooms)
    Route::get('/classrooms', [ClassroomController::class, 'index']);
    Route::post('/classrooms', [ClassroomController::class, 'store']);
    Route::get('/classrooms/{classroom}', [ClassroomController::class, 'show']);
    Route::match(['put', 'patch'], '/classrooms/{classroom}', [ClassroomController::class, 'update']);
    Route::delete('/classrooms/{classroom}', [ClassroomController::class, 'destroy']);

    // Murid (import didefinisikan sebelum {student})
    Route::get('/students', [StudentController::class, 'index']);
    Route::post('/students', [StudentController::class, 'store']);
    Route::post('/students/import', [StudentController::class, 'import']);
    Route::get('/students/{student}', [StudentController::class, 'show']);
    Route::match(['put', 'patch'], '/students/{student}', [StudentController::class, 'update']);
    Route::delete('/students/{student}', [StudentController::class, 'destroy']);

    // Pertemuan (class_sessions)
    Route::get('/sessions', [ClassSessionController::class, 'index']);
    Route::post('/sessions', [ClassSessionController::class, 'store']);
    Route::post('/sessions/bulk', [ClassSessionController::class, 'storeBulk']);
    Route::get('/sessions/{classSession}', [ClassSessionController::class, 'show']);
    Route::match(['put', 'patch'], '/sessions/{classSession}', [ClassSessionController::class, 'update']);
    Route::delete('/sessions/{classSession}', [ClassSessionController::class, 'destroy']);
    Route::post('/sessions/{classSession}/start', [ClassSessionController::class, 'start']);
    Route::post('/sessions/{classSession}/lock', [ClassSessionController::class, 'lock']);

    // Absensi murid per pertemuan
    Route::get('/sessions/{classSession}/student-attendances', [StudentAttendanceController::class, 'index']);
    Route::put('/sessions/{classSession}/student-attendances', [StudentAttendanceController::class, 'sync']);

    // Absensi trainer per pertemuan
    Route::get('/sessions/{classSession}/trainer-attendances', [TrainerAttendanceController::class, 'index']);
    Route::post('/sessions/{classSession}/trainer-attendances', [TrainerAttendanceController::class, 'checkIn']);

    // Rekap absensi murid (JSON untuk tampilan layar) + export Excel & PDF
    Route::get('/exports/attendance/recap', [ExportController::class, 'attendanceRecap']);
    Route::get('/exports/attendance/excel', [ExportController::class, 'attendanceExcel']);
    Route::get('/exports/attendance/pdf', [ExportController::class, 'attendancePdf']);
    // Export laporan ekspo (Excel & PDF dengan foto)
    Route::get('/exports/expo/excel', [ExportController::class, 'expoExcel']);
    Route::get('/exports/expo/pdf', [ExportController::class, 'expoPdf']);

    // Import absensi dari Excel/CSV — pratinjau dulu sebelum disimpan
    Route::post('/attendance-imports/preview', [AttendanceImportController::class, 'preview']);
    Route::post('/attendance-imports/{token}/commit', [AttendanceImportController::class, 'commit']);

    // Laporan Ekspo / Free-Trial
    Route::get('/expo-reports', [ExpoReportController::class, 'index']);
    Route::post('/expo-reports', [ExpoReportController::class, 'store']);
    Route::get('/expo-reports/{expoReport}', [ExpoReportController::class, 'show']);
    Route::match(['put', 'patch'], '/expo-reports/{expoReport}', [ExpoReportController::class, 'update']);
    Route::delete('/expo-reports/{expoReport}', [ExpoReportController::class, 'destroy']);

    // Evaluasi Trial (Modul 3) — trainer menilai peserta slot miliknya, staf per cabang
    Route::get('/trainer/trials', [TrainerTrialController::class, 'index'])
        ->middleware('permission:submit trial evaluations|manage trial evaluations');
    Route::get('/trial-evaluations', [TrialEvaluationController::class, 'index']);
    Route::post('/trial-evaluations', [TrialEvaluationController::class, 'store']);
    Route::get('/trial-evaluations/{trialEvaluation}', [TrialEvaluationController::class, 'show']);
    Route::match(['put', 'patch'], '/trial-evaluations/{trialEvaluation}', [TrialEvaluationController::class, 'update']);
    Route::delete('/trial-evaluations/{trialEvaluation}', [TrialEvaluationController::class, 'destroy']);

    // Keputusan lanjut/tidak + Pendaftaran Resmi (Modul 4) — hanya Management
    Route::middleware('permission:manage enrollment')->group(function () {
        Route::get('/enrollment-decisions', [EnrollmentDecisionController::class, 'index']);
        Route::put('/trial-evaluations/{trialEvaluation}/decision', [EnrollmentDecisionController::class, 'saveDecision']);
        Route::put('/trial-evaluations/{trialEvaluation}/registration', [EnrollmentDecisionController::class, 'saveRegistration']);
        Route::post('/trial-evaluations/{trialEvaluation}/registration/submit', [EnrollmentDecisionController::class, 'submitRegistration']);
    });

    // Verifikasi & Pembayaran (Modul 5)
    // Portal Orang Tua (PRD 6.2): hanya role parent; kepemilikan anak dijaga query (404).
    Route::middleware('role:parent')->prefix('parent')->group(function () {
        Route::get('/children', [ParentChildController::class, 'index']);
        Route::post('/children', [ParentChildController::class, 'store']);
        Route::get('/children/{child}', [ParentChildController::class, 'show'])->whereNumber('child');
        Route::post('/children/{child}/decision', [ParentChildController::class, 'decision'])->whereNumber('child');
        Route::get('/children/{child}/registration', [ParentRegistrationController::class, 'show'])->whereNumber('child');
        Route::put('/children/{child}/registration', [ParentRegistrationController::class, 'save'])->whereNumber('child');
        Route::post('/children/{child}/registration/submit', [ParentRegistrationController::class, 'submit'])->whereNumber('child');
        Route::get('/schedule', [ParentScheduleController::class, 'index']);
        Route::post('/absence-notices', [StudentAbsenceNoticeController::class, 'storeByParent']);
        Route::delete('/absence-notices/{notice}', [StudentAbsenceNoticeController::class, 'cancelByParent'])->whereNumber('notice');
        Route::post('/direct-enrollments', [ParentDirectEnrollmentController::class, 'store']);
        Route::get('/learning-extras', [ParentDirectEnrollmentController::class, 'learningExtras']);
        Route::put('/students/{student}/portal-pin', [StudentPortalController::class, 'configurePinByParent']);
        Route::get('/lms', [LmsModuleController::class, 'parentOverview']);
        Route::post('/modules/{module}/submissions', [LmsModuleController::class, 'submitByParent'])->whereNumber('module');
        Route::post('/children/{child}/reschedule', [ParentChildController::class, 'reschedule'])->whereNumber('child');
        Route::post('/children/{child}/cancel-trial', [ParentChildController::class, 'cancelTrial'])->whereNumber('child');
        Route::get('/children/{child}/learning-journal', ParentLearningJournalController::class)->whereNumber('child');
        Route::get('/children/{child}/reports', [ParentReportController::class, 'index'])->whereNumber('child');
        Route::post('/children/{child}/renewal', ParentRenewalController::class)->whereNumber('child');
        Route::get('/reports/{evaluation}/pdf', [ParentReportController::class, 'pdf'])->whereNumber('evaluation');
        Route::get('/reports/{evaluation}/certificate/pdf', [ParentReportController::class, 'certificatePdf'])->whereNumber('evaluation');
        Route::get('/invoices', [ParentInvoiceController::class, 'index']);
        Route::post('/invoices/{invoice}/payments', [ParentInvoiceController::class, 'pay'])->whereNumber('invoice');
        Route::delete('/invoices/{invoice}/payments/{payment}', [ParentInvoiceController::class, 'cancelManualPayment'])->whereNumber('invoice');
        Route::post('/invoices/{invoice}/apply-voucher', [ParentInvoiceController::class, 'applyVoucher'])->whereNumber('invoice');
        Route::delete('/invoices/{invoice}/voucher', [ParentInvoiceController::class, 'removeVoucher'])->whereNumber('invoice');
        Route::post('/checkout-bundle', [ParentInvoiceController::class, 'checkoutBundle']);
        Route::post('/invoices/{invoice}/checkout', [ParentInvoiceController::class, 'checkout'])->whereNumber('invoice');
        Route::post('/invoices/{invoice}/checkout/{transaction}/cancel', [ParentInvoiceController::class, 'cancelCheckout'])->whereNumber('invoice');
        Route::post('/invoices/{invoice}/checkout/{transaction}/simulate', [ParentInvoiceController::class, 'simulateCheckout'])->whereNumber('invoice');
        Route::post('/invoices/{invoice}/checkout/{transaction}/sync', [ParentInvoiceController::class, 'syncCheckout'])->whereNumber('invoice');
        Route::get('/invoices/{invoice}/receipt', [ParentInvoiceController::class, 'receipt'])->whereNumber('invoice');
    });

    Route::middleware('permission:verify registrations')->group(function () {
        Route::get('/registrations', [RegistrationController::class, 'index']);
        Route::post('/registrations/{registration}/approve', [RegistrationController::class, 'approve']);
        Route::post('/registrations/{registration}/request-revision', [RegistrationController::class, 'requestRevision']);
    });
    Route::middleware('permission:manage invoices')->group(function () {
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);
        Route::get('/invoices/{invoice}/receipt', [InvoiceController::class, 'receipt']);
        Route::post('/invoices/{invoice}/payments', [PaymentController::class, 'store']);
        Route::post('/invoices/{invoice}/void', [InvoiceController::class, 'void']);
        Route::post('/invoices/{invoice}/refund', [InvoiceController::class, 'refund'])->middleware('permission:confirm payments');
        Route::get('/payment-settings', [PaymentSettingController::class, 'show']);
        Route::put('/payment-settings', [PaymentSettingController::class, 'update']);
    });
    Route::middleware('permission:confirm payments')->group(function () {
        Route::post('/payments/{payment}/confirm', [PaymentController::class, 'confirm']);
        Route::post('/payments/{payment}/reject', [PaymentController::class, 'reject']);
    });
    Route::get('/finance/aging', [FinanceReportController::class, 'aging'])->middleware('permission:view finance reports');
    Route::middleware('permission:view finance reports')->group(function () {
        Route::get('/finance/income', [FinanceReportController::class, 'income']);
        Route::get('/exports/income/excel', [IncomeExportController::class, 'excel']);
        Route::get('/exports/income/pdf', [IncomeExportController::class, 'pdf']);
    });

    // Token integrasi Tim Keuangan (SYS-05).
    Route::middleware('permission:manage integrations')->group(function () {
        Route::get('/integration-tokens', [IntegrationTokenController::class, 'index']);
        Route::post('/integration-tokens', [IntegrationTokenController::class, 'store']);
        Route::delete('/integration-tokens/{id}', [IntegrationTokenController::class, 'destroy']);
        Route::get('/integrations/status', [IntegrationHubController::class, 'status']);
        Route::get('/integrations/communication-logs', [IntegrationHubController::class, 'logs']);
        Route::get('/integrations/gateway-transactions', [IntegrationHubController::class, 'gatewayTransactions']);
        Route::post('/integrations/test-whatsapp', [IntegrationHubController::class, 'testWhatsApp']);
        Route::post('/integrations/test-email', [IntegrationHubController::class, 'testEmail']);
    });

    // Kelola user & role — hanya Management
    // Daftar user juga dipakai dropdown di halaman Management lain (trainer, developer): terbuka
    // untuk role management, tetap dibatasi scope cabang. Tulis/detail butuh manage users.
    Route::get('/users', [UserController::class, 'index'])->middleware('role_or_permission:management|manage users');
    Route::middleware('permission:manage users')->group(function () {
        Route::post('/users', [UserController::class, 'store']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::match(['put', 'patch'], '/users/{user}', [UserController::class, 'update']);
        Route::post('/users/{user}/send-activation', [UserController::class, 'sendActivation']);
        // Tidak ada DELETE: user dinonaktifkan lewat is_active (MGT-04).
    });

    // Cabang — hanya pusat membuat; tidak ada DELETE (nonaktifkan lewat is_active).
    // Daftar cabang juga dibaca form user (manage users) untuk memilih cabang.
    Route::get('/branches', [BranchController::class, 'index'])->middleware('permission:manage branches|manage users');
    Route::middleware('permission:manage branches')->group(function () {
        Route::post('/branches', [BranchController::class, 'store']);
        Route::get('/branches/{branch}', [BranchController::class, 'show']);
        Route::match(['put', 'patch'], '/branches/{branch}', [BranchController::class, 'update']);
    });

    // Hot Issue — popup notifikasi yang tampil setelah login di semua role dashboard.
    Route::get('/hot-issues/active', [HotIssueController::class, 'active']);
    Route::post('/hot-issues/{hotIssue}/dismiss', [HotIssueController::class, 'dismiss']);
    // Voucher & Diskon Kakak-Beradik (Patch 16)
    Route::middleware('permission:manage programs|manage invoices')->group(function () {
        Route::get('/vouchers', [VoucherController::class, 'index']);
        Route::post('/vouchers', [VoucherController::class, 'store']);
        Route::put('/vouchers/{voucher}', [VoucherController::class, 'update']);
        Route::delete('/vouchers/{voucher}', [VoucherController::class, 'destroy']);
    });

    // Audit Trail aksi sensitif (SYS-06)
    Route::get('/audit-logs', [ActivityLogController::class, 'index'])->middleware('permission:manage users|view dashboard');

    // Patch 22 — Brand Global, Landing CMS, Promo Banners, Role-Owned Document Templates & Operational Policy Engine
    Route::middleware('permission:manage programs|manage branches')->group(function () {
        Route::get('/brand-settings', [BrandCmsController::class, 'showBrand']);
        Route::post('/brand-settings', [BrandCmsController::class, 'updateBrand']);
        Route::put('/brand-settings', [BrandCmsController::class, 'updateBrand']);
        Route::get('/promo-banners', [BrandCmsController::class, 'banners']);
        Route::post('/promo-banners', [BrandCmsController::class, 'storeBanner']);
        Route::post('/promo-banners/{banner}', [BrandCmsController::class, 'updateBanner']);
        Route::put('/promo-banners/{banner}', [BrandCmsController::class, 'updateBanner']);
        Route::delete('/promo-banners/{banner}', [BrandCmsController::class, 'destroyBanner']);
    });
    Route::get('/document-templates', [DocumentTemplateController::class, 'index']);
    Route::get('/document-templates/{docType}/preview-pdf', [DocumentTemplateController::class, 'previewPdf']);
    Route::get('/document-templates/{docType}', [DocumentTemplateController::class, 'show']);
    Route::post('/document-templates/{docType}', [DocumentTemplateController::class, 'update']);
    Route::put('/document-templates/{docType}', [DocumentTemplateController::class, 'update']);
    Route::get('/operational-settings', [OperationalSettingController::class, 'show']);
    Route::put('/operational-settings', [OperationalSettingController::class, 'update']);

    // Patch 20 — Ruangan Cabang, Hari Libur Nasional & Make-Up Class Credit
    Route::middleware('permission:manage branches|manage classes|manage schedule')->group(function () {
        Route::get('/branch-rooms', [BranchOperationsController::class, 'rooms']);
        Route::post('/branch-rooms', [BranchOperationsController::class, 'storeRoom']);
        Route::delete('/branch-rooms/{room}', [BranchOperationsController::class, 'destroyRoom']);
        Route::get('/holidays', [BranchOperationsController::class, 'holidays']);
        Route::post('/holidays', [BranchOperationsController::class, 'storeHoliday']);
        Route::delete('/holidays/{holiday}', [BranchOperationsController::class, 'destroyHoliday']);
        Route::get('/makeup-credits', [BranchOperationsController::class, 'makeupCredits']);
        Route::put('/makeup-credits/{credit}', [BranchOperationsController::class, 'updateMakeupCredit']);
    });

    // Patch 17 — LMS Modul & Tugas, Galeri Karya, Kemitraan Sekolah B2B & Blog CMS
    Route::middleware('permission:manage programs')->group(function () {
        Route::get('/articles', [ArticleController::class, 'index']);
        Route::post('/articles', [ArticleController::class, 'store']);
        Route::put('/articles/{article}', [ArticleController::class, 'update']);
        Route::delete('/articles/{article}', [ArticleController::class, 'destroy']);
    });
    Route::middleware('role:trainer|management')->group(function () {
        Route::get('/lms/modules', [LmsModuleController::class, 'index']);
        Route::post('/lms/modules', [LmsModuleController::class, 'store']);
        Route::put('/lms/modules/{module}', [LmsModuleController::class, 'update']);
        Route::delete('/lms/modules/{module}', [LmsModuleController::class, 'destroy']);
        Route::get('/lms/submissions', [LmsModuleController::class, 'submissions']);
        Route::put('/lms/submissions/{submission}/review', [LmsModuleController::class, 'reviewSubmission']);
    });
    Route::patch('/progress-notes/{progressNote}/feature', [PublicPortfolioController::class, 'toggleFeature'])->middleware('permission:manage programs|review reports');
    Route::middleware('permission:manage leads')->group(function () {
        Route::get('/school-partnerships', [SchoolPartnershipController::class, 'index']);
        Route::put('/school-partnerships/{inquiry}', [SchoolPartnershipController::class, 'update']);
    });

    Route::middleware('permission:manage hot issues')->group(function () {
        Route::get('/hot-issues', [HotIssueController::class, 'index']);
        Route::post('/hot-issues', [HotIssueController::class, 'store']);
        Route::match(['put', 'patch'], '/hot-issues/{hotIssue}', [HotIssueController::class, 'update']);
        Route::delete('/hot-issues/{hotIssue}', [HotIssueController::class, 'destroy']);
    });
	
	Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('notifications/{id}/read', [NotificationController::class, 'read']);
	
	// Manajemen Proyek (Modul 12) — Management lihat semua, Developer hanya team-nya (detail di Policy).
    Route::middleware('role:management|developer')->group(function () {
		Route::apiResource('teams', TeamController::class);
        Route::apiResource('projects', ProjectController::class);
		Route::apiResource('tasks', TaskController::class);
		Route::apiResource('tasks.updates', TaskUpdateController::class)->only(['index', 'store']);
		Route::apiResource('tasks.checklist', TaskChecklistItemController::class)->shallow()->except(['show']);
        Route::get('projects/{project}/export', ProjectExportController::class);
		Route::apiResource('tasks.attachments', TaskAttachmentController::class)->shallow()->only(['index', 'store', 'destroy']);
        Route::get('attachments/{attachment}/download', [TaskAttachmentController::class, 'download']);
		Route::apiResource('tasks.dependencies', TaskDependencyController::class)->shallow()->only(['index', 'store', 'destroy']);
        Route::get('projects/{project}/gantt', ProjectGanttController::class);
    });

    // Slot trial (Modul 2, MGT-20) — scope cabang dijaga query + Policy. `options` harus sebelum {trial_slot};
    // juga dibuka untuk pemegang manage leads karena filter cabang/program di daftar calon memakainya.
    Route::get('/trial-slots/options', [TrialSlotController::class, 'options'])
        ->middleware('permission:manage trial slots|manage leads');
    Route::middleware('permission:manage trial slots')->group(function () {
        Route::apiResource('trial-slots', TrialSlotController::class);
    });

    // Kelas dan penugasan trainer (Modul 6a, MGT-30/33). Baca: staf per cabang, trainer per penugasan (Policy + query).
    // `options` harus sebelum {class_group}.
    Route::get('/class-groups/options', [ClassGroupController::class, 'options'])->middleware('permission:manage classes|assign trainers|manage schedule');
    Route::get('/class-groups', [ClassGroupController::class, 'index']);
    Route::get('/class-groups/{class_group}', [ClassGroupController::class, 'show']);
    Route::post('/class-groups', [ClassGroupController::class, 'store'])->middleware('permission:manage classes');
    Route::put('/class-groups/{class_group}', [ClassGroupController::class, 'update'])->middleware('permission:manage classes');
    Route::apiResource('trainer-assignments', TrainerAssignmentController::class)->only(['store', 'update', 'destroy'])
        ->middleware('permission:assign trainers');

    // Sesi dan jadwal kelas reguler (Modul 6c, MGT-34/35/36). Pertemuan sekolah tetap di /sessions.
    Route::get('/class-sessions', [ClassGroupSessionController::class, 'index']);
    Route::get('/class-sessions/{class_session}', [ClassGroupSessionController::class, 'show']);
    Route::post('/class-sessions', [ClassGroupSessionController::class, 'store'])->middleware('permission:manage schedule');
    Route::post('/class-sessions/recurring', [ClassGroupSessionController::class, 'storeRecurring'])->middleware('permission:manage schedule');
    Route::put('/class-sessions/{class_session}', [ClassGroupSessionController::class, 'update'])->middleware('permission:manage schedule');
    // Absensi siswa dan kunci sesi reguler (Modul 7a). Otorisasi lewat ClassSessionPolicy.
    Route::get('/class-sessions/{class_session}/student-attendances', [ClassSessionAttendanceController::class, 'index']);
    Route::put('/class-sessions/{class_session}/student-attendances', [ClassSessionAttendanceController::class, 'sync']);
    // Check-in trainer sesi reguler (Modul 7b). Otorisasi lewat ClassSessionPolicy.
    Route::get('/class-sessions/{class_session}/trainer-attendance', [ClassSessionTrainerAttendanceController::class, 'show']);
    Route::post('/class-sessions/{class_session}/trainer-attendance', [ClassSessionTrainerAttendanceController::class, 'store']);
    Route::post('/class-sessions/{class_session}/lock', [ClassGroupSessionController::class, 'lock']);
    Route::post('/class-sessions/{class_session}/unlock', [ClassGroupSessionController::class, 'unlock']);
    Route::put('/class-sessions/{class_session}/links', [ClassGroupSessionController::class, 'updateLinks']);
    Route::get('/class-sessions/{class_session}/student-attendance-statuses', [ClassSessionAttendanceStatusController::class, 'index']);
    Route::put('/class-sessions/{class_session}/student-attendance-statuses', [ClassSessionAttendanceStatusController::class, 'sync']);
    Route::get('/class-sessions/{class_session}/absence-notices', [StudentAbsenceNoticeController::class, 'indexForSession']);

    // Rekap dan monitoring absensi reguler (Modul 7c). Scope cabang di RegularAttendanceReport.
    Route::middleware('permission:view all attendance|manage schedule')->group(function () {
        Route::get('/regular-attendance/recap', [RegularAttendanceReportController::class, 'recap']);
        Route::get('/regular-attendance/students/{student}', [RegularAttendanceReportController::class, 'student']);
        Route::get('/regular-attendance/trainers/missing-today', [RegularAttendanceReportController::class, 'missingToday']);
        Route::get('/exports/regular-attendance/excel', [RegularAttendanceExportController::class, 'studentExcel']);
        Route::get('/exports/regular-attendance/pdf', [RegularAttendanceExportController::class, 'studentPdf']);
    });
    // Rekap absensi trainer juga untuk Keuangan (KEU-08, bagian Excel; API integrasi di Fase 3).
    Route::middleware('permission:view all attendance|manage schedule|export trainer attendance')->group(function () {
        Route::get('/regular-attendance/trainers', [RegularAttendanceReportController::class, 'trainers']);
        Route::get('/exports/regular-attendance/trainers/excel', [RegularAttendanceExportController::class, 'trainerExcel']);
    });

    // Rekap dan riwayat absensi reguler untuk trainer sendiri (Modul 7d, TRN-11/12).
    Route::middleware('role:trainer')->group(function () {
        Route::get('/trainer/recap', [TrainerAttendanceRecapController::class, 'recap']);
        Route::get('/trainer/class-history', [TrainerAttendanceRecapController::class, 'classHistory']);
        Route::get('/exports/trainer/recap/excel', [RegularAttendanceExportController::class, 'ownTrainerExcel']);
    });

    // Penempatan siswa ke kelas (Modul 6b, MGT-31/32).
    Route::middleware('permission:manage classes')->group(function () {
        Route::get('/placement-candidates', [PlacementCandidateController::class, 'index']);
        Route::get('/enrollments', [EnrollmentController::class, 'index']);
        Route::post('/enrollments', [EnrollmentController::class, 'store']);
        Route::post('/enrollments/{enrollment}/transfer', [EnrollmentController::class, 'transfer']);
        Route::post('/enrollments/{enrollment}/complete', [EnrollmentController::class, 'complete']);
    });

    // Roster kelas (TRN-03) dan catatan progres (Modul 8, TRN-08/MGT-44). Baca: trainer + Management, isolasi di query/Policy.
    Route::get('/class-groups/{class_group}/enrollments', ClassGroupEnrollmentController::class);
    Route::middleware('role:trainer|management')->get('/progress-notes', [ProgressNoteController::class, 'index']);
    Route::middleware('role:trainer')->group(function () {
        Route::post('/progress-notes', [ProgressNoteController::class, 'store']);
        Route::put('/progress-notes/{progress_note}', [ProgressNoteController::class, 'update']);
    });

    // Evaluasi periodik (Modul 9a, TRN-09/TRN-10). Baca: trainer (miliknya) + peninjau; tulis: trainer.
    Route::middleware('role:trainer|management')->group(function () {
        Route::get('/evaluations', [EvaluationController::class, 'index']);
        Route::get('/evaluations/{evaluation}', [EvaluationController::class, 'show']);
    });
    Route::middleware('role:trainer')->group(function () {
        Route::post('/evaluations', [EvaluationController::class, 'store']);
        Route::put('/evaluations/{evaluation}', [EvaluationController::class, 'update']);
        Route::post('/progress-reports/{progress_report}/submit', [ProgressReportController::class, 'submit']);
        Route::post('/progress-reports/{progress_report}/recall', [ProgressReportController::class, 'recall']);
    });
    // Tinjau raport (Modul 9b, MGT-50/51): koordinator dengan `review reports`, per cabang.
    Route::middleware('permission:review reports')->group(function () {
        Route::get('/progress-reports', [ProgressReportController::class, 'index']);
        Route::post('/progress-reports/{progress_report}/approve', [ProgressReportController::class, 'approve']);
        Route::post('/progress-reports/{progress_report}/return', [ProgressReportController::class, 'sendBack']);
        Route::post('/progress-reports/{progress_report}/reopen', [ProgressReportController::class, 'reopen']);
    });

    // Calon dan leads (Modul 2, MGT-21/22) — scope cabang dijaga query + Policy.
    Route::middleware('permission:manage leads')->group(function () {
        Route::get('/leads', [LeadController::class, 'index']);
        Route::put('/leads/{lead}', [LeadController::class, 'update']);
        Route::get('/exports/leads', LeadExportController::class);
        Route::get('/trial-waitlists', [TrialWaitlistController::class, 'index']);
        Route::put('/trial-waitlists/{waitlist}', [TrialWaitlistController::class, 'update']);
    });

    // Master program (Modul 1)
    Route::middleware('permission:manage programs')->group(function () {
        Route::apiResource('programs', ProgramController::class);

        Route::scopeBindings()->group(function () {
            Route::get('/programs/{program}/levels', [ProgramLevelController::class, 'index']);
            Route::post('/programs/{program}/levels', [ProgramLevelController::class, 'store']);
            Route::put('/programs/{program}/levels/{level}', [ProgramLevelController::class, 'update']);
            Route::delete('/programs/{program}/levels/{level}', [ProgramLevelController::class, 'destroy']);

            Route::get('/programs/{program}/rubric-criteria', [RubricCriterionController::class, 'index']);
            Route::post('/programs/{program}/rubric-criteria', [RubricCriterionController::class, 'store']);
            Route::put('/programs/{program}/rubric-criteria/{rubricCriterion}', [RubricCriterionController::class, 'update']);
            Route::delete('/programs/{program}/rubric-criteria/{rubricCriterion}', [RubricCriterionController::class, 'destroy']);
        });
    });

    // Modul HR Slice 1 — Core HR, Organisasi, Kontrak & Dokumen Privat (role hr / manage employees)
    Route::middleware('permission:manage employees')->prefix('hr')->group(function () {
        Route::get('/summary', [HrDashboardController::class, 'summary']);
        Route::get('/options', [HrDashboardController::class, 'options']);

        Route::get('/departments', [HrDepartmentController::class, 'index']);
        Route::post('/departments', [HrDepartmentController::class, 'store']);
        Route::put('/departments/{department}', [HrDepartmentController::class, 'update']);
        Route::delete('/departments/{department}', [HrDepartmentController::class, 'destroy']);

        Route::get('/positions', [HrJobPositionController::class, 'index']);
        Route::post('/positions', [HrJobPositionController::class, 'store']);
        Route::put('/positions/{position}', [HrJobPositionController::class, 'update']);
        Route::delete('/positions/{position}', [HrJobPositionController::class, 'destroy']);

        Route::get('/contracts/expiring', [HrContractDocumentController::class, 'expiringContracts']);
        Route::put('/contracts/{contract}', [HrContractDocumentController::class, 'updateContract']);
        Route::get('/contracts/{contract}/download', [HrContractDocumentController::class, 'downloadContract']);

        Route::get('/documents/{document}/download', [HrContractDocumentController::class, 'downloadDocument']);
        Route::delete('/documents/{document}', [HrContractDocumentController::class, 'destroyDocument']);

        Route::get('/employees', [HrEmployeeController::class, 'index']);
        Route::post('/employees', [HrEmployeeController::class, 'store']);
        Route::post('/employees/sync-users', [HrEmployeeController::class, 'syncUsers']);
        Route::post('/employees/{employee}/send-activation', [HrEmployeeController::class, 'sendActivation']);
        Route::get('/employees/{employee}', [HrEmployeeController::class, 'show']);
        Route::put('/employees/{employee}', [HrEmployeeController::class, 'update']);
        Route::post('/employees/{employee}/contracts', [HrContractDocumentController::class, 'storeContract']);
        Route::post('/employees/{employee}/documents', [HrContractDocumentController::class, 'storeDocument']);
    });

    // Modul HR Slice 2 — Shift, Geofencing Cabang, Absensi Staf, Cuti & Lembur
    Route::middleware('permission:manage hr attendance')->prefix('hr')->group(function () {
        Route::get('/shifts', [HrShiftAttendanceController::class, 'shifts']);
        Route::post('/shifts', [HrShiftAttendanceController::class, 'storeShift']);
        Route::put('/shifts/{shift}', [HrShiftAttendanceController::class, 'updateShift']);
        Route::get('/geofence-branches', [HrShiftAttendanceController::class, 'branches']);
        Route::put('/branches/{branch}/geofence', [HrShiftAttendanceController::class, 'updateBranchGeofence']);
        Route::put('/employees/{employee}/shift', [HrShiftAttendanceController::class, 'assignEmployeeShift']);
        Route::get('/attendances', [HrShiftAttendanceController::class, 'attendances']);
    });

    Route::middleware('permission:approve leaves')->prefix('hr')->group(function () {
        Route::get('/leave-types', [HrLeaveOvertimeController::class, 'leaveTypes']);
        Route::post('/leave-types', [HrLeaveOvertimeController::class, 'storeLeaveType']);
        Route::put('/leave-types/{leaveType}', [HrLeaveOvertimeController::class, 'updateLeaveType']);
        Route::post('/leave-balances', [HrLeaveOvertimeController::class, 'allocateBalance']);
        Route::get('/leaves', [HrLeaveOvertimeController::class, 'leaves']);
        Route::post('/leaves/{leave}/approve', [HrLeaveOvertimeController::class, 'approveLeave']);
        Route::post('/leaves/{leave}/reject', [HrLeaveOvertimeController::class, 'rejectLeave']);
        Route::post('/leaves/{leave}/cancel', [HrLeaveOvertimeController::class, 'cancelLeave']);
        Route::get('/leaves/{leave}/attachment', [HrLeaveOvertimeController::class, 'downloadLeaveAttachment']);
        Route::get('/overtimes', [HrLeaveOvertimeController::class, 'overtimes']);
        Route::post('/overtimes/{overtime}/approve', [HrLeaveOvertimeController::class, 'approveOvertime']);
        Route::post('/overtimes/{overtime}/reject', [HrLeaveOvertimeController::class, 'rejectOvertime']);
    });

    // Employee Self-Service (ESS) untuk semua role internal (selain orang tua)
    Route::middleware('role:management|hr|finance|trainer|developer')->prefix('ess')->group(function () {
        Route::get('/overview', [EssPortalController::class, 'overview']);
        Route::post('/clock-in', [EssPortalController::class, 'clockIn']);
        Route::post('/clock-out', [EssPortalController::class, 'clockOut']);
        Route::post('/leaves', [EssPortalController::class, 'storeLeave']);
        Route::post('/leaves/{leave}/cancel', [EssPortalController::class, 'cancelLeave']);
        Route::post('/overtimes', [EssPortalController::class, 'storeOvertime']);
        Route::post('/overtimes/{overtime}/cancel', [EssPortalController::class, 'cancelOvertime']);
        Route::post('/reimbursements', [EssPortalController::class, 'storeReimbursement']);
        Route::post('/reimbursements/{reimbursement}/cancel', [EssPortalController::class, 'cancelReimbursement']);
        Route::get('/payslips/{item}/pdf', [EssPortalController::class, 'downloadPayslipPdf']);
    });

    // Modul HR Slice 3 — Full Payroll Engine (PPh 21 TER, BPJS, Honor Trainer) & Reimbursement
    Route::middleware('permission:manage payroll')->prefix('hr')->group(function () {
        Route::get('/salary-structures', [HrPayrollController::class, 'salaryStructures']);
        Route::put('/employees/{employee}/salary-structure', [HrPayrollController::class, 'upsertSalaryStructure']);
        Route::post('/payrolls/generate', [HrPayrollController::class, 'generate']);
        Route::delete('/payrolls/{payrollRun}', [HrPayrollController::class, 'destroy']);
        Route::put('/payroll-items/{item}', [HrPayrollController::class, 'updateItem']);
        Route::post('/payrolls/{payrollRun}/finalize', [HrPayrollController::class, 'finalize']);
        Route::post('/payrolls/{payrollRun}/mark-paid', [HrPayrollController::class, 'markPaid']);
        Route::get('/reimbursements', [HrReimbursementController::class, 'index']);
        Route::post('/reimbursements/{reimbursement}/approve', [HrReimbursementController::class, 'approve']);
        Route::post('/reimbursements/{reimbursement}/reject', [HrReimbursementController::class, 'reject']);
        Route::get('/reimbursements/{reimbursement}/receipt', [HrReimbursementController::class, 'downloadReceipt']);
    });
    Route::middleware('permission:manage payroll|view finance reports')->prefix('hr')->group(function () {
        Route::get('/payrolls', [HrPayrollController::class, 'index']);
        Route::get('/payrolls/{payrollRun}', [HrPayrollController::class, 'show']);
        Route::get('/payroll-items/{item}/pdf', [HrPayrollController::class, 'payslipPdf']);
        Route::get('/payrolls/{payrollRun}/export/excel', [HrPayrollController::class, 'exportExcel']);
        Route::get('/payrolls/{payrollRun}/export/bank-csv', [HrPayrollController::class, 'exportBankCsv']);
    });

    // Modul HR Slice 4 — KPI / Performance Management & Rekrutmen (ATS)
    Route::middleware('permission:manage performance')->prefix('hr')->group(function () {
        Route::get('/kpi-templates', [HrPerformanceController::class, 'templates']);
        Route::post('/kpi-templates', [HrPerformanceController::class, 'storeTemplate']);
        Route::put('/kpi-templates/{template}', [HrPerformanceController::class, 'updateTemplate']);
        Route::delete('/kpi-templates/{template}', [HrPerformanceController::class, 'destroyTemplate']);
        Route::get('/employees/{employee}/metrics', [HrPerformanceController::class, 'previewMetrics']);
        Route::get('/reviews', [HrPerformanceController::class, 'reviews']);
        Route::post('/reviews', [HrPerformanceController::class, 'storeReview']);
        Route::get('/reviews/{review}', [HrPerformanceController::class, 'showReview']);
        Route::put('/reviews/{review}', [HrPerformanceController::class, 'updateReview']);
        Route::post('/reviews/{review}/finalize', [HrPerformanceController::class, 'finalizeReview']);
    });
    Route::middleware('permission:manage recruitment')->prefix('hr')->group(function () {
        Route::get('/jobs', [HrRecruitmentController::class, 'jobs']);
        Route::post('/jobs', [HrRecruitmentController::class, 'storeJob']);
        Route::put('/jobs/{jobPosting}', [HrRecruitmentController::class, 'updateJob']);
        Route::get('/applications', [HrRecruitmentController::class, 'applications']);
        Route::put('/applications/{application}/stage', [HrRecruitmentController::class, 'updateStage']);
        Route::get('/applications/{application}/resume', [HrRecruitmentController::class, 'downloadResume']);
        Route::post('/applications/{application}/hire', [HrRecruitmentController::class, 'hire']);
    });
});

// Isolated Student Portal API (Bearer std_... token only; never shares Sanctum parent/staff scope)
Route::middleware('student.token')->prefix('student')->group(function () {
    Route::get('/overview', [StudentPortalController::class, 'overview']);
    Route::post('/modules/{module}/submissions', [StudentPortalController::class, 'submitModule'])->whereNumber('module');
    Route::post('/logout', [StudentPortalController::class, 'logout']);
});
