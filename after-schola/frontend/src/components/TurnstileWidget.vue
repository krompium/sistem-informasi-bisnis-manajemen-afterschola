<script setup>
// Cloudflare Turnstile anti-bot widget: silent mock badge locally, live widget auto-loaded when TURNSTILE_MODE=live.
import { onBeforeUnmount, onMounted, ref } from 'vue'
import api from '@/lib/api'

const emit = defineEmits(['update:modelValue'])
const container = ref(null)
const mode = ref('mock')
const siteKey = ref('')
let widgetId = null

function loadTurnstileScript() {
  return new Promise((resolve, reject) => {
    if (typeof window === 'undefined') return reject(new Error('no-window'))
    if (window.turnstile) return resolve(window.turnstile)
    const existing = document.querySelector('script[data-turnstile-sdk]')
    if (existing) {
      existing.addEventListener('load', () => resolve(window.turnstile))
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
  try {
    const { data } = await api.get('/public/auth-config')
    mode.value = data.data?.turnstile_mode || 'mock'
    siteKey.value = data.data?.turnstile_site_key || ''
    if (mode.value === 'live' && siteKey.value && container.value) {
      const ts = await loadTurnstileScript()
      widgetId = ts.render(container.value, {
        sitekey: siteKey.value,
        callback: (tok) => emit('update:modelValue', tok),
        'expired-callback': () => emit('update:modelValue', ''),
      })
    } else {
      emit('update:modelValue', 'mock-turnstile-ok')
    }
  } catch {
    mode.value = 'mock'
    emit('update:modelValue', 'mock-turnstile-ok')
  }
})

onBeforeUnmount(() => {
  if (widgetId !== null && typeof window !== 'undefined' && window.turnstile?.remove) {
    try { window.turnstile.remove(widgetId) } catch { /* ignore */ }
  }
})
</script>

<template>
  <div v-if="mode === 'live' && siteKey" ref="container" class="my-1"></div>
  <div v-else class="inline-flex items-center gap-1.5 text-[11px] font-medium text-slate-400">
    <span class="material-symbols-outlined text-[15px] text-emerald-500" aria-hidden="true">verified_user</span>
    <span>Dilindungi sistem anti-spam After Schola</span>
  </div>
</template>
