<script setup>
// Friendly 403 page shown when a logged-in user visits a route outside their assigned permissions.
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
</script>

<template>
  <div class="mx-auto flex min-h-[60vh] max-w-md flex-col items-center justify-center py-space-2xl text-center">
    <div class="mb-space-md flex h-16 w-16 items-center justify-center rounded-3xl bg-amber-100 text-amber-700">
      <span class="material-symbols-outlined text-4xl" aria-hidden="true">lock_person</span>
    </div>
    <h1 class="font-headline-lg text-headline-lg font-bold text-on-surface">Akses tidak tersedia</h1>
    <p class="mt-space-xs font-body-md text-body-md text-on-surface-variant">
      Akun Anda belum memiliki izin untuk membuka halaman ini. Hubungi admin sistem bila Anda memerlukan akses.
    </p>
    <RouterLink
      :to="auth.homeRoute"
      class="mt-space-lg inline-flex min-h-[44px] items-center gap-1.5 rounded-xl bg-primary-container px-space-lg py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm hover:opacity-95"
    >
      <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
      <span>Kembali ke Beranda</span>
    </RouterLink>
  </div>
</template>
