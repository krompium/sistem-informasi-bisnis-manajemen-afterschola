<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
// Public Trial Waitlist (/waitlist) when desired trial slots are full.
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import TurnstileWidget from '@/components/TurnstileWidget.vue'
import PhoneInput from '@/components/PhoneInput.vue'
import SchoolCombobox from '@/components/SchoolCombobox.vue'

const route = useRoute()
const programs = ref([])
const branches = ref([])
const submitting = ref(false)
const done = ref(false)
const error = ref('')
const form = reactive({
  program_id: route.query.program ? Number(route.query.program) : '',
  branch_id: route.query.branch ? Number(route.query.branch) : '',
  child_name: '', education_level: 'sd', origin_school: '',
  parent_name: '', parent_email: '', parent_phone: '', preferred_schedule: '',
  cf_turnstile_response: '',
})
const turnstile = ref(null)
const SCHEDULE_CHIPS = ['Weekday Sore (15:00–18:00)', 'Sabtu Pagi (09:00–12:00)', 'Sabtu Siang (13:00–16:00)', 'Minggu Pagi (09:00–12:00)', 'Online Fleksibel']
const inputCls = 'min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-800'

onMounted(async () => {
  try {
    const { data } = await api.get('/public/portal-summary')
    programs.value = data.data?.programs || []
    branches.value = data.data?.branches || []
  } catch {
    /* fallback empty */
  }
})

async function submit() {
  submitting.value = true
  error.value = ''
  try {
    await api.post('/public/trial-waitlists', { ...form, program_id: Number(form.program_id), branch_id: form.branch_id ? Number(form.branch_id) : null })
    done.value = true
    toast.success('Berhasil masuk daftar tunggu! Tim kami akan menghubungi via WhatsApp.')
  } catch (err) {
    error.value = apiErrorMessage(err, 'Gagal mengirim formulir daftar tunggu.')
    turnstile.value?.reset()
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-slate-50">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-4xl items-center justify-between px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold text-[#0B2A5B]"><BrandLogo size="h-8" />AFTER SCHOLA</RouterLink>
        <div class="flex items-center gap-2">
          <RouterLink to="/daftar-trial" class="hidden text-xs font-bold text-blue-700 hover:underline sm:inline">Cek Jadwal Trial Tersedia</RouterLink>
          <RouterLink to="/" class="inline-flex min-h-[38px] items-center rounded-full border border-slate-200 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50">← Beranda</RouterLink>
        </div>
      </div>
    </header>
    <main class="mx-auto max-w-xl px-4 py-10">
      <div v-if="done" class="rounded-3xl bg-white p-8 text-center shadow-md">
        <span class="material-symbols-outlined text-5xl text-emerald-600">check_circle</span>
        <h1 class="mt-3 text-2xl font-extrabold text-[#0B2A5B]">Anda Masuk Daftar Tunggu!</h1>
        <p class="mt-2 text-sm text-slate-600">Kami memprioritaskan Anda saat slot trial baru dibuka. Notifikasi akan dikirim ke WhatsApp &amp; email Anda.</p>
        <RouterLink to="/" class="mt-5 inline-flex min-h-[44px] items-center rounded-full bg-[#0B2A5B] px-6 text-sm font-bold text-white">Kembali ke Beranda</RouterLink>
      </div>
      <form v-else class="flex flex-col gap-3 rounded-3xl bg-white p-6 shadow-md sm:p-8" @submit.prevent="submit">
        <span class="self-start rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900">Waitlist Prioritas</span>
        <h1 class="text-2xl font-extrabold text-[#0B2A5B]">Masuk Daftar Tunggu Trial</h1>
        <p class="text-sm text-slate-600">Slot kelas yang diinginkan sedang penuh? Tinggalkan kontak Anda agar tim kami segera mengabarkan jadwal baru.</p>
        <p v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>
        <select v-model="form.program_id" required :class="inputCls"><option value="">Pilih Program</option><option v-for="p in programs" :key="p.id" :value="p.id">{{ p.name }}</option></select>
        <select v-model="form.branch_id" :class="inputCls"><option value="">Pilih Cabang (opsional)</option><option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option></select>
        <div class="grid gap-3 sm:grid-cols-2">
          <input v-model="form.child_name" required placeholder="Nama Anak" :class="inputCls" />
          <select v-model="form.education_level" :class="inputCls"><option value="sd">SD</option><option value="smp">SMP</option><option value="sma">SMA</option></select>
        </div>
        <SchoolCombobox v-model="form.origin_school" :education-level="form.education_level" required />
        <div class="grid gap-3 sm:grid-cols-2">
          <input v-model="form.parent_name" required placeholder="Nama Orang Tua" :class="inputCls" />
          <PhoneInput v-model="form.parent_phone" required placeholder="No. WhatsApp (812xxxx)" />
        </div>
        <input v-model="form.parent_email" type="email" required placeholder="Email (Gmail)" :class="inputCls" />
        <div class="flex flex-col gap-1.5">
          <span class="text-xs font-semibold text-slate-600">Pilih Preferensi Jadwal Favorit (Opsional)</span>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="chip in SCHEDULE_CHIPS"
              :key="chip"
              type="button"
              class="rounded-full border px-3 py-1 text-xs font-semibold transition"
              :class="form.preferred_schedule === chip ? 'border-blue-600 bg-blue-50 text-blue-800' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
              @click="form.preferred_schedule = form.preferred_schedule === chip ? '' : chip"
            >
              {{ chip }}
            </button>
          </div>
          <input v-model="form.preferred_schedule" placeholder="Atau tulis preferensi jadwal lainnya..." :class="inputCls" />
        </div>
        <TurnstileWidget ref="turnstile" v-model="form.cf_turnstile_response" />
        <button type="submit" :disabled="submitting" class="mt-2 min-h-[48px] rounded-full bg-[#1D4ED8] px-6 text-sm font-bold text-white hover:bg-blue-700 disabled:opacity-60">
          {{ submitting ? 'Mengirim…' : 'Gabung Daftar Tunggu' }}
        </button>
      </form>
    </main>
  </div>
</template>
