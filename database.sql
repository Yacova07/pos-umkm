-- ============================================================
-- MIS Inventaris & POS UMKM - Skema Basis Data (MySQL / MariaDB)
-- Kompatibel dengan Laragon (InnoDB, utf8mb4)
-- ============================================================

CREATE DATABASE IF NOT EXISTS pos_umkm
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE pos_umkm;

-- 1. Tabel Pengguna (Admin / Kasir)
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin', 'kasir') NOT NULL DEFAULT 'kasir',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Tabel Kategori Produk
CREATE TABLE IF NOT EXISTS categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. Tabel Produk & Inventaris
CREATE TABLE IF NOT EXISTS products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NULL,
  sku VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  unit VARCHAR(30) NOT NULL DEFAULT 'pcs',
  cost_price DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
  sell_price DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
  stock INT NOT NULL DEFAULT 0,
  min_stock INT NOT NULL DEFAULT 5,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_products_category
    FOREIGN KEY (category_id) REFERENCES categories(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_products_price_nonneg CHECK (cost_price >= 0 AND sell_price >= 0),
  CONSTRAINT chk_products_stock_nonneg CHECK (stock >= 0),
  INDEX idx_products_name (name),
  INDEX idx_products_active_stock (is_active, stock, min_stock)
) ENGINE=InnoDB;

-- 4. Tabel Header Transaksi Penjualan (POS)
CREATE TABLE IF NOT EXISTS transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_no VARCHAR(40) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  total_amount DECIMAL(15, 2) NOT NULL,
  payment_method ENUM('CASH', 'QRIS', 'TRANSFER', 'DEBIT') NOT NULL DEFAULT 'CASH',
  paid_amount DECIMAL(15, 2) NOT NULL,
  change_amount DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_transactions_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_transactions_created (created_at),
  INDEX idx_transactions_user_date (user_id, created_at)
) ENGINE=InnoDB;

-- 5. Tabel Detail Item Transaksi (dengan Price Snapshot)
CREATE TABLE IF NOT EXISTS transaction_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id BIGINT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL,
  unit_price_snapshot DECIMAL(15, 2) NOT NULL,
  cost_price_snapshot DECIMAL(15, 2) NOT NULL,
  subtotal DECIMAL(15, 2) NOT NULL,
  CONSTRAINT fk_tx_items_transaction
    FOREIGN KEY (transaction_id) REFERENCES transactions(id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tx_items_product
    FOREIGN KEY (product_id) REFERENCES products(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_tx_items_qty CHECK (qty > 0),
  INDEX idx_tx_items_product (product_id)
) ENGINE=InnoDB;

-- 6. Tabel Riwayat Pergerakan Stok (Audit Trail)
CREATE TABLE IF NOT EXISTS stock_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  type ENUM('IN', 'OUT', 'ADJUST') NOT NULL,
  qty INT NOT NULL,
  reference_type ENUM('PURCHASE', 'SALE', 'STOCK_OPNAME', 'INITIAL') NOT NULL,
  reference_id BIGINT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_stock_mov_product
    FOREIGN KEY (product_id) REFERENCES products(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_stock_mov_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_stock_mov_product_date (product_id, created_at),
  INDEX idx_stock_mov_ref (reference_type, reference_id)
) ENGINE=InnoDB;

-- ============================================================
-- Data Contoh Awal (Kategori & Produk untuk Pengujian)
-- ============================================================
INSERT IGNORE INTO categories (id, name) VALUES
  (1, 'Makanan'),
  (2, 'Minuman'),
  (3, 'Kebutuhan Harian');

INSERT IGNORE INTO products (id, category_id, sku, name, unit, cost_price, sell_price, stock, min_stock) VALUES
  (1, 1, 'BRG-001', 'Roti Tawar Gandum', 'bungkus', 12000.00, 16000.00, 20, 5),
  (2, 1, 'BRG-002', 'Mie Instan Goreng', 'bungkus', 2500.00, 3500.00, 50, 10),
  (3, 2, 'BRG-003', 'Air Mineral 600ml', 'botol', 2000.00, 4000.00, 40, 10),
  (4, 2, 'BRG-004', 'Kopi Susu Kaleng', 'kaleng', 6500.00, 9500.00, 15, 5),
  (5, 3, 'BRG-005', 'Sabun Mandi Batang', 'pcs', 3500.00, 5500.00, 4, 5);

INSERT INTO stock_movements (product_id, user_id, type, qty, reference_type, note)
SELECT p.id, NULL, 'IN', p.stock, 'INITIAL', 'Stok awal pembukaan'
FROM products p
WHERE NOT EXISTS (
  SELECT 1 FROM stock_movements sm
  WHERE sm.product_id = p.id AND sm.reference_type = 'INITIAL'
);
