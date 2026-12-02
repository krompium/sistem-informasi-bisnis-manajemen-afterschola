# Panduan Developer, Arsitektur & Instalasi — After Schola Platform

**Standar Acuan:** ISO/IEC/IEEE 42010, ISO/IEC 25010, dan ISO/IEC 27001
**Cakupan:** Lingkungan pengembangan lokal (Windows, macOS, Linux, Docker), integrasi layanan pihak ketiga, arsitektur & REST API, serta deployment produksi.

---

## 1. Arsitektur & Konvensi Pengembangan

After Schola Platform memisahkan sepenuhnya lapisan antarmuka SPA (`after-schola/frontend/`) dari layanan REST API (`after-schola/`):

* **Backend API-Only:** Seluruh endpoint didaftarkan pada `after-schola/routes/api.php` ber-prefix `/api`. Direktori `resources/views/exports/` khusus digunakan untuk cetak dokumen PDF (Raport 6-Bagian, Sertifikat QR, Kuitansi Pembayaran, dan Slip Gaji).
* **Keamanan & Isolasi Data:** Otorisasi peran (6 peran Sanctum + token terisolasi Portal Siswa) serta isolasi data per cabang dan kepemilikan anak ditegakkan sepenuhnya di lapisan Policy & Query Scope backend. Akses di luar cakupan mengembalikan HTTP `404` atau `403`; token Portal Siswa di endpoint staf/orang tua mengembalikan HTTP `401`.
* **Migrasi Basis Data:** Seluruh skema migrasi termasuk tabel autentikasi dan otorisasi sudah tersedia di repositori. Hindari mempublikasikan ulang migrasi bawaan paket agar tidak terjadi duplikasi tabel.
* **Zona Waktu & Lokalisasi:** Tanggal operasional, batas kehadiran, dan penjadwalan memakai zona waktu `Asia/Jakarta` (WIB).
* **Generator Kode Otomatis:** Seluruh kode master (Cabang, Ruangan, Voucher, Departemen, Jabatan, Shift, Jenis Cuti, NIP Karyawan, Nomor Kontrak Kerja, Template KPI) dihasilkan otomatis melalui layanan `App\Support\CodeGenerator`. Override manual hanya dibuka pada peran Management.
* **Master Lookup:** Tabel `reference_schools` menampung 120+ sekolah SD/SMP/SMA riil dengan pencarian publik (`GET /api/public/reference-schools`) dan penambahan inline anti-duplikat (`POST /api/public/reference-schools`).

---

## 2. Instalasi Lingkungan Lokal (Windows, macOS, Linux, Docker)

### 2.1 Prasyarat Perangkat Lunak
* PHP 8.4+ dengan ekstensi `pdo_mysql`, `mbstring`, `gd`, `zip`, `openssl`, `curl`, `fileinfo`
* Composer 2.7+
* Node.js 20 LTS+ dan npm 10+
* MySQL 8.0+ (charset `utf8mb4`, strict mode aktif)
* `cloudflared` (untuk membuka webhook HTTPS lokal saat menguji pembayaran Midtrans Sandbox secara langsung)

### 2.2 Konfigurasi Backend (`after-schola/.env`)
```env
APP_NAME="After Schola"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
FRONTEND_URL=http://localhost:5173
CORS_ALLOWED_ORIGINS=http://localhost:5173
APP_TIMEZONE=UTC
APP_DISPLAY_TIMEZONE=Asia/Jakarta

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=after_schola
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local

# Email SMTP (1 blok bersih tanpa duplikat)
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.gmail.com
MAIL_PORT=465
MAIL_USERNAME=akun-smtp@example.com
MAIL_PASSWORD=app_password_16_karakter_tanpa_spasi
MAIL_FROM_ADDRESS=akun-smtp@example.com
MAIL_FROM_NAME="After Schola"

# Integrasi Layanan Pihak Ketiga
GOOGLE_AUTH_MODE=live
GOOGLE_CLIENT_ID=isi_client_id_google.apps.googleusercontent.com

TURNSTILE_MODE=live
TURNSTILE_SITE_KEY=isi_site_key_turnstile
TURNSTILE_SECRET_KEY=isi_secret_key_turnstile

MIDTRANS_MODE=sandbox
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_MERCHANT_ID=isi_merchant_id
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxx
MIDTRANS_SERVER_KEY=SB-Mid-server-xxxx
MIDTRANS_SIGNATURE_SECRET_KEY=isi_signature_secret_key

# Layanan Opsional (biarkan default saat belum aktif)
QONTAK_DRIVER=log
GITHUB_WEBHOOK_SECRET=

# Opsional khusus seeder lokal (pola alias +admin, +hr, +ortu, dst.)
DEMO_GMAIL=demo-afterschola@example.com
```

### 2.3 Konfigurasi Frontend (`after-schola/frontend/.env`)
Gunakan alamat IPv4 eksplisit `127.0.0.1` pada lingkungan lokal agar bebas penundaan resolusi IPv6 di sistem operasi desktop:
```env
VITE_API_BASE_URL=http://127.0.0.1:8000/api
```

### 2.4 Menjalankan 3 Terminal Operasional (Mode Live Lokal)
1. **Terminal 1 — Backend API:**
   ```bash
   cd after-schola && php artisan optimize:clear && php artisan serve --host=127.0.0.1 --port=8000
   ```
2. **Terminal 2 — Frontend SPA:**
   ```bash
   cd after-schola/frontend && npm run dev
   ```
3. **Terminal 3 — Cloudflare Tunnel (untuk Webhook Midtrans Sandbox Live):**
   ```bash
   cloudflared tunnel --url http://127.0.0.1:8000
   ```
   *(Gunakan `127.0.0.1:8000`, bukan `localhost:8000`, untuk mencegah kegagalan koneksi IPv6 `[::1]:8000`.)*

---

## 3. Pengaturan Lanjutan Layanan Pihak Ketiga

### 3.1 Google Sign-In (OAuth 2.0)
1. Buka Google Cloud Console → **APIs & Services → OAuth consent screen**, lengkapi identitas aplikasi, lalu ubah status aplikasi ke **Publish App** agar tidak terbatas pada daftar akun uji saja.
2. Buka **Credentials → Create Credentials → OAuth client ID → Web application**.
3. Pada bagian **Authorized JavaScript origins**, daftarkan **kedua** origin berikut untuk pengembangan lokal (serta domain HTTPS untuk produksi):
   * `http://localhost`
   * `http://localhost:5173`
4. Salin **Client ID** ke `GOOGLE_CLIENT_ID` dan atur `GOOGLE_AUTH_MODE=live`.
5. **Verifikasi Koneksi SSL Server:** Pastikan `curl.cainfo` pada `php.ini` mengarah ke berkas `cacert.pem` valid agar verifikasi `id_token` ke endpoint Google berjalan stabil.

### 3.2 Cloudflare Turnstile (Anti-Bot Formulir Publik)
Tersedia dua opsi untuk lingkungan lokal:
* **Opsi A — Kunci Uji Resmi Cloudflare (Paling Cepat untuk Localhost):**
  Pasang `TURNSTILE_MODE=live` dengan `TURNSTILE_SITE_KEY=1x00000000000000000000AA` (atau `3x00000000000000000000FF` untuk tantangan interaktif) dan `TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA`.
* **Opsi B — Widget Produksi / Akun Sendiri:**
  Masuk ke Dashboard Cloudflare → **Application security → Turnstile → Add widget**, masukkan nama widget, tambahkan hostname `localhost` (dan domain produksi pada menu **Hostname Management**), pilih mode *Managed*, lalu salin **Site Key** dan **Secret Key** ke `.env`.

### 3.3 Gmail SMTP (Pengiriman Email Nyata)
1. Aktifkan **2-Step Verification** pada akun Google pengirim.
2. Buat **App Password** 16 karakter pada halaman keamanan akun Google.
3. Masukkan alamat email yang sama pada `MAIL_USERNAME` dan `MAIL_FROM_ADDRESS`, serta App Password (tanpa spasi) pada `MAIL_PASSWORD`. Pastikan hanya terdapat **satu blok konfigurasi** (`MAIL_SCHEME=smtps` + `MAIL_PORT=465`) di `.env`.

### 3.4 Midtrans Payment Gateway (Sandbox & Produksi)
1. Masuk ke Midtrans Dashboard → **Settings → Access Keys**, salin **Merchant ID**, **Client Key**, **Server Key**, serta **Signature Secret Key** ke `MIDTRANS_SIGNATURE_SECRET_KEY`.
2. Masuk ke **Settings → Configuration → Payment Notification URL**, lalu pasang alamat webhook:
   * Lokal: `https://<subdomain-tunnel>.trycloudflare.com/api/webhooks/midtrans` *(perbarui setiap kali tunnel dimulai ulang)*.
   * Produksi: `https://api.domain-anda.id/api/webhooks/midtrans`.
3. **Jaring Pengaman Direct Status Sync:** Selain webhook otomatis, aplikasi juga menyediakan endpoint sinkronisasi langsung (`POST /api/parent/invoices/{id}/checkout/{tx}/sync`) yang memverifikasi status pembayaran langsung ke Midtrans API.

### 3.5 Verifikasi Cepat Konfigurasi Publik
Buka `http://127.0.0.1:8000/api/public/auth-config` di browser dan pastikan respons JSON menampilkan `"google_mode": "live"`, `"turnstile_mode": "live"`, serta kedua kunci publik terisi.

### 3.6 Layanan Opsional
* **WhatsApp Gateway (Mekari Qontak):** Atur `QONTAK_DRIVER=qontak` beserta kredensial API jika integrasi WhatsApp resmi aktif; biarkan `log` untuk pencatatan aman tanpa biaya pesan.
* **Object Storage (S3 / Cloudflare R2):** Konfigurasikan driver disk `s3` untuk penyimpanan terdistribusi skala besar.
* **GitHub Webhook:** Isi `GITHUB_WEBHOOK_SECRET` bila ingin menghubungkan pembaruan commit/PR ke modul Proyek Developer.

---

## 4. Peta Endpoint REST API Utama (`/api`)

| Domain | Endpoint Utama | Otorisasi |
| --- | --- | --- |
| **Autentikasi & Profil** | `GET /public/auth-config`, `POST /login`, `POST /register`, `POST /auth/google`, `POST /forgot-password`, `POST /reset-password`, `GET /me`, `PUT /me/profile`, `POST /me/complete-profile`, `PUT /me/password`, `POST /logout` | Publik / Sanctum |
| **Publik & Master Lookup** | `GET /public/portal-summary`, `GET /public/programs`, `GET /public/programs/{id}`, `GET /public/trial-slots`, `GET/POST /public/reference-schools`, `POST /public/trial-registrations`, `POST /public/trial-waitlists`, `GET /public/certificates/{code}`, `GET /public/portfolio`, `GET /public/articles`, `POST /public/school-partnerships`, `GET /public/careers`, `POST /public/careers/{slug}/apply` | Publik + Rate Limiter |
| **Portal Orang Tua** | `GET/POST /parent/children`, `POST /parent/children/{id}/decision`, `POST /parent/children/{id}/reschedule`, `GET/PUT /parent/children/{id}/registration`, `POST /parent/children/{id}/registration/submit`, `POST /parent/direct-enrollments`, `GET /parent/learning-extras`, `PUT /parent/students/{id}/portal-pin`, `GET /parent/invoices`, `POST /parent/invoices/{id}/apply-voucher`, `POST /parent/invoices/{id}/checkout`, `POST /parent/invoices/{id}/checkout/{tx}/sync`, `GET /parent/invoices/{id}/receipt`, `GET /parent/lms`, `POST /parent/modules/{id}/submissions`, `GET /parent/children/{id}/reports`, `GET /parent/reports/{id}/pdf`, `GET /parent/reports/{id}/certificate/pdf`, `POST /parent/children/{id}/renewal` | Peran `parent` |
| **Portal Belajar Siswa** | `POST /student/login`, `POST /student/logout`, `GET /student/overview`, `POST /student/modules/{id}/submissions` | Token Portal Siswa |
| **Akademik & Trainer** | `CRUD /branches`, `CRUD /branch-rooms`, `CRUD /holidays`, `GET/PUT /makeup-credits`, `CRUD /programs`, `CRUD /trial-slots`, `CRUD /class-groups`, `CRUD /class-sessions`, `POST /enrollments`, `POST /enrollments/{id}/transfer|complete`, `GET/PUT /class-sessions/{id}/student-attendances`, `GET/PUT /class-sessions/{id}/student-attendance-statuses`, `GET/POST /class-sessions/{id}/trainer-attendance`, `POST /class-sessions/{id}/lock`, `CRUD /lms/modules`, `GET /lms/submissions`, `PUT /lms/submissions/{id}/review`, `CRUD /progress-notes`, `CRUD /evaluations`, `POST /progress-reports/{id}/submit|approve|return|reopen`, `GET /trainer/recap`, `CRUD /expo-reports` | Permission & Scope Cabang |
| **Keuangan** | `GET /invoices`, `POST /invoices/{id}/payments`, `POST /payments/{id}/confirm|reject`, `POST /invoices/{id}/void`, `POST /invoices/{id}/refund`, `GET /invoices/{id}/receipt`, `GET /finance/aging`, `GET /finance/income`, `CRUD /vouchers`, `GET/PUT /payment-settings` | Permission Keuangan |
| **SDM (HR) & ESS** | `CRUD /hr/employees`, `POST /hr/employees/sync-users`, `CRUD /hr/departments`, `CRUD /hr/positions`, `CRUD /hr/shifts`, `PUT /hr/branches/{id}/geofence`, `GET /hr/attendances`, `CRUD /hr/leave-types`, `GET/POST /hr/leaves/{id}/approve|reject`, `GET/POST /hr/overtimes/{id}/approve|reject`, `GET/POST /hr/reimbursements/{id}/approve|reject`, `GET/PUT /hr/salary-structures`, `POST /hr/payrolls/generate`, `POST /hr/payrolls/{id}/finalize|mark-paid`, `GET /hr/payroll-items/{id}/pdf`, `GET /hr/payrolls/{id}/export/excel|bank-csv`, `CRUD /hr/kpi-templates`, `CRUD /hr/reviews`, `CRUD /hr/jobs`, `POST /hr/applications/{id}/hire`, `GET /ess/overview`, `POST /ess/clock-in|clock-out`, `POST /ess/leaves|overtimes|reimbursements`, `GET /ess/payslips/{id}/pdf` | Permission HR / Staf ESS |
| **Brand, Template PDF & Sistem** | `GET/POST /brand-settings`, `CRUD /promo-banners`, `GET/POST /document-templates/{docType}`, `GET /document-templates/{docType}/preview-pdf`, `GET/PUT /operational-settings`, `CRUD /hot-issues`, `CRUD /users`, `GET /activity-logs`, `GET /integration-hub/overview`, `POST /webhooks/midtrans` | Permission Sistem |

---

## 5. Deployment Produksi, Keamanan & Backup

1. **Build & Migrasi Produksi:**
   ```bash
   cd after-schola
   composer install --no-dev --optimize-autoloader
   php artisan migrate --force
   php artisan db:seed --class=RoleSeeder --force
   php artisan db:seed --class=ReferenceSchoolSeeder --force
   php artisan storage:link
   php artisan config:cache && php artisan route:cache && php artisan view:cache

   cd frontend
   npm ci && npm run build
   ```
   *(Jangan pernah menjalankan seeder demo di server produksi.)*
2. **Penjadwal (Cron):** Jalankan `* * * * * cd /path/to/after-schola && php artisan schedule:run >> /dev/null 2>&1` untuk pengingat tagihan jatuh tempo otomatis.
3. **Keamanan & UU PDP:** Wajib aktifkan HTTPS (TLS 1.2/1.3), atur `APP_DEBUG=false`, batasi `CORS_ALLOWED_ORIGINS` hanya ke domain resmi, dan pastikan penyimpanan disk lokal privat HR tidak dapat diakses langsung melalui web server.
4. **Backup & Restore:** Jadwalkan `mysqldump --single-transaction` harian beserta pencadangan direktori `storage/app/` setiap pukul 02:00 WIB dengan uji pemulihan berkala setiap bulan.
