<script setup>
// Management Promo Vouchers & Sibling Discounts (/management/voucher) — Auto-generated code (Management manual override),
// clear field labels, grouped optional rules & edit drawer.
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { confirmDialog, toast } from '@/lib/feedback'
import { formatRupiah, unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import SlideOverDrawer from '@/components/SlideOverDrawer.vue'

const auth = useAuthStore()
const loading = ref(true)
const error = ref('')
const vouchers = ref([])
const saving = ref(false)
const manualCode = ref(false)
const editing = ref(null)
const editOpen = ref(false)

const form = reactive({
  code: '', name: '', discount_type: 'percent', discount_value: 10, max_discount_amount: '',
  min_purchase_amount: 0, is_sibling_only: false, quota: '', starts_at: '', ends_at: '',
})
const editForm = reactive({
  name: '', discount_type: 'percent', discount_value: 10, max_discount_amount: '',
  min_purchase_amount: 0, is_sibling_only: false, quota: '', starts_at: '', ends_at: '', is_active: true,
})
const inputCls = 'mt-1 min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-1.5 text-sm text-on-surface'

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/vouchers')
    vouchers.value = unwrap(data)
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat daftar voucher.')
  } finally {
    loading.value = false
  }
}

async function createVoucher() {
  saving.value = true
  try {
    const payload = {
      name: form.name.trim(),
      discount_type: form.discount_type,
      discount_value: Number(form.discount_value),
      max_discount_amount: form.max_discount_amount !== '' ? Number(form.max_discount_amount) : null,
      min_purchase_amount: Number(form.min_purchase_amount || 0),
      is_sibling_only: !!form.is_sibling_only,
      quota: form.quota !== '' ? Number(form.quota) : null,
      starts_at: form.starts_at || null,
      ends_at: form.ends_at || null,
    }
    if (manualCode.value && auth.isManagement && form.code.trim()) {
      payload.code = form.code.trim().toUpperCase()
    }
    const { data } = await api.post('/vouchers', payload)
    const createdCode = data?.data?.code || ''
    Object.assign(form, { code: '', name: '', discount_value: 10, max_discount_amount: '', min_purchase_amount: 0, is_sibling_only: false, quota: '', starts_at: '', ends_at: '' })
    toast.success('Voucher promo berhasil dibuat' + (createdCode ? ' (Kode: ' + createdCode + ')' : '') + '.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan voucher.'))
  } finally {
    saving.value = false
  }
}

function openEdit(v) {
  editing.value = v
  Object.assign(editForm, {
    name: v.name || '',
    discount_type: v.discount_type || 'percent',
    discount_value: v.discount_value ?? 10,
    max_discount_amount: v.max_discount_amount ?? '',
    min_purchase_amount: v.min_purchase_amount ?? 0,
    is_sibling_only: !!v.is_sibling_only,
    quota: v.quota ?? '',
    starts_at: v.starts_at ? String(v.starts_at).slice(0, 10) : '',
    ends_at: v.ends_at ? String(v.ends_at).slice(0, 10) : '',
    is_active: !!v.is_active,
  })
  editOpen.value = true
}

async function saveEdit() {
  if (!editing.value) return
  saving.value = true
  try {
    await api.put('/vouchers/' + editing.value.id, {
      name: editForm.name.trim(),
      discount_type: editForm.discount_type,
      discount_value: Number(editForm.discount_value),
      max_discount_amount: editForm.max_discount_amount !== '' && editForm.max_discount_amount !== null ? Number(editForm.max_discount_amount) : null,
      min_purchase_amount: Number(editForm.min_purchase_amount || 0),
      is_sibling_only: !!editForm.is_sibling_only,
      quota: editForm.quota !== '' && editForm.quota !== null ? Number(editForm.quota) : null,
      starts_at: editForm.starts_at || null,
      ends_at: editForm.ends_at || null,
      is_active: !!editForm.is_active,
    })
    editOpen.value = false
    toast.success('Perubahan voucher tersimpan.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memperbarui voucher.'))
  } finally {
    saving.value = false
  }
}

async function toggleActive(v) {
  try {
    await api.put('/vouchers/' + v.id, { is_active: !v.is_active })
    toast.success('Status voucher diperbarui.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal mengubah status voucher.'))
  }
}

async function removeVoucher(v) {
  if (!(await confirmDialog('Hapus voucher ' + v.code + '?', { title: 'Hapus Voucher', confirmText: 'Hapus', danger: true }))) return
  try {
    await api.delete('/vouchers/' + v.id)
    toast.success('Voucher dihapus.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Voucher tidak dapat dihapus.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-col gap-space-2xs pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-amber-700">Keuangan &amp; Promosi</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Voucher Promo &amp; Diskon Kakak-Beradik</h1>
      <p class="font-body-md text-on-surface-variant">Kode voucher dibuat otomatis oleh sistem (khusus Management dapat mengetik kode promo custom).</p>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm text-on-error-container">{{ error }}</p>

    <form class="flex flex-col gap-4 rounded-2xl border border-stone-200 bg-white p-space-lg text-xs shadow-sm" @submit.prevent="createVoucher">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <b class="text-sm text-[#0B2A5B]">Buat Voucher Promo Baru</b>
        <label v-if="auth.isManagement" class="flex cursor-pointer items-center gap-1.5 font-semibold text-blue-700">
          <input v-model="manualCode" type="checkbox" /> <span>Isi Kode Voucher Manual (Management)</span>
        </label>
      </div>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <label class="font-bold">Nama Promo *<input v-model="form.name" required placeholder="mis. Diskon Libur Sekolah 15%" :class="inputCls" /></label>
        <label class="font-bold">Tipe Diskon *<select v-model="form.discount_type" :class="inputCls"><option value="percent">Persentase (%)</option><option value="fixed">Nominal Tetap (Rp)</option></select></label>
        <label class="font-bold">{{ form.discount_type === 'percent' ? 'Besaran Diskon (%) *' : 'Nominal Potongan (Rp) *' }}<input v-model.number="form.discount_value" type="number" min="1" :max="form.discount_type === 'percent' ? 100 : 99999999" required :class="inputCls" /></label>
      </div>

      <label v-if="manualCode && auth.isManagement" class="max-w-xs font-bold">Kode Voucher Custom (Opsional)<input v-model="form.code" placeholder="mis. LIBURAN15 (kosong = auto-generate)" class="uppercase" :class="inputCls" /></label>
      <p v-else class="text-[11px] text-emerald-700">✓ Kode unik voucher otomatis dibuat oleh sistem saat disimpan.</p>

      <details class="rounded-xl border border-stone-200 bg-[#FAF8F4] p-3">
        <summary class="cursor-pointer font-bold text-[#0B2A5B]">Pengaturan Batasan, Kuota &amp; Masa Berlaku (Opsional)</summary>
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
          <label class="font-bold">Maks. Potongan (Rp)<input v-model="form.max_discount_amount" type="number" min="0" placeholder="Kosong = tanpa batas" :class="inputCls" /></label>
          <label class="font-bold">Min. Nominal Tagihan (Rp)<input v-model.number="form.min_purchase_amount" type="number" min="0" :class="inputCls" /></label>
          <label class="font-bold">Kuota Pemakaian<input v-model="form.quota" type="number" min="1" placeholder="Kosong = tak terbatas" :class="inputCls" /></label>
          <label class="font-bold">Tanggal Mulai Berlaku<input v-model="form.starts_at" type="date" :class="inputCls" /></label>
          <label class="font-bold">Tanggal Berakhir<input v-model="form.ends_at" type="date" :class="inputCls" /></label>
          <label class="flex items-center gap-2 pt-5 font-bold"><input v-model="form.is_sibling_only" type="checkbox" /> Khusus Kakak-Beradik</label>
        </div>
      </details>

      <div><button type="submit" :disabled="saving" class="min-h-[44px] rounded-xl brand-bg-primary px-6 text-sm font-bold text-white disabled:opacity-60">Buat Voucher Promo</button></div>
    </form>

    <section class="flex flex-col gap-2 rounded-2xl border border-stone-200 bg-white p-space-lg shadow-sm">
      <p v-if="!vouchers.length && !loading" class="text-sm text-on-surface-variant">Belum ada voucher promo.</p>
      <div v-for="v in vouchers" :key="v.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-[#FAF8F4] p-3 text-sm">
        <div>
          <b class="font-mono text-[#0B2A5B]">{{ v.code }}</b> — {{ v.name }}
          <span v-if="v.is_sibling_only" class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-900">Kakak-Beradik</span>
          <p class="text-xs text-on-surface-variant">Potongan: {{ v.discount_type === 'percent' ? v.discount_value + '%' : formatRupiah(v.discount_value) }} • Terpakai: {{ v.used_count }}<template v-if="v.quota">/{{ v.quota }}</template></p>
        </div>
        <div class="flex items-center gap-2">
          <button type="button" class="min-h-[36px] rounded-lg border border-blue-200 bg-blue-50 px-3 text-xs font-bold text-blue-800" @click="openEdit(v)">Edit</button>
          <button type="button" class="min-h-[36px] rounded-lg border border-outline-variant bg-white px-3 text-xs font-bold" @click="toggleActive(v)">{{ v.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
          <button type="button" class="min-h-[36px] rounded-lg px-2 text-xs font-bold text-error" @click="removeVoucher(v)">Hapus</button>
        </div>
      </div>
    </section>

    <SlideOverDrawer :open="editOpen" :title="'Edit Voucher: ' + (editing?.code || '')" subtitle="Ubah Detail Voucher" @close="editOpen = false">
      <form class="flex flex-col gap-3 text-xs" @submit.prevent="saveEdit">
        <label class="font-bold">Nama Promo *<input v-model="editForm.name" required :class="inputCls" /></label>
        <div class="grid grid-cols-2 gap-2">
          <label class="font-bold">Tipe Diskon<select v-model="editForm.discount_type" :class="inputCls"><option value="percent">Persentase (%)</option><option value="fixed">Nominal Tetap (Rp)</option></select></label>
          <label class="font-bold">Nilai Diskon<input v-model.number="editForm.discount_value" type="number" min="1" required :class="inputCls" /></label>
          <label class="font-bold">Maks. Diskon (Rp)<input v-model="editForm.max_discount_amount" type="number" min="0" :class="inputCls" /></label>
          <label class="font-bold">Min. Tagihan (Rp)<input v-model.number="editForm.min_purchase_amount" type="number" min="0" :class="inputCls" /></label>
          <label class="font-bold">Kuota<input v-model="editForm.quota" type="number" min="1" :class="inputCls" /></label>
          <label class="font-bold">Status<select v-model="editForm.is_active" :class="inputCls"><option :value="true">Aktif</option><option :value="false">Nonaktif</option></select></label>
          <label class="font-bold">Mulai Berlaku<input v-model="editForm.starts_at" type="date" :class="inputCls" /></label>
          <label class="font-bold">Berakhir<input v-model="editForm.ends_at" type="date" :class="inputCls" /></label>
        </div>
        <label class="flex items-center gap-2 font-bold"><input v-model="editForm.is_sibling_only" type="checkbox" /> Khusus Kakak-Beradik</label>
        <button type="submit" :disabled="saving" class="min-h-[44px] rounded-xl brand-bg-primary text-sm font-bold text-white disabled:opacity-60">Simpan Perubahan Voucher</button>
      </form>
    </SlideOverDrawer>
  </div>
</template>
