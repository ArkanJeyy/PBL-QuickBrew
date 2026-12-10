<?php
/**
 * Suite pengujian PostGIS Geofencing Lokasi Kafe (Radius 50 Meter):
 *   - Hanya menggunakan database `quickbrew_test`.
 *   - Menguji ekstensi PostGIS, migrasi 007 (idempotensi 2x), LokasiCafeModel (development vs production),
 *     GeofenceService (dalam radius, batas luar > 50m, TTL sesi), Geofence Gate di PelangganController,
 *     serta validasi lokasi di CheckoutService::proses().
 */
declare(strict_types=1);

ini_set('session.save_path', sys_get_temp_dir());
ob_start();

$logFile = sys_get_temp_dir() . '/quickbrew_geofence_test_' . getmypid() . '.log';
@unlink($logFile);
ini_set('log_errors', '1');
ini_set('error_log', $logFile);

const TEST_SERVER_KEY = 'DUMMY-Mid-server-UNITTEST-ONLY-000000';
const TEST_CLIENT_KEY = 'DUMMY-Mid-client-UNITTEST-ONLY-000000';
const TEST_APP_SECRET = 'dummy-app-secret-unittest-only-0123456789';

putenv('DB_NAME=quickbrew_test');
putenv('APP_ENV=development');
putenv('GEOFENCE_ENABLED=true');
putenv('MIDTRANS_SERVER_KEY=' . TEST_SERVER_KEY);
putenv('MIDTRANS_CLIENT_KEY=' . TEST_CLIENT_KEY);
putenv('MIDTRANS_PROD=false');
putenv('APP_SECRET=' . TEST_APP_SECRET);

$root = dirname(__DIR__);
require_once $root . '/config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/MenuModel.php';
require_once APP_ROOT . '/app/Models/MejaModel.php';
require_once APP_ROOT . '/app/Models/LokasiCafeModel.php';
require_once APP_ROOT . '/app/Models/PemesananModel.php';
require_once APP_ROOT . '/app/Services/GeofenceService.php';
require_once APP_ROOT . '/app/Services/PembayaranService.php';
require_once APP_ROOT . '/app/Services/CheckoutService.php';
require_once APP_ROOT . '/app/Controllers/Pelanggan/PelangganController.php';

$pdo = db();
$activeDb = (string) $pdo->query('SELECT current_database()')->fetchColumn();
if ($activeDb !== 'quickbrew_test') {
    fwrite(STDERR, "KEAMANAN: Koneksi aktif bukan quickbrew_test ({$activeDb}). Dibatalkan.\n");
    exit(1);
}

// Reset bersih via SQL/QuickBrew.sql + uji idempotensi migrasi 008 (2x eksekusi)
$pdo->exec((string) file_get_contents(APP_ROOT . '/SQL/QuickBrew.sql'));
$mig008 = (string) file_get_contents(APP_ROOT . '/SQL/migrations/008_postgis_geofencing.sql');
$pdo->exec($mig008);
$pdo->exec($mig008);

$passed = 0;
$failed = 0;

function check(bool $cond, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

echo "=== Pengujian PostGIS Geofencing Radius 50m (DB: {$activeDb}) ===\n\n";

// 1. Ekstensi PostGIS & seed awal Gedung Teknik Sipil Polinema
$postgisVer = (string) $pdo->query('SELECT PostGIS_Version()')->fetchColumn();
$lokasiAwal = LokasiCafeModel::aktif();
check(
    $postgisVer !== '' && GeofenceService::aktif() === true,
    'Ekstensi PostGIS aktif dan GeofenceService::aktif() = true',
    "version={$postgisVer}"
);
check(
    $lokasiAwal['source'] === 'database'
        && $lokasiAwal['locked_by_env'] === false
        && abs($lokasiAwal['latitude'] - (-7.943972)) < 0.0001
        && abs($lokasiAwal['longitude'] - 112.614585) < 0.0001
        && abs($lokasiAwal['radius_meter'] - 50.0) < 0.01,
    'Seed awal lokasi_cafe menunjuk Gedung Teknik Sipil Polinema (50 m)'
);

// 2. Evaluasi jarak PostGIS (0 m, ~25 m, batas ~49 m vs ~51 m, > 100 m, & koordinat tidak valid)
$evalTepat      = GeofenceService::evaluasi(-7.943972, 112.614585);
$evalDalam      = GeofenceService::evaluasi(-7.943750, 112.614585); // ~24.6 m ke utara
$evalBatasDalam = GeofenceService::evaluasi(-7.943530, 112.614585); // ~48.9 m ke utara (lolos)
$evalBatasLuar  = GeofenceService::evaluasi(-7.943505, 112.614585); // ~51.6 m ke utara (ditolak)
$evalLuar       = GeofenceService::evaluasi(-7.945000, 112.614585); // ~114 m ke selatan

check(
    $evalTepat['diizinkan'] === true && $evalTepat['jarak_meter'] === 0.0,
    'Titik persis di lokasi kafe diizinkan (jarak 0.0 m)'
);
check(
    $evalDalam['diizinkan'] === true && $evalDalam['jarak_meter'] > 15 && $evalDalam['jarak_meter'] <= 50,
    'Titik ~25 m dalam radius 50 m diizinkan',
    "jarak={$evalDalam['jarak_meter']}"
);
check(
    $evalBatasDalam['diizinkan'] === true
        && $evalBatasDalam['jarak_meter'] > 45
        && $evalBatasDalam['jarak_meter'] <= 50
        && $evalBatasLuar['diizinkan'] === false
        && $evalBatasLuar['jarak_meter'] > 50,
    'Batas tepat 50 m membedakan titik ~49 m (diizinkan) vs ~51 m (ditolak)',
    "dalam={$evalBatasDalam['jarak_meter']} luar={$evalBatasLuar['jarak_meter']}"
);
check(
    $evalLuar['diizinkan'] === false && $evalLuar['jarak_meter'] > 50,
    'Titik ~114 m di luar radius 50 m ditolak PostGIS',
    "jarak={$evalLuar['jarak_meter']}"
);

$lemparLat = false;
try {
    GeofenceService::evaluasi(95.0, 112.614585);
} catch (InvalidArgumentException) {
    $lemparLat = true;
}
check(
    $lemparLat && GeofenceService::parseKoordinat('bukan-angka', 112.614585) === null,
    'Validasi koordinat menolak latitude di luar batas (-90..90) dan input non-numerik'
);

// 3. Mode development: Admin dapat mengubah koordinat di DB
$adminId = (int) $pdo->query("SELECT id FROM pengguna WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
$disimpan = LokasiCafeModel::simpan([
    'nama_lokasi'  => 'Titik Demo Ruang Sipil Lt.2',
    'latitude'     => -7.950000,
    'longitude'    => 112.620000,
    'radius_meter' => 75,
], $adminId);
$evalTitikBaru = GeofenceService::evaluasi(-7.950000, 112.620000);
$evalTitikLama = GeofenceService::evaluasi(-7.943972, 112.614585);

check(
    $disimpan['nama_lokasi'] === 'Titik Demo Ruang Sipil Lt.2'
        && $evalTitikBaru['diizinkan'] === true
        && $evalTitikLama['diizinkan'] === false,
    'Mode development: simpan() memperbarui koordinat PostGIS di DB dan langsung berlaku'
);

$tolakRadiusKecil = false;
try {
    LokasiCafeModel::simpan([
        'nama_lokasi'  => 'Terlalu Kecil',
        'latitude'     => -7.943972,
        'longitude'    => 112.614585,
        'radius_meter' => 2,
    ], $adminId);
} catch (InvalidArgumentException) {
    $tolakRadiusKecil = true;
}
check($tolakRadiusKecil, 'LokasiCafeModel::simpan() menolak radius di bawah 5 meter');

// Kembalikan titik Gedung Teknik Sipil (50 m) untuk pengujian berikutnya
LokasiCafeModel::simpan([
    'nama_lokasi'  => LokasiCafeModel::DEFAULT_NAMA,
    'latitude'     => LokasiCafeModel::DEFAULT_LAT,
    'longitude'    => LokasiCafeModel::DEFAULT_LNG,
    'radius_meter' => 50,
], $adminId);

// 4. Mode production: lokasi terkunci dari .env dan update DB ditolak 403
putenv('APP_ENV=production');
putenv('CAFE_LOCATION_NAME=QuickBrew Production Terkunci');
putenv('CAFE_LAT=-7.900000');
putenv('CAFE_LNG=112.600000');
putenv('CAFE_RADIUS_METER=50');

$lokasiProd = LokasiCafeModel::aktif();
$tolakProd  = false;
$kodeProd   = 0;
try {
    LokasiCafeModel::simpan([
        'nama_lokasi'  => 'Percobaan Ubah',
        'latitude'     => -7.943972,
        'longitude'    => 112.614585,
        'radius_meter' => 50,
    ], $adminId);
} catch (RuntimeException $e) {
    $tolakProd = true;
    $kodeProd  = (int) $e->getCode();
}
$evalProdDalam = GeofenceService::evaluasi(-7.900000, 112.600000);
$evalProdLuar  = GeofenceService::evaluasi(-7.943972, 112.614585);

check(
    LokasiCafeModel::isLockedByEnv() === true
        && $lokasiProd['source'] === 'env'
        && $lokasiProd['locked_by_env'] === true
        && $lokasiProd['nama_lokasi'] === 'QuickBrew Production Terkunci',
    'Mode production membaca konfigurasi terkunci dari .env'
);
check(
    $tolakProd && $kodeProd === 403 && $evalProdDalam['diizinkan'] === true && $evalProdLuar['diizinkan'] === false,
    'Mode production menolak perubahan Admin (403) dan menghitung jarak PostGIS dari koordinat .env'
);

// Kembalikan ke mode development
putenv('APP_ENV=development');
putenv('CAFE_LOCATION_NAME');
putenv('CAFE_LAT');
putenv('CAFE_LNG');
putenv('CAFE_RADIUS_METER');

// 5. Geofence Gate di PelangganController (home/menu/cart/checkout GET/qr vs statusJson)
$_SESSION = [];
GeofenceService::resetSesi();
$redirectGate = null;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/public/?meja=MEJA01';
$_GET = ['meja' => 'MEJA01', 'page' => 'home'];

$stubMidtrans = static fn (string $m, string $p, ?array $b = null): array => ['code' => 200, 'body' => []];
$stubService  = new PembayaranService($stubMidtrans);
$pelCtrl = new PelangganController($stubService, static function (string $to) use (&$redirectGate): void {
    $redirectGate = $to;
});
$pelCtrl->home();

check(
    is_string($redirectGate)
        && str_contains($redirectGate, 'page=lokasi-gate')
        && ($_SESSION['meja']['kode_qr'] ?? '') === 'MEJA01',
    'Akses halaman pelanggan saat belum verifikasi lokasi dialihkan ke ?page=lokasi-gate sambil menyimpan meja QR'
);

ob_start();
$_GET = ['page' => 'lokasi-gate'];
$pelCtrl->lokasiGate();
$gateHtml = (string) ob_get_clean();
check(
    str_contains($gateHtml, 'data-geofence ')
        && str_contains($gateHtml, 'data-geofence-url=')
        && str_contains($gateHtml, '/api/pelanggan/lokasi.php')
        && str_contains($gateHtml, 'data-geofence-redirect=')
        && str_contains($gateHtml, 'Gedung Teknik Sipil Polinema')
        && str_contains($gateHtml, '<strong>50 m</strong>'),
    'PelangganController::lokasiGate() merender halaman verifikasi lokasi bila belum lolos'
);

// Setelah lolos verifikasi: lokasiGate() mengembalikan ke tujuan asal & halaman home() dapat diakses
$verif = GeofenceService::verifikasiDanSimpanSesi(-7.943972, 112.614585);
$redirectBalik = null;
$pelCtrlLolos = new PelangganController($stubService, static function (string $to) use (&$redirectBalik): void {
    $redirectBalik = $to;
});
$pelCtrlLolos->lokasiGate();

check(
    $verif['diizinkan'] === true
        && GeofenceService::sesiValid() === true
        && is_string($redirectBalik)
        && str_contains($redirectBalik, 'meja=MEJA01'),
    'Setelah verifikasi dalam radius 50 m, lokasiGate() mengarahkan kembali ke URL scan QR awal'
);

// Sesi kedaluwarsa (> 30 menit) otomatis ditolak
$_SESSION[GeofenceService::SESSION_KEY]['verified_at'] = time() - GeofenceService::SESSION_TTL_SECONDS - 10;
check(
    GeofenceService::sesiValid() === false,
    'Sesi verifikasi lokasi yang melewati TTL 30 menit otomatis kedaluwarsa'
);

// 6. Validasi lokasi di CheckoutService::proses()
$meja        = MejaModel::findByKode('MEJA01');
$americanoId = (int) $pdo->query("SELECT id FROM menu WHERE nama_menu = 'Americano'")->fetchColumn();
$csrf        = csrf_token();
$checkoutSvc = new CheckoutService($stubService);

$itemValid = [[
    'id'       => $americanoId,
    'quantity' => 1,
    'size'     => 'L',
    'type'     => 'Ice',
    'sugar'    => 'Normal Sugar',
    'ice'      => 'Normal Ice',
]];

GeofenceService::resetSesi();
$resTanpaLokasi = $checkoutSvc->proses([
    'csrf_token' => $csrf,
    'nama'       => 'Budi',
    'email'      => 'budi@example.com',
    'metode'     => 'tunai',
    'items'      => $itemValid,
], $meja);
check($resTanpaLokasi['status'] === 403, 'CheckoutService menolak (403) bila sesi belum terverifikasi lokasi');

$resKoordSalah = $checkoutSvc->proses([
    'csrf_token' => $csrf,
    'nama'       => 'Budi',
    'email'      => 'budi@example.com',
    'metode'     => 'tunai',
    'latitude'   => 'abc',
    'longitude'  => '112.614585',
    'items'      => $itemValid,
], $meja);
check($resKoordSalah['status'] === 422, 'CheckoutService menolak (422) bila koordinat tidak valid');

// Verifikasi dulu, lalu kirim koordinat luar radius -> harus ditolak 403 & mencabut sesi verifikasi
GeofenceService::verifikasiDanSimpanSesi(-7.943972, 112.614585);
$resLuarRadius = $checkoutSvc->proses([
    'csrf_token' => $csrf,
    'nama'       => 'Budi',
    'email'      => 'budi@example.com',
    'metode'     => 'tunai',
    'latitude'   => -7.945000,
    'longitude'  => 112.614585,
    'items'      => $itemValid,
], $meja);
check(
    $resLuarRadius['status'] === 403 && GeofenceService::sesiValid() === false,
    'CheckoutService menolak (403) dan mencabut sesi saat koordinat submit berada di luar 50 m'
);

// Checkout berhasil (201) dengan koordinat dalam radius 50 m
$resDalamRadius = $checkoutSvc->proses([
    'csrf_token' => csrf_token(),
    'nama'       => 'Siti',
    'email'      => 'siti@example.com',
    'metode'     => 'tunai',
    'latitude'   => -7.943972,
    'longitude'  => 112.614585,
    'items'      => $itemValid,
], $meja);
$orderId = (int) ($resDalamRadius['id'] ?? 0);
check(
    $resDalamRadius['status'] === 201 && $orderId > 0 && GeofenceService::sesiValid() === true,
    'CheckoutService berhasil (201) saat koordinat berada dalam radius 50 m',
    'status=' . $resDalamRadius['status'] . ' err=' . json_encode($resDalamRadius['errors'])
);

// Pastikan statusJson() tetap dapat diakses walau sesi geofence dicabut (pengecualian Gate)
GeofenceService::resetSesi();
$_GET = ['id' => (string) $orderId, 't' => tok($orderId)];
ob_start();
$pelCtrlStatus = new PelangganController($stubService);
$pelCtrlStatus->statusJson();
$statusJsonBody = json_decode((string) ob_get_clean(), true);
check(
    is_array($statusJsonBody) && ($statusJsonBody['ok'] ?? false) === true,
    'Rute statusJson() tidak diblokir Geofence Gate saat sesi geofence dicabut'
);

// 7. Header Permissions-Policy selektif, redirect subfolder/sesi, dan mode GEOFENCE_ENABLED=false tanpa tabel PostGIS
$headerDefault = kirim_header_keamanan();
$headerGeo     = kirim_header_keamanan(true);
check(
    ($headerDefault['Permissions-Policy'] ?? '') === 'camera=(), microphone=(), geolocation=()'
        && ($headerGeo['Permissions-Policy'] ?? '') === 'camera=(), microphone=(), geolocation=(self)',
    'kirim_header_keamanan() mengizinkan geolocation=(self) hanya saat diminta eksplisit'
);

check(
    GeofenceService::urlBerandaPublik('') === '/'
        && GeofenceService::urlBerandaPublik('/api/pelanggan') === '/'
        && GeofenceService::urlBerandaPublik('/PBL/PBL-QuickBrew/public') === '/PBL/PBL-QuickBrew/public/'
        && GeofenceService::urlBerandaPublik('/PBL/PBL-QuickBrew/public/api/pelanggan') === '/PBL/PBL-QuickBrew/public/',
    'GeofenceService::urlBerandaPublik() menormalkan root maupun subfolder dari endpoint API/web'
);

GeofenceService::resetSesi();
GeofenceService::simpanRedirectTujuan('/PBL/PBL-QuickBrew/public/?page=menu');
$redirectTersimpan = GeofenceService::ambilRedirectTujuan();
GeofenceService::resetSesi();
$redirectKosong = GeofenceService::ambilRedirectTujuan();
check(
    $redirectTersimpan === '/PBL/PBL-QuickBrew/public/?page=menu'
        && str_starts_with($redirectKosong, '/')
        && !str_contains($redirectKosong, '/api/'),
    'ambilRedirectTujuan() mengembalikan tujuan tersimpan atau fallback Beranda bersih'
);

putenv('GEOFENCE_ENABLED=false');
GeofenceService::resetSesi();
$statusTanpaPostgis = null;
$verifNonaktif      = null;
$errorNonaktif      = '';
$pdo->beginTransaction();
try {
    $pdo->exec('DROP TABLE lokasi_cafe');
    $statusTanpaPostgis = GeofenceService::statusSesi();
    $verifNonaktif      = GeofenceService::verifikasiDanSimpanSesi(-7.943972, 112.614585);
} catch (Throwable $e) {
    $errorNonaktif = $e->getMessage();
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

check(
    $errorNonaktif === ''
        && is_array($statusTanpaPostgis)
        && ($statusTanpaPostgis['geofence_enabled'] ?? null) === false
        && ($statusTanpaPostgis['verified'] ?? null) === true
        && array_key_exists('jarak_meter', $statusTanpaPostgis)
        && $statusTanpaPostgis['jarak_meter'] === null
        && is_string($statusTanpaPostgis['redirect'] ?? null)
        && str_starts_with($statusTanpaPostgis['redirect'], '/')
        && is_array($verifNonaktif)
        && ($verifNonaktif['diizinkan'] ?? false) === true,
    'Mode GEOFENCE_ENABLED=false tidak menyentuh tabel PostGIS pada statusSesi() & verifikasiDanSimpanSesi()',
    $errorNonaktif
);

unset($_SESSION['pesanan_saya'], $_SESSION['pesanan_terakhir']);
$resCheckoutNonaktif = $checkoutSvc->proses([
    'csrf_token' => csrf_token(),
    'nama'       => 'Andi',
    'email'      => 'andi@example.com',
    'metode'     => 'tunai',
    'items'      => $itemValid,
], $meja);
check(
    $resCheckoutNonaktif['status'] === 201,
    'Mode GEOFENCE_ENABLED=false mengizinkan checkout tunai (201) tanpa koordinat dan tanpa sesi terverifikasi',
    'status=' . $resCheckoutNonaktif['status'] . ' err=' . json_encode($resCheckoutNonaktif['errors'])
);
putenv('GEOFENCE_ENABLED=true');

echo "\nRingkasan PostGIS Geofencing: {$passed} lulus, {$failed} gagal.\n";
exit($failed > 0 ? 1 : 0);
