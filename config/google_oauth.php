<?php
declare(strict_types=1);

require_once __DIR__ . '/github_oauth.php';

/**
 * Konfigurasi Google OAuth 2.0 (Gmail) untuk SIMLAB UP.
 * Nilai dibaca otomatis dari file .env di root proyek dengan fallback getenv().
 */
define('GOOGLE_CLIENT_ID', simlab_env('GOOGLE_CLIENT_ID'));
define('GOOGLE_CLIENT_SECRET', simlab_env('GOOGLE_CLIENT_SECRET'));
define('GOOGLE_REDIRECT_URI', simlab_env('GOOGLE_REDIRECT_URI'));

function google_oauth_configured(): bool
{
    return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
}

function google_oauth_redirect_uri(): string
{
    if (GOOGLE_REDIRECT_URI !== '') {
        return GOOGLE_REDIRECT_URI;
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
    return $scheme . '://' . $host . $base . '/auth_google_callback.php';
}

/**
 * Helper HTTP JSON request untuk endpoint Google OAuth & UserInfo.
 */
function google_oauth_http_json(string $url, array $postFields = [], string $bearerToken = ''): array
{
    $isPost = !empty($postFields);
    $body = $isPost ? http_build_query($postFields) : '';
    $headers = [
        'Accept: application/json',
        'User-Agent: SIMLAB-UP-Academic-Portal/2.0',
    ];
    if ($isPost) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    if ($bearerToken !== '') {
        $headers[] = 'Authorization: Bearer ' . $bearerToken;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POST => $isPost,
        ]);
        if ($isPost) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = $raw ? json_decode((string)$raw, true) : null;
        return ['status' => $status, 'json' => is_array($json) ? $json : null];
    }

    $opts = [
        'http' => [
            'method' => $isPost ? 'POST' : 'GET',
            'header' => implode("\r\n", $headers) . "\r\n",
            'timeout' => 12,
            'ignore_errors' => true,
        ],
    ];
    if ($isPost) {
        $opts['http']['content'] = $body;
    }
    $ctx = stream_context_create($opts);
    $raw = @file_get_contents($url, false, $ctx);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $status = (int)$m[1];
    }
    $json = $raw ? json_decode((string)$raw, true) : null;
    return ['status' => $status, 'json' => is_array($json) ? $json : null];
}
