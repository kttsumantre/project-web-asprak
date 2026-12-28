<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($user = current_user()) {
    redirect(role_home($user['role']));
}

// Inisialisasi database otomatis agar akun demo langsung tersedia
$pdo = get_db();

$error = null;
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $error = 'Masukkan email / NIM / NIP beserta kata sandi.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE (email = ? OR nim_nip = ?) LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $account = $stmt->fetch();

        if (!$account || !password_verify($password, (string)$account['password_hash'])) {
            $error = 'Kredensial tidak cocok. Periksa kembali email/NIM/NIP dan password Anda.';
        } elseif ((int)$account['is_active'] !== 1) {
            $error = 'Akun Anda sedang dinonaktifkan oleh Admin Laboratorium.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$account['id'];
            set_flash('success', 'Selamat datang kembali, ' . $account['name'] . '!');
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — SIM-LAB Asprak &amp; Praktikum</title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body>
<div class="auth-page">
    <section class="auth-hero">
        <div class="brand-mark">
            <div class="brand-icon">SL</div>
            <div>
                <div>SIM-LAB</div>
                <div style="font-size:12px;font-weight:500;color:#94a3b8;">Sistem Manajemen Asprak &amp; Praktikum</div>
            </div>
        </div>

        <div class="auth-hero-body">
            <h1>Satu Portal Terpadu untuk Seluruh Ekosistem Praktikum</h1>
            <p>Kelola jadwal laboratorium, presensi token, unggah laporan praktikan, koreksi nilai oleh Asprak, hingga validasi nilai akhir oleh Dosen dalam satu sistem yang transparan.</p>

            <div class="role-pills-grid">
                <div class="role-pill-card">
                    <strong>1. Admin Lab</strong>
                    <span>Kelola akun, mata kuliah, plotting kelas, &amp; rekap BAP Asprak.</span>
                </div>
                <div class="role-pill-card">
                    <strong>2. Dosen Pengampu</strong>
                    <span>Atur modul, bobot nilai, verifikasi BAP, &amp; validasi nilai akhir.</span>
                </div>
                <div class="role-pill-card">
                    <strong>3. Asprak / Aslab</strong>
                    <span>Buka token presensi, koreksi laporan, input skor &amp; feedback.</span>
                </div>
                <div class="role-pill-card">
                    <strong>4. Praktikan</strong>
                    <span>Presensi mandiri, unduh modul, upload laporan &amp; pantau nilai.</span>
                </div>
            </div>
        </div>

        <div style="font-size:12px;color:#94a3b8;position:relative;z-index:1;">
            &copy; <?= date('Y') ?> SIM-LAB &bull; Laboratorium Komputer Terpadu
        </div>
    </section>

    <section class="auth-panel">
        <div class="auth-card">
            <h2>Masuk ke Portal</h2>
            <p class="subtitle">Gunakan Email atau NIM / NIP yang terdaftar.</p>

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
                    <input type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" placeholder="contoh: asprak@lab.ac.id" required autofocus>
                </div>

                <div class="form-group">
                    <label for="password">Kata Sandi</label>
                    <input type="password" id="password" name="password" placeholder="Masukkan kata sandi" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Masuk Sekarang</button>
            </form>

            <div class="demo-accounts">
                <div class="demo-accounts-title">Akun Demo Cepat (Password: 123456)</div>
                <div class="demo-grid">
                    <button type="button" class="demo-btn" onclick="fillDemo('admin@lab.ac.id')">
                        <strong>Admin Lab</strong>
                        <small>admin@lab.ac.id</small>
                    </button>
                    <button type="button" class="demo-btn" onclick="fillDemo('dosen@lab.ac.id')">
                        <strong>Dosen Pengampu</strong>
                        <small>dosen@lab.ac.id</small>
                    </button>
                    <button type="button" class="demo-btn" onclick="fillDemo('asprak@lab.ac.id')">
                        <strong>Asprak / Aslab</strong>
                        <small>asprak@lab.ac.id</small>
                    </button>
                    <button type="button" class="demo-btn" onclick="fillDemo('praktikan@lab.ac.id')">
                        <strong>Praktikan (Andi)</strong>
                        <small>praktikan@lab.ac.id</small>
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
}
</script>
</body>
</html>
