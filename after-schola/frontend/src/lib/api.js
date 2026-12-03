import axios from 'axios'

const STORAGE_TOKEN_KEY = 'as_token'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || 'http://127.0.0.1:8000/api',
  timeout: 30000,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

api.interceptors.request.use((config) => {
  const token = localStorage.getItem(STORAGE_TOKEN_KEY)
  if (token) {
    config.headers.Authorization = 'Bearer ' + token
  }

  // DEF-04 FIX: Let the browser set multipart/form-data with exact boundary for all FormData uploads.
  if (typeof FormData !== 'undefined' && config.data instanceof FormData) {
    if (typeof config.headers?.delete === 'function') {
      config.headers.delete('Content-Type')
      config.headers.delete('content-type')
    } else if (config.headers) {
      delete config.headers['Content-Type']
      delete config.headers['content-type']
    }
  }

  return config
})

api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response && error.response.status === 401) {
      localStorage.removeItem(STORAGE_TOKEN_KEY)
      const path = window.location.pathname
      const authPages = ['/login', '/daftar', '/forgot-password', '/reset-password', '/masuk-siswa']
      if (!authPages.includes(path)) {
        const currentFull = path + window.location.search
        const target = currentFull && currentFull !== '/'
          ? '/login?redirect=' + encodeURIComponent(currentFull)
          : '/login'
        window.location.assign(target)
      }
    }
    return Promise.reject(error)
  },
)

// MF-06: Synchronize logout across open browser tabs immediately.
if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
  window.addEventListener('storage', (event) => {
    if (event.key === STORAGE_TOKEN_KEY && !event.newValue && event.oldValue) {
      const path = window.location.pathname
      const publicPrefixes = ['/login', '/daftar', '/program', '/karya', '/blog', '/karir', '/waitlist', '/kemitraan-sekolah', '/masuk-siswa', '/siswa', '/verifikasi-sertifikat']
      const isPublic = path === '/' || publicPrefixes.some((p) => path.startsWith(p))
      if (!isPublic) {
        window.location.assign('/login?reason=session_ended')
      }
    }
  })
}

export { STORAGE_TOKEN_KEY }
export default api
