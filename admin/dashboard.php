<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('admin');
$pdo = get_db();

$selectedSem = get_selected_semester_id($pdo);
$semWhere = $selectedSem !== 'all' ? ' WHERE co.semester_id = ' . (int)$selectedSem : '';

$counts = [
    'dosen'     => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'dosen' AND is_active = 1")->fetchColumn(),
    'asprak'    => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'asprak' AND is_active = 1")->fetchColumn(),
    'praktikan' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'praktikan' AND is_active = 1")->fetchColumn(),
    'classes'   => (int)$pdo->query("SELECT COUNT(*) FROM classes cl INNER JOIN courses co ON co.id = cl.course_id{$semWhere}")->fetchColumn(),
];

$classes = $pdo->query(
    "SELECT cl.*, co.code AS course_code, co.name AS course_name, sem.name AS semester_name,
            d.name AS dosen_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id) AS total_praktikan,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.validation_status = 'approved') AS approved_count
     FROM classes cl
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN semesters sem ON sem.id = co.semester_id
     INNER JOIN users d ON d.id = cl.dosen_id
     {$semWhere}
     ORDER BY cl.id DESC"
)->fetchAll();

$recentSessions = $pdo->query(
    'SELECT s.*, cl.class_name, co.code AS course_code, u.name AS asprak_name, u.github_username, u.github_avatar_url
     FROM sessions s
     INNER JOIN classes cl ON cl.id = s.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users u ON u.id = s.created_by
     ORDER BY s.id DESC LIMIT 6'
)->fetchAll();

render_header(
    t('adm_dash_title'),
    $user,
    'admin/dashboard.php',
    t('adm_dash_sub')
);
?>

<section class="hero-welcome">
    <div class="hero-welcome-left">
        <?= render_avatar($user, 'avatar-lg') ?>
        <div>
            <h2><?= e(greeting_by_hour()) ?>, <?= e($user['name']) ?></h2>
            <p><?= e(t('adm_dash_hero_meta', ['classes' => $counts['classes'], 'asprak' => $counts['asprak'], 'praktikan' => $counts['praktikan']])) ?></p>
        </div>
    </div>
    <div class="hero-welcome-actions">
        <a href="<?= e(app_url('admin/users.php')) ?>" class="btn btn-primary"><?= render_svg_icon('users') ?> <?= e(t('nav_admin_users')) ?></a>
        <a href="<?= e(app_url('admin/courses.php')) ?>" class="btn btn-outline"><?= render_svg_icon('book') ?> <?= e(t('nav_admin_courses')) ?></a>
    </div>
</section>

<div class="guide-banner" data-guide-key="admin_v1">
    <div class="guide-header">
        <div class="guide-header-left">
            <span class="guide-header-icon" aria-hidden="true"><?= render_svg_icon('layers') ?></span>
            <div>
                <h3><?= e(t('adm_guide_title')) ?></h3>
                <p><?= e(t('adm_guide_sub')) ?></p>
            </div>
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="dismissGuide('admin_v1')"><?= e(t('hide')) ?></button>
    </div>
    <div class="guide-steps">
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 1])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('users') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('adm_guide_1_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('adm_guide_1_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('admin/users.php')) ?>"><?= e(t('nav_admin_users')) ?> &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 2])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('book') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('adm_guide_2_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('adm_guide_2_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('admin/courses.php')) ?>"><?= e(t('nav_admin_courses')) ?> &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 3])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('calendar') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('adm_guide_3_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('adm_guide_3_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('admin/attendance_recap.php')) ?>"><?= e(t('nav_admin_recap')) ?> &rarr;</a>
        </div>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card stat-accent-navy">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('book') ?></span>
                    <span class="stat-label"><?= e(t('adm_kpi_classes')) ?></span>
                </span>
                <span class="stat-icon teal"><?= render_svg_icon('book') ?></span>
            </div>
            <div class="stat-value"><?= $counts['classes'] ?></div>
            <div class="stat-sub"><?= e(t('adm_kpi_classes_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('admin/courses.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card stat-accent-green">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('users') ?></span>
                    <span class="stat-label"><?= e(t('adm_kpi_dosen')) ?></span>
                </span>
                <span class="stat-icon green"><?= render_svg_icon('users') ?></span>
            </div>
            <div class="stat-value"><?= $counts['dosen'] ?></div>
            <div class="stat-sub"><?= e(t('adm_kpi_dosen_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('admin/users.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card stat-accent-amber">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('award') ?></span>
                    <span class="stat-label"><?= e(t('adm_kpi_asprak')) ?></span>
                </span>
                <span class="stat-icon amber"><?= render_svg_icon('award') ?></span>
            </div>
            <div class="stat-value"><?= $counts['asprak'] ?></div>
            <div class="stat-sub"><?= e(t('adm_kpi_asprak_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('admin/users.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('users') ?></span>
                    <span class="stat-label"><?= e(t('adm_kpi_praktikan')) ?></span>
                </span>
                <span class="stat-icon blue"><?= render_svg_icon('users') ?></span>
            </div>
            <div class="stat-value"><?= $counts['praktikan'] ?></div>
            <div class="stat-sub"><?= e(t('adm_kpi_praktikan_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('admin/enrollments.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Kelas & Plotting Laboratorium', 'Lab Classes & Plotting')) ?></h3>
            <p><?= e(l('Pantau pembagian Dosen, Multi-Asprak, jadwal ruangan, dan progres validasi nilai akhir.', 'Monitor lecturers, multi-assistant teams, room schedules, and final grade validation progress.')) ?></p>
        </div>
        <div class="flex gap-2">
            <a href="<?= e(app_url('admin/courses.php')) ?>" class="btn btn-primary btn-sm">+ <?= e(t('nav_admin_courses_short')) ?></a>
            <a href="<?= e(app_url('admin/enrollments.php')) ?>" class="btn btn-outline btn-sm"><?= e(t('nav_admin_enrollments_short')) ?></a>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_course_class')) ?></th>
                    <th><?= e(t('col_schedule_room')) ?></th>
                    <th><?= e(t('col_dosen')) ?></th>
                    <th><?= e(t('col_asprak')) ?></th>
                    <th><?= e(t('col_students')) ?></th>
                    <th><?= e(t('col_grade_validation')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($classes as $cl): ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['class_name']) ?></div>
                        </td>
                        <td>
                            <div><?= e($cl['schedule_day']) ?>, <?= e($cl['schedule_time']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['room']) ?></div>
                        </td>
                        <td><?= e($cl['dosen_name']) ?></td>
                        <td>
                            <?php $team = get_class_aspraks($pdo, (int)$cl['id']); ?>
                            <div style="display:grid;gap:4px;">
                                <?php foreach ($team as $tm): ?>
                                    <div class="user-inline">
                                        <?= render_avatar($tm, 'avatar-xs') ?>
                                        <span class="text-sm"><?= e($tm['name']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td><strong><?= (int)$cl['total_praktikan'] ?></strong> mhs</td>
                        <td>
                            <span class="badge <?= (int)$cl['approved_count'] === (int)$cl['total_praktikan'] && (int)$cl['total_praktikan'] > 0 ? 'badge-success' : 'badge-info' ?>">
                                <?= (int)$cl['approved_count'] ?> / <?= (int)$cl['total_praktikan'] ?> Tervalidasi
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$classes): ?>
                    <tr><td colspan="6" class="empty-state">Belum ada kelas praktikum terdaftar.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Berita Acara Praktikum (BAP) Asprak Terbaru', 'Recent Assistant Session Logs (BAP)')) ?></h3>
            <p><?= e(l('Log kehadiran jaga lab Asprak beserta bukti tanda tangan digital & koordinat lokasi.', 'Assistant session records with digital signature & GPS location evidence.')) ?></p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_date_class')) ?></th>
                    <th><?= e(t('col_asprak')) ?></th>
                    <th><?= e(t('col_evidence')) ?></th>
                    <th>BAP</th>
                    <th><?= e(t('status')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentSessions as $ses): ?>
                    <?php
                        $sMap = ($ses['asprak_latitude'] !== null && $ses['asprak_longitude'] !== null)
                            ? format_map_link((float)$ses['asprak_latitude'], (float)$ses['asprak_longitude'])
                            : null;
                    ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($ses['session_date']) ?> &bull; <?= e($ses['course_code']) ?></div>
                            <div class="text-xs text-muted"><?= e($ses['class_name']) ?></div>
                        </td>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar(['name' => $ses['asprak_name'], 'github_username' => $ses['github_username'], 'github_avatar_url' => $ses['github_avatar_url']], 'avatar-xs') ?>
                                <span><?= e($ses['asprak_name']) ?></span>
                            </div>
                        </td>
                        <td>
                            <div class="flex items-center gap-2 flex-wrap">
                                <?php if (!empty($ses['asprak_signature_path'])): ?>
                                    <?php $sUrl = app_url('download.php?type=session_signature&id=' . (int)$ses['id']); ?>
                                    <img src="<?= e($sUrl) ?>" alt="TTD Asprak" class="sig-thumb" style="width:78px;height:34px;" onclick="openSigModal('<?= e($sUrl) ?>', 'TTD Asprak <?= e($ses['asprak_name']) ?>')">
                                <?php endif; ?>
                                <?php if ($sMap): ?>
                                    <a href="<?= e($sMap) ?>" target="_blank" rel="noopener" class="map-link"><?= render_svg_icon('pin') ?> Peta</a>
                                <?php elseif (!empty($ses['asprak_location_label'])): ?>
                                    <span class="text-xs text-muted"><?= e($ses['asprak_location_label']) ?></span>
                                <?php else: ?>
                                    <span class="text-xs text-muted">-</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="text-sm"><?= e($ses['bap_summary'] ?: 'Belum diisi') ?></td>
                        <td>
                            <?php if ($ses['bap_status'] === 'verified'): ?>
                                <span class="badge badge-success">Terverifikasi</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Menunggu</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$recentSessions): ?>
                    <tr><td colspan="5" class="empty-state">Belum ada sesi praktikum tercatat.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
