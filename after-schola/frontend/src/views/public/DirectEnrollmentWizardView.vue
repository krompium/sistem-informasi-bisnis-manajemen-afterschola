<script setup>
// Guided 4-Step Direct Program Enrollment Wizard (/daftar-program):
// Step 1: Program & Branch | Step 2: Student Data | Step 3: Parent Account (Google/Email) | Step 4: Voucher & Instant Midtrans Payment.
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BrandLogo from '@/components/BrandLogo.vue'
import WizardStepper from '@/components/WizardStepper.vue'
import PhoneInput from '@/components/PhoneInput.vue'
import SchoolCombobox from '@/components/SchoolCombobox.vue'
import GradeSelect from '@/components/GradeSelect.vue'
import GoogleSignInButton from '@/components/GoogleSignInButton.vue'
import TurnstileWidget from '@/components/TurnstileWidget.vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { formatRupiah } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const STEPS = [
  { number: 1, title: 'Program & Cabang', subtitle: 'Harga & lokasi' },
  { number: 2, title: 'Data Siswa', subtitle: 'Kelas & sekolah' },
  { number: 3, title: 'Akun Orang Tua', subtitle: 'Gmail atau email' },
  { number: 4, title: 'Bayar Midtrans', subtitle: 'Promo & QRIS/VA' },
]

const CHANNELS = [
  { value: 'qris', label: 'QRIS (Semua E-Wallet & Mobile Banking)', icon: 'qr_code_2' },
  { value: 'va_bca', label: 'Virtual Account BCA', icon: 'account_balance' },
  { value: 'va_bni', label: 'Virtual Account BNI', icon: 'account_balance' },
  { value: 'va_mandiri', label: 'Mandiri Bill Payment', icon: 'account_balance' },
  { value: 'gopay', label: 'GoPay / E-Wallet', icon: 'account_balance_wallet' },
]

const step = ref(1)
const loadingCatalog = ref(true)
const programs = ref([])
const branches = ref([])
const levelFilter = ref('')
const existingChildren = ref([])
const childMode = ref('new') // 'new' | 'existing'
const selectedChildId = ref('')
const stepError = ref('')

// Step 1 & 2 state
const form = reactive({
  program_id: '',
  branch_id: '',
  student_name: '',
  birth_date: '',
  gender: 'L',
  education_level: 'sd',
  origin_class: '',
  origin_school: '',
  parent_address: '',
  emergency_contact_name: '',
  emergency_contact_phone: '',
  medical_notes: '',
  device_readiness: 'laptop_sendiri',
  portfolio_consent: true,
  consent: false,
})

// Step 3 auth state (for guests or new Google parents needing WA/UU PDP)
const authMode = ref('register') // 'register' | 'login'
const authBusy = ref(false)
const authError = ref('')
const turnstile = ref(null)
const regForm = reactive({ name: '', email: '', phone: '', password: '', password_confirmation: '', cf_turnstile_response: '' })
const loginForm = reactive({ email: '', password: '' })
const completeForm = reactive({ name: '', phone: '', consent: false })

// Step 4 invoice + voucher + Midtrans state
const creatingInvoice = ref(false)
const createdInvoice = ref(null)
const reusedExistingInvoice = ref(false)
const cancelingTx = ref(false)
const gatewayMeta = ref({ provider: 'midtrans', mode: 'mock', client_key: '', is_production: false })
const voucherInput = ref('')
const voucherBusy = ref(false)
const voucherError = ref('')
const selectedChannel = ref('qris')
const checkoutTx = ref(null)
const checkoutBusy = ref(false)
const syncBusy = ref(false)
const simulateBusy = ref(false)
const paidDone = ref(false)

const filteredPrograms = computed(() => {
  if (!levelFilter.value) return programs.value
  return programs.value.filter((p) => String(p.jenjang || '').toLowerCase().includes(levelFilter.value))
})
const selectedProgram = computed(() => programs.value.find((p) => Number(p.id) === Number(form.program_id)) || null)
const selectedBranch = computed(() => branches.value.find((b) => Number(b.id) === Number(form.branch_id)) || null)
const parentReady = computed(() => auth.isAuthenticated && auth.isParent && !auth.needsProfileCompletion)
const isNonParentStaff = computed(() => auth.isAuthenticated && auth.user && !auth.isParent)

async function loadCatalog() {
  loadingCatalog.value = true
  try {
    const { data } = await api.get('/public/portal-summary')
    programs.value = data.data?.programs || []
    branches.value = data.data?.branches || []

    const wantedProgram = Number(route.query.program)
    if (wantedProgram && programs.value.some((p) => Number(p.id) === wantedProgram)) {
      form.program_id = wantedProgram
      syncLevelFromProgram(programs.value.find((p) => Number(p.id) === wantedProgram))
    }
    const wantedBranch = Number(route.query.branch)
    if (wantedBranch && branches.value.some((b) => Number(b.id) === wantedBranch)) {
      form.branch_id = wantedBranch
    } else if (branches.value.length) {
      form.branch_id = branches.value[0].id
    }
  } catch (err) {
    stepError.value = apiErrorMessage(err, 'Gagal memuat daftar program dan cabang.')
  } finally {
    loadingCatalog.value = false
  }
}

function syncLevelFromProgram(prog) {
  if (!prog?.jenjang) return
  const j = String(prog.jenjang).toLowerCase()
  if (j.includes('sd')) form.education_level = 'sd'
  else if (j.includes('smp')) form.education_level = 'smp'
  else if (j.includes('sma')) form.education_level = 'sma'
}

async function loadExistingChildren() {
  if (!auth.isAuthenticated || !auth.isParent) return
  try {
    const { data } = await api.get('/parent/learning-extras')
    existingChildren.value = data?.data?.students || []
  } catch {
    existingChildren.value = []
  }
}

function chooseExistingChild(studentId) {
  selectedChildId.value = studentId
  const found = existingChildren.value.find((s) => Number(s.id) === Number(studentId))
  if (found) {
    form.student_name = found.name || ''
    if (!form.origin_school.trim()) form.origin_school = 'Siswa Terdaftar After Schola'
  }
}

function selectProgram(prog) {
  form.program_id = prog.id
  syncLevelFromProgram(prog)
  stepError.value = ''
}

function validateStep(current) {
  stepError.value = ''
  if (current === 1) {
    if (!form.program_id) { stepError.value = 'Pilih program belajar terlebih dahulu.'; return false }
    if (!form.branch_id) { stepError.value = 'Pilih cabang belajar terlebih dahulu.'; return false }
  }
  if (current === 2) {
    if (!form.student_name.trim()) { stepError.value = 'Isi nama lengkap anak terlebih dahulu.'; return false }
    if (!form.origin_school.trim()) { stepError.value = 'Pilih atau ketik asal sekolah anak.'; return false }
  }
  if (current === 3) {
    if (!parentReady.value) { stepError.value = 'Masuk atau buat akun Orang Tua terlebih dahulu untuk melanjutkan ke pembayaran.'; return false }
  }
  return true
}

function nextStep() {
  if (!validateStep(step.value)) return
  if (step.value < 4) step.value += 1
}

function prevStep() {
  stepError.value = ''
  if (step.value > 1 && !createdInvoice.value) step.value -= 1
}

function goStep(target) {
  if (createdInvoice.value) return // invoice already issued; lock earlier steps
  if (target >= 1 && target < step.value) {
    stepError.value = ''
    step.value = target
  }
}

function syncCompleteFormFromUser() {
  completeForm.name = auth.user?.name || ''
  completeForm.phone = auth.user?.phone || ''
  completeForm.consent = false
}

async function onGoogleSuccess() {
  authError.value = ''
  if (!auth.isParent) {
    authError.value = 'Akun Google ini terdaftar sebagai staf internal, bukan akun Orang Tua. Gunakan akun Gmail orang tua.'
    return
  }
  if (auth.needsProfileCompletion) {
    syncCompleteFormFromUser()
    toast.success('Akun Google terhubung! Lengkapi nomor WhatsApp & UU PDP di bawah ini.')
    return
  }
  toast.success('Berhasil masuk dengan akun Google!')
  step.value = 4
}

async function submitInlineCompleteProfile() {
  authBusy.value = true
  authError.value = ''
  try {
    await auth.completeProfile({
      name: completeForm.name,
      phone: completeForm.phone,
      consent: completeForm.consent,
    })
    toast.success('Profil lengkap! Lanjut ke ringkasan pembayaran.')
    step.value = 4
  } catch (err) {
    authError.value = apiErrorMessage(err, 'Gagal melengkapi profil.')
  } finally {
    authBusy.value = false
  }
}

async function submitRegister() {
  authBusy.value = true
  authError.value = ''
  try {
    await auth.registerParent({ ...regForm })
    toast.success('Akun Orang Tua berhasil dibuat! Lanjut ke pembayaran.')
    step.value = 4
  } catch (err) {
    authError.value = apiErrorMessage(err, 'Gagal membuat akun Orang Tua.')
    turnstile.value?.reset()
  } finally {
    authBusy.value = false
  }
}

async function submitLogin() {
  authBusy.value = true
  authError.value = ''
  try {
    await auth.login(loginForm.email, loginForm.password)
    if (!auth.isParent) {
      authError.value = 'Akun ini bukan akun Orang Tua. Silakan masuk dengan akun Orang Tua.'
      return
    }
    if (auth.needsProfileCompletion) {
      syncCompleteFormFromUser()
      return
    }
    toast.success('Berhasil masuk! Lanjut ke pembayaran.')
    step.value = 4
  } catch (err) {
    authError.value = apiErrorMessage(err, 'Email atau password salah.')
  } finally {
    authBusy.value = false
  }
}

async function switchAccount() {
  await auth.logout()
  authError.value = ''
}

async function createDirectInvoice() {
  if (!form.consent) {
    stepError.value = 'Centang persetujuan pendaftaran & Kebijakan Privasi (UU PDP) terlebih dahulu.'
    return
  }
  creatingInvoice.value = true
  stepError.value = ''
  voucherError.value = ''
  try {
    const { data } = await api.post('/parent/direct-enrollments', {
      student_name: form.student_name.trim(),
      birth_date: form.birth_date || undefined,
      gender: form.gender || undefined,
      education_level: form.education_level,
      origin_class: form.origin_class || undefined,
      origin_school: form.origin_school.trim(),
      program_id: Number(form.program_id),
      branch_id: Number(form.branch_id),
      parent_phone: auth.user?.phone || undefined,
      parent_address: form.parent_address.trim() || undefined,
      emergency_contact_name: form.emergency_contact_name.trim() || undefined,
      emergency_contact_phone: form.emergency_contact_phone || undefined,
      medical_notes: form.medical_notes.trim() || undefined,
      device_readiness: form.device_readiness || undefined,
      portfolio_consent: form.portfolio_consent,
      consent: form.consent,
    })
    createdInvoice.value = data.data?.invoice || null
    reusedExistingInvoice.value = Boolean(data.data?.reused_existing)
    if (createdInvoice.value?.active_gateway_tx) {
      checkoutTx.value = createdInvoice.value.active_gateway_tx
    }
    if (data.data?.gateway) gatewayMeta.value = data.data.gateway

    // If parent pre-filled a promo code before issuing the invoice, apply it right away.
    if (createdInvoice.value && !checkoutTx.value && voucherInput.value.trim()) {
      await applyVoucherCode()
    }
    toast.success(
      reusedExistingInvoice.value
        ? 'Tagihan belum dibayar yang sudah ada dibuka kembali agar tidak terjadi tagihan ganda.'
        : 'Tagihan pendaftaran terbit! Silakan pilih metode pembayaran Midtrans.',
    )
  } catch (err) {
    stepError.value = apiErrorMessage(err, 'Gagal menerbitkan tagihan pendaftaran langsung.')
  } finally {
    creatingInvoice.value = false
  }
}

async function applyVoucherCode() {
  if (!createdInvoice.value || !voucherInput.value.trim()) return
  voucherBusy.value = true
  voucherError.value = ''
  try {
    const { data } = await api.post('/parent/invoices/' + createdInvoice.value.id + '/apply-voucher', {
      code: voucherInput.value.trim(),
    })
    createdInvoice.value = data.data ?? createdInvoice.value
    voucherInput.value = ''
    toast.success('Kode promo berhasil diterapkan!')
  } catch (err) {
    voucherError.value = apiErrorMessage(err, 'Kode promo tidak valid atau tidak memenuhi syarat.')
  } finally {
    voucherBusy.value = false
  }
}

async function removeVoucherCode() {
  if (!createdInvoice.value) return
  voucherBusy.value = true
  voucherError.value = ''
  try {
    const { data } = await api.delete('/parent/invoices/' + createdInvoice.value.id + '/voucher')
    createdInvoice.value = data.data ?? createdInvoice.value
    toast.success('Kode promo dilepas.')
  } catch (err) {
    voucherError.value = apiErrorMessage(err, 'Gagal melepas kode promo.')
  } finally {
    voucherBusy.value = false
  }
}

function ensureSnapScript() {
  return new Promise((resolve, reject) => {
    if (typeof window === 'undefined') return reject(new Error('no-window'))
    if (window.snap?.pay) return resolve(window.snap)
    const existing = document.querySelector('script[data-midtrans-snap]')
    if (existing) {
      existing.addEventListener('load', () => resolve(window.snap), { once: true })
      existing.addEventListener('error', reject, { once: true })
      return
    }
    const s = document.createElement('script')
    s.src = gatewayMeta.value.is_production
      ? 'https://app.midtrans.com/snap/snap.js'
      : 'https://app.sandbox.midtrans.com/snap/snap.js'
    if (gatewayMeta.value.client_key) s.setAttribute('data-client-key', gatewayMeta.value.client_key)
    s.setAttribute('data-midtrans-snap', '1')
    s.onload = () => resolve(window.snap)
    s.onerror = reject
    document.head.appendChild(s)
  })
}

async function startMidtransCheckout() {
  if (!createdInvoice.value) return
  checkoutBusy.value = true
  stepError.value = ''
  try {
    const { data } = await api.post('/parent/invoices/' + createdInvoice.value.id + '/checkout', {
      channel: selectedChannel.value,
    })
    checkoutTx.value = data.data
    if (checkoutTx.value?.transaction_status === 'settlement') {
      paidDone.value = true
      toast.success('Tagihan Rp0 lunas otomatis dengan voucher! Kuitansi PDF siap diunduh.')
      return
    }
    if (!checkoutTx.value?.is_mock && checkoutTx.value?.snap_token && gatewayMeta.value.client_key) {
      try {
        const snap = await ensureSnapScript()
        snap.pay(checkoutTx.value.snap_token, {
          onSuccess: () => syncLiveMidtrans(true),
          onPending: () => syncLiveMidtrans(false),
          onClose: () => syncLiveMidtrans(false),
          onError: () => toast.error('Pembayaran Midtrans gagal diproses. Coba lagi.'),
        })
        return
      } catch {
        /* fallback to redirect URL below */
      }
    }
    if (!checkoutTx.value?.is_mock && checkoutTx.value?.redirect_url) {
      window.open(checkoutTx.value.redirect_url, '_blank', 'noopener')
    }
  } catch (err) {
    stepError.value = apiErrorMessage(err, 'Gagal memulai pembayaran Midtrans.')
  } finally {
    checkoutBusy.value = false
  }
}

async function syncLiveMidtrans(showToast = true) {
  if (!createdInvoice.value || !checkoutTx.value || checkoutTx.value.is_mock) return
  syncBusy.value = true
  try {
    const { data } = await api.post('/parent/invoices/' + createdInvoice.value.id + '/checkout/' + checkoutTx.value.id + '/sync')
    checkoutTx.value = data.data
    if (data.invoice_status === 'paid' || ['settlement', 'capture'].includes(data.data?.transaction_status)) {
      paidDone.value = true
      toast.success('Pembayaran terverifikasi LUNAS dari Midtrans!')
    } else if (showToast) {
      toast.success('Status Midtrans: ' + (data.data?.transaction_status || 'pending') + '. Selesaikan bayar lalu cek ulang.')
    }
  } catch (err) {
    if (showToast) toast.error(apiErrorMessage(err, 'Gagal menyinkronkan status Midtrans.'))
  } finally {
    syncBusy.value = false
  }
}

async function cancelMidtransCheckout() {
  if (!createdInvoice.value || !checkoutTx.value) return
  if (!(await confirmDialog('Batalkan kode bayar Midtrans (' + checkoutTx.value.order_id + ') agar Anda dapat mengganti metode pembayaran atau memasang kode promo?', { title: 'Batalkan Kode Bayar', confirmText: 'Ya, Batalkan', danger: true }))) {
    return
  }
  cancelingTx.value = true
  try {
    await api.post('/parent/invoices/' + createdInvoice.value.id + '/checkout/' + checkoutTx.value.id + '/cancel')
    checkoutTx.value = null
    toast.success('Kode bayar dibatalkan. Silakan pilih metode pembayaran lain atau pasang promo.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal membatalkan kode bayar Midtrans.'))
  } finally {
    cancelingTx.value = false
  }
}

async function simulateMockSettlement() {
  if (!createdInvoice.value || !checkoutTx.value) return
  simulateBusy.value = true
  try {
    await api.post('/parent/invoices/' + createdInvoice.value.id + '/checkout/' + checkoutTx.value.id + '/simulate', {
      outcome: 'settlement',
    })
    paidDone.value = true
    toast.success('Pembayaran terkonfirmasi LUNAS! Kuitansi PDF siap diunduh.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Simulasi pembayaran gagal.'))
  } finally {
    simulateBusy.value = false
  }
}

async function downloadReceipt() {
  if (!createdInvoice.value) return
  try {
    const res = await api.get('/parent/invoices/' + createdInvoice.value.id + '/receipt', { responseType: 'blob' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }))
    link.download = 'kuitansi-' + String(createdInvoice.value.number || 'afterschola').replaceAll('/', '-') + '.pdf'
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch {
    toast.error('Gagal mengunduh kuitansi PDF.')
  }
}

onMounted(async () => {
  await loadCatalog()
  if (auth.isAuthenticated && !auth.user) {
    try { await auth.fetchMe() } catch { /* ignore */ }
  }
  if (auth.needsProfileCompletion) {
    syncCompleteFormFromUser()
  }
  await loadExistingChildren()
})

const inputCls = 'min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-800 shadow-xs focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100'
const labelCls = 'text-xs font-semibold uppercase tracking-wider text-slate-700'
</script>

<template>
  <div class="flex min-h-screen w-full flex-col bg-[#FAF8F4]">
    <!-- Header -->
    <header class="border-b border-stone-200 bg-white">
      <div class="mx-auto flex w-full max-w-5xl items-center justify-between gap-3 px-4 py-3.5 sm:px-8">
        <RouterLink to="/" class="flex items-center gap-2.5">
          <BrandLogo />
          <span class="text-[15px] font-bold tracking-tight text-[#0B2A5B]">AFTER SCHOLA</span>
        </RouterLink>
        <div class="flex items-center gap-2">
          <RouterLink
            to="/daftar-trial"
            class="hidden min-h-[40px] items-center rounded-full border border-amber-300 bg-amber-50 px-3.5 text-xs font-bold text-amber-950 hover:bg-amber-100 sm:inline-flex"
          >
            Coba Trial Gratis Dulu →
          </RouterLink>
          <RouterLink
            to="/"
            class="inline-flex min-h-[42px] items-center gap-1.5 rounded-full border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 sm:text-sm"
          >
            <span aria-hidden="true">←</span>
            <span>Kembali ke Beranda</span>
          </RouterLink>
        </div>
      </div>
    </header>

    <main class="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-5 px-4 py-8 pb-16 sm:px-6">
      <!-- Celebration Screen after Paid -->
      <div v-if="paidDone" class="flex flex-col items-center gap-4 rounded-3xl border border-emerald-200 bg-white p-8 text-center shadow-md">
        <div class="flex h-16 w-16 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700">
          <span class="material-symbols-outlined text-[36px]">verified</span>
        </div>
        <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-extrabold uppercase text-emerald-800">Pembayaran Lunas • Siap Ditempatkan</span>
        <h1 class="text-2xl font-extrabold text-[#0B2A5B]">Selamat Bergabung di After Schola!</h1>
        <p class="max-w-md text-sm text-slate-600">
          Pendaftaran <b>{{ form.student_name }}</b> untuk program <b>{{ selectedProgram?.name }}</b> ({{ selectedBranch?.name }}) telah <b>LUNAS</b>.
          Koordinator cabang akan segera menempatkan ananda ke jadwal kelas aktif.
        </p>
        <div class="flex flex-wrap justify-center gap-2.5 pt-2">
          <button
            type="button"
            class="inline-flex min-h-[46px] items-center gap-1.5 rounded-full border border-slate-300 bg-white px-5 text-sm font-bold text-slate-800 hover:bg-slate-50"
            @click="downloadReceipt"
          >
            <span class="material-symbols-outlined text-[18px]">picture_as_pdf</span>
            <span>Unduh Kuitansi PDF</span>
          </button>
          <button
            type="button"
            class="inline-flex min-h-[46px] items-center rounded-full bg-[#0B2A5B] px-6 text-sm font-bold text-white shadow hover:bg-[#1D4ED8]"
            @click="router.push('/portal')"
          >
            Buka Portal Orang Tua →
          </button>
        </div>
      </div>

      <!-- 4-Step Direct Enrollment Wizard -->
      <template v-else>
        <div class="flex flex-col gap-2">
          <span class="self-start rounded-full bg-blue-100 px-3 py-1 text-[11px] font-extrabold uppercase tracking-wider text-blue-900">
            Jalur Langsung • Tanpa Menunggu Trial • Midtrans QRIS / VA
          </span>
          <h1 class="text-2xl font-extrabold tracking-tight text-[#0B2A5B] sm:text-3xl">Daftar Program Langsung</h1>
          <p class="text-sm text-slate-600">
            Pilih program &amp; cabang, isi data anak, terapkan kode promo bila ada, lalu selesaikan pembayaran instan dalam satu alur.
          </p>
        </div>

        <WizardStepper :steps="STEPS" :current-step="step" @go="goStep" />

        <div class="rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-7">
          <p v-if="stepError" class="mb-4 flex items-center gap-2 rounded-xl bg-amber-50 px-3.5 py-2.5 text-xs font-semibold text-amber-950 ring-1 ring-amber-300" role="alert">
            <span class="material-symbols-outlined text-[18px] text-amber-700">info</span>
            <span>{{ stepError }}</span>
          </p>

          <!-- ================= TAHAP 1: PILIH PROGRAM & CABANG ================= -->
          <div v-if="step === 1" class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h2 class="text-lg font-extrabold text-[#0B2A5B]">1. Pilih Program &amp; Cabang</h2>
                <p class="text-xs text-slate-500">Harga transparan per paket pertemuan tanpa biaya tersembunyi.</p>
              </div>
              <div class="flex gap-1">
                <button
                  v-for="lv in [{ v: '', l: 'Semua' }, { v: 'sd', l: 'SD' }, { v: 'smp', l: 'SMP' }, { v: 'sma', l: 'SMA' }]"
                  :key="lv.v"
                  type="button"
                  class="rounded-full px-3 py-1 text-xs font-bold transition"
                  :class="levelFilter === lv.v ? 'bg-[#0B2A5B] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                  @click="levelFilter = lv.v"
                >
                  {{ lv.l }}
                </button>
              </div>
            </div>

            <div v-if="loadingCatalog" class="h-32 animate-pulse rounded-2xl bg-slate-100"></div>
            <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <button
                v-for="p in filteredPrograms"
                :key="p.id"
                type="button"
                class="flex flex-col justify-between gap-2 rounded-2xl border p-4 text-left transition-all"
                :class="Number(form.program_id) === Number(p.id) ? 'border-[#1D4ED8] bg-blue-50/80 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:border-blue-300'"
                @click="selectProgram(p)"
              >
                <div>
                  <div class="flex items-center justify-between gap-2">
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase text-slate-600">{{ p.jenjang || 'Semua' }}</span>
                    <span class="text-[11px] font-semibold text-slate-500">{{ p.sessions_quota || 8 }} sesi • {{ p.duration_minutes || 90 }} mnt</span>
                  </div>
                  <b class="mt-1.5 block text-base text-[#0B2A5B]">{{ p.name }}</b>
                  <p v-if="p.description" class="mt-1 line-clamp-2 text-xs text-slate-500">{{ p.description }}</p>
                </div>
                <span class="text-base font-extrabold text-[#1D4ED8]">{{ formatRupiah(p.price) }}</span>
              </button>
            </div>

            <div class="mt-1 flex flex-col gap-2">
              <span :class="labelCls">Pilih Cabang Belajar *</span>
              <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                <label
                  v-for="b in branches"
                  :key="b.id"
                  class="flex cursor-pointer items-start gap-2.5 rounded-2xl border p-3.5 text-xs transition"
                  :class="Number(form.branch_id) === Number(b.id) ? 'border-[#1D4ED8] bg-blue-50 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:bg-slate-50'"
                >
                  <input v-model="form.branch_id" type="radio" name="branch" :value="b.id" class="mt-0.5 h-4 w-4 text-blue-600" />
                  <div>
                    <b class="block text-sm text-[#0B2A5B]">{{ b.name }}</b>
                    <span class="text-slate-500">{{ b.address || 'Lokasi cabang aktif' }}</span>
                  </div>
                </label>
              </div>
            </div>
          </div>

          <!-- ================= TAHAP 2: DATA SISWA ================= -->
          <div v-else-if="step === 2" class="flex flex-col gap-4">
            <div>
              <h2 class="text-lg font-extrabold text-[#0B2A5B]">2. Data Siswa</h2>
              <p class="text-xs text-slate-500">Program terpilih: <b>{{ selectedProgram?.name }}</b> ({{ formatRupiah(selectedProgram?.price) }}) di <b>{{ selectedBranch?.name }}</b>.</p>
            </div>

            <div v-if="existingChildren.length" class="flex flex-col gap-2 rounded-2xl border border-blue-200 bg-blue-50/60 p-3.5">
              <span class="text-xs font-extrabold text-[#0B2A5B]">Daftarkan Program Tambahan (Multi-Program) atau Anak Baru?</span>
              <div class="grid grid-cols-2 gap-1.5">
                <button type="button" class="min-h-[38px] rounded-xl text-xs font-bold transition" :class="childMode === 'existing' ? 'bg-[#0B2A5B] text-white' : 'bg-white text-slate-700 border border-slate-200'" @click="childMode = 'existing'">Pilih Anak Terdaftar ({{ existingChildren.length }})</button>
                <button type="button" class="min-h-[38px] rounded-xl text-xs font-bold transition" :class="childMode === 'new' ? 'bg-[#0B2A5B] text-white' : 'bg-white text-slate-700 border border-slate-200'" @click="childMode = 'new'; selectedChildId = ''">Tambah Anak Baru</button>
              </div>
              <select v-if="childMode === 'existing'" :value="selectedChildId" :class="inputCls" @change="chooseExistingChild($event.target.value)">
                <option value="">Pilih anak yang sudah terdaftar…</option>
                <option v-for="st in existingChildren" :key="st.id" :value="st.id">{{ st.name }} ({{ st.student_code }})</option>
              </select>
            </div>

            <label class="flex flex-col gap-1">
              <span :class="labelCls">Nama Lengkap Anak *</span>
              <input v-model="form.student_name" type="text" required placeholder="Nama lengkap siswa" :class="inputCls" />
            </label>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label class="flex flex-col gap-1">
                <span :class="labelCls">Jenjang * <span v-if="selectedProgram?.jenjang" class="text-[10px] font-bold text-blue-700">(Sesuai Paket {{ selectedProgram.jenjang }})</span></span>
                <select v-model="form.education_level" :disabled="Boolean(selectedProgram?.jenjang && ['sd','smp','sma'].includes(String(selectedProgram.jenjang).toLowerCase()))" :class="inputCls" @change="form.origin_class = ''">
                  <option value="sd">SD</option>
                  <option value="smp">SMP</option>
                  <option value="sma">SMA / SMK</option>
                </select>
              </label>
              <div class="flex flex-col gap-1">
                <span :class="labelCls">Kelas Saat Ini</span>
                <GradeSelect v-model="form.origin_class" :education-level="form.education_level" />
              </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label class="flex flex-col gap-1">
                <span :class="labelCls">Tanggal Lahir Anak</span>
                <input v-model="form.birth_date" type="date" :class="inputCls" />
              </label>
              <label class="flex flex-col gap-1">
                <span :class="labelCls">Jenis Kelamin</span>
                <select v-model="form.gender" :class="inputCls">
                  <option value="L">Laki-laki</option>
                  <option value="P">Perempuan</option>
                </select>
              </label>
            </div>

            <div class="flex flex-col gap-1">
              <span :class="labelCls">Asal Sekolah (Bandung &amp; Sekitarnya) *</span>
              <SchoolCombobox v-model="form.origin_school" :education-level="form.education_level" required />
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label class="flex flex-col gap-1">
                <span :class="labelCls">Kontak Darurat (Nama Keluarga)</span>
                <input v-model="form.emergency_contact_name" placeholder="mis. Ayah / Nenek / Paman" :class="inputCls" />
              </label>
              <div class="flex flex-col gap-1">
                <span :class="labelCls">No. HP Kontak Darurat</span>
                <PhoneInput v-model="form.emergency_contact_phone" />
              </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label class="flex flex-col gap-1">
                <span :class="labelCls">Kesiapan Perangkat Belajar</span>
                <select v-model="form.device_readiness" :class="inputCls">
                  <option value="laptop_sendiri">Bawa Laptop Sendiri</option>
                  <option value="komputer_lab">Pakai Komputer Lab Cabang</option>
                  <option value="online_laptop">Kelas Online via Laptop/PC</option>
                </select>
              </label>
              <label class="flex flex-col gap-1">
                <span :class="labelCls">Catatan Kesehatan / Alergi (Opsional)</span>
                <input v-model="form.medical_notes" placeholder="mis. Alergi kacang / tidak ada" :class="inputCls" />
              </label>
            </div>

            <label class="flex flex-col gap-1">
              <span :class="labelCls">Alamat Domisili</span>
              <textarea v-model="form.parent_address" rows="2" placeholder="Alamat tempat tinggal saat ini" :class="inputCls"></textarea>
            </label>
          </div>

          <!-- ================= TAHAP 3: AKUN ORANG TUA ================= -->
          <div v-else-if="step === 3" class="flex flex-col gap-4">
            <div>
              <h2 class="text-lg font-extrabold text-[#0B2A5B]">3. Akun Orang Tua / Wali</h2>
              <p class="text-xs text-slate-500">Tagihan, kuitansi PDF, jadwal kelas, dan raport anak akan terhubung ke akun Orang Tua ini.</p>
            </div>

            <p v-if="authError" class="rounded-xl bg-red-50 px-3.5 py-2.5 text-xs font-semibold text-red-700" role="alert">{{ authError }}</p>

            <!-- Already logged in as completed Parent -->
            <div v-if="parentReady" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-xs text-emerald-950">
              <div>
                <b class="block text-sm text-emerald-900">✓ Masuk sebagai {{ auth.user.name }}</b>
                <p class="mt-0.5">{{ auth.user.email }} • {{ auth.user.phone || '-' }}</p>
              </div>
              <button type="button" class="rounded-full border border-emerald-300 bg-white px-3.5 py-1.5 font-bold text-emerald-800 hover:bg-emerald-100" @click="switchAccount">
                Ganti Akun
              </button>
            </div>

            <!-- Logged in via Google but still needs WhatsApp + UU PDP -->
            <form v-else-if="auth.isAuthenticated && auth.isParent && auth.needsProfileCompletion" class="flex flex-col gap-3 rounded-2xl border border-blue-200 bg-blue-50/70 p-4" @submit.prevent="submitInlineCompleteProfile">
              <b class="text-sm text-[#0B2A5B]">Lengkapi Nomor WhatsApp &amp; Persetujuan UU PDP</b>
              <p class="text-xs text-slate-600">Akun Google <b>{{ auth.user.email }}</b> terhubung. Isi nomor WA aktif agar data pendaftaran tetap tersimpan.</p>
              <input v-model="completeForm.name" required placeholder="Nama Lengkap Orang Tua" :class="inputCls" />
              <PhoneInput v-model="completeForm.phone" required />
              <label class="flex items-start gap-2 text-xs text-slate-700">
                <input v-model="completeForm.consent" type="checkbox" class="mt-0.5 h-4 w-4" />
                <span>Saya menyetujui <RouterLink to="/kebijakan-privasi" class="font-bold text-blue-700 underline">Kebijakan Privasi (UU PDP)</RouterLink>.</span>
              </label>
              <button type="submit" :disabled="authBusy" class="min-h-[44px] self-start rounded-full bg-[#1D4ED8] px-6 text-xs font-bold text-white disabled:opacity-60">
                {{ authBusy ? 'Menyimpan…' : 'Simpan & Lanjut ke Pembayaran' }}
              </button>
            </form>

            <!-- Logged in as non-parent staff -->
            <div v-else-if="isNonParentStaff" class="flex flex-col gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-950">
              <p>Anda sedang login sebagai <b>{{ auth.user?.name }}</b> (akun internal). Pendaftaran program harus memakai akun <b>Orang Tua</b>.</p>
              <button type="button" class="min-h-[40px] self-start rounded-full bg-[#0B2A5B] px-4 font-bold text-white" @click="switchAccount">
                Keluar &amp; Masuk Akun Orang Tua
              </button>
            </div>

            <!-- Guest: Google Sign-In + Register/Login tabs -->
            <template v-else>
              <GoogleSignInButton label="Lanjutkan Instan dengan Google (Gmail)" @success="onGoogleSuccess" @error="authError = $event" />

              <div class="flex items-center gap-3 text-xs font-semibold text-slate-400">
                <span class="h-px flex-1 bg-slate-200"></span>
                <span>atau gunakan email &amp; kata sandi</span>
                <span class="h-px flex-1 bg-slate-200"></span>
              </div>

              <div class="grid grid-cols-2 gap-1.5 rounded-xl bg-slate-100 p-1">
                <button type="button" class="min-h-[38px] rounded-lg text-xs font-bold transition" :class="authMode === 'register' ? 'bg-white text-[#0B2A5B] shadow-xs' : 'text-slate-600'" @click="authMode = 'register'">Daftar Akun Baru</button>
                <button type="button" class="min-h-[38px] rounded-lg text-xs font-bold transition" :class="authMode === 'login' ? 'bg-white text-[#0B2A5B] shadow-xs' : 'text-slate-600'" @click="authMode = 'login'">Sudah Punya Akun</button>
              </div>

              <form v-if="authMode === 'register'" class="flex flex-col gap-3" @submit.prevent="submitRegister">
                <input v-model="regForm.name" required placeholder="Nama Lengkap Orang Tua" :class="inputCls" />
                <input v-model="regForm.email" type="email" required placeholder="Email aktif (mis. nama@gmail.com)" :class="inputCls" />
                <PhoneInput v-model="regForm.phone" required placeholder="Nomor WhatsApp" />
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                  <input v-model="regForm.password" type="password" required minlength="8" placeholder="Kata Sandi (min. 8 karakter)" :class="inputCls" />
                  <input v-model="regForm.password_confirmation" type="password" required minlength="8" placeholder="Ulangi Kata Sandi" :class="inputCls" />
                </div>
                <TurnstileWidget ref="turnstile" v-model="regForm.cf_turnstile_response" />
                <button type="submit" :disabled="authBusy" class="min-h-[46px] rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white shadow hover:bg-blue-700 disabled:opacity-60">
                  {{ authBusy ? 'Membuat Akun…' : 'Buat Akun & Lanjut Bayar' }}
                </button>
              </form>

              <form v-else class="flex flex-col gap-3" @submit.prevent="submitLogin">
                <input v-model="loginForm.email" type="email" required placeholder="Email Orang Tua" :class="inputCls" />
                <input v-model="loginForm.password" type="password" required placeholder="Kata Sandi" :class="inputCls" />
                <button type="submit" :disabled="authBusy" class="min-h-[46px] rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white shadow hover:bg-blue-700 disabled:opacity-60">
                  {{ authBusy ? 'Memverifikasi…' : 'Masuk & Lanjut Bayar' }}
                </button>
              </form>
            </template>
          </div>

          <!-- ================= TAHAP 4: PROMO & BAYAR INSTAN MIDTRANS ================= -->
          <div v-else class="flex flex-col gap-4">
            <div>
              <h2 class="text-lg font-extrabold text-[#0B2A5B]">4. Ringkasan Biaya &amp; Pembayaran Midtrans</h2>
              <p class="text-xs text-slate-500">Verifikasi otomatis via QRIS atau Virtual Account — kuitansi PDF langsung terbit saat lunas.</p>
            </div>

            <!-- Order Summary -->
            <div class="flex flex-col gap-2 rounded-2xl border border-slate-200 bg-[#FAF8F4] p-4 text-xs">
              <div class="flex justify-between gap-2"><span class="text-slate-500">Siswa</span><b class="text-[#0B2A5B]">{{ form.student_name }} ({{ form.education_level.toUpperCase() }}<template v-if="form.origin_class"> • {{ form.origin_class }}</template>)</b></div>
              <div class="flex justify-between gap-2"><span class="text-slate-500">Sekolah</span><span class="font-semibold text-slate-700">{{ form.origin_school }}</span></div>
              <div class="flex justify-between gap-2"><span class="text-slate-500">Program &amp; Cabang</span><b class="text-[#0B2A5B]">{{ selectedProgram?.name }} • {{ selectedBranch?.name }}</b></div>
              <div v-if="createdInvoice" class="flex justify-between gap-2"><span class="text-slate-500">Nomor Invoice</span><span class="font-mono font-bold text-blue-800">{{ createdInvoice.number }}</span></div>
              <div class="mt-1 flex items-baseline justify-between border-t border-stone-200 pt-2">
                <span class="font-bold text-slate-700">Total Pembayaran</span>
                <div class="text-right">
                  <span v-if="createdInvoice?.discount_amount > 0" class="mr-2 text-[11px] text-slate-400 line-through">{{ formatRupiah(createdInvoice.subtotal) }}</span>
                  <b class="text-lg font-extrabold text-[#1D4ED8]">{{ formatRupiah(createdInvoice ? createdInvoice.amount : selectedProgram?.price) }}</b>
                </div>
              </div>
            </div>

            <!-- Pre-Invoice Confirmation -->
            <template v-if="!createdInvoice">
              <label class="flex flex-col gap-1">
                <span :class="labelCls">Kode Promo / Voucher (Opsional)</span>
                <input v-model="voucherInput" type="text" placeholder="mis. EARLYBIRD10 atau SIBLING20" class="uppercase" :class="inputCls" />
              </label>

              <label class="flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-white p-3.5">
                <input v-model="form.consent" type="checkbox" class="mt-1 h-4 w-4 shrink-0" />
                <span class="text-xs leading-relaxed text-slate-600">
                  Saya menyetujui pendaftaran program langsung, <RouterLink to="/kebijakan-privasi" class="font-semibold text-blue-700 underline">Kebijakan Privasi (UU PDP)</RouterLink>, dan <RouterLink to="/syarat-ketentuan" class="font-semibold text-blue-700 underline">Syarat &amp; Ketentuan</RouterLink> After Schola.
                </span>
              </label>

              <button
                type="button"
                :disabled="creatingInvoice"
                class="min-h-[48px] w-full rounded-full bg-[#0B2A5B] px-6 text-sm font-extrabold text-white shadow-md hover:bg-[#1D4ED8] disabled:opacity-60"
                @click="createDirectInvoice"
              >
                {{ creatingInvoice ? 'Menerbitkan Tagihan…' : 'Terbitkan Tagihan & Pilih Pembayaran Midtrans' }}
              </button>
            </template>

            <!-- Active Invoice -> Apply Voucher & Midtrans Checkout -->
            <template v-else>
              <p v-if="reusedExistingInvoice" class="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-xs font-semibold text-amber-950">
                Tagihan pendaftaran yang belum dibayar sebelumnya otomatis dibuka kembali agar tidak terjadi tagihan ganda.
              </p>
              <div v-if="createdInvoice.voucher_code" class="flex items-center justify-between rounded-xl bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-900">
                <span>Promo aktif: <b>{{ createdInvoice.voucher_code }}</b> (Hemat {{ formatRupiah(createdInvoice.discount_amount) }})</span>
                <button v-if="!checkoutTx" type="button" :disabled="voucherBusy" class="font-bold text-red-700 hover:underline" @click="removeVoucherCode">Lepas</button>
              </div>
              <form v-else-if="!checkoutTx" class="flex gap-2" @submit.prevent="applyVoucherCode">
                <input v-model="voucherInput" type="text" placeholder="Masukkan kode voucher promo..." class="min-h-[42px] flex-1 rounded-xl border border-slate-300 px-3 text-xs uppercase" />
                <button type="submit" :disabled="voucherBusy" class="min-h-[42px] rounded-xl border border-blue-300 bg-blue-50 px-4 text-xs font-bold text-blue-800 hover:bg-blue-100 disabled:opacity-60">Pakai Promo</button>
              </form>
              <p v-if="voucherError" class="text-xs font-semibold text-red-600">{{ voucherError }}</p>

              <!-- Choose Midtrans Channel -->
              <template v-if="!checkoutTx">
                <div class="flex flex-col gap-2">
                  <span :class="labelCls">Metode Pembayaran Instan (Midtrans • {{ gatewayMeta.mode }})</span>
                  <label
                    v-for="ch in CHANNELS"
                    :key="ch.value"
                    class="flex min-h-[46px] cursor-pointer items-center gap-3 rounded-xl border px-3.5 py-2 text-xs font-bold transition"
                    :class="selectedChannel === ch.value ? 'border-[#1D4ED8] bg-blue-50 text-blue-900' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                  >
                    <input v-model="selectedChannel" type="radio" :value="ch.value" class="sr-only" />
                    <span class="material-symbols-outlined text-[20px]" aria-hidden="true">{{ ch.icon }}</span>
                    <span>{{ ch.label }}</span>
                  </label>
                </div>

                <button
                  type="button"
                  :disabled="checkoutBusy"
                  class="min-h-[50px] w-full rounded-full bg-[#1D4ED8] px-6 text-sm font-extrabold text-white shadow-lg hover:bg-blue-700 disabled:opacity-60"
                  @click="startMidtransCheckout"
                >
                  {{ checkoutBusy ? 'Membuka Midtrans…' : 'Bayar Sekarang (' + formatRupiah(createdInvoice.amount) + ')' }}
                </button>

                <div class="flex flex-col items-center gap-1 pt-1 text-center">
                  <RouterLink
                    to="/portal/tagihan"
                    class="inline-flex min-h-[42px] w-full items-center justify-center gap-1.5 rounded-full border border-slate-300 bg-white px-5 text-xs font-bold text-slate-700 hover:bg-slate-50"
                  >
                    <span class="material-symbols-outlined text-[17px]" aria-hidden="true">upload_file</span>
                    <span>Atau Bayar via Transfer Manual (Unggah Bukti di Halaman Tagihan) →</span>
                  </RouterLink>
                  <span class="text-[11px] text-slate-500">Kode Siswa &amp; PIN Portal Belajar aktif setelah pembayaran lunas dan masuk kelas.</span>
                </div>
              </template>

              <!-- Active Midtrans Transaction Status -->
              <div v-else class="flex flex-col gap-3 rounded-2xl border border-blue-200 bg-blue-50/60 p-4 text-center">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Order ID: {{ checkoutTx.order_id }}</p>
                <p class="text-2xl font-extrabold text-[#0B2A5B]">{{ formatRupiah(checkoutTx.gross_amount) }}</p>
                <div v-if="checkoutTx.payment_code" class="rounded-xl border border-slate-200 bg-white p-3">
                  <p class="text-[11px] font-bold uppercase text-slate-500">{{ checkoutTx.payment_type === 'qris' ? 'Kode QRIS' : 'Nomor Virtual Account' }}</p>
                  <p class="mt-1 break-all font-mono text-sm font-bold text-slate-900">{{ checkoutTx.payment_code }}</p>
                </div>

                <div v-if="!checkoutTx.is_mock" class="flex flex-col gap-2">
                  <a v-if="checkoutTx.redirect_url" :href="checkoutTx.redirect_url" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center justify-center rounded-full bg-[#1D4ED8] px-5 text-sm font-bold text-white">Buka Halaman Midtrans Snap</a>
                  <button type="button" :disabled="syncBusy" class="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-full bg-emerald-600 px-5 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-60" @click="syncLiveMidtrans(true)">
                    <span class="material-symbols-outlined text-[18px]">sync</span>
                    <span>{{ syncBusy ? 'Memeriksa Midtrans…' : 'Cek & Verifikasi Status Lunas' }}</span>
                  </button>
                </div>
                <button v-else type="button" :disabled="simulateBusy" class="min-h-[46px] rounded-full bg-emerald-600 px-6 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-60" @click="simulateMockSettlement">
                  {{ simulateBusy ? 'Memverifikasi…' : 'Simulasikan Pembayaran Lunas (Mode Mock)' }}
                </button>
                <button
                  type="button"
                  :disabled="cancelingTx"
                  class="min-h-[40px] rounded-full border border-red-200 bg-white px-4 text-xs font-bold text-red-700 hover:bg-red-50 disabled:opacity-60"
                  @click="cancelMidtransCheckout"
                >
                  {{ cancelingTx ? 'Membatalkan…' : 'Batalkan Kode Bayar & Ganti Metode' }}
                </button>
              </div>
            </template>
          </div>

          <!-- Footer Navigation for Steps 1–3 -->
          <div v-if="step < 4" class="mt-6 flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
            <button
              v-if="step > 1"
              type="button"
              class="inline-flex min-h-[46px] items-center rounded-full border border-slate-300 bg-white px-5 text-sm font-bold text-slate-700 hover:bg-slate-50"
              @click="prevStep"
            >
              ← Kembali
            </button>
            <div v-else></div>

            <button
              v-if="step < 3 || parentReady"
              type="button"
              class="inline-flex min-h-[46px] items-center gap-1.5 rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white shadow-md hover:bg-blue-700"
              @click="nextStep"
            >
              <span>Lanjut ke Tahap {{ step + 1 }}</span>
              <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_forward</span>
            </button>
          </div>
        </div>
      </template>
    </main>
  </div>
</template>
