<script setup>
// Admin / Management Studio: Global Brand Logo & Colors, Promo Banners CRUD (Poster + PDF), and Landing Page CMS.
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { confirmDialog, toast } from '@/lib/feedback'
import { unwrap } from '@/lib/format'
import { useBrandStore } from '@/stores/brand'
import AssetDropzone from '@/components/AssetDropzone.vue'
import SlideOverDrawer from '@/components/SlideOverDrawer.vue'

const brandStore = useBrandStore()
const tab = ref('brand')
const loading = ref(true)
const savingBrand = ref(false)
const banners = ref([])
const branches = ref([])

const brandForm = reactive({
  brand_name: 'AfterSchola',
  tagline: '',
  primary_color: '#0B2A5B',
  accent_color: '#F8B21B',
  global_logo_url: null,
  global_logo_file: null,
  office_address: '',
  whatsapp_number: '',
  support_email: '',
  hero_badge: '',
  hero_headline: '',
  hero_description: '',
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
  partner_schools_text: '',
  testimonials_text: '',
  faqs_text: '',
})

const drawerOpen = ref(false)
const editingBanner = ref(null)
const savingBanner = ref(false)
const bannerForm = reactive({
  branch_id: '',
  placement: 'both',
  badge: 'PROMO',
  title: '',
  subtitle: '',
  cta_text: 'Daftar Sekarang',
  cta_url: '/daftar-trial',
  voucher_code: '',
  bg_color: '#0B2A5B',
  starts_at: '',
  ends_at: '',
  sort_order: 1,
  is_active: true,
  poster: null,
  attachment: null,
})

const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-2 text-sm text-on-surface'

async function load() {
  loading.value = true
  try {
    const [bRes, bnRes, brRes] = await Promise.all([
      api.get('/brand-settings'),
      api.get('/promo-banners'),
      api.get('/branches').catch(() => ({ data: { data: [] } })),
    ])
    Object.assign(brandForm, bRes.data.data || {}, { global_logo_file: null })
    banners.value = unwrap(bnRes.data)
    branches.value = unwrap(brRes.data)
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memuat pengaturan brand & CMS.'))
  } finally {
    loading.value = false
  }
}

async function saveBrand() {
  savingBrand.value = true
  try {
    const fd = new FormData()
    const keys = [
      'brand_name', 'tagline', 'primary_color', 'accent_color', 'office_address', 'whatsapp_number',
      'support_email', 'hero_badge', 'hero_headline', 'hero_description', 'hero_cta_text',
      'stat_students_override', 'stat_partners_count', 'stat_rating',
      'partner_schools_text', 'testimonials_text', 'faqs_text',
    ]
    for (const k of keys) {
      if (brandForm[k] !== null && brandForm[k] !== undefined) fd.append(k, String(brandForm[k]))
    }
    for (const bKey of ['show_hero', 'show_promo_slider', 'show_stats', 'show_programs', 'show_portfolio', 'show_branches', 'show_testimonials', 'show_faq']) {
      fd.append(bKey, brandForm[bKey] ? '1' : '0')
    }
    if (brandForm.global_logo_file) fd.append('global_logo', brandForm.global_logo_file)

    const { data } = await api.post('/brand-settings', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    Object.assign(brandForm, data.data || {}, { global_logo_file: null })
    brandStore.applyPayload(data.data)
    toast.success('Brand Global & CMS Landing Page tersimpan! Logo langsung aktif di seluruh sistem & 4 PDF.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan Brand Global.'))
  } finally {
    savingBrand.value = false
  }
}

function openBannerDrawer(bn = null) {
  editingBanner.value = bn
  Object.assign(bannerForm, {
    branch_id: bn?.branch_id ?? '',
    placement: bn?.placement || 'both',
    badge: bn?.badge || 'PROMO',
    title: bn?.title || '',
    subtitle: bn?.subtitle || '',
    cta_text: bn?.cta_text || 'Daftar Sekarang',
    cta_url: bn?.cta_url || '/daftar-trial',
    voucher_code: bn?.voucher_code || '',
    bg_color: bn?.bg_color || '#0B2A5B',
    starts_at: bn?.starts_at || '',
    ends_at: bn?.ends_at || '',
    sort_order: bn?.sort_order || 1,
    is_active: bn ? !!bn.is_active : true,
    poster: null,
    attachment: null,
  })
  drawerOpen.value = true
}

async function saveBanner() {
  savingBanner.value = true
  try {
    const fd = new FormData()
    if (bannerForm.branch_id) fd.append('branch_id', String(bannerForm.branch_id))
    fd.append('placement', bannerForm.placement)
    fd.append('badge', bannerForm.badge)
    fd.append('title', bannerForm.title)
    if (bannerForm.subtitle) fd.append('subtitle', bannerForm.subtitle)
    fd.append('cta_text', bannerForm.cta_text)
    if (bannerForm.cta_url) fd.append('cta_url', bannerForm.cta_url)
    if (bannerForm.voucher_code) fd.append('voucher_code', bannerForm.voucher_code)
    fd.append('bg_color', bannerForm.bg_color)
    if (bannerForm.starts_at) fd.append('starts_at', bannerForm.starts_at)
    if (bannerForm.ends_at) fd.append('ends_at', bannerForm.ends_at)
    fd.append('sort_order', String(bannerForm.sort_order || 1))
    fd.append('is_active', bannerForm.is_active ? '1' : '0')
    if (bannerForm.poster) fd.append('poster', bannerForm.poster)
    if (bannerForm.attachment) fd.append('attachment', bannerForm.attachment)

    const url = editingBanner.value ? '/promo-banners/' + editingBanner.value.id : '/promo-banners'
    await api.post(url, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    drawerOpen.value = false
    toast.success('Banner promosi & aset visual berhasil disimpan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan banner promosi.'))
  } finally {
    savingBanner.value = false
  }
}

async function deleteBanner(bn) {
  const ok = await confirmDialog('Hapus banner "' + bn.title + '" secara permanen?', { title: 'Hapus Banner', confirmText: 'Ya, Hapus', danger: true })
  if (!ok) return
  try {
    await api.delete('/promo-banners/' + bn.id)
    toast.success('Banner dihapus.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menghapus banner.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-amber-700">Identitas AfterSchola &amp; CMS</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Brand Global, Banner Promosi &amp; Landing CMS</h1>
      <p class="font-body-md text-on-surface-variant">Upload 1 Logo Global untuk otomatis menyebar ke Landing Page, seluruh Dashboard, dan 4 Template Dokumen PDF.</p>
    </div>

    <div class="grid grid-cols-3 gap-2 sm:w-[540px]">
      <button type="button" :class="['min-h-[42px] rounded-xl text-xs font-bold', tab === 'brand' ? 'brand-bg-primary text-white' : 'bg-white border border-outline-variant text-on-surface']" @click="tab = 'brand'">1. Brand &amp; Logo Global</button>
      <button type="button" :class="['min-h-[42px] rounded-xl text-xs font-bold', tab === 'banners' ? 'brand-bg-primary text-white' : 'bg-white border border-outline-variant text-on-surface']" @click="tab = 'banners'">2. Banner Promosi ({{ banners.length }})</button>
      <button type="button" :class="['min-h-[42px] rounded-xl text-xs font-bold', tab === 'cms' ? 'brand-bg-primary text-white' : 'bg-white border border-outline-variant text-on-surface']" @click="tab = 'cms'">3. CMS Landing Page</button>
    </div>

    <div v-if="loading" class="h-40 animate-pulse rounded-2xl bg-surface-container"></div>

    <!-- Tab 1: Brand & Global Logo -->
    <form v-else-if="tab === 'brand'" class="grid gap-space-md lg:grid-cols-12" @submit.prevent="saveBrand">
      <section class="flex flex-col gap-3 rounded-2xl border border-stone-200 bg-white p-space-lg shadow-sm lg:col-span-7">
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="text-xs font-bold">Nama Lembaga<input v-model="brandForm.brand_name" required :class="inputCls" /></label>
          <label class="text-xs font-bold">Tagline<input v-model="brandForm.tagline" :class="inputCls" /></label>
          <label class="text-xs font-bold">Warna Primer (Hex)<div class="mt-1 flex items-center gap-2"><input v-model="brandForm.primary_color" type="color" class="h-10 w-12 rounded-lg border" /><input v-model="brandForm.primary_color" :class="inputCls" /></div></label>
          <label class="text-xs font-bold">Warna Aksen (Hex)<div class="mt-1 flex items-center gap-2"><input v-model="brandForm.accent_color" type="color" class="h-10 w-12 rounded-lg border" /><input v-model="brandForm.accent_color" :class="inputCls" /></div></label>
          <label class="text-xs font-bold">WhatsApp Resmi (628xx)<input v-model="brandForm.whatsapp_number" :class="inputCls" /></label>
          <label class="text-xs font-bold">Email Resmi<input v-model="brandForm.support_email" type="email" :class="inputCls" /></label>
        </div>
        <label class="text-xs font-bold">Alamat Kantor Pusat<textarea v-model="brandForm.office_address" rows="2" :class="inputCls"></textarea></label>
        <AssetDropzone label="Logo Global Lembaga (PNG / SVG / JPG)" hint="Otomatis dipakai di Landing Page, Sidebar semua role, Raport, Sertifikat, Kuitansi & Slip Gaji" accept="image/png,image/jpeg,image/webp,image/svg+xml" :existing-url="brandForm.global_logo_url || ''" @select="brandForm.global_logo_file = $event" />
        <button type="submit" :disabled="savingBrand" class="min-h-[44px] self-start rounded-xl brand-bg-primary px-6 text-sm font-bold text-white disabled:opacity-60">{{ savingBrand ? 'Menyimpan…' : 'Simpan Identitas Brand Global' }}</button>
      </section>

      <aside class="flex flex-col gap-3 rounded-2xl border border-stone-200 bg-white p-space-lg shadow-sm lg:col-span-5">
        <h2 class="font-headline-sm font-bold text-on-surface">Peta Penyebaran Logo Global</h2>
        <p class="text-xs text-on-surface-variant">Setiap perubahan logo &amp; warna primer di kiri langsung diterapkan pada:</p>
        <ul class="space-y-2 text-xs">
          <li v-for="t in ['Landing Page (Navbar & Footer)', 'Sidebar Semua Dashboard Role', 'PDF Raport Anak (6 Bagian)', 'PDF Sertifikat Pencapaian QR', 'PDF Kuitansi Pembayaran Lunas', 'PDF Slip Gaji & Honor HR']" :key="t" class="flex items-center gap-2 rounded-xl bg-[#FAF8F4] px-3 py-2 font-semibold text-on-surface">
            <span class="material-symbols-outlined text-[16px] text-emerald-600">check_circle</span><span>{{ t }}</span>
          </li>
        </ul>
      </aside>
    </form>

    <!-- Tab 2: Promo Banners CRUD -->
    <section v-else-if="tab === 'banners'" class="flex flex-col gap-4 rounded-2xl border border-stone-200 bg-white p-space-lg shadow-sm">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div><h2 class="font-headline-sm font-bold">Banner Promosi &amp; Event (CROC, Promo Diskon, Bootcamp)</h2><p class="text-xs text-on-surface-variant">Upload poster gambar 16:9 dan lampiran Juknis/Brosur PDF.</p></div>
        <button type="button" class="inline-flex min-h-[42px] items-center gap-1.5 rounded-xl brand-bg-primary px-4 text-xs font-bold text-white" @click="openBannerDrawer()">
          <span class="material-symbols-outlined text-[18px]">add_photo_alternate</span><span>Tambah Banner + Upload Poster</span>
        </button>
      </div>
      <div class="grid gap-4 md:grid-cols-2">
        <article v-for="bn in banners" :key="bn.id" class="overflow-hidden rounded-2xl border border-stone-200 bg-[#FAF8F4]">
          <img v-if="bn.poster_url" :src="bn.poster_url" :alt="bn.title" class="h-36 w-full object-cover" />
          <div class="flex flex-col gap-2 p-4 text-xs">
            <div class="flex flex-wrap items-center gap-1.5">
              <span class="rounded bg-amber-100 px-2 py-0.5 font-bold text-amber-900">{{ bn.badge }}</span>
              <span class="rounded bg-white px-2 py-0.5 font-semibold">{{ bn.placement }}</span>
              <span v-if="bn.voucher_code" class="rounded bg-emerald-100 px-2 py-0.5 font-mono font-bold text-emerald-800">{{ bn.voucher_code }}</span>
              <span v-if="bn.attachment_name" class="rounded bg-red-50 px-2 py-0.5 font-semibold text-red-700">PDF: {{ bn.attachment_name }}</span>
            </div>
            <b class="text-sm text-on-surface">{{ bn.title }}</b>
            <p class="text-on-surface-variant">{{ bn.subtitle }}</p>
            <div class="mt-1 flex gap-2">
              <button type="button" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 font-bold text-blue-800" @click="openBannerDrawer(bn)">Edit &amp; Poster</button>
              <button type="button" class="rounded-lg border border-red-200 bg-red-50 px-3 py-1.5 font-bold text-red-700" @click="deleteBanner(bn)">Hapus</button>
            </div>
          </div>
        </article>
      </div>
    </section>

    <!-- Tab 3: Landing Page CMS -->
    <form v-else class="grid gap-space-md lg:grid-cols-12" @submit.prevent="saveBrand">
      <section class="flex flex-col gap-3 rounded-2xl border border-stone-200 bg-white p-space-lg shadow-sm lg:col-span-8">
        <label class="text-xs font-bold">Badge Hero<input v-model="brandForm.hero_badge" :class="inputCls" /></label>
        <label class="text-xs font-bold">Headline Utama<input v-model="brandForm.hero_headline" required :class="inputCls" /></label>
        <label class="text-xs font-bold">Deskripsi Hero<textarea v-model="brandForm.hero_description" rows="2" :class="inputCls"></textarea></label>
        <div class="grid grid-cols-3 gap-2">
          <label class="text-xs font-bold">Teks Tombol CTA<input v-model="brandForm.hero_cta_text" :class="inputCls" /></label>
          <label class="text-xs font-bold">Statistik Pelajar<input v-model.number="brandForm.stat_students_override" type="number" min="0" :class="inputCls" /></label>
          <label class="text-xs font-bold">Mitra Sekolah<input v-model.number="brandForm.stat_partners_count" type="number" min="0" :class="inputCls" /></label>
        </div>
        <label class="text-xs font-bold">Daftar Mitra Sekolah (1 nama per baris)<textarea v-model="brandForm.partner_schools_text" rows="3" :class="inputCls"></textarea></label>
        <label class="text-xs font-bold">Testimoni Orang Tua (Format: Nama Ortu | Info Anak | Kutipan)<textarea v-model="brandForm.testimonials_text" rows="3" :class="inputCls"></textarea></label>
        <label class="text-xs font-bold">FAQ (Format: Pertanyaan | Jawaban)<textarea v-model="brandForm.faqs_text" rows="4" :class="inputCls"></textarea></label>
        <button type="submit" :disabled="savingBrand" class="min-h-[44px] self-start rounded-xl brand-bg-primary px-6 text-sm font-bold text-white disabled:opacity-60">{{ savingBrand ? 'Menyimpan…' : 'Simpan CMS Landing Page' }}</button>
      </section>
      <aside class="flex flex-col gap-2 rounded-2xl border border-stone-200 bg-white p-space-lg text-xs font-bold shadow-sm lg:col-span-4">
        <h2 class="mb-1 font-headline-sm font-bold">Saklar Tampil / Sembunyi Seksi</h2>
        <label v-for="[k, lbl] in [['show_hero', 'Hero Interaktif'], ['show_promo_slider', 'Visual Poster Slider'], ['show_stats', 'Angka Statistik'], ['show_programs', 'Katalog Program'], ['show_portfolio', 'Galeri Karya Siswa'], ['show_branches', 'Cabang & Mitra'], ['show_testimonials', 'Testimoni Orang Tua'], ['show_faq', 'FAQ Accordion']]" :key="k" class="flex items-center justify-between rounded-xl bg-[#FAF8F4] px-3 py-2.5">
          <span>{{ lbl }}</span><input v-model="brandForm[k]" type="checkbox" class="h-4 w-4" />
        </label>
      </aside>
    </form>

    <!-- Slide-Over Drawer for Banner CRUD -->
    <SlideOverDrawer :open="drawerOpen" :title="editingBanner ? 'Edit Banner Promosi' : 'Tambah Banner Promosi'" subtitle="Banner + Poster Gambar + Brosur PDF" @close="drawerOpen = false">
      <form class="flex flex-col gap-3 text-xs" @submit.prevent="saveBanner">
        <div class="grid grid-cols-2 gap-2">
          <label class="font-bold">Penempatan<select v-model="bannerForm.placement" :class="inputCls"><option value="both">Pita Atas + Slider</option><option value="slider">Hanya Slider</option><option value="ribbon">Hanya Pita Atas</option></select></label>
          <label class="font-bold">Badge<input v-model="bannerForm.badge" required :class="inputCls" /></label>
        </div>
        <label class="font-bold">Judul Event / Promo<input v-model="bannerForm.title" required :class="inputCls" /></label>
        <label class="font-bold">Deskripsi Singkat<textarea v-model="bannerForm.subtitle" rows="2" :class="inputCls"></textarea></label>
        <AssetDropzone label="Upload Poster Gambar (16:9)" :existing-url="editingBanner?.poster_url || ''" @select="bannerForm.poster = $event" />
        <AssetDropzone label="Upload Brosur / Juknis PDF (Opsional)" hint="File PDF maks. 5 MB" accept=".pdf,application/pdf" :is-pdf="true" :existing-url="editingBanner?.attachment_url || ''" @select="bannerForm.attachment = $event" />
        <div class="grid grid-cols-2 gap-2">
          <label class="font-bold">Teks CTA<input v-model="bannerForm.cta_text" :class="inputCls" /></label>
          <label class="font-bold">Link Tujuan<input v-model="bannerForm.cta_url" placeholder="/daftar-trial" :class="inputCls" /></label>
          <label class="font-bold">Kode Voucher (Opsional)<input v-model="bannerForm.voucher_code" class="uppercase" :class="inputCls" /></label>
          <label class="font-bold">Cabang (Kosong = Global)<select v-model="bannerForm.branch_id" :class="inputCls"><option value="">Semua Cabang</option><option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option></select></label>
          <label class="font-bold">Tanggal Mulai<input v-model="bannerForm.starts_at" type="date" :class="inputCls" /></label>
          <label class="font-bold">Tanggal Berakhir<input v-model="bannerForm.ends_at" type="date" :class="inputCls" /></label>
        </div>
        <label class="flex items-center gap-2 font-bold"><input v-model="bannerForm.is_active" type="checkbox" /> Aktifkan banner sekarang</label>
        <button type="submit" :disabled="savingBanner" class="min-h-[44px] rounded-xl brand-bg-primary text-sm font-bold text-white disabled:opacity-60">{{ savingBanner ? 'Menyimpan…' : 'Simpan Banner Promosi' }}</button>
      </form>
    </SlideOverDrawer>
  </div>
</template>
