<script setup>
// Standardized phone/WhatsApp input with country dial code selector (defaults to Indonesia +62).
import { ref, watch } from 'vue'
import { COUNTRY_CODES, formatPhoneValue, parsePhoneValue } from '@/lib/masterOptions'

const props = defineProps({
  modelValue: { type: String, default: '' },
  id: { type: String, default: undefined },
  placeholder: { type: String, default: '812-3456-7890' },
  required: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  autocomplete: { type: String, default: 'tel-national' },
})

const emit = defineEmits(['update:modelValue'])

const dialCode = ref('+62')
const localNumber = ref('')

watch(
  () => props.modelValue,
  (val) => {
    const parsed = parsePhoneValue(val)
    if (val) {
      dialCode.value = parsed.dialCode
      localNumber.value = parsed.localNumber
    } else if (!localNumber.value) {
      localNumber.value = ''
    }
  },
  { immediate: true },
)

function emitCombined(nextDial, nextLocal) {
  const formatted = formatPhoneValue(nextDial, nextLocal)
  const parsed = parsePhoneValue(formatted)
  if (formatted) {
    dialCode.value = parsed.dialCode
    localNumber.value = parsed.localNumber
  } else {
    localNumber.value = ''
  }
  emit('update:modelValue', formatted)
}

function onDialChange(e) {
  dialCode.value = e.target.value
  emitCombined(dialCode.value, localNumber.value)
}

function onLocalInput(e) {
  emitCombined(dialCode.value, e.target.value)
}
</script>

<template>
  <div class="flex w-full overflow-hidden rounded-xl border border-slate-300 bg-white shadow-xs focus-within:border-blue-600 focus-within:ring-2 focus-within:ring-blue-100">
    <select
      :value="dialCode"
      :disabled="disabled"
      aria-label="Kode negara telepon"
      class="min-h-[44px] max-w-[110px] shrink-0 border-r border-slate-200 bg-slate-50 px-2.5 text-xs font-bold text-slate-700 focus:outline-none disabled:opacity-60"
      @change="onDialChange"
    >
      <option v-for="c in COUNTRY_CODES" :key="c.code" :value="c.code">
        {{ c.iso }} {{ c.code }}
      </option>
    </select>
    <input
      :id="id"
      :value="localNumber"
      type="tel"
      inputmode="tel"
      :required="required"
      :disabled="disabled"
      :autocomplete="autocomplete"
      :placeholder="placeholder"
      class="min-h-[44px] min-w-0 flex-1 bg-transparent px-3.5 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none disabled:bg-slate-50 disabled:text-slate-500"
      @input="onLocalInput"
    />
  </div>
</template>
