import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import AppLayout from '@/layouts/AppLayout.vue'
import LandingPage from '@/views/public/LandingPage.vue'
import LoginView from '@/views/LoginView.vue'
import TrainerDashboardView from '@/views/TrainerDashboardView.vue'
import ManagementDashboardView from '@/views/ManagementDashboardView.vue'
import BusinessDashboardView from '@/views/BusinessDashboardView.vue'
import ManagementScheduleView from '@/views/management/ScheduleView.vue'
import ManagementTrainerAssignmentView from '@/views/management/TrainerAssignmentView.vue'
import ManagementSchoolsAdminView from '@/views/management/SchoolsAdminView.vue'
import ManagementRecapListView from '@/views/management/AttendanceRecapListView.vue'
import ManagementRecapDetailView from '@/views/management/AttendanceRecapDetailView.vue'
import ManagementUserManagementView from '@/views/management/UserManagementView.vue'
import ManagementHotIssuesView from '@/views/management/HotIssuesView.vue'
import ManagementEnrollmentView from '@/views/management/EnrollmentView.vue'
import ManagementVerificationView from '@/views/management/VerificationView.vue'
import ManagementInvoicesView from '@/views/management/InvoicesView.vue'
import ManagementAgingReportView from '@/views/management/AgingReportView.vue'
import ManagementIncomeReportView from '@/views/management/IncomeReportView.vue'
import PortalDashboardView from '@/views/portal/PortalDashboardView.vue'
import PortalChildDetailView from '@/views/portal/ChildDetailView.vue'
import PortalRegistrationFormView from '@/views/portal/RegistrationFormView.vue'
import PortalInvoicesView from '@/views/portal/InvoicesView.vue'
import PortalReportsView from '@/views/portal/ReportsView.vue'
import PortalScheduleView from '@/views/portal/ScheduleView.vue'
import PortalNotificationsView from '@/views/portal/NotificationsView.vue'
import ManagementIntegrationTokensView from '@/views/management/IntegrationTokensView.vue'
import IntegrationHubView from '@/views/management/IntegrationHubView.vue'
import VouchersView from '@/views/management/VouchersView.vue'
import AuditLogsView from '@/views/management/AuditLogsView.vue'
import PublicPortfolioView from '@/views/public/PublicPortfolioView.vue'
import SchoolPartnershipView from '@/views/public/SchoolPartnershipView.vue'
import PublicBranchDetailView from '@/views/public/PublicBranchDetailView.vue'
import PublicBlogView from '@/views/public/PublicBlogView.vue'
import LmsMaterialsView from '@/views/portal/LmsMaterialsView.vue'
import LmsModulesManageView from '@/views/management/LmsModulesManageView.vue'
import PartnershipsAndBlogView from '@/views/management/PartnershipsAndBlogView.vue'
import StudentLoginView from '@/views/public/StudentLoginView.vue'
import StudentPortalView from '@/views/public/StudentPortalView.vue'
import RoomsHolidaysMakeupView from '@/views/management/RoomsHolidaysMakeupView.vue'
import BrandCmsStudioView from '@/views/management/BrandCmsStudioView.vue'
import DocumentTemplatesView from '@/views/DocumentTemplatesView.vue'
import OperationalSettingsView from '@/views/OperationalSettingsView.vue'
import TrainerScheduleView from '@/views/trainer/ScheduleView.vue'
import TrainerClassSessionsView from '@/views/trainer/ClassSessionsView.vue'
import TrainerClassSessionView from '@/views/trainer/ClassSessionView.vue'
import TrainerAttendanceRecapView from '@/views/trainer/AttendanceRecapView.vue'
import TrainerSchoolsView from '@/views/trainer/SchoolsView.vue'
import AttendanceSessionsView from '@/views/AttendanceSessionsView.vue'
import SessionAttendanceView from '@/views/SessionAttendanceView.vue'
import ExpoReportsView from '@/views/ExpoReportsView.vue'
import TrialEvaluationsView from '@/views/TrialEvaluationsView.vue'
import ProgressNotesView from '@/views/ProgressNotesView.vue'
import EvaluationsView from '@/views/EvaluationsView.vue'
import TrialRegistrationView from '@/views/public/TrialRegistrationView.vue'
import DirectEnrollmentWizardView from '@/views/public/DirectEnrollmentWizardView.vue'
import ResetPasswordView from '@/views/public/ResetPasswordView.vue'
import ForgotPasswordView from '@/views/public/ForgotPasswordView.vue'
import RegisterView from '@/views/public/RegisterView.vue'
import CompleteProfileView from '@/views/public/CompleteProfileView.vue'
import CertificateVerifyView from '@/views/public/CertificateVerifyView.vue'
import PublicWaitlistView from '@/views/public/PublicWaitlistView.vue'
import PrivacyPolicyView from '@/views/public/PrivacyPolicyView.vue'
import TermsConditionsView from '@/views/public/TermsConditionsView.vue'
import AboutUsView from '@/views/public/AboutUsView.vue'
import ManagementProgramView from '@/views/management/ProgramManagementView.vue'
import PublicProgramsView from '@/views/public/PublicProgramsView.vue'
import PublicProgramDetailView from '@/views/public/PublicProgramDetailView.vue'
import ManagementPaymentSettingsView from '@/views/management/PaymentSettingsView.vue'
import ManagementProgramDetailView from '@/views/management/ProgramDetailView.vue'
import DeveloperDashboardView from '@/views/developer/DeveloperDashboardView.vue'
import ManagementTeamsView from '@/views/management/TeamsView.vue'
import ProjectsView from '@/views/projects/ProjectsView.vue'
import ProjectBoardView from '@/views/projects/ProjectBoardView.vue'
import ProjectCalendarView from '@/views/projects/ProjectCalendarView.vue'
import ProjectGanttView from '@/views/projects/ProjectGanttView.vue'
import ManagementBranchesView from '@/views/management/BranchesView.vue'
import ManagementTrialSlotsView from '@/views/management/TrialSlotsView.vue'
import ManagementClassGroupsView from '@/views/management/ClassGroupsView.vue'
import ManagementReportReviewView from '@/views/management/ReportReviewView.vue'
import ManagementPlacementView from '@/views/management/PlacementView.vue'
import ManagementSchedulesView from '@/views/management/SchedulesView.vue'
import ManagementAttendanceReportView from '@/views/management/AttendanceReportView.vue'
import ManagementLeadsView from '@/views/management/LeadsView.vue'
import ForbiddenView from '@/views/ForbiddenView.vue'
import ProfileView from '@/views/ProfileView.vue'
import HrDashboardView from '@/views/hr/HrDashboardView.vue'
import HrOrganizationView from '@/views/hr/HrOrganizationView.vue'
import HrEmployeesView from '@/views/hr/HrEmployeesView.vue'
import HrEmployeeDetailView from '@/views/hr/HrEmployeeDetailView.vue'
import HrAttendanceView from '@/views/hr/HrAttendanceView.vue'
import HrLeaveOvertimeView from '@/views/hr/HrLeaveOvertimeView.vue'
import EssPortalView from '@/views/ess/EssPortalView.vue'
import HrPayrollView from '@/views/hr/HrPayrollView.vue'
import HrReimbursementsView from '@/views/hr/HrReimbursementsView.vue'
import HrPerformanceView from '@/views/hr/HrPerformanceView.vue'
import HrRecruitmentView from '@/views/hr/HrRecruitmentView.vue'
import PublicCareersView from '@/views/public/PublicCareersView.vue'

// 1) Import, di dekat import view publik lain

const routes = [
  {
    // Gerbang publik. User yang sudah login langsung diarahkan ke dashboard-nya (guard guestOnly).
    path: '/',
    name: 'landing',
    component: LandingPage,
    meta: { guestOnly: true },
  },
  {
    path: '/login',
    name: 'login',
    component: LoginView,
    meta: { guestOnly: true },
  },
  {
    path: '/forgot-password',
    alias: '/lupa-password',
    name: 'public.forgot-password',
    component: ForgotPasswordView,
    meta: { guestOnly: true },
  },
  {
    // Tautan di email (pendaftaran trial dan lupa password). Tanpa guestOnly: tetap bisa dibuka saat sedang login.
    path: '/reset-password',
    name: 'public.reset-password',
    component: ResetPasswordView,
  },
  {
    path: '/daftar-trial',
    name: 'public.trial-registration',
    component: TrialRegistrationView,
  },
  {
    path: '/daftar-program',
    name: 'public.direct-enrollment',
    component: DirectEnrollmentWizardView,
  },
  { path: '/program', name: 'public.programs', component: PublicProgramsView },
  { path: '/program/:id', name: 'public.program-detail', component: PublicProgramDetailView },
  { path: '/daftar', name: 'public.register', component: RegisterView, meta: { guestOnly: true } },
  { path: '/waitlist', name: 'public.waitlist', component: PublicWaitlistView },
  { path: '/verifikasi-sertifikat', name: 'public.certificate-verify', component: CertificateVerifyView },
  { path: '/verifikasi-sertifikat/:code', name: 'public.certificate-detail', component: CertificateVerifyView },
  { path: '/kebijakan-privasi', name: 'public.privacy', component: PrivacyPolicyView },
  { path: '/syarat-ketentuan', name: 'public.terms', component: TermsConditionsView },
  { path: '/tentang-kami', name: 'public.about', component: AboutUsView },
  { path: '/karya', name: 'public.portfolio', component: PublicPortfolioView },
  { path: '/kemitraan-sekolah', name: 'public.school-partnership', component: SchoolPartnershipView },
  { path: '/cabang/:code', name: 'public.branch-detail', component: PublicBranchDetailView },
  { path: '/blog', name: 'public.blog', component: PublicBlogView },
  { path: '/blog/:slug', name: 'public.blog-detail', component: PublicBlogView },
  { path: '/masuk-siswa', name: 'student.login', component: StudentLoginView },
  { path: '/siswa', name: 'student.portal', component: StudentPortalView },
  { path: '/karir', name: 'public.careers', component: PublicCareersView },
  { path: '/karir/:slug', name: 'public.career-detail', component: PublicCareersView },
  {
    path: '/',
    component: AppLayout,
    meta: { requiresAuth: true },
    children: [
      // ---- Trainer ----
      { path: 'trainer', name: 'trainer.dashboard', component: TrainerDashboardView },
      { path: 'trainer/sekolah', name: 'trainer.schools', component: TrainerSchoolsView },
      { path: 'trainer/jadwal', name: 'trainer.schedule', component: TrainerScheduleView },
      { path: 'trainer/absensi', name: 'trainer.attendance', component: AttendanceSessionsView },
      { path: 'trainer/sesi-kelas', name: 'trainer.class-sessions', component: TrainerClassSessionsView },
      { path: 'trainer/sesi-kelas/:id', name: 'trainer.class-session', component: TrainerClassSessionView },
      { path: 'trainer/rekap', name: 'trainer.recap', component: TrainerAttendanceRecapView },
      {
        path: 'trainer/absensi/:id',
        name: 'trainer.attendance.session',
        component: SessionAttendanceView,
      },
      { path: 'trainer/laporan-ekspo', name: 'trainer.expo', component: ExpoReportsView },
      { path: 'trainer/evaluasi-trial', name: 'trainer.trial', component: TrialEvaluationsView },
      { path: 'trainer/catatan-progres', name: 'trainer.progress-notes', component: ProgressNotesView },
      { path: 'trainer/lms-tugas', name: 'trainer.lms-submissions', component: LmsModulesManageView },
      { path: 'trainer/evaluasi-siswa', name: 'trainer.evaluations', component: EvaluationsView },

            // ---- Developer (Modul 12: Manajemen Proyek) ----
      
      { path: 'developer', name: 'developer.dashboard', component: DeveloperDashboardView },
      { path: 'developer/proyek', name: 'developer.projects', component: ProjectsView },
      { path: 'developer/proyek/:id', name: 'developer.project.board', component: ProjectBoardView },
	  { path: 'developer/kalender', name: 'developer.calendar', component: ProjectCalendarView },
	  { path: 'developer/proyek/:id/gantt', name: 'developer.project.gantt', component: ProjectGanttView },
      
      
	  

      // ---- Orang Tua (Portal) ----
      { path: 'portal', name: 'portal.dashboard', component: PortalDashboardView },
      { path: 'portal/anak/:id', name: 'portal.child', component: PortalChildDetailView },
      { path: 'portal/anak/:id/pendaftaran', name: 'portal.registration', component: PortalRegistrationFormView },
      { path: 'portal/anak/:id/raport', name: 'portal.reports', component: PortalReportsView },
      { path: 'portal/tagihan', name: 'portal.invoices', component: PortalInvoicesView },
      { path: 'portal/jadwal', name: 'portal.schedule', component: PortalScheduleView },
      { path: 'portal/materi', name: 'portal.lms', component: LmsMaterialsView },
      { path: 'portal/notifikasi', name: 'portal.notifications', component: PortalNotificationsView },
      { path: 'akses-ditolak', name: 'forbidden', component: ForbiddenView },
      { path: 'profil', name: 'profile', component: ProfileView },
      { path: 'template-dokumen', name: 'document-templates', component: DocumentTemplatesView, meta: { perm: 'review reports|manage programs|manage invoices|manage payroll' } },
      { path: 'pengaturan-operasional', name: 'operational-settings', component: OperationalSettingsView, meta: { perm: 'manage payroll|manage classes|review reports|manage programs|manage invoices' } },

      // ---- HR (Modul 11) ----
      { path: 'hr', name: 'hr.dashboard', component: HrDashboardView, meta: { perm: 'manage employees' } },
      { path: 'hr/organisasi', name: 'hr.organization', component: HrOrganizationView, meta: { perm: 'manage employees' } },
      { path: 'hr/karyawan', name: 'hr.employees', component: HrEmployeesView, meta: { perm: 'manage employees' } },
      { path: 'hr/karyawan/:id', name: 'hr.employee-detail', component: HrEmployeeDetailView, meta: { perm: 'manage employees' } },
      { path: 'hr/absensi', name: 'hr.attendance', component: HrAttendanceView, meta: { perm: 'manage hr attendance' } },
      { path: 'hr/cuti-lembur', name: 'hr.leaves', component: HrLeaveOvertimeView, meta: { perm: 'approve leaves' } },
      { path: 'hr/payroll', name: 'hr.payroll', component: HrPayrollView, meta: { perm: 'manage payroll|view finance reports' } },
      { path: 'hr/reimbursement', name: 'hr.reimbursements', component: HrReimbursementsView, meta: { perm: 'manage payroll' } },
      { path: 'hr/kinerja', name: 'hr.performance', component: HrPerformanceView, meta: { perm: 'manage performance' } },
      { path: 'hr/rekrutmen', name: 'hr.recruitment', component: HrRecruitmentView, meta: { perm: 'manage recruitment' } },
      { path: 'ess', name: 'ess.portal', component: EssPortalView },

      // ---- Management ----
      { path: 'management', name: 'management.dashboard', component: BusinessDashboardView },
      { path: 'management/ekstrakurikuler', name: 'management.extracurricular', component: ManagementDashboardView },
      { path: 'management/sekolah-murid', name: 'management.schools', component: ManagementSchoolsAdminView },
      {
        path: 'management/penugasan-trainer',
        name: 'management.trainer-assignment',
        component: ManagementTrainerAssignmentView,
      },
      { path: 'management/absensi', name: 'management.recap', component: ManagementRecapListView },
      {
        path: 'management/absensi/sekolah/:id',
        name: 'management.recap.school',
        component: ManagementRecapDetailView,
      },
      {
        path: 'management/absensi/:id',
        name: 'management.attendance.session',
        component: SessionAttendanceView,
      },
      { path: 'management/jadwal', name: 'management.schedule', component: ManagementScheduleView },
      { path: 'management/laporan-ekspo', name: 'management.expo', component: ExpoReportsView },
      { path: 'management/evaluasi-trial', name: 'management.trial', component: TrialEvaluationsView },
      { path: 'management/keputusan-pendaftaran', name: 'management.enrollment', component: ManagementEnrollmentView },
      { path: 'management/verifikasi-pendaftaran', name: 'management.verification', component: ManagementVerificationView, meta: { perm: 'verify registrations' } },
      { path: 'management/invoice', name: 'management.invoices', component: ManagementInvoicesView, meta: { perm: 'manage invoices' } },
      { path: 'management/umur-piutang', name: 'management.aging', component: ManagementAgingReportView, meta: { perm: 'view finance reports' } },
      { path: 'management/laporan-pemasukan', name: 'management.income', component: ManagementIncomeReportView, meta: { perm: 'view finance reports' } },
      { path: 'management/integrasi', name: 'management.integrations', component: ManagementIntegrationTokensView, meta: { perm: 'manage integrations' } },
      { path: 'management/komunikasi', name: 'management.integration-hub', component: IntegrationHubView, meta: { perm: 'manage integrations' } },
      { path: 'management/voucher', name: 'management.vouchers', component: VouchersView, meta: { perm: 'manage programs|manage invoices' } },
      { path: 'management/audit-log', name: 'management.audit-logs', component: AuditLogsView, meta: { perm: 'manage users|view dashboard' } },
      { path: 'management/lms-modul', name: 'management.lms-modules', component: LmsModulesManageView, meta: { perm: 'manage programs|manage classes' } },
      { path: 'management/kemitraan-blog', name: 'management.partnerships-blog', component: PartnershipsAndBlogView, meta: { perm: 'manage leads|manage programs' } },
      { path: 'management/ruangan-libur', name: 'management.rooms-holidays', component: RoomsHolidaysMakeupView, meta: { perm: 'manage branches|manage classes|manage schedule' } },
      { path: 'management/brand-cms', name: 'management.brand-cms', component: BrandCmsStudioView, meta: { perm: 'manage programs|manage branches' } },
      { path: 'management/pengaturan-pembayaran', name: 'management.payment-settings', component: ManagementPaymentSettingsView, meta: { perm: 'manage invoices' } },
      { path: 'management/hot-issue', name: 'management.hot-issues', component: ManagementHotIssuesView, meta: { perm: 'manage hot issues' } },
      {
        path: 'management/manajemen-user',
        name: 'management.users',
        component: ManagementUserManagementView,
        meta: { title: 'Manajemen User', icon: 'manage_accounts', perm: 'manage users' },
      },
      {
        path: 'management/cabang',
        name: 'management.branches',
        component: ManagementBranchesView,
        meta: { title: 'Cabang', icon: 'store', perm: 'manage branches' },
      },
      {
        path: 'management/calon',
        name: 'management.leads',
        component: ManagementLeadsView,
        meta: { title: 'Calon & Leads', icon: 'group_add', perm: 'manage leads' },
      },
      {
        path: 'management/slot-trial',
        name: 'management.trial-slots',
        component: ManagementTrialSlotsView,
        meta: { title: 'Slot Trial', icon: 'event_available', perm: 'manage trial slots' },
      },
      {
        path: 'management/kelas',
        name: 'management.class-groups',
        component: ManagementClassGroupsView,
        meta: { title: 'Kelas', icon: 'school', perm: 'manage classes|assign trainers' },
      },
      {
        path: 'management/penempatan',
        name: 'management.placement',
        component: ManagementPlacementView,
        meta: { title: 'Penempatan Siswa', icon: 'how_to_reg', perm: 'manage classes' },
      },
      {
        path: 'management/jadwal-kelas',
        name: 'management.schedules',
        component: ManagementSchedulesView,
        meta: { title: 'Jadwal Sesi', icon: 'event', perm: 'manage schedule|manage classes' },
      },
      {
        path: 'management/raport',
        name: 'management.report-review',
        component: ManagementReportReviewView,
        meta: { title: 'Tinjau Raport', icon: 'fact_check', perm: 'review reports' },
      },
      {
        path: 'management/catatan-progres',
        name: 'management.progress-notes',
        component: ProgressNotesView,
        meta: { title: 'Catatan Progres', icon: 'edit_note', perm: 'manage classes|assign trainers|manage schedule' },
      },
      {
        path: 'management/rekap-absensi',
        name: 'management.attendance-report',
        component: ManagementAttendanceReportView,
        meta: { title: 'Rekap Absensi', icon: 'fact_check', perm: 'view all attendance|manage schedule|export trainer attendance' },
      },
      {
        path: 'management/program',
        name: 'management.programs',
        component: ManagementProgramView,
        meta: { title: 'Program & Promosi', icon: 'inventory_2', perm: 'manage programs' },
      },
      {
        path: 'management/program/:id',
        name: 'management.programs.detail',
        component: ManagementProgramDetailView,
        meta: { title: 'Detail Program', icon: 'inventory_2', perm: 'manage programs' },
      },
	  { path: 'management/team', name: 'management.teams', component: ManagementTeamsView },
      { path: 'management/proyek', name: 'management.projects', component: ProjectsView },
      { path: 'management/proyek/:id', name: 'management.project.board', component: ProjectBoardView },
	  { path: 'management/kalender', name: 'management.calendar', component: ProjectCalendarView },
	  { path: 'management/proyek/:id/gantt', name: 'management.project.gantt', component: ProjectGanttView },
    ],
  },
  { path: '/lengkapi-profil', name: 'auth.complete-profile', component: CompleteProfileView, meta: { requiresAuth: true } },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

export function resolveAccessRedirect(to, auth) {
  if (!auth.isAuthenticated || !auth.user) return true

  if (auth.needsProfileCompletion) {
    if (to.name === 'auth.complete-profile') return true
    return {
      name: 'auth.complete-profile',
      query: to.fullPath && to.fullPath !== '/lengkapi-profil' ? { redirect: to.fullPath } : undefined,
    }
  }

  if (to.name === 'auth.complete-profile') return auth.homeRoute

  if (to.path.startsWith('/management') && !auth.canAccessManagement) return auth.homeRoute
  if (to.path.startsWith('/trainer') && !auth.isTrainer) return auth.homeRoute
  if (to.path.startsWith('/developer') && !auth.isDeveloper) return auth.homeRoute
  if (to.path.startsWith('/portal') && !auth.isParent) return auth.homeRoute
  if (to.path.startsWith('/hr') && !auth.canAccessHr) return auth.homeRoute
  if (to.path.startsWith('/ess') && auth.isParent) return auth.homeRoute

  if (to.path.startsWith('/management') && !auth.isManagement && !to.meta?.perm) {
    return { name: 'forbidden', query: { from: to.fullPath } }
  }
  if (to.meta?.perm && !to.meta.perm.split('|').some((p) => auth.can(p))) {
    return { name: 'forbidden', query: { from: to.fullPath } }
  }

  return true
}

// Guard: lindungi halaman ber-auth, muat profil, arahkan sesuai peran.
router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (auth.isAuthenticated && !auth.user) {
    try {
      await auth.fetchMe()
    } catch (e) {
      auth.setToken(null)
      if (to.meta.requiresAuth) {
        return { name: 'login' }
      }
    }
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    return auth.homeRoute
  }

  return resolveAccessRedirect(to, auth)
})

export default router