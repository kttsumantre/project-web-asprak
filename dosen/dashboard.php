<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('dosen');
$pdo = get_db();
$dosenId = (int)$user['id'];

$selectedSem = get_selected_semester_id($pdo);
$clsSql = 'SELECT cl.*, co.code AS course_code, co.name AS course_name, sem.name AS semester_name,
                  a.name AS asprak_name, a.github_username AS asprak_gh, a.github_avatar_url AS asprak_avatar,
                  (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id) AS total_students,
                  (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.validation_status = "submitted") AS waiting_validation,
                  (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.validation_status = "approved") AS approved_count,
                  (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id AND s.bap_status = "pending") AS pending_bap
           FROM classes cl
           INNER JOIN courses co ON co.id = cl.course_id
           INNER JOIN semesters sem ON sem.id = co.semester_id
           INNER JOIN users a ON a.id = cl.asprak_id
           WHERE cl.dosen_id = ?';
$clsParams = [$dosenId];
if ($selectedSem !== 'all') {
    $clsSql .= ' AND co.semester_id = ?';
    $clsParams[] = (int)$selectedSem;
}
$clsSql .= ' ORDER BY cl.id DESC';
$stmtClasses = $pdo->prepare($clsSql);
$stmtClasses->execute($clsParams);
$classes = $stmtClasses->fetchAll();

$totalStudents = array_sum(array_column($classes, 'total_students'));
$waitingValidation = array_sum(array_column($classes, 'waiting_validation'));
$pendingBap = array_sum(array_column($classes, 'pending_bap'));

render_header(
    t('d_dash_title'),
    $user,
    'dosen/dashboard.php',
    t('d_dash_sub')
);
?>

<section class="hero-welcome">
    <div class="hero-welcome-left">
        <?= render_avatar($user, 'avatar-lg') ?>
        <div>
            <h2><?= e(greeting_by_hour()) ?>, <?= e($user['name']) ?></h2>
            <p><?= e(t('d_dash_hero_meta', ['classes' => count($classes), 'waiting' => $waitingValidation, 'pending_bap' => $pendingBap])) ?></p>
        </div>
    </div>
    <div class="hero-welcome-actions">
        <a href="<?= e(app_url('dosen/validation.php')) ?>" class="btn btn-primary"><?= render_svg_icon('check') ?> <?= e(t('nav_dosen_validation')) ?></a>
        <a href="<?= e(app_url('dosen/modules.php')) ?>" class="btn btn-outline"><?= render_svg_icon('book') ?> <?= e(t('nav_dosen_modules')) ?></a>
    </div>
</section>

<div class="guide-banner" data-guide-key="dosen_v1">
    <div class="guide-header">
        <div class="guide-header-left">
            <span class="guide-header-icon" aria-hidden="true"><?= render_svg_icon('check') ?></span>
            <div>
                <h3><?= e(t('d_guide_title')) ?></h3>
                <p><?= e(t('d_guide_sub')) ?></p>
            </div>
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="dismissGuide('dosen_v1')"><?= e(t('hide')) ?></button>
    </div>
    <div class="guide-steps">
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 1])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('book') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('d_guide_1_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('d_guide_1_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('dosen/modules.php')) ?>"><?= e(t('nav_dosen_modules')) ?> &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 2])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('calendar') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('d_guide_2_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('d_guide_2_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('dosen/validation.php')) ?>">BAP (<?= $pendingBap ?>) &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num"><?= e(t('step_n', ['n' => 3])) ?></span>
                    <span class="guide-step-icon" aria-hidden="true"><?= render_svg_icon('check') ?></span>
                </div>
                <div class="guide-step-title"><?= e(t('d_guide_3_title')) ?></div>
                <div class="guide-step-desc"><?= e(t('d_guide_3_desc')) ?></div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('dosen/validation.php')) ?>"><?= e(t('nav_dosen_validation_short')) ?> (<?= $waitingValidation ?>) &rarr;</a>
        </div>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card stat-accent-navy">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('book') ?></span>
                    <span class="stat-label"><?= e(t('d_kpi_classes')) ?></span>
                </span>
                <span class="stat-icon teal"><?= render_svg_icon('book') ?></span>
            </div>
            <div class="stat-value"><?= count($classes) ?></div>
            <div class="stat-sub"><?= e(t('d_kpi_classes_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('dosen/modules.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('users') ?></span>
                    <span class="stat-label"><?= e(t('d_kpi_students')) ?></span>
                </span>
                <span class="stat-icon blue"><?= render_svg_icon('users') ?></span>
            </div>
            <div class="stat-value"><?= $totalStudents ?></div>
            <div class="stat-sub"><?= e(t('d_kpi_students_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('dosen/modules.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card stat-accent-green">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('check') ?></span>
                    <span class="stat-label"><?= e(t('d_kpi_waiting')) ?></span>
                </span>
                <span class="stat-icon green"><?= render_svg_icon('check') ?></span>
            </div>
            <div class="stat-value"><?= $waitingValidation ?></div>
            <div class="stat-sub"><?= e(t('d_kpi_waiting_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('dosen/validation.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
    <div class="stat-card stat-accent-amber">
        <div>
            <div class="stat-card-top">
                <span class="stat-label-wrap">
                    <span class="stat-inline-dot"><?= render_svg_icon('calendar') ?></span>
                    <span class="stat-label"><?= e(t('d_kpi_bap')) ?></span>
                </span>
                <span class="stat-icon amber"><?= render_svg_icon('calendar') ?></span>
            </div>
            <div class="stat-value"><?= $pendingBap ?></div>
            <div class="stat-sub"><?= e(t('d_kpi_bap_sub')) ?></div>
        </div>
        <a href="<?= e(app_url('dosen/validation.php')) ?>" class="stat-link"><?= e(t('view_details')) ?> &rarr;</a>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Monitoring Kelas Praktikum Anda', 'Your Supervised Lab Classes')) ?></h3>
            <p><?= e(l('Pantau kesiapan modul, bobot penilaian, serta status validasi nilai per kelas.', 'Track module readiness, grading weights, and grade validation progress per class.')) ?></p>
        </div>
        <div class="flex gap-2">
            <a href="<?= e(app_url('dosen/modules.php')) ?>" class="btn btn-outline btn-sm"><?= e(t('nav_dosen_modules')) ?></a>
            <a href="<?= e(app_url('dosen/validation.php')) ?>" class="btn btn-primary btn-sm"><?= e(t('nav_dosen_validation')) ?></a>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_course_class')) ?></th>
                    <th><?= e(t('col_schedule_room')) ?></th>
                    <th><?= e(t('col_asprak')) ?></th>
                    <th><?= e(t('col_weights')) ?></th>
                    <th><?= e(t('col_grade_validation')) ?></th>
                    <th><?= e(t('actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($classes as $cl): ?>
                    <?php $team = get_class_aspraks($pdo, (int)$cl['id']); ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['class_name']) ?> (<?= (int)$cl['total_students'] ?> <?= e(t('students_unit')) ?>)</div>
                        </td>
                        <td>
                            <div><?= e($cl['schedule_day']) ?>, <?= e($cl['schedule_time']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['room']) ?></div>
                        </td>
                        <td>
                            <div style="display:grid;gap:4px;">
                                <?php foreach ($team as $tm): ?>
                                    <div class="user-inline">
                                        <?= render_avatar($tm, 'avatar-xs') ?>
                                        <span class="text-sm"><?= e($tm['name']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td class="text-xs">
                            Pre <?= (int)$cl['weight_pretest'] ?>% &bull;
                            Lab <?= (int)$cl['weight_practice'] ?>% &bull;
                            Rep <?= (int)$cl['weight_report'] ?>% &bull;
                            Exam <?= (int)$cl['weight_responsi'] ?>%
                        </td>
                        <td>
                            <span class="badge badge-success"><?= (int)$cl['approved_count'] ?> <?= e(l('Disetujui', 'Approved')) ?></span>
                            <?php if ((int)$cl['waiting_validation'] > 0): ?>
                                <span class="badge badge-info"><?= (int)$cl['waiting_validation'] ?> <?= e(l('Menunggu', 'Pending')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?= e(app_url('dosen/validation.php?class_id=' . (int)$cl['id'])) ?>" class="btn btn-primary btn-sm"><?= e(l('Tinjau Nilai', 'Review')) ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$classes): ?>
                    <tr><td colspan="6" class="empty-state"><?= e(t('no_data')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
