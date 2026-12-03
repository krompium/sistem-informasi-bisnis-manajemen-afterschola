<script setup>
// Absensi sesi kelas reguler (Modul 7a, TRN-06) — centang hadir, simpan, kunci sesi.
// Check-in trainer (Modul 7b, TRN-07): status + foto (onsite) / screenshot (online) + GPS (onsite), satu kali per sesi.
// Mobile-first: baris besar, tombol aksi menempel di bawah.
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { confirmDialog, toast } from '@/lib/feedback'
import { compressImage, formatFileSize } from '@/lib/imageCompress'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const auth = useAuthStore()
const sessionId = route.params.id

const loading = ref(true)
const error = ref('')
const session = ref(null)
const roster = ref([]) // {student_id, name, is_present, note, noteOpen}
const saving = ref(false)
const locking = ref(false)
const absenceNotices = ref({})
const linkForm = reactive({ meeting_url: '', material_url: '' })
const savingLinks = ref(false)

const isLocked = computed(() => !!session.value?.is_locked)

// ---- Check-in trainer (hanya untuk pelaksana sesi) ----
const isPelaksana = computed(() => !!session.value && session.value.trainer?.id === auth.user?.id)
const isOnsite = computed(() => session.value?.mode !== 'online')
const myCheckIn = ref(null)
const checkin = reactive({ status: 'hadir', note: '', latitude: null, longitude: null })
const photo = ref(null)
const photoPreview = ref('')
const checkinBusy = ref(false)
const checkinError = ref('')
const gpsBusy = ref(false)
const gpsError = ref('')
const needsProof = computed(() => checkin.status !== 'tidak_hadir')
const statuses = [
  { value: 'hadir', label: 'Hadir' },
  { value: 'terlambat', label: 'Terlambat' },
  { value: 'tidak_hadir', label: 'Tidak hadir' },
]
const checkInTime = computed(() => (myCheckIn.value ? new Date(myCheckIn.value.check_in_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' }) : ''))
const presentCount = computed(() => roster.value.filter((r) => r.is_present).length)
const dateLabel = computed(() => (session.value ? new Date(`${session.value.date}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : ''))

function showToast(message, ok = true) {
  if (ok) toast.success(message)
  else toast.error(message)
}

const ATT_STATUSES = [
  { value: 'hadir', label: 'Hadir', activeCls: 'bg-emerald-600 text-white border-emerald-600' },
  { value: 'izin', label: 'Izin', activeCls: 'bg-blue-600 text-white border-blue-600' },
  { value: 'sakit', label: 'Sakit', activeCls: 'bg-amber-600 text-white border-amber-600' },
  { value: 'alpha', label: 'Alpha', activeCls: 'bg-red-600 text-white border-red-600' },
]
const setStudentStatus = (row, st) => {
  row.attendance_status = st
  row.is_present = st === 'hadir'
}
const onCheckboxToggle = (row, checked) => {
  setStudentStatus(row, checked ? 'hadir' : 'alpha')
}
const applyAbsenceNotice = (row, notice) => {
  const mapped = notice.reason_type === 'sakit' ? 'sakit' : 'izin'
  setStudentStatus(row, mapped)
  if (!row.note) row.note = notice.reason || ''
  row.noteOpen = true
}
const applyRoster = (rows, statusMap = {}) => {
  roster.value = rows.map((r) => {
    const saved = statusMap[r.student_id]
    const st = saved?.attendance_status || (r.is_present ? 'hadir' : 'alpha')
    return { ...r, attendance_status: st, is_present: st === 'hadir', noteOpen: !!r.note }
  })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [s, r, ab, stRes] = await Promise.all([
      api.get(`/class-sessions/${sessionId}`),
      api.get(`/class-sessions/${sessionId}/student-attendances`),
      api.get(`/class-sessions/${sessionId}/absence-notices`).catch(() => ({ data: { data: [] } })),
      api.get(`/class-sessions/${sessionId}/student-attendance-statuses`).catch(() => ({ data: { data: {} } })),
    ])
    session.value = s.data.data
    linkForm.meeting_url = session.value?.meeting_url || ''
    linkForm.material_url = session.value?.material_url || ''
    const map = {}
    for (const n of ab.data?.data || []) map[n.student_id] = n
    absenceNotices.value = map
    applyRoster(r.data.data, stRes.data?.data || {})
    if (isPelaksana.value) myCheckIn.value = (await api.get(`/class-sessions/${sessionId}/trainer-attendance`)).data.data
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat sesi.')
  } finally {
    loading.value = false
  }
}

async function onPhoto(event) {
  const raw = event.target.files?.[0] ?? null
  checkinError.value = ''
  if (photoPreview.value) {
    URL.revokeObjectURL(photoPreview.value)
    photoPreview.value = ''
  }
  if (!raw) {
    photo.value = null
    return
  }
  const ready = await compressImage(raw)
  if (ready.size > 5 * 1024 * 1024) {
    checkinError.value = 'Ukuran berkas maksimal 5 MB.'
    event.target.value = ''
    photo.value = null
    return
  }
  photo.value = ready
  if (typeof URL?.createObjectURL === 'function') {
    photoPreview.value = URL.createObjectURL(ready)
  }
}

function getLocation() {
  gpsError.value = ''
  if (!navigator.geolocation) {
    gpsError.value = 'Peramban ini tidak mendukung lokasi GPS.'
    return
  }
  gpsBusy.value = true
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      checkin.latitude = Number(pos.coords.latitude.toFixed(7))
      checkin.longitude = Number(pos.coords.longitude.toFixed(7))
      gpsBusy.value = false
    },
    () => {
      gpsError.value = 'Lokasi tidak dapat diambil. Izinkan akses lokasi lalu coba lagi.'
      gpsBusy.value = false
    },
    { enableHighAccuracy: true, timeout: 15000 },
  )
}

async function submitCheckIn() {
  checkinError.value = ''
  const form = new FormData()
  form.append('status', checkin.status)
  if (checkin.note) form.append('note', checkin.note)
  if (needsProof.value && photo.value) form.append('photo', photo.value)
  if (isOnsite.value && checkin.latitude !== null) {
    form.append('latitude', checkin.latitude)
    form.append('longitude', checkin.longitude)
  }
  checkinBusy.value = true
  try {
    const { data } = await api.post(`/class-sessions/${sessionId}/trainer-attendance`, form)
    myCheckIn.value = data.data
    showToast('Check-in tercatat.')
  } catch (err) {
    checkinError.value = apiErrorMessage(err, 'Gagal check-in.')
  } finally {
    checkinBusy.value = false
  }
}

async function saveLinks() {
  savingLinks.value = true
  try {
    const { data } = await api.put(`/class-sessions/${sessionId}/links`, {
      meeting_url: linkForm.meeting_url.trim() || null,
      material_url: linkForm.material_url.trim() || null,
    })
    session.value = { ...session.value, ...data.data }
    showToast('Link kelas online & materi disimpan.')
  } catch (err) {
    showToast(apiErrorMessage(err, 'Gagal menyimpan link kelas.'), false)
  } finally {
    savingLinks.value = false
  }
}

const markAll = (value) => roster.value.forEach((r) => setStudentStatus(r, value ? 'hadir' : 'alpha'))

async function save() {
  saving.value = true
  try {
    const { data } = await api.put(`/class-sessions/${sessionId}/student-attendances`, {
      attendances: roster.value.map((r) => ({ student_id: r.student_id, is_present: r.attendance_status === 'hadir', note: r.note || null })),
    })
    const stRes = await api.put(`/class-sessions/${sessionId}/student-attendance-statuses`, {
      attendances: roster.value.map((r) => ({ student_id: r.student_id, attendance_status: r.attendance_status || (r.is_present ? 'hadir' : 'alpha'), note: r.note || null })),
    }).catch(() => ({ data: { data: {} } }))
    applyRoster(data.data, stRes.data?.data || {})
    showToast('Absensi tersimpan.')
  } catch (err) {
    showToast(apiErrorMessage(err, 'Gagal menyimpan absensi.'), false)
  } finally {
    saving.value = false
  }
}

async function lock() {
  const counts = { hadir: 0, izin: 0, sakit: 0, alpha: 0 }
  for (const r of roster.value) {
    const st = r.attendance_status || (r.is_present ? 'hadir' : 'alpha')
    counts[st] = (counts[st] || 0) + 1
  }
  const summaryLine = 'Ringkasan absensi — Hadir: ' + counts.hadir + ', Izin: ' + counts.izin + ', Sakit: ' + counts.sakit + ', Alpha: ' + counts.alpha + '.'
  const ok = await confirmDialog(
    summaryLine + ' Setelah dikunci, absensi tidak bisa diubah dan hanya koordinator yang dapat membukanya.',
    { title: 'Kunci sesi ini?', confirmText: 'Ya, kunci sesi' },
  )
  if (!ok) return
  locking.value = true
  try {
    // Simpan dulu supaya centang terakhir tidak hilang, lalu kunci.
    if (roster.value.length) await save()
    const { data } = await api.post(`/class-sessions/${sessionId}/lock`)
    session.value = data.data
    showToast('Sesi dikunci.')
  } catch (err) {
    showToast(apiErrorMessage(err, 'Gagal mengunci sesi.'), false)
  } finally {
    locking.value = false
  }
}

onBeforeUnmount(() => {
  if (photoPreview.value) URL.revokeObjectURL(photoPreview.value)
})

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col pb-44 md:pb-32">
    <RouterLink to="/trainer/sesi-kelas" class="mt-space-md inline-flex items-center gap-1 self-start font-label-md text-label-md text-primary">
      <span class="material-symbols-outlined text-[18px]">arrow_back</span> Sesi Kelas
    </RouterLink>

    <div v-if="loading" class="mt-space-md space-y-space-sm">
      <div v-for="i in 4" :key="i" class="h-14 animate-pulse rounded-xl bg-surface-container"></div>
    </div>
    <div v-else-if="error" class="mt-space-md rounded-2xl bg-error-container px-space-lg py-space-md font-body-md text-body-md text-on-error-container">{{ error }}</div>

    <template v-else>
      <div class="py-space-md">
        <h1 class="font-headline-lg text-headline-lg font-bold text-on-surface">{{ session.class_group.name }}</h1>
        <p class="font-body-md text-body-md text-on-surface-variant">{{ dateLabel }} • {{ session.start_time }}–{{ session.end_time }}</p>
        <p class="font-body-sm text-body-sm text-on-surface-variant">Pertemuan ke-{{ session.meeting_no }} • {{ session.mode === 'online' ? 'Online' : 'Onsite' }}</p>
      </div>

      <!-- Link Kelas Online & Materi -->
      <section class="mb-space-md rounded-2xl bg-surface-container-lowest p-space-md shadow-sm">
        <div class="mb-space-xs flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="font-label-lg text-label-lg font-semibold text-on-surface">Link Kelas Online &amp; Materi</h2>
            <span v-if="!isOnsite && !session.meeting_url" class="rounded-full bg-red-100 px-2.5 py-0.5 text-[11px] font-extrabold text-red-700">
              ⚠️ Link Kelas Online Belum Diisi!
            </span>
          </div>
          <a v-if="session.meeting_url" :href="session.meeting_url" target="_blank" rel="noopener" class="rounded-full bg-blue-700 px-3 py-1 text-xs font-bold text-white">Buka Ruang Kelas</a>
        </div>
        <form class="grid grid-cols-1 gap-2 sm:grid-cols-3" @submit.prevent="saveLinks">
          <input v-model="linkForm.meeting_url" type="url" placeholder="Link Zoom / Google Meet" class="min-h-[42px] rounded-xl border border-outline-variant bg-white px-3 text-xs" />
          <input v-model="linkForm.material_url" type="url" placeholder="Link Materi / Slide" class="min-h-[42px] rounded-xl border border-outline-variant bg-white px-3 text-xs" />
          <button type="submit" :disabled="savingLinks" class="min-h-[42px] rounded-xl border border-primary/40 px-3 text-xs font-bold text-primary hover:bg-blue-50 disabled:opacity-60">{{ savingLinks ? 'Menyimpan…' : 'Simpan Link' }}</button>
        </form>
      </section>

      <!-- Check-in trainer pelaksana -->
      <section v-if="isPelaksana" class="mb-space-md rounded-2xl bg-surface-container-lowest p-space-md shadow-sm">
        <h2 class="mb-space-xs font-label-lg text-label-lg font-semibold text-on-surface">Check-in Saya</h2>

        <div v-if="myCheckIn" class="flex flex-col gap-1 rounded-xl border border-emerald-200 bg-emerald-50/80 p-3 font-body-md text-body-md text-emerald-950">
          <span class="font-bold">✓ Check-in tercatat pukul {{ checkInTime }} WIB • {{ statuses.find((x) => x.value === myCheckIn.status)?.label }}</span>
          <a v-if="myCheckIn.photo_url" :href="myCheckIn.photo_url" target="_blank" rel="noopener" class="font-label-md text-xs font-bold text-primary underline">Lihat {{ isOnsite ? 'foto kehadiran' : 'screenshot kelas' }}</a>
        </div>

        <form v-else class="flex flex-col gap-space-sm" @submit.prevent="submitCheckIn">
          <div v-if="checkinError" class="flex items-center gap-space-xs rounded-lg bg-error-container px-space-sm py-space-xs font-body-sm text-body-sm text-on-error-container">
            <span class="material-symbols-outlined text-[18px]">error</span>{{ checkinError }}
          </div>

          <div class="grid grid-cols-1 gap-space-xs min-[380px]:grid-cols-3">
            <label v-for="st in statuses" :key="st.value" :class="['flex min-h-[44px] cursor-pointer items-center justify-center rounded-xl border px-2 text-center font-label-md text-label-md', checkin.status === st.value ? 'border-primary-container bg-primary-container/10 text-primary' : 'border-outline-variant text-on-surface']">
              <input v-model="checkin.status" type="radio" name="status" :value="st.value" class="sr-only" />{{ st.label }}
            </label>
          </div>

          <label v-if="needsProof" class="flex flex-col gap-1">
            <span class="font-label-md text-label-md font-semibold text-on-surface-variant">{{ isOnsite ? 'Foto kehadiran' : 'Screenshot kelas online' }} (JPG/PNG, maks. 5 MB)</span>
            <input type="file" accept="image/jpeg,image/png" :capture="isOnsite ? 'environment' : undefined" required class="font-body-md text-body-md" @change="onPhoto" />
            <div v-if="photoPreview" class="mt-1 flex items-center gap-space-sm rounded-xl bg-surface-container-low p-space-xs">
              <img :src="photoPreview" alt="Pratinjau foto check-in" class="h-14 w-14 rounded-lg object-cover" />
              <span class="font-body-sm text-body-sm text-on-surface-variant">Siap dikirim ({{ formatFileSize(photo?.size) }})</span>
            </div>
          </label>

          <div v-if="isOnsite" class="flex flex-col gap-1">
            <button type="button" :disabled="gpsBusy" class="min-h-[44px] rounded-xl border border-outline-variant px-space-md font-label-lg text-label-lg text-on-surface disabled:opacity-60" @click="getLocation">
              {{ gpsBusy ? 'Mengambil lokasi...' : checkin.latitude !== null ? 'Perbarui lokasi' : 'Ambil lokasi saya' }}
            </button>
            <span v-if="checkin.latitude !== null" class="font-body-sm text-body-sm text-on-surface-variant">Lokasi: {{ checkin.latitude }}, {{ checkin.longitude }}</span>
            <span v-if="gpsError" class="font-body-sm text-body-sm text-error">{{ gpsError }}</span>
          </div>

          <input v-model="checkin.note" maxlength="255" placeholder="Catatan (opsional)" class="rounded-lg border border-outline-variant bg-white px-space-sm py-2.5 font-body-md text-body-md text-on-surface" />

          <div v-if="needsProof" class="flex flex-wrap gap-2 text-[11px] font-semibold">
            <span :class="photo ? 'text-emerald-700' : 'text-amber-800'">{{ photo ? '✓ Foto/bukti siap' : '• Wajib pilih foto/bukti' }}</span>
            <span v-if="isOnsite" :class="checkin.latitude !== null ? 'text-emerald-700' : 'text-amber-800'">{{ checkin.latitude !== null ? '✓ Lokasi GPS terkunci' : '• Wajib klik Ambil lokasi saya' }}</span>
          </div>

          <button type="submit" :disabled="checkinBusy" class="min-h-[48px] rounded-xl bg-primary-container font-label-lg text-label-lg text-on-primary shadow-sm transition-all active:scale-95 disabled:opacity-60">
            {{ checkinBusy ? 'Mengirim...' : 'Simpan Check-in' }}
          </button>
        </form>
      </section>

      <div v-if="isLocked" class="mb-space-md flex items-center gap-space-xs rounded-xl bg-surface-container px-space-md py-space-sm font-body-sm text-body-sm text-on-surface-variant">
        <span class="material-symbols-outlined text-[18px]">lock</span>
        Sesi terkunci. Absensi tidak dapat diubah; hubungi koordinator untuk membuka kunci.
      </div>

      <div class="mb-space-sm flex items-center justify-between">
        <span class="font-label-lg text-label-lg font-semibold text-on-surface">Hadir {{ presentCount }} dari {{ roster.length }}</span>
        <div v-if="!isLocked && roster.length" class="flex gap-space-xs">
          <button class="rounded-lg px-space-sm py-1.5 font-label-md text-label-md text-primary hover:bg-surface-container" @click="markAll(true)">Hadir semua</button>
          <button class="rounded-lg px-space-sm py-1.5 font-label-md text-label-md text-on-surface-variant hover:bg-surface-container" @click="markAll(false)">Kosongkan</button>
        </div>
      </div>

      <p v-if="!roster.length" class="rounded-2xl bg-surface-container-lowest px-space-lg py-space-xl text-center font-body-md text-on-surface-variant">
        Belum ada siswa terdaftar di kelas ini pada tanggal sesi.
      </p>

      <div v-else class="overflow-hidden rounded-2xl bg-surface-container-lowest shadow-sm">
        <div v-for="r in roster" :key="r.student_id" class="border-b border-surface-container last:border-0">
          <div class="flex flex-wrap min-h-[56px] items-center gap-space-sm px-space-md py-space-xs">
            <input :checked="r.is_present" type="checkbox" :disabled="isLocked" :aria-label="'Tandai ' + r.name + ' hadir'" class="h-6 w-6 shrink-0 cursor-pointer" @change="onCheckboxToggle(r, $event.target.checked)" />
            <div class="flex min-w-[140px] flex-1 flex-col">
              <span class="font-body-lg text-body-lg text-on-surface">{{ r.name }}</span>
              <div v-if="absenceNotices[r.student_id]" class="mt-0.5 flex flex-wrap items-center gap-1.5">
                <span class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-900">
                  Izin Ortu ({{ absenceNotices[r.student_id].reason_type }}): {{ absenceNotices[r.student_id].reason }}
                </span>
                <button v-if="!isLocked" type="button" class="rounded-full border border-amber-400 bg-white px-2 py-0.5 text-[10px] font-bold text-amber-900 hover:bg-amber-50" @click="applyAbsenceNotice(r, absenceNotices[r.student_id])">
                  Terapkan
                </button>
              </div>
            </div>
            <div class="flex flex-wrap gap-1">
              <button
                v-for="opt in ATT_STATUSES"
                :key="opt.value"
                type="button"
                :disabled="isLocked"
                class="min-h-[32px] rounded-full border px-2 py-0.5 text-[11px] font-bold transition-colors disabled:opacity-70"
                :class="r.attendance_status === opt.value ? opt.activeCls : 'border-outline-variant bg-white text-on-surface-variant'"
                @click.prevent="setStudentStatus(r, opt.value)"
              >
                {{ opt.label }}
              </button>
            </div>
            <button
              v-if="!isLocked || r.note"
              type="button"
              class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-on-surface-variant hover:bg-surface-container-low"
              :title="r.noteOpen ? 'Tutup catatan' : 'Tambah catatan'"
              @click.prevent="r.noteOpen = !r.noteOpen"
            >
              <span class="material-symbols-outlined text-[20px]">{{ r.note ? 'sticky_note_2' : 'edit_note' }}</span>
            </button>
          </div>
          <input
            v-if="r.noteOpen"
            v-model="r.note"
            maxlength="255"
            :disabled="isLocked"
            placeholder="Catatan (opsional)"
            class="mx-space-md mb-space-sm w-[calc(100%-2rem)] rounded-lg border border-outline-variant bg-white px-space-sm py-2 font-body-md text-body-md text-on-surface"
          />
        </div>
      </div>

      <div v-if="!isLocked && roster.length" class="fixed inset-x-0 bottom-20 z-30 flex gap-space-sm md:bottom-0 border-t border-surface-container bg-surface-container-lowest/95 px-space-md py-space-sm backdrop-blur">
        <button :disabled="saving || locking" class="flex-1 rounded-xl bg-primary-container py-3 font-label-lg text-label-lg text-on-primary shadow-sm transition-all active:scale-95 disabled:opacity-60" @click="save">
          {{ saving ? 'Menyimpan...' : 'Simpan Absensi' }}
        </button>
        <button :disabled="saving || locking" class="rounded-xl border border-outline-variant px-space-md py-3 font-label-lg text-label-lg text-on-surface transition-all active:scale-95 disabled:opacity-60" @click="lock">
          Kunci
        </button>
      </div>
    </template>
  </div>
</template>
