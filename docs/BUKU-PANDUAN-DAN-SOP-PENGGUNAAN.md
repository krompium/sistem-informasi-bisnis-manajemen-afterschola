# Buku Panduan & Standar Operasional Prosedur (SOP) — After Schola Platform

**Standar Acuan:** ISO 9001:2015 (*Quality Management Systems*) & ISO/IEC/IEEE 26514:2022 (*User Documentation*)
**Pengguna Sasaran:** Calon Orang Tua/Publik, Orang Tua, Siswa, Trainer, Tim Keuangan, Tim SDM (HR), Management/Koordinator, dan Tim Developer.

---

## 1. Glosarium Istilah

| Istilah | Definisi |
| --- | --- |
| **Trial Gratis** | Sesi pengenalan kelas berkapasitas terbatas bagi calon siswa sebelum memutuskan mendaftar program reguler. |
| **Daftar Program Langsung** | Jalur pendaftaran langsung tanpa sesi trial yang menerbitkan invoice siap bayar via Midtrans secara instan. |
| **Waitlist** | Daftar tunggu prioritas apabila seluruh kursi jadwal trial suatu program sedang terisi penuh. |
| **Kuota Sesi** | Jumlah jatah pertemuan belajar dalam satu paket pendaftaran; berkurang otomatis setiap kali sesi kelas dikunci. |
| **Make-Up Class Credit** | Hak kelas pengganti otomatis bagi siswa yang mengajukan izin/sakit resmi sebelum batas jam kebijakan lembaga. |
| **Streak Freeze** | Mekanisme pembekuan rekor hadir beruntun siswa ketika berhalangan hadir dengan status Izin atau Sakit resmi. |
| **Portal Siswa (PIN)** | Ruang belajar mandiri khusus anak (`/masuk-siswa`) memakai Kode Siswa + PIN 6 angka tanpa akses data tagihan. |
| **ESS (Portal Karyawan)** | Layanan mandiri karyawan & trainer (`/ess`) untuk absensi harian GPS, cuti, lembur, reimbursement, slip gaji, dan KPI. |
| **PPh 21 TER / PMK 168** | Skema pemotongan pajak penghasilan bulanan berdasarkan Tarif Efektif Rata-Rata serta rekonsiliasi masa pajak akhir. |
| **NPWP 16 Digit (Coretax)** | Format NPWP Orang Pribadi WNI yang disamakan dengan 16 digit NIK sesuai kebijakan perpajakan nasional. |
| **Credit Note / Refund** | Pencatatan pengembalian dana penuh atau sebagian atas invoice lunas yang otomatis mengurangi Pemasukan Bersih. |

---

## 2. SOP Operasional Per Peran

### SOP-01: Pendaftaran Trial Gratis 4 Tahap (Publik — `/daftar-trial`)
* **Pelaku:** Calon Orang Tua / Wali.
* **Prasyarat:** Koneksi internet aktif dan alamat email/WhatsApp aktif.
* **Langkah:**
  1. Buka beranda lalu klik **Daftar Trial Gratis** (atau pilih slot langsung dari halaman detail program).
  2. **Tahap 1 (Profil Siswa):** Pilih kartu jenjang (SD/SMP/SMA), isi nama lengkap anak, pilih kelas saat ini, lalu pilih asal sekolah dari katalog pencarian sekolah (atau klik *Tambah sekolah baru* secara inline bila belum terdaftar).
  3. **Tahap 2 (Program & Jadwal):** Pilih program yang sesuai jenjang anak, kemudian pilih salah satu kartu jadwal trial yang masih memiliki sisa kursi. Jika penuh, gunakan pintasan **Gabung Waitlist**.
  4. **Tahap 3 (Kontak Orang Tua):** Gunakan tombol **Isi Otomatis dengan Google** atau isi nama lengkap, email aktif, dan nomor WhatsApp berkode negara.
  5. **Tahap 4 (Konfirmasi & UU PDP):** Periksa ringkasan seluruh isian (klik *Ubah* jika ada koreksi), centang persetujuan Kebijakan Privasi UU PDP, selesaikan verifikasi keamanan, lalu klik **Kunci Jadwal Trial Gratis**.
* **Output & SLA:** Kursi trial terkunci real-time, email konfirmasi & tautan atur kata sandi terkirim otomatis (< 2 menit), serta tersedia berkas pengingat kalender `.ics`.

### SOP-02: Pendaftaran Program Langsung & Pembayaran Instan (Publik/Ortu — `/daftar-program`)
* **Pelaku:** Orang Tua / Wali.
* **Prasyarat:** Akun Gmail atau email aktif.
* **Langkah:**
  1. **Tahap 1:** Pilih program belajar (harga & kuota sesi tampil transparan) serta lokasi cabang.
  2. **Tahap 2:** Pilih anak yang sudah terdaftar (untuk mengambil multi-program) atau isi data anak baru.
  3. **Tahap 3:** Masuk/daftar instan menggunakan **Google Sign-In** (pendaftar Gmail baru melengkapi WhatsApp & UU PDP di tempat) atau menggunakan email & kata sandi.
  4. **Tahap 4:** Masukkan kode promo/voucher (opsional), centang persetujuan, klik **Terbitkan Tagihan**, pilih metode Midtrans (QRIS / Virtual Account / GoPay), lalu selesaikan pembayaran.
* **Output & SLA:** Invoice terbit instan, status otomatis berubah **Lunas** sesaat setelah penyelesaian Midtrans (< 1 menit), Kuitansi PDF siap diunduh, dan siswa masuk antrean Penempatan Kelas.

### SOP-03: Masuk dengan Google (Gmail) & Onboarding (`/login`, `/daftar`, `/lengkapi-profil`)
* **Pelaku:** Seluruh 6 Peran Pengguna.
* **Langkah:**
  1. Klik tombol resmi **Google Sign-In** pada halaman Login atau Daftar.
  2. Jika email sudah terdaftar pada peran staf (Management, Keuangan, HR, Trainer, Developer) atau Orang Tua lama, sistem langsung mengarahkan ke dashboard peran terkait.
  3. Jika email Gmail baru belum terdaftar, sistem membuat akun Orang Tua dan mengarahkan ke `/lengkapi-profil` untuk melengkapi Nomor WhatsApp berkode negara, memilih tujuan pertama (*Trial Gratis*, *Daftar Program Langsung*, atau *Portal Orang Tua*), dan menyetujui UU PDP.

### SOP-04: Pemantauan Portal Orang Tua & Aktivasi Portal Siswa (`/portal`, `/masuk-siswa`)
* **Pelaku:** Orang Tua & Siswa.
* **Langkah:**
  1. Pada `/portal`, pantau kartu status anak, progres kuota sesi, dan kredit *Make-Up Class*.
  2. Untuk mengaktifkan **Portal Belajar Anak**, salin Kode Siswa (mis. `AS-STD-0001`), masukkan PIN 6 angka, lalu klik **Aktifkan PIN** (dapat diubah atau dinonaktifkan kapan saja).
  3. Pada `/portal/jadwal`, ajukan **Izin Tidak Hadir** sebelum batas jam kebijakan agar anak menerima *Make-Up Class Credit* otomatis.
  4. Pada `/portal/materi` atau `/siswa`, buka materi/video/slide PDF/starter kit dan kumpulkan tautan atau berkas proyek.
  5. Pada `/portal/anak/:id/raport`, unduh **Raport 6-Bagian PDF** dan **Sertifikat Pencapaian QR PDF**.

### SOP-05: Operasional Mengajar Trainer (`/trainer` & `/ess`)
* **Pelaku:** Trainer / Pengajar.
* **SLA:** Check-in dilakukan pada hari sesi hingga maksimal batas jam pasca-sesi sesuai kebijakan operasional; absensi siswa dikunci pada hari yang sama.
* **Langkah:**
  1. Buka `/trainer/jadwal` atau `/trainer/sesi-kelas`, pilih sesi aktif.
  2. Lakukan **Check-In Saya** (foto + lokasi GPS untuk sesi *onsite*; tangkapan layar untuk sesi *online*).
  3. Catat **Absensi Siswa 4-Status** (*Hadir / Izin / Sakit / Alpha*; klik **Terapkan** jika muncul badge izin dari orang tua), simpan tautan ruang kelas online bila perlu, lalu klik **Simpan Absensi** dan **Kunci**.
  4. Isi **Catatan Progres** (+ foto/link karya siswa) dan nilai pengumpulan **Tugas LMS** (status *Dinilai* atau *Perlu Revisi*) di `/trainer/lms-tugas`.
  5. Isi **Evaluasi Siswa** per periode `YYYY-MM` di `/trainer/evaluasi-siswa` lalu klik **Ajukan Tinjau** ke Koordinator.
  6. Catat kegiatan ekspo sekolah mitra di `/trainer/laporan-ekspo` dan pantau kehadiran harian, cuti, lembur, reimbursement, serta estimasi honor di `/ess`.

### SOP-06: Keuangan, Pembayaran, Refund & Laporan (`/management/invoice`)
* **Pelaku:** Tim Keuangan (Finance).
* **SLA:** Verifikasi bukti transfer manual maksimal 4 jam kerja.
* **Langkah:**
  1. Filter tagihan di `/management/invoice` (*Semua*, *Belum Lunas*, *Lunas*, *Refund*, *Dibatalkan*).
  2. Periksa bukti transfer manual lalu klik **Konfirmasi** (lunas + notifikasi otomatis) atau **Tolak** dengan alasan wajib.
  3. Untuk pengembalian dana atas invoice Lunas, klik **Refund / Pengembalian**, isi nominal (penuh atau parsial sesuai kebijakan), metode, referensi, dan alasan wajib.
  4. Pantau piutang jatuh tempo di `/management/umur-piutang` dan pemasukan Bruto/Refund/Neto di `/management/laporan-pemasukan`.
  5. Atur tanda tangan dan stempel Kuitansi PDF pada `/template-dokumen` lalu uji menggunakan tombol **Pratinjau PDF Asli**.

### SOP-07: Manajemen SDM (HR), Payroll & ATS (`/hr`)
* **Pelaku:** Tim HR.
* **Langkah:**
  1. Kelola struktur organisasi di `/hr/organisasi` dan shift/geofence cabang di `/hr/absensi` (seluruh kode dibuat otomatis).
  2. Kelola data pegawai di `/hr/karyawan` (gunakan **Sinkronkan Akun Staf** bila ada user baru). Klik **Edit Profil** untuk memperbarui NIK/NPWP 16 digit, Bank Indonesia, PTKP, shift, atasan, kontak darurat, atau status kerja (status *Resign/Terminated* otomatis menonaktifkan akun login).
  3. Proses persetujuan cuti (perhatikan peringatan bentrok jadwal mengajar trainer), lembur, dan reimbursement.
  4. Pada `/hr/payroll`, atur struktur gaji/tarif mengajar, pilih periode `YYYY-MM` dan jenis run (*Reguler TER*, *Rekonsiliasi Desember*, atau *THR Pro-rata*), klik **Hitung & Buat Draft Payroll**, koreksi bila perlu, lalu **Finalisasi & Terbitkan Slip** serta unduh Excel/CSV Transfer Bank.
  5. Proses pelamar karir di `/hr/rekrutmen` hingga **1-Klik Hire**, dan kelola template Slip Gaji PDF di `/template-dokumen`.

### SOP-08: Tata Kelola Akademik, Brand, Kebijakan & Proyek (Management & Developer)
* **Management:** Mengelola slot trial, leads/waitlist, verifikasi pendaftaran, penempatan & pindah kelas (`/management/penempatan`), generator sesi berulang melewati hari libur (`/management/jadwal-kelas`), ruangan & kredit Make-Up (`/management/ruangan-libur`), tinjauan raport & kurasi galeri karya, voucher promo, **Brand Global & CMS Studio** (`/management/brand-cms`), **Aturan Honor & Logika Operasional** (`/pengaturan-operasional`), Hot Issue, dan Audit Log.
* **Developer:** Mengelola proyek dan tugas pada Kanban, Kalender, dan Diagram Gantt lengkap dengan checklist, dependensi antar tugas, serta lampiran dokumentasi (`/developer`).

---

## 3. Panduan Pengisian Setiap Kolom Formulir Utama

| Formulir / Modul | Daftar Kolom, Format & Aturan Pengisian |
| --- | --- |
| **Daftar Trial Gratis (`/daftar-trial`)** | **Jenjang (`*`):** pilih SD/SMP/SMA. **Nama Calon Siswa (`*`):** nama lengkap anak. **Kelas (Opsional):** pilih Kelas 1–12 sesuai jenjang. **Asal Sekolah (`*`):** cari dari daftar sekolah atau klik *Tambah sekolah baru*. **Program & Jadwal (`*`):** pilih program & slot tersedia. **Nama, Email, WhatsApp Orang Tua (`*`):** nomor telepon berkode negara (otomatis membersihkan awalan `0`). **Persetujuan UU PDP (`*`):** wajib dicentang. |
| **Daftar Program Langsung (`/daftar-program`)** | **Program & Cabang (`*`):** pilih paket & lokasi cabang. **Siswa (`*`):** pilih anak terdaftar (multi-program) atau isi Nama, Jenjang, Kelas, dan Asal Sekolah anak baru. **Akun Orang Tua (`*`):** login Gmail atau isi data akun baru (sandi minimal 8 karakter). **Kode Promo (Opsional):** kode voucher aktif. **Metode Midtrans (`*`):** QRIS / VA BCA / VA BNI / Mandiri Bill / GoPay. |
| **Pendaftaran Resmi Anak (`/portal/anak/:id/pendaftaran`)** | **Data Anak:** Nama Lengkap (`*`), Tanggal Lahir (format tanggal), Asal Sekolah (combobox), Kelas (pilihan sesuai jenjang). **Data Orang Tua:** Nama (`*`), Telepon berkode negara (`*`), Email, Alamat Domisili. **Pilihan Program (`*`):** terisi otomatis dari program trial. |
| **Kemitraan Sekolah (`/kemitraan-sekolah`)** | **Jenjang Sekolah (`*`), Kota/Kabupaten (`*`):** pilih dari daftar atau ketik manual. **Nama Sekolah/Yayasan (`*`):** combobox sekolah. **PIC Sekolah (`*`):** Nama, Jabatan, Email, WhatsApp berkode negara. **Jenis Kemitraan (`*`):** Ekstrakurikuler/Intrakurikuler/Lisensi LMS/Workshop. **Perkiraan Siswa & Catatan (Opsional).** |
| **Portal Karir (`/karir`)** | **Nama Lengkap (`*`), Email (`*`), No. HP/WA (`*`):** berkode negara. **Pendidikan Terakhir:** pilih jenjang (SMA/SMK–S3) + jurusan. **Pengalaman (tahun), Portofolio URL, Surat Pengantar (Opsional). CV/Resume (`*`):** berkas PDF/DOC/DOCX maks. 5 MB. |
| **Direktori & Edit Karyawan HR (`/hr/karyawan`)** | **NIP:** otomatis dibuat sistem (ubah manual khusus Management). **Cabang (`*`), Departemen, Jabatan, Atasan Langsung, Shift Kerja.** **Tipe Kerja (`*`):** PKWT/PKWTT/Mitra Trainer. **Status Kerja (`*`):** Aktif/Probation/Cuti Panjang/Resign/Terminated. **Tanggal Masuk (`*`) & Tanggal Berakhir (Opsional).** **PTKP (`*`):** TK/0 s.d. K/3. **NIK (16 digit) & NPWP (16 digit Coretax — tersedia tombol Samakan dengan NIK).** **Nama Bank (Master Bank Indonesia), No. Rekening, Pemilik Rekening.** **Kontak Darurat (Nama & Telepon berkode negara) & Alamat Domisili.** |
| **Organisasi, Shift, Cuti, Kontrak, Voucher, Ruangan, Cabang & KPI** | Seluruh kolom **Kode / Nomor Unik** dibuat otomatis oleh sistem; checkbox **Kode Manual** hanya tampil untuk peran Management. Isi Nama/Judul (`*`), parameter operasional (jam shift, kuota cuti, gaji pokok kontrak, tipe & besaran diskon voucher, kapasitas ruangan), dan lampiran gambar/PDF bila relevan. |
| **Payroll & Evaluasi Siswa (`/hr/payroll`, `/trainer/evaluasi-siswa`)** | **Periode (`*`):** pilih Bulan & Tahun melalui pemilih terstandar `YYYY-MM` (tersedia tombol cepat *Bulan Ini* / *Bulan Lalu*). **Skor Rubrik:** angka 0 hingga nilai maksimal kriteria. **Ringkasan:** catatan perkembangan anak yang jelas bagi orang tua. |
| **Template Dokumen PDF (`/template-dokumen`)** | **Judul Dokumen (`*`), Subjudul, Redaksi Sertifikat (placeholder `{{student.name}}`, dll.), Nama & Jabatan Penandatangan 1/2, Saklar Logo Global/Stempel/QR/Seksi Raport, Catatan Kaki, serta Aset PNG (TTD & Stempel maks. 5 MB).** Gunakan tombol **Pratinjau PDF Asli** untuk memverifikasi hasil cetak. |

---

## 4. Pemecahan Masalah Mandiri Pengguna

| Gejala | Penyebab Umum | Langkah Solusi |
| --- | --- | --- |
| **Tombol Google Sign-In menampilkan peringatan memuat** | Koneksi internet terputus, pemblokir skrip aktif, atau alamat akses bukan domain resmi. | Pastikan koneksi internet aktif, nonaktifkan pemblokir popup/skrip untuk situs ini, lalu klik **Muat Ulang Google Sign-In**. |
| **Verifikasi keamanan (Turnstile) ditolak saat kirim formulir** | Token kedaluwarsa karena formulir dibiarkan terbuka terlalu lama. | Selesaikan ulang kotak centang verifikasi keamanan lalu kirim kembali. |
| **Kode promo Kakak-Beradik ditolak** | Jumlah anak unik yang terdaftar pada akun kurang dari batas minimal kebijakan lembaga (default 2 anak berbeda). | Pastikan kedua anak sudah terdaftar dengan nama yang benar di akun orang tua yang sama. |
| **Check-In Trainer ditolak oleh sistem** | Waktu check-in belum masuk tanggal sesi, sudah melewati batas jam pasca-sesi, atau lokasi GPS belum diizinkan pada sesi *onsite*. | Izinkan akses lokasi GPS pada browser, pastikan tanggal sesi tepat, atau hubungi Koordinator bila ada kendala lapangan. |
| **Status pembayaran Midtrans masih tertunda setelah transfer** | Notifikasi bank sedang dalam antrean pengiriman. | Klik tombol **Cek & Verifikasi Status Lunas** pada modal pembayaran untuk menyinkronkan status langsung dari Midtrans. |
| **Gambar TTD / Stempel tidak tampil di PDF** | Saklar *Tampilkan Stempel* nonaktif atau berkas belum disimpan. | Pastikan berkas PNG/JPG terunggah, centang **Tampilkan Stempel**, klik **Simpan Template PDF**, lalu uji via **Pratinjau PDF Asli**. |
