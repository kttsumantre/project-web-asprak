<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = require_role('admin');
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_course') {
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $sks = max(1, (int)($_POST['sks'] ?? 1));
        $semesterId = (int)($_POST['semester_id'] ?? 1);

        if ($code === '' || $name === '') {
            set_flash('error', 'Kode dan nama mata kuliah praktikum wajib diisi.');
        } else {
            try {
                $stmt = $pdo->prepare('INSERT INTO courses (code, name, sks, semester_id) VALUES (?, ?, ?, ?)');
                $stmt->execute([$code, $name, $sks, $semesterId]);
                set_flash('success', 'Mata kuliah ' . $code . ' berhasil ditambahkan.');
            } catch (PDOException $e) {
                set_flash('error', 'Kode mata kuliah sudah ada.');
            }
        }
        redirect('admin/courses.php');
    }

    if ($action === 'create_class') {
        $courseId = (int)($_POST['course_id'] ?? 0);
        $className = trim((string)($_POST['class_name'] ?? ''));
        $room = trim((string)($_POST['room'] ?? ''));
        $day = trim((string)($_POST['schedule_day'] ?? ''));
        $time = trim((string)($_POST['schedule_time'] ?? ''));
        $dosenId = (int)($_POST['dosen_id'] ?? 0);
        $asprakId = (int)($_POST['asprak_id'] ?? 0);

        if ($courseId <= 0 || $className === '' || $room === '' || $day === '' || $time === '' || $dosenId <= 0 || $asprakId <= 0) {
            set_flash('error', 'Lengkapi seluruh data kelas dan plotting Dosen/Asprak.');
        } else {
            // Cek bentrok jadwal ruangan
            $chk = $pdo->prepare('SELECT id FROM classes WHERE room = ? AND schedule_day = ? AND schedule_time = ? LIMIT 1');
            $chk->execute([$room, $day, $time]);
            if ($chk->fetch()) {
                set_flash('error', "Jadwal bentrok! Ruangan {$room} pada hari {$day} ({$time}) sudah digunakan kelas lain.");
            } else {
                $stmt = $pdo->prepare('INSERT INTO classes (course_id, class_name, room, schedule_day, schedule_time, dosen_id, asprak_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$courseId, $className, $room, $day, $time, $dosenId, $asprakId]);
                set_flash('success', 'Kelas praktikum berhasil dibuat & di-plotting.');
            }
        }
        redirect('admin/courses.php');
    }
}

$semesters = $pdo->query('SELECT * FROM semesters ORDER BY id DESC')->fetchAll();
$courses = $pdo->query('SELECT c.*, s.name AS semester_name FROM courses c INNER JOIN semesters s ON s.id = c.semester_id ORDER BY c.code ASC')->fetchAll();
$dosens = $pdo->query("SELECT id, name, nim_nip FROM users WHERE role = 'dosen' AND is_active = 1 ORDER BY name ASC")->fetchAll();
$aspraks = $pdo->query("SELECT id, name, nim_nip FROM users WHERE role = 'asprak' AND is_active = 1 ORDER BY name ASC")->fetchAll();

$classes = $pdo->query(
    'SELECT cl.*, co.code AS course_code, co.name AS course_name, d.name AS dosen_name, a.name AS asprak_name
     FROM classes cl
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN users d ON d.id = cl.dosen_id
     INNER JOIN users a ON a.id = cl.asprak_id
     ORDER BY cl.id DESC'
)->fetchAll();

render_header('Mata Kuliah, Ruang Lab & Plotting Kelas', $user, 'admin/courses.php');
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Tambah Mata Kuliah Praktikum</h3>
                <p>Daftarkan mata kuliah praktikum pada semester aktif.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_course">
                <div class="form-row">
                    <div class="form-group">
                        <label>Kode MK</label>
                        <input type="text" name="code" placeholder="mis. IF302P" required>
                    </div>
                    <div class="form-group">
                        <label>SKS</label>
                        <input type="number" name="sks" min="1" max="4" value="1" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Nama Mata Kuliah Praktikum</label>
                    <input type="text" name="name" placeholder="mis. Praktikum Jaringan Komputer" required>
                </div>
                <div class="form-group">
                    <label>Semester</label>
                    <select name="semester_id" required>
                        <?php foreach ($semesters as $sem): ?>
                            <option value="<?= (int)$sem['id'] ?>"><?= e($sem['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">+ Tambah Mata Kuliah</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3>Buat Kelas &amp; Plotting Dosen / Asprak</h3>
                <p>Dilengkapi deteksi otomatis bentrok ruangan &amp; jam lab.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_class">
                <div class="form-group">
                    <label>Mata Kuliah</label>
                    <select name="course_id" required>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['code']) ?> — <?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Nama Kelas / Kelompok</label>
                        <input type="text" name="class_name" placeholder="mis. Kelas C - Pagi" required>
                    </div>
                    <div class="form-group">
                        <label>Ruang Laboratorium</label>
                        <input type="text" name="room" placeholder="mis. Lab Jaringan 2" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Hari</label>
                        <select name="schedule_day" required>
                            <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $d): ?>
                                <option value="<?= $d ?>"><?= $d ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Jam Praktikum</label>
                        <input type="text" name="schedule_time" placeholder="mis. 10:00 - 12:00" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Dosen Pengampu</label>
                        <select name="dosen_id" required>
                            <?php foreach ($dosens as $d): ?>
                                <option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Asprak / Aslab PJ</label>
                        <select name="asprak_id" required>
                            <?php foreach ($aspraks as $a): ?>
                                <option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?> (<?= e($a['nim_nip']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">+ Simpan Plotting Kelas</button>
            </form>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Daftar Kelas &amp; Jadwal Laboratorium</h3>
            <p>Bobot penilaian dapat disesuaikan oleh Dosen pengampu masing-masing kelas.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Mata Kuliah</th>
                    <th>Kelas</th>
                    <th>Ruang &amp; Jadwal</th>
                    <th>Dosen</th>
                    <th>Asprak / Aslab</th>
                    <th>Bobot (Pre/Prak/Lap/Resp)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($classes as $cl): ?>
                    <tr>
                        <td><strong><?= e($cl['course_code']) ?></strong> — <?= e($cl['course_name']) ?></td>
                        <td><?= e($cl['class_name']) ?></td>
                        <td><?= e($cl['room']) ?> &bull; <?= e($cl['schedule_day']) ?>, <?= e($cl['schedule_time']) ?></td>
                        <td><?= e($cl['dosen_name']) ?></td>
                        <td><span class="badge badge-asprak"><?= e($cl['asprak_name']) ?></span></td>
                        <td class="text-sm">
                            <?= (int)$cl['weight_pretest'] ?>% / <?= (int)$cl['weight_practice'] ?>% / <?= (int)$cl['weight_report'] ?>% / <?= (int)$cl['weight_responsi'] ?>%
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
