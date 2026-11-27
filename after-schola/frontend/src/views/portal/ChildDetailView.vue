<script setup>
// Detail anak (ORT-04, ORT-05): hasil trial, rekomendasi level, penawaran program, dan keputusan Lanjut / Tidak lanjut.
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import api from '@/lib/api'
import { toast } from '@/lib/feedback'
import { formatRupiah, formatStamp } from '@/lib/format'
import JourneyStepper from './JourneyStepper.vue'
import { errMsg, inputCls, labelCls, scoreBadge, toneOf } from './portalCommon'

const route = useRoute()
const router = useRouter()
const child = ref(null)
const loading = ref(true)
const loadError = ref('')
const saving = ref(false)
const actionError = ref('')
const declining = ref(false)
const reason = ref('')
const confirmingRenewal = ref(false)
const renewError = ref('')

const SCORE_LABELS = [
  ['enthusiasm', 'Antusiasme'],
  ['understanding', 'Pemahaman'],
  ['focus', 'Fokus'],
  ['collaboration', 'Kerja sama'],
]

const attended = computed(() => child.value?.evaluation?.attendance === 'hadir')
// Keputusan boleh diubah selama pendaftaran belum diajukan untuk verifikasi.
const canDecide = computed(
  () => attended.value && (!child.value.registration || ['draft', 'perlu_revisi'].includes(child.value.registration.status)),
)
const trialAveragePct = computed(() => {
  const scores = child.value?.evaluation?.scores
  if (!scores) return null
  const vals = SCORE_LABELS.map(([k]) => Number(scores[k])).filter((n) => !Number.isNaN(n) && n > 0)
  if (!vals.length) return null
  return Math.round((vals.reduce((a, b) => a + b, 0) / (vals.length * 5)) * 100)
})
const trialBadge = computed(() => scoreBadge(trialAveragePct.value))
const scoreBarWidth = (val) => Math.min(100, Math.max(0, ((Number(val) || 0) / 5) * 100)) + '%'

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await api.get(`/parent/children/${route.params.id}`)
    child.value = data.data
  } catch (err) {
    loadError.value = err.response?.status === 404 ? 'Data anak tidak ditemukan.' : errMsg(err, 'Gagal memuat data anak.')
  } finally {
    loading.value = false
  }
}

// ORT-12: perpanjangan langsung menerbitkan invoice (tanpa verifikasi ulang), jadi ortu dibawa ke halaman tagihan.
async function renew() {
  saving.value = true
  renewError.value = ''
  try {
    await api.post(`/parent/children/${child.value.id}/renewal`)
    router.push('/portal/tagihan')
  } catch (err) {
    renewError.value = errMsg(err, 'Gagal mengajukan perpanjangan.')
    confirmingRenewal.value = false
  } finally {
    saving.value = false
  }
}

async function decide(decision) {
  saving.value = true
  actionError.value = ''
  try {
    const { data } = await api.post(`/parent/children/${child.value.id}/decision`, {
      decision,
      reason: decision === 'tidak' ? reason.value || undefined : undefined,
    })
    child.value = data.data
    declining.value = false
    reason.value = ''
    toast.success(decision === 'lanjut' ? 'Keputusan tersimpan! Silakan lengkapi pendaftaran.' : 'Keputusan tersimpan.')
  } catch (err) {
    actionError.value = errMsg(err, 'Gagal menyimpan keputusan.')
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col pb-space-3xl">
    <div class="pt-space-lg">
      <RouterLink to="/portal" class="font-label-lg text-label-lg text-secondary hover:underline">← Kembali ke beranda</RouterLink>
    </div>

    <p v-if="loadError" class="mt-space-md rounded-xl bg-error-container px-space-md py-space-sm font-body-md text-on-error-container">{{ loadError }}</p>
    <div v-else-if="loading" class="mt-space-md h-24 animate-pulse rounded-2xl bg-surface-container"></div>

    <template v-else-if="child">
      <div class="flex flex-wrap items-start justify-between gap-space-sm py-space-lg">
        <div class="flex flex-col gap-space-2xs">
          <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">{{ child.name }}</h1>
          <p class="font-body-md text-body-md text-on-surface-variant">
            {{ child.program?.name }} • {{ child.branch?.name }} • {{ child.education_level?.toUpperCase() }} • {{ child.origin_school }}
          </p>
        </div>
        <span :class="['rounded-full px-3 py-1 font-label-sm text-label-sm font-semibold', toneOf(child.stage)]">{{ child.stage_label }}</span>
      </div>

      <div class="mb-space-md">
        <JourneyStepper :stage="child.stage" />
      </div>

      <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-space-xs">
          <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Hasil trial</h2>
          <span v-if="attended && trialAveragePct !== null" :class="['inline-flex items-center gap-1 rounded-full px-3 py-1 font-label-sm text-label-sm font-semibold', trialBadge.cls]">
            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">{{ trialBadge.icon }}</span>
            <span>{{ trialBadge.label }} ({{ trialAveragePct }}%)</span>
          </span>
        </div>

        <p v-if="!child.evaluation" class="font-body-md text-body-md text-on-surface-variant">
          Trial dijadwalkan <b>{{ formatStamp(child.trial_starts_at) }}</b>. Hasil akan muncul di sini setelah trial dievaluasi pengajar.
        </p>
        <p v-else-if="!attended" class="font-body-md text-body-md text-on-surface-variant">
          Anak tidak hadir saat trial, jadi belum ada hasil. Silakan hubungi kami untuk menjadwalkan ulang.
        </p>
        <template v-else>
          <div class="grid gap-space-xs sm:grid-cols-2">
            <div v-for="[key, label] in SCORE_LABELS" :key="key" class="flex flex-col gap-1.5 rounded-xl bg-surface-container-low px-space-md py-space-sm">
              <div class="flex items-center justify-between">
                <span class="font-label-lg text-label-lg text-on-surface">{{ label }}</span>
                <b class="font-label-lg text-label-lg text-primary">{{ child.evaluation.scores[key] ?? '-' }} / 5</b>
              </div>
              <div class="h-2 w-full overflow-hidden rounded-full bg-surface-container-high">
                <div class="h-full rounded-full bg-primary-container transition-all duration-500" :style="{ width: scoreBarWidth(child.evaluation.scores[key]) }"></div>
              </div>
            </div>
          </div>
          <div v-if="child.evaluation.strengths" class="flex flex-col gap-1">
            <span :class="labelCls">Kelebihan</span>
            <p class="font-body-md text-body-md text-on-surface">{{ child.evaluation.strengths }}</p>
          </div>
          <div v-if="child.evaluation.improvements" class="flex flex-col gap-1">
            <span :class="labelCls">Yang perlu ditingkatkan</span>
            <p class="font-body-md text-body-md text-on-surface">{{ child.evaluation.improvements }}</p>
          </div>
          <div v-if="child.evaluation.recommended_level" class="rounded-xl bg-primary-fixed px-space-md py-space-sm font-body-md text-body-md text-primary">
            Rekomendasi level: <b>{{ child.evaluation.recommended_level }}</b>
          </div>
        </template>
      </section>

      <section v-if="attended" class="mt-space-md flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Penawaran program</h2>
        <p class="font-body-md text-body-md text-on-surface">
          <b>{{ child.program?.name }}</b> di {{ child.branch?.name }} — {{ formatRupiah(child.program?.price) }}
        </p>

        <div v-if="child.decision" class="rounded-xl bg-surface-container-low px-space-md py-space-sm font-body-md text-body-md text-on-surface">
          Keputusan Anda:
          <b>{{ child.decision.decision === 'lanjut' ? 'Melanjutkan program' : child.decision.decision === 'tidak' ? 'Tidak melanjutkan' : 'Masih dipertimbangkan' }}</b>
          <span v-if="child.decision.reason"> — {{ child.decision.reason }}</span>
        </div>

        <template v-if="canDecide">
          <div v-if="!declining" class="flex flex-wrap gap-space-xs">
            <button
              v-if="child.decision?.decision !== 'lanjut'"
              :disabled="saving"
              class="rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 active:scale-95 disabled:opacity-60"
              @click="decide('lanjut')"
            >
              Lanjutkan program
            </button>
            <button
              v-if="child.decision?.decision !== 'tidak'"
              :disabled="saving"
              class="rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface transition-all hover:bg-surface-container-low disabled:opacity-60"
              @click="declining = true"
            >
              Tidak melanjutkan
            </button>
          </div>
          <form v-else class="flex flex-col gap-space-xs" @submit.prevent="decide('tidak')">
            <label :class="labelCls" for="decline-reason">Alasan (opsional)</label>
            <textarea id="decline-reason" v-model="reason" rows="3" maxlength="1000" :class="inputCls"></textarea>
            <div class="flex gap-space-xs">
              <button type="submit" :disabled="saving" class="rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary disabled:opacity-60">Konfirmasi</button>
              <button type="button" class="rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface hover:bg-surface-container-low" @click="declining = false">Batal</button>
            </div>
          </form>
        </template>
        <p v-else-if="child.registration" class="font-body-sm text-body-sm text-on-surface-variant">
          Pendaftaran sudah diajukan, keputusan tidak dapat diubah.
        </p>

        <RouterLink
          v-if="child.decision?.decision === 'lanjut'"
          :to="`/portal/anak/${child.id}/pendaftaran`"
          class="inline-block self-start rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 active:scale-95"
        >
          {{ canDecide ? 'Lengkapi pendaftaran' : 'Lihat status pendaftaran' }}
        </RouterLink>

        <p v-if="actionError" class="rounded-lg bg-error-container px-space-sm py-2 font-body-sm text-on-error-container">{{ actionError }}</p>
      </section>

      <section v-if="child.stage === 'aktif'" class="mt-space-md flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Raport</h2>
        <RouterLink
          :to="`/portal/anak/${child.id}/raport`"
          class="inline-block self-start rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 active:scale-95"
        >
          Lihat raport
        </RouterLink>
      </section>

      <section v-if="child.stage === 'aktif'" class="mt-space-md flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Perpanjangan</h2>
        <p class="font-body-md text-body-md text-on-surface-variant">
          Ingin melanjutkan program periode berikutnya? Invoice perpanjangan terbit langsung setelah Anda mengajukan, tanpa verifikasi ulang.
        </p>
        <button
          v-if="!confirmingRenewal"
          class="inline-block self-start rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface transition-all hover:bg-surface-container-low"
          @click="confirmingRenewal = true"
        >
          Ajukan perpanjangan
        </button>
        <div v-else class="flex flex-wrap items-center gap-space-xs">
          <span class="font-body-md text-body-md text-on-surface">Terbitkan invoice perpanjangan sekarang?</span>
          <button :disabled="saving" class="rounded-xl bg-primary-container px-space-md py-2.5 font-label-lg text-label-lg text-on-primary disabled:opacity-60" @click="renew">Ya, ajukan</button>
          <button class="rounded-xl border border-outline-variant px-space-md py-2.5 font-label-lg text-label-lg text-on-surface hover:bg-surface-container-low" @click="confirmingRenewal = false">Batal</button>
        </div>
        <p v-if="renewError" class="rounded-lg bg-error-container px-space-sm py-2 font-body-sm text-on-error-container">{{ renewError }}</p>
      </section>
    </template>
  </div>
</template>
