<?php

/**
 * Pengujian HTTP API Upload Foto Menu.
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

$prefix = 'UploadUji-' . bin2hex(random_bytes(5));

$userIds = [];
$menuIds = [];
$uploadedFiles = [];
$server = null;

$port = 18082;
$baseUrl = "http://127.0.0.1:{$port}/public/api";
$endpoint = '/admin/menu.php';
$uploadPath = $endpoint . '?action=upload';

$imageDirectory = APP_ROOT . '/public/assets/images/menu/';

$logFile = tempnam(sys_get_temp_dir(), 'qb-upload-');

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
    string $body = '',
    string $cookie = '',
    ?string $csrf = null,
    string $contentType = 'application/json'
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
            'content' => $body,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 15,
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
    check(
        $response['status'] === $expected
        && ($response['body']['success'] ?? null)
            === ($expected >= 200 && $expected < 300),
        $label . " (HTTP {$expected})"
    );
}

/** Membuat request multipart/form-data. */
function uploadImage(
    string $content,
    string $filename,
    string $mime,
    string $cookie = '',
    ?string $csrf = null,
    string $field = 'image'
): array {
    global $uploadPath, $uploadedFiles;

    $boundary = 'QuickBrew-' . bin2hex(random_bytes(16));

    $body = "--{$boundary}\r\n"
        . "Content-Disposition: form-data; "
        . "name=\"{$field}\"; filename=\"{$filename}\"\r\n"
        . "Content-Type: {$mime}\r\n\r\n"
        . $content . "\r\n"
        . "--{$boundary}--\r\n";

    $response = requestApi(
        'POST',
        $uploadPath,
        $body,
        $cookie,
        $csrf,
        'multipart/form-data; boundary=' . $boundary
    );

    // Catat file hasil upload untuk dibersihkan setelah tes.
    $savedFilename = $response['body']['data']['filename'] ?? null;

    if (
        is_string($savedFilename)
        && preg_match(
            '/^menu-[a-f0-9]{32}\.(jpg|png|webp)$/D',
            $savedFilename
        ) === 1
    ) {
        $uploadedFiles[] = $savedFilename;
    }

    return $response;
}

echo "=== Pengujian API Upload Foto Menu ===\n";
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
            '-d',
            'file_uploads=1',
            '-d',
            'upload_max_filesize=5M',
            '-d',
            'post_max_size=8M',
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
    // 2. Membuat akun pengujian
    // =====================================================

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

    // Gambar PNG 1x1 pixel untuk pengujian.
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jP1sAAAAASUVORK5CYII=',
        true
    );

    if ($png === false) {
        throw new RuntimeException(
            'Gagal membuat gambar pengujian.'
        );
    }

    // =====================================================
    // 3. Autentikasi dan otorisasi
    // =====================================================

    expectStatus(
        uploadImage($png, 'uji.png', 'image/png'),
        401,
        'Upload tanpa login ditolak'
    );

    $adminLogin = requestApi(
        'POST',
        '/auth.php?action=login',
        json_encode([
            'username' => $usernames['admin'],
            'password' => $password,
        ])
    );

    expectStatus($adminLogin, 200, 'Login admin');

    $adminCookie = $adminLogin['cookie'];

    $kasirLogin = requestApi(
        'POST',
        '/auth.php?action=login',
        json_encode([
            'username' => $usernames['kasir'],
            'password' => $password,
        ])
    );

    expectStatus($kasirLogin, 200, 'Login kasir');

    $kasirCookie = $kasirLogin['cookie'];

    if ($adminCookie === '' || $kasirCookie === '') {
        throw new RuntimeException(
            'Cookie login tidak tersedia.'
        );
    }

    expectStatus(
        uploadImage(
            $png,
            'uji.png',
            'image/png',
            $kasirCookie
        ),
        403,
        'Upload oleh kasir ditolak'
    );

    $csrfResponse = requestApi(
        'GET',
        $endpoint . '?action=csrf',
        '',
        $adminCookie
    );

    expectStatus(
        $csrfResponse,
        200,
        'Mengambil token CSRF'
    );

    $csrf = $csrfResponse['body']['data']['csrf_token'] ?? '';

    if (
        !is_string($csrf)
        || preg_match('/^[a-f0-9]{64}$/D', $csrf) !== 1
    ) {
        throw new RuntimeException(
            'Token CSRF tidak valid.'
        );
    }

    // =====================================================
    // 4. Validasi keamanan request
    // =====================================================

    expectStatus(
        uploadImage(
            $png,
            'uji.png',
            'image/png',
            $adminCookie
        ),
        403,
        'Upload tanpa CSRF ditolak'
    );

    expectStatus(
        uploadImage(
            $png,
            'uji.png',
            'image/png',
            $adminCookie,
            'token-salah'
        ),
        403,
        'Token CSRF salah ditolak'
    );

    expectStatus(
        requestApi(
            'GET',
            $uploadPath,
            '',
            $adminCookie,
            $csrf
        ),
        405,
        'Method GET ditolak'
    );

    expectStatus(
        requestApi(
            'POST',
            $uploadPath,
            '{}',
            $adminCookie,
            $csrf
        ),
        415,
        'Content-Type JSON ditolak'
    );

    expectStatus(
        uploadImage(
            $png,
            'uji.png',
            'image/png',
            $adminCookie,
            $csrf,
            'file'
        ),
        400,
        'Field selain image ditolak'
    );

    // =====================================================
    // 5. Validasi file
    // =====================================================

    expectStatus(
        uploadImage(
            '',
            'kosong.png',
            'image/png',
            $adminCookie,
            $csrf
        ),
        400,
        'File kosong ditolak'
    );

    expectStatus(
        uploadImage(
            'Ini bukan gambar.',
            'palsu.png',
            'image/png',
            $adminCookie,
            $csrf
        ),
        415,
        'Gambar palsu ditolak'
    );

    expectStatus(
        uploadImage(
            '<?php echo "uji";',
            'uji.php',
            'application/x-httpd-php',
            $adminCookie,
            $csrf
        ),
        415,
        'File PHP ditolak'
    );

    expectStatus(
        uploadImage(
            '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
            'uji.svg',
            'image/svg+xml',
            $adminCookie,
            $csrf
        ),
        415,
        'File SVG ditolak'
    );

    expectStatus(
        uploadImage(
            str_repeat('a', 2 * 1024 * 1024 + 1),
            'besar.png',
            'image/png',
            $adminCookie,
            $csrf
        ),
        413,
        'File melebihi 2 MB ditolak'
    );

    // =====================================================
    // 6. Upload gambar valid
    // =====================================================

    $result = uploadImage(
        $png,
        'foto-menu.png',
        'image/png',
        $adminCookie,
        $csrf
    );

    expectStatus(
        $result,
        201,
        'Upload PNG berhasil'
    );

    $data = $result['body']['data'] ?? [];
    $filename = $data['filename'] ?? '';

    check(
        is_string($filename)
        && preg_match(
            '/^menu-[a-f0-9]{32}\.png$/D',
            $filename
        ) === 1,
        'Nama file dibuat oleh server'
    );

    if (
        !is_string($filename)
        || preg_match(
            '/^menu-[a-f0-9]{32}\.png$/D',
            $filename
        ) !== 1
    ) {
        throw new RuntimeException(
            'Nama file hasil upload tidak valid.'
        );
    }

    check(
        ($data['mime'] ?? null) === 'image/png',
        'MIME gambar benar'
    );

    check(
        ($data['size'] ?? null) === strlen($png),
        'Ukuran gambar benar'
    );

    check(
        ($data['image'] ?? null)
            === 'images/menu/' . $filename,
        'Path gambar benar'
    );

    check(
        is_file($imageDirectory . $filename),
        'File tersimpan di folder menu'
    );

    check(
        @file_get_contents($imageDirectory . $filename) === $png,
        'Isi file tersimpan sesuai gambar asli'
    );

    // =====================================================
    // 7. Nama unik dan MIME berdasarkan isi file
    // =====================================================

    $second = uploadImage(
        $png,
        'foto-menu.png',
        'image/png',
        $adminCookie,
        $csrf
    );

    expectStatus(
        $second,
        201,
        'Upload nama asli yang sama berhasil'
    );

    $secondFilename = $second['body']['data']['filename'] ?? '';

    check(
        $secondFilename !== ''
        && $secondFilename !== $filename,
        'Nama file hasil upload berbeda'
    );

    $renamed = uploadImage(
        $png,
        'foto.php',
        'application/octet-stream',
        $adminCookie,
        $csrf
    );

    expectStatus(
        $renamed,
        201,
        'PNG dengan nama ekstensi berbeda dikenali'
    );

    $renamedFilename = $renamed['body']['data']['filename'] ?? '';

    check(
        is_string($renamedFilename)
        && str_ends_with($renamedFilename, '.png'),
        'Ekstensi hasil upload mengikuti MIME asli'
    );

    // =====================================================
    // 8. Integrasi dengan CRUD menu
    // =====================================================

    $category = $pdo->query(
        'SELECT nama_kategori
         FROM kategori
         ORDER BY id LIMIT 1'
    )->fetchColumn();

    if (!$category) {
        throw new RuntimeException(
            'Kategori pengujian tidak tersedia.'
        );
    }

    $created = requestApi(
        'POST',
        $endpoint . '?action=store',
        json_encode([
            'name' => $prefix . '-Menu',
            'price' => 20000,
            'category' => slugify((string) $category),
            'description' => 'Menu pengujian upload foto',
            'image' => $filename,
            'stock' => 10,
            'active' => true,
        ]),
        $adminCookie,
        $csrf
    );

    expectStatus(
        $created,
        201,
        'Tambah menu menggunakan foto hasil upload'
    );

    $menuId = (int) ($created['body']['data']['id'] ?? 0);

    if ($menuId <= 0) {
        throw new RuntimeException(
            'ID menu pengujian tidak tersedia.'
        );
    }

    $menuIds[] = $menuId;

    $detail = requestApi(
        'GET',
        $endpoint . '?action=show&id=' . $menuId,
        '',
        $adminCookie
    );

    expectStatus(
        $detail,
        200,
        'Mengambil detail menu dengan foto baru'
    );

    check(
        ($detail['body']['data']['image'] ?? null)
            === 'images/menu/' . $filename,
        'Foto hasil upload tampil pada detail menu'
    );

    $updated = requestApi(
        'PATCH',
        $endpoint . '?action=update&id=' . $menuId,
        json_encode([
            'image' => $secondFilename,
        ]),
        $adminCookie,
        $csrf
    );

    expectStatus(
        $updated,
        200,
        'Update foto menu berhasil'
    );

    $detailUpdated = requestApi(
        'GET',
        $endpoint . '?action=show&id=' . $menuId,
        '',
        $adminCookie
    );

    check(
        ($detailUpdated['body']['data']['image'] ?? null)
            === 'images/menu/' . $secondFilename,
        'Detail menu menampilkan foto terbaru'
    );

} catch (Throwable $e) {
    $failed++;

    echo "[FAIL] " . $e->getMessage() . "\n";

} finally {
    // =====================================================
    // 9. Membersihkan data dan file pengujian
    // =====================================================

    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }

    try {
        $stmt = $pdo->prepare(
            'DELETE FROM menu WHERE id = ?'
        );

        foreach ($menuIds as $id) {
            $stmt->execute([$id]);
        }

        $stmt = $pdo->prepare(
            'DELETE FROM pengguna WHERE id = ?'
        );

        foreach ($userIds as $id) {
            $stmt->execute([$id]);
        }

    } catch (Throwable $e) {
        $failed++;

        echo "[FAIL] Cleanup database: "
            . $e->getMessage() . "\n";
    }

    foreach (array_unique($uploadedFiles) as $file) {
        $path = $imageDirectory . $file;

        if (is_file($path) && !unlink($path)) {
            $failed++;

            echo "[FAIL] Gagal menghapus file uji: "
                . $file . "\n";
        }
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
echo "HASIL PENGUJIAN UPLOAD FOTO MENU\n";
echo "========================================\n";
echo "PASS  : {$passed}\n";
echo "FAIL  : {$failed}\n";
echo "TOTAL : " . ($passed + $failed) . "\n";
echo "========================================\n";

exit($failed > 0 ? 1 : 0);