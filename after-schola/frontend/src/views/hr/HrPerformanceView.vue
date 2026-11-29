<script setup>
// HR Slice 4: KPI Templates and Employee Performance Reviews with auto-pulled system metrics.
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { confirmDialog, toast } from '@/lib/feedback'
import { todayWib, unwrap } from '@/lib/format'

const loading = ref(true)
const error = ref('')
const tab = ref('reviews')
const reviews = ref([])
const templates = ref([])
const employees = ref([])
const departments = ref([])
const previewedMetrics = ref(null)

const tplForm = reactive({ code: '', name: '', department_id: '', weight_percent: 25, max_score: 100, metric_source: 'manual' })
const today = todayWib()
const revForm = reactive({
  employee_profile_id: '', period_label: new Date().getFullYear() + '-Q4', period_start: today.slice(0, 8) + '01', period_end: today,
  strengths: '', improvements: '', goals: '',
  scores: [{ kpi_name: 'Kualitas Kerja / Mengajar', weight_percent: 50, max_score: 100, score: 80, note: '' }, { kpi_name: 'Kedisiplinan & Kolaborasi', weight_percent: 50, max_score: 100, score: 85, note: '' }],
})
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-1.5 text-sm text-on-surface'
const RATING_LABEL = { outstanding: 'Sangat Baik', exceeds: 'Melampaui Target', meets: 'Sesuai Target', needs_improvement: 'Perlu Peningkatan', unsatisfactory: 'Di Bawah Standar' }

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [r, t, e, o] = await Promise.all([api.get('/hr/reviews'), api.get('/hr/kpi-templates'), api.get('/hr/employees?per_page=100'), api.get('/hr/options')])
    reviews.value = unwrap(r.data)
    templates.value = unwrap(t.data)
    employees.value = unwrap(e.data)
    departments.value = o.data.data?.departments || []
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat data KPI & kinerja.')
  } finally {
    loading.value = false
  }
}

async function pullMetrics() {
  if (!revForm.employee_profile_id) { toast.error('Pilih karyawan terlebih dahulu.'); return }
  try {
    const { data } = await api.get('/hr/employees/' + revForm.employee_profile_id + '/metrics', { params: { period_start: revForm.period_start, period_end: revForm.period_end } })
    previewedMetrics.value = data.data
    toast.success('Metrik operasional berhasil ditarik dari sistem.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menarik metrik sistem.'))
  }
}

function loadTemplatesIntoForm() {
  if (!templates.value.length) return
  revForm.scores = templates.value.filter((t) => t.is_active).map((t) => ({
    kpi_template_id: t.id, kpi_name: t.name, weight_percent: t.weight_percent, max_score: t.max_score, score: 80, note: '',
  }))
}

async function submitReview() {
  try {
    await api.post('/hr/reviews', { ...revForm, employee_profile_id: Number(revForm.employee_profile_id) })
    toast.success('Draft penilaian kinerja tersimpan.')
    previewedMetrics.value = null
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan penilaian kinerja.'))
  }
}

async function finalizeReview(r) {
  if (!(await confirmDialog('Finalisasi penilaian ' + r.employee?.name + ' (' + r.period_label + ')? Setelah final akan muncul di Portal Karyawan.', { title: 'Finalisasi Penilaian', confirmText: 'Finalisasi' }))) return
  try {
    await api.post('/hr/reviews/' + r.id + '/finalize')
    toast.success('Penilaian kinerja difinalisasi.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memfinalisasi penilaian.'))
  }
}

async function saveTemplate() {
  try {
    await api.post('/hr/kpi-templates', { ...tplForm, code: tplForm.code.trim().toUpperCase(), department_id: tplForm.department_id ? Number(tplForm.department_id) : null })
    Object.assign(tplForm, { code: '', name: '', weight_percent: 25 })
    toast.success('Template KPI ditambahkan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan template KPI.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-col gap-space-2xs pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Modul SDM &amp; HR</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">KPI &amp; Penilaian Kinerja</h1>
      <p class="font-body-md text-on-surface-variant">Evaluasi kinerja periodik dengan penarikan otomatis metrik ketepatan absensi, sesi mengajar, dan raport.</p>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm text-on-error-container">{{ error }}</p>

    <div class="grid grid-cols-2 gap-space-xs sm:w-96">
      <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'reviews' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'reviews'">Penilaian ({{ reviews.length }})</button>
      <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'templates' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'templates'">Template KPI ({{ templates.length }})</button>
    </div>

    <template v-if="tab === 'reviews'">
      <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="font-headline-sm font-bold text-on-surface">Buat Penilaian Kinerja Baru</h2>
          <div class="flex gap-2">
            <button type="button" class="min-h-[38px] rounded-lg border border-outline-variant px-3 text-xs font-bold text-primary" @click="pullMetrics">Tarik Metrik Sistem</button>
            <button v-if="templates.length" type="button" class="min-h-[38px] rounded-lg border border-outline-variant px-3 text-xs font-semibold" @click="loadTemplatesIntoForm">Muat Template KPI</button>
          </div>
        </div>

        <div v-if="previewedMetrics" class="grid grid-cols-2 gap-2 rounded-xl bg-blue-50/70 p-3 text-xs text-slate-800 sm:grid-cols-4">
          <div>Sesi Mengajar: <b>{{ previewedMetrics.metric_trainer_sessions }}</b></div>
          <div>Ketepatan Trainer: <b>{{ previewedMetrics.metric_trainer_punctuality_pct ?? '-' }}%</b></div>
          <div>Hadir Siswa: <b>{{ previewedMetrics.metric_student_attendance_pct ?? '-' }}%</b></div>
          <div>Absensi Staf: <b>{{ previewedMetrics.metric_staff_attendance_days }} hr ({{ previewedMetrics.metric_staff_punctuality_pct ?? '-' }}%)</b></div>
        </div>

        <form class="flex flex-col gap-space-sm" @submit.prevent="submitReview">
          <div class="grid grid-cols-1 gap-2 sm:grid-cols-4">
            <select v-model="revForm.employee_profile_id" required :class="inputCls"><option value="">Pilih Karyawan</option><option v-for="e in employees" :key="e.id" :value="e.id">{{ e.user?.name }} ({{ e.employee_code }})</option></select>
            <input v-model="revForm.period_label" required placeholder="Periode (mis. 2026-Q4)" :class="inputCls" />
            <input v-model="revForm.period_start" type="date" required :class="inputCls" />
            <input v-model="revForm.period_end" type="date" required :class="inputCls" />
          </div>
          <div v-for="(s, idx) in revForm.scores" :key="idx" class="grid grid-cols-2 gap-2 rounded-xl bg-surface-container-low p-2 sm:grid-cols-4">
            <input v-model="s.kpi_name" required placeholder="Nama Kriteria KPI" :class="inputCls" />
            <input v-model.number="s.weight_percent" type="number" min="1" max="100" placeholder="Bobot %" :class="inputCls" />
            <input v-model.number="s.score" type="number" min="0" :max="s.max_score" placeholder="Skor (0-100)" :class="inputCls" />
            <input v-model="s.note" placeholder="Catatan" :class="inputCls" />
          </div>
          <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
            <textarea v-model="revForm.strengths" rows="2" placeholder="Kekuatan utama" :class="inputCls"></textarea>
            <textarea v-model="revForm.improvements" rows="2" placeholder="Area pengembangan" :class="inputCls"></textarea>
            <textarea v-model="revForm.goals" rows="2" placeholder="Target periode berikutnya" :class="inputCls"></textarea>
          </div>
          <button type="submit" class="min-h-[44px] self-start rounded-xl bg-primary-container px-space-lg py-2 font-label-lg text-on-primary">Simpan Draft Penilaian</button>
        </form>
      </section>

      <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm font-bold text-on-surface">Daftar Penilaian Kinerja</h2>
        <p v-if="!reviews.length && !loading" class="text-sm text-on-surface-variant">Belum ada penilaian kinerja.</p>
        <div v-for="r in reviews" :key="r.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-surface-container p-space-sm">
          <div>
            <p class="font-label-lg font-bold text-on-surface">{{ r.employee?.name }} • {{ r.period_label }} • Skor <b>{{ r.final_score }}</b> ({{ RATING_LABEL[r.rating] || r.rating }})</p>
            <p class="text-xs text-on-surface-variant">{{ r.branch?.name }} • Sesi: {{ r.metrics?.trainer_sessions ?? 0 }} • Ketepatan Staf: {{ r.metrics?.staff_punctuality_pct ?? '-' }}%</p>
          </div>
          <div class="flex items-center gap-2">
            <span class="rounded-full bg-surface-container px-2.5 py-0.5 text-xs font-bold uppercase">{{ r.status }}</span>
            <button v-if="r.status === 'draft'" type="button" class="min-h-[38px] rounded-xl bg-emerald-600 px-3 text-xs font-bold text-white" @click="finalizeReview(r)">Finalisasi</button>
          </div>
        </div>
      </section>
    </template>

    <section v-if="tab === 'templates'" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <form class="grid grid-cols-1 gap-2 sm:grid-cols-3" @submit.prevent="saveTemplate">
        <input v-model="tplForm.code" required placeholder="Kode (KPI-01)" :class="inputCls" />
        <input v-model="tplForm.name" required placeholder="Nama Kriteria KPI" :class="inputCls" />
        <select v-model="tplForm.department_id" :class="inputCls"><option value="">Semua Departemen</option><option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option></select>
        <input v-model.number="tplForm.weight_percent" type="number" min="1" max="100" placeholder="Bobot %" :class="inputCls" />
        <select v-model="tplForm.metric_source" :class="inputCls">
          <option value="manual">Penilaian Manual</option>
          <option value="trainer_punctuality">Metrik Ketepatan Check-In Trainer</option>
          <option value="student_attendance">Metrik Kehadiran Siswa</option>
          <option value="report_timeliness">Metrik Publikasi Raport</option>
          <option value="staff_attendance">Metrik Absensi Staf</option>
        </select>
        <button type="submit" class="min-h-[42px] rounded-xl bg-primary-container px-4 text-sm font-bold text-on-primary">Tambah Template</button>
      </form>
      <div v-for="t in templates" :key="t.id" class="flex items-center justify-between rounded-xl bg-surface-container-low px-4 py-2 text-sm">
        <span><b>{{ t.name }}</b> ({{ t.code }}) • {{ t.department?.name || 'Global' }}</span>
        <span class="text-xs text-on-surface-variant">Bobot {{ t.weight_percent }}% • {{ t.metric_source }}</span>
      </div>
    </section>
  </div>
</template>
