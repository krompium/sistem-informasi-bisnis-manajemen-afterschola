# Panduan Pengujian Penerimaan Pengguna (UAT) & Demonstrasi Live — After Schola Platform

**Standar Acuan:** ISO/IEC/IEEE 29119 (*Software Testing*)
**Prinsip Utama:** Pengujian dan demonstrasi wajib mencakup **pembuatan, pengubahan, dan penghapusan/pengarsipan data secara langsung dari nol (*live from-scratch*)** pada seluruh **12 alur operasional (26 modul)**, lengkap dengan skenario utama, skenario variasi/cabang, serta skenario negatif keamanan (`422`/`404`/`403`/`401`).

---

## 1. Persiapan Lingkungan Uji & Akun Simulasi

1. Pastikan 3 layanan berjalan: Backend API (`http://127.0.0.1:8000`), Frontend SPA (`http://localhost:5173`), dan Cloudflare Tunnel yang terhubung ke Midtrans Sandbox Notification URL.
2. Pastikan `http://127.0.0.1:8000/api/public/auth-config` mengembalikan mode `live` untuk Google Sign-In dan Turnstile.
3. Siapkan 2 jendela browser berbeda (mode normal & mode penyamaran) serta perangkat uji lebar **360 px** (DevTools Mobile) untuk layar Publik, Orang Tua, Siswa, dan Trainer.

### Daftar Akun Simulasi Lokal *(Kata sandi default: `password`)*
*Pada lingkungan lokal/staging, seeder membentuk akun berbasis alias dari variabel `DEMO_GMAIL` serta akun simulasi lokal:*

| Peran | Pola Akun Alias Email | Akun Simulasi Lokal |
| --- | --- | --- |
| **Management (Pusat)** | `<user>+admin@<domain>` | `admin@demo.id` |
| **Management (Koordinator Cabang)** | `<user>+koordinator@<domain>` | `koordinator@demo.id` |
| **Keuangan (Finance)** | `<user>+keuangan@<domain>` | `keuangan@demo.id` |
| **SDM (HR Pusat / Cabang)** | `<user>+hr@<domain>` | `hr@demo.id` / `hr.bdg@demo.id` |
| **Trainer** | `<user>+trainer@<domain>` | `trainer1@demo.id` |
| **Developer** | `<user>+dev@<domain>` | `dev@demo.id` |
| **Orang Tua** | `<user>+ortu@<domain>` | `ortu10@demo.id` |
| **Siswa (Portal PIN)** | Kode: `AS-STD-0001` atau `AS-STD-0099` | PIN: `123456` |

---

## 2. 12 Alur Operasional Live dari Nol (26 Modul)

### Alur 1 — Eksplorasi Publik, Pencari Program & Kemitraan B2B *(Modul 1, 2, 3)*
* **Jalur Utama (Data Baru):** Buka `/` (360 px & desktop) → buka `/program`, filter jenjang & mode → buka `/program/:id` → buka `/kemitraan-sekolah`, pilih sekolah dari combobox, isi WhatsApp berkode negara, kirim proposal → verifikasi muncul di `/management/kemitraan-blog` lalu ubah status ke *Contacted* & tambah artikel blog baru.
* **Variasi:** Buka `/blog` dan `/karya`, pastikan artikel draft tidak tampil ke publik.
* **Negatif:** Kirim form kemitraan tanpa menyelesaikan Turnstile → ditolak `422` dan widget otomatis reset.

### Alur 2 — Guided Wizard Daftar Trial 4 Tahap, Waitlist & Reschedule *(Modul 4, 5)*
* **Jalur Utama (Data Baru):** Buka `/daftar-trial` → Tahap 1: pilih SD, isi anak baru, pilih kelas, tambahkan sekolah baru secara inline di combobox → Tahap 2: pilih program & slot tersedia → Tahap 3: isi kontak orang tua baru (atau Google) → Tahap 4: centang UU PDP & Turnstile → kirim → unduh `.ics` & cek email atur kata sandi.
* **Variasi:** (a) Buka `/waitlist`, pilih chip jadwal favorit & daftar tunggu → tindak lanjuti di `/management/calon`. (b) Login Orang Tua → lakukan **Jadwal Ulang Trial** di Detail Anak.
* **Negatif:** Daftar trial ulang dengan email yang sudah ada → tampil pesan spesifik + tombol masuk portal (`422`).

### Alur 3 — Google Sign-In Lintas Peran & Onboarding Gmail Baru *(Modul 6)*
* **Jalur Utama:** Klik tombol resmi Google di `/login` dengan akun Gmail baru → otomatis masuk `/lengkapi-profil` → isi WhatsApp berkode negara + pilih tujuan pertama + centang UU PDP → diarahkan ke tujuan pilihan.
* **Variasi:** Login Gmail memakai email yang terdaftar pada peran staf (Management/HR/Keuangan/Trainer/Developer) → langsung masuk dashboard peran aslinya tanpa gerbang lengkapi profil.
* **Negatif:** Coba buka `/portal` sebelum menyelesaikan `/lengkapi-profil` → ditahan di halaman lengkapi profil. Matikan API sementara → tombol Google menampilkan kotak peringatan & tombol muat ulang (tidak pernah membuka modal mock).

### Alur 4 — Guided Wizard Daftar Program Langsung, Voucher & Midtrans Live *(Modul 7, 8)*
* **Jalur Utama (Data Baru):** Buka `/daftar-program` → Tahap 1: pilih program & cabang → Tahap 2: pilih anak terdaftar (multi-program) atau anak baru → Tahap 3: masuk akun Orang Tua → Tahap 4: pasang kode promo `EARLYBIRD10`, terbitkan tagihan, selesaikan pembayaran **Midtrans Sandbox** (QRIS/VA) → verifikasi pelunasan otomatis via webhook/sync → unduh **Kuitansi PDF** (verifikasi TTD & Stempel).
* **Variasi:** Uji kode `BEASISWA100` (nominal Rp 0 otomatis lunas instan).
* **Negatif:** Uji kode `SIBLING20` pada akun Orang Tua yang hanya memiliki 1 anak unik → ditolak `422`.

### Alur 5 — Evaluasi Trial, Keputusan Ortu, Pendaftaran Resmi & Verifikasi *(Modul 9, 10)*
* **Jalur Utama:** Trainer menilai peserta trial baru di `/trainer/evaluasi-trial` + rekomendasi level → Orang Tua memilih **Lanjutkan Program** di Detail Anak → melengkapi formulir Pendaftaran Resmi (kelas & combobox sekolah) lalu kirim → Staf memverifikasi di `/management/verifikasi-pendaftaran` → invoice otomatis terbit.
* **Variasi:** Staf meminta revisi dengan catatan wajib → Orang Tua memperbaiki & kirim ulang; atau Orang Tua memilih *Tidak Lanjut* → tersimpan di Leads.
* **Negatif:** Akses pendaftaran anak milik orang tua lain → `404`.

### Alur 6 — Keuangan: Transfer Manual, Void, Refund & Laporan Pemasukan *(Modul 11, 12)*
* **Jalur Utama:** Orang Tua unggah bukti transfer manual di `/portal/tagihan` → Keuangan mengonfirmasi lunas di `/management/invoice` → Keuangan memproses **Refund Parsial** → cek riwayat Credit Note, cek potongan **Pemasukan Bersih** di `/management/laporan-pemasukan`, dan cek badge **Refund** di Portal Orang Tua.
* **Variasi:** Tolak bukti transfer dengan alasan wajib; batalkan (void) invoice belum lunas; ekspor Excel & PDF pemasukan.
* **Negatif:** Nonaktifkan *Izinkan Refund Sebagian* di `/pengaturan-operasional` lalu coba refund parsial → ditolak `422`. Akses `/management/cabang` dari akun Keuangan → `403`.

### Alur 7 — Kelas, Penempatan, Pindah Kelas, Ruangan Lab, Libur & Sesi Berulang *(Modul 13, 14, 15)*
* **Jalur Utama:** Koordinator membuat kelas baru di `/management/kelas`, menambah ruangan lab baru (kode otomatis) & hari libur baru di `/management/ruangan-libur`, menempatkan siswa lunas di `/management/penempatan`, lalu membuat sesi berulang melewati hari libur di `/management/jadwal-kelas`.
* **Variasi:** Pindahkan siswa aktif ke kelas level berikutnya (*Pindah / Naik Level*) dan luluskan siswa (*Selesaikan*).
* **Negatif:** Tempatkan siswa pada kelas penuh atau buat dua sesi jam bentrok untuk trainer/ruangan yang sama → ditolak `422`. Koordinator Cabang Bandung mencoba mengubah kelas Cabang Jakarta → `404`.

### Alur 8 — Operasional Trainer: Check-In, Absensi 4-Status, Izin Ortu & Make-Up *(Modul 16, 17)*
* **Jalur Utama (360 px):** Orang Tua mengajukan izin sakit pada sesi mendatang di `/portal/jadwal` (kredit Make-Up terbuat otomatis) → Trainer membuka `/trainer/jadwal` & `/trainer/sesi-kelas/:id`, melakukan Check-In (foto + GPS), menerapkan badge izin ortu, menyinkronkan checkbox & 4-status absensi, menyimpan, dan **Mengunci Sesi** → cek `/trainer/rekap` & unduh Excel.
* **Variasi:** Koordinator menjadwalkan kredit Make-Up di `/management/ruangan-libur` dan Trainer mencatat `/trainer/laporan-ekspo`.
* **Negatif:** Trainer mencoba mengubah absensi setelah sesi dikunci → ditolak `422`; check-in *online* mengirim GPS → ditolak `422`.

### Alur 9 — LMS, Portal Belajar Siswa PIN & Galeri Karya Terkurasi *(Modul 18, 19)*
* **Jalur Utama:** Trainer membuat modul LMS baru di `/trainer/lms-tugas` (+ slide PDF & starter kit) → Orang Tua mengaktifkan PIN 6 angka di `/portal` → Siswa login di `/masuk-siswa`, mengganti avatar, membuka materi/video/slide, dan mengumpulkan proyek → Trainer menilai (status *Perlu Revisi* lalu *Dinilai*) → Trainer mencatat progres karya → Koordinator menayangkan karya ke `/karya`.
* **Variasi:** Orang Tua menonaktifkan PIN siswa → sesi Portal Siswa langsung terputus.
* **Negatif:** Token Portal Siswa (`std_...`) mencoba mengakses `/api/parent/invoices` → ditolak `401`.

### Alur 10 — Evaluasi Berkala, Raport 6-Bagian PDF, Sertifikat QR & Perpanjangan *(Modul 20, 21)*
* **Jalur Utama:** Trainer membuat evaluasi periode `YYYY-MM` di `/trainer/evaluasi-siswa`, mengisi rubrik, dan mengajukan tinjau → Koordinator menyetujui di `/management/raport` → Orang Tua mengunduh **Raport PDF** & **Sertifikat QR PDF** → pindai/buka `/verifikasi-sertifikat/:code` tanpa login → Orang Tua mengajukan **Perpanjangan** (invoice baru terbit otomatis).
* **Variasi:** Koordinator mengembalikan raport (*Return*) untuk revisi, atau membuka kembali (*Reopen*) raport terkirim dengan alasan wajib.
* **Negatif:** Kode sertifikat acak di `/verifikasi-sertifikat/INVALID` → tampil status tidak ditemukan (`404`).

### Alur 11 — SDM (HR), Absensi Geofence, Cuti Bentrok, Payroll Indonesia, KPI & ATS *(Modul 22, 23, 24)*
* **Jalur Utama:** HR menambah Departemen, Jabatan, Shift Kerja, dan Jenis Cuti tanpa mengetik kode manual → menambah pelamar karir di `/karir` → memproses hingga **1-Klik Hire** di `/hr/rekrutmen` → mengedit profil karyawan (NIK/NPWP Coretax + Bank Indonesia + shift + kontak darurat) di `/hr/karyawan/:id?tab=edit` → staf melakukan clock-in GPS, ajukan cuti (cek peringatan bentrok mengajar), lembur, & reimbursement di `/ess` → HR membuat & memfinalisasi Payroll `YYYY-MM` di `/hr/payroll` → unduh Slip Gaji PDF (di HR & ESS), Excel, & CSV Bank → finalisasi penilaian KPI di `/hr/kinerja`.
* **Variasi:** Buat Payroll jenis *THR Pro-rata* & *Rekonsiliasi Desember*; ubah status karyawan uji ke *Resign* → verifikasi akun login langsung nonaktif (auto-offboarding).
* **Negatif:** Clock-in *onsite* di luar radius geofence → ditolak `422`; HR Cabang Bandung mengakses karyawan/payroll Cabang Jakarta → `404`.

### Alur 12 — Brand Global, Studio Template PDF, Policy Engine, Proyek & Audit Log *(Modul 25, 26)*
* **Jalur Utama:** Management memperbarui Logo Global & Banner Promosi (+ poster & PDF) di `/management/brand-cms` → unggah TTD & Stempel PNG pada `/template-dokumen` lalu klik **Pratinjau PDF Asli** → ubah tarif honor sesi & aturan operasional di `/pengaturan-operasional` → buat Hot Issue baru di `/management/hot-issue` → Developer mengelola task, checklist, dependensi Gantt, dan lampiran PDF di `/developer/proyek` → verifikasi seluruh perubahan tercatat di `/management/audit-log` dan `/management/komunikasi`.
* **Negatif:** HR mencoba mengakses/mengubah template Kuitansi Keuangan di `/api/document-templates/receipt` → ditolak `403`.

---

## 3. Matriks Pelacakan CRUD & Log Temuan (UAT Sign-Off)

| Alur | Modul Tercakup | Create | Read | Update | Delete / Arsip | Keamanan (401/403/404/422) | Status | Catatan / ID Defect |
| :-: | :--- | :-: | :-: | :-: | :-: | :-: | :-: | :--- |
| 01 | Katalog, Kemitraan B2B, Blog | [ ] | [ ] | [ ] | [ ] | [ ] | PENDING | |
| 02 | Wizard Trial 4 Tahap, Waitlist, Reschedule | [ ] | [ ] | [ ] | [ ] | [ ] | PENDING | |
| 03 | Google Sign-In 6 Role & Onboarding | [ ] | [ ] | [ ] | — | [ ] | PENDING | |
| 04 | Wizard Daftar Langsung, Voucher, Midtrans | [ ] | [ ] | [ ] | [ ] | [ ] | PENDING | |
| 05 | Evaluasi Trial, Keputusan, Verifikasi | [ ] | [ ] | [ ] | — | [ ] | PENDING | |
| 06 | Keuangan, Transfer, Void, Refund, Laporan | [ ] | [ ] | [ ] | [ ] | [ ] | PENDING | |
| 07 | Kelas, Penempatan, Ruangan, Libur, Jadwal | [ ] | [ ] | [ ] | [ ] | [ ] | PENDING | |
| 08 | Check-In Trainer, Absensi 4-Status, Make-Up | [ ] | [ ] | [ ] | — | [ ] | PENDING | |
| 09 | LMS, Portal Siswa PIN, Kurasi Karya | [ ] | [ ] | [ ] | [ ] | [ ] | PENDING | |
| 10 | Evaluasi, Raport PDF, Sertifikat QR, Perpanjang | [ ] | [ ] | [ ] | — | [ ] | PENDING | |
| 11 | HR, Geofence, Cuti, Payroll, KPI, ATS, ESS | [ ] | [ ] | [ ] | [ ] | [ ] | PENDING | |
| 12 | Brand CMS, Template PDF, Policy, Proyek, Audit | [ ] | [ ] | [ ] | [ ] | [ ] | PENDING | |

### Template Defect Log
| ID | Tanggal | Alur / URL | Peran | Deskripsi Masalah | Tingkat (BUG/ERROR/FAIL) | Status (OPEN/FIXED/PASS) |
| --- | --- | --- | --- | --- | --- | --- |
| DEF-001 | | | | | | |
