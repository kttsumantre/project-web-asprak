<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_role(['asprak', 'admin', 'dosen']);
$pdo = get_db();

$asprakList = $pdo->query("SELECT id, nim_nip, name, github_username FROM users WHERE role = 'asprak' ORDER BY name ASC")->fetchAll();

if ($user['role'] === 'asprak') {
    $targetAsprakId = (int)$user['id'];
} else {
    $targetAsprakId = (int)($_GET['asprak_id'] ?? ($asprakList[0]['id'] ?? 0));
}

$scope = ($_GET['scope'] ?? 'all') === 'active' ? 'active' : 'all';
$activeSemId = get_active_semester_id($pdo);

$stmtProfile = $pdo->prepare('SELECT * FROM users WHERE id = ? AND role = "asprak" LIMIT 1');
$stmtProfile->execute([$targetAsprakId]);
$asprak = $stmtProfile->fetch();

$stats = [
    'total_sessions' => 0,
    'verified_sessions' => 0,
    'total_classes' => 0,
    'total_students' => 0,
];
$courseHistory = [];

if ($asprak) {
    $semFilterSql = $scope === 'active' ? ' AND co.semester_id = ?' : '';
    $baseParams = $scope === 'active' ? [$targetAsprakId, $targetAsprakId, $activeSemId] : [$targetAsprakId, $targetAsprakId];

    // Daftar riwayat kelas & mata kuliah yang diampu (mendukung multi-asprak pivot class_asprak)
    $stmtHist = $pdo->prepare(
        "SELECT cl.id AS class_id, cl.class_name, cl.room, cl.schedule_day, cl.schedule_time,
                co.code AS course_code, co.name AS course_name,
                sem.name AS semester_name, sem.is_active AS sem_active,
                d.name AS dosen_name,
                COALESCE((SELECT ca.is_lead FROM class_asprak ca WHERE ca.class_id = cl.id AND ca.asprak_id = ?), 1) AS is_lead,
                (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = cl.id) AS student_count,
                (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id AND s.created_by = ?) AS my_sessions,
                (SELECT COUNT(*) FROM sessions s WHERE s.class_id = cl.id AND s.created_by = ? AND s.bap_status = 'verified') AS my_verified
         FROM classes cl
         INNER JOIN courses co ON co.id = cl.course_id
         INNER JOIN semesters sem ON sem.id = co.semester_id
         INNER JOIN users d ON d.id = cl.dosen_id
         WHERE (cl.asprak_id = ? OR EXISTS (SELECT 1 FROM class_asprak ca2 WHERE ca2.class_id = cl.id AND ca2.asprak_id = ?))
               {$semFilterSql}
         ORDER BY sem.is_active DESC, sem.id DESC, co.code ASC"
    );
    $histParams = [$targetAsprakId, $targetAsprakId, $targetAsprakId, $targetAsprakId, $targetAsprakId];
    if ($scope === 'active') {
        $histParams[] = $activeSemId;
    }
    $stmtHist->execute($histParams);
    $courseHistory = $stmtHist->fetchAll();

    $stats['total_classes'] = count($courseHistory);
    $stats['total_students'] = array_sum(array_column($courseHistory, 'student_count'));
    $stats['total_sessions'] = array_sum(array_column($courseHistory, 'my_sessions'));
    $stats['verified_sessions'] = array_sum(array_column($courseHistory, 'my_verified'));
}

// Susun teks Ringkasan CV siap salin
$cvLines = [];
if ($asprak) {
    $langs = decode_top_languages($asprak['github_top_languages'] ?? null);
    $scopeLabel = $scope === 'active' ? t('portfolio_scope_active') : t('portfolio_scope_all');
    $cvLines[] = "PORTOFOLIO ASISTEN LABORATORIUM — SIMLAB UP ({$scopeLabel})";
    $cvLines[] = "Nama: {$asprak['name']} ({$asprak['nim_nip']}) — {$asprak['department']}";
    if (!empty($asprak['github_username'])) {
        $cvLines[] = "GitHub: https://github.com/{$asprak['github_username']}" . ($langs ? ' | Top Languages: ' . implode(', ', $langs) : '');
    }
    $cvLines[] = "Ringkasan Mengajar: {$stats['total_classes']} Kelas | {$stats['total_students']} Praktikan | {$stats['total_sessions']} Sesi ({$stats['verified_sessions']} Terverifikasi Dosen)";
    if ($courseHistory) {
        $cvLines[] = "Riwayat Mata Kuliah:";
        foreach ($courseHistory as $ch) {
            $cvLines[] = "- [{$ch['semester_name']}] {$ch['course_code']} {$ch['course_name']} ({$ch['class_name']}) — {$ch['my_sessions']} sesi, {$ch['student_count']} praktikan";
        }
    }
}
$cvSummaryText = implode("\n", $cvLines);

render_header(
    t('portfolio_title'),
    $user,
    'portfolio.php',
    t('portfolio_subtitle')
);
?>

<div class="card no-print">
    <div class="card-body flex items-center justify-between flex-wrap gap-3">
        <form method="GET" class="flex items-center gap-3 flex-wrap">
            <?php if ($user['role'] !== 'asprak'): ?>
                <label style="margin:0;"><?= e(t('portfolio_select_asprak')) ?>:</label>
                <select name="asprak_id" onchange="this.form.submit()" style="max-width:280px;">
                    <?php foreach ($asprakList as $a): ?>
                        <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $targetAsprakId ? 'selected' : '' ?>>
                            <?= e($a['name']) ?> (<?= e($a['nim_nip']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <div class="flex gap-2">
                <a href="?<?= $user['role'] !== 'asprak' ? 'asprak_id=' . $targetAsprakId . '&' : '' ?>scope=all" class="btn btn-sm <?= $scope === 'all' ? 'btn-primary' : 'btn-outline' ?>">
                    <?= e(t('portfolio_scope_all')) ?>
                </a>
                <a href="?<?= $user['role'] !== 'asprak' ? 'asprak_id=' . $targetAsprakId . '&' : '' ?>scope=active" class="btn btn-sm <?= $scope === 'active' ? 'btn-primary' : 'btn-outline' ?>">
                    <?= e(t('portfolio_scope_active')) ?>
                </a>
            </div>
        </form>

        <?php if ($asprak): ?>
            <div class="flex gap-2 flex-wrap">
                <button type="button" class="btn btn-outline btn-sm" data-copy-text="<?= e($cvSummaryText) ?>" data-copied-label="<?= e(t('copied')) ?>">
                    <?= render_svg_icon('copy') ?> <?= e(t('portfolio_copy_cv')) ?>
                </button>
                <button type="button" class="btn btn-accent btn-sm" onclick="window.print()">
                    <?= render_svg_icon('print') ?> <?= e(t('print_pdf')) ?>
                </button>
                <?php if (!empty($asprak['github_username'])): ?>
                    <a href="<?= e($asprak['github_profile_url'] ?: ('https://github.com/' . $asprak['github_username'])) ?>" target="_blank" rel="noopener" class="btn btn-primary btn-sm">
                        <?= render_svg_icon('github') ?> <?= e(t('portfolio_open_github')) ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($asprak): ?>
<div class="portfolio-sheet">
    <!-- Header Kartu Portofolio -->
    <div class="card portfolio-hero-card">
        <div class="card-body">
            <div class="flex items-center justify-between flex-wrap gap-3 mb-4" style="border-bottom:1px solid var(--border);padding-bottom:14px;">
                <img src="<?= e(app_url('assets/img/simlab-logo.png')) ?>" alt="SIMLAB UP" style="height:40px;width:auto;">
                <span class="badge badge-info">
                    <?= $scope === 'active' ? e(t('portfolio_scope_active')) : e(t('portfolio_scope_all')) ?>
                </span>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
                <?= render_avatar($asprak, 'avatar-xl') ?>
                <div style="flex:1;min-width:220px;">
                    <h2 style="font-size:22px;font-weight:800;letter-spacing:-0.02em;"><?= e($asprak['name']) ?></h2>
                    <div class="text-sm text-muted">
                        <span class="mono"><?= e($asprak['nim_nip']) ?></span> &bull; <?= e(t('role_asprak')) ?> &bull; <?= e($asprak['department']) ?>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap mt-2">
                        <?php if (!empty($asprak['github_username'])): ?>
                            <span class="github-badge-link">
                                <?= render_svg_icon('github') ?>
                                <span>@<?= e($asprak['github_username']) ?></span>
                            </span>
                            <?php if ($asprak['github_repos_count'] !== null): ?>
                                <span class="badge badge-neutral"><?= (int)$asprak['github_repos_count'] ?> Public Repos</span>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?= render_language_chips($asprak['github_top_languages'] ?? null) ?>
                    </div>
                    <?php if (!empty($asprak['github_bio'])): ?>
                        <p class="text-xs text-muted mt-2"><?= e($asprak['github_bio']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistik Akumulasi -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-card-top">
                <span class="stat-label"><?= e(t('portfolio_total_sessions')) ?></span>
                <span class="stat-icon teal"><?= render_svg_icon('calendar') ?></span>
            </div>
            <div class="stat-value"><?= $stats['total_sessions'] ?></div>
            <div class="stat-sub"><?= e(t('portfolio_total_sessions_sub')) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-card-top">
                <span class="stat-label"><?= e(t('portfolio_verified_sessions')) ?></span>
                <span class="stat-icon green"><?= render_svg_icon('check') ?></span>
            </div>
            <div class="stat-value"><?= $stats['verified_sessions'] ?></div>
            <div class="stat-sub"><?= e(t('portfolio_verified_sessions_sub')) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-card-top">
                <span class="stat-label"><?= e(t('portfolio_total_classes')) ?></span>
                <span class="stat-icon blue"><?= render_svg_icon('book') ?></span>
            </div>
            <div class="stat-value"><?= $stats['total_classes'] ?></div>
            <div class="stat-sub"><?= e(t('portfolio_total_classes_sub')) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-card-top">
                <span class="stat-label"><?= e(t('portfolio_total_students')) ?></span>
                <span class="stat-icon amber"><?= render_svg_icon('users') ?></span>
            </div>
            <div class="stat-value"><?= $stats['total_students'] ?></div>
            <div class="stat-sub"><?= e(t('portfolio_total_students_sub')) ?></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('portfolio_course_history')) ?></h3>
                <p><?= e(t('portfolio_course_history_sub')) ?></p>
            </div>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th><?= e(t('semester_label')) ?></th>
                        <th><?= e(t('col_course_class')) ?></th>
                        <th><?= e(t('col_dosen')) ?></th>
                        <th><?= e(t('portfolio_total_sessions')) ?></th>
                        <th><?= e(t('portfolio_verified_sessions')) ?></th>
                        <th><?= e(t('col_students')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($courseHistory as $ch): ?>
                        <tr>
                            <td>
                                <span class="badge <?= (int)$ch['sem_active'] === 1 ? 'badge-success' : 'badge-neutral' ?>">
                                    <?= e($ch['semester_name']) ?>
                                </span>
                            </td>
                            <td>
                                <div class="font-bold"><?= e($ch['course_code']) ?> — <?= e($ch['course_name']) ?></div>
                                <div class="text-xs text-muted"><?= e($ch['class_name']) ?> &bull; <?= e($ch['room']) ?></div>
                            </td>
                            <td><?= e($ch['dosen_name']) ?></td>
                            <td><strong><?= (int)$ch['my_sessions'] ?></strong> <?= e(t('sessions_unit')) ?></td>
                            <td><span class="badge badge-success"><?= (int)$ch['my_verified'] ?> <?= e(t('bap_verified')) ?></span></td>
                            <td><strong><?= (int)$ch['student_count'] ?></strong> <?= e(t('students_unit')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$courseHistory): ?>
                        <tr><td colspan="6" class="empty-state"><?= e(t('portfolio_empty')) ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php else: ?>
    <div class="card"><div class="empty-state">Belum ada akun Asprak terdaftar.</div></div>
<?php endif; ?>

<?php render_footer(); ?>
