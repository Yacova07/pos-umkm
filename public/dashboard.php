<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/format.php';
require_once __DIR__ . '/../app/helpers/csrf.php';
require_once __DIR__ . '/../app/helpers/auth.php';

$user = require_auth();

$today = date('Y-m-d');
$stmtSummary = $pdo->prepare(
    'SELECT COUNT(*) AS tx_count, COALESCE(SUM(total_amount), 0) AS revenue
     FROM transactions
     WHERE DATE(created_at) = ?'
);
$stmtSummary->execute([$today]);
$summary = $stmtSummary->fetch();

$stmtProfit = $pdo->prepare(
    'SELECT COALESCE(SUM((ti.unit_price_snapshot - ti.cost_price_snapshot) * ti.qty), 0) AS gross_profit
     FROM transaction_items ti
     INNER JOIN transactions t ON t.id = ti.transaction_id
     WHERE DATE(t.created_at) = ?'
);
$stmtProfit->execute([$today]);
$grossProfit = (float) $stmtProfit->fetchColumn();

$lowStockProducts = $pdo->query(
    'SELECT id, sku, name, stock, min_stock, unit
     FROM products
     WHERE is_active = 1 AND stock <= min_stock
     ORDER BY stock ASC, name ASC
     LIMIT 10'
)->fetchAll();

$totalActiveProducts = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn();

$recentTransactions = $pdo->query(
    'SELECT t.invoice_no, t.total_amount, t.payment_method, t.created_at, u.name AS cashier_name
     FROM transactions t
     INNER JOIN users u ON u.id = t.user_id
     ORDER BY t.created_at DESC
     LIMIT 8'
)->fetchAll();

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
require __DIR__ . '/../app/views/layout_header.php';
?>

<section class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Omzet Hari Ini</div>
    <div class="kpi-value"><?= e(rupiah($summary['revenue'])) ?></div>
    <div class="kpi-note"><?= e((string) $summary['tx_count']) ?> transaksi</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Estimasi Laba Kotor</div>
    <div class="kpi-value kpi-success"><?= e(rupiah($grossProfit)) ?></div>
    <div class="kpi-note">Berdasarkan snapshot harga</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Produk Aktif</div>
    <div class="kpi-value"><?= e((string) $totalActiveProducts) ?></div>
    <div class="kpi-note">Siap dijual di POS</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Stok Menipis</div>
    <div class="kpi-value <?= count($lowStockProducts) > 0 ? 'kpi-danger' : '' ?>">
      <?= e((string) count($lowStockProducts)) ?>
    </div>
    <div class="kpi-note">Perlu restok segera</div>
  </div>
</section>

<div class="grid-2">
  <section class="card">
    <div class="card-header">
      <h2>Peringatan Stok Menipis</h2>
      <a class="btn btn-outline btn-sm" href="stock.php">Kelola Stok</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>SKU</th>
            <th>Produk</th>
            <th class="text-right">Stok</th>
            <th class="text-right">Min</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$lowStockProducts): ?>
            <tr><td colspan="4" class="empty-cell">Semua stok produk aman.</td></tr>
          <?php else: ?>
            <?php foreach ($lowStockProducts as $p): ?>
              <tr>
                <td><code><?= e($p['sku']) ?></code></td>
                <td><?= e($p['name']) ?></td>
                <td class="text-right"><span class="badge badge-danger"><?= e((string) $p['stock']) ?> <?= e($p['unit']) ?></span></td>
                <td class="text-right"><?= e((string) $p['min_stock']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <h2>Transaksi Terbaru</h2>
      <a class="btn btn-outline btn-sm" href="reports.php">Lihat Laporan</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Invoice</th>
            <th>Kasir</th>
            <th>Metode</th>
            <th class="text-right">Total</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$recentTransactions): ?>
            <tr><td colspan="4" class="empty-cell">Belum ada transaksi tercatat.</td></tr>
          <?php else: ?>
            <?php foreach ($recentTransactions as $tx): ?>
              <tr>
                <td><strong><?= e($tx['invoice_no']) ?></strong><br><small class="muted"><?= e($tx['created_at']) ?></small></td>
                <td><?= e($tx['cashier_name']) ?></td>
                <td><span class="badge badge-info"><?= e($tx['payment_method']) ?></span></td>
                <td class="text-right"><?= e(rupiah($tx['total_amount'])) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php require __DIR__ . '/../app/views/layout_footer.php'; ?>
