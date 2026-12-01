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

import PortalDashboardView from '@/views/portal/PortalDashboardView.vue'
import ClassSessionsView from '@/views/trainer/ClassSessionsView.vue'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Warm Academy Parent Dashboard & Trainer Teaching Companion UX', () => {
  it('PortalDashboardView merender hero personal, kartu anak dengan progres sesi, panel PIN, dan menyembunyikan form sampai diklik', async () => {
    routes['/parent/children'] = {
      data: [{
        id: 10,
        name: 'Hana Wijaya',
        education_level: 'sd',
        stage: 'aktif',
        stage_label: 'Aktif belajar',
        next_action: null,
        program: { id: 1, name: 'Coding & Game Dev' },
        branch: { id: 1, name: 'Cabang Bandung' },
      }],
    }
    routes['/notifications'] = { unread_count: 2 }
    routes['/parent/learning-extras'] = {
      data: {
        students: [{ id: 1, name: 'Hana Wijaya', student_code: 'AS-STD-0001', pin_enabled: true }],
        quotas: [{ enrollment_id: 5, student_name: 'Hana Wijaya', program_name: 'Coding & Game Dev', sessions_used: 7, sessions_quota: 8, sessions_remaining: 1, needs_renewal: true }],
        makeup_credits: [{ id: 1, status: 'available' }],
      },
    }

    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    auth.user = { name: 'Ibu Dewi', roles: ['parent'], permissions: [] }

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
    })
    router.push('/portal')
    await router.isReady()

    const w = mount(PortalDashboardView, { global: { plugins: [pinia, router] } })
    await flushPromises()

    expect(w.text()).toContain('Halo, Ibu Dewi')
    expect(w.text()).toContain('Hana Wijaya')
    expect(w.text()).toContain('7/8 sesi')
    expect(w.text()).toContain('AS-STD-0001')
    expect(w.find('#child-name').exists()).toBe(false)

    routes['/public/programs'] = { data: [{ id: 1, name: 'Coding & Game Dev' }] }
    await w.findAll('button').find((b) => b.text().includes('Tambah anak untuk trial')).trigger('click')
    await flushPromises()
    expect(w.find('#child-name').exists()).toBe(true)
  })

  it('ClassSessionsView (Trainer) merender hero Teaching Companion, estimasi honor, spotlight sesi, dan pintasan cepat', async () => {
    routes['/class-sessions'] = {
      data: [{
        id: 77,
        date: '2026-12-01',
        start_time: '15:00',
        end_time: '16:30',
        meeting_no: 4,
        mode: 'onsite',
        is_locked: false,
        is_substitute: false,
        meeting_url: 'https://meet.google.com/demo',
        branch_room: { id: 1, name: 'Lab Coding 1' },
        class_group: { id: 3, name: 'Coding Kids A' },
      }],
    }
    routes['/ess/overview'] = {
      data: {
        has_profile: true,
        teaching_summary: { total_sessions: 12, estimated_honor: 1500000 },
      },
    }
    routes['/lms/submissions'] = {
      data: [{ id: 1, status: 'submitted' }, { id: 2, status: 'reviewed' }],
    }

    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    auth.user = { name: 'Kak Budi', roles: ['trainer'], permissions: [] }

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
    })
    router.push('/trainer/sesi-kelas')
    await router.isReady()

    const w = mount(ClassSessionsView, { global: { plugins: [pinia, router] } })
    await flushPromises()

    expect(w.text()).toContain('Kak Budi')
    expect(w.text()).toContain('Coding Kids A')
    expect(w.text()).toContain('Lab Coding 1')
    expect(w.text()).toContain('12 Sesi')
    expect(w.text()).toContain('Mulai Sesi & Absen')
    expect(w.text()).toContain('Tugas LMS')
  })
})
