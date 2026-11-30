<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
// Daftar program aktif untuk publik (PUB-01). Tanpa login.
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import api from '@/lib/api'
import { formatRupiah, unwrap } from '@/lib/format'

const route = useRoute()
const programs = ref([])
const loading = ref(true)
const failed = ref(false)
const search = ref(String(route.query.q || ''))
const selectedJenjang = ref(String(route.query.jenjang || '').toUpperCase())
const selectedTipe = ref(String(route.query.tipe || '').toLowerCase())

const JENJANG_OPTIONS = ['', 'SD', 'SMP', 'SMA']
const TIPE_OPTIONS = [
  { value: '', label: 'Semua Mode' },
  { value: 'offline', label: 'Tatap Muka' },
  { value: 'online', label: 'Online' },
]

const filteredPrograms = computed(() => {
  const q = search.value.trim().toLowerCase()
  return programs.value.filter((p) => {
    if (selectedJenjang.value && String(p.jenjang || '').toUpperCase() !== selectedJenjang.value) return false
    if (selectedTipe.value && String(p.tipe || '').toLowerCase() !== selectedTipe.value) return false
    if (q && !(String(p.name || '').toLowerCase().includes(q) || String(p.description || '').toLowerCase().includes(q))) return false
    return true
  })
})

function resetFilters() {
  search.value = ''
  selectedJenjang.value = ''
  selectedTipe.value = ''
}

onMounted(async () => {
  try {
    const { data } = await api.get('/public/programs')
    programs.value = unwrap(data)
  } catch (e) {
    failed.value = true
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="min-h-screen bg-slate-50 font-landing">
    <header class="bg-brandNavy text-white">
      <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-4">
        <RouterLink to="/" class="flex items-center gap-2 text-lg font-extrabold tracking-tight"><BrandLogo tile size="h-9" />AfterSchola</RouterLink>
        <RouterLink :to="{ name: 'login' }" class="text-sm font-semibold text-white/90 hover:text-brandSun">Masuk</RouterLink>
      </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-10">
      <h1 class="text-3xl font-extrabold text-brandNavy">Program Kami</h1>
      <p class="mt-2 text-sm text-slate-600">Pilih program, lalu coba kelas pertama secara gratis.</p>

      <section class="mt-6 flex flex-col gap-3 rounded-2xl bg-white p-4 shadow-sm">
        <div class="relative">
          <span class="material-symbols-outlined pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[20px] text-slate-400" aria-hidden="true">search</span>
          <input
            v-model="search"
            type="search"
            placeholder="Cari program (mis. Coding, Robotika, Desain)..."
            class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-slate-50 py-2.5 pl-10 pr-4 text-sm text-slate-800 focus:border-blue-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100"
          />
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button
            v-for="j in JENJANG_OPTIONS"
            :key="j || 'all-j'"
            type="button"
            class="min-h-[40px] rounded-full px-3.5 py-1.5 text-xs font-bold transition-colors"
            :class="selectedJenjang === j ? 'bg-brandNavy text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
            @click="selectedJenjang = j"
          >
            {{ j ? 'Jenjang ' + j : 'Semua Jenjang' }}
          </button>
          <span class="hidden h-5 w-px bg-slate-200 sm:inline-block" aria-hidden="true"></span>
          <button
            v-for="t in TIPE_OPTIONS"
            :key="t.value || 'all-t'"
            type="button"
            class="min-h-[40px] rounded-full px-3.5 py-1.5 text-xs font-bold transition-colors"
            :class="selectedTipe === t.value ? 'bg-blue-700 text-white' : 'bg-blue-50 text-blue-800 hover:bg-blue-100'"
            @click="selectedTipe = t.value"
          >
            {{ t.label }}
          </button>
        </div>
      </section>

      <div v-if="loading" class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div v-for="i in 3" :key="i" class="h-40 animate-pulse rounded-2xl bg-slate-200"></div>
      </div>
      <p v-else-if="failed" class="mt-8 text-sm text-red-700">Program belum dapat dimuat. Coba lagi beberapa saat.</p>
      <p v-else-if="!programs.length" class="mt-8 text-sm text-slate-600">Belum ada program yang dibuka.</p>
      <div v-else-if="!filteredPrograms.length" class="mt-8 flex flex-col items-center gap-3 rounded-2xl bg-white p-8 text-center shadow-sm">
        <p class="text-sm text-slate-600">Tidak ada program yang cocok dengan filter pilihan Anda.</p>
        <button type="button" class="min-h-[44px] rounded-full bg-brandNavy px-5 py-2 text-xs font-bold text-white hover:bg-blue-700" @click="resetFilters">Reset Filter</button>
      </div>

      <div v-else class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <RouterLink
          v-for="p in filteredPrograms"
          :key="p.id"
          :to="{ name: 'public.program-detail', params: { id: p.id } }"
          class="flex flex-col gap-3 rounded-2xl bg-white p-5 shadow-md transition-transform hover:-translate-y-1"
        >
          <div class="flex flex-wrap gap-2">
            <span v-if="p.jenjang" class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700">{{ p.jenjang }}</span>
            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold capitalize text-slate-600">{{ p.tipe }}</span>
          </div>
          <h2 class="text-lg font-bold text-brandNavy">{{ p.name }}</h2>
          <p v-if="p.description" class="line-clamp-3 text-sm text-slate-600">{{ p.description }}</p>
          <div v-if="p.levels?.length" class="flex flex-wrap gap-1.5">
            <span v-for="lvl in p.levels.slice(0, 3)" :key="lvl.id" class="rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800">{{ lvl.name }}</span>
            <span v-if="p.levels.length > 3" class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">+{{ p.levels.length - 3 }} level</span>
          </div>
          <div class="mt-auto flex items-center justify-between border-t border-slate-100 pt-3">
            <p class="text-base font-extrabold text-brandNavy">{{ formatRupiah(p.price) }}</p>
            <span class="inline-flex items-center gap-1 text-xs font-bold text-blue-700">Lihat &amp; Trial <span class="material-symbols-outlined text-[16px]" aria-hidden="true">arrow_forward</span></span>
          </div>
        </RouterLink>
      </div>
    </main>
  </div>
</template>
