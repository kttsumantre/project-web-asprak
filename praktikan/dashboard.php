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
            d.name AS dosen_name, a.name AS asprak_name, a.github_username AS asprak_gh, a.github_avatar_url AS asprak_avatar,
            (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id) AS total_sessions,
            (SELECT COUNT(*) FROM attendances att INNER JOIN sessions s ON s.id = att.session_id WHERE s.class_id = cl.id AND att.praktikan_id = e.praktikan_id AND att.status = "hadir" AND att.validation_status = "approved") AS hadir_count,
            (SELECT COUNT(*) FROM attendances att INNER JOIN sessions s ON s.id = att.session_id WHERE s.class_id = cl.id AND att.praktikan_id = e.praktikan_id AND att.validation_status = "pending") AS pending_att_count,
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
$totalPendingAtt = array_sum(array_column($myClasses, 'pending_att_count'));
$attendancePct = $totalSessions > 0 ? round(($totalHadir / $totalSessions) * 100) : 100;

$totalModules = array_sum(array_column($myClasses, 'total_modules'));
$submittedModules = array_sum(array_column($myClasses, 'submitted_modules'));
$approvedGrades = count(array_filter($myClasses, fn($c) => $c['validation_status'] === 'approved'));

$stmtOpen = $pdo->prepare(
    'SELECT s.id, s.session_date, s.token, cl.class_name, co.code AS course_code, m.title AS module_title,
            a.validation_status AS my_val_status
     FROM sessions s
     INNER JOIN classes cl ON cl.id = s.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN enrollments e ON e.class_id = cl.id AND e.praktikan_id = ?
     LEFT JOIN modules m ON m.id = s.module_id
     LEFT JOIN attendances a ON a.session_id = s.id AND a.praktikan_id = ?
     WHERE s.is_open = 1
     ORDER BY s.id DESC'
);
$stmtOpen->execute([$praktikanId, $praktikanId]);
$openSessions = $stmtOpen->fetchAll();

$hasGithub = !empty($user['github_username']);

render_header(
    'Beranda Praktikan',
    $user,
    'praktikan/dashboard.php',
    'Pantau jadwal praktikum, lakukan absensi foto wajah + TTD + GPS, unggah laporan, dan lihat nilai secara transparan.'
);
?>

<section class="hero-welcome">
    <div class="hero-welcome-left">
        <?= render_avatar($user, 'avatar-lg') ?>
        <div>
            <h2><?= e(greeting_by_hour()) ?>, <?= e($user['name']) ?></h2>
            <p><?= e($user['nim_nip']) ?> &bull; <?= count($myClasses) ?> kelas aktif &bull; Kehadiran sah <?= $attendancePct ?>%</p>
        </div>
    </div>
    <div class="hero-welcome-actions">
        <a href="<?= e(app_url('praktikan/attendance.php')) ?>" class="btn btn-accent">
            <?= render_svg_icon('camera') ?> Absen Sekarang
        </a>
        <a href="<?= e(app_url('praktikan/submissions.php')) ?>" class="btn btn-outline">Upload Laporan</a>
    </div>
</section>

<div class="guide-banner" data-guide-key="praktikan_v1">
    <div class="guide-header">
        <div>
            <h3>Baru pertama kali masuk? Ikuti 4 langkah ini</h3>
            <p>Semua kebutuhan praktikum Anda sudah dikelompokkan berurutan agar tidak membingungkan.</p>
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="dismissGuide('praktikan_v1')">Sembunyikan</button>
    </div>
    <div class="guide-steps">
        <div class="guide-step <?= $hasGithub ? 'done' : '' ?>">
            <div>
                <div class="guide-step-top"><span class="guide-step-num">Langkah 1 <?= $hasGithub ? '&bull; Selesai' : '' ?></span></div>
                <div class="guide-step-title">Hubungkan Akun GitHub</div>
                <div class="guide-step-desc">Masukkan username GitHub agar foto profil Anda tampil otomatis.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('profile.php')) ?>"><?= $hasGithub ? 'Kelola Profil GitHub' : 'Hubungkan GitHub' ?> &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top"><span class="guide-step-num">Langkah 2</span></div>
                <div class="guide-step-title">Absen Foto Wajah, GPS &amp; TTD</div>
                <div class="guide-step-desc">Pilih sesi, ambil foto selfie, izinkan GPS, bubuhkan TTD, lalu tunggu validasi Asprak.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('praktikan/attendance.php')) ?>">Mulai Absen &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top"><span class="guide-step-num">Langkah 3</span></div>
                <div class="guide-step-title">Unduh Modul &amp; Upload Laporan</div>
                <div class="guide-step-desc">Kumpulkan berkas laporan praktikum sebelum deadline dan baca feedback.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('praktikan/submissions.php')) ?>">Lihat Modul &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top"><span class="guide-step-num">Langkah 4</span></div>
                <div class="guide-step-title">Pantau Nilai Resmi</div>
                <div class="guide-step-desc">Cek rincian nilai per modul hingga nilai akhir yang divalidasi Dosen.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('praktikan/grades.php')) ?>">Transparansi Nilai &rarr;</a>
        </div>
    </div>
</div>

<?php if ($openSessions): ?>
<div class="card" style="border-color:var(--accent-border);background:var(--accent-soft);">
    <div class="card-body flex items-center justify-between flex-wrap gap-3">
        <div>
            <strong style="color:var(--accent);">Sesi Absensi Sedang Dibuka</strong>
            <div class="text-sm" style="color:var(--ink-secondary);margin-top:2px;">
                <?php foreach ($openSessions as $os): ?>
                    <?= e($os['course_code']) ?> — <?= e($os['module_title'] ?: $os['session_date']) ?>
                    (Status Anda:
                    <strong><?= match ($os['my_val_status']) { 'approved' => 'Hadir Tervalidasi', 'pending' => 'Menunggu Validasi Asprak', 'rejected' => 'Ditolak (Absen Ulang)', default => 'Belum Absen' } ?></strong>)
                    &nbsp;
                <?php endforeach; ?>
            </div>
        </div>
        <a href="<?= e(app_url('praktikan/attendance.php')) ?>" class="btn btn-accent btn-sm">Absen (TTD &amp; Lokasi) &rarr;</a>
    </div>
</div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Kelas Praktikum</span>
            <span class="stat-icon blue"><?= render_svg_icon('book') ?></span>
        </div>
        <div class="stat-value"><?= count($myClasses) ?></div>
        <div class="stat-sub">Diikuti semester ini</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Kehadiran Tervalidasi</span>
            <span class="stat-icon green"><?= render_svg_icon('check') ?></span>
        </div>
        <div class="stat-value"><?= $attendancePct ?>%</div>
        <div class="stat-sub">
            <?= $totalHadir ?>/<?= $totalSessions ?> sah<?= $totalPendingAtt > 0 ? " ({$totalPendingAtt} menunggu validasi)" : '' ?>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Laporan Terkumpul</span>
            <span class="stat-icon amber"><?= render_svg_icon('upload') ?></span>
        </div>
        <div class="stat-value"><?= $submittedModules ?> / <?= $totalModules ?></div>
        <div class="stat-sub">Total modul praktikum</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Nilai Resmi Tervalidasi</span>
            <span class="stat-icon teal"><?= render_svg_icon('award') ?></span>
        </div>
        <div class="stat-value"><?= $approvedGrades ?></div>
        <div class="stat-sub">Sudah dikunci oleh Dosen</div>
    </div>
</div>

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
                    <th>Kehadiran Sah</th>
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
                            <div class="user-inline mt-1">
                                <?= render_avatar(['name' => $cl['asprak_name'], 'github_username' => $cl['asprak_gh'], 'github_avatar_url' => $cl['asprak_avatar']], 'avatar-xs') ?>
                                <span class="text-xs text-muted">Asprak: <?= e($cl['asprak_name']) ?></span>
                            </div>
                        </td>
                        <td class="text-sm">
                            <?= (int)$cl['hadir_count'] ?> / <?= (int)$cl['total_sessions'] ?> sesi
                            <?php if ((int)$cl['pending_att_count'] > 0): ?>
                                <div class="text-xs" style="color:var(--warning);"><?= (int)$cl['pending_att_count'] ?> menunggu validasi</div>
                            <?php endif; ?>
                        </td>
                        <td class="text-sm"><?= (int)$cl['submitted_modules'] ?> / <?= (int)$cl['total_modules'] ?> modul</td>
                        <td>
                            <?php if ($cl['final_score'] !== null): ?>
                                <strong class="score-pill"><?= number_format((float)$cl['final_score'], 2) ?></strong>
                                <span class="grade-chip <?= e(grade_css_class($cl['final_grade'])) ?>"><?= e($cl['final_grade']) ?></span>
                                <div class="mt-1"><?= validation_badge((string)$cl['validation_status']) ?></div>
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
