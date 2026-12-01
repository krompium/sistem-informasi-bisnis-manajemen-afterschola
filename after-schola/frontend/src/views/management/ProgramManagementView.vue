<script setup>
// Manajemen Program & Promosi (Patch 23: SlideOverDrawer + Cover Image + Silabus PDF + Rich Curriculum Fields).
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { confirmDialog, toast } from '@/lib/feedback'
import { unwrap } from '@/lib/format'
import AssetDropzone from '@/components/AssetDropzone.vue'
import SlideOverDrawer from '@/components/SlideOverDrawer.vue'

const TIPE_OPTIONS = [{ value: 'online', label: 'Online' }, { value: 'offline', label: 'Offline' }]
const JENJANG_OPTIONS = ['SD', 'SMP', 'SMA']
const CLUSTERS = ['Coding', 'Robotik', 'Creativor', 'Public Speaking', 'Bahasa Inggris', 'Tahfidz']

const loading = ref(true)
const programs = ref([])
const drawerOpen = ref(false)
const editTarget = ref(null)
const saving = ref(false)
const formError = ref('')
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-2 text-sm text-on-surface'

function emptyForm() {
  return {
    name: '', jenjang: 'SD', cluster: 'Coding', age_range: '7-12 thn', tipe: 'online',
    description: '', price: '', sessions_quota: 8, duration_minutes: 90,
    tools_used: '', capstone_project: '', promo_video_url: '', is_active: true, auto_setup_defaults: true,
    cover_image: null, syllabus_pdf: null,
  }
}
const form = reactive(emptyForm())

async function loadPrograms() {
  loading.value = true
  try {
    const { data } = await api.get('/programs')
    programs.value = unwrap(data)
  } finally {
    loading.value = false
  }
}

function openForm(program = null) {
  editTarget.value = program
  formError.value = ''
  if (program) {
    Object.assign(form, {
      ...emptyForm(),
      name: program.name,
      jenjang: program.jenjang || 'SD',
      cluster: program.cluster || 'Coding',
      age_range: program.age_range || '',
      tipe: program.tipe || 'online',
      description: program.description || '',
      price: program.price,
      sessions_quota: program.sessions_quota ?? 8,
      duration_minutes: program.duration_minutes ?? 90,
      tools_used: program.tools_used || '',
      capstone_project: program.capstone_project || '',
      promo_video_url: program.promo_video_url || '',
      is_active: !!program.is_active,
    })
  } else {
    Object.assign(form, emptyForm())
  }
  drawerOpen.value = true
}

async function submitForm() {
  saving.value = true
  formError.value = ''
  try {
    const fd = new FormData()
    fd.append('name', form.name)
    fd.append('jenjang', form.jenjang)
    if (form.cluster) fd.append('cluster', form.cluster)
    if (form.age_range) fd.append('age_range', form.age_range)
    fd.append('tipe', form.tipe)
    if (form.description) fd.append('description', form.description)
    fd.append('price', String(form.price))
    fd.append('sessions_quota', String(form.sessions_quota || 8))
    fd.append('duration_minutes', String(form.duration_minutes || 90))
    if (form.tools_used) fd.append('tools_used', form.tools_used)
    if (form.capstone_project) fd.append('capstone_project', form.capstone_project)
    if (form.promo_video_url) fd.append('promo_video_url', form.promo_video_url)
    fd.append('is_active', form.is_active ? '1' : '0')
    if (!editTarget.value && form.auto_setup_defaults) fd.append('auto_setup_defaults', '1')
    if (form.cover_image) fd.append('cover_image', form.cover_image)
    if (form.syllabus_pdf) fd.append('syllabus_pdf', form.syllabus_pdf)

    if (editTarget.value) {
      fd.append('_method', 'PUT')
      await api.post('/programs/' + editTarget.value.id, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    } else {
      await api.post('/programs', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    }
    drawerOpen.value = false
    toast.success('Program & aset kurikulum tersimpan.')
    await loadPrograms()
  } catch (err) {
    const res = err?.response
    formError.value = res?.status === 422
      ? Object.values(res.data?.errors ?? {}).flat().join(' ') || 'Data tidak valid.'
      : 'Gagal menyimpan program.'
  } finally {
    saving.value = false
  }
}

async function toggleActive(program) {
  try {
    await api.put('/programs/' + program.id, { is_active: !program.is_active })
    toast.success('Status program diperbarui.')
    await loadPrograms()
  } catch {
    toast.error('Gagal mengubah status program.')
  }
}

async function removeProgram(program) {
  const ok = await confirmDialog('Hapus program "' + program.name + '"? Program yang sudah dipakai cukup dinonaktifkan.', { title: 'Hapus Program?', confirmText: 'Ya, Hapus', danger: true })
  if (!ok) return
  try {
    await api.delete('/programs/' + program.id)
    toast.success('Program dihapus.')
    await loadPrograms()
  } catch (err) {
    toast.error(err?.response?.data?.message || 'Gagal menghapus program.')
  }
}

function formatPrice(v) {
  return Number(v || 0).toLocaleString('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 })
}

onMounted(loadPrograms)
</script>

<template>
  <div class="flex w-full flex-col pb-space-3xl">
    <div class="flex flex-col justify-between gap-space-md py-space-xl lg:flex-row lg:items-center">
      <div class="flex flex-col gap-space-2xs">
        <span class="font-label-sm font-semibold uppercase tracking-widest text-amber-700">Modul Program &amp; Promosi</span>
        <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Program &amp; Trial</h1>
        <p class="font-body-md text-on-surface-variant">Kelola program, biaya, kuota sesi, cover visual, dan brosur silabus PDF.</p>
      </div>
      <button class="inline-flex min-h-[44px] items-center gap-1.5 self-start rounded-xl brand-bg-primary px-5 text-sm font-bold text-white shadow-sm lg:self-center" @click="openForm()">
        <span class="material-symbols-outlined text-[18px]">add_circle</span><span>Tambah Program</span>
      </button>
    </div>

    <div v-if="loading" class="space-y-space-sm"><div v-for="i in 4" :key="i" class="h-14 animate-pulse rounded-xl bg-surface-container"></div></div>
    <div v-else-if="!programs.length" class="rounded-2xl bg-white px-space-lg py-space-2xl text-center">
      <span class="material-symbols-outlined text-[36px] text-outline">inventory_2</span>
      <p class="mt-space-sm font-headline-sm text-on-surface">Belum ada program</p>
    </div>
    <div v-else class="overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm">
      <div v-for="p in programs" :key="p.id" class="flex flex-col gap-3 border-b border-stone-100 px-space-md py-space-sm last:border-0 sm:flex-row sm:items-center">
        <img v-if="p.cover_image_url" :src="p.cover_image_url" :alt="p.name" class="h-12 w-16 shrink-0 rounded-xl object-cover" />
        <div class="flex flex-col">
          <span class="font-label-lg font-bold text-on-surface">{{ p.name }}</span>
          <span class="font-body-sm text-on-surface-variant">{{ formatPrice(p.price) }} • {{ p.sessions_quota ?? 8 }} sesi/paket • {{ [p.jenjang, p.cluster, p.tipe].filter(Boolean).join(' • ') }}</span>
        </div>
        <div class="flex items-center gap-1.5 sm:ml-auto">
          <a v-if="p.syllabus_pdf_url" :href="p.syllabus_pdf_url" target="_blank" rel="noopener" class="rounded-lg bg-red-50 px-2 py-1 text-[11px] font-bold text-red-700">Silabus PDF</a>
          <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="p.is_active ? 'bg-[#D1FAE5] text-[#065F46]' : 'bg-surface-container text-outline'">{{ p.is_active ? 'Aktif' : 'Nonaktif' }}</span>
          <button class="rounded-lg p-1.5 text-primary hover:bg-surface-container" @click="toggleActive(p)"><span class="material-symbols-outlined text-[18px]">{{ p.is_active ? 'toggle_on' : 'toggle_off' }}</span></button>
          <RouterLink class="rounded-lg p-1.5 text-secondary hover:bg-surface-container" title="Level & rubrik" :to="{ name: 'management.programs.detail', params: { id: p.id } }"><span class="material-symbols-outlined text-[18px]">tune</span></RouterLink>
          <button class="rounded-lg p-1.5 text-secondary hover:bg-surface-container" title="Ubah program" @click="openForm(p)"><span class="material-symbols-outlined text-[18px]">edit</span></button>
          <button class="rounded-lg p-1.5 text-error hover:bg-error-container" title="Hapus" @click="removeProgram(p)"><span class="material-symbols-outlined text-[18px]">delete</span></button>
        </div>
      </div>
    </div>

    <SlideOverDrawer :open="drawerOpen" :title="editTarget ? 'Ubah Program' : 'Tambah Program Baru'" subtitle="Form 3 Seksi + Upload Cover & Silabus PDF" @close="drawerOpen = false">
      <form class="flex flex-col gap-3 text-xs" @submit.prevent="submitForm">
        <p v-if="formError" class="rounded-xl bg-error-container px-3 py-2 text-on-error-container">{{ formError }}</p>
        <div class="space-y-3 rounded-2xl bg-[#FAF8F4] p-4">
          <b class="block text-sm text-[#0B2A5B]">1. Informasi Wajib Program</b>
          <label class="block font-bold">Nama Program *<input v-model="form.name" required placeholder="mis. Coding & Game Dev" :class="inputCls" /></label>
          <div class="grid grid-cols-2 gap-2">
            <label class="font-bold">Jenjang *<select v-model="form.jenjang" required :class="inputCls"><option v-for="j in JENJANG_OPTIONS" :key="j" :value="j">{{ j }}</option></select></label>
            <label class="font-bold">Mode Belajar *<select v-model="form.tipe" :class="inputCls"><option v-for="t in TIPE_OPTIONS" :key="t.value" :value="t.value">{{ t.label }}</option></select></label>
            <label class="font-bold">Biaya Paket (Rp) *<input v-model="form.price" type="number" min="0" required placeholder="500000" :class="inputCls" /></label>
            <label class="font-bold">Kuota Sesi / Paket *<input v-model.number="form.sessions_quota" type="number" min="1" max="200" required :class="inputCls" /></label>
          </div>
          <label class="block font-bold">Deskripsi Singkat<textarea v-model="form.description" rows="2" placeholder="Jelaskan manfaat utama program ini..." :class="inputCls"></textarea></label>
        </div>

        <details class="rounded-2xl border border-stone-200 bg-white p-4">
          <summary class="cursor-pointer font-bold text-[#0B2A5B]">2. Detail Kurikulum &amp; Media Promosi (Opsional)</summary>
          <div class="mt-3 flex flex-col gap-3">
            <div class="grid grid-cols-3 gap-2">
              <label class="font-bold">Rumpun<select v-model="form.cluster" :class="inputCls"><option v-for="c in CLUSTERS" :key="c" :value="c">{{ c }}</option></select></label>
              <label class="font-bold">Rentang Usia<input v-model="form.age_range" placeholder="7-12 thn" :class="inputCls" /></label>
              <label class="font-bold">Durasi (Menit)<input v-model.number="form.duration_minutes" type="number" min="30" max="360" :class="inputCls" /></label>
            </div>
            <div class="grid grid-cols-2 gap-2">
              <label class="font-bold">Tools / Perangkat<input v-model="form.tools_used" placeholder="Scratch 3.0, Python" :class="inputCls" /></label>
              <label class="font-bold">Target Proyek Akhir<input v-model="form.capstone_project" placeholder="Mini Game 2D" :class="inputCls" /></label>
            </div>
            <AssetDropzone label="Cover / Thumbnail Program" :existing-url="editTarget?.cover_image_url || ''" @select="form.cover_image = $event" />
            <AssetDropzone label="Brosur / Silabus PDF (Dapat Diunduh Publik)" hint="File PDF maks. 5 MB" accept=".pdf,application/pdf" :is-pdf="true" :existing-url="editTarget?.syllabus_pdf_url || ''" @select="form.syllabus_pdf = $event" />
            <label class="font-bold">Link Video Cuplikan (YouTube/Drive)<input v-model="form.promo_video_url" type="url" placeholder="https://youtu.be/..." :class="inputCls" /></label>
          </div>
        </details>
        <label class="flex items-center gap-2 font-bold"><input v-model="form.is_active" type="checkbox" /> Aktifkan program ini</label>
        <label v-if="!editTarget" class="flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 p-2.5 text-[11px] font-semibold text-emerald-900">
          <input v-model="form.auto_setup_defaults" type="checkbox" class="mt-0.5" />
          <span>Otomatis buatkan 2 Level bawaan (Beginner, Intermediate) &amp; 3 Kriteria Rubrik agar program baru langsung siap dipakai di Kelas, Trial, &amp; Raport.</span>
        </label>
        <button type="submit" :disabled="saving" class="min-h-[44px] rounded-xl brand-bg-primary text-sm font-bold text-white disabled:opacity-60">{{ saving ? 'Menyimpan…' : 'Simpan Program & Aset' }}</button>
      </form>
    </SlideOverDrawer>
  </div>
</template>
