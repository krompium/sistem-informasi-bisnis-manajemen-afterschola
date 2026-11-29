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
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import HrDashboardView from '@/views/hr/HrDashboardView.vue'
import HrEmployeesView from '@/views/hr/HrEmployeesView.vue'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Modul HR Slice 1 Views', () => {
  it('HrDashboardView menampilkan headcount, sebaran departemen, dan alert kontrak H-30', async () => {
    routes['/hr/summary'] = {
      data: {
        headcount: { total: 12, aktif: 10, probation: 2, cuti_panjang: 0, nonaktif: 0 },
        by_employment_type: { pkwt: 5, pkwtt: 4, mitra_trainer: 3 },
        by_department: [{ department: 'Akademik', count: 8 }],
        expiring_contracts_count: 1,
        expiring_contracts: [{ id: 1, employee_profile_id: 9, contract_number: 'PKWT/2026/001', end_date: '2026-12-15', days_remaining: 17, employee: { name: 'Rina', employee_code: 'EMP-01', branch: 'Bandung' } }],
        recent_hires: [],
        branches: [{ id: 1, name: 'Bandung' }],
      },
    }
    const pinia = createPinia(); setActivePinia(pinia)
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: HrDashboardView }] })
    router.push('/hr'); await router.isReady()
    const w = mount(HrDashboardView, { global: { plugins: [pinia, router] } })
    await flushPromises()

    expect(w.text()).toContain('Dashboard HR')
    expect(w.text()).toContain('PKWT/2026/001')
    expect(w.text()).toContain('Akademik')
  })

  it('HrEmployeesView menampilkan daftar karyawan dan role hr diarahkan ke /hr', async () => {
    routes['/hr/options'] = { data: { branches: [{ id: 1, name: 'Bandung' }], departments: [], positions: [], available_users: [], managers: [], ptkp_statuses: ['TK/0'] } }
    routes['/hr/employees'] = { data: [{ id: 5, employee_code: 'EMP-BDG-001', employment_type: 'pkwt', employment_status: 'aktif', ptkp_status: 'K/1', join_date: '2026-01-10', user: { name: 'Rina' }, branch: { name: 'Bandung' }, department: { name: 'Akademik' }, job_position: { title: 'Trainer' }, active_contract: { base_salary: 5000000 } }] }
    const pinia = createPinia(); setActivePinia(pinia)
    const auth = useAuthStore()
    auth.user = { name: 'HR', roles: ['hr'], permissions: ['manage employees'] }
    expect(auth.isHr).toBe(true)
    expect(auth.homeRoute).toBe('/hr')

    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: HrEmployeesView }] })
    router.push('/hr/karyawan'); await router.isReady()
    const w = mount(HrEmployeesView, { global: { plugins: [pinia, router] } })
    await flushPromises()
    expect(w.text()).toContain('EMP-BDG-001')
    expect(w.text()).toContain('Rina')
  })
})
