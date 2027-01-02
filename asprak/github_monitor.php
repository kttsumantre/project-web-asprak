<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';
require_once __DIR__ . '/../config/github_api.php';

$user = require_role('asprak');
$pdo = get_db();
$asprakId = (int)$user['id'];
$ghToken = (string)($_SESSION['github_access_token'] ?? '');

$orgName = GITHUB_ORG_NAME;
$orgToken = GITHUB_ORG_TOKEN;

// Deteksi kolom NIM/NPM di tabel users secara dinamis agar aman lintas skema database
$userNimCol = null;
if (DB_DRIVER === 'sqlite') {
    $uCols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
} else {
    $uCols = array_column($pdo->query('SHOW COLUMNS FROM users')->fetchAll(), 'Field');
}
foreach (['nim_nip', 'nim', 'npm'] as $candidate) {
    if (in_array($candidate, $uCols, true)) {
        $userNimCol = $candidate;
        break;
    }
}
$nimSelectExpr = $userNimCol ? "u.{$userNimCol} AS student_nim" : "'' AS student_nim";

/**
 * Helper terpusat untuk mengambil 1 baris submission lengkap + metadata penamaan repo.
 */
function fetch_github_submission_row(PDO $pdo, int $subId, string $nimSelectExpr): ?array
{
    $stmt = $pdo->prepare(
        "SELECT s.id, s.assignment_id, s.repo_full_name, s.repo_url, s.org_repo_full_name, s.org_repo_url,
                s.is_archived, s.archived_at, s.score, s.repo_last_commit_at, s.repo_submission_status,
                a.title AS assignment_title, a.deadline,
                m.meeting_no,
                cl.class_name,
                co.code AS course_code, co.name AS course_name,
                sem.name AS semester_name, sem.academic_year,
                u.name AS student_name, u.github_username, {$nimSelectExpr}
         FROM assignment_submissions s
         INNER JOIN users u ON u.id = s.praktikan_id
         INNER JOIN assignments a ON a.id = s.assignment_id
         INNER JOIN classes cl ON cl.id = a.class_id
         INNER JOIN courses co ON co.id = cl.course_id
         INNER JOIN semesters sem ON sem.id = co.semester_id
         LEFT JOIN modules m ON m.id = a.module_id
         WHERE s.id = ? LIMIT 1"
    );
    $stmt->execute([$subId]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}

/**
 * Helper terpusat untuk sinkronisasi commit & auto-fork 1 submission + mencatat ke sync_logs.
 */
function run_submission_sync(
    PDO $pdo,
    array $row,
    int $triggeredBy,
    string $actionType,
    string $orgName,
    string $orgToken,
    string $ghToken
): array {
    $subId = (int)$row['id'];
    $fullName = trim((string)($row['repo_full_name'] ?? ''));
    if ($fullName === '' || !str_contains($fullName, '/')) {
        log_sync_event($pdo, $subId, $triggeredBy, $actionType, 0, 0, 'failed', 'Format repo_full_name tidak valid.');
        return ['ok' => false, 'message' => l('Format nama repository tidak valid.', 'Invalid repository name format.')];
    }

    [$owner, $repo] = explode('/', $fullName, 2);
    $isOrgRepo = isSimlabOrgOwner($owner);
    $commitToken = ($isOrgRepo && $orgToken !== '')
        ? $orgToken
        : ($ghToken !== '' ? $ghToken : null);
    $latest = getRepoLatestCommit($owner, $repo, $commitToken);
    $totalMs = (int)($latest['duration_ms'] ?? 0);
    $httpCode = (int)($latest['code'] ?? 0);

    if (!empty($latest['error']) || empty($latest['date'])) {
        $errMsg = (string)($latest['msg'] ?? 'Unknown error');
        log_sync_event($pdo, $subId, $triggeredBy, $actionType, $httpCode, $totalMs, 'failed', 'Commit fetch failed: ' . $errMsg);
        return ['ok' => false, 'duration_ms' => $totalMs, 'message' => l('Gagal mengambil commit: ', 'Failed to fetch commit: ') . $errMsg];
    }

    $commitTs = strtotime((string)$latest['date']);
    $deadlineTs = !empty($row['deadline']) ? strtotime((string)$row['deadline']) : false;
    $status = 'no_deadline';
    if ($deadlineTs !== false && $commitTs !== false) {
        $status = ($commitTs <= $deadlineTs) ? 'on_time' : 'late';
    }
    $formattedDate = $commitTs ? date('Y-m-d H:i:s', $commitTs) : (string)$latest['date'];

    $pdo->prepare(
        'UPDATE assignment_submissions
         SET repo_last_commit_at = ?, repo_submission_status = ?
         WHERE id = ?'
    )->execute([$formattedDate, $status, $subId]);

    $msg = l('Commit terakhir berhasil disinkronisasi dari GitHub.', 'Latest commit synced from GitHub.');
    $customForkName = buildSimlabForkRepoName($row);
    $orgRepoFull = (string)($row['org_repo_full_name'] ?? '');
    $orgRepoUrl = (string)($row['org_repo_url'] ?? '');

    if ($orgToken === '') {
        $msg .= ' ' . l('Info fork: GITHUB_ORG_TOKEN kosong.', 'Fork info: GITHUB_ORG_TOKEN is empty.');
    } elseif (strtolower($owner) !== strtolower($orgName)) {
        $forkRes = forkRepoToOrg($owner, $repo, $orgName, $orgToken, $customForkName);
        $totalMs += (int)($forkRes['duration_ms'] ?? 0);
        if (!empty($forkRes['code'])) {
            $httpCode = (int)$forkRes['code'];
        }
        if (!empty($forkRes['success'])) {
            $orgRepoFull = (string)($forkRes['full_name'] ?? "{$orgName}/{$customForkName}");
            $orgRepoUrl = (string)($forkRes['html_url'] ?? "https://github.com/{$orgRepoFull}");
            $pdo->prepare('UPDATE assignment_submissions SET org_repo_full_name = ?, org_repo_url = ? WHERE id = ?')
                ->execute([$orgRepoFull, $orgRepoUrl, $subId]);
            $msg .= ' ' . l("Diarsipkan ke {$orgRepoFull}.", "Archived to {$orgRepoFull}.");
        } else {
            $msg .= ' ' . l('Info fork: ', 'Fork info: ') . (string)($forkRes['message'] ?? 'Gagal');
        }
    }

    log_sync_event($pdo, $subId, $triggeredBy, $actionType, $httpCode, $totalMs, 'success', "{$fullName} ({$status}) - {$msg}");

    return [
        'ok'                 => true,
        'submission_id'      => $subId,
        'last_commit_at'     => $formattedDate,
        'submission_status'  => $status,
        'status_badge_html'  => repo_status_badge($status),
        'org_repo_full_name' => $orgRepoFull,
        'org_repo_url'       => $orgRepoUrl,
        'duration_ms'        => $totalMs,
        'message'            => $msg,
    ];
}

// ==================== EXPORT CSV (UTF-8 BOM untuk Microsoft Excel) ====================
if (($_GET['export'] ?? '') === 'csv') {
    $csvRows = $pdo->query(
        "SELECT {$nimSelectExpr}, u.name AS student_name, cl.class_name,
                co.code AS course_code, co.name AS course_name,
                a.title AS assignment_title,
                s.repo_url, s.org_repo_url, s.repo_last_commit_at,
                s.repo_submission_status, s.score
         FROM assignment_submissions s
         INNER JOIN users u ON u.id = s.praktikan_id
         INNER JOIN assignments a ON a.id = s.assignment_id
         INNER JOIN classes cl ON cl.id = a.class_id
         INNER JOIN courses co ON co.id = cl.course_id
         WHERE s.repo_url IS NOT NULL AND s.repo_url != ''
         ORDER BY co.code ASC, cl.class_name ASC, a.id ASC, u.name ASC"
    )->fetchAll();

    $filename = 'rekap_github_simlab_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    if ($out !== false) {
        // UTF-8 BOM agar Excel langsung membaca karakter & kolom dengan rapi
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'NIM/NPM',
            'Nama Mahasiswa',
            'Kelas',
            'Mata Kuliah',
            'Judul Tugas',
            'Link Repo Asli',
            'Link Repo Arsip Org',
            'Waktu Commit Terakhir',
            'Status Ketepatan',
            'Nilai',
        ]);
        foreach ($csvRows as $r) {
            $statusLabel = match ((string)($r['repo_submission_status'] ?? '')) {
                'on_time'     => 'On Time',
                'late'        => 'Late',
                'no_deadline' => 'No Deadline',
                default       => '-',
            };
            fputcsv($out, [
                (string)($r['student_nim'] ?? ''),
                (string)($r['student_name'] ?? ''),
                (string)($r['class_name'] ?? ''),
                trim((string)($r['course_code'] ?? '') . ' - ' . (string)($r['course_name'] ?? '')),
                (string)($r['assignment_title'] ?? ''),
                (string)($r['repo_url'] ?? ''),
                (string)($r['org_repo_url'] ?? ''),
                (string)($r['repo_last_commit_at'] ?? ''),
                $statusLabel,
                $r['score'] !== null ? number_format((float)$r['score'], 2) : '',
            ]);
        }
        fclose($out);
    }
    exit;
}

// ==================== POST HANDLERS (SINGLE, BATCH AJAX, ARCHIVE, SIMILARITY) ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    // 1. Sinkronisasi 1 Repo (Form biasa)
    if ($action === 'sync_commit') {
        $subId = (int)($_POST['submission_id'] ?? 0);
        $row = fetch_github_submission_row($pdo, $subId, $nimSelectExpr);
        if ($row) {
            $res = run_submission_sync($pdo, $row, $asprakId, 'single_sync', $orgName, $orgToken, $ghToken);
            set_flash($res['ok'] ? 'success' : 'error', $res['message']);
        }
        redirect('asprak/github_monitor.php');
    }

    // 2. Sinkronisasi 1 Repo via AJAX (untuk Batch Sync berurutan)
    if ($action === 'sync_single_ajax') {
        header('Content-Type: application/json; charset=UTF-8');
        $subId = (int)($_POST['submission_id'] ?? 0);
        $row = fetch_github_submission_row($pdo, $subId, $nimSelectExpr);
        if (!$row) {
            echo json_encode(['ok' => false, 'message' => 'Submission tidak ditemukan.']);
            exit;
        }
        echo json_encode(run_submission_sync($pdo, $row, $asprakId, 'batch_sync', $orgName, $orgToken, $ghToken));
        exit;
    }

    // 3. Arsip Permanen (Read-Only Freeze) Repo Fork di Organisasi
    if ($action === 'archive_repo') {
        $subId = (int)($_POST['submission_id'] ?? 0);
        $row = fetch_github_submission_row($pdo, $subId, $nimSelectExpr);
        if (!$row) {
            set_flash('error', l('Submission tidak ditemukan.', 'Submission not found.'));
            redirect('asprak/github_monitor.php');
        }
        if ($orgToken === '') {
            log_sync_event($pdo, $subId, $asprakId, 'archive', 0, 0, 'failed', 'GITHUB_ORG_TOKEN kosong');
            set_flash('error', l('GITHUB_ORG_TOKEN belum diset di file .env.', 'GITHUB_ORG_TOKEN is missing in .env.'));
            redirect('asprak/github_monitor.php');
        }

        $totalMs = 0;
        $targetOrg = $orgName;
        $targetRepo = '';
        $orgRepoFull = trim((string)($row['org_repo_full_name'] ?? ''));

        if ($orgRepoFull !== '' && str_contains($orgRepoFull, '/')) {
            [$targetOrg, $targetRepo] = explode('/', $orgRepoFull, 2);
        } elseif (!empty($row['repo_full_name']) && str_contains((string)$row['repo_full_name'], '/')) {
            [$owner, $repo] = explode('/', (string)$row['repo_full_name'], 2);
            if (strtolower($owner) === strtolower($orgName)) {
                $targetRepo = $repo;
            } else {
                // Pastikan sudah di-fork ke organisasi terlebih dahulu sebelum diarsipkan
                $customName = buildSimlabForkRepoName($row);
                $forkRes = forkRepoToOrg($owner, $repo, $orgName, $orgToken, $customName);
                $totalMs += (int)($forkRes['duration_ms'] ?? 0);
                if (!empty($forkRes['success'])) {
                    $targetRepo = (string)($forkRes['repo_name'] ?? $customName);
                    $orgRepoFull = (string)($forkRes['full_name'] ?? "{$orgName}/{$targetRepo}");
                    $pdo->prepare('UPDATE assignment_submissions SET org_repo_full_name = ?, org_repo_url = ? WHERE id = ?')
                        ->execute([$orgRepoFull, (string)($forkRes['html_url'] ?? "https://github.com/{$orgRepoFull}"), $subId]);
                } else {
                    $targetRepo = $customName;
                }
            }
        }

        if ($targetRepo === '') {
            log_sync_event($pdo, $subId, $asprakId, 'archive', 0, $totalMs, 'failed', 'Nama repo arsip tidak dapat ditentukan.');
            set_flash('error', l('Gagal menentukan nama repository di organisasi.', 'Unable to determine organization repository name.'));
            redirect('asprak/github_monitor.php');
        }

        $archRes = archiveOrgRepo($targetOrg, $targetRepo, $orgToken);
        $totalMs += (int)($archRes['duration_ms'] ?? 0);
        if (!empty($archRes['success'])) {
            $pdo->prepare(
                'UPDATE assignment_submissions
                 SET org_repo_full_name = ?, org_repo_url = ?, is_archived = 1, archived_at = datetime("now", "localtime")
                 WHERE id = ?'
            )->execute([
                (string)$archRes['full_name'],
                (string)$archRes['html_url'],
                $subId,
            ]);
            log_sync_event($pdo, $subId, $asprakId, 'archive', (int)($archRes['code'] ?? 200), $totalMs, 'success', (string)$archRes['message']);
            set_flash('success', (string)$archRes['message']);
        } else {
            log_sync_event($pdo, $subId, $asprakId, 'archive', (int)($archRes['code'] ?? 0), $totalMs, 'failed', (string)$archRes['message']);
            set_flash('error', (string)$archRes['message']);
        }
        redirect('asprak/github_monitor.php');
    }

    // 4. Deteksi Kemiripan Kode Dasar antar 2 repo mahasiswa pada tugas yang sama (AJAX JSON)
    if ($action === 'check_similarity') {
        header('Content-Type: application/json; charset=UTF-8');
        $subAId = (int)($_POST['sub_a_id'] ?? 0);
        $subBId = (int)($_POST['sub_b_id'] ?? 0);
        if ($subAId <= 0 || $subBId <= 0 || $subAId === $subBId) {
            echo json_encode(['ok' => false, 'message' => l('Pilih dua repositori mahasiswa yang berbeda.', 'Select two different student repositories.')]);
            exit;
        }
        $rowA = fetch_github_submission_row($pdo, $subAId, $nimSelectExpr);
        $rowB = fetch_github_submission_row($pdo, $subBId, $nimSelectExpr);
        if (!$rowA || !$rowB) {
            echo json_encode(['ok' => false, 'message' => l('Salah satu submission tidak ditemukan.', 'One of the submissions was not found.')]);
            exit;
        }
        if (empty($rowA['repo_full_name']) || !str_contains((string)$rowA['repo_full_name'], '/') || empty($rowB['repo_full_name']) || !str_contains((string)$rowB['repo_full_name'], '/')) {
            echo json_encode(['ok' => false, 'message' => l('Kedua submission harus memiliki repository GitHub yang valid.', 'Both submissions must have valid GitHub repositories.')]);
            exit;
        }

        $apiTok = $orgToken !== '' ? $orgToken : ($ghToken !== '' ? $ghToken : null);
        [$ownerA, $repoA] = explode('/', (string)$rowA['repo_full_name'], 2);
        [$ownerB, $repoB] = explode('/', (string)$rowB['repo_full_name'], 2);

        $snapA = getRepoSimilaritySnapshot($ownerA, $repoA, $apiTok);
        if (!empty($snapA['error'])) {
            echo json_encode(['ok' => false, 'message' => "Repo A ({$rowA['repo_full_name']}): " . $snapA['message']]);
            exit;
        }
        $snapB = getRepoSimilaritySnapshot($ownerB, $repoB, $apiTok);
        if (!empty($snapB['error'])) {
            echo json_encode(['ok' => false, 'message' => "Repo B ({$rowB['repo_full_name']}): " . $snapB['message']]);
            exit;
        }

        $sim = computeCodeSimilarity($snapA, $snapB);
        echo json_encode([
            'ok'          => true,
            'repo_a'      => $rowA['student_name'] . ' (' . $rowA['repo_full_name'] . ')',
            'repo_b'      => $rowB['student_name'] . ' (' . $rowB['repo_full_name'] . ')',
            'sampled_a'   => $snapA['sampled'],
            'sampled_b'   => $snapB['sampled'],
            'duration_ms' => $snapA['duration_ms'] + $snapB['duration_ms'],
            'similarity'  => $sim,
        ]);
        exit;
    }

    // 5. Matriks Kemiripan Kode Massal (Heatmap Similarity Matrix per Tugas/Pertemuan)
    if ($action === 'check_similarity_matrix') {
        header('Content-Type: application/json; charset=UTF-8');
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        if ($assignmentId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Pilih tugas terlebih dahulu.']);
            exit;
        }

        $st = $pdo->prepare(
            "SELECT s.id, s.repo_full_name, s.repo_url, u.name AS student_name
             FROM assignment_submissions s
             INNER JOIN users u ON u.id = s.praktikan_id
             WHERE s.assignment_id = ? AND s.repo_full_name IS NOT NULL AND s.repo_full_name != ''
             ORDER BY u.name ASC"
        );
        $st->execute([$assignmentId]);
        $items = $st->fetchAll();

        if (count($items) < 2) {
            echo json_encode(['ok' => false, 'message' => 'Minimal dibutuhkan 2 repository mahasiswa pada tugas ini untuk membuat matriks kemiripan.']);
            exit;
        }

        // Batasi maksimal 10 repo per analisis agar cepat & aman dari rate limit GitHub
        $items = array_slice($items, 0, 10);
        $apiTok = $orgToken !== '' ? $orgToken : ($ghToken !== '' ? $ghToken : null);
        $snaps = [];
        $totalMs = 0;

        foreach ($items as $it) {
            $fn = (string)$it['repo_full_name'];
            if (!str_contains($fn, '/')) {
                $snaps[] = ['error' => true, 'message' => 'Format repo tidak valid', 'files' => [], 'sampled' => [], 'text' => ''];
                continue;
            }
            [$ow, $rp] = explode('/', $fn, 2);
            $snap = getRepoSimilaritySnapshot($ow, $rp, $apiTok);
            $totalMs += (int)($snap['duration_ms'] ?? 0);
            $snaps[] = $snap;
        }

        $n = count($items);
        $matrix = [];
        for ($i = 0; $i < $n; $i++) {
            $rowCells = [];
            for ($j = 0; $j < $n; $j++) {
                if ($i === $j) {
                    $rowCells[] = ['self' => true, 'overall_pct' => 100.0, 'level' => 'self'];
                } elseif (!empty($snaps[$i]['error']) || !empty($snaps[$j]['error'])) {
                    $rowCells[] = ['self' => false, 'error' => true, 'overall_pct' => null, 'level' => 'low'];
                } else {
                    $sim = computeCodeSimilarity($snaps[$i], $snaps[$j]);
                    $level = $sim['overall_pct'] >= 75 ? 'high' : ($sim['overall_pct'] >= 45 ? 'medium' : 'low');
                    $rowCells[] = [
                        'self'          => false,
                        'overall_pct'   => $sim['overall_pct'],
                        'cosine_pct'    => $sim['cosine_pct'],
                        'similar_pct'   => $sim['similar_pct'],
                        'structure_pct' => $sim['structure_pct'],
                        'shared_files'  => $sim['shared_files'],
                        'level'         => $level,
                        'name_a'        => (string)$items[$i]['student_name'],
                        'repo_a'        => (string)$items[$i]['repo_full_name'],
                        'name_b'        => (string)$items[$j]['student_name'],
                        'repo_b'        => (string)$items[$j]['repo_full_name'],
                    ];
                }
            }
            $matrix[] = $rowCells;
        }

        echo json_encode([
            'ok'          => true,
            'duration_ms' => $totalMs,
            'students'    => array_map(static fn(array $x): array => [
                'id'   => (int)$x['id'],
                'name' => (string)$x['student_name'],
                'repo' => (string)$x['repo_full_name'],
            ], $items),
            'matrix'      => $matrix,
        ]);
        exit;
    }
}

// Ambil semua pengumpulan tugas yang menggunakan repo GitHub
$submissions = $pdo->query(
    "SELECT s.id, s.assignment_id, s.repo_url, s.repo_full_name, s.repo_last_commit_at, s.repo_commit_count,
            s.repo_submission_status, s.org_repo_full_name, s.org_repo_url, s.is_archived, s.archived_at,
            s.submitted_at, s.score, s.status,
            u.name AS student_name, u.github_username, {$nimSelectExpr},
            a.title AS assignment_title, a.deadline,
            m.meeting_no,
            cl.class_name, co.code AS course_code, co.name AS course_name, co.singkatan_repo AS course_singkatan_repo,
            sem.name AS semester_name, sem.academic_year, sem.term
     FROM assignment_submissions s
     INNER JOIN users u ON u.id = s.praktikan_id
     INNER JOIN assignments a ON a.id = s.assignment_id
     INNER JOIN classes cl ON cl.id = a.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     INNER JOIN semesters sem ON sem.id = co.semester_id
     LEFT JOIN modules m ON m.id = a.module_id
     WHERE s.repo_url IS NOT NULL AND s.repo_url != ''
     ORDER BY s.submitted_at DESC"
)->fetchAll();

// Statistik Performa Sinkronisasi dari tabel sync_logs (Evaluasi Penelitian / Metopen)
$logStats = $pdo->query(
    "SELECT
        COUNT(*) AS total_logs,
        COALESCE(SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END), 0) AS total_success,
        COALESCE(SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END), 0) AS total_failed,
        COALESCE(ROUND(AVG(duration_ms)), 0) AS avg_ms
     FROM sync_logs"
)->fetch() ?: ['total_logs' => 0, 'total_success' => 0, 'total_failed' => 0, 'avg_ms' => 0];

// Data Chart.js: Rata-rata latensi (ms) berdasarkan action_type (dibatasi 200 log terbaru agar cepat)
$latencyRows = $pdo->query(
    "SELECT action_type, ROUND(AVG(duration_ms), 1) AS avg_ms, COUNT(*) AS cnt
     FROM (SELECT action_type, duration_ms FROM sync_logs ORDER BY id DESC LIMIT 200) recent
     GROUP BY action_type"
)->fetchAll();
$latencyMap = ['webhook' => 0.0, 'batch_sync' => 0.0, 'single_sync' => 0.0];
foreach ($latencyRows as $lr) {
    $at = (string)($lr['action_type'] ?? '');
    if (array_key_exists($at, $latencyMap)) {
        $latencyMap[$at] = (float)$lr['avg_ms'];
    }
}
$hasLatencyData = count($latencyRows) > 0;

// Daftar tugas yang memiliki minimal 1 repo GitHub untuk pilihan Heatmap Similarity Matrix
$assignmentOptions = $pdo->query(
    "SELECT a.id, a.title, co.code AS course_code, cl.class_name, COUNT(s.id) AS repo_count
     FROM assignments a
     INNER JOIN classes cl ON cl.id = a.class_id
     INNER JOIN courses co ON co.id = cl.course_id
     LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.repo_full_name IS NOT NULL AND s.repo_full_name != ''
     GROUP BY a.id
     ORDER BY repo_count DESC, a.id DESC"
)->fetchAll();

$recentLogs = $pdo->query(
    "SELECT l.*, u.name AS actor_name
     FROM sync_logs l
     LEFT JOIN users u ON u.id = l.triggered_by
     ORDER BY l.id DESC LIMIT 6"
)->fetchAll();

// Data untuk modal Similarity Check
$similarityChoices = [];
foreach ($submissions as $s) {
    $similarityChoices[] = [
        'id'               => (int)$s['id'],
        'assignment_id'    => (int)$s['assignment_id'],
        'assignment_label' => $s['course_code'] . ' — ' . $s['assignment_title'],
        'label'            => $s['student_name'] . ' (' . ($s['repo_full_name'] ?: $s['repo_url']) . ')',
    ];
}

// Ambil daftar semua repo di dalam GitHub Organization
$apiTokenForOrg = $orgToken !== '' ? $orgToken : ($ghToken !== '' ? $ghToken : null);
$orgReposRes = ($orgName !== '') ? getOrgRepos($orgName, $apiTokenForOrg) : ['error' => true, 'data' => []];
$orgRepos = empty($orgReposRes['error']) && is_array($orgReposRes['data']) ? $orgReposRes['data'] : [];

$orgVisMap = [];
foreach ($orgRepos as $r) {
    $fn = strtolower((string)($r['full_name'] ?? ''));
    if ($fn !== '') {
        $orgVisMap[$fn] = !empty($r['private']) ? 'private' : 'public';
    }
}

$semFilterOptions = [];
foreach ($submissions as $s) {
    $sLabel = trim((string)($s['semester_name'] ?? ''));
    if ($sLabel === '') {
        $sLabel = trim((string)($s['academic_year'] ?? ''));
    }
    if ($sLabel !== '') {
        $semFilterOptions[strtolower($sLabel)] = $sLabel;
    }
}
ksort($semFilterOptions);

$csrfToken = csrf_token();

render_header(
    l('Monitor GitHub', 'GitHub Monitor'),
    $user,
    'asprak/github_monitor.php',
    l('Pantau semua repositori tugas mahasiswa & organisasi', 'Monitor student repositories & organization') . ' ' . $orgName
);
?>

<div class="mb-3 flex items-center justify-between flex-wrap gap-2">
    <a href="<?= e(app_url('asprak/dashboard.php')) ?>" class="btn btn-outline btn-sm">&larr; <?= e(l('Kembali ke Dashboard', 'Back to Dashboard')) ?></a>
    <div class="flex gap-2 flex-wrap">
        <button type="button" class="btn btn-outline btn-sm" onclick="openSimilarityModal()">
            <?= e(l('Cek Kemiripan 2 Repo', 'Compare 2 Repos')) ?>
        </button>
        <button type="button" class="btn btn-outline btn-sm" onclick="openMatrixModal()">
            <?= e(l('Cek Kemiripan Satu Kelas', 'Class Heatmap Matrix')) ?>
        </button>
        <a href="https://github.com/<?= e($orgName) ?>" target="_blank" rel="noopener" class="btn btn-primary btn-sm">
            <?= render_svg_icon('github') ?> <?= e(l('Buka Organisasi', 'Open Organization')) ?>: <?= e($orgName) ?>
        </a>
    </div>
</div>

<!-- RINGKASAN STATISTIK PERFORMA SINKRONISASI (sync_logs / Metopen) -->
<div class="sync-stats-grid">
    <div class="sync-stat-tile">
        <div class="sst-label"><?= e(l('Total Aktivitas Sync', 'Total Sync Events')) ?></div>
        <div class="sst-val"><?= (int)$logStats['total_logs'] ?></div>
    </div>
    <div class="sync-stat-tile ok">
        <div class="sst-label"><?= e(l('Sinkronisasi Sukses', 'Successful Syncs')) ?></div>
        <div class="sst-val"><?= (int)$logStats['total_success'] ?></div>
    </div>
    <div class="sync-stat-tile fail">
        <div class="sst-label"><?= e(l('Sinkronisasi Gagal', 'Failed Syncs')) ?></div>
        <div class="sst-val"><?= (int)$logStats['total_failed'] ?></div>
    </div>
    <div class="sync-stat-tile">
        <div class="sst-label"><?= e(l('Rata-rata Respons API', 'Avg. API Latency')) ?></div>
        <div class="sst-val"><?= (int)$logStats['avg_ms'] ?> <span class="text-xs text-muted">ms</span></div>
    </div>
</div>

<!-- GRAFIK LATENSI API (Chart.js) -->
<div class="card mb-4">
    <div class="card-header">
        <div>
            <h3><?= e(l('Rata-rata Latensi API per Aksi (ms)', 'Avg. API Latency by Action (ms)')) ?></h3>
            <p><?= e(l('Evaluasi performa sinkronisasi dari 200 log terbaru (sync_logs).', 'Sync latency from latest 200 sync_logs entries.')) ?></p>
        </div>
        <span class="badge badge-neutral">sync_logs</span>
    </div>
    <div class="card-body">
        <?php if (!$hasLatencyData): ?>
            <div class="empty-state" style="padding:40px 16px;">
                <?= e(l('Belum ada data latensi. Jalankan Sinkronisasi atau Webhook terlebih dahulu.', 'No latency logs yet. Run Sync or Webhook first.')) ?>
            </div>
        <?php else: ?>
            <div class="chart-canvas-wrap" style="max-height:260px;">
                <canvas id="latencyBarChart"></canvas>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- TABEL 1: REKAP PENGUMPULAN REPO MAHASISWA -->
<div class="card mb-4">
    <div class="card-header">
        <div>
            <h3><?= e(l('Rekap Tugas GitHub Mahasiswa', 'Student GitHub Submissions')) ?></h3>
            <p><?= e(l('Sinkronisasi commit, auto-fork, arsip permanen, dan export CSV.', 'Sync commits, auto-fork, archive, and export CSV.')) ?></p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <span class="badge badge-info" id="subRepoCountBadge"><?= count($submissions) ?> Repo</span>
            <a href="<?= e(app_url('asprak/github_monitor.php?export=csv')) ?>" class="btn btn-outline btn-sm">
                &#8681; <?= e(l('Export CSV', 'Export CSV')) ?>
            </a>
            <?php if (!empty($submissions)): ?>
                <button
                    type="button"
                    id="batchSyncBtn"
                    class="btn btn-accent btn-sm"
                    onclick="confirmBatchSync()"
                >
                    &#8635; <?= e(l('Sinkronisasi Semua', 'Sync All')) ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Progress Bar Batch Sync -->
    <div id="batchSyncProgress" class="batch-progress-box" style="display:none;">
        <div class="flex items-center justify-between gap-2 text-sm">
            <strong id="batchProgressLabel" style="color:var(--brand-navy);">Menyiapkan sinkronisasi...</strong>
            <span class="mono text-xs" id="batchProgressCounter">0 / 0</span>
        </div>
        <div class="batch-progress-track">
            <div class="batch-progress-fill" id="batchProgressFill"></div>
        </div>
        <div class="text-xs text-muted" id="batchProgressDetail"></div>
    </div>

    <!-- GitHub-Style Live Search & Visibility Filter -->
    <div class="gh-filter-bar">
        <div class="gh-search-wrap">
            <span class="gh-search-icon" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            </span>
            <input
                type="text"
                id="subSearchInput"
                class="gh-search-input"
                placeholder="<?= e(l('Find a repository... (nama repo, mahasiswa, username, kode MK, kelas)', 'Find a repository... (repo, student, username, course code, class)')) ?>"
                autocomplete="off"
                aria-label="<?= e(l('Cari tugas GitHub mahasiswa', 'Search student GitHub submissions')) ?>"
            >
            <button type="button" class="gh-search-clear" id="subSearchClear" aria-label="<?= e(t('cancel')) ?>" style="display:none;">&times;</button>
        </div>
        <select id="subVisibilityFilter" class="gh-vis-select" aria-label="<?= e(l('Filter visibilitas', 'Filter visibility')) ?>">
            <option value="all"><?= e(l('Visibilitas: Semua', 'Visibility: All')) ?></option>
            <option value="public">Public</option>
            <option value="private">Private</option>
        </select>
        <select id="subSemesterFilter" class="gh-vis-select" aria-label="<?= e(l('Filter tahun ajaran / semester', 'Filter academic term')) ?>">
            <option value="all"><?= e(l('Semester: Semua', 'Term: All')) ?></option>
            <?php foreach ($semFilterOptions as $semKey => $semLabel): ?>
                <option value="<?= e($semKey) ?>"><?= e($semLabel) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="table-responsive table-scroll-box">
        <table id="subRepoTable">
            <thead>
                <tr>
                    <th><?= e(l('Mahasiswa', 'Student')) ?></th>
                    <th><?= e(l('Tugas / Kelas', 'Assignment / Class')) ?></th>
                    <th><?= e(l('Repositori GitHub', 'GitHub Repo')) ?></th>
                    <th><?= e(l('Commit Terakhir', 'Last Commit')) ?></th>
                    <th><?= e(l('Status', 'Status')) ?></th>
                    <th><?= e(l('Aksi', 'Action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($submissions)): ?>
                    <tr class="gh-static-empty"><td colspan="6" class="empty-state"><?= e(l('Belum ada pengumpulan tugas berbasis GitHub.', 'No GitHub-based submissions yet.')) ?></td></tr>
                <?php else: ?>
                    <?php foreach ($submissions as $s): ?>
                        <?php
                            $fullLower = strtolower((string)($s['repo_full_name'] ?? ''));
                            $vis = $orgVisMap[$fullLower] ?? 'public';
                            $previewForkName = buildSimlabForkRepoName($s);
                            $searchBlob = strtolower(implode(' ', array_filter([
                                (string)($s['repo_full_name'] ?? ''),
                                (string)($s['repo_url'] ?? ''),
                                (string)($s['student_name'] ?? ''),
                                (string)($s['student_nim'] ?? ''),
                                (string)($s['github_username'] ?? ''),
                                (string)($s['course_code'] ?? ''),
                                (string)($s['course_name'] ?? ''),
                                (string)($s['class_name'] ?? ''),
                                (string)($s['assignment_title'] ?? ''),
                                $previewForkName,
                            ])));
                            $semKeyRow = strtolower(trim((string)(($s['semester_name'] ?? '') !== '' ? $s['semester_name'] : ($s['academic_year'] ?? ''))));
                        ?>
                        <tr data-repo-row="sub" data-sub-id="<?= (int)$s['id'] ?>" data-repo-name="<?= e($s['repo_full_name'] ?: $s['repo_url']) ?>" data-visibility="<?= e($vis) ?>" data-semester="<?= e($semKeyRow) ?>" data-search="<?= e($searchBlob) ?>">
                            <td>
                                <div class="font-bold"><?= e($s['student_name']) ?></div>
                                <div class="text-xs text-muted">
                                    <?= !empty($s['student_nim']) ? e($s['student_nim']) . ' &bull; ' : '' ?>@<?= e($s['github_username'] ?: '-') ?>
                                </div>
                            </td>
                            <td>
                                <div class="font-bold text-sm"><?= e($s['assignment_title']) ?></div>
                                <div class="text-xs text-muted"><?= e($s['course_code']) ?> &bull; <?= e($s['class_name']) ?></div>
                                <div class="text-xs text-muted mono">DL: <?= e($s['deadline'] ?: '-') ?></div>
                            </td>
                            <td>
                                <a href="<?= e($s['repo_url']) ?>" target="_blank" rel="noopener" class="github-badge-link">
                                    <?= render_svg_icon('github') ?>
                                    <span><?= e($s['repo_full_name'] ?: $s['repo_url']) ?></span>
                                </a>
                                <div class="text-xs text-muted mono mt-1" title="<?= e(l('Target nama arsip fork otomatis', 'Target auto-fork archive name')) ?>">
                                    <?php if (!empty($s['org_repo_url'])): ?>
                                        <a href="<?= e($s['org_repo_url']) ?>" target="_blank" rel="noopener" style="color:var(--accent);">&rarr; <?= e($s['org_repo_full_name'] ?: $previewForkName) ?></a>
                                    <?php else: ?>
                                        &rarr; <?= e($previewForkName) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="mono text-xs" data-cell-commit><?= e($s['repo_last_commit_at'] ?: '-') ?></td>
                            <td data-cell-status>
                                <?= repo_status_badge($s['repo_submission_status'] ?? null) ?>
                                <?php if ((int)($s['is_archived'] ?? 0) === 1): ?>
                                    <div class="mt-1"><span class="badge badge-neutral"><?= render_svg_icon('lock') ?> <?= e(l('Diarsipkan', 'Archived')) ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="flex gap-2 flex-wrap">
                                    <form method="POST" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="sync_commit">
                                        <input type="hidden" name="submission_id" value="<?= (int)$s['id'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">
                                            &#8635; <?= e(l('Sinkronisasi', 'Sync')) ?>
                                        </button>
                                    </form>
                                    <?php if ((int)($s['is_archived'] ?? 0) !== 1): ?>
                                        <form method="POST" style="display:inline;"
                                              data-confirm="<?= e(l('Arsipkan permanen repo fork untuk ' . $s['student_name'] . ' di organisasi ' . $orgName . '? Setelah diarsipkan, repo menjadi read-only sebagai bukti otentik penilaian.', 'Permanently archive the forked repo for ' . $s['student_name'] . ' in ' . $orgName . '? It will become read-only as permanent grading evidence.')) ?>"
                                              data-confirm-title="<?= e(l('Arsipkan Permanen Repo?', 'Freeze & Archive Repo?')) ?>"
                                              data-confirm-ok="<?= e(l('Ya, Arsipkan', 'Yes, Archive')) ?>"
                                              data-confirm-tone="danger">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="archive_repo">
                                            <input type="hidden" name="submission_id" value="<?= (int)$s['id'] ?>">
                                            <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger);border-color:var(--danger-border);">
                                                <?= render_svg_icon('lock') ?> <?= e(l('Arsipkan', 'Archive')) ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="subEmptyFilterRow" style="display:none;">
                        <td colspan="6" class="empty-state"><?= e(l('Tidak ada repositori tugas yang cocok dengan pencarian Anda.', 'No student repositories match your search.')) ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- TABEL 2: SEMUA REPOSITORI DI DALAM ORGANIZATION -->
<div class="card mb-4">
    <div class="card-header">
        <div>
            <h3><?= e(l('Semua Repositori di Organisasi', 'All Repositories in Organization')) ?>: <code><?= e($orgName) ?></code></h3>
            <p><?= e(l('Ditarik otomatis dari GitHub Organization lab.', 'Automatically fetched from the lab GitHub Organization.')) ?></p>
        </div>
        <span class="badge badge-neutral" id="orgRepoCountBadge"><?= count($orgRepos) ?> Repo</span>
    </div>

    <div class="gh-filter-bar">
        <div class="gh-search-wrap">
            <span class="gh-search-icon" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            </span>
            <input
                type="text"
                id="orgSearchInput"
                class="gh-search-input"
                placeholder="<?= e(l('Find a repository... (nama repo atau bahasa pemrograman)', 'Find a repository... (repository name or language)')) ?>"
                autocomplete="off"
                aria-label="<?= e(l('Cari repositori organisasi', 'Search organization repositories')) ?>"
            >
            <button type="button" class="gh-search-clear" id="orgSearchClear" aria-label="<?= e(t('cancel')) ?>" style="display:none;">&times;</button>
        </div>
        <select id="orgVisibilityFilter" class="gh-vis-select" aria-label="<?= e(l('Filter visibilitas', 'Filter visibility')) ?>">
            <option value="all"><?= e(l('Visibilitas: Semua', 'Visibility: All')) ?></option>
            <option value="public">Public</option>
            <option value="private">Private</option>
        </select>
    </div>

    <div class="table-responsive table-scroll-box">
        <table id="orgRepoTable">
            <thead>
                <tr>
                    <th><?= e(l('Nama Repositori', 'Repository Name')) ?></th>
                    <th><?= e(l('Visibilitas', 'Visibility')) ?></th>
                    <th><?= e(l('Bahasa', 'Language')) ?></th>
                    <th><?= e(l('Terakhir Diperbarui', 'Last Updated')) ?></th>
                    <th><?= e(l('Link', 'Link')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orgRepos)): ?>
                    <tr class="gh-static-empty">
                        <td colspan="5" class="empty-state">
                            <?= e(l('Belum ada repositori publik di organisasi ini (atau login dengan GitHub untuk melihat repo privat).', 'No public repositories found in this organization yet (or sign in with GitHub to view private repos).')) ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orgRepos as $r): ?>
                        <?php
                            $isPrivate = !empty($r['private']);
                            $isArch = !empty($r['archived']);
                            $vis = $isPrivate ? 'private' : 'public';
                            $rFull = (string)($r['full_name'] ?? '');
                            $rName = (string)($r['name'] ?? '');
                            $rLang = (string)($r['language'] ?? '');
                            $rSearch = strtolower(trim($rFull . ' ' . $rName . ' ' . $rLang . ' ' . $vis));
                        ?>
                        <tr data-repo-row="org" data-visibility="<?= e($vis) ?>" data-search="<?= e($rSearch) ?>">
                            <td class="font-bold">
                                <?= e($rFull !== '' ? $rFull : '-') ?>
                                <?php if ($isArch): ?>
                                    <span class="badge badge-neutral" style="margin-left:6px;"><?= e(l('Archived', 'Archived')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $isPrivate ? 'badge-warning' : 'badge-success' ?>">
                                    <?= $isPrivate ? 'Private' : 'Public' ?>
                                </span>
                            </td>
                            <td><?= e($rLang !== '' ? $rLang : '-') ?></td>
                            <td class="mono text-xs"><?= e(!empty($r['updated_at']) ? date('Y-m-d H:i', strtotime((string)$r['updated_at'])) : '-') ?></td>
                            <td>
                                <a href="<?= e($r['html_url'] ?? '#') ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">
                                    <?= e(l('Buka', 'Open')) ?> &rarr;
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="orgEmptyFilterRow" style="display:none;">
                        <td colspan="5" class="empty-state"><?= e(l('Tidak ada repositori organisasi yang cocok dengan pencarian Anda.', 'No organization repositories match your search.')) ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- TABEL 3: LOG PERFORMA SINKRONISASI TERBARU (sync_logs) -->
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Log Performa Sinkronisasi Terbaru', 'Recent Sync Performance Logs')) ?></h3>
            <p><?= e(l('Riwayat latensi API, webhook, dan arsip repo.', 'Recent API latency, webhook, and archive logs.')) ?></p>
        </div>
        <span class="badge badge-neutral">sync_logs</span>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(l('Waktu', 'Time')) ?></th>
                    <th><?= e(l('Jenis Aksi', 'Action')) ?></th>
                    <th>HTTP</th>
                    <th><?= e(l('Durasi', 'Latency')) ?></th>
                    <th><?= e(l('Status', 'Status')) ?></th>
                    <th><?= e(l('Catatan', 'Message')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$recentLogs): ?>
                    <tr><td colspan="6" class="empty-state"><?= e(l('Belum ada riwayat sinkronisasi tercatat.', 'No sync logs recorded yet.')) ?></td></tr>
                <?php else: ?>
                    <?php foreach ($recentLogs as $lg): ?>
                        <tr>
                            <td class="mono text-xs"><?= e($lg['created_at']) ?></td>
                            <td><span class="badge badge-info"><?= e($lg['action_type']) ?></span></td>
                            <td class="mono text-xs"><?= $lg['http_status'] !== null ? (int)$lg['http_status'] : '-' ?></td>
                            <td class="mono text-xs"><?= (int)$lg['duration_ms'] ?> ms</td>
                            <td>
                                <span class="badge <?= $lg['status'] === 'success' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= e($lg['status']) ?>
                                </span>
                            </td>
                            <td class="text-xs text-muted"><?= e($lg['message']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL DETEKSI KEMIRIPAN KODE (CODE SIMILARITY CHECK) -->
<div class="modal-backdrop no-print" id="similarityModal" role="dialog" aria-modal="true" onclick="if(event.target===this) closeSimilarityModal()">
    <div class="modal-panel sim-modal-panel">
        <div class="modal-header">
            <strong style="font-size:15px;color:var(--brand-navy);"><?= e(l('Deteksi Kemiripan Kode Dasar', 'Basic Code Similarity Check')) ?></strong>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeSimilarityModal()"><?= e(t('close')) ?></button>
        </div>
        <div class="card-body" style="text-align:left;">
            <p class="text-xs text-muted mb-3">
                <?= e(l('Bandingkan struktur file, README, dan sampel file kode utama antar dua repo mahasiswa pada tugas yang sama sebagai indikator awal koreksi Asprak.', 'Compare file structure, README, and primary code samples between two student repositories as an initial review indicator.')) ?>
            </p>
            <div class="form-group">
                <label for="simRepoA"><?= e(l('Repository Mahasiswa A', 'Student Repository A')) ?></label>
                <select id="simRepoA">
                    <option value="">-- <?= e(l('Pilih repo A...', 'Select repo A...')) ?> --</option>
                    <?php foreach ($similarityChoices as $ch): ?>
                        <option value="<?= (int)$ch['id'] ?>">[<?= e($ch['assignment_label']) ?>] <?= e($ch['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="simRepoB"><?= e(l('Repository Mahasiswa B', 'Student Repository B')) ?></label>
                <select id="simRepoB">
                    <option value="">-- <?= e(l('Pilih repo B...', 'Select repo B...')) ?> --</option>
                    <?php foreach ($similarityChoices as $ch): ?>
                        <option value="<?= (int)$ch['id'] ?>">[<?= e($ch['assignment_label']) ?>] <?= e($ch['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="button" id="runSimilarityBtn" class="btn btn-primary btn-block" onclick="runSimilarityCheck()">
                <?= e(l('Analisis Kemiripan Sekarang', 'Run Similarity Check')) ?>
            </button>

            <div id="simResultBox" class="mt-4" style="display:none;"></div>
        </div>
    </div>
</div>

<!-- MODAL MATRIKS KEMIRIPAN KODE SATU KELAS (HEATMAP MATRIX) -->
<div class="modal-backdrop no-print" id="matrixModal" role="dialog" aria-modal="true" onclick="if(event.target===this) closeMatrixModal()">
    <div class="modal-panel" style="max-width:860px;width:95%;">
        <div class="modal-header">
            <strong style="font-size:15px;color:var(--brand-navy);"><?= e(l('Matriks Kemiripan Kode Satu Kelas (Heatmap)', 'Class Code Similarity Matrix (Heatmap)')) ?></strong>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeMatrixModal()"><?= e(t('close')) ?></button>
        </div>
        <div class="card-body" style="text-align:left;max-height:78vh;overflow-y:auto;">
            <p class="text-xs text-muted mb-3">
                <?= e(l('Pilih tugas/pertemuan untuk membandingkan seluruh repositori mahasiswa (maks. 10 repo per analisis). Hijau = rendah (&lt;45%), Kuning = sedang (45–74%), Merah = tinggi (&ge;75%). Klik sel untuk detail pasangan.', 'Select an assignment to compare student repositories (max 10 repos). Green = low, Yellow = medium, Red = high (>=75%). Click any cell for pair details.')) ?>
            </p>
            <div class="flex gap-2 flex-wrap mb-3">
                <select id="matrixAssignmentSelect" style="flex:1;min-width:240px;">
                    <option value="">-- <?= e(l('Pilih tugas / pertemuan...', 'Select assignment...')) ?> --</option>
                    <?php foreach ($assignmentOptions as $ao): ?>
                        <option value="<?= (int)$ao['id'] ?>">
                            <?= e($ao['course_code']) ?> — <?= e($ao['title']) ?> (<?= (int)$ao['repo_count'] ?> repo)
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="button" id="runMatrixBtn" class="btn btn-primary" onclick="runSimilarityMatrix()">
                    <?= e(l('Buat Heatmap', 'Generate Heatmap')) ?>
                </button>
            </div>

            <div id="matrixResultBox" style="display:none;"></div>
            <div id="matrixDetailBox" class="mt-3" style="display:none;"></div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    var CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
    var POST_URL = <?= json_encode(app_url('asprak/github_monitor.php')) ?>;
    var CHART_LATENCY = <?= json_encode($latencyMap) ?>;

    // ==================== CHART.JS VISUALISASI ====================
    if (typeof window.Chart !== 'undefined') {
        var barCanvas = document.getElementById('latencyBarChart');
        if (barCanvas) {
            new Chart(barCanvas, {
                type: 'bar',
                data: {
                    labels: ['Webhook', 'Batch Sync', 'Single Sync'],
                    datasets: [{
                        label: 'Rata-rata Latensi (ms)',
                        data: [CHART_LATENCY.webhook || 0, CHART_LATENCY.batch_sync || 0, CHART_LATENCY.single_sync || 0],
                        backgroundColor: ['#08275b', '#1266c5', '#f5b51b'],
                        borderRadius: 8,
                        maxBarThickness: 54
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'ms' } },
                        x: { grid: { display: false } }
                    }
                }
            });
        }
    }

    function setupLiveRepoFilter(opts) {
        var input = document.getElementById(opts.inputId);
        var clearBtn = document.getElementById(opts.clearId);
        var visSelect = document.getElementById(opts.visId);
        var semSelect = opts.semId ? document.getElementById(opts.semId) : null;
        var badge = document.getElementById(opts.badgeId);
        var emptyRow = document.getElementById(opts.emptyId);
        var rows = Array.prototype.slice.call(document.querySelectorAll('tr[data-repo-row="' + opts.rowKey + '"]'));
        var total = rows.length;

        if (!input || !visSelect) return;

        function applyFilter() {
            var q = (input.value || '').trim().toLowerCase();
            var vis = (visSelect.value || 'all').toLowerCase();
            var sem = semSelect ? (semSelect.value || 'all').toLowerCase() : 'all';
            var visible = 0;

            if (clearBtn) {
                clearBtn.style.display = q !== '' ? 'inline-flex' : 'none';
            }

            rows.forEach(function (row) {
                var hay = row.getAttribute('data-search') || '';
                var rowVis = (row.getAttribute('data-visibility') || 'public').toLowerCase();
                var rowSem = (row.getAttribute('data-semester') || '').toLowerCase();
                var matchText = q === '' || hay.indexOf(q) !== -1;
                var matchVis = vis === 'all' || rowVis === vis;
                var matchSem = sem === 'all' || rowSem === sem;
                var show = matchText && matchVis && matchSem;
                row.style.display = show ? '' : 'none';
                if (show) visible++;
            });

            if (badge) {
                badge.textContent = (q !== '' || vis !== 'all' || sem !== 'all')
                    ? (visible + ' / ' + total + ' Repo')
                    : (total + ' Repo');
            }
            if (emptyRow) {
                emptyRow.style.display = (total > 0 && visible === 0) ? '' : 'none';
            }
        }

        input.addEventListener('input', applyFilter);
        visSelect.addEventListener('change', applyFilter);
        if (semSelect) semSelect.addEventListener('change', applyFilter);
        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                input.value = '';
                applyFilter();
                input.focus();
            });
        }
    }

    setupLiveRepoFilter({
        inputId: 'subSearchInput',
        clearId: 'subSearchClear',
        visId: 'subVisibilityFilter',
        semId: 'subSemesterFilter',
        badgeId: 'subRepoCountBadge',
        emptyId: 'subEmptyFilterRow',
        rowKey: 'sub'
    });

    setupLiveRepoFilter({
        inputId: 'orgSearchInput',
        clearId: 'orgSearchClear',
        visId: 'orgVisibilityFilter',
        badgeId: 'orgRepoCountBadge',
        emptyId: 'orgEmptyFilterRow',
        rowKey: 'org'
    });

    // ==================== BATCH SYNC (SEQUENTIAL QUEUE) ====================
    window.confirmBatchSync = function () {
        var rows = Array.prototype.slice.call(document.querySelectorAll('tr[data-sub-id]'));
        if (!rows.length) return;
        window.openConfirmModal({
            title: 'Sinkronisasi Semua Repository?',
            message: 'Sistem akan memproses ' + rows.length + ' repo secara berurutan (jeda aman agar terhindar dari rate-limit GitHub) sekaligus mencatat latensi ke sync_logs.',
            okLabel: 'Ya, Sinkronisasi Semua',
            tone: 'primary',
            onConfirm: function () { runBatchSync(rows); }
        });
    };

    async function runBatchSync(rows) {
        var btn = document.getElementById('batchSyncBtn');
        var box = document.getElementById('batchSyncProgress');
        var label = document.getElementById('batchProgressLabel');
        var counter = document.getElementById('batchProgressCounter');
        var fill = document.getElementById('batchProgressFill');
        var detail = document.getElementById('batchProgressDetail');

        if (btn) { btn.disabled = true; btn.classList.add('is-loading'); }
        if (box) box.style.display = 'block';

        var okCount = 0;
        var failCount = 0;
        var total = rows.length;

        for (var i = 0; i < total; i++) {
            var row = rows[i];
            var subId = row.getAttribute('data-sub-id');
            var repoName = row.getAttribute('data-repo-name') || ('#' + subId);

            if (label) label.textContent = 'Menyinkronkan ' + repoName + '...';
            if (counter) counter.textContent = (i + 1) + ' / ' + total;
            if (fill) fill.style.width = Math.round(((i + 0.3) / total) * 100) + '%';

            try {
                var fd = new FormData();
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('action', 'sync_single_ajax');
                fd.append('submission_id', subId);

                var resp = await fetch(POST_URL, { method: 'POST', body: fd });
                var data = await resp.json();

                if (data && data.ok) {
                    okCount++;
                    var cCell = row.querySelector('[data-cell-commit]');
                    var sCell = row.querySelector('[data-cell-status]');
                    if (cCell && data.last_commit_at) cCell.textContent = data.last_commit_at;
                    if (sCell && data.status_badge_html) {
                        var keepArch = sCell.querySelector('.badge-neutral');
                        sCell.innerHTML = data.status_badge_html + (keepArch ? '<div class="mt-1">' + keepArch.outerHTML + '</div>' : '');
                    }
                    if (detail) detail.textContent = '✓ ' + repoName + ' (' + (data.duration_ms || 0) + ' ms)';
                } else {
                    failCount++;
                    if (detail) detail.textContent = '✕ ' + repoName + ': ' + ((data && data.message) || 'Gagal');
                }
            } catch (err) {
                failCount++;
                if (detail) detail.textContent = '✕ ' + repoName + ': Kesalahan jaringan';
            }

            if (fill) fill.style.width = Math.round(((i + 1) / total) * 100) + '%';
            if (i < total - 1) {
                await new Promise(function (r) { setTimeout(r, 300); });
            }
        }

        if (label) label.textContent = 'Sinkronisasi Massal Selesai — ' + okCount + ' sukses, ' + failCount + ' gagal.';
        if (btn) { btn.disabled = false; btn.classList.remove('is-loading'); }
    }

    // ==================== CODE SIMILARITY CHECK MODAL ====================
    window.openSimilarityModal = function () {
        var modal = document.getElementById('similarityModal');
        if (modal) modal.classList.add('open');
    };

    window.closeSimilarityModal = function () {
        var modal = document.getElementById('similarityModal');
        if (modal) modal.classList.remove('open');
    };

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    window.runSimilarityCheck = async function () {
        var aId = document.getElementById('simRepoA').value;
        var bId = document.getElementById('simRepoB').value;
        var btn = document.getElementById('runSimilarityBtn');
        var box = document.getElementById('simResultBox');

        if (!aId || !bId || aId === bId) {
            window.openNoticeModal('Pilih dua repositori mahasiswa yang berbeda terlebih dahulu.');
            return;
        }

        if (btn) { btn.disabled = true; btn.classList.add('is-loading'); }
        if (box) { box.style.display = 'block'; box.innerHTML = '<div class="text-sm text-muted" style="text-align:center;">Mengambil sampel file & menghitung kemiripan...</div>'; }

        try {
            var fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('action', 'check_similarity');
            fd.append('sub_a_id', aId);
            fd.append('sub_b_id', bId);

            var resp = await fetch(POST_URL, { method: 'POST', body: fd });
            var data = await resp.json();

            if (!data || !data.ok) {
                box.innerHTML = '<div class="alert alert-error">' + escapeHtml((data && data.message) || 'Gagal menganalisis kemiripan.') + '</div>';
            } else {
                var sim = data.similarity;
                var levelLabel = sim.level === 'high' ? 'Indikasi Kemiripan Tinggi' : (sim.level === 'medium' ? 'Kemiripan Sedang' : 'Kemiripan Rendah');
                var sharedHtml = (sim.shared_files && sim.shared_files.length)
                    ? sim.shared_files.map(function (f) { return '<code>' + escapeHtml(f) + '</code>'; }).join(', ')
                    : '-';

                box.innerHTML =
                    '<div class="sim-score-card level-' + escapeHtml(sim.level) + '">' +
                        '<div class="sim-score-num">' + sim.overall_pct + '%</div>' +
                        '<div class="font-bold text-sm mt-1">' + levelLabel + '</div>' +
                    '</div>' +
                    '<div class="sim-metrics-grid">' +
                        '<div class="sim-metric-box"><strong>' + sim.cosine_pct + '%</strong><span>Cosine Token</span></div>' +
                        '<div class="sim-metric-box"><strong>' + sim.similar_pct + '%</strong><span>similar_text()</span></div>' +
                        '<div class="sim-metric-box"><strong>' + sim.structure_pct + '%</strong><span>Struktur File</span></div>' +
                    '</div>' +
                    '<div class="text-xs text-muted" style="line-height:1.55;">' +
                        '<div><strong>File sama:</strong> ' + sharedHtml + '</div>' +
                        '<div><strong>Sampel A:</strong> ' + escapeHtml((data.sampled_a || []).join(', ') || '-') + '</div>' +
                        '<div><strong>Sampel B:</strong> ' + escapeHtml((data.sampled_b || []).join(', ') || '-') + '</div>' +
                        '<div class="mt-2"><em>Catatan: Skor ini adalah indikator awal berbasis token kata & struktur file root, bukan bukti final plagiarisme.</em> (' + (data.duration_ms || 0) + ' ms)</div>' +
                    '</div>';
            }
        } catch (err) {
            box.innerHTML = '<div class="alert alert-error">Terjadi kesalahan jaringan saat menghubungi server.</div>';
        } finally {
            if (btn) { btn.disabled = false; btn.classList.remove('is-loading'); }
        }
    };

    // ==================== HEATMAP SIMILARITY MATRIX ====================
    var lastMatrixData = null;

    window.openMatrixModal = function () {
        var modal = document.getElementById('matrixModal');
        if (modal) modal.classList.add('open');
    };

    window.closeMatrixModal = function () {
        var modal = document.getElementById('matrixModal');
        if (modal) modal.classList.remove('open');
    };

    window.showMatrixCellDetail = function (i, j) {
        if (!lastMatrixData || !lastMatrixData.matrix || !lastMatrixData.matrix[i]) return;
        var cell = lastMatrixData.matrix[i][j];
        var box = document.getElementById('matrixDetailBox');
        if (!box || !cell || cell.self || cell.error) return;

        var shared = (cell.shared_files && cell.shared_files.length)
            ? cell.shared_files.map(function (f) { return '<code>' + escapeHtml(f) + '</code>'; }).join(', ')
            : '-';

        box.style.display = 'block';
        box.innerHTML =
            '<div class="sim-score-card level-' + escapeHtml(cell.level) + '" style="text-align:left;padding:14px 16px;">' +
                '<div class="flex items-center justify-between flex-wrap gap-2 mb-2">' +
                    '<strong>' + escapeHtml(cell.name_a) + ' vs ' + escapeHtml(cell.name_b) + '</strong>' +
                    '<span class="badge badge-neutral">' + cell.overall_pct + '%</span>' +
                '</div>' +
                '<div class="text-xs">' +
                    'Cosine: <strong>' + cell.cosine_pct + '%</strong> &bull; ' +
                    'similar_text(): <strong>' + cell.similar_pct + '%</strong> &bull; ' +
                    'Struktur File: <strong>' + cell.structure_pct + '%</strong>' +
                '</div>' +
                '<div class="text-xs mt-1"><strong>File sama:</strong> ' + shared + '</div>' +
            '</div>';
    };

    window.runSimilarityMatrix = async function () {
        var asgId = document.getElementById('matrixAssignmentSelect').value;
        var btn = document.getElementById('runMatrixBtn');
        var resBox = document.getElementById('matrixResultBox');
        var detailBox = document.getElementById('matrixDetailBox');

        if (!asgId) {
            window.openNoticeModal('Pilih tugas/pertemuan terlebih dahulu.');
            return;
        }
        if (btn) { btn.disabled = true; btn.classList.add('is-loading'); }
        if (resBox) {
            resBox.style.display = 'block';
            resBox.innerHTML = '<div class="text-sm text-muted" style="text-align:center;padding:16px;">Mengambil sampel repositori & membangun heatmap...</div>';
        }
        if (detailBox) detailBox.style.display = 'none';

        try {
            var fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('action', 'check_similarity_matrix');
            fd.append('assignment_id', asgId);

            var resp = await fetch(POST_URL, { method: 'POST', body: fd });
            var data = await resp.json();

            if (!data || !data.ok) {
                resBox.innerHTML = '<div class="alert alert-error">' + escapeHtml((data && data.message) || 'Gagal membangun matriks kemiripan.') + '</div>';
                return;
            }

            lastMatrixData = data;
            var students = data.students || [];
            var matrix = data.matrix || [];

            var html = '<div class="heatmap-wrap"><table class="heatmap-table"><thead><tr><th></th>';
            students.forEach(function (st) {
                html += '<th title="' + escapeHtml(st.name + ' (' + st.repo + ')') + '">' + escapeHtml(st.name.split(' ')[0]) + '</th>';
            });
            html += '</tr></thead><tbody>';

            students.forEach(function (st, i) {
                html += '<tr><th style="text-align:left;" title="' + escapeHtml(st.repo) + '">' + escapeHtml(st.name.split(' ')[0]) + '</th>';
                (matrix[i] || []).forEach(function (cell, j) {
                    if (cell.self) {
                        html += '<td class="heatmap-cell hm-self">—</td>';
                    } else if (cell.error || cell.overall_pct === null) {
                        html += '<td class="heatmap-cell hm-self" title="Gagal dibaca">?</td>';
                    } else {
                        var cls = cell.level === 'high' ? 'hm-high' : (cell.level === 'medium' ? 'hm-medium' : 'hm-low');
                        var tip = st.name + ' vs ' + students[j].name + ': ' + cell.overall_pct + '% (klik untuk detail)';
                        html += '<td class="heatmap-cell ' + cls + '" title="' + escapeHtml(tip) + '" onclick="showMatrixCellDetail(' + i + ',' + j + ')">' + cell.overall_pct + '%</td>';
                    }
                });
                html += '</tr>';
            });

            html += '</tbody></table></div>';
            html += '<div class="text-xs text-muted mt-2">Waktu analisis: <strong>' + (data.duration_ms || 0) + ' ms</strong>. Klik salah satu sel berwarna untuk melihat rincian pasangan repo.</div>';
            resBox.innerHTML = html;
        } catch (err) {
            resBox.innerHTML = '<div class="alert alert-error">Terjadi kesalahan jaringan saat menghubungi server.</div>';
        } finally {
            if (btn) { btn.disabled = false; btn.classList.remove('is-loading'); }
        }
    };
})();
</script>

<?php render_footer(); ?>
