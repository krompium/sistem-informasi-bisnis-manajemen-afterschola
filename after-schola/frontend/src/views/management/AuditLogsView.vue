<script setup>
// Management Audit Trail Viewer (SYS-06): tracks financial, payroll, RBAC, and session-unlock actions.
import { onMounted, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { formatStamp, unwrap } from '@/lib/format'

const loading = ref(true)
const error = ref('')
const logs = ref([])
const search = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/audit-logs', { params: { search: search.value.trim() || undefined } })
    logs.value = unwrap(data)
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal memuat audit log.')
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-wrap items-end justify-between gap-2 pt-space-xl">
      <div>
        <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Keamanan &amp; Kepatuhan</span>
        <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Audit Log Aktivitas Sensitif</h1>
      </div>
      <div class="flex gap-2">
        <input v-model="search" type="search" placeholder="Cari aksi / ringkasan..." class="min-h-[42px] rounded-xl border border-outline-variant bg-white px-3 text-sm" @keyup.enter="load" />
        <button type="button" class="min-h-[42px] rounded-xl bg-primary-container px-4 text-xs font-bold text-on-primary" @click="load">Cari</button>
      </div>
    </div>

    <p v-if="error" class="rounded-2xl bg-error-container px-space-md py-space-sm text-on-error-container">{{ error }}</p>
    <section class="flex flex-col gap-2 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <p v-if="!logs.length && !loading" class="text-sm text-on-surface-variant">Belum ada catatan audit log.</p>
      <div v-for="l in logs" :key="l.id" class="flex flex-wrap items-start justify-between gap-2 border-b border-surface-container pb-2.5 last:border-0 text-sm">
        <div>
          <span class="rounded bg-blue-50 px-2 py-0.5 font-mono text-xs font-bold text-blue-800">{{ l.action }}</span>
          <span class="ml-2 font-semibold text-on-surface">{{ l.summary }}</span>
          <p class="mt-0.5 text-xs text-on-surface-variant">Oleh: {{ l.actor?.name || 'Sistem' }} ({{ l.actor?.email || '-' }}) • IP: {{ l.ip_address || '-' }}<template v-if="l.branch"> • {{ l.branch.name }}</template></p>
        </div>
        <span class="text-xs text-on-surface-variant">{{ formatStamp(l.created_at) }}</span>
      </div>
    </section>
  </div>
</template>
