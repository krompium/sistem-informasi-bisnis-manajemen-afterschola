<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { useAuthStore } from '@/stores/auth'
import GoogleSignInButton from '@/components/GoogleSignInButton.vue'
import TurnstileWidget from '@/components/TurnstileWidget.vue'
import PhoneInput from '@/components/PhoneInput.vue'

const auth = useAuthStore()
const router = useRouter()
const errorMessage = ref('')
const turnstile = ref(null)
const form = reactive({ name: '', email: '', phone: '', password: '', password_confirmation: '', cf_turnstile_response: '' })

async function handleRegister() {
  errorMessage.value = ''
  try {
    await auth.registerParent({ ...form })
    toast.success('Akun Orang Tua berhasil dibuat! Selamat datang di After Schola.')
    router.push(auth.homeRoute)
  } catch (err) {
    errorMessage.value = apiErrorMessage(err, 'Pendaftaran akun gagal. Periksa kembali isian Anda.')
    turnstile.value?.reset()
  }
}

function onGoogleSuccess() {
  if (auth.needsProfileCompletion) {
    toast.success('Akun Google terhubung! Lengkapi nomor WhatsApp & persetujuan privasi terlebih dahulu.')
    router.push({ name: 'auth.complete-profile' })
    return
  }
  toast.success('Berhasil masuk dengan akun Google!')
  router.push(auth.homeRoute)
}
</script>

<template>
  <div class="min-h-screen bg-slate-50">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold text-[#0B2A5B]">
          <BrandLogo />
          <span>AFTER SCHOLA</span>
        </RouterLink>
        <div class="flex items-center gap-2">
          <RouterLink to="/" class="rounded-full px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">← Beranda</RouterLink>
          <RouterLink to="/login" class="rounded-full px-4 py-2 text-sm font-bold text-[#1D4ED8] hover:bg-blue-50">Sudah punya akun? Masuk</RouterLink>
        </div>
      </div>
    </header>

    <main class="mx-auto max-w-md px-4 py-10">
      <div class="flex flex-col gap-5 rounded-3xl bg-white p-6 shadow-md sm:p-8">
        <div>
          <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700">Portal Orang Tua</span>
          <h1 class="mt-2 text-2xl font-extrabold text-[#0B2A5B]">Buat Akun Orang Tua</h1>
          <p class="mt-1 text-sm text-slate-600">Daftar instan dengan akun Gmail Anda untuk mendaftarkan trial anak, memantau progres, dan membayar tagihan.</p>
        </div>

        <GoogleSignInButton label="Daftar Instan dengan Google (Gmail)" @success="onGoogleSuccess" @error="errorMessage = $event" />

        <div class="flex items-center gap-3 text-xs font-semibold text-slate-400">
          <span class="h-px flex-1 bg-slate-200"></span>
          <span>atau daftar dengan email lain</span>
          <span class="h-px flex-1 bg-slate-200"></span>
        </div>

        <form class="flex flex-col gap-3" @submit.prevent="handleRegister">
          <input v-model="form.name" required placeholder="Nama Lengkap Orang Tua" class="min-h-[46px] rounded-xl border border-slate-300 px-3.5 text-sm" />
          <input v-model="form.email" type="email" required placeholder="Email (mis. nama@gmail.com)" class="min-h-[46px] rounded-xl border border-slate-300 px-3.5 text-sm" />
          <PhoneInput v-model="form.phone" required placeholder="Nomor WhatsApp (812xxxx)" />
          <input v-model="form.password" type="password" required minlength="8" placeholder="Kata Sandi (min. 8 karakter)" class="min-h-[46px] rounded-xl border border-slate-300 px-3.5 text-sm" />
          <input v-model="form.password_confirmation" type="password" required minlength="8" placeholder="Ulangi Kata Sandi" class="min-h-[46px] rounded-xl border border-slate-300 px-3.5 text-sm" />
          <TurnstileWidget ref="turnstile" v-model="form.cf_turnstile_response" />
          <p class="text-[11px] text-slate-500">Dengan mendaftar, Anda menyetujui <RouterLink to="/kebijakan-privasi" class="font-semibold text-blue-700 underline">Kebijakan Privasi</RouterLink> &amp; <RouterLink to="/syarat-ketentuan" class="font-semibold text-blue-700 underline">Syarat Ketentuan</RouterLink>.</p>
          <p v-if="errorMessage" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ errorMessage }}</p>
          <button type="submit" :disabled="auth.loading" class="mt-1 min-h-[48px] rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white shadow-md hover:bg-blue-700 disabled:opacity-60">
            {{ auth.loading ? 'Mendaftarkan…' : 'Buat Akun Sekarang' }}
          </button>
        </form>

        <p class="text-center text-xs text-slate-500">Ingin langsung mencoba kelas dulu? <RouterLink to="/daftar-trial" class="font-bold text-blue-700 hover:underline">Daftar Trial Gratis</RouterLink></p>
      </div>
    </main>
  </div>
</template>
