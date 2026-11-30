<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
// Public Privacy Policy page (UU PDP No. 27/2022 compliant, required for Google OAuth / Midtrans / Qontak production review).
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-4xl items-center justify-between px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold text-[#0B2A5B]"><BrandLogo size="h-8" />AFTER SCHOLA</RouterLink>
        <RouterLink to="/syarat-ketentuan" class="text-sm font-semibold text-blue-700 hover:underline">Syarat &amp; Ketentuan</RouterLink>
      </div>
    </header>
    <main class="mx-auto max-w-4xl px-4 py-10">
      <article class="flex flex-col gap-5 rounded-3xl bg-white p-6 shadow-sm sm:p-10">
        <div>
          <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700">Kepatuhan UU PDP No. 27 Tahun 2022</span>
          <h1 class="mt-2 text-3xl font-extrabold text-[#0B2A5B]">Kebijakan Privasi</h1>
          <p class="mt-1 text-xs text-slate-500">Terakhir diperbarui: November 2026 • Berlaku untuk seluruh layanan website &amp; Portal After Schola.</p>
        </div>
        <section class="space-y-2 text-sm leading-relaxed text-slate-700">
          <h2 class="text-base font-bold text-[#0B2A5B]">1. Data Pribadi yang Kami Kumpulkan</h2>
          <p>After Schola mengumpulkan data yang diperlukan untuk penyelenggaraan pendidikan afterschool: identitas orang tua/wali (nama, email, nomor WhatsApp), data peserta didik (nama, jenjang, asal sekolah, kehadiran, catatan progres, hasil evaluasi/raport), serta riwayat transaksi pembayaran. Untuk pelamar karir dan karyawan, kami memproses data kepegawaian sesuai peraturan ketenagakerjaan Indonesia.</p>
        </section>
        <section class="space-y-2 text-sm leading-relaxed text-slate-700">
          <h2 class="text-base font-bold text-[#0B2A5B]">2. Perlindungan Data Anak</h2>
          <p>Sesuai Pasal 25 UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP), pemrosesan data peserta didik di bawah umur hanya dilakukan atas persetujuan eksplisit orang tua atau wali sah yang tercatat pada saat pendaftaran. Data anak tidak pernah dijual atau dibagikan untuk kepentingan iklan pihak ketiga.</p>
        </section>
        <section class="space-y-2 text-sm leading-relaxed text-slate-700">
          <h2 class="text-base font-bold text-[#0B2A5B]">3. Integrasi Pihak Ketiga</h2>
          <p>Kami hanya meneruskan data minimum yang dibutuhkan ke mitra resmi tersertifikasi: <b>Google OAuth</b> (autentikasi akun Gmail), <b>Midtrans</b> (pemrosesan pembayaran QRIS/Virtual Account), <b>Resend</b> (email transaksional), dan <b>Mekari Qontak</b> (notifikasi WhatsApp resmi).</p>
        </section>
        <section class="space-y-2 text-sm leading-relaxed text-slate-700">
          <h2 class="text-base font-bold text-[#0B2A5B]">4. Keamanan, Retensi &amp; Hak Subjek Data</h2>
          <p>Seluruh akses data diisolasi ketat berdasarkan peran dan cabang. Orang tua berhak mengakses, memperbarui, atau mengajukan penghapusan data pribadi melalui email resmi <b>privacy@afterschola.id</b> atau menghubungi admin cabang kami.</p>
        </section>
      </article>
    </main>
  </div>
</template>
