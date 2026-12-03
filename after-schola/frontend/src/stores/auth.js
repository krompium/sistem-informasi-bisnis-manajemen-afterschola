import { defineStore } from 'pinia'
import api, { STORAGE_TOKEN_KEY } from '@/lib/api'

export const useAuthStore = defineStore('auth', {
  state: () => ({
    token: localStorage.getItem(STORAGE_TOKEN_KEY) || null,
    user: null,
    loading: false,
  }),

  getters: {
    isAuthenticated: (state) => !!state.token,
    roles: (state) => state.user?.roles ?? [],
    isManagement: (state) => (state.user?.roles ?? []).includes('management'),
    isTrainer: (state) => (state.user?.roles ?? []).includes('trainer'),
    isDeveloper: (state) => (state.user?.roles ?? []).includes('developer'),
    isParent: (state) => (state.user?.roles ?? []).includes('parent'),
    isFinance: (state) => (state.user?.roles ?? []).includes('finance'),
    isHr: (state) => (state.user?.roles ?? []).includes('hr'),
    hasPassword: (state) => state.user?.has_password !== false,
    hasGoogle: (state) => Boolean(state.user?.has_google),
    needsProfileCompletion: (state) => Boolean(state.user?.needs_profile_completion),
    canAccessManagement: (state) => {
      const roles = state.user?.roles ?? []
      return roles.includes('management') || roles.includes('finance')
    },
    canAccessHr: (state) => {
      const roles = state.user?.roles ?? []
      const perms = state.user?.permissions ?? []
      const hrPerms = ['manage employees', 'manage hr attendance', 'approve leaves', 'manage payroll', 'manage performance', 'manage recruitment']
      return roles.includes('hr') || (roles.includes('management') && hrPerms.some((p) => perms.includes(p)))
    },
    hasAllBranches: (state) => state.user?.branch_scope === 'all',
    permissions: (state) => state.user?.permissions ?? [],
    can: (state) => (perm) => (state.user?.permissions ?? []).includes(perm),
    firstName: (state) => (state.user?.name ? state.user.name.split(' ')[0] : ''),
    homeRoute() {
      if (this.isManagement) return '/management'
      if (this.isFinance) return '/management/invoice'
      if (this.isHr) return '/hr'
      if (this.isDeveloper) return '/developer'
      return this.isParent ? '/portal' : '/trainer'
    },
  },

  actions: {
    setToken(token) {
      this.token = token
      if (token) {
        localStorage.setItem(STORAGE_TOKEN_KEY, token)
      } else {
        localStorage.removeItem(STORAGE_TOKEN_KEY)
      }
    },

    async login(email, password) {
      this.loading = true
      try {
        const { data } = await api.post('/login', {
          email: String(email || '').trim().toLowerCase(),
          password,
          device_name: 'web-spa',
        })
        this.setToken(data.token)
        this.user = data.user
        return data.user
      } finally {
        this.loading = false
      }
    },

    async registerParent(payload) {
      this.loading = true
      try {
        const { data } = await api.post('/register', {
          ...payload,
          email: String(payload?.email || '').trim().toLowerCase(),
          device_name: 'web-spa',
        })
        this.setToken(data.token)
        this.user = data.user
        return data.user
      } finally {
        this.loading = false
      }
    },

    async loginWithGoogle(payload) {
      this.loading = true
      try {
        const { data } = await api.post('/auth/google', { ...payload, device_name: 'google-spa' })
        this.setToken(data.token)
        this.user = data.user
        return data.user
      } finally {
        this.loading = false
      }
    },

    async fetchMe() {
      const { data } = await api.get('/me')
      this.user = data.data ?? data
      return this.user
    },

    async updateProfile(payload) {
      const { data } = await api.put('/me/profile', payload)
      this.user = data.data ?? data
      return this.user
    },

    async completeProfile(payload) {
      this.loading = true
      try {
        const { data } = await api.post('/me/complete-profile', payload)
        this.user = data.data ?? data
        return this.user
      } finally {
        this.loading = false
      }
    },

    async logout() {
      try {
        await api.post('/logout')
      } catch {
        // Ignore; token may already be revoked.
      } finally {
        this.setToken(null)
        this.user = null
      }
    },
  },
})
