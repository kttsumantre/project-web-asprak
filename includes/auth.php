<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $sessionDir = __DIR__ . '/../database/sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0775, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }
    session_start();
}

require_once __DIR__ . '/../config/database.php';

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
        set_flash('error', 'Sesi formulir kedaluwarsa (CSRF tidak valid). Silakan ulangi.');
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? app_url('index.php')));
        exit;
    }
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cached = null;
    if ($cached !== null && (int)$cached['id'] === (int)$_SESSION['user_id']) {
        return $cached;
    }
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT id, nim_nip, name, email, role, department, is_active FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || (int)$user['is_active'] !== 1) {
        unset($_SESSION['user_id']);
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
        'admin' => 'Admin Lab',
        'dosen' => 'Dosen Pengampu',
        'asprak' => 'Asprak / Aslab',
        'praktikan' => 'Praktikan',
        default => ucfirst($role),
    };
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('info', 'Silakan masuk terlebih dahulu untuk melanjutkan.');
        redirect('login.php');
    }
    return $user;
}

function require_role(string|array $roles): array
{
    $user = require_login();
    $allowed = is_array($roles) ? $roles : [$roles];
    if (!in_array($user['role'], $allowed, true)) {
        set_flash('error', 'Anda tidak memiliki hak akses ke halaman tersebut.');
        redirect(role_home($user['role']));
    }
    return $user;
}

function handle_file_upload(array $file, string $subFolder, array $allowedExt = ['pdf', 'doc', 'docx', 'zip', 'rar', 'txt', 'png', 'jpg', 'jpeg']): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah file. Pastikan file dipilih dan ukurannya <= 10 MB.'];
    }

    if (($file['size'] ?? 0) > 10 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Ukuran file melebihi batas maksimal 10 MB.'];
    }

    $originalName = basename((string)$file['name']);
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return ['ok' => false, 'error' => 'Format file .' . $ext . ' tidak diizinkan. Gunakan: ' . implode(', ', $allowedExt)];
    }

    $targetDir = __DIR__ . '/../uploads/' . trim($subFolder, '/');
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0775, true);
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
