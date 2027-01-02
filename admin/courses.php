<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../config/github_api.php';

$user = require_role('admin');
$pdo = get_db();
$selectedSem = get_selected_semester_id($pdo);
$activeSemId = get_active_semester_id($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_course') {
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $rawSingkatan = (string)($_POST['singkatan_repo'] ?? '');
        $singkatan = strtolower(preg_replace('/[^a-z0-9]/', '', $rawSingkatan) ?? '');
        if ($singkatan === '' && $name !== '') {
            $singkatan = autoSingkatanMatkul($name);
        }
        $singkatan = substr($singkatan, 0, 20);
        $sks = max(1, (int)($_POST['sks'] ?? 1));
        $semesterId = (int)($_POST['semester_id'] ?? $activeSemId);

        if ($code === '' || $name === '' || $singkatan === '') {
            set_flash('error', 'Kode, nama mata kuliah, dan singkatan repo GitHub wajib diisi.');
        } else {
            try {
                $dup = $pdo->prepare('SELECT id FROM courses WHERE LOWER(singkatan_repo) = LOWER(?) LIMIT 1');
                $dup->execute([$singkatan]);
                if ($dup->fetch()) {
                    set_flash('error', "Singkatan repo '{$singkatan}' sudah dipakai mata kuliah lain. Gunakan singkatan yang unik.");
                } else {
                    $stmt = $pdo->prepare('INSERT INTO courses (code, name, singkatan_repo, sks, semester_id) VALUES (?, ?, ?, ?, ?)');
                    $stmt->execute([$code, $name, $singkatan, $sks, $semesterId]);
                    set_flash('success', "Mata kuliah {$code} (slug repo: {$singkatan}) berhasil ditambahkan.");
                }
            } catch (PDOException $e) {
                $msg = str_contains(strtolower($e->getMessage()), 'singkatan_repo')
                    ? "Singkatan repo '{$singkatan}' sudah digunakan mata kuliah lain."
                    : 'Kode mata kuliah sudah ada.';
                set_flash('error', $msg);
            }
        }
        redirect('admin/courses.php');
    }

    if ($action === 'update_course') {
        $courseId = (int)($_POST['course_id'] ?? 0);
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $rawSingkatan = (string)($_POST['singkatan_repo'] ?? '');
        $singkatan = strtolower(preg_replace('/[^a-z0-9]/', '', $rawSingkatan) ?? '');
        if ($singkatan === '' && $name !== '') {
            $singkatan = autoSingkatanMatkul($name);
        }
        $singkatan = substr($singkatan, 0, 20);
        $sks = max(1, (int)($_POST['sks'] ?? 1));
        $semesterId = (int)($_POST['semester_id'] ?? $activeSemId);

        if ($courseId <= 0 || $code === '' || $name === '' || $singkatan === '') {
            set_flash('error', 'Data mata kuliah tidak lengkap. Pastikan kode, nama, dan singkatan repo terisi.');
        } else {
            try {
                $dup = $pdo->prepare('SELECT id FROM courses WHERE LOWER(singkatan_repo) = LOWER(?) AND id != ? LIMIT 1');
                $dup->execute([$singkatan, $courseId]);
                if ($dup->fetch()) {
                    set_flash('error', "Singkatan repo '{$singkatan}' sudah dipakai mata kuliah lain. Gunakan singkatan yang unik.");
                } else {
                    $stmt = $pdo->prepare('UPDATE courses SET code = ?, name = ?, singkatan_repo = ?, sks = ?, semester_id = ? WHERE id = ?');
                    $stmt->execute([$code, $name, $singkatan, $sks, $semesterId, $courseId]);
                    set_flash('success', "Mata kuliah {$code} (slug repo: {$singkatan}) berhasil diperbarui.");
                }
            } catch (PDOException $e) {
                $msg = str_contains(strtolower($e->getMessage()), 'singkatan_repo')
                    ? "Singkatan repo '{$singkatan}' sudah digunakan mata kuliah lain."
                    : 'Kode mata kuliah sudah digunakan oleh mata kuliah lain.';
                set_flash('error', $msg);
            }
        }
        redirect('admin/courses.php');
    }

    if ($action === 'create_class') {
        $courseId = (int)($_POST['course_id'] ?? 0);
        $className = trim((string)($_POST['class_name'] ?? ''));
        $room = trim((string)($_POST['room'] ?? ''));
        $day = trim((string)($_POST['schedule_day'] ?? ''));
        $time = trim((string)($_POST['schedule_time'] ?? ''));
        $dosenId = (int)($_POST['dosen_id'] ?? 0);
        $asprakIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['asprak_ids'] ?? [])))));

        if ($courseId <= 0 || $className === '' || $room === '' || $day === '' || $time === '' || $dosenId <= 0 || !$asprakIds) {
            set_flash('error', 'Lengkapi seluruh data kelas dan pilih minimal 1 Asprak/Aslab.');
        } else {
            // Cek bentrok jadwal ruangan pada semester yang sama
            $semStmt = $pdo->prepare('SELECT semester_id FROM courses WHERE id = ?');
            $semStmt->execute([$courseId]);
            $courseSemId = (int)$semStmt->fetchColumn();

            $chk = $pdo->prepare(
                'SELECT cl.id FROM classes cl
                 INNER JOIN courses co ON co.id = cl.course_id
                 WHERE co.semester_id = ? AND cl.room = ? AND cl.schedule_day = ? AND cl.schedule_time = ? LIMIT 1'
            );
            $chk->execute([$courseSemId, $room, $day, $time]);
            if ($chk->fetch()) {
                set_flash('error', "Jadwal bentrok! Ruangan {$room} pada hari {$day} ({$time}) sudah digunakan kelas lain pada semester ini.");
            } else {
                $leadAsprakId = $asprakIds[0];
                $stmt = $pdo->prepare('INSERT INTO classes (course_id, class_name, room, schedule_day, schedule_time, dosen_id, asprak_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$courseId, $className, $room, $day, $time, $dosenId, $leadAsprakId]);
                $newClassId = (int)$pdo->lastInsertId();

                $insPivot = $pdo->prepare('INSERT OR IGNORE INTO class_asprak (class_id, asprak_id, is_lead) VALUES (?, ?, ?)');
                foreach ($asprakIds as $idx => $aid) {
                    $insPivot->execute([$newClassId, $aid, $idx === 0 ? 1 : 0]);
                }
                set_flash('success', 'Kelas praktikum berhasil dibuat & di-plotting untuk ' . count($asprakIds) . ' Asprak.');
            }
        }
        redirect('admin/courses.php');
    }

    if ($action === 'update_class_aspraks') {
        $classId = (int)($_POST['class_id'] ?? 0);
        $asprakIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['asprak_ids'] ?? [])))));
        if ($classId <= 0 || !$asprakIds) {
            set_flash('error', 'Pilih minimal 1 Asprak untuk kelas ini.');
        } else {
            $pdo->prepare('DELETE FROM class_asprak WHERE class_id = ?')->execute([$classId]);
            $insPivot = $pdo->prepare('INSERT OR IGNORE INTO class_asprak (class_id, asprak_id, is_lead) VALUES (?, ?, ?)');
            foreach ($asprakIds as $idx => $aid) {
                $insPivot->execute([$classId, $aid, $idx === 0 ? 1 : 0]);
            }
            $pdo->prepare('UPDATE classes SET asprak_id = ? WHERE id = ?')->execute([$asprakIds[0], $classId]);
            set_flash('success', 'Daftar Multi-Asprak pada kelas berhasil diperbarui (' . count($asprakIds) . ' Asprak).');
        }
        redirect('admin/courses.php');
    }
}

$semesters = get_all_semesters($pdo);

$courseSql = 'SELECT c.*, s.name AS semester_name FROM courses c INNER JOIN semesters s ON s.id = c.semester_id';
$courseParams = [];
if ($selectedSem !== 'all') {
    $courseSql .= ' WHERE c.semester_id = ?';
    $courseParams[] = (int)$selectedSem;
}
$courseSql .= ' ORDER BY s.is_active DESC, c.code ASC';
$stCourses = $pdo->prepare($courseSql);
$stCourses->execute($courseParams);
$courses = $stCourses->fetchAll();

$dosens = $pdo->query("SELECT id, name, nim_nip FROM users WHERE role = 'dosen' AND is_active = 1 ORDER BY name ASC")->fetchAll();
$aspraks = $pdo->query("SELECT id, name, nim_nip, github_username, github_avatar_url, github_top_languages FROM users WHERE role = 'asprak' AND is_active = 1 ORDER BY name ASC")->fetchAll();

$classSql = 'SELECT cl.*, co.code AS course_code, co.name AS course_name, s.name AS semester_name, d.name AS dosen_name
             FROM classes cl
             INNER JOIN courses co ON co.id = cl.course_id
             INNER JOIN semesters s ON s.id = co.semester_id
             INNER JOIN users d ON d.id = cl.dosen_id';
$classParams = [];
if ($selectedSem !== 'all') {
    $classSql .= ' WHERE co.semester_id = ?';
    $classParams[] = (int)$selectedSem;
}
$classSql .= ' ORDER BY cl.id DESC';
$stClasses = $pdo->prepare($classSql);
$stClasses->execute($classParams);
$classes = $stClasses->fetchAll();

$editAsprakClassId = (int)($_GET['edit_asprak_class'] ?? 0);
$editAsprakCurrentIds = [];
if ($editAsprakClassId > 0) {
    $editAsprakCurrentIds = array_map(fn($a) => (int)$a['id'], get_class_aspraks($pdo, $editAsprakClassId));
}

$editCourseId = (int)($_GET['edit_course'] ?? 0);
$editCourse = null;
if ($editCourseId > 0) {
    $stEC = $pdo->prepare('SELECT * FROM courses WHERE id = ? LIMIT 1');
    $stEC->execute([$editCourseId]);
    $editCourse = $stEC->fetch() ?: null;
}

render_header(
    t('nav_admin_courses'),
    $user,
    'admin/courses.php',
    t('adm_courses_sub')
);
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(l('Tambah Mata Kuliah Praktikum', 'Add Lab Course')) ?></h3>
                <p><?= e(l('Daftarkan mata kuliah pada periode semester yang dipilih.', 'Register a lab course under a specific academic semester.')) ?></p>
            </div>
            <a href="<?= e(app_url('admin/semesters.php')) ?>" class="btn btn-outline btn-sm"><?= e(t('nav_admin_semesters')) ?></a>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_course">
                <div class="form-row">
                    <div class="form-group">
                        <label><?= e(l('Kode MK', 'Course Code')) ?></label>
                        <input type="text" name="code" placeholder="e.g. IF302P" required>
                    </div>
                    <div class="form-group">
                        <label><?= e(l('SKS', 'Credits')) ?></label>
                        <input type="number" name="sks" min="1" max="4" value="1" required>
                    </div>
                </div>
                <div class="form-group">
                    <label><?= e(l('Nama Mata Kuliah Praktikum', 'Lab Course Name')) ?></label>
                    <input type="text" name="name" id="addCourseName" placeholder="e.g. Pemrograman Web" required>
                </div>
                <div class="form-group">
                    <label for="addCourseSingkatan"><?= e(l('Singkatan Repo GitHub', 'GitHub Repo Slug')) ?></label>
                    <input
                        type="text"
                        name="singkatan_repo"
                        id="addCourseSingkatan"
                        pattern="[a-z0-9]+"
                        maxlength="20"
                        placeholder="e.g. pemweb"
                        required
                        autocomplete="off"
                    >
                    <div class="field-hint">
                        <?= e(l('Hanya huruf kecil & angka tanpa spasi. Preview:', 'Lowercase letters & digits only. Preview:')) ?>
                        <code class="mono" id="addCourseRepoPreview">20262-pemweb-tugas2-230101002-KetutSumantre</code>
                    </div>
                </div>
                <div class="form-group">
                    <label><?= e(t('semester_label')) ?></label>
                    <select name="semester_id" required>
                        <?php foreach ($semesters as $sem): ?>
                            <option value="<?= (int)$sem['id'] ?>" <?= (int)$sem['id'] === ($selectedSem === 'all' ? $activeSemId : (int)$selectedSem) ? 'selected' : '' ?>>
                                <?= e($sem['name']) ?><?= (int)$sem['is_active'] === 1 ? ' (' . e(t('active')) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">+ <?= e(l('Tambah Mata Kuliah', 'Add Course')) ?></button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(l('Buat Kelas & Plotting Multi-Asprak', 'Create Class & Multi-Assistant Plotting')) ?></h3>
                <p><?= e(l('Pilih 1 atau lebih Asprak berdasarkan kecocokan Top Languages GitHub mereka.', 'Select 1 or more Lab Assistants guided by their GitHub Top Languages.')) ?></p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_class">
                <div class="form-group">
                    <label><?= e(l('Mata Kuliah', 'Course')) ?></label>
                    <select name="course_id" required>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= (int)$c['id'] ?>">[<?= e($c['semester_name']) ?>] <?= e($c['code']) ?> — <?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label><?= e(l('Nama Kelas / Kelompok', 'Class / Group Name')) ?></label>
                        <input type="text" name="class_name" placeholder="e.g. Class C - Morning" required>
                    </div>
                    <div class="form-group">
                        <label><?= e(l('Ruang Laboratorium', 'Lab Room')) ?></label>
                        <input type="text" name="room" placeholder="e.g. Network Lab 2" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label><?= e(l('Hari', 'Day')) ?></label>
                        <select name="schedule_day" required>
                            <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $d): ?>
                                <option value="<?= $d ?>"><?= $d ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><?= e(l('Jam Praktikum', 'Time Slot')) ?></label>
                        <input type="text" name="schedule_time" placeholder="10:00 - 12:00" required>
                    </div>
                </div>
                <div class="form-group">
                    <label><?= e(t('col_dosen')) ?></label>
                    <select name="dosen_id" required>
                        <?php foreach ($dosens as $d): ?>
                            <option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= e(l('Pilih Asprak / Aslab (Bisa lebih dari 1)', 'Select Lab Assistants (Multi-select allowed)')) ?></label>
                    <div class="asprak-check-list">
                        <?php foreach ($aspraks as $a): ?>
                            <label class="asprak-check-item">
                                <input type="checkbox" name="asprak_ids[]" value="<?= (int)$a['id'] ?>" style="width:auto;">
                                <?= render_avatar($a, 'avatar-xs') ?>
                                <span style="flex:1;min-width:0;">
                                    <strong><?= e($a['name']) ?></strong>
                                    <span class="text-xs text-muted">(<?= e($a['nim_nip']) ?>)</span>
                                </span>
                                <?= render_language_chips($a['github_top_languages'] ?? null) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">+ <?= e(l('Simpan Plotting Kelas', 'Save Class Plotting')) ?></button>
            </form>
        </div>
    </div>
</div>

<?php if ($editCourse): ?>
<?php
    $prefillSingkatan = trim((string)($editCourse['singkatan_repo'] ?? ''));
    if ($prefillSingkatan === '') {
        $prefillSingkatan = autoSingkatanMatkul((string)$editCourse['name']);
    }
?>
<div class="card" style="border-color:var(--accent);">
    <div class="card-header" style="background:var(--accent-soft);">
        <div>
            <h3><?= e(l('Edit Mata Kuliah', 'Edit Course')) ?>: <?= e($editCourse['code']) ?></h3>
            <p><?= e(l('Perbarui data mata kuliah dan singkatan repo GitHub organisasi.', 'Update course details and GitHub org repo slug.')) ?></p>
        </div>
        <a href="<?= e(app_url('admin/courses.php')) ?>" class="btn btn-outline btn-sm"><?= e(t('cancel')) ?></a>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_course">
            <input type="hidden" name="course_id" value="<?= (int)$editCourse['id'] ?>">
            <div class="form-row">
                <div class="form-group">
                    <label><?= e(l('Kode MK', 'Course Code')) ?></label>
                    <input type="text" name="code" value="<?= e($editCourse['code']) ?>" required>
                </div>
                <div class="form-group">
                    <label><?= e(l('SKS', 'Credits')) ?></label>
                    <input type="number" name="sks" min="1" max="4" value="<?= (int)$editCourse['sks'] ?>" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= e(l('Nama Mata Kuliah Praktikum', 'Lab Course Name')) ?></label>
                    <input type="text" name="name" id="editCourseName" value="<?= e($editCourse['name']) ?>" required>
                </div>
                <div class="form-group">
                    <label for="editCourseSingkatan"><?= e(l('Singkatan Repo GitHub', 'GitHub Repo Slug')) ?></label>
                    <input
                        type="text"
                        name="singkatan_repo"
                        id="editCourseSingkatan"
                        value="<?= e($prefillSingkatan) ?>"
                        pattern="[a-z0-9]+"
                        maxlength="20"
                        required
                        autocomplete="off"
                    >
                    <div class="field-hint">
                        <?= e(l('Preview:', 'Preview:')) ?>
                        <code class="mono" id="editCourseRepoPreview">20262-<?= e($prefillSingkatan) ?>-tugas2-230101002-KetutSumantre</code>
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label><?= e(t('semester_label')) ?></label>
                <select name="semester_id" required>
                    <?php foreach ($semesters as $sem): ?>
                        <option value="<?= (int)$sem['id'] ?>" <?= (int)$sem['id'] === (int)$editCourse['semester_id'] ? 'selected' : '' ?>>
                            <?= e($sem['name']) ?><?= (int)$sem['is_active'] === 1 ? ' (' . e(t('active')) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-accent"><?= e(t('save_changes')) ?></button>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header">
        <div>
            <h3><?= e(l('Daftar Mata Kuliah & Singkatan Repo GitHub', 'Courses & GitHub Repo Slugs')) ?></h3>
            <p><?= e(l('Format repo otomatis:', 'Auto repo format:')) ?> <code class="mono">&lt;ta&gt;-&lt;singkatan&gt;-&lt;modul&gt;-&lt;nim&gt;-&lt;NamaPascalCase&gt;</code></p>
        </div>
        <span class="badge badge-info"><?= count($courses) ?> MK</span>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(l('Kode', 'Code')) ?></th>
                    <th><?= e(l('Nama Mata Kuliah', 'Course Name')) ?></th>
                    <th><?= e(l('Singkatan Repo', 'Repo Slug')) ?></th>
                    <th><?= e(t('semester_label')) ?></th>
                    <th><?= e(t('actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($courses as $c): ?>
                    <?php
                        $cSlug = trim((string)($c['singkatan_repo'] ?? ''));
                        $isFallback = ($cSlug === '');
                        $displaySlug = $isFallback ? autoSingkatanMatkul((string)$c['name']) : $cSlug;
                    ?>
                    <tr>
                        <td class="font-bold mono"><?= e($c['code']) ?></td>
                        <td><?= e($c['name']) ?> <span class="text-xs text-muted">(<?= (int)$c['sks'] ?> SKS)</span></td>
                        <td>
                            <code class="mono" style="font-weight:700;color:var(--brand-navy);"><?= e($displaySlug) ?></code>
                            <?php if ($isFallback): ?>
                                <span class="badge badge-warning" style="margin-left:6px;">auto</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-xs text-muted"><?= e($c['semester_name']) ?></td>
                        <td>
                            <a href="?edit_course=<?= (int)$c['id'] ?>" class="btn btn-outline btn-sm"><?= e(t('edit')) ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$courses): ?>
                    <tr><td colspan="5" class="empty-state"><?= e(t('no_data')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($editAsprakClassId > 0): ?>
<div class="card" style="border-color:var(--accent);">
    <div class="card-header" style="background:var(--accent-soft);">
        <div>
            <h3><?= e(l('Atur Tim Multi-Asprak untuk Kelas', 'Manage Multi-Assistant Team for Class')) ?> #<?= $editAsprakClassId ?></h3>
            <p><?= e(l('Centang 1 atau lebih Asprak yang akan memegang kelas ini secara bersama-sama.', 'Check 1 or more assistants who will co-teach this class.')) ?></p>
        </div>
        <a href="<?= e(app_url('admin/courses.php')) ?>" class="btn btn-outline btn-sm"><?= e(t('cancel')) ?></a>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_class_aspraks">
            <input type="hidden" name="class_id" value="<?= $editAsprakClassId ?>">
            <div class="asprak-check-list mb-3">
                <?php foreach ($aspraks as $a): ?>
                    <label class="asprak-check-item">
                        <input type="checkbox" name="asprak_ids[]" value="<?= (int)$a['id'] ?>" <?= in_array((int)$a['id'], $editAsprakCurrentIds, true) ? 'checked' : '' ?> style="width:auto;">
                        <?= render_avatar($a, 'avatar-xs') ?>
                        <span style="flex:1;">
                            <strong><?= e($a['name']) ?></strong>
                            <span class="text-xs text-muted">(<?= e($a['nim_nip']) ?>)</span>
                        </span>
                        <?= render_language_chips($a['github_top_languages'] ?? null) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <button type="submit" class="btn btn-accent"><?= e(t('save_changes')) ?></button>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Daftar Kelas & Tim Asprak Laboratorium', 'Lab Classes & Assistant Teams')) ?></h3>
            <p><?= e(l('Setiap kelas mendukung lebih dari 1 Asprak/Aslab secara bersamaan.', 'Each class supports multiple Lab Assistants simultaneously.')) ?></p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('semester_label')) ?> &amp; <?= e(l('MK', 'Course')) ?></th>
                    <th><?= e(t('col_schedule_room')) ?></th>
                    <th><?= e(t('col_dosen')) ?></th>
                    <th><?= e(t('col_asprak')) ?> &amp; Top Languages</th>
                    <th><?= e(t('actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($classes as $cl): ?>
                    <?php $team = get_class_aspraks($pdo, (int)$cl['id']); ?>
                    <tr>
                        <td>
                            <span class="badge badge-neutral"><?= e($cl['semester_name']) ?></span>
                            <div class="font-bold mt-1"><?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?></div>
                        </td>
                        <td>
                            <div class="font-bold"><?= e($cl['class_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['room']) ?> &bull; <?= e($cl['schedule_day']) ?>, <?= e($cl['schedule_time']) ?></div>
                        </td>
                        <td><?= e($cl['dosen_name']) ?></td>
                        <td>
                            <div style="display:grid;gap:6px;">
                                <?php foreach ($team as $member): ?>
                                    <div class="user-inline flex-wrap">
                                        <?= render_avatar($member, 'avatar-xs') ?>
                                        <span class="text-sm font-bold"><?= e($member['name']) ?></span>
                                        <?= render_language_chips($member['github_top_languages'] ?? null) ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td>
                            <a href="?edit_asprak_class=<?= (int)$cl['id'] ?>" class="btn btn-outline btn-sm">Atur Asprak (<?= count($team) ?>)</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$classes): ?>
                    <tr><td colspan="5" class="empty-state">Belum ada kelas pada semester yang dipilih.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    var KNOWN = [
        ['pemrograman berorientasi objek', 'pbo'],
        ['algoritma dan struktur data', 'asd'],
        ['algoritma struktur data', 'asd'],
        ['algoritma dan pemrograman', 'alpro'],
        ['algoritma pemrograman', 'alpro'],
        ['pemrograman web', 'pemweb'],
        ['basis data', 'basdat'],
        ['jaringan komputer', 'jarkom'],
        ['sistem operasi', 'sisop'],
        ['rekayasa perangkat lunak', 'rpl'],
        ['kecerdasan buatan', 'ai'],
        ['machine learning', 'ml'],
        ['interaksi manusia dan komputer', 'imk'],
        ['struktur data', 'strukdat']
    ];
    var STOP = { praktikum:1, pengantar:1, lab:1, laboratorium:1, dan:1, di:1, ke:1, dari:1, of:1, and:1, the:1, untuk:1, dasar:1 };

    function suggestSlug(name) {
        var raw = (name || '').toLowerCase().trim();
        if (!raw) return '';
        for (var i = 0; i < KNOWN.length; i++) {
            if (raw.indexOf(KNOWN[i][0]) !== -1) return KNOWN[i][1];
        }
        var parts = raw.split(/[^a-z0-9]+/).filter(Boolean);
        var words = parts.filter(function (w) { return !STOP[w]; });
        if (!words.length) words = parts;
        if (!words.length) return '';
        var out = '';
        if (words.length === 1) {
            out = words[0].slice(0, 6);
        } else if (words.length === 2) {
            out = words[0].slice(0, 3) + words[1].slice(0, 3);
        } else {
            out = words.map(function (w) { return w[0]; }).join('');
        }
        return out.replace(/[^a-z0-9]/g, '').slice(0, 20);
    }

    function wirePair(nameId, slugId, previewId, autoOnEmpty) {
        var nameEl = document.getElementById(nameId);
        var slugEl = document.getElementById(slugId);
        var prevEl = document.getElementById(previewId);
        if (!slugEl) return;

        var manual = !autoOnEmpty || slugEl.value.trim() !== '';

        function updatePreview() {
            if (!prevEl) return;
            var val = slugEl.value.toLowerCase().replace(/[^a-z0-9]/g, '').slice(0, 20);
            prevEl.textContent = '20262-' + (val || '[singkatan]') + '-tugas2-230101002-KetutSumantre';
        }

        slugEl.addEventListener('input', function () {
            manual = true;
            var cleaned = slugEl.value.toLowerCase().replace(/[^a-z0-9]/g, '').slice(0, 20);
            if (slugEl.value !== cleaned) slugEl.value = cleaned;
            updatePreview();
        });

        if (nameEl) {
            nameEl.addEventListener('input', function () {
                if (!manual) {
                    slugEl.value = suggestSlug(nameEl.value);
                    updatePreview();
                }
            });
        }

        updatePreview();
    }

    wirePair('addCourseName', 'addCourseSingkatan', 'addCourseRepoPreview', true);
    wirePair('editCourseName', 'editCourseSingkatan', 'editCourseRepoPreview', false);
})();
</script>

<?php render_footer(); ?>
