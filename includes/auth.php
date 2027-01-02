<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $sessionDir = __DIR__ . '/../database/sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0775, true);
    }
    $realSessionDir = realpath($sessionDir);
    if ($realSessionDir !== false && is_dir($realSessionDir)) {
        session_save_path($realSessionDir);
    }
    session_start();
}

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/i18n.php';

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $base = preg_replace('#/(admin|dosen|asprak|praktikan)$#', '', rtrim($scriptDir, '/'));
    $cleanPath = ltrim($path, '/');
    return ($base === '' ? '' : $base) . '/' . $cleanPath;
}

function redirect(string $path): never
{
    header('Location: ' . app_url($path));
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        set_flash('error', t('csrf_invalid'));
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? app_url('index.php')));
        exit;
    }
}

function current_user(bool $refresh = false): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cached = null;
    if (!$refresh && $cached !== null && (int)$cached['id'] === (int)$_SESSION['user_id']) {
        return $cached;
    }
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT id, nim_nip, name, email, role, department, is_active,
                github_id, github_username, github_avatar_url, github_name, github_bio,
                github_profile_url, github_repos_count, github_top_languages, github_synced_at
         FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || (int)$user['is_active'] !== 1) {
        unset($_SESSION['user_id']);
        $cached = null;
        return null;
    }
    $cached = $user;
    return $user;
}

function role_home(string $role): string
{
    return match ($role) {
        'admin' => 'admin/dashboard.php',
        'dosen' => 'dosen/dashboard.php',
        'asprak' => 'asprak/dashboard.php',
        'praktikan' => 'praktikan/dashboard.php',
        default => 'login.php',
    };
}

function role_label(string $role): string
{
    return match ($role) {
        'admin' => t('role_admin'),
        'dosen' => t('role_dosen'),
        'asprak' => t('role_asprak'),
        'praktikan' => t('role_praktikan'),
        default => ucfirst($role),
    };
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('info', t('auth_required'));
        redirect('login.php');
    }
    return $user;
}

function require_role(string|array $roles): array
{
    $user = require_login();
    $allowed = is_array($roles) ? $roles : [$roles];
    if (!in_array($user['role'], $allowed, true)) {
        set_flash('error', t('auth_forbidden'));
        redirect(role_home($user['role']));
    }
    return $user;
}

/* ==================== GLOBAL SEMESTER & MULTI-ASPRAK HELPERS ==================== */
function get_all_semesters(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM semesters ORDER BY is_active DESC, id DESC')->fetchAll();
}

function get_active_semester_id(PDO $pdo): int
{
    $id = $pdo->query('SELECT id FROM semesters WHERE is_active = 1 ORDER BY id DESC LIMIT 1')->fetchColumn();
    if ($id) {
        return (int)$id;
    }
    $fallback = $pdo->query('SELECT id FROM semesters ORDER BY id DESC LIMIT 1')->fetchColumn();
    return (int)($fallback ?: 0);
}

/**
 * Mengembalikan ID semester yang dipilih pada Global Semester Switcher (int) atau 'all'.
 */
function get_selected_semester_id(PDO $pdo): int|string
{
    if (isset($_SESSION['selected_semester_id'])) {
        if ($_SESSION['selected_semester_id'] === 'all') {
            return 'all';
        }
        $sid = (int)$_SESSION['selected_semester_id'];
        if ($sid > 0) {
            return $sid;
        }
    }
    return get_active_semester_id($pdo);
}

function get_class_aspraks(PDO $pdo, int $classId): array
{
    $stmt = $pdo->prepare(
        'SELECT u.id, u.nim_nip, u.name, u.github_username, u.github_avatar_url, u.github_top_languages, ca.is_lead
         FROM class_asprak ca
         INNER JOIN users u ON u.id = ca.asprak_id
         WHERE ca.class_id = ?
         ORDER BY ca.is_lead DESC, u.name ASC'
    );
    $stmt->execute([$classId]);
    $rows = $stmt->fetchAll();

    if (!$rows) {
        $fb = $pdo->prepare(
            'SELECT u.id, u.nim_nip, u.name, u.github_username, u.github_avatar_url, u.github_top_languages, 1 AS is_lead
             FROM classes cl INNER JOIN users u ON u.id = cl.asprak_id WHERE cl.id = ?'
        );
        $fb->execute([$classId]);
        $rows = $fb->fetchAll();
    }
    return $rows;
}

function is_asprak_of_class(PDO $pdo, int $classId, int $asprakId): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM class_asprak WHERE class_id = ? AND asprak_id = ?
         UNION
         SELECT 1 FROM classes WHERE id = ? AND asprak_id = ?
         LIMIT 1'
    );
    $stmt->execute([$classId, $asprakId, $classId, $asprakId]);
    return (bool)$stmt->fetchColumn();
}

function log_attendance_change(
    PDO $pdo,
    ?int $attendanceId,
    int $sessionId,
    int $praktikanId,
    ?string $oldStatus,
    string $newStatus,
    ?string $oldValStatus,
    string $newValStatus,
    string $note,
    int $changedBy
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO attendance_logs (attendance_id, session_id, praktikan_id, old_status, new_status, old_validation_status, new_validation_status, note, changed_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $attendanceId,
        $sessionId,
        $praktikanId,
        $oldStatus,
        $newStatus,
        $oldValStatus,
        $newValStatus,
        $note,
        $changedBy,
    ]);
}

/* ==================== FILE, SIGNATURE, SELFIE & PROOF UPLOADS ==================== */
function handle_file_upload(array $file, string $subFolder, array $allowedExt = ['pdf', 'doc', 'docx', 'zip', 'rar', 'txt', 'png', 'jpg', 'jpeg'], int $maxBytes = 10485760): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah file. Pastikan file dipilih dan ukurannya sesuai batas.'];
    }

    if (($file['size'] ?? 0) > $maxBytes) {
        $mb = round($maxBytes / (1024 * 1024), 1);
        return ['ok' => false, 'error' => "Ukuran file melebihi batas maksimal {$mb} MB."];
    }

    $originalName = basename((string)$file['name']);
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return ['ok' => false, 'error' => 'Format file .' . $ext . ' tidak diizinkan. Gunakan: ' . implode(', ', $allowedExt)];
    }

    $targetDir = __DIR__ . '/../uploads/' . trim($subFolder, '/');
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
        return ['ok' => false, 'error' => 'Folder unggahan tidak dapat dibuat di server. Periksa izin folder uploads/.'];
    }
    if (!is_writable($targetDir)) {
        return ['ok' => false, 'error' => 'Folder unggahan tidak memiliki izin tulis (permission denied).'];
    }

    $safeName = date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    $destPath = $targetDir . '/' . $safeName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['ok' => false, 'error' => 'Sistem gagal menyimpan file ke direktori unggahan.'];
    }

    return [
        'ok' => true,
        'relative_path' => trim($subFolder, '/') . '/' . $safeName,
        'original_name' => $originalName,
    ];
}

function save_proof_upload(array $file): array
{
    return handle_file_upload($file, 'proofs', ['jpg', 'jpeg', 'png', 'pdf'], 2 * 1024 * 1024);
}

function save_signature_data_url(string $dataUrl, string $prefix = 'sig'): array
{
    if (!preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=\r\n]+)$/', $dataUrl, $m)) {
        return ['ok' => false, 'error' => 'Tanda tangan digital wajib diisi pada kotak tanda tangan.'];
    }

    $binary = base64_decode($m[1], true);
    if ($binary === false || strlen($binary) < 250 || strlen($binary) > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Data tanda tangan tidak valid atau kosong. Silakan goreskan tanda tangan Anda.'];
    }

    $targetDir = __DIR__ . '/../uploads/signatures';
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
        return ['ok' => false, 'error' => 'Folder tanda tangan (uploads/signatures) gagal dibuat. Periksa izin server.'];
    }
    if (!is_writable($targetDir)) {
        return ['ok' => false, 'error' => 'Folder uploads/signatures tidak dapat ditulis. Periksa izin folder.'];
    }

    $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'sig';
    $filename = $safePrefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.png';
    $destPath = $targetDir . '/' . $filename;

    if (file_put_contents($destPath, $binary) === false) {
        return ['ok' => false, 'error' => 'Gagal menyimpan gambar tanda tangan ke server.'];
    }

    return [
        'ok' => true,
        'relative_path' => 'signatures/' . $filename,
    ];
}

function save_selfie_upload(string $dataUrl = '', ?array $fileUpload = null, string $prefix = 'selfie'): array
{
    $targetDir = __DIR__ . '/../uploads/selfies';
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
        return ['ok' => false, 'error' => 'Folder foto selfie (uploads/selfies) gagal dibuat. Periksa izin server.'];
    }
    if (!is_writable($targetDir)) {
        return ['ok' => false, 'error' => 'Folder uploads/selfies tidak dapat ditulis. Periksa izin folder.'];
    }
    $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'selfie';

    if ($dataUrl !== '' && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/=\r\n]+)$/i', $dataUrl, $m)) {
        $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
        $binary = base64_decode($m[2], true);
        if ($binary === false || strlen($binary) < 800 || strlen($binary) > 6 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Foto wajah tidak valid atau terlalu kecil. Silakan ambil foto ulang.'];
        }
        $filename = $safePrefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destPath = $targetDir . '/' . $filename;
        if (file_put_contents($destPath, $binary) === false) {
            return ['ok' => false, 'error' => 'Gagal menyimpan foto wajah ke server.'];
        }
        return ['ok' => true, 'relative_path' => 'selfies/' . $filename];
    }

    if (is_array($fileUpload) && !empty($fileUpload['name']) && ($fileUpload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        if (($fileUpload['size'] ?? 0) > 6 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Ukuran foto wajah maksimal 6 MB.'];
        }
        $imgInfo = @getimagesize($fileUpload['tmp_name']);
        if ($imgInfo === false || !in_array($imgInfo['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return ['ok' => false, 'error' => 'File foto wajah harus berupa gambar JPG, PNG, atau WebP.'];
        }
        $ext = match ($imgInfo['mime']) {
            'image/png'  => 'png',
            'image/webp' => 'webp',
            default      => 'jpg',
        };
        $filename = $safePrefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destPath = $targetDir . '/' . $filename;
        if (!move_uploaded_file($fileUpload['tmp_name'], $destPath)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan file foto wajah ke server.'];
        }
        return ['ok' => true, 'relative_path' => 'selfies/' . $filename];
    }

    return ['ok' => false, 'error' => 'Foto wajah (selfie) wajib diambil sebelum mengirim absensi.'];
}

function format_map_link(?float $lat, ?float $lng): ?string
{
    if ($lat === null || $lng === null) {
        return null;
    }
    return sprintf('https://www.google.com/maps?q=%.6f,%.6f', $lat, $lng);
}

/**
 * Membaca file CSV dengan deteksi delimiter otomatis (koma ',' atau titik koma ';')
 * dan pembersihan UTF-8 BOM agar kompatibel dengan Excel Indonesia maupun internasional.
 */
function read_csv_rows(string $tmpFile): array
{
    $fh = @fopen($tmpFile, 'r');
    if (!$fh) {
        return [];
    }
    $firstLine = fgets($fh);
    rewind($fh);

    $delimiter = ',';
    if ($firstLine !== false) {
        $commaCount = substr_count($firstLine, ',');
        $semiCount  = substr_count($firstLine, ';');
        if ($semiCount > $commaCount) {
            $delimiter = ';';
        }
    }

    $rows = [];
    $isFirst = true;
    while (($cols = fgetcsv($fh, 0, $delimiter)) !== false) {
        if ($cols === [null] || $cols === []) {
            continue;
        }
        if ($isFirst && isset($cols[0])) {
            $cols[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$cols[0]);
            $isFirst = false;
        }
        $rows[] = array_map(static fn($v) => trim((string)$v), $cols);
    }
    fclose($fh);
    return $rows;
}
