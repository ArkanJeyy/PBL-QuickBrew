/*
 * Halaman Checkout: tampilkan ringkasan dari keranjang (cart-store.js), hitung pajak & total untuk
 * tampilan, tampilkan dialog "Konfirmasi Pesanan", lalu kirim pesanan ke API POST /api/pelanggan/pemesanan.php
 * (atribut data-api-url pada form) dan pindah ke halaman pembayaran dari respons API.
 * Error dari API (per field atau umum) ditampilkan di form tanpa memuat ulang halaman; cegah kirim ganda.
 * Bila fetch tidak tersedia, form dikirim biasa ke ?page=checkout (logika server sama).
 * Harga final tetap dihitung ulang server (PemesananModel::price). Vanilla JS.
 */
(function () {
  'use strict';

  var cart = window.QuickBrewCart;
  var form = document.querySelector('[data-checkout-form]');
  var template = document.getElementById('checkout-item-template');
  if (!cart || !form || !template) return;

  var list = form.querySelector('[data-checkout-list]');
  var countEl = form.querySelector('[data-checkout-count]');
  var emptyEl = form.querySelector('[data-checkout-empty]');
  var totalsEl = form.querySelector('[data-checkout-totals]');
  var taxEl = form.querySelector('[data-checkout-tax]');
  var totalEl = form.querySelector('[data-checkout-total]');
  var itemsInput = form.querySelector('[data-checkout-items]');
  var submitBtn = form.querySelector('[data-checkout-submit]');
  var submitText = form.querySelector('[data-checkout-submit-text]');
  var submitTotal = form.querySelector('[data-checkout-submit-total]');
  var taxRate = Number(form.getAttribute('data-tax-rate')) || 0;
  var apiUrl = form.getAttribute('data-api-url') || '';
  var useApi = apiUrl !== '' && typeof window.fetch === 'function';
  var alertEl = document.querySelector('[data-checkout-alert]');
  var lokasiUrl = form.getAttribute('data-location-url');
  var geofence = window.QuickBrewGeofence;
  var tombolCekUlang = document.querySelector('[data-checkout-location-retry]');
  var infoLokasi = document.querySelector('[data-checkout-location-feedback]');
  var cekUlangBerjalan = false;

  var formatRupiah = function (amount) {
    return 'Rp ' + String(Math.round(amount)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  };

  var buildItem = function (item) {
    var node = template.content.firstElementChild.cloneNode(true);
    var img = node.querySelector('[data-image]');
    var variants = node.querySelector('[data-variants]');
    var addons = node.querySelector('[data-addons]');
    var note = node.querySelector('[data-item-note]');

    node.querySelector('[data-name]').textContent = item.name + (item.size ? ' (' + item.size + ')' : '');
    node.querySelector('[data-qty]').textContent = item.quantity + 'x';
    node.querySelector('[data-price]').textContent = formatRupiah(item.unitPrice * item.quantity);

    if (item.image) {
      img.src = item.image;
    } else {
      img.remove();
    }

    // Tipe | Level Gula | Level Ice (urutan seperti desain Checkout)
    var picks = [item.type, item.sugar, item.ice].filter(Boolean);
    if (picks.length) {
      variants.textContent = picks.join('  |  ');
    } else {
      variants.remove();
    }

    if (item.addons.length) {
      addons.textContent = 'Tambahan: ' + item.addons.map(function (a) {
        return a.label + ' (+' + formatRupiah(a.price) + ')';
      }).join(', ');
    } else {
      addons.remove();
    }
    if (item.catatan) {
      note.textContent = 'Catatan item: ' + item.catatan;
    } else {
      note.remove();
    }
    return node;
  };

  var render = function () {
    var items = cart.items();
    var quantity = 0;
    var subtotal = 0;

    list.textContent = '';
    items.forEach(function (item) {
      quantity += item.quantity;
      subtotal += item.unitPrice * item.quantity;
      list.appendChild(buildItem(item));
    });

    var tax = Math.round(subtotal * taxRate);
    var total = subtotal + tax;

    countEl.textContent = 'Ringkasan Pesanan (' + quantity + ' Item)';
    emptyEl.hidden = items.length > 0;
    totalsEl.hidden = items.length === 0;
    taxEl.textContent = formatRupiah(tax);
    totalEl.textContent = formatRupiah(total);
    submitTotal.textContent = formatRupiah(total);
    submitBtn.disabled = cekUlangBerjalan || items.length === 0;

    // Kirim pilihan dan catatan item. Harga dihitung ulang di server.
    itemsInput.value = JSON.stringify(items.map(function (item) {
      return {
        id: item.id,
        quantity: item.quantity,
        size: item.size,
        type: item.type,
        sugar: item.sugar,
        ice: item.type === 'Ice' ? item.ice : undefined,
        addons: item.addons.map(function (a) { return a.id; }),
        catatan_item: item.catatan || null
      };
    }));
  };

  /* ---------- Dialog "Konfirmasi Pesanan" ----------
     "Buat Pesanan" (setelah validasi bawaan browser lolos) membuka dialog; form baru benar-benar
     dikirim setelah tombol "Konfirmasi Pesanan" ditekan. */
  var root = document.documentElement;
  var dialog = form.querySelector('[data-confirm-order]');
  var confirmBtn = dialog ? dialog.querySelector('[data-confirm-submit]') : null;
  var confirmed = false; // tombol "Konfirmasi Pesanan" sudah ditekan
  var sent = false;      // form sudah terkirim sekali (cegah pesanan tersimpan dua kali)

  var fieldValue = function (name) {
    var input = form.querySelector('[name="' + name + '"]');
    return input ? input.value.trim() : '';
  };

  var fillDialog = function () {
    var metode = form.querySelector('input[name="metode"]:checked');
    var metodeLabel = metode ? metode.parentNode.querySelector('.pay-option__label') : null;

    dialog.querySelector('[data-confirm-nama]').textContent = fieldValue('nama') || 'Tidak diisi';
    dialog.querySelector('[data-confirm-email]').textContent = fieldValue('email') || 'Tidak diisi';
    dialog.querySelector('[data-confirm-metode]').textContent = metodeLabel ? metodeLabel.textContent : '';

    // Catatan (opsional): kosong -> "Tidak diisi" berwarna abu-abu
    var catatan = fieldValue('catatan');
    var catatanEl = dialog.querySelector('[data-confirm-catatan]');
    catatanEl.textContent = catatan || 'Tidak diisi';
    catatanEl.classList.toggle('confirm-order__value--empty', !catatan);

    // Ringkasan sama persis dengan yang tampil di Checkout
    var confirmList = dialog.querySelector('[data-confirm-list]');
    confirmList.textContent = '';
    Array.prototype.forEach.call(list.children, function (row) {
      confirmList.appendChild(row.cloneNode(true));
    });
    dialog.querySelector('[data-confirm-count]').textContent = countEl.textContent;
    dialog.querySelector('[data-confirm-tax]').textContent = taxEl.textContent;
    dialog.querySelector('[data-confirm-total]').textContent = totalEl.textContent;
  };

  var openDialog = function () {
    fillDialog();
    dialog.hidden = false;
    root.classList.add('is-locked');
    dialog.querySelector('.sheet__scroll').scrollTop = 0;
    confirmBtn.focus();
  };

  var closeDialog = function (restoreFocus) {
    dialog.hidden = true;
    root.classList.remove('is-locked');
    if (restoreFocus !== false) submitBtn.focus();
  };

  var setBusy = function (busy, teksProses) {
    var labelProses = teksProses || 'Memproses...';
    confirmed = busy;
    if (!busy) sent = false;
    if (confirmBtn) {
      confirmBtn.disabled = busy;
      confirmBtn.textContent = busy ? labelProses : 'Konfirmasi Pesanan';
    }
    if (busy) {
      submitBtn.setAttribute('aria-busy', 'true');
      submitText.textContent = labelProses;
    } else {
      submitBtn.removeAttribute('aria-busy');
      submitText.textContent = 'Buat Pesanan';
    }
  };

  /* ---------- Pesan error dari server ---------- */
  var fieldNames = ['nama', 'email', 'metode', 'catatan'];

  var clearErrors = function () {
    Array.prototype.forEach.call(form.querySelectorAll('.field__error'), function (el) { el.remove(); });
    Array.prototype.forEach.call(form.querySelectorAll('[aria-invalid]'), function (el) {
      el.removeAttribute('aria-invalid');
      el.removeAttribute('aria-describedby');
    });
    if (alertEl) {
      alertEl.textContent = '';
      alertEl.hidden = true;
    }
  };

  // errors: { form?: string, nama?: string, email?: string, metode?: string, catatan?: string, ... }
  var showErrors = function (errors) {
    clearErrors();
    var general = [];
    var firstInvalid = null;

    Object.keys(errors).forEach(function (key) {
      var message = String(errors[key]);
      var inputs = fieldNames.indexOf(key) !== -1 ? form.querySelectorAll('[name="' + key + '"]') : [];
      if (!inputs.length) {
        general.push(message); // "form", "meja", atau field yang tidak ada di halaman ini
        return;
      }
      var container = key === 'metode'
        ? form.querySelector('.checkout-payment')
        : (inputs[0].closest('.field') || inputs[0].parentNode);
      var errorEl = document.createElement('p');
      errorEl.className = 'field__error';
      errorEl.id = 'error-' + key;
      errorEl.textContent = message;
      container.appendChild(errorEl);
      Array.prototype.forEach.call(inputs, function (input) {
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', errorEl.id);
      });
      if (!firstInvalid) firstInvalid = inputs[0];
    });

    if (general.length && alertEl) {
      alertEl.textContent = general.join(' ');
      alertEl.hidden = false;
      alertEl.scrollIntoView({ block: 'center', behavior: 'smooth' });
    } else if (firstInvalid) {
      firstInvalid.focus();
    }
  };

  /* ---------- Validasi lokasi sebelum membuat pesanan ---------- */
  var pesanGagalLokasi = 'Belum bisa memeriksa lokasi. Periksa koneksi lalu coba lagi.';

  var geofenceAktif = function () {
    if (!lokasiUrl) return Promise.resolve(false);
    return fetch(lokasiUrl, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      cache: 'no-store'
    }).then(function (response) {
      if (!response.ok) throw new Error(pesanGagalLokasi);
      return response.json().then(function (body) {
        if (!body || !body.success || !body.data || typeof body.data.geofence_enabled !== 'boolean') {
          throw new Error(pesanGagalLokasi);
        }
        return body.data.geofence_enabled;
      });
    }).catch(function () {
      throw new Error(pesanGagalLokasi);
    });
  };

  var penolakanLokasi = function (status, body, errors) {
    var kode = body && body.data && body.data.kode;
    return status === 403 && (kode === 'diluar_radius' || kode === 'lokasi_belum_terverifikasi'
      || /\b(lokasi|radius)\b/i.test(errors.form || ''));
  };

  if (tombolCekUlang && useApi && geofence && lokasiUrl) {
    tombolCekUlang.addEventListener('click', function () {
      if (cekUlangBerjalan || sent) return;
      cekUlangBerjalan = true;
      tombolCekUlang.disabled = true;
      tombolCekUlang.textContent = 'Mengecek lokasi...';
      submitBtn.disabled = true;

      geofence.ambilKoordinat().then(function (koordinat) {
        return geofence.verifikasi(lokasiUrl, koordinat).catch(function () {
          throw new Error(pesanGagalLokasi);
        });
      }).then(function (response) {
        var hasil = response.hasil;
        if (!response.ok || !hasil || !hasil.success || !hasil.data || hasil.data.verified !== true) {
          throw new Error((hasil && hasil.message) || pesanGagalLokasi);
        }
        clearErrors();
        tombolCekUlang.hidden = true;
        infoLokasi.textContent = 'Lokasi terverifikasi. Anda bisa melanjutkan pemesanan.';
        infoLokasi.hidden = false;
      }).catch(function (error) {
        showErrors({ form: error.message });
      }).then(function () {
        cekUlangBerjalan = false;
        tombolCekUlang.disabled = false;
        tombolCekUlang.textContent = 'Cek Ulang Lokasi';
        submitBtn.disabled = cart.items().length === 0;
        if (tombolCekUlang.hidden && !submitBtn.disabled) submitBtn.focus({ preventScroll: true });
      });
    });
  }

  /* ---------- Kirim pesanan ke API ---------- */
  var sendToApi = function () {
    var payload = {
      csrf_token: fieldValue('csrf_token'),
      nama: fieldValue('nama'),
      email: fieldValue('email'),
      metode: (form.querySelector('input[name="metode"]:checked') || {}).value || '',
      catatan: fieldValue('catatan'),
      items: JSON.parse(itemsInput.value || '[]')
    };

    if (tombolCekUlang) tombolCekUlang.hidden = true;
    if (infoLokasi) infoLokasi.hidden = true;

    var fail = function (errors, cekUlangLokasi) {
      if (dialog && !dialog.hidden) closeDialog(false);
      setBusy(false);
      showErrors(errors);
      if (tombolCekUlang && cekUlangLokasi && geofence && lokasiUrl) {
        tombolCekUlang.hidden = false;
        tombolCekUlang.focus({ preventScroll: true });
      }
    };

    geofenceAktif().then(function (aktif) {
      if (!aktif) return null;
      setBusy(true, 'Mengecek lokasi...');
      if (!geofence) throw new Error('Pemeriksaan lokasi belum siap. Muat ulang halaman lalu coba lagi.');
      return geofence.ambilKoordinat();
    }).then(function (koordinat) {
      if (koordinat) {
        payload.latitude = koordinat.latitude;
        payload.longitude = koordinat.longitude;
      }
      setBusy(true);
      return fetch(apiUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload)
      }).then(function (res) {
        return res.json().catch(function () { return null; }).then(function (body) {
          if (res.ok && body && body.success && body.data && body.data.redirect) {
            window.location.assign(body.data.redirect); // halaman Pembayaran mengosongkan keranjang
            return;
          }
          var errors = body && body.errors && typeof body.errors === 'object' ? body.errors : {};
          if (!Object.keys(errors).length) {
            errors = { form: (body && body.message) || 'Pesanan gagal dibuat. Silakan coba lagi.' };
          }
          fail(errors, penolakanLokasi(res.status, body, errors));
        });
      }).catch(function () {
        fail({ form: 'Tidak dapat terhubung ke server. Periksa koneksi internet lalu coba lagi.' }, false);
      });
    }, function (error) {
      fail({ form: error.message }, true);
    });
  };

  form.addEventListener('submit', function (event) {
    if (cekUlangBerjalan || !cart.items().length) {
      event.preventDefault();
      return;
    }
    if (dialog && !confirmed) {
      event.preventDefault(); // tampilkan konfirmasi dulu
      openDialog();
      return;
    }
    if (sent) {
      event.preventDefault(); // sudah terkirim: jangan kirim lagi
      return;
    }
    sent = true;
    if (useApi) {
      event.preventDefault();
      sendToApi();
    }
  });

  if (dialog) {
    confirmBtn.addEventListener('click', function () {
      if (confirmed) return;
      setBusy(true);
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    });

    Array.prototype.forEach.call(dialog.querySelectorAll('[data-confirm-edit]'), function (el) {
      el.addEventListener('click', function () {
        if (!confirmed) closeDialog();
      });
    });

    dialog.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && !confirmed) {
        closeDialog();
        return;
      }
      if (event.key !== 'Tab') return;
      // Jaga fokus di dalam dialog
      var focusable = Array.prototype.filter.call(dialog.querySelectorAll('button'), function (el) {
        return !el.disabled && el.offsetParent !== null;
      });
      if (!focusable.length) return;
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
  }

  // Kembali ke halaman ini dari riwayat browser (bfcache): tutup dialog & aktifkan lagi tombol
  window.addEventListener('pageshow', function () {
    setBusy(false);
    if (dialog && !dialog.hidden) closeDialog(false);
    render();
  });

  document.addEventListener('cart:change', render);
  window.addEventListener('storage', function (event) {
    if (event.key === cart.key) render();
  });

  render();
})();
