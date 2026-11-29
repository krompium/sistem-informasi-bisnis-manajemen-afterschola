<script setup>
// Management Console for Branch Rooms, National Holidays & Make-Up Class Credits (/management/ruangan-libur).
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { formatDateShort, todayWib, unwrap } from '@/lib/format'

const tab = ref('rooms')
const rooms = ref([])
const holidays = ref([])
const credits = ref([])
const branches = ref([])
const upcomingSessions = ref([])
const roomForm = reactive({ branch_id: '', code: '', name: '', capacity: 12 })
const holidayForm = reactive({ branch_id: '', date: '', name: '' })
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 text-sm'

async function load() {
  try {
    const [r, h, m, o, s] = await Promise.all([
      api.get('/branch-rooms'),
      api.get('/holidays'),
      api.get('/makeup-credits'),
      api.get('/class-groups/options').catch(() => ({ data: { data: { branches: [] } } })),
      api.get('/class-sessions', { params: { from: todayWib(), per_page: 100 } }).catch(() => ({ data: { data: [] } })),
    ])
    rooms.value = unwrap(r.data)
    holidays.value = unwrap(h.data)
    credits.value = unwrap(m.data).map((c) => ({ ...c, makeup_session_id: c.makeup_session_id ?? '' }))
    branches.value = o.data?.data?.branches || []
    upcomingSessions.value = unwrap(s.data)
    if (branches.value.length && !roomForm.branch_id) roomForm.branch_id = branches.value[0].id
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memuat ruangan, libur & make-up class.'))
  }
}

async function addRoom() {
  try {
    await api.post('/branch-rooms', { ...roomForm, branch_id: Number(roomForm.branch_id) })
    Object.assign(roomForm, { code: '', name: '', capacity: 12 })
    toast.success('Ruangan cabang ditambahkan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan ruangan.'))
  }
}

async function deleteRoom(id) {
  try {
    await api.delete('/branch-rooms/' + id)
    toast.success('Ruangan dihapus.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menghapus ruangan.'))
  }
}

async function addHoliday() {
  try {
    await api.post('/holidays', { date: holidayForm.date, name: holidayForm.name.trim(), branch_id: holidayForm.branch_id ? Number(holidayForm.branch_id) : null })
    Object.assign(holidayForm, { date: '', name: '' })
    toast.success('Hari libur disimpan (generator sesi berulang otomatis melewatinya).')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan hari libur.'))
  }
}

async function deleteHoliday(id) {
  try {
    await api.delete('/holidays/' + id)
    toast.success('Hari libur dihapus.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menghapus hari libur.'))
  }
}

async function updateCredit(c) {
  try {
    const nextStatus = c.makeup_session_id && c.status === 'available' ? 'scheduled' : c.status
    await api.put('/makeup-credits/' + c.id, {
      status: nextStatus,
      makeup_session_id: c.makeup_session_id ? Number(c.makeup_session_id) : null,
      notes: c.notes || null,
    })
    c.status = nextStatus
    toast.success('Make-up class credit berhasil diperbarui.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memperbarui make-up credit.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Operasional Cabang</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Ruangan Lab, Hari Libur &amp; Make-Up Class</h1>
    </div>
    <div class="grid grid-cols-3 gap-2 sm:w-[460px]">
      <button type="button" :class="['min-h-[42px] rounded-xl text-xs font-bold', tab === 'rooms' ? 'bg-primary-container text-on-primary' : 'bg-surface-container']" @click="tab = 'rooms'">Ruangan ({{ rooms.length }})</button>
      <button type="button" :class="['min-h-[42px] rounded-xl text-xs font-bold', tab === 'holidays' ? 'bg-primary-container text-on-primary' : 'bg-surface-container']" @click="tab = 'holidays'">Hari Libur ({{ holidays.length }})</button>
      <button type="button" :class="['min-h-[42px] rounded-xl text-xs font-bold', tab === 'makeup' ? 'bg-primary-container text-on-primary' : 'bg-surface-container']" @click="tab = 'makeup'">Make-Up ({{ credits.length }})</button>
    </div>
    <section v-if="tab === 'rooms'" class="flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <form class="grid grid-cols-1 gap-2 sm:grid-cols-4" @submit.prevent="addRoom">
        <select v-model="roomForm.branch_id" required :class="inputCls"><option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option></select>
        <input v-model="roomForm.code" required placeholder="Kode (LAB-1)" :class="inputCls" />
        <input v-model="roomForm.name" required placeholder="Nama Ruangan / Lab" :class="inputCls" />
        <button type="submit" class="min-h-[42px] rounded-xl bg-primary-container px-4 text-xs font-bold text-on-primary">Tambah Ruangan</button>
      </form>
      <div v-for="r in rooms" :key="r.id" class="flex items-center justify-between rounded-xl bg-surface-container-low p-3 text-sm">
        <span><b>{{ r.name }}</b> ({{ r.code }}) • {{ r.branch?.name }} • Kapasitas {{ r.capacity }}</span>
        <button type="button" class="text-xs font-bold text-error" @click="deleteRoom(r.id)">Hapus</button>
      </div>
    </section>
    <section v-if="tab === 'holidays'" class="flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <form class="grid grid-cols-1 gap-2 sm:grid-cols-4" @submit.prevent="addHoliday">
        <input v-model="holidayForm.date" type="date" required :class="inputCls" />
        <input v-model="holidayForm.name" required placeholder="Nama Hari Libur" :class="inputCls" />
        <select v-model="holidayForm.branch_id" :class="inputCls"><option value="">Libur Nasional (Semua Cabang)</option><option v-for="b in branches" :key="b.id" :value="b.id">Khusus {{ b.name }}</option></select>
        <button type="submit" class="min-h-[42px] rounded-xl bg-primary-container px-4 text-xs font-bold text-on-primary">Tambah Libur</button>
      </form>
      <div v-for="h in holidays" :key="h.id" class="flex items-center justify-between rounded-xl bg-surface-container-low p-3 text-sm">
        <span><b>{{ formatDateShort(h.date) }}</b> — {{ h.name }} ({{ h.branch?.name || 'Nasional' }})</span>
        <button type="button" class="text-xs font-bold text-error" @click="deleteHoliday(h.id)">Hapus</button>
      </div>
    </section>
    <section v-if="tab === 'makeup'" class="flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!credits.length" class="text-sm text-on-surface-variant">Belum ada make-up class credit.</p>
      <div v-for="c in credits" :key="c.id" class="flex flex-col gap-2 rounded-xl bg-surface-container-low p-3 text-sm">
        <b>{{ c.student?.name }} ({{ c.branch?.name }}) • Berlaku s.d. {{ formatDateShort(c.expires_at) }}</b>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-4">
          <select v-model="c.status" :class="inputCls"><option value="available">Available</option><option value="scheduled">Scheduled</option><option value="used">Used</option><option value="expired">Expired</option></select>
          <select v-model="c.makeup_session_id" :class="inputCls"><option value="">Pilih Sesi Pengganti (opsional)</option><option v-for="s in upcomingSessions" :key="s.id" :value="s.id">{{ formatDateShort(s.date) }} {{ s.start_time }} • {{ s.class_group?.name }}</option></select>
          <input v-model="c.notes" placeholder="Catatan penjadwalan pengganti" :class="inputCls" />
          <button type="button" class="min-h-[40px] rounded-xl border border-outline-variant bg-white px-3 text-xs font-bold text-primary" @click="updateCredit(c)">Simpan</button>
        </div>
      </div>
    </section>
  </div>
</template>
