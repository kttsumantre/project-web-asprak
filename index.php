<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = current_user();
if ($user) {
    redirect(role_home($user['role']));
}

redirect('login.php');
