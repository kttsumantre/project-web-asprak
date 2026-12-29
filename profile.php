<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_login();
$pdo = get_db();
$uid = (int)$user['id'];
$isProfileLocked = in_array($user['role'], ['praktikan', 'asprak', 'dosen'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'connect_github' || $action === 'resync_github') {
        $rawInput = $action === 'resync_github'
            ? (string)($user['github_username'] ?? '')
            : (string)($_POST['github_username'] ?? '');

        $res = fetch_github_profile($rawInput, true);
        if (!$res['ok']) {
            set_flash('error', $res['error']);
            redirect('profile.php');
        }

        $langsJson = !empty($res['top_languages']) ? json_encode($res['top_languages']) : $user['github_top_languages'];

        $stmt = $pdo->prepare(
            'UPDATE users
             SET github_id = COALESCE(?, github_id),
                 github_username = ?, github_avatar_url = ?, github_name = ?,
                 github_bio = ?, github_profile_url = ?,
                 github_repos_count = COALESCE(?, github_repos_count),
                 github_top_languages = ?,
                 github_synced_at = datetime("now", "localtime")
             WHERE id = ?'
        );
        $stmt->execute([
            $res['github_id'],
            $res['username'],
            $res['avatar_url'],
            $res['name'],
            $res['bio'],
            $res['profile_url'],
            $res['public_repos'],
            $langsJson,
            $uid,
        ]);

        if (!empty($res['synced_live'])) {
            set_flash('success', "GitHub @{$res['username']} berhasil disinkronkan (avatar, bio, repos & Top Languages).");
        } else {
            set_flash('info', "GitHub @{$res['username']} berhasil ditautkan.");
        }
        redirect('profile.php');
    }

    if ($action === 'disconnect_github') {
        $pdo->prepare(
            'UPDATE users
             SET github_id = NULL, github_username = NULL, github_avatar_url = NULL, github_name = NULL,
                 github_bio = NULL, github_profile_url = NULL, github_repos_count = NULL,
                 github_top_languages = NULL, github_synced_at = NULL
             WHERE id = ?'
        )->execute([$uid]);
        set_flash('info', 'Koneksi akun GitHub berhasil diputuskan.');
        redirect('profile.php');
    }

    if ($action === 'change_password') {
        $currentPw = (string)($_POST['current_password'] ?? '');
        $newPw = (string)($_POST['new_password'] ?? '');
        $confirmPw = (string)($_POST['confirm_password'] ?? '');

        $stmtPw = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmtPw->execute([$uid]);
        $hash = (string)$stmtPw->fetchColumn();

        if (!password_verify($currentPw, $hash)) {
            set_flash('error', t('profile_password_wrong'));
        } elseif (strlen($newPw) < 6) {
            set_flash('error', t('profile_password_short'));
        } elseif ($newPw !== $confirmPw) {
            set_flash('error', t('profile_password_mismatch'));
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($newPw, PASSWORD_DEFAULT), $uid]);
            set_flash('success', t('profile_password_updated'));
        }
        redirect('profile.php');
    }

    // Hanya Admin yang diizinkan mengubah nama/unit dirinya sendiri melalui halaman profil
    if ($action === 'update_admin_profile' && !$isProfileLocked) {
        $name = trim((string)($_POST['name'] ?? ''));
        $department = trim((string)($_POST['department'] ?? ''));
        if ($name !== '' && $department !== '') {
            $pdo->prepare('UPDATE users SET name = ?, department = ? WHERE id = ?')
                ->execute([$name, $department, $uid]);
            set_flash('success', 'Data profil Admin berhasil diperbarui.');
        }
        redirect('profile.php');
    }
}

$hasGithub = !empty($user['github_username']);

render_header(
    t('profile_title'),
    $user,
    'profile.php',
    t('profile_subtitle')
);
?>

<?php if ($user['role'] === 'asprak'): ?>
<div class="card" style="border-color:var(--accent-border);background:var(--accent-soft);">
    <div class="card-body flex items-center justify-between flex-wrap gap-3">
        <div>
            <strong style="color:var(--brand-navy);"><?= e(t('portfolio_title')) ?></strong>
            <div class="text-sm text-muted"><?= e(t('portfolio_subtitle')) ?></div>
        </div>
        <a href="<?= e(app_url('portfolio.php')) ?>" class="btn btn-accent btn-sm">
            <?= render_svg_icon('award') ?> <?= e(t('profile_open_portfolio')) ?> &rarr;
        </a>
    </div>
</div>
<?php endif; ?>

<div class="grid-2">
    <!-- Koneksi & Sync GitHub -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('profile_github_title')) ?></h3>
                <p><?= e(t('profile_github_desc')) ?></p>
            </div>
            <?php if ($hasGithub): ?>
                <span class="badge badge-success"><?= e(t('profile_github_connected')) ?></span>
            <?php else: ?>
                <span class="badge badge-warning"><?= e(t('profile_github_disconnected')) ?></span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div class="github-card mb-4">
                <?= render_avatar($user, 'avatar-xl') ?>
                <div style="flex:1;min-width:200px;">
                    <div class="font-bold" style="font-size:16px;"><?= e($user['name']) ?></div>
                    <div class="text-sm text-muted"><span class="mono"><?= e($user['nim_nip']) ?></span> &bull; <?= e(role_label($user['role'])) ?></div>

                    <?php if ($hasGithub): ?>
                        <div class="mt-2 flex items-center gap-2 flex-wrap">
                            <a href="<?= e($user['github_profile_url'] ?: ('https://github.com/' . $user['github_username'])) ?>" target="_blank" rel="noopener" class="github-badge-link">
                                <?= render_svg_icon('github') ?>
                                <span>github.com/<?= e($user['github_username']) ?></span>
                            </a>
                            <?php if ($user['github_repos_count'] !== null): ?>
                                <span class="badge badge-neutral"><?= (int)$user['github_repos_count'] ?> Public Repos</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($user['github_top_languages'])): ?>
                            <div class="mt-2">
                                <div class="text-xs text-muted mb-1"><?= e(t('profile_top_languages')) ?>:</div>
                                <?= render_language_chips($user['github_top_languages']) ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($user['github_bio'])): ?>
                            <div class="text-xs text-muted mt-2"><?= e($user['github_bio']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($user['github_synced_at'])): ?>
                            <div class="text-xs text-muted mt-1">Last sync: <?= e($user['github_synced_at']) ?></div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="text-xs text-muted mt-2">
                            <?= e(l('Belum terhubung dengan GitHub. Tautkan username GitHub Anda agar foto profil, statistik repo, & Top Languages otomatis tersinkron.', 'Not connected to GitHub yet. Link your GitHub username to auto-sync your avatar, repo stats, & Top Languages.')) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="connect_github">
                <div class="form-group">
                    <label for="github_username">GitHub Username / URL</label>
                    <input type="text" id="github_username" name="github_username" value="<?= e($user['github_username'] ?? '') ?>" placeholder="e.g. kttsumantre" required>
                </div>
                <button type="submit" class="btn btn-primary">
                    <?= render_svg_icon('github') ?>
                    <span><?= $hasGithub ? e(t('profile_github_update')) : e(t('profile_github_connect')) ?></span>
                </button>
            </form>

            <?php if ($hasGithub): ?>
                <div class="flex gap-2 flex-wrap mt-3" style="padding-top:14px;border-top:1px solid var(--border);">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="resync_github">
                        <button type="submit" class="btn btn-outline btn-sm"><?= e(t('profile_github_sync')) ?></button>
                    </form>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="disconnect_github">
                        <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger);"><?= e(t('profile_github_disconnect')) ?></button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Data Profil (Read-Only untuk Praktikan/Asprak) + Ganti Password -->
    <div>
        <div class="card">
            <div class="card-header">
                <div>
                    <h3><?= e(t('profile_account_info')) ?></h3>
                    <?php if ($isProfileLocked): ?>
                        <p style="color:var(--warning);display:flex;align-items:center;gap:5px;">
                            <?= render_svg_icon('lock') ?>
                            <span><?= e(t('profile_readonly_notice')) ?></span>
                        </p>
                    <?php endif; ?>
                </div>
                <span class="badge badge-<?= e($user['role']) ?>"><?= e(role_label($user['role'])) ?></span>
            </div>
            <div class="card-body">
                <?php if ($isProfileLocked): ?>
                    <div class="form-row">
                        <div class="form-group">
                            <label>NIM / NPM / NIP</label>
                            <input type="text" value="<?= e($user['nim_nip']) ?>" readonly disabled class="input-readonly">
                        </div>
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" value="<?= e($user['email']) ?>" readonly disabled class="input-readonly">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group" style="margin-bottom:0;">
                            <label><?= e(l('Nama Lengkap', 'Full Name')) ?></label>
                            <input type="text" value="<?= e($user['name']) ?>" readonly disabled class="input-readonly">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label><?= e(l('Jurusan / Program Studi', 'Department / Major')) ?></label>
                            <input type="text" value="<?= e($user['department']) ?>" readonly disabled class="input-readonly">
                        </div>
                    </div>
                <?php else: ?>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_admin_profile">
                        <div class="form-row">
                            <div class="form-group">
                                <label>NIP / ID</label>
                                <input type="text" value="<?= e($user['nim_nip']) ?>" disabled class="input-readonly">
                            </div>
                            <div class="form-group">
                                <label>Email</label>
                                <input type="email" value="<?= e($user['email']) ?>" disabled class="input-readonly">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Nama Lengkap</label>
                                <input type="text" name="name" value="<?= e($user['name']) ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Unit / Laboratorium</label>
                                <input type="text" name="department" value="<?= e($user['department']) ?>" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-outline btn-sm"><?= e(t('save')) ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h3><?= e(t('profile_change_password')) ?></h3>
                    <p><?= e(t('profile_change_password_sub')) ?></p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">
                    <div class="form-group">
                        <label><?= e(t('profile_current_password')) ?></label>
                        <input type="password" name="current_password" required>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label><?= e(t('profile_new_password')) ?></label>
                            <input type="password" name="new_password" minlength="6" required>
                        </div>
                        <div class="form-group">
                            <label><?= e(t('profile_confirm_password')) ?></label>
                            <input type="password" name="confirm_password" minlength="6" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-accent"><?= e(t('profile_password_btn')) ?></button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php render_footer(); ?>
