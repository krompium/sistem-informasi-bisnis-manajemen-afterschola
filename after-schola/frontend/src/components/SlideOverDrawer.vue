<script setup>
// Clean Slide-Over Drawer for rich multi-section CRUD forms without cramped dialogs.
import { onBeforeUnmount, onMounted } from 'vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
})
const emit = defineEmits(['close'])

function onKey(e) {
  if (e.key === 'Escape' && props.open) emit('close')
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <div v-if="open" class="fixed inset-0 z-50 flex justify-end bg-[#0B2A5B]/45 backdrop-blur-xs" @click.self="emit('close')">
    <aside class="flex h-full w-full max-w-xl flex-col bg-white shadow-2xl animate-fade-in">
      <div class="flex items-start justify-between gap-3 border-b border-surface-container px-space-lg py-space-md">
        <div>
          <span v-if="subtitle" class="font-label-sm text-label-sm font-bold uppercase tracking-widest text-amber-700">{{ subtitle }}</span>
          <h2 class="font-headline-md text-headline-md font-bold text-on-surface">{{ title }}</h2>
        </div>
        <button type="button" aria-label="Tutup panel" class="flex min-h-[40px] min-w-[40px] items-center justify-center rounded-full text-on-surface-variant hover:bg-surface-container-low" @click="emit('close')">
          <span class="material-symbols-outlined">close</span>
        </button>
      </div>
      <div class="flex-1 overflow-y-auto p-space-lg">
        <slot />
      </div>
    </aside>
  </div>
</template>
