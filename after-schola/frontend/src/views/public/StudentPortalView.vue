<script setup>
// Isolated Student Learning Portal (/siswa): schedule, online join, LMS with link & file upload, and projects.
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { formatDateShort } from '@/lib/format'

const router = useRouter()
const loading = ref(true)
const data = ref(null)
const tab = ref('schedule')
const forms = reactive({})
const busyKey = ref(null)

function authHeaders() {
  const tok = localStorage.getItem('afterschola_student_token')
  return tok ? { Authorization: 'Bearer ' + tok } : {}
}

function formOf(enrollId, modId, existing) {
  const k = enrollId + ':' + modId
  if (!forms[k]) forms[k] = { submission_url: existing?.submission_url || '', student_note: '', attachment: null }
  return forms[k]
}

async function load() {
  if (!localStorage.getItem('afterschola_student_token')) { router.replace('/masuk-siswa'); return }
  loading.value = true
  try {
    const res = await api.get('/student/overview', { headers: authHeaders() })
    data.value = res.data.data
  } catch (err) {
    if (err.response?.status === 401) {
      localStorage.removeItem('afterschola_student_token')
      router.replace('/masuk-siswa')
    } else {
      toast.error(apiErrorMessage(err, 'Gagal memuat Portal Siswa.'))
    }
  } finally {
    loading.value = false
  }
}

async function submitProject(enrollId, mod) {
  const f = formOf(enrollId, mod.id, mod.submission)
  if (!f.submission_url.trim() && !f.attachment) { toast.error('Tempel link proyek atau unggah file tugas dulu ya!'); return }
  busyKey.value = enrollId + ':' + mod.id
  try {
    const fd = new FormData()
    fd.append('enrollment_id', String(enrollId))
    if (f.submission_url.trim()) fd.append('submission_url', f.submission_url.trim())
    if (f.student_note.trim()) fd.append('student_note', f.student_note.trim())
    if (f.attachment) fd.append('attachment', f.attachment)
    await api.post('/student/modules/' + mod.id + '/submissions', fd, { headers: { ...authHeaders(), 'Content-Type': 'multipart/form-data' } })
    f.attachment = null
    toast.success('Hebat! Tugas proyekmu berhasil dikumpulkan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengumpulkan tugas.'))
  } finally {
    busyKey.value = null
  }
}

async function logout() {
  await api.post('/student/logout', {}, { headers: authHeaders() }).catch(() => {})
  localStorage.removeItem('afterschola_student_token')
  router.replace('/masuk-siswa')
}

onMounted(load)
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <header class="bg-[#0B2A5B] px-4 py-4 text-white shadow">
      <div class="mx-auto flex max-w-5xl items-center justify-between">
        <div>
          <span class="text-[11px] font-bold uppercase tracking-widest text-amber-300">Portal Siswa • {{ data?.student?.student_code }}</span>
          <h1 class="text-xl font-extrabold">Halo, {{ data?.student?.name || 'Kreator' }}!</h1>
        </div>
        <button type="button" class="min-h-[40px] rounded-full bg-white/15 px-4 text-xs font-bold hover:bg-white/25" @click="logout">Keluar</button>
      </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-6">
      <div v-if="loading" class="h-40 animate-pulse rounded-3xl bg-slate-200"></div>
      <template v-else-if="data">
        <div class="mb-6 grid grid-cols-3 gap-3">
          <div class="rounded-2xl bg-white p-4 text-center shadow-xs"><p class="text-2xl font-extrabold text-blue-700">{{ data.stats.active_classes }}</p><span class="text-xs text-slate-500">Kelas Aktif</span></div>
          <div class="rounded-2xl bg-white p-4 text-center shadow-xs"><p class="text-2xl font-extrabold text-emerald-700">{{ data.stats.present_sessions }}</p><span class="text-xs text-slate-500">Sesi Hadir</span></div>
          <div class="rounded-2xl bg-white p-4 text-center shadow-xs"><p class="text-2xl font-extrabold text-amber-600">{{ data.stats.projects_count }}</p><span class="text-xs text-slate-500">Karya Dibuat</span></div>
        </div>
        <div class="mb-4 grid grid-cols-3 gap-2">
          <button type="button" :class="['min-h-[44px] rounded-xl text-xs font-extrabold', tab === 'schedule' ? 'bg-[#0B2A5B] text-white' : 'bg-white text-slate-700']" @click="tab = 'schedule'">Jadwal Kelas</button>
          <button type="button" :class="['min-h-[44px] rounded-xl text-xs font-extrabold', tab === 'lms' ? 'bg-[#0B2A5B] text-white' : 'bg-white text-slate-700']" @click="tab = 'lms'">Materi &amp; Tugas</button>
          <button type="button" :class="['min-h-[44px] rounded-xl text-xs font-extrabold', tab === 'projects' ? 'bg-[#0B2A5B] text-white' : 'bg-white text-slate-700']" @click="tab = 'projects'">Karya Saya</button>
        </div>
        <section v-if="tab === 'schedule'" class="flex flex-col gap-3">
          <p v-if="!data.upcoming_sessions.length" class="rounded-2xl bg-white p-6 text-center text-sm text-slate-500">Belum ada jadwal kelas mendatang.</p>
          <div v-for="s in data.upcoming_sessions" :key="s.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white p-4 shadow-xs">
            <div><b>{{ s.class_name }} • Pertemuan {{ s.meeting_no }}</b><p class="text-xs text-slate-600">{{ formatDateShort(s.date) }} • {{ s.start_time }}–{{ s.end_time }} • {{ s.mode }}<template v-if="s.room"> • {{ s.room }}</template></p></div>
            <a v-if="s.meeting_url" :href="s.meeting_url" target="_blank" rel="noopener" class="rounded-full bg-blue-700 px-4 py-2 text-xs font-bold text-white">Gabung Kelas Online</a>
          </div>
        </section>
        <section v-if="tab === 'lms'" class="flex flex-col gap-4">
          <div v-for="c in data.classes" :key="c.enrollment_id" class="flex flex-col gap-3 rounded-2xl bg-white p-5 shadow-xs">
            <h2 class="font-extrabold text-[#0B2A5B]">{{ c.program_name }} ({{ c.level_name }}) — {{ c.class_name }}</h2>
            <div v-for="m in c.modules" :key="m.id" class="flex flex-col gap-2 rounded-xl border border-slate-200 p-4">
              <div class="flex flex-wrap items-center justify-between gap-2"><b>#{{ m.sort_order }} {{ m.title }}</b><a v-if="m.material_url" :href="m.material_url" target="_blank" rel="noopener" class="rounded-lg bg-[#0B2A5B] px-3 py-1 text-xs font-bold text-white">Buka Materi</a></div>
              <p v-if="m.assignment_prompt" class="rounded-lg bg-amber-50 p-2 text-xs text-amber-950"><b>Misi Proyek:</b> {{ m.assignment_prompt }}</p>
              <div v-if="m.submission" class="text-xs text-emerald-800">
                <p v-if="m.submission.score !== null && m.submission.score !== undefined" class="font-bold">Nilai: {{ m.submission.score }}/100 — {{ m.submission.trainer_feedback }}</p>
                <a v-if="m.submission.attachment_url" :href="m.submission.attachment_url" target="_blank" rel="noopener" class="font-bold text-blue-700 underline">Lihat Lampiran Tugas</a>
              </div>
              <form class="grid grid-cols-1 gap-2 sm:grid-cols-3" @submit.prevent="submitProject(c.enrollment_id, m)">
                <input v-model="formOf(c.enrollment_id, m.id, m.submission).submission_url" type="url" placeholder="Link proyek (Scratch/GitHub)..." class="min-h-[40px] rounded-xl border border-slate-300 px-3 text-xs" />
                <input type="file" accept=".pdf,image/jpeg,image/png" class="min-h-[40px] rounded-xl border border-slate-300 bg-white px-2 py-1.5 text-xs" @change="formOf(c.enrollment_id, m.id, m.submission).attachment = $event.target.files?.[0] || null" />
                <button type="submit" :disabled="busyKey === (c.enrollment_id + ':' + m.id)" class="min-h-[40px] rounded-xl bg-blue-700 px-4 text-xs font-bold text-white disabled:opacity-60">Kumpulkan</button>
              </form>
            </div>
          </div>
        </section>
        <section v-if="tab === 'projects'" class="grid gap-3 sm:grid-cols-2">
          <p v-if="!data.projects.length" class="rounded-2xl bg-white p-6 text-center text-sm text-slate-500 sm:col-span-2">Belum ada karya tercatat.</p>
          <div v-for="p in data.projects" :key="p.id" class="rounded-2xl bg-white p-4 shadow-xs">
            <b class="text-[#0B2A5B]">{{ p.project_title }}</b>
            <a v-if="p.project_url" :href="p.project_url" target="_blank" rel="noopener" class="mt-2 block text-xs font-bold text-blue-700 underline">Buka Demo Proyek →</a>
          </div>
        </section>
      </template>
    </main>
  </div>
</template>
