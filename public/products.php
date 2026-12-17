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
        set_flash('error', 'Hanya admin yang dapat mengubah data produk.');
        redirect('products.php');
    }
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('products.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'add_category') {
            $catName = trim((string) ($_POST['category_name'] ?? ''));
            if ($catName === '') {
                throw new RuntimeException('Nama kategori wajib diisi.');
            }
            $stmt = $pdo->prepare('INSERT INTO categories (name) VALUES (?)');
            $stmt->execute([$catName]);
            set_flash('success', 'Kategori "' . $catName . '" ditambahkan.');
        } elseif ($action === 'create_product') {
            $sku = strtoupper(trim((string) ($_POST['sku'] ?? '')));
            $name = trim((string) ($_POST['name'] ?? ''));
            $categoryId = $_POST['category_id'] !== '' ? (int) $_POST['category_id'] : null;
            $unit = trim((string) ($_POST['unit'] ?? 'pcs'));
            $costPrice = (float) ($_POST['cost_price'] ?? 0);
            $sellPrice = (float) ($_POST['sell_price'] ?? 0);
            $stock = (int) ($_POST['stock'] ?? 0);
            $minStock = (int) ($_POST['min_stock'] ?? 5);

            if ($sku === '' || $name === '' || $costPrice < 0 || $sellPrice < 0 || $stock < 0 || $minStock < 0) {
                throw new RuntimeException('Periksa kembali isian produk (SKU, nama, harga, dan stok tidak boleh negatif).');
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO products (category_id, sku, name, unit, cost_price, sell_price, stock, min_stock)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$categoryId, $sku, $name, $unit !== '' ? $unit : 'pcs', $costPrice, $sellPrice, $stock, $minStock]);
            $newProductId = (int) $pdo->lastInsertId();

            if ($stock > 0) {
                $stmtMove = $pdo->prepare(
                    'INSERT INTO stock_movements (product_id, user_id, type, qty, reference_type, note)
                     VALUES (?, ?, "IN", ?, "INITIAL", "Stok awal produk baru")'
                );
                $stmtMove->execute([$newProductId, $user['id'], $stock]);
            }
            $pdo->commit();
            set_flash('success', 'Produk "' . $name . '" berhasil ditambahkan.');
        } elseif ($action === 'update_product') {
            $id = (int) ($_POST['id'] ?? 0);
            $sku = strtoupper(trim((string) ($_POST['sku'] ?? '')));
            $name = trim((string) ($_POST['name'] ?? ''));
            $categoryId = $_POST['category_id'] !== '' ? (int) $_POST['category_id'] : null;
            $unit = trim((string) ($_POST['unit'] ?? 'pcs'));
            $costPrice = (float) ($_POST['cost_price'] ?? 0);
            $sellPrice = (float) ($_POST['sell_price'] ?? 0);
            $minStock = (int) ($_POST['min_stock'] ?? 5);

            if ($id <= 0 || $sku === '' || $name === '' || $costPrice < 0 || $sellPrice < 0 || $minStock < 0) {
                throw new RuntimeException('Data pembaruan produk tidak valid.');
            }

            $stmt = $pdo->prepare(
                'UPDATE products
                 SET category_id = ?, sku = ?, name = ?, unit = ?, cost_price = ?, sell_price = ?, min_stock = ?
                 WHERE id = ?'
            );
            $stmt->execute([$categoryId, $sku, $name, $unit !== '' ? $unit : 'pcs', $costPrice, $sellPrice, $minStock, $id]);
            set_flash('success', 'Produk berhasil diperbarui.');
        } elseif ($action === 'toggle_active') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('UPDATE products SET is_active = 1 - is_active WHERE id = ?');
            $stmt->execute([$id]);
            set_flash('success', 'Status aktif produk diperbarui.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msg = $e instanceof PDOException && $e->getCode() === '23000'
            ? 'SKU atau nama kategori sudah terdaftar.'
            : $e->getMessage();
        set_flash('error', $msg);
    }

    redirect('products.php');
}

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

$editProduct = null;
if ($isAdmin && isset($_GET['edit'])) {
    $stmtEdit = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmtEdit->execute([(int) $_GET['edit']]);
    $editProduct = $stmtEdit->fetch() ?: null;
}

$search = trim((string) ($_GET['q'] ?? ''));
if ($search !== '') {
    $stmtList = $pdo->prepare(
        'SELECT p.*, c.name AS category_name
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         WHERE p.name LIKE ? OR p.sku LIKE ?
         ORDER BY p.is_active DESC, p.name ASC'
    );
    $like = '%' . $search . '%';
    $stmtList->execute([$like, $like]);
    $products = $stmtList->fetchAll();
} else {
    $products = $pdo->query(
        'SELECT p.*, c.name AS category_name
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         ORDER BY p.is_active DESC, p.name ASC'
    )->fetchAll();
}

$pageTitle = 'Manajemen Produk';
$activePage = 'products';
require __DIR__ . '/../app/views/layout_header.php';
?>

<?php if ($isAdmin): ?>
<div class="grid-2">
  <section class="card">
    <div class="card-header">
      <h2><?= $editProduct ? 'Edit Produk' : 'Tambah Produk Baru' ?></h2>
      <?php if ($editProduct): ?>
        <a class="btn btn-outline btn-sm" href="products.php">Batal Edit</a>
      <?php endif; ?>
    </div>
    <form method="post" class="form-grid">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $editProduct ? 'update_product' : 'create_product' ?>">
      <?php if ($editProduct): ?>
        <input type="hidden" name="id" value="<?= e((string) $editProduct['id']) ?>">
      <?php endif; ?>

      <label class="field">
        <span>SKU / Barcode</span>
        <input type="text" name="sku" required value="<?= e($editProduct['sku'] ?? '') ?>">
      </label>
      <label class="field">
        <span>Kategori</span>
        <select name="category_id">
          <option value="">-- Tanpa Kategori --</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= e((string) $cat['id']) ?>" <?= isset($editProduct['category_id']) && (int) $editProduct['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
              <?= e($cat['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field field-span2">
        <span>Nama Produk</span>
        <input type="text" name="name" required value="<?= e($editProduct['name'] ?? '') ?>">
      </label>
      <label class="field">
        <span>Satuan</span>
        <input type="text" name="unit" value="<?= e($editProduct['unit'] ?? 'pcs') ?>">
      </label>
      <label class="field">
        <span>Batas Stok Minimum</span>
        <input type="number" name="min_stock" min="0" value="<?= e((string) ($editProduct['min_stock'] ?? 5)) ?>">
      </label>
      <label class="field">
        <span>Harga Modal (HPP)</span>
        <input type="number" name="cost_price" min="0" step="100" required value="<?= e((string) ($editProduct['cost_price'] ?? 0)) ?>">
      </label>
      <label class="field">
        <span>Harga Jual</span>
        <input type="number" name="sell_price" min="0" step="100" required value="<?= e((string) ($editProduct['sell_price'] ?? 0)) ?>">
      </label>
      <?php if (!$editProduct): ?>
        <label class="field">
          <span>Stok Awal</span>
          <input type="number" name="stock" min="0" value="0">
        </label>
      <?php endif; ?>
      <div class="field field-span2">
        <button type="submit" class="btn btn-primary"><?= $editProduct ? 'Simpan Perubahan' : 'Tambah Produk' ?></button>
      </div>
    </form>
  </section>

  <section class="card">
    <div class="card-header"><h2>Tambah Kategori</h2></div>
    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_category">
      <label class="field">
        <span>Nama Kategori Baru</span>
        <input type="text" name="category_name" required placeholder="Misal: Snack, Alat Tulis">
      </label>
      <button type="submit" class="btn btn-outline">Simpan Kategori</button>
    </form>
    <div class="tag-list">
      <?php foreach ($categories as $cat): ?>
        <span class="badge badge-info"><?= e($cat['name']) ?></span>
      <?php endforeach; ?>
    </div>
  </section>
</div>
<?php endif; ?>

<section class="card">
  <div class="card-header">
    <h2>Daftar Produk (<?= e((string) count($products)) ?>)</h2>
    <form method="get" class="inline-search">
      <input type="search" name="q" placeholder="Cari SKU atau nama..." value="<?= e($search) ?>">
      <button type="submit" class="btn btn-outline btn-sm">Cari</button>
    </form>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>SKU</th>
          <th>Nama Produk</th>
          <th>Kategori</th>
          <th class="text-right">Modal</th>
          <th class="text-right">Jual</th>
          <th class="text-right">Stok</th>
          <th>Status</th>
          <?php if ($isAdmin): ?><th>Aksi</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (!$products): ?>
          <tr><td colspan="<?= $isAdmin ? 8 : 7 ?>" class="empty-cell">Tidak ada produk ditemukan.</td></tr>
        <?php else: ?>
          <?php foreach ($products as $p): ?>
            <tr>
              <td><code><?= e($p['sku']) ?></code></td>
              <td><?= e($p['name']) ?></td>
              <td><?= e($p['category_name'] ?? '-') ?></td>
              <td class="text-right"><?= e(rupiah($p['cost_price'])) ?></td>
              <td class="text-right"><?= e(rupiah($p['sell_price'])) ?></td>
              <td class="text-right">
                <span class="badge <?= (int) $p['stock'] <= (int) $p['min_stock'] ? 'badge-danger' : 'badge-success' ?>">
                  <?= e((string) $p['stock']) ?> <?= e($p['unit']) ?>
                </span>
              </td>
              <td>
                <span class="badge <?= (int) $p['is_active'] ? 'badge-info' : 'badge-muted' ?>">
                  <?= (int) $p['is_active'] ? 'Aktif' : 'Nonaktif' ?>
                </span>
              </td>
              <?php if ($isAdmin): ?>
                <td class="actions-cell">
                  <a class="btn btn-outline btn-sm" href="products.php?edit=<?= e((string) $p['id']) ?>">Edit</a>
                  <form method="post" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="id" value="<?= e((string) $p['id']) ?>">
                    <button type="submit" class="btn btn-outline btn-sm">
                      <?= (int) $p['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                    </button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require __DIR__ . '/../app/views/layout_footer.php'; ?>
