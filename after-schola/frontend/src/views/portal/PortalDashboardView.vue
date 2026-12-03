<script setup>
// Beranda Orang Tua (ORT-02, ORT-03 + Warm Academy UX Redesign):
// Ringkasan cepat, kotak "Perlu Perhatian Anda", kartu anak interaktif dengan progres kuota sesi,
// panel akses Portal Belajar Anak (Kode + PIN 6 angka), serta form Trial & Daftar Langsung.
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import api from '@/lib/api'
import { downloadTrialIcs, trialGoogleCalendarUrl } from '@/lib/calendarIcs'
import { toast } from '@/lib/feedback'
import { formatRupiah, formatStamp } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import JourneyStepper from './JourneyStepper.vue'
import SchoolCombobox from '@/components/SchoolCombobox.vue'
import GradeSelect from '@/components/GradeSelect.vue'
import PhoneInput from '@/components/PhoneInput.vue'
import { ACTION_LABELS, actionTo, errMsg, inputCls, labelCls, toneOf } from './portalCommon'

const auth = useAuthStore()
const router = useRouter()

const loading = ref(true)
const children = ref([])
const loadError = ref('')
const unread = ref(0)
const extras = ref({ students: [], quotas: [], makeup_credits: [] })

const adding = ref(false)
const saving = ref(false)
const formError = ref('')
const programs = ref([])
const slots = ref([])
const programId = ref('')
const form = reactive({ name: '', birth_date: '', education_level: 'sd', origin_class: '', origin_school: '', trial_slot_id: '', consent: false })

const directOpen = ref(false)
const directBusy = ref(false)
const directError = ref('')
const branches = ref([])
const directForm = reactive({ student_name: '', birth_date: '', education_level: 'sd', origin_class: '', origin_school: '', program_id: '', branch_id: '', emergency_contact_name: '', emergency_contact_phone: '', device_readiness: 'laptop_sendiri', consent: false })
const pinDraft = reactive({})

const AVATAR_PALETTES = [
  'bg-[#0B2A5B] text-amber-300',
  'bg-blue-700 text-white',
  'bg-emerald-700 text-white',
  'bg-amber-500 text-[#0B2A5B]',
  'bg-indigo-700 text-white',
]

const greeting = computed(() => {
  const h = new Date().getHours()
  if (h < 11) return 'Selamat pagi'
  if (h < 15) return 'Selamat siang'
  if (h < 18) return 'Selamat sore'
  return 'Selamat malam'
})

function matchesLevel(prog, level) {
  if (!level) return true
  const pj = String(prog?.jenjang || '').toLowerCase()
  if (!pj || pj.includes('semua') || pj.includes('all')) return true
  if (level === 'sd') return /\bsd\b|\bmi\b/.test(pj)
  if (level === 'smp') return /\bsmp\b|\bmts\b/.test(pj)
  if (level === 'sma') return /\bsma\b|\bsmk\b/.test(pj)
  return false
}
const filteredTrialPrograms = computed(() => programs.value.filter((p) => matchesLevel(p, form.education_level)))
const filteredDirectPrograms = computed(() => programs.value.filter((p) => matchesLevel(p, directForm.education_level)))
const activeChildrenCount = computed(() => children.value.filter((c) => c.stage === 'aktif').length)
const pendingActions = computed(() => children.value.filter((c) => !!c.next_action))
const renewalNeededCount = computed(() => (extras.value.quotas || []).filter((q) => q.needs_renewal).length)

function quotaForChild(child) {
  const norm = String(child?.name || '').trim().toLowerCase()
  const prog = String(child?.program?.name || '').trim().toLowerCase()
  return (extras.value.quotas || []).find(
    (q) => String(q.student_name || '').trim().toLowerCase() === norm && (!prog || String(q.program_name || '').trim().toLowerCase() === prog),
  ) || (extras.value.quotas || []).find((q) => String(q.student_name || '').trim().toLowerCase() === norm) || null
}

function avatarTone(idx) {
  return AVATAR_PALETTES[idx % AVATAR_PALETTES.length]
}

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await api.get('/parent/children')
    children.value = data.data
    api.get('/notifications').then((res) => (unread.value = res.data.unread_count)).catch(() => {})
    api.get('/parent/learning-extras').then((res) => (extras.value = res.data.data || { students: [], quotas: [], makeup_credits: [] })).catch(() => {})
  } catch (err) {
    loadError.value = errMsg(err, 'Gagal memuat data anak.')
  } finally {
    loading.value = false
  }
}

async function ensureProgramsLoaded() {
  if (programs.value.length) return
  try {
    const { data } = await api.get('/public/programs')
    const list = data?.data ?? data
    if (Array.isArray(list) && list.length) {
      programs.value = list
      return
    }
  } catch { /* fallback below */ }
  try {
    const { data } = await api.get('/public/portal-summary')
    programs.value = data?.data?.programs || []
    if (!branches.value.length) branches.value = data?.data?.branches || []
  } catch {
    formError.value = 'Daftar program gagal dimuat.'
  }
}

async function openForm() {
  adding.value = true
  directOpen.value = false
  formError.value = ''
  await ensureProgramsLoaded()
}

async function loadSlots() {
  form.trial_slot_id = ''
  slots.value = []
  if (!programId.value) return
  try {
    const { data } = await api.get('/public/trial-slots', { params: { program_id: programId.value } })
    slots.value = data.data ?? []
  } catch {
    slots.value = []
  }
}

async function addChild() {
  saving.value = true
  formError.value = ''
  try {
    await api.post('/parent/children', { ...form, birth_date: form.birth_date || undefined, origin_class: form.origin_class || undefined })
    Object.assign(form, { name: '', birth_date: '', education_level: 'sd', origin_class: '', origin_school: '', trial_slot_id: '', consent: false })
    programId.value = ''
    slots.value = []
    adding.value = false
    toast.success('Pendaftaran trial berhasil! Jadwal anak sudah tampil di beranda.')
    await load()
  } catch (err) {
    formError.value = errMsg(err, 'Gagal menambah anak.')
  } finally {
    saving.value = false
  }
}

function childInitials(name) {
  return (name || 'A')
    .split(' ')
    .slice(0, 2)
    .map((w) => w.charAt(0).toUpperCase())
    .join('')
}

function saveTrialToCalendar(child) {
  downloadTrialIcs({
    id: child.id,
    childName: child.name,
    programName: child.program?.name,
    branchName: child.branch?.name,
    trainerName: child.trial_trainer?.name,
    startsAt: child.trial_starts_at,
  })
}

function trialGcalLink(child) {
  return trialGoogleCalendarUrl({
    childName: child.name,
    programName: child.program?.name,
    branchName: child.branch?.name,
    trainerName: child.trial_trainer?.name,
    startsAt: child.trial_starts_at,
  })
}

async function openDirectForm() {
  directOpen.value = true
  adding.value = false
  directError.value = ''
  try {
    const { data } = await api.get('/public/portal-summary')
    if (!programs.value.length) programs.value = data.data?.programs || []
    branches.value = data.data?.branches || []
    if (branches.value.length && !directForm.branch_id) directForm.branch_id = branches.value[0].id
  } catch { /* ignore */ }
}

async function submitDirectEnrollment() {
  directBusy.value = true
  directError.value = ''
  try {
    await api.post('/parent/direct-enrollments', {
      ...directForm,
      birth_date: directForm.birth_date || undefined,
      origin_class: directForm.origin_class || undefined,
      emergency_contact_name: directForm.emergency_contact_name.trim() || undefined,
      emergency_contact_phone: directForm.emergency_contact_phone || undefined,
      program_id: Number(directForm.program_id),
      branch_id: Number(directForm.branch_id),
    })
    directOpen.value = false
    toast.success('Pendaftaran langsung berhasil! Silakan selesaikan pembayaran instan via QRIS/VA.')
    router.push('/portal/tagihan')
  } catch (err) {
    directError.value = errMsg(err, 'Gagal memproses pendaftaran langsung.')
  } finally {
    directBusy.value = false
  }
}

async function saveStudentPin(s) {
  const pin = String(pinDraft[s.id] || '').trim()
  if (!/^[0-9]{6}$/.test(pin)) {
    toast.error('Masukkan tepat 6 angka untuk PIN anak.')
    return
  }
  try {
    await api.put('/parent/students/' + s.id + '/portal-pin', { pin_enabled: true, pin })
    pinDraft[s.id] = ''
    toast.success('Portal Siswa aktif! Anak dapat login di /masuk-siswa dengan kode ' + s.student_code)
    await load()
  } catch (err) {
    toast.error(errMsg(err, 'Gagal mengatur PIN portal siswa.'))
  }
}

async function disableStudentPin(s) {
  try {
    await api.put('/parent/students/' + s.id + '/portal-pin', { pin_enabled: false })
    toast.success('Akses Portal Siswa untuk ' + s.name + ' dinonaktifkan.')
    await load()
  } catch (err) {
    toast.error(errMsg(err, 'Gagal menonaktifkan PIN portal siswa.'))
  }
}

async function copyStudentCode(code) {
  if (!code || typeof navigator === 'undefined' || !navigator.clipboard) return
  try {
    await navigator.clipboard.writeText(code)
    toast.success('Kode siswa ' + code + ' disalin!')
  } catch {
    toast.error('Gagal menyalin kode otomatis.')
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <!-- Warm Personalized Hero Header -->
    <section class="relative mt-space-md overflow-hidden rounded-[2rem] bg-gradient-to-br from-[#071D42] via-[#0B2A5B] to-[#1D4ED8] p-6 text-white shadow-lg sm:p-8">
      <div class="pointer-events-none absolute -right-12 -top-12 h-48 w-48 rounded-full bg-amber-400/20 blur-2xl"></div>
      <div class="relative z-10 flex flex-wrap items-center justify-between gap-4">
        <div>
          <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-amber-300">
            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">family_restroom</span>
            <span>Portal Orang Tua</span>
          </span>
          <h1 class="mt-2 font-headline-xl text-2xl font-extrabold tracking-tight sm:text-3xl">
            {{ greeting }} — Halo, {{ auth.user?.name }}
          </h1>
          <p class="mt-1 max-w-xl text-xs text-blue-100 sm:text-sm">
            Pantau jadwal belajar, sisa pertemuan, raport kompetensi, dan tagihan anak Anda dengan nyaman dari satu tempat.
          </p>
        </div>

        <div class="flex flex-wrap gap-2">
          <RouterLink
            to="/portal/jadwal"
            class="inline-flex min-h-[42px] items-center gap-1.5 rounded-full bg-white/15 px-4 text-xs font-bold text-white backdrop-blur-xs transition hover:bg-white/25"
          >
            <span class="material-symbols-outlined text-[17px]" aria-hidden="true">calendar_month</span>
            <span>Jadwal Belajar</span>
          </RouterLink>
          <RouterLink
            to="/portal/tagihan"
            class="inline-flex min-h-[42px] items-center gap-1.5 rounded-full bg-[#F8B21B] px-4 text-xs font-extrabold text-[#0B2A5B] shadow-sm transition hover:brightness-95"
          >
            <span class="material-symbols-outlined text-[17px]" aria-hidden="true">receipt_long</span>
            <span>Tagihan &amp; Promo</span>
          </RouterLink>
        </div>
      </div>

      <!-- Quick Summary Pills -->
      <div v-if="!loading && !loadError" class="relative z-10 mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
        <div class="rounded-2xl bg-white/10 p-3 backdrop-blur-xs">
          <span class="text-[11px] font-semibold text-blue-200">Anak Terdaftar</span>
          <p class="mt-0.5 text-xl font-extrabold text-white">{{ children.length }} <span class="text-xs font-normal text-blue-200">({{ activeChildrenCount }} aktif)</span></p>
        </div>
        <div class="rounded-2xl bg-white/10 p-3 backdrop-blur-xs">
          <span class="text-[11px] font-semibold text-blue-200">Perlu Tindakan</span>
          <p class="mt-0.5 text-xl font-extrabold" :class="pendingActions.length ? 'text-amber-300' : 'text-emerald-300'">{{ pendingActions.length }}</p>
        </div>
        <div class="rounded-2xl bg-white/10 p-3 backdrop-blur-xs">
          <span class="text-[11px] font-semibold text-blue-200">Kredit Make-Up</span>
          <p class="mt-0.5 text-xl font-extrabold text-emerald-300">{{ extras.makeup_credits.length }} <span class="text-xs font-normal text-blue-200">sesi</span></p>
        </div>
        <RouterLink to="/portal/notifikasi" class="rounded-2xl bg-white/10 p-3 backdrop-blur-xs transition hover:bg-white/20">
          <span class="text-[11px] font-semibold text-blue-200">Notifikasi Baru</span>
          <p class="mt-0.5 text-xl font-extrabold" :class="unread ? 'text-amber-300' : 'text-white'">{{ unread }}</p>
        </RouterLink>
      </div>
    </section>

    <p v-if="loadError" class="rounded-2xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ loadError }}</p>
    <div v-else-if="loading" class="grid gap-3">
      <div class="h-32 animate-pulse rounded-3xl bg-surface-container"></div>
      <div class="h-32 animate-pulse rounded-3xl bg-surface-container"></div>
    </div>

    <template v-else>
      <!-- Action-First Notification & Attention Strip -->
      <RouterLink
        v-if="unread"
        to="/portal/notifikasi"
        class="flex min-h-[48px] items-center justify-between gap-space-sm rounded-2xl border border-amber-300 bg-amber-50 px-space-md py-space-sm text-sm text-amber-950 shadow-2xs transition hover:bg-amber-100/70"
      >
        <div class="flex items-center gap-2.5">
          <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-400 text-[#0B2A5B]">
            <span class="material-symbols-outlined text-[20px]" aria-hidden="true">notifications_active</span>
          </span>
          <span>Anda punya <b>{{ unread }}</b> notifikasi baru — ketuk untuk melihat pembaruan anak Anda.</span>
        </div>
        <span class="material-symbols-outlined text-[18px] text-amber-800" aria-hidden="true">chevron_right</span>
      </RouterLink>

      <!-- Perlu Perhatian Anda Spotlight -->
      <section
        v-if="pendingActions.length || renewalNeededCount > 0"
        class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-blue-200 bg-blue-50/70 px-5 py-4"
      >
        <div class="flex items-center gap-3">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#1D4ED8] text-white">
            <span class="material-symbols-outlined text-[20px]" aria-hidden="true">tips_and_updates</span>
          </span>
          <div class="text-xs sm:text-sm">
            <b class="block text-[#0B2A5B]">Langkah Selanjutnya Siap Dikerjakan</b>
            <p class="text-slate-600">
              <template v-if="pendingActions.length">Ada {{ pendingActions.length }} tahap pendaftaran/pembayaran anak yang menunggu konfirmasi Anda.</template>
              <template v-if="renewalNeededCount"> Sisa kuota pertemuan untuk {{ renewalNeededCount }} kelas hampir habis.</template>
            </p>
          </div>
        </div>
        <RouterLink
          v-if="pendingActions[0]"
          :to="actionTo(pendingActions[0])"
          class="inline-flex min-h-[42px] items-center gap-1.5 rounded-full bg-[#0B2A5B] px-5 text-xs font-extrabold text-white shadow-xs hover:bg-[#1D4ED8]"
        >
          <span>{{ pendingActions[0].name }}: {{ ACTION_LABELS[pendingActions[0].next_action] }}</span>
          <span class="material-symbols-outlined text-[16px]" aria-hidden="true">arrow_forward</span>
        </RouterLink>
      </section>

      <!-- Daftar Anak (Warm Interactive Cards) -->
      <div v-if="!children.length" class="flex flex-col items-center gap-3 rounded-3xl border border-dashed border-stone-300 bg-white px-space-lg py-space-2xl text-center shadow-2xs">
        <span class="text-4xl">🎒</span>
        <p class="max-w-md font-body-md text-stone-600">
          Belum ada anak terdaftar. Tambahkan anak untuk mengikuti kelas trial atau langsung daftar program unggulan.
        </p>
      </div>

      <div v-else class="grid gap-4">
        <article
          v-for="(child, idx) in children"
          :key="child.id"
          class="as-card-lift flex flex-col gap-space-md rounded-3xl border border-stone-200 bg-white p-5 shadow-xs sm:p-6"
        >
          <div class="flex flex-wrap items-start justify-between gap-space-sm">
            <div class="flex items-center gap-3.5">
              <div class="flex h-13 w-13 shrink-0 items-center justify-center rounded-2xl text-base font-extrabold shadow-xs" :class="avatarTone(idx)">
                {{ childInitials(child.name) }}
              </div>
              <div class="flex flex-col">
                <RouterLink :to="'/portal/anak/' + child.id" class="text-lg font-extrabold text-[#0B2A5B] hover:text-blue-700 hover:underline">
                  {{ child.name }}
                </RouterLink>
                <span class="text-xs font-medium text-stone-500">
                  {{ child.program?.name }} • {{ child.branch?.name }} • {{ child.education_level?.toUpperCase() }}
                </span>
              </div>
            </div>
            <span :class="['rounded-full px-3.5 py-1 text-xs font-bold', toneOf(child.stage)]">{{ child.stage_label }}</span>
          </div>

          <!-- Visual Session Quota Dots (when child is enrolled) -->
          <div
            v-if="quotaForChild(child)"
            class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-stone-100 bg-[#FAF8F4] px-4 py-3 text-xs"
          >
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-bold text-[#0B2A5B]">Progres Paket Sesi:</span>
              <div v-if="quotaForChild(child).sessions_quota" class="flex items-center gap-1">
                <span
                  v-for="dot in Math.min(12, quotaForChild(child).sessions_quota)"
                  :key="dot"
                  class="h-2.5 w-2.5 rounded-full transition"
                  :class="dot <= quotaForChild(child).sessions_used ? 'bg-[#0B2A5B]' : 'border border-stone-300 bg-white'"
                ></span>
              </div>
              <span class="font-mono font-bold text-blue-800">
                {{ quotaForChild(child).sessions_used }}/{{ quotaForChild(child).sessions_quota ?? '∞' }} sesi
              </span>
            </div>
            <span v-if="quotaForChild(child).needs_renewal" class="rounded-full bg-amber-100 px-2.5 py-0.5 font-bold text-amber-900">
              Sisa {{ quotaForChild(child).sessions_remaining }} sesi — siap perpanjang
            </span>
          </div>

          <JourneyStepper :stage="child.stage" />

          <div
            v-if="child.stage === 'trial_terjadwal' && child.trial_starts_at"
            class="flex flex-wrap items-center justify-between gap-space-xs rounded-2xl border px-4 py-3"
            :class="child.trial_missed ? 'border-amber-300 bg-amber-50' : 'border-blue-100 bg-blue-50/70'"
          >
            <div class="text-xs text-slate-800 sm:text-sm">
              <p>
                Jadwal trial: <b>{{ formatStamp(child.trial_starts_at) }}</b>
                <span v-if="child.trial_missed" class="ml-1.5 rounded-full bg-amber-200 px-2 py-0.5 text-[10px] font-extrabold text-amber-950">Terlewat</span>
              </p>
              <p v-if="child.trial_trainer?.name" class="mt-0.5 text-xs font-bold text-blue-800">Pengajar Trial: Kak {{ child.trial_trainer.name }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
              <a
                v-if="!child.trial_missed"
                :href="trialGcalLink(child)"
                target="_blank"
                rel="noopener"
                class="inline-flex min-h-[40px] items-center gap-1 rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white shadow-2xs hover:bg-emerald-700"
              >
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">calendar_add_on</span>
                <span>Google Calendar</span>
              </a>
              <button
                type="button"
                class="inline-flex min-h-[40px] items-center gap-1 rounded-xl bg-white px-3 py-1.5 text-xs font-bold text-primary shadow-2xs hover:bg-blue-100/60"
                @click="saveTrialToCalendar(child)"
              >
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">event_available</span>
                <span>Simpan ke Kalender</span>
              </button>
            </div>
          </div>

          <div class="flex flex-wrap items-center gap-2 pt-1">
            <RouterLink
              v-if="child.next_action"
              :to="actionTo(child)"
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-full bg-[#1D4ED8] px-5 py-2 text-xs font-extrabold text-white shadow-sm transition hover:bg-blue-700 active:scale-[0.99]"
            >
              <span>{{ ACTION_LABELS[child.next_action] }}</span>
              <span class="material-symbols-outlined text-[17px]" aria-hidden="true">arrow_forward</span>
            </RouterLink>
            <RouterLink
              v-if="child.stage === 'aktif'"
              to="/portal/jadwal"
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-full border border-stone-300 bg-white px-4 py-2 text-xs font-bold text-slate-800 transition hover:bg-stone-50"
            >
              <span class="material-symbols-outlined text-[17px] text-blue-700" aria-hidden="true">calendar_month</span>
              <span>Lihat jadwal</span>
            </RouterLink>
            <RouterLink
              v-if="child.stage === 'aktif'"
              to="/portal/materi"
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-full border border-stone-300 bg-white px-4 py-2 text-xs font-bold text-slate-800 transition hover:bg-stone-50"
            >
              <span class="material-symbols-outlined text-[17px] text-emerald-700" aria-hidden="true">menu_book</span>
              <span>Materi LMS</span>
            </RouterLink>
            <RouterLink
              v-if="child.stage === 'aktif'"
              :to="'/portal/anak/' + child.id + '/raport'"
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-full border border-amber-300 bg-amber-50 px-4 py-2 text-xs font-extrabold text-amber-950 transition hover:bg-amber-100"
            >
              <span class="material-symbols-outlined text-[17px] text-amber-700" aria-hidden="true">workspace_premium</span>
              <span>Lihat raport</span>
            </RouterLink>
            <RouterLink
              :to="'/portal/anak/' + child.id"
              class="inline-flex min-h-[44px] items-center rounded-full px-3.5 py-2 text-xs font-bold text-blue-700 hover:bg-blue-50"
            >
              Detail anak →
            </RouterLink>
          </div>
        </article>
      </div>

      <!-- Ringkasan Kuota Sesi, Make-Up Credit & Akses Portal Siswa -->
      <section
        v-if="extras.quotas.length || extras.makeup_credits.length || extras.students.length || children.length"
        class="flex flex-col gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-xs sm:p-6"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-700">Ruang Belajar Mandiri Anak</span>
            <h2 class="text-lg font-extrabold text-[#0B2A5B]">Kuota Sesi, Make-Up Class &amp; Portal Belajar Anak</h2>
          </div>
          <RouterLink to="/masuk-siswa" class="inline-flex min-h-[38px] items-center gap-1.5 rounded-full bg-amber-100 px-4 text-xs font-extrabold text-amber-950 hover:bg-amber-200">
            <span>🚀</span><span>Buka Portal Siswa (/masuk-siswa)</span>
          </RouterLink>
        </div>

        <div v-if="extras.quotas.length" class="grid gap-2.5 sm:grid-cols-2">
          <div v-for="q in extras.quotas" :key="q.enrollment_id" class="rounded-2xl border border-stone-100 bg-[#FAF8F4] p-3.5 text-xs">
            <div class="flex items-center justify-between gap-2">
              <b class="text-[#0B2A5B]">{{ q.student_name }} • {{ q.program_name }}</b>
              <span :class="q.needs_renewal ? 'rounded-full bg-amber-100 px-2.5 py-0.5 font-bold text-amber-900' : 'font-mono font-bold text-blue-700'">
                {{ q.sessions_used }}/{{ q.sessions_quota ?? '∞' }} sesi
              </span>
            </div>
            <p v-if="q.needs_renewal" class="mt-1 font-semibold text-amber-900">Sisa {{ q.sessions_remaining }} sesi — segera perpanjang di Detail Anak.</p>
          </div>
        </div>

        <div v-if="extras.makeup_credits.length" class="flex items-center gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-3.5 text-xs text-emerald-950">
          <span class="material-symbols-outlined text-[20px] text-emerald-700" aria-hidden="true">event_repeat</span>
          <span><b>Kredit Kelas Pengganti (Make-Up):</b> {{ extras.makeup_credits.length }} kredit tersedia/terjadwal.</span>
        </div>

        <p v-if="children.length > extras.students.length" class="rounded-xl border border-blue-100 bg-blue-50/70 px-3.5 py-2.5 text-xs text-blue-950">
          <b>Info Portal Siswa:</b> Kode Siswa &amp; PIN 6 angka hanya tampil untuk anak yang tagihannya sudah <b>LUNAS</b> dan telah ditempatkan di kelas aktif.
        </p>

        <div v-if="extras.students.length" class="flex flex-col gap-2.5 border-t border-stone-100 pt-3">
          <p class="text-xs text-stone-600">
            Aktifkan <b>PIN 6 angka</b> agar anak bisa login mandiri di <RouterLink to="/masuk-siswa" class="font-bold text-blue-700 underline">/masuk-siswa</RouterLink> (khusus jadwal, kelas online &amp; LMS — terisolasi dari tagihan):
          </p>
          <div
            v-for="s in extras.students"
            :key="s.id"
            class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-stone-200 bg-[#FAF8F4] px-4 py-3 text-xs"
          >
            <div class="flex flex-wrap items-center gap-2">
              <b class="text-sm text-[#0B2A5B]">{{ s.name }}</b>
              <button
                type="button"
                title="Klik untuk menyalin kode siswa"
                class="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-white px-2.5 py-1 font-mono font-bold text-blue-800 hover:bg-blue-50"
                @click="copyStudentCode(s.student_code)"
              >
                <span>{{ s.student_code }}</span>
                <span class="material-symbols-outlined text-[14px]" aria-hidden="true">content_copy</span>
              </button>
              <span v-if="s.pin_enabled" class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold text-emerald-800">PIN Aktif</span>
            </div>
            <div class="flex items-center gap-2">
              <input
                v-model="pinDraft[s.id]"
                type="password"
                inputmode="numeric"
                maxlength="6"
                placeholder="PIN 6 angka"
                class="min-h-[38px] w-32 rounded-xl border border-stone-300 bg-white px-3 text-center font-mono text-sm tracking-widest"
              />
              <button
                type="button"
                class="min-h-[38px] rounded-xl bg-[#0B2A5B] px-3.5 text-xs font-bold text-white hover:bg-[#1D4ED8]"
                @click="saveStudentPin(s)"
              >
                {{ s.pin_enabled ? 'Ganti PIN' : 'Aktifkan PIN' }}
              </button>
              <button
                v-if="s.pin_enabled"
                type="button"
                class="min-h-[38px] rounded-xl border border-red-200 bg-white px-3 text-xs font-bold text-red-700 hover:bg-red-50"
                @click="disableStudentPin(s)"
              >
                Nonaktifkan
              </button>
            </div>
          </div>
        </div>
      </section>

      <!-- Tambah Anak: Trial atau Daftar Program Langsung -->
      <div>
        <div v-if="!adding && !directOpen" class="flex flex-wrap gap-2.5">
          <button
            type="button"
            class="inline-flex min-h-[46px] items-center gap-1.5 rounded-full border-2 border-[#0B2A5B]/25 bg-white px-5 py-2.5 text-xs font-extrabold text-[#0B2A5B] shadow-2xs transition hover:border-[#0B2A5B] hover:bg-blue-50/40"
            @click="openForm"
          >
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">person_add</span>
            <span>+ Tambah anak untuk trial</span>
          </button>
          <button
            type="button"
            class="inline-flex min-h-[46px] items-center gap-1.5 rounded-full bg-[#0B2A5B] px-5 py-2.5 text-xs font-extrabold text-white shadow-sm transition hover:bg-[#1D4ED8]"
            @click="openDirectForm"
          >
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">bolt</span>
            <span>Daftar Program Langsung (Tanpa Trial)</span>
          </button>
        </div>

        <form v-if="directOpen" class="flex flex-col gap-space-sm rounded-3xl border border-blue-200 bg-white p-6 shadow-md" @submit.prevent="submitDirectEnrollment">
          <div class="flex items-start justify-between gap-2">
            <div>
              <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-[10px] font-extrabold uppercase text-blue-800">Jalur Cepat • Multi-Program</span>
              <h2 class="mt-1 text-lg font-extrabold text-[#0B2A5B]">Daftar Program Langsung &amp; Bayar Instan</h2>
              <p class="text-xs text-stone-500">Langsung menerbitkan tagihan siap bayar QRIS/VA tanpa menunggu trial. Mendukung 1 anak mengambil beberapa program sekaligus.</p>
            </div>
            <button type="button" class="rounded-full p-1.5 text-stone-400 hover:bg-stone-100" @click="directOpen = false"><span class="material-symbols-outlined">close</span></button>
          </div>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <input v-model="directForm.student_name" required placeholder="Nama Lengkap Anak" :class="inputCls" />
            <input v-model="directForm.birth_date" type="date" aria-label="Tanggal Lahir Anak" :class="inputCls" />
            <select v-model="directForm.education_level" :class="inputCls" @change="directForm.program_id = ''; directForm.origin_class = ''"><option value="sd">SD</option><option value="smp">SMP</option><option value="sma">SMA</option></select>
            <GradeSelect v-model="directForm.origin_class" :education-level="directForm.education_level" />
            <SchoolCombobox v-model="directForm.origin_school" :education-level="directForm.education_level" required />
            <select v-model="directForm.branch_id" required :class="inputCls"><option value="" disabled>Pilih Cabang</option><option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option></select>
            <select v-model="directForm.program_id" required :class="inputCls + ' sm:col-span-2'"><option value="" disabled>Pilih Program Khusus Jenjang {{ directForm.education_level.toUpperCase() }}</option><option v-for="p in filteredDirectPrograms" :key="p.id" :value="p.id">{{ p.name }} ({{ p.jenjang }}){{ p.price ? ' — ' + formatRupiah(p.price) : '' }}</option></select>
            <input v-model="directForm.emergency_contact_name" placeholder="Nama Kontak Darurat (Opsional)" :class="inputCls" />
            <PhoneInput v-model="directForm.emergency_contact_phone" placeholder="No. HP Kontak Darurat" />
          </div>
          <label class="flex items-start gap-2 text-xs text-stone-700"><input v-model="directForm.consent" type="checkbox" class="mt-0.5" /> Saya menyetujui ketentuan pendaftaran langsung After Schola.</label>
          <p v-if="directError" class="rounded-xl bg-error-container px-3 py-2 text-xs text-on-error-container">{{ directError }}</p>
          <div class="flex gap-2">
            <button type="submit" :disabled="directBusy" class="min-h-[44px] rounded-full bg-[#1D4ED8] px-6 text-xs font-extrabold text-white shadow disabled:opacity-60">
              {{ directBusy ? 'Memproses…' : 'Buat Tagihan & Bayar Sekarang' }}
            </button>
            <button type="button" class="min-h-[44px] rounded-full border border-stone-300 px-5 text-xs font-bold" @click="directOpen = false">Batal</button>
          </div>
        </form>

        <form v-else-if="adding" class="flex flex-col gap-space-sm rounded-3xl border border-stone-200 bg-white p-6 shadow-md" @submit.prevent="addChild">
          <div class="flex items-start justify-between gap-2">
            <div>
              <h2 class="text-lg font-extrabold text-[#0B2A5B]">Tambah anak untuk trial</h2>
              <p class="text-xs text-stone-500">Data Anda sebagai orang tua diambil dari akun, tidak perlu diisi ulang.</p>
            </div>
            <button type="button" class="rounded-full p-1.5 text-stone-400 hover:bg-stone-100" @click="adding = false"><span class="material-symbols-outlined">close</span></button>
          </div>

          <div class="grid gap-space-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-name">Nama anak</label>
              <input id="child-name" v-model="form.name" required :class="inputCls" />
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-birth">Tanggal lahir anak</label>
              <input id="child-birth" v-model="form.birth_date" type="date" :class="inputCls" />
            </div>
          </div>
          <div class="grid gap-space-sm sm:grid-cols-3">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-level">Jenjang</label>
              <select id="child-level" v-model="form.education_level" :class="inputCls" @change="programId = ''; slots = []; form.trial_slot_id = ''; form.origin_class = ''">
                <option value="sd">SD</option>
                <option value="smp">SMP</option>
                <option value="sma">SMA</option>
              </select>
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-class">Kelas</label>
              <GradeSelect id="child-class" v-model="form.origin_class" :education-level="form.education_level" />
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-school">Asal sekolah</label>
              <SchoolCombobox id="child-school" v-model="form.origin_school" :education-level="form.education_level" required />
            </div>
          </div>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-program">Program (Khusus {{ form.education_level.toUpperCase() }})</label>
              <select id="child-program" v-model="programId" required :class="inputCls" @change="loadSlots">
                <option value="" disabled>Pilih program</option>
                <option v-for="p in filteredTrialPrograms" :key="p.id" :value="p.id">{{ p.name }} ({{ p.jenjang }})</option>
              </select>
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-slot">Jadwal trial (+ Nama Pengajar)</label>
              <select id="child-slot" v-model="form.trial_slot_id" required :disabled="!slots.length" :class="inputCls">
                <option value="" disabled>{{ programId && !slots.length ? 'Belum ada jadwal tersedia' : 'Pilih jadwal' }}</option>
                <option v-for="s in slots" :key="s.id" :value="s.id">{{ s.branch.name }} • {{ formatStamp(s.starts_at) }}{{ s.trainer?.name ? ' • Kak ' + s.trainer.name : '' }} (sisa {{ s.remaining }})</option>
              </select>
            </div>
          </div>
          <label class="flex items-start gap-space-xs text-xs text-stone-700">
            <input v-model="form.consent" type="checkbox" class="mt-0.5" />
            <span>Saya menyetujui penggunaan data pribadi anak untuk keperluan pendaftaran dan pembelajaran.</span>
          </label>

          <p v-if="formError" class="rounded-xl bg-error-container px-space-sm py-2 text-xs text-on-error-container">{{ formError }}</p>
          <div class="flex gap-2">
            <button type="submit" :disabled="saving" class="min-h-[44px] rounded-full bg-[#1D4ED8] px-6 text-xs font-extrabold text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-60">
              {{ saving ? 'Menyimpan…' : 'Daftarkan trial' }}
            </button>
            <button type="button" class="min-h-[44px] rounded-full border border-stone-300 px-5 text-xs font-bold text-stone-700 hover:bg-stone-50" @click="adding = false">Batal</button>
          </div>
        </form>
      </div>
    </template>
  </div>
</template>
