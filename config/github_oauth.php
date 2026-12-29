<?php
declare(strict_types=1);

/**
 * Helper ringan untuk memuat file .env di root proyek tanpa Composer.
 */
if (!function_exists('simlab_load_env')) {
    function simlab_load_env(string $envPath): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [];
        if (!is_file($envPath)) {
            return $cache;
        }

        $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return $cache;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }
            [$key, $val] = explode('=', $trimmed, 2);
            $key = trim($key);
            $val = trim($val);
            if ($key === '') {
                continue;
            }
            // Hapus tanda kutip pembungkus jika ada
            if (strlen($val) >= 2 && (
                ($val[0] === '"' && $val[strlen($val) - 1] === '"') ||
                ($val[0] === "'" && $val[strlen($val) - 1] === "'")
            )) {
                $val = substr($val, 1, -1);
            }
            $cache[$key] = $val;
        }
        return $cache;
    }

    function simlab_env(string $key, string $default = ''): string
    {
        $envData = simlab_load_env(__DIR__ . '/../.env');
        if (isset($envData[$key]) && $envData[$key] !== '') {
            return $envData[$key];
        }
        $sys = getenv($key);
        if ($sys !== false && $sys !== '') {
            return (string)$sys;
        }
        return $default;
    }
}

/**
 * Konfigurasi GitHub OAuth & API Token (Opsional) untuk SIMLAB.
 * Nilai dibaca otomatis dari file .env di root proyek dengan fallback getenv().
 */
define('GITHUB_CLIENT_ID', simlab_env('GITHUB_CLIENT_ID'));
define('GITHUB_CLIENT_SECRET', simlab_env('GITHUB_CLIENT_SECRET'));
define('GITHUB_REDIRECT_URI', simlab_env('GITHUB_REDIRECT_URI'));
define('GITHUB_TOKEN', simlab_env('GITHUB_TOKEN'));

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
