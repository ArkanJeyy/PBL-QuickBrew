<?php

/**
 * Pengujian API bahan baku dan batas restok harian.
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
require_once APP_ROOT . '/app/Models/BahanBakuModel.php';
require_once APP_ROOT . '/app/Controllers/Kasir/BahanBakuController.php';

$pdo = db();

$activeDb = (string) $pdo->query(
    'SELECT current_database()'
)->fetchColumn();

if ($activeDb !== 'quickbrew_test') {
    fwrite(STDERR, "KEAMANAN: Database bukan quickbrew_test.\n");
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
 * Memastikan operasi ditolak dengan InvalidArgumentException.
 */
function expectInvalid(callable $callback, string $label): void
{
    try {
        $callback();
        check(false, $label);
    } catch (InvalidArgumentException $e) {
        check(true, $label);
    }
}

/**
 * Simulasi request melalui controller.
 */
function requestBahan(
    array $params = [],
    string $method = 'GET',
    ?string $csrf = null,
    string $contentType = 'application/json'
): array {
    $_GET = $params;
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['CONTENT_TYPE'] = $contentType;

    unset($_SERVER['HTTP_X_CSRF_TOKEN']);

    if ($csrf !== null) {
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $csrf;
    }

    http_response_code(200);

    ob_start();

    $controller = new BahanBakuController();
    $controller->index();

    $output = (string) ob_get_clean();

    return [
        'status' => http_response_code(),
        'body' => json_decode($output, true),
    ];
}

echo "=== Pengujian API Bahan Baku ===\n";
echo "Database: {$activeDb}\n\n";

try {
    // Seluruh perubahan data testing akan di-rollback.
    $pdo->beginTransaction();

    $staf = $pdo->query("
        SELECT id, nama, username, role
          FROM pengguna
         WHERE role IN ('kasir', 'admin')
         ORDER BY id
         LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);

    if (!$staf) {
        throw new RuntimeException(
            'Akun staf testing tidak ditemukan.'
        );
    }

    $staf['id'] = (int) $staf['id'];

    // =================================================
    // 1. Autentikasi dan otorisasi
    // =================================================

    $_SESSION = [];

    ob_start();
    $auth = wajib_role_api(['kasir', 'admin'], false);
    ob_end_clean();

    check(
        $auth === null && http_response_code() === 401,
        'Akses tanpa login ditolak'
    );

    $_SESSION['staf'] = $staf;
    $_SESSION['staf']['id'] = -1;

    ob_start();
    $auth = wajib_role_api(['kasir', 'admin'], false);
    ob_end_clean();

    check(
        $auth === null
        && http_response_code() === 401
        && !isset($_SESSION['staf']),
        'Session dengan akun tidak ditemukan ditolak'
    );

    foreach (['kasir', 'admin'] as $role) {
        $stmt = $pdo->prepare(
            'SELECT id, nama, username, role
            FROM pengguna
            WHERE role = ?
            ORDER BY id
            LIMIT 1'
        );

        $stmt->execute([$role]);
        $akunUji = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$akunUji) {
            throw new RuntimeException(
                "Akun testing {$role} tidak ditemukan."
            );
        }

        $_SESSION['staf'] = $akunUji;

        $auth = wajib_role_api(['kasir', 'admin'], false);

        check(
            $auth !== null && $auth['role'] === $role,
            "Role {$role} diizinkan"
        );
    }

    $_SESSION['staf'] = $staf;

    // =================================================
    // 2. Pengujian batas satuan
    // =================================================

    $batasSatuan = [
        'gram' => 5000.00,
        'ml' => 5000.00,
        'pcs' => 200.00,
        'loyang' => 10.00,
    ];

    foreach ($batasSatuan as $satuan => $batas) {
        check(
            BahanBakuModel::batasRestokHarian($satuan) === $batas,
            "Batas harian satuan {$satuan} sesuai"
        );
    }

    expectInvalid(
        fn () => BahanBakuModel::batasRestokHarian('kg'),
        'Satuan kg ditolak'
    );

    // =================================================
    // 3. Create dan stok awal
    // =================================================

    $nama = 'Testing API ' . bin2hex(random_bytes(5));

    $id = BahanBakuModel::create([
        'nama_bahan' => $nama,
        'satuan' => 'gram',
        'stok' => 1000,
        'stok_minimum' => 200,
        'aktif' => true,
    ], $staf['id']);

    check($id > 0, 'Create bahan baku berhasil');

    $bahan = BahanBakuModel::find($id);

    check(
        (float) $bahan['stok'] === 1000.00,
        'Stok awal sesuai'
    );

    check(
        (float) $bahan['restok_hari_ini'] === 1000.00,
        'Stok awal dihitung dalam kuota'
    );

    check(
        (float) $bahan['sisa_restok_harian'] === 4000.00,
        'Sisa kuota awal sesuai'
    );

    expectInvalid(
        fn () => BahanBakuModel::create([
            'nama_bahan' => $nama . ' Invalid',
            'satuan' => 'gram',
            'stok' => 5001,
        ], $staf['id']),
        'Stok awal melebihi batas ditolak'
    );

    // =================================================
    // 4. Update metadata
    // =================================================

    check(
        BahanBakuModel::update($id, [
            'nama_bahan' => $nama . ' Updated',
            'stok_minimum' => 300,
        ]),
        'Update metadata berhasil'
    );

    $bahan = BahanBakuModel::find($id);

    check(
        (float) $bahan['stok_minimum'] === 300.00
        && (float) $bahan['stok'] === 1000.00,
        'Update metadata tidak mengubah stok'
    );

    expectInvalid(
        fn () => BahanBakuModel::update($id, [
            'satuan' => 'ml',
        ]),
        'Perubahan satuan ditolak'
    );

    // =================================================
    // 5. Akumulasi restok harian
    // =================================================

    $hasil = BahanBakuModel::restok(
        $id,
        2500,
        $staf['id'],
        'Testing restok pertama'
    );

    check(
        (float) $hasil['stok'] === 3500.00,
        'Restok pertama berhasil'
    );

    check(
        (float) $hasil['sisa_restok_harian'] === 1500.00,
        'Sisa kuota setelah restok sesuai'
    );

    expectInvalid(
        fn () => BahanBakuModel::restok(
            $id, 1501, $staf['id']
        ),
        'Restok melebihi sisa kuota ditolak'
    );

    check(
        (float) BahanBakuModel::find($id)['stok'] === 3500.00,
        'Restok gagal tidak mengubah stok'
    );

    $hasil = BahanBakuModel::restok(
        $id,
        1500,
        $staf['id'],
        'Testing restok kedua'
    );

    check(
        (float) $hasil['stok'] === 5000.00,
        'Restok tepat sebesar sisa kuota berhasil'
    );

    check(
        (float) $hasil['sisa_restok_harian'] === 0.00,
        'Sisa kuota menjadi nol'
    );

    expectInvalid(
        fn () => BahanBakuModel::restok(
            $id, 0.01, $staf['id']
        ),
        'Restok setelah kuota habis ditolak'
    );

    expectInvalid(
        fn () => BahanBakuModel::restok(
            $id, 0, $staf['id']
        ),
        'Restok nol ditolak'
    );

    expectInvalid(
        fn () => BahanBakuModel::restok(
            $id, -100, $staf['id']
        ),
        'Restok negatif ditolak'
    );

    // =================================================
    // 6. Audit mutasi
    // =================================================

    $mutasi = BahanBakuModel::mutasiTerbaru($id);

    check(
        count($mutasi) === 3,
        'Hanya tiga mutasi berhasil yang tercatat'
    );

    check(
        (float) array_sum(
            array_column($mutasi, 'perubahan')
        ) === 5000.00,
        'Total mutasi masuk sesuai'
    );

    check(
        count(array_filter(
            $mutasi,
            fn ($m) => $m['jenis'] === 'masuk'
        )) === 3,
        'Jenis mutasi restok sesuai'
    );

    check(
        count(array_filter(
            $mutasi,
            fn ($m) => $m['pengguna_id'] === $staf['id']
        )) === 3,
        'Pengguna pencatat mutasi sesuai'
    );

    // =================================================
    // 7. Pengujian satuan lainnya
    // =================================================

    foreach (['ml', 'pcs', 'loyang'] as $satuan) {
        $batas = $batasSatuan[$satuan];

        $idLain = BahanBakuModel::create([
            'nama_bahan' => $nama . ' ' . $satuan,
            'satuan' => $satuan,
            'stok' => 0,
        ], $staf['id']);

        $hasil = BahanBakuModel::restok(
            $idLain,
            $batas,
            $staf['id']
        );

        check(
            (float) $hasil['stok'] === $batas
            && (float) $hasil['sisa_restok_harian'] === 0.00,
            "Restok maksimal {$satuan} berhasil"
        );

        expectInvalid(
            fn () => BahanBakuModel::restok(
                $idLain, 1, $staf['id']
            ),
            "Restok melebihi kuota {$satuan} ditolak"
        );
    }

    // =================================================
    // 8. Pengujian endpoint GET
    // =================================================

    $actions = [
        'dashboard',
        'list',
        'show',
        'ringkasan',
        'mutasi',
    ];

    foreach ($actions as $action) {
        $response = requestBahan([
            'action' => $action,
            'id' => (string) $id,
        ]);

        check(
            $response['status'] === 200
            && ($response['body']['success'] ?? null) === true
            && is_array($response['body']['data'] ?? null),
            "GET {$action} berhasil"
        );
    }

    $response = requestBahan([
        'action' => 'show',
        'id' => (string) $id,
    ]);

    $data = $response['body']['data'] ?? [];

    check(
        isset(
            $data['batas_restok_harian'],
            $data['restok_hari_ini'],
            $data['sisa_restok_harian']
        ),
        'Respons detail memiliki informasi kuota'
    );

    $response = requestBahan();

    $csrf = $response['body']['data']['csrf_token'] ?? '';

    check(
        $response['status'] === 200
        && is_string($csrf)
        && strlen($csrf) === 64
        && csrf_check($csrf),
        'Dashboard menyediakan token CSRF valid'
    );

    // =================================================
    // 9. Validasi parameter GET
    // =================================================

    $invalidCases = [
        'Action tidak valid' => [
            'action' => 'testing',
        ],
        'Action berupa array' => [
            'action' => ['list'],
        ],
        'ID negatif' => [
            'action' => 'show',
            'id' => '-1',
        ],
        'ID kosong' => [
            'action' => 'show',
        ],
        'Limit nol' => [
            'action' => 'mutasi',
            'limit' => '0',
        ],
        'Limit melebihi 200' => [
            'action' => 'mutasi',
            'limit' => '201',
        ],
        'Filter aktif tidak valid' => [
            'action' => 'list',
            'hanya_aktif' => 'abc',
        ],
    ];

    foreach ($invalidCases as $label => $params) {
        $response = requestBahan($params);

        check(
            $response['status'] === 400
            && ($response['body']['success'] ?? null) === false,
            "{$label} ditolak"
        );
    }

    // =================================================
    // 10. HTTP method dan keamanan CSRF
    // =================================================

    $response = requestBahan(
        ['action' => 'update'],
        'POST'
    );

    check(
        $response['status'] === 405,
        'POST update ditolak'
    );

    $response = requestBahan(
        ['action' => 'restok'],
        'PATCH'
    );

    check(
        $response['status'] === 405,
        'PATCH restok ditolak'
    );

    $response = requestBahan([], 'DELETE');

    check(
        $response['status'] === 405,
        'DELETE ditolak'
    );

    $response = requestBahan(
        ['action' => 'create'],
        'POST',
        $csrf,
        'text/plain'
    );

    check(
        $response['status'] === 415,
        'Content-Type tidak valid ditolak'
    );

    foreach (['create', 'update', 'restok'] as $action) {
        $method = $action === 'update' ? 'PATCH' : 'POST';

        $response = requestBahan(
            ['action' => $action],
            $method
        );

        check(
            $response['status'] === 403,
            "{$action} tanpa CSRF ditolak"
        );

        $response = requestBahan(
            ['action' => $action],
            $method,
            'token-salah'
        );

        check(
            $response['status'] === 403,
            "{$action} dengan CSRF salah ditolak"
        );
    }

    $response = requestBahan(
        ['action' => 'create'],
        'POST',
        $csrf
    );

    check(
        $response['status'] === 400
        && ($response['body']['message'] ?? null)
            === 'Body JSON tidak valid.',
        'CSRF valid lolos ke validasi body JSON'
    );

    // =================================================
    // 11. Pengujian pergantian tanggal
    // =================================================

    $pdo->prepare("
        UPDATE mutasi_stok_bahan
           SET waktu = CURRENT_DATE - INTERVAL '1 day'
         WHERE bahan_baku_id = ?
    ")->execute([$id]);

    check(
        BahanBakuModel::totalRestokHariIni($id) === 0.00,
        'Mutasi kemarin tidak dihitung dalam kuota hari ini'
    );

    $bahan = BahanBakuModel::find($id);

    check(
        (float) $bahan['sisa_restok_harian'] === 5000.00,
        'Kuota kembali penuh pada hari berikutnya'
    );

    $hasil = BahanBakuModel::restok(
        $id,
        5000,
        $staf['id']
    );

    check(
        (float) $hasil['stok'] === 10000.00,
        'Stok boleh melebihi batas restok harian'
    );

    check(
        (float) $hasil['sisa_restok_harian'] === 0.00,
        'Kuota hari baru dihitung dengan benar'
    );

} catch (Throwable $e) {
    $failed++;

    echo "\n[ERROR] " . $e->getMessage() . "\n";

} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION = [];

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

echo "\n=== Ringkasan Pengujian ===\n";
echo "{$passed} lulus, {$failed} gagal.\n";

ob_end_flush();

exit($failed === 0 ? 0 : 1);