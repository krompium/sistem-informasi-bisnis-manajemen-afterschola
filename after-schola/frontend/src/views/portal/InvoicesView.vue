<script setup>
// Tagihan (ORT-08, ORT-09 + Patch 13 Midtrans In-App Checkout): QRIS/VA in-app, transfer manual & kuitansi PDF.
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { toast } from '@/lib/feedback'
import { compressImage, formatFileSize } from '@/lib/imageCompress'
import { formatDateShort, formatRupiah } from '@/lib/format'
import { errMsg, inputCls, labelCls } from './portalCommon'

const loading = ref(true)
const loadError = ref('')
const invoices = ref([])
const info = ref({ instructions: null, bank_account: null })
const gatewayMeta = ref({ provider: 'midtrans', mode: 'mock', client_key: '', is_production: false })
const uploading = ref(null)
const rowError = reactive({})
const files = reactive({})
const previews = reactive({})
const voucherInputs = reactive({})
const voucherBusy = ref(null)

// In-App Checkout state
const checkoutInvoice = ref(null)
const checkoutChannel = ref('qris')
const checkoutTx = ref(null)
const checkoutBusy = ref(false)
const simulateBusy = ref(false)
const syncBusy = ref(false)

const CHANNELS = [
  { value: 'qris', label: 'QRIS (Semua E-Wallet & Mobile Banking)', icon: 'qr_code_2' },
  { value: 'va_bca', label: 'Virtual Account BCA', icon: 'account_balance' },
  { value: 'va_bni', label: 'Virtual Account BNI', icon: 'account_balance' },
  { value: 'va_mandiri', label: 'Mandiri Bill Payment', icon: 'account_balance' },
  { value: 'gopay', label: 'GoPay / E-Wallet', icon: 'account_balance_wallet' },
]

const STATUS = {
  unpaid: { label: 'Belum dibayar', cls: 'bg-error-container text-on-error-container' },
  paid: { label: 'Lunas', cls: 'bg-primary-fixed text-primary' },
  refunded: { label: 'Dikembalikan (Refund)', cls: 'bg-purple-100 text-purple-800' },
  void: { label: 'Dibatalkan', cls: 'bg-surface-container text-on-surface-variant' },
}
const PAYMENT = {
  pending: 'Bukti terkirim, menunggu konfirmasi Keuangan',
  confirmed: 'Pembayaran terkonfirmasi lunas',
  rejected: 'Bukti ditolak',
}

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await api.get('/parent/invoices')
    invoices.value = data.data
    info.value = data.meta?.payment_info || { instructions: null, bank_account: null }
    if (data.meta?.gateway) gatewayMeta.value = data.meta.gateway
  } catch (err) {
    loadError.value = errMsg(err, 'Gagal memuat tagihan.')
  } finally {
    loading.value = false
  }
}

const latestPayment = (inv) => inv.payments?.[inv.payments.length - 1]

async function applyVoucher(inv) {
  const code = String(voucherInputs[inv.id] || '').trim()
  if (!code) { rowError[inv.id] = 'Masukkan kode promo terlebih dahulu.'; return }
  rowError[inv.id] = ''
  voucherBusy.value = inv.id
  try {
    await api.post('/parent/invoices/' + inv.id + '/apply-voucher', { code })
    voucherInputs[inv.id] = ''
    toast.success('Kode promo berhasil diterapkan!')
    await load()
  } catch (err) {
    rowError[inv.id] = errMsg(err, 'Kode promo tidak valid.')
  } finally {
    voucherBusy.value = null
  }
}

async function removeVoucher(inv) {
  voucherBusy.value = inv.id
  try {
    await api.delete('/parent/invoices/' + inv.id + '/voucher')
    toast.success('Kode promo dilepas.')
    await load()
  } catch (err) {
    rowError[inv.id] = errMsg(err, 'Gagal melepas kode promo.')
  } finally {
    voucherBusy.value = null
  }
}

function openCheckout(inv) {
  checkoutInvoice.value = inv
  checkoutChannel.value = 'qris'
  checkoutTx.value = null
}

function ensureSnapScript() {
  return new Promise((resolve, reject) => {
    if (typeof window === 'undefined') return reject(new Error('no-window'))
    if (window.snap?.pay) return resolve(window.snap)
    const existing = document.querySelector('script[data-midtrans-snap]')
    if (existing) {
      existing.addEventListener('load', () => resolve(window.snap))
      return
    }
    const s = document.createElement('script')
    s.src = gatewayMeta.value.is_production ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js'
    if (gatewayMeta.value.client_key) s.setAttribute('data-client-key', gatewayMeta.value.client_key)
    s.setAttribute('data-midtrans-snap', '1')
    s.onload = () => resolve(window.snap)
    s.onerror = reject
    document.head.appendChild(s)
  })
}

async function startCheckout() {
  if (!checkoutInvoice.value) return
  checkoutBusy.value = true
  try {
    const { data } = await api.post('/parent/invoices/' + checkoutInvoice.value.id + '/checkout', { channel: checkoutChannel.value })
    checkoutTx.value = data.data
    if (checkoutTx.value.transaction_status === 'settlement') {
      toast.success('Tagihan Rp0 lunas otomatis dengan voucher! Kuitansi PDF siap diunduh.')
      checkoutInvoice.value = null
      checkoutTx.value = null
      await load()
      return
    }
    if (!checkoutTx.value.is_mock && checkoutTx.value.snap_token && gatewayMeta.value.client_key) {
      try {
        const snap = await ensureSnapScript()
        snap.pay(checkoutTx.value.snap_token, {
          onSuccess: async () => {
            await syncLiveCheckout(true)
          },
          onPending: async () => {
            toast.success('Instruksi pembayaran dibuat. Setelah bayar, klik Cek Status Pembayaran.')
            await syncLiveCheckout(false)
          },
          onClose: async () => {
            await syncLiveCheckout(false)
          },
          onError: () => toast.error('Pembayaran gagal diproses. Silakan coba lagi.'),
        })
        return
      } catch {
        /* fallback to redirect URL below */
      }
    }
    if (!checkoutTx.value.is_mock && checkoutTx.value.redirect_url) {
      window.open(checkoutTx.value.redirect_url, '_blank', 'noopener')
    }
  } catch (err) {
    toast.error(errMsg(err, 'Gagal membuat transaksi pembayaran instan.'))
  } finally {
    checkoutBusy.value = false
  }
}

async function syncLiveCheckout(showPendingToast = true) {
  if (!checkoutInvoice.value || !checkoutTx.value || checkoutTx.value.is_mock) return
  syncBusy.value = true
  try {
    const { data } = await api.post('/parent/invoices/' + checkoutInvoice.value.id + '/checkout/' + checkoutTx.value.id + '/sync')
    checkoutTx.value = data.data
    if (data.invoice_status === 'paid' || ['settlement', 'capture'].includes(data.data?.transaction_status)) {
      toast.success('Pembayaran terverifikasi LUNAS dari Midtrans! Kuitansi PDF siap diunduh.')
      checkoutInvoice.value = null
      checkoutTx.value = null
      await load()
    } else if (showPendingToast) {
      toast.success('Status Midtrans saat ini: ' + (data.data?.transaction_status || 'pending') + '. Selesaikan bayar lalu cek ulang.')
      await load()
    }
  } catch (err) {
    if (showPendingToast) toast.error(errMsg(err, 'Gagal menyinkronkan status dari Midtrans.'))
  } finally {
    syncBusy.value = false
  }
}

async function simulateSettlement() {
  if (!checkoutInvoice.value || !checkoutTx.value) return
  simulateBusy.value = true
  try {
    await api.post('/parent/invoices/' + checkoutInvoice.value.id + '/checkout/' + checkoutTx.value.id + '/simulate', { outcome: 'settlement' })
    toast.success('Pembayaran berhasil dikonfirmasi otomatis! Kuitansi PDF siap diunduh.')
    checkoutInvoice.value = null
    checkoutTx.value = null
    await load()
  } catch (err) {
    toast.error(errMsg(err, 'Simulasi pembayaran gagal.'))
  } finally {
    simulateBusy.value = false
  }
}

async function copyText(val, label) {
  if (!val || !navigator.clipboard) return
  try {
    await navigator.clipboard.writeText(String(val))
    toast.success(label + ' disalin ke clipboard.')
  } catch {
    toast.error('Gagal menyalin otomatis. Silakan salin manual.')
  }
}

async function onFileSelect(invId, event) {
  const raw = event.target.files?.[0] ?? null
  rowError[invId] = ''
  if (previews[invId]) {
    URL.revokeObjectURL(previews[invId])
    delete previews[invId]
  }
  if (!raw) {
    delete files[invId]
    return
  }
  const ready = await compressImage(raw)
  if (ready.size > 5 * 1024 * 1024) {
    rowError[invId] = 'Ukuran foto masih melebihi 5 MB. Pilih foto dengan resolusi lebih kecil.'
    event.target.value = ''
    delete files[invId]
    return
  }
  files[invId] = ready
  if (typeof URL?.createObjectURL === 'function') {
    previews[invId] = URL.createObjectURL(ready)
  }
}

async function upload(inv) {
  const file = files[inv.id]
  rowError[inv.id] = ''
  if (!file) {
    rowError[inv.id] = 'Pilih foto bukti transfer lebih dulu.'
    return
  }
  uploading.value = inv.id
  try {
    const body = new FormData()
    body.append('proof', file)
    await api.post(`/parent/invoices/${inv.id}/payments`, body)
    delete files[inv.id]
    if (previews[inv.id]) {
      URL.revokeObjectURL(previews[inv.id])
      delete previews[inv.id]
    }
    toast.success('Bukti pembayaran terkirim! Menunggu konfirmasi Keuangan.')
    await load()
  } catch (err) {
    rowError[inv.id] = errMsg(err, 'Gagal mengunggah bukti.')
  } finally {
    uploading.value = null
  }
}

async function downloadReceipt(inv) {
  rowError[inv.id] = ''
  try {
    const res = await api.get(`/parent/invoices/${inv.id}/receipt`, { responseType: 'blob' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }))
    link.download = `kuitansi-${inv.number.replaceAll('/', '-')}.pdf`
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch {
    rowError[inv.id] = 'Gagal mengunduh kuitansi.'
  }
}

onBeforeUnmount(() => {
  Object.values(previews).forEach((url) => URL.revokeObjectURL(url))
})

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col pb-space-3xl">
    <div class="flex flex-col gap-space-2xs py-space-xl">
      <span class="font-label-sm text-label-sm font-semibold uppercase tracking-widest text-secondary">Portal Orang Tua</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Tagihan &amp; Pembayaran</h1>
      <p class="font-body-md text-body-md text-on-surface-variant">Bayar instan via QRIS / Virtual Account dengan verifikasi otomatis, atau unggah bukti transfer manual.</p>
    </div>

    <p v-if="loadError" class="rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ loadError }}</p>
    <div v-else-if="loading" class="h-24 animate-pulse rounded-2xl bg-surface-container"></div>

    <template v-else>
      <div v-if="info.instructions || info.bank_account" class="mb-space-md flex flex-col gap-1 rounded-2xl bg-secondary-container px-space-lg py-space-md text-on-secondary-container">
        <span class="font-label-lg text-label-lg font-semibold">Transfer Manual (Alternatif)</span>
        <div v-if="info.bank_account" class="flex flex-wrap items-center justify-between gap-space-xs">
          <p class="font-body-md text-body-md">Rekening tujuan: <b>{{ info.bank_account }}</b></p>
          <button type="button" class="inline-flex min-h-[40px] items-center gap-1 rounded-xl bg-white/80 px-3 py-1.5 font-label-md text-label-md font-semibold text-on-secondary-container hover:bg-white" @click="copyText(info.bank_account, 'Nomor rekening')">
            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">content_copy</span>
            <span>Salin</span>
          </button>
        </div>
        <p v-if="info.instructions" class="whitespace-pre-line font-body-md text-body-md">{{ info.instructions }}</p>
      </div>

      <div v-if="!invoices.length" class="rounded-2xl bg-surface-container-lowest px-space-lg py-space-2xl text-center font-body-md text-on-surface-variant">
        Belum ada tagihan. Invoice terbit otomatis setelah pendaftaran terverifikasi.
      </div>

      <div v-else class="flex flex-col gap-space-sm">
        <div v-for="inv in invoices" :key="inv.id" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
          <div class="flex flex-wrap items-start justify-between gap-space-sm">
            <div class="flex flex-col">
              <span class="font-headline-sm text-headline-sm font-bold text-on-surface">{{ inv.student_name }}</span>
              <span class="font-body-sm text-body-sm text-on-surface-variant">{{ inv.program_name }} • {{ inv.number }}</span>
            </div>
            <span :class="['rounded-full px-3 py-1 font-label-sm text-label-sm font-semibold', STATUS[inv.status]?.cls]">{{ STATUS[inv.status]?.label }}</span>
          </div>

          <div class="flex flex-wrap items-baseline justify-between gap-space-sm">
            <div>
              <b class="font-headline-md text-headline-md text-on-surface">{{ formatRupiah(inv.amount) }}</b>
              <span v-if="inv.discount_amount > 0" class="ml-2 text-xs font-semibold text-emerald-700">(Hemat {{ formatRupiah(inv.discount_amount) }} • {{ inv.voucher_code }})</span>
              <span v-if="inv.refunded_amount > 0" class="ml-2 rounded-full bg-purple-100 px-2.5 py-0.5 text-xs font-semibold text-purple-800">Refund: {{ formatRupiah(inv.refunded_amount) }}</span>
            </div>
            <span v-if="inv.status === 'unpaid'" :class="['font-body-sm text-body-sm', inv.is_overdue ? 'font-semibold text-error' : 'text-on-surface-variant']">
              Jatuh tempo {{ formatDateShort(inv.due_date) }}<template v-if="inv.is_overdue"> • terlambat {{ inv.days_overdue }} hari</template>
            </span>
          </div>

          <p v-if="latestPayment(inv)" class="rounded-xl bg-surface-container-low px-space-md py-space-sm font-body-sm text-body-sm text-on-surface">
            {{ PAYMENT[latestPayment(inv).status] }}
            <span v-if="latestPayment(inv).status === 'rejected' && latestPayment(inv).reject_reason"> — {{ latestPayment(inv).reject_reason }}</span>
          </p>

          <p v-if="inv.status === 'refunded' || inv.refunded_amount > 0" class="rounded-xl border border-purple-200 bg-purple-50 px-space-md py-space-sm text-xs text-purple-900">
            Pengembalian dana sebesar <b>{{ formatRupiah(inv.refunded_amount || inv.amount) }}</b> telah diproses oleh Tim Keuangan After Schola.
          </p>

          <div v-if="inv.can_pay" class="flex flex-col gap-space-sm border-t border-surface-container pt-space-sm">
            <div v-if="inv.voucher_code" class="flex items-center justify-between rounded-xl bg-emerald-50 px-3 py-2 text-xs text-emerald-900">
              <span>Promo aktif: <b>{{ inv.voucher_code }}</b> (potongan {{ formatRupiah(inv.discount_amount) }})</span>
              <button type="button" :disabled="voucherBusy === inv.id" class="font-bold text-red-700 hover:underline" @click="removeVoucher(inv)">Lepas</button>
            </div>
            <form v-else class="flex gap-2" @submit.prevent="applyVoucher(inv)">
              <input v-model="voucherInputs[inv.id]" type="text" placeholder="Punya kode promo / diskon kakak-beradik?" class="min-h-[42px] flex-1 rounded-xl border border-outline-variant bg-white px-3 text-xs uppercase" />
              <button type="submit" :disabled="voucherBusy === inv.id" class="min-h-[42px] rounded-xl border border-primary/40 px-4 text-xs font-bold text-primary hover:bg-blue-50 disabled:opacity-60">Pakai Kode</button>
            </form>
            <button
              type="button"
              class="inline-flex min-h-[48px] items-center justify-center gap-2 rounded-xl bg-[#0B2A5B] px-space-lg py-2.5 font-label-lg text-white shadow-md hover:bg-[#1D4ED8]"
              @click="openCheckout(inv)"
            >
              <span class="material-symbols-outlined text-[20px]" aria-hidden="true">qr_code_2</span>
              <span>Bayar Instan (QRIS / Virtual Account)</span>
            </button>

            <details class="rounded-xl border border-surface-container p-space-sm">
              <summary class="cursor-pointer font-label-md font-semibold text-on-surface-variant">Atau unggah bukti transfer manual</summary>
              <form class="mt-space-sm flex flex-col gap-space-xs" @submit.prevent="upload(inv)">
                <label :class="labelCls" :for="'proof-' + inv.id">Bukti transfer (JPG atau PNG, maks. 5 MB)</label>
                <input :id="'proof-' + inv.id" type="file" accept="image/png,image/jpeg" :class="inputCls" @change="onFileSelect(inv.id, $event)" />
                <div v-if="previews[inv.id]" class="flex items-center gap-space-sm rounded-xl bg-surface-container-low p-space-xs">
                  <img :src="previews[inv.id]" alt="Pratinjau bukti transfer" class="h-16 w-16 rounded-lg object-cover" />
                  <span class="font-body-sm text-body-sm text-on-surface-variant">Siap diunggah ({{ formatFileSize(files[inv.id]?.size) }})</span>
                </div>
                <div>
                  <button type="submit" :disabled="uploading === inv.id" class="min-h-[44px] rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm disabled:opacity-60">
                    {{ uploading === inv.id ? 'Mengunggah…' : 'Kirim bukti pembayaran' }}
                  </button>
                </div>
              </form>
            </details>
          </div>

          <div v-if="inv.receipt_available">
            <button class="min-h-[44px] rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface hover:bg-surface-container-low" @click="downloadReceipt(inv)">
              Unduh kuitansi PDF
            </button>
          </div>

          <p v-if="rowError[inv.id]" class="rounded-lg bg-error-container px-space-sm py-2 font-body-sm text-on-error-container">{{ rowError[inv.id] }}</p>
        </div>
      </div>
    </template>

    <!-- Modal In-App Midtrans Checkout -->
    <div v-if="checkoutInvoice" class="fixed inset-0 z-50 flex items-end justify-center bg-[#0B2A5B]/50 p-4 backdrop-blur-sm sm:items-center" @click.self="checkoutInvoice = null">
      <div class="flex w-full max-w-md flex-col gap-space-sm rounded-3xl bg-white p-space-lg shadow-2xl">
        <div class="flex items-start justify-between gap-2">
          <div>
            <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-[11px] font-bold uppercase text-blue-800">Midtrans • {{ gatewayMeta.mode }}</span>
            <h2 class="mt-1 font-headline-sm font-bold text-on-surface">Pembayaran Instan</h2>
            <p class="text-xs text-on-surface-variant">{{ checkoutInvoice.number }} • <b>{{ formatRupiah(checkoutInvoice.amount) }}</b></p>
          </div>
          <button type="button" class="rounded-full p-2 text-slate-400 hover:bg-slate-100" @click="checkoutInvoice = null"><span class="material-symbols-outlined">close</span></button>
        </div>

        <template v-if="!checkoutTx">
          <div class="flex flex-col gap-2">
            <label v-for="ch in CHANNELS" :key="ch.value" class="flex min-h-[48px] cursor-pointer items-center gap-3 rounded-xl border px-3 py-2 text-sm font-semibold" :class="checkoutChannel === ch.value ? 'border-blue-600 bg-blue-50 text-blue-900' : 'border-slate-200 text-slate-700'">
              <input v-model="checkoutChannel" type="radio" :value="ch.value" class="sr-only" />
              <span class="material-symbols-outlined text-[20px]" aria-hidden="true">{{ ch.icon }}</span>
              <span>{{ ch.label }}</span>
            </label>
          </div>
          <button type="button" :disabled="checkoutBusy" class="mt-2 min-h-[48px] rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white shadow-md hover:bg-blue-700 disabled:opacity-60" @click="startCheckout">
            {{ checkoutBusy ? 'Membuat Kode Bayar…' : 'Lanjut Bayar Sekarang' }}
          </button>
        </template>

        <template v-else>
          <div class="flex flex-col gap-2 rounded-2xl bg-slate-50 p-4 text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Order ID: {{ checkoutTx.order_id }}</p>
            <p class="text-2xl font-extrabold text-[#0B2A5B]">{{ formatRupiah(checkoutTx.gross_amount) }}</p>
            <div v-if="checkoutTx.payment_code" class="mt-1 rounded-xl border border-slate-200 bg-white p-3">
              <p class="text-[11px] font-bold uppercase text-slate-500">{{ checkoutTx.payment_type === 'qris' ? 'Kode QRIS (Simulasi)' : 'Nomor Virtual Account / Bayar' }}</p>
              <p class="mt-1 break-all font-mono text-sm font-bold text-slate-900">{{ checkoutTx.payment_code }}</p>
              <button type="button" class="mt-2 rounded-lg bg-slate-100 px-3 py-1 text-xs font-bold text-blue-700" @click="copyText(checkoutTx.payment_code, 'Kode pembayaran')">Salin Kode</button>
            </div>
            <div v-if="!checkoutTx.is_mock" class="mt-2 flex flex-col gap-2">
              <a v-if="checkoutTx.redirect_url" :href="checkoutTx.redirect_url" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center justify-center rounded-full bg-[#1D4ED8] px-5 text-sm font-bold text-white">Buka Halaman Midtrans Snap</a>
              <button type="button" :disabled="syncBusy" class="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-full bg-emerald-600 px-5 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-60" @click="syncLiveCheckout(true)">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">sync</span>
                <span>{{ syncBusy ? 'Memeriksa Midtrans…' : 'Cek & Verifikasi Status Lunas (Midtrans)' }}</span>
              </button>
            </div>
          </div>

          <button
            v-if="checkoutTx.is_mock"
            type="button"
            :disabled="simulateBusy"
            class="min-h-[48px] rounded-full bg-emerald-600 px-6 text-sm font-bold text-white shadow-md hover:bg-emerald-700 disabled:opacity-60"
            @click="simulateSettlement"
          >
            {{ simulateBusy ? 'Memverifikasi Webhook…' : 'Simulasikan Pembayaran Lunas (Mode Mock)' }}
          </button>
        </template>
      </div>
    </div>
  </div>
</template>
