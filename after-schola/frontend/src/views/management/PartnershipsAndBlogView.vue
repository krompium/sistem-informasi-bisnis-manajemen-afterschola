<script setup>
// Management Console for B2B School Partnerships & SEO Blog CMS.
import { computed, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const canLeads = computed(() => auth.can('manage leads'))
const canPrograms = computed(() => auth.can('manage programs'))
const tab = ref(canLeads.value ? 'partnerships' : 'articles')
const inquiries = ref([])
const articles = ref([])
const articleForm = reactive({ title: '', category: 'coding', excerpt: '', content: '', status: 'published', read_minutes: 4, cover_image: null })
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 text-sm'

async function load() {
  try {
    if (canLeads.value) inquiries.value = unwrap((await api.get('/school-partnerships')).data)
    if (canPrograms.value) articles.value = unwrap((await api.get('/articles')).data)
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memuat data kemitraan/blog.'))
  }
}

async function saveInquiry(i) {
  try {
    await api.put('/school-partnerships/' + i.id, { status: i.status, internal_note: i.internal_note || null })
    toast.success('Prospek sekolah ' + i.school_name + ' diperbarui.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memperbarui status kemitraan.'))
  }
}

async function publishArticle() {
  try {
    const fd = new FormData()
    fd.append('title', articleForm.title)
    fd.append('category', articleForm.category)
    fd.append('excerpt', articleForm.excerpt)
    fd.append('content', articleForm.content)
    fd.append('status', articleForm.status)
    fd.append('read_minutes', String(articleForm.read_minutes || 4))
    if (articleForm.cover_image) fd.append('cover_image', articleForm.cover_image)
    await api.post('/articles', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    Object.assign(articleForm, { title: '', excerpt: '', content: '', cover_image: null })
    toast.success('Artikel & cover berhasil disimpan!')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan artikel.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Pertumbuhan &amp; Konten</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Kemitraan Sekolah B2B &amp; Blog CMS</h1>
    </div>
    <div class="grid grid-cols-2 gap-2 sm:w-96">
      <button v-if="canLeads" type="button" :class="['min-h-[42px] rounded-xl font-label-md font-bold', tab === 'partnerships' ? 'bg-primary-container text-on-primary' : 'bg-surface-container']" @click="tab = 'partnerships'">Kemitraan ({{ inquiries.length }})</button>
      <button v-if="canPrograms" type="button" :class="['min-h-[42px] rounded-xl font-label-md font-bold', tab === 'articles' ? 'bg-primary-container text-on-primary' : 'bg-surface-container']" @click="tab = 'articles'">Artikel Blog ({{ articles.length }})</button>
    </div>
    <section v-if="tab === 'partnerships' && canLeads" class="flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!inquiries.length" class="text-sm text-on-surface-variant">Belum ada pengajuan kemitraan sekolah.</p>
      <div v-for="i in inquiries" :key="i.id" class="flex flex-col gap-2 rounded-xl bg-surface-container-low p-3 text-sm">
        <b>{{ i.school_name }} ({{ i.city }}) — {{ i.partnership_type }}</b>
        <p class="text-xs text-on-surface-variant">PIC: {{ i.contact_name }} ({{ i.contact_phone }}) • Est. {{ i.estimated_students || '-' }} siswa</p>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
          <select v-model="i.status" :class="inputCls" @change="saveInquiry(i)"><option value="new">New</option><option value="contacted">Contacted</option><option value="proposal_sent">Proposal Sent</option><option value="won">Won</option><option value="lost">Lost</option></select>
          <input v-model="i.internal_note" placeholder="Catatan tindak lanjut" :class="inputCls" />
          <button type="button" class="min-h-[40px] rounded-xl border border-outline-variant bg-white px-3 text-xs font-bold text-primary" @click="saveInquiry(i)">Simpan</button>
        </div>
      </div>
    </section>
    <section v-if="tab === 'articles' && canPrograms" class="flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <form class="flex flex-col gap-2" @submit.prevent="publishArticle">
        <div class="grid gap-2 sm:grid-cols-3">
          <input v-model="articleForm.title" required placeholder="Judul Artikel" :class="inputCls + ' sm:col-span-2'" />
          <select v-model="articleForm.category" :class="inputCls"><option value="coding">Coding</option><option value="robotik">Robotik</option><option value="parenting">Parenting</option><option value="prestasi">Prestasi</option><option value="pengumuman">Pengumuman</option></select>
        </div>
        <input v-model="articleForm.excerpt" required placeholder="Ringkasan singkat (excerpt)" :class="inputCls" />
                <label class="text-xs font-semibold text-on-surface-variant">Upload Cover Artikel (JPG/PNG/WebP, opsional)<input type="file" accept="image/png,image/jpeg,image/webp" :class="inputCls" @change="articleForm.cover_image = $event.target.files?.[0] || null" /></label>
        <textarea v-model="articleForm.content" rows="4" required placeholder="Isi artikel edukasi..." :class="inputCls"></textarea>
        <button type="submit" class="min-h-[42px] self-start rounded-xl bg-primary-container px-5 text-sm font-bold text-on-primary">Terbitkan Artikel</button>
      </form>
      <div v-for="a in articles" :key="a.id" class="flex items-center justify-between rounded-xl bg-surface-container-low p-3 text-sm">
        <div><b>{{ a.title }}</b> ({{ a.category }})</div><span class="text-xs font-bold uppercase">{{ a.status }}</span>
      </div>
    </section>
  </div>
</template>
