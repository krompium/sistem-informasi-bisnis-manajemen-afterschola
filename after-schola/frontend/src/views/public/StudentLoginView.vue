<script setup>
// Playful Kid-Friendly Student Portal Login (/masuk-siswa) using Student Code + 6-digit PIN.
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'

const router = useRouter()
const form = reactive({ student_code: '', pin: '' })
const loading = ref(false)
const error = ref('')

async function submit() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.post('/student/login', { student_code: form.student_code.trim().toUpperCase(), pin: form.pin.trim() })
    localStorage.setItem('afterschola_student_token', data.token)
    router.push('/siswa')
  } catch (err) {
    error.value = apiErrorMessage(err, 'Kode siswa atau PIN tidak cocok.')
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-gradient-to-br from-[#071D42] via-[#0B2A5B] to-[#1D4ED8] p-4">
    <div class="pointer-events-none absolute -left-20 -top-20 h-72 w-72 rounded-full bg-amber-400/20 blur-3xl"></div>
    <div class="pointer-events-none absolute -bottom-24 -right-16 h-80 w-80 rounded-full bg-sky-400/20 blur-3xl"></div>

    <div class="relative z-10 w-full max-w-md rounded-[2rem] border border-white/20 bg-white/95 p-6 shadow-2xl backdrop-blur sm:p-8">
      <div class="flex items-center justify-between">
        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-extrabold text-amber-900">
          <span>🚀</span><span>Mode Belajar Siswa</span>
        </span>
        <RouterLink to="/" class="text-xs font-bold text-blue-700 hover:underline">← Beranda</RouterLink>
      </div>

      <div class="mt-4 flex items-center gap-3">
        <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-blue-100 text-3xl shadow-inner">🤖</div>
        <div>
          <h1 class="text-2xl font-extrabold text-[#0B2A5B]">Masuk Portal Siswa</h1>
          <p class="text-xs text-slate-500">Siap lanjutkan misi proyek &amp; jadwal belajarmu hari ini?</p>
        </div>
      </div>

      <form class="mt-6 flex flex-col gap-4" @submit.prevent="submit">
        <label class="flex flex-col gap-1.5 text-xs font-extrabold text-slate-700">
          <span>Kode Siswa</span>
          <input v-model="form.student_code" required placeholder="AS-STD-0001" class="min-h-[50px] rounded-2xl border-2 border-slate-200 bg-slate-50/70 px-4 font-mono text-base font-bold uppercase tracking-wider text-[#0B2A5B] focus:border-blue-600 focus:bg-white focus:outline-none" />
        </label>
        <label class="flex flex-col gap-1.5 text-xs font-extrabold text-slate-700">
          <span>PIN 6 Angka</span>
          <input v-model="form.pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="••••••" class="min-h-[52px] rounded-2xl border-2 border-slate-200 bg-slate-50/70 px-4 text-center font-mono text-2xl font-bold tracking-[0.45em] text-[#0B2A5B] focus:border-blue-600 focus:bg-white focus:outline-none" />
        </label>
        <p v-if="error" class="rounded-2xl bg-red-50 px-3.5 py-2.5 text-xs font-semibold text-red-700">{{ error }}</p>
        <button type="submit" :disabled="loading" class="mt-1 min-h-[52px] rounded-2xl bg-gradient-to-r from-[#F8B21B] to-[#F59E0B] px-6 text-sm font-extrabold text-[#0B2A5B] shadow-lg transition hover:brightness-95 active:scale-[0.99] disabled:opacity-60">
          {{ loading ? 'Membuka Ruang Belajar…' : 'Mulai Belajar Sekarang! 🚀' }}
        </button>
      </form>

      <p class="mt-6 text-center text-xs text-slate-500">Orang tua atau staf? <RouterLink to="/login" class="font-bold text-blue-700 hover:underline">Masuk di sini</RouterLink></p>
    </div>
  </div>
</template>
