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

import HrPayrollView from '@/views/hr/HrPayrollView.vue'
import EssPortalView from '@/views/ess/EssPortalView.vue'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Modul HR Slice 3 — Payroll & ESS Payslip', () => {
  it('HrPayrollView menampilkan periode payroll, ringkasan PPh 21, dan tombol generate', async () => {
    routes['/hr/payrolls'] = {
      data: [{ id: 1, period_month: '2026-11', status: 'finalized', total_employees: 5, total_gross: 45000000, total_pph21: 1200000, total_net: 41000000, branch: { name: 'Bandung' } }],
    }
    routes['/hr/salary-structures'] = { data: [] }
    const pinia = createPinia(); setActivePinia(pinia)
    const auth = useAuthStore()
    auth.user = { name: 'HR', roles: ['hr'], permissions: ['manage payroll'] }
    const w = mount(HrPayrollView, { global: { plugins: [pinia] } })
    await flushPromises()

    expect(w.text()).toContain('Payroll, PPh 21 TER & BPJS')
    expect(w.text()).toContain('Periode 2026-11')
    expect(w.text()).toContain('Hitung & Buat Draft Payroll')
  })

  it('EssPortalView menampilkan tab Slip Gaji dengan tombol Unduh PDF', async () => {
    routes['/ess/overview'] = {
      data: {
        has_profile: true,
        employee: { id: 1, employee_code: 'EMP-01', position: 'Trainer', branch: { id: 1, name: 'Bandung' }, shift: null },
        today: '2026-11-29',
        today_attendance: null,
        recent_attendances: [],
        leave_types: [],
        leave_balances: [],
        leave_requests: [],
        overtime_requests: [],
        reimbursements: [],
        payslips: [{ id: 99, period_month: '2026-11', gross_income: 8000000, total_deductions: 400000, pph21_amount: 120000, net_salary: 7600000 }],
      },
    }
    setActivePinia(createPinia())
    const w = mount(EssPortalView)
    await flushPromises()
    await w.findAll('button').find((b) => b.text().includes('Slip Gaji')).trigger('click')
    expect(w.text()).toContain('Periode 2026-11')
    expect(w.text()).toContain('Unduh PDF')
  })
})
