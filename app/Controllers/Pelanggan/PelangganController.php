<?php
require_once APP_ROOT . '/app/Helpers/QrSvg.php';
require_once APP_ROOT . '/app/Services/PembayaranService.php';
require_once APP_ROOT . '/app/Services/CheckoutService.php';
require_once APP_ROOT . '/app/Services/GeofenceService.php';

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

    /** Daftar id pesanan pelanggan di session, terbaru di depan (lihat CheckoutService::pesananSayaIds()). */
    private function myOrderIds(): array
    {
        return CheckoutService::pesananSayaIds();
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
        if (!$this->wajibLokasiGate()) {
            return;
        }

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
        if (!$this->wajibLokasiGate()) {
            return;
        }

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
        if (!$this->wajibLokasiGate()) {
            return;
        }

        view('pelanggan/public/cart', [
            'custOptions' => require APP_ROOT . '/app/Models/customization-options.php', // pop-up ubah minuman
            'tableNumber' => $this->tableNumber(),
        ]);
    }

    /**
     * Checkout. GET: form (ringkasan diisi checkout.js dari keranjang).
     * Pesanan dikirim checkout.js lewat API POST /api/pelanggan/pemesanan.php (PemesananController::store).
     * POST ke halaman ini tetap didukung sebagai cadangan (tanpa JavaScript); logikanya sama persis
     * karena keduanya memakai CheckoutService::proses():
     *   - berhasil (atau token form sudah pernah berhasil): redirect ke halaman pembayaran.
     *   - gagal: tampilkan form lagi beserta pesan error, keranjang tidak dikosongkan.
     */
    public function checkout(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' && !$this->wajibLokasiGate()) {
            return;
        }

        $old    = ['nama' => '', 'email' => '', 'metode' => 'qris', 'catatan' => ''];
        $errors = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $this->meja) {
            $hasil = (new CheckoutService($this->pembayaranService))->proses($_POST, $this->meja);
            if ($hasil['id'] !== null) {
                $this->redirectTo(url('pembayaran', ['id' => $hasil['id'], 't' => tok($hasil['id'])]));
                return;
            }
            if ($hasil['status'] === 429) {
                http_response_code(429);
            }
            $old    = $hasil['old'];
            $errors = $hasil['errors'];
        }

        view('pelanggan/public/checkout', [
            'tableNumber'     => $this->tableNumber(),
            'hasTable'        => $this->meja !== null,
            'old'             => $old,
            'errors'          => $errors,
            'metodeList'      => PemesananModel::METODE,
            'taxRate'         => PemesananModel::TAX_RATE,
            'noteMax'         => PemesananModel::NOTE_MAX,
            'csrfToken'       => csrf_token(),
            'pemesananApiUrl' => BASE_URL . '/api/pelanggan/pemesanan.php',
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
            CheckoutService::ingatPesanan($id);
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

        if ($order && (string) ($order['status_pemesanan'] ?? '') === 'menunggu_pembayaran') {
            $resHabis = $this->batalkanJikaStokHabis($order);
            if ($resHabis['dibatalkan']) {
                unset($_SESSION['pesanan_baru']);
                $this->redirectTo(url('status', ['id' => $id, 't' => tok($id), 'alasan' => 'stok_habis']));
                return;
            }
            $order = $resHabis['order'];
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
            CheckoutService::ingatPesanan((int) $order['id']);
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
            'stokHabis'    => (($_GET['alasan'] ?? '') === 'stok_habis'),
        ]);
    }

    /**
     * Cek ketersediaan stok jadi & bahan untuk pesanan menunggu_pembayaran;
     * bila habis, batalkan otomatis (termasuk /cancel ke Midtrans bila QRIS).
     *
     * @return array{order:array, dibatalkan:bool}
     */
    private function batalkanJikaStokHabis(array $order): array
    {
        $id = (int) ($order['id'] ?? 0);
        if ($id <= 0 || (string) ($order['status_pemesanan'] ?? '') !== 'menunggu_pembayaran') {
            return ['order' => $order, 'dibatalkan' => false];
        }

        $cek = PemesananModel::cekKetersediaanStokPesanan($id);
        if ($cek['tersedia']) {
            return ['order' => $order, 'dibatalkan' => false];
        }

        $service = $this->pembayaranService ??= new PembayaranService();
        $hasil   = PemesananModel::ubahStatus($id, 'batal', null, $service);
        $updated = PemesananModel::find($id) ?? $order;

        return [
            'order'      => $updated,
            'dibatalkan' => ($hasil === 'ok' || (string) ($updated['status_pemesanan'] ?? '') === 'batal'),
        ];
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

        $dibatalkanStokHabis = false;
        if ((string) ($order['status_pemesanan'] ?? '') === 'menunggu_pembayaran') {
            $resHabis = $this->batalkanJikaStokHabis($order);
            $order = $resHabis['order'];
            $dibatalkanStokHabis = $resHabis['dibatalkan'];
        }

        $statusView = PemesananModel::statusView($order);
        $data = [
            'id'          => $id,
            'nomor'       => (string) $order['number'],
            'status'      => (string) $order['status_pemesanan'],
            'label'       => (string) $statusView['title'],
            'lunas'       => PemesananModel::isPaid($order),
            'metode'      => (string) ($order['metode_pembayaran'] ?? ''),
            'kedaluwarsa' => (string) ($order['deadline'] ?? ''),
            'diperbarui'  => (string) ($order['diperbarui_pada'] ?? $order['waktu_pemesanan'] ?? ''),
            'stok_habis'  => $dibatalkanStokHabis,
        ];
        if ($dibatalkanStokHabis) {
            $data['pesan'] = 'Maaf, stok menu atau bahan yang Anda pesan baru saja habis. Silakan pesan menu lain.';
        }

        http_response_code(200);
        echo json_encode([
            'ok'   => true,
            'data' => $data,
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
        if (!$this->wajibLokasiGate()) {
            return;
        }

        $scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host      = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $originUrl = $scheme . '://' . $host . BASE_URL;

        view('pelanggan/public/qr', [
            'tables'      => MejaModel::all(),
            'tableNumber' => $this->tableNumber(),
            'originUrl'   => $originUrl,
        ]);
    }

    /**
     * Halaman verifikasi lokasi pelanggan (Geofence Gate).
     * Memakai view resmi Front-End bila tersedia, atau fallback HTML minimal sampai view siap.
     */
    public function lokasiGate(): void
    {
        if (GeofenceService::sesiValid()) {
            $this->redirectTo(GeofenceService::ambilRedirectTujuan());
            return;
        }

        $lokasi      = LokasiCafeModel::aktif();
        $redirectUrl = GeofenceService::ambilRedirectTujuan();
        $lokasiApi   = BASE_URL . '/api/pelanggan/lokasi.php';
        $tableNumber = $this->tableNumber();

        if (is_file(APP_ROOT . '/app/Views/pelanggan/public/lokasi_gate.php')) {
            view('pelanggan/public/lokasi_gate', [
                'lokasi'       => $lokasi,
                'redirectUrl'  => $redirectUrl,
                'lokasiApiUrl' => $lokasiApi,
                'tableNumber'  => $tableNumber,
            ]);
            return;
        }

        $this->renderLokasiGateFallback($lokasi, $redirectUrl, $lokasiApi, $tableNumber);
    }

    /** Pastikan sesi pelanggan terverifikasi dalam radius kafe sebelum membuka halaman pemesanan. */
    private function wajibLokasiGate(): bool
    {
        if (GeofenceService::sesiValid()) {
            return true;
        }

        GeofenceService::simpanRedirectTujuan($_SERVER['REQUEST_URI'] ?? null);
        $this->redirectTo(url('lokasi-gate'));
        return false;
    }

    private function renderLokasiGateFallback(
        array $lokasi,
        string $redirectUrl,
        string $lokasiApi,
        ?string $tableNumber
    ): void {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
        }
        $nama   = e($lokasi['nama_lokasi']);
        $radius = e((string) round((float) $lokasi['radius_meter']));
        $apiJs  = json_encode($lokasiApi, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
        $redJs  = json_encode($redirectUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
        $mejaHtml = $tableNumber !== null ? '<p>Meja: <strong>' . e($tableNumber) . '</strong></p>' : '';

        $faviconUrl = e(asset('images/favicon.svg'));

        echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/svg+xml" href="{$faviconUrl}">
<title>Verifikasi Lokasi — QuickBrew</title>
</head>
<body style="font-family:sans-serif;max-width:460px;margin:48px auto;padding:0 16px;">
<h1>Verifikasi Lokasi Kafe</h1>
{$mejaHtml}
<p>Pemesanan di <strong>{$nama}</strong> hanya tersedia dalam radius <strong>{$radius} meter</strong>.</p>
<p id="status">Meminta izin akses lokasi (GPS)...</p>
<button type="button" id="retry" style="padding:10px 16px;cursor:pointer;">Cek Ulang Lokasi</button>
<script>
(function(){
  var apiUrl = {$apiJs};
  var fallbackRedirect = {$redJs};
  var statusEl = document.getElementById('status');
  var retryBtn = document.getElementById('retry');
  function cek(){
    if (!navigator.geolocation) {
      statusEl.textContent = 'Browser tidak mendukung Geolocation.';
      return;
    }
    statusEl.textContent = 'Memeriksa posisi Anda...';
    navigator.geolocation.getCurrentPosition(function(pos){
      fetch(apiUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type':'application/json','Accept':'application/json'},
        body: JSON.stringify({latitude: pos.coords.latitude, longitude: pos.coords.longitude})
      }).then(function(r){ return r.json(); }).then(function(body){
        if (body && body.success) {
          window.location.replace((body.data && body.data.redirect) || fallbackRedirect);
          return;
        }
        statusEl.textContent = (body && body.message) || 'Lokasi di luar jangkauan kafe.';
      }).catch(function(){
        statusEl.textContent = 'Gagal memverifikasi lokasi ke server.';
      });
    }, function(){
      statusEl.textContent = 'Izin lokasi ditolak. Aktifkan GPS browser lalu tekan Cek Ulang Lokasi.';
    }, {enableHighAccuracy:true, timeout:15000, maximumAge:0});
  }
  retryBtn.addEventListener('click', cek);
  cek();
})();
</script>
</body>
</html>
HTML;
    }
}
