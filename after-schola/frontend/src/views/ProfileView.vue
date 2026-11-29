<script setup>
// Account self-service page (ORT-15): update own name/phone and change password for all roles.
import { reactive, ref, watch } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

const profile = reactive({
  name: auth.user?.name || '',
  phone: auth.user?.phone || '',
})
const savingProfile = ref(false)
const profileError = ref('')

const pwd = reactive({
  current_password: '',
  password: '',
  password_confirmation: '',
})
const showPwd = ref(false)
const savingPwd = ref(false)
const pwdError = ref('')

watch(
  () => auth.user,
  (u) => {
    if (!u) return
    profile.name = u.name || ''
    profile.phone = u.phone || ''
  },
  { immediate: true },
)

const inputCls =
  'min-h-[44px] w-full rounded-xl border border-outline-variant bg-white px-space-sm py-2.5 font-body-md text-body-md text-on-surface focus:border-primary-container focus:outline-none focus:ring-2 focus:ring-primary/15'
const labelCls = 'font-label-md text-label-md font-semibold text-on-surface-variant'

async function saveProfile() {
  savingProfile.value = true
  profileError.value = ''
  try {
    await auth.updateProfile({
      name: profile.name.trim(),
      phone: profile.phone.trim() || null,
    })
    toast.success('Profil berhasil diperbarui.')
  } catch (err) {
    profileError.value = apiErrorMessage(err, 'Gagal menyimpan profil.')
  } finally {
    savingProfile.value = false
  }
}

async function savePassword() {
  savingPwd.value = true
  pwdError.value = ''
  try {
    await api.put('/me/password', { ...pwd })
    Object.assign(pwd, { current_password: '', password: '', password_confirmation: '' })
    toast.success('Password berhasil diperbarui. Sesi perangkat lain telah dikeluarkan.')
  } catch (err) {
    pwdError.value = apiErrorMessage(err, 'Gagal memperbarui password.')
  } finally {
    savingPwd.value = false
  }
}
</script>

<template>
  <div class="mx-auto flex w-full max-w-2xl flex-col gap-space-md pb-space-3xl">
    <div class="flex flex-col gap-space-2xs pt-space-xl">
      <span class="font-label-sm text-label-sm font-semibold uppercase tracking-widest text-secondary">Pengaturan Akun</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Profil &amp; Keamanan</h1>
      <p class="font-body-md text-body-md text-on-surface-variant">Perbarui nama, nomor kontak, atau ganti kata sandi akun Anda.</p>
    </div>

    <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <div class="flex items-center gap-space-xs">
        <span class="material-symbols-outlined text-primary" aria-hidden="true">person</span>
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Data Profil</h2>
      </div>

      <form class="flex flex-col gap-space-sm" @submit.prevent="saveProfile">
        <label class="flex flex-col gap-1">
          <span :class="labelCls">Email akun</span>
          <input :value="auth.user?.email || ''" type="email" disabled class="min-h-[44px] w-full rounded-xl border border-outline-variant bg-surface-container-low px-space-sm py-2.5 font-body-md text-body-md text-on-surface-variant" />
        </label>
        <label class="flex flex-col gap-1">
          <span :class="labelCls">Nama lengkap</span>
          <input v-model="profile.name" type="text" required maxlength="255" :class="inputCls" />
        </label>
        <label class="flex flex-col gap-1">
          <span :class="labelCls">Nomor HP / WhatsApp</span>
          <input v-model="profile.phone" type="tel" maxlength="30" placeholder="0812-3456-7890" :class="inputCls" />
        </label>

        <p v-if="profileError" class="rounded-lg bg-error-container px-space-sm py-2 font-body-sm text-on-error-container" role="alert">{{ profileError }}</p>

        <div>
          <button type="submit" :disabled="savingProfile" class="min-h-[44px] rounded-xl bg-primary-container px-space-lg py-2.5 font-label-lg text-label-lg text-on-primary shadow-sm hover:opacity-95 disabled:opacity-60">
            {{ savingProfile ? 'Menyimpan…' : 'Simpan profil' }}
          </button>
        </div>
      </form>
    </section>

    <section class="flex flex-col gap-space-sm rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <div class="flex items-center justify-between gap-space-xs">
        <div class="flex items-center gap-space-xs">
          <span class="material-symbols-outlined text-primary" aria-hidden="true">lock</span>
          <h2 class="font-headline-sm text-headline-sm font-bold text-on-surface">Ganti Password</h2>
        </div>
        <button type="button" class="min-h-[40px] rounded-lg px-2 font-label-md text-label-md font-semibold text-primary hover:bg-surface-container-low" @click="showPwd = !showPwd">
          {{ showPwd ? 'Sembunyikan' : 'Tampilkan' }}
        </button>
      </div>

      <form class="flex flex-col gap-space-sm" @submit.prevent="savePassword">
        <label class="flex flex-col gap-1">
          <span :class="labelCls">Password saat ini</span>
          <input v-model="pwd.current_password" :type="showPwd ? 'text' : 'password'" required autocomplete="current-password" :class="inputCls" />
        </label>
        <label class="flex flex-col gap-1">
          <span :class="labelCls">Password baru (minimal 8 karakter)</span>
          <input v-model="pwd.password" :type="showPwd ? 'text' : 'password'" required minlength="8" autocomplete="new-password" :class="inputCls" />
        </label>
        <label class="flex flex-col gap-1">
          <span :class="labelCls">Ulangi password baru</span>
          <input v-model="pwd.password_confirmation" :type="showPwd ? 'text' : 'password'" required minlength="8" autocomplete="new-password" :class="inputCls" />
        </label>

        <p v-if="pwdError" class="rounded-lg bg-error-container px-space-sm py-2 font-body-sm text-on-error-container" role="alert">{{ pwdError }}</p>

        <div>
          <button type="submit" :disabled="savingPwd" class="min-h-[44px] rounded-xl border border-outline-variant bg-white px-space-lg py-2.5 font-label-lg text-label-lg text-on-surface hover:bg-surface-container-low disabled:opacity-60">
            {{ savingPwd ? 'Memperbarui…' : 'Perbarui password' }}
          </button>
        </div>
      </form>
    </section>
  </div>
</template>
