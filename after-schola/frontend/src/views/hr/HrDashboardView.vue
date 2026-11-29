<script setup>
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { formatDateShort } from '@/lib/format'

const loading = ref(true)
const error = ref('')
const branchId = ref('')
const summary = ref(null)

const TYPE_LABELS = { pkwt: 'PKWT (Kontrak)', pkwtt: 'PKWTT (Tetap)', mitra_trainer: 'Mitra Trainer' }

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/hr/summary', { params: { branch_id: branchId.value || undefined } })
    summary.value = data.data
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat ringkasan HR.')
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-lg pb-space-3xl">
    <div class="flex flex-col justify-between gap-space-sm pt-space-xl sm:flex-row sm:items-end">
      <div>
        <span class="font-label-sm text-label-sm font-semibold uppercase tracking-widest text-secondary">Modul SDM &amp; HR</span>
        <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Dashboard HR</h1>
        <p class="font-body-md text-body-md text-on-surface-variant">Ringkasan SDM aktif, komposisi kontrak, dan peringatan masa kontrak H-30.</p>
      </div>
      <div class="flex flex-wrap items-center gap-space-xs">
        <select v-if="summary?.branches?.length > 1" v-model="branchId" class="min-h-[44px] rounded-xl border border-outline-variant bg-white px-space-sm py-2 font-body-md text-on-surface" @change="load">
          <option value="">Semua cabang saya</option>
          <option v-for="b in summary.branches" :key="b.id" :value="b.id">{{ b.name }}</option>
        </select>
        <RouterLink to="/hr/karyawan" class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl bg-primary-container px-space-md py-2 font-label-lg text-label-lg text-on-primary shadow-sm hover:opacity-95">
          <span class="material-symbols-outlined text-[18px]">groups</span>
          <span>Direktori Karyawan</span>
        </RouterLink>
      </div>
    </div>

    <p v-if="error" class="rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ error }}</p>
    <div v-else-if="loading" class="grid grid-cols-1 gap-space-md sm:grid-cols-2 lg:grid-cols-4">
      <div v-for="n in 4" :key="n" class="h-28 animate-pulse rounded-2xl bg-surface-container"></div>
    </div>

    <template v-else-if="summary">
      <section class="grid grid-cols-1 gap-space-md sm:grid-cols-2 lg:grid-cols-4">
        <div class="flex flex-col gap-1 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
          <span class="font-label-md text-label-md font-semibold text-on-surface-variant">Karyawan Aktif</span>
          <b class="font-headline-lg text-headline-lg text-primary">{{ summary.headcount.aktif }}</b>
          <span class="font-body-sm text-body-sm text-on-surface-variant">Total profil tercatat: {{ summary.headcount.total }}</span>
        </div>
        <div class="flex flex-col gap-1 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
          <span class="font-label-md text-label-md font-semibold text-on-surface-variant">Probation</span>
          <b class="font-headline-lg text-headline-lg text-on-surface">{{ summary.headcount.probation }}</b>
          <span class="font-body-sm text-body-sm text-on-surface-variant">Cuti panjang: {{ summary.headcount.cuti_panjang }}</span>
        </div>
        <div class="flex flex-col gap-1 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
          <span class="font-label-md text-label-md font-semibold text-on-surface-variant">Mitra Trainer</span>
          <b class="font-headline-lg text-headline-lg text-on-surface">{{ summary.by_employment_type.mitra_trainer ?? 0 }}</b>
          <span class="font-body-sm text-body-sm text-on-surface-variant">PKWT: {{ summary.by_employment_type.pkwt ?? 0 }} • PKWTT: {{ summary.by_employment_type.pkwtt ?? 0 }}</span>
        </div>
        <div class="flex flex-col gap-1 rounded-2xl p-space-lg shadow-sm" :class="summary.expiring_contracts_count > 0 ? 'bg-amber-50 ring-1 ring-amber-200' : 'bg-surface-container-lowest'">
          <span class="font-label-md text-label-md font-semibold text-amber-900">Kontrak Berakhir &le; 30 Hari</span>
          <b class="font-headline-lg text-headline-lg" :class="summary.expiring_contracts_count > 0 ? 'text-amber-800' : 'text-on-surface'">{{ summary.expiring_contracts_count }}</b>
          <span class="font-body-sm text-body-sm text-on-surface-variant">Perlu evaluasi perpanjangan</span>
        </div>
      </section>

      <div class="grid grid-cols-1 gap-space-md lg:grid-cols-2">
        <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
          <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Peringatan Kontrak H-30</h2>
          <p v-if="!summary.expiring_contracts.length" class="font-body-md text-body-md text-on-surface-variant">Tidak ada kontrak aktif yang berakhir dalam 30 hari ke depan.</p>
          <div v-else class="flex flex-col gap-space-xs">
            <RouterLink
              v-for="c in summary.expiring_contracts"
              :key="c.id"
              :to="'/hr/karyawan/' + c.employee_profile_id"
              class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50/70 px-space-md py-space-sm hover:bg-amber-100/70"
            >
              <div class="flex flex-col">
                <b class="font-label-lg text-on-surface">{{ c.employee?.name }} ({{ c.employee?.employee_code }})</b>
                <span class="font-body-sm text-on-surface-variant">{{ c.contract_number }} • {{ c.employee?.branch }}</span>
              </div>
              <span class="rounded-full bg-amber-200 px-2.5 py-0.5 font-label-sm font-bold text-amber-900">H-{{ c.days_remaining }} ({{ formatDateShort(c.end_date) }})</span>
            </RouterLink>
          </div>
        </section>

        <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
          <div class="flex items-center justify-between">
            <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Sebaran per Departemen</h2>
            <RouterLink to="/hr/organisasi" class="font-label-md font-semibold text-primary hover:underline">Kelola Struktur</RouterLink>
          </div>
          <p v-if="!summary.by_department.length" class="font-body-md text-body-md text-on-surface-variant">Belum ada karyawan terdaftar.</p>
          <div v-else class="flex flex-col gap-space-xs">
            <div v-for="row in summary.by_department" :key="row.department" class="flex items-center justify-between rounded-xl bg-surface-container-low px-space-md py-space-sm">
              <span class="font-label-lg text-on-surface">{{ row.department }}</span>
              <b class="rounded-full bg-primary-fixed px-3 py-0.5 font-label-md text-primary">{{ row.count }} orang</b>
            </div>
          </div>
        </section>
      </div>

      <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Bergabung Terbaru</h2>
        <p v-if="!summary.recent_hires.length" class="font-body-md text-body-md text-on-surface-variant">Belum ada data karyawan.</p>
        <div v-else class="divide-y divide-surface-container">
          <RouterLink v-for="e in summary.recent_hires" :key="e.id" :to="'/hr/karyawan/' + e.id" class="flex flex-wrap items-center justify-between gap-2 py-space-sm hover:bg-surface-container-low/60">
            <div class="flex flex-col">
              <b class="font-label-lg text-on-surface">{{ e.name }} <span class="font-normal text-on-surface-variant">({{ e.employee_code }})</span></b>
              <span class="font-body-sm text-on-surface-variant">{{ e.position || 'Belum ada jabatan' }} • {{ e.department || 'Tanpa departemen' }} • {{ e.branch }}</span>
            </div>
            <div class="flex items-center gap-2">
              <span class="rounded-full bg-surface-container px-2.5 py-0.5 font-label-sm font-semibold text-on-surface-variant">{{ TYPE_LABELS[e.employment_type] || e.employment_type }}</span>
              <span class="font-body-sm text-on-surface-variant">{{ formatDateShort(e.join_date) }}</span>
            </div>
          </RouterLink>
        </div>
      </section>
    </template>
  </div>
</template>
