<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/format.php';
require_once __DIR__ . '/../app/helpers/csrf.php';
require_once __DIR__ . '/../app/helpers/auth.php';

$user = require_auth();
$isAdmin = $user['role'] === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        set_flash('error', 'Hanya admin yang dapat melakukan penyesuaian stok.');
        redirect('stock.php');
    }
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('stock.php');
    }

    $productId = (int) ($_POST['product_id'] ?? 0);
    $type = (string) ($_POST['type'] ?? 'IN');
    $qty = (int) ($_POST['qty'] ?? 0);
    $note = trim((string) ($_POST['note'] ?? ''));

    try {
        if ($productId <= 0 || !in_array($type, ['IN', 'ADJUST'], true)) {
            throw new RuntimeException('Parameter stok tidak valid.');
        }

        $pdo->beginTransaction();
        $stmtProd = $pdo->prepare('SELECT id, name, stock FROM products WHERE id = ? FOR UPDATE');
        $stmtProd->execute([$productId]);
        $prod = $stmtProd->fetch();
        if (!$prod) {
            throw new RuntimeException('Produk tidak ditemukan.');
        }

        if ($type === 'IN') {
            if ($qty <= 0) {
                throw new RuntimeException('Jumlah stok masuk harus lebih dari 0.');
            }
            $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?')->execute([$qty, $productId]);
            $pdo->prepare(
                'INSERT INTO stock_movements (product_id, user_id, type, qty, reference_type, note)
                 VALUES (?, ?, "IN", ?, "PURCHASE", ?)'
            )->execute([$productId, $user['id'], $qty, $note !== '' ? $note : 'Pembelian / restok barang']);
            set_flash('success', 'Stok "' . $prod['name'] . '" bertambah +' . $qty . '.');
        } else {
            // ADJUST: nilai $qty adalah stok fisik hasil opname
            if ($qty < 0) {
                throw new RuntimeException('Stok fisik opname tidak boleh negatif.');
            }
            $diff = $qty - (int) $prod['stock'];
            $pdo->prepare('UPDATE products SET stock = ? WHERE id = ?')->execute([$qty, $productId]);
            $pdo->prepare(
                'INSERT INTO stock_movements (product_id, user_id, type, qty, reference_type, note)
                 VALUES (?, ?, "ADJUST", ?, "STOCK_OPNAME", ?)'
            )->execute([
                $productId,
                $user['id'],
                $diff,
                $note !== '' ? $note : 'Stock opname (dari ' . $prod['stock'] . ' ke ' . $qty . ')',
            ]);
            set_flash('success', 'Stock opname "' . $prod['name'] . '" disimpan (selisih ' . $diff . ').');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', $e->getMessage());
    }

    redirect('stock.php');
}

$products = $pdo->query('SELECT id, sku, name, stock, unit FROM products WHERE is_active = 1 ORDER BY name ASC')->fetchAll();

$movements = $pdo->query(
    'SELECT sm.created_at, sm.type, sm.qty, sm.reference_type, sm.note,
            p.sku, p.name AS product_name, p.unit,
            COALESCE(u.name, "Sistem") AS user_name
     FROM stock_movements sm
     INNER JOIN products p ON p.id = sm.product_id
     LEFT JOIN users u ON u.id = sm.user_id
     ORDER BY sm.created_at DESC, sm.id DESC
     LIMIT 100'
)->fetchAll();

$pageTitle = 'Stok & Riwayat';
$activePage = 'stock';
require __DIR__ . '/../app/views/layout_header.php';
?>

<?php if ($isAdmin): ?>
<section class="card">
  <div class="card-header"><h2>Stok Masuk / Stock Opname</h2></div>
  <form method="post" class="form-grid">
    <?= csrf_field() ?>
    <label class="field field-span2">
      <span>Pilih Produk</span>
      <select name="product_id" required>
        <?php foreach ($products as $p): ?>
          <option value="<?= e((string) $p['id']) ?>">
            [<?= e($p['sku']) ?>] <?= e($p['name']) ?> (Stok saat ini: <?= e((string) $p['stock']) ?> <?= e($p['unit']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="field">
      <span>Jenis Perubahan</span>
      <select name="type" required>
        <option value="IN">Stok Masuk (+ Tambah)</option>
        <option value="ADJUST">Stock Opname (= Set Stok Fisik)</option>
      </select>
    </label>
    <label class="field">
      <span>Jumlah / Stok Fisik</span>
      <input type="number" name="qty" min="0" required value="1">
    </label>
    <label class="field field-span2">
      <span>Catatan / Keterangan</span>
      <input type="text" name="note" maxlength="255" placeholder="Misal: Pembelian dari Supplier A, atau Opname bulanan">
    </label>
    <div class="field field-span2">
      <button type="submit" class="btn btn-primary">Simpan Perubahan Stok</button>
    </div>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <div class="card-header"><h2>Riwayat Pergerakan Stok (100 Terbaru)</h2></div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Waktu</th>
          <th>Produk</th>
          <th>Jenis</th>
          <th class="text-right">Qty</th>
          <th>Referensi</th>
          <th>Pelaku</th>
          <th>Catatan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$movements): ?>
          <tr><td colspan="7" class="empty-cell">Belum ada riwayat pergerakan stok.</td></tr>
        <?php else: ?>
          <?php foreach ($movements as $m): ?>
            <tr>
              <td><small><?= e($m['created_at']) ?></small></td>
              <td><code><?= e($m['sku']) ?></code> <?= e($m['product_name']) ?></td>
              <td>
                <?php
                $badgeClass = $m['type'] === 'IN' ? 'badge-success' : ($m['type'] === 'OUT' ? 'badge-danger' : 'badge-warning');
                ?>
                <span class="badge <?= e($badgeClass) ?>"><?= e($m['type']) ?></span>
              </td>
              <td class="text-right"><?= e((string) $m['qty']) ?> <?= e($m['unit']) ?></td>
              <td><?= e($m['reference_type']) ?></td>
              <td><?= e($m['user_name']) ?></td>
              <td><?= e($m['note'] ?? '-') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require __DIR__ . '/../app/views/layout_footer.php'; ?>
