<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('dosen');
$pdo = get_db();
$dosenId = (int)$user['id'];

$stmtClasses = $pdo->prepare(
    'SELECT cl.*, co.code AS course_code, co.name AS course_name, a.name AS asprak_name
     FROM classes cl
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users a ON a.id = cl.asprak_id
     WHERE cl.dosen_id = ?
     ORDER BY cl.id ASC'
);
$stmtClasses->execute([$dosenId]);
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
            // Pastikan enrollment milik kelas dosen ini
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
        set_flash('success', 'Seluruh nilai yang diajukan Asprak telah divalidasi & dikunci!');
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
        'SELECT e.*, u.nim_nip, u.name AS student_name,
                (SELECT AVG(s.pretest_score) FROM submissions s INNER JOIN modules m ON m.id = s.module_id WHERE m.class_id = e.class_id AND s.praktikan_id = e.praktikan_id) AS avg_pretest,
                (SELECT AVG(s.practice_score) FROM submissions s INNER JOIN modules m ON m.id = s.module_id WHERE m.class_id = e.class_id AND s.praktikan_id = e.praktikan_id) AS avg_practice,
                (SELECT AVG(s.report_score) FROM submissions s INNER JOIN modules m ON m.id = s.module_id WHERE m.class_id = e.class_id AND s.praktikan_id = e.praktikan_id) AS avg_report,
                (SELECT COUNT(*) FROM attendances att INNER JOIN sessions ses ON ses.id = att.session_id WHERE ses.class_id = e.class_id AND att.praktikan_id = e.praktikan_id AND att.status = "hadir") AS hadir_count,
                (SELECT COUNT(*) FROM sessions ses WHERE ses.class_id = e.class_id) AS total_sessions
         FROM enrollments e
         INNER JOIN users u ON u.id = e.praktikan_id
         WHERE e.class_id = ?
         ORDER BY u.nim_nip ASC'
    );
    $stmtStu->execute([$selectedClassId]);
    $students = $stmtStu->fetchAll();

    $stmtSes = $pdo->prepare(
        'SELECT s.*, u.name AS asprak_name, m.title AS module_title
         FROM sessions s
         INNER JOIN users u ON u.id = s.created_by
         LEFT JOIN modules m ON m.id = s.module_id
         WHERE s.class_id = ?
         ORDER BY s.session_date DESC, s.id DESC'
    );
    $stmtSes->execute([$selectedClassId]);
    $sessions = $stmtSes->fetchAll();
}

render_header('Validasi Nilai Akhir & Verifikasi BAP', $user, 'dosen/validation.php');
?>

<div class="card">
    <div class="card-body flex items-center justify-between flex-wrap gap-3">
        <form method="GET" class="flex items-center gap-3 flex-wrap">
            <label style="margin:0;">Pilih Kelas:</label>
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
                <button type="submit" class="btn btn-success btn-sm">&#10003; Setujui Semua yang Diajukan Asprak</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($selectedClass): ?>
<div class="card">
    <div class="card-header">
        <div>
            <h3>Validasi Nilai Akhir Praktikan — <?= e($selectedClass['course_code']) ?></h3>
            <p>
                Asprak: <strong><?= e($selectedClass['asprak_name']) ?></strong> &bull;
                Bobot: Pretest <?= (int)$selectedClass['weight_pretest'] ?>%, Praktikum <?= (int)$selectedClass['weight_practice'] ?>%, Laporan <?= (int)$selectedClass['weight_report'] ?>%, Responsi <?= (int)$selectedClass['weight_responsi'] ?>%.
            </p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Praktikan</th>
                    <th>Hadir</th>
                    <th>Avg Pre / Prak / Lap</th>
                    <th>Responsi</th>
                    <th>Nilai Akhir</th>
                    <th>Status Validasi</th>
                    <th>Keputusan Dosen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $st): ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($st['student_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($st['nim_nip']) ?></div>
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
                                <div class="text-xs text-muted mt-2">Catatan: <?= e($st['dosen_note']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="POST" style="min-width:230px;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="validate_single">
                                <input type="hidden" name="enrollment_id" value="<?= (int)$st['id'] ?>">
                                <input type="text" name="dosen_note" value="<?= e($st['dosen_note'] ?? '') ?>" placeholder="Catatan validasi / revisi..." style="margin-bottom:6px;padding:6px 8px;font-size:12px;">
                                <div class="flex gap-2 flex-wrap">
                                    <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm">Approve</button>
                                    <button type="submit" name="decision" value="revision" class="btn btn-warning btn-sm">Revisi</button>
                                    <?php if ($st['validation_status'] === 'approved'): ?>
                                        <button type="submit" name="decision" value="draft" class="btn btn-outline btn-sm">Buka Kunci</button>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$students): ?>
                    <tr><td colspan="7" class="empty-state">Belum ada praktikan di kelas ini.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Verifikasi Berita Acara Praktikum (BAP) Asprak</h3>
            <p>Verifikasi pelaksanaan sesi praktikum oleh Asprak sebagai bukti jaga laboratorium.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Modul / Topik</th>
                    <th>Asprak</th>
                    <th>Ringkasan BAP</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sessions as $ses): ?>
                    <tr>
                        <td class="font-bold"><?= e($ses['session_date']) ?></td>
                        <td><?= e($ses['module_title'] ?: 'Sesi Umum') ?></td>
                        <td><?= e($ses['asprak_name']) ?></td>
                        <td><?= e($ses['bap_summary'] ?: '-') ?></td>
                        <td>
                            <?php if ($ses['bap_status'] === 'verified'): ?>
                                <span class="badge badge-success">Terverifikasi</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Menunggu Verifikasi</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ses['bap_status'] !== 'verified'): ?>
                                <form method="POST">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="verify_bap">
                                    <input type="hidden" name="session_id" value="<?= (int)$ses['id'] ?>">
                                    <button type="submit" class="btn btn-primary btn-sm">Verifikasi BAP</button>
                                </form>
                            <?php else: ?>
                                <span class="text-xs text-muted">Selesai</span>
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
