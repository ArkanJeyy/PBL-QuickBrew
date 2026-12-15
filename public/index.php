<?php
/**
 * Front controller QuickBrew.
 * Akses: http://localhost/PBL/PBL-QuickBrew/public/?page=menu
 * QR meja: http://localhost/PBL/PBL-QuickBrew/public/?meja=MEJA01
 */
require_once __DIR__ . '/../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
$page = (string) ($_GET['page'] ?? 'home');
$halamanGeolocation = ['lokasi-gate', 'checkout', 'owner', 'owner-pengaturan'];
kirim_header_keamanan(in_array($page, $halamanGeolocation, true));
require_once APP_ROOT . '/app/Models/MenuModel.php';
require_once APP_ROOT . '/app/Models/MejaModel.php';
require_once APP_ROOT . '/app/Models/PemesananModel.php';
require_once APP_ROOT . '/app/Models/PenggunaModel.php';
require_once APP_ROOT . '/app/Models/LokasiCafeModel.php';
require_once APP_ROOT . '/app/Models/LaporanModel.php';
require_once APP_ROOT . '/app/Services/GeofenceService.php';
require_once APP_ROOT . '/app/Controllers/Pelanggan/PelangganController.php';
require_once APP_ROOT . '/app/Controllers/AuthController.php';
require_once APP_ROOT . '/app/Controllers/Kasir/KasirController.php';
require_once APP_ROOT . '/app/Controllers/Kasir/MenuController.php';
require_once APP_ROOT . '/app/Controllers/Owner/OwnerController.php';
require_once APP_ROOT . '/app/Controllers/Owner/OwnerMenuController.php';
require_once APP_ROOT . '/app/Controllers/Owner/OwnerLaporanController.php';
require_once APP_ROOT . '/app/Controllers/Owner/OwnerPengaturanController.php';

// page => [Controller, method]
$routes = [
    'home'       => [PelangganController::class, 'home'],
    'menu'       => [PelangganController::class, 'menu'],
    'cart'       => [PelangganController::class, 'cart'],
    'checkout'   => [PelangganController::class, 'checkout'], // GET form, POST buat pesanan
    'pembayaran' => [PelangganController::class, 'pembayaran'], // setelah checkout: ?page=pembayaran&id=..&t=..
    'status'     => [PelangganController::class, 'status'],     // status pesanan: ?page=status&id=..&t=..
    'status-json'=> [PelangganController::class, 'statusJson'], // polling status pesanan JSON: ?page=status-json&id=..&t=..
    'lokasi-gate'=> [PelangganController::class, 'lokasiGate'], // gerbang verifikasi lokasi PostGIS
    'qr'         => [PelangganController::class, 'qr'],
    'login'      => [AuthController::class, 'login'],
    'logout'     => [AuthController::class, 'logout'],
    'kasir'                => [KasirController::class, 'index'],
    'kasir-pesanan'        => [KasirController::class, 'pesanan'],
    'kasir-pesanan-detail' => [KasirController::class, 'pesananDetail'],
    'kasir-profil'         => [KasirController::class, 'profil'],
    'kasir-menu'           => [KasirMenuController::class, 'index'],
    'kasir-stok'           => [KasirController::class, 'stok'],
    'owner'                => [OwnerController::class, 'index'],
    'owner-menu'           => [OwnerMenuController::class, 'index'],
    'owner-stok'           => [KasirController::class, 'stokOwner'],
    'owner-laporan'        => [OwnerLaporanController::class, 'index'],
    'owner-pengaturan'     => [OwnerPengaturanController::class, 'index'],
];

if (!isset($routes[$page])) {
    http_response_code(404);
    echo '<h1>404</h1><p>Halaman tidak ditemukan. <a href="' . e(url()) . '">Kembali ke beranda</a></p>';
    exit;
}

try {
    ob_start(); // buang HTML setengah jadi bila query gagal di tengah render
    [$class, $method] = $routes[$page];
    (new $class())->$method();
    ob_end_flush();
} catch (PDOException $ex) {
    ob_end_clean();
    http_response_code(500);
    error_log('[QuickBrew] ' . $ex->getMessage());
    echo '<h1>Database tidak dapat diakses</h1><p>Periksa konfigurasi di <code>config/config.php</code> '
       . 'dan pastikan skema <code>SQL/QuickBrew.sql</code> sudah dijalankan.</p>';
}
