import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const getMock = vi.fn()
const postMock = vi.fn()
const putMock = vi.fn()
const deleteMock = vi.fn()

vi.mock('@/lib/api', () => ({
  default: {
    get: (...args) => getMock(...args),
    post: (...args) => postMock(...args),
    put: (...args) => putMock(...args),
    delete: (...args) => deleteMock(...args),
  },
  STORAGE_TOKEN_KEY: 'as_token',
}))

vi.mock('@/lib/feedback', () => ({
  toast: { success: vi.fn(), error: vi.fn() },
  confirmDialog: vi.fn(async () => true),
}))

import CertificateVerifyView from '@/views/public/CertificateVerifyView.vue'
import EvaluationsView from '@/views/EvaluationsView.vue'
import ScheduleView from '@/views/portal/ScheduleView.vue'
import HotIssuesView from '@/views/management/HotIssuesView.vue'
import HrPayrollView from '@/views/hr/HrPayrollView.vue'
import { useAuthStore } from '@/stores/auth'

function makeRouter(initialPath) {
  const r = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/verifikasi-sertifikat/:code?', name: 'public.certificate-detail', component: CertificateVerifyView },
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
  putMock.mockReset()
  deleteMock.mockReset()
})

describe('Wave UI Complete: All Newly Wired Controls', () => {
  it('CertificateVerifyView menampilkan banner Revisi Akademik saat status under_revision (MF-50)', async () => {
    getMock.mockResolvedValueOnce({
      data: {
        data: {
          valid: false,
          status: 'under_revision',
          certificate_code: 'AS-CERT-REV-001',
          message: 'Sertifikat ini sedang dalam pembaruan oleh Akademik.',
        },
      },
    })

    const r = makeRouter('/verifikasi-sertifikat/AS-CERT-REV-001')
    await r.isReady()
    const w = mount(CertificateVerifyView, { global: { plugins: [r] } })
    await flushPromises()

    expect(w.text()).toContain('Sertifikat Sedang dalam Revisi Akademik')
    expect(w.text()).not.toContain('SERTIFIKAT TERVERIFIKASI RESMI')
  })

  it('EvaluationsView menampilkan tombol Tarik Kembali ke Draft pada status ditinjau (E-06)', async () => {
    getMock.mockImplementation(async (url) => {
      if (url === '/class-groups') return { data: { data: [] } }
      if (url === '/evaluations') {
        return {
          data: {
            data: [{
              id: 7, period: '2026-12',
              enrollment: { student: { name: 'Hana' }, class_group: { name: 'Coding A' } },
              report: { id: 12, status: 'ditinjau', review_note: null },
            }],
          },
        }
      }
      if (url === '/evaluations/7') {
        return {
          data: {
            data: {
              id: 7, period: '2026-12', summary: 'Mantap',
              enrollment: { student: { name: 'Hana' }, class_group: { name: 'Coding A' } },
              report: { id: 12, status: 'ditinjau', review_note: null },
              criteria: [{ id: 1, name: 'Logika', max_score: 10, score: 9 }],
            },
          },
        }
      }
      return { data: { data: [] } }
    })
    postMock.mockResolvedValueOnce({
      data: {
        data: {
          id: 7, period: '2026-12', summary: 'Mantap',
          enrollment: { student: { name: 'Hana' }, class_group: { name: 'Coding A' } },
          report: { id: 12, status: 'draft', review_note: null },
          criteria: [{ id: 1, name: 'Logika', max_score: 10, score: 9 }],
        },
      },
    })

    const w = mount(EvaluationsView)
    await flushPromises()
    await w.find('ul button').trigger('click')
    await flushPromises()

    const recallBtn = w.findAll('button').find((b) => b.text().includes('Tarik Kembali ke Draft'))
    expect(recallBtn).toBeTruthy()
    await recallBtn.trigger('click')
    await flushPromises()

    expect(postMock).toHaveBeenCalledWith('/progress-reports/12/recall')
  })

  it('ScheduleView menampilkan tombol Google Calendar, Simpan .ics & Batalkan Izin (DEF-01, M-23)', async () => {
    getMock.mockResolvedValueOnce({
      data: {
        data: [{
          enrollment_id: 1,
          student_name: 'Hana',
          class: { name: 'Coding SD A', program: 'Coding', level: 'Beginner', branch: 'Bandung' },
          trainers: [{ name: 'Kak Rina', role: 'utama' }],
          sessions: [{ id: 50, date: '2026-12-20', start_time: '10:00', end_time: '11:30', meeting_no: 1, mode: 'online', trainer: 'Kak Rina' }],
        }],
        meta: {
          enrollment_students: { '1': 99 },
          session_extras: {
            '50:99': {
              student_id: 99,
              meeting_url: null,
              absence_notice: { id: 77, reason_type: 'sakit', reason: 'Demam' },
            },
          },
          policy: { makeup_credit_notice_hours: 4, max_makeup_credits_per_cycle: 2 },
        },
      },
    })
    deleteMock.mockResolvedValueOnce({ data: { message: 'Dibatalkan' } })
    getMock.mockResolvedValueOnce({ data: { data: [], meta: {} } })

    const r = makeRouter('/portal/jadwal')
    await r.isReady()
    const w = mount(ScheduleView, { global: { plugins: [r] } })
    await flushPromises()

    expect(w.text()).toContain('Google Calendar')
    expect(w.text()).toContain('Simpan .ics')

    const izinBtn = w.findAll('button').find((b) => b.text().includes('Izin Terkirim'))
    await izinBtn.trigger('click')
    expect(w.text()).toContain('Batalkan Izin')

    const cancelBtn = w.findAll('button').find((b) => b.text().includes('Batalkan Izin'))
    await cancelBtn.trigger('click')
    await flushPromises()
    expect(deleteMock).toHaveBeenCalledWith('/parent/absence-notices/77')
  })

  it('HotIssuesView menampilkan input Berlaku Sampai (expires_at) dan mengirimkannya (G-03)', async () => {
    getMock.mockResolvedValue({
      data: {
        data: [{ id: 1, title: 'Info Libur', message: 'Libur nasional', severity: 'info', is_active: true, expires_at: '2026-12-31', created_at: '2026-12-01T00:00:00Z' }],
      },
    })

    const w = mount(HotIssuesView)
    await flushPromises()
    expect(w.text()).toContain('Berlaku s.d.')

    await w.findAll('button').find((b) => b.text().includes('Buat Hot Issue')).trigger('click')
    expect(w.text()).toContain('Berlaku Sampai (Opsional)')
  })

  it('HrPayrollView menampilkan peringatan rekening bank kosong sebelum ekspor CSV Bank (MF-58)', async () => {
    const auth = useAuthStore()
    auth.user = { id: 1, name: 'HR', roles: ['hr'], permissions: ['manage payroll'] }

    getMock.mockImplementation(async (url) => {
      if (url === '/hr/payrolls') return { data: { data: [{ id: 3, period_month: '2026-12', status: 'draft', total_employees: 1, total_gross: 5000000, total_pph21: 0, total_net: 5000000 }] } }
      if (url === '/hr/salary-structures') return { data: { data: [] } }
      if (url === '/hr/payrolls/3') {
        return {
          data: {
            data: {
              id: 3, period_month: '2026-12', status: 'draft', total_net: 5000000, total_bpjs_company: 0,
              items: [{ id: 10, employee_name: 'Trainer Tanpa Rekening', employee_code: 'EMP-01', employment_type: 'pkwt', net_salary: 5000000, bank_name: null, bank_account_number: null }],
            },
          },
        }
      }
      return { data: { data: [] } }
    })

    const r = makeRouter('/hr/payroll')
    await r.isReady()
    const w = mount(HrPayrollView, { global: { plugins: [r] } })
    await flushPromises()

    await w.findAll('button').find((b) => b.text() === 'Detail').trigger('click')
    await flushPromises()

    expect(w.text()).toContain('Karyawan Belum Memiliki Rekening Bank Lengkap')
    expect(w.text()).toContain('Trainer Tanpa Rekening')
  })
})
