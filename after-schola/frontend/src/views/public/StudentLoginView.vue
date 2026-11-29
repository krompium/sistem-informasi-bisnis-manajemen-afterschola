<script setup>
// Isolated Student Portal Login (/masuk-siswa) using Student Code + 6-digit PIN.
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
  <div class="flex min-h-screen flex-col items-center justify-center bg-gradient-to-br from-[#071D42] via-[#0B2A5B] to-[#1D4ED8] p-4">
    <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl sm:p-8">
      <div class="flex items-center justify-between">
        <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-extrabold text-amber-900">Mode Belajar Siswa</span>
        <RouterLink to="/" class="text-xs font-bold text-blue-700 hover:underline">Beranda</RouterLink>
      </div>
      <h1 class="mt-3 text-2xl font-extrabold text-[#0B2A5B]">Masuk Portal Siswa</h1>
      <p class="mt-1 text-xs text-slate-500">Masukkan Kode Siswa dan PIN 6 angka yang dibuat oleh orang tua untuk membuka jadwal kelas, link online, dan materi LMS.</p>
      <form class="mt-5 flex flex-col gap-3" @submit.prevent="submit">
        <label class="flex flex-col gap-1 text-xs font-bold text-slate-700">
          <span>Kode Siswa</span>
          <input v-model="form.student_code" required placeholder="AS-STD-0001" class="min-h-[48px] rounded-xl border border-slate-300 px-4 font-mono text-base uppercase tracking-wider" />
        </label>
        <label class="flex flex-col gap-1 text-xs font-bold text-slate-700">
          <span>PIN 6 Angka</span>
          <input v-model="form.pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="••••••" class="min-h-[48px] rounded-xl border border-slate-300 px-4 text-center font-mono text-xl tracking-[0.4em]" />
        </label>
        <p v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">{{ error }}</p>
        <button type="submit" :disabled="loading" class="mt-1 min-h-[48px] rounded-full bg-[#1D4ED8] px-6 text-sm font-extrabold text-white shadow-md hover:bg-blue-700 disabled:opacity-60">
          {{ loading ? 'Memverifikasi…' : 'Mulai Belajar!' }}
        </button>
      </form>
      <p class="mt-5 text-center text-xs text-slate-500">Orang tua atau staf? <RouterLink to="/login" class="font-bold text-blue-700 hover:underline">Masuk di sini</RouterLink></p>
    </div>
  </div>
</template>
