<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_login();
$pdo = get_db();

$type = $_GET['type'] ?? '';
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0 || !in_array($type, ['module', 'submission', 'assignment_file', 'assignment_submission', 'att_signature', 'att_selfie', 'att_proof', 'session_signature'], true)) {
    http_response_code(400);
    exit('Permintaan berkas tidak valid.');
}

$filePath = null;
$downloadName = null;
$inlineRender = false;
$inlineMime = 'image/png';

if ($type === 'module') {
    $stmt = $pdo->prepare('SELECT m.file_path, m.original_filename, m.class_id, c.dosen_id FROM modules m INNER JOIN classes c ON c.id = m.class_id WHERE m.id = ?');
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
        exit('Anda tidak memiliki izin mengunduh laporan ini.');
    }

    $filePath = $row['file_path'];
    $downloadName = $row['original_filename'] ?: basename($filePath);
} elseif ($type === 'assignment_file') {
    $stmt = $pdo->prepare(
        'SELECT a.attachment_path, a.attachment_name, a.class_id, c.dosen_id
         FROM assignments a
         INNER JOIN classes c ON c.id = a.class_id
         WHERE a.id = ?'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || empty($row['attachment_path'])) {
        http_response_code(404);
        exit('Lampiran soal tugas tidak ditemukan.');
    }

    $allowed = $user['role'] === 'admin'
        || ($user['role'] === 'dosen' && (int)$row['dosen_id'] === (int)$user['id'])
        || ($user['role'] === 'asprak' && is_asprak_of_class($pdo, (int)$row['class_id'], (int)$user['id']));

    if (!$allowed && $user['role'] === 'praktikan') {
        $chk = $pdo->prepare('SELECT 1 FROM enrollments WHERE class_id = ? AND praktikan_id = ?');
        $chk->execute([$row['class_id'], $user['id']]);
        $allowed = (bool)$chk->fetchColumn();
    }

    if (!$allowed) {
        http_response_code(403);
        exit('Anda tidak memiliki izin mengunduh lampiran soal ini.');
    }

    $filePath = $row['attachment_path'];
    $downloadName = $row['attachment_name'] ?: basename($filePath);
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
        exit('Anda tidak memiliki izin mengunduh file tugas ini.');
    }

    $filePath = $row['file_path'];
    $downloadName = $row['original_filename'] ?: basename($filePath);
} elseif (in_array($type, ['att_signature', 'att_selfie', 'att_proof'], true)) {
    $col = match ($type) {
        'att_signature' => 'a.signature_path',
        'att_selfie'    => 'a.selfie_path',
        default         => 'a.proof_path',
    };
    $stmt = $pdo->prepare(
        "SELECT {$col} AS target_path, a.proof_original_name, a.praktikan_id, s.class_id, c.dosen_id
         FROM attendances a
         INNER JOIN sessions s ON s.id = a.session_id
         INNER JOIN classes c ON c.id = s.class_id
         WHERE a.id = ?"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || empty($row['target_path'])) {
        http_response_code(404);
        exit('Berkas kehadiran tidak ditemukan.');
    }

    $allowed = $user['role'] === 'admin'
        || ($user['role'] === 'dosen' && (int)$row['dosen_id'] === (int)$user['id'])
        || ($user['role'] === 'asprak' && is_asprak_of_class($pdo, (int)$row['class_id'], (int)$user['id']))
        || ($user['role'] === 'praktikan' && (int)$row['praktikan_id'] === (int)$user['id']);

    if (!$allowed) {
        http_response_code(403);
        exit('Akses berkas kehadiran ditolak.');
    }

    $filePath = $row['target_path'];
    $downloadName = ($type === 'att_proof' && !empty($row['proof_original_name']))
        ? $row['proof_original_name']
        : basename($filePath);
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $inlineRender = in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'pdf'], true);
    $inlineMime = match ($ext) {
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'pdf'  => 'application/pdf',
        default => 'image/jpeg',
    };
} else {
    $stmt = $pdo->prepare(
        'SELECT s.asprak_signature_path, s.class_id, c.dosen_id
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
        || ($user['role'] === 'asprak' && is_asprak_of_class($pdo, (int)$row['class_id'], (int)$user['id']));

    if (!$allowed) {
        http_response_code(403);
        exit('Akses tanda tangan Asprak ditolak.');
    }

    $filePath = $row['asprak_signature_path'];
    $downloadName = basename($filePath);
    $inlineRender = true;
    $inlineMime = 'image/png';
}

$uploadsRoot = realpath(__DIR__ . '/uploads');
$fullPath = realpath(__DIR__ . '/uploads/' . ltrim((string)$filePath, '/\\'));

if (!$uploadsRoot || !$fullPath || !str_starts_with($fullPath, $uploadsRoot) || !is_file($fullPath)) {
    http_response_code(404);
    exit('File fisik tidak tersedia di server.');
}

if ($inlineRender) {
    header('Content-Type: ' . $inlineMime);
    header('Content-Disposition: inline; filename="' . str_replace('"', '', $downloadName) . '"');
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
