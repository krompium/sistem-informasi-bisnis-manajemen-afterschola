<script setup>
// Clean-Interactive AfterSchola Landing Page (Patch 23):
// Powered by Brand Global, Promo Banner Poster/PDF Slider & Landing CMS while preserving all public links & tests.
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import api from '@/lib/api'
import defaultLogoMark from '@/assets/brand/logo-mark.png'
import { whatsappLink } from '@/lib/contact'
import { formatRupiah } from '@/lib/format'

const router = useRouter()
const loading = ref(true)
const mobileMenu = ref(false)
const finderJenjang = ref('')
const finderMode = ref('')
const activeTab = ref('ALL')
const bannerIdx = ref(0)

const brand = ref({
  brand_name: 'AfterSchola',
  tagline: 'Brain-Based Learning Academy',
  primary_color: '#0B2A5B',
  accent_color: '#F8B21B',
  global_logo_url: null,
  office_address: 'Jl. Cisaranten Wetan No.167 A, Kec. Cinambo, Kota Bandung 40294',
  hero_badge: 'Metode Brain-Based Learning • Akademi Afterschool',
  hero_headline: 'Belajar Hari Ini, Berkarya untuk Indonesia Emas 2045',
  hero_description: 'Kelas Coding, Robotik, Creativor, Public Speaking, Bahasa Inggris & Tahfidz untuk SD, SMP, dan SMA — dilengkapi Jurnal Karya Mingguan, Raport 6-Bagian, dan Sertifikat QR Resmi.',
  hero_cta_text: 'Daftar Trial Gratis',
  stat_students_override: 1000,
  stat_partners_count: 26,
  stat_rating: 4.9,
  show_hero: true,
  show_promo_slider: true,
  show_stats: true,
  show_programs: true,
  show_portfolio: true,
  show_branches: true,
  show_testimonials: true,
  show_faq: true,
  partner_schools: ['SD Salman Al Farisi', 'SDIT Al-Irshad', 'SMPN 5 Bandung', 'SD Harapan Cendekia'],
  testimonials: [],
  faqs: [],
})

const banners = ref([])
const stats = ref({ programs_count: 6, branches_count: 3, upcoming_trial_slots: 0, open_careers_count: 0, students_count: 0 })
const livePrograms = ref([])
const branches = ref([])
const careers = ref([])

const fallbackPrograms = [
  { id: null, name: 'Coding & Game Dev', jenjang: 'SD', tipe: 'offline', price: 450000, sessions_quota: 8, description: 'Belajar logika komputasi, Scratch, hingga membuat game & aplikasi interaktif.', levels: [{ id: 1, name: 'Beginner' }, { id: 2, name: 'Creator' }], upcoming_slots_count: 0 },
  { id: null, name: 'Robotika & IoT', jenjang: 'SMP', tipe: 'offline', price: 550000, sessions_quota: 8, description: 'Merakit sensor, mikrokontroler, dan robot cerdas berbasis proyek nyata.', levels: [{ id: 3, name: 'Dasar' }, { id: 4, name: 'Prototipe' }], upcoming_slots_count: 0 },
  { id: null, name: 'Python & AI Junior', jenjang: 'SMA', tipe: 'online', price: 600000, sessions_quota: 8, description: 'Pemrograman Python modern, analisis data, dan pengenalan kecerdasan buatan.', levels: [{ id: 5, name: 'Fundamental' }, { id: 6, name: 'Applied AI' }], upcoming_slots_count: 0 },
]

const defaultFaqs = [
  { q: 'Apakah anak yang belum pernah belajar coding bisa ikut?', a: 'Bisa sekali! Setiap peserta memulai dari sesi trial gratis agar trainer memetakan level awal (Beginner, Explorer, hingga Creator) sesuai usia anak.' },
  { q: 'Bagaimana orang tua memantau perkembangan anak setiap minggu?', a: 'Lewat Portal Orang Tua: jadwal kelas (.ics), kehadiran 4 status (Streak Freeze), foto karya mingguan, raport 6-bagian, dan sertifikat digital ber-QR.' },
  { q: 'Apakah anak perlu login memakai akun orang tua untuk LMS?', a: 'Tidak! Orang tua cukup aktifkan PIN 6 angka agar anak bisa masuk ke Portal Belajar Siswa (/masuk-siswa) tanpa akses menu tagihan.' },
]

const displayedPrograms = computed(() => {
  const src = livePrograms.value.length ? livePrograms.value : fallbackPrograms
  if (activeTab.value === 'ALL') return src.slice(0, 6)
  return src.filter((p) => String(p.jenjang || '').toUpperCase() === activeTab.value).slice(0, 6)
})

const ribbonBanner = computed(() => banners.value.find((b) => b.placement === 'ribbon' || b.placement === 'both') || null)
const sliderBanners = computed(() => banners.value.filter((b) => b.placement === 'slider' || b.placement === 'both'))
const activeSlide = computed(() => sliderBanners.value.length ? sliderBanners.value[bannerIdx.value % sliderBanners.value.length] : null)
const displayedFaqs = computed(() => (brand.value.faqs?.length ? brand.value.faqs : defaultFaqs))

const journeySteps = [
  { step: '01', icon: 'rocket_launch', title: 'Coba Trial Gratis', desc: 'Pilih cabang & jadwal terdekat. Anak mencoba kelas nyata didampingi trainer berpengalaman.' },
  { step: '02', icon: 'analytics', title: 'Asesmen & Rekomendasi Level', desc: 'Orang tua menerima hasil evaluasi antusiasme, logika, dan rekomendasi level paling pas di Portal.' },
  { step: '03', icon: 'qr_code_2', title: 'Daftar 1-Klik & Bayar Instan', desc: 'Bayar via QRIS atau Virtual Account dengan verifikasi lunas otomatis & promo voucher.' },
  { step: '04', icon: 'workspace_premium', title: 'Jurnal, Raport 6-Bagian & Sertifikat QR', desc: 'Pantau kehadiran 4 status, foto karya mingguan, raport standar, hingga sertifikat terverifikasi.' },
]

function runFinder() {
  const query = {}
  if (finderJenjang.value) query.jenjang = finderJenjang.value
  if (finderMode.value) query.tipe = finderMode.value
  router.push({ name: 'public.programs', query })
}

onMounted(async () => {
  try {
    const { data } = await api.get('/public/portal-summary')
    const d = data.data
    if (d?.brand) brand.value = { ...brand.value, ...d.brand }
    if (Array.isArray(d?.banners)) banners.value = d.banners
    if (d?.stats) stats.value = d.stats
    if (d?.programs) livePrograms.value = d.programs
    if (d?.branches) branches.value = d.branches
    if (d?.careers) careers.value = d.careers
  } catch {
    // resilient fallback
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="min-h-screen bg-[#FAF8F4] pb-20 text-slate-800 antialiased md:pb-0">
    <!-- Dynamic Promo Ribbon -->
    <div v-if="ribbonBanner" class="text-white" :style="{ backgroundColor: ribbonBanner.bg_color || brand.primary_color }">
      <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-2 text-xs sm:px-6">
        <div class="flex flex-wrap items-center gap-2">
          <span class="rounded px-2 py-0.5 text-[10px] font-extrabold text-[#0B2A5B]" :style="{ backgroundColor: brand.accent_color }">{{ ribbonBanner.badge }}</span>
          <span class="font-bold">{{ ribbonBanner.title }}</span>
        </div>
        <a href="#promo-slider" class="rounded-full bg-white/15 px-3 py-0.5 font-bold text-amber-300 hover:bg-white/25">{{ ribbonBanner.cta_text }}</a>
      </div>
    </div>

    <!-- Clean Sticky Navbar -->
    <header class="sticky top-0 z-40 border-b border-stone-200/80 bg-[#FAF8F4]/95 backdrop-blur">
      <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
        <RouterLink to="/" class="flex items-center gap-2.5">
          <img :src="brand.global_logo_url || defaultLogoMark" :alt="brand.brand_name" class="h-9 w-9 rounded-xl bg-white object-contain p-0.5 shadow-xs" />
          <div class="leading-tight">
            <span class="block text-base font-extrabold tracking-tight" :style="{ color: brand.primary_color }">{{ brand.brand_name }}</span>
            <span class="block text-[10px] font-semibold uppercase tracking-widest text-stone-500">{{ brand.tagline }}</span>
          </div>
        </RouterLink>

        <nav class="hidden items-center gap-5 text-sm font-semibold text-stone-600 md:flex">
          <RouterLink to="/program" class="hover:text-slate-900">Program</RouterLink>
          <RouterLink to="/karya" class="hover:text-slate-900">Karya Siswa</RouterLink>
          <RouterLink to="/kemitraan-sekolah" class="hover:text-slate-900">Untuk Sekolah</RouterLink>
          <a href="#cabang" class="hover:text-slate-900">Cabang</a>
          <RouterLink to="/blog" class="hover:text-slate-900">Blog</RouterLink>
          <RouterLink to="/karir" class="hover:text-slate-900">Karir</RouterLink>
          <RouterLink to="/verifikasi-sertifikat" class="hover:text-slate-900">Cek Sertifikat</RouterLink>
        </nav>

        <div class="hidden items-center gap-2 md:flex">
          <RouterLink to="/masuk-siswa" class="rounded-full px-3 py-2 text-xs font-bold text-amber-800 hover:bg-amber-100/70">Portal Siswa</RouterLink>
          <RouterLink to="/login" class="rounded-full border border-stone-300 bg-white px-4 py-2 text-xs font-bold text-slate-800 hover:bg-stone-100">Masuk Portal</RouterLink>
          <RouterLink to="/daftar-trial" class="rounded-full px-5 py-2 text-xs font-extrabold text-[#0B2A5B] shadow-sm hover:brightness-95" :style="{ backgroundColor: brand.accent_color }">{{ brand.hero_cta_text }}</RouterLink>
        </div>

        <button type="button" class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-slate-800 md:hidden" aria-label="Buka navigasi" @click="mobileMenu = !mobileMenu">
          <span class="material-symbols-outlined">{{ mobileMenu ? 'close' : 'menu' }}</span>
        </button>
      </div>

      <div v-if="mobileMenu" class="flex flex-col gap-2 border-t border-stone-200 bg-white px-4 py-4 text-sm font-semibold text-slate-800 md:hidden">
        <RouterLink to="/program" class="py-2" @click="mobileMenu = false">Katalog Program</RouterLink>
        <RouterLink to="/karya" class="py-2" @click="mobileMenu = false">Karya Siswa</RouterLink>
        <RouterLink to="/kemitraan-sekolah" class="py-2" @click="mobileMenu = false">Untuk Sekolah (B2B)</RouterLink>
        <RouterLink to="/blog" class="py-2" @click="mobileMenu = false">Blog Edukasi</RouterLink>
        <RouterLink to="/karir" class="py-2" @click="mobileMenu = false">Karir &amp; Trainer</RouterLink>
        <RouterLink to="/verifikasi-sertifikat" class="py-2" @click="mobileMenu = false">Verifikasi Sertifikat</RouterLink>
        <RouterLink to="/masuk-siswa" class="py-2 text-amber-800" @click="mobileMenu = false">Portal Siswa (PIN)</RouterLink>
        <div class="mt-2 grid grid-cols-2 gap-2 border-t border-stone-200 pt-3">
          <RouterLink to="/login" class="rounded-full border border-stone-300 py-2.5 text-center" @click="mobileMenu = false">Masuk Portal</RouterLink>
          <RouterLink to="/daftar" class="rounded-full py-2.5 text-center font-extrabold text-[#0B2A5B]" :style="{ backgroundColor: brand.accent_color }" @click="mobileMenu = false">Daftar Akun</RouterLink>
        </div>
      </div>
    </header>

    <main>
      <!-- 1. Hero + Interactive Quick Program Finder -->
      <section v-if="brand.show_hero !== false" class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:py-16">
        <div class="grid items-center gap-10 lg:grid-cols-12">
          <div class="flex flex-col gap-5 lg:col-span-7">
            <span class="inline-flex items-center gap-2 self-start rounded-full border border-amber-300 bg-amber-50 px-4 py-1.5 text-xs font-bold text-amber-900">
              <span class="h-2 w-2 rounded-full bg-amber-500"></span>
              <span>{{ brand.hero_badge }}</span>
            </span>
            <h1 class="text-3xl font-extrabold leading-tight tracking-tight text-slate-900 sm:text-5xl">{{ brand.hero_headline }}</h1>
            <p class="max-w-2xl text-base leading-relaxed text-stone-600 sm:text-lg">{{ brand.hero_description }}</p>
            <div class="flex flex-wrap gap-3 pt-1">
              <RouterLink to="/daftar-trial" class="inline-flex min-h-[50px] items-center gap-2 rounded-full px-7 text-sm font-extrabold text-white shadow-lg hover:opacity-95" :style="{ backgroundColor: brand.primary_color }">
                <span>{{ brand.hero_cta_text }}</span>
                <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
              </RouterLink>
              <RouterLink to="/daftar-program" class="inline-flex min-h-[50px] items-center gap-2 rounded-full border-2 border-[#0B2A5B] bg-white px-6 text-sm font-extrabold text-[#0B2A5B] hover:bg-blue-50">
                <span>Daftar Program Langsung</span>
              </RouterLink>
              <RouterLink to="/daftar" class="inline-flex min-h-[50px] items-center gap-2 rounded-full border border-stone-300 bg-white px-6 text-sm font-bold text-slate-800 hover:bg-stone-50">
                <span>Daftar Akun Gmail</span>
              </RouterLink>
            </div>
          </div>

          <div class="rounded-3xl border border-stone-200 bg-white p-6 shadow-xl lg:col-span-5">
            <div class="mb-4 grid grid-cols-2 gap-2.5">
              <RouterLink to="/karya" class="as-float rounded-2xl border border-blue-100 bg-blue-50/70 p-3 text-xs">
                <b class="block text-[#0B2A5B]">Galeri Karya Anak</b>
                <span class="text-[11px] text-blue-700">Lihat proyek nyata →</span>
              </RouterLink>
              <RouterLink to="/masuk-siswa" class="as-float rounded-2xl border border-amber-200 bg-amber-50/80 p-3 text-xs">
                <b class="block text-[#0B2A5B]">Portal Siswa PIN</b>
                <span class="text-[11px] text-amber-900">Ruang belajar anak →</span>
              </RouterLink>
            </div>
            <span class="text-xs font-extrabold uppercase tracking-wider text-amber-700">Pencari Kelas Cepat</span>
            <h2 class="mt-1 text-xl font-extrabold" :style="{ color: brand.primary_color }">Temukan Program &amp; Jadwal Trial</h2>
            <form class="mt-4 flex flex-col gap-3" @submit.prevent="runFinder">
              <div class="grid grid-cols-4 gap-2">
                <button v-for="j in [{v:'',l:'Semua'},{v:'SD',l:'SD'},{v:'SMP',l:'SMP'},{v:'SMA',l:'SMA'}]" :key="j.l" type="button" class="min-h-[40px] rounded-xl text-xs font-bold" :class="finderJenjang === j.v ? 'brand-bg-primary text-white' : 'bg-stone-100 text-stone-700'" @click="finderJenjang = j.v">{{ j.l }}</button>
              </div>
              <div class="grid grid-cols-3 gap-2">
                <button v-for="m in [{v:'',l:'Semua'},{v:'offline',l:'Tatap Muka'},{v:'online',l:'Online'}]" :key="m.l" type="button" class="min-h-[40px] rounded-xl text-xs font-bold" :class="finderMode === m.v ? 'bg-blue-700 text-white' : 'bg-blue-50 text-blue-900'" @click="finderMode = m.v">{{ m.l }}</button>
              </div>
              <button type="submit" class="mt-1 flex min-h-[46px] items-center justify-center gap-2 rounded-full text-sm font-bold text-white shadow-md hover:opacity-95" :style="{ backgroundColor: brand.primary_color }">
                <span class="material-symbols-outlined text-[18px]">search</span><span>Lihat Program &amp; Sisa Kursi</span>
              </button>
            </form>
            <p class="mt-3 text-center text-xs text-stone-500">Slot penuh? <RouterLink to="/waitlist" class="font-bold text-blue-700 hover:underline">Masuk Daftar Tunggu Prioritas</RouterLink></p>
          </div>
        </div>
      </section>

      <!-- 2. Visual Promo Poster Slider -->
      <section v-if="brand.show_promo_slider !== false && activeSlide" id="promo-slider" class="mx-auto max-w-7xl px-4 pb-12 sm:px-6">
        <div class="mb-3 flex items-center justify-between">
          <h2 class="text-xl font-extrabold" :style="{ color: brand.primary_color }">Highlight Event &amp; Penawaran</h2>
          <div v-if="sliderBanners.length > 1" class="flex gap-1.5">
            <button type="button" class="flex h-9 w-9 items-center justify-center rounded-full border border-stone-300 bg-white" @click="bannerIdx = (bannerIdx - 1 + sliderBanners.length) % sliderBanners.length"><span class="material-symbols-outlined text-[18px]">chevron_left</span></button>
            <button type="button" class="flex h-9 w-9 items-center justify-center rounded-full border border-stone-300 bg-white" @click="bannerIdx = (bannerIdx + 1) % sliderBanners.length"><span class="material-symbols-outlined text-[18px]">chevron_right</span></button>
          </div>
        </div>
        <div class="overflow-hidden rounded-3xl border border-stone-200 bg-white shadow-md">
          <div class="grid lg:grid-cols-12">
            <div v-if="activeSlide.poster_url" class="min-h-[220px] bg-slate-900 lg:col-span-6">
              <img :src="activeSlide.poster_url" :alt="activeSlide.title" class="h-full w-full object-cover" />
            </div>
            <div class="flex flex-col justify-between gap-4 p-6 sm:p-8" :class="activeSlide.poster_url ? 'lg:col-span-6' : 'lg:col-span-12'">
              <div>
                <span class="rounded-full px-3 py-1 text-[10px] font-extrabold text-[#0B2A5B]" :style="{ backgroundColor: brand.accent_color }">{{ activeSlide.badge }}</span>
                <h3 class="mt-3 text-2xl font-extrabold text-slate-900">{{ activeSlide.title }}</h3>
                <p class="mt-2 text-sm text-stone-600">{{ activeSlide.subtitle }}</p>
                <p v-if="activeSlide.voucher_code" class="mt-2 inline-block rounded-lg bg-emerald-50 px-3 py-1 font-mono text-xs font-bold text-emerald-800">Kode Promo: {{ activeSlide.voucher_code }}</p>
              </div>
              <div class="flex flex-wrap gap-2">
                <RouterLink :to="activeSlide.cta_url || '/daftar-trial'" class="inline-flex min-h-[44px] items-center rounded-full px-6 text-xs font-extrabold text-white" :style="{ backgroundColor: brand.primary_color }">{{ activeSlide.cta_text }}</RouterLink>
                <a v-if="activeSlide.attachment_url" :href="activeSlide.attachment_url" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center gap-1 rounded-full border border-stone-300 bg-[#FAF8F4] px-4 text-xs font-bold text-slate-800">
                  <span class="material-symbols-outlined text-[16px] text-red-600">picture_as_pdf</span><span>{{ activeSlide.attachment_name || 'Unduh Brosur PDF' }}</span>
                </a>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- 3. Trust Strip -->
      <section v-if="brand.show_stats !== false" class="border-y border-stone-200 bg-white px-4 py-8">
        <div class="mx-auto grid max-w-7xl grid-cols-2 gap-4 text-center sm:grid-cols-4">
          <div class="rounded-2xl bg-[#FAF8F4] p-4"><p class="text-2xl font-extrabold" :style="{ color: brand.primary_color }">{{ brand.stat_students_override || stats.students_count || 1000 }}+</p><p class="text-xs font-semibold text-stone-500">Pelajar Aktif</p></div>
          <div class="rounded-2xl bg-[#FAF8F4] p-4"><p class="text-2xl font-extrabold" :style="{ color: brand.primary_color }">{{ stats.programs_count || displayedPrograms.length }}+</p><p class="text-xs font-semibold text-stone-500">Program Terstruktur</p></div>
          <div class="rounded-2xl bg-[#FAF8F4] p-4"><p class="text-2xl font-extrabold text-emerald-700">{{ brand.stat_partners_count || 26 }}+</p><p class="text-xs font-semibold text-stone-500">Mitra Sekolah</p></div>
          <div class="rounded-2xl bg-[#FAF8F4] p-4"><p class="text-2xl font-extrabold text-blue-700">{{ stats.upcoming_trial_slots }}</p><p class="text-xs font-semibold text-stone-500">Jadwal Trial Terbuka</p></div>
        </div>
      </section>

      <!-- 4. Live Program Catalog -->
      <section v-if="brand.show_programs !== false" id="program" class="mx-auto max-w-7xl px-4 py-14">
        <div class="flex flex-wrap items-end justify-between gap-4">
          <div>
            <span class="text-xs font-extrabold uppercase tracking-widest text-amber-700">Kurikulum Bertingkat</span>
            <h2 class="mt-1 text-3xl font-extrabold" :style="{ color: brand.primary_color }">Pilihan Program Belajar</h2>
          </div>
          <div class="flex flex-wrap gap-2">
            <button v-for="t in ['ALL', 'SD', 'SMP', 'SMA']" :key="t" type="button" class="min-h-[40px] rounded-full px-4 text-xs font-bold" :class="activeTab === t ? 'brand-bg-primary text-white' : 'bg-white border border-stone-200 text-stone-700'" @click="activeTab = t">{{ t === 'ALL' ? 'Semua Jenjang' : 'Jenjang ' + t }}</button>
          </div>
        </div>

        <div v-if="loading" class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><div v-for="i in 3" :key="i" class="h-52 animate-pulse rounded-3xl bg-stone-200"></div></div>
        <div v-else class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          <article v-for="p in displayedPrograms" :key="p.id || p.name" class="as-card-lift flex flex-col overflow-hidden rounded-3xl border border-stone-200 bg-white shadow-xs">
            <img v-if="p.cover_image_url" :src="p.cover_image_url" :alt="p.name" class="h-36 w-full object-cover" />
            <div class="flex flex-1 flex-col gap-3 p-6">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex gap-1.5">
                  <span v-if="p.jenjang" class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-bold text-blue-700">{{ p.jenjang }}</span>
                  <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-semibold capitalize text-stone-600">{{ p.tipe }}</span>
                  <span v-if="p.sessions_quota" class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-bold text-amber-900">{{ p.sessions_quota }} sesi</span>
                </div>
                <span v-if="p.upcoming_slots_count > 0" class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">{{ p.upcoming_slots_count }} slot trial</span>
              </div>
              <h3 class="text-lg font-extrabold" :style="{ color: brand.primary_color }">{{ p.name }}</h3>
              <p class="line-clamp-3 text-sm text-stone-600">{{ p.description }}</p>
              <div v-if="p.levels?.length" class="flex flex-wrap gap-1.5">
                <span v-for="lvl in p.levels.slice(0, 3)" :key="lvl.id" class="rounded-lg bg-amber-50 px-2 py-0.5 text-[11px] font-bold text-amber-900">{{ lvl.name }}</span>
              </div>
              <div class="mt-auto flex items-center justify-between border-t border-stone-100 pt-4">
                <span class="text-base font-extrabold" :style="{ color: brand.primary_color }">{{ formatRupiah(p.price) }}</span>
                <div class="flex items-center gap-1.5">
                  <a v-if="p.syllabus_pdf_url" :href="p.syllabus_pdf_url" target="_blank" rel="noopener" title="Unduh Silabus PDF" class="flex h-9 w-9 items-center justify-center rounded-full border border-stone-200 text-stone-600 hover:bg-stone-100"><span class="material-symbols-outlined text-[18px]">description</span></a>
                  <RouterLink :to="p.id ? { name: 'public.program-detail', params: { id: p.id } } : { name: 'public.trial-registration' }" class="inline-flex min-h-[40px] items-center gap-1 rounded-full bg-blue-50 px-4 text-xs font-extrabold text-blue-700 hover:bg-blue-700 hover:text-white">Coba Gratis →</RouterLink>
                </div>
              </div>
            </div>
          </article>
        </div>
      </section>

      <!-- 5. 4-Step Journey -->
      <section id="alur" class="border-t border-stone-200 bg-white px-4 py-14">
        <div class="mx-auto max-w-7xl">
          <h2 class="text-center text-3xl font-extrabold" :style="{ color: brand.primary_color }">4 Langkah Mudah Memulai di {{ brand.brand_name }}</h2>
          <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="s in journeySteps" :key="s.step" class="flex flex-col gap-3 rounded-3xl border border-stone-200 bg-[#FAF8F4] p-6">
              <div class="flex items-center justify-between">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-white text-blue-700 shadow-xs"><span class="material-symbols-outlined">{{ s.icon }}</span></span>
                <span class="text-2xl font-black text-stone-300">{{ s.step }}</span>
              </div>
              <h3 class="text-base font-extrabold text-slate-900">{{ s.title }}</h3>
              <p class="text-sm text-stone-600">{{ s.desc }}</p>
            </div>
          </div>
        </div>
      </section>

      <!-- 6. Branches & Careers -->
      <section v-if="brand.show_branches !== false" id="cabang" class="mx-auto max-w-7xl px-4 py-14">
        <div class="grid gap-8 lg:grid-cols-12">
          <div class="lg:col-span-7">
            <span class="text-xs font-extrabold uppercase tracking-widest text-amber-700">Lokasi Kami</span>
            <h2 class="mt-1 text-3xl font-extrabold" :style="{ color: brand.primary_color }">Belajar Tatap Muka di Cabang atau Online</h2>
            <div v-if="branches.length" class="mt-6 grid gap-3 sm:grid-cols-2">
              <RouterLink v-for="b in branches" :key="b.id" :to="'/cabang/' + b.code" class="as-card-lift block overflow-hidden rounded-2xl border border-stone-200 bg-white">
                <img v-if="b.photo_url" :src="b.photo_url" :alt="b.name" class="h-28 w-full object-cover" />
                <div class="p-4">
                  <div class="flex items-center justify-between font-extrabold text-[#0B2A5B]"><span class="flex items-center gap-1.5"><span class="material-symbols-outlined text-blue-600">location_on</span><span>{{ b.name }}</span></span><span class="text-xs text-blue-700">Detail →</span></div>
                  <p class="mt-1 text-xs text-stone-600">{{ b.address || 'Tersedia kelas reguler & sesi trial mingguan.' }}</p>
                  <p v-if="b.operating_hours" class="mt-1 text-[11px] font-semibold text-stone-500">{{ b.operating_hours }}</p>
                </div>
              </RouterLink>
            </div>
            <p v-else class="mt-4 text-sm text-stone-600">Tersedia di Bandung (Cisaranten Wetan, Jatinangor, Ranggamalela) serta kelas Online interaktif seluruh Indonesia.</p>
          </div>
          <div class="flex flex-col justify-between gap-4 rounded-3xl p-6 text-white lg:col-span-5" :style="{ backgroundColor: brand.primary_color }">
            <div>
              <span class="rounded-full bg-amber-400/20 px-3 py-1 text-xs font-bold text-amber-300">{{ brand.brand_name }} Karir</span>
              <h3 class="mt-3 text-2xl font-extrabold">Bergabung Sebagai Trainer &amp; Tim Kami</h3>
              <p class="mt-2 text-sm text-blue-100">Punya passion di dunia pendidikan teknologi? Lamar langsung lewat portal karir kami.</p>
              <ul v-if="careers.length" class="mt-4 space-y-2">
                <li v-for="c in careers" :key="c.slug">
                  <RouterLink :to="'/karir/' + c.slug" class="flex items-center justify-between rounded-xl bg-white/10 px-3 py-2 text-xs font-bold hover:bg-white/20">
                    <span>{{ c.title }} ({{ c.branch }})</span><span>→</span>
                  </RouterLink>
                </li>
              </ul>
            </div>
            <RouterLink to="/karir" class="inline-flex min-h-[46px] items-center justify-center rounded-full px-6 text-sm font-extrabold text-[#0B2A5B] hover:brightness-95" :style="{ backgroundColor: brand.accent_color }">Lihat Semua Lowongan</RouterLink>
          </div>
        </div>
      </section>

      <!-- 7. FAQ -->
      <section v-if="brand.show_faq !== false" id="faq" class="border-t border-stone-200 bg-white px-4 py-14">
        <div class="mx-auto max-w-3xl">
          <h2 class="text-center text-3xl font-extrabold" :style="{ color: brand.primary_color }">Pertanyaan yang Sering Ditanyakan</h2>
          <div class="mt-8 flex flex-col gap-3">
            <details v-for="(f, idx) in displayedFaqs" :key="f.q" :open="idx === 0" class="rounded-2xl border border-stone-200 bg-[#FAF8F4] p-5">
              <summary class="cursor-pointer font-bold text-slate-900">{{ f.q }}</summary>
              <p class="mt-2 text-sm leading-relaxed text-stone-600">{{ f.a }}</p>
            </details>
          </div>
        </div>
      </section>
    </main>

    <!-- Footer -->
    <footer class="px-4 py-12 text-blue-100" :style="{ backgroundColor: brand.primary_color }">
      <div class="mx-auto grid max-w-7xl gap-8 sm:grid-cols-2 lg:grid-cols-4">
        <div>
          <div class="flex items-center gap-2.5">
            <img :src="brand.global_logo_url || defaultLogoMark" :alt="brand.brand_name" class="h-8 w-8 rounded-lg bg-white object-contain p-0.5" />
            <p class="text-lg font-extrabold text-white">{{ brand.brand_name }}</p>
          </div>
          <p class="mt-2 text-xs leading-relaxed text-blue-200">{{ brand.office_address }}</p>
        </div>
        <div>
          <p class="text-xs font-bold uppercase tracking-wider text-amber-300">Untuk Orang Tua</p>
          <ul class="mt-3 space-y-2 text-sm">
            <li><RouterLink to="/program" class="hover:text-white">Katalog Program</RouterLink></li>
            <li><RouterLink to="/karya" class="hover:text-white">Galeri Karya Siswa</RouterLink></li>
            <li><RouterLink to="/kemitraan-sekolah" class="hover:text-white">Kemitraan Sekolah (B2B)</RouterLink></li>
            <li><RouterLink to="/blog" class="hover:text-white">Blog Edukasi</RouterLink></li>
            <li><RouterLink to="/daftar-trial" class="hover:text-white">Daftar Trial Gratis</RouterLink></li>
            <li><RouterLink to="/daftar-program" class="hover:text-white">Daftar Program Langsung</RouterLink></li>
          </ul>
        </div>
        <div>
          <p class="text-xs font-bold uppercase tracking-wider text-amber-300">Layanan &amp; Legal</p>
          <ul class="mt-3 space-y-2 text-sm">
            <li><RouterLink to="/login" class="hover:text-white">Masuk Portal (Semua Role)</RouterLink></li>
            <li><RouterLink to="/verifikasi-sertifikat" class="hover:text-white">Verifikasi Sertifikat Digital</RouterLink></li>
            <li><RouterLink to="/karir" class="hover:text-white">Karir &amp; Rekrutmen Trainer</RouterLink></li>
            <li><RouterLink to="/tentang-kami" class="hover:text-white">Tentang Kami</RouterLink></li>
            <li><RouterLink to="/kebijakan-privasi" class="hover:text-white">Kebijakan Privasi (UU PDP)</RouterLink></li>
            <li><RouterLink to="/syarat-ketentuan" class="hover:text-white">Syarat &amp; Ketentuan</RouterLink></li>
          </ul>
        </div>
        <div>
          <p class="text-xs font-bold uppercase tracking-wider text-amber-300">Konsultasi</p>
          <a :href="whatsappLink('Halo ' + brand.brand_name + ', saya ingin konsultasi pilihan program untuk anak saya.')" target="_blank" rel="noopener" class="mt-3 inline-flex min-h-[42px] items-center gap-2 rounded-full bg-emerald-500 px-5 text-xs font-extrabold text-white hover:bg-emerald-600">
            <span class="material-symbols-outlined text-[18px]">chat</span><span>Chat WhatsApp Admin</span>
          </a>
        </div>
      </div>
      <div class="mx-auto mt-10 max-w-7xl border-t border-white/10 pt-6 text-center text-xs text-blue-300">© 2026 {{ brand.brand_name }} Indonesia. Seluruh hak cipta dilindungi.</div>
    </footer>

    <!-- Sticky Mobile Action Bar -->
    <div class="fixed inset-x-0 bottom-0 z-40 grid grid-cols-2 gap-2 border-t border-stone-200 bg-white/95 p-3 shadow-2xl backdrop-blur md:hidden">
      <a :href="whatsappLink('Halo ' + brand.brand_name + ', saya ingin tanya jadwal trial.')" target="_blank" rel="noopener" class="flex min-h-[44px] items-center justify-center gap-1.5 rounded-full border border-emerald-600 text-xs font-extrabold text-emerald-700">
        <span class="material-symbols-outlined text-[18px]">chat</span><span>WhatsApp</span>
      </a>
      <RouterLink to="/daftar-trial" class="flex min-h-[44px] items-center justify-center rounded-full text-xs font-extrabold text-white shadow" :style="{ backgroundColor: brand.primary_color }">Trial Gratis</RouterLink>
    </div>
  </div>
</template>
