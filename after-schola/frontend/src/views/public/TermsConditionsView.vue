<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
// Public Terms & Conditions page (required for Midtrans & Google OAuth live production approval).
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-4xl items-center justify-between px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold text-[#0B2A5B]"><BrandLogo size="h-8" />AFTER SCHOLA</RouterLink>
        <RouterLink to="/kebijakan-privasi" class="text-sm font-semibold text-blue-700 hover:underline">Kebijakan Privasi</RouterLink>
      </div>
    </header>
    <main class="mx-auto max-w-4xl px-4 py-10">
      <article class="flex flex-col gap-5 rounded-3xl bg-white p-6 shadow-sm sm:p-10">
        <div>
          <h1 class="text-3xl font-extrabold text-[#0B2A5B]">Syarat &amp; Ketentuan Layanan</h1>
          <p class="mt-1 text-xs text-slate-500">Terakhir diperbarui: November 2026 • After Schola Indonesia</p>
        </div>
        <section class="space-y-2 text-sm leading-relaxed text-slate-700">
          <h2 class="text-base font-bold text-[#0B2A5B]">1. Pendaftaran &amp; Kelas Trial</h2>
          <p>Sesi trial gratis tersedia sesuai kapasitas kursi di masing-masing cabang/kelas online. Penempatan level resmi ditentukan berdasarkan hasil evaluasi trial agar anak belajar sesuai tahap perkembangannya.</p>
        </section>
        <section class="space-y-2 text-sm leading-relaxed text-slate-700">
          <h2 class="text-base font-bold text-[#0B2A5B]">2. Biaya Program, Pembayaran &amp; Pembatalan</h2>
          <p>Tagihan (invoice) diterbitkan setelah verifikasi pendaftaran dengan batas jatuh tempo yang tertera pada tagihan. Pembayaran dapat dilakukan melalui QRIS, Virtual Account (Midtrans), atau transfer bank resmi. Pengajuan pengembalian dana (refund) hanya dapat diproses sebelum sesi kelas pertama dimulai sesuai kebijakan cabang.</p>
        </section>
        <section class="space-y-2 text-sm leading-relaxed text-slate-700">
          <h2 class="text-base font-bold text-[#0B2A5B]">3. Kehadiran, Izin &amp; Sertifikat Digital</h2>
          <p>Orang tua dapat memberitahukan ketidakhadiran anak melalui fitur Izin Tidak Hadir di Portal Orang Tua sebelum kelas dimulai. Raport perkembangan dan sertifikat digital ber-QR diterbitkan pada akhir periode pembelajaran setelah ditinjau oleh Koordinator Akademik.</p>
        </section>
      </article>
    </main>
  </div>
</template>
