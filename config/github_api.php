<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

if (!defined('GITHUB_ORG_NAME')) {
    define('GITHUB_ORG_NAME', simlab_env('GITHUB_ORG_NAME', 'simlab-informatika'));
}
if (!defined('GITHUB_ORG_TOKEN')) {
    define('GITHUB_ORG_TOKEN', simlab_env('GITHUB_ORG_TOKEN', ''));
}
if (!defined('GITHUB_WEBHOOK_SECRET')) {
    define('GITHUB_WEBHOOK_SECRET', simlab_env('GITHUB_WEBHOOK_SECRET', ''));
}

/**
 * Helper untuk memanggil GitHub REST API dengan pengukuran latensi (duration_ms).
 */
function githubApiRequest(
    string $endpoint,
    ?string $token = null,
    string $method = 'GET',
    ?array $jsonBody = null
): array {
    $url = 'https://api.github.com' . $endpoint;
    $startedAt = hrtime(true);

    $headers = [
        'Accept: application/vnd.github+json',
        'User-Agent: SIMLAB-App',
    ];

    $effectiveToken = ($token !== null && $token !== '') ? $token : simlab_env('GITHUB_TOKEN', '');
    if ($effectiveToken !== '') {
        $headers[] = 'Authorization: Bearer ' . $effectiveToken;
    }

    if (!function_exists('curl_init')) {
        return [
            'error'       => true,
            'code'        => 0,
            'duration_ms' => 0,
            'message'     => 'Ekstensi cURL PHP tidak aktif.',
            'data'        => [],
        ];
    }

    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
    ];
    if ($jsonBody !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_HTTPHEADER] = $headers;
        $opts[CURLOPT_POSTFIELDS] = json_encode($jsonBody);
    }
    curl_setopt_array($ch, $opts);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    $durationMs = (int)max(0, round((hrtime(true) - $startedAt) / 1_000_000));

    if ($curlErr !== '' || $response === false) {
        return [
            'error'       => true,
            'code'        => $httpCode,
            'duration_ms' => $durationMs,
            'message'     => $curlErr !== '' ? $curlErr : 'Gagal membaca respons GitHub API',
            'data'        => [],
        ];
    }

    $data = json_decode((string)$response, true);

    if ($httpCode >= 400 || !is_array($data)) {
        return [
            'error'       => true,
            'code'        => $httpCode,
            'duration_ms' => $durationMs,
            'message'     => is_array($data) ? (string)($data['message'] ?? 'Gagal menghubungi GitHub API') : 'Gagal menghubungi GitHub API',
            'data'        => [],
        ];
    }

    return [
        'error'       => false,
        'code'        => $httpCode,
        'duration_ms' => $durationMs,
        'data'        => $data,
    ];
}

/**
 * Catat log performa sinkronisasi / webhook / arsip ke tabel sync_logs.
 */
function log_sync_event(
    PDO $pdo,
    ?int $submissionId,
    ?int $triggeredBy,
    string $actionType,
    ?int $httpStatus,
    int $durationMs,
    string $status,
    string $message = ''
): void {
    $allowedActions = ['single_sync', 'batch_sync', 'webhook', 'archive'];
    $safeAction = in_array($actionType, $allowedActions, true) ? $actionType : 'single_sync';
    $safeStatus = $status === 'success' ? 'success' : 'failed';

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO sync_logs (submission_id, triggered_by, action_type, http_status, duration_ms, status, message)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $submissionId,
            $triggeredBy,
            $safeAction,
            $httpStatus,
            max(0, $durationMs),
            $safeStatus,
            mb_substr($message, 0, 500),
        ]);
    } catch (Throwable $e) {
        // Jangan menggagalkan alur utama jika pencatatan log mengalami kendala
    }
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
            'error'       => true,
            'code'        => (int)($res['code'] ?? 0),
            'duration_ms' => (int)($res['duration_ms'] ?? 0),
            'date'        => null,
            'msg'         => (string)($res['message'] ?? 'Belum ada commit'),
        ];
    }

    $commit = is_array($res['data'][0]['commit'] ?? null) ? $res['data'][0]['commit'] : [];

    return [
        'error'       => false,
        'code'        => (int)($res['code'] ?? 200),
        'duration_ms' => (int)($res['duration_ms'] ?? 0),
        'date'        => $commit['author']['date'] ?? ($commit['committer']['date'] ?? null), // ISO 8601 (UTC)
        'msg'         => (string)($commit['message'] ?? ''),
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
        return ['success' => false, 'code' => 0, 'duration_ms' => 0, 'message' => 'GITHUB_ORG_TOKEN belum diset di file .env'];
    }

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

    $endpoint = '/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/forks';
    $res = githubApiRequest($endpoint, $token, 'POST', $bodyData);
    $httpCode = (int)($res['code'] ?? 0);
    $durationMs = (int)($res['duration_ms'] ?? 0);
    $data = is_array($res['data'] ?? null) ? $res['data'] : [];

    // GitHub mengembalikan HTTP 202 (Accepted) saat fork berhasil dijadwalkan
    if ($httpCode === 202 || $httpCode === 200) {
        $finalRepoName = $cleanCustomName !== '' ? $cleanCustomName : (string)($data['name'] ?? $repo);
        $fullName = (string)($data['full_name'] ?? "{$targetOrg}/{$finalRepoName}");
        $htmlUrl = (string)($data['html_url'] ?? "https://github.com/{$targetOrg}/{$finalRepoName}");
        return [
            'success'     => true,
            'code'        => $httpCode,
            'duration_ms' => $durationMs,
            'message'     => 'Berhasil di-fork ke ' . $fullName,
            'repo_name'   => $finalRepoName,
            'full_name'   => $fullName,
            'html_url'    => $htmlUrl,
            'data'        => $data,
        ];
    }

    return [
        'success'     => false,
        'code'        => $httpCode,
        'duration_ms' => $durationMs,
        'message'     => (string)($res['message'] ?? "Gagal fork (HTTP {$httpCode})"),
    ];
}

/**
 * Arsipkan permanen (read-only freeze) repository fork di GitHub Organization.
 * Endpoint: PATCH /repos/{org}/{repo} dengan {"archived": true}
 */
function archiveOrgRepo(string $orgName, string $repoName, ?string $orgToken = null): array
{
    $targetOrg = trim($orgName) !== '' ? trim($orgName) : GITHUB_ORG_NAME;
    $token = ($orgToken !== null && $orgToken !== '') ? $orgToken : GITHUB_ORG_TOKEN;
    if ($token === '') {
        return ['success' => false, 'code' => 0, 'duration_ms' => 0, 'message' => 'GITHUB_ORG_TOKEN belum diset di file .env'];
    }

    $endpoint = '/repos/' . rawurlencode($targetOrg) . '/' . rawurlencode($repoName);
    $res = githubApiRequest($endpoint, $token, 'PATCH', ['archived' => true]);
    $httpCode = (int)($res['code'] ?? 0);
    $durationMs = (int)($res['duration_ms'] ?? 0);
    $data = is_array($res['data'] ?? null) ? $res['data'] : [];

    if (empty($res['error']) && !empty($data['archived'])) {
        return [
            'success'     => true,
            'code'        => $httpCode,
            'duration_ms' => $durationMs,
            'full_name'   => (string)($data['full_name'] ?? "{$targetOrg}/{$repoName}"),
            'html_url'    => (string)($data['html_url'] ?? "https://github.com/{$targetOrg}/{$repoName}"),
            'message'     => "Repo {$targetOrg}/{$repoName} berhasil diarsipkan permanen (read-only).",
        ];
    }

    return [
        'success'     => false,
        'code'        => $httpCode,
        'duration_ms' => $durationMs,
        'message'     => (string)($res['message'] ?? "Gagal mengarsipkan repo (HTTP {$httpCode})"),
    ];
}

/**
 * Ambil daftar file root + sampel teks (README & file kode utama) untuk deteksi kemiripan dasar.
 */
function getRepoSimilaritySnapshot(string $owner, string $repo, ?string $token = null): array
{
    $endpoint = '/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/contents';
    $res = githubApiRequest($endpoint, $token);
    if (!empty($res['error']) || !is_array($res['data'])) {
        return [
            'error'       => true,
            'message'     => (string)($res['message'] ?? 'Gagal membaca struktur file repo'),
            'files'       => [],
            'sampled'     => [],
            'text'        => '',
            'duration_ms' => (int)($res['duration_ms'] ?? 0),
        ];
    }

    $codeExts = ['php', 'js', 'ts', 'py', 'java', 'html', 'css', 'sql', 'c', 'cpp', 'go', 'md', 'txt'];
    $allFiles = [];
    $candidates = [];

    foreach ($res['data'] as $item) {
        if (!is_array($item) || empty($item['name'])) {
            continue;
        }
        $name = (string)$item['name'];
        $type = (string)($item['type'] ?? 'file');
        $allFiles[] = $type === 'dir' ? $name . '/' : $name;

        if ($type !== 'file') {
            continue;
        }
        $size = (int)($item['size'] ?? 0);
        if ($size <= 0 || $size > 35000) {
            continue;
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, $codeExts, true)) {
            $priority = str_starts_with(strtolower($name), 'readme') ? 2 : 1;
            $candidates[] = ['name' => $name, 'path' => (string)($item['path'] ?? $name), 'priority' => $priority];
        }
    }

    // Prioritaskan file kode utama terlebih dahulu, lalu README, maksimal 3 file per repo agar cepat & hemat rate-limit
    usort($candidates, static fn(array $a, array $b): int => $a['priority'] <=> $b['priority']);
    $selected = array_slice($candidates, 0, 3);

    $sampledFiles = [];
    $chunks = [];
    $totalMs = (int)($res['duration_ms'] ?? 0);

    foreach ($selected as $f) {
        $fRes = githubApiRequest('/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/contents/' . str_replace('%2F', '/', rawurlencode($f['path'])), $token);
        $totalMs += (int)($fRes['duration_ms'] ?? 0);
        if (empty($fRes['error']) && is_array($fRes['data']) && !empty($fRes['data']['content'])) {
            $decoded = base64_decode(str_replace(["\r", "\n"], '', (string)$fRes['data']['content']), true);
            if (is_string($decoded) && $decoded !== '') {
                $sampledFiles[] = $f['name'];
                $chunks[] = mb_substr($decoded, 0, 12000);
            }
        }
    }

    sort($allFiles);

    return [
        'error'       => false,
        'message'     => '',
        'files'       => $allFiles,
        'sampled'     => $sampledFiles,
        'text'        => implode("\n", $chunks),
        'duration_ms' => $totalMs,
    ];
}

/**
 * Hitung kemiripan dasar antara dua teks menggunakan Cosine Similarity berbasis token kata & similar_text().
 */
function computeCodeSimilarity(array $snapA, array $snapB): array
{
    $tokenize = static function (string $text): array {
        $lower = strtolower($text);
        $tokens = preg_split('/[^a-z0-9_]+/', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $freq = [];
        foreach ($tokens as $tok) {
            if (strlen($tok) < 2) {
                continue;
            }
            $freq[$tok] = ($freq[$tok] ?? 0) + 1;
        }
        return $freq;
    };

    $freqA = $tokenize((string)($snapA['text'] ?? ''));
    $freqB = $tokenize((string)($snapB['text'] ?? ''));

    $dot = 0.0;
    $normA = 0.0;
    $normB = 0.0;
    foreach ($freqA as $k => $v) {
        $normA += $v * $v;
        if (isset($freqB[$k])) {
            $dot += $v * $freqB[$k];
        }
    }
    foreach ($freqB as $v) {
        $normB += $v * $v;
    }
    $cosinePct = ($normA > 0 && $normB > 0) ? round(($dot / (sqrt($normA) * sqrt($normB))) * 100, 1) : 0.0;

    // Normalize whitespace & limit length for fast similar_text()
    $normTextA = substr(trim(preg_replace('/\s+/', ' ', strtolower((string)($snapA['text'] ?? ''))) ?? ''), 0, 4000);
    $normTextB = substr(trim(preg_replace('/\s+/', ' ', strtolower((string)($snapB['text'] ?? ''))) ?? ''), 0, 4000);
    $similarPct = 0.0;
    if ($normTextA !== '' && $normTextB !== '') {
        similar_text($normTextA, $normTextB, $similarPct);
        $similarPct = round($similarPct, 1);
    }

    // Kemiripan struktur file (Jaccard similarity)
    $filesA = array_map('strtolower', (array)($snapA['files'] ?? []));
    $filesB = array_map('strtolower', (array)($snapB['files'] ?? []));
    $shared = array_values(array_intersect($filesA, $filesB));
    $unionCount = count(array_unique(array_merge($filesA, $filesB)));
    $structurePct = $unionCount > 0 ? round((count($shared) / $unionCount) * 100, 1) : 0.0;

    $hasText = ($normTextA !== '' && $normTextB !== '');
    $overall = $hasText
        ? round(($cosinePct * 0.55) + ($similarPct * 0.30) + ($structurePct * 0.15), 1)
        : $structurePct;

    return [
        'overall_pct'   => $overall,
        'cosine_pct'    => $cosinePct,
        'similar_pct'   => $similarPct,
        'structure_pct' => $structurePct,
        'shared_files'  => $shared,
        'level'         => $overall >= 70 ? 'high' : ($overall >= 40 ? 'medium' : 'low'),
    ];
}
