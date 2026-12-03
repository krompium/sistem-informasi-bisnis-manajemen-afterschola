<script setup>
// Playful Adventure Studio for Students (/siswa):
// Interactive Avatar & Color Theme Picker, Live XP & Creator Level, Pending Mission Counter,
// 1-Click Google Calendar, Mobile Bottom Dock, & Clean Sibling Account Switcher (MF-44).
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { sessionGoogleCalendarUrl } from '@/lib/calendarIcs'
import { toast } from '@/lib/feedback'
import { formatDateShort } from '@/lib/format'

const router = useRouter()
const loading = ref(true)
const data = ref(null)
const tab = ref('schedule')
const forms = reactive({})
const busyKey = ref(null)
const studioOpen = ref(false)

const AVATARS = [
  { id: 'robo', name: 'Robo-X', emoji: '🤖', bg: 'bg-blue-100' },
  { id: 'astro', name: 'Astro', emoji: '🧑‍🚀', bg: 'bg-amber-100' },
  { id: 'cat', name: 'Cat Coder', emoji: '🐱', bg: 'bg-pink-100' },
  { id: 'fox', name: 'Fox Dev', emoji: '🦊', bg: 'bg-orange-100' },
  { id: 'panda', name: 'Panda AI', emoji: '🐼', bg: 'bg-emerald-100' },
]

const THEMES = [
  { id: 'ocean', name: 'Samudra', hero: 'from-[#071D42] via-[#0B2A5B] to-[#1D4ED8]', accent: 'bg-[#0B2A5B]' },
  { id: 'galaxy', name: 'Galaksi', hero: 'from-[#1E1B4B] via-[#4C1D95] to-[#7C3AED]', accent: 'bg-[#4C1D95]' },
  { id: 'forest', name: 'Hutan Kode', hero: 'from-[#064E3B] via-[#047857] to-[#0D9488]', accent: 'bg-[#047857]' },
  { id: 'sunset', name: 'Senja', hero: 'from-[#7C2D12] via-[#C2410C] to-[#D97706]', accent: 'bg-[#C2410C]' },
]

const avatarIdx = ref(Number(localStorage.getItem('afterschola_student_avatar') || 0) % AVATARS.length)
const themeId = ref(localStorage.getItem('afterschola_student_theme') || 'ocean')
const currentAvatar = computed(() => AVATARS[avatarIdx.value] || AVATARS[0])
const currentTheme = computed(() => THEMES.find((t) => t.id === themeId.value) || THEMES[0])

function selectAvatar(idx) {
  avatarIdx.value = idx
  localStorage.setItem('afterschola_student_avatar', String(idx))
  toast.success('Avatar diubah ke ' + AVATARS[idx].name + ' ' + AVATARS[idx].emoji)
}

function selectTheme(id) {
  themeId.value = id
  localStorage.setItem('afterschola_student_theme', id)
}

const totalXp = computed(() => {
  const s = data.value?.stats
  if (!s) return 100
  const reviewedCount = (data.value?.classes || []).flatMap((c) => c.modules || []).filter((m) => m.submission?.status === 'reviewed').length
  return 100 + (s.present_sessions || 0) * 50 + (s.projects_count || 0) * 80 + reviewedCount * 75
})
const creatorLevel = computed(() => Math.floor(totalXp.value / 250) + 1)
const xpProgressPct = computed(() => Math.min(100, Math.round(((totalXp.value % 250) / 250) * 100)))
const nextSession = computed(() => data.value?.upcoming_sessions?.[0] || null)
const pendingMissionsCount = computed(() =>
  (data.value?.classes || [])
    .flatMap((c) => c.modules || [])
    .filter((m) => !m.submission || m.submission.status === 'needs_revision').length,
)

function nextSessionGcalUrl(s) {
  if (!s) return ''
  return sessionGoogleCalendarUrl({
    studentName: data.value?.student?.name || 'Siswa',
    className: s.class_name,
    programName: s.program_name || 'Kelas After Schola',
    branchName: s.room || 'Cabang After Schola',
    meetingNo: s.meeting_no,
    date: s.date,
    startTime: s.start_time,
    endTime: s.end_time,
    mode: s.mode,
    trainer: s.trainer,
  })
}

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
      data.value = null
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
    await api.post('/student/modules/' + mod.id + '/submissions', fd, { headers: { ...authHeaders() } })
    f.attachment = null
    toast.success('Keren! Misi proyekmu berhasil dikumpulkan! 🎉')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengumpulkan tugas.'))
  } finally {
    busyKey.value = null
  }
}

// MF-44: Completely purge student reactive state & token so siblings sharing 1 device never mix state.
async function logout() {
  await api.post('/student/logout', {}, { headers: authHeaders() }).catch(() => {})
  localStorage.removeItem('afterschola_student_token')
  data.value = null
  for (const k of Object.keys(forms)) delete forms[k]
  studioOpen.value = false
  router.replace('/masuk-siswa')
}

onMounted(load)
</script>

<template>
  <div data-shell="student" class="min-h-screen bg-[#FAF8F4] pb-24 text-slate-800 md:pb-16">
    <!-- Playful Interactive Studio Header -->
    <header class="bg-gradient-to-r px-4 pb-8 pt-5 text-white shadow-lg transition-all duration-300" :class="currentTheme.hero">
      <div class="mx-auto max-w-5xl">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div class="flex items-center gap-4">
            <button
              type="button"
              title="Ubah karakter avatar & warna tema!"
              class="relative flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl text-3xl shadow-md ring-2 ring-white/40 transition-transform hover:scale-105 active:scale-95"
              :class="currentAvatar.bg"
              @click="studioOpen = !studioOpen"
            >
              <span>{{ currentAvatar.emoji }}</span>
              <span class="absolute -bottom-1.5 -right-1.5 flex h-6 w-6 items-center justify-center rounded-full bg-amber-400 text-[12px] text-[#0B2A5B] shadow">🎨</span>
            </button>
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full bg-amber-400 px-2.5 py-0.5 text-[11px] font-extrabold text-[#0B2A5B]">⭐ Level {{ creatorLevel }} Kreator • {{ totalXp }} XP</span>
                <span class="font-mono text-[11px] text-white/80">{{ data?.student?.student_code }}</span>
              </div>
              <h1 class="mt-1 text-2xl font-extrabold sm:text-3xl">Halo, {{ data?.student?.name || 'Kreator' }}!</h1>
              <button type="button" class="text-xs font-semibold text-amber-200 underline decoration-dotted hover:text-white" @click="studioOpen = !studioOpen">
                {{ studioOpen ? 'Tutup Studio Karakter' : 'Ganti Avatar (' + currentAvatar.name + ') & Warna Tema' }}
              </button>
            </div>
          </div>

          <button
            type="button"
            class="inline-flex min-h-[42px] items-center gap-1.5 rounded-full border border-white/30 bg-white/15 px-4 text-xs font-extrabold text-white backdrop-blur-xs transition hover:bg-white/25"
            @click="logout"
          >
            <span class="material-symbols-outlined text-[16px]">switch_account</span>
            <span>Ganti Akun Anak / Keluar</span>
          </button>
        </div>

        <!-- Interactive Avatar & Theme Customizer Drawer -->
        <div v-if="studioOpen" class="mt-4 grid gap-3 rounded-2xl border border-white/20 bg-white/15 p-4 backdrop-blur-md sm:grid-cols-2">
          <div>
            <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-200">Pilih Karakter Favoritmu</span>
            <div class="mt-2 flex flex-wrap gap-2">
              <button
                v-for="(av, idx) in AVATARS"
                :key="av.id"
                type="button"
                class="flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition"
                :class="avatarIdx === idx ? 'bg-amber-400 text-[#0B2A5B] shadow' : 'bg-white/15 text-white hover:bg-white/25'"
                @click="selectAvatar(idx)"
              >
                <span class="text-base">{{ av.emoji }}</span>
                <span>{{ av.name }}</span>
              </button>
            </div>
          </div>
          <div>
            <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-200">Pilih Warna Tema Portal</span>
            <div class="mt-2 flex flex-wrap gap-2">
              <button
                v-for="th in THEMES"
                :key="th.id"
                type="button"
                class="rounded-xl px-3 py-1.5 text-xs font-bold transition"
                :class="themeId === th.id ? 'bg-white text-[#0B2A5B] shadow' : 'bg-white/15 text-white hover:bg-white/25'"
                @click="selectTheme(th.id)"
              >
                {{ th.name }}
              </button>
            </div>
          </div>
        </div>

        <!-- XP Progress Bar -->
        <div class="mt-4 rounded-2xl bg-white/10 p-3 backdrop-blur-xs">
          <div class="mb-1 flex items-center justify-between text-[11px] font-bold">
            <span>Progres Menuju Level {{ creatorLevel + 1 }}</span>
            <span class="text-amber-300">{{ xpProgressPct }}%</span>
          </div>
          <div class="h-2.5 w-full overflow-hidden rounded-full bg-white/20">
            <div class="h-full rounded-full bg-gradient-to-r from-amber-300 to-amber-500 transition-all duration-500" :style="{ width: xpProgressPct + '%' }"></div>
          </div>
        </div>
      </div>
    </header>

    <main class="mx-auto -mt-4 max-w-5xl px-4">
      <div v-if="loading" class="h-44 animate-pulse rounded-3xl bg-stone-200"></div>
      <template v-else-if="data">
        <!-- Fun Stat Badges -->
        <div class="mb-5 grid grid-cols-3 gap-3">
          <div class="rounded-2xl border border-stone-200 bg-white p-4 text-center shadow-xs transition hover:-translate-y-0.5">
            <span class="text-xl">🏫</span>
            <p class="mt-1 text-2xl font-extrabold text-blue-700">{{ data.stats.active_classes }}</p>
            <span class="text-xs font-semibold text-stone-500">Kelas Aktif</span>
          </div>
          <div class="rounded-2xl border border-stone-200 bg-white p-4 text-center shadow-xs transition hover:-translate-y-0.5">
            <span class="text-xl">🔥</span>
            <p class="mt-1 text-2xl font-extrabold text-emerald-700">{{ data.stats.present_sessions }}</p>
            <span class="text-xs font-semibold text-stone-500">Sesi Hadir</span>
          </div>
          <div class="rounded-2xl border border-stone-200 bg-white p-4 text-center shadow-xs transition hover:-translate-y-0.5">
            <span class="text-xl">🏆</span>
            <p class="mt-1 text-2xl font-extrabold text-amber-600">{{ data.stats.projects_count }}</p>
            <span class="text-xs font-semibold text-stone-500">Karya Dibuat</span>
          </div>
        </div>

        <!-- Next Class Highlight Banner -->
        <section v-if="nextSession" class="mb-5 flex flex-wrap items-center justify-between gap-4 rounded-3xl border-2 border-amber-300 bg-gradient-to-r from-amber-50 to-white p-5 shadow-sm">
          <div>
            <span class="rounded-full bg-amber-200 px-2.5 py-0.5 text-[10px] font-extrabold uppercase text-amber-950">Kelas Berikutnya</span>
            <h2 class="mt-1 text-lg font-extrabold text-[#0B2A5B]">{{ nextSession.class_name }} • Pertemuan {{ nextSession.meeting_no }}</h2>
            <p class="text-xs text-stone-600">{{ formatDateShort(nextSession.date) }} • {{ nextSession.start_time }}–{{ nextSession.end_time }} WIB • Kak {{ nextSession.trainer }}<template v-if="nextSession.room"> • {{ nextSession.room }}</template></p>
          </div>
          <div class="flex flex-wrap gap-2">
            <a
              :href="nextSessionGcalUrl(nextSession)"
              target="_blank"
              rel="noopener"
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-2xl border border-emerald-300 bg-emerald-50 px-4 text-xs font-extrabold text-emerald-900 hover:bg-emerald-100"
            >
              <span class="material-symbols-outlined text-[18px]">calendar_add_on</span>
              <span>Google Calendar</span>
            </a>
            <a v-if="nextSession.meeting_url" :href="nextSession.meeting_url" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center gap-2 rounded-2xl bg-[#1D4ED8] px-5 text-xs font-extrabold text-white shadow-md hover:bg-blue-700">
              <span class="material-symbols-outlined text-[18px]">videocam</span>
              <span>Masuk Kelas Sekarang!</span>
            </a>
          </div>
        </section>

        <!-- Playful Pill Tabs (Desktop & Tablet) -->
        <div class="mb-5 hidden grid-cols-3 gap-2 rounded-2xl border border-stone-200 bg-white p-1.5 shadow-2xs md:grid">
          <button type="button" :class="['min-h-[44px] rounded-xl text-xs font-extrabold transition', tab === 'schedule' ? currentTheme.accent + ' text-white shadow' : 'text-stone-600 hover:bg-stone-50']" @click="tab = 'schedule'">📅 Jadwal Kelas</button>
          <button type="button" :class="['inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl text-xs font-extrabold transition', tab === 'lms' ? currentTheme.accent + ' text-white shadow' : 'text-stone-600 hover:bg-stone-50']" @click="tab = 'lms'">
            <span>🎯 Misi &amp; Materi</span>
            <span v-if="pendingMissionsCount > 0" class="rounded-full bg-amber-400 px-2 py-0.5 text-[10px] font-extrabold text-[#0B2A5B]">{{ pendingMissionsCount }}</span>
          </button>
          <button type="button" :class="['min-h-[44px] rounded-xl text-xs font-extrabold transition', tab === 'projects' ? currentTheme.accent + ' text-white shadow' : 'text-stone-600 hover:bg-stone-50']" @click="tab = 'projects'">🎨 Galeri Karyaku</button>
        </div>

        <!-- Tab Jadwal -->
        <section v-if="tab === 'schedule'" class="flex flex-col gap-3">
          <p v-if="!data.upcoming_sessions.length" class="rounded-3xl border border-stone-200 bg-white p-8 text-center text-sm text-stone-500">Belum ada jadwal kelas mendatang. Santai dulu ya! 😊</p>
          <div v-for="s in data.upcoming_sessions" :key="s.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-2xs transition hover:border-blue-200">
            <div class="flex items-center gap-3">
              <div class="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-xl bg-blue-50 text-blue-800">
                <span class="text-[10px] font-extrabold uppercase">Pert.</span>
                <b class="text-base leading-none">{{ s.meeting_no }}</b>
              </div>
              <div>
                <b class="text-sm text-[#0B2A5B]">{{ s.class_name }}</b>
                <p class="text-xs text-stone-600">{{ formatDateShort(s.date) }} • {{ s.start_time }}–{{ s.end_time }} • {{ s.mode }}<template v-if="s.room"> • {{ s.room }}</template></p>
              </div>
            </div>
            <a v-if="s.meeting_url" :href="s.meeting_url" target="_blank" rel="noopener" class="rounded-full bg-blue-700 px-4 py-2 text-xs font-bold text-white hover:bg-blue-800">Gabung Kelas Online</a>
          </div>
        </section>

        <!-- Tab Misi & Materi LMS -->
        <section v-if="tab === 'lms'" class="flex flex-col gap-5">
          <p v-if="!data.classes.length" class="rounded-3xl border border-stone-200 bg-white p-8 text-center text-sm text-stone-500">Belum ada kelas aktif untuk misi belajar.</p>
          <div v-for="c in data.classes" :key="c.enrollment_id" class="flex flex-col gap-3 rounded-3xl border border-stone-200 bg-white p-5 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-100 pb-3">
              <div>
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-700">{{ c.program_name }} • {{ c.level_name }}</span>
                <h2 class="text-lg font-extrabold text-[#0B2A5B]">{{ c.class_name }}</h2>
              </div>
              <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-800">{{ c.modules.length }} Misi</span>
            </div>

            <div v-for="m in c.modules" :key="m.id" class="flex flex-col gap-3 rounded-2xl border p-4 transition" :class="m.submission?.status === 'reviewed' ? 'border-emerald-200 bg-emerald-50/40' : 'border-stone-200 bg-[#FAF8F4]'">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                  <span class="text-lg">{{ m.submission?.status === 'reviewed' ? '🌟' : m.submission ? '🚀' : '🎯' }}</span>
                  <b class="text-sm text-[#0B2A5B]">#{{ m.sort_order }} {{ m.title }}</b>
                </div>
                <div class="flex flex-wrap gap-1.5">
                  <a v-if="m.material_url" :href="m.material_url" target="_blank" rel="noopener" class="rounded-full bg-[#0B2A5B] px-3 py-1 text-xs font-bold text-white">Buka Materi</a>
                  <a v-if="m.video_url" :href="m.video_url" target="_blank" rel="noopener" class="rounded-full border border-red-200 bg-red-50 px-3 py-1 text-xs font-bold text-red-700">🎬 Video</a>
                  <a v-if="m.slide_pdf_url" :href="m.slide_pdf_url" target="_blank" rel="noopener" class="rounded-full border border-stone-300 bg-white px-3 py-1 text-xs font-bold text-slate-700">📄 Slide PDF</a>
                  <a v-if="m.starter_file_url" :href="m.starter_file_url" target="_blank" rel="noopener" class="rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-bold text-blue-800">📦 Starter Kit</a>
                </div>
              </div>
              <p v-if="m.assignment_prompt" class="rounded-xl bg-amber-100/70 p-3 text-xs text-amber-950"><b>Misi Proyekmu:</b> {{ m.assignment_prompt }}</p>
              <div v-if="m.submission" class="rounded-xl bg-white p-3 text-xs shadow-2xs">
                <p v-if="m.submission.status === 'needs_revision'" class="font-extrabold text-amber-800">🛠️ Perlu Revisi dari Kak Trainer: {{ m.submission.trainer_feedback }}</p>
                <p v-else-if="m.submission.score !== null && m.submission.score !== undefined" class="font-extrabold text-emerald-700">🏆 Nilai Kamu: {{ m.submission.score }}/100 — {{ m.submission.trainer_feedback }}</p>
                <p v-else class="font-bold text-blue-700">🚀 Karyamu sudah terkirim dan sedang diperiksa Kak Trainer!</p>
                <a v-if="m.submission.attachment_url" :href="m.submission.attachment_url" target="_blank" rel="noopener" class="mt-1 inline-block font-bold text-blue-700 underline">Lihat Lampiran Tugas</a>
              </div>
              <form class="grid grid-cols-1 gap-2 sm:grid-cols-3" @submit.prevent="submitProject(c.enrollment_id, m)">
                <input v-model="formOf(c.enrollment_id, m.id, m.submission).submission_url" type="url" placeholder="Tempel link proyekmu (Scratch/GitHub)..." class="min-h-[42px] rounded-xl border border-stone-300 bg-white px-3 text-xs" />
                <input type="file" accept=".pdf,image/jpeg,image/png" class="min-h-[42px] rounded-xl border border-stone-300 bg-white px-2 py-2 text-xs" @change="formOf(c.enrollment_id, m.id, m.submission).attachment = $event.target.files?.[0] || null" />
                <button type="submit" :disabled="busyKey === (c.enrollment_id + ':' + m.id)" class="min-h-[42px] rounded-xl bg-gradient-to-r from-[#1D4ED8] to-[#0B2A5B] px-4 text-xs font-extrabold text-white shadow disabled:opacity-60">Kumpulkan Karyaku!</button>
              </form>
            </div>
          </div>
        </section>

        <!-- Tab Galeri Karyaku -->
        <section v-if="tab === 'projects'" class="grid gap-4 sm:grid-cols-2">
          <p v-if="!data.projects.length" class="rounded-3xl border border-stone-200 bg-white p-8 text-center text-sm text-stone-500 sm:col-span-2">Belum ada karya tercatat. Selesaikan proyek pertamamu di kelas ya! 🎨</p>
          <article v-for="p in data.projects" :key="p.id" class="overflow-hidden rounded-3xl border border-stone-200 bg-white shadow-xs transition hover:-translate-y-0.5">
            <img v-if="p.attachment_url" :src="p.attachment_url" :alt="p.project_title" class="h-36 w-full object-cover" />
            <div class="p-4">
              <span v-if="p.category" class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-extrabold uppercase text-amber-900">{{ p.category }}</span>
              <b class="mt-1.5 block text-base text-[#0B2A5B]">{{ p.project_title }}</b>
              <a v-if="p.project_url" :href="p.project_url" target="_blank" rel="noopener" class="mt-2 inline-block text-xs font-extrabold text-blue-700 hover:underline">Buka Demo Proyek →</a>
            </div>
          </article>
        </section>
      </template>
    </main>

    <!-- Mobile Floating Bottom Dock for Students -->
    <nav aria-label="Navigasi Portal Siswa" class="fixed bottom-3 left-3 right-3 z-40 grid grid-cols-3 gap-1.5 rounded-2xl border border-stone-200 bg-white/95 p-1.5 shadow-xl backdrop-blur-xl md:hidden">
      <button type="button" class="flex min-h-[48px] flex-col items-center justify-center rounded-xl text-[11px] font-extrabold transition" :class="tab === 'schedule' ? currentTheme.accent + ' text-white shadow' : 'text-stone-600'" @click="tab = 'schedule'">
        <span>📅</span><span>Jadwal</span>
      </button>
      <button type="button" class="relative flex min-h-[48px] flex-col items-center justify-center rounded-xl text-[11px] font-extrabold transition" :class="tab === 'lms' ? currentTheme.accent + ' text-white shadow' : 'text-stone-600'" @click="tab = 'lms'">
        <span>🎯</span><span>Misi &amp; Materi</span>
        <span v-if="pendingMissionsCount > 0" class="absolute right-3 top-1 rounded-full bg-amber-400 px-1.5 text-[9px] font-extrabold text-[#0B2A5B]">{{ pendingMissionsCount }}</span>
      </button>
      <button type="button" class="flex min-h-[48px] flex-col items-center justify-center rounded-xl text-[11px] font-extrabold transition" :class="tab === 'projects' ? currentTheme.accent + ' text-white shadow' : 'text-stone-600'" @click="tab = 'projects'">
        <span>🎨</span><span>Karyaku</span>
      </button>
    </nav>
  </div>
</template>
