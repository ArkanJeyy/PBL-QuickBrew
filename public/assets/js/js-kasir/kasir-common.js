/**
 * kasir-common.js — Utilitas bersama antarmuka Kasir QuickBrew (dipakai dashboard.js & pesanan.js).
 * Menyediakan pemformatan Rupiah, notifikasi toast, pemetaan status/badge pesanan,
 * pengambilan detail pesanan & pembaruan status via API, sinkronisasi snapshot tanpa refresh,
 * perenderan item & pagination, serta dropdown profil dan jam/tanggal realtime di header kasir.
 */
(function (window) {
  'use strict';

  var FILTER_TO_API_STATUS = {
    semua: '',
    menunggu: 'menunggu_pembayaran',
    diproses: 'diproses',
    siap: 'siap',
    selesai: 'selesai',
    batal: 'batal'
  };

  var TAB_LABELS = {
    semua: 'Semua',
    menunggu: 'Menunggu',
    diproses: 'Diproses',
    siap: 'Siap',
    selesai: 'Selesai',
    batal: 'Batal'
  };

  var ACTION_COPY = {
    bayar_tunai: {
      title: 'Konfirmasi pembayaran tunai?',
      desc: function (nomor) { return 'Pastikan uang tunai untuk pesanan ' + nomor + ' sudah diterima di kasir.'; },
      btn: 'Terima Pembayaran'
    },
    cek_qris: {
      title: 'Sinkronkan status QRIS?',
      desc: function (nomor) { return 'Sistem akan memeriksa status pembayaran Midtrans terbaru untuk pesanan ' + nomor + '.'; },
      btn: 'Cek Status QRIS'
    },
    siap: {
      title: 'Tandai siap diantar?',
      desc: function (nomor) { return 'Pastikan pesanan ' + nomor + ' sudah lengkap dan siap diantar ke meja pelanggan.'; },
      btn: 'Siap Diantar'
    },
    selesai: {
      title: 'Selesaikan pesanan?',
      desc: function (nomor) { return 'Tandai pesanan ' + nomor + ' sudah diterima pelanggan dan selesai.'; },
      btn: 'Tandai Selesai'
    },
    batal: {
      title: 'Batalkan pesanan?',
      desc: function (nomor) { return 'Pesanan ' + nomor + ' yang belum dibayar akan dibatalkan. Tindakan ini tidak dapat dibatalkan.'; },
      btn: 'Ya, Batalkan'
    }
  };

  function formatRibuan(angka) {
    var bersih = Math.max(0, Math.floor(Number(angka) || 0));
    return bersih.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function formatRupiah(angka) {
    var num = Number(angka) || 0;
    return 'Rp ' + num.toLocaleString('id-ID');
  }

  function parseAngka(str) {
    var digits = String(str || '').replace(/[^0-9]/g, '');
    return digits === '' ? 0 : parseInt(digits, 10);
  }

  function setText(id, val) {
    var el = document.getElementById(id);
    if (el) el.textContent = val;
  }

  var toastTimer = null;

  function showToast(toastContainer, tipe, pesan) {
    // Hapus banner flash SSR lama agar tidak bertumpuk dengan toast terbaru
    document.querySelectorAll('.kasir-main > .kasir-flash').forEach(function (el) {
      el.remove();
    });
    if (toastTimer) {
      window.clearTimeout(toastTimer);
      toastTimer = null;
    }
    if (!toastContainer || !pesan) return;
    while (toastContainer.firstChild) {
      toastContainer.removeChild(toastContainer.firstChild);
    }
    var box = document.createElement('div');
    box.className = 'kasir-flash kasir-flash--' + (tipe || 'info');
    box.setAttribute('role', 'status');
    box.textContent = pesan;
    toastContainer.appendChild(box);
    toastTimer = window.setTimeout(function () {
      if (box.parentNode) box.remove();
      toastTimer = null;
    }, 5000);
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.kasir-main > .kasir-flash').forEach(function (el) {
      window.setTimeout(function () {
        if (el.parentNode) el.remove();
      }, 5000);
    });
  });

  function savePendingToast(tipe, pesan) {
    try {
      sessionStorage.setItem('qb_kasir_toast', JSON.stringify({
        tipe: tipe || 'sukses',
        pesan: pesan || ''
      }));
    } catch (e) {}
  }

  function consumePendingToast(toastContainer) {
    try {
      var pendingToast = sessionStorage.getItem('qb_kasir_toast');
      if (pendingToast) {
        sessionStorage.removeItem('qb_kasir_toast');
        var parsed = JSON.parse(pendingToast);
        if (parsed && parsed.pesan) {
          showToast(toastContainer, parsed.tipe || 'sukses', parsed.pesan);
        }
      }
    } catch (e) {}
  }

  function getLocalTodayIso() {
    var now = new Date();
    return now.getFullYear()
      + '-' + String(now.getMonth() + 1).padStart(2, '0')
      + '-' + String(now.getDate()).padStart(2, '0');
  }

  function getMinHistoryDateIso() {
    var now = new Date();
    var minD = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 13);
    return minD.getFullYear()
      + '-' + String(minD.getMonth() + 1).padStart(2, '0')
      + '-' + String(minD.getDate()).padStart(2, '0');
  }

  function buildAntreanUrl(pageRoute, status, q, hal, per, tanggal) {
    var url = new URL(window.location.href);
    url.search = '';
    url.searchParams.set('page', pageRoute || 'kasir');
    if (pageRoute === 'kasir-pesanan' && tanggal && tanggal !== getLocalTodayIso()) {
      url.searchParams.set('tanggal', tanggal);
    }
    if (status && status !== 'semua') url.searchParams.set('status', status);
    if (q) url.searchParams.set('q', q);
    if (per && per !== 10) url.searchParams.set('per', String(per));
    if (hal && hal > 1) url.searchParams.set('hal', String(hal));
    url.hash = 'antreanSection';
    return url.pathname + url.search + url.hash;
  }

  /**
   * Pemetaan status & pembayaran pesanan agar identik dengan kasir_map_baris_pesanan() di PHP.
   */
  function mapOrderPresentation(row) {
    var status = String(row.status_pemesanan || 'menunggu_pembayaran');
    var metode = String(row.metode_pembayaran || 'tunai').toLowerCase();
    var statusBayar = String(row.status_pembayaran || 'pending');
    var isPaid = statusBayar === 'paid' || ['dibayar', 'diproses', 'siap', 'selesai'].indexOf(status) !== -1;

    var dataFilter = 'batal';
    var badgeStatusClass = 'badge-batal';
    var badgeStatusText = 'Batal';
    if (status === 'menunggu_pembayaran') {
      dataFilter = 'menunggu';
      badgeStatusClass = 'badge-menunggu';
      badgeStatusText = 'Menunggu';
    } else if (status === 'dibayar' || status === 'diproses') {
      dataFilter = 'diproses';
      badgeStatusClass = 'badge-diproses';
      badgeStatusText = 'Diproses';
    } else if (status === 'siap') {
      dataFilter = 'siap';
      badgeStatusClass = 'badge-siap';
      badgeStatusText = 'Siap';
    } else if (status === 'selesai') {
      dataFilter = 'selesai';
      badgeStatusClass = 'badge-selesai';
      badgeStatusText = 'Selesai';
    }

    var badgeBayarClass = 'badge-belum-bayar';
    var badgeBayarText = 'Belum Bayar';
    if (isPaid) {
      badgeBayarClass = 'badge-lunas';
      badgeBayarText = 'Lunas';
    } else if (statusBayar === 'expire') {
      badgeBayarClass = 'badge-batal';
      badgeBayarText = 'Kedaluwarsa';
    } else if (['cancel', 'deny', 'failure'].indexOf(statusBayar) !== -1) {
      badgeBayarClass = 'badge-batal';
      badgeBayarText = 'Batal';
    }

    var aksiKode = null;
    var aksiLabel = null;
    if (status === 'menunggu_pembayaran' && metode === 'tunai') {
      aksiKode = 'bayar_tunai';
      aksiLabel = 'Bayar';
    } else if (status === 'menunggu_pembayaran' && metode === 'qris') {
      aksiKode = 'cek_qris';
      aksiLabel = 'Cek QRIS';
    } else if (status === 'diproses') {
      aksiKode = 'siap';
      aksiLabel = 'Siap Antar';
    } else if (status === 'siap') {
      aksiKode = 'selesai';
      aksiLabel = 'Selesai';
    } else if (status === 'selesai') {
      aksiKode = 'cetak_struk';
      aksiLabel = 'Cetak Struk';
    }

    return {
      status: status,
      metode: metode,
      metodeLabel: metode === 'qris' ? 'QRIS' : 'Tunai',
      isQris: metode === 'qris',
      isPaid: isPaid,
      dataFilter: dataFilter,
      badgeStatusClass: badgeStatusClass,
      badgeStatusText: badgeStatusText,
      badgeBayarClass: badgeBayarClass,
      badgeBayarText: badgeBayarText,
      aksiKode: aksiKode,
      aksiLabel: aksiLabel
    };
  }

  function makeSecondaryActionButton(row, pres) {
    if (!pres || !pres.aksiKode || !pres.aksiLabel) return null;
    var btn = document.createElement('button');
    btn.type = 'button';
    if (pres.aksiKode === 'cetak_struk') {
      btn.className = 'btn-action-outline btn-print-order';
      btn.setAttribute('data-order-id', String(row.id));
      btn.textContent = pres.aksiLabel;
      return btn;
    }
    btn.className = 'btn-action-outline btn-open-modal';
    btn.setAttribute('data-order-id', String(row.id));
    btn.setAttribute('data-order-nomor', String(row.nomor || ''));
    btn.setAttribute('data-aksi', pres.aksiKode);
    btn.textContent = pres.aksiLabel;
    return btn;
  }

  function fetchOrderDetailData(apiUrl, orderId) {
    var numId = parseInt(String(orderId || '0'), 10);
    if (!apiUrl || !numId || numId <= 0) {
      return Promise.resolve({ ok: false, data: null, message: 'ID pesanan tidak valid.' });
    }
    return fetch(apiUrl + '?action=show&id=' + encodeURIComponent(String(numId)), {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    })
      .then(function (res) {
        return res.json().catch(function () { return null; }).then(function (json) {
          if (!res.ok || !json || !json.success || !json.data) {
            return {
              ok: false,
              data: null,
              message: (json && json.message) || 'Gagal memuat detail pesanan.'
            };
          }
          return { ok: true, data: json.data, message: json.message || '' };
        });
      })
      .catch(function () {
        return { ok: false, data: null, message: 'Gagal menghubungi API detail pesanan.' };
      });
  }

  function patchOrderStatus(apiUrl, orderId, newStatus) {
    var csrfInput = document.querySelector('input[name="csrf_token"]');
    var csrfToken = csrfInput ? csrfInput.value : '';
    var numId = parseInt(String(orderId || '0'), 10);
    if (!apiUrl || !numId || numId <= 0) {
      return Promise.resolve({ ok: false, data: null, message: 'ID pesanan tidak valid.' });
    }
    return fetch(apiUrl + '?action=update&id=' + encodeURIComponent(String(numId)), {
      method: 'PATCH',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrfToken
      },
      body: JSON.stringify({ status: newStatus })
    })
      .then(function (res) {
        return res.json().catch(function () { return null; }).then(function (json) {
          return {
            ok: Boolean(res.ok && json && json.success),
            data: (json && json.data) || null,
            message: (json && json.message) || (res.ok ? 'Status pesanan berhasil diperbarui.' : 'Gagal memperbarui status pesanan.')
          };
        });
      })
      .catch(function () {
        return { ok: false, data: null, message: 'Koneksi ke server API gagal. Silakan coba lagi.' };
      });
  }

  function fetchSnapshot(pageUrl, status, q, hal, per, tanggal) {
    if (!pageUrl) {
      return Promise.resolve({ ok: false, status: 0, json: null });
    }
    var url = new URL(pageUrl, window.location.origin);
    url.searchParams.set('ajax', '1');
    if (tanggal) {
      url.searchParams.set('tanggal', tanggal);
    } else {
      url.searchParams.delete('tanggal');
    }
    if (status && status !== 'semua') {
      url.searchParams.set('status', status);
    } else {
      url.searchParams.delete('status');
    }
    if (q) {
      url.searchParams.set('q', q);
    } else {
      url.searchParams.delete('q');
    }
    if (per && per !== 10) {
      url.searchParams.set('per', String(per));
    } else {
      url.searchParams.delete('per');
    }
    if (hal && hal > 1) {
      url.searchParams.set('hal', String(hal));
    } else {
      url.searchParams.delete('hal');
    }

    return fetch(url.pathname + url.search, {
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      }
    })
      .then(function (res) {
        return res.json().catch(function () { return null; }).then(function (json) {
          return {
            ok: Boolean(res.ok && json && json.success),
            status: res.status,
            json: json
          };
        });
      })
      .catch(function () {
        return { ok: false, status: 0, json: null };
      });
  }

  function submitFormAjax(formEl) {
    var actionUrl = formEl
      ? ((typeof formEl.getAttribute === 'function' ? formEl.getAttribute('action') : '') || formEl.action || '')
      : '';
    if (!formEl || !actionUrl || typeof FormData === 'undefined') {
      return Promise.resolve({ ok: false, status: 0, json: null });
    }
    return fetch(actionUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: new FormData(formEl)
    })
      .then(function (res) {
        return res.json().catch(function () { return null; }).then(function (json) {
          return {
            ok: Boolean(res.ok && json && json.success),
            status: res.status,
            json: json
          };
        });
      })
      .catch(function () {
        return { ok: false, status: 0, json: null };
      });
  }

  function updateTabCountsAndBell(tabCounts, pageRoute, statusFilter, cari, perHalaman, tanggal) {
    var counts = tabCounts || {};
    document.querySelectorAll('.filter-tab[data-filter-key]').forEach(function (tab) {
      var key = tab.getAttribute('data-filter-key') || '';
      var label = TAB_LABELS[key] || key;
      var val = Number(counts[key] || 0);
      tab.textContent = label + ' (' + val + ')';
      tab.href = buildAntreanUrl(pageRoute, key, cari, 1, perHalaman, tanggal);
      tab.classList.toggle('active', key === statusFilter);
      if (key === 'batal') {
        tab.style.display = (val > 0 || statusFilter === 'batal') ? '' : 'none';
      }
    });

    var bellBtn = document.getElementById('btnBellPending');
    if (bellBtn) {
      var belumBayar = Number(counts.menunggu || 0);
      var bellLabel = belumBayar > 0
        ? (belumBayar + ' pesanan menunggu pembayaran')
        : 'Tidak ada pesanan menunggu pembayaran';
      bellBtn.title = bellLabel;
      bellBtn.setAttribute('aria-label', bellLabel);
      var bellBadge = bellBtn.querySelector('.bell-badge');
      if (bellBadge) {
        bellBadge.style.display = belumBayar > 0 ? '' : 'none';
      }
    }
  }

  function renderSnapshotTable(tbody, rows, emptyColspan, statusFilter, cari, renderRowFn, tanggal) {
    if (!tbody) return;
    while (tbody.firstChild) tbody.removeChild(tbody.firstChild);
    if (!Array.isArray(rows) || rows.length === 0) {
      var emptyTr = document.createElement('tr');
      emptyTr.id = 'emptyServerRow';
      var emptyTd = document.createElement('td');
      emptyTd.colSpan = emptyColspan || 8;
      emptyTd.className = 'empty-table-cell';
      if (statusFilter !== 'semua' || (cari && cari !== '')) {
        emptyTd.textContent = 'Tidak ada pesanan yang cocok dengan filter atau pencarian ini.';
      } else if (tanggal) {
        emptyTd.textContent = 'Belum ada pesanan pada tanggal ini.';
      } else {
        emptyTd.textContent = 'Belum ada pesanan yang masuk hari ini.';
      }
      emptyTr.appendChild(emptyTd);
      tbody.appendChild(emptyTr);
      return;
    }

    rows.forEach(function (row) {
      tbody.appendChild(renderRowFn(row));
    });
  }

  function renderSimpleOrderItems(container, items, hidePrices) {
    if (!container) return;
    while (container.firstChild) {
      container.removeChild(container.firstChild);
    }
    if (!Array.isArray(items) || items.length === 0) {
      var empty = document.createElement('div');
      empty.className = 'detail-item-sub';
      empty.textContent = 'Tidak ada rincian item.';
      container.appendChild(empty);
      return;
    }

    items.forEach(function (item) {
      var row = document.createElement('div');
      row.className = 'detail-item-row';

      var left = document.createElement('div');
      var title = document.createElement('div');
      title.style.fontWeight = '600';
      title.textContent = String(item.jumlah || 0) + 'x ' + String(item.nama_menu || '-');
      left.appendChild(title);

      if (item.catatan) {
        var note = document.createElement('div');
        note.className = 'detail-item-sub';
        note.textContent = String(item.catatan);
        left.appendChild(note);
      }

      var itemNote = String(item.catatan_item || '').trim();
      if (itemNote !== '') {
        var extraNote = document.createElement('div');
        extraNote.className = 'detail-item-sub';
        extraNote.textContent = 'Catatan item: ' + itemNote;
        left.appendChild(extraNote);
      }

      row.appendChild(left);
      if (!hidePrices) {
        var right = document.createElement('div');
        right.className = 'detail-item-price';
        right.style.fontWeight = '600';
        right.style.whiteSpace = 'nowrap';
        right.textContent = formatRupiah(item.subtotal || 0);
        row.appendChild(right);
      }
      container.appendChild(row);
    });
  }

  /**
   * Render daftar item bergambar + kustomisasi untuk modal 2 kolom di halaman Pesanan.
   */
  function renderVerifyModalItems(container, items, assetsBaseUrl, hidePrices, hideImages) {
    if (!container) return;
    while (container.firstChild) {
      container.removeChild(container.firstChild);
    }
    if (!Array.isArray(items) || items.length === 0) {
      var empty = document.createElement('div');
      empty.className = 'verify-item-vars';
      empty.textContent = 'Tidak ada rincian item.';
      container.appendChild(empty);
      return;
    }

    var base = String(assetsBaseUrl || '');
    if (base !== '' && base.charAt(base.length - 1) !== '/') {
      base += '/';
    }

    items.forEach(function (it) {
      var entry = document.createElement('div');
      entry.className = 'verify-item-entry';

      var head = document.createElement('div');
      head.className = 'verify-item-head';

      if (!hideImages) {
        var rawImg = String(it.image || 'images/logo.png');
        var imgSrc = /^https?:\/\//i.test(rawImg) ? rawImg : (base + rawImg.replace(/^\/+/, ''));
        var img = document.createElement('img');
        img.className = 'verify-item-thumb';
        img.src = imgSrc;
        img.alt = String(it.nama_menu || '');
        head.appendChild(img);
      }

      var info = document.createElement('div');
      var opt = it.options || {};
      var sizeSuffix = opt.size ? ' (' + String(opt.size) + ')' : '';

      var title = document.createElement('div');
      title.className = 'verify-item-title';
      title.textContent = String(it.jumlah || 0) + ' \u00d7 ' + String(it.nama_menu || '-') + sizeSuffix;

      info.appendChild(title);
      if (!hidePrices) {
        var price = document.createElement('div');
        price.className = 'verify-item-price';
        price.textContent = formatRupiah(it.subtotal || 0);
        info.appendChild(price);
      }
      head.appendChild(info);
      entry.appendChild(head);

      var lines = [];
      if (Array.isArray(opt.variants) && opt.variants.length > 0) {
        lines.push(opt.variants.join(' | '));
      }
      if (Array.isArray(opt.addons) && opt.addons.length > 0) {
        var addonText = opt.addons.map(function (a) {
          var label = String(a.label || '');
          return (!hidePrices && a.price) ? (label + ' (+' + formatRupiah(a.price) + ')') : label;
        }).join(', ');
        lines.push('Tambahan: ' + addonText);
      }
      if (lines.length === 0 && (opt.raw || it.catatan)) {
        lines.push(String(opt.raw || it.catatan));
      }
      var itemNote = String(it.catatan_item || '').trim();
      if (itemNote !== '') {
        lines.push('Catatan item: ' + itemNote);
      }

      if (lines.length > 0) {
        var varsDiv = document.createElement('div');
        varsDiv.className = 'verify-item-vars';
        lines.forEach(function (ln) {
          var d = document.createElement('div');
          d.textContent = ln;
          varsDiv.appendChild(d);
        });
        entry.appendChild(varsDiv);
      }

      container.appendChild(entry);
    });
  }

  function summarizeOrderItems(items) {
    if (!Array.isArray(items) || items.length === 0) {
      return { ringkasan: '-', jumlah: 0 };
    }
    var names = [];
    var totalQty = 0;
    items.forEach(function (it) {
      if (it.nama_menu) names.push(String(it.nama_menu));
      totalQty += Number(it.jumlah) || 0;
    });
    return {
      ringkasan: names.length > 0 ? names.join(' + ') : '-',
      jumlah: totalQty
    };
  }

  function renderPagination(paginationInfo, paginationCtrl, pageRoute, statusKey, halAktif, perHalaman, totalData, jumlahDitampilkan, q, tanggal) {
    var totalHalaman = Math.max(1, Math.ceil(totalData / perHalaman));
    var dari   = totalData > 0 && jumlahDitampilkan > 0 ? ((halAktif - 1) * perHalaman) + 1 : 0;
    var sampai = totalData > 0 && jumlahDitampilkan > 0 ? (dari + jumlahDitampilkan - 1) : 0;
    var cariVal = typeof q === 'string' ? q : '';

    if (paginationInfo) {
      while (paginationInfo.firstChild) paginationInfo.removeChild(paginationInfo.firstChild);
      if (totalData > 0 && jumlahDitampilkan > 0) {
        paginationInfo.appendChild(document.createTextNode('Menampilkan '));
        var sRange = document.createElement('strong');
        sRange.textContent = dari + '\u2013' + sampai;
        paginationInfo.appendChild(sRange);
        paginationInfo.appendChild(document.createTextNode(' dari '));
        var sTotal = document.createElement('strong');
        sTotal.textContent = String(totalData);
        paginationInfo.appendChild(sTotal);
        paginationInfo.appendChild(document.createTextNode(' transaksi'));
      } else {
        paginationInfo.appendChild(document.createTextNode('Menampilkan '));
        var sZero1 = document.createElement('strong');
        sZero1.textContent = '0';
        paginationInfo.appendChild(sZero1);
        paginationInfo.appendChild(document.createTextNode(' dari '));
        var sZero2 = document.createElement('strong');
        sZero2.textContent = '0';
        paginationInfo.appendChild(sZero2);
        paginationInfo.appendChild(document.createTextNode(' transaksi'));
      }
    }

    if (!paginationCtrl) return;
    while (paginationCtrl.firstChild) paginationCtrl.removeChild(paginationCtrl.firstChild);

    if (totalHalaman <= 1) {
      paginationCtrl.style.display = 'none';
      return;
    }
    paginationCtrl.style.display = 'flex';

    function makePageLink(targetHal, label) {
      var a = document.createElement('a');
      a.href = buildAntreanUrl(pageRoute, statusKey, cariVal, targetHal, perHalaman, tanggal);
      a.className = 'page-btn';
      a.setAttribute('data-page-target', String(targetHal));
      a.textContent = label;
      return a;
    }

    function makeDisabledPage(label) {
      var span = document.createElement('span');
      span.className = 'page-btn disabled';
      span.setAttribute('aria-disabled', 'true');
      span.textContent = label;
      return span;
    }

    if (halAktif > 1) {
      paginationCtrl.appendChild(makePageLink(halAktif - 1, '\u2039 Sebelumnya'));
    } else {
      paginationCtrl.appendChild(makeDisabledPage('\u2039 Sebelumnya'));
    }

    var slots = [];
    if (totalHalaman <= 7) {
      for (var p = 1; p <= totalHalaman; p++) slots.push(p);
    } else {
      var candMap = {};
      [1, 2, halAktif - 1, halAktif, halAktif + 1, totalHalaman - 1, totalHalaman].forEach(function (n) {
        if (n >= 1 && n <= totalHalaman) candMap[n] = true;
      });
      var cands = Object.keys(candMap).map(Number).sort(function (a, b) { return a - b; });
      var prev = 0;
      cands.forEach(function (n) {
        if (prev > 0 && (n - prev) > 1) slots.push('...');
        slots.push(n);
        prev = n;
      });
    }

    slots.forEach(function (slot) {
      if (slot === '...') {
        var elip = document.createElement('span');
        elip.className = 'page-ellipsis';
        elip.setAttribute('aria-hidden', 'true');
        elip.textContent = '\u2026';
        paginationCtrl.appendChild(elip);
      } else if (slot === halAktif) {
        var cur = document.createElement('span');
        cur.className = 'page-btn active';
        cur.setAttribute('aria-current', 'page');
        cur.textContent = String(slot);
        paginationCtrl.appendChild(cur);
      } else {
        paginationCtrl.appendChild(makePageLink(slot, String(slot)));
      }
    });

    if (halAktif < totalHalaman) {
      paginationCtrl.appendChild(makePageLink(halAktif + 1, 'Berikutnya \u203a'));
    } else {
      paginationCtrl.appendChild(makeDisabledPage('Berikutnya \u203a'));
    }
  }

  function initHeaderDropdownsAndClock() {
    var dropdownWrapper = document.getElementById('profileDropdownWrapper');
    var dropdownBtn     = document.getElementById('profileDropdownBtn');
    var dateWrapper     = document.getElementById('dateDropdownWrapper');
    var dateFilterBtn   = document.getElementById('dateFilterBtn');
    var sidebarToggle   = document.getElementById('btnKasirSidebarToggle');
    var kasirSidebar    = document.querySelector('.kasir-sidebar:not(.owner-sidebar)');

    if (sidebarToggle && kasirSidebar) {
      var backdrop = document.querySelector('.kasir-sidebar-backdrop');
      if (!backdrop) {
        backdrop = document.createElement('div');
        backdrop.className = 'kasir-sidebar-backdrop';
        document.body.appendChild(backdrop);
      }
      var closeSidebar = function () {
        kasirSidebar.classList.remove('open');
        backdrop.classList.remove('active');
        sidebarToggle.setAttribute('aria-expanded', 'false');
      };
      sidebarToggle.addEventListener('click', function (e) {
        e.stopPropagation();
        var opened = kasirSidebar.classList.toggle('open');
        backdrop.classList.toggle('active', opened);
        sidebarToggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
      });
      backdrop.addEventListener('click', closeSidebar);
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeSidebar();
      });
    }

    if (dropdownBtn && dropdownWrapper) {
      dropdownBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        if (dateWrapper) {
          dateWrapper.classList.remove('active');
          if (dateFilterBtn) dateFilterBtn.setAttribute('aria-expanded', 'false');
        }
        var isActive = dropdownWrapper.classList.toggle('active');
        dropdownBtn.setAttribute('aria-expanded', isActive ? 'true' : 'false');
      });

      document.addEventListener('click', function (e) {
        if (!dropdownWrapper.contains(e.target)) {
          dropdownWrapper.classList.remove('active');
          dropdownBtn.setAttribute('aria-expanded', 'false');
        }
      });

      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
          dropdownWrapper.classList.remove('active');
          dropdownBtn.setAttribute('aria-expanded', 'false');
        }
      });
    }

    if (dateFilterBtn && dateWrapper) {
      dateFilterBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        if (dropdownWrapper) {
          dropdownWrapper.classList.remove('active');
          if (dropdownBtn) dropdownBtn.setAttribute('aria-expanded', 'false');
        }
        var isDateActive = dateWrapper.classList.toggle('active');
        dateFilterBtn.setAttribute('aria-expanded', isDateActive ? 'true' : 'false');
      });

      document.addEventListener('click', function (e) {
        if (!dateWrapper.contains(e.target)) {
          dateWrapper.classList.remove('active');
          dateFilterBtn.setAttribute('aria-expanded', 'false');
        }
      });

      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
          dateWrapper.classList.remove('active');
          dateFilterBtn.setAttribute('aria-expanded', 'false');
        }
      });

      var bulanIndo = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
      var lastIso = '';
      function pad2(n) { return String(n).padStart(2, '0'); }
      function toIso(d) { return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()); }
      function toIndo(d) { return pad2(d.getDate()) + ' ' + bulanIndo[d.getMonth()] + ' ' + d.getFullYear(); }

      function tickRealtimeDate() {
        var now  = new Date();
        var yest = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
        var tIso = toIso(now);
        var yIso = toIso(yest);
        var hm   = pad2(now.getHours()) + ':' + pad2(now.getMinutes());

        if (dateFilterBtn.getAttribute('data-live-date') === '1') {
          var sp = dateFilterBtn.querySelector('span');
          if (sp) sp.textContent = 'Hari Ini, ' + toIndo(now) + ' \u2022 ' + hm;
        }
        if (tIso !== lastIso) {
          var presets = dateWrapper.querySelectorAll('.date-preset-item');
          if (presets[0] && presets[0].querySelector('small')) presets[0].querySelector('small').textContent = toIndo(now);
          if (presets[1]) {
            if (presets[1].querySelector('small')) presets[1].querySelector('small').textContent = toIndo(yest);
            try {
              var u = new URL(presets[1].href, window.location.origin);
              u.searchParams.set('tanggal', yIso);
              presets[1].href = u.pathname + u.search;
            } catch (err) {}
          }
          var inp = document.getElementById('inputFilterTanggal');
          if (inp) {
            inp.min = getMinHistoryDateIso();
            inp.max = tIso;
            if (dateFilterBtn.getAttribute('data-live-date') === '1' && lastIso !== '') inp.value = tIso;
          }
          lastIso = tIso;
        }
      }
      tickRealtimeDate();
      setInterval(tickRealtimeDate, 1000);
    }
  }

  /**
   * Inisialisasi modal Konfirmasi Pembayaran Tunai (2 kolom + kalkulator kembalian).
   * Dipakai bersama oleh dashboard.js dan pesanan.js agar UI & perhitungannya 100% konsisten.
   */
  function initTunaiVerifyModal(opts) {
    var cfg                   = opts || {};
    var apiUrl                = cfg.apiUrl || '';
    var assetsUrl             = cfg.assetsUrl || '';
    var toastContainer        = cfg.toastContainer || null;
    var tunaiVerifyModal      = document.getElementById('tunaiVerifyModal');
    var tunaiVerifyForm       = document.getElementById('tunaiVerifyForm');
    var tunaiPesananIdInput   = document.getElementById('tunaiPesananId');
    var btnCloseTunaiModal    = document.getElementById('btnCloseTunaiModal');
    var btnCancelTunaiModal   = document.getElementById('btnCancelTunaiModal');
    var btnCancelFromTunai    = document.getElementById('btnCancelOrderFromTunai');
    var inputUangDiterima     = document.getElementById('inputUangDiterima');
    var tvKembalian           = document.getElementById('tvKembalian');
    var cashErrorMsg          = document.getElementById('cashErrorMsg');
    var btnSubmitTunaiSuccess = document.getElementById('btnSubmitTunaiSuccess');

    if (!tunaiVerifyModal) {
      return { open: function () {}, close: function () {} };
    }

    var activeTunaiOrder = null;
    var activeTunaiTotal = 0;
    var tunaiLoading     = false;
    var tunaiSubmitting  = false;

    function formatPelangganLine(order) {
      var nama  = String(order.nama_pelanggan || '-');
      var email = String(order.email_pelanggan || '');
      return email !== '' ? (nama + ' (' + email + ')') : nama;
    }

    function hitungKembalianTunai() {
      if (!inputUangDiterima) return;
      if (tunaiLoading || activeTunaiTotal <= 0) {
        if (btnSubmitTunaiSuccess) btnSubmitTunaiSuccess.disabled = true;
        return;
      }

      var diterima = parseAngka(inputUangDiterima.value);
      if (diterima < activeTunaiTotal) {
        var kurang = activeTunaiTotal - diterima;
        if (tvKembalian) {
          tvKembalian.textContent = 'Rp 0';
          tvKembalian.style.color = '#8C7E74';
        }
        if (cashErrorMsg) {
          cashErrorMsg.textContent = 'Uang diterima kurang ' + formatRupiah(kurang) + ' dari total pembayaran.';
          cashErrorMsg.style.display = 'block';
        }
        if (btnSubmitTunaiSuccess) btnSubmitTunaiSuccess.disabled = true;
      } else {
        var kembalian = diterima - activeTunaiTotal;
        if (tvKembalian) {
          tvKembalian.textContent = formatRupiah(kembalian);
          tvKembalian.style.color = '#15803D';
        }
        if (cashErrorMsg) {
          cashErrorMsg.style.display = 'none';
        }
        if (btnSubmitTunaiSuccess) btnSubmitTunaiSuccess.disabled = false;
      }
    }

    function closeTunaiModal() {
      tunaiVerifyModal.classList.remove('active');
      tunaiLoading = false;
      tunaiSubmitting = false;
      activeTunaiOrder = null;
      if (btnSubmitTunaiSuccess) {
        btnSubmitTunaiSuccess.disabled = false;
        btnSubmitTunaiSuccess.textContent = 'Konfirmasi Pembayaran';
      }
    }

    function openTunaiModal(orderId) {
      var numId = parseInt(String(orderId || '0'), 10);
      if (!apiUrl || !numId || numId <= 0) return;

      tunaiLoading = true;
      tunaiSubmitting = false;
      activeTunaiOrder = null;
      activeTunaiTotal = 0;
      if (tunaiPesananIdInput) tunaiPesananIdInput.value = String(numId);
      if (typeof cfg.onBeforeSubmit === 'function') cfg.onBeforeSubmit(tunaiVerifyForm);

      setText('tvOrderId', 'Memuat...');
      setText('tvCustomer', '-');
      setText('tvMeja', '-');
      setText('tvItemSummary', '-');
      setText('tvDurasi', '-');
      setText('tvCatatan', 'Tidak ada');
      setText('tvSubtotal', 'Rp 0');
      setText('tvPajak', 'Rp 0');
      setText('tvTotal', 'Rp 0');
      if (tvKembalian) {
        tvKembalian.textContent = 'Rp 0';
        tvKembalian.style.color = '#15803D';
      }
      if (cashErrorMsg) cashErrorMsg.style.display = 'none';
      if (btnSubmitTunaiSuccess) {
        btnSubmitTunaiSuccess.disabled = true;
        btnSubmitTunaiSuccess.textContent = 'Memuat...';
      }
      if (btnCancelFromTunai) btnCancelFromTunai.style.display = 'none';

      var tvItemsList = document.getElementById('tvItemsList');
      if (tvItemsList) {
        while (tvItemsList.firstChild) tvItemsList.removeChild(tvItemsList.firstChild);
        var loadingNode = document.createElement('div');
        loadingNode.className = 'verify-item-vars';
        loadingNode.textContent = 'Mengambil rincian pesanan...';
        tvItemsList.appendChild(loadingNode);
      }

      tunaiVerifyModal.classList.add('active');

      fetchOrderDetailData(apiUrl, numId).then(function (result) {
        if (!result.ok || !result.data) {
          closeTunaiModal();
          showToast(toastContainer, 'galat', result.message || 'Gagal memuat detail pesanan.');
          return;
        }

        var order = result.data;
        var pres  = mapOrderPresentation(order);
        if (pres.status !== 'menunggu_pembayaran' || pres.isQris) {
          closeTunaiModal();
          showToast(toastContainer, 'info', 'Pesanan ' + (order.number || ('#' + order.id)) + ' sudah tidak menunggu pembayaran tunai.');
          if (typeof cfg.onStaleOrder === 'function') cfg.onStaleOrder();
          return;
        }

        var sum = summarizeOrderItems(order.items || []);

        tunaiLoading = false;
        activeTunaiOrder = { id: order.id, nomor: order.number };
        activeTunaiTotal = Number(order.total_harga) || 0;
        if (tunaiPesananIdInput) tunaiPesananIdInput.value = String(order.id);

        setText('tvOrderId', order.number || ('#' + order.id));
        setText('tvCustomer', formatPelangganLine(order));
        setText('tvMeja', String(order.no_meja || '-'));
        setText('tvItemSummary', sum.ringkasan + ' (' + sum.jumlah + ' item)');
        setText('tvDurasi', order.waktu_pemesanan || '-');
        setText('tvCatatan', order.catatan || 'Tidak ada');
        setText('tvSubtotal', formatRupiah(order.subtotal || 0));
        setText('tvPajak', formatRupiah(order.tax || 0));
        setText('tvTotal', formatRupiah(activeTunaiTotal));

        var badgeBayar = document.getElementById('tvBadgeBayar');
        if (badgeBayar) {
          badgeBayar.className = 'badge-pill ' + pres.badgeBayarClass;
          badgeBayar.textContent = pres.badgeBayarText;
        }
        var badgeStatus = document.getElementById('tvBadgeStatus');
        if (badgeStatus) {
          badgeStatus.className = 'badge-pill ' + pres.badgeStatusClass;
          badgeStatus.textContent = pres.badgeStatusText;
        }

        if (btnCancelFromTunai) {
          btnCancelFromTunai.style.display = order.status_pemesanan === 'menunggu_pembayaran' ? 'inline-block' : 'none';
        }

        renderVerifyModalItems(tvItemsList, order.items || [], assetsUrl);

        var defaultDiterima = activeTunaiTotal <= 30000
          ? 30000
          : Math.ceil(activeTunaiTotal / 10000) * 10000;
        if (inputUangDiterima) {
          inputUangDiterima.value = formatRibuan(defaultDiterima);
        }
        if (btnSubmitTunaiSuccess) {
          btnSubmitTunaiSuccess.textContent = 'Konfirmasi Pembayaran';
        }
        hitungKembalianTunai();
      });
    }

    if (inputUangDiterima) {
      inputUangDiterima.addEventListener('input', function () {
        var angka = parseAngka(inputUangDiterima.value);
        inputUangDiterima.value = angka > 0 ? formatRibuan(angka) : '';
        hitungKembalianTunai();
      });
    }

    tunaiVerifyModal.querySelectorAll('.cash-chip').forEach(function (chip) {
      chip.addEventListener('click', function () {
        var raw = chip.getAttribute('data-nominal');
        var nominal = raw === 'pas' ? activeTunaiTotal : parseInt(raw || '0', 10);
        if (inputUangDiterima && nominal > 0) {
          inputUangDiterima.value = formatRibuan(nominal);
          hitungKembalianTunai();
        }
      });
    });

    if (tunaiVerifyForm) {
      tunaiVerifyForm.addEventListener('submit', function (e) {
        e.preventDefault();
        if (tunaiSubmitting || tunaiLoading) {
          return;
        }
        var diterima = inputUangDiterima ? parseAngka(inputUangDiterima.value) : 0;
        var pid      = tunaiPesananIdInput ? parseInt(tunaiPesananIdInput.value || '0', 10) : 0;
        if (pid <= 0 || activeTunaiTotal <= 0) {
          if (cashErrorMsg) {
            cashErrorMsg.textContent = 'Data pesanan tidak valid atau belum dimuat. Tutup lalu buka ulang modal.';
            cashErrorMsg.style.display = 'block';
          }
          return;
        }
        if (diterima < activeTunaiTotal) {
          hitungKembalianTunai();
          return;
        }
        if (cashErrorMsg) cashErrorMsg.style.display = 'none';
        var hiddenCash = document.getElementById('tunaiUangDiterimaHidden');
        if (hiddenCash) hiddenCash.value = String(diterima);
        try {
          if (typeof cfg.onBeforeSubmit === 'function') cfg.onBeforeSubmit(tunaiVerifyForm);
        } catch (err) {}
        tunaiSubmitting = true;
        if (btnSubmitTunaiSuccess) {
          btnSubmitTunaiSuccess.disabled = true;
          btnSubmitTunaiSuccess.textContent = 'Memproses...';
        }

        submitFormAjax(tunaiVerifyForm).then(function (result) {
          tunaiSubmitting = false;
          var json = result.json;
          if (!result.ok) {
            if (btnSubmitTunaiSuccess) {
              btnSubmitTunaiSuccess.disabled = false;
              btnSubmitTunaiSuccess.textContent = 'Konfirmasi Pembayaran';
            }
            var errMsg = (json && json.flash && json.flash.pesan)
              || (json && json.message)
              || (result.status === 401
                ? 'Sesi login berakhir. Silakan muat ulang halaman dan login kembali.'
                : 'Gagal memproses pembayaran tunai. Silakan muat ulang halaman dan coba lagi.');
            if (cashErrorMsg) {
              cashErrorMsg.textContent = errMsg;
              cashErrorMsg.style.display = 'block';
            }
            showToast(toastContainer, 'galat', errMsg);
            if (json && json.snapshot && typeof cfg.onSuccess === 'function') {
              cfg.onSuccess(result);
            }
            return;
          }

          closeTunaiModal();
          if (json && json.flash && json.flash.pesan) {
            showToast(toastContainer, json.flash.tipe || 'sukses', json.flash.pesan);
          }
          if (typeof cfg.onSuccess === 'function') {
            cfg.onSuccess(result);
          }
        });
      });
    }

    if (btnCloseTunaiModal)  btnCloseTunaiModal.addEventListener('click', closeTunaiModal);
    if (btnCancelTunaiModal) btnCancelTunaiModal.addEventListener('click', closeTunaiModal);
    if (btnCancelFromTunai) {
      btnCancelFromTunai.addEventListener('click', function () {
        if (!activeTunaiOrder) return;
        var target = activeTunaiOrder;
        closeTunaiModal();
        if (typeof cfg.onCancelOrder === 'function') {
          cfg.onCancelOrder(target);
        }
      });
    }
    tunaiVerifyModal.addEventListener('click', function (e) {
      if (e.target === tunaiVerifyModal) closeTunaiModal();
    });

    return {
      open: openTunaiModal,
      close: closeTunaiModal
    };
  }

  /**
   * Sinkronisasi antrean pesanan otomatis via AJAX polling ringan (tanpa reload halaman).
   * Otomatis jeda saat tab tidak aktif, modal/dropdown tanggal terbuka, fokus pencarian, atau refresh manual.
   */
  function initAntreanAutoPolling(opts) {
    var cfg     = opts || {};
    var pageUrl = cfg.pageUrl || '';
    if (!pageUrl) {
      return {
        markStateChanged: function () {},
        syncSnapshot: function () {},
        stop: function () {}
      };
    }

    var intervalMs     = Math.max(3000, Number(cfg.intervalMs) || 6000);
    var inFlight       = false;
    var stopped        = false;
    var generation     = 0;
    var timerId        = null;
    var lastSig        = '';
    var lastTotalSemua = null;

    if (cfg.initialTabCounts && typeof cfg.initialTabCounts.semua !== 'undefined') {
      lastTotalSemua = Number(cfg.initialTabCounts.semua) || 0;
    }

    function buildSignature(snapshot) {
      if (!snapshot) return '';
      var pag   = snapshot.paginasi || {};
      var items = Array.isArray(pag.items) ? pag.items : [];
      var rowPart = items.map(function (r) {
        return [
          r.id,
          r.status_pemesanan,
          r.status_pembayaran,
          r.metode_pembayaran,
          r.total_harga
        ].join(':');
      }).join('|');
      var tc = snapshot.tabCounts || {};
      var tabPart = ['semua', 'menunggu', 'diproses', 'siap', 'selesai', 'batal']
        .map(function (k) { return Number(tc[k] || 0); })
        .join(',');
      var an = snapshot.analitik || {};
      var anPart = [an.total_hari_ini || 0, an.selesai_hari_ini || 0, an.total_item_lunas || 0].join(',');

      return [
        snapshot.tanggal || '',
        snapshot.status || '',
        snapshot.q || '',
        snapshot.hal || 1,
        snapshot.per || 10,
        pag.total || 0,
        tabPart,
        anPart,
        rowPart
      ].join('#');
    }

    function isUiBusy() {
      if (document.hidden) return true;
      if (document.querySelector('.modal-overlay.active')) return true;
      if (document.querySelector('#dateDropdownWrapper.active')) return true;
      var activeEl = document.activeElement;
      if (activeEl && activeEl.id === 'searchPesanan') return true;
      if (typeof cfg.isBusy === 'function' && cfg.isBusy()) return true;
      return false;
    }

    function canPollNow() {
      if (stopped || inFlight || isUiBusy()) return false;
      if (typeof cfg.shouldPoll === 'function' && !cfg.shouldPoll()) return false;
      return true;
    }

    function syncSnapshot(snapshot) {
      if (!snapshot) return;
      lastSig = buildSignature(snapshot);
      if (snapshot.tabCounts && typeof snapshot.tabCounts.semua !== 'undefined') {
        lastTotalSemua = Number(snapshot.tabCounts.semua) || 0;
      }
    }

    function markStateChanged() {
      generation += 1;
    }

    function stop() {
      stopped = true;
      if (timerId !== null) {
        clearInterval(timerId);
        timerId = null;
      }
      document.removeEventListener('visibilitychange', onVisibilityChange);
    }

    function tick() {
      if (!canPollNow()) return;
      var params  = typeof cfg.getParams === 'function' ? (cfg.getParams() || {}) : {};
      var pollGen = generation;
      inFlight = true;

      fetchSnapshot(
        pageUrl,
        params.status || 'semua',
        params.q || '',
        params.hal || 1,
        params.per || 10,
        params.tanggal || ''
      ).then(function (result) {
        inFlight = false;
        if (stopped || pollGen !== generation) return;
        if (result.status === 401 || result.status === 403) {
          stop();
          return;
        }
        if (!result.ok || !result.json || !result.json.snapshot) return;

        var snapshot  = result.json.snapshot;
        var nextTotal = snapshot.tabCounts && typeof snapshot.tabCounts.semua !== 'undefined'
          ? (Number(snapshot.tabCounts.semua) || 0)
          : null;
        var newOrders = (lastTotalSemua !== null && nextTotal !== null && nextTotal > lastTotalSemua)
          ? (nextTotal - lastTotalSemua)
          : 0;
        var nextSig    = buildSignature(snapshot);
        var hasChanges = nextSig !== lastSig;

        syncSnapshot(snapshot);

        if (hasChanges && typeof cfg.onSnapshot === 'function') {
          cfg.onSnapshot(snapshot, { newOrders: newOrders });
        }
        if (newOrders > 0 && cfg.toastContainer) {
          showToast(
            cfg.toastContainer,
            'info',
            newOrders === 1
              ? '1 pesanan baru masuk ke antrean.'
              : String(newOrders) + ' pesanan baru masuk ke antrean.'
          );
        }
      });
    }

    function onVisibilityChange() {
      if (!document.hidden && !stopped) {
        tick();
      }
    }

    timerId = setInterval(tick, intervalMs);
    document.addEventListener('visibilitychange', onVisibilityChange);

    return {
      markStateChanged: markStateChanged,
      syncSnapshot: syncSnapshot,
      stop: stop
    };
  }

  window.QuickBrewKasir = {
    FILTER_TO_API_STATUS: FILTER_TO_API_STATUS,
    ACTION_COPY: ACTION_COPY,
    formatRibuan: formatRibuan,
    formatRupiah: formatRupiah,
    parseAngka: parseAngka,
    setText: setText,
    showToast: showToast,
    savePendingToast: savePendingToast,
    consumePendingToast: consumePendingToast,
    getLocalTodayIso: getLocalTodayIso,
    getMinHistoryDateIso: getMinHistoryDateIso,
    buildAntreanUrl: buildAntreanUrl,
    mapOrderPresentation: mapOrderPresentation,
    makeSecondaryActionButton: makeSecondaryActionButton,
    fetchOrderDetailData: fetchOrderDetailData,
    patchOrderStatus: patchOrderStatus,
    fetchSnapshot: fetchSnapshot,
    submitFormAjax: submitFormAjax,
    updateTabCountsAndBell: updateTabCountsAndBell,
    renderSnapshotTable: renderSnapshotTable,
    renderSimpleOrderItems: renderSimpleOrderItems,
    renderVerifyModalItems: renderVerifyModalItems,
    summarizeOrderItems: summarizeOrderItems,
    renderPagination: renderPagination,
    initHeaderDropdownsAndClock: initHeaderDropdownsAndClock,
    initTunaiVerifyModal: initTunaiVerifyModal,
    initAntreanAutoPolling: initAntreanAutoPolling
  };
})(window);
