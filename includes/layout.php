<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function nav_items_for_role(string $role): array
{
    return match ($role) {
        'admin' => [
            ['label' => 'Dashboard Admin', 'href' => 'admin/dashboard.php', 'icon' => 'grid'],
            ['label' => 'Manajemen Akun', 'href' => 'admin/users.php', 'icon' => 'users'],
            ['label' => 'MK & Kelas Lab', 'href' => 'admin/courses.php', 'icon' => 'book'],
            ['label' => 'Peserta & Rekap', 'href' => 'admin/enrollments.php', 'icon' => 'file'],
        ],
        'dosen' => [
            ['label' => 'Dashboard Dosen', 'href' => 'dosen/dashboard.php', 'icon' => 'grid'],
            ['label' => 'Modul & Bobot Nilai', 'href' => 'dosen/modules.php', 'icon' => 'book'],
            ['label' => 'Validasi Nilai & BAP', 'href' => 'dosen/validation.php', 'icon' => 'check'],
        ],
        'asprak' => [
            ['label' => 'Dashboard Asprak', 'href' => 'asprak/dashboard.php', 'icon' => 'grid'],
            ['label' => 'Presensi & BAP', 'href' => 'asprak/sessions.php', 'icon' => 'calendar'],
            ['label' => 'Koreksi & Penilaian', 'href' => 'asprak/grading.php', 'icon' => 'edit'],
        ],
        'praktikan' => [
            ['label' => 'Dashboard Praktikan', 'href' => 'praktikan/dashboard.php', 'icon' => 'grid'],
            ['label' => 'Presensi Sesi', 'href' => 'praktikan/attendance.php', 'icon' => 'calendar'],
            ['label' => 'Modul & Upload Laporan', 'href' => 'praktikan/submissions.php', 'icon' => 'upload'],
            ['label' => 'Transparansi Nilai', 'href' => 'praktikan/grades.php', 'icon' => 'award'],
        ],
        default => [],
    };
}

function render_svg_icon(string $name): string
{
    return match ($name) {
        'grid'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>',
        'users'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'book'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
        'file'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
        'check'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        'calendar' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
        'edit'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
        'upload'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>',
        'award'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>',
        'logout'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
        default    => '',
    };
}

function render_header(string $pageTitle, array $user, string $activeHref): void
{
    $flash = get_flash();
    $navItems = nav_items_for_role($user['role']);
    $roleBadgeClass = 'badge-' . e($user['role']);
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — SIM-LAB Asprak</title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="appSidebar">
        <div class="sidebar-header">
            <div class="brand-mark">
                <div class="brand-icon">SL</div>
                <div>
                    <div>SIM-LAB</div>
                    <div style="font-size:11px;font-weight:500;color:#94a3b8;">Portal Asprak &amp; Lab</div>
                </div>
            </div>
        </div>

        <div class="sidebar-role-banner">
            <div class="user-name"><?= e($user['name']) ?></div>
            <div class="user-meta">
                <span><?= e($user['nim_nip']) ?></span>
                <span>&bull;</span>
                <span><?= e(role_label($user['role'])) ?></span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section-label">Menu Utama</div>
            <?php foreach ($navItems as $item): ?>
                <a class="nav-link <?= $activeHref === $item['href'] ? 'active' : '' ?>" href="<?= e(app_url($item['href'])) ?>">
                    <span class="nav-icon"><?= render_svg_icon($item['icon']) ?></span>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <a class="btn btn-ghost btn-block" href="<?= e(app_url('logout.php')) ?>">
                <?= render_svg_icon('logout') ?>
                <span>Keluar Akun</span>
            </a>
        </div>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" onclick="document.getElementById('appSidebar').classList.toggle('open')">&#9776; Menu</button>
                <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
            </div>
            <div class="topbar-right">
                <span class="badge <?= $roleBadgeClass ?>"><?= e(role_label($user['role'])) ?></span>
                <span class="text-sm text-muted"><?= e($user['department']) ?></span>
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
    ?>
        </main>
    </div>
</div>
</body>
</html>
    <?php
}
