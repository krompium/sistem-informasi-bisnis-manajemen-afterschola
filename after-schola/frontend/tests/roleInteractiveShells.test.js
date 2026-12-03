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
vi.mock('@/lib/usePolling', () => ({ usePolling: () => {} }))
vi.mock('@/components/HotIssueModal.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/NotificationBell.vue', () => ({ default: { render: () => null } }))
vi.mock('@/lib/feedback', () => ({ toast: { success: vi.fn(), error: vi.fn() } }))

import AppLayout from '@/layouts/AppLayout.vue'
import StudentPortalView from '@/views/public/StudentPortalView.vue'
import { useAuthStore } from '@/stores/auth'

async function mountShell(roles, path) {
  const pinia = createPinia()
  setActivePinia(pinia)
  const auth = useAuthStore()
  auth.token = 'tok'
  auth.user = { id: 1, name: 'Uji Peran', email: 'u@x.id', roles, permissions: [], branch_scope: 'all' }
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] })
  router.push(path)
  await router.isReady()
  const w = mount(AppLayout, { global: { plugins: [pinia, router], stubs: { RouterView: true } } })
  await flushPromises()
  return w
}

beforeEach(() => {
  setActivePinia(createPinia())
  getMock.mockReset()
  postMock.mockReset()
  getMock.mockResolvedValue({ data: { data: [] } })
  localStorage.clear()
})

describe('Adaptive Non-Static Role Shells (Parent, Trainer, Student)', () => {
  it('Orang Tua memakai Warm Family Top-Nav + Mobile Dock tanpa sidebar kiri statis admin', async () => {
    const w = await mountShell(['parent'], '/portal')
    expect(w.find('[data-shell="parent"]').exists()).toBe(true)
    expect(w.find('aside').exists()).toBe(false)
    expect(w.text()).toContain('Portal Keluarga')
    expect(w.text()).toContain('Portal Anak')
  })

  it('Trainer memakai Teaching Companion Top-Bar + On-Demand Slide-Out Drawer (tidak statis di kiri)', async () => {
    const w = await mountShell(['trainer'], '/trainer')
    expect(w.find('[data-shell="trainer"]').exists()).toBe(true)
    const drawer = w.find('aside[aria-label="Laci Menu Trainer"]')
    expect(drawer.exists()).toBe(true)
    expect(drawer.classes()).toContain('-translate-x-full') // tertutup saat awal (non-statis)

    await w.find('button[aria-label="Buka semua menu trainer"]').trigger('click')
    expect(drawer.classes()).toContain('translate-x-0') // terbuka on-demand saat diklik
  })

  it('StudentPortalView membuka Studio Karakter/Tema, menampilkan badge misi & membersihkan state saat Ganti Akun Anak (MF-44)', async () => {
    localStorage.setItem('afterschola_student_token', 'std_tok_123')
    getMock.mockResolvedValueOnce({
      data: {
        data: {
          student: { id: 1, name: 'Hana', student_code: 'AS-STD-0001' },
          stats: { active_classes: 1, present_sessions: 3, projects_count: 1 },
          upcoming_sessions: [{ id: 10, class_name: 'Coding SD A', meeting_no: 4, date: '2026-12-10', start_time: '09:00', end_time: '10:30', mode: 'online', trainer: 'Rina', meeting_url: 'https://meet.google.com/abc' }],
          classes: [{ enrollment_id: 1, class_name: 'Coding SD A', program_name: 'Coding', level_name: 'Beginner', modules: [{ id: 5, sort_order: 1, title: 'Roket', submission: null }] }],
          projects: [],
        },
      },
    })
    postMock.mockResolvedValueOnce({ data: { message: 'ok' } })

    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] })
    router.push('/siswa')
    await router.isReady()

    const w = mount(StudentPortalView, { global: { plugins: [router] } })
    await flushPromises()

    expect(w.find('[data-shell="student"]').exists()).toBe(true)
    expect(w.text()).toContain('Google Calendar')
    expect(w.text()).toContain('Ganti Akun Anak / Keluar')

    await w.findAll('button').find((b) => b.text().includes('Ganti Avatar')).trigger('click')
    expect(w.text()).toContain('Pilih Karakter Favoritmu')
    expect(w.text()).toContain('Pilih Warna Tema Portal')

    await w.findAll('button').find((b) => b.text().includes('Ganti Akun Anak / Keluar')).trigger('click')
    await flushPromises()
    expect(localStorage.getItem('afterschola_student_token')).toBeNull()
  })
})
