<script setup>
// Cross-browser reliable YYYY-MM period selector (Indonesian month names + year dropdown + quick pills).
import { computed } from 'vue'
import { MONTH_NAMES_ID } from '@/lib/masterOptions'

const props = defineProps({
  modelValue: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  showQuick: { type: Boolean, default: true },
})

const emit = defineEmits(['update:modelValue'])

const now = new Date()
const currentYear = now.getFullYear()
const currentMonth = String(now.getMonth() + 1).padStart(2, '0')

const parsed = computed(() => {
  const m = /^(\d{4})-(0[1-9]|1[0-2])$/.exec(String(props.modelValue || '').trim())
  return m ? { year: Number(m[1]), month: m[2] } : { year: currentYear, month: currentMonth }
})

const years = computed(() => {
  const base = [currentYear - 2, currentYear - 1, currentYear, currentYear + 1, currentYear + 2]
  if (!base.includes(parsed.value.year)) base.push(parsed.value.year)
  return base.sort((a, b) => a - b)
})

function updateMonth(nextMonth) {
  emit('update:modelValue', parsed.value.year + '-' + nextMonth)
}

function updateYear(nextYear) {
  emit('update:modelValue', Number(nextYear) + '-' + parsed.value.month)
}

function setPreset(offsetMonths) {
  const d = new Date(now.getFullYear(), now.getMonth() + offsetMonths, 1)
  emit('update:modelValue', d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0'))
}
</script>

<template>
  <div class="flex flex-col gap-1.5">
    <div class="grid grid-cols-5 gap-1.5">
      <select
        :value="parsed.month"
        :disabled="disabled"
        aria-label="Bulan periode"
        class="col-span-3 min-h-[42px] rounded-xl border border-outline-variant bg-white px-3 py-1.5 text-sm text-on-surface disabled:bg-slate-50"
        @change="updateMonth($event.target.value)"
      >
        <option v-for="m in MONTH_NAMES_ID" :key="m.value" :value="m.value">{{ m.label }}</option>
      </select>
      <select
        :value="parsed.year"
        :disabled="disabled"
        aria-label="Tahun periode"
        class="col-span-2 min-h-[42px] rounded-xl border border-outline-variant bg-white px-3 py-1.5 text-sm text-on-surface disabled:bg-slate-50"
        @change="updateYear($event.target.value)"
      >
        <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
      </select>
    </div>
    <div v-if="showQuick && !disabled" class="flex flex-wrap items-center gap-1.5 text-[11px]">
      <button type="button" class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700" @click="setPreset(0)">Bulan Ini</button>
      <button type="button" class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700" @click="setPreset(-1)">Bulan Lalu</button>
      <span class="ml-auto font-mono text-[10px] text-slate-400">{{ parsed.year }}-{{ parsed.month }}</span>
    </div>
  </div>
</template>
