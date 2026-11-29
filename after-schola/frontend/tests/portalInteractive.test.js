// Interactive UX tests for Parent Portal (JourneyStepper, rubric badges, .ics calendar) and Trainer quick-tags.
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
    post: vi.fn(async () => ({ data: { data: {} } })),
  },
  STORAGE_TOKEN_KEY: 'token',
}))

import { useAuthStore } from '@/stores/auth'
import { buildIcsEvent } from '@/lib/calendarIcs'
import JourneyStepper from '@/views/portal/JourneyStepper.vue'
import ReportsView from '@/views/portal/ReportsView.vue'
import ScheduleView from '@/views/portal/ScheduleView.vue'
import ProgressNotesView from '@/views/ProgressNotesView.vue'
import { journeyStepOf, scoreBadge } from '@/views/portal/portalCommon'

beforeEach(() => {
  for (const k of Object.keys(routes)) delete routes[k]
  globalThis.URL.createObjectURL = vi.fn(() => 'blob:ics')
  globalThis.URL.revokeObjectURL = vi.fn()
  vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})
})

describe('JourneyStepper & portalCommon helpers', () => {
  it('memetakan seluruh tahap anak ke 5 langkah visual dan menghasilkan badge nilai', () => {
    expect(journeyStepOf('trial_terjadwal')).toBe(0)
    expect(journeyStepOf('menunggu_keputusan')).toBe(1)
    expect(journeyStepOf('perlu_revisi')).toBe(2)
    expect(journeyStepOf('menunggu_bayar')).toBe(3)
    expect(journeyStepOf('aktif')).toBe(4)
    expect(scoreBadge(92).label).toBe('Bintang Cemerlang')
    expect(scoreBadge(75).label).toBe('Progres Hebat')
    expect(scoreBadge(60).label).toBe('Terus Bertumbuh')
    expect(scoreBadge(40).label).toBe('Awal yang Baik')
  })

  it('merender 5 label tahap pada JourneyStepper', () => {
    const w = mount(JourneyStepper, { props: { stage: 'menunggu_bayar' } })
    for (const label of ['Trial', 'Evaluasi', 'Daftar', 'Bayar', 'Aktif']) {
      expect(w.text()).toContain(label)
    }
  })
})

describe('calendarIcs & ScheduleView', () => {
  it('menghasilkan konten .ics valid dan tombol Simpan .ics tampil di ScheduleView', async () => {
    const ics = buildIcsEvent({
      uid: 'session-1@afterschola.id',
      title: 'After Schola: Coding A',
      start: new Date('2026-11-28T09:00:00+07:00'),
      end: new Date('2026-11-28T10:30:00+07:00'),
      location: 'Cabang Bandung',
    })
    expect(ics).toContain('BEGIN:VCALENDAR')
    expect(ics).toContain('SUMMARY:After Schola: Coding A')

    routes['/parent/schedule'] = {
      data: [{
        enrollment_id: 1,
        student_name: 'Hana',
        class: { name: 'Coding A', program: 'Coding Kids', level: 'Beginner', branch: 'Bandung' },
        trainers: [{ name: 'Kak Budi', role: 'utama' }],
        sessions: [{ id: 10, date: '2026-11-28', start_time: '09:00', end_time: '10:30', meeting_no: 1, mode: 'onsite', trainer: 'Kak Budi' }],
      }],
    }
    const pinia = createPinia(); setActivePinia(pinia)
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: ScheduleView }] })
    router.push('/portal/jadwal'); await router.isReady()
    const w = mount(ScheduleView, { global: { plugins: [pinia, router] } })
    await flushPromises()
    expect(w.text()).toContain('Simpan .ics')
    await w.findAll('button').find((b) => b.text().includes('Simpan .ics')).trigger('click')
    expect(globalThis.URL.createObjectURL).toHaveBeenCalled()
  })
})

describe('ReportsView badge & ProgressNotesView quick-tags', () => {
  it('menampilkan badge pencapaian pada raport dan quick-tag pada catatan progres trainer', async () => {
    routes['/parent/children/7/reports'] = {
      data: [{ id: 1, period: '2026-11', summary: 'Sangat baik', enrollment: { student: { name: 'Hana' }, class_group: { name: 'Coding A' } }, criteria: [{ id: 1, name: 'Logika', max_score: 10, score: 9 }] }],
    }
    const pinia = createPinia(); setActivePinia(pinia)
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/portal/anak/:id/raport', component: ReportsView }, { path: '/portal/anak/:id', component: { template: '<div />' } }] })
    router.push('/portal/anak/7/raport'); await router.isReady()
    const rw = mount(ReportsView, { global: { plugins: [pinia, router] } })
    await flushPromises()
    expect(rw.text()).toContain('Bintang Cemerlang')
    expect(rw.text()).toContain('90%')

    routes['/class-groups'] = { data: [{ id: 5, name: 'Coding A' }] }
    routes['/progress-notes'] = { data: [] }
    routes['/class-groups/5/enrollments'] = { data: [{ id: 1, student: { id: 11, name: 'Hana' } }] }
    routes['/class-sessions'] = { data: [{ id: 20, date: '2026-11-28', meeting_no: 1 }] }
    const auth = useAuthStore(); auth.user = { id: 3, name: 'Trainer', roles: ['trainer'], permissions: [] }
    const nw = mount(ProgressNotesView, { global: { plugins: [pinia, router] } })
    await flushPromises()
    await nw.find('select').setValue('5')
    await flushPromises()
    const tagBtn = nw.findAll('button').find((b) => b.text().includes('Fokus sangat baik'))
    expect(tagBtn).toBeTruthy()
    await tagBtn.trigger('click')
    expect(nw.find('textarea').element.value).toContain('Fokus sangat baik')
  })
})
