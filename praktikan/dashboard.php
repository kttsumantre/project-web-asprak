<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];

$stmtClasses = $pdo->prepare(
    'SELECT e.*, cl.class_name, cl.room, cl.schedule_day, cl.schedule_time,
            co.code AS course_code, co.name AS course_name,
            d.name AS dosen_name, a.name AS asprak_name,
            (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id) AS total_sessions,
            (SELECT COUNT(*) FROM attendances att INNER JOIN sessions s ON s.id = att.session_id WHERE s.class_id = cl.id AND att.praktikan_id = e.praktikan_id AND att.status = "hadir") AS hadir_count,
            (SELECT COUNT(*) FROM modules m WHERE m.class_id = cl.id) AS total_modules,
            (SELECT COUNT(*) FROM submissions sub INNER JOIN modules m ON m.id = sub.module_id WHERE m.class_id = cl.id AND sub.praktikan_id = e.praktikan_id) AS submitted_modules
     FROM enrollments e
     INNER JOIN classes cl ON cl.id = e.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users d ON d.id = cl.dosen_id
     INNER JOIN users a ON a.id = cl.asprak_id
     WHERE e.praktikan_id = ?
     ORDER BY co.code ASC'
);
$stmtClasses->execute([$praktikanId]);
$myClasses = $stmtClasses->fetchAll();

$totalSessions = array_sum(array_column($myClasses, 'total_sessions'));
$totalHadir = array_sum(array_column($myClasses, 'hadir_count'));
$attendancePct = $totalSessions > 0 ? round(($totalHadir / $totalSessions) * 100) : 100;

$totalModules = array_sum(array_column($myClasses, 'total_modules'));
$submittedModules = array_sum(array_column($myClasses, 'submitted_modules'));
$approvedGrades = count(array_filter($myClasses, fn($c) => $c['validation_status'] === 'approved'));

// Cek sesi presensi yang sedang terbuka
$stmtOpen = $pdo->prepare(
    'SELECT s.id, s.session_date, cl.class_name, co.code AS course_code, m.title AS module_title,
            (SELECT status FROM attendances a WHERE a.session_id = s.id AND a.praktikan_id = ?) AS my_status
     FROM sessions s
     INNER JOIN classes cl ON cl.id = s.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN enrollments e ON e.class_id = cl.id AND e.praktikan_id = ?
     LEFT JOIN modules m ON m.id = s.module_id
     WHERE s.is_open = 1
     ORDER BY s.id DESC'
);
$stmtOpen->execute([$praktikanId, $praktikanId]);
$openSessions = $stmtOpen->fetchAll();

render_header('Dashboard Praktikan (Mahasiswa)', $user, 'praktikan/dashboard.php');
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Kelas Praktikum</span>
            <span class="stat-icon sky">KL</span>
        </div>
        <div class="stat-value"><?= count($myClasses) ?></div>
        <div class="stat-sub">Diikuti semester ini</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Persentase Kehadiran</span>
            <span class="stat-icon emerald">HD</span>
        </div>
        <div class="stat-value"><?= $attendancePct ?>%</div>
        <div class="stat-sub"><?= $totalHadir ?> dari <?= $totalSessions ?> pertemuan</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Laporan Terkumpul</span>
            <span class="stat-icon amber">LP</span>
        </div>
        <div class="stat-value"><?= $submittedModules ?> / <?= $totalModules ?></div>
        <div class="stat-sub">Total modul praktikum</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Nilai Resmi Tervalidasi</span>
            <span class="stat-icon indigo">NL</span>
        </div>
        <div class="stat-value"><?= $approvedGrades ?></div>
        <div class="stat-sub">Sudah disetujui Dosen</div>
    </div>
</div>

<?php if ($openSessions): ?>
<div class="card" style="border-color:#a5b4fc;background:#eef2ff;">
    <div class="card-body flex items-center justify-between flex-wrap gap-3">
        <div>
            <strong style="color:#312e81;">Ada Sesi Presensi Sedang Dibuka!</strong>
            <div class="text-sm" style="color:#4338ca;">
                <?php foreach ($openSessions as $os): ?>
                    <?= e($os['course_code']) ?> (<?= e($os['class_name']) ?> — <?= e($os['module_title'] ?: $os['session_date']) ?>)
                    <?= $os['my_status'] === 'hadir' ? ' — Sudah Hadir' : ' — Belum Presensi' ?> &nbsp;
                <?php endforeach; ?>
            </div>
        </div>
        <a href="<?= e(app_url('praktikan/attendance.php')) ?>" class="btn btn-primary btn-sm">Masukkan Token Presensi</a>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Kelas Praktikum Saya</h3>
            <p>Jadwal laboratorium, penanggung jawab, progres laporan, dan status nilai akhir.</p>
        </div>
        <div class="flex gap-2">
            <a href="<?= e(app_url('praktikan/submissions.php')) ?>" class="btn btn-primary btn-sm">Upload Laporan</a>
            <a href="<?= e(app_url('praktikan/grades.php')) ?>" class="btn btn-outline btn-sm">Rincian Nilai</a>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Mata Kuliah &amp; Kelas</th>
                    <th>Jadwal &amp; Lab</th>
                    <th>Dosen &amp; Asprak</th>
                    <th>Kehadiran</th>
                    <th>Laporan</th>
                    <th>Nilai Akhir</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($myClasses as $cl): ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['class_name']) ?></div>
                        </td>
                        <td>
                            <div><?= e($cl['schedule_day']) ?>, <?= e($cl['schedule_time']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['room']) ?></div>
                        </td>
                        <td>
                            <div><?= e($cl['dosen_name']) ?></div>
                            <div class="text-xs text-muted">Asprak: <?= e($cl['asprak_name']) ?></div>
                        </td>
                        <td class="text-sm"><?= (int)$cl['hadir_count'] ?> / <?= (int)$cl['total_sessions'] ?> sesi</td>
                        <td class="text-sm"><?= (int)$cl['submitted_modules'] ?> / <?= (int)$cl['total_modules'] ?> modul</td>
                        <td>
                            <?php if ($cl['final_score'] !== null): ?>
                                <strong class="score-pill"><?= number_format((float)$cl['final_score'], 2) ?></strong>
                                <span class="grade-chip <?= e(grade_css_class($cl['final_grade'])) ?>"><?= e($cl['final_grade']) ?></span>
                                <div class="mt-2"><?= validation_badge((string)$cl['validation_status']) ?></div>
                            <?php else: ?>
                                <span class="text-muted text-sm">Belum tersedia</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$myClasses): ?>
                    <tr><td colspan="6" class="empty-state">Anda belum terdaftar pada kelas praktikum mana pun. Hubungi Admin Lab.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
