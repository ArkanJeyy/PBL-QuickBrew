<?php

/**
 * Pengujian HTTP Healthcheck API QuickBrew.
 * Tidak mengubah data maupun menghentikan PostgreSQL.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

putenv('DB_NAME=quickbrew_test');
putenv('APP_ENV=production');
putenv('DB_PERSISTENT=false');
putenv('MIDTRANS_SERVER_KEY=DUMMY-Mid-server-UNITTEST-ONLY-000000');
putenv('MIDTRANS_CLIENT_KEY=DUMMY-Mid-client-UNITTEST-ONLY-000000');
putenv('MIDTRANS_PROD=false');
putenv('APP_SECRET=dummy-app-secret-unittest-only-0123456789');

$root = dirname(__DIR__);

require_once $root . '/config/config.php';

$activeDb = (string) db()->query(
    'SELECT current_database()'
)->fetchColumn();

if ($activeDb !== 'quickbrew_test') {
    fwrite(STDERR, "KEAMANAN: Database bukan quickbrew_test.\n");
    exit(1);
}

$passed = 0;
$failed = 0;

$port = 18086;
$server = null;

$logFile = tempnam(
    sys_get_temp_dir(),
    'qb-healthcheck-'
);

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

function startServer(): void
{
    global $server, $root, $port, $logFile;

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
            'Gagal menjalankan server.'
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

function requestHealth(string $method = 'GET'): array
{
    global $port;

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => "Accept: application/json\r\n"
                . "Connection: close\r\n",
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 10,
        ],
    ]);

    $output = @file_get_contents(
        "http://127.0.0.1:{$port}/public/api/health.php",
        false,
        $context
    );

    if ($output === false) {
        throw new RuntimeException(
            'Request healthcheck gagal.'
        );
    }

    $responseHeaders = $http_response_header ?? [];

    preg_match(
        '/HTTP\/\S+\s+(\d+)/',
        $responseHeaders[0] ?? '',
        $matches
    );

    $headers = [];

    foreach ($responseHeaders as $header) {
        if (strpos($header, ':') === false) {
            continue;
        }

        [$name, $value] = explode(':', $header, 2);

        $headers[strtolower(trim($name))] = trim($value);
    }

    return [
        'status' => (int) ($matches[1] ?? 0),
        'body' => json_decode($output, true),
        'headers' => $headers,
        'raw' => $output,
    ];
}

echo "=== Healthcheck API Test ===\n";
echo "Database: {$activeDb}\n\n";

$originalDbName = getenv('DB_NAME');

try {
    // =====================================================
    // 1. Database tersedia
    // =====================================================

    echo "--- Database Tersedia ---\n";

    startServer();

    $healthy = requestHealth();

    check(
        $healthy['status'] === 200,
        'GET healthcheck menghasilkan HTTP 200'
    );

    check(
        ($healthy['body']['success'] ?? null) === true,
        'Respons success bernilai true'
    );

    check(
        ($healthy['body']['data']['status'] ?? '')
            === 'healthy',
        'Status service healthy'
    );

    check(
        ($healthy['body']['data']['database'] ?? '')
            === 'connected',
        'Status database connected'
    );

    check(
        stripos(
            $healthy['headers']['content-type'] ?? '',
            'application/json'
        ) !== false,
        'Content-Type application/json'
    );

    check(
        stripos(
            $healthy['headers']['cache-control'] ?? '',
            'no-store'
        ) !== false,
        'Cache-Control no-store'
    );

    check(
        ($healthy['headers']['x-frame-options'] ?? '')
            === 'SAMEORIGIN'
        && ($healthy['headers']['x-content-type-options'] ?? '')
            === 'nosniff'
        && ($healthy['headers']['referrer-policy'] ?? '')
            === 'strict-origin-when-cross-origin'
        && ($healthy['headers']['permissions-policy'] ?? '')
            === 'camera=(), microphone=(), geolocation=()',
        'Security headers tersedia'
    );

    // =====================================================
    // 2. HTTP method tidak didukung
    // =====================================================

    echo "\n--- Validasi HTTP Method ---\n";

    foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
        $response = requestHealth($method);

        check(
            $response['status'] === 405
            && ($response['body']['success'] ?? null)
                === false,
            "{$method} ditolak dengan HTTP 405"
        );

        check(
            ($response['headers']['allow'] ?? '')
                === 'GET',
            "{$method} mengembalikan Allow: GET"
        );
    }

    stopServer();

    // =====================================================
    // 3. Simulasi database tidak tersedia
    // =====================================================

    echo "\n--- Database Tidak Tersedia ---\n";

    // Database acak yang tidak dibuat di PostgreSQL.
    putenv(
        'DB_NAME=quickbrew_missing_'
        . bin2hex(random_bytes(8))
    );

    $port = 18087;

    startServer();

    $unhealthy = requestHealth();

    check(
        $unhealthy['status'] === 503,
        'Database tidak tersedia menghasilkan HTTP 503'
    );

    check(
        ($unhealthy['body']['success'] ?? null)
            === false,
        'Respons success bernilai false'
    );

    check(
        ($unhealthy['body']['data']['status'] ?? '')
            === 'unhealthy',
        'Status service unhealthy'
    );

    check(
        ($unhealthy['body']['data']['database'] ?? '')
            === 'unavailable',
        'Status database unavailable'
    );

    check(
        ($unhealthy['body']['message'] ?? '')
            === 'Service tidak tersedia.'
        && stripos($unhealthy['raw'], 'SQLSTATE') === false
        && stripos($unhealthy['raw'], 'PDOException') === false
        && stripos($unhealthy['raw'], 'quickbrew_missing_') === false,
        'Respons tidak membocorkan detail error database'
    );

    check(
        stripos(
            $unhealthy['headers']['cache-control'] ?? '',
            'no-store'
        ) !== false,
        'Respons HTTP 503 tidak disimpan dalam cache'
    );

} catch (Throwable $e) {
    $failed++;

    echo "\n[ERROR] " . $e->getMessage() . "\n";

} finally {
    stopServer();

    if ($originalDbName !== false) {
        putenv('DB_NAME=' . $originalDbName);
    } else {
        putenv('DB_NAME');
    }

    if ($logFile !== false && is_file($logFile)) {
        if ($failed > 0) {
            echo "\n--- Server Log ---\n";
            echo file_get_contents($logFile);
        }

        @unlink($logFile);
    }
}

echo "\n========================================\n";
echo "Healthcheck API Test\n";
echo "Passed : {$passed}\n";
echo "Failed : {$failed}\n";
echo "Total  : " . ($passed + $failed) . "\n";
echo "========================================\n";

exit($failed > 0 ? 1 : 0);