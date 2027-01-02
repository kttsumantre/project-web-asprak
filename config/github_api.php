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

    // HTTP 204 (No Content) adalah respons sukses (mis. user sudah menjadi collaborator)
    if ($httpCode === 204) {
        return [
            'error'       => false,
            'code'        => $httpCode,
            'duration_ms' => $durationMs,
            'data'        => [],
        ];
    }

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
    $effectiveToken = $token;
    if (isSimlabOrgOwner($owner) && GITHUB_ORG_TOKEN !== '') {
        $effectiveToken = GITHUB_ORG_TOKEN;
    }
    $res = githubApiRequest('/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/commits?per_page=1', $effectiveToken);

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
 * Cek apakah owner repo merupakan GitHub Organization resmi SIM-LAB.
 */
function isSimlabOrgOwner(string $owner): bool
{
    $orgName = defined('GITHUB_ORG_NAME') ? GITHUB_ORG_NAME : simlab_env('GITHUB_ORG_NAME', 'simlab-informatika');
    return $orgName !== '' && strcasecmp(trim($owner), trim($orgName)) === 0;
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
 * Menggunakan slug nama mata kuliah (bukan kode matkul), misalnya:
 *   "Praktikum Pemrograman Web" -> "pemrograman-web-a-2526-pertemuan-2-4524210046-NamaMahasiswa"
 *
 * Pola: {slug-nama-matkul}-{kelas}-{tahun_ajaran}-pertemuan-{pertemuan}-{npm}-{NamaLengkap}
 */
function buildSimlabForkRepoName(array $meta): string
{
    // 1. Mata kuliah: utamakan nama mata kuliah (slug tanpa kata "praktikum"), fallback course_code
    $courseRaw = trim((string)($meta['course_name'] ?? ''));
    if ($courseRaw !== '') {
        $courseRaw = preg_replace('/\bpraktikum\b/i', ' ', $courseRaw) ?? $courseRaw;
        $courseRaw = trim(preg_replace('/\s+/', ' ', $courseRaw) ?? $courseRaw);
    }
    if ($courseRaw === '') {
        $courseRaw = trim((string)($meta['course_code'] ?? ''));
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
    $effectiveToken = $token;
    if (isSimlabOrgOwner($owner) && GITHUB_ORG_TOKEN !== '') {
        $effectiveToken = GITHUB_ORG_TOKEN;
    }
    $endpoint = '/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/contents';
    $res = githubApiRequest($endpoint, $effectiveToken);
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
        $fRes = githubApiRequest('/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/contents/' . str_replace('%2F', '/', rawurlencode($f['path'])), $effectiveToken);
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

/**
 * Normalisasi singkatan mata kuliah menjadi fallback slug pendek [a-z0-9] (maks. 20 karakter).
 * Contoh:
 *   "Pemrograman Web"               -> "pemweb"
 *   "Basis Data"                    -> "basdat"
 *   "Algoritma dan Struktur Data"   -> "asd"
 *   "Praktikum Pemrograman Web"     -> "pemweb"
 */
function autoSingkatanMatkul(string $namaMatkul): string
{
    $raw = strtolower(trim($namaMatkul));
    if ($raw === '') {
        return 'matkul';
    }

    // Kamus singkatan umum mata kuliah Informatika
    $known = [
        'pemrograman berorientasi objek' => 'pbo',
        'algoritma dan struktur data'    => 'asd',
        'algoritma struktur data'        => 'asd',
        'algoritma dan pemrograman'      => 'alpro',
        'algoritma pemrograman'          => 'alpro',
        'pemrograman web'                => 'pemweb',
        'basis data'                     => 'basdat',
        'jaringan komputer'              => 'jarkom',
        'sistem operasi'                 => 'sisop',
        'rekayasa perangkat lunak'       => 'rpl',
        'kecerdasan buatan'              => 'ai',
        'machine learning'               => 'ml',
        'interaksi manusia dan komputer' => 'imk',
        'struktur data'                  => 'strukdat',
    ];
    foreach ($known as $phrase => $abbr) {
        if (str_contains($raw, $phrase)) {
            return $abbr;
        }
    }

    // Bersihkan kata umum / penghubung
    $stopWords = ['praktikum', 'pengantar', 'lab', 'laboratorium', 'dan', 'di', 'ke', 'dari', 'of', 'and', 'the', 'untuk', 'dasar'];
    $parts = preg_split('/[^a-z0-9]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $words = array_values(array_filter(
        $parts,
        static fn(string $w): bool => !in_array($w, $stopWords, true)
    ));
    if (!$words) {
        $words = $parts;
    }
    if (!$words) {
        return 'matkul';
    }

    $count = count($words);
    if ($count === 1) {
        $abbr = substr($words[0], 0, 6);
    } elseif ($count === 2) {
        $abbr = substr($words[0], 0, 3) . substr($words[1], 0, 3);
    } else {
        $abbr = '';
        foreach ($words as $w) {
            $abbr .= $w[0];
        }
    }

    $clean = strtolower(preg_replace('/[^a-z0-9]/', '', $abbr) ?? '');
    $clean = substr($clean, 0, 20);
    return $clean !== '' ? $clean : 'matkul';
}

/**
 * Normalisasi kode tahun ajaran + semester menjadi hanya angka (contoh: "20262" = 2026 Genap).
 */
function simlab_ta_code(array $meta): string
{
    $year = '';
    $termDigit = '';

    $sources = [
        (string)($meta['academic_year'] ?? ''),
        (string)($meta['semester_name'] ?? ''),
    ];
    foreach ($sources as $src) {
        if (preg_match('/(20\d{2})\s*[\/-]\s*(20\d{2})/', $src, $ym)) {
            $termStr = strtolower((string)($meta['term'] ?? '') . ' ' . $src);
            if (str_contains($termStr, 'genap')) {
                $year = $ym[2];
                $termDigit = '2';
            } elseif (str_contains($termStr, 'ganjil')) {
                $year = $ym[1];
                $termDigit = '1';
            } else {
                $year = $ym[1];
                $termDigit = '1';
            }
            break;
        }
        if (preg_match('/\b(20\d{2})\b/', $src, $ym)) {
            $year = $ym[1];
            $termStr = strtolower((string)($meta['term'] ?? '') . ' ' . $src);
            $termDigit = str_contains($termStr, 'genap') ? '2' : '1';
            break;
        }
    }

    if ($year === '') {
        $ts = !empty($meta['deadline']) ? strtotime((string)$meta['deadline']) : time();
        if ($ts === false) {
            $ts = time();
        }
        $year = date('Y', $ts);
        $month = (int)date('n', $ts);
        $termDigit = $month <= 6 ? '2' : '1';
    }

    $code = preg_replace('/\D/', '', $year . $termDigit) ?? '';
    return $code !== '' ? $code : date('Y') . '1';
}

/**
 * Bangun nama repo standar jangka panjang untuk organisasi GitHub SIM-LAB.
 * Format: <ta>-<singkatan_matkul>-<modul>-<nim>-<NamaPascalCase>
 * Contoh: 20262-pemweb-tugas2-230101002-KetutSumantre
 */
function buildSimlabRepoName(
    string $ta,
    string $matkulSlug,
    string $modul,
    string $nim,
    string $nama
): string {
    $cleanTa = preg_replace('/\D/', '', $ta) ?? '';
    if ($cleanTa === '') {
        $cleanTa = date('Y') . '1';
    }

    $cleanMatkul = strtolower(preg_replace('/[^a-z0-9]/', '', $matkulSlug) ?? '');
    if ($cleanMatkul === '') {
        $cleanMatkul = 'matkul';
    }
    $cleanMatkul = substr($cleanMatkul, 0, 20);

    $cleanModul = strtolower(preg_replace('/[^a-z0-9]/', '', $modul) ?? '');
    if ($cleanModul === '') {
        $cleanModul = 'tugas';
    }
    $cleanModul = substr($cleanModul, 0, 25);

    $cleanNim = preg_replace('/[^a-zA-Z0-9]/', '', $nim) ?? '';
    if ($cleanNim === '') {
        $cleanNim = 'mhs';
    }
    $cleanNim = substr($cleanNim, 0, 20);

    $namaPascal = simlab_name_camelcase($nama);
    if ($namaPascal === '') {
        $namaPascal = 'Mahasiswa';
    }
    $namaPascal = substr($namaPascal, 0, 25);

    $repoName = implode('-', [$cleanTa, $cleanMatkul, $cleanModul, $cleanNim, $namaPascal]);
    if (strlen($repoName) > 100) {
        $repoName = rtrim(substr($repoName, 0, 100), '-');
    }

    return $repoName !== '' ? $repoName : 'simlab-tugas';
}

/**
 * Bangun nama repo otomatis untuk pembuatan repo private tugas di GitHub Organization.
 * Menggunakan buildSimlabRepoName(): <ta>-<singkatan_matkul>-<modul>-<nim>-<NamaPascalCase>
 * Contoh: 20262-pemweb-tugas2-230101002-KetutSumantre
 */
function buildSimlabOrgRepoName(array $meta): string
{
    $ta = simlab_ta_code($meta);

    $singkatan = strtolower(preg_replace('/[^a-z0-9]/', '', (string)($meta['course_singkatan_repo'] ?? $meta['singkatan_repo'] ?? '')) ?? '');
    if ($singkatan === '') {
        $fallbackSrc = trim((string)($meta['course_name'] ?? ''));
        if ($fallbackSrc === '') {
            $fallbackSrc = trim((string)($meta['course_code'] ?? 'matkul'));
        }
        $singkatan = autoSingkatanMatkul($fallbackSrc);
    }

    $titleRaw = trim((string)($meta['assignment_title'] ?? ''));
    if ($titleRaw === '' && !empty($meta['meeting_no'])) {
        $modul = 'modul' . (int)$meta['meeting_no'];
    } elseif (preg_match('/\b(tugas|modul|pertemuan|responsi|uts|uas)\s*[-#:]?\s*(\d+)/i', $titleRaw, $mm)) {
        $modul = strtolower($mm[1]) . (int)$mm[2];
    } else {
        $modul = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $titleRaw) ?? '') ?: 'tugas';
    }

    $nim = trim((string)($meta['student_nim'] ?? ''));
    if ($nim === '') {
        $nim = trim((string)($meta['github_username'] ?? ''));
    }

    $nama = trim((string)($meta['student_name'] ?? $meta['github_username'] ?? 'Mahasiswa'));

    return buildSimlabRepoName($ta, $singkatan, $modul, $nim, $nama);
}

/**
 * Buat repositori private baru di dalam GitHub Organization (POST /orgs/{org}/repos).
 */
function createOrgPrivateRepo(
    string $repoName,
    string $description = '',
    ?string $orgName = null,
    ?string $orgToken = null
): array {
    $targetOrg = trim((string)($orgName ?? '')) !== '' ? trim((string)$orgName) : GITHUB_ORG_NAME;
    $token = trim((string)($orgToken ?? '')) !== '' ? trim((string)$orgToken) : GITHUB_ORG_TOKEN;
    if ($token === '') {
        return [
            'success'        => false,
            'already_exists' => false,
            'code'           => 0,
            'duration_ms'    => 0,
            'message'        => 'Token organisasi GitHub (GITHUB_ORG_TOKEN) belum dikonfigurasi di file .env.',
        ];
    }

    $cleanName = trim(preg_replace('/[^a-zA-Z0-9._-]+/', '-', trim($repoName)) ?? '', '-');
    if (strlen($cleanName) > 100) {
        $cleanName = rtrim(substr($cleanName, 0, 100), '-');
    }
    if ($cleanName === '') {
        return [
            'success'        => false,
            'already_exists' => false,
            'code'           => 0,
            'duration_ms'    => 0,
            'message'        => 'Nama repositori tidak valid.',
        ];
    }

    $endpoint = '/orgs/' . rawurlencode($targetOrg) . '/repos';
    $payload = [
        'name'        => $cleanName,
        'description' => mb_substr(trim($description), 0, 250),
        'private'     => true,
        'auto_init'   => true,
    ];

    $res = githubApiRequest($endpoint, $token, 'POST', $payload);
    $httpCode = (int)($res['code'] ?? 0);
    $durationMs = (int)($res['duration_ms'] ?? 0);
    $data = is_array($res['data'] ?? null) ? $res['data'] : [];

    if (empty($res['error']) && ($httpCode === 201 || $httpCode === 200)) {
        $finalName = (string)($data['name'] ?? $cleanName);
        $fullName  = (string)($data['full_name'] ?? "{$targetOrg}/{$finalName}");
        $htmlUrl   = (string)($data['html_url'] ?? "https://github.com/{$targetOrg}/{$finalName}");
        $cloneUrl  = (string)($data['clone_url'] ?? ($htmlUrl . '.git'));
        return [
            'success'        => true,
            'already_exists' => false,
            'code'           => $httpCode,
            'duration_ms'    => $durationMs,
            'repo_name'      => $finalName,
            'full_name'      => $fullName,
            'html_url'       => $htmlUrl,
            'clone_url'      => $cloneUrl,
            'message'        => "Repo private {$fullName} berhasil dibuat.",
            'data'           => $data,
        ];
    }

    $rawMsg = (string)($res['message'] ?? '');
    $isExists = ($httpCode === 422 && stripos($rawMsg, 'already exists') !== false)
        || stripos($rawMsg, 'name already exists') !== false;

    if ($isExists) {
        $friendly = "Repositori {$targetOrg}/{$cleanName} sudah pernah dibuat di organisasi.";
    } elseif ($httpCode === 401 || $httpCode === 403) {
        $friendly = 'Token API GitHub tidak memiliki izin membuat repositori di organisasi (butuh scope repo & admin:org / write Administration).';
    } elseif ($httpCode === 404) {
        $friendly = "Organisasi GitHub \"{$targetOrg}\" tidak ditemukan atau token tidak memiliki akses.";
    } else {
        $friendly = $rawMsg !== '' ? "Gagal membuat repo GitHub: {$rawMsg}" : "Gagal membuat repo GitHub (HTTP {$httpCode}).";
    }

    return [
        'success'        => false,
        'already_exists' => $isExists,
        'code'           => $httpCode,
        'duration_ms'    => $durationMs,
        'repo_name'      => $cleanName,
        'full_name'      => "{$targetOrg}/{$cleanName}",
        'html_url'       => "https://github.com/{$targetOrg}/{$cleanName}",
        'clone_url'      => "https://github.com/{$targetOrg}/{$cleanName}.git",
        'message'        => $friendly,
    ];
}

/**
 * Undang username GitHub mahasiswa sebagai collaborator dengan permission push.
 * Endpoint: PUT /repos/{org}/{repo}/collaborators/{username}
 */
function inviteOrgRepoCollaborator(
    string $orgName,
    string $repoName,
    string $githubUsername,
    string $permission = 'push',
    ?string $orgToken = null
): array {
    $targetOrg = trim($orgName) !== '' ? trim($orgName) : GITHUB_ORG_NAME;
    $token = trim((string)($orgToken ?? '')) !== '' ? trim((string)$orgToken) : GITHUB_ORG_TOKEN;
    $username = ltrim(trim($githubUsername), '@');

    if ($username === '') {
        return [
            'success'     => false,
            'status'      => 'failed',
            'code'        => 0,
            'duration_ms' => 0,
            'message'     => 'Username GitHub mahasiswa belum diisi.',
        ];
    }
    if ($token === '') {
        return [
            'success'     => false,
            'status'      => 'failed',
            'code'        => 0,
            'duration_ms' => 0,
            'message'     => 'GITHUB_ORG_TOKEN belum dikonfigurasi di file .env.',
        ];
    }

    $allowedPerm = in_array($permission, ['pull', 'triage', 'push', 'maintain', 'admin'], true) ? $permission : 'push';
    $endpoint = '/repos/' . rawurlencode($targetOrg) . '/' . rawurlencode($repoName)
        . '/collaborators/' . rawurlencode($username);
    $res = githubApiRequest($endpoint, $token, 'PUT', ['permission' => $allowedPerm]);
    $httpCode = (int)($res['code'] ?? 0);
    $durationMs = (int)($res['duration_ms'] ?? 0);

    if (empty($res['error']) && $httpCode === 201) {
        return [
            'success'     => true,
            'status'      => 'invited',
            'code'        => $httpCode,
            'duration_ms' => $durationMs,
            'message'     => "Undangan kolaborator (push) telah dikirim ke @{$username}.",
        ];
    }
    if (empty($res['error']) && $httpCode === 204) {
        return [
            'success'     => true,
            'status'      => 'already_collaborator',
            'code'        => $httpCode,
            'duration_ms' => $durationMs,
            'message'     => "@{$username} sudah menjadi kolaborator pada repo ini.",
        ];
    }

    $rawMsg = (string)($res['message'] ?? '');
    if ($httpCode === 404) {
        $friendly = "Username GitHub @{$username} atau repo {$targetOrg}/{$repoName} tidak ditemukan.";
    } elseif ($httpCode === 403 || $httpCode === 401) {
        $friendly = 'Token API tidak memiliki izin mengundang kolaborator.';
    } else {
        $friendly = $rawMsg !== '' ? "Gagal mengundang @{$username}: {$rawMsg}" : "Gagal mengundang kolaborator (HTTP {$httpCode}).";
    }

    return [
        'success'     => false,
        'status'      => 'failed',
        'code'        => $httpCode,
        'duration_ms' => $durationMs,
        'message'     => $friendly,
    ];
}

/**
 * Orkestrasi: buat repo private di organisasi lalu undang mahasiswa sebagai collaborator (push).
 */
function createStudentAssignmentRepo(
    array $meta,
    string $githubUsername,
    ?string $orgName = null,
    ?string $orgToken = null
): array {
    $targetOrg = trim((string)($orgName ?? '')) !== '' ? trim((string)$orgName) : GITHUB_ORG_NAME;
    $username = ltrim(trim($githubUsername), '@');

    if ($username === '') {
        return [
            'success'             => false,
            'collaborator_status' => 'failed',
            'code'                => 0,
            'duration_ms'         => 0,
            'message'             => 'Username GitHub Anda belum diisi. Lengkapi terlebih dahulu di halaman Profil & GitHub.',
        ];
    }

    $repoSlug = buildSimlabOrgRepoName($meta);
    $descParts = array_filter([
        trim((string)($meta['course_name'] ?? '')),
        trim((string)($meta['assignment_title'] ?? '')),
        trim((string)($meta['student_name'] ?? '')),
    ]);
    $description = 'SIMLAB UP - ' . implode(' | ', $descParts);

    $createRes = createOrgPrivateRepo($repoSlug, $description, $targetOrg, $orgToken);
    $totalMs = (int)($createRes['duration_ms'] ?? 0);

    if (empty($createRes['success'])) {
        return [
            'success'             => false,
            'already_exists'      => !empty($createRes['already_exists']),
            'collaborator_status' => 'failed',
            'code'                => (int)($createRes['code'] ?? 0),
            'duration_ms'         => $totalMs,
            'repo_name'           => $createRes['repo_name'] ?? $repoSlug,
            'full_name'           => $createRes['full_name'] ?? "{$targetOrg}/{$repoSlug}",
            'html_url'            => $createRes['html_url'] ?? '',
            'clone_url'           => $createRes['clone_url'] ?? '',
            'message'             => (string)($createRes['message'] ?? 'Gagal membuat repositori.'),
        ];
    }

    $inviteRes = inviteOrgRepoCollaborator(
        $targetOrg,
        (string)$createRes['repo_name'],
        $username,
        'push',
        $orgToken
    );
    $totalMs += (int)($inviteRes['duration_ms'] ?? 0);

    $collabStatus = (string)($inviteRes['status'] ?? 'failed');
    $msg = (string)$createRes['message'] . ' ' . (string)$inviteRes['message'];

    return [
        'success'              => true,
        'code'                 => (int)($createRes['code'] ?? 201),
        'duration_ms'          => $totalMs,
        'repo_name'            => (string)$createRes['repo_name'],
        'full_name'            => (string)$createRes['full_name'],
        'html_url'             => (string)$createRes['html_url'],
        'clone_url'            => (string)$createRes['clone_url'],
        'collaborator_status'  => $collabStatus,
        'collaborator_message' => (string)$inviteRes['message'],
        'message'              => trim($msg),
    ];
}
