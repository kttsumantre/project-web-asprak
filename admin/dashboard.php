<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('admin');
$pdo = get_db();

$counts = [
    'dosen'     => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'dosen' AND is_active = 1")->fetchColumn(),
    'asprak'    => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'asprak' AND is_active = 1")->fetchColumn(),
    'praktikan' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'praktikan' AND is_active = 1")->fetchColumn(),
    'classes'   => (int)$pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn(),
];

$classes = $pdo->query(
    'SELECT cl.*, co.code AS course_code, co.name AS course_name,
            d.name AS dosen_name, a.name AS asprak_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id) AS total_praktikan,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.validation_status = "approved") AS approved_count
     FROM classes cl
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users d ON d.id = cl.dosen_id
     INNER JOIN users a ON a.id = cl.asprak_id
     ORDER BY cl.id DESC'
)->fetchAll();

$recentSessions = $pdo->query(
    'SELECT s.*, cl.class_name, co.code AS course_code, u.name AS asprak_name
     FROM sessions s
     INNER JOIN classes cl ON cl.id = s.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users u ON u.id = s.created_by
     ORDER BY s.id DESC LIMIT 6'
)->fetchAll();

render_header('Dashboard Admin Laboratorium', $user, 'admin/dashboard.php');
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Kelas Praktikum Aktif</span>
            <span class="stat-icon indigo">KL</span>
        </div>
        <div class="stat-value"><?= $counts['classes'] ?></div>
        <div class="stat-sub">Terjadwal pada semester aktif</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Dosen Pengampu</span>
            <span class="stat-icon emerald">DS</span>
        </div>
        <div class="stat-value"><?= $counts['dosen'] ?></div>
        <div class="stat-sub">Akun dosen aktif</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Asprak / Aslab</span>
            <span class="stat-icon amber">AS</span>
        </div>
        <div class="stat-value"><?= $counts['asprak'] ?></div>
        <div class="stat-sub">Asisten bertugas di lab</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Mahasiswa Praktikan</span>
            <span class="stat-icon sky">PR</span>
        </div>
        <div class="stat-value"><?= $counts['praktikan'] ?></div>
        <div class="stat-sub">Peserta praktikum terdaftar</div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Ringkasan Kelas &amp; Plotting Laboratorium</h3>
            <p>Pantau pembagian Dosen, Asprak, jadwal ruangan, dan progres validasi nilai akhir.</p>
        </div>
        <div class="flex gap-2">
            <a href="<?= e(app_url('admin/courses.php')) ?>" class="btn btn-primary btn-sm">+ Kelola Kelas</a>
            <a href="<?= e(app_url('admin/enrollments.php')) ?>" class="btn btn-outline btn-sm">Rekap &amp; Export</a>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Mata Kuliah &amp; Kelas</th>
                    <th>Jadwal &amp; Lab</th>
                    <th>Dosen Pengampu</th>
                    <th>Asprak / Aslab</th>
                    <th>Peserta</th>
                    <th>Validasi Nilai</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($classes as $cl): ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['class_name']) ?></div>
                        </td>
                        <td>
                            <div><?= e($cl['schedule_day']) ?>, <?= e($cl['schedule_time']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['room']) ?></div>
                        </td>
                        <td><?= e($cl['dosen_name']) ?></td>
                        <td><span class="badge badge-asprak"><?= e($cl['asprak_name']) ?></span></td>
                        <td><strong><?= (int)$cl['total_praktikan'] ?></strong> mhs</td>
                        <td>
                            <span class="badge <?= (int)$cl['approved_count'] === (int)$cl['total_praktikan'] && (int)$cl['total_praktikan'] > 0 ? 'badge-success' : 'badge-info' ?>">
                                <?= (int)$cl['approved_count'] ?> / <?= (int)$cl['total_praktikan'] ?> Tervalidasi
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$classes): ?>
                    <tr><td colspan="6" class="empty-state">Belum ada kelas praktikum terdaftar.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Berita Acara Praktikum (BAP) Asprak Terbaru</h3>
            <p>Log pertemuan jaga lab untuk monitoring pelaksanaan praktikum &amp; rekap honor/sertifikat Asprak.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Kelas</th>
                    <th>Asprak</th>
                    <th>Ringkasan BAP</th>
                    <th>Status Verifikasi Dosen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentSessions as $ses): ?>
                    <tr>
                        <td><?= e($ses['session_date']) ?></td>
                        <td>
                            <strong><?= e($ses['course_code']) ?></strong>
                            <div class="text-xs text-muted"><?= e($ses['class_name']) ?></div>
                        </td>
                        <td><?= e($ses['asprak_name']) ?></td>
                        <td><?= e($ses['bap_summary'] ?: 'Belum diisi') ?></td>
                        <td>
                            <?php if ($ses['bap_status'] === 'verified'): ?>
                                <span class="badge badge-success">Terverifikasi Dosen</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Menunggu Verifikasi</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$recentSessions): ?>
                    <tr><td colspan="5" class="empty-state">Belum ada sesi praktikum tercatat.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
