<script setup>
// Management & Trainer LMS Console: manage modules per level (auto sort_order, clear labels) & grade project submissions.
import { computed, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const canManageModules = computed(() => auth.can('manage programs') || auth.isTrainer)
const tab = ref(canManageModules.value ? 'modules' : 'submissions')
const modules = ref([])
const programs = ref([])
const submissions = ref([])
const form = reactive({
  program_level_id: '', title: '', tools_used: '', material_url: '', video_url: '',
  summary: '', assignment_prompt: '', slide_pdf: null, starter_file: null,
})
const inputCls = 'mt-1 min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 text-sm text-on-surface'

const allLevels = computed(() => programs.value.flatMap((p) => (p.levels || []).map((l) => ({ id: l.id, label: p.name + ' — ' + l.name }))))

async function load() {
  try {
    if (canManageModules.value) {
      const { data } = await api.get('/lms/modules')
      modules.value = unwrap(data)
      programs.value = data.meta?.programs || []
    }
    const subRes = await api.get('/lms/submissions')
    submissions.value = unwrap(subRes.data).map((s) => ({ ...s, draft_score: s.score ?? 85, draft_feedback: s.trainer_feedback || '', draft_status: 'reviewed' }))
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memuat data LMS.'))
  }
}

async function addModule() {
  try {
    const fd = new FormData()
    fd.append('program_level_id', String(form.program_level_id))
    fd.append('title', form.title.trim())
    if (form.tools_used.trim()) fd.append('tools_used', form.tools_used.trim())
    if (form.material_url.trim()) fd.append('material_url', form.material_url.trim())
    if (form.video_url.trim()) fd.append('video_url', form.video_url.trim())
    if (form.summary.trim()) fd.append('summary', form.summary.trim())
    if (form.assignment_prompt.trim()) fd.append('assignment_prompt', form.assignment_prompt.trim())
    if (form.slide_pdf) fd.append('slide_pdf', form.slide_pdf)
    if (form.starter_file) fd.append('starter_file', form.starter_file)
    await api.post('/lms/modules', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    Object.assign(form, { title: '', tools_used: '', summary: '', assignment_prompt: '', material_url: '', video_url: '', slide_pdf: null, starter_file: null })
    toast.success('Modul LMS ditambahkan (urutan modul diatur otomatis).')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menambahkan modul.'))
  }
}

async function gradeSubmission(s) {
  try {
    await api.put('/lms/submissions/' + s.id + '/review', { status: s.draft_status, score: Number(s.draft_score), trainer_feedback: s.draft_feedback.trim() })
    toast.success('Nilai & feedback tugas tersimpan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan nilai tugas.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Kurikulum &amp; LMS</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Modul LMS &amp; Penilaian Proyek</h1>
    </div>

    <div class="grid grid-cols-2 gap-2 sm:w-96">
      <button v-if="canManageModules" type="button" :class="['min-h-[42px] rounded-xl font-label-md font-bold', tab === 'modules' ? 'bg-primary-container text-on-primary' : 'bg-surface-container']" @click="tab = 'modules'">Modul ({{ modules.length }})</button>
      <button type="button" :class="['min-h-[42px] rounded-xl font-label-md font-bold', tab === 'submissions' ? 'bg-primary-container text-on-primary' : 'bg-surface-container']" @click="tab = 'submissions'">Tugas Siswa ({{ submissions.length }})</button>
    </div>

    <section v-if="tab === 'modules' && canManageModules" class="flex flex-col gap-4 rounded-2xl bg-surface-container-lowest p-space-lg text-xs shadow-sm">
      <form class="flex flex-col gap-3 rounded-2xl bg-[#FAF8F4] p-4" @submit.prevent="addModule">
        <b class="text-sm text-[#0B2A5B]">Tambah Modul Belajar Baru (Nomor Urut Otomatis)</b>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <label class="font-bold">Program &amp; Level *<select v-model="form.program_level_id" required :class="inputCls"><option value="">Pilih Program &amp; Level</option><option v-for="l in allLevels" :key="l.id" :value="l.id">{{ l.label }}</option></select></label>
          <label class="font-bold">Judul Modul *<input v-model="form.title" required placeholder="mis. Animasi Roket Interaktif" :class="inputCls" /></label>
          <label class="font-bold">Tools / Aplikasi (Opsional)<input v-model="form.tools_used" placeholder="Scratch / Python / Arduino" :class="inputCls" /></label>
        </div>
        <label class="font-bold">Ringkasan Materi (Opsional)<input v-model="form.summary" placeholder="Apa yang dipelajari anak di modul ini?" :class="inputCls" /></label>
        <label class="font-bold">Instruksi Tugas / Proyek Anak (Opsional)<textarea v-model="form.assignment_prompt" rows="2" placeholder="mis. Buat animasi roket lalu kirim link proyek Scratch kamu!" :class="inputCls"></textarea></label>

        <details class="rounded-xl border border-stone-200 bg-white p-3">
          <summary class="cursor-pointer font-bold text-[#0B2A5B]">Lampiran Materi Belajar (Opsional — Pilih File PDF, Starter Kit, atau Link)</summary>
          <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
            <label class="font-bold">Upload Slide / Handout PDF<input type="file" accept=".pdf" :class="inputCls + ' py-2'" @change="form.slide_pdf = $event.target.files?.[0] || null" /></label>
            <label class="font-bold">Upload File Starter Kit (.pdf/.zip/.png)<input type="file" accept=".pdf,.zip,image/png,image/jpeg" :class="inputCls + ' py-2'" @change="form.starter_file = $event.target.files?.[0] || null" /></label>
            <label class="font-bold">Tautan Materi Online (Opsional)<input v-model="form.material_url" type="url" placeholder="https://..." :class="inputCls" /></label>
            <label class="font-bold">Tautan Video Penjelasan (Opsional)<input v-model="form.video_url" type="url" placeholder="https://youtu.be/..." :class="inputCls" /></label>
          </div>
        </details>

        <div><button type="submit" class="min-h-[42px] rounded-xl bg-primary-container px-5 text-sm font-bold text-on-primary">Tambah Modul LMS</button></div>
      </form>

      <div v-for="m in modules" :key="m.id" class="flex items-center justify-between rounded-xl bg-surface-container-low p-3 text-sm">
        <div><b>#{{ m.sort_order }} {{ m.title }}</b> ({{ m.program_name }} — {{ m.level_name }})<p class="text-xs text-on-surface-variant">{{ m.tools_used || '-' }}</p></div>
      </div>
    </section>

    <section v-if="tab === 'submissions'" class="flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg text-xs shadow-sm">
      <p v-if="!submissions.length" class="text-sm text-on-surface-variant">Belum ada tugas proyek yang dikumpulkan.</p>
      <div v-for="s in submissions" :key="s.id" class="flex flex-col gap-2 rounded-xl border border-surface-container p-4">
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
          <b>{{ s.student_name }} • {{ s.module_title }} ({{ s.class_name }})</b>
          <a v-if="s.submission_url" :href="s.submission_url" target="_blank" rel="noopener" class="text-xs font-bold text-blue-700 underline">Buka Link Proyek</a>
        </div>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-4">
          <label class="font-bold">Nilai (0–100)<input v-model.number="s.draft_score" type="number" min="0" max="100" :class="inputCls" /></label>
          <label class="font-bold sm:col-span-2">Feedback Trainer *<input v-model="s.draft_feedback" placeholder="Tulis apresiasi & saran..." :class="inputCls" /></label>
          <div class="flex items-end"><button type="button" class="min-h-[42px] w-full rounded-xl bg-emerald-600 px-3 text-xs font-bold text-white" @click="gradeSubmission(s)">Simpan Nilai</button></div>
        </div>
      </div>
    </section>
  </div>
</template>
