<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/i18n.php';

$lang = (string)($_GET['lang'] ?? 'id');
set_lang($lang);

$referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
$host = $_SERVER['HTTP_HOST'] ?? '';
if ($referer !== '' && $host !== '' && str_contains($referer, $host)) {
    header('Location: ' . $referer);
    exit;
}

redirect('index.php');
