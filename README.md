# SIM-LAB — Aplikasi Web Manajemen Asprak / Aslab & Praktikum (4 Role)

Aplikasi web berbasis **PHP 8.2+ (PDO SQLite & siap MySQL)** untuk mengelola seluruh siklus praktikum laboratorium kampus bagi 4 aktor utama: **Admin Lab**, **Dosen Pengampu**, **Asprak / Aslab**, dan **Praktikan (Mahasiswa)**.

## Fitur Utama Per Role

1. **Admin Lab (`admin/`)**
   - Dashboard statistik & monitoring kelas serta Berita Acara Praktikum (BAP) Asprak.
   - Manajemen akun pengguna 4 role (tambah & aktif/nonaktifkan akun).
   - Manajemen Mata Kuliah Praktikum, Ruang Lab, dan Plotting Kelas (dengan deteksi bentrok jadwal ruangan).
   - Plotting Mahasiswa Praktikan ke Kelas + **Export CSV Rekap Nilai** & **Export CSV Log Mengajar Asprak**.

2. **Dosen Pengampu (`dosen/`)**
   - Monitoring kelas praktikum yang diampu & antrean validasi.
   - Konfigurasi **Bobot Penilaian** (Pretest, Praktikum, Laporan, Responsi = 100%) dengan kalkulasi ulang otomatis.
   - Publikasi Modul & lampiran file materi praktikum beserta deadline laporan.
   - **Validasi & Kunci Nilai Akhir** praktikan (Approve tunggal/massal, Minta Revisi Asprak, Buka Kunci) & Verifikasi BAP Asprak.

3. **Asprak / Aslab (`asprak/`)**
   - Dashboard jadwal jaga lab & antrean laporan praktikan belum dinilai.
   - Buka sesi pertemuan dengan **Token Presensi otomatis**, presensi manual, dan pengisian **Berita Acara Praktikum (BAP)**.
   - Unduh laporan praktikan, input nilai (Pretest, Praktikum, Laporan), beri **Feedback / Minta Revisi**, input nilai **Responsi**, dan **Ajukan Validasi Nilai ke Dosen**.

4. **Praktikan / Mahasiswa (`praktikan/`)**
   - Dashboard jadwal kelas, persentase kehadiran, dan notifikasi sesi presensi aktif.
   - Presensi mandiri menggunakan **Token Sesi** dari Asprak.
   - Unduh materi modul & **Upload / Revisi File Laporan Praktikum** (PDF/DOCX/ZIP/TXT/PNG/JPG, maks 10 MB).
   - **Transparansi Nilai**: rincian skor per modul, komentar Asprak, nilai Responsi, hingga Nilai Akhir Resmi yang divalidasi Dosen.

---

## Cara Menjalankan (Langsung Jalan — Tanpa Setup Database Manual)

Aplikasi secara default menggunakan **SQLite** (`database/simlab.sqlite`) yang otomatis terbentuk dan terisi data demo saat pertama kali dibuka.

```powershell
cd "c:\FILE KETUT\Project-Ketut\project-web-asprak"
php -S localhost:8000
```

Kemudian buka di browser: **http://localhost:8000**

### Menggunakan MySQL / XAMPP (Opsional)
1. Import file `database/schema_mysql.sql` ke phpMyAdmin.
2. Ubah `DB_DRIVER` menjadi `'mysql'` serta sesuaikan kredensial MySQL di `config/database.php`.

---

## Akun Demo (Password semua akun: `123456`)

| Role | Email | NIM / NIP |
| :--- | :--- | :--- |
| **Admin Lab** | `admin@lab.ac.id` | `ADM001` |
| **Dosen Pengampu** | `dosen@lab.ac.id` | `DSN001` |
| **Asprak / Aslab** | `asprak@lab.ac.id` | `ASP001` |
| **Praktikan (Andi)** | `praktikan@lab.ac.id` | `230101001` |
| **Praktikan (Nadia)** | `nadia@lab.ac.id` | `230101002` |
