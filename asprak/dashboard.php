<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('asprak');
$pdo = get_db();
$asprakId = (int)$user['id'];

$selectedSem = get_selected_semester_id($pdo);
$clsSql = 'SELECT cl.*, co.code AS course_code, co.name AS course_name, s.name AS semester_name, d.name AS dosen_name,
                  (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id) AS total_students,
                  (SELECT COUNT(*) FROM submissions sub INNER JOIN modules m ON m.id = sub.module_id WHERE m.class_id = cl.id AND sub.status = "submitted") AS ungraded_reports,
                  (SELECT COUNT(*) FROM attendances a INNER JOIN sessions ses ON ses.id = a.session_id WHERE ses.class_id = cl.id AND a.validation_status = "pending") AS pending_attendance
           FROM classes cl
           INNER JOIN courses co ON co.id = cl.course_id
           INNER JOIN semesters s ON s.id = co.semester_id
           INNER JOIN users d ON d.id = cl.dosen_id
           WHERE (cl.asprak_id = ? OR EXISTS (SELECT 1 FROM class_asprak ca WHERE ca.class_id = cl.id AND ca.asprak_id = ?))';
$clsParams = [$asprakId, $asprakId];
if ($selectedSem !== 'all') {
    $clsSql .= ' AND co.semester_id = ?';
    $clsParams[] = (int)$selectedSem;
}
$clsSql .= ' ORDER BY cl.id ASC';
$stmtClasses = $pdo->prepare($clsSql);
$stmtClasses->execute($clsParams);
$classes = $stmtClasses->fetchAll();

$ungradedTotal = array_sum(array_column($classes, 'ungraded_reports'));
$pendingAttTotal = array_sum(array_column($classes, 'pending_attendance'));

$stmtBapCount = $pdo->prepare('SELECT COUNT(*) FROM sessions WHERE created_by = ?');
$stmtBapCount->execute([$asprakId]);
$totalSessions = (int)$stmtBapCount->fetchColumn();

$stmtPending = $pdo->prepare(
    'SELECT s.*, m.title AS module_title, m.meeting_no, cl.id AS class_id, cl.class_name, co.code AS course_code,
            u.nim_nip, u.name AS student_name, u.github_username, u.github_avatar_url
     FROM submissions s
     INNER JOIN modules m ON m.id = s.module_id
     INNER JOIN classes cl ON cl.id = m.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users u ON u.id = s.praktikan_id
     WHERE (cl.asprak_id = ? OR EXISTS (SELECT 1 FROM class_asprak ca WHERE ca.class_id = cl.id AND ca.asprak_id = ?))
       AND s.status = "submitted"
     ORDER BY s.submitted_at ASC LIMIT 8'
);
$stmtPending->execute([$asprakId, $asprakId]);
$pendingSubmissions = $stmtPending->fetchAll();

$hasGithub = !empty($user['github_username']);

render_header(
    t('a_dash_title'),
    $user,
    'asprak/dashboard.php',
    t('a_dash_sub')
);
?>

<section class="hero-welcome">
    <div class="hero-welcome-left">
        <?= render_avatar($user, 'avatar-lg') ?>
        <div>
            <h2><?= e(greeting_by_hour()) ?>, <?= e($user['name']) ?></h2>
            <p><?= e(t('a_dash_hero_meta', ['classes' => count($classes), 'pending_att' => $pendingAttTotal, 'ungraded' => $ungradedTotal])) ?></p>
        </div>
    </div>
    <div class="hero-welcome-actions">
        <a href="<?= e(app_url('asprak/sessions.php')) ?>" class="btn btn-primary">
            <?= render_svg_icon('check') ?> <?= e(t('a_dash_btn_validate')) ?> <?= $pendingAttTotal > 0 ? '(' . $pendingAttTotal . ')' : '' ?>
        </a>
        <a href="<?= e(app_url('asprak/grading.php')) ?>" class="btn btn-outline"><?= e(t('a_dash_btn_grade')) ?></a>
    </div>
</section>

<div class="guide-banner" data-guide-key="asprak_v1">
    <div class="guide-header">
        <div class="guide-header-left">
            <span class="guide-header-icon" aria-hidden="true"><?= render_svg_icon('calendar') ?></span>
            <div>
                <h3><?= e(t('a_guide_title')) ?></h3>
                <p><?= e(t('a_guide_sub')) ?></p>
            </div>
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="dismissGuide('asprak_v1')"><?= e(t('hide')) ?></button>
    </div>
    <div class="guide-steps">
        <div class="guide-step <?= $hasGithub ? 'done' : '' ?>">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 1])) ?><?= $hasGithub ? ' &bull; ' . e(t('done')) : '' ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('github') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('a_guide_1_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('a_guide_1_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('profile.php')) ?>"><?= e($hasGithub ? t('p_guide_1_cta_done') : t('p_guide_1_cta')) ?> &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 2])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('calendar') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('a_guide_2_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('a_guide_2_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('asprak/sessions.php')) ?>"><?= e(t('a_guide_2_cta')) ?> &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 3])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('check') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('a_guide_3_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('a_guide_3_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('asprak/sessions.php')) ?>"><?= e(t('a_dash_btn_validate')) ?> (<?= $pendingAttTotal ?>) &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 4])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('edit') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('a_guide_4_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('a_guide_4_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('asprak/grading.php')) ?>"><?= e(t('a_dash_btn_grade')) ?> &rarr;</a>
        </div>
    </div>
</div>

<?php if ($pendingAttTotal > 0 || $ungradedTotal > 0): ?>
<div class="action-banner">
    <div class="action-banner-left">
        <span class="action-banner-icon" aria-hidden="true"><?= render_svg_icon('bell') ?></span>
        <div>
            <div class="action-banner-title"><?= e(l('Antrean Validasi & Koreksi Asprak', 'Pending Validation & Grading Queue')) ?></div>
            <div class="action-banner-desc">
                <?= e(t('a_dash_hero_meta', ['classes' => count($classes), 'pending_att' => $pendingAttTotal, 'ungraded' => $ungradedTotal])) ?>
            </div>
        </div>
    </div>
    <a href="<?= e(app_url($pendingAttTotal > 0 ? 'asprak/sessions.php' : 'asprak/grading.php')) ?>" class="btn btn-primary btn-sm"><?= e($pendingAttTotal > 0 ? t('a_dash_btn_validate') : t('a_dash_btn_grade')) ?> &rarr;</a>
</div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card stat-accent-navy">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('book') ?></span>
                    <span class="stat-label"><?= e(t('a_kpi_classes')) ?></span>
                </span>
                <span class="stat-icon teal"><?= render_svg_icon('book') ?></span>
            </div>
            <div class="stat-value"><?= count($classes) ?></div>
            <div class="stat-sub"><?= e(t('a_kpi_classes_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('asprak/classroom.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card stat-accent-amber">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('check') ?></span>
                    <span class="stat-label"><?= e(t('a_kpi_pending_att')) ?></span>
                </span>
                <span class="stat-icon amber"><?= render_svg_icon('check') ?></span>
            </div>
            <div class="stat-value"><?= $pendingAttTotal ?></div>
            <div class="stat-sub"><?= e(t('a_kpi_pending_att_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('asprak/sessions.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('edit') ?></span>
                    <span class="stat-label"><?= e(t('a_kpi_ungraded')) ?></span>
                </span>
                <span class="stat-icon blue"><?= render_svg_icon('edit') ?></span>
            </div>
            <div class="stat-value"><?= $ungradedTotal ?></div>
            <div class="stat-sub"><?= e(t('a_kpi_ungraded_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('asprak/grading.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card stat-accent-green">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('calendar') ?></span>
                    <span class="stat-label"><?= e(t('a_kpi_bap')) ?></span>
                </span>
                <span class="stat-icon green"><?= render_svg_icon('calendar') ?></span>
            </div>
            <div class="stat-value"><?= $totalSessions ?></div>
            <div class="stat-sub"><?= e(t('a_kpi_bap_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('asprak/sessions.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('a_schedule_title')) ?></h3>
            <p><?= e(t('a_schedule_sub')) ?></p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_course_class')) ?></th>
                    <th><?= e(t('col_schedule_room')) ?></th>
                    <th><?= e(t('a_dash_btn_validate')) ?></th>
                    <th><?= e(t('col_reports')) ?></th>
                    <th><?= e(t('quick_actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($classes as $cl): ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['class_name']) ?> &bull; <?= e(t('role_dosen')) ?>: <?= e($cl['dosen_name']) ?></div>
                        </td>
                        <td>
                            <div><?= e($cl['schedule_day']) ?>, <?= e($cl['schedule_time']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['room']) ?> (<?= (int)$cl['total_students'] ?> <?= e(t('students_unit')) ?>)</div>
                        </td>
                        <td>
                            <?php if ((int)$cl['pending_attendance'] > 0): ?>
                                <span class="badge badge-warning"><?= (int)$cl['pending_attendance'] ?> <?= e(l('Perlu Validasi', 'Pending')) ?></span>
                            <?php else: ?>
                                <span class="badge badge-success"><?= e(l('Aman', 'Clear')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int)$cl['ungraded_reports'] > 0): ?>
                                <span class="badge badge-info"><?= (int)$cl['ungraded_reports'] ?> <?= e(l('Belum Dinilai', 'Ungraded')) ?></span>
                            <?php else: ?>
                                <span class="badge badge-success"><?= e(l('Terkoreksi', 'Reviewed')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="flex gap-2 flex-wrap">
                                <a href="<?= e(app_url('asprak/sessions.php?class_id=' . (int)$cl['id'])) ?>" class="btn btn-outline btn-sm"><?= e(t('nav_asprak_sessions_short')) ?></a>
                                <a href="<?= e(app_url('asprak/attendance_recap.php?class_id=' . (int)$cl['id'])) ?>" class="btn btn-outline btn-sm"><?= e(t('nav_asprak_recap_short')) ?></a>
                                <a href="<?= e(app_url('asprak/grading.php?class_id=' . (int)$cl['id'])) ?>" class="btn btn-primary btn-sm"><?= e(t('nav_asprak_grading_short')) ?></a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('a_queue_title')) ?></h3>
            <p><?= e(t('a_queue_sub')) ?></p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_student')) ?></th>
                    <th><?= e(t('col_course_class')) ?></th>
                    <th><?= e(t('col_reports')) ?></th>
                    <th><?= e(t('col_time')) ?></th>
                    <th><?= e(t('actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pendingSubmissions as $sub): ?>
                    <tr>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar(['name' => $sub['student_name'], 'github_username' => $sub['github_username'], 'github_avatar_url' => $sub['github_avatar_url']], 'avatar-sm') ?>
                                <div>
                                    <div class="font-bold"><?= e($sub['student_name']) ?></div>
                                    <div class="text-xs text-muted"><?= e($sub['nim_nip']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <strong><?= e($sub['course_code']) ?></strong> — <?= e($sub['module_title']) ?>
                            <div class="text-xs text-muted"><?= e($sub['class_name']) ?></div>
                        </td>
                        <td>
                            <?php if (!empty($sub['repo_url'])): ?>
                                <a class="github-badge-link" href="<?= e($sub['repo_url']) ?>" target="_blank" rel="noopener"><?= render_svg_icon('github') ?> <?= e($sub['repo_full_name'] ?: 'Repo') ?></a>
                            <?php endif; ?>
                            <?php if (!empty($sub['file_path'])): ?>
                                <?php
                                    $dPrev = app_url('api/preview_file.php?type=submission&id=' . (int)$sub['id']);
                                    $dDown = app_url('api/preview_file.php?type=submission&id=' . (int)$sub['id'] . '&download=1');
                                    $dLabel = $sub['original_filename'] ?: 'Laporan';
                                ?>
                                <a class="btn btn-outline btn-sm" href="<?= e($dPrev) ?>"
                                   data-preview-url="<?= e($dPrev) ?>"
                                   data-preview-name="<?= e($dLabel) ?>"
                                   data-download-url="<?= e($dDown) ?>">&#128065; <?= e($dLabel) ?></a>
                            <?php endif; ?>
                        </td>
                        <td class="text-xs text-muted"><?= e($sub['submitted_at']) ?></td>
                        <td>
                            <a href="<?= e(app_url('asprak/grading.php?class_id=' . (int)$sub['class_id'] . '&module_id=' . (int)$sub['module_id'])) ?>" class="btn btn-primary btn-sm"><?= e(l('Koreksi', 'Review')) ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$pendingSubmissions): ?>
                    <tr><td colspan="5" class="empty-state"><?= e(t('a_queue_empty')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
