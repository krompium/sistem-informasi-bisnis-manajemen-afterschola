<script setup>
// HR Slice 3: Reimbursement approval queue with inline rejection notes & receipt download.
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { formatDateShort, formatRupiah, unwrap } from '@/lib/format'

const loading = ref(true)
const error = ref('')
const items = ref([])
const rejecting = reactive({ id: null, note: '' })

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/hr/reimbursements')
    items.value = unwrap(data)
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat klaim reimbursement.')
  } finally {
    loading.value = false
  }
}

async function approve(id) {
  try {
    await api.post('/hr/reimbursements/' + id + '/approve', {})
    toast.success('Reimbursement disetujui dan akan masuk payroll berikutnya.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyetujui klaim.'))
  }
}

async function confirmReject() {
  if (!rejecting.note.trim()) { toast.error('Alasan penolakan wajib diisi.'); return }
  try {
    await api.post('/hr/reimbursements/' + rejecting.id + '/reject', { review_note: rejecting.note.trim() })
    toast.success('Reimbursement ditolak.')
    Object.assign(rejecting, { id: null, note: '' })
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menolak klaim.'))
  }
}

async function downloadReceipt(id) {
  try {
    const res = await api.get('/hr/reimbursements/' + id + '/receipt', { responseType: 'blob' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(res.data)
    link.download = 'bukti-reimbursement-' + id
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengunduh struk.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-col gap-space-2xs pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Modul SDM &amp; Payroll</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Persetujuan Reimbursement</h1>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm text-on-error-container">{{ error }}</p>
    <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!items.length && !loading" class="text-sm text-on-surface-variant">Belum ada pengajuan reimbursement.</p>
      <div v-for="r in items" :key="r.id" class="flex flex-col gap-2 border-b border-surface-container pb-space-sm last:border-0">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div>
            <p class="font-label-lg font-bold text-on-surface">{{ r.employee?.name }} • {{ formatRupiah(r.amount) }} ({{ r.category }})</p>
            <p class="text-xs text-on-surface-variant">{{ formatDateShort(r.expense_date) }} • {{ r.employee?.branch }} • {{ r.description }}</p>
          </div>
          <div class="flex items-center gap-2">
            <button v-if="r.has_receipt" type="button" class="min-h-[36px] rounded-lg border border-outline-variant px-2.5 text-xs font-semibold text-primary" @click="downloadReceipt(r.id)">Unduh Bukti</button>
            <span class="rounded-full bg-surface-container px-2.5 py-0.5 text-xs font-bold uppercase">{{ r.status }}</span>
          </div>
        </div>
        <div v-if="r.status === 'pending'">
          <div v-if="rejecting.id === r.id" class="flex flex-wrap gap-2">
            <input v-model="rejecting.note" type="text" placeholder="Tulis alasan penolakan..." class="min-h-[40px] flex-1 rounded-xl border border-red-300 px-3 text-sm" />
            <button type="button" class="min-h-[40px] rounded-xl bg-red-600 px-4 text-xs font-bold text-white" @click="confirmReject">Kirim Penolakan</button>
            <button type="button" class="min-h-[40px] rounded-xl border border-outline-variant px-3 text-xs" @click="rejecting.id = null">Batal</button>
          </div>
          <div v-else class="flex gap-2">
            <button type="button" class="min-h-[40px] rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white" @click="approve(r.id)">Setujui</button>
            <button type="button" class="min-h-[40px] rounded-xl border border-red-300 px-4 text-xs font-bold text-red-700" @click="rejecting.id = r.id; rejecting.note = ''">Tolak</button>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>
