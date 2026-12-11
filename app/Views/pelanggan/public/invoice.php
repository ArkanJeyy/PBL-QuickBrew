<?php
/**
 * Struk pesanan lunas, ditampilkan melalui halaman Status Pesanan.
 * Variabel: $order dari PemesananModel::find() dan $statusUrl untuk tautan kembali.
 */
$pageTitle       = 'Struk Pesanan ' . $order['number'] . ' - ' . APP_NAME;
$pageStyles      = ['invoice'];
$pageScripts     = ['invoice'];
$pageClass       = 'page--invoice';
$withBrandHeader = false;
$withBottomBar   = false;

$bulan = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];
$waktuPesanan = new DateTimeImmutable($order['waktu_pemesanan']);
$tanggalStruk = $waktuPesanan->format('j') . ' ' . $bulan[(int) $waktuPesanan->format('n')]
    . ' ' . $waktuPesanan->format('Y, H.i');
$selesai = $order['status_pemesanan'] === 'selesai';
$status = $selesai ? 'Pesanan Selesai' : (PemesananModel::STATUS_LABEL[$order['status_pemesanan']] ?? 'Lunas');
$metode = $order['metode_pembayaran'] === 'qris' ? 'QRIS' : 'Tunai';
$pemesan = trim((string) ($order['nama_pelanggan'] ?? ''));

require __DIR__ . '/../../layouts/header.php';
?>
  <header class="receipt-toolbar">
    <a class="receipt-toolbar__action" href="<?= e($statusUrl) ?>" aria-label="Kembali ke status pesanan">
      <img src="<?= e(asset('images/icons/icon-arrow-back.svg')) ?>" alt="">
    </a>
    <h1>Struk Pesanan</h1>
    <button class="receipt-toolbar__action" type="button" aria-label="Cetak atau simpan struk sebagai PDF"
            title="Cetak atau simpan struk sebagai PDF" data-receipt-print hidden>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M12 3v12m-4-4 4 4 4-4M5 17v4h14v-4"/>
      </svg>
    </button>
  </header>

  <main class="receipt" aria-label="Rincian struk pesanan">
    <div class="receipt__brand">
      <img src="<?= e(asset('images/logo.png')) ?>" alt="" width="32" height="34">
      <span><?= e(APP_NAME) ?></span>
    </div>

    <div class="receipt__order">
      <div class="receipt__order-head">
        <div>
          <p>Nomor Pesanan</p>
          <h2 class="receipt__number"><?= e($order['number']) ?></h2>
        </div>
        <span class="receipt__status<?= $selesai ? ' receipt__status--complete' : '' ?>"><?= e($status) ?></span>
      </div>
      <time datetime="<?= e($waktuPesanan->format(DATE_ATOM)) ?>"><?= e($tanggalStruk) ?></time>
      <p class="receipt__customer">Meja <?= e($order['no_meja']) ?><?= $pemesan !== '' ? ' · ' . e($pemesan) : '' ?></p>
    </div>

    <table class="receipt__items" aria-label="Daftar menu pada struk">
      <thead>
        <tr><th scope="col">Menu</th><th scope="col">Jumlah</th><th scope="col">Harga</th></tr>
      </thead>
      <tbody>
<?php foreach ($order['items'] as $item): ?>
<?php $opsi = $item['options']; ?>
        <tr>
          <td>
            <p class="receipt__item-name"><?= e($item['nama_menu'] . ($opsi['size'] !== '' ? ' (' . $opsi['size'] . ')' : '')) ?></p>
<?php if ($opsi['variants']): ?>
            <p class="receipt__item-detail"><?= e(implode(' | ', $opsi['variants'])) ?></p>
<?php endif; ?>
<?php if ($opsi['addons']): ?>
            <p class="receipt__item-detail">Tambahan: <?= e(implode(', ', array_map(
                static fn (array $addon): string => $addon['label'] . ($addon['price'] ? ' (+' . format_rupiah($addon['price']) . ')' : ''),
                $opsi['addons']
            ))) ?></p>
<?php endif; ?>
<?php if ($opsi['raw'] !== null): ?>
            <p class="receipt__item-detail"><?= e($opsi['raw']) ?></p>
<?php endif; ?>
<?php if (!empty($item['catatan_item'])): ?>
            <p class="receipt__item-detail">Catatan item: <?= e($item['catatan_item']) ?></p>
<?php endif; ?>
          </td>
          <td><?= e($item['jumlah']) ?></td>
          <td><?= e(format_rupiah($item['subtotal'])) ?></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>

<?php if (!empty($order['catatan'])): ?>
    <p class="receipt__note"><strong>Catatan:</strong> <?= e($order['catatan']) ?></p>
<?php endif; ?>

    <dl class="receipt__totals">
      <div><dt>Subtotal</dt><dd><?= e(format_rupiah($order['subtotal'])) ?></dd></div>
      <div><dt>Pajak (<?= e((int) round(PemesananModel::TAX_RATE * 100)) ?>%)</dt><dd><?= e(format_rupiah($order['tax'])) ?></dd></div>
      <div class="receipt__grand-total"><dt>Total</dt><dd><?= e(format_rupiah($order['total_harga'])) ?></dd></div>
    </dl>

    <div class="receipt__payment">
      <span class="receipt__payment-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 9h18M7 15h4"/>
        </svg>
      </span>
      <div>
        <p class="receipt__payment-label">Metode Pembayaran</p>
        <p><?= e($metode) ?></p>
<?php if (!empty($order['waktu_pembayaran'])): ?>
<?php $waktuBayar = new DateTimeImmutable($order['waktu_pembayaran']); ?>
        <p>Dibayar <time datetime="<?= e($waktuBayar->format(DATE_ATOM)) ?>"><?= e($waktuBayar->format('d/m/Y, H.i')) ?> WIB</time></p>
<?php endif; ?>
      </div>
      <span class="receipt__paid">Lunas</span>
    </div>

    <footer class="receipt__footer">
      <p>Terima kasih telah memilih <?= e(APP_NAME) ?>!</p>
      <p>Sampai jumpa di pesanan berikutnya.</p>
    </footer>
  </main>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
