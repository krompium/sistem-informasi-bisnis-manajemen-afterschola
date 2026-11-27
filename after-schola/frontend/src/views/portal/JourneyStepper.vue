<script setup>
// Visual 5-step milestone tracker for child learning journey (Trial -> Evaluasi -> Daftar -> Bayar -> Aktif).
import { computed } from 'vue'
import { JOURNEY_STEPS, journeyStepOf } from './portalCommon'

const props = defineProps({
  stage: { type: String, required: true },
})

const currentStep = computed(() => journeyStepOf(props.stage))
const isPaused = computed(() => ['tidak_lanjut', 'tidak_hadir'].includes(props.stage))
const needsAttention = computed(() => ['perlu_revisi', 'menunggu_bayar', 'menunggu_keputusan'].includes(props.stage))
const progressPct = computed(() => Math.min(100, Math.max(0, (currentStep.value / (JOURNEY_STEPS.length - 1)) * 100)) + '%')
</script>

<template>
  <div class="w-full rounded-xl bg-surface-container-low/80 px-space-sm py-space-sm">
    <div class="relative flex items-start justify-between">
      <div class="absolute left-4 right-4 top-3.5 h-1 rounded-full bg-surface-container-high" aria-hidden="true">
        <div
          class="h-full rounded-full transition-all duration-500"
          :class="isPaused ? 'bg-outline' : 'bg-primary-container'"
          :style="{ width: progressPct }"
        ></div>
      </div>

      <div v-for="(step, idx) in JOURNEY_STEPS" :key="step.key" class="relative z-10 flex w-1/5 flex-col items-center text-center">
        <div
          class="flex h-7 w-7 items-center justify-center rounded-full border-2 text-[14px] transition-all"
          :class="
            idx < currentStep
              ? 'border-emerald-500 bg-emerald-500 text-white'
              : idx === currentStep
                ? isPaused
                  ? 'border-outline bg-surface-container text-on-surface-variant'
                  : needsAttention
                    ? 'border-amber-500 bg-amber-100 text-amber-800 ring-4 ring-amber-200/70'
                    : 'border-primary-container bg-primary-container text-on-primary ring-4 ring-primary-fixed'
                : 'border-outline-variant bg-white text-outline'
          "
        >
          <span class="material-symbols-outlined text-[15px]" aria-hidden="true">
            {{ idx < currentStep ? 'check' : step.icon }}
          </span>
        </div>
        <span
          class="mt-1.5 text-[11px] font-semibold leading-tight"
          :class="idx <= currentStep ? 'text-on-surface' : 'text-outline'"
        >
          {{ step.label }}
        </span>
      </div>
    </div>
  </div>
</template>
