<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
// Detail program untuk publik (PUB-02). URL /program/:id statis, cocok untuk QR code (PUB-06).
// Slot trial yang masih tersedia diambil dari /public/trial-slots (berkapasitas, per cabang).
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import api from '@/lib/api'
import { toast } from '@/lib/feedback'
import { formatRupiah, formatStamp } from '@/lib/format'

const route = useRoute()
const program = ref(null)
const loading = ref(true)
const slots = ref([])

const slotsByBranch = computed(() => {
  const groups = {}
  for (const s of slots.value) (groups[s.branch.name] ??= []).push(s)
  return Object.entries(groups)
})

function seatTone(remaining) {
  if (remaining <= 2) return 'bg-red-100 text-red-700'
  if (remaining <= 5) return 'bg-amber-100 text-amber-800'
  return 'bg-emerald-100 text-emerald-700'
}

async function copyProgramLink() {
  if (typeof window === 'undefined' || !navigator.clipboard) return
  try {
    await navigator.clipboard.writeText(window.location.href)
    toast.success('Tautan program disalin! Siap dibagikan atau dibuat QR code.')
  } catch {
    toast.error('Gagal menyalin tautan otomatis.')
  }
}

onMounted(async () => {
  try {
    const { data } = await api.get(`/public/programs/${route.params.id}`)
    program.value = data.data ?? data
  } catch (e) {
    program.value = null // 404: program tidak ada atau tidak aktif
  }

  if (program.value) {
    try {
      const { data } = await api.get('/public/trial-slots', { params: { program_id: program.value.id } })
      slots.value = data.data ?? []
    } catch (e) {
      slots.value = [] // non-fatal: halaman program tetap tampil tanpa daftar slot
    }
  }
  loading.value = false
})
</script>

<template>
  <div class="min-h-screen bg-slate-50 font-landing">
    <header class="bg-brandNavy text-white">
      <div class="mx-auto flex max-w-3xl items-center justify-between px-4 py-4">
        <RouterLink to="/" class="flex items-center gap-2 text-lg font-extrabold tracking-tight"><BrandLogo tile size="h-9" />AfterSchola</RouterLink>
        <RouterLink :to="{ name: 'login' }" class="text-sm font-semibold text-white/90 hover:text-brandSun">Masuk</RouterLink>
      </div>
    </header>

    <main class="mx-auto max-w-3xl px-4 py-10">
      <RouterLink :to="{ name: 'public.programs' }" class="text-sm font-semibold text-brandBlue hover:underline">← Semua program</RouterLink>

      <div v-if="loading" class="mt-6 h-64 animate-pulse rounded-2xl bg-slate-200"></div>

      <div v-else-if="!program" class="mt-6 rounded-2xl bg-white p-8 text-center shadow-md">
        <h1 class="text-xl font-bold text-brandNavy">Program tidak ditemukan</h1>
        <p class="mt-2 text-sm text-slate-600">Program ini tidak tersedia atau sudah ditutup.</p>
      </div>

      <article v-else class="mt-6 flex flex-col gap-6 rounded-2xl bg-white p-6 shadow-md sm:p-8">
        <div>
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap gap-2">
              <span v-if="program.jenjang" class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700">{{ program.jenjang }}</span>
              <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold capitalize text-slate-600">{{ program.tipe }}</span>
            </div>
            <button
              type="button"
              class="inline-flex min-h-[40px] items-center gap-1.5 rounded-full border border-slate-200 px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
              @click="copyProgramLink"
            >
              <span class="material-symbols-outlined text-[16px]" aria-hidden="true">share</span>
              <span>Salin Tautan</span>
            </button>
          </div>
          <h1 class="mt-3 text-3xl font-extrabold text-brandNavy">{{ program.name }}</h1>
          <p class="mt-1 text-lg font-bold text-brandNavy">{{ formatRupiah(program.price) }}</p>
        </div>

        <p v-if="program.description" class="whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ program.description }}</p>

        <section v-if="program.levels?.length">
          <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">Jalur Level Belajar</h2>
          <ol class="mt-3 grid gap-2 sm:grid-cols-2">
            <li v-for="(l, idx) in program.levels" :key="l.id" class="flex items-center gap-2.5 rounded-xl bg-slate-50 px-3.5 py-2.5 text-sm font-semibold text-slate-800">
              <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brandNavy text-xs font-bold text-white">{{ idx + 1 }}</span>
              <span>{{ l.name }}</span>
            </li>
          </ol>
        </section>

        <section v-if="slotsByBranch.length">
          <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">Jadwal Trial Tersedia</h2>
          <div v-for="[branch, items] in slotsByBranch" :key="branch" class="mt-3">
            <p class="text-sm font-bold text-brandNavy">{{ branch }}</p>
            <ul class="mt-2 space-y-2 text-sm text-slate-700">
              <li v-for="s in items" :key="s.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-2.5">
                <div class="flex flex-col gap-0.5">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-slate-800">{{ formatStamp(s.starts_at) }}</span>
                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-bold', seatTone(s.remaining)]">Sisa {{ s.remaining }} kursi</span>
                  </div>
                  <span v-if="s.trainer?.name" class="text-xs font-bold text-blue-800">Pengajar: Kak {{ s.trainer.name }}</span>
                </div>
                <RouterLink
                  :to="{ name: 'public.trial-registration', query: { program: program.id, slot: s.id } }"
                  class="inline-flex min-h-[38px] items-center rounded-full bg-blue-700 px-3.5 py-1 text-xs font-bold text-white hover:bg-blue-800"
                >
                  Pilih Slot
                </RouterLink>
              </li>
            </ul>
          </div>
        </section>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <RouterLink
            :to="{ name: 'public.trial-registration', query: { program: program.id } }"
            class="inline-flex min-h-[48px] items-center justify-center rounded-full bg-brandSun px-6 py-3 text-sm font-bold text-brandDeepNavy shadow-lg hover:bg-brandSunDark"
          >
            Daftar Trial Gratis
          </RouterLink>
          <RouterLink
            :to="{ name: 'public.direct-enrollment', query: { program: program.id } }"
            class="inline-flex min-h-[48px] items-center justify-center rounded-full bg-brandNavy px-6 py-3 text-sm font-bold text-white shadow-lg hover:bg-brandBlue"
          >
            Daftar Langsung &amp; Bayar Instan
          </RouterLink>
        </div>
      </article>
    </main>
  </div>
</template>
