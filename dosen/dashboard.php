<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('dosen');
$pdo = get_db();
$dosenId = (int)$user['id'];

$stmtClasses = $pdo->prepare(
    'SELECT cl.*, co.code AS course_code, co.name AS course_name, a.name AS asprak_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id) AS total_students,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.validation_status = "submitted") AS waiting_validation,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.validation_status = "approved") AS approved_count,
            (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id AND s.bap_status = "pending") AS pending_bap
     FROM classes cl
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users a ON a.id = cl.asprak_id
     WHERE cl.dosen_id = ?
     ORDER BY cl.id DESC'
);
$stmtClasses->execute([$dosenId]);
$classes = $stmtClasses->fetchAll();

$totalStudents = array_sum(array_column($classes, 'total_students'));
$waitingValidation = array_sum(array_column($classes, 'waiting_validation'));
$pendingBap = array_sum(array_column($classes, 'pending_bap'));

render_header('Dashboard Dosen Pengampu', $user, 'dosen/dashboard.php');
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Kelas Diampu</span>
            <span class="stat-icon emerald">KL</span>
        </div>
        <div class="stat-value"><?= count($classes) ?></div>
        <div class="stat-sub">Mata kuliah praktikum aktif</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Total Praktikan</span>
            <span class="stat-icon sky">MH</span>
        </div>
        <div class="stat-value"><?= $totalStudents ?></div>
        <div class="stat-sub">Mahasiswa di seluruh kelas Anda</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Menunggu Validasi Nilai</span>
            <span class="stat-icon indigo">VL</span>
        </div>
        <div class="stat-value"><?= $waitingValidation ?></div>
        <div class="stat-sub">Pengajuan nilai dari Asprak</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">BAP Belum Diverifikasi</span>
            <span class="stat-icon amber">BA</span>
        </div>
        <div class="stat-value"><?= $pendingBap ?></div>
        <div class="stat-sub">Log pertemuan jaga Asprak</div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Monitoring Kelas Praktikum Anda</h3>
            <p>Pantau kesiapan modul, bobot penilaian, serta status validasi nilai per kelas.</p>
        </div>
        <div class="flex gap-2">
            <a href="<?= e(app_url('dosen/modules.php')) ?>" class="btn btn-outline btn-sm">Atur Modul &amp; Bobot</a>
            <a href="<?= e(app_url('dosen/validation.php')) ?>" class="btn btn-primary btn-sm">Validasi Nilai &amp; BAP</a>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Mata Kuliah &amp; Kelas</th>
                    <th>Jadwal &amp; Lab</th>
                    <th>Asprak / Aslab</th>
                    <th>Bobot Penilaian</th>
                    <th>Status Validasi</th>
                    <th>Aksi</th>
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
                        <td><span class="badge badge-asprak"><?= e($cl['asprak_name']) ?></span></td>
                        <td class="text-xs">
                            Pre <?= (int)$cl['weight_pretest'] ?>% &bull;
                            Prak <?= (int)$cl['weight_practice'] ?>% &bull;
                            Lap <?= (int)$cl['weight_report'] ?>% &bull;
                            Resp <?= (int)$cl['weight_responsi'] ?>%
                        </td>
                        <td>
                            <span class="badge badge-success"><?= (int)$cl['approved_count'] ?> Disetujui</span>
                            <?php if ((int)$cl['waiting_validation'] > 0): ?>
                                <span class="badge badge-info"><?= (int)$cl['waiting_validation'] ?> Menunggu</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?= e(app_url('dosen/validation.php?class_id=' . (int)$cl['id'])) ?>" class="btn btn-primary btn-sm">Tinjau Nilai</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$classes): ?>
                    <tr><td colspan="6" class="empty-state">Anda belum di-plotting pada kelas praktikum mana pun.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
