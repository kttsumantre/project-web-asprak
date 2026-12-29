<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];
$selectedSem = get_selected_semester_id($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $moduleId = (int)($_POST['module_id'] ?? 0);
    $studentNote = trim((string)($_POST['student_note'] ?? ''));
    $repoInput = trim((string)($_POST['repo_url'] ?? ''));

    $chk = $pdo->prepare(
        'SELECT m.id, m.class_id, m.deadline, e.validation_status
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
        set_flash('error', 'Nilai akhir kelas ini sudah dikunci oleh Dosen sehingga pengumpulan tidak dapat diubah lagi.');
        redirect('praktikan/submissions.php');
    }

    $hasFile = !empty($_FILES['report_file']['name']);
    $hasRepo = $repoInput !== '';

    if (!$hasFile && !$hasRepo) {
        set_flash('error', 'Lampirkan Link Repository GitHub Publik atau unggah File Laporan Praktikum (minimal salah satu).');
        redirect('praktikan/submissions.php');
    }

    // Ambil data submission lama jika ada (agar upload ulang repo tidak menghapus file lama dan sebaliknya)
    $oldSubStmt = $pdo->prepare('SELECT * FROM submissions WHERE module_id = ? AND praktikan_id = ?');
    $oldSubStmt->execute([$moduleId, $praktikanId]);
    $oldSub = $oldSubStmt->fetch();

    $filePath = $oldSub['file_path'] ?? '';
    $origName = $oldSub['original_filename'] ?? '';
    if ($hasFile) {
        $upload = handle_file_upload($_FILES['report_file'], 'reports');
        if (!$upload['ok']) {
            set_flash('error', $upload['error']);
            redirect('praktikan/submissions.php');
        }
        $filePath = $upload['relative_path'];
        $origName = $upload['original_name'];
    }

    $repoUrl = $oldSub['repo_url'] ?? null;
    $repoFull = $oldSub['repo_full_name'] ?? null;
    $repoLastCommit = $oldSub['repo_last_commit_at'] ?? null;
    $repoCommitCount = $oldSub['repo_commit_count'] ?? null;
    $repoSubStatus = $oldSub['repo_submission_status'] ?? null;
    $repoCheckedAt = $oldSub['repo_checked_at'] ?? null;

    if ($hasRepo) {
        $check = validate_github_repo($repoInput, $modRow['deadline'] ?? null);
        if (!$check['ok']) {
            set_flash('error', $check['error']);
            redirect('praktikan/submissions.php');
        }
        $repoUrl = $check['repo_url'];
        $repoFull = $check['repo_full_name'];
        $repoLastCommit = $check['last_commit_at'];
        $repoCommitCount = $check['commit_count'];
        $repoSubStatus = $check['submission_status'];
        $repoCheckedAt = date('Y-m-d H:i:s');
    }

    $stmtUpsert = $pdo->prepare(
        'INSERT INTO submissions (module_id, praktikan_id, file_path, original_filename, repo_url, repo_full_name, repo_last_commit_at, repo_commit_count, repo_submission_status, repo_checked_at, student_note, submitted_at, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, datetime("now", "localtime"), "submitted")
         ON CONFLICT(module_id, praktikan_id) DO UPDATE SET
            file_path = excluded.file_path,
            original_filename = excluded.original_filename,
            repo_url = excluded.repo_url,
            repo_full_name = excluded.repo_full_name,
            repo_last_commit_at = excluded.repo_last_commit_at,
            repo_commit_count = excluded.repo_commit_count,
            repo_submission_status = excluded.repo_submission_status,
            repo_checked_at = excluded.repo_checked_at,
            student_note = excluded.student_note,
            submitted_at = excluded.submitted_at,
            status = "submitted"'
    );
    $stmtUpsert->execute([
        $moduleId, $praktikanId, $filePath, $origName,
        $repoUrl, $repoFull, $repoLastCommit, $repoCommitCount, $repoSubStatus, $repoCheckedAt,
        $studentNote,
    ]);

    $extraMsg = $hasRepo
        ? " Repository {$repoFull} terverifikasi ({$repoCommitCount} commit, status: " . ($repoSubStatus === 'late' ? t('repo_late') : t('repo_on_time')) . ")."
        : '';
    set_flash('success', 'Tugas praktikum berhasil dikumpulkan!' . $extraMsg . ' Menunggu koreksi Asprak.');
    redirect('praktikan/submissions.php');
}

$modSql = 'SELECT m.*, cl.class_name, co.code AS course_code, co.name AS course_name, sem.name AS semester_name, e.validation_status,
                  s.id AS submission_id, s.file_path AS submitted_file_path, s.original_filename AS submitted_filename,
                  s.repo_url, s.repo_full_name, s.repo_last_commit_at, s.repo_commit_count, s.repo_submission_status,
                  s.student_note, s.submitted_at, s.pretest_score, s.practice_score, s.report_score,
                  s.asprak_feedback, s.status AS submission_status
           FROM modules m
           INNER JOIN classes cl ON cl.id = m.class_id
           INNER JOIN courses co ON co.id = cl.course_id
           INNER JOIN semesters sem ON sem.id = co.semester_id
           INNER JOIN enrollments e ON e.class_id = cl.id AND e.praktikan_id = ?
           LEFT JOIN submissions s ON s.module_id = m.id AND s.praktikan_id = ?';
$modParams = [$praktikanId, $praktikanId];
if ($selectedSem !== 'all') {
    $modSql .= ' WHERE co.semester_id = ?';
    $modParams[] = (int)$selectedSem;
}
$modSql .= ' ORDER BY co.code ASC, m.meeting_no ASC';
$stmtModules = $pdo->prepare($modSql);
$stmtModules->execute($modParams);
$modules = $stmtModules->fetchAll();

render_header(
    t('sub_page_title'),
    $user,
    'praktikan/submissions.php',
    t('sub_page_subtitle')
);
?>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('sub_card_title')) ?></h3>
            <p><?= e(t('sub_card_sub')) ?></p>
        </div>
    </div>
    <div class="card-body">
        <?php foreach ($modules as $m): ?>
            <?php
                $starterParsed = !empty($m['starter_repo_url']) ? parse_github_repo_url((string)$m['starter_repo_url']) : null;
            ?>
            <div class="card" style="box-shadow:none;margin-bottom:16px;">
                <div class="card-header" style="background:var(--surface-subtle);">
                    <div>
                        <span class="badge badge-praktikan"><?= e($m['course_code']) ?></span>
                        <span class="badge badge-neutral">P<?= (int)$m['meeting_no'] ?></span>
                        <strong style="margin-left:6px;"><?= e($m['title']) ?></strong>
                        <div class="text-xs text-muted mt-1">
                            <?= e($m['class_name']) ?> &bull; Deadline: <strong class="mono"><?= e($m['deadline'] ?: '-') ?></strong>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <?php if (!empty($m['file_path'])): ?>
                            <a href="<?= e(app_url('download.php?type=module&id=' . (int)$m['id'])) ?>" class="btn btn-outline btn-sm"><?= e(t('sub_download_module')) ?></a>
                        <?php endif; ?>
                        <?php if ($starterParsed): ?>
                            <a href="<?= e($starterParsed['url']) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">
                                <?= render_svg_icon('github') ?> <?= e(t('sub_open_starter')) ?>
                            </a>
                            <button type="button" class="btn btn-outline btn-sm" data-copy-text="git clone <?= e($starterParsed['clone_url']) ?>" data-copied-label="<?= e(t('copied')) ?>">
                                <?= render_svg_icon('copy') ?> <?= e(t('sub_copy_clone')) ?>
                            </button>
                        <?php endif; ?>
                        <?php if (!empty($m['submission_id'])): ?>
                            <?= submission_badge((string)$m['submission_status']) ?>
                        <?php else: ?>
                            <span class="badge badge-neutral"><?= e(t('sub_not_submitted')) ?></span>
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
                                <div class="flex items-center gap-2 flex-wrap">
                                    <?php if (!empty($m['submitted_file_path'])): ?>
                                        <span>
                                            <strong>File:</strong>
                                            <a href="<?= e(app_url('download.php?type=submission&id=' . (int)$m['submission_id'])) ?>" style="text-decoration:underline;font-weight:700;">
                                                <?= e($m['submitted_filename']) ?>
                                            </a>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($m['repo_url'])): ?>
                                        <span class="flex items-center gap-2 flex-wrap">
                                            <a href="<?= e($m['repo_url']) ?>" target="_blank" rel="noopener" class="github-badge-link">
                                                <?= render_svg_icon('github') ?>
                                                <span><?= e($m['repo_full_name'] ?: $m['repo_url']) ?></span>
                                            </a>
                                            <?= repo_status_badge($m['repo_submission_status'] ?? null) ?>
                                            <span class="text-xs mono"><?= (int)($m['repo_commit_count'] ?? 0) ?> commits &bull; Last: <?= e($m['repo_last_commit_at'] ?: '-') ?></span>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($m['report_score'] !== null || $m['pretest_score'] !== null || $m['practice_score'] !== null): ?>
                                    <div class="text-sm font-bold">
                                        Pre: <?= $m['pretest_score'] !== null ? number_format((float)$m['pretest_score'], 1) : '-' ?> &bull;
                                        Prak: <?= $m['practice_score'] !== null ? number_format((float)$m['practice_score'], 1) : '-' ?> &bull;
                                        Lap: <?= $m['report_score'] !== null ? number_format((float)$m['report_score'], 1) : '-' ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($m['asprak_feedback'])): ?>
                                <div class="text-sm mt-2"><strong><?= e(t('sub_feedback_label')) ?>:</strong> <?= e($m['asprak_feedback']) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($m['validation_status'] === 'approved'): ?>
                        <div class="text-xs text-muted"><?= e(t('sub_locked_notice')) ?></div>
                    <?php else: ?>
                        <form method="POST" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <input type="hidden" name="module_id" value="<?= (int)$m['id'] ?>">
                            <div class="form-group">
                                <label><?= e(t('sub_repo_label')) ?></label>
                                <input type="text" name="repo_url" value="<?= e($m['repo_url'] ?? '') ?>" placeholder="https://github.com/username/tugas-modul-<?= (int)$m['meeting_no'] ?>">
                                <div class="field-hint"><?= e(t('sub_repo_hint')) ?></div>
                            </div>
                            <div class="form-row">
                                <div class="form-group" style="margin-bottom:0;">
                                    <label><?= e(t('sub_file_label')) ?></label>
                                    <input type="file" name="report_file">
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <label><?= e(t('sub_note_label')) ?> (<?= e(t('optional')) ?>)</label>
                                    <input type="text" name="student_note" value="<?= e($m['student_note'] ?? '') ?>" placeholder="<?= e(t('sub_note_ph')) ?>">
                                </div>
                            </div>
                            <div class="mt-3">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <?= !empty($m['submission_id']) ? e(t('sub_resubmit_btn')) : e(t('sub_submit_btn')) ?>
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if (!$modules): ?>
            <div class="empty-state"><?= e(t('sub_empty')) ?></div>
        <?php endif; ?>
    </div>
</div>

<?php render_footer(); ?>
