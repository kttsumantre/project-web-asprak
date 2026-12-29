<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('dosen');
$pdo = get_db();
$dosenId = (int)$user['id'];
$selectedSem = get_selected_semester_id($pdo);

$clsSql = 'SELECT cl.*, co.code AS course_code, co.name AS course_name, s.name AS semester_name
           FROM classes cl
           INNER JOIN courses co ON co.id = cl.course_id
           INNER JOIN semesters s ON s.id = co.semester_id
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

    if ($action === 'update_weights') {
        $wPre = (int)($_POST['weight_pretest'] ?? 0);
        $wPrak = (int)($_POST['weight_practice'] ?? 0);
        $wLap = (int)($_POST['weight_report'] ?? 0);
        $wResp = (int)($_POST['weight_responsi'] ?? 0);

        if ($wPre < 0 || $wPrak < 0 || $wLap < 0 || $wResp < 0 || ($wPre + $wPrak + $wLap + $wResp) !== 100) {
            set_flash('error', 'Total bobot penilaian harus tepat 100% dan tidak boleh bernilai negatif.');
        } else {
            $stmt = $pdo->prepare('UPDATE classes SET weight_pretest = ?, weight_practice = ?, weight_report = ?, weight_responsi = ? WHERE id = ? AND dosen_id = ?');
            $stmt->execute([$wPre, $wPrak, $wLap, $wResp, $selectedClassId, $dosenId]);
            recalculate_class_grades($pdo, $selectedClassId);
            set_flash('success', 'Bobot penilaian diperbarui dan seluruh nilai akhir kelas telah dihitung ulang.');
        }
        redirect('dosen/modules.php?class_id=' . $selectedClassId);
    }

    if ($action === 'create_module') {
        $meetingNo = max(1, (int)($_POST['meeting_no'] ?? 1));
        $title = trim((string)($_POST['title'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $deadline = trim((string)($_POST['deadline'] ?? ''));
        $starterRepoInput = trim((string)($_POST['starter_repo_url'] ?? ''));

        if ($title === '') {
            set_flash('error', 'Judul modul praktikum wajib diisi.');
            redirect('dosen/modules.php?class_id=' . $selectedClassId);
        }

        $starterRepoUrl = null;
        if ($starterRepoInput !== '') {
            $parsed = parse_github_repo_url($starterRepoInput);
            if (!$parsed) {
                set_flash('error', 'Format Link Repo Starter GitHub tidak valid. Contoh: https://github.com/org/starter-modul');
                redirect('dosen/modules.php?class_id=' . $selectedClassId);
            }
            $starterRepoUrl = $parsed['url'];
        }

        $filePath = null;
        $origName = null;
        if (!empty($_FILES['module_file']['name'])) {
            $upload = handle_file_upload($_FILES['module_file'], 'modules');
            if (!$upload['ok']) {
                set_flash('error', $upload['error']);
                redirect('dosen/modules.php?class_id=' . $selectedClassId);
            }
            $filePath = $upload['relative_path'];
            $origName = $upload['original_name'];
        }

        $stmt = $pdo->prepare('INSERT INTO modules (class_id, meeting_no, title, description, file_path, original_filename, starter_repo_url, deadline, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$selectedClassId, $meetingNo, $title, $desc, $filePath, $origName, $starterRepoUrl, $deadline !== '' ? str_replace('T', ' ', $deadline) : null, $dosenId]);
        set_flash('success', 'Modul praktikum baru berhasil dipublikasikan.');
        redirect('dosen/modules.php?class_id=' . $selectedClassId);
    }

    if ($action === 'update_starter_repo') {
        $moduleId = (int)($_POST['module_id'] ?? 0);
        $starterRepoInput = trim((string)($_POST['starter_repo_url'] ?? ''));
        $starterRepoUrl = null;
        if ($starterRepoInput !== '') {
            $parsed = parse_github_repo_url($starterRepoInput);
            if (!$parsed) {
                set_flash('error', 'Format URL Repo GitHub tidak valid.');
                redirect('dosen/modules.php?class_id=' . $selectedClassId);
            }
            $starterRepoUrl = $parsed['url'];
        }
        $pdo->prepare('UPDATE modules SET starter_repo_url = ? WHERE id = ? AND class_id = ?')
            ->execute([$starterRepoUrl, $moduleId, $selectedClassId]);
        set_flash('success', 'Link Repo Starter GitHub modul berhasil diperbarui.');
        redirect('dosen/modules.php?class_id=' . $selectedClassId);
    }
}

$modules = [];
if ($selectedClass) {
    $stmtMod = $pdo->prepare(
        'SELECT m.*,
                (SELECT COUNT(*) FROM submissions s WHERE s.module_id = m.id) AS total_submitted,
                (SELECT COUNT(*) FROM submissions s WHERE s.module_id = m.id AND s.status = "graded") AS total_graded
         FROM modules m WHERE m.class_id = ? ORDER BY m.meeting_no ASC, m.id ASC'
    );
    $stmtMod->execute([$selectedClassId]);
    $modules = $stmtMod->fetchAll();
}

render_header(
    t('nav_dosen_modules'),
    $user,
    'dosen/modules.php',
    t('d_mod_sub')
);
?>

<div class="card">
    <div class="card-body">
        <form method="GET" class="flex items-center gap-3 flex-wrap">
            <label style="margin:0;"><?= e(t('select_class')) ?>:</label>
            <select name="class_id" onchange="this.form.submit()" style="max-width:440px;">
                <?php foreach ($classes as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $selectedClassId ? 'selected' : '' ?>>
                        [<?= e($cl['semester_name']) ?>] <?= e($cl['course_code']) ?> — <?= e($cl['class_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</div>

<?php if ($selectedClass): ?>
<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('d_mod_weights_title')) ?></h3>
                <p><?= e(t('d_mod_weights_sub')) ?></p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_weights">
                <div class="form-row">
                    <div class="form-group">
                        <label><?= e(t('grades_col_pretest')) ?> (%)</label>
                        <input type="number" name="weight_pretest" min="0" max="100" value="<?= (int)$selectedClass['weight_pretest'] ?>" required>
                    </div>
                    <div class="form-group">
                        <label><?= e(t('grades_col_practice')) ?> (%)</label>
                        <input type="number" name="weight_practice" min="0" max="100" value="<?= (int)$selectedClass['weight_practice'] ?>" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label><?= e(t('grades_col_report')) ?> (%)</label>
                        <input type="number" name="weight_report" min="0" max="100" value="<?= (int)$selectedClass['weight_report'] ?>" required>
                    </div>
                    <div class="form-group">
                        <label><?= e(l('Responsi / UAP (%)', 'Practical Exam (%)')) ?></label>
                        <input type="number" name="weight_responsi" min="0" max="100" value="<?= (int)$selectedClass['weight_responsi'] ?>" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><?= e(t('d_mod_save_weights')) ?></button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('d_mod_add_title')) ?></h3>
                <p><?= e(t('d_mod_add_sub')) ?></p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_module">
                <div class="form-row">
                    <div class="form-group">
                        <label><?= e(l('Pertemuan Ke-', 'Meeting #')) ?></label>
                        <input type="number" name="meeting_no" min="1" max="16" value="<?= count($modules) + 1 ?>" required>
                    </div>
                    <div class="form-group">
                        <label><?= e(l('Batas Waktu Pengumpulan', 'Submission Deadline')) ?></label>
                        <input type="datetime-local" name="deadline">
                    </div>
                </div>
                <div class="form-group">
                    <label><?= e(l('Judul Modul', 'Module Title')) ?></label>
                    <input type="text" name="title" placeholder="e.g. Module 3: PDO & CRUD" required>
                </div>
                <div class="form-group">
                    <label><?= e(l('Link Repo Starter / Modul GitHub', 'GitHub Starter / Module Repo URL')) ?> (<?= e(t('optional')) ?>)</label>
                    <input type="text" name="starter_repo_url" placeholder="https://github.com/org/starter-module-3">
                </div>
                <div class="form-group">
                    <label><?= e(l('Deskripsi / Instruksi Tugas', 'Description / Task Instructions')) ?></label>
                    <textarea name="description" placeholder="<?= e(l('Jelaskan capaian praktikum dan instruksi pengumpulan tugas...', 'Describe lab goals and submission guidelines...')) ?>"></textarea>
                </div>
                <div class="form-group">
                    <label><?= e(l('File Materi Modul', 'Module Material File')) ?> (<?= e(t('optional')) ?>, max 10 MB)</label>
                    <input type="file" name="module_file">
                </div>
                <button type="submit" class="btn btn-primary"><?= e(t('d_mod_publish')) ?></button>
            </form>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Daftar Modul', 'Module List')) ?> — <?= e($selectedClass['course_code']) ?> (<?= e($selectedClass['class_name']) ?>)</h3>
            <p><?= e(l('Anda dapat memperbarui tautan Repo Starter GitHub kapan saja langsung dari tabel.', 'You can update the GitHub Starter Repo URL anytime directly from the table.')) ?></p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th><?= e(t('grades_col_module')) ?></th>
                    <th><?= e(l('Materi & Repo Starter GitHub', 'Material & GitHub Starter Repo')) ?></th>
                    <th>Deadline</th>
                    <th><?= e(l('Progres', 'Progress')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($modules as $m): ?>
                    <tr>
                        <td><span class="badge badge-neutral">P<?= (int)$m['meeting_no'] ?></span></td>
                        <td>
                            <div class="font-bold"><?= e($m['title']) ?></div>
                            <div class="text-xs text-muted"><?= e($m['description']) ?></div>
                        </td>
                        <td>
                            <div class="flex gap-2 flex-wrap mb-2">
                                <?php if (!empty($m['file_path'])): ?>
                                    <a class="btn btn-outline btn-sm" href="<?= e(app_url('download.php?type=module&id=' . (int)$m['id'])) ?>">Unduh Materi</a>
                                <?php endif; ?>
                                <?php if (!empty($m['starter_repo_url'])): ?>
                                    <a class="btn btn-outline btn-sm" href="<?= e($m['starter_repo_url']) ?>" target="_blank" rel="noopener">
                                        <?= render_svg_icon('github') ?> Repo Starter
                                    </a>
                                <?php endif; ?>
                            </div>
                            <form method="POST" class="flex items-center gap-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_starter_repo">
                                <input type="hidden" name="module_id" value="<?= (int)$m['id'] ?>">
                                <input type="text" name="starter_repo_url" value="<?= e($m['starter_repo_url'] ?? '') ?>" placeholder="https://github.com/..." style="width:190px;padding:4px 8px;font-size:11.5px;">
                                <button type="submit" class="btn btn-outline btn-sm"><?= e(t('save')) ?></button>
                            </form>
                        </td>
                        <td class="text-xs mono"><?= e($m['deadline'] ?: '-') ?></td>
                        <td>
                            <span class="badge badge-info"><?= (int)$m['total_submitted'] ?> Terkumpul</span>
                            <span class="badge badge-success"><?= (int)$m['total_graded'] ?> Dinilai</span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$modules): ?>
                    <tr><td colspan="5" class="empty-state">Belum ada modul untuk kelas ini.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php else: ?>
    <div class="card"><div class="empty-state">Tidak ada kelas yang Anda ampu pada semester yang dipilih.</div></div>
<?php endif; ?>

<?php render_footer(); ?>
