<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = require_role('asprak');
$pdo = get_db();
$asprakId = (int)$user['id'];

$stmtClasses = $pdo->prepare(
    'SELECT cl.*, co.code AS course_code, co.name AS course_name
     FROM classes cl
     INNER JOIN courses co ON co.id = cl.course_id
     WHERE cl.asprak_id = ?
     ORDER BY cl.id ASC'
);
$stmtClasses->execute([$asprakId]);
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

    if ($action === 'create_session') {
        $moduleId = (int)($_POST['module_id'] ?? 0) ?: null;
        $sessionDate = trim((string)($_POST['session_date'] ?? date('Y-m-d')));
        $bapSummary = trim((string)($_POST['bap_summary'] ?? ''));
        $sigData = (string)($_POST['asprak_signature_data'] ?? '');
        $lat = $_POST['latitude'] !== '' ? (float)$_POST['latitude'] : null;
        $lng = $_POST['longitude'] !== '' ? (float)$_POST['longitude'] : null;
        $acc = $_POST['location_accuracy'] !== '' ? (float)$_POST['location_accuracy'] : null;
        $locLabel = trim((string)($_POST['location_label'] ?? ''));

        $sigSave = save_signature_data_url($sigData, 'bap_asprak_' . $asprakId);
        if (!$sigSave['ok']) {
            set_flash('error', 'Tanda tangan digital Asprak wajib diisi saat membuka sesi absensi.');
            redirect('asprak/sessions.php?class_id=' . $selectedClassId);
        }

        if ($locLabel === '' && $lat !== null && $lng !== null) {
            $locLabel = sprintf('GPS Lab (%.5f, %.5f)', $lat, $lng);
        }

        $token = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

        $stmt = $pdo->prepare(
            'INSERT INTO sessions (class_id, module_id, session_date, token, is_open, bap_summary, asprak_signature_path, asprak_latitude, asprak_longitude, asprak_location_label, asprak_accuracy, created_by)
             VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $selectedClassId,
            $moduleId,
            $sessionDate,
            $token,
            $bapSummary,
            $sigSave['relative_path'],
            $lat,
            $lng,
            $locLabel ?: $selectedClass['room'],
            $acc,
            $asprakId,
        ]);
        $newSessionId = (int)$pdo->lastInsertId();
        set_flash('success', "Sesi dibuka & absen Asprak (TTD + Lokasi) tercatat! Bagikan token: {$token} kepada praktikan.");
        redirect('asprak/sessions.php?class_id=' . $selectedClassId . '&session_id=' . $newSessionId);
    }

    if ($action === 'toggle_session') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $pdo->prepare('UPDATE sessions SET is_open = CASE WHEN is_open = 1 THEN 0 ELSE 1 END WHERE id = ? AND class_id = ?')
            ->execute([$sessionId, $selectedClassId]);
        set_flash('success', 'Status buka/tutup token presensi diperbarui.');
        redirect('asprak/sessions.php?class_id=' . $selectedClassId . '&session_id=' . $sessionId);
    }

    if ($action === 'update_bap') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $bapSummary = trim((string)($_POST['bap_summary'] ?? ''));
        $pdo->prepare('UPDATE sessions SET bap_summary = ? WHERE id = ? AND class_id = ?')
            ->execute([$bapSummary, $sessionId, $selectedClassId]);
        set_flash('success', 'Ringkasan Berita Acara Praktikum (BAP) berhasil diperbarui.');
        redirect('asprak/sessions.php?class_id=' . $selectedClassId . '&session_id=' . $sessionId);
    }

    if ($action === 'validate_attendance') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $attId = (int)($_POST['attendance_id'] ?? 0);
        $decision = (string)($_POST['decision'] ?? '');
        $note = trim((string)($_POST['validation_note'] ?? ''));

        if ($attId > 0 && in_array($decision, ['approved', 'rejected'], true)) {
            $newStatus = $decision === 'approved' ? 'hadir' : 'alpha';
            $stmt = $pdo->prepare(
                'UPDATE attendances
                 SET validation_status = ?, status = ?, validation_note = ?, validated_by = ?, validated_at = datetime("now", "localtime")
                 WHERE id = ? AND session_id = ?'
            );
            $stmt->execute([$decision, $newStatus, $note, $asprakId, $attId, $sessionId]);
            set_flash('success', $decision === 'approved'
                ? 'Presensi praktikan berhasil divalidasi sebagai Hadir (Sah).'
                : 'Presensi praktikan ditolak. Praktikan dapat melakukan absen ulang jika sesi masih dibuka.');
        }
        redirect('asprak/sessions.php?class_id=' . $selectedClassId . '&session_id=' . $sessionId);
    }

    if ($action === 'approve_all_pending') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $stmt = $pdo->prepare(
            'UPDATE attendances
             SET validation_status = "approved", status = "hadir", validated_by = ?, validated_at = datetime("now", "localtime")
             WHERE session_id = ? AND validation_status = "pending"'
        );
        $stmt->execute([$asprakId, $sessionId]);
        set_flash('success', 'Seluruh presensi praktikan yang menunggu validasi pada sesi ini telah disetujui.');
        redirect('asprak/sessions.php?class_id=' . $selectedClassId . '&session_id=' . $sessionId);
    }

    if ($action === 'manual_attendance') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $praktikanId = (int)($_POST['praktikan_id'] ?? 0);
        $status = (string)($_POST['manual_status'] ?? '');
        $note = trim((string)($_POST['manual_note'] ?? 'Dicatat manual oleh Asprak'));

        if ($sessionId > 0 && $praktikanId > 0 && in_array($status, ['hadir', 'izin', 'sakit', 'alpha'], true)) {
            $stmtUpsert = $pdo->prepare(
                'INSERT INTO attendances (session_id, praktikan_id, status, location_label, validation_status, validation_note, validated_by, validated_at, checked_at)
                 VALUES (?, ?, ?, "Input Manual Asprak", "approved", ?, ?, datetime("now", "localtime"), datetime("now", "localtime"))
                 ON CONFLICT(session_id, praktikan_id) DO UPDATE SET
                    status = excluded.status,
                    validation_status = "approved",
                    validation_note = excluded.validation_note,
                    validated_by = excluded.validated_by,
                    validated_at = excluded.validated_at'
            );
            $stmtUpsert->execute([$sessionId, $praktikanId, $status, $note, $asprakId]);
            set_flash('success', 'Status kehadiran manual praktikan berhasil disimpan.');
        }
        redirect('asprak/sessions.php?class_id=' . $selectedClassId . '&session_id=' . $sessionId);
    }
}

$modules = [];
$sessions = [];
$selectedSession = null;
$attendanceRows = [];

if ($selectedClass) {
    $stmtMod = $pdo->prepare('SELECT id, meeting_no, title FROM modules WHERE class_id = ? ORDER BY meeting_no ASC');
    $stmtMod->execute([$selectedClassId]);
    $modules = $stmtMod->fetchAll();

    $stmtSes = $pdo->prepare(
        'SELECT s.*, m.title AS module_title,
                (SELECT COUNT(*) FROM attendances a WHERE a.session_id = s.id AND a.status = "hadir" AND a.validation_status = "approved") AS valid_hadir_count,
                (SELECT COUNT(*) FROM attendances a WHERE a.session_id = s.id AND a.validation_status = "pending") AS pending_val_count
         FROM sessions s
         LEFT JOIN modules m ON m.id = s.module_id
         WHERE s.class_id = ?
         ORDER BY s.session_date DESC, s.id DESC'
    );
    $stmtSes->execute([$selectedClassId]);
    $sessions = $stmtSes->fetchAll();

    $selectedSessionId = (int)($_GET['session_id'] ?? ($sessions[0]['id'] ?? 0));
    foreach ($sessions as $s) {
        if ((int)$s['id'] === $selectedSessionId) {
            $selectedSession = $s;
            break;
        }
    }

    if ($selectedSession) {
        $stmtAtt = $pdo->prepare(
            'SELECT u.id AS praktikan_id, u.nim_nip, u.name, u.github_username, u.github_avatar_url,
                    a.id AS att_id, a.status, a.signature_path, a.selfie_path, a.latitude, a.longitude, a.location_label,
                    a.validation_status, a.validation_note, a.checked_at
             FROM enrollments e
             INNER JOIN users u ON u.id = e.praktikan_id
             LEFT JOIN attendances a ON a.session_id = ? AND a.praktikan_id = u.id
             WHERE e.class_id = ?
             ORDER BY CASE a.validation_status WHEN "pending" THEN 1 WHEN "approved" THEN 2 WHEN "rejected" THEN 3 ELSE 4 END, u.nim_nip ASC'
        );
        $stmtAtt->execute([(int)$selectedSession['id'], $selectedClassId]);
        $attendanceRows = $stmtAtt->fetchAll();
    }
}

render_header(
    'Presensi TTD, Lokasi & Validasi Kehadiran',
    $user,
    'asprak/sessions.php',
    'Buka sesi dengan TTD & lokasi Anda sebagai Asprak, lalu periksa dan validasi TTD & lokasi absen setiap praktikan.'
);
?>

<div class="card">
    <div class="card-body flex items-center justify-between flex-wrap gap-3">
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
        <?php if ($selectedClass): ?>
            <span class="text-sm text-muted">Ruang terjadwal: <strong><?= e($selectedClass['room']) ?></strong></span>
        <?php endif; ?>
    </div>
</div>

<?php if ($selectedClass): ?>
<div class="grid-2">
    <!-- Form Buka Sesi + Absen Asprak (TTD & Lokasi) -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Buka Sesi &amp; Absen Jaga Asprak</h3>
                <p>Bukti lokasi &amp; tanda tangan Anda akan dilampirkan pada Berita Acara Praktikum (BAP) untuk Dosen.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_session">
                <div class="form-row">
                    <div class="form-group">
                        <label>Tanggal Pertemuan</label>
                        <input type="date" name="session_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Modul Terkait</label>
                        <select name="module_id">
                            <option value="">-- Sesi Umum / Responsi --</option>
                            <?php foreach ($modules as $m): ?>
                                <option value="<?= (int)$m['id'] ?>">P<?= (int)$m['meeting_no'] ?>: <?= e($m['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Lokasi Asprak Saat Membuka Sesi (GPS)</label>
                    <div class="geo-card" data-geo-widget data-geo-auto="1">
                        <input type="hidden" name="latitude" data-geo-lat>
                        <input type="hidden" name="longitude" data-geo-lng>
                        <input type="hidden" name="location_accuracy" data-geo-acc>
                        <div class="geo-status-row">
                            <span class="geo-pill">
                                <span class="geo-dot"></span>
                                <span data-geo-status>Mendeteksi lokasi ruang lab...</span>
                            </span>
                            <div class="flex items-center gap-2">
                                <a href="#" target="_blank" rel="noopener" class="map-link" data-geo-map style="display:none;">
                                    <?= render_svg_icon('pin') ?> Peta
                                </a>
                                <button type="button" class="btn btn-outline btn-sm" data-geo-btn>Deteksi Ulang</button>
                            </div>
                        </div>
                        <div class="mt-2">
                            <input type="text" name="location_label" data-geo-label value="<?= e($selectedClass['room']) ?>" placeholder="Nama ruang lab / lokasi mengajar">
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label>Tanda Tangan Digital Asprak (Wajib)</label>
                    <div class="signature-box" data-signature-pad data-sig-required="1">
                        <input type="hidden" name="asprak_signature_data">
                        <div class="signature-toolbar">
                            <span><?= render_svg_icon('pen') ?> TTD kehadiran Asprak / penanggung jawab sesi</span>
                            <button type="button" class="btn btn-outline btn-sm" data-sig-clear>Ulangi TTD</button>
                        </div>
                        <div class="signature-canvas-wrap">
                            <canvas class="signature-canvas"></canvas>
                            <div class="signature-baseline"></div>
                            <span class="signature-placeholder">Tanda tangan Asprak di sini</span>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label>Ringkasan Berita Acara Praktikum (BAP)</label>
                    <textarea name="bap_summary" placeholder="Catat agenda pertemuan, kendala perangkat, atau catatan penting..."></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-block">+ Buka Sesi, Simpan TTD &amp; Generate Token</button>
            </form>
        </div>
    </div>

    <!-- Riwayat Sesi -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Daftar Sesi Pertemuan</h3>
                <p>Klik <strong>Validasi Absen</strong> untuk memeriksa TTD &amp; lokasi setiap praktikan.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Tanggal &amp; Bukti Asprak</th>
                        <th>Token</th>
                        <th>Validasi</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <?php
                            $sMap = ($s['asprak_latitude'] !== null && $s['asprak_longitude'] !== null)
                                ? format_map_link((float)$s['asprak_latitude'], (float)$s['asprak_longitude'])
                                : null;
                        ?>
                        <tr style="<?= $selectedSession && (int)$selectedSession['id'] === (int)$s['id'] ? 'background:var(--accent-soft);' : '' ?>">
                            <td>
                                <div class="font-bold"><?= e($s['session_date']) ?></div>
                                <div class="text-xs text-muted"><?= e($s['module_title'] ?: 'Sesi Umum') ?></div>
                                <div class="flex items-center gap-2 mt-1 flex-wrap">
                                    <?php if (!empty($s['asprak_signature_path'])): ?>
                                        <?php $aSig = app_url('download.php?type=session_signature&id=' . (int)$s['id']); ?>
                                        <button type="button" class="btn btn-outline btn-sm" style="padding:2px 7px;font-size:11px;" onclick="openSigModal('<?= e($aSig) ?>', 'TTD Asprak — <?= e($s['session_date']) ?>')">Lihat TTD</button>
                                    <?php endif; ?>
                                    <?php if ($sMap): ?>
                                        <a href="<?= e($sMap) ?>" target="_blank" rel="noopener" class="map-link" style="font-size:11px;">
                                            <?= render_svg_icon('pin') ?> Lokasi Lab
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="token-box"><?= e($s['token']) ?></span>
                                <div class="mt-1">
                                    <?= (int)$s['is_open'] === 1 ? '<span class="badge badge-success">Dibuka</span>' : '<span class="badge badge-neutral">Ditutup</span>' ?>
                                </div>
                            </td>
                            <td>
                                <div class="text-xs"><strong><?= (int)$s['valid_hadir_count'] ?></strong> sah</div>
                                <?php if ((int)$s['pending_val_count'] > 0): ?>
                                    <span class="badge badge-warning mt-1"><?= (int)$s['pending_val_count'] ?> Pending</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="flex gap-2 flex-wrap">
                                    <a href="?class_id=<?= $selectedClassId ?>&session_id=<?= (int)$s['id'] ?>" class="btn btn-primary btn-sm">Validasi Absen</a>
                                    <form method="POST">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_session">
                                        <input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">
                                            <?= (int)$s['is_open'] === 1 ? 'Tutup' : 'Buka' ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$sessions): ?>
                        <tr><td colspan="4" class="empty-state">Belum ada sesi pertemuan. Buat sesi baru di panel sebelah kiri.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($selectedSession): ?>
<div class="card">
    <div class="card-header">
        <div>
            <h3>Validasi Presensi Praktikan — <?= e($selectedSession['session_date']) ?> (Token: <span class="mono"><?= e($selectedSession['token']) ?></span>)</h3>
            <p>Periksa <strong>Foto Wajah (Selfie)</strong>, <strong>Tanda Tangan Digital</strong>, dan <strong>Lokasi GPS</strong> praktikan sebelum menyetujui kehadiran.</p>
        </div>
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="approve_all_pending">
            <input type="hidden" name="session_id" value="<?= (int)$selectedSession['id'] ?>">
            <button type="submit" class="btn btn-success btn-sm">&#10003; Setujui Semua Pending</button>
        </form>
    </div>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Praktikan</th>
                    <th>Foto Wajah &amp; TTD</th>
                    <th>Lokasi &amp; Peta</th>
                    <th>Status Validasi</th>
                    <th>Aksi Validasi Asprak</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($attendanceRows as $row): ?>
                    <?php
                        $pMap = ($row['latitude'] !== null && $row['longitude'] !== null)
                            ? format_map_link((float)$row['latitude'], (float)$row['longitude'])
                            : null;
                    ?>
                    <tr>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar($row, 'avatar-sm') ?>
                                <div>
                                    <div class="font-bold"><?= e($row['name']) ?></div>
                                    <div class="text-xs text-muted">
                                        <?= e($row['nim_nip']) ?>
                                        <?php if (!empty($row['github_username'])): ?>
                                            &bull; <a href="https://github.com/<?= e($row['github_username']) ?>" target="_blank" rel="noopener" style="color:var(--accent);">@<?= e($row['github_username']) ?></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="evidence-pair">
                                <?php if (!empty($row['selfie_path']) && !empty($row['att_id'])): ?>
                                    <?php $pSelfie = app_url('download.php?type=att_selfie&id=' . (int)$row['att_id']); ?>
                                    <img src="<?= e($pSelfie) ?>" alt="Foto Wajah" class="selfie-thumb" onclick="openSigModal('<?= e($pSelfie) ?>', 'Foto Wajah <?= e($row['name']) ?> (<?= e($row['nim_nip']) ?>)')">
                                <?php endif; ?>
                                <?php if (!empty($row['signature_path']) && !empty($row['att_id'])): ?>
                                    <?php $pSig = app_url('download.php?type=att_signature&id=' . (int)$row['att_id']); ?>
                                    <img src="<?= e($pSig) ?>" alt="TTD Praktikan" class="sig-thumb" onclick="openSigModal('<?= e($pSig) ?>', 'TTD <?= e($row['name']) ?> (<?= e($row['nim_nip']) ?>)')">
                                <?php endif; ?>
                                <?php if (empty($row['selfie_path']) && empty($row['signature_path'])): ?>
                                    <span class="text-xs text-muted">Belum ada bukti</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php if (!empty($row['location_label'])): ?>
                                <div class="text-sm"><?= e($row['location_label']) ?></div>
                                <?php if ($pMap): ?>
                                    <a href="<?= e($pMap) ?>" target="_blank" rel="noopener" class="map-link">
                                        <?= render_svg_icon('pin') ?> Buka Google Maps
                                    </a>
                                <?php endif; ?>
                                <div class="text-xs text-muted mt-1"><?= e($row['checked_at'] ?: '') ?></div>
                            <?php else: ?>
                                <span class="text-xs text-muted">Belum absen</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($row['att_id'])): ?>
                                <div>
                                    <span class="badge badge-neutral"><?= strtoupper(e((string)$row['status'])) ?></span>
                                    <?= attendance_validation_badge((string)($row['validation_status'] ?? 'pending')) ?>
                                </div>
                                <?php if (!empty($row['validation_note'])): ?>
                                    <div class="text-xs text-muted mt-1"><?= e($row['validation_note']) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-neutral">Belum Absen</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($row['att_id'])): ?>
                                <form method="POST" style="min-width:220px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="validate_attendance">
                                    <input type="hidden" name="session_id" value="<?= (int)$selectedSession['id'] ?>">
                                    <input type="hidden" name="attendance_id" value="<?= (int)$row['att_id'] ?>">
                                    <input type="text" name="validation_note" value="<?= e($row['validation_note'] ?? '') ?>" placeholder="Catatan validasi / alasan tolak..." style="margin-bottom:6px;padding:6px 8px;font-size:12px;">
                                    <div class="flex gap-2">
                                        <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm">Setujui</button>
                                        <button type="submit" name="decision" value="rejected" class="btn btn-danger btn-sm">Tolak</button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <form method="POST" class="flex items-center gap-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="manual_attendance">
                                    <input type="hidden" name="session_id" value="<?= (int)$selectedSession['id'] ?>">
                                    <input type="hidden" name="praktikan_id" value="<?= (int)$row['praktikan_id'] ?>">
                                    <select name="manual_status" style="width:105px;padding:5px 8px;font-size:12px;">
                                        <option value="izin">Izin</option>
                                        <option value="sakit">Sakit</option>
                                        <option value="alpha">Alpha</option>
                                        <option value="hadir">Hadir</option>
                                    </select>
                                    <button type="submit" class="btn btn-outline btn-sm">Catat</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="card-body" style="border-top:1px solid var(--border);background:var(--surface-subtle);">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_bap">
            <input type="hidden" name="session_id" value="<?= (int)$selectedSession['id'] ?>">
            <label>Catatan Berita Acara Praktikum (BAP) — Status: <?= $selectedSession['bap_status'] === 'verified' ? 'Terverifikasi Dosen' : 'Menunggu Verifikasi Dosen' ?></label>
            <div class="flex gap-2 mt-2" style="align-items:flex-start;">
                <textarea name="bap_summary" style="min-height:58px;"><?= e($selectedSession['bap_summary']) ?></textarea>
                <button type="submit" class="btn btn-outline">Simpan BAP</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php render_footer(); ?>
