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
  <link rel="stylesheet" href="assets/css/style.css?v=2">
  <link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#0f766e">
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
        <div class="password-wrap">
          <input type="password" name="password" id="passwordInput" required>
          <button
            type="button"
            class="toggle-password"
            id="togglePassword"
            aria-label="Tampilkan kata sandi"
            aria-pressed="false"
            title="Lihat / Sembunyikan Kata Sandi"
          >
            <!-- Ikon Mata (Lihat) -->
            <svg id="eyeOpenIcon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/>
              <circle cx="12" cy="12" r="3"/>
            </svg>
            <!-- Ikon Mata Dicoret (Sembunyikan) -->
            <svg id="eyeClosedIcon" class="hidden" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
              <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
              <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
              <line x1="2" x2="22" y1="2" y2="22"/>
            </svg>
          </button>
        </div>
      </label>
      <button type="submit" class="btn btn-primary btn-block">Masuk</button>
    </form>
    <p class="auth-sub" style="margin-top: 16px; margin-bottom: 0;">
      Belum punya akun? <a href="register.php">Daftar sekarang</a>
    </p>
  </div>
  <script>
    (() => {
      const input = document.getElementById('passwordInput');
      const btn = document.getElementById('togglePassword');
      const eyeOpen = document.getElementById('eyeOpenIcon');
      const eyeClosed = document.getElementById('eyeClosedIcon');

      btn.addEventListener('click', () => {
        const isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';
        btn.setAttribute('aria-pressed', String(isHidden));
        btn.setAttribute('aria-label', isHidden ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        eyeOpen.classList.toggle('hidden', isHidden);
        eyeClosed.classList.toggle('hidden', !isHidden);
      });
    })();
  </script>
</body>
</html>
