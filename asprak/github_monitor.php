<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/grading.php';
require_once __DIR__ . '/../config/github_api.php';

$user = require_role('asprak');
$pdo = get_db();
$ghToken = (string)($_SESSION['github_access_token'] ?? '');

// Ambil konfigurasi organisasi GitHub dari helper terpusat (config/env.php via config/github_api.php)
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

// Handle tombol Sinkronisasi Commit & Auto-Fork ke Organisasi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sync_commit') {
    verify_csrf();
    $subId = (int)($_POST['submission_id'] ?? 0);

    $stmt = $pdo->prepare(
        "SELECT s.id, s.repo_full_name, s.repo_url,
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

    if ($row && !empty($row['repo_full_name']) && str_contains((string)$row['repo_full_name'], '/')) {
        [$owner, $repo] = explode('/', (string)$row['repo_full_name'], 2);
        $latest = getRepoLatestCommit($owner, $repo, $ghToken !== '' ? $ghToken : null);

        if (!$latest['error'] && !empty($latest['date'])) {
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

            // Bangun nama repositori seragam untuk arsip auto-fork di organisasi
            $customForkName = buildSimlabForkRepoName($row);

            // Otomatis fork repo mahasiswa ke organisasi simlab-informatika
            if ($orgToken === '') {
                $msg .= ' ' . l('Info fork: GITHUB_ORG_TOKEN kosong/belum terbaca dari .env.', 'Fork info: GITHUB_ORG_TOKEN is empty.');
            } elseif (strtolower($owner) !== strtolower($orgName)) {
                $forkRes = forkRepoToOrg($owner, $repo, $orgName, $orgToken, $customForkName);
                if (!empty($forkRes['success'])) {
                    $savedName = (string)($forkRes['repo_name'] ?? $customForkName);
                    $msg .= ' ' . l("Repo berhasil diarsipkan ke {$orgName}/{$savedName}.", "Repo archived to {$orgName}/{$savedName}.");
                } else {
                    $msg .= ' ' . l('Info fork: ', 'Fork info: ') . ($forkRes['message'] ?? 'Gagal') . " (target: {$customForkName})";
                }
            }

            set_flash('success', $msg);
        } else {
            set_flash('error', l('Gagal mengambil commit: ', 'Failed to fetch commit: ') . ($latest['msg'] ?? 'Unknown error'));
        }
    }
    redirect('asprak/github_monitor.php');
}

// Ambil semua pengumpulan tugas yang menggunakan repo GitHub
$submissions = $pdo->query(
    "SELECT s.id, s.repo_url, s.repo_full_name, s.repo_last_commit_at, s.repo_commit_count,
            s.repo_submission_status, s.submitted_at, s.score, s.status,
            u.name AS student_name, u.github_username, {$nimSelectExpr},
            a.title AS assignment_title, a.deadline,
            m.meeting_no,
            cl.class_name, co.code AS course_code, co.name AS course_name,
            sem.name AS semester_name, sem.academic_year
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

// Ambil daftar semua repo di dalam GitHub Organization
$apiTokenForOrg = $orgToken !== '' ? $orgToken : ($ghToken !== '' ? $ghToken : null);
$orgReposRes = ($orgName !== '') ? getOrgRepos($orgName, $apiTokenForOrg) : ['error' => true, 'data' => []];
$orgRepos = empty($orgReposRes['error']) && is_array($orgReposRes['data']) ? $orgReposRes['data'] : [];

// Peta visibilitas repo dari org untuk membantu filter di tabel rekap
$orgVisMap = [];
foreach ($orgRepos as $r) {
    $fn = strtolower((string)($r['full_name'] ?? ''));
    if ($fn !== '') {
        $orgVisMap[$fn] = !empty($r['private']) ? 'private' : 'public';
    }
}

render_header(
    l('Monitor GitHub', 'GitHub Monitor'),
    $user,
    'asprak/github_monitor.php',
    l('Pantau semua repositori tugas mahasiswa & organisasi', 'Monitor student repositories & organization') . ' ' . $orgName
);
?>

<div class="mb-3 flex items-center justify-between flex-wrap gap-2">
    <a href="<?= e(app_url('asprak/dashboard.php')) ?>" class="btn btn-outline btn-sm">&larr; <?= e(l('Kembali ke Dashboard', 'Back to Dashboard')) ?></a>
    <a href="https://github.com/<?= e($orgName) ?>" target="_blank" rel="noopener" class="btn btn-primary btn-sm">
        <?= render_svg_icon('github') ?> <?= e(l('Buka Organisasi', 'Open Organization')) ?>: <?= e($orgName) ?>
    </a>
</div>

<!-- TABEL 1: REKAP PENGUMPULAN REPO MAHASISWA -->
<div class="card mb-4">
    <div class="card-header">
        <div>
            <h3><?= e(l('Rekap Tugas GitHub Mahasiswa', 'Student GitHub Submissions')) ?></h3>
            <p><?= e(l('Klik Sinkronisasi untuk mengecek commit terakhir & mengarsipkan repo dengan penamaan otomatis ke organisasi.', 'Click Sync to check the latest commit & archive the repo with standardized naming to the organization.')) ?></p>
        </div>
        <span class="badge badge-info" id="subRepoCountBadge"><?= count($submissions) ?> Repo</span>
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
    </div>

    <div class="table-responsive">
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
                        ?>
                        <tr data-repo-row="sub" data-visibility="<?= e($vis) ?>" data-search="<?= e($searchBlob) ?>">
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
                                    &rarr; <?= e($previewForkName) ?>
                                </div>
                            </td>
                            <td class="mono text-xs"><?= e($s['repo_last_commit_at'] ?: '-') ?></td>
                            <td><?= repo_status_badge($s['repo_submission_status'] ?? null) ?></td>
                            <td>
                                <form method="POST" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="sync_commit">
                                    <input type="hidden" name="submission_id" value="<?= (int)$s['id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">
                                        &#8635; <?= e(l('Sinkronisasi', 'Sync')) ?>
                                    </button>
                                </form>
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
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(l('Semua Repositori di Organisasi', 'All Repositories in Organization')) ?>: <code><?= e($orgName) ?></code></h3>
            <p><?= e(l('Ditarik otomatis dari GitHub Organization lab.', 'Automatically fetched from the lab GitHub Organization.')) ?></p>
        </div>
        <span class="badge badge-neutral" id="orgRepoCountBadge"><?= count($orgRepos) ?> Repo</span>
    </div>

    <!-- GitHub-Style Live Search & Visibility Filter -->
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

    <div class="table-responsive">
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
                            $vis = $isPrivate ? 'private' : 'public';
                            $rFull = (string)($r['full_name'] ?? '');
                            $rName = (string)($r['name'] ?? '');
                            $rLang = (string)($r['language'] ?? '');
                            $rSearch = strtolower(trim($rFull . ' ' . $rName . ' ' . $rLang . ' ' . $vis));
                        ?>
                        <tr data-repo-row="org" data-visibility="<?= e($vis) ?>" data-search="<?= e($rSearch) ?>">
                            <td class="font-bold"><?= e($rFull !== '' ? $rFull : '-') ?></td>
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

<script>
(function () {
    function setupLiveRepoFilter(opts) {
        var input = document.getElementById(opts.inputId);
        var clearBtn = document.getElementById(opts.clearId);
        var visSelect = document.getElementById(opts.visId);
        var badge = document.getElementById(opts.badgeId);
        var emptyRow = document.getElementById(opts.emptyId);
        var rows = Array.prototype.slice.call(document.querySelectorAll('tr[data-repo-row="' + opts.rowKey + '"]'));
        var total = rows.length;

        if (!input || !visSelect) return;

        function applyFilter() {
            var q = (input.value || '').trim().toLowerCase();
            var vis = (visSelect.value || 'all').toLowerCase();
            var visible = 0;

            if (clearBtn) {
                clearBtn.style.display = q !== '' ? 'inline-flex' : 'none';
            }

            rows.forEach(function (row) {
                var hay = row.getAttribute('data-search') || '';
                var rowVis = (row.getAttribute('data-visibility') || 'public').toLowerCase();
                var matchText = q === '' || hay.indexOf(q) !== -1;
                var matchVis = vis === 'all' || rowVis === vis;
                var show = matchText && matchVis;
                row.style.display = show ? '' : 'none';
                if (show) visible++;
            });

            if (badge) {
                badge.textContent = (q !== '' || vis !== 'all')
                    ? (visible + ' / ' + total + ' Repo')
                    : (total + ' Repo');
            }
            if (emptyRow) {
                emptyRow.style.display = (total > 0 && visible === 0) ? '' : 'none';
            }
        }

        input.addEventListener('input', applyFilter);
        visSelect.addEventListener('change', applyFilter);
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
})();
</script>

<?php render_footer(); ?>
