<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

if ($user = current_user()) {
    redirect(role_home($user['role']));
}

$pdo = get_db();

$error = null;
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $error = 'Masukkan email / NIM / NIP beserta kata sandi Anda.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE (email = ? OR nim_nip = ?) LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $account = $stmt->fetch();

        if (!$account || !password_verify($password, (string)$account['password_hash'])) {
            $error = 'Email/NIM/NIP atau kata sandi tidak sesuai. Silakan coba lagi.';
        } elseif ((int)$account['is_active'] !== 1) {
            $error = 'Akun Anda sedang dinonaktifkan oleh Admin Laboratorium.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$account['id'];
            set_flash('success', 'Selamat datang, ' . $account['name'] . '.');
            redirect(role_home((string)$account['role']));
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a2a66">
    <title>Masuk — SIMLAB Sistem Informasi Manajemen Laboratorium</title>
    <link rel="icon" type="image/png" href="<?= e(app_url('assets/img/simlab-icon.png')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body>
<div class="auth-page">
    <section class="auth-editorial">
        <div class="brand-logo-link">
            <img src="<?= e(app_url('assets/img/simlab-logo.png')) ?>" alt="SIMLAB — Sistem Informasi Manajemen Laboratorium" class="brand-logo-login">
        </div>

        <div class="auth-copy">
            <span class="auth-kicker">Kelola &bull; Pantau &bull; Kolaborasi</span>
            <h1>Kelola presensi, laporan, dan nilai praktikum tanpa spreadsheet terpisah.</h1>
            <p>Dirancang agar mudah dipahami sejak login pertama — setiap peran langsung melihat alur tugasnya langkah demi langkah.</p>

            <div class="feature-list">
                <div class="feature-item">
                    <span class="feature-num">1</span>
                    <div>
                        <strong>Absensi Foto Wajah, TTD Digital &amp; Lokasi GPS</strong>
                        <span>Praktikan membuktikan kehadiran dengan foto selfie, titik lokasi lab, dan tanda tangan langsung yang divalidasi Asprak.</span>
                    </div>
                </div>
                <div class="feature-item">
                    <span class="feature-num">2</span>
                    <div>
                        <strong>Profil Otomatis Terhubung GitHub</strong>
                        <span>Asprak dan Praktikan cukup menautkan username GitHub untuk menyinkronkan foto profil dan portofolio kode.</span>
                    </div>
                </div>
                <div class="feature-item">
                    <span class="feature-num">3</span>
                    <div>
                        <strong>Koreksi Laporan &amp; Validasi Nilai Berjenjang</strong>
                        <span>Laporan dikoreksi Asprak, bobot dihitung otomatis, lalu dikunci resmi oleh Dosen Pengampu.</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="text-xs text-muted">
            SIMLAB &bull; Sistem Informasi Manajemen Laboratorium &bull; <?= date('Y') ?>
        </div>
    </section>

    <section class="auth-form-side">
        <div class="auth-box">
            <div class="auth-mobile-brand brand-logo-link">
                <img src="<?= e(app_url('assets/img/simlab-logo.png')) ?>" alt="SIMLAB — Sistem Informasi Manajemen Laboratorium" class="brand-logo-mobile">
            </div>
            <h2>Masuk ke akun Anda</h2>
            <p class="subtitle">Gunakan Email atau NIM / NIP yang terdaftar di laboratorium.</p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="identifier">Email atau NIM / NIP</label>
                    <input type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" placeholder="contoh: praktikan@lab.ac.id" required autofocus>
                </div>

                <div class="form-group">
                    <label for="password">Kata Sandi</label>
                    <input type="password" id="password" name="password" placeholder="Masukkan kata sandi" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block" style="padding:10px 16px;">Masuk ke Dashboard</button>
            </form>

            <div class="demo-section">
                <div class="demo-section-label">
                    <span>Coba cepat dengan akun demo</span>
                    <span class="mono text-xs">pass: 123456</span>
                </div>
                <div class="demo-grid">
                    <button type="button" class="demo-card-btn" onclick="fillDemo('admin@lab.ac.id')">
                        <strong>Admin Lab</strong>
                        <small>Kelola akun &amp; plotting</small>
                    </button>
                    <button type="button" class="demo-card-btn" onclick="fillDemo('dosen@lab.ac.id')">
                        <strong>Dosen Pengampu</strong>
                        <small>Modul &amp; validasi nilai</small>
                    </button>
                    <button type="button" class="demo-card-btn" onclick="fillDemo('asprak@lab.ac.id')">
                        <strong>Asprak / Aslab</strong>
                        <small>Validasi absen &amp; nilai</small>
                    </button>
                    <button type="button" class="demo-card-btn" onclick="fillDemo('praktikan@lab.ac.id')">
                        <strong>Praktikan (Andi)</strong>
                        <small>Absen TTD &amp; laporan</small>
                    </button>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
function fillDemo(email) {
    document.getElementById('identifier').value = email;
    document.getElementById('password').value = '123456';
    document.getElementById('identifier').focus();
}
</script>
</body>
</html>
