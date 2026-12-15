<?php
/**
 * Komponen: pop-up Customization (bottom sheet) khusus minuman - dibuka dari tombol + di Menu
 * dan tombol pensil di Keranjang. Harga dan pilihan aktif dimuat dari API Menu saat dibuka.
 */
function render_customization_popup(): void
{
    ?>
  <div class="popup" data-popup data-popup-api="<?= e(BASE_URL . '/api/pelanggan/menu.php') ?>" hidden>
    <div class="popup__backdrop" data-popup-close></div>
    <section class="sheet" role="dialog" aria-modal="true" aria-labelledby="popup-title">
      <div class="sheet__scroll">
        <div class="sheet__head">
          <button type="button" class="sheet__back" data-popup-close aria-label="Tutup kustomisasi">
            <img src="<?= e(asset('images/icons/icon-arrow-back.svg')) ?>" alt="">
          </button>
          <h2 class="sheet__title" id="popup-title">Kustomisasi</h2>
        </div>

        <div class="product">
          <div class="product__media"><img src="" alt="" data-popup-image></div>
          <div class="product__info">
            <h3 class="product__name" data-popup-name></h3>
            <p class="product__desc" data-popup-desc></p>
            <p class="product__price" data-popup-price></p>
          </div>
        </div>

        <div class="cust-feedback">
          <p role="status" data-popup-message hidden></p>
          <button type="button" class="btn btn--outline" data-popup-retry hidden>Coba Lagi</button>
        </div>

        <div class="options" data-popup-options hidden>
<?php foreach (['size', 'type', 'sugar', 'ice'] as $key): ?>
          <section class="cust-section" data-option-group="<?= e($key) ?>">
            <p class="cust-section__label" id="cust-label-<?= e($key) ?>"></p>
            <div class="option-row option-row--<?= e($key) ?>" role="radiogroup" aria-labelledby="cust-label-<?= e($key) ?>"></div>
          </section>
<?php endforeach; ?>
          <section class="cust-section" data-addon-group hidden>
            <p class="cust-section__label" id="cust-label-addons"></p>
            <div class="addon-list" role="group" aria-labelledby="cust-label-addons"></div>
          </section>
        </div>

        <section class="note-card cust-note-card" aria-labelledby="cust-note-title">
          <h3 class="note-card__title" id="cust-note-title">
            <label for="cust-item-note">Catatan item (opsional)</label>
          </h3>
          <textarea class="field__input field__input--area" id="cust-item-note" rows="4" maxlength="150"
                    placeholder="Contoh: es dipisah" data-popup-note></textarea>
        </section>
      </div>

      <div class="sheet__footer">
        <div class="stepper" role="group" aria-label="Jumlah pesanan">
          <button type="button" data-popup-minus aria-label="Kurangi jumlah">
            <img src="<?= e(asset('images/icons/icon-qty-minus.svg')) ?>" alt="">
          </button>
          <span class="stepper__qty" data-popup-qty aria-live="polite">1</span>
          <button type="button" data-popup-plus aria-label="Tambah jumlah">
            <img src="<?= e(asset('images/icons/icon-qty-plus.svg')) ?>" alt="">
          </button>
        </div>
        <p class="sheet__total" data-popup-total>Total: Rp 0</p>
        <button type="button" class="btn btn--block" data-popup-submit disabled>Tambah Keranjang</button>
      </div>
    </section>
  </div>

  <template id="cust-option-template">
    <label class="option">
      <input type="radio">
      <span class="option__face"></span>
      <span class="option__price" hidden></span>
    </label>
  </template>

  <template id="cust-addon-template">
    <label class="addon">
      <input type="checkbox" name="addon" data-addon>
      <span class="addon__mark"></span>
      <span class="addon__text"></span>
    </label>
  </template>
<?php
}
