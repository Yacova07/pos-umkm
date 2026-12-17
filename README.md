# MIS Inventaris & POS UMKM (PHP + MySQL + HTML/CSS/JS)

Aplikasi kasir (Point of Sale) dan manajemen inventaris berbasis web siap pakai untuk lingkungan **Laragon**.

## Fitur Utama

- **Autentikasi & RBAC** (`admin` / `kasir`) dengan `password_hash()`, proteksi CSRF, dan *session hardening*.
- **Dashboard Eksekutif**: omzet hari ini, jumlah transaksi, estimasi laba kotor (*price snapshot*), produk stok menipis, dan transaksi terbaru.
- **Kasir POS Responsif**: pencarian instan (SKU/nama, pintasan `F2`), keranjang dinamis, pilihan metode bayar (`CASH`, `QRIS`, `TRANSFER`, `DEBIT`), hitung kembalian otomatis, cetak struk thermal (`@media print`).
- **Checkout Atomik (Anti-Race Condition)**: menggunakan transaksi PDO (`beginTransaction` / `commit` / `rollBack`), validasi ulang harga di server, serta `UPDATE products SET stock = stock - :qty WHERE stock >= :qty`.
- **Manajemen Produk & Kategori**: tambah, ubah, nonaktifkan produk, filter stok menipis.
- **Inventaris & Audit Trail (`stock_movements`)**: catat stok masuk (`IN`), stok keluar otomatis dari penjualan (`OUT`), dan penyesuaian/opname (`ADJUST`).
- **Laporan Penjualan & Export CSV**: filter rentang tanggal, ringkasan omzet & laba kotor, produk terlaris, unduh CSV aman dari *formula injection*.
- **Manajemen Pengguna**: tambah/nonaktifkan akun `admin` atau `kasir`.

## Cara Pasang di Laragon

1. Ekstrak folder `pos-umkm` ke `C:\laragon\www\pos-umkm`.
2. Jalankan Laragon → klik **Start All**.
3. Klik **Database** (HeidiSQL) → buka tab **Query** → buka atau tempel isi `database.sql` → tekan **F9**.
4. Buka peramban ke:
   - `http://localhost/pos-umkm/public/setup.php` (atau atur Virtual Host agar *document root* mengarah ke `public/`).
5. Buat akun **Admin pertama** melalui halaman `setup.php` (halaman otomatis terkunci setelah ada minimal 1 akun di tabel `users`).
6. Login melalui `http://localhost/pos-umkm/public/login.php` dan mulai gunakan aplikasi.

## Struktur Folder

```text
pos-umkm/
├── database.sql               # Skema DB + data contoh awal
├── config/
│   └── database.php           # Koneksi PDO
├── app/
│   ├── helpers/               # auth.php, csrf.php, format.php
│   └── views/                 # layout_header.php, layout_footer.php
└── public/                    # Document root web server
    ├── index.php
    ├── setup.php              # Inisialisasi admin pertama (otomatis terkunci)
    ├── login.php / logout.php
    ├── dashboard.php
    ├── pos.php
    ├── api/checkout.php       # Endpoint transaksi atomik JSON
    ├── products.php
    ├── stock.php
    ├── reports.php
    ├── users.php
    └── assets/
        ├── css/style.css
        └── js/pos.js
```

## Catatan Keamanan Produksi

- Ubah kredensial basis data di `config/database.php` jika tidak memakai *default* Laragon (`root` tanpa password).
- Arahkan *DocumentRoot* web server ke folder `public/` agar `config/` dan `app/` tidak dapat diakses langsung.
- Hapus berkas `public/setup.php` setelah akun admin pertama berhasil dibuat di server produksi.
