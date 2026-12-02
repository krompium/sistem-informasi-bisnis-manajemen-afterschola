// Master lookup tables & formatting helpers for After Schola forms (Slice 3).

export const COUNTRY_CODES = [
  { code: '+62', iso: 'ID', label: 'Indonesia (+62)' },
  { code: '+60', iso: 'MY', label: 'Malaysia (+60)' },
  { code: '+65', iso: 'SG', label: 'Singapura (+65)' },
  { code: '+61', iso: 'AU', label: 'Australia (+61)' },
  { code: '+1', iso: 'US', label: 'AS / Kanada (+1)' },
  { code: '+44', iso: 'GB', label: 'Inggris (+44)' },
  { code: '+81', iso: 'JP', label: 'Jepang (+81)' },
  { code: '+82', iso: 'KR', label: 'Korea Selatan (+82)' },
  { code: '+971', iso: 'AE', label: 'UEA (+971)' },
  { code: '+966', iso: 'SA', label: 'Arab Saudi (+966)' },
  { code: '+31', iso: 'NL', label: 'Belanda (+31)' },
  { code: '+49', iso: 'DE', label: 'Jerman (+49)' },
]

export const INDONESIAN_BANKS = [
  'BCA',
  'Bank Mandiri',
  'BRI',
  'BNI',
  'BSI (Bank Syariah Indonesia)',
  'Bank BJB (Bank Jabar Banten)',
  'CIMB Niaga',
  'Bank Danamon',
  'Bank Permata',
  'BTN',
  'Bank OCBC',
  'Bank Panin',
  'Bank Mega',
  'Maybank Indonesia',
  'Bank Sinarmas',
  'Bank DKI',
  'Bank Jateng',
  'Bank Jatim',
  'KB Bank (Bukopin)',
  'Bank Muamalat',
  'Bank DBS Indonesia',
  'Bank UOB Indonesia',
  'Bank HSBC Indonesia',
  'SMBC Indonesia (Jenius)',
  'Bank Jago',
  'SeaBank Indonesia',
  'Blu by BCA Digital',
  'Bank Neo Commerce',
  'Allo Bank',
  'Bank Raya Indonesia',
]

export const GRADES_BY_LEVEL = {
  sd: ['Kelas 1 SD', 'Kelas 2 SD', 'Kelas 3 SD', 'Kelas 4 SD', 'Kelas 5 SD', 'Kelas 6 SD'],
  smp: ['Kelas 7 SMP', 'Kelas 8 SMP', 'Kelas 9 SMP'],
  sma: ['Kelas 10 SMA/SMK', 'Kelas 11 SMA/SMK', 'Kelas 12 SMA/SMK'],
}

export const MONTH_NAMES_ID = [
  { value: '01', label: 'Januari' },
  { value: '02', label: 'Februari' },
  { value: '03', label: 'Maret' },
  { value: '04', label: 'April' },
  { value: '05', label: 'Mei' },
  { value: '06', label: 'Juni' },
  { value: '07', label: 'Juli' },
  { value: '08', label: 'Agustus' },
  { value: '09', label: 'September' },
  { value: '10', label: 'Oktober' },
  { value: '11', label: 'November' },
  { value: '12', label: 'Desember' },
]

export function digitsOnly(value) {
  return String(value || '').replace(/\D+/g, '')
}

/** Parse a stored phone string into { dialCode, localNumber }. */
export function parsePhoneValue(raw) {
  const str = String(raw || '').trim()
  if (!str) return { dialCode: '+62', localNumber: '' }

  const compact = str.replace(/[\s\-()]/g, '')
  const sortedCodes = [...COUNTRY_CODES].sort((a, b) => b.code.length - a.code.length)

  if (compact.startsWith('+')) {
    for (const c of sortedCodes) {
      if (compact.startsWith(c.code)) {
        return { dialCode: c.code, localNumber: digitsOnly(compact.slice(c.code.length)).replace(/^0+/, '') }
      }
    }
  }

  const allDigits = digitsOnly(compact)
  if (allDigits.startsWith('62') && allDigits.length >= 10) {
    return { dialCode: '+62', localNumber: allDigits.slice(2).replace(/^0+/, '') }
  }
  if (allDigits.startsWith('0')) {
    return { dialCode: '+62', localNumber: allDigits.replace(/^0+/, '') }
  }

  return { dialCode: '+62', localNumber: allDigits }
}

/** Combine dialCode + localNumber into clean international format (+62812...). */
export function formatPhoneValue(dialCode, rawLocal) {
  let clean = digitsOnly(rawLocal)
  const dialDigits = digitsOnly(dialCode)
  if (clean.startsWith('0')) {
    clean = clean.replace(/^0+/, '')
  } else if (dialDigits && clean.startsWith(dialDigits) && clean.length >= dialDigits.length + 8) {
    clean = clean.slice(dialDigits.length).replace(/^0+/, '')
  }
  if (!clean) return ''
  return dialCode + clean
}

/** Group 16-digit NIK as XXXX XXXX XXXX XXXX for readability. */
export function formatNikDisplay(raw) {
  const d = digitsOnly(raw).slice(0, 16)
  return d.replace(/(\d{4})(?=\d)/g, '$1 ').trim()
}

/** Format NPWP: 16-digit Coretax (XXXX XXXX XXXX XXXX) or 15-digit legacy (XX.XXX.XXX.X-XXX.XXX). */
export function formatNpwpDisplay(raw) {
  const d = digitsOnly(raw).slice(0, 16)
  if (d.length === 15) {
    return (
      d.slice(0, 2) + '.' +
      d.slice(2, 5) + '.' +
      d.slice(5, 8) + '.' +
      d.slice(8, 9) + '-' +
      d.slice(9, 12) + '.' +
      d.slice(12, 15)
    )
  }
  return d.replace(/(\d{4})(?=\d)/g, '$1 ').trim()
}
