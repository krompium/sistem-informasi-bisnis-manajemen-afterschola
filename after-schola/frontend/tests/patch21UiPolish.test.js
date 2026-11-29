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
    delete: vi.fn(async () => ({ data: {} })),
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import api from '@/lib/api'
import IncomeReportView from '@/views/management/IncomeReportView.vue'
import ProgramManagementView from '@/views/management/ProgramManagementView.vue'
import ClassGroupsView from '@/views/management/ClassGroupsView.vue'
import LandingPage from '@/views/public/LandingPage.vue'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
  api.post.mockClear()
})

describe('Patch 21 — Final UI/UX Polish Pra-Merge', () => {
  it('IncomeReportView menampilkan Pemasukan Kotor, Refund, dan Net Income', async () => {
    routes['/finance/income'] = {
      data: {
        period: { from: '2026-11-01', to: '2026-11-30' },
        total: 1000000, count: 2, refunds_total: 250000, net_income: 750000,
        by_branch: [{ branch_id: 1, branch_name: 'Bandung', count: 2, total: 1000000 }],
        by_program: [{ program_id: 1, program_name: 'Coding', count: 2, total: 1000000 }],
        rows: [],
        options: { branches: [], programs: [] },
      },
    }
    setActivePinia(createPinia())
    const w = mount(IncomeReportView)
    await flushPromises()
    expect(w.text()).toContain('Total Refund / Credit Note')
    expect(w.text()).toContain('Pemasukan Bersih (Net Income)')
    expect(w.text()).toContain('750.000')
  })

  it('ProgramManagementView menampilkan kuota sesi dan ClassGroupsView dapat menyelesaikan enrollment siswa', async () => {
    routes['/programs'] = { data: [{ id: 1, name: 'Coding Pro', jenjang: 'SMP', tipe: 'online', price: 600000, sessions_quota: 12, is_active: true }] }
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }, { path: '/management/program/:id', name: 'management.programs.detail', component: { template: '<div />' } }] })
    const pinia = createPinia(); setActivePinia(pinia)
    const pw = mount(ProgramManagementView, { global: { plugins: [pinia, router] } })
    await flushPromises()
    expect(pw.text()).toContain('12 sesi/paket')

    routes['/class-groups'] = { data: [{ id: 3, name: 'Coding A', capacity: 10, enrolled_count: 1, is_active: true, program: { id: 1, name: 'Coding' }, level: { id: 1, name: 'Basic' }, branch: { id: 1, name: 'Bandung' }, assignments: [] }] }
    routes['/class-groups/options'] = { data: { branches: [{ id: 1, name: 'Bandung' }], programs: [], trainers: [] } }
    routes['/enrollments'] = { data: [{ id: 44, start_date: '2026-10-01', student: { id: 9, name: 'Hana' } }] }
    const auth = useAuthStore()
    auth.user = { name: 'Koord', roles: ['management'], permissions: ['manage classes', 'assign trainers'] }
    const cw = mount(ClassGroupsView, { global: { plugins: [pinia, router] } })
    await flushPromises()
    await cw.findAll('button').find((b) => b.text().includes('Siswa')).trigger('click')
    await flushPromises()
    expect(cw.text()).toContain('Hana')
    await cw.findAll('button').find((b) => b.text().includes('Selesaikan / Luluskan')).trigger('click')
    await cw.find('form').trigger('submit')
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/enrollments/44/complete', { reason: undefined })
  })

  it('LandingPage menu hamburger mobile menampilkan Karya Siswa, Untuk Sekolah, Blog, dan Portal Siswa', async () => {
    routes['/public/portal-summary'] = { data: { stats: {}, programs: [], branches: [], careers: [] } }
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }, { path: '/program', name: 'public.programs', component: { template: '<div />' } }, { path: '/program/:id', name: 'public.program-detail', component: { template: '<div />' } }, { path: '/daftar-trial', name: 'public.trial-registration', component: { template: '<div />' } }] })
    router.push('/'); await router.isReady()
    const w = mount(LandingPage, { global: { plugins: [router] } })
    await flushPromises()
    await w.find('button[aria-label="Buka navigasi"]').trigger('click')
    expect(w.text()).toContain('Karya Siswa')
    expect(w.text()).toContain('Untuk Sekolah (B2B)')
    expect(w.text()).toContain('Blog Edukasi')
    expect(w.text()).toContain('Portal Siswa (PIN)')
  })
})
