<script setup>
// Cloudflare Turnstile anti-bot widget: silent mock badge locally, live widget auto-loaded when TURNSTILE_MODE=live.
// Tokens are single-use: the parent form must call reset() (via a template ref) after any failed submit.
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import api from '@/lib/api'

const emit = defineEmits(['update:modelValue'])
const container = ref(null)
const mode = ref('mock')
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
      existing.addEventListener('load', () => resolve(window.turnstile))
      existing.addEventListener('error', reject)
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

onMounted(async () => {
  let config
  try {
    const { data } = await api.get('/public/auth-config')
    config = data.data || {}
  } catch {
    // Config unreachable: fall back to the mock badge (backend in mock mode accepts it; live mode will reject and say so).
    emit('update:modelValue', MOCK_TOKEN)
    return
  }

  mode.value = config.turnstile_mode || 'mock'
  siteKey.value = config.turnstile_site_key || ''
  if (mode.value !== 'live' || !siteKey.value) {
    emit('update:modelValue', MOCK_TOKEN)
    return
  }

  // Live: the container only exists after Vue re-renders for mode === 'live'.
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
})

/** Get a fresh token after a submit attempt (Turnstile tokens can only be verified once). */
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
  <div v-else class="inline-flex items-center gap-1.5 text-[11px] font-medium text-slate-400">
    <span class="material-symbols-outlined text-[15px] text-emerald-500" aria-hidden="true">verified_user</span>
    <span>Dilindungi sistem anti-spam After Schola</span>
  </div>
</template>
