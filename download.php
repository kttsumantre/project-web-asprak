<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_login();
$pdo = get_db();

$type = $_GET['type'] ?? '';
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0 || !in_array($type, ['module', 'submission', 'att_signature', 'att_selfie', 'session_signature'], true)) {
    http_response_code(400);
    exit('Permintaan berkas tidak valid.');
}

$filePath = null;
$downloadName = null;
$inlineImage = false;
$inlineMime = 'image/png';

if ($type === 'module') {
    $stmt = $pdo->prepare('SELECT m.file_path, m.original_filename, m.class_id, c.dosen_id, c.asprak_id FROM modules m INNER JOIN classes c ON c.id = m.class_id WHERE m.id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || empty($row['file_path'])) {
        http_response_code(404);
        exit('File modul tidak ditemukan.');
    }

    $allowed = $user['role'] === 'admin'
        || ($user['role'] === 'dosen' && (int)$row['dosen_id'] === (int)$user['id'])
        || ($user['role'] === 'asprak' && (int)$row['asprak_id'] === (int)$user['id']);

    if (!$allowed && $user['role'] === 'praktikan') {
        $chk = $pdo->prepare('SELECT 1 FROM enrollments WHERE class_id = ? AND praktikan_id = ?');
        $chk->execute([$row['class_id'], $user['id']]);
        $allowed = (bool)$chk->fetchColumn();
    }

    if (!$allowed) {
        http_response_code(403);
        exit('Anda tidak memiliki izin mengunduh modul ini.');
    }

    $filePath = $row['file_path'];
    $downloadName = $row['original_filename'] ?: basename($filePath);
} elseif ($type === 'submission') {
    $stmt = $pdo->prepare(
        'SELECT s.file_path, s.original_filename, s.praktikan_id, c.dosen_id, c.asprak_id
         FROM submissions s
         INNER JOIN modules m ON m.id = s.module_id
         INNER JOIN classes c ON c.id = m.class_id
         WHERE s.id = ?'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || empty($row['file_path'])) {
        http_response_code(404);
        exit('File laporan tidak ditemukan.');
    }

    $allowed = $user['role'] === 'admin'
        || ($user['role'] === 'dosen' && (int)$row['dosen_id'] === (int)$user['id'])
        || ($user['role'] === 'asprak' && (int)$row['asprak_id'] === (int)$user['id'])
        || ($user['role'] === 'praktikan' && (int)$row['praktikan_id'] === (int)$user['id']);

    if (!$allowed) {
        http_response_code(403);
        exit('Anda tidak memiliki izin mengunduh laporan ini.');
    }

    $filePath = $row['file_path'];
    $downloadName = $row['original_filename'] ?: basename($filePath);
} elseif ($type === 'att_signature') {
    $stmt = $pdo->prepare(
        'SELECT a.signature_path, a.praktikan_id, c.dosen_id, c.asprak_id
         FROM attendances a
         INNER JOIN sessions s ON s.id = a.session_id
         INNER JOIN classes c ON c.id = s.class_id
         WHERE a.id = ?'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || empty($row['signature_path'])) {
        http_response_code(404);
        exit('Tanda tangan tidak ditemukan.');
    }

    $allowed = $user['role'] === 'admin'
        || ($user['role'] === 'dosen' && (int)$row['dosen_id'] === (int)$user['id'])
        || ($user['role'] === 'asprak' && (int)$row['asprak_id'] === (int)$user['id'])
        || ($user['role'] === 'praktikan' && (int)$row['praktikan_id'] === (int)$user['id']);

    if (!$allowed) {
        http_response_code(403);
        exit('Akses tanda tangan ditolak.');
    }

    $filePath = $row['signature_path'];
    $downloadName = basename($filePath);
    $inlineImage = true;
} elseif ($type === 'att_selfie') {
    $stmt = $pdo->prepare(
        'SELECT a.selfie_path, a.praktikan_id, c.dosen_id, c.asprak_id
         FROM attendances a
         INNER JOIN sessions s ON s.id = a.session_id
         INNER JOIN classes c ON c.id = s.class_id
         WHERE a.id = ?'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || empty($row['selfie_path'])) {
        http_response_code(404);
        exit('Foto wajah tidak ditemukan.');
    }

    $allowed = $user['role'] === 'admin'
        || ($user['role'] === 'dosen' && (int)$row['dosen_id'] === (int)$user['id'])
        || ($user['role'] === 'asprak' && (int)$row['asprak_id'] === (int)$user['id'])
        || ($user['role'] === 'praktikan' && (int)$row['praktikan_id'] === (int)$user['id']);

    if (!$allowed) {
        http_response_code(403);
        exit('Akses foto wajah ditolak.');
    }

    $filePath = $row['selfie_path'];
    $downloadName = basename($filePath);
    $inlineImage = true;
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $inlineMime = match ($ext) {
        'png'  => 'image/png',
        'webp' => 'image/webp',
        default => 'image/jpeg',
    };
} else {
    $stmt = $pdo->prepare(
        'SELECT s.asprak_signature_path, c.dosen_id, c.asprak_id
         FROM sessions s
         INNER JOIN classes c ON c.id = s.class_id
         WHERE s.id = ?'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || empty($row['asprak_signature_path'])) {
        http_response_code(404);
        exit('Tanda tangan Asprak tidak ditemukan.');
    }

    $allowed = $user['role'] === 'admin'
        || ($user['role'] === 'dosen' && (int)$row['dosen_id'] === (int)$user['id'])
        || ($user['role'] === 'asprak' && (int)$row['asprak_id'] === (int)$user['id']);

    if (!$allowed) {
        http_response_code(403);
        exit('Akses tanda tangan Asprak ditolak.');
    }

    $filePath = $row['asprak_signature_path'];
    $downloadName = basename($filePath);
    $inlineImage = true;
}

$uploadsRoot = realpath(__DIR__ . '/uploads');
$fullPath = realpath(__DIR__ . '/uploads/' . ltrim((string)$filePath, '/\\'));

if (!$uploadsRoot || !$fullPath || !str_starts_with($fullPath, $uploadsRoot) || !is_file($fullPath)) {
    http_response_code(404);
    exit('File fisik tidak tersedia di server.');
}

if ($inlineImage) {
    header('Content-Type: ' . $inlineMime);
    header('Content-Length: ' . filesize($fullPath));
    header('Cache-Control: private, max-age=300');
    readfile($fullPath);
    exit;
}

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
header('Content-Length: ' . filesize($fullPath));
readfile($fullPath);
exit;
