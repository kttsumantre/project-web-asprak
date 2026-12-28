<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('dosen');
$pdo = get_db();
$dosenId = (int)$user['id'];

$stmtClasses = $pdo->prepare(
    'SELECT cl.*, co.code AS course_code, co.name AS course_name
     FROM classes cl
     INNER JOIN courses co ON co.id = cl.course_id
     WHERE cl.dosen_id = ?
     ORDER BY cl.id ASC'
);
$stmtClasses->execute([$dosenId]);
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

        if ($title === '') {
            set_flash('error', 'Judul modul praktikum wajib diisi.');
            redirect('dosen/modules.php?class_id=' . $selectedClassId);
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

        $stmt = $pdo->prepare('INSERT INTO modules (class_id, meeting_no, title, description, file_path, original_filename, deadline, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$selectedClassId, $meetingNo, $title, $desc, $filePath, $origName, $deadline !== '' ? str_replace('T', ' ', $deadline) : null, $dosenId]);
        set_flash('success', 'Modul praktikum baru berhasil ditambahkan.');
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

render_header('Modul Praktikum & Bobot Penilaian', $user, 'dosen/modules.php');
?>

<div class="card">
    <div class="card-body">
        <form method="GET" class="flex items-center gap-3 flex-wrap">
            <label style="margin:0;">Pilih Kelas Praktikum:</label>
            <select name="class_id" onchange="this.form.submit()" style="max-width:420px;">
                <?php foreach ($classes as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $selectedClassId ? 'selected' : '' ?>>
                        <?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?> (<?= e($cl['class_name']) ?>)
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
                <h3>Komposisi Bobot Nilai Akhir</h3>
                <p>Total bobot 4 komponen harus berjumlah <strong>100%</strong>.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_weights">
                <div class="form-row">
                    <div class="form-group">
                        <label>Bobot Pretest (%)</label>
                        <input type="number" name="weight_pretest" min="0" max="100" value="<?= (int)$selectedClass['weight_pretest'] ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Bobot Praktikum / Keaktifan (%)</label>
                        <input type="number" name="weight_practice" min="0" max="100" value="<?= (int)$selectedClass['weight_practice'] ?>" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Bobot Laporan Mingguan (%)</label>
                        <input type="number" name="weight_report" min="0" max="100" value="<?= (int)$selectedClass['weight_report'] ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Bobot Responsi / UAP (%)</label>
                        <input type="number" name="weight_responsi" min="0" max="100" value="<?= (int)$selectedClass['weight_responsi'] ?>" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Simpan Bobot &amp; Hitung Ulang Nilai</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3>Tambah Modul &amp; Slot Laporan</h3>
                <p>Unggah file panduan modul (PDF/DOCX/TXT/ZIP) dan tentukan batas waktu laporan.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_module">
                <div class="form-row">
                    <div class="form-group">
                        <label>Pertemuan Ke-</label>
                        <input type="number" name="meeting_no" min="1" max="16" value="<?= count($modules) + 1 ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Batas Waktu Laporan</label>
                        <input type="datetime-local" name="deadline">
                    </div>
                </div>
                <div class="form-group">
                    <label>Judul Modul</label>
                    <input type="text" name="title" placeholder="mis. Modul 3: Koneksi Database PDO & CRUD" required>
                </div>
                <div class="form-group">
                    <label>Deskripsi / Instruksi Tugas</label>
                    <textarea name="description" placeholder="Jelaskan capaian praktikum dan format laporan yang diminta..."></textarea>
                </div>
                <div class="form-group">
                    <label>File Materi Modul (Opsional, max 10 MB)</label>
                    <input type="file" name="module_file">
                </div>
                <button type="submit" class="btn btn-primary">+ Publikasikan Modul</button>
            </form>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Daftar Modul — <?= e($selectedClass['course_code']) ?> (<?= e($selectedClass['class_name']) ?>)</h3>
            <p>Progres pengumpulan laporan dan pengoreksian oleh Asprak.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Pertemuan</th>
                    <th>Judul &amp; Deskripsi Modul</th>
                    <th>File Materi</th>
                    <th>Deadline Laporan</th>
                    <th>Progres Laporan</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($modules as $m): ?>
                    <tr>
                        <td><span class="badge badge-neutral">Pertemuan <?= (int)$m['meeting_no'] ?></span></td>
                        <td>
                            <div class="font-bold"><?= e($m['title']) ?></div>
                            <div class="text-xs text-muted"><?= e($m['description']) ?></div>
                        </td>
                        <td>
                            <?php if (!empty($m['file_path'])): ?>
                                <a class="btn btn-outline btn-sm" href="<?= e(app_url('download.php?type=module&id=' . (int)$m['id'])) ?>">Unduh Materi</a>
                            <?php else: ?>
                                <span class="text-xs text-muted">Tidak ada lampiran</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-sm"><?= e($m['deadline'] ?: '-') ?></td>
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
<?php endif; ?>

<?php render_footer(); ?>
