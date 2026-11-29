<?php
require_once APP_ROOT . '/app/Helpers/QrSvg.php';
require_once APP_ROOT . '/app/Services/PembayaranService.php';

/**
 * Controller halaman pelanggan: beranda, menu, keranjang, checkout, pembayaran, status pesanan, QR meja.
 */
final class PelangganController
{
    /** Interval minimal sinkronisasi status QRIS ke Midtrans per sesi (detik). */
    private const QRIS_SYNC_THROTTLE_SECONDS = 5;

    /** Meja aktif (dari QR ?meja=<kode_qr>, disimpan di session). */
    private ?array $meja;

    private ?PembayaranService $pembayaranService;

    /** @var callable|null */
    private $redirector;

    public function __construct(?PembayaranService $pembayaranService = null, ?callable $redirector = null)
    {
        $this->pembayaranService = $pembayaranService;
        $this->redirector        = $redirector;

        if (isset($_GET['meja'])) {
            $raw = trim((string) $_GET['meja']);
            if ($raw === '' || strcasecmp($raw, 'reset') === 0) {
                unset($_SESSION['meja']);
            } else {
                $meja = MejaModel::findByKode($raw);
                if ($meja) {
                    $_SESSION['meja'] = $meja;
                }
            }
        }
        $this->meja = $_SESSION['meja'] ?? null;
    }

    private function tableNumber(): ?string
    {
        return $this->meja['no_meja'] ?? null;
    }

    /** Ambil pesanan dari ?id=&t= (token tok() mencegah membuka pesanan orang lain); null bila tidak cocok. */
    private function orderFromRequest(): ?array
    {
        $id    = (int) ($_GET['id'] ?? 0);
        $token = (string) ($_GET['t'] ?? '');
        return ($id > 0 && hash_equals(tok($id), $token)) ? PemesananModel::find($id) : null;
    }

    /** Jumlah maksimal pesanan yang diingat session (kartu "Pesanan Saya"). */
    private const MY_ORDERS_MAX = 5;

    /**
     * Daftar id pesanan pelanggan di session, terbaru di depan. Sesi lama yang baru punya
     * 'pesanan_terakhir' (sebelum daftar ini ada) ikut dimasukkan agar pesanannya tidak hilang.
     * @return int[]
     */
    private function myOrderIds(): array
    {
        $ids = array_map('intval', is_array($_SESSION['pesanan_saya'] ?? null) ? $_SESSION['pesanan_saya'] : []);
        $last = (int) ($_SESSION['pesanan_terakhir'] ?? 0);
        if ($last > 0 && !in_array($last, $ids, true)) array_unshift($ids, $last);
        return array_slice(array_values(array_filter($ids, static fn (int $id): bool => $id > 0)), 0, self::MY_ORDERS_MAX);
    }

    /**
     * Ingat pesanan di session agar bisa dibuka lagi dari kartu "Pesanan Saya" (Beranda & Menu).
     * Pesanan sebelumnya TIDAK tertimpa: disimpan sebagai daftar (maks. MY_ORDERS_MAX, terbaru di depan).
     */
    private function rememberOrder(int $id): void
    {
        $ids = array_values(array_diff($this->myOrderIds(), [$id]));
        array_unshift($ids, $id);
        $_SESSION['pesanan_saya']     = array_slice($ids, 0, self::MY_ORDERS_MAX);
        $_SESSION['pesanan_terakhir'] = $id;
    }

    /** Tautan halaman Status Pesanan untuk sebuah pesanan. */
    private function statusUrl(int $id): string
    {
        return url('status', ['id' => $id, 't' => tok($id)]);
    }

    /** Redirect lewat $redirector (dipakai tests/pembayaran_test.php) atau redirect() biasa. */
    private function redirectTo(string $url): void
    {
        if ($this->redirector !== null) {
            ($this->redirector)($url);
            return;
        }
        redirect($url);
    }

    /**
     * Data kartu "Pesanan Saya" (Beranda & Menu) untuk semua pesanan di session, terbaru di depan.
     * Tiap item: id, number (#A0017), url (Status), paymentUrl, statusLabel, unpaid (belum dibayar & belum batal).
     * Bila database tidak dapat diakses: kartu tetap tampil dari id saja (tanpa label status, unpaid = false).
     */
    private function myOrders(): array
    {
        $orders = [];
        foreach ($this->myOrderIds() as $id) {
            $item = [
                'id'          => $id,
                'number'      => PemesananModel::displayNumber($id),
                'url'         => $this->statusUrl($id),
                'paymentUrl'  => url('pembayaran', ['id' => $id, 't' => tok($id)]),
                'statusLabel' => '',
                'unpaid'      => false,
            ];
            try {
                $order = PemesananModel::find($id);
                if (!$order) continue; // pesanan sudah tidak ada di database
                $status = (string) $order['status_pemesanan'];
                $item['statusLabel'] = PemesananModel::STATUS_LABEL[$status] ?? '';
                $item['unpaid']      = !PemesananModel::isPaid($order) && $status !== 'batal';
            } catch (Throwable $e) {
                error_log(sprintf('[QuickBrew Pesanan Saya] id=%d gagal dibaca: %s', $id, $e->getMessage()));
            }
            $orders[] = $item;
        }
        return $orders;
    }

    public function home(): void
    {
        view('pelanggan/public/index', [
            'favorites'   => MenuModel::favorites(6),
            'tableNumber' => $this->tableNumber(),
            'orders'      => $this->myOrders(),
        ]);
    }

    /**
     * Halaman Menu: hanya kerangka halaman. Daftar menu & kategori dimuat menu.js dari API
     * GET /api/menu.php (MenuController). Opsi kustomisasi belum ada di API -> tetap dari file.
     */
    public function menu(): void
    {
        // Ikon kategori yang tersedia (icon-cat-<slug>.svg); kategori tanpa ikon memakai ikon "all"
        $categoryIcons = array_map(
            static fn (string $file): string => substr(basename($file, '.svg'), strlen('icon-cat-')),
            glob(APP_ROOT . '/public/assets/images/icons/icon-cat-*.svg') ?: []
        );

        $orders = $this->myOrders();

        view('pelanggan/public/menu', [
            'menuApiUrl'    => BASE_URL . '/api/pelanggan/menu.php',
            'categoryIcons' => $categoryIcons,
            'custOptions'   => require APP_ROOT . '/app/Models/customization-options.php',
            'tableNumber'   => $this->tableNumber(),
            'orders'        => $orders, // kartu "Pesanan Saya" setelah keranjang dikosongkan
            // popup "pesanan belum dibayar" saat menambah menu
            'unpaidOrders'  => array_values(array_filter($orders, static fn (array $o): bool => $o['unpaid'])),
        ]);
    }

    public function cart(): void
    {
        view('pelanggan/public/cart', [
            'custOptions' => require APP_ROOT . '/app/Models/customization-options.php', // pop-up ubah minuman
            'tableNumber' => $this->tableNumber(),
        ]);
    }

    /**
     * Catat nonce idempotensi (maksimal 20 entri terbaru), rotasi csrf_token,
     * lalu alihkan pelanggan ke halaman pembayaran pesanan yang baru dibuat.
     */
    private function selesaikanCheckoutBerhasil(string $tokenForm, int $id): void
    {
        $_SESSION['pesanan_baru'] = $id; // halaman Pembayaran mengosongkan keranjang satu kali
        if ($tokenForm !== '') {
            if (!isset($_SESSION['checkout_idempotensi']) || !is_array($_SESSION['checkout_idempotensi'])) {
                $_SESSION['checkout_idempotensi'] = [];
            }
            $_SESSION['checkout_idempotensi'][$tokenForm] = $id;
            if (count($_SESSION['checkout_idempotensi']) > 20) {
                $_SESSION['checkout_idempotensi'] = array_slice($_SESSION['checkout_idempotensi'], -20, 20, true);
            }
        }
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $this->redirectTo(url('pembayaran', ['id' => $id, 't' => tok($id)]));
    }

    /**
     * Checkout. GET: form (ringkasan diisi checkout.js dari keranjang).
     * POST: validasi, hitung ulang harga & stok di server, simpan pesanan, lalu:
     *   - Tunai: langsung redirect ke halaman pembayaran (tanpa memanggil Midtrans).
     *   - QRIS : panggil Core API Midtrans di luar transaksi DB; jika gagal -> tandai pesanan 'batal'
     *            dan pembayaran 'failure', tampilkan pesan error tanpa mengosongkan keranjang.
     */
    public function checkout(): void
    {
        $old    = ['nama' => '', 'email' => '', 'metode' => 'qris', 'catatan' => ''];
        $errors = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $this->meja) {
            $old = [
                'nama'    => trim((string) ($_POST['nama'] ?? '')),
                'email'   => trim((string) ($_POST['email'] ?? '')),
                'metode'  => (string) ($_POST['metode'] ?? ''),
                'catatan' => trim((string) ($_POST['catatan'] ?? '')),
            ];

            $tokenForm = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';

            // Idempotensi: jika token form sudah pernah berhasil membuat pesanan, alihkan ke pesanan tersebut
            if ($tokenForm !== '' && isset($_SESSION['checkout_idempotensi'][$tokenForm])) {
                $idLama = (int) $_SESSION['checkout_idempotensi'][$tokenForm];
                if ($idLama > 0) {
                    $this->redirectTo(url('pembayaran', ['id' => $idLama, 't' => tok($idLama)]));
                    return;
                }
            }

            // Pembatasan laju: default 10 percobaan per 10 menit (600 detik) per IP klien
            $maksCheckout = max(1, (int) env('CHECKOUT_RATE_MAX', '10'));
            if (!batasi_laju('checkout:' . ip_klien(), $maksCheckout, 600)) {
                http_response_code(429);
                $errors['form'] = 'Terlalu banyak percobaan pemesanan. Silakan tunggu beberapa menit lalu coba lagi.';
            } else {
                if (!csrf_check($tokenForm)) {
                    $errors['form'] = 'Sesi formulir sudah kedaluwarsa. Silakan coba lagi.';
                }
                if ($old['nama'] === '' || text_length($old['nama']) > 100) {
                    $errors['nama'] = 'Nama wajib diisi (maksimal 100 karakter).';
                }
                if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || text_length($old['email']) > 150) {
                    $errors['email'] = 'Masukkan alamat email yang valid.';
                }
                if (!isset(PemesananModel::METODE[$old['metode']])) {
                    $errors['metode'] = 'Pilih metode pembayaran.';
                }
                if (text_length($old['catatan']) > PemesananModel::NOTE_MAX) {
                    $errors['catatan'] = 'Catatan maksimal ' . PemesananModel::NOTE_MAX . ' karakter.';
                }
            }

            // Aturan: pesanan sebelumnya di sesi ini harus dibayar dulu sebelum membuat pesanan baru
            if (!$errors) {
                $unpaid = array_filter($this->myOrders(), static fn (array $o): bool => $o['unpaid']);
                if ($unpaid) {
                    $errors['form'] = 'Pesanan ' . implode(', ', array_column($unpaid, 'number'))
                        . ' belum dibayar. Selesaikan pembayarannya terlebih dahulu sebelum membuat pesanan baru.';
                }
            }

            if (!$errors) {
                $priced = PemesananModel::price(json_decode((string) ($_POST['items'] ?? ''), true));
                if ($priced['error'] !== null) {
                    $errors['form'] = $priced['error'];
                } else {
                    $id = PemesananModel::create([
                        'meja_id' => (int) $this->meja['id'],
                        'nama'    => $old['nama'],
                        'email'   => $old['email'],
                        'catatan' => $old['catatan'] !== '' ? $old['catatan'] : null,
                        'metode'  => $old['metode'],
                        'total'   => $priced['total'],
                        'lines'   => $priced['lines'],
                    ]);
                    $this->rememberOrder($id); // kartu "Pesanan Saya" di Beranda

                    if ($old['metode'] === 'tunai') {
                        $this->selesaikanCheckoutBerhasil($tokenForm, $id);
                        return;
                    }

                    // Metode QRIS: panggil Midtrans Core API di luar transaksi database
                    try {
                        $service = $this->pembayaranService ??= new PembayaranService();
                        $qris    = $service->buatQris([
                            'id'              => $id,
                            'nama_pelanggan'  => $old['nama'],
                            'email_pelanggan' => $old['email'],
                            'total_harga'     => $priced['total'],
                            'pajak'           => $priced['tax'],
                        ], $priced['lines']);

                        $qrisJson = (string) json_encode([
                            'qr_string' => $qris['qr_string'],
                            'qr_url'    => $qris['qr_url'] ?? '',
                        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                        PemesananModel::simpanQris($id, $qris['midtrans_order_id'], $qrisJson);

                        $this->selesaikanCheckoutBerhasil($tokenForm, $id);
                        return;
                    } catch (Throwable $e) {
                        try {
                            PemesananModel::tandaiGagalQris($id);
                        } catch (Throwable $dbErr) {
                            error_log(sprintf('[QuickBrew Checkout QRIS] Gagal menandai batal pemesanan_id=%d: %s', $id, $dbErr->getMessage()));
                        }
                        error_log(sprintf('[QuickBrew Checkout QRIS] pemesanan_id=%d gagal: %s', $id, $e->getMessage()));
                        $errors['form'] = 'Pembayaran QRIS sedang bermasalah, coba lagi atau pilih Tunai';
                    }
                }
            }
        }

        view('pelanggan/public/checkout', [
            'tableNumber' => $this->tableNumber(),
            'hasTable'    => $this->meja !== null,
            'old'         => $old,
            'errors'      => $errors,
            'metodeList'  => PemesananModel::METODE,
            'taxRate'     => PemesananModel::TAX_RATE,
            'noteMax'     => PemesananModel::NOTE_MAX,
            'csrfToken'   => csrf_token(),
        ]);
    }

    /**
     * Halaman Pembayaran setelah Checkout: ?page=pembayaran&id=<id>&t=<tok(id)>
     * (token mencegah membuka pesanan orang lain). Tampilan berbeda untuk QRIS & Tunai.
     * Selama menunggu pembayaran QRIS, halaman ini menjalankan sinkron() ber-throttle sebagai
     * cadangan bila notifikasi webhook belum diterima. Tombol bawah membuka halaman Status Pesanan;
     * bila pesanan SUDAH dibayar/maju/batal saat halaman dibuka, langsung berpindah ke Status Pesanan
     * (pelunasan yang baru terjadi lewat sinkron() di request ini tetap menampilkan "Pembayaran Diterima").
     */
    public function pembayaran(): void
    {
        $order = $this->orderFromRequest();
        $id    = $order ? (int) $order['id'] : 0;

        if (!$order) {
            http_response_code(404);
        } else {
            $this->rememberOrder($id);
            if (PemesananModel::isPaid($order) || $order['status_pemesanan'] === 'batal') {
                unset($_SESSION['pesanan_baru']);
                $this->redirectTo($this->statusUrl($id));
                return;
            }
        }

        // Simulasi pembayaran demo: aktif HANYA bila ENABLE_PAYMENT_SIMULATION=true DAN MIDTRANS_PROD=false
        $simulasiAktif = $order !== null && $this->simulasiAktif();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['simulasi_bayar'])) {
            if (!$simulasiAktif) {
                // Tolak tanpa mengubah status pesanan apa pun
                http_response_code(403);
                error_log(sprintf('[SIMULASI DITOLAK] pemesanan_id=%d: simulasi pembayaran tidak aktif', $id));
            } elseif (
                (string) $order['metode_pembayaran'] === 'qris'
                && (string) $order['status_pemesanan'] === 'menunggu_pembayaran'
            ) {
                try {
                    $this->pembayaranService->simulasiQrisSandbox($id);
                } catch (Throwable $e) {
                    error_log(sprintf('[SIMULASI] pemesanan_id=%d gagal: %s', $id, $e->getMessage()));
                }

                $targetUrl = url('pembayaran', ['id' => $id, 't' => tok($id)]);
                if ($this->redirector !== null) {
                    ($this->redirector)($targetUrl);
                    return;
                }
                redirect($targetUrl);
            }
        }

        // Cadangan webhook: sinkronkan status QRIS maksimal sekali per 5 detik per sesi
        if (
            $order
            && (string) $order['metode_pembayaran'] === 'qris'
            && (string) $order['status_pemesanan'] === 'menunggu_pembayaran'
            && !empty($order['midtrans_order_id'])
        ) {
            $now    = time();
            $lastAt = (int) ($_SESSION['qris_sync_last_at'] ?? 0);
            if (($now - $lastAt) >= self::QRIS_SYNC_THROTTLE_SECONDS) {
                $_SESSION['qris_sync_last_at'] = $now;
                try {
                    $service    = $this->pembayaranService ??= new PembayaranService();
                    $syncStatus = $service->sinkron((string) $order['midtrans_order_id']);
                    if ($syncStatus !== null) {
                        $order = PemesananModel::find($id);
                    }
                } catch (Throwable $e) {
                    error_log(sprintf('[QuickBrew Sinkron QRIS] pemesanan_id=%d gagal: %s', $id, $e->getMessage()));
                }
            }
        }

        // Siapkan SVG inline & data URI dari qr_string; bila gagal, gunakan qr_url sebagai cadangan <img>
        $qrSvg          = null;
        $qrImgSrc       = null;
        $qrDownloadHref = null;
        $qrDownloadName = null;

        if ($order && (string) $order['metode_pembayaran'] === 'qris') {
            $rawQris  = trim((string) ($order['qris_data'] ?? ''));
            $qrString = '';
            $qrUrl    = '';

            if ($rawQris !== '') {
                $decoded = json_decode($rawQris, true);
                if (is_array($decoded)) {
                    $qrString = trim((string) ($decoded['qr_string'] ?? ''));
                    $qrUrl    = trim((string) ($decoded['qr_url'] ?? ''));
                } else {
                    $qrString = $rawQris;
                }
            }

            $nomorFile = ltrim((string) $order['number'], '#');

            if ($qrString !== '') {
                try {
                    $rawSvg  = QrSvg::svg($qrString);
                    $altText = e('Kode QRIS untuk membayar ' . format_rupiah($order['total_harga']));
                    $qrSvg   = preg_replace(
                        '/^<svg\b([^>]*)\baria-label="QR Code"/',
                        '<svg class="pay-qr"$1aria-label="' . $altText . '"',
                        $rawSvg,
                        1
                    );
                    $qrDownloadHref = QrSvg::dataUri($qrString);
                    $qrDownloadName = 'qris-quickbrew-' . $nomorFile . '.svg';
                } catch (Throwable $e) {
                    error_log(sprintf('[QuickBrew QR SVG] pemesanan_id=%d gagal merender SVG: %s', $id, $e->getMessage()));
                    $qrSvg = null;
                }
            }

            if ($qrSvg === null && $qrUrl !== '' && preg_match('#^https?://#i', $qrUrl)) {
                $qrImgSrc       = $qrUrl;
                $qrDownloadHref = $qrUrl;
                $qrDownloadName = 'qris-quickbrew-' . $nomorFile . '.png';
            }
        }

        $justOrdered = $order && ($_SESSION['pesanan_baru'] ?? null) === $id;
        unset($_SESSION['pesanan_baru']);

        view('pelanggan/public/pembayaran', [
            'order'          => $order,
            'justOrdered'    => $justOrdered,
            'statusUrl'      => $order ? $this->statusUrl($id) : url('menu'), // tombol bawah -> Status Pesanan
            'tableNumber'    => $this->tableNumber(),
            'paymentLabel'   => PemesananModel::PAYMENT_LABEL,
            'qrSvg'          => $qrSvg,
            'qrImgSrc'       => $qrImgSrc,
            'qrDownloadHref' => $qrDownloadHref,
            'qrDownloadName' => $qrDownloadName,
            'simulasiAktif'  => $simulasiAktif,
        ]);
    }

    /**
     * Halaman Status Pesanan: ?page=status&id=<id>&t=<tok(id)>
     * Stepper 4 langkah + ringkasan; tombol bawah sesuai keadaan (bayar / muat ulang / ke beranda).
     */
    public function status(): void
    {
        $order = $this->orderFromRequest();
        if (!$order) {
            http_response_code(404);
        } else {
            $this->rememberOrder((int) $order['id']);
        }
        $id = $order ? (int) $order['id'] : 0;

        view('pelanggan/public/status', [
            'order'        => $order,
            'view'         => $order ? PemesananModel::statusView($order) : null,
            'statusUrl'    => $order ? $this->statusUrl($id) : url('menu'),
            'paymentUrl'   => $order ? url('pembayaran', ['id' => $id, 't' => tok($id)]) : url('menu'),
            'estimate'     => PemesananModel::ESTIMATE_TEXT,
            'tableNumber'  => $this->tableNumber(),
            'statusApiUrl' => BASE_URL . '/api/pelanggan/status.php', // dipolling status.js
        ]);
    }

    /**
     * Endpoint JSON polling status pesanan: ?page=status-json&id=<id>&t=<tok(id)>
     *   - Header: Content-Type: application/json; charset=utf-8 & Cache-Control: no-store
     *   - Pembatasan laju: 30 permintaan / 60 detik per (IP + ID pesanan) -> HTTP 429 JSON
     *   - Validasi id + tok(id) -> HTTP 404 JSON bila tidak valid / tidak ditemukan
     *   - Untuk QRIS menunggu_pembayaran, panggil sinkron() dengan throttle sesi 5 detik di dalam try/catch
     */
    public function statusJson(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }

        $id = max(0, (int) ($_GET['id'] ?? 0));
        $kunciRate = 'status_json:' . ip_klien() . ':' . $id;

        if (!batasi_laju($kunciRate, 30, 60)) {
            http_response_code(429);
            echo json_encode([
                'ok'    => false,
                'error' => 'Terlalu banyak permintaan. Silakan coba lagi sebentar.',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            return;
        }

        $order = $this->orderFromRequest();
        if (!$order) {
            http_response_code(404);
            echo json_encode([
                'ok'    => false,
                'error' => 'Pesanan tidak ditemukan.',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            return;
        }

        $id = (int) $order['id'];

        // Sinkronisasi cadangan Midtrans untuk QRIS menunggu_pembayaran (throttle sesi 5 detik)
        if (
            (string) ($order['metode_pembayaran'] ?? '') === 'qris'
            && (string) $order['status_pemesanan'] === 'menunggu_pembayaran'
            && !empty($order['midtrans_order_id'])
        ) {
            $lastSync = (int) ($_SESSION['qris_sync_last_at'] ?? 0);
            $now      = time();

            if (($now - $lastSync) >= self::QRIS_SYNC_THROTTLE_SECONDS) {
                $_SESSION['qris_sync_last_at'] = $now;
                try {
                    ($this->pembayaranService ??= new PembayaranService())->sinkron((string) $order['midtrans_order_id']);
                    $order = PemesananModel::find($id) ?? $order;
                } catch (Throwable $e) {
                    error_log(sprintf(
                        '[QuickBrew StatusJSON] Sinkronisasi QRIS gagal untuk pemesanan_id=%d: %s',
                        $id,
                        $e->getMessage()
                    ));
                }
            }
        }

        $statusView = PemesananModel::statusView($order);
        http_response_code(200);
        echo json_encode([
            'ok'   => true,
            'data' => [
                'id'          => $id,
                'nomor'       => (string) $order['number'],
                'status'      => (string) $order['status_pemesanan'],
                'label'       => (string) $statusView['title'],
                'lunas'       => PemesananModel::isPaid($order),
                'metode'      => (string) ($order['metode_pembayaran'] ?? ''),
                'kedaluwarsa' => (string) ($order['deadline'] ?? ''),
                'diperbarui'  => (string) ($order['diperbarui_pada'] ?? $order['waktu_pemesanan'] ?? ''),
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Simulasi pembayaran demo diizinkan bila flag config aktif, bukan Production,
     * dan PembayaranService juga mengonfirmasi (pemeriksaan berlapis).
     */
    private function simulasiAktif(): bool
    {
        if (!ENABLE_PAYMENT_SIMULATION || MIDTRANS_PROD) {
            return false;
        }
        try {
            return ($this->pembayaranService ??= new PembayaranService())->simulasiAktif();
        } catch (Throwable $e) {
            error_log('[SIMULASI] Gagal memeriksa status simulasi: ' . $e->getMessage());
            return false;
        }
    }

    public function qr(): void
    {
        $scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host      = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $originUrl = $scheme . '://' . $host . BASE_URL;

        view('pelanggan/public/qr', [
            'tables'      => MejaModel::all(),
            'tableNumber' => $this->tableNumber(),
            'originUrl'   => $originUrl,
        ]);
    }
}
