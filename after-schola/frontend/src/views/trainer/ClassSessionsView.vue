<script setup>
// Beranda & Sesi Kelas Trainer (Modul 7, TRN-02/06 + Mobile Teaching Companion Redesign):
// Hero sambutan personal, ringkasan sesi & estimasi honor, kartu fokus Sesi Hari Ini/Terdekat,
// pintasan cepat 1-ketuk (Trial, Karya, LMS, Raport, ESS), serta filter interaktif 360px-friendly.
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { formatRupiah, todayWib, unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

const ymd = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0')
const now = new Date()
const todayKey = todayWib()
const from = ymd(new Date(now.getFullYear(), now.getMonth(), now.getDate() - 7))
const to = ymd(new Date(now.getFullYear(), now.getMonth(), now.getDate() + 14))

const loading = ref(true)
const error = ref('')
const sessions = ref([])
const filterTab = ref('all')
const teachingSummary = ref(null)
const pendingLmsCount = ref(0)

const greeting = computed(() => {
  const h = new Date().getHours()
  if (h < 11) return 'Selamat pagi'
  if (h < 15) return 'Selamat siang'
  if (h < 18) return 'Selamat sore'
  return 'Selamat malam'
})

const todaySessions = computed(() => sessions.value.filter((s) => s.date === todayKey))
const upcomingSessions = computed(() => sessions.value.filter((s) => s.date >= todayKey && !s.is_locked))
const spotlightSession = computed(() => {
  const todayOpen = todaySessions.value.find((s) => !s.is_locked)
  if (todayOpen) return todayOpen
  if (todaySessions.value.length) return todaySessions.value[0]
  return upcomingSessions.value[0] || sessions.value[0] || null
})

const filteredSessions = computed(() => {
  if (filterTab.value === 'today') return sessions.value.filter((s) => s.date === todayKey)
  if (filterTab.value === 'upcoming') return sessions.value.filter((s) => s.date >= todayKey && !s.is_locked)
  if (filterTab.value === 'locked') return sessions.value.filter((s) => !!s.is_locked)
  return sessions.value
})

const days = computed(() => {
  const byDate = new Map()
  for (const s of filteredSessions.value) {
    byDate.set(s.date, [...(byDate.get(s.date) ?? []), s])
  }
  return [...byDate.entries()].map(([date, items]) => ({ date, items }))
})

const dayLabel = (d) => new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long' })

const quickActions = computed(() => [
  { to: '/trainer/evaluasi-trial', label: 'Evaluasi Trial', icon: 'assignment', tone: 'bg-blue-50 text-blue-800 border-blue-200' },
  { to: '/trainer/catatan-progres', label: 'Catatan & Karya', icon: 'auto_awesome', tone: 'bg-amber-50 text-amber-900 border-amber-200' },
  { to: '/trainer/lms-tugas', label: 'Tugas LMS', icon: 'assignment_turned_in', tone: 'bg-emerald-50 text-emerald-900 border-emerald-200', badge: pendingLmsCount.value || null },
  { to: '/trainer/evaluasi-siswa', label: 'Evaluasi Raport', icon: 'grading', tone: 'bg-purple-50 text-purple-900 border-purple-200' },
  { to: '/ess', label: 'Absen & Honor', icon: 'badge', tone: 'bg-stone-100 text-slate-800 border-stone-200' },
])

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/class-sessions', { params: { from, to, per_page: 100 } })
    sessions.value = unwrap(data)

    // Optional enrichment calls — failures must never break the core session list.
    api.get('/ess/overview')
      .then((res) => {
        if (res.data?.data?.teaching_summary) teachingSummary.value = res.data.data.teaching_summary
      })
      .catch(() => {})

    api.get('/lms/submissions')
      .then((res) => {
        const list = unwrap(res.data)
        pendingLmsCount.value = list.filter((sub) => sub.status === 'submitted').length
      })
      .catch(() => {})
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat sesi kelas.')
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <!-- Mobile-First Trainer Teaching Companion Hero -->
    <section class="relative mt-space-md overflow-hidden rounded-[2rem] bg-gradient-to-br from-[#071D42] via-[#0B2A5B] to-[#1D4ED8] p-5 text-white shadow-lg sm:p-7">
      <div class="pointer-events-none absolute -right-10 -top-10 h-44 w-44 rounded-full bg-amber-400/20 blur-2xl"></div>
      <div class="relative z-10 flex flex-wrap items-start justify-between gap-3">
        <div>
          <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-amber-300">
            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">cast_for_education</span>
            <span>Teaching Companion • Sesi Kelas</span>
          </span>
          <h1 class="mt-2 font-headline-xl text-2xl font-extrabold tracking-tight sm:text-3xl">
            {{ greeting }}, {{ auth.user?.name || 'Trainer' }}
          </h1>
          <p class="mt-1 text-xs text-blue-100 sm:text-sm">
            Pilih sesi untuk check-in, absen 4 status, dan catat karya siswa dengan cepat dari HP.
          </p>
        </div>

        <RouterLink
          v-if="teachingSummary"
          to="/ess"
          class="flex flex-col rounded-2xl border border-white/20 bg-white/10 px-4 py-2.5 text-right backdrop-blur-xs transition hover:bg-white/20"
        >
          <span class="text-[10px] font-bold uppercase tracking-wider text-blue-200">Bulan Ini ({{ teachingSummary.total_sessions }} Sesi)</span>
          <b class="font-mono text-base font-extrabold text-amber-300">{{ formatRupiah(teachingSummary.estimated_honor) }}</b>
        </RouterLink>
      </div>

      <!-- Compact Stats Strip -->
      <div v-if="!loading && !error" class="relative z-10 mt-4 grid grid-cols-3 gap-2">
        <div class="rounded-2xl bg-white/10 p-3 backdrop-blur-xs">
          <span class="block text-[10px] font-semibold uppercase text-blue-200">Hari Ini</span>
          <p class="mt-0.5 text-xl font-extrabold text-white">{{ todaySessions.length }} <span class="text-[11px] font-normal text-blue-200">sesi</span></p>
        </div>
        <div class="rounded-2xl bg-white/10 p-3 backdrop-blur-xs">
          <span class="block text-[10px] font-semibold uppercase text-blue-200">Aktif / Mendatang</span>
          <p class="mt-0.5 text-xl font-extrabold text-emerald-300">{{ upcomingSessions.length }}</p>
        </div>
        <RouterLink to="/trainer/lms-tugas" class="rounded-2xl bg-white/10 p-3 backdrop-blur-xs transition hover:bg-white/20">
          <span class="block text-[10px] font-semibold uppercase text-blue-200">Tugas LMS</span>
          <p class="mt-0.5 text-xl font-extrabold" :class="pendingLmsCount ? 'text-amber-300' : 'text-white'">{{ pendingLmsCount }}</p>
        </RouterLink>
      </div>

      <!-- Spotlight Card: Active / Next Teaching Session -->
      <div v-if="!loading && spotlightSession" class="relative z-10 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300/40 bg-white/15 p-4 backdrop-blur-xs">
        <div>
          <span class="inline-flex items-center gap-1 rounded-full bg-amber-400 px-2.5 py-0.5 text-[10px] font-extrabold uppercase text-[#0B2A5B]">
            {{ spotlightSession.date === todayKey ? 'Sesi Hari Ini' : 'Sesi Berikutnya' }}
          </span>
          <p class="mt-1.5 text-base font-extrabold text-white">
            {{ spotlightSession.class_group?.name }} • Pertemuan {{ spotlightSession.meeting_no }}
          </p>
          <p class="text-xs text-blue-100">
            {{ dayLabel(spotlightSession.date) }} • {{ spotlightSession.start_time }}–{{ spotlightSession.end_time }} WIB •
            {{ spotlightSession.mode === 'online' ? 'Online' : 'Onsite' }}
            <template v-if="spotlightSession.branch_room"> • {{ spotlightSession.branch_room.name }}</template>
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <a
            v-if="spotlightSession.meeting_url"
            :href="spotlightSession.meeting_url"
            target="_blank"
            rel="noopener"
            class="inline-flex min-h-[44px] items-center gap-1.5 rounded-full border border-white/35 bg-white/15 px-4 text-xs font-extrabold text-white hover:bg-white/25"
          >
            <span class="material-symbols-outlined text-[17px]" aria-hidden="true">videocam</span>
            <span>Ruang Online</span>
          </a>
          <RouterLink
            :to="'/trainer/sesi-kelas/' + spotlightSession.id"
            class="inline-flex min-h-[44px] items-center gap-1.5 rounded-full bg-[#F8B21B] px-5 text-xs font-extrabold text-[#0B2A5B] shadow-md transition hover:brightness-95 active:scale-[0.99]"
          >
            <span>{{ spotlightSession.is_locked ? 'Lihat Rekap Sesi' : 'Mulai Sesi & Absen' }}</span>
            <span class="material-symbols-outlined text-[17px]" aria-hidden="true">arrow_forward</span>
          </RouterLink>
        </div>
      </div>
    </section>

    <!-- 1-Tap Quick Actions Grid (Mobile 360px friendly) -->
    <section class="no-scrollbar flex gap-2 overflow-x-auto pb-1 sm:grid sm:grid-cols-5">
      <RouterLink
        v-for="act in quickActions"
        :key="act.to"
        :to="act.to"
        class="relative flex min-h-[56px] min-w-[132px] shrink-0 items-center gap-2.5 rounded-2xl border px-3.5 py-2.5 text-xs font-extrabold shadow-2xs transition hover:brightness-95 sm:min-w-0"
        :class="act.tone"
      >
        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">{{ act.icon }}</span>
        <span class="leading-tight">{{ act.label }}</span>
        <span v-if="act.badge" class="ml-auto rounded-full bg-emerald-600 px-1.5 py-0.5 text-[10px] font-extrabold text-white">{{ act.badge }}</span>
      </RouterLink>
    </section>

    <!-- Interactive Filter Pills -->
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div class="flex flex-wrap gap-1.5">
        <button
          v-for="f in [
            { id: 'all', label: 'Semua (' + sessions.length + ')' },
            { id: 'today', label: 'Hari Ini (' + todaySessions.length + ')' },
            { id: 'upcoming', label: 'Mendatang (' + upcomingSessions.length + ')' },
            { id: 'locked', label: 'Terkunci' },
          ]"
          :key="f.id"
          type="button"
          class="min-h-[38px] rounded-full px-3.5 text-xs font-bold transition"
          :class="filterTab === f.id ? 'bg-[#0B2A5B] text-white shadow-2xs' : 'border border-stone-200 bg-white text-stone-700 hover:bg-stone-50'"
          @click="filterTab = f.id"
        >
          {{ f.label }}
        </button>
      </div>
      <span class="text-[11px] font-medium text-stone-500">Rentang 7 hari lalu s.d. 14 hari ke depan</span>
    </div>

    <!-- Loading / Error / Empty -->
    <div v-if="loading" class="space-y-space-sm">
      <div v-for="i in 3" :key="i" class="h-20 animate-pulse rounded-2xl bg-surface-container"></div>
    </div>
    <div v-else-if="error" class="rounded-2xl bg-error-container px-space-lg py-space-md font-body-md text-body-md text-on-error-container">{{ error }}</div>
    <div v-else-if="!days.length" class="flex flex-col items-center gap-2 rounded-3xl border border-dashed border-stone-300 bg-white px-space-lg py-space-2xl text-center">
      <span class="material-symbols-outlined text-[38px] text-stone-400">event_available</span>
      <p class="font-headline-sm font-bold text-on-surface">Tidak ada sesi pada filter ini</p>
      <p class="text-xs text-stone-500">Coba pilih filter "Semua" atau cek menu Jadwal Saya untuk melihat seluruh kalender.</p>
    </div>

    <!-- Grouped Session Cards -->
    <div v-else class="flex flex-col gap-space-md">
      <section v-for="day in days" :key="day.date" class="flex flex-col gap-2">
        <div class="flex items-center gap-2">
          <span
            class="h-2.5 w-2.5 rounded-full"
            :class="day.date === todayKey ? 'bg-amber-500' : 'bg-stone-300'"
          ></span>
          <h2 :class="['text-xs font-extrabold uppercase tracking-wider', day.date === todayKey ? 'text-[#0B2A5B]' : 'text-stone-500']">
            {{ day.date === todayKey ? 'Hari ini • ' : '' }}{{ dayLabel(day.date) }}
          </h2>
        </div>

        <div class="flex flex-col gap-2.5">
          <RouterLink
            v-for="s in day.items"
            :key="s.id"
            :to="'/trainer/sesi-kelas/' + s.id"
            class="as-card-lift flex min-h-[68px] items-center gap-3 rounded-2xl border bg-white px-4 py-3 shadow-2xs transition active:scale-[0.99]"
            :class="day.date === todayKey && !s.is_locked ? 'border-blue-200 ring-1 ring-blue-100' : 'border-stone-200'"
          >
            <div
              class="flex h-12 w-16 shrink-0 flex-col items-center justify-center rounded-xl text-center font-mono"
              :class="s.is_locked ? 'bg-stone-100 text-stone-500' : 'bg-blue-50 text-[#0B2A5B]'"
            >
              <b class="text-xs leading-tight">{{ s.start_time }}</b>
              <span class="text-[10px] opacity-75">{{ s.end_time }}</span>
            </div>

            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
              <span class="truncate text-sm font-extrabold text-[#0B2A5B]">{{ s.class_group.name }}</span>
              <span class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-stone-500">
                <span>Pertemuan ke-{{ s.meeting_no }}</span>
                <span>•</span>
                <span :class="s.mode === 'online' ? 'font-bold text-blue-700' : 'font-semibold text-emerald-800'">
                  {{ s.mode === 'online' ? 'Online' : 'Onsite' }}
                </span>
                <template v-if="s.branch_room">
                  <span>•</span>
                  <span>{{ s.branch_room.name }}</span>
                </template>
              </span>
            </div>

            <div class="flex shrink-0 items-center gap-1.5">
              <span v-if="s.is_substitute" class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-extrabold text-amber-900">Pengganti</span>
              <span v-if="s.is_locked" class="inline-flex items-center gap-0.5 rounded-full bg-stone-100 px-2 py-0.5 text-[10px] font-bold text-stone-600" title="Sesi dikunci">
                <span class="material-symbols-outlined text-[13px]" aria-hidden="true">lock</span>
                <span>Terkunci</span>
              </span>
              <span class="material-symbols-outlined text-[20px] text-stone-400" aria-hidden="true">chevron_right</span>
            </div>
          </RouterLink>
        </div>
      </section>
    </div>
  </div>
</template>
