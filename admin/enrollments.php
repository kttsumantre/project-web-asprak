<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('admin');
$pdo = get_db();

// Export CSV Rekap Nilai Akhir
if (($_GET['export'] ?? '') === 'grades_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rekap_nilai_praktikum_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Kode MK', 'Mata Kuliah', 'Kelas', 'NIM', 'Nama Praktikan', 'Responsi', 'Nilai Akhir', 'Huruf', 'Status Validasi']);
    $rows = $pdo->query(
        'SELECT co.code, co.name AS course_name, cl.class_name, u.nim_nip, u.name AS student_name,
                e.responsi_score, e.final_score, e.final_grade, e.validation_status
         FROM enrollments e
         INNER JOIN classes cl ON cl.id = e.class_id
         INNER JOIN courses co ON co.id = cl.course_id
         INNER JOIN users u ON u.id = e.praktikan_id
         ORDER BY co.code, cl.class_name, u.nim_nip'
    )->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['code'], $r['course_name'], $r['class_name'], $r['nim_nip'], $r['student_name'],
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'enroll_student') {
        $classId = (int)($_POST['class_id'] ?? 0);
        $praktikanId = (int)($_POST['praktikan_id'] ?? 0);
        if ($classId > 0 && $praktikanId > 0) {
            try {
                $pdo->prepare('INSERT INTO enrollments (class_id, praktikan_id) VALUES (?, ?)')->execute([$classId, $praktikanId]);
                set_flash('success', 'Praktikan berhasil didaftarkan ke kelas.');
            } catch (PDOException $e) {
                set_flash('error', 'Praktikan tersebut sudah terdaftar pada kelas yang dipilih.');
            }
        }
        redirect('admin/enrollments.php');
    }
}

$classes = $pdo->query(
    'SELECT cl.id, cl.class_name, co.code, co.name AS course_name
     FROM classes cl INNER JOIN courses co ON co.id = cl.course_id ORDER BY co.code, cl.class_name'
)->fetchAll();

$praktikans = $pdo->query("SELECT id, nim_nip, name FROM users WHERE role = 'praktikan' AND is_active = 1 ORDER BY nim_nip ASC")->fetchAll();

$enrollments = $pdo->query(
    'SELECT e.*, cl.class_name, co.code AS course_code, co.name AS course_name, u.nim_nip, u.name AS student_name
     FROM enrollments e
     INNER JOIN classes cl ON cl.id = e.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users u ON u.id = e.praktikan_id
     ORDER BY co.code, cl.class_name, u.nim_nip'
)->fetchAll();

$asprakLogs = $pdo->query(
    'SELECT u.nim_nip, u.name,
            COUNT(s.id) AS total_sessions,
            SUM(CASE WHEN s.bap_status = "verified" THEN 1 ELSE 0 END) AS verified_sessions
     FROM users u
     LEFT JOIN sessions s ON s.created_by = u.id
     WHERE u.role = "asprak"
     GROUP BY u.id
     ORDER BY total_sessions DESC, u.name ASC'
)->fetchAll();

render_header('Plotting Peserta Praktikan & Rekapitulasi', $user, 'admin/enrollments.php');
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Daftarkan Praktikan ke Kelas</h3>
                <p>Assign mahasiswa praktikan ke kelas praktikum yang tersedia.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="enroll_student">
                <div class="form-group">
                    <label>Pilih Kelas Praktikum</label>
                    <select name="class_id" required>
                        <?php foreach ($classes as $cl): ?>
                            <option value="<?= (int)$cl['id'] ?>"><?= e($cl['code']) ?> — <?= e($cl['course_name']) ?> (<?= e($cl['class_name']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Pilih Mahasiswa Praktikan</label>
                    <select name="praktikan_id" required>
                        <?php foreach ($praktikans as $p): ?>
                            <option value="<?= (int)$p['id'] ?>"><?= e($p['nim_nip']) ?> — <?= e($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">+ Masukkan ke Kelas</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3>Rekap Kehadiran / Log Mengajar Asprak</h3>
                <p>Dasar pencatatan kinerja, sertifikat, &amp; insentif Asprak.</p>
            </div>
            <a href="?export=asprak_csv" class="btn btn-outline btn-sm">Export CSV Asprak</a>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama Asprak</th>
                        <th>Total Sesi</th>
                        <th>BAP Terverifikasi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($asprakLogs as $log): ?>
                        <tr>
                            <td class="font-bold"><?= e($log['nim_nip']) ?></td>
                            <td><?= e($log['name']) ?></td>
                            <td><strong><?= (int)$log['total_sessions'] ?></strong> pertemuan</td>
                            <td><span class="badge badge-success"><?= (int)($log['verified_sessions'] ?? 0) ?> terverifikasi</span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Rekap Peserta &amp; Status Nilai Akhir Praktikum</h3>
            <p>Unduh rekap CSV untuk pelaporan ke bagian akademik.</p>
        </div>
        <a href="?export=grades_csv" class="btn btn-success btn-sm">Export CSV Rekap Nilai</a>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Kelas</th>
                    <th>NIM</th>
                    <th>Nama Praktikan</th>
                    <th>Responsi</th>
                    <th>Nilai Akhir</th>
                    <th>Huruf</th>
                    <th>Status Validasi Dosen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($enrollments as $en): ?>
                    <tr>
                        <td>
                            <strong><?= e($en['course_code']) ?></strong>
                            <div class="text-xs text-muted"><?= e($en['class_name']) ?></div>
                        </td>
                        <td><?= e($en['nim_nip']) ?></td>
                        <td class="font-bold"><?= e($en['student_name']) ?></td>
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
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
