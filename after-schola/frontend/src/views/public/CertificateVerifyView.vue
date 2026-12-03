<script setup>
// Public Certificate Verification page (/verifikasi-sertifikat & /verifikasi-sertifikat/:code).
// MF-50: Displays explicit "Sedang dalam Revisi Akademik" banner if a published report is reopened.
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '@/lib/api'
import CompetencyRadarChart from '@/views/portal/CompetencyRadarChart.vue'

const route = useRoute()
const router = useRouter()
const codeInput = ref(String(route.params.code || ''))
const loading = ref(false)
const cert = ref(null)
const error = ref('')

async function verify() {
  const code = codeInput.value.trim()
  if (!code) return
  loading.value = true
  error.value = ''
  cert.value = null
  try {
    const { data } = await api.get('/public/certificates/' + encodeURIComponent(code))
    cert.value = data.data
    if (route.params.code !== code) router.replace({ name: 'public.certificate-detail', params: { code } })
  } catch (err) {
    error.value = err.response?.status === 404 ? 'Kode sertifikat tidak ditemukan atau belum diterbitkan.' : 'Gagal memverifikasi sertifikat.'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  if (codeInput.value) verify()
})
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold text-[#0B2A5B]">
          <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-[#0B2A5B] text-white"><span class="material-symbols-outlined text-[20px]">verified</span></span>
          <span>VERIFIKASI SERTIFIKAT</span>
        </RouterLink>
        <RouterLink to="/program" class="rounded-full px-4 py-2 text-sm font-bold text-[#1D4ED8] hover:bg-blue-50">Lihat Program</RouterLink>
      </div>
    </header>

    <main class="mx-auto max-w-3xl px-4 py-10">
      <div class="rounded-3xl bg-white p-6 shadow-md sm:p-8">
        <h1 class="text-2xl font-extrabold text-[#0B2A5B]">Cek Keaslian Sertifikat Digital</h1>
        <p class="mt-1 text-sm text-slate-600">Masukkan kode sertifikat After Schola (mis. <code>AS-CERT-202611-...</code>) untuk memverifikasi capaian siswa.</p>
        <form class="mt-4 flex flex-col gap-2 sm:flex-row" @submit.prevent="verify">
          <input v-model="codeInput" required placeholder="Masukkan kode sertifikat..." class="min-h-[46px] flex-1 rounded-xl border border-slate-300 px-4 font-mono text-sm uppercase" />
          <button type="submit" :disabled="loading" class="min-h-[46px] rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white hover:bg-blue-700 disabled:opacity-60">
            {{ loading ? 'Memeriksa…' : 'Verifikasi' }}
          </button>
        </form>
        <p v-if="error" class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{{ error }}</p>
      </div>

      <!-- MF-50: Under revision banner when report is reopened by Coordinator -->
      <div
        v-if="cert && (cert.status === 'under_revision' || cert.valid === false)"
        class="mt-6 flex flex-col items-center gap-2 rounded-3xl border-2 border-amber-300 bg-amber-50 p-8 text-center shadow-md"
        role="status"
      >
        <span class="material-symbols-outlined text-5xl text-amber-600" aria-hidden="true">pending_actions</span>
        <h2 class="text-xl font-extrabold text-amber-950">Sertifikat Sedang dalam Revisi Akademik</h2>
        <code class="rounded-lg bg-white px-3 py-1 font-mono text-xs font-bold text-amber-900">{{ cert.certificate_code }}</code>
        <p class="mt-1 max-w-lg text-sm text-amber-900">
          {{ cert.message || 'Sertifikat ini sedang dalam pembaruan atau revisi oleh tim Akademik After Schola. Silakan cek kembali setelah diterbitkan ulang.' }}
        </p>
      </div>

      <article v-else-if="cert" class="mt-6 flex flex-col gap-5 rounded-3xl border-2 border-emerald-500/40 bg-white p-6 shadow-lg sm:p-8">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
          <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-xs font-extrabold text-emerald-800">
            <span class="material-symbols-outlined text-[16px]">verified</span>
            <span>SERTIFIKAT TERVERIFIKASI RESMI</span>
          </span>
          <code class="rounded-lg bg-slate-100 px-2.5 py-1 font-mono text-xs font-bold text-[#0B2A5B]">{{ cert.certificate_code }}</code>
        </div>
        <div class="grid gap-6 md:grid-cols-5">
          <div class="flex flex-col gap-2 md:col-span-3">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Nama Peserta Didik</span>
            <h2 class="text-3xl font-extrabold text-[#0B2A5B]">{{ cert.student_name }}</h2>
            <p class="text-sm text-slate-600">Program <b>{{ cert.program_name }}</b><template v-if="cert.level_name"> • Level {{ cert.level_name }}</template> • {{ cert.class_group }}</p>
            <p class="text-xs text-slate-500">{{ cert.branch_name }} • Periode {{ cert.period }} • Terbit {{ cert.issued_at }} • Pengajar: {{ cert.evaluator_name }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-3">
              <div v-if="cert.mastery_pct !== null" class="inline-flex rounded-full bg-blue-50 px-4 py-1.5 text-sm font-extrabold text-blue-800">Indeks Kompetensi: {{ cert.mastery_pct }}%</div>
              <img v-if="cert.qr_data_uri" :src="cert.qr_data_uri" alt="QR Sertifikat" class="h-16 w-16 rounded-lg border border-slate-200 bg-white p-1" />
            </div>
          </div>
          <div class="md:col-span-2">
            <CompetencyRadarChart :criteria="cert.criteria" :size="210" />
          </div>
        </div>
      </article>
    </main>
  </div>
</template>
