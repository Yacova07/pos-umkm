<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/format.php';
require_once __DIR__ . '/../app/helpers/csrf.php';
require_once __DIR__ . '/../app/helpers/auth.php';

$user = require_auth();

$startDate = (string) ($_GET['start'] ?? date('Y-m-01'));
$endDate = (string) ($_GET['end'] ?? date('Y-m-d'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
    $startDate = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $endDate = date('Y-m-d');
}

$startDateTime = $startDate . ' 00:00:00';
$endDateTime = $endDate . ' 23:59:59';

$stmtTx = $pdo->prepare(
    'SELECT t.id, t.invoice_no, t.total_amount, t.payment_method, t.paid_amount, t.change_amount, t.created_at,
            u.name AS cashier_name,
            COALESCE((
              SELECT SUM((ti.unit_price_snapshot - ti.cost_price_snapshot) * ti.qty)
              FROM transaction_items ti
              WHERE ti.transaction_id = t.id
            ), 0) AS tx_profit
     FROM transactions t
     INNER JOIN users u ON u.id = t.user_id
     WHERE t.created_at BETWEEN ? AND ?
     ORDER BY t.created_at DESC'
);
$stmtTx->execute([$startDateTime, $endDateTime]);
$transactions = $stmtTx->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-pos-' . $startDate . '-sd-' . $endDate . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Invoice', 'Waktu', 'Kasir', 'Metode', 'Total', 'Dibayar', 'Kembalian', 'Laba Kotor']);
    foreach ($transactions as $row) {
        fputcsv($out, [
            csv_safe($row['invoice_no']),
            csv_safe($row['created_at']),
            csv_safe($row['cashier_name']),
            csv_safe($row['payment_method']),
            number_format((float) $row['total_amount'], 2, '.', ''),
            number_format((float) $row['paid_amount'], 2, '.', ''),
            number_format((float) $row['change_amount'], 2, '.', ''),
            number_format((float) $row['tx_profit'], 2, '.', ''),
        ]);
    }
    fclose($out);
    exit;
}

$totalRevenue = 0.0;
$totalProfit = 0.0;
foreach ($transactions as $tx) {
    $totalRevenue += (float) $tx['total_amount'];
    $totalProfit += (float) $tx['tx_profit'];
}

$stmtTop = $pdo->prepare(
    'SELECT p.sku, p.name, p.unit, SUM(ti.qty) AS total_qty, SUM(ti.subtotal) AS total_sales
     FROM transaction_items ti
     INNER JOIN transactions t ON t.id = ti.transaction_id
     INNER JOIN products p ON p.id = ti.product_id
     WHERE t.created_at BETWEEN ? AND ?
     GROUP BY p.id, p.sku, p.name, p.unit
     ORDER BY total_qty DESC
     LIMIT 10'
);
$stmtTop->execute([$startDateTime, $endDateTime]);
$topProducts = $stmtTop->fetchAll();

$pageTitle = 'Laporan Penjualan';
$activePage = 'reports';
require __DIR__ . '/../app/views/layout_header.php';
?>

<section class="card">
  <form method="get" class="filter-bar">
    <label class="field">
      <span>Dari Tanggal</span>
      <input type="date" name="start" value="<?= e($startDate) ?>">
    </label>
    <label class="field">
      <span>Sampai Tanggal</span>
      <input type="date" name="end" value="<?= e($endDate) ?>">
    </label>
    <div class="filter-actions">
      <button type="submit" class="btn btn-primary">Tampilkan</button>
      <a class="btn btn-outline" href="reports.php?start=<?= e(urlencode($startDate)) ?>&amp;end=<?= e(urlencode($endDate)) ?>&amp;export=csv">
        Export CSV
      </a>
    </div>
  </form>
</section>

<section class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Jumlah Transaksi</div>
    <div class="kpi-value"><?= e((string) count($transactions)) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Total Omzet</div>
    <div class="kpi-value"><?= e(rupiah($totalRevenue)) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Total Laba Kotor</div>
    <div class="kpi-value kpi-success"><?= e(rupiah($totalProfit)) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Rata-rata per Nota</div>
    <div class="kpi-value"><?= e(rupiah(count($transactions) > 0 ? $totalRevenue / count($transactions) : 0)) ?></div>
  </div>
</section>

<div class="grid-2">
  <section class="card">
    <div class="card-header"><h2>Produk Terlaris</h2></div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Produk</th>
            <th class="text-right">Terjual</th>
            <th class="text-right">Penjualan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$topProducts): ?>
            <tr><td colspan="3" class="empty-cell">Belum ada data pada rentang tanggal ini.</td></tr>
          <?php else: ?>
            <?php foreach ($topProducts as $tp): ?>
              <tr>
                <td><code><?= e($tp['sku']) ?></code> <?= e($tp['name']) ?></td>
                <td class="text-right"><?= e((string) $tp['total_qty']) ?> <?= e($tp['unit']) ?></td>
                <td class="text-right"><?= e(rupiah($tp['total_sales'])) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="card-header"><h2>Rincian Transaksi</h2></div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Invoice</th>
            <th>Kasir</th>
            <th>Metode</th>
            <th class="text-right">Total</th>
            <th class="text-right">Laba</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$transactions): ?>
            <tr><td colspan="5" class="empty-cell">Tidak ada transaksi.</td></tr>
          <?php else: ?>
            <?php foreach ($transactions as $tx): ?>
              <tr>
                <td><strong><?= e($tx['invoice_no']) ?></strong><br><small class="muted"><?= e($tx['created_at']) ?></small></td>
                <td><?= e($tx['cashier_name']) ?></td>
                <td><span class="badge badge-info"><?= e($tx['payment_method']) ?></span></td>
                <td class="text-right"><?= e(rupiah($tx['total_amount'])) ?></td>
                <td class="text-right"><?= e(rupiah($tx['tx_profit'])) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php require __DIR__ . '/../app/views/layout_footer.php'; ?>
