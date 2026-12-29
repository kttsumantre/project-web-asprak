<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/config/github_oauth.php';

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
        $error = t('login_error_empty');
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE (email = ? OR nim_nip = ?) LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $account = $stmt->fetch();

        if (!$account || !password_verify($password, (string)$account['password_hash'])) {
            $error = t('login_error_invalid');
        } elseif ((int)$account['is_active'] !== 1) {
            $error = t('login_error_inactive');
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$account['id'];
            set_flash('success', t('login_welcome', ['name' => $account['name']]));
            redirect(role_home((string)$account['role']));
        }
    }
}

$flash = get_flash();
$oauthReady = github_oauth_configured();
?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a2a66">
    <title><?= e(t('login_title')) ?> — SIMLAB</title>
    <link rel="icon" type="image/png" href="<?= e(app_url('assets/img/simlab-icon.png')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body>
<div class="auth-page">
    <section class="auth-editorial">
        <div class="flex items-center justify-between gap-2">
            <div class="brand-logo-link">
                <img src="<?= e(app_url('assets/img/simlab-logo.png')) ?>" alt="SIMLAB — <?= e(t('app_subtitle')) ?>" class="brand-logo-login">
            </div>
        </div>

        <div class="auth-copy">
            <span class="auth-kicker"><?= e(t('tagline')) ?></span>
            <h1><?= e(t('login_hero_title')) ?></h1>
            <p><?= e(t('login_hero_desc')) ?></p>

            <div class="feature-list">
                <div class="feature-item">
                    <span class="feature-num">1</span>
                    <div>
                        <strong><?= e(t('login_feat1_title')) ?></strong>
                        <span><?= e(t('login_feat1_desc')) ?></span>
                    </div>
                </div>
                <div class="feature-item">
                    <span class="feature-num">2</span>
                    <div>
                        <strong><?= e(t('login_feat2_title')) ?></strong>
                        <span><?= e(t('login_feat2_desc')) ?></span>
                    </div>
                </div>
                <div class="feature-item">
                    <span class="feature-num">3</span>
                    <div>
                        <strong><?= e(t('login_feat3_title')) ?></strong>
                        <span><?= e(t('login_feat3_desc')) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="text-xs text-muted">
            SIMLAB &bull; <?= e(t('app_subtitle')) ?> &bull; <?= date('Y') ?>
        </div>
    </section>

    <section class="auth-form-side">
        <div class="auth-box">
            <div class="flex items-center justify-between mb-4">
                <div class="auth-mobile-brand brand-logo-link" style="margin-bottom:0;">
                    <img src="<?= e(app_url('assets/img/simlab-logo.png')) ?>" alt="SIMLAB" class="brand-logo-mobile">
                </div>
                <div style="margin-left:auto;">
                    <?= render_lang_switcher() ?>
                </div>
            </div>

            <h2><?= e(t('login_title')) ?></h2>
            <p class="subtitle"><?= e(t('login_subtitle')) ?></p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="identifier"><?= e(t('login_identifier')) ?></label>
                    <input type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" placeholder="<?= e(t('login_identifier_placeholder')) ?>" required autofocus>
                </div>

                <div class="form-group">
                    <label for="password"><?= e(t('login_password')) ?></label>
                    <input type="password" id="password" name="password" placeholder="<?= e(t('login_password_placeholder')) ?>" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg"><?= e(t('login_submit')) ?></button>
            </form>

            <div class="auth-divider"><span><?= e(t('login_or')) ?></span></div>

            <a href="<?= e(app_url('auth_github.php')) ?>" class="btn btn-github btn-block btn-lg">
                <?= render_svg_icon('github') ?>
                <span><?= e(t('login_github_btn')) ?></span>
            </a>
            <div class="field-hint" style="text-align:center;">
                <?= e(t('login_github_hint')) ?>
                <?php if (!$oauthReady): ?>
                    <span class="text-xs" style="display:block;color:var(--warning);margin-top:2px;"><?= e(t('login_oauth_unconfigured_hint')) ?></span>
                <?php endif; ?>
            </div>

            <div class="demo-section">
                <div class="demo-section-label">
                    <span><?= e(t('login_demo_label')) ?></span>
                    <span class="mono text-xs">pass: 123456</span>
                </div>
                <div class="demo-grid">
                    <button type="button" class="demo-card-btn" onclick="fillDemo('admin@lab.ac.id')">
                        <strong><?= e(t('role_admin')) ?></strong>
                        <small>admin@lab.ac.id</small>
                    </button>
                    <button type="button" class="demo-card-btn" onclick="fillDemo('dosen@lab.ac.id')">
                        <strong><?= e(t('role_dosen')) ?></strong>
                        <small>dosen@lab.ac.id</small>
                    </button>
                    <button type="button" class="demo-card-btn" onclick="fillDemo('asprak@lab.ac.id')">
                        <strong><?= e(t('role_asprak')) ?></strong>
                        <small>asprak@lab.ac.id</small>
                    </button>
                    <button type="button" class="demo-card-btn" onclick="fillDemo('praktikan@lab.ac.id')">
                        <strong><?= e(t('role_praktikan')) ?> (Andi)</strong>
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
    document.getElementById('identifier').focus();
}
</script>
</body>
</html>
