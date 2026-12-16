/*
 * Penyimpanan keranjang (sisi klien) - dimuat di halaman Menu dan Keranjang.
 *
 * Belum ada backend/database, sehingga keranjang disimpan di localStorage browser.
 * Seluruh akses lewat window.QuickBrewCart agar mudah diganti ke API server nanti.
 * Event:
 *   'cart:add'    (dikirim pop-up Customization) -> item ditambahkan.
 *   Ubah item dari Keranjang memanggil QuickBrewCart.update(lineId, detail) langsung.
 *   'cart:change' (dikirim modul ini)            -> isi keranjang berubah.
 */
(function () {
  'use strict';

  var KEY = 'quickbrew.cart.v1';
  var memory = [];

  var sanitize = function (raw) {
    if (!raw || typeof raw !== 'object') return null;
    var quantity = Math.floor(Number(raw.quantity));
    var unitPrice = Number(raw.unitPrice);
    if (!raw.id || !raw.name || !isFinite(unitPrice) || !(quantity >= 1)) return null;
    var type = raw.type ? String(raw.type) : '';
    return {
      lineId: String(raw.lineId || (Date.now().toString(36) + Math.random().toString(36).slice(2, 8))),
      id: String(raw.id),
      name: String(raw.name),
      image: raw.image ? String(raw.image) : '',
      description: raw.description ? String(raw.description) : '',
      basePrice: isFinite(Number(raw.basePrice)) ? Number(raw.basePrice) : unitPrice,
      // Minuman (bisa diubah lewat pop-up). Data lama tanpa flag: minuman selalu punya ukuran, makanan tidak.
      customizable: raw.customizable != null ? Boolean(raw.customizable) : Boolean(raw.size),
      quantity: quantity,
      size: raw.size ? String(raw.size) : '',
      type: type,
      sugar: raw.sugar ? String(raw.sugar) : '',
      ice: type === 'Ice' && raw.ice ? String(raw.ice) : '',
      catatan: typeof raw.catatan === 'string' ? raw.catatan.trim() : '',
      addons: Array.isArray(raw.addons) ? raw.addons.map(function (a) {
        return { id: String(a.id), label: String(a.label), price: Number(a.price) || 0 };
      }) : [],
      unitPrice: unitPrice
    };
  };

  var read = function () {
    try {
      var raw = window.localStorage.getItem(KEY);
      var parsed = raw ? JSON.parse(raw) : [];
      if (Array.isArray(parsed)) {
        memory = parsed.map(sanitize).filter(Boolean);
      }
    } catch (err) {
      /* localStorage tidak tersedia: pakai memori sementara */
    }
    return memory.slice();
  };

  var write = function (items) {
    memory = items;
    try {
      window.localStorage.setItem(KEY, JSON.stringify(items));
    } catch (err) {
      /* abaikan: data tetap ada di memori selama halaman terbuka */
    }
    document.dispatchEvent(new CustomEvent('cart:change', { detail: { items: items.slice() } }));
  };

  /* Menu dengan pilihan dan catatan yang sama digabung menjadi satu baris. */
  var signature = function (item) {
    return JSON.stringify([
      item.id, item.size, item.type, item.sugar, item.ice,
      item.addons.map(function (a) { return a.id; }).sort(),
      item.catatan
    ]);
  };

  var cart = {
    key: KEY,
    items: read,
    count: function () {
      return read().reduce(function (sum, item) { return sum + item.quantity; }, 0);
    },
    add: function (detail) {
      var item = sanitize(detail);
      if (!item) return;
      var items = read();
      var existing = items.filter(function (i) { return signature(i) === signature(item); })[0];
      if (existing) {
        existing.quantity += item.quantity;
      } else {
        items.push(item);
      }
      write(items);
    },
    /* Ganti isi satu baris (ubah pesanan dari halaman Keranjang); posisi baris dipertahankan.
       Bila hasilnya identik dengan baris lain, jumlahnya digabung ke baris tersebut. */
    update: function (lineId, detail) {
      var items = read();
      var index = -1;
      items.forEach(function (i, n) { if (i.lineId === lineId) index = n; });
      var item = sanitize(Object.assign({}, detail, { lineId: lineId }));
      if (index === -1 || !item) return;

      var twin = items.filter(function (i) {
        return i.lineId !== lineId && signature(i) === signature(item);
      })[0];
      if (twin) {
        twin.quantity += item.quantity;
        items.splice(index, 1);
      } else {
        items[index] = item;
      }
      write(items);
    },
    remove: function (lineId) {
      write(read().filter(function (item) { return item.lineId !== lineId; }));
    },
    /* Tambah satu porsi pada baris yang sama (pilihan tidak berubah) - tombol + di halaman Keranjang. */
    increment: function (lineId) {
      var items = read();
      items.forEach(function (item) {
        if (item.lineId === lineId) item.quantity += 1;
      });
      write(items);
    },
    /* Hapus satu porsi: jumlah > 1 dikurangi 1; jumlah 1 menghapus barisnya. */
    decrement: function (lineId) {
      var next = [];
      read().forEach(function (item) {
        if (item.lineId !== lineId) {
          next.push(item);
        } else if (item.quantity > 1) {
          item.quantity -= 1;
          next.push(item);
        }
      });
      write(next);
    },
    /* Total jumlah satu menu di seluruh baris (varian kustomisasi berbeda dijumlahkan). */
    countFor: function (menuId) {
      return read().reduce(function (sum, item) { return item.id === menuId ? sum + item.quantity : sum; }, 0);
    },
    /* Kurangi satu porsi menu dari baris yang terakhir ditambahkan (dipakai stepper di daftar menu). */
    decrementItem: function (menuId) {
      var items = read();
      for (var i = items.length - 1; i >= 0; i--) {
        if (items[i].id === menuId) {
          cart.decrement(items[i].lineId);
          return;
        }
      }
    },
    clear: function () {
      write([]);
    }
  };

  window.QuickBrewCart = cart;

  document.addEventListener('cart:add', function (event) {
    cart.add(event.detail);
  });
})();
