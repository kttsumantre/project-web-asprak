<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('dosen');
$pdo = get_db();
$dosenId = (int)$user['id'];

$selectedSem = get_selected_semester_id($pdo);
$clsSql = 'SELECT cl.*, co.code AS course_code, co.name AS course_name, sem.name AS semester_name, a.name AS asprak_name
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedClass) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'validate_single') {
        $enrollId = (int)($_POST['enrollment_id'] ?? 0);
        $decision = (string)($_POST['decision'] ?? '');
        $note = trim((string)($_POST['dosen_note'] ?? ''));

        if ($enrollId > 0 && in_array($decision, ['approved', 'revision', 'draft'], true)) {
            $chk = $pdo->prepare('SELECT praktikan_id FROM enrollments WHERE id = ? AND class_id = ?');
            $chk->execute([$enrollId, $selectedClassId]);
            $row = $chk->fetch();
            if ($row) {
                recalculate_enrollment_grade($pdo, $selectedClassId, (int)$row['praktikan_id']);
                $stmt = $pdo->prepare(
                    'UPDATE enrollments
                     SET validation_status = ?, dosen_note = ?, validated_by = ?, validated_at = datetime("now", "localtime")
                     WHERE id = ?'
                );
                $stmt->execute([$decision, $note, $dosenId, $enrollId]);
                $msg = match ($decision) {
                    'approved' => 'Nilai akhir praktikan berhasil divalidasi & dikunci.',
                    'revision' => 'Status dikembalikan ke Asprak untuk revisi penilaian.',
                    default    => 'Kunci nilai dibuka kembali menjadi Draft.',
                };
                set_flash('success', $msg);
            }
        }
        redirect('dosen/validation.php?class_id=' . $selectedClassId);
    }

    if ($action === 'approve_all_submitted') {
        recalculate_class_grades($pdo, $selectedClassId);
        $stmt = $pdo->prepare(
            'UPDATE enrollments
             SET validation_status = "approved", validated_by = ?, validated_at = datetime("now", "localtime")
             WHERE class_id = ? AND validation_status = "submitted"'
        );
        $stmt->execute([$dosenId, $selectedClassId]);
        set_flash('success', 'Seluruh nilai yang diajukan Asprak telah divalidasi & dikunci.');
        redirect('dosen/validation.php?class_id=' . $selectedClassId);
    }

    if ($action === 'verify_bap') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        if ($sessionId > 0) {
            $stmt = $pdo->prepare('UPDATE sessions SET bap_status = "verified", verified_by = ? WHERE id = ? AND class_id = ?');
            $stmt->execute([$dosenId, $sessionId, $selectedClassId]);
            set_flash('success', 'Berita Acara Praktikum (BAP) berhasil diverifikasi.');
        }
        redirect('dosen/validation.php?class_id=' . $selectedClassId);
    }
}

$students = [];
$sessions = [];
if ($selectedClass) {
    $stmtStu = $pdo->prepare(
        'SELECT e.*, u.nim_nip, u.name AS student_name, u.github_username, u.github_avatar_url,
                (SELECT AVG(s.pretest_score) FROM submissions s INNER JOIN modules m ON m.id = s.module_id WHERE m.class_id = e.class_id AND s.praktikan_id = e.praktikan_id) AS avg_pretest,
                (SELECT AVG(s.practice_score) FROM submissions s INNER JOIN modules m ON m.id = s.module_id WHERE m.class_id = e.class_id AND s.praktikan_id = e.praktikan_id) AS avg_practice,
                (SELECT AVG(s.report_score) FROM submissions s INNER JOIN modules m ON m.id = s.module_id WHERE m.class_id = e.class_id AND s.praktikan_id = e.praktikan_id) AS avg_report,
                (SELECT COUNT(*) FROM attendances att INNER JOIN sessions ses ON ses.id = att.session_id WHERE ses.class_id = e.class_id AND att.praktikan_id = e.praktikan_id AND att.status = "hadir" AND att.validation_status = "approved") AS hadir_count,
                (SELECT COUNT(*) FROM sessions ses WHERE ses.class_id = e.class_id) AS total_sessions
         FROM enrollments e
         INNER JOIN users u ON u.id = e.praktikan_id
         WHERE e.class_id = ?
         ORDER BY u.nim_nip ASC'
    );
    $stmtStu->execute([$selectedClassId]);
    $students = $stmtStu->fetchAll();

    $stmtSes = $pdo->prepare(
        'SELECT s.*, u.name AS asprak_name, u.github_username, u.github_avatar_url, m.title AS module_title
         FROM sessions s
         INNER JOIN users u ON u.id = s.created_by
         LEFT JOIN modules m ON m.id = s.module_id
         WHERE s.class_id = ?
         ORDER BY s.session_date DESC, s.id DESC'
    );
    $stmtSes->execute([$selectedClassId]);
    $sessions = $stmtSes->fetchAll();
}

render_header(
    t('d_val_title'),
    $user,
    'dosen/validation.php',
    t('d_val_sub')
);
?>

<div class="card">
    <div class="card-body flex items-center justify-between flex-wrap gap-3">
        <form method="GET" class="flex items-center gap-3 flex-wrap">
            <label style="margin:0;"><?= e(t('select_class')) ?>:</label>
            <select name="class_id" onchange="this.form.submit()" style="max-width:420px;">
                <?php foreach ($classes as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $selectedClassId ? 'selected' : '' ?>>
                        <?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?> (<?= e($cl['class_name']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <?php if ($selectedClass): ?>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="approve_all_submitted">
                <button type="submit" class="btn btn-success btn-sm">&#10003; <?= e(t('d_val_approve_all')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($selectedClass): ?>
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('col_grade_validation')) ?> — <?= e($selectedClass['course_code']) ?></h3>
            <p>
                <?= e(t('role_asprak')) ?>: <strong><?= e($selectedClass['asprak_name']) ?></strong> &bull;
                <?= e(t('col_weights')) ?>: Pre <?= (int)$selectedClass['weight_pretest'] ?>%, Lab <?= (int)$selectedClass['weight_practice'] ?>%, Rep <?= (int)$selectedClass['weight_report'] ?>%, Exam <?= (int)$selectedClass['weight_responsi'] ?>%.
            </p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_student')) ?></th>
                    <th><?= e(t('col_attendance')) ?></th>
                    <th>Avg Pre / Lab / Rep</th>
                    <th>Exam</th>
                    <th><?= e(t('col_final_grade')) ?></th>
                    <th><?= e(t('status')) ?></th>
                    <th><?= e(t('d_val_decision')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $st): ?>
                    <tr>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar(['name' => $st['student_name'], 'github_username' => $st['github_username'], 'github_avatar_url' => $st['github_avatar_url']], 'avatar-sm') ?>
                                <div>
                                    <div class="font-bold"><?= e($st['student_name']) ?></div>
                                    <div class="text-xs text-muted"><?= e($st['nim_nip']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="text-sm"><?= (int)$st['hadir_count'] ?> / <?= (int)$st['total_sessions'] ?></td>
                        <td class="text-sm">
                            <?= $st['avg_pretest'] !== null ? number_format((float)$st['avg_pretest'], 1) : '-' ?> /
                            <?= $st['avg_practice'] !== null ? number_format((float)$st['avg_practice'], 1) : '-' ?> /
                            <?= $st['avg_report'] !== null ? number_format((float)$st['avg_report'], 1) : '-' ?>
                        </td>
                        <td class="text-sm"><?= $st['responsi_score'] !== null ? number_format((float)$st['responsi_score'], 1) : '-' ?></td>
                        <td>
                            <?php if ($st['final_score'] !== null): ?>
                                <strong class="score-pill"><?= number_format((float)$st['final_score'], 2) ?></strong>
                                <span class="grade-chip <?= e(grade_css_class($st['final_grade'])) ?>"><?= e($st['final_grade']) ?></span>
                            <?php else: ?>
                                <span class="text-muted">Belum lengkap</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= validation_badge((string)$st['validation_status']) ?>
                            <?php if (!empty($st['dosen_note'])): ?>
                                <div class="text-xs text-muted mt-1">Catatan: <?= e($st['dosen_note']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="POST" style="min-width:220px;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="validate_single">
                                <input type="hidden" name="enrollment_id" value="<?= (int)$st['id'] ?>">
                                <input type="text" name="dosen_note" value="<?= e($st['dosen_note'] ?? '') ?>" placeholder="Catatan validasi / revisi..." style="margin-bottom:6px;padding:6px 8px;font-size:12px;">
                                <div class="flex gap-2 flex-wrap">
                                    <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm"><?= e(t('d_val_approve')) ?></button>
                                    <button type="submit" name="decision" value="revision" class="btn btn-warning btn-sm"><?= e(t('d_val_revision')) ?></button>
                                    <?php if ($st['validation_status'] === 'approved'): ?>
                                        <button type="submit" name="decision" value="draft" class="btn btn-outline btn-sm"><?= e(t('d_val_unlock')) ?></button>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$students): ?>
                    <tr><td colspan="7" class="empty-state"><?= e(t('no_data')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Verifikasi Berita Acara Praktikum (BAP) & Bukti Kehadiran Asprak', 'Verify Lab Session Logs (BAP) & Assistant Attendance Evidence')) ?></h3>
            <p><?= e(l('Periksa tanda tangan digital dan lokasi GPS Asprak saat membuka sesi sebelum memverifikasi BAP.', 'Inspect the assistant\'s digital signature and GPS coordinates before verifying each session log.')) ?></p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_date_module')) ?></th>
                    <th><?= e(t('col_asprak')) ?></th>
                    <th><?= e(t('att_ready_sig')) ?></th>
                    <th><?= e(t('col_location')) ?></th>
                    <th>BAP</th>
                    <th><?= e(t('actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sessions as $ses): ?>
                    <?php
                        $sMap = ($ses['asprak_latitude'] !== null && $ses['asprak_longitude'] !== null)
                            ? format_map_link((float)$ses['asprak_latitude'], (float)$ses['asprak_longitude'])
                            : null;
                    ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($ses['session_date']) ?></div>
                            <div class="text-xs text-muted"><?= e($ses['module_title'] ?: 'Sesi Umum') ?></div>
                        </td>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar(['name' => $ses['asprak_name'], 'github_username' => $ses['github_username'], 'github_avatar_url' => $ses['github_avatar_url']], 'avatar-xs') ?>
                                <span><?= e($ses['asprak_name']) ?></span>
                            </div>
                        </td>
                        <td>
                            <?php if (!empty($ses['asprak_signature_path'])): ?>
                                <?php $aSig = app_url('download.php?type=session_signature&id=' . (int)$ses['id']); ?>
                                <img src="<?= e($aSig) ?>" alt="TTD Asprak" class="sig-thumb" onclick="openSigModal('<?= e($aSig) ?>', 'TTD Asprak <?= e($ses['asprak_name']) ?> — <?= e($ses['session_date']) ?>')">
                            <?php else: ?>
                                <span class="text-xs text-muted">Belum ada TTD</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="text-sm"><?= e($ses['asprak_location_label'] ?: '-') ?></div>
                            <?php if ($sMap): ?>
                                <a href="<?= e($sMap) ?>" target="_blank" rel="noopener" class="map-link"><?= render_svg_icon('pin') ?> Buka Peta</a>
                            <?php endif; ?>
                        </td>
                        <td class="text-sm"><?= e($ses['bap_summary'] ?: '-') ?></td>
                        <td>
                            <?php if ($ses['bap_status'] !== 'verified'): ?>
                                <form method="POST">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="verify_bap">
                                    <input type="hidden" name="session_id" value="<?= (int)$ses['id'] ?>">
                                    <button type="submit" class="btn btn-primary btn-sm"><?= e(t('d_val_verify_bap')) ?></button>
                                </form>
                            <?php else: ?>
                                <span class="badge badge-success"><?= e(t('bap_verified')) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$sessions): ?>
                    <tr><td colspan="6" class="empty-state">Belum ada berita acara sesi praktikum.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php render_footer(); ?>
