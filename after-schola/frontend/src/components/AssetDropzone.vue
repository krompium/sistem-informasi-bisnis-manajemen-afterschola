<script setup>
// Reusable file upload dropzone with instant image preview or PDF badge (anti-basic form pattern).
import { onBeforeUnmount, ref, watch } from 'vue'

const props = defineProps({
  label: { type: String, required: true },
  hint: { type: String, default: 'JPG, PNG, atau WebP (maks. 5 MB)' },
  accept: { type: String, default: 'image/png,image/jpeg,image/webp' },
  existingUrl: { type: String, default: '' },
  isPdf: { type: Boolean, default: false },
})
const emit = defineEmits(['select'])

const previewUrl = ref(props.existingUrl || '')
const selectedName = ref('')
let objectUrl = ''

watch(
  () => props.existingUrl,
  (val) => {
    if (!selectedName.value) previewUrl.value = val || ''
  },
)

function onChange(event) {
  const file = event.target.files?.[0] || null
  if (objectUrl) {
    URL.revokeObjectURL(objectUrl)
    objectUrl = ''
  }
  if (!file) {
    selectedName.value = ''
    previewUrl.value = props.existingUrl || ''
    emit('select', null)
    return
  }
  selectedName.value = file.name
  if (!props.isPdf && file.type?.startsWith('image/') && typeof URL?.createObjectURL === 'function') {
    objectUrl = URL.createObjectURL(file)
    previewUrl.value = objectUrl
  }
  emit('select', file)
}

onBeforeUnmount(() => {
  if (objectUrl) URL.revokeObjectURL(objectUrl)
})
</script>

<template>
  <label class="flex cursor-pointer flex-col gap-2 rounded-2xl border-2 border-dashed border-outline-variant/80 bg-[#FAF8F4] p-4 transition-colors hover:border-primary">
    <span class="font-label-md text-label-md font-bold text-on-surface">{{ label }}</span>
    <div v-if="!isPdf && previewUrl" class="flex items-center gap-3">
      <img :src="previewUrl" :alt="label" class="h-16 w-24 rounded-xl border border-surface-container bg-white object-cover" />
      <div class="text-xs text-on-surface-variant">
        <b class="block text-primary">{{ selectedName || 'Aset saat ini aktif' }}</b>
        <span>Ketuk untuk mengganti gambar</span>
      </div>
    </div>
    <div v-else class="flex items-center gap-2.5 text-xs text-on-surface-variant">
      <span class="material-symbols-outlined text-[22px] text-primary" aria-hidden="true">{{ isPdf ? 'picture_as_pdf' : 'add_photo_alternate' }}</span>
      <div>
        <b class="block text-on-surface">{{ selectedName || (existingUrl ? 'Berkas terpasang (ketuk untuk ganti)' : 'Pilih berkas dari perangkat Anda') }}</b>
        <span>{{ hint }}</span>
      </div>
    </div>
    <input type="file" :accept="accept" class="sr-only" @change="onChange" />
  </label>
</template>
