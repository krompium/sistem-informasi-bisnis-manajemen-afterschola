<script setup>
// Guided Post-Google Onboarding (/lengkapi-profil):
// Captures required WhatsApp number + UU PDP consent + optional first password, then guides parent to chosen goal.
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BrandLogo from '@/components/BrandLogo.vue'
import PhoneInput from '@/components/PhoneInput.vue'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()

const errorMessage = ref('')
const fieldErrors = ref({})

const hasExplicitRedirect = typeof route.query.redirect === 'string' && route.query.redirect.length > 0
const nextGoal = ref('portal')

const GOALS = [
  { value: 'trial', icon: 'event_available', title: 'Daftar Trial Kelas Gratis', desc: 'Coba 1 sesi gratis & dapatkan evaluasi level anak.' },
  { value: 'direct', icon: 'bolt', title: 'Daftar Program Langsung', desc: 'Langsung pilih program & bayar instan via Midtrans.' },
  { value: 'portal', icon: 'family_restroom', title: 'Masuk Portal Orang Tua', desc: 'Lihat beranda, jadwal, materi LMS, & tagihan.' },
]

const form = reactive({
  name: auth.user?.name || '',
  phone: auth.user?.phone || '',
  password: '',
  password_confirmation: '',
  consent: false,
})

function resolveDestination() {
  if (nextGoal.value === 'trial') return '/daftar-trial'
  if (nextGoal.value === 'direct') return '/daftar-program'
  return hasExplicitRedirect ? String(route.query.redirect) : auth.homeRoute
}

async function handleSubmit() {
  errorMessage.value = ''
  fieldErrors.value = {}
  const payload = {
    name: form.name,
    phone: form.phone,
    consent: form.consent,
  }
  if (form.password) {
    payload.password = form.password
    payload.password_confirmation = form.password_confirmation
  }

  try {
    await auth.completeProfile(payload)
    toast.success('Profil lengkap! Selamat datang di After Schola.')
    router.push(resolveDestination())
  } catch (err) {
    if (err?.response?.status === 422) {
      fieldErrors.value = err.response.data?.errors ?? {}
    }
    errorMessage.value = apiErrorMessage(err, 'Gagal menyimpan profil. Periksa kembali isian Anda.')
  }
}

async function handleLogout() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="min-h-screen bg-[#FAF8F4]">
    <header class="border-b border-stone-200 bg-white">
      <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3.5">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold text-[#0B2A5B]">
          <BrandLogo />
          <span>AFTER SCHOLA</span>
        </RouterLink>
        <button
          type="button"
          class="min-h-[44px] rounded-full px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100"
          @click="handleLogout"
        >
          Keluar / Ganti Akun
        </button>
      </div>
    </header>

    <main class="mx-auto max-w-lg px-4 py-10">
      <div class="flex flex-col gap-5 rounded-3xl border border-stone-200 bg-white p-6 shadow-md sm:p-8">
        <div>
          <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700">Langkah Terakhir • Akun Google Terhubung</span>
          <h1 class="mt-2 text-2xl font-extrabold text-[#0B2A5B]">Selamat Datang di After Schola!</h1>
          <p class="mt-1 text-sm text-slate-600">
            Akun <b>{{ auth.user?.email }}</b> terverifikasi. Lengkapi WhatsApp aktif dan persetujuan privasi UU PDP agar kami dapat mengirim pengingat jadwal &amp; raport anak.
          </p>
        </div>

        <form class="flex flex-col gap-4" @submit.prevent="handleSubmit">
          <label class="flex flex-col gap-1">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-700">Nama Lengkap Orang Tua/Wali</span>
            <input
              v-model="form.name"
              type="text"
              required
              autocomplete="name"
              placeholder="Nama lengkap"
              class="min-h-[46px] rounded-xl border border-slate-300 px-3.5 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100"
            />
            <span v-if="fieldErrors.name" class="text-xs text-red-600">{{ fieldErrors.name[0] }}</span>
          </label>

          <div class="flex flex-col gap-1">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-700">Nomor WhatsApp Aktif</span>
            <PhoneInput v-model="form.phone" required />
            <span class="text-[11px] text-slate-500">Digunakan untuk konfirmasi jadwal trial, kelas, dan notifikasi tagihan.</span>
            <span v-if="fieldErrors.phone" class="text-xs text-red-600">{{ fieldErrors.phone[0] }}</span>
          </div>

          <details v-if="!auth.hasPassword" class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5">
            <summary class="cursor-pointer text-xs font-bold text-[#0B2A5B]">
              Buat Kata Sandi Akun (Opsional — agar bisa masuk dengan Email &amp; Password juga)
            </summary>
            <div class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
              <input
                v-model="form.password"
                type="password"
                minlength="8"
                autocomplete="new-password"
                placeholder="Kata sandi (min. 8 karakter)"
                class="min-h-[42px] rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-800"
              />
              <input
                v-model="form.password_confirmation"
                type="password"
                minlength="8"
                autocomplete="new-password"
                placeholder="Ulangi kata sandi"
                class="min-h-[42px] rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-800"
              />
            </div>
            <span v-if="fieldErrors.password" class="mt-1 block text-xs text-red-600">{{ fieldErrors.password[0] }}</span>
          </details>

          <div class="flex flex-col gap-2">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-700">Langkah Pertama Anda Setelah Ini</span>
            <div class="grid grid-cols-1 gap-2">
              <label
                v-for="g in GOALS"
                :key="g.value"
                class="flex cursor-pointer items-center gap-3 rounded-2xl border p-3 text-left transition"
                :class="nextGoal === g.value ? 'border-[#1D4ED8] bg-blue-50/80 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:bg-slate-50'"
              >
                <input v-model="nextGoal" type="radio" name="next_goal" :value="g.value" class="sr-only" />
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-100 text-[#0B2A5B]">
                  <span class="material-symbols-outlined text-[20px]" aria-hidden="true">{{ g.icon }}</span>
                </span>
                <span class="flex flex-col">
                  <b class="text-xs text-[#0B2A5B]">{{ g.title }}</b>
                  <span class="text-[11px] text-slate-500">{{ g.desc }}</span>
                </span>
              </label>
            </div>
          </div>

          <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50 p-3.5">
            <input v-model="form.consent" type="checkbox" class="mt-1 h-4 w-4 shrink-0" />
            <span class="text-xs leading-relaxed text-slate-700">
              Saya menyatakan sebagai orang tua/wali sah dan menyetujui
              <RouterLink to="/kebijakan-privasi" class="font-semibold text-blue-700 underline">Kebijakan Privasi (UU PDP No. 27 Tahun 2022)</RouterLink>
              serta
              <RouterLink to="/syarat-ketentuan" class="font-semibold text-blue-700 underline">Syarat &amp; Ketentuan</RouterLink>
              After Schola.
            </span>
          </label>
          <span v-if="fieldErrors.consent" class="-mt-2 text-xs text-red-600">{{ fieldErrors.consent[0] }}</span>

          <p v-if="errorMessage" class="rounded-xl bg-red-50 px-3.5 py-2.5 text-sm text-red-700" role="alert">
            {{ errorMessage }}
          </p>

          <button
            type="submit"
            :disabled="auth.loading"
            class="min-h-[48px] rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white shadow-md hover:bg-blue-700 disabled:opacity-60"
          >
            {{ auth.loading ? 'Menyimpan…' : 'Simpan & Lanjutkan →' }}
          </button>
        </form>
      </div>
    </main>
  </div>
</template>
