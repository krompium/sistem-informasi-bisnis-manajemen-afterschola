// Client-side image compression via HTML5 Canvas so large phone camera photos (>5 MB)
// upload reliably on mobile connections without exceeding backend limits.
export async function compressImage(file, { maxWidth = 1600, quality = 0.82, thresholdBytes = 800 * 1024 } = {}) {
  if (!file || !file.type?.startsWith('image/') || file.size <= thresholdBytes) {
    return file
  }
  if (typeof document === 'undefined' || typeof Image === 'undefined' || typeof URL?.createObjectURL !== 'function') {
    return file
  }

  const objectUrl = URL.createObjectURL(file)
  try {
    const img = await new Promise((resolve, reject) => {
      const el = new Image()
      el.onload = () => resolve(el)
      el.onerror = reject
      el.src = objectUrl
    })

    const scale = img.width > maxWidth ? maxWidth / img.width : 1
    const width = Math.max(1, Math.round(img.width * scale))
    const height = Math.max(1, Math.round(img.height * scale))

    const canvas = document.createElement('canvas')
    canvas.width = width
    canvas.height = height
    const ctx = canvas.getContext('2d')
    if (!ctx) return file

    ctx.drawImage(img, 0, 0, width, height)
    const outputType = file.type === 'image/png' ? 'image/png' : 'image/jpeg'
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, outputType, quality))
    if (!blob || blob.size >= file.size) return file

    const ext = outputType === 'image/png' ? 'png' : 'jpg'
    const base = (file.name || 'upload').replace(/\.[^.]+$/, '')
    return new File([blob], base + '.' + ext, { type: outputType, lastModified: Date.now() })
  } catch {
    return file
  } finally {
    URL.revokeObjectURL(objectUrl)
  }
}

export function formatFileSize(bytes) {
  if (!bytes || bytes < 1024) return String(bytes || 0) + ' B'
  if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB'
  return (bytes / (1024 * 1024)).toFixed(1) + ' MB'
}
