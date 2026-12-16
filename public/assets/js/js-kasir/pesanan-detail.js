/**
 * pesanan-detail.js — QuickBrew Kasir (Halaman Detail & Pembayaran Pesanan ?page=kasir-pesanan-detail)
 * Terintegrasi penuh dengan database nyata lewat KasirController::pesananDetail() (AJAX JSON / PRG)
 * dan public/api/kasir/pemesanan.php (show detail & PATCH status).
 * Mendukung Bayar Tunai, Cek QRIS, Siap Antar, Selesai, Batalkan Pesanan, & Cetak Struk tanpa refresh.
 */
(function () {
  'use strict';

  var K = window.QuickBrewKasir;
  if (!K) return;

  K.initHeaderDropdownsAndClock();

  var container = document.getElementById('detailPageContainer');
  if (!container) return;

  var orderId        = parseInt(container.getAttribute('data-order-id') || '0', 10) || 0;
  var detailUrl      = container.getAttribute('data-detail-url') || '';
  var apiUrl         = container.getAttribute('data-api-url') || '';
  var pesananUrl     = container.getAttribute('data-pesanan-url') || '?page=kasir-pesanan';
  var assetsUrl      = container.getAttribute('data-assets-url') || '';
  var currentKasir   = container.getAttribute('data-kasir-name') || 'Kasir';
  var sessionCash    = parseInt(container.getAttribute('data-uang-diterima') || '0', 10) || 0;
  var toastContainer = document.getElementById('apiToastContainer');
  var sideCol        = document.getElementById('detailSideCol');

  if (orderId <= 0) return;

  function formatJamMenit(ts) {
    if (!ts) return '-';
    var s = String(ts).replace(' ', 'T');
    var d = new Date(s);
    if (isNaN(d.getTime())) {
      var m = String(ts).match(/(\d{2}):(\d{2})/);
      return m ? (m[1] + ':' + m[2]) : '-';
    }
    return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
  }

  function formatPelangganLine(order) {
    var nama  = String(order.nama_pelanggan || '-');
    var email = String(order.email_pelanggan || '');
    return email !== '' ? (nama + ' (' + email + ')') : nama;
  }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (typeof text === 'string') node.textContent = text;
    return node;
  }

  function updateBell(belumBayar) {
    var bellBtn = document.getElementById('btnBellPending');
    if (!bellBtn || typeof belumBayar !== 'number') return;
    bellBtn.title = belumBayar > 0
      ? (belumBayar + ' pesanan menunggu pembayaran')
      : 'Tidak ada pesanan menunggu pembayaran';
    var badge = bellBtn.querySelector('.bell-badge');
    if (badge) badge.style.display = belumBayar > 0 ? '' : 'none';
  }

  function renderSideColumn(order, uangDiterima) {
    if (!sideCol || !order) return;
    var pres          = K.mapOrderPresentation(order);
    var sum           = K.summarizeOrderItems(order.items || []);
    var totalNum      = Number(order.total_harga || 0);
    var totalRp       = K.formatRupiah(totalNum);
    var noMeja        = String(order.no_meja || '-');
    var pelanggan     = String(order.nama_pelanggan || '-');
    var email         = String(order.email_pelanggan || '-');
    var namaKasirOrd  = String(order.nama_kasir || '');
    var hasCash       = pres.isPaid && !pres.isQris && uangDiterima >= totalNum && totalNum > 0;
    var kembalianRp   = K.formatRupiah(Math.max(0, uangDiterima - totalNum));
    var uangDiterimaRp = K.formatRupiah(uangDiterima);

    while (sideCol.firstChild) sideCol.removeChild(sideCol.firstChild);

    // Card 1: Aksi / Hasil Pembayaran
    var actionCard = el('div', 'detail-card');
    actionCard.id = 'detailActionCard';

    if (pres.status === 'batal') {
      var isExp = pres.statusBayar === 'expire' || String(order.status_pembayaran || '') === 'expire';
      actionCard.appendChild(el('h2', 'detail-card-title', isExp ? 'Transaksi QRIS Kedaluwarsa' : 'Pesanan Dibatalkan'));

      var callout = el('div', 'status-callout callout-danger');
      callout.appendChild(el('div', 'callout-title', isExp ? 'Waktu pembayaran QRIS (15 menit) telah habis' : 'Pesanan ini telah dibatalkan'));
      callout.appendChild(el('div', 'callout-desc', isExp
        ? 'Transaksi QRIS melewati batas waktu pembayaran sehingga dibatalkan otomatis.'
        : 'Pesanan dibatalkan dan tidak dilanjutkan ke dapur.'));
      actionCard.appendChild(callout);

      var rows = el('div', 'payment-result-rows');
      var r1 = el('div', 'payment-result-row');
      r1.appendChild(el('span', '', 'Status Pembayaran'));
      r1.appendChild(el('strong', '', pres.badgeBayarText));
      var r2 = el('div', 'payment-result-row');
      r2.appendChild(el('span', '', 'Status Pesanan'));
      r2.appendChild(el('strong', '', pres.badgeStatusText));
      rows.appendChild(r1);
      rows.appendChild(r2);
      actionCard.appendChild(rows);
      actionCard.appendChild(el('div', 'detail-divider'));

      var actsBatal = el('div', 'detail-side-actions');
      var backLink = el('a', 'btn-detail-primary btn-link-center', 'Kembali ke Daftar Pesanan');
      backLink.href = pesananUrl;
      actsBatal.appendChild(backLink);
      actionCard.appendChild(actsBatal);
    } else if (pres.status === 'diproses' && hasCash) {
      actionCard.appendChild(el('h2', 'detail-card-title', 'Pembayaran Tercatat'));

      var okCallout = el('div', 'status-callout callout-success');
      okCallout.appendChild(el('div', 'callout-title', totalRp + ' sudah Lunas'));
      okCallout.appendChild(el('div', 'callout-desc', 'Pesanan sekarang diproses.'));
      actionCard.appendChild(okCallout);

      var payRows = el('div', 'payment-result-rows');
      var pr1 = el('div', 'payment-result-row');
      pr1.appendChild(el('span', '', 'Uang diterima'));
      pr1.appendChild(el('span', '', uangDiterimaRp));
      var pr2 = el('div', 'payment-result-row is-highlight');
      pr2.appendChild(el('span', '', 'Kembalian'));
      pr2.appendChild(el('strong', '', kembalianRp));
      payRows.appendChild(pr1);
      payRows.appendChild(pr2);
      actionCard.appendChild(payRows);

      actionCard.appendChild(el('p', 'payment-helper-caption', 'Serahkan kembalian beserta struk ke pelanggan.'));

      var confBy = el('div', 'payment-confirmed-by');
      confBy.appendChild(el('span', '', 'Dikonfirmasi oleh'));
      confBy.appendChild(el('strong', '', (namaKasirOrd && namaKasirOrd !== '-' ? namaKasirOrd : currentKasir) + ' | Kasir'));
      actionCard.appendChild(confBy);

      var actsCash = el('div', 'detail-side-actions');
      var btnSiap = el('button', 'btn-detail-primary btn-detail-status', 'Siap Antar');
      btnSiap.type = 'button';
      btnSiap.setAttribute('data-order-id', String(order.id));
      btnSiap.setAttribute('data-order-nomor', String(order.number || ''));
      btnSiap.setAttribute('data-aksi', 'siap');
      actsCash.appendChild(btnSiap);

      var btnStruk = el('button', 'btn-detail-outline btn-open-struk-modal', 'Cetak Struk');
      btnStruk.type = 'button';
      btnStruk.setAttribute('data-order-id', String(order.id));
      actsCash.appendChild(btnStruk);

      var linkList = el('a', 'btn-detail-outline btn-link-center', 'Kembali ke Pesanan');
      linkList.href = pesananUrl;
      actsCash.appendChild(linkList);

      actionCard.appendChild(actsCash);
    } else {
      actionCard.appendChild(el('h2', 'detail-card-title', 'Tujuan Pengantaran'));
      actionCard.appendChild(el('div', 'destination-table', 'Meja ' + noMeja));
      actionCard.appendChild(el('div', 'destination-customer', pelanggan));
      actionCard.appendChild(el('div', 'destination-phone', email));
      actionCard.appendChild(el('div', 'detail-divider'));

      if (pres.isPaid) {
        var paidMeta = el('div', 'payment-confirmed-by');
        paidMeta.style.borderTop = 'none';
        paidMeta.style.paddingTop = '0';
        paidMeta.style.marginBottom = '14px';
        paidMeta.appendChild(el('span', '', 'Pembayaran Lunas (' + pres.metodeLabel + ')'));
        paidMeta.appendChild(el('strong', '', namaKasirOrd && namaKasirOrd !== '-' ? namaKasirOrd : 'Sistem'));
        actionCard.appendChild(paidMeta);
      }

      var acts = el('div', 'detail-side-actions');
      if (pres.status === 'menunggu_pembayaran' && !pres.isQris) {
        var bTunai = el('button', 'btn-detail-primary btn-open-tunai-modal', 'Bayar Tunai');
        bTunai.type = 'button';
        bTunai.setAttribute('data-order-id', String(order.id));
        acts.appendChild(bTunai);

        var bBatal1 = el('button', 'btn-detail-outline', 'Batalkan Pesanan');
        bBatal1.type = 'button';
        bBatal1.id = 'btnOpenCancelModal';
        acts.appendChild(bBatal1);
      } else if (pres.status === 'menunggu_pembayaran' && pres.isQris) {
        var bQris = el('button', 'btn-detail-primary btn-open-qris-modal', 'Cek Status QRIS');
        bQris.type = 'button';
        bQris.setAttribute('data-order-id', String(order.id));
        acts.appendChild(bQris);

        var bBatal2 = el('button', 'btn-detail-outline', 'Batalkan Pesanan');
        bBatal2.type = 'button';
        bBatal2.id = 'btnOpenCancelModal';
        acts.appendChild(bBatal2);
      } else if (pres.status === 'diproses') {
        var bSiap = el('button', 'btn-detail-primary btn-detail-status', 'Siap Antar');
        bSiap.type = 'button';
        bSiap.setAttribute('data-order-id', String(order.id));
        bSiap.setAttribute('data-order-nomor', String(order.number || ''));
        bSiap.setAttribute('data-aksi', 'siap');
        acts.appendChild(bSiap);

        var bStruk1 = el('button', 'btn-detail-outline btn-open-struk-modal', 'Cetak Struk');
        bStruk1.type = 'button';
        bStruk1.setAttribute('data-order-id', String(order.id));
        acts.appendChild(bStruk1);
      } else if (pres.status === 'siap') {
        var bSelesai = el('button', 'btn-detail-primary btn-detail-status', 'Selesai');
        bSelesai.type = 'button';
        bSelesai.setAttribute('data-order-id', String(order.id));
        bSelesai.setAttribute('data-order-nomor', String(order.number || ''));
        bSelesai.setAttribute('data-aksi', 'selesai');
        acts.appendChild(bSelesai);

        var bStruk2 = el('button', 'btn-detail-outline btn-open-struk-modal', 'Cetak Struk');
        bStruk2.type = 'button';
        bStruk2.setAttribute('data-order-id', String(order.id));
        acts.appendChild(bStruk2);
      } else {
        var bStruk3 = el('button', 'btn-detail-primary btn-open-struk-modal', 'Cetak Struk');
        bStruk3.type = 'button';
        bStruk3.setAttribute('data-order-id', String(order.id));
        acts.appendChild(bStruk3);

        var lBack = el('a', 'btn-detail-outline btn-link-center', 'Kembali ke Pesanan');
        lBack.href = pesananUrl;
        acts.appendChild(lBack);
      }
      actionCard.appendChild(acts);
    }
    sideCol.appendChild(actionCard);

    if (pres.status === 'menunggu_pembayaran' && pres.isQris) {
      var qrisInfo = el('div', 'detail-card');
      qrisInfo.id = 'detailQrisInfoCard';
      qrisInfo.appendChild(el('h2', 'detail-card-title', 'Ketentuan Pembayaran QRIS'));
      qrisInfo.appendChild(el('p', 'ketentuan-text', 'Kasir tidak menerima uang fisik untuk pesanan QRIS. Cek status QRIS untuk menyinkronkan pembayaran Midtrans, atau batalkan pesanan bila pelanggan ingin memesan ulang dengan Tunai.'));
      sideCol.appendChild(qrisInfo);
    }

    // Card 2: Riwayat Pesanan
    var histCard = el('div', 'detail-card');
    histCard.appendChild(el('h2', 'detail-card-title', 'Riwayat Pesanan'));
    var histList = el('ul', 'history-list history-detailed');
    histList.id = 'orderHistoryList';

    function makeHistItem(timeTxt, mainTxt, subTxt, dotColor) {
      var li = el('li', 'history-item');
      li.appendChild(el('span', 'history-time', timeTxt));
      var dot = el('span', 'history-dot');
      if (dotColor) dot.style.backgroundColor = dotColor;
      li.appendChild(dot);
      var content = el('div', 'history-content');
      content.appendChild(el('div', 'history-main-text', mainTxt));
      content.appendChild(el('div', 'history-sub-text', subTxt));
      li.appendChild(content);
      return li;
    }

    histList.appendChild(makeHistItem(
      formatJamMenit(order.waktu_pemesanan),
      'Pesanan diterima (' + pres.metodeLabel + ')',
      String(sum.jumlah) + ' item \u2022 ' + totalRp
    ));

    if (pres.isPaid) {
      var kasirSuffix = namaKasirOrd && namaKasirOrd !== '-' ? (' \u2022 ' + namaKasirOrd) : '';
      histList.appendChild(makeHistItem(
        formatJamMenit(order.waktu_pembayaran || order.diperbarui_pada),
        'Pembayaran diterima \u2022 Diproses',
        'Metode ' + pres.metodeLabel + kasirSuffix
      ));
    }

    if (pres.status === 'siap') {
      histList.appendChild(makeHistItem(
        formatJamMenit(order.diperbarui_pada),
        'Siap diantar',
        'Menuju Meja ' + noMeja
      ));
    } else if (pres.status === 'selesai') {
      histList.appendChild(makeHistItem(
        formatJamMenit(order.diperbarui_pada),
        'Pesanan selesai',
        'Sudah diterima pelanggan di Meja ' + noMeja,
        '#16A34A'
      ));
    } else if (pres.status === 'batal') {
      var isExpHist = String(order.status_pembayaran || '') === 'expire';
      histList.appendChild(makeHistItem(
        formatJamMenit(order.diperbarui_pada),
        isExpHist ? 'QRIS kedaluwarsa' : 'Pesanan dibatalkan',
        'Status pembayaran: ' + pres.badgeBayarText,
        '#DC2626'
      ));
    }

    histCard.appendChild(histList);
    sideCol.appendChild(histCard);
  }

  function applyOrderUpdate(order, uangDiterima, belumBayarCnt) {
    if (!order) return;
    var pres     = K.mapOrderPresentation(order);
    var totalNum = Number(order.total_harga || 0);
    var hasCash  = pres.isPaid && !pres.isQris && uangDiterima >= totalNum && totalNum > 0;
    sessionCash  = uangDiterima || 0;
    container.setAttribute('data-uang-diterima', String(sessionCash));

    // Heading halaman
    if (pres.status === 'diproses' && hasCash) {
      K.setText('detailPageHeading', 'Pembayaran Tunai Berhasil');
    } else if (pres.status === 'batal' && String(order.status_pembayaran || '') === 'expire') {
      K.setText('detailPageHeading', 'QRIS Kedaluwarsa');
    } else {
      K.setText('detailPageHeading', 'Pesanan');
    }

    // Badges kiri
    var badgeBayar = document.getElementById('badgePembayaran');
    if (badgeBayar) {
      badgeBayar.className = 'badge-pill ' + pres.badgeBayarClass;
      badgeBayar.textContent = pres.badgeBayarText;
    }
    var badgeStatus = document.getElementById('badgeStatus');
    if (badgeStatus) {
      badgeStatus.className = 'badge-pill ' + pres.badgeStatusClass;
      badgeStatus.textContent = pres.badgeStatusText;
    }

    K.setText('detailKasirMeta', order.nama_kasir || '-');
    var deadlineRow = document.getElementById('detailDeadlineMetaRow');
    if (deadlineRow && (pres.isPaid || pres.status === 'batal')) {
      deadlineRow.style.display = 'none';
    }

    renderSideColumn(order, sessionCash);
    updateBell(belumBayarCnt);
  }

  function fetchDetailSnapshot(onDone) {
    if (!detailUrl) {
      if (onDone) onDone(false);
      return;
    }
    var url = new URL(detailUrl, window.location.origin);
    url.searchParams.set('ajax', '1');
    fetch(url.pathname + url.search, {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
      .then(function (res) {
        return res.json().catch(function () { return null; }).then(function (json) {
          return { ok: Boolean(res.ok && json && json.success), json: json };
        });
      })
      .then(function (result) {
        if (result.ok && result.json && result.json.order) {
          applyOrderUpdate(
            result.json.order,
            Number(result.json.uang_diterima || sessionCash || 0),
            typeof result.json.belumBayarCnt === 'number' ? result.json.belumBayarCnt : undefined
          );
          if (onDone) onDone(true);
          return;
        }
        if (onDone) onDone(false);
      })
      .catch(function () {
        if (onDone) onDone(false);
      });
  }

  /* ===================== MODAL BAYAR TUNAI ===================== */
  var tunaiVerifyModal      = document.getElementById('tunaiVerifyModal');
  var tunaiVerifyForm       = document.getElementById('tunaiVerifyForm');
  var btnCloseTunaiModal    = document.getElementById('btnCloseTunaiModal');
  var btnCancelTunaiModal   = document.getElementById('btnCancelTunaiModal');
  var inputUangDiterima     = document.getElementById('inputUangDiterima');
  var hiddenUangDiterima    = document.getElementById('tunaiUangDiterimaHidden');
  var tvKembalian           = document.getElementById('tvKembalian');
  var cashErrorMsg          = document.getElementById('cashErrorMsg');
  var btnSubmitTunaiSuccess = document.getElementById('btnSubmitTunaiSuccess');

  var activeTunaiTotal = 0;
  var tunaiLoading     = false;

  function hitungKembalianTunai() {
    if (!inputUangDiterima) return;
    if (tunaiLoading || activeTunaiTotal <= 0) {
      if (btnSubmitTunaiSuccess) btnSubmitTunaiSuccess.disabled = true;
      return;
    }

    var diterima = K.parseAngka(inputUangDiterima.value);
    if (hiddenUangDiterima) hiddenUangDiterima.value = String(diterima);

    if (diterima < activeTunaiTotal) {
      var kurang = activeTunaiTotal - diterima;
      if (tvKembalian) {
        tvKembalian.textContent = 'Rp 0';
        tvKembalian.style.color = '#8C7E74';
      }
      if (cashErrorMsg) {
        cashErrorMsg.textContent = 'Uang diterima kurang ' + K.formatRupiah(kurang) + ' dari total pembayaran.';
        cashErrorMsg.style.display = 'block';
      }
      if (btnSubmitTunaiSuccess) btnSubmitTunaiSuccess.disabled = true;
    } else {
      var kembalian = diterima - activeTunaiTotal;
      if (tvKembalian) {
        tvKembalian.textContent = K.formatRupiah(kembalian);
        tvKembalian.style.color = '#15803D';
      }
      if (cashErrorMsg) cashErrorMsg.style.display = 'none';
      if (btnSubmitTunaiSuccess) btnSubmitTunaiSuccess.disabled = false;
    }
  }

  function closeTunaiModal() {
    if (tunaiVerifyModal) tunaiVerifyModal.classList.remove('active');
    tunaiLoading = false;
    if (btnSubmitTunaiSuccess) {
      btnSubmitTunaiSuccess.disabled = false;
      btnSubmitTunaiSuccess.textContent = 'Konfirmasi Pembayaran';
    }
  }

  function openTunaiModal() {
    if (!tunaiVerifyModal || !apiUrl) return;
    tunaiLoading = true;
    activeTunaiTotal = 0;
    if (btnSubmitTunaiSuccess) {
      btnSubmitTunaiSuccess.disabled = true;
      btnSubmitTunaiSuccess.textContent = 'Memuat...';
    }
    var tvItemsList = document.getElementById('tvItemsList');
    if (tvItemsList) {
      while (tvItemsList.firstChild) tvItemsList.removeChild(tvItemsList.firstChild);
      tvItemsList.appendChild(el('div', 'verify-item-vars', 'Mengambil rincian pesanan...'));
    }
    tunaiVerifyModal.classList.add('active');

    K.fetchOrderDetailData(apiUrl, orderId).then(function (result) {
      if (!result.ok || !result.data) {
        closeTunaiModal();
        K.showToast(toastContainer, 'galat', result.message || 'Gagal memuat detail pesanan.');
        return;
      }

      var order = result.data;
      var pres  = K.mapOrderPresentation(order);
      if (pres.status !== 'menunggu_pembayaran') {
        closeTunaiModal();
        K.showToast(toastContainer, 'info', 'Status pesanan ini sudah berubah. Memuat ulang rincian...');
        fetchDetailSnapshot();
        return;
      }
      var sum   = K.summarizeOrderItems(order.items || []);

      tunaiLoading = false;
      activeTunaiTotal = Number(order.total_harga || 0);

      K.setText('tvOrderId', order.number || ('#' + order.id));
      K.setText('tvCustomer', formatPelangganLine(order));
      K.setText('tvMeja', String(order.no_meja || '-'));
      K.setText('tvItemSummary', sum.ringkasan + ' (' + sum.jumlah + ' item)');
      K.setText('tvDurasi', order.waktu_pemesanan || '-');
      K.setText('tvCatatan', order.catatan || 'Tidak ada');
      K.setText('tvSubtotal', K.formatRupiah(order.subtotal || 0));
      K.setText('tvPajak', K.formatRupiah(order.tax || 0));
      K.setText('tvTotal', K.formatRupiah(activeTunaiTotal));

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

      K.renderVerifyModalItems(tvItemsList, order.items || [], assetsUrl);

      var defaultDiterima = activeTunaiTotal <= 30000
        ? 30000
        : Math.ceil(activeTunaiTotal / 10000) * 10000;
      if (inputUangDiterima) inputUangDiterima.value = K.formatRibuan(defaultDiterima);
      if (btnSubmitTunaiSuccess) btnSubmitTunaiSuccess.textContent = 'Konfirmasi Pembayaran';
      hitungKembalianTunai();
    });
  }

  if (inputUangDiterima) {
    inputUangDiterima.addEventListener('input', function () {
      var angka = K.parseAngka(inputUangDiterima.value);
      inputUangDiterima.value = angka > 0 ? K.formatRibuan(angka) : '';
      hitungKembalianTunai();
    });
  }

  document.querySelectorAll('.cash-chip').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var raw = chip.getAttribute('data-nominal');
      var nominal = raw === 'pas' ? activeTunaiTotal : parseInt(raw || '0', 10);
      if (inputUangDiterima && nominal > 0) {
        inputUangDiterima.value = K.formatRibuan(nominal);
        hitungKembalianTunai();
      }
    });
  });

  if (tunaiVerifyForm) {
    tunaiVerifyForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var diterima = inputUangDiterima ? K.parseAngka(inputUangDiterima.value) : 0;
      if (tunaiLoading || diterima < activeTunaiTotal) {
        hitungKembalianTunai();
        return;
      }
      if (hiddenUangDiterima) hiddenUangDiterima.value = String(diterima);
      if (btnSubmitTunaiSuccess) {
        btnSubmitTunaiSuccess.disabled = true;
        btnSubmitTunaiSuccess.textContent = 'Memproses...';
      }

      K.submitFormAjax(tunaiVerifyForm).then(function (result) {
        closeTunaiModal();
        var json = result.json;
        if (json && json.flash && json.flash.pesan) {
          K.showToast(toastContainer, json.flash.tipe || (result.ok ? 'sukses' : 'galat'), json.flash.pesan);
        } else if (!result.ok) {
          K.showToast(toastContainer, 'galat', (json && json.message) || 'Gagal memproses pembayaran tunai.');
        }
        if (json && json.order) {
          applyOrderUpdate(
            json.order,
            Number(json.uang_diterima || diterima),
            typeof json.belumBayarCnt === 'number' ? json.belumBayarCnt : undefined
          );
        } else if (result.ok) {
          fetchDetailSnapshot();
        }
      });
    });
  }

  if (btnCloseTunaiModal)  btnCloseTunaiModal.addEventListener('click', closeTunaiModal);
  if (btnCancelTunaiModal) btnCancelTunaiModal.addEventListener('click', closeTunaiModal);
  if (tunaiVerifyModal) {
    tunaiVerifyModal.addEventListener('click', function (e) {
      if (e.target === tunaiVerifyModal) closeTunaiModal();
    });
  }

  /* ===================== MODAL CEK QRIS ===================== */
  var qrisVerifyModal    = document.getElementById('qrisVerifyModal');
  var qrisVerifyForm     = document.getElementById('qrisVerifyForm');
  var btnCloseQrisModal  = document.getElementById('btnCloseQrisModal');
  var btnCancelQrisModal = document.getElementById('btnCancelQrisModal');
  var btnSubmitQrisCheck = document.getElementById('btnSubmitQrisCheck');
  var qrisLoading        = false;

  function closeQrisModal() {
    if (qrisVerifyModal) qrisVerifyModal.classList.remove('active');
    qrisLoading = false;
    if (btnSubmitQrisCheck) {
      btnSubmitQrisCheck.disabled = false;
      btnSubmitQrisCheck.textContent = 'Cek Status QRIS';
    }
  }

  function openQrisModal() {
    if (!qrisVerifyModal || !apiUrl) return;
    qrisLoading = true;
    if (btnSubmitQrisCheck) {
      btnSubmitQrisCheck.disabled = true;
      btnSubmitQrisCheck.textContent = 'Memuat...';
    }
    var qvItemsList = document.getElementById('qvItemsList');
    if (qvItemsList) {
      while (qvItemsList.firstChild) qvItemsList.removeChild(qvItemsList.firstChild);
      qvItemsList.appendChild(el('div', 'verify-item-vars', 'Mengambil rincian pesanan...'));
    }
    qrisVerifyModal.classList.add('active');

    K.fetchOrderDetailData(apiUrl, orderId).then(function (result) {
      if (!result.ok || !result.data) {
        closeQrisModal();
        K.showToast(toastContainer, 'galat', result.message || 'Gagal memuat detail pesanan.');
        return;
      }

      var order = result.data;
      var pres  = K.mapOrderPresentation(order);
      if (pres.status !== 'menunggu_pembayaran') {
        closeQrisModal();
        K.showToast(toastContainer, 'info', 'Status pesanan ini sudah berubah. Memuat ulang rincian...');
        fetchDetailSnapshot();
        return;
      }
      var sum   = K.summarizeOrderItems(order.items || []);
      qrisLoading = false;

      K.setText('qvOrderId', order.number || ('#' + order.id));
      K.setText('qvCustomer', formatPelangganLine(order));
      K.setText('qvMeja', String(order.no_meja || '-'));
      K.setText('qvItemSummary', sum.ringkasan + ' (' + sum.jumlah + ' item)');
      K.setText('qvDurasi', order.waktu_pemesanan || '-');
      K.setText('qvBatasBayar', order.deadline ? (order.deadline + ' WIB (15 menit)') : '-');
      K.setText('qvCatatan', order.catatan || 'Tidak ada');
      K.setText('qvRef', order.midtrans_order_id || 'Belum terdaftar');
      K.setText('qvSubtotal', K.formatRupiah(order.subtotal || 0));
      K.setText('qvPajak', K.formatRupiah(order.tax || 0));
      K.setText('qvTotal', K.formatRupiah(order.total_harga || 0));

      var badgeBayar = document.getElementById('qvBadgeBayar');
      if (badgeBayar) {
        badgeBayar.className = 'badge-pill ' + pres.badgeBayarClass;
        badgeBayar.textContent = pres.badgeBayarText;
      }
      var badgeStatus = document.getElementById('qvBadgeStatus');
      if (badgeStatus) {
        badgeStatus.className = 'badge-pill ' + pres.badgeStatusClass;
        badgeStatus.textContent = pres.badgeStatusText;
      }

      K.renderVerifyModalItems(qvItemsList, order.items || [], assetsUrl);

      if (btnSubmitQrisCheck) {
        btnSubmitQrisCheck.disabled = false;
        btnSubmitQrisCheck.textContent = 'Cek Status QRIS';
      }
    });
  }

  if (qrisVerifyForm) {
    qrisVerifyForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (qrisLoading) return;
      if (btnSubmitQrisCheck) {
        btnSubmitQrisCheck.disabled = true;
        btnSubmitQrisCheck.textContent = 'Memeriksa...';
      }
      K.submitFormAjax(qrisVerifyForm).then(function (result) {
        closeQrisModal();
        var json = result.json;
        if (json && json.flash && json.flash.pesan) {
          K.showToast(toastContainer, json.flash.tipe || (result.ok ? 'info' : 'galat'), json.flash.pesan);
        } else if (!result.ok) {
          K.showToast(toastContainer, 'galat', (json && json.message) || 'Gagal mengecek status pembayaran QRIS.');
        }
        if (json && json.order) {
          applyOrderUpdate(
            json.order,
            Number(json.uang_diterima || 0),
            typeof json.belumBayarCnt === 'number' ? json.belumBayarCnt : undefined
          );
        } else if (result.ok) {
          fetchDetailSnapshot();
        }
      });
    });
  }

  if (btnCloseQrisModal)  btnCloseQrisModal.addEventListener('click', closeQrisModal);
  if (btnCancelQrisModal) btnCancelQrisModal.addEventListener('click', closeQrisModal);
  if (qrisVerifyModal) {
    qrisVerifyModal.addEventListener('click', function (e) {
      if (e.target === qrisVerifyModal) closeQrisModal();
    });
  }

  /* ===================== MODAL CETAK STRUK ===================== */
  var strukModal           = document.getElementById('strukModal');
  var btnCloseStrukModal   = document.getElementById('btnCloseStrukModal');
  var btnCancelStrukModal  = document.getElementById('btnCancelStrukModal');
  var btnConfirmCetakStruk = document.getElementById('btnConfirmCetakStruk');

  function closeStrukModal() {
    if (strukModal) strukModal.classList.remove('active');
  }

  function openStrukModal() {
    if (!strukModal || !apiUrl) return;
    var smItemsList = document.getElementById('smItemsList');
    if (smItemsList) {
      while (smItemsList.firstChild) smItemsList.removeChild(smItemsList.firstChild);
      smItemsList.appendChild(el('div', 'verify-item-vars', 'Mengambil rincian struk...'));
    }
    strukModal.classList.add('active');

    K.fetchOrderDetailData(apiUrl, orderId).then(function (result) {
      if (!result.ok || !result.data) {
        closeStrukModal();
        K.showToast(toastContainer, 'galat', result.message || 'Gagal memuat detail struk.');
        return;
      }

      var order = result.data;
      var pres  = K.mapOrderPresentation(order);
      var sum   = K.summarizeOrderItems(order.items || []);

      K.setText('smOrderId', order.number || ('#' + order.id));
      K.setText('smCustomer', formatPelangganLine(order));
      K.setText('smMeja', String(order.no_meja || '-'));
      K.setText('smItemSummary', sum.ringkasan + ' / ' + sum.jumlah + ' item');
      K.setText('smKasir', order.nama_kasir || '-');
      K.setText('smCatatan', order.catatan || 'Tidak ada');

      var badgeStatus = document.getElementById('smBadgeStatus');
      if (badgeStatus) {
        badgeStatus.className = 'badge-pill ' + pres.badgeStatusClass;
        badgeStatus.textContent = pres.badgeStatusText;
      }

      K.renderVerifyModalItems(smItemsList, order.items || [], assetsUrl, true, true);
    });
  }

  if (btnCloseStrukModal)  btnCloseStrukModal.addEventListener('click', closeStrukModal);
  if (btnCancelStrukModal) btnCancelStrukModal.addEventListener('click', closeStrukModal);
  if (btnConfirmCetakStruk) {
    btnConfirmCetakStruk.addEventListener('click', function () {
      window.print();
    });
  }
  if (strukModal) {
    strukModal.addEventListener('click', function (e) {
      if (e.target === strukModal) closeStrukModal();
    });
  }

  /* ===================== MODAL KONFIRMASI STATUS (SIAP / SELESAI / BATAL) ===================== */
  var confirmModal = document.getElementById('confirmModal');
  var confirmForm  = document.getElementById('confirmModalForm');
  var btnCancel    = document.getElementById('btnCancelModal');
  var btnConfirm   = document.getElementById('btnConfirmModal');
  var inputAction  = document.getElementById('confirmOrderAction');
  var modalTitle   = document.getElementById('confirmModalTitle');
  var modalDesc    = document.getElementById('confirmModalDesc');
  var iconWrap     = document.getElementById('confirmModalIconWrap');

  function openConfirmModal(aksi) {
    if (!confirmModal || !inputAction) return;
    var cfg = K.ACTION_COPY[aksi] || {
      title: 'Konfirmasi aksi?',
      desc: function (n) { return 'Lanjutkan pemrosesan pesanan ' + n + '?'; },
      btn: 'Lanjutkan'
    };
    var orderNumEl = document.querySelector('.detail-order-id');
    var nomor = orderNumEl ? orderNumEl.textContent : ('#' + orderId);

    inputAction.value = aksi;
    if (modalTitle) modalTitle.textContent = cfg.title;
    if (modalDesc)  modalDesc.textContent  = cfg.desc(nomor);
    if (btnConfirm) {
      btnConfirm.disabled = false;
      btnConfirm.textContent = cfg.btn;
      btnConfirm.style.background = aksi === 'batal' ? '#DC2626' : '';
    }
    if (iconWrap) {
      iconWrap.style.background = aksi === 'batal' ? '#FEE2E2' : '';
      iconWrap.style.color      = aksi === 'batal' ? '#DC2626' : '';
    }
    confirmModal.classList.add('active');
  }

  function closeConfirmModal() {
    if (confirmModal) confirmModal.classList.remove('active');
    if (btnConfirm) btnConfirm.disabled = false;
  }

  if (btnCancel) btnCancel.addEventListener('click', closeConfirmModal);
  if (confirmModal) {
    confirmModal.addEventListener('click', function (e) {
      if (e.target === confirmModal) closeConfirmModal();
    });
  }

  if (confirmForm) {
    confirmForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var aksi = inputAction ? inputAction.value : '';
      if (!aksi) return;

      if (btnConfirm) {
        btnConfirm.disabled = true;
        btnConfirm.textContent = 'Memproses...';
      }

      K.patchOrderStatus(apiUrl, orderId, aksi).then(function (result) {
        closeConfirmModal();
        if (result.ok) {
          K.showToast(toastContainer, 'sukses', result.message || 'Status pesanan berhasil diperbarui.');
          fetchDetailSnapshot();
          return;
        }
        K.showToast(toastContainer, 'galat', result.message || 'Gagal memperbarui status pesanan.');
      });
    });
  }

  /* ===================== DELEGASI KLIK TOMBOL DI KOLOM KANAN ===================== */
  if (sideCol) {
    sideCol.addEventListener('click', function (e) {
      if (e.target.closest('.btn-open-tunai-modal')) {
        openTunaiModal();
        return;
      }
      if (e.target.closest('.btn-open-qris-modal')) {
        openQrisModal();
        return;
      }
      if (e.target.closest('.btn-open-struk-modal')) {
        openStrukModal();
        return;
      }
      if (e.target.closest('#btnOpenCancelModal')) {
        openConfirmModal('batal');
        return;
      }
      var statusBtn = e.target.closest('.btn-detail-status');
      if (statusBtn) {
        var aksi = statusBtn.getAttribute('data-aksi') || '';
        if (aksi) openConfirmModal(aksi);
      }
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeTunaiModal();
      closeQrisModal();
      closeStrukModal();
      closeConfirmModal();
    }
  });
})();
