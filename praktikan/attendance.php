<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $token = strtoupper(trim((string)($_POST['token'] ?? '')));
    $attType = in_array($_POST['attendance_type'] ?? '', ['hadir', 'izin', 'sakit'], true)
        ? (string)$_POST['attendance_type']
        : 'hadir';

    if ($token === '') {
        set_flash('error', 'Pilih sesi aktif atau masukkan kode token dari Asprak terlebih dahulu.');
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

    if ($attType === 'hadir') {
        // Alur HADIR: Wajib Foto Wajah (Selfie) + Lokasi GPS + Tanda Tangan Digital
        $sigData = (string)($_POST['signature_data'] ?? '');
        $selfieData = (string)($_POST['selfie_data'] ?? '');
        $selfieFile = $_FILES['selfie_file'] ?? null;
        $lat = ($_POST['latitude'] ?? '') !== '' ? (float)$_POST['latitude'] : null;
        $lng = ($_POST['longitude'] ?? '') !== '' ? (float)$_POST['longitude'] : null;
        $acc = ($_POST['location_accuracy'] ?? '') !== '' ? (float)$_POST['location_accuracy'] : null;
        $locLabel = trim((string)($_POST['location_label'] ?? ''));

        if ($lat === null && $locLabel === '') {
            set_flash('error', 'Lokasi GPS atau keterangan ruang lab wajib diisi untuk absen Hadir.');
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
            'INSERT INTO attendances (session_id, praktikan_id, status, signature_path, selfie_path, proof_path, proof_original_name, latitude, longitude, location_label, location_accuracy, validation_status, validation_note, checked_at)
             VALUES (?, ?, "hadir", ?, ?, NULL, NULL, ?, ?, ?, ?, "pending", NULL, datetime("now", "localtime"))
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
            (int)$session['id'], $praktikanId, $sigSave['relative_path'], $selfieSave['relative_path'],
            $lat, $lng, $locLabel, $acc,
        ]);

        set_flash('success', "Absensi Hadir (Foto Wajah + Lokasi + TTD) berhasil dikirim untuk {$session['course_code']}! Menunggu validasi Asprak.");
    } else {
        // Alur IZIN / SAKIT: Alasan + Upload Bukti Pendukung (JPG/PNG/PDF, max 2MB — Opsional)
        $reason = trim((string)($_POST['excuse_reason'] ?? ''));
        if ($reason === '') {
            set_flash('error', 'Tuliskan alasan Izin atau Sakit Anda agar Asprak dapat memvalidasi.');
            redirect('praktikan/attendance.php');
        }

        $proofPath = null;
        $proofOrig = null;
        if (!empty($_FILES['proof_file']['name'])) {
            $up = save_proof_upload($_FILES['proof_file']);
            if (!$up['ok']) {
                set_flash('error', $up['error']);
                redirect('praktikan/attendance.php');
            }
            $proofPath = $up['relative_path'];
            $proofOrig = $up['original_name'];
        }

        $stmtUpsert = $pdo->prepare(
            'INSERT INTO attendances (session_id, praktikan_id, status, proof_path, proof_original_name, location_label, validation_status, validation_note, checked_at)
             VALUES (?, ?, ?, ?, ?, ?, "pending", ?, datetime("now", "localtime"))
             ON CONFLICT(session_id, praktikan_id) DO UPDATE SET
                status = excluded.status,
                proof_path = COALESCE(excluded.proof_path, attendances.proof_path),
                proof_original_name = COALESCE(excluded.proof_original_name, attendances.proof_original_name),
                location_label = excluded.location_label,
                validation_status = "pending",
                validation_note = excluded.validation_note,
                checked_at = excluded.checked_at'
        );
        $stmtUpsert->execute([
            (int)$session['id'],
            $praktikanId,
            $attType,
            $proofPath,
            $proofOrig,
            ucfirst($attType) . ': ' . $reason,
            $reason,
        ]);

        set_flash('success', "Pengajuan " . ucfirst($attType) . " berhasil dikirim untuk {$session['course_code']}! Menunggu validasi Asprak.");
    }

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
            a.id AS att_id, a.status, a.signature_path, a.selfie_path, a.proof_path, a.proof_original_name,
            a.latitude, a.longitude, a.location_label,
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
    t('att_page_title'),
    $user,
    'praktikan/attendance.php',
    t('att_page_subtitle')
);
?>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('att_form_title')) ?></h3>
            <p><?= e(t('att_form_sub')) ?></p>
        </div>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data" data-attendance-form id="attendanceMainForm">
            <?= csrf_field() ?>

            <!-- LANGKAH 1: TOKEN & JENIS KEHADIRAN -->
            <div class="step-block">
                <div class="step-block-head">
                    <span class="step-num-badge">1</span>
                    <div>
                        <strong><?= e(t('att_step1_title')) ?></strong>
                        <span><?= e(t('att_step1_sub')) ?></span>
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

                <div class="form-row">
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="tokenInput"><?= e(t('att_token_label')) ?></label>
                        <input type="text" id="tokenInput" name="token" placeholder="<?= e(t('att_token_ph')) ?>" maxlength="12" required class="mono" style="text-transform:uppercase;font-weight:700;letter-spacing:0.1em;">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="attendanceTypeSelect"><?= e(t('att_type_label')) ?></label>
                        <select name="attendance_type" id="attendanceTypeSelect" onchange="toggleAttendanceMode(this.value)">
                            <option value="hadir"><?= e(t('att_type_hadir')) ?></option>
                            <option value="izin"><?= e(t('att_type_izin')) ?></option>
                            <option value="sakit"><?= e(t('att_type_sakit')) ?></option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- MODE HADIR: CHECKLIST + SELFIE + GPS + TTD -->
            <div id="hadirSection">
                <div class="readiness-bar">
                    <div class="readiness-pill" data-ready="token">
                        <span class="readiness-dot" data-step-num="1">1</span>
                        <span><?= e(t('att_ready_token')) ?></span>
                    </div>
                    <div class="readiness-pill" data-ready="selfie">
                        <span class="readiness-dot" data-step-num="2">2</span>
                        <span><?= e(t('att_ready_selfie')) ?></span>
                    </div>
                    <div class="readiness-pill" data-ready="geo">
                        <span class="readiness-dot" data-step-num="3">3</span>
                        <span><?= e(t('att_ready_geo')) ?></span>
                    </div>
                    <div class="readiness-pill" data-ready="sig">
                        <span class="readiness-dot" data-step-num="4">4</span>
                        <span><?= e(t('att_ready_sig')) ?></span>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="step-block" style="margin-bottom:16px;">
                        <div class="step-block-head">
                            <span class="step-num-badge">2</span>
                            <div>
                                <strong><?= e(t('att_step2_title')) ?></strong>
                                <span><?= e(t('att_step2_sub')) ?></span>
                            </div>
                        </div>

                        <div class="selfie-box" data-selfie-widget data-selfie-required="1" id="selfieWidget">
                            <input type="hidden" name="selfie_data" data-selfie-input>
                            <div class="selfie-viewport">
                                <video class="selfie-video" data-selfie-video playsinline muted></video>
                                <div class="selfie-face-guide" data-selfie-guide></div>
                                <img class="selfie-preview" data-selfie-preview alt="<?= e(t('att_ready_selfie')) ?>">
                                <div class="selfie-idle" data-selfie-idle>
                                    <div style="display:inline-flex;width:48px;height:48px;border-radius:999px;background:rgba(255,255,255,0.12);align-items:center;justify-content:center;color:#fff;">
                                        <?= render_svg_icon('camera') ?>
                                    </div>
                                    <strong><?= e(t('att_cam_idle_title')) ?></strong>
                                    <span><?= e(t('att_cam_idle_sub')) ?></span>
                                </div>
                            </div>

                            <div class="selfie-controls">
                                <span class="selfie-status-text" data-selfie-status><?= e(t('att_cam_status_init')) ?></span>
                                <div class="flex gap-2 flex-wrap">
                                    <button type="button" class="btn btn-accent btn-sm" data-selfie-start>
                                        <?= render_svg_icon('camera') ?> <?= e(t('att_cam_open')) ?>
                                    </button>
                                    <button type="button" class="btn btn-success btn-sm" data-selfie-capture style="display:none;">
                                        <?= e(t('att_cam_capture')) ?>
                                    </button>
                                    <button type="button" class="btn btn-outline btn-sm" data-selfie-retake style="display:none;">
                                        <?= e(t('att_cam_retake')) ?>
                                    </button>
                                    <label class="btn btn-outline btn-sm" style="margin:0;cursor:pointer;">
                                        <?= e(t('att_cam_upload')) ?>
                                        <input type="file" name="selfie_file" accept="image/*" capture="user" data-selfie-file style="display:none;">
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="step-block">
                            <div class="step-block-head">
                                <span class="step-num-badge">3</span>
                                <div>
                                    <strong><?= e(t('att_step3_title')) ?></strong>
                                    <span><?= e(t('att_step3_sub')) ?></span>
                                </div>
                            </div>

                            <div class="geo-card" data-geo-widget data-geo-auto="1">
                                <input type="hidden" name="latitude" data-geo-lat>
                                <input type="hidden" name="longitude" data-geo-lng>
                                <input type="hidden" name="location_accuracy" data-geo-acc>

                                <div class="geo-status-row">
                                    <span class="geo-pill">
                                        <span class="geo-dot"></span>
                                        <span data-geo-status><?= e(t('att_geo_requesting')) ?></span>
                                    </span>
                                    <div class="flex items-center gap-2">
                                        <a href="#" target="_blank" rel="noopener" class="map-link" data-geo-map style="display:none;">
                                            <?= render_svg_icon('pin') ?> <?= e(t('view_map')) ?>
                                        </a>
                                        <button type="button" class="btn btn-outline btn-sm" data-geo-btn><?= e(t('att_geo_retry')) ?></button>
                                    </div>
                                </div>

                                <div class="mt-3">
                                    <input type="text" name="location_label" id="geoLabelInput" data-geo-label placeholder="<?= e(t('att_geo_ph')) ?>" required>
                                </div>
                            </div>
                        </div>

                        <div class="step-block">
                            <div class="step-block-head">
                                <span class="step-num-badge">4</span>
                                <div>
                                    <strong><?= e(t('att_step4_title')) ?></strong>
                                    <span><?= e(t('att_step4_sub')) ?></span>
                                </div>
                            </div>

                            <div class="signature-box" data-signature-pad data-sig-required="1" id="sigWidget">
                                <input type="hidden" name="signature_data">
                                <div class="signature-toolbar">
                                    <span><?= render_svg_icon('pen') ?> <?= e(t('att_sig_box')) ?></span>
                                    <button type="button" class="btn btn-outline btn-sm" data-sig-clear><?= e(t('att_sig_clear')) ?></button>
                                </div>
                                <div class="signature-canvas-wrap">
                                    <canvas class="signature-canvas"></canvas>
                                    <div class="signature-baseline"></div>
                                    <span class="signature-placeholder"><?= e(t('att_sig_ph')) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- MODE IZIN / SAKIT -->
            <div id="excuseSection" style="display:none;">
                <div class="step-block">
                    <div class="step-block-head">
                        <span class="step-num-badge">2</span>
                        <div>
                            <strong><?= e(t('att_excuse_title')) ?></strong>
                            <span><?= e(t('att_excuse_sub')) ?></span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="excuseReasonInput"><?= e(t('att_reason_label')) ?></label>
                        <textarea name="excuse_reason" id="excuseReasonInput" placeholder="<?= e(t('att_reason_ph')) ?>"></textarea>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label><?= e(t('recap_proof_label')) ?></label>
                        <input type="file" name="proof_file" accept=".jpg,.jpeg,.png,.pdf">
                        <div class="field-hint"><?= e(t('att_proof_hint')) ?></div>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-lg btn-block" id="attSubmitBtn">
                <span data-submit-label><?= e(t('att_submit_default')) ?></span>
            </button>
        </form>
    </div>
</div>

<!-- Riwayat Kehadiran -->
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('att_history_title')) ?></h3>
            <p><?= e(t('att_history_sub')) ?></p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(t('col_date_class')) ?></th>
                    <th><?= e(t('att_col_type_evidence')) ?></th>
                    <th><?= e(t('att_col_loc_note')) ?></th>
                    <th><?= e(t('att_col_val_status')) ?></th>
                    <th><?= e(t('col_time')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($history as $h): ?>
                    <?php
                        $mapUrl = ($h['latitude'] !== null && $h['longitude'] !== null)
                            ? format_map_link((float)$h['latitude'], (float)$h['longitude'])
                            : null;
                        $proofUrl = (!empty($h['proof_path']) && !empty($h['att_id']))
                            ? app_url('download.php?type=att_proof&id=' . (int)$h['att_id'])
                            : '';
                        $proofIsPdf = $proofUrl !== '' && str_ends_with(strtolower((string)$h['proof_path']), '.pdf');
                    ?>
                    <tr>
                        <td>
                            <div class="font-bold"><?= e($h['session_date']) ?> &bull; <?= e($h['course_code']) ?></div>
                            <div class="text-xs text-muted"><?= e($h['module_title'] ?: $h['class_name']) ?></div>
                        </td>
                        <td>
                            <?php if (!empty($h['att_id'])): ?>
                                <div class="mb-1"><span class="badge badge-neutral"><?= e(attendance_status_label((string)$h['status'])) ?></span></div>
                                <div class="evidence-pair">
                                    <?php if (!empty($h['selfie_path'])): ?>
                                        <?php $selfieUrl = app_url('download.php?type=att_selfie&id=' . (int)$h['att_id']); ?>
                                        <img src="<?= e($selfieUrl) ?>" alt="Foto wajah" class="selfie-thumb" onclick="openSigModal('<?= e($selfieUrl) ?>', 'Foto Wajah — <?= e($h['session_date']) ?>')">
                                    <?php endif; ?>
                                    <?php if (!empty($h['signature_path'])): ?>
                                        <?php $sigUrl = app_url('download.php?type=att_signature&id=' . (int)$h['att_id']); ?>
                                        <img src="<?= e($sigUrl) ?>" alt="TTD" class="sig-thumb" onclick="openSigModal('<?= e($sigUrl) ?>', 'Tanda Tangan — <?= e($h['session_date']) ?>')">
                                    <?php endif; ?>
                                    <?php if ($proofUrl !== ''): ?>
                                        <?php if ($proofIsPdf): ?>
                                            <a href="<?= e($proofUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">📎 PDF Bukti</a>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-outline btn-sm" onclick="openSigModal('<?= e($proofUrl) ?>', 'Bukti Izin/Sakit — <?= e($h['session_date']) ?>')">📎 <?= e(t('recap_view_proof')) ?></button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="text-xs text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($h['location_label'])): ?>
                                <div class="text-sm"><?= e($h['location_label']) ?></div>
                                <?php if ($mapUrl): ?>
                                    <a href="<?= e($mapUrl) ?>" target="_blank" rel="noopener" class="map-link">
                                        <?= render_svg_icon('pin') ?> <?= e(t('open_map')) ?>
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
                                    <div class="text-xs text-muted mt-1"><?= e(t('col_note')) ?>: <?= e($h['validation_note']) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-neutral"><?= e(t('att_not_checked')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-xs text-muted"><?= e($h['checked_at'] ?: '-') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$history): ?>
                    <tr><td colspan="5" class="empty-state"><?= e(t('att_history_empty')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function toggleAttendanceMode(mode) {
    var isHadir = (mode === 'hadir');
    document.getElementById('hadirSection').style.display = isHadir ? '' : 'none';
    document.getElementById('excuseSection').style.display = isHadir ? 'none' : '';

    var selfieW = document.getElementById('selfieWidget');
    var sigW = document.getElementById('sigWidget');
    var geoLbl = document.getElementById('geoLabelInput');
    var excInp = document.getElementById('excuseReasonInput');
    var submitLbl = document.querySelector('[data-submit-label]');

    if (selfieW) selfieW.setAttribute('data-selfie-required', isHadir ? '1' : '0');
    if (sigW) sigW.setAttribute('data-sig-required', isHadir ? '1' : '0');
    if (geoLbl) geoLbl.required = isHadir;
    if (excInp) excInp.required = !isHadir;

    if (!isHadir && submitLbl) {
        var i18n = window.SIMLAB_I18N || {};
        var typeLbl = mode === 'sakit' ? (i18n.att_sakit || 'Sakit') : (i18n.att_izin || 'Izin');
        submitLbl.textContent = (i18n.excuse_submit || 'Kirim Pengajuan {type}').replace('{type}', typeLbl);
    } else {
        document.dispatchEvent(new CustomEvent('simlab:readiness-check'));
    }
}
</script>

<?php render_footer(); ?>
