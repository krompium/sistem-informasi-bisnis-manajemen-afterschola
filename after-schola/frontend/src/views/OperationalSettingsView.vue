<script setup>
// Centralized Operational Logic & 3-Tier Trainer Honor Engine (/pengaturan-operasional).
import { computed, onMounted, reactive, ref } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const canPayroll = computed(() => auth.can('manage payroll'))
const canAcademic = computed(() => auth.can('manage classes') || auth.can('review reports') || auth.can('manage programs'))
const canCommerce = computed(() => auth.can('manage invoices') || auth.can('manage programs'))

const tab = ref(canPayroll.value ? 'payroll' : (canAcademic.value ? 'academic' : 'commerce'))
const loading = ref(true)
const saving = ref(false)
const form = reactive({
  default_session_rate_utama: 0,
  default_session_rate_asisten: 0,
  default_session_rate_pengganti: 0,
  online_session_rate_multiplier: 1,
  weekend_session_bonus: 0,
  late_checkin_honor_deduction_pct: 0,
  overtime_divisor_hours: 173,
  overtime_multiplier: 1.5,
  unpaid_leave_workdays_divisor: 22,
  bpjs_kesehatan_cap: 12000000,
  bpjs_jp_cap: 11086300,
  trainer_checkin_max_hours_after_end: 4,
  default_sessions_quota: 8,
  low_quota_alert_threshold: 1,
  makeup_credit_notice_hours: 4,
  makeup_credit_expiry_days: 60,
  max_makeup_credits_per_cycle: 2,
  max_trial_reschedules: 2,
  streak_freeze_on_excused: true,
  report_grade_sb_min: 90,
  report_grade_bsh_min: 75,
  report_grade_mb_min: 60,
  trainer_quick_tags_text: '',
  allow_direct_enrollment: true,
  sibling_min_children: 2,
  allow_partial_refund: true,
  refund_policy_summary: '',
})
const inputCls = 'min-h-[42px] w-full rounded-xl border border-outline-variant bg-white px-3 py-2 text-sm text-on-surface'

async function load() {
  loading.value = true
  try {
    const { data } = await api.get('/operational-settings')
    Object.assign(form, data.data || {})
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memuat pengaturan logika operasional.'))
  } finally {
    loading.value = false
  }
}

async function saveSection(section) {
  saving.value = true
  const payload = section === 'payroll'
    ? {
        default_session_rate_utama: Number(form.default_session_rate_utama || 0),
        default_session_rate_asisten: Number(form.default_session_rate_asisten || 0),
        default_session_rate_pengganti: Number(form.default_session_rate_pengganti || 0),
        online_session_rate_multiplier: Number(form.online_session_rate_multiplier || 1),
        weekend_session_bonus: Number(form.weekend_session_bonus || 0),
        late_checkin_honor_deduction_pct: Number(form.late_checkin_honor_deduction_pct || 0),
        overtime_divisor_hours: Number(form.overtime_divisor_hours || 173),
        overtime_multiplier: Number(form.overtime_multiplier || 1.5),
        unpaid_leave_workdays_divisor: Number(form.unpaid_leave_workdays_divisor || 22),
        bpjs_kesehatan_cap: Number(form.bpjs_kesehatan_cap || 12000000),
        bpjs_jp_cap: Number(form.bpjs_jp_cap || 11086300),
      }
    : section === 'academic'
      ? {
          trainer_checkin_max_hours_after_end: Number(form.trainer_checkin_max_hours_after_end || 4),
          default_sessions_quota: Number(form.default_sessions_quota || 8),
          low_quota_alert_threshold: Number(form.low_quota_alert_threshold || 1),
          makeup_credit_notice_hours: Number(form.makeup_credit_notice_hours || 4),
          makeup_credit_expiry_days: Number(form.makeup_credit_expiry_days || 60),
          max_makeup_credits_per_cycle: Number(form.max_makeup_credits_per_cycle ?? 2),
          max_trial_reschedules: Number(form.max_trial_reschedules || 2),
          streak_freeze_on_excused: !!form.streak_freeze_on_excused,
          report_grade_sb_min: Number(form.report_grade_sb_min || 90),
          report_grade_bsh_min: Number(form.report_grade_bsh_min || 75),
          report_grade_mb_min: Number(form.report_grade_mb_min || 60),
          trainer_quick_tags_text: form.trainer_quick_tags_text,
        }
      : {
          allow_direct_enrollment: !!form.allow_direct_enrollment,
          sibling_min_children: Number(form.sibling_min_children || 2),
          allow_partial_refund: !!form.allow_partial_refund,
          refund_policy_summary: form.refund_policy_summary,
        }

  try {
    const { data } = await api.put('/operational-settings', payload)
    Object.assign(form, data.data || {})
    toast.success('Pengaturan logika operasional tersimpan & tercatat di Audit Log.')
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal menyimpan pengaturan logika.'))
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="flex w-full flex-col gap-space-md pb-space-3xl">
    <div class="pt-space-xl">
      <span class="font-label-sm font-semibold uppercase tracking-widest text-amber-700">Operational Policy Engine</span>
      <h1 class="font-headline-xl text-headline-xl font-bold tracking-tight text-on-surface">Pengaturan Honor Trainer &amp; Logika Operasional</h1>
      <p class="font-body-md text-on-surface-variant">Ubah aturan tarif honor sesi, plafon BPJS, batas D-07, Make-Up Credit, predikat Raport, &amp; kebijakan refund tanpa mengubah kode.</p>
    </div>

    <div class="flex flex-wrap gap-2">
      <button v-if="canPayroll" type="button" :class="['min-h-[42px] rounded-xl px-4 text-xs font-bold', tab === 'payroll' ? 'brand-bg-primary text-white' : 'border border-outline-variant bg-white']" @click="tab = 'payroll'">1. Honor Trainer &amp; Payroll</button>
      <button v-if="canAcademic" type="button" :class="['min-h-[42px] rounded-xl px-4 text-xs font-bold', tab === 'academic' ? 'brand-bg-primary text-white' : 'border border-outline-variant bg-white']" @click="tab = 'academic'">2. Akademik, Absensi &amp; Raport</button>
      <button v-if="canCommerce" type="button" :class="['min-h-[42px] rounded-xl px-4 text-xs font-bold', tab === 'commerce' ? 'brand-bg-primary text-white' : 'border border-outline-variant bg-white']" @click="tab = 'commerce'">3. Pendaftaran, Promo &amp; Refund</button>
    </div>

    <div v-if="loading" class="h-40 animate-pulse rounded-2xl bg-surface-container"></div>

    <form v-else-if="tab === 'payroll' && canPayroll" class="grid gap-3 rounded-2xl border border-stone-200 bg-white p-space-lg text-xs shadow-sm sm:grid-cols-3" @submit.prevent="saveSection('payroll')">
      <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-blue-200 bg-blue-50/70 p-3.5 text-slate-700 sm:col-span-3">
        <div>
          <b class="block text-[#0B2A5B]">Di Mana Pengaturan Honor &amp; Payroll Ini Berlaku Otomatis?</b>
          <p class="mt-0.5">Nilai di bawah ini otomatis dipakai saat HR klik <b>Generate Payroll</b> (untuk menghitung honor sesi trainer bila tarif pribadi di Struktur Gaji = Rp0, bonus weekend, potongan terlambat, lembur, unpaid leave, dan plafon BPJS 2026) serta pada kotak <b>Estimasi Honor Bulan Ini</b> di Portal Karyawan Trainer.</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <RouterLink to="/hr/payroll" class="rounded-lg bg-[#0B2A5B] px-3 py-1.5 font-bold text-white">Buka Payroll &amp; Slip Gaji →</RouterLink>
          <RouterLink to="/ess" class="rounded-lg border border-blue-300 bg-white px-3 py-1.5 font-bold text-blue-800">Lihat Portal Karyawan (ESS)</RouterLink>
        </div>
      </div>
      <label class="font-bold">Tarif Default Sesi Utama (Rp)<input v-model.number="form.default_session_rate_utama" type="number" min="0" :class="inputCls" /></label>
      <label class="font-bold">Tarif Default Asisten (Rp)<input v-model.number="form.default_session_rate_asisten" type="number" min="0" :class="inputCls" /></label>
      <label class="font-bold">Tarif Default Pengganti (Rp)<input v-model.number="form.default_session_rate_pengganti" type="number" min="0" :class="inputCls" /></label>
      <label class="font-bold">Pengali Sesi Online (mis. 0.85 atau 1.0)<input v-model.number="form.online_session_rate_multiplier" type="number" step="0.05" min="0" max="5" :class="inputCls" /></label>
      <label class="font-bold">Bonus Sesi Weekend Sabtu/Minggu (Rp)<input v-model.number="form.weekend_session_bonus" type="number" min="0" :class="inputCls" /></label>
      <label class="font-bold">Potongan Honor Check-In Terlambat (%)<input v-model.number="form.late_checkin_honor_deduction_pct" type="number" step="0.5" min="0" max="100" :class="inputCls" /></label>
      <label class="font-bold">Pembagi Jam Lembur / Bulan<input v-model.number="form.overtime_divisor_hours" type="number" min="1" :class="inputCls" /></label>
      <label class="font-bold">Pengali Upah Lembur<input v-model.number="form.overtime_multiplier" type="number" step="0.1" min="0.5" :class="inputCls" /></label>
      <label class="font-bold">Pembagi Hari Unpaid Leave / Alpha<input v-model.number="form.unpaid_leave_workdays_divisor" type="number" min="1" max="31" :class="inputCls" /></label>
      <label class="font-bold">Plafon BPJS Kesehatan (Rp)<input v-model.number="form.bpjs_kesehatan_cap" type="number" min="100000" :class="inputCls" /></label>
      <label class="font-bold">Plafon BPJS JP (Rp)<input v-model.number="form.bpjs_jp_cap" type="number" min="100000" :class="inputCls" /></label>
      <div class="flex items-end"><button type="submit" :disabled="saving" class="min-h-[42px] w-full rounded-xl brand-bg-primary px-5 text-sm font-bold text-white disabled:opacity-60">Simpan Aturan Honor</button></div>
    </form>

    <form v-else-if="tab === 'academic' && canAcademic" class="grid gap-3 rounded-2xl border border-stone-200 bg-white p-space-lg text-xs shadow-sm sm:grid-cols-3" @submit.prevent="saveSection('academic')">
      <div class="rounded-xl border border-blue-200 bg-blue-50/70 p-3.5 text-slate-700 sm:col-span-3">
        <b class="block text-[#0B2A5B]">Berlaku Otomatis di Modul Akademik &amp; Trainer:</b>
        <p class="mt-0.5">Mengatur batas jam Check-In Trainer, default kuota sesi program, ambang pengingat perpanjangan, batas jam izin untuk Make-Up Credit, maks. reschedule trial, Streak Freeze, predikat Raport 6-Bagian, dan daftar Tag Observasi Cepat Trainer.</p>
      </div>
      <label class="font-bold">Batas Check-In Trainer (Jam pasca sesi)<input v-model.number="form.trainer_checkin_max_hours_after_end" type="number" min="1" max="72" :class="inputCls" /></label>
      <label class="font-bold">Default Kuota Sesi Program<input v-model.number="form.default_sessions_quota" type="number" min="1" max="200" :class="inputCls" /></label>
      <label class="font-bold">Ambang Alert Sisa Kuota Sesi<input v-model.number="form.low_quota_alert_threshold" type="number" min="0" max="20" :class="inputCls" /></label>
      <label class="font-bold">Batas Izin Make-Up Credit (H-Jam)<input v-model.number="form.makeup_credit_notice_hours" type="number" min="0" max="72" :class="inputCls" /></label>
      <label class="font-bold">Masa Berlaku Make-Up Credit (Hari)<input v-model.number="form.makeup_credit_expiry_days" type="number" min="1" max="365" :class="inputCls" /></label>
      <label class="font-bold">Maks. Make-Up Credit / Siklus (0 = Tanpa Batas)<input v-model.number="form.max_makeup_credits_per_cycle" type="number" min="0" max="20" :class="inputCls" /></label>
      <label class="font-bold">Maks. Reschedule Trial Mandiri<input v-model.number="form.max_trial_reschedules" type="number" min="0" max="10" :class="inputCls" /></label>
      <label class="font-bold">Skor Min. Predikat SB (%)<input v-model.number="form.report_grade_sb_min" type="number" min="50" max="100" :class="inputCls" /></label>
      <label class="font-bold">Skor Min. Predikat BSH (%)<input v-model.number="form.report_grade_bsh_min" type="number" min="30" max="99" :class="inputCls" /></label>
      <label class="font-bold">Skor Min. Predikat MB (%)<input v-model.number="form.report_grade_mb_min" type="number" min="1" max="98" :class="inputCls" /></label>
      <label class="flex items-center gap-2 font-bold sm:col-span-3"><input v-model="form.streak_freeze_on_excused" type="checkbox" class="h-4 w-4" /> Aktifkan Streak Freeze saat anak Izin / Sakit resmi</label>
      <label class="font-bold sm:col-span-3">Tag Observasi Cepat Trainer (1 kalimat per baris)<textarea v-model="form.trainer_quick_tags_text" rows="4" :class="inputCls"></textarea></label>
      <div class="sm:col-span-3"><button type="submit" :disabled="saving" class="min-h-[44px] rounded-xl brand-bg-primary px-6 text-sm font-bold text-white disabled:opacity-60">Simpan Aturan Akademik</button></div>
    </form>

    <form v-else-if="tab === 'commerce' && canCommerce" class="flex flex-col gap-3 rounded-2xl border border-stone-200 bg-white p-space-lg text-xs shadow-sm" @submit.prevent="saveSection('commerce')">
      <div class="rounded-xl border border-blue-200 bg-blue-50/70 p-3.5 text-slate-700">
        <b class="block text-[#0B2A5B]">Berlaku Otomatis di Portal Orang Tua &amp; Keuangan:</b>
        <p class="mt-0.5">Mengontrol tombol Daftar Program Langsung (Tanpa Trial) di Portal Orang Tua, syarat jumlah anak pada Voucher Kakak-Beradik, izin Refund Parsial di menu Invoice Keuangan, dan teks kebijakan refund pada Kuitansi PDF.</p>
      </div>
      <label class="flex items-center gap-2 font-bold"><input v-model="form.allow_direct_enrollment" type="checkbox" class="h-4 w-4" /> Izinkan Daftar Program Langsung Tanpa Trial di Portal Orang Tua</label>
      <label class="flex items-center gap-2 font-bold"><input v-model="form.allow_partial_refund" type="checkbox" class="h-4 w-4" /> Izinkan Refund Sebagian (jika nonaktif, Keuangan wajib refund penuh)</label>
      <label class="max-w-xs font-bold">Minimal Anak Unik untuk Voucher Kakak-Beradik<input v-model.number="form.sibling_min_children" type="number" min="1" max="10" :class="inputCls" /></label>
      <label class="font-bold">Ringkasan Kebijakan Refund (Tampil di Kuitansi PDF)<textarea v-model="form.refund_policy_summary" rows="3" :class="inputCls"></textarea></label>
      <div><button type="submit" :disabled="saving" class="min-h-[44px] rounded-xl brand-bg-primary px-6 text-sm font-bold text-white disabled:opacity-60">Simpan Aturan Pendaftaran &amp; Refund</button></div>
    </form>
  </div>
</template>
