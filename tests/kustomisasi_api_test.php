<?php

/**
 * Pengujian API dan integrasi kustomisasi menu dinamis.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

putenv('DB_NAME=quickbrew_test');
putenv('MIDTRANS_SERVER_KEY=DUMMY-Mid-server-UNITTEST-ONLY-000000');
putenv('MIDTRANS_CLIENT_KEY=DUMMY-Mid-client-UNITTEST-ONLY-000000');
putenv('GEOFENCE_ENABLED=false');
putenv('MIDTRANS_PROD=false');
putenv('APP_SECRET=dummy-app-secret-unittest-only-0123456789');

$root = dirname(__DIR__);

require_once $root . '/config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/KustomisasiModel.php';
require_once APP_ROOT . '/app/Models/MenuModel.php';
require_once APP_ROOT . '/app/Models/ResepMenuModel.php';
require_once APP_ROOT . '/app/Models/PemesananModel.php';

$pdo = db();

$activeDb = (string) $pdo->query(
    'SELECT current_database()'
)->fetchColumn();

if ($activeDb !== 'quickbrew_test') {
    fwrite(STDERR, "Database pengujian tidak valid.\n");
    exit(1);
}

$passed = 0;
$failed = 0;
$server = null;
$userIds = [];
$originalOptions = [];
$port = 18083;
$baseUrl = "http://127.0.0.1:{$port}/public/api";
$endpoint = '/admin/kustomisasi.php';
$logFile = tempnam(sys_get_temp_dir(), 'qb-kustomisasi-');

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
        'cookie' => $responseCookie,
    ];
}

function expectStatus(
    array $response,
    int $expected,
    string $label
): void {
    $valid = $response['status'] === $expected
        && ($response['body']['success'] ?? null)
            === ($expected >= 200 && $expected < 300);

    check($valid, $label . " (HTTP {$expected})");

    if (!$valid) {
        echo '  Status aktual: ' . $response['status'] . "\n";
        echo '  Respons: ' . json_encode($response['body']) . "\n";
    }
}

echo "=== Pengujian Kustomisasi Menu Dinamis ===\n";
echo "Database: {$activeDb}\n\n";

try {
    // =====================================================
    // 1. Persiapan data pengujian
    // =====================================================

    $originalOptions = $pdo->query(
        'SELECT id, harga_tambahan, aktif
         FROM opsi_kustomisasi'
    )->fetchAll(PDO::FETCH_ASSOC);

    if (count($originalOptions) < 14) {
        throw new RuntimeException(
            'Migrasi 007 atau seed kustomisasi belum lengkap.'
        );
    }

    $pdo->exec(
        'UPDATE opsi_kustomisasi SET aktif = TRUE'
    );

    $password = bin2hex(random_bytes(12));
    $prefix = 'uji-kustom-' . bin2hex(random_bytes(5));

    $stmt = $pdo->prepare(
        'INSERT INTO pengguna
            (nama, username, password, role)
         VALUES (?, ?, ?, ?)
         RETURNING id'
    );

    $usernames = [];

    foreach (['admin', 'kasir'] as $role) {
        $username = $prefix . '-' . $role;

        $stmt->execute([
            $prefix,
            $username,
            password_hash($password, PASSWORD_DEFAULT),
            $role,
        ]);

        $userIds[] = (int) $stmt->fetchColumn();
        $usernames[$role] = $username;
    }

    // =====================================================
    // 2. Menjalankan server HTTP pengujian
    // =====================================================

    $existing = @fsockopen('127.0.0.1', $port);

    if (is_resource($existing)) {
        fclose($existing);

        throw new RuntimeException(
            "Port {$port} sudah digunakan."
        );
    }

    if ($logFile === false) {
        throw new RuntimeException('Gagal membuat log.');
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
            'Gagal menjalankan server.'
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
    // 4. Daftar, detail dan CSRF
    // =====================================================

    $list = requestApi(
        'GET',
        $endpoint . '?action=list',
        null,
        $adminCookie
    );

    expectStatus($list, 200, 'Daftar kustomisasi');

    check(
        count($list['body']['data'] ?? []) === 5,
        'Terdapat lima grup kustomisasi'
    );

    $detail = requestApi(
        'GET',
        $endpoint . '?action=show&id=size-m',
        null,
        $adminCookie
    );

    expectStatus($detail, 200, 'Detail ukuran M');

    check(
        ($detail['body']['data']['id'] ?? null) === 'size-m',
        'ID detail sesuai'
    );

    $csrfResponse = requestApi(
        'GET',
        $endpoint . '?action=csrf',
        null,
        $adminCookie
    );

    expectStatus($csrfResponse, 200, 'Mengambil CSRF');

    $csrf = $csrfResponse['body']['data']['csrf_token'] ?? '';

    check(
        is_string($csrf)
        && preg_match('/^[a-f0-9]{64}$/', $csrf) === 1,
        'Format CSRF valid'
    );

    if ($csrf === '') {
        throw new RuntimeException('Token CSRF tidak tersedia.');
    }

    $updatePath = $endpoint . '?action=update&id=size-m';

    // =====================================================
    // 5. Validasi keamanan request
    // =====================================================

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            ['harga_tambahan' => 4500],
            $adminCookie
        ),
        403,
        'Update tanpa CSRF ditolak'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            ['harga_tambahan' => 4500],
            $adminCookie,
            'token-salah'
        ),
        403,
        'CSRF salah ditolak'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            ['harga_tambahan' => 4500],
            $kasirCookie,
            $csrf
        ),
        403,
        'Update oleh kasir ditolak'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            ['harga_tambahan' => 4500],
            $adminCookie,
            $csrf,
            'text/plain'
        ),
        415,
        'Content-Type salah ditolak'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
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
            'PATCH',
            $updatePath,
            null,
            $adminCookie,
            $csrf,
            'application/json',
            '[]'
        ),
        400,
        'JSON array ditolak'
    );

    expectStatus(
        requestApi('GET', $updatePath, null, $adminCookie),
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

    expectStatus(
        requestApi(
            'GET',
            $endpoint . '?action=show',
            null,
            $adminCookie
        ),
        400,
        'ID kosong ditolak'
    );

    expectStatus(
        requestApi(
            'GET',
            $endpoint . '?action=show&id=size%00m',
            null,
            $adminCookie
        ),
        400,
        'ID mengandung NUL ditolak'
    );

    expectStatus(
        requestApi(
            'GET',
            $endpoint . '?action=show&id=tidak-ada',
            null,
            $adminCookie
        ),
        404,
        'Opsi tidak ditemukan'
    );

    // =====================================================
    // 6. Validasi perubahan data
    // =====================================================

    $invalidCases = [
        [['harga_tambahan' => -1], 'Harga negatif'],
        [['harga_tambahan' => 1.5], 'Harga desimal'],
        [['harga_tambahan' => '4500'], 'Harga string'],
        [['harga_tambahan' => null], 'Harga null'],
        [['harga_tambahan' => 2147483648], 'Harga overflow'],
        [['aktif' => 'false'], 'Status string'],
        [['aktif' => 1], 'Status integer'],
        [['aktif' => null], 'Status null'],
        [['label' => 'Ukuran Baru'], 'Perubahan label'],
        [['unknown' => true], 'Field tidak dikenal'],
    ];

    foreach ($invalidCases as [$payload, $label]) {
        expectStatus(
            requestApi(
                'PATCH',
                $updatePath,
                $payload,
                $adminCookie,
                $csrf
            ),
            422,
            $label . ' ditolak'
        );
    }

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            null,
            $adminCookie,
            $csrf,
            'application/json',
            '{}'
        ),
        422,
        'Update kosong ditolak'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $endpoint . '?action=update&id=type-hot',
            ['harga_tambahan' => 1000],
            $adminCookie,
            $csrf
        ),
        422,
        'Harga tambahan tipe minuman ditolak'
    );

    // =====================================================
    // 7. Perubahan harga dinamis
    // =====================================================

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            ['harga_tambahan' => 4500],
            $adminCookie,
            $csrf
        ),
        200,
        'Update harga ukuran M'
    );

    check(
        KustomisasiModel::find('size-m')['harga_tambahan']
            === 4500,
        'Harga ukuran tersimpan di database'
    );

    check(
        (customization_options()['size']['prices']['M'] ?? null)
            === 4500,
        'Helper membaca harga terbaru'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $endpoint . '?action=update&id=extra-shot',
            ['harga_tambahan' => 6000],
            $adminCookie,
            $csrf
        ),
        200,
        'Update harga Extra Shot'
    );

    $customerMenu = requestApi(
        'GET',
        '/pelanggan/menu.php'
    );

    expectStatus(
        $customerMenu,
        200,
        'API menu pelanggan'
    );

    check(
        (
            $customerMenu['body']['customization_options']
                ['size']['prices']['M'] ?? null
        ) === 4500,
        'API pelanggan membaca harga terbaru'
    );

    // =====================================================
    // 8. Integrasi perhitungan harga dan snapshot
    // =====================================================

    $menu = null;

    foreach (MenuModel::allForApi() as $candidate) {
        if (
            !empty($candidate['customizable'])
            && (int) $candidate['stock'] > 0
        ) {
            $menu = $candidate;
            break;
        }
    }

    if ($menu === null) {
        throw new RuntimeException(
            'Tidak ada menu minuman dengan stok tersedia.'
        );
    }

    $rawItems = [
        [
            'id' => $menu['id'],
            'quantity' => 1,
            'size' => 'M',
            'type' => 'Ice',
            'sugar' => 'Normal Sugar',
            'ice' => 'Normal Ice',
            'addons' => ['extra-shot'],
        ],
    ];

    $priced = PemesananModel::price($rawItems);

    check(
        ($priced['error'] ?? null) === null
        && !empty($priced['lines']),
        'Perhitungan pesanan berhasil'
    );

    if (empty($priced['lines'])) {
        throw new RuntimeException(
            'Perhitungan gagal: '
            . json_encode($priced['error'] ?? null)
        );
    }

    $line = $priced['lines'][0];
    $snapshot = $line['kustomisasi_snapshot'] ?? [];

    check(
        (int) $line['harga']
            === (int) $menu['price'] + 4500 + 6000,
        'Harga checkout menggunakan harga database'
    );

    check(
        ($snapshot['size']['price'] ?? null) === 4500,
        'Snapshot menyimpan harga ukuran'
    );

    check(
        ($snapshot['addons'][0]['id'] ?? null) === 'extra-shot'
        && ($snapshot['addons'][0]['price'] ?? null) === 6000,
        'Snapshot menyimpan ID dan harga add-on'
    );

    $expectedSubtotal = (int) $menu['price'] + 10500;

    check(
        ($priced['total'] ?? null)
            === $expectedSubtotal
                + (int) round($expectedSubtotal * 0.10),
        'Total pesanan dan pajak benar'
    );

    // =====================================================
    // 9. Harga historis dan opsi nonaktif
    // =====================================================

    expectStatus(
        requestApi(
            'PATCH',
            $updatePath,
            ['harga_tambahan' => 7000],
            $adminCookie,
            $csrf
        ),
        200,
        'Mengubah kembali harga ukuran M'
    );

    $newPrice = PemesananModel::price($rawItems);

    check(
        ($newPrice['lines'][0]['harga'] ?? null)
            === (int) $menu['price'] + 7000 + 6000,
        'Pesanan baru menggunakan harga terbaru'
    );

    check(
        ($snapshot['size']['price'] ?? null) === 4500,
        'Snapshot hasil perhitungan lama tetap sama'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $endpoint . '?action=update&id=extra-shot',
            ['aktif' => false],
            $adminCookie,
            $csrf
        ),
        200,
        'Menonaktifkan Extra Shot'
    );

    check(
        !in_array(
            'extra-shot',
            array_column(
                customization_options()['addons']['items'],
                'id'
            ),
            true
        ),
        'Add-on nonaktif tidak ditampilkan'
    );

    check(
        in_array(
            'extra-shot',
            array_column(
                customization_options(true)['addons']['items'],
                'id'
            ),
            true
        ),
        'Add-on nonaktif tetap tersedia untuk histori'
    );

    $rejected = PemesananModel::price($rawItems);

    check(
        !empty($rejected['error']),
        'Checkout dengan add-on nonaktif ditolak'
    );

    // =====================================================
    // 10. Integrasi kebutuhan stok
    // =====================================================

    check(
        in_array(
            'extra-shot',
            ResepMenuModel::ekstrakAddonIds(
                'M, Ice, Normal Sugar, Normal Ice, Extra Shot'
            ),
            true
        ),
        'Catatan pesanan lama tetap dikenali'
    );

    $snapshotLine = $line;
    $snapshotLine['catatan'] = null;

    $legacyLine = $line;
    unset($legacyLine['kustomisasi_snapshot']);

    $snapshotNeeds = ResepMenuModel::hitungKebutuhanPesanan(
        [$snapshotLine]
    );

    $legacyNeeds = ResepMenuModel::hitungKebutuhanPesanan(
        [$legacyLine]
    );

    check(
        !empty($snapshotNeeds)
        && $snapshotNeeds == $legacyNeeds,
        'Kebutuhan bahan dari snapshot sesuai catatan lama'
    );

    // =====================================================
    // 11. Perlindungan opsi terakhir
    // =====================================================

    expectStatus(
        requestApi(
            'PATCH',
            $endpoint . '?action=update&id=type-hot',
            ['aktif' => false],
            $adminCookie,
            $csrf
        ),
        200,
        'Menonaktifkan tipe Hot'
    );

    expectStatus(
        requestApi(
            'PATCH',
            $endpoint . '?action=update&id=type-ice',
            ['aktif' => false],
            $adminCookie,
            $csrf
        ),
        422,
        'Penonaktifan opsi wajib terakhir ditolak'
    );

    check(
        KustomisasiModel::find('type-ice')['aktif'] === true,
        'Opsi terakhir tetap aktif'
    );

} catch (Throwable $e) {
    check(false, 'Exception: ' . $e->getMessage());

} finally {
    // Hentikan server pengujian.
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }

    // Kembalikan konfigurasi seperti sebelum pengujian.
    try {
        $restore = $pdo->prepare(
            'UPDATE opsi_kustomisasi
             SET harga_tambahan = ?, aktif = ?
             WHERE id = ?'
        );

        foreach ($originalOptions as $option) {
            $active = in_array(
                $option['aktif'],
                [true, 1, '1', 't', 'true'],
                true
            );

            $restore->execute([
                $option['harga_tambahan'],
                $active ? 'true' : 'false',
                $option['id'],
            ]);
        }

        $deleteUser = $pdo->prepare(
            'DELETE FROM pengguna WHERE id = ?'
        );

        foreach ($userIds as $id) {
            $deleteUser->execute([$id]);
        }

        echo "\nData pengujian telah dibersihkan.\n";

    } catch (Throwable $e) {
        check(false, 'Cleanup gagal: ' . $e->getMessage());
    }

    if ($logFile !== false && is_file($logFile)) {
        if ($failed > 0) {
            echo "\n=== LOG SERVER ===\n";
            echo file_get_contents($logFile);
        }

        unlink($logFile);
    }
}

echo "\n=== HASIL PENGUJIAN ===\n";
echo "PASS: {$passed}\n";
echo "FAIL: {$failed}\n";

exit($failed === 0 ? 0 : 1);