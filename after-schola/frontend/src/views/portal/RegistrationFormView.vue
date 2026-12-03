<script setup>
// Pendaftaran resmi pasca-trial (M-11, M-33, M-34): auto-fill biodata dari trial,
// kelengkapan keselamatan & kesiapan perangkat setara Daftar Langsung, dan pilihan paket terkunci jenjang.
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { onBeforeRouteLeave, RouterLink, useRoute, useRouter } from 'vue-router'
import { confirmDialog } from '@/lib/feedback'
import api from '@/lib/api'
import { formatRupiah } from '@/lib/format'
import { errMsg, inputCls, labelCls } from './portalCommon'
import PhoneInput from '@/components/PhoneInput.vue'
import SchoolCombobox from '@/components/SchoolCombobox.vue'
import GradeSelect from '@/components/GradeSelect.vue'

const route = useRoute()
const router = useRouter()
const base = '/parent/children/' + route.params.id

const loading = ref(true)
const loadError = ref('')
const saving = ref('')
const formError = ref('')
const notice = ref('')
const isDirty = ref(false)
const hydrating = ref(false)
const meta = reactive({ status: '', editable: false, revision_note: null, education_level: '' })
const programs = ref([])
const form = reactive({
  student_name: '',
  nickname: '',
  birth_date: '',
  gender: 'L',
  origin_school: '',
  origin_class: '',
  program_id: '',
  parent_name: '',
  parent_phone: '',
  parent_email: '',
  parent_address: '',
  emergency_contact_name: '',
  emergency_contact_phone: '',
  medical_notes: '',
  device_readiness: 'laptop_sendiri',
  portfolio_consent: true,
})

const STATUS_LABELS = {
  belum_diisi: 'Belum diisi',
  draft: 'Draft',
  perlu_revisi: 'Perlu diperbaiki',
  menunggu_verifikasi: 'Menunggu verifikasi',
  terverifikasi: 'Terverifikasi',
}
const chosenProgram = computed(() => programs.value.find((p) => Number(p.id) === Number(form.program_id)))
const effectiveLevel = computed(() => (meta.education_level || chosenProgram.value?.jenjang || '').toLowerCase())
const ageLabel = computed(() => {
  if (!form.birth_date) return ''
  const dob = new Date(form.birth_date + 'T00:00:00')
  if (Number.isNaN(dob.getTime())) return ''
  const now = new Date()
  let y = now.getFullYear() - dob.getFullYear()
  const md = now.getMonth() - dob.getMonth()
  if (md < 0 || (md === 0 && now.getDate() < dob.getDate())) y -= 1
  return y > 0 && y < 30 ? y + ' tahun' : ''
})

function apply(payload) {
  hydrating.value = true
  const { data, options } = payload
  meta.status = data.status
  meta.editable = data.editable
  meta.revision_note = data.revision_note
  for (const key of Object.keys(form)) {
    if (key === 'portfolio_consent') {
      form.portfolio_consent = data.form?.portfolio_consent !== undefined ? Boolean(data.form.portfolio_consent) : true
    } else if (key === 'gender') {
      form.gender = data.form?.gender || 'L'
    } else if (key === 'device_readiness') {
      form.device_readiness = data.form?.device_readiness || 'laptop_sendiri'
    } else {
      form[key] = data.form?.[key] ?? ''
    }
  }
  if (options) {
    programs.value = options.programs || []
    if (options.education_level) meta.education_level = options.education_level
  }
  isDirty.value = false
  hydrating.value = false
}

async function load() {
  loading.value = true
  try {
    const { data } = await api.get(base + '/registration')
    apply(data)
  } catch (err) {
    loadError.value = errMsg(err, 'Formulir pendaftaran belum dapat dibuka.')
  } finally {
    loading.value = false
  }
}

const body = () => ({
  ...form,
  birth_date: form.birth_date || null,
  program_id: form.program_id || null,
  portfolio_consent: !!form.portfolio_consent,
})

async function save() {
  const { data } = await api.put(base + '/registration', body())
  apply(data)
}

async function saveDraft() {
  saving.value = 'draft'
  formError.value = ''
  notice.value = ''
  try {
    await save()
    notice.value = 'Draft tersimpan.'
  } catch (err) {
    formError.value = errMsg(err, 'Gagal menyimpan.')
  } finally {
    saving.value = ''
  }
}

async function submit() {
  saving.value = 'submit'
  formError.value = ''
  notice.value = ''
  try {
    await save()
    await api.post(base + '/registration/submit')
    router.push('/portal')
  } catch (err) {
    formError.value = errMsg(err, 'Gagal mengirim pendaftaran.')
  } finally {
    saving.value = ''
  }
}

watch(form, () => {
  if (!hydrating.value && meta.editable) isDirty.value = true
}, { deep: true })

function onBeforeUnload(e) {
  if (!isDirty.value || !meta.editable) return
  e.preventDefault()
  e.returnValue = ''
}

onBeforeRouteLeave(async () => {
  if (!isDirty.value || !meta.editable) return true
  return await confirmDialog('Ada perubahan formulir yang belum disimpan. Yakin meninggalkan halaman ini?', {
    title: 'Perubahan Belum Disimpan',
    confirmText: 'Tinggalkan Halaman',
    danger: true,
  })
})

onMounted(() => {
  if (typeof window !== 'undefined') window.addEventListener('beforeunload', onBeforeUnload)
  load()
})
onBeforeUnmount(() => {
  if (typeof window !== 'undefined') window.removeEventListener('beforeunload', onBeforeUnload)
})
</script>

<template>
  <div class="flex w-full flex-col pb-space-3xl">
    <div class="pt-space-lg">
      <RouterLink :to="'/portal/anak/' + route.params.id" class="font-label-lg text-label-lg text-secondary hover:underline">← Kembali</RouterLink>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-space-sm py-space-lg">
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Pendaftaran resmi</h1>
      <span v-if="meta.status" class="rounded-full bg-surface-container-high px-3 py-1 font-label-sm text-label-sm font-semibold text-on-surface">
        {{ STATUS_LABELS[meta.status] || meta.status }}
      </span>
    </div>

    <p v-if="loadError" class="rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ loadError }}</p>
    <div v-else-if="loading" class="h-24 animate-pulse rounded-2xl bg-surface-container"></div>

    <template v-else>
      <div v-if="meta.status === 'perlu_revisi' && meta.revision_note" class="mb-space-md rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">
        <b>Catatan dari admin:</b> {{ meta.revision_note }}
      </div>
      <p v-if="!meta.editable" class="mb-space-md rounded-xl bg-surface-container-low px-space-md py-space-sm font-body-md text-on-surface-variant">
        Pendaftaran sudah diajukan dan tidak dapat diubah. Anda akan mendapat kabar bila perlu perbaikan atau setelah diverifikasi.
      </p>

      <form class="flex flex-col gap-space-md" @submit.prevent="submit">
        <fieldset :disabled="!meta.editable" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
          <legend class="font-headline-sm text-headline-sm font-bold text-on-surface">Data lengkap anak</legend>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-student">Nama lengkap anak</label>
              <input id="reg-student" v-model="form.student_name" required :class="inputCls" />
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-nick">Nama panggilan (opsional)</label>
              <input id="reg-nick" v-model="form.nickname" placeholder="mis. Raka" :class="inputCls" />
            </div>
          </div>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-birth">Tanggal lahir <span v-if="ageLabel" class="ml-1 rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-bold text-blue-800">{{ ageLabel }}</span></label>
              <input id="reg-birth" v-model="form.birth_date" type="date" :class="inputCls" />
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-gender">Jenis kelamin</label>
              <select id="reg-gender" v-model="form.gender" :class="inputCls">
                <option value="L">Laki-laki</option>
                <option value="P">Perempuan</option>
              </select>
            </div>
          </div>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-school">Asal sekolah</label>
              <SchoolCombobox id="reg-school" v-model="form.origin_school" :education-level="effectiveLevel" :disabled="!meta.editable" />
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-class">Kelas</label>
              <GradeSelect id="reg-class" v-model="form.origin_class" :education-level="effectiveLevel" :disabled="!meta.editable" />
            </div>
          </div>
        </fieldset>

        <fieldset :disabled="!meta.editable" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
          <legend class="font-headline-sm text-headline-sm font-bold text-on-surface">Data orang tua &amp; keselamatan</legend>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-parent">Nama orang tua</label>
              <input id="reg-parent" v-model="form.parent_name" required :class="inputCls" />
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-phone">Nomor telepon</label>
              <PhoneInput id="reg-phone" v-model="form.parent_phone" required :disabled="!meta.editable" />
            </div>
          </div>
          <div class="flex flex-col gap-1">
            <label :class="labelCls" for="reg-email">Email</label>
            <input id="reg-email" v-model="form.parent_email" type="email" :class="inputCls" />
          </div>
          <div class="flex flex-col gap-1">
            <label :class="labelCls" for="reg-address">Alamat</label>
            <textarea id="reg-address" v-model="form.parent_address" rows="2" :class="inputCls"></textarea>
          </div>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-em-name">Kontak darurat (nama keluarga)</label>
              <input id="reg-em-name" v-model="form.emergency_contact_name" placeholder="mis. Ayah / Nenek / Paman" :class="inputCls" />
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-em-phone">No. HP kontak darurat</label>
              <PhoneInput id="reg-em-phone" v-model="form.emergency_contact_phone" :disabled="!meta.editable" />
            </div>
          </div>
          <div class="grid gap-space-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-device">Kesiapan perangkat belajar</label>
              <select id="reg-device" v-model="form.device_readiness" :class="inputCls">
                <option value="laptop_sendiri">Bawa Laptop Sendiri</option>
                <option value="komputer_lab">Pakai Komputer Lab Cabang</option>
                <option value="online_laptop">Kelas Online via Laptop/PC</option>
              </select>
            </div>
            <div class="flex flex-col gap-1">
              <label :class="labelCls" for="reg-med">Catatan kesehatan / alergi (opsional)</label>
              <input id="reg-med" v-model="form.medical_notes" placeholder="mis. Alergi kacang / tidak ada" :class="inputCls" />
            </div>
          </div>
          <label class="flex items-start gap-2 pt-1 text-xs text-on-surface-variant">
            <input v-model="form.portfolio_consent" type="checkbox" class="mt-0.5 h-4 w-4" />
            <span>Saya mengizinkan karya proyek terbaik ananda (dengan nama belakang disamarkan sesuai UU PDP) ditampilkan di Galeri Karya After Schola.</span>
          </label>
        </fieldset>

        <fieldset :disabled="!meta.editable" class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
          <legend class="font-headline-sm text-headline-sm font-bold text-on-surface">Pilihan paket<template v-if="meta.education_level"> (Khusus {{ meta.education_level.toUpperCase() }})</template></legend>
          <div class="flex flex-col gap-1">
            <label :class="labelCls" for="reg-program">Program</label>
            <select id="reg-program" v-model="form.program_id" :class="inputCls">
              <option v-for="p in programs" :key="p.id" :value="p.id">{{ p.name }} ({{ p.jenjang }})</option>
            </select>
          </div>
          <p v-if="chosenProgram" class="font-body-md text-body-md text-on-surface">Biaya: <b>{{ formatRupiah(chosenProgram.price) }}</b></p>
        </fieldset>

        <p v-if="formError" class="rounded-lg bg-error-container px-space-sm py-2 font-body-sm text-on-error-container">{{ formError }}</p>
        <p v-if="notice" class="rounded-lg bg-primary-fixed px-space-sm py-2 font-body-sm text-primary">{{ notice }}</p>

        <div v-if="meta.editable" class="flex flex-wrap gap-space-xs">
          <button type="submit" :disabled="!!saving" class="rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 active:scale-95 disabled:opacity-60">
            {{ saving === 'submit' ? 'Mengirim…' : 'Kirim pendaftaran' }}
          </button>
          <button type="button" :disabled="!!saving" class="rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface transition-all hover:bg-surface-container-low disabled:opacity-60" @click="saveDraft">
            {{ saving === 'draft' ? 'Menyimpan…' : 'Simpan draft' }}
          </button>
        </div>
      </form>
    </template>
  </div>
</template>
