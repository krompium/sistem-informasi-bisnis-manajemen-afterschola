<script setup>
// Beranda Orang Tua (ORT-02, ORT-03): daftar anak, status tiap anak, tindakan yang menunggu, tambah anak untuk trial.
import { onMounted, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import api from '@/lib/api'
import { downloadTrialIcs } from '@/lib/calendarIcs'
import { toast } from '@/lib/feedback'
import { formatStamp } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import JourneyStepper from './JourneyStepper.vue'
import { ACTION_LABELS, actionTo, errMsg, inputCls, labelCls, toneOf } from './portalCommon'

const auth = useAuthStore()
const router = useRouter()
const extras = ref({ students: [], quotas: [], makeup_credits: [] })
const directOpen = ref(false)
const directBusy = ref(false)
const directError = ref('')
const branches = ref([])
const directForm = reactive({ student_name: '', education_level: 'sd', origin_school: '', program_id: '', branch_id: '', consent: false })
const pinDraft = reactive({})
const loading = ref(true)
const children = ref([])
const loadError = ref('')
const unread = ref(0)

const adding = ref(false)
const saving = ref(false)
const formError = ref('')
const programs = ref([])
const slots = ref([])
const programId = ref('')
const form = reactive({ name: '', education_level: 'sd', origin_school: '', trial_slot_id: '', consent: false })

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await api.get('/parent/children')
    children.value = data.data
    // Banner notifikasi baru; gagal memuatnya tidak boleh mengganggu daftar anak.
    api.get('/notifications').then((res) => (unread.value = res.data.unread_count)).catch(() => {})
    api.get('/parent/learning-extras').then((res) => (extras.value = res.data.data || { students: [], quotas: [], makeup_credits: [] })).catch(() => {})
  } catch (err) {
    loadError.value = errMsg(err, 'Gagal memuat data anak.')
  } finally {
    loading.value = false
  }
}

async function openForm() {
  adding.value = true
  if (programs.value.length) return
  try {
    const { data } = await api.get('/public/programs')
    programs.value = data.data ?? data
  } catch (err) {
    formError.value = 'Daftar program gagal dimuat.'
  }
}

async function loadSlots() {
  form.trial_slot_id = ''
  slots.value = []
  if (!programId.value) return
  try {
    const { data } = await api.get('/public/trial-slots', { params: { program_id: programId.value } })
    slots.value = data.data ?? []
  } catch (err) {
    slots.value = []
  }
}

async function addChild() {
  saving.value = true
  formError.value = ''
  try {
    await api.post('/parent/children', { ...form })
    Object.assign(form, { name: '', education_level: 'sd', origin_school: '', trial_slot_id: '', consent: false })
    programId.value = ''
    slots.value = []
    adding.value = false
    toast.success('Pendaftaran trial berhasil! Jadwal anak sudah tampil di beranda.')
    await load()
  } catch (err) {
    formError.value = errMsg(err, 'Gagal menambah anak.')
  } finally {
    saving.value = false
  }
}

function childInitials(name) {
  return (name || 'A')
    .split(' ')
    .slice(0, 2)
    .map((w) => w.charAt(0).toUpperCase())
    .join('')
}

function saveTrialToCalendar(child) {
  downloadTrialIcs({
    id: child.id,
    childName: child.name,
    programName: child.program?.name,
    branchName: child.branch?.name,
    startsAt: child.trial_starts_at,
  })
}

async function openDirectForm() {
  directOpen.value = true
  adding.value = false
  try {
    const { data } = await api.get('/public/portal-summary')
    if (!programs.value.length) programs.value = data.data?.programs || []
    branches.value = data.data?.branches || []
    if (branches.value.length && !directForm.branch_id) directForm.branch_id = branches.value[0].id
  } catch { /* ignore */ }
}

async function submitDirectEnrollment() {
  directBusy.value = true
  directError.value = ''
  try {
    await api.post('/parent/direct-enrollments', { ...directForm, program_id: Number(directForm.program_id), branch_id: Number(directForm.branch_id) })
    directOpen.value = false
    toast.success('Pendaftaran langsung berhasil! Silakan selesaikan pembayaran instan via QRIS/VA.')
    router.push('/portal/tagihan')
  } catch (err) {
    directError.value = errMsg(err, 'Gagal memproses pendaftaran langsung.')
  } finally {
    directBusy.value = false
  }
}

async function saveStudentPin(s) {
  const pin = String(pinDraft[s.id] || '').trim()
  if (!/^[0-9]{6}$/.test(pin)) { toast.error('Masukkan tepat 6 angka untuk PIN anak.'); return }
  try {
    await api.put('/parent/students/' + s.id + '/portal-pin', { pin_enabled: true, pin })
    pinDraft[s.id] = ''
    toast.success('Portal Siswa aktif! Anak dapat login di /masuk-siswa dengan kode ' + s.student_code)
    await load()
  } catch (err) {
    toast.error(errMsg(err, 'Gagal mengatur PIN portal siswa.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col pb-space-3xl">
    <div class="flex flex-col gap-space-2xs py-space-xl">
      <span class="font-label-sm text-label-sm font-semibold uppercase tracking-widest text-secondary">Portal Orang Tua</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Halo, {{ auth.user?.name }}</h1>
      <p class="font-body-md text-body-md text-on-surface-variant">Pantau perkembangan pendaftaran dan belajar anak Anda di sini.</p>
    </div>

    <p v-if="loadError" class="rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ loadError }}</p>
    <div v-else-if="loading" class="h-24 animate-pulse rounded-2xl bg-surface-container"></div>

    <template v-else>
      <RouterLink
        v-if="unread"
        to="/portal/notifikasi"
        class="mb-space-md flex min-h-[48px] items-center gap-space-sm rounded-2xl bg-secondary-container px-space-md py-space-sm font-body-md text-on-secondary-container shadow-xs hover:opacity-95"
      >
        <span class="material-symbols-outlined text-[22px]" aria-hidden="true">notifications_active</span>
        <span>Anda punya <b>{{ unread }}</b> notifikasi baru — ketuk untuk melihat.</span>
      </RouterLink>

      <div v-if="!children.length" class="rounded-2xl bg-surface-container-lowest px-space-lg py-space-2xl text-center font-body-md text-on-surface-variant">
        Belum ada anak terdaftar. Tambahkan anak untuk mengikuti kelas trial.
      </div>

      <div v-else class="flex flex-col gap-space-sm">
        <div
          v-for="child in children"
          :key="child.id"
          class="flex flex-col gap-space-md rounded-2xl border border-surface-container bg-surface-container-lowest p-space-md shadow-sm transition-shadow hover:shadow-md sm:p-space-lg"
        >
          <div class="flex flex-wrap items-start justify-between gap-space-sm">
            <div class="flex items-center gap-space-sm">
              <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-primary-fixed font-headline-sm text-headline-sm font-bold text-primary">
                {{ childInitials(child.name) }}
              </div>
              <div class="flex flex-col">
                <RouterLink :to="'/portal/anak/' + child.id" class="font-headline-sm text-headline-sm font-bold text-on-surface hover:text-primary hover:underline">{{ child.name }}</RouterLink>
                <span class="font-body-sm text-body-sm text-on-surface-variant">
                  {{ child.program?.name }} • {{ child.branch?.name }} • {{ child.education_level?.toUpperCase() }}
                </span>
              </div>
            </div>
            <span :class="['rounded-full px-3 py-1 font-label-sm text-label-sm font-semibold', toneOf(child.stage)]">{{ child.stage_label }}</span>
          </div>

          <JourneyStepper :stage="child.stage" />

          <div
            v-if="child.stage === 'trial_terjadwal' && child.trial_starts_at"
            class="flex flex-wrap items-center justify-between gap-space-xs rounded-xl bg-blue-50 px-space-md py-space-sm"
          >
            <p class="font-body-md text-body-md text-slate-800">
              Jadwal trial: <b>{{ formatStamp(child.trial_starts_at) }}</b>
            </p>
            <button
              type="button"
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl bg-white px-3 py-1.5 font-label-md text-label-md font-semibold text-primary shadow-xs hover:bg-blue-100/60"
              @click="saveTrialToCalendar(child)"
            >
              <span class="material-symbols-outlined text-[18px]" aria-hidden="true">event_available</span>
              <span>Simpan ke Kalender</span>
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-space-xs">
            <RouterLink
              v-if="child.next_action"
              :to="actionTo(child)"
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 active:scale-95"
            >
              <span>{{ ACTION_LABELS[child.next_action] }}</span>
              <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_forward</span>
            </RouterLink>
            <RouterLink
              v-if="child.stage === 'aktif'"
              to="/portal/jadwal"
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface transition-all hover:bg-surface-container-low"
            >
              <span class="material-symbols-outlined text-[18px]" aria-hidden="true">calendar_month</span>
              <span>Lihat jadwal</span>
            </RouterLink>
            <RouterLink
              v-if="child.stage === 'aktif'"
              :to="'/portal/anak/' + child.id + '/raport'"
              class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface transition-all hover:bg-surface-container-low"
            >
              <span class="material-symbols-outlined text-[18px]" aria-hidden="true">workspace_premium</span>
              <span>Lihat raport</span>
            </RouterLink>
            <RouterLink
              :to="'/portal/anak/' + child.id"
              class="inline-flex min-h-[44px] items-center rounded-xl px-3 py-2 font-label-md text-label-md font-semibold text-secondary hover:bg-surface-container-low"
            >
              Detail anak
            </RouterLink>
          </div>
        </div>
      </div>

      <!-- Ringkasan Kuota Sesi, Make-Up Credit & Akses Portal Siswa -->
      <section v-if="extras.quotas.length || extras.makeup_credits.length || extras.students.length" class="mt-space-md flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm font-bold text-on-surface">Kuota Sesi, Make-Up Class &amp; Portal Belajar Anak</h2>
        <div v-if="extras.quotas.length" class="grid gap-2 sm:grid-cols-2">
          <div v-for="q in extras.quotas" :key="q.enrollment_id" class="rounded-xl bg-surface-container-low p-3 text-xs">
            <div class="flex items-center justify-between"><b>{{ q.student_name }} • {{ q.program_name }}</b><span :class="q.needs_renewal ? 'rounded-full bg-amber-100 px-2 py-0.5 font-bold text-amber-900' : 'font-bold text-primary'">{{ q.sessions_used }}/{{ q.sessions_quota ?? '∞' }} sesi</span></div>
            <p v-if="q.needs_renewal" class="mt-1 font-semibold text-amber-900">Sisa {{ q.sessions_remaining }} sesi — segera perpanjang di Detail Anak.</p>
          </div>
        </div>
        <div v-if="extras.makeup_credits.length" class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3 text-xs text-emerald-950">
          <b>Kredit Kelas Pengganti (Make-Up):</b> {{ extras.makeup_credits.length }} kredit tersedia/terjadwal.
        </div>
        <div v-if="extras.students.length" class="flex flex-col gap-2 border-t border-surface-container pt-2">
          <p class="text-xs font-semibold text-on-surface-variant">Aktifkan PIN 6 angka agar anak bisa login mandiri di <RouterLink to="/masuk-siswa" class="font-bold text-primary underline">/masuk-siswa</RouterLink> (khusus jadwal &amp; LMS, tanpa akses tagihan):</p>
          <div v-for="s in extras.students" :key="s.id" class="flex flex-wrap items-center gap-2 text-xs">
            <span class="min-w-[180px] font-bold">{{ s.name }} (<code class="font-mono text-primary">{{ s.student_code }}</code>)</span>
            <input v-model="pinDraft[s.id]" type="password" inputmode="numeric" maxlength="6" placeholder="PIN 6 angka" class="min-h-[38px] w-32 rounded-lg border border-outline-variant bg-white px-2.5 font-mono" />
            <button type="button" class="min-h-[38px] rounded-lg bg-[#0B2A5B] px-3 font-bold text-white" @click="saveStudentPin(s)">{{ s.pin_enabled ? 'Ganti PIN' : 'Aktifkan PIN' }}</button>
          </div>
        </div>
      </section>

      <div class="mt-space-lg">
        <div v-if="!adding && !directOpen" class="flex flex-wrap gap-2">
          <button class="min-h-[44px] rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface transition-all hover:bg-surface-container-low" @click="openForm">
            + Tambah anak untuk trial
          </button>
          <button type="button" class="min-h-[44px] rounded-xl bg-[#0B2A5B] px-space-md py-2.5 font-label-lg text-label-lg text-white hover:bg-[#1D4ED8]" @click="openDirectForm">
            Daftar Program Langsung (Tanpa Trial)
          </button>
        </div>

        <form v-if="directOpen" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm" @submit.prevent="submitDirectEnrollment">
          <h2 class="font-headline-sm font-bold text-on-surface">Daftar Program Langsung &amp; Bayar Instan</h2>
          <p class="text-xs text-on-surface-variant">Langsung menerbitkan tagihan siap bayar QRIS/VA tanpa menunggu trial. Mendukung 1 anak mengambil beberapa program sekaligus.</p>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <input v-model="directForm.student_name" required placeholder="Nama Anak" :class="inputCls" />
            <select v-model="directForm.education_level" :class="inputCls"><option value="sd">SD</option><option value="smp">SMP</option><option value="sma">SMA</option></select>
            <input v-model="directForm.origin_school" required placeholder="Asal Sekolah" :class="inputCls" />
            <select v-model="directForm.branch_id" required :class="inputCls"><option value="" disabled>Pilih Cabang</option><option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option></select>
            <select v-model="directForm.program_id" required :class="inputCls + ' sm:col-span-2'"><option value="" disabled>Pilih Program</option><option v-for="p in programs" :key="p.id" :value="p.id">{{ p.name }}</option></select>
          </div>
          <label class="flex items-start gap-2 text-xs"><input v-model="directForm.consent" type="checkbox" class="mt-0.5" /> Saya menyetujui ketentuan pendaftaran langsung After Schola.</label>
          <p v-if="directError" class="rounded-lg bg-error-container px-3 py-2 text-xs text-on-error-container">{{ directError }}</p>
          <div class="flex gap-2">
            <button type="submit" :disabled="directBusy" class="min-h-[44px] rounded-xl bg-primary-container px-5 text-sm font-bold text-on-primary disabled:opacity-60">{{ directBusy ? 'Memproses…' : 'Buat Tagihan & Bayar Sekarang' }}</button>
            <button type="button" class="min-h-[44px] rounded-xl border border-outline-variant px-4 text-sm" @click="directOpen = false">Batal</button>
          </div>
        </form>

        <form v-else class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm" @submit.prevent="addChild">
          <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Tambah anak untuk trial</h2>
          <p class="font-body-sm text-body-sm text-on-surface-variant">Data Anda sebagai orang tua diambil dari akun, tidak perlu diisi ulang.</p>

          <div class="flex flex-col gap-1">
            <label :class="labelCls" for="child-name">Nama anak</label>
            <input id="child-name" v-model="form.name" required :class="inputCls" />
          </div>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-level">Jenjang</label>
              <select id="child-level" v-model="form.education_level" :class="inputCls">
                <option value="sd">SD</option>
                <option value="smp">SMP</option>
                <option value="sma">SMA</option>
              </select>
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-school">Asal sekolah</label>
              <input id="child-school" v-model="form.origin_school" required :class="inputCls" />
            </div>
          </div>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-program">Program</label>
              <select id="child-program" v-model="programId" required :class="inputCls" @change="loadSlots">
                <option value="" disabled>Pilih program</option>
                <option v-for="p in programs" :key="p.id" :value="p.id">{{ p.name }}</option>
              </select>
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="child-slot">Jadwal trial</label>
              <select id="child-slot" v-model="form.trial_slot_id" required :disabled="!slots.length" :class="inputCls">
                <option value="" disabled>{{ programId && !slots.length ? 'Belum ada jadwal tersedia' : 'Pilih jadwal' }}</option>
                <option v-for="s in slots" :key="s.id" :value="s.id">{{ s.branch.name }} • {{ formatStamp(s.starts_at) }} (sisa {{ s.remaining }})</option>
              </select>
            </div>
          </div>
          <label class="flex items-start gap-space-xs font-body-sm text-body-sm text-on-surface">
            <input v-model="form.consent" type="checkbox" class="mt-1" />
            Saya menyetujui penggunaan data pribadi anak untuk keperluan pendaftaran dan pembelajaran.
          </label>

          <p v-if="formError" class="rounded-lg bg-error-container px-space-sm py-2 font-body-sm text-on-error-container">{{ formError }}</p>
          <div class="flex gap-space-xs">
            <button type="submit" :disabled="saving" class="rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 active:scale-95 disabled:opacity-60">
              {{ saving ? 'Menyimpan…' : 'Daftarkan trial' }}
            </button>
            <button type="button" class="rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface hover:bg-surface-container-low" @click="adding = false">Batal</button>
          </div>
        </form>
      </div>
    </template>
  </div>
</template>
