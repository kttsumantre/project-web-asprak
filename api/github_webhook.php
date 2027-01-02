<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/github_api.php';
require_once __DIR__ . '/../includes/notifier.php';

$startedAt = hrtime(true);
$pdo = get_db();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method Not Allowed. Use POST.']);
    exit;
}

$rawPayload = (string)file_get_contents('php://input');
$event = strtolower(trim((string)($_SERVER['HTTP_X_GITHUB_EVENT'] ?? '')));
$signatureHeader = (string)($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');

// Validasi signature HMAC SHA-256 jika GITHUB_WEBHOOK_SECRET diset di .env
if (GITHUB_WEBHOOK_SECRET !== '') {
    $expected = 'sha256=' . hash_hmac('sha256', $rawPayload, GITHUB_WEBHOOK_SECRET);
    if ($signatureHeader === '' || !hash_equals($expected, $signatureHeader)) {
        $dur = (int)max(0, round((hrtime(true) - $startedAt) / 1_000_000));
        log_sync_event($pdo, null, null, 'webhook', 403, $dur, 'failed', 'Invalid X-Hub-Signature-256');
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Invalid webhook signature.']);
        exit;
    }
}

$payload = json_decode($rawPayload, true);
if (!is_array($payload)) {
    $dur = (int)max(0, round((hrtime(true) - $startedAt) / 1_000_000));
    log_sync_event($pdo, null, null, 'webhook', 400, $dur, 'failed', 'Invalid JSON payload');
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Invalid JSON payload.']);
    exit;
}

// Respon ping dari GitHub saat webhook pertama kali dibuat
if ($event === 'ping') {
    $dur = (int)max(0, round((hrtime(true) - $startedAt) / 1_000_000));
    $repoName = (string)($payload['repository']['full_name'] ?? 'ping');
    log_sync_event($pdo, null, null, 'webhook', 200, $dur, 'success', 'GitHub ping OK: ' . $repoName);
    echo json_encode(['ok' => true, 'event' => 'ping', 'message' => 'pong']);
    exit;
}

if ($event !== 'push') {
    echo json_encode(['ok' => true, 'ignored' => true, 'event' => $event ?: 'unknown']);
    exit;
}

$repoFullName = trim((string)($payload['repository']['full_name'] ?? ''));
if ($repoFullName === '') {
    $dur = (int)max(0, round((hrtime(true) - $startedAt) / 1_000_000));
    log_sync_event($pdo, null, null, 'webhook', 400, $dur, 'failed', 'Missing repository.full_name');
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Missing repository.full_name']);
    exit;
}

// Ekstrak timestamp commit terbaru (dikonversi ke timezone Asia/Jakarta)
$rawCommitDate = (string)($payload['head_commit']['timestamp'] ?? '');
$pushedCommits = is_array($payload['commits'] ?? null) ? $payload['commits'] : [];
if ($rawCommitDate === '' && !empty($pushedCommits)) {
    $last = end($pushedCommits);
    if (is_array($last) && !empty($last['timestamp'])) {
        $rawCommitDate = (string)$last['timestamp'];
    }
}
$commitTs = $rawCommitDate !== '' ? strtotime($rawCommitDate) : time();
if ($commitTs === false) {
    $commitTs = time();
}
$formattedCommitAt = date('Y-m-d H:i:s', $commitTs);

// Cari semua submission yang cocok dengan repository.full_name
$stmt = $pdo->prepare(
    'SELECT s.id, s.repo_commit_count, a.title AS assignment_title, a.deadline, u.name AS student_name
     FROM assignment_submissions s
     INNER JOIN assignments a ON a.id = s.assignment_id
     INNER JOIN users u ON u.id = s.praktikan_id
     WHERE LOWER(s.repo_full_name) = LOWER(?)'
);
$stmt->execute([$repoFullName]);
$matches = $stmt->fetchAll();

if (!$matches) {
    $dur = (int)max(0, round((hrtime(true) - $startedAt) / 1_000_000));
    log_sync_event($pdo, null, null, 'webhook', 200, $dur, 'success', "Push ignored (no matching submission): {$repoFullName}");
    echo json_encode(['ok' => true, 'updated' => 0, 'repo' => $repoFullName]);
    exit;
}

$updatedIds = [];
$pushedCount = count($pushedCommits);
$updStmt = $pdo->prepare(
    'UPDATE assignment_submissions
     SET repo_last_commit_at = ?,
         repo_commit_count = COALESCE(repo_commit_count, 0) + ?,
         repo_submission_status = ?
     WHERE id = ?'
);

foreach ($matches as $row) {
    $subId = (int)$row['id'];
    $deadlineTs = !empty($row['deadline']) ? strtotime((string)$row['deadline']) : false;
    $subStatus = 'no_deadline';
    if ($deadlineTs !== false) {
        $subStatus = ($commitTs <= $deadlineTs) ? 'on_time' : 'late';
    }
    $updStmt->execute([$formattedCommitAt, $pushedCount, $subStatus, $subId]);
    $updatedIds[] = $subId;

    $dur = (int)max(0, round((hrtime(true) - $startedAt) / 1_000_000));
    log_sync_event(
        $pdo,
        $subId,
        null,
        'webhook',
        200,
        $dur,
        'success',
        "Webhook push {$repoFullName} ({$subStatus}, +{$pushedCount} commit)"
    );

    // Kirim notifikasi real-time opsional ke Discord / Telegram (timeout pendek <= 4 detik)
    notify_github_push([
        'student_name'     => (string)($row['student_name'] ?? 'Mahasiswa'),
        'repo_full_name'   => $repoFullName,
        'assignment_title' => (string)($row['assignment_title'] ?? 'Tugas'),
        'commit_at'        => $formattedCommitAt,
        'status'           => $subStatus,
        'commit_count'     => $pushedCount,
    ]);
}

echo json_encode([
    'ok'            => true,
    'repo'          => $repoFullName,
    'last_commit'   => $formattedCommitAt,
    'timezone'      => date_default_timezone_get(),
    'updated_count' => count($updatedIds),
    'updated_ids'   => $updatedIds,
]);
