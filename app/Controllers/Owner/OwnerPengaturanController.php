<?php
/**
 * Controller Halaman Pengaturan Owner (?page=owner-pengaturan).
 * Menggabungkan tab "Profil Akun" (profil Owner yang sedang login) dan
 * tab "Kelola Akun" (manajemen akun Kasir & Owner melalui /api/admin/pengguna.php).
 */
class OwnerPengaturanController
{
    private function isAjaxRequest(): bool
    {
        $xhr    = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        return $xhr || str_contains($accept, 'application/json') || (($_GET['ajax'] ?? '') === '1');
    }

    private function kirimJson(int $kode, array $payload): void
    {
        if (!headers_sent()) {
            http_response_code($kode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Hitung pesanan hari ini yang masih menunggu pembayaran untuk badge lonceng.
     */
    private function hitungBelumBayarHariIni(): int
    {
        try {
            $hariIni = date('Y-m-d');
            $stmt = db()->prepare("
                SELECT COUNT(*)::int
                  FROM pemesanan
                 WHERE waktu_pemesanan >= :dari_ts
                   AND waktu_pemesanan < :sampai_excl_ts
                   AND status_pemesanan = 'menunggu_pembayaran'
            ");
            $stmt->execute([
                ':dari_ts'        => $hariIni . ' 00:00:00',
                ':sampai_excl_ts' => date('Y-m-d', strtotime($hariIni . ' +1 day')) . ' 00:00:00',
            ]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Halaman utama Pengaturan Owner serta endpoint update profil Owner sendiri.
     */
    public function index(): void
    {
        $action = (string) ($_GET['action'] ?? '');

        if ($action === 'update-profil') {
            $this->updateProfil();
            return;
        }

        $isAjax = $this->isAjaxRequest();
        $staf   = $isAjax ? wajib_role_api(['admin'], false) : wajib_staf(['admin']);
        if (empty($staf)) {
            return;
        }

        $profilDb = PenggunaModel::cariId((int) ($staf['id'] ?? 0));
        $userAktif = is_array($profilDb) ? array_merge($staf, $profilDb) : $staf;
        $accounts  = PenggunaModel::semua();
        $activeTab = (($_GET['tab'] ?? '') === 'kelola-akun') ? 'kelola-akun' : 'profil';

        if ($isAjax) {
            $this->kirimJson(200, [
                'success'  => true,
                'user'     => [
                    'id'       => (int) ($userAktif['id'] ?? 0),
                    'nama'     => (string) ($userAktif['nama'] ?? ''),
                    'username' => (string) ($userAktif['username'] ?? ''),
                    'role'     => (string) ($userAktif['role'] ?? 'admin'),
                ],
                'accounts' => $accounts,
            ]);
            return;
        }

        view('owner/pengaturan', [
            'user'          => $userAktif,
            'accounts'      => $accounts,
            'activeTab'     => $activeTab,
            'belumBayarCnt' => $this->hitungBelumBayarHariIni(),
        ]);
    }

    /**
     * Perbarui profil Owner yang sedang login (nama, username, dan opsional password).
     */
    private function updateProfil(): void
    {
        $staf = wajib_role_api(['admin'], false);
        if (empty($staf)) {
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->kirimJson(405, [
                'success' => false,
                'message' => 'Metode harus POST.',
            ]);
            return;
        }

        $raw   = (string) file_get_contents('php://input');
        $input = json_decode($raw, true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $csrf = (string) ($input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        if (!csrf_check($csrf)) {
            $this->kirimJson(403, [
                'success' => false,
                'message' => 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.',
            ]);
            return;
        }

        $id          = (int) ($staf['id'] ?? 0);
        $nama        = trim((string) ($input['nama'] ?? ''));
        $username    = trim((string) ($input['username'] ?? ''));
        $password    = (string) ($input['password'] ?? '');
        $konfirmasi  = (string) ($input['password_confirm'] ?? '');

        if ($id <= 0) {
            $this->kirimJson(400, [
                'success' => false,
                'message' => 'ID akun tidak valid.',
            ]);
            return;
        }

        if ($nama === '' || text_length($nama) < 2 || text_length($nama) > 100) {
            $this->kirimJson(422, [
                'success' => false,
                'message' => 'Nama lengkap harus terdiri dari 2 sampai 100 karakter.',
            ]);
            return;
        }

        if ($username === '' || strlen($username) < 3 || strlen($username) > 50 || !preg_match('/^[a-zA-Z0-9_.-]+$/', $username)) {
            $this->kirimJson(422, [
                'success' => false,
                'message' => 'Username harus 3–50 karakter (huruf, angka, titik, underscore, atau tanda hubung).',
            ]);
            return;
        }

        $passwordHash = null;
        if ($password !== '' || $konfirmasi !== '') {
            if (strlen($password) < 8) {
                $this->kirimJson(422, [
                    'success' => false,
                    'message' => 'Password baru minimal 8 karakter.',
                ]);
                return;
            }
            if ($password !== $konfirmasi) {
                $this->kirimJson(422, [
                    'success' => false,
                    'message' => 'Konfirmasi password tidak cocok.',
                ]);
                return;
            }
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        }

        try {
            $berhasil = PenggunaModel::ubah(
                $id,
                $nama,
                $username,
                'admin',
                $passwordHash
            );

            if (!$berhasil) {
                $this->kirimJson(404, [
                    'success' => false,
                    'message' => 'Pengguna tidak ditemukan atau gagal diperbarui.',
                ]);
                return;
            }

            $_SESSION['staf']['nama']     = $nama;
            $_SESSION['staf']['username'] = $username;

            if ($passwordHash !== null) {
                session_regenerate_id(true);
            }

            $this->kirimJson(200, [
                'success' => true,
                'message' => 'Profil akun Owner berhasil diperbarui.',
                'user'    => [
                    'id'       => $id,
                    'nama'     => $nama,
                    'username' => $username,
                    'role'     => 'admin',
                ],
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                $this->kirimJson(409, [
                    'success' => false,
                    'message' => 'Username sudah digunakan oleh akun lain.',
                ]);
                return;
            }
            error_log('[OwnerPengaturan updateProfil] ' . $e->getMessage());
            $this->kirimJson(500, [
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
            ]);
        } catch (Throwable $e) {
            error_log('[OwnerPengaturan updateProfil] ' . $e->getMessage());
            $this->kirimJson(500, [
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
            ]);
        }
    }
}
