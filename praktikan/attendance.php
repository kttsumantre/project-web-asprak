<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = require_role('praktikan');
$pdo = get_db();
$praktikanId = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $token = strtoupper(trim((string)($_POST['token'] ?? '')));

    if ($token === '') {
        set_flash('error', 'Masukkan kode token presensi dari Asprak.');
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
        set_flash('error', 'Token presensi tidak ditemukan atau Anda tidak terdaftar pada kelas sesi tersebut.');
    } elseif ((int)$session['is_open'] !== 1) {
        set_flash('error', 'Sesi presensi untuk token tersebut sudah ditutup oleh Asprak.');
    } else {
        $stmtUpsert = $pdo->prepare(
            'INSERT INTO attendances (session_id, praktikan_id, status, checked_at)
             VALUES (?, ?, "hadir", datetime("now", "localtime"))
             ON CONFLICT(session_id, praktikan_id) DO UPDATE SET status = "hadir", checked_at = excluded.checked_at'
        );
        $stmtUpsert->execute([(int)$session['id'], $praktikanId]);
        set_flash('success', "Presensi berhasil dicatat Hadir untuk {$session['course_code']} ({$session['class_name']})!");
    }
    redirect('praktikan/attendance.php');
}

$stmtHistory = $pdo->prepare(
    'SELECT s.session_date, s.is_open, cl.class_name, co.code AS course_code, co.name AS course_name,
            m.title AS module_title, a.status, a.checked_at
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

render_header('Presensi Mandiri & Riwayat Kehadiran', $user, 'praktikan/attendance.php');
?>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Input Token Presensi Sesi</h3>
            <p>Masukkan kode 6 karakter yang dibagikan oleh Asprak saat sesi praktikum dibuka (contoh demo aktif: <strong>PHP202</strong>).</p>
        </div>
    </div>
    <div class="card-body">
        <form method="POST" class="flex items-center gap-3 flex-wrap">
            <?= csrf_field() ?>
            <input type="text" name="token" placeholder="CONTOH: PHP202" maxlength="12" required style="max-width:260px;text-transform:uppercase;font-weight:700;letter-spacing:0.08em;">
            <button type="submit" class="btn btn-primary">&#10003; Catat Kehadiran Saya</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Riwayat Kehadiran Praktikum</h3>
            <p>Pastikan kehadiran memenuhi batas minimal agar dapat mengikuti responsi/UAP.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Kelas &amp; Modul</th>
                    <th>Status Sesi</th>
                    <th>Status Kehadiran</th>
                    <th>Waktu Tercatat</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($history as $h): ?>
                    <?php
                        $st = $h['status'] ?? 'belum';
                        $badge = match ($st) {
                            'hadir' => '<span class="badge badge-success">Hadir</span>',
                            'izin'  => '<span class="badge badge-info">Izin</span>',
                            'sakit' => '<span class="badge badge-warning">Sakit</span>',
                            'alpha' => '<span class="badge badge-danger">Alpha</span>',
                            default => '<span class="badge badge-neutral">Belum Presensi</span>',
                        };
                    ?>
                    <tr>
                        <td class="font-bold"><?= e($h['session_date']) ?></td>
                        <td>
                            <div><strong><?= e($h['course_code']) ?></strong> — <?= e($h['module_title'] ?: 'Sesi Praktikum') ?></div>
                            <div class="text-xs text-muted"><?= e($h['class_name']) ?></div>
                        </td>
                        <td>
                            <?= (int)$h['is_open'] === 1 ? '<span class="badge badge-success">Dibuka</span>' : '<span class="badge badge-neutral">Ditutup</span>' ?>
                        </td>
                        <td><?= $badge ?></td>
                        <td class="text-sm text-muted"><?= e($h['checked_at'] ?: '-') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$history): ?>
                    <tr><td colspan="5" class="empty-state">Belum ada riwayat sesi praktikum.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
