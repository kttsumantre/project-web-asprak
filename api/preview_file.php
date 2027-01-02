<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_login();
$pdo = get_db();

$forceDownload = (string)($_GET['download'] ?? '0') === '1';
$type = trim((string)($_GET['type'] ?? ''));
$id = (int)($_GET['id'] ?? 0);
$rawFile = trim((string)($_GET['file'] ?? ''));

$allowedFolders = ['modules', 'reports', 'assignments', 'proofs', 'signatures', 'selfies'];
$filePath = null;
$displayName = null;

// Mode 1: Resolusi terotorisasi berdasarkan tipe & ID record database (disarankan)
if ($type !== '' && $id > 0) {
    if ($type === 'module') {
        $stmt = $pdo->prepare(
            'SELECT m.file_path, m.original_filename, m.class_id, c.dosen_id
             FROM modules m INNER JOIN classes c ON c.id = m.class_id WHERE m.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row || empty($row['file_path'])) {
            http_response_code(404);
            exit('File modul tidak ditemukan.');
        }
        $allowed = $user['role'] === 'admin'
            || ($user['role'] === 'dosen' && (int)$row['dosen_id'] === (int)$user['id'])
            || ($user['role'] === 'asprak' && is_asprak_of_class($pdo, (int)$row['class_id'], (int)$user['id']));
        if (!$allowed && $user['role'] === 'praktikan') {
            $chk = $pdo->prepare('SELECT 1 FROM enrollments WHERE class_id = ? AND praktikan_id = ?');
            $chk->execute([(int)$row['class_id'], (int)$user['id']]);
            $allowed = (bool)$chk->fetchColumn();
        }
        if (!$allowed) {
            http_response_code(403);
            exit('Anda tidak memiliki izin mengakses file modul ini.');
        }
        $filePath = (string)$row['file_path'];
        $displayName = (string)($row['original_filename'] ?: basename($filePath));
    } elseif ($type === 'submission') {
        $stmt = $pdo->prepare(
            'SELECT s.file_path, s.original_filename, s.praktikan_id, m.class_id, c.dosen_id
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
            || ($user['role'] === 'asprak' && is_asprak_of_class($pdo, (int)$row['class_id'], (int)$user['id']))
            || ($user['role'] === 'praktikan' && (int)$row['praktikan_id'] === (int)$user['id']);
        if (!$allowed) {
            http_response_code(403);
            exit('Anda tidak memiliki izin mengakses laporan ini.');
        }
        $filePath = (string)$row['file_path'];
        $displayName = (string)($row['original_filename'] ?: basename($filePath));
    } elseif ($type === 'assignment_file') {
        $stmt = $pdo->prepare(
            'SELECT a.attachment_path, a.attachment_name, a.class_id, c.dosen_id
             FROM assignments a INNER JOIN classes c ON c.id = a.class_id WHERE a.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row || empty($row['attachment_path'])) {
            http_response_code(404);
            exit('Lampiran soal tidak ditemukan.');
        }
        $allowed = $user['role'] === 'admin'
            || ($user['role'] === 'dosen' && (int)$row['dosen_id'] === (int)$user['id'])
            || ($user['role'] === 'asprak' && is_asprak_of_class($pdo, (int)$row['class_id'], (int)$user['id']));
        if (!$allowed && $user['role'] === 'praktikan') {
            $chk = $pdo->prepare('SELECT 1 FROM enrollments WHERE class_id = ? AND praktikan_id = ?');
            $chk->execute([(int)$row['class_id'], (int)$user['id']]);
            $allowed = (bool)$chk->fetchColumn();
        }
        if (!$allowed) {
            http_response_code(403);
            exit('Anda tidak memiliki izin mengakses lampiran soal ini.');
        }
        $filePath = (string)$row['attachment_path'];
        $displayName = (string)($row['attachment_name'] ?: basename($filePath));
    } elseif ($type === 'assignment_submission') {
        $stmt = $pdo->prepare(
            'SELECT s.file_path, s.original_filename, s.praktikan_id, a.class_id, c.dosen_id
             FROM assignment_submissions s
             INNER JOIN assignments a ON a.id = s.assignment_id
             INNER JOIN classes c ON c.id = a.class_id
             WHERE s.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row || empty($row['file_path'])) {
            http_response_code(404);
            exit('File pengumpulan tugas tidak ditemukan.');
        }
        $allowed = $user['role'] === 'admin'
            || ($user['role'] === 'dosen' && (int)$row['dosen_id'] === (int)$user['id'])
            || ($user['role'] === 'asprak' && is_asprak_of_class($pdo, (int)$row['class_id'], (int)$user['id']))
            || ($user['role'] === 'praktikan' && (int)$row['praktikan_id'] === (int)$user['id']);
        if (!$allowed) {
            http_response_code(403);
            exit('Anda tidak memiliki izin mengakses file tugas ini.');
        }
        $filePath = (string)$row['file_path'];
        $displayName = (string)($row['original_filename'] ?: basename($filePath));
    } else {
        http_response_code(400);
        exit('Tipe berkas tidak didukung.');
    }
} elseif ($rawFile !== '') {
    // Mode 2: Parameter ?file=<folder>/<basename> atau ?file=<basename>&folder=<folder>
    $normalized = str_replace('\\', '/', ltrim($rawFile, '/'));
    $folder = trim((string)($_GET['folder'] ?? ''));
    if (str_contains($normalized, '/')) {
        [$folderPart, $namePart] = explode('/', $normalized, 2);
        $folder = $folder !== '' ? $folder : $folderPart;
        $safeBase = basename($namePart);
    } else {
        $safeBase = basename($normalized);
    }

    if ($safeBase === '' || $safeBase === '.' || $safeBase === '..') {
        http_response_code(400);
        exit('Nama berkas tidak valid.');
    }

    if ($folder !== '') {
        if (!in_array($folder, $allowedFolders, true)) {
            http_response_code(403);
            exit('Folder berkas tidak diizinkan.');
        }
        $filePath = $folder . '/' . $safeBase;
    } else {
        foreach ($allowedFolders as $candidate) {
            $tryPath = __DIR__ . '/../uploads/' . $candidate . '/' . $safeBase;
            if (is_file($tryPath)) {
                $filePath = $candidate . '/' . $safeBase;
                break;
            }
        }
    }

    if ($filePath === null) {
        http_response_code(404);
        exit('File tidak ditemukan di direktori upload.');
    }
    $displayName = $safeBase;
} else {
    http_response_code(400);
    exit('Parameter berkas tidak lengkap.');
}

// Validasi anti path traversal ketat
$uploadsRoot = realpath(__DIR__ . '/../uploads');
$safeRelative = dirname(str_replace('\\', '/', $filePath));
$safeFileName = basename(str_replace('\\', '/', $filePath));
if ($safeRelative === '.' || $safeRelative === '') {
    http_response_code(400);
    exit('Lokasi berkas tidak valid.');
}
$topFolder = explode('/', ltrim($safeRelative, '/'))[0];
if (!in_array($topFolder, $allowedFolders, true)) {
    http_response_code(403);
    exit('Akses direktori ditolak.');
}

$fullPath = realpath(__DIR__ . '/../uploads/' . $topFolder . '/' . $safeFileName);
if (!$uploadsRoot || !$fullPath || !str_starts_with($fullPath, $uploadsRoot) || !is_file($fullPath)) {
    http_response_code(404);
    exit('File fisik tidak tersedia di server.');
}

$ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
$mimeMap = [
    'pdf'  => 'application/pdf',
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'webp' => 'image/webp',
    'txt'  => 'text/plain; charset=UTF-8',
    'md'   => 'text/plain; charset=UTF-8',
    'php'  => 'text/plain; charset=UTF-8',
    'html' => 'text/plain; charset=UTF-8',
    'htm'  => 'text/plain; charset=UTF-8',
    'css'  => 'text/plain; charset=UTF-8',
    'js'   => 'text/plain; charset=UTF-8',
    'json' => 'text/plain; charset=UTF-8',
    'sql'  => 'text/plain; charset=UTF-8',
    'py'   => 'text/plain; charset=UTF-8',
    'csv'  => 'text/plain; charset=UTF-8',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'zip'  => 'application/zip',
    'rar'  => 'application/vnd.rar',
];

$contentType = $mimeMap[$ext] ?? 'application/octet-stream';
$safeHeaderName = str_replace(['"', "\r", "\n"], '', $displayName);

// Cegah XSS pada preview file HTML/PHP/JS dengan selalu menyajikan teks biasa + nosniff
header('X-Content-Type-Options: nosniff');
if ($forceDownload) {
    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $safeHeaderName . '"');
} else {
    header('Content-Type: ' . $contentType);
    header('Content-Disposition: inline; filename="' . $safeHeaderName . '"');
}
header('Content-Length: ' . filesize($fullPath));
header('Cache-Control: private, max-age=300');
readfile($fullPath);
exit;
