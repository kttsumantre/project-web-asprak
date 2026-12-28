<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_login();
$pdo = get_db();
$uid = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'connect_github' || $action === 'resync_github') {
        $rawInput = $action === 'resync_github'
            ? (string)($user['github_username'] ?? '')
            : (string)($_POST['github_username'] ?? '');

        $res = fetch_github_profile($rawInput);
        if (!$res['ok']) {
            set_flash('error', $res['error']);
            redirect('profile.php');
        }

        $stmt = $pdo->prepare(
            'UPDATE users
             SET github_username = ?, github_avatar_url = ?, github_name = ?,
                 github_bio = ?, github_profile_url = ?, github_repos_count = ?,
                 github_synced_at = datetime("now", "localtime")
             WHERE id = ?'
        );
        $stmt->execute([
            $res['username'],
            $res['avatar_url'],
            $res['name'],
            $res['bio'],
            $res['profile_url'],
            $res['public_repos'],
            $uid,
        ]);

        if (!empty($res['synced_live'])) {
            set_flash('success', "Akun GitHub @{$res['username']} berhasil terhubung! Foto profil & biodata Anda telah disinkronkan.");
        } else {
            set_flash('info', "Akun GitHub @{$res['username']} berhasil ditautkan. Foto profil otomatis mengikuti avatar GitHub Anda.");
        }
        redirect('profile.php');
    }

    if ($action === 'disconnect_github') {
        $pdo->prepare(
            'UPDATE users
             SET github_username = NULL, github_avatar_url = NULL, github_name = NULL,
                 github_bio = NULL, github_profile_url = NULL, github_repos_count = NULL,
                 github_synced_at = NULL
             WHERE id = ?'
        )->execute([$uid]);
        set_flash('info', 'Koneksi akun GitHub berhasil diputuskan.');
        redirect('profile.php');
    }

    if ($action === 'update_profile') {
        $name = trim((string)($_POST['name'] ?? ''));
        $department = trim((string)($_POST['department'] ?? ''));
        $newPassword = (string)($_POST['new_password'] ?? '');

        if ($name === '' || $department === '') {
            set_flash('error', 'Nama lengkap dan program studi/unit tidak boleh kosong.');
            redirect('profile.php');
        }

        if ($newPassword !== '') {
            if (strlen($newPassword) < 6) {
                set_flash('error', 'Kata sandi baru minimal 6 karakter.');
                redirect('profile.php');
            }
            $pdo->prepare('UPDATE users SET name = ?, department = ?, password_hash = ? WHERE id = ?')
                ->execute([$name, $department, password_hash($newPassword, PASSWORD_DEFAULT), $uid]);
        } else {
            $pdo->prepare('UPDATE users SET name = ?, department = ? WHERE id = ?')
                ->execute([$name, $department, $uid]);
        }
        set_flash('success', 'Data profil akun Anda berhasil diperbarui.');
        redirect('profile.php');
    }
}

$hasGithub = !empty($user['github_username']);

render_header(
    'Profil & Koneksi GitHub',
    $user,
    'profile.php',
    'Hubungkan akun GitHub agar foto profil dan identitas developer Anda tampil otomatis di seluruh portal.'
);
?>

<div class="grid-2">
    <!-- Koneksi GitHub -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Integrasi Akun GitHub</h3>
                <p>Masukkan username GitHub Anda (contoh: <span class="mono">kttsumantre</span>) untuk menyinkronkan foto profil secara otomatis.</p>
            </div>
            <?php if ($hasGithub): ?>
                <span class="badge badge-success">Terhubung</span>
            <?php else: ?>
                <span class="badge badge-warning">Belum Terhubung</span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div class="github-card mb-4">
                <?= render_avatar($user, 'avatar-xl') ?>
                <div style="flex:1;min-width:200px;">
                    <div class="font-bold" style="font-size:16px;"><?= e($user['name']) ?></div>
                    <div class="text-sm text-muted"><?= e($user['nim_nip']) ?> &bull; <?= e(role_label($user['role'])) ?></div>

                    <?php if ($hasGithub): ?>
                        <div class="mt-2 flex items-center gap-2 flex-wrap">
                            <a href="<?= e($user['github_profile_url'] ?: ('https://github.com/' . $user['github_username'])) ?>" target="_blank" rel="noopener" class="github-badge-link">
                                <?= render_svg_icon('github') ?>
                                <span>github.com/<?= e($user['github_username']) ?></span>
                            </a>
                            <?php if ($user['github_repos_count'] !== null): ?>
                                <span class="badge badge-neutral"><?= (int)$user['github_repos_count'] ?> Repo Publik</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($user['github_bio'])): ?>
                            <div class="text-xs text-muted mt-2"><?= e($user['github_bio']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($user['github_synced_at'])): ?>
                            <div class="text-xs text-muted mt-1">Terakhir disinkronkan: <?= e($user['github_synced_at']) ?></div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="text-xs text-muted mt-2">
                            Belum terhubung dengan GitHub. Setelah ditautkan, foto profil Anda di sidebar, daftar absensi, dan koreksi nilai akan otomatis mengikuti avatar GitHub.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="connect_github">
                <div class="form-group">
                    <label for="github_username">Username atau URL Profil GitHub</label>
                    <input type="text" id="github_username" name="github_username" value="<?= e($user['github_username'] ?? '') ?>" placeholder="contoh: kttsumantre atau https://github.com/kttsumantre" required>
                    <div class="field-hint">Sistem akan mengambil foto profil resmi dari GitHub dan menampilkannya pada profil akun Anda.</div>
                </div>
                <div class="flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-primary">
                        <?= render_svg_icon('github') ?>
                        <span><?= $hasGithub ? 'Ganti / Perbarui Username GitHub' : 'Hubungkan Akun GitHub' ?></span>
                    </button>
                </div>
            </form>

            <?php if ($hasGithub): ?>
                <div class="flex gap-2 flex-wrap mt-3" style="padding-top:14px;border-top:1px solid var(--border);">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="resync_github">
                        <button type="submit" class="btn btn-outline btn-sm">Sinkronkan Ulang dari GitHub</button>
                    </form>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="disconnect_github">
                        <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger);">Putuskan Koneksi</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Pengaturan Profil Dasar -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Informasi Akun</h3>
                <p>Perbarui nama tampilan, program studi, atau ubah kata sandi Anda.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">
                <div class="form-row">
                    <div class="form-group">
                        <label>NIM / NIP</label>
                        <input type="text" value="<?= e($user['nim_nip']) ?>" disabled style="background:var(--surface-subtle);color:var(--ink-muted);">
                    </div>
                    <div class="form-group">
                        <label>Email Terdaftar</label>
                        <input type="email" value="<?= e($user['email']) ?>" disabled style="background:var(--surface-subtle);color:var(--ink-muted);">
                    </div>
                </div>
                <div class="form-group">
                    <label>Nama Lengkap</label>
                    <input type="text" name="name" value="<?= e($user['name']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Program Studi / Unit</label>
                    <input type="text" name="department" value="<?= e($user['department']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Kata Sandi Baru (Opsional)</label>
                    <input type="password" name="new_password" placeholder="Kosongkan jika tidak ingin mengubah kata sandi">
                    <div class="field-hint">Minimal 6 karakter jika ingin mengganti kata sandi.</div>
                </div>
                <button type="submit" class="btn btn-accent">Simpan Perubahan Profil</button>
            </form>
        </div>
    </div>
</div>

<?php render_footer(); ?>
