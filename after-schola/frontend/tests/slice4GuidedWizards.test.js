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

vi.mock('@/lib/feedback', () => ({
  toast: { success: vi.fn(), error: vi.fn() },
}))

import DirectEnrollmentWizardView from '@/views/public/DirectEnrollmentWizardView.vue'
import CompleteProfileView from '@/views/public/CompleteProfileView.vue'
import { useAuthStore } from '@/stores/auth'

function makeRouter(initialPath) {
  const r = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/login', name: 'login', component: { template: '<div />' } },
      { path: '/portal', component: { template: '<div />' } },
      { path: '/daftar-trial', name: 'public.trial-registration', component: { template: '<div />' } },
      { path: '/daftar-program', name: 'public.direct-enrollment', component: DirectEnrollmentWizardView },
      { path: '/lengkapi-profil', name: 'auth.complete-profile', component: CompleteProfileView },
      { path: '/kebijakan-privasi', component: { template: '<div />' } },
      { path: '/syarat-ketentuan', component: { template: '<div />' } },
    ],
  })
  r.push(initialPath)
  return r
}

beforeEach(() => {
  setActivePinia(createPinia())
  getMock.mockReset()
  postMock.mockReset()
  localStorage.clear()
})

describe('Slice 4: Guided Direct Program Enrollment & Midtrans Wizard', () => {
  it('menyelesaikan 4 tahap pendaftaran program langsung sampai checkout & simulasi lunas Midtrans', async () => {
    const auth = useAuthStore()
    auth.token = 'parent-tok'
    auth.user = { id: 10, name: 'Ibu Hana', email: 'hana@gmail.com', phone: '+6281234567890', roles: ['parent'], needs_profile_completion: false }

    getMock.mockImplementation(async (url) => {
      if (url === '/public/portal-summary') {
        return {
          data: {
            data: {
              programs: [{ id: 2, name: 'Coding Kids', jenjang: 'SD', price: 600000, sessions_quota: 8, duration_minutes: 90 }],
              branches: [{ id: 1, name: 'Cabang Bandung', address: 'Jl. Cisaranten' }],
            },
          },
        }
      }
      if (url === '/public/reference-schools') return { data: { data: [] } }
      return { data: { data: [] } }
    })

    postMock.mockImplementation(async (url) => {
      if (url === '/parent/direct-enrollments') {
        return {
          data: {
            data: {
              lead_id: 20,
              registration_id: 30,
              invoice: { id: 55, number: 'INV/BDG/202612/0055', subtotal: 600000, discount_amount: 0, amount: 600000, voucher_code: null },
              gateway: { provider: 'midtrans', mode: 'mock', client_key: '', is_production: false },
            },
          },
        }
      }
      if (url === '/parent/invoices/55/checkout') {
        return { data: { data: { id: 88, order_id: 'AS-55-MOCK', gross_amount: 600000, payment_type: 'qris', payment_code: 'QRIS-MOCK-55', is_mock: true, transaction_status: 'pending' } } }
      }
      if (url === '/parent/invoices/55/checkout/88/simulate') {
        return { data: { data: { id: 88, transaction_status: 'settlement' } } }
      }
      return { data: { data: {} } }
    })

    const r = makeRouter('/daftar-program?program=2')
    await r.isReady()
    const w = mount(DirectEnrollmentWizardView, { global: { plugins: [r] } })
    await flushPromises()

    // Step 1 -> Step 2 (program 2 preselected & branch 1 auto-selected)
    await w.findAll('button').find((b) => b.text().includes('Lanjut ke Tahap 2')).trigger('click')
    expect(w.text()).toContain('2. Data Siswa')

    // Step 2 -> Step 3
    const inputs = w.findAll('input[type="text"]')
    await inputs[0].setValue('Bima')
    await inputs[1].setValue('SDN 035 Soka')
    await w.findAll('button').find((b) => b.text().includes('Lanjut ke Tahap 3')).trigger('click')
    expect(w.text()).toContain('Masuk sebagai Ibu Hana')

    // Step 3 -> Step 4
    await w.findAll('button').find((b) => b.text().includes('Lanjut ke Tahap 4')).trigger('click')
    expect(w.text()).toContain('4. Ringkasan Biaya & Pembayaran Midtrans')

    // Step 4: Consent -> Issue Invoice -> Start Midtrans Checkout -> Settle
    await w.find('input[type="checkbox"]').setValue(true)
    await w.findAll('button').find((b) => b.text().includes('Terbitkan Tagihan')).trigger('click')
    await flushPromises()
    expect(w.text()).toContain('INV/BDG/202612/0055')

    await w.findAll('button').find((b) => b.text().includes('Bayar Sekarang')).trigger('click')
    await flushPromises()
    expect(w.text()).toContain('QRIS-MOCK-55')

    await w.findAll('button').find((b) => b.text().includes('Simulasikan Pembayaran Lunas')).trigger('click')
    await flushPromises()
    expect(w.text()).toContain('Selamat Bergabung di After Schola!')
  })

  it('CompleteProfileView mengarahkan pendaftar Gmail baru ke pilihan tujuan Daftar Program Langsung', async () => {
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.user = { id: 10, name: 'Ibu Gmail', email: 'ibu@gmail.com', roles: ['parent'], needs_profile_completion: true }

    postMock.mockResolvedValueOnce({
      data: {
        data: { id: 10, name: 'Ibu Gmail', email: 'ibu@gmail.com', phone: '+6281234567890', roles: ['parent'], needs_profile_completion: false },
      },
    })

    const r = makeRouter('/lengkapi-profil')
    await r.isReady()
    const pushSpy = vi.spyOn(r, 'push')

    const w = mount(CompleteProfileView, { global: { plugins: [r] } })
    await w.find('input[type="tel"]').setValue('081234567890')
    const directRadio = w.find('input[type="radio"][value="direct"]')
    await directRadio.setValue(true)
    await w.find('input[type="checkbox"]').setValue(true)
    await w.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(pushSpy).toHaveBeenCalledWith('/daftar-program')
  })
})
