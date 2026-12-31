<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

/**
 * Konfigurasi GitHub OAuth & API Token (Opsional) untuk SIMLAB UP.
 * Nilai dibaca terpusat melalui helper simlab_env() di config/env.php.
 */
if (!defined('GITHUB_CLIENT_ID')) {
    define('GITHUB_CLIENT_ID', simlab_env('GITHUB_CLIENT_ID'));
}
if (!defined('GITHUB_CLIENT_SECRET')) {
    define('GITHUB_CLIENT_SECRET', simlab_env('GITHUB_CLIENT_SECRET'));
}
if (!defined('GITHUB_REDIRECT_URI')) {
    define('GITHUB_REDIRECT_URI', simlab_env('GITHUB_REDIRECT_URI'));
}
if (!defined('GITHUB_TOKEN')) {
    define('GITHUB_TOKEN', simlab_env('GITHUB_TOKEN'));
}

function github_oauth_configured(): bool
{
    return GITHUB_CLIENT_ID !== '' && GITHUB_CLIENT_SECRET !== '';
}

function github_oauth_redirect_uri(): string
{
    if (GITHUB_REDIRECT_URI !== '') {
        return GITHUB_REDIRECT_URI;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? '127.0.0.1'));
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $base = preg_replace('#/(admin|dosen|asprak|praktikan)$#', '', rtrim($scriptDir, '/'));
    if ($base === '.' || $base === '/') {
        $base = '';
    }
    return $scheme . '://' . $host . $base . '/auth_github_callback.php';
}
