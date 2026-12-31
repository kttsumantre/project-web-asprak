<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/google_oauth.php';

if (!google_oauth_configured()) {
    set_flash('error', t('google_oauth_not_configured'));
    redirect('login.php');
}

if (!empty($_GET['error'])) {
    unset($_SESSION['google_oauth_state']);
    set_flash('error', t('google_oauth_denied'));
    redirect('login.php');
}

$state = (string)($_GET['state'] ?? '');
$code  = (string)($_GET['code'] ?? '');
$expectedState = (string)($_SESSION['google_oauth_state'] ?? '');
unset($_SESSION['google_oauth_state']);

if ($state === '' || $expectedState === '' || !hash_equals($expectedState, $state) || $code === '') {
    set_flash('error', t('google_oauth_state_invalid'));
    redirect('login.php');
}

// Tukar authorization code dengan access_token Google
$tokenRes = google_oauth_http_json('https://oauth2.googleapis.com/token', [
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'code'          => $code,
    'redirect_uri'  => google_oauth_redirect_uri(),
    'grant_type'    => 'authorization_code',
]);

$accessToken = is_array($tokenRes['json']) ? (string)($tokenRes['json']['access_token'] ?? '') : '';
if ($accessToken === '') {
    set_flash('error', t('google_oauth_token_failed'));
    redirect('login.php');
}

// Ambil profil & email user terautentikasi dari Google UserInfo
$userRes = google_oauth_http_json('https://www.googleapis.com/oauth2/v2/userinfo', [], $accessToken);
if ($userRes['status'] !== 200 || !is_array($userRes['json']) || empty($userRes['json']['email'])) {
    set_flash('error', t('google_oauth_token_failed'));
    redirect('login.php');
}

$googleUser = $userRes['json'];
$googleEmail = trim((string)($googleUser['email'] ?? ''));
$emailVerified = isset($googleUser['verified_email'])
    && filter_var($googleUser['verified_email'], FILTER_VALIDATE_BOOLEAN) === true;

if ($googleEmail === '' || !$emailVerified || !filter_var($googleEmail, FILTER_VALIDATE_EMAIL)) {
    set_flash('error', t('google_oauth_email_unverified'));
    redirect('login.php');
}

// Skema Match / Linking Only: cocokkan email Google dengan kolom email di tabel users
$pdo = get_db();
$stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1');
$stmt->execute([$googleEmail]);
$account = $stmt->fetch();

if (!$account) {
    set_flash('error', t('google_oauth_user_not_found', ['email' => $googleEmail]));
    redirect('login.php');
}

if ((int)$account['is_active'] !== 1) {
    set_flash('error', t('login_error_inactive'));
    redirect('login.php');
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int)$account['id'];
set_flash('success', t('google_oauth_login_success', [
    'email' => $account['email'],
    'name'  => $account['name'],
]));
redirect(role_home((string)$account['role']));
