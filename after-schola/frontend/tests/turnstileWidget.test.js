import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createMemoryHistory } from 'vue-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const routes = {}
const posts = []
let postImpl = null
vi.mock('@/lib/api', () => ({
  default: {
    get: vi.fn(async (url) => {
      if (!(url in routes)) throw Object.assign(new Error('not found'), { response: { status: 404 } })
      return { data: routes[url] }
    }),
    post: vi.fn(async (url, body) => {
      posts.push({ url, body })
      if (postImpl) return postImpl(url, body)
      return { data: { data: {} } }
    }),
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import TurnstileWidget from '@/components/TurnstileWidget.vue'
import PublicWaitlistView from '@/views/public/PublicWaitlistView.vue'
import PublicCareersView from '@/views/public/PublicCareersView.vue'

const LIVE = { data: { turnstile_mode: 'live', turnstile_site_key: '0x4AAAAAAA-test-site-key' } }

function stubTurnstile() {
  const api = { render: vi.fn(() => 'w1'), reset: vi.fn(), remove: vi.fn() }
  window.turnstile = api
  return api
}

function router() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/:p(.*)*', component: { template: '<div />' } },
      { path: '/karir/:slug', name: 'public.career-detail', component: { template: '<div />' } },
    ],
  })
}

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
  posts.length = 0
  postImpl = null
})
afterEach(() => {
  delete window.turnstile
})

describe('TurnstileWidget', () => {
  it('mode mock: menampilkan badge dan mengirim token mock', async () => {
    routes['/public/auth-config'] = { data: { turnstile_mode: 'mock', turnstile_site_key: '' } }
    const w = mount(TurnstileWidget)
    await flushPromises()
    expect(w.text()).toContain('Dilindungi sistem anti-spam')
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['mock-turnstile-ok'])
  })

  it('mode live: merender widget Cloudflare ke kotaknya dan meneruskan token asli', async () => {
    routes['/public/auth-config'] = LIVE
    const ts = stubTurnstile()
    const w = mount(TurnstileWidget)
    await flushPromises()

    expect(ts.render).toHaveBeenCalledTimes(1)
    const [el, opts] = ts.render.mock.calls[0]
    expect(el).toBeInstanceOf(HTMLElement)
    expect(opts.sitekey).toBe('0x4AAAAAAA-test-site-key')
    expect(w.emitted('update:modelValue').flat()).not.toContain('mock-turnstile-ok')

    opts.callback('token-asli')
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['token-asli'])
  })

  it('reset(): meminta token baru dan mengosongkan token lama', async () => {
    routes['/public/auth-config'] = LIVE
    const ts = stubTurnstile()
    const w = mount(TurnstileWidget)
    await flushPromises()
    ts.render.mock.calls[0][1].callback('token-asli')

    w.vm.reset()
    expect(ts.reset).toHaveBeenCalledWith('w1')
    expect(w.emitted('update:modelValue').at(-1)).toEqual([''])
  })
})

describe('Form publik mengirim token Turnstile', () => {
  it('Waitlist mengirim cf_turnstile_response dan me-reset widget saat gagal', async () => {
    routes['/public/auth-config'] = LIVE
    routes['/public/portal-summary'] = { data: { programs: [{ id: 1, name: 'Coding Kids' }], branches: [] } }
    const ts = stubTurnstile()
    const r = router(); r.push('/waitlist'); await r.isReady()
    const w = mount(PublicWaitlistView, { global: { plugins: [r] } })
    await flushPromises()
    ts.render.mock.calls[0][1].callback('token-waitlist')

    postImpl = async () => { throw Object.assign(new Error('422'), { response: { status: 422, data: { message: 'Email tidak valid.' } } }) }
    await w.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(posts[0].url).toBe('/public/trial-waitlists')
    expect(posts[0].body.cf_turnstile_response).toBe('token-waitlist')
    expect(ts.reset).toHaveBeenCalledWith('w1')
  })

  it('Lamaran karir mengirim cf_turnstile_response di FormData', async () => {
    routes['/public/auth-config'] = LIVE
    routes['/public/careers'] = { data: [{ slug: 'trainer-bdg', title: 'Trainer Coding', employment_type: 'pkwt', work_mode: 'onsite', branch: { name: 'Bandung' } }] }
    const ts = stubTurnstile()
    const r = router(); r.push('/karir/trainer-bdg'); await r.isReady()
    const w = mount(PublicCareersView, { global: { plugins: [r] } })
    await flushPromises()

    expect(ts.render).toHaveBeenCalledTimes(1)
    ts.render.mock.calls[0][1].callback('token-karir')

    const file = new File(['%PDF-1.4'], 'cv.pdf', { type: 'application/pdf' })
    const fileInput = w.find('input[type="file"]')
    Object.defineProperty(fileInput.element, 'files', { value: [file] })
    await fileInput.trigger('change')
    await w.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(posts[0].url).toBe('/public/careers/trainer-bdg/apply')
    expect(posts[0].body.get('cf_turnstile_response')).toBe('token-karir')
  })
})
