import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const routes = {}
vi.mock('@/lib/api', () => ({
  default: {
    get: vi.fn(async (url) => {
      if (!(url in routes)) throw Object.assign(new Error('not found'), { response: { status: 404 } })
      return { data: routes[url] }
    }),
    post: vi.fn(async (url) => {
      if (url === '/auth/google') return { data: { token: 'g-tok', user: { id: 9, name: 'Ibu Gmail', email: 'ibu@gmail.com', roles: ['parent'], permissions: [] } } }
      return { data: { data: {} } }
    }),
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import LandingPage from '@/views/public/LandingPage.vue'
import RegisterView from '@/views/public/RegisterView.vue'
import CertificateVerifyView from '@/views/public/CertificateVerifyView.vue'
import CompetencyRadarChart from '@/views/portal/CompetencyRadarChart.vue'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
})

describe('Patch 14 — Portal Utama, Google Sign-In, Radar Chart & Verifikasi Sertifikat', () => {
  it('LandingPage memuat program live, cabang, karir, dan pencari kelas cepat', async () => {
    routes['/public/portal-summary'] = {
      data: {
        stats: { programs_count: 2, branches_count: 1, upcoming_trial_slots: 4, open_careers_count: 1, students_count: 30 },
        programs: [{ id: 1, name: 'Coding Explorer', jenjang: 'SD', tipe: 'offline', price: 500000, description: 'Scratch', levels: [{ id: 1, name: 'Dasar' }], upcoming_slots_count: 4 }],
        branches: [{ id: 1, code: 'BDG', name: 'Cabang Bandung', address: 'Jl. Cisaranten' }],
        careers: [{ slug: 'trainer-bdg', title: 'Trainer Coding', branch: 'Cabang Bandung' }],
      },
    }
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }, { path: '/program', name: 'public.programs', component: { template: '<div />' } }, { path: '/program/:id', name: 'public.program-detail', component: { template: '<div />' } }, { path: '/daftar-trial', name: 'public.trial-registration', component: { template: '<div />' } }] })
    router.push('/'); await router.isReady()
    const w = mount(LandingPage, { global: { plugins: [router] } })
    await flushPromises()
    expect(w.text()).toContain('Coding Explorer')
    expect(w.text()).toContain('Cabang Bandung')
    expect(w.text()).toContain('Trainer Coding')
    expect(w.text()).toContain('Cek Sertifikat')
  })

  it('RegisterView menampilkan tombol Google Sign-In dan modal simulasi Gmail', async () => {
    routes['/public/auth-config'] = { data: { google_mode: 'mock', google_client_id: '' } }
    const pinia = createPinia(); setActivePinia(pinia)
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    router.push('/daftar'); await router.isReady()
    const w = mount(RegisterView, { global: { plugins: [pinia, router] } })
    await flushPromises()
    expect(w.text()).toContain('Daftar Instan dengan Google (Gmail)')
    await w.findAll('button').find((b) => b.text().includes('Google')).trigger('click')
    expect(w.text()).toContain('Pilih Akun Gmail')
  })

  it('CompetencyRadarChart & CertificateVerifyView menampilkan sertifikat terverifikasi dan grafik SVG', async () => {
    const chart = mount(CompetencyRadarChart, {
      props: { criteria: [{ name: 'Logika', score: 9, max_score: 10 }, { name: 'Kreativitas', score: 8, max_score: 10 }, { name: 'Kolaborasi', score: 10, max_score: 10 }] },
    })
    expect(chart.find('svg').exists()).toBe(true)
    expect(chart.findAll('polygon').length).toBeGreaterThanOrEqual(5)

    routes['/public/certificates/AS-CERT-202611-1-ABCDE'] = {
      data: {
        valid: true, certificate_code: 'AS-CERT-202611-1-ABCDE', student_name: 'Hana', program_name: 'Coding Kids',
        level_name: 'Beginner', class_group: 'Coding A', branch_name: 'Bandung', period: '2026-11',
        issued_at: '2026-11-29', evaluator_name: 'Kak Budi', mastery_pct: 90,
        criteria: [{ name: 'Logika', score: 9, max_score: 10 }, { name: 'Kreativitas', score: 9, max_score: 10 }, { name: 'Kolaborasi', score: 9, max_score: 10 }],
      },
    }
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }, { path: '/verifikasi-sertifikat/:code', name: 'public.certificate-detail', component: CertificateVerifyView }] })
    router.push('/verifikasi-sertifikat/AS-CERT-202611-1-ABCDE'); await router.isReady()
    const vw = mount(CertificateVerifyView, { global: { plugins: [router] } })
    await flushPromises()
    expect(vw.text()).toContain('SERTIFIKAT TERVERIFIKASI RESMI')
    expect(vw.text()).toContain('Hana')
    expect(vw.text()).toContain('90%')
  })
})
