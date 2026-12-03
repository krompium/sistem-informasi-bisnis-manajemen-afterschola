// Convert an axios error into a clear Indonesian user-facing sentence (handles 422, 429 Retry-After & structured codes).
export function apiErrorMessage(err, fallback = 'Terjadi kesalahan. Coba lagi.') {
  const res = err?.response
  if (!res) {
    return 'Tidak dapat terhubung ke server API. Pastikan server backend berjalan lalu coba lagi.'
  }
  if (res.status === 422) {
    if (res.data?.code && res.data?.message) {
      return res.data.message
    }
    const firstErrors = Object.values(res.data?.errors ?? {}).flat().filter(Boolean)
    return firstErrors.join(' ') || res.data?.message || 'Data tidak valid.'
  }
  if (res.status === 403) return res.data?.message || 'Anda tidak berwenang melakukan aksi ini.'
  if (res.status === 404) return 'Data tidak ditemukan.'
  if (res.status === 429) {
    const retryAfter = Number(res.headers?.['retry-after'] || res.data?.retry_after || 0)
    if (Number.isFinite(retryAfter) && retryAfter > 0) {
      return 'Terlalu banyak percobaan. Silakan tunggu ' + Math.ceil(retryAfter) + ' detik lalu coba lagi.'
    }
    return 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.'
  }
  if (res.status >= 500) return res.data?.message || 'Terjadi gangguan pada server. Coba lagi beberapa saat.'
  return res.data?.message || fallback
}
