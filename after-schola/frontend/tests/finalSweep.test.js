import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const getMock = vi.fn()
const postMock = vi.fn()
const putMock = vi.fn()
const confirmMock = vi.fn(async () => true)

vi.mock('@/lib/api', () => ({
  default: {
    get: (...args) => getMock(...args),
    post: (...args) => postMock(...args),
    put: (...args) => putMock(...args),
  },
  STORAGE_TOKEN_KEY: 'as_token',
}))

vi.mock('@/lib/feedback', () => ({
  toast: { success: vi.fn(), error: vi.fn() },
  confirmDialog: (...args) => confirmMock(...args),
}))

import ScheduleView from '@/views/portal/ScheduleView.vue'
import ClassSessionView from '@/views/trainer/ClassSessionView.vue'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  setActivePinia(createPinia())
  getMock.mockReset()
  postMock.mockReset()
  putMock.mockReset()
  confirmMock.mockClear()
})

describe('Final Sweep Micro-Flow & UI Verification', () => {
  it('ScheduleView menampilkan tab filter anak otomatis jika orang tua punya lebih dari 1 anak aktif (MF-48)', async () => {
    getMock.mockResolvedValueOnce({
      data: {
        data: [
          { enrollment_id: 1, student_name: 'Hana', class: { name: 'Coding A', program: 'Coding', level: 'Beg', branch: 'BDG' }, trainers: [], sessions: [] },
          { enrollment_id: 2, student_name: 'Raka', class: { name: 'Robotik B', program: 'Robotik', level: 'Beg', branch: 'BDG' }, trainers: [], sessions: [] },
        ],
        meta: { session_extras: {}, enrollment_students: {} },
      },
    })

    const r = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    const w = mount(ScheduleView, { global: { plugins: [r] } })
    await flushPromises()

    expect(w.text()).toContain('Semua Anak (2)')
    await w.findAll('button').find((b) => b.text() === 'Raka').trigger('click')
    expect(w.text()).toContain('Robotik B')
    expect(w.text()).not.toContain('Coding A')
  })

  it('ClassSessionView menampilkan peringatan Link Online kosong (MF-31) & ringkasan 4-status saat Kunci Sesi (MF-39)', async () => {
    const auth = useAuthStore()
    auth.user = { id: 5, name: 'Trainer A', roles: ['trainer'], permissions: [] }

    getMock.mockImplementation(async (url) => {
      if (url === '/class-sessions/10') return { data: { data: { id: 10, date: '2026-12-03', start_time: '09:00', end_time: '10:30', meeting_no: 1, mode: 'online', meeting_url: null, is_locked: false, class_group: { name: 'Coding Online' }, trainer: { id: 5 } } } }
      if (url === '/class-sessions/10/student-attendances') return { data: { data: [{ student_id: 1, name: 'Hana', is_present: true, note: '' }, { student_id: 2, name: 'Raka', is_present: false, note: '' }] } }
      if (url === '/class-sessions/10/absence-notices') return { data: { data: [] } }
      if (url === '/class-sessions/10/student-attendance-statuses') return { data: { data: { 1: { attendance_status: 'hadir' }, 2: { attendance_status: 'sakit' } } } }
      if (url === '/class-sessions/10/trainer-attendance') return { data: { data: null } }
      return { data: { data: [] } }
    })
    putMock.mockResolvedValue({ data: { data: [] } })
    postMock.mockResolvedValue({ data: { data: { id: 10, is_locked: true, class_group: { name: 'Coding Online' } } } })

    const r = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/trainer/sesi-kelas', component: { template: '<div />' } },
        { path: '/trainer/sesi-kelas/:id', component: ClassSessionView },
      ],
    })
    r.push('/trainer/sesi-kelas/10')
    await r.isReady()

    const w = mount(ClassSessionView, { global: { plugins: [r] } })
    await flushPromises()

    expect(w.text()).toContain('Link Kelas Online Belum Diisi!')

    const lockBtn = w.findAll('button').find((b) => b.text() === 'Kunci')
    await lockBtn.trigger('click')
    await flushPromises()

    expect(confirmMock).toHaveBeenCalled()
    expect(confirmMock.mock.calls[0][0]).toContain('Hadir: 1, Izin: 0, Sakit: 1, Alpha: 0')
  })
})
