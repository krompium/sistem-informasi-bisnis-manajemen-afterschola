<script setup>
// Raport anak (ORT-11 + Patch 14/15): grafik radar kompetensi, skor rubrik, QR verifikasi asli, Raport PDF & Sertifikat PDF.
import { onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import api from '@/lib/api'
import { toast } from '@/lib/feedback'
import CompetencyRadarChart from './CompetencyRadarChart.vue'
import { errMsg, scoreBadge } from './portalCommon'

const route = useRoute()
const reports = ref([])
const certMap = ref({})
const certQrMap = ref({})
const loading = ref(true)
const loadError = ref('')
const downloadError = ref('')

function masteryPct(report) {
  const items = (report.criteria || []).filter((c) => c.score !== null && c.score !== undefined && Number(c.max_score) > 0)
  if (!items.length) return null
  const total = items.reduce((sum, c) => sum + Number(c.score), 0)
  const max = items.reduce((sum, c) => sum + Number(c.max_score), 0)
  return max > 0 ? Math.round((total / max) * 100) : null
}

function criterionPct(criterion) {
  if (criterion.score === null || criterion.score === undefined || !criterion.max_score) return 0
  return Math.min(100, Math.max(0, Math.round((Number(criterion.score) / Number(criterion.max_score)) * 100)))
}

function certCodeOf(report) {
  return report.certificate_code || certMap.value[String(report.id)] || null
}

function certQrOf(report) {
  return certQrMap.value[String(report.id)] || null
}

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await api.get(`/parent/children/${route.params.id}/reports`)
    reports.value = data.data
    certMap.value = data.meta?.certificates ?? {}
    certQrMap.value = data.meta?.certificate_qrs ?? {}
  } catch (err) {
    loadError.value = err.response?.status === 404 ? 'Data anak tidak ditemukan.' : errMsg(err, 'Gagal memuat raport.')
  } finally {
    loading.value = false
  }
}

async function downloadPdf(report, type = 'report') {
  downloadError.value = ''
  try {
    const url = type === 'certificate' ? `/parent/reports/${report.id}/certificate/pdf` : `/parent/reports/${report.id}/pdf`
    const res = await api.get(url, { responseType: 'blob' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }))
    link.download = `${type === 'certificate' ? 'sertifikat' : 'raport'}-${report.enrollment.student.name}-${report.period}.pdf`
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch {
    downloadError.value = type === 'certificate' ? 'Gagal mengunduh sertifikat.' : 'Gagal mengunduh raport.'
  }
}

async function copyVerifyLink(code) {
  if (!code || typeof window === 'undefined' || !navigator.clipboard) return
  try {
    await navigator.clipboard.writeText(window.location.origin + '/verifikasi-sertifikat/' + code)
    toast.success('Tautan verifikasi sertifikat disalin! Siap dibagikan.')
  } catch {
    toast.error('Gagal menyalin tautan otomatis.')
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col pb-space-3xl">
    <div class="pt-space-lg">
      <RouterLink :to="`/portal/anak/${route.params.id}`" class="font-label-lg text-label-lg text-secondary hover:underline">← Kembali ke detail anak</RouterLink>
    </div>

    <h1 class="py-space-lg font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Raport &amp; Sertifikat</h1>

    <p v-if="loadError" class="rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ loadError }}</p>
    <div v-else-if="loading" class="h-24 animate-pulse rounded-2xl bg-surface-container"></div>
    <p v-else-if="!reports.length" class="rounded-2xl bg-surface-container-lowest p-space-lg font-body-md text-body-md text-on-surface-variant shadow-sm">
      Belum ada raport yang terbit. Raport muncul di sini setelah ditinjau koordinator program.
    </p>

    <template v-else>
      <p v-if="downloadError" class="mb-space-sm rounded-lg bg-error-container px-space-sm py-2 font-body-sm text-on-error-container">{{ downloadError }}</p>
      <section v-for="report in reports" :key="report.id" class="mb-space-md flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-space-sm">
          <div class="flex flex-col gap-space-2xs">
            <div class="flex flex-wrap items-center gap-space-xs">
              <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Periode {{ report.period }}</h2>
              <span
                v-if="masteryPct(report) !== null"
                :class="['inline-flex items-center gap-1 rounded-full px-3 py-0.5 font-label-sm text-label-sm font-semibold', scoreBadge(masteryPct(report)).cls]"
              >
                <span class="material-symbols-outlined text-[15px]" aria-hidden="true">{{ scoreBadge(masteryPct(report)).icon }}</span>
                <span>{{ scoreBadge(masteryPct(report)).label }} • {{ masteryPct(report) }}%</span>
              </span>
            </div>
            <p class="font-body-md text-body-md text-on-surface-variant">{{ report.enrollment.student.name }} • {{ report.enrollment.class_group.name }}</p>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border border-outline-variant px-space-md py-2 font-label-md font-bold text-on-surface hover:bg-surface-container-low"
              @click="downloadPdf(report, 'report')"
            >
              <span class="material-symbols-outlined text-[18px]" aria-hidden="true">download</span>
              <span>Unduh PDF</span>
            </button>
            <button
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl bg-[#0B2A5B] px-space-md py-2 font-label-md font-bold text-white hover:bg-[#1D4ED8]"
              @click="downloadPdf(report, 'certificate')"
            >
              <span class="material-symbols-outlined text-[18px]" aria-hidden="true">workspace_premium</span>
              <span>Sertifikat PDF</span>
            </button>
          </div>
        </div>

        <div class="grid gap-space-md lg:grid-cols-5">
          <div class="lg:col-span-2">
            <CompetencyRadarChart :criteria="report.criteria" />
          </div>
          <div class="flex flex-col gap-space-xs lg:col-span-3">
            <div v-for="criterion in report.criteria" :key="criterion.id" class="flex flex-col gap-1.5 rounded-xl bg-surface-container-low px-space-md py-space-sm">
              <div class="flex items-center justify-between gap-2">
                <span class="font-label-lg text-label-lg text-on-surface">{{ criterion.name }}</span>
                <b class="font-label-lg text-label-lg text-primary">{{ criterion.score ?? '-' }} / {{ criterion.max_score }}</b>
              </div>
              <div class="h-2 w-full overflow-hidden rounded-full bg-surface-container-high">
                <div
                  class="h-full rounded-full transition-all duration-500"
                  :class="criterionPct(criterion) >= 80 ? 'bg-emerald-500' : criterionPct(criterion) >= 60 ? 'bg-primary-container' : 'bg-amber-500'"
                  :style="{ width: criterionPct(criterion) + '%' }"
                ></div>
              </div>
            </div>
          </div>
        </div>

        <div v-if="certCodeOf(report)" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50/70 px-space-md py-space-sm text-xs text-amber-950">
          <div class="flex items-center gap-3">
            <img v-if="certQrOf(report)" :src="certQrOf(report)" alt="QR Verifikasi Sertifikat" class="h-14 w-14 rounded-lg border border-amber-200 bg-white p-1" />
            <div>
              <span class="font-bold">Kode Sertifikat Digital:</span> <code class="rounded bg-white px-2 py-0.5 font-mono font-bold text-[#0B2A5B]">{{ certCodeOf(report) }}</code>
              <p class="mt-0.5 text-[11px] text-amber-900">Scan QR untuk memverifikasi keaslian sertifikat secara publik.</p>
            </div>
          </div>
          <div class="flex flex-wrap gap-2">
            <RouterLink :to="'/verifikasi-sertifikat/' + certCodeOf(report)" class="font-bold text-blue-700 hover:underline">Buka Halaman Verifikasi</RouterLink>
            <button type="button" class="font-bold text-amber-900 hover:underline" @click="copyVerifyLink(certCodeOf(report))">Salin Link Bagikan</button>
          </div>
        </div>

        <div class="flex flex-col gap-1 rounded-xl border border-blue-100 bg-blue-50/50 p-space-md">
          <span class="flex items-center gap-1.5 font-label-md text-label-md font-semibold text-primary">
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">chat_bubble</span>
            <span>Ringkasan trainer</span>
          </span>
          <p class="whitespace-pre-line font-body-md text-body-md text-on-surface">{{ report.summary }}</p>
        </div>
      </section>
    </template>
  </div>
</template>
