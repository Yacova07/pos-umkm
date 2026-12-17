<?php
declare(strict_types=1);
$pageTitle = $pageTitle ?? 'MIS Inventaris & POS UMKM';
$activePage = $activePage ?? '';
$user = current_user();
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — POS UMKM</title>
  <link rel="stylesheet" href="assets/css/style.css?v=3">
  <link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#0f766e">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <div class="brand">
      <div class="brand-badge">PM</div>
      <div>
        <div class="brand-title">POS UMKM</div>
        <div class="brand-sub">MIS &amp; Inventaris</div>
      </div>
    </div>
    <nav class="nav-list">
      <a class="nav-link <?= $activePage === 'dashboard' ? 'active' : '' ?>" href="dashboard.php">Dashboard</a>
      <a class="nav-link <?= $activePage === 'pos' ? 'active' : '' ?>" href="pos.php">Kasir POS</a>
      <a class="nav-link <?= $activePage === 'products' ? 'active' : '' ?>" href="products.php">Produk</a>
      <a class="nav-link <?= $activePage === 'stock' ? 'active' : '' ?>" href="stock.php">Stok &amp; Riwayat</a>
      <a class="nav-link <?= $activePage === 'reports' ? 'active' : '' ?>" href="reports.php">Laporan</a>
      <?php if ($user && $user['role'] === 'admin'): ?>
        <a class="nav-link <?= $activePage === 'users' ? 'active' : '' ?>" href="users.php">Pengguna</a>
      <?php endif; ?>
    </nav>
    <div class="sidebar-footer">
      <?php if ($user): ?>
        <div class="user-info">
          <div class="user-name"><?= e($user['name']) ?></div>
          <div class="user-role"><?= e(strtoupper($user['role'])) ?></div>
        </div>
        <a class="btn btn-outline btn-sm btn-block" href="logout.php">Keluar</a>
      <?php endif; ?>
    </div>
  </aside>

  <main class="main-content">
    <header class="topbar">
      <div>
        <h1 class="page-heading"><?= e($pageTitle) ?></h1>
      </div>
      <div class="topbar-meta">
        <span class="topbar-date"><?= e(date('d M Y')) ?></span>
        <?php if ($user): ?>
          <div class="topbar-user">
            <div class="topbar-user-text">
              <strong><?= e($user['name']) ?></strong>
              <small><?= e(strtoupper($user['role'])) ?></small>
            </div>
            <a class="btn btn-outline btn-sm" href="logout.php">Keluar</a>
          </div>
        <?php endif; ?>
      </div>
    </header>

    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>">
        <?= e($flash['message']) ?>
      </div>
    <?php endif; ?>
