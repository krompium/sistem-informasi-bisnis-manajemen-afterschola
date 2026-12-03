<script setup>
// Profile & Account Security (/profil): supports both password change & first-time password creation for Google accounts (M-02).
import { computed, reactive, ref, watch } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { useAuthStore } from '@/stores/auth'
import PhoneInput from '@/components/PhoneInput.vue'

const auth = useAuthStore()

const profile = reactive({
  name: auth.user?.name || '',
  phone: auth.user?.phone || '',
})
const savingProfile = ref(false)
const profileError = ref('')
const profileSaved = ref('')

const pwd = reactive({
  current_password: '',
  password: '',
  password_confirmation: '',
})
const savingPwd = ref(false)
const pwdError = ref('')
const pwdSaved = ref('')

const hasLocalPassword = computed(() => auth.hasPassword)

watch(
  () => auth.user,
  (u) => {
    if (!u) return
    profile.name = u.name || ''
    profile.phone = u.phone || ''
  },
  { immediate: true },
)

async function saveProfile() {
  savingProfile.value = true
  profileError.value = ''
  profileSaved.value = ''
  try {
    await auth.updateProfile({
      name: profile.name.trim(),
      phone: profile.phone ? profile.phone.trim() : null,
    })
    profileSaved.value = 'Profil berhasil diperbarui.'
    toast.success('Profil berhasil diperbarui.')
  } catch (err) {
    profileError.value = apiErrorMessage(err, 'Gagal memperbarui profil.')
  } finally {
    savingProfile.value = false
  }
}

async function savePassword() {
  savingPwd.value = true
  pwdError.value = ''
  pwdSaved.value = ''
  try {
    const payload = hasLocalPassword.value
      ? {
          current_password: pwd.current_password,
          password: pwd.password,
          password_confirmation: pwd.password_confirmation,
        }
      : {
          password: pwd.password,
          password_confirmation: pwd.password_confirmation,
        }

    const { data } = await api.put('/me/password', payload)
    if (data?.user) {
      auth.user = data.user
    } else if (auth.user) {
      auth.user = { ...auth.user, has_password: true }
    }
    pwd.current_password = ''
    pwd.password = ''
    pwd.password_confirmation = ''
    pwdSaved.value = data?.message || 'Password berhasil diperbarui.'
    toast.success(pwdSaved.value)
  } catch (err) {
    pwdError.value = apiErrorMessage(err, 'Gagal memperbarui kata sandi.')
  } finally {
    savingPwd.value = false
  }
}

const inputCls =
  'min-h-[44px] w-full rounded-xl border border-outline-variant bg-white px-space-sm py-2 font-body-md text-on-surface focus:border-primary-container focus:outline-none focus:ring-2 focus:ring-primary/15'
</script>

<template>
  <div class="flex w-full max-w-3xl flex-col gap-space-lg pb-space-3xl">
    <div class="pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-secondary">Pengaturan Akun</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Profil &amp; Keamanan</h1>
      <p class="font-body-md text-body-md text-on-surface-variant">
        Kelola identitas pribadi, nomor WhatsApp aktif, serta kata sandi akun Anda.
      </p>
    </div>

    <!-- Section 1: Data Profil -->
    <section class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <h2 class="font-headline-sm font-bold text-on-surface">Informasi Profil</h2>

      <p v-if="profileError" class="rounded-xl bg-error-container px-space-md py-space-sm text-sm text-on-error-container" role="alert">
        {{ profileError }}
      </p>
      <p v-if="profileSaved" class="rounded-xl bg-emerald-50 px-space-md py-space-sm text-sm font-semibold text-emerald-800" role="status">
        {{ profileSaved }}
      </p>

      <form class="flex flex-col gap-space-md" @submit.prevent="saveProfile">
        <label class="flex flex-col gap-1">
          <span class="font-label-md text-xs font-semibold uppercase tracking-wider text-on-surface-variant">Email Akun</span>
          <input :value="auth.user?.email || ''" type="email" disabled :class="inputCls + ' bg-slate-50 text-slate-500'" />
        </label>

        <label class="flex flex-col gap-1">
          <span class="font-label-md text-xs font-semibold uppercase tracking-wider text-on-surface-variant">Nama Lengkap</span>
          <input v-model="profile.name" type="text" required maxlength="255" :class="inputCls" />
        </label>

        <div class="flex flex-col gap-1">
          <span class="font-label-md text-xs font-semibold uppercase tracking-wider text-on-surface-variant">Nomor WhatsApp / Telepon</span>
          <PhoneInput v-model="profile.phone" />
        </div>

        <div>
          <button
            type="submit"
            :disabled="savingProfile"
            class="min-h-[44px] rounded-xl bg-primary-container px-space-lg py-2.5 font-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 disabled:opacity-60"
          >
            {{ savingProfile ? 'Menyimpan…' : 'Simpan Profil' }}
          </button>
        </div>
      </form>
    </section>

    <!-- Section 2: Buat Kata Sandi Pertama (Google-only) atau Ganti Password -->
    <section class="flex flex-col gap-space-md rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-headline-sm font-bold text-on-surface">
          {{ hasLocalPassword ? 'Ubah Kata Sandi' : 'Buat Kata Sandi Akun' }}
        </h2>
        <span
          v-if="auth.hasGoogle"
          class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-800"
        >
          Terhubung dengan Google
        </span>
      </div>

      <div
        v-if="!hasLocalPassword"
        class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-relaxed text-amber-950"
      >
        <b>Akun Google tanpa kata sandi lokal:</b> Anda belum pernah mengatur kata sandi. Buat kata sandi baru di bawah ini (tanpa perlu kata sandi lama) agar dapat masuk menggunakan <b>Email &amp; Password</b> maupun tombol <b>Google</b>.
      </div>

      <p v-if="pwdError" class="rounded-xl bg-error-container px-space-md py-space-sm text-sm text-on-error-container" role="alert">
        {{ pwdError }}
      </p>
      <p v-if="pwdSaved" class="rounded-xl bg-emerald-50 px-space-md py-space-sm text-sm font-semibold text-emerald-800" role="status">
        {{ pwdSaved }}
      </p>

      <form class="flex flex-col gap-space-md" @submit.prevent="savePassword">
        <label v-if="hasLocalPassword" class="flex flex-col gap-1">
          <span class="font-label-md text-xs font-semibold uppercase tracking-wider text-on-surface-variant">Password Saat Ini</span>
          <input v-model="pwd.current_password" type="password" required autocomplete="current-password" :class="inputCls" />
        </label>

        <label class="flex flex-col gap-1">
          <span class="font-label-md text-xs font-semibold uppercase tracking-wider text-on-surface-variant">Password Baru</span>
          <input v-model="pwd.password" type="password" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter" :class="inputCls" />
        </label>

        <label class="flex flex-col gap-1">
          <span class="font-label-md text-xs font-semibold uppercase tracking-wider text-on-surface-variant">Ulangi Password Baru</span>
          <input v-model="pwd.password_confirmation" type="password" required minlength="8" autocomplete="new-password" :class="inputCls" />
        </label>

        <div>
          <button
            type="submit"
            :disabled="savingPwd"
            class="min-h-[44px] rounded-xl bg-primary-container px-space-lg py-2.5 font-label-lg text-on-primary shadow-sm transition-all hover:opacity-95 disabled:opacity-60"
          >
            {{ savingPwd ? 'Menyimpan…' : (hasLocalPassword ? 'Perbarui Password' : 'Buat Kata Sandi Akun') }}
          </button>
        </div>
      </form>
    </section>
  </div>
</template>
