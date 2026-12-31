<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/github.php';

if (!github_oauth_configured()) {
    set_flash('error', t('oauth_not_configured'));
    redirect('login.php');
}

$state = (string)($_GET['state'] ?? '');
$code  = (string)($_GET['code'] ?? '');
$expectedState = (string)($_SESSION['github_oauth_state'] ?? '');
unset($_SESSION['github_oauth_state']);

if ($state === '' || $expectedState === '' || !hash_equals($expectedState, $state) || $code === '') {
    set_flash('error', t('oauth_state_invalid'));
    redirect('login.php');
}

// Tukar authorization code dengan access_token GitHub
$postPayload = http_build_query([
    'client_id' => GITHUB_CLIENT_ID,
    'client_secret' => GITHUB_CLIENT_SECRET,
    'code' => $code,
    'redirect_uri' => github_oauth_redirect_uri(),
]);

$tokenData = null;
if (function_exists('curl_init')) {
    $ch = curl_init('https://github.com/login/oauth/access_token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postPayload,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'User-Agent: SIMLAB-Academic-Portal/2.0',
        ],
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    $tokenData = $raw ? json_decode((string)$raw, true) : null;
}

$accessToken = is_array($tokenData) ? (string)($tokenData['access_token'] ?? '') : '';
if ($accessToken === '') {
    set_flash('error', t('oauth_token_failed'));
    redirect('login.php');
}

// Ambil data profil user terautentikasi dari GitHub
$userRes = github_api_request('https://api.github.com/user', $accessToken);
if ($userRes['status'] !== 200 || !is_array($userRes['json']) || empty($userRes['json']['login'])) {
    set_flash('error', t('oauth_token_failed'));
    redirect('login.php');
}

$ghUser = $userRes['json'];
$ghId = (string)($ghUser['id'] ?? '');
$ghLogin = (string)$ghUser['login'];

// Skema Match / Linking Only (JANGAN auto-register akun baru!)
$pdo = get_db();
$stmt = $pdo->prepare(
    'SELECT * FROM users
     WHERE (github_id IS NOT NULL AND github_id = ?)
        OR (github_username IS NOT NULL AND LOWER(github_username) = LOWER(?))
     LIMIT 1'
);
$stmt->execute([$ghId, $ghLogin]);
$account = $stmt->fetch();

if (!$account) {
    set_flash('error', t('oauth_user_not_found', ['username' => $ghLogin]));
    redirect('login.php');
}

if ((int)$account['is_active'] !== 1) {
    set_flash('error', t('login_error_inactive'));
    redirect('login.php');
}

// Otomatis perbarui avatar_url, bio, public_repos, github_id, & Top Languages
$topLangs = fetch_github_top_languages($ghLogin, $accessToken);
$upd = $pdo->prepare(
    'UPDATE users
     SET github_id = ?, github_username = ?, github_avatar_url = ?, github_name = ?,
         github_bio = ?, github_profile_url = ?, github_repos_count = ?,
         github_top_languages = ?, github_synced_at = datetime("now", "localtime")
     WHERE id = ?'
);
$upd->execute([
    $ghId,
    $ghLogin,
    (string)($ghUser['avatar_url'] ?? ('https://github.com/' . $ghLogin . '.png?size=200')),
    (string)($ghUser['name'] ?? $ghLogin),
    (string)($ghUser['bio'] ?? ''),
    (string)($ghUser['html_url'] ?? ('https://github.com/' . $ghLogin)),
    isset($ghUser['public_repos']) ? (int)$ghUser['public_repos'] : null,
    $topLangs ? json_encode($topLangs) : ($account['github_top_languages'] ?? null),
    (int)$account['id'],
]);

session_regenerate_id(true);
$_SESSION['user_id'] = (int)$account['id'];
$_SESSION['github_access_token'] = $accessToken;
set_flash('success', t('oauth_login_success', ['username' => $ghLogin]));
redirect(role_home((string)$account['role']));