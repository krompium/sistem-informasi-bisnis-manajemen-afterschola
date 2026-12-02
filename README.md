# After Schola Platform

Sistem Informasi Bisnis, Akademik, Keuangan, Sumber Daya Manusia (HR & Payroll), Manajemen Proyek, serta Portal Orang Tua & Siswa terpadu untuk lembaga pendidikan teknologi **After Schola**.

## Arsitektur & Tumpukan Teknologi

| Lapisan | Teknologi |
| --- | --- |
| Backend / REST API | Laravel 13 (PHP 8.4), arsitektur API-First JSON |
| Autentikasi & Otorisasi | Laravel Sanctum (Bearer Token) & Spatie Laravel Permission (RBAC + Isolasi Cabang) |
| Frontend Web | Vue 3 (Composition API), Vite, Pinia, Vue Router, Tailwind CSS |
| Basis Data | MySQL 8.0+ / MariaDB 10.6+ (SQLite in-memory untuk pengujian otomatis) |
| Dokumen & Ekspor | Barryvdh DomPDF (Raport 6-Bagian, Sertifikat QR ISO 18004, Kuitansi, Slip Gaji) & OpenSpout XLSX/CSV |
| Integrasi Pihak Ketiga | Midtrans Snap & Webhook, Google Identity Services (OAuth 2.0), Cloudflare Turnstile, SMTP Email, WhatsApp Gateway |

## 4 Dokumen Resmi Platform

Seluruh dokumentasi disusun secara universal lintas sistem operasi (Windows, macOS, Linux, Docker) mengacu standar **ISO 9001:2015** dan **ISO/IEC/IEEE 26514:2022**:

1. **[README.md](README.md)** — Ringkasan platform, arsitektur, instalasi cepat, dan indeks dokumentasi resmi.
2. **[Panduan Developer & Instalasi (`docs/PANDUAN-DEVELOPER-DAN-INSTALASI.md`)](docs/PANDUAN-DEVELOPER-DAN-INSTALASI.md)** — Instalasi lintas OS, konfigurasi lanjutan pihak ketiga (Google OAuth, Cloudflare Turnstile, SMTP Gmail, Midtrans + Tunnel Webhook & Direct Sync), peta API, deployment produksi, keamanan, dan backup/restore.
3. **[Buku Panduan & SOP Penggunaan (`docs/BUKU-PANDUAN-DAN-SOP-PENGGUNAAN.md`)](docs/BUKU-PANDUAN-DAN-SOP-PENGGUNAAN.md)** — Standar Operasional Prosedur (SOP) bernomor bagi seluruh 6 peran + Portal Siswa, panduan pengisian setiap kolom pada semua formulir modul, glosarium, dan pemecahan masalah mandiri.
4. **[Panduan Uji & Demo Sistem (`docs/PANDUAN-UJI-DAN-DEMO-SISTEM.md`)](docs/PANDUAN-UJI-DAN-DEMO-SISTEM.md)** — Skenario pengujian penerimaan pengguna (UAT) & demonstrasi langsung dari nol mencakup 12 alur operasional pada seluruh 26 modul, variasi jalur cabang/negatif, matriks CRUD, serta log pencatatan temuan.

## Instalasi Cepat (Lintas OS)

### Prasyarat
* PHP `>= 8.4` (ekstensi: `pdo_mysql`, `mbstring`, `gd`, `zip`, `openssl`, `curl`)
* Composer `>= 2.7`
* Node.js `>= 20` & npm `>= 10`
* MySQL 8.0+

### 1. Menyiapkan Backend API (`after-schola/`)
```bash
cd after-schola
composer install
cp .env.example .env
php artisan key:generate
php artisan storage:link
php artisan migrate
php artisan db:seed --class=RoleSeeder
php artisan db:seed --class=ReferenceSchoolSeeder
# Khusus lingkungan demo / staging (jangan dijalankan di produksi):
php artisan db:seed --class=RegularDemoSeeder
php artisan db:seed --class=CommercialShowcaseSeeder
php artisan serve --host=127.0.0.1 --port=8000
```

### 2. Menyiapkan Frontend SPA (`after-schola/frontend/`)
```bash
cd after-schola/frontend
npm install
# Isi .env frontend dengan:
# VITE_API_BASE_URL=http://127.0.0.1:8000/api
npm run dev
```

Buka aplikasi melalui **`http://localhost:5173`**.

### 3. Verifikasi Pengujian Otomatis
```bash
# Pengujian Backend (PHPUnit)
cd after-schola && php artisan test

# Pengujian Frontend (Vitest) & Build Produksi
cd after-schola/frontend && npx vitest run && npm run build
```

---
© After Schola Indonesia. Seluruh hak cipta dilindungi.
