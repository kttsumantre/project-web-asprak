<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = require_role('admin');
$pdo = get_db();

// Download Template CSV Import Massal Akun
if (($_GET['export'] ?? '') === 'users_template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_import_akun_simlab.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['nim', 'nama', 'email', 'role', 'jurusan', 'github_username', 'password']);
    fputcsv($out, ['230101050', 'Budi Praktikan', 'budi.mhs@lab.ac.id', 'praktikan', 'Teknik Informatika', 'budidev', '']);
    fputcsv($out, ['ASP010', 'Raka Asprak', 'raka.asprak@lab.ac.id', 'asprak', 'Sistem Informasi', 'rakacodes', 'asprak123']);
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'import_users_csv') {
        if (empty($_FILES['users_csv']['tmp_name']) || ($_FILES['users_csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            set_flash('error', t('users_import_empty'));
            redirect('admin/users.php');
        }

        $defaultPw = trim((string)($_POST['default_password'] ?? ''));
        $rows = read_csv_rows($_FILES['users_csv']['tmp_name']);
        if (!$rows) {
            set_flash('error', t('users_import_empty'));
            redirect('admin/users.php');
        }

        // Cache existing NIM & Email (case-insensitive) untuk pengecekan duplikat super cepat
        $existingNims = [];
        $existingEmails = [];
        foreach ($pdo->query('SELECT nim_nip, email FROM users')->fetchAll() as $ex) {
            $existingNims[strtolower(trim((string)$ex['nim_nip']))] = true;
            $existingEmails[strtolower(trim((string)$ex['email']))] = true;
        }

        $insStmt = $pdo->prepare(
            'INSERT INTO users (nim_nip, name, email, password_hash, role, department, github_username, github_avatar_url, github_profile_url)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $imported = 0;
        $skippedDup = 0;
        $skippedInvalid = 0;

        foreach ($rows as $idx => $cols) {
            $firstCol = strtolower($cols[0] ?? '');
            if ($idx === 0 && in_array($firstCol, ['nim', 'nim_nip', 'npm', 'nim/nip', 'id'], true)) {
                continue;
            }

            $nim = trim((string)($cols[0] ?? ''));
            $nama = trim((string)($cols[1] ?? ''));
            $email = trim((string)($cols[2] ?? ''));
            $roleRaw = strtolower(trim((string)($cols[3] ?? 'praktikan')));
            $jurusan = trim((string)($cols[4] ?? 'Teknik Informatika')) ?: 'Teknik Informatika';
            $ghRaw = trim((string)($cols[5] ?? ''));
            $pwRaw = trim((string)($cols[6] ?? ''));

            if ($roleRaw === '') {
                $roleRaw = 'praktikan';
            }

            if ($nim === '' || $nama === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($roleRaw, ['admin', 'dosen', 'asprak', 'praktikan'], true)) {
                $skippedInvalid++;
                continue;
            }

            $nimKey = strtolower($nim);
            $emailKey = strtolower($email);
            if (isset($existingNims[$nimKey]) || isset($existingEmails[$emailKey])) {
                $skippedDup++;
                continue;
            }

            // Password: kolom CSV -> Password Default form -> NIM masing-masing user
            $finalPlainPw = $pwRaw !== '' ? $pwRaw : ($defaultPw !== '' ? $defaultPw : $nim);
            $pwHash = password_hash($finalPlainPw, PASSWORD_DEFAULT);

            // JANGAN hit GitHub API saat import massal (cukup simpan username + URL avatar standar GitHub)
            $ghClean = $ghRaw !== '' ? sanitize_github_username($ghRaw) : '';
            $ghUser = $ghClean !== '' ? $ghClean : null;
            $ghAvatar = $ghUser !== null ? ('https://github.com/' . rawurlencode($ghUser) . '.png?size=200') : null;
            $ghProfile = $ghUser !== null ? ('https://github.com/' . rawurlencode($ghUser)) : null;

            try {
                $insStmt->execute([$nim, $nama, $email, $pwHash, $roleRaw, $jurusan, $ghUser, $ghAvatar, $ghProfile]);
                $existingNims[$nimKey] = true;
                $existingEmails[$emailKey] = true;
                $imported++;
            } catch (PDOException $e) {
                $skippedDup++;
            }
        }

        set_flash('success', t('users_import_summary', [
            'imported' => $imported,
            'skipped_dup' => $skippedDup,
            'skipped_invalid' => $skippedInvalid,
        ]));
        redirect('admin/users.php');
    }

    if ($action === 'create_user') {
        $nimNip = trim((string)($_POST['nim_nip'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $role = (string)($_POST['role'] ?? '');
        $department = trim((string)($_POST['department'] ?? 'Teknik Informatika'));
        $password = (string)($_POST['password'] ?? '123456');
        $ghInput = trim((string)($_POST['github_username'] ?? ''));

        if ($nimNip === '' || $name === '' || $email === '' || !in_array($role, ['admin', 'dosen', 'asprak', 'praktikan'], true)) {
            set_flash('error', 'Lengkapi seluruh data akun dengan benar.');
        } else {
            $ghId = null; $ghUser = null; $ghAvatar = null; $ghProfile = null;
            $ghBio = null; $ghRepos = null; $ghLangs = null; $ghSynced = null;

            if ($ghInput !== '') {
                $gh = fetch_github_profile($ghInput, true);
                if (!$gh['ok']) {
                    set_flash('error', $gh['error']);
                    redirect('admin/users.php');
                }
                $ghId = $gh['github_id'];
                $ghUser = $gh['username'];
                $ghAvatar = $gh['avatar_url'];
                $ghProfile = $gh['profile_url'];
                $ghBio = $gh['bio'];
                $ghRepos = $gh['public_repos'];
                $ghLangs = !empty($gh['top_languages']) ? json_encode($gh['top_languages']) : null;
                $ghSynced = date('Y-m-d H:i:s');
            }

            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (nim_nip, name, email, password_hash, role, department, github_id, github_username, github_avatar_url, github_profile_url, github_bio, github_repos_count, github_top_languages, github_synced_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $nimNip, $name, $email, password_hash($password ?: '123456', PASSWORD_DEFAULT),
                    $role, $department, $ghId, $ghUser, $ghAvatar, $ghProfile, $ghBio, $ghRepos, $ghLangs, $ghSynced,
                ]);
                set_flash('success', 'Akun ' . $name . ' (' . role_label($role) . ') berhasil ditambahkan' . ($ghUser ? " & terhubung ke GitHub @{$ghUser}." : '.'));
            } catch (PDOException $e) {
                set_flash('error', 'Gagal menambah akun: NIM/NIP atau email sudah digunakan.');
            }
        }
        redirect('admin/users.php');
    }

    if ($action === 'update_user') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $nimNip = trim((string)($_POST['nim_nip'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $role = (string)($_POST['role'] ?? '');
        $department = trim((string)($_POST['department'] ?? ''));
        $ghInput = trim((string)($_POST['github_username'] ?? ''));
        $newPassword = trim((string)($_POST['new_password'] ?? ''));

        if ($targetId <= 0 || $nimNip === '' || $name === '' || $email === '' || !in_array($role, ['admin', 'dosen', 'asprak', 'praktikan'], true)) {
            set_flash('error', 'Lengkapi seluruh data edit akun dengan benar.');
            redirect('admin/users.php?edit_id=' . $targetId);
        }

        // Ambil data lama untuk cek apakah github_username berubah
        $oldStmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $oldStmt->execute([$targetId]);
        $oldUser = $oldStmt->fetch();
        if (!$oldUser) {
            set_flash('error', 'Akun tidak ditemukan.');
            redirect('admin/users.php');
        }

        // Cegah admin menurunkan role dirinya sendiri
        if ($targetId === (int)$user['id'] && $role !== 'admin') {
            set_flash('error', 'Anda tidak dapat mengubah role akun Admin yang sedang Anda gunakan.');
            redirect('admin/users.php?edit_id=' . $targetId);
        }

        $ghId = $oldUser['github_id'];
        $ghUser = $oldUser['github_username'];
        $ghAvatar = $oldUser['github_avatar_url'];
        $ghProfile = $oldUser['github_profile_url'];
        $ghBio = $oldUser['github_bio'];
        $ghRepos = $oldUser['github_repos_count'];
        $ghLangs = $oldUser['github_top_languages'];
        $ghSynced = $oldUser['github_synced_at'];

        if ($ghInput === '') {
            $ghId = $ghUser = $ghAvatar = $ghProfile = $ghBio = $ghRepos = $ghLangs = $ghSynced = null;
        } elseif (strtolower($ghInput) !== strtolower((string)$oldUser['github_username'])) {
            $gh = fetch_github_profile($ghInput, true);
            if (!$gh['ok']) {
                set_flash('error', $gh['error']);
                redirect('admin/users.php?edit_id=' . $targetId);
            }
            $ghId = $gh['github_id'];
            $ghUser = $gh['username'];
            $ghAvatar = $gh['avatar_url'];
            $ghProfile = $gh['profile_url'];
            $ghBio = $gh['bio'];
            $ghRepos = $gh['public_repos'];
            $ghLangs = !empty($gh['top_languages']) ? json_encode($gh['top_languages']) : null;
            $ghSynced = date('Y-m-d H:i:s');
        }

        try {
            if ($newPassword !== '') {
                if (strlen($newPassword) < 6) {
                    set_flash('error', t('profile_password_short'));
                    redirect('admin/users.php?edit_id=' . $targetId);
                }
                $stmt = $pdo->prepare(
                    'UPDATE users
                     SET nim_nip = ?, name = ?, email = ?, role = ?, department = ?, password_hash = ?,
                         github_id = ?, github_username = ?, github_avatar_url = ?, github_profile_url = ?,
                         github_bio = ?, github_repos_count = ?, github_top_languages = ?, github_synced_at = ?
                     WHERE id = ?'
                );
                $stmt->execute([
                    $nimNip, $name, $email, $role, $department, password_hash($newPassword, PASSWORD_DEFAULT),
                    $ghId, $ghUser, $ghAvatar, $ghProfile, $ghBio, $ghRepos, $ghLangs, $ghSynced, $targetId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE users
                     SET nim_nip = ?, name = ?, email = ?, role = ?, department = ?,
                         github_id = ?, github_username = ?, github_avatar_url = ?, github_profile_url = ?,
                         github_bio = ?, github_repos_count = ?, github_top_languages = ?, github_synced_at = ?
                     WHERE id = ?'
                );
                $stmt->execute([
                    $nimNip, $name, $email, $role, $department,
                    $ghId, $ghUser, $ghAvatar, $ghProfile, $ghBio, $ghRepos, $ghLangs, $ghSynced, $targetId,
                ]);
            }
            set_flash('success', t('users_updated', ['name' => $name]));
        } catch (PDOException $e) {
            set_flash('error', 'Gagal menyimpan perubahan: NIM/NIP atau email sudah digunakan akun lain.');
            redirect('admin/users.php?edit_id=' . $targetId);
        }
        redirect('admin/users.php');
    }

    if ($action === 'reset_password') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $newPw = trim((string)($_POST['reset_password'] ?? ''));
        if ($targetId > 0) {
            if (strlen($newPw) < 6) {
                set_flash('error', t('profile_password_short'));
            } else {
                $stmtName = $pdo->prepare('SELECT name FROM users WHERE id = ?');
                $stmtName->execute([$targetId]);
                $targetName = (string)$stmtName->fetchColumn();
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($newPw, PASSWORD_DEFAULT), $targetId]);
                set_flash('success', t('users_pw_reset_ok', ['name' => $targetName ?: '#' . $targetId]));
            }
        }
        redirect('admin/users.php');
    }

    if ($action === 'update_github') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $ghInput = trim((string)($_POST['github_username'] ?? ''));
        if ($targetId > 0) {
            if ($ghInput === '') {
                $pdo->prepare('UPDATE users SET github_id = NULL, github_username = NULL, github_avatar_url = NULL, github_profile_url = NULL, github_bio = NULL, github_repos_count = NULL, github_top_languages = NULL WHERE id = ?')->execute([$targetId]);
                set_flash('info', 'Koneksi GitHub akun tersebut dihapus.');
            } else {
                $gh = fetch_github_profile($ghInput, true);
                if (!$gh['ok']) {
                    set_flash('error', $gh['error']);
                } else {
                    $langsJson = !empty($gh['top_languages']) ? json_encode($gh['top_languages']) : null;
                    $pdo->prepare(
                        'UPDATE users SET github_id = COALESCE(?, github_id), github_username = ?, github_avatar_url = ?, github_profile_url = ?, github_bio = ?, github_repos_count = COALESCE(?, github_repos_count), github_top_languages = COALESCE(?, github_top_languages), github_synced_at = datetime("now", "localtime") WHERE id = ?'
                    )->execute([$gh['github_id'], $gh['username'], $gh['avatar_url'], $gh['profile_url'], $gh['bio'], $gh['public_repos'], $langsJson, $targetId]);
                    set_flash('success', "Profil & Top Languages GitHub @{$gh['username']} berhasil disinkronkan.");
                }
            }
        }
        redirect('admin/users.php');
    }

    if ($action === 'toggle_status') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        if ($targetId === (int)$user['id']) {
            set_flash('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        } elseif ($targetId > 0) {
            $pdo->prepare('UPDATE users SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ?')->execute([$targetId]);
            set_flash('success', 'Status akun berhasil diperbarui.');
        }
        redirect('admin/users.php');
    }
}

$editUser = null;
$editId = (int)($_GET['edit_id'] ?? 0);
if ($editId > 0) {
    $stEdit = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stEdit->execute([$editId]);
    $editUser = $stEdit->fetch() ?: null;
}

$filterRole = $_GET['role'] ?? 'all';
$params = [];
$sql = 'SELECT * FROM users';
if (in_array($filterRole, ['admin', 'dosen', 'asprak', 'praktikan'], true)) {
    $sql .= ' WHERE role = ?';
    $params[] = $filterRole;
}
$sql .= ' ORDER BY CASE role WHEN "admin" THEN 1 WHEN "dosen" THEN 2 WHEN "asprak" THEN 3 ELSE 4 END, name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

render_header(
    t('users_title'),
    $user,
    'admin/users.php',
    t('users_subtitle')
);
?>

<?php if ($editUser): ?>
<div class="card" style="border-color:var(--accent);box-shadow:var(--shadow-sm);">
    <div class="card-header" style="background:var(--accent-soft);">
        <div>
            <h3><?= e(t('users_edit_title')) ?> — <?= e($editUser['name']) ?></h3>
            <p><?= e(t('users_edit_sub')) ?></p>
        </div>
        <a href="<?= e(app_url('admin/users.php')) ?>" class="btn btn-outline btn-sm"><?= e(t('cancel')) ?></a>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_user">
            <input type="hidden" name="user_id" value="<?= (int)$editUser['id'] ?>">
            <div class="form-row-3">
                <div class="form-group">
                    <label>NIM / NPM / NIP</label>
                    <input type="text" name="nim_nip" value="<?= e($editUser['nim_nip']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Nama Lengkap</label>
                    <input type="text" name="name" value="<?= e($editUser['name']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" value="<?= e($editUser['email']) ?>" required>
                </div>
            </div>
            <div class="form-row-3">
                <div class="form-group">
                    <label>Peran (Role)</label>
                    <select name="role" required>
                        <option value="praktikan" <?= $editUser['role'] === 'praktikan' ? 'selected' : '' ?>><?= e(t('role_praktikan')) ?></option>
                        <option value="asprak" <?= $editUser['role'] === 'asprak' ? 'selected' : '' ?>><?= e(t('role_asprak')) ?></option>
                        <option value="dosen" <?= $editUser['role'] === 'dosen' ? 'selected' : '' ?>><?= e(t('role_dosen')) ?></option>
                        <option value="admin" <?= $editUser['role'] === 'admin' ? 'selected' : '' ?>><?= e(t('role_admin')) ?></option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Jurusan / Program Studi</label>
                    <input type="text" name="department" value="<?= e($editUser['department']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Username GitHub (<?= e(t('optional')) ?>)</label>
                    <input type="text" name="github_username" value="<?= e($editUser['github_username'] ?? '') ?>" placeholder="mis. kttsumantre">
                </div>
            </div>
            <div class="form-row-3">
                <div class="form-group">
                    <label><?= e(t('users_reset_pw')) ?> (<?= e(t('optional')) ?>)</label>
                    <input type="text" name="new_password" placeholder="Kosongkan jika tidak mengubah password">
                </div>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-accent"><?= e(t('save')) ?> Perubahan</button>
                <a href="<?= e(app_url('admin/users.php')) ?>" class="btn btn-outline"><?= e(t('cancel')) ?></a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('users_add_title')) ?></h3>
                <p><?= e(t('users_add_sub')) ?></p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_user">
                <div class="form-row">
                    <div class="form-group">
                        <label>NIM / NPM / NIP</label>
                        <input type="text" name="nim_nip" placeholder="e.g. 230101099 / ASP003" required>
                    </div>
                    <div class="form-group">
                        <label><?= e(l('Nama Lengkap', 'Full Name')) ?></label>
                        <input type="text" name="name" placeholder="<?= e(l('Nama lengkap pengguna', 'User full name')) ?>" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" placeholder="name@lab.ac.id" required>
                    </div>
                    <div class="form-group">
                        <label>Role</label>
                        <select name="role" required>
                            <option value="praktikan"><?= e(t('role_praktikan')) ?></option>
                            <option value="asprak"><?= e(t('role_asprak')) ?></option>
                            <option value="dosen"><?= e(t('role_dosen')) ?></option>
                            <option value="admin"><?= e(t('role_admin')) ?></option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label><?= e(l('Jurusan / Program Studi', 'Department / Major')) ?></label>
                        <input type="text" name="department" value="Teknik Informatika" required>
                    </div>
                    <div class="form-group">
                        <label>GitHub Username (<?= e(t('optional')) ?>)</label>
                        <input type="text" name="github_username" placeholder="e.g. kttsumantre">
                    </div>
                </div>
                <div class="form-group">
                    <label><?= e(l('Password Awal', 'Initial Password')) ?></label>
                    <input type="text" name="password" value="123456" required>
                </div>
                <button type="submit" class="btn btn-primary">+ <?= e(t('save')) ?></button>
            </form>
        </div>
    </div>

    <!-- Import Massal Akun CSV / Excel -->
    <div class="card">
        <div class="card-header">
            <div>
                <h3><?= e(t('users_import_title')) ?></h3>
                <p><?= e(t('users_import_desc')) ?></p>
            </div>
            <a href="?export=users_template" class="btn btn-outline btn-sm"><?= e(t('users_import_tpl')) ?></a>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="import_users_csv">
                <div class="form-group">
                    <label><?= e(t('users_import_file')) ?></label>
                    <input type="file" name="users_csv" accept=".csv,text/csv" required>
                    <div class="field-hint mono">nim, nama, email, role, jurusan, github_username, password</div>
                </div>
                <div class="form-group">
                    <label><?= e(t('users_import_default_pw')) ?></label>
                    <input type="text" name="default_password" placeholder="<?= e(l('Kosongkan untuk otomatis memakai NIM', 'Leave blank to use each user\'s NIM')) ?>">
                    <div class="field-hint"><?= e(t('users_import_default_pw_hint')) ?></div>
                </div>
                <div class="flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-accent"><?= render_svg_icon('upload') ?> <?= e(t('users_import_btn')) ?></button>
                    <a href="?export=users_template" class="btn btn-outline"><?= e(t('users_import_tpl')) ?></a>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(t('users_list_title')) ?> (<?= count($users) ?>)</h3>
            <p><?= e(t('users_list_sub')) ?></p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <?php foreach (['all' => t('all'), 'admin' => t('role_admin'), 'dosen' => t('role_dosen'), 'asprak' => t('role_asprak'), 'praktikan' => t('role_praktikan')] as $key => $label): ?>
                <a href="?role=<?= e($key) ?>" class="btn btn-sm <?= $filterRole === $key ? 'btn-primary' : 'btn-outline' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= e(l('Pengguna', 'User')) ?></th>
                    <th><?= e(l('Role & Jurusan', 'Role & Department')) ?></th>
                    <th>GitHub &amp; Top Languages</th>
                    <th><?= e(t('users_reset_pw')) ?></th>
                    <th><?= e(t('actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <div class="user-inline">
                                <?= render_avatar($u, 'avatar-sm') ?>
                                <div>
                                    <div class="font-bold"><?= e($u['name']) ?></div>
                                    <div class="text-xs text-muted"><span class="mono"><?= e($u['nim_nip']) ?></span> &bull; <?= e($u['email']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge badge-<?= e($u['role']) ?>"><?= e(role_label($u['role'])) ?></span>
                            <?= (int)$u['is_active'] === 1 ? '<span class="badge badge-success">' . e(t('active')) . '</span>' : '<span class="badge badge-danger">' . e(t('inactive')) . '</span>' ?>
                            <div class="text-xs text-muted mt-1"><?= e($u['department']) ?></div>
                        </td>
                        <td>
                            <form method="POST" class="flex items-center gap-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_github">
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <input type="text" name="github_username" value="<?= e($u['github_username'] ?? '') ?>" placeholder="username github" style="width:135px;padding:5px 8px;font-size:12px;">
                                <button type="submit" class="btn btn-outline btn-sm" title="Refresh Sync GitHub">Sync</button>
                            </form>
                            <?php if (!empty($u['github_top_languages'])): ?>
                                <div class="mt-1"><?= render_language_chips($u['github_top_languages']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="POST" class="flex items-center gap-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reset_password">
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <input type="text" name="reset_password" placeholder="Pass baru (≥6)" style="width:118px;padding:5px 8px;font-size:12px;" required minlength="6">
                                <button type="submit" class="btn btn-outline btn-sm">Reset</button>
                            </form>
                        </td>
                        <td>
                            <div class="flex gap-2 flex-wrap">
                                <a href="?edit_id=<?= (int)$u['id'] ?>&role=<?= e($filterRole) ?>" class="btn btn-accent btn-sm"><?= e(t('edit')) ?></a>
                                <?php if ($u['role'] === 'asprak'): ?>
                                    <a href="<?= e(app_url('portfolio.php?asprak_id=' . (int)$u['id'])) ?>" class="btn btn-outline btn-sm">Portofolio</a>
                                <?php endif; ?>
                                <?php if ((int)$u['id'] !== (int)$user['id']): ?>
                                    <form method="POST" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">
                                            <?= (int)$u['is_active'] === 1 ? 'Off' : 'On' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
