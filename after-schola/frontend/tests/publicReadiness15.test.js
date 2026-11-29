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

import PrivacyPolicyView from '@/views/public/PrivacyPolicyView.vue'
import LeadsView from '@/views/management/LeadsView.vue'
import ScheduleView from '@/views/portal/ScheduleView.vue'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Patch 15 — Legal UU PDP, Waitlist Tab & Kelas Online/Izin Ortu', () => {
  it('PrivacyPolicyView merender kepatuhan UU PDP No. 27 Tahun 2022', () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    const w = mount(PrivacyPolicyView, { global: { plugins: [router] } })
    expect(w.text()).toContain('UU PDP')
    expect(w.text()).toContain('Perlindungan Data Anak')
  })

  it('LeadsView menampilkan tab Waitlist dengan tombol Follow-up WA', async () => {
    routes['/leads'] = { data: [] }
    routes['/trial-slots/options'] = { data: { branches: [], programs: [] } }
    routes['/trial-waitlists'] = { data: [{ id: 1, child_name: 'Raka', education_level: 'sd', parent_name: 'Ibu Raka', parent_phone: '081234', status: 'waiting', program: { name: 'Coding' }, branch: { name: 'Bandung' } }] }
    setActivePinia(createPinia())
    const w = mount(LeadsView)
    await flushPromises()
    await w.findAll('button').find((b) => b.text().includes('Waitlist')).trigger('click')
    await flushPromises()
    expect(w.text()).toContain('Raka')
    expect(w.text()).toContain('Follow-up WA')
  })

  it('ScheduleView menampilkan tombol Gabung Kelas Online dan Izin Tidak Hadir', async () => {
    routes['/parent/schedule'] = {
      data: [{
        enrollment_id: 1, student_name: 'Hana', class: { name: 'Coding Online', program: 'Coding', level: 'Dasar', branch: 'Bandung' }, trainers: [],
        sessions: [{ id: 55, date: '2026-12-05', start_time: '15:00', end_time: '16:30', meeting_no: 1, mode: 'online', trainer: 'Kak Budi' }],
      }],
      meta: { session_extras: { '55:9': { student_id: 9, meeting_url: 'https://meet.google.com/abc', absence_notice: null } } },
    }
    const pinia = createPinia(); setActivePinia(pinia)
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: ScheduleView }] })
    router.push('/portal/jadwal'); await router.isReady()
    const w = mount(ScheduleView, { global: { plugins: [pinia, router] } })
    await flushPromises()
    expect(w.text()).toContain('Gabung Kelas Online')
    expect(w.text()).toContain('Izin Tidak Hadir')
  })
})
