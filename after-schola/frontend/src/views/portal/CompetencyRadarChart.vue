<script setup>
// Pure SVG competency radar chart (zero external chart library) for visual report cards & certificates.
import { computed } from 'vue'

const props = defineProps({
  criteria: { type: Array, default: () => [] },
  size: { type: Number, default: 250 },
})

const cx = computed(() => props.size / 2)
const cy = computed(() => props.size / 2)
const radius = computed(() => props.size * 0.34)
const rings = [0.25, 0.5, 0.75, 1]

const items = computed(() =>
  (props.criteria || []).map((c) => {
    const max = Number(c.max_score) || 10
    const score = c.score !== null && c.score !== undefined ? Number(c.score) : 0
    const ratio = Math.min(1, Math.max(0, max > 0 ? score / max : 0))
    return { name: String(c.name || ''), score, max, ratio, pct: Math.round(ratio * 100) }
  }),
)

const avgPct = computed(() => {
  if (!items.value.length) return 0
  const sum = items.value.reduce((a, i) => a + i.pct, 0)
  return Math.round(sum / items.value.length)
})

function pointAt(index, total, scale) {
  const angle = -Math.PI / 2 + (index * 2 * Math.PI) / total
  return {
    x: Number((cx.value + Math.cos(angle) * radius.value * scale).toFixed(1)),
    y: Number((cy.value + Math.sin(angle) * radius.value * scale).toFixed(1)),
  }
}

function ringPolygon(scale) {
  const n = items.value.length
  return Array.from({ length: n }, (_, i) => pointAt(i, n, scale))
    .map((p) => `${p.x},${p.y}`)
    .join(' ')
}

const dataPolygon = computed(() =>
  items.value
    .map((item, i) => pointAt(i, items.value.length, Math.max(0.08, item.ratio)))
    .map((p) => `${p.x},${p.y}`)
    .join(' '),
)

const axes = computed(() =>
  items.value.map((item, i) => {
    const outer = pointAt(i, items.value.length, 1)
    const dot = pointAt(i, items.value.length, Math.max(0.08, item.ratio))
    const label = pointAt(i, items.value.length, 1.24)
    return { ...item, outer, dot, label }
  }),
)
</script>

<template>
  <div class="flex flex-col items-center justify-center rounded-2xl bg-slate-50/90 p-3">
    <svg v-if="items.length >= 3" :viewBox="`0 0 ${size} ${size}`" :width="size" :height="size" class="max-w-full" role="img" aria-label="Grafik Radar Kompetensi">
      <polygon v-for="r in rings" :key="r" :points="ringPolygon(r)" fill="none" stroke="#CBD5E1" stroke-width="1" />
      <line v-for="(ax, idx) in axes" :key="'l-' + idx" :x1="cx" :y1="cy" :x2="ax.outer.x" :y2="ax.outer.y" stroke="#CBD5E1" stroke-width="1" />
      <polygon :points="dataPolygon" fill="rgba(29, 78, 216, 0.22)" stroke="#1D4ED8" stroke-width="2.5" />
      <circle v-for="(ax, idx) in axes" :key="'d-' + idx" :cx="ax.dot.x" :cy="ax.dot.y" r="4" fill="#0B2A5B" stroke="#ffffff" stroke-width="1.5" />
      <text v-for="(ax, idx) in axes" :key="'t-' + idx" :x="ax.label.x" :y="ax.label.y" text-anchor="middle" dominant-baseline="middle" class="fill-slate-700 text-[9px] font-bold">
        {{ ax.name.length > 14 ? ax.name.slice(0, 13) + '…' : ax.name }}
      </text>
    </svg>
    <div v-else class="flex flex-col items-center gap-1 py-4 text-center">
      <div class="flex h-24 w-24 items-center justify-center rounded-full border-8 border-blue-600 bg-white text-2xl font-extrabold text-[#0B2A5B]">{{ avgPct }}%</div>
      <span class="text-xs font-semibold text-slate-600">Indeks Penguasaan Kompetensi</span>
    </div>
  </div>
</template>
