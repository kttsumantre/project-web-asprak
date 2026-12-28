<?php
declare(strict_types=1);

/**
 * Helper Integrasi Akun GitHub untuk Praktikan, Asprak, dan pengguna SIM-LAB.
 * Mengambil foto profil, nama, bio, dan jumlah repositori publik dari GitHub API,
 * dengan fallback aman ke avatar resmi https://github.com/{username}.png jika API offline/limit.
 */
function sanitize_github_username(string $input): string
{
    $cleaned = trim($input);
    $cleaned = preg_replace('#^https?://(www\.)?github\.com/#i', '', $cleaned);
    $cleaned = trim((string)$cleaned, "/@ \t\n\r\0\x0B");
    if ($cleaned === '' || !preg_match('/^[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,37}[a-zA-Z0-9])?$/', $cleaned)) {
        return '';
    }
    return $cleaned;
}

function fetch_github_profile(string $username): array
{
    $clean = sanitize_github_username($username);
    if ($clean === '') {
        return ['ok' => false, 'error' => 'Format username GitHub tidak valid. Gunakan huruf, angka, atau tanda hubung (tanpa spasi).'];
    }

    $apiUrl = 'https://api.github.com/users/' . rawurlencode($clean);
    $raw = false;
    $httpCode = 0;

    if (function_exists('curl_init')) {
        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/vnd.github+json',
                'User-Agent: SIM-LAB-Academic-Portal/1.0',
            ],
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 6,
                'ignore_errors' => true,
                'header' => "Accept: application/vnd.github+json\r\nUser-Agent: SIM-LAB-Academic-Portal/1.0\r\n",
            ],
        ]);
        $raw = @file_get_contents($apiUrl, false, $ctx);
        if (!empty($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
            $httpCode = (int)$m[1];
        }
    }

    if ($httpCode === 404) {
        return ['ok' => false, 'error' => "Akun GitHub '@{$clean}' tidak ditemukan. Periksa kembali penulisan username Anda."];
    }

    if ($raw !== false && $httpCode === 200) {
        $data = json_decode((string)$raw, true);
        if (is_array($data) && !empty($data['login'])) {
            return [
                'ok' => true,
                'synced_live' => true,
                'username' => (string)$data['login'],
                'avatar_url' => (string)($data['avatar_url'] ?? ('https://github.com/' . $data['login'] . '.png?size=200')),
                'name' => (string)($data['name'] ?? $data['login']),
                'bio' => (string)($data['bio'] ?? ''),
                'profile_url' => (string)($data['html_url'] ?? ('https://github.com/' . $data['login'])),
                'public_repos' => isset($data['public_repos']) ? (int)$data['public_repos'] : 0,
            ];
        }
    }

    // Fallback aman jika server lokal sedang offline atau terkena GitHub API rate-limit
    return [
        'ok' => true,
        'synced_live' => false,
        'username' => $clean,
        'avatar_url' => 'https://github.com/' . rawurlencode($clean) . '.png?size=200',
        'name' => $clean,
        'bio' => '',
        'profile_url' => 'https://github.com/' . rawurlencode($clean),
        'public_repos' => null,
    ];
}

function user_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';
    foreach ($parts as $p) {
        if ($p !== '' && strlen($initials) < 2) {
            $initials .= strtoupper($p[0]);
        }
    }
    return $initials ?: 'U';
}

function render_avatar(array $person, string $sizeClass = 'avatar-md'): string
{
    $name = (string)($person['name'] ?? 'User');
    $avatarUrl = trim((string)($person['github_avatar_url'] ?? ''));
    $ghUser = trim((string)($person['github_username'] ?? ''));

    if ($avatarUrl === '' && $ghUser !== '') {
        $avatarUrl = 'https://github.com/' . rawurlencode($ghUser) . '.png?size=160';
    }

    $initials = htmlspecialchars(user_initials($name), ENT_QUOTES, 'UTF-8');
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

    if ($avatarUrl !== '') {
        $safeUrl = htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8');
        return '<span class="avatar ' . htmlspecialchars($sizeClass, ENT_QUOTES, 'UTF-8') . '" title="' . $safeName . '">'
            . '<img src="' . $safeUrl . '" alt="' . $safeName . '" loading="lazy" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\';">'
            . '<span class="avatar-fallback" style="display:none;">' . $initials . '</span>'
            . '</span>';
    }

    return '<span class="avatar ' . htmlspecialchars($sizeClass, ENT_QUOTES, 'UTF-8') . '" title="' . $safeName . '">'
        . '<span class="avatar-fallback">' . $initials . '</span>'
        . '</span>';
}
