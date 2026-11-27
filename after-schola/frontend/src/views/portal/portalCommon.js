// Bantuan tampilan Portal Orang Tua: label tindakan dan warna status.
export const ACTION_LABELS = {
  lihat_hasil: 'Lihat hasil trial',
  daftar: 'Lengkapi pendaftaran',
  perbaiki_data: 'Perbaiki data',
  bayar: 'Bayar invoice',
}

export const STAGE_TONE = {
  menunggu_keputusan: 'bg-secondary-container text-on-secondary-container',
  siap_daftar: 'bg-secondary-container text-on-secondary-container',
  perlu_revisi: 'bg-error-container text-on-error-container',
  menunggu_bayar: 'bg-error-container text-on-error-container',
  aktif: 'bg-primary-fixed text-primary',
  tidak_lanjut: 'bg-surface-container text-on-surface-variant',
  tidak_hadir: 'bg-surface-container text-on-surface-variant',
}

export const toneOf = (stage) => STAGE_TONE[stage] || 'bg-surface-container-high text-on-surface'

// 5-step milestone stages for the visual parent/student journey stepper.
export const JOURNEY_STEPS = [
  { key: 'trial', label: 'Trial', icon: 'rocket_launch' },
  { key: 'evaluasi', label: 'Evaluasi', icon: 'stars' },
  { key: 'daftar', label: 'Daftar', icon: 'assignment' },
  { key: 'bayar', label: 'Bayar', icon: 'payments' },
  { key: 'aktif', label: 'Aktif', icon: 'school' },
]

const STAGE_INDEX = {
  trial_terjadwal: 0,
  tidak_hadir: 0,
  menunggu_keputusan: 1,
  tidak_lanjut: 1,
  siap_daftar: 2,
  menunggu_verifikasi: 2,
  perlu_revisi: 2,
  menunggu_bayar: 3,
  siap_dijadwalkan: 3,
  aktif: 4,
}

export const journeyStepOf = (stage) => STAGE_INDEX[stage] ?? 0

// Kid- and teen-friendly achievement badge based on rubric score percentage.
export function scoreBadge(percentage) {
  if (percentage === null || percentage === undefined || Number.isNaN(percentage)) {
    return { label: 'Menunggu Nilai', icon: 'hourglass_top', cls: 'bg-surface-container text-on-surface-variant' }
  }
  if (percentage >= 85) {
    return { label: 'Bintang Cemerlang', icon: 'workspace_premium', cls: 'bg-amber-100 text-amber-800' }
  }
  if (percentage >= 70) {
    return { label: 'Progres Hebat', icon: 'emoji_events', cls: 'bg-emerald-100 text-emerald-800' }
  }
  if (percentage >= 55) {
    return { label: 'Terus Bertumbuh', icon: 'trending_up', cls: 'bg-blue-100 text-blue-800' }
  }
  return { label: 'Awal yang Baik', icon: 'auto_awesome', cls: 'bg-indigo-100 text-indigo-800' }
}

export const inputCls =
  'w-full rounded-lg border border-outline-variant bg-white px-space-sm py-2.5 font-body-md text-body-md text-on-surface focus:border-primary-container focus:outline-none focus:ring-2 focus:ring-primary/15'
export const labelCls = 'font-label-md text-label-md font-semibold text-on-surface-variant'

export const errMsg = (err, fallback) => {
  const errors = err.response?.data?.errors
  return (errors && Object.values(errors).flat()[0]) || err.response?.data?.message || fallback
}

// Tujuan tombol tindakan tiap anak. Satu tempat supaya dasbor dan detail konsisten.
export function actionTo(child) {
  if (['daftar', 'perbaiki_data'].includes(child.next_action)) return `/portal/anak/${child.id}/pendaftaran`
  if (child.next_action === 'bayar') return '/portal/tagihan'
  return `/portal/anak/${child.id}`
}
