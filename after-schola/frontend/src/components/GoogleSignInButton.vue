<script setup>
// Commercial Google Sign-In button:
// - Live mode: loads official Google Identity Services & renders official renderButton() (100% reliable on localhost & prod).
// - Mock mode: preserves safe local Gmail simulator modal (100% compatible with Vitest & offline demos).
import { nextTick, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { useAuthStore } from '@/stores/auth'

const props = defineProps({ label: { type: String, default: 'Lanjutkan dengan Google (Gmail)' } })
const emit = defineEmits(['success', 'error'])

const auth = useAuthStore()
const mode = ref('mock')
const clientId = ref('')
const liveBtnHost = ref(null)
const liveRendered = ref(false)
const modalOpen = ref(false)
const busy = ref(false)
const localError = ref('')
const mockForm = reactive({ mock_email: '', mock_name: '' })

function ensureGoogleScript() {
  return new Promise((resolve, reject) => {
    if (typeof window === 'undefined') return reject(new Error('no-window'))
    if (window.google?.accounts?.id) return resolve(window.google)
    const existing = document.querySelector('script[data-google-gsi]')
    if (existing) {
      existing.addEventListener('load', () => resolve(window.google))
      existing.addEventListener('error', reject)
      return
    }
    const s = document.createElement('script')
    s.src = 'https://accounts.google.com/gsi/client'
    s.async = true
    s.defer = true
    s.setAttribute('data-google-gsi', '1')
    s.onload = () => resolve(window.google)
    s.onerror = reject
    document.head.appendChild(s)
  })
}

async function mountLiveGoogleButton() {
  if (typeof window === 'undefined' || mode.value !== 'live' || !clientId.value) return
  try {
    const g = await ensureGoogleScript()
    await nextTick()
    if (!liveBtnHost.value || !g?.accounts?.id) return
    g.accounts.id.initialize({
      client_id: clientId.value,
      ux_mode: 'popup',
      callback: async (resp) => {
        if (!resp?.credential) {
          emit('error', 'Token Google tidak diterima. Silakan coba lagi.')
          return
        }
        busy.value = true
        try {
          const user = await auth.loginWithGoogle({ id_token: resp.credential })
          emit('success', user)
        } catch (err) {
          emit('error', apiErrorMessage(err, 'Login Google gagal.'))
        } finally {
          busy.value = false
        }
      },
    })
    liveBtnHost.value.innerHTML = ''
    g.accounts.id.renderButton(liveBtnHost.value, {
      theme: 'outline',
      size: 'large',
      shape: 'pill',
      text: 'continue_with',
      logo_alignment: 'left',
      width: Math.min(380, Math.max(260, liveBtnHost.value.offsetWidth || 340)),
      locale: 'id',
    })
    liveRendered.value = true
  } catch {
    liveRendered.value = false
  }
}

onMounted(async () => {
  try {
    const { data } = await api.get('/public/auth-config')
    mode.value = data.data?.google_mode || 'mock'
    clientId.value = data.data?.google_client_id || ''
    if (mode.value === 'live' && clientId.value) {
      await mountLiveGoogleButton()
    }
  } catch {
    mode.value = 'mock'
  }
})

async function handleFallbackClick() {
  localError.value = ''
  if (mode.value === 'live' && clientId.value) {
    await mountLiveGoogleButton()
    if (!liveRendered.value) {
      emit('error', 'Gagal memuat tombol Google Sign-In. Pastikan koneksi internet aktif dan domain terdaftar di Google Cloud Console.')
    }
    return
  }
  modalOpen.value = true
}

async function submitMockGoogle() {
  localError.value = ''
  busy.value = true
  try {
    const user = await auth.loginWithGoogle({
      mock_email: mockForm.mock_email.trim(),
      mock_name: mockForm.mock_name.trim() || undefined,
    })
    modalOpen.value = false
    emit('success', user)
  } catch (err) {
    localError.value = apiErrorMessage(err, 'Gagal masuk dengan Google.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div>
    <!-- Official Google Identity Services Button (Live Mode — works reliably on localhost & production) -->
    <div v-if="mode === 'live' && clientId" class="flex flex-col items-center gap-1.5">
      <div ref="liveBtnHost" class="flex min-h-[44px] w-full items-center justify-center"></div>
      <button
        v-if="!liveRendered"
        type="button"
        :disabled="busy || auth.loading"
        class="flex min-h-[48px] w-full items-center justify-center gap-3 rounded-full border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-slate-700 shadow-xs hover:bg-slate-50 disabled:opacity-60"
        @click="handleFallbackClick"
      >
        <span>{{ busy ? 'Memverifikasi Google…' : props.label }}</span>
      </button>
    </div>

    <!-- Mock Mode Button -->
    <button
      v-else
      type="button"
      :disabled="busy || auth.loading"
      class="flex min-h-[48px] w-full items-center justify-center gap-3 rounded-full border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-slate-700 shadow-xs transition-all hover:bg-slate-50 active:scale-[0.99] disabled:opacity-60"
      @click="handleFallbackClick"
    >
      <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
        <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
        <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
        <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
        <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
      </svg>
      <span>{{ props.label }}</span>
    </button>

    <!-- Local Google Sign-In Simulator Modal (active when GOOGLE_AUTH_MODE=mock) -->
    <div v-if="modalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-[#0B2A5B]/50 p-4 backdrop-blur-sm" @click.self="modalOpen = false">
      <form class="flex w-full max-w-sm flex-col gap-3 rounded-3xl bg-white p-6 shadow-2xl" @submit.prevent="submitMockGoogle">
        <div class="flex items-start justify-between">
          <div>
            <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-[11px] font-bold uppercase text-blue-800">Google Sign-In • Mode Mock</span>
            <h2 class="mt-1 text-lg font-extrabold text-slate-900">Pilih Akun Gmail</h2>
          </div>
          <button type="button" class="rounded-full p-1.5 text-slate-400 hover:bg-slate-100" @click="modalOpen = false"><span class="material-symbols-outlined text-[20px]">close</span></button>
        </div>
        <p class="text-xs text-slate-500">Simulasi verifikasi instan akun Google. Akun baru otomatis dibuat sebagai <b>Orang Tua</b> dan langsung masuk Portal.</p>
        <input v-model="mockForm.mock_email" type="email" required placeholder="namaanda@gmail.com" class="min-h-[44px] w-full rounded-xl border border-slate-300 px-3.5 text-sm" />
        <input v-model="mockForm.mock_name" type="text" placeholder="Nama Lengkap (opsional)" class="min-h-[44px] w-full rounded-xl border border-slate-300 px-3.5 text-sm" />
        <p v-if="localError" class="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">{{ localError }}</p>
        <button type="submit" :disabled="busy" class="min-h-[46px] rounded-full bg-[#1D4ED8] px-5 text-sm font-bold text-white hover:bg-blue-700 disabled:opacity-60">
          {{ busy ? 'Memverifikasi…' : 'Lanjutkan dengan Akun Ini' }}
        </button>
      </form>
    </div>
  </div>
</template>
