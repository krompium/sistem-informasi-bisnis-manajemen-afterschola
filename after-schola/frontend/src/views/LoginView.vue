<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
import { computed, onBeforeUnmount, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { useAuthStore } from '@/stores/auth'
import GoogleSignInButton from '@/components/GoogleSignInButton.vue'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()

const email = ref('')
const password = ref('')
const remember = ref(false)
const showPassword = ref(false)
const errorMessage = ref('')
const errorCode = ref('')
const recoveryBusy = ref(false)
const recoverySentMessage = ref('')
const retrySeconds = ref(0)
let retryTimer = null

const sessionEndedNotice = computed(() => route.query.reason === 'session_ended')

const decorIcons = [
  'code', 'smart_toy', 'school', 'lightbulb', 'memory', 'settings',
  'terminal', 'laptop_mac', 'science', 'psychology', 'hub', 'biotech',
  'precision_manufacturing', 'menu_book', 'developer_board', 'calculate',
  'deployed_code', 'draw', 'code', 'smart_toy', 'school', 'lightbulb',
  'memory', 'settings', 'terminal', 'laptop_mac', 'science', 'psychology',
  'hub', 'biotech', 'precision_manufacturing', 'menu_book', 'developer_board',
  'calculate', 'deployed_code', 'draw',
]

function startRetryCountdown(seconds) {
  clearInterval(retryTimer)
  retrySeconds.value = Math.max(0, Math.ceil(Number(seconds) || 0))
  if (retrySeconds.value <= 0) return
  retryTimer = setInterval(() => {
    if (retrySeconds.value <= 1) {
      retrySeconds.value = 0
      clearInterval(retryTimer)
    } else {
      retrySeconds.value -= 1
    }
  }, 1000)
}

function onGoogleSuccess() {
  errorMessage.value = ''
  errorCode.value = ''
  const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : auth.homeRoute
  if (auth.needsProfileCompletion) {
    router.push({ name: 'auth.complete-profile', query: redirect ? { redirect } : undefined })
    return
  }
  router.push(redirect)
}

async function sendSetPasswordLink() {
  const targetEmail = email.value.trim().toLowerCase()
  if (!targetEmail) return
  recoveryBusy.value = true
  recoverySentMessage.value = ''
  try {
    const { data } = await api.post('/forgot-password', { email: targetEmail })
    recoverySentMessage.value = data?.message || 'Tautan buat kata sandi telah dikirim ke ' + targetEmail + '. Periksa Inbox atau folder Spam Anda.'
  } catch (err) {
    recoverySentMessage.value = apiErrorMessage(err, 'Gagal mengirim tautan atur kata sandi.')
  } finally {
    recoveryBusy.value = false
  }
}

async function handleSubmit() {
  errorMessage.value = ''
  errorCode.value = ''
  recoverySentMessage.value = ''
  try {
    await auth.login(email.value, password.value)
    const redirect =
      typeof route.query.redirect === 'string' ? route.query.redirect : auth.homeRoute
    if (auth.needsProfileCompletion) {
      router.push({ name: 'auth.complete-profile', query: redirect ? { redirect } : undefined })
      return
    }
    router.push(redirect)
  } catch (err) {
    const res = err?.response
    errorCode.value = String(res?.data?.code || '')
    if (res?.status === 422) {
      const errors = res.data?.errors ?? {}
      errorMessage.value = res.data?.message || errors.email?.[0] || 'Email atau kata sandi salah.'
    } else if (res?.status === 401) {
      errorMessage.value = 'Email atau kata sandi salah.'
    } else if (res?.status === 429) {
      const secs = Number(res.headers?.['retry-after'] || res.data?.retry_after || 60)
      startRetryCountdown(secs)
      errorMessage.value = 'Terlalu banyak percobaan login. Tunggu beberapa saat lalu coba lagi.'
    } else {
      errorMessage.value = 'Tidak dapat terhubung ke server. Coba lagi.'
    }
  }
}

onBeforeUnmount(() => clearInterval(retryTimer))
</script>

<template>
  <div class="flex h-screen min-h-screen w-full flex-col overflow-hidden bg-white md:flex-row">
    <div
      class="relative hidden select-none flex-col justify-between overflow-hidden bg-[#0B2A5B] p-8 text-white md:flex md:w-[42%] lg:w-[45%] lg:p-12"
    >
      <div
        class="pointer-events-none absolute inset-0 grid -rotate-6 scale-110 grid-cols-6 gap-6 p-6 text-white opacity-10"
      >
        <span
          v-for="(ic, i) in decorIcons"
          :key="i"
          class="material-symbols-outlined text-4xl"
          >{{ ic }}</span
        >
      </div>

      <div class="relative z-10 flex items-center gap-2.5">
        <div
          class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/10 px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider text-blue-100 backdrop-blur-md"
        >
          <span class="h-2 w-2 animate-pulse rounded-full bg-amber-400"></span>
          <span>After Schola • Platform Operasional</span>
        </div>
      </div>

      <div class="relative z-10 my-auto py-8">
        <div class="mb-6 inline-flex rounded-2xl bg-white px-4 py-3 shadow-lg">
          <BrandLogo variant="full" size="h-20" />
        </div>
        <h2 class="mb-4 font-headline-xl text-3xl font-extrabold leading-tight text-white lg:text-4xl">
          Membangun Generasi Cerdas Digital
        </h2>
        <p class="max-w-md font-body-md text-base leading-relaxed text-blue-200">
          Platform terpadu absensi, jadwal mentoring, dan pelaporan operasional sekolah After Schola
          seluruh Indonesia.
        </p>
      </div>

      <div
        class="relative z-10 flex items-center gap-6 border-t border-white/10 pt-4 text-xs text-blue-200"
      >
        <div class="flex items-center gap-1.5">
          <span class="material-symbols-outlined text-base text-emerald-400">verified</span>
          <span>Geofence Validated</span>
        </div>
        <div class="flex items-center gap-1.5">
          <span class="material-symbols-outlined text-base text-amber-400">bolt</span>
          <span>Cepat &amp; Ringan</span>
        </div>
        <div class="flex items-center gap-1.5">
          <span class="material-symbols-outlined text-base text-blue-300">lock</span>
          <span>TLS 256-bit</span>
        </div>
      </div>
    </div>

    <div
      class="flex h-full w-full flex-col justify-between overflow-y-auto bg-white p-6 sm:p-10 md:w-[58%] md:p-12 lg:w-[55%] lg:p-16 xl:p-20"
    >
      <div class="flex w-full items-center justify-between">
        <RouterLink to="/" class="flex items-center gap-2.5">
          <BrandLogo />
          <div class="flex flex-col leading-tight">
            <span class="text-[15px] font-bold tracking-tight text-[#0B2A5B]">AFTER SCHOLA</span>
            <span class="text-[9px] uppercase tracking-[0.2em] text-slate-400">Operational</span>
          </div>
        </RouterLink>
        <RouterLink to="/" class="text-xs font-semibold text-slate-500 hover:text-[#0B2A5B]">← Beranda</RouterLink>
      </div>

      <div class="mx-auto my-auto w-full max-w-md py-8">
        <h1 class="font-headline-xl text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">
          Login
        </h1>
        <p class="mb-6 mt-2 font-body-md text-sm text-slate-500">
          Masuk untuk mengakses dashboard sesuai peranmu
        </p>

        <p
          v-if="sessionEndedNotice"
          class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-semibold text-amber-950"
          role="status"
        >
          Sesi Anda telah keluar dari tab lain. Silakan masuk kembali untuk melanjutkan.
        </p>

        <GoogleSignInButton class="mb-5" @success="onGoogleSuccess" @error="errorMessage = $event" />

        <div class="mb-5 flex items-center gap-3 text-xs font-semibold text-slate-400">
          <span class="h-px flex-1 bg-slate-200"></span>
          <span>atau masuk dengan email &amp; password</span>
          <span class="h-px flex-1 bg-slate-200"></span>
        </div>

        <form class="space-y-5" @submit.prevent="handleSubmit">
          <div>
            <label
              class="mb-2 block font-label-md text-xs font-semibold uppercase tracking-wider text-slate-700"
              for="email"
              >Email</label
            >
            <input
              id="email"
              v-model="email"
              type="email"
              required
              autocomplete="email"
              placeholder="nama@gmail.com"
              class="w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm transition-all placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100"
            />
          </div>

          <div>
            <label
              class="mb-2 block font-label-md text-xs font-semibold uppercase tracking-wider text-slate-700"
              for="password"
              >Password</label
            >
            <div class="relative">
              <input
                id="password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="current-password"
                placeholder="••••••••"
                class="w-full rounded-lg border border-slate-300 bg-white px-4 py-3 pr-11 text-sm text-slate-800 shadow-sm transition-all placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100"
              />
              <button
                type="button"
                :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 transition-colors hover:text-blue-600 focus:outline-none"
                @click="showPassword = !showPassword"
              >
                <span class="material-symbols-outlined text-[20px]">{{
                  showPassword ? 'visibility_off' : 'visibility'
                }}</span>
              </button>
            </div>
          </div>

          <!-- Guided recovery box for Google-only / Password-not-set accounts (M-01) -->
          <div
            v-if="errorCode === 'GOOGLE_ONLY_ACCOUNT' || errorCode === 'PASSWORD_NOT_SET'"
            class="flex flex-col gap-2.5 rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-950"
            role="alert"
          >
            <div class="flex items-start gap-2">
              <span class="material-symbols-outlined mt-0.5 text-[18px] text-amber-700">info</span>
              <span class="font-semibold leading-relaxed">{{ errorMessage }}</span>
            </div>
            <div class="flex flex-wrap gap-2">
              <button
                type="button"
                :disabled="recoveryBusy"
                class="inline-flex min-h-[38px] items-center gap-1 rounded-full bg-[#0B2A5B] px-4 text-xs font-bold text-white hover:bg-[#1D4ED8] disabled:opacity-60"
                @click="sendSetPasswordLink"
              >
                <span>{{ recoveryBusy ? 'Mengirim…' : 'Kirim Tautan Buat Kata Sandi ke Email Ini' }}</span>
              </button>
            </div>
            <p v-if="recoverySentMessage" class="rounded-lg bg-emerald-50 px-2.5 py-2 font-semibold text-emerald-800">
              {{ recoverySentMessage }}
            </p>
          </div>

          <p
            v-else-if="errorMessage"
            class="flex items-center gap-2 rounded-lg bg-error-container px-3 py-2 text-sm text-on-error-container"
            role="alert"
          >
            <span class="material-symbols-outlined text-[18px]">error</span>
            <span>
              {{ errorMessage }}
              <template v-if="retrySeconds > 0"> ({{ retrySeconds }} dtk)</template>
            </span>
          </p>

          <div class="flex items-center justify-between pt-1 text-sm">
            <label class="flex cursor-pointer select-none items-center gap-2 text-slate-600">
              <input
                v-model="remember"
                type="checkbox"
                class="h-4 w-4 cursor-pointer rounded border-slate-300 text-blue-600 focus:ring-0"
              />
              <span>Ingat saya</span>
            </label>
            <RouterLink
              :to="{ name: 'public.forgot-password' }"
              class="font-label-sm font-semibold text-blue-600 transition-colors hover:text-blue-700"
            >
              Lupa Password?
            </RouterLink>
          </div>

          <button
            type="submit"
            :disabled="auth.loading || retrySeconds > 0"
            class="mt-6 flex w-full items-center justify-center gap-2 rounded-full bg-[#1D4ED8] px-6 py-3.5 text-sm font-semibold text-white shadow-md transition-all duration-200 hover:bg-blue-700 hover:shadow-lg active:scale-[0.99] disabled:opacity-60"
          >
            <template v-if="auth.loading">
              <span class="material-symbols-outlined animate-spin text-[18px]">progress_activity</span>
              <span>Memverifikasi Akses...</span>
            </template>
            <template v-else-if="retrySeconds > 0">
              <span>Tunggu {{ retrySeconds }} detik…</span>
            </template>
            <template v-else>
              <span>Login</span>
              <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
            </template>
          </button>

          <p class="pt-1 text-center text-sm text-slate-600">
            Orang tua baru? <RouterLink to="/daftar" class="font-bold text-blue-600 hover:underline">Buat akun gratis</RouterLink>
          </p>
          <p class="pt-1 text-center font-body-sm text-xs text-slate-400">
            Sistem mendeteksi peran akun secara otomatis (Orang Tua / Trainer / HR / Keuangan / Management / Developer)
          </p>
        </form>
      </div>

      <div class="w-full border-t border-slate-100 pt-6 text-center sm:text-left">
        <p class="font-body-sm text-xs text-slate-400">© 2026 Tim Website After Schola</p>
      </div>
    </div>
  </div>
</template>
