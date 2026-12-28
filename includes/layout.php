<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/github.php';

function nav_items_for_role(string $role): array
{
    return match ($role) {
        'admin' => [
            ['label' => 'Ringkasan Lab', 'short' => 'Beranda', 'href' => 'admin/dashboard.php', 'icon' => 'grid'],
            ['label' => 'Manajemen Akun', 'short' => 'Akun', 'href' => 'admin/users.php', 'icon' => 'users'],
            ['label' => 'MK & Plotting Kelas', 'short' => 'Kelas', 'href' => 'admin/courses.php', 'icon' => 'book'],
            ['label' => 'Peserta & Rekap CSV', 'short' => 'Rekap', 'href' => 'admin/enrollments.php', 'icon' => 'file'],
        ],
        'dosen' => [
            ['label' => 'Ringkasan Kelas', 'short' => 'Beranda', 'href' => 'dosen/dashboard.php', 'icon' => 'grid'],
            ['label' => 'Modul & Bobot Nilai', 'short' => 'Modul', 'href' => 'dosen/modules.php', 'icon' => 'book'],
            ['label' => 'Validasi Nilai & BAP', 'short' => 'Validasi', 'href' => 'dosen/validation.php', 'icon' => 'check'],
        ],
        'asprak' => [
            ['label' => 'Ringkasan Tugas', 'short' => 'Beranda', 'href' => 'asprak/dashboard.php', 'icon' => 'grid'],
            ['label' => 'Presensi, TTD & Validasi', 'short' => 'Absensi', 'href' => 'asprak/sessions.php', 'icon' => 'calendar'],
            ['label' => 'Koreksi & Penilaian', 'short' => 'Nilai', 'href' => 'asprak/grading.php', 'icon' => 'edit'],
        ],
        'praktikan' => [
            ['label' => 'Beranda Praktikan', 'short' => 'Beranda', 'href' => 'praktikan/dashboard.php', 'icon' => 'grid'],
            ['label' => 'Absen (Selfie, TTD & GPS)', 'short' => 'Absen', 'href' => 'praktikan/attendance.php', 'icon' => 'camera'],
            ['label' => 'Modul & Upload Laporan', 'short' => 'Laporan', 'href' => 'praktikan/submissions.php', 'icon' => 'upload'],
            ['label' => 'Transparansi Nilai', 'short' => 'Nilai', 'href' => 'praktikan/grades.php', 'icon' => 'award'],
        ],
        default => [],
    };
}

function greeting_by_hour(): string
{
    $h = (int)date('G');
    if ($h < 11) return 'Selamat pagi';
    if ($h < 15) return 'Selamat siang';
    if ($h < 18) return 'Selamat sore';
    return 'Selamat malam';
}

function render_svg_icon(string $name): string
{
    return match ($name) {
        'grid'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>',
        'users'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'book'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
        'file'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
        'check'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        'calendar' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
        'edit'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
        'upload'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>',
        'award'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>',
        'camera'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>',
        'menu'     => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>',
        'github'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0 0 24 12c0-6.63-5.37-12-12-12z"/></svg>',
        'pin'      => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>',
        'pen'      => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
        'logout'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
        'lab'      => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6"/><path d="M10 3v6.5L4.8 18.2A2 2 0 0 0 6.5 21h11a2 2 0 0 0 1.7-2.8L14 9.5V3"/><path d="M8.5 14h7"/></svg>',
        default    => '',
    };
}

function attendance_validation_badge(string $status): string
{
    return match ($status) {
        'approved' => '<span class="badge badge-success">Valid &amp; Disetujui</span>',
        'rejected' => '<span class="badge badge-danger">Ditolak Asprak</span>',
        default    => '<span class="badge badge-warning">Menunggu Validasi</span>',
    };
}

function render_header(string $pageTitle, array $user, string $activeHref, string $pageSubtitle = ''): void
{
    $flash = get_flash();
    $navItems = nav_items_for_role($user['role']);
    $roleBadgeClass = 'badge-' . e($user['role']);
    $hasGithub = !empty($user['github_username']);
    $GLOBALS['_SIMLAB_NAV_ITEMS'] = $navItems;
    $GLOBALS['_SIMLAB_ACTIVE_HREF'] = $activeHref;
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a2a66">
    <title><?= e($pageTitle) ?> — SIMLAB</title>
    <link rel="icon" type="image/png" href="<?= e(app_url('assets/img/simlab-icon.png')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleMobileSidebar(false)"></div>

<div class="app-shell">
    <aside class="sidebar" id="appSidebar">
        <div class="sidebar-top">
            <a href="<?= e(app_url(role_home($user['role']))) ?>" class="brand-logo-link" title="SIMLAB — Sistem Informasi Manajemen Laboratorium">
                <img src="<?= e(app_url('assets/img/simlab-logo.png')) ?>" alt="SIMLAB — Sistem Informasi Manajemen Laboratorium" class="brand-logo-img">
            </a>
            <button type="button" class="sidebar-close-btn" aria-label="Tutup menu" onclick="toggleMobileSidebar(false)">&times;</button>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-group-label">Menu <?= e(role_label($user['role'])) ?></div>
            <?php foreach ($navItems as $item): ?>
                <a class="nav-link <?= $activeHref === $item['href'] ? 'active' : '' ?>" href="<?= e(app_url($item['href'])) ?>">
                    <span class="nav-icon"><?= render_svg_icon($item['icon']) ?></span>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>

            <div class="nav-group-label" style="margin-top:14px;">Akun &amp; Integrasi</div>
            <a class="nav-link <?= $activeHref === 'profile.php' ? 'active' : '' ?>" href="<?= e(app_url('profile.php')) ?>">
                <span class="nav-icon"><?= render_svg_icon('github') ?></span>
                <span>Profil &amp; GitHub</span>
                <?php if (!$hasGithub && in_array($user['role'], ['asprak', 'praktikan'], true)): ?>
                    <span class="nav-badge-dot">Belum</span>
                <?php endif; ?>
            </a>
        </nav>

        <div class="sidebar-profile-card">
            <div class="sidebar-profile-top">
                <?= render_avatar($user, 'avatar-md') ?>
                <div class="sidebar-profile-info">
                    <div class="sidebar-profile-name"><?= e($user['name']) ?></div>
                    <div class="sidebar-profile-sub">
                        <?= $hasGithub ? '@' . e($user['github_username']) : e($user['nim_nip']) ?>
                    </div>
                </div>
            </div>
            <div class="sidebar-profile-actions">
                <a class="btn btn-outline btn-sm" href="<?= e(app_url('profile.php')) ?>">Profil</a>
                <a class="btn btn-outline btn-sm" href="<?= e(app_url('logout.php')) ?>">Keluar</a>
            </div>
        </div>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" aria-label="Buka menu navigasi" onclick="toggleMobileSidebar(true)">
                    <?= render_svg_icon('menu') ?>
                </button>
                <div style="min-width:0;">
                    <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle !== ''): ?>
                        <div class="topbar-subtitle"><?= e($pageSubtitle) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="topbar-right">
                <?php if ($hasGithub): ?>
                    <a href="<?= e($user['github_profile_url'] ?: ('https://github.com/' . $user['github_username'])) ?>" target="_blank" rel="noopener" class="github-badge-link" title="Profil GitHub terhubung">
                        <?= render_svg_icon('github') ?>
                        <span>@<?= e($user['github_username']) ?></span>
                    </a>
                <?php endif; ?>
                <span class="badge <?= $roleBadgeClass ?>"><?= e(role_label($user['role'])) ?></span>
            </div>
        </header>

        <main class="content-wrap">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>">
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>
    <?php
}

function render_footer(): void
{
    $navItems = $GLOBALS['_SIMLAB_NAV_ITEMS'] ?? [];
    $activeHref = (string)($GLOBALS['_SIMLAB_ACTIVE_HREF'] ?? '');
    ?>
        </main>
    </div>
</div>

<!-- Mobile Bottom Navigation Bar (otomatis tampil di layar HP <= 768px) -->
<?php if ($navItems): ?>
<nav class="mobile-bottom-nav" aria-label="Navigasi cepat mobile">
    <div class="mobile-bottom-nav-inner">
        <?php foreach ($navItems as $item): ?>
            <a class="bottom-nav-item <?= $activeHref === $item['href'] ? 'active' : '' ?>" href="<?= e(app_url($item['href'])) ?>">
                <?= render_svg_icon($item['icon']) ?>
                <span class="bn-label"><?= e($item['short'] ?? $item['label']) ?></span>
            </a>
        <?php endforeach; ?>
        <a class="bottom-nav-item <?= $activeHref === 'profile.php' ? 'active' : '' ?>" href="<?= e(app_url('profile.php')) ?>">
            <?= render_svg_icon('github') ?>
            <span class="bn-label">Profil</span>
        </a>
    </div>
</nav>
<?php endif; ?>

<!-- Modal Preview Foto Wajah / Tanda Tangan Digital -->
<div class="modal-backdrop" id="sigModal" onclick="if(event.target===this) closeSigModal()">
    <div class="modal-panel">
        <div class="modal-header">
            <strong id="sigModalTitle" style="font-size:14px;">Pratinjau Bukti Kehadiran</strong>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeSigModal()">Tutup</button>
        </div>
        <div class="modal-body">
            <img id="sigModalImg" src="" alt="Pratinjau gambar">
        </div>
    </div>
</div>

<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
</body>
</html>
    <?php
}
