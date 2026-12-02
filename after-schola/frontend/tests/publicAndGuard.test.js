// Tests for interactive public program finder, 4-step trial registration .ics, and permission-based route guard.
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const routes = {}
vi.mock('@/lib/api', () => ({
  default: {
    get: vi.fn(async (url, cfg) => {
      if (url === '/public/reference-schools') return { data: { data: [{ id: 1, name: 'SDN 035 Soka', education_level: 'sd' }] } }
      if (url === '/public/auth-config') return { data: { data: { turnstile_mode: 'mock', turnstile_site_key: '' } } }
      if (!(url in routes)) throw Object.assign(new Error('not found'), { response: { status: 404 } })
      return { data: typeof routes[url] === 'function' ? routes[url](cfg) : routes[url] }
    }),
    post: vi.fn(async (url, payload) => {
      if (url in routes) return { data: typeof routes[url] === 'function' ? routes[url](payload) : routes[url] }
      return { data: { data: {} } }
    }),
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import PublicProgramsView from '@/views/public/PublicProgramsView.vue'
import PublicProgramDetailView from '@/views/public/PublicProgramDetailView.vue'
import TrialRegistrationView from '@/views/public/TrialRegistrationView.vue'
import ForbiddenView from '@/views/ForbiddenView.vue'
import { resolveAccessRedirect } from '@/router'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  setActivePinia(createPinia())
  for (const k of Object.keys(routes)) delete routes[k]
  globalThis.URL.createObjectURL = vi.fn(() => 'blob:ics')
  globalThis.URL.revokeObjectURL = vi.fn()
  vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})
})

describe('PublicProgramsView (Program Finder)', () => {
  it('menyaring program berdasarkan jenjang, mode, dan bisa direset', async () => {
    routes['/public/programs'] = {
      data: [
        { id: 1, name: 'Coding Kids', jenjang: 'SD', tipe: 'offline', price: 500000, description: 'Scratch', levels: [{ id: 1, name: 'Beginner' }] },
        { id: 2, name: 'Python Teen', jenjang: 'SMP', tipe: 'online', price: 650000, description: 'Python', levels: [{ id: 2, name: 'Basic' }] },
      ],
    }
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: { template: '<div />' } },
        { path: '/login', name: 'login', component: { template: '<div />' } },
        { path: '/program', name: 'public.programs', component: PublicProgramsView },
        { path: '/program/:id', name: 'public.program-detail', component: { template: '<div />' } },
      ],
    })
    router.push('/program'); await router.isReady()
    const w = mount(PublicProgramsView, { global: { plugins: [router] } })
    await flushPromises()

    expect(w.text()).toContain('Coding Kids')
    expect(w.text()).toContain('Python Teen')

    await w.findAll('button').find((b) => b.text().includes('Jenjang SD')).trigger('click')
    expect(w.text()).toContain('Coding Kids')
    expect(w.text()).not.toContain('Python Teen')

    await w.findAll('button').find((b) => b.text() === 'Online').trigger('click')
    expect(w.text()).toContain('Tidak ada program yang cocok')
    await w.findAll('button').find((b) => b.text() === 'Reset Filter').trigger('click')
    expect(w.text()).toContain('Python Teen')
  })
})

describe('PublicProgramDetailView & TrialRegistrationView', () => {
  it('menampilkan jalur level, sisa kursi, dan preselect slot saat daftar trial 4 tahap', async () => {
    routes['/public/programs/1'] = {
      data: { id: 1, name: 'Coding Kids', jenjang: 'SD', tipe: 'offline', price: 500000, levels: [{ id: 10, name: 'Beginner' }, { id: 11, name: 'Explorer' }] },
    }
    routes['/public/trial-slots'] = {
      data: [{ id: 77, starts_at: '2026-12-05T03:00:00Z', remaining: 2, branch: { id: 1, name: 'Bandung' } }],
    }
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: { template: '<div />' } },
        { path: '/login', name: 'login', component: { template: '<div />' } },
        { path: '/program', name: 'public.programs', component: { template: '<div />' } },
        { path: '/program/:id', name: 'public.program-detail', component: PublicProgramDetailView },
        { path: '/daftar-trial', name: 'public.trial-registration', component: TrialRegistrationView },
        { path: '/daftar-program', name: 'public.direct-enrollment', component: { template: '<div />' } },
        { path: '/waitlist', name: 'public.waitlist', component: { template: '<div />' } },
        { path: '/kebijakan-privasi', component: { template: '<div />' } },
        { path: '/syarat-ketentuan', component: { template: '<div />' } },
      ],
    })
    router.push('/program/1'); await router.isReady()
    const dw = mount(PublicProgramDetailView, { global: { plugins: [router] } })
    await flushPromises()
    expect(dw.text()).toContain('Jalur Level Belajar')
    expect(dw.text()).toContain('Sisa 2 kursi')
    expect(dw.text()).toContain('Salin Tautan')
    expect(dw.text()).toContain('Daftar Langsung')

    routes['/public/programs'] = { data: [{ id: 1, name: 'Coding Kids', jenjang: 'SD', price: 500000 }] }
    routes['/public/trial-registrations'] = {
      data: { id: 5, name: 'Raka', parent_email: 'ibu@example.com', trial_slot: { program: 'Coding Kids', branch: 'Bandung', starts_at: '2026-12-05T03:00:00Z' } },
    }
    await router.push('/daftar-trial?program=1&slot=77')
    const tw = mount(TrialRegistrationView, { global: { plugins: [router] } })
    await flushPromises()

    // Preselected slot banner appears on step 1
    expect(tw.text()).toContain('Slot Terpilih')
    expect(tw.text()).toContain('Bandung')

    // Step 1 -> Step 2
    const step1Inputs = tw.findAll('input[type="text"]')
    await step1Inputs[0].setValue('Raka')
    await step1Inputs[1].setValue('SDN 035 Soka')
    await tw.find('form').trigger('submit.prevent')
    await flushPromises()

    // Step 2: slot 77 is preselected -> Step 3
    expect(tw.find('input[type="radio"]:checked').element.value).toBe('77')
    await tw.find('form').trigger('submit.prevent')
    await flushPromises()

    // Step 3: Parent info -> Step 4
    await tw.find('input[type="text"]').setValue('Ibu Raka')
    await tw.find('input[type="email"]').setValue('ibu@example.com')
    await tw.find('input[type="tel"]').setValue('081234567890')
    await tw.find('form').trigger('submit.prevent')
    await flushPromises()

    // Step 4: Consent & submit
    await tw.find('input[type="checkbox"]').setValue(true)
    await tw.find('form').trigger('submit.prevent')
    await flushPromises()
    expect(tw.text()).toContain('Simpan ke Kalender (.ics)')
  })
})

describe('Permission route guard & ForbiddenView', () => {
  it('mengarahkan ke forbidden saat permission tidak terpenuhi dan mengizinkan bila sesuai', () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 't'
    auth.user = { name: 'Keuangan', roles: ['finance'], permissions: ['manage invoices'] }

    expect(resolveAccessRedirect({ path: '/management/invoice', fullPath: '/management/invoice', meta: { perm: 'manage invoices' } }, auth)).toBe(true)
    expect(resolveAccessRedirect({ path: '/management/cabang', fullPath: '/management/cabang', meta: { perm: 'manage branches' } }, auth)).toEqual({ name: 'forbidden', query: { from: '/management/cabang' } })
    expect(resolveAccessRedirect({ path: '/management/sekolah-murid', fullPath: '/management/sekolah-murid', meta: {} }, auth)).toEqual({ name: 'forbidden', query: { from: '/management/sekolah-murid' } })

    const pinia = createPinia(); setActivePinia(pinia)
    const a2 = useAuthStore(); a2.user = { name: 'Keuangan', roles: ['finance'], permissions: [] }
    const r = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: ForbiddenView }] })
    const fw = mount(ForbiddenView, { global: { plugins: [pinia, r] } })
    expect(fw.text()).toContain('Akses tidak tersedia')
  })
})
