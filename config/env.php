<?php
declare(strict_types=1);

/**
 * Helper terpusat untuk memuat file .env di root proyek tanpa Composer,
 * serta menyelaraskan timezone PHP dengan waktu lokal laboratorium (WIB / Asia/Jakarta).
 */
if (!function_exists('simlab_load_env')) {
    function simlab_load_env(?string $envPath = null): array
    {
        static $cache = [];
        $path = $envPath ?? (__DIR__ . '/../.env');
        $keyPath = realpath($path) ?: $path;

        if (isset($cache[$keyPath])) {
            return $cache[$keyPath];
        }

        $data = [];
        if (is_file($path)) {
            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines)) {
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
                    if (strlen($val) >= 2 && (
                        ($val[0] === '"' && $val[strlen($val) - 1] === '"') ||
                        ($val[0] === "'" && $val[strlen($val) - 1] === "'")
                    )) {
                        $val = substr($val, 1, -1);
                    }
                    $data[$key] = $val;
                }
            }
        }

        $cache[$keyPath] = $data;
        return $data;
    }

    function simlab_env(string $key, string $default = ''): string
    {
        $envData = simlab_load_env(__DIR__ . '/../.env');
        if (array_key_exists($key, $envData) && $envData[$key] !== '') {
            return $envData[$key];
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string)$_ENV[$key];
        }
        $sys = getenv($key);
        if ($sys !== false && $sys !== '') {
            return (string)$sys;
        }
        return $default;
    }
}

// Selaraskan timezone PHP dengan timezone lokal (default: Asia/Jakarta / WIB)
// agar perbandingan time()/strtotime() terhadap deadline & SQLite localtime selalu akurat.
if (!defined('SIMLAB_TIMEZONE_INITIALIZED')) {
    define('SIMLAB_TIMEZONE_INITIALIZED', true);
    $tz = simlab_env('APP_TIMEZONE', 'Asia/Jakarta');
    if (@date_default_timezone_set($tz) === false) {
        date_default_timezone_set('Asia/Jakarta');
    }
}
