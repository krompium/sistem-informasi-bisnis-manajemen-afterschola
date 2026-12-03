<script setup>
// HR Slice 3: Salary Structures, Monthly Payroll Run Generator (PPh 21 TER + BPJS + Trainer Honor), Finalize, PDF & Excel.
import { computed, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { confirmDialog, toast } from '@/lib/feedback'
import { currentMonthWib, formatRupiah, unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import PeriodMonthPicker from '@/components/PeriodMonthPicker.vue'

const auth = useAuthStore()
const canManage = computed(() => auth.can('manage payroll'))
const loading = ref(true)
const error = ref('')
const tab = ref('runs')

const runs = ref([])
const structures = ref([])
const activeRun = ref(null)
const missingBankItems = computed(() =>
  (activeRun.value?.items || []).filter(
    (i) => Number(i.net_salary || 0) > 0 && (!i.bank_name || !i.bank_account_number),
  ),
)
const generating = ref(false)
const savingStructId = ref(null)
const adjustingId = ref(null)

const currentMonth = currentMonthWib()
const genForm = reactive({ period_month: currentMonth, run_type: 'regular', notes: '' })
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-1.5 text-sm text-on-surface'
const STATUS_TONE = { draft: 'bg-amber-100 text-amber-800', finalized: 'bg-blue-100 text-blue-800', paid: 'bg-emerald-100 text-emerald-800' }

async function load() {
  loading.value = true
  error.value = ''
  try {
    const reqs = [api.get('/hr/payrolls')]
    if (canManage.value) reqs.push(api.get('/hr/salary-structures'))
    const [r, s] = await Promise.all(reqs)
    runs.value = unwrap(r.data)
    if (s) structures.value = unwrap(s.data).map((row) => ({ ...row }))
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat data payroll.')
  } finally {
    loading.value = false
  }
}

async function openRun(id) {
  try {
    const { data } = await api.get('/hr/payrolls/' + id)
    activeRun.value = data.data
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal membuka detail payroll.'))
  }
}

async function generateRun() {
  generating.value = true
  try {
    const { data } = await api.post('/hr/payrolls/generate', { period_month: genForm.period_month, run_type: genForm.run_type, notes: genForm.notes.trim() || null })
    genForm.notes = ''
    toast.success('Payroll periode ' + genForm.period_month + ' berhasil dihitung.')
    activeRun.value = data.data
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal membuat payroll.'))
  } finally {
    generating.value = false
  }
}

async function saveAdjustment(item) {
  adjustingId.value = item.id
  try {
    await api.put('/hr/payroll-items/' + item.id, { bonus_amount: Number(item.bonus_amount || 0), other_deductions: Number(item.other_deductions || 0), notes: item.notes || null })
    toast.success('Item payroll ' + item.employee_name + ' diperbarui.')
    await openRun(activeRun.value.id)
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memperbarui item payroll.'))
  } finally {
    adjustingId.value = null
  }
}

async function finalizeRun(run) {
  if (!(await confirmDialog('Finalisasi payroll ' + run.period_month + '? Setelah final, nominal dikunci dan slip gaji muncul di Portal Karyawan.', { title: 'Finalisasi Payroll', confirmText: 'Ya, Finalisasi' }))) return
  try {
    const { data } = await api.post('/hr/payrolls/' + run.id + '/finalize')
    activeRun.value = data.data
    toast.success('Payroll difinalisasi & slip gaji diterbitkan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memfinalisasi payroll.'))
  }
}

async function deleteDraft(run) {
  if (!(await confirmDialog('Hapus draft payroll ' + run.period_month + '? Klaim reimbursement yang tertaut akan dilepas kembali.', { title: 'Hapus Draft Payroll', confirmText: 'Ya, Hapus', danger: true }))) return
  try {
    await api.delete('/hr/payrolls/' + run.id)
    if (activeRun.value?.id === run.id) activeRun.value = null
    toast.success('Draft payroll berhasil dihapus.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menghapus draft payroll.'))
  }
}

async function markPaid(run) {
  if (!(await confirmDialog('Tandai payroll ' + run.period_month + ' sudah ditransfer ke rekening karyawan?', { title: 'Tandai Dibayar', confirmText: 'Ya, Sudah Dibayar' }))) return
  try {
    const { data } = await api.post('/hr/payrolls/' + run.id + '/mark-paid')
    activeRun.value = { ...activeRun.value, ...data.data }
    toast.success('Status payroll diperbarui menjadi Dibayar.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memperbarui status pembayaran.'))
  }
}

async function saveStructure(row) {
  savingStructId.value = row.employee_profile_id
  try {
    await api.put('/hr/employees/' + row.employee_profile_id + '/salary-structure', {
      base_salary: Number(row.base_salary || 0),
      fixed_allowance: Number(row.fixed_allowance || 0),
      transport_allowance: Number(row.transport_allowance || 0),
      meal_allowance: Number(row.meal_allowance || 0),
      session_rate_utama: Number(row.session_rate_utama || 0),
      session_rate_asisten: Number(row.session_rate_asisten || 0),
      session_rate_pengganti: Number(row.session_rate_pengganti || 0),
      bpjs_kesehatan_enrolled: !!row.bpjs_kesehatan_enrolled,
      bpjs_tk_enrolled: !!row.bpjs_tk_enrolled,
    })
    toast.success('Struktur gaji ' + row.employee_name + ' tersimpan.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan struktur gaji.'))
  } finally {
    savingStructId.value = null
  }
}

async function exportBankCsv(run) {
  try {
    const res = await api.get('/hr/payrolls/' + run.id + '/export/bank-csv', { responseType: 'blob' })
    const missingCount = Number(res.headers?.['x-missing-bank-count'] || 0)
    if (missingCount > 0) {
      const ok = await confirmDialog(
        'Ada ' + missingCount + ' karyawan pada periode ' + run.period_month + ' yang belum memiliki Nama Bank / No. Rekening lengkap. Tetap unduh file CSV Bank sekarang?',
        { title: 'Rekening Bank Belum Lengkap', confirmText: 'Tetap Unduh CSV' },
      )
      if (!ok) {
        toast.error('Silakan lengkapi rekening bank karyawan di Direktori Karyawan terlebih dahulu.')
        return
      }
    }
    const link = document.createElement('a')
    link.href = URL.createObjectURL(res.data)
    link.download = 'transfer-bank-' + run.period_month + '.csv'
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengunduh CSV Transfer Bank.'))
  }
}

async function downloadBlob(url, filename) {
  try {
    const res = await api.get(url, { responseType: 'blob' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(res.data)
    link.download = filename
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengunduh dokumen.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-col gap-space-2xs pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Modul SDM &amp; Payroll</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Payroll, PPh 21 TER &amp; BPJS</h1>
      <p class="font-body-md text-on-surface-variant">Perhitungan gaji pokok, tunjangan, honor mengajar trainer, lembur, reimbursement, PPh 21 TER (PP 58/2023), serta BPJS plafon 2026.</p>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm text-on-error-container">{{ error }}</p>

    <div class="grid grid-cols-2 gap-space-xs sm:w-96">
      <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'runs' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'runs'">Periode Payroll</button>
      <button v-if="canManage" type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'structures' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'structures'">Struktur Gaji &amp; Tarif</button>
    </div>

    <!-- Tab Periode Payroll -->
    <template v-if="tab === 'runs'">
      <section v-if="canManage" class="rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="mb-space-sm font-headline-sm font-bold text-on-surface">Generate Payroll Bulanan</h2>
        <form class="grid grid-cols-1 gap-space-xs sm:grid-cols-4" @submit.prevent="generateRun">
          <PeriodMonthPicker v-model="genForm.period_month" />
          <select v-model="genForm.run_type" :class="inputCls">
            <option value="regular">Gaji Reguler Bulanan (TER)</option>
            <option value="december_reconciliation">Rekonsiliasi Desember (PMK 168)</option>
            <option value="thr">THR Pro-rata (Permenaker 6/2016)</option>
          </select>
          <input v-model="genForm.notes" type="text" placeholder="Catatan periode (opsional)" :class="inputCls" />
          <button type="submit" :disabled="generating" class="min-h-[44px] rounded-xl bg-primary-container px-space-md py-2 font-label-lg text-on-primary disabled:opacity-60">
            {{ generating ? 'Menghitung…' : 'Hitung & Buat Draft Payroll' }}
          </button>
        </form>
      </section>

      <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm font-bold text-on-surface">Riwayat Periode Payroll</h2>
        <p v-if="!runs.length && !loading" class="text-sm text-on-surface-variant">Belum ada periode payroll yang dibuat.</p>
        <div v-for="r in runs" :key="r.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-surface-container p-space-sm hover:bg-surface-container-low/60">
          <div>
            <p class="font-label-lg font-bold text-on-surface">Periode {{ r.period_month }} • {{ r.branch?.name || 'Semua Cabang' }} ({{ r.total_employees }} karyawan)</p>
            <p class="text-xs text-on-surface-variant">Bruto: {{ formatRupiah(r.total_gross) }} • PPh 21: {{ formatRupiah(r.total_pph21) }} • THP: <b>{{ formatRupiah(r.total_net) }}</b></p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <span :class="['rounded-full px-2.5 py-0.5 text-xs font-bold uppercase', STATUS_TONE[r.status] || 'bg-slate-200']">{{ r.status }}</span>
            <button type="button" class="min-h-[38px] rounded-lg border border-outline-variant px-3 text-xs font-bold text-primary hover:bg-surface-container" @click="openRun(r.id)">Detail</button>
            <button type="button" class="min-h-[38px] rounded-lg border border-outline-variant px-3 text-xs font-semibold hover:bg-surface-container" @click="downloadBlob('/hr/payrolls/' + r.id + '/export/excel', 'payroll-' + r.period_month + '.xlsx')">Excel</button>
            <button type="button" class="min-h-[38px] rounded-lg border border-emerald-300 bg-emerald-50 px-3 text-xs font-bold text-emerald-800 hover:bg-emerald-100" @click="exportBankCsv(r)">CSV Bank</button>
          </div>
        </div>
      </section>

      <section v-if="activeRun" class="flex flex-col gap-space-sm rounded-2xl border border-primary/20 bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="font-headline-sm font-bold text-on-surface">Rincian Payroll {{ activeRun.period_month }}</h2>
            <p class="text-xs text-on-surface-variant">Total Take Home Pay: <b>{{ formatRupiah(activeRun.total_net) }}</b> • Beban BPJS Perusahaan: {{ formatRupiah(activeRun.total_bpjs_company) }}</p>
          </div>
          <div v-if="canManage" class="flex flex-wrap gap-2">
            <button v-if="activeRun.status === 'draft'" type="button" class="min-h-[40px] rounded-xl border border-red-300 px-4 text-xs font-bold text-red-700 hover:bg-red-50" @click="deleteDraft(activeRun)">Hapus Draft</button>
            <button v-if="activeRun.status === 'draft'" type="button" class="min-h-[40px] rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white hover:bg-emerald-700" @click="finalizeRun(activeRun)">Finalisasi &amp; Terbitkan Slip</button>
            <button v-if="activeRun.status === 'finalized'" type="button" class="min-h-[40px] rounded-xl bg-primary-container px-4 text-xs font-bold text-on-primary" @click="markPaid(activeRun)">Tandai Sudah Dibayar</button>
          </div>
        </div>

        <div v-if="missingBankItems.length" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950" role="alert">
          <div>
            <b class="block">⚠️ {{ missingBankItems.length }} Karyawan Belum Memiliki Rekening Bank Lengkap (MF-58):</b>
            <span>{{ missingBankItems.map((x) => x.employee_name).join(', ') }} — Lengkapi data Bank &amp; No. Rekening di Direktori Karyawan sebelum ekspor CSV Transfer Bank Massal.</span>
          </div>
          <RouterLink to="/hr/karyawan" class="rounded-lg bg-amber-400 px-3 py-1.5 font-extrabold text-[#0B2A5B] hover:bg-amber-300">Lengkapi Rekening →</RouterLink>
        </div>

        <div v-for="i in activeRun.items || []" :key="i.id" class="flex flex-col gap-2 rounded-xl bg-surface-container-low p-space-md">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <p class="font-label-lg font-bold text-on-surface">{{ i.employee_name }} ({{ i.employee_code }}) • {{ i.employment_type }}</p>
              <p class="text-xs text-on-surface-variant">{{ i.ter_category }} ({{ i.ter_rate_percent }}%) • Pokok {{ formatRupiah(i.base_salary) }} + Honor {{ formatRupiah(i.teaching_honor) }} + Lembur {{ formatRupiah(i.overtime_pay) }} + Reimb {{ formatRupiah(i.reimbursement_total) }}</p>
              <p class="text-xs text-red-700">Potongan: BPJS {{ formatRupiah(i.bpjs_employee_total) }} + PPh 21 {{ formatRupiah(i.pph21_amount) }} + Lainnya {{ formatRupiah(i.other_deductions) }}</p>
            </div>
            <div class="flex items-center gap-2">
              <span class="font-headline-sm font-bold text-primary">{{ formatRupiah(i.net_salary) }}</span>
              <button type="button" class="min-h-[38px] rounded-lg border border-outline-variant bg-white px-3 text-xs font-bold text-primary hover:bg-surface-container" @click="downloadBlob('/hr/payroll-items/' + i.id + '/pdf', 'slip-' + i.employee_code + '-' + activeRun.period_month + '.pdf')">Slip PDF</button>
            </div>
          </div>
          <div v-if="canManage && activeRun.status === 'draft'" class="grid grid-cols-1 gap-2 pt-1 sm:grid-cols-4">
            <input v-model.number="i.bonus_amount" type="number" min="0" placeholder="Bonus (Rp)" :class="inputCls" />
            <input v-model.number="i.other_deductions" type="number" min="0" placeholder="Potongan Lain (Rp)" :class="inputCls" />
            <input v-model="i.notes" type="text" placeholder="Catatan penyesuaian" :class="inputCls" />
            <button type="button" :disabled="adjustingId === i.id" class="min-h-[40px] rounded-xl bg-primary-container px-3 text-xs font-bold text-on-primary disabled:opacity-60" @click="saveAdjustment(i)">Simpan Koreksi</button>
          </div>
        </div>
      </section>
    </template>

    <!-- Tab Struktur Gaji & Tarif Mengajar -->
    <section v-if="tab === 'structures' && canManage" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!structures.length && !loading" class="text-sm text-on-surface-variant">Belum ada karyawan aktif untuk diatur struktur gajinya.</p>
      <div v-for="s in structures" :key="s.employee_profile_id" class="flex flex-col gap-2 rounded-xl border border-surface-container p-space-md">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <b>{{ s.employee_name }} ({{ s.employee_code }}) — {{ s.employment_type }} • PTKP {{ s.ptkp_status }}</b>
          <div class="flex items-center gap-3 text-xs font-semibold">
            <label class="flex items-center gap-1"><input v-model="s.bpjs_kesehatan_enrolled" type="checkbox" /> BPJS Kes</label>
            <label class="flex items-center gap-1"><input v-model="s.bpjs_tk_enrolled" type="checkbox" /> BPJS TK</label>
          </div>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
          <label class="text-xs">Gaji Pokok<input v-model.number="s.base_salary" type="number" min="0" :class="inputCls" /></label>
          <label class="text-xs">Tunj. Tetap<input v-model.number="s.fixed_allowance" type="number" min="0" :class="inputCls" /></label>
          <label class="text-xs">Transport<input v-model.number="s.transport_allowance" type="number" min="0" :class="inputCls" /></label>
          <label class="text-xs">Uang Makan<input v-model.number="s.meal_allowance" type="number" min="0" :class="inputCls" /></label>
          <label class="text-xs">Tarif Sesi Utama<input v-model.number="s.session_rate_utama" type="number" min="0" :class="inputCls" /></label>
          <label class="text-xs">Tarif Asisten<input v-model.number="s.session_rate_asisten" type="number" min="0" :class="inputCls" /></label>
          <label class="text-xs">Tarif Pengganti<input v-model.number="s.session_rate_pengganti" type="number" min="0" :class="inputCls" /></label>
          <div class="flex items-end"><button type="button" :disabled="savingStructId === s.employee_profile_id" class="min-h-[42px] w-full rounded-xl bg-primary-container px-3 text-xs font-bold text-on-primary disabled:opacity-60" @click="saveStructure(s)">Simpan Struktur</button></div>
        </div>
      </div>
    </section>
  </div>
</template>
