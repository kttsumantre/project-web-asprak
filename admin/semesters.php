<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = require_role('admin');
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_semester') {
        $year = trim((string)($_POST['academic_year'] ?? ''));
        $term = in_array($_POST['term'] ?? '', ['Ganjil', 'Genap'], true) ? (string)$_POST['term'] : 'Ganjil';
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '' && $year !== '') {
            $name = $term . ' ' . $year;
        }
        $setActive = isset($_POST['set_active']) ? 1 : 0;

        if ($name === '') {
            set_flash('error', 'Nama semester atau tahun ajaran wajib diisi.');
        } else {
            if ($setActive === 1) {
                $pdo->exec('UPDATE semesters SET is_active = 0');
            }
            $stmt = $pdo->prepare('INSERT INTO semesters (name, academic_year, term, is_active) VALUES (?, ?, ?, ?)');
            $stmt->execute([$name, $year, $term, $setActive]);
            if ($setActive === 1) {
                $_SESSION['selected_semester_id'] = (int)$pdo->lastInsertId();
            }
            set_flash('success', t('semesters_created', ['name' => $name]));
        }
        redirect('admin/semesters.php');
    }

    if ($action === 'update_semester') {
        $semId = (int)($_POST['semester_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $year = trim((string)($_POST['academic_year'] ?? ''));
        $term = in_array($_POST['term'] ?? '', ['Ganjil', 'Genap'], true) ? (string)$_POST['term'] : 'Ganjil';
        if ($semId > 0 && $name !== '') {
            $pdo->prepare('UPDATE semesters SET name = ?, academic_year = ?, term = ? WHERE id = ?')
                ->execute([$name, $year, $term, $semId]);
            set_flash('success', t('semesters_updated'));
        }
        redirect('admin/semesters.php');
    }

    if ($action === 'activate_semester') {
        $semId = (int)($_POST['semester_id'] ?? 0);
        if ($semId > 0) {
            $st = $pdo->prepare('SELECT name FROM semesters WHERE id = ?');
            $st->execute([$semId]);
            $sName = (string)$st->fetchColumn();
            if ($sName !== '') {
                $pdo->exec('UPDATE semesters SET is_active = 0');
                $pdo->prepare('UPDATE semesters SET is_active = 1 WHERE id = ?')->execute([$semId]);
                $_SESSION['selected_semester_id'] = $semId;
                set_flash('success', t('semesters_activated', ['name' => $sName]));
            }
        }
        redirect('admin/semesters.php');
    }
}

$semesters = $pdo->query(
    'SELECT s.*,
            (SELECT COUNT(*) FROM courses c WHERE c.semester_id = s.id) AS total_courses,
            (SELECT COUNT(*) FROM classes cl INNER JOIN courses c ON c.id = cl.course_id WHERE c.semester_id = s.id) AS total_classes,
            (SELECT COUNT(*) FROM sessions ses INNER JOIN classes cl ON cl.id = ses.class_id INNER JOIN courses c ON c.id = cl.course_id WHERE c.semester_id = s.id) AS total_sessions
     FROM semesters s
     ORDER BY s.is_active DESC, s.id DESC'
)->fetchAll();

render_header(
    t('semesters_title'),
    $user,
    'admin/semesters.php',
    t('semesters_subtitle')
);
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('semesters_add')) ?></h3>
                <p><?= e(t('semesters_add_sub')) ?></p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_semester">
                <div class="form-row">
                    <div class="form-group">
                        <label><?= e(t('semesters_year_label')) ?></label>
                        <input type="text" name="academic_year" placeholder="2026/2027" required>
                    </div>
                    <div class="form-group">
                        <label><?= e(t('semesters_term_label')) ?></label>
                        <select name="term" required>
                            <option value="Ganjil"><?= e(t('semesters_term_odd')) ?></option>
                            <option value="Genap"><?= e(t('semesters_term_even')) ?></option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label><?= e(t('semesters_name_label')) ?></label>
                    <input type="text" name="name" placeholder="<?= e(l('Kosongkan untuk otomatis, mis. Genap 2026/2027', 'Leave blank to auto-generate, e.g. Even 2026/2027')) ?>">
                </div>
                <div class="form-group">
                    <label class="flex items-center gap-2" style="cursor:pointer;">
                        <input type="checkbox" name="set_active" value="1" style="width:auto;">
                        <span><?= e(t('semesters_set_active_chk')) ?></span>
                    </label>
                </div>
                <button type="submit" class="btn btn-primary">+ <?= e(t('save')) ?></button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(l('Catatan Penyimpanan Jangka Panjang', 'Long-Term Archive Notes')) ?></h3>
                <p><?= e(l('Bagaimana Global Semester Switcher & Portofolio Asprak bekerja.', 'How the Global Semester Switcher & Assistant Portfolio preserve history.')) ?></p>
            </div>
        </div>
        <div class="card-body">
            <div class="feature-list">
                <div class="feature-item">
                    <span class="feature-num">1</span>
                    <div>
                        <strong><?= e(l('Riwayat Aman Lintas Tahun Ajaran', 'Safe Multi-Year Archiving')) ?></strong>
                        <span><?= e(l('Mengaktifkan semester baru tidak menghapus kelas, absensi, nilai, atau BAP semester lama.', 'Activating a new semester preserves all historical classes, attendance, grades, and session logs.')) ?></span>
                    </div>
                </div>
                <div class="feature-item">
                    <span class="feature-num">2</span>
                    <div>
                        <strong><?= e(l('Global Semester Switcher di Header', 'Global Semester Switcher in Top Bar')) ?></strong>
                        <span><?= e(l('Gunakan dropdown semester di pojok kanan atas untuk meninjau arsip semester lama atau memilih "Semua Semester".', 'Use the top-right semester dropdown to inspect archived terms or select "All Semesters".')) ?></span>
                    </div>
                </div>
                <div class="feature-item">
                    <span class="feature-num">3</span>
                    <div>
                        <strong><?= e(l('Akumulasi Portofolio Asprak', 'Cumulative Assistant Portfolio')) ?></strong>
                        <span><?= e(l('Kartu Portofolio Asprak otomatis mengakumulasi seluruh sesi & praktikan lintas semester.', 'Assistant Teaching Portfolio cards automatically accumulate sessions & mentored students across terms.')) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('semesters_list_title')) ?> (<?= count($semesters) ?>)</h3>
            <p><?= e(t('semesters_list_sub')) ?></p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('semester_label')) ?></th>
                    <th><?= e(l('Statistik Data', 'Statistics')) ?></th>
                    <th><?= e(t('status')) ?></th>
                    <th><?= e(t('actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($semesters as $sem): ?>
                    <tr>
                        <td>
                            <form method="POST" class="flex items-center gap-2 flex-wrap">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_semester">
                                <input type="hidden" name="semester_id" value="<?= (int)$sem['id'] ?>">
                                <input type="text" name="name" value="<?= e($sem['name']) ?>" style="width:190px;padding:6px 8px;font-size:13px;" required>
                                <input type="text" name="academic_year" value="<?= e($sem['academic_year']) ?>" placeholder="2026/2027" style="width:105px;padding:6px 8px;font-size:12px;">
                                <select name="term" style="width:95px;padding:6px 8px;font-size:12px;">
                                    <option value="Ganjil" <?= ($sem['term'] ?? '') === 'Ganjil' ? 'selected' : '' ?>>Ganjil</option>
                                    <option value="Genap" <?= ($sem['term'] ?? '') === 'Genap' ? 'selected' : '' ?>>Genap</option>
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm"><?= e(t('save')) ?></button>
                            </form>
                        </td>
                        <td class="text-sm">
                            <strong><?= (int)$sem['total_courses'] ?></strong> MK &bull;
                            <strong><?= (int)$sem['total_classes'] ?></strong> kelas &bull;
                            <strong><?= (int)$sem['total_sessions'] ?></strong> sesi
                        </td>
                        <td>
                            <?php if ((int)$sem['is_active'] === 1): ?>
                                <span class="badge badge-success"><?= e(t('semesters_currently_active')) ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral">Arsip</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int)$sem['is_active'] !== 1): ?>
                                <form method="POST">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="activate_semester">
                                    <input type="hidden" name="semester_id" value="<?= (int)$sem['id'] ?>">
                                    <button type="submit" class="btn btn-accent btn-sm"><?= e(t('semesters_set_active')) ?></button>
                                </form>
                            <?php else: ?>
                                <span class="text-xs text-muted">Sedang Aktif</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
