<script setup>
// Public Educational Blog (/blog & /blog/:slug).
import { onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '@/lib/api'
import { formatDateShort, unwrap } from '@/lib/format'

const route = useRoute()
const router = useRouter()
const loading = ref(true)
const articles = ref([])
const activeArticle = ref(null)
const category = ref('')

async function loadList() {
  loading.value = true
  try {
    const { data } = await api.get('/public/articles', { params: { category: category.value || undefined } })
    articles.value = unwrap(data)
  } finally {
    loading.value = false
  }
}

async function loadSlug(slug) {
  if (!slug) { activeArticle.value = null; return }
  try {
    const { data } = await api.get('/public/articles/' + encodeURIComponent(slug))
    activeArticle.value = data.data
  } catch {
    activeArticle.value = null
  }
}

watch(() => route.params.slug, (s) => loadSlug(s))
onMounted(async () => {
  await loadList()
  if (route.params.slug) await loadSlug(route.params.slug)
})
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
        <RouterLink to="/" class="font-extrabold text-[#0B2A5B]">AFTER SCHOLA BLOG</RouterLink>
        <RouterLink to="/daftar-trial" class="rounded-full bg-[#1D4ED8] px-4 py-2 text-xs font-bold text-white">Coba Trial Gratis</RouterLink>
      </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-10">
      <article v-if="activeArticle" class="rounded-3xl bg-white p-6 shadow-sm sm:p-10">
        <button type="button" class="mb-4 text-xs font-bold text-blue-700 hover:underline" @click="router.push('/blog')">← Kembali ke Daftar Artikel</button>
        <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold uppercase text-blue-700">{{ activeArticle.category }}</span>
        <h1 class="mt-3 text-3xl font-extrabold text-[#0B2A5B]">{{ activeArticle.title }}</h1>
        <p class="mt-2 text-xs text-slate-500">Oleh {{ activeArticle.author }} • {{ formatDateShort(activeArticle.published_at) }} • {{ activeArticle.read_minutes }} menit baca</p>
        <div class="mt-6 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ activeArticle.content }}</div>
      </article>

      <template v-else>
        <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
          <div><h1 class="text-3xl font-extrabold text-[#0B2A5B]">Artikel Parenting, Coding &amp; Teknologi Anak</h1><p class="mt-1 text-sm text-slate-600">Panduan edukatif dari tim akademis After Schola.</p></div>
          <select v-model="category" class="min-h-[42px] rounded-xl border border-slate-300 bg-white px-3 text-sm" @change="loadList">
            <option value="">Semua Kategori</option><option value="coding">Coding</option><option value="robotik">Robotik</option><option value="parenting">Parenting</option><option value="prestasi">Prestasi</option><option value="pengumuman">Pengumuman</option>
          </select>
        </div>
        <p v-if="!articles.length && !loading" class="rounded-2xl bg-white p-8 text-center text-sm text-slate-600">Belum ada artikel yang diterbitkan.</p>
        <div v-else class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          <RouterLink v-for="a in articles" :key="a.id" :to="'/blog/' + a.slug" class="flex flex-col gap-2 rounded-3xl border border-slate-200 bg-white p-5 shadow-xs hover:shadow-md">
            <span class="self-start rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-bold uppercase text-blue-700">{{ a.category }}</span>
            <h2 class="text-lg font-extrabold text-[#0B2A5B]">{{ a.title }}</h2>
            <p class="line-clamp-3 text-xs text-slate-600">{{ a.excerpt }}</p>
            <span class="mt-auto pt-2 text-[11px] font-semibold text-slate-400">{{ formatDateShort(a.published_at) }} • {{ a.read_minutes }} mnt baca</span>
          </RouterLink>
        </div>
      </template>
    </main>
  </div>
</template>
