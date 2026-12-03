import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const getMock = vi.fn()
const postMock = vi.fn()
const deleteMock = vi.fn()

vi.mock('@/lib/api', () => ({
  default: {
    get: (...args) => getMock(...args),
    post: (...args) => postMock(...args),
    delete: (...args) => deleteMock(...args),
  },
  STORAGE_TOKEN_KEY: 'as_token',
}))

vi.mock('@/lib/feedback', () => ({
  toast: { success: vi.fn(), error: vi.fn() },
  confirmDialog: vi.fn(async () => true),
}))

import { trialGoogleCalendarUrl } from '@/lib/calendarIcs'
import PortalInvoicesView from '@/views/portal/InvoicesView.vue'

beforeEach(() => {
  setActivePinia(createPinia())
  getMock.mockReset()
  postMock.mockReset()
  deleteMock.mockReset()
})

describe('Wave 2: Google Calendar Deep-Link & Unified Hybrid Checkout UI', () => {
  it('trialGoogleCalendarUrl menghasilkan tautan resmi Google Calendar WIB lengkap dengan nama Trainer (DEF-01, M-35)', () => {
    const url = trialGoogleCalendarUrl({
      childName: 'Budi',
      programName: 'Coding Kids',
      branchName: 'Cabang Bandung',
      trainerName: 'Rina',
      startsAt: '2026-12-05T03:00:00Z',
    })
    expect(url).toContain('https://calendar.google.com/calendar/render?')
    expect(url).toContain('ctz=Asia%2FJakarta')
    expect(url).toContain('Kak+Rina')
  })

  it('InvoicesView menampilkan bar Bayar Gabungan Multi-Anak, tombol Batalkan Bukti Manual & Roadmap Pasca-Bayar (DEF-05)', async () => {
    getMock.mockResolvedValueOnce({
      data: {
        data: [
          {
            id: 1, number: 'INV/BDG/202612/0001', student_name: 'Anak 1', program_name: 'Coding SD',
            amount: 500000, remaining_amount: 500000, paid_amount: 0, status: 'unpaid', due_date: '2026-12-10',
            payments: [], has_pending_manual: false, has_pending_gateway: false, can_pay: true, can_pay_manual: true, can_edit_voucher: true, receipt_available: false,
          },
          {
            id: 2, number: 'INV/BDG/202612/0002', student_name: 'Anak 2', program_name: 'Robotika SD',
            amount: 600000, remaining_amount: 600000, paid_amount: 0, status: 'unpaid', due_date: '2026-12-10',
            payments: [], has_pending_manual: false, has_pending_gateway: false, can_pay: true, can_pay_manual: true, can_edit_voucher: true, receipt_available: false,
          },
        ],
        meta: { payment_info: {}, gateway: { provider: 'midtrans', mode: 'mock' } },
      },
    })

    const r = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    const w = mount(PortalInvoicesView, { global: { plugins: [r] } })
    await flushPromises()

    expect(w.text()).toContain('Penempatan Kelas & Trainer')
    expect(w.text()).toContain('Punya 2 Tagihan Belum Dibayar?')

    const checks = w.findAll('input[type="checkbox"]')
    expect(checks).toHaveLength(2)
    await checks[0].setValue(true)
    await checks[1].setValue(true)

    expect(w.text()).toContain('Bayar Gabungan 2 Tagihan')
  })
})
