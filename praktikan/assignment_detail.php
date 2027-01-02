<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';
require_once __DIR__ . '/../config/github_api.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];
$asgId = (int)($_GET['id'] ?? $_POST['assignment_id'] ?? 0);

if ($asgId <= 0) {
    redirect('praktikan/submissions.php');
}

// Ambil detail tugas & pastikan praktikan terdaftar pada kelas pemilik tugas
$stmtAsg = $pdo->prepare(
    'SELECT a.*, cl.class_name, co.code AS course_code, co.name AS course_name, co.singkatan_repo AS course_singkatan_repo,
            sem.name AS semester_name, sem.academic_year, sem.term,
            m.meeting_no, m.title AS module_title, s.session_date,
            u.name AS asprak_name, u.github_username AS asprak_gh, u.github_avatar_url AS asprak_avatar,
            e.validation_status AS class_grade_status, e.validated_at AS class_grade_validated_at
     FROM assignments a
     INNER JOIN classes cl ON cl.id = a.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN semesters sem ON sem.id = co.semester_id
     INNER JOIN enrollments e ON e.class_id = cl.id AND e.praktikan_id = ?
     INNER JOIN users u ON u.id = a.created_by
     LEFT JOIN modules m ON m.id = a.module_id
     LEFT JOIN sessions s ON s.id = a.session_id
     WHERE a.id = ?
     LIMIT 1'
);
$stmtAsg->execute([$praktikanId, $asgId]);
$asg = $stmtAsg->fetch();

if (!$asg) {
    set_flash('error', l('Tugas tidak ditemukan atau Anda tidak terdaftar di kelas tersebut.', 'Assignment not found or you are not enrolled in this class.'));
    redirect('praktikan/submissions.php');
}

$stmtSub = $pdo->prepare('SELECT * FROM assignment_submissions WHERE assignment_id = ? AND praktikan_id = ? LIMIT 1');
$stmtSub->execute([$asgId, $praktikanId]);
$sub = $stmtSub->fetch() ?: null;

$deadlineTs = !empty($asg['deadline']) ? strtotime((string)$asg['deadline']) : false;
$isPastDeadline = ($deadlineTs !== false && time() > $deadlineTs);
$isAssignmentLocked = ((int)($asg['is_locked'] ?? 0) === 1 || ($asg['status'] ?? 'open') === 'closed');
// Kunci nilai kelas hanya berlaku pada tugas yang dibuat sebelum/saat nilai divalidasi Dosen.
// Tugas baru yang dibuat sesudahnya tetap terbuka kecuali is_locked=1 atau deadline lewat tanpa allow_late.
$createdTs = !empty($asg['created_at']) ? strtotime((string)$asg['created_at']) : false;
$validatedTs = !empty($asg['class_grade_validated_at']) ? strtotime((string)$asg['class_grade_validated_at']) : false;
$isGradeLocked = ($asg['class_grade_status'] === 'approved' && $validatedTs !== false && $createdTs !== false && $createdTs <= $validatedTs);
$isGraded = ($sub && $sub['status'] === 'graded');
$isRevision = ($sub && $sub['status'] === 'revision');

$canModify = !$isAssignmentLocked && !$isGradeLocked && !$isGraded && (!$isPastDeadline || (int)($asg['allow_late_submission'] ?? 1) === 1 || $isRevision);
$canUnsubmit = $sub && !$isAssignmentLocked && !$isGradeLocked && !$isGraded && (!$isPastDeadline || $isRevision);

// Ambil daftar repo GitHub jika user login dengan GitHub OAuth
$ghToken = (string)($_SESSION['github_access_token'] ?? '');
$ghRepos = [];
if ($canModify && $ghToken !== '' && function_exists('getUserRepos')) {
    $repoRes = getUserRepos($ghToken);
    if (empty($repoRes['error']) && is_array($repoRes['data'])) {
        $ghRepos = $repoRes['data'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_org_repo') {
        if (!$canModify) {
            set_flash('error', l('Pengumpulan ditutup sehingga repositori tidak dapat dibuat.', 'Submission is closed, so a repository cannot be created.'));
            redirect('praktikan/assignment_detail.php?id=' . $asgId);
        }

        $ghUsername = ltrim(trim((string)($user['github_username'] ?? '')), '@');
        if ($ghUsername === '') {
            set_flash('error', l('Username GitHub Anda belum diisi. Lengkapi di menu Profil & GitHub terlebih dahulu.', 'Your GitHub username is not set yet. Update it in Profile & GitHub first.'));
            redirect('praktikan/assignment_detail.php?id=' . $asgId);
        }

        if (!empty($sub['org_repo_url']) || !empty($sub['repo_url'])) {
            set_flash('info', l('Repositori GitHub untuk tugas ini sudah tersedia.', 'A GitHub repository already exists for this assignment.'));
            redirect('praktikan/assignment_detail.php?id=' . $asgId);
        }

        $repoMeta = [
            'course_code'           => (string)($asg['course_code'] ?? ''),
            'course_name'           => (string)($asg['course_name'] ?? ''),
            'course_singkatan_repo' => (string)($asg['course_singkatan_repo'] ?? ''),
            'academic_year'         => (string)($asg['academic_year'] ?? ''),
            'term'                  => (string)($asg['term'] ?? ''),
            'semester_name'         => (string)($asg['semester_name'] ?? ''),
            'class_name'            => (string)($asg['class_name'] ?? ''),
            'meeting_no'            => (int)($asg['meeting_no'] ?? 0),
            'assignment_title'      => (string)($asg['title'] ?? ''),
            'deadline'              => (string)($asg['deadline'] ?? ''),
            'student_nim'           => (string)($user['nim_nip'] ?? ''),
            'github_username'       => $ghUsername,
            'student_name'          => (string)($user['name'] ?? ''),
        ];

        $createRes = createStudentAssignmentRepo($repoMeta, $ghUsername);
        $subIdForLog = $sub ? (int)$sub['id'] : null;

        if (empty($createRes['success'])) {
            log_sync_event(
                $pdo,
                $subIdForLog,
                $praktikanId,
                'single_sync',
                (int)($createRes['code'] ?? 0),
                (int)($createRes['duration_ms'] ?? 0),
                'failed',
                'create_org_repo: ' . (string)($createRes['message'] ?? 'Gagal')
            );
            set_flash('error', (string)($createRes['message'] ?? l('Gagal membuat repositori GitHub.', 'Failed to create GitHub repository.')));
            redirect('praktikan/assignment_detail.php?id=' . $asgId);
        }

        $repoUrl      = (string)$createRes['html_url'];
        $repoFull     = (string)$createRes['full_name'];
        $collabStatus = (string)($createRes['collaborator_status'] ?? 'invited');
        $existingFile = $sub['file_path'] ?? null;
        $actualType   = $existingFile ? 'both' : 'github';
        $lateFlag     = $isPastDeadline ? 1 : 0;
        $newStatus    = $lateFlag === 1 ? 'late' : 'submitted';
        $repoSubStat  = $deadlineTs === false ? 'no_deadline' : ($lateFlag === 1 ? 'late' : 'on_time');

        $stmtUpsertRepo = $pdo->prepare(
            'INSERT INTO assignment_submissions (
                assignment_id, praktikan_id, submission_type, file_path, original_filename,
                repo_url, repo_full_name, org_repo_full_name, org_repo_url, collaborator_status,
                repo_submission_status, student_note, is_late, submitted_at, status
             )
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, datetime("now", "localtime"), ?)
             ON CONFLICT(assignment_id, praktikan_id) DO UPDATE SET
                submission_type = excluded.submission_type,
                repo_url = excluded.repo_url,
                repo_full_name = excluded.repo_full_name,
                org_repo_full_name = excluded.org_repo_full_name,
                org_repo_url = excluded.org_repo_url,
                collaborator_status = excluded.collaborator_status,
                repo_submission_status = excluded.repo_submission_status,
                submitted_at = excluded.submitted_at,
                status = excluded.status'
        );
        $stmtUpsertRepo->execute([
            $asgId,
            $praktikanId,
            $actualType,
            $existingFile,
            $sub['original_filename'] ?? null,
            $repoUrl,
            $repoFull,
            $repoFull,
            $repoUrl,
            $collabStatus,
            $repoSubStat,
            (string)($sub['student_note'] ?? ''),
            $lateFlag,
            $newStatus,
        ]);

        $newSubId = $subIdForLog ?: (int)$pdo->lastInsertId();
        log_sync_event(
            $pdo,
            $newSubId > 0 ? $newSubId : null,
            $praktikanId,
            'single_sync',
            (int)($createRes['code'] ?? 201),
            (int)($createRes['duration_ms'] ?? 0),
            'success',
            'create_org_repo: ' . $repoFull . ' (collab: ' . $collabStatus . ')'
        );

        set_flash(
            $collabStatus === 'failed' ? 'warning' : 'success',
            (string)($createRes['message'] ?? l('Repositori tugas berhasil dibuat.', 'Assignment repository created.'))
        );
        redirect('praktikan/assignment_detail.php?id=' . $asgId);
    }

    if ($action === 'unsubmit') {
        if (!$canUnsubmit) {
            set_flash('error', l('Pengumpulan tidak dapat dibatalkan karena tugas dikunci, sudah dinilai, atau melewati batas waktu.', 'Submission cannot be unsubmitted because it is locked, graded, or past deadline.'));
        } else {
            $pdo->prepare('DELETE FROM assignment_submissions WHERE assignment_id = ? AND praktikan_id = ?')
                ->execute([$asgId, $praktikanId]);
            set_flash('info', l('Pengumpulan tugas berhasil dibatalkan. Anda dapat mengirim ulang sebelum deadline.', 'Submission cancelled (unsubmitted). You may submit again before the deadline.'));
        }
        redirect('praktikan/assignment_detail.php?id=' . $asgId);
    }

    if ($action === 'submit_assignment') {
        if (!$canModify) {
            set_flash('error', l('Pengumpulan ditutup karena tugas dikunci, sudah dinilai, atau melewati batas waktu.', 'Submission closed (locked, graded, or past deadline).'));
            redirect('praktikan/assignment_detail.php?id=' . $asgId);
        }

        $allowedMode = (string)$asg['allowed_submission_type'];
        $chosenType = (string)($_POST['submission_type'] ?? $allowedMode);
        if ($allowedMode === 'file') $chosenType = 'file';
        elseif ($allowedMode === 'github') $chosenType = 'github';
        elseif (!in_array($chosenType, ['file', 'github', 'both'], true)) $chosenType = 'both';

        $studentNote = trim((string)($_POST['student_note'] ?? ''));
        $repoInput = trim((string)($_POST['repo_url'] ?? ''));
        $hasFileUpload = !empty($_FILES['submission_file']['name']);

        $filePath = $sub['file_path'] ?? null;
        $origName = $sub['original_filename'] ?? null;
        $repoUrl = $sub['repo_url'] ?? null;
        $repoFull = $sub['repo_full_name'] ?? null;
        $repoLastCommit = $sub['repo_last_commit_at'] ?? null;
        $repoCommitCount = $sub['repo_commit_count'] ?? null;
        $repoSubStatus = $sub['repo_submission_status'] ?? null;

        // Validasi sesuai jenis pengumpulan yang dipilih
        if ($chosenType === 'file') {
            if (!$hasFileUpload && empty($filePath)) {
                set_flash('error', l('Pilih file tugas terlebih dahulu (PDF/DOCX/ZIP/dll).', 'Please select a file to upload first.'));
                redirect('praktikan/assignment_detail.php?id=' . $asgId);
            }
            $repoUrl = $repoFull = $repoLastCommit = $repoCommitCount = $repoSubStatus = null;
        } elseif ($chosenType === 'github') {
            if ($repoInput === '') {
                set_flash('error', l('Masukkan atau pilih URL Repository GitHub Anda.', 'Please enter or select your GitHub Repository URL.'));
                redirect('praktikan/assignment_detail.php?id=' . $asgId);
            }
            $filePath = $origName = null;
        } else {
            if ($repoInput === '' && !$hasFileUpload && empty($filePath) && empty($repoUrl)) {
                set_flash('error', l('Lampirkan Link Repository GitHub dan/atau Upload File tugas Anda.', 'Please provide a GitHub Repository link and/or upload your file.'));
                redirect('praktikan/assignment_detail.php?id=' . $asgId);
            }
        }

        if ($hasFileUpload && in_array($chosenType, ['file', 'both'], true)) {
            $up = handle_file_upload($_FILES['submission_file'], 'reports');
            if (!$up['ok']) {
                set_flash('error', $up['error']);
                redirect('praktikan/assignment_detail.php?id=' . $asgId);
            }
            $filePath = $up['relative_path'];
            $origName = $up['original_name'];
        }

        if ($repoInput !== '' && in_array($chosenType, ['github', 'both'], true)) {
            $check = validate_github_repo($repoInput, $asg['deadline'] ?? null);
            if (!$check['ok']) {
                set_flash('error', $check['error']);
                redirect('praktikan/assignment_detail.php?id=' . $asgId);
            }
            $repoUrl = $check['repo_url'];
            $repoFull = $check['repo_full_name'];
            $repoLastCommit = $check['last_commit_at'];
            $repoCommitCount = $check['commit_count'];
            $repoSubStatus = $check['submission_status'];
        }

        // Tentukan tipe aktual tersimpan
        $actualType = ($filePath && $repoUrl) ? 'both' : ($repoUrl ? 'github' : 'file');
        $lateFlag = $isPastDeadline ? 1 : 0;
        $newStatus = $lateFlag === 1 ? 'late' : 'submitted';

        $stmtUpsert = $pdo->prepare(
            'INSERT INTO assignment_submissions (assignment_id, praktikan_id, submission_type, file_path, original_filename, repo_url, repo_full_name, repo_last_commit_at, repo_commit_count, repo_submission_status, student_note, is_late, submitted_at, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, datetime("now", "localtime"), ?)
             ON CONFLICT(assignment_id, praktikan_id) DO UPDATE SET
                submission_type = excluded.submission_type,
                file_path = excluded.file_path,
                original_filename = excluded.original_filename,
                repo_url = excluded.repo_url,
                repo_full_name = excluded.repo_full_name,
                repo_last_commit_at = excluded.repo_last_commit_at,
                repo_commit_count = excluded.repo_commit_count,
                repo_submission_status = excluded.repo_submission_status,
                student_note = excluded.student_note,
                is_late = excluded.is_late,
                submitted_at = excluded.submitted_at,
                status = excluded.status'
        );
        $stmtUpsert->execute([
            $asgId, $praktikanId, $actualType, $filePath, $origName,
            $repoUrl, $repoFull, $repoLastCommit, $repoCommitCount, $repoSubStatus,
            $studentNote, $lateFlag, $newStatus,
        ]);

        set_flash('success', $lateFlag === 1
            ? l('Tugas berhasil dikumpulkan (ditandai Terlambat karena melewati deadline).', 'Assignment turned in (marked Late as it is past due).')
            : l('Tugas berhasil dikumpulkan! Menunggu penilaian dari Asprak.', 'Assignment turned in successfully! Awaiting Assistant grading.'));
        redirect('praktikan/assignment_detail.php?id=' . $asgId);
    }
}

$allowedMode = (string)$asg['allowed_submission_type'];
$defaultChoice = $sub['submission_type'] ?? ($allowedMode === 'both' ? 'github' : $allowedMode);

render_header(
    $asg['title'],
    $user,
    'praktikan/submissions.php',
    $asg['course_code'] . ' — ' . $asg['class_name']
);
?>

<div class="mb-3">
    <a href="<?= e(app_url('praktikan/submissions.php')) ?>" class="btn btn-outline btn-sm">&larr; <?= e(l('Kembali ke Daftar Tugas', 'Back to Assignments')) ?></a>
</div>

<div class="classroom-detail-grid">
    <!-- KOLOM KIRI: DETAIL SOAL & LAMPIRAN (ALA GOOGLE CLASSROOM) -->
    <div class="card">
        <div class="card-header">
            <div class="flex items-center gap-3">
                <span class="classroom-icon-circle"><?= render_svg_icon('file') ?></span>
                <div>
                    <h3 style="font-size:18px;"><?= e($asg['title']) ?></h3>
                    <p>
                        <?= e($asg['course_code']) ?> &bull; <?= e($asg['class_name']) ?>
                        <?= !empty($asg['meeting_no']) ? ' &bull; P' . (int)$asg['meeting_no'] : '' ?>
                    </p>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="flex items-center justify-between flex-wrap gap-3 mb-4" style="padding-bottom:14px;border-bottom:1px solid var(--border);">
                <div class="user-inline">
                    <?= render_avatar(['name' => $asg['asprak_name'], 'github_username' => $asg['asprak_gh'], 'github_avatar_url' => $asg['asprak_avatar']], 'avatar-sm') ?>
                    <div>
                        <div class="text-sm font-bold"><?= e($asg['asprak_name']) ?></div>
                        <div class="text-xs text-muted"><?= e(t('role_asprak')) ?> &bull; <?= e($asg['created_at']) ?></div>
                    </div>
                </div>
                <div style="text-align:right;">
                    <div class="text-xs text-muted"><?= e(l('Tenggat Waktu (Deadline)', 'Due Date')) ?></div>
                    <div class="font-bold mono" style="<?= $isPastDeadline ? 'color:var(--danger);' : 'color:var(--brand-navy);' ?>">
                        <?= e($asg['deadline'] ?: l('Tanpa tenggat waktu', 'No due date')) ?>
                    </div>
                    <?php if ($deadlineTs !== false): ?>
                        <?php
                            $diffSec = $deadlineTs - time();
                            if ($diffSec < 0) {
                                $absHours = (int)floor(abs($diffSec) / 3600);
                                $absDays = (int)floor($absHours / 24);
                                $timeHint = $absDays > 0
                                    ? l("Lewat {$absDays} hari", "Overdue {$absDays}d")
                                    : l("Lewat {$absHours} jam", "Overdue {$absHours}h");
                                echo '<span class="badge badge-danger mt-1">' . e($timeHint) . '</span>';
                            } else {
                                $remDays = (int)floor($diffSec / 86400);
                                $remHours = (int)floor(($diffSec % 86400) / 3600);
                                $timeHint = $remDays > 0
                                    ? l("Sisa {$remDays} hari {$remHours} jam", "{$remDays}d {$remHours}h left")
                                    : l("Sisa {$remHours} jam", "{$remHours}h left");
                                $cls = $remDays <= 1 ? 'badge-warning' : 'badge-success';
                                echo '<span class="badge ' . $cls . ' mt-1">' . e($timeHint) . '</span>';
                            }
                        ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mb-4">
                <h4 style="font-size:13.5px;font-weight:700;margin-bottom:8px;color:var(--ink-secondary);"><?= e(l('Instruksi & Deskripsi Tugas', 'Assignment Instructions')) ?></h4>
                <div style="white-space:pre-line;line-height:1.65;color:var(--ink);font-size:14px;">
                    <?= e($asg['description'] ?: l('Tidak ada deskripsi tambahan.', 'No additional instructions.')) ?>
                </div>
            </div>

            <?php if (!empty($asg['attachment_path']) || !empty($asg['attachment_link'])): ?>
                <div style="padding-top:14px;border-top:1px solid var(--border);">
                    <h4 style="font-size:13px;font-weight:700;margin-bottom:10px;color:var(--ink-secondary);"><?= e(l('Lampiran Soal dari Asprak', 'Attachments from Lab Assistant')) ?></h4>
                    <div class="flex gap-2 flex-wrap">
                        <?php if (!empty($asg['attachment_path'])): ?>
                            <?php
                                $aPrev = app_url('api/preview_file.php?type=assignment_file&id=' . (int)$asg['id']);
                                $aDown = app_url('api/preview_file.php?type=assignment_file&id=' . (int)$asg['id'] . '&download=1');
                                $aLabel = $asg['attachment_name'] ?: l('Lampiran Soal', 'Attachment');
                            ?>
                            <a href="<?= e($aPrev) ?>" class="btn btn-outline"
                               data-preview-url="<?= e($aPrev) ?>"
                               data-preview-name="<?= e($aLabel) ?>"
                               data-download-url="<?= e($aDown) ?>">
                                &#128065; <?= e(l('Pratinjau', 'Preview')) ?>: <?= e($aLabel) ?>
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($asg['attachment_link'])): ?>
                            <?php $parsedLink = parse_github_repo_url((string)$asg['attachment_link']); ?>
                            <a href="<?= e($asg['attachment_link']) ?>" target="_blank" rel="noopener" class="btn btn-outline">
                                <?= $parsedLink ? render_svg_icon('github') : '' ?> <?= e(l('Buka Link Soal / Referensi', 'Open External Link')) ?>
                            </a>
                            <?php if ($parsedLink): ?>
                                <button type="button" class="btn btn-outline" data-copy-text="git clone <?= e($parsedLink['clone_url']) ?>" data-copied-label="<?= e(t('copied')) ?>">
                                    <?= render_svg_icon('copy') ?> <?= e(t('sub_copy_clone')) ?>
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- KOLOM KANAN: KARTU "TUGAS ANDA" (YOUR WORK — MULTI-OPSI) -->
    <div class="card" style="align-self:start;">
        <div class="card-header">
            <div>
                <h3><?= e(l('Tugas Anda', 'Your Work')) ?></h3>
                <p><?= e(l('Kumpulkan tugas dan pantau status koreksi Asprak.', 'Turn in your work and track Assistant feedback.')) ?></p>
            </div>
            <?php
                if (!$sub) {
                    if ($isAssignmentLocked) {
                        echo '<span class="badge badge-danger">' . e(l('Terkunci', 'Locked')) . '</span>';
                    } elseif ($isPastDeadline) {
                        echo '<span class="badge badge-danger">' . e(l('Lewat Deadline', 'Past Due')) . '</span>';
                    } else {
                        echo '<span class="badge badge-neutral">' . e(l('Ditugaskan', 'Assigned')) . '</span>';
                    }
                } elseif ($sub['status'] === 'graded') {
                    echo '<span class="badge badge-success">' . e(l('Dinilai', 'Graded')) . '</span>';
                } elseif ($sub['status'] === 'revision') {
                    echo '<span class="badge badge-warning">' . e(l('Perlu Revisi', 'Needs Revision')) . '</span>';
                } elseif ((int)$sub['is_late'] === 1 || $sub['status'] === 'late') {
                    echo '<span class="badge badge-danger">' . e(l('Terlambat Diserahkan', 'Turned In Late')) . '</span>';
                } else {
                    echo '<span class="badge badge-info">' . e(l('Diserahkan', 'Turned In')) . '</span>';
                }
            ?>
        </div>

        <div class="card-body">
            <?php
                $hasAutoRepo = is_array($sub) && (!empty($sub['org_repo_url']) || !empty($sub['repo_url']));
                $activeRepoUrl = is_array($sub) ? (string)(($sub['org_repo_url'] ?? '') !== '' ? $sub['org_repo_url'] : ($sub['repo_url'] ?? '')) : '';
                $activeRepoFull = is_array($sub) ? (string)(($sub['org_repo_full_name'] ?? '') !== '' ? $sub['org_repo_full_name'] : ($sub['repo_full_name'] ?? '')) : '';
                $activeCloneUrl = $activeRepoUrl !== '' ? (rtrim($activeRepoUrl, '/') . '.git') : '';
                $collabState = is_array($sub) ? (string)($sub['collaborator_status'] ?? '') : '';
                $studentGhUser = ltrim(trim((string)($user['github_username'] ?? '')), '@');
            ?>

            <!-- Panel Repo Tugas Otomatis (Pengganti GitHub Classroom) -->
            <?php if (!$hasAutoRepo && $canModify && in_array((string)$asg['allowed_submission_type'], ['github', 'both'], true)): ?>
                <div style="padding:12px 14px;border-radius:12px;background:#f4f7fc;border:1px solid var(--border);margin-bottom:14px;">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <strong style="font-size:13px;color:var(--brand-navy);"><?= e(l('Repositori Tugas', 'Assignment Repository')) ?></strong>
                        <span class="badge badge-info" style="font-size:10.5px;">Private Org</span>
                    </div>
                    <?php if ($studentGhUser === ''): ?>
                        <div class="text-xs text-muted mb-2">
                            <?= e(l('Isi username GitHub di profil terlebih dahulu.', 'Set your GitHub username in your profile first.')) ?>
                            <a href="<?= e(app_url('profile.php')) ?>" style="font-weight:600;"><?= e(l('Buka Profil', 'Open Profile')) ?> &rarr;</a>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm btn-block" disabled>
                            <?= render_svg_icon('github') ?> <?= e(l('Buat Repo Tugas Otomatis', 'Create Assignment Repo')) ?>
                        </button>
                    <?php else: ?>
                        <form method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="create_org_repo">
                            <input type="hidden" name="assignment_id" value="<?= $asgId ?>">
                            <button type="submit" class="btn btn-primary btn-sm btn-block">
                                <?= render_svg_icon('github') ?> <?= e(l('Buat Repo Tugas Otomatis', 'Create Assignment Repo')) ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php elseif ($hasAutoRepo && $activeRepoUrl !== ''): ?>
                <div style="padding:12px 14px;border-radius:12px;background:#f4f7fc;border:1px solid #c7daf5;margin-bottom:14px;">
                    <div class="flex items-center justify-between gap-2 flex-wrap mb-2">
                        <strong style="font-size:13px;color:var(--brand-navy);"><?= e(l('Repo Tugas GitHub', 'GitHub Assignment Repo')) ?></strong>
                        <?php if ($collabState === 'invited'): ?>
                            <span class="badge badge-warning"><?= e(l('Undangan Terkirim', 'Invite Sent')) ?></span>
                        <?php elseif ($collabState === 'already_collaborator'): ?>
                            <span class="badge badge-success"><?= e(l('Kolaborator Aktif', 'Collaborator Active')) ?></span>
                        <?php elseif ($collabState === 'failed'): ?>
                            <span class="badge badge-danger"><?= e(l('Gagal Undang', 'Invite Failed')) ?></span>
                        <?php else: ?>
                            <span class="badge badge-info"><?= e(l('Terhubung', 'Linked')) ?></span>
                        <?php endif; ?>
                    </div>
                    <a href="<?= e($activeRepoUrl) ?>" target="_blank" rel="noopener" class="github-badge-link" style="margin-bottom:8px;display:inline-flex;">
                        <?= render_svg_icon('github') ?>
                        <span><?= e($activeRepoFull !== '' ? $activeRepoFull : $activeRepoUrl) ?></span>
                    </a>
                    <div class="flex items-center gap-2" style="background:#ffffff;border:1px solid var(--border);border-radius:8px;padding:6px 8px;">
                        <code class="mono" style="font-size:11.5px;color:var(--brand-navy);flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">git clone <?= e($activeCloneUrl) ?></code>
                        <button type="button" class="btn btn-outline btn-sm" style="padding:4px 8px;font-size:11.5px;" data-copy-text="git clone <?= e($activeCloneUrl) ?>" data-copied-label="<?= e(t('copied')) ?>">
                            <?= render_svg_icon('copy') ?> <?= e(t('copy')) ?>
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Riwayat / Berkas yang Sudah Dikumpulkan -->
            <?php if ($sub): ?>
                <div style="padding:12px 14px;border-radius:var(--radius-sm);background:var(--surface-subtle);border:1px solid var(--border);margin-bottom:16px;">
                    <div class="text-xs font-bold text-muted mb-2"><?= e(l('Hasil Pengumpulan Saat Ini', 'Current Turn-In')) ?></div>

                    <?php if (!empty($sub['repo_url'])): ?>
                        <div class="mb-2">
                            <a href="<?= e($sub['repo_url']) ?>" target="_blank" rel="noopener" class="github-badge-link">
                                <?= render_svg_icon('github') ?>
                                <span><?= e($sub['repo_full_name'] ?: $sub['repo_url']) ?></span>
                            </a>
                            <?= repo_status_badge($sub['repo_submission_status'] ?? null) ?>
                            <div class="text-xs text-muted mono mt-1">
                                <?= (int)($sub['repo_commit_count'] ?? 0) ?> commits &bull; Last: <?= e($sub['repo_last_commit_at'] ?: '-') ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($sub['file_path'])): ?>
                        <?php
                            $sPrev = app_url('api/preview_file.php?type=assignment_submission&id=' . (int)$sub['id']);
                            $sDown = app_url('api/preview_file.php?type=assignment_submission&id=' . (int)$sub['id'] . '&download=1');
                            $sLabel = $sub['original_filename'] ?: 'Berkas Tugas';
                        ?>
                        <div class="mb-2">
                            <a href="<?= e($sPrev) ?>" class="btn btn-outline btn-sm btn-block"
                               data-preview-url="<?= e($sPrev) ?>"
                               data-preview-name="<?= e($sLabel) ?>"
                               data-download-url="<?= e($sDown) ?>">
                                &#128065; <?= e(l('Pratinjau', 'Preview')) ?>: <?= e($sLabel) ?>
                            </a>
                        </div>
                    <?php endif; ?>

                    <div class="text-xs text-muted">
                        <?= e(l('Dikumpulkan pada', 'Submitted at')) ?>: <span class="mono"><?= e($sub['submitted_at']) ?></span>
                    </div>

                    <?php if ($sub['score'] !== null): ?>
                        <div class="mt-3" style="padding-top:10px;border-top:1px solid var(--border);">
                            <div class="text-xs text-muted"><?= e(l('Nilai Tugas', 'Assignment Score')) ?></div>
                            <div style="font-size:24px;font-weight:800;color:var(--brand-navy);">
                                <?= number_format((float)$sub['score'], 1) ?> <span class="text-xs text-muted">/ 100</span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($sub['asprak_feedback'])): ?>
                        <div class="alert alert-info mt-3" style="margin-bottom:0;font-size:12.5px;">
                            <div><strong><?= e(t('sub_feedback_label')) ?>:</strong> <?= e($sub['asprak_feedback']) ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if ($canUnsubmit): ?>
                        <form method="POST" class="mt-3"
                              data-confirm="<?= e(l('Batalkan pengumpulan tugas ini? Anda bisa mengunggah ulang sebelum deadline.', 'Unsubmit this work? You can turn it in again before the deadline.')) ?>"
                              data-confirm-title="<?= e(l('Batalkan Pengumpulan?', 'Unsubmit Work?')) ?>"
                              data-confirm-ok="<?= e(l('Ya, Batalkan', 'Yes, Unsubmit')) ?>"
                              data-confirm-tone="danger">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="unsubmit">
                            <input type="hidden" name="assignment_id" value="<?= $asgId ?>">
                            <button type="submit" class="btn btn-outline btn-sm btn-block" style="color:var(--danger);">
                                <?= e(l('Batalkan Pengumpulan (Unsubmit)', 'Unsubmit')) ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Form Pengumpulan / Kirim Ulang (Resubmit) -->
            <?php if ($canModify): ?>
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="submit_assignment">
                    <input type="hidden" name="assignment_id" value="<?= $asgId ?>">

                    <?php if ($allowedMode === 'both'): ?>
                        <div class="form-group">
                            <label><?= e(l('Pilih Jenis Pengumpulan', 'Choose Submission Type')) ?></label>
                            <div class="mode-tabs" style="width:100%;display:grid;grid-template-columns:repeat(3,1fr);">
                                <button type="button" class="mode-tab-btn <?= $defaultChoice === 'github' ? 'active' : '' ?>" data-sub-mode="github" onclick="setSubMode('github')">GitHub</button>
                                <button type="button" class="mode-tab-btn <?= $defaultChoice === 'file' ? 'active' : '' ?>" data-sub-mode="file" onclick="setSubMode('file')">File</button>
                                <button type="button" class="mode-tab-btn <?= $defaultChoice === 'both' ? 'active' : '' ?>" data-sub-mode="both" onclick="setSubMode('both')"><?= e(l('Keduanya', 'Both')) ?></button>
                            </div>
                            <input type="hidden" name="submission_type" id="subTypeInput" value="<?= e($defaultChoice) ?>">
                        </div>
                    <?php else: ?>
                        <input type="hidden" name="submission_type" id="subTypeInput" value="<?= e($allowedMode) ?>">
                    <?php endif; ?>

                    <div id="subGithubGroup" class="form-group" style="<?= $defaultChoice === 'file' ? 'display:none;' : '' ?>">
                        <?php if (!empty($ghRepos)): ?>
                            <div style="margin-bottom:10px;">
                                <label><?= e(l('Pilih dari Repositori GitHub Anda', 'Pick from Your GitHub Repositories')) ?></label>
                                <select id="ghRepoPicker" onchange="pickGithubRepo(this.value)">
                                    <option value="">— <?= e(l('Pilih repositori...', 'Select repository...')) ?> —</option>
                                    <?php foreach ($ghRepos as $repo): ?>
                                        <?php
                                            $rUrl  = (string)($repo['html_url'] ?? '');
                                            $rName = (string)($repo['full_name'] ?? '');
                                            $rPriv = !empty($repo['private']) ? ' (Private)' : '';
                                            $isSelected = (!empty($sub['repo_url']) && $sub['repo_url'] === $rUrl) ? 'selected' : '';
                                        ?>
                                        <?php if ($rUrl !== ''): ?>
                                            <option value="<?= e($rUrl) ?>" <?= $isSelected ?>><?= e($rName . $rPriv) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                                <div class="field-hint"><?= e(l('Otomatis terhubung dari akun GitHub Anda.', 'Automatically loaded from your GitHub account.')) ?></div>
                            </div>
                        <?php endif; ?>

                        <label><?= e(t('sub_repo_label')) ?></label>
                        <input type="text" id="repoUrlInput" name="repo_url" value="<?= e($sub['repo_url'] ?? '') ?>" placeholder="https://github.com/username/nama-repo">
                        <div class="field-hint"><?= e(t('sub_repo_hint')) ?></div>
                    </div>

                    <div id="subFileGroup" class="form-group" style="<?= $defaultChoice === 'github' ? 'display:none;' : '' ?>">
                        <label><?= e(l('Upload File Tugas (PDF/DOCX/ZIP/JPG/PNG, max 10MB)', 'Upload Assignment File (PDF/DOCX/ZIP/JPG/PNG, max 10MB)')) ?></label>
                        <input type="file" name="submission_file">
                    </div>

                    <div class="form-group">
                        <label><?= e(t('sub_note_label')) ?> (<?= e(t('optional')) ?>)</label>
                        <input type="text" name="student_note" value="<?= e($sub['student_note'] ?? '') ?>" placeholder="<?= e(t('sub_note_ph')) ?>">
                    </div>

                    <button type="submit" class="btn btn-primary btn-block btn-lg">
                        <?= $sub ? e(l('Kirim Ulang Tugas (Resubmit)', 'Resubmit Work')) : e(l('Serahkan Tugas (Turn In)', 'Turn In Assignment')) ?>
                    </button>
                </form>
            <?php else: ?>
                <div class="text-xs text-muted" style="text-align:center;padding:8px;">
                    <?php if ($isGraded): ?>
                        <?= e(l('Tugas sudah dinilai oleh Asprak.', 'This assignment has been graded by your Lab Assistant.')) ?>
                    <?php elseif ($isAssignmentLocked): ?>
                        <?= e(l('Pengumpulan tugas ini sedang dikunci oleh Asprak.', 'Submissions for this assignment are locked by your Lab Assistant.')) ?>
                    <?php elseif ($isGradeLocked): ?>
                        <?= e(t('sub_locked_notice')) ?>
                    <?php else: ?>
                        <?= e(l('Batas waktu pengumpulan telah berakhir.', 'The deadline for this assignment has passed.')) ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function setSubMode(mode) {
    var inp = document.getElementById('subTypeInput');
    var ghG = document.getElementById('subGithubGroup');
    var fiG = document.getElementById('subFileGroup');
    if (inp) inp.value = mode;
    if (ghG) ghG.style.display = (mode === 'github' || mode === 'both') ? '' : 'none';
    if (fiG) fiG.style.display = (mode === 'file' || mode === 'both') ? '' : 'none';
    document.querySelectorAll('[data-sub-mode]').forEach(function (b) {
        b.classList.toggle('active', b.getAttribute('data-sub-mode') === mode);
    });
}
function pickGithubRepo(url) {
    var input = document.getElementById('repoUrlInput');
    if (input && url) {
        input.value = url;
    }
}
</script>

<?php render_footer(); ?>