/**
 * js-owner/dashboard.js — Interaksi Dashboard Owner QuickBrew.
 * Menggunakan helper bersama window.QuickBrewKasir (kasir-common.js)
 * serta endpoint ?page=owner&ajax=1 dan /api/kasir/pemesanan.php?action=show.
 */
(function () {
  'use strict';

  var K = window.QuickBrewKasir;
  if (!K) return;

  var root = document.getElementById('ownerDashboardRoot');
  if (!root) return;

  var pageUrl        = root.getAttribute('data-page-url') || '';
  var apiUrl         = root.getAttribute('data-api-url') || '';
  var hariIniIso     = root.getAttribute('data-hari-ini') || '';
  var fallbackImgUrl = root.getAttribute('data-fallback-img') || '';
  var toastContainer = document.getElementById('apiToastContainer');

  function attachThumbFallback(img) {
    if (!img || !fallbackImgUrl || img.getAttribute('data-fallback-bound') === '1') return;
    img.setAttribute('data-fallback-bound', '1');
    img.addEventListener('error', function () {
      if (img.getAttribute('data-fallback-applied') === '1') return;
      img.setAttribute('data-fallback-applied', '1');
      img.src = fallbackImgUrl;
    });
  }

  document.querySelectorAll('#ownerBestSellerCards .bs-thumb').forEach(attachThumbFallback);

  var state = {
    dari:   root.getAttribute('data-dari') || hariIniIso,
    sampai: root.getAttribute('data-sampai') || hariIniIso
  };

  var bulanIndo = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

  function getLocalTodayIso() {
    var d = new Date();
    return d.getFullYear()
      + '-' + String(d.getMonth() + 1).padStart(2, '0')
      + '-' + String(d.getDate()).padStart(2, '0');
  }

  function shiftLocalDateIso(baseIso, deltaDays) {
    var m = String(baseIso || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
    var d = m ? new Date(parseInt(m[1], 10), parseInt(m[2], 10) - 1, parseInt(m[3], 10)) : new Date();
    d.setDate(d.getDate() + (Number(deltaDays) || 0));
    return d.getFullYear()
      + '-' + String(d.getMonth() + 1).padStart(2, '0')
      + '-' + String(d.getDate()).padStart(2, '0');
  }

  function refreshDynamicTodayPresets() {
    var today = getLocalTodayIso();
    hariIniIso = today;
    var d7  = shiftLocalDateIso(today, -6);
    var d30 = shiftLocalDateIso(today, -29);
    var presetBtns = document.querySelectorAll('#dateDropdownMenu .date-preset-item');
    var presetDefs = [
      { dari: today, sampai: today, small: fmtTanggalIndo(today) },
      { dari: d7,    sampai: today, small: fmtTanggalIndo(d7) },
      { dari: d30,   sampai: today, small: fmtTanggalIndo(d30) }
    ];
    presetBtns.forEach(function (btn, idx) {
      var def = presetDefs[idx];
      if (!def) return;
      btn.setAttribute('data-dari', def.dari);
      btn.setAttribute('data-sampai', def.sampai);
      var sm = btn.querySelector('small');
      if (sm) sm.textContent = def.small;
    });

    var inpDari   = document.getElementById('ownerInputDari');
    var inpSampai = document.getElementById('ownerInputSampai');
    if (inpDari)   inpDari.max = today;
    if (inpSampai) inpSampai.max = today;
  }

  function fmtTanggalIndo(iso) {
    var m = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!m) return String(iso || '');
    var idx = parseInt(m[2], 10) - 1;
    return m[3] + ' ' + (bulanIndo[idx] || m[2]) + ' ' + m[1];
  }

  function fmtLamaMenunggu(menit) {
    var val = Math.max(0, Number(menit) || 0);
    if (val < 60) return val + ' menit';
    if (val < 1440) {
      var jam = Math.floor(val / 60);
      var sisa = val % 60;
      return sisa > 0 ? (jam + ' jam ' + sisa + ' menit') : (jam + ' jam');
    }
    return Math.floor(val / 1440) + ' hari';
  }

  function buildPeriodeLabel(dari, sampai) {
    return dari === sampai
      ? fmtTanggalIndo(dari)
      : (fmtTanggalIndo(dari) + ' - ' + fmtTanggalIndo(sampai));
  }

  function updateHeaderSubClock() {
    var el = document.getElementById('ownerSubClock');
    if (!el) return;
    var now = new Date();
    var hm = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
    el.textContent = buildPeriodeLabel(state.dari, state.sampai) + ' | ' + hm;
  }

  function syncDateControlsUi() {
    refreshDynamicTodayPresets();
    var today = getLocalTodayIso();
    var btnText = document.getElementById('ownerDateBtnText');
    if (btnText) {
      if (state.dari === today && state.sampai === today) {
        btnText.textContent = 'Hari ini, ' + fmtTanggalIndo(today);
      } else {
        btnText.textContent = buildPeriodeLabel(state.dari, state.sampai);
      }
    }

    document.querySelectorAll('#dateDropdownMenu .date-preset-item').forEach(function (btn) {
      var d = btn.getAttribute('data-dari') || '';
      var s = btn.getAttribute('data-sampai') || '';
      btn.classList.toggle('active', d === state.dari && s === state.sampai);
    });

    var inpDari   = document.getElementById('ownerInputDari');
    var inpSampai = document.getElementById('ownerInputSampai');
    if (inpDari)   inpDari.value = state.dari;
    if (inpSampai) inpSampai.value = state.sampai;

    updateHeaderSubClock();
  }

  /* ===================== DROPDOWN PROFIL, TANGGAL, & SIDEBAR MOBILE ===================== */
  var profileWrapper = document.getElementById('profileDropdownWrapper');
  var profileBtn     = document.getElementById('profileDropdownBtn');
  var dateWrapper    = document.getElementById('dateDropdownWrapper');
  var dateBtn        = document.getElementById('dateFilterBtn');
  var ownerSidebar   = document.querySelector('.owner-sidebar');
  var mobileMenuBtn  = document.getElementById('btnOwnerSidebarToggle');

  function closeDropdowns() {
    if (profileWrapper) profileWrapper.classList.remove('active');
    if (profileBtn)     profileBtn.setAttribute('aria-expanded', 'false');
    if (dateWrapper)    dateWrapper.classList.remove('active');
    if (dateBtn)        dateBtn.setAttribute('aria-expanded', 'false');
  }

  if (profileBtn && profileWrapper) {
    profileBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      if (dateWrapper) {
        dateWrapper.classList.remove('active');
        if (dateBtn) dateBtn.setAttribute('aria-expanded', 'false');
      }
      var open = profileWrapper.classList.toggle('active');
      profileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  function setSidebarOpen(open) {
    if (!ownerSidebar) return;
    ownerSidebar.classList.toggle('open', Boolean(open));
    if (mobileMenuBtn) {
      mobileMenuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
  }

  if (dateBtn && dateWrapper) {
    dateBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      refreshDynamicTodayPresets();
      if (profileWrapper) {
        profileWrapper.classList.remove('active');
        if (profileBtn) profileBtn.setAttribute('aria-expanded', 'false');
      }
      var open = dateWrapper.classList.toggle('active');
      dateBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  if (mobileMenuBtn && ownerSidebar) {
    mobileMenuBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      setSidebarOpen(!ownerSidebar.classList.contains('open'));
    });
  }

  document.addEventListener('click', function (e) {
    if (profileWrapper && !profileWrapper.contains(e.target)) {
      profileWrapper.classList.remove('active');
      if (profileBtn) profileBtn.setAttribute('aria-expanded', 'false');
    }
    if (dateWrapper && !dateWrapper.contains(e.target)) {
      dateWrapper.classList.remove('active');
      if (dateBtn) dateBtn.setAttribute('aria-expanded', 'false');
    }
    if (ownerSidebar && ownerSidebar.classList.contains('open') && !ownerSidebar.contains(e.target) && (!mobileMenuBtn || !mobileMenuBtn.contains(e.target))) {
      setSidebarOpen(false);
    }
  });

  /* ===================== MENU SIDEBAR TAHAP BERIKUTNYA ===================== */
  document.querySelectorAll('.nav-link[data-owner-soon]').forEach(function (link) {
    link.addEventListener('click', function (e) {
      e.preventDefault();
      var label = link.getAttribute('data-owner-soon') || 'Fitur ini';
      K.showToast(toastContainer, 'info', 'Halaman ' + label + ' Owner akan dibangun pada tahap berikutnya.');
      setSidebarOpen(false);
    });
  });

  var bellBtn = document.getElementById('btnOwnerBell');
  if (bellBtn) {
    bellBtn.addEventListener('click', function () {
      var target = document.getElementById('ownerIncomingSection');
      if (target) target.scrollIntoView({ behavior: 'smooth' });
    });
  }

  /* ===================== RENDER SNAPSHOT DASHBOARD OWNER ===================== */
  function createSvgEl(tag, attrs) {
    var node = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.keys(attrs || {}).forEach(function (k) {
      node.setAttribute(k, String(attrs[k]));
    });
    return node;
  }

  function renderPerJamChart(perJamList) {
    var svg = document.getElementById('ownerPerJamSvg');
    if (!svg) return;
    while (svg.firstChild) svg.removeChild(svg.firstChild);

    var list = Array.isArray(perJamList) && perJamList.length > 0 ? perJamList : [];
    if (list.length === 0) {
      for (var j = 8; j <= 16; j++) {
        list.push({ label: String(j).padStart(2, '0') + '.00', jumlah: 0 });
      }
    }

    var maxVal = 0;
    list.forEach(function (it) {
      maxVal = Math.max(maxVal, Number(it.jumlah || 0));
    });
    var yStep   = Math.max(2, Math.ceil(Math.max(maxVal, 14) / 7 / 2) * 2);
    var yMax    = yStep * 7;
    var xStart  = 40.0;
    var xEnd    = 400.0;
    var xSpan   = xEnd - xStart;
    var yTop    = 16.0;
    var yBottom = 148.0;
    var ySpan   = yBottom - yTop;

    for (var g = 0; g <= 7; g++) {
      var tickVal = yMax - (g * yStep);
      var gy = Number((yTop + (g / 7) * ySpan).toFixed(1));
      svg.appendChild(createSvgEl('line', { x1: 36, y1: gy, x2: 408, y2: gy, stroke: '#EFE8DF', 'stroke-width': 1 }));
      var t = createSvgEl('text', { x: 28, y: gy + 3.5, fill: '#8C7E74', 'font-size': '9.5', 'text-anchor': 'end' });
      t.textContent = String(tickVal);
      svg.appendChild(t);
    }

    var count = Math.max(1, list.length - 1);
    var points = list.map(function (it, idx) {
      var val = Number(it.jumlah || 0);
      var x = Number((xStart + (idx / count) * xSpan).toFixed(1));
      var y = Number((yBottom - (yMax > 0 ? (val / yMax) * ySpan : 0)).toFixed(1));
      svg.appendChild(createSvgEl('line', { x1: x, y1: yTop, x2: x, y2: yBottom, stroke: '#F5EFE8', 'stroke-width': 1 }));
      return { x: x, y: y, val: val, label: String(it.label || '') };
    });

    svg.appendChild(createSvgEl('polyline', {
      fill: 'none',
      stroke: '#5A3E2B',
      'stroke-width': 2,
      points: points.map(function (p) { return p.x + ',' + p.y; }).join(' ')
    }));

    points.forEach(function (pt, idx) {
      svg.appendChild(createSvgEl('circle', { cx: pt.x, cy: pt.y, r: '3.4', fill: '#5A3E2B' }));
      var lblVal = createSvgEl('text', {
        x: pt.x,
        y: Math.max(11, pt.y - 7),
        fill: '#2D231C',
        'font-size': '9.5',
        'font-weight': '600',
        'text-anchor': 'middle'
      });
      lblVal.textContent = String(pt.val);
      svg.appendChild(lblVal);

      var showXLabel = points.length <= 2
        ? true
        : (points.length % 2 === 0
            ? ((idx % 2 === 0 && idx < points.length - 2) || idx === points.length - 1)
            : (idx % 2 === 0 || idx === points.length - 1));
      if (showXLabel) {
        var lblX = createSvgEl('text', {
          x: pt.x,
          y: 170,
          fill: '#8C7E74',
          'font-size': '9.5',
          'text-anchor': 'middle'
        });
        lblX.textContent = pt.label;
        svg.appendChild(lblX);
      }
    });
  }

  function renderDonutKategori(itemPerKat, totalItemLunas) {
    var svg        = document.getElementById('ownerDonutSvg');
    var totalText  = document.getElementById('ownerDonutTotalText');
    var legendsEl  = document.getElementById('ownerDonutLegends');
    var list       = Array.isArray(itemPerKat) ? itemPerKat.slice() : [];
    var total      = Number(totalItemLunas || 0);

    if (totalText) totalText.textContent = String(total);

    var warnaKategori = {
      Makanan: '#5A3E2B',
      Minuman: '#C4A882',
      Dessert: '#E8D5BC'
    };
    var palette = ['#5A3E2B', '#C4A882', '#E8D5BC', '#8C7E74', '#D97706'];
    var radius  = 46.0;
    var circum  = 2 * Math.PI * radius;

    // Urutan tetap sesuai Figma: Makanan -> Minuman -> Dessert (kategori lain menyusul)
    var urutan = { Makanan: 0, Minuman: 1, Dessert: 2 };
    list.sort(function (a, b) {
      var ua = urutan[String(a.nama_kategori || '')];
      var ub = urutan[String(b.nama_kategori || '')];
      return (ua === undefined ? 99 : ua) - (ub === undefined ? 99 : ub);
    });

    if (svg) {
      svg.querySelectorAll('.donut-seg-circle').forEach(function (c) { c.remove(); });
      var anchorText = svg.querySelector('text');
      var track = svg.querySelector('.donut-track');
      if (track) track.style.display = total > 0 ? 'none' : '';
      var terisi  = list.filter(function (k) { return Number(k.jumlah_item || 0) > 0; }).length;
      var tumpang = terisi > 1 ? 0.35 : 0.0;
      var offset  = 0.0;
      list.forEach(function (kat, idx) {
        var nama   = String(kat.nama_kategori || '');
        var jumlah = Number(kat.jumlah_item || 0);
        var warna  = warnaKategori[nama] || palette[idx % palette.length];
        var dash   = (total > 0 && jumlah > 0) ? (jumlah / total) * circum : 0.0;
        if (dash > 0) {
          var drawLen = Math.min(circum, dash + tumpang);
          var seg = createSvgEl('circle', {
            class: 'donut-seg-circle',
            cx: 60,
            cy: 60,
            r: 46,
            fill: 'none',
            stroke: warna,
            'stroke-width': 14,
            'stroke-linecap': 'butt',
            'stroke-dasharray': drawLen.toFixed(2) + ' ' + Math.max(0, circum - drawLen).toFixed(2),
            'stroke-dashoffset': '-' + offset.toFixed(2),
            transform: 'rotate(-90 60 60)'
          });
          if (anchorText) svg.insertBefore(seg, anchorText);
          else svg.appendChild(seg);
          offset += dash;
        }
      });
    }

    if (legendsEl) {
      while (legendsEl.firstChild) legendsEl.removeChild(legendsEl.firstChild);
      if (list.length === 0) {
        list = [{ nama_kategori: 'Belum ada data', jumlah_item: 0, persen: 0 }];
      }
      list.forEach(function (kat, idx) {
        var nama   = String(kat.nama_kategori || '');
        var jumlah = Number(kat.jumlah_item || 0);
        var persen = Number(kat.persen || 0);
        var warna  = warnaKategori[nama] || palette[idx % palette.length];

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
        legendsEl.appendChild(item);
      });
    }
  }

  function renderBestSellers(terlarisList) {
    var cardsEl = document.getElementById('ownerBestSellerCards');
    var tbodyEl = document.getElementById('ownerBestSellerTbody');
    var list    = Array.isArray(terlarisList) ? terlarisList : [];

    if (cardsEl) {
      while (cardsEl.firstChild) cardsEl.removeChild(cardsEl.firstChild);
      if (list.length === 0) {
        var emptyBox = document.createElement('div');
        emptyBox.className = 'owner-empty-box';
        emptyBox.textContent = 'Belum ada penjualan menu lunas pada periode ini.';
        cardsEl.appendChild(emptyBox);
      } else {
        list.slice(0, 5).forEach(function (m) {
          var card = document.createElement('div');
          card.className = 'best-seller-item';

          var pill = document.createElement('span');
          pill.className = 'bs-status-pill ' + (m.tersedia ? 'bs-available' : 'bs-soldout');
          pill.textContent = m.tersedia ? 'Tersedia' : 'Habis';
          card.appendChild(pill);

          var wrap = document.createElement('div');
          wrap.className = 'bs-thumb-wrap';
          var img = document.createElement('img');
          img.className = 'bs-thumb';
          img.src = String(m.gambar_url || '');
          img.alt = String(m.nama_menu || '');
          attachThumbFallback(img);
          wrap.appendChild(img);
          card.appendChild(wrap);

          var h3 = document.createElement('h3');
          h3.className = 'bs-name';
          h3.textContent = String(m.nama_menu || '-');
          card.appendChild(h3);

          var desc = document.createElement('p');
          desc.className = 'bs-desc';
          desc.textContent = String(m.deskripsi || m.kategori || '');
          card.appendChild(desc);

          var price = document.createElement('div');
          price.className = 'bs-price';
          price.textContent = K.formatRupiah(Number(m.harga) > 0 ? m.harga : m.pendapatan_menu);
          card.appendChild(price);

          cardsEl.appendChild(card);
        });
      }
    }

    if (tbodyEl) {
      while (tbodyEl.firstChild) tbodyEl.removeChild(tbodyEl.firstChild);
      if (list.length === 0) {
        var trEmpty = document.createElement('tr');
        var tdEmpty = document.createElement('td');
        tdEmpty.colSpan = 3;
        tdEmpty.className = 'bs-empty-td';
        tdEmpty.textContent = 'Belum ada data penjualan lunas pada periode terpilih.';
        trEmpty.appendChild(tdEmpty);
        tbodyEl.appendChild(trEmpty);
      } else {
        list.forEach(function (m) {
          var tr = document.createElement('tr');
          var tdName = document.createElement('td');
          tdName.className = 'bs-td-name';
          tdName.textContent = String(m.nama_menu || '-');
          var tdQty = document.createElement('td');
          tdQty.className = 'text-center';
          tdQty.textContent = String(Number(m.total_terjual || 0)) + ' item';
          var tdRev = document.createElement('td');
          tdRev.className = 'text-right bs-td-rev';
          tdRev.textContent = K.formatRupiah(m.pendapatan_menu || 0);
          tr.appendChild(tdName);
          tr.appendChild(tdQty);
          tr.appendChild(tdRev);
          tbodyEl.appendChild(tr);
        });
      }
    }
  }

  function renderIncomingOrders(masukList, totalPesananPeriode) {
    var subEl  = document.getElementById('ownerIncomingSubtitle');
    var listEl = document.getElementById('ownerIncomingList');
    var list   = Array.isArray(masukList) ? masukList : [];

    if (subEl) {
      subEl.textContent = buildPeriodeLabel(state.dari, state.sampai)
        + ' | ' + list.length + ' dari ' + Number(totalPesananPeriode || 0) + ' pesanan';
    }

    if (!listEl) return;
    while (listEl.firstChild) listEl.removeChild(listEl.firstChild);

    if (list.length === 0) {
      var emptyBox = document.createElement('div');
      emptyBox.className = 'owner-empty-box';
      emptyBox.textContent = 'Belum ada pesanan masuk pada periode ini.';
      listEl.appendChild(emptyBox);
      return;
    }

    list.forEach(function (row) {
      var pres = K.mapOrderPresentation(row);
      var nama = String(row.nama_pelanggan || '').trim() || 'Tanpa nama';
      var email = String(row.email_pelanggan || '').trim();
      var namaLine = email !== '' ? (nama + ' (' + email + ')') : nama;

      var card = document.createElement('div');
      card.className = 'incoming-order-item';

      var code = document.createElement('div');
      code.className = 'incoming-order-code';
      code.textContent = String(row.nomor || ('#' + row.id));
      card.appendChild(code);

      var lines = document.createElement('div');
      lines.className = 'incoming-order-lines';
      [
        'Nama: ' + namaLine,
        'Nomor Meja: ' + String(row.no_meja || '-'),
        'Menu: ' + (row.ringkasan_item ? String(row.ringkasan_item) : '-') + ' | ' + Number(row.jumlah_item || 0) + ' item',
        'Metode Pembayaran: ' + pres.metodeLabel,
        'Total: ' + K.formatRupiah(row.total_harga || 0)
      ].forEach(function (txt) {
        var d = document.createElement('div');
        d.textContent = txt;
        lines.appendChild(d);
      });
      card.appendChild(lines);

      var badges = document.createElement('div');
      badges.className = 'incoming-badges';

      var rowPay = document.createElement('div');
      rowPay.className = 'incoming-badge-row';
      var lblPay = document.createElement('span');
      lblPay.textContent = 'Status Pembayaran';
      var bPay = document.createElement('span');
      bPay.className = 'badge-pill ' + pres.badgeBayarClass;
      bPay.textContent = pres.badgeBayarText;
      rowPay.appendChild(lblPay);
      rowPay.appendChild(bPay);
      badges.appendChild(rowPay);

      var rowSt = document.createElement('div');
      rowSt.className = 'incoming-badge-row';
      var lblSt = document.createElement('span');
      lblSt.textContent = 'Status Pesanan';
      var bSt = document.createElement('span');
      bSt.className = 'badge-pill ' + pres.badgeStatusClass;
      bSt.textContent = pres.badgeStatusText;
      rowSt.appendChild(lblSt);
      rowSt.appendChild(bSt);
      badges.appendChild(rowSt);

      card.appendChild(badges);

      var wait = document.createElement('div');
      wait.className = 'incoming-wait-line';
      wait.textContent = 'Lama Menunggu: ' + fmtLamaMenunggu(row.menit_sejak_dipesan);
      card.appendChild(wait);

      var actions = document.createElement('div');
      actions.className = 'incoming-actions';
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn-lihat-detail btn-owner-detail';
      btn.setAttribute('data-order-id', String(row.id));
      btn.textContent = 'Lihat Detail';
      actions.appendChild(btn);
      card.appendChild(actions);

      listEl.appendChild(card);
    });
  }

  function applyOwnerSnapshot(snapshot) {
    if (!snapshot) return;
    var periode = snapshot.periode || {};
    if (periode.dari)   state.dari   = periode.dari;
    if (periode.sampai) state.sampai = periode.sampai;

    syncDateControlsUi();

    var kpi = snapshot.kpi || {};
    K.setText('kpiTotalPesanan', String(Number(kpi.total_pesanan || 0)));
    K.setText('kpiTotalPendapatan', K.formatRupiah(kpi.total_pendapatan || 0));
    K.setText('kpiBelumBayar', String(Number(kpi.belum_bayar || 0)));
    K.setText('kpiAvgPesanan', K.formatRupiah(kpi.pendapatan_per_pesanan || 0));

    var belumBayar = Number(kpi.belum_bayar || 0);
    var bellBadge  = document.getElementById('ownerBellBadge');
    if (bellBtn) {
      bellBtn.title = belumBayar > 0
        ? (belumBayar + ' pesanan belum dibayar')
        : 'Tidak ada pesanan menunggu pembayaran';
    }
    if (bellBadge) {
      bellBadge.style.display = belumBayar > 0 ? '' : 'none';
    }

    renderPerJamChart(snapshot.per_jam);
    renderDonutKategori(snapshot.item_per_kategori, snapshot.total_item_lunas);
    renderBestSellers(snapshot.menu_terlaris);
    renderIncomingOrders(snapshot.pesanan_masuk, kpi.total_pesanan);

    if (window.history && typeof window.history.replaceState === 'function') {
      var u = new URL(pageUrl, window.location.origin);
      var today = getLocalTodayIso();
      if (state.dari === today && state.sampai === today) {
        u.searchParams.delete('dari');
        u.searchParams.delete('sampai');
      } else {
        u.searchParams.set('dari', state.dari);
        u.searchParams.set('sampai', state.sampai);
      }
      window.history.replaceState(null, '', u.pathname + u.search);
    }
  }

  var isFetching = false;
  function fetchOwnerSnapshot(dari, sampai, silent) {
    if (!pageUrl || isFetching) return;
    isFetching = true;
    var url = new URL(pageUrl, window.location.origin);
    url.searchParams.set('ajax', '1');
    url.searchParams.set('dari', dari);
    url.searchParams.set('sampai', sampai);

    fetch(url.pathname + url.search, {
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      }
    })
      .then(function (res) {
        return res.json().catch(function () { return null; }).then(function (json) {
          return { ok: Boolean(res.ok && json && json.success), status: res.status, json: json };
        });
      })
      .catch(function () {
        return { ok: false, status: 0, json: null };
      })
      .then(function (result) {
        isFetching = false;
        if (!result.ok || !result.json || !result.json.snapshot) {
          if (!silent) {
            K.showToast(toastContainer, 'galat', (result.json && result.json.message) || 'Gagal memuat data Dashboard Owner.');
          }
          return;
        }
        applyOwnerSnapshot(result.json.snapshot);
      });
  }

  /* ===================== FILTER TANGGAL (PRESET & KUSTOM) ===================== */
  document.querySelectorAll('#dateDropdownMenu .date-preset-item[data-dari]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var d = btn.getAttribute('data-dari') || state.dari;
      var s = btn.getAttribute('data-sampai') || d;
      closeDropdowns();
      fetchOwnerSnapshot(d, s, false);
    });
  });

  var dateRangeForm = document.getElementById('ownerDateRangeForm');
  if (dateRangeForm) {
    dateRangeForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var d = (document.getElementById('ownerInputDari') || {}).value || '';
      var s = (document.getElementById('ownerInputSampai') || {}).value || d;
      if (!d) return;
      if (d > s) {
        K.showToast(toastContainer, 'galat', 'Tanggal mulai tidak boleh lebih besar dari tanggal akhir.');
        return;
      }
      closeDropdowns();
      fetchOwnerSnapshot(d, s, false);
    });
  }

  /* ===================== MODAL DETAIL PESANAN OWNER ===================== */
  var detailOverlay      = document.getElementById('ownerDetailModal');
  var btnCloseDetail     = document.getElementById('btnCloseOwnerDetail');
  var btnCloseDetailFoot = document.getElementById('btnCloseOwnerDetailFooter');

  function closeDetailModal() {
    if (detailOverlay) detailOverlay.classList.remove('active');
  }

  function openDetailModal(orderId) {
    if (!detailOverlay || !apiUrl) return;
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
    var itemsEl = document.getElementById('detailItemsList');
    if (itemsEl) {
      while (itemsEl.firstChild) itemsEl.removeChild(itemsEl.firstChild);
      var ld = document.createElement('div');
      ld.className = 'detail-item-sub';
      ld.textContent = 'Mengambil rincian pesanan...';
      itemsEl.appendChild(ld);
    }

    detailOverlay.classList.add('active');

    K.fetchOrderDetailData(apiUrl, orderId).then(function (result) {
      if (!result.ok || !result.data) {
        closeDetailModal();
        K.showToast(toastContainer, 'galat', result.message || 'Gagal memuat detail pesanan.');
        return;
      }
      var order = result.data;
      K.setText('detailOrderTitle', 'Pesanan ' + (order.number || ('#' + order.id)));
      K.setText('detailOrderSubtitle', order.waktu_pemesanan ? ('Dibuat pada ' + order.waktu_pemesanan) : '');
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
        } else {
          noteBox.textContent = '';
          noteBox.style.display = 'none';
        }
      }
      K.renderSimpleOrderItems(itemsEl, order.items || [], false);
    });
  }

  var incomingListEl = document.getElementById('ownerIncomingList');
  if (incomingListEl) {
    incomingListEl.addEventListener('click', function (e) {
      var btn = e.target.closest('.btn-owner-detail');
      if (btn) {
        openDetailModal(btn.getAttribute('data-order-id'));
      }
    });
  }

  if (btnCloseDetail)     btnCloseDetail.addEventListener('click', closeDetailModal);
  if (btnCloseDetailFoot) btnCloseDetailFoot.addEventListener('click', closeDetailModal);
  if (detailOverlay) {
    detailOverlay.addEventListener('click', function (e) {
      if (e.target === detailOverlay) closeDetailModal();
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeDropdowns();
      closeDetailModal();
      setSidebarOpen(false);
    }
  });

  refreshDynamicTodayPresets();

  // Jam subheader realtime + auto-polling setiap 8 detik saat melihat data hari ini
  updateHeaderSubClock();
  setInterval(updateHeaderSubClock, 15000);

  setInterval(function () {
    var today = getLocalTodayIso();
    if (document.hidden) return;
    if (document.querySelector('.modal-overlay.active')) return;
    if (dateWrapper && dateWrapper.classList.contains('active')) return;
    if (state.sampai !== today && state.sampai !== hariIniIso) return;
    fetchOwnerSnapshot(state.dari, state.sampai, true);
  }, 8000);
})();
