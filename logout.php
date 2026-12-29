<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$keepLang = current_lang();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

session_start();
set_lang($keepLang);
set_flash('info', t('logout_success'));
redirect('login.php');
