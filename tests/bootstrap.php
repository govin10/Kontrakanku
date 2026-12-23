<?php
// Bootstrap PHPUnit: memuat autoload Composer, konstanta, dan fungsi yang diuji.
require_once __DIR__ . '/../vendor/autoload.php';

require_once __DIR__ . '/../config/db.php';              // konstanta, namaBulan(), formatRupiah(); tidak membuka koneksi
require_once __DIR__ . '/../includes/auth.php';           // isSuperAdmin(), currentUserId()
require_once __DIR__ . '/../includes/hapus_pengguna.php'; // unit yang diuji
require_once __DIR__ . '/../includes/login.php';
require_once __DIR__ . '/../includes/register.php';
require_once __DIR__ . '/../includes/lupa_password.php';
require_once __DIR__ . '/../includes/reset_password.php';
require_once __DIR__ . '/../includes/biaya.php';
require_once __DIR__ . '/../includes/status_pembayaran.php';
require_once __DIR__ . '/../includes/pengeluaran.php';
require_once __DIR__ . '/../includes/notifikasi.php';
require_once __DIR__ . '/DatabaseDouble.php';
