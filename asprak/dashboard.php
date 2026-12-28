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
            (SELECT COUNT(*) FROM attendances a INNER JOIN sessions ses ON ses.id = a.session_id WHERE ses.class_id = cl.id AND a.validation_status = "pending") AS pending_attendance
     FROM classes cl
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users d ON d.id = cl.dosen_id
     WHERE cl.asprak_id = ?
     ORDER BY cl.id ASC'
);
$stmtClasses->execute([$asprakId]);
$classes = $stmtClasses->fetchAll();

$ungradedTotal = array_sum(array_column($classes, 'ungraded_reports'));
$pendingAttTotal = array_sum(array_column($classes, 'pending_attendance'));

$stmtBapCount = $pdo->prepare('SELECT COUNT(*) FROM sessions WHERE created_by = ?');
$stmtBapCount->execute([$asprakId]);
$totalSessions = (int)$stmtBapCount->fetchColumn();

$stmtPending = $pdo->prepare(
    'SELECT s.*, m.title AS module_title, m.meeting_no, cl.id AS class_id, cl.class_name, co.code AS course_code,
            u.nim_nip, u.name AS student_name, u.github_username, u.github_avatar_url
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

$hasGithub = !empty($user['github_username']);

render_header(
    'Ringkasan Tugas Asprak / Aslab',
    $user,
    'asprak/dashboard.php',
    'Kelola sesi absensi TTD & lokasi, validasi foto wajah & kehadiran praktikan, koreksi laporan, dan ajukan nilai ke Dosen.'
);
?>

<section class="hero-welcome">
    <div class="hero-welcome-left">
        <?= render_avatar($user, 'avatar-lg') ?>
        <div>
            <h2><?= e(greeting_by_hour()) ?>, <?= e($user['name']) ?></h2>
            <p><?= count($classes) ?> kelas didampingi &bull; <?= $pendingAttTotal ?> absen menunggu validasi &bull; <?= $ungradedTotal ?> laporan belum dinilai</p>
        </div>
    </div>
    <div class="hero-welcome-actions">
        <a href="<?= e(app_url('asprak/sessions.php')) ?>" class="btn btn-accent">
            <?= render_svg_icon('check') ?> Validasi Absen <?= $pendingAttTotal > 0 ? '(' . $pendingAttTotal . ')' : '' ?>
        </a>
        <a href="<?= e(app_url('asprak/grading.php')) ?>" class="btn btn-outline">Koreksi Laporan</a>
    </div>
</section>

<div class="guide-banner" data-guide-key="asprak_v1">
    <div class="guide-header">
        <div>
            <h3>Panduan Cepat Asprak / Aslab</h3>
            <p>Ikuti 4 langkah ini agar alur jaga laboratorium dan penilaian berjalan rapi.</p>
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="dismissGuide('asprak_v1')">Sembunyikan</button>
    </div>
    <div class="guide-steps">
        <div class="guide-step <?= $hasGithub ? 'done' : '' ?>">
            <div>
                <div class="guide-step-top">
                    <span class="guide-step-num">Langkah 1 <?= $hasGithub ? '&bull; Selesai' : '' ?></span>
                </div>
                <div class="guide-step-title">Hubungkan Profil GitHub</div>
                <div class="guide-step-desc">Sinkronkan foto profil &amp; tautan GitHub Anda di menu Profil.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('profile.php')) ?>"><?= $hasGithub ? 'Lihat Profil GitHub' : 'Hubungkan Sekarang' ?> &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top"><span class="guide-step-num">Langkah 2</span></div>
                <div class="guide-step-title">Buka Sesi (TTD &amp; Lokasi)</div>
                <div class="guide-step-desc">Bubuhkan TTD &amp; GPS saat di lab untuk membuat token presensi kelas.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('asprak/sessions.php')) ?>">Buka Sesi &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top"><span class="guide-step-num">Langkah 3</span></div>
                <div class="guide-step-title">Validasi Foto, TTD &amp; GPS</div>
                <div class="guide-step-desc">Periksa foto wajah, TTD, dan lokasi GPS praktikan lalu klik Setujui atau Tolak.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('asprak/sessions.php')) ?>">Validasi (<?= $pendingAttTotal ?> pending) &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top"><span class="guide-step-num">Langkah 4</span></div>
                <div class="guide-step-title">Koreksi &amp; Ajukan Nilai</div>
                <div class="guide-step-desc">Nilai laporan praktikan, isi responsi, lalu ajukan validasi ke Dosen.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('asprak/grading.php')) ?>">Koreksi Laporan &rarr;</a>
        </div>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Kelas Didampingi</span>
            <span class="stat-icon teal"><?= render_svg_icon('book') ?></span>
        </div>
        <div class="stat-value"><?= count($classes) ?></div>
        <div class="stat-sub">Penugasan semester aktif</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Absen Menunggu Validasi</span>
            <span class="stat-icon amber"><?= render_svg_icon('check') ?></span>
        </div>
        <div class="stat-value"><?= $pendingAttTotal ?></div>
        <div class="stat-sub">Periksa TTD &amp; lokasi praktikan</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Laporan Belum Dinilai</span>
            <span class="stat-icon blue"><?= render_svg_icon('edit') ?></span>
        </div>
        <div class="stat-value"><?= $ungradedTotal ?></div>
        <div class="stat-sub">Menunggu koreksi &amp; feedback</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Sesi Jaga Lab (BAP)</span>
            <span class="stat-icon green"><?= render_svg_icon('calendar') ?></span>
        </div>
        <div class="stat-value"><?= $totalSessions ?></div>
        <div class="stat-sub">Total pertemuan tercatat</div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Jadwal Kelas Praktikum Anda</h3>
            <p>Kelola presensi token, validasi kehadiran praktikan, dan koreksi laporan di setiap kelas.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Mata Kuliah &amp; Kelas</th>
                    <th>Jadwal &amp; Ruang Lab</th>
                    <th>Validasi Absen</th>
                    <th>Antrean Laporan</th>
                    <th>Aksi Cepat</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($classes as $cl): ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($cl['course_code']) ?> — <?= e($cl['course_name']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['class_name']) ?> &bull; Dosen: <?= e($cl['dosen_name']) ?></div>
                        </td>
                        <td>
                            <div><?= e($cl['schedule_day']) ?>, <?= e($cl['schedule_time']) ?></div>
                            <div class="text-xs text-muted"><?= e($cl['room']) ?> (<?= (int)$cl['total_students'] ?> mhs)</div>
                        </td>
                        <td>
                            <?php if ((int)$cl['pending_attendance'] > 0): ?>
                                <span class="badge badge-warning"><?= (int)$cl['pending_attendance'] ?> Perlu Validasi</span>
                            <?php else: ?>
                                <span class="badge badge-success">Aman</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int)$cl['ungraded_reports'] > 0): ?>
                                <span class="badge badge-info"><?= (int)$cl['ungraded_reports'] ?> Belum Dinilai</span>
                            <?php else: ?>
                                <span class="badge badge-success">Terkoreksi</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="flex gap-2 flex-wrap">
                                <a href="<?= e(app_url('asprak/sessions.php?class_id=' . (int)$cl['id'])) ?>" class="btn btn-outline btn-sm">Absensi &amp; TTD</a>
                                <a href="<?= e(app_url('asprak/grading.php?class_id=' . (int)$cl['id'])) ?>" class="btn btn-primary btn-sm">Koreksi Nilai</a>
                            </div>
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
            <p>Unduh berkas laporan dan berikan nilai beserta catatan perbaikan.</p>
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
                            <div class="user-inline">
                                <?= render_avatar(['name' => $sub['student_name'], 'github_username' => $sub['github_username'], 'github_avatar_url' => $sub['github_avatar_url']], 'avatar-sm') ?>
                                <div>
                                    <div class="font-bold"><?= e($sub['student_name']) ?></div>
                                    <div class="text-xs text-muted"><?= e($sub['nim_nip']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <strong><?= e($sub['course_code']) ?></strong> — <?= e($sub['module_title']) ?>
                            <div class="text-xs text-muted"><?= e($sub['class_name']) ?></div>
                        </td>
                        <td>
                            <a class="btn btn-outline btn-sm" href="<?= e(app_url('download.php?type=submission&id=' . (int)$sub['id'])) ?>">Unduh: <?= e($sub['original_filename']) ?></a>
                        </td>
                        <td class="text-xs text-muted"><?= e($sub['submitted_at']) ?></td>
                        <td>
                            <a href="<?= e(app_url('asprak/grading.php?class_id=' . (int)$sub['class_id'] . '&module_id=' . (int)$sub['module_id'])) ?>" class="btn btn-primary btn-sm">Koreksi</a>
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
