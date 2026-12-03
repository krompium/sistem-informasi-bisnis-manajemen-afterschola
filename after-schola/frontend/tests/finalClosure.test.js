import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const getMock = vi.fn()
const postMock = vi.fn()
const confirmMock = vi.fn(async () => false)

vi.mock('@/lib/api', () => ({
  default: {
    get: (...args) => getMock(...args),
    post: (...args) => postMock(...args),
    delete: vi.fn(),
  },
  STORAGE_TOKEN_KEY: 'as_token',
}))

vi.mock('@/lib/feedback', () => ({
  toast: { success: vi.fn(), error: vi.fn() },
  confirmDialog: (...args) => confirmMock(...args),
}))

import EssPortalView from '@/views/ess/EssPortalView.vue'
import HrPayrollView from '@/views/hr/HrPayrollView.vue'
import PortalDashboardView from '@/views/portal/PortalDashboardView.vue'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  setActivePinia(createPinia())
  getMock.mockReset()
  postMock.mockReset()
  confirmMock.mockClear()
})

describe('Final Closure UI Verification', () => {
  it('EssPortalView menampilkan pengingat Lupa Clock-Out bila absensi kemarin belum clock-out (MF-59)', async () => {
    getMock.mockResolvedValueOnce({
      data: {
        data: {
          has_profile: true,
          today: '2026-12-03',
          employee: { employee_code: 'EMP-01', position: 'Trainer', employment_type: 'pkwt', branch: { name: 'Bandung' }, shift: null },
          today_attendance: null,
          recent_attendances: [{ id: 1, date: '2026-12-02', clock_in_at: '08:15', clock_out_at: null, work_mode: 'onsite', status: 'hadir' }],
          leave_types: [], leave_balances: [], leave_requests: [], overtime_requests: [], reimbursements: [], payslips: [], performance_reviews: [],
        },
      },
    })

    const w = mount(EssPortalView)
    await flushPromises()
    expect(w.text()).toContain('Pengingat Lupa Clock-Out')
  })

  it('PortalDashboardView menampilkan info gerbang PIN meski anak pertama masih belum lunas (DEF-03)', async () => {
    const auth = useAuthStore()
    auth.user = { id: 1, name: 'Ibu Baru', roles: ['parent'] }

    getMock.mockImplementation(async (url) => {
      if (url === '/parent/children') return { data: { data: [{ id: 1, name: 'Budi', stage: 'menunggu_bayar', stage_label: 'Menunggu pembayaran', next_action: 'bayar', program: { name: 'Coding SD' }, branch: { name: 'Bandung' } }] } }
      if (url === '/notifications') return { data: { unread_count: 0 } }
      if (url === '/parent/learning-extras') return { data: { data: { students: [], quotas: [], makeup_credits: [] } } }
      return { data: { data: [] } }
    })

    const r = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    const w = mount(PortalDashboardView, { global: { plugins: [r] } })
    await flushPromises()

    expect(w.text()).toContain('Info Portal Siswa:')
    expect(w.text()).toContain('LUNAS')
  })

  it('HrPayrollView memunculkan konfirmasi jika X-Missing-Bank-Count > 0 saat klik CSV Bank (MF-58)', async () => {
    const auth = useAuthStore()
    auth.user = { id: 2, name: 'HR', roles: ['hr'], permissions: ['manage payroll'] }

    getMock.mockImplementation(async (url) => {
      if (url === '/hr/payrolls') return { data: { data: [{ id: 5, period_month: '2026-12', status: 'draft', total_employees: 2, total_gross: 5000000, total_pph21: 0, total_net: 5000000 }] } }
      if (url === '/hr/salary-structures') return { data: { data: [] } }
      if (url === '/hr/payrolls/5/export/bank-csv') return { data: new Blob(['csv']), headers: { 'x-missing-bank-count': '2' } }
      return { data: { data: [] } }
    })

    const r = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    const w = mount(HrPayrollView, { global: { plugins: [r] } })
    await flushPromises()

    await w.findAll('button').find((b) => b.text() === 'CSV Bank').trigger('click')
    await flushPromises()
    expect(confirmMock).toHaveBeenCalled()
    expect(confirmMock.mock.calls[0][0]).toContain('Ada 2 karyawan')
  })
})
