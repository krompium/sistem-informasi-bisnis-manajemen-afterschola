import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const getMock = vi.fn()
const postMock = vi.fn()

vi.mock('@/lib/api', () => ({
  default: {
    get: (...args) => getMock(...args),
    post: (...args) => postMock(...args),
    delete: vi.fn(),
  },
  STORAGE_TOKEN_KEY: 'as_token',
}))
vi.mock('@/lib/usePolling', () => ({ usePolling: () => {} }))
vi.mock('@/components/HotIssueModal.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/NotificationBell.vue', () => ({ default: { template: '<button data-testid="sys-bell">Notif</button>' } }))
vi.mock('@/lib/feedback', () => ({ toast: { success: vi.fn(), error: vi.fn() }, confirmDialog: vi.fn(async () => true) }))

import AppLayout from '@/layouts/AppLayout.vue'
import ManagementInvoicesView from '@/views/management/InvoicesView.vue'
import PortalInvoicesView from '@/views/portal/InvoicesView.vue'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  setActivePinia(createPinia())
  getMock.mockReset()
  postMock.mockReset()
  getMock.mockResolvedValue({ data: { data: [] } })
})

describe('Final 5 Bug Hotfix UI Verification', () => {
  it('Shell Trainer memasang NotificationBell sistem agar notifikasi revisi tugas LMS terlihat (Bug #3)', async () => {
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.user = { id: 5, name: 'Kak Rina', email: 'rina@x.id', roles: ['trainer'], permissions: [], branch_scope: 'assigned' }

    const r = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] })
    r.push('/trainer')
    await r.isReady()

    const w = mount(AppLayout, { global: { plugins: [r], stubs: { RouterView: true } } })
    await flushPromises()
    expect(w.find('[data-testid="sys-bell"]').exists()).toBe(true)
  })

  it('Management InvoicesView menampilkan tombol Unduh Credit Note pada invoice refunded (Bug #2)', async () => {
    const auth = useAuthStore()
    auth.user = { id: 2, name: 'Finance', roles: ['finance'], permissions: ['manage invoices', 'confirm payments'] }

    getMock.mockResolvedValueOnce({
      data: {
        data: [{
          id: 8, number: 'INV/BDG/202612/0008', student_name: 'Hana', parent_name: 'Ibu Hana', parent_phone: '+6281',
          program_name: 'Coding SD', amount: 500000, refunded_amount: 500000, status: 'refunded', due_date: '2026-12-10',
          payments: [], refunds: [{ id: 1, amount: 500000, method: 'transfer', reason: 'Batal', refunded_at: '2026-12-03T00:00:00Z' }],
        }],
        meta: { allow_partial_refund: true },
      },
    })

    const w = mount(ManagementInvoicesView)
    await flushPromises()
    expect(w.text()).toContain('Unduh Credit Note / Kuitansi Refund')
    expect(w.text()).not.toContain('Refund / Pengembalian')
  })

  it('Portal InvoicesView memakai checkoutTx.invoice_id saat simulasi bundle terbalik (Bug #1)', async () => {
    getMock.mockResolvedValue({
      data: {
        data: [
          {
            id: 20, number: 'INV/BDG/202612/0020', student_name: 'Anak 2', program_name: 'Coding',
            amount: 500000, remaining_amount: 500000, paid_amount: 0, status: 'unpaid', due_date: '2026-12-10',
            payments: [], has_pending_manual: false, has_pending_gateway: false, can_pay: true, can_pay_manual: true, can_edit_voucher: true, receipt_available: false,
          },
          {
            id: 10, number: 'INV/BDG/202612/0010', student_name: 'Anak 1', program_name: 'Robotik',
            amount: 500000, remaining_amount: 500000, paid_amount: 0, status: 'unpaid', due_date: '2026-12-10',
            payments: [], has_pending_manual: false, has_pending_gateway: false, can_pay: true, can_pay_manual: true, can_edit_voucher: true, receipt_available: false,
          },
        ],
        meta: { payment_info: {}, gateway: { provider: 'midtrans', mode: 'mock' } },
      },
    })
    postMock.mockImplementation(async (url) => {
      if (url === '/parent/checkout-bundle') {
        return { data: { data: { id: 99, invoice_id: 10, payment_bundle_id: 3, order_id: 'AS-BDL-1', gross_amount: 1000000, payment_type: 'qris', is_mock: true, transaction_status: 'pending' } } }
      }
      return { data: { data: { id: 99, transaction_status: 'settlement' } } }
    })

    const r = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    const w = mount(PortalInvoicesView, { global: { plugins: [r] } })
    await flushPromises()

    const checks = w.findAll('input[type="checkbox"]')
    await checks[0].setValue(true) // id 20 first
    await checks[1].setValue(true) // id 10 second

    await w.findAll('button').find((b) => b.text().includes('Bayar Gabungan 2 Tagihan')).trigger('click')
    await w.findAll('button').find((b) => b.text().includes('Lanjut Bayar Sekarang')).trigger('click')
    await flushPromises()

    await w.findAll('button').find((b) => b.text().includes('Simulasikan Pembayaran Lunas')).trigger('click')
    await flushPromises()

    // Must call using tx.invoice_id (10), NOT first checked invoice (20)!
    expect(postMock).toHaveBeenCalledWith('/parent/invoices/10/checkout/99/simulate', { outcome: 'settlement' })
  })
})
