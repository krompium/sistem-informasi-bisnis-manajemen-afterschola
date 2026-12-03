<script setup>
// Employee Self-Service (ESS): attendance, leave, overtime, reimbursements & finalized PDF payslips.
import { computed, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { confirmDialog, toast } from '@/lib/feedback'
import { compressImage } from '@/lib/imageCompress'
import { formatDateShort, formatRupiah, todayWib } from '@/lib/format'

const loading = ref(true)
const error = ref('')
const data = ref(null)
const tab = ref('attendance')

const clockForm = reactive({ work_mode: 'onsite', note: '', latitude: null, longitude: null, photo: null })
const gpsLoading = ref(false)
const clockBusy = ref(false)

const today = todayWib()
const leaveForm = reactive({ leave_type_id: '', start_date: today, end_date: today, reason: '', attachment: null })
const leaveBusy = ref(false)
const lastConflictWarning = ref([])

const otForm = reactive({ date: today, start_time: '17:00', end_time: '19:00', reason: '' })
const otBusy = ref(false)

const reimbForm = reactive({ category: 'transport', expense_date: today, amount: '', description: '', receipt: null })
const reimbBusy = ref(false)

const inputCls = 'min-h-[44px] w-full rounded-xl border border-outline-variant bg-white px-space-sm py-2 font-body-md text-on-surface'
const unclosedPastAttendance = computed(() => {
  const curToday = String(data.value?.today || today)
  return (data.value?.recent_attendances || []).find(
    (a) => a.date && String(a.date) < curToday && a.clock_in_at && !a.clock_out_at,
  ) || null
})
const selectedLeaveType = computed(() => (data.value?.leave_types || []).find((t) => Number(t.id) === Number(leaveForm.leave_type_id)) || null)
const leaveRequiresAttachment = computed(() => Boolean(selectedLeaveType.value?.requires_attachment))
const STATUS_TONE = { pending: 'bg-amber-100 text-amber-800', approved: 'bg-emerald-100 text-emerald-800', paid: 'bg-blue-100 text-blue-800', finalized: 'bg-blue-100 text-blue-800', rejected: 'bg-red-100 text-red-700', cancelled: 'bg-slate-200 text-slate-700', hadir: 'bg-emerald-100 text-emerald-800', terlambat: 'bg-amber-100 text-amber-800' }

async function load() {
  loading.value = true
  error.value = ''
  try {
    const res = await api.get('/ess/overview')
    data.value = res.data.data
    if (data.value?.leave_types?.length && !leaveForm.leave_type_id) {
      leaveForm.leave_type_id = data.value.leave_types[0].id
    }
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat Portal Karyawan.')
  } finally {
    loading.value = false
  }
}

function captureGps() {
  if (!navigator.geolocation) { toast.error('Perangkat tidak mendukung GPS.'); return }
  gpsLoading.value = true
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      clockForm.latitude = Number(pos.coords.latitude.toFixed(6))
      clockForm.longitude = Number(pos.coords.longitude.toFixed(6))
      gpsLoading.value = false
      toast.success('Lokasi GPS berhasil diambil.')
    },
    () => {
      gpsLoading.value = false
      toast.error('Gagal mengambil lokasi GPS. Izinkan akses lokasi di browser.')
    },
    { enableHighAccuracy: true, timeout: 10000 },
  )
}

async function onClockPhoto(event) {
  const raw = event.target.files?.[0] ?? null
  if (!raw) { clockForm.photo = null; return }
  clockForm.photo = await compressImage(raw)
}

async function submitClockIn() {
  if (!clockForm.photo) { toast.error('Foto kehadiran wajib diunggah.'); return }
  if (clockForm.work_mode === 'onsite' && (clockForm.latitude === null || clockForm.longitude === null)) {
    toast.error('Klik Ambil Lokasi GPS terlebih dahulu untuk absensi Onsite.')
    return
  }
  clockBusy.value = true
  try {
    const fd = new FormData()
    fd.append('work_mode', clockForm.work_mode)
    fd.append('photo', clockForm.photo)
    if (clockForm.latitude !== null) fd.append('latitude', String(clockForm.latitude))
    if (clockForm.longitude !== null) fd.append('longitude', String(clockForm.longitude))
    if (clockForm.note.trim()) fd.append('note', clockForm.note.trim())
    await api.post('/ess/clock-in', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    clockForm.photo = null; clockForm.note = ''
    toast.success('Clock-in berhasil dicatat!')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal melakukan clock-in.'))
  } finally {
    clockBusy.value = false
  }
}

async function submitClockOut() {
  clockBusy.value = true
  try {
    await api.post('/ess/clock-out', { latitude: clockForm.latitude, longitude: clockForm.longitude })
    toast.success('Clock-out berhasil dicatat!')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal melakukan clock-out.'))
  } finally {
    clockBusy.value = false
  }
}

async function submitLeave() {
  if (leaveRequiresAttachment.value && !leaveForm.attachment) {
    toast.error('Lampiran (mis. surat dokter) wajib diunggah untuk jenis izin ini.')
    return
  }
  leaveBusy.value = true
  lastConflictWarning.value = []
  try {
    const fd = new FormData()
    fd.append('leave_type_id', String(leaveForm.leave_type_id))
    fd.append('start_date', leaveForm.start_date)
    fd.append('end_date', leaveForm.end_date)
    fd.append('reason', leaveForm.reason.trim())
    if (leaveForm.attachment) fd.append('attachment', leaveForm.attachment)
    const res = await api.post('/ess/leaves', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    lastConflictWarning.value = res.data.data?.conflict_sessions || []
    leaveForm.reason = ''; leaveForm.attachment = null
    toast.success('Pengajuan cuti/izin terkirim ke HR.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengajukan cuti/izin.'))
  } finally {
    leaveBusy.value = false
  }
}

function canCancelLeave(l) {
  if (l.status === 'pending') return true
  if (l.status === 'approved' && l.start_date && String(l.start_date) > today) return true
  return false
}

async function cancelLeave(id) {
  if (!(await confirmDialog('Batalkan pengajuan cuti ini?', { title: 'Batalkan Cuti', confirmText: 'Ya, batalkan', danger: true }))) return
  try {
    await api.post('/ess/leaves/' + id + '/cancel')
    toast.success('Pengajuan cuti dibatalkan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal membatalkan cuti.'))
  }
}

async function submitOvertime() {
  otBusy.value = true
  try {
    await api.post('/ess/overtimes', { ...otForm, reason: otForm.reason.trim() })
    otForm.reason = ''
    toast.success('Pengajuan lembur terkirim ke HR.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengajukan lembur.'))
  } finally {
    otBusy.value = false
  }
}

async function cancelOvertime(id) {
  if (!(await confirmDialog('Batalkan pengajuan lembur ini?', { title: 'Batalkan Lembur', confirmText: 'Ya, batalkan', danger: true }))) return
  try {
    await api.post('/ess/overtimes/' + id + '/cancel')
    toast.success('Pengajuan lembur dibatalkan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal membatalkan lembur.'))
  }
}

async function cancelReimbursement(id) {
  if (!(await confirmDialog('Batalkan klaim reimbursement ini?', { title: 'Batalkan Klaim', confirmText: 'Ya, batalkan', danger: true }))) return
  try {
    await api.post('/ess/reimbursements/' + id + '/cancel')
    toast.success('Klaim reimbursement dibatalkan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal membatalkan klaim.'))
  }
}

async function submitReimbursement() {
  if (!reimbForm.receipt) { toast.error('Struk / bukti pembayaran wajib diunggah.'); return }
  reimbBusy.value = true
  try {
    const fd = new FormData()
    fd.append('category', reimbForm.category)
    fd.append('expense_date', reimbForm.expense_date)
    fd.append('amount', String(reimbForm.amount))
    fd.append('description', reimbForm.description.trim())
    fd.append('receipt', reimbForm.receipt)
    await api.post('/ess/reimbursements', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    Object.assign(reimbForm, { amount: '', description: '', receipt: null })
    toast.success('Klaim reimbursement terkirim ke HR.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengirim klaim reimbursement.'))
  } finally {
    reimbBusy.value = false
  }
}

async function downloadPayslip(item) {
  try {
    const res = await api.get('/ess/payslips/' + item.id + '/pdf', { responseType: 'blob' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(res.data)
    link.download = 'slip-gaji-' + (item.period_month || item.id) + '.pdf'
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengunduh slip gaji.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="mx-auto flex w-full max-w-4xl flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-col gap-space-2xs pt-space-xl">
      <span class="font-label-sm text-label-sm font-semibold uppercase tracking-widest text-secondary">Employee Self-Service</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Portal Karyawan</h1>
      <p class="font-body-md text-body-md text-on-surface-variant">Absensi harian berbasis lokasi cabang, saldo cuti, lembur, reimbursement, dan slip gaji PDF.</p>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ error }}</p>
    <div v-else-if="loading" class="h-36 animate-pulse rounded-2xl bg-surface-container"></div>
    <div v-else-if="data && !data.has_profile" class="rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p class="font-body-md text-on-surface-variant">{{ data.message }}</p>
    </div>

    <template v-else-if="data">
      <section class="flex flex-wrap items-center justify-between gap-space-sm rounded-2xl bg-surface-container-lowest p-space-md shadow-sm">
        <div>
          <p class="font-label-lg font-bold text-on-surface">{{ data.employee.employee_code }} • {{ data.employee.position || 'Karyawan' }}</p>
          <p class="font-body-sm text-on-surface-variant">{{ data.employee.branch.name }} • Shift: {{ data.employee.shift ? `${data.employee.shift.name} (${data.employee.shift.start_time}–${data.employee.shift.end_time})` : 'Fleksibel' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <span v-for="b in data.leave_balances" :key="b.leave_type_id" class="rounded-full bg-primary-fixed px-3 py-1 font-label-sm font-bold text-primary">
            {{ b.leave_type.name }}: {{ b.remaining_days }}/{{ b.allocated_days }} hr
          </span>
        </div>
      </section>

      <div class="grid grid-cols-2 gap-space-xs sm:grid-cols-6">
        <button type="button" :class="['min-h-[44px] rounded-xl font-label-md font-bold', tab === 'attendance' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'attendance'">Absensi</button>
        <button type="button" :class="['min-h-[44px] rounded-xl font-label-md font-bold', tab === 'leave' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'leave'">Cuti &amp; Izin</button>
        <button type="button" :class="['min-h-[44px] rounded-xl font-label-md font-bold', tab === 'overtime' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'overtime'">Lembur</button>
        <button type="button" :class="['min-h-[44px] rounded-xl font-label-md font-bold', tab === 'reimbursement' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'reimbursement'">Reimbursement</button>
        <button type="button" :class="['min-h-[44px] rounded-xl font-label-md font-bold', tab === 'payslips' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'payslips'">Slip Gaji</button>
        <button type="button" :class="['min-h-[44px] rounded-xl font-label-md font-bold', tab === 'kpi' ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-on-surface']" @click="tab = 'kpi'">KPI Saya</button>
      </div>

      <!-- Ringkasan Sesi Mengajar & Estimasi Honor (khusus Mitra Trainer / Trainer) -->
      <section v-if="data.employee.employment_type === 'mitra_trainer' || (data.teaching_summary?.total_sessions > 0)" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-blue-200 bg-blue-50/70 p-space-md">
        <div>
          <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-[11px] font-bold uppercase text-blue-800">{{ data.employee.employment_type === 'mitra_trainer' ? 'Mode Mitra Trainer' : 'Ringkasan Mengajar' }} • {{ data.teaching_summary?.month }}</span>
          <p class="mt-1 font-label-lg font-bold text-[#0B2A5B]">{{ data.teaching_summary?.total_sessions ?? 0 }} Sesi Mengajar Bulan Ini</p>
          <p class="text-xs text-slate-600">Utama: {{ data.teaching_summary?.sessions_utama ?? 0 }} • Asisten: {{ data.teaching_summary?.sessions_asisten ?? 0 }} • Pengganti: {{ data.teaching_summary?.sessions_pengganti ?? 0 }}</p>
        </div>
        <div class="text-right">
          <span class="block text-[11px] font-semibold text-slate-500">Estimasi Honor Sesi</span>
          <b class="text-lg font-extrabold text-emerald-700">{{ formatRupiah(data.teaching_summary?.estimated_honor ?? 0) }}</b>
        </div>
      </section>

      <!-- Tab Absensi -->
      <section v-if="tab === 'attendance'" class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div
          v-if="unclosedPastAttendance"
          class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950"
          role="status"
        >
          <b>Pengingat Lupa Clock-Out:</b> Absensi Anda pada tanggal <b>{{ formatDateShort(unclosedPastAttendance.date) }}</b> (masuk {{ unclosedPastAttendance.clock_in_at }}) belum memiliki jam pulang (Clock-Out). Hubungi HR jika perlu koreksi — Anda tetap dapat melakukan Clock-In hari ini.
        </div>
        <div v-if="data.today_attendance" class="flex flex-col gap-space-sm rounded-xl bg-emerald-50/70 p-space-md">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <p class="font-label-lg font-bold text-emerald-900">Absensi Hari Ini ({{ formatDateShort(data.today) }})</p>
              <p class="font-body-sm text-emerald-800">Masuk: <b>{{ data.today_attendance.clock_in_at }}</b> • Pulang: <b>{{ data.today_attendance.clock_out_at || 'Belum' }}</b> • Mode: {{ data.today_attendance.work_mode }}</p>
            </div>
            <span :class="['rounded-full px-3 py-0.5 text-xs font-bold uppercase', STATUS_TONE[data.today_attendance.status] || 'bg-slate-200']">{{ data.today_attendance.status }}</span>
          </div>
          <button v-if="!data.today_attendance.clock_out_at" type="button" :disabled="clockBusy" class="min-h-[44px] self-start rounded-xl bg-primary-container px-space-lg py-2 font-label-lg text-on-primary disabled:opacity-60" @click="submitClockOut">
            {{ clockBusy ? 'Menyimpan…' : 'Clock-Out Sekarang' }}
          </button>
        </div>

        <form v-else class="flex flex-col gap-space-sm" @submit.prevent="submitClockIn">
          <h2 class="font-headline-sm font-bold text-on-surface">Clock-In Hari Ini</h2>
          <div class="grid grid-cols-1 gap-space-xs sm:grid-cols-3">
            <select v-model="clockForm.work_mode" :class="inputCls">
              <option value="onsite">Onsite (Cabang)</option>
              <option value="wfh">WFH</option>
              <option value="dinas_luar">Dinas Luar</option>
            </select>
            <button type="button" :disabled="gpsLoading" class="min-h-[44px] rounded-xl border border-outline-variant px-space-sm py-2 font-label-md font-semibold text-primary hover:bg-surface-container-low" @click="captureGps">
              {{ gpsLoading ? 'Mengambil GPS…' : (clockForm.latitude !== null ? `GPS: ${clockForm.latitude}, ${clockForm.longitude}` : 'Ambil Lokasi GPS') }}
            </button>
            <input type="file" accept="image/jpeg,image/png" capture="user" required :class="inputCls" @change="onClockPhoto" />
          </div>
          <input v-model="clockForm.note" type="text" placeholder="Keterangan (wajib jika WFH / Dinas Luar)" :class="inputCls" />
          <button type="submit" :disabled="clockBusy" class="min-h-[48px] self-start rounded-xl bg-primary-container px-space-lg py-2.5 font-label-lg text-on-primary shadow-sm disabled:opacity-60">
            {{ clockBusy ? 'Mengirim…' : 'Clock-In Sekarang' }}
          </button>
        </form>

        <div class="border-t border-surface-container pt-space-sm">
          <h3 class="mb-space-xs font-label-lg font-bold text-on-surface">Riwayat 15 Hari Terakhir</h3>
          <p v-if="!data.recent_attendances.length" class="font-body-sm text-on-surface-variant">Belum ada riwayat absensi.</p>
          <div v-for="a in data.recent_attendances" :key="a.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-container py-2 last:border-0">
            <div>
              <p class="font-label-md font-semibold text-on-surface">{{ formatDateShort(a.date) }} • {{ a.clock_in_at || '-' }} – {{ a.clock_out_at || '-' }}</p>
              <p class="font-body-sm text-on-surface-variant">{{ a.work_mode }}<template v-if="a.clock_in_distance_meters !== null"> • {{ a.clock_in_distance_meters }} m</template></p>
            </div>
            <span :class="['rounded-full px-2.5 py-0.5 text-xs font-bold uppercase', STATUS_TONE[a.status] || 'bg-slate-200']">{{ a.status }}</span>
          </div>
        </div>
      </section>

      <!-- Tab Cuti & Izin -->
      <section v-if="tab === 'leave'" class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <form class="flex flex-col gap-space-sm" @submit.prevent="submitLeave">
          <h2 class="font-headline-sm font-bold text-on-surface">Ajukan Cuti / Izin</h2>
          <p class="rounded-xl bg-blue-50 px-3 py-2 text-xs text-blue-900">
            <b>Info Hari Kerja:</b> Pemotongan saldo cuti dihitung berdasarkan <b>hari kerja saja</b> — hari Minggu dan tanggal merah (Hari Libur Nasional/Cabang) otomatis tidak mengurangi kuota cuti Anda.
          </p>
          <div class="grid grid-cols-1 gap-space-xs sm:grid-cols-3">
            <select v-model="leaveForm.leave_type_id" required :class="inputCls">
              <option v-for="t in data.leave_types" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>
            <input v-model="leaveForm.start_date" type="date" required :class="inputCls" />
            <input v-model="leaveForm.end_date" type="date" required :class="inputCls" />
          </div>
          <textarea v-model="leaveForm.reason" rows="2" required placeholder="Alasan pengajuan cuti/izin" :class="inputCls"></textarea>
          <label class="flex flex-col gap-1 text-xs font-semibold text-on-surface-variant">
            <span>Lampiran Pendukung {{ leaveRequiresAttachment ? '(WAJIB untuk jenis izin ini, mis. Surat Dokter)' : '(Opsional)' }}</span>
            <input type="file" accept=".pdf,image/jpeg,image/png" :required="leaveRequiresAttachment" :class="inputCls" @change="leaveForm.attachment = $event.target.files?.[0] || null" />
          </label>
          <button type="submit" :disabled="leaveBusy" class="min-h-[44px] self-start rounded-xl bg-primary-container px-space-lg py-2 font-label-lg text-on-primary disabled:opacity-60">Kirim Pengajuan</button>
        </form>
        <div v-if="lastConflictWarning.length" class="rounded-xl border border-amber-300 bg-amber-50 p-space-sm text-sm text-amber-900">
          <b>Perhatian Jadwal Mengajar:</b> Ada {{ lastConflictWarning.length }} sesi kelas pada tanggal cuti Anda yang perlu dicarikan trainer pengganti.
        </div>
        <div class="border-t border-surface-container pt-space-sm">
          <div v-for="l in data.leave_requests" :key="l.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-container py-2.5 last:border-0">
            <div>
              <p class="font-label-md font-semibold text-on-surface">{{ l.leave_type?.name }} • {{ formatDateShort(l.start_date) }} s.d. {{ formatDateShort(l.end_date) }} ({{ l.days_count }} hr)</p>
              <p class="font-body-sm text-on-surface-variant">{{ l.reason }}<template v-if="l.review_note"> — Catatan HR: {{ l.review_note }}</template></p>
            </div>
            <div class="flex items-center gap-2">
              <span :class="['rounded-full px-2.5 py-0.5 text-xs font-bold uppercase', STATUS_TONE[l.status] || 'bg-slate-200']">{{ l.status }}</span>
              <button v-if="canCancelLeave(l)" type="button" class="rounded-lg px-2 py-1 text-xs font-semibold text-error" @click="cancelLeave(l.id)">{{ l.status === 'approved' ? 'Batalkan & Kembalikan Saldo' : 'Batal' }}</button>
            </div>
          </div>
        </div>
      </section>

      <!-- Tab Lembur -->
      <section v-if="tab === 'overtime'" class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <form class="flex flex-col gap-space-sm" @submit.prevent="submitOvertime">
          <h2 class="font-headline-sm font-bold text-on-surface">Ajukan Lembur</h2>
          <div class="grid grid-cols-1 gap-space-xs sm:grid-cols-3">
            <input v-model="otForm.date" type="date" required :class="inputCls" />
            <input v-model="otForm.start_time" type="time" required :class="inputCls" />
            <input v-model="otForm.end_time" type="time" required :class="inputCls" />
          </div>
          <textarea v-model="otForm.reason" rows="2" required placeholder="Pekerjaan lembur" :class="inputCls"></textarea>
          <button type="submit" :disabled="otBusy" class="min-h-[44px] self-start rounded-xl bg-primary-container px-space-lg py-2 font-label-lg text-on-primary disabled:opacity-60">Kirim Lembur</button>
        </form>
        <div class="border-t border-surface-container pt-space-sm">
          <div v-for="o in data.overtime_requests" :key="o.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-container py-2.5 last:border-0">
            <div>
              <p class="font-label-md font-semibold text-on-surface">{{ formatDateShort(o.date) }} • {{ o.start_time }}–{{ o.end_time }} ({{ o.duration_hours }} jam)</p>
              <p class="font-body-sm text-on-surface-variant">{{ o.reason }}</p>
            </div>
            <div class="flex items-center gap-2">
              <span :class="['rounded-full px-2.5 py-0.5 text-xs font-bold uppercase', STATUS_TONE[o.status] || 'bg-slate-200']">{{ o.status }}</span>
              <button v-if="o.status === 'pending'" type="button" class="rounded-lg px-2 py-1 text-xs font-semibold text-error" @click="cancelOvertime(o.id)">Batal</button>
            </div>
          </div>
        </div>
      </section>

      <!-- Tab Reimbursement -->
      <section v-if="tab === 'reimbursement'" class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <form class="flex flex-col gap-space-sm" @submit.prevent="submitReimbursement">
          <h2 class="font-headline-sm font-bold text-on-surface">Ajukan Klaim Reimbursement</h2>
          <div class="grid grid-cols-1 gap-space-xs sm:grid-cols-3">
            <select v-model="reimbForm.category" :class="inputCls">
              <option value="transport">Transport</option>
              <option value="internet">Internet / Kuota</option>
              <option value="alat_mengajar">Alat Mengajar</option>
              <option value="operasional">Operasional</option>
              <option value="lainnya">Lainnya</option>
            </select>
            <input v-model="reimbForm.expense_date" type="date" required :class="inputCls" />
            <input v-model.number="reimbForm.amount" type="number" min="1000" required placeholder="Nominal (Rp)" :class="inputCls" />
          </div>
          <textarea v-model="reimbForm.description" rows="2" required placeholder="Keterangan pengeluaran" :class="inputCls"></textarea>
          <input type="file" accept=".pdf,image/jpeg,image/png" required :class="inputCls" @change="reimbForm.receipt = $event.target.files?.[0] || null" />
          <button type="submit" :disabled="reimbBusy" class="min-h-[44px] self-start rounded-xl bg-primary-container px-space-lg py-2 font-label-lg text-on-primary disabled:opacity-60">Kirim Klaim</button>
        </form>
        <div class="border-t border-surface-container pt-space-sm">
          <p v-if="!(data.reimbursements || []).length" class="text-sm text-on-surface-variant">Belum ada pengajuan reimbursement.</p>
          <div v-for="r in data.reimbursements || []" :key="r.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-container py-2.5 last:border-0">
            <div>
              <p class="font-label-md font-semibold text-on-surface">{{ formatRupiah(r.amount) }} • {{ r.category }} ({{ formatDateShort(r.expense_date) }})</p>
              <p class="font-body-sm text-on-surface-variant">{{ r.description }}</p>
            </div>
            <div class="flex items-center gap-2">
              <span :class="['rounded-full px-2.5 py-0.5 text-xs font-bold uppercase', STATUS_TONE[r.status] || 'bg-slate-200']">{{ r.status }}</span>
              <button v-if="r.status === 'pending'" type="button" class="rounded-lg px-2 py-1 text-xs font-semibold text-error" @click="cancelReimbursement(r.id)">Batal</button>
            </div>
          </div>
        </div>
      </section>

      <!-- Tab Slip Gaji -->
      <section v-if="tab === 'payslips'" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm font-bold text-on-surface">Slip Gaji &amp; Honor Saya</h2>
        <p v-if="!(data.payslips || []).length" class="text-sm text-on-surface-variant">Belum ada slip gaji yang diterbitkan.</p>
        <div v-for="p in data.payslips || []" :key="p.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-surface-container-low p-space-md">
          <div>
            <p class="font-label-lg font-bold text-on-surface">Periode {{ p.period_month }} • {{ formatRupiah(p.net_salary) }}</p>
            <p class="text-xs text-on-surface-variant">Bruto {{ formatRupiah(p.gross_income) }} • Potongan {{ formatRupiah(p.total_deductions) }} (PPh 21 {{ formatRupiah(p.pph21_amount) }})</p>
          </div>
          <button type="button" class="min-h-[42px] rounded-xl bg-primary-container px-4 text-xs font-bold text-on-primary" @click="downloadPayslip(p)">Unduh PDF</button>
        </div>
      </section>

      <!-- Tab KPI Saya -->
      <section v-if="tab === 'kpi'" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm font-bold text-on-surface">Hasil Penilaian Kinerja Saya</h2>
        <p v-if="!(data.performance_reviews || []).length" class="text-sm text-on-surface-variant">Belum ada penilaian kinerja yang difinalisasi.</p>
        <div v-for="r in data.performance_reviews || []" :key="r.id" class="flex flex-col gap-2 rounded-xl bg-surface-container-low p-space-md">
          <div class="flex items-center justify-between">
            <b>Periode {{ r.period_label }} • Skor Akhir: {{ r.final_score }}</b>
            <span class="rounded-full bg-primary-fixed px-2.5 py-0.5 text-xs font-bold uppercase text-primary">{{ r.rating }}</span>
          </div>
          <p v-if="r.strengths" class="text-xs text-on-surface-variant"><b>Kekuatan:</b> {{ r.strengths }}</p>
          <p v-if="r.improvements" class="text-xs text-on-surface-variant"><b>Pengembangan:</b> {{ r.improvements }}</p>
          <p v-if="r.goals" class="text-xs text-on-surface-variant"><b>Target:</b> {{ r.goals }}</p>
        </div>
      </section>
    </template>
  </div>
</template>
