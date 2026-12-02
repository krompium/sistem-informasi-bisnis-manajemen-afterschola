<script setup>
// Public B2B School Partnership page (/kemitraan-sekolah) with SchoolCombobox, PhoneInput, City selector & Turnstile.
import { computed, onMounted, reactive, ref } from 'vue'
import BrandLogo from '@/components/BrandLogo.vue'
import PhoneInput from '@/components/PhoneInput.vue'
import SchoolCombobox from '@/components/SchoolCombobox.vue'
import TurnstileWidget from '@/components/TurnstileWidget.vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'

const CITIES = [
  'Kota Bandung',
  'Kabupaten Bandung',
  'Kabupaten Bandung Barat',
  'Kota Cimahi',
  'Kabupaten Sumedang',
  'DKI Jakarta',
  'Kota Bekasi',
  'Kota Depok',
  'Kota Bogor',
  'Kota Tangerang',
  'Kota Tangerang Selatan',
  'Kota Cirebon',
  'Kota Tasikmalaya',
  'Kota Surabaya',
  'Kota Semarang',
  'DI Yogyakarta',
]

const branches = ref([])
const submitting = ref(false)
const submitted = ref(false)
const error = ref('')
const turnstile = ref(null)
const cityChoice = ref('Kota Bandung')
const customCity = ref('')

const form = reactive({
  branch_id: '',
  school_name: '',
  city: 'Kota Bandung',
  education_level: 'sd',
  contact_name: '',
  contact_role: 'Kepala Sekolah / Wakasek',
  contact_email: '',
  contact_phone: '',
  partnership_type: 'ekstrakurikuler',
  estimated_students: '',
  notes: '',
  cf_turnstile_response: '',
})

const schoolLevelFilter = computed(() =>
  ['sd', 'smp', 'sma'].includes(form.education_level) ? form.education_level : '',
)

function onCitySelect() {
  form.city = cityChoice.value === '__OTHER__' ? customCity.value.trim() : cityChoice.value
}

function onCustomCityInput() {
  form.city = customCity.value.trim()
}

const inputCls = 'min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-800'

onMounted(async () => {
  try {
    const { data } = await api.get('/public/portal-summary')
    branches.value = data.data?.branches || []
  } catch { /* ignore */ }
})

async function submit() {
  submitting.value = true
  error.value = ''
  const resolvedCity = cityChoice.value === '__OTHER__' ? customCity.value.trim() : cityChoice.value
  form.city = resolvedCity
  try {
    await api.post('/public/school-partnerships', {
      ...form,
      city: resolvedCity,
      branch_id: form.branch_id ? Number(form.branch_id) : null,
      estimated_students: form.estimated_students !== '' ? Number(form.estimated_students) : null,
    })
    submitted.value = true
    toast.success('Permintaan kemitraan sekolah terkirim!')
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal mengirim pengajuan kemitraan.')
    turnstile.value?.reset()
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-[#FAF8F4] text-slate-800">
    <header class="border-b border-stone-200 bg-white">
      <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3.5">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold text-[#0B2A5B]">
          <BrandLogo size="h-8" />
          <span>AFTER SCHOLA FOR SCHOOLS</span>
        </RouterLink>
        <div class="flex items-center gap-2">
          <RouterLink to="/program" class="hidden text-xs font-bold text-blue-700 hover:underline sm:inline">Lihat Program Reguler</RouterLink>
          <RouterLink to="/" class="inline-flex min-h-[40px] items-center rounded-full border border-slate-200 px-3.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">← Kembali ke Beranda</RouterLink>
        </div>
      </div>
    </header>
    <main class="mx-auto grid max-w-6xl gap-8 px-4 py-10 lg:grid-cols-12">
      <div class="flex flex-col gap-5 lg:col-span-6">
        <span class="self-start rounded-full bg-blue-100 px-3 py-1 text-xs font-bold text-blue-800">Kemitraan Sekolah B2B</span>
        <h1 class="text-3xl font-extrabold text-[#0B2A5B] sm:text-4xl">Hadirkan Kurikulum Coding, Robotik &amp; AI di Sekolah Anda</h1>
        <p class="text-sm leading-relaxed text-slate-600">After Schola mendampingi sekolah SD, SMP, hingga SMA/SMK menghadirkan kelas ekstrakurikuler, intrakurikuler Informatika, workshop guru, hingga lisensi LMS &amp; trainer tersertifikasi.</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-xs"><b class="text-sm text-[#0B2A5B]">Ekstrakurikuler &amp; Klub</b><p class="mt-1 text-xs text-slate-600">Trainer berpengalaman hadir langsung di sekolah dengan modul lengkap &amp; raport berkala.</p></div>
          <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-xs"><b class="text-sm text-[#0B2A5B]">Intrakurikuler &amp; LMS</b><p class="mt-1 text-xs text-slate-600">Selaras Kurikulum Merdeka (Koding &amp; Kecerdasan Artifisial) dengan platform evaluasi terpadu.</p></div>
        </div>
      </div>
      <div class="lg:col-span-6">
        <div v-if="submitted" class="rounded-3xl border border-emerald-200 bg-white p-8 text-center shadow-md">
          <span class="material-symbols-outlined text-5xl text-emerald-600">handshake</span>
          <h2 class="mt-3 text-2xl font-extrabold text-[#0B2A5B]">Permintaan Kemitraan Diterima!</h2>
          <p class="mt-2 text-sm text-slate-600">Tim kemitraan After Schola akan segera menghubungi pihak sekolah untuk penjadwalan presentasi dan proposal.</p>
          <RouterLink to="/" class="mt-5 inline-flex min-h-[44px] items-center rounded-full bg-[#0B2A5B] px-6 text-xs font-bold text-white">Kembali ke Beranda</RouterLink>
        </div>
        <form v-else class="flex flex-col gap-3 rounded-3xl border border-stone-200 bg-white p-6 shadow-md sm:p-8" @submit.prevent="submit">
          <h2 class="text-xl font-extrabold text-[#0B2A5B]">Ajukan Proposal &amp; Demo Gratis di Sekolah</h2>
          <p v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

          <div class="grid gap-3 sm:grid-cols-2">
            <label class="flex flex-col gap-1 text-xs font-semibold text-slate-700">
              <span>Jenjang Sekolah *</span>
              <select v-model="form.education_level" :class="inputCls">
                <option value="sd">SD / MI</option>
                <option value="smp">SMP / MTs</option>
                <option value="sma">SMA / MA</option>
                <option value="smk">SMK</option>
                <option value="yayasan">Yayasan (Multi-jenjang)</option>
              </select>
            </label>
            <label class="flex flex-col gap-1 text-xs font-semibold text-slate-700">
              <span>Kota / Kabupaten *</span>
              <select v-model="cityChoice" required :class="inputCls" @change="onCitySelect">
                <option v-for="c in CITIES" :key="c" :value="c">{{ c }}</option>
                <option value="__OTHER__">Kota / Kabupaten Lainnya…</option>
              </select>
            </label>
          </div>

          <input v-if="cityChoice === '__OTHER__'" v-model="customCity" required placeholder="Ketik nama Kota / Kabupaten" :class="inputCls" @input="onCustomCityInput" />

          <div class="flex flex-col gap-1 text-xs font-semibold text-slate-700">
            <span>Nama Sekolah / Yayasan *</span>
            <SchoolCombobox v-model="form.school_name" :education-level="schoolLevelFilter" placeholder="Cari dari daftar sekolah Bandung atau tambah baru..." required />
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <label class="flex flex-col gap-1 text-xs font-semibold text-slate-700">
              <span>Nama PIC Sekolah *</span>
              <input v-model="form.contact_name" required placeholder="mis. Ibu Ratna" :class="inputCls" />
            </label>
            <label class="flex flex-col gap-1 text-xs font-semibold text-slate-700">
              <span>Jabatan PIC</span>
              <input v-model="form.contact_role" placeholder="mis. Wakasek Kesiswaan" :class="inputCls" />
            </label>
            <label class="flex flex-col gap-1 text-xs font-semibold text-slate-700">
              <span>Email PIC *</span>
              <input v-model="form.contact_email" type="email" required placeholder="pic@sekolah.sch.id" :class="inputCls" />
            </label>
            <div class="flex flex-col gap-1 text-xs font-semibold text-slate-700">
              <span>No. WhatsApp PIC *</span>
              <PhoneInput v-model="form.contact_phone" required />
            </div>
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <label class="flex flex-col gap-1 text-xs font-semibold text-slate-700">
              <span>Jenis Kemitraan *</span>
              <select v-model="form.partnership_type" :class="inputCls">
                <option value="ekstrakurikuler">Ekstrakurikuler</option>
                <option value="intrakurikuler">Intrakurikuler</option>
                <option value="lisensi_lms">Lisensi Kurikulum &amp; LMS</option>
                <option value="workshop">Workshop / Expo</option>
              </select>
            </label>
            <label class="flex flex-col gap-1 text-xs font-semibold text-slate-700">
              <span>Perkiraan Jumlah Siswa</span>
              <input v-model="form.estimated_students" type="number" min="1" placeholder="mis. 60" :class="inputCls" />
            </label>
          </div>

          <select v-if="branches.length" v-model="form.branch_id" :class="inputCls">
            <option value="">Cabang Terdekat (opsional)</option>
            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
          </select>
          <textarea v-model="form.notes" rows="2" placeholder="Kebutuhan khusus atau jadwal presentasi yang diinginkan..." :class="inputCls"></textarea>
          <TurnstileWidget ref="turnstile" v-model="form.cf_turnstile_response" />
          <button type="submit" :disabled="submitting" class="min-h-[48px] rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white hover:bg-blue-700 disabled:opacity-60">{{ submitting ? 'Mengirim…' : 'Kirim Permintaan Kemitraan' }}</button>
        </form>
      </div>
    </main>
  </div>
</template>
