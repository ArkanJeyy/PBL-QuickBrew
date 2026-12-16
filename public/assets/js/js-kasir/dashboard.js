// dashboard.js — QuickBrew Kasir
// Terintegrasi dengan public/api/kasir/pemesanan.php (detail, PATCH status)
// serta KasirController AJAX/PRG (bayar_tunai, cek_qris, snapshot live tanpa refresh).

(function () {
  'use strict';

  var K = window.QuickBrewKasir;
  if (!K) return;

  var antreanSection = document.getElementById('antreanSection');
  var pageRoute      = antreanSection ? (antreanSection.getAttribute('data-page-route') || 'kasir') : 'kasir';
  var pageUrl        = antreanSection ? (antreanSection.getAttribute('data-page-url') || '') : '';
  var apiUrl         = antreanSection ? (antreanSection.getAttribute('data-api-url') || '') : '';
  var assetsUrl      = antreanSection ? (antreanSection.getAttribute('data-assets-url') || '') : '';
  var tbody          = document.getElementById('antreanTbody');
  var paginationInfo = document.getElementById('paginationInfo');
  var paginationCtrl = document.getElementById('paginationControls');
  var toastContainer = document.getElementById('apiToastContainer');

  var state = {
    status: antreanSection ? (antreanSection.getAttribute('data-status') || 'semua') : 'semua',
    q:      antreanSection ? (antreanSection.getAttribute('data-q') || '') : '',
    per:    antreanSection ? (parseInt(antreanSection.getAttribute('data-per') || '10', 10) || 10) : 10,
    hal:    antreanSection ? (parseInt(antreanSection.getAttribute('data-hal') || '1', 10) || 1) : 1
  };

  var tabCounts = {};
  try {
    tabCounts = JSON.parse((antreanSection && antreanSection.getAttribute('data-counts')) || '{}') || {};
  } catch (e) {
    tabCounts = {};
  }

  K.consumePendingToast(toastContainer);

  var isManualRefreshing = false;
  var antreanPolling     = null;

  function buildDashboardUrl(status, q, hal, per) {
    return K.buildAntreanUrl(pageRoute, status, q, hal, per);
  }

  function syncReturnInputs(formEl) {
    if (!formEl) return;
    var rs = formEl.querySelector('input[name="return_status"]');
    var rq = formEl.querySelector('input[name="return_q"]');
    var rh = formEl.querySelector('input[name="return_hal"]');
    var rp = formEl.querySelector('input[name="return_per"]');
    if (rs) rs.value = state.status;
    if (rq) rq.value = state.q;
    if (rh) rh.value = String(state.hal);
    if (rp) rp.value = String(state.per);
  }

  function syncHiddenFormFields() {
    syncReturnInputs(document.getElementById('confirmModalForm'));
    syncReturnInputs(document.getElementById('tunaiVerifyForm'));

    var searchForm = document.getElementById('searchPesananForm');
    if (searchForm) {
      var statusHidden = searchForm.querySelector('input[name="status"]');
      if (state.status !== 'semua') {
        if (!statusHidden) {
          statusHidden = document.createElement('input');
          statusHidden.type = 'hidden';
          statusHidden.name = 'status';
          searchForm.appendChild(statusHidden);
        }
        statusHidden.value = state.status;
      } else if (statusHidden) {
        statusHidden.remove();
      }

      var perHidden = searchForm.querySelector('input[name="per"]');
      if (state.per !== 10) {
        if (!perHidden) {
          perHidden = document.createElement('input');
          perHidden.type = 'hidden';
          perHidden.name = 'per';
          searchForm.appendChild(perHidden);
        }
        perHidden.value = String(state.per);
      } else if (perHidden) {
        perHidden.remove();
      }

      var clearLink = searchForm.querySelector('.search-clear-btn');
      if (state.q !== '') {
        if (!clearLink) {
          clearLink = document.createElement('a');
          clearLink.className = 'search-clear-btn';
          clearLink.title = 'Hapus pencarian';
          clearLink.setAttribute('aria-label', 'Hapus pencarian');
          clearLink.textContent = '\u00d7';
          searchForm.appendChild(clearLink);
        }
        clearLink.href = buildDashboardUrl(state.status, '', 1, state.per);
      } else if (clearLink) {
        clearLink.remove();
      }
    }

    var perPageForm = document.getElementById('perPageForm');
    if (perPageForm) {
      var ppStatus = perPageForm.querySelector('input[name="status"]');
      if (state.status !== 'semua') {
        if (!ppStatus) {
          ppStatus = document.createElement('input');
          ppStatus.type = 'hidden';
          ppStatus.name = 'status';
          perPageForm.appendChild(ppStatus);
        }
        ppStatus.value = state.status;
      } else if (ppStatus) {
        ppStatus.remove();
      }

      var ppQ = perPageForm.querySelector('input[name="q"]');
      if (state.q !== '') {
        if (!ppQ) {
          ppQ = document.createElement('input');
          ppQ.type = 'hidden';
          ppQ.name = 'q';
          perPageForm.appendChild(ppQ);
        }
        ppQ.value = state.q;
      } else if (ppQ) {
        ppQ.remove();
      }
    }
  }

  function createSvgEl(tag, attrs) {
    var node = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.keys(attrs || {}).forEach(function (k) {
      node.setAttribute(k, String(attrs[k]));
    });
    return node;
  }

  function renderPerJamChart(perJamList) {
    var svg = document.getElementById('pesananPerJamSvg');
    if (!svg) return;
    while (svg.firstChild) svg.removeChild(svg.firstChild);

    var list = Array.isArray(perJamList) && perJamList.length > 0 ? perJamList.slice() : [];
    if (list.length === 0) {
      for (var slot = 0; slot <= 7; slot++) {
        list.push({ label: String(slot * 3).padStart(2, '0') + '.00', jumlah: 0 });
      }
    }

    var maxPerJam = 0;
    list.forEach(function (pj) {
      maxPerJam = Math.max(maxPerJam, Number(pj.jumlah || 0));
    });

    var yStep   = Math.max(1, Math.ceil(Math.max(maxPerJam, 7) / 7));
    var yMax    = yStep * 7;
    var xStart  = 42.0;
    var xEnd    = 310.0;
    var xSpan   = xEnd - xStart;
    var yTop    = 13.0;
    var yBottom = 111.0;
    var ySpan   = yBottom - yTop;

    for (var g = 0; g <= 7; g++) {
      var yGrid = 13 + g * 14;
      var yVal  = yMax - (g * yStep);
      var lblY  = createSvgEl('text', {
        x: 5,
        y: yGrid + 3,
        'font-size': '8.5',
        fill: '#8C7E74',
        'font-family': 'Poppins, sans-serif'
      });
      lblY.textContent = String(yVal);
      svg.appendChild(lblY);
      svg.appendChild(createSvgEl('line', {
        x1: 25,
        y1: yGrid,
        x2: 325,
        y2: yGrid,
        stroke: '#EFE8DF',
        'stroke-width': 1
      }));
    }

    var slotTotal = Math.max(1, list.length - 1);
    var points = list.map(function (pj, idx) {
      var val = Number(pj.jumlah || 0);
      var x   = Number((xStart + (idx / slotTotal) * xSpan).toFixed(1));
      var y   = Number((yBottom - (yMax > 0 ? (val / yMax) * ySpan : 0)).toFixed(1));
      return { x: x, y: y, val: val, label: String(pj.label || '') };
    });

    var xAxisIndices = [0, 2, 4, 6, 7];
    xAxisIndices.forEach(function (slotIdx) {
      var ptAxis = points[slotIdx];
      if (!ptAxis) return;
      svg.appendChild(createSvgEl('line', {
        x1: ptAxis.x,
        y1: 13,
        x2: ptAxis.x,
        y2: 111,
        stroke: '#EFE8DF',
        'stroke-width': 1
      }));
      var lblX = createSvgEl('text', {
        x: ptAxis.x,
        y: 126,
        'text-anchor': 'middle',
        'font-size': '8.5',
        fill: '#8C7E74',
        'font-family': 'Poppins, sans-serif'
      });
      lblX.textContent = ptAxis.label;
      svg.appendChild(lblX);
    });

    svg.appendChild(createSvgEl('polyline', {
      points: points.map(function (p) { return p.x + ',' + p.y; }).join(' '),
      fill: 'none',
      stroke: '#5A3E2B',
      'stroke-width': 2,
      'stroke-linecap': 'round',
      'stroke-linejoin': 'round'
    }));

    points.forEach(function (pt) {
      svg.appendChild(createSvgEl('circle', {
        cx: pt.x,
        cy: pt.y,
        r: '3.5',
        fill: '#5A3E2B'
      }));
      var lblVal = createSvgEl('text', {
        x: pt.x,
        y: Math.max(8, pt.y - 6),
        'text-anchor': 'middle',
        'font-size': '7.5',
        'font-weight': '600',
        fill: '#5A3E2B',
        'font-family': 'Poppins, sans-serif'
      });
      lblVal.textContent = String(pt.val);
      svg.appendChild(lblVal);
    });
  }

  function updateDashboardAnalytics(ringkas, analitik) {
    var perStatus = (ringkas && ringkas.per_status) || {};
    var statMap = {
      total_hari_ini: Number((analitik && analitik.total_hari_ini) || 0),
      diproses_aktif: Number(perStatus.diproses || 0) + Number(perStatus.siap || 0),
      belum_bayar: Number((ringkas && ringkas.belum_bayar) || 0),
      selesai_hari_ini: Number((analitik && analitik.selesai_hari_ini) || 0)
    };

    Object.keys(statMap).forEach(function (key) {
      var el = document.querySelector('.stat-number[data-stat-key="' + key + '"]');
      if (el) el.textContent = String(statMap[key]);
    });

    if (!analitik) return;
    renderPerJamChart(analitik.per_jam);
    var donutSvg = document.getElementById('donutChartSvg');
    var donutTotalText = document.getElementById('donutTotalText');
    var donutLegends = document.getElementById('donutChartLegends');
    var totalItemLunas = Number(analitik.total_item_lunas || 0);
    var itemPerKat = Array.isArray(analitik.item_per_kategori) ? analitik.item_per_kategori : [];

    if (donutTotalText) {
      donutTotalText.textContent = String(totalItemLunas);
    }

    var warnaKategori = {
      Makanan: '#5A3E2B',
      Minuman: '#C4A882',
      Dessert: '#E8D5BC'
    };
    var paletteCadangan = ['#5A3E2B', '#C4A882', '#E8D5BC', '#8C7E74', '#D97706'];
    var radius = 45.0;
    var circum = 2 * Math.PI * radius;

    if (donutSvg) {
      donutSvg.querySelectorAll('.donut-seg-circle').forEach(function (c) { c.remove(); });
      var holeCircle = donutSvg.querySelector('circle[fill="white"]');
      var offsetAkum = 0.0;
      itemPerKat.forEach(function (kat, idx) {
        var nama = String(kat.nama_kategori || '');
        var jumlah = Number(kat.jumlah_item || 0);
        var warna = warnaKategori[nama] || paletteCadangan[idx % paletteCadangan.length];
        var dashLen = (totalItemLunas > 0 && jumlah > 0) ? (jumlah / totalItemLunas) * circum : 0.0;
        if (dashLen > 0) {
          var seg = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
          seg.setAttribute('class', 'donut-seg-circle');
          seg.setAttribute('cx', '60');
          seg.setAttribute('cy', '60');
          seg.setAttribute('r', '45');
          seg.setAttribute('fill', 'none');
          seg.setAttribute('stroke', warna);
          seg.setAttribute('stroke-width', '20');
          seg.setAttribute('stroke-linecap', 'butt');
          seg.setAttribute('stroke-dasharray', dashLen.toFixed(2) + ' ' + Math.max(0, circum - dashLen).toFixed(2));
          seg.setAttribute('stroke-dashoffset', '-' + offsetAkum.toFixed(2));
          seg.setAttribute('transform', 'rotate(-90 60 60)');
          if (holeCircle) {
            donutSvg.insertBefore(seg, holeCircle);
          } else {
            donutSvg.appendChild(seg);
          }
          offsetAkum += dashLen;
        }
      });
    }

    if (donutLegends) {
      while (donutLegends.firstChild) donutLegends.removeChild(donutLegends.firstChild);
      if (itemPerKat.length === 0) {
        var emptyItem = document.createElement('div');
        emptyItem.className = 'legend-item';
        var emptyDot = document.createElement('span');
        emptyDot.className = 'legend-dot';
        emptyDot.style.background = '#E8D5BC';
        var emptyTxt = document.createElement('div');
        emptyTxt.className = 'legend-text';
        var emptyName = document.createElement('span');
        emptyName.className = 'legend-name';
        emptyName.textContent = 'Belum ada data';
        var emptyVal = document.createElement('span');
        emptyVal.className = 'legend-val';
        emptyVal.textContent = '0 item | 0%';
        emptyTxt.appendChild(emptyName);
        emptyTxt.appendChild(emptyVal);
        emptyItem.appendChild(emptyDot);
        emptyItem.appendChild(emptyTxt);
        donutLegends.appendChild(emptyItem);
      } else {
        itemPerKat.forEach(function (kat, idx) {
          var nama = String(kat.nama_kategori || '');
          var jumlah = Number(kat.jumlah_item || 0);
          var persen = Number(kat.persen || 0);
          var warna = warnaKategori[nama] || paletteCadangan[idx % paletteCadangan.length];

          var item = document.createElement('div');
          item.className = 'legend-item';
          var dot = document.createElement('span');
          dot.className = 'legend-dot';
          dot.style.background = warna;
          var txt = document.createElement('div');
          txt.className = 'legend-text';
          var nm = document.createElement('span');
          nm.className = 'legend-name';
          nm.textContent = nama;
          var vl = document.createElement('span');
          vl.className = 'legend-val';
          vl.textContent = jumlah + ' item | ' + persen + '%';
          txt.appendChild(nm);
          txt.appendChild(vl);
          item.appendChild(dot);
          item.appendChild(txt);
          donutLegends.appendChild(item);
        });
      }
    }
  }

  function applySnapshot(snapshot) {
    if (!snapshot) return;
    var pag = snapshot.paginasi || {};
    var rows = Array.isArray(pag.items) ? pag.items : [];

    state.status = snapshot.status || 'semua';
    state.q      = typeof snapshot.q === 'string' ? snapshot.q : '';
    state.per    = Number(snapshot.per || pag.per_halaman || state.per) || 10;
    state.hal    = Number(snapshot.hal || pag.halaman || 1) || 1;
    tabCounts    = snapshot.tabCounts || tabCounts;

    K.renderSnapshotTable(tbody, rows, 8, state.status, state.q, renderOrderRow);
    K.updateTabCountsAndBell(tabCounts, pageRoute, state.status, state.q, state.per);
    K.renderPagination(
      paginationInfo,
      paginationCtrl,
      pageRoute,
      state.status,
      state.hal,
      state.per,
      Number(pag.total || 0),
      rows.length,
      state.q
    );
    updateDashboardAnalytics(snapshot.ringkas, snapshot.analitik);

    var searchInput = document.getElementById('searchPesanan');
    if (searchInput && searchInput.value !== state.q) {
      searchInput.value = state.q;
    }
    var perSelect = document.getElementById('perPageSelect');
    if (perSelect) {
      perSelect.value = String(state.per);
    }

    syncHiddenFormFields();
    if (antreanPolling) antreanPolling.syncSnapshot(snapshot);

    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState(null, '', buildDashboardUrl(state.status, state.q, state.hal, state.per));
    }
  }

  function refreshSnapshot(statusKey, q, hal, per, onDone) {
    if (!pageUrl) {
      if (onDone) onDone(false);
      return;
    }
    isManualRefreshing = true;
    if (antreanPolling) antreanPolling.markStateChanged();
    if (tbody) tbody.classList.add('table-loading');
    K.fetchSnapshot(pageUrl, statusKey, q, hal, per).then(function (result) {
      isManualRefreshing = false;
      if (tbody) tbody.classList.remove('table-loading');
      if (!result.ok || !result.json || !result.json.snapshot) {
        K.showToast(toastContainer, 'galat', (result.json && result.json.message) || 'Gagal memuat pembaruan antrean pesanan.');
        if (onDone) onDone(false);
        return;
      }
      applySnapshot(result.json.snapshot);
      if (onDone) onDone(true);
    });
  }

  /* ===================== MODAL KONFIRMASI AKSI (AJAX PATCH / AJAX POST TANPA REFRESH) ===================== */
  var overlay      = document.getElementById('confirmModal');
  var confirmForm  = document.getElementById('confirmModalForm');
  var btnCancel    = document.getElementById('btnCancelModal');
  var btnConfirm   = document.getElementById('btnConfirmModal');
  var inputOrderId = document.getElementById('confirmOrderId');
  var inputAction  = document.getElementById('confirmOrderAction');
  var modalTitle   = document.getElementById('confirmModalTitle');
  var modalDesc    = document.getElementById('confirmModalDesc');
  var defaultConfirmLabel = btnConfirm ? btnConfirm.textContent : 'Lanjutkan';

  function openConfirmModal(orderId, nomor, aksi) {
    if (!overlay || !inputOrderId || !inputAction) return;
    var cfg = K.ACTION_COPY[aksi] || {
      title: 'Konfirmasi aksi?',
      desc: function (n) { return 'Lanjutkan pemrosesan pesanan ' + n + '?'; },
      btn: 'Lanjutkan'
    };
    inputOrderId.value = String(orderId || '');
    inputAction.value  = String(aksi || '');
    if (modalTitle) modalTitle.textContent = cfg.title;
    if (modalDesc)  modalDesc.textContent  = cfg.desc(nomor || ('#' + orderId));
    if (btnConfirm) {
      btnConfirm.disabled = false;
      btnConfirm.textContent = cfg.btn;
      defaultConfirmLabel = cfg.btn;
    }
    syncHiddenFormFields();
    overlay.classList.add('active');
  }

  function closeConfirmModal() {
    if (overlay) overlay.classList.remove('active');
    if (btnConfirm) {
      btnConfirm.disabled = false;
      btnConfirm.textContent = defaultConfirmLabel;
    }
  }

  if (btnCancel) btnCancel.addEventListener('click', closeConfirmModal);
  if (overlay) {
    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) closeConfirmModal();
    });
  }

  if (confirmForm) {
    confirmForm.addEventListener('submit', function (e) {
      var aksi    = inputAction ? inputAction.value : '';
      var orderId = inputOrderId ? inputOrderId.value : '';
      var apiStatusActions = ['siap', 'selesai', 'batal'];

      e.preventDefault();
      syncHiddenFormFields();
      if (antreanPolling) antreanPolling.markStateChanged();

      if (btnConfirm) {
        btnConfirm.disabled = true;
        btnConfirm.textContent = 'Memproses...';
      }

      if (apiUrl && apiStatusActions.indexOf(aksi) !== -1) {
        K.patchOrderStatus(apiUrl, orderId, aksi).then(function (result) {
          closeConfirmModal();
          if (result.ok) {
            K.showToast(toastContainer, 'sukses', result.message || 'Status pesanan berhasil diperbarui.');
            refreshSnapshot(state.status, state.q, state.hal, state.per);
            return;
          }
          K.showToast(toastContainer, 'galat', result.message || 'Gagal memperbarui status pesanan.');
        });
        return;
      }

      K.submitFormAjax(confirmForm).then(function (result) {
        closeConfirmModal();
        var json = result.json;
        if (json && json.flash && json.flash.pesan) {
          K.showToast(toastContainer, json.flash.tipe || (result.ok ? 'sukses' : 'galat'), json.flash.pesan);
        } else if (!result.ok) {
          K.showToast(toastContainer, 'galat', (json && json.message) || 'Gagal memproses pesanan. Silakan coba lagi.');
        }
        if (json && json.snapshot) {
          applySnapshot(json.snapshot);
        } else if (result.ok) {
          refreshSnapshot(state.status, state.q, state.hal, state.per);
        }
      });
    });
  }

  /* ===================== MODAL DETAIL PESANAN (GET ?action=show&id=) ===================== */
  var detailOverlay      = document.getElementById('detailOrderModal');
  var btnCloseDetail     = document.getElementById('btnCloseDetailModal');
  var btnCloseDetailFoot = document.getElementById('btnCloseDetailFooter');
  var btnDetailPrint     = document.getElementById('btnDetailPrint');
  var btnDetailCancelOrd = document.getElementById('btnDetailCancelOrder');
  var detailModalBox     = detailOverlay ? detailOverlay.querySelector('.detail-modal-box') : null;
  var currentDetailOrder = null;

  function closeDetailModal() {
    if (detailOverlay) detailOverlay.classList.remove('active');
    if (detailModalBox) detailModalBox.classList.remove('is-kitchen-receipt');
    currentDetailOrder = null;
  }

  function fetchOrderDetail(orderId, triggerPrint) {
    if (!detailOverlay || !apiUrl) return;
    var isKitchen = Boolean(triggerPrint);
    currentDetailOrder = null;
    if (detailModalBox) {
      detailModalBox.classList.toggle('is-kitchen-receipt', isKitchen);
    }
    K.setText('detailOrderTitle', 'Memuat rincian...');
    K.setText('detailOrderSubtitle', '');
    K.setText('detailPelanggan', '-');
    K.setText('detailMeja', '-');
    K.setText('detailPembayaran', '-');
    K.setText('detailStatus', '-');
    K.setText('detailKasir', '-');
    K.setText('detailSubtotal', 'Rp 0');
    K.setText('detailPajak', 'Rp 0');
    K.setText('detailTotalHarga', 'Rp 0');
    var noteBox = document.getElementById('detailNoteBox');
    if (noteBox) {
      noteBox.textContent = '';
      noteBox.style.display = 'none';
    }
    if (btnDetailCancelOrd) btnDetailCancelOrd.style.display = 'none';
    if (btnDetailPrint) {
      btnDetailPrint.style.display = 'none';
      btnDetailPrint.textContent = 'Cetak Struk';
    }
    var itemsEl = document.getElementById('detailItemsList');
    if (itemsEl) {
      while (itemsEl.firstChild) itemsEl.removeChild(itemsEl.firstChild);
      var loadingItem = document.createElement('div');
      loadingItem.className = 'detail-item-sub';
      loadingItem.textContent = 'Mengambil data dari API...';
      itemsEl.appendChild(loadingItem);
    }

    detailOverlay.classList.add('active');

    K.fetchOrderDetailData(apiUrl, orderId).then(function (result) {
      if (!result.ok || !result.data) {
        closeDetailModal();
        K.showToast(toastContainer, 'galat', result.message || 'Gagal memuat detail pesanan.');
        return;
      }

      var order = result.data;
      var pres  = K.mapOrderPresentation(order);
      var primaryAction = '';
      var primaryLabel  = 'Cetak Struk';
      if (pres.status === 'menunggu_pembayaran') {
        primaryAction = pres.isQris ? 'cek_qris' : 'bayar_tunai';
        primaryLabel  = pres.isQris ? 'Cek QRIS' : 'Bayar';
      } else if (pres.isPaid) {
        primaryAction = 'cetak_struk';
        primaryLabel  = 'Cetak Struk';
      }
      currentDetailOrder = { id: order.id, nomor: order.number, primaryAction: primaryAction };

      K.setText('detailOrderTitle', (isKitchen ? 'Struk Dapur ' : 'Pesanan ') + (order.number || ''));
      K.setText('detailOrderSubtitle', order.waktu_pemesanan ? 'Dibuat pada ' + order.waktu_pemesanan : '');
      K.setText('detailPelanggan', order.nama_pelanggan || '-');
      K.setText('detailMeja', 'Meja ' + (order.no_meja || '-'));
      K.setText(
        'detailPembayaran',
        String(order.metode_pembayaran || 'tunai').toUpperCase() + ' (' + String(order.label_pembayaran || order.status_pembayaran || 'pending') + ')'
      );
      K.setText('detailStatus', order.label_status || order.status_pemesanan || '-');
      K.setText('detailKasir', order.nama_kasir || '-');
      K.setText('detailSubtotal', K.formatRupiah(order.subtotal || 0));
      K.setText('detailPajak', K.formatRupiah(order.tax || 0));
      K.setText('detailTotalHarga', K.formatRupiah(order.total_harga || 0));

      if (noteBox) {
        if (order.catatan) {
          noteBox.textContent = 'Catatan pelanggan: ' + order.catatan;
          noteBox.style.display = 'block';
        } else if (isKitchen) {
          noteBox.textContent = 'Catatan pelanggan: Tidak ada';
          noteBox.style.display = 'block';
        } else {
          noteBox.textContent = '';
          noteBox.style.display = 'none';
        }
      }

      if (btnDetailCancelOrd) {
        btnDetailCancelOrd.style.display = (!isKitchen && order.status_pemesanan === 'menunggu_pembayaran') ? 'inline-block' : 'none';
      }
      if (btnDetailPrint) {
        if (!isKitchen && primaryAction !== '') {
          btnDetailPrint.textContent = primaryLabel;
          btnDetailPrint.style.display = 'inline-block';
        } else {
          btnDetailPrint.style.display = 'none';
        }
      }

      K.renderSimpleOrderItems(itemsEl, order.items || [], isKitchen);

      if (triggerPrint && pres.isPaid) {
        setTimeout(function () { window.print(); }, 150);
      }
    });
  }

  var tunaiModalCtrl = K.initTunaiVerifyModal({
    apiUrl: apiUrl,
    assetsUrl: assetsUrl,
    toastContainer: toastContainer,
    onBeforeSubmit: function () {
      syncHiddenFormFields();
      if (antreanPolling) antreanPolling.markStateChanged();
    },
    onStaleOrder: function () {
      refreshSnapshot(state.status, state.q, state.hal, state.per);
    },
    onSuccess: function (result) {
      var json = result.json;
      if (json && json.snapshot) {
        applySnapshot(json.snapshot);
      } else if (result.ok) {
        refreshSnapshot(state.status, state.q, state.hal, state.per);
      }
    },
    onCancelOrder: function (target) {
      openConfirmModal(target.id, target.nomor, 'batal');
    }
  });

  if (btnCloseDetail)     btnCloseDetail.addEventListener('click', closeDetailModal);
  if (btnCloseDetailFoot) btnCloseDetailFoot.addEventListener('click', closeDetailModal);
  if (btnDetailPrint) {
    btnDetailPrint.addEventListener('click', function () {
      if (!currentDetailOrder) return;
      if (currentDetailOrder.primaryAction === 'bayar_tunai') {
        var tunaiTarget = currentDetailOrder;
        closeDetailModal();
        tunaiModalCtrl.open(tunaiTarget.id);
        return;
      }
      if (currentDetailOrder.primaryAction === 'cek_qris') {
        var target = currentDetailOrder;
        closeDetailModal();
        openConfirmModal(target.id, target.nomor, target.primaryAction);
        return;
      }
      if (currentDetailOrder.primaryAction !== 'cetak_struk') return;
      var wasDetailMode = detailModalBox && !detailModalBox.classList.contains('is-kitchen-receipt');
      if (detailModalBox) detailModalBox.classList.add('is-kitchen-receipt');
      window.print();
      if (wasDetailMode) {
        setTimeout(function () {
          if (detailModalBox && detailOverlay && detailOverlay.classList.contains('active')) {
            detailModalBox.classList.remove('is-kitchen-receipt');
          }
        }, 300);
      }
    });
  }
  if (btnDetailCancelOrd) {
    btnDetailCancelOrd.addEventListener('click', function () {
      if (!currentDetailOrder) return;
      var target = currentDetailOrder;
      closeDetailModal();
      openConfirmModal(target.id, target.nomor, 'batal');
    });
  }
  if (detailOverlay) {
    detailOverlay.addEventListener('click', function (e) {
      if (e.target === detailOverlay) closeDetailModal();
    });
  }

  // Event delegation pada tbody untuk tombol Detail, Cetak Struk, dan modal aksi
  if (tbody) {
    tbody.addEventListener('click', function (e) {
      var detailBtn = e.target.closest('.btn-detail-order');
      if (detailBtn) {
        fetchOrderDetail(detailBtn.getAttribute('data-order-id'), false);
        return;
      }

      var printBtn = e.target.closest('.btn-print-order');
      if (printBtn) {
        fetchOrderDetail(printBtn.getAttribute('data-order-id'), true);
        return;
      }

      var modalBtn = e.target.closest('.btn-open-modal');
      if (modalBtn) {
        var orderId = modalBtn.getAttribute('data-order-id');
        var nomor   = modalBtn.getAttribute('data-order-nomor') || modalBtn.getAttribute('data-order') || '';
        var aksi    = modalBtn.getAttribute('data-aksi') || 'siap';
        if (aksi === 'bayar_tunai') {
          tunaiModalCtrl.open(orderId);
          return;
        }
        openConfirmModal(orderId, nomor, aksi);
      }
    });
  }

  /* ===================== RENDER BARIS & NAVIGASI TAB/SEARCH/PAGINATION TANPA REFRESH ===================== */
  function renderOrderRow(row) {
    var pres = K.mapOrderPresentation(row);
    var tr = document.createElement('tr');
    tr.setAttribute('data-status', pres.dataFilter);

    // 1. ID & jumlah item
    var tdId = document.createElement('td');
    tdId.className = 'td-id';
    var codeDiv = document.createElement('div');
    codeDiv.className = 'order-code';
    codeDiv.textContent = String(row.nomor || '');
    var countDiv = document.createElement('div');
    countDiv.className = 'order-item-count';
    countDiv.textContent = String(row.jumlah_item || 0) + ' item';
    tdId.appendChild(codeDiv);
    tdId.appendChild(countDiv);
    tr.appendChild(tdId);

    // 2. Meja
    var tdMeja = document.createElement('td');
    tdMeja.className = 'td-meja';
    var mejaSpan = document.createElement('span');
    mejaSpan.className = 'meja-num';
    mejaSpan.textContent = String(row.no_meja || '-');
    tdMeja.appendChild(mejaSpan);
    tr.appendChild(tdMeja);

    // 3. Item & nama pelanggan
    var tdItem = document.createElement('td');
    tdItem.className = 'td-item';
    var itemDiv = document.createElement('div');
    itemDiv.className = 'item-list';
    itemDiv.textContent = row.ringkasan_item ? String(row.ringkasan_item) : '-';
    tdItem.appendChild(itemDiv);
    if (row.nama_pelanggan) {
      var pelDiv = document.createElement('div');
      pelDiv.className = 'order-item-count';
      pelDiv.textContent = String(row.nama_pelanggan);
      tdItem.appendChild(pelDiv);
    }
    tr.appendChild(tdItem);

    // 4. Total
    var tdTotal = document.createElement('td');
    tdTotal.className = 'td-total';
    var totalSpan = document.createElement('span');
    totalSpan.className = 'order-total';
    totalSpan.textContent = K.formatRupiah(row.total_harga || 0);
    tdTotal.appendChild(totalSpan);
    tr.appendChild(tdTotal);

    // 5. Metode
    var tdMetode = document.createElement('td');
    tdMetode.className = 'td-metode';
    var metodeSpan = document.createElement('span');
    metodeSpan.className = 'metode-badge ' + (pres.isQris ? 'metode-qris' : 'metode-tunai');
    metodeSpan.textContent = pres.metodeLabel;
    tdMetode.appendChild(metodeSpan);
    tr.appendChild(tdMetode);

    // 6. Pembayaran
    var tdBayar = document.createElement('td');
    tdBayar.className = 'td-bayar';
    var bayarSpan = document.createElement('span');
    bayarSpan.className = 'badge-pill ' + pres.badgeBayarClass;
    bayarSpan.textContent = pres.badgeBayarText;
    tdBayar.appendChild(bayarSpan);
    tr.appendChild(tdBayar);

    // 7. Status
    var tdStatus = document.createElement('td');
    tdStatus.className = 'td-status';
    var statusSpan = document.createElement('span');
    statusSpan.className = 'badge-pill ' + pres.badgeStatusClass;
    statusSpan.textContent = pres.badgeStatusText;
    tdStatus.appendChild(statusSpan);
    tr.appendChild(tdStatus);

    // 8. Aksi
    var tdAksi = document.createElement('td');
    tdAksi.className = 'td-aksi';
    var actionsDiv = document.createElement('div');
    actionsDiv.className = 'action-buttons';

    var btnDetail = document.createElement('button');
    btnDetail.type = 'button';
    btnDetail.className = 'btn-action-solid btn-detail-order';
    btnDetail.setAttribute('data-order-id', String(row.id));
    btnDetail.textContent = 'Detail';
    actionsDiv.appendChild(btnDetail);

    var secBtn = K.makeSecondaryActionButton(row, pres);
    if (secBtn) actionsDiv.appendChild(secBtn);

    tdAksi.appendChild(actionsDiv);
    tr.appendChild(tdAksi);
    return tr;
  }

  document.querySelectorAll('.filter-tab[data-filter-key]').forEach(function (tab) {
    tab.addEventListener('click', function (e) {
      if (!pageUrl) return;
      e.preventDefault();
      var key = tab.getAttribute('data-filter-key') || 'semua';
      refreshSnapshot(key, state.q, 1, state.per);
    });
  });

  var bellBtn = document.getElementById('btnBellPending');
  if (bellBtn) {
    bellBtn.addEventListener('click', function (e) {
      if (!pageUrl) return;
      e.preventDefault();
      refreshSnapshot('menunggu', '', 1, state.per);
      if (antreanSection) antreanSection.scrollIntoView({ behavior: 'smooth' });
    });
  }

  if (paginationCtrl) {
    paginationCtrl.addEventListener('click', function (e) {
      var link = e.target.closest('a.page-btn[data-page-target]');
      if (!link || !pageUrl) return;
      e.preventDefault();
      var targetHal = parseInt(link.getAttribute('data-page-target') || '1', 10) || 1;
      refreshSnapshot(state.status, state.q, targetHal, state.per);
    });
  }

  var searchForm = document.getElementById('searchPesananForm');
  var searchInput = document.getElementById('searchPesanan');
  if (searchForm) {
    searchForm.addEventListener('submit', function (e) {
      if (!pageUrl) return;
      e.preventDefault();
      var qVal = searchInput ? searchInput.value.trim().slice(0, 100) : '';
      refreshSnapshot(state.status, qVal, 1, state.per);
    });
    searchForm.addEventListener('click', function (e) {
      var clearBtn = e.target.closest('.search-clear-btn');
      if (!clearBtn || !pageUrl) return;
      e.preventDefault();
      if (searchInput) searchInput.value = '';
      refreshSnapshot(state.status, '', 1, state.per);
    });
  }

  var perPageForm   = document.getElementById('perPageForm');
  var perPageSelect = document.getElementById('perPageSelect');
  if (perPageForm && perPageSelect) {
    perPageSelect.addEventListener('change', function () {
      var nextPer = parseInt(perPageSelect.value || '10', 10) || 10;
      if (pageUrl) {
        refreshSnapshot(state.status, state.q, 1, nextPer);
        return;
      }
      perPageForm.submit();
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      tunaiModalCtrl.close();
      closeDetailModal();
      closeConfirmModal();
    }
  });

  K.initHeaderDropdownsAndClock();

  antreanPolling = K.initAntreanAutoPolling({
    pageUrl: pageUrl,
    toastContainer: toastContainer,
    initialTabCounts: tabCounts,
    intervalMs: 6000,
    getParams: function () {
      return {
        status: state.status,
        q: state.q,
        hal: state.hal,
        per: state.per
      };
    },
    isBusy: function () {
      return isManualRefreshing;
    },
    onSnapshot: function (snapshot) {
      applySnapshot(snapshot);
    }
  });
})();
