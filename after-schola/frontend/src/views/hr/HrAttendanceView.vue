<script setup>
// HR Shift, Branch Geofencing & Daily Staff Attendance Monitoring.
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { formatDateShort, todayWib, unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const manualShiftCode = ref(false)
const loading = ref(true)
const error = ref('')
const shifts = ref([])
const branches = ref([])
const attendances = ref([])
const summary = ref({ total: 0, hadir: 0, terlambat: 0, outside_geofence: 0 })

const shiftForm = reactive({ branch_id: '', code: '', name: '', start_time: '08:00', end_time: '17:00', late_tolerance_minutes: 15 })
const today = todayWib()
const fourteenDaysAgo = new Date(Date.now() - 14 * 86400000 + 7 * 3600000).toISOString().slice(0, 10)
const filters = reactive({ from: fourteenDaysAgo, to: today, outside_only: false })
const inputCls = 'min-h-[44px] w-full rounded-xl border border-outline-variant bg-white px-space-sm py-2 font-body-md text-on-surface'

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [s, b, a] = await Promise.all([
      api.get('/hr/shifts'),
      api.get('/hr/geofence-branches'),
      api.get('/hr/attendances', { params: { from: filters.from, to: filters.to, outside_only: filters.outside_only ? 1 : undefined } }),
    ])
    shifts.value = unwrap(s.data)
    branches.value = unwrap(b.data).map((br) => ({ ...br }))
    attendances.value = unwrap(a.data)
    if (a.data.summary) summary.value = a.data.summary
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat data absensi & shift.')
  } finally {
    loading.value = false
  }
}

async function saveShift() {
  try {
    const payload = {
      name: shiftForm.name.trim(),
      start_time: shiftForm.start_time,
      end_time: shiftForm.end_time,
      late_tolerance_minutes: Number(shiftForm.late_tolerance_minutes || 0),
      branch_id: shiftForm.branch_id ? Number(shiftForm.branch_id) : null,
    }
    if (manualShiftCode.value && auth.isManagement && shiftForm.code.trim()) {
      payload.code = shiftForm.code.trim().toUpperCase()
    }
    await api.post('/hr/shifts', payload)
    Object.assign(shiftForm, { code: '', name: '' })
    toast.success('Shift kerja ditambahkan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan shift.'))
  }
}

async function saveGeofence(b) {
  try {
    await api.put('/hr/branches/' + b.id + '/geofence', {
      latitude: b.latitude === '' || b.latitude === null ? null : Number(b.latitude),
      longitude: b.longitude === '' || b.longitude === null ? null : Number(b.longitude),
      geofence_radius_meters: Number(b.geofence_radius_meters || 150),
    })
    toast.success('Geofence cabang ' + b.name + ' diperbarui.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memperbarui geofence cabang.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-lg pb-space-3xl">
    <div class="flex flex-col gap-space-2xs pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Modul SDM &amp; HR</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Absensi Staf, Shift &amp; Geofencing</h1>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ error }}</p>

    <section class="grid grid-cols-2 gap-space-sm lg:grid-cols-4">
      <div class="rounded-2xl bg-surface-container-lowest p-space-md shadow-sm"><span class="text-xs font-semibold text-on-surface-variant">Total Record</span><p class="font-headline-md font-bold">{{ summary.total }}</p></div>
      <div class="rounded-2xl bg-surface-container-lowest p-space-md shadow-sm"><span class="text-xs font-semibold text-on-surface-variant">Tepat Waktu</span><p class="font-headline-md font-bold text-emerald-700">{{ summary.hadir }}</p></div>
      <div class="rounded-2xl bg-surface-container-lowest p-space-md shadow-sm"><span class="text-xs font-semibold text-on-surface-variant">Terlambat</span><p class="font-headline-md font-bold text-amber-700">{{ summary.terlambat }}</p></div>
      <div class="rounded-2xl bg-surface-container-lowest p-space-md shadow-sm"><span class="text-xs font-semibold text-on-surface-variant">Luar Geofence</span><p class="font-headline-md font-bold text-red-700">{{ summary.outside_geofence }}</p></div>
    </section>

    <div class="grid grid-cols-1 gap-space-lg lg:grid-cols-2">
      <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="font-headline-sm font-bold text-on-surface">Master Shift Kerja</h2>
          <label v-if="auth.isManagement" class="flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-blue-700"><input v-model="manualShiftCode" type="checkbox" /> <span>Kode Manual (Management)</span></label>
        </div>
        <form class="grid grid-cols-1 gap-space-xs sm:grid-cols-2" @submit.prevent="saveShift">
          <input v-model="shiftForm.name" required placeholder="Nama Shift (mis. Shift Pagi)" class="sm:col-span-2" :class="inputCls" />
          <input v-if="manualShiftCode && auth.isManagement" v-model="shiftForm.code" placeholder="Kode manual (kosongkan = SHF-01)" class="uppercase sm:col-span-2" :class="inputCls" />
          <p v-else class="text-[11px] text-emerald-700 sm:col-span-2">✓ Kode shift dibuat otomatis oleh sistem.</p>
          <input v-model="shiftForm.start_time" type="time" required :class="inputCls" />
          <input v-model="shiftForm.end_time" type="time" required :class="inputCls" />
          <input v-model.number="shiftForm.late_tolerance_minutes" type="number" min="0" max="180" placeholder="Toleransi (menit)" :class="inputCls" />
          <select v-model="shiftForm.branch_id" :class="inputCls"><option value="">Semua Cabang (Global)</option><option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option></select>
          <button type="submit" class="min-h-[44px] rounded-xl bg-primary-container px-space-md py-2 font-label-lg text-on-primary sm:col-span-2">Tambah Shift</button>
        </form>
        <div v-for="s in shifts" :key="s.id" class="flex items-center justify-between rounded-xl bg-surface-container-low px-space-md py-2 text-sm">
          <span><b>{{ s.name }}</b> ({{ s.code }}) • {{ s.start_time }}–{{ s.end_time }}</span>
          <span class="text-xs text-on-surface-variant">Toleransi {{ s.late_tolerance_minutes }}m</span>
        </div>
      </section>

      <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm font-bold text-on-surface">Titik Koordinat &amp; Radius Cabang</h2>
        <div v-for="b in branches" :key="b.id" class="flex flex-col gap-2 rounded-xl bg-surface-container-low p-space-sm">
          <b class="text-sm text-on-surface">{{ b.name }} ({{ b.code }})</b>
          <div class="grid grid-cols-3 gap-2">
            <input v-model="b.latitude" type="number" step="0.000001" placeholder="Latitude" :class="inputCls" />
            <input v-model="b.longitude" type="number" step="0.000001" placeholder="Longitude" :class="inputCls" />
            <input v-model.number="b.geofence_radius_meters" type="number" min="30" max="5000" placeholder="Radius (m)" :class="inputCls" />
          </div>
          <button type="button" class="min-h-[40px] self-end rounded-lg bg-primary-container px-3 py-1.5 text-xs font-bold text-on-primary" @click="saveGeofence(b)">Simpan Geofence</button>
        </div>
      </section>
    </div>

    <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-headline-sm font-bold text-on-surface">Log Absensi Staf</h2>
        <div class="flex flex-wrap items-center gap-2">
          <input v-model="filters.from" type="date" class="min-h-[40px] rounded-lg border border-outline-variant px-2 text-sm" @change="load" />
          <input v-model="filters.to" type="date" class="min-h-[40px] rounded-lg border border-outline-variant px-2 text-sm" @change="load" />
          <label class="flex items-center gap-1.5 text-xs font-semibold"><input v-model="filters.outside_only" type="checkbox" @change="load" /> Hanya luar radius</label>
        </div>
      </div>
      <p v-if="!attendances.length && !loading" class="text-sm text-on-surface-variant">Belum ada data absensi pada rentang ini.</p>
      <div v-for="a in attendances" :key="a.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-container py-2.5 last:border-0">
        <div>
          <p class="font-label-md font-bold text-on-surface">{{ a.employee?.name }} ({{ a.employee?.employee_code }}) • {{ formatDateShort(a.date) }}</p>
          <p class="text-xs text-on-surface-variant">{{ a.branch?.name }} • {{ a.clock_in_at || '-' }} – {{ a.clock_out_at || '-' }} • {{ a.work_mode }}<template v-if="a.clock_in_distance_meters !== null"> • {{ a.clock_in_distance_meters }} m</template></p>
        </div>
        <div class="flex items-center gap-1.5">
          <span v-if="a.is_outside_geofence" class="rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-bold text-red-700">Luar Radius</span>
          <span class="rounded-full bg-surface-container px-2.5 py-0.5 text-xs font-bold uppercase text-on-surface">{{ a.status }}</span>
        </div>
      </div>
    </section>
  </div>
</template>
