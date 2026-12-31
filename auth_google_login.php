<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/google_oauth.php';

if ($user = current_user()) {
    redirect(role_home($user['role']));
}

if (!google_oauth_configured()) {
    set_flash('info', t('google_oauth_not_configured'));
    redirect('login.php');
}

$state = bin2hex(random_bytes(20));
$_SESSION['google_oauth_state'] = $state;

$params = http_build_query([
    'client_id' => GOOGLE_CLIENT_ID,
    'redirect_uri' => google_oauth_redirect_uri(),
    'response_type' => 'code',
    'scope' => 'openid email profile',
    'state' => $state,
    'prompt' => 'select_account',
]);

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
exit;
