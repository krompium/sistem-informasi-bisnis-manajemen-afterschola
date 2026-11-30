import { defineStore } from 'pinia'
import api from '@/lib/api'

const DEFAULT_BRAND = {
  brand_name: 'AfterSchola',
  tagline: 'Brain-Based Learning Academy',
  primary_color: '#0B2A5B',
  accent_color: '#F8B21B',
  global_logo_url: null,
  office_address: 'Jl. Cisaranten Wetan No.167 A, Kec. Cinambo, Kota Bandung 40294',
  whatsapp_number: '6282338089915',
  support_email: 'halo@afterschola.id',
}

export const useBrandStore = defineStore('brand', {
  state: () => ({
    loaded: false,
    brand: { ...DEFAULT_BRAND },
    banners: [],
  }),
  getters: {
    brandName: (state) => state.brand?.brand_name || 'AfterSchola',
    tagline: (state) => state.brand?.tagline || 'Brain-Based Learning Academy',
    logoUrl: (state) => state.brand?.global_logo_url || null,
    primaryColor: (state) => state.brand?.primary_color || '#0B2A5B',
    accentColor: (state) => state.brand?.accent_color || '#F8B21B',
  },
  actions: {
    applyCssVars() {
      if (typeof document === 'undefined') return
      document.documentElement.style.setProperty('--brand-primary', this.primaryColor)
      document.documentElement.style.setProperty('--brand-accent', this.accentColor)
    },
    applyPayload(payload) {
      if (!payload) return
      this.brand = { ...DEFAULT_BRAND, ...payload }
      this.applyCssVars()
    },
    async load(force = false) {
      if (this.loaded && !force) return
      try {
        const { data } = await api.get('/public/brand')
        if (data?.data?.brand) this.applyPayload(data.data.brand)
        if (Array.isArray(data?.data?.banners)) this.banners = data.data.banners
        this.loaded = true
      } catch {
        this.applyCssVars()
      }
    },
  },
})
