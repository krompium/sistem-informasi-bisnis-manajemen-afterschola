<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
// Public SEO Branch Detail Page (/cabang/:code): address, maps, live trial slots, open careers & student works.
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import api from '@/lib/api'
import { formatRupiah, formatStamp } from '@/lib/format'

const route = useRoute()
const loading = ref(true)
const branch = ref(null)
const error = ref('')

onMounted(async () => {
  try {
    const { data } = await api.get('/public/branches/' + encodeURIComponent(route.params.code))
    branch.value = data.data
  } catch {
    error.value = 'Cabang tidak ditemukan.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold text-[#0B2A5B]"><BrandLogo size="h-8" />AFTER SCHOLA</RouterLink>
        <RouterLink to="/daftar-trial" class="rounded-full bg-amber-400 px-4 py-2 text-xs font-extrabold text-[#0B2A5B]">Daftar Trial</RouterLink>
      </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-10">
      <div v-if="loading" class="h-44 animate-pulse rounded-3xl bg-slate-200"></div>
      <p v-else-if="error" class="rounded-2xl bg-red-50 p-6 text-sm text-red-700">{{ error }}</p>
      <div v-else-if="branch" class="flex flex-col gap-6">
        <section class="rounded-3xl bg-[#0B2A5B] p-6 text-white sm:p-8">
          <span class="rounded-full bg-white/15 px-3 py-1 text-xs font-bold text-amber-300">Cabang Resmi • {{ branch.code }}</span>
          <h1 class="mt-2 text-3xl font-extrabold">{{ branch.name }}</h1>
          <p class="mt-2 text-sm text-blue-100">{{ branch.address || 'Tersedia kelas tatap muka dan sesi trial mingguan.' }}</p>
          <div class="mt-4 flex flex-wrap gap-3">
            <RouterLink to="/daftar-trial" class="inline-flex min-h-[44px] items-center rounded-full bg-amber-400 px-6 text-xs font-extrabold text-[#0B2A5B]">Coba Trial di Cabang Ini</RouterLink>
            <a v-if="branch.latitude && branch.longitude" :href="`https://www.google.com/maps?q=${branch.latitude},${branch.longitude}`" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center gap-1 rounded-full border border-white/35 px-5 text-xs font-bold text-white">Buka Google Maps</a>
          </div>
        </section>

        <section class="rounded-3xl bg-white p-6 shadow-xs">
          <h2 class="text-xl font-extrabold text-[#0B2A5B]">Jadwal Trial Terdekat ({{ branch.upcoming_trial_slots.length }})</h2>
          <p v-if="!branch.upcoming_trial_slots.length" class="mt-2 text-sm text-slate-600">Slot sedang penuh. <RouterLink :to="{ name: 'public.waitlist', query: { branch: branch.id } }" class="font-bold text-blue-700 underline">Gabung Waitlist Cabang Ini</RouterLink></p>
          <div v-else class="mt-4 grid gap-3 sm:grid-cols-2">
            <div v-for="s in branch.upcoming_trial_slots" :key="s.id" class="flex items-center justify-between rounded-2xl border border-slate-200 p-4">
              <div>
                <p class="font-bold text-[#0B2A5B]">{{ s.program?.name }}</p>
                <p class="text-xs text-slate-600">{{ formatStamp(s.starts_at) }} • Sisa {{ s.remaining }} kursi</p>
                <p v-if="s.program" class="text-xs font-bold text-blue-700">{{ formatRupiah(s.program.price) }}</p>
              </div>
              <RouterLink :to="{ name: 'public.trial-registration', query: { program: s.program?.id, slot: s.id } }" class="rounded-full bg-[#1D4ED8] px-4 py-2 text-xs font-bold text-white">Pilih</RouterLink>
            </div>
          </div>
        </section>

        <section v-if="branch.portfolios.length" class="rounded-3xl bg-white p-6 shadow-xs">
          <h2 class="text-xl font-extrabold text-[#0B2A5B]">Karya Siswa di {{ branch.name }}</h2>
          <div class="mt-4 grid gap-3 sm:grid-cols-3">
            <div v-for="p in branch.portfolios" :key="p.id" class="rounded-2xl bg-slate-50 p-4">
              <b class="text-sm text-[#0B2A5B]">{{ p.project_title }}</b>
              <p class="text-xs text-slate-500">{{ p.student_display_name }} • {{ p.program_name }}</p>
            </div>
          </div>
        </section>
      </div>
    </main>
  </div>
</template>
