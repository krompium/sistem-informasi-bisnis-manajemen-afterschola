<script setup>
// Cloudflare Turnstile anti-bot widget:
// - Never silently emits a mock token when /public/auth-config fails.
// - Tokens are single-use: parent form must call reset() after any failed submit.
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import api from '@/lib/api'

const emit = defineEmits(['update:modelValue'])
const container = ref(null)
const mode = ref('loading') // 'loading' | 'live' | 'mock' | 'error'
const siteKey = ref('')
const loadError = ref('')
let widgetId = null

const MOCK_TOKEN = 'mock-turnstile-ok'

function loadTurnstileScript() {
  return new Promise((resolve, reject) => {
    if (typeof window === 'undefined') return reject(new Error('no-window'))
    if (window.turnstile) return resolve(window.turnstile)
    const existing = document.querySelector('script[data-turnstile-sdk]')
    if (existing) {
      existing.addEventListener('load', () => resolve(window.turnstile), { once: true })
      existing.addEventListener('error', reject, { once: true })
      return
    }
    const s = document.createElement('script')
    s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
    s.async = true
    s.defer = true
    s.setAttribute('data-turnstile-sdk', '1')
    s.onload = () => resolve(window.turnstile)
    s.onerror = reject
    document.head.appendChild(s)
  })
}

async function initTurnstile() {
  mode.value = 'loading'
  loadError.value = ''
  let config
  try {
    const { data } = await api.get('/public/auth-config')
    config = data.data || {}
  } catch {
    mode.value = 'error'
    loadError.value = 'Gagal menghubungi server untuk verifikasi anti-bot. Pastikan API aktif lalu muat ulang.'
    emit('update:modelValue', '')
    return
  }

  const serverMode = config.turnstile_mode || 'mock'
  siteKey.value = (config.turnstile_site_key || '').trim()

  if (serverMode !== 'live' || !siteKey.value) {
    mode.value = 'mock'
    emit('update:modelValue', MOCK_TOKEN)
    return
  }

  mode.value = 'live'
  emit('update:modelValue', '')
  await nextTick()
  try {
    const ts = await loadTurnstileScript()
    if (!container.value) return
    widgetId = ts.render(container.value, {
      sitekey: siteKey.value,
      callback: (tok) => emit('update:modelValue', tok),
      'expired-callback': () => emit('update:modelValue', ''),
      'error-callback': () => emit('update:modelValue', ''),
    })
  } catch {
    loadError.value = 'Verifikasi anti-bot gagal dimuat. Periksa koneksi internet lalu muat ulang halaman.'
  }
}

onMounted(initTurnstile)

function reset() {
  if (mode.value !== 'live') return
  emit('update:modelValue', '')
  if (widgetId !== null && typeof window !== 'undefined' && window.turnstile?.reset) {
    try { window.turnstile.reset(widgetId) } catch { /* ignore */ }
  }
}

defineExpose({ reset })

onBeforeUnmount(() => {
  if (widgetId !== null && typeof window !== 'undefined' && window.turnstile?.remove) {
    try { window.turnstile.remove(widgetId) } catch { /* ignore */ }
  }
})
</script>

<template>
  <div v-if="mode === 'live' && siteKey">
    <div ref="container" class="my-1"></div>
    <p v-if="loadError" class="text-xs text-red-600">{{ loadError }}</p>
  </div>
  <div v-else-if="mode === 'error'" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-900">
    <span>{{ loadError }}</span>
    <button type="button" class="rounded-full bg-white px-3 py-1 font-semibold text-amber-900 ring-1 ring-amber-300 hover:bg-amber-100" @click="initTurnstile">
      Coba Lagi
    </button>
  </div>
  <div v-else-if="mode === 'loading'" class="text-[11px] text-slate-400">
    Memuat verifikasi keamanan…
  </div>
  <div v-else class="inline-flex items-center gap-1.5 text-[11px] font-medium text-slate-400">
    <span class="material-symbols-outlined text-[15px] text-emerald-500" aria-hidden="true">verified_user</span>
    <span>Dilindungi sistem anti-spam After Schola</span>
  </div>
</template>
