import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const postMock = vi.fn()
const putMock = vi.fn()
const getMock = vi.fn()

vi.mock('@/lib/api', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    default: {
      ...actual.default,
      get: (...args) => getMock(...args),
      post: (...args) => postMock(...args),
      put: (...args) => putMock(...args),
      interceptors: actual.default.interceptors,
    },
    STORAGE_TOKEN_KEY: actual.STORAGE_TOKEN_KEY,
  }
})

vi.mock('@/lib/feedback', () => ({
  toast: { success: vi.fn(), error: vi.fn() },
}))

import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { compressImageFile } from '@/lib/compressImage'
import LoginView from '@/views/LoginView.vue'
import ProfileView from '@/views/ProfileView.vue'
import ResetPasswordView from '@/views/public/ResetPasswordView.vue'
import { useAuthStore } from '@/stores/auth'

function makeRouter(initialPath) {
  const r = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/login', name: 'login', component: LoginView },
      { path: '/daftar', component: { template: '<div />' } },
      { path: '/lupa-password', name: 'public.forgot-password', component: { template: '<div />' } },
      { path: '/reset-password', component: ResetPasswordView },
      { path: '/lengkapi-profil', name: 'auth.complete-profile', component: { template: '<div />' } },
      { path: '/portal', component: { template: '<div />' } },
    ],
  })
  r.push(initialPath)
  return r
}

beforeEach(() => {
  setActivePinia(createPinia())
  getMock.mockReset()
  postMock.mockReset()
  putMock.mockReset()
  getMock.mockResolvedValue({ data: { data: { google_mode: 'mock', google_client_id: '' } } })
})

describe('Wave 1: Auth Gmail/Password, FormData Fix & Security', () => {
  it('api.js request interceptor menghapus Content-Type saat mengirim FormData (DEF-04)', () => {
    const handler = api.interceptors.request.handlers[0].fulfilled
    const fd = new FormData()
    fd.append('proof', 'dummy')

    const cfgWithFd = handler({
      data: fd,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    })
    expect(cfgWithFd.headers['Content-Type']).toBeUndefined()

    const cfgJson = handler({
      data: { ok: true },
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    })
    expect(cfgJson.headers['Content-Type']).toBe('application/json')
  })

  it('apiErrorMessage membaca Retry-After pada HTTP 429 (MF-05)', () => {
    const msg = apiErrorMessage({ response: { status: 429, headers: { 'retry-after': '45' }, data: {} } })
    expect(msg).toContain('45 detik')
  })

  it('LoginView menampilkan pemulihan khusus GOOGLE_ONLY_ACCOUNT dan tombol kirim tautan buat kata sandi (M-01)', async () => {
    postMock.mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          code: 'GOOGLE_ONLY_ACCOUNT',
          message: 'Akun ini terdaftar lewat Google dan belum memiliki kata sandi.',
        },
      },
    })
    postMock.mockResolvedValueOnce({
      data: { message: 'Tautan atur ulang password telah dikirim.' },
    })

    const r = makeRouter('/login')
    await r.isReady()
    const w = mount(LoginView, { global: { plugins: [r] } })
    await flushPromises()

    await w.find('#email').setValue('ortu@gmail.com')
    await w.find('#password').setValue('salah123')
    await w.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(w.text()).toContain('terdaftar lewat Google dan belum memiliki kata sandi')
    const btn = w.findAll('button').find((b) => b.text().includes('Kirim Tautan Buat Kata Sandi'))
    expect(btn).toBeTruthy()
    await btn.trigger('click')
    await flushPromises()

    expect(postMock).toHaveBeenCalledWith('/forgot-password', { email: 'ortu@gmail.com' })
    expect(w.text()).toContain('Tautan atur ulang password telah dikirim.')
  })

  it('ProfileView menyembunyikan Password Saat Ini untuk akun Google tanpa sandi (M-02)', async () => {
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.user = { id: 1, name: 'Ibu Gmail', email: 'ibu@gmail.com', phone: '+6281234567890', has_password: false, has_google: true }

    putMock.mockResolvedValueOnce({
      data: {
        message: 'Kata sandi akun berhasil dibuat.',
        user: { ...auth.user, has_password: true },
      },
    })

    const w = mount(ProfileView)
    expect(w.text()).toContain('Buat Kata Sandi Akun')
    expect(w.text()).not.toContain('Password Saat Ini')

    const pwdInputs = w.findAll('input[type="password"]')
    expect(pwdInputs).toHaveLength(2)
    await pwdInputs[0].setValue('rahasia123')
    await pwdInputs[1].setValue('rahasia123')

    const forms = w.findAll('form')
    await forms[1].trigger('submit.prevent')
    await flushPromises()

    expect(putMock).toHaveBeenCalledWith('/me/password', {
      password: 'rahasia123',
      password_confirmation: 'rahasia123',
    })
    expect(auth.hasPassword).toBe(true)
  })

  it('ResetPasswordView menampilkan tombol Kirim Ulang Tautan Reset saat token expired (MF-04)', async () => {
    postMock.mockRejectedValueOnce({
      response: { status: 422, data: { message: 'Token reset password tidak valid.' } },
    })
    postMock.mockResolvedValueOnce({
      data: { message: 'Tautan baru dikirim.' },
    })

    const r = makeRouter('/reset-password?token=expired&email=user@gmail.com')
    await r.isReady()
    const w = mount(ResetPasswordView, { global: { plugins: [r] } })

    const pwdInputs = w.findAll('input[type="password"]')
    await pwdInputs[0].setValue('password123')
    await pwdInputs[1].setValue('password123')
    await w.find('form').trigger('submit.prevent')
    await flushPromises()

    const resendBtn = w.findAll('button').find((b) => b.text().includes('Kirim Ulang Tautan Reset'))
    expect(resendBtn).toBeTruthy()
    await resendBtn.trigger('click')
    await flushPromises()

    expect(postMock).toHaveBeenCalledWith('/forgot-password', { email: 'user@gmail.com' })
    expect(w.text()).toContain('Tautan baru dikirim.')
  })

  it('compressImageFile mengembalikan file PDF atau file kecil tanpa error (E-07)', async () => {
    const pdf = new File(['%PDF-1.4'], 'bukti.pdf', { type: 'application/pdf' })
    const outPdf = await compressImageFile(pdf)
    expect(outPdf).toBe(pdf)

    const smallImg = new File(['small'], 'tiny.jpg', { type: 'image/jpeg' })
    const outImg = await compressImageFile(smallImg)
    expect(outImg).toBe(smallImg)
  })
})
