<?php
/**
 * Controller autentikasi staf (kasir & admin).
 * Menyediakan:
 *   - Halaman/aksi web: login() (GET/POST) dan logout() (POST ber-CSRF) via public/index.php
 *   - Endpoint API JSON: apiLogin() (POST), apiLogout() (POST), dan me() (GET) via public/api/auth.php
 */
final class AuthController
{
    /** Batas gagal login per (username + IP): 5 percobaan / 15 menit. */
    public const BATAS_GAGAL_USER_IP = 5;

    /** Batas gagal login per IP: 20 percobaan / 15 menit. */
    public const BATAS_GAGAL_IP = 20;

    /** Jendela waktu pembatasan laju login (15 menit = 900 detik). */
    public const JENDELA_DETIK = 900;

    /** Hash bcrypt dummy untuk menjaga waktu verifikasi konstan saat username tidak ditemukan. */
    private const DUMMY_BCRYPT_HASH = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    /** @var callable|null */
    private $redirector;

    public function __construct(?callable $redirector = null)
    {
        $this->redirector = $redirector;
    }

    /**
     * Tentukan URL beranda bawaan berdasarkan role pengguna ('admin' = Owner).
     */
    private function defaultUrlByRole(string $role): string
    {
        return match ($role) {
            'admin' => url('owner'),
            'kasir' => url('kasir'),
            default => url('home'),
        };
    }

    /**
     * Tampilkan form login staf (GET) atau proses kredensial login (POST).
     */
    public function login(): void
    {
        $method   = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $rawBack  = (string) ($method === 'POST' ? ($_POST['redirect'] ?? $_GET['redirect'] ?? '') : ($_GET['redirect'] ?? ''));
        $amanBack = tujuan_balik_aman($rawBack);

        // Jika staf sudah login pada GET, langsung arahkan ke tujuan balik aman atau beranda
        if ($method !== 'POST' && !empty($_SESSION['staf']['id'])) {
            $defaultUrl = $this->defaultUrlByRole((string) ($_SESSION['staf']['role'] ?? ''));
            $this->arahkan($amanBack ?? $defaultUrl);
            return;
        }

        if ($method !== 'POST') {
            $this->renderForm(null, '', $amanBack ?? '');
            return;
        }

        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!csrf_check($_POST['csrf_token'] ?? null)) {
            http_response_code(400);
            $this->renderForm('Sesi formulir telah berakhir, silakan muat ulang halaman dan coba lagi.', $username, $amanBack ?? '');
            return;
        }

        // Normalisasi username (trim, huruf kecil, maks 50 karakter) + IP klien -> SHA-256
        $normUser    = strtolower(text_cut($username, 50));
        $ip          = ip_klien();
        $kunciUserIp = 'login_u:' . hash('sha256', $normUser . '|' . $ip);
        $kunciIp     = 'login_ip:' . hash('sha256', $ip);

        // Cek kuota SEBELUM verifikasi password
        if (
            laju_terlampaui($kunciUserIp, self::BATAS_GAGAL_USER_IP, self::JENDELA_DETIK)
            || laju_terlampaui($kunciIp, self::BATAS_GAGAL_IP, self::JENDELA_DETIK)
        ) {
            http_response_code(429);
            $this->renderForm(
                'Terlalu banyak percobaan login yang gagal. Silakan coba lagi dalam 15 menit.',
                $username,
                $amanBack ?? ''
            );
            return;
        }

        $pengguna = $username !== '' ? PenggunaModel::cariUsername($username) : null;

        // Anti enumerasi & timing: selalu jalankan password_verify meskipun username tidak ditemukan
        $hashTarget = $pengguna !== null ? (string) $pengguna['password'] : self::DUMMY_BCRYPT_HASH;
        $cocok      = $password !== '' && password_verify($password, $hashTarget) && $pengguna !== null;

        if (!$cocok) {
            catat_laju($kunciUserIp);
            catat_laju($kunciIp);
            http_response_code(401);
            $this->renderForm('Username atau password salah.', $username, $amanBack ?? '');
            return;
        }

        // Blokir password literal default "password" pada lingkungan production
        $appEnv = (string) env('APP_ENV', defined('APP_ENV') ? APP_ENV : 'production');
        if ($appEnv === 'production' && $password === 'password') {
            http_response_code(403);
            $this->renderForm(
                'Password default harus diganti (lihat docs/DEPLOY_CHECKLIST.md / jalankan bin/ganti_password.php).',
                $username,
                $amanBack ?? ''
            );
            return;
        }

        // Perbarui hash otomatis bila algoritma/cost default PHP meningkat
        if (password_needs_rehash((string) $pengguna['password'], PASSWORD_DEFAULT)) {
            $hashBaru = password_hash($password, PASSWORD_DEFAULT);
            PenggunaModel::perbaruiPassword((int) $pengguna['id'], $hashBaru);
        }

        // Login sukses: reset kuota hanya untuk kunci (username+IP); kunci per-IP tidak direset
        reset_laju($kunciUserIp);

        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_regenerate_id(true);
        }

        $_SESSION['staf'] = [
            'id'       => (int) $pengguna['id'],
            'nama'     => (string) $pengguna['nama'],
            'username' => (string) $pengguna['username'],
            'role'     => (string) $pengguna['role'],
        ];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        $defaultUrl = $this->defaultUrlByRole((string) ($pengguna['role'] ?? ''));
        $this->arahkan($amanBack ?? $defaultUrl);
    }

    /**
     * Proses logout staf (wajib POST + token CSRF valid).
     * Menghancurkan sesi dan menghapus cookie sesi.
     */
    public function logout(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            return;
        }

        if (!csrf_check($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            return;
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?? '/',
                    'domain'   => $params['domain'] ?? '',
                    'secure'   => (bool) ($params['secure'] ?? false),
                    'httponly' => (bool) ($params['httponly'] ?? true),
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_destroy();
        }

        $this->arahkan(url('login'));
    }

    /**
     * POST /api/auth.php?action=login
     * Login staf (kasir / admin) via endpoint API JSON.
     */
    public function apiLogin(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            echo json_encode([
                'success' => false,
                'message' => 'Method tidak diizinkan. Gunakan POST.',
                'data'    => null,
            ]);
            return;
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($contentType, 'application/json')) {
            $input = json_decode((string) file_get_contents('php://input'), true) ?? [];
        } else {
            $input = $_POST;
        }

        $username = trim((string) ($input['username'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        if ($username === '' || $password === '') {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Username dan password wajib diisi.',
                'data'    => null,
            ]);
            return;
        }

        try {
            // Normalisasi username (trim, huruf kecil, maks 50 karakter) + IP klien -> SHA-256
            $normUser    = strtolower(text_cut($username, 50));
            $ip          = ip_klien();
            $kunciUserIp = 'login_u:' . hash('sha256', $normUser . '|' . $ip);
            $kunciIp     = 'login_ip:' . hash('sha256', $ip);

            // Cek kuota pembatasan laju SEBELUM verifikasi password
            if (
                laju_terlampaui($kunciUserIp, self::BATAS_GAGAL_USER_IP, self::JENDELA_DETIK)
                || laju_terlampaui($kunciIp, self::BATAS_GAGAL_IP, self::JENDELA_DETIK)
            ) {
                http_response_code(429);
                echo json_encode([
                    'success' => false,
                    'message' => 'Terlalu banyak percobaan login yang gagal. Silakan coba lagi dalam 15 menit.',
                    'data'    => null,
                ]);
                return;
            }

            // Menggunakan method bawaan PenggunaModel.php + anti-enumerasi/timing
            $pengguna   = PenggunaModel::cariUsername($username);
            $hashTarget = $pengguna !== null ? (string) $pengguna['password'] : self::DUMMY_BCRYPT_HASH;
            $cocok      = password_verify($password, $hashTarget) && $pengguna !== null;

            if (!$cocok) {
                catat_laju($kunciUserIp);
                catat_laju($kunciIp);
                http_response_code(401);
                echo json_encode([
                    'success' => false,
                    'message' => 'Username atau password salah.',
                    'data'    => null,
                ]);
                return;
            }

            $appEnv = (string) env(
                'APP_ENV',
                defined('APP_ENV') ? APP_ENV : 'production'
            );

            if ($appEnv === 'production' && $password === 'password') {
                http_response_code(403);

                echo json_encode([
                    'success' => false,
                    'message' => 'Password default harus diganti.',
                    'data'    => null,
                ]);

                return;
            }

            // Jika algoritma hash butuh rehash otomatis
            if (password_needs_rehash((string) $pengguna['password'], PASSWORD_DEFAULT)) {
                $hashBaru = password_hash($password, PASSWORD_DEFAULT);
                PenggunaModel::perbaruiPassword((int) $pengguna['id'], $hashBaru);
            }

            // Login sukses: reset kuota hanya untuk kunci (username+IP); kunci per-IP tidak direset
            reset_laju($kunciUserIp);

            // Simpan sesi staf
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_regenerate_id(true);
            }

            $_SESSION['staf'] = [
                'id'       => (int) $pengguna['id'],
                'nama'     => (string) $pengguna['nama'],
                'username' => (string) $pengguna['username'],
                'role'     => (string) $pengguna['role'],
            ];

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'Login berhasil.',
                'data'    => [
                    'id'       => (int) $pengguna['id'],
                    'nama'     => (string) $pengguna['nama'],
                    'username' => (string) $pengguna['username'],
                    'role'     => (string) $pengguna['role'],
                    'csrf_token' => $_SESSION['csrf_token'],
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        } catch (Throwable $e) {
            error_log('[QuickBrew API Auth] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'data'    => null,
            ]);
        }
    }

    /**
     * POST /api/auth.php?action=logout
     * Logout staf dan hancurkan sesi via endpoint API JSON.
     */
    public function apiLogout(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);

            echo json_encode([
                'success' => false,
                'message' => 'Method tidak diizinkan. Gunakan POST.',
                'data'    => null,
            ]);

            return;
        }

        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }

        if (!csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            http_response_code(403);

            echo json_encode([
                'success' => false,
                'message' => 'Token CSRF tidak valid.',
                'data'    => null,
            ]);

            return;
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?? '/',
                    'domain'   => $params['domain'] ?? '',
                    'secure'   => (bool) ($params['secure'] ?? false),
                    'httponly' => (bool) ($params['httponly'] ?? true),
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_destroy();
        }

        http_response_code(200);

        echo json_encode([
            'success' => true,
            'message' => 'Logout berhasil. Sesi telah dihapus.',
            'data'    => null,
        ]);
    }

    /**
     * GET /api/auth.php?action=me
     * Cek staf yang sedang login saat ini.
     */
    public function me(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }

        $staf = revalidasi_session_staf();

        if (!$staf) {
            http_response_code(401);

            echo json_encode([
                'success' => false,
                'message' => 'Belum login atau sesi telah berakhir.',
                'data'    => null,
            ]);

            return;
        }

        http_response_code(200);

        echo json_encode([
            'success' => true,
            'message' => 'Sesi aktif.',
            'data'    => $staf,
        ]);
    }

    private function renderForm(?string $error, string $username, string $redirect): void
    {
        view('kasir/login', [
            'error'     => $error,
            'username'  => $username,
            'redirect'  => $redirect,
            'csrfToken' => csrf_token(),
        ]);
    }

    private function arahkan(string $targetUrl): void
    {
        if ($this->redirector !== null) {
            ($this->redirector)($targetUrl);
            return;
        }
        redirect($targetUrl);
    }
}
