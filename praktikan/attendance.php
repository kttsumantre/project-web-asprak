<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $token = strtoupper(trim((string)($_POST['token'] ?? '')));
    $sigData = (string)($_POST['signature_data'] ?? '');
    $selfieData = (string)($_POST['selfie_data'] ?? '');
    $selfieFile = $_FILES['selfie_file'] ?? null;
    $lat = ($_POST['latitude'] ?? '') !== '' ? (float)$_POST['latitude'] : null;
    $lng = ($_POST['longitude'] ?? '') !== '' ? (float)$_POST['longitude'] : null;
    $acc = ($_POST['location_accuracy'] ?? '') !== '' ? (float)$_POST['location_accuracy'] : null;
    $locLabel = trim((string)($_POST['location_label'] ?? ''));

    if ($token === '') {
        set_flash('error', 'Langkah 1 belum diisi: pilih sesi aktif atau masukkan kode token dari Asprak.');
        redirect('praktikan/attendance.php');
    }

    if ($lat === null && $locLabel === '') {
        set_flash('error', 'Langkah 3 belum diisi: aktifkan GPS atau tuliskan keterangan lokasi ruang lab Anda.');
        redirect('praktikan/attendance.php');
    }

    $stmt = $pdo->prepare(
        'SELECT s.id, s.is_open, cl.class_name, co.code AS course_code
         FROM sessions s
         INNER JOIN classes cl ON cl.id = s.class_id
         INNER JOIN courses co ON co.id = cl.course_id
         INNER JOIN enrollments e ON e.class_id = cl.id AND e.praktikan_id = ?
         WHERE UPPER(s.token) = ?
         LIMIT 1'
    );
    $stmt->execute([$praktikanId, $token]);
    $session = $stmt->fetch();

    if (!$session) {
        set_flash('error', 'Token presensi tidak ditemukan atau Anda tidak terdaftar pada kelas tersebut.');
        redirect('praktikan/attendance.php');
    }

    if ((int)$session['is_open'] !== 1) {
        set_flash('error', 'Sesi presensi untuk token ini sudah ditutup oleh Asprak.');
        redirect('praktikan/attendance.php');
    }

    $chkExist = $pdo->prepare('SELECT validation_status FROM attendances WHERE session_id = ? AND praktikan_id = ?');
    $chkExist->execute([(int)$session['id'], $praktikanId]);
    if ($chkExist->fetchColumn() === 'approved') {
        set_flash('info', 'Presensi Anda pada sesi ini sudah divalidasi & disetujui oleh Asprak.');
        redirect('praktikan/attendance.php');
    }

    $selfieSave = save_selfie_upload($selfieData, $selfieFile, 'selfie_u' . $praktikanId . '_s' . (int)$session['id']);
    if (!$selfieSave['ok']) {
        set_flash('error', $selfieSave['error']);
        redirect('praktikan/attendance.php');
    }

    $sigSave = save_signature_data_url($sigData, 'att_u' . $praktikanId . '_s' . (int)$session['id']);
    if (!$sigSave['ok']) {
        set_flash('error', $sigSave['error']);
        redirect('praktikan/attendance.php');
    }

    if ($locLabel === '' && $lat !== null && $lng !== null) {
        $locLabel = sprintf('GPS (%.5f, %.5f)', $lat, $lng);
    }

    $stmtUpsert = $pdo->prepare(
        'INSERT INTO attendances (session_id, praktikan_id, status, signature_path, selfie_path, latitude, longitude, location_label, location_accuracy, validation_status, validation_note, checked_at)
         VALUES (?, ?, "hadir", ?, ?, ?, ?, ?, ?, "pending", NULL, datetime("now", "localtime"))
         ON CONFLICT(session_id, praktikan_id) DO UPDATE SET
            status = "hadir",
            signature_path = excluded.signature_path,
            selfie_path = excluded.selfie_path,
            latitude = excluded.latitude,
            longitude = excluded.longitude,
            location_label = excluded.location_label,
            location_accuracy = excluded.location_accuracy,
            validation_status = "pending",
            validation_note = NULL,
            checked_at = excluded.checked_at'
    );
    $stmtUpsert->execute([
        (int)$session['id'],
        $praktikanId,
        $sigSave['relative_path'],
        $selfieSave['relative_path'],
        $lat,
        $lng,
        $locLabel,
        $acc,
    ]);

    set_flash('success', "Absensi (Foto Wajah + Lokasi + TTD) berhasil dikirim untuk {$session['course_code']}! Menunggu validasi Asprak.");
    redirect('praktikan/attendance.php');
}

$stmtOpen = $pdo->prepare(
    'SELECT s.id, s.session_date, s.token, cl.class_name, cl.room, co.code AS course_code, m.title AS module_title,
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

$stmtHistory = $pdo->prepare(
    'SELECT s.id AS session_id, s.session_date, s.is_open, cl.class_name, co.code AS course_code,
            m.title AS module_title,
            a.id AS att_id, a.status, a.signature_path, a.selfie_path, a.latitude, a.longitude, a.location_label,
            a.validation_status, a.validation_note, a.checked_at
     FROM sessions s
     INNER JOIN classes cl ON cl.id = s.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN enrollments e ON e.class_id = cl.id AND e.praktikan_id = ?
     LEFT JOIN modules m ON m.id = s.module_id
     LEFT JOIN attendances a ON a.session_id = s.id AND a.praktikan_id = ?
     ORDER BY s.session_date DESC, s.id DESC'
);
$stmtHistory->execute([$praktikanId, $praktikanId]);
$history = $stmtHistory->fetchAll();

render_header(
    'Absensi Sesi (Foto Wajah, Lokasi & TTD)',
    $user,
    'praktikan/attendance.php',
    'Selesaikan 4 langkah verifikasi kehadiran agar Asprak dapat langsung menyetujui presensi Anda.'
);
?>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Formulir Presensi Terverifikasi</h3>
            <p>Indikator di bawah otomatis menyala hijau setiap kali satu langkah berhasil Anda lengkapi.</p>
        </div>
        <span class="badge badge-info">4 Langkah Mudah</span>
    </div>
    <div class="card-body">
        <!-- Checklist Progres Real-Time -->
        <div class="readiness-bar">
            <div class="readiness-pill" data-ready="token">
                <span class="readiness-dot" data-step-num="1">1</span>
                <span>Token Sesi</span>
            </div>
            <div class="readiness-pill" data-ready="selfie">
                <span class="readiness-dot" data-step-num="2">2</span>
                <span>Foto Wajah</span>
            </div>
            <div class="readiness-pill" data-ready="geo">
                <span class="readiness-dot" data-step-num="3">3</span>
                <span>Lokasi GPS</span>
            </div>
            <div class="readiness-pill" data-ready="sig">
                <span class="readiness-dot" data-step-num="4">4</span>
                <span>Tanda Tangan</span>
            </div>
        </div>

        <form method="POST" enctype="multipart/form-data" data-attendance-form>
            <?= csrf_field() ?>

            <!-- LANGKAH 1: TOKEN -->
            <div class="step-block">
                <div class="step-block-head">
                    <span class="step-num-badge">1</span>
                    <div>
                        <strong>Pilih Sesi / Masukkan Token</strong>
                        <span>Klik sesi yang sedang dibuka atau ketik kode token 6 karakter dari Asprak.</span>
                    </div>
                </div>

                <?php if ($openSessions): ?>
                    <div class="flex gap-2 flex-wrap mb-3">
                        <?php foreach ($openSessions as $os): ?>
                            <button type="button" class="btn btn-outline btn-sm" onclick="selectSessionToken('<?= e($os['token']) ?>')">
                                <strong><?= e($os['course_code']) ?></strong> &bull; <?= e($os['room']) ?> (<span class="mono"><?= e($os['token']) ?></span>)
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <input type="text" id="tokenInput" name="token" placeholder="Contoh: PHP202" maxlength="12" required class="mono" style="text-transform:uppercase;font-weight:700;letter-spacing:0.1em;max-width:340px;">
            </div>

            <div class="grid-2">
                <!-- LANGKAH 2: FOTO WAJAH (SELFIE) -->
                <div class="step-block" style="margin-bottom:16px;">
                    <div class="step-block-head">
                        <span class="step-num-badge">2</span>
                        <div>
                            <strong>Foto Wajah (Selfie Kamera)</strong>
                            <span>Ambil foto wajah langsung untuk membuktikan kehadiran fisik Anda.</span>
                        </div>
                    </div>

                    <div class="selfie-box" data-selfie-widget data-selfie-required="1">
                        <input type="hidden" name="selfie_data" data-selfie-input>
                        <div class="selfie-viewport">
                            <video class="selfie-video" data-selfie-video playsinline muted></video>
                            <div class="selfie-face-guide" data-selfie-guide></div>
                            <img class="selfie-preview" data-selfie-preview alt="Hasil foto wajah">
                            <div class="selfie-idle" data-selfie-idle>
                                <div style="display:inline-flex;width:48px;height:48px;border-radius:999px;background:rgba(255,255,255,0.12);align-items:center;justify-content:center;color:#fff;">
                                    <?= render_svg_icon('camera') ?>
                                </div>
                                <strong>Kamera Belum Aktif</strong>
                                <span>Tekan "Buka Kamera" atau gunakan tombol "Kamera HP".</span>
                            </div>
                        </div>

                        <div class="selfie-controls">
                            <span class="selfie-status-text" data-selfie-status>Wajib foto wajah terlihat jelas.</span>
                            <div class="flex gap-2 flex-wrap">
                                <button type="button" class="btn btn-accent btn-sm" data-selfie-start>
                                    <?= render_svg_icon('camera') ?> Buka Kamera
                                </button>
                                <button type="button" class="btn btn-success btn-sm" data-selfie-capture style="display:none;">
                                    Ambil Foto
                                </button>
                                <button type="button" class="btn btn-outline btn-sm" data-selfie-retake style="display:none;">
                                    Foto Ulang
                                </button>
                                <label class="btn btn-outline btn-sm" style="margin:0;cursor:pointer;">
                                    Kamera HP / Upload
                                    <input type="file" name="selfie_file" accept="image/*" capture="user" data-selfie-file style="display:none;">
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <!-- LANGKAH 3: LOKASI GPS -->
                    <div class="step-block">
                        <div class="step-block-head">
                            <span class="step-num-badge">3</span>
                            <div>
                                <strong>Lokasi Saat Absen (GPS)</strong>
                                <span>Izinkan browser membaca titik lokasi ruang laboratorium Anda.</span>
                            </div>
                        </div>

                        <div class="geo-card" data-geo-widget data-geo-auto="1">
                            <input type="hidden" name="latitude" data-geo-lat>
                            <input type="hidden" name="longitude" data-geo-lng>
                            <input type="hidden" name="location_accuracy" data-geo-acc>

                            <div class="geo-status-row">
                                <span class="geo-pill">
                                    <span class="geo-dot"></span>
                                    <span data-geo-status>Meminta akses lokasi GPS...</span>
                                </span>
                                <div class="flex items-center gap-2">
                                    <a href="#" target="_blank" rel="noopener" class="map-link" data-geo-map style="display:none;">
                                        <?= render_svg_icon('pin') ?> Lihat Peta
                                    </a>
                                    <button type="button" class="btn btn-outline btn-sm" data-geo-btn>Deteksi Ulang</button>
                                </div>
                            </div>

                            <div class="mt-3">
                                <input type="text" name="location_label" data-geo-label placeholder="Nama ruang lab / lokasi (mis. Lab RPL 1, Meja 12)" required>
                            </div>
                        </div>
                    </div>

                    <!-- LANGKAH 4: TANDA TANGAN DIGITAL -->
                    <div class="step-block">
                        <div class="step-block-head">
                            <span class="step-num-badge">4</span>
                            <div>
                                <strong>Tanda Tangan Digital (TTD)</strong>
                                <span>Goreskan tanda tangan menggunakan jari (HP) atau mouse.</span>
                            </div>
                        </div>

                        <div class="signature-box" data-signature-pad data-sig-required="1">
                            <input type="hidden" name="signature_data">
                            <div class="signature-toolbar">
                                <span><?= render_svg_icon('pen') ?> Kotak Tanda Tangan</span>
                                <button type="button" class="btn btn-outline btn-sm" data-sig-clear>Ulangi TTD</button>
                            </div>
                            <div class="signature-canvas-wrap">
                                <canvas class="signature-canvas"></canvas>
                                <div class="signature-baseline"></div>
                                <span class="signature-placeholder">Tanda tangan di sini</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-lg btn-block">
                <span data-submit-label>Lengkapi Syarat Absensi (0/4) lalu Kirim</span>
            </button>
        </form>
    </div>
</div>

<!-- Riwayat Kehadiran -->
<div class="card">
    <div class="card-header">
        <div>
            <h3>Riwayat Presensi &amp; Validasi Asprak</h3>
            <p>Klik foto wajah atau tanda tangan untuk memperbesar pratinjau.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Tanggal &amp; Kelas</th>
                    <th>Bukti (Foto Wajah &amp; TTD)</th>
                    <th>Lokasi Absen</th>
                    <th>Status Validasi Asprak</th>
                    <th>Waktu</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($history as $h): ?>
                    <?php
                        $mapUrl = ($h['latitude'] !== null && $h['longitude'] !== null)
                            ? format_map_link((float)$h['latitude'], (float)$h['longitude'])
                            : null;
                    ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($h['session_date']) ?> &bull; <?= e($h['course_code']) ?></div>
                            <div class="text-xs text-muted"><?= e($h['module_title'] ?: $h['class_name']) ?></div>
                        </td>
                        <td>
                            <div class="evidence-pair">
                                <?php if (!empty($h['selfie_path']) && !empty($h['att_id'])): ?>
                                    <?php $selfieUrl = app_url('download.php?type=att_selfie&id=' . (int)$h['att_id']); ?>
                                    <img src="<?= e($selfieUrl) ?>" alt="Foto wajah" class="selfie-thumb" onclick="openSigModal('<?= e($selfieUrl) ?>', 'Foto Wajah — <?= e($h['session_date']) ?>')">
                                <?php endif; ?>
                                <?php if (!empty($h['signature_path']) && !empty($h['att_id'])): ?>
                                    <?php $sigUrl = app_url('download.php?type=att_signature&id=' . (int)$h['att_id']); ?>
                                    <img src="<?= e($sigUrl) ?>" alt="TTD" class="sig-thumb" onclick="openSigModal('<?= e($sigUrl) ?>', 'Tanda Tangan — <?= e($h['session_date']) ?>')">
                                <?php endif; ?>
                                <?php if (empty($h['selfie_path']) && empty($h['signature_path'])): ?>
                                    <span class="text-xs text-muted">Belum ada bukti</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php if (!empty($h['location_label'])): ?>
                                <div class="text-sm"><?= e($h['location_label']) ?></div>
                                <?php if ($mapUrl): ?>
                                    <a href="<?= e($mapUrl) ?>" target="_blank" rel="noopener" class="map-link">
                                        <?= render_svg_icon('pin') ?> Buka Peta
                                    </a>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-xs text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($h['att_id'])): ?>
                                <?= attendance_validation_badge((string)($h['validation_status'] ?? 'pending')) ?>
                                <?php if (!empty($h['validation_note'])): ?>
                                    <div class="text-xs text-muted mt-1">Catatan: <?= e($h['validation_note']) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-neutral">Belum Absen</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-xs text-muted"><?= e($h['checked_at'] ?: '-') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$history): ?>
                    <tr><td colspan="5" class="empty-state">Belum ada sesi praktikum pada kelas Anda.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
