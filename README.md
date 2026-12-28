# SIM-LAB — Aplikasi Web Manajemen Asprak / Aslab & Praktikum (4 Role)

Aplikasi web berbasis **PHP 8.2+ (PDO SQLite default & siap MySQL)** dengan desain antarmuka profesional (*Editorial Light SaaS*), panduan langkah awal untuk pengguna baru, **absensi tanda tangan digital (TTD) + lokasi GPS + validasi Asprak**, serta **integrasi profil GitHub** untuk Praktikan, Asprak, Dosen, dan Admin.

## Fitur Utama

1. **Absensi Foto Wajah (Selfie), Tanda Tangan Digital (TTD), Lokasi GPS & Validasi Berjenjang**
   - **Praktikan**: memilih sesi aktif / memasukkan token, mengambil **foto wajah (selfie kamera langsung + fallback kamera HP)**, mendeteksi lokasi GPS (beserta tautan Google Maps), membubuhkan tanda tangan digital di layar, lalu mengirim absen dengan status *Menunggu Validasi Asprak*.
   - **Asprak / Aslab**: membubuhkan TTD & lokasi GPS saat membuka sesi jaga lab (BAP), serta memeriksa pratinjau **foto wajah + TTD (zoom modal)** dan peta lokasi setiap praktikan untuk **Menyetujui** atau **Menolak** absen.
   - **Dosen Pengampu**: memverifikasi BAP Asprak lengkap dengan bukti TTD & lokasi GPS jaga lab.
   - **Mobile-First Responsif**: dilengkapi *Bottom Navigation Bar* khusus layar HP, drawer sentuh, dan checklist progres absensi real-time 1/4–4/4.

2. **Koneksi Profil GitHub Otomatis (`profile.php` & `admin/users.php`)**
   - Praktikan, Asprak, maupun Admin dapat menautkan username GitHub (mis. `kttsumantre`).
   - Foto profil (avatar), bio, tautan profil, dan jumlah repositori publik otomatis disinkronkan dari GitHub dan tampil konsisten di sidebar, daftar absensi, koreksi nilai, dan halaman manajemen akun.

3. **Portal 4 Peran Lengkap**
   - **Admin Lab (`admin/`)**: manajemen akun 4 role + sync GitHub, plotting MK/kelas anti-bentrok, peserta, dan Export CSV Rekap Nilai & Log Asprak.
   - **Dosen (`dosen/`)**: pengaturan bobot penilaian (100% auto-recalculate), publikasi modul, verifikasi BAP + TTD/GPS Asprak, serta validasi & kunci nilai akhir.
   - **Asprak / Aslab (`asprak/`)**: sesi token + TTD/GPS, validasi absensi praktikan, koreksi laporan, input nilai & responsi, serta pengajuan nilai ke Dosen.
   - **Praktikan (`praktikan/`)**: panduan langkah pemula, absensi TTD & GPS, unduh modul & upload laporan, serta transparansi nilai resmi.

---

## Cara Menjalankan (Tanpa Setup MySQL)

Database SQLite (`database/simlab.sqlite`) otomatis terbentuk dan terisi data demo saat pertama kali dibuka:

```powershell
cd "c:\FILE KETUT\Project-Ketut\project-web-asprak"
php -S localhost:8000
```

Buka browser: **http://localhost:8000**

### Menggunakan MySQL / XAMPP (Opsional)
1. Import `database/schema_mysql.sql` ke phpMyAdmin.
2. Ubah `DB_DRIVER` di `config/database.php` menjadi `'mysql'`.

---

## Akun Demo (Password semua akun: `123456`)

| Role | Email | NIM / NIP |
| :--- | :--- | :--- |
| **Admin Lab** | `admin@lab.ac.id` | `ADM001` |
| **Dosen Pengampu** | `dosen@lab.ac.id` | `DSN001` |
| **Asprak / Aslab** | `asprak@lab.ac.id` | `ASP001` |
| **Praktikan (Andi)** | `praktikan@lab.ac.id` | `230101001` |
| **Praktikan (Nadia)** | `nadia@lab.ac.id` | `230101002` |
