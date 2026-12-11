<?php
/**
 * Layar verifikasi lokasi sebelum pelanggan membuka halaman pemesanan.
 * @var array $lokasi Konfigurasi lokasi kafe dari controller.
 * @var string $lokasiApiUrl URL API verifikasi lokasi.
 * @var string $redirectUrl Tujuan yang disimpan sebelum verifikasi.
 * @var string|null $tableNumber Nomor meja yang tersimpan saat scan QR.
 */
$pageTitle       = 'Cek Lokasi - ' . APP_NAME;
$pageStyles      = ['geofence'];
$pageScripts     = ['geofence'];
$pageClass       = 'page--geofence';
$withBrandHeader = false;
$withBottomBar   = false;

$namaLokasi = $lokasi['nama_lokasi'];
$radius = rtrim(rtrim(number_format($lokasi['radius_meter'], 2, ',', '.'), '0'), ',');

require __DIR__ . '/../../layouts/header.php';
?>
  <header class="geofence-header">
    <div class="geofence-header__brand">
      <img src="<?= e(asset('images/logo.png')) ?>" alt="" width="32" height="34">
      <span><?= e(APP_NAME) ?></span>
    </div>
<?php if (isset($tableNumber) && $tableNumber !== ''): ?>
    <span class="geofence-header__table">Meja <?= e($tableNumber) ?></span>
<?php endif; ?>
  </header>

  <main class="geofence" data-geofence data-geofence-url="<?= e($lokasiApiUrl) ?>"
        data-geofence-redirect="<?= e($redirectUrl) ?>">
    <section class="geofence__panel" aria-labelledby="geofence-heading">
      <div class="geofence__intro-group">
        <div class="geofence__icon" aria-hidden="true"><span class="geofence__pin"></span></div>
        <h1 id="geofence-heading">Cek lokasi sebelum memesan</h1>
        <p class="geofence__intro">Pemesanan tersedia saat Anda berada di sekitar <?= e($namaLokasi) ?>.</p>
        <p class="geofence__limit">Radius pemesanan: <strong><?= e($radius) ?> m</strong></p>
      </div>

      <div class="geofence__status" data-geofence-status role="status" aria-atomic="true" hidden>
        <div class="geofence__state">
          <span class="geofence__spinner" aria-hidden="true"></span>
          <p class="geofence__title" data-geofence-title></p>
        </div>
        <p data-geofence-message></p>
        <dl class="geofence__metrics" data-geofence-metrics hidden>
          <div><dt>Jarak Anda</dt><dd data-geofence-distance></dd></div>
          <div><dt>Batas pemesanan</dt><dd data-geofence-radius></dd></div>
        </dl>
      </div>
      <button type="button" class="btn btn--block geofence__retry" data-geofence-retry hidden>Cek Ulang Lokasi</button>
      <noscript><p class="geofence__status">Aktifkan JavaScript di browser untuk memeriksa lokasi.</p></noscript>
    </section>
  </main>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
