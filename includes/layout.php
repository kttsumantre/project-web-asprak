<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/github.php';

function nav_items_for_role(string $role): array
{
    return match ($role) {
        'admin' => [
            ['label' => t('nav_admin_dashboard'),   'short' => t('nav_admin_dashboard_short'),   'href' => 'admin/dashboard.php',        'icon' => 'home'],
            ['label' => t('nav_admin_semesters'),   'short' => t('nav_admin_semesters_short'),   'href' => 'admin/semesters.php',        'icon' => 'layers'],
            ['label' => t('nav_admin_users'),       'short' => t('nav_admin_users_short'),       'href' => 'admin/users.php',            'icon' => 'users'],
            ['label' => t('nav_admin_courses'),     'short' => t('nav_admin_courses_short'),     'href' => 'admin/courses.php',          'icon' => 'book'],
            ['label' => t('nav_admin_recap'),       'short' => t('nav_admin_recap_short'),       'href' => 'admin/attendance_recap.php', 'icon' => 'calendar'],
            ['label' => t('nav_admin_enrollments'), 'short' => t('nav_admin_enrollments_short'), 'href' => 'admin/enrollments.php',      'icon' => 'file'],
        ],
        'dosen' => [
            ['label' => t('nav_dosen_dashboard'),   'short' => t('nav_dosen_dashboard_short'),   'href' => 'dosen/dashboard.php',        'icon' => 'home'],
            ['label' => t('nav_dosen_modules'),     'short' => t('nav_dosen_modules_short'),     'href' => 'dosen/modules.php',          'icon' => 'book'],
            ['label' => t('nav_dosen_validation'),  'short' => t('nav_dosen_validation_short'),  'href' => 'dosen/validation.php',       'icon' => 'check'],
        ],
        'asprak' => [
            ['label' => t('nav_asprak_dashboard'),  'short' => t('nav_asprak_dashboard_short'),  'href' => 'asprak/dashboard.php',       'icon' => 'home'],
            ['label' => t('nav_asprak_classroom'),  'short' => t('nav_asprak_classroom_short'),  'href' => 'asprak/classroom.php',       'icon' => 'book'],
            ['label' => t('nav_asprak_sessions'),   'short' => t('nav_asprak_sessions_short'),   'href' => 'asprak/sessions.php',        'icon' => 'calendar'],
            ['label' => t('nav_asprak_recap'),      'short' => t('nav_asprak_recap_short'),      'href' => 'asprak/attendance_recap.php','icon' => 'file'],
            ['label' => t('nav_asprak_grading'),        'short' => t('nav_asprak_grading_short'),        'href' => 'asprak/grading.php',          'icon' => 'edit'],
            ['label' => t('nav_asprak_github_monitor'), 'short' => t('nav_asprak_github_monitor_short'), 'href' => 'asprak/github_monitor.php',   'icon' => 'github'],
        ],
        'praktikan' => [
            ['label' => t('nav_praktikan_dashboard'),   'short' => t('nav_praktikan_dashboard_short'),   'href' => 'praktikan/dashboard.php',   'icon' => 'home'],
            ['label' => t('nav_praktikan_attendance'),  'short' => t('nav_praktikan_attendance_short'),  'href' => 'praktikan/attendance.php',  'icon' => 'camera'],
            ['label' => t('nav_praktikan_submissions'), 'short' => t('nav_praktikan_submissions_short'), 'href' => 'praktikan/submissions.php', 'icon' => 'upload'],
            ['label' => t('nav_praktikan_grades'),      'short' => t('nav_praktikan_grades_short'),      'href' => 'praktikan/grades.php',      'icon' => 'award'],
        ],
        default => [],
    };
}

function greeting_by_hour(): string
{
    $h = (int)date('G');
    if ($h < 11) return t('greeting_morning');
    if ($h < 15) return t('greeting_afternoon');
    if ($h < 18) return t('greeting_evening');
    return t('greeting_night');
}

function render_svg_icon(string $name): string
{
    return match ($name) {
        'grid'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>',
        'layers'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>',
        'users'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'home'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>',
        'user'     => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
        'book'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/></svg>',
        'file'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
        'check'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        'calendar' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/><path d="m9 16 2 2 4-4"/></svg>',
        'edit'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a.5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z"/></svg>',
        'upload'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>',
        'award'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526"/><circle cx="12" cy="8" r="6"/></svg>',
        'camera'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>',
        'menu'     => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>',
        'github'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0 0 24 12c0-6.63-5.37-12-12-12z"/></svg>',
        'google'   => '<svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"/><path fill="#34A853" d="M12 24c3.3 0 6.08-1.09 8.105-2.96l-3.88-3.05c-1.1.74-2.51 1.18-4.225 1.18-3.24 0-5.985-2.18-6.965-5.12H1.045v3.14C3.055 21.18 7.21 24 12 24Z"/><path fill="#FBBC05" d="M5.035 14.05c-.25-.74-.395-1.53-.395-2.35s.145-1.61.395-2.35V6.21H1.045A11.98 11.98 0 0 0 0 11.7c0 1.94.465 3.77 1.045 5.49l3.99-3.14Z"/><path fill="#EA4335" d="M12 4.75c1.8 0 3.41.62 4.685 1.83l3.51-3.51C18.075 1.19 15.3 0 12 0 7.21 0 3.055 2.82 1.045 6.91l3.99 3.14C6.015 7.11 8.76 4.75 12 4.75Z"/></svg>',
        'pin'      => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>',
        'pen'      => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
        'logout'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
        'lab'      => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6"/><path d="M10 3v6.5L4.8 18.2A2 2 0 0 0 6.5 21h11a2 2 0 0 0 1.7-2.8L14 9.5V3"/><path d="M8.5 14h7"/></svg>',
        'print'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>',
        'copy'     => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
        'lock'     => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
        'chart'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10"/><path d="M12 20V4"/><path d="M6 20v-6"/></svg>',
        'bell'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
        default    => '',
    };
}

function attendance_validation_badge(string $status): string
{
    return match ($status) {
        'approved' => '<span class="badge badge-success">' . e(t('badge_att_approved')) . '</span>',
        'rejected' => '<span class="badge badge-danger">' . e(t('badge_att_rejected')) . '</span>',
        default    => '<span class="badge badge-warning">' . e(t('badge_att_pending')) . '</span>',
    };
}

function attendance_status_label(string $status): string
{
    return match ($status) {
        'hadir' => t('att_hadir'),
        'izin'  => t('att_izin'),
        'sakit' => t('att_sakit'),
        'alpha' => t('att_alpha'),
        default => ucfirst($status),
    };
}

function render_header(string $pageTitle, array $user, string $activeHref, string $pageSubtitle = ''): void
{
    $flash = get_flash();
    $navItems = nav_items_for_role($user['role']);
    $roleBadgeClass = 'badge-' . e($user['role']);
    $hasGithub = !empty($user['github_username']);
    $pdo = get_db();
    $allSemesters = get_all_semesters($pdo);
    $selectedSem = get_selected_semester_id($pdo);

    $GLOBALS['_SIMLAB_NAV_ITEMS'] = $navItems;
    $GLOBALS['_SIMLAB_ACTIVE_HREF'] = $activeHref;
    ?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0f2f6b">
    <title><?= e($pageTitle) ?> — SIMLAB UP</title>
    <link rel="icon" type="image/png" href="<?= e(app_url('assets/img/simlab-icon.png')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body>
<div class="sidebar-backdrop no-print" id="sidebarBackdrop" onclick="toggleMobileSidebar(false)"></div>

<div class="app-shell">
    <aside class="sidebar no-print" id="appSidebar">
        <div class="sidebar-top">
            <a href="<?= e(app_url(role_home($user['role']))) ?>" class="brand-logo-link" title="SIMLAB UP — <?= e(t('app_subtitle')) ?>">
                <img src="<?= e(app_url('assets/img/simlab-logo.png')) ?>" alt="SIMLAB UP" class="brand-logo-img">
            </a>
            <button type="button" class="sidebar-close-btn" aria-label="<?= e(t('close')) ?>" onclick="toggleMobileSidebar(false)">&times;</button>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-group-label"><?= e(t('nav_menu_prefix')) ?> <?= e(role_label($user['role'])) ?></div>
            <?php foreach ($navItems as $item): ?>
                <a class="nav-link <?= $activeHref === $item['href'] ? 'active' : '' ?>" href="<?= e(app_url($item['href'])) ?>">
                    <span class="nav-icon"><?= render_svg_icon($item['icon']) ?></span>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>

            <div class="nav-group-label" style="margin-top:14px;"><?= e(t('nav_account_section')) ?></div>
            <a class="nav-link <?= $activeHref === 'profile.php' ? 'active' : '' ?>" href="<?= e(app_url('profile.php')) ?>">
                <span class="nav-icon"><?= render_svg_icon('github') ?></span>
                <span><?= e(t('nav_profile_github')) ?></span>
                <?php if (!$hasGithub && in_array($user['role'], ['asprak', 'praktikan'], true)): ?>
                    <span class="nav-badge-dot"><?= e(t('nav_not_linked')) ?></span>
                <?php endif; ?>
            </a>

            <?php if (in_array($user['role'], ['asprak', 'admin', 'dosen'], true)): ?>
                <a class="nav-link <?= $activeHref === 'portfolio.php' ? 'active' : '' ?>" href="<?= e(app_url('portfolio.php')) ?>">
                    <span class="nav-icon"><?= render_svg_icon('award') ?></span>
                    <span><?= e(t('nav_portfolio')) ?></span>
                </a>
            <?php endif; ?>
        </nav>

        <?php if ($allSemesters): ?>
            <div class="mobile-semester-box">
                <form method="GET" action="<?= e(app_url('semester_switch.php')) ?>">
                    <label for="mobileSemesterSelect"><?= e(t('semester_label')) ?></label>
                    <select id="mobileSemesterSelect" name="semester_id" onchange="this.form.submit()">
                        <option value="all" <?= $selectedSem === 'all' ? 'selected' : '' ?>><?= e(t('all_semesters')) ?></option>
                        <?php foreach ($allSemesters as $sem): ?>
                            <option value="<?= (int)$sem['id'] ?>" <?= (string)$selectedSem === (string)$sem['id'] ? 'selected' : '' ?>>
                                <?= e($sem['name']) ?><?= (int)$sem['is_active'] === 1 ? ' ★' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        <?php endif; ?>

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
                <a class="btn btn-outline btn-sm" href="<?= e(app_url('profile.php')) ?>"><?= render_svg_icon('user') ?> <?= e(t('profile')) ?></a>
                <a class="btn btn-outline btn-sm" href="<?= e(app_url('logout.php')) ?>"
                   data-confirm="<?= e(l('Anda yakin ingin keluar dari akun SIMLAB UP?', 'Are you sure you want to sign out of SIMLAB UP?')) ?>"
                   data-confirm-title="<?= e(l('Konfirmasi Keluar', 'Confirm Sign Out')) ?>"
                   data-confirm-ok="<?= e(l('Ya, Keluar', 'Yes, Sign Out')) ?>"
                   data-confirm-cancel="<?= e(t('cancel')) ?>"
                   data-confirm-tone="danger"><?= render_svg_icon('logout') ?> <?= e(t('logout')) ?></a>
            </div>
        </div>

        <!-- Crisp Universitas Pancasila Bottom Wave Accent -->
        <svg class="sidebar-wave-bg" viewBox="0 0 268 150" preserveAspectRatio="none" fill="none" aria-hidden="true">
            <path d="M0 42 C58 52, 130 92, 268 112 L268 150 L0 150 Z" fill="#ebf2ff"/>
            <path d="M0 68 C58 76, 136 112, 232 150 L0 150 Z" fill="#f5b82e"/>
            <path d="M0 84 C52 94, 122 122, 198 150 L0 150 Z" fill="#0f2f6b"/>
        </svg>
    </aside>

    <div class="main-area">
        <header class="topbar no-print">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" aria-label="Menu" onclick="toggleMobileSidebar(true)">
                    <?= render_svg_icon('menu') ?>
                </button>
                <a href="<?= e(app_url(role_home($user['role']))) ?>" class="mobile-topbar-brand" aria-label="SIMLAB UP">
                    <img src="<?= e(app_url('assets/img/simlab-logo-light.png')) ?>" alt="SIMLAB UP" class="mobile-topbar-logo">
                </a>
                <div class="topbar-heading-wrap" style="min-width:0;">
                    <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle !== ''): ?>
                        <div class="topbar-subtitle"><?= e($pageSubtitle) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="topbar-right">
                <?php if ($allSemesters): ?>
                    <form method="GET" action="<?= e(app_url('semester_switch.php')) ?>" class="semester-switcher-form" title="<?= e(t('semester_label')) ?>">
                        <select name="semester_id" class="semester-switcher" onchange="this.form.submit()" aria-label="<?= e(t('semester_label')) ?>">
                            <option value="all" <?= $selectedSem === 'all' ? 'selected' : '' ?>><?= e(t('all_semesters')) ?></option>
                            <?php foreach ($allSemesters as $sem): ?>
                                <option value="<?= (int)$sem['id'] ?>" <?= (string)$selectedSem === (string)$sem['id'] ? 'selected' : '' ?>>
                                    <?= e($sem['name']) ?><?= (int)$sem['is_active'] === 1 ? ' ★' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php endif; ?>

                <?= render_lang_switcher() ?>

                <span class="badge <?= $roleBadgeClass ?> topbar-role-badge"><?= e(role_label($user['role'])) ?></span>
            </div>
            <svg class="mobile-topbar-wave" viewBox="0 0 390 18" preserveAspectRatio="none" aria-hidden="true">
                <path d="M0 10 C90 22, 220 0, 390 12 L390 18 L0 18 Z" fill="#f5b82e" opacity="0.95"/>
                <path d="M0 14 C110 4, 240 22, 390 14 L390 18 L0 18 Z" fill="#f4f7fc"/>
            </svg>
        </header>

        <main class="content-wrap">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> no-print" role="status">
                    <span class="alert-content">
                        <span class="alert-icon" aria-hidden="true">
                            <?php if ($flash['type'] === 'error'): ?>
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            <?php else: ?>
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                            <?php endif; ?>
                        </span>
                        <span><?= e($flash['message']) ?></span>
                    </span>
                    <button type="button" class="alert-dismiss" aria-label="<?= e(t('close')) ?>" onclick="this.parentElement.remove()">&times;</button>
                </div>
            <?php endif; ?>
    <?php
}

function render_footer(): void
{
    $navItems = $GLOBALS['_SIMLAB_NAV_ITEMS'] ?? [];
    $activeHref = (string)($GLOBALS['_SIMLAB_ACTIVE_HREF'] ?? '');
    $bottomItems = array_slice($navItems, 0, 4);
    ?>
        </main>
    </div>
</div>

<!-- Mobile Bottom Navigation Bar -->
<?php if ($bottomItems): ?>
<nav class="mobile-bottom-nav no-print" aria-label="Mobile navigation">
    <div class="mobile-bottom-nav-inner">
        <?php foreach ($bottomItems as $item): ?>
            <a class="bottom-nav-item <?= $activeHref === $item['href'] ? 'active' : '' ?>" href="<?= e(app_url($item['href'])) ?>">
                <?= render_svg_icon($item['icon']) ?>
                <span class="bn-label"><?= e($item['short'] ?? $item['label']) ?></span>
            </a>
        <?php endforeach; ?>
        <a class="bottom-nav-item <?= $activeHref === 'profile.php' ? 'active' : '' ?>" href="<?= e(app_url('profile.php')) ?>">
            <?= render_svg_icon('github') ?>
            <span class="bn-label"><?= e(t('profile')) ?></span>
        </a>
    </div>
</nav>
<?php endif; ?>

<!-- Modal Preview Foto / Tanda Tangan / Bukti -->
<div class="modal-backdrop no-print" id="sigModal" onclick="if(event.target===this) closeSigModal()">
    <div class="modal-panel">
        <div class="modal-header">
            <strong id="sigModalTitle" style="font-size:14px;"><?= e(t('preview')) ?></strong>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeSigModal()"><?= e(t('close')) ?></button>
        </div>
        <div class="modal-body">
            <img id="sigModalImg" src="" alt="<?= e(t('preview')) ?>">
        </div>
    </div>
</div>

<!-- Global Custom Confirmation Modal (Tanpa alert/confirm bawaan browser) -->
<div class="modal-backdrop no-print" id="simlabConfirmModal" role="dialog" aria-modal="true" aria-labelledby="simlabConfirmTitle" onclick="if(event.target===this) closeConfirmModal()">
    <div class="modal-panel confirm-modal-panel">
        <div class="confirm-modal-body">
            <div class="confirm-icon-circle tone-danger" id="simlabConfirmIcon" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </div>
            <h3 class="confirm-modal-title" id="simlabConfirmTitle"><?= e(l('Konfirmasi Aksi', 'Confirm Action')) ?></h3>
            <p class="confirm-modal-msg" id="simlabConfirmMessage"></p>
        </div>
        <div class="confirm-modal-actions">
            <button type="button" class="btn btn-outline" id="simlabConfirmCancel" onclick="closeConfirmModal()"><?= e(t('cancel')) ?></button>
            <button type="button" class="btn btn-danger" id="simlabConfirmOk"><?= e(l('Ya, Lanjutkan', 'Yes, Continue')) ?></button>
        </div>
    </div>
</div>

<!-- Global In-Browser File Preview Modal (Tanpa Auto-Download) -->
<div class="modal-backdrop no-print" id="filePreviewModal" role="dialog" aria-modal="true" aria-labelledby="filePreviewTitle" onclick="if(event.target===this) closeFilePreview()">
    <div class="modal-panel preview-modal-panel">
        <div class="modal-header">
            <div style="min-width:0;flex:1;">
                <strong id="filePreviewTitle" style="font-size:14.5px;color:var(--brand-navy);display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e(t('preview')) ?></strong>
                <span id="filePreviewMeta" class="text-xs text-muted"></span>
            </div>
            <div class="flex gap-2" style="flex-shrink:0;">
                <a href="#" id="filePreviewDownload" class="btn btn-primary btn-sm" download>&#8681; <?= e(t('download')) ?></a>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeFilePreview()"><?= e(t('close')) ?></button>
            </div>
        </div>
        <div class="preview-modal-body" id="filePreviewBody"></div>
    </div>
</div>

<script>
window.SIMLAB_I18N = <?= json_encode([
    'ready_all' => t('js_ready_all'),
    'ready_partial' => t('js_ready_partial'),
    'excuse_submit' => t('js_excuse_submit'),
    'cam_opening' => t('js_cam_opening'),
    'cam_ready' => t('js_cam_ready'),
    'cam_captured' => t('js_cam_captured'),
    'cam_file_ready' => t('js_cam_file_ready'),
    'cam_error' => t('js_cam_error'),
    'geo_detecting' => t('js_geo_detecting'),
    'geo_detected' => t('js_geo_detected'),
    'geo_denied' => t('js_geo_denied'),
    'geo_fallback' => t('js_geo_fallback'),
    'alert_selfie' => t('js_alert_selfie'),
    'alert_sig' => t('js_alert_sig'),
    'att_izin' => t('att_izin'),
    'att_sakit' => t('att_sakit'),
    'copied' => t('copied'),
    'confirm_title' => l('Konfirmasi Aksi', 'Confirm Action'),
    'confirm_ok' => l('Ya, Lanjutkan', 'Yes, Continue'),
    'confirm_cancel' => t('cancel'),
    'notice_ok' => l('Mengerti', 'OK'),
], JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
</body>
</html>
    <?php
}
