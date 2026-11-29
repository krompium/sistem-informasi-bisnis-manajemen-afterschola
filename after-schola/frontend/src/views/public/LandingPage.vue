<script setup>
// Redesigned Commercial Public Portal (Patch 14): live API programs, interactive finder, branches, careers, QR verify & zero dead links.
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import api from '@/lib/api'
import { whatsappLink } from '@/lib/contact'
import { formatRupiah } from '@/lib/format'

const router = useRouter()
const loading = ref(true)
const mobileMenu = ref(false)
const finderJenjang = ref('')
const finderMode = ref('')
const activeTab = ref('ALL')

const stats = ref({ programs_count: 6, branches_count: 3, upcoming_trial_slots: 0, open_careers_count: 0, students_count: 0 })
const livePrograms = ref([])
const branches = ref([])
const careers = ref([])

const fallbackPrograms = [
  { id: null, name: 'Coding & Game Dev', jenjang: 'SD', tipe: 'offline', price: 450000, description: 'Belajar logika komputasi, Scratch, hingga membuat game & aplikasi interaktif.', levels: [{ id: 1, name: 'Beginner' }, { id: 2, name: 'Creator' }], upcoming_slots_count: 0 },
  { id: null, name: 'Robotika & IoT', jenjang: 'SMP', tipe: 'offline', price: 550000, description: 'Merakit sensor, mikrokontroler, dan robot cerdas berbasis proyek nyata.', levels: [{ id: 3, name: 'Dasar' }, { id: 4, name: 'Prototipe' }], upcoming_slots_count: 0 },
  { id: null, name: 'Python & AI Junior', jenjang: 'SMA', tipe: 'online', price: 600000, description: 'Pemrograman Python modern, analisis data, dan pengenalan kecerdasan buatan.', levels: [{ id: 5, name: 'Fundamental' }, { id: 6, name: 'Applied AI' }], upcoming_slots_count: 0 },
]

const displayedPrograms = computed(() => {
  const src = livePrograms.value.length ? livePrograms.value : fallbackPrograms
  if (activeTab.value === 'ALL') return src.slice(0, 6)
  return src.filter((p) => String(p.jenjang || '').toUpperCase() === activeTab.value).slice(0, 6)
})

const journeySteps = [
  { step: '01', icon: 'rocket_launch', title: 'Coba Trial Gratis', desc: 'Pilih cabang & jadwal terdekat. Anak mencoba kelas nyata didampingi trainer berpengalaman.' },
  { step: '02', icon: 'analytics', title: 'Asesmen & Rekomendasi Level', desc: 'Orang tua menerima hasil evaluasi antusiasme, logika, dan rekomendasi level paling pas di Portal.' },
  { step: '03', icon: 'qr_code_2', title: 'Daftar 1-Klik & Bayar Instan', desc: 'Data terisi otomatis. Bayar via QRIS atau Virtual Account dengan verifikasi lunas otomatis.' },
  { step: '04', icon: 'workspace_premium', title: 'Jurnal, Raport & Sertifikat QR', desc: 'Pantau kehadiran, catatan mingguan, grafik radar kompetensi, hingga sertifikat terverifikasi.' },
]

const faqs = [
  { q: 'Apakah anak yang belum pernah belajar coding bisa ikut?', a: 'Bisa sekali! Setiap peserta memulai dari sesi trial gratis agar trainer dapat memetakan level awal (Beginner, Intermediate, hingga Advanced) sesuai usia dan kesiapan anak.' },
  { q: 'Bagaimana orang tua memantau perkembangan anak setiap minggu?', a: 'Lewat Portal Orang Tua terintegrasi: Anda bisa melihat jadwal kelas (.ics), streak kehadiran, catatan progres dari trainer setiap pertemuan, raport grafik radar, dan sertifikat digital ber-QR.' },
  { q: 'Metode pembayaran apa saja yang didukung?', a: 'Mendukung pembayaran instan in-app via QRIS, Virtual Account bank (BCA, BNI, Mandiri), e-wallet GoPay dengan pelunasan otomatis, maupun transfer bank manual.' },
  { q: 'Apakah ada kelas tatap muka dan online?', a: 'Ya, After Schola menyediakan kelas tatap muka (onsite) di jaringan cabang kami serta kelas online interaktif yang bisa diikuti dari seluruh Indonesia.' },
  { q: 'Bagaimana jika slot trial yang diinginkan sedang penuh?', a: 'Anda dapat langsung masuk Daftar Tunggu (Waitlist) prioritas agar tim kami menghubungi Anda via WhatsApp begitu kursi baru dibuka.' },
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
    if (d?.stats) stats.value = d.stats
    if (d?.programs) livePrograms.value = d.programs
    if (d?.branches) branches.value = d.branches
    if (d?.careers) careers.value = d.careers
  } catch {
    /* keep resilient fallback UI */
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="min-h-screen bg-white pb-20 text-slate-800 antialiased md:pb-0">
    <!-- Sticky Commercial Navbar -->
    <header class="sticky top-0 z-40 border-b border-white/10 bg-[#0B2A5B]/95 text-white backdrop-blur">
      <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
        <RouterLink to="/" class="flex items-center gap-2.5">
          <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-400 text-[#0B2A5B] shadow-sm">
            <span class="material-symbols-outlined text-[22px]">auto_stories</span>
          </span>
          <div class="leading-tight">
            <span class="block text-base font-extrabold tracking-tight">AFTER SCHOLA</span>
            <span class="block text-[10px] font-semibold uppercase tracking-widest text-blue-200">Future Skills Academy</span>
          </div>
        </RouterLink>

        <nav class="hidden items-center gap-6 text-sm font-semibold text-blue-100 md:flex">
          <RouterLink to="/program" class="hover:text-amber-300">Program</RouterLink>
          <RouterLink to="/karya" class="hover:text-amber-300">Karya Siswa</RouterLink>
          <RouterLink to="/kemitraan-sekolah" class="hover:text-amber-300">Untuk Sekolah</RouterLink>
          <RouterLink to="/blog" class="hover:text-amber-300">Blog</RouterLink>
          <a href="#alur" class="hover:text-amber-300">Cara Kerja</a>
          <a href="#cabang" class="hover:text-amber-300">Cabang</a>
          <RouterLink to="/karir" class="hover:text-amber-300">Karir</RouterLink>
          <RouterLink to="/verifikasi-sertifikat" class="hover:text-amber-300">Cek Sertifikat</RouterLink>
        </nav>

        <div class="hidden items-center gap-2.5 md:flex">
          <RouterLink to="/masuk-siswa" class="rounded-full px-3 py-2 text-xs font-bold text-amber-300 hover:bg-white/10">Portal Siswa</RouterLink>
          <RouterLink to="/login" class="rounded-full px-4 py-2 text-sm font-semibold text-white/90 hover:bg-white/10">Masuk Portal</RouterLink>
          <RouterLink to="/daftar" class="rounded-full border border-white/30 px-4 py-2 text-sm font-semibold text-white hover:bg-white/10">Daftar Akun</RouterLink>
          <RouterLink to="/daftar-trial" class="rounded-full bg-amber-400 px-5 py-2 text-sm font-extrabold text-[#0B2A5B] shadow-md hover:bg-amber-300">Trial Gratis</RouterLink>
        </div>

        <button type="button" class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-white md:hidden" aria-label="Buka navigasi" @click="mobileMenu = !mobileMenu">
          <span class="material-symbols-outlined">{{ mobileMenu ? 'close' : 'menu' }}</span>
        </button>
      </div>

      <div v-if="mobileMenu" class="flex flex-col gap-2 border-t border-white/10 bg-[#0B2A5B] px-4 py-4 text-sm font-semibold md:hidden">
        <RouterLink to="/program" class="py-2" @click="mobileMenu = false">Katalog Program</RouterLink>
        <a href="#alur" class="py-2" @click="mobileMenu = false">Cara Kerja</a>
        <a href="#cabang" class="py-2" @click="mobileMenu = false">Lokasi Cabang</a>
        <RouterLink to="/karya" class="py-2" @click="mobileMenu = false">Karya Siswa</RouterLink>
        <RouterLink to="/kemitraan-sekolah" class="py-2" @click="mobileMenu = false">Untuk Sekolah (B2B)</RouterLink>
        <RouterLink to="/blog" class="py-2" @click="mobileMenu = false">Blog Edukasi</RouterLink>
        <RouterLink to="/karir" class="py-2" @click="mobileMenu = false">Karir &amp; Trainer</RouterLink>
        <RouterLink to="/verifikasi-sertifikat" class="py-2" @click="mobileMenu = false">Verifikasi Sertifikat</RouterLink>
        <RouterLink to="/masuk-siswa" class="py-2 text-amber-300" @click="mobileMenu = false">Portal Siswa (PIN)</RouterLink>
        <div class="mt-2 grid grid-cols-2 gap-2 border-t border-white/10 pt-3">
          <RouterLink to="/login" class="rounded-full border border-white/30 py-2.5 text-center" @click="mobileMenu = false">Masuk Portal</RouterLink>
          <RouterLink to="/daftar" class="rounded-full bg-amber-400 py-2.5 text-center font-extrabold text-[#0B2A5B]" @click="mobileMenu = false">Daftar Akun</RouterLink>
        </div>
      </div>
    </header>

    <main>
      <!-- 1. Hero + Interactive Program Finder -->
      <section class="relative overflow-hidden bg-gradient-to-br from-[#071D42] via-[#0B2A5B] to-[#1D4ED8] px-4 py-14 text-white sm:py-20">
        <div class="mx-auto grid max-w-7xl items-center gap-10 lg:grid-cols-12">
          <div class="flex flex-col gap-5 lg:col-span-7">
            <span class="inline-flex items-center gap-2 self-start rounded-full border border-white/20 bg-white/10 px-4 py-1.5 text-xs font-bold text-amber-300">
              <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
              <span>Platform Pembelajaran Afterschool SD, SMP &amp; SMA</span>
            </span>
            <h1 class="text-3xl font-extrabold leading-tight tracking-tight sm:text-5xl">
              Ubah Waktu Layar Anak Menjadi <span class="text-amber-300">Karya Teknologi, Logika &amp; Percaya Diri</span>
            </h1>
            <p class="max-w-2xl text-base text-blue-100 sm:text-lg">
              Kurikulum bertingkat Coding, Robotik, Bahasa Inggris &amp; Public Speaking dengan Portal Orang Tua real-time, raport grafik kompetensi, pembayaran QRIS/VA instan, dan sertifikat digital ber-QR.
            </p>
            <div class="flex flex-wrap gap-3 pt-1">
              <RouterLink to="/daftar-trial" class="inline-flex min-h-[50px] items-center gap-2 rounded-full bg-amber-400 px-7 text-sm font-extrabold text-[#0B2A5B] shadow-lg hover:bg-amber-300">
                <span>Coba Kelas Trial Gratis</span>
                <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
              </RouterLink>
              <RouterLink to="/daftar" class="inline-flex min-h-[50px] items-center gap-2 rounded-full border border-white/35 bg-white/10 px-6 text-sm font-bold text-white hover:bg-white/20">
                <span>Daftar Akun Gmail</span>
              </RouterLink>
            </div>
          </div>

          <!-- Interactive Program Finder Card -->
          <div class="rounded-3xl bg-white p-6 text-slate-800 shadow-2xl lg:col-span-5">
            <span class="text-xs font-extrabold uppercase tracking-wider text-blue-700">Pencari Kelas Cepat</span>
            <h2 class="mt-1 text-xl font-extrabold text-[#0B2A5B]">Temukan Program &amp; Jadwal Trial</h2>
            <p class="mt-1 text-xs text-slate-500">Pilih jenjang pendidikan anak dan mode belajar yang paling nyaman.</p>
            <form class="mt-4 flex flex-col gap-3" @submit.prevent="runFinder">
              <div>
                <span class="mb-1.5 block text-xs font-bold text-slate-600">Jenjang Anak</span>
                <div class="grid grid-cols-4 gap-2">
                  <button v-for="j in [{v:'',l:'Semua'},{v:'SD',l:'SD'},{v:'SMP',l:'SMP'},{v:'SMA',l:'SMA'}]" :key="j.l" type="button" class="min-h-[42px] rounded-xl text-xs font-bold transition-colors" :class="finderJenjang === j.v ? 'bg-[#0B2A5B] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'" @click="finderJenjang = j.v">{{ j.l }}</button>
                </div>
              </div>
              <div>
                <span class="mb-1.5 block text-xs font-bold text-slate-600">Mode Belajar</span>
                <div class="grid grid-cols-3 gap-2">
                  <button v-for="m in [{v:'',l:'Semua'},{v:'offline',l:'Tatap Muka'},{v:'online',l:'Online'}]" :key="m.l" type="button" class="min-h-[42px] rounded-xl text-xs font-bold transition-colors" :class="finderMode === m.v ? 'bg-blue-700 text-white' : 'bg-blue-50 text-blue-900 hover:bg-blue-100'" @click="finderMode = m.v">{{ m.l }}</button>
                </div>
              </div>
              <button type="submit" class="mt-2 flex min-h-[48px] items-center justify-center gap-2 rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white shadow-md hover:bg-blue-700">
                <span class="material-symbols-outlined text-[18px]">search</span>
                <span>Lihat Program &amp; Sisa Kursi</span>
              </button>
            </form>
            <p class="mt-3 text-center text-xs text-slate-500">Slot penuh? <RouterLink to="/waitlist" class="font-bold text-blue-700 hover:underline">Masuk Daftar Tunggu Prioritas</RouterLink></p>
          </div>
        </div>
      </section>

      <!-- 2. Live Trust & Metrics Strip -->
      <section class="border-b border-slate-100 bg-slate-50 px-4 py-8">
        <div class="mx-auto grid max-w-7xl grid-cols-2 gap-4 text-center sm:grid-cols-4">
          <div class="rounded-2xl bg-white p-4 shadow-xs"><p class="text-2xl font-extrabold text-[#0B2A5B]">{{ stats.programs_count || displayedPrograms.length }}+</p><p class="text-xs font-semibold text-slate-500">Program Terstruktur</p></div>
          <div class="rounded-2xl bg-white p-4 shadow-xs"><p class="text-2xl font-extrabold text-[#0B2A5B]">{{ stats.branches_count || 3 }}+</p><p class="text-xs font-semibold text-slate-500">Cabang &amp; Kelas Online</p></div>
          <div class="rounded-2xl bg-white p-4 shadow-xs"><p class="text-2xl font-extrabold text-emerald-700">{{ stats.upcoming_trial_slots }}</p><p class="text-xs font-semibold text-slate-500">Jadwal Trial Terbuka</p></div>
          <div class="rounded-2xl bg-white p-4 shadow-xs"><p class="text-2xl font-extrabold text-blue-700">100%</p><p class="text-xs font-semibold text-slate-500">Raport &amp; Sertifikat Digital</p></div>
        </div>
      </section>

      <!-- 3. Live Program Catalog by Education Level -->
      <section id="program" class="mx-auto max-w-7xl px-4 py-16">
        <div class="flex flex-wrap items-end justify-between gap-4">
          <div>
            <span class="text-xs font-extrabold uppercase tracking-widest text-blue-700">Kurikulum Bertingkat</span>
            <h2 class="mt-1 text-3xl font-extrabold text-[#0B2A5B]">Pilihan Program Belajar</h2>
          </div>
          <div class="flex flex-wrap gap-2">
            <button v-for="t in ['ALL', 'SD', 'SMP', 'SMA']" :key="t" type="button" class="min-h-[40px] rounded-full px-4 text-xs font-bold" :class="activeTab === t ? 'bg-[#0B2A5B] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'" @click="activeTab = t">{{ t === 'ALL' ? 'Semua Jenjang' : 'Jenjang ' + t }}</button>
          </div>
        </div>

        <div v-if="loading" class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><div v-for="i in 3" :key="i" class="h-52 animate-pulse rounded-3xl bg-slate-100"></div></div>
        <div v-else class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          <article v-for="p in displayedPrograms" :key="p.id || p.name" class="flex flex-col gap-3 rounded-3xl border border-slate-200 bg-white p-6 shadow-xs transition-all hover:-translate-y-1 hover:shadow-lg">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex gap-1.5">
                <span v-if="p.jenjang" class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-bold text-blue-700">{{ p.jenjang }}</span>
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold capitalize text-slate-600">{{ p.tipe }}</span>
              </div>
              <span v-if="p.upcoming_slots_count > 0" class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">{{ p.upcoming_slots_count }} slot trial</span>
            </div>
            <h3 class="text-lg font-extrabold text-[#0B2A5B]">{{ p.name }}</h3>
            <p class="line-clamp-3 text-sm text-slate-600">{{ p.description }}</p>
            <div v-if="p.levels?.length" class="flex flex-wrap gap-1.5">
              <span v-for="lvl in p.levels.slice(0, 3)" :key="lvl.id" class="rounded-lg bg-amber-50 px-2 py-0.5 text-[11px] font-bold text-amber-900">{{ lvl.name }}</span>
            </div>
            <div class="mt-auto flex items-center justify-between border-t border-slate-100 pt-4">
              <span class="text-base font-extrabold text-[#0B2A5B]">{{ formatRupiah(p.price) }}</span>
              <RouterLink :to="p.id ? { name: 'public.program-detail', params: { id: p.id } } : { name: 'public.trial-registration' }" class="inline-flex min-h-[40px] items-center gap-1 rounded-full bg-blue-50 px-4 text-xs font-extrabold text-blue-700 hover:bg-blue-700 hover:text-white">Coba Gratis →</RouterLink>
            </div>
          </article>
        </div>
        <div class="mt-8 text-center">
          <RouterLink to="/program" class="inline-flex min-h-[46px] items-center gap-2 rounded-full border border-slate-300 px-6 text-sm font-bold text-[#0B2A5B] hover:bg-slate-50">Lihat Semua Program &amp; Jadwal</RouterLink>
        </div>
      </section>

      <!-- 4. End-to-End 4-Step Commercial Parent Journey -->
      <section id="alur" class="bg-slate-50 px-4 py-16">
        <div class="mx-auto max-w-7xl">
          <div class="text-center">
            <span class="text-xs font-extrabold uppercase tracking-widest text-blue-700">Transparan &amp; Sistematis</span>
            <h2 class="mt-1 text-3xl font-extrabold text-[#0B2A5B]">4 Langkah Mudah Memulai di After Schola</h2>
          </div>
          <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="s in journeySteps" :key="s.step" class="flex flex-col gap-3 rounded-3xl bg-white p-6 shadow-xs">
              <div class="flex items-center justify-between">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-blue-50 text-blue-700"><span class="material-symbols-outlined">{{ s.icon }}</span></span>
                <span class="text-2xl font-black text-slate-200">{{ s.step }}</span>
              </div>
              <h3 class="text-base font-extrabold text-[#0B2A5B]">{{ s.title }}</h3>
              <p class="text-sm text-slate-600">{{ s.desc }}</p>
            </div>
          </div>
        </div>
      </section>

      <!-- 5. Branches & Careers Banner -->
      <section id="cabang" class="mx-auto max-w-7xl px-4 py-16">
        <div class="grid gap-8 lg:grid-cols-12">
          <div class="lg:col-span-7">
            <span class="text-xs font-extrabold uppercase tracking-widest text-blue-700">Lokasi Kami</span>
            <h2 class="mt-1 text-3xl font-extrabold text-[#0B2A5B]">Belajar Tatap Muka di Cabang atau Online</h2>
            <div v-if="branches.length" class="mt-6 grid gap-3 sm:grid-cols-2">
              <RouterLink v-for="b in branches" :key="b.id" :to="'/cabang/' + b.code" class="block rounded-2xl border border-slate-200 p-4 transition-colors hover:border-blue-400 hover:bg-blue-50/30">
                <div class="flex items-center justify-between font-extrabold text-[#0B2A5B]"><span class="flex items-center gap-2"><span class="material-symbols-outlined text-blue-600">location_on</span><span>{{ b.name }}</span></span><span class="text-xs text-blue-700">Detail →</span></div>
                <p class="mt-1 text-xs text-slate-600">{{ b.address || 'Tersedia kelas reguler & sesi trial mingguan.' }}</p>
              </RouterLink>
            </div>
            <p v-else class="mt-4 text-sm text-slate-600">Tersedia di Bandung (Cisaranten, Jatinangor, Ranggamalela) serta kelas Online interaktif seluruh Indonesia.</p>
          </div>
          <div class="flex flex-col justify-between gap-4 rounded-3xl bg-[#0B2A5B] p-6 text-white lg:col-span-5">
            <div>
              <span class="rounded-full bg-amber-400/20 px-3 py-1 text-xs font-bold text-amber-300">After Schola Karir</span>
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
            <RouterLink to="/karir" class="inline-flex min-h-[46px] items-center justify-center rounded-full bg-amber-400 px-6 text-sm font-extrabold text-[#0B2A5B] hover:bg-amber-300">Lihat Semua Lowongan</RouterLink>
          </div>
        </div>
      </section>

      <!-- 6. FAQ -->
      <section id="faq" class="bg-slate-50 px-4 py-16">
        <div class="mx-auto max-w-3xl">
          <h2 class="text-center text-3xl font-extrabold text-[#0B2A5B]">Pertanyaan yang Sering Ditanyakan</h2>
          <div class="mt-8 flex flex-col gap-3">
            <details v-for="(f, idx) in faqs" :key="f.q" :open="idx === 0" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
              <summary class="cursor-pointer font-bold text-[#0B2A5B]">{{ f.q }}</summary>
              <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ f.a }}</p>
            </details>
          </div>
        </div>
      </section>
    </main>

    <!-- Footer (Zero Dead Links) -->
    <footer class="bg-[#071D42] px-4 py-12 text-blue-100">
      <div class="mx-auto grid max-w-7xl gap-8 sm:grid-cols-2 lg:grid-cols-4">
        <div>
          <p class="text-lg font-extrabold text-white">AFTER SCHOLA</p>
          <p class="mt-2 text-xs leading-relaxed text-blue-200">Lembaga pendidikan afterschool terintegrasi untuk pengembangan talenta teknologi, bahasa, dan kreativitas anak Indonesia.</p>
        </div>
        <div>
          <p class="text-xs font-bold uppercase tracking-wider text-amber-300">Untuk Orang Tua</p>
          <ul class="mt-3 space-y-2 text-sm">
            <li><RouterLink to="/program" class="hover:text-white">Katalog Program</RouterLink></li>
            <li><RouterLink to="/karya" class="hover:text-white">Galeri Karya Siswa</RouterLink></li>
            <li><RouterLink to="/kemitraan-sekolah" class="hover:text-white">Kemitraan Sekolah (B2B)</RouterLink></li>
            <li><RouterLink to="/blog" class="hover:text-white">Blog Edukasi</RouterLink></li>
            <li><RouterLink to="/daftar-trial" class="hover:text-white">Daftar Trial Gratis</RouterLink></li>
            <li><RouterLink to="/waitlist" class="hover:text-white">Daftar Tunggu (Waitlist)</RouterLink></li>
            <li><RouterLink to="/daftar" class="hover:text-white">Buat Akun Gmail</RouterLink></li>
          </ul>
        </div>
        <div>
          <p class="text-xs font-bold uppercase tracking-wider text-amber-300">Layanan &amp; Portal</p>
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
          <p class="mt-3 text-xs text-blue-200">Butuh bantuan memilih program yang tepat untuk anak Anda?</p>
          <a :href="whatsappLink('Halo After Schola, saya ingin konsultasi pilihan program untuk anak saya.')" target="_blank" rel="noopener" class="mt-3 inline-flex min-h-[42px] items-center gap-2 rounded-full bg-emerald-500 px-5 text-xs font-extrabold text-white hover:bg-emerald-600">
            <span class="material-symbols-outlined text-[18px]">chat</span><span>Chat WhatsApp Admin</span>
          </a>
        </div>
      </div>
      <div class="mx-auto mt-10 max-w-7xl border-t border-white/10 pt-6 text-center text-xs text-blue-300">© 2026 After Schola Indonesia. Seluruh hak cipta dilindungi.</div>
    </footer>

    <!-- Sticky Mobile Action Bar (360px optimized) -->
    <div class="fixed inset-x-0 bottom-0 z-40 grid grid-cols-2 gap-2 border-t border-slate-200 bg-white/95 p-3 shadow-2xl backdrop-blur md:hidden">
      <a :href="whatsappLink('Halo After Schola, saya ingin tanya jadwal trial.')" target="_blank" rel="noopener" class="flex min-h-[44px] items-center justify-center gap-1.5 rounded-full border border-emerald-600 text-xs font-extrabold text-emerald-700">
        <span class="material-symbols-outlined text-[18px]">chat</span><span>WhatsApp</span>
      </a>
      <RouterLink to="/daftar-trial" class="flex min-h-[44px] items-center justify-center rounded-full bg-[#1D4ED8] text-xs font-extrabold text-white shadow">Trial Gratis</RouterLink>
    </div>
  </div>
</template>
