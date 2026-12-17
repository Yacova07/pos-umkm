<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/format.php';
require_once __DIR__ . '/../app/helpers/csrf.php';
require_once __DIR__ . '/../app/helpers/auth.php';

$user = require_auth();

$products = $pdo->query(
    'SELECT p.id, p.sku, p.name, p.unit, p.sell_price, p.stock, COALESCE(c.name, "Umum") AS category_name
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.is_active = 1
     ORDER BY p.name ASC'
)->fetchAll();

$categories = $pdo->query('SELECT name FROM categories ORDER BY name ASC')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Kasir POS';
$activePage = 'pos';
require __DIR__ . '/../app/views/layout_header.php';
?>

<div class="pos-layout" data-csrf="<?= e(csrf_token()) ?>" data-cashier="<?= e($user['name']) ?>">
  <section class="pos-catalog">
    <div class="pos-toolbar">
      <input type="search" id="productSearch" placeholder="Cari nama produk atau scan barcode / SKU (F2)..." autocomplete="off">
      <select id="categoryFilter">
        <option value="">Semua Kategori</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="product-grid" id="productGrid">
      <?php foreach ($products as $p): ?>
        <button
          type="button"
          class="product-tile <?= (int) $p['stock'] <= 0 ? 'out-of-stock' : '' ?>"
          data-id="<?= e((string) $p['id']) ?>"
          data-sku="<?= e($p['sku']) ?>"
          data-name="<?= e($p['name']) ?>"
          data-category="<?= e($p['category_name']) ?>"
          data-unit="<?= e($p['unit']) ?>"
          data-price="<?= e((string) $p['sell_price']) ?>"
          data-stock="<?= e((string) $p['stock']) ?>"
          <?= (int) $p['stock'] <= 0 ? 'disabled' : '' ?>
        >
          <div class="tile-top">
            <span class="tile-sku"><?= e($p['sku']) ?></span>
            <span class="tile-stock <?= (int) $p['stock'] <= 5 ? 'low' : '' ?>">Stok: <?= e((string) $p['stock']) ?></span>
          </div>
          <div class="tile-name"><?= e($p['name']) ?></div>
          <div class="tile-price"><?= e(rupiah($p['sell_price'])) ?> <small>/ <?= e($p['unit']) ?></small></div>
        </button>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="pos-cart card">
    <div class="card-header">
      <h2>Keranjang Belanja</h2>
      <button type="button" class="btn btn-outline btn-sm" id="clearCartBtn">Kosongkan</button>
    </div>

    <div id="cartItems" class="cart-items">
      <div class="empty-cell">Belum ada item dipilih.</div>
    </div>

    <div class="cart-summary">
      <div class="summary-row">
        <span>Total Tagihan</span>
        <strong id="cartTotal">Rp 0</strong>
      </div>

      <label class="field">
        <span>Metode Pembayaran</span>
        <select id="paymentMethod">
          <option value="CASH">Tunai (CASH)</option>
          <option value="QRIS">QRIS</option>
          <option value="TRANSFER">Transfer Bank</option>
          <option value="DEBIT">Kartu Debit</option>
        </select>
      </label>

      <label class="field">
        <span>Jumlah Dibayar (Rp)</span>
        <input type="number" id="paidAmount" min="0" step="100" value="0">
      </label>

      <div class="quick-cash">
        <button type="button" class="btn btn-outline btn-sm" data-cash="exact">Uang Pas</button>
        <button type="button" class="btn btn-outline btn-sm" data-cash="20000">20rb</button>
        <button type="button" class="btn btn-outline btn-sm" data-cash="50000">50rb</button>
        <button type="button" class="btn btn-outline btn-sm" data-cash="100000">100rb</button>
      </div>

      <div class="summary-row">
        <span>Kembalian</span>
        <strong id="changeAmount">Rp 0</strong>
      </div>

      <label class="field">
        <span>Catatan (opsional)</span>
        <input type="text" id="txNote" maxlength="255" placeholder="Misal: Pembeli atas nama Budi">
      </label>

      <div id="posFeedback" class="alert alert-error hidden"></div>

      <button type="button" id="checkoutBtn" class="btn btn-primary btn-block" disabled>
        Proses Pembayaran
      </button>
    </div>
  </section>
</div>

<!-- Modal Struk Thermal -->
<div id="receiptModal" class="modal hidden" role="dialog" aria-modal="true">
  <div class="modal-backdrop"></div>
  <div class="modal-box receipt-box">
    <div id="receiptContent" class="receipt-paper"></div>
    <div class="modal-actions no-print">
      <button type="button" class="btn btn-primary" id="printReceiptBtn">Cetak Struk</button>
      <button type="button" class="btn btn-outline" id="closeReceiptBtn">Transaksi Baru</button>
    </div>
  </div>
</div>

<script src="assets/js/pos.js"></script>
<?php require __DIR__ . '/../app/views/layout_footer.php'; ?>
