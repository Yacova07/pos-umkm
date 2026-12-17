<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/format.php';
require_once __DIR__ . '/../app/helpers/csrf.php';
require_once __DIR__ . '/../app/helpers/auth.php';

start_secure_session();

$userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($userCount > 0) {
    http_response_code(403);
    exit('Setup sudah dikunci karena akun pengguna sudah tersedia. <a href="login.php">Ke halaman login</a>');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman.';
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if ($name === '' || $username === '' || $password === '') {
            $error = 'Semua kolom wajib diisi.';
        } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,30}$/', $username)) {
            $error = 'Username hanya boleh huruf, angka, titik, strip, atau garis bawah (3-30 karakter).';
        } elseif (strlen($password) < 6) {
            $error = 'Kata sandi minimal 6 karakter.';
        } elseif ($password !== $confirm) {
            $error = 'Konfirmasi kata sandi tidak cocok.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (name, username, password_hash, role, is_active) VALUES (?, ?, ?, "admin", 1)'
            );
            $stmt->execute([$name, $username, $hash]);
            set_flash('success', 'Akun admin berhasil dibuat. Silakan login.');
            redirect('login.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Setup Admin Pertama — POS UMKM</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
  <div class="auth-card">
    <div class="brand-badge auth-badge">PM</div>
    <h1 class="auth-title">Setup Admin Pertama</h1>
    <p class="auth-sub">Buat akun pemilik/admin pertama untuk mengunci instalasi ini.</p>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <label class="field">
        <span>Nama Lengkap</span>
        <input type="text" name="name" required value="<?= e($_POST['name'] ?? 'Pemilik Toko') ?>">
      </label>
      <label class="field">
        <span>Username</span>
        <input type="text" name="username" required value="<?= e($_POST['username'] ?? 'admin') ?>">
      </label>
      <label class="field">
        <span>Kata Sandi (min. 6 karakter)</span>
        <input type="password" name="password" required minlength="6">
      </label>
      <label class="field">
        <span>Ulangi Kata Sandi</span>
        <input type="password" name="password_confirm" required minlength="6">
      </label>
      <button type="submit" class="btn btn-primary btn-block">Buat Akun Admin</button>
    </form>
  </div>
</body>
</html>
