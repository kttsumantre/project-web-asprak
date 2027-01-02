<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/github_oauth.php';
require_once __DIR__ . '/../config/github_api.php';

/**
 * Helper Integrasi GitHub untuk SIMLAB:
 * - Sinkronisasi profil + avatar + Top 3 Languages (dengan dukungan GITHUB_TOKEN opsional)
 * - Validasi repository publik untuk pengumpulan tugas praktikan (1 repo publik per modul)
 * - Helper render avatar & badge bahasa pemrograman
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

function github_api_request(string $url, ?string $bearerToken = null): array
{
    $token = $bearerToken ?: (defined('GITHUB_TOKEN') ? GITHUB_TOKEN : '');
    $headers = [
        'Accept: application/vnd.github+json',
        'User-Agent: SIMLAB-Academic-Portal/2.0',
    ];
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    $respHeaders = [];
    $httpCode = 0;
    $body = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => function ($ch, $headerLine) use (&$respHeaders) {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);
        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 8,
                'ignore_errors' => true,
                'header' => implode("\r\n", $headers) . "\r\n",
            ],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        if (!empty($http_response_header)) {
            foreach ($http_response_header as $h) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                    $httpCode = (int)$m[1];
                } elseif (str_contains($h, ':')) {
                    [$k, $v] = explode(':', $h, 2);
                    $respHeaders[strtolower(trim($k))] = trim($v);
                }
            }
        }
    }

    return [
        'status' => $httpCode,
        'body' => $body !== false ? (string)$body : '',
        'json' => ($body !== false && $body !== '') ? json_decode((string)$body, true) : null,
        'headers' => $respHeaders,
    ];
}

/**
 * Mengambil maksimal 3 bahasa pemrograman teratas dari repository publik pengguna GitHub.
 */
function fetch_github_top_languages(string $username, ?string $bearerToken = null): array
{
    $clean = sanitize_github_username($username);
    if ($clean === '') {
        return [];
    }

    $res = github_api_request(
        'https://api.github.com/users/' . rawurlencode($clean) . '/repos?per_page=30&sort=updated&type=owner',
        $bearerToken
    );

    if ($res['status'] !== 200 || !is_array($res['json'])) {
        return [];
    }

    $counts = [];
    foreach ($res['json'] as $repo) {
        if (!is_array($repo) || !empty($repo['fork'])) {
            continue;
        }
        $lang = trim((string)($repo['language'] ?? ''));
        if ($lang !== '') {
            $counts[$lang] = ($counts[$lang] ?? 0) + 1;
        }
    }

    // Jika semua repo adalah fork, hitung juga bahasa dari fork agar tidak kosong
    if (!$counts) {
        foreach ($res['json'] as $repo) {
            $lang = trim((string)($repo['language'] ?? ''));
            if ($lang !== '') {
                $counts[$lang] = ($counts[$lang] ?? 0) + 1;
            }
        }
    }

    arsort($counts);
    return array_slice(array_keys($counts), 0, 3);
}

function fetch_github_profile(string $username, bool $includeLanguages = true, ?string $bearerToken = null): array
{
    $clean = sanitize_github_username($username);
    if ($clean === '') {
        return ['ok' => false, 'error' => 'Format username GitHub tidak valid. Gunakan huruf, angka, atau tanda hubung (tanpa spasi).'];
    }

    $res = github_api_request('https://api.github.com/users/' . rawurlencode($clean), $bearerToken);

    if ($res['status'] === 404) {
        return ['ok' => false, 'error' => "Akun GitHub '@{$clean}' tidak ditemukan. Periksa kembali penulisan username Anda."];
    }

    if ($res['status'] === 200 && is_array($res['json']) && !empty($res['json']['login'])) {
        $data = $res['json'];
        $langs = $includeLanguages ? fetch_github_top_languages((string)$data['login'], $bearerToken) : [];

        return [
            'ok' => true,
            'synced_live' => true,
            'github_id' => isset($data['id']) ? (string)$data['id'] : null,
            'username' => (string)$data['login'],
            'avatar_url' => (string)($data['avatar_url'] ?? ('https://github.com/' . $data['login'] . '.png?size=200')),
            'name' => (string)($data['name'] ?? $data['login']),
            'bio' => (string)($data['bio'] ?? ''),
            'profile_url' => (string)($data['html_url'] ?? ('https://github.com/' . $data['login'])),
            'public_repos' => isset($data['public_repos']) ? (int)$data['public_repos'] : 0,
            'top_languages' => $langs,
        ];
    }

    // Fallback aman jika server lokal offline atau terkena GitHub API rate-limit
    return [
        'ok' => true,
        'synced_live' => false,
        'github_id' => null,
        'username' => $clean,
        'avatar_url' => 'https://github.com/' . rawurlencode($clean) . '.png?size=200',
        'name' => $clean,
        'bio' => '',
        'profile_url' => 'https://github.com/' . rawurlencode($clean),
        'public_repos' => null,
        'top_languages' => [],
    ];
}

/**
 * Parse URL GitHub repository menjadi [owner, repo, canonical_url].
 */
function parse_github_repo_url(string $url): ?array
{
    $trimmed = trim($url);
    if ($trimmed === '') {
        return null;
    }
    if (!preg_match('#^https?://(www\.)?github\.com/([a-zA-Z0-9-]{1,39})/([a-zA-Z0-9._-]{1,100})(?:\.git)?(?:/.*)?$#i', $trimmed, $m)) {
        return null;
    }
    $owner = $m[2];
    $repo = preg_replace('/\.git$/i', '', $m[3]);
    if ($repo === '' || $repo === '.' || $repo === '..') {
        return null;
    }
    return [
        'owner' => $owner,
        'repo' => $repo,
        'full_name' => $owner . '/' . $repo,
        'url' => 'https://github.com/' . $owner . '/' . $repo,
        'clone_url' => 'https://github.com/' . $owner . '/' . $repo . '.git',
    ];
}

/**
 * Validasi repository GitHub untuk pengumpulan tugas praktikan.
 * - Repository di bawah organisasi SIM-LAB (GITHUB_ORG_NAME) boleh berstatus Private dan diverifikasi memakai GITHUB_ORG_TOKEN.
 * - Repository pribadi di luar organisasi tetap wajib berstatus Public.
 * Memeriksa: format URL, akses/visibilitas, minimal 1 commit, dan ketepatan waktu terhadap deadline.
 */
function validate_github_repo(string $url, ?string $deadline = null): array
{
    $parsed = parse_github_repo_url($url);
    if (!$parsed) {
        return [
            'ok' => false,
            'error' => 'Format link repository GitHub tidak valid. Contoh yang benar: https://github.com/username/nama-repo',
        ];
    }

    $orgName = defined('GITHUB_ORG_NAME') ? GITHUB_ORG_NAME : simlab_env('GITHUB_ORG_NAME', 'simlab-informatika');
    $orgToken = defined('GITHUB_ORG_TOKEN') ? GITHUB_ORG_TOKEN : simlab_env('GITHUB_ORG_TOKEN', '');
    $isOrgRepo = function_exists('isSimlabOrgOwner')
        ? isSimlabOrgOwner($parsed['owner'])
        : ($orgName !== '' && strcasecmp(trim($parsed['owner']), trim($orgName)) === 0);
    $bearerToken = ($isOrgRepo && $orgToken !== '') ? $orgToken : null;

    $repoApi = 'https://api.github.com/repos/' . rawurlencode($parsed['owner']) . '/' . rawurlencode($parsed['repo']);
    $repoRes = github_api_request($repoApi, $bearerToken);

    if ($repoRes['status'] === 404) {
        return [
            'ok' => false,
            'error' => $isOrgRepo
                ? "Repository organisasi '{$parsed['full_name']}' tidak ditemukan atau GITHUB_ORG_TOKEN belum memiliki akses."
                : "Repository '{$parsed['full_name']}' tidak ditemukan atau berstatus Private. Pastikan repository disetel menjadi Public!",
        ];
    }

    if ($repoRes['status'] === 403) {
        return [
            'ok' => false,
            'error' => 'Batas kuota GitHub API tercapai sementara (rate limit). Coba beberapa menit lagi atau atur GITHUB_TOKEN pada server.',
        ];
    }

    if ($repoRes['status'] !== 200 || !is_array($repoRes['json'])) {
        return [
            'ok' => false,
            'error' => 'Gagal menghubungi GitHub API untuk memverifikasi repository. Periksa koneksi internet server Anda.',
        ];
    }

    if (!empty($repoRes['json']['private']) && !$isOrgRepo) {
        return [
            'ok' => false,
            'error' => "Repository '{$parsed['full_name']}' bersifat Private. Ubah visibilitasnya menjadi Public agar dapat dinilai Asprak.",
        ];
    }

    // Cek commit (minimal 1 commit) dan ambil total commits + timestamp commit terakhir
    $commitsApi = $repoApi . '/commits?per_page=1';
    $commitRes = github_api_request($commitsApi, $bearerToken);

    if ($commitRes['status'] === 409) {
        return [
            'ok' => false,
            'error' => "Repository '{$parsed['full_name']}' masih kosong (0 commit). Lakukan minimal 1 commit terlebih dahulu.",
        ];
    }

    if ($commitRes['status'] !== 200 || !is_array($commitRes['json']) || count($commitRes['json']) === 0) {
        return [
            'ok' => false,
            'error' => "Repository '{$parsed['full_name']}' belum memiliki commit. Pastikan kode tugas Anda sudah di-push.",
        ];
    }

    $latestCommit = $commitRes['json'][0];
    $rawDate = (string)($latestCommit['commit']['committer']['date'] ?? ($latestCommit['commit']['author']['date'] ?? ''));
    $commitTs = $rawDate !== '' ? strtotime($rawDate) : time();
    $lastCommitFormatted = date('Y-m-d H:i:s', $commitTs ?: time());

    // Hitung total commit dari header Link rel="last" (karena per_page=1)
    $commitCount = 1;
    $linkHeader = $commitRes['headers']['link'] ?? '';
    if ($linkHeader !== '' && preg_match('/[?&]page=(\d+)>;\s*rel="last"/', $linkHeader, $lm)) {
        $commitCount = max(1, (int)$lm[1]);
    }

    // Bandingkan waktu last commit dengan deadline modul
    $submissionStatus = 'no_deadline';
    if (!empty($deadline)) {
        $deadlineTs = strtotime((string)$deadline);
        if ($deadlineTs !== false) {
            $submissionStatus = ($commitTs <= $deadlineTs) ? 'on_time' : 'late';
        }
    }

    return [
        'ok' => true,
        'repo_url' => (string)($repoRes['json']['html_url'] ?? $parsed['url']),
        'repo_full_name' => (string)($repoRes['json']['full_name'] ?? $parsed['full_name']),
        'last_commit_at' => $lastCommitFormatted,
        'commit_count' => $commitCount,
        'submission_status' => $submissionStatus,
    ];
}

function decode_top_languages(?string $json): array
{
    if ($json === null || trim($json) === '') {
        return [];
    }
    $arr = json_decode($json, true);
    if (!is_array($arr)) {
        return [];
    }
    return array_values(array_slice(array_filter(array_map('strval', $arr)), 0, 3));
}

function render_language_chips(?string $json): string
{
    $langs = decode_top_languages($json);
    if (!$langs) {
        return '';
    }
    $out = '<span class="lang-chips">';
    foreach ($langs as $lang) {
        $out .= '<span class="lang-chip">' . htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') . '</span>';
    }
    $out .= '</span>';
    return $out;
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
