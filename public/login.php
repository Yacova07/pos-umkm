<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/format.php';
require_once __DIR__ . '/../app/helpers/csrf.php';
require_once __DIR__ . '/../app/helpers/auth.php';

start_secure_session();

if (current_user() !== null) {
    redirect('dashboard.php');
}

$userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($userCount === 0) {
    redirect('setup.php');
}

$error = '';
$flash = get_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Token keamanan tidak valid. Silakan coba lagi.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Username dan kata sandi wajib diisi.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, name, username, password_hash, role, is_active FROM users WHERE username = ? LIMIT 1'
            );
            $stmt->execute([$username]);
            $userRow = $stmt->fetch();

            if (!$userRow || !(int) $userRow['is_active'] || !password_verify($password, $userRow['password_hash'])) {
                $error = 'Username atau kata sandi salah, atau akun tidak aktif.';
            } else {
                login_user($userRow);
                set_flash('success', 'Selamat datang, ' . $userRow['name'] . '.');
                redirect($userRow['role'] === 'kasir' ? 'pos.php' : 'dashboard.php');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — POS UMKM</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
  <div class="auth-card">
    <div class="brand-badge auth-badge">PM</div>
    <h1 class="auth-title">MIS &amp; POS UMKM</h1>
    <p class="auth-sub">Masuk untuk mengelola inventaris dan transaksi kasir.</p>

    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="form-stack" autocomplete="off">
      <?= csrf_field() ?>
      <label class="field">
        <span>Username</span>
        <input type="text" name="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>">
      </label>
      <label class="field">
        <span>Kata Sandi</span>
        <input type="password" name="password" required>
      </label>
      <button type="submit" class="btn btn-primary btn-block">Masuk</button>
    </form>
  </div>
</body>
</html>
