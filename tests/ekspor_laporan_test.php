<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

ob_start();

putenv('DB_NAME=quickbrew_test');
putenv('APP_ENV=development');
putenv('MIDTRANS_SERVER_KEY=DUMMY-SERVER-TEST');
putenv('MIDTRANS_CLIENT_KEY=DUMMY-CLIENT-TEST');
putenv('APP_SECRET=dummy-secret-ekspor-laporan-test');

$root = dirname(__DIR__);

require_once $root . '/config/config.php';
require_once $root . '/app/Helpers/helpers.php';
require_once $root . '/app/Models/MenuModel.php';
require_once $root . '/app/Models/PemesananModel.php';
require_once $root . '/app/Models/LaporanModel.php';
require_once $root . '/app/Controllers/Owner/OwnerLaporanController.php';

$pdo = db();

$activeDb = (string) $pdo
    ->query('SELECT current_database()')
    ->fetchColumn();

if ($activeDb !== 'quickbrew_test') {
    fwrite(STDERR, "Database testing tidak valid.\n");
    exit(1);
}

$passed = 0;
$failed = 0;

function check(bool $condition, string $label): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function requestLaporan(array $params): array
{
    $_GET = array_merge(['ajax' => '1'], $params);
    $_SERVER['REQUEST_METHOD'] = 'GET';

    http_response_code(200);

    ob_start();

    (new OwnerLaporanController())->index();

    $output = (string) ob_get_clean();

    return [
        'status' => http_response_code(),
        'body' => json_decode($output, true),
    ];
}

echo "=== Pengujian Ekspor Laporan ===\n";
echo "Database: {$activeDb}\n\n";

try {
    $pdo->beginTransaction();

    $admin = $pdo->query(
        "SELECT id, nama, username, role
         FROM pengguna
         WHERE role = 'admin'
         LIMIT 1"
    )->fetch(PDO::FETCH_ASSOC);

    $kasir = $pdo->query(
        "SELECT id, nama, username, role
         FROM pengguna
         WHERE role = 'kasir'
         LIMIT 1"
    )->fetch(PDO::FETCH_ASSOC);

    $mejaId = (int) $pdo->query(
        'SELECT id FROM meja ORDER BY id LIMIT 1'
    )->fetchColumn();

    if (!$admin || !$kasir || $mejaId <= 0) {
        throw new RuntimeException(
            'Data master testing tidak tersedia.'
        );
    }

    $tanggal = '2000-02-15';

    $params = [
        'dari' => $tanggal,
        'sampai' => $tanggal,
    ];

    $stmt = $pdo->prepare(
        'INSERT INTO pemesanan (
            meja_id,
            nama_pelanggan,
            email_pelanggan,
            total_harga,
            status_pemesanan,
            waktu_pemesanan
        ) VALUES (?, ?, ?, ?, ?, ?)'
    );

    for ($i = 1; $i <= 125; $i++) {
        $stmt->execute([
            $mejaId,
            'Ekspor Testing ' . $i,
            'ekspor' . $i . '@example.com',
            20000,
            'menunggu_pembayaran',
            $tanggal . ' 10:00:00',
        ]);
    }

    // 1. Akses tanpa login.
    $_SESSION = [];

    $res = requestLaporan(
        array_merge($params, ['export' => '1'])
    );

    check(
        $res['status'] === 401,
        'Ekspor tanpa login ditolak'
    );

    // 2. Akses kasir.
    $_SESSION['staf'] = $kasir;

    $res = requestLaporan(
        array_merge($params, ['export' => '1'])
    );

    check(
        $res['status'] === 403,
        'Ekspor oleh kasir ditolak'
    );

    // 3. Laporan biasa.
    $_SESSION['staf'] = $admin;

    $normal = requestLaporan($params);

    check(
        $normal['status'] === 200,
        'Laporan biasa berhasil'
    );

    $normalSnapshot = $normal['body']['snapshot'] ?? [];

    $normalTrx = $normalSnapshot['transaksi'] ?? [];

    check(
        count($normalTrx) === 100,
        'Laporan biasa tetap dibatasi 100 transaksi'
    );

    // 4. Ekspor seluruh transaksi.
    $export = requestLaporan(
        array_merge($params, ['export' => '1'])
    );

    check(
        $export['status'] === 200,
        'Ekspor laporan berhasil'
    );

    $snapshot = $export['body']['snapshot'] ?? [];

    $transaksi = $snapshot['transaksi'] ?? [];

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM pemesanan
         WHERE waktu_pemesanan >= ?
         AND waktu_pemesanan < ?'
    );

    $stmt->execute([
        $tanggal . ' 00:00:00',
        '2000-02-16 00:00:00',
    ]);

    $totalDatabase = (int) $stmt->fetchColumn();

    check(
        count($transaksi) >= 125,
        'Ekspor memuat lebih dari 100 transaksi'
    );

    check(
        count($transaksi) === $totalDatabase,
        'Jumlah transaksi ekspor sesuai database'
    );

    check(
        count(array_unique(array_column($transaksi, 'id')))
            === count($transaksi),
        'Tidak ada duplikasi transaksi'
    );

    check(
        ($snapshot['kpi']['total_pesanan'] ?? null)
            === $totalDatabase,
        'Total pesanan sesuai jumlah transaksi'
    );

    check(
        ($snapshot['kpi'] ?? null)
            === ($normalSnapshot['kpi'] ?? null),
        'Ringkasan ekspor konsisten dengan laporan biasa'
    );

    check(
        count($snapshot['pesanan_masuk'] ?? []) === 15,
        'Panel pesanan masuk tetap maksimal 15'
    );

    // 5. Periode ekspor maksimal 31 hari.
    $res = requestLaporan([
        'dari' => '2000-02-01',
        'sampai' => '2000-03-15',
        'export' => '1',
    ]);

    check(
        $res['status'] === 400,
        'Ekspor lebih dari 31 hari ditolak'
    );

    $res = requestLaporan([
        'dari' => '2000-02-01',
        'sampai' => '2000-03-02',
        'export' => '1',
    ]);

    check(
        $res['status'] === 200,
        'Ekspor tepat 31 hari diizinkan'
    );

} catch (Throwable $e) {
    $failed++;

    echo "[ERROR] " . $e->getMessage() . "\n";

} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION = [];
}

echo "\n========================================\n";
echo "Ekspor Laporan Test\n";
echo "Passed : {$passed}\n";
echo "Failed : {$failed}\n";
echo "Total  : " . ($passed + $failed) . "\n";
echo "========================================\n";

exit($failed > 0 ? 1 : 0);