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

import StudentLoginView from '@/views/public/StudentLoginView.vue'
import RoomsHolidaysMakeupView from '@/views/management/RoomsHolidaysMakeupView.vue'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Patch 20 — Student Portal PIN & Ruangan/Libur/Make-Up', () => {
  it('StudentLoginView merender form Kode Siswa & PIN 6 angka', () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    const w = mount(StudentLoginView, { global: { plugins: [router] } })
    expect(w.text()).toContain('Masuk Portal Siswa')
    expect(w.text()).toContain('Kode Siswa')
    expect(w.text()).toContain('PIN 6 Angka')
  })

  it('RoomsHolidaysMakeupView menampilkan ruangan lab, hari libur, dan make-up credits', async () => {
    routes['/branch-rooms'] = { data: [{ id: 1, code: 'LAB-1', name: 'Lab Robotik 1', capacity: 12, branch: { name: 'Bandung' } }] }
    routes['/holidays'] = { data: [{ id: 1, date: '2026-12-25', name: 'Hari Raya Natal', branch: null }] }
    routes['/makeup-credits'] = { data: [{ id: 1, status: 'available', expires_at: '2027-01-30', student: { name: 'Bima' }, branch: { name: 'Bandung' } }] }
    routes['/class-groups/options'] = { data: { data: { branches: [{ id: 1, name: 'Bandung' }] } } }
    setActivePinia(createPinia())
    const w = mount(RoomsHolidaysMakeupView)
    await flushPromises()
    expect(w.text()).toContain('Lab Robotik 1')
    await w.findAll('button').find((b) => b.text().includes('Hari Libur')).trigger('click')
    expect(w.text()).toContain('Hari Raya Natal')
    await w.findAll('button').find((b) => b.text().includes('Make-Up')).trigger('click')
    expect(w.text()).toContain('Bima')
  })
})
