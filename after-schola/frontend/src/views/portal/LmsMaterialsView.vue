<script setup>
// Parent Portal LMS (/portal/materi): modules, material/video/slide/starter links, project submissions & trainer review.
import { computed, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { unwrap } from '@/lib/format'

const loading = ref(true)
const error = ref('')
const classes = ref([])
const selectedChildFilter = ref('ALL')
const uniqueChildNames = computed(() => [...new Set(classes.value.map((c) => c.student_name).filter(Boolean))])
const visibleClasses = computed(() =>
  selectedChildFilter.value === 'ALL'
    ? classes.value
    : classes.value.filter((c) => c.student_name === selectedChildFilter.value),
)
const submittingKey = ref(null)
const forms = reactive({})

const SUB_STATUS = {
  submitted: { label: 'Menunggu Penilaian Trainer', cls: 'bg-blue-50 text-blue-900 border-blue-200' },
  needs_revision: { label: 'Perlu Revisi — Silakan Perbarui Tugas', cls: 'bg-amber-50 text-amber-950 border-amber-300' },
  reviewed: { label: 'Sudah Dinilai', cls: 'bg-emerald-50 text-emerald-950 border-emerald-200' },
}

function getForm(enrollId, modId, existing) {
  const k = enrollId + ':' + modId
  if (!forms[k]) {
    forms[k] = { submission_url: existing?.submission_url || '', student_note: existing?.student_note || '', attachment: null }
  }
  return forms[k]
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/parent/lms')
    classes.value = unwrap(data)
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat materi LMS.')
  } finally {
    loading.value = false
  }
}

async function submitProject(enrollId, mod) {
  const f = getForm(enrollId, mod.id, mod.submission)
  const key = enrollId + ':' + mod.id
  submittingKey.value = key
  try {
    const fd = new FormData()
    fd.append('enrollment_id', String(enrollId))
    if (f.submission_url.trim()) fd.append('submission_url', f.submission_url.trim())
    if (f.student_note.trim()) fd.append('student_note', f.student_note.trim())
    if (f.attachment) fd.append('attachment', f.attachment)
    await api.post('/parent/modules/' + mod.id + '/submissions', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    toast.success('Tugas/proyek berhasil dikumpulkan ke trainer!')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengumpulkan tugas.'))
  } finally {
    submittingKey.value = null
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Portal Orang Tua • LMS</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Materi &amp; Tugas Belajar</h1>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm text-on-error-container">{{ error }}</p>
    <div v-else-if="loading" class="h-28 animate-pulse rounded-2xl bg-surface-container"></div>
    <p v-else-if="!classes.length" class="rounded-2xl bg-surface-container-lowest p-space-lg text-sm text-on-surface-variant shadow-sm">Belum ada kelas aktif. Materi belajar muncul setelah anak ditempatkan di kelas.</p>

    <div v-if="uniqueChildNames.length > 1" class="flex flex-wrap gap-1.5">
      <button type="button" class="min-h-[38px] rounded-full px-3.5 text-xs font-bold transition" :class="selectedChildFilter === 'ALL' ? 'bg-[#0B2A5B] text-white' : 'border border-outline-variant bg-white text-on-surface'" @click="selectedChildFilter = 'ALL'">Semua Anak ({{ uniqueChildNames.length }})</button>
      <button v-for="nm in uniqueChildNames" :key="nm" type="button" class="min-h-[38px] rounded-full px-3.5 text-xs font-bold transition" :class="selectedChildFilter === nm ? 'bg-[#0B2A5B] text-white' : 'border border-outline-variant bg-white text-on-surface'" @click="selectedChildFilter = nm">{{ nm }}</button>
    </div>

    <section v-for="c in visibleClasses" :key="c.enrollment_id" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <div>
        <h2 class="font-headline-sm font-bold text-on-surface">{{ c.student_name }} — {{ c.program_name }} ({{ c.level_name }})</h2>
        <p class="text-xs text-on-surface-variant">{{ c.class_name }} • {{ c.branch_name }}</p>
      </div>
      <p v-if="!c.modules.length" class="text-sm text-on-surface-variant">Belum ada modul materi yang diterbitkan untuk level ini.</p>
      <div v-for="m in c.modules" :key="m.id" class="flex flex-col gap-2 rounded-xl border border-surface-container p-space-md">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <b>#{{ m.sort_order }} {{ m.title }}</b>
          <div class="flex flex-wrap items-center gap-1.5">
            <span v-if="m.tools_used" class="rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-bold text-blue-800">{{ m.tools_used }}</span>
            <a v-if="m.material_url" :href="m.material_url" target="_blank" rel="noopener" class="rounded-lg bg-[#0B2A5B] px-3 py-1 text-xs font-bold text-white">Buka Materi</a>
            <a v-if="m.video_url" :href="m.video_url" target="_blank" rel="noopener" class="rounded-lg border border-red-200 bg-red-50 px-3 py-1 text-xs font-bold text-red-700">Video</a>
            <a v-if="m.slide_pdf_url" :href="m.slide_pdf_url" target="_blank" rel="noopener" class="rounded-lg border border-stone-300 bg-white px-3 py-1 text-xs font-bold text-slate-700">Slide PDF</a>
            <a v-if="m.starter_file_url" :href="m.starter_file_url" target="_blank" rel="noopener" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-bold text-blue-800">Starter Kit</a>
          </div>
        </div>
        <p v-if="m.summary" class="text-xs text-on-surface-variant">{{ m.summary }}</p>
        <p v-if="m.assignment_prompt" class="rounded-lg bg-amber-50 p-2.5 text-xs text-amber-950"><b>Tugas Proyek:</b> {{ m.assignment_prompt }}</p>

        <div v-if="m.submission" :class="['rounded-xl border p-3 text-xs', SUB_STATUS[m.submission.status]?.cls || 'bg-emerald-50 text-emerald-950 border-emerald-200']">
          <p><b>Status Tugas:</b> {{ SUB_STATUS[m.submission.status]?.label || m.submission.status }}<template v-if="m.submission.score !== null && m.submission.score !== undefined"> • Nilai: <b>{{ m.submission.score }}/100</b></template></p>
          <p v-if="m.submission.trainer_feedback" class="mt-1"><b>Feedback Trainer:</b> {{ m.submission.trainer_feedback }}</p>
          <a v-if="m.submission.attachment_url" :href="m.submission.attachment_url" target="_blank" rel="noopener" class="mt-1 inline-block font-bold text-blue-700 underline">Lihat Lampiran Tugas</a>
        </div>

        <form class="grid grid-cols-1 gap-2 pt-1 sm:grid-cols-4" @submit.prevent="submitProject(c.enrollment_id, m)">
          <input v-model="getForm(c.enrollment_id, m.id, m.submission).submission_url" type="url" placeholder="Link proyek (Scratch / GitHub / Drive)" class="min-h-[40px] rounded-xl border border-outline-variant bg-white px-3 text-xs" />
          <input v-model="getForm(c.enrollment_id, m.id, m.submission).student_note" placeholder="Catatan singkat anak" class="min-h-[40px] rounded-xl border border-outline-variant bg-white px-3 text-xs" />
          <input type="file" accept=".pdf,image/jpeg,image/png" class="min-h-[40px] rounded-xl border border-outline-variant bg-white px-2 py-1.5 text-xs" @change="getForm(c.enrollment_id, m.id, m.submission).attachment = $event.target.files?.[0] || null" />
          <button type="submit" :disabled="submittingKey === (c.enrollment_id + ':' + m.id)" class="min-h-[40px] rounded-xl bg-primary-container px-4 text-xs font-bold text-on-primary disabled:opacity-60">{{ m.submission ? 'Perbarui Tugas' : 'Kumpulkan Tugas' }}</button>
        </form>
      </div>
    </section>
  </div>
</template>
