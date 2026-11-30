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

import BrandCmsStudioView from '@/views/management/BrandCmsStudioView.vue'
import DocumentTemplatesView from '@/views/DocumentTemplatesView.vue'
import OperationalSettingsView from '@/views/OperationalSettingsView.vue'
import { useAuthStore } from '@/stores/auth'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Patch 23 — Brand & CMS Studio, Role Document Templates & Operational Policy Console', () => {
  it('BrandCmsStudioView merender Brand Global, Peta Penyebaran Logo, dan tab Banner Promosi', async () => {
    routes['/brand-settings'] = { data: { brand_name: 'AfterSchola', tagline: 'Brain-Based Learning', primary_color: '#0B2A5B', accent_color: '#F8B21B' } }
    routes['/promo-banners'] = { data: [{ id: 1, badge: 'EVENT', placement: 'both', title: 'CROC 2026 Bandung', subtitle: 'Lomba Coding', is_active: true }] }
    routes['/branches'] = { data: [{ id: 1, name: 'Cabang Bandung' }] }
    setActivePinia(createPinia())
    const w = mount(BrandCmsStudioView)
    await flushPromises()
    expect(w.text()).toContain('Peta Penyebaran Logo Global')
    await w.findAll('button').find((b) => b.text().includes('Banner Promosi')).trigger('click')
    expect(w.text()).toContain('CROC 2026 Bandung')
  })

  it('DocumentTemplatesView & OperationalSettingsView merender kontrol sesuai role', async () => {
    routes['/document-templates'] = { data: [{ doc_type: 'report', title: 'RAPORT ANAK AFTERSCHOLA', use_global_logo: true, show_stamp: true, show_qr: true }] }
    routes['/operational-settings'] = { data: { default_session_rate_utama: 125000, online_session_rate_multiplier: 1, weekend_session_bonus: 25000, trainer_checkin_max_hours_after_end: 4 } }
    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    auth.user = { name: 'HR Admin', roles: ['hr'], permissions: ['manage payroll'] }

    const dw = mount(DocumentTemplatesView, { global: { plugins: [pinia] } })
    await flushPromises()
    expect(dw.text()).toContain('Template Dokumen Divisi')
    expect(dw.text()).toContain('Raport Anak (6 Bagian)')

    const ow = mount(OperationalSettingsView, { global: { plugins: [pinia] } })
    await flushPromises()
    expect(ow.text()).toContain('Pengaturan Honor Trainer & Logika Operasional')
    expect(ow.text()).toContain('Tarif Default Sesi Utama')
  })
})
