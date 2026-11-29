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
    post: vi.fn(async (url) => {
      if (url.endsWith('/checkout')) return { data: { data: { id: 10, order_id: 'AS-1-MOCK', gross_amount: 500000, payment_type: 'qris', payment_code: 'QRIS-MOCK', is_mock: true, transaction_status: 'pending' } } }
      return { data: { data: {} } }
    }),
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import InvoicesView from '@/views/portal/InvoicesView.vue'
import IntegrationHubView from '@/views/management/IntegrationHubView.vue'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Patch 13 — Midtrans In-App Checkout & Integration Hub', () => {
  it('InvoicesView menampilkan tombol Bayar Instan QRIS/VA dan modal simulasi mock', async () => {
    routes['/parent/invoices'] = {
      data: [{ id: 1, number: 'INV/BDG/202611/0001', student_name: 'Hana', program_name: 'Coding Kids', amount: 500000, due_date: '2026-12-05', status: 'unpaid', can_pay: true, receipt_available: false, payments: [] }],
      meta: { payment_info: { bank_account: 'BCA 123', instructions: 'Transfer' }, gateway: { provider: 'midtrans', mode: 'mock' } },
    }
    setActivePinia(createPinia())
    const w = mount(InvoicesView)
    await flushPromises()
    expect(w.text()).toContain('Bayar Instan (QRIS / Virtual Account)')
    await w.findAll('button').find((b) => b.text().includes('Bayar Instan')).trigger('click')
    await w.findAll('button').find((b) => b.text().includes('Lanjut Bayar Sekarang')).trigger('click')
    await flushPromises()
    expect(w.text()).toContain('AS-1-MOCK')
    expect(w.text()).toContain('Simulasikan Pembayaran Lunas')
  })

  it('IntegrationHubView menampilkan status Midtrans, Resend, dan Mekari Qontak', async () => {
    routes['/integrations/status'] = {
      data: { midtrans: { mode: 'mock', is_configured: false, webhook_url: 'http://localhost:8000/api/webhooks/midtrans' }, resend: { mail_driver: 'log', is_configured: false, from_address: 'no-reply@afterschola.id' }, qontak: { driver: 'log', is_configured: false } },
    }
    routes['/integrations/communication-logs'] = { data: [] }
    routes['/integrations/gateway-transactions'] = { data: [] }
    setActivePinia(createPinia())
    const w = mount(IntegrationHubView)
    await flushPromises()
    expect(w.text()).toContain('Midtrans Payment')
    expect(w.text()).toContain('Resend Email')
    expect(w.text()).toContain('Mekari Qontak WA')
  })
})
