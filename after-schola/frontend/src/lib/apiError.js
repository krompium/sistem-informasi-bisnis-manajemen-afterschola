// Convert an axios error into a clear Indonesian user-facing sentence.
export function apiErrorMessage(err, fallback = 'Terjadi kesalahan. Coba lagi.') {
  const res = err?.response
  if (!res) {
    return 'Tidak dapat terhubung ke server API. Pastikan server backend berjalan lalu coba lagi.'
  }
  if (res.status === 422) {
    const firstErrors = Object.values(res.data?.errors ?? {}).flat().filter(Boolean)
    return firstErrors.join(' ') || res.data?.message || 'Data tidak valid.'
  }
  if (res.status === 403) return 'Anda tidak berwenang melakukan aksi ini.'
  if (res.status === 404) return 'Data tidak ditemukan.'
  if (res.status === 429) return 'Terlalu banyak percobaan. Tunggu beberapa menit lalu coba lagi.'
  if (res.status >= 500) return res.data?.message || 'Terjadi gangguan pada server. Coba lagi beberapa saat.'
  return res.data?.message || fallback
}
