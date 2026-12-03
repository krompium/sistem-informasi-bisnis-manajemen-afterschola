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
vi.mock('@/components/NotificationBell.vue', () => ({ default: { render: () => null } }))
vi.mock('@/lib/feedback', () => ({ toast: { success: vi.fn(), error: vi.fn() } }))

import AppLayout from '@/layouts/AppLayout.vue'
import DirectEnrollmentWizardView from '@/views/public/DirectEnrollmentWizardView.vue'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  setActivePinia(createPinia())
  getMock.mockReset()
  postMock.mockReset()
  getMock.mockResolvedValue({ data: { data: [] } })
})

describe('Final 4 Gaps Verification', () => {
  it('AppLayout menyediakan switcher multi-role untuk akun parent + trainer (MF-56)', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.user = { id: 1, name: 'Ibu Trainer', email: 'ibu@gmail.com', roles: ['parent', 'trainer'], permissions: [], branch_scope: 'assigned' }

    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] })
    router.push('/trainer')
    await router.isReady()

    const w = mount(AppLayout, { global: { plugins: [pinia, router], stubs: { RouterView: true } } })
    await flushPromises()

    expect(w.find('[data-shell="trainer"]').exists()).toBe(true)
    expect(w.text()).toContain('Beralih ke Portal Orang Tua')

    await router.push('/portal')
    await flushPromises()
    expect(w.find('[data-shell="parent"]').exists()).toBe(true)
  })

  it('DirectEnrollmentWizardView Tahap 4 menampilkan opsi Transfer Manual setelah tagihan terbit', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.user = { id: 10, name: 'Ibu Hana', email: 'hana@gmail.com', phone: '+628123456789', roles: ['parent'], needs_profile_completion: false }

    getMock.mockImplementation(async (url) => {
      if (url === '/public/portal-summary') {
        return { data: { data: { programs: [{ id: 1, name: 'Coding SD', jenjang: 'SD', price: 500000 }], branches: [{ id: 1, name: 'Bandung' }] } } }
      }
      return { data: { data: [] } }
    })
    postMock.mockResolvedValueOnce({
      data: {
        data: {
          lead_id: 1, registration_id: 1,
          invoice: { id: 9, number: 'INV/BDG/202612/0009', amount: 500000, subtotal: 500000, discount_amount: 0 },
          gateway: { provider: 'midtrans', mode: 'mock' },
        },
      },
    })

    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    router.push('/daftar-program?program=1')
    await router.isReady()

    const w = mount(DirectEnrollmentWizardView, { global: { plugins: [pinia, router] } })
    await flushPromises()

    await w.findAll('button').find((b) => b.text().includes('Lanjut ke Tahap 2')).trigger('click')
    const inputs = w.findAll('input[type="text"]')
    await inputs[0].setValue('Budi')
    await inputs[1].setValue('SDN 035 Soka')
    await w.findAll('button').find((b) => b.text().includes('Lanjut ke Tahap 3')).trigger('click')
    await w.findAll('button').find((b) => b.text().includes('Lanjut ke Tahap 4')).trigger('click')

    await w.find('input[type="checkbox"]').setValue(true)
    await w.findAll('button').find((b) => b.text().includes('Terbitkan Tagihan')).trigger('click')
    await flushPromises()

    expect(w.text()).toContain('Atau Bayar via Transfer Manual')
  })
})
