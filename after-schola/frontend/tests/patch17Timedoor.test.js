import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const routes = {}
vi.mock('@/lib/api', () => ({
  default: {
    get: vi.fn(async (url) => {
      if (!(url in routes)) throw Object.assign(new Error('not found'), { response: { status: 404 } })
      return { data: routes[url] }
    }),
    post: vi.fn(async () => ({ data: { data: {} } })),
    put: vi.fn(async () => ({ data: { data: {} } })),
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import PublicPortfolioView from '@/views/public/PublicPortfolioView.vue'
import PublicBranchDetailView from '@/views/public/PublicBranchDetailView.vue'
import LmsMaterialsView from '@/views/portal/LmsMaterialsView.vue'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Patch 17 — Timedoor Ecosystem (Portfolio, Cabang SEO & LMS)', () => {
  it('PublicPortfolioView menampilkan galeri karya siswa yang aman privasi', async () => {
    routes['/public/portfolios'] = { data: [{ id: 1, student_display_name: 'Hana W.', project_title: 'Space Catcher', portfolio_category: 'game', program_name: 'Coding Kids', branch_name: 'Bandung', summary: 'Game Scratch' }] }
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    const w = mount(PublicPortfolioView, { global: { plugins: [router] } })
    await flushPromises()
    expect(w.text()).toContain('Space Catcher')
    expect(w.text()).toContain('Hana W.')
  })

  it('PublicBranchDetailView & LmsMaterialsView merender jadwal cabang dan modul belajar', async () => {
    routes['/public/branches/BDG'] = { data: { id: 1, code: 'BDG', name: 'Cabang Bandung', address: 'Jl. Cisaranten', upcoming_trial_slots: [{ id: 1, starts_at: '2026-12-05T03:00:00Z', remaining: 5, program: { id: 1, name: 'Coding', price: 500000 } }], careers: [], portfolios: [] } }
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/cabang/:code', component: PublicBranchDetailView }, { path: '/:p(.*)*', component: { template: '<div />' } }, { path: '/daftar-trial', name: 'public.trial-registration', component: { template: '<div />' } }, { path: '/waitlist', name: 'public.waitlist', component: { template: '<div />' } }] })
    router.push('/cabang/BDG'); await router.isReady()
    const bw = mount(PublicBranchDetailView, { global: { plugins: [router] } })
    await flushPromises()
    expect(bw.text()).toContain('Cabang Bandung')
    expect(bw.text()).toContain('Sisa 5 kursi')

    routes['/parent/lms'] = { data: [{ enrollment_id: 1, student_id: 2, student_name: 'Hana', class_name: 'Coding A', program_name: 'Coding', level_name: 'Beginner', branch_name: 'Bandung', modules: [{ id: 9, sort_order: 1, title: 'Animasi Roket', tools_used: 'Scratch', assignment_prompt: 'Buat animasi', submission: null }] }] }
    setActivePinia(createPinia())
    const lw = mount(LmsMaterialsView)
    await flushPromises()
    expect(lw.text()).toContain('Animasi Roket')
    expect(lw.text()).toContain('Kumpulkan Tugas')
  })
})
