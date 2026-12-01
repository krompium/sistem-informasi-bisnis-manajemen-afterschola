<script setup>
// Management Console for B2B School Partnerships & SEO Blog CMS (auto read_minutes, clear labels).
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
const articleForm = reactive({ title: '', category: 'coding', excerpt: '', content: '', status: 'published', cover_image: null })
const inputCls = 'mt-1 min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 text-sm text-on-surface'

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
    fd.append('title', articleForm.title.trim())
    fd.append('category', articleForm.category)
    fd.append('excerpt', articleForm.excerpt.trim())
    fd.append('content', articleForm.content.trim())
    fd.append('status', articleForm.status)
    if (articleForm.cover_image) fd.append('cover_image', articleForm.cover_image)
    await api.post('/articles', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    Object.assign(articleForm, { title: '', excerpt: '', content: '', cover_image: null })
    toast.success('Artikel berhasil diterbitkan (durasi baca dihitung otomatis)!')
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

    <section v-if="tab === 'partnerships' && canLeads" class="flex flex-col gap-3 rounded-2xl bg-surface-container-lowest p-space-lg text-xs shadow-sm">
      <p v-if="!inquiries.length" class="text-sm text-on-surface-variant">Belum ada pengajuan kemitraan sekolah.</p>
      <div v-for="i in inquiries" :key="i.id" class="flex flex-col gap-2 rounded-xl bg-surface-container-low p-4">
        <b class="text-sm text-on-surface">{{ i.school_name }} ({{ i.city }}) — {{ i.partnership_type }}</b>
        <p class="text-on-surface-variant">PIC: {{ i.contact_name }} ({{ i.contact_phone }}) • Est. {{ i.estimated_students || '-' }} siswa</p>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
          <label class="font-bold">Status Prospek<select v-model="i.status" :class="inputCls" @change="saveInquiry(i)"><option value="new">New (Baru)</option><option value="contacted">Contacted</option><option value="proposal_sent">Proposal Sent</option><option value="won">Won (Sepakat)</option><option value="lost">Lost</option></select></label>
          <label class="font-bold">Catatan Tindak Lanjut<input v-model="i.internal_note" placeholder="mis. Jadwal presentasi Selasa" :class="inputCls" /></label>
          <div class="flex items-end"><button type="button" class="min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 text-xs font-bold text-primary" @click="saveInquiry(i)">Simpan</button></div>
        </div>
      </div>
    </section>

    <section v-if="tab === 'articles' && canPrograms" class="flex flex-col gap-4 rounded-2xl bg-surface-container-lowest p-space-lg text-xs shadow-sm">
      <form class="flex flex-col gap-3 rounded-2xl bg-[#FAF8F4] p-4" @submit.prevent="publishArticle">
        <b class="text-sm text-[#0B2A5B]">Tulis Artikel Edukasi Baru (Slug &amp; Durasi Baca Dihitung Otomatis)</b>
        <div class="grid gap-3 sm:grid-cols-3">
          <label class="font-bold sm:col-span-2">Judul Artikel *<input v-model="articleForm.title" required placeholder="mis. Cara Seru Mengenalkan Logika Coding ke Anak SD" :class="inputCls" /></label>
          <label class="font-bold">Kategori *<select v-model="articleForm.category" :class="inputCls"><option value="coding">Coding</option><option value="robotik">Robotik</option><option value="parenting">Parenting</option><option value="prestasi">Prestasi</option><option value="pengumuman">Pengumuman</option></select></label>
        </div>
        <label class="font-bold">Ringkasan Singkat (Tampil di Daftar Blog) *<input v-model="articleForm.excerpt" required placeholder="1-2 kalimat ringkasan artikel..." :class="inputCls" /></label>
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="font-bold">Gambar Cover Artikel (Opsional)<input type="file" accept="image/png,image/jpeg,image/webp" :class="inputCls + ' py-2'" @change="articleForm.cover_image = $event.target.files?.[0] || null" /></label>
          <label class="font-bold">Status Publikasi *<select v-model="articleForm.status" :class="inputCls"><option value="published">Terbitkan Langsung (Published)</option><option value="draft">Simpan sebagai Draft</option></select></label>
        </div>
        <label class="font-bold">Isi Artikel *<textarea v-model="articleForm.content" rows="4" required placeholder="Tulis isi artikel edukasi di sini..." :class="inputCls + ' py-2'"></textarea></label>
        <div><button type="submit" class="min-h-[42px] rounded-xl bg-primary-container px-5 text-sm font-bold text-on-primary">Simpan Artikel</button></div>
      </form>
      <div v-for="a in articles" :key="a.id" class="flex items-center justify-between rounded-xl bg-surface-container-low p-3 text-sm">
        <div><b>{{ a.title }}</b> ({{ a.category }})</div><span class="rounded-full bg-white px-2.5 py-0.5 text-xs font-bold uppercase">{{ a.status }}</span>
      </div>
    </section>
  </div>
</template>
