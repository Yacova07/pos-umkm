<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/helpers/format.php';
require_once __DIR__ . '/../../app/helpers/csrf.php';
require_once __DIR__ . '/../../app/helpers/auth.php';

start_secure_session();
$user = current_user();
if ($user === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sesi login berakhir. Silakan login kembali.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Payload JSON tidak valid.']);
    exit;
}

$csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
$csrfToken = $csrfHeader ?: ($payload['csrf_token'] ?? null);
if (!verify_csrf(is_string($csrfToken) ? $csrfToken : null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Token CSRF tidak valid. Muat ulang halaman.']);
    exit;
}

$items = $payload['items'] ?? [];
$paymentMethod = strtoupper((string) ($payload['payment_method'] ?? 'CASH'));
$paidAmount = (float) ($payload['paid_amount'] ?? 0);
$note = trim((string) ($payload['note'] ?? ''));

$allowedMethods = ['CASH', 'QRIS', 'TRANSFER', 'DEBIT'];
if (!in_array($paymentMethod, $allowedMethods, true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Metode pembayaran tidak valid.']);
    exit;
}

if (!is_array($items) || count($items) === 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Keranjang belanja masih kosong.']);
    exit;
}

// Gabungkan item duplikat jika ada
$requestedQty = [];
foreach ($items as $item) {
    $productId = (int) ($item['product_id'] ?? 0);
    $qty = (int) ($item['qty'] ?? 0);
    if ($productId <= 0 || $qty <= 0) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => 'Data item keranjang tidak valid.']);
        exit;
    }
    $requestedQty[$productId] = ($requestedQty[$productId] ?? 0) + $qty;
}

try {
    $pdo->beginTransaction();

    $stmtProduct = $pdo->prepare(
        'SELECT id, sku, name, unit, cost_price, sell_price, stock
         FROM products
         WHERE id = ? AND is_active = 1
         FOR UPDATE'
    );
    $stmtDeduct = $pdo->prepare(
        'UPDATE products
         SET stock = stock - ?
         WHERE id = ? AND is_active = 1 AND stock >= ?'
    );

    $verifiedItems = [];
    $totalAmount = 0.0;

    foreach ($requestedQty as $productId => $qty) {
        $stmtProduct->execute([$productId]);
        $product = $stmtProduct->fetch();

        if (!$product) {
            throw new RuntimeException('Produk ID ' . $productId . ' tidak ditemukan atau nonaktif.');
        }
        if ((int) $product['stock'] < $qty) {
            throw new RuntimeException(
                'Stok "' . $product['name'] . '" tidak mencukupi (tersedia: ' . $product['stock'] . ').'
            );
        }

        // Pengurangan stok atomik sebagai pengaman ganda
        $stmtDeduct->execute([$qty, $productId, $qty]);
        if ($stmtDeduct->rowCount() !== 1) {
            throw new RuntimeException('Stok "' . $product['name'] . '" berubah saat transaksi berlangsung.');
        }

        $unitPrice = (float) $product['sell_price'];
        $costPrice = (float) $product['cost_price'];
        $subtotal = $unitPrice * $qty;
        $totalAmount += $subtotal;

        $verifiedItems[] = [
            'product_id'          => (int) $product['id'],
            'sku'                 => (string) $product['sku'],
            'name'                => (string) $product['name'],
            'unit'                => (string) $product['unit'],
            'qty'                 => $qty,
            'unit_price_snapshot' => $unitPrice,
            'cost_price_snapshot' => $costPrice,
            'subtotal'            => $subtotal,
            'remaining_stock'     => (int) $product['stock'] - $qty,
        ];
    }

    if ($paymentMethod !== 'CASH' && $paidAmount <= 0) {
        $paidAmount = $totalAmount;
    }

    if ($paidAmount + 0.001 < $totalAmount) {
        throw new RuntimeException('Jumlah pembayaran kurang dari total tagihan (' . rupiah($totalAmount) . ').');
    }

    $changeAmount = max(0.0, $paidAmount - $totalAmount);
    $invoiceNo = 'INV-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));

    $stmtTx = $pdo->prepare(
        'INSERT INTO transactions (invoice_no, user_id, total_amount, payment_method, paid_amount, change_amount, note)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmtTx->execute([
        $invoiceNo,
        $user['id'],
        $totalAmount,
        $paymentMethod,
        $paidAmount,
        $changeAmount,
        $note !== '' ? $note : null,
    ]);
    $transactionId = (int) $pdo->lastInsertId();

    $stmtItem = $pdo->prepare(
        'INSERT INTO transaction_items (transaction_id, product_id, qty, unit_price_snapshot, cost_price_snapshot, subtotal)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmtMove = $pdo->prepare(
        'INSERT INTO stock_movements (product_id, user_id, type, qty, reference_type, reference_id, note)
         VALUES (?, ?, "OUT", ?, "SALE", ?, ?)'
    );

    foreach ($verifiedItems as $vi) {
        $stmtItem->execute([
            $transactionId,
            $vi['product_id'],
            $vi['qty'],
            $vi['unit_price_snapshot'],
            $vi['cost_price_snapshot'],
            $vi['subtotal'],
        ]);
        $stmtMove->execute([
            $vi['product_id'],
            $user['id'],
            $vi['qty'],
            $transactionId,
            'Penjualan ' . $invoiceNo,
        ]);
    }

    $pdo->commit();

    echo json_encode([
        'ok'      => true,
        'receipt' => [
            'invoice_no'     => $invoiceNo,
            'created_at'     => date('d/m/Y H:i:s'),
            'cashier_name'   => $user['name'],
            'payment_method' => $paymentMethod,
            'total_amount'   => $totalAmount,
            'paid_amount'    => $paidAmount,
            'change_amount'  => $changeAmount,
            'note'           => $note,
            'items'          => $verifiedItems,
        ],
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $isBusinessError = $e instanceof RuntimeException;
    if (!$isBusinessError) {
        error_log('Checkout error: ' . $e->getMessage());
    }
    http_response_code($isBusinessError ? 422 : 500);
    echo json_encode([
        'ok'      => false,
        'message' => $isBusinessError ? $e->getMessage() : 'Terjadi kesalahan server saat memproses transaksi.',
    ]);
}
