<script setup>
// Jadwal (ORT-10): kelas aktif tiap anak, trainer, dan pertemuan yang akan datang (read-only).
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import api from '@/lib/api'
import { downloadSessionIcs } from '@/lib/calendarIcs'
import { formatDate } from '@/lib/format'
import { errMsg } from './portalCommon'

const loading = ref(true)
const loadError = ref('')
const classes = ref([])

const MODE = { onsite: 'Tatap muka', online: 'Online' }
const ROLE = { utama: 'Trainer utama', asisten: 'Asisten' }

function countdownLabel(dateStr) {
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  const target = new Date(dateStr + 'T00:00:00')
  const diffDays = Math.round((target - today) / (1000 * 60 * 60 * 24))
  if (diffDays === 0) return 'Hari ini'
  if (diffDays === 1) return 'Besok'
  if (diffDays > 1 && diffDays <= 14) return diffDays + ' hari lagi'
  return ''
}

function saveSessionToCalendar(cls, session) {
  downloadSessionIcs({
    id: session.id,
    studentName: cls.student_name,
    className: cls.class.name,
    programName: cls.class.program,
    branchName: cls.class.branch,
    meetingNo: session.meeting_no,
    date: session.date,
    startTime: session.start_time,
    endTime: session.end_time,
    mode: session.mode,
    trainer: session.trainer,
  })
}

async function load() {
  try {
    const { data } = await api.get('/parent/schedule')
    classes.value = data.data
  } catch (err) {
    loadError.value = errMsg(err, 'Gagal memuat jadwal.')
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col pb-space-3xl">
    <div class="flex flex-col gap-space-2xs py-space-xl">
      <span class="font-label-sm text-label-sm font-semibold uppercase tracking-widest text-secondary">Portal Orang Tua</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Jadwal</h1>
    </div>

    <p v-if="loadError" class="rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ loadError }}</p>
    <div v-else-if="loading" class="h-24 animate-pulse rounded-2xl bg-surface-container"></div>

    <div v-else-if="!classes.length" class="rounded-2xl bg-surface-container-lowest px-space-lg py-space-2xl text-center font-body-md text-on-surface-variant">
      Belum ada kelas aktif. Jadwal muncul setelah anak ditempatkan di kelas.
      <div class="mt-space-sm"><RouterLink to="/portal" class="text-secondary hover:underline">Lihat status pendaftaran</RouterLink></div>
    </div>

    <div v-else class="flex flex-col gap-space-md">
      <section v-for="c in classes" :key="c.enrollment_id" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-col">
          <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">{{ c.student_name }} — {{ c.class.name }}</h2>
          <span class="font-body-sm text-body-sm text-on-surface-variant">{{ c.class.program }} • {{ c.class.level }} • {{ c.class.branch }}</span>
          <span v-if="c.trainers.length" class="font-body-sm text-body-sm text-on-surface-variant">
            {{ c.trainers.map((t) => `${t.name} (${ROLE[t.role] || t.role})`).join(', ') }}
          </span>
        </div>

        <p v-if="!c.sessions.length" class="font-body-md text-body-md text-on-surface-variant">Belum ada pertemuan terjadwal.</p>
        <div v-else class="flex flex-col gap-space-xs">
          <div v-for="s in c.sessions" :key="s.id" class="flex flex-wrap items-center justify-between gap-space-sm rounded-xl bg-surface-container-low px-space-md py-space-sm">
            <div class="flex flex-col gap-0.5">
              <div class="flex flex-wrap items-center gap-1.5">
                <span class="font-label-lg text-label-lg font-semibold text-on-surface">{{ formatDate(s.date) }}</span>
                <span
                  v-if="countdownLabel(s.date)"
                  class="rounded-full bg-primary-fixed px-2 py-0.5 text-[11px] font-semibold text-primary"
                >
                  {{ countdownLabel(s.date) }}
                </span>
              </div>
              <span class="font-body-sm text-body-sm text-on-surface-variant">
                Pertemuan {{ s.meeting_no }} • {{ s.start_time }}–{{ s.end_time }} • {{ MODE[s.mode] || s.mode }}
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-space-xs">
              <span v-if="s.trainer" class="font-body-sm text-body-sm text-on-surface-variant">{{ s.trainer }}</span>
              <button
                type="button"
                class="inline-flex min-h-[44px] items-center gap-1 rounded-xl border border-outline-variant bg-white px-3 py-1.5 font-label-md text-label-md font-semibold text-on-surface hover:bg-surface-container"
                @click="saveSessionToCalendar(c, s)"
              >
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">calendar_add_on</span>
                <span>Simpan .ics</span>
              </button>
            </div>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>
