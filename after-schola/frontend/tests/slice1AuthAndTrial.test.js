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

import GoogleSignInButton from '@/components/GoogleSignInButton.vue'
import TrialRegistrationView from '@/views/public/TrialRegistrationView.vue'
import CompleteProfileView from '@/views/public/CompleteProfileView.vue'
import { useAuthStore } from '@/stores/auth'
import { resolveAccessRedirect } from '@/router'

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'public.home', component: { template: '<div />' } },
      { path: '/login', name: 'login', component: { template: '<div />' } },
      { path: '/portal', name: 'portal.home', component: { template: '<div />' } },
      { path: '/daftar-trial', name: 'public.trial', component: { template: '<div />' } },
      { path: '/waitlist', name: 'public.waitlist', component: { template: '<div />' } },
      { path: '/kebijakan-privasi', component: { template: '<div />' } },
      { path: '/syarat-ketentuan', component: { template: '<div />' } },
      { path: '/lengkapi-profil', name: 'auth.complete-profile', component: CompleteProfileView },
    ],
  })
}

beforeEach(() => {
  setActivePinia(createPinia())
  getMock.mockReset()
  postMock.mockReset()
  localStorage.clear()
})

describe('Slice 1: Google Sign-In anti-fallback mock', () => {
  it('tidak pernah jatuh ke mode mock ketika /public/auth-config gagal', async () => {
    getMock.mockRejectedValueOnce(new Error('Network Error'))
    const w = mount(GoogleSignInButton)
    await flushPromises()

    expect(w.text()).toContain('Tidak dapat terhubung ke server API')
    expect(w.text()).toContain('Muat Ulang Google Sign-In')
    expect(w.text()).not.toContain('Mode Mock')
    expect(w.find('input[type="email"]').exists()).toBe(false)
  })
})

describe('Slice 1: /daftar-trial tombol kembali & tampilan error nyata', () => {
  it('menampilkan tombol Kembali ke Beranda dan pesan error asli saat API gagal', async () => {
    // 4-step trial wizard error handling
    getMock.mockImplementation(async (url) => {
      if (url === '/public/programs') return { data: { data: [{ id: 1, name: 'Coding Kids', jenjang: 'SD', price: 500000 }] } }
      if (url === '/public/trial-slots') return { data: { data: [{ id: 11, starts_at: '2026-12-05T03:00:00Z', remaining: 4, branch: { id: 1, name: 'Bandung' } }] } }
      if (url === '/public/auth-config') return { data: { data: { turnstile_mode: 'mock', turnstile_site_key: '' } } }
      return { data: { data: [] } }
    })
    postMock.mockRejectedValueOnce({
      response: {
        status: 422,
        data: { errors: { parent_email: ['Email sudah terdaftar. Silakan masuk untuk menambah data anak.'] } },
      },
    })

    const r = makeRouter()
    r.push('/daftar-trial?program=1&slot=11')
    await r.isReady()

    const w = mount(TrialRegistrationView, { global: { plugins: [r] } })
    await flushPromises()

    expect(w.text()).toContain('Kembali ke Beranda')
    // Walk Steps 1 -> 4
    const s1 = w.findAll('input[type="text"]')
    await s1[0].setValue('Budi')
    await s1[1].setValue('SDN 035 Soka')
    await w.find('form').trigger('submit.prevent')
    await flushPromises()
    await w.find('form').trigger('submit.prevent')
    await flushPromises()
    await w.find('input[type="text"]').setValue('Ibu Budi')
    await w.find('input[type="email"]').setValue('sudah@gmail.com')
    await w.find('input[type="tel"]').setValue('081234567890')
    await w.find('form').trigger('submit.prevent')
    await flushPromises()
    await w.find('input[type="checkbox"]').setValue(true)
    await w.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(w.text()).toContain('Email sudah terdaftar.')
    expect(w.text()).toContain('Masuk ke Portal Orang Tua')
  })
})

describe('Slice 1: Onboarding Lengkapi Profil WA & UU PDP pasca-Gmail', () => {
  it('mengarahkan orang tua Gmail baru ke /lengkapi-profil dan mengizinkan setelah selesai', () => {
    const incompleteParent = {
      isAuthenticated: true,
      user: { id: 10, roles: ['parent'], needs_profile_completion: true },
      needsProfileCompletion: true,
      isParent: true,
      homeRoute: '/portal',
      can: () => false,
    }
    expect(resolveAccessRedirect({ path: '/portal', fullPath: '/portal', name: 'portal.home', meta: {} }, incompleteParent))
      .toEqual({ name: 'auth.complete-profile', query: { redirect: '/portal' } })

    const completedParent = { ...incompleteParent, needsProfileCompletion: false }
    expect(resolveAccessRedirect({ path: '/portal', fullPath: '/portal', name: 'portal.home', meta: {} }, completedParent))
      .toBe(true)
    expect(resolveAccessRedirect({ path: '/lengkapi-profil', fullPath: '/lengkapi-profil', name: 'auth.complete-profile', meta: {} }, completedParent))
      .toBe('/portal')
  })

  it('CompleteProfileView mengirim name, phone, dan consent ke /me/complete-profile', async () => {
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.user = { id: 10, name: 'Ibu Gmail', email: 'ibu@gmail.com', roles: ['parent'], needs_profile_completion: true }

    postMock.mockResolvedValueOnce({
      data: {
        data: { id: 10, name: 'Ibu Gmail', email: 'ibu@gmail.com', phone: '+6281234567890', roles: ['parent'], needs_profile_completion: false },
      },
    })

    const r = makeRouter()
    r.push('/lengkapi-profil')
    await r.isReady()

    const w = mount(CompleteProfileView, { global: { plugins: [r] } })
    await w.find('input[type="tel"]').setValue('081234567890')
    await w.find('input[type="checkbox"]').setValue(true)
    await w.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(postMock).toHaveBeenCalledWith('/me/complete-profile', {
      name: 'Ibu Gmail',
      phone: '+6281234567890',
      consent: true,
    })
    expect(auth.needsProfileCompletion).toBe(false)
  })
})
