/*
 * Pop-up Customization (bottom sheet) - dipakai halaman Menu (tambah item) dan Keranjang (ubah item).
 * Markup: app/Views/pelanggan/component/customization-popup.php. Gaya: css-pelanggan/popup.css.
 *
 * Khusus minuman (ukuran, tipe, gula, es, add-on). Makanan/dessert langsung masuk keranjang dari menu.js.
 *
 * API: window.QuickBrewPopup.open(item, options)
 *   item    { id, name, image, description, priceValue }
 *   options {
 *     opener:  elemen yang menerima fokus kembali saat pop-up ditutup,
 *     line:    baris keranjang yang diubah (mode edit; isian awal diambil dari baris ini),
 *     onAdded: function (item) dipanggil setelah item ditambahkan (mode tambah),
 *     onClose: function (item) dipanggil saat ditutup bila opener sudah tidak terlihat
 *   }
 */
(function () {
  'use strict';

  var popup = document.querySelector('[data-popup]');
  if (!popup) return;

  var root = document.documentElement;
  var popupImage = popup.querySelector('[data-popup-image]');
  var popupName = popup.querySelector('[data-popup-name]');
  var popupDesc = popup.querySelector('[data-popup-desc]');
  var popupPrice = popup.querySelector('[data-popup-price]');
  var popupNote = popup.querySelector('[data-popup-note]');
  var optionsPanel = popup.querySelector('[data-popup-options]');
  var optionGroups = Array.prototype.slice.call(popup.querySelectorAll('[data-option-group]'));
  var iceGroup = popup.querySelector('[data-option-group="ice"]');
  var addonGroup = popup.querySelector('[data-addon-group]');
  var optionTemplate = document.getElementById('cust-option-template');
  var addonTemplate = document.getElementById('cust-addon-template');
  var message = popup.querySelector('[data-popup-message]');
  var retryBtn = popup.querySelector('[data-popup-retry]');
  var qtyEl = popup.querySelector('[data-popup-qty]');
  var totalEl = popup.querySelector('[data-popup-total]');
  var submitBtn = popup.querySelector('[data-popup-submit]');
  var scroller = popup.querySelector('.sheet__scroll');
  var SUBMIT_ADD = submitBtn.textContent;
  var SUBMIT_EDIT = 'Simpan Perubahan';
  var state = { item: null, qty: 1, opener: null, line: null, onAdded: null, onClose: null };
  var requestId = 0;
  var ready = false;

  var formatRupiah = function (amount) {
    return 'Rp ' + String(Math.round(amount)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  };

  var radios = function () {
    return Array.prototype.slice.call(popup.querySelectorAll('input[type="radio"]:enabled'));
  };

  var addonBoxes = function () {
    return Array.prototype.slice.call(popup.querySelectorAll('[data-addon]'));
  };

  var checkedAddons = function () {
    return addonBoxes().filter(function (box) { return box.checked; });
  };

  var unitPrice = function () {
    var sum = state.item ? state.item.priceValue : 0;
    // Tambahan harga dari pilihan (mis. ukuran M/L)
    radios().forEach(function (radio) {
      if (radio.checked) sum += Number(radio.getAttribute('data-price')) || 0;
    });
    checkedAddons().forEach(function (box) { sum += Number(box.getAttribute('data-price')); });
    return sum;
  };

  var refresh = function () {
    iceGroup.hidden = selectedValue('type') !== 'Ice';
    Array.prototype.forEach.call(iceGroup.querySelectorAll('input'), function (input) {
      input.disabled = iceGroup.hidden;
    });
    var valid = ready && optionGroups.every(function (group) {
      return group.hidden || selectedValue(group.getAttribute('data-option-group')) !== null;
    });
    qtyEl.textContent = String(state.qty);
    totalEl.textContent = valid ? 'Total: ' + formatRupiah(unitPrice() * state.qty) : 'Total: —';
    submitBtn.disabled = !valid;
  };

  var selectedValue = function (name) {
    var input = popup.querySelector('input[name="' + name + '"]:checked:enabled');
    return input ? input.value : null;
  };

  var showMessage = function (text) {
    message.hidden = !text;
    message.textContent = text;
  };

  var renderOptions = function (options, line) {
    var lostSelections = false;
    optionGroups.forEach(function (section) {
      var key = section.getAttribute('data-option-group');
      var group = options[key];
      var row = section.querySelector('.option-row');
      var selected = line ? line[key] : group.options[0];
      if (key === 'ice' && (!line || line.type !== 'Ice' || !line.ice)) {
        selected = group.options.indexOf('Normal Ice') !== -1 ? 'Normal Ice' : group.options[0];
      }
      if (line && group.options.indexOf(selected) === -1) lostSelections = true;

      section.querySelector('.cust-section__label').textContent = group.label;
      row.textContent = '';
      group.options.forEach(function (value) {
        var option = optionTemplate.content.firstElementChild.cloneNode(true);
        var input = option.querySelector('input');
        var price = Number((group.prices || {})[value]) || 0;
        var priceLabel = option.querySelector('.option__price');
        input.name = key;
        input.value = value;
        input.checked = value === selected;
        input.setAttribute('data-price', price);
        option.querySelector('.option__face').textContent = value;
        priceLabel.hidden = price <= 0;
        if (price > 0) priceLabel.textContent = '+' + formatRupiah(price);
        row.appendChild(option);
      });
    });

    var addons = options.addons;
    var items = addons && Array.isArray(addons.items) ? addons.items : [];
    var addonList = addonGroup.querySelector('.addon-list');
    var selectedIds = line ? (line.addons || []).map(function (addon) { return addon.id; }) : [];
    addonGroup.hidden = items.length === 0;
    addonGroup.querySelector('.cust-section__label').textContent = addons ? addons.label : '';
    addonList.textContent = '';
    items.forEach(function (item) {
      var addon = addonTemplate.content.firstElementChild.cloneNode(true);
      var input = addon.querySelector('input');
      input.value = item.id;
      input.checked = selectedIds.indexOf(input.value) !== -1;
      input.setAttribute('data-label', item.label);
      input.setAttribute('data-price', item.price);
      addon.querySelector('.addon__text').textContent = item.label + (item.price > 0 ? ' (+' + formatRupiah(item.price) + ')' : '');
      addonList.appendChild(addon);
    });

    if (lostSelections || checkedAddons().length !== selectedIds.length) {
      showMessage('Sebagian pilihan lama sudah tidak tersedia. Periksa kembali kustomisasi sebelum menyimpan.');
    }
  };

  var loadOptions = function () {
    var currentRequest = ++requestId;
    var apiUrl = new URL(popup.getAttribute('data-popup-api'), window.location.href);
    apiUrl.searchParams.set('id', state.item.id);
    ready = false;
    optionsPanel.hidden = true;
    popupPrice.hidden = true;
    retryBtn.hidden = true;
    showMessage('Memuat pilihan kustomisasi…');
    refresh();

    fetch(apiUrl.href, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (response) {
        return response.json().then(function (body) {
          if (!response.ok || !body || body.success !== true) {
            if (response.status === 403 && body && body.data && body.data.kode === 'lokasi_belum_terverifikasi') {
              throw new Error('Muat ulang halaman untuk memverifikasi lokasi Anda.');
            }
            throw new Error('Pilihan kustomisasi gagal dimuat. Coba lagi.');
          }
          return body;
        });
      })
      .then(function (body) {
        if (currentRequest !== requestId) return;

        var item = body.data && body.data[state.item.id];
        if (!item || !item.active || !item.customizable || item.status !== 'available' || typeof item.price !== 'number') {
          throw new Error('Minuman ini sedang tidak tersedia.');
        }
        var options = body.customization_options;
        var complete = options && optionGroups.every(function (section) {
          var group = options[section.getAttribute('data-option-group')];
          return group && Array.isArray(group.options) && group.options.length > 0;
        });
        if (!complete) throw new Error('Kustomisasi minuman ini sedang tidak tersedia.');

        state.item.name = item.name;
        state.item.description = item.description;
        state.item.priceValue = item.price;
        popupName.textContent = item.name;
        popupDesc.textContent = item.description;
        popupPrice.textContent = formatRupiah(item.price);
        popupPrice.hidden = false;
        showMessage('');
        renderOptions(options, state.line);
        ready = true;
        optionsPanel.hidden = false;
        refresh();
      })
      .catch(function (error) {
        if (currentRequest !== requestId) return;
        showMessage(error instanceof SyntaxError || error instanceof TypeError
          ? 'Pilihan kustomisasi gagal dimuat. Coba lagi.'
          : error.message);
        retryBtn.hidden = false;
      });
  };

  var open = function (item, options) {
    options = options || {};
    state.item = Object.assign({}, item);
    state.line = options.line || null;
    state.qty = state.line ? state.line.quantity : 1;
    state.opener = options.opener || null;
    state.onAdded = options.onAdded || null;
    state.onClose = options.onClose || null;

    popupName.textContent = item.name;
    popupDesc.textContent = item.description;
    popupImage.src = item.image;
    popupNote.value = state.line ? state.line.catatan || '' : '';
    submitBtn.textContent = state.line ? SUBMIT_EDIT : SUBMIT_ADD;

    popup.hidden = false;
    root.classList.add('is-locked');
    scroller.scrollTop = 0;
    popup.querySelector('.sheet__back').focus();
    loadOptions();
  };

  var close = function () {
    requestId += 1;
    popup.hidden = true;
    root.classList.remove('is-locked');
    if (state.opener && document.contains(state.opener) && state.opener.offsetParent !== null) {
      state.opener.focus();
    } else if (state.onClose && state.item) {
      state.onClose(state.item); // mis. tombol + sudah berganti stepper, atau kartu keranjang dirender ulang
    }
  };

  Array.prototype.forEach.call(popup.querySelectorAll('[data-popup-close]'), function (el) {
    el.addEventListener('click', close);
  });

  popup.addEventListener('change', refresh);

  retryBtn.addEventListener('click', function () {
    popup.querySelector('.sheet__back').focus();
    loadOptions();
  });

  popup.querySelector('[data-popup-minus]').addEventListener('click', function () {
    if (state.qty > 1) {
      state.qty -= 1;
      refresh();
    }
  });

  popup.querySelector('[data-popup-plus]').addEventListener('click', function () {
    state.qty += 1;
    refresh();
  });

  submitBtn.addEventListener('click', function () {
    if (submitBtn.disabled) return;
    var item = state.item;
    var detail = {
      id: item.id,
      name: item.name,
      image: item.image,
      description: item.description,
      basePrice: item.priceValue,
      customizable: true,
      quantity: state.qty,
      size: selectedValue('size'),
      type: selectedValue('type'),
      sugar: selectedValue('sugar'),
      ice: selectedValue('ice'),
      catatan: popupNote.value.trim(),
      addons: checkedAddons().map(function (box) {
        return {
          id: box.value,
          label: box.getAttribute('data-label'),
          price: Number(box.getAttribute('data-price'))
        };
      }),
      unitPrice: unitPrice(),
      total: unitPrice() * state.qty
    };

    if (state.line && window.QuickBrewCart) {
      window.QuickBrewCart.update(state.line.lineId, detail);
    } else {
      document.dispatchEvent(new CustomEvent('cart:add', { detail: detail }));
      if (state.onAdded) state.onAdded(item);
    }
    close();
  });

  popup.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      close();
      return;
    }
    if (event.key !== 'Tab') return;
    // Jaga fokus tetap di dalam pop-up (lewati elemen yang tidak terlihat)
    var focusable = Array.prototype.filter.call(popup.querySelectorAll('button, input, textarea'), function (el) {
      return !el.disabled && el.offsetParent !== null;
    });
    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });

  window.QuickBrewPopup = { open: open, close: close };
})();
