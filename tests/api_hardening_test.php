<?php

/**
 * Pengujian HTTP API Hardening QuickBrew.
 * Hanya menggunakan database quickbrew_test.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

putenv('DB_NAME=quickbrew_test');
putenv('APP_ENV=development');
putenv('GEOFENCE_ENABLED=false');
putenv('MIDTRANS_SERVER_KEY=DUMMY-Mid-server-UNITTEST-ONLY-000000');
putenv('MIDTRANS_CLIENT_KEY=DUMMY-Mid-client-UNITTEST-ONLY-000000');
putenv('MIDTRANS_PROD=false');
putenv('APP_SECRET=dummy-app-secret-unittest-only-0123456789');

$root = dirname(__DIR__);

require_once $root . '/config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/PenggunaModel.php';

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

$userIds = [];
$server = null;

$port = 18085;
$baseUrl = "http://127.0.0.1:{$port}/public/api";

$logFile = tempnam(sys_get_temp_dir(), 'qb-hardening-');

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
    string $cookie = ''
): array {
    global $baseUrl;

    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
        'Connection: close',
    ];

    if ($cookie !== '') {
        $headers[] = 'Cookie: ' . $cookie;
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body === null
                ? ''
                : json_encode($body),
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
            "Request HTTP gagal: {$path}"
        );
    }

    $responseHeaders = $http_response_header ?? [];

    preg_match(
        '/HTTP\/\S+\s+(\d+)/',
        $responseHeaders[0] ?? '',
        $matches
    );

    $responseCookie = '';
    $headerMap = [];

    foreach ($responseHeaders as $header) {
        if (strpos($header, ':') === false) {
            continue;
        }

        [$name, $value] = explode(':', $header, 2);

        $name = strtolower(trim($name));
        $value = trim($value);

        $headerMap[$name] = $value;

        if ($name === 'set-cookie') {
            $responseCookie = trim(
                explode(';', $value)[0]
            );
        }
    }

    return [
        'status' => (int) ($matches[1] ?? 0),
        'body' => json_decode($output, true),
        'headers' => $headerMap,
        'cookie' => $responseCookie,
    ];
}

echo "=== Pengujian API Hardening ===\n";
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
    // 2. Security headers dan cache control
    // =====================================================

    echo "--- Security Headers & Cache Control ---\n";

    $endpoints = [
        '/auth.php?action=me',
        '/admin/kustomisasi.php',
        '/admin/lokasi.php',
        '/admin/menu.php',
        '/admin/laporan.php',
        '/admin/pengguna.php',
        '/kasir/bahan.php',
        '/kasir/opname.php',
        '/kasir/pemesanan.php',
        '/kasir/resep.php',
        '/pelanggan/lokasi.php',
        '/pelanggan/menu.php',
        '/pelanggan/pemesanan.php?action=show',
        '/pelanggan/status.php',
    ];

    foreach ($endpoints as $endpoint) {
        $response = requestApi('GET', $endpoint);

        $headers = $response['headers'];

        $securityValid =
            $response['status'] >= 200
            && $response['status'] < 500
            && ($headers['x-frame-options'] ?? '')
                === 'SAMEORIGIN'
            && ($headers['x-content-type-options'] ?? '')
                === 'nosniff'
            && ($headers['referrer-policy'] ?? '')
                === 'strict-origin-when-cross-origin'
            && ($headers['permissions-policy'] ?? '')
                === 'camera=(), microphone=(), geolocation=()';

        check(
            $securityValid,
            "Security headers: {$endpoint}"
        );

        check(
            stripos(
                $headers['cache-control'] ?? '',
                'no-store'
            ) !== false,
            "Cache-Control no-store: {$endpoint}"
        );
    }

    // =====================================================
    // 3. Membuat akun pengujian
    // =====================================================

    echo "\n--- Sinkronisasi Session Owner ---\n";

    $prefix = 'hardening_' . bin2hex(random_bytes(5));

    $adminUsername = $prefix . '_admin';
    $kasirUsername = $prefix . '_kasir';

    $password = bin2hex(random_bytes(12));

    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    $adminId = PenggunaModel::tambah(
        'Admin Pengujian',
        $adminUsername,
        $passwordHash,
        'admin'
    );

    $userIds[] = $adminId;

    $kasirId = PenggunaModel::tambah(
        'Kasir Pengujian',
        $kasirUsername,
        $passwordHash,
        'kasir'
    );

    $userIds[] = $kasirId;

    // Login sebagai admin.
    $login = requestApi(
        'POST',
        '/auth.php?action=login',
        [
            'username' => $adminUsername,
            'password' => $password,
        ]
    );

    if (
        $login['status'] !== 200
        || $login['cookie'] === ''
    ) {
        throw new RuntimeException(
            'Login admin pengujian gagal.'
        );
    }

    $cookie = $login['cookie'];

    $updatePath =
        '/admin/pengguna.php?action=update&id=';

    // =====================================================
    // 4. Update nama admin sendiri
    // =====================================================

    $namaBaru = 'Owner Pengujian Baru';

    $updateNama = requestApi(
        'PUT',
        $updatePath . $adminId,
        ['nama' => $namaBaru],
        $cookie
    );

    $session = requestApi(
        'GET',
        '/auth.php?action=me',
        null,
        $cookie
    );

    check(
        $updateNama['status'] === 200
        && $session['status'] === 200
        && ($session['body']['data']['nama'] ?? '')
            === $namaBaru,
        'Update nama sendiri menyinkronkan session'
    );

    // =====================================================
    // 5. Update username admin sendiri
    // =====================================================

    $usernameBaru = $prefix . '_baru';

    $updateUsername = requestApi(
        'PUT',
        $updatePath . $adminId,
        ['username' => $usernameBaru],
        $cookie
    );

    $session = requestApi(
        'GET',
        '/auth.php?action=me',
        null,
        $cookie
    );

    check(
        $updateUsername['status'] === 200
        && $session['status'] === 200
        && ($session['body']['data']['username'] ?? '')
            === $usernameBaru,
        'Update username sendiri menyinkronkan session'
    );

    // =====================================================
    // 6. Update akun kasir
    // =====================================================

    $updateKasir = requestApi(
        'PUT',
        $updatePath . $kasirId,
        ['nama' => 'Kasir Pengujian Baru'],
        $cookie
    );

    $session = requestApi(
        'GET',
        '/auth.php?action=me',
        null,
        $cookie
    );

    check(
        $updateKasir['status'] === 200
        && $session['status'] === 200
        && ($session['body']['data']['nama'] ?? '')
            === $namaBaru
        && ($session['body']['data']['username'] ?? '')
            === $usernameBaru,
        'Update akun kasir tidak mengubah session admin'
    );

    // =====================================================
    // 7. Update gagal karena username duplikat
    // =====================================================

    $updateGagal = requestApi(
        'PUT',
        $updatePath . $adminId,
        [
            'nama' => 'Nama Tidak Boleh Berubah',
            'username' => $kasirUsername,
        ],
        $cookie
    );

    $session = requestApi(
        'GET',
        '/auth.php?action=me',
        null,
        $cookie
    );

    check(
        $updateGagal['status'] === 409
        && $session['status'] === 200
        && ($session['body']['data']['nama'] ?? '')
            === $namaBaru
        && ($session['body']['data']['username'] ?? '')
            === $usernameBaru,
        'Update gagal tidak mengubah session admin'
    );

} catch (Throwable $e) {
    $failed++;

    echo "\n[ERROR] " . $e->getMessage() . "\n";

} finally {
    // Menghapus akun pengujian.
    foreach (array_reverse($userIds) as $id) {
        try {
            PenggunaModel::hapus($id);
        } catch (Throwable $e) {
            $failed++;
            echo "[ERROR CLEANUP] "
                . $e->getMessage() . "\n";
        }
    }

    // Menghentikan server pengujian.
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }

    // Tampilkan log apabila pengujian gagal.
    if ($logFile !== false && is_file($logFile)) {
        if ($failed > 0) {
            echo "\n--- Server Log ---\n";
            echo file_get_contents($logFile);
        }

        @unlink($logFile);
    }
}

echo "\n========================================\n";
echo "API Hardening Test\n";
echo "Passed : {$passed}\n";
echo "Failed : {$failed}\n";
echo "Total  : " . ($passed + $failed) . "\n";
echo "========================================\n";

exit($failed > 0 ? 1 : 0);