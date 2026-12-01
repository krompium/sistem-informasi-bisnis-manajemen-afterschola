<script setup>
// HR Slice 4: ATS Job Postings, Candidate Pipeline, Private CV Download & 1-Click Hire (auto-generated NIP & Contract No).
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { todayWib, unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const loading = ref(true)
const error = ref('')
const tab = ref('pipeline')
const jobs = ref([])
const applications = ref([])
const options = reactive({ branches: [], departments: [], positions: [] })

const jobForm = reactive({
  branch_id: '', department_id: '', job_position_id: '', title: '', employment_type: 'pkwt', work_mode: 'onsite',
  salary_min: '', salary_max: '', quota: 1, description: '', requirements: '', benefits: '', status: 'published', closes_at: '',
})

const hiringApp = ref(null)
const manualHireCodes = ref(false)
const hireForm = reactive({
  role: 'trainer', employee_code: '', join_date: todayWib(), ptkp_status: 'TK/0',
  base_salary: '', create_contract: true, contract_number: '', contract_end_date: '',
})
const hireBusy = ref(false)

const STAGES = ['applied', 'screening', 'micro_teaching', 'interview', 'offer', 'rejected']
const inputCls = 'mt-1 min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-1.5 text-sm text-on-surface'

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [j, a, o] = await Promise.all([api.get('/hr/jobs'), api.get('/hr/applications'), api.get('/hr/options')])
    jobs.value = unwrap(j.data)
    applications.value = unwrap(a.data)
    Object.assign(options, o.data.data || {})
    if (options.branches.length && !jobForm.branch_id) jobForm.branch_id = options.branches[0].id
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat data rekrutmen.')
  } finally {
    loading.value = false
  }
}

async function createJob() {
  try {
    await api.post('/hr/jobs', {
      ...jobForm,
      branch_id: Number(jobForm.branch_id),
      department_id: jobForm.department_id ? Number(jobForm.department_id) : null,
      job_position_id: jobForm.job_position_id ? Number(jobForm.job_position_id) : null,
      salary_min: jobForm.salary_min !== '' ? Number(jobForm.salary_min) : null,
      salary_max: jobForm.salary_max !== '' ? Number(jobForm.salary_max) : null,
      closes_at: jobForm.closes_at || null,
    })
    Object.assign(jobForm, { title: '', description: '', requirements: '', benefits: '' })
    toast.success('Lowongan berhasil diterbitkan ke halaman /karir.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal membuat lowongan.'))
  }
}

async function updateStage(app) {
  try {
    await api.put('/hr/applications/' + app.id + '/stage', { stage: app.stage, rating: app.rating || null, notes: app.notes || null })
    toast.success('Tahap kandidat ' + app.applicant_name + ' diperbarui.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengubah tahap kandidat.'))
    await load()
  }
}

async function downloadCv(app) {
  try {
    const res = await api.get('/hr/applications/' + app.id + '/resume', { responseType: 'blob' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(res.data)
    link.download = 'cv-' + app.applicant_name
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengunduh CV.'))
  }
}

function openHire(app) {
  hiringApp.value = app
  manualHireCodes.value = false
  const nextYear = new Date()
  nextYear.setFullYear(nextYear.getFullYear() + 1)
  Object.assign(hireForm, {
    role: 'trainer',
    employee_code: '',
    join_date: todayWib(),
    ptkp_status: 'TK/0',
    base_salary: '',
    create_contract: true,
    contract_number: '',
    contract_end_date: app.job?.employment_type === 'pkwtt' ? '' : nextYear.toISOString().slice(0, 10),
  })
}

async function confirmHire() {
  hireBusy.value = true
  try {
    const payload = {
      role: hireForm.role,
      join_date: hireForm.join_date,
      ptkp_status: hireForm.ptkp_status,
      base_salary: hireForm.base_salary !== '' ? Number(hireForm.base_salary) : null,
      create_contract: !!hireForm.create_contract,
      contract_end_date: hireForm.contract_end_date || null,
    }
    if (manualHireCodes.value && auth.isManagement) {
      if (hireForm.employee_code.trim()) payload.employee_code = hireForm.employee_code.trim().toUpperCase()
      if (hireForm.contract_number.trim()) payload.contract_number = hireForm.contract_number.trim()
    }
    const { data } = await api.post('/hr/applications/' + hiringApp.value.id + '/hire', payload)
    const nip = data?.data?.employee_code || ''
    toast.success('Kandidat berhasil di-hire (NIP: ' + nip + ')! Akun login & email atur password telah dikirim.')
    hiringApp.value = null
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memproses 1-Klik Hire.'))
  } finally {
    hireBusy.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-wrap items-center justify-between gap-2 pt-space-xl">
      <div>
        <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Modul SDM &amp; HR</span>
        <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Rekrutmen &amp; Applicant Tracking (ATS)</h1>
      </div>
      <RouterLink to="/karir" target="_blank" class="inline-flex min-h-[40px] items-center gap-1 rounded-xl border border-outline-variant bg-white px-4 text-xs font-bold text-primary">Lihat Halaman Karir Publik</RouterLink>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm text-on-error-container">{{ error }}</p>

    <div class="grid grid-cols-2 gap-space-xs sm:w-96">
      <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'pipeline' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'pipeline'">Pipeline Pelamar ({{ applications.length }})</button>
      <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'jobs' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'jobs'">Lowongan ({{ jobs.length }})</button>
    </div>

    <section v-if="tab === 'pipeline'" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!applications.length && !loading" class="text-sm text-on-surface-variant">Belum ada pelamar masuk.</p>
      <div v-for="a in applications" :key="a.id" class="flex flex-col gap-2 rounded-xl border border-surface-container p-space-md">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div>
            <p class="font-label-lg font-bold text-on-surface">{{ a.applicant_name }} • {{ a.job?.title }}</p>
            <p class="text-xs text-on-surface-variant">{{ a.email }} • {{ a.phone }} • {{ a.branch?.name }} • Pengalaman {{ a.experience_years }} thn</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <button v-if="a.has_resume" type="button" class="min-h-[36px] rounded-lg border border-outline-variant px-3 text-xs font-semibold text-primary" @click="downloadCv(a)">Unduh CV</button>
            <button v-if="a.stage !== 'hired' && a.stage !== 'rejected'" type="button" class="min-h-[36px] rounded-lg bg-emerald-600 px-3 text-xs font-bold text-white" @click="openHire(a)">1-Klik Hire</button>
            <span v-else class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold uppercase text-emerald-800">{{ a.stage }}</span>
          </div>
        </div>
        <div v-if="a.stage !== 'hired'" class="grid grid-cols-1 gap-2 sm:grid-cols-3">
          <select v-model="a.stage" :class="inputCls" @change="updateStage(a)">
            <option v-for="s in STAGES" :key="s" :value="s">{{ s }}</option>
          </select>
          <input v-model="a.notes" placeholder="Catatan HR / hasil micro-teaching..." :class="inputCls" />
          <button type="button" class="mt-1 min-h-[42px] rounded-xl border border-outline-variant px-3 text-xs font-bold" @click="updateStage(a)">Simpan Catatan</button>
        </div>
      </div>
    </section>

    <section v-if="tab === 'jobs'" class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg text-xs shadow-sm">
      <form class="flex flex-col gap-3 rounded-2xl bg-[#FAF8F4] p-4" @submit.prevent="createJob">
        <h2 class="font-headline-sm font-bold text-[#0B2A5B]">Publikasikan Lowongan Baru</h2>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <label class="font-bold">Judul Lowongan *<input v-model="jobForm.title" required placeholder="mis. Trainer Robotika Bandung" :class="inputCls" /></label>
          <label class="font-bold">Cabang *<select v-model="jobForm.branch_id" required :class="inputCls"><option v-for="b in options.branches" :key="b.id" :value="b.id">{{ b.name }}</option></select></label>
          <label class="font-bold">Tipe Kontrak *<select v-model="jobForm.employment_type" :class="inputCls"><option value="pkwt">PKWT (Kontrak)</option><option value="pkwtt">PKWTT (Tetap)</option><option value="mitra_trainer">Mitra Trainer</option></select></label>
          <label class="font-bold">Mode Kerja *<select v-model="jobForm.work_mode" :class="inputCls"><option value="onsite">Onsite</option><option value="hybrid">Hybrid</option><option value="remote">Remote</option></select></label>
          <label class="font-bold">Rentang Gaji Min (Rp)<input v-model="jobForm.salary_min" type="number" min="0" placeholder="Opsional" :class="inputCls" /></label>
          <label class="font-bold">Rentang Gaji Max (Rp)<input v-model="jobForm.salary_max" type="number" min="0" placeholder="Opsional" :class="inputCls" /></label>
        </div>
        <label class="font-bold">Deskripsi Pekerjaan *<textarea v-model="jobForm.description" rows="2" required placeholder="Jelaskan tanggung jawab posisi ini..." :class="inputCls"></textarea></label>
        <label class="font-bold">Kualifikasi *<textarea v-model="jobForm.requirements" rows="2" required placeholder="Pendidikan, keahlian, pengalaman..." :class="inputCls"></textarea></label>
        <button type="submit" class="min-h-[44px] self-start rounded-xl bg-primary-container px-5 text-sm font-bold text-on-primary">Terbitkan Lowongan</button>
      </form>
      <div v-for="j in jobs" :key="j.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-surface-container-low p-3 text-sm">
        <div><b>{{ j.title }}</b> • {{ j.branch?.name }} • {{ j.applications_count ?? 0 }} pelamar</div>
        <span class="rounded-full bg-white px-2.5 py-0.5 text-xs font-bold uppercase">{{ j.status }}</span>
      </div>
    </section>

    <!-- Modal 1-Klik Hire (Auto-Generated NIP & Contract Number) -->
    <div v-if="hiringApp" class="fixed inset-0 z-50 flex items-center justify-center bg-[#0B2A5B]/40 p-4 backdrop-blur-sm" @click.self="hiringApp = null">
      <form class="flex w-full max-w-lg flex-col gap-3 rounded-2xl bg-white p-6 text-xs shadow-xl" @submit.prevent="confirmHire">
        <div class="flex items-start justify-between gap-2">
          <div>
            <h2 class="font-headline-sm text-base font-bold text-on-surface">1-Klik Hire: {{ hiringApp.applicant_name }}</h2>
            <p class="text-on-surface-variant">Akun login, profil karyawan (probation), NIP, nomor kontrak &amp; email atur password dibuat otomatis.</p>
          </div>
          <button type="button" class="rounded-full p-1 text-stone-400 hover:bg-stone-100" @click="hiringApp = null"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <label class="font-bold">Peran Sistem *<select v-model="hireForm.role" required :class="inputCls"><option value="trainer">Trainer</option><option value="hr">HR</option><option value="finance">Keuangan</option><option value="developer">Developer</option><option value="management">Management</option></select></label>
          <label class="font-bold">Tanggal Mulai Masuk *<input v-model="hireForm.join_date" type="date" required :class="inputCls" /></label>
          <label class="font-bold">Gaji Pokok (Rp)<input v-model="hireForm.base_salary" type="number" min="0" placeholder="mis. 5500000" :class="inputCls" /></label>
          <label class="font-bold">Akhir Kontrak (PKWT/Mitra)<input v-model="hireForm.contract_end_date" type="date" :class="inputCls" /></label>
        </div>

        <div class="rounded-xl bg-[#FAF8F4] p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="font-semibold text-emerald-700">✓ NIP &amp; Nomor Kontrak otomatis dibuat sistem</span>
            <label v-if="auth.isManagement" class="flex cursor-pointer items-center gap-1 font-semibold text-blue-700">
              <input v-model="manualHireCodes" type="checkbox" /> <span>Atur Manual</span>
            </label>
          </div>
          <div v-if="manualHireCodes && auth.isManagement" class="mt-2 grid grid-cols-2 gap-2">
            <label class="font-bold">NIP Custom<input v-model="hireForm.employee_code" placeholder="Auto jika kosong" class="uppercase" :class="inputCls" /></label>
            <label class="font-bold">No. Kontrak Custom<input v-model="hireForm.contract_number" placeholder="Auto jika kosong" :class="inputCls" /></label>
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="min-h-[42px] rounded-xl px-4 text-sm" @click="hiringApp = null">Batal</button>
          <button type="submit" :disabled="hireBusy" class="min-h-[42px] rounded-xl bg-emerald-600 px-5 text-sm font-bold text-white disabled:opacity-60">Konfirmasi Hire</button>
        </div>
      </form>
    </div>
  </div>
</template>
