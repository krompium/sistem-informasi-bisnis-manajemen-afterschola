<script setup>
// Jadwal (ORT-10 + DEF-01 Google Calendar + D-04 Live Make-Up Indicator + M-23 Cancel Absence Notice).
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import api from '@/lib/api'
import { downloadSessionIcs, sessionGoogleCalendarUrl } from '@/lib/calendarIcs'
import { confirmDialog, toast } from '@/lib/feedback'
import { formatDate } from '@/lib/format'
import { errMsg } from './portalCommon'

const loading = ref(true)
const loadError = ref('')
const classes = ref([])
const selectedChildFilter = ref('ALL')
const uniqueChildNames = computed(() => [...new Set(classes.value.map((c) => c.student_name).filter(Boolean))])
const visibleClasses = computed(() =>
  selectedChildFilter.value === 'ALL'
    ? classes.value
    : classes.value.filter((c) => c.student_name === selectedChildFilter.value),
)
const sessionExtras = ref({})
const enrollmentStudents = ref({})
const policyMeta = ref({ makeup_credit_notice_hours: 4, max_makeup_credits_per_cycle: 2 })
const absenceTarget = ref(null)
const absenceForm = reactive({ reason_type: 'sakit', reason: '' })
const absenceBusy = ref(false)
const cancellingNotice = ref(false)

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
  absenceTarget.value = {
    sessionId: session.id,
    studentId: ex.student_id,
    studentName: cls.student_name,
    date: session.date,
    startTime: session.start_time || '09:00',
    existingNoticeId: ex.absence_notice?.id || null,
  }
  absenceForm.reason_type = ex.absence_notice?.reason_type || 'sakit'
  absenceForm.reason = ex.absence_notice?.reason || ''
}

const makeupEligibility = computed(() => {
  if (!absenceTarget.value) return null
  const start = new Date(absenceTarget.value.date + 'T' + String(absenceTarget.value.startTime).slice(0, 5) + ':00+07:00')
  const hoursLeft = (start.getTime() - Date.now()) / (1000 * 60 * 60)
  const reqHours = Number(policyMeta.value.makeup_credit_notice_hours ?? 4)
  const maxCycle = Number(policyMeta.value.max_makeup_credits_per_cycle ?? 2)
  return {
    eligible: hoursLeft >= reqHours,
    reqHours,
    maxCycle,
    past: hoursLeft < 0,
  }
})

async function submitAbsence() {
  if (!absenceTarget.value) return
  absenceBusy.value = true
  try {
    const { data } = await api.post('/parent/absence-notices', {
      class_session_id: absenceTarget.value.sessionId,
      student_id: absenceTarget.value.studentId,
      reason_type: absenceForm.reason_type,
      reason: absenceForm.reason.trim(),
    })
    if (data?.makeup_credit_granted) {
      toast.success('Izin terkirim & +1 Kredit Make-Up Class otomatis diterbitkan!')
    } else if (data?.makeup_credit_capped) {
      toast.success('Izin terkirim ke trainer. Batas Make-Up Credit siklus ini (' + (data.max_makeup_credits_per_cycle ?? 2) + 'x) telah tercapai.')
    } else {
      toast.success('Pemberitahuan izin tidak hadir telah dikirim ke trainer.')
    }
    absenceTarget.value = null
    await load()
  } catch (err) {
    toast.error(errMsg(err, 'Gagal mengirim izin tidak hadir.'))
  } finally {
    absenceBusy.value = false
  }
}

async function cancelAbsenceNotice() {
  if (!absenceTarget.value?.existingNoticeId) return
  if (!(await confirmDialog('Batalkan pemberitahuan izin tidak hadir ini? Kredit Make-Up yang belum dipakai juga akan dibatalkan.', { title: 'Batalkan Izin', confirmText: 'Ya, Batalkan', danger: true }))) {
    return
  }
  cancellingNotice.value = true
  try {
    await api.delete('/parent/absence-notices/' + absenceTarget.value.existingNoticeId)
    toast.success('Pemberitahuan izin dibatalkan.')
    absenceTarget.value = null
    await load()
  } catch (err) {
    toast.error(errMsg(err, 'Gagal membatalkan izin.'))
  } finally {
    cancellingNotice.value = false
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

function sessionGcalHref(cls, session) {
  return sessionGoogleCalendarUrl({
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
    if (data.meta?.policy) policyMeta.value = data.meta.policy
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
      <div v-if="uniqueChildNames.length > 1" class="flex flex-wrap gap-1.5">
        <button type="button" class="min-h-[38px] rounded-full px-3.5 text-xs font-bold transition" :class="selectedChildFilter === 'ALL' ? 'bg-[#0B2A5B] text-white' : 'border border-outline-variant bg-white text-on-surface'" @click="selectedChildFilter = 'ALL'">Semua Anak ({{ uniqueChildNames.length }})</button>
        <button v-for="nm in uniqueChildNames" :key="nm" type="button" class="min-h-[38px] rounded-full px-3.5 text-xs font-bold transition" :class="selectedChildFilter === nm ? 'bg-[#0B2A5B] text-white' : 'border border-outline-variant bg-white text-on-surface'" @click="selectedChildFilter = nm">{{ nm }}</button>
      </div>
      <section v-for="c in visibleClasses" :key="c.enrollment_id" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-col">
          <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">{{ c.student_name }} — {{ c.class.name }}</h2>
          <span class="font-body-sm text-body-sm text-on-surface-variant">{{ c.class.program }} • {{ c.class.level }} • {{ c.class.branch }}</span>
          <span v-if="c.trainers.length" class="font-body-sm text-body-sm text-on-surface-variant">
            {{ c.trainers.map((t) => t.name + ' (' + (ROLE[t.role] || t.role) + ')').join(', ') }}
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
              <a
                :href="sessionGcalHref(c, s)"
                target="_blank"
                rel="noopener"
                class="inline-flex min-h-[44px] items-center gap-1 rounded-xl bg-emerald-600 px-3 py-1.5 font-label-md text-xs font-bold text-white hover:bg-emerald-700"
              >
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">calendar_add_on</span>
                <span>Google Calendar</span>
              </a>
              <button
                type="button"
                class="inline-flex min-h-[44px] items-center gap-1 rounded-xl border border-outline-variant bg-white px-3 py-1.5 font-label-md text-label-md font-semibold text-on-surface hover:bg-surface-container"
                @click="saveSessionToCalendar(c, s)"
              >
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">event_available</span>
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
        <p class="text-xs text-on-surface-variant">{{ absenceTarget.studentName }} • {{ formatDate(absenceTarget.date) }} ({{ absenceTarget.startTime }} WIB)</p>

        <div
          v-if="makeupEligibility"
          class="rounded-xl px-3 py-2 text-xs font-semibold"
          :class="makeupEligibility.past ? 'bg-red-50 text-red-800' : (makeupEligibility.eligible ? 'bg-emerald-50 text-emerald-900' : 'bg-amber-50 text-amber-950')"
        >
          <template v-if="makeupEligibility.past">
            Sesi ini sudah dimulai/lewat sehingga izin tidak dapat diajukan.
          </template>
          <template v-else-if="makeupEligibility.eligible">
            ✓ Memenuhi syarat <b>+1 Make-Up Class Credit</b> (lapor &ge; H-{{ makeupEligibility.reqHours }} jam, maks. {{ makeupEligibility.maxCycle }}x per siklus paket).
          </template>
          <template v-else>
            ⚠️ Kurang dari H-{{ makeupEligibility.reqHours }} jam sebelum sesi — izin tetap tercatat ke Trainer (Streak Freeze), namun tidak menerbitkan Make-Up Credit.
          </template>
        </div>

        <select v-model="absenceForm.reason_type" class="min-h-[44px] rounded-xl border border-outline-variant bg-white px-3 text-sm">
          <option value="sakit">Sakit</option>
          <option value="izin">Izin Sekolah / Pribadi</option>
          <option value="acara_keluarga">Acara Keluarga</option>
          <option value="lainnya">Lainnya</option>
        </select>
        <textarea v-model="absenceForm.reason" rows="3" required placeholder="Keterangan singkat untuk trainer..." class="rounded-xl border border-outline-variant px-3 py-2 text-sm"></textarea>
        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
          <button
            v-if="absenceTarget.existingNoticeId"
            type="button"
            :disabled="cancellingNotice"
            class="min-h-[42px] rounded-xl border border-red-200 bg-red-50 px-3.5 text-xs font-bold text-red-700 hover:bg-red-100 disabled:opacity-60"
            @click="cancelAbsenceNotice"
          >
            {{ cancellingNotice ? 'Membatalkan…' : 'Batalkan Izin' }}
          </button>
          <div class="ml-auto flex gap-2">
            <button type="button" class="min-h-[42px] rounded-xl px-4 text-sm" @click="absenceTarget = null">Tutup</button>
            <button type="submit" :disabled="absenceBusy || makeupEligibility?.past" class="min-h-[42px] rounded-xl bg-primary-container px-5 text-sm font-bold text-on-primary disabled:opacity-60">Kirim Izin</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</template>
