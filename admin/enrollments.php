<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('admin');
$pdo = get_db();
$selectedSem = get_selected_semester_id($pdo);

// Daftar kelas sesuai Global Semester Switcher
$clsSql = 'SELECT cl.id, cl.class_name, co.code, co.name AS course_name, sem.name AS semester_name
           FROM classes cl
           INNER JOIN courses co ON co.id = cl.course_id
           INNER JOIN semesters sem ON sem.id = co.semester_id';
$clsParams = [];
if ($selectedSem !== 'all') {
    $clsSql .= ' WHERE co.semester_id = ?';
    $clsParams[] = (int)$selectedSem;
}
$clsSql .= ' ORDER BY sem.is_active DESC, co.code ASC, cl.class_name ASC';
$stCls = $pdo->prepare($clsSql);
$stCls->execute($clsParams);
$classes = $stCls->fetchAll();

$filterClassId = (int)($_GET['filter_class_id'] ?? 0);
$activeFilterClass = null;
foreach ($classes as $cl) {
    if ((int)$cl['id'] === $filterClassId) {
        $activeFilterClass = $cl;
        break;
    }
}
if (!$activeFilterClass) {
    $filterClassId = 0;
}

// Download Template CSV Daftar NIM ke Kelas
if (($_GET['export'] ?? '') === 'enroll_template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_nim_peserta_kelas.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['nim']);
    fputcsv($out, ['230101001']);
    fputcsv($out, ['230101002']);
    fputcsv($out, ['230101003']);
    fclose($out);
    exit;
}

// Export CSV Rekap Nilai Akhir (mengikuti Filter Kelas yang sedang aktif!)
if (($_GET['export'] ?? '') === 'grades_csv') {
    $fileSuffix = $activeFilterClass
        ? preg_replace('/[^A-Za-z0-9_-]/', '_', $activeFilterClass['code'] . '_' . $activeFilterClass['class_name'])
        : 'semua_kelas';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rekap_nilai_' . $fileSuffix . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Semester', 'Kode MK', 'Mata Kuliah', 'Kelas', 'NIM', 'Nama Praktikan', 'Responsi', 'Nilai Akhir', 'Huruf', 'Status Validasi']);

    $sqlExp = 'SELECT sem.name AS semester_name, co.code, co.name AS course_name, cl.class_name, u.nim_nip, u.name AS student_name,
                      e.responsi_score, e.final_score, e.final_grade, e.validation_status
               FROM enrollments e
               INNER JOIN classes cl ON cl.id = e.class_id
               INNER JOIN courses co ON co.id = cl.course_id
               INNER JOIN semesters sem ON sem.id = co.semester_id
               INNER JOIN users u ON u.id = e.praktikan_id';
    $expWhere = [];
    $expParams = [];
    if ($filterClassId > 0) {
        $expWhere[] = 'e.class_id = ?';
        $expParams[] = $filterClassId;
    } elseif ($selectedSem !== 'all') {
        $expWhere[] = 'co.semester_id = ?';
        $expParams[] = (int)$selectedSem;
    }
    if ($expWhere) {
        $sqlExp .= ' WHERE ' . implode(' AND ', $expWhere);
    }
    $sqlExp .= ' ORDER BY co.code, cl.class_name, u.nim_nip';

    $stExp = $pdo->prepare($sqlExp);
    $stExp->execute($expParams);
    foreach ($stExp->fetchAll() as $r) {
        fputcsv($out, [
            $r['semester_name'], $r['code'], $r['course_name'], $r['class_name'], $r['nim_nip'], $r['student_name'],
            $r['responsi_score'] ?? '-', $r['final_score'] ?? '-', $r['final_grade'] ?? '-', $r['validation_status'],
        ]);
    }
    fclose($out);
    exit;
}

// Export CSV Log Mengajar Asprak
if (($_GET['export'] ?? '') === 'asprak_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rekap_log_asprak_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['ID Asprak', 'Nama Asprak', 'Total Sesi Mengajar', 'BAP Terverifikasi Dosen', 'BAP Menunggu Verifikasi']);
    $rows = $pdo->query(
        'SELECT u.nim_nip, u.name,
                COUNT(s.id) AS total_sessions,
                SUM(CASE WHEN s.bap_status = "verified" THEN 1 ELSE 0 END) AS verified_sessions,
                SUM(CASE WHEN s.bap_status = "pending" THEN 1 ELSE 0 END) AS pending_sessions
         FROM users u
         LEFT JOIN sessions s ON s.created_by = u.id
         WHERE u.role = "asprak"
         GROUP BY u.id
         ORDER BY u.name ASC'
    )->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, [$r['nim_nip'], $r['name'], $r['total_sessions'], $r['verified_sessions'] ?? 0, $r['pending_sessions'] ?? 0]);
    }
    fclose($out);
    exit;
}

// Handle POST: Satuan, Multi-Select Checkbox, dan Import CSV ke Kelas
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $redirQuery = $filterClassId > 0 ? ('?filter_class_id=' . $filterClassId) : '';

    if ($action === 'enroll_student') {
        $classId = (int)($_POST['class_id'] ?? 0);
        $praktikanId = (int)($_POST['praktikan_id'] ?? 0);
        if ($classId > 0 && $praktikanId > 0) {
            try {
                $pdo->prepare('INSERT INTO enrollments (class_id, praktikan_id) VALUES (?, ?)')->execute([$classId, $praktikanId]);
                set_flash('success', l('Praktikan berhasil didaftarkan ke kelas.', 'Student successfully enrolled into the class.'));
            } catch (PDOException $e) {
                set_flash('error', l('Praktikan tersebut sudah terdaftar pada kelas yang dipilih.', 'This student is already enrolled in the selected class.'));
            }
        }
        redirect('admin/enrollments.php' . $redirQuery);
    }

    if ($action === 'enroll_multi') {
        $classId = (int)($_POST['class_id'] ?? 0);
        $studentIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['praktikan_ids'] ?? [])))));

        if ($classId <= 0 || !$studentIds) {
            set_flash('error', t('enroll_multi_none'));
            redirect('admin/enrollments.php' . $redirQuery);
        }

        $chkStmt = $pdo->prepare('SELECT praktikan_id FROM enrollments WHERE class_id = ?');
        $chkStmt->execute([$classId]);
        $alreadyMap = array_flip(array_map('intval', $chkStmt->fetchAll(PDO::FETCH_COLUMN)));

        $ins = $pdo->prepare('INSERT OR IGNORE INTO enrollments (class_id, praktikan_id) VALUES (?, ?)');
        $added = 0;
        $skipped = 0;
        foreach ($studentIds as $pid) {
            if (isset($alreadyMap[$pid])) {
                $skipped++;
                continue;
            }
            $ins->execute([$classId, $pid]);
            $alreadyMap[$pid] = true;
            $added++;
        }

        set_flash('success', t('enroll_multi_result', ['added' => $added, 'skipped' => $skipped]));
        redirect('admin/enrollments.php?filter_class_id=' . $classId);
    }

    if ($action === 'import_enroll_csv') {
        $classId = (int)($_POST['class_id'] ?? 0);
        if ($classId <= 0 || empty($_FILES['enroll_csv']['tmp_name']) || ($_FILES['enroll_csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            set_flash('error', t('users_import_empty'));
            redirect('admin/enrollments.php' . $redirQuery);
        }

        $rows = read_csv_rows($_FILES['enroll_csv']['tmp_name']);
        if (!$rows) {
            set_flash('error', t('users_import_empty'));
            redirect('admin/enrollments.php' . $redirQuery);
        }

        // Peta NIM praktikan aktif -> user.id
        $nimToId = [];
        foreach ($pdo->query("SELECT id, nim_nip FROM users WHERE role = 'praktikan' AND is_active = 1")->fetchAll() as $u) {
            $nimToId[strtolower(trim((string)$u['nim_nip']))] = (int)$u['id'];
        }

        // Peta praktikan yang sudah terdaftar di kelas ini
        $chkStmt = $pdo->prepare('SELECT praktikan_id FROM enrollments WHERE class_id = ?');
        $chkStmt->execute([$classId]);
        $alreadyMap = array_flip(array_map('intval', $chkStmt->fetchAll(PDO::FETCH_COLUMN)));

        $ins = $pdo->prepare('INSERT OR IGNORE INTO enrollments (class_id, praktikan_id) VALUES (?, ?)');
        $added = 0;
        $notFound = 0;
        $already = 0;

        foreach ($rows as $idx => $cols) {
            $nim = trim((string)($cols[0] ?? ''));
            if ($nim === '') continue;
            $nimKey = strtolower($nim);
            if ($idx === 0 && in_array($nimKey, ['nim', 'nim_nip', 'npm', 'nim/npm', 'id'], true)) {
                continue;
            }
            if (!isset($nimToId[$nimKey])) {
                $notFound++;
                continue;
            }
            $pid = $nimToId[$nimKey];
            if (isset($alreadyMap[$pid])) {
                $already++;
                continue;
            }
            $ins->execute([$classId, $pid]);
            $alreadyMap[$pid] = true;
            $added++;
        }

        set_flash('success', t('enroll_csv_result', [
            'added' => $added,
            'not_found' => $notFound,
            'already' => $already,
        ]));
        redirect('admin/enrollments.php?filter_class_id=' . $classId);
    }
}

$praktikans = $pdo->query(
    "SELECT id, nim_nip, name, github_username, github_avatar_url
     FROM users WHERE role = 'praktikan' AND is_active = 1 ORDER BY nim_nip ASC"
)->fetchAll();

// Query Rekap Peserta mengikuti Filter Kelas & Global Semester Switcher
$enSql = 'SELECT e.*, cl.class_name, co.code AS course_code, co.name AS course_name, sem.name AS semester_name,
                 u.nim_nip, u.name AS student_name, u.github_username, u.github_avatar_url
          FROM enrollments e
          INNER JOIN classes cl ON cl.id = e.class_id
          INNER JOIN courses co ON co.id = cl.course_id
          INNER JOIN semesters sem ON sem.id = co.semester_id
          INNER JOIN users u ON u.id = e.praktikan_id';
$enWhere = [];
$enParams = [];
if ($filterClassId > 0) {
    $enWhere[] = 'e.class_id = ?';
    $enParams[] = $filterClassId;
} elseif ($selectedSem !== 'all') {
    $enWhere[] = 'co.semester_id = ?';
    $enParams[] = (int)$selectedSem;
}
if ($enWhere) {
    $enSql .= ' WHERE ' . implode(' AND ', $enWhere);
}
$enSql .= ' ORDER BY co.code, cl.class_name, u.nim_nip';
$stEnroll = $pdo->prepare($enSql);
$stEnroll->execute($enParams);
$enrollments = $stEnroll->fetchAll();

$asprakLogs = $pdo->query(
    'SELECT u.nim_nip, u.name, u.github_username, u.github_avatar_url,
            COUNT(s.id) AS total_sessions,
            SUM(CASE WHEN s.bap_status = "verified" THEN 1 ELSE 0 END) AS verified_sessions
     FROM users u
     LEFT JOIN sessions s ON s.created_by = u.id
     WHERE u.role = "asprak"
     GROUP BY u.id
     ORDER BY total_sessions DESC, u.name ASC'
)->fetchAll();

render_header(t('adm_enroll_title'), $user, 'admin/enrollments.php', t('adm_enroll_sub'));
?>

<div class="grid-2">
    <!-- Kartu Daftarkan Praktikan ke Kelas (Multi-Select, Import CSV, & Satuan) -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('adm_enroll_add_title')) ?></h3>
                <p><?= e(l('Pilih metode cepat: Multi-Select Checkbox, Import CSV (kolom nim), atau Input Satuan.', 'Choose a fast mode: Multi-Select Checkboxes, CSV Import (nim column), or Single Input.')) ?></p>
            </div>
        </div>
        <div class="card-body">
            <div class="mode-tabs" role="tablist">
                <button type="button" class="mode-tab-btn active" data-enroll-tab="multi" onclick="switchEnrollTab('multi')"><?= e(t('enroll_tab_multi')) ?></button>
                <button type="button" class="mode-tab-btn" data-enroll-tab="csv" onclick="switchEnrollTab('csv')"><?= e(t('enroll_tab_csv')) ?></button>
                <button type="button" class="mode-tab-btn" data-enroll-tab="single" onclick="switchEnrollTab('single')"><?= e(t('enroll_tab_single')) ?></button>
            </div>

            <!-- TAB 1: MULTI-SELECT CHECKBOX + SEARCH -->
            <div id="enrollPaneMulti">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="enroll_multi">
                    <div class="form-group">
                        <label><?= e(t('select_class')) ?></label>
                        <select name="class_id" required>
                            <?php foreach ($classes as $cl): ?>
                                <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $filterClassId ? 'selected' : '' ?>>
                                    [<?= e($cl['semester_name']) ?>] <?= e($cl['code']) ?> — <?= e($cl['class_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <div class="flex items-center justify-between gap-2 mb-2 flex-wrap">
                            <label style="margin:0;"><?= e(t('col_student')) ?></label>
                            <div class="flex items-center gap-2">
                                <span class="badge badge-info" id="selectedStudentCounter">0</span>
                                <button type="button" class="btn btn-outline btn-sm" onclick="toggleVisibleStudents(true)"><?= e(t('enroll_select_visible')) ?></button>
                                <button type="button" class="btn btn-outline btn-sm" onclick="toggleVisibleStudents(false)"><?= e(t('enroll_clear_selection')) ?></button>
                            </div>
                        </div>
                        <input type="text" id="studentSearchInput" placeholder="<?= e(t('enroll_search_placeholder')) ?>" oninput="filterStudentCheckboxes(this.value)" style="margin-bottom:8px;">

                        <div class="student-check-list" id="studentCheckList">
                            <?php foreach ($praktikans as $p): ?>
                                <label class="student-check-item" data-search-text="<?= e(strtolower($p['nim_nip'] . ' ' . $p['name'])) ?>">
                                    <input type="checkbox" name="praktikan_ids[]" value="<?= (int)$p['id'] ?>" onchange="updateSelectedCounter()" style="width:auto;">
                                    <?= render_avatar($p, 'avatar-xs') ?>
                                    <span style="flex:1;min-width:0;">
                                        <strong><?= e($p['name']) ?></strong>
                                        <span class="text-xs text-muted mono" style="display:block;"><?= e($p['nim_nip']) ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                            <?php if (!$praktikans): ?>
                                <div class="text-xs text-muted" style="padding:10px;text-align:center;">Belum ada akun praktikan aktif.</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary"><?= e(t('enroll_btn_multi')) ?></button>
                </form>
            </div>

            <!-- TAB 2: IMPORT CSV NIM KE KELAS -->
            <div id="enrollPaneCsv" style="display:none;">
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="import_enroll_csv">
                    <div class="form-group">
                        <label><?= e(t('select_class')) ?></label>
                        <select name="class_id" required>
                            <?php foreach ($classes as $cl): ?>
                                <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $filterClassId ? 'selected' : '' ?>>
                                    [<?= e($cl['semester_name']) ?>] <?= e($cl['code']) ?> — <?= e($cl['class_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><?= e(t('enroll_csv_file')) ?></label>
                        <input type="file" name="enroll_csv" accept=".csv,text/csv" required>
                        <div class="field-hint"><?= e(t('enroll_csv_hint')) ?></div>
                    </div>
                    <div class="flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-accent"><?= render_svg_icon('upload') ?> <?= e(t('enroll_btn_import')) ?></button>
                        <a href="?export=enroll_template" class="btn btn-outline"><?= e(t('enroll_csv_tpl')) ?></a>
                    </div>
                </form>
            </div>

            <!-- TAB 3: INPUT SATUAN -->
            <div id="enrollPaneSingle" style="display:none;">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="enroll_student">
                    <div class="form-group">
                        <label><?= e(t('select_class')) ?></label>
                        <select name="class_id" required>
                            <?php foreach ($classes as $cl): ?>
                                <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $filterClassId ? 'selected' : '' ?>>
                                    [<?= e($cl['semester_name']) ?>] <?= e($cl['code']) ?> — <?= e($cl['class_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><?= e(t('col_student')) ?></label>
                        <select name="praktikan_id" required>
                            <?php foreach ($praktikans as $p): ?>
                                <option value="<?= (int)$p['id'] ?>"><?= e($p['nim_nip']) ?> — <?= e($p['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= e(t('adm_enroll_btn')) ?></button>
                </form>
            </div>
        </div>
    </div>

    <!-- Log Mengajar Asprak -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('adm_enroll_asprak_title')) ?></h3>
                <p><?= e(t('adm_enroll_asprak_sub')) ?></p>
            </div>
            <a href="?export=asprak_csv" class="btn btn-outline btn-sm">Export CSV</a>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th><?= e(t('col_asprak')) ?></th>
                        <th><?= e(t('portfolio_total_sessions')) ?></th>
                        <th><?= e(t('portfolio_verified_sessions')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($asprakLogs as $log): ?>
                        <tr>
                            <td>
                                <div class="user-inline">
                                    <?= render_avatar($log, 'avatar-xs') ?>
                                    <div>
                                        <div class="font-bold text-sm"><?= e($log['name']) ?></div>
                                        <div class="text-xs text-muted mono"><?= e($log['nim_nip']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><strong><?= (int)$log['total_sessions'] ?></strong> <?= e(t('meetings_unit')) ?></td>
                            <td><span class="badge badge-success"><?= (int)($log['verified_sessions'] ?? 0) ?> <?= e(t('bap_verified')) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Rekap Peserta & Status Nilai Akhir Praktikum (dengan Filter Kelas + Export Mengikuti Filter) -->
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('adm_enroll_grades_title')) ?> (<?= count($enrollments) ?>)</h3>
            <p><?= e(t('adm_enroll_grades_sub')) ?></p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <form method="GET" class="flex items-center gap-2">
                <label for="filterClassSelect" style="margin:0;white-space:nowrap;"><?= e(t('enroll_filter_class')) ?>:</label>
                <select name="filter_class_id" id="filterClassSelect" onchange="this.form.submit()" style="width:auto;min-width:220px;padding:6px 10px;font-size:12.5px;">
                    <option value="0"><?= e(t('enroll_all_classes')) ?></option>
                    <?php foreach ($classes as $cl): ?>
                        <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $filterClassId ? 'selected' : '' ?>>
                            <?= e($cl['code']) ?> — <?= e($cl['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <a href="?export=grades_csv<?= $filterClassId > 0 ? '&filter_class_id=' . $filterClassId : '' ?>" class="btn btn-success btn-sm">
                <?= $filterClassId > 0 ? e(t('enroll_export_filtered')) : e(t('enroll_export_all')) ?>
            </a>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_course_class')) ?></th>
                    <th><?= e(t('col_student')) ?></th>
                    <th>Responsi</th>
                    <th><?= e(t('col_final_grade')) ?></th>
                    <th>Grade</th>
                    <th><?= e(t('col_grade_validation')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($enrollments as $en): ?>
                    <tr>
                        <td>
                            <strong><?= e($en['course_code']) ?></strong>
                            <div class="text-xs text-muted"><?= e($en['class_name']) ?></div>
                        </td>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar(['name' => $en['student_name'], 'github_username' => $en['github_username'], 'github_avatar_url' => $en['github_avatar_url']], 'avatar-xs') ?>
                                <div>
                                    <div class="font-bold text-sm"><?= e($en['student_name']) ?></div>
                                    <div class="text-xs text-muted mono"><?= e($en['nim_nip']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><?= $en['responsi_score'] !== null ? number_format((float)$en['responsi_score'], 1) : '-' ?></td>
                        <td class="score-pill"><?= $en['final_score'] !== null ? number_format((float)$en['final_score'], 2) : '-' ?></td>
                        <td>
                            <?php if ($en['final_grade']): ?>
                                <span class="grade-chip <?= e(grade_css_class($en['final_grade'])) ?>"><?= e($en['final_grade']) ?></span>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td><?= validation_badge((string)$en['validation_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$enrollments): ?>
                    <tr><td colspan="6" class="empty-state"><?= e(t('enroll_empty_recap')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function switchEnrollTab(tab) {
    ['multi', 'csv', 'single'].forEach(function (key) {
        var pane = document.getElementById('enrollPane' + key.charAt(0).toUpperCase() + key.slice(1));
        var btn = document.querySelector('[data-enroll-tab="' + key + '"]');
        if (pane) pane.style.display = (key === tab) ? '' : 'none';
        if (btn) btn.classList.toggle('active', key === tab);
    });
}

function filterStudentCheckboxes(query) {
    var q = (query || '').toLowerCase().trim();
    document.querySelectorAll('#studentCheckList .student-check-item').forEach(function (item) {
        var txt = item.getAttribute('data-search-text') || '';
        item.style.display = (q === '' || txt.indexOf(q) !== -1) ? '' : 'none';
    });
}

function toggleVisibleStudents(checked) {
    document.querySelectorAll('#studentCheckList .student-check-item').forEach(function (item) {
        if (item.style.display !== 'none') {
            var cb = item.querySelector('input[type="checkbox"]');
            if (cb) cb.checked = checked;
        }
    });
    updateSelectedCounter();
}

function updateSelectedCounter() {
    var total = document.querySelectorAll('#studentCheckList input[type="checkbox"]:checked').length;
    var el = document.getElementById('selectedStudentCounter');
    if (el) el.textContent = total + ' <?= e(l("dipilih", "selected")) ?>';
}
updateSelectedCounter();
</script>

<?php render_footer(); ?>
