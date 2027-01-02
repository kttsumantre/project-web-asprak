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
    $action = (string)($_POST['action'] ?? '');

    // Dosen hanya boleh mengatur Bobot Penilaian; TIDAK boleh menambah/mengedit/menghapus Pertemuan, Modul, atau Tugas
    if ($action === 'update_weights') {
        $wPre = (int)($_POST['weight_pretest'] ?? 0);
        $wPrak = (int)($_POST['weight_practice'] ?? 0);
        $wLap = (int)($_POST['weight_report'] ?? 0);
        $wResp = (int)($_POST['weight_responsi'] ?? 0);

        if ($wPre < 0 || $wPrak < 0 || $wLap < 0 || $wResp < 0 || ($wPre + $wPrak + $wLap + $wResp) !== 100) {
            set_flash('error', l('Total bobot penilaian harus tepat 100% dan tidak boleh bernilai negatif.', 'Total grading weights must equal 100% and cannot be negative.'));
        } else {
            $stmt = $pdo->prepare('UPDATE classes SET weight_pretest = ?, weight_practice = ?, weight_report = ?, weight_responsi = ? WHERE id = ? AND dosen_id = ?');
            $stmt->execute([$wPre, $wPrak, $wLap, $wResp, $selectedClassId, $dosenId]);
            recalculate_class_grades($pdo, $selectedClassId);
            set_flash('success', l('Bobot penilaian diperbarui dan seluruh nilai akhir kelas telah dihitung ulang.', 'Grading weights updated and class grades recalculated.'));
        }
    } else {
        http_response_code(403);
        set_flash('error', l('Akses Monitoring (Read-Only): Hanya Asprak yang berwenang membuat, mengubah, atau menghapus pertemuan, modul, dan tugas.', 'Monitoring Mode (Read-Only): Only Lab Assistants may create, edit, or delete sessions, modules, and assignments.'));
    }
    redirect('dosen/modules.php?class_id=' . $selectedClassId);
}

$modules = [];
$sessions = [];
$assignments = [];
$totalStudents = 0;

if ($selectedClass) {
    $stCnt = $pdo->prepare('SELECT COUNT(*) FROM enrollments WHERE class_id = ?');
    $stCnt->execute([$selectedClassId]);
    $totalStudents = (int)$stCnt->fetchColumn();

    $stmtMod = $pdo->prepare(
        'SELECT m.*, u.name AS creator_name
         FROM modules m
         LEFT JOIN users u ON u.id = m.created_by
         WHERE m.class_id = ?
         ORDER BY m.meeting_no ASC, m.id ASC'
    );
    $stmtMod->execute([$selectedClassId]);
    $modules = $stmtMod->fetchAll();

    $stmtSes = $pdo->prepare(
        'SELECT s.*, u.name AS asprak_name, m.title AS module_title,
                (SELECT COUNT(*) FROM attendances a WHERE a.session_id = s.id AND a.status = "hadir" AND a.validation_status = "approved") AS valid_hadir
         FROM sessions s
         INNER JOIN users u ON u.id = s.created_by
         LEFT JOIN modules m ON m.id = s.module_id
         WHERE s.class_id = ?
         ORDER BY s.session_date ASC, s.id ASC'
    );
    $stmtSes->execute([$selectedClassId]);
    $sessions = $stmtSes->fetchAll();

    $stmtAsg = $pdo->prepare(
        'SELECT a.*, u.name AS asprak_name, m.meeting_no, m.title AS module_title,
                (SELECT COUNT(*) FROM assignment_submissions sub WHERE sub.assignment_id = a.id) AS total_submitted,
                (SELECT COUNT(*) FROM assignment_submissions sub WHERE sub.assignment_id = a.id AND sub.status = "graded") AS total_graded,
                (SELECT AVG(sub.score) FROM assignment_submissions sub WHERE sub.assignment_id = a.id AND sub.score IS NOT NULL) AS avg_score
         FROM assignments a
         INNER JOIN users u ON u.id = a.created_by
         LEFT JOIN modules m ON m.id = a.module_id
         WHERE a.class_id = ?
         ORDER BY a.id DESC'
    );
    $stmtAsg->execute([$selectedClassId]);
    $assignments = $stmtAsg->fetchAll();
}

render_header(
    l('Monitoring Kelas & Tugas', 'Class & Assignment Monitoring'),
    $user,
    'dosen/modules.php',
    l('Pantau pertemuan, modul, tugas, dan progres praktikan (read-only).', 'Monitor sessions, modules, tasks, and progress (read-only).')
);
?>

<div class="alert alert-info">
    <span>
        <strong><?= render_svg_icon('lock') ?> <?= e(l('Mode Read-Only', 'Read-Only Mode')) ?>:</strong>
        <?= e(l('Pertemuan, modul, dan soal tugas dikelola oleh Asprak. Dosen memantau progres dan validasi nilai.', 'Sessions, modules, and tasks are managed by Assistants.')) ?>
    </span>
</div>

<div class="card">
    <div class="card-body flex items-center justify-between flex-wrap gap-3">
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
        <?php if ($selectedClass): ?>
            <a href="<?= e(app_url('dosen/validation.php?class_id=' . $selectedClassId)) ?>" class="btn btn-primary btn-sm"><?= e(t('nav_dosen_validation')) ?> &rarr;</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($selectedClass): ?>

<!-- Monitoring Daftar Tugas dari Asprak (Read-Only) -->
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Monitoring Daftar Tugas & Progres Pengumpulan', 'Assignments & Submission Progress Monitoring')) ?> (<?= count($assignments) ?>)</h3>
            <p><?= e(l('Seluruh soal tugas yang dibuat oleh Asprak beserta statistik pengumpulan dan rata-rata nilai praktikan.', 'All assignments posted by Lab Assistants along with submission counts and average scores.')) ?></p>
        </div>
        <span class="badge badge-neutral">Read-Only</span>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(l('Tugas & Instruksi', 'Assignment & Instructions')) ?></th>
                    <th><?= e(l('Lampiran / Metode', 'Attachment / Mode')) ?></th>
                    <th>Deadline</th>
                    <th><?= e(l('Progres Pengumpulan', 'Turn-in Progress')) ?></th>
                    <th><?= e(l('Rata-rata Skor', 'Avg Score')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($assignments as $a): ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($a['title']) ?></div>
                            <div class="text-xs text-muted">
                                <?= !empty($a['meeting_no']) ? 'P' . (int)$a['meeting_no'] . ' &bull; ' : '' ?>
                                Asprak: <?= e($a['asprak_name']) ?>
                            </div>
                            <?php if (!empty($a['description'])): ?>
                                <div class="text-xs text-muted mt-1"><?= e(mb_strimwidth((string)$a['description'], 0, 120, '...')) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-info"><?= e(strtoupper((string)$a['allowed_submission_type'])) ?></span>
                            <div class="flex gap-2 flex-wrap mt-1">
                                <?php if (!empty($a['attachment_path'])): ?>
                                    <?php
                                        $daPrev = app_url('api/preview_file.php?type=assignment_file&id=' . (int)$a['id']);
                                        $daDown = app_url('api/preview_file.php?type=assignment_file&id=' . (int)$a['id'] . '&download=1');
                                        $daLabel = $a['attachment_name'] ?: 'File Soal';
                                    ?>
                                    <a href="<?= e($daPrev) ?>" class="btn btn-outline btn-sm"
                                       data-preview-url="<?= e($daPrev) ?>"
                                       data-preview-name="<?= e($daLabel) ?>"
                                       data-download-url="<?= e($daDown) ?>">&#128065; File Soal</a>
                                <?php endif; ?>
                                <?php if (!empty($a['attachment_link'])): ?>
                                    <a href="<?= e($a['attachment_link']) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Link</a>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="text-xs mono"><?= e($a['deadline'] ?: '-') ?></td>
                        <td>
                            <span class="badge badge-info"><?= (int)$a['total_submitted'] ?> / <?= $totalStudents ?> <?= e(l('Terkumpul', 'Submitted')) ?></span>
                            <span class="badge badge-success"><?= (int)$a['total_graded'] ?> <?= e(l('Dinilai', 'Graded')) ?></span>
                        </td>
                        <td class="font-bold">
                            <?= $a['avg_score'] !== null ? number_format((float)$a['avg_score'], 1) : '-' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$assignments): ?>
                    <tr><td colspan="5" class="empty-state"><?= e(l('Belum ada tugas yang dibuat oleh Asprak pada kelas ini.', 'No assignments created by Lab Assistants for this class yet.')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="grid-2">
    <!-- Monitoring Modul Materi (Read-Only) -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(l('Monitoring Modul Praktikum', 'Lab Modules Monitoring')) ?> (<?= count($modules) ?>)</h3>
                <p><?= e(l('Daftar modul materi dan link starter GitHub yang dipublikasikan Asprak.', 'Lab guide modules and starter repos published by Lab Assistants.')) ?></p>
            </div>
            <span class="badge badge-neutral">Read-Only</span>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>P</th>
                        <th><?= e(l('Judul Modul', 'Module Title')) ?></th>
                        <th><?= e(l('Materi', 'Material')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($modules as $m): ?>
                        <tr>
                            <td><span class="badge badge-neutral">P<?= (int)$m['meeting_no'] ?></span></td>
                            <td>
                                <div class="font-bold text-sm"><?= e($m['title']) ?></div>
                                <div class="text-xs text-muted"><?= e($m['description']) ?></div>
                            </td>
                            <td>
                                <div class="flex gap-2 flex-wrap">
                                    <?php if (!empty($m['file_path'])): ?>
                                        <?php
                                            $dmPrev = app_url('api/preview_file.php?type=module&id=' . (int)$m['id']);
                                            $dmDown = app_url('api/preview_file.php?type=module&id=' . (int)$m['id'] . '&download=1');
                                            $dmLabel = $m['original_filename'] ?: 'File Modul';
                                        ?>
                                        <a href="<?= e($dmPrev) ?>" class="btn btn-outline btn-sm"
                                           data-preview-url="<?= e($dmPrev) ?>"
                                           data-preview-name="<?= e($dmLabel) ?>"
                                           data-download-url="<?= e($dmDown) ?>">&#128065; File</a>
                                    <?php endif; ?>
                                    <?php if (!empty($m['starter_repo_url'])): ?>
                                        <a href="<?= e($m['starter_repo_url']) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm"><?= render_svg_icon('github') ?> Repo</a>
                                    <?php endif; ?>
                                    <?php if (empty($m['file_path']) && empty($m['starter_repo_url'])): ?>
                                        <span class="text-xs text-muted">-</span>
                                    <?php endif; ?>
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

    <!-- Monitoring Daftar Pertemuan (Read-Only) -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(l('Monitoring Pertemuan / Sesi', 'Class Sessions Monitoring')) ?> (<?= count($sessions) ?>)</h3>
                <p><?= e(l('Daftar pertemuan yang diselenggarakan oleh Asprak beserta kehadiran sah.', 'Sessions conducted by Lab Assistants and verified attendance counts.')) ?></p>
            </div>
            <span class="badge badge-neutral">Read-Only</span>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th><?= e(l('Pertemuan', 'Session')) ?></th>
                        <th>Asprak</th>
                        <th><?= e(l('Hadir Sah', 'Verified')) ?></th>
                        <th>BAP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $idx => $s): ?>
                        <tr>
                            <td>
                                <div class="font-bold text-sm">P<?= $idx + 1 ?> &bull; <?= e($s['session_date']) ?></div>
                                <div class="text-xs text-muted"><?= e($s['module_title'] ?: l('Sesi Umum', 'General')) ?></div>
                            </td>
                            <td class="text-sm"><?= e($s['asprak_name']) ?></td>
                            <td class="text-sm"><strong><?= (int)$s['valid_hadir'] ?></strong>/<?= $totalStudents ?></td>
                            <td>
                                <?= $s['bap_status'] === 'verified' ? '<span class="badge badge-success">' . e(t('bap_verified')) . '</span>' : '<span class="badge badge-warning">' . e(t('bap_pending')) . '</span>' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$sessions): ?>
                        <tr><td colspan="4" class="empty-state"><?= e(l('Belum ada pertemuan.', 'No sessions yet.')) ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Pengaturan Bobot Penilaian (Tetap wewenang Dosen Pengampu) -->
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
                    <label>Pretest (%)</label>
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
                    <label>Responsi / UAP (%)</label>
                    <input type="number" name="weight_responsi" min="0" max="100" value="<?= (int)$selectedClass['weight_responsi'] ?>" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary"><?= e(t('d_mod_save_weights')) ?></button>
        </form>
    </div>
</div>
<?php else: ?>
    <div class="card"><div class="empty-state"><?= e(t('d_mod_no_class')) ?></div></div>
<?php endif; ?>

<?php render_footer(); ?>
