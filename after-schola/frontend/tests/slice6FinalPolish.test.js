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
  },
  STORAGE_TOKEN_KEY: 'as_token',
}))

vi.mock('@/lib/feedback', () => ({
  toast: { success: vi.fn(), error: vi.fn() },
  confirmDialog: vi.fn(async () => true),
}))

import SchoolPartnershipView from '@/views/public/SchoolPartnershipView.vue'
import PublicWaitlistView from '@/views/public/PublicWaitlistView.vue'
import DirectEnrollmentWizardView from '@/views/public/DirectEnrollmentWizardView.vue'
import { useAuthStore } from '@/stores/auth'

function makeRouter(initialPath) {
  const r = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/:p(.*)*', component: { template: '<div />' } },
    ],
  })
  r.push(initialPath)
  return r
}

beforeEach(() => {
  setActivePinia(createPinia())
  getMock.mockReset()
  postMock.mockReset()
})

describe('Slice 6 Final Polish', () => {
  it('SchoolPartnershipView menyediakan dropdown Kota Bandung Raya, SchoolCombobox, dan PhoneInput', async () => {
    getMock.mockImplementation(async (url) => {
      if (url === '/public/portal-summary') return { data: { data: { branches: [{ id: 1, name: 'Bandung' }] } } }
      if (url === '/public/auth-config') return { data: { data: { turnstile_mode: 'mock', turnstile_site_key: '' } } }
      return { data: { data: [] } }
    })

    const r = makeRouter('/kemitraan-sekolah')
    await r.isReady()
    const w = mount(SchoolPartnershipView, { global: { plugins: [r] } })
    await flushPromises()

    expect(w.text()).toContain('Kota Bandung')
    expect(w.text()).toContain('Kembali ke Beranda')
    expect(w.find('select[aria-label="Kode negara telepon"]').exists()).toBe(true)
  })

  it('PublicWaitlistView menyediakan chips preferensi jadwal yang mengisi input saat diklik', async () => {
    getMock.mockImplementation(async (url) => {
      if (url === '/public/portal-summary') return { data: { data: { programs: [{ id: 1, name: 'Coding' }], branches: [] } } }
      if (url === '/public/auth-config') return { data: { data: { turnstile_mode: 'mock', turnstile_site_key: '' } } }
      return { data: { data: [] } }
    })

    const r = makeRouter('/waitlist')
    await r.isReady()
    const w = mount(PublicWaitlistView, { global: { plugins: [r] } })
    await flushPromises()

    const chipBtn = w.findAll('button').find((b) => b.text().includes('Sabtu Pagi'))
    expect(chipBtn).toBeTruthy()
    await chipBtn.trigger('click')
    const prefInput = w.find('input[placeholder*="preferensi jadwal"]')
    expect(prefInput.element.value).toContain('Sabtu Pagi')
  })

  it('DirectEnrollmentWizardView menampilkan opsi Pilih Anak Terdaftar (Multi-Program) untuk orang tua yang sudah punya anak', async () => {
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.user = { id: 10, name: 'Ibu Hana', email: 'hana@gmail.com', phone: '+628123456789', roles: ['parent'], needs_profile_completion: false }

    getMock.mockImplementation(async (url) => {
      if (url === '/public/portal-summary') {
        return { data: { data: { programs: [{ id: 1, name: 'Robotika', jenjang: 'SD', price: 700000 }], branches: [{ id: 1, name: 'Bandung' }] } } }
      }
      if (url === '/parent/learning-extras') {
        return { data: { data: { students: [{ id: 5, name: 'Hana Wijaya', student_code: 'AS-STD-0001' }] } } }
      }
      return { data: { data: [] } }
    })

    const r = makeRouter('/daftar-program?program=1')
    await r.isReady()
    const w = mount(DirectEnrollmentWizardView, { global: { plugins: [r] } })
    await flushPromises()

    await w.findAll('button').find((b) => b.text().includes('Lanjut ke Tahap 2')).trigger('click')
    expect(w.text()).toContain('Pilih Anak Terdaftar (1)')
  })
})
