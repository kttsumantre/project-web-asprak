<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = require_role('admin');
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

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
            $ghUser = null;
            $ghAvatar = null;
            $ghProfile = null;
            $ghBio = null;
            $ghRepos = null;
            $ghSynced = null;

            if ($ghInput !== '') {
                $gh = fetch_github_profile($ghInput);
                if (!$gh['ok']) {
                    set_flash('error', $gh['error']);
                    redirect('admin/users.php');
                }
                $ghUser = $gh['username'];
                $ghAvatar = $gh['avatar_url'];
                $ghProfile = $gh['profile_url'];
                $ghBio = $gh['bio'];
                $ghRepos = $gh['public_repos'];
                $ghSynced = date('Y-m-d H:i:s');
            }

            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (nim_nip, name, email, password_hash, role, department, github_username, github_avatar_url, github_profile_url, github_bio, github_repos_count, github_synced_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $nimNip, $name, $email, password_hash($password ?: '123456', PASSWORD_DEFAULT),
                    $role, $department, $ghUser, $ghAvatar, $ghProfile, $ghBio, $ghRepos, $ghSynced,
                ]);
                set_flash('success', 'Akun ' . $name . ' (' . role_label($role) . ') berhasil ditambahkan' . ($ghUser ? " & terhubung ke GitHub @{$ghUser}." : '.'));
            } catch (PDOException $e) {
                set_flash('error', 'Gagal menambah akun: NIM/NIP atau email sudah digunakan.');
            }
        }
        redirect('admin/users.php');
    }

    if ($action === 'update_github') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $ghInput = trim((string)($_POST['github_username'] ?? ''));
        if ($targetId > 0) {
            if ($ghInput === '') {
                $pdo->prepare('UPDATE users SET github_username = NULL, github_avatar_url = NULL, github_profile_url = NULL, github_bio = NULL, github_repos_count = NULL WHERE id = ?')->execute([$targetId]);
                set_flash('info', 'Koneksi GitHub akun tersebut dihapus.');
            } else {
                $gh = fetch_github_profile($ghInput);
                if (!$gh['ok']) {
                    set_flash('error', $gh['error']);
                } else {
                    $pdo->prepare(
                        'UPDATE users SET github_username = ?, github_avatar_url = ?, github_profile_url = ?, github_bio = ?, github_repos_count = ?, github_synced_at = datetime("now", "localtime") WHERE id = ?'
                    )->execute([$gh['username'], $gh['avatar_url'], $gh['profile_url'], $gh['bio'], $gh['public_repos'], $targetId]);
                    set_flash('success', "Profil GitHub @{$gh['username']} berhasil disinkronkan.");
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
    'Manajemen Akun & GitHub Pengguna',
    $user,
    'admin/users.php',
    'Tambahkan akun 4 role sekaligus menautkan username GitHub untuk sinkronisasi foto profil otomatis.'
);
?>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Tambah Akun Baru</h3>
            <p>Isi username GitHub (opsional) khususnya untuk Asprak &amp; Praktikan agar foto profil langsung terhubung.</p>
        </div>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_user">
            <div class="form-row-3">
                <div class="form-group">
                    <label>NIM / NIP</label>
                    <input type="text" name="nim_nip" placeholder="mis. 230101099 / ASP003" required>
                </div>
                <div class="form-group">
                    <label>Nama Lengkap</label>
                    <input type="text" name="name" placeholder="Nama lengkap pengguna" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" placeholder="nama@lab.ac.id" required>
                </div>
            </div>
            <div class="form-row-3">
                <div class="form-group">
                    <label>Peran (Role)</label>
                    <select name="role" required>
                        <option value="praktikan">Praktikan (Mahasiswa)</option>
                        <option value="asprak">Asprak / Aslab</option>
                        <option value="dosen">Dosen Pengampu</option>
                        <option value="admin">Admin Lab</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Program Studi / Unit</label>
                    <input type="text" name="department" value="Teknik Informatika" required>
                </div>
                <div class="form-group">
                    <label>Username GitHub (Opsional)</label>
                    <input type="text" name="github_username" placeholder="mis. kttsumantre">
                </div>
            </div>
            <div class="form-row-3">
                <div class="form-group">
                    <label>Password Awal</label>
                    <input type="text" name="password" value="123456" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">+ Simpan Akun</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Daftar Akun Terdaftar (<?= count($users) ?>)</h3>
            <p>Admin dapat mengatur atau menyinkronkan username GitHub tiap pengguna langsung dari tabel.</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <?php foreach (['all' => 'Semua', 'admin' => 'Admin', 'dosen' => 'Dosen', 'asprak' => 'Asprak', 'praktikan' => 'Praktikan'] as $key => $label): ?>
                <a href="?role=<?= e($key) ?>" class="btn btn-sm <?= $filterRole === $key ? 'btn-primary' : 'btn-outline' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Pengguna</th>
                    <th>Role &amp; Prodi</th>
                    <th>Akun GitHub</th>
                    <th>Status</th>
                    <th>Aksi</th>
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
                            <div class="text-xs text-muted mt-1"><?= e($u['department']) ?></div>
                        </td>
                        <td>
                            <form method="POST" class="flex items-center gap-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_github">
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <input type="text" name="github_username" value="<?= e($u['github_username'] ?? '') ?>" placeholder="username github" style="width:145px;padding:5px 8px;font-size:12px;">
                                <button type="submit" class="btn btn-outline btn-sm">Sync</button>
                            </form>
                        </td>
                        <td>
                            <?= (int)$u['is_active'] === 1 ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-danger">Nonaktif</span>' ?>
                        </td>
                        <td>
                            <?php if ((int)$u['id'] !== (int)$user['id']): ?>
                                <form method="POST" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">
                                        <?= (int)$u['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="text-xs text-muted">Akun Anda</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
