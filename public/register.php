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
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                // Selalu set role 'kasir' agar pendaftar tidak otomatis menjadi admin
                $stmt = $pdo->prepare(
                    'INSERT INTO users (name, username, password_hash, role, is_active) VALUES (?, ?, ?, "kasir", 1)'
                );
                $stmt->execute([$name, $username, $hash]);
                set_flash('success', 'Akun berhasil dibuat. Silakan login.');
                redirect('login.php');
            } catch (PDOException $e) {
                $error = $e->getCode() === '23000'
                    ? 'Username sudah digunakan. Pilih username lain.'
                    : 'Gagal membuat akun. Coba lagi.';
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
  <title>Daftar Akun — POS UMKM</title>
  <link rel="stylesheet" href="assets/css/style.css?v=2">
  <link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#0f766e">
</head>
<body class="auth-body">
  <div class="auth-card">
    <div class="brand-badge auth-badge">PM</div>
    <h1 class="auth-title">Daftar Akun Baru</h1>
    <p class="auth-sub">Buat akun kasir untuk mengakses aplikasi.</p>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="form-stack" autocomplete="off">
      <?= csrf_field() ?>
      <label class="field">
        <span>Nama Lengkap</span>
        <input type="text" name="name" required value="<?= e($_POST['name'] ?? '') ?>">
      </label>
      <label class="field">
        <span>Username</span>
        <input type="text" name="username" required value="<?= e($_POST['username'] ?? '') ?>">
      </label>
      <label class="field">
        <span>Kata Sandi (min. 6 karakter)</span>
        <div class="password-wrap">
          <input type="password" name="password" required minlength="6">
          <button type="button" class="toggle-password" aria-label="Tampilkan kata sandi" aria-pressed="false">
            <svg class="eye-open" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="eye-closed hidden" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>
          </button>
        </div>
      </label>
      <label class="field">
        <span>Ulangi Kata Sandi</span>
        <div class="password-wrap">
          <input type="password" name="password_confirm" required minlength="6">
          <button type="button" class="toggle-password" aria-label="Tampilkan kata sandi" aria-pressed="false">
            <svg class="eye-open" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="eye-closed hidden" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>
          </button>
        </div>
      </label>
      <button type="submit" class="btn btn-primary btn-block">Daftar</button>
    </form>

    <p class="auth-sub" style="margin-top: 16px; margin-bottom: 0;">
      Sudah punya akun? <a href="login.php">Masuk di sini</a>
    </p>
  </div>
  <script src="assets/js/auth.js" defer></script>
</body>
</html>