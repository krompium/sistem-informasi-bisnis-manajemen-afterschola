<script setup>
// Adaptive Role-Aware Application Shell:
// - Parent (Orang Tua): Warm Family Top-Nav + Floating Pill Navigation + Mobile Bottom Dock (non-static)
// - Trainer (Pengajar): Interactive Teaching Companion Top-Bar + On-Demand Slide-Out Drawer + Mobile Bottom Dock (non-static)
// - Management / Finance / HR / Developer: Operational Console Sidebar with collapsible role-scoped groups
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useBrandStore } from '@/stores/brand'
import defaultLogoMark from '@/assets/brand/logo-mark.png'
import api from '@/lib/api'
import { formatDate, isOnsite, modeLabel, unwrap } from '@/lib/format'
import { usePolling } from '@/lib/usePolling'
import HotIssueModal from '@/components/HotIssueModal.vue'
import NotificationBell from '@/components/NotificationBell.vue'

const auth = useAuthStore()
const brand = useBrandStore()
const route = useRoute()
const router = useRouter()

const sidebarOpen = ref(false) // mobile drawer for admin roles
const trainerDrawerOpen = ref(false) // on-demand interactive drawer for Trainer (desktop & mobile)
const trainerMoreOpen = ref(false) // quick popover for secondary trainer items on desktop
const parentMenuOpen = ref(false) // profile quick menu for parent

const managementNav = [
  { label: 'Dashboard', icon: 'dashboard', to: '/management' },
  { label: 'Portal Karyawan', icon: 'badge', to: '/ess' },
  {
    label: 'Pendaftaran',
    icon: 'person_add',
    children: [
      { label: 'Slot Trial', icon: 'event_available', to: '/management/slot-trial', perm: 'manage trial slots' },
      { label: 'Calon & Leads', icon: 'group_add', to: '/management/calon', perm: 'manage leads' },
      { label: 'Evaluasi Trial', icon: 'rate_review', to: '/management/evaluasi-trial' },
      { label: 'Keputusan & Pendaftaran', icon: 'how_to_reg', to: '/management/keputusan-pendaftaran' },
      { label: 'Verifikasi Pendaftaran', icon: 'fact_check', to: '/management/verifikasi-pendaftaran', perm: 'verify registrations' },
      { label: 'Program & Promosi', icon: 'inventory_2', to: '/management/program' },
      { label: 'Modul LMS & Tugas', icon: 'menu_book', to: '/management/lms-modul', perm: 'manage programs|manage classes' },
      { label: 'Kemitraan & Blog', icon: 'handshake', to: '/management/kemitraan-blog', perm: 'manage leads|manage programs' },
    ],
  },
  {
    label: 'Kelas & Jadwal',
    icon: 'school',
    children: [
      { label: 'Kelas', icon: 'school', to: '/management/kelas', perm: 'manage classes|assign trainers' },
      { label: 'Penempatan Siswa', icon: 'how_to_reg', to: '/management/penempatan', perm: 'manage classes' },
      { label: 'Jadwal Sesi', icon: 'event', to: '/management/jadwal-kelas', perm: 'manage schedule|manage classes' },
      { label: 'Ruangan, Libur & Make-Up', icon: 'meeting_room', to: '/management/ruangan-libur', perm: 'manage branches|manage classes|manage schedule' },
      { label: 'Catatan Progres', icon: 'edit_note', to: '/management/catatan-progres', perm: 'manage classes|assign trainers|manage schedule' },
      { label: 'Tinjau Raport', icon: 'fact_check', to: '/management/raport', perm: 'review reports' },
      { label: 'Rekap Absensi', icon: 'fact_check', to: '/management/rekap-absensi', perm: 'view all attendance|manage schedule|export trainer attendance' },
    ],
  },
  {
    label: 'Keuangan',
    icon: 'account_balance_wallet',
    children: [
      { label: 'Invoice & Pembayaran', icon: 'receipt_long', to: '/management/invoice', perm: 'manage invoices' },
      { label: 'Umur Piutang', icon: 'hourglass_bottom', to: '/management/umur-piutang', perm: 'view finance reports' },
      { label: 'Laporan Pemasukan', icon: 'account_balance_wallet', to: '/management/laporan-pemasukan', perm: 'view finance reports' },
      { label: 'Pengaturan Pembayaran', icon: 'payments', to: '/management/pengaturan-pembayaran', perm: 'manage invoices' },
      { label: 'Voucher & Promo', icon: 'confirmation_number', to: '/management/voucher', perm: 'manage programs|manage invoices' },
    ],
  },
  {
    label: 'SDM & HR',
    icon: 'badge',
    children: [
      { label: 'Dashboard HR', icon: 'insights', to: '/hr', perm: 'manage employees' },
      { label: 'Direktori Karyawan', icon: 'groups', to: '/hr/karyawan', perm: 'manage employees' },
      { label: 'Departemen & Jabatan', icon: 'account_tree', to: '/hr/organisasi', perm: 'manage employees' },
      { label: 'Absensi & Shift', icon: 'schedule', to: '/hr/absensi', perm: 'manage hr attendance' },
      { label: 'Cuti & Lembur', icon: 'event_busy', to: '/hr/cuti-lembur', perm: 'approve leaves' },
      { label: 'Payroll & Slip Gaji', icon: 'payments', to: '/hr/payroll', perm: 'manage payroll|view finance reports' },
      { label: 'Reimbursement', icon: 'receipt', to: '/hr/reimbursement', perm: 'manage payroll' },
      { label: 'KPI & Kinerja', icon: 'trending_up', to: '/hr/kinerja', perm: 'manage performance' },
      { label: 'Rekrutmen (ATS)', icon: 'work', to: '/hr/rekrutmen', perm: 'manage recruitment' },
    ],
  },
  {
    label: 'Manajemen Ekstrakurikuler',
    icon: 'school',
    to: '/management/ekstrakurikuler',
    children: [
      { label: 'Sekolah & Murid', icon: 'school', to: '/management/sekolah-murid' },
      { label: 'Penugasan Trainer', icon: 'assignment_ind', to: '/management/penugasan-trainer' },
      { label: 'Jadwal', icon: 'calendar_month', to: '/management/jadwal' },
      { label: 'Rekap Absensi', icon: 'summarize', to: '/management/absensi' },
      { label: 'Laporan Ekspo', icon: 'query_stats', to: '/management/laporan-ekspo' },
    ],
  },
  {
    label: 'Proyek',
    icon: 'view_kanban',
    children: [
      { label: 'Team', icon: 'groups', to: '/management/team' },
      { label: 'Proyek & Task', icon: 'view_kanban', to: '/management/proyek' },
      { label: 'Kalender Proyek', icon: 'calendar_month', to: '/management/kalender' },
    ],
  },
  {
    label: 'Sistem',
    icon: 'settings',
    children: [
      { label: 'Manajemen User', icon: 'manage_accounts', to: '/management/manajemen-user', perm: 'manage users' },
      { label: 'Cabang', icon: 'store', to: '/management/cabang', perm: 'manage branches' },
      { label: 'Integrasi', icon: 'api', to: '/management/integrasi', perm: 'manage integrations' },
      { label: 'Gateway & Notifikasi', icon: 'hub', to: '/management/komunikasi', perm: 'manage integrations' },
      { label: 'Hot Issue', icon: 'campaign', to: '/management/hot-issue', perm: 'manage hot issues' },
      { label: 'Brand, Banner & CMS', icon: 'palette', to: '/management/brand-cms', perm: 'manage programs|manage branches' },
      { label: 'Template Dokumen PDF', icon: 'description', to: '/template-dokumen', perm: 'review reports|manage programs|manage invoices|manage payroll' },
      { label: 'Aturan & Honor', icon: 'tune', to: '/pengaturan-operasional', perm: 'manage payroll|manage classes|review reports|manage programs|manage invoices' },
      { label: 'Audit Log', icon: 'history', to: '/management/audit-log', perm: 'manage users|view dashboard' },
    ],
  },
]

const trainerNav = [
  { label: 'Dashboard', short: 'Beranda', icon: 'dashboard', to: '/trainer', group: 'daily' },
  { label: 'Sesi Kelas', short: 'Sesi', icon: 'fact_check', to: '/trainer/sesi-kelas', group: 'daily' },
  { label: 'Jadwal Saya', short: 'Jadwal', icon: 'calendar_month', to: '/trainer/jadwal', group: 'daily' },
  { label: 'Evaluasi Trial', short: 'Trial', icon: 'rate_review', to: '/trainer/evaluasi-trial', group: 'daily' },
  { label: 'Catatan Progres', short: 'Progres', icon: 'edit_note', to: '/trainer/catatan-progres', group: 'academic' },
  { label: 'Tugas LMS', short: 'Tugas', icon: 'assignment_turned_in', to: '/trainer/lms-tugas', group: 'academic' },
  { label: 'Evaluasi Siswa', short: 'Raport', icon: 'grading', to: '/trainer/evaluasi-siswa', group: 'academic' },
  { label: 'Rekap Saya', short: 'Rekap', icon: 'summarize', to: '/trainer/rekap', group: 'career' },
  { label: 'Laporan Ekspo', short: 'Ekspo', icon: 'query_stats', to: '/trainer/laporan-ekspo', group: 'career' },
  { label: 'Portal Karyawan (ESS)', short: 'ESS', icon: 'badge', to: '/ess', group: 'career' },
]

const trainerTopPrimary = trainerNav.filter((i) =>
  ['/trainer', '/trainer/sesi-kelas', '/trainer/jadwal', '/trainer/lms-tugas', '/trainer/evaluasi-siswa'].includes(i.to),
)
const trainerTopSecondary = trainerNav.filter((i) => !trainerTopPrimary.includes(i))
const trainerGroups = [
  { key: 'daily', title: 'Mengajar Harian', items: trainerNav.filter((i) => i.group === 'daily') },
  { key: 'academic', title: 'Kurikulum & Perkembangan', items: trainerNav.filter((i) => i.group === 'academic') },
  { key: 'career', title: 'Rekap, Ekspo & ESS', items: trainerNav.filter((i) => i.group === 'career') },
]

const developerNav = [
  { label: 'Dashboard', icon: 'dashboard', to: '/developer' },
  { label: 'Proyek', icon: 'view_kanban', to: '/developer/proyek' },
  { label: 'Kalender', icon: 'calendar_month', to: '/developer/kalender' },
  { label: 'Portal Karyawan', icon: 'badge', to: '/ess' },
]

const parentNav = [
  { label: 'Beranda', short: 'Beranda', icon: 'family_restroom', to: '/portal' },
  { label: 'Jadwal', short: 'Jadwal', icon: 'calendar_month', to: '/portal/jadwal' },
  { label: 'Materi LMS', short: 'Materi', icon: 'menu_book', to: '/portal/materi' },
  { label: 'Tagihan', short: 'Tagihan', icon: 'receipt_long', to: '/portal/tagihan' },
  { label: 'Notifikasi', short: 'Notif', icon: 'notifications', to: '/portal/notifikasi' },
]

const financeNav = [
  { label: 'Invoice & Pembayaran', icon: 'receipt_long', to: '/management/invoice', perm: 'manage invoices' },
  { label: 'Umur Piutang', icon: 'hourglass_bottom', to: '/management/umur-piutang', perm: 'view finance reports' },
  { label: 'Laporan Pemasukan', icon: 'account_balance_wallet', to: '/management/laporan-pemasukan', perm: 'view finance reports' },
  { label: 'Rekap Absensi', icon: 'fact_check', to: '/management/rekap-absensi', perm: 'view all attendance|manage schedule|export trainer attendance' },
  { label: 'Pengaturan Pembayaran', icon: 'payments', to: '/management/pengaturan-pembayaran', perm: 'manage invoices' },
  { label: 'Template Kuitansi PDF', icon: 'description', to: '/template-dokumen', perm: 'manage invoices' },
  { label: 'Aturan Promo & Refund', icon: 'tune', to: '/pengaturan-operasional', perm: 'manage invoices' },
  { label: 'Portal Karyawan', icon: 'badge', to: '/ess' },
]

const hrNav = [
  { label: 'Dashboard HR', icon: 'dashboard', to: '/hr', perm: 'manage employees' },
  { label: 'Direktori Karyawan', icon: 'groups', to: '/hr/karyawan', perm: 'manage employees' },
  { label: 'Departemen & Jabatan', icon: 'account_tree', to: '/hr/organisasi', perm: 'manage employees' },
  { label: 'Absensi & Shift', icon: 'schedule', to: '/hr/absensi', perm: 'manage hr attendance' },
  { label: 'Cuti & Lembur', icon: 'event_busy', to: '/hr/cuti-lembur', perm: 'approve leaves' },
  { label: 'Payroll & Slip Gaji', icon: 'payments', to: '/hr/payroll', perm: 'manage payroll|view finance reports' },
  { label: 'Reimbursement', icon: 'receipt', to: '/hr/reimbursement', perm: 'manage payroll' },
  { label: 'KPI & Kinerja', icon: 'trending_up', to: '/hr/kinerja', perm: 'manage performance' },
  { label: 'Rekrutmen (ATS)', icon: 'work', to: '/hr/rekrutmen', perm: 'manage recruitment' },
  { label: 'Aturan Honor & Payroll', icon: 'tune', to: '/pengaturan-operasional', perm: 'manage payroll' },
  { label: 'Template Slip Gaji PDF', icon: 'description', to: '/template-dokumen', perm: 'manage payroll' },
  { label: 'Portal Karyawan', icon: 'badge', to: '/ess' },
]

// MF-56: Detect multi-role accounts (e.g. Parent hired as Trainer/Staff via 1-Click Hire ATS)
const hasStaffRole = computed(() => auth.isManagement || auth.isHr || auth.isFinance || auth.isDeveloper || auth.isTrainer)
const hasParentAndStaff = computed(() => auth.isParent && hasStaffRole.value)
const staffHomeRoute = computed(() => {
  if (auth.isManagement) return '/management'
  if (auth.isFinance) return '/management/invoice'
  if (auth.isHr) return '/hr'
  if (auth.isDeveloper) return '/developer'
  return '/trainer'
})

// Determine which shell mode to render (multi-role users automatically get Parent shell on /portal/*)
const shellMode = computed(() => {
  if (auth.isParent && (!hasStaffRole.value || route.path.startsWith('/portal'))) {
    return 'parent'
  }
  if (auth.isTrainer && !auth.isManagement && !auth.isHr && !auth.isFinance && !auth.isDeveloper) {
    return 'trainer'
  }
  return 'admin'
})

const canSee = (item) => !item.perm || item.perm.split('|').some((p) => auth.can(p))
const navItems = computed(() => {
  if (auth.isManagement) {
    return managementNav
      .map((item) => (item.children ? { ...item, children: item.children.filter(canSee) } : item))
      .filter((item) => (item.children ? item.children.length : canSee(item)))
  }
  if (auth.isFinance) return financeNav.filter(canSee)
  if (auth.isHr) return hrNav.filter(canSee)
  if (auth.isDeveloper) return developerNav
  return auth.isParent ? parentNav : trainerNav
})

// ---- Collapsible groups for admin sidebar ----
const expanded = reactive({})

function groupActive(item) {
  return (item.to ? isActive(item.to) : false) || (item.children ?? []).some((c) => isActive(c.to))
}
function isOpen(item) {
  return expanded[item.label] ?? groupActive(item)
}
function toggleGroup(item) {
  expanded[item.label] = !isOpen(item)
}
function onGroupLink(item) {
  expanded[item.label] = true
  sidebarOpen.value = false
}

watch(
  () => route.path,
  () => {
    trainerDrawerOpen.value = false
    trainerMoreOpen.value = false
    parentMenuOpen.value = false
    navItems.value.forEach((item) => {
      if (item.children && groupActive(item)) expanded[item.label] = true
    })
  },
  { immediate: true },
)

const itemBase = 'flex items-center gap-space-sm rounded-xl px-space-md py-space-sm font-label-lg text-label-lg transition-all'
const itemActive = 'bg-primary-container text-on-primary shadow-sm'
const itemIdle = 'text-[#E2E8F0] hover:bg-white/10 hover:text-on-primary'
const childBase = 'flex items-center gap-space-sm rounded-lg px-space-sm py-2 font-label-md text-label-md transition-all'

function groupRowClass(item) {
  if (item.to && isActive(item.to)) return itemActive
  if (groupActive(item)) return 'bg-white/10 text-on-primary'
  return itemIdle
}

const roleBadge = computed(() => {
  if (auth.isManagement) return { text: 'Management', cls: 'bg-secondary-container text-on-secondary-container' }
  if (auth.isFinance) return { text: 'Keuangan', cls: 'bg-emerald-100 text-emerald-800' }
  if (auth.isHr) return { text: 'HR', cls: 'bg-purple-100 text-purple-800' }
  if (auth.isDeveloper) return { text: 'Developer', cls: 'bg-primary-fixed text-primary' }
  if (auth.isParent) return { text: 'Orang Tua', cls: 'bg-amber-100 text-amber-950' }
  return { text: 'Trainer', cls: 'bg-blue-100 text-blue-900' }
})

const userName = computed(() => auth.user?.name || 'Pengguna')

const initials = computed(() => {
  const n = auth.user?.name
  if (!n) return 'AS'
  return n
    .split(' ')
    .slice(0, 2)
    .map((w) => w.charAt(0).toUpperCase())
    .join('')
})

function isActive(to) {
  if (to === '/trainer' || to === '/management' || to === '/management/ekstrakurikuler' || to === '/developer' || to === '/portal' || to === '/hr') return route.path === to
  return route.path === to || route.path.startsWith(to + '/')
}

// ---- Trainer live session notifications ----
const notifOpen = ref(false)
const notifItems = ref([])

function seenKey() {
  return 'as_seen_sessions_' + (auth.user?.id || 'x')
}
function loadSeen() {
  try {
    return new Set(JSON.parse(localStorage.getItem(seenKey()) || '[]'))
  } catch {
    return new Set()
  }
}
function persistSeen(ids) {
  try {
    localStorage.setItem(seenKey(), JSON.stringify([...ids]))
  } catch {
    /* ignore */
  }
}

async function loadNotifications() {
  if (!auth.isTrainer) return
  try {
    const { data } = await api.get('/sessions')
    const list = unwrap(data)
    const seen = loadSeen()
    notifItems.value = list
      .filter((s) => !seen.has(s.id))
      .sort((a, b) => b.id - a.id)
      .slice(0, 12)
  } catch {
    /* non-critical */
  }
}

function notifText(s) {
  return (s.school?.name || 'Sekolah') + ' — ' + (s.classroom?.name || s.classroom?.level || 'Level') + ' • Pertemuan #' + s.meeting_no
}

function toggleNotif() {
  notifOpen.value = !notifOpen.value
}

function openNotif(s) {
  notifOpen.value = false
  markAllSeen()
  router.push('/trainer/absensi/' + s.id)
}

function markAllSeen() {
  const seen = loadSeen()
  notifItems.value.forEach((s) => seen.add(s.id))
  persistSeen(seen)
  notifItems.value = []
}

onMounted(() => {
  brand.load()
  loadNotifications()
})
usePolling(loadNotifications, 30000)

async function handleLogout() {
  await auth.logout()
  router.push('/login')
}
</script>

<template>
  <!-- ====================================================================== -->
  <!-- SHELL 1: PARENT (ORANG TUA) — WARM FAMILY TOP-NAV + FLOATING PILLS     -->
  <!-- ====================================================================== -->
  <div v-if="shellMode === 'parent'" data-shell="parent" class="min-h-screen bg-[#FAF8F4] text-on-surface pb-20 md:pb-8">
    <header class="sticky top-0 z-40 border-b border-stone-200/80 bg-white/90 backdrop-blur-xl shadow-2xs">
      <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
        <!-- Brand -->
        <RouterLink to="/portal" class="flex items-center gap-2.5 shrink-0">
          <img :src="brand.logoUrl || defaultLogoMark" :alt="brand.brandName" class="h-9 w-9 rounded-xl bg-[#0B2A5B]/5 object-contain p-1 ring-1 ring-stone-200" />
          <div class="flex flex-col leading-tight">
            <span class="font-headline-sm text-sm font-extrabold tracking-tight text-[#0B2A5B]">{{ brand.brandName }}</span>
            <span class="text-[10px] font-bold uppercase tracking-wider text-amber-700">Portal Keluarga</span>
          </div>
        </RouterLink>

        <!-- Center Interactive Floating Pill Nav (Desktop & Tablet) -->
        <nav aria-label="Navigasi Orang Tua" class="hidden items-center gap-1 rounded-full border border-stone-200/90 bg-[#FAF8F4] p-1 shadow-inner md:flex">
          <RouterLink
            v-for="item in parentNav"
            :key="item.to"
            :to="item.to"
            class="inline-flex min-h-[38px] items-center gap-1.5 rounded-full px-3.5 text-xs font-bold transition-all duration-200"
            :class="isActive(item.to)
              ? 'bg-[#0B2A5B] text-white shadow-sm'
              : 'text-slate-600 hover:bg-white hover:text-[#0B2A5B]'"
          >
            <span class="material-symbols-outlined text-[18px]" :class="isActive(item.to) ? 'text-amber-300' : 'text-slate-400'">{{ item.icon }}</span>
            <span>{{ item.label }}</span>
          </RouterLink>
        </nav>

        <!-- Right Controls -->
        <div class="flex items-center gap-2">
          <RouterLink
            to="/masuk-siswa"
            class="hidden min-h-[38px] items-center gap-1 rounded-full border border-amber-300 bg-amber-50 px-3 text-xs font-extrabold text-amber-950 transition hover:bg-amber-100 lg:inline-flex"
          >
            <span>🚀</span>
            <span>Portal Anak</span>
          </RouterLink>

          <NotificationBell />

          <div class="relative">
            <button
              type="button"
              class="flex min-h-[40px] items-center gap-2 rounded-full border border-stone-200 bg-white py-1 pl-1 pr-2.5 text-left transition hover:border-blue-300 hover:bg-blue-50/40"
              @click="parentMenuOpen = !parentMenuOpen"
            >
              <span class="flex h-8 w-8 items-center justify-center rounded-full bg-gradient-to-br from-[#0B2A5B] to-[#1D4ED8] text-xs font-extrabold text-amber-300">
                {{ initials }}
              </span>
              <span class="hidden max-w-[110px] truncate text-xs font-bold text-[#0B2A5B] sm:block">{{ userName }}</span>
              <span class="material-symbols-outlined text-[16px] text-slate-400">expand_more</span>
            </button>

            <div v-if="parentMenuOpen" class="fixed inset-0 z-40" @click="parentMenuOpen = false"></div>
            <div
              v-if="parentMenuOpen"
              class="absolute right-0 z-50 mt-2 w-56 overflow-hidden rounded-2xl border border-stone-200 bg-white p-1.5 shadow-xl"
            >
              <div class="border-b border-stone-100 px-3 py-2">
                <p class="truncate text-xs font-extrabold text-[#0B2A5B]">{{ userName }}</p>
                <span class="mt-0.5 inline-block rounded-full px-2 py-0.5 text-[10px] font-bold" :class="roleBadge.cls">{{ roleBadge.text }}</span>
              </div>
              <RouterLink to="/profil" class="mt-1 flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-slate-700 hover:bg-stone-100" @click="parentMenuOpen = false">
                <span class="material-symbols-outlined text-[18px] text-blue-700">manage_accounts</span>
                <span>Profil &amp; Kata Sandi</span>
              </RouterLink>
              <RouterLink
                v-if="hasParentAndStaff"
                :to="staffHomeRoute"
                class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-blue-800 hover:bg-blue-50"
                @click="parentMenuOpen = false"
              >
                <span class="material-symbols-outlined text-[18px] text-blue-700">swap_horiz</span>
                <span>Beralih ke Ruang Staf / Trainer</span>
              </RouterLink>
              <RouterLink to="/masuk-siswa" class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-amber-900 hover:bg-amber-50" @click="parentMenuOpen = false">
                <span class="material-symbols-outlined text-[18px] text-amber-600">rocket_launch</span>
                <span>Portal Belajar Anak</span>
              </RouterLink>
              <button type="button" class="mt-1 flex w-full items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-red-700 hover:bg-red-50" @click="handleLogout">
                <span class="material-symbols-outlined text-[18px]">logout</span>
                <span>Keluar</span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </header>

    <main class="mx-auto w-full max-w-5xl px-4 sm:px-6">
      <RouterView />
    </main>

    <!-- Mobile Bottom Floating Dock -->
    <nav aria-label="Menu Cepat Mobile Orang Tua" class="fixed bottom-3 left-3 right-3 z-40 grid grid-cols-5 gap-1 rounded-2xl border border-stone-200/90 bg-white/95 p-1.5 shadow-xl backdrop-blur-xl md:hidden">
      <RouterLink
        v-for="item in parentNav"
        :key="'mob-' + item.to"
        :to="item.to"
        class="flex min-h-[48px] flex-col items-center justify-center gap-0.5 rounded-xl px-1 text-[10px] font-bold transition"
        :class="isActive(item.to) ? 'bg-[#0B2A5B] text-white shadow-xs' : 'text-slate-500 hover:bg-stone-100'"
      >
        <span class="material-symbols-outlined text-[20px]" :class="isActive(item.to) ? 'text-amber-300' : ''">{{ item.icon }}</span>
        <span class="truncate">{{ item.short }}</span>
      </RouterLink>
    </nav>

    <HotIssueModal />
  </div>

  <!-- ====================================================================== -->
  <!-- SHELL 2: TRAINER — TEACHING COMPANION TOP-BAR + ON-DEMAND DRAWER       -->
  <!-- ====================================================================== -->
  <div v-else-if="shellMode === 'trainer'" data-shell="trainer" class="min-h-screen bg-[#F8FAFC] text-on-surface pb-20 md:pb-8">
    <!-- Backdrop for on-demand slide-out drawer -->
    <div
      v-if="trainerDrawerOpen"
      class="fixed inset-0 z-50 bg-[#0B2A5B]/35 backdrop-blur-xs transition-opacity"
      @click="trainerDrawerOpen = false"
    ></div>

    <!-- On-Demand Slide-Out Companion Drawer (never statically pinned!) -->
    <aside
      aria-label="Laci Menu Trainer"
      class="fixed left-0 top-0 z-50 flex h-full w-72 flex-col justify-between bg-gradient-to-b from-[#071D42] to-[#0B2A5B] p-4 text-white shadow-2xl transition-transform duration-300 overflow-y-auto"
      :class="trainerDrawerOpen ? 'translate-x-0' : '-translate-x-full'"
    >
      <div>
        <div class="mb-4 flex items-center justify-between border-b border-white/10 pb-3">
          <div class="flex items-center gap-2.5">
            <img :src="brand.logoUrl || defaultLogoMark" :alt="brand.brandName" class="h-8 w-8 rounded-lg bg-white object-contain p-0.5" />
            <div class="leading-tight">
              <span class="block text-sm font-extrabold text-white">{{ brand.brandName }}</span>
              <span class="text-[10px] font-bold uppercase tracking-wider text-amber-300">Teaching Companion</span>
            </div>
          </div>
          <button type="button" aria-label="Tutup laci menu" class="rounded-lg p-1.5 text-blue-200 hover:bg-white/10 hover:text-white" @click="trainerDrawerOpen = false">
            <span class="material-symbols-outlined text-[20px]">close</span>
          </button>
        </div>

        <nav class="flex flex-col gap-4">
          <div v-for="grp in trainerGroups" :key="grp.key" class="flex flex-col gap-1">
            <span class="px-2 text-[10px] font-extrabold uppercase tracking-wider text-blue-200/70">{{ grp.title }}</span>
            <RouterLink
              v-for="item in grp.items"
              :key="item.to"
              :to="item.to"
              class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-xs font-bold transition-all"
              :class="isActive(item.to) ? 'bg-amber-400 text-[#0B2A5B] shadow-sm' : 'text-blue-100 hover:bg-white/10 hover:text-white'"
              @click="trainerDrawerOpen = false"
            >
              <span class="material-symbols-outlined text-[19px]">{{ item.icon }}</span>
              <span>{{ item.label }}</span>
            </RouterLink>
          </div>
        </nav>
      </div>

      <div class="mt-4 border-t border-white/10 pt-3">
        <RouterLink
          v-if="hasParentAndStaff"
          to="/portal"
          class="mb-1 flex items-center gap-2.5 rounded-xl bg-amber-400/20 px-3 py-2 text-xs font-extrabold text-amber-300 hover:bg-amber-400/30"
          @click="trainerDrawerOpen = false"
        >
          <span class="material-symbols-outlined text-[19px]">family_restroom</span>
          <span>Beralih ke Portal Orang Tua</span>
        </RouterLink>
        <RouterLink to="/profil" class="mb-1 flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-bold text-blue-100 hover:bg-white/10" @click="trainerDrawerOpen = false">
          <span class="material-symbols-outlined text-[19px]">manage_accounts</span>
          <span>Profil &amp; Sandi</span>
        </RouterLink>
        <button type="button" class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-bold text-red-200 hover:bg-red-500/20 hover:text-white" @click="handleLogout">
          <span class="material-symbols-outlined text-[19px]">logout</span>
          <span>Keluar</span>
        </button>
      </div>
    </aside>

    <!-- Sticky Interactive Top Command Bar -->
    <header class="sticky top-0 z-40 border-b border-slate-200/80 bg-white/90 backdrop-blur-xl shadow-2xs">
      <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-2.5 sm:px-6">
        <div class="flex items-center gap-2.5">
          <button
            type="button"
            aria-label="Buka semua menu trainer"
            class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 text-[#0B2A5B] transition hover:border-blue-300 hover:bg-blue-50"
            @click="trainerDrawerOpen = true"
          >
            <span class="material-symbols-outlined text-[22px]">apps</span>
          </button>
          <RouterLink to="/trainer" class="flex items-center gap-2">
            <img :src="brand.logoUrl || defaultLogoMark" :alt="brand.brandName" class="h-8 w-8 rounded-lg bg-slate-50 object-contain p-0.5 ring-1 ring-slate-200" />
            <div class="hidden flex-col leading-tight sm:flex">
              <span class="text-sm font-extrabold text-[#0B2A5B]">{{ brand.brandName }}</span>
              <span class="text-[10px] font-bold uppercase tracking-wider text-blue-700">Ruang Pengajar</span>
            </div>
          </RouterLink>
        </div>

        <!-- Center Quick Pill Ribbon (Desktop) -->
        <nav aria-label="Navigasi Cepat Trainer" class="hidden items-center gap-1 rounded-full border border-slate-200 bg-slate-50 p-1 lg:flex">
          <RouterLink
            v-for="item in trainerTopPrimary"
            :key="'top-' + item.to"
            :to="item.to"
            class="inline-flex min-h-[36px] items-center gap-1.5 rounded-full px-3.5 text-xs font-bold transition-all"
            :class="isActive(item.to) ? 'bg-[#0B2A5B] text-white shadow-sm' : 'text-slate-600 hover:bg-white hover:text-[#0B2A5B]'"
          >
            <span class="material-symbols-outlined text-[17px]" :class="isActive(item.to) ? 'text-amber-300' : 'text-slate-400'">{{ item.icon }}</span>
            <span>{{ item.label }}</span>
          </RouterLink>

          <div class="relative">
            <button
              type="button"
              class="inline-flex min-h-[36px] items-center gap-1 rounded-full px-3 text-xs font-bold transition"
              :class="trainerTopSecondary.some((s) => isActive(s.to)) ? 'bg-blue-100 text-blue-900' : 'text-slate-600 hover:bg-white hover:text-[#0B2A5B]'"
              @click="trainerMoreOpen = !trainerMoreOpen"
            >
              <span>Lainnya</span>
              <span class="material-symbols-outlined text-[16px]">expand_more</span>
            </button>
            <div v-if="trainerMoreOpen" class="fixed inset-0 z-40" @click="trainerMoreOpen = false"></div>
            <div v-if="trainerMoreOpen" class="absolute right-0 z-50 mt-2 w-56 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl">
              <RouterLink
                v-for="sub in trainerTopSecondary"
                :key="'more-' + sub.to"
                :to="sub.to"
                class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold transition"
                :class="isActive(sub.to) ? 'bg-blue-50 text-blue-900' : 'text-slate-700 hover:bg-slate-50'"
                @click="trainerMoreOpen = false"
              >
                <span class="material-symbols-outlined text-[18px] text-blue-700">{{ sub.icon }}</span>
                <span>{{ sub.label }}</span>
              </RouterLink>
            </div>
          </div>
        </nav>

        <!-- Right Notifications & Profile -->
        <div class="flex items-center gap-2">
          <!-- System Notifications (LMS resubmissions, schedule alerts, etc.) -->
          <span data-trainer-system-bell="true" class="inline-flex"><NotificationBell /></span>
          <div v-if="notifItems.length" class="relative">
            <button
              class="relative rounded-full p-2 text-on-surface-variant transition-colors hover:bg-slate-100 hover:text-on-surface"
              aria-label="Notifikasi"
              @click="toggleNotif"
            >
              <span class="material-symbols-outlined text-[22px]">notifications</span>
              <span
                v-if="notifItems.length"
                class="absolute -right-0.5 -top-0.5 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-error px-1 text-[10px] font-bold text-on-error ring-2 ring-white"
                >{{ notifItems.length > 9 ? '9+' : notifItems.length }}</span
              >
            </button>
            <div v-if="notifOpen" class="fixed inset-0 z-40" @click="notifOpen = false"></div>
            <div v-if="notifOpen" class="absolute right-0 z-50 mt-2 w-80 overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-slate-200">
              <div class="flex items-center justify-between border-b border-slate-100 px-4 py-2.5">
                <span class="text-sm font-bold text-on-surface">Notifikasi Sesi</span>
                <button v-if="notifItems.length" class="text-xs font-semibold text-primary hover:underline" @click="markAllSeen">Tandai dibaca</button>
              </div>
              <div v-if="!notifItems.length" class="flex flex-col items-center gap-1 px-4 py-6 text-center text-xs text-slate-500">
                <span class="material-symbols-outlined text-[26px] text-slate-300">notifications_off</span>
                <span>Belum ada notifikasi baru</span>
              </div>
              <div v-else class="max-h-72 overflow-y-auto">
                <button v-for="s in notifItems" :key="s.id" class="flex w-full items-start gap-2.5 border-b border-slate-100 px-4 py-2.5 text-left hover:bg-slate-50" @click="openNotif(s)">
                  <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full" :class="isOnsite(s.mode) ? 'bg-emerald-100 text-emerald-700' : 'bg-blue-100 text-blue-800'">
                    <span class="material-symbols-outlined text-[15px]">event_available</span>
                  </span>
                  <span class="min-w-0 flex-1">
                    <span class="block text-xs font-bold text-slate-800">Pertemuan baru dijadwalkan</span>
                    <span class="block truncate text-[11px] text-slate-500">{{ notifText(s) }}</span>
                    <span class="text-[10px] text-slate-400">{{ formatDate(s.date, { weekday: 'short', day: 'numeric', month: 'short' }) }} • {{ modeLabel(s.mode) }}</span>
                  </span>
                </button>
              </div>
            </div>
          </div>

          <RouterLink to="/profil" title="Profil & Kata Sandi" class="flex min-h-[40px] items-center gap-2 rounded-full border border-slate-200 bg-white py-1 pl-1 pr-2.5 hover:bg-slate-50">
            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-[#0B2A5B] text-xs font-extrabold text-amber-300">{{ initials }}</span>
            <span class="hidden max-w-[110px] truncate text-xs font-bold text-[#0B2A5B] sm:block">{{ userName }}</span>
          </RouterLink>
        </div>
      </div>
    </header>

    <main class="mx-auto w-full max-w-6xl px-4 sm:px-6">
      <RouterView />
    </main>

    <!-- Mobile Bottom Teaching Dock -->
    <nav aria-label="Menu Cepat Mobile Trainer" class="fixed bottom-3 left-3 right-3 z-40 grid grid-cols-5 gap-1 rounded-2xl border border-slate-200 bg-white/95 p-1.5 shadow-xl backdrop-blur-xl md:hidden">
      <RouterLink
        v-for="item in trainerTopPrimary.slice(0, 4)"
        :key="'tmob-' + item.to"
        :to="item.to"
        class="flex min-h-[48px] flex-col items-center justify-center gap-0.5 rounded-xl px-1 text-[10px] font-bold transition"
        :class="isActive(item.to) ? 'bg-[#0B2A5B] text-white shadow-xs' : 'text-slate-500 hover:bg-slate-100'"
      >
        <span class="material-symbols-outlined text-[20px]" :class="isActive(item.to) ? 'text-amber-300' : ''">{{ item.icon }}</span>
        <span class="truncate">{{ item.short }}</span>
      </RouterLink>
      <button
        type="button"
        class="flex min-h-[48px] flex-col items-center justify-center gap-0.5 rounded-xl px-1 text-[10px] font-bold text-[#0B2A5B] hover:bg-blue-50"
        @click="trainerDrawerOpen = true"
      >
        <span class="material-symbols-outlined text-[20px]">apps</span>
        <span>Menu</span>
      </button>
    </nav>

    <HotIssueModal />
  </div>

  <!-- ====================================================================== -->
  <!-- SHELL 3: ADMIN / MANAGEMENT / FINANCE / HR / DEVELOPER (OPERATIONAL)   -->
  <!-- ====================================================================== -->
  <div v-else data-shell="admin" class="min-h-screen bg-background text-on-surface">
    <div
      v-if="sidebarOpen"
      class="fixed inset-0 z-40 bg-[#0B2A5B]/40 backdrop-blur-sm lg:hidden"
      @click="sidebarOpen = false"
    ></div>

    <aside
      class="fixed left-0 top-0 z-50 flex h-full w-sidebar-width flex-col justify-between bg-[#0B2A5B] py-space-md shadow-[0_1px_8px_rgba(0,0,0,0.04)] transition-transform duration-300 lg:translate-x-0 no-scrollbar overflow-y-auto"
      :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    >
      <div class="flex flex-col">
        <div class="flex items-center gap-space-sm px-space-md pb-space-lg">
          <img :src="brand.logoUrl || defaultLogoMark" :alt="brand.brandName" class="h-9 w-9 shrink-0 rounded-lg bg-white object-contain p-0.5 shadow-xs" />
          <div class="flex flex-col">
            <span class="font-headline-sm text-headline-sm font-bold tracking-tight text-on-primary">{{ brand.brandName }}</span>
            <span class="font-label-sm text-label-sm uppercase tracking-wider text-[#ABC3FE]">Operasional</span>
          </div>
        </div>

        <div class="mb-space-xs px-space-md">
          <span class="font-label-sm text-label-sm uppercase tracking-wider text-[#ABC3FE]/70">Menu Utama</span>
        </div>

        <nav class="flex flex-col gap-space-2xs px-space-sm">
          <template v-for="item in navItems" :key="item.label">
            <RouterLink
              v-if="!item.children"
              :to="item.to"
              :class="[itemBase, isActive(item.to) ? itemActive : itemIdle]"
              @click="sidebarOpen = false"
            >
              <span class="material-symbols-outlined text-[20px]">{{ item.icon }}</span>
              <span>{{ item.label }}</span>
            </RouterLink>

            <div v-else class="flex flex-col">
              <div class="flex items-center rounded-xl transition-all" :class="groupRowClass(item)">
                <RouterLink
                  v-if="item.to"
                  :to="item.to"
                  class="flex flex-1 items-center gap-space-sm px-space-md py-space-sm font-label-lg text-label-lg"
                  @click="onGroupLink(item)"
                >
                  <span class="material-symbols-outlined text-[20px]">{{ item.icon }}</span>
                  <span class="text-left">{{ item.label }}</span>
                </RouterLink>
                <button
                  v-else
                  type="button"
                  class="flex flex-1 items-center gap-space-sm px-space-md py-space-sm text-left font-label-lg text-label-lg"
                  @click="toggleGroup(item)"
                >
                  <span class="material-symbols-outlined text-[20px]">{{ item.icon }}</span>
                  <span>{{ item.label }}</span>
                </button>
                <button
                  type="button"
                  class="px-space-sm py-space-sm opacity-80 hover:opacity-100"
                  :aria-label="isOpen(item) ? 'Tutup grup ' + item.label : 'Buka grup ' + item.label"
                  :aria-expanded="isOpen(item)"
                  @click="toggleGroup(item)"
                >
                  <span
                    class="material-symbols-outlined text-[20px] transition-transform duration-200"
                    :class="isOpen(item) ? 'rotate-180' : ''"
                    >expand_more</span
                  >
                </button>
              </div>

              <div v-show="isOpen(item)" class="ml-[30px] mt-0.5 flex flex-col gap-0.5 border-l border-white/15 pl-2">
                <RouterLink
                  v-for="child in item.children"
                  :key="child.to"
                  :to="child.to"
                  :class="[childBase, isActive(child.to) ? itemActive : itemIdle]"
                  @click="sidebarOpen = false"
                >
                  <span class="material-symbols-outlined text-[18px]">{{ child.icon }}</span>
                  <span>{{ child.label }}</span>
                </RouterLink>
              </div>
            </div>
          </template>
        </nav>
      </div>

      <div class="border-t border-white/10 px-space-sm pt-space-md">
        <button
          class="flex w-full items-center gap-space-sm rounded-xl px-space-md py-space-sm font-label-lg text-label-lg text-[#FEE2E2] transition-all hover:bg-error/20 hover:text-white"
          @click="handleLogout"
        >
          <span class="material-symbols-outlined text-[20px]">logout</span>
          <span>Keluar</span>
        </button>
      </div>
    </aside>

    <div class="lg:pl-sidebar-width">
      <header
        class="fixed left-0 right-0 top-0 z-40 flex h-topbar-height items-center justify-between bg-surface-container-lowest/90 px-space-md backdrop-blur-xl shadow-[0_1px_8px_rgba(0,0,0,0.04)] sm:px-space-xl lg:left-sidebar-width"
      >
        <div class="flex items-center gap-space-sm">
          <button
            class="rounded-lg p-2 text-on-surface-variant hover:bg-surface-container-low lg:hidden"
            aria-label="Buka menu"
            @click="sidebarOpen = true"
          >
            <span class="material-symbols-outlined text-[22px]">menu</span>
          </button>
          <div class="relative hidden w-72 sm:block">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-[18px] text-outline">search</span>
            <input
              type="text"
              placeholder="Cari data sekolah, trainer..."
              class="w-full rounded-lg bg-surface-container-low py-1.5 pl-9 pr-space-md font-body-sm text-body-sm text-on-surface placeholder:text-outline focus:outline-none focus:ring-2 focus:ring-primary"
            />
          </div>
        </div>

        <div class="flex items-center gap-space-lg">
          <RouterLink
            v-if="hasParentAndStaff"
            to="/portal"
            class="hidden min-h-[36px] items-center gap-1 rounded-full border border-amber-300 bg-amber-50 px-3 text-xs font-bold text-amber-950 hover:bg-amber-100 sm:inline-flex"
          >
            <span class="material-symbols-outlined text-[16px]">family_restroom</span>
            <span>Portal Orang Tua</span>
          </RouterLink>
          <NotificationBell />
          <RouterLink
            to="/profil"
            title="Pengaturan Profil & Password"
            class="flex min-h-[44px] items-center gap-space-sm rounded-xl px-2 py-1 transition-colors hover:bg-surface-container-low"
          >
            <div class="hidden flex-col items-end sm:flex">
              <span class="font-label-lg text-label-lg leading-tight text-on-surface">{{ userName }}</span>
              <span class="mt-0.5 inline-flex items-center rounded-full px-2 py-0.5 font-label-sm text-label-sm font-semibold tracking-wide" :class="roleBadge.cls">{{ roleBadge.text }}</span>
            </div>
            <div class="flex h-9 w-9 items-center justify-center rounded-full bg-secondary-container font-bold text-[13px] text-on-secondary-container ring-2 ring-secondary-container">
              {{ initials }}
            </div>
          </RouterLink>
        </div>
      </header>

      <main class="min-h-screen w-full bg-background px-gutter-mobile pt-topbar-height sm:px-gutter-desktop">
        <RouterView />
      </main>
    </div>

    <HotIssueModal />
  </div>
</template>
