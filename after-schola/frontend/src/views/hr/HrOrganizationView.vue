<script setup>
import { onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { confirmDialog, toast } from '@/lib/feedback'
import { unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const loading = ref(true)
const error = ref('')
const departments = ref([])
const positions = ref([])

const manualDeptCode = ref(false)
const manualPosCode = ref(false)
const deptForm = reactive({ id: null, code: '', name: '', description: '', is_active: true })
const posForm = reactive({ id: null, department_id: '', code: '', title: '', level: 'staff', is_active: true })
const savingDept = ref(false)
const savingPos = ref(false)

const inputCls = 'min-h-[44px] w-full rounded-xl border border-outline-variant bg-white px-space-sm py-2 font-body-md text-on-surface'

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [d, p] = await Promise.all([api.get('/hr/departments'), api.get('/hr/positions')])
    departments.value = unwrap(d.data)
    positions.value = unwrap(p.data)
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat struktur organisasi.')
  } finally {
    loading.value = false
  }
}

function resetDept() {
  manualDeptCode.value = false
  Object.assign(deptForm, { id: null, code: '', name: '', description: '', is_active: true })
}
function editDept(d) {
  manualDeptCode.value = false
  Object.assign(deptForm, { id: d.id, code: d.code, name: d.name, description: d.description || '', is_active: d.is_active })
}
async function saveDept() {
  savingDept.value = true
  try {
    const payload = {
      name: deptForm.name.trim(),
      description: deptForm.description.trim() || null,
      is_active: deptForm.is_active,
    }
    if (manualDeptCode.value && auth.isManagement && deptForm.code.trim()) {
      payload.code = deptForm.code.trim().toUpperCase()
    }
    if (deptForm.id) await api.put('/hr/departments/' + deptForm.id, payload)
    else await api.post('/hr/departments', payload)
    toast.success('Departemen tersimpan.')
    resetDept()
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan departemen.'))
  } finally {
    savingDept.value = false
  }
}
async function removeDept(d) {
  const ok = await confirmDialog('Hapus departemen ' + d.name + '?', { title: 'Hapus Departemen', confirmText: 'Hapus', danger: true })
  if (!ok) return
  try {
    await api.delete('/hr/departments/' + d.id)
    toast.success('Departemen dihapus.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Departemen tidak dapat dihapus.'))
  }
}

function resetPos() {
  manualPosCode.value = false
  Object.assign(posForm, { id: null, department_id: '', code: '', title: '', level: 'staff', is_active: true })
}
function editPos(p) {
  manualPosCode.value = false
  Object.assign(posForm, { id: p.id, department_id: p.department_id, code: p.code, title: p.title, level: p.level || 'staff', is_active: p.is_active })
}
async function savePos() {
  savingPos.value = true
  try {
    const payload = {
      department_id: Number(posForm.department_id),
      title: posForm.title.trim(),
      level: posForm.level || null,
      is_active: posForm.is_active,
    }
    if (manualPosCode.value && auth.isManagement && posForm.code.trim()) {
      payload.code = posForm.code.trim().toUpperCase()
    }
    if (posForm.id) await api.put('/hr/positions/' + posForm.id, payload)
    else await api.post('/hr/positions', payload)
    toast.success('Jabatan tersimpan.')
    resetPos()
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan jabatan.'))
  } finally {
    savingPos.value = false
  }
}
async function removePos(p) {
  const ok = await confirmDialog('Hapus jabatan ' + p.title + '?', { title: 'Hapus Jabatan', confirmText: 'Hapus', danger: true })
  if (!ok) return
  try {
    await api.delete('/hr/positions/' + p.id)
    toast.success('Jabatan dihapus.')
    await load()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Jabatan tidak dapat dihapus.'))
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-lg pb-space-3xl">
    <div class="pt-space-xl">
      <span class="font-label-sm text-label-sm font-semibold uppercase tracking-widest text-secondary">Modul SDM &amp; HR</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Departemen &amp; Jabatan</h1>
      <p class="font-body-md text-body-md text-on-surface-variant">Master struktur organisasi. Kode departemen dan jabatan dibuat otomatis oleh sistem.</p>
    </div>

    <p v-if="error" class="rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ error }}</p>

    <div class="grid grid-cols-1 gap-space-lg lg:grid-cols-2">
      <!-- Departemen -->
      <section class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="font-headline-sm font-bold text-on-surface">Departemen ({{ departments.length }})</h2>
          <label v-if="auth.isManagement" class="flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-blue-700">
            <input v-model="manualDeptCode" type="checkbox" /> <span>Kode Manual (Management)</span>
          </label>
        </div>
        <form class="flex flex-col gap-space-xs" @submit.prevent="saveDept">
          <input v-model="deptForm.name" required maxlength="120" placeholder="Nama departemen (mis. Akademik & Kurikulum)" :class="inputCls" />
          <input v-if="manualDeptCode && auth.isManagement" v-model="deptForm.code" maxlength="20" placeholder="Kode manual (kosongkan = otomatis)" class="uppercase" :class="inputCls" />
          <p v-else class="text-[11px] text-emerald-700">✓ Kode departemen dibuat otomatis oleh sistem{{ deptForm.id ? ' (' + deptForm.code + ')' : '' }}.</p>
          <input v-model="deptForm.description" maxlength="500" placeholder="Deskripsi (opsional)" :class="inputCls" />
          <div class="flex items-center gap-2 pt-1">
            <button type="submit" :disabled="savingDept" class="min-h-[44px] rounded-xl bg-primary-container px-space-md py-2 font-label-lg text-on-primary disabled:opacity-60">
              {{ deptForm.id ? 'Perbarui' : 'Tambah Departemen' }}
            </button>
            <button v-if="deptForm.id" type="button" class="min-h-[44px] rounded-xl border border-outline-variant px-space-md py-2 font-label-lg text-on-surface" @click="resetDept">Batal</button>
          </div>
        </form>
        <div v-if="loading" class="h-24 animate-pulse rounded-xl bg-surface-container"></div>
        <div v-else class="divide-y divide-surface-container">
          <div v-for="d in departments" :key="d.id" class="flex items-center justify-between gap-2 py-space-xs">
            <div>
              <b class="font-label-lg text-on-surface">{{ d.name }} <span class="font-mono text-xs text-on-surface-variant">({{ d.code }})</span></b>
              <p class="font-body-sm text-on-surface-variant">{{ d.positions_count ?? 0 }} jabatan • {{ d.employees_count ?? 0 }} karyawan</p>
            </div>
            <div class="flex items-center gap-1">
              <button type="button" class="rounded-lg p-2 text-secondary hover:bg-surface-container" @click="editDept(d)"><span class="material-symbols-outlined text-[18px]">edit</span></button>
              <button type="button" class="rounded-lg p-2 text-error hover:bg-error-container/40" @click="removeDept(d)"><span class="material-symbols-outlined text-[18px]">delete</span></button>
            </div>
          </div>
        </div>
      </section>

      <!-- Jabatan -->
      <section class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="font-headline-sm font-bold text-on-surface">Jabatan ({{ positions.length }})</h2>
          <label v-if="auth.isManagement" class="flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-blue-700">
            <input v-model="manualPosCode" type="checkbox" /> <span>Kode Manual (Management)</span>
          </label>
        </div>
        <form class="grid grid-cols-1 gap-space-xs sm:grid-cols-2" @submit.prevent="savePos">
          <select v-model="posForm.department_id" required :class="inputCls">
            <option value="" disabled>Pilih departemen</option>
            <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
          </select>
          <select v-model="posForm.level" :class="inputCls">
            <option value="staff">Staff / Trainer</option>
            <option value="senior">Senior</option>
            <option value="lead">Koordinator / Lead</option>
            <option value="manager">Manager</option>
            <option value="director">Pimpinan</option>
          </select>
          <input v-model="posForm.title" required maxlength="120" placeholder="Nama jabatan (mis. Senior Trainer)" class="sm:col-span-2" :class="inputCls" />
          <input v-if="manualPosCode && auth.isManagement" v-model="posForm.code" maxlength="20" placeholder="Kode manual (kosongkan = POS-001)" class="uppercase sm:col-span-2" :class="inputCls" />
          <p v-else class="text-[11px] text-emerald-700 sm:col-span-2">✓ Kode jabatan dibuat otomatis oleh sistem{{ posForm.id ? ' (' + posForm.code + ')' : '' }}.</p>
          <div class="flex items-center gap-2 sm:col-span-2">
            <button type="submit" :disabled="savingPos" class="min-h-[44px] rounded-xl bg-primary-container px-space-md py-2 font-label-lg text-on-primary disabled:opacity-60">
              {{ posForm.id ? 'Perbarui' : 'Tambah Jabatan' }}
            </button>
            <button v-if="posForm.id" type="button" class="min-h-[44px] rounded-xl border border-outline-variant px-space-md py-2 font-label-lg text-on-surface" @click="resetPos">Batal</button>
          </div>
        </form>
        <div v-if="loading" class="h-24 animate-pulse rounded-xl bg-surface-container"></div>
        <div v-else class="divide-y divide-surface-container">
          <div v-for="p in positions" :key="p.id" class="flex items-center justify-between gap-2 py-space-xs">
            <div>
              <b class="font-label-lg text-on-surface">{{ p.title }} <span class="font-mono text-xs text-on-surface-variant">({{ p.code }})</span></b>
              <p class="font-body-sm text-on-surface-variant">{{ p.department?.name }} • Level: {{ p.level || '-' }} • {{ p.employees_count ?? 0 }} karyawan</p>
            </div>
            <div class="flex items-center gap-1">
              <button type="button" class="rounded-lg p-2 text-secondary hover:bg-surface-container" @click="editPos(p)"><span class="material-symbols-outlined text-[18px]">edit</span></button>
              <button type="button" class="rounded-lg p-2 text-error hover:bg-error-container/40" @click="removePos(p)"><span class="material-symbols-outlined text-[18px]">delete</span></button>
            </div>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>
