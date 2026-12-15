<?php
require_once APP_ROOT . '/app/Services/KedaluwarsaService.php';
/**
 * Controller untuk Halaman & Operasional Kasir
 */
class KasirController
{
    /** @var callable|null */
    private $redirector;

    public function __construct(?callable $redirector = null)
    {
        $this->redirector = $redirector;
    }

    private function redirectTo(string $url): void
    {
        if ($this->redirector !== null) {
            ($this->redirector)($url);
            return;
        }
        redirect($url);
    }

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
     * Saring antrean per tanggal di sisi controller tanpa mengubah kontrak PemesananModel.
     * Dibatasi maksimal 14 hari terakhir (BATAS_RIWAYAT_HARI) untuk tampilan kasir.
     *
     * @return array{ringkas:array<string,mixed>, paginasi:array<string,mixed>, tabCounts:array<string,int>}
     */
    private function ambilDataAntreanHarian(
        string $statusFilter,
        string $cari,
        int $halaman,
        int $perHalaman,
        string $tanggalFilter
    ): array {
        $ringkasGlobal = PemesananModel::hitungRingkas();
        $tanggalTarget = $this->normalisasiTanggalPesanan($tanggalFilter);

        $cocokTanggal = static fn (array $r): bool => substr((string) ($r['waktu_pemesanan'] ?? ''), 0, 10) === $tanggalTarget;
        $semuaTanggal = array_values(array_filter(
            PemesananModel::daftarAntreanPaginasi('semua', '', 1, 100)['items'] ?? [],
            $cocokTanggal
        ));

        $tabCounts = [
            'menunggu' => 0,
            'diproses' => 0,
            'siap'     => 0,
            'selesai'  => 0,
            'batal'    => 0,
        ];
        foreach ($semuaTanggal as $row) {
            $st = (string) ($row['status_pemesanan'] ?? '');
            if ($st === 'menunggu_pembayaran') {
                $tabCounts['menunggu']++;
            } elseif ($st === 'diproses' || $st === 'dibayar') {
                $tabCounts['diproses']++;
            } elseif ($st === 'siap') {
                $tabCounts['siap']++;
            } elseif ($st === 'selesai') {
                $tabCounts['selesai']++;
            } elseif ($st === 'batal') {
                $tabCounts['batal']++;
            }
        }
        $tabCounts['semua'] = array_sum($tabCounts);

        $ringkasHarian                = $ringkasGlobal;
        $ringkasHarian['belum_bayar'] = $tabCounts['menunggu'];
        $ringkasHarian['per_status']  = [
            'menunggu_pembayaran' => $tabCounts['menunggu'],
            'diproses'            => $tabCounts['diproses'],
            'siap'                => $tabCounts['siap'],
            'selesai'             => $tabCounts['selesai'],
            'batal'               => $tabCounts['batal'],
        ];

        if ($cari !== '') {
            $filtered = array_values(array_filter(
                PemesananModel::daftarAntreanPaginasi($statusFilter, $cari, 1, 100)['items'] ?? [],
                $cocokTanggal
            ));
        } elseif ($statusFilter === 'semua') {
            $filtered = $semuaTanggal;
        } else {
            $filtered = array_values(array_filter($semuaTanggal, static function (array $row) use ($statusFilter): bool {
                $st = (string) ($row['status_pemesanan'] ?? '');
                return match ($statusFilter) {
                    'menunggu' => $st === 'menunggu_pembayaran',
                    'diproses' => $st === 'diproses' || $st === 'dibayar',
                    'siap'     => $st === 'siap',
                    'selesai'  => $st === 'selesai',
                    'batal'    => $st === 'batal',
                    default    => true,
                };
            }));
        }

        $total        = count($filtered);
        $totalHalaman = max(1, (int) ceil($total / $perHalaman));
        $halamanAktif = min(max(1, $halaman), $totalHalaman);
        $offset       = ($halamanAktif - 1) * $perHalaman;
        $items        = $total > 0 ? array_slice($filtered, $offset, $perHalaman) : [];
        $dari         = $total > 0 && $items !== [] ? ($offset + 1) : 0;
        $sampai       = $total > 0 && $items !== [] ? ($offset + count($items)) : 0;

        return [
            'ringkas'   => $ringkasHarian,
            'tabCounts' => $tabCounts,
            'paginasi'  => [
                'items'         => $items,
                'total'         => $total,
                'halaman'       => $halamanAktif,
                'per_halaman'   => $perHalaman,
                'total_halaman' => $totalHalaman,
                'dari'          => $dari,
                'sampai'        => $sampai,
            ],
        ];
    }

    /**
     * Kumpulkan snapshot terkini untuk pembaruan antrean & statistik kasir tanpa reload halaman.
     *
     * @return array<string, mixed>
     */
    private function buildAntreanSnapshot(
        string $rute,
        string $statusFilter,
        string $cari,
        int $halaman,
        int $perHalaman,
        string $tanggalFilter = ''
    ): array {
        $tanggalAktif = $tanggalFilter !== '' ? $tanggalFilter : date('Y-m-d');
        $hasil        = $this->ambilDataAntreanHarian($statusFilter, $cari, $halaman, $perHalaman, $tanggalAktif);
        $paginasi     = $hasil['paginasi'];

        $snapshot = [
            'status'    => $statusFilter,
            'q'         => $cari,
            'tanggal'   => $tanggalAktif,
            'per'       => (int) ($paginasi['per_halaman'] ?? $perHalaman),
            'hal'       => (int) ($paginasi['halaman'] ?? $halaman),
            'ringkas'   => $hasil['ringkas'],
            'tabCounts' => $hasil['tabCounts'],
            'paginasi'  => $paginasi,
        ];

        if ($rute === 'kasir') {
            $snapshot['analitik'] = PemesananModel::analitikDashboard();
        }

        return $snapshot;
    }

    private const ALLOWED_FILTERS     = ['semua', 'menunggu', 'diproses', 'siap', 'selesai', 'batal'];
    private const PER_HALAMAN_DEFAULT = 10;
    private const PER_HALAMAN_OPTIONS = [5, 10, 15, 20, 25, 50, 100];
    private const BATAS_RIWAYAT_HARI  = 14;

    private function batasTanggalMin(): string
    {
        return date('Y-m-d', strtotime('-' . (self::BATAS_RIWAYAT_HARI - 1) . ' days'));
    }

    private function diLuarBatasRiwayat(array $order): bool
    {
        $tglOrder = substr((string) ($order['waktu_pemesanan'] ?? ''), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglOrder)) {
            return false;
        }
        return $tglOrder < $this->batasTanggalMin();
    }

    private function normalisasiFilter(string $status): string
    {
        $status = strtolower(trim($status));
        return in_array($status, self::ALLOWED_FILTERS, true) ? $status : 'semua';
    }

    private function normalisasiPerHalaman(int $nilai): int
    {
        return ($nilai >= 5 && $nilai <= 100 && $nilai % 5 === 0)
            ? $nilai
            : self::PER_HALAMAN_DEFAULT;
    }

    private function buildKasirReturnUrl(
        string $statusFilter,
        string $cari,
        int $halaman,
        int $perHalaman = self::PER_HALAMAN_DEFAULT,
        string $rute = 'kasir',
        string $tanggal = ''
    ): string {
        $query = [];
        if ($rute === 'kasir-pesanan' && $tanggal !== '' && $tanggal !== date('Y-m-d')) {
            $query['tanggal'] = $tanggal;
        }
        if ($statusFilter !== 'semua') {
            $query['status'] = $statusFilter;
        }
        if ($cari !== '') {
            $query['q'] = $cari;
        }
        if ($perHalaman !== self::PER_HALAMAN_DEFAULT) {
            $query['per'] = $perHalaman;
        }
        if ($halaman > 1) {
            $query['hal'] = $halaman;
        }
        return url($rute, $query) . '#antreanSection';
    }

    /**
     * Tangani permintaan POST aksi pesanan kasir (CSRF -> prosesAksiDashboard -> JSON AJAX atau flash + redirect).
     *
     * @param array<string, mixed> $staf
     */
    private function tanganiPostAntrean(array $staf, string $rute = 'kasir'): void
    {
        $isAjax        = $this->isAjaxRequest();
        $returnStatus  = $this->normalisasiFilter((string) ($_POST['return_status'] ?? 'semua'));
        $returnCari    = text_cut(trim((string) ($_POST['return_q'] ?? '')), 100);
        $returnHal     = max(1, (int) ($_POST['return_hal'] ?? 1));
        $returnPer     = $this->normalisasiPerHalaman((int) ($_POST['return_per'] ?? self::PER_HALAMAN_DEFAULT));
        $returnTanggal = $rute === 'kasir'
            ? date('Y-m-d')
            : $this->normalisasiTanggalPesanan((string) ($_POST['return_tanggal'] ?? $_GET['tanggal'] ?? ''));
        $returnUrl     = $this->buildKasirReturnUrl($returnStatus, $returnCari, $returnHal, $returnPer, $rute, $returnTanggal);

        $tokenForm = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
        if (!csrf_check($tokenForm)) {
            $flash = [
                'tipe'  => 'galat',
                'pesan' => 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.',
            ];
            if ($isAjax) {
                $this->kirimJson(403, ['success' => false, 'flash' => $flash]);
                return;
            }
            $_SESSION['kasir_flash'] = $flash;
            $this->redirectTo($returnUrl);
            return;
        }

        $pesananId    = (int) ($_POST['pesanan_id'] ?? 0);
        $aksi         = trim((string) ($_POST['aksi'] ?? ''));
        $stafId       = (int) ($staf['id'] ?? 0);
        $uangDiterima = isset($_POST['uang_diterima'])
            ? max(0, (int) preg_replace('/[^0-9]/', '', (string) $_POST['uang_diterima']))
            : 0;

        try {
            $flash = $this->prosesAksiDashboard($pesananId, $aksi, $stafId);
            if ($aksi === 'bayar_tunai' && ($flash['tipe'] ?? '') === 'sukses' && $pesananId > 0 && $uangDiterima > 0) {
                $_SESSION['kasir_detail_tunai'][$pesananId] = $uangDiterima;
            }
        } catch (Throwable $e) {
            error_log(sprintf('[QuickBrew Kasir] Rute=%s Aksi=%s pesanan_id=%d gagal: %s', $rute, $aksi, $pesananId, $e->getMessage()));
            $flash = [
                'tipe'  => 'galat',
                'pesan' => 'Terjadi kesalahan saat memproses pesanan. Silakan coba lagi.',
            ];
        }

        if ($isAjax) {
            $this->kirimJson(200, [
                'success'  => ($flash['tipe'] ?? '') !== 'galat',
                'flash'    => $flash,
                'snapshot' => $this->buildAntreanSnapshot($rute, $returnStatus, $returnCari, $returnHal, $returnPer, $returnTanggal),
            ]);
            return;
        }

        $_SESSION['kasir_flash'] = $flash;
        $this->redirectTo($returnUrl);
    }

    /**
     * Menampilkan Dashboard / Beranda Kasir serta menangani aksi status & pembayaran (AJAX JSON / PRG).
     */
    public function index(): void
    {
        $isAjax = $this->isAjaxRequest();
        // Guard autentikasi: wajib login dengan role 'kasir' atau 'admin'
        $staf = $isAjax ? wajib_role_api(['kasir', 'admin'], false) : wajib_staf(['kasir', 'admin']);
        if (empty($staf)) {
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->tanganiPostAntrean($staf, 'kasir');
            return;
        }

        $statusFilter = $this->normalisasiFilter((string) ($_GET['status'] ?? 'semua'));
        $cari         = text_cut(trim((string) ($_GET['q'] ?? '')), 100);
        $halaman      = max(1, (int) ($_GET['hal'] ?? 1));
        $perHalaman   = $this->normalisasiPerHalaman((int) ($_GET['per'] ?? self::PER_HALAMAN_DEFAULT));
        $hariIni      = date('Y-m-d');

        if ($isAjax) {
            $this->kirimJson(200, [
                'success'  => true,
                'snapshot' => $this->buildAntreanSnapshot('kasir', $statusFilter, $cari, $halaman, $perHalaman, $hariIni),
            ]);
            return;
        }

        $flash = $_SESSION['kasir_flash'] ?? null;
        unset($_SESSION['kasir_flash']);

        KedaluwarsaService::jalankanBerkala();

        $dataHarian = $this->ambilDataAntreanHarian($statusFilter, $cari, $halaman, $perHalaman, $hariIni);
        $ringkas    = $dataHarian['ringkas'];
        $analitik   = PemesananModel::analitikDashboard();
        $paginasi   = $dataHarian['paginasi'];
        $antrean    = $paginasi['items'];

        view('kasir/dashboard', [
            'user'              => $staf,
            'flash'             => is_array($flash) ? $flash : null,
            'ringkas'           => $ringkas,
            'analitik'          => $analitik,
            'paginasi'          => $paginasi,
            'antrean'           => $antrean,
            'statusFilter'      => $statusFilter,
            'cari'              => $cari,
            'perHalaman'        => $perHalaman,
            'perHalamanOptions' => self::PER_HALAMAN_OPTIONS,
        ]);
    }

    /**
     * Validasi parameter tanggal format YYYY-MM-DD dalam rentang 14 hari terakhir (default: hari ini).
     */
    private function normalisasiTanggalPesanan(?string $raw): string
    {
        $hariIni = date('Y-m-d');
        $minTgl  = $this->batasTanggalMin();
        $val     = trim((string) ($raw ?? ''));
        if ($val === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
            return $hariIni;
        }
        [$thn, $bln, $hr] = array_map('intval', explode('-', $val));
        if (!checkdate($bln, $hr, $thn)) {
            return $hariIni;
        }
        if ($val > $hariIni) {
            return $hariIni;
        }
        return $val < $minTgl ? $minTgl : $val;
    }

    /**
     * Menampilkan Halaman Pesanan Kasir serta menangani aksi status & pembayaran (AJAX JSON / PRG).
     */
    public function pesanan(): void
    {
        $isAjax = $this->isAjaxRequest();
        // Guard autentikasi: wajib login dengan role 'kasir' atau 'admin'
        $staf = $isAjax ? wajib_role_api(['kasir', 'admin'], false) : wajib_staf(['kasir', 'admin']);
        if (empty($staf)) {
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->tanganiPostAntrean($staf, 'kasir-pesanan');
            return;
        }

        $statusFilter   = $this->normalisasiFilter((string) ($_GET['status'] ?? 'semua'));
        $cari           = text_cut(trim((string) ($_GET['q'] ?? '')), 100);
        $halaman        = max(1, (int) ($_GET['hal'] ?? 1));
        $perHalaman     = $this->normalisasiPerHalaman((int) ($_GET['per'] ?? self::PER_HALAMAN_DEFAULT));
        $tanggalDipilih = $this->normalisasiTanggalPesanan($_GET['tanggal'] ?? null);

        if ($isAjax) {
            $this->kirimJson(200, [
                'success'  => true,
                'snapshot' => $this->buildAntreanSnapshot('kasir-pesanan', $statusFilter, $cari, $halaman, $perHalaman, $tanggalDipilih),
            ]);
            return;
        }

        $flash = $_SESSION['kasir_flash'] ?? null;
        unset($_SESSION['kasir_flash']);

        KedaluwarsaService::jalankanBerkala();

        $dataHarian = $this->ambilDataAntreanHarian($statusFilter, $cari, $halaman, $perHalaman, $tanggalDipilih);
        $ringkas    = $dataHarian['ringkas'];
        $paginasi   = $dataHarian['paginasi'];
        $antrean    = $paginasi['items'];

        view('kasir/pesanan', [
            'user'              => $staf,
            'flash'             => is_array($flash) ? $flash : null,
            'ringkas'           => $ringkas,
            'paginasi'          => $paginasi,
            'antrean'           => $antrean,
            'statusFilter'      => $statusFilter,
            'cari'              => $cari,
            'perHalaman'        => $perHalaman,
            'perHalamanOptions' => self::PER_HALAMAN_OPTIONS,
            'tanggalDipilih'    => $tanggalDipilih,
        ]);
    }

    /**
     * Eksekusi aksi status/pembayaran dari tombol di Dashboard Kasir.
     *
     * @return array{tipe:string, pesan:string}
     */
    private function prosesAksiDashboard(int $pesananId, string $aksi, int $stafId): array
    {
        if ($pesananId <= 0) {
            return ['tipe' => 'galat', 'pesan' => 'ID pesanan tidak valid.'];
        }

        $nomor = PemesananModel::displayNumber($pesananId);

        switch ($aksi) {
            case 'bayar_tunai':
                $res = PemesananModel::bayarTunai($pesananId, $stafId);
                return [
                    'tipe'  => $res['ok'] ? 'sukses' : 'galat',
                    'pesan' => $res['pesan'],
                ];

            case 'cek_qris':
                $res = PemesananModel::cekQris($pesananId);
                $tipe = !$res['ok'] ? 'galat' : ($res['status'] === 'lunas' ? 'sukses' : 'info');
                return [
                    'tipe'  => $tipe,
                    'pesan' => $nomor . ': ' . $res['pesan'],
                ];

            case 'siap':
            case 'selesai':
            case 'batal':
                $hasil = PemesananModel::ubahStatus($pesananId, $aksi, $stafId > 0 ? $stafId : null);
                if ($hasil === 'ok') {
                    $label = PemesananModel::STATUS_LABEL[$aksi] ?? $aksi;
                    return [
                        'tipe'  => 'sukses',
                        'pesan' => "Pesanan {$nomor} berhasil diperbarui menjadi '{$label}'.",
                    ];
                }
                if ($hasil === 'tidak_ditemukan') {
                    return ['tipe' => 'galat', 'pesan' => "Pesanan {$nomor} tidak ditemukan."];
                }
                return ['tipe' => 'galat', 'pesan' => "Perubahan status untuk pesanan {$nomor} tidak diizinkan."];

            default:
                return ['tipe' => 'galat', 'pesan' => 'Aksi tidak dikenal.'];
        }
    }

    /**
     * Menampilkan Halaman Detail & Pembayaran Pesanan Kasir dari database nyata
     * serta menangani aksi pembayaran tunai, cek QRIS, dan transisi status (AJAX JSON / PRG).
     */
    public function pesananDetail(): void
    {
        $isAjax = $this->isAjaxRequest();
        // Guard autentikasi: wajib login dengan role 'kasir' atau 'admin'
        $staf = $isAjax ? wajib_role_api(['kasir', 'admin'], false) : wajib_staf(['kasir', 'admin']);
        if (empty($staf)) {
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $pesananId    = (int) ($_POST['pesanan_id'] ?? $_GET['id'] ?? 0);
            $aksi         = trim((string) ($_POST['aksi'] ?? ''));
            $stafId       = (int) ($staf['id'] ?? 0);
            $uangDiterima = isset($_POST['uang_diterima'])
                ? max(0, (int) preg_replace('/[^0-9]/', '', (string) $_POST['uang_diterima']))
                : 0;
            $returnUrl    = $pesananId > 0
                ? url('kasir-pesanan-detail', ['id' => $pesananId])
                : url('kasir-pesanan');

            $tokenForm = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
            if (!csrf_check($tokenForm)) {
                $flash = [
                    'tipe'  => 'galat',
                    'pesan' => 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.',
                ];
                if ($isAjax) {
                    $this->kirimJson(403, ['success' => false, 'flash' => $flash]);
                    return;
                }
                $_SESSION['kasir_flash'] = $flash;
                $this->redirectTo($returnUrl);
                return;
            }

            try {
                $existingOrder = $pesananId > 0 ? PemesananModel::detail($pesananId) : null;
                if ($existingOrder !== null && $this->diLuarBatasRiwayat($existingOrder)) {
                    $flash = [
                        'tipe'  => 'galat',
                        'pesan' => 'Riwayat pesanan kasir hanya tersedia maksimal ' . self::BATAS_RIWAYAT_HARI . ' hari terakhir.',
                    ];
                } else {
                    $flash = $this->prosesAksiDashboard($pesananId, $aksi, $stafId);
                    if ($aksi === 'bayar_tunai' && ($flash['tipe'] ?? '') === 'sukses' && $pesananId > 0 && $uangDiterima > 0) {
                        $_SESSION['kasir_detail_tunai'][$pesananId] = $uangDiterima;
                    }
                }
            } catch (Throwable $e) {
                error_log(sprintf('[QuickBrew KasirDetail] Aksi=%s pesanan_id=%d gagal: %s', $aksi, $pesananId, $e->getMessage()));
                $flash = [
                    'tipe'  => 'galat',
                    'pesan' => 'Terjadi kesalahan saat memproses pesanan. Silakan coba lagi.',
                ];
            }

            if ($isAjax) {
                $order   = $pesananId > 0 ? PemesananModel::detail($pesananId) : null;
                $ringkas = PemesananModel::hitungRingkas();
                $this->kirimJson(200, [
                    'success'       => ($flash['tipe'] ?? '') !== 'galat',
                    'flash'         => $flash,
                    'order'         => $order,
                    'uang_diterima' => (int) ($_SESSION['kasir_detail_tunai'][$pesananId] ?? 0),
                    'belumBayarCnt' => (int) ($ringkas['belum_bayar'] ?? 0),
                ]);
                return;
            }

            $_SESSION['kasir_flash'] = $flash;
            $this->redirectTo($returnUrl);
            return;
        }

        $id              = (int) ($_GET['id'] ?? 0);
        $order           = $id > 0 ? PemesananModel::detail($id) : null;
        $ringkas         = PemesananModel::hitungRingkas();
        $lewatBatasHari  = ($order !== null && $this->diLuarBatasRiwayat($order));
        if ($lewatBatasHari) {
            $order = null;
        }

        if ($order === null) {
            http_response_code(404);
            $pesan404 = $lewatBatasHari
                ? ('Riwayat pesanan kasir dibatasi maksimal ' . self::BATAS_RIWAYAT_HARI . ' hari terakhir.')
                : 'Pesanan tidak ditemukan.';
            if ($isAjax) {
                $this->kirimJson(404, ['success' => false, 'message' => $pesan404]);
                return;
            }
            view('kasir/pesanan-detail', [
                'user'            => $staf,
                'order'           => null,
                'lewatBatasHari'  => $lewatBatasHari,
                'batasRiwayat'    => self::BATAS_RIWAYAT_HARI,
                'flash'           => null,
                'uangDiterima'    => 0,
                'belumBayarCnt'   => (int) ($ringkas['belum_bayar'] ?? 0),
            ]);
            return;
        }

        $uangDiterima = (int) ($_SESSION['kasir_detail_tunai'][$id] ?? 0);
        if ($isAjax) {
            $this->kirimJson(200, [
                'success'       => true,
                'order'         => $order,
                'uang_diterima' => $uangDiterima,
                'belumBayarCnt' => (int) ($ringkas['belum_bayar'] ?? 0),
            ]);
            return;
        }

        $flash = $_SESSION['kasir_flash'] ?? null;
        unset($_SESSION['kasir_flash']);

        view('kasir/pesanan-detail', [
            'user'          => $staf,
            'order'         => $order,
            'flash'         => is_array($flash) ? $flash : null,
            'uangDiterima'  => $uangDiterima,
            'belumBayarCnt' => (int) ($ringkas['belum_bayar'] ?? 0),
        ]);
    }

    /**
     * Menampilkan Halaman Profil Akun Kasir
     */
    public function profil(): void
    {
        // Guard autentikasi: wajib login dengan role 'kasir' atau 'admin'
        $staf = wajib_staf(['kasir', 'admin']);
        if (empty($staf)) {
            return;
        }

        view('kasir/profil', [
            'user' => $staf,
        ]);
    }

    /**
     * Menampilkan halaman Stok Kasir.
     */
    public function stok(): void
    {
        $this->tampilkanStok(false);
    }

    public function stokOwner(): void
    {
        $this->tampilkanStok(true);
    }

    private function tampilkanStok(bool $untukOwner): void
    {
        $staf = wajib_staf($untukOwner ? ['admin'] : ['kasir', 'admin']);
        if (empty($staf)) {
            return;
        }

        $stok = array_map(static fn (array $m): array => [
            'nama_menu'    => $m['name'],
            'harga'        => $m['price'],
            'stok_efektif' => $m['stock'],
            'stok_jadi'    => $m['finished_stock'],
            'gambar'       => $m['image'],
        ], MenuModel::allForApi());

        view('kasir/stok', [
            'user' => $staf,
            'stok' => $stok,
            'untukOwner' => $untukOwner,
        ]);
    }
}
