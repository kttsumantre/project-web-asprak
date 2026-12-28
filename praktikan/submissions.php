<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $moduleId = (int)($_POST['module_id'] ?? 0);
    $studentNote = trim((string)($_POST['student_note'] ?? ''));

    // Pastikan praktikan terdaftar di kelas pemilik modul ini
    $chk = $pdo->prepare(
        'SELECT m.id, m.class_id, e.validation_status
         FROM modules m
         INNER JOIN enrollments e ON e.class_id = m.class_id AND e.praktikan_id = ?
         WHERE m.id = ?'
    );
    $chk->execute([$praktikanId, $moduleId]);
    $modRow = $chk->fetch();

    if (!$modRow) {
        set_flash('error', 'Modul tidak ditemukan atau Anda tidak terdaftar pada kelas tersebut.');
        redirect('praktikan/submissions.php');
    }

    if ($modRow['validation_status'] === 'approved') {
        set_flash('error', 'Nilai akhir kelas ini sudah dikunci oleh Dosen sehingga laporan tidak dapat diubah lagi.');
        redirect('praktikan/submissions.php');
    }

    if (empty($_FILES['report_file']['name'])) {
        set_flash('error', 'Pilih file laporan praktikum terlebih dahulu (PDF/DOCX/ZIP/TXT/PNG/JPG).');
        redirect('praktikan/submissions.php');
    }

    $upload = handle_file_upload($_FILES['report_file'], 'reports');
    if (!$upload['ok']) {
        set_flash('error', $upload['error']);
        redirect('praktikan/submissions.php');
    }

    $stmtUpsert = $pdo->prepare(
        'INSERT INTO submissions (module_id, praktikan_id, file_path, original_filename, student_note, submitted_at, status)
         VALUES (?, ?, ?, ?, ?, datetime("now", "localtime"), "submitted")
         ON CONFLICT(module_id, praktikan_id) DO UPDATE SET
            file_path = excluded.file_path,
            original_filename = excluded.original_filename,
            student_note = excluded.student_note,
            submitted_at = excluded.submitted_at,
            status = "submitted"'
    );
    $stmtUpsert->execute([$moduleId, $praktikanId, $upload['relative_path'], $upload['original_name'], $studentNote]);
    set_flash('success', 'Laporan praktikum berhasil diunggah! Menunggu koreksi & penilaian dari Asprak.');
    redirect('praktikan/submissions.php');
}

$stmtModules = $pdo->prepare(
    'SELECT m.*, cl.class_name, co.code AS course_code, co.name AS course_name, e.validation_status,
            s.id AS submission_id, s.original_filename AS submitted_filename, s.student_note,
            s.submitted_at, s.pretest_score, s.practice_score, s.report_score,
            s.asprak_feedback, s.status AS submission_status
     FROM modules m
     INNER JOIN classes cl ON cl.id = m.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN enrollments e ON e.class_id = cl.id AND e.praktikan_id = ?
     LEFT JOIN submissions s ON s.module_id = m.id AND s.praktikan_id = ?
     ORDER BY co.code ASC, m.meeting_no ASC'
);
$stmtModules->execute([$praktikanId, $praktikanId]);
$modules = $stmtModules->fetchAll();

render_header('Modul Praktikum & Upload Laporan', $user, 'praktikan/submissions.php');
?>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Daftar Modul &amp; Pengumpulan Laporan Praktikum</h3>
            <p>Unduh materi panduan, unggah file laporan Anda (PDF/DOCX/ZIP/TXT/PNG/JPG maks 10 MB), dan pantau feedback revisi dari Asprak.</p>
        </div>
    </div>
    <div class="card-body">
        <?php foreach ($modules as $m): ?>
            <div class="card" style="box-shadow:none;margin-bottom:16px;">
                <div class="card-header" style="background:var(--surface-muted);">
                    <div>
                        <span class="badge badge-praktikan"><?= e($m['course_code']) ?></span>
                        <span class="badge badge-neutral">Pertemuan <?= (int)$m['meeting_no'] ?></span>
                        <strong style="margin-left:6px;"><?= e($m['title']) ?></strong>
                        <div class="text-xs text-muted mt-2">
                            <?= e($m['class_name']) ?> &bull; Deadline: <strong><?= e($m['deadline'] ?: 'Tidak ditentukan') ?></strong>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <?php if (!empty($m['file_path'])): ?>
                            <a href="<?= e(app_url('download.php?type=module&id=' . (int)$m['id'])) ?>" class="btn btn-outline btn-sm">Unduh Modul</a>
                        <?php endif; ?>
                        <?php if (!empty($m['submission_id'])): ?>
                            <?= submission_badge((string)$m['submission_status']) ?>
                        <?php else: ?>
                            <span class="badge badge-neutral">Belum Mengumpulkan</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card-body">
                    <?php if (!empty($m['description'])): ?>
                        <p class="text-sm mb-3"><?= e($m['description']) ?></p>
                    <?php endif; ?>

                    <?php if (!empty($m['submission_id'])): ?>
                        <div class="alert alert-info" style="flex-direction:column;align-items:flex-start;">
                            <div class="flex items-center justify-between" style="width:100%;flex-wrap:wrap;gap:8px;">
                                <div>
                                    <strong>File Terkumpul:</strong>
                                    <a href="<?= e(app_url('download.php?type=submission&id=' . (int)$m['submission_id'])) ?>" style="text-decoration:underline;font-weight:700;">
                                        <?= e($m['submitted_filename']) ?>
                                    </a>
                                    <span class="text-xs"> (<?= e($m['submitted_at']) ?>)</span>
                                </div>
                                <?php if ($m['report_score'] !== null || $m['pretest_score'] !== null || $m['practice_score'] !== null): ?>
                                    <div class="text-sm font-bold">
                                        Pretest: <?= $m['pretest_score'] !== null ? number_format((float)$m['pretest_score'], 1) : '-' ?> &bull;
                                        Praktikum: <?= $m['practice_score'] !== null ? number_format((float)$m['practice_score'], 1) : '-' ?> &bull;
                                        Laporan: <?= $m['report_score'] !== null ? number_format((float)$m['report_score'], 1) : '-' ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($m['asprak_feedback'])): ?>
                                <div class="text-sm mt-2"><strong>Feedback Asprak:</strong> <?= e($m['asprak_feedback']) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($m['validation_status'] === 'approved'): ?>
                        <div class="text-xs text-muted">Nilai akhir kelas ini sudah divalidasi &amp; dikunci oleh Dosen.</div>
                    <?php else: ?>
                        <form method="POST" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <input type="hidden" name="module_id" value="<?= (int)$m['id'] ?>">
                            <div class="form-row">
                                <div class="form-group" style="margin-bottom:0;">
                                    <label><?= !empty($m['submission_id']) ? 'Unggah Ulang / Revisi File Laporan' : 'Pilih File Laporan Praktikum' ?></label>
                                    <input type="file" name="report_file" required>
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <label>Catatan untuk Asprak (Opsional)</label>
                                    <input type="text" name="student_note" value="<?= e($m['student_note'] ?? '') ?>" placeholder="mis. Revisi bagian pembahasan sudah ditambahkan">
                                </div>
                            </div>
                            <div class="mt-3">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <?= !empty($m['submission_id']) ? 'Unggah Ulang Laporan' : 'Upload Laporan Sekarang' ?>
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if (!$modules): ?>
            <div class="empty-state">Belum ada modul praktikum yang dipublikasikan untuk kelas Anda.</div>
        <?php endif; ?>
    </div>
</div>

<?php render_footer(); ?>
