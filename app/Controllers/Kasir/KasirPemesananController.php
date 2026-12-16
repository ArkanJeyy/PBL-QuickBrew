<?php
/**
 * API pesanan khusus kasir dan admin.
 *
 * GET /api/kasir/pemesanan.php
 * GET /api/kasir/pemesanan.php?action=list
 * GET /api/kasir/pemesanan.php?action=show&id=
 * PUT|PATCH /api/kasir/pemesanan.php?action=update&id=
 *
 * Semua endpoint mengharuskan login sebagai kasir atau admin.
 * Logika bisnis ditangani oleh PemesananModel.
 */
final class KasirPemesananController
{
    /** Kirim respons JSON seragam. */
    private function kirim(int $kode, bool $sukses, string $pesan, $data = null): void
    {
        http_response_code($kode);
        echo json_encode(
            ['success' => $sukses, 'message' => $pesan, 'data' => $data],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private const BATAS_RIWAYAT_HARI = 14;

    /**
     * Mengambil tanggal hari ini berdasarkan WIB.
     */
    private function tanggalHariIni(): string
    {
        return (new DateTimeImmutable(
            'today',
            new DateTimeZone('Asia/Jakarta')
        ))->format('Y-m-d');
    }

    /**
     * Mengambil batas tanggal riwayat kasir.
     */
    private function batasTanggalMin(): string
    {
        return (new DateTimeImmutable(
            'today',
            new DateTimeZone('Asia/Jakarta')
        ))
            ->modify('-' . (self::BATAS_RIWAYAT_HARI - 1) . ' days')
            ->format('Y-m-d');
    }

    /**
     * Memvalidasi format dan batas tanggal riwayat.
     */
    private function validasiTanggalRiwayat(
        string $tanggal,
        array $staf
    ): bool {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $tanggal)) {
            $this->kirim(400, false, 'Parameter tanggal tidak valid.');
            return false;
        }

        [$tahun, $bulan, $hari] = array_map(
            'intval',
            explode('-', $tanggal)
        );

        if (!checkdate($bulan, $hari, $tahun)) {
            $this->kirim(400, false, 'Parameter tanggal tidak valid.');
            return false;
        }

        if ($tanggal > $this->tanggalHariIni()) {
            $this->kirim(
                400,
                false,
                'Tanggal tidak boleh melebihi hari ini.'
            );

            return false;
        }

        if (
            ($staf['role'] ?? '') === 'kasir'
            && $tanggal < $this->batasTanggalMin()
        ) {
            $this->kirim(
                403,
                false,
                'Riwayat kasir dibatasi 14 hari terakhir.'
            );

            return false;
        }

        return true;
    }

    /**
     * Membatasi akses detail dan perubahan status pesanan.
     * Owner tetap dapat mengakses seluruh riwayat.
     */
    private function bolehAksesPesanan(
        array $order,
        array $staf
    ): bool {
        if (($staf['role'] ?? '') === 'admin') {
            return true;
        }

        $tanggal = substr(
            (string) ($order['waktu_pemesanan'] ?? ''),
            0,
            10
        );

        return $tanggal >= $this->batasTanggalMin()
            && $tanggal <= $this->tanggalHariIni();
    }

    // -----------------------------------------------------------------
    // 1. Daftar pesanan (kasir / admin)
    // -----------------------------------------------------------------
    public function index(): void
    {
        $staf = wajib_role_api(['kasir', 'admin']);

        $status = isset($_GET['status'])
            ? trim((string) $_GET['status'])
            : null;

        if ($status === '') {
            $status = null;
        }

        if (
            $status !== null
            && !array_key_exists($status, PemesananModel::STATUS_LABEL)
        ) {
            $this->kirim(422, false, 'Nilai status tidak valid.');
            return;
        }

        $limit  = (int) ($_GET['limit'] ?? 50);
        $offset = (int) ($_GET['offset'] ?? 0);
        $tanggal = $_GET['tanggal'] ?? null;

        if (
            $tanggal !== null
            && (
                !is_string($tanggal)
                || strpos($tanggal, "\0") !== false
            )
        ) {
            $this->kirim(400, false, 'Parameter tanggal tidak valid.');
            return;
        }
        if ($tanggal !== null) {
            $tanggal = trim($tanggal);

            if ($tanggal === '') {
                $tanggal = null;
            }
        }

        if (
            $tanggal === null
            && ($staf['role'] ?? '') === 'kasir'
        ) {
            $tanggal = $this->tanggalHariIni();
        }

        if (
            $tanggal !== null
            && !$this->validasiTanggalRiwayat($tanggal, $staf)
        ) {
            return;
        }

        try {
            $orders = PemesananModel::daftarAntrean(
                $status,
                $limit,
                $offset,
                $tanggal
            );

            $this->kirim(
                200,
                true,
                'Daftar pesanan berhasil diambil.',
                $orders
            );
        } catch (InvalidArgumentException $e) {
            $this->kirim(400, false, $e->getMessage());
        } catch (Throwable $e) {
            error_log(
                '[QuickBrew API KasirPemesanan index] '
                . $e->getMessage()
            );

            $this->kirim(500, false, 'Terjadi kesalahan pada server.');
        }
    }

    /**
     * Daftar pesanan dengan filter tanggal, status,
     * pencarian, pagination, dan hitungan tab.
     */
    public function list(): void
    {
        $staf = wajib_role_api(['kasir', 'admin']);

        header('Cache-Control: no-store');

        $zonaWaktu = new DateTimeZone('Asia/Jakarta');

        $hariIni = (new DateTimeImmutable(
            'today',
            $zonaWaktu
        ))->format('Y-m-d');

        $tanggal = $_GET['tanggal'] ?? $hariIni;
        $status  = $_GET['status'] ?? 'semua';
        $cari    = $_GET['q'] ?? '';

        if (
            !is_string($tanggal)
            || !is_string($status)
            || !is_string($cari)
        ) {
            $this->kirim(400, false, 'Parameter filter tidak valid.');
            return;
        }

        if (
            strpos($tanggal, "\0") !== false
            || strpos($status, "\0") !== false
            || strpos($cari, "\0") !== false
        ) {
            $this->kirim(400, false, 'Parameter filter tidak valid.');
            return;
        }

        $tanggal = trim($tanggal);
        $status  = strtolower(trim($status));
        $cari    = trim($cari);

        if ($tanggal === '') {
            $tanggal = $hariIni;
        }

        if (!$this->validasiTanggalRiwayat($tanggal, $staf)) {
            return;
        }

        if ($status === '') {
            $status = 'semua';
        }

        $allowedStatus = [
            'semua',
            'menunggu',
            'menunggu_pembayaran',
            'diproses',
            'siap',
            'selesai',
            'batal',
        ];

        if (!in_array($status, $allowedStatus, true)) {
            $this->kirim(422, false, 'Nilai status tidak valid.');
            return;
        }

        if ($status === 'menunggu_pembayaran') {
            $status = 'menunggu';
        }

        if (
            strpos($cari, "\0") !== false
            || text_cut($cari, 100) !== $cari
        ) {
            $this->kirim(400, false, 'Parameter pencarian tidak valid.');
            return;
        }

        $halaman = filter_var(
            $_GET['hal'] ?? 1,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 2147483647,
                ],
            ]
        );

        $perHalaman = filter_var(
            $_GET['per'] ?? 10,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 100,
                ],
            ]
        );

        if ($halaman === false || $perHalaman === false) {
            $this->kirim(400, false, 'Parameter pagination tidak valid.');
            return;
        }

        try {
            $paginasi = PemesananModel::daftarAntreanPaginasi(
                $status,
                $cari,
                $halaman,
                $perHalaman,
                $tanggal
            );

            $ringkas = PemesananModel::hitungRingkas($tanggal);

            $perStatus = $ringkas['per_status'];

            $tabCounts = [
                'menunggu' => (int) ($perStatus['menunggu_pembayaran'] ?? 0),
                'diproses' => (int) ($perStatus['diproses'] ?? 0),
                'siap'     => (int) ($perStatus['siap'] ?? 0),
                'selesai'  => (int) ($perStatus['selesai'] ?? 0),
                'batal'    => (int) ($perStatus['batal'] ?? 0),
            ];

            $tabCounts['semua'] = array_sum($tabCounts);

            $this->kirim(
                200,
                true,
                'Daftar pesanan berhasil diambil.',
                [
                    'tanggal'   => $tanggal,
                    'status'    => $status,
                    'q'         => $cari,
                    'hal'       => $paginasi['halaman'],
                    'per'       => $paginasi['per_halaman'],
                    'tabCounts' => $tabCounts,
                    'paginasi'  => $paginasi,
                ]
            );
        } catch (InvalidArgumentException $e) {
            $this->kirim(400, false, $e->getMessage());
        } catch (Throwable $e) {
            error_log(
                '[QuickBrew API KasirPemesanan list] '
                . $e->getMessage()
            );

            $this->kirim(500, false, 'Terjadi kesalahan pada server.');
        }
    }

    // -----------------------------------------------------------------
    // 2. Detail satu pesanan (kasir / admin)
    // -----------------------------------------------------------------
    public function show(): void
    {
        $staf = wajib_role_api(['kasir', 'admin']);

        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            $this->kirim(400, false, 'Parameter id tidak valid.');
            return;
        }

        try {
            $order = PemesananModel::detail($id);
            if ($order === null) {
                $this->kirim(404, false, 'Pesanan tidak ditemukan.');
                return;
            }
            if (!$this->bolehAksesPesanan($order, $staf)) {
                $this->kirim(
                    403,
                    false,
                    'Riwayat kasir dibatasi 14 hari terakhir.'
                );

                return;
            }
            $this->kirim(200, true, 'Detail pesanan berhasil diambil.', $order);
        } catch (Throwable $e) {
            error_log('[QuickBrew API KasirPemesanan show] ' . $e->getMessage());
            $this->kirim(500, false, 'Terjadi kesalahan pada server.');
        }
    }

    // -----------------------------------------------------------------
    // 3. Ubah status pesanan (kasir / admin)
    //    - Content-Type: application/json wajib
    //    - Body: { "status": "siap" }
    //    - Transisi yang sah ditentukan PemesananModel::PETA_TRANSISI
    // -----------------------------------------------------------------
    public function updateStatus(): void
    {
        $staf = wajib_role_api(['kasir', 'admin']);

        if (!csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $this->kirim(403, false, 'Token CSRF tidak valid.');
            return;
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (!str_contains($contentType, 'application/json')) {
            $this->kirim(415, false, 'Content-Type harus application/json');
            return;
        }

        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            $this->kirim(400, false, 'Parameter id tidak valid.');
            return;
        }

        $payload   = json_decode((string) file_get_contents('php://input'), true);
        $newStatus = is_array($payload) ? trim((string) ($payload['status'] ?? '')) : '';

        if ($newStatus === '') {
            $this->kirim(422, false, 'Field status wajib diisi.');
            return;
        }
        if (!array_key_exists($newStatus, PemesananModel::STATUS_LABEL)) {
            $this->kirim(422, false, 'Nilai status tidak valid.');
            return;
        }

        try {
            $order = PemesananModel::detail($id);

            if ($order === null) {
                $this->kirim(
                    404,
                    false,
                    'Pesanan tidak ditemukan.'
                );

                return;
            }

            if (!$this->bolehAksesPesanan($order, $staf)) {
                $this->kirim(
                    403,
                    false,
                    'Riwayat kasir dibatasi 14 hari terakhir.'
                );

                return;
            }

            // ubahStatus() mengembalikan: 'ok' | 'tidak_ditemukan' | 'transisi_tidak_valid'
            $hasil = PemesananModel::ubahStatus(
                $id,
                $newStatus,
                $staf['id']
            );
        } catch (Throwable $e) {
            error_log('[QuickBrew API KasirPemesanan update] ' . $e->getMessage());
            $this->kirim(500, false, 'Terjadi kesalahan pada server.');
            return;
        }

        switch ($hasil) {
            case 'ok':
                $this->kirim(200, true, 'Status pesanan berhasil diperbarui.', ['id' => $id, 'status' => $newStatus]);
                break;
            case 'tidak_ditemukan':
                $this->kirim(404, false, 'Pesanan tidak ditemukan.');
                break;
            case 'transisi_tidak_valid':
                $this->kirim(409, false, 'Perubahan status tidak diizinkan dari status saat ini.');
                break;
            default:
                $this->kirim(500, false, 'Terjadi kesalahan pada server.');
        }
    }
}