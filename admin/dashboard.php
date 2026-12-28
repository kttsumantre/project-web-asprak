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
            d.name AS dosen_name, a.name AS asprak_name, a.github_username AS asprak_gh, a.github_avatar_url AS asprak_avatar,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id) AS total_praktikan,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id AND e.validation_status = "approved") AS approved_count
     FROM classes cl
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users d ON d.id = cl.dosen_id
     INNER JOIN users a ON a.id = cl.asprak_id
     ORDER BY cl.id DESC'
)->fetchAll();

$recentSessions = $pdo->query(
    'SELECT s.*, cl.class_name, co.code AS course_code, u.name AS asprak_name, u.github_username, u.github_avatar_url
     FROM sessions s
     INNER JOIN classes cl ON cl.id = s.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users u ON u.id = s.created_by
     ORDER BY s.id DESC LIMIT 6'
)->fetchAll();

render_header(
    'Ringkasan Laboratorium',
    $user,
    'admin/dashboard.php',
    'Kelola akun 4 peran, jadwal ruangan laboratorium, serta pantau validasi nilai dan berita acara Asprak.'
);
?>

<section class="hero-welcome">
    <div class="hero-welcome-left">
        <?= render_avatar($user, 'avatar-lg') ?>
        <div>
            <h2><?= e(greeting_by_hour()) ?>, <?= e($user['name']) ?></h2>
            <p><?= $counts['classes'] ?> kelas aktif &bull; <?= $counts['asprak'] ?> Asprak &bull; <?= $counts['praktikan'] ?> Praktikan terdaftar</p>
        </div>
    </div>
    <div class="hero-welcome-actions">
        <a href="<?= e(app_url('admin/users.php')) ?>" class="btn btn-primary">+ Kelola Akun</a>
        <a href="<?= e(app_url('admin/courses.php')) ?>" class="btn btn-outline">Plotting Kelas</a>
    </div>
</section>

<div class="guide-banner" data-guide-key="admin_v1">
    <div class="guide-header">
        <div>
            <h3>Panduan Cepat Admin Lab</h3>
            <p>Ikuti alur singkat ini setiap awal semester agar kelas siap digunakan Dosen, Asprak, dan Praktikan.</p>
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="dismissGuide('admin_v1')">Sembunyikan</button>
    </div>
    <div class="guide-steps">
        <div class="guide-step">
            <div>
                <div class="guide-step-top"><span class="guide-step-num">Langkah 1</span></div>
                <div class="guide-step-title">Daftarkan Akun &amp; GitHub</div>
                <div class="guide-step-desc">Buat akun Dosen, Asprak, dan Praktikan lengkap dengan username GitHub.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('admin/users.php')) ?>">Kelola Akun &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top"><span class="guide-step-num">Langkah 2</span></div>
                <div class="guide-step-title">Plotting Mata Kuliah &amp; Lab</div>
                <div class="guide-step-desc">Atur jadwal ruangan, Dosen Pengampu, dan Asprak penanggung jawab.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('admin/courses.php')) ?>">Atur Kelas &rarr;</a>
        </div>
        <div class="guide-step">
            <div>
                <div class="guide-step-top"><span class="guide-step-num">Langkah 3</span></div>
                <div class="guide-step-title">Masukkan Peserta &amp; Export</div>
                <div class="guide-step-desc">Assign praktikan ke kelas dan unduh rekap CSV nilai maupun log Asprak.</div>
            </div>
            <a class="guide-step-cta" href="<?= e(app_url('admin/enrollments.php')) ?>">Peserta &amp; Rekap &rarr;</a>
        </div>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Kelas Praktikum Aktif</span>
            <span class="stat-icon teal"><?= render_svg_icon('book') ?></span>
        </div>
        <div class="stat-value"><?= $counts['classes'] ?></div>
        <div class="stat-sub">Terjadwal pada semester aktif</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Dosen Pengampu</span>
            <span class="stat-icon green"><?= render_svg_icon('users') ?></span>
        </div>
        <div class="stat-value"><?= $counts['dosen'] ?></div>
        <div class="stat-sub">Akun dosen aktif</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Asprak / Aslab</span>
            <span class="stat-icon amber"><?= render_svg_icon('award') ?></span>
        </div>
        <div class="stat-value"><?= $counts['asprak'] ?></div>
        <div class="stat-sub">Asisten bertugas di lab</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-label">Mahasiswa Praktikan</span>
            <span class="stat-icon blue"><?= render_svg_icon('users') ?></span>
        </div>
        <div class="stat-value"><?= $counts['praktikan'] ?></div>
        <div class="stat-sub">Peserta terdaftar</div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Kelas &amp; Plotting Laboratorium</h3>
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
                        <td>
                            <div class="user-inline">
                                <?= render_avatar(['name' => $cl['asprak_name'], 'github_username' => $cl['asprak_gh'], 'github_avatar_url' => $cl['asprak_avatar']], 'avatar-xs') ?>
                                <span><?= e($cl['asprak_name']) ?></span>
                            </div>
                        </td>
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
            <p>Log kehadiran jaga lab Asprak beserta bukti tanda tangan digital &amp; koordinat lokasi.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Tanggal &amp; Kelas</th>
                    <th>Asprak</th>
                    <th>Bukti TTD &amp; Lokasi</th>
                    <th>Ringkasan BAP</th>
                    <th>Verifikasi Dosen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentSessions as $ses): ?>
                    <?php
                        $sMap = ($ses['asprak_latitude'] !== null && $ses['asprak_longitude'] !== null)
                            ? format_map_link((float)$ses['asprak_latitude'], (float)$ses['asprak_longitude'])
                            : null;
                    ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($ses['session_date']) ?> &bull; <?= e($ses['course_code']) ?></div>
                            <div class="text-xs text-muted"><?= e($ses['class_name']) ?></div>
                        </td>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar(['name' => $ses['asprak_name'], 'github_username' => $ses['github_username'], 'github_avatar_url' => $ses['github_avatar_url']], 'avatar-xs') ?>
                                <span><?= e($ses['asprak_name']) ?></span>
                            </div>
                        </td>
                        <td>
                            <div class="flex items-center gap-2 flex-wrap">
                                <?php if (!empty($ses['asprak_signature_path'])): ?>
                                    <?php $sUrl = app_url('download.php?type=session_signature&id=' . (int)$ses['id']); ?>
                                    <img src="<?= e($sUrl) ?>" alt="TTD Asprak" class="sig-thumb" style="width:78px;height:34px;" onclick="openSigModal('<?= e($sUrl) ?>', 'TTD Asprak <?= e($ses['asprak_name']) ?>')">
                                <?php endif; ?>
                                <?php if ($sMap): ?>
                                    <a href="<?= e($sMap) ?>" target="_blank" rel="noopener" class="map-link"><?= render_svg_icon('pin') ?> Peta</a>
                                <?php elseif (!empty($ses['asprak_location_label'])): ?>
                                    <span class="text-xs text-muted"><?= e($ses['asprak_location_label']) ?></span>
                                <?php else: ?>
                                    <span class="text-xs text-muted">-</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="text-sm"><?= e($ses['bap_summary'] ?: 'Belum diisi') ?></td>
                        <td>
                            <?php if ($ses['bap_status'] === 'verified'): ?>
                                <span class="badge badge-success">Terverifikasi</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Menunggu</span>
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
