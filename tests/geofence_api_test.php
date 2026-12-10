<?php

/**
 * Pengujian HTTP API PostGIS Geofencing QuickBrew.
 * Hanya menggunakan database quickbrew_test.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

putenv('DB_NAME=quickbrew_test');
putenv('APP_ENV=development');
putenv('GEOFENCE_ENABLED=true');
putenv('CHECKOUT_RATE_MAX=30');
putenv('MIDTRANS_SERVER_KEY=DUMMY-Mid-server-UNITTEST-ONLY-000000');
putenv('MIDTRANS_CLIENT_KEY=DUMMY-Mid-client-UNITTEST-ONLY-000000');
putenv('MIDTRANS_PROD=false');
putenv('APP_SECRET=dummy-app-secret-unittest-only-0123456789');

$root = dirname(__DIR__);

require_once $root . '/config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/LokasiCafeModel.php';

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
$port = 18084;
$baseUrl = "http://127.0.0.1:{$port}/public/api";
$server = null;
$logFile = tempnam(sys_get_temp_dir(), 'qb-geofence-');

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
        throw new RuntimeException(
            'Request HTTP gagal: ' . $path
        );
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
        'headers' => $responseHeaders,
        'raw' => $output,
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
        echo "  Status aktual: {$response['status']}\n";
        echo "  Respons: {$response['raw']}\n";
    }
}

/**
 * Menguji checkout HTTP menggunakan sesi pelanggan baru.
 */
function testCheckout(
    array $coordinates,
    int $expected,
    string $label,
    bool $geofenceEnabled = true,
    bool $verifiedSession = true
): void {
    global $baseUrl, $pdo;

    $locationApi = '/pelanggan/lokasi.php';
    $orderApi = '/pelanggan/pemesanan.php';

    $status = requestApi('GET', $locationApi);
    $cookie = $status['cookie'];

    if ($cookie === '') {
        throw new RuntimeException(
            'Cookie checkout tidak tersedia.'
        );
    }

    if ($geofenceEnabled) {
        $verification = requestApi(
            'POST',
            $locationApi,
            [
                'latitude' => -7.943972,
                'longitude' => 112.614585,
            ],
            $cookie
        );

        if ($verification['status'] !== 200) {
            throw new RuntimeException(
                'Persiapan sesi checkout gagal: '
                . $verification['raw']
            );
        }
    }

    $tableCode = 'MEJA01';

    // Ambil token CSRF dari halaman checkout pelanggan.
    $originalBaseUrl = $baseUrl;

    try {
        $baseUrl = substr($baseUrl, 0, -4);

        $page = requestApi(
            'GET',
            '/?page=checkout&meja='
                . rawurlencode($tableCode),
            null,
            $cookie
        );
    } finally {
        $baseUrl = $originalBaseUrl;
    }

    if ($page['cookie'] !== '') {
        $cookie = $page['cookie'];
    }

    if ($page['status'] !== 200
        || !preg_match(
            '/name="csrf_token"\s+value="([^"]+)"/',
            $page['raw'],
            $matches
        )) {
        throw new RuntimeException(
            'Token CSRF checkout tidak ditemukan. HTTP '
            . $page['status']
        );
    }

    $csrf = html_entity_decode(
        $matches[1],
        ENT_QUOTES,
        'UTF-8'
    );

    // Hapus verifikasi lokasi untuk skenario sesi tidak valid.
    if ($geofenceEnabled && !$verifiedSession) {
        $denied = requestApi(
            'POST',
            $locationApi,
            [
                'latitude' => -7.945000,
                'longitude' => 112.614585,
            ],
            $cookie
        );

        if ($denied['status'] !== 403) {
            throw new RuntimeException(
                'Gagal menyiapkan sesi tanpa verifikasi.'
            );
        }
    }

    $menuId = (int) $pdo->query(
        "SELECT id FROM menu
         WHERE nama_menu = 'Croissant Butter'
         LIMIT 1"
    )->fetchColumn();

    if ($menuId <= 0) {
        throw new RuntimeException(
            'Menu pengujian tidak ditemukan.'
        );
    }

    $payload = array_merge([
        'csrf_token' => $csrf,
        'meja' => $tableCode,
        'nama' => 'Checkout Geofence Test',
        'email' => '',
        'metode' => 'tunai',
        'catatan' => '',
        'items' => [
            [
                'id' => $menuId,
                'quantity' => 1,
            ],
        ],
    ], $coordinates);

    $response = requestApi(
        'POST',
        $orderApi,
        $payload,
        $cookie
    );

    expectStatus($response, $expected, $label);
}

function startServer(): void
{
    global $root, $port, $server, $logFile;

    $existing = @fsockopen('127.0.0.1', $port);

    if (is_resource($existing)) {
        fclose($existing);
        throw new RuntimeException(
            "Port {$port} sudah digunakan."
        );
    }

    if ($logFile === false) {
        throw new RuntimeException(
            'Gagal membuat file log.'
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
            'Server pengujian gagal dijalankan.'
        );
    }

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
            return;
        }

        usleep(100000);
    }

    throw new RuntimeException(
        'Server pengujian tidak siap.'
    );
}

function stopServer(): void
{
    global $server;

    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }

    $server = null;
}

echo "=== Pengujian HTTP API Geofencing ===\n";
echo "Database: {$activeDb}\n\n";

try {
    // Reset schema khusus database pengujian.
    $pdo->exec(
        (string) file_get_contents(
            APP_ROOT . '/SQL/QuickBrew.sql'
        )
    );

    $pdo->exec(
        (string) file_get_contents(
            APP_ROOT . '/SQL/migrations/008_postgis_geofencing.sql'
        )
    );

    $version = $pdo->query(
        'SELECT PostGIS_Version()'
    )->fetchColumn();

    check(
        is_string($version) && $version !== '',
        'PostGIS tersedia'
    );

    startServer();

    $public = '/pelanggan/lokasi.php';
    $admin = '/admin/lokasi.php';
    $menu = '/pelanggan/menu.php';
    $order = '/pelanggan/pemesanan.php';

    $inside = [
        'latitude' => -7.943972,
        'longitude' => 112.614585,
    ];

    $outside = [
        'latitude' => -7.945000,
        'longitude' => 112.614585,
    ];

    $originalLocation = LokasiCafeModel::aktif();

    // =====================================================
    // 1. Status lokasi dan guard menu
    // =====================================================

    echo "\n--- Status lokasi dan guard menu ---\n";

    $status = requestApi('GET', $public);

    expectStatus(
        $status, 200, 'Status lokasi pelanggan'
    );

    $customerCookie = $status['cookie'];

    if ($customerCookie === '') {
        throw new RuntimeException(
            'Cookie pelanggan tidak tersedia.'
        );
    }

    check(
        ($status['body']['data']['verified'] ?? null) === false,
        'Sesi awal belum terverifikasi'
    );

    $blocked = requestApi(
        'GET', $menu, null, $customerCookie
    );

    expectStatus(
        $blocked, 403,
        'Menu sebelum verifikasi ditolak'
    );

    check(
        ($blocked['body']['data']['kode'] ?? null)
            === 'lokasi_belum_terverifikasi',
        'Kode error guard menu sesuai'
    );

    // Pengujian checkout dengan geofencing aktif.
    echo "\n--- Checkout geofencing aktif ---\n";

    testCheckout(
        [],
        201,
        'Checkout tanpa koordinat dengan sesi valid'
    );

    testCheckout(
        ['latitude' => null, 'longitude' => null],
        201,
        'Checkout koordinat null dengan sesi valid'
    );

    testCheckout(
        ['latitude' => '', 'longitude' => ''],
        201,
        'Checkout koordinat kosong dengan sesi valid'
    );

    testCheckout(
        ['latitude' => null, 'longitude' => null],
        403,
        'Checkout koordinat kosong tanpa sesi valid',
        true,
        false
    );

    testCheckout(
        ['latitude' => -7.943972],
        422,
        'Checkout hanya mengirim latitude'
    );

    testCheckout(
        ['latitude' => 91, 'longitude' => 112.614585],
        422,
        'Checkout koordinat tidak valid'
    );

    testCheckout(
        $outside,
        403,
        'Checkout di luar radius'
    );

    testCheckout(
        $inside,
        201,
        'Checkout dalam radius'
    );

    // =====================================================
    // 2. Validasi request pelanggan
    // =====================================================

    echo "\n--- Validasi request pelanggan ---\n";

    expectStatus(
        requestApi('DELETE', $public),
        405,
        'Method DELETE ditolak'
    );

    expectStatus(
        requestApi(
            'POST', $public, $inside,
            $customerCookie, null, 'text/plain'
        ),
        415,
        'Content-Type salah ditolak'
    );

    expectStatus(
        requestApi(
            'POST', $public, null,
            $customerCookie, null,
            'application/json', '{invalid'
        ),
        400,
        'JSON rusak ditolak'
    );

    $invalidCoordinates = [
        [
            ['latitude' => 91, 'longitude' => 112],
            'Latitude lebih dari 90'
        ],
        [
            ['latitude' => -91, 'longitude' => 112],
            'Latitude kurang dari -90'
        ],
        [
            ['latitude' => -7, 'longitude' => 181],
            'Longitude lebih dari 180'
        ],
        [
            ['latitude' => -7, 'longitude' => -181],
            'Longitude kurang dari -180'
        ],
        [
            ['latitude' => 'abc', 'longitude' => 112],
            'Latitude teks'
        ],
        [
            ['latitude' => '-7', 'longitude' => 112],
            'Latitude string numerik'
        ],
        [
            ['latitude' => [], 'longitude' => 112],
            'Latitude array'
        ],
        [
            ['latitude' => true, 'longitude' => 112],
            'Latitude boolean'
        ],
        [
            ['latitude' => null, 'longitude' => 112],
            'Latitude null'
        ],
        [
            ['latitude' => -7],
            'Longitude tidak tersedia'
        ],
    ];

    foreach ($invalidCoordinates as [$payload, $label]) {
        expectStatus(
            requestApi(
                'POST', $public, $payload, $customerCookie
            ),
            422,
            $label
        );
    }

    // =====================================================
    // 3. Verifikasi koordinat PostGIS
    // =====================================================

    echo "\n--- Verifikasi koordinat PostGIS ---\n";

    $verified = requestApi(
        'POST', $public, $inside, $customerCookie
    );

    expectStatus(
        $verified, 200,
        'Verifikasi tepat di lokasi kafe'
    );

    check(
        ($verified['body']['data']['verified'] ?? null) === true
        && abs((float) (
            $verified['body']['data']['jarak_meter'] ?? -1
        )) < 0.01,
        'Jarak titik pusat adalah 0 meter'
    );

    expectStatus(
        requestApi('GET', $menu, null, $customerCookie),
        200,
        'Menu dapat diakses setelah verifikasi'
    );

    $status = requestApi(
        'GET', $public, null, $customerCookie
    );

    check(
        ($status['body']['data']['verified'] ?? null) === true,
        'Status verifikasi tersimpan di sesi'
    );

    $distanceCases = [
        [-7.943750, 200, 'Lokasi sekitar 25 meter diizinkan'],
        [-7.943530, 200, 'Lokasi sekitar 49 meter diizinkan'],
        [-7.943505, 403, 'Lokasi sekitar 51 meter ditolak'],
    ];

    foreach ($distanceCases as [$lat, $expected, $label]) {
        expectStatus(
            requestApi(
                'POST',
                $public,
                [
                    'latitude' => $lat,
                    'longitude' => 112.614585,
                ],
                $customerCookie
            ),
            $expected,
            $label
        );
    }

    $denied = requestApi(
        'POST', $public, $outside, $customerCookie
    );

    expectStatus(
        $denied, 403,
        'Lokasi di luar radius ditolak'
    );

    check(
        ($denied['body']['data']['kode'] ?? null)
            === 'diluar_radius'
        && ($denied['body']['data']['verified'] ?? null)
            === false
        && (float) (
            $denied['body']['data']['jarak_meter'] ?? 0
        ) > 50,
        'Kode error dan jarak luar radius sesuai'
    );

    expectStatus(
        requestApi('GET', $menu, null, $customerCookie),
        403,
        'Menu kembali diblokir setelah verifikasi gagal'
    );

    // =====================================================
    // 4. Autentikasi admin dan kasir
    // =====================================================

    echo "\n--- Autentikasi dan otorisasi ---\n";

    expectStatus(
        requestApi('GET', $admin),
        401,
        'Admin tanpa login ditolak'
    );

    $password = bin2hex(random_bytes(12));
    $prefix = 'geo-' . bin2hex(random_bytes(5));

    $stmt = $pdo->prepare(
        'INSERT INTO pengguna
            (nama, username, password, role)
         VALUES (?, ?, ?, ?)'
    );

    $cookies = [];

    foreach (['admin', 'kasir'] as $role) {
        $username = $prefix . '-' . $role;

        $stmt->execute([
            'Geofence Test',
            $username,
            password_hash($password, PASSWORD_DEFAULT),
            $role,
        ]);

        $login = requestApi(
            'POST',
            '/auth.php?action=login',
            [
                'username' => $username,
                'password' => $password,
            ]
        );

        expectStatus($login, 200, 'Login ' . $role);

        $cookies[$role] = $login['cookie'];

        if ($cookies[$role] === '') {
            throw new RuntimeException(
                'Cookie login tidak tersedia.'
            );
        }
    }

    $adminCookie = $cookies['admin'];
    $kasirCookie = $cookies['kasir'];

    expectStatus(
        requestApi('GET', $admin, null, $kasirCookie),
        403,
        'Role kasir ditolak'
    );

    $location = requestApi(
        'GET', $admin, null, $adminCookie
    );

    expectStatus(
        $location, 200,
        'Admin mengambil lokasi kafe'
    );

    check(
        ($location['body']['data']['locked_by_env'] ?? null)
            === false,
        'Mode development tidak terkunci'
    );

    // =====================================================
    // 5. CSRF dan validasi pengaturan lokasi
    // =====================================================

    echo "\n--- Validasi pengaturan lokasi admin ---\n";

    $csrfResponse = requestApi(
        'GET',
        '/admin/menu.php?action=csrf',
        null,
        $adminCookie
    );

    expectStatus(
        $csrfResponse, 200,
        'Mengambil token CSRF admin'
    );

    $csrf = $csrfResponse['body']['data']['csrf_token'] ?? '';

    if (!is_string($csrf) || $csrf === '') {
        throw new RuntimeException(
            'Token CSRF admin tidak tersedia.'
        );
    }

    $payload = [
        'nama_lokasi' => 'QuickBrew Test',
        'latitude' => -7.950000,
        'longitude' => 112.620000,
        'radius_meter' => 75,
    ];

    expectStatus(
        requestApi('PUT', $admin, $payload, $adminCookie),
        403,
        'PUT tanpa CSRF ditolak'
    );

    expectStatus(
        requestApi(
            'PUT', $admin, $payload, $adminCookie, 'salah'
        ),
        403,
        'CSRF salah ditolak'
    );

    expectStatus(
        requestApi(
            'PUT', $admin, $payload,
            $adminCookie, $csrf, 'text/plain'
        ),
        415,
        'Content-Type admin salah ditolak'
    );

    expectStatus(
        requestApi(
            'PUT', $admin, null,
            $adminCookie, $csrf,
            'application/json', '{invalid'
        ),
        400,
        'JSON admin rusak ditolak'
    );

    expectStatus(
        requestApi(
            'POST', $admin, $payload, $adminCookie, $csrf
        ),
        405,
        'Method POST admin ditolak'
    );

    expectStatus(
        requestApi(
            'PUT', $admin, $payload, $kasirCookie
        ),
        403,
        'Perubahan lokasi oleh kasir ditolak'
    );

    $invalidAdmin = [
        ['nama_lokasi', '', 'Nama lokasi kosong'],
        ['nama_lokasi', str_repeat('a', 121), 'Nama terlalu panjang'],
        ['nama_lokasi', "Lokasi\0", 'Nama mengandung NUL'],
        ['nama_lokasi', [], 'Nama berupa array'],
        ['latitude', 91, 'Latitude admin tidak valid'],
        ['longitude', 181, 'Longitude admin tidak valid'],
        ['radius_meter', 4, 'Radius kurang dari 5 meter'],
        ['radius_meter', 5001, 'Radius lebih dari 5000 meter'],
        ['radius_meter', '50', 'Radius berupa string'],
        ['radius_meter', null, 'Radius null'],
        ['unknown', true, 'Field tidak dikenal'],
    ];

    foreach ($invalidAdmin as [$field, $value, $label]) {
        $invalid = $payload;
        $invalid[$field] = $value;

        expectStatus(
            requestApi(
                'PUT', $admin, $invalid,
                $adminCookie, $csrf
            ),
            422,
            $label
        );
    }

    // =====================================================
    // 6. Perubahan lokasi melalui API
    // =====================================================

    echo "\n--- Perubahan lokasi kafe ---\n";

    $updated = requestApi(
        'PUT', $admin, $payload, $adminCookie, $csrf
    );

    expectStatus(
        $updated, 200,
        'Admin memperbarui lokasi kafe'
    );

    $saved = LokasiCafeModel::aktif();

    check(
        $saved['nama_lokasi'] === $payload['nama_lokasi']
        && abs($saved['latitude'] - $payload['latitude']) < 0.000001
        && abs($saved['longitude'] - $payload['longitude']) < 0.000001
        && abs($saved['radius_meter'] - 75) < 0.01,
        'Perubahan tersimpan di database PostGIS'
    );

    expectStatus(
        requestApi(
            'POST', $public, $inside, $customerCookie
        ),
        403,
        'Lokasi kafe lama ditolak setelah perubahan'
    );

    expectStatus(
        requestApi(
            'POST',
            $public,
            [
                'latitude' => $payload['latitude'],
                'longitude' => $payload['longitude'],
            ],
            $customerCookie
        ),
        200,
        'Lokasi kafe baru diizinkan'
    );

    expectStatus(
        requestApi(
            'PUT',
            $admin,
            [
                'nama_lokasi' => $originalLocation['nama_lokasi'],
                'latitude' => (float) $originalLocation['latitude'],
                'longitude' => (float) $originalLocation['longitude'],
                'radius_meter' => (float) $originalLocation['radius_meter'],
            ],
            $adminCookie,
            $csrf
        ),
        200,
        'Lokasi awal berhasil dikembalikan'
    );

    // =====================================================
    // 7. Rate limit
    // =====================================================

    echo "\n--- Rate limit verifikasi ---\n";

    $limited = false;

    for ($i = 0; $i < 31; $i++) {
        $response = requestApi(
            'POST', $public, $inside, $customerCookie
        );

        if ($response['status'] === 429) {
            $limited = true;
            break;
        }

        if ($response['status'] !== 200) {
            echo "Status aktual: {$response['status']}\n";
            echo "Respons: {$response['raw']}\n";
            break;
        }
    }

    check(
        $limited,
        'Rate limit mengembalikan HTTP 429'
    );

    // =====================================================
    // 8. Mode production
    // =====================================================

    echo "\n--- Mode production ---\n";

    stopServer();

    putenv('APP_ENV=production');
    putenv('CAFE_LOCATION_NAME=QuickBrew Production Test');
    putenv('CAFE_LAT=-7.943972');
    putenv('CAFE_LNG=112.614585');
    putenv('CAFE_RADIUS_METER=50');

    startServer();

    $production = requestApi(
        'GET', $admin, null, $adminCookie
    );

    expectStatus(
        $production, 200,
        'GET lokasi mode production'
    );

    check(
        ($production['body']['data']['locked_by_env'] ?? null)
            === true,
        'Lokasi production terkunci'
    );

    expectStatus(
        requestApi(
            'PUT', $admin, $payload, $adminCookie, $csrf
        ),
        403,
        'Perubahan lokasi production ditolak'
    );

    // =====================================================
    // 9. Geofencing dinonaktifkan
    // =====================================================

    echo "\n--- Geofencing nonaktif ---\n";

    stopServer();

    putenv('APP_ENV=development');
    putenv('GEOFENCE_ENABLED=false');

    startServer();

    expectStatus(
        requestApi('GET', $public),
        200,
        'Status geofencing nonaktif'
    );

    expectStatus(
        requestApi('GET', $menu),
        200,
        'Menu dapat diakses tanpa verifikasi ketika fitur nonaktif'
    );

    // Pengujian checkout dengan geofencing nonaktif.
    echo "\n--- Checkout geofencing nonaktif ---\n";

    testCheckout(
        ['latitude' => null, 'longitude' => null],
        201,
        'Checkout koordinat null saat geofence mati',
        false
    );

    testCheckout(
        ['latitude' => '', 'longitude' => ''],
        201,
        'Checkout koordinat kosong saat geofence mati',
        false
    );

    testCheckout(
        ['latitude' => 'invalid', 'longitude' => 999],
        201,
        'Checkout koordinat invalid saat geofence mati',
        false
    );
} catch (Throwable $e) {
    $failed++;
    echo "[ERROR] " . $e->getMessage() . "\n";

} finally {
    stopServer();

    if ($failed > 0 && is_string($logFile) && is_file($logFile)) {
        echo "\n--- Log server pengujian ---\n";
        echo substr(
            (string) file_get_contents($logFile),
            -6000
        );
    }

    if (is_string($logFile) && is_file($logFile)) {
        @unlink($logFile);
    }
}

echo "\n========================================\n";
echo "Ringkasan API Geofencing: ";
echo "{$passed} lulus, {$failed} gagal.\n";
echo "========================================\n";

exit($failed > 0 ? 1 : 0);