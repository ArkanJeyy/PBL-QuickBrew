<?php

function render_header_order_actions(?string $tableNumber, array $orderIds): void
{
    ?>
    <div class="header-order-actions">
<?php render_invoice_shortcuts($orderIds); ?>
<?php render_table_badge($tableNumber); ?>
    </div>
<?php
}

/** Daftar invoice untuk pesanan dalam sesi pelanggan. Status lunas diperiksa lewat API status. */
function render_invoice_shortcuts(array $orderIds): void
{
    if (!$orderIds) {
        return;
    }
    ?>
  <details class="invoice-shortcuts" data-invoice-shortcuts hidden>
    <summary class="invoice-shortcuts__toggle" aria-label="Riwayat invoice">
      <img class="invoice-shortcuts__icon" src="<?= e(asset('images/icons/icon-status-order.svg')) ?>" alt="">
      <span>Invoice</span>
      <img class="invoice-shortcuts__chevron" src="<?= e(asset('images/icons/icon-chevron-down.svg')) ?>" alt="">
    </summary>
    <ul class="invoice-shortcuts__list">
<?php foreach ($orderIds as $id): ?>
<?php $query = ['id' => $id, 't' => tok($id)]; ?>
      <li data-invoice-status="<?= e(BASE_URL . '/api/pelanggan/status.php?' . http_build_query($query)) ?>" hidden>
        <a href="<?= e(url('status', $query + ['invoice' => 1])) ?>">Invoice <?= e(PemesananModel::displayNumber($id)) ?></a>
      </li>
<?php endforeach; ?>
    </ul>
  </details>
<?php
}
