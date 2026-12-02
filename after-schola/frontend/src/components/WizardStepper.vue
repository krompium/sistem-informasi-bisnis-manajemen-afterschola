<script setup>
// Mobile-first multi-step progress indicator with clickable completed steps.
import { computed } from 'vue'

const props = defineProps({
  steps: { type: Array, required: true }, // [{ number, title, subtitle? }]
  currentStep: { type: Number, required: true },
})

const emit = defineEmits(['go'])

const progressPct = computed(() => {
  if (!props.steps.length) return 0
  return Math.round((props.currentStep / props.steps.length) * 100)
})

const currentMeta = computed(() => props.steps.find((s) => s.number === props.currentStep) || props.steps[0])

function handleClick(stepNum) {
  if (stepNum < props.currentStep) {
    emit('go', stepNum)
  }
}
</script>

<template>
  <nav aria-label="Tahapan pendaftaran" class="w-full">
    <!-- Mobile compact bar -->
    <div class="flex flex-col gap-2 sm:hidden">
      <div class="flex items-center justify-between text-xs font-bold text-[#0B2A5B]">
        <span>Tahap {{ currentStep }} dari {{ steps.length }}: {{ currentMeta?.title }}</span>
        <span class="text-blue-700">{{ progressPct }}%</span>
      </div>
      <div class="h-2 w-full overflow-hidden rounded-full bg-slate-200">
        <div
          class="h-full rounded-full bg-gradient-to-r from-[#0B2A5B] to-[#1D4ED8] transition-all duration-300"
          :style="{ width: progressPct + '%' }"
        ></div>
      </div>
    </div>

    <!-- Desktop horizontal stepper -->
    <ol class="hidden grid-cols-4 gap-2 sm:grid">
      <li v-for="step in steps" :key="step.number">
        <button
          type="button"
          :disabled="step.number > currentStep"
          class="flex w-full items-center gap-2.5 rounded-2xl border px-3 py-2.5 text-left transition-all disabled:cursor-default"
          :class="
            step.number === currentStep
              ? 'border-[#1D4ED8] bg-blue-50/80 shadow-xs'
              : step.number < currentStep
                ? 'cursor-pointer border-emerald-200 bg-emerald-50/60 hover:bg-emerald-50'
                : 'border-slate-200 bg-white opacity-60'
          "
          @click="handleClick(step.number)"
        >
          <span
            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-extrabold"
            :class="
              step.number === currentStep
                ? 'bg-[#1D4ED8] text-white'
                : step.number < currentStep
                  ? 'bg-emerald-600 text-white'
                  : 'bg-slate-200 text-slate-600'
            "
          >
            <span v-if="step.number < currentStep" class="material-symbols-outlined text-[16px]" aria-hidden="true">check</span>
            <span v-else>{{ step.number }}</span>
          </span>
          <span class="min-w-0 flex-1">
            <span class="block truncate text-xs font-extrabold text-[#0B2A5B]">{{ step.title }}</span>
            <span v-if="step.subtitle" class="block truncate text-[10px] font-medium text-slate-500">{{ step.subtitle }}</span>
          </span>
        </button>
      </li>
    </ol>
  </nav>
</template>
