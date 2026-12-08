<?php

/**
 * Pengujian HTTP API Admin Menu.
 * Hanya menggunakan database quickbrew_test.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

putenv('DB_NAME=quickbrew_test');
putenv('MIDTRANS_SERVER_KEY=DUMMY-Mid-server-UNITTEST-ONLY-000000');
putenv('MIDTRANS_CLIENT_KEY=DUMMY-Mid-client-UNITTEST-ONLY-000000');
putenv('MIDTRANS_PROD=false');
putenv('APP_SECRET=dummy-app-secret-unittest-only-0123456789');

$root = dirname(__DIR__);

require_once $root . '/config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/MenuModel.php';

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

$prefix = 'AdminMenuUji-' . bin2hex(random_bytes(5));

$menuIds = [];
$userIds = [];
$orderId = null;
$server = null;

$port = 18081;
$baseUrl = "http://127.0.0.1:{$port}/public/api";
$endpoint = '/admin/menu.php';

$logFile = tempnam(sys_get_temp_dir(), 'qb-menu-');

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

/** Menjalankan request HTTP tanpa ketergantungan ekstensi cURL. */
function requestApi(
    string $method,
    string $path,
    ?array $body = null,
    string $cookie = '',
    ?string $csrf = null,
    string $contentType = 'application/json',
    ?string $rawBody = null
): array {
    global $baseUrl;

    $headers = [
        'Accept: application/json',
        'Content-Type: ' . $contentType,
        'Connection: close',
    ];

    if ($cookie !== '') {
        $headers[] = 'Cookie: ' . $cookie;
    }

    if ($csrf !== null) {
        $headers[] = 'X-CSRF-Token: ' . $csrf;
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $rawBody
                ?? ($body === null ? '' : json_encode($body)),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 10,
        ],
    ]);

    $output = @file_get_contents(
        $baseUrl . $path,
        false,
        $context
    );

    if ($output === false) {
        throw new RuntimeException('Request HTTP gagal.');
    }

    $responseHeaders = $http_response_header ?? [];

    preg_match(
        '/HTTP\/\S+\s+(\d+)/',
        $responseHeaders[0] ?? '',
        $matches
    );

    $responseCookie = '';

    foreach ($responseHeaders as $header) {
        if (stripos($header, 'Set-Cookie:') === 0) {
            $responseCookie = trim(
                explode(';', substr($header, 11))[0]
            );
        }
    }

    return [
        'status' => (int) ($matches[1] ?? 0),
        'body' => json_decode($output, true),
        'headers' => $responseHeaders,
        'cookie' => $responseCookie,
    ];
}

function expectStatus(
    array $response,
    int $expected,
    string $label
): void {
    check(
        $response['status'] === $expected
        && ($response['body']['success'] ?? null)
            === ($expected >= 200 && $expected < 300),
        $label . " (HTTP {$expected})"
    );
}

echo "=== Pengujian API Admin Menu ===\n";
echo "Database: {$activeDb}\n\n";

try {
    // =====================================================
    // 1. Menjalankan server pengujian
    // =====================================================

    $existing = @fsockopen('127.0.0.1', $port);

    if (is_resource($existing)) {
        fclose($existing);

        throw new RuntimeException(
            "Port {$port} sudah digunakan."
        );
    }

    if ($logFile === false) {
        throw new RuntimeException(
            'Gagal membuat file log pengujian.'
        );
    }

    $server = proc_open(
        [
            PHP_BINARY,
            '-S',
            "127.0.0.1:{$port}",
            '-t',
            $root,
        ],
        [
            0 => [
                'file',
                PHP_OS_FAMILY === 'Windows'
                    ? 'NUL'
                    : '/dev/null',
                'r',
            ],
            1 => ['file', $logFile, 'a'],
            2 => ['file', $logFile, 'a'],
        ],
        $pipes,
        $root
    );

    if (!is_resource($server)) {
        throw new RuntimeException(
            'Gagal menjalankan server pengujian.'
        );
    }

    $ready = false;

    for ($i = 0; $i < 50; $i++) {
        $socket = @fsockopen(
            '127.0.0.1',
            $port,
            $errno,
            $errstr,
            0.2
        );

        if (is_resource($socket)) {
            fclose($socket);
            $ready = true;
            break;
        }

        usleep(100000);
    }

    if (!$ready) {
        throw new RuntimeException(
            'Server pengujian tidak siap.'
        );
    }

    // =====================================================
    // 2. Membuat akun dan data pengujian
    // =====================================================

    $category = $pdo->query(
        'SELECT id, nama_kategori
         FROM kategori ORDER BY id LIMIT 1'
    )->fetch();

    $mejaId = (int) $pdo->query(
        'SELECT id FROM meja ORDER BY id LIMIT 1'
    )->fetchColumn();

    if (!$category || $mejaId <= 0) {
        throw new RuntimeException(
            'Data kategori atau meja tidak tersedia.'
        );
    }

    $categorySlug = slugify($category['nama_kategori']);

    $password = bin2hex(random_bytes(12));
    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    $stmt = $pdo->prepare(
        'INSERT INTO pengguna
            (nama, username, password, role)
         VALUES (?, ?, ?, ?)
         RETURNING id'
    );

    $usernames = [];

    foreach (['admin', 'kasir'] as $role) {
        $username = strtolower($prefix . '-' . $role);

        $stmt->execute([
            $prefix,
            $username,
            $passwordHash,
            $role,
        ]);

        $userIds[] = (int) $stmt->fetchColumn();
        $usernames[$role] = $username;
    }

    // =====================================================
    // 3. Autentikasi dan otorisasi
    // =====================================================

    expectStatus(
        requestApi('GET', $endpoint),
        401,
        'Akses tanpa login ditolak'
    );

    $adminLogin = requestApi(
        'POST',
        '/auth.php?action=login',
        [
            'username' => $usernames['admin'],
            'password' => $password,
        ]
    );

    expectStatus($adminLogin, 200, 'Login admin');

    $adminCookie = $adminLogin['cookie'];

    $kasirLogin = requestApi(
        'POST',
        '/auth.php?action=login',
        [
            'username' => $usernames['kasir'],
            'password' => $password,
        ]
    );

    expectStatus($kasirLogin, 200, 'Login kasir');

    $kasirCookie = $kasirLogin['cookie'];

    if ($adminCookie === '' || $kasirCookie === '') {
        throw new RuntimeException(
            'Cookie login tidak tersedia.'
        );
    }

    expectStatus(
        requestApi('GET', $endpoint, null, $kasirCookie),
        403,
        'Role kasir ditolak'
    );

    // =====================================================
    // 4. CSRF dan keamanan endpoint
    // =====================================================

    $csrfResponse = requestApi(
        'GET',
        $endpoint . '?action=csrf',
        null,
        $adminCookie
    );

    expectStatus(
        $csrfResponse,
        200,
        'Mengambil token CSRF'
    );

    $csrf = $csrfResponse['body']['data']['csrf_token'] ?? '';

    check(
        is_string($csrf)
        && preg_match('/^[a-f0-9]{64}$/', $csrf) === 1,
        'Format token CSRF valid'
    );

    if ($csrf === '') {
        throw new RuntimeException(
            'Token CSRF tidak tersedia.'
        );
    }

    $payload = [
        'name' => $prefix . '-Menu',
        'price' => 20000,
        'category' => $categorySlug,
        'description' => 'Menu pengujian',
        'image' => '',
        'stock' => 10,
        'active' => true,
    ];

    $storePath = $endpoint . '?action=store';

    expectStatus(
        requestApi('POST', $storePath, $payload, $adminCookie),
        403,
        'Tambah menu tanpa CSRF ditolak'
    );

    expectStatus(
        requestApi(
            'POST',
            $storePath,
            $payload,
            $adminCookie,
            'token-salah'
        ),
        403,
        'Token CSRF salah ditolak'
    );

    expectStatus(
        requestApi(
            'POST',
            $storePath,
            $payload,
            $adminCookie,
            $csrf,
            'text/plain'
        ),
        415,
        'Content-Type salah ditolak'
    );

    expectStatus(
        requestApi(
            'POST',
            $storePath,
            null,
            $adminCookie,
            $csrf,
            'application/json',
            '{invalid-json'
        ),
        400,
        'JSON rusak ditolak'
    );

    expectStatus(
        requestApi(
            'GET',
            $storePath,
            null,
            $adminCookie
        ),
        405,
        'Method salah ditolak'
    );

    expectStatus(
        requestApi(
            'GET',
            $endpoint . '?action=unknown',
            null,
            $adminCookie
        ),
        400,
        'Action tidak dikenal ditolak'
    );

    // =====================================================
    // 5. Validasi input menu
    // =====================================================

    $invalidCases = [
        ['name', '', 'Nama kosong'],
        ['name', str_repeat('a', 151), 'Nama terlalu panjang'],
        ['name', "Menu\0", 'Nama mengandung NUL'],
        ['name', ['Menu'], 'Nama array'],
        ['price', -1, 'Harga negatif'],
        ['price', 1.5, 'Harga desimal'],
        ['price', '20000', 'Harga string'],
        ['price', 2147483648, 'Harga melebihi batas'],
        ['stock', -1, 'Stok negatif'],
        ['stock', 1.5, 'Stok desimal'],
        ['stock', '10', 'Stok string'],
        ['stock', 2147483648, 'Stok melebihi batas'],
        ['active', 'false', 'Active string'],
        ['active', 1, 'Active integer'],
        ['category', '', 'Kategori kosong'],
        ['image', str_repeat('a', 256), 'Path terlalu panjang'],
        ['description', null, 'Deskripsi null'],
        ['unknown', true, 'Field tidak dikenal'],
    ];

    foreach ($invalidCases as [$field, $value, $label]) {
        $invalidPayload = $payload;
        $invalidPayload[$field] = $value;

        expectStatus(
            requestApi(
                'POST',
                $storePath,
                $invalidPayload,
                $adminCookie,
                $csrf
            ),
            422,
            $label
        );
    }

    $missing = $payload;
    unset($missing['name']);

    expectStatus(
        requestApi(
            'POST',
            $storePath,
            $missing,
            $adminCookie,
            $csrf
        ),
        422,
        'Field wajib tidak tersedia'
    );

    $invalidCategory = $payload;
    $invalidCategory['category'] = $prefix;

    expectStatus(
        requestApi(
            'POST',
            $storePath,
            $invalidCategory,
            $adminCookie,
            $csrf
        ),
        400,
        'Kategori tidak ditemukan'
    );

    // =====================================================
    // 6. Membuat menu melalui API
    // =====================================================

    $created = requestApi(
        'POST',
        $storePath,
        $payload,
        $adminCookie,
        $csrf
    );

    expectStatus($created, 201, 'Tambah menu berhasil');

    $menuId = (int) ($created['body']['data']['id'] ?? 0);

    if ($menuId <= 0) {
        throw new RuntimeException(
            'ID menu baru tidak tersedia.'
        );
    }

    $menuIds[] = $menuId;

    $showPath = $endpoint . '?action=show&id=' . $menuId;
    $updatePath = $endpoint . '?action=update&id=' . $menuId;
    $deletePath = $endpoint . '?action=delete&id=' . $menuId;

    $detail = requestApi(
        'GET',
        $showPath,
        null,
        $adminCookie
    );

    expectStatus($detail, 200, 'Detail menu berhasil');

    $data = $detail['body']['data'] ?? [];

    check(
        ($data['name'] ?? null) === $payload['name'],
        'Nama menu tidak tertimpa nama kategori'
    );

    check(
        ($data['price'] ?? null) === 20000,
        'Harga menu tersimpan dengan benar'
    );

    check(
        ($data['active'] ?? null) === true,
        'Menu baru berstatus aktif'
    );

    check(
        ($data['stock'] ?? null) === 10
        && ($data['finished_stock'] ?? null) === 10,
        'Stok efektif dan stok jadi benar'
    );

    // =====================================================
    // 7. Nonaktifkan dan aktifkan kembali menu
    // =====================================================

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            ['active' => false],
            $adminCookie,
            $csrf
        ),
        200,
        'Nonaktifkan menu'
    );

    $list = requestApi(
        'GET',
        $endpoint,
        null,
        $adminCookie
    );

    expectStatus($list, 200, 'Daftar menu admin');

    $adminMenus = array_column(
        $list['body']['data'] ?? [],
        null,
        'id'
    );

    check(
        isset($adminMenus[$menuId])
        && $adminMenus[$menuId]['active'] === false,
        'Menu nonaktif tetap muncul pada daftar admin'
    );

    check(
        !in_array(
            $menuId,
            array_column(MenuModel::allForApi(), 'id'),
            true
        ),
        'Menu nonaktif tidak muncul pada API pelanggan'
    );

    check(
        !in_array(
            $menuId,
            array_column(MenuModel::all(), 'id'),
            true
        ),
        'Menu nonaktif tidak muncul pada katalog pelanggan'
    );

    $corsFound = false;

    foreach ($list['headers'] as $header) {
        if (stripos(
            $header,
            'Access-Control-Allow-Origin:'
        ) === 0) {
            $corsFound = true;
        }
    }

    check(!$corsFound, 'Header CORS wildcard dihapus');

    expectStatus(
        requestApi(
            'PUT',
            $updatePath,
            ['active' => true, 'stock' => 0],
            $adminCookie,
            $csrf
        ),
        200,
        'Aktifkan kembali menu dengan stok habis'
    );

    $list = requestApi(
        'GET',
        $endpoint,
        null,
        $adminCookie
    );

    $adminMenus = array_column(
        $list['body']['data'] ?? [],
        null,
        'id'
    );

    check(
        isset($adminMenus[$menuId])
        && $adminMenus[$menuId]['active'] === true
        && $adminMenus[$menuId]['stock'] === 0
        && $adminMenus[$menuId]['status'] === 'soldout',
        'Menu aktif dengan stok habis tetap muncul'
    );

    // =====================================================
    // 8. Validasi update dan ID
    // =====================================================

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            ['active' => false],
            $adminCookie
        ),
        403,
        'Update tanpa CSRF ditolak'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            ['stock' => -1],
            $adminCookie,
            $csrf
        ),
        422,
        'Update stok negatif ditolak'
    );

    foreach (['0', '-1', '1abc', '1.5', '2147483648'] as $id) {
        expectStatus(
            requestApi(
                'GET',
                $endpoint . '?action=show&id=' . $id,
                null,
                $adminCookie
            ),
            400,
            "ID {$id} ditolak"
        );
    }

    // =====================================================
    // 9. DELETE menu tanpa transaksi
    // =====================================================

    expectStatus(
        requestApi(
            'DELETE',
            $deletePath,
            null,
            $adminCookie
        ),
        403,
        'DELETE tanpa CSRF ditolak'
    );

    expectStatus(
        requestApi(
            'DELETE',
            $deletePath,
            null,
            $adminCookie,
            $csrf
        ),
        200,
        'Menu tanpa transaksi berhasil dihapus'
    );

    expectStatus(
        requestApi(
            'GET',
            $showPath,
            null,
            $adminCookie
        ),
        404,
        'Detail menu yang sudah dihapus ditolak'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            ['active' => true],
            $adminCookie,
            $csrf
        ),
        404,
        'Update menu yang tidak ditemukan ditolak'
    );

    expectStatus(
        requestApi(
            'DELETE',
            $deletePath,
            null,
            $adminCookie,
            $csrf
        ),
        404,
        'DELETE menu yang tidak ditemukan ditolak'
    );

    // =====================================================
    // 10. DELETE menu dengan riwayat transaksi
    // =====================================================

    $payload['name'] = $prefix . '-Riwayat';

    $created = requestApi(
        'POST',
        $storePath,
        $payload,
        $adminCookie,
        $csrf
    );

    expectStatus(
        $created,
        201,
        'Membuat menu untuk pengujian riwayat'
    );

    $historyMenuId = (int) (
        $created['body']['data']['id'] ?? 0
    );

    if ($historyMenuId <= 0) {
        throw new RuntimeException(
            'Menu pengujian riwayat gagal dibuat.'
        );
    }

    $menuIds[] = $historyMenuId;

    $stmt = $pdo->prepare(
        "INSERT INTO pemesanan
            (meja_id, nama_pelanggan, email_pelanggan,
             total_harga, status_pemesanan)
         VALUES (?, ?, ?, ?, 'selesai')
         RETURNING id"
    );

    $stmt->execute([
        $mejaId,
        $prefix,
        'admin-menu-test@example.com',
        20000,
    ]);

    $orderId = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'INSERT INTO detail_pemesanan
            (menu_id, pemesanan_id, harga, jumlah, subtotal)
         VALUES (?, ?, ?, ?, ?)'
    );

    $stmt->execute([
        $historyMenuId,
        $orderId,
        20000,
        1,
        20000,
    ]);

    expectStatus(
        requestApi(
            'DELETE',
            $endpoint . '?action=delete&id=' . $historyMenuId,
            null,
            $adminCookie,
            $csrf
        ),
        409,
        'Menu dengan riwayat transaksi tidak dapat dihapus'
    );

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM detail_pemesanan
         WHERE pemesanan_id = ? AND menu_id = ?'
    );

    $stmt->execute([$orderId, $historyMenuId]);

    check(
        (int) $stmt->fetchColumn() === 1,
        'Riwayat transaksi tetap aman'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $endpoint . '?action=update&id=' . $historyMenuId,
            ['active' => false],
            $adminCookie,
            $csrf
        ),
        200,
        'Menu dengan riwayat dapat dinonaktifkan'
    );

} catch (Throwable $e) {
    check(false, 'Exception: ' . $e->getMessage());

} finally {
    // =====================================================
    // 11. Membersihkan data pengujian
    // =====================================================

    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }

    try {
        if ($orderId !== null) {
            $stmt = $pdo->prepare(
                'DELETE FROM pemesanan WHERE id = ?'
            );
            $stmt->execute([$orderId]);
        }

        foreach ($menuIds as $id) {
            $stmt = $pdo->prepare(
                'DELETE FROM menu WHERE id = ?'
            );
            $stmt->execute([$id]);
        }

        foreach ($userIds as $id) {
            $stmt = $pdo->prepare(
                'DELETE FROM pengguna WHERE id = ?'
            );
            $stmt->execute([$id]);
        }

        check(true, 'Data pengujian berhasil dibersihkan');

    } catch (Throwable $e) {
        check(false, 'Cleanup gagal: ' . $e->getMessage());
    }

    if (is_string($logFile) && is_file($logFile)) {
        if ($failed > 0) {
            echo "\n=== Log Server ===\n";
            echo file_get_contents($logFile);
        }

        unlink($logFile);
    }
}

echo "\n========================================\n";
echo "Lulus : {$passed}\n";
echo "Gagal : {$failed}\n";
echo "========================================\n";

exit($failed > 0 ? 1 : 0);