<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/github_oauth.php';

if ($user = current_user()) {
    redirect(role_home($user['role']));
}

if (!github_oauth_configured()) {
    set_flash('info', t('oauth_not_configured'));
    redirect('login.php');
}

$state = bin2hex(random_bytes(20));
$_SESSION['github_oauth_state'] = $state;

$params = http_build_query([
    'client_id' => GITHUB_CLIENT_ID,
    'redirect_uri' => github_oauth_redirect_uri(),
    'scope' => 'read:user public_repo',
    'state' => $state,
]);

header('Location: https://github.com/login/oauth/authorize?' . $params);
exit;
