<script setup>
// HR Employee Detail: complete Edit Profile (PTKP/NIK/NPWP/bank/manager/emergency/address/shift/status), Contracts & Private Documents.
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { confirmDialog, toast } from '@/lib/feedback'
import { formatDateShort, formatRupiah, todayWib, unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import BankSelect from '@/components/BankSelect.vue'
import IdNumberInput from '@/components/IdNumberInput.vue'
import PhoneInput from '@/components/PhoneInput.vue'

const route = useRoute()
const auth = useAuthStore()
const manualContractNo = ref(false)
const loading = ref(true)
const error = ref('')
const employee = ref(null)
const tab = ref(['contracts', 'documents', 'edit'].includes(String(route.query.tab || '')) ? String(route.query.tab) : 'contracts')
const options = reactive({ branches: [], departments: [], positions: [], managers: [], ptkp_statuses: [], shifts: [] })

const editForm = reactive({
  branch_id: '', department_id: '', job_position_id: '', manager_id: '', work_shift_id: '',
  employee_code: '', employment_type: 'pkwt', employment_status: 'aktif', join_date: '', end_date: '',
  nik: '', npwp: '', ptkp_status: 'TK/0', bank_name: '', bank_account_number: '', bank_account_holder: '',
  emergency_contact_name: '', emergency_contact_phone: '', address: '', reactivate_user: true,
})
const savingProfile = ref(false)

const contractForm = reactive({
  contract_number: '', contract_type: 'pkwt', start_date: todayWib(),
  end_date: '', base_salary: 0, status: 'active', sync_salary: true, notes: '', document: null,
})
const savingContract = ref(false)

const docForm = reactive({ category: 'ktp', title: '', expires_at: '', file: null })
const savingDoc = ref(false)
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-1.5 text-sm text-on-surface'
const filteredPositions = computed(() => options.positions.filter((p) => !editForm.department_id || Number(p.department_id) === Number(editForm.department_id)))
const availableManagers = computed(() => (options.managers || []).filter((m) => Number(m.id) !== Number(employee.value?.user_id)))
const isOffboardingStatus = computed(() => ['resign', 'terminated'].includes(editForm.employment_status))
const isReactivatingOffboarded = computed(() => ['resign', 'terminated'].includes(employee.value?.employment_status) && ['aktif', 'probation'].includes(editForm.employment_status))

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [empRes, optRes] = await Promise.all([api.get('/hr/employees/' + route.params.id), api.get('/hr/options')])
    const e = empRes.data.data
    employee.value = e
    Object.assign(options, optRes.data.data || {})
    Object.assign(editForm, {
      branch_id: e.branch?.id || '',
      department_id: e.department?.id || '',
      job_position_id: e.job_position?.id || '',
      manager_id: e.manager?.id || '',
      work_shift_id: e.work_shift_id || e.work_shift?.id || '',
      employee_code: e.employee_code || '',
      employment_type: e.employment_type || 'pkwt',
      employment_status: e.employment_status || 'aktif',
      join_date: e.join_date || '',
      end_date: e.end_date || '',
      nik: e.nik || '',
      npwp: e.npwp || '',
      ptkp_status: e.ptkp_status || 'TK/0',
      bank_name: e.bank_name || '',
      bank_account_number: e.bank_account_number || '',
      bank_account_holder: e.bank_account_holder || '',
      emergency_contact_name: e.emergency_contact_name || '',
      emergency_contact_phone: e.emergency_contact_phone || '',
      address: e.address || '',
    })
    api.get('/hr/shifts').then((s) => (options.shifts = unwrap(s.data))).catch(() => {})
  } catch (err) {
    error.value = err.response?.status === 404 ? 'Profil karyawan tidak ditemukan.' : apiErrorMessage(err, 'Gagal memuat detail karyawan.')
  } finally {
    loading.value = false
  }
}

async function saveProfile() {
  savingProfile.value = true
  try {
    await api.put('/hr/employees/' + employee.value.id, {
      branch_id: Number(editForm.branch_id),
      department_id: editForm.department_id ? Number(editForm.department_id) : null,
      job_position_id: editForm.job_position_id ? Number(editForm.job_position_id) : null,
      manager_id: editForm.manager_id ? Number(editForm.manager_id) : null,
      work_shift_id: editForm.work_shift_id ? Number(editForm.work_shift_id) : null,
      employee_code: editForm.employee_code.trim(),
      employment_type: editForm.employment_type,
      employment_status: editForm.employment_status,
      join_date: editForm.join_date,
      end_date: editForm.end_date || null,
      nik: editForm.nik.trim() || null,
      npwp: editForm.npwp.trim() || null,
      ptkp_status: editForm.ptkp_status,
      bank_name: editForm.bank_name.trim() || null,
      bank_account_number: editForm.bank_account_number.trim() || null,
      bank_account_holder: editForm.bank_account_holder.trim() || null,
      emergency_contact_name: editForm.emergency_contact_name.trim() || null,
      emergency_contact_phone: editForm.emergency_contact_phone.trim() || null,
      address: editForm.address.trim() || null,
      reactivate_user: !!editForm.reactivate_user,
    })
    toast.success('Profil & shift karyawan berhasil diperbarui.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memperbarui profil karyawan.'))
  } finally {
    savingProfile.value = false
  }
}

async function addContract() {
  savingContract.value = true
  try {
    const fd = new FormData()
    if (manualContractNo.value && auth.isManagement && contractForm.contract_number.trim()) fd.append('contract_number', contractForm.contract_number.trim())
    fd.append('contract_type', contractForm.contract_type)
    fd.append('start_date', contractForm.start_date)
    if (contractForm.end_date) fd.append('end_date', contractForm.end_date)
    fd.append('base_salary', String(contractForm.base_salary || 0))
    fd.append('status', contractForm.status)
    fd.append('sync_salary', contractForm.sync_salary ? '1' : '0')
    if (contractForm.notes.trim()) fd.append('notes', contractForm.notes.trim())
    if (contractForm.document) fd.append('document', contractForm.document)
    await api.post('/hr/employees/' + employee.value.id + '/contracts', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    Object.assign(contractForm, { contract_number: '', end_date: '', base_salary: 0, notes: '', document: null })
    toast.success('Kontrak kerja tersimpan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan kontrak.'))
  } finally {
    savingContract.value = false
  }
}

async function addDocument() {
  if (!docForm.file) { toast.error('Pilih file PDF/JPG/PNG terlebih dahulu.'); return }
  savingDoc.value = true
  try {
    const fd = new FormData()
    fd.append('category', docForm.category)
    fd.append('title', docForm.title.trim())
    if (docForm.expires_at) fd.append('expires_at', docForm.expires_at)
    fd.append('file', docForm.file)
    await api.post('/hr/employees/' + employee.value.id + '/documents', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    Object.assign(docForm, { category: 'ktp', title: '', expires_at: '', file: null })
    toast.success('Dokumen berhasil diunggah.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengunggah dokumen.'))
  } finally {
    savingDoc.value = false
  }
}

async function downloadProtected(url, fallbackName) {
  try {
    const res = await api.get(url, { responseType: 'blob' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(res.data)
    link.download = fallbackName
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengunduh berkas.'))
  }
}

const resendingActivation = ref(false)
async function resendEmployeeActivation() {
  if (!employee.value) return
  resendingActivation.value = true
  try {
    const { data } = await api.post('/hr/employees/' + employee.value.id + '/send-activation')
    toast.success(data?.message || 'Tautan atur kata sandi telah dikirim ke email karyawan.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengirim ulang tautan aktivasi.'))
  } finally {
    resendingActivation.value = false
  }
}

async function deleteDoc(doc) {
  if (!(await confirmDialog('Hapus dokumen ' + doc.title + ' secara permanen?', { title: 'Hapus Dokumen', confirmText: 'Hapus', danger: true }))) return
  try {
    await api.delete('/hr/documents/' + doc.id)
    toast.success('Dokumen dihapus.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menghapus dokumen.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="pt-space-lg">
      <RouterLink to="/hr/karyawan" class="font-label-lg text-secondary hover:underline">← Kembali ke Direktori Karyawan</RouterLink>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm text-on-error-container">{{ error }}</p>
    <div v-else-if="loading" class="h-36 animate-pulse rounded-2xl bg-surface-container"></div>

    <template v-else-if="employee">
      <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div>
            <h1 class="font-headline-lg font-bold text-on-surface">{{ employee.user?.name }}</h1>
            <p class="text-sm text-on-surface-variant">{{ employee.employee_code }} • {{ employee.job_position?.title || 'Tanpa jabatan' }} • {{ employee.department?.name || 'Tanpa dept' }} • {{ employee.branch?.name }}</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <button
              v-if="employee.user?.is_active"
              type="button"
              :disabled="resendingActivation"
              class="min-h-[34px] rounded-full border border-blue-200 bg-blue-50 px-3 text-xs font-bold text-blue-800 hover:bg-blue-100 disabled:opacity-60"
              @click="resendEmployeeActivation"
            >
              {{ resendingActivation ? 'Mengirim…' : 'Kirim Ulang Tautan Sandi' }}
            </button>
            <span class="rounded-full bg-primary-fixed px-3 py-1 text-xs font-bold uppercase text-primary">{{ employee.employment_type }} • {{ employee.employment_status }}</span>
          </div>
        </div>
        <div class="grid gap-3 pt-2 text-xs sm:grid-cols-3">
          <div class="rounded-xl bg-surface-container-low p-3"><b class="block text-on-surface">Pajak &amp; Identitas</b>PTKP {{ employee.ptkp_status }} • NIK: {{ employee.nik || '-' }}<br />NPWP: {{ employee.npwp || '-' }}</div>
          <div class="rounded-xl bg-surface-container-low p-3"><b class="block text-on-surface">Rekening Payroll</b>{{ employee.bank_name || '-' }} {{ employee.bank_account_number || '' }}<br />a.n. {{ employee.bank_account_holder || '-' }}</div>
          <div class="rounded-xl bg-surface-container-low p-3"><b class="block text-on-surface">Kontak, Shift &amp; Atasan</b>{{ employee.user?.email }} • Shift: {{ employee.work_shift ? employee.work_shift.name : 'Fleksibel' }}<br />Masuk {{ formatDateShort(employee.join_date) }}<template v-if="employee.manager"> • Atasan: {{ employee.manager.name }}</template></div>
        </div>
      </section>

      <div class="grid grid-cols-3 gap-space-xs">
        <button type="button" :class="['min-h-[44px] rounded-xl font-label-md font-bold', tab === 'contracts' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'contracts'">Kontrak Kerja ({{ employee.contracts?.length ?? 0 }})</button>
        <button type="button" :class="['min-h-[44px] rounded-xl font-label-md font-bold', tab === 'documents' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'documents'">Dokumen Privat ({{ employee.documents?.length ?? 0 }})</button>
        <button type="button" :class="['min-h-[44px] rounded-xl font-label-md font-bold', tab === 'edit' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'edit'">Edit Profil &amp; Shift</button>
      </div>

      <!-- Tab Kontrak -->
      <section v-if="tab === 'contracts'" class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <form class="flex flex-col gap-3 rounded-2xl bg-[#FAF8F4] p-4 text-xs" @submit.prevent="addContract">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <b class="text-sm text-[#0B2A5B]">Tambah Kontrak Kerja (Nomor Kontrak Otomatis)</b>
            <label v-if="auth.isManagement" class="flex cursor-pointer items-center gap-1.5 font-semibold text-blue-700">
              <input v-model="manualContractNo" type="checkbox" /> <span>Isi No. Kontrak Manual (Management)</span>
            </label>
          </div>
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <label class="font-bold">Jenis Kontrak *<select v-model="contractForm.contract_type" :class="inputCls"><option value="pkwt">PKWT (Kontrak)</option><option value="pkwtt">PKWTT (Tetap)</option><option value="mitra_trainer">Mitra Trainer</option><option value="addendum">Addendum</option></select></label>
            <label class="font-bold">Gaji Pokok Kontrak (Rp) *<input v-model.number="contractForm.base_salary" type="number" min="0" required :class="inputCls" /></label>
            <label class="font-bold">Tanggal Mulai *<input v-model="contractForm.start_date" type="date" required :class="inputCls" /></label>
            <label class="font-bold">Tanggal Berakhir (PKWT/Mitra)<input v-model="contractForm.end_date" type="date" :class="inputCls" /></label>
            <label class="font-bold sm:col-span-2">Lampiran PDF Kontrak (Opsional)<input type="file" accept=".pdf,image/jpeg,image/png" :class="inputCls" @change="contractForm.document = $event.target.files?.[0] || null" /></label>
          </div>
          <label v-if="manualContractNo && auth.isManagement" class="max-w-sm font-bold">Nomor Kontrak Custom (Opsional)<input v-model="contractForm.contract_number" placeholder="Kosongkan untuk auto-generate (PKWT/BDG/2026/001)" :class="inputCls" /></label>
          <label class="flex items-center gap-2 font-semibold text-emerald-800">
            <input v-model="contractForm.sync_salary" type="checkbox" class="h-4 w-4" />
            <span>Otomatis sinkronkan Gaji Pokok Kontrak ke Struktur Gaji Payroll (F-03)</span>
          </label>
          <div><button type="submit" :disabled="savingContract" class="min-h-[42px] rounded-xl bg-primary-container px-5 text-sm font-bold text-on-primary">Tambah Kontrak</button></div>
        </form>
        <div v-for="c in employee.contracts || []" :key="c.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-surface-container-low p-3 text-sm">
          <div><b>{{ c.contract_number }} ({{ c.contract_type }})</b><p class="text-xs text-on-surface-variant">{{ formatDateShort(c.start_date) }} s.d. {{ c.end_date ? formatDateShort(c.end_date) : 'Tetap' }} • {{ formatRupiah(c.base_salary) }}</p></div>
          <div class="flex items-center gap-2">
            <span class="rounded-full bg-white px-2.5 py-0.5 text-xs font-bold uppercase">{{ c.status }}</span>
            <button v-if="c.has_document" type="button" class="min-h-[36px] rounded-lg border border-outline-variant bg-white px-3 text-xs font-semibold text-primary" @click="downloadProtected('/hr/contracts/' + c.id + '/download', c.contract_number + '.pdf')">Unduh</button>
          </div>
        </div>
      </section>

      <!-- Tab Dokumen Privat -->
      <section v-if="tab === 'documents'" class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <form class="grid grid-cols-1 gap-3 rounded-2xl bg-[#FAF8F4] p-4 text-xs sm:grid-cols-4" @submit.prevent="addDocument">
          <label class="font-bold">Kategori Dokumen *<select v-model="docForm.category" :class="inputCls"><option value="ktp">KTP</option><option value="npwp">NPWP</option><option value="ijazah">Ijazah</option><option value="kontrak">Kontrak</option><option value="sertifikat">Sertifikat</option><option value="lainnya">Lainnya</option></select></label>
          <label class="font-bold">Judul Dokumen *<input v-model="docForm.title" required placeholder="mis. Scan KTP Terbaru" :class="inputCls" /></label>
          <label class="font-bold">Berlaku Sampai (Opsional)<input v-model="docForm.expires_at" type="date" :class="inputCls" /></label>
          <label class="font-bold">Berkas PDF/JPG/PNG *<input type="file" accept=".pdf,image/jpeg,image/png" required :class="inputCls" @change="docForm.file = $event.target.files?.[0] || null" /></label>
          <div class="sm:col-span-4"><button type="submit" :disabled="savingDoc" class="min-h-[42px] rounded-xl bg-primary-container px-5 text-sm font-bold text-on-primary">Unggah Dokumen Privat</button></div>
        </form>
        <div v-for="d in employee.documents || []" :key="d.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-surface-container-low p-3 text-sm">
          <div><b>{{ d.title }} ({{ d.category }})</b><p class="text-xs text-on-surface-variant">Diunggah {{ d.uploaded_by || '-' }}</p></div>
          <div class="flex items-center gap-2">
            <button type="button" class="min-h-[36px] rounded-lg border border-outline-variant bg-white px-3 text-xs font-semibold text-primary" @click="downloadProtected('/hr/documents/' + d.id + '/download', d.title)">Unduh</button>
            <button type="button" class="min-h-[36px] rounded-lg px-2 text-xs font-bold text-error" @click="deleteDoc(d)">Hapus</button>
          </div>
        </div>
      </section>

      <!-- Tab Edit Profil & Penugasan Shift -->
      <section v-if="tab === 'edit'" class="rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <form class="grid grid-cols-1 gap-3 sm:grid-cols-2" @submit.prevent="saveProfile">
          <div v-if="isOffboardingStatus" class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-xs text-red-900 sm:col-span-2" role="alert">
            <b>Peringatan Offboarding Otomatis:</b> Menyimpan status <b>{{ editForm.employment_status.toUpperCase() }}</b> akan otomatis menonaktifkan akun login dan mencabut seluruh sesi aktif karyawan ini.
          </div>
          <label v-if="isReactivatingOffboarded" class="flex items-center gap-2 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-950 sm:col-span-2">
            <input v-model="editForm.reactivate_user" type="checkbox" class="h-4 w-4" />
            <span><b>Re-Aktivasi Akun (F-04):</b> Aktifkan kembali akun login karyawan ini secara otomatis saat disimpan.</span>
          </label>

          <label class="text-xs font-semibold">NIP / Kode Karyawan (Otomatis — ubah manual khusus Management)<input v-model="editForm.employee_code" :readonly="!auth.isManagement" required :class="inputCls + (!auth.isManagement ? ' bg-stone-100 text-stone-500' : '')" /></label>
          <label class="text-xs font-semibold">Cabang<select v-model="editForm.branch_id" required :class="inputCls"><option v-for="b in options.branches" :key="b.id" :value="b.id">{{ b.name }}</option></select></label>
          <label class="text-xs font-semibold">Departemen<select v-model="editForm.department_id" :class="inputCls" @change="editForm.job_position_id = ''"><option value="">Belum ditetapkan</option><option v-for="d in options.departments" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
          <label class="text-xs font-semibold">Jabatan<select v-model="editForm.job_position_id" :class="inputCls"><option value="">Belum ditetapkan</option><option v-for="p in filteredPositions" :key="p.id" :value="p.id">{{ p.title }}</option></select></label>
          <label class="text-xs font-semibold">Atasan Langsung (Manager)<select v-model="editForm.manager_id" :class="inputCls"><option value="">Belum ditetapkan</option><option v-for="m in availableManagers" :key="m.id" :value="m.id">{{ m.name }}</option></select></label>
          <label class="text-xs font-semibold">Shift Kerja<select v-model="editForm.work_shift_id" :class="inputCls"><option value="">Fleksibel / Tanpa Shift</option><option v-for="s in options.shifts" :key="s.id" :value="s.id">{{ s.name }} ({{ s.start_time }}–{{ s.end_time }})</option></select></label>
          <label class="text-xs font-semibold">Tipe Kerja<select v-model="editForm.employment_type" :class="inputCls"><option value="pkwt">PKWT</option><option value="pkwtt">PKWTT</option><option value="mitra_trainer">Mitra Trainer</option></select></label>
          <label class="text-xs font-semibold">Status Kerja<select v-model="editForm.employment_status" :class="inputCls"><option value="aktif">Aktif</option><option value="probation">Probation</option><option value="cuti_panjang">Cuti Panjang</option><option value="resign">Resign</option><option value="terminated">Terminated</option></select></label>
          <label class="text-xs font-semibold">Tanggal Masuk<input v-model="editForm.join_date" type="date" required :class="inputCls" /></label>
          <label class="text-xs font-semibold">Tanggal Berakhir / Resign (Opsional)<input v-model="editForm.end_date" type="date" :class="inputCls" /></label>
          <label class="text-xs font-semibold">Status PTKP (PPh 21)<select v-model="editForm.ptkp_status" :class="inputCls"><option v-for="s in options.ptkp_statuses.length ? options.ptkp_statuses : ['TK/0','TK/1','TK/2','TK/3','K/0','K/1','K/2','K/3']" :key="s" :value="s">{{ s }}</option></select></label>
          <div class="flex flex-col gap-1 text-xs font-semibold"><span>NIK (KTP 16 Digit)</span><IdNumberInput v-model="editForm.nik" kind="nik" /></div>
          <div class="flex flex-col gap-1 text-xs font-semibold"><span>NPWP (Coretax 16 Digit)</span><IdNumberInput v-model="editForm.npwp" kind="npwp" :sync-nik-value="editForm.nik" /></div>
          <div class="flex flex-col gap-1 text-xs font-semibold"><span>Nama Bank (Indonesia)</span><BankSelect v-model="editForm.bank_name" /></div>
          <label class="text-xs font-semibold">No. Rekening<input v-model="editForm.bank_account_number" maxlength="50" :class="inputCls" /></label>
          <label class="text-xs font-semibold">Pemilik Rekening<input v-model="editForm.bank_account_holder" maxlength="120" :class="inputCls" /></label>
          <label class="text-xs font-semibold">Nama Kontak Darurat<input v-model="editForm.emergency_contact_name" maxlength="120" placeholder="Keluarga terdekat" :class="inputCls" /></label>
          <div class="flex flex-col gap-1 text-xs font-semibold"><span>Nomor HP Kontak Darurat</span><PhoneInput v-model="editForm.emergency_contact_phone" /></div>
          <label class="text-xs font-semibold sm:col-span-2">Alamat Domisili<textarea v-model="editForm.address" rows="2" maxlength="1000" placeholder="Alamat lengkap sesuai domisili saat ini" :class="inputCls"></textarea></label>
          <div class="sm:col-span-2"><button type="submit" :disabled="savingProfile" class="min-h-[44px] rounded-xl bg-primary-container px-6 text-sm font-bold text-on-primary disabled:opacity-60">{{ savingProfile ? 'Menyimpan…' : 'Simpan Perubahan Profil & Shift' }}</button></div>
        </form>
      </section>
    </template>
  </div>
</template>
