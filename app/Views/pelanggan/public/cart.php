<?php
/**
 * Halaman Keranjang pelanggan (isi keranjang disimpan di localStorage oleh cart-store.js).
 * Variabel dari PelangganController::cart():
 *   $custOptions array        Isi app/Models/customization-options.php (pop-up ubah pesanan minuman)
 *   $tableNumber string|null  Nomor meja dari QR (?meja=<kode_qr>)
 */
require_once __DIR__ . '/../component/customization-popup.php';

$pageTitle       = 'Keranjang - ' . APP_NAME;
$pageStyles      = ['cart', 'popup'];
$pageScripts     = ['cart-store', 'customization-popup', 'cart'];
$pageClass       = 'page--cart';
$withBrandHeader = false;
$withBottomBar   = false;

require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../component/cart-header.php';
?>

  <main class="cart-main main-panel">
    <h2 class="cart-title" data-cart-count>Daftar Pesanan (0 Item)</h2>

    <ul class="cart-list" data-cart-list></ul>
    <section class="cart-empty" aria-labelledby="cart-empty-title" data-cart-empty hidden>
      <span class="cart-empty__icon" aria-hidden="true"><img src="<?= e(asset('images/icons/icon-cart.svg')) ?>" alt=""></span>
      <h2 id="cart-empty-title">Keranjang masih kosong</h2>
      <p>Pilih menu untuk mulai membuat pesanan.</p>
      <a class="btn" href="<?= e(url('menu')) ?>">Lihat Menu</a>
    </section>
  </main>

  <section class="cart-footer" aria-label="Ringkasan pembayaran" data-cart-footer hidden>
    <div class="summary">
      <div class="summary__row">
        <span class="summary__label">Subtotal</span>
        <span class="summary__value" data-cart-subtotal>Rp 0</span>
      </div>
      <div class="summary__row summary__row--tax">
        <span class="summary__label">Pajak (10%)</span>
        <span class="summary__value" data-cart-tax>Rp 0</span>
      </div>
      <hr class="summary__line">
      <div class="summary__row summary__row--total">
        <span class="summary__label">Total</span>
        <span class="summary__value" data-cart-total>Rp 0</span>
      </div>
    </div>

    <div class="cart-actions">
      <a class="btn btn--block btn--outline" href="<?= e(url('menu')) ?>">Tambah Item</a>
      <a class="btn btn--block" href="<?= e(url('checkout')) ?>" data-cart-checkout>Checkout</a>
    </div>
  </section>

  <div class="confirm" data-confirm hidden>
    <div class="confirm__backdrop" data-confirm-cancel></div>
    <div class="confirm__panel" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-text">
      <h2 class="confirm__title" id="confirm-title">Hapus pesanan?</h2>
      <p class="confirm__text" id="confirm-text" data-confirm-text></p>
      <div class="confirm__actions">
        <button type="button" class="btn btn--block btn--outline" data-confirm-cancel>Batal</button>
        <button type="button" class="btn btn--block" data-confirm-ok>Hapus</button>
      </div>
    </div>
  </div>

<?php render_customization_popup($custOptions); ?>

  <template id="cart-item-template">
    <li class="cart-item">
      <div class="cart-item__info">
        <h3 class="cart-item__name" data-name></h3>
        <p class="cart-item__variants" data-variants></p>
        <p class="cart-item__addon" data-addon></p>
        <p class="cart-item__note" data-item-note></p>
      </div>
      <div class="cart-item__media"><img src="" alt="" data-image></div>
      <div class="cart-item__foot">
        <p class="cart-item__price" data-price></p>
        <div class="cart-item__actions">
          <button type="button" class="cart-action" data-cart-edit>
            <img src="<?= e(asset('images/icons/icon-edit.svg')) ?>" alt="">
          </button>
          <div class="qty-stepper" role="group" data-cart-stepper>
            <button type="button" class="qty-stepper__minus" data-cart-minus>
              <img src="<?= e(asset('images/icons/icon-qty-minus.svg')) ?>" alt="">
            </button>
            <span class="qty-stepper__count" data-cart-qty aria-live="polite"></span>
            <button type="button" class="qty-stepper__plus" data-cart-plus>
              <img src="<?= e(asset('images/icons/icon-plus.svg')) ?>" alt="">
            </button>
          </div>
        </div>
      </div>
    </li>
  </template>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
