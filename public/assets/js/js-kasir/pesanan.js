/**
 * pesanan.js — QuickBrew Kasir (Halaman Pesanan ?page=kasir-pesanan)
 * Terintegrasi penuh dengan basis data lewat KasirController::pesanan() (AJAX JSON / PRG)
 * dan public/api/kasir/pemesanan.php (show detail modal, PATCH ubah status).
 * Setiap aksi kasir langsung memperbarui UI tanpa reload halaman.
 */
(function () {
  'use strict';

  var K = window.QuickBrewKasir;
  if (!K) return;

  var antreanSection = document.getElementById('antreanSection');
  var pageRoute      = antreanSection ? (antreanSection.getAttribute('data-page-route') || 'kasir-pesanan') : 'kasir-pesanan';
  var pageUrl        = antreanSection ? (antreanSection.getAttribute('data-page-url') || '') : '';
  var detailBaseUrl  = antreanSection ? (antreanSection.getAttribute('data-detail-url') || '?page=kasir-pesanan-detail') : '?page=kasir-pesanan-detail';
  var apiUrl         = antreanSection ? (antreanSection.getAttribute('data-api-url') || '') : '';
  var assetsUrl      = antreanSection ? (antreanSection.getAttribute('data-assets-url') || '') : '';
  var tbody          = document.getElementById('antreanTbody');
  var paginationInfo = document.getElementById('paginationInfo');
  var paginationCtrl = document.getElementById('paginationControls');
  var toastContainer = document.getElementById('apiToastContainer');

  var defaultDate = antreanSection ? (antreanSection.getAttribute('data-hari-ini') || K.getLocalTodayIso()) : K.getLocalTodayIso();

  var state = {
    status:  antreanSection ? (antreanSection.getAttribute('data-status') || 'semua') : 'semua',
    q:       antreanSection ? (antreanSection.getAttribute('data-q') || '') : '',
    tanggal: antreanSection ? (antreanSection.getAttribute('data-tanggal') || defaultDate) : defaultDate,
    per:     antreanSection ? (parseInt(antreanSection.getAttribute('data-per') || '10', 10) || 10) : 10,
    hal:     antreanSection ? (parseInt(antreanSection.getAttribute('data-hal') || '1', 10) || 1) : 1
  };

  var tabCounts = {};
  try {
    tabCounts = JSON.parse((antreanSection && antreanSection.getAttribute('data-counts')) || '{}') || {};
  } catch (e) {
    tabCounts = {};
  }

  K.consumePendingToast(toastContainer);

  function buildPesananUrl(status, q, hal, per, tanggal) {
    var tgl = typeof tanggal === 'string' ? tanggal : state.tanggal;
    return K.buildAntreanUrl(pageRoute, status, q, hal, per, tgl);
  }

  function buildDetailHref(orderId) {
    var sep = detailBaseUrl.indexOf('?') !== -1 ? '&' : '?';
    return detailBaseUrl + sep + 'id=' + encodeURIComponent(String(orderId));
  }

  function syncReturnInputsInForm(formEl) {
    if (!formEl) return;
    var rs = formEl.querySelector('input[name="return_status"]');
    var rq = formEl.querySelector('input[name="return_q"]');
    var rh = formEl.querySelector('input[name="return_hal"]');
    var rp = formEl.querySelector('input[name="return_per"]');
    var rt = formEl.querySelector('input[name="return_tanggal"]');
    if (rs) rs.value = state.status;
    if (rq) rq.value = state.q;
    if (rh) rh.value = String(state.hal);
    if (rp) rp.value = String(state.per);
    if (rt) rt.value = state.tanggal;
  }

  function syncHiddenDateInput(formEl) {
    if (!formEl) return;
    var tglHidden = formEl.querySelector('input[name="tanggal"]');
    if (state.tanggal && state.tanggal !== defaultDate) {
      if (!tglHidden) {
        tglHidden = document.createElement('input');
        tglHidden.type = 'hidden';
        tglHidden.name = 'tanggal';
        formEl.appendChild(tglHidden);
      }
      tglHidden.value = state.tanggal;
    } else if (tglHidden) {
      tglHidden.remove();
    }
  }

  function syncHiddenFormFields() {
    syncReturnInputsInForm(document.getElementById('tunaiVerifyForm'));
    syncReturnInputsInForm(document.getElementById('qrisVerifyForm'));
    syncReturnInputsInForm(document.getElementById('confirmModalForm'));

    var searchForm = document.getElementById('searchPesananForm');
    if (searchForm) {
      syncHiddenDateInput(searchForm);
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
        clearLink.href = buildPesananUrl(state.status, '', 1, state.per);
      } else if (clearLink) {
        clearLink.remove();
      }
    }

    var perPageForm = document.getElementById('perPageForm');
    if (perPageForm) {
      syncHiddenDateInput(perPageForm);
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

  function formatTanggalIndoIso(iso) {
    var m = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!m) return String(iso || '');
    var bulanIndo = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    var idx = parseInt(m[2], 10) - 1;
    return m[3] + ' ' + (bulanIndo[idx] || m[2]) + ' ' + m[1];
  }

  function syncDateFilterUi(tanggal) {
    var todayIso = K.getLocalTodayIso();
    var now = new Date();
    var yest = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
    var yesterdayIso = yest.getFullYear()
      + '-' + String(yest.getMonth() + 1).padStart(2, '0')
      + '-' + String(yest.getDate()).padStart(2, '0');

    var dateBtn = document.getElementById('dateFilterBtn');
    if (dateBtn) {
      var isToday = (tanggal === todayIso || tanggal === defaultDate);
      dateBtn.setAttribute('data-live-date', isToday ? '1' : '0');
      var span = dateBtn.querySelector('span');
      if (span) {
        if (isToday) {
          var hm = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
          span.textContent = 'Hari Ini, ' + formatTanggalIndoIso(todayIso) + ' \u2022 ' + hm;
        } else if (tanggal === yesterdayIso) {
          span.textContent = 'Kemarin, ' + formatTanggalIndoIso(tanggal);
        } else {
          span.textContent = formatTanggalIndoIso(tanggal);
        }
      }
    }

    document.querySelectorAll('#dateDropdownMenu .date-preset-item[data-date-preset]').forEach(function (item) {
      var preset = item.getAttribute('data-date-preset');
      var active = false;
      if (preset === 'hari_ini') active = (tanggal === todayIso || tanggal === defaultDate);
      else if (preset === 'kemarin') active = (tanggal === yesterdayIso);
      item.classList.toggle('active', active);
    });

    var inp = document.getElementById('inputFilterTanggal');
    if (inp && tanggal) {
      inp.value = tanggal;
    }
  }

  function applySnapshot(snapshot) {
    if (!snapshot) return;
    var pag = snapshot.paginasi || {};
    var rows = Array.isArray(pag.items) ? pag.items : [];

    state.status  = snapshot.status || 'semua';
    state.q       = typeof snapshot.q === 'string' ? snapshot.q : '';
    state.tanggal = typeof snapshot.tanggal === 'string' && snapshot.tanggal !== '' ? snapshot.tanggal : state.tanggal;
    state.per     = Number(snapshot.per || pag.per_halaman || state.per) || 10;
    state.hal     = Number(snapshot.hal || pag.halaman || 1) || 1;
    tabCounts     = snapshot.tabCounts || tabCounts;

    if (antreanSection) antreanSection.setAttribute('data-tanggal', state.tanggal);
    syncDateFilterUi(state.tanggal);

    K.renderSnapshotTable(tbody, rows, 8, state.status, state.q, renderPesananRow, state.tanggal);
    K.updateTabCountsAndBell(tabCounts, pageRoute, state.status, state.q, state.per, state.tanggal);
    K.renderPagination(
      paginationInfo,
      paginationCtrl,
      pageRoute,
      state.status,
      state.hal,
      state.per,
      Number(pag.total || 0),
      rows.length,
      state.q,
      state.tanggal
    );

    var searchInput = document.getElementById('searchPesanan');
    if (searchInput && searchInput.value !== state.q) {
      searchInput.value = state.q;
    }
    var perSelect = document.getElementById('perPageSelect');
    if (perSelect) {
      perSelect.value = String(state.per);
    }

    syncHiddenFormFields();

    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState(null, '', buildPesananUrl(state.status, state.q, state.hal, state.per, state.tanggal));
    }
  }

  function refreshSnapshot(statusKey, q, hal, per, onDone, tanggalOverride) {
    if (!pageUrl) {
      if (onDone) onDone(false);
      return;
    }
    var targetTanggal = typeof tanggalOverride === 'string' ? tanggalOverride : state.tanggal;
    if (tbody) tbody.classList.add('table-loading');
    K.fetchSnapshot(pageUrl, statusKey, q, hal, per, targetTanggal).then(function (result) {
      if (tbody) tbody.classList.remove('table-loading');
      if (!result.ok || !result.json || !result.json.snapshot) {
        K.showToast(toastContainer, 'galat', (result.json && result.json.message) || 'Gagal memuat pembaruan daftar pesanan.');
        if (onDone) onDone(false);
        return;
      }
      applySnapshot(result.json.snapshot);
      if (onDone) onDone(true);
    });
  }

  function formatPelangganLine(order) {
    var nama  = String(order.nama_pelanggan || '-');
    var email = String(order.email_pelanggan || '');
    return email !== '' ? (nama + ' (' + email + ')') : nama;
  }

  /* ===================== 1. MODAL KONFIRMASI AKSI STATUS (SIAP / SELESAI / BATAL) ===================== */
  var confirmModal = document.getElementById('confirmModal');
  var confirmForm  = document.getElementById('confirmModalForm');
  var btnCancel    = document.getElementById('btnCancelModal');
  var btnConfirm   = document.getElementById('btnConfirmModal');
  var inputOrderId = document.getElementById('confirmOrderId');
  var inputAction  = document.getElementById('confirmOrderAction');
  var modalTitle   = document.getElementById('confirmModalTitle');
  var modalDesc    = document.getElementById('confirmModalDesc');
  var defaultConfirmLabel = btnConfirm ? btnConfirm.textContent : 'Lanjutkan';

  function openConfirmModal(orderId, nomor, aksi) {
    var numId = parseInt(String(orderId || '0'), 10);
    if (!confirmModal || !inputOrderId || !inputAction || !numId || numId <= 0) return;

    var cfg = K.ACTION_COPY[aksi] || {
      title: 'Konfirmasi aksi?',
      desc: function (n) { return 'Lanjutkan pemrosesan pesanan ' + n + '?'; },
      btn: 'Lanjutkan'
    };

    inputOrderId.value = String(numId);
    inputAction.value  = String(aksi || '');
    if (modalTitle) modalTitle.textContent = cfg.title;
    if (modalDesc)  modalDesc.textContent  = cfg.desc(nomor || ('#' + numId));
    if (btnConfirm) {
      btnConfirm.disabled = false;
      btnConfirm.textContent = cfg.btn;
      defaultConfirmLabel = cfg.btn;
    }
    syncHiddenFormFields();
    confirmModal.classList.add('active');
  }

  function closeConfirmModal() {
    if (confirmModal) confirmModal.classList.remove('active');
    if (btnConfirm) {
      btnConfirm.disabled = false;
      btnConfirm.textContent = defaultConfirmLabel;
    }
  }

  if (btnCancel) btnCancel.addEventListener('click', closeConfirmModal);
  if (confirmModal) {
    confirmModal.addEventListener('click', function (e) {
      if (e.target === confirmModal) closeConfirmModal();
    });
  }

  if (confirmForm) {
    confirmForm.addEventListener('submit', function (e) {
      var aksi    = inputAction ? inputAction.value : '';
      var orderId = inputOrderId ? inputOrderId.value : '';
      var apiStatusActions = ['siap', 'selesai', 'batal'];

      e.preventDefault();
      syncHiddenFormFields();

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
          K.showToast(toastContainer, 'galat', (json && json.message) || 'Gagal memproses pesanan.');
        }
        if (json && json.snapshot) {
          applySnapshot(json.snapshot);
        } else if (result.ok) {
          refreshSnapshot(state.status, state.q, state.hal, state.per);
        }
      });
    });
  }

  /* ===================== 2. MODAL BAYAR TUNAI (API SHOW + KALKULATOR KEMBALIAN + AJAX POST) ===================== */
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

  var activeTunaiOrder = null;
  var activeTunaiTotal = 0;
  var tunaiLoading     = false;

  function hitungKembalianTunai() {
    if (!inputUangDiterima) return;
    if (tunaiLoading || activeTunaiTotal <= 0) {
      if (btnSubmitTunaiSuccess) btnSubmitTunaiSuccess.disabled = true;
      return;
    }

    var diterima = K.parseAngka(inputUangDiterima.value);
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
      if (cashErrorMsg) {
        cashErrorMsg.style.display = 'none';
      }
      if (btnSubmitTunaiSuccess) btnSubmitTunaiSuccess.disabled = false;
    }
  }

  function closeTunaiModal() {
    if (tunaiVerifyModal) tunaiVerifyModal.classList.remove('active');
    tunaiLoading = false;
    activeTunaiOrder = null;
    if (btnSubmitTunaiSuccess) {
      btnSubmitTunaiSuccess.disabled = false;
      btnSubmitTunaiSuccess.textContent = 'Konfirmasi Pembayaran';
    }
  }

  function openTunaiModal(orderId) {
    var numId = parseInt(String(orderId || '0'), 10);
    if (!tunaiVerifyModal || !apiUrl || !numId || numId <= 0) return;

    tunaiLoading = true;
    activeTunaiOrder = null;
    activeTunaiTotal = 0;
    if (tunaiPesananIdInput) tunaiPesananIdInput.value = String(numId);
    syncHiddenFormFields();

    K.setText('tvOrderId', 'Memuat...');
    K.setText('tvCustomer', '-');
    K.setText('tvMeja', '-');
    K.setText('tvItemSummary', '-');
    K.setText('tvDurasi', '-');
    K.setText('tvCatatan', 'Tidak ada');
    K.setText('tvSubtotal', 'Rp 0');
    K.setText('tvPajak', 'Rp 0');
    K.setText('tvTotal', 'Rp 0');
    if (tvKembalian) tvKembalian.textContent = 'Rp 0';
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

    K.fetchOrderDetailData(apiUrl, numId).then(function (result) {
      if (!result.ok || !result.data) {
        closeTunaiModal();
        K.showToast(toastContainer, 'galat', result.message || 'Gagal memuat detail pesanan.');
        return;
      }

      var order = result.data;
      var pres  = K.mapOrderPresentation(order);
      var sum   = K.summarizeOrderItems(order.items || []);

      tunaiLoading = false;
      activeTunaiOrder = { id: order.id, nomor: order.number };
      activeTunaiTotal = Number(order.total_harga) || 0;
      if (tunaiPesananIdInput) tunaiPesananIdInput.value = String(order.id);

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

      if (btnCancelFromTunai) {
        btnCancelFromTunai.style.display = order.status_pemesanan === 'menunggu_pembayaran' ? 'inline-block' : 'none';
      }

      K.renderVerifyModalItems(tvItemsList, order.items || [], assetsUrl);

      var defaultDiterima = activeTunaiTotal <= 30000
        ? 30000
        : Math.ceil(activeTunaiTotal / 10000) * 10000;
      if (inputUangDiterima) {
        inputUangDiterima.value = K.formatRibuan(defaultDiterima);
      }
      if (btnSubmitTunaiSuccess) {
        btnSubmitTunaiSuccess.textContent = 'Konfirmasi Pembayaran';
      }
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
      var pid      = tunaiPesananIdInput ? parseInt(tunaiPesananIdInput.value || '0', 10) : 0;
      if (tunaiLoading || pid <= 0 || diterima < activeTunaiTotal) {
        hitungKembalianTunai();
        return;
      }
      var hiddenCash = document.getElementById('tunaiUangDiterimaHidden');
      if (hiddenCash) hiddenCash.value = String(diterima);
      syncHiddenFormFields();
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
          K.showToast(toastContainer, 'galat', (json && json.message) || 'Gagal mengonfirmasi pembayaran tunai.');
        }
        if (json && json.snapshot) {
          applySnapshot(json.snapshot);
        } else if (result.ok) {
          refreshSnapshot(state.status, state.q, state.hal, state.per);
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
      openConfirmModal(target.id, target.nomor, 'batal');
    });
  }
  if (tunaiVerifyModal) {
    tunaiVerifyModal.addEventListener('click', function (e) {
      if (e.target === tunaiVerifyModal) closeTunaiModal();
    });
  }

  /* ===================== 3. MODAL CEK QRIS (API SHOW + AJAX POST cek_qris TANPA REFRESH) ===================== */
  var qrisVerifyModal    = document.getElementById('qrisVerifyModal');
  var qrisVerifyForm     = document.getElementById('qrisVerifyForm');
  var qrisPesananIdInput = document.getElementById('qrisPesananId');
  var btnCloseQrisModal  = document.getElementById('btnCloseQrisModal');
  var btnCancelQrisModal = document.getElementById('btnCancelQrisModal');
  var btnSubmitQrisCheck = document.getElementById('btnSubmitQrisCheck');
  var btnCancelFromQris  = document.getElementById('btnCancelOrderFromQris');

  var activeQrisOrder = null;
  var qrisLoading     = false;

  function closeQrisModal() {
    if (qrisVerifyModal) qrisVerifyModal.classList.remove('active');
    qrisLoading = false;
    activeQrisOrder = null;
    if (btnSubmitQrisCheck) {
      btnSubmitQrisCheck.disabled = false;
      btnSubmitQrisCheck.textContent = 'Cek Status QRIS';
    }
  }

  function openQrisModal(orderId) {
    var numId = parseInt(String(orderId || '0'), 10);
    if (!qrisVerifyModal || !apiUrl || !numId || numId <= 0) return;

    qrisLoading = true;
    activeQrisOrder = null;
    if (qrisPesananIdInput) qrisPesananIdInput.value = String(numId);
    syncHiddenFormFields();

    K.setText('qvOrderId', 'Memuat...');
    K.setText('qvCustomer', '-');
    K.setText('qvMeja', '-');
    K.setText('qvItemSummary', '-');
    K.setText('qvDurasi', '-');
    K.setText('qvBatasBayar', '-');
    K.setText('qvCatatan', 'Tidak ada');
    K.setText('qvRef', '-');
    K.setText('qvSubtotal', 'Rp 0');
    K.setText('qvPajak', 'Rp 0');
    K.setText('qvTotal', 'Rp 0');

    if (btnSubmitQrisCheck) {
      btnSubmitQrisCheck.disabled = true;
      btnSubmitQrisCheck.textContent = 'Memuat...';
    }
    if (btnCancelFromQris) btnCancelFromQris.style.display = 'none';

    var qvItemsList = document.getElementById('qvItemsList');
    if (qvItemsList) {
      while (qvItemsList.firstChild) qvItemsList.removeChild(qvItemsList.firstChild);
      var loadingNode = document.createElement('div');
      loadingNode.className = 'verify-item-vars';
      loadingNode.textContent = 'Mengambil rincian pesanan...';
      qvItemsList.appendChild(loadingNode);
    }

    qrisVerifyModal.classList.add('active');

    K.fetchOrderDetailData(apiUrl, numId).then(function (result) {
      if (!result.ok || !result.data) {
        closeQrisModal();
        K.showToast(toastContainer, 'galat', result.message || 'Gagal memuat detail pesanan.');
        return;
      }

      var order = result.data;
      var pres  = K.mapOrderPresentation(order);
      var sum   = K.summarizeOrderItems(order.items || []);

      qrisLoading = false;
      activeQrisOrder = { id: order.id, nomor: order.number };
      if (qrisPesananIdInput) qrisPesananIdInput.value = String(order.id);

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

      if (btnCancelFromQris) {
        btnCancelFromQris.style.display = order.status_pemesanan === 'menunggu_pembayaran' ? 'inline-block' : 'none';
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
      var pid = qrisPesananIdInput ? parseInt(qrisPesananIdInput.value || '0', 10) : 0;
      if (qrisLoading || pid <= 0) {
        return;
      }
      syncHiddenFormFields();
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
          K.showToast(toastContainer, 'galat', (json && json.message) || 'Gagal memeriksa status QRIS.');
        }
        if (json && json.snapshot) {
          applySnapshot(json.snapshot);
        } else if (result.ok) {
          refreshSnapshot(state.status, state.q, state.hal, state.per);
        }
      });
    });
  }

  if (btnCloseQrisModal)  btnCloseQrisModal.addEventListener('click', closeQrisModal);
  if (btnCancelQrisModal) btnCancelQrisModal.addEventListener('click', closeQrisModal);
  if (btnCancelFromQris) {
    btnCancelFromQris.addEventListener('click', function () {
      if (!activeQrisOrder) return;
      var target = activeQrisOrder;
      closeQrisModal();
      openConfirmModal(target.id, target.nomor, 'batal');
    });
  }
  if (qrisVerifyModal) {
    qrisVerifyModal.addEventListener('click', function (e) {
      if (e.target === qrisVerifyModal) closeQrisModal();
    });
  }

  /* ===================== 4. MODAL CETAK STRUK (API SHOW + window.print()) ===================== */
  var strukModal           = document.getElementById('strukModal');
  var btnCloseStrukModal   = document.getElementById('btnCloseStrukModal');
  var btnCancelStrukModal  = document.getElementById('btnCancelStrukModal');
  var btnConfirmCetakStruk = document.getElementById('btnConfirmCetakStruk');

  function closeStrukModal() {
    if (strukModal) strukModal.classList.remove('active');
  }

  function openStrukModal(orderId, autoPrint) {
    var numId = parseInt(String(orderId || '0'), 10);
    if (!strukModal || !apiUrl || !numId || numId <= 0) return;

    K.setText('smOrderId', 'Memuat...');
    K.setText('smCustomer', '-');
    K.setText('smMeja', '-');
    K.setText('smItemSummary', '-');
    K.setText('smKasir', '-');
    K.setText('smCatatan', 'Tidak ada');

    var smItemsList = document.getElementById('smItemsList');
    if (smItemsList) {
      while (smItemsList.firstChild) smItemsList.removeChild(smItemsList.firstChild);
      var loadingNode = document.createElement('div');
      loadingNode.className = 'verify-item-vars';
      loadingNode.textContent = 'Mengambil rincian struk...';
      smItemsList.appendChild(loadingNode);
    }

    strukModal.classList.add('active');

    K.fetchOrderDetailData(apiUrl, numId).then(function (result) {
      if (!result.ok || !result.data) {
        closeStrukModal();
        K.showToast(toastContainer, 'galat', result.message || 'Gagal memuat detail struk pesanan.');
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

      K.renderVerifyModalItems(smItemsList, order.items || [], assetsUrl, true);

      if (autoPrint) {
        setTimeout(function () { window.print(); }, 150);
      }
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

  /* ===================== 5. EVENT DELEGATION TABEL ANTREAN PESANAN ===================== */
  if (tbody) {
    tbody.addEventListener('click', function (e) {
      var printBtn = e.target.closest('.btn-print-order');
      if (printBtn) {
        openStrukModal(printBtn.getAttribute('data-order-id'), true);
        return;
      }

      var modalBtn = e.target.closest('.btn-open-modal');
      if (modalBtn) {
        var orderId = modalBtn.getAttribute('data-order-id');
        var nomor   = modalBtn.getAttribute('data-order-nomor') || '';
        var aksi    = modalBtn.getAttribute('data-aksi') || '';

        if (aksi === 'bayar_tunai') {
          openTunaiModal(orderId);
        } else if (aksi === 'cek_qris') {
          openQrisModal(orderId);
        } else if (aksi === 'siap' || aksi === 'selesai' || aksi === 'batal') {
          openConfirmModal(orderId, nomor, aksi);
        }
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

  /* ===================== 6. PAGINATION, TAB FILTER, & SEARCH TANPA REFRESH (8 KOLOM) ===================== */
  function renderPesananRow(row) {
    var pres = K.mapOrderPresentation(row);
    var tr = document.createElement('tr');
    tr.setAttribute('data-status', pres.dataFilter);

    // 1. ID Pesanan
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

    var linkDetail = document.createElement('a');
    linkDetail.href = buildDetailHref(row.id);
    linkDetail.className = 'btn-action-solid';
    linkDetail.textContent = 'Detail';
    actionsDiv.appendChild(linkDetail);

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

  K.initHeaderDropdownsAndClock();

  // Integrasi filter tanggal dropdown di halaman Pesanan tanpa refresh halaman
  var dateDropdownWrapper = document.getElementById('dateDropdownWrapper');
  var dateDropdownMenu    = document.getElementById('dateDropdownMenu');
  var dateFilterBtn       = document.getElementById('dateFilterBtn');

  function closeDateDropdown() {
    if (dateDropdownWrapper) dateDropdownWrapper.classList.remove('active');
    if (dateFilterBtn) dateFilterBtn.setAttribute('aria-expanded', 'false');
  }

  if (dateDropdownMenu) {
    dateDropdownMenu.querySelectorAll('.date-preset-item[data-date-preset]').forEach(function (presetLink) {
      presetLink.addEventListener('click', function (e) {
        if (!pageUrl) return;
        e.preventDefault();
        var preset = presetLink.getAttribute('data-date-preset');
        var nextTanggal = state.tanggal;
        if (preset === 'hari_ini') {
          nextTanggal = K.getLocalTodayIso();
        } else if (preset === 'kemarin') {
          var n = new Date();
          var y = new Date(n.getFullYear(), n.getMonth(), n.getDate() - 1);
          nextTanggal = y.getFullYear()
            + '-' + String(y.getMonth() + 1).padStart(2, '0')
            + '-' + String(y.getDate()).padStart(2, '0');
        }
        closeDateDropdown();
        refreshSnapshot(state.status, state.q, 1, state.per, null, nextTanggal);
      });
    });

    var datePickerForm = dateDropdownMenu.querySelector('.date-picker-form');
    var datePickerInput = document.getElementById('inputFilterTanggal');
    if (datePickerForm && datePickerInput) {
      datePickerForm.addEventListener('submit', function (e) {
        if (!pageUrl) return;
        e.preventDefault();
        var picked = (datePickerInput.value || '').trim();
        if (!picked) return;
        var minIso = K.getMinHistoryDateIso();
        var maxIso = K.getLocalTodayIso();
        if (picked < minIso || picked > maxIso) {
          K.showToast(toastContainer, 'galat', 'Riwayat pesanan kasir hanya tersedia maksimal 14 hari terakhir.');
          return;
        }
        closeDateDropdown();
        refreshSnapshot(state.status, state.q, 1, state.per, null, picked);
      });
    }
  }
})();
