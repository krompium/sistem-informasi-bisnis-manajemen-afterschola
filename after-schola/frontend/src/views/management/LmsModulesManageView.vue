<script setup>
// Management & Trainer LMS Console: full CRUD modules per level + review student submissions (with attachments & revision status).
import { computed, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { confirmDialog, toast } from '@/lib/feedback'
import { unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const canManageModules = computed(() => auth.can('manage programs') || auth.can('manage classes') || auth.isTrainer)
const tab = ref(canManageModules.value ? 'modules' : 'submissions')
const modules = ref([])
const programs = ref([])
const submissions = ref([])
const editingId = ref(null)
const form = reactive({
  program_level_id: '', title: '', tools_used: '', material_url: '', video_url: '',
  summary: '', assignment_prompt: '', slide_pdf: null, starter_file: null, is_published: true,
})
const inputCls = 'mt-1 min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 text-sm text-on-surface'

const SUB_META = {
  submitted: { label: 'Menunggu Dinilai', cls: 'bg-blue-100 text-blue-800' },
  needs_revision: { label: 'Perlu Revisi', cls: 'bg-amber-100 text-amber-900' },
  reviewed: { label: 'Sudah Dinilai', cls: 'bg-emerald-100 text-emerald-800' },
}

const allLevels = computed(() => programs.value.flatMap((p) => (p.levels || []).map((l) => ({ id: l.id, label: p.name + ' — ' + l.name }))))

function resetForm() {
  editingId.value = null
  Object.assign(form, {
    program_level_id: '', title: '', tools_used: '', summary: '', assignment_prompt: '',
    material_url: '', video_url: '', slide_pdf: null, starter_file: null, is_published: true,
  })
}

function startEdit(m) {
  editingId.value = m.id
  Object.assign(form, {
    program_level_id: m.program_level_id,
    title: m.title || '',
    tools_used: m.tools_used || '',
    material_url: m.material_url || '',
    video_url: m.video_url || '',
    summary: m.summary || '',
    assignment_prompt: m.assignment_prompt || '',
    slide_pdf: null,
    starter_file: null,
    is_published: !!m.is_published,
  })
}

async function load() {
  try {
    if (canManageModules.value) {
      const { data } = await api.get('/lms/modules')
      modules.value = unwrap(data)
      programs.value = data.meta?.programs || []
    }
    const subRes = await api.get('/lms/submissions')
    submissions.value = unwrap(subRes.data).map((s) => ({
      ...s,
      draft_score: s.score ?? 85,
      draft_feedback: s.trainer_feedback || '',
      draft_status: s.status === 'needs_revision' ? 'needs_revision' : 'reviewed',
    }))
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memuat data LMS.'))
  }
}

async function saveModule() {
  try {
    if (editingId.value) {
      await api.put('/lms/modules/' + editingId.value, {
        title: form.title.trim(),
        tools_used: form.tools_used.trim() || null,
        material_url: form.material_url.trim() || null,
        video_url: form.video_url.trim() || null,
        summary: form.summary.trim() || null,
        assignment_prompt: form.assignment_prompt.trim() || null,
        is_published: !!form.is_published,
      })
      toast.success('Modul LMS berhasil diperbarui.')
    } else {
      const fd = new FormData()
      fd.append('program_level_id', String(form.program_level_id))
      fd.append('title', form.title.trim())
      fd.append('is_published', form.is_published ? '1' : '0')
      if (form.tools_used.trim()) fd.append('tools_used', form.tools_used.trim())
      if (form.material_url.trim()) fd.append('material_url', form.material_url.trim())
      if (form.video_url.trim()) fd.append('video_url', form.video_url.trim())
      if (form.summary.trim()) fd.append('summary', form.summary.trim())
      if (form.assignment_prompt.trim()) fd.append('assignment_prompt', form.assignment_prompt.trim())
      if (form.slide_pdf) fd.append('slide_pdf', form.slide_pdf)
      if (form.starter_file) fd.append('starter_file', form.starter_file)
      await api.post('/lms/modules', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
      toast.success('Modul LMS ditambahkan (urutan modul diatur otomatis).')
    }
    resetForm()
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan modul.'))
  }
}

async function togglePublish(m) {
  try {
    await api.put('/lms/modules/' + m.id, { is_published: !m.is_published })
    toast.success(!m.is_published ? 'Modul diterbitkan ke Portal Orang Tua & Siswa.' : 'Modul disembunyikan sebagai draft.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengubah status terbit modul.'))
  }
}

async function deleteModule(m) {
  if (!(await confirmDialog('Hapus modul "' + m.title + '" beserta data terkait?', { title: 'Hapus Modul LMS', confirmText: 'Hapus', danger: true }))) return
  try {
    await api.delete('/lms/modules/' + m.id)
    toast.success('Modul dihapus.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menghapus modul.'))
  }
}

async function gradeSubmission(s) {
  if (!String(s.draft_feedback || '').trim()) {
    toast.error('Tulis feedback trainer terlebih dahulu.')
    return
  }
  try {
    await api.put('/lms/submissions/' + s.id + '/review', {
      status: s.draft_status,
      score: s.draft_status === 'reviewed' ? Number(s.draft_score) : null,
      trainer_feedback: s.draft_feedback.trim(),
    })
    toast.success(s.draft_status === 'needs_revision' ? 'Permintaan revisi dikirim ke siswa.' : 'Nilai & feedback tugas tersimpan.')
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
      <form class="flex flex-col gap-3 rounded-2xl bg-[#FAF8F4] p-4" @submit.prevent="saveModule">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <b class="text-sm text-[#0B2A5B]">{{ editingId ? 'Edit Modul Belajar' : 'Tambah Modul Belajar Baru (Nomor Urut Otomatis)' }}</b>
          <button v-if="editingId" type="button" class="text-xs font-bold text-slate-600 underline" @click="resetForm">Batal Edit</button>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <label class="font-bold">Program &amp; Level *<select v-model="form.program_level_id" :disabled="!!editingId" required :class="inputCls"><option value="">Pilih Program &amp; Level</option><option v-for="l in allLevels" :key="l.id" :value="l.id">{{ l.label }}</option></select></label>
          <label class="font-bold">Judul Modul *<input v-model="form.title" required placeholder="mis. Animasi Roket Interaktif" :class="inputCls" /></label>
          <label class="font-bold">Tools / Aplikasi (Opsional)<input v-model="form.tools_used" placeholder="Scratch / Python / Arduino" :class="inputCls" /></label>
        </div>
        <label class="font-bold">Ringkasan Materi (Opsional)<input v-model="form.summary" placeholder="Apa yang dipelajari anak di modul ini?" :class="inputCls" /></label>
        <label class="font-bold">Instruksi Tugas / Proyek Anak (Opsional)<textarea v-model="form.assignment_prompt" rows="2" placeholder="mis. Buat animasi roket lalu kirim link proyek Scratch kamu!" :class="inputCls"></textarea></label>

        <details class="rounded-xl border border-stone-200 bg-white p-3">
          <summary class="cursor-pointer font-bold text-[#0B2A5B]">Lampiran Materi Belajar (Opsional — File PDF, Starter Kit, atau Link)</summary>
          <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
            <label v-if="!editingId" class="font-bold">Upload Slide / Handout PDF<input type="file" accept=".pdf" :class="inputCls + ' py-2'" @change="form.slide_pdf = $event.target.files?.[0] || null" /></label>
            <label v-if="!editingId" class="font-bold">Upload File Starter Kit (.pdf/.zip/.png)<input type="file" accept=".pdf,.zip,image/png,image/jpeg" :class="inputCls + ' py-2'" @change="form.starter_file = $event.target.files?.[0] || null" /></label>
            <label class="font-bold">Tautan Materi Online (Opsional)<input v-model="form.material_url" type="url" placeholder="https://..." :class="inputCls" /></label>
            <label class="font-bold">Tautan Video Penjelasan (Opsional)<input v-model="form.video_url" type="url" placeholder="https://youtu.be/..." :class="inputCls" /></label>
          </div>
        </details>

        <label class="flex items-center gap-2 font-semibold text-slate-700"><input v-model="form.is_published" type="checkbox" /> Terbitkan langsung ke Portal Orang Tua &amp; Siswa</label>

        <div><button type="submit" class="min-h-[42px] rounded-xl bg-primary-container px-5 text-sm font-bold text-on-primary">{{ editingId ? 'Simpan Perubahan Modul' : 'Tambah Modul LMS' }}</button></div>
      </form>

      <div v-for="m in modules" :key="m.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-surface-container-low p-3 text-sm">
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <b>#{{ m.sort_order }} {{ m.title }}</b>
            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="m.is_published ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700'">{{ m.is_published ? 'Terbit' : 'Draft' }}</span>
          </div>
          <p class="text-xs text-on-surface-variant">{{ m.program_name }} — {{ m.level_name }} • {{ m.tools_used || '-' }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-1.5 text-xs">
          <button type="button" class="rounded-lg border border-outline-variant bg-white px-2.5 py-1 font-semibold text-on-surface hover:bg-slate-50" @click="startEdit(m)">Edit</button>
          <button type="button" class="rounded-lg border border-outline-variant bg-white px-2.5 py-1 font-semibold text-blue-700 hover:bg-blue-50" @click="togglePublish(m)">{{ m.is_published ? 'Jadikan Draft' : 'Terbitkan' }}</button>
          <button type="button" class="rounded-lg px-2 py-1 font-bold text-error hover:bg-red-50" @click="deleteModule(m)">Hapus</button>
        </div>
      </div>
    </section>

    <section v-if="tab === 'submissions'" class="flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg text-xs shadow-sm">
      <p v-if="!submissions.length" class="text-sm text-on-surface-variant">Belum ada tugas proyek yang dikumpulkan.</p>
      <div v-for="s in submissions" :key="s.id" class="flex flex-col gap-2 rounded-xl border border-surface-container p-4">
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
          <div class="flex flex-wrap items-center gap-2">
            <b>{{ s.student_name }} • {{ s.module_title }} ({{ s.class_name }})</b>
            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold" :class="SUB_META[s.status]?.cls || 'bg-slate-100'">{{ SUB_META[s.status]?.label || s.status }}</span>
          </div>
          <div class="flex flex-wrap items-center gap-3 text-xs">
            <a v-if="s.submission_url" :href="s.submission_url" target="_blank" rel="noopener" class="font-bold text-blue-700 underline">Buka Link Proyek</a>
            <a v-if="s.attachment_url" :href="s.attachment_url" target="_blank" rel="noopener" class="font-bold text-emerald-700 underline">Lihat File Lampiran</a>
          </div>
        </div>
        <p v-if="s.student_note" class="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-700"><b>Catatan Siswa:</b> {{ s.student_note }}</p>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-5">
          <label class="font-bold">Status Penilaian
            <select v-model="s.draft_status" :class="inputCls">
              <option value="reviewed">Disetujui / Dinilai</option>
              <option value="needs_revision">Perlu Revisi</option>
            </select>
          </label>
          <label class="font-bold">Nilai (0–100)<input v-model.number="s.draft_score" :disabled="s.draft_status === 'needs_revision'" type="number" min="0" max="100" :class="inputCls" /></label>
          <label class="font-bold sm:col-span-2">Feedback Trainer *<input v-model="s.draft_feedback" placeholder="Tulis apresiasi &amp; saran..." :class="inputCls" /></label>
          <div class="flex items-end"><button type="button" class="min-h-[42px] w-full rounded-xl bg-emerald-600 px-3 text-xs font-bold text-white hover:bg-emerald-700" @click="gradeSubmission(s)">Simpan Penilaian</button></div>
        </div>
      </div>
    </section>
  </div>
</template>
