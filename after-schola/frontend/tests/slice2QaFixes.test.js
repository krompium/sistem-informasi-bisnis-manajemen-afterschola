import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const getMock = vi.fn()
const postMock = vi.fn()
const putMock = vi.fn()

vi.mock('@/lib/api', () => ({
  default: {
    get: (...args) => getMock(...args),
    post: (...args) => postMock(...args),
    put: (...args) => putMock(...args),
  },
  STORAGE_TOKEN_KEY: 'as_token',
}))

vi.mock('@/lib/feedback', () => ({
  toast: { success: vi.fn(), error: vi.fn() },
  confirmDialog: vi.fn(async () => true),
}))

import ClassSessionView from '@/views/trainer/ClassSessionView.vue'
import DocumentTemplatesView from '@/views/DocumentTemplatesView.vue'
import PortalInvoicesView from '@/views/portal/InvoicesView.vue'
import HrEmployeeDetailView from '@/views/hr/HrEmployeeDetailView.vue'
import { useAuthStore } from '@/stores/auth'

function makeRouter(initialPath) {
  const r = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/trainer/sesi-kelas', component: { template: '<div />' } },
      { path: '/trainer/sesi-kelas/:id', component: ClassSessionView },
      { path: '/hr/karyawan', component: { template: '<div />' } },
      { path: '/hr/karyawan/:id', component: HrEmployeeDetailView },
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
})

describe('Slice 2 QA Fixes', () => {
  it('ClassSessionView menyinkronkan checkbox hadir dengan 4-status absensi', async () => {
    const auth = useAuthStore()
    auth.user = { id: 5, name: 'Trainer A', roles: ['trainer'], permissions: [] }

    getMock.mockImplementation(async (url) => {
      if (url === '/class-sessions/10') return { data: { data: { id: 10, date: '2026-12-02', start_time: '09:00', end_time: '10:30', meeting_no: 1, mode: 'online', is_locked: false, class_group: { name: 'Coding A' }, trainer: { id: 5 } } } }
      if (url === '/class-sessions/10/student-attendances') return { data: { data: [{ student_id: 99, name: 'Hana', is_present: false, note: '' }] } }
      if (url === '/class-sessions/10/absence-notices') return { data: { data: [] } }
      if (url === '/class-sessions/10/student-attendance-statuses') return { data: { data: { 99: { attendance_status: 'alpha' } } } }
      if (url === '/class-sessions/10/trainer-attendance') return { data: { data: null } }
      return { data: { data: [] } }
    })
    putMock.mockResolvedValue({ data: { data: [{ student_id: 99, name: 'Hana', is_present: true, note: '' }] } })

    const r = makeRouter('/trainer/sesi-kelas/10')
    await r.isReady()
    const w = mount(ClassSessionView, { global: { plugins: [r] } })
    await flushPromises()

    const cb = w.find('input[type="checkbox"]')
    await cb.setValue(true)
    const saveBtn = w.findAll('button').find((b) => b.text().includes('Simpan Absensi'))
    await saveBtn.trigger('click')
    await flushPromises()

    expect(putMock).toHaveBeenCalledWith('/class-sessions/10/student-attendances', {
      attendances: [{ student_id: 99, is_present: true, note: null }],
    })
    expect(putMock).toHaveBeenCalledWith('/class-sessions/10/student-attendance-statuses', {
      attendances: [{ student_id: 99, attendance_status: 'hadir', note: null }],
    })
  })

  it('DocumentTemplatesView menampilkan tombol Pratinjau PDF Asli dan mengirim subtitle kosong', async () => {
    getMock.mockResolvedValueOnce({
      data: {
        data: [{
          doc_type: 'payslip', use_global_logo: true, theme_variant: 'classic_navy',
          title: 'SLIP GAJI', subtitle: 'Subjudul Lama', signatory_1_name: 'HR', signatory_1_role: 'Manager',
          show_stamp: true, show_qr: false, show_attendance_section: true, show_sel_section: true, show_project_section: true,
          footer_note: 'Rahasia', signature_1_url: '/storage/ttd.png', stamp_url: '/storage/stempel.png',
        }],
      },
    })
    postMock.mockResolvedValueOnce({ data: { data: {} } })
    getMock.mockResolvedValueOnce({ data: { data: [] } })

    const w = mount(DocumentTemplatesView)
    await flushPromises()

    expect(w.text()).toContain('Pratinjau PDF Asli')
    const inputs = w.findAll('input[type="text"], input:not([type])')
    await inputs[1].setValue('')
    await w.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(postMock).toHaveBeenCalled()
    const fd = postMock.mock.calls[0][1]
    expect(fd.get('subtitle')).toBe('')
  })

  it('Portal InvoicesView menampilkan badge dan banner Refund', async () => {
    getMock.mockResolvedValueOnce({
      data: {
        data: [{
          id: 5, number: 'INV/BDG/202612/0005', student_name: 'Hana', program_name: 'Coding Kids',
          amount: 500000, refunded_amount: 500000, status: 'refunded', due_date: '2026-12-10',
          payments: [], can_pay: false, receipt_available: false,
        }],
        meta: { payment_info: {} },
      },
    })

    const w = mount(PortalInvoicesView)
    await flushPromises()

    expect(w.text()).toContain('Dikembalikan (Refund)')
    expect(w.text()).toContain('Pengembalian dana sebesar')
  })

  it('HrEmployeeDetailView menampilkan field profil lengkap dan peringatan offboarding saat status Resign', async () => {
    const auth = useAuthStore()
    auth.user = { id: 2, name: 'HR Staff', roles: ['hr'], permissions: ['manage employees'] }

    getMock.mockImplementation(async (url) => {
      if (url === '/hr/employees/1') {
        return {
          data: {
            data: {
              id: 1, user_id: 9, employee_code: 'EMP-BDG-0001', employment_type: 'pkwt', employment_status: 'aktif',
              join_date: '2026-10-01', ptkp_status: 'TK/0', work_shift_id: 1,
              user: { id: 9, name: 'Budi', email: 'budi@gmail.com' },
              branch: { id: 1, name: 'Bandung' }, contracts: [], documents: [],
            },
          },
        }
      }
      if (url === '/hr/options') return { data: { data: { branches: [{ id: 1, name: 'Bandung' }], departments: [], positions: [], managers: [{ id: 3, name: 'Pak Dir' }], ptkp_statuses: ['TK/0'] } } }
      return { data: { data: [] } }
    })

    const r = makeRouter('/hr/karyawan/1?tab=edit')
    await r.isReady()
    const w = mount(HrEmployeeDetailView, { global: { plugins: [r] } })
    await flushPromises()

    expect(w.text()).toContain('Atasan Langsung (Manager)')
    expect(w.text()).toContain('Nama Kontak Darurat')
    expect(w.text()).toContain('Alamat Domisili')

    const statusSelect = w.findAll('select').find((s) => s.text().includes('Resign'))
    await statusSelect.setValue('resign')
    expect(w.text()).toContain('Peringatan Offboarding Otomatis')
  })
})
