<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

// RBAC Tegas: HANYA Asprak yang dapat membuat, mengedit, dan menghapus Pertemuan, Modul, & Tugas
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

$activeTab = in_array($_GET['tab'] ?? '', ['assignments', 'modules', 'sessions'], true)
    ? (string)$_GET['tab']
    : 'assignments';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedClass) {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    // ==================== CRUD TUGAS / SOAL (ASSIGNMENTS) ====================
    if ($action === 'save_assignment') {
        $asgId = (int)($_POST['assignment_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $sessionId = (int)($_POST['session_id'] ?? 0) ?: null;
        $moduleId = (int)($_POST['module_id'] ?? 0) ?: null;
        $deadlineRaw = trim((string)($_POST['deadline'] ?? ''));
        $deadline = $deadlineRaw !== '' ? str_replace('T', ' ', $deadlineRaw) : null;
        if ($deadline !== null && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $deadline)) {
            $deadline .= ':00';
        }
        $allowedType = in_array($_POST['allowed_submission_type'] ?? '', ['both', 'file', 'github'], true)
            ? (string)$_POST['allowed_submission_type']
            : 'both';
        $allowLate = isset($_POST['allow_late_submission']) ? 1 : 0;
        $isLocked = isset($_POST['is_locked']) ? 1 : 0;
        $asgStatus = $isLocked === 1 ? 'closed' : 'open';
        $attLink = trim((string)($_POST['attachment_link'] ?? ''));

        if ($title === '') {
            set_flash('error', l('Judul tugas wajib diisi.', 'Assignment title is required.'));
            redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=assignments');
        }

        if ($attLink !== '' && !filter_var($attLink, FILTER_VALIDATE_URL)) {
            set_flash('error', l('Format link lampiran/soal tidak valid (awali dengan https://).', 'Attachment link URL is invalid (must start with https://).'));
            redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=assignments');
        }

        $attPath = null;
        $attName = null;
        if ($asgId > 0) {
            $old = $pdo->prepare('SELECT attachment_path, attachment_name FROM assignments WHERE id = ? AND class_id = ?');
            $old->execute([$asgId, $selectedClassId]);
            $oldRow = $old->fetch();
            if ($oldRow) {
                $attPath = $oldRow['attachment_path'];
                $attName = $oldRow['attachment_name'];
            }
        }

        if (!empty($_FILES['attachment_file']['name'])) {
            $up = handle_file_upload($_FILES['attachment_file'], 'assignments');
            if (!$up['ok']) {
                set_flash('error', $up['error']);
                redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=assignments');
            }
            $attPath = $up['relative_path'];
            $attName = $up['original_name'];
        }

        if ($asgId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE assignments
                 SET session_id = ?, module_id = ?, title = ?, description = ?,
                     attachment_path = ?, attachment_name = ?, attachment_link = ?,
                     deadline = ?, allowed_submission_type = ?, allow_late_submission = ?,
                     status = ?, is_locked = ?,
                     updated_at = datetime("now", "localtime")
                 WHERE id = ? AND class_id = ?'
            );
            $stmt->execute([$sessionId, $moduleId, $title, $desc, $attPath, $attName, $attLink ?: null, $deadline, $allowedType, $allowLate, $asgStatus, $isLocked, $asgId, $selectedClassId]);
            set_flash('success', l('Soal tugas berhasil diperbarui.', 'Assignment updated successfully.'));
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO assignments (class_id, session_id, module_id, title, description, attachment_path, attachment_name, attachment_link, deadline, allowed_submission_type, allow_late_submission, status, is_locked, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$selectedClassId, $sessionId, $moduleId, $title, $desc, $attPath, $attName, $attLink ?: null, $deadline, $allowedType, $allowLate, $asgStatus, $isLocked, $asprakId]);
            set_flash('success', l('Tugas baru berhasil dipublikasikan ke kelas!', 'New assignment published to class!'));
        }
        redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=assignments');
    }

    if ($action === 'delete_assignment') {
        $asgId = (int)($_POST['assignment_id'] ?? 0);
        if ($asgId > 0) {
            $pdo->prepare('DELETE FROM assignments WHERE id = ? AND class_id = ?')->execute([$asgId, $selectedClassId]);
            set_flash('info', l('Tugas berhasil dihapus.', 'Assignment deleted.'));
        }
        redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=assignments');
    }

    // ==================== CRUD MODUL (MODULES) ====================
    if ($action === 'save_module') {
        $modId = (int)($_POST['module_id'] ?? 0);
        $meetingNo = max(1, (int)($_POST['meeting_no'] ?? 1));
        $title = trim((string)($_POST['title'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $deadlineRaw = trim((string)($_POST['deadline'] ?? ''));
        $deadline = $deadlineRaw !== '' ? str_replace('T', ' ', $deadlineRaw) : null;
        $starterInput = trim((string)($_POST['starter_repo_url'] ?? ''));

        if ($title === '') {
            set_flash('error', l('Judul modul wajib diisi.', 'Module title is required.'));
            redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=modules');
        }

        $starterUrl = null;
        if ($starterInput !== '') {
            $parsed = parse_github_repo_url($starterInput);
            if (!$parsed) {
                set_flash('error', l('Format Link Repo Starter GitHub tidak valid.', 'Invalid GitHub Starter Repo URL format.'));
                redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=modules');
            }
            $starterUrl = $parsed['url'];
        }

        $filePath = null;
        $origName = null;
        if ($modId > 0) {
            $old = $pdo->prepare('SELECT file_path, original_filename FROM modules WHERE id = ? AND class_id = ?');
            $old->execute([$modId, $selectedClassId]);
            $oldRow = $old->fetch();
            if ($oldRow) {
                $filePath = $oldRow['file_path'];
                $origName = $oldRow['original_filename'];
            }
        }

        if (!empty($_FILES['module_file']['name'])) {
            $up = handle_file_upload($_FILES['module_file'], 'modules');
            if (!$up['ok']) {
                set_flash('error', $up['error']);
                redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=modules');
            }
            $filePath = $up['relative_path'];
            $origName = $up['original_name'];
        }

        if ($modId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE modules
                 SET meeting_no = ?, title = ?, description = ?, file_path = ?, original_filename = ?, starter_repo_url = ?, deadline = ?
                 WHERE id = ? AND class_id = ?'
            );
            $stmt->execute([$meetingNo, $title, $desc, $filePath, $origName, $starterUrl, $deadline, $modId, $selectedClassId]);
            set_flash('success', l('Modul praktikum berhasil diperbarui.', 'Lab module updated.'));
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO modules (class_id, meeting_no, title, description, file_path, original_filename, starter_repo_url, deadline, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$selectedClassId, $meetingNo, $title, $desc, $filePath, $origName, $starterUrl, $deadline, $asprakId]);
            set_flash('success', l('Modul praktikum baru berhasil ditambahkan.', 'New lab module created.'));
        }
        redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=modules');
    }

    if ($action === 'delete_module') {
        $modId = (int)($_POST['module_id'] ?? 0);
        if ($modId > 0) {
            $pdo->prepare('DELETE FROM modules WHERE id = ? AND class_id = ?')->execute([$modId, $selectedClassId]);
            set_flash('info', l('Modul berhasil dihapus.', 'Module deleted.'));
        }
        redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=modules');
    }

    // ==================== CRUD PERTEMUAN (SESSIONS) ====================
    if ($action === 'save_session') {
        $sesId = (int)($_POST['session_id'] ?? 0);
        $moduleId = (int)($_POST['module_id'] ?? 0) ?: null;
        $sessionDate = trim((string)($_POST['session_date'] ?? date('Y-m-d')));
        $bapSummary = trim((string)($_POST['bap_summary'] ?? ''));
        $isOpen = isset($_POST['is_open']) ? 1 : 0;

        if ($sesId > 0) {
            $pdo->prepare('UPDATE sessions SET module_id = ?, session_date = ?, bap_summary = ?, is_open = ? WHERE id = ? AND class_id = ?')
                ->execute([$moduleId, $sessionDate, $bapSummary, $isOpen, $sesId, $selectedClassId]);
            set_flash('success', l('Data pertemuan berhasil diperbarui.', 'Session updated.'));
        } else {
            $token = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
            $pdo->prepare('INSERT INTO sessions (class_id, module_id, session_date, token, is_open, bap_summary, asprak_location_label, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$selectedClassId, $moduleId, $sessionDate, $token, $isOpen, $bapSummary, $selectedClass['room'], $asprakId]);
            set_flash('success', l("Pertemuan baru dibuat (Token: {$token}). Untuk TTD & GPS Asprak gunakan menu Presensi & Validasi.", "New session created (Token: {$token})."));
        }
        redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=sessions');
    }

    if ($action === 'delete_session') {
        $sesId = (int)($_POST['session_id'] ?? 0);
        if ($sesId > 0) {
            $pdo->prepare('DELETE FROM sessions WHERE id = ? AND class_id = ?')->execute([$sesId, $selectedClassId]);
            set_flash('info', l('Pertemuan berhasil dihapus.', 'Session deleted.'));
        }
        redirect('asprak/classroom.php?class_id=' . $selectedClassId . '&tab=sessions');
    }
}

$modules = [];
$sessions = [];
$assignments = [];
$editAssignment = null;
$editModule = null;
$editSession = null;

if ($selectedClass) {
    $stMod = $pdo->prepare('SELECT * FROM modules WHERE class_id = ? ORDER BY meeting_no ASC, id ASC');
    $stMod->execute([$selectedClassId]);
    $modules = $stMod->fetchAll();

    $stSes = $pdo->prepare(
        'SELECT s.*, m.meeting_no, m.title AS module_title,
                (SELECT COUNT(*) FROM attendances a WHERE a.session_id = s.id AND a.status = "hadir" AND a.validation_status = "approved") AS valid_hadir
         FROM sessions s
         LEFT JOIN modules m ON m.id = s.module_id
         WHERE s.class_id = ?
         ORDER BY s.session_date ASC, s.id ASC'
    );
    $stSes->execute([$selectedClassId]);
    $sessions = $stSes->fetchAll();

    $stAsg = $pdo->prepare(
        'SELECT a.*, m.meeting_no, m.title AS module_title, s.session_date,
                (SELECT COUNT(*) FROM assignment_submissions sub WHERE sub.assignment_id = a.id) AS total_submitted,
                (SELECT COUNT(*) FROM assignment_submissions sub WHERE sub.assignment_id = a.id AND sub.status = "graded") AS total_graded,
                (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = a.class_id) AS total_students
         FROM assignments a
         LEFT JOIN modules m ON m.id = a.module_id
         LEFT JOIN sessions s ON s.id = a.session_id
         WHERE a.class_id = ?
         ORDER BY a.id DESC'
    );
    $stAsg->execute([$selectedClassId]);
    $assignments = $stAsg->fetchAll();

    if (!empty($_GET['edit_asg'])) {
        foreach ($assignments as $a) {
            if ((int)$a['id'] === (int)$_GET['edit_asg']) {
                $editAssignment = $a;
                $activeTab = 'assignments';
                break;
            }
        }
    }
    if (!empty($_GET['edit_mod'])) {
        foreach ($modules as $m) {
            if ((int)$m['id'] === (int)$_GET['edit_mod']) {
                $editModule = $m;
                $activeTab = 'modules';
                break;
            }
        }
    }
    if (!empty($_GET['edit_ses'])) {
        foreach ($sessions as $s) {
            if ((int)$s['id'] === (int)$_GET['edit_ses']) {
                $editSession = $s;
                $activeTab = 'sessions';
                break;
            }
        }
    }
}

render_header(
    l('Kelola Tugas & Modul', 'Manage Tasks & Modules'),
    $user,
    'asprak/classroom.php',
    l('Kelola pertemuan, modul materi, dan soal tugas kelas.', 'Manage sessions, lab modules, and assignments.')
);
?>

<div class="card">
    <div class="card-body flex items-center justify-between flex-wrap gap-3">
        <form method="GET" class="flex items-center gap-3 flex-wrap">
            <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
            <label style="margin:0;"><?= e(t('select_class')) ?>:</label>
            <select name="class_id" onchange="this.form.submit()" style="max-width:420px;">
                <?php foreach ($classes as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $selectedClassId ? 'selected' : '' ?>>
                        [<?= e($cl['semester_name']) ?>] <?= e($cl['course_code']) ?> — <?= e($cl['class_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <?php if ($selectedClass): ?>
            <div class="mode-tabs" style="margin-bottom:0;">
                <a href="?class_id=<?= $selectedClassId ?>&tab=assignments" class="mode-tab-btn <?= $activeTab === 'assignments' ? 'active' : '' ?>">
                    <?= e(l('Tugas / Soal', 'Assignments')) ?> (<?= count($assignments) ?>)
                </a>
                <a href="?class_id=<?= $selectedClassId ?>&tab=modules" class="mode-tab-btn <?= $activeTab === 'modules' ? 'active' : '' ?>">
                    <?= e(l('Modul Materi', 'Modules')) ?> (<?= count($modules) ?>)
                </a>
                <a href="?class_id=<?= $selectedClassId ?>&tab=sessions" class="mode-tab-btn <?= $activeTab === 'sessions' ? 'active' : '' ?>">
                    <?= e(l('Pertemuan', 'Sessions')) ?> (<?= count($sessions) ?>)
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!$selectedClass): ?>
    <div class="card"><div class="empty-state"><?= e(l('Belum ada kelas yang Anda ampu pada semester terpilih.', 'No assigned classes found for the selected semester.')) ?></div></div>
<?php else: ?>

    <?php if ($activeTab === 'assignments'): ?>
    <!-- ==================== TAB 1: TUGAS / SOAL ==================== -->
    <div class="grid-2">
        <div class="card" style="<?= $editAssignment ? 'border-color:var(--accent);' : '' ?>">
            <div class="card-header" style="<?= $editAssignment ? 'background:var(--accent-soft);' : '' ?>">
                <div>
                    <h3><?= $editAssignment ? e(l('Edit Soal Tugas', 'Edit Assignment')) : e(l('+ Buat Tugas / Soal Baru', '+ Create New Assignment')) ?></h3>
                    <p><?= e(l('Tambahkan instruksi soal, lampiran file/link, tenggat waktu, dan jenis pengumpulan yang diizinkan.', 'Add instructions, file/link attachments, deadline, and allowed submission modes.')) ?></p>
                </div>
                <?php if ($editAssignment): ?>
                    <a href="?class_id=<?= $selectedClassId ?>&tab=assignments" class="btn btn-outline btn-sm"><?= e(t('cancel')) ?></a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_assignment">
                    <input type="hidden" name="assignment_id" value="<?= (int)($editAssignment['id'] ?? 0) ?>">

                    <div class="form-group">
                        <label><?= e(l('Judul Tugas', 'Assignment Title')) ?></label>
                        <input type="text" name="title" value="<?= e($editAssignment['title'] ?? '') ?>" placeholder="<?= e(l('mis. Tugas 3: REST API & Autentikasi PHP', 'e.g. Task 3: PHP REST API & Auth')) ?>" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label><?= e(l('Tautkan ke Pertemuan (Opsional)', 'Link to Session (Optional)')) ?></label>
                            <select name="session_id">
                                <option value="0">-- <?= e(l('Umum / Tanpa Pertemuan', 'General / No Session')) ?> --</option>
                                <?php foreach ($sessions as $idx => $s): ?>
                                    <option value="<?= (int)$s['id'] ?>" <?= (int)($editAssignment['session_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>
                                        P<?= $idx + 1 ?> — <?= e($s['session_date']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label><?= e(l('Tautkan ke Modul (Opsional)', 'Link to Module (Optional)')) ?></label>
                            <select name="module_id">
                                <option value="0">-- <?= e(l('Tanpa Modul', 'No Module')) ?> --</option>
                                <?php foreach ($modules as $m): ?>
                                    <option value="<?= (int)$m['id'] ?>" <?= (int)($editAssignment['module_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>>
                                        P<?= (int)$m['meeting_no'] ?>: <?= e($m['title']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label><?= e(l('Deskripsi & Instruksi Lengkap Soal', 'Full Description & Instructions')) ?></label>
                        <textarea name="description" style="min-height:110px;" placeholder="<?= e(l('Tuliskan petunjuk pengerjaan, kriteria penilaian, dan format pengumpulan...', 'Write task guidelines, grading rubric, and expected deliverables...')) ?>"><?= e($editAssignment['description'] ?? '') ?></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label><?= e(l('Batas Waktu (Deadline)', 'Deadline')) ?></label>
                            <?php $dlVal = !empty($editAssignment['deadline']) ? str_replace(' ', 'T', substr((string)$editAssignment['deadline'], 0, 16)) : ''; ?>
                            <input type="datetime-local" name="deadline" value="<?= e($dlVal) ?>">
                        </div>
                        <div class="form-group">
                            <label><?= e(l('Jenis Pengumpulan Diizinkan', 'Allowed Submission Type')) ?></label>
                            <?php $curType = (string)($editAssignment['allowed_submission_type'] ?? 'both'); ?>
                            <select name="allowed_submission_type">
                                <option value="both" <?= $curType === 'both' ? 'selected' : '' ?>><?= e(l('Fleksibel (GitHub Repo / Upload File / Keduanya)', 'Flexible (GitHub Repo / File Upload / Both)')) ?></option>
                                <option value="github" <?= $curType === 'github' ? 'selected' : '' ?>><?= e(l('Hanya Link Repository GitHub', 'GitHub Repository Link Only')) ?></option>
                                <option value="file" <?= $curType === 'file' ? 'selected' : '' ?>><?= e(l('Hanya Upload File (PDF/DOCX/ZIP)', 'File Upload Only (PDF/DOCX/ZIP)')) ?></option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label><?= e(l('Lampiran File Soal (Opsional, max 10MB)', 'Attachment File (Optional, max 10MB)')) ?></label>
                            <input type="file" name="attachment_file">
                            <?php if (!empty($editAssignment['attachment_name'])): ?>
                                <div class="field-hint">Saat ini: <strong><?= e($editAssignment['attachment_name']) ?></strong></div>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label><?= e(l('Link Soal / Referensi Eksternal (Opsional)', 'External Link / Starter Repo (Optional)')) ?></label>
                            <input type="text" name="attachment_link" value="<?= e($editAssignment['attachment_link'] ?? '') ?>" placeholder="https://github.com/... atau https://docs...">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="flex items-center gap-2" style="cursor:pointer;">
                            <input type="checkbox" name="allow_late_submission" value="1" <?= (int)($editAssignment['allow_late_submission'] ?? 1) === 1 ? 'checked' : '' ?> style="width:auto;">
                            <span><?= e(l('Izinkan pengumpulan setelah deadline (otomatis ditandai Terlambat)', 'Allow late submissions (automatically marked Late)')) ?></span>
                        </label>
                    </div>

                    <div class="form-group">
                        <label class="flex items-center gap-2" style="cursor:pointer;">
                            <input type="checkbox" name="is_locked" value="1" <?= (int)($editAssignment['is_locked'] ?? 0) === 1 || ($editAssignment['status'] ?? 'open') === 'closed' ? 'checked' : '' ?> style="width:auto;"
                                   data-confirm-check="<?= e(l('Yakin ingin mengunci tugas ini? Praktikan tidak akan dapat mengirim atau mengubah pengumpulan tugas.', 'Are you sure you want to lock this assignment? Students will not be able to submit or update their work.')) ?>"
                                   data-confirm-title="<?= e(l('Kunci Pengumpulan Tugas?', 'Lock Assignment?')) ?>"
                                   data-confirm-ok="<?= e(l('Ya, Kunci Tugas', 'Yes, Lock')) ?>"
                                   data-confirm-tone="warning">
                            <span><?= e(l('Kunci pengumpulan tugas (opsional — jika dicentang, Praktikan tidak dapat mengirim tugas)', 'Lock assignment submissions (optional — blocks student submissions when checked)')) ?></span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary"><?= $editAssignment ? e(t('save')) : e(l('+ Publikasikan Tugas', '+ Publish Assignment')) ?></button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h3><?= e(l('Daftar Tugas Kelas', 'Class Assignments')) ?> (<?= count($assignments) ?>)</h3>
                    <p><?= e(l('Kelola soal tugas dan pantau progres pengumpulan praktikan.', 'Manage assignment prompts and monitor student turn-in progress.')) ?></p>
                </div>
            </div>
            <div class="card-body" style="display:grid;gap:12px;">
                <?php foreach ($assignments as $asg): ?>
                    <?php
                        $typeLabel = match ($asg['allowed_submission_type']) {
                            'github' => l('GitHub Repo', 'GitHub Repo'),
                            'file'   => l('Upload File', 'File Upload'),
                            default  => l('GitHub / File / Keduanya', 'GitHub / File / Both'),
                        };
                    ?>
                    <div class="classroom-item-card">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <?php if (!empty($asg['meeting_no'])): ?>
                                        <span class="badge badge-neutral">P<?= (int)$asg['meeting_no'] ?></span>
                                    <?php endif; ?>
                                    <span class="badge badge-info"><?= e($typeLabel) ?></span>
                                    <?php if ((int)($asg['is_locked'] ?? 0) === 1 || ($asg['status'] ?? 'open') === 'closed'): ?>
                                        <span class="badge badge-danger"><?= e(l('Terkunci', 'Locked')) ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-success"><?= e(l('Terbuka', 'Open')) ?></span>
                                    <?php endif; ?>
                                </div>
                                <h4 style="font-size:15px;font-weight:700;margin-top:6px;"><?= e($asg['title']) ?></h4>
                            </div>
                            <div class="text-xs text-muted" style="text-align:right;">
                                <div>Deadline: <strong class="mono"><?= e($asg['deadline'] ?: '-') ?></strong></div>
                                <div class="mt-1">
                                    <span class="badge badge-success"><?= (int)$asg['total_submitted'] ?>/<?= (int)$asg['total_students'] ?> <?= e(l('Terkumpul', 'Turned In')) ?></span>
                                    <span class="badge badge-neutral"><?= (int)$asg['total_graded'] ?> <?= e(l('Dinilai', 'Graded')) ?></span>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($asg['description'])): ?>
                            <p class="text-sm text-muted mt-2"><?= e(mb_strimwidth((string)$asg['description'], 0, 160, '...')) ?></p>
                        <?php endif; ?>

                        <div class="flex items-center justify-between gap-2 flex-wrap mt-3" style="padding-top:10px;border-top:1px solid var(--border);">
                            <div class="flex gap-2 flex-wrap">
                                <?php if (!empty($asg['attachment_path'])): ?>
                                    <?php
                                        $afPrev = app_url('api/preview_file.php?type=assignment_file&id=' . (int)$asg['id']);
                                        $afDown = app_url('api/preview_file.php?type=assignment_file&id=' . (int)$asg['id'] . '&download=1');
                                        $afLabel = $asg['attachment_name'] ?: 'Lampiran';
                                    ?>
                                    <a href="<?= e($afPrev) ?>" class="btn btn-outline btn-sm"
                                       data-preview-url="<?= e($afPrev) ?>"
                                       data-preview-name="<?= e($afLabel) ?>"
                                       data-download-url="<?= e($afDown) ?>">&#128065; <?= e($afLabel) ?></a>
                                <?php endif; ?>
                                <?php if (!empty($asg['attachment_link'])): ?>
                                    <a href="<?= e($asg['attachment_link']) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Link Soal</a>
                                <?php endif; ?>
                            </div>
                            <div class="flex gap-2 flex-wrap">
                                <a href="<?= e(app_url('asprak/grading.php?class_id=' . $selectedClassId . '&assignment_id=' . (int)$asg['id'])) ?>" class="btn btn-accent btn-sm"><?= e(l('Koreksi Tugas', 'Grade')) ?></a>
                                <a href="?class_id=<?= $selectedClassId ?>&tab=assignments&edit_asg=<?= (int)$asg['id'] ?>" class="btn btn-outline btn-sm"><?= e(t('edit')) ?></a>
                                <form method="POST"
                                      data-confirm="<?= e(l('Hapus tugas ini beserta seluruh data pengumpulannya? Tindakan ini tidak dapat dibatalkan.', 'Delete this assignment and all its submissions? This action cannot be undone.')) ?>"
                                      data-confirm-title="<?= e(l('Hapus Tugas', 'Delete Assignment')) ?>"
                                      data-confirm-ok="<?= e(l('Ya, Hapus', 'Yes, Delete')) ?>"
                                      data-confirm-tone="danger">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_assignment">
                                    <input type="hidden" name="assignment_id" value="<?= (int)$asg['id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger);"><?= e(t('delete')) ?></button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$assignments): ?>
                    <div class="empty-state"><?= e(l('Belum ada tugas untuk kelas ini. Buat tugas pertama pada formulir di samping.', 'No assignments yet for this class.')) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php elseif ($activeTab === 'modules'): ?>
    <!-- ==================== TAB 2: MODUL MATERI ==================== -->
    <div class="grid-2">
        <div class="card" style="<?= $editModule ? 'border-color:var(--accent);' : '' ?>">
            <div class="card-header" style="<?= $editModule ? 'background:var(--accent-soft);' : '' ?>">
                <div>
                    <h3><?= $editModule ? e(l('Edit Modul Praktikum', 'Edit Lab Module')) : e(l('+ Tambah Modul Baru', '+ Add New Module')) ?></h3>
                    <p><?= e(l('Unggah file materi panduan dan tautkan Repo Starter GitHub untuk praktikan.', 'Upload lab guide files and link a GitHub Starter Repository for students.')) ?></p>
                </div>
                <?php if ($editModule): ?>
                    <a href="?class_id=<?= $selectedClassId ?>&tab=modules" class="btn btn-outline btn-sm"><?= e(t('cancel')) ?></a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_module">
                    <input type="hidden" name="module_id" value="<?= (int)($editModule['id'] ?? 0) ?>">
                    <div class="form-row">
                        <div class="form-group">
                            <label><?= e(l('Pertemuan Ke-', 'Meeting #')) ?></label>
                            <input type="number" name="meeting_no" min="1" max="16" value="<?= (int)($editModule['meeting_no'] ?? (count($modules) + 1)) ?>" required>
                        </div>
                        <div class="form-group">
                            <label><?= e(l('Deadline Laporan (Opsional)', 'Report Deadline (Optional)')) ?></label>
                            <?php $mDl = !empty($editModule['deadline']) ? str_replace(' ', 'T', substr((string)$editModule['deadline'], 0, 16)) : ''; ?>
                            <input type="datetime-local" name="deadline" value="<?= e($mDl) ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label><?= e(l('Judul Modul', 'Module Title')) ?></label>
                        <input type="text" name="title" value="<?= e($editModule['title'] ?? '') ?>" placeholder="mis. Modul 3: CRUD PHP & SQLite" required>
                    </div>
                    <div class="form-group">
                        <label><?= e(l('Link Repo Starter GitHub (Opsional)', 'GitHub Starter Repo URL (Optional)')) ?></label>
                        <input type="text" name="starter_repo_url" value="<?= e($editModule['starter_repo_url'] ?? '') ?>" placeholder="https://github.com/org/starter-modul">
                    </div>
                    <div class="form-group">
                        <label><?= e(l('Deskripsi / Ringkasan Materi', 'Description / Summary')) ?></label>
                        <textarea name="description"><?= e($editModule['description'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label><?= e(l('File Materi Modul (Opsional, max 10MB)', 'Module Material File (Optional, max 10MB)')) ?></label>
                        <input type="file" name="module_file">
                        <?php if (!empty($editModule['original_filename'])): ?>
                            <div class="field-hint">File saat ini: <strong><?= e($editModule['original_filename']) ?></strong></div>
                        <?php endif; ?>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $editModule ? e(t('save')) : e(l('+ Publikasikan Modul', '+ Publish Module')) ?></button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h3><?= e(l('Daftar Modul Materi', 'Lab Modules')) ?> (<?= count($modules) ?>)</h3>
                    <p><?= e(l('Modul otomatis muncul di halaman Praktikan dan Monitoring Dosen.', 'Modules automatically appear for Students and Lecturer Monitoring.')) ?></p>
                </div>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>P</th>
                            <th><?= e(l('Modul & Starter Repo', 'Module & Starter Repo')) ?></th>
                            <th><?= e(t('actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($modules as $m): ?>
                            <tr>
                                <td><span class="badge badge-neutral">P<?= (int)$m['meeting_no'] ?></span></td>
                                <td>
                                    <div class="font-bold"><?= e($m['title']) ?></div>
                                    <div class="text-xs text-muted"><?= e($m['description']) ?></div>
                                    <div class="flex gap-2 flex-wrap mt-2">
                                        <?php if (!empty($m['file_path'])): ?>
                                            <?php
                                                $mdPrev = app_url('api/preview_file.php?type=module&id=' . (int)$m['id']);
                                                $mdDown = app_url('api/preview_file.php?type=module&id=' . (int)$m['id'] . '&download=1');
                                                $mdLabel = $m['original_filename'] ?: 'Materi';
                                            ?>
                                            <a href="<?= e($mdPrev) ?>" class="btn btn-outline btn-sm"
                                               data-preview-url="<?= e($mdPrev) ?>"
                                               data-preview-name="<?= e($mdLabel) ?>"
                                               data-download-url="<?= e($mdDown) ?>">&#128065; Materi</a>
                                        <?php endif; ?>
                                        <?php if (!empty($m['starter_repo_url'])): ?>
                                            <a href="<?= e($m['starter_repo_url']) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm"><?= render_svg_icon('github') ?> Starter</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="flex gap-2">
                                        <a href="?class_id=<?= $selectedClassId ?>&tab=modules&edit_mod=<?= (int)$m['id'] ?>" class="btn btn-outline btn-sm"><?= e(t('edit')) ?></a>
                                        <form method="POST"
                                              data-confirm="<?= e(l('Hapus modul praktikum ini?', 'Delete this lab module?')) ?>"
                                              data-confirm-title="<?= e(l('Hapus Modul', 'Delete Module')) ?>"
                                              data-confirm-ok="<?= e(l('Ya, Hapus', 'Yes, Delete')) ?>"
                                              data-confirm-tone="danger">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_module">
                                            <input type="hidden" name="module_id" value="<?= (int)$m['id'] ?>">
                                            <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger);"><?= e(t('delete')) ?></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$modules): ?>
                            <tr><td colspan="3" class="empty-state"><?= e(l('Belum ada modul.', 'No modules yet.')) ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php else: ?>
    <!-- ==================== TAB 3: PERTEMUAN / SESI ==================== -->
    <div class="grid-2">
        <div class="card" style="<?= $editSession ? 'border-color:var(--accent);' : '' ?>">
            <div class="card-header" style="<?= $editSession ? 'background:var(--accent-soft);' : '' ?>">
                <div>
                    <h3><?= $editSession ? e(l('Edit Pertemuan', 'Edit Session')) : e(l('+ Tambah Pertemuan Baru', '+ Create New Session')) ?></h3>
                    <p><?= e(l('Buat jadwal pertemuan baru atau kelola sesi absensi TTD & GPS di halaman Presensi.', 'Create or edit a lab session; use Attendance & Validation for GPS/Signature check-in.')) ?></p>
                </div>
                <?php if ($editSession): ?>
                    <a href="?class_id=<?= $selectedClassId ?>&tab=sessions" class="btn btn-outline btn-sm"><?= e(t('cancel')) ?></a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_session">
                    <input type="hidden" name="session_id" value="<?= (int)($editSession['id'] ?? 0) ?>">
                    <div class="form-row">
                        <div class="form-group">
                            <label><?= e(l('Tanggal Pertemuan', 'Session Date')) ?></label>
                            <input type="date" name="session_date" value="<?= e($editSession['session_date'] ?? date('Y-m-d')) ?>" required>
                        </div>
                        <div class="form-group">
                            <label><?= e(l('Modul Terkait', 'Related Module')) ?></label>
                            <select name="module_id">
                                <option value="0">-- <?= e(l('Sesi Umum', 'General Session')) ?> --</option>
                                <?php foreach ($modules as $m): ?>
                                    <option value="<?= (int)$m['id'] ?>" <?= (int)($editSession['module_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>>
                                        P<?= (int)$m['meeting_no'] ?>: <?= e($m['title']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label><?= e(l('Agenda / Ringkasan Berita Acara (BAP)', 'Session Agenda / Log Summary')) ?></label>
                        <textarea name="bap_summary"><?= e($editSession['bap_summary'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label class="flex items-center gap-2" style="cursor:pointer;">
                            <input type="checkbox" name="is_open" value="1" <?= (int)($editSession['is_open'] ?? 1) === 1 ? 'checked' : '' ?> style="width:auto;">
                            <span><?= e(l('Buka Token Presensi untuk Praktikan', 'Open Attendance Token for Students')) ?></span>
                        </label>
                    </div>
                    <div class="flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-primary"><?= $editSession ? e(t('save')) : e(l('+ Buat Pertemuan', '+ Create Session')) ?></button>
                        <a href="<?= e(app_url('asprak/sessions.php?class_id=' . $selectedClassId)) ?>" class="btn btn-outline"><?= e(l('Buka Presensi TTD & GPS', 'Open Signature & GPS Check-in')) ?></a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h3><?= e(l('Daftar Pertemuan Kelas', 'Class Sessions')) ?> (<?= count($sessions) ?>)</h3>
                    <p><?= e(l('Kelola daftar pertemuan, token, atau hapus pertemuan yang salah dibuat.', 'Manage sessions, tokens, or delete mistaken sessions.')) ?></p>
                </div>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th><?= e(l('Pertemuan', 'Session')) ?></th>
                            <th>Token</th>
                            <th><?= e(t('actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sessions as $idx => $s): ?>
                            <tr>
                                <td>
                                    <div class="font-bold">P<?= $idx + 1 ?> — <?= e($s['session_date']) ?></div>
                                    <div class="text-xs text-muted"><?= e($s['module_title'] ?: l('Sesi Umum', 'General Session')) ?> &bull; <?= (int)$s['valid_hadir'] ?> hadir sah</div>
                                </td>
                                <td>
                                    <span class="token-box"><?= e($s['token']) ?></span>
                                    <div class="mt-1"><?= (int)$s['is_open'] === 1 ? '<span class="badge badge-success">' . e(t('session_open')) . '</span>' : '<span class="badge badge-neutral">' . e(t('session_closed')) . '</span>' ?></div>
                                </td>
                                <td>
                                    <div class="flex gap-2 flex-wrap">
                                        <a href="<?= e(app_url('asprak/sessions.php?class_id=' . $selectedClassId . '&session_id=' . (int)$s['id'])) ?>" class="btn btn-accent btn-sm">Absensi</a>
                                        <a href="?class_id=<?= $selectedClassId ?>&tab=sessions&edit_ses=<?= (int)$s['id'] ?>" class="btn btn-outline btn-sm"><?= e(t('edit')) ?></a>
                                        <form method="POST"
                                              data-confirm="<?= e(l('Hapus pertemuan ini beserta seluruh data absensinya?', 'Delete this session and its attendance records?')) ?>"
                                              data-confirm-title="<?= e(l('Hapus Pertemuan', 'Delete Session')) ?>"
                                              data-confirm-ok="<?= e(l('Ya, Hapus', 'Yes, Delete')) ?>"
                                              data-confirm-tone="danger">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_session">
                                            <input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>">
                                            <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger);"><?= e(t('delete')) ?></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$sessions): ?>
                            <tr><td colspan="3" class="empty-state"><?= e(l('Belum ada pertemuan.', 'No sessions yet.')) ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

<?php endif; ?>

<?php render_footer(); ?>
