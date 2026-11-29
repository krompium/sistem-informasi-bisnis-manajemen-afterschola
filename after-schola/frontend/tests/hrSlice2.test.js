import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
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

import EssPortalView from '@/views/ess/EssPortalView.vue'
import HrLeaveOvertimeView from '@/views/hr/HrLeaveOvertimeView.vue'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Modul HR Slice 2 & ESS Views', () => {
  it('EssPortalView menampilkan info shift, saldo cuti, dan tombol clock-in', async () => {
    routes['/ess/overview'] = {
      data: {
        has_profile: true,
        employee: { id: 1, employee_code: 'EMP-01', position: 'Trainer', branch: { id: 1, name: 'Bandung' }, shift: { name: 'Shift Pagi', start_time: '08:00', end_time: '17:00' } },
        today: '2026-11-28',
        today_attendance: null,
        recent_attendances: [],
        leave_types: [{ id: 1, code: 'ANNUAL', name: 'Cuti Tahunan' }],
        leave_balances: [{ leave_type_id: 1, allocated_days: 12, remaining_days: 10, leave_type: { name: 'Cuti Tahunan' } }],
        leave_requests: [],
        overtime_requests: [],
      },
    }
    setActivePinia(createPinia())
    const w = mount(EssPortalView)
    await flushPromises()
    expect(w.text()).toContain('Portal Karyawan')
    expect(w.text()).toContain('Cuti Tahunan: 10/12 hr')
    expect(w.text()).toContain('Clock-In Sekarang')
  })

  it('HrLeaveOvertimeView menyorot bentrok sesi mengajar trainer pada pengajuan cuti', async () => {
    routes['/hr/leave-types'] = { data: [{ id: 1, code: 'ANNUAL', name: 'Cuti Tahunan', default_annual_quota: 12, is_paid: true }] }
    routes['/hr/leaves'] = {
      data: [{
        id: 7, status: 'pending', days_count: 2, start_date: '2026-12-02', end_date: '2026-12-03', reason: 'Keluarga',
        has_session_conflict: true, conflict_sessions_count: 1,
        conflict_sessions: [{ id: 10, date: '2026-12-03', start_time: '15:00', class_group: 'Coding A' }],
        leave_type: { name: 'Cuti Tahunan' },
        employee: { name: 'Rina', branch: 'Bandung' },
      }],
    }
    routes['/hr/overtimes'] = { data: [] }
    setActivePinia(createPinia())
    const w = mount(HrLeaveOvertimeView)
    await flushPromises()
    expect(w.text()).toContain('Bentrok Jadwal Mengajar (1 sesi)')
    expect(w.text()).toContain('Coding A')
    expect(w.text()).toContain('Setujui')
  })
})
