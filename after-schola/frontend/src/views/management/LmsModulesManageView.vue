<script setup>
// Management & Trainer LMS Console: manage modules per program level & grade student project submissions.
import { computed, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const canManageModules = computed(() => auth.can('manage programs'))
const tab = ref(canManageModules.value ? 'modules' : 'submissions')
const modules = ref([])
const programs = ref([])
const submissions = ref([])
const form = reactive({ program_level_id: '', sort_order: 1, title: '', tools_used: '', material_url: '', summary: '', assignment_prompt: '' })
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 text-sm'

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
    await api.post('/lms/modules', { ...form, program_level_id: Number(form.program_level_id) })
    Object.assign(form, { title: '', summary: '', assignment_prompt: '', material_url: '' })
    toast.success('Modul LMS ditambahkan.')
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
    <section v-if="tab === 'modules' && canManageModules" class="flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <form class="grid grid-cols-1 gap-2 sm:grid-cols-3" @submit.prevent="addModule">
        <select v-model="form.program_level_id" required :class="inputCls"><option value="">Pilih Program &amp; Level</option><option v-for="l in allLevels" :key="l.id" :value="l.id">{{ l.label }}</option></select>
        <input v-model.number="form.sort_order" type="number" min="1" required placeholder="Urutan" :class="inputCls" />
        <input v-model="form.title" required placeholder="Judul Modul" :class="inputCls" />
        <input v-model="form.tools_used" placeholder="Tools (Scratch / Python / Arduino)" :class="inputCls" />
        <input v-model="form.material_url" type="url" placeholder="Link Slide / Modul (opsional)" :class="inputCls" />
        <input v-model="form.summary" placeholder="Ringkasan materi" :class="inputCls" />
        <textarea v-model="form.assignment_prompt" rows="2" placeholder="Instruksi proyek/tugas untuk siswa" :class="inputCls + ' sm:col-span-3'"></textarea>
        <button type="submit" class="min-h-[42px] rounded-xl bg-primary-container px-4 text-sm font-bold text-on-primary sm:col-span-3">Tambah Modul LMS</button>
      </form>
      <div v-for="m in modules" :key="m.id" class="flex items-center justify-between rounded-xl bg-surface-container-low p-3 text-sm">
        <div><b>#{{ m.sort_order }} {{ m.title }}</b> ({{ m.program_name }} — {{ m.level_name }})<p class="text-xs text-on-surface-variant">{{ m.tools_used || '-' }}</p></div>
      </div>
    </section>
    <section v-if="tab === 'submissions'" class="flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!submissions.length" class="text-sm text-on-surface-variant">Belum ada tugas proyek yang dikumpulkan.</p>
      <div v-for="s in submissions" :key="s.id" class="flex flex-col gap-2 rounded-xl border border-surface-container p-3 text-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <b>{{ s.student_name }} • {{ s.module_title }} ({{ s.class_name }})</b>
          <a v-if="s.submission_url" :href="s.submission_url" target="_blank" rel="noopener" class="text-xs font-bold text-blue-700 underline">Buka Link Proyek</a>
        </div>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-4">
          <input v-model.number="s.draft_score" type="number" min="0" max="100" placeholder="Nilai (0-100)" :class="inputCls" />
          <input v-model="s.draft_feedback" placeholder="Feedback trainer (wajib)" :class="inputCls + ' sm:col-span-2'" />
          <button type="button" class="min-h-[40px] rounded-xl bg-emerald-600 px-3 text-xs font-bold text-white" @click="gradeSubmission(s)">Simpan Nilai</button>
        </div>
      </div>
    </section>
  </div>
</template>
