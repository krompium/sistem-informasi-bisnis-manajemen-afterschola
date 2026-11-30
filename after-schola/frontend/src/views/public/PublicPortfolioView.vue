<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
// Public Student Project Portfolio Showcase (/karya) — Timedoor Academy-style project gallery.
import { computed, onMounted, ref } from 'vue'
import api from '@/lib/api'
import { unwrap } from '@/lib/format'

const loading = ref(true)
const items = ref([])
const activeCat = ref('')
const search = ref('')

const CATS = [
  { value: '', label: 'Semua Karya' },
  { value: 'game', label: 'Game Dev' },
  { value: 'website', label: 'Website' },
  { value: 'mobile_app', label: 'Mobile App' },
  { value: 'robotik_iot', label: 'Robotik & IoT' },
  { value: 'desain_animasi', label: 'Desain & Animasi' },
]

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  return items.value.filter((p) => {
    if (activeCat.value && p.portfolio_category !== activeCat.value) return false
    if (q && !(String(p.project_title || '').toLowerCase().includes(q) || String(p.program_name || '').toLowerCase().includes(q))) return false
    return true
  })
})

onMounted(async () => {
  try {
    const { data } = await api.get('/public/portfolios')
    items.value = unwrap(data)
  } catch {
    items.value = []
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold text-[#0B2A5B]"><BrandLogo size="h-8" />AFTER SCHOLA</RouterLink>
        <div class="flex items-center gap-3">
          <RouterLink to="/program" class="text-sm font-semibold text-slate-600 hover:text-blue-700">Program</RouterLink>
          <RouterLink to="/daftar-trial" class="rounded-full bg-amber-400 px-4 py-2 text-xs font-extrabold text-[#0B2A5B]">Trial Gratis</RouterLink>
        </div>
      </div>
    </header>

    <section class="bg-[#0B2A5B] px-4 py-12 text-white">
      <div class="mx-auto max-w-6xl">
        <span class="rounded-full bg-amber-400/20 px-3 py-1 text-xs font-bold text-amber-300">Student Portfolio Showcase</span>
        <h1 class="mt-3 text-3xl font-extrabold sm:text-4xl">Galeri Karya Nyata Siswa After Schola</h1>
        <p class="mt-2 max-w-2xl text-sm text-blue-100">Dari game interaktif, aplikasi web, hingga proyek robotika — hasil nyata pembelajaran berbasis proyek anak-anak Indonesia.</p>
      </div>
    </section>

    <main class="mx-auto max-w-6xl px-4 py-8">
      <div class="mb-6 flex flex-col gap-3 rounded-2xl bg-white p-4 shadow-xs sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap gap-2">
          <button v-for="c in CATS" :key="c.label" type="button" class="min-h-[38px] rounded-full px-3.5 text-xs font-bold" :class="activeCat === c.value ? 'bg-[#0B2A5B] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'" @click="activeCat = c.value">{{ c.label }}</button>
        </div>
        <input v-model="search" type="search" placeholder="Cari judul karya..." class="min-h-[40px] rounded-xl border border-slate-300 px-3 text-sm sm:w-64" />
      </div>

      <div v-if="loading" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><div v-for="i in 3" :key="i" class="h-56 animate-pulse rounded-3xl bg-slate-200"></div></div>
      <div v-else-if="!filtered.length" class="rounded-3xl bg-white p-10 text-center shadow-xs">
        <p class="text-sm text-slate-600">Belum ada karya siswa pada kategori ini. Anak Anda bisa menjadi kreator berikutnya!</p>
        <RouterLink to="/daftar-trial" class="mt-4 inline-flex min-h-[44px] items-center rounded-full bg-[#1D4ED8] px-6 text-xs font-bold text-white">Mulai Trial Gratis</RouterLink>
      </div>
      <div v-else class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        <article v-for="p in filtered" :key="p.id" class="flex flex-col overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xs transition-transform hover:-translate-y-1">
          <img v-if="p.image_url" :src="p.image_url" :alt="p.project_title" class="h-44 w-full object-cover" />
          <div v-else class="flex h-40 items-center justify-center bg-gradient-to-br from-[#0B2A5B] to-[#1D4ED8] text-amber-300"><span class="material-symbols-outlined text-5xl">code_blocks</span></div>
          <div class="flex flex-1 flex-col gap-2 p-5">
            <div class="flex items-center justify-between text-[11px] font-bold uppercase text-blue-700">
              <span>{{ p.portfolio_category }}</span><span>{{ p.jenjang || 'Reguler' }}</span>
            </div>
            <h2 class="text-lg font-extrabold text-[#0B2A5B]">{{ p.project_title }}</h2>
            <p class="text-xs font-semibold text-slate-500">Karya {{ p.student_display_name }} • {{ p.program_name }} ({{ p.branch_name }})</p>
            <p class="line-clamp-3 text-xs text-slate-600">{{ p.summary }}</p>
            <a v-if="p.project_url" :href="p.project_url" target="_blank" rel="noopener" class="mt-auto inline-flex min-h-[38px] items-center gap-1 pt-2 text-xs font-extrabold text-blue-700 hover:underline">Lihat Demo Proyek →</a>
          </div>
        </article>
      </div>
    </main>
  </div>
</template>
