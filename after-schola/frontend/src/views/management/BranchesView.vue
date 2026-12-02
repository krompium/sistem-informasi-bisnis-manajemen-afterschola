<script setup>
// Cabang (permission: manage branches) + Upload Foto Cabang, Jam Operasional, Maps & WA.
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { toast } from '@/lib/feedback'
import { useAuthStore } from '@/stores/auth'
import { unwrap } from '@/lib/format'
import AssetDropzone from '@/components/AssetDropzone.vue'
import SlideOverDrawer from '@/components/SlideOverDrawer.vue'
import PhoneInput from '@/components/PhoneInput.vue'

const auth = useAuthStore()
const loading = ref(true)
const branches = ref([])
const loadError = ref('')
const showForm = ref(false)
const editing = ref(null)
const saving = ref(false)
const formError = ref('')
const manualCode = ref(false)
const form = reactive({ name: '', code: '', address: '', operating_hours: '', maps_url: '', whatsapp_number: '', photo: null })
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-2 text-sm text-on-surface'

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await api.get('/branches')
    branches.value = unwrap(data)
  } catch (err) {
    loadError.value = err?.response?.status === 403 ? 'Anda tidak berwenang melihat cabang.' : 'Gagal memuat cabang.'
  } finally {
    loading.value = false
  }
}

function openForm(branch = null) {
  editing.value = branch
  Object.assign(form, {
    name: branch?.name ?? '',
    code: branch?.code ?? '',
    address: branch?.address ?? '',
    operating_hours: branch?.operating_hours ?? '',
    maps_url: branch?.maps_url ?? '',
    whatsapp_number: branch?.whatsapp_number ?? '',
    photo: null,
  })
  manualCode.value = !!branch
  formError.value = ''
  showForm.value = true
}

function errorMessage(err, fallback) {
  const res = err?.response
  if (res?.status === 422) return Object.values(res.data?.errors ?? {}).flat().join(' ') || 'Data tidak valid.'
  if (res?.status === 403) return 'Anda tidak berwenang melakukan ini.'
  if (res?.status === 404) return 'Cabang tidak ditemukan atau di luar cakupan Anda.'
  return fallback
}

async function submit() {
  saving.value = true
  formError.value = ''
  try {
    const fd = new FormData()
    fd.append('name', form.name)
    if (manualCode.value && form.code.trim()) fd.append('code', form.code.trim().toUpperCase())
    if (form.address) fd.append('address', form.address)
    if (form.operating_hours) fd.append('operating_hours', form.operating_hours)
    if (form.maps_url) fd.append('maps_url', form.maps_url)
    if (form.whatsapp_number) fd.append('whatsapp_number', form.whatsapp_number)
    if (form.photo) fd.append('photo', form.photo)

    if (editing.value) {
      fd.append('_method', 'PUT')
      await api.post('/branches/' + editing.value.id, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    } else {
      await api.post('/branches', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    }
    showForm.value = false
    toast.success('Data cabang & aset berhasil disimpan.')
    await load()
  } catch (err) {
    formError.value = errorMessage(err, 'Gagal menyimpan cabang.')
  } finally {
    saving.value = false
  }
}

async function toggleActive(branch) {
  try {
    await api.put('/branches/' + branch.id, { name: branch.name, code: branch.code, address: branch.address, is_active: !branch.is_active })
    toast.success('Status cabang diperbarui.')
    await load()
  } catch (err) {
    toast.error(errorMessage(err, 'Gagal mengubah status cabang.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col pb-space-3xl">
    <div class="flex flex-col justify-between gap-space-md py-space-xl lg:flex-row lg:items-center">
      <div>
        <span class="font-label-sm font-semibold uppercase tracking-widest text-amber-700">Fondasi • Cabang</span>
        <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Cabang</h1>
        <p class="font-body-md text-on-surface-variant">Lokasi operasional, foto cabang, jam buka, dan kontak WhatsApp resmi.</p>
      </div>
      <button v-if="auth.hasAllBranches" class="inline-flex min-h-[44px] items-center gap-1.5 self-start rounded-xl brand-bg-primary px-5 text-sm font-bold text-white shadow-sm lg:self-center" @click="openForm()">
        <span class="material-symbols-outlined text-[18px]">add_business</span><span>Tambah Cabang</span>
      </button>
    </div>

    <div v-if="loading" class="space-y-space-sm"><div v-for="i in 3" :key="i" class="h-14 animate-pulse rounded-xl bg-surface-container"></div></div>
    <div v-else-if="loadError" class="rounded-2xl bg-error-container px-space-lg py-space-md text-on-error-container">{{ loadError }}</div>
    <div v-else class="overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm">
      <div v-for="b in branches" :key="b.id" class="flex flex-col gap-3 border-b border-stone-100 px-space-md py-space-sm last:border-0 sm:flex-row sm:items-center">
        <div class="flex items-center gap-3">
          <img v-if="b.photo_url" :src="b.photo_url" :alt="b.name" class="h-11 w-14 shrink-0 rounded-xl object-cover" />
          <span v-else class="flex h-10 min-w-12 shrink-0 items-center justify-center rounded-xl bg-primary-fixed px-2 text-xs font-bold text-primary">{{ b.code }}</span>
          <div>
            <span class="font-label-lg font-bold text-on-surface">{{ b.name }} ({{ b.code }})</span>
            <p class="text-xs text-on-surface-variant">{{ b.address || 'Alamat belum diisi' }}<template v-if="b.operating_hours"> • {{ b.operating_hours }}</template></p>
          </div>
        </div>
        <div class="flex items-center gap-1.5 sm:ml-auto">
          <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="b.is_active ? 'bg-[#D1FAE5] text-[#065F46]' : 'bg-surface-container text-outline'">{{ b.is_active ? 'Aktif' : 'Nonaktif' }}</span>
          <button class="rounded-lg p-1.5 text-primary hover:bg-surface-container" @click="toggleActive(b)"><span class="material-symbols-outlined text-[18px]">{{ b.is_active ? 'toggle_on' : 'toggle_off' }}</span></button>
          <button class="rounded-lg p-1.5 text-secondary hover:bg-surface-container" @click="openForm(b)"><span class="material-symbols-outlined text-[18px]">edit</span></button>
        </div>
      </div>
    </div>

    <SlideOverDrawer :open="showForm" :title="editing ? 'Ubah Cabang' : 'Tambah Cabang Baru'" subtitle="Profil Cabang & Foto Lokasi" @close="showForm = false">
      <form class="flex flex-col gap-3 text-xs" @submit.prevent="submit">
        <p v-if="formError" class="rounded-xl bg-error-container px-3 py-2 text-on-error-container">{{ formError }}</p>
        <label class="font-bold">Nama Cabang<input v-model="form.name" required :class="inputCls" /></label>
        <div class="rounded-xl border border-stone-200 bg-[#FAF8F4] p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="font-bold text-[#0B2A5B]">Kode Cabang</span>
            <label v-if="auth.isManagement" class="flex cursor-pointer items-center gap-1.5 text-[11px] font-semibold text-blue-700">
              <input v-model="manualCode" type="checkbox" /> <span>Atur Kode Manual (Management)</span>
            </label>
          </div>
          <input v-if="manualCode && auth.isManagement" v-model="form.code" maxlength="10" placeholder="Kosongkan untuk auto-generate (mis. BDG)" class="mt-2 uppercase" :class="inputCls" />
          <p v-else class="mt-1 text-[11px] text-emerald-700">✓ Kode cabang dibuat otomatis oleh sistem dari nama cabang.</p>
        </div>
        <AssetDropzone label="Foto Lokasi / Lab Cabang" :existing-url="editing?.photo_url || ''" @select="form.photo = $event" />
        <label class="font-bold">Alamat Lengkap<textarea v-model="form.address" rows="2" :class="inputCls"></textarea></label>
        <label class="font-bold">Jam Operasional<input v-model="form.operating_hours" placeholder="Selasa-Minggu, 09:00-18:00 WIB" :class="inputCls" /></label>
        <label class="font-bold">Link Google Maps<input v-model="form.maps_url" type="url" placeholder="https://maps.google.com/..." :class="inputCls" /></label>
        <div class="flex flex-col gap-1"><span class="font-bold">WhatsApp Cabang</span><PhoneInput v-model="form.whatsapp_number" /></div>
        <button type="submit" :disabled="saving" class="min-h-[44px] rounded-xl brand-bg-primary text-sm font-bold text-white disabled:opacity-60">{{ saving ? 'Menyimpan…' : 'Simpan Cabang' }}</button>
      </form>
    </SlideOverDrawer>
  </div>
</template>
