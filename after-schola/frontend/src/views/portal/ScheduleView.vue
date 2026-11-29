<script setup>
// Jadwal (ORT-10): kelas aktif tiap anak, trainer, dan pertemuan yang akan datang (read-only).
import { onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import api from '@/lib/api'
import { downloadSessionIcs } from '@/lib/calendarIcs'
import { toast } from '@/lib/feedback'
import { formatDate } from '@/lib/format'
import { errMsg } from './portalCommon'

const loading = ref(true)
const loadError = ref('')
const classes = ref([])
const sessionExtras = ref({})
const enrollmentStudents = ref({})
const absenceTarget = ref(null)
const absenceForm = reactive({ reason_type: 'sakit', reason: '' })
const absenceBusy = ref(false)

function extraOf(sessionId, enrollment) {
  const sid = enrollmentStudents.value[String(enrollment?.enrollment_id)]
  if (sid) return sessionExtras.value[sessionId + ':' + sid] || null
  const prefix = sessionId + ':'
  for (const [k, v] of Object.entries(sessionExtras.value)) {
    if (k.startsWith(prefix)) return v
  }
  return null
}

function openAbsence(cls, session) {
  const ex = extraOf(session.id, cls)
  if (!ex?.student_id) return
  absenceTarget.value = { sessionId: session.id, studentId: ex.student_id, studentName: cls.student_name, date: session.date }
  absenceForm.reason_type = ex.absence_notice?.reason_type || 'sakit'
  absenceForm.reason = ex.absence_notice?.reason || ''
}

async function submitAbsence() {
  if (!absenceTarget.value) return
  absenceBusy.value = true
  try {
    await api.post('/parent/absence-notices', {
      class_session_id: absenceTarget.value.sessionId,
      student_id: absenceTarget.value.studentId,
      reason_type: absenceForm.reason_type,
      reason: absenceForm.reason.trim(),
    })
    toast.success('Pemberitahuan izin tidak hadir telah dikirim ke trainer.')
    absenceTarget.value = null
    await load()
  } catch (err) {
    toast.error(errMsg(err, 'Gagal mengirim izin tidak hadir.'))
  } finally {
    absenceBusy.value = false
  }
}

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
    sessionExtras.value = data.meta?.session_extras ?? {}
    enrollmentStudents.value = data.meta?.enrollment_students ?? {}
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
              <a
                v-if="extraOf(s.id, c)?.meeting_url"
                :href="extraOf(s.id, c).meeting_url"
                target="_blank"
                rel="noopener"
                class="inline-flex min-h-[44px] items-center gap-1 rounded-xl bg-blue-700 px-3 py-1.5 font-label-md text-label-md font-bold text-white hover:bg-blue-800"
              >
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">videocam</span>
                <span>Gabung Kelas Online</span>
              </a>
              <button
                v-if="extraOf(s.id, c)?.student_id"
                type="button"
                class="inline-flex min-h-[44px] items-center gap-1 rounded-xl border border-amber-300 bg-amber-50 px-3 py-1.5 font-label-md text-xs font-bold text-amber-900 hover:bg-amber-100"
                @click="openAbsence(c, s)"
              >
                <span>{{ extraOf(s.id, c)?.absence_notice ? 'Izin Terkirim (' + extraOf(s.id, c).absence_notice.reason_type + ')' : 'Izin Tidak Hadir' }}</span>
              </button>
            </div>
          </div>
        </div>
      </section>
    </div>

    <div v-if="absenceTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-[#0B2A5B]/50 p-4 backdrop-blur-sm" @click.self="absenceTarget = null">
      <form class="flex w-full max-w-md flex-col gap-3 rounded-3xl bg-white p-6 shadow-2xl" @submit.prevent="submitAbsence">
        <h2 class="font-headline-sm font-bold text-on-surface">Beritahu Izin Tidak Hadir</h2>
        <p class="text-xs text-on-surface-variant">{{ absenceTarget.studentName }} • {{ formatDate(absenceTarget.date) }}</p>
        <select v-model="absenceForm.reason_type" class="min-h-[44px] rounded-xl border border-outline-variant bg-white px-3 text-sm">
          <option value="sakit">Sakit</option>
          <option value="izin">Izin Sekolah / Pribadi</option>
          <option value="acara_keluarga">Acara Keluarga</option>
          <option value="lainnya">Lainnya</option>
        </select>
        <textarea v-model="absenceForm.reason" rows="3" required placeholder="Keterangan singkat untuk trainer..." class="rounded-xl border border-outline-variant px-3 py-2 text-sm"></textarea>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" class="min-h-[42px] rounded-xl px-4 text-sm" @click="absenceTarget = null">Batal</button>
          <button type="submit" :disabled="absenceBusy" class="min-h-[42px] rounded-xl bg-primary-container px-5 text-sm font-bold text-on-primary disabled:opacity-60">Kirim Izin</button>
        </div>
      </form>
    </div>
  </div>
</template>
