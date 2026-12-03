<script setup>
// Guided 4-Step Free Trial Registration Wizard (/daftar-trial).
// Step 1: Student Profile | Step 2: Program & Trial Slot | Step 3: Parent Contact | Step 4: Review, UU PDP & Submit.
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import BrandLogo from '@/components/BrandLogo.vue'
import WizardStepper from '@/components/WizardStepper.vue'
import PhoneInput from '@/components/PhoneInput.vue'
import SchoolCombobox from '@/components/SchoolCombobox.vue'
import GradeSelect from '@/components/GradeSelect.vue'
import TurnstileWidget from '@/components/TurnstileWidget.vue'
import GoogleSignInButton from '@/components/GoogleSignInButton.vue'
import api, { STORAGE_TOKEN_KEY } from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { downloadTrialIcs, trialGoogleCalendarUrl } from '@/lib/calendarIcs'
import { formatRupiah, formatStamp } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const auth = useAuthStore()

const STEPS = [
  { number: 1, title: 'Profil Siswa', subtitle: 'Jenjang & sekolah' },
  { number: 2, title: 'Program & Jadwal', subtitle: 'Pilih slot trial' },
  { number: 3, title: 'Kontak Orang Tua', subtitle: 'Email & WhatsApp' },
  { number: 4, title: 'Konfirmasi', subtitle: 'Ringkasan & UU PDP' },
]

const LEVELS = [
  { value: 'sd', label: 'SD', desc: 'Usia 6–12 tahun (Kelas 1–6)' },
  { value: 'smp', label: 'SMP', desc: 'Usia 12–15 tahun (Kelas 7–9)' },
  { value: 'sma', label: 'SMA / SMK', desc: 'Usia 15–18 tahun (Kelas 10–12)' },
]

const step = ref(1)
const loadingPrograms = ref(true)
const programs = ref([])
const slots = ref([])
const loadingSlots = ref(false)
const resendingSetup = ref(false)
const resendSetupMsg = ref('')

const saving = ref(false)
const result = ref(null)
const turnstileToken = ref('')
const turnstile = ref(null)
const stepError = ref('')
const formError = ref('')
const fieldErrors = ref({})

const form = reactive({
  name: '',
  birth_date: '',
  education_level: '',
  origin_class: '',
  origin_school: '',
  program_id: '',
  trial_slot_id: '',
  parent_name: '',
  parent_email: '',
  parent_phone: '',
  consent: false,
})

const hasLoggedInToken = computed(() => typeof localStorage !== 'undefined' && !!localStorage.getItem(STORAGE_TOKEN_KEY))
const isLoggedInParent = computed(() => hasLoggedInToken.value && auth.isParent && !!auth.user)
const isNonParentStaff = computed(() => hasLoggedInToken.value && !!auth.user && !auth.isParent)
const slotFullError = computed(() => Boolean(fieldErrors.value.trial_slot_id?.[0]))

// MF-07: Common email domain typo detector
const EMAIL_TYPO_MAP = {
  'gamil.com': 'gmail.com',
  'gmial.com': 'gmail.com',
  'gmal.com': 'gmail.com',
  'gmail.co': 'gmail.com',
  'yaho.com': 'yahoo.com',
  'yahoo.co': 'yahoo.co.id',
  'hotmial.com': 'hotmail.com',
  'outlok.com': 'outlook.com',
}
const emailTypoSuggestion = computed(() => {
  const raw = String(form.parent_email || '').trim().toLowerCase()
  const at = raw.indexOf('@')
  if (at <= 0) return ''
  const domain = raw.slice(at + 1)
  return EMAIL_TYPO_MAP[domain] ? raw.slice(0, at + 1) + EMAIL_TYPO_MAP[domain] : ''
})

async function resendSetupEmail() {
  const targetEmail = String(result.value?.parent_email || form.parent_email || '').trim().toLowerCase()
  if (!targetEmail || resendingSetup.value) return
  resendingSetup.value = true
  resendSetupMsg.value = ''
  try {
    const { data } = await api.post('/forgot-password', { email: targetEmail })
    resendSetupMsg.value = data?.message || 'Tautan atur kata sandi telah dikirim ulang ke ' + targetEmail + '.'
  } catch (err) {
    resendSetupMsg.value = apiErrorMessage(err, 'Gagal mengirim ulang email atur sandi.')
  } finally {
    resendingSetup.value = false
  }
}

function registerAnotherChild() {
  result.value = null
  form.name = ''
  form.birth_date = ''
  form.origin_class = ''
  form.trial_slot_id = ''
  formError.value = ''
  fieldErrors.value = {}
  resendSetupMsg.value = ''
  step.value = 1
}

const TRIAL_DRAFT_KEY = 'as_trial_wizard_draft_v1'

function saveDraftBeforeLogin() {
  try {
    sessionStorage.setItem(TRIAL_DRAFT_KEY, JSON.stringify({
      name: form.name,
      birth_date: form.birth_date,
      education_level: form.education_level,
      origin_class: form.origin_class,
      origin_school: form.origin_school,
      program_id: form.program_id,
      trial_slot_id: form.trial_slot_id,
    }))
  } catch {
    /* ignore storage errors */
  }
}

async function restoreDraftIfAny() {
  try {
    const raw = sessionStorage.getItem(TRIAL_DRAFT_KEY)
    if (!raw) return
    const saved = JSON.parse(raw)
    sessionStorage.removeItem(TRIAL_DRAFT_KEY)
    if (!saved || typeof saved !== 'object') return
    if (saved.name) form.name = saved.name
    if (saved.birth_date) form.birth_date = saved.birth_date
    if (saved.education_level) form.education_level = saved.education_level
    if (saved.origin_class) form.origin_class = saved.origin_class
    if (saved.origin_school) form.origin_school = saved.origin_school
    if (saved.program_id) {
      form.program_id = saved.program_id
      await loadSlots()
      if (saved.trial_slot_id && slots.value.some((s) => Number(s.id) === Number(saved.trial_slot_id))) {
        form.trial_slot_id = Number(saved.trial_slot_id)
      }
    }
    if (isLoggedInParent.value && form.name && form.origin_school && form.trial_slot_id) {
      step.value = 4
    }
  } catch {
    /* ignore corrupt draft */
  }
}

async function logoutStaffToTest() {
  await auth.logout()
}
const emailAlreadyRegistered = computed(() =>
  Boolean(fieldErrors.value.parent_email?.[0]?.toLowerCase().includes('sudah terdaftar')),
)

// M-34: Strict level filter — SD children only see SD programs (no fallback to SMP/SMA).
const filteredPrograms = computed(() => {
  if (!form.education_level) return []
  const lvl = form.education_level.toLowerCase()
  return programs.value.filter((p) => {
    const pj = String(p.jenjang || '').toLowerCase()
    if (!pj || pj.includes('semua') || pj.includes('all')) return true
    if (lvl === 'sd') return /\bsd\b|\bmi\b/.test(pj)
    if (lvl === 'smp') return /\bsmp\b|\bmts\b/.test(pj)
    if (lvl === 'sma') return /\bsma\b|\bsmk\b/.test(pj)
    return false
  })
})

const calculatedAgeLabel = computed(() => {
  if (!form.birth_date) return ''
  const dob = new Date(form.birth_date + 'T00:00:00')
  if (Number.isNaN(dob.getTime())) return ''
  const now = new Date()
  let years = now.getFullYear() - dob.getFullYear()
  const mDiff = now.getMonth() - dob.getMonth()
  if (mDiff < 0 || (mDiff === 0 && now.getDate() < dob.getDate())) years -= 1
  return years > 0 && years < 30 ? years + ' tahun' : ''
})

const googleCalHref = computed(() => {
  if (!result.value?.trial_slot?.starts_at) return ''
  return trialGoogleCalendarUrl({
    childName: result.value.name || form.name,
    programName: result.value.trial_slot.program,
    branchName: result.value.trial_slot.branch,
    trainerName: result.value.trial_slot.trainer,
    startsAt: result.value.trial_slot.starts_at,
  })
})

const selectedProgram = computed(() => programs.value.find((p) => Number(p.id) === Number(form.program_id)) || null)
const selectedSlot = computed(() => slots.value.find((s) => Number(s.id) === Number(form.trial_slot_id)) || null)

function seatTone(remaining) {
  if (remaining <= 2) return 'bg-red-100 text-red-700'
  if (remaining <= 5) return 'bg-amber-100 text-amber-800'
  return 'bg-emerald-100 text-emerald-800'
}

async function hydrateParentIfLoggedIn() {
  if (!hasLoggedInToken.value) return
  try {
    if (!auth.user) await auth.fetchMe()
    if (auth.isParent && auth.user) {
      form.parent_name = auth.user.name || ''
      form.parent_email = auth.user.email || ''
      form.parent_phone = auth.user.phone || ''
    }
  } catch {
    /* keep guest mode */
  }
}

async function loadPrograms() {
  loadingPrograms.value = true
  formError.value = ''
  try {
    const { data } = await api.get('/public/programs')
    programs.value = data.data ?? data
    const wanted = Number(route.query.program)
    if (wanted && programs.value.some((p) => Number(p.id) === wanted)) {
      form.program_id = wanted
      const found = programs.value.find((p) => Number(p.id) === wanted)
      if (!form.education_level && found?.jenjang) {
        const j = String(found.jenjang).toLowerCase()
        if (j.includes('sd')) form.education_level = 'sd'
        else if (j.includes('smp')) form.education_level = 'smp'
        else if (j.includes('sma')) form.education_level = 'sma'
      }
      await loadSlots()
    }
  } catch (err) {
    programs.value = []
    formError.value = apiErrorMessage(err, 'Daftar program gagal dimuat. Muat ulang halaman ini.')
  } finally {
    loadingPrograms.value = false
  }
}

async function loadSlots() {
  const wantedSlot = Number(route.query.slot)
  form.trial_slot_id = ''
  slots.value = []
  if (!form.program_id) return
  loadingSlots.value = true
  try {
    const { data } = await api.get('/public/trial-slots', { params: { program_id: form.program_id } })
    slots.value = data.data ?? []
    if (wantedSlot && slots.value.some((s) => Number(s.id) === wantedSlot)) {
      form.trial_slot_id = wantedSlot
    }
  } catch (err) {
    slots.value = []
    formError.value = apiErrorMessage(err, 'Jadwal trial gagal dimuat. Coba pilih ulang program.')
  } finally {
    loadingSlots.value = false
  }
}

function chooseProgram(programId) {
  form.program_id = programId
  stepError.value = ''
  loadSlots()
}

function validateStep(targetStep) {
  stepError.value = ''
  if (targetStep === 1) {
    if (!form.education_level) { stepError.value = 'Pilih jenjang pendidikan anak terlebih dahulu.'; return false }
    if (!form.name.trim()) { stepError.value = 'Isi nama lengkap calon siswa terlebih dahulu.'; return false }
    if (!form.origin_school.trim()) { stepError.value = 'Pilih atau ketik asal sekolah calon siswa.'; return false }
  }
  if (targetStep === 2) {
    if (!form.program_id) { stepError.value = 'Pilih program belajar yang ingin dicoba.'; return false }
    if (!form.trial_slot_id) { stepError.value = 'Pilih salah satu jadwal trial yang masih tersedia.'; return false }
  }
  if (targetStep === 3 && !isLoggedInParent.value) {
    if (!form.parent_name.trim()) { stepError.value = 'Isi nama lengkap Orang Tua/Wali.'; return false }
    if (!form.parent_email.trim() || !form.parent_email.includes('@')) { stepError.value = 'Isi alamat email aktif Orang Tua/Wali.'; return false }
    if (!form.parent_phone.trim() || form.parent_phone.replace(/\D+/g, '').length < 8) { stepError.value = 'Isi nomor WhatsApp aktif yang valid.'; return false }
  }
  return true
}

function nextStep() {
  if (!validateStep(step.value)) return
  if (step.value < 4) step.value += 1
}

function prevStep() {
  stepError.value = ''
  if (step.value > 1) step.value -= 1
}

function goStep(target) {
  if (target >= 1 && target <= 4 && target <= step.value) {
    stepError.value = ''
    step.value = target
  }
}

function onGooglePrefill() {
  if (auth.user && auth.isParent) {
    form.parent_name = auth.user.name || form.parent_name
    form.parent_email = auth.user.email || form.parent_email
    form.parent_phone = auth.user.phone || form.parent_phone
    stepError.value = ''
  }
}

function saveTrialCalendar() {
  if (!result.value?.trial_slot?.starts_at) return
  downloadTrialIcs({
    id: result.value.id || Date.now(),
    childName: result.value.name || form.name,
    programName: result.value.trial_slot.program,
    branchName: result.value.trial_slot.branch,
    startsAt: result.value.trial_slot.starts_at,
  })
}

async function submit() {
  if (!form.consent) {
    formError.value = 'Centang persetujuan Kebijakan Privasi (UU PDP) terlebih dahulu.'
    return
  }
  saving.value = true
  formError.value = ''
  fieldErrors.value = {}
  try {
    if (isLoggedInParent.value) {
      const { data } = await api.post('/parent/children', {
        name: form.name.trim(),
        birth_date: form.birth_date || undefined,
        education_level: form.education_level,
        origin_class: form.origin_class || undefined,
        origin_school: form.origin_school.trim(),
        trial_slot_id: Number(form.trial_slot_id),
        consent: form.consent,
      })
      const child = data.data ?? data
      result.value = {
        id: child.id,
        name: child.name || form.name,
        parent_email: auth.user?.email,
        existing_account: true,
        trial_slot: {
          program: selectedProgram.value?.name || child.program?.name,
          branch: selectedSlot.value?.branch?.name || child.branch?.name,
          trainer: selectedSlot.value?.trainer?.name || child.trial_trainer?.name || null,
          starts_at: selectedSlot.value?.starts_at || child.trial_starts_at,
        },
      }
      return
    }

    const { data } = await api.post('/public/trial-registrations', {
      parent_name: form.parent_name.trim(),
      parent_email: form.parent_email.trim(),
      parent_phone: form.parent_phone,
      name: form.name.trim(),
      birth_date: form.birth_date || undefined,
      education_level: form.education_level,
      origin_class: form.origin_class || undefined,
      origin_school: form.origin_school.trim(),
      trial_slot_id: Number(form.trial_slot_id),
      consent: form.consent,
      cf_turnstile_response: turnstileToken.value || undefined,
    })
    result.value = data.data ?? data
  } catch (err) {
    turnstile.value?.reset()
    const res = err?.response
    if (res?.status === 422) {
      fieldErrors.value = res.data?.errors ?? {}
      formError.value = apiErrorMessage(err, 'Periksa lagi data yang diisi.')
      if (fieldErrors.value.trial_slot_id) loadSlots()
    } else {
      formError.value = apiErrorMessage(err, 'Gagal mengirim pendaftaran. Coba lagi.')
    }
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await Promise.all([loadPrograms(), hydrateParentIfLoggedIn()])
  await restoreDraftIfAny()
})

const inputCls =
  'min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:bg-slate-50'
const labelCls = 'font-label-md text-xs font-semibold uppercase tracking-wider text-slate-700'
</script>

<template>
  <div class="flex min-h-screen w-full flex-col bg-[#FAF8F4]">
    <!-- Top Header -->
    <header class="border-b border-stone-200 bg-white">
      <div class="mx-auto flex w-full max-w-5xl items-center justify-between gap-3 px-4 py-3.5 sm:px-8">
        <RouterLink to="/" class="flex items-center gap-2.5">
          <BrandLogo />
          <span class="text-[15px] font-bold tracking-tight text-[#0B2A5B]">AFTER SCHOLA</span>
        </RouterLink>
        <div class="flex items-center gap-2">
          <RouterLink
            to="/daftar-program"
            class="hidden min-h-[40px] items-center rounded-full border border-blue-200 bg-blue-50 px-3.5 text-xs font-bold text-blue-800 hover:bg-blue-100 sm:inline-flex"
          >
            Daftar Program Langsung →
          </RouterLink>
          <RouterLink
            to="/"
            class="inline-flex min-h-[42px] items-center gap-1.5 rounded-full border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50 sm:text-sm"
          >
            <span aria-hidden="true">←</span>
            <span>Kembali ke Beranda</span>
          </RouterLink>
        </div>
      </div>
    </header>

    <main class="mx-auto flex w-full max-w-2xl flex-1 flex-col px-4 py-8 pb-16 sm:px-6">
      <!-- Success Screen -->
      <div v-if="result" class="flex flex-col items-center gap-4 rounded-3xl border border-emerald-200 bg-white p-8 text-center shadow-md">
        <div class="flex h-16 w-16 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700">
          <span class="material-symbols-outlined text-[34px]">check_circle</span>
        </div>
        <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-800">Kursi Trial Terkunci</span>
        <h1 class="text-2xl font-extrabold text-[#0B2A5B]">Pendaftaran Trial Berhasil!</h1>
        <div v-if="result.trial_slot" class="w-full max-w-md rounded-2xl border border-blue-100 bg-blue-50/70 p-4 text-sm text-slate-800">
          <p class="font-extrabold text-[#0B2A5B]">{{ result.name }} • {{ result.trial_slot.program }}</p>
          <p class="mt-1 text-xs text-slate-600">{{ result.trial_slot.branch }} • {{ formatStamp(result.trial_slot.starts_at) }}</p>
          <p v-if="result.trial_slot.trainer || selectedSlot?.trainer?.name" class="mt-1 text-xs font-bold text-blue-800">
            Pengajar Trial: Kak {{ result.trial_slot.trainer || selectedSlot?.trainer?.name }}
          </p>
        </div>
        <p v-if="result.existing_account" class="max-w-md text-sm text-slate-600">
          Jadwal trial <b>{{ result.name }}</b> sudah ditambahkan langsung ke akun Portal Orang Tua Anda.
        </p>
        <p v-else class="max-w-md text-sm text-slate-600">
          Kami telah mengirim konfirmasi &amp; tautan <b>Atur Password</b> ke <b>{{ result.parent_email }}</b> serta pengingat ke WhatsApp Anda.
        </p>
        <div class="flex w-full flex-wrap items-center justify-center gap-2.5 pt-2">
          <a
            v-if="googleCalHref"
            :href="googleCalHref"
            target="_blank"
            rel="noopener"
            class="inline-flex min-h-[46px] items-center justify-center gap-1.5 rounded-full bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white shadow hover:bg-emerald-700"
          >
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">calendar_add_on</span>
            <span>Tambah ke Google Calendar</span>
          </a>
          <button
            v-if="result.trial_slot?.starts_at"
            type="button"
            class="inline-flex min-h-[46px] items-center justify-center gap-1.5 rounded-full border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-800 hover:bg-slate-50"
            @click="saveTrialCalendar"
          >
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">event_available</span>
            <span>Simpan ke Kalender (.ics)</span>
          </button>
          <RouterLink
            :to="result.existing_account ? '/portal' : { name: 'login' }"
            class="inline-flex min-h-[46px] items-center justify-center rounded-full bg-[#1D4ED8] px-6 py-2.5 text-sm font-bold text-white shadow hover:bg-blue-700"
          >
            {{ result.existing_account ? 'Buka Portal Orang Tua' : 'Masuk Portal Orang Tua' }}
          </RouterLink>
        </div>
        <div class="mt-1 flex flex-wrap items-center justify-center gap-2 border-t border-slate-100 pt-3 text-xs">
          <button
            v-if="!result.existing_account"
            type="button"
            :disabled="resendingSetup"
            class="min-h-[38px] rounded-full border border-blue-200 bg-blue-50 px-4 font-bold text-blue-800 hover:bg-blue-100 disabled:opacity-60"
            @click="resendSetupEmail"
          >
            {{ resendingSetup ? 'Mengirim ulang…' : 'Kirim Ulang Email Atur Sandi' }}
          </button>
          <button
            v-if="result.existing_account"
            type="button"
            class="min-h-[38px] rounded-full border border-amber-300 bg-amber-50 px-4 font-bold text-amber-950 hover:bg-amber-100"
            @click="registerAnotherChild"
          >
            + Daftarkan Adik / Anak Lain
          </button>
        </div>
        <p v-if="resendSetupMsg" class="rounded-xl bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800">{{ resendSetupMsg }}</p>
      </div>

      <!-- 4-Step Guided Wizard -->
      <div v-else class="flex flex-col gap-5">
        <div class="flex flex-col gap-2">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="rounded-full bg-amber-100 px-3 py-1 text-[11px] font-extrabold uppercase tracking-wider text-amber-950">
              Uji Coba Gratis • 4 Langkah Cepat
            </span>
            <span class="text-xs text-slate-500">
              Sudah punya akun? <RouterLink :to="{ name: 'login' }" class="font-bold text-blue-700 hover:underline">Masuk</RouterLink>
            </span>
          </div>
          <h1 class="text-2xl font-extrabold tracking-tight text-[#0B2A5B] sm:text-3xl">Daftar Trial Kelas Gratis</h1>
          <p class="text-sm text-slate-600">
            Coba 1 sesi tatap muka atau online bersama trainer untuk memetakan level terbaik anak sebelum mendaftar program.
          </p>
        </div>

        <div v-if="isNonParentStaff" class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950" role="status">
          <span>Anda sedang masuk sebagai staf internal (<b>{{ auth.user?.name }}</b>). Keluar terlebih dahulu jika ingin menguji pendaftaran orang tua baru.</span>
          <button type="button" class="rounded-full bg-[#0B2A5B] px-3.5 py-1.5 font-bold text-white" @click="logoutStaffToTest">Keluar</button>
        </div>

        <WizardStepper :steps="STEPS" :current-step="step" @go="goStep" />

        <!-- Preselected slot banner when coming from /program/:id -->
        <div v-if="selectedProgram && selectedSlot && step === 1" class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-950">
          <span>
            <b>Slot Terpilih:</b> {{ selectedProgram.name }} — {{ selectedSlot.branch?.name }} ({{ formatStamp(selectedSlot.starts_at) }})
          </span>
          <button type="button" class="font-bold text-emerald-800 underline" @click="step = 2">Ganti Jadwal</button>
        </div>

        <div class="rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-7">
          <p v-if="stepError" class="mb-4 flex items-center gap-2 rounded-xl bg-amber-50 px-3.5 py-2.5 text-xs font-semibold text-amber-950 ring-1 ring-amber-300" role="alert">
            <span class="material-symbols-outlined text-[18px] text-amber-700">info</span>
            <span>{{ stepError }}</span>
          </p>

          <div v-if="formError" class="mb-4 flex flex-col gap-2 rounded-xl bg-error-container px-4 py-3 text-sm text-on-error-container" role="alert">
            <div class="flex items-start gap-2">
              <span class="material-symbols-outlined mt-0.5 text-[18px]">error</span>
              <span>{{ formError }}</span>
            </div>
            <div v-if="emailAlreadyRegistered || slotFullError" class="flex flex-wrap gap-2">
              <RouterLink
                v-if="emailAlreadyRegistered"
                :to="{ name: 'login', query: { redirect: '/daftar-trial' } }"
                class="rounded-full bg-[#1D4ED8] px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-blue-700"
                @click="saveDraftBeforeLogin"
              >
                Masuk ke Portal Orang Tua
              </RouterLink>
              <button
                v-if="slotFullError"
                type="button"
                class="rounded-full bg-[#0B2A5B] px-3.5 py-1.5 text-xs font-bold text-white"
                @click="goStep(2)"
              >
                Pilih Slot Lain (Tahap 2)
              </button>
              <RouterLink
                v-if="slotFullError && form.program_id"
                :to="{ name: 'public.waitlist', query: { program: form.program_id } }"
                class="rounded-full bg-amber-400 px-3.5 py-1.5 text-xs font-extrabold text-[#0B2A5B]"
              >
                Gabung Waitlist
              </RouterLink>
            </div>
          </div>

          <form class="flex flex-col gap-4" @submit.prevent="step === 4 ? submit() : nextStep()">
            <!-- ================= TAHAP 1: PROFIL SISWA ================= -->
            <template v-if="step === 1">
              <div>
                <h2 class="text-lg font-extrabold text-[#0B2A5B]">1. Data Calon Siswa</h2>
                <p class="text-xs text-slate-500">Kami membantu mencocokkan program dan kelompok usia yang tepat untuk anak Anda.</p>
              </div>

              <div class="flex flex-col gap-1.5">
                <span :class="labelCls">Jenjang Pendidikan *</span>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                  <button
                    v-for="lv in LEVELS"
                    :key="lv.value"
                    type="button"
                    class="flex flex-col items-start rounded-2xl border p-3.5 text-left transition-all"
                    :class="form.education_level === lv.value ? 'border-[#1D4ED8] bg-blue-50 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:bg-slate-50'"
                    @click="form.education_level = lv.value; form.origin_class = ''"
                  >
                    <span class="text-sm font-extrabold text-[#0B2A5B]">{{ lv.label }}</span>
                    <span class="mt-0.5 text-[11px] text-slate-500">{{ lv.desc }}</span>
                  </button>
                </div>
                <span v-if="fieldErrors.education_level" class="text-xs text-error">{{ fieldErrors.education_level[0] }}</span>
              </div>

              <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label class="flex flex-col gap-1">
                  <span :class="labelCls">Nama Lengkap Calon Siswa *</span>
                  <input v-model="form.name" type="text" required placeholder="Nama lengkap anak" :class="inputCls" />
                  <span v-if="fieldErrors.name" class="text-xs text-error">{{ fieldErrors.name[0] }}</span>
                </label>

                <label class="flex flex-col gap-1">
                  <span :class="labelCls">Tanggal Lahir Anak <span v-if="calculatedAgeLabel" class="rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-bold text-blue-800">{{ calculatedAgeLabel }}</span></span>
                  <input v-model="form.birth_date" type="date" :class="inputCls" />
                  <span v-if="fieldErrors.birth_date" class="text-xs text-error">{{ fieldErrors.birth_date[0] }}</span>
                </label>
              </div>

              <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="flex flex-col gap-1">
                  <span :class="labelCls">Kelas Saat Ini</span>
                  <GradeSelect v-model="form.origin_class" :education-level="form.education_level" />
                </div>
                <div class="flex flex-col gap-1">
                  <span :class="labelCls">Asal Sekolah (Bandung &amp; Sekitarnya) *</span>
                  <SchoolCombobox v-model="form.origin_school" :education-level="form.education_level" required />
                  <span v-if="fieldErrors.origin_school" class="text-xs text-error">{{ fieldErrors.origin_school[0] }}</span>
                </div>
              </div>
            </template>

            <!-- ================= TAHAP 2: PROGRAM & JADWAL ================= -->
            <template v-else-if="step === 2">
              <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                  <h2 class="text-lg font-extrabold text-[#0B2A5B]">2. Pilih Program &amp; Jadwal Trial</h2>
                  <p class="text-xs text-slate-500">Pilih program lalu tentukan sesi jadwal trial yang masih memiliki kursi.</p>
                </div>
                <span v-if="form.education_level" class="rounded-full bg-blue-100 px-3 py-1 text-[11px] font-bold text-blue-900">
                  Program Khusus Jenjang {{ form.education_level.toUpperCase() }}
                </span>
              </div>

              <div v-if="loadingPrograms" class="h-24 animate-pulse rounded-2xl bg-slate-100"></div>
              <div v-else class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                <button
                  v-for="p in filteredPrograms"
                  :key="p.id"
                  type="button"
                  class="flex flex-col justify-between gap-2 rounded-2xl border p-4 text-left transition-all"
                  :class="Number(form.program_id) === Number(p.id) ? 'border-[#1D4ED8] bg-blue-50/80 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:border-blue-300'"
                  @click="chooseProgram(p.id)"
                >
                  <div>
                    <div class="flex items-center justify-between gap-2">
                      <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase text-slate-600">{{ p.jenjang || 'Semua Jenjang' }}</span>
                      <span v-if="p.tipe" class="text-[10px] font-bold uppercase text-blue-700">{{ p.tipe }}</span>
                    </div>
                    <b class="mt-1.5 block text-sm text-[#0B2A5B]">{{ p.name }}</b>
                  </div>
                  <span v-if="p.price" class="text-xs font-bold text-slate-600">Mulai {{ formatRupiah(p.price) }} <span class="font-normal text-emerald-700">(Trial Gratis)</span></span>
                </button>
              </div>

              <!-- Slot selector -->
              <div v-if="form.program_id" class="mt-2 flex flex-col gap-2">
                <span :class="labelCls">Jadwal Trial Tersedia *</span>
                <div v-if="loadingSlots" class="h-20 animate-pulse rounded-2xl bg-slate-100"></div>
                <div v-else-if="!slots.length" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-950">
                  <div>
                    <b class="block text-sm">Slot trial untuk program ini sedang penuh.</b>
                    <p class="mt-0.5">Gabung Daftar Tunggu agar diprioritaskan saat jadwal baru dibuka, atau daftar program langsung.</p>
                  </div>
                  <div class="flex flex-wrap gap-2">
                    <RouterLink :to="{ name: 'public.waitlist', query: { program: form.program_id } }" class="rounded-full bg-amber-400 px-4 py-2 font-extrabold text-[#0B2A5B] hover:bg-amber-300">Gabung Waitlist</RouterLink>
                    <RouterLink :to="{ name: 'public.direct-enrollment', query: { program: form.program_id } }" class="rounded-full bg-[#0B2A5B] px-4 py-2 font-bold text-white">Daftar Langsung</RouterLink>
                  </div>
                </div>
                <div v-else class="flex flex-col gap-2">
                  <label
                    v-for="s in slots"
                    :key="s.id"
                    class="flex cursor-pointer flex-wrap items-center justify-between gap-2 rounded-2xl border px-4 py-3 text-sm transition-all"
                    :class="Number(form.trial_slot_id) === Number(s.id) ? 'border-[#1D4ED8] bg-blue-50 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:bg-slate-50'"
                  >
                    <div class="flex items-center gap-3">
                      <input v-model="form.trial_slot_id" type="radio" name="trial_slot" :value="s.id" class="h-4 w-4 text-blue-600" />
                      <div>
                        <b class="block text-sm text-[#0B2A5B]">{{ s.branch?.name }}</b>
                        <span class="block text-xs text-slate-600">{{ formatStamp(s.starts_at) }}</span>
                        <span v-if="s.trainer?.name" class="mt-0.5 inline-flex items-center gap-1 text-[11px] font-bold text-blue-800">
                          Pengajar: Kak {{ s.trainer.name }}
                        </span>
                      </div>
                    </div>
                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-bold', seatTone(s.remaining)]">Sisa {{ s.remaining }} kursi</span>
                  </label>
                </div>
                <span v-if="fieldErrors.trial_slot_id" class="text-xs text-error">{{ fieldErrors.trial_slot_id[0] }}</span>
              </div>
            </template>

            <!-- ================= TAHAP 3: DATA ORANG TUA ================= -->
            <template v-else-if="step === 3">
              <div>
                <h2 class="text-lg font-extrabold text-[#0B2A5B]">3. Data Orang Tua / Wali</h2>
                <p class="text-xs text-slate-500">Digunakan untuk pengiriman tiket trial, pengingat WhatsApp, dan akses Portal Orang Tua.</p>
              </div>

              <div v-if="isLoggedInParent" class="rounded-2xl border border-emerald-200 bg-emerald-50/80 p-4 text-xs text-emerald-950">
                <b class="block text-sm text-emerald-900">✓ Terhubung ke Akun Portal Orang Tua Anda</b>
                <p class="mt-1"><b>{{ auth.user.name }}</b> • {{ auth.user.email }}<template v-if="auth.user.phone"> • {{ auth.user.phone }}</template></p>
                <p class="mt-1 text-emerald-800">Anda tidak perlu mengisi ulang data orang tua — pendaftaran anak langsung masuk ke beranda Portal Anda.</p>
              </div>

              <template v-else>
                <div class="rounded-2xl border border-blue-100 bg-blue-50/60 p-3.5">
                  <p class="mb-2 text-xs font-semibold text-[#0B2A5B]">Isi otomatis lebih cepat dengan akun Gmail Anda:</p>
                  <GoogleSignInButton label="Isi Otomatis dengan Google (Gmail)" @success="onGooglePrefill" @error="stepError = $event" />
                </div>

                <label class="flex flex-col gap-1">
                  <span :class="labelCls">Nama Lengkap Orang Tua/Wali *</span>
                  <input v-model="form.parent_name" type="text" required autocomplete="name" placeholder="mis. Ibu Dewi Wijaya" :class="inputCls" />
                  <span v-if="fieldErrors.parent_name" class="text-xs text-error">{{ fieldErrors.parent_name[0] }}</span>
                </label>

                <label class="flex flex-col gap-1">
                  <span :class="labelCls">Email Aktif (Gmail Disarankan) *</span>
                  <input v-model="form.parent_email" type="email" required autocomplete="email" placeholder="nama@gmail.com" :class="inputCls" />
                  <div v-if="emailTypoSuggestion" class="mt-1 flex items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs text-amber-950">
                    <span>Maksud Anda <b>{{ emailTypoSuggestion }}</b>?</span>
                    <button type="button" class="font-extrabold text-blue-700 underline" @click="form.parent_email = emailTypoSuggestion">Perbaiki</button>
                  </div>
                  <span v-if="fieldErrors.parent_email" class="text-xs text-error">{{ fieldErrors.parent_email[0] }}</span>
                </label>

                <div class="flex flex-col gap-1">
                  <span :class="labelCls">Nomor Telepon / WhatsApp *</span>
                  <PhoneInput v-model="form.parent_phone" required />
                  <span v-if="fieldErrors.parent_phone" class="text-xs text-error">{{ fieldErrors.parent_phone[0] }}</span>
                </div>
              </template>
            </template>

            <!-- ================= TAHAP 4: RINGKASAN & KONFIRMASI ================= -->
            <template v-else>
              <div>
                <h2 class="text-lg font-extrabold text-[#0B2A5B]">4. Ringkasan &amp; Konfirmasi</h2>
                <p class="text-xs text-slate-500">Pastikan seluruh data sudah benar sebelum mengunci kursi trial gratis.</p>
              </div>

              <div class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-[#FAF8F4] p-4 text-xs">
                <div class="flex items-start justify-between gap-2 border-b border-stone-200 pb-2.5">
                  <div>
                    <span class="font-bold uppercase text-slate-500">Calon Siswa</span>
                    <p class="mt-0.5 text-sm font-bold text-[#0B2A5B]">{{ form.name }} ({{ form.education_level.toUpperCase() }}<template v-if="form.origin_class"> • {{ form.origin_class }}</template>)</p>
                    <p class="text-slate-600">{{ form.origin_school }}</p>
                  </div>
                  <button type="button" class="font-bold text-blue-700 hover:underline" @click="goStep(1)">Ubah</button>
                </div>

                <div class="flex items-start justify-between gap-2 border-b border-stone-200 pb-2.5">
                  <div>
                    <span class="font-bold uppercase text-slate-500">Program &amp; Jadwal Trial</span>
                    <p class="mt-0.5 text-sm font-bold text-[#0B2A5B]">{{ selectedProgram?.name || '-' }} (GRATIS)</p>
                    <p class="text-slate-600">{{ selectedSlot?.branch?.name || '-' }} • {{ selectedSlot ? formatStamp(selectedSlot.starts_at) : '-' }}</p>
                  </div>
                  <button type="button" class="font-bold text-blue-700 hover:underline" @click="goStep(2)">Ubah</button>
                </div>

                <div class="flex items-start justify-between gap-2">
                  <div>
                    <span class="font-bold uppercase text-slate-500">Orang Tua / Wali</span>
                    <p class="mt-0.5 text-sm font-bold text-[#0B2A5B]">{{ form.parent_name }}</p>
                    <p class="text-slate-600">{{ form.parent_email }} • {{ form.parent_phone || '-' }}</p>
                  </div>
                  <button v-if="!isLoggedInParent" type="button" class="font-bold text-blue-700 hover:underline" @click="goStep(3)">Ubah</button>
                </div>
              </div>

              <label class="flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-white p-3.5">
                <input v-model="form.consent" type="checkbox" class="mt-1 h-4 w-4 shrink-0" />
                <span class="text-xs leading-relaxed text-slate-600">
                  Saya menyetujui <RouterLink to="/kebijakan-privasi" class="font-semibold text-blue-700 underline">Kebijakan Privasi (UU PDP No. 27 Tahun 2022)</RouterLink> dan <RouterLink to="/syarat-ketentuan" class="font-semibold text-blue-700 underline">Syarat &amp; Ketentuan</RouterLink> After Schola.
                </span>
              </label>
              <span v-if="fieldErrors.consent" class="-mt-2 text-xs text-error">{{ fieldErrors.consent[0] }}</span>

              <TurnstileWidget v-if="!isLoggedInParent" ref="turnstile" v-model="turnstileToken" />
              <span v-if="fieldErrors.cf_turnstile_response" class="-mt-2 text-xs text-error">{{ fieldErrors.cf_turnstile_response[0] }}</span>
            </template>

            <!-- Navigation Footer -->
            <div class="mt-2 flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
              <button
                v-if="step > 1"
                type="button"
                class="inline-flex min-h-[46px] items-center gap-1 rounded-full border border-slate-300 bg-white px-5 text-sm font-bold text-slate-700 hover:bg-slate-50"
                @click="prevStep"
              >
                <span>← Kembali</span>
              </button>
              <div v-else></div>

              <button
                v-if="step < 4"
                type="submit"
                class="inline-flex min-h-[46px] items-center gap-1.5 rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white shadow-md hover:bg-blue-700"
              >
                <span>Lanjut ke Tahap {{ step + 1 }}</span>
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_forward</span>
              </button>

              <button
                v-else
                type="submit"
                :disabled="saving"
                class="inline-flex min-h-[48px] items-center justify-center gap-2 rounded-full bg-[#1D4ED8] px-7 text-sm font-extrabold text-white shadow-md transition-all hover:bg-blue-700 disabled:opacity-60"
              >
                <span v-if="saving" class="material-symbols-outlined animate-spin text-[18px]">progress_activity</span>
                <span>{{ saving ? 'Mengirim…' : 'Kunci Jadwal Trial Gratis' }}</span>
              </button>
            </div>
          </form>
        </div>

        <p class="text-center text-xs text-slate-500">
          Sudah yakin dengan program pilihan Anda?
          <RouterLink to="/daftar-program" class="font-bold text-blue-700 hover:underline">Daftar Program Langsung &amp; Bayar Instan →</RouterLink>
        </p>
      </div>
    </main>
  </div>
</template>
