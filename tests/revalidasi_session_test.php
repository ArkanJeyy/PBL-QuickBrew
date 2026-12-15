<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

ob_start();

ini_set('session.save_path', sys_get_temp_dir());

putenv('DB_NAME=quickbrew_test');
putenv('APP_ENV=development');
putenv('MIDTRANS_SERVER_KEY=DUMMY-SERVER-TEST');
putenv('MIDTRANS_CLIENT_KEY=DUMMY-CLIENT-TEST');
putenv('APP_SECRET=dummy-secret-revalidasi-session-test');

$root = dirname(__DIR__);

require_once $root . '/config/config.php';
require_once $root . '/app/Helpers/helpers.php';
require_once $root . '/app/Models/PenggunaModel.php';

$pdo = db();

$activeDb = (string) $pdo
    ->query('SELECT current_database()')
    ->fetchColumn();

if ($activeDb !== 'quickbrew_test') {
    fwrite(STDERR, "Database testing tidak valid.\n");
    exit(1);
}

$passed = 0;
$failed = 0;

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

echo "=== Pengujian Revalidasi Session Staf ===\n";
echo "Database: {$activeDb}\n\n";

try {
    $pdo->beginTransaction();

    $username = 'session_test_' . bin2hex(random_bytes(5));

    $id = PenggunaModel::tambah(
        'Admin Testing',
        $username,
        password_hash('Testing123!', PASSWORD_DEFAULT),
        'admin'
    );

    // 1. Session tanpa login.
    $_SESSION = [];

    check(
        revalidasi_session_staf() === null,
        'Session tanpa login ditolak'
    );

    // 2. Session akun valid.
    $_SESSION['staf'] = [
        'id' => $id,
        'nama' => 'Admin Testing',
        'username' => $username,
        'role' => 'admin',
    ];

    $staf = revalidasi_session_staf();

    check(
        $staf !== null && $staf['id'] === $id,
        'Session akun valid diterima'
    );

    check(
        wajib_admin_api(false) !== null,
        'Admin dapat mengakses API admin'
    );

    // 3. Nama dan username diubah dari database.
    $usernameBaru = $username . '_baru';

    $berhasil = PenggunaModel::ubah(
        $id,
        'Admin Baru',
        $usernameBaru,
        'admin'
    );

    check(
        $berhasil,
        'Perubahan data pengguna berhasil'
    );

    $staf = revalidasi_session_staf();

    check(
        ($staf['nama'] ?? null) === 'Admin Baru',
        'Nama session mengikuti database'
    );

    check(
        ($staf['username'] ?? null) === $usernameBaru,
        'Username session mengikuti database'
    );

    // 4. Role admin diubah menjadi kasir.
    PenggunaModel::ubah(
        $id,
        'Admin Baru',
        $usernameBaru,
        'kasir'
    );

    http_response_code(200);

    ob_start();
    $auth = wajib_admin_api(false);
    ob_end_clean();

    check(
        $auth === null && http_response_code() === 403,
        'Admin yang berubah menjadi kasir kehilangan akses API admin'
    );

    check(
        ($_SESSION['staf']['role'] ?? null) === 'kasir',
        'Role session mengikuti database'
    );

    $auth = wajib_role_api(['kasir', 'admin'], false);

    check(
        $auth !== null && $auth['role'] === 'kasir',
        'Akun tetap dapat mengakses API kasir'
    );

    // 5. Manipulasi role session tidak memberikan akses.
    $_SESSION['staf']['role'] = 'admin';

    http_response_code(200);

    ob_start();
    $auth = wajib_admin_api(false);
    ob_end_clean();

    check(
        $auth === null && http_response_code() === 403,
        'Manipulasi role session tidak memberikan akses admin'
    );

    // 6. Guard halaman owner mengikuti role database.
    http_response_code(200);

    ob_start();
    $authWeb = wajib_staf(['admin']);
    ob_end_clean();

    check(
        $authWeb === [] && http_response_code() === 403,
        'Kasir tidak dapat mengakses halaman owner'
    );

    // 7. Akun dihapus ketika session masih aktif.
    $berhasil = PenggunaModel::hapus($id);

    check(
        $berhasil,
        'Penghapusan akun testing berhasil'
    );

    http_response_code(200);

    ob_start();
    $auth = wajib_role_api(['kasir', 'admin'], false);
    ob_end_clean();

    check(
        $auth === null && http_response_code() === 401,
        'Akun yang dihapus kehilangan akses API'
    );

    check(
        !isset($_SESSION['staf']),
        'Session staf yang dihapus dibersihkan'
    );

    // 8. Session dengan ID akun yang sudah dihapus.
    $_SESSION['staf'] = [
        'id' => $id,
        'nama' => 'Akun Dihapus',
        'username' => $usernameBaru,
        'role' => 'admin',
    ];

    $redirectTo = null;

    $authWeb = wajib_staf(
        ['admin'],
        static function (string $url) use (&$redirectTo): void {
            $redirectTo = $url;
        }
    );

    check(
        $authWeb === []
        && $redirectTo !== null
        && str_contains($redirectTo, 'login'),
        'Akun yang dihapus diarahkan ke halaman login'
    );

    check(
        !isset($_SESSION['staf']),
        'Guard halaman membersihkan session akun yang dihapus'
    );

} catch (Throwable $e) {
    $failed++;

    echo "[ERROR] " . $e->getMessage() . "\n";

} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION = [];
}

echo "\n========================================\n";
echo "Revalidasi Session Test\n";
echo "Passed : {$passed}\n";
echo "Failed : {$failed}\n";
echo "Total  : " . ($passed + $failed) . "\n";
echo "========================================\n";

exit($failed > 0 ? 1 : 0);