<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];

$stmtEnroll = $pdo->prepare(
    'SELECT e.*, cl.class_name, cl.weight_pretest, cl.weight_practice, cl.weight_report, cl.weight_responsi,
            co.code AS course_code, co.name AS course_name,
            d.name AS dosen_name, a.name AS asprak_name
     FROM enrollments e
     INNER JOIN classes cl ON cl.id = e.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users d ON d.id = cl.dosen_id
     INNER JOIN users a ON a.id = cl.asprak_id
     WHERE e.praktikan_id = ?
     ORDER BY co.code ASC'
);
$stmtEnroll->execute([$praktikanId]);
$enrollments = $stmtEnroll->fetchAll();

render_header('Transparansi Nilai & Validasi Dosen', $user, 'praktikan/grades.php');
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
                    Dosen: <strong><?= e($en['dosen_name']) ?></strong> &bull;
                    Asprak: <strong><?= e($en['asprak_name']) ?></strong> &bull;
                    Bobot: Pre <?= (int)$en['weight_pretest'] ?>%, Prak <?= (int)$en['weight_practice'] ?>%, Lap <?= (int)$en['weight_report'] ?>%, Resp <?= (int)$en['weight_responsi'] ?>%
                </p>
            </div>
            <div class="flex items-center gap-3">
                <?= validation_badge((string)$en['validation_status']) ?>
                <?php if ($en['final_score'] !== null): ?>
                    <div style="text-align:right;">
                        <div class="text-xs text-muted">Nilai Akhir</div>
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
                        <th>Modul</th>
                        <th>Pretest</th>
                        <th>Praktikum</th>
                        <th>Laporan</th>
                        <th>Status</th>
                        <th>Catatan / Feedback Asprak</th>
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
                                    <span class="badge badge-neutral">Belum Upload</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-sm text-muted"><?= e($mg['asprak_feedback'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr style="background:var(--surface-muted);">
                        <td class="font-bold">Nilai Responsi / Ujian Akhir Praktikum</td>
                        <td colspan="3" class="font-bold">
                            <?= $en['responsi_score'] !== null ? number_format((float)$en['responsi_score'], 1) : 'Belum diinput' ?>
                        </td>
                        <td colspan="2" class="text-sm">
                            <?php if (!empty($en['dosen_note'])): ?>
                                <strong>Catatan Validasi Dosen:</strong> <?= e($en['dosen_note']) ?>
                            <?php elseif ($en['validation_status'] === 'approved'): ?>
                                Nilai akhir telah resmi disetujui &amp; dikunci oleh Dosen pada <?= e($en['validated_at']) ?>.
                            <?php else: ?>
                                Nilai bersifat sementara sampai divalidasi oleh Dosen Pengampu.
                            <?php endif; ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
<?php endforeach; ?>

<?php if (!$enrollments): ?>
    <div class="card"><div class="empty-state">Belum ada data kelas atau nilai praktikum.</div></div>
<?php endif; ?>

<?php render_footer(); ?>
