<?php

/**
 * Pengujian API laporan penjualan khusus admin.
 * Hanya menggunakan database quickbrew_test.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

ini_set('session.save_path', sys_get_temp_dir());
ob_start();

putenv('DB_NAME=quickbrew_test');
putenv('MIDTRANS_SERVER_KEY=DUMMY-Mid-server-UNITTEST-ONLY-000000');
putenv('MIDTRANS_CLIENT_KEY=DUMMY-Mid-client-UNITTEST-ONLY-000000');
putenv('MIDTRANS_PROD=false');
putenv('APP_SECRET=dummy-app-secret-unittest-only-0123456789');

$root = dirname(__DIR__);

require_once $root . '/config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/LaporanModel.php';
require_once APP_ROOT . '/app/Controllers/Admin/LaporanController.php';

// Pastikan koneksi hanya menggunakan database pengujian.
$pdo = db();
$activeDb = (string) $pdo->query(
    'SELECT current_database()'
)->fetchColumn();

if ($activeDb !== 'quickbrew_test') {
    fwrite(
        STDERR,
        "KEAMANAN: Koneksi aktif bukan quickbrew_test.\n"
    );
    exit(1);
}

$passed = 0;
$failed = 0;

function check(bool $cond, string $label): void
{
    global $passed, $failed;

    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

/**
 * Simulasi request API melalui controller.
 */
function requestLaporan(
    array $params,
    string $method = 'GET'
): array {
    $_GET = $params;
    $_SERVER['REQUEST_METHOD'] = $method;

    http_response_code(200);

    ob_start();

    $controller = new AdminLaporanController();
    $controller->index();

    $output = (string) ob_get_clean();

    return [
        'status' => http_response_code(),
        'body' => json_decode($output, true),
    ];
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

echo "=== Pengujian API Laporan Penjualan ===\n";
echo "Database: {$activeDb}\n\n";

// =====================================================
// 1. Pengujian autentikasi dan role
// =====================================================

$_SESSION = [];

ob_start();
$unauthorized = wajib_admin_api(false);
$jsonUnauthorized = json_decode(
    (string) ob_get_clean(),
    true
);

check(
    $unauthorized === null
    && http_response_code() === 401
    && ($jsonUnauthorized['success'] ?? null) === false,
    'Akses tanpa login ditolak dengan HTTP 401'
);

$akunKasir = db()->query(
    "SELECT id, nama, username, role
     FROM pengguna
     WHERE role = 'kasir'
     ORDER BY id
     LIMIT 1"
)->fetch(PDO::FETCH_ASSOC);

if (!$akunKasir) {
    throw new RuntimeException(
        'Akun kasir testing tidak ditemukan.'
    );
}

$_SESSION['staf'] = $akunKasir;

ob_start();
$forbidden = wajib_admin_api(false);
$jsonForbidden = json_decode(
    (string) ob_get_clean(),
    true
);

check(
    $forbidden === null
    && http_response_code() === 403
    && ($jsonForbidden['success'] ?? null) === false,
    'Role kasir ditolak dengan HTTP 403'
);

$akunAdmin = db()->query(
    "SELECT id, nama, username, role
     FROM pengguna
     WHERE role = 'admin'
     ORDER BY id
     LIMIT 1"
)->fetch(PDO::FETCH_ASSOC);

if (!$akunAdmin) {
    throw new RuntimeException(
        'Akun admin testing tidak ditemukan.'
    );
}

$_SESSION['staf'] = $akunAdmin;

check(
    wajib_admin_api(false) !== null,
    'Role admin diizinkan mengakses API'
);

// Parameter tanggal pengujian.
$params = [
    'dari' => '2026-05-10',
    'sampai' => '2026-05-12',
];

// =====================================================
// 2. Pengujian seluruh action laporan
// =====================================================

$actions = [
    'ringkasan',
    'harian',
    'menu_terlaris',
    'per_jam',
    'per_metode',
    'per_kategori',
    'dashboard',
];

$hasil = [];

foreach ($actions as $action) {
    $response = requestLaporan(
        array_merge($params, ['action' => $action])
    );

    check(
        $response['status'] === 200
        && ($response['body']['success'] ?? null) === true
        && is_array($response['body']['data'] ?? null),
        "Action {$action} mengembalikan HTTP 200"
    );

    $hasil[$action] = $response['body']['data'] ?? [];
}

// =====================================================
// 3. Pengujian struktur dan konsistensi response
// =====================================================

$ringkasan = $hasil['ringkasan'];

check(
    isset(
        $ringkasan['periode'],
        $ringkasan['total_pendapatan'],
        $ringkasan['jumlah_transaksi'],
        $ringkasan['item_terjual'],
        $ringkasan['rata_rata_nilai'],
        $ringkasan['periode_sebelumnya'],
        $ringkasan['perbandingan']
    ),
    'Struktur response ringkasan lengkap'
);

check(
    count($hasil['harian']) === 3,
    'Laporan harian mengembalikan 3 tanggal'
);

check(
    count($hasil['per_jam']) === 24,
    'Laporan per jam mengembalikan 24 baris'
);

check(
    array_sum(array_column(
        $hasil['harian'],
        'total_pendapatan'
    )) === ($ringkasan['total_pendapatan'] ?? null),
    'Pendapatan harian konsisten dengan ringkasan'
);

check(
    array_sum(array_column(
        $hasil['per_metode'],
        'total_pendapatan'
    )) === ($ringkasan['total_pendapatan'] ?? null),
    'Pendapatan per metode konsisten dengan ringkasan'
);

check(
    array_sum(array_column(
        $hasil['per_jam'],
        'jumlah_transaksi'
    )) === ($ringkasan['jumlah_transaksi'] ?? null),
    'Jumlah transaksi per jam konsisten dengan ringkasan'
);

check(
    array_sum(array_column(
        $hasil['per_kategori'],
        'item_terjual'
    )) === ($ringkasan['item_terjual'] ?? null),
    'Item terjual per kategori konsisten dengan ringkasan'
);

foreach ($actions as $action) {
    if ($action === 'dashboard') {
        continue;
    }

    check(
        isset($hasil['dashboard'][$action])
        && $hasil['dashboard'][$action] === $hasil[$action],
        "Data dashboard {$action} konsisten"
    );
}

// =====================================================
// 4. Pengujian validasi parameter
// =====================================================

$invalidCases = [
    'Tanggal tidak diisi' => [
        'action' => 'ringkasan',
    ],

    'Format tanggal salah' => [
        'action' => 'ringkasan',
        'dari' => '10-05-2026',
        'sampai' => '2026-05-12',
    ],

    'Tanggal kalender tidak valid' => [
        'action' => 'ringkasan',
        'dari' => '2026-02-30',
        'sampai' => '2026-03-05',
    ],

    'Tanggal awal melebihi tanggal akhir' => [
        'action' => 'ringkasan',
        'dari' => '2026-05-12',
        'sampai' => '2026-05-10',
    ],

    'Rentang melebihi 366 hari' => [
        'action' => 'ringkasan',
        'dari' => '2025-01-01',
        'sampai' => '2026-05-12',
    ],

    'Action tidak valid' => array_merge(
        $params,
        ['action' => 'testing']
    ),

    'Limit nol' => array_merge(
        $params,
        ['action' => 'menu_terlaris', 'limit' => '0']
    ),

    'Limit melebihi 100' => array_merge(
        $params,
        ['action' => 'menu_terlaris', 'limit' => '101']
    ),

    'Limit bukan angka' => array_merge(
        $params,
        ['action' => 'menu_terlaris', 'limit' => 'abc']
    ),

    'Kategori ID negatif' => array_merge(
        $params,
        ['action' => 'menu_terlaris', 'kategori_id' => '-1']
    ),

    'Action berupa array' => array_merge(
        $params,
        ['action' => ['ringkasan']]
    ),

    'Tanggal berupa array' => array_merge(
        $params,
        ['action' => 'ringkasan', 'dari' => ['2026-05-10']]
    ),
];

foreach ($invalidCases as $label => $query) {
    $response = requestLaporan($query);

    check(
        $response['status'] === 400
        && ($response['body']['success'] ?? null) === false
        && array_key_exists('data', $response['body'])
        && $response['body']['data'] === null,
        "{$label} ditolak dengan HTTP 400"
    );
}

// =====================================================
// 5. Pengujian HTTP method
// =====================================================

foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
    $response = requestLaporan(
        array_merge($params, ['action' => 'ringkasan']),
        $method
    );

    check(
        $response['status'] === 405
        && ($response['body']['success'] ?? null) === false,
        "HTTP {$method} ditolak dengan HTTP 405"
    );
}

// =====================================================
// 6. Pengujian filter dan action default
// =====================================================

$response = requestLaporan(array_merge(
    $params,
    ['action' => 'menu_terlaris', 'limit' => '1']
));

check(
    $response['status'] === 200
    && is_array($response['body']['data'] ?? null)
    && count($response['body']['data']) <= 1,
    'Filter limit=1 mengembalikan maksimal 1 menu'
);

$response = requestLaporan($params);

check(
    $response['status'] === 200
    && ($response['body']['data'] ?? null)
        === $hasil['dashboard'],
    'Tanpa action mengembalikan dashboard'
);

$response = requestLaporan([
    'action' => 'harian',
    'dari' => '2026-05-10',
    'sampai' => '2026-05-10',
]);

check(
    $response['status'] === 200
    && count($response['body']['data'] ?? []) === 1,
    'Tanggal awal dan akhir sama menghasilkan 1 hari'
);

// =====================================================
// Ringkasan hasil pengujian
// =====================================================

$_SESSION = [];

if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

echo "\n=== Ringkasan Pengujian ===\n";
echo "{$passed} lulus, {$failed} gagal.\n";

ob_end_flush();

exit($failed === 0 ? 0 : 1);
