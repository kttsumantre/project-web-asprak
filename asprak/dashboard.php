<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('asprak');
$pdo = get_db();
$asprakId = (int)$user['id'];

$stmtClasses = $pdo->prepare(
    'SELECT cl.*, co.code AS course_code, co.name AS course_name, d.name AS dosen_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id) AS total_students,
            (SELECT COUNT(*) FROM submissions s INNER JOIN modules m ON m.id = s.module_id WHERE m.class_id = cl.id AND s.status = "submitted") AS ungraded_reports,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.validation_status = "revision") AS revision_needed
     FROM classes cl
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users d ON d.id = cl.dosen_id
     WHERE cl.asprak_id = ?
     ORDER BY cl.id ASC'
);
$stmtClasses->execute([$asprakId]);
$classes = $stmtClasses->fetchAll();

$ungradedTotal = array_sum(array_column($classes, 'ungraded_reports'));
$revisionTotal = array_sum(array_column($classes, 'revision_needed'));
$stmtBapCount = $pdo->prepare('SELECT COUNT(*) FROM sessions WHERE created_by = ?');
$stmtBapCount->execute([$asprakId]);
$totalSessions = (int)$stmtBapCount->fetchColumn();

$stmtPending = $pdo->prepare(
    'SELECT s.*, m.title AS module_title, m.meeting_no, cl.id AS class_id, cl.class_name, co.code AS course_code, u.nim_nip, u.name AS student_name
     FROM submissions s
     INNER JOIN modules m ON m.id = s.module_id
     INNER JOIN classes cl ON cl.id = m.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users u ON u.id = s.praktikan_id
     WHERE cl.asprak_id = ? AND s.status = "submitted"
     ORDER BY s.submitted_at ASC LIMIT 8'
);
$stmtPending->execute([$asprakId]);
$pendingSubmissions = $stmtPending->fetchAll();

render_header('Dashboard Asprak / Aslab', $user, 'asprak/dashboard.php');
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Kelas Didampingi</span>
            <span class="stat-icon amber">KL</span>
        </div>
        <div class="stat-value"><?= count($classes) ?></div>
        <div class="stat-sub">Penugasan semester aktif</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Laporan Belum Dinilai</span>
            <span class="stat-icon indigo">LP</span>
        </div>
        <div class="stat-value"><?= $ungradedTotal ?></div>
        <div class="stat-sub">Menunggu koreksi &amp; feedback</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Sesi Jaga Lab (BAP)</span>
            <span class="stat-icon emerald">BA</span>
        </div>
        <div class="stat-value"><?= $totalSessions ?></div>
        <div class="stat-sub">Total pertemuan tercatat</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Revisi dari Dosen</span>
            <span class="stat-icon sky">RV</span>
        </div>
        <div class="stat-value"><?= $revisionTotal ?></div>
        <div class="stat-sub">Nilai perlu ditinjau ulang</div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Jadwal Kelas Praktikum Anda</h3>
            <p>Kelola presensi token, isi berita acara, dan nilai laporan praktikan di setiap kelas.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Mata Kuliah &amp; Kelas</th>
                    <th>Jadwal &amp; Ruang Lab</th>
                    <th>Dosen Pengampu</th>
                    <th>Antrean Laporan</th>
                    <th>Aksi Cepat</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($classes as $cl): ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['class_name']) ?> (<?= (int)$cl['total_students'] ?> praktikan)</div>
                        </td>
                        <td>
                            <div><?= e($cl['schedule_day']) ?>, <?= e($cl['schedule_time']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['room']) ?></div>
                        </td>
                        <td><?= e($cl['dosen_name']) ?></td>
                        <td>
                            <?php if ((int)$cl['ungraded_reports'] > 0): ?>
                                <span class="badge badge-warning"><?= (int)$cl['ungraded_reports'] ?> Belum Dinilai</span>
                            <?php else: ?>
                                <span class="badge badge-success">Semua Terkoreksi</span>
                            <?php endif; ?>
                        </td>
                        <td class="flex gap-2 flex-wrap">
                            <a href="<?= e(app_url('asprak/sessions.php?class_id=' . (int)$cl['id'])) ?>" class="btn btn-outline btn-sm">Presensi &amp; BAP</a>
                            <a href="<?= e(app_url('asprak/grading.php?class_id=' . (int)$cl['id'])) ?>" class="btn btn-primary btn-sm">Koreksi &amp; Nilai</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Antrean Laporan Praktikan Menunggu Koreksi</h3>
            <p>Klik tombol Koreksi untuk mengunduh laporan dan memberikan nilai beserta komentar.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Praktikan</th>
                    <th>Kelas &amp; Modul</th>
                    <th>File Laporan</th>
                    <th>Waktu Unggah</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pendingSubmissions as $sub): ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($sub['student_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($sub['nim_nip']) ?></div>
                        </td>
                        <td>
                            <strong><?= e($sub['course_code']) ?></strong> — <?= e($sub['module_title']) ?>
                            <div class="text-xs text-muted"><?= e($sub['class_name']) ?></div>
                        </td>
                        <td>
                            <a class="btn btn-outline btn-sm" href="<?= e(app_url('download.php?type=submission&id=' . (int)$sub['id'])) ?>">Unduh: <?= e($sub['original_filename']) ?></a>
                        </td>
                        <td class="text-sm"><?= e($sub['submitted_at']) ?></td>
                        <td>
                            <a href="<?= e(app_url('asprak/grading.php?class_id=' . (int)$sub['class_id'] . '&module_id=' . (int)$sub['module_id'])) ?>" class="btn btn-primary btn-sm">Koreksi Sekarang</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$pendingSubmissions): ?>
                    <tr><td colspan="5" class="empty-state">Tidak ada laporan yang menunggu koreksi saat ini.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
