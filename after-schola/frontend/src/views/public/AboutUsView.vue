<script setup>
import BrandLogo from '@/components/BrandLogo.vue'
// Public About Us page (/tentang-kami).
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-2 font-extrabold text-[#0B2A5B]"><BrandLogo size="h-8" />AFTER SCHOLA</RouterLink>
        <div class="flex items-center gap-3">
          <RouterLink to="/program" class="text-sm font-semibold text-slate-600 hover:text-blue-700">Program</RouterLink>
          <RouterLink to="/daftar-trial" class="rounded-full bg-[#1D4ED8] px-4 py-2 text-xs font-bold text-white">Coba Gratis</RouterLink>
        </div>
      </div>
    </header>
    <main class="mx-auto max-w-4xl px-4 py-10">
      <article class="flex flex-col gap-6 rounded-3xl bg-white p-6 shadow-sm sm:p-10">
        <div>
          <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900">Tentang After Schola</span>
          <h1 class="mt-2 text-3xl font-extrabold text-[#0B2A5B]">Menyiapkan Generasi Kreator Teknologi Indonesia</h1>
        </div>
        <p class="text-sm leading-relaxed text-slate-700">
          After Schola adalah akademi pendidikan nonformal untuk anak dan remaja jenjang SD, SMP, hingga SMA. Kami memadukan pembelajaran berbasis proyek (project-based learning) di bidang Coding, Robotika &amp; IoT, Bahasa Inggris, dan Public Speaking dengan sistem pelaporan digital transparan bagi orang tua.
        </p>
        <div class="grid gap-4 sm:grid-cols-3">
          <div class="rounded-2xl bg-blue-50/70 p-4"><h2 class="font-bold text-[#0B2A5B]">Kurikulum Bertingkat</h2><p class="mt-1 text-xs text-slate-600">Setiap siswa melangkah terstruktur dari pengenalan logika hingga merancang proyek karya nyata.</p></div>
          <div class="rounded-2xl bg-amber-50/70 p-4"><h2 class="font-bold text-[#0B2A5B]">Mentor Praktisi</h2><p class="mt-1 text-xs text-slate-600">Trainer terseleksi melalui tahapan micro-teaching dan dievaluasi kinerjanya secara berkala.</p></div>
          <div class="rounded-2xl bg-emerald-50/70 p-4"><h2 class="font-bold text-[#0B2A5B]">Portal Orang Tua</h2><p class="mt-1 text-xs text-slate-600">Transparansi penuh jadwal, kehadiran, catatan mingguan, raport radar kompetensi, dan sertifikat QR.</p></div>
        </div>
        <div class="border-t border-slate-100 pt-4 text-xs text-slate-500">
          Kantor Pusat: Jl. Cisaranten Wetan No.167 A, Kec. Cinambo, Kota Bandung, Jawa Barat 40294.
        </div>
      </article>
    </main>
  </div>
</template>
