<?php

/**
 * Pengujian API dan model stok opname.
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
require_once APP_ROOT . '/app/Models/StokOpnameModel.php';
require_once APP_ROOT . '/app/Controllers/Kasir/StokOpnameController.php';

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
 * Memastikan operasi ditolak dengan exception yang sesuai.
 *
 * SAVEPOINT digunakan karena model berada di dalam
 * transaksi utama pengujian.
 */
function expectException(
    callable $callback,
    string $exceptionClass,
    string $label
): void {
    global $pdo;

    $pdo->exec('SAVEPOINT test_exception');

    try {
        $callback();
        check(false, $label);

    } catch (Throwable $e) {
        check(
            $e instanceof $exceptionClass,
            $label
        );

    } finally {
        $pdo->exec(
            'ROLLBACK TO SAVEPOINT test_exception'
        );

        $pdo->exec(
            'RELEASE SAVEPOINT test_exception'
        );
    }
}

/**
 * Simulasi request melalui controller.
 */
function requestOpname(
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

    $controller = new StokOpnameController();
    $controller->index();

    $output = (string) ob_get_clean();

    return [
        'status' => http_response_code(),
        'body' => json_decode($output, true),
    ];
}

/**
 * Mengambil item berdasarkan ID bahan baku.
 */
function cariItem(array $opname, int $bahanId): ?array
{
    foreach ($opname['items'] as $item) {
        if ((int) $item['bahan_baku_id'] === $bahanId) {
            return $item;
        }
    }

    return null;
}

/**
 * Membuat daftar hasil hitung berdasarkan snapshot.
 */
function hitungSemua(
    int $opnameId,
    array $perubahan = []
): array {
    $opname = StokOpnameModel::detail($opnameId);
    $items = [];

    foreach ($opname['items'] as $item) {
        $bahanId = (int) $item['bahan_baku_id'];

        $items[] = [
            'bahan_baku_id' => $bahanId,
            'stok_fisik' => $perubahan[$bahanId]
                ?? (float) $item['stok_sistem'],
        ];
    }

    return $items;
}

/**
 * Mengambil stok aktual bahan.
 */
function stokAktual(int $bahanId): float
{
    return (float) BahanBakuModel::find($bahanId)['stok'];
}

/**
 * Mengambil mutasi berdasarkan sesi opname.
 */
function mutasiOpname(int $opnameId): array
{
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT *
          FROM mutasi_stok_bahan
         WHERE stok_opname_id = ?
           AND jenis = 'opname'
         ORDER BY id ASC
    ");

    $stmt->execute([$opnameId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

echo "=== Pengujian API Stok Opname ===\n";
echo "Database: {$activeDb}\n\n";

try {
    // Seluruh perubahan akan di-rollback.
    $pdo->beginTransaction();

    // Mengisolasi draft lama dari pengujian.
    // Perubahan ini juga akan di-rollback.
    $pdo->exec("
        UPDATE stok_opname
           SET status = 'batal'
         WHERE status = 'draft'
    ");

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
    $penggunaId = $staf['id'];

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

    $nama = 'Testing Opname ' . bin2hex(random_bytes(5));

    $bahanA = BahanBakuModel::create([
        'nama_bahan' => $nama . ' A',
        'satuan' => 'gram',
        'stok' => 1000,
        'stok_minimum' => 100,
        'aktif' => true,
    ], $penggunaId);

    $bahanB = BahanBakuModel::create([
        'nama_bahan' => $nama . ' B',
        'satuan' => 'ml',
        'stok' => 2000,
        'stok_minimum' => 200,
        'aktif' => true,
    ], $penggunaId);

    $bahanC = BahanBakuModel::create([
        'nama_bahan' => $nama . ' C',
        'satuan' => 'pcs',
        'stok' => 10,
        'stok_minimum' => 2,
        'aktif' => false,
    ], $penggunaId);

    check(
        $bahanA > 0 && $bahanB > 0 && $bahanC > 0,
        'Bahan baku testing berhasil dibuat'
    );

    check(
        StokOpnameModel::draftAktif() === null,
        'Tidak terdapat draft aktif sebelum pengujian'
    );

    // =================================================
    // 3. Validasi pembuatan draft
    // =================================================

    expectException(
        fn () => StokOpnameModel::buatDraft(0),
        InvalidArgumentException::class,
        'ID pengguna tidak valid ditolak'
    );

    expectException(
        fn () => StokOpnameModel::buatDraft(
            $penggunaId,
            null,
            '2026-02-30'
        ),
        InvalidArgumentException::class,
        'Tanggal kalender tidak valid ditolak'
    );

    expectException(
        fn () => StokOpnameModel::buatDraft(
            $penggunaId,
            null,
            date('Y-m-d', strtotime('+1 day'))
        ),
        InvalidArgumentException::class,
        'Tanggal masa depan ditolak'
    );

    expectException(
        fn () => StokOpnameModel::buatDraft(
            $penggunaId,
            str_repeat('a', 1001)
        ),
        InvalidArgumentException::class,
        'Catatan melebihi 1000 karakter ditolak'
    );

    expectException(
        fn () => StokOpnameModel::buatDraft(
            $penggunaId,
            "Catatan\0tidak valid"
        ),
        InvalidArgumentException::class,
        'Catatan dengan karakter NUL ditolak'
    );

    // =================================================
    // 4. Pembuatan draft dan snapshot stok
    // =================================================

    $opnameId = StokOpnameModel::buatDraft(
        $penggunaId,
        'Pengujian draft opname'
    );

    $opname = StokOpnameModel::detail($opnameId);

    check(
        $opnameId > 0 && $opname !== null,
        'Draft berhasil dibuat'
    );

    check(
        $opname['status'] === 'draft',
        'Status awal sesi adalah draft'
    );

    check(
        $opname['tanggal_opname'] === date('Y-m-d'),
        'Tanggal default sesuai hari ini'
    );

    check(
        (int) $opname['pengguna_id'] === $penggunaId,
        'Pengguna pembuat draft tercatat'
    );

    check(
        $opname['catatan'] === 'Pengujian draft opname',
        'Catatan awal berhasil disimpan'
    );

    $itemA = cariItem($opname, $bahanA);
    $itemB = cariItem($opname, $bahanB);

    check(
        $itemA !== null && $itemB !== null,
        'Bahan aktif masuk ke snapshot'
    );

    check(
        cariItem($opname, $bahanC) === null,
        'Bahan tidak aktif tidak masuk snapshot'
    );

    check(
        (float) $itemA['stok_sistem'] === 1000.00
        && (float) $itemB['stok_sistem'] === 2000.00,
        'Snapshot stok sistem sesuai stok aktual'
    );

    check(
        $itemA['stok_fisik'] === null
        && $itemA['selisih'] === null,
        'Stok fisik dan selisih awal bernilai null'
    );

    check(
        (int) StokOpnameModel::draftAktif()['id']
            === $opnameId,
        'Draft aktif dapat ditemukan'
    );

    expectException(
        fn () => StokOpnameModel::buatDraft($penggunaId),
        DomainException::class,
        'Pembuatan draft kedua ditolak'
    );

    // =================================================
    // 5. Penyimpanan hasil hitung fisik
    // =================================================

    $opname = StokOpnameModel::simpanHitungFisik(
        $opnameId,
        [
            [
                'bahan_baku_id' => $bahanA,
                'stok_fisik' => 950.50,
                'keterangan' => 'Selisih penghitungan',
            ],
        ],
        'Penghitungan tahap pertama',
        true
    );

    $itemA = cariItem($opname, $bahanA);
    $itemB = cariItem($opname, $bahanB);

    check(
        (float) $itemA['stok_fisik'] === 950.50,
        'Stok fisik desimal berhasil disimpan'
    );

    check(
        (float) $itemA['selisih'] === -49.50,
        'Selisih stok dihitung dengan benar'
    );

    check(
        $itemA['keterangan'] === 'Selisih penghitungan',
        'Keterangan item berhasil disimpan'
    );

    check(
        $itemB['stok_fisik'] === null,
        'Penyimpanan parsial tidak mengubah item lain'
    );

    check(
        $opname['catatan'] === 'Penghitungan tahap pertama',
        'Catatan sesi berhasil diperbarui'
    );

    check(
        stokAktual($bahanA) === 1000.00,
        'Penyimpanan draft tidak mengubah stok aktual'
    );

    check(
        mutasiOpname($opnameId) === [],
        'Penyimpanan draft tidak menghasilkan mutasi'
    );

    $opname = StokOpnameModel::simpanHitungFisik(
        $opnameId,
        [],
        'Catatan diperbarui',
        true
    );

    check(
        $opname['catatan'] === 'Catatan diperbarui',
        'Catatan dapat diperbarui tanpa items'
    );

    check(
        (float) cariItem($opname, $bahanA)['stok_fisik']
            === 950.50,
        'Pembaruan catatan tidak mengubah stok fisik'
    );

    $opname = StokOpnameModel::simpanHitungFisik(
        $opnameId,
        [],
        null,
        true
    );

    check(
        $opname['catatan'] === null,
        'Catatan sesi dapat dikosongkan'
    );

    $opname = StokOpnameModel::simpanHitungFisik(
        $opnameId,
        [
            [
                'bahan_baku_id' => $bahanA,
                'stok_fisik' => null,
            ],
        ]
    );

    $itemA = cariItem($opname, $bahanA);

    check(
        $itemA['stok_fisik'] === null
        && $itemA['selisih'] === null,
        'Stok fisik dapat dikembalikan menjadi null'
    );

    $opname = StokOpnameModel::simpanHitungFisik(
        $opnameId,
        [
            [
                'bahan_baku_id' => $bahanA,
                'stok_fisik' => 0,
            ],
        ]
    );

    $itemA = cariItem($opname, $bahanA);

    check(
        $itemA['stok_fisik'] !== null
        && (float) $itemA['stok_fisik'] === 0.00,
        'Stok fisik nol merupakan hasil hitung valid'
    );

    check(
        (float) $itemA['selisih'] === -1000.00,
        'Selisih stok fisik nol dihitung benar'
    );

    // =================================================
    // 6. Validasi input hitung fisik
    // =================================================

    $invalidStok = [
        'Stok negatif' => -1,
        'Stok lebih dari dua desimal' => 10.555,
        'Stok boolean' => true,
        'Stok string tidak valid' => 'abc',
        'Stok array' => [100],
        'Stok melebihi kapasitas database' => 10000000000,
        'Stok infinity' => INF,
        'Stok NaN' => NAN,
    ];

    foreach ($invalidStok as $label => $nilai) {
        expectException(
            fn () => StokOpnameModel::simpanHitungFisik(
                $opnameId,
                [
                    [
                        'bahan_baku_id' => $bahanA,
                        'stok_fisik' => $nilai,
                    ],
                ]
            ),
            InvalidArgumentException::class,
            "{$label} ditolak"
        );
    }

    $invalidIds = [
        'ID nol' => 0,
        'ID negatif' => -1,
        'ID desimal' => 1.5,
        'ID boolean' => true,
        'ID string tidak valid' => 'abc',
        'ID melebihi integer' => 2147483648,
    ];

    foreach ($invalidIds as $label => $id) {
        expectException(
            fn () => StokOpnameModel::simpanHitungFisik(
                $opnameId,
                [
                    [
                        'bahan_baku_id' => $id,
                        'stok_fisik' => 100,
                    ],
                ]
            ),
            InvalidArgumentException::class,
            "{$label} ditolak"
        );
    }

    expectException(
        fn () => StokOpnameModel::simpanHitungFisik(
            $opnameId,
            []
        ),
        InvalidArgumentException::class,
        'Items kosong tanpa catatan ditolak'
    );

    expectException(
        fn () => StokOpnameModel::simpanHitungFisik(
            $opnameId,
            [
                ['bahan_baku_id' => $bahanA],
            ]
        ),
        InvalidArgumentException::class,
        'Field stok fisik yang tidak tersedia ditolak'
    );

    expectException(
        fn () => StokOpnameModel::simpanHitungFisik(
            $opnameId,
            [
                [
                    'bahan_baku_id' => $bahanA,
                    'stok_fisik' => 100,
                ],
                [
                    'bahan_baku_id' => $bahanA,
                    'stok_fisik' => 200,
                ],
            ]
        ),
        InvalidArgumentException::class,
        'Bahan duplikat ditolak'
    );

    expectException(
        fn () => StokOpnameModel::simpanHitungFisik(
            $opnameId,
            [
                [
                    'bahan_baku_id' => $bahanC,
                    'stok_fisik' => 10,
                ],
            ]
        ),
        InvalidArgumentException::class,
        'Bahan di luar snapshot ditolak'
    );

    expectException(
        fn () => StokOpnameModel::simpanHitungFisik(
            $opnameId,
            [
                [
                    'bahan_baku_id' => $bahanA,
                    'stok_fisik' => 100,
                    'keterangan' => str_repeat('a', 256),
                ],
            ]
        ),
        InvalidArgumentException::class,
        'Keterangan melebihi 255 karakter ditolak'
    );

    expectException(
        fn () => StokOpnameModel::simpanHitungFisik(
            $opnameId,
            [
                [
                    'bahan_baku_id' => $bahanA,
                    'stok_fisik' => 100,
                    'keterangan' => "Teks\0invalid",
                ],
            ]
        ),
        InvalidArgumentException::class,
        'Keterangan dengan karakter NUL ditolak'
    );

    $opname = StokOpnameModel::detail($opnameId);

    check(
        (float) cariItem($opname, $bahanA)['stok_fisik']
            === 0.00,
        'Input invalid tidak mengubah hasil hitung sebelumnya'
    );

    // =================================================
    // 7. Finalisasi stok opname
    // =================================================

    expectException(
        fn () => StokOpnameModel::selesaikan(
            $opnameId,
            $penggunaId
        ),
        InvalidArgumentException::class,
        'Finalisasi sebelum seluruh bahan dihitung ditolak'
    );

    $items = hitungSemua(
        $opnameId,
        [
            $bahanA => 950.50,
            $bahanB => 2100.00,
        ]
    );

    StokOpnameModel::simpanHitungFisik(
        $opnameId,
        $items
    );

    $restokAwalA =
        BahanBakuModel::totalRestokHariIni($bahanA);

    $restokAwalB =
        BahanBakuModel::totalRestokHariIni($bahanB);

    $hasil = StokOpnameModel::selesaikan(
        $opnameId,
        $penggunaId
    );

    check(
        $hasil['status'] === 'selesai',
        'Finalisasi opname berhasil'
    );

    check(
        (int) $hasil['total_item'] === count($items),
        'Total item finalisasi sesuai'
    );

    check(
        (int) $hasil['item_disesuaikan'] === 2,
        'Hanya dua bahan yang disesuaikan'
    );

    check(
        stokAktual($bahanA) === 950.50,
        'Stok bahan A disesuaikan ke stok fisik'
    );

    check(
        stokAktual($bahanB) === 2100.00,
        'Stok bahan B disesuaikan ke stok fisik'
    );

    check(
        stokAktual($bahanC) === 10.00,
        'Bahan di luar snapshot tidak berubah'
    );

    $opname = StokOpnameModel::detail($opnameId);

    check(
        $opname['status'] === 'selesai'
        && $opname['diselesaikan_pada'] !== null,
        'Status dan waktu finalisasi tercatat'
    );

    check(
        StokOpnameModel::draftAktif() === null,
        'Sesi selesai tidak lagi menjadi draft aktif'
    );

    // =================================================
    // 8. Verifikasi mutasi stok
    // =================================================

    $mutasi = mutasiOpname($opnameId);

    check(
        count($mutasi) === 2,
        'Finalisasi menghasilkan tepat dua mutasi opname'
    );

    $petaMutasi = [];

    foreach ($mutasi as $row) {
        $petaMutasi[(int) $row['bahan_baku_id']] = $row;
    }

    $mutasiA = $petaMutasi[$bahanA] ?? [];
    $mutasiB = $petaMutasi[$bahanB] ?? [];

    check(
        (float) ($mutasiA['perubahan'] ?? 0) === -49.50,
        'Mutasi pengurangan stok tercatat benar'
    );

    check(
        (float) ($mutasiB['perubahan'] ?? 0) === 100.00,
        'Mutasi penambahan stok tercatat benar'
    );

    check(
        (float) ($mutasiA['stok_sebelum'] ?? 0) === 1000.00
        && (float) ($mutasiA['stok_sesudah'] ?? 0)
            === 950.50,
        'Stok sebelum dan sesudah mutasi tercatat'
    );

    check(
        (int) ($mutasiA['pengguna_id'] ?? 0)
            === $penggunaId,
        'Pelaksana finalisasi tercatat pada mutasi'
    );

    check(
        BahanBakuModel::totalRestokHariIni($bahanA)
            === $restokAwalA
        && BahanBakuModel::totalRestokHariIni($bahanB)
            === $restokAwalB,
        'Mutasi opname tidak mengurangi kuota restok'
    );

    expectException(
        fn () => StokOpnameModel::selesaikan(
            $opnameId,
            $penggunaId
        ),
        DomainException::class,
        'Finalisasi berulang ditolak'
    );

    expectException(
        fn () => StokOpnameModel::simpanHitungFisik(
            $opnameId,
            [
                [
                    'bahan_baku_id' => $bahanA,
                    'stok_fisik' => 100,
                ],
            ]
        ),
        DomainException::class,
        'Sesi selesai tidak dapat diubah'
    );

    check(
        StokOpnameModel::batalkan($opnameId) === false,
        'Sesi selesai tidak dapat dibatalkan'
    );

    check(
        count(mutasiOpname($opnameId)) === 2,
        'Operasi berulang tidak menghasilkan mutasi tambahan'
    );

    // =================================================
    // 9. Pembatalan stok opname
    // =================================================

    $batalId = StokOpnameModel::buatDraft(
        $penggunaId,
        'Pengujian pembatalan'
    );

    StokOpnameModel::simpanHitungFisik(
        $batalId,
        [
            [
                'bahan_baku_id' => $bahanA,
                'stok_fisik' => 100,
            ],
        ]
    );

    check(
        StokOpnameModel::batalkan($batalId) === true,
        'Pembatalan draft berhasil'
    );

    check(
        StokOpnameModel::detail($batalId)['status']
            === 'batal',
        'Status sesi berubah menjadi batal'
    );

    check(
        stokAktual($bahanA) === 950.50,
        'Pembatalan tidak mengubah stok aktual'
    );

    check(
        mutasiOpname($batalId) === [],
        'Pembatalan tidak menghasilkan mutasi'
    );

    check(
        StokOpnameModel::batalkan($batalId) === false,
        'Pembatalan berulang ditolak'
    );

    expectException(
        fn () => StokOpnameModel::selesaikan(
            $batalId,
            $penggunaId
        ),
        DomainException::class,
        'Sesi batal tidak dapat difinalisasi'
    );

    expectException(
        fn () => StokOpnameModel::simpanHitungFisik(
            $batalId,
            [
                [
                    'bahan_baku_id' => $bahanA,
                    'stok_fisik' => 100,
                ],
            ]
        ),
        DomainException::class,
        'Sesi batal tidak dapat diubah'
    );

    // =================================================
    // 10. Konflik perubahan stok
    // =================================================

    $konflikId = StokOpnameModel::buatDraft(
        $penggunaId,
        'Pengujian konflik stok'
    );

    $items = hitungSemua(
        $konflikId,
        [
            $bahanA => 900.00,
            $bahanB => 2050.00,
        ]
    );

    StokOpnameModel::simpanHitungFisik(
        $konflikId,
        $items
    );

    // Ubah stok bahan B setelah snapshot dibuat.
    BahanBakuModel::restok(
        $bahanB,
        10,
        $penggunaId,
        'Restok saat draft aktif'
    );

    check(
        stokAktual($bahanB) === 2110.00,
        'Restok saat draft aktif berhasil'
    );

    expectException(
        fn () => StokOpnameModel::selesaikan(
            $konflikId,
            $penggunaId
        ),
        DomainException::class,
        'Finalisasi dengan snapshot stok lama ditolak'
    );

    check(
        StokOpnameModel::detail($konflikId)['status']
            === 'draft',
        'Sesi konflik tetap berstatus draft'
    );

    check(
        stokAktual($bahanA) === 950.50,
        'Rollback savepoint menjaga stok bahan A'
    );

    check(
        stokAktual($bahanB) === 2110.00,
        'Stok hasil restok tetap tersimpan'
    );

    check(
        mutasiOpname($konflikId) === [],
        'Finalisasi gagal tidak meninggalkan mutasi opname'
    );

    check(
        StokOpnameModel::batalkan($konflikId) === true,
        'Draft yang mengalami konflik dapat dibatalkan'
    );

    // =================================================
    // 11. Pengujian action GET
    // =================================================

    $apiDraftId = StokOpnameModel::buatDraft(
        $penggunaId,
        'Pengujian controller API'
    );

    foreach (['dashboard', 'list', 'show'] as $action) {
        $response = requestOpname([
            'action' => $action,
            'id' => (string) $apiDraftId,
        ]);

        check(
            $response['status'] === 200
            && ($response['body']['success'] ?? null) === true
            && is_array($response['body']['data'] ?? null),
            "GET {$action} berhasil"
        );
    }

    $response = requestOpname();
    $data = $response['body']['data'] ?? [];

    check(
        $response['status'] === 200
        && array_key_exists('draft_aktif', $data)
        && isset(
            $data['riwayat'],
            $data['jam_closed_order'],
            $data['csrf_token']
        ),
        'Default GET menampilkan dashboard lengkap'
    );

    check(
        ($data['draft_aktif']['id'] ?? null) === $apiDraftId,
        'Dashboard menampilkan draft aktif'
    );

    check(
        ($data['jam_closed_order'] ?? null) === '21:30',
        'Dashboard menampilkan jam closed order'
    );

    $csrf = $data['csrf_token'] ?? '';

    check(
        is_string($csrf)
        && strlen($csrf) === 64
        && csrf_check($csrf),
        'Dashboard menyediakan token CSRF valid'
    );

    $response = requestOpname([
        'action' => 'show',
        'id' => (string) $apiDraftId,
    ]);

    $data = $response['body']['data'] ?? [];

    check(
        ($data['id'] ?? null) === $apiDraftId
        && ($data['status'] ?? null) === 'draft'
        && is_array($data['items'] ?? null),
        'Struktur respons detail opname sesuai'
    );

    // =================================================
    // 12. Validasi parameter GET
    // =================================================

    $invalidCases = [
        'Action tidak dikenal' => [
            'action' => 'invalid',
        ],
        'Action berupa array' => [
            'action' => ['dashboard'],
        ],
        'ID tidak tersedia' => [
            'action' => 'show',
        ],
        'ID nol' => [
            'action' => 'show',
            'id' => '0',
        ],
        'ID negatif' => [
            'action' => 'show',
            'id' => '-1',
        ],
        'ID string tidak valid' => [
            'action' => 'show',
            'id' => 'abc',
        ],
        'ID berupa array' => [
            'action' => 'show',
            'id' => ['1'],
        ],
        'Limit nol' => [
            'action' => 'list',
            'limit' => '0',
        ],
        'Limit melebihi 100' => [
            'action' => 'list',
            'limit' => '101',
        ],
        'Limit string tidak valid' => [
            'action' => 'list',
            'limit' => 'abc',
        ],
        'Limit berupa array' => [
            'action' => 'list',
            'limit' => ['10'],
        ],
    ];

    foreach ($invalidCases as $label => $params) {
        $response = requestOpname($params);

        check(
            $response['status'] === 400
            && ($response['body']['success'] ?? null) === false,
            "{$label} ditolak"
        );
    }

    $response = requestOpname([
        'action' => 'show',
        'id' => '2147483647',
    ]);

    check(
        $response['status'] === 404,
        'Sesi tidak ditemukan menghasilkan HTTP 404'
    );

    $response = requestOpname([
        'action' => 'list',
        'limit' => '1',
    ]);

    check(
        $response['status'] === 200
        && count($response['body']['data'] ?? []) === 1,
        'Limit daftar sesi diterapkan'
    );

    // =================================================
    // 13. HTTP method dan keamanan CSRF
    // =================================================

    foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
        $response = requestOpname(
            ['action' => 'create'],
            $method
        );

        check(
            $response['status'] === 405,
            "HTTP method {$method} ditolak"
        );
    }

    $response = requestOpname([
        'action' => 'create',
    ]);

    check(
        $response['status'] === 405,
        'GET untuk membuat draft ditolak'
    );

    $response = requestOpname(
        ['action' => 'list'],
        'POST'
    );

    check(
        $response['status'] === 405,
        'POST untuk membaca daftar ditolak'
    );

    $response = requestOpname([], 'POST');

    check(
        $response['status'] === 400,
        'POST tanpa action ditolak'
    );

    foreach (
        ['create', 'save', 'cancel', 'complete']
        as $action
    ) {
        $params = [
            'action' => $action,
            'id' => (string) $apiDraftId,
        ];

        $response = requestOpname(
            $params,
            'POST',
            $csrf,
            'text/plain'
        );

        check(
            $response['status'] === 415,
            "{$action} dengan Content-Type salah ditolak"
        );

        $response = requestOpname(
            $params,
            'POST'
        );

        check(
            $response['status'] === 403,
            "{$action} tanpa CSRF ditolak"
        );

        $response = requestOpname(
            $params,
            'POST',
            'token-salah'
        );

        check(
            $response['status'] === 403,
            "{$action} dengan CSRF salah ditolak"
        );

        $response = requestOpname(
            $params,
            'POST',
            $csrf
        );

        check(
            $response['status'] === 400
            && ($response['body']['message'] ?? null)
                === 'Body JSON tidak valid.',
            "{$action} dengan CSRF valid lolos ke validasi JSON"
        );
    }

    check(
        StokOpnameModel::detail($apiDraftId)['status']
            === 'draft',
        'Request invalid tidak mengubah status draft'
    );

    check(
        mutasiOpname($apiDraftId) === [],
        'Request invalid tidak menghasilkan mutasi'
    );

    StokOpnameModel::batalkan($apiDraftId);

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
