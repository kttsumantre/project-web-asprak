<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('asprak');
$pdo = get_db();
$asprakId = (int)$user['id'];

$selectedSem = get_selected_semester_id($pdo);
$clsSql = 'SELECT cl.*, co.code AS course_code, co.name AS course_name, s.name AS semester_name, d.name AS dosen_name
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

$selectedClassId = (int)($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
$selectedClass = null;
foreach ($classes as $cl) {
    if ((int)$cl['id'] === $selectedClassId) {
        $selectedClass = $cl;
        break;
    }
}

$modules = [];
$selectedModuleId = 0;
$assignments = [];
$selectedAssignmentId = 0;
if ($selectedClass) {
    $stmtMod = $pdo->prepare('SELECT * FROM modules WHERE class_id = ? ORDER BY meeting_no ASC, id ASC');
    $stmtMod->execute([$selectedClassId]);
    $modules = $stmtMod->fetchAll();
    $selectedModuleId = (int)($_GET['module_id'] ?? ($modules[0]['id'] ?? 0));

    $stmtAsg = $pdo->prepare('SELECT * FROM assignments WHERE class_id = ? ORDER BY id DESC');
    $stmtAsg->execute([$selectedClassId]);
    $assignments = $stmtAsg->fetchAll();
    $selectedAssignmentId = (int)($_GET['assignment_id'] ?? ($assignments[0]['id'] ?? 0));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedClass) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'grade_assignment_submission') {
        $asgSubId = (int)($_POST['asg_submission_id'] ?? 0);
        $score = $_POST['score'] !== '' ? max(0, min(100, (float)$_POST['score'])) : null;
        $feedback = trim((string)($_POST['asprak_feedback'] ?? ''));
        $status = in_array($_POST['status'] ?? '', ['graded', 'revision'], true) ? (string)$_POST['status'] : 'graded';

        $chk = $pdo->prepare(
            'SELECT s.id, s.praktikan_id, a.id AS assignment_id, a.class_id
             FROM assignment_submissions s
             INNER JOIN assignments a ON a.id = s.assignment_id
             WHERE s.id = ? AND a.class_id = ?'
        );
        $chk->execute([$asgSubId, $selectedClassId]);
        $asgSubRow = $chk->fetch();
        if ($asgSubRow) {
            $lockChk = $pdo->prepare('SELECT validation_status FROM enrollments WHERE class_id = ? AND praktikan_id = ?');
            $lockChk->execute([$selectedClassId, (int)$asgSubRow['praktikan_id']]);
            if ($lockChk->fetchColumn() === 'approved') {
                set_flash('error', l('Nilai akhir mahasiswa ini sudah dikunci oleh Dosen.', 'Final grades for this student are locked by the Lecturer.'));
            } else {
                $pdo->prepare(
                    'UPDATE assignment_submissions
                     SET score = ?, asprak_feedback = ?, status = ?, graded_by = ?, graded_at = datetime("now", "localtime")
                     WHERE id = ?'
                )->execute([$score, $feedback, $status, $asprakId, $asgSubId]);
                recalculate_enrollment_grade($pdo, $selectedClassId, (int)$asgSubRow['praktikan_id']);
                set_flash('success', l('Nilai & feedback tugas berhasil disimpan.', 'Assignment score & feedback saved.'));
            }
            redirect('asprak/grading.php?class_id=' . $selectedClassId . '&assignment_id=' . (int)$asgSubRow['assignment_id'] . '&module_id=' . $selectedModuleId);
        }
    }

    if ($action === 'grade_submission') {
        $submissionId = (int)($_POST['submission_id'] ?? 0);
        $pretest = $_POST['pretest_score'] !== '' ? max(0, min(100, (float)$_POST['pretest_score'])) : null;
        $practice = $_POST['practice_score'] !== '' ? max(0, min(100, (float)$_POST['practice_score'])) : null;
        $report = $_POST['report_score'] !== '' ? max(0, min(100, (float)$_POST['report_score'])) : null;
        $feedback = trim((string)($_POST['asprak_feedback'] ?? ''));
        $status = in_array($_POST['status'] ?? '', ['graded', 'revision'], true) ? (string)$_POST['status'] : 'graded';

        $chk = $pdo->prepare(
            'SELECT s.id, s.praktikan_id, m.class_id, m.id AS module_id
             FROM submissions s
             INNER JOIN modules m ON m.id = s.module_id
             WHERE s.id = ? AND m.class_id = ?'
        );
        $chk->execute([$submissionId, $selectedClassId]);
        $subRow = $chk->fetch();

        if ($subRow) {
            // Cek apakah nilai mahasiswa sudah dikunci (approved) oleh dosen
            $lockChk = $pdo->prepare('SELECT validation_status FROM enrollments WHERE class_id = ? AND praktikan_id = ?');
            $lockChk->execute([$selectedClassId, (int)$subRow['praktikan_id']]);
            if ($lockChk->fetchColumn() === 'approved') {
                set_flash('error', 'Nilai akhir mahasiswa ini sudah divalidasi & dikunci oleh Dosen. Minta Dosen membuka kunci jika perlu perubahan.');
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE submissions
                     SET pretest_score = ?, practice_score = ?, report_score = ?, asprak_feedback = ?, status = ?, graded_by = ?, graded_at = datetime("now", "localtime")
                     WHERE id = ?'
                );
                $stmt->execute([$pretest, $practice, $report, $feedback, $status, $asprakId, $submissionId]);
                recalculate_enrollment_grade($pdo, $selectedClassId, (int)$subRow['praktikan_id']);
                set_flash('success', 'Nilai laporan & feedback berhasil disimpan! Nilai akhir praktikan otomatis diperbarui.');
            }
            redirect('asprak/grading.php?class_id=' . $selectedClassId . '&module_id=' . (int)$subRow['module_id']);
        }
    }

    if ($action === 'save_responsi_and_submit') {
        $enrollId = (int)($_POST['enrollment_id'] ?? 0);
        $responsi = $_POST['responsi_score'] !== '' ? max(0, min(100, (float)$_POST['responsi_score'])) : null;
        $submitToDosen = isset($_POST['submit_to_dosen']);

        $chk = $pdo->prepare('SELECT id, praktikan_id, validation_status FROM enrollments WHERE id = ? AND class_id = ?');
        $chk->execute([$enrollId, $selectedClassId]);
        $enRow = $chk->fetch();

        if ($enRow) {
            if ($enRow['validation_status'] === 'approved') {
                set_flash('error', 'Nilai akhir sudah dikunci oleh Dosen.');
            } else {
                $newStatus = $submitToDosen ? 'submitted' : ($enRow['validation_status'] === 'revision' ? 'draft' : $enRow['validation_status']);
                $pdo->prepare('UPDATE enrollments SET responsi_score = ?, validation_status = ? WHERE id = ?')
                    ->execute([$responsi, $newStatus, $enrollId]);
                recalculate_enrollment_grade($pdo, $selectedClassId, (int)$enRow['praktikan_id']);
                set_flash('success', $submitToDosen
                    ? 'Nilai Responsi disimpan dan Rekap Nilai Akhir diajukan ke Dosen untuk validasi!'
                    : 'Nilai Responsi berhasil diperbarui.');
            }
        }
        redirect('asprak/grading.php?class_id=' . $selectedClassId . '&module_id=' . $selectedModuleId);
    }

    if ($action === 'submit_all_to_dosen') {
        recalculate_class_grades($pdo, $selectedClassId);
        $pdo->prepare(
            'UPDATE enrollments SET validation_status = "submitted"
             WHERE class_id = ? AND validation_status IN ("draft", "revision") AND final_score IS NOT NULL'
        )->execute([$selectedClassId]);
        set_flash('success', 'Seluruh nilai akhir praktikan yang sudah terhitung telah diajukan ke Dosen untuk validasi.');
        redirect('asprak/grading.php?class_id=' . $selectedClassId . '&module_id=' . $selectedModuleId);
    }
}

$submissions = [];
$assignmentSubmissions = [];
$enrollments = [];
if ($selectedClass) {
    if ($selectedAssignmentId > 0) {
        $stmtAsgSub = $pdo->prepare(
            'SELECT u.id AS praktikan_id, u.nim_nip, u.name AS student_name, u.github_username, u.github_avatar_url,
                    s.id AS asg_sub_id, s.submission_type, s.file_path, s.original_filename,
                    s.repo_url, s.repo_full_name, s.repo_last_commit_at, s.repo_commit_count, s.repo_submission_status,
                    s.student_note, s.is_late, s.submitted_at, s.score, s.asprak_feedback, s.status
             FROM enrollments e
             INNER JOIN users u ON u.id = e.praktikan_id
             LEFT JOIN assignment_submissions s ON s.assignment_id = ? AND s.praktikan_id = u.id
             WHERE e.class_id = ?
             ORDER BY u.nim_nip ASC'
        );
        $stmtAsgSub->execute([$selectedAssignmentId, $selectedClassId]);
        $assignmentSubmissions = $stmtAsgSub->fetchAll();
    }
    if ($selectedModuleId > 0) {
        $stmtSub = $pdo->prepare(
            'SELECT u.id AS praktikan_id, u.nim_nip, u.name AS student_name, u.github_username, u.github_avatar_url,
                    s.id AS submission_id, s.file_path, s.original_filename,
                    s.repo_url, s.repo_full_name, s.repo_last_commit_at, s.repo_commit_count, s.repo_submission_status,
                    s.student_note, s.submitted_at,
                    s.pretest_score, s.practice_score, s.report_score, s.asprak_feedback, s.status
             FROM enrollments e
             INNER JOIN users u ON u.id = e.praktikan_id
             LEFT JOIN submissions s ON s.module_id = ? AND s.praktikan_id = u.id
             WHERE e.class_id = ?
             ORDER BY u.nim_nip ASC'
        );
        $stmtSub->execute([$selectedModuleId, $selectedClassId]);
        $submissions = $stmtSub->fetchAll();
    }

    $stmtEn = $pdo->prepare(
        'SELECT e.*, u.nim_nip, u.name AS student_name, u.github_username, u.github_avatar_url,
                (SELECT AVG(s.pretest_score) FROM submissions s INNER JOIN modules m ON m.id = s.module_id WHERE m.class_id = e.class_id AND s.praktikan_id = e.praktikan_id) AS avg_pretest,
                (SELECT AVG(s.practice_score) FROM submissions s INNER JOIN modules m ON m.id = s.module_id WHERE m.class_id = e.class_id AND s.praktikan_id = e.praktikan_id) AS avg_practice,
                (SELECT AVG(s.report_score) FROM submissions s INNER JOIN modules m ON m.id = s.module_id WHERE m.class_id = e.class_id AND s.praktikan_id = e.praktikan_id) AS avg_report
         FROM enrollments e
         INNER JOIN users u ON u.id = e.praktikan_id
         WHERE e.class_id = ?
         ORDER BY u.nim_nip ASC'
    );
    $stmtEn->execute([$selectedClassId]);
    $enrollments = $stmtEn->fetchAll();
}

$gradeChartStats = [
    'on_time_graded'  => 0,
    'on_time_pending' => 0,
    'late'            => 0,
    'not_submitted'   => 0,
];
$gradeChartSourceLabel = '';
if ($selectedClass) {
    if ($assignments && $assignmentSubmissions) {
        $gradeChartSourceLabel = l('Sumber: Tugas Classroom terpilih', 'Source: Selected Classroom assignment');
        foreach ($assignmentSubmissions as $row) {
            if (empty($row['asg_sub_id'])) {
                $gradeChartStats['not_submitted']++;
                continue;
            }
            $isLate = ((int)($row['is_late'] ?? 0) === 1)
                || (($row['repo_submission_status'] ?? '') === 'late')
                || (($row['status'] ?? '') === 'late');
            if ($isLate) {
                $gradeChartStats['late']++;
            } elseif (($row['status'] ?? '') === 'graded') {
                $gradeChartStats['on_time_graded']++;
            } else {
                $gradeChartStats['on_time_pending']++;
            }
        }
    } elseif ($submissions) {
        $gradeChartSourceLabel = l('Sumber: Modul terpilih', 'Source: Selected module');
        foreach ($submissions as $row) {
            if (empty($row['submission_id'])) {
                $gradeChartStats['not_submitted']++;
                continue;
            }
            $isLate = (($row['repo_submission_status'] ?? '') === 'late')
                || (($row['status'] ?? '') === 'late');
            if ($isLate) {
                $gradeChartStats['late']++;
            } elseif (($row['status'] ?? '') === 'graded') {
                $gradeChartStats['on_time_graded']++;
            } else {
                $gradeChartStats['on_time_pending']++;
            }
        }
    }
}
$gradeChartTotal = array_sum($gradeChartStats);

render_header(t('a_grade_title'), $user, 'asprak/grading.php', l('Koreksi tugas, beri nilai, dan pantau progres kelas.', 'Grade tasks and track class progress.'));
?>

<div class="card">
    <div class="card-body">
        <form method="GET" class="flex items-center gap-3 flex-wrap">
            <label style="margin:0;"><?= e(t('select_class')) ?>:</label>
            <select name="class_id" onchange="this.form.submit()" style="max-width:340px;">
                <?php foreach ($classes as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $selectedClassId ? 'selected' : '' ?>>
                        <?= e($cl['course_code']) ?> — <?= e($cl['class_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if ($assignments): ?>
                <label style="margin:0;"><?= e(l('Tugas Classroom', 'Classroom Task')) ?>:</label>
                <select name="assignment_id" onchange="this.form.submit()" style="max-width:300px;">
                    <?php foreach ($assignments as $asg): ?>
                        <option value="<?= (int)$asg['id'] ?>" <?= (int)$asg['id'] === $selectedAssignmentId ? 'selected' : '' ?>>
                            <?= e($asg['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <?php if ($modules): ?>
                <label style="margin:0;"><?= e(t('select_module')) ?>:</label>
                <select name="module_id" onchange="this.form.submit()" style="max-width:340px;">
                    <?php foreach ($modules as $m): ?>
                        <option value="<?= (int)$m['id'] ?>" <?= (int)$m['id'] === $selectedModuleId ? 'selected' : '' ?>>
                            P<?= (int)$m['meeting_no'] ?>: <?= e($m['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if ($selectedClass): ?>
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Distribusi Status Pengumpulan & Penilaian', 'Submission & Grading Status Distribution')) ?></h3>
            <p><?= e($gradeChartSourceLabel !== '' ? $gradeChartSourceLabel : l('Ringkasan progres koreksi tugas kelas.', 'Class grading progress summary.')) ?></p>
        </div>
        <span class="badge badge-info"><?= $gradeChartTotal ?> <?= e(t('students_unit')) ?></span>
    </div>
    <div class="card-body">
        <?php if ($gradeChartTotal === 0): ?>
            <div class="empty-state" style="padding:36px 16px;">
                <?= e(l('Belum ada data pengumpulan untuk ditampilkan.', 'No submission data to display yet.')) ?>
            </div>
        <?php else: ?>
            <?php
                $gPct = static function (int $val) use ($gradeChartTotal): string {
                    return $gradeChartTotal > 0 ? number_format(($val / $gradeChartTotal) * 100, 0) . '%' : '0%';
                };
            ?>
            <div style="display:grid;grid-template-columns:minmax(220px,300px) 1fr;gap:24px;align-items:center;" class="grading-chart-layout">
                <div style="position:relative;height:240px;width:100%;">
                    <canvas id="gradingStatusDoughnutChart"></canvas>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;">
                    <div style="padding:12px 14px;border:1px solid var(--border);border-radius:12px;background:#f8fafc;border-left:4px solid #15803d;">
                        <div class="text-xs text-muted"><?= e(l('Tepat Waktu — Sudah Dinilai', 'On Time — Graded')) ?></div>
                        <div style="font-size:20px;font-weight:700;color:var(--brand-navy);margin-top:2px;">
                            <?= $gradeChartStats['on_time_graded'] ?> <span class="text-xs text-muted">(<?= $gPct($gradeChartStats['on_time_graded']) ?>)</span>
                        </div>
                    </div>
                    <div style="padding:12px 14px;border:1px solid var(--border);border-radius:12px;background:#f8fafc;border-left:4px solid #1266c5;">
                        <div class="text-xs text-muted"><?= e(l('Tepat Waktu — Belum Dinilai', 'On Time — Ungraded')) ?></div>
                        <div style="font-size:20px;font-weight:700;color:var(--brand-navy);margin-top:2px;">
                            <?= $gradeChartStats['on_time_pending'] ?> <span class="text-xs text-muted">(<?= $gPct($gradeChartStats['on_time_pending']) ?>)</span>
                        </div>
                    </div>
                    <div style="padding:12px 14px;border:1px solid var(--border);border-radius:12px;background:#f8fafc;border-left:4px solid #b91c1c;">
                        <div class="text-xs text-muted"><?= e(l('Terlambat', 'Late')) ?></div>
                        <div style="font-size:20px;font-weight:700;color:var(--brand-navy);margin-top:2px;">
                            <?= $gradeChartStats['late'] ?> <span class="text-xs text-muted">(<?= $gPct($gradeChartStats['late']) ?>)</span>
                        </div>
                    </div>
                    <div style="padding:12px 14px;border:1px solid var(--border);border-radius:12px;background:#f8fafc;border-left:4px solid #cbd5e1;">
                        <div class="text-xs text-muted"><?= e(l('Belum Mengumpulkan', 'Not Submitted')) ?></div>
                        <div style="font-size:20px;font-weight:700;color:var(--brand-navy);margin-top:2px;">
                            <?= $gradeChartStats['not_submitted'] ?> <span class="text-xs text-muted">(<?= $gPct($gradeChartStats['not_submitted']) ?>)</span>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php if ($assignments): ?>
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Koreksi Tugas Classroom', 'Classroom Assignment Grading')) ?></h3>
            <p><?= e(l('Periksa berkas atau repo GitHub, lalu beri skor & feedback.', 'Review submitted files or GitHub repos, then score.')) ?></p>
        </div>
        <a href="<?= e(app_url('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=assignments')) ?>" class="btn btn-outline btn-sm"><?= e(l('Kelola Soal Tugas', 'Manage Assignments')) ?></a>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_student')) ?></th>
                    <th><?= e(l('Hasil Pengumpulan (File / GitHub)', 'Submission (File / GitHub)')) ?></th>
                    <th><?= e(t('status')) ?></th>
                    <th><?= e(l('Nilai & Feedback Asprak', 'Score & Assistant Feedback')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($assignmentSubmissions as $as): ?>
                    <tr>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar(['name' => $as['student_name'], 'github_username' => $as['github_username'], 'github_avatar_url' => $as['github_avatar_url']], 'avatar-sm') ?>
                                <div>
                                    <div class="font-bold"><?= e($as['student_name']) ?></div>
                                    <div class="text-xs text-muted mono"><?= e($as['nim_nip']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php if (!empty($as['asg_sub_id'])): ?>
                                <?php if (!empty($as['repo_url'])): ?>
                                    <div class="mb-2">
                                        <a href="<?= e($as['repo_url']) ?>" target="_blank" rel="noopener" class="github-badge-link">
                                            <?= render_svg_icon('github') ?>
                                            <span><?= e($as['repo_full_name'] ?: $as['repo_url']) ?></span>
                                        </a>
                                        <?= repo_status_badge($as['repo_submission_status'] ?? null) ?>
                                        <div class="text-xs text-muted mono mt-1"><?= (int)($as['repo_commit_count'] ?? 0) ?> commits &bull; <?= e($as['repo_last_commit_at'] ?: '-') ?></div>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($as['file_path'])): ?>
                                    <?php
                                        $asPrev = app_url('api/preview_file.php?type=assignment_submission&id=' . (int)$as['asg_sub_id']);
                                        $asDown = app_url('api/preview_file.php?type=assignment_submission&id=' . (int)$as['asg_sub_id'] . '&download=1');
                                        $asLabel = $as['original_filename'] ?: 'Berkas';
                                    ?>
                                    <a href="<?= e($asPrev) ?>" class="btn btn-outline btn-sm"
                                       data-preview-url="<?= e($asPrev) ?>"
                                       data-preview-name="<?= e($asLabel) ?>"
                                       data-download-url="<?= e($asDown) ?>">
                                        &#128065; <?= e($asLabel) ?>
                                    </a>
                                <?php endif; ?>
                                <div class="text-xs text-muted mt-1">
                                    <?= e($as['submitted_at']) ?>
                                    <?= (int)$as['is_late'] === 1 ? ' <span class="badge badge-danger">' . e(t('repo_late')) . '</span>' : '' ?>
                                </div>
                                <?php if (!empty($as['student_note'])): ?>
                                    <div class="text-xs">"<?= e($as['student_note']) ?>"</div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-neutral"><?= e(t('sub_not_submitted')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($as['asg_sub_id'])): ?>
                                <?= submission_badge((string)($as['status'] === 'late' ? 'submitted' : $as['status'])) ?>
                                <?php if ((int)$as['is_late'] === 1): ?>
                                    <div class="mt-1"><span class="badge badge-danger"><?= e(t('repo_late')) ?></span></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-xs text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($as['asg_sub_id'])): ?>
                                <form method="POST" class="grading-inline-form" style="min-width:260px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="grade_assignment_submission">
                                    <input type="hidden" name="asg_submission_id" value="<?= (int)$as['asg_sub_id'] ?>">
                                    <div class="flex gap-2 mb-2">
                                        <input type="number" step="0.5" min="0" max="100" name="score" value="<?= e($as['score'] !== null ? (string)$as['score'] : '') ?>" placeholder="Skor 0-100" style="width:110px;padding:6px 8px;">
                                        <input type="text" name="asprak_feedback" value="<?= e($as['asprak_feedback'] ?? '') ?>" placeholder="Feedback..." style="flex:1;padding:6px 8px;font-size:12.5px;">
                                    </div>
                                    <div class="flex gap-2">
                                        <button type="submit" name="status" value="graded" class="btn btn-primary btn-sm"><?= e(t('save')) ?></button>
                                        <button type="submit" name="status" value="revision" class="btn btn-warning btn-sm"><?= e(l('Minta Revisi', 'Request Revision')) ?></button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <span class="text-xs text-muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('a_grade_sec1_title')) ?></h3>
            <p><?= e(t('a_grade_sec1_sub')) ?></p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_student')) ?></th>
                    <th><?= e(t('col_reports')) ?></th>
                    <th><?= e(t('status')) ?></th>
                    <th><?= e(l('Form Penilaian Asprak (Pretest / Praktikum / Laporan / Feedback)', 'Assistant Grading Form (Pretest / Lab Work / Report / Feedback)')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($submissions as $row): ?>
                    <tr>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar(['name' => $row['student_name'], 'github_username' => $row['github_username'], 'github_avatar_url' => $row['github_avatar_url']], 'avatar-sm') ?>
                                <div>
                                    <div class="font-bold"><?= e($row['student_name']) ?></div>
                                    <div class="text-xs text-muted"><?= e($row['nim_nip']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php if (!empty($row['submission_id'])): ?>
                                <?php if (!empty($row['repo_url'])): ?>
                                    <div class="mb-2">
                                        <a class="github-badge-link" href="<?= e($row['repo_url']) ?>" target="_blank" rel="noopener">
                                            <?= render_svg_icon('github') ?>
                                            <span><?= e($row['repo_full_name'] ?: 'Repo GitHub') ?></span>
                                        </a>
                                        <?= repo_status_badge($row['repo_submission_status'] ?? null) ?>
                                        <div class="text-xs text-muted mono mt-1">
                                            <?= (int)($row['repo_commit_count'] ?? 0) ?> commits &bull; Last: <?= e($row['repo_last_commit_at'] ?: '-') ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($row['file_path'])): ?>
                                    <?php
                                    $rPrev = app_url('api/preview_file.php?type=submission&id=' . (int)$row['submission_id']);
                                    $rDown = app_url('api/preview_file.php?type=submission&id=' . (int)$row['submission_id'] . '&download=1');
                                    $rLabel = $row['original_filename'] ?: 'Laporan';
                                ?>
                                <a class="btn btn-outline btn-sm" href="<?= e($rPrev) ?>"
                                   data-preview-url="<?= e($rPrev) ?>"
                                   data-preview-name="<?= e($rLabel) ?>"
                                   data-download-url="<?= e($rDown) ?>">
                                        &#8681; <?= e($row['original_filename']) ?>
                                    </a>
                                <?php endif; ?>
                                <div class="text-xs text-muted mt-1">Diunggah: <?= e($row['submitted_at']) ?></div>
                                <?php if (!empty($row['student_note'])): ?>
                                    <div class="text-xs">Catatan mhs: "<?= e($row['student_note']) ?>"</div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-neutral">Belum Mengumpulkan</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($row['submission_id'])): ?>
                                <?= submission_badge((string)$row['status']) ?>
                            <?php else: ?>
                                <span class="text-xs text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($row['submission_id'])): ?>
                                <form method="POST" class="grading-inline-form" style="min-width:340px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="grade_submission">
                                    <input type="hidden" name="submission_id" value="<?= (int)$row['submission_id'] ?>">
                                    <div class="form-row-3" style="gap:8px;margin-bottom:8px;">
                                        <div>
                                            <label style="font-size:11px;"><?= e(t('grades_col_pretest')) ?></label>
                                            <input type="number" step="0.5" min="0" max="100" name="pretest_score" value="<?= e($row['pretest_score'] !== null ? (string)$row['pretest_score'] : '') ?>" placeholder="0-100" style="padding:6px 8px;">
                                        </div>
                                        <div>
                                            <label style="font-size:11px;"><?= e(t('grades_col_practice')) ?></label>
                                            <input type="number" step="0.5" min="0" max="100" name="practice_score" value="<?= e($row['practice_score'] !== null ? (string)$row['practice_score'] : '') ?>" placeholder="0-100" style="padding:6px 8px;">
                                        </div>
                                        <div>
                                            <label style="font-size:11px;"><?= e(t('grades_col_report')) ?></label>
                                            <input type="number" step="0.5" min="0" max="100" name="report_score" value="<?= e($row['report_score'] !== null ? (string)$row['report_score'] : '') ?>" placeholder="0-100" style="padding:6px 8px;">
                                        </div>
                                    </div>
                                    <input type="text" name="asprak_feedback" value="<?= e($row['asprak_feedback'] ?? '') ?>" placeholder="<?= e(l('Tulis feedback koreksi / arahan revisi...', 'Write review feedback or revision guidance...')) ?>" style="margin-bottom:8px;padding:6px 8px;font-size:12.5px;">
                                    <div class="flex gap-2">
                                        <button type="submit" name="status" value="graded" class="btn btn-primary btn-sm"><?= e(t('a_grade_save_score')) ?></button>
                                        <button type="submit" name="status" value="revision" class="btn btn-warning btn-sm"><?= e(t('a_grade_req_rev')) ?></button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <span class="text-xs text-muted"><?= e(l('Menunggu praktikan mengumpulkan tugas.', 'Waiting for student submission.')) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$submissions): ?>
                    <tr><td colspan="4" class="empty-state"><?= e(t('no_data')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('a_grade_sec2_title')) ?> (<?= e($selectedClass['dosen_name']) ?>)</h3>
            <p>
                <?= e(t('col_weights')) ?>: Pre <?= (int)$selectedClass['weight_pretest'] ?>%, Lab <?= (int)$selectedClass['weight_practice'] ?>%,
                Rep <?= (int)$selectedClass['weight_report'] ?>%, Exam <?= (int)$selectedClass['weight_responsi'] ?>%.
            </p>
        </div>
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="submit_all_to_dosen">
            <button type="submit" class="btn btn-success btn-sm"><?= e(t('a_grade_submit_all')) ?></button>
        </form>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_student')) ?></th>
                    <th>Avg Pre / Lab / Rep</th>
                    <th><?= e(l('Input Nilai Responsi', 'Practical Exam Score')) ?></th>
                    <th><?= e(t('col_final_grade')) ?></th>
                    <th><?= e(t('col_grade_validation')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($enrollments as $en): ?>
                    <tr>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar(['name' => $en['student_name'], 'github_username' => $en['github_username'], 'github_avatar_url' => $en['github_avatar_url']], 'avatar-sm') ?>
                                <div>
                                    <div class="font-bold"><?= e($en['student_name']) ?></div>
                                    <div class="text-xs text-muted"><?= e($en['nim_nip']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="text-sm">
                            <?= $en['avg_pretest'] !== null ? number_format((float)$en['avg_pretest'], 1) : '-' ?> /
                            <?= $en['avg_practice'] !== null ? number_format((float)$en['avg_practice'], 1) : '-' ?> /
                            <?= $en['avg_report'] !== null ? number_format((float)$en['avg_report'], 1) : '-' ?>
                        </td>
                        <td>
                            <?php if ($en['validation_status'] === 'approved'): ?>
                                <strong class="score-pill"><?= $en['responsi_score'] !== null ? number_format((float)$en['responsi_score'], 1) : '-' ?></strong>
                                <span class="text-xs text-muted">(Terkunci)</span>
                            <?php else: ?>
                                <form method="POST" class="flex items-center gap-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="save_responsi_and_submit">
                                    <input type="hidden" name="enrollment_id" value="<?= (int)$en['id'] ?>">
                                    <input type="number" step="0.5" min="0" max="100" name="responsi_score" value="<?= e($en['responsi_score'] !== null ? (string)$en['responsi_score'] : '') ?>" placeholder="0-100" style="width:90px;padding:6px 8px;">
                                    <button type="submit" class="btn btn-outline btn-sm"><?= e(t('save')) ?></button>
                                    <button type="submit" name="submit_to_dosen" value="1" class="btn btn-primary btn-sm"><?= e(t('a_grade_submit_one')) ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($en['final_score'] !== null): ?>
                                <strong class="score-pill"><?= number_format((float)$en['final_score'], 2) ?></strong>
                                <span class="grade-chip <?= e(grade_css_class($en['final_grade'])) ?>"><?= e($en['final_grade']) ?></span>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= validation_badge((string)$en['validation_status']) ?>
                            <?php if (!empty($en['dosen_note'])): ?>
                                <div class="text-xs text-muted mt-2">Catatan Dosen: <?= e($en['dosen_note']) ?></div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if ($selectedClass && $gradeChartTotal > 0): ?>
<style>
@media (max-width: 720px) {
    .grading-chart-layout { grid-template-columns: 1fr !important; }
}
</style>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    var canvas = document.getElementById('gradingStatusDoughnutChart');
    if (!canvas || typeof window.Chart === 'undefined') return;

    var rawCounts = [
        <?= (int)$gradeChartStats['on_time_graded'] ?>,
        <?= (int)$gradeChartStats['on_time_pending'] ?>,
        <?= (int)$gradeChartStats['late'] ?>,
        <?= (int)$gradeChartStats['not_submitted'] ?>
    ];
    var total = rawCounts.reduce(function (a, b) { return a + b; }, 0);
    var baseLabels = [
        <?= json_encode(l('Tepat Waktu — Sudah Dinilai', 'On Time — Graded')) ?>,
        <?= json_encode(l('Tepat Waktu — Belum Dinilai', 'On Time — Ungraded')) ?>,
        <?= json_encode(l('Terlambat', 'Late')) ?>,
        <?= json_encode(l('Belum Mengumpulkan', 'Not Submitted')) ?>
    ];
    var formattedLabels = baseLabels.map(function (lbl, idx) {
        var val = rawCounts[idx] || 0;
        var pct = total > 0 ? Math.round((val / total) * 100) : 0;
        return lbl + ': ' + val + ' (' + pct + '%)';
    });

    new Chart(canvas, {
        type: 'doughnut',
        data: {
            labels: formattedLabels,
            datasets: [{
                data: rawCounts,
                backgroundColor: ['#15803d', '#1266c5', '#b91c1c', '#cbd5e1'],
                borderColor: '#ffffff',
                borderWidth: 2,
                hoverOffset: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '64%',
            plugins: {
                legend: {
                    display: true,
                    position: 'bottom',
                    labels: {
                        boxWidth: 12,
                        boxHeight: 12,
                        padding: 10,
                        font: { size: 11 }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function (ctx) {
                            var val = ctx.parsed || 0;
                            var pct = total > 0 ? Math.round((val / total) * 100) : 0;
                            return baseLabels[ctx.dataIndex] + ': ' + val + ' (' + pct + '%)';
                        }
                    }
                }
            }
        }
    });
})();
</script>
<?php endif; ?>

<?php render_footer(); ?>
