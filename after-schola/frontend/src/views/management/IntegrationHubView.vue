<script setup>
// Management Hub: Status Midtrans, Email (Gmail SMTP / Resend), Mekari Qontak WA + Uji Kirim & Log Komunikasi.
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { formatRupiah, unwrap } from '@/lib/format'

const loading = ref(true)
const error = ref('')
const status = ref(null)
const logs = ref([])
const transactions = ref([])
const tab = ref('logs')

const waForm = reactive({ phone: '081200000000', recipient_name: 'Uji Coba Ortu', message: 'Halo, ini pesan uji coba WhatsApp dari After Schola.' })
const mailForm = reactive({ email: 'uji@example.test', subject: 'Uji Coba Email After Schola', message: 'Halo, ini pesan uji coba email transaksional.' })
const sending = ref(false)
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-1.5 text-sm'

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [s, l, t] = await Promise.all([api.get('/integrations/status'), api.get('/integrations/communication-logs'), api.get('/integrations/gateway-transactions')])
    status.value = s.data.data
    logs.value = unwrap(l.data)
    transactions.value = unwrap(t.data)
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat status integrasi eksternal.')
  } finally {
    loading.value = false
  }
}

async function sendTestWa() {
  sending.value = true
  try {
    await api.post('/integrations/test-whatsapp', { ...waForm })
    toast.success('Uji kirim WhatsApp dicatat di log komunikasi.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menguji WhatsApp.'))
  } finally {
    sending.value = false
  }
}

async function sendTestMail() {
  sending.value = true
  try {
    await api.post('/integrations/test-email', { ...mailForm })
    toast.success('Uji kirim Email diproses dan dicatat di log komunikasi.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menguji Email.'))
  } finally {
    sending.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-col gap-space-2xs pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Integrasi Pihak Ketiga</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Gateway Pembayaran &amp; Notifikasi</h1>
      <p class="font-body-md text-on-surface-variant">Pantau kesiapan Midtrans (QRIS/VA), Email (Gmail SMTP / Resend), dan Mekari Qontak WhatsApp tanpa mengekspos API key.</p>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm text-on-error-container">{{ error }}</p>

    <section v-if="status" class="grid grid-cols-1 gap-space-sm md:grid-cols-3">
      <div class="rounded-2xl bg-surface-container-lowest p-space-md shadow-sm">
        <div class="flex items-center justify-between"><b>Midtrans Payment</b><span class="rounded-full bg-blue-100 px-2 py-0.5 text-xs font-bold uppercase text-blue-800">{{ status.midtrans.mode }}</span></div>
        <p class="mt-2 text-xs text-on-surface-variant">API Key: <b>{{ status.midtrans.is_configured ? 'Terisi' : 'Belum (Mode Mock)' }}</b></p>
        <p v-if="status.midtrans.signature_key_configured !== undefined" class="mt-1 text-xs text-on-surface-variant">Signature Key: <b>{{ status.midtrans.signature_key_configured ? 'Terisi' : 'Fallback Server Key' }}</b></p>
        <p class="mt-1 truncate text-[11px] text-slate-500">Webhook: {{ status.midtrans.webhook_url }}</p>
      </div>
      <div class="rounded-2xl bg-surface-container-lowest p-space-md shadow-sm">
        <div class="flex items-center justify-between"><b>SMTP / Resend Email</b><span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold uppercase text-emerald-800">{{ status.resend.mail_driver }}</span></div>
        <p class="mt-2 text-xs text-on-surface-variant">Status Kredensial: <b>{{ status.resend.is_configured ? 'Terisi (Aktif)' : 'Belum (Mode Log)' }}</b></p>
        <p class="mt-1 text-[11px] text-slate-500">Pengirim: {{ status.resend.from_address }}</p>
      </div>
      <div class="rounded-2xl bg-surface-container-lowest p-space-md shadow-sm">
        <div class="flex items-center justify-between"><b>Mekari Qontak WA</b><span class="rounded-full bg-purple-100 px-2 py-0.5 text-xs font-bold uppercase text-purple-800">{{ status.qontak.driver }}</span></div>
        <p class="mt-2 text-xs text-on-surface-variant">Status: <b>{{ status.qontak.is_configured ? 'Terisi (Live)' : 'Mode Log (Ditunda — Aman)' }}</b></p>
      </div>
    </section>

    <div class="grid grid-cols-1 gap-space-md lg:grid-cols-2">
      <form class="flex flex-col gap-2 rounded-2xl bg-surface-container-lowest p-space-md shadow-sm" @submit.prevent="sendTestWa">
        <h2 class="font-headline-sm font-bold">Uji Kirim WhatsApp (Qontak / Dry-Run)</h2>
        <div class="grid grid-cols-2 gap-2">
          <input v-model="waForm.phone" required placeholder="08xxxxxxxx" :class="inputCls" />
          <input v-model="waForm.recipient_name" placeholder="Nama Penerima" :class="inputCls" />
        </div>
        <input v-model="waForm.message" required placeholder="Pesan uji coba" :class="inputCls" />
        <button type="submit" :disabled="sending" class="min-h-[40px] self-start rounded-xl bg-primary-container px-4 text-xs font-bold text-on-primary">Kirim Uji WA</button>
      </form>
      <form class="flex flex-col gap-2 rounded-2xl bg-surface-container-lowest p-space-md shadow-sm" @submit.prevent="sendTestMail">
        <h2 class="font-headline-sm font-bold">Uji Kirim Email (Gmail SMTP / Resend / Log)</h2>
        <div class="grid grid-cols-2 gap-2">
          <input v-model="mailForm.email" type="email" required placeholder="tujuan@example.test" :class="inputCls" />
          <input v-model="mailForm.subject" required placeholder="Subjek" :class="inputCls" />
        </div>
        <input v-model="mailForm.message" required placeholder="Isi email uji coba" :class="inputCls" />
        <button type="submit" :disabled="sending" class="min-h-[40px] self-start rounded-xl bg-primary-container px-4 text-xs font-bold text-on-primary">Kirim Uji Email</button>
      </form>
    </div>

    <div class="grid grid-cols-2 gap-space-xs sm:w-96">
      <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'logs' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'logs'">Log WA &amp; Email ({{ logs.length }})</button>
      <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'tx' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'tx'">Transaksi Midtrans ({{ transactions.length }})</button>
    </div>

    <section v-if="tab === 'logs'" class="flex flex-col gap-2 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!logs.length && !loading" class="text-sm text-on-surface-variant">Belum ada log komunikasi.</p>
      <div v-for="l in logs" :key="l.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-container pb-2 last:border-0 text-sm">
        <div><b>[{{ l.channel.toUpperCase() }} / {{ l.provider }}]</b> {{ l.recipient }} • {{ l.event }}<p class="text-xs text-on-surface-variant">{{ l.body_preview }}</p></div>
        <span class="rounded-full bg-surface-container px-2.5 py-0.5 text-xs font-bold uppercase">{{ l.status }}</span>
      </div>
    </section>

    <section v-if="tab === 'tx'" class="flex flex-col gap-2 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!transactions.length && !loading" class="text-sm text-on-surface-variant">Belum ada transaksi Midtrans.</p>
      <div v-for="t in transactions" :key="t.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-container pb-2 last:border-0 text-sm">
        <div><b>{{ t.order_id }}</b> • {{ t.invoice_number || '#' + t.invoice_id }} • {{ formatRupiah(t.gross_amount) }} ({{ t.payment_type || '-' }})</div>
        <span class="rounded-full bg-surface-container px-2.5 py-0.5 text-xs font-bold uppercase">{{ t.transaction_status }}</span>
      </div>
    </section>
  </div>
</template>
