<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

require_login();
$pdo = get_db();

$val = (string)($_REQUEST['semester_id'] ?? '');
if ($val === 'all') {
    $_SESSION['selected_semester_id'] = 'all';
} else {
    $semId = (int)$val;
    if ($semId > 0) {
        $chk = $pdo->prepare('SELECT id FROM semesters WHERE id = ?');
        $chk->execute([$semId]);
        if ($chk->fetchColumn()) {
            $_SESSION['selected_semester_id'] = $semId;
        }
    }
}

$referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
$host = $_SERVER['HTTP_HOST'] ?? '';
if ($referer !== '' && $host !== '' && str_contains($referer, $host)) {
    header('Location: ' . $referer);
    exit;
}

$user = current_user();
redirect($user ? role_home($user['role']) : 'index.php');
