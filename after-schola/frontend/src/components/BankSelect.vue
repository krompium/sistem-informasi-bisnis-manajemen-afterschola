<script setup>
// Master Bank Indonesia selector with custom bank fallback.
import { computed, ref, watch } from 'vue'
import { INDONESIAN_BANKS } from '@/lib/masterOptions'

const props = defineProps({
  modelValue: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue'])

const OTHER_SENTINEL = '__OTHER__'
const customMode = ref(false)
const customName = ref('')

const selectedOption = computed(() => {
  const val = String(props.modelValue || '').trim()
  if (!val) return customMode.value ? OTHER_SENTINEL : ''
  if (INDONESIAN_BANKS.includes(val)) return val
  return OTHER_SENTINEL
})

watch(
  () => props.modelValue,
  (val) => {
    const clean = String(val || '').trim()
    if (clean && !INDONESIAN_BANKS.includes(clean)) {
      customMode.value = true
      customName.value = clean
    } else if (INDONESIAN_BANKS.includes(clean)) {
      customMode.value = false
      customName.value = ''
    }
  },
  { immediate: true },
)

function onSelectChange(e) {
  const val = e.target.value
  if (val === OTHER_SENTINEL) {
    customMode.value = true
    emit('update:modelValue', customName.value.trim())
  } else {
    customMode.value = false
    customName.value = ''
    emit('update:modelValue', val)
  }
}

function onCustomInput(e) {
  customName.value = e.target.value
  emit('update:modelValue', customName.value)
}
</script>

<template>
  <div class="flex flex-col gap-1.5">
    <select
      :value="selectedOption"
      :disabled="disabled"
      aria-label="Pilih Bank Indonesia"
      class="min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-1.5 text-sm text-on-surface disabled:bg-slate-50"
      @change="onSelectChange"
    >
      <option value="">Pilih Bank…</option>
      <option v-for="bank in INDONESIAN_BANKS" :key="bank" :value="bank">{{ bank }}</option>
      <option :value="OTHER_SENTINEL">Bank Lainnya (Ketik Manual)</option>
    </select>
    <input
      v-if="customMode"
      :value="customName"
      type="text"
      maxlength="60"
      :disabled="disabled"
      placeholder="Ketik nama bank lainnya..."
      class="min-h-[40px] w-full rounded-xl border border-outline-variant bg-white px-3 py-1.5 text-sm text-on-surface"
      @input="onCustomInput"
    />
  </div>
</template>
