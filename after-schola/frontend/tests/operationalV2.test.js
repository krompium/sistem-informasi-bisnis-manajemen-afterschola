// Tests for operational v2 features: KPI trends & alerts (MGT-64), recurring sessions (MGT-34), and class transfer (MGT-32).
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const getRoutes = {}
vi.mock('@/lib/api', () => ({
  default: {
    get: vi.fn(async (url) => {
      if (!(url in getRoutes)) throw Object.assign(new Error('not found'), { response: { status: 404 } })
      return { data: getRoutes[url] }
    }),
    post: vi.fn(async () => ({ data: { data: [{ id: 1 }, { id: 2 }, { id: 3 }] } })),
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import api from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import BusinessDashboardView from '@/views/BusinessDashboardView.vue'
import SchedulesView from '@/views/management/SchedulesView.vue'
import PlacementView from '@/views/management/PlacementView.vue'

beforeEach(() => {
  for (const k of Object.keys(getRoutes)) delete getRoutes[k]
  api.get.mockClear()
  api.post.mockClear()
})

describe('BusinessDashboardView trends & alerts (MGT-64)', () => {
  it('menampilkan grafik tren bulanan dan sinyal peringatan dini', async () => {
    getRoutes['/dashboard/kpi'] = { data: { period: { from: '2026-11-01', to: '2026-11-27' }, branch_id: null, branches: [], students_active: { value: 12 }, income: { value: 3000000 }, retention: { value: 80, numerator: 4, denominator: 5 }, occupancy: { value: 85, numerator: 17, denominator: 20 } } }
    getRoutes['/dashboard/funnel'] = { data: { stages: [{ key: 'calon', label: 'Calon baru', count: 10 }] } }
    getRoutes['/dashboard/panel'] = { data: { sessions_today: 2, students_present_today: 8, registrations_waiting: 0, payments_waiting: 0, invoices_overdue: 0 } }
    getRoutes['/dashboard/trends'] = { data: { months: 6, series: [{ month: '2026-11', label: 'Nov 2026', income: 3000000, new_leads: 10, new_enrollments: 5, active_students: 12 }] } }
    getRoutes['/dashboard/alerts'] = { data: { missing_checkins_today: 1, near_full_classes: [{ id: 1, name: 'Coding BDG', branch: 'Bandung', enrolled_count: 9, capacity: 10, occupancy_pct: 90 }], churn_risk_students: [{ student_id: 5, student_name: 'Hana', class_group_name: 'Coding BDG', consecutive_absences: 2 }] } }

    const pinia = createPinia(); setActivePinia(pinia)
    const auth = useAuthStore(); auth.user = { name: 'Pimpinan', roles: ['management'], permissions: ['view dashboard'] }
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: BusinessDashboardView }] })
    router.push('/management'); await router.isReady()

    const w = mount(BusinessDashboardView, { global: { plugins: [pinia, router] } })
    await flushPromises()

    expect(w.text()).toContain('Tren 6 Bulan Terakhir')
    expect(w.text()).toContain('Nov 2026')
    expect(w.text()).toContain('Sinyal Peringatan Dini')
    expect(w.text()).toContain('Coding BDG')
    expect(w.text()).toContain('Hana')
    expect(w.text()).toContain('2x absen')
  })
})

describe('SchedulesView recurring modal (MGT-34 [v2])', () => {
  it('membuka modal Buat Berulang dan mengirim ke POST /class-sessions/recurring', async () => {
    getRoutes['/class-sessions'] = { data: [] }
    getRoutes['/class-groups'] = { data: [{ id: 1, name: 'Coding BDG', branch: { id: 1, name: 'Bandung' }, assignments: [{ trainer: { id: 7, name: 'Kak Budi' } }] }] }
    getRoutes['/class-groups/options'] = { data: { trainers: [{ id: 7, name: 'Kak Budi', branch_ids: [1] }] } }

    const pinia = createPinia(); setActivePinia(pinia)
    const auth = useAuthStore(); auth.user = { name: 'Koord', roles: ['management'], permissions: ['manage schedule'] }
    const w = mount(SchedulesView, { global: { plugins: [pinia] } })
    await flushPromises()

    await w.findAll('button').find((b) => b.text().includes('Buat Berulang')).trigger('click')
    expect(w.text()).toContain('Buat Sesi Berulang')

    const modal = w.findAll('form')[0]
    const selects = modal.findAll('select')
    await selects[0].setValue('1')
    await selects[2].setValue('7')
    await modal.trigger('submit')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/class-sessions/recurring', expect.objectContaining({ class_group_id: 1, trainer_id: 7, count: 4, interval_days: 7 }))
  })
})

describe('PlacementView transfer tab (MGT-32 [v2])', () => {
  it('membuka tab Siswa Aktif & Pindah Kelas lalu memanggil POST /enrollments/{id}/transfer', async () => {
    getRoutes['/placement-candidates'] = { data: [] }
    getRoutes['/class-groups/options'] = { data: { branches: [], programs: [] } }
    getRoutes['/enrollments'] = { data: [{ id: 12, student: { id: 5, name: 'Hana' }, class_group: { id: 1, name: 'Coding A' } }] }
    getRoutes['/class-groups'] = {
      data: [
        { id: 1, name: 'Coding A', branch: { id: 1, name: 'Bandung' }, program: { id: 1, name: 'Coding' }, level: { id: 1, name: 'Beginner' }, enrolled_count: 3, capacity: 10 },
        { id: 2, name: 'Coding B', branch: { id: 1, name: 'Bandung' }, program: { id: 1, name: 'Coding' }, level: { id: 2, name: 'Intermediate' }, enrolled_count: 2, capacity: 10 },
      ],
    }

    const pinia = createPinia(); setActivePinia(pinia)
    const w = mount(PlacementView, { global: { plugins: [pinia] } })
    await flushPromises()

    await w.findAll('button').find((b) => b.text().includes('Siswa Aktif')).trigger('click')
    await flushPromises()
    expect(w.text()).toContain('Hana')

    await w.findAll('button').find((b) => b.text().includes('Pindah / Naik Level')).trigger('click')
    expect(w.text()).toContain('Coding B')

    await w.find('input[name="transfer-class"]').setValue(true)
    await w.find('textarea').setValue('Naik ke level Intermediate')
    await w.find('form').trigger('submit')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/enrollments/12/transfer', { target_class_group_id: 2, reason: 'Naik ke level Intermediate' })
  })
})
