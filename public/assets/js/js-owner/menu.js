/**
 * js-owner/menu.js — Interaksi CRUD Menu & Kustomisasi Owner (?page=owner-menu).
 * Terhubung ke endpoint /api/admin/menu.php (GET, POST ?action=store, PUT ?action=update, DELETE ?action=delete)
 * serta helper upload foto universal (?page=owner-menu&action=upload-foto) untuk semua perangkat.
 */
(function () {
  'use strict';

  var K = window.QuickBrewKasir || null;
  var root = document.getElementById('ownerMenuRoot');
  if (!root) return;

  var adminMenuApi        = root.getAttribute('data-admin-menu-api') || '';
  var adminKustomisasiApi = root.getAttribute('data-admin-kustomisasi-api') || '';
  var uploadUrl      = root.getAttribute('data-upload-url') || '';
  var assetsBase     = (root.getAttribute('data-assets-base') || '').replace(/\/$/, '');
  var fallbackImgUrl = root.getAttribute('data-fallback-img') || '';
  var csrfToken      = root.getAttribute('data-csrf-token') || '';
  var toastContainer = document.getElementById('apiToastContainer');

  function formatRupiah(val) {
    if (K && typeof K.formatRupiah === 'function') {
      return K.formatRupiah(val);
    }
    var num = Math.round(Number(val) || 0);
    return 'Rp ' + String(num).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  var toastTimer = null;

  function showToast(tipe, pesan) {
    if (toastTimer) {
      clearTimeout(toastTimer);
      toastTimer = null;
    }
    if (K && typeof K.showToast === 'function') {
      K.showToast(toastContainer, tipe, pesan);
    } else if (toastContainer && pesan) {
      while (toastContainer.firstChild) {
        toastContainer.removeChild(toastContainer.firstChild);
      }
      var t = document.createElement('div');
      t.className = 'kasir-flash kasir-flash--' + (tipe || 'info');
      t.setAttribute('role', 'status');
      t.textContent = String(pesan || '');
      toastContainer.appendChild(t);
    }
    if (!toastContainer) return;
    toastTimer = setTimeout(function () {
      var box = toastContainer.firstElementChild;
      if (!box) return;
      box.style.transition = 'opacity 0.3s ease';
      box.style.opacity = '0';
      setTimeout(function () {
        if (box.parentNode === toastContainer) {
          toastContainer.removeChild(box);
        }
      }, 310);
    }, 5000);
  }

  function parseJsonTag(id, fallback) {
    var el = document.getElementById(id);
    if (!el) return fallback;
    try {
      return JSON.parse(el.textContent || '');
    } catch (e) {
      return fallback;
    }
  }

  var state = {
    menus: parseJsonTag('ownerInitialMenusJson', []),
    defaultCustom: parseJsonTag('ownerDefaultCustomJson', {}),
    kustomisasiGroups: parseJsonTag('ownerKustomisasiAllJson', []),
    category: 'all',
    query: '',
    selectedPhotoFile: null,
    previewObjectUrl: null,
    deleteTargetId: null,
    isSubmitting: false
  };

  function resolveImageUrl(relOrUrl) {
    var raw = String(relOrUrl || '').trim();
    if (!raw) return fallbackImgUrl;
    if (/^https?:\/\//i.test(raw)) return raw;
    if (raw.indexOf('images/') === 0) {
      return assetsBase + '/' + raw;
    }
    return assetsBase + '/images/menu/' + raw.replace(/^\/+/, '');
  }

  function extractRawImageName(imagePath) {
    var raw = String(imagePath || '').trim();
    if (!raw || raw === 'images/logo.png') return '';
    if (/^https?:\/\//i.test(raw)) return raw;
    var parts = raw.split('/');
    return parts[parts.length - 1] || '';
  }

  function isMenuAvailable(item) {
    if (!item) return false;
    var active = item.active === undefined ? true : Boolean(item.active);
    if (!active) return false;
    if (item.status !== undefined) {
      return item.status === 'available';
    }
    return Number(item.stock || 0) > 0;
  }

  /* ===================== SIDEBAR, TOPBAR, & PLACEHOLDER NAV ===================== */
  var profileWrapper = document.getElementById('profileDropdownWrapper');
  var profileBtn     = document.getElementById('profileDropdownBtn');
  var ownerSidebar   = document.querySelector('.owner-sidebar');
  var mobileMenuBtn  = document.getElementById('btnOwnerSidebarToggle');
  var bellBtn        = document.getElementById('btnOwnerBell');

  function closeAllKebabMenus() {
    document.querySelectorAll('.owner-card-kebab-wrap.open').forEach(function (w) {
      w.classList.remove('open');
      var b = w.querySelector('.owner-kebab-btn');
      if (b) b.setAttribute('aria-expanded', 'false');
    });
  }

  if (profileBtn && profileWrapper) {
    profileBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      closeAllKebabMenus();
      var open = profileWrapper.classList.toggle('active');
      profileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  if (mobileMenuBtn && ownerSidebar) {
    mobileMenuBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      ownerSidebar.classList.toggle('open');
    });
  }

  if (bellBtn) {
    bellBtn.addEventListener('click', function () {
      var cnt = Number(bellBtn.getAttribute('data-pending-count') || 0);
      showToast(
        'info',
        cnt > 0
          ? ('Terdapat ' + cnt + ' pesanan menunggu pembayaran hari ini.')
          : 'Tidak ada pesanan yang menunggu pembayaran saat ini.'
      );
    });
  }

  document.querySelectorAll('.nav-link[data-owner-soon]').forEach(function (link) {
    link.addEventListener('click', function (e) {
      e.preventDefault();
      var label = link.getAttribute('data-owner-soon') || 'Fitur ini';
      showToast('info', 'Halaman ' + label + ' Owner akan dibangun pada tahap berikutnya.');
      if (ownerSidebar) ownerSidebar.classList.remove('open');
    });
  });

  document.addEventListener('click', function (e) {
    if (profileWrapper && !profileWrapper.contains(e.target)) {
      profileWrapper.classList.remove('active');
      if (profileBtn) profileBtn.setAttribute('aria-expanded', 'false');
    }
    if (!e.target.closest('.owner-card-kebab-wrap')) {
      closeAllKebabMenus();
    }
    if (ownerSidebar && ownerSidebar.classList.contains('open') && !ownerSidebar.contains(e.target) && e.target !== mobileMenuBtn) {
      ownerSidebar.classList.remove('open');
    }
  });

  /* ===================== FALLBACK GAMBAR RUSAK ===================== */
  function showThumbPlaceholder(imgEl) {
    if (!imgEl) return;
    var ph = imgEl.nextElementSibling;
    if (ph && ph.classList.contains('owner-card-thumb-placeholder')) {
      imgEl.classList.add('is-hidden');
      ph.classList.remove('is-hidden');
    } else if (fallbackImgUrl && imgEl.src !== fallbackImgUrl) {
      imgEl.src = fallbackImgUrl;
    }
  }

  function attachImageFallback(imgEl) {
    if (!imgEl) return;
    if (imgEl.complete && imgEl.naturalWidth === 0) {
      showThumbPlaceholder(imgEl);
      return;
    }
    imgEl.addEventListener('error', function onErr() {
      imgEl.removeEventListener('error', onErr);
      showThumbPlaceholder(imgEl);
    });
  }

  function createThumbPlaceholder(nama) {
    var box = document.createElement('div');
    box.className = 'owner-card-thumb-placeholder';
    box.setAttribute('role', 'img');
    box.setAttribute('aria-label', 'Gambar ' + String(nama || 'menu') + ' tidak tersedia');
    box.appendChild(createSvgIcon(
      '<svg class="owner-thumb-placeholder-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      '<rect x="3" y="3" width="18" height="18" rx="2"></rect>' +
      '<circle cx="8.5" cy="8.5" r="1.5"></circle>' +
      '<path d="m21 15-5-5L5 21"></path></svg>'
    ));
    var lbl = document.createElement('span');
    lbl.className = 'owner-thumb-placeholder-text';
    lbl.textContent = 'Tidak ada gambar';
    box.appendChild(lbl);
    return box;
  }

  document.querySelectorAll('.owner-card-thumb').forEach(attachImageFallback);

  /* ===================== RENDER DAFTAR KARTU MENU ===================== */
  var gridEl = document.getElementById('ownerMenuGrid');

  function getFilteredMenus() {
    var q   = state.query.toLowerCase();
    var cat = state.category;
    return state.menus.filter(function (item) {
      var itemCat  = String(item.category || '').toLowerCase();
      var itemName = String(item.name || '').toLowerCase();
      var itemDesc = String(item.description || '').toLowerCase();
      if (cat !== 'all' && itemCat !== cat) return false;
      if (q && itemName.indexOf(q) === -1 && itemDesc.indexOf(q) === -1) return false;
      return true;
    });
  }

  function createSvgIcon(pathsHtml) {
    var span = document.createElement('span');
    span.style.display = 'inline-flex';
    span.innerHTML = pathsHtml;
    return span.firstChild;
  }

  function renderMenuGrid() {
    if (!gridEl) return;
    while (gridEl.firstChild) gridEl.removeChild(gridEl.firstChild);

    var filtered = getFilteredMenus();
    if (filtered.length === 0) {
      var empty = document.createElement('div');
      empty.className = 'owner-menu-empty';
      var t = document.createElement('p');
      t.className = 'owner-menu-empty-title';
      t.textContent = state.menus.length === 0
        ? 'Belum ada menu yang terdaftar.'
        : 'Tidak ada menu yang cocok dengan filter saat ini.';
      var s = document.createElement('p');
      s.className = 'owner-menu-empty-sub';
      s.textContent = state.menus.length === 0
        ? 'Klik tombol + Tambah Menu di kanan atas untuk menambahkan menu baru.'
        : 'Coba kata kunci lain atau pilih tab kategori Semua.';
      empty.appendChild(t);
      empty.appendChild(s);
      gridEl.appendChild(empty);
      return;
    }

    filtered.forEach(function (item) {
      var id        = Number(item.id || 0);
      var nama      = String(item.name || '');
      var desc      = String(item.description || '').trim() || 'Belum ada deskripsi.';
      var harga     = Number(item.price || 0);
      var kat       = String(item.category || 'minuman');
      var available = isMenuAvailable(item);
      var rawImg    = String(item.image || '').trim();
      var hasImage  = rawImg !== '' && rawImg !== 'images/logo.png';

      var card = document.createElement('article');
      card.className = 'owner-menu-card';
      card.setAttribute('data-menu-id', String(id));
      card.setAttribute('data-category', kat);

      // Kebab menu
      var kebabWrap = document.createElement('div');
      kebabWrap.className = 'owner-card-kebab-wrap';

      var kebabBtn = document.createElement('button');
      kebabBtn.type = 'button';
      kebabBtn.className = 'owner-kebab-btn';
      kebabBtn.setAttribute('aria-label', 'Aksi untuk ' + nama);
      kebabBtn.setAttribute('aria-haspopup', 'menu');
      kebabBtn.setAttribute('aria-expanded', 'false');
      kebabBtn.appendChild(createSvgIcon(
        '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' +
        '<circle cx="12" cy="5" r="2"></circle><circle cx="12" cy="12" r="2"></circle><circle cx="12" cy="19" r="2"></circle></svg>'
      ));

      var kebabMenu = document.createElement('div');
      kebabMenu.className = 'owner-kebab-menu';
      kebabMenu.setAttribute('role', 'menu');

      var btnEdit = document.createElement('button');
      btnEdit.type = 'button';
      btnEdit.className = 'owner-kebab-item act-edit-menu';
      btnEdit.setAttribute('data-menu-id', String(id));
      btnEdit.appendChild(createSvgIcon(
        '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
        '<path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>'
      ));
      var spEdit = document.createElement('span');
      spEdit.textContent = 'Edit Menu';
      btnEdit.appendChild(spEdit);

      var btnToggle = document.createElement('button');
      btnToggle.type = 'button';
      btnToggle.className = 'owner-kebab-item act-toggle-status';
      btnToggle.setAttribute('data-menu-id', String(id));
      btnToggle.appendChild(createSvgIcon(
        '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
        '<polyline points="20 6 9 17 4 12"></polyline></svg>'
      ));
      var spToggle = document.createElement('span');
      spToggle.textContent = available ? 'Tandai Habis' : 'Tandai Tersedia';
      btnToggle.appendChild(spToggle);

      var btnDel = document.createElement('button');
      btnDel.type = 'button';
      btnDel.className = 'owner-kebab-item is-danger act-delete-menu';
      btnDel.setAttribute('data-menu-id', String(id));
      btnDel.appendChild(createSvgIcon(
        '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
        '<polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>'
      ));
      var spDel = document.createElement('span');
      spDel.textContent = 'Hapus Menu';
      btnDel.appendChild(spDel);

      kebabMenu.appendChild(btnEdit);
      kebabMenu.appendChild(btnToggle);
      kebabMenu.appendChild(btnDel);
      kebabWrap.appendChild(kebabBtn);
      kebabWrap.appendChild(kebabMenu);
      card.appendChild(kebabWrap);

      // Gambar (Frame 168x168 seragam dengan Menu Kasir)
      var thumbWrap = document.createElement('div');
      thumbWrap.className = 'owner-card-thumb-wrap';
      var placeholderEl = createThumbPlaceholder(nama);
      if (hasImage) {
        var img = document.createElement('img');
        img.className = 'owner-card-thumb';
        img.loading = 'lazy';
        img.alt = nama;
        img.src = resolveImageUrl(rawImg);
        placeholderEl.classList.add('is-hidden');
        attachImageFallback(img);
        thumbWrap.appendChild(img);
      }
      thumbWrap.appendChild(placeholderEl);
      card.appendChild(thumbWrap);

      // Nama & Deskripsi
      var h2 = document.createElement('h2');
      h2.className = 'owner-card-title';
      h2.textContent = nama;
      card.appendChild(h2);

      var pDesc = document.createElement('p');
      pDesc.className = 'owner-card-desc';
      pDesc.textContent = desc;
      card.appendChild(pDesc);

      // Footer Harga + Status
      var footer = document.createElement('div');
      footer.className = 'owner-card-footer';
      var priceEl = document.createElement('span');
      priceEl.className = 'owner-card-price';
      priceEl.textContent = formatRupiah(harga);
      var statusEl = document.createElement('span');
      statusEl.className = 'owner-status-pill ' + (available ? 'is-available' : 'is-soldout');
      statusEl.textContent = available ? 'Tersedia' : 'Habis';
      footer.appendChild(priceEl);
      footer.appendChild(statusEl);
      card.appendChild(footer);

      gridEl.appendChild(card);
    });
  }

  /* ===================== PENCARIAN & FILTER TAB KATEGORI ===================== */
  var searchInput = document.getElementById('ownerMenuSearch');
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      state.query = String(searchInput.value || '').trim();
      renderMenuGrid();
    });
  }

  document.querySelectorAll('#ownerCategoryTabs .owner-cat-tab').forEach(function (tab) {
    tab.addEventListener('click', function () {
      var cat = tab.getAttribute('data-category') || 'all';
      state.category = cat;
      document.querySelectorAll('#ownerCategoryTabs .owner-cat-tab').forEach(function (btn) {
        var active = btn === tab;
        btn.classList.toggle('active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      renderMenuGrid();
    });
  });

  /* ===================== FETCH ULANG DAFTAR MENU DARI API ===================== */
  function refreshMenusFromApi() {
    if (!adminMenuApi) return Promise.resolve();
    return fetch(adminMenuApi, {
      method: 'GET',
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      }
    })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        if (json && json.success && Array.isArray(json.data)) {
          state.menus = json.data;
          renderMenuGrid();
        }
      })
      .catch(function () {});
  }

  function findMenuById(id) {
    var numId = Number(id);
    for (var i = 0; i < state.menus.length; i++) {
      if (Number(state.menus[i].id) === numId) return state.menus[i];
    }
    return null;
  }

  function formatPlusRupiah(val) {
    var num = Math.max(0, Math.round(parseDigitsOnly(val)));
    return '+Rp ' + String(num).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function parseDigitsOnly(val) {
    var digits = String(val === undefined || val === null ? '' : val).replace(/[^0-9]/g, '');
    return digits === '' ? NaN : Number(digits);
  }

  /* ===================== MODAL TAMBAH / EDIT MENU & UPLOAD FOTO ===================== */
  var menuModal           = document.getElementById('ownerMenuModal');
  var menuModalTitle      = document.getElementById('ownerMenuModalTitle');
  var menuModalSub        = document.getElementById('ownerMenuModalSub');
  var menuForm            = document.getElementById('ownerMenuForm');
  var menuFormId          = document.getElementById('menuFormId');
  var menuExistingImage   = document.getElementById('menuExistingImage');
  var menuExistingStock   = document.getElementById('menuExistingStock');
  var inputMenuName       = document.getElementById('inputMenuName');
  var inputMenuCategory   = document.getElementById('inputMenuCategory');
  var inputMenuPrice      = document.getElementById('inputMenuPrice');
  var inputMenuDesc       = document.getElementById('inputMenuDesc');
  var inputMenuStatus     = document.getElementById('inputMenuStatus');
  var inputMenuPhoto      = document.getElementById('inputMenuPhoto');
  var photoDropzone       = document.getElementById('photoUploadDropzone');
  var photoPreviewWrap    = document.getElementById('photoPreviewWrap');
  var photoPreviewImg     = document.getElementById('photoPreviewImg');
  var photoPreviewName    = document.getElementById('photoPreviewName');
  var photoEmptyHint      = document.getElementById('photoEmptyHint');
  var btnPickPhoto        = document.getElementById('btnPickPhoto');
  var btnClearPhoto       = document.getElementById('btnClearPhoto');
  var btnSubmitMenuForm   = document.getElementById('btnSubmitMenuForm');

  var drinkFieldset       = document.getElementById('drinkCustomFieldset');
  var customCategorySub   = document.getElementById('customCategorySub');
  var iceLevelFieldGroup  = document.getElementById('iceLevelFieldGroup');
  var inputSizePriceM     = document.getElementById('inputSizePriceM');
  var inputSizePriceL     = document.getElementById('inputSizePriceL');
  var inputAddonExtraShot = document.getElementById('inputAddonExtraShot');
  var inputAddonJelly     = document.getElementById('inputAddonJelly');
  var inputAddonBoba      = document.getElementById('inputAddonBoba');

  [inputSizePriceM, inputSizePriceL, inputAddonExtraShot, inputAddonJelly, inputAddonBoba].forEach(function (inp) {
    if (!inp) return;
    inp.addEventListener('blur', function () {
      var raw = String(inp.value || '').trim();
      if (raw === '') {
        inp.value = '';
        return;
      }
      var parsed = parseDigitsOnly(raw);
      inp.value = Number.isNaN(parsed) ? '' : formatPlusRupiah(parsed);
    });
  });

  function setPillActive(btn, active) {
    if (!btn) return;
    btn.classList.toggle('is-active', Boolean(active));
    btn.setAttribute('aria-pressed', active ? 'true' : 'false');
  }

  function isPillActive(group, val) {
    var btn = drinkFieldset
      ? drinkFieldset.querySelector('.owner-opt-pill[data-cust-group="' + group + '"][data-cust-val="' + val + '"]')
      : null;
    return Boolean(btn && btn.classList.contains('is-active'));
  }

  function getActiveGroupValues(group) {
    if (!drinkFieldset) return [];
    var out = [];
    drinkFieldset.querySelectorAll('.owner-opt-pill[data-cust-group="' + group + '"].is-active').forEach(function (btn) {
      var v = btn.getAttribute('data-cust-val');
      if (v) out.push(v);
    });
    return out;
  }

  function isAddonToggleActive(addonId) {
    var btn = drinkFieldset
      ? drinkFieldset.querySelector('.owner-addon-toggle[data-addon-toggle="' + addonId + '"]')
      : null;
    return Boolean(btn && btn.classList.contains('is-active'));
  }

  function syncCustomSubControls() {
    var mActive   = isPillActive('size', 'M');
    var lActive   = isPillActive('size', 'L');
    var iceActive = isPillActive('type', 'Ice');

    if (inputSizePriceM) inputSizePriceM.disabled = !mActive;
    if (inputSizePriceL) inputSizePriceL.disabled = !lActive;
    if (iceLevelFieldGroup) iceLevelFieldGroup.classList.toggle('is-sub-disabled', !iceActive);

    if (inputAddonExtraShot) inputAddonExtraShot.disabled = !isAddonToggleActive('extra-shot');
    if (inputAddonJelly)     inputAddonJelly.disabled     = !isAddonToggleActive('grass-jelly');
    if (inputAddonBoba)      inputAddonBoba.disabled      = !isAddonToggleActive('boba');
  }

  if (drinkFieldset) {
    drinkFieldset.addEventListener('click', function (e) {
      var pill = e.target.closest('.owner-opt-pill');
      if (pill) {
        setPillActive(pill, !pill.classList.contains('is-active'));
        syncCustomSubControls();
        return;
      }
      var addonBtn = e.target.closest('.owner-addon-toggle');
      if (addonBtn) {
        setPillActive(addonBtn, !addonBtn.classList.contains('is-active'));
        syncCustomSubControls();
      }
    });
  }

  function revokePreviewUrl() {
    if (state.previewObjectUrl) {
      URL.revokeObjectURL(state.previewObjectUrl);
      state.previewObjectUrl = null;
    }
  }

  function showPhotoPreview(src, label, allowClearSelected) {
    if (!photoPreviewWrap || !photoPreviewImg || !photoPreviewName) return;
    photoPreviewImg.src = src || fallbackImgUrl;
    photoPreviewName.textContent = label || 'foto-menu';
    photoPreviewWrap.style.display = 'flex';
    if (photoEmptyHint) photoEmptyHint.style.display = 'none';
    if (btnClearPhoto) btnClearPhoto.style.display = allowClearSelected ? '' : 'none';
  }

  function clearPhotoSelection(keepExistingPreview) {
    revokePreviewUrl();
    state.selectedPhotoFile = null;
    if (inputMenuPhoto) inputMenuPhoto.value = '';

    var existingImg = menuExistingImage ? menuExistingImage.value : '';
    if (keepExistingPreview && existingImg && existingImg !== 'images/logo.png') {
      showPhotoPreview(resolveImageUrl(existingImg), extractRawImageName(existingImg) || 'Foto saat ini', false);
      return;
    }

    if (photoPreviewWrap) photoPreviewWrap.style.display = 'none';
    if (photoEmptyHint) photoEmptyHint.style.display = '';
  }

  function handlePickedFile(file) {
    if (!file) return;
    var validTypes = ['image/jpeg', 'image/png', 'image/webp'];
    if (validTypes.indexOf(file.type) === -1) {
      showToast('galat', 'Format foto harus JPG, PNG, atau WEBP.');
      return;
    }
    if (file.size > 2 * 1024 * 1024) {
      showToast('galat', 'Ukuran foto maksimal 2 MB.');
      return;
    }
    revokePreviewUrl();
    state.selectedPhotoFile = file;
    state.previewObjectUrl  = URL.createObjectURL(file);
    var sizeKb = Math.max(1, Math.round(file.size / 1024));
    showPhotoPreview(state.previewObjectUrl, file.name + ' (' + sizeKb + ' KB)', true);
  }

  if (btnPickPhoto && inputMenuPhoto) {
    btnPickPhoto.addEventListener('click', function () {
      inputMenuPhoto.click();
    });
    inputMenuPhoto.addEventListener('change', function () {
      if (inputMenuPhoto.files && inputMenuPhoto.files[0]) {
        handlePickedFile(inputMenuPhoto.files[0]);
      }
    });
  }

  if (btnClearPhoto) {
    btnClearPhoto.addEventListener('click', function () {
      clearPhotoSelection(true);
    });
  }

  if (photoDropzone) {
    ['dragenter', 'dragover'].forEach(function (evName) {
      photoDropzone.addEventListener(evName, function (e) {
        e.preventDefault();
        e.stopPropagation();
        photoDropzone.classList.add('is-dragover');
      });
    });
    ['dragleave', 'drop'].forEach(function (evName) {
      photoDropzone.addEventListener(evName, function (e) {
        e.preventDefault();
        e.stopPropagation();
        photoDropzone.classList.remove('is-dragover');
      });
    });
    photoDropzone.addEventListener('drop', function (e) {
      var dt = e.dataTransfer;
      if (dt && dt.files && dt.files[0]) {
        handlePickedFile(dt.files[0]);
      }
    });
  }

  function syncDrinkCustomizationState() {
    var cat       = inputMenuCategory ? String(inputMenuCategory.value || '') : '';
    var isMinuman = cat === '' || cat === 'minuman';
    if (drinkFieldset) drinkFieldset.disabled = !isMinuman;
    if (customCategorySub) {
      customCategorySub.textContent = isMinuman
        ? 'Konfigurasi ukuran dan tambahan harga untuk minuman.'
        : 'Kustomisasi minuman otomatis nonaktif untuk kategori ' + (cat === 'makanan' ? 'Makanan.' : 'Dessert.');
    }
  }

  if (inputMenuCategory) {
    inputMenuCategory.addEventListener('change', syncDrinkCustomizationState);
  }

  function buildCustomObjFromGroups(groups) {
    if (!Array.isArray(groups) || groups.length === 0) return null;
    var out = {
      size:   { options: [], prices: {} },
      type:   { options: [] },
      sugar:  { options: [] },
      ice:    { options: [] },
      addons: {}
    };
    groups.forEach(function (grp) {
      var kode  = String(grp && grp.kode || '');
      var items = Array.isArray(grp && grp.items) ? grp.items : [];
      if (kode === 'size') {
        items.forEach(function (it) {
          var val = String(it.nilai || '');
          if (it.aktif) out.size.options.push(val);
          if (val === 'M' || val === 'L') {
            out.size.prices[val] = Number(it.harga_tambahan || 0);
          }
        });
      } else if (kode === 'type' || kode === 'sugar' || kode === 'ice') {
        items.forEach(function (it) {
          if (it.aktif) out[kode].options.push(String(it.nilai || ''));
        });
      } else if (kode === 'addons') {
        items.forEach(function (it) {
          var aid = String(it.id || '');
          if (aid) {
            out.addons[aid] = {
              active: Boolean(it.aktif),
              price: Number(it.harga_tambahan || 0)
            };
          }
        });
      }
    });
    return out;
  }

  function refreshKustomisasiFromApi() {
    if (!adminKustomisasiApi) return Promise.resolve();
    return fetch(adminKustomisasiApi, {
      method: 'GET',
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      }
    })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        if (json && json.success && Array.isArray(json.data)) {
          state.kustomisasiGroups = json.data;
        }
      })
      .catch(function () {});
  }

  function collectKustomisasiPatchUpdates() {
    if (!Array.isArray(state.kustomisasiGroups) || state.kustomisasiGroups.length === 0) {
      return [];
    }
    var curMap = {};
    state.kustomisasiGroups.forEach(function (grp) {
      var items = Array.isArray(grp && grp.items) ? grp.items : [];
      items.forEach(function (it) {
        curMap[String(it.id)] = it;
      });
    });

    var desired = [];
    var sizes   = getActiveGroupValues('size');
    var types   = getActiveGroupValues('type');
    var sugars  = getActiveGroupValues('sugar');
    var ices    = getActiveGroupValues('ice');

    desired.push({ id: 'size-s', aktif: sizes.indexOf('S') !== -1, harga_tambahan: 0, hasPrice: true });
    desired.push({
      id: 'size-m',
      aktif: sizes.indexOf('M') !== -1,
      harga_tambahan: resolvePriceOrDefault(inputSizePriceM, curMap['size-m'] ? Number(curMap['size-m'].harga_tambahan || 0) : 3000),
      hasPrice: true
    });
    desired.push({
      id: 'size-l',
      aktif: sizes.indexOf('L') !== -1,
      harga_tambahan: resolvePriceOrDefault(inputSizePriceL, curMap['size-l'] ? Number(curMap['size-l'].harga_tambahan || 0) : 5000),
      hasPrice: true
    });

    desired.push({ id: 'type-hot', aktif: types.indexOf('Hot') !== -1, hasPrice: false });
    desired.push({ id: 'type-ice', aktif: types.indexOf('Ice') !== -1, hasPrice: false });

    desired.push({ id: 'sugar-normal', aktif: sugars.indexOf('Normal Sugar') !== -1, hasPrice: false });
    desired.push({ id: 'sugar-less',   aktif: sugars.indexOf('Less Sugar') !== -1,   hasPrice: false });
    desired.push({ id: 'sugar-extra',  aktif: sugars.indexOf('Extra Sugar') !== -1,  hasPrice: false });

    desired.push({ id: 'ice-normal', aktif: ices.indexOf('Normal Ice') !== -1, hasPrice: false });
    desired.push({ id: 'ice-less',   aktif: ices.indexOf('Less Ice') !== -1,   hasPrice: false });
    desired.push({ id: 'ice-extra',  aktif: ices.indexOf('Extra Ice') !== -1,  hasPrice: false });

    [
      { id: 'extra-shot',  inp: inputAddonExtraShot, fallback: 4000 },
      { id: 'grass-jelly', inp: inputAddonJelly,     fallback: 3000 },
      { id: 'boba',        inp: inputAddonBoba,      fallback: 3000 }
    ].forEach(function (ad) {
      var prev = curMap[ad.id];
      desired.push({
        id: ad.id,
        aktif: isAddonToggleActive(ad.id),
        harga_tambahan: resolvePriceOrDefault(ad.inp, prev ? Number(prev.harga_tambahan || 0) : ad.fallback),
        hasPrice: true
      });
    });

    var updates = [];
    desired.forEach(function (next) {
      var prev = curMap[next.id];
      if (!prev) return;
      var body = {};
      if (Boolean(prev.aktif) !== Boolean(next.aktif)) {
        body.aktif = Boolean(next.aktif);
      }
      if (next.hasPrice && Number(prev.harga_tambahan || 0) !== Number(next.harga_tambahan)) {
        body.harga_tambahan = Number(next.harga_tambahan);
      }
      if (Object.keys(body).length > 0) {
        updates.push({ id: next.id, body: body });
      }
    });
    return updates;
  }

  function saveKustomisasiUpdatesIfDrink(categorySlug) {
    if (categorySlug !== 'minuman' || !adminKustomisasiApi) {
      return Promise.resolve();
    }
    var updates = collectKustomisasiPatchUpdates();
    if (updates.length === 0) return Promise.resolve();

    return Promise.all(updates.map(function (u) {
      return fetch(adminKustomisasiApi + '?action=update&id=' + encodeURIComponent(u.id), {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify(u.body)
      }).then(function (res) {
        return res.json().catch(function () { return null; }).then(function (json) {
          if (!res.ok || !json || !json.success) {
            throw new Error((json && json.message) || 'Gagal memperbarui kustomisasi (' + u.id + ').');
          }
          return json;
        });
      });
    })).then(function () {
      return refreshKustomisasiFromApi();
    });
  }

  function resetCustomizationInputs(customObj) {
    var effectiveObj = (customObj && typeof customObj === 'object')
      ? customObj
      : buildCustomObjFromGroups(state.kustomisasiGroups);
    var hasCustom = Boolean(effectiveObj && typeof effectiveObj === 'object');
    if (!drinkFieldset) return;

    if (!hasCustom) {
      drinkFieldset.querySelectorAll('.owner-opt-pill, .owner-addon-toggle').forEach(function (btn) {
        setPillActive(btn, true);
      });
      if (inputSizePriceM)     inputSizePriceM.value     = '';
      if (inputSizePriceL)     inputSizePriceL.value     = '';
      if (inputAddonExtraShot) inputAddonExtraShot.value = '';
      if (inputAddonJelly)     inputAddonJelly.value     = '';
      if (inputAddonBoba)      inputAddonBoba.value      = '';
      syncCustomSubControls();
      return;
    }

    ['size', 'type', 'sugar', 'ice'].forEach(function (grp) {
      var grpData = effectiveObj[grp];
      var opts = Array.isArray(grpData) ? grpData : (grpData && Array.isArray(grpData.options) ? grpData.options : null);
      drinkFieldset.querySelectorAll('.owner-opt-pill[data-cust-group="' + grp + '"]').forEach(function (btn) {
        var val = btn.getAttribute('data-cust-val');
        setPillActive(btn, opts ? opts.indexOf(val) !== -1 : true);
      });
    });

    var sizePrices = (effectiveObj.size && effectiveObj.size.prices) ? effectiveObj.size.prices : {};
    if (inputSizePriceM) inputSizePriceM.value = sizePrices.M !== undefined ? formatPlusRupiah(sizePrices.M) : '';
    if (inputSizePriceL) inputSizePriceL.value = sizePrices.L !== undefined ? formatPlusRupiah(sizePrices.L) : '';

    var addonsMap = {};
    if (Array.isArray(effectiveObj.addons)) {
      effectiveObj.addons.forEach(function (a) {
        if (a && a.id) addonsMap[a.id] = a;
      });
    } else if (effectiveObj.addons && typeof effectiveObj.addons === 'object') {
      addonsMap = effectiveObj.addons;
    }

    ['extra-shot', 'grass-jelly', 'boba'].forEach(function (aid) {
      var tBtn = drinkFieldset.querySelector('.owner-addon-toggle[data-addon-toggle="' + aid + '"]');
      var entry = addonsMap[aid];
      var isAct = entry ? (entry.active === undefined ? true : Boolean(entry.active)) : (Object.keys(addonsMap).length === 0);
      setPillActive(tBtn, isAct);
    });

    if (inputAddonExtraShot) {
      inputAddonExtraShot.value = addonsMap['extra-shot'] && addonsMap['extra-shot'].price !== undefined
        ? formatPlusRupiah(addonsMap['extra-shot'].price)
        : '';
    }
    if (inputAddonJelly) {
      inputAddonJelly.value = addonsMap['grass-jelly'] && addonsMap['grass-jelly'].price !== undefined
        ? formatPlusRupiah(addonsMap['grass-jelly'].price)
        : '';
    }
    if (inputAddonBoba) {
      inputAddonBoba.value = addonsMap['boba'] && addonsMap['boba'].price !== undefined
        ? formatPlusRupiah(addonsMap['boba'].price)
        : '';
    }
    syncCustomSubControls();
  }

  function openAddMenuModal() {
    if (!menuModal) return;
    if (menuModalTitle) menuModalTitle.textContent = 'Tambah Menu';
    if (menuModalSub) menuModalSub.textContent = 'Lengkapi informasi menu baru.';
    if (btnSubmitMenuForm) btnSubmitMenuForm.textContent = 'Simpan Menu';
    if (menuFormId) menuFormId.value = '';
    if (menuExistingImage) menuExistingImage.value = '';
    if (menuExistingStock) menuExistingStock.value = '50';
    if (inputMenuName) inputMenuName.value = '';
    if (inputMenuCategory) inputMenuCategory.value = '';
    if (inputMenuPrice) inputMenuPrice.value = '';
    if (inputMenuDesc) inputMenuDesc.value = '';
    if (inputMenuStatus) inputMenuStatus.value = '';

    clearPhotoSelection(false);
    resetCustomizationInputs(null);
    syncDrinkCustomizationState();

    menuModal.classList.add('active');
    setTimeout(function () {
      if (inputMenuName) inputMenuName.focus();
    }, 40);
  }

  function openEditMenuModal(item) {
    if (!menuModal || !item) return;
    if (menuModalTitle) menuModalTitle.textContent = 'Edit Menu';
    if (menuModalSub) menuModalSub.textContent = 'Perbarui informasi menu yang dipilih.';
    if (btnSubmitMenuForm) btnSubmitMenuForm.textContent = 'Simpan Menu';
    if (menuFormId) menuFormId.value = String(item.id || '');
    if (menuExistingImage) menuExistingImage.value = String(item.image || '');
    var curStock = Number(item.finished_stock !== undefined ? item.finished_stock : (item.stock || 0));
    if (menuExistingStock) menuExistingStock.value = String(curStock > 0 ? curStock : 50);

    if (inputMenuName) inputMenuName.value = String(item.name || '');
    if (inputMenuCategory) inputMenuCategory.value = String(item.category || 'minuman');
    if (inputMenuPrice) inputMenuPrice.value = String(Number(item.price || 0));
    if (inputMenuDesc) inputMenuDesc.value = String(item.description || '');
    if (inputMenuStatus) inputMenuStatus.value = isMenuAvailable(item) ? 'available' : 'soldout';

    clearPhotoSelection(true);
    resetCustomizationInputs(item.customizations || null);
    syncDrinkCustomizationState();

    menuModal.classList.add('active');
  }

  function closeMenuModal() {
    if (!menuModal) return;
    menuModal.classList.remove('active');
    clearPhotoSelection(false);
  }

  var btnOpenAddMenu  = document.getElementById('btnOpenAddMenu');
  var btnCloseModal   = document.getElementById('btnCloseMenuModal');
  var btnCancelModal  = document.getElementById('btnCancelMenuModal');
  if (btnOpenAddMenu) btnOpenAddMenu.addEventListener('click', openAddMenuModal);
  if (btnCloseModal)  btnCloseModal.addEventListener('click', closeMenuModal);
  if (btnCancelModal) btnCancelModal.addEventListener('click', closeMenuModal);
  if (menuModal) {
    menuModal.addEventListener('click', function (e) {
      if (e.target === menuModal && !state.isSubmitting) closeMenuModal();
    });
  }

  function readJsonResponse(res) {
    return res.json().catch(function () { return null; }).then(function (json) {
      return { ok: res.ok, status: res.status, json: json };
    });
  }

  function uploadSelectedPhotoIfNeeded(menuName) {
    if (!state.selectedPhotoFile) {
      var prev = menuExistingImage ? menuExistingImage.value : '';
      return Promise.resolve(extractRawImageName(prev));
    }
    var fd = new FormData();
    fd.append('photo', state.selectedPhotoFile);
    fd.append('menu_name', menuName || 'menu');
    fd.append('csrf_token', csrfToken);

    return fetch(uploadUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': csrfToken
      },
      body: fd
    })
      .then(readJsonResponse)
      .then(function (result) {
        if (!result.ok || !result.json || !result.json.success || !result.json.data || !result.json.data.filename) {
          throw new Error((result.json && result.json.message) || 'Gagal mengunggah foto menu.');
        }
        return String(result.json.data.filename);
      });
  }

  function resolvePriceOrDefault(inputEl, defaultPrice) {
    var raw = inputEl ? String(inputEl.value || '').trim() : '';
    if (raw === '') return defaultPrice;
    var parsed = parseDigitsOnly(raw);
    return Number.isNaN(parsed) ? defaultPrice : Math.max(0, Math.round(parsed));
  }

  if (menuForm) {
    menuForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (state.isSubmitting) return;

      var editId   = menuFormId ? String(menuFormId.value || '').trim() : '';
      var nameVal  = inputMenuName ? String(inputMenuName.value || '').trim() : '';
      var catVal   = inputMenuCategory ? String(inputMenuCategory.value || '').trim() : '';
      var rawPrice = inputMenuPrice ? String(inputMenuPrice.value || '').trim() : '';
      var priceVal = Math.round(parseDigitsOnly(rawPrice));
      var descVal  = inputMenuDesc ? String(inputMenuDesc.value || '').trim() : '';
      var statRaw  = inputMenuStatus ? String(inputMenuStatus.value || '').trim() : '';
      var statVal  = statRaw || 'available';
      var baseStk  = Math.max(1, Number(menuExistingStock ? menuExistingStock.value : 50) || 50);

      if (!nameVal) {
        showToast('galat', 'Nama menu wajib diisi.');
        if (inputMenuName) inputMenuName.focus();
        return;
      }
      if (!catVal) {
        showToast('galat', 'Silakan pilih kategori menu.');
        if (inputMenuCategory) inputMenuCategory.focus();
        return;
      }
      if (rawPrice === '' || Number.isNaN(priceVal) || priceVal <= 0) {
        showToast('galat', 'Harga dasar harus berupa angka lebih dari Rp 0.');
        if (inputMenuPrice) inputMenuPrice.focus();
        return;
      }
      if (!statRaw) {
        showToast('galat', 'Silakan pilih status ketersediaan menu.');
        if (inputMenuStatus) inputMenuStatus.focus();
        return;
      }
      if (catVal === 'minuman') {
        if (getActiveGroupValues('size').length === 0) {
          showToast('galat', 'Pilih minimal 1 ukuran untuk kategori Minuman.');
          return;
        }
        if (getActiveGroupValues('type').length === 0) {
          showToast('galat', 'Pilih minimal 1 tipe minuman (Hot atau Ice).');
          return;
        }
        if (getActiveGroupValues('sugar').length === 0) {
          showToast('galat', 'Pilih minimal 1 opsi Level Gula untuk kategori Minuman.');
          return;
        }
        if (getActiveGroupValues('ice').length === 0) {
          showToast('galat', 'Pilih minimal 1 opsi Level Ice untuk kategori Minuman.');
          return;
        }
      }

      state.isSubmitting = true;
      var origBtnText = btnSubmitMenuForm ? btnSubmitMenuForm.textContent : 'Simpan Menu';
      if (btnSubmitMenuForm) {
        btnSubmitMenuForm.disabled = true;
        btnSubmitMenuForm.textContent = 'Menyimpan...';
      }

      uploadSelectedPhotoIfNeeded(nameVal)
        .then(function (imageFilename) {
          var payload = {
            name: nameVal,
            category: catVal,
            price: priceVal,
            description: descVal,
            image: imageFilename,
            stock: statVal === 'available' ? baseStk : 0,
            active: true
          };

          var isEdit   = Boolean(editId);
          var endpoint = isEdit
            ? (adminMenuApi + '?action=update&id=' + encodeURIComponent(editId))
            : (adminMenuApi + '?action=store');

          return fetch(endpoint, {
            method: isEdit ? 'PUT' : 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-Requested-With': 'XMLHttpRequest',
              'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify(payload)
          }).then(function (res) {
            return res.json().catch(function () { return null; }).then(function (json) {
              return { ok: Boolean(res.ok && json && json.success), json: json };
            });
          });
        })
        .then(function (result) {
          if (!result.ok) {
            throw new Error((result.json && result.json.message) || 'Gagal menyimpan data menu.');
          }
          return saveKustomisasiUpdatesIfDrink(catVal).then(function () {
            return result;
          });
        })
        .then(function (result) {
          closeMenuModal();
          showToast('sukses', (result.json && result.json.message) || 'Menu berhasil disimpan.');
          return refreshMenusFromApi();
        })
        .catch(function (err) {
          showToast('galat', (err && err.message) || 'Terjadi kesalahan saat menyimpan menu.');
        })
        .finally(function () {
          state.isSubmitting = false;
          if (btnSubmitMenuForm) {
            btnSubmitMenuForm.disabled = false;
            btnSubmitMenuForm.textContent = origBtnText;
          }
        });
    });
  }

  /* ===================== TOGGLE STATUS CEPAT & HAPUS MENU ===================== */
  function toggleMenuAvailability(item) {
    if (!item || !adminMenuApi) return;
    var currentlyAvail = isMenuAvailable(item);
    var nextStock      = currentlyAvail ? 0 : Math.max(1, Number(item.finished_stock || 50) || 50);

    fetch(adminMenuApi + '?action=update&id=' + encodeURIComponent(String(item.id)), {
      method: 'PUT',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': csrfToken
      },
      body: JSON.stringify({
        stock: nextStock,
        active: true
      })
    })
      .then(readJsonResponse)
      .then(function (result) {
        if (!result.ok || !result.json || !result.json.success) {
          showToast('galat', (result.json && result.json.message) || 'Gagal mengubah status menu.');
          return null;
        }
        return refreshMenusFromApi().then(function () {
          var updated = findMenuById(item.id);
          if (nextStock > 0 && updated && !isMenuAvailable(updated)) {
            showToast('info', 'Stok menu sudah diisi, tetapi "' + item.name + '" tetap Habis karena stok bahan baku di resep masih kosong.');
            return;
          }
          showToast('sukses', 'Status "' + item.name + '" diubah menjadi ' + (nextStock > 0 ? 'Tersedia.' : 'Habis.'));
        });
      })
      .catch(function () {
        showToast('galat', 'Gagal menghubungi server untuk mengubah status menu.');
      });
  }

  var deleteModal       = document.getElementById('ownerDeleteModal');
  var deleteTargetName  = document.getElementById('deleteMenuTargetName');
  var deleteFallbackBox = document.getElementById('deleteFallbackBox');
  var btnConfirmDelete  = document.getElementById('btnConfirmDeleteMenu');
  var btnCancelDelete   = document.getElementById('btnCancelDeleteModal');
  var btnCloseDelete    = document.getElementById('btnCloseDeleteModal');
  var btnFallbackSold   = document.getElementById('btnFallbackSoldout');

  function openDeleteModal(item) {
    if (!deleteModal || !item) return;
    state.deleteTargetId = Number(item.id);
    if (deleteTargetName) deleteTargetName.textContent = String(item.name || '-');
    if (deleteFallbackBox) deleteFallbackBox.style.display = 'none';
    if (btnConfirmDelete) {
      btnConfirmDelete.disabled = false;
      btnConfirmDelete.textContent = 'Hapus Menu';
    }
    deleteModal.classList.add('active');
  }

  function closeDeleteModal() {
    if (!deleteModal) return;
    deleteModal.classList.remove('active');
    state.deleteTargetId = null;
  }

  if (btnCancelDelete) btnCancelDelete.addEventListener('click', closeDeleteModal);
  if (btnCloseDelete)  btnCloseDelete.addEventListener('click', closeDeleteModal);
  if (deleteModal) {
    deleteModal.addEventListener('click', function (e) {
      if (e.target === deleteModal) closeDeleteModal();
    });
  }

  if (btnConfirmDelete) {
    btnConfirmDelete.addEventListener('click', function () {
      if (!state.deleteTargetId || !adminMenuApi) return;
      btnConfirmDelete.disabled = true;
      btnConfirmDelete.textContent = 'Menghapus...';

      fetch(adminMenuApi + '?action=delete&id=' + encodeURIComponent(String(state.deleteTargetId)), {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrfToken
        }
      })
        .then(function (res) {
          return res.json().catch(function () { return null; }).then(function (json) {
            return { ok: Boolean(res.ok && json && json.success), status: res.status, json: json };
          });
        })
        .then(function (result) {
          btnConfirmDelete.disabled = false;
          btnConfirmDelete.textContent = 'Hapus Menu';

          if (!result.ok) {
            if (deleteFallbackBox) {
              deleteFallbackBox.style.display = result.status === 409 ? 'flex' : 'none';
            }
            showToast('galat', (result.json && result.json.message) || 'Gagal menghapus menu.');
            return;
          }
          closeDeleteModal();
          showToast('sukses', (result.json && result.json.message) || 'Menu berhasil dihapus.');
          refreshMenusFromApi();
        })
        .catch(function () {
          btnConfirmDelete.disabled = false;
          btnConfirmDelete.textContent = 'Hapus Menu';
          showToast('galat', 'Terjadi kesalahan jaringan saat menghapus menu.');
        });
    });
  }

  if (btnFallbackSold) {
    btnFallbackSold.addEventListener('click', function () {
      var target = findMenuById(state.deleteTargetId);
      closeDeleteModal();
      if (target && isMenuAvailable(target)) {
        toggleMenuAvailability(target);
      } else if (target) {
        showToast('info', 'Menu "' + target.name + '" sudah berstatus Habis.');
      }
    });
  }

  /* ===================== DELEGASI KLIK GRID KARTU MENU ===================== */
  if (gridEl) {
    gridEl.addEventListener('click', function (e) {
      var kebabBtn = e.target.closest('.owner-kebab-btn');
      if (kebabBtn) {
        e.stopPropagation();
        var wrap = kebabBtn.closest('.owner-card-kebab-wrap');
        var wasOpen = wrap && wrap.classList.contains('open');
        closeAllKebabMenus();
        if (wrap && !wasOpen) {
          wrap.classList.add('open');
          kebabBtn.setAttribute('aria-expanded', 'true');
        }
        return;
      }

      var editBtn = e.target.closest('.act-edit-menu');
      if (editBtn) {
        closeAllKebabMenus();
        var mEdit = findMenuById(editBtn.getAttribute('data-menu-id'));
        if (mEdit) openEditMenuModal(mEdit);
        return;
      }

      var toggleBtn = e.target.closest('.act-toggle-status');
      if (toggleBtn) {
        closeAllKebabMenus();
        var mTog = findMenuById(toggleBtn.getAttribute('data-menu-id'));
        if (mTog) toggleMenuAvailability(mTog);
        return;
      }

      var delBtn = e.target.closest('.act-delete-menu');
      if (delBtn) {
        closeAllKebabMenus();
        var mDel = findMenuById(delBtn.getAttribute('data-menu-id'));
        if (mDel) openDeleteModal(mDel);
      }
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeAllKebabMenus();
      if (!state.isSubmitting) closeMenuModal();
      closeDeleteModal();
      if (profileWrapper) profileWrapper.classList.remove('active');
      if (ownerSidebar) ownerSidebar.classList.remove('open');
    }
  });
})();
