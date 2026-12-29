<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];

$selectedSem = get_selected_semester_id($pdo);
$enSql = 'SELECT e.*, cl.class_name, cl.weight_pretest, cl.weight_practice, cl.weight_report, cl.weight_responsi,
                 co.code AS course_code, co.name AS course_name, sem.name AS semester_name,
                 d.name AS dosen_name, a.name AS asprak_name
          FROM enrollments e
          INNER JOIN classes cl ON cl.id = e.class_id
          INNER JOIN courses co ON co.id = cl.course_id
          INNER JOIN semesters sem ON sem.id = co.semester_id
          INNER JOIN users d ON d.id = cl.dosen_id
          INNER JOIN users a ON a.id = cl.asprak_id
          WHERE e.praktikan_id = ?';
$enParams = [$praktikanId];
if ($selectedSem !== 'all') {
    $enSql .= ' AND co.semester_id = ?';
    $enParams[] = (int)$selectedSem;
}
$enSql .= ' ORDER BY co.code ASC';
$stmtEnroll = $pdo->prepare($enSql);
$stmtEnroll->execute($enParams);
$enrollments = $stmtEnroll->fetchAll();

render_header(
    t('grades_page_title'),
    $user,
    'praktikan/grades.php',
    t('grades_page_sub')
);
?>

<?php foreach ($enrollments as $en): ?>
    <?php
        $stmtMod = $pdo->prepare(
            'SELECT m.meeting_no, m.title, s.pretest_score, s.practice_score, s.report_score, s.asprak_feedback, s.status
             FROM modules m
             LEFT JOIN submissions s ON s.module_id = m.id AND s.praktikan_id = ?
             WHERE m.class_id = ?
             ORDER BY m.meeting_no ASC'
        );
        $stmtMod->execute([$praktikanId, (int)$en['class_id']]);
        $modGrades = $stmtMod->fetchAll();
    ?>
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e($en['course_code']) ?> — <?= e($en['course_name']) ?> (<?= e($en['class_name']) ?>)</h3>
                <p>
                    <?= e(t('role_dosen')) ?>: <strong><?= e($en['dosen_name']) ?></strong> &bull;
                    <?= e(t('role_asprak')) ?>: <strong><?= e($en['asprak_name']) ?></strong> &bull;
                    <?= e(t('col_weights')) ?>: Pre <?= (int)$en['weight_pretest'] ?>%, Lab <?= (int)$en['weight_practice'] ?>%, Rep <?= (int)$en['weight_report'] ?>%, Exam <?= (int)$en['weight_responsi'] ?>%
                </p>
            </div>
            <div class="flex items-center gap-3">
                <?= validation_badge((string)$en['validation_status']) ?>
                <?php if ($en['final_score'] !== null): ?>
                    <div style="text-align:right;">
                        <div class="text-xs text-muted"><?= e(t('col_final_grade')) ?></div>
                        <strong style="font-size:20px;"><?= number_format((float)$en['final_score'], 2) ?></strong>
                        <span class="grade-chip <?= e(grade_css_class($en['final_grade'])) ?>"><?= e($en['final_grade']) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th><?= e(t('grades_col_module')) ?></th>
                        <th><?= e(t('grades_col_pretest')) ?></th>
                        <th><?= e(t('grades_col_practice')) ?></th>
                        <th><?= e(t('grades_col_report')) ?></th>
                        <th><?= e(t('status')) ?></th>
                        <th><?= e(t('grades_col_feedback')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($modGrades as $mg): ?>
                        <tr>
                            <td class="font-bold">P<?= (int)$mg['meeting_no'] ?>: <?= e($mg['title']) ?></td>
                            <td><?= $mg['pretest_score'] !== null ? number_format((float)$mg['pretest_score'], 1) : '-' ?></td>
                            <td><?= $mg['practice_score'] !== null ? number_format((float)$mg['practice_score'], 1) : '-' ?></td>
                            <td><?= $mg['report_score'] !== null ? number_format((float)$mg['report_score'], 1) : '-' ?></td>
                            <td>
                                <?php if ($mg['status']): ?>
                                    <?= submission_badge((string)$mg['status']) ?>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= e(t('grades_not_uploaded')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-sm text-muted"><?= e($mg['asprak_feedback'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr style="background:var(--surface-muted);">
                        <td class="font-bold"><?= e(t('grades_responsi_row')) ?></td>
                        <td colspan="3" class="font-bold">
                            <?= $en['responsi_score'] !== null ? number_format((float)$en['responsi_score'], 1) : e(t('grades_not_input')) ?>
                        </td>
                        <td colspan="2" class="text-sm">
                            <?php if (!empty($en['dosen_note'])): ?>
                                <strong><?= e(t('grades_dosen_note')) ?>:</strong> <?= e($en['dosen_note']) ?>
                            <?php elseif ($en['validation_status'] === 'approved'): ?>
                                <?= e(t('grades_approved_msg', ['date' => (string)$en['validated_at']])) ?>
                            <?php else: ?>
                                <?= e(t('grades_temp_msg')) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
<?php endforeach; ?>

<?php if (!$enrollments): ?>
    <div class="card"><div class="empty-state"><?= e(t('grades_empty')) ?></div></div>
<?php endif; ?>

<?php render_footer(); ?>
