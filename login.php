<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/config/github_oauth.php';
require_once __DIR__ . '/config/google_oauth.php';

if ($user = current_user()) {
    redirect(role_home($user['role']));
}

$pdo = get_db();

$activeSemesterName = '';
try {
    $semStmt = $pdo->query('SELECT name FROM semesters WHERE is_active = 1 ORDER BY id DESC LIMIT 1');
    $semRow = $semStmt ? $semStmt->fetch() : false;
    if ($semRow && !empty($semRow['name'])) {
        $activeSemesterName = (string)$semRow['name'];
    }
} catch (Throwable $e) {
    $activeSemesterName = '';
}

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
$googleOauthReady = google_oauth_configured();
?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#08275b">
    <title><?= e(t('login_title')) ?> — SIMLAB UP</title>
    <link rel="icon" type="image/png" href="<?= e(app_url('assets/img/simlab-icon.png')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-page">

    <!-- LEFT PANEL: Campus Building + Deep Navy Overlay + Geometric Curves + Prominent Borderless SIMLAB UP Logo -->
    <section class="auth-showcase" aria-label="SIMLAB UP Universitas Pancasila">
        <div class="auth-showcase-photo" aria-hidden="true"></div>
        <div class="auth-showcase-scrim" aria-hidden="true"></div>
        <div class="auth-showcase-dots" aria-hidden="true"></div>

        <!-- Refined Architectural Top-Left & Bottom Sweeping Curves -->
        <svg class="auth-showcase-ribbon-top" viewBox="0 0 380 220" fill="none" aria-hidden="true">
            <path d="M-20 185 C48 100, 132 45, 295 -10 L375 -10 C205 52, 92 115, -20 212 Z" fill="#1266c5" opacity="0.42"/>
            <path d="M-20 132 C42 64, 112 22, 232 -10 L264 -10 C138 30, 64 78, -20 156 Z" fill="#f5b51b" opacity="0.92"/>
        </svg>

        <svg class="auth-showcase-ribbon-bottom" viewBox="0 0 760 220" preserveAspectRatio="none" fill="none" aria-hidden="true">
            <path d="M180 220 C355 182, 520 132, 760 8 L760 220 Z" fill="#1266c5" opacity="0.32"/>
            <path d="M275 220 C430 184, 578 134, 760 38 L760 68 C592 145, 452 188, 322 220 Z" fill="#f5b51b" opacity="0.92"/>
        </svg>

        <!-- Seamless Organic Wave Separator Blending Into Right Surface -->
        <svg class="auth-showcase-curve" viewBox="0 0 150 900" preserveAspectRatio="none" fill="none" aria-hidden="true">
            <path d="M150 0 L150 900 L42 900 C-18 650, -14 250, 48 0 Z" fill="#eaf2ff" opacity="0.55"/>
            <path d="M150 0 L150 900 L72 900 C8 650, 12 250, 76 0 Z" fill="#f4f7fc"/>
        </svg>

        <div class="auth-showcase-inner">
            <!-- Top Logo (Prominent & Zero Background) + Active Semester -->
            <header class="auth-showcase-top">
                <img src="<?= e(app_url('assets/img/simlab-logo-light.png')) ?>" alt="SIMLAB UP — <?= e(t('app_subtitle')) ?>" class="brand-logo-login">
                <?php if ($activeSemesterName !== ''): ?>
                    <div class="auth-semester-pill">
                        <span class="auth-live-dot" aria-hidden="true"></span>
                        <span><?= e($activeSemesterName) ?></span>
                    </div>
                <?php endif; ?>
            </header>

            <!-- Main Headline & 4 Feature Icon Cards -->
            <div class="auth-showcase-main">
                <h1 class="auth-headline">
                    <?= e(t('login_hero_title_1')) ?><br>
                    <?= e(t('login_hero_title_2')) ?> <span class="auth-headline-gold"><?= e(t('login_hero_title_gold')) ?></span>
                </h1>
                <p class="auth-lead"><?= e(t('login_hero_desc')) ?></p>

                <div class="auth-feature-tiles">
                    <div class="auth-feature-tile">
                        <div class="auth-tile-icon" aria-hidden="true">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2.5"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/></svg>
                        </div>
                        <span><?= e(t('login_tile_1')) ?></span>
                    </div>

                    <div class="auth-feature-tile">
                        <div class="auth-tile-icon" aria-hidden="true">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="m9 14 2 2 4-4"/></svg>
                        </div>
                        <span><?= e(t('login_tile_2')) ?></span>
                    </div>

                    <div class="auth-feature-tile">
                        <div class="auth-tile-icon" aria-hidden="true">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10"/><path d="M12 20V4"/><path d="M6 20v-6"/></svg>
                        </div>
                        <span><?= e(t('login_tile_3')) ?></span>
                    </div>

                    <div class="auth-feature-tile">
                        <div class="auth-tile-icon" aria-hidden="true">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </div>
                        <span><?= e(t('login_tile_4')) ?></span>
                    </div>
                </div>
            </div>

            <!-- Bottom Universitas Pancasila Identity -->
            <footer class="auth-showcase-foot">
                <div class="auth-uni-sign">
                    <span class="auth-uni-name"><?= e(t('app_university')) ?></span>
                    <span class="auth-uni-motto"><?= e(t('app_motto')) ?></span>
                </div>
            </footer>
        </div>
    </section>

    <!-- RIGHT PANEL: Calm Light Surface + Elevated White Login Card + 4 Quick Demo Accounts -->
    <section class="auth-form-side">
        <div class="auth-card">
            <!-- Mobile Brand Banner (visible <= 1120px) — Zero box behind logo -->
            <div class="auth-mobile-banner">
                <img src="<?= e(app_url('assets/img/simlab-logo-light.png')) ?>" alt="SIMLAB UP" class="brand-logo-mobile">
                <?php if ($activeSemesterName !== ''): ?>
                    <span class="auth-mobile-semester"><?= e($activeSemesterName) ?></span>
                <?php endif; ?>
            </div>

            <!-- Language Switcher Top Right (Floated neatly so zero vertical bloat) -->
            <div class="auth-card-topbar">
                <?= render_lang_switcher() ?>
            </div>

            <!-- Official SIMLAB UP Logo inside Login Card (Zero Background) -->
            <div class="auth-card-logo">
                <img src="<?= e(app_url('assets/img/simlab-logo.png')) ?>" alt="SIMLAB UP — <?= e(t('app_subtitle')) ?>" class="brand-logo-card">
            </div>

            <div class="auth-card-header">
                <h2><?= e(t('login_welcome_heading')) ?></h2>
                <p class="subtitle"><?= e(t('login_subtitle')) ?></p>
            </div>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> auth-alert">
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error auth-alert">
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="" class="auth-form">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="identifier"><?= e(t('login_identifier')) ?></label>
                    <div class="input-icon-wrap">
                        <span class="input-leading-icon" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </span>
                        <input
                            type="text"
                            id="identifier"
                            name="identifier"
                            value="<?= e($identifier) ?>"
                            placeholder="<?= e(t('login_identifier_placeholder')) ?>"
                            autocomplete="username"
                            required
                            autofocus
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="password"><?= e(t('login_password')) ?></label>
                    <div class="input-icon-wrap">
                        <span class="input-leading-icon" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </span>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="<?= e(t('login_password_placeholder')) ?>"
                            autocomplete="current-password"
                            required
                        >
                        <button
                            type="button"
                            class="password-toggle-btn"
                            id="togglePasswordBtn"
                            aria-label="<?= e(t('login_show_password')) ?>"
                            data-label-show="<?= e(t('login_show_password')) ?>"
                            data-label-hide="<?= e(t('login_hide_password')) ?>"
                        >
                            <svg class="icon-eye-open" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="icon-eye-closed" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none;"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg auth-submit-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                    <span><?= e(t('login_submit')) ?></span>
                </button>
            </form>

            <div class="auth-divider"><span><?= e(t('login_or')) ?></span></div>

            <div class="auth-oauth-stack">
                <a href="<?= e(app_url('auth_github.php')) ?>" class="btn btn-block auth-oauth-btn auth-github-btn">
                    <span class="oauth-btn-logo" aria-hidden="true">
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="#24292f"><path d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0 0 24 12c0-6.63-5.37-12-12-12z"/></svg>
                    </span>
                    <span><?= e(t('login_github_btn')) ?></span>
                </a>
                <a href="<?= e(app_url('auth_google_login.php')) ?>" class="btn btn-block auth-oauth-btn auth-google-btn">
                    <span class="oauth-btn-logo" aria-hidden="true">
                        <svg width="19" height="19" viewBox="0 0 24 24"><path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"/><path fill="#34A853" d="M12 24c3.3 0 6.08-1.09 8.105-2.96l-3.88-3.05c-1.1.74-2.51 1.18-4.225 1.18-3.24 0-5.985-2.18-6.965-5.12H1.045v3.14C3.055 21.18 7.21 24 12 24Z"/><path fill="#FBBC05" d="M5.035 14.05c-.25-.74-.395-1.53-.395-2.35s.145-1.61.395-2.35V6.21H1.045A11.98 11.98 0 0 0 0 11.7c0 1.94.465 3.77 1.045 5.49l3.99-3.14Z"/><path fill="#EA4335" d="M12 4.75c1.8 0 3.41.62 4.685 1.83l3.51-3.51C18.075 1.19 15.3 0 12 0 7.21 0 3.055 2.82 1.045 6.91l3.99 3.14C6.015 7.11 8.76 4.75 12 4.75Z"/></svg>
                    </span>
                    <span><?= e(t('login_google_btn')) ?></span>
                </a>
            </div>
            <div class="field-hint auth-github-hint">
                <?= e(t('login_github_hint')) ?>
                <?php if (!$oauthReady): ?>
                    <span class="text-xs" style="display:block;color:var(--warning);margin-top:2px;"><?= e(t('login_oauth_unconfigured_hint')) ?></span>
                <?php endif; ?>
                <?php if (!$googleOauthReady): ?>
                    <span class="text-xs" style="display:block;color:var(--warning);margin-top:2px;"><?= e(t('login_google_unconfigured_hint')) ?></span>
                <?php endif; ?>
            </div>

            <!-- WAJIB: 4 Quick Demo Accounts (Credential & Fungsi Dipertahankan 100%) -->
            <div class="demo-section">
                <div class="demo-section-label">
                    <span id="demoLabelText" data-default="<?= e(t('login_demo_label')) ?>" data-filled="<?= e(t('login_demo_filled')) ?>"><?= e(t('login_demo_label')) ?></span>
                    <span class="demo-pass-pill mono">pass: 123456</span>
                </div>
                <div class="demo-grid">
                    <button type="button" class="demo-card-btn" data-demo-role="admin" onclick="fillDemo('admin@lab.ac.id', this)">
                        <span class="demo-role-head">
                            <span class="demo-role-dot dot-admin"></span>
                            <strong><?= e(t('role_admin')) ?></strong>
                        </span>
                        <small>admin@lab.ac.id</small>
                    </button>
                    <button type="button" class="demo-card-btn" data-demo-role="dosen" onclick="fillDemo('dosen@lab.ac.id', this)">
                        <span class="demo-role-head">
                            <span class="demo-role-dot dot-dosen"></span>
                            <strong><?= e(t('role_dosen')) ?></strong>
                        </span>
                        <small>dosen@lab.ac.id</small>
                    </button>
                    <button type="button" class="demo-card-btn" data-demo-role="asprak" onclick="fillDemo('asprak@lab.ac.id', this)">
                        <span class="demo-role-head">
                            <span class="demo-role-dot dot-asprak"></span>
                            <strong><?= e(t('role_asprak')) ?></strong>
                        </span>
                        <small>asprak@lab.ac.id</small>
                    </button>
                    <button type="button" class="demo-card-btn" data-demo-role="praktikan" onclick="fillDemo('praktikan@lab.ac.id', this)">
                        <span class="demo-role-head">
                            <span class="demo-role-dot dot-praktikan"></span>
                            <strong><?= e(t('role_praktikan')) ?></strong>
                        </span>
                        <small>praktikan@lab.ac.id</small>
                    </button>
                </div>
            </div>

            <div class="auth-card-footer">
                &copy; <?= date('Y') ?> SIMLAB UP. <?= e(t('app_university')) ?>
            </div>
        </div>
    </section>
</div>

<script>
(function () {
    var toggleBtn = document.getElementById('togglePasswordBtn');
    var pwInput = document.getElementById('password');
    if (toggleBtn && pwInput) {
        toggleBtn.addEventListener('click', function () {
            var isHidden = pwInput.type === 'password';
            pwInput.type = isHidden ? 'text' : 'password';
            var openIcon = toggleBtn.querySelector('.icon-eye-open');
            var closedIcon = toggleBtn.querySelector('.icon-eye-closed');
            if (openIcon) openIcon.style.display = isHidden ? 'none' : '';
            if (closedIcon) closedIcon.style.display = isHidden ? '' : 'none';
            toggleBtn.setAttribute('aria-label', isHidden ? toggleBtn.dataset.labelHide : toggleBtn.dataset.labelShow);
            pwInput.focus();
        });
    }
})();

function fillDemo(email, btn) {
    var idEl = document.getElementById('identifier');
    var pwEl = document.getElementById('password');
    idEl.value = email;
    pwEl.value = '123456';

    document.querySelectorAll('.demo-card-btn').forEach(function (el) {
        el.classList.remove('selected');
    });
    if (btn) btn.classList.add('selected');

    idEl.classList.remove('input-pulse');
    pwEl.classList.remove('input-pulse');
    void idEl.offsetWidth;
    idEl.classList.add('input-pulse');
    pwEl.classList.add('input-pulse');

    var lbl = document.getElementById('demoLabelText');
    if (lbl && lbl.dataset.filled) {
        lbl.textContent = lbl.dataset.filled;
        lbl.classList.add('is-filled');
    }
    idEl.focus();
}
</script>
</body>
</html>
