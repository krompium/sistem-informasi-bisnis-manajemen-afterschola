import { mount, flushPromises } from '@vue/test-utils'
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

import PhoneInput from '@/components/PhoneInput.vue'
import SchoolCombobox from '@/components/SchoolCombobox.vue'
import BankSelect from '@/components/BankSelect.vue'
import IdNumberInput from '@/components/IdNumberInput.vue'
import GradeSelect from '@/components/GradeSelect.vue'
import PeriodMonthPicker from '@/components/PeriodMonthPicker.vue'

beforeEach(() => {
  getMock.mockReset()
  postMock.mockReset()
})

describe('Slice 3: Standardized Form Components & Master Lookup', () => {
  it('PhoneInput menormalisasi nomor lokal 08xx ke +62 dan mendukung ganti kode negara', async () => {
    const w = mount(PhoneInput, { props: { modelValue: '' } })
    await w.find('input[type="tel"]').setValue('081234567890')
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['+6281234567890'])

    await w.find('select').setValue('+65')
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['+6581234567890'])
  })

  it('SchoolCombobox mencari reference_schools sesuai jenjang dan mendukung tambah sekolah baru inline', async () => {
    getMock.mockResolvedValue({ data: { data: [{ id: 1, name: 'SDN 035 Soka', education_level: 'sd', district: 'Sumur Bandung' }] } })
    postMock.mockResolvedValue({ data: { data: { id: 99, name: 'SD Harapan Cisaranten', education_level: 'sd', district: 'Cinambo' }, created: true } })

    const w = mount(SchoolCombobox, { props: { modelValue: '', educationLevel: 'sd' } })
    await w.find('input').trigger('focus')
    await flushPromises()

    expect(getMock).toHaveBeenCalledWith('/public/reference-schools', {
      params: { q: undefined, education_level: 'sd', limit: 20 },
    })
    expect(w.text()).toContain('SDN 035 Soka')

    // Ketik sekolah baru yang belum ada -> klik tombol tambah inline
    await w.setProps({ modelValue: 'SD Harapan Cisaranten' })
    const addBtn = w.findAll('button').find((b) => b.text().includes('Tambah "SD Harapan Cisaranten"'))
    expect(addBtn).toBeTruthy()
    await addBtn.trigger('click')
    await flushPromises()

    expect(postMock).toHaveBeenCalledWith('/public/reference-schools', {
      name: 'SD Harapan Cisaranten',
      education_level: 'sd',
      city: 'Kota Bandung',
    })
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['SD Harapan Cisaranten'])
  })

  it('BankSelect memuat daftar Bank Indonesia & opsi Bank Lainnya manual', async () => {
    const w = mount(BankSelect, { props: { modelValue: '' } })
    expect(w.text()).toContain('Bank BJB')
    await w.find('select').setValue('BCA')
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['BCA'])

    await w.find('select').setValue('__OTHER__')
    await w.find('input[type="text"]').setValue('Bank Daerah Khusus')
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['Bank Daerah Khusus'])
  })

  it('IdNumberInput memformat NIK 16 digit dan menyediakan tombol Samakan dengan NIK untuk NPWP Coretax', async () => {
    const nikW = mount(IdNumberInput, { props: { modelValue: '3273012304950001', kind: 'nik' } })
    expect(nikW.find('input').element.value).toBe('3273 0123 0495 0001')
    expect(nikW.text()).toContain('16/16')

    const npwpW = mount(IdNumberInput, {
      props: { modelValue: '', kind: 'npwp', syncNikValue: '3273012304950001' },
    })
    const syncBtn = npwpW.find('button')
    expect(syncBtn.text()).toContain('Samakan dengan NIK')
    await syncBtn.trigger('click')
    expect(npwpW.emitted('update:modelValue').at(-1)).toEqual(['3273012304950001'])
  })

  it('GradeSelect memfilter pilihan kelas sesuai jenjang SD/SMP/SMA', async () => {
    const w = mount(GradeSelect, { props: { modelValue: '', educationLevel: 'smp' } })
    expect(w.text()).toContain('Kelas 7 SMP')
    expect(w.text()).toContain('Kelas 9 SMP')
    expect(w.text()).not.toContain('Kelas 1 SD')

    await w.find('select').setValue('Kelas 8 SMP')
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['Kelas 8 SMP'])
  })

  it('PeriodMonthPicker menghasilkan format YYYY-MM saat bulan atau tahun diubah', async () => {
    const w = mount(PeriodMonthPicker, { props: { modelValue: '2026-11' } })
    const selects = w.findAll('select')
    await selects[0].setValue('12')
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['2026-12'])
  })
})
