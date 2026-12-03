<script setup>
// Invoice & Pembayaran (Modul 5) — catat pembayaran (bukti transfer / tunai), konfirmasi atau tolak,
// dan batalkan invoice. Nominal pembayaran selalu = nominal invoice (lunas sekaligus).
import { computed, onMounted, reactive, ref, watch } from 'vue'
import api from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import { confirmDialog, toast } from '@/lib/feedback'
import { formatDate, formatRupiah, todayWib, unwrap } from '@/lib/format'

const auth = useAuthStore()
const loading = ref(true)
const rows = ref([])
const allowPartialRefund = ref(true)
const search = ref('')
const status = ref('')
const busyId = ref(null)

const inputCls =
  'rounded-lg border border-outline-variant bg-white px-space-sm py-2.5 font-body-md text-body-md text-on-surface focus:border-primary-container focus:outline-none focus:ring-2 focus:ring-primary/15'
const labelCls = 'font-label-md text-label-md font-semibold text-on-surface-variant'

const invoiceMeta = {
  unpaid: { label: 'Belum lunas', cls: 'bg-[#FEF3C7] text-[#92400E]' },
  paid: { label: 'Lunas', cls: 'bg-[#D1FAE5] text-[#065F46]' },
  void: { label: 'Dibatalkan', cls: 'bg-surface-container text-on-surface-variant' },
  refunded: { label: 'Dikembalikan (Refund)', cls: 'bg-purple-100 text-purple-800' },
}
const paymentMeta = {
  pending: { label: 'Menunggu konfirmasi', cls: 'bg-[#DBEAFE] text-[#1E40AF]' },
  confirmed: { label: 'Dikonfirmasi', cls: 'bg-[#D1FAE5] text-[#065F46]' },
  rejected: { label: 'Ditolak', cls: 'bg-error-container text-on-error-container' },
}
const methodLabel = (m) => ({ transfer: 'Transfer', tunai: 'Tunai', midtrans_qris: 'Midtrans QRIS', midtrans_bank_transfer: 'Midtrans VA', midtrans_echannel: 'Mandiri Bill', midtrans_gopay: 'GoPay', voucher_100: 'Voucher 100%' })[m] || m

const errMsg = (err, fallback) => {
  const errors = err.response?.data?.errors
  return (errors && Object.values(errors).flat()[0]) || err.response?.data?.message || fallback
}

// Kuitansi PDF (KEU-03) hanya untuk invoice lunas.
async function downloadReceipt(inv) {
  busyId.value = inv.id
  try {
    const res = await api.get(`/invoices/${inv.id}/receipt`, { responseType: 'blob' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }))
    link.download = `kuitansi-${inv.number.replaceAll('/', '-')}.pdf`
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch (err) {
    toast.error('Gagal mengunduh kuitansi.')
  } finally {
    busyId.value = null
  }
}

const canConfirm = computed(() => auth.can('confirm payments'))
// Invoice bisa menerima pembayaran / dibatalkan bila belum lunas dan tidak ada pembayaran aktif.
const hasActivePayment = (inv) => inv.payments.some((p) => ['pending', 'confirmed'].includes(p.status))
const canRecord = (inv) => inv.status === 'unpaid' && !hasActivePayment(inv)

async function load() {
  loading.value = true
  try {
    const { data } = await api.get('/invoices', {
      params: { status: status.value || undefined, q: search.value || undefined, per_page: 100 },
    })
    rows.value = unwrap(data)
    if (typeof data?.meta?.allow_partial_refund === 'boolean') allowPartialRefund.value = data.meta.allow_partial_refund
  } catch (err) {
    toast.error(errMsg(err, 'Gagal memuat invoice.'))
  } finally {
    loading.value = false
  }
}

// --- Catat pembayaran ---
const pay = reactive({ open: false, inv: null, method: 'transfer', paid_date: '', file: null, error: '', saving: false })
const today = () => todayWib()
function openPay(inv) {
  Object.assign(pay, { open: true, inv, method: 'transfer', paid_date: today(), file: null, error: '', saving: false })
}
async function submitPay() {
  pay.saving = true
  pay.error = ''
  const form = new FormData()
  form.append('method', pay.method)
  form.append('paid_date', pay.paid_date)
  if (pay.file) form.append('proof', pay.file)
  try {
    await api.post(`/invoices/${pay.inv.id}/payments`, form)
    pay.open = false
    await load()
  } catch (err) {
    pay.error = errMsg(err, 'Gagal mencatat pembayaran.')
  } finally {
    pay.saving = false
  }
}

// --- Konfirmasi / tolak pembayaran ---
async function confirmPayment(p) {
  if (!(await confirmDialog('Invoice akan berstatus lunas dan notifikasi terkirim ke orang tua.', { title: 'Konfirmasi pembayaran ini?', confirmText: 'Ya, Konfirmasi' }))) return
  busyId.value = p.id
  try {
    await api.post(`/payments/${p.id}/confirm`)
    toast.success('Pembayaran dikonfirmasi lunas.')
    await load()
  } catch (err) {
    toast.error(errMsg(err, 'Gagal mengonfirmasi pembayaran.'))
  } finally {
    busyId.value = null
  }
}

const refundModal = reactive({ open: false, inv: null, amount: 0, max: 0, method: 'transfer', reference_no: '', reason: '', release_enrollment: true, error: '', saving: false })
function openRefund(inv) {
  const remaining = Math.max(0, Number(inv.amount || 0) - Number(inv.refunded_amount || 0))
  Object.assign(refundModal, { open: true, inv, amount: remaining, max: remaining, method: 'transfer', reference_no: '', reason: '', release_enrollment: true, error: '', saving: false })
}
async function submitRefund() {
  refundModal.saving = true
  refundModal.error = ''
  try {
    await api.post('/invoices/' + refundModal.inv.id + '/refund', {
      amount: allowPartialRefund.value ? Number(refundModal.amount) : Number(refundModal.max),
      method: refundModal.method,
      reference_no: refundModal.reference_no.trim() || null,
      reason: refundModal.reason.trim(),
      release_enrollment: !!refundModal.release_enrollment,
    })
    refundModal.open = false
    toast.success('Refund berhasil dicatat & Net Income diperbarui.')
    await load()
  } catch (err) {
    refundModal.error = errMsg(err, 'Gagal memproses refund.')
  } finally {
    refundModal.saving = false
  }
}

// Satu modal alasan dipakai untuk tolak pembayaran dan batalkan invoice.
const reason = reactive({ open: false, kind: '', target: null, text: '', error: '', saving: false })
function openReason(kind, target) {
  Object.assign(reason, { open: true, kind, target, text: '', error: '', saving: false })
}
async function submitReason() {
  reason.saving = true
  reason.error = ''
  const url = reason.kind === 'reject' ? `/payments/${reason.target.id}/reject` : `/invoices/${reason.target.id}/void`
  try {
    await api.post(url, { reason: reason.text })
    reason.open = false
    await load()
  } catch (err) {
    reason.error = errMsg(err, 'Gagal menyimpan.')
  } finally {
    reason.saving = false
  }
}

let timer
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(load, 300)
})
watch(status, load)
onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col pb-space-3xl">
    <div class="flex flex-col gap-space-2xs py-space-xl">
      <span class="font-label-sm text-label-sm font-semibold uppercase tracking-widest text-secondary">Pendaftaran & Pembayaran</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Invoice & Pembayaran</h1>
      <p class="font-body-md text-body-md text-on-surface-variant">
        Catat bukti pembayaran dari orang tua, lalu konfirmasi setelah dicek.
      </p>
    </div>

    <div class="mb-space-sm flex flex-wrap gap-1.5">
      <button
        v-for="pill in [
          { val: '', label: 'Semua Invoice' },
          { val: 'unpaid', label: 'Belum Lunas' },
          { val: 'paid', label: 'Lunas (Bisa Refund)' },
          { val: 'refunded', label: 'Dikembalikan (Refund)' },
          { val: 'void', label: 'Dibatalkan' },
        ]"
        :key="pill.val"
        type="button"
        class="min-h-[38px] rounded-full px-3.5 text-xs font-bold transition"
        :class="status === pill.val ? 'bg-[#0B2A5B] text-white shadow-2xs' : 'border border-outline-variant bg-white text-on-surface hover:bg-surface-container-low'"
        @click="status = pill.val"
      >
        {{ pill.label }}
      </button>
    </div>

    <div class="mb-space-md flex flex-col gap-space-sm sm:flex-row">
      <input v-model="search" placeholder="Cari nomor invoice, siswa, atau wali..." :class="[inputCls, 'flex-1']" />
      <select v-model="status" :class="[inputCls, 'sm:w-52']">
        <option value="">Semua</option>
        <option value="unpaid">Belum lunas</option>
        <option value="paid">Lunas (Bisa Refund)</option>
        <option value="refunded">Dikembalikan (Refund)</option>
        <option value="void">Dibatalkan</option>
      </select>
    </div>

    <div v-if="loading" class="flex flex-col gap-space-sm">
      <div v-for="i in 3" :key="i" class="h-28 animate-pulse rounded-2xl bg-surface-container"></div>
    </div>

    <div v-else-if="!rows.length" class="rounded-2xl bg-surface-container-lowest px-space-lg py-space-2xl text-center">
      <span class="material-symbols-outlined text-[36px] text-outline">receipt_long</span>
      <p class="mt-space-sm font-headline-sm text-headline-sm text-on-surface">Tidak ada invoice</p>
      <p class="mt-1 font-body-sm text-body-sm text-on-surface-variant">Invoice terbit otomatis saat pendaftaran disetujui.</p>
    </div>

    <div v-else class="flex flex-col gap-space-sm">
      <div v-for="inv in rows" :key="inv.id" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-space-sm">
          <div class="flex flex-col">
            <h3 class="font-headline-sm text-headline-sm font-bold text-on-surface">{{ inv.student_name }}</h3>
            <span class="font-label-sm text-label-sm text-on-surface-variant">
              {{ inv.number }} • {{ inv.program_name || 'Program -' }} • Wali: {{ inv.parent_name }} ({{ inv.parent_phone }})
            </span>
          </div>
          <div class="flex flex-wrap items-center gap-space-2xs">
            <span v-if="inv.is_overdue" class="rounded-full bg-error-container px-2.5 py-1 font-label-sm text-label-sm font-semibold text-on-error-container">
              Terlambat {{ inv.days_overdue }} hari
            </span>
            <span class="rounded-full px-2.5 py-1 font-label-sm text-label-sm font-semibold" :class="invoiceMeta[inv.status]?.cls">
              {{ invoiceMeta[inv.status]?.label || inv.status }}
            </span>
          </div>
        </div>

        <div class="flex flex-wrap items-baseline gap-x-space-lg gap-y-1 font-body-sm text-body-sm text-on-surface-variant">
          <span class="font-headline-sm text-headline-sm font-bold text-on-surface">{{ formatRupiah(inv.amount) }}</span>
          <span v-if="inv.voucher_code && inv.discount_amount > 0" class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800">Promo {{ inv.voucher_code }} (-{{ formatRupiah(inv.discount_amount) }})</span>
          <span v-if="inv.refunded_amount > 0" class="rounded-full bg-purple-100 px-2 py-0.5 text-xs font-semibold text-purple-800">Refund: {{ formatRupiah(inv.refunded_amount) }}</span>
          <span>Jatuh tempo {{ formatDate(inv.due_date) }}</span>
          <span v-if="inv.paid_at">Lunas {{ formatDate(inv.paid_at) }}</span>
        </div>
        <p v-if="inv.status === 'void' && inv.void_reason" class="font-body-sm text-body-sm text-on-surface-variant">
          <b class="text-on-surface">Dibatalkan:</b> {{ inv.void_reason }}
        </p>

        <div v-if="inv.payments.length" class="flex flex-col gap-space-2xs rounded-xl bg-surface-container-low p-space-md font-body-sm text-body-sm text-on-surface-variant">
          <div v-for="p in inv.payments" :key="p.id" class="flex flex-wrap items-center justify-between gap-space-xs">
            <div class="flex flex-wrap items-center gap-space-xs">
              <span class="rounded-full px-2.5 py-1 font-label-sm text-label-sm font-semibold" :class="paymentMeta[p.status]?.cls">{{ paymentMeta[p.status]?.label }}</span>
              <span>{{ methodLabel(p.method) }} • {{ formatDate(p.paid_date) }}</span>
              <a v-if="p.proof_url" :href="p.proof_url" target="_blank" rel="noopener" class="font-semibold text-primary underline">Lihat bukti</a>
              <span v-if="p.reject_reason">• Alasan tolak: {{ p.reject_reason }}</span>
            </div>
            <div v-if="p.status === 'pending' && canConfirm" class="flex gap-space-xs">
              <button
                class="rounded-lg bg-primary-container px-space-sm py-1.5 font-label-md text-label-md text-on-primary disabled:opacity-60"
                :disabled="busyId === p.id"
                @click="confirmPayment(p)"
              >
                Konfirmasi
              </button>
              <button class="rounded-lg border border-outline-variant px-space-sm py-1.5 font-label-md text-label-md text-on-surface" @click="openReason('reject', p)">Tolak</button>
            </div>
          </div>
        </div>

        <div v-if="(inv.refunds || []).length" class="flex flex-col gap-1 rounded-xl border border-purple-200 bg-purple-50/70 p-3 text-xs text-purple-950">
          <b class="text-[11px] uppercase tracking-wider text-purple-800">Riwayat Pengembalian Dana (Credit Note)</b>
          <div v-for="rf in inv.refunds" :key="rf.id" class="flex flex-wrap items-center justify-between gap-2">
            <span><b>{{ formatRupiah(rf.amount) }}</b> via {{ methodLabel(rf.method) }}<template v-if="rf.reference_no"> (Ref: {{ rf.reference_no }})</template> — {{ rf.reason }}</span>
            <span class="text-purple-700">{{ formatDate(rf.refunded_at) }}</span>
          </div>
        </div>

        <div v-if="inv.status === 'paid' || inv.status === 'refunded'" class="flex flex-wrap gap-space-xs">
          <button
            class="rounded-xl border border-outline-variant px-space-md py-2 font-label-lg text-label-lg text-on-surface transition-all hover:bg-surface-container-low disabled:opacity-60"
            :disabled="busyId === inv.id"
            @click="downloadReceipt(inv)"
          >
            {{ inv.status === 'refunded' ? 'Unduh Credit Note / Kuitansi Refund' : 'Unduh Kuitansi' }}
          </button>
          <button
            v-if="canConfirm && inv.status === 'paid'"
            type="button"
            class="rounded-xl border border-purple-300 bg-purple-50 px-space-md py-2 font-label-lg text-label-lg text-purple-800 hover:bg-purple-100"
            @click="openRefund(inv)"
          >
            Refund / Pengembalian
          </button>
        </div>

        <div v-if="canRecord(inv)" class="flex flex-wrap gap-space-xs">
          <button class="rounded-xl bg-primary-container px-space-md py-2 font-label-lg text-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 active:scale-95" @click="openPay(inv)">
            Catat Pembayaran
          </button>
          <button class="rounded-xl border border-outline-variant px-space-md py-2 font-label-lg text-label-lg text-on-surface transition-all hover:bg-surface-container-low" @click="openReason('void', inv)">
            Batalkan Invoice
          </button>
        </div>
      </div>
    </div>

    <!-- Modal catat pembayaran -->
    <div v-if="pay.open" class="fixed inset-0 z-50 flex items-center justify-center bg-[#0B2A5B]/40 p-4 backdrop-blur-sm" @click.self="pay.open = false">
      <div class="w-full max-w-md rounded-2xl bg-surface-container-lowest shadow-xl animate-fade-in">
        <div class="border-b border-surface-container p-space-lg">
          <h3 class="font-headline-sm text-headline-sm font-bold text-on-surface">Catat pembayaran</h3>
          <p class="font-body-sm text-body-sm text-on-surface-variant">{{ pay.inv?.student_name }} • {{ formatRupiah(pay.inv?.amount) }}</p>
        </div>
        <div class="flex flex-col gap-space-sm p-space-lg">
          <label :class="labelCls">Metode</label>
          <select v-model="pay.method" :class="inputCls">
            <option value="transfer">Transfer (bukti wajib)</option>
            <option value="tunai">Tunai</option>
          </select>
          <label :class="labelCls">Tanggal bayar</label>
          <input v-model="pay.paid_date" type="date" :max="today()" :class="inputCls" />
          <label :class="labelCls">Bukti pembayaran (JPG/PNG, maks. 5 MB)</label>
          <input type="file" accept="image/png,image/jpeg" :class="inputCls" @change="pay.file = $event.target.files[0] || null" />
          <p v-if="pay.error" class="font-body-sm text-body-sm text-error">{{ pay.error }}</p>
          <div class="flex justify-end gap-space-xs">
            <button class="rounded-xl border border-outline-variant px-space-md py-2 font-label-lg text-label-lg" @click="pay.open = false">Batal</button>
            <button class="rounded-xl bg-primary-container px-space-md py-2 font-label-lg text-label-lg text-on-primary disabled:opacity-60" :disabled="pay.saving" @click="submitPay">Simpan</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal refund invoice -->
    <div v-if="refundModal.open" class="fixed inset-0 z-50 flex items-center justify-center bg-[#0B2A5B]/40 p-4 backdrop-blur-sm" @click.self="refundModal.open = false">
      <form class="w-full max-w-md rounded-2xl bg-surface-container-lowest shadow-xl" @submit.prevent="submitRefund">
        <div class="border-b border-surface-container p-space-lg">
          <h3 class="font-headline-sm font-bold text-on-surface">Proses Refund / Credit Note</h3>
          <p class="text-xs text-on-surface-variant">{{ refundModal.inv?.number }} • {{ refundModal.inv?.student_name }}</p>
        </div>
        <div class="flex flex-col gap-space-sm p-space-lg">
          <p v-if="!allowPartialRefund" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
            Kebijakan lembaga mewajibkan <b>Refund Penuh</b> sebesar {{ formatRupiah(refundModal.max) }}.
          </p>
          <label :class="labelCls">Nominal Refund (Rp) — Maks. {{ formatRupiah(refundModal.max) }}</label>
          <input v-model.number="refundModal.amount" type="number" min="1000" :max="refundModal.max" :readonly="!allowPartialRefund" required :class="inputCls" />
          <label :class="labelCls">Metode Pengembalian</label>
          <select v-model="refundModal.method" :class="inputCls"><option value="transfer">Transfer Bank</option><option value="tunai">Tunai</option><option value="midtrans">Midtrans</option></select>
          <label :class="labelCls">No. Referensi Transfer (opsional)</label>
          <input v-model="refundModal.reference_no" :class="inputCls" />
          <label :class="labelCls">Alasan Refund (wajib)</label>
          <textarea v-model="refundModal.reason" rows="2" required :class="inputCls"></textarea>
          <label
            v-if="Number(refundModal.amount) >= Number(refundModal.max) - 0.01"
            class="flex items-start gap-2 rounded-xl border border-purple-200 bg-purple-50 p-3 text-xs font-semibold text-purple-950"
          >
            <input v-model="refundModal.release_enrollment" type="checkbox" class="mt-0.5 h-4 w-4 shrink-0" />
            <span>Otomatis lepas kursi kelas aktif &amp; nonaktifkan PIN Portal Siswa jika Refund Penuh 100% (C-03 / MF-43).</span>
          </label>
          <p v-if="refundModal.error" class="text-xs text-error">{{ refundModal.error }}</p>
          <div class="flex justify-end gap-2">
            <button type="button" class="rounded-xl border border-outline-variant px-4 py-2 text-xs font-bold" @click="refundModal.open = false">Batal</button>
            <button type="submit" :disabled="refundModal.saving" class="rounded-xl bg-purple-700 px-4 py-2 text-xs font-bold text-white disabled:opacity-60">Proses Refund</button>
          </div>
        </div>
      </form>
    </div>

    <!-- Modal alasan (tolak pembayaran / batalkan invoice) -->
    <div v-if="reason.open" class="fixed inset-0 z-50 flex items-center justify-center bg-[#0B2A5B]/40 p-4 backdrop-blur-sm" @click.self="reason.open = false">
      <div class="w-full max-w-md rounded-2xl bg-surface-container-lowest shadow-xl animate-fade-in">
        <div class="border-b border-surface-container p-space-lg">
          <h3 class="font-headline-sm text-headline-sm font-bold text-on-surface">
            {{ reason.kind === 'reject' ? 'Tolak pembayaran' : 'Batalkan invoice' }}
          </h3>
          <p v-if="reason.kind === 'void'" class="font-body-sm text-body-sm text-on-surface-variant">
            Pendaftaran akan kembali ke antrian verifikasi dan bisa disetujui ulang.
          </p>
        </div>
        <div class="flex flex-col gap-space-sm p-space-lg">
          <label :class="labelCls">Alasan</label>
          <textarea v-model="reason.text" rows="3" :class="inputCls"></textarea>
          <p v-if="reason.error" class="font-body-sm text-body-sm text-error">{{ reason.error }}</p>
          <div class="flex justify-end gap-space-xs">
            <button class="rounded-xl border border-outline-variant px-space-md py-2 font-label-lg text-label-lg" @click="reason.open = false">Batal</button>
            <button class="rounded-xl bg-primary-container px-space-md py-2 font-label-lg text-label-lg text-on-primary disabled:opacity-60" :disabled="reason.saving || !reason.text.trim()" @click="submitReason">Simpan</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
