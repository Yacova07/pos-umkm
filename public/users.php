<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/format.php';
require_once __DIR__ . '/../app/helpers/csrf.php';
require_once __DIR__ . '/../app/helpers/auth.php';

$user = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('users.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create_user') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $role = (string) ($_POST['role'] ?? 'kasir');

            if ($name === '' || $username === '' || strlen($password) < 6 || !in_array($role, ['admin', 'kasir'], true)) {
                throw new RuntimeException('Isi nama, username, role valid, dan kata sandi min. 6 karakter.');
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare(
                'INSERT INTO users (name, username, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)'
            )->execute([$name, $username, $hash, $role]);
            set_flash('success', 'Pengguna "' . $name . '" berhasil dibuat.');
        } elseif ($action === 'toggle_active') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id === $user['id']) {
                throw new RuntimeException('Tidak dapat menonaktifkan akun sendiri yang sedang login.');
            }
            $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
            set_flash('success', 'Status pengguna diperbarui.');
        }
    } catch (Throwable $e) {
        $msg = $e instanceof PDOException && $e->getCode() === '23000'
            ? 'Username sudah digunakan.'
            : $e->getMessage();
        set_flash('error', $msg);
    }

    redirect('users.php');
}

$users = $pdo->query('SELECT id, name, username, role, is_active, created_at FROM users ORDER BY created_at DESC')->fetchAll();

$pageTitle = 'Manajemen Pengguna';
$activePage = 'users';
require __DIR__ . '/../app/views/layout_header.php';
?>

<div class="grid-2">
  <section class="card">
    <div class="card-header"><h2>Tambah Pengguna Baru</h2></div>
    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_user">
      <label class="field">
        <span>Nama Lengkap</span>
        <input type="text" name="name" required>
      </label>
      <label class="field">
        <span>Username</span>
        <input type="text" name="username" required pattern="[a-zA-Z0-9_.-]{3,30}">
      </label>
      <label class="field">
        <span>Kata Sandi (min. 6 karakter)</span>
        <input type="password" name="password" required minlength="6">
      </label>
      <label class="field">
        <span>Peran (Role)</span>
        <select name="role">
          <option value="kasir">Kasir</option>
          <option value="admin">Admin</option>
        </select>
      </label>
      <button type="submit" class="btn btn-primary">Tambah Pengguna</button>
    </form>
  </section>

  <section class="card">
    <div class="card-header"><h2>Daftar Pengguna</h2></div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Nama</th>
            <th>Username</th>
            <th>Role</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td><?= e($u['name']) ?></td>
              <td><code><?= e($u['username']) ?></code></td>
              <td><span class="badge <?= $u['role'] === 'admin' ? 'badge-warning' : 'badge-info' ?>"><?= e(strtoupper($u['role'])) ?></span></td>
              <td><span class="badge <?= (int) $u['is_active'] ? 'badge-success' : 'badge-muted' ?>"><?= (int) $u['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
              <td>
                <?php if ((int) $u['id'] !== $user['id']): ?>
                  <form method="post" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="id" value="<?= e((string) $u['id']) ?>">
                    <button type="submit" class="btn btn-outline btn-sm">
                      <?= (int) $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                    </button>
                  </form>
                <?php else: ?>
                  <small class="muted">Sedang login</small>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php require __DIR__ . '/../app/views/layout_footer.php'; ?>
