// Tests for Parent Learning Journal & Attendance Streak (ORT-14) and Profile/Password self-service (ORT-15).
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
    put: vi.fn(async (url, body) => ({ data: { data: { id: 1, email: 'ortu@test.id', roles: ['parent'], permissions: [], ...body } } })),
    post: vi.fn(async () => ({ data: { data: {} } })),
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import api from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import ChildDetailView from '@/views/portal/ChildDetailView.vue'
import ProfileView from '@/views/ProfileView.vue'

beforeEach(() => {
  for (const k of Object.keys(getRoutes)) delete getRoutes[k]
  api.get.mockClear()
  api.put.mockClear()
})

describe('ChildDetailView learning journal (ORT-14)', () => {
  it('menampilkan streak kehadiran, persentase hadir, catatan progres, dan riwayat hadir', async () => {
    getRoutes['/parent/children/7'] = {
      data: { id: 7, name: 'Hana', stage: 'aktif', stage_label: 'Aktif', education_level: 'sd', origin_school: 'SDN 1', branch: { name: 'Bandung' }, program: { name: 'Coding Kids', price: 500000 }, trial_starts_at: null, evaluation: null, decision: null, registration: null },
    }
    getRoutes['/parent/children/7/learning-journal'] = {
      data: {
        summary: { total_sessions: 4, present_count: 3, absent_count: 1, attendance_rate: 75, current_streak: 2, best_streak: 2 },
        attendances: [{ id: 1, date: '2026-11-26', meeting_no: 4, class_group: 'Coding Kids A', is_present: true, note: null }],
        progress_notes: [{ id: 10, date: '2026-11-26', meeting_no: 4, class_group: 'Coding Kids A', trainer: 'Kak Budi', note: 'Sangat fokus saat proyek Scratch.' }],
      },
    }

    const pinia = createPinia(); setActivePinia(pinia)
    const auth = useAuthStore(); auth.user = { name: 'Ortu', roles: ['parent'], permissions: [] }; auth.token = 't'
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/portal/anak/:id', component: ChildDetailView },
        { path: '/:p(.*)*', component: { template: '<div />' } },
      ],
    })
    router.push('/portal/anak/7'); await router.isReady()
    const w = mount(ChildDetailView, { global: { plugins: [pinia, router] } })
    await flushPromises()

    expect(w.text()).toContain('Jurnal Belajar & Kehadiran')
    expect(w.text()).toContain('2 sesi beruntun!')
    expect(w.text()).toContain('75%')
    expect(w.text()).toContain('Sangat fokus saat proyek Scratch.')

    await w.findAll('button').find((b) => b.text().includes('Riwayat Hadir')).trigger('click')
    expect(w.text()).toContain('Pertemuan 4')
    expect(w.text()).toContain('Hadir')
  })
})

describe('ProfileView (ORT-15)', () => {
  it('memperbarui profil ke PUT /me/profile dan mengganti password ke PUT /me/password', async () => {
    const pinia = createPinia(); setActivePinia(pinia)
    const auth = useAuthStore()
    auth.user = { id: 1, name: 'Ibu Hana', email: 'ortu@test.id', phone: '0811', roles: ['parent'], permissions: [] }
    auth.token = 't'

    const w = mount(ProfileView, { global: { plugins: [pinia] } })
    const inputs = w.findAll('input')
    await inputs[1].setValue('Ibu Hana Wijaya')
    await inputs[2].setValue('08123456789')
    await w.findAll('form')[0].trigger('submit')
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/me/profile', { name: 'Ibu Hana Wijaya', phone: '+628123456789' })
    expect(auth.user.name).toBe('Ibu Hana Wijaya')

    await inputs[3].setValue('password')
    await inputs[4].setValue('password-baru-99')
    await inputs[5].setValue('password-baru-99')
    await w.findAll('form')[1].trigger('submit')
    await flushPromises()
    expect(api.put).toHaveBeenCalledWith('/me/password', {
      current_password: 'password',
      password: 'password-baru-99',
      password_confirmation: 'password-baru-99',
    })
  })
})
