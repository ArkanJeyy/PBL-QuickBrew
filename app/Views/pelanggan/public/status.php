<?php
/**
 * Halaman Status Pesanan (data dari database). Kartu status + stepper 4 langkah + ringkasan pesanan.
 * Tampilan awal dirender server; status.js lalu memanggil API GET /api/pelanggan/status.php berkala
 * (selama belum selesai/batal) dan memperbarui kartu, stepper, estimasi, serta tombol tanpa memuat ulang.
 * Variabel dari PelangganController::status():
 *   $order       array|null  Hasil PemesananModel::find(); null bila id/token tidak cocok
 *   $view        array|null  PemesananModel::statusView(): state (unpaid|progress|done|cancel), title, desc, steps
 *   $statusUrl   string      URL halaman ini (tombol "Perbarui Status" = muat ulang)
 *   $paymentUrl  string      URL halaman Pembayaran (tombol "Selesaikan Pembayaran")
 *   $estimate    string      Teks estimasi, mis. "10 - 15 menit"
 *   $tableNumber string|null Nomor meja dari QR
 *   $statusApiUrl string     URL API status pesanan (mis. /public/api/pelanggan/status.php)
 */
require_once __DIR__ . '/../component/status-stepper.php';
require_once __DIR__ . '/../component/order-summary.php';

$invoiceReady = ($order['status_pembayaran'] ?? '') === 'paid';
$showInvoice  = $invoiceReady && ($_GET['invoice'] ?? '') === '1';
$invoiceUrl   = $order ? url('status', ['id' => (int) $order['id'], 't' => tok((int) $order['id']), 'invoice' => 1]) : '';

$pageTitle       = ($showInvoice ? 'Invoice' : 'Status Pesanan') . ' - ' . APP_NAME;
$pageStyles      = ['cart', 'checkout', 'status'];
$pageScripts     = $showInvoice ? [] : ['status'];
$pageClass       = 'page--checkout page--status';
$withBrandHeader = false;
$withBottomBar   = false;

$headerTitle = $showInvoice ? 'Invoice' : 'Status Pesanan';
$backUrl     = $showInvoice ? $statusUrl : url();
$backLabel   = $showInvoice ? 'Kembali ke status pesanan' : 'Kembali ke beranda';

$state = $view['state'] ?? '';

require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../component/cart-header.php';
?>

  <main class="checkout-main main-panel<?= $showInvoice ? '' : ' status-main' ?><?= $invoiceReady && !$showInvoice ? ' status-main--paid' : '' ?>"<?php if ($order && !$showInvoice): ?>
        data-status-api="<?= e($statusApiUrl . '?' . http_build_query(['id' => (int) $order['id'], 't' => tok((int) $order['id'])])) ?>"
        data-status-state="<?= e($state) ?>"<?php endif; ?>>
<?php if (!$order): ?>
    <section class="checkout-card checkout-notice">
      <h2 class="checkout-card__title">Pesanan tidak ditemukan</h2>
      <p class="checkout-notice__text">Tautan pesanan tidak valid atau sudah tidak berlaku.</p>
      <a class="btn btn--block" href="<?= e(url('menu')) ?>">Kembali ke Menu</a>
    </section>
<?php elseif ($showInvoice): ?>
    <section class="checkout-card" aria-labelledby="invoice-title">
      <h2 class="checkout-card__title checkout-card__title--ruled" id="invoice-title">Invoice <?= e($order['number']) ?></h2>
      <dl class="pay-info">
        <div><dt>Status pembayaran</dt><dd><span class="pay-badge pay-badge--paid">Lunas</span></dd></div>
        <div><dt>Metode pembayaran</dt><dd><?= e($order['metode_pembayaran'] === 'qris' ? 'QRIS' : 'Tunai') ?></dd></div>
        <div><dt>Nomor meja</dt><dd><?= e($order['no_meja']) ?></dd></div>
<?php if (!empty($order['nama_pelanggan'])): ?>
        <div><dt>Nama pemesan</dt><dd><?= e($order['nama_pelanggan']) ?></dd></div>
<?php endif; ?>
<?php if (!empty($order['waktu_pembayaran'])): ?>
        <div><dt>Waktu pembayaran</dt><dd><?= e(date('d/m/Y H:i', strtotime($order['waktu_pembayaran']))) ?></dd></div>
<?php endif; ?>
      </dl>
    </section>
    <section class="checkout-card" aria-labelledby="invoice-summary-title">
      <h3 class="checkout-card__title checkout-card__title--ruled" id="invoice-summary-title">Rincian Pembayaran</h3>
<?php render_order_summary($order, true); ?>
    </section>
<?php else: ?>
    <section class="status-card status-card--<?= e($state) ?>" aria-labelledby="status-title" data-status-card>
      <span class="status-card__icon" aria-hidden="true"><?php render_status_icon('cup'); ?></span>
      <h2 class="status-card__title" id="status-title" data-status-title><?= e($view['title']) ?></h2>
      <p class="status-card__desc" role="status" data-status-desc><?= e($view['desc']) ?></p>
<?php render_status_stepper($view['steps']); ?>
    </section>

    <section class="checkout-card" aria-labelledby="status-summary-title">
      <h3 class="checkout-card__title checkout-card__title--ruled" id="status-summary-title">Ringkasan Pesanan</h3>
<?php render_order_summary($order, true); ?>
    </section>

    <section class="checkout-card status-estimate" aria-label="Estimasi waktu" data-status-estimate<?= $state === 'progress' ? '' : ' hidden' ?>>
      <span class="status-estimate__icon" aria-hidden="true"><?php render_status_icon('clock'); ?></span>
      <div>
        <p class="status-estimate__label">Estimasi setelah bayar</p>
        <p class="status-estimate__value" data-status-estimate-value><?= e($estimate) ?></p>
      </div>
    </section>

    <!-- Tombol bawah per keadaan; status.js menampilkan yang sesuai saat status berubah -->
    <div class="checkout-submit">
      <a class="btn btn--block btn--outline checkout-submit__btn status-invoice-action" href="<?= e($invoiceUrl) ?>" data-status-invoice<?= $invoiceReady ? '' : ' hidden' ?>>Lihat Invoice</a>
      <a class="btn btn--block checkout-submit__btn" href="<?= e($paymentUrl) ?>" data-status-action="unpaid"<?= $state === 'unpaid' ? '' : ' hidden' ?>>Selesaikan Pembayaran</a>
      <a class="btn btn--block checkout-submit__btn" href="<?= e($statusUrl) ?>" data-status-action="progress"<?= $state === 'progress' ? '' : ' hidden' ?>>Perbarui Status</a>
      <a class="btn btn--block checkout-submit__btn" href="<?= e(url()) ?>" data-status-action="final"<?= in_array($state, ['unpaid', 'progress'], true) ? ' hidden' : '' ?>>Kembali ke Beranda</a>
    </div>
<?php endif; ?>
  </main>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
