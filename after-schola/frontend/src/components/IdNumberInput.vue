<script setup>
// Masked NIK (16-digit) & NPWP (16-digit Coretax / 15-digit legacy) input with 1-click "Samakan dengan NIK".
import { computed } from 'vue'
import { digitsOnly, formatNikDisplay, formatNpwpDisplay } from '@/lib/masterOptions'

const props = defineProps({
  modelValue: { type: String, default: '' },
  kind: { type: String, default: 'nik' }, // 'nik' | 'npwp'
  syncNikValue: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue'])

const cleanDigits = computed(() => digitsOnly(props.modelValue).slice(0, 16))
const displayValue = computed(() =>
  props.kind === 'npwp' ? formatNpwpDisplay(cleanDigits.value) : formatNikDisplay(cleanDigits.value),
)
const isValidLength = computed(() =>
  props.kind === 'npwp'
    ? [15, 16].includes(cleanDigits.value.length)
    : cleanDigits.value.length === 16,
)
const canSyncFromNik = computed(() =>
  props.kind === 'npwp' && !props.disabled && digitsOnly(props.syncNikValue).length === 16,
)

function onInput(e) {
  const digits = digitsOnly(e.target.value).slice(0, 16)
  emit('update:modelValue', digits)
}

function syncWithNik() {
  const nik = digitsOnly(props.syncNikValue).slice(0, 16)
  if (nik.length === 16) {
    emit('update:modelValue', nik)
  }
}
</script>

<template>
  <div class="flex flex-col gap-1">
    <div class="relative flex items-center">
      <input
        :value="displayValue"
        type="text"
        inputmode="numeric"
        :disabled="disabled"
        :placeholder="kind === 'npwp' ? '16 digit (Coretax) atau 15 digit lama' : '16 digit NIK KTP'"
        class="min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-1.5 pr-16 font-mono text-sm text-on-surface disabled:bg-slate-50"
        @input="onInput"
      />
      <span
        v-if="cleanDigits.length > 0"
        class="pointer-events-none absolute right-2.5 rounded-full px-2 py-0.5 text-[10px] font-bold"
        :class="isValidLength ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
      >
        {{ cleanDigits.length }}/16
      </span>
    </div>
    <button
      v-if="canSyncFromNik"
      type="button"
      class="self-start text-[11px] font-bold text-blue-700 hover:underline"
      @click="syncWithNik"
    >
      Samakan dengan NIK (Coretax 16 digit)
    </button>
  </div>
</template>
