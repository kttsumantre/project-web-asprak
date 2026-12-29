<?php
declare(strict_types=1);

/**
 * Modul Rekap & Edit Absensi Praktikan (digunakan bersama oleh Admin & Asprak)
 * - Matriks pertemuan P1..P14 per kelas
 * - Edit absensi oleh Admin & Asprak + upload bukti Izin/Sakit (opsional, <= 2MB)
 * - Audit Log perubahan (attendance_logs)
 * - Export CSV/Excel (UTF-8 BOM) & Import CSV + Unduh Template CSV
 */
function render_attendance_recap_page(string $portalRole, string $activeHref): void
{
    $user = require_role($portalRole);
    $pdo = get_db();
    $uid = (int)$user['id'];
    $selectedSem = get_selected_semester_id($pdo);

    // Ambil daftar kelas sesuai peran & semester terpilih
    $params = [];
    if ($portalRole === 'admin') {
        $sqlClasses = 'SELECT cl.*, co.code AS course_code, co.name AS course_name, s.name AS semester_name
                       FROM classes cl
                       INNER JOIN courses co ON co.id = cl.course_id
                       INNER JOIN semesters s ON s.id = co.semester_id';
        if ($selectedSem !== 'all') {
            $sqlClasses .= ' WHERE co.semester_id = ?';
            $params[] = (int)$selectedSem;
        }
        $sqlClasses .= ' ORDER BY s.is_active DESC, co.code ASC, cl.class_name ASC';
    } else {
        $sqlClasses = 'SELECT cl.*, co.code AS course_code, co.name AS course_name, s.name AS semester_name
                       FROM classes cl
                       INNER JOIN courses co ON co.id = cl.course_id
                       INNER JOIN semesters s ON s.id = co.semester_id
                       WHERE (cl.asprak_id = ? OR EXISTS (SELECT 1 FROM class_asprak ca WHERE ca.class_id = cl.id AND ca.asprak_id = ?))';
        $params = [$uid, $uid];
        if ($selectedSem !== 'all') {
            $sqlClasses .= ' AND co.semester_id = ?';
            $params[] = (int)$selectedSem;
        }
        $sqlClasses .= ' ORDER BY s.is_active DESC, co.code ASC';
    }

    $stCls = $pdo->prepare($sqlClasses);
    $stCls->execute($params);
    $classes = $stCls->fetchAll();

    $selectedClassId = (int)($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
    $selectedClass = null;
    foreach ($classes as $cl) {
        if ((int)$cl['id'] === $selectedClassId) {
            $selectedClass = $cl;
            break;
        }
    }

    // Ambil sesi pertemuan & praktikan kelas terpilih
    $sessions = [];
    $students = [];
    $attMap = []; // [praktikan_id][session_id] => row

    if ($selectedClass) {
        $stSes = $pdo->prepare(
            'SELECT s.*, m.meeting_no, m.title AS module_title
             FROM sessions s
             LEFT JOIN modules m ON m.id = s.module_id
             WHERE s.class_id = ?
             ORDER BY s.session_date ASC, s.id ASC'
        );
        $stSes->execute([$selectedClassId]);
        $sessions = $stSes->fetchAll();

        $stStu = $pdo->prepare(
            'SELECT u.id, u.nim_nip, u.name, u.github_username, u.github_avatar_url
             FROM enrollments e
             INNER JOIN users u ON u.id = e.praktikan_id
             WHERE e.class_id = ?
             ORDER BY u.nim_nip ASC'
        );
        $stStu->execute([$selectedClassId]);
        $students = $stStu->fetchAll();

        if ($sessions) {
            $stAtt = $pdo->prepare(
                'SELECT a.*
                 FROM attendances a
                 INNER JOIN sessions s ON s.id = a.session_id
                 WHERE s.class_id = ?'
            );
            $stAtt->execute([$selectedClassId]);
            foreach ($stAtt->fetchAll() as $a) {
                $attMap[(int)$a['praktikan_id']][(int)$a['session_id']] = $a;
            }
        }
    }

    // EXPORT CSV / EXCEL (UTF-8 BOM)
    if ($selectedClass && ($_GET['export'] ?? '') === 'csv') {
        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', $selectedClass['course_code']);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="rekap_absensi_' . $safeCode . '_' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM agar Excel membaca karakter rapi

        $header = ['NIM/NPM', 'Nama Praktikan'];
        foreach ($sessions as $idx => $s) {
            $header[] = 'P' . ($idx + 1) . ' (' . $s['session_date'] . ')';
        }
        $header = array_merge($header, ['Hadir', 'Izin', 'Sakit', 'Alpha', 'Persentase Hadir (%)']);
        fputcsv($out, $header);

        foreach ($students as $st) {
            $row = [$st['nim_nip'], $st['name']];
            $cH = 0; $cI = 0; $cS = 0; $cA = 0;
            foreach ($sessions as $s) {
                $rec = $attMap[(int)$st['id']][(int)$s['id']] ?? null;
                if (!$rec) {
                    $row[] = '-';
                    $cA++;
                } else {
                    $lbl = strtoupper($rec['status']) . ($rec['validation_status'] !== 'approved' ? ' (' . $rec['validation_status'] . ')' : '');
                    $row[] = $lbl;
                    if ($rec['status'] === 'hadir' && $rec['validation_status'] === 'approved') $cH++;
                    elseif ($rec['status'] === 'izin') $cI++;
                    elseif ($rec['status'] === 'sakit') $cS++;
                    else $cA++;
                }
            }
            $pct = count($sessions) > 0 ? round(($cH / count($sessions)) * 100, 1) : 0;
            $row = array_merge($row, [$cH, $cI, $cS, $cA, $pct . '%']);
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    // DOWNLOAD TEMPLATE CSV IMPORT
    if ($selectedClass && ($_GET['export'] ?? '') === 'template') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="template_import_absensi_kelas_' . $selectedClassId . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['nim_nip', 'status', 'catatan']);
        foreach ($students as $st) {
            fputcsv($out, [$st['nim_nip'], 'hadir', 'Import massal']);
        }
        fclose($out);
        exit;
    }

    // HANDLE POST: EDIT ABSENSI & IMPORT CSV
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedClass) {
        verify_csrf();
        $action = $_POST['action'] ?? '';

        if ($action === 'edit_attendance') {
            $sessionId = (int)($_POST['session_id'] ?? 0);
            $praktikanId = (int)($_POST['praktikan_id'] ?? 0);
            $newStatus = (string)($_POST['status'] ?? '');
            $newVal = (string)($_POST['validation_status'] ?? 'approved');
            $note = trim((string)($_POST['validation_note'] ?? ''));

            if ($sessionId <= 0 || $praktikanId <= 0 || !in_array($newStatus, ['hadir', 'izin', 'sakit', 'alpha'], true) || !in_array($newVal, ['approved', 'pending', 'rejected'], true)) {
                set_flash('error', 'Data edit absensi tidak valid.');
                redirect($activeHref . '?class_id=' . $selectedClassId);
            }

            // Pastikan sesi milik kelas ini
            $chkSes = $pdo->prepare('SELECT id FROM sessions WHERE id = ? AND class_id = ?');
            $chkSes->execute([$sessionId, $selectedClassId]);
            if (!$chkSes->fetchColumn()) {
                set_flash('error', 'Sesi tidak cocok dengan kelas yang dipilih.');
                redirect($activeHref . '?class_id=' . $selectedClassId);
            }

            $oldStmt = $pdo->prepare('SELECT * FROM attendances WHERE session_id = ? AND praktikan_id = ?');
            $oldStmt->execute([$sessionId, $praktikanId]);
            $oldRow = $oldStmt->fetch();

            $proofPath = $oldRow['proof_path'] ?? null;
            $proofName = $oldRow['proof_original_name'] ?? null;

            if (!empty($_FILES['proof_file']['name'])) {
                $up = save_proof_upload($_FILES['proof_file']);
                if (!$up['ok']) {
                    set_flash('error', $up['error']);
                    redirect($activeHref . '?class_id=' . $selectedClassId);
                }
                $proofPath = $up['relative_path'];
                $proofName = $up['original_name'];
            }

            if ($oldRow) {
                $pdo->prepare(
                    'UPDATE attendances
                     SET status = ?, validation_status = ?, validation_note = ?,
                         proof_path = ?, proof_original_name = ?,
                         validated_by = ?, validated_at = datetime("now", "localtime"),
                         edited_by = ?, edited_at = datetime("now", "localtime")
                     WHERE id = ?'
                )->execute([$newStatus, $newVal, $note, $proofPath, $proofName, $uid, $uid, (int)$oldRow['id']]);
                $attId = (int)$oldRow['id'];
            } else {
                $pdo->prepare(
                    'INSERT INTO attendances (session_id, praktikan_id, status, proof_path, proof_original_name, location_label, validation_status, validation_note, validated_by, validated_at, edited_by, edited_at)
                     VALUES (?, ?, ?, ?, ?, "Input/Edit Rekap", ?, ?, ?, datetime("now", "localtime"), ?, datetime("now", "localtime"))'
                )->execute([$sessionId, $praktikanId, $newStatus, $proofPath, $proofName, $newVal, $note, $uid, $uid]);
                $attId = (int)$pdo->lastInsertId();
            }

            log_attendance_change(
                $pdo,
                $attId,
                $sessionId,
                $praktikanId,
                $oldRow['status'] ?? null,
                $newStatus,
                $oldRow['validation_status'] ?? null,
                $newVal,
                $note !== '' ? $note : 'Diperbarui dari halaman Rekap Absensi',
                $uid
            );

            set_flash('success', 'Status absensi praktikan berhasil diperbarui & dicatat pada Audit Log.');
            redirect($activeHref . '?class_id=' . $selectedClassId);
        }

        if ($action === 'import_csv') {
            $sessionId = (int)($_POST['import_session_id'] ?? 0);
            if ($sessionId <= 0 || empty($_FILES['csv_file']['tmp_name'])) {
                set_flash('error', 'Pilih sesi target dan file CSV absensi yang valid.');
                redirect($activeHref . '?class_id=' . $selectedClassId);
            }

            $chkSes = $pdo->prepare('SELECT id FROM sessions WHERE id = ? AND class_id = ?');
            $chkSes->execute([$sessionId, $selectedClassId]);
            if (!$chkSes->fetchColumn()) {
                set_flash('error', 'Sesi tidak ditemukan pada kelas ini.');
                redirect($activeHref . '?class_id=' . $selectedClassId);
            }

            $studentByNim = [];
            foreach ($students as $st) {
                $studentByNim[strtolower(trim((string)$st['nim_nip']))] = (int)$st['id'];
            }

            $fh = fopen($_FILES['csv_file']['tmp_name'], 'r');
            $updatedCount = 0;
            $rowIdx = 0;
            if ($fh) {
                while (($cols = fgetcsv($fh)) !== false) {
                    $rowIdx++;
                    if (!$cols || count($cols) < 2) continue;
                    $nim = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$cols[0])));
                    if ($rowIdx === 1 && ($nim === 'nim_nip' || $nim === 'nim' || $nim === 'npm')) continue;
                    $stVal = strtolower(trim((string)$cols[1]));
                    $noteVal = trim((string)($cols[2] ?? 'Import CSV'));
                    if (!isset($studentByNim[$nim]) || !in_array($stVal, ['hadir', 'izin', 'sakit', 'alpha'], true)) {
                        continue;
                    }
                    $pid = $studentByNim[$nim];
                    $oldStmt = $pdo->prepare('SELECT id, status, validation_status FROM attendances WHERE session_id = ? AND praktikan_id = ?');
                    $oldStmt->execute([$sessionId, $pid]);
                    $oldRow = $oldStmt->fetch();

                    $pdo->prepare(
                        'INSERT INTO attendances (session_id, praktikan_id, status, location_label, validation_status, validation_note, validated_by, validated_at, edited_by, edited_at)
                         VALUES (?, ?, ?, "Import CSV", "approved", ?, ?, datetime("now", "localtime"), ?, datetime("now", "localtime"))
                         ON CONFLICT(session_id, praktikan_id) DO UPDATE SET
                            status = excluded.status,
                            validation_status = "approved",
                            validation_note = excluded.validation_note,
                            validated_by = excluded.validated_by,
                            validated_at = excluded.validated_at,
                            edited_by = excluded.edited_by,
                            edited_at = excluded.edited_at'
                    )->execute([$sessionId, $pid, $stVal, $noteVal, $uid, $uid]);

                    log_attendance_change(
                        $pdo,
                        $oldRow ? (int)$oldRow['id'] : null,
                        $sessionId,
                        $pid,
                        $oldRow['status'] ?? null,
                        $stVal,
                        $oldRow['validation_status'] ?? null,
                        'approved',
                        'Import CSV: ' . $noteVal,
                        $uid
                    );
                    $updatedCount++;
                }
                fclose($fh);
            }
            set_flash('success', "Import CSV selesai: {$updatedCount} data kehadiran berhasil diperbarui.");
            redirect($activeHref . '?class_id=' . $selectedClassId);
        }
    }

    // Ambil Audit Log perubahan absensi kelas ini
    $auditLogs = [];
    if ($selectedClass) {
        $stLogs = $pdo->prepare(
            'SELECT l.*, s.session_date, u_stu.nim_nip, u_stu.name AS student_name, u_ed.name AS editor_name, u_ed.role AS editor_role
             FROM attendance_logs l
             INNER JOIN sessions s ON s.id = l.session_id
             INNER JOIN users u_stu ON u_stu.id = l.praktikan_id
             INNER JOIN users u_ed ON u_ed.id = l.changed_by
             WHERE s.class_id = ?
             ORDER BY l.id DESC LIMIT 20'
        );
        $stLogs->execute([$selectedClassId]);
        $auditLogs = $stLogs->fetchAll();
    }

    render_header(
        t('recap_title'),
        $user,
        $activeHref,
        t('recap_subtitle')
    );
    ?>

    <div class="card">
        <div class="card-body flex items-center justify-between flex-wrap gap-3">
            <form method="GET" class="flex items-center gap-3 flex-wrap">
                <label style="margin:0;"><?= e(t('select_class')) ?>:</label>
                <select name="class_id" onchange="this.form.submit()" style="max-width:420px;">
                    <?php foreach ($classes as $cl): ?>
                        <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $selectedClassId ? 'selected' : '' ?>>
                            [<?= e($cl['semester_name']) ?>] <?= e($cl['course_code']) ?> — <?= e($cl['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php if ($selectedClass): ?>
                <div class="flex gap-2 flex-wrap">
                    <a href="?class_id=<?= $selectedClassId ?>&export=csv" class="btn btn-success btn-sm"><?= e(t('recap_export_csv')) ?></a>
                    <a href="?class_id=<?= $selectedClassId ?>&export=template" class="btn btn-outline btn-sm"><?= e(t('recap_download_tpl')) ?></a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($selectedClass): ?>
    <!-- Matriks Pertemuan P1..P14 -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('recap_matrix_title')) ?> — <?= e($selectedClass['course_code']) ?> (<?= e($selectedClass['class_name']) ?>)</h3>
                <p><?= e(t('recap_matrix_sub')) ?></p>
            </div>
            <div class="flex gap-2 flex-wrap text-xs">
                <span class="badge badge-success">H = <?= e(t('att_hadir')) ?></span>
                <span class="badge badge-info">I = <?= e(t('att_izin')) ?></span>
                <span class="badge badge-warning">S = <?= e(t('att_sakit')) ?></span>
                <span class="badge badge-danger">A = <?= e(t('att_alpha')) ?></span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="matrix-table">
                <thead>
                    <tr>
                        <th style="min-width:200px;"><?= e(t('col_student')) ?></th>
                        <?php
                            $maxCols = max(count($sessions), 1);
                            foreach ($sessions as $idx => $s):
                        ?>
                            <th style="text-align:center;" title="<?= e($s['session_date'] . ' — ' . ($s['module_title'] ?: 'Sesi')) ?>">
                                P<?= $idx + 1 ?>
                                <div class="text-xs" style="font-weight:500;text-transform:none;"><?= e(substr((string)$s['session_date'], 5)) ?></div>
                            </th>
                        <?php endforeach; ?>
                        <?php if (!$sessions): ?>
                            <th>Belum ada sesi</th>
                        <?php endif; ?>
                        <th style="text-align:center;">H/I/S/A</th>
                        <th style="text-align:center;">% Hadir</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $st): ?>
                        <?php $cH = 0; $cI = 0; $cS = 0; $cA = 0; ?>
                        <tr>
                            <td>
                                <div class="user-inline">
                                    <?= render_avatar($st, 'avatar-xs') ?>
                                    <div>
                                        <div class="font-bold text-sm"><?= e($st['name']) ?></div>
                                        <div class="text-xs text-muted mono"><?= e($st['nim_nip']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <?php foreach ($sessions as $idx => $s): ?>
                                <?php
                                    $rec = $attMap[(int)$st['id']][(int)$s['id']] ?? null;
                                    $code = '-';
                                    $clsBadge = 'badge-neutral';
                                    $curStatus = 'alpha';
                                    $curVal = 'approved';
                                    $curNote = '';
                                    $proofUrl = '';
                                    if ($rec) {
                                        $curStatus = (string)$rec['status'];
                                        $curVal = (string)($rec['validation_status'] ?? 'approved');
                                        $curNote = (string)($rec['validation_note'] ?? '');
                                        if (!empty($rec['proof_path'])) {
                                            $proofUrl = app_url('download.php?type=att_proof&id=' . (int)$rec['id']);
                                        }
                                        if ($curStatus === 'hadir') {
                                            $code = $curVal === 'approved' ? 'H' : 'H?';
                                            $clsBadge = $curVal === 'approved' ? 'badge-success' : 'badge-warning';
                                            if ($curVal === 'approved') $cH++; else $cA++;
                                        } elseif ($curStatus === 'izin') {
                                            $code = $curVal === 'approved' ? 'I' : 'I?';
                                            $clsBadge = 'badge-info';
                                            $cI++;
                                        } elseif ($curStatus === 'sakit') {
                                            $code = $curVal === 'approved' ? 'S' : 'S?';
                                            $clsBadge = 'badge-warning';
                                            $cS++;
                                        } else {
                                            $code = 'A';
                                            $clsBadge = 'badge-danger';
                                            $cA++;
                                        }
                                    } else {
                                        $cA++;
                                    }
                                ?>
                                <td style="text-align:center;">
                                    <button type="button"
                                            class="badge <?= $clsBadge ?> matrix-cell-btn"
                                            onclick='openRecapEditor(<?= json_encode([
                                                "session_id" => (int)$s['id'],
                                                "session_label" => "P" . ($idx + 1) . " (" . $s['session_date'] . ")",
                                                "praktikan_id" => (int)$st['id'],
                                                "student_name" => $st['name'] . " (" . $st['nim_nip'] . ")",
                                                "status" => $curStatus,
                                                "validation_status" => $curVal,
                                                "note" => $curNote,
                                                "proof_url" => $proofUrl,
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                        <?= e($code) ?><?= $proofUrl !== '' ? ' 📎' : '' ?>
                                    </button>
                                </td>
                            <?php endforeach; ?>
                            <?php if (!$sessions): ?>
                                <td class="text-xs text-muted">-</td>
                            <?php endif; ?>
                            <td style="text-align:center;" class="text-xs mono">
                                <?= "{$cH}/{$cI}/{$cS}/{$cA}" ?>
                            </td>
                            <td style="text-align:center;" class="font-bold">
                                <?= count($sessions) > 0 ? round(($cH / count($sessions)) * 100) . '%' : '-' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$students): ?>
                        <tr><td colspan="<?= count($sessions) + 3 ?>" class="empty-state">Belum ada praktikan terdaftar di kelas ini.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid-2">
        <!-- Form Edit Absensi Cepat -->
        <div class="card" id="recapEditorCard">
            <div class="card-header">
                <div>
                    <h3><?= e(t('recap_edit_modal')) ?></h3>
                    <p id="recapEditorSubtitle"><?= e(t('recap_edit_sub')) ?></p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="edit_attendance">
                    <div class="form-row">
                        <div class="form-group">
                            <label><?= e(l('Pertemuan / Sesi', 'Session')) ?></label>
                            <select name="session_id" id="editSessionId" required>
                                <?php foreach ($sessions as $idx => $s): ?>
                                    <option value="<?= (int)$s['id'] ?>">P<?= $idx + 1 ?> — <?= e($s['session_date']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label><?= e(t('col_student')) ?></label>
                            <select name="praktikan_id" id="editPraktikanId" required>
                                <?php foreach ($students as $st): ?>
                                    <option value="<?= (int)$st['id'] ?>"><?= e($st['nim_nip']) ?> — <?= e($st['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label><?= e(l('Status Kehadiran', 'Attendance Status')) ?></label>
                            <select name="status" id="editStatus" required>
                                <option value="hadir"><?= e(t('att_hadir')) ?></option>
                                <option value="izin"><?= e(t('att_izin')) ?></option>
                                <option value="sakit"><?= e(t('att_sakit')) ?></option>
                                <option value="alpha"><?= e(t('att_alpha')) ?></option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label><?= e(l('Status Validasi', 'Validation Status')) ?></label>
                            <select name="validation_status" id="editValStatus" required>
                                <option value="approved"><?= e(t('badge_att_approved')) ?></option>
                                <option value="pending"><?= e(t('badge_att_pending')) ?></option>
                                <option value="rejected"><?= e(t('badge_att_rejected')) ?></option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label><?= e(t('col_note')) ?></label>
                        <input type="text" name="validation_note" id="editNote" placeholder="<?= e(l('mis. Surat izin kegiatan fakultas telah diterima', 'e.g. Excuse letter received')) ?>">
                    </div>
                    <div class="form-group">
                        <label><?= e(t('recap_proof_label')) ?></label>
                        <input type="file" name="proof_file" accept=".jpg,.jpeg,.png,.pdf">
                        <div id="existingProofBox" class="mt-2" style="display:none;">
                            <a href="#" id="existingProofLink" target="_blank" rel="noopener" class="map-link">📎 <?= e(t('recap_view_proof')) ?></a>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= e(t('save_changes')) ?></button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h3><?= e(t('recap_import_csv')) ?></h3>
                    <p><?= e(t('recap_import_sub')) ?></p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="import_csv">
                    <div class="form-group">
                        <label><?= e(l('Target Sesi Pertemuan', 'Target Session')) ?></label>
                        <select name="import_session_id" required>
                            <?php foreach ($sessions as $idx => $s): ?>
                                <option value="<?= (int)$s['id'] ?>">P<?= $idx + 1 ?> — <?= e($s['session_date']) ?> (<?= e($s['token']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>CSV File</label>
                        <input type="file" name="csv_file" accept=".csv,text/csv" required>
                        <div class="field-hint"><?= e(l('Nilai status: hadir, izin, sakit, alpha.', 'Allowed status values: hadir, izin, sakit, alpha.')) ?></div>
                    </div>
                    <div class="flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-accent"><?= e(t('recap_import_csv')) ?></button>
                        <a href="?class_id=<?= $selectedClassId ?>&export=template" class="btn btn-outline"><?= e(t('recap_download_tpl')) ?></a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('recap_audit_log')) ?></h3>
                <p><?= e(t('recap_audit_sub')) ?></p>
            </div>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th><?= e(t('col_time')) ?></th>
                        <th><?= e(t('col_student')) ?></th>
                        <th><?= e(t('status')) ?></th>
                        <th><?= e(l('Diubah Oleh', 'Changed By')) ?></th>
                        <th><?= e(t('col_note')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($auditLogs as $log): ?>
                        <tr>
                            <td class="text-xs text-muted mono"><?= e($log['changed_at']) ?></td>
                            <td>
                                <div class="font-bold text-sm"><?= e($log['student_name']) ?></div>
                                <div class="text-xs text-muted"><?= e($log['nim_nip']) ?> &bull; Sesi <?= e($log['session_date']) ?></div>
                            </td>
                            <td class="text-xs">
                                <span class="badge badge-neutral"><?= e($log['old_status'] ?: 'baru') ?></span>
                                &rarr;
                                <span class="badge badge-info"><?= e($log['new_status']) ?> (<?= e($log['new_validation_status']) ?>)</span>
                            </td>
                            <td>
                                <div class="text-sm font-bold"><?= e($log['editor_name']) ?></div>
                                <div class="text-xs text-muted"><?= e(role_label((string)$log['editor_role'])) ?></div>
                            </td>
                            <td class="text-sm text-muted"><?= e($log['note'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$auditLogs): ?>
                        <tr><td colspan="5" class="empty-state">Belum ada riwayat perubahan manual pada kelas ini.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php else: ?>
        <div class="card"><div class="empty-state">Belum ada kelas praktikum pada semester terpilih.</div></div>
    <?php endif; ?>

    <script>
    function openRecapEditor(data) {
        var sSel = document.getElementById('editSessionId');
        var pSel = document.getElementById('editPraktikanId');
        var stSel = document.getElementById('editStatus');
        var vSel = document.getElementById('editValStatus');
        var nInp = document.getElementById('editNote');
        var sub  = document.getElementById('recapEditorSubtitle');
        var pBox = document.getElementById('existingProofBox');
        var pLnk = document.getElementById('existingProofLink');

        if (sSel) sSel.value = data.session_id;
        if (pSel) pSel.value = data.praktikan_id;
        if (stSel) stSel.value = data.status;
        if (vSel) vSel.value = data.validation_status;
        if (nInp) nInp.value = data.note || '';
        if (sub) sub.textContent = 'Mengedit: ' + data.student_name + ' pada ' + data.session_label;
        if (pBox && pLnk) {
            if (data.proof_url) {
                pLnk.href = data.proof_url;
                pBox.style.display = 'block';
            } else {
                pBox.style.display = 'none';
            }
        }
        var card = document.getElementById('recapEditorCard');
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    </script>
    <?php
    render_footer();
}
