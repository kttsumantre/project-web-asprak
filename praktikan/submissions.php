<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];
$selectedSem = get_selected_semester_id($pdo);

// Ambil kelas yang diikuti praktikan
$clsSql = 'SELECT cl.id, cl.class_name, co.code AS course_code, co.name AS course_name, sem.name AS semester_name
           FROM enrollments e
           INNER JOIN classes cl ON cl.id = e.class_id
           INNER JOIN courses co ON co.id = cl.course_id
           INNER JOIN semesters sem ON sem.id = co.semester_id
           WHERE e.praktikan_id = ?';
$clsParams = [$praktikanId];
if ($selectedSem !== 'all') {
    $clsSql .= ' AND co.semester_id = ?';
    $clsParams[] = (int)$selectedSem;
}
$clsSql .= ' ORDER BY co.code ASC';
$stCls = $pdo->prepare($clsSql);
$stCls->execute($clsParams);
$myClasses = $stCls->fetchAll();

$filterClassId = (int)($_GET['class_id'] ?? 0);
$filterStatus = (string)($_GET['status'] ?? 'all');

// 1. Daftar Tugas (Google Classroom Assignments)
$asgSql = 'SELECT a.*, cl.class_name, co.code AS course_code, co.name AS course_name,
                  m.meeting_no, m.title AS module_title, s.session_date, u.name AS asprak_name,
                  sub.id AS sub_id, sub.status AS sub_status, sub.is_late, sub.score, sub.submitted_at, sub.submission_type
           FROM assignments a
           INNER JOIN classes cl ON cl.id = a.class_id
           INNER JOIN courses co ON co.id = cl.course_id
           INNER JOIN enrollments e ON e.class_id = cl.id AND e.praktikan_id = ?
           INNER JOIN users u ON u.id = a.created_by
           LEFT JOIN modules m ON m.id = a.module_id
           LEFT JOIN sessions s ON s.id = a.session_id
           LEFT JOIN assignment_submissions sub ON sub.assignment_id = a.id AND sub.praktikan_id = ?';
$asgWhere = [];
$asgParams = [$praktikanId, $praktikanId];
if ($filterClassId > 0) {
    $asgWhere[] = 'a.class_id = ?';
    $asgParams[] = $filterClassId;
} elseif ($selectedSem !== 'all') {
    $asgWhere[] = 'co.semester_id = ?';
    $asgParams[] = (int)$selectedSem;
}
if ($asgWhere) {
    $asgSql .= ' WHERE ' . implode(' AND ', $asgWhere);
}
$asgSql .= ' ORDER BY a.deadline ASC, a.id DESC';
$stAsg = $pdo->prepare($asgSql);
$stAsg->execute($asgParams);
$allAssignments = $stAsg->fetchAll();

$nowTs = time();
$filteredAssignments = [];
foreach ($allAssignments as $a) {
    $deadlineTs = !empty($a['deadline']) ? strtotime((string)$a['deadline']) : false;
    $isPastDeadline = ($deadlineTs !== false && $nowTs > $deadlineTs);

    $isAsgLocked = ((int)($a['is_locked'] ?? 0) === 1 || ($a['status'] ?? 'open') === 'closed');
    if (empty($a['sub_id'])) {
        if ($isAsgLocked) {
            $computedState = 'locked';
        } else {
            $computedState = $isPastDeadline ? 'late_missing' : 'missing';
        }
    } elseif ($a['sub_status'] === 'graded') {
        $computedState = 'graded';
    } elseif ($a['sub_status'] === 'revision') {
        $computedState = 'revision';
    } elseif ((int)$a['is_late'] === 1 || $a['sub_status'] === 'late') {
        $computedState = 'late';
    } else {
        $computedState = 'submitted';
    }
    $a['_state'] = $computedState;
    $a['_past_deadline'] = $isPastDeadline;

    if ($filterStatus === 'all'
        || ($filterStatus === 'missing' && in_array($computedState, ['missing', 'late_missing'], true))
        || ($filterStatus === 'submitted' && in_array($computedState, ['submitted', 'late'], true))
        || ($filterStatus === 'late' && in_array($computedState, ['late', 'late_missing'], true))
        || ($filterStatus === 'graded' && $computedState === 'graded')
    ) {
        $filteredAssignments[] = $a;
    }
}

// 2. Daftar Pertemuan & Modul Materi (Read-Only untuk Praktikan)
$modSql = 'SELECT m.*, cl.class_name, co.code AS course_code, co.name AS course_name
           FROM modules m
           INNER JOIN classes cl ON cl.id = m.class_id
           INNER JOIN courses co ON co.id = cl.course_id
           INNER JOIN enrollments e ON e.class_id = cl.id AND e.praktikan_id = ?';
$modWhere = [];
$modParams = [$praktikanId];
if ($filterClassId > 0) {
    $modWhere[] = 'm.class_id = ?';
    $modParams[] = $filterClassId;
} elseif ($selectedSem !== 'all') {
    $modWhere[] = 'co.semester_id = ?';
    $modParams[] = (int)$selectedSem;
}
if ($modWhere) {
    $modSql .= ' WHERE ' . implode(' AND ', $modWhere);
}
$modSql .= ' ORDER BY co.code ASC, m.meeting_no ASC';
$stMod = $pdo->prepare($modSql);
$stMod->execute($modParams);
$modules = $stMod->fetchAll();

render_header(
    l('Tugas & Modul Kelas', 'Assignments & Modules'),
    $user,
    'praktikan/submissions.php',
    l('Unduh modul dan kumpulkan tugas via GitHub atau upload file.', 'Download modules and submit via GitHub or file upload.')
);
?>

<!-- Filter Bar -->
<div class="card">
    <div class="card-body flex items-center justify-between flex-wrap gap-3">
        <form method="GET" class="flex items-center gap-3 flex-wrap">
            <label style="margin:0;"><?= e(t('enroll_filter_class')) ?>:</label>
            <select name="class_id" onchange="this.form.submit()" style="width:auto;min-width:220px;">
                <option value="0"><?= e(t('enroll_all_classes')) ?></option>
                <?php foreach ($myClasses as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $filterClassId ? 'selected' : '' ?>>
                        <?= e($cl['course_code']) ?> — <?= e($cl['class_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="hidden" name="status" value="<?= e($filterStatus) ?>">
        </form>

        <div class="flex gap-2 flex-wrap">
            <?php
                $tabs = [
                    'all'       => l('Semua', 'All'),
                    'missing'   => l('Belum Dikumpulkan', 'Not Submitted'),
                    'submitted' => l('Sudah Dikumpulkan', 'Submitted'),
                    'late'      => l('Terlambat', 'Late'),
                    'graded'    => l('Sudah Dinilai', 'Graded'),
                ];
                foreach ($tabs as $k => $lbl):
            ?>
                <a href="?class_id=<?= $filterClassId ?>&status=<?= e($k) ?>" class="btn btn-sm <?= $filterStatus === $k ? 'btn-primary' : 'btn-outline' ?>"><?= e($lbl) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Daftar Tugas (Ala Google Classroom) -->
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Daftar Tugas Praktikum', 'Lab Assignments')) ?> (<?= count($filteredAssignments) ?>)</h3>
            <p><?= e(l('Klik tugas untuk melihat instruksi dan mengumpulkan.', 'Click a task to view details and submit.')) ?></p>
        </div>
    </div>
    <div class="card-body" style="display:grid;gap:12px;">
        <?php foreach ($filteredAssignments as $asg): ?>
            <?php
                $stateBadge = match ($asg['_state']) {
                    'graded'       => '<span class="badge badge-success">' . e(l('Sudah Dinilai', 'Graded')) . ($asg['score'] !== null ? ' &bull; ' . number_format((float)$asg['score'], 1) : '') . '</span>',
                    'submitted'    => '<span class="badge badge-info">' . e(l('Sudah Dikumpulkan', 'Submitted')) . '</span>',
                    'late'         => '<span class="badge badge-danger">' . e(l('Terlambat', 'Turned In Late')) . '</span>',
                    'revision'     => '<span class="badge badge-warning">' . e(l('Perlu Revisi', 'Needs Revision')) . '</span>',
                    'locked'       => '<span class="badge badge-danger">' . e(l('Terkunci', 'Locked')) . '</span>',
                    'late_missing' => '<span class="badge badge-danger">' . e(l('Belum Dikumpulkan (Lewat Deadline)', 'Missing (Past Due)')) . '</span>',
                    default        => '<span class="badge badge-neutral">' . e(l('Belum Dikumpulkan', 'Not Submitted')) . '</span>',
                };
                $modeBadge = match ($asg['allowed_submission_type']) {
                    'github' => 'GitHub Repo',
                    'file'   => l('Upload File', 'File Upload'),
                    default  => l('GitHub / File / Keduanya', 'GitHub / File / Both'),
                };
            ?>
            <div class="classroom-item-card">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <div class="flex items-center gap-3" style="min-width:0;flex:1;">
                        <span class="classroom-icon-circle"><?= render_svg_icon('file') ?></span>
                        <div style="min-width:0;">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="badge badge-praktikan"><?= e($asg['course_code']) ?></span>
                                <?php if (!empty($asg['meeting_no'])): ?>
                                    <span class="badge badge-neutral">P<?= (int)$asg['meeting_no'] ?></span>
                                <?php endif; ?>
                                <span class="text-xs text-muted"><?= e($modeBadge) ?></span>
                            </div>
                            <h4 style="font-size:15.5px;font-weight:700;margin-top:4px;"><?= e($asg['title']) ?></h4>
                            <div class="text-xs text-muted mt-1">
                                <?= e($asg['class_name']) ?> &bull;
                                Deadline: <strong class="mono" style="<?= $asg['_past_deadline'] && empty($asg['sub_id']) ? 'color:var(--danger);' : '' ?>"><?= e($asg['deadline'] ?: l('Tanpa batas waktu', 'No due date')) ?></strong>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap">
                        <?= $stateBadge ?>
                        <a href="<?= e(app_url('praktikan/assignment_detail.php?id=' . (int)$asg['id'])) ?>" class="btn btn-accent btn-sm">
                            <?= empty($asg['sub_id']) ? e(l('Buka & Kumpulkan', 'Open & Turn In')) : e(l('Lihat Detail', 'View Details')) ?> &rarr;
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if (!$filteredAssignments): ?>
            <div class="empty-state"><?= e(l('Tidak ada tugas pada filter yang dipilih.', 'No assignments match the selected filter.')) ?></div>
        <?php endif; ?>
    </div>
</div>

<!-- Daftar Modul Materi (Read-Only untuk Praktikan) -->
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Modul Materi & Source Code Starter', 'Lab Modules & Starter Code')) ?> (<?= count($modules) ?>)</h3>
            <p><?= e(l('Unduh panduan modul atau salin perintah git clone untuk memulai praktikum.', 'Download lab guides or copy the git clone command to start your lab work.')) ?></p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_course_class')) ?></th>
                    <th><?= e(t('grades_col_module')) ?></th>
                    <th><?= e(l('Materi & Repo Starter', 'Materials & Starter Repo')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($modules as $m): ?>
                    <?php $starter = !empty($m['starter_repo_url']) ? parse_github_repo_url((string)$m['starter_repo_url']) : null; ?>
                    <tr>
                        <td>
                            <span class="badge badge-praktikan"><?= e($m['course_code']) ?></span>
                            <span class="badge badge-neutral">P<?= (int)$m['meeting_no'] ?></span>
                            <div class="text-xs text-muted mt-1"><?= e($m['class_name']) ?></div>
                        </td>
                        <td>
                            <div class="font-bold"><?= e($m['title']) ?></div>
                            <div class="text-xs text-muted"><?= e($m['description']) ?></div>
                        </td>
                        <td>
                            <div class="flex gap-2 flex-wrap">
                                <?php if (!empty($m['file_path'])): ?>
                                    <?php
                                        $mPrev = app_url('api/preview_file.php?type=module&id=' . (int)$m['id']);
                                        $mDown = app_url('api/preview_file.php?type=module&id=' . (int)$m['id'] . '&download=1');
                                        $mLabel = $m['original_filename'] ?: ($m['title'] . '.pdf');
                                    ?>
                                    <a href="<?= e($mPrev) ?>" class="btn btn-outline btn-sm"
                                       data-preview-url="<?= e($mPrev) ?>"
                                       data-preview-name="<?= e($mLabel) ?>"
                                       data-download-url="<?= e($mDown) ?>">&#128065; <?= e(l('Pratinjau Modul', 'Preview Module')) ?></a>
                                <?php endif; ?>
                                <?php if ($starter): ?>
                                    <a href="<?= e($starter['url']) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm"><?= render_svg_icon('github') ?> <?= e(t('sub_open_starter')) ?></a>
                                    <button type="button" class="btn btn-outline btn-sm" data-copy-text="git clone <?= e($starter['clone_url']) ?>" data-copied-label="<?= e(t('copied')) ?>">
                                        <?= render_svg_icon('copy') ?> <?= e(t('sub_copy_clone')) ?>
                                    </button>
                                <?php endif; ?>
                                <?php if (empty($m['file_path']) && !$starter): ?>
                                    <span class="text-xs text-muted">-</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$modules): ?>
                    <tr><td colspan="3" class="empty-state"><?= e(t('sub_empty')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
