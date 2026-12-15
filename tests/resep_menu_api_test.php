<?php

/**
 * Pengujian API resep menu dan add-on.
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
require_once APP_ROOT . '/app/Models/ResepMenuModel.php';
require_once APP_ROOT . '/app/Controllers/Kasir/ResepMenuController.php';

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

/**
 * Mencatat hasil pengujian.
 */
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
function requestResep(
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

    $controller = new ResepMenuController();
    $controller->index();

    $output = (string) ob_get_clean();

    return [
        'status' => http_response_code(),
        'body' => json_decode($output, true),
    ];
}

/**
 * Mengubah komposisi menjadi peta bahan dan takaran.
 */
function petaResep(array $items): array
{
    $hasil = [];

    foreach ($items as $item) {
        $hasil[(int) $item['bahan_baku_id']] =
            (float) $item['takaran'];
    }

    ksort($hasil, SORT_NUMERIC);

    return $hasil;
}

echo "=== Pengujian API Resep Menu dan Add-on ===\n";
echo "Database: {$activeDb}\n\n";

try {
    // Seluruh perubahan akan di-rollback.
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

    $menuId = (int) $pdo->query("
        SELECT id
          FROM menu
         ORDER BY id
         LIMIT 1
    ")->fetchColumn();

    if ($menuId <= 0) {
        throw new RuntimeException(
            'Menu testing tidak ditemukan.'
        );
    }

    $addonId = 'extra-shot';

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
    // 2. Persiapan bahan baku testing
    // =================================================

    $nama = 'Testing Resep ' . bin2hex(random_bytes(5));

    $bahanA = BahanBakuModel::create([
        'nama_bahan' => $nama . ' A',
        'satuan' => 'gram',
        'stok' => 1000,
        'stok_minimum' => 100,
        'aktif' => true,
    ], $staf['id']);

    $bahanB = BahanBakuModel::create([
        'nama_bahan' => $nama . ' B',
        'satuan' => 'ml',
        'stok' => 2000,
        'stok_minimum' => 200,
        'aktif' => true,
    ], $staf['id']);

    check(
        $bahanA > 0 && $bahanB > 0 && $bahanA !== $bahanB,
        'Bahan baku testing berhasil dibuat'
    );

    $stokAwalA = (float) BahanBakuModel::find($bahanA)['stok'];
    $stokAwalB = (float) BahanBakuModel::find($bahanB)['stok'];

    $mutasiAwalA = count(
        BahanBakuModel::mutasiTerbaru($bahanA)
    );

    $mutasiAwalB = count(
        BahanBakuModel::mutasiTerbaru($bahanB)
    );

    // =================================================
    // 3. Penyimpanan resep menu
    // =================================================

    ResepMenuModel::simpanResepMenu($menuId, [
        [
            'bahan_baku_id' => $bahanA,
            'takaran' => 18,
        ],
        [
            'bahan_baku_id' => $bahanB,
            'takaran' => 150.50,
        ],
    ]);

    $resep = ResepMenuModel::untukMenu($menuId);
    $peta = petaResep($resep);

    check(
        count($resep) === 2,
        'Penyimpanan dua komponen resep menu berhasil'
    );

    check(
        ($peta[$bahanA] ?? null) === 18.00,
        'Takaran bahan A sesuai'
    );

    check(
        ($peta[$bahanB] ?? null) === 150.50,
        'Takaran desimal bahan B sesuai'
    );

    ResepMenuModel::simpanResepMenu($menuId, [
        [
            'bahan_baku_id' => $bahanA,
            'takaran' => 20,
        ],
    ]);

    $resep = ResepMenuModel::untukMenu($menuId);
    $peta = petaResep($resep);

    check(
        count($resep) === 1,
        'Penyimpanan mengganti seluruh komposisi lama'
    );

    check(
        ($peta[$bahanA] ?? null) === 20.00,
        'Takaran resep menu berhasil diperbarui'
    );

    check(
        !isset($peta[$bahanB]),
        'Komponen yang tidak dikirim telah dihapus'
    );

    // =================================================
    // 4. Penyimpanan resep add-on
    // =================================================

    ResepMenuModel::simpanResepAddon($addonId, [
        [
            'bahan_baku_id' => $bahanA,
            'takaran' => 9,
        ],
    ]);

    $addons = ResepMenuModel::semuaAddon();
    $peta = petaResep($addons[$addonId]);

    check(
        count($addons[$addonId]) === 1,
        'Penyimpanan resep add-on berhasil'
    );

    check(
        ($peta[$bahanA] ?? null) === 9.00,
        'Takaran add-on sesuai'
    );

    ResepMenuModel::simpanResepAddon($addonId, [
        [
            'bahan_baku_id' => $bahanA,
            'takaran' => 10.50,
        ],
    ]);

    $addons = ResepMenuModel::semuaAddon();
    $peta = petaResep($addons[$addonId]);

    check(
        ($peta[$bahanA] ?? null) === 10.50,
        'Takaran add-on berhasil diperbarui'
    );

    check(
        ResepMenuModel::ketersediaanAddon()[$addonId] === true,
        'Add-on dengan stok mencukupi tersedia'
    );

    // =================================================
    // 5. Validasi model resep
    // =================================================

    $resepMenuSebelum = petaResep(
        ResepMenuModel::untukMenu($menuId)
    );

    $resepAddonSebelum = petaResep(
        ResepMenuModel::semuaAddon()[$addonId]
    );

    $invalidTakaran = [
        'Takaran nol' => 0,
        'Takaran negatif' => -10,
        'Takaran lebih dari dua desimal' => 18.123,
        'Takaran boolean' => true,
        'Takaran string tidak valid' => '18abc',
        'Takaran null' => null,
        'Takaran array' => [18],
        'Takaran melebihi kapasitas database' => 100000000,
        'Takaran infinity' => INF,
        'Takaran NaN' => NAN,
    ];

    foreach ($invalidTakaran as $label => $takaran) {
        $items = [
            [
                'bahan_baku_id' => $bahanA,
                'takaran' => $takaran,
            ],
        ];

        expectInvalid(
            fn () => ResepMenuModel::simpanResepMenu(
                $menuId,
                $items
            ),
            "{$label} pada resep menu ditolak"
        );

        expectInvalid(
            fn () => ResepMenuModel::simpanResepAddon(
                $addonId,
                $items
            ),
            "{$label} pada resep add-on ditolak"
        );
    }

    $invalidIds = [
        'ID nol' => 0,
        'ID negatif' => -1,
        'ID desimal' => 1.5,
        'ID boolean' => true,
        'ID string tidak valid' => 'abc',
        'ID melebihi batas integer' => 2147483648,
    ];

    foreach ($invalidIds as $label => $id) {
        expectInvalid(
            fn () => ResepMenuModel::simpanResepMenu(
                $menuId,
                [
                    [
                        'bahan_baku_id' => $id,
                        'takaran' => 18,
                    ],
                ]
            ),
            "{$label} ditolak"
        );
    }

    $duplikat = [
        [
            'bahan_baku_id' => $bahanA,
            'takaran' => 18,
        ],
        [
            'bahan_baku_id' => $bahanA,
            'takaran' => 20,
        ],
    ];

    expectInvalid(
        fn () => ResepMenuModel::simpanResepMenu(
            $menuId,
            $duplikat
        ),
        'Bahan duplikat pada resep menu ditolak'
    );

    expectInvalid(
        fn () => ResepMenuModel::simpanResepAddon(
            $addonId,
            $duplikat
        ),
        'Bahan duplikat pada resep add-on ditolak'
    );

    $bahanTidakAda = [
        [
            'bahan_baku_id' => 2147483647,
            'takaran' => 18,
        ],
    ];

    expectInvalid(
        fn () => ResepMenuModel::simpanResepMenu(
            $menuId,
            $bahanTidakAda
        ),
        'Bahan tidak ditemukan pada resep menu ditolak'
    );

    expectInvalid(
        fn () => ResepMenuModel::simpanResepAddon(
            $addonId,
            $bahanTidakAda
        ),
        'Bahan tidak ditemukan pada resep add-on ditolak'
    );

    expectInvalid(
        fn () => ResepMenuModel::simpanResepAddon(
            'addon-invalid',
            [
                [
                    'bahan_baku_id' => $bahanA,
                    'takaran' => 10,
                ],
            ]
        ),
        'ID add-on tidak dikenal ditolak'
    );

    check(
        petaResep(ResepMenuModel::untukMenu($menuId))
            === $resepMenuSebelum,
        'Validasi gagal tidak mengubah resep menu'
    );

    check(
        petaResep(ResepMenuModel::semuaAddon()[$addonId])
            === $resepAddonSebelum,
        'Validasi gagal tidak mengubah resep add-on'
    );

    // =================================================
    // 6. Pengujian seluruh action GET
    // =================================================

    $actions = [
        'dashboard',
        'list_menu',
        'show_menu',
        'list_addon',
        'show_addon',
    ];

    foreach ($actions as $action) {
        $response = requestResep([
            'action' => $action,
            'menu_id' => (string) $menuId,
            'addon_id' => $addonId,
        ]);

        check(
            $response['status'] === 200
            && ($response['body']['success'] ?? null) === true
            && is_array($response['body']['data'] ?? null),
            "GET {$action} berhasil"
        );
    }

    $response = requestResep();

    $data = $response['body']['data'] ?? [];

    check(
        $response['status'] === 200
        && isset(
            $data['resep_menu'],
            $data['resep_addon'],
            $data['bahan_baku'],
            $data['csrf_token']
        ),
        'Default GET menampilkan dashboard lengkap'
    );

    $csrf = $data['csrf_token'] ?? '';

    check(
        is_string($csrf)
        && strlen($csrf) === 64
        && csrf_check($csrf),
        'Dashboard menyediakan token CSRF valid'
    );

    $response = requestResep([
        'action' => 'show_menu',
        'menu_id' => (string) $menuId,
    ]);

    $data = $response['body']['data'] ?? [];

    check(
        ($data['menu_id'] ?? null) === $menuId
        && ($data['jumlah_bahan'] ?? null) === 1
        && ($data['memiliki_resep'] ?? null) === true,
        'Struktur detail resep menu sesuai'
    );

    check(
        petaResep($data['items'] ?? [])
            === $resepMenuSebelum,
        'Respons API menampilkan komposisi menu yang benar'
    );

    $response = requestResep([
        'action' => 'show_addon',
        'addon_id' => $addonId,
    ]);

    $data = $response['body']['data'] ?? [];

    check(
        ($data['addon_id'] ?? null) === $addonId
        && ($data['tersedia'] ?? null) === true
        && ($data['jumlah_bahan'] ?? null) === 1,
        'Struktur detail resep add-on sesuai'
    );

    check(
        petaResep($data['items'] ?? [])
            === $resepAddonSebelum,
        'Respons API menampilkan komposisi add-on yang benar'
    );

    // =================================================
    // 7. Validasi parameter GET
    // =================================================

    $invalidCases = [
        'Action tidak dikenal' => [
            'action' => 'testing',
        ],
        'Action berupa array' => [
            'action' => ['dashboard'],
        ],
        'Menu ID kosong' => [
            'action' => 'show_menu',
        ],
        'Menu ID negatif' => [
            'action' => 'show_menu',
            'menu_id' => '-1',
        ],
        'Menu ID nol' => [
            'action' => 'show_menu',
            'menu_id' => '0',
        ],
        'Menu ID string tidak valid' => [
            'action' => 'show_menu',
            'menu_id' => 'abc',
        ],
        'Menu ID berupa array' => [
            'action' => 'show_menu',
            'menu_id' => ['1'],
        ],
        'Add-on ID kosong' => [
            'action' => 'show_addon',
        ],
        'Add-on ID tidak dikenal' => [
            'action' => 'show_addon',
            'addon_id' => 'invalid',
        ],
        'Add-on ID berupa array' => [
            'action' => 'show_addon',
            'addon_id' => ['extra-shot'],
        ],
    ];

    foreach ($invalidCases as $label => $params) {
        $response = requestResep($params);

        check(
            $response['status'] === 400
            && ($response['body']['success'] ?? null) === false,
            "{$label} ditolak"
        );
    }

    $response = requestResep([
        'action' => 'show_menu',
        'menu_id' => '2147483647',
    ]);

    check(
        $response['status'] === 404,
        'Menu tidak ditemukan menghasilkan HTTP 404'
    );

    // =================================================
    // 8. HTTP method dan keamanan CSRF
    // =================================================

    foreach (['POST', 'PATCH', 'DELETE'] as $method) {
        $response = requestResep(
            ['action' => 'update_menu'],
            $method
        );

        check(
            $response['status'] === 405,
            "HTTP method {$method} ditolak"
        );
    }

    $response = requestResep([
        'action' => 'update_menu',
    ]);

    check(
        $response['status'] === 405,
        'GET untuk update menu ditolak'
    );

    $response = requestResep(
        ['action' => 'list_menu'],
        'PUT'
    );

    check(
        $response['status'] === 405,
        'PUT untuk list menu ditolak'
    );

    $response = requestResep([], 'PUT');

    check(
        $response['status'] === 400,
        'PUT tanpa action ditolak'
    );

    foreach (['update_menu', 'update_addon'] as $action) {
        $response = requestResep(
            ['action' => $action],
            'PUT',
            $csrf,
            'text/plain'
        );

        check(
            $response['status'] === 415,
            "{$action} dengan Content-Type salah ditolak"
        );

        $response = requestResep(
            ['action' => $action],
            'PUT'
        );

        check(
            $response['status'] === 403,
            "{$action} tanpa CSRF ditolak"
        );

        $response = requestResep(
            ['action' => $action],
            'PUT',
            'token-salah'
        );

        check(
            $response['status'] === 403,
            "{$action} dengan CSRF salah ditolak"
        );

        $response = requestResep(
            ['action' => $action],
            'PUT',
            $csrf
        );

        check(
            $response['status'] === 400
            && ($response['body']['message'] ?? null)
                === 'Body JSON tidak valid.',
            "{$action} dengan CSRF valid lolos ke validasi JSON"
        );
    }

    // =================================================
    // 9. Integritas stok dan riwayat mutasi
    // =================================================

    check(
        (float) BahanBakuModel::find($bahanA)['stok']
            === $stokAwalA,
        'Perubahan resep tidak mengurangi stok bahan A'
    );

    check(
        (float) BahanBakuModel::find($bahanB)['stok']
            === $stokAwalB,
        'Perubahan resep tidak mengurangi stok bahan B'
    );

    check(
        count(BahanBakuModel::mutasiTerbaru($bahanA))
            === $mutasiAwalA,
        'Perubahan resep tidak menambah mutasi bahan A'
    );

    check(
        count(BahanBakuModel::mutasiTerbaru($bahanB))
            === $mutasiAwalB,
        'Perubahan resep tidak menambah mutasi bahan B'
    );

    // =================================================
    // 10. Integrasi perhitungan kebutuhan bahan
    // =================================================

    // Resep dasar: 20 gram.
    // Add-on: 10.50 gram.
    // Jumlah pesanan: 2.
    // Total: (20 + 10.50) * 2 = 61 gram.

    $lines = [
        [
            'menu_id' => $menuId,
            'jumlah' => 2,
            'nama_menu' => 'Menu Testing',
            'addons' => [$addonId],
        ],
    ];

    $hasil = ResepMenuModel::hitungKebutuhanPesanan(
        $lines
    );

    check(
        (float) ($hasil['kebutuhan'][$bahanA] ?? 0)
            === 61.00,
        'Kebutuhan resep dasar dan add-on dihitung benar'
    );

    check(
        count($hasil['kebutuhan']) === 1,
        'Kebutuhan bahan yang sama berhasil diagregasi'
    );

    $ketersediaan = ResepMenuModel::cekKetersediaanUntukLines(
        $lines
    );

    check(
        $ketersediaan['cukup'] === true,
        'Pesanan dengan stok mencukupi dinyatakan cukup'
    );

    $lines[0]['jumlah'] = 1000;

    $ketersediaan = ResepMenuModel::cekKetersediaanUntukLines(
        $lines
    );

    check(
        $ketersediaan['cukup'] === false
        && count($ketersediaan['kekurangan']) > 0,
        'Pesanan melebihi stok dinyatakan tidak cukup'
    );

    // =================================================
    // 11. Pengujian bahan baku tidak aktif
    // =================================================

    BahanBakuModel::update($bahanA, [
        'aktif' => false,
    ]);

    check(
        ResepMenuModel::ketersediaanAddon()[$addonId] === false,
        'Add-on dengan bahan tidak aktif tidak tersedia'
    );

    $response = requestResep([
        'action' => 'show_addon',
        'addon_id' => $addonId,
    ]);

    check(
        $response['status'] === 200
        && ($response['body']['data']['tersedia'] ?? null)
            === false,
        'API menampilkan status add-on tidak tersedia'
    );

    $lines[0]['jumlah'] = 1;

    $ketersediaan = ResepMenuModel::cekKetersediaanUntukLines(
        $lines
    );

    check(
        $ketersediaan['cukup'] === false,
        'Bahan tidak aktif tidak dapat memenuhi pesanan'
    );

    BahanBakuModel::update($bahanA, [
        'aktif' => true,
    ]);

    check(
        ResepMenuModel::ketersediaanAddon()[$addonId] === true,
        'Add-on kembali tersedia setelah bahan diaktifkan'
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