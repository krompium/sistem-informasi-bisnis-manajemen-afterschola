<script setup>
// Standardized student class/grade selector filtered dynamically by education level (SD/SMP/SMA).
import { computed } from 'vue'
import { GRADES_BY_LEVEL } from '@/lib/masterOptions'

const props = defineProps({
  modelValue: { type: String, default: '' },
  educationLevel: { type: String, default: '' }, // sd | smp | sma | ''
  id: { type: String, default: undefined },
  required: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue'])

const normalizedLevel = computed(() => {
  const raw = String(props.educationLevel || '').trim().toLowerCase()
  if (raw.includes('sd')) return 'sd'
  if (raw.includes('smp')) return 'smp'
  if (raw.includes('sma') || raw.includes('smk')) return 'sma'
  return ''
})

const flatOptions = computed(() =>
  normalizedLevel.value
    ? GRADES_BY_LEVEL[normalizedLevel.value]
    : [...GRADES_BY_LEVEL.sd, ...GRADES_BY_LEVEL.smp, ...GRADES_BY_LEVEL.sma],
)

const hasLegacyValue = computed(() =>
  Boolean(props.modelValue && !flatOptions.value.includes(props.modelValue)),
)
</script>

<template>
  <select
    :id="id"
    :value="modelValue"
    :required="required"
    :disabled="disabled"
    class="min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-xs focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:bg-slate-50"
    @change="emit('update:modelValue', $event.target.value)"
  >
    <option value="">Pilih kelas…</option>
    <option v-if="hasLegacyValue" :value="modelValue">{{ modelValue }}</option>

    <template v-if="normalizedLevel">
      <option v-for="g in flatOptions" :key="g" :value="g">{{ g }}</option>
    </template>
    <template v-else>
      <optgroup label="SD (Kelas 1–6)">
        <option v-for="g in GRADES_BY_LEVEL.sd" :key="g" :value="g">{{ g }}</option>
      </optgroup>
      <optgroup label="SMP (Kelas 7–9)">
        <option v-for="g in GRADES_BY_LEVEL.smp" :key="g" :value="g">{{ g }}</option>
      </optgroup>
      <optgroup label="SMA / SMK (Kelas 10–12)">
        <option v-for="g in GRADES_BY_LEVEL.sma" :key="g" :value="g">{{ g }}</option>
      </optgroup>
    </template>
  </select>
</template>
