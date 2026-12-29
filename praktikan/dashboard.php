<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];

$selectedSem = get_selected_semester_id($pdo);
$clsSql = 'SELECT e.*, cl.class_name, cl.room, cl.schedule_day, cl.schedule_time,
                  co.code AS course_code, co.name AS course_name, sem.name AS semester_name,
                  d.name AS dosen_name, a.name AS asprak_name, a.github_username AS asprak_gh, a.github_avatar_url AS asprak_avatar,
                  (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id) AS total_sessions,
                  (SELECT COUNT(*) FROM attendances att INNER JOIN sessions s ON s.id = att.session_id WHERE s.class_id = cl.id AND att.praktikan_id = e.praktikan_id AND att.status = "hadir" AND att.validation_status = "approved") AS hadir_count,
                  (SELECT COUNT(*) FROM attendances att INNER JOIN sessions s ON s.id = att.session_id WHERE s.class_id = cl.id AND att.praktikan_id = e.praktikan_id AND att.validation_status = "pending") AS pending_att_count,
                  (SELECT COUNT(*) FROM modules m WHERE m.class_id = cl.id) AS total_modules,
                  (SELECT COUNT(*) FROM submissions sub INNER JOIN modules m ON m.id = sub.module_id WHERE m.class_id = cl.id AND sub.praktikan_id = e.praktikan_id) AS submitted_modules
           FROM enrollments e
           INNER JOIN classes cl ON cl.id = e.class_id
           INNER JOIN courses co ON co.id = cl.course_id
           INNER JOIN semesters sem ON sem.id = co.semester_id
           INNER JOIN users d ON d.id = cl.dosen_id
           INNER JOIN users a ON a.id = cl.asprak_id
           WHERE e.praktikan_id = ?';
$clsParams = [$praktikanId];
if ($selectedSem !== 'all') {
    $clsSql .= ' AND co.semester_id = ?';
    $clsParams[] = (int)$selectedSem;
}
$clsSql .= ' ORDER BY co.code ASC';
$stmtClasses = $pdo->prepare($clsSql);
$stmtClasses->execute($clsParams);
$myClasses = $stmtClasses->fetchAll();

$totalSessions = array_sum(array_column($myClasses, 'total_sessions'));
$totalHadir = array_sum(array_column($myClasses, 'hadir_count'));
$totalPendingAtt = array_sum(array_column($myClasses, 'pending_att_count'));
$attendancePct = $totalSessions > 0 ? round(($totalHadir / $totalSessions) * 100) : 100;

$totalModules = array_sum(array_column($myClasses, 'total_modules'));
$submittedModules = array_sum(array_column($myClasses, 'submitted_modules'));
$approvedGrades = count(array_filter($myClasses, fn($c) => $c['validation_status'] === 'approved'));

$stmtOpen = $pdo->prepare(
    'SELECT s.id, s.session_date, s.token, cl.class_name, co.code AS course_code, m.title AS module_title,
            a.validation_status AS my_val_status
     FROM sessions s
     INNER JOIN classes cl ON cl.id = s.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN enrollments e ON e.class_id = cl.id AND e.praktikan_id = ?
     LEFT JOIN modules m ON m.id = s.module_id
     LEFT JOIN attendances a ON a.session_id = s.id AND a.praktikan_id = ?
     WHERE s.is_open = 1
     ORDER BY s.id DESC'
);
$stmtOpen->execute([$praktikanId, $praktikanId]);
$openSessions = $stmtOpen->fetchAll();

$hasGithub = !empty($user['github_username']);

render_header(
    t('p_dash_title'),
    $user,
    'praktikan/dashboard.php',
    t('p_dash_sub')
);
?>

<section class="hero-welcome">
    <div class="hero-welcome-left">
        <?= render_avatar($user, 'avatar-lg') ?>
        <div>
            <h2><?= e(greeting_by_hour()) ?>, <?= e($user['name']) ?></h2>
            <p><?= e(t('p_dash_hero_meta', ['nim' => $user['nim_nip'], 'classes' => count($myClasses), 'pct' => $attendancePct])) ?></p>
        </div>
    </div>
    <div class="hero-welcome-actions">
        <a href="<?= e(app_url('praktikan/attendance.php')) ?>" class="btn btn-primary">
            <?= render_svg_icon('camera') ?> <?= e(t('p_dash_btn_checkin')) ?>
        </a>
        <a href="<?= e(app_url('praktikan/submissions.php')) ?>" class="btn btn-outline">
            <?= render_svg_icon('upload') ?> <?= e(t('p_dash_btn_upload')) ?>
        </a>
    </div>
</section>

<div class="guide-banner" data-guide-key="praktikan_v1">
    <div class="guide-header">
        <div class="guide-header-left">
            <span class="guide-header-icon" aria-hidden="true"><?= render_svg_icon('calendar') ?></span>
            <div>
                <h3><?= e(t('p_guide_title')) ?></h3>
                <p><?= e(t('p_guide_sub')) ?></p>
            </div>
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="dismissGuide('praktikan_v1')"><?= e(t('hide')) ?></button>
    </div>
    <div class="guide-steps">
        <div class="guide-step <?= $hasGithub ? 'done' : '' ?>">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 1])) ?><?= $hasGithub ? ' &bull; ' . e(t('done')) : '' ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('github') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('p_guide_1_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('p_guide_1_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('profile.php')) ?>"><?= e($hasGithub ? t('p_guide_1_cta_done') : t('p_guide_1_cta')) ?> &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 2])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('camera') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('p_guide_2_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('p_guide_2_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('praktikan/attendance.php')) ?>"><?= e(t('p_guide_2_cta')) ?> &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 3])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('upload') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('p_guide_3_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('p_guide_3_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('praktikan/submissions.php')) ?>"><?= e(t('p_guide_3_cta')) ?> &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 4])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('chart') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('p_guide_4_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('p_guide_4_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('praktikan/grades.php')) ?>"><?= e(t('p_guide_4_cta')) ?> &rarr;</a>
        </div>
    </div>
</div>

<?php if ($openSessions): ?>
<div class="action-banner">
    <div class="action-banner-left">
        <span class="action-banner-icon" aria-hidden="true"><?= render_svg_icon('calendar') ?></span>
        <div>
            <div class="action-banner-title"><?= e(t('p_open_session_title')) ?></div>
            <div class="action-banner-desc">
                <?php foreach ($openSessions as $idx => $os): ?>
                    <?= $idx > 0 ? ' &nbsp;|&nbsp; ' : '' ?>
                    <?= e($os['course_code']) ?> — <?= e($os['module_title'] ?: $os['session_date']) ?>
                    (<?= e(t('p_open_session_status')) ?>:
                    <strong><?= e(match ($os['my_val_status']) {
                        'approved' => t('badge_att_approved'),
                        'pending' => t('badge_att_pending'),
                        'rejected' => t('badge_att_rejected'),
                        default => t('att_not_checked'),
                    }) ?></strong>)
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <a href="<?= e(app_url('praktikan/attendance.php')) ?>" class="btn btn-primary btn-sm"><?= e(t('p_open_session_btn')) ?> &rarr;</a>
</div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card stat-accent-navy">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('book') ?></span>
                    <span class="stat-label"><?= e(t('p_kpi_classes')) ?></span>
                </span>
                <span class="stat-icon blue"><?= render_svg_icon('file') ?></span>
            </div>
            <div class="stat-value"><?= count($myClasses) ?></div>
            <div class="stat-sub"><?= e(t('p_kpi_classes_sub')) ?></div>
        </div>
        <a href="#my-classes-card" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card stat-accent-green">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('check') ?></span>
                    <span class="stat-label"><?= e(t('p_kpi_attendance')) ?></span>
                </span>
                <span class="stat-icon green"><?= render_svg_icon('check') ?></span>
            </div>
            <div class="stat-value"><?= $attendancePct ?>%</div>
            <div class="stat-sub">
                <?= e(t('p_kpi_attendance_sub', ['hadir' => $totalHadir, 'total' => $totalSessions])) ?><?= $totalPendingAtt > 0 ? ' (' . e(t('p_kpi_pending_att', ['n' => $totalPendingAtt])) . ')' : '' ?>
            </div>
        </div>
        <a href="<?= e(app_url('praktikan/attendance.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card stat-accent-amber">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('file') ?></span>
                    <span class="stat-label"><?= e(t('p_kpi_reports')) ?></span>
                </span>
                <span class="stat-icon amber"><?= render_svg_icon('upload') ?></span>
            </div>
            <div class="stat-value"><?= $submittedModules ?> / <?= $totalModules ?></div>
            <div class="stat-sub"><?= e(t('p_kpi_reports_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('praktikan/submissions.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('award') ?></span>
                    <span class="stat-label"><?= e(t('p_kpi_grades')) ?></span>
                </span>
                <span class="stat-icon teal"><?= render_svg_icon('award') ?></span>
            </div>
            <div class="stat-value"><?= $approvedGrades ?></div>
            <div class="stat-sub"><?= e(t('p_kpi_grades_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('praktikan/grades.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
</div>

<div class="card" id="my-classes-card">
    <div class="card-header">
        <div>
            <h3><?= e(t('p_my_classes_title')) ?></h3>
            <p><?= e(t('p_my_classes_sub')) ?></p>
        </div>
        <div class="flex gap-2">
            <a href="<?= e(app_url('praktikan/submissions.php')) ?>" class="btn btn-primary btn-sm"><?= e(t('p_dash_btn_upload')) ?></a>
            <a href="<?= e(app_url('praktikan/grades.php')) ?>" class="btn btn-outline btn-sm"><?= e(t('p_btn_grade_detail')) ?></a>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_course_class')) ?></th>
                    <th><?= e(t('col_schedule_room')) ?></th>
                    <th><?= e(t('col_dosen_asprak')) ?></th>
                    <th><?= e(t('col_attendance')) ?></th>
                    <th><?= e(t('col_reports')) ?></th>
                    <th><?= e(t('col_final_grade')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($myClasses as $cl): ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['class_name']) ?></div>
                        </td>
                        <td>
                            <div><?= e($cl['schedule_day']) ?>, <?= e($cl['schedule_time']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['room']) ?></div>
                        </td>
                        <td>
                            <div><?= e($cl['dosen_name']) ?></div>
                            <div class="user-inline mt-1">
                                <?= render_avatar(['name' => $cl['asprak_name'], 'github_username' => $cl['asprak_gh'], 'github_avatar_url' => $cl['asprak_avatar']], 'avatar-xs') ?>
                                <span class="text-xs text-muted"><?= e(t('role_asprak')) ?>: <?= e($cl['asprak_name']) ?></span>
                            </div>
                        </td>
                        <td class="text-sm">
                            <?= (int)$cl['hadir_count'] ?> / <?= (int)$cl['total_sessions'] ?> <?= e(t('sessions_unit')) ?>
                            <?php if ((int)$cl['pending_att_count'] > 0): ?>
                                <div class="text-xs" style="color:var(--warning);"><?= e(t('p_kpi_pending_att', ['n' => (int)$cl['pending_att_count']])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-sm"><?= (int)$cl['submitted_modules'] ?> / <?= (int)$cl['total_modules'] ?> <?= e(t('modules_unit')) ?></td>
                        <td>
                            <?php if ($cl['final_score'] !== null): ?>
                                <strong class="score-pill"><?= number_format((float)$cl['final_score'], 2) ?></strong>
                                <span class="grade-chip <?= e(grade_css_class($cl['final_grade'])) ?>"><?= e($cl['final_grade']) ?></span>
                                <div class="mt-1"><?= validation_badge((string)$cl['validation_status']) ?></div>
                            <?php else: ?>
                                <span class="text-muted text-sm"><?= e(t('not_available')) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$myClasses): ?>
                    <tr><td colspan="6" class="empty-state"><?= e(t('p_my_classes_empty')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
