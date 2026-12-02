<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { formatDateShort, formatRupiah, todayWib, unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import BankSelect from '@/components/BankSelect.vue'
import IdNumberInput from '@/components/IdNumberInput.vue'

const auth = useAuthStore()
const manualEmployeeCode = ref(false)
const loading = ref(true)
const error = ref('')
const employees = ref([])
const meta = ref(null)
const page = ref(1)
const options = reactive({ branches: [], departments: [], positions: [], available_users: [], managers: [], ptkp_statuses: [] })
const filters = reactive({ branch_id: '', department_id: '', employment_type: '', employment_status: '', search: '' })

const showForm = ref(false)
const saving = ref(false)
const formError = ref('')
const today = todayWib()
const form = reactive({
  user_id: '', branch_id: '', department_id: '', job_position_id: '', manager_id: '',
  employee_code: '', employment_type: 'pkwt', employment_status: 'aktif', join_date: today,
  nik: '', npwp: '', ptkp_status: 'TK/0', bank_name: '', bank_account_number: '', bank_account_holder: '',
})

const inputCls = 'min-h-[44px] w-full rounded-xl border border-outline-variant bg-white px-space-sm py-2 font-body-md text-on-surface'
const filteredPositions = computed(() => options.positions.filter((p) => !form.department_id || Number(p.department_id) === Number(form.department_id)))
const STATUS_TONE = { aktif: 'bg-emerald-100 text-emerald-800', probation: 'bg-blue-100 text-blue-800', cuti_panjang: 'bg-amber-100 text-amber-800', resign: 'bg-slate-200 text-slate-700', terminated: 'bg-red-100 text-red-700' }

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/hr/employees', {
      params: {
        page: page.value,
        branch_id: filters.branch_id || undefined,
        department_id: filters.department_id || undefined,
        employment_type: filters.employment_type || undefined,
        employment_status: filters.employment_status || undefined,
        search: filters.search.trim() || undefined,
      },
    })
    employees.value = unwrap(data)
    meta.value = data.meta ?? null
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat direktori karyawan.')
  } finally {
    loading.value = false
  }
}

async function loadOptions() {
  try {
    const { data } = await api.get('/hr/options')
    Object.assign(options, data.data)
  } catch {
    /* non-fatal */
  }
}

function openCreate() {
  Object.assign(form, {
    user_id: '', branch_id: options.branches[0]?.id || '', department_id: '', job_position_id: '', manager_id: '',
    employee_code: '', employment_type: 'pkwt', employment_status: 'aktif', join_date: today,
    nik: '', npwp: '', ptkp_status: 'TK/0', bank_name: '', bank_account_number: '', bank_account_holder: '',
  })
  manualEmployeeCode.value = false
  formError.value = ''
  showForm.value = true
}

async function submit() {
  saving.value = true
  formError.value = ''
  try {
    await api.post('/hr/employees', {
      ...form,
      employee_code: manualEmployeeCode.value && auth.isManagement ? form.employee_code.trim().toUpperCase() : '',
      user_id: Number(form.user_id),
      branch_id: Number(form.branch_id),
      department_id: form.department_id ? Number(form.department_id) : null,
      job_position_id: form.job_position_id ? Number(form.job_position_id) : null,
      manager_id: form.manager_id ? Number(form.manager_id) : null,
    })
    showForm.value = false
    toast.success('Profil karyawan berhasil dibuat.')
    await Promise.all([load(), loadOptions()])
  } catch (err) {
    formError.value = apiErrorMessage(err, 'Gagal menyimpan profil karyawan.')
  } finally {
    saving.value = false
  }
}

watch(() => [filters.branch_id, filters.department_id, filters.employment_type, filters.employment_status], () => {
  page.value = 1
  load()
})

async function syncInternalUsers() {
  try {
    const { data } = await api.post('/hr/employees/sync-users')
    const n = data?.data?.created_count ?? 0
    toast.success(n > 0 ? n + ' user staf baru otomatis disinkronkan ke HR & ESS!' : 'Semua akun staf internal sudah memiliki profil HR.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyinkronkan user ke HR.'))
  }
}

onMounted(() => {
  loadOptions()
  load()
})
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-col justify-between gap-space-sm pt-space-xl sm:flex-row sm:items-end">
      <div>
        <span class="font-label-sm text-label-sm font-semibold uppercase tracking-widest text-secondary">Modul SDM &amp; HR</span>
        <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Direktori Karyawan</h1>
        <p class="font-body-md text-body-md text-on-surface-variant">Database kepegawaian, NPWP/PTKP, rekening payroll, kontrak, dan dokumen privat.</p>
      </div>
      <div class="flex flex-wrap gap-2 self-start">
        <button type="button" class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border border-primary/40 bg-white px-4 text-xs font-bold text-primary hover:bg-blue-50" @click="syncInternalUsers">
          <span class="material-symbols-outlined text-[18px]">sync</span>
          <span>Sinkronkan Akun Staf</span>
        </button>
        <button type="button" class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl bg-primary-container px-space-md py-2 font-label-lg text-on-primary shadow-sm hover:opacity-95" @click="openCreate">
          <span class="material-symbols-outlined text-[18px]">person_add</span>
          <span>Tambah Karyawan</span>
        </button>
      </div>
    </div>

    <div class="grid grid-cols-1 gap-space-xs sm:grid-cols-2 lg:grid-cols-5">
      <input v-model="filters.search" type="search" placeholder="Cari nama / NIP / email..." :class="inputCls" @keyup.enter="page = 1; load()" />
      <select v-model="filters.branch_id" :class="inputCls">
        <option value="">Semua cabang</option>
        <option v-for="b in options.branches" :key="b.id" :value="b.id">{{ b.name }}</option>
      </select>
      <select v-model="filters.department_id" :class="inputCls">
        <option value="">Semua departemen</option>
        <option v-for="d in options.departments" :key="d.id" :value="d.id">{{ d.name }}</option>
      </select>
      <select v-model="filters.employment_type" :class="inputCls">
        <option value="">Semua tipe kerja</option>
        <option value="pkwt">PKWT</option>
        <option value="pkwtt">PKWTT</option>
        <option value="mitra_trainer">Mitra Trainer</option>
      </select>
      <select v-model="filters.employment_status" :class="inputCls">
        <option value="">Semua status</option>
        <option value="aktif">Aktif</option>
        <option value="probation">Probation</option>
        <option value="cuti_panjang">Cuti Panjang</option>
        <option value="resign">Resign</option>
        <option value="terminated">Terminated</option>
      </select>
    </div>

    <p v-if="error" class="rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ error }}</p>
    <div v-else-if="loading" class="space-y-2">
      <div v-for="i in 3" :key="i" class="h-16 animate-pulse rounded-xl bg-surface-container"></div>
    </div>
    <div v-else-if="!employees.length" class="rounded-2xl bg-surface-container-lowest p-space-2xl text-center font-body-md text-on-surface-variant">
      Belum ada profil karyawan yang cocok dengan filter.
    </div>
    <div v-else class="overflow-hidden rounded-2xl bg-surface-container-lowest shadow-sm">
      <div
        v-for="e in employees"
        :key="e.id"
        class="flex flex-col gap-2 border-b border-surface-container px-space-md py-space-sm last:border-0 hover:bg-surface-container-low/50 sm:flex-row sm:items-center"
      >
        <RouterLink :to="'/hr/karyawan/' + e.id" class="flex flex-1 flex-col">
          <span class="font-label-lg font-bold text-on-surface hover:text-primary">{{ e.user?.name }} <span class="font-normal text-on-surface-variant">• {{ e.employee_code }}</span></span>
          <span class="font-body-sm text-on-surface-variant">{{ e.job_position?.title || 'Tanpa jabatan' }} • {{ e.department?.name || 'Tanpa dept' }} • {{ e.branch?.name }} • Masuk {{ formatDateShort(e.join_date) }}</span>
        </RouterLink>
        <div class="flex flex-wrap items-center gap-2 sm:ml-auto">
          <span class="rounded-full bg-surface-container px-2.5 py-0.5 font-label-sm font-semibold uppercase text-on-surface-variant">{{ e.employment_type }} • {{ e.ptkp_status }}</span>
          <span v-if="e.active_contract" class="font-body-sm font-semibold text-primary">{{ formatRupiah(e.active_contract.base_salary) }}</span>
          <span :class="['rounded-full px-2.5 py-0.5 font-label-sm font-semibold capitalize', STATUS_TONE[e.employment_status] || 'bg-slate-100 text-slate-700']">{{ e.employment_status }}</span>
          <RouterLink :to="'/hr/karyawan/' + e.id + '?tab=edit'" class="inline-flex min-h-[36px] items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-3 text-xs font-bold text-blue-800 hover:bg-blue-100">
            <span class="material-symbols-outlined text-[15px]">edit</span><span>Edit Profil</span>
          </RouterLink>
          <RouterLink :to="'/hr/karyawan/' + e.id" class="inline-flex min-h-[36px] items-center rounded-lg border border-outline-variant bg-white px-3 text-xs font-bold text-on-surface hover:bg-surface-container-low">
            Kontrak &amp; Dok
          </RouterLink>
        </div>
      </div>
    </div>

    <!-- Modal tambah karyawan -->
    <div v-if="showForm" class="fixed inset-0 z-50 flex items-center justify-center bg-[#0B2A5B]/40 p-4 backdrop-blur-sm" @click.self="showForm = false">
      <div class="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-surface-container-lowest shadow-xl">
        <div class="flex items-center justify-between border-b border-surface-container p-space-lg">
          <h2 class="font-headline-md font-bold text-on-surface">Tambah Profil Karyawan</h2>
          <button type="button" class="rounded-lg p-2 hover:bg-surface-container-low" @click="showForm = false"><span class="material-symbols-outlined">close</span></button>
        </div>
        <form class="flex-1 overflow-y-auto p-space-lg" @submit.prevent="submit">
          <p v-if="formError" class="mb-space-sm rounded-xl bg-error-container px-space-sm py-2 font-body-sm text-on-error-container">{{ formError }}</p>
          <div class="grid grid-cols-1 gap-space-sm sm:grid-cols-2">
            <label class="flex flex-col gap-1 sm:col-span-2">
              <span class="font-label-md font-semibold text-on-surface-variant">Akun User Internal</span>
              <select v-model="form.user_id" required :class="inputCls">
                <option value="" disabled>Pilih user yang belum punya profil HR</option>
                <option v-for="u in options.available_users" :key="u.id" :value="u.id">{{ u.name }} ({{ u.email }})</option>
              </select>
            </label>
            <div class="flex flex-col gap-1 rounded-xl border border-stone-200 bg-[#FAF8F4] p-2.5">
              <div class="flex items-center justify-between gap-2">
                <span class="font-label-md text-xs font-semibold text-on-surface-variant">NIP / Kode Karyawan</span>
                <label v-if="auth.isManagement" class="flex cursor-pointer items-center gap-1 text-[11px] font-semibold text-blue-700"><input v-model="manualEmployeeCode" type="checkbox" /> <span>Manual</span></label>
              </div>
              <input v-if="manualEmployeeCode && auth.isManagement" v-model="form.employee_code" maxlength="30" placeholder="mis. EMP-BDG-0099" class="uppercase" :class="inputCls" />
              <span v-else class="text-[11px] font-medium text-emerald-700">✓ NIP dibuat otomatis oleh sistem</span>
            </div>
            <label class="flex flex-col gap-1">
              <span class="font-label-md font-semibold text-on-surface-variant">Cabang Penempatan</span>
              <select v-model="form.branch_id" required :class="inputCls">
                <option value="" disabled>Pilih cabang</option>
                <option v-for="b in options.branches" :key="b.id" :value="b.id">{{ b.name }}</option>
              </select>
            </label>
            <label class="flex flex-col gap-1">
              <span class="font-label-md font-semibold text-on-surface-variant">Departemen</span>
              <select v-model="form.department_id" :class="inputCls" @change="form.job_position_id = ''">
                <option value="">Belum ditetapkan</option>
                <option v-for="d in options.departments" :key="d.id" :value="d.id">{{ d.name }}</option>
              </select>
            </label>
            <label class="flex flex-col gap-1">
              <span class="font-label-md font-semibold text-on-surface-variant">Jabatan</span>
              <select v-model="form.job_position_id" :class="inputCls">
                <option value="">Belum ditetapkan</option>
                <option v-for="p in filteredPositions" :key="p.id" :value="p.id">{{ p.title }}</option>
              </select>
            </label>
            <label class="flex flex-col gap-1">
              <span class="font-label-md font-semibold text-on-surface-variant">Tipe Kerja</span>
              <select v-model="form.employment_type" required :class="inputCls">
                <option value="pkwt">PKWT (Kontrak)</option>
                <option value="pkwtt">PKWTT (Tetap)</option>
                <option value="mitra_trainer">Mitra Trainer</option>
              </select>
            </label>
            <label class="flex flex-col gap-1">
              <span class="font-label-md font-semibold text-on-surface-variant">Status PTKP (PPh 21)</span>
              <select v-model="form.ptkp_status" required :class="inputCls">
                <option v-for="s in (options.ptkp_statuses.length ? options.ptkp_statuses : ['TK/0','TK/1','TK/2','TK/3','K/0','K/1','K/2','K/3'])" :key="s" :value="s">{{ s }}</option>
              </select>
            </label>
            <label class="flex flex-col gap-1"><span class="font-label-md font-semibold text-on-surface-variant">Tanggal Bergabung</span><input v-model="form.join_date" type="date" required :class="inputCls" /></label>
            <div class="flex flex-col gap-1"><span class="font-label-md font-semibold text-on-surface-variant">NIK (KTP 16 Digit)</span><IdNumberInput v-model="form.nik" kind="nik" /></div>
            <div class="flex flex-col gap-1"><span class="font-label-md font-semibold text-on-surface-variant">NPWP (Coretax 16 Digit)</span><IdNumberInput v-model="form.npwp" kind="npwp" :sync-nik-value="form.nik" /></div>
            <div class="flex flex-col gap-1"><span class="font-label-md font-semibold text-on-surface-variant">Nama Bank (Indonesia)</span><BankSelect v-model="form.bank_name" /></div>
            <label class="flex flex-col gap-1"><span class="font-label-md font-semibold text-on-surface-variant">No. Rekening</span><input v-model="form.bank_account_number" maxlength="50" :class="inputCls" /></label>
            <label class="flex flex-col gap-1"><span class="font-label-md font-semibold text-on-surface-variant">Nama Pemilik Rekening</span><input v-model="form.bank_account_holder" maxlength="120" :class="inputCls" /></label>
          </div>
          <div class="mt-space-lg flex justify-end gap-space-xs">
            <button type="button" class="min-h-[44px] rounded-xl px-space-md py-2 font-label-lg text-on-surface hover:bg-surface-container" @click="showForm = false">Batal</button>
            <button type="submit" :disabled="saving" class="min-h-[44px] rounded-xl bg-primary-container px-space-lg py-2 font-label-lg text-on-primary disabled:opacity-60">Simpan</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
