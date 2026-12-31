<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

if (!defined('GITHUB_ORG_NAME')) {
    define('GITHUB_ORG_NAME', simlab_env('GITHUB_ORG_NAME', 'simlab-informatika'));
}
if (!defined('GITHUB_ORG_TOKEN')) {
    define('GITHUB_ORG_TOKEN', simlab_env('GITHUB_ORG_TOKEN', ''));
}

/**
 * Helper untuk memanggil GitHub REST API.
 */
function githubApiRequest(string $endpoint, ?string $token = null): array
{
    $url = 'https://api.github.com' . $endpoint;

    $headers = [
        'Accept: application/vnd.github+json',
        'User-Agent: SIMLAB-App',
    ];

    $effectiveToken = ($token !== null && $token !== '') ? $token : simlab_env('GITHUB_TOKEN', '');
    if ($effectiveToken !== '') {
        $headers[] = 'Authorization: Bearer ' . $effectiveToken;
    }

    if (!function_exists('curl_init')) {
        return ['error' => true, 'code' => 0, 'message' => 'Ekstensi cURL PHP tidak aktif.', 'data' => []];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr !== '' || $response === false) {
        return ['error' => true, 'code' => $httpCode, 'message' => $curlErr !== '' ? $curlErr : 'Gagal membaca respons GitHub API', 'data' => []];
    }

    $data = json_decode((string)$response, true);

    if ($httpCode >= 400 || !is_array($data)) {
        return [
            'error'   => true,
            'code'    => $httpCode,
            'message' => is_array($data) ? (string)($data['message'] ?? 'Gagal menghubungi GitHub API') : 'Gagal menghubungi GitHub API',
            'data'    => [],
        ];
    }

    return ['error' => false, 'code' => $httpCode, 'data' => $data];
}

/**
 * Ambil daftar repositori milik user yang sedang login.
 */
function getUserRepos(string $token): array
{
    return githubApiRequest('/user/repos?sort=updated&per_page=30', $token);
}

/**
 * Ambil commit terakhir dari sebuah repositori.
 */
function getRepoLatestCommit(string $owner, string $repo, ?string $token = null): array
{
    $res = githubApiRequest('/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/commits?per_page=1', $token);

    if (!empty($res['error']) || empty($res['data'][0]) || !is_array($res['data'][0])) {
        return [
            'error' => true,
            'date'  => null,
            'msg'   => (string)($res['message'] ?? 'Belum ada commit'),
        ];
    }

    $commit = is_array($res['data'][0]['commit'] ?? null) ? $res['data'][0]['commit'] : [];

    return [
        'error' => false,
        'date'  => $commit['author']['date'] ?? ($commit['committer']['date'] ?? null), // ISO 8601 (UTC)
        'msg'   => (string)($commit['message'] ?? ''),
    ];
}

/**
 * Ambil seluruh repositori di dalam GitHub Organization.
 */
function getOrgRepos(string $org, ?string $token = null): array
{
    return githubApiRequest('/orgs/' . rawurlencode($org) . '/repos?sort=updated&per_page=100', $token);
}

/**
 * Normalisasi teks menjadi slug huruf kecil yang aman untuk URL/nama repo GitHub.
 */
function simlab_repo_slug(string $value): string
{
    $clean = strtolower(trim($value));
    $clean = preg_replace('/[^a-z0-9]+/', '-', $clean) ?? '';
    return trim($clean, '-');
}

/**
 * Normalisasi nama lengkap menjadi CamelCase/PascalCase tanpa spasi (mis. JevreneSamnyPratama).
 */
function simlab_name_camelcase(string $value): string
{
    $parts = preg_split('/[^a-zA-Z0-9]+/', trim($value)) ?: [];
    $out = '';
    foreach ($parts as $part) {
        if ($part !== '') {
            $out .= ucfirst(strtolower($part));
        }
    }
    return $out;
}

/**
 * Bangun nama repositori otomatis yang seragam & aman untuk URL GitHub saat auto-fork.
 * Pola: {matakuliah}-{kelas}-{tahun_ajaran}-pertemuan-{pertemuan}-{npm}-{NamaLengkap}
 * Contoh: pbo-a-2526-pertemuan-tubes-4524210046-JevreneSamnyPratama
 */
function buildSimlabForkRepoName(array $meta): string
{
    // 1. Mata kuliah: utamakan course_code, fallback course_name (tanpa prefix "Praktikum")
    $courseRaw = trim((string)($meta['course_code'] ?? ''));
    if ($courseRaw === '') {
        $courseRaw = preg_replace('/^\s*praktikum\s+/i', '', (string)($meta['course_name'] ?? '')) ?? '';
    }
    $courseSlug = simlab_repo_slug($courseRaw);
    if ($courseSlug === '') {
        $courseSlug = 'praktikum';
    }

    // 2. Kelas: ambil identifier ringkas seperti "a" dari "Kelas A - Web Fullstack"
    $classRaw = trim((string)($meta['class_name'] ?? ''));
    $classClean = preg_replace('/^\s*kelas\s+/i', '', $classRaw) ?? $classRaw;
    if (str_contains($classClean, '-')) {
        $beforeDash = trim(explode('-', $classClean, 2)[0]);
        if ($beforeDash !== '') {
            $classClean = $beforeDash;
        }
    }
    $classSlug = simlab_repo_slug($classClean);

    // 3. Tahun ajaran: 2025/2026 -> 2526, fallback semester_name / deadline / tahun sekarang
    $yearCode = '';
    $yearSources = [
        (string)($meta['academic_year'] ?? ''),
        (string)($meta['semester_name'] ?? ''),
    ];
    foreach ($yearSources as $src) {
        if (preg_match('/20(\d{2})\s*[\/-]\s*20(\d{2})/', $src, $ym)) {
            $yearCode = $ym[1] . $ym[2];
            break;
        }
        if (preg_match('/\b(\d{2})\s*[\/-]\s*(\d{2})\b/', $src, $ym)) {
            $yearCode = $ym[1] . $ym[2];
            break;
        }
    }
    if ($yearCode === '' && !empty($meta['deadline'])) {
        $dlTs = strtotime((string)$meta['deadline']);
        if ($dlTs !== false) {
            $yearCode = date('y', $dlTs);
        }
    }
    if ($yearCode === '') {
        $yearCode = date('y');
    }

    // 4. Pertemuan: deteksi tubes/uas/uts/responsi, else meeting_no, else angka dari judul tugas
    $titleRaw = trim((string)($meta['assignment_title'] ?? ''));
    $meetingSlug = '';
    if (preg_match('/\b(tubes|tugas\s+besar)\b/i', $titleRaw)) {
        $meetingSlug = 'tubes';
    } elseif (preg_match('/\b(responsi|uas|uts)\b/i', $titleRaw, $tm)) {
        $meetingSlug = strtolower($tm[1]);
    } elseif (!empty($meta['meeting_no']) && (int)$meta['meeting_no'] > 0) {
        $meetingSlug = (string)(int)$meta['meeting_no'];
    } elseif (preg_match('/(?:pertemuan|modul|tugas|sesi|\bp)\s*[-#:]?\s*(\d+)/i', $titleRaw, $mm)) {
        $meetingSlug = (string)(int)$mm[1];
    } else {
        $meetingSlug = simlab_repo_slug($titleRaw) ?: 'umum';
        if (strlen($meetingSlug) > 20) {
            $meetingSlug = rtrim(substr($meetingSlug, 0, 20), '-');
        }
    }

    // 5. Identitas mahasiswa: NIM/NPM (fallback github_username) + Nama Lengkap CamelCase
    $nimRaw = trim((string)($meta['student_nim'] ?? ''));
    if ($nimRaw === '') {
        $nimRaw = trim((string)($meta['github_username'] ?? ''));
    }
    $idPart = preg_replace('/[^a-zA-Z0-9]+/', '', $nimRaw) ?? '';
    $namePart = simlab_name_camelcase((string)($meta['student_name'] ?? ''));

    $segments = array_values(array_filter([
        $courseSlug,
        $classSlug,
        $yearCode,
        'pertemuan',
        $meetingSlug,
        $idPart,
        $namePart,
    ], static fn(string $s): bool => $s !== ''));

    $repoName = implode('-', $segments);
    $repoName = preg_replace('/-+/', '-', $repoName) ?? $repoName;
    $repoName = trim($repoName, '-');

    // Batas maksimal nama repository GitHub adalah 100 karakter
    if (strlen($repoName) > 100) {
        $repoName = rtrim(substr($repoName, 0, 100), '-');
    }

    return $repoName !== '' ? $repoName : 'simlab-submission';
}

/**
 * Fork repository mahasiswa ke dalam organisasi GitHub SIM-LAB.
 */
function forkRepoToOrg(
    string $owner,
    string $repo,
    ?string $orgName = null,
    ?string $orgToken = null,
    ?string $customName = null
): array {
    $targetOrg = ($orgName !== null && $orgName !== '') ? $orgName : GITHUB_ORG_NAME;
    $token = ($orgToken !== null && $orgToken !== '') ? $orgToken : GITHUB_ORG_TOKEN;
    if ($token === '') {
        return ['success' => false, 'message' => 'GITHUB_ORG_TOKEN belum diset di file .env'];
    }

    if (!function_exists('curl_init')) {
        return ['success' => false, 'message' => 'Ekstensi cURL PHP tidak aktif.'];
    }

    $url = 'https://api.github.com/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/forks';
    $bodyData = ['organization' => $targetOrg];
    $cleanCustomName = '';
    if ($customName !== null && trim($customName) !== '') {
        $cleanCustomName = trim($customName);
        $cleanCustomName = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $cleanCustomName) ?? '';
        $cleanCustomName = trim($cleanCustomName, '-');
        if (strlen($cleanCustomName) > 100) {
            $cleanCustomName = rtrim(substr($cleanCustomName, 0, 100), '-');
        }
        if ($cleanCustomName !== '') {
            $bodyData['name'] = $cleanCustomName;
        }
    }
    $payload = json_encode($bodyData);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Accept: application/vnd.github+json',
            'User-Agent: SIMLAB-App',
            'Content-Type: application/json',
        ],
    ]);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr !== '' || $response === false) {
        return ['success' => false, 'message' => 'cURL Error: ' . ($curlErr !== '' ? $curlErr : 'Gagal menghubungi GitHub API')];
    }

    $data = json_decode((string)$response, true);

    // GitHub mengembalikan HTTP 202 (Accepted) saat fork berhasil dijadwalkan
    if ($httpCode === 202 || $httpCode === 200) {
        $finalRepoName = $cleanCustomName !== '' ? $cleanCustomName : $repo;
        $htmlUrl = is_array($data) ? (string)($data['html_url'] ?? '') : '';
        return [
            'success'   => true,
            'message'   => 'Berhasil di-fork ke ' . $targetOrg . '/' . $finalRepoName,
            'repo_name' => $finalRepoName,
            'html_url'  => $htmlUrl !== '' ? $htmlUrl : "https://github.com/{$targetOrg}/{$finalRepoName}",
            'data'      => is_array($data) ? $data : [],
        ];
    }

    $msg = is_array($data) ? (string)($data['message'] ?? "Gagal fork (HTTP {$httpCode})") : "Gagal fork (HTTP {$httpCode})";
    return [
        'success' => false,
        'message' => $msg,
    ];
}
