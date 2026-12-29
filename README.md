# SIMLAB — Sistem Informasi Manajemen Laboratorium (4 Role)

Aplikasi web berbasis **PHP 8.2+ (PDO SQLite default & siap MySQL)** dengan desain antarmuka profesional (*Editorial Light SaaS*), responsif Mobile-First, **Multi-Bahasa (`ID | EN`)**, manajemen semester & Multi-Asprak, absensi foto wajah + TTD + GPS + bukti izin/sakit, serta **5 integrasi GitHub akademik**.

## Fitur Utama

1. **Hak Akses Tegas & Manajemen Akun**
   - **Admin (`admin/users.php`)**: tambah/edit data akun 4 role, reset password cepat, dan sinkronisasi Top Languages GitHub Asprak.
   - **Praktikan & Asprak (`profile.php`)**: profil utama (Nama, NIM/NPM, Jurusan, Role) bersifat **read-only**; pengguna hanya dapat mengganti password sendiri dan melakukan sinkronisasi GitHub.

2. **Manajemen Semester, Multi-Asprak & Rekap Absensi**
   - **Kelola Semester (`admin/semesters.php`) + Global Semester Switcher**: kelola periode Ganjil/Genap tanpa menghapus arsip semester lama.
   - **Multi-Asprak per Kelas (`class_asprak`)**: satu kelas dapat diampu oleh 2+ Asprak secara bersamaan.
   - **Rekap & Edit Absensi (`admin/attendance_recap.php` & `asprak/attendance_recap.php`)**: matriks pertemuan P1–P14, edit status dengan **Audit Log**, **Export CSV/Excel**, **Import CSV + Template**, dan **lampiran bukti Izin/Sakit (JPG/PNG/PDF, maks 2MB)**.

3. **Multi-Bahasa (`ID | EN`)**
   - Language Switcher di top header & halaman login (`lang/id.php` & `lang/en.php`), tersimpan di session & cookie.

4. **5 Integrasi GitHub**
   - **Pengumpulan Tugas via Repo GitHub Publik (`praktikan/submissions.php` & `asprak/grading.php`)**: validasi otomatis URL, status Public, minimal 1 commit, serta perbandingan waktu commit terakhir terhadap deadline (`On Time` / `Terlambat`) yang di-cache di database.
   - **Login Sekali Klik GitHub OAuth (`auth_github.php` & `auth_github_callback.php`)**: skema *Match/Linking Only* (tanpa auto-register), mencocokkan akun terdaftar Admin dan otomatis memperbarui avatar, bio, repos, & Top Languages.
   - **Top Languages Asprak**: chip maks 3 bahasa teratas di `admin/users.php` & `admin/courses.php`.
   - **Repo Starter Modul**: dosen menambahkan link repo starter di `dosen/modules.php`; praktikan mendapat tombol **Buka Repo Modul** & **Salin `git clone`**.
   - **Kartu Portofolio Mengajar Asprak (`portfolio.php`)**: akumulasi lintas semester vs semester aktif, tombol **Salin Ringkasan CV**, **Cetak Kartu PDF**, & **Buka GitHub**.

---

## Cara Menjalankan

```powershell
cd "c:\FILE KETUT\Project-Ketut\project-web-asprak"
php -S localhost:8000
```

Buka browser: **http://localhost:8000**

### Konfigurasi GitHub OAuth & API Token (Opsional)
Atur melalui environment variable atau edit `config/github_oauth.php`:
- `GITHUB_CLIENT_ID`: Client ID dari GitHub OAuth App
- `GITHUB_CLIENT_SECRET`: Client Secret dari GitHub OAuth App
- `GITHUB_REDIRECT_URI`: default otomatis `http://localhost:8000/auth_github_callback.php`
- `GITHUB_TOKEN`: (opsional) Personal Access Token publik untuk meningkatkan rate-limit GitHub API dari 60 menjadi 5.000 request/jam.

---

## Akun Demo (Password: `123456`)

| Role | Email | NIM / NIP |
| :--- | :--- | :--- |
| **Admin Lab** | `admin@lab.ac.id` | `ADM001` |
| **Dosen Pengampu** | `dosen@lab.ac.id` | `DSN001` |
| **Asprak 1 (Dimas)** | `asprak@lab.ac.id` | `ASP001` |
| **Asprak 2 (Siti)** | `siti.asprak@lab.ac.id` | `ASP002` |
| **Praktikan (Andi)** | `praktikan@lab.ac.id` | `230101001` |
