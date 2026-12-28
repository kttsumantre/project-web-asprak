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
        $token = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

        $stmt = $pdo->prepare('INSERT INTO sessions (class_id, module_id, session_date, token, is_open, bap_summary, created_by) VALUES (?, ?, ?, ?, 1, ?, ?)');
        $stmt->execute([$selectedClassId, $moduleId, $sessionDate, $token, $bapSummary, $asprakId]);
        $newSessionId = (int)$pdo->lastInsertId();
        set_flash('success', "Sesi pertemuan dibuka! Bagikan token presensi: {$token} kepada praktikan.");
        redirect('asprak/sessions.php?class_id=' . $selectedClassId . '&session_id=' . $newSessionId);
    }

    if ($action === 'toggle_session') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $pdo->prepare('UPDATE sessions SET is_open = CASE WHEN is_open = 1 THEN 0 ELSE 1 END WHERE id = ? AND class_id = ?')->execute([$sessionId, $selectedClassId]);
        set_flash('success', 'Status buka/tutup token presensi diperbarui.');
        redirect('asprak/sessions.php?class_id=' . $selectedClassId . '&session_id=' . $sessionId);
    }

    if ($action === 'update_bap') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $bapSummary = trim((string)($_POST['bap_summary'] ?? ''));
        $pdo->prepare('UPDATE sessions SET bap_summary = ? WHERE id = ? AND class_id = ?')->execute([$bapSummary, $sessionId, $selectedClassId]);
        set_flash('success', 'Berita Acara Praktikum (BAP) berhasil diperbarui.');
        redirect('asprak/sessions.php?class_id=' . $selectedClassId . '&session_id=' . $sessionId);
    }

    if ($action === 'save_attendance') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $statuses = $_POST['attendance'] ?? [];
        if ($sessionId > 0 && is_array($statuses)) {
            $stmtUpsert = $pdo->prepare(
                'INSERT INTO attendances (session_id, praktikan_id, status, checked_at)
                 VALUES (?, ?, ?, datetime("now", "localtime"))
                 ON CONFLICT(session_id, praktikan_id) DO UPDATE SET status = excluded.status, checked_at = excluded.checked_at'
            );
            foreach ($statuses as $praktikanId => $status) {
                if (in_array($status, ['hadir', 'izin', 'sakit', 'alpha'], true)) {
                    $stmtUpsert->execute([$sessionId, (int)$praktikanId, $status]);
                }
            }
            set_flash('success', 'Daftar kehadiran praktikan berhasil disimpan.');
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
                (SELECT COUNT(*) FROM attendances a WHERE a.session_id = s.id AND a.status = "hadir") AS hadir_count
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
            'SELECT u.id AS praktikan_id, u.nim_nip, u.name, a.status, a.checked_at
             FROM enrollments e
             INNER JOIN users u ON u.id = e.praktikan_id
             LEFT JOIN attendances a ON a.session_id = ? AND a.praktikan_id = u.id
             WHERE e.class_id = ?
             ORDER BY u.nim_nip ASC'
        );
        $stmtAtt->execute([(int)$selectedSession['id'], $selectedClassId]);
        $attendanceRows = $stmtAtt->fetchAll();
    }
}

render_header('Presensi Token & Berita Acara Praktikum (BAP)', $user, 'asprak/sessions.php');
?>

<div class="card">
    <div class="card-body">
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
    </div>
</div>

<?php if ($selectedClass): ?>
<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Buka Sesi Pertemuan Baru</h3>
                <p>Sistem otomatis membuat kode token presensi untuk praktikan.</p>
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
                    <label>Ringkasan Berita Acara Praktikum (BAP)</label>
                    <textarea name="bap_summary" placeholder="Catat materi yang dibahas, kendala perangkat lab, atau catatan khusus..."></textarea>
                </div>
                <button type="submit" class="btn btn-primary">+ Buka Sesi &amp; Generate Token</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3>Riwayat Sesi &amp; Token Presensi</h3>
                <p>Pilih sesi untuk mengelola absensi dan memperbarui BAP.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Tanggal &amp; Modul</th>
                        <th>Token</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <tr>
                            <td>
                                <div class="font-bold"><?= e($s['session_date']) ?></div>
                                <div class="text-xs text-muted"><?= e($s['module_title'] ?: 'Sesi Umum') ?> &bull; Hadir: <?= (int)$s['hadir_count'] ?></div>
                            </td>
                            <td><span class="token-box"><?= e($s['token']) ?></span></td>
                            <td>
                                <?php if ((int)$s['is_open'] === 1): ?>
                                    <span class="badge badge-success">Dibuka</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Ditutup</span>
                                <?php endif; ?>
                            </td>
                            <td class="flex gap-2">
                                <a href="?class_id=<?= $selectedClassId ?>&session_id=<?= (int)$s['id'] ?>" class="btn btn-outline btn-sm">Kelola</a>
                                <form method="POST">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_session">
                                    <input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>">
                                    <button type="submit" class="btn btn-sm <?= (int)$s['is_open'] === 1 ? 'btn-warning' : 'btn-success' ?>">
                                        <?= (int)$s['is_open'] === 1 ? 'Tutup' : 'Buka' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$sessions): ?>
                        <tr><td colspan="4" class="empty-state">Belum ada sesi pertemuan.</td></tr>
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
            <h3>Daftar Hadir &amp; BAP — <?= e($selectedSession['session_date']) ?> (Token: <?= e($selectedSession['token']) ?>)</h3>
            <p>Status BAP: <strong><?= $selectedSession['bap_status'] === 'verified' ? 'Terverifikasi Dosen' : 'Menunggu Verifikasi Dosen' ?></strong></p>
        </div>
    </div>
    <div class="card-body">
        <form method="POST" class="mb-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_bap">
            <input type="hidden" name="session_id" value="<?= (int)$selectedSession['id'] ?>">
            <div class="form-group">
                <label>Isi Berita Acara Praktikum (BAP)</label>
                <textarea name="bap_summary"><?= e($selectedSession['bap_summary']) ?></textarea>
            </div>
            <button type="submit" class="btn btn-outline btn-sm">Simpan Perubahan BAP</button>
        </form>

        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_attendance">
            <input type="hidden" name="session_id" value="<?= (int)$selectedSession['id'] ?>">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>NIM</th>
                            <th>Nama Praktikan</th>
                            <th>Status Kehadiran</th>
                            <th>Waktu Tercatat</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attendanceRows as $row): ?>
                            <?php $curStatus = $row['status'] ?? 'alpha'; ?>
                            <tr>
                                <td class="font-bold"><?= e($row['nim_nip']) ?></td>
                                <td><?= e($row['name']) ?></td>
                                <td>
                                    <select name="attendance[<?= (int)$row['praktikan_id'] ?>]" style="max-width:170px;">
                                        <option value="hadir" <?= $curStatus === 'hadir' ? 'selected' : '' ?>>Hadir</option>
                                        <option value="izin" <?= $curStatus === 'izin' ? 'selected' : '' ?>>Izin</option>
                                        <option value="sakit" <?= $curStatus === 'sakit' ? 'selected' : '' ?>>Sakit</option>
                                        <option value="alpha" <?= $curStatus === 'alpha' ? 'selected' : '' ?>>Alpha / Belum Absen</option>
                                    </select>
                                </td>
                                <td class="text-sm text-muted"><?= e($row['checked_at'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="mt-4">
                <button type="submit" class="btn btn-primary">Simpan Presensi Manual</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php render_footer(); ?>
