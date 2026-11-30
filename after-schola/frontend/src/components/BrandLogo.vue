<script setup>
// Logo resmi After Schola (emblem emas-navy). `tile` = emblem di kotak putih untuk latar gelap (navy) agar bagian biru tetap terlihat.
import logoMark from '@/assets/brand/logo-mark.png'
import logoFull from '@/assets/brand/logo-full.png'

defineProps({
  variant: { type: String, default: 'mark' }, // 'mark' (emblem saja) | 'full' (emblem + tulisan AfterSchola)
  size: { type: String, default: 'h-9' }, // kelas tinggi Tailwind
  tile: { type: Boolean, default: false },
})
</script>

<template>
  <span v-if="tile" class="inline-flex shrink-0 items-center justify-center rounded-lg bg-white p-1 shadow-sm" :class="size">
    <img :src="variant === 'full' ? logoFull : logoMark" alt="After Schola" class="h-full w-auto object-contain" />
  </span>
  <img v-else :src="variant === 'full' ? logoFull : logoMark" alt="After Schola" class="w-auto shrink-0 object-contain" :class="size" />
</template>
