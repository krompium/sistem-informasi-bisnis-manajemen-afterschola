<script setup>
// Detail anak (ORT-04, ORT-05): hasil trial, rekomendasi level, penawaran program, dan keputusan Lanjut / Tidak lanjut.
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import api from '@/lib/api'
import { confirmDialog, toast } from '@/lib/feedback'
import { trialGoogleCalendarUrl } from '@/lib/calendarIcs'
import { formatDateShort, formatRupiah, formatStamp } from '@/lib/format'
import JourneyStepper from './JourneyStepper.vue'
import { errMsg, inputCls, labelCls, scoreBadge, toneOf } from './portalCommon'

const route = useRoute()
const router = useRouter()
const child = ref(null)
const loading = ref(true)
const loadError = ref('')
const saving = ref(false)
const actionError = ref('')
const declining = ref(false)
const reason = ref('')
const confirmingRenewal = ref(false)
const renewError = ref('')
const journal = ref(null)
const journalTab = ref('notes')
const rescheduleOpen = ref(false)
const rescheduleSlots = ref([])
const rescheduleSlotId = ref('')
const rescheduleBusy = ref(false)
const cancelTrialBusy = ref(false)

async function cancelTrialSchedule() {
  if (!(await confirmDialog('Batalkan jadwal trial ' + child.value.name + '? Kursi jadwal akan dilepas kembali untuk peserta lain.', { title: 'Batalkan Jadwal Trial', confirmText: 'Ya, Batalkan Trial', danger: true }))) {
    return
  }
  cancelTrialBusy.value = true
  try {
    const { data } = await api.post('/parent/children/' + route.params.id + '/cancel-trial', { reason: 'Dibatalkan orang tua dari Portal' })
    child.value = data.data
    toast.success('Jadwal trial dibatalkan dan kursi telah dilepas.')
  } catch (err) {
    toast.error(errMsg(err, 'Gagal membatalkan jadwal trial.'))
  } finally {
    cancelTrialBusy.value = false
  }
}

const childAgeLabel = computed(() => {
  if (!child.value?.birth_date) return ''
  const dob = new Date(child.value.birth_date + 'T00:00:00')
  if (Number.isNaN(dob.getTime())) return ''
  const now = new Date()
  let y = now.getFullYear() - dob.getFullYear()
  const md = now.getMonth() - dob.getMonth()
  if (md < 0 || (md === 0 && now.getDate() < dob.getDate())) y -= 1
  return y > 0 && y < 30 ? y + ' tahun' : ''
})

const trialGcalHref = computed(() => {
  if (!child.value?.trial_starts_at) return ''
  return trialGoogleCalendarUrl({
    childName: child.value.name,
    programName: child.value.program?.name,
    branchName: child.value.branch?.name,
    trainerName: child.value.trial_trainer?.name,
    startsAt: child.value.trial_starts_at,
  })
})
const ATT_LABEL = { hadir: 'Hadir', izin: 'Izin', sakit: 'Sakit', alpha: 'Alpha' }
const ATT_TONE = { hadir: 'bg-emerald-100 text-emerald-800', izin: 'bg-blue-100 text-blue-800', sakit: 'bg-amber-100 text-amber-800', alpha: 'bg-red-100 text-red-700' }

async function openReschedule() {
  rescheduleOpen.value = true
  rescheduleSlotId.value = ''
  rescheduleSlots.value = []
  try {
    const { data } = await api.get('/public/trial-slots', { params: { program_id: child.value.program?.id } })
    rescheduleSlots.value = data.data ?? []
  } catch {
    rescheduleSlots.value = []
  }
}

async function submitReschedule() {
  if (!rescheduleSlotId.value) return
  rescheduleBusy.value = true
  try {
    await api.post('/parent/children/' + route.params.id + '/reschedule', { trial_slot_id: Number(rescheduleSlotId.value) })
    toast.success('Jadwal trial berhasil dipindahkan!')
    rescheduleOpen.value = false
    await load()
  } catch (err) {
    toast.error(errMsg(err, 'Gagal menjadwalkan ulang trial.'))
  } finally {
    rescheduleBusy.value = false
  }
}

const SCORE_LABELS = [
  ['enthusiasm', 'Antusiasme'],
  ['understanding', 'Pemahaman'],
  ['focus', 'Fokus'],
  ['collaboration', 'Kerja sama'],
]

const attended = computed(() => child.value?.evaluation?.attendance === 'hadir')
// Keputusan boleh diubah selama pendaftaran belum diajukan untuk verifikasi.
const canDecide = computed(
  () => attended.value && (!child.value.registration || ['draft', 'perlu_revisi'].includes(child.value.registration.status)),
)
const trialAveragePct = computed(() => {
  const scores = child.value?.evaluation?.scores
  if (!scores) return null
  const vals = SCORE_LABELS.map(([k]) => Number(scores[k])).filter((n) => !Number.isNaN(n) && n > 0)
  if (!vals.length) return null
  return Math.round((vals.reduce((a, b) => a + b, 0) / (vals.length * 5)) * 100)
})
const trialBadge = computed(() => scoreBadge(trialAveragePct.value))
const scoreBarWidth = (val) => Math.min(100, Math.max(0, ((Number(val) || 0) / 5) * 100)) + '%'

async function load() {
  loading.value = true
  loadError.value = ''
  journal.value = null
  try {
    const { data } = await api.get('/parent/children/' + route.params.id)
    child.value = data.data
    if (child.value?.stage === 'aktif') {
      // Load attendance streak and progress journal non-fatally so core child view still works.
      api.get('/parent/children/' + route.params.id + '/learning-journal')
        .then((res) => (journal.value = res.data.data))
        .catch(() => {})
    }
  } catch (err) {
    loadError.value = err.response?.status === 404 ? 'Data anak tidak ditemukan.' : errMsg(err, 'Gagal memuat data anak.')
  } finally {
    loading.value = false
  }
}

// ORT-12: perpanjangan langsung menerbitkan invoice (tanpa verifikasi ulang), jadi ortu dibawa ke halaman tagihan.
async function renew() {
  saving.value = true
  renewError.value = ''
  try {
    await api.post(`/parent/children/${child.value.id}/renewal`)
    router.push('/portal/tagihan')
  } catch (err) {
    renewError.value = errMsg(err, 'Gagal mengajukan perpanjangan.')
    confirmingRenewal.value = false
  } finally {
    saving.value = false
  }
}

async function decide(decision) {
  saving.value = true
  actionError.value = ''
  try {
    const { data } = await api.post(`/parent/children/${child.value.id}/decision`, {
      decision,
      reason: decision === 'tidak' ? reason.value || undefined : undefined,
    })
    child.value = data.data
    declining.value = false
    reason.value = ''
    toast.success(decision === 'lanjut' ? 'Keputusan tersimpan! Silakan lengkapi pendaftaran.' : 'Keputusan tersimpan.')
  } catch (err) {
    actionError.value = errMsg(err, 'Gagal menyimpan keputusan.')
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col pb-space-3xl">
    <div class="pt-space-lg">
      <RouterLink to="/portal" class="font-label-lg text-label-lg text-secondary hover:underline">← Kembali ke beranda</RouterLink>
    </div>

    <p v-if="loadError" class="mt-space-md rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ loadError }}</p>
    <div v-else-if="loading" class="mt-space-md h-24 animate-pulse rounded-2xl bg-surface-container"></div>

    <template v-else-if="child">
      <div class="flex flex-wrap items-start justify-between gap-space-sm py-space-lg">
        <div class="flex flex-col gap-space-2xs">
          <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">{{ child.name }}</h1>
          <p class="font-body-md text-body-md text-on-surface-variant">
            {{ child.program?.name }} • {{ child.branch?.name }} • {{ child.education_level?.toUpperCase() }}<template v-if="child.origin_class"> ({{ child.origin_class }})</template><template v-if="childAgeLabel"> • {{ childAgeLabel }}</template> • {{ child.origin_school }}
          </p>
        </div>
        <span :class="['rounded-full px-3 py-1 font-label-sm text-label-sm font-semibold', toneOf(child.stage)]">{{ child.stage_label }}</span>
      </div>

      <div class="mb-space-md">
        <JourneyStepper :stage="child.stage" />
      </div>

      <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-space-xs">
          <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Hasil trial</h2>
          <span v-if="attended && trialAveragePct !== null" :class="['inline-flex items-center gap-1 rounded-full px-3 py-1 font-label-sm text-label-sm font-semibold', trialBadge.cls]">
            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">{{ trialBadge.icon }}</span>
            <span>{{ trialBadge.label }} ({{ trialAveragePct }}%)</span>
          </span>
        </div>

        <form v-if="rescheduleOpen" class="mt-2 flex flex-col gap-2 rounded-xl border border-blue-200 bg-blue-50/60 p-3" @submit.prevent="submitReschedule">
          <label class="text-xs font-bold text-[#0B2A5B]">Pilih Slot Trial Pengganti</label>
          <select v-model="rescheduleSlotId" required :class="inputCls">
            <option value="" disabled>{{ rescheduleSlots.length ? 'Pilih slot baru…' : 'Belum ada slot tersedia' }}</option>
            <option v-for="s in rescheduleSlots" :key="s.id" :value="s.id">{{ s.branch?.name }} • {{ formatStamp(s.starts_at) }}{{ s.trainer?.name ? ' • Kak ' + s.trainer.name : '' }} • sisa {{ s.remaining }}</option>
          </select>
          <div class="flex gap-2">
            <button type="submit" :disabled="rescheduleBusy || !rescheduleSlotId" class="min-h-[40px] rounded-xl bg-primary-container px-4 text-xs font-bold text-on-primary disabled:opacity-60">Simpan Jadwal Baru</button>
            <button type="button" class="min-h-[40px] rounded-xl border border-outline-variant bg-white px-3 text-xs" @click="rescheduleOpen = false">Batal</button>
          </div>
        </form>
        <div v-if="!child.evaluation" class="flex flex-col gap-2.5">
          <div v-if="child.trial_missed" class="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-xs font-semibold text-amber-950">
            <b>Jadwal Trial Terlewat:</b> Waktu sesi trial sebelumnya sudah lewat. Silakan jadwalkan ulang ke slot lain di bawah ini.
          </div>
          <p v-if="child.trial_starts_at" class="font-body-md text-body-md text-on-surface-variant">
            Trial dijadwalkan <b>{{ formatStamp(child.trial_starts_at) }}</b><template v-if="child.trial_trainer?.name"> bersama pengajar <b>Kak {{ child.trial_trainer.name }}</b></template>. Hasil akan muncul di sini setelah trial dievaluasi pengajar.
          </p>
          <p v-else class="font-body-md text-body-md text-on-surface-variant">
            Belum ada jadwal trial aktif. Anda dapat memilih jadwal trial baru kapan saja.
          </p>
          <div class="flex flex-wrap gap-2">
            <a
              v-if="trialGcalHref && !child.trial_missed"
              :href="trialGcalHref"
              target="_blank"
              rel="noopener"
              class="inline-flex min-h-[42px] items-center gap-1 rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white hover:bg-emerald-700"
            >
              <span class="material-symbols-outlined text-[16px]" aria-hidden="true">calendar_add_on</span>
              <span>Tambah ke Google Calendar</span>
            </a>
            <button type="button" class="min-h-[42px] rounded-xl border border-primary/40 px-4 text-xs font-bold text-primary hover:bg-blue-50" @click="openReschedule">Jadwal Ulang Trial</button>
            <button
              v-if="child.can_cancel_trial"
              type="button"
              :disabled="cancelTrialBusy"
              class="min-h-[42px] rounded-xl border border-red-300 bg-white px-4 text-xs font-bold text-red-700 hover:bg-red-50 disabled:opacity-60"
              @click="cancelTrialSchedule"
            >
              {{ cancelTrialBusy ? 'Membatalkan…' : 'Batalkan Jadwal Trial' }}
            </button>
          </div>
        </div>
        <div v-else-if="!attended" class="flex flex-col gap-2">
          <p class="font-body-md text-body-md text-on-surface-variant">
            Anak tidak hadir saat trial, jadi belum ada hasil. Anda dapat memilih jadwal trial baru di bawah ini.
          </p>
          <button type="button" class="min-h-[42px] self-start rounded-xl bg-primary-container px-4 text-xs font-bold text-on-primary" @click="openReschedule">Jadwal Ulang Trial</button>
        </div>
        <template v-else>
          <div class="grid gap-space-xs sm:grid-cols-2">
            <div v-for="[key, label] in SCORE_LABELS" :key="key" class="flex flex-col gap-1.5 rounded-xl bg-surface-container-low px-space-md py-space-sm">
              <div class="flex items-center justify-between">
                <span class="font-label-lg text-label-lg text-on-surface">{{ label }}</span>
                <b class="font-label-lg text-label-lg text-primary">{{ child.evaluation.scores[key] ?? '-' }} / 5</b>
              </div>
              <div class="h-2 w-full overflow-hidden rounded-full bg-surface-container-high">
                <div class="h-full rounded-full bg-primary-container transition-all duration-500" :style="{ width: scoreBarWidth(child.evaluation.scores[key]) }"></div>
              </div>
            </div>
          </div>
          <div v-if="child.evaluation.strengths" class="flex flex-col gap-1">
            <span :class="labelCls">Kelebihan</span>
            <p class="font-body-md text-body-md text-on-surface">{{ child.evaluation.strengths }}</p>
          </div>
          <div v-if="child.evaluation.improvements" class="flex flex-col gap-1">
            <span :class="labelCls">Yang perlu ditingkatkan</span>
            <p class="font-body-md text-body-md text-on-surface">{{ child.evaluation.improvements }}</p>
          </div>
          <div v-if="child.evaluation.recommended_level" class="rounded-xl bg-primary-fixed px-space-md py-space-sm font-body-md text-body-md text-primary">
            Rekomendasi level: <b>{{ child.evaluation.recommended_level }}</b>
          </div>
        </template>
      </section>

      <section v-if="attended" class="mt-space-md flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Penawaran program</h2>
        <p class="font-body-md text-body-md text-on-surface">
          <b>{{ child.program?.name }}</b> di {{ child.branch?.name }} — {{ formatRupiah(child.program?.price) }}
        </p>

        <div v-if="child.decision" class="rounded-xl bg-surface-container-low px-space-md py-space-sm font-body-md text-body-md text-on-surface">
          Keputusan Anda:
          <b>{{ child.decision.decision === 'lanjut' ? 'Melanjutkan program' : child.decision.decision === 'tidak' ? 'Tidak melanjutkan' : 'Masih dipertimbangkan' }}</b>
          <span v-if="child.decision.reason"> — {{ child.decision.reason }}</span>
        </div>

        <template v-if="canDecide">
          <div v-if="!declining" class="flex flex-wrap gap-space-xs">
            <button
              v-if="child.decision?.decision !== 'lanjut'"
              :disabled="saving"
              class="rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 active:scale-95 disabled:opacity-60"
              @click="decide('lanjut')"
            >
              Lanjutkan program
            </button>
            <button
              v-if="child.decision?.decision !== 'tidak'"
              :disabled="saving"
              class="rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface transition-all hover:bg-surface-container-low disabled:opacity-60"
              @click="declining = true"
            >
              Tidak melanjutkan
            </button>
          </div>
          <form v-else class="flex flex-col gap-space-xs" @submit.prevent="decide('tidak')">
            <label :class="labelCls" for="decline-reason">Alasan (opsional)</label>
            <textarea id="decline-reason" v-model="reason" rows="3" maxlength="1000" :class="inputCls"></textarea>
            <div class="flex gap-space-xs">
              <button type="submit" :disabled="saving" class="rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary disabled:opacity-60">Konfirmasi</button>
              <button type="button" class="rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface hover:bg-surface-container-low" @click="declining = false">Batal</button>
            </div>
          </form>
        </template>
        <p v-else-if="child.registration" class="font-body-sm text-body-sm text-on-surface-variant">
          Pendaftaran sudah diajukan, keputusan tidak dapat diubah.
        </p>

        <RouterLink
          v-if="child.decision?.decision === 'lanjut'"
          :to="`/portal/anak/${child.id}/pendaftaran`"
          class="inline-block self-start rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 active:scale-95"
        >
          {{ canDecide ? 'Lengkapi pendaftaran' : 'Lihat status pendaftaran' }}
        </RouterLink>

        <p v-if="actionError" class="rounded-lg bg-error-container px-space-sm py-2 font-body-sm text-on-error-container">{{ actionError }}</p>
      </section>

      <section v-if="child.stage === 'aktif' && journal" class="mt-space-md flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-space-xs">
          <div>
            <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Jurnal Belajar &amp; Kehadiran</h2>
            <p class="font-body-sm text-body-sm text-on-surface-variant">Rekam jejak kehadiran dan catatan trainer tiap sesi.</p>
          </div>
          <span
            v-if="journal.summary.current_streak > 0"
            class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-3 py-1 font-label-sm text-label-sm font-bold text-amber-800"
          >
            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">local_fire_department</span>
            <span>{{ journal.summary.current_streak }} sesi beruntun!</span>
          </span>
        </div>

        <div class="grid grid-cols-1 gap-space-xs sm:grid-cols-3">
          <div class="rounded-xl bg-surface-container-low px-space-md py-space-sm">
            <span class="font-label-sm text-label-sm text-on-surface-variant">Tingkat kehadiran</span>
            <p class="font-headline-md text-headline-md font-bold text-primary">
              {{ journal.summary.attendance_rate !== null ? journal.summary.attendance_rate + '%' : '–' }}
            </p>
            <span class="font-body-sm text-body-sm text-on-surface-variant">{{ journal.summary.present_count }} dari {{ journal.summary.total_sessions }} sesi</span>
          </div>
          <div class="rounded-xl bg-surface-container-low px-space-md py-space-sm">
            <span class="font-label-sm text-label-sm text-on-surface-variant">Rekor hadir beruntun</span>
            <p class="font-headline-md text-headline-md font-bold text-amber-700">{{ journal.summary.best_streak }} sesi</p>
            <span class="font-body-sm text-body-sm text-on-surface-variant">Saat ini: {{ journal.summary.current_streak }} sesi</span>
          </div>
          <div class="rounded-xl bg-surface-container-low px-space-md py-space-sm">
            <span class="font-label-sm text-label-sm text-on-surface-variant">Catatan trainer</span>
            <p class="font-headline-md text-headline-md font-bold text-on-surface">{{ journal.progress_notes.length }}</p>
            <span class="font-body-sm text-body-sm text-on-surface-variant">Observasi perkembangan</span>
          </div>
        </div>

        <div class="grid grid-cols-2 gap-space-xs">
          <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg text-label-lg', journalTab === 'notes' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="journalTab = 'notes'">
            Catatan Progres ({{ journal.progress_notes.length }})
          </button>
          <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg text-label-lg', journalTab === 'attendance' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="journalTab = 'attendance'">
            Riwayat Hadir ({{ journal.attendances.length }})
          </button>
        </div>

        <div v-if="journalTab === 'notes'" class="flex flex-col gap-space-xs">
          <p v-if="!journal.progress_notes.length" class="rounded-xl bg-surface-container-low px-space-md py-space-md font-body-md text-body-md text-on-surface-variant">
            Belum ada catatan progres dari trainer.
          </p>
          <div v-for="n in journal.progress_notes" :key="n.id" class="flex flex-col gap-1 rounded-xl border border-blue-100 bg-blue-50/40 px-space-md py-space-sm">
            <div class="flex flex-wrap items-center justify-between gap-1 font-label-sm text-label-sm text-on-surface-variant">
              <b class="text-primary">{{ n.class_group || 'Kelas' }} • Pertemuan {{ n.meeting_no }}</b>
              <span>{{ formatDateShort(n.date) }}</span>
            </div>
            <p class="whitespace-pre-line font-body-md text-body-md text-on-surface">{{ n.note }}</p>
            <div v-if="n.project_title || n.attachment_url || n.project_url" class="mt-1 flex flex-wrap items-center gap-2 rounded-lg bg-white/90 p-2 text-xs">
              <img v-if="n.attachment_url" :src="n.attachment_url" :alt="n.project_title || 'Karya anak'" class="h-14 w-14 rounded-lg object-cover" />
              <div>
                <p v-if="n.project_title" class="font-bold text-[#0B2A5B]">Karya: {{ n.project_title }}</p>
                <a v-if="n.project_url" :href="n.project_url" target="_blank" rel="noopener" class="font-bold text-blue-700 underline">Lihat Demo Proyek →</a>
              </div>
            </div>
            <span v-if="n.trainer" class="font-label-sm text-label-sm text-on-surface-variant">Trainer: {{ n.trainer }}</span>
          </div>
        </div>

        <div v-else class="flex flex-col gap-space-xs">
          <p v-if="!journal.attendances.length" class="rounded-xl bg-surface-container-low px-space-md py-space-md font-body-md text-body-md text-on-surface-variant">
            Belum ada catatan kehadiran.
          </p>
          <div v-for="a in journal.attendances" :key="a.id" class="flex flex-wrap items-center justify-between gap-space-xs rounded-xl bg-surface-container-low px-space-md py-space-sm">
            <div class="flex flex-col">
              <span class="font-label-lg text-label-lg font-semibold text-on-surface">{{ formatDateShort(a.date) }} • Pertemuan {{ a.meeting_no }}</span>
              <span class="font-body-sm text-body-sm text-on-surface-variant">{{ a.class_group }}<template v-if="a.note"> • {{ a.note }}</template></span>
            </div>
            <span :class="['rounded-full px-3 py-0.5 font-label-sm text-label-sm font-semibold', ATT_TONE[a.attendance_status] || (a.is_present ? ATT_TONE.hadir : ATT_TONE.alpha)]">
              {{ ATT_LABEL[a.attendance_status] || (a.is_present ? 'Hadir' : 'Tidak hadir') }}
            </span>
          </div>
        </div>
      </section>

      <section v-if="child.stage === 'aktif'" class="mt-space-md flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Raport</h2>
        <RouterLink
          :to="`/portal/anak/${child.id}/raport`"
          class="inline-block self-start rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 active:scale-95"
        >
          Lihat raport
        </RouterLink>
      </section>

      <section v-if="child.stage === 'aktif'" class="mt-space-md flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Perpanjangan</h2>
        <p class="font-body-md text-body-md text-on-surface-variant">
          Ingin melanjutkan program periode berikutnya? Invoice perpanjangan terbit langsung setelah Anda mengajukan, tanpa verifikasi ulang.
        </p>
        <button
          v-if="!confirmingRenewal"
          class="inline-block self-start rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface transition-all hover:bg-surface-container-low"
          @click="confirmingRenewal = true"
        >
          Ajukan perpanjangan
        </button>
        <div v-else class="flex flex-wrap items-center gap-space-xs">
          <span class="font-body-md text-body-md text-on-surface">Terbitkan invoice perpanjangan sekarang?</span>
          <button :disabled="saving" class="rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary disabled:opacity-60" @click="renew">Ya, ajukan</button>
          <button class="rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface hover:bg-surface-container-low" @click="confirmingRenewal = false">Batal</button>
        </div>
        <p v-if="renewError" class="rounded-lg bg-error-container px-space-sm py-2 font-body-sm text-on-error-container">{{ renewError }}</p>
      </section>
    </template>
  </div>
</template>
