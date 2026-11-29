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

import PublicCareersView from '@/views/public/PublicCareersView.vue'
import HrPerformanceView from '@/views/hr/HrPerformanceView.vue'
import HrRecruitmentView from '@/views/hr/HrRecruitmentView.vue'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Modul HR Slice 4 — KPI Performance & ATS Rekrutmen', () => {
  it('PublicCareersView menampilkan lowongan terbuka dan form lamaran', async () => {
    routes['/public/careers'] = {
      data: [{
        id: 1, slug: 'trainer-coding-bdg', title: 'Trainer Coding Kids', employment_type: 'pkwt', work_mode: 'onsite',
        salary_min: 5000000, salary_max: 7000000, description: 'Mengajar Scratch', requirements: 'S1', branch: { name: 'Cabang Bandung' },
      }],
    }
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: { template: '<div />' } },
        { path: '/program', component: { template: '<div />' } },
        { path: '/login', component: { template: '<div />' } },
        { path: '/karir', name: 'public.careers', component: PublicCareersView },
        { path: '/karir/:slug', name: 'public.career-detail', component: PublicCareersView },
      ],
    })
    router.push('/karir/trainer-coding-bdg'); await router.isReady()
    const w = mount(PublicCareersView, { global: { plugins: [router] } })
    await flushPromises()
    expect(w.text()).toContain('Trainer Coding Kids')
    expect(w.text()).toContain('Lamar Posisi Ini')
  })

  it('HrPerformanceView & HrRecruitmentView merender penilaian KPI dan tombol 1-Klik Hire', async () => {
    routes['/hr/reviews'] = { data: [{ id: 1, period_label: '2026-Q4', final_score: 88, rating: 'exceeds', status: 'draft', employee: { name: 'Rina' }, branch: { name: 'Bandung' }, metrics: { trainer_sessions: 10, staff_punctuality_pct: 95 } }] }
    routes['/hr/kpi-templates'] = { data: [] }
    routes['/hr/employees?per_page=100'] = { data: [] }
    routes['/hr/options'] = { data: { branches: [{ id: 1, name: 'Bandung' }], departments: [], positions: [] } }
    setActivePinia(createPinia())
    const pw = mount(HrPerformanceView)
    await flushPromises()
    expect(pw.text()).toContain('KPI & Penilaian Kinerja')
    expect(pw.text()).toContain('Rina')

    routes['/hr/jobs'] = { data: [{ id: 1, title: 'Trainer Coding', status: 'published', branch: { name: 'Bandung' }, applications_count: 1 }] }
    routes['/hr/applications'] = { data: [{ id: 5, applicant_name: 'Nadia Putri', email: 'nadia@x.id', phone: '0812', experience_years: 2, stage: 'interview', has_resume: true, job: { title: 'Trainer Coding' }, branch: { name: 'Bandung' } }] }
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    const rw = mount(HrRecruitmentView, { global: { plugins: [router] } })
    await flushPromises()
    expect(rw.text()).toContain('Nadia Putri')
    expect(rw.text()).toContain('1-Klik Hire')
  })
})
