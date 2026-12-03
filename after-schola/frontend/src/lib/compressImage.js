/**
 * Client-side Canvas image compressor for modern smartphone camera uploads (> 1.5 MB).
 * Safely returns non-image files (e.g. PDF) or already-small files unchanged.
 */
export async function compressImageFile(file, options = {}) {
  if (!file || typeof file !== 'object') return file
  const maxBytes = options.maxBytes ?? 1_500_000
  const maxDim = options.maxDim ?? 1600
  const quality = options.quality ?? 0.82

  const mime = String(file.type || '').toLowerCase()
  const isCompressibleImage = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'].includes(mime)
  if (!isCompressibleImage || (typeof file.size === 'number' && file.size <= maxBytes)) {
    return file
  }
  if (typeof document === 'undefined' || typeof URL === 'undefined' || typeof URL.createObjectURL !== 'function') {
    return file
  }

  try {
    const objectUrl = URL.createObjectURL(file)
    try {
      const img = await new Promise((resolve, reject) => {
        const el = new Image()
        el.onload = () => resolve(el)
        el.onerror = reject
        el.src = objectUrl
      })

      let width = img.naturalWidth || img.width
      let height = img.naturalHeight || img.height
      if (!width || !height) return file

      if (width > maxDim || height > maxDim) {
        const ratio = Math.min(maxDim / width, maxDim / height)
        width = Math.max(1, Math.round(width * ratio))
        height = Math.max(1, Math.round(height * ratio))
      }

      const canvas = document.createElement('canvas')
      canvas.width = width
      canvas.height = height
      const ctx = canvas.getContext('2d')
      if (!ctx) return file

      ctx.fillStyle = '#FFFFFF'
      ctx.fillRect(0, 0, width, height)
      ctx.drawImage(img, 0, 0, width, height)

      const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality))
      if (!blob || blob.size >= file.size) return file

      const baseName = String(file.name || 'photo').replace(/\.[^.]+$/, '')
      return new File([blob], baseName + '.jpg', { type: 'image/jpeg', lastModified: Date.now() })
    } finally {
      URL.revokeObjectURL(objectUrl)
    }
  } catch {
    return file
  }
}
