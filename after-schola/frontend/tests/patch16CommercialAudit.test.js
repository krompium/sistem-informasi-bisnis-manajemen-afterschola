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
    delete: vi.fn(async () => ({ data: {} })),
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import VouchersView from '@/views/management/VouchersView.vue'
import AuditLogsView from '@/views/management/AuditLogsView.vue'
import HrPayrollView from '@/views/hr/HrPayrollView.vue'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Patch 16 — Voucher Promo, Audit Log & Payroll THR/CSV Bank', () => {
  it('VouchersView menampilkan kode promo dan badge Kakak-Beradik', async () => {
    routes['/vouchers'] = { data: [{ id: 1, code: 'SIBLING20', name: 'Diskon Kakak Beradik', discount_type: 'percent', discount_value: 20, is_sibling_only: true, used_count: 1, quota: 10, is_active: true }] }
    setActivePinia(createPinia())
    const w = mount(VouchersView)
    await flushPromises()
    expect(w.text()).toContain('SIBLING20')
    expect(w.text()).toContain('Kakak-Beradik')
  })

  it('AuditLogsView menampilkan catatan aktivitas sensitif dan HrPayrollView menyediakan opsi THR + CSV Bank', async () => {
    routes['/audit-logs'] = { data: [{ id: 1, action: 'payroll.finalized', summary: 'Memfinalisasi payroll 2026-12', ip_address: '127.0.0.1', actor: { name: 'HR Admin', email: 'hr@x.id' }, created_at: '2026-11-29T10:00:00Z' }] }
    const pinia = createPinia(); setActivePinia(pinia)
    const aw = mount(AuditLogsView, { global: { plugins: [pinia] } })
    await flushPromises()
    expect(aw.text()).toContain('payroll.finalized')
    expect(aw.text()).toContain('HR Admin')

    routes['/hr/payrolls'] = { data: [{ id: 5, period_month: '2026-12', run_type: 'thr', status: 'finalized', total_employees: 3, total_gross: 20000000, total_pph21: 300000, total_net: 19700000 }] }
    routes['/hr/salary-structures'] = { data: [] }
    const auth = useAuthStore(); auth.user = { name: 'HR', roles: ['hr'], permissions: ['manage payroll'] }
    const pw = mount(HrPayrollView, { global: { plugins: [pinia] } })
    await flushPromises()
    expect(pw.text()).toContain('THR Pro-rata (Permenaker 6/2016)')
    expect(pw.text()).toContain('CSV Bank')
  })
})
