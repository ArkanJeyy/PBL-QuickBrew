<?php

/**
 * Pengujian API filter tanggal dan histori pesanan kasir.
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
require_once APP_ROOT . '/app/Models/MenuModel.php';
require_once APP_ROOT . '/app/Models/PemesananModel.php';
require_once APP_ROOT . '/app/Controllers/Kasir/KasirPemesananController.php';
require_once APP_ROOT . '/app/Controllers/Kasir/KasirController.php';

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
 * Simulasi request melalui controller.
 */
function requestPesanan(
    array $params,
    string $action = 'list'
): array {
    $_GET = $params;
    $_SERVER['REQUEST_METHOD'] = 'GET';

    http_response_code(200);

    ob_start();

    $controller = new KasirPemesananController();

    switch ($action) {
        case 'index':
            $controller->index();
            break;

        case 'show':
            $controller->show();
            break;

        default:
            $controller->list();
            break;
    }

    $output = (string) ob_get_clean();

    return [
        'status' => http_response_code(),
        'body' => json_decode($output, true),
    ];
}

/**
 * Membuat pesanan dummy tanpa menjalankan checkout,
 * pembayaran, pengurangan stok, atau pengiriman email.
 */
function buatPesananUji(
    PDO $pdo,
    int $mejaId,
    string $nama,
    string $status,
    string $waktu
): int {
    $stmt = $pdo->prepare("
        INSERT INTO pemesanan (
            meja_id,
            nama_pelanggan,
            email_pelanggan,
            total_harga,
            status_pemesanan,
            waktu_pemesanan,
            diperbarui_pada
        ) VALUES (
            :meja_id,
            :nama,
            :email,
            :total,
            :status,
            :waktu,
            :diperbarui
        )
        RETURNING id
    ");

    $stmt->execute([
        ':meja_id' => $mejaId,
        ':nama' => $nama,
        ':email' => 'filter-test@example.com',
        ':total' => 22000,
        ':status' => $status,
        ':waktu' => $waktu,
        ':diperbarui' => $waktu,
    ]);

    return (int) $stmt->fetchColumn();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

echo "=== Pengujian API Filter Tanggal Pesanan ===\n";
echo "Database: {$activeDb}\n\n";

$jumlahAwal = (int) $pdo->query(
    'SELECT COUNT(*) FROM pemesanan'
)->fetchColumn();

try {
    $pdo->beginTransaction();

    $mejaId = (int) $pdo->query(
        'SELECT id FROM meja ORDER BY id LIMIT 1'
    )->fetchColumn();

    if ($mejaId <= 0) {
        throw new RuntimeException(
            'Data meja tidak tersedia.'
        );
    }

    $zonaWaktu = new DateTimeZone('Asia/Jakarta');

    $today = new DateTimeImmutable(
        'today',
        $zonaWaktu
    );

    $hariIni = $today->format('Y-m-d');

    $kemarin = $today
        ->modify('-1 day')
        ->format('Y-m-d');

    $besok = $today
        ->modify('+1 day')
        ->format('Y-m-d');

    $tanggalLama = '2000-01-15';
    $sebelumTanggal = '2000-01-14';
    $setelahTanggal = '2000-01-16';

    $prefix = 'FilterUji-' . bin2hex(random_bytes(4));

    // =====================================================
    // 1. Autentikasi dan role
    // =====================================================

    $_SESSION = [];

    ob_start();

    $unauthorized = wajib_role_api(
        ['kasir', 'admin'],
        false
    );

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

    $_SESSION['staf'] = [
        'id' => -1,
        'nama' => 'Pengguna Uji',
        'username' => 'uji',
        'role' => 'kasir',
    ];

    ob_start();

    $forbidden = wajib_role_api(
        ['kasir', 'admin'],
        false
    );

    ob_end_clean();

    check(
        $forbidden === null
        && http_response_code() === 401
        && !isset($_SESSION['staf']),
        'Session dengan akun tidak ditemukan ditolak'
    );

    $akunStaf = [];

    foreach (['kasir', 'admin'] as $role) {
        $stmt = db()->prepare(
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

        $akunStaf[$role] = $akunUji;
        $_SESSION['staf'] = $akunUji;

        $auth = wajib_role_api(
            ['kasir', 'admin'],
            false
        );

        check(
            $auth !== null && $auth['role'] === $role,
            "Role {$role} diizinkan"
        );
    }

    $_SESSION['staf'] = $akunStaf['kasir'];

    // =====================================================
    // 2. Catat jumlah data sebelum membuat fixture
    // =====================================================

    $totalAwalTanggal = PemesananModel::daftarAntreanPaginasi(
        'semua',
        '',
        1,
        10,
        $tanggalLama
    )['total'];

    $ringkasAwal = PemesananModel::hitungRingkas(
        $tanggalLama
    )['per_status'];

    // =====================================================
    // 3. Membuat 125 pesanan pada tanggal yang sama
    // =====================================================

    $statusList = [
        'menunggu_pembayaran',
        'dibayar',
        'diproses',
        'siap',
        'selesai',
        'batal',
    ];

    $ids = [];

    for ($i = 0; $i < 125; $i++) {
        $status = $statusList[$i % count($statusList)];

        $ids[] = buatPesananUji(
            $pdo,
            $mejaId,
            $prefix . '-' . $i,
            $status,
            $tanggalLama . ' 12:00:00'
        );
    }

    check(
        count($ids) === 125
        && count(array_unique($ids)) === 125,
        'Berhasil membuat 125 pesanan dummy'
    );

    // Batas awal dan akhir tanggal.
    $idAwal = buatPesananUji(
        $pdo,
        $mejaId,
        $prefix . '-Awal',
        'selesai',
        $tanggalLama . ' 00:00:00'
    );

    $idAkhir = buatPesananUji(
        $pdo,
        $mejaId,
        $prefix . '-Akhir',
        'selesai',
        $tanggalLama . ' 23:59:59'
    );

    $idSebelum = buatPesananUji(
        $pdo,
        $mejaId,
        $prefix . '-Sebelum',
        'selesai',
        $sebelumTanggal . ' 23:59:59'
    );

    $idSetelah = buatPesananUji(
        $pdo,
        $mejaId,
        $prefix . '-Setelah',
        'selesai',
        $setelahTanggal . ' 00:00:00'
    );

    $idHariIni = buatPesananUji(
        $pdo,
        $mejaId,
        $prefix . '-HariIni',
        'menunggu_pembayaran',
        $hariIni . ' 00:00:00'
    );

    $idKemarin = buatPesananUji(
        $pdo,
        $mejaId,
        $prefix . '-Kemarin',
        'selesai',
        $kemarin . ' 12:00:00'
    );

    // =====================================================
    // Pengujian regresi controller halaman kasir
    // =====================================================

    $prefixController = 'AntreanUji-' . bin2hex(random_bytes(4));

    for ($i = 0; $i < 125; $i++) {
        buatPesananUji(
            $pdo,
            $mejaId,
            $prefixController . '-HariIni-' . $i,
            'selesai',
            $hariIni . ' 12:00:00'
        );

        buatPesananUji(
            $pdo,
            $mejaId,
            $prefixController . '-Kemarin-' . $i,
            'selesai',
            $kemarin . ' 12:00:00'
        );
    }

    $controller = new KasirController();

    $method = new ReflectionMethod(
        KasirController::class,
        'ambilDataAntreanHarian'
    );

    $method->setAccessible(true);

    $hasil = $method->invoke(
        $controller,
        'semua',
        $prefixController,
        1,
        10,
        $kemarin
    );

    $paginasi = $hasil['paginasi'];

    check(
        $paginasi['total'] === 125,
        'Controller kasir menampilkan seluruh pesanan kemarin'
    );

    check(
        $paginasi['total_halaman'] === 13,
        'Controller menghitung jumlah halaman dengan benar'
    );

    check(
        count($paginasi['items']) === 10,
        'Controller membatasi data sesuai per halaman'
    );

    check(
        count(array_filter(
            $paginasi['items'],
            static fn (array $row): bool =>
                substr($row['waktu_pemesanan'], 0, 10) === $kemarin
        )) === 10,
        'Seluruh pesanan sesuai tanggal yang dipilih'
    );

    $halamanTerakhir = $method->invoke(
        $controller,
        'semua',
        $prefixController,
        13,
        10,
        $kemarin
    );

    check(
        count($halamanTerakhir['paginasi']['items']) === 5,
        'Pesanan setelah batas 100 tetap dapat diakses'
    );

    $hasilSelesai = $method->invoke(
        $controller,
        'selesai',
        $prefixController,
        1,
        10,
        $kemarin
    );

    check(
        $hasilSelesai['paginasi']['total'] === 125,
        'Filter status dan tanggal pada controller bekerja'
    );

    $hasilMenunggu = $method->invoke(
        $controller,
        'menunggu',
        $prefixController,
        1,
        10,
        $kemarin
    );

    check(
        $hasilMenunggu['paginasi']['total'] === 0,
        'Controller tidak menampilkan status yang berbeda'
    );

    $ringkasTanggal = PemesananModel::hitungRingkas($kemarin);

    check(
        $hasil['tabCounts']['semua']
            === array_sum($ringkasTanggal['per_status']),
        'Jumlah seluruh tab sesuai agregasi database'
    );

    check(
        $hasil['tabCounts']['selesai']
            === $ringkasTanggal['per_status']['selesai'],
        'Jumlah tab selesai tidak terpotong batas 100'
    );

    $ringkasGlobal = PemesananModel::hitungRingkas();

    check(
        $hasil['ringkas']['lunas_hari_ini']
            === $ringkasGlobal['lunas_hari_ini'],
        'Statistik pembayaran hari ini tetap konsisten'
    );

    check(
        $hasil['ringkas']['pendapatan_hari_ini']
            === $ringkasGlobal['pendapatan_hari_ini'],
        'Statistik pendapatan hari ini tetap konsisten'
    );

    // Hapus fixture tambahan agar tidak mengganggu tes lama.
    $stmtCleanup = $pdo->prepare(
        'DELETE FROM pemesanan WHERE nama_pelanggan LIKE ?'
    );

    $stmtCleanup->execute([$prefixController . '%']);

    // =====================================================
    // 4. Pengujian pagination lebih dari 100 data
    // =====================================================

    $page1 = PemesananModel::daftarAntreanPaginasi(
        'semua',
        $prefix,
        1,
        10,
        $tanggalLama
    );

    check(
        $page1['total'] === 127,
        'Total data terfilter adalah 127 pesanan'
    );

    check(
        $page1['total_halaman'] === 13,
        '127 pesanan menghasilkan 13 halaman'
    );

    check(
        count($page1['items']) === 10,
        'Halaman pertama berisi 10 pesanan'
    );

    check(
        $page1['dari'] === 1
        && $page1['sampai'] === 10,
        'Rentang data halaman pertama benar'
    );

    $page2 = PemesananModel::daftarAntreanPaginasi(
        'semua',
        $prefix,
        2,
        10,
        $tanggalLama
    );

    check(
        $page2['halaman'] === 2
        && count($page2['items']) === 10,
        'Halaman kedua berisi 10 pesanan'
    );

    check(
        array_intersect(
            array_column($page1['items'], 'id'),
            array_column($page2['items'], 'id')
        ) === [],
        'Tidak ada duplikasi antarhalaman'
    );

    $lastPage = PemesananModel::daftarAntreanPaginasi(
        'semua',
        $prefix,
        13,
        10,
        $tanggalLama
    );

    check(
        count($lastPage['items']) === 7,
        'Halaman terakhir berisi 7 pesanan'
    );

    check(
        $lastPage['dari'] === 121
        && $lastPage['sampai'] === 127,
        'Rentang data halaman terakhir benar'
    );

    $overflowPage = PemesananModel::daftarAntreanPaginasi(
        'semua',
        $prefix,
        999,
        10,
        $tanggalLama
    );

    check(
        $overflowPage['halaman'] === 13,
        'Halaman melebihi batas diarahkan ke halaman terakhir'
    );

    $allIds = [];

    for ($page = 1; $page <= 13; $page++) {
        $result = PemesananModel::daftarAntreanPaginasi(
            'semua',
            $prefix,
            $page,
            10,
            $tanggalLama
        );

        $allIds = array_merge(
            $allIds,
            array_column($result['items'], 'id')
        );
    }

    check(
        count($allIds) === 127
        && count(array_unique($allIds)) === 127,
        'Seluruh 127 pesanan dapat diakses melalui pagination'
    );

    // =====================================================
    // 5. Batas tanggal dan pengurutan
    // =====================================================

    check(
        in_array($idAwal, $allIds, true),
        'Pesanan pukul 00:00:00 termasuk tanggal terpilih'
    );

    check(
        in_array($idAkhir, $allIds, true),
        'Pesanan pukul 23:59:59 termasuk tanggal terpilih'
    );

    check(
        !in_array($idSebelum, $allIds, true),
        'Pesanan sebelum tanggal terpilih tidak termasuk'
    );

    check(
        !in_array($idSetelah, $allIds, true),
        'Pesanan pukul 00:00:00 hari berikutnya tidak termasuk'
    );

    check(
        $allIds[0] === $idAkhir,
        'Pesanan terbaru berada di urutan pertama'
    );

    check(
        $allIds[126] === $idAwal,
        'Pesanan paling awal berada di urutan terakhir'
    );

    // =====================================================
    // 6. Filter status dan pencarian
    // =====================================================

    $expectedCounts = [
        'menunggu' => 21,
        'diproses' => 42,
        'siap' => 21,
        'selesai' => 23,
        'batal' => 20,
    ];

    foreach ($expectedCounts as $status => $expected) {
        $result = PemesananModel::daftarAntreanPaginasi(
            $status,
            $prefix,
            1,
            100,
            $tanggalLama
        );

        check(
            $result['total'] === $expected,
            "Filter status {$status} menghasilkan {$expected} pesanan"
        );
    }

    $searchResult = PemesananModel::daftarAntreanPaginasi(
        'selesai',
        $prefix . '-Akhir',
        1,
        10,
        $tanggalLama
    );

    check(
        $searchResult['total'] === 1
        && ($searchResult['items'][0]['id'] ?? null) === $idAkhir,
        'Kombinasi tanggal, status, dan pencarian benar'
    );

    $emptyResult = PemesananModel::daftarAntreanPaginasi(
        'semua',
        $prefix . '-TidakAda',
        1,
        10,
        $tanggalLama
    );

    check(
        $emptyResult['total'] === 0
        && $emptyResult['items'] === []
        && $emptyResult['total_halaman'] === 1,
        'Pencarian tanpa hasil mengembalikan pagination kosong'
    );

    // =====================================================
    // 7. Pengujian ringkasan dan hitungan tab
    // =====================================================

    $ringkas = PemesananModel::hitungRingkas(
        $tanggalLama
    );

    foreach ($expectedCounts as $status => $expected) {
        $key = $status === 'menunggu'
            ? 'menunggu_pembayaran'
            : $status;

        $selisih = $ringkas['per_status'][$key]
            - ($ringkasAwal[$key] ?? 0);

        check(
            $selisih === $expected,
            "Hitungan tab {$status} sesuai data terfilter"
        );
    }

    check(
        array_sum($ringkas['per_status'])
        - array_sum($ringkasAwal) === 127,
        'Jumlah seluruh tab bertambah tepat 127'
    );

    // =====================================================
    // 8. Hari ini, kemarin, dan semua tanggal
    // =====================================================

    $resultToday = PemesananModel::daftarAntreanPaginasi(
        'semua',
        $prefix,
        1,
        10,
        $hariIni
    );

    check(
        $resultToday['total'] === 1
        && ($resultToday['items'][0]['id'] ?? null) === $idHariIni,
        'Filter hari ini sesuai tanggal WIB'
    );

    $resultYesterday = PemesananModel::daftarAntreanPaginasi(
        'semua',
        $prefix,
        1,
        10,
        $kemarin
    );

    check(
        $resultYesterday['total'] === 1
        && ($resultYesterday['items'][0]['id'] ?? null) === $idKemarin,
        'Filter kemarin sesuai tanggal WIB'
    );

    $resultAll = PemesananModel::daftarAntreanPaginasi(
        'semua',
        $prefix,
        1,
        100,
        'semua'
    );

    check(
        $resultAll['total'] === 131,
        'Semua tanggal mengembalikan 131 pesanan dummy'
    );

    $resultNull = PemesananModel::daftarAntreanPaginasi(
        'semua',
        $prefix,
        1,
        100
    );

    check(
        $resultNull['total'] === $resultAll['total'],
        'Pemanggilan lama tanpa tanggal tetap kompatibel'
    );

    // =====================================================
    // 9. Pengujian API melalui controller
    // =====================================================

    $_SESSION['staf'] = $akunStaf['admin'];

    $response = requestPesanan([
        'tanggal' => $tanggalLama,
        'q' => $prefix,
        'hal' => '1',
        'per' => '10',
    ]);

    $data = $response['body']['data'] ?? [];

    check(
        $response['status'] === 200
        && ($response['body']['success'] ?? null) === true,
        'API list mengembalikan HTTP 200'
    );

    check(
        ($data['tanggal'] ?? null) === $tanggalLama,
        'Respons API memuat tanggal terpilih'
    );

    check(
        ($data['paginasi']['total'] ?? null) === 127,
        'API menghitung lebih dari 100 pesanan dengan benar'
    );

    check(
        ($data['paginasi']['total_halaman'] ?? null) === 13,
        'API mengembalikan total halaman yang benar'
    );

    check(
        ($data['tabCounts']['semua'] ?? null)
            === $totalAwalTanggal + 127,
        'Total tab API sesuai jumlah pesanan pada tanggal terpilih'
    );

    check(
        isset(
            $data['tanggal'],
            $data['status'],
            $data['q'],
            $data['hal'],
            $data['per'],
            $data['tabCounts'],
            $data['paginasi']
        ),
        'Struktur respons API lengkap'
    );

    $defaultResponse = requestPesanan([
        'q' => $prefix,
    ]);

    check(
        $defaultResponse['status'] === 200
        && ($defaultResponse['body']['data']['tanggal'] ?? null)
            === $hariIni
        && ($defaultResponse['body']['data']['paginasi']['total'] ?? null)
            === 1,
        'Default API list menggunakan tanggal hari ini'
    );

    $adminResponse = requestPesanan([
        'tanggal' => $tanggalLama,
        'q' => $prefix,
    ]);

    $_SESSION['staf'] = $akunStaf['admin'];

    $adminResponse = requestPesanan([
        'tanggal' => $tanggalLama,
        'q' => $prefix,
    ]);

    check(
        $adminResponse['status'] === 200,
        'Admin dapat mengakses API list'
    );

    $_SESSION['staf'] = $akunStaf['kasir'];

    // =====================================================
    // 10. Validasi parameter API
    // =====================================================

    $invalidCases = [
        ['Tanggal kalender salah', ['tanggal' => '2026-02-30'], 400],
        ['Format tanggal salah', ['tanggal' => '15-01-2000'], 400],
        ['Tanggal masa depan', ['tanggal' => $besok], 400],
        ['Tanggal array', ['tanggal' => [$hariIni]], 400],
        ['Status tidak valid', ['status' => 'abc'], 422],
        ['Status array', ['status' => ['selesai']], 400],
        ['Halaman nol', ['hal' => '0'], 400],
        ['Halaman negatif', ['hal' => '-1'], 400],
        ['Halaman bukan angka', ['hal' => 'abc'], 400],
        ['Halaman desimal', ['hal' => '1.5'], 400],
        ['Halaman array', ['hal' => ['1']], 400],
        ['Per halaman nol', ['per' => '0'], 400],
        ['Per halaman lebih dari 100', ['per' => '101'], 400],
        ['Per halaman array', ['per' => ['10']], 400],
        ['Pencarian array', ['q' => ['Americano']], 400],
        ['Pencarian terlalu panjang', ['q' => str_repeat('a', 101)], 400],
        ['Pencarian mengandung NUL', ['q' => "abc\0def"], 400],
        ['Tanggal mengandung NUL', ['tanggal' => "2026-12-\0" . "08"], 400],
        ['Tanggal diakhiri NUL', ['tanggal' => $hariIni . "\0"], 400],
        ['Pencarian diakhiri NUL', ['q' => "Americano\0"], 400],
        ['Status diakhiri NUL', ['status' => "selesai\0"], 400],
    ];

    foreach ($invalidCases as [$label, $params, $expected]) {
        $response = requestPesanan($params);

        check(
            $response['status'] === $expected
            && ($response['body']['success'] ?? null) === false,
            "{$label} ditolak dengan HTTP {$expected}"
        );
    }

    // =====================================================
    // 11. Kompatibilitas API lama
    // =====================================================

    $legacy = requestPesanan([
        'limit' => '5',
        'offset' => '0',
    ], 'index');

    check(
        $legacy['status'] === 200
        && is_array($legacy['body']['data'] ?? null)
        && array_is_list($legacy['body']['data'])
        && count($legacy['body']['data']) <= 5,
        'API lama tetap mengembalikan array pesanan'
    );

    $_SESSION['staf'] = $akunStaf['admin'];

    $legacyDate = requestPesanan([
        'tanggal' => $tanggalLama,
        'limit' => '200',
    ], 'index');

    $legacyItems = $legacyDate['body']['data'] ?? [];

    $tanggalSesuai = true;

    foreach ($legacyItems as $item) {
        if (
            substr($item['waktu_pemesanan'], 0, 10)
            !== $tanggalLama
        ) {
            $tanggalSesuai = false;
            break;
        }
    }

    check(
        $legacyDate['status'] === 200
        && count($legacyItems) >= 127
        && $tanggalSesuai,
        'API lama mendukung filter tanggal'
    );

    $_SESSION['staf'] = $akunStaf['kasir'];

    $legacyInvalid = requestPesanan([
        'tanggal' => '2026-02-30',
    ], 'index');

    check(
        $legacyInvalid['status'] === 400,
        'API lama menolak tanggal tidak valid'
    );

    $legacyNul = requestPesanan([
        'tanggal' => "2026-12-\0" . "08",
    ], 'index');

    check(
        $legacyNul['status'] === 400,
        'API lama menolak tanggal mengandung NUL'
    );

    // =====================================================
    // 12. Pembatasan riwayat API kasir 14 hari
    // =====================================================

    $tanggalBatas = $today
        ->modify('-13 days')
        ->format('Y-m-d');

    $tanggalDiLuarBatas = $today
        ->modify('-14 days')
        ->format('Y-m-d');

    $idBatas = buatPesananUji(
        $pdo,
        $mejaId,
        $prefix . '-Batas14Hari',
        'selesai',
        $tanggalBatas . ' 00:00:00'
    );

    $idDiLuarBatas = buatPesananUji(
        $pdo,
        $mejaId,
        $prefix . '-DiLuarBatas',
        'selesai',
        $tanggalDiLuarBatas . ' 23:59:59'
    );

    $idAktifLama = buatPesananUji(
        $pdo,
        $mejaId,
        $prefix . '-AktifLama',
        'diproses',
        $tanggalDiLuarBatas . ' 12:00:00'
    );

    $_SESSION['staf'] = $akunStaf['kasir'];

    // Kasir: hari ini.
    $response = requestPesanan([
        'tanggal' => $hariIni,
    ]);

    check(
        $response['status'] === 200,
        'Kasir dapat mengakses pesanan hari ini'
    );

    // Kasir: batas hari ke-14.
    $response = requestPesanan([
        'tanggal' => $tanggalBatas,
    ]);

    check(
        $response['status'] === 200,
        'Kasir dapat mengakses batas hari ke-14'
    );

    // Kasir: hari ke-15.
    $response = requestPesanan([
        'tanggal' => $tanggalDiLuarBatas,
    ]);

    check(
        $response['status'] === 403,
        'Kasir ditolak mengakses riwayat hari ke-15'
    );

    // Kasir: riwayat lama melalui index.
    $response = requestPesanan([
        'tanggal' => $tanggalDiLuarBatas,
    ], 'index');

    check(
        $response['status'] === 403,
        'API index membatasi riwayat kasir'
    );

    // Kasir: detail dalam batas.
    $response = requestPesanan([
        'id' => $idBatas,
    ], 'show');

    check(
        $response['status'] === 200,
        'Kasir dapat membuka detail pada batas hari ke-14'
    );

    // Kasir: detail di luar batas.
    $response = requestPesanan([
        'id' => $idDiLuarBatas,
    ], 'show');

    check(
        $response['status'] === 403,
        'Kasir ditolak membuka detail pesanan lama'
    );

    // Kasir: pesanan aktif tetap dibatasi.
    $response = requestPesanan([
        'id' => $idAktifLama,
    ], 'show');

    check(
        $response['status'] === 403,
        'Pesanan aktif lama tetap tidak dapat diakses kasir'
    );

    // Kasir: tanggal berbentuk array.
    $response = requestPesanan([
        'tanggal' => [$hariIni],
    ], 'index');

    check(
        $response['status'] === 400,
        'API index menolak parameter tanggal array'
    );

    // Kasir: tanggal masa depan.
    $response = requestPesanan([
        'tanggal' => $besok,
    ], 'index');

    check(
        $response['status'] === 400,
        'API index menolak tanggal masa depan'
    );

    // Owner tidak dibatasi riwayat.
    $_SESSION['staf'] = $akunStaf['admin'];

    $response = requestPesanan([
        'tanggal' => $tanggalDiLuarBatas,
    ]);

    check(
        $response['status'] === 200,
        'Owner dapat mengakses daftar pesanan lama'
    );

    $response = requestPesanan([
        'tanggal' => $tanggalDiLuarBatas,
    ], 'index');

    check(
        $response['status'] === 200,
        'Owner dapat mengakses riwayat lama melalui index'
    );

    $response = requestPesanan([
        'id' => $idDiLuarBatas,
    ], 'show');

    check(
        $response['status'] === 200,
        'Owner dapat membuka detail pesanan lama'
    );

    $response = requestPesanan([
        'id' => $idAktifLama,
    ], 'show');

    check(
        $response['status'] === 200,
        'Owner dapat membuka pesanan aktif lama'
    );

    // Uji helper otorisasi yang digunakan show dan updateStatus.
    $controllerRiwayat = new KasirPemesananController();

    $methodAkses = new ReflectionMethod(
        KasirPemesananController::class,
        'bolehAksesPesanan'
    );

    $methodAkses->setAccessible(true);

    $orderLama = PemesananModel::detail($idAktifLama);
    $orderBatas = PemesananModel::detail($idBatas);

    check(
        $methodAkses->invoke(
            $controllerRiwayat,
            $orderLama,
            $akunStaf['kasir']
        ) === false,
        'Otorisasi perubahan pesanan lama menolak kasir'
    );

    check(
        $methodAkses->invoke(
            $controllerRiwayat,
            $orderBatas,
            $akunStaf['kasir']
        ) === true,
        'Otorisasi pesanan dalam batas mengizinkan kasir'
    );

    check(
        $methodAkses->invoke(
            $controllerRiwayat,
            $orderLama,
            $akunStaf['admin']
        ) === true,
        'Otorisasi pesanan lama mengizinkan owner'
    );
} catch (Throwable $e) {
    check(
        false,
        'Terjadi exception: ' . $e->getMessage()
    );
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

// =====================================================
// 12. Verifikasi rollback
// =====================================================

$jumlahAkhir = (int) $pdo->query(
    'SELECT COUNT(*) FROM pemesanan'
)->fetchColumn();

check(
    $jumlahAwal === $jumlahAkhir,
    'Rollback berhasil, jumlah pesanan kembali seperti semula'
);

echo "\n========================================\n";
echo "Lulus : {$passed}\n";
echo "Gagal : {$failed}\n";
echo "========================================\n";

ob_end_flush();

exit($failed > 0 ? 1 : 0);
