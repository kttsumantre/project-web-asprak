<?php
declare(strict_types=1);

/**
 * Konfigurasi Database SIM-LAB
 * Default menggunakan SQLite agar langsung berjalan tanpa setup server database.
 * Untuk berpindah ke MySQL (mis. XAMPP), ubah DB_DRIVER menjadi 'mysql'
 * dan import file database/schema_mysql.sql ke phpMyAdmin.
 */
define('DB_DRIVER', getenv('SIMLAB_DB_DRIVER') ?: 'sqlite'); // 'sqlite' atau 'mysql'
define('SQLITE_PATH', __DIR__ . '/../database/simlab.sqlite');

// Konfigurasi MySQL (digunakan jika DB_DRIVER === 'mysql')
define('MYSQL_HOST', getenv('SIMLAB_DB_HOST') ?: '127.0.0.1');
define('MYSQL_PORT', getenv('SIMLAB_DB_PORT') ?: '3306');
define('MYSQL_DB',   getenv('SIMLAB_DB_NAME') ?: 'simlab_asprak');
define('MYSQL_USER', getenv('SIMLAB_DB_USER') ?: 'root');
define('MYSQL_PASS', getenv('SIMLAB_DB_PASS') ?: '');

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (DB_DRIVER === 'mysql') {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', MYSQL_HOST, MYSQL_PORT, MYSQL_DB);
        $pdo = new PDO($dsn, MYSQL_USER, MYSQL_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        return $pdo;
    }

    $dbDir = dirname(SQLITE_PATH);
    if (!is_dir($dbDir)) {
        mkdir($dbDir, 0775, true);
    }

    $isNew = !file_exists(SQLITE_PATH) || filesize(SQLITE_PATH) === 0;
    $pdo = new PDO('sqlite:' . SQLITE_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON;');

    if ($isNew) {
        initialize_sqlite_schema($pdo);
        seed_initial_data($pdo);
    } else {
        ensure_sqlite_migrations($pdo);
    }

    return $pdo;
}

function sqlite_has_column(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->query("PRAGMA table_info({$table})");
    foreach ($stmt->fetchAll() as $col) {
        if (($col['name'] ?? '') === $column) {
            return true;
        }
    }
    return false;
}

/**
 * Migrasi otomatis yang aman bagi database SQLite yang sudah ada sebelumnya.
 */
function ensure_sqlite_migrations(PDO $pdo): void
{
    $userColumns = [
        'github_username'    => 'TEXT DEFAULT NULL',
        'github_avatar_url'  => 'TEXT DEFAULT NULL',
        'github_name'        => 'TEXT DEFAULT NULL',
        'github_bio'         => 'TEXT DEFAULT NULL',
        'github_profile_url' => 'TEXT DEFAULT NULL',
        'github_repos_count' => 'INTEGER DEFAULT NULL',
        'github_synced_at'   => 'TEXT DEFAULT NULL',
    ];
    foreach ($userColumns as $col => $def) {
        if (!sqlite_has_column($pdo, 'users', $col)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN {$col} {$def}");
        }
    }

    $sessionColumns = [
        'asprak_signature_path' => 'TEXT DEFAULT NULL',
        'asprak_latitude'       => 'REAL DEFAULT NULL',
        'asprak_longitude'      => 'REAL DEFAULT NULL',
        'asprak_location_label' => 'TEXT DEFAULT NULL',
        'asprak_accuracy'       => 'REAL DEFAULT NULL',
    ];
    foreach ($sessionColumns as $col => $def) {
        if (!sqlite_has_column($pdo, 'sessions', $col)) {
            $pdo->exec("ALTER TABLE sessions ADD COLUMN {$col} {$def}");
        }
    }

    $attendanceColumns = [
        'signature_path'    => 'TEXT DEFAULT NULL',
        'selfie_path'       => 'TEXT DEFAULT NULL',
        'latitude'          => 'REAL DEFAULT NULL',
        'longitude'         => 'REAL DEFAULT NULL',
        'location_label'    => 'TEXT DEFAULT NULL',
        'location_accuracy' => 'REAL DEFAULT NULL',
        'validation_status' => "TEXT NOT NULL DEFAULT 'approved'",
        'validated_by'      => 'INTEGER DEFAULT NULL',
        'validated_at'      => 'TEXT DEFAULT NULL',
        'validation_note'   => 'TEXT DEFAULT NULL',
    ];
    foreach ($attendanceColumns as $col => $def) {
        if (!sqlite_has_column($pdo, 'attendances', $col)) {
            $pdo->exec("ALTER TABLE attendances ADD COLUMN {$col} {$def}");
        }
    }
}

function initialize_sqlite_schema(PDO $pdo): void
{
    $sql = <<<'SQL'
    CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nim_nip TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        role TEXT NOT NULL CHECK(role IN ('admin', 'dosen', 'asprak', 'praktikan')),
        department TEXT DEFAULT 'Teknik Informatika',
        is_active INTEGER NOT NULL DEFAULT 1,
        github_username TEXT DEFAULT NULL,
        github_avatar_url TEXT DEFAULT NULL,
        github_name TEXT DEFAULT NULL,
        github_bio TEXT DEFAULT NULL,
        github_profile_url TEXT DEFAULT NULL,
        github_repos_count INTEGER DEFAULT NULL,
        github_synced_at TEXT DEFAULT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
    );

    CREATE TABLE IF NOT EXISTS semesters (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        is_active INTEGER NOT NULL DEFAULT 1
    );

    CREATE TABLE IF NOT EXISTS courses (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        sks INTEGER NOT NULL DEFAULT 1,
        semester_id INTEGER NOT NULL,
        FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS classes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        course_id INTEGER NOT NULL,
        class_name TEXT NOT NULL,
        room TEXT NOT NULL,
        schedule_day TEXT NOT NULL,
        schedule_time TEXT NOT NULL,
        dosen_id INTEGER NOT NULL,
        asprak_id INTEGER NOT NULL,
        weight_pretest INTEGER NOT NULL DEFAULT 15,
        weight_practice INTEGER NOT NULL DEFAULT 25,
        weight_report INTEGER NOT NULL DEFAULT 35,
        weight_responsi INTEGER NOT NULL DEFAULT 25,
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
        FOREIGN KEY (dosen_id) REFERENCES users(id),
        FOREIGN KEY (asprak_id) REFERENCES users(id)
    );

    CREATE TABLE IF NOT EXISTS enrollments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        class_id INTEGER NOT NULL,
        praktikan_id INTEGER NOT NULL,
        responsi_score REAL DEFAULT NULL,
        final_score REAL DEFAULT NULL,
        final_grade TEXT DEFAULT NULL,
        validation_status TEXT NOT NULL DEFAULT 'draft' CHECK(validation_status IN ('draft', 'submitted', 'approved', 'revision')),
        dosen_note TEXT DEFAULT NULL,
        validated_by INTEGER DEFAULT NULL,
        validated_at TEXT DEFAULT NULL,
        UNIQUE(class_id, praktikan_id),
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (praktikan_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (validated_by) REFERENCES users(id)
    );

    CREATE TABLE IF NOT EXISTS modules (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        class_id INTEGER NOT NULL,
        meeting_no INTEGER NOT NULL,
        title TEXT NOT NULL,
        description TEXT DEFAULT '',
        file_path TEXT DEFAULT NULL,
        original_filename TEXT DEFAULT NULL,
        deadline TEXT DEFAULT NULL,
        created_by INTEGER NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (created_by) REFERENCES users(id)
    );

    CREATE TABLE IF NOT EXISTS sessions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        class_id INTEGER NOT NULL,
        module_id INTEGER DEFAULT NULL,
        session_date TEXT NOT NULL,
        token TEXT NOT NULL,
        is_open INTEGER NOT NULL DEFAULT 1,
        bap_summary TEXT DEFAULT '',
        bap_status TEXT NOT NULL DEFAULT 'pending' CHECK(bap_status IN ('pending', 'verified')),
        asprak_signature_path TEXT DEFAULT NULL,
        asprak_latitude REAL DEFAULT NULL,
        asprak_longitude REAL DEFAULT NULL,
        asprak_location_label TEXT DEFAULT NULL,
        asprak_accuracy REAL DEFAULT NULL,
        created_by INTEGER NOT NULL,
        verified_by INTEGER DEFAULT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE SET NULL,
        FOREIGN KEY (created_by) REFERENCES users(id),
        FOREIGN KEY (verified_by) REFERENCES users(id)
    );

    CREATE TABLE IF NOT EXISTS attendances (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        session_id INTEGER NOT NULL,
        praktikan_id INTEGER NOT NULL,
        status TEXT NOT NULL DEFAULT 'hadir' CHECK(status IN ('hadir', 'izin', 'sakit', 'alpha')),
        signature_path TEXT DEFAULT NULL,
        selfie_path TEXT DEFAULT NULL,
        latitude REAL DEFAULT NULL,
        longitude REAL DEFAULT NULL,
        location_label TEXT DEFAULT NULL,
        location_accuracy REAL DEFAULT NULL,
        validation_status TEXT NOT NULL DEFAULT 'pending' CHECK(validation_status IN ('pending', 'approved', 'rejected')),
        validated_by INTEGER DEFAULT NULL,
        validated_at TEXT DEFAULT NULL,
        validation_note TEXT DEFAULT NULL,
        checked_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
        UNIQUE(session_id, praktikan_id),
        FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
        FOREIGN KEY (praktikan_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (validated_by) REFERENCES users(id)
    );

    CREATE TABLE IF NOT EXISTS submissions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        module_id INTEGER NOT NULL,
        praktikan_id INTEGER NOT NULL,
        file_path TEXT NOT NULL,
        original_filename TEXT NOT NULL,
        student_note TEXT DEFAULT '',
        submitted_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
        pretest_score REAL DEFAULT NULL,
        practice_score REAL DEFAULT NULL,
        report_score REAL DEFAULT NULL,
        asprak_feedback TEXT DEFAULT '',
        status TEXT NOT NULL DEFAULT 'submitted' CHECK(status IN ('submitted', 'graded', 'revision')),
        graded_by INTEGER DEFAULT NULL,
        graded_at TEXT DEFAULT NULL,
        UNIQUE(module_id, praktikan_id),
        FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
        FOREIGN KEY (praktikan_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (graded_by) REFERENCES users(id)
    );
SQL;
    $pdo->exec($sql);
}

function seed_initial_data(PDO $pdo): void
{
    $defaultPassword = password_hash('123456', PASSWORD_DEFAULT);

    // 1. Seed Users (4 Roles) + contoh koneksi GitHub untuk Asprak & Praktikan
    $users = [
        ['ADM001', 'Ketut Admin Lab', 'admin@lab.ac.id', $defaultPassword, 'admin', 'Laboratorium Komputer Terpadu', 'kttsumantre', 'https://github.com/kttsumantre.png?size=200', 'https://github.com/kttsumantre'],
        ['DSN001', 'Dr. Budi Santoso, M.Kom.', 'dosen@lab.ac.id', $defaultPassword, 'dosen', 'Teknik Informatika', null, null, null],
        ['DSN002', 'Rina Wijaya, M.T.', 'rina.dosen@lab.ac.id', $defaultPassword, 'dosen', 'Sistem Informasi', null, null, null],
        ['ASP001', 'Dimas Pratama', 'asprak@lab.ac.id', $defaultPassword, 'asprak', 'Teknik Informatika', 'octocat', 'https://github.com/octocat.png?size=200', 'https://github.com/octocat'],
        ['ASP002', 'Siti Rahmawati', 'siti.asprak@lab.ac.id', $defaultPassword, 'asprak', 'Sistem Informasi', null, null, null],
        ['230101001', 'Andi Saputra', 'praktikan@lab.ac.id', $defaultPassword, 'praktikan', 'Teknik Informatika', 'kttsumantre', 'https://github.com/kttsumantre.png?size=200', 'https://github.com/kttsumantre'],
        ['230101002', 'Nadia Putri Lestari', 'nadia@lab.ac.id', $defaultPassword, 'praktikan', 'Teknik Informatika', null, null, null],
        ['230101003', 'Fajar Nugroho', 'fajar@lab.ac.id', $defaultPassword, 'praktikan', 'Teknik Informatika', null, null, null],
    ];

    $stmtUser = $pdo->prepare(
        'INSERT INTO users (nim_nip, name, email, password_hash, role, department, github_username, github_avatar_url, github_profile_url)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($users as $u) {
        $stmtUser->execute($u);
    }

    // 2. Semester
    $pdo->exec("INSERT INTO semesters (name, is_active) VALUES ('Ganjil 2026/2027', 1)");

    // 3. Courses
    $pdo->exec("INSERT INTO courses (code, name, sks, semester_id) VALUES
        ('IF201P', 'Praktikum Pemrograman Web', 1, 1),
        ('IF204P', 'Praktikum Basis Data', 1, 1)
    ");

    // 4. Classes (dosen_id=2,3; asprak_id=4,5)
    $pdo->exec("INSERT INTO classes (course_id, class_name, room, schedule_day, schedule_time, dosen_id, asprak_id, weight_pretest, weight_practice, weight_report, weight_responsi) VALUES
        (1, 'Kelas A - Web Fullstack', 'Lab RPL 1', 'Senin', '08:00 - 10:00', 2, 4, 15, 25, 35, 25),
        (2, 'Kelas B - Basis Data', 'Lab Basis Data', 'Rabu', '13:00 - 15:00', 2, 4, 20, 20, 35, 25)
    ");

    // 5. Enrollments (praktikan_id = 6, 7, 8)
    $pdo->exec("INSERT INTO enrollments (class_id, praktikan_id, responsi_score, final_score, final_grade, validation_status, dosen_note) VALUES
        (1, 6, 88, 86.55, 'A', 'submitted', NULL),
        (1, 7, 92, 90.85, 'A', 'approved', 'Sangat baik, laporan rapi dan tepat waktu.'),
        (1, 8, 76, 77.75, 'B+', 'draft', NULL),
        (2, 6, NULL, NULL, NULL, 'draft', NULL),
        (2, 7, NULL, NULL, NULL, 'draft', NULL)
    ");

    // Pastikan folder upload dan file contoh tersedia
    $modDir = __DIR__ . '/../uploads/modules';
    $repDir = __DIR__ . '/../uploads/reports';
    $sigDir = __DIR__ . '/../uploads/signatures';
    $selfieDir = __DIR__ . '/../uploads/selfies';
    foreach ([$modDir, $repDir, $sigDir, $selfieDir] as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
    }

    $sampleMod = $modDir . '/modul1_html_css.txt';
    file_put_contents($sampleMod, "MODUL 1: HTML5 SEMANTIK & CSS MODERN\n\nTujuan:\n1. Memahami struktur dokumen HTML5.\n2. Menerapkan layout Flexbox dan CSS Grid.\n\nTugas Laporan:\nBuat halaman profil laboratorium responsif dan unggah laporan hasil uji coba.");

    $sampleRep1 = $repDir . '/laporan_andi_modul1.txt';
    file_put_contents($sampleRep1, "LAPORAN PRAKTIKUM MODUL 1\nNama: Andi Saputra (230101001)\nHasil: Implementasi halaman responsif berhasil diuji pada desktop & mobile.");

    $sampleRep2 = $repDir . '/laporan_nadia_modul1.txt';
    file_put_contents($sampleRep2, "LAPORAN PRAKTIKUM MODUL 1\nNama: Nadia Putri Lestari (230101002)\nHasil: Layout Flexbox & Grid lengkap beserta analisis performa.");

    // 6. Modules
    $pdo->exec("INSERT INTO modules (class_id, meeting_no, title, description, file_path, original_filename, deadline, created_by) VALUES
        (1, 1, 'Modul 1: HTML5 Semantik & CSS Grid', 'Membangun struktur halaman web responsif menggunakan Flexbox dan Grid.', 'modules/modul1_html_css.txt', 'Modul_1_HTML_CSS.txt', '2026-12-26 23:59', 2),
        (1, 2, 'Modul 2: PHP Dasar & Form Handling', 'Membuat pemrosesan form POST/GET, validasi input, dan session di PHP.', NULL, NULL, '2027-01-05 23:59', 2),
        (2, 1, 'Modul 1: Perancangan ERD & Normalisasi', 'Merancang skema relasional hingga bentuk normal ketiga (3NF).', NULL, NULL, '2027-01-06 23:59', 2)
    ");

    // 7. Sessions & BAP (lengkap dengan lokasi contoh)
    $pdo->exec("INSERT INTO sessions (class_id, module_id, session_date, token, is_open, bap_summary, bap_status, asprak_latitude, asprak_longitude, asprak_location_label, created_by, verified_by) VALUES
        (1, 1, '2026-12-21', 'WEB101', 0, 'Seluruh praktikan hadir tepat waktu dan menyelesaikan latihan layout grid.', 'verified', -8.670458, 115.212629, 'Lab RPL 1 — Gedung Teknik', 4, 2),
        (1, 2, '2026-12-28', 'PHP202', 1, 'Sesi praktikum PHP Form Handling sedang berlangsung di Lab RPL 1.', 'pending', -8.670458, 115.212629, 'Lab RPL 1 — Gedung Teknik', 4, NULL)
    ");

    // 8. Attendances (termasuk contoh 1 pending validasi untuk didemokan di portal Asprak)
    $pdo->exec("INSERT INTO attendances (session_id, praktikan_id, status, latitude, longitude, location_label, validation_status, validated_by, validated_at) VALUES
        (1, 6, 'hadir', -8.670460, 115.212632, 'Lab RPL 1 (Area Kampus)', 'approved', 4, datetime('now', '-5 days')),
        (1, 7, 'hadir', -8.670455, 115.212625, 'Lab RPL 1 (Area Kampus)', 'approved', 4, datetime('now', '-5 days')),
        (1, 8, 'izin', NULL, NULL, 'Izin kegiatan organisasi', 'approved', 4, datetime('now', '-5 days')),
        (2, 7, 'hadir', -8.670462, 115.212630, 'Lab RPL 1 (GPS Terdeteksi)', 'pending', NULL, NULL)
    ");

    // 9. Submissions
    $pdo->exec("INSERT INTO submissions (module_id, praktikan_id, file_path, original_filename, student_note, pretest_score, practice_score, report_score, asprak_feedback, status, graded_by, graded_at) VALUES
        (1, 6, 'reports/laporan_andi_modul1.txt', 'Laporan_Modul1_Andi.txt', 'Sudah melampirkan screenshot tampilan mobile.', 85, 84, 88, 'Struktur HTML rapi, tambahkan penjelasan media query di bab pembahasan.', 'graded', 4, datetime('now', '-2 days')),
        (1, 7, 'reports/laporan_nadia_modul1.txt', 'Laporan_Modul1_Nadia.txt', 'Lengkap beserta source code.', 90, 90, 91, 'Sangat baik! Analisis lengkap dan bersih.', 'graded', 4, datetime('now', '-2 days')),
        (1, 8, 'reports/laporan_andi_modul1.txt', 'Laporan_Modul1_Fajar.txt', 'Mohon koreksinya kak.', 75, 78, 80, 'Cukup baik, perbaiki penamaan class CSS.', 'graded', 4, datetime('now', '-1 days')),
        (2, 7, 'reports/laporan_nadia_modul1.txt', 'Laporan_Modul2_Nadia.txt', 'Upload laporan modul 2 lebih awal.', NULL, NULL, NULL, '', 'submitted', NULL, NULL)
    ");
}
