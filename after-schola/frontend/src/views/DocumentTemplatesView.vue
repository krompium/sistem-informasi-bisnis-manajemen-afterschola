<script setup>
// Role-Owned Document Template Studio (/template-dokumen): Academic (Report & Cert), Finance (Receipt), HR (Payslip).
import { computed, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import AssetDropzone from '@/components/AssetDropzone.vue'

const loading = ref(true)
const saving = ref(false)
const templates = ref([])
const activeType = ref('')
const form = reactive({
  use_global_logo: true,
  theme_variant: 'classic_navy',
  title: '',
  subtitle: '',
  body_template: '',
  signatory_1_name: '',
  signatory_1_role: '',
  signatory_2_name: '',
  signatory_2_role: '',
  show_stamp: true,
  show_qr: true,
  show_attendance_section: true,
  show_sel_section: true,
  show_project_section: true,
  footer_note: '',
  custom_logo: null,
  signature_1: null,
  signature_2: null,
  stamp: null,
})

const TYPE_LABEL = {
  report: 'Raport Anak (6 Bagian)',
  certificate: 'Sertifikat Pencapaian QR',
  receipt: 'Kuitansi Pembayaran',
  payslip: 'Slip Gaji & Honor',
}
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-2 text-sm text-on-surface'
const currentTpl = computed(() => templates.value.find((t) => t.doc_type === activeType.value) || null)

function selectTemplate(docType) {
  activeType.value = docType
  const tpl = templates.value.find((t) => t.doc_type === docType)
  if (!tpl) return
  Object.assign(form, {
    use_global_logo: !!tpl.use_global_logo,
    theme_variant: tpl.theme_variant || 'classic_navy',
    title: tpl.title || '',
    subtitle: tpl.subtitle || '',
    body_template: tpl.body_template || '',
    signatory_1_name: tpl.signatory_1_name || '',
    signatory_1_role: tpl.signatory_1_role || '',
    signatory_2_name: tpl.signatory_2_name || '',
    signatory_2_role: tpl.signatory_2_role || '',
    show_stamp: !!tpl.show_stamp,
    show_qr: !!tpl.show_qr,
    show_attendance_section: !!tpl.show_attendance_section,
    show_sel_section: !!tpl.show_sel_section,
    show_project_section: !!tpl.show_project_section,
    footer_note: tpl.footer_note || '',
    custom_logo: null,
    signature_1: null,
    signature_2: null,
    stamp: null,
  })
}

async function load() {
  loading.value = true
  try {
    const { data } = await api.get('/document-templates')
    templates.value = data.data || []
    if (templates.value.length) {
      selectTemplate(activeType.value && templates.value.some((t) => t.doc_type === activeType.value) ? activeType.value : templates.value[0].doc_type)
    }
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memuat template dokumen.'))
  } finally {
    loading.value = false
  }
}

async function save() {
  if (!activeType.value) return
  saving.value = true
  try {
    const fd = new FormData()
    fd.append('use_global_logo', form.use_global_logo ? '1' : '0')
    fd.append('theme_variant', form.theme_variant)
    fd.append('title', form.title)
    if (form.subtitle) fd.append('subtitle', form.subtitle)
    if (form.body_template) fd.append('body_template', form.body_template)
    if (form.signatory_1_name) fd.append('signatory_1_name', form.signatory_1_name)
    if (form.signatory_1_role) fd.append('signatory_1_role', form.signatory_1_role)
    if (form.signatory_2_name) fd.append('signatory_2_name', form.signatory_2_name)
    if (form.signatory_2_role) fd.append('signatory_2_role', form.signatory_2_role)
    fd.append('show_stamp', form.show_stamp ? '1' : '0')
    fd.append('show_qr', form.show_qr ? '1' : '0')
    fd.append('show_attendance_section', form.show_attendance_section ? '1' : '0')
    fd.append('show_sel_section', form.show_sel_section ? '1' : '0')
    fd.append('show_project_section', form.show_project_section ? '1' : '0')
    if (form.footer_note) fd.append('footer_note', form.footer_note)
    if (form.custom_logo) fd.append('custom_logo', form.custom_logo)
    if (form.signature_1) fd.append('signature_1', form.signature_1)
    if (form.signature_2) fd.append('signature_2', form.signature_2)
    if (form.stamp) fd.append('stamp', form.stamp)

    await api.post('/document-templates/' + activeType.value, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    toast.success('Template dokumen tersimpan! PDF hasil generate langsung memakai desain terbaru.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan template dokumen.'))
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-amber-700">Kustomisasi PDF Resmi</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Template Dokumen Divisi</h1>
      <p class="font-body-md text-on-surface-variant">Logo otomatis mengikuti Logo Global (bisa di-override khusus), dilengkapi upload Tanda Tangan &amp; Stempel PNG.</p>
    </div>

    <div class="flex flex-wrap gap-2">
      <button v-for="t in templates" :key="t.doc_type" type="button" :class="['min-h-[42px] rounded-xl px-4 text-xs font-bold', activeType === t.doc_type ? 'brand-bg-primary text-white' : 'border border-outline-variant bg-white text-on-surface']" @click="selectTemplate(t.doc_type)">
        {{ TYPE_LABEL[t.doc_type] || t.doc_type }}
      </button>
    </div>

    <div v-if="loading" class="h-40 animate-pulse rounded-2xl bg-surface-container"></div>

    <form v-else-if="currentTpl" class="grid gap-space-md lg:grid-cols-12" @submit.prevent="save">
      <section class="flex flex-col gap-3 rounded-2xl border border-stone-200 bg-white p-space-lg text-xs shadow-sm lg:col-span-7">
        <label class="font-bold">Judul Dokumen PDF<input v-model="form.title" required :class="inputCls" /></label>
        <label class="font-bold">Subjudul (Opsional)<input v-model="form.subtitle" :class="inputCls" /></label>
        <label v-if="activeType === 'certificate'" class="font-bold">Redaksi Sertifikat (Placeholder: &#123;&#123;student.name&#125;&#125;, &#123;&#123;program.name&#125;&#125;, &#123;&#123;level.name&#125;&#125;, &#123;&#123;period&#125;&#125;, &#123;&#123;branch.name&#125;&#125;)
          <textarea v-model="form.body_template" rows="3" :class="inputCls"></textarea>
        </label>
        <div class="grid gap-2 sm:grid-cols-2">
          <label class="font-bold">Nama Penandatangan 1<input v-model="form.signatory_1_name" :class="inputCls" /></label>
          <label class="font-bold">Jabatan Penandatangan 1<input v-model="form.signatory_1_role" :class="inputCls" /></label>
          <label v-if="['report', 'certificate'].includes(activeType)" class="font-bold">Nama Penandatangan 2<input v-model="form.signatory_2_name" :class="inputCls" /></label>
          <label v-if="['report', 'certificate'].includes(activeType)" class="font-bold">Jabatan Penandatangan 2<input v-model="form.signatory_2_role" :class="inputCls" /></label>
        </div>
        <div class="flex flex-wrap gap-4 rounded-xl bg-[#FAF8F4] p-3 font-semibold">
          <label class="flex items-center gap-2"><input v-model="form.use_global_logo" type="checkbox" /> Gunakan Logo Global</label>
          <label class="flex items-center gap-2"><input v-model="form.show_stamp" type="checkbox" /> Tampilkan Stempel</label>
          <label v-if="['report', 'certificate'].includes(activeType)" class="flex items-center gap-2"><input v-model="form.show_qr" type="checkbox" /> Tampilkan QR Verifikasi</label>
          <label v-if="activeType === 'report'" class="flex items-center gap-2"><input v-model="form.show_attendance_section" type="checkbox" /> Seksi Kehadiran 4-Status</label>
          <label v-if="activeType === 'report'" class="flex items-center gap-2"><input v-model="form.show_project_section" type="checkbox" /> Seksi Proyek Karya</label>
        </div>
        <label class="font-bold">Catatan Kaki (Footer)<textarea v-model="form.footer_note" rows="2" :class="inputCls"></textarea></label>
        <button type="submit" :disabled="saving" class="min-h-[44px] self-start rounded-xl brand-bg-primary px-6 text-sm font-bold text-white disabled:opacity-60">{{ saving ? 'Menyimpan…' : 'Simpan Template PDF' }}</button>
      </section>

      <aside class="flex flex-col gap-3 rounded-2xl border border-stone-200 bg-white p-space-lg shadow-sm lg:col-span-5">
        <h2 class="font-headline-sm font-bold">Aset Visual (Logo, TTD &amp; Stempel)</h2>
        <AssetDropzone v-if="!form.use_global_logo" label="Logo Khusus Template Ini (Override)" :existing-url="currentTpl.custom_logo_url || ''" @select="form.custom_logo = $event" />
        <div v-else class="flex items-center gap-3 rounded-xl bg-[#FAF8F4] p-3 text-xs">
          <img v-if="currentTpl.resolved_logo_url" :src="currentTpl.resolved_logo_url" alt="Logo Global" class="h-10 w-10 rounded-lg bg-white object-contain p-1" />
          <span class="font-semibold text-emerald-800">Aktif mengikuti Logo Global Lembaga</span>
        </div>
        <AssetDropzone label="Tanda Tangan 1 (PNG transparan)" :existing-url="currentTpl.signature_1_url || ''" @select="form.signature_1 = $event" />
        <AssetDropzone v-if="['report', 'certificate'].includes(activeType)" label="Tanda Tangan 2 (PNG transparan)" :existing-url="currentTpl.signature_2_url || ''" @select="form.signature_2 = $event" />
        <AssetDropzone label="Stempel Resmi Divisi (PNG transparan)" :existing-url="currentTpl.stamp_url || ''" @select="form.stamp = $event" />
      </aside>
    </form>
  </div>
</template>
