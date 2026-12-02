<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
// Public career board (/karir & /karir/:slug) connected to ATS job postings.
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { formatDateShort, formatRupiah, unwrap } from '@/lib/format'
import TurnstileWidget from '@/components/TurnstileWidget.vue'
import PhoneInput from '@/components/PhoneInput.vue'

const route = useRoute()
const router = useRouter()
const loading = ref(true)
const error = ref('')
const jobs = ref([])
const selectedJob = ref(null)
const search = ref('')
const workMode = ref('')

const submitting = ref(false)
const submitted = ref(false)
const formError = ref('')
const EDUCATION_LEVELS = ['SMA / SMK', 'D3 (Diploma)', 'S1 (Sarjana)', 'S2 (Magister)', 'S3 (Doktor)']
const educationDegree = ref('S1 (Sarjana)')
const educationMajor = ref('')
const form = reactive({
  applicant_name: '', email: '', phone: '', education: '', experience_years: 0, portfolio_url: '', cover_letter: '', resume: null,
})
const turnstileToken = ref('')
const turnstile = ref(null)

const inputCls = 'min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none'
const TYPE_LABEL = { pkwt: 'Kontrak (PKWT)', pkwtt: 'Tetap (PKWTT)', mitra_trainer: 'Mitra Trainer' }
const MODE_LABEL = { onsite: 'Onsite', hybrid: 'Hybrid', remote: 'Remote' }

const filteredJobs = computed(() => {
  const q = search.value.trim().toLowerCase()
  return jobs.value.filter((j) => {
    if (workMode.value && j.work_mode !== workMode.value) return false
    if (q && !(String(j.title || '').toLowerCase().includes(q) || String(j.branch?.name || '').toLowerCase().includes(q))) return false
    return true
  })
})

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/public/careers')
    jobs.value = unwrap(data)
    syncSlugSelection()
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat daftar lowongan.')
  } finally {
    loading.value = false
  }
}

function syncSlugSelection() {
  const slug = route.params.slug
  if (slug) {
    selectedJob.value = jobs.value.find((j) => j.slug === slug) || null
  }
}

function selectJob(job) {
  selectedJob.value = job
  submitted.value = false
  formError.value = ''
  if (route.params.slug !== job.slug) router.replace({ name: 'public.career-detail', params: { slug: job.slug } })
}

async function submitApplication() {
  if (!selectedJob.value) return
  if (!form.resume) { formError.value = 'File CV (PDF/DOC/DOCX) wajib diunggah.'; return }
  submitting.value = true
  formError.value = ''
  try {
    const fd = new FormData()
    fd.append('applicant_name', form.applicant_name.trim())
    fd.append('email', form.email.trim())
    fd.append('phone', form.phone.trim())
    const eduComposed = [educationDegree.value, educationMajor.value.trim()].filter(Boolean).join(' — ') || form.education.trim()
    if (eduComposed) fd.append('education', eduComposed)
    fd.append('experience_years', String(form.experience_years || 0))
    if (form.portfolio_url.trim()) fd.append('portfolio_url', form.portfolio_url.trim())
    if (form.cover_letter.trim()) fd.append('cover_letter', form.cover_letter.trim())
    fd.append('resume', form.resume)
    if (turnstileToken.value) fd.append('cf_turnstile_response', turnstileToken.value)
    await api.post('/public/careers/' + selectedJob.value.slug + '/apply', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    submitted.value = true
    Object.assign(form, { applicant_name: '', email: '', phone: '', education: '', experience_years: 0, portfolio_url: '', cover_letter: '', resume: null })
    toast.success('Lamaran Anda berhasil dikirim ke tim HR After Schola!')
  } catch (err) {
    formError.value = apiErrorMessage(err, 'Gagal mengirim lamaran.')
  } finally {
    submitting.value = false
    turnstile.value?.reset() // token sekali pakai: siapkan token baru untuk lamaran berikutnya
  }
}

watch(() => route.params.slug, syncSlugSelection)
onMounted(load)
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
      <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold tracking-tight text-[#0B2A5B]">
          <BrandLogo />
          <span>AFTER SCHOLA KARIR</span>
        </RouterLink>
        <div class="flex items-center gap-2">
          <RouterLink to="/program" class="rounded-full px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100">Program</RouterLink>
          <RouterLink to="/login" class="rounded-full bg-[#0B2A5B] px-4 py-2 text-sm font-bold text-white hover:bg-blue-700">Masuk Portal</RouterLink>
        </div>
      </div>
    </header>

    <section class="bg-[#0B2A5B] px-4 py-12 text-white">
      <div class="mx-auto max-w-6xl">
        <span class="inline-block rounded-full bg-white/15 px-3 py-1 text-xs font-bold uppercase tracking-wider text-amber-300">Bergabung Bersama Kami</span>
        <h1 class="mt-3 text-3xl font-extrabold sm:text-4xl">Bangun Masa Depan Pendidikan Teknologi Anak Indonesia</h1>
        <p class="mt-2 max-w-2xl text-sm text-blue-100 sm:text-base">Temukan peluang sebagai Trainer Coding/Robotik, Koordinator Program, hingga tim Operasional di berbagai cabang After Schola.</p>
      </div>
    </section>

    <main class="mx-auto max-w-6xl px-4 py-8">
      <div class="mb-6 flex flex-col gap-3 rounded-2xl bg-white p-4 shadow-sm sm:flex-row">
        <input v-model="search" type="search" placeholder="Cari posisi atau lokasi cabang..." :class="inputCls" />
        <select v-model="workMode" class="min-h-[44px] rounded-xl border border-slate-300 bg-white px-3 text-sm sm:w-52">
          <option value="">Semua Mode Kerja</option>
          <option value="onsite">Onsite</option>
          <option value="hybrid">Hybrid</option>
          <option value="remote">Remote</option>
        </select>
      </div>

      <p v-if="error" class="rounded-xl bg-red-50 p-4 text-sm text-red-700">{{ error }}</p>
      <div v-else-if="loading" class="grid gap-4 md:grid-cols-2"><div v-for="i in 4" :key="i" class="h-36 animate-pulse rounded-2xl bg-slate-200"></div></div>
      <p v-else-if="!filteredJobs.length" class="rounded-2xl bg-white p-8 text-center text-sm text-slate-600 shadow-sm">Belum ada lowongan terbuka yang cocok dengan pencarian Anda.</p>

      <div v-else class="grid gap-6 lg:grid-cols-5">
        <div class="flex flex-col gap-3 lg:col-span-2">
          <button
            v-for="j in filteredJobs"
            :key="j.id"
            type="button"
            class="flex flex-col gap-2 rounded-2xl border p-4 text-left transition-all"
            :class="selectedJob?.id === j.id ? 'border-blue-600 bg-blue-50/50 shadow-md' : 'border-slate-200 bg-white hover:border-blue-300'"
            @click="selectJob(j)"
          >
            <div class="flex flex-wrap gap-1.5">
              <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-[11px] font-bold text-blue-800">{{ TYPE_LABEL[j.employment_type] || j.employment_type }}</span>
              <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700">{{ MODE_LABEL[j.work_mode] || j.work_mode }}</span>
            </div>
            <h2 class="text-base font-extrabold text-[#0B2A5B]">{{ j.title }}</h2>
            <p class="text-xs text-slate-600">{{ j.branch?.name }}<template v-if="j.department"> • {{ j.department.name }}</template></p>
            <p v-if="j.salary_min || j.salary_max" class="text-xs font-bold text-emerald-700">{{ j.salary_min ? formatRupiah(j.salary_min) : '' }}<template v-if="j.salary_max"> – {{ formatRupiah(j.salary_max) }}</template></p>
          </button>
        </div>

        <div class="lg:col-span-3">
          <div v-if="!selectedJob" class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
            Pilih salah satu lowongan di sebelah kiri untuk membaca detail dan melamar.
          </div>
          <article v-else class="flex flex-col gap-5 rounded-2xl bg-white p-6 shadow-md">
            <div class="border-b border-slate-100 pb-4">
              <h2 class="text-2xl font-extrabold text-[#0B2A5B]">{{ selectedJob.title }}</h2>
              <p class="mt-1 text-sm text-slate-600">{{ selectedJob.branch?.name }} • {{ TYPE_LABEL[selectedJob.employment_type] }} • {{ MODE_LABEL[selectedJob.work_mode] }}<template v-if="selectedJob.closes_at"> • Tutup {{ formatDateShort(selectedJob.closes_at) }}</template></p>
            </div>
            <div><h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Deskripsi Pekerjaan</h3><p class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ selectedJob.description }}</p></div>
            <div><h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Kualifikasi</h3><p class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ selectedJob.requirements }}</p></div>
            <div v-if="selectedJob.benefits"><h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Benefit</h3><p class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ selectedJob.benefits }}</p></div>

            <div class="border-t border-slate-200 pt-5">
              <div v-if="submitted" class="rounded-2xl bg-emerald-50 p-5 text-center text-emerald-900">
                <p class="text-base font-bold">Lamaran Terkirim!</p>
                <p class="mt-1 text-sm">Tim HR After Schola akan meninjau CV Anda dan menghubungi lewat email/WhatsApp bila lolos tahap seleksi.</p>
              </div>
              <form v-else class="flex flex-col gap-3" @submit.prevent="submitApplication">
                <h3 class="text-lg font-bold text-[#0B2A5B]">Lamar Posisi Ini</h3>
                <p v-if="formError" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ formError }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                  <input v-model="form.applicant_name" required placeholder="Nama Lengkap" :class="inputCls" />
                  <input v-model="form.email" type="email" required placeholder="Email Aktif" :class="inputCls" />
                  <PhoneInput v-model="form.phone" required placeholder="No. HP / WhatsApp" />
                  <div class="grid grid-cols-2 gap-1.5">
                    <select v-model="educationDegree" aria-label="Jenjang Pendidikan Terakhir" :class="inputCls">
                      <option v-for="ed in EDUCATION_LEVELS" :key="ed" :value="ed">{{ ed }}</option>
                    </select>
                    <input v-model="educationMajor" placeholder="Jurusan (mis. Informatika)" :class="inputCls" />
                  </div>
                  <input v-model.number="form.experience_years" type="number" min="0" max="60" placeholder="Pengalaman (tahun)" :class="inputCls" />
                  <input v-model="form.portfolio_url" type="url" placeholder="Link Portofolio / LinkedIn / GitHub (opsional)" :class="inputCls" />
                </div>
                <textarea v-model="form.cover_letter" rows="3" placeholder="Perkenalan singkat & motivasi melamar..." :class="inputCls"></textarea>
                <label class="flex flex-col gap-1 text-xs font-semibold text-slate-600">
                  <span>Unggah CV / Resume (PDF, DOC, DOCX maks. 5 MB)</span>
                  <input type="file" accept=".pdf,.doc,.docx" required :class="inputCls" @change="form.resume = $event.target.files?.[0] || null" />
                </label>
                <TurnstileWidget ref="turnstile" v-model="turnstileToken" />
                <button type="submit" :disabled="submitting" class="min-h-[48px] rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white shadow-md hover:bg-blue-700 disabled:opacity-60">
                  {{ submitting ? 'Mengirim Lamaran…' : 'Kirim Lamaran Sekarang' }}
                </button>
              </form>
            </div>
          </article>
        </div>
      </div>
    </main>
  </div>
</template>
