<script setup>
// HR Leave Types, Leave Approvals (with Trainer Class Conflict alerts), and Overtime Approvals.
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { confirmDialog, toast } from '@/lib/feedback'
import { formatDateShort, unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const manualLeaveCode = ref(false)
const loading = ref(true)
const error = ref('')
const tab = ref('leaves')
const leaveTypes = ref([])
const leaves = ref([])
const overtimes = ref([])
const typeForm = reactive({ code: '', name: '', default_annual_quota: 12, is_paid: true, requires_attachment: false })
const rejecting = reactive({ kind: null, id: null, note: '' })
const inputCls = 'min-h-[44px] w-full rounded-xl border border-outline-variant bg-white px-space-sm py-2 font-body-md text-on-surface'

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [t, l, o] = await Promise.all([api.get('/hr/leave-types'), api.get('/hr/leaves'), api.get('/hr/overtimes')])
    leaveTypes.value = unwrap(t.data)
    leaves.value = unwrap(l.data)
    overtimes.value = unwrap(o.data)
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat data cuti & lembur.')
  } finally {
    loading.value = false
  }
}

async function saveType() {
  try {
    const payload = {
      name: typeForm.name.trim(),
      default_annual_quota: Number(typeForm.default_annual_quota || 0),
      is_paid: !!typeForm.is_paid,
      requires_attachment: !!typeForm.requires_attachment,
    }
    if (manualLeaveCode.value && auth.isManagement && typeForm.code.trim()) {
      payload.code = typeForm.code.trim().toUpperCase()
    }
    await api.post('/hr/leave-types', payload)
    Object.assign(typeForm, { code: '', name: '', default_annual_quota: 12 })
    toast.success('Jenis cuti ditambahkan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menambahkan jenis cuti.'))
  }
}

function startReject(kind, id) {
  Object.assign(rejecting, { kind, id, note: '' })
}

function cancelReject() {
  Object.assign(rejecting, { kind: null, id: null, note: '' })
}

async function cancelApprovedLeave(l) {
  if (!(await confirmDialog('Batalkan cuti disetujui milik ' + (l.employee?.name || 'karyawan') + ' dan kembalikan saldo cuti (' + l.days_count + ' hari kerja)?', { title: 'Batalkan Cuti Disetujui', confirmText: 'Ya, Batalkan & Kembalikan Saldo', danger: true }))) {
    return
  }
  try {
    await api.post('/hr/leaves/' + l.id + '/cancel')
    toast.success('Cuti dibatalkan dan saldo kuota cuti dikembalikan otomatis.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal membatalkan cuti.'))
  }
}

async function approveItem(kind, id) {
  try {
    const endpoint = kind === 'leave' ? '/hr/leaves/' + id + '/approve' : '/hr/overtimes/' + id + '/approve'
    await api.post(endpoint, {})
    toast.success(kind === 'leave' ? 'Cuti disetujui.' : 'Lembur disetujui.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyetujui pengajuan.'))
  }
}

async function confirmReject() {
  if (!rejecting.note.trim()) { toast.error('Alasan penolakan wajib diisi.'); return }
  try {
    const endpoint = rejecting.kind === 'leave' ? '/hr/leaves/' + rejecting.id + '/reject' : '/hr/overtimes/' + rejecting.id + '/reject'
    await api.post(endpoint, { review_note: rejecting.note.trim() })
    toast.success(rejecting.kind === 'leave' ? 'Cuti ditolak.' : 'Lembur ditolak.')
    cancelReject()
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menolak pengajuan.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-col gap-space-2xs pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Modul SDM &amp; HR</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Persetujuan Cuti, Izin &amp; Lembur</h1>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm text-on-error-container">{{ error }}</p>

    <div class="grid grid-cols-3 gap-space-xs">
      <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'leaves' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'leaves'">Cuti ({{ leaves.length }})</button>
      <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'overtimes' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'overtimes'">Lembur ({{ overtimes.length }})</button>
      <button type="button" :class="['min-h-[44px] rounded-xl font-label-lg', tab === 'types' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'types'">Jenis Cuti ({{ leaveTypes.length }})</button>
    </div>

    <section v-if="tab === 'leaves'" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!leaves.length && !loading" class="text-sm text-on-surface-variant">Belum ada pengajuan cuti.</p>
      <div v-for="l in leaves" :key="l.id" class="flex flex-col gap-2 border-b border-surface-container pb-space-sm last:border-0">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div>
            <p class="font-label-lg font-bold text-on-surface">{{ l.employee?.name }} • {{ l.leave_type?.name }} ({{ l.days_count }} hari kerja)</p>
            <p class="text-xs text-on-surface-variant">{{ formatDateShort(l.start_date) }} s.d. {{ formatDateShort(l.end_date) }} • {{ l.employee?.branch }} • {{ l.reason }}</p>
          </div>
          <span class="rounded-full bg-surface-container px-2.5 py-0.5 text-xs font-bold uppercase">{{ l.status }}</span>
        </div>
        <div v-if="l.has_session_conflict" class="rounded-xl border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-900">
          <b>Bentrok Jadwal Mengajar ({{ l.conflict_sessions_count }} sesi):</b>
          <span v-for="s in l.conflict_sessions || []" :key="s.id" class="ml-2 inline-block rounded bg-amber-100 px-1.5 py-0.5">{{ formatDateShort(s.date) }} {{ s.start_time }} ({{ s.class_group }})</span>
        </div>
        <div v-if="l.status === 'pending'" class="flex flex-col gap-2">
          <div v-if="rejecting.kind === 'leave' && rejecting.id === l.id" class="flex flex-wrap gap-2">
            <input v-model="rejecting.note" type="text" placeholder="Tulis alasan penolakan..." class="min-h-[40px] flex-1 rounded-xl border border-red-300 px-3 text-sm" />
            <button type="button" class="min-h-[40px] rounded-xl bg-red-600 px-4 py-1.5 text-xs font-bold text-white" @click="confirmReject">Kirim Penolakan</button>
            <button type="button" class="min-h-[40px] rounded-xl border border-outline-variant px-3 py-1.5 text-xs font-semibold" @click="cancelReject">Batal</button>
          </div>
          <div v-else class="flex gap-2">
            <button type="button" class="min-h-[40px] rounded-xl bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white hover:bg-emerald-700" @click="approveItem('leave', l.id)">Setujui</button>
            <button type="button" class="min-h-[40px] rounded-xl border border-red-300 px-4 py-1.5 text-xs font-bold text-red-700 hover:bg-red-50" @click="startReject('leave', l.id)">Tolak</button>
          </div>
        </div>
        <div v-else-if="l.status === 'approved'" class="flex gap-2">
          <button type="button" class="min-h-[36px] rounded-xl border border-red-200 bg-red-50 px-3 text-xs font-bold text-red-700 hover:bg-red-100" @click="cancelApprovedLeave(l)">
            Batalkan Cuti &amp; Kembalikan Saldo
          </button>
        </div>
      </div>
    </section>

    <section v-if="tab === 'overtimes'" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!overtimes.length && !loading" class="text-sm text-on-surface-variant">Belum ada pengajuan lembur.</p>
      <div v-for="o in overtimes" :key="o.id" class="flex flex-col gap-2 border-b border-surface-container pb-space-sm last:border-0">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <p class="font-label-lg font-bold text-on-surface">{{ o.employee?.name }} • {{ formatDateShort(o.date) }} ({{ o.start_time }}–{{ o.end_time }}, {{ o.duration_hours }} jam)</p>
            <p class="text-xs text-on-surface-variant">{{ o.employee?.branch }} • {{ o.reason }}</p>
          </div>
          <span class="rounded-full bg-surface-container px-2.5 py-0.5 text-xs font-bold uppercase">{{ o.status }}</span>
        </div>
        <div v-if="o.status === 'pending'">
          <div v-if="rejecting.kind === 'overtime' && rejecting.id === o.id" class="flex flex-wrap gap-2">
            <input v-model="rejecting.note" type="text" placeholder="Tulis alasan penolakan lembur..." class="min-h-[40px] flex-1 rounded-xl border border-red-300 px-3 text-sm" />
            <button type="button" class="min-h-[40px] rounded-xl bg-red-600 px-4 py-1.5 text-xs font-bold text-white" @click="confirmReject">Kirim Penolakan</button>
            <button type="button" class="min-h-[40px] rounded-xl border border-outline-variant px-3 py-1.5 text-xs font-semibold" @click="cancelReject">Batal</button>
          </div>
          <div v-else class="flex gap-2">
            <button type="button" class="min-h-[40px] rounded-xl bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white" @click="approveItem('overtime', o.id)">Setujui</button>
            <button type="button" class="min-h-[40px] rounded-xl border border-red-300 px-4 py-1.5 text-xs font-bold text-red-700" @click="startReject('overtime', o.id)">Tolak</button>
          </div>
        </div>
      </div>
    </section>

    <section v-if="tab === 'types'" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <b class="text-sm text-on-surface">Master Jenis Cuti</b>
        <label v-if="auth.isManagement" class="flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-blue-700"><input v-model="manualLeaveCode" type="checkbox" /> <span>Kode Manual (Management)</span></label>
      </div>
      <form class="grid grid-cols-1 gap-space-xs sm:grid-cols-4" @submit.prevent="saveType">
        <input v-model="typeForm.name" required placeholder="Nama Jenis Cuti" class="sm:col-span-2" :class="inputCls" />
        <input v-model.number="typeForm.default_annual_quota" type="number" min="0" placeholder="Kuota/thn" :class="inputCls" />
        <button type="submit" class="min-h-[44px] rounded-xl bg-primary-container px-space-md py-2 font-label-lg text-on-primary">Tambah</button>
        <input v-if="manualLeaveCode && auth.isManagement" v-model="typeForm.code" placeholder="Kode manual (kosongkan = LV-01)" class="uppercase sm:col-span-2" :class="inputCls" />
        <p v-else class="text-[11px] text-emerald-700 sm:col-span-4">✓ Kode jenis cuti dibuat otomatis oleh sistem.</p>
      </form>
      <div v-for="t in leaveTypes" :key="t.id" class="flex items-center justify-between rounded-xl bg-surface-container-low px-space-md py-2 text-sm">
        <span><b>{{ t.name }}</b> ({{ t.code }})</span>
        <span class="text-xs text-on-surface-variant">Kuota: {{ t.default_annual_quota }} hr • {{ t.is_paid ? 'Dibayar' : 'Tanpa bayar' }}</span>
      </div>
    </section>
  </div>
</template>
