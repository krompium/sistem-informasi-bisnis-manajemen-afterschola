<script setup>
// Atur / reset password lewat tautan email (token + email di query) dengan pemulihan 1-klik bila token kedaluwarsa (MF-04).
import BrandLogo from '@/components/BrandLogo.vue'
import { onBeforeUnmount, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'

const route = useRoute()
const token = String(route.query.token ?? '')
const email = String(route.query.email ?? '').trim().toLowerCase()

const form = reactive({ password: '', password_confirmation: '' })
const saving = ref(false)
const done = ref(false)
const formError = ref('')
const tokenInvalid = ref(false)
const fieldErrors = ref({})
const resending = ref(false)
const resentMessage = ref('')
const cooldown = ref(0)
let timer = null

function startCooldown() {
  clearInterval(timer)
  cooldown.value = 60
  timer = setInterval(() => {
    if (cooldown.value <= 1) {
      cooldown.value = 0
      clearInterval(timer)
    } else {
      cooldown.value -= 1
    }
  }, 1000)
}

async function resendResetLink() {
  if (!email || cooldown.value > 0) return
  resending.value = true
  resentMessage.value = ''
  try {
    const { data } = await api.post('/forgot-password', { email })
    resentMessage.value = data?.message || 'Tautan baru telah dikirim ke ' + email + '. Silakan cek Inbox/Spam.'
    startCooldown()
  } catch (err) {
    resentMessage.value = apiErrorMessage(err, 'Gagal mengirim ulang tautan reset.')
  } finally {
    resending.value = false
  }
}

async function submit() {
  saving.value = true
  formError.value = ''
  tokenInvalid.value = false
  fieldErrors.value = {}
  try {
    await api.post('/reset-password', { token, email, ...form })
    done.value = true
  } catch (err) {
    const res = err?.response
    if (res?.status === 422) {
      fieldErrors.value = res.data?.errors ?? {}
      formError.value = apiErrorMessage(err, 'Tautan tidak valid atau sudah kedaluwarsa.')
      if (!fieldErrors.value.password) {
        tokenInvalid.value = true
      }
    } else {
      formError.value = apiErrorMessage(err, 'Gagal menyimpan password. Coba lagi.')
    }
  } finally {
    saving.value = false
  }
}

onBeforeUnmount(() => clearInterval(timer))

const inputCls =
  'rounded-lg border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 shadow-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100'
</script>

<template>
  <div class="flex min-h-screen w-full flex-col bg-white">
    <header class="flex items-center justify-between px-6 py-5 sm:px-10">
      <RouterLink to="/" class="flex items-center gap-2.5">
        <BrandLogo />
        <span class="text-[15px] font-bold tracking-tight text-[#0B2A5B]">AFTER SCHOLA</span>
      </RouterLink>
      <RouterLink :to="{ name: 'login' }" class="text-xs font-semibold text-slate-600 hover:text-[#0B2A5B]">← Kembali ke Login</RouterLink>
    </header>

    <main class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center px-6 pb-16 sm:px-0">
      <div v-if="done" class="flex flex-col items-center gap-space-md rounded-2xl bg-surface-container-lowest p-space-xl text-center shadow-sm">
        <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#D1FAE5] text-[#065F46]">
          <span class="material-symbols-outlined text-[30px]">check_circle</span>
        </div>
        <h1 class="font-headline-lg text-headline-lg font-bold text-on-surface">Password Tersimpan</h1>
        <p class="font-body-md text-body-md text-on-surface-variant">Silakan masuk dengan password baru Anda.</p>
        <RouterLink :to="{ name: 'login' }" class="rounded-full bg-[#1D4ED8] px-6 py-3 text-sm font-semibold text-white shadow-md hover:bg-blue-700">Masuk</RouterLink>
      </div>

      <form v-else class="flex flex-col gap-space-md" @submit.prevent="submit">
        <div>
          <h1 class="font-headline-xl text-3xl font-extrabold tracking-tight text-slate-900">Atur Password</h1>
          <p class="mt-2 font-body-md text-sm text-slate-500">
            Buat password baru<template v-if="email"> untuk <b>{{ email }}</b></template>.
          </p>
        </div>

        <div v-if="!token || !email" class="flex flex-col gap-2 rounded-xl bg-error-container px-4 py-3 text-sm text-on-error-container">
          <span>Tautan tidak lengkap. Buka kembali tautan dari email Anda atau minta tautan baru.</span>
          <RouterLink :to="{ name: 'public.forgot-password' }" class="self-start rounded-full bg-[#0B2A5B] px-4 py-1.5 text-xs font-bold text-white">
            Minta Tautan Baru
          </RouterLink>
        </div>

        <div v-else-if="formError" class="flex flex-col gap-2.5 rounded-xl bg-error-container px-4 py-3 text-sm text-on-error-container" role="alert">
          <div class="flex items-start gap-2">
            <span class="material-symbols-outlined mt-0.5 text-[18px]">error</span>
            <span>{{ formError }}</span>
          </div>
          <div v-if="tokenInvalid && email" class="flex flex-wrap items-center gap-2 pt-1">
            <button
              type="button"
              :disabled="resending || cooldown > 0"
              class="min-h-[38px] rounded-full bg-[#0B2A5B] px-4 text-xs font-bold text-white hover:bg-[#1D4ED8] disabled:opacity-60"
              @click="resendResetLink"
            >
              {{ resending ? 'Mengirim…' : cooldown > 0 ? 'Kirim Ulang (' + cooldown + ' dtk)' : 'Kirim Ulang Tautan Reset ke ' + email }}
            </button>
          </div>
          <p v-if="resentMessage" class="rounded-lg bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800">
            {{ resentMessage }}
          </p>
        </div>

        <label class="flex flex-col gap-1">
          <span class="font-label-md text-xs font-semibold uppercase tracking-wider text-slate-700">Password Baru</span>
          <input v-model="form.password" type="password" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter" :class="inputCls" />
          <span v-if="fieldErrors.password" class="font-body-sm text-xs text-error">{{ fieldErrors.password[0] }}</span>
        </label>

        <label class="flex flex-col gap-1">
          <span class="font-label-md text-xs font-semibold uppercase tracking-wider text-slate-700">Ulangi Password</span>
          <input v-model="form.password_confirmation" type="password" required minlength="8" autocomplete="new-password" :class="inputCls" />
        </label>

        <button
          type="submit"
          :disabled="saving || !token || !email"
          class="mt-2 flex w-full items-center justify-center gap-2 rounded-full bg-[#1D4ED8] px-6 py-3.5 text-sm font-semibold text-white shadow-md transition-all hover:bg-blue-700 disabled:opacity-60"
        >
          <span v-if="saving" class="material-symbols-outlined animate-spin text-[18px]">progress_activity</span>
          <span>{{ saving ? 'Menyimpan…' : 'Simpan Password' }}</span>
        </button>
      </form>
    </main>
  </div>
</template>
