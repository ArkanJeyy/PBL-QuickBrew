/**
 * Interaksi Halaman Pengaturan Owner (?page=owner-pengaturan)
 * - Sub-navigasi tab: Profil Akun & Kelola Akun
 * - Update profil Owner sendiri (?page=owner-pengaturan&action=update-profil)
 * - CRUD Kelola Akun Kasir & Owner (/api/admin/pengguna.php)
 */
(function () {
    'use strict';

    const root = document.getElementById('ownerPengaturanRoot');
    if (!root) return;

    const updateProfilUrl = root.dataset.updateProfilUrl || '?page=owner-pengaturan&action=update-profil';
    const penggunaApi     = root.dataset.penggunaApi || '/api/admin/pengguna.php';
    const currentUserId   = Number(root.dataset.currentUserId || 0);
    const csrfToken       = root.dataset.csrfToken || '';

    const toastContainer  = document.getElementById('apiToastContainer');

    function showToast(type, message) {
        if (!toastContainer) return;
        const el = document.createElement('div');
        el.className = 'owner-toast toast-' + type;
        el.textContent = message;
        toastContainer.innerHTML = '';
        toastContainer.appendChild(el);
        window.setTimeout(() => {
            if (el.parentNode) el.remove();
        }, 5000);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    async function parseJsonSafe(res) {
        try {
            return await res.json();
        } catch (_) {
            return null;
        }
    }

    /* ===================== SIDEBAR MOBILE & TOPBAR ===================== */
    const sidebarToggle = document.getElementById('btnOwnerSidebarToggle');
    const sidebar       = document.querySelector('.owner-sidebar');
    function closeSidebar() {
        if (!sidebar) return;
        sidebar.classList.remove('open');
        if (sidebarToggle) sidebarToggle.setAttribute('aria-expanded', 'false');
    }
    if (sidebarToggle && sidebar) {
        sidebarToggle.setAttribute('aria-expanded', 'false');
        sidebarToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const opened = sidebar.classList.toggle('open');
            sidebarToggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
        });
        document.addEventListener('click', (e) => {
            if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && e.target !== sidebarToggle) {
                closeSidebar();
            }
        });
    }

    const btnBell = document.getElementById('btnOwnerBell');
    if (btnBell) {
        btnBell.addEventListener('click', () => {
            const cnt = Number(btnBell.dataset.pendingCount || 0);
            showToast('info', cnt > 0
                ? cnt + ' pesanan masih menunggu pembayaran hari ini.'
                : 'Semua pesanan hari ini sudah tertangani.');
        });
    }

    /* ===================== SUB-TAB NAVIGASI ===================== */
    const subnavButtons = document.querySelectorAll('.subnav-btn[data-tab-target]');
    const panelProfil   = document.getElementById('panelProfilAkun');
    const panelKelola   = document.getElementById('panelKelolaAkun');

    function switchTab(target) {
        const isKelola = target === 'kelola-akun';
        subnavButtons.forEach((btn) => {
            const active = btn.dataset.tabTarget === target;
            btn.classList.toggle('active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        if (panelProfil) panelProfil.classList.toggle('active', !isKelola);
        if (panelKelola) panelKelola.classList.toggle('active', isKelola);
        try {
            const url = new URL(window.location.href);
            if (isKelola) {
                url.searchParams.set('tab', 'kelola-akun');
            } else {
                url.searchParams.delete('tab');
            }
            window.history.replaceState(null, '', url.pathname + url.search);
        } catch (_) {}
    }

    subnavButtons.forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.dataset.tabTarget || 'profil'));
    });

    /* ===================== TAB 1: PROFIL AKUN ===================== */
    const btnUbahFoto   = document.getElementById('btnUbahFoto');
    const inputFoto     = document.getElementById('inputFotoProfil');
    const avatarImg     = document.getElementById('profilAvatarImg');
    const avatarInitial = document.getElementById('profilAvatarInitial');
    const fotoHintText  = document.getElementById('fotoHintText');

    if (btnUbahFoto && inputFoto) {
        btnUbahFoto.addEventListener('click', () => inputFoto.click());
        inputFoto.addEventListener('change', () => {
            const file = inputFoto.files && inputFoto.files[0];
            if (!file) return;
            if (!/^image\/(jpeg|png|webp)$/i.test(file.type)) {
                showToast('error', 'Format foto harus JPG, PNG, atau WEBP.');
                inputFoto.value = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = (ev) => {
                if (avatarImg && ev.target && typeof ev.target.result === 'string') {
                    avatarImg.src = ev.target.result;
                    avatarImg.style.display = 'block';
                    if (avatarInitial) avatarInitial.style.display = 'none';
                    if (fotoHintText) fotoHintText.textContent = 'Pratinjau lokal foto dipilih (' + file.name + ').';
                }
            };
            reader.readAsDataURL(file);
        });
    }

    const formProfil = document.getElementById('formProfilOwner');
    if (formProfil) {
        formProfil.addEventListener('submit', async (e) => {
            e.preventDefault();
            const namaInput    = document.getElementById('profilNama');
            const userInput    = document.getElementById('profilUsername');
            const passInput    = document.getElementById('profilPassword');
            const confirmInput = document.getElementById('profilPasswordConfirm');
            const btnSimpan    = document.getElementById('btnSimpanProfil');

            const nama     = (namaInput ? namaInput.value : '').trim();
            const username = (userInput ? userInput.value : '').trim();
            const password = passInput ? passInput.value : '';
            const confirm  = confirmInput ? confirmInput.value : '';

            if (nama.length < 2) {
                showToast('error', 'Nama lengkap minimal 2 karakter.');
                return;
            }
            if (username.length < 3) {
                showToast('error', 'Username minimal 3 karakter.');
                return;
            }
            if (password !== '' && password.length < 8) {
                showToast('error', 'Password baru minimal 8 karakter.');
                return;
            }
            if (password !== confirm) {
                showToast('error', 'Konfirmasi password tidak cocok.');
                return;
            }

            if (btnSimpan) btnSimpan.disabled = true;
            try {
                const res = await fetch(updateProfilUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        csrf_token: csrfToken,
                        nama,
                        username,
                        password,
                        password_confirm: confirm,
                    }),
                });
                const json = await parseJsonSafe(res);
                if (!res.ok || !json || !json.success) {
                    showToast('error', (json && json.message) || 'Gagal memperbarui profil.');
                    return;
                }

                const topbarName   = document.getElementById('topbarOwnerName');
                const topbarAvatar = document.getElementById('topbarAvatarInitial');
                const initial      = nama.charAt(0).toUpperCase() || 'O';
                if (topbarName) topbarName.textContent = nama;
                if (topbarAvatar) topbarAvatar.textContent = initial;
                if (avatarInitial) avatarInitial.textContent = initial;
                if (passInput) passInput.value = '';
                if (confirmInput) confirmInput.value = '';

                await muatDaftarAkun();
                showToast('success', json.message || 'Profil berhasil diperbarui.');
            } catch (_) {
                showToast('error', 'Tidak dapat terhubung ke server.');
            } finally {
                if (btnSimpan) btnSimpan.disabled = false;
            }
        });
    }

    /* ===================== TAB 2: KELOLA AKUN ===================== */
    let accountsState = Array.isArray(window.__INITIAL_OWNER_ACCOUNTS__) ? window.__INITIAL_OWNER_ACCOUNTS__ : [];
    let roleFilter    = 'all';
    let searchQuery   = '';
    let deleteTargetId = 0;

    const tableBody      = document.getElementById('kelolaAkunTableBody');
    const searchInput    = document.getElementById('searchAkunInput');
    const filterPills    = document.querySelectorAll('.filter-pill[data-role-filter]');

    function renderAccountsTable() {
        if (!tableBody) return;
        const q = searchQuery.trim().toLowerCase();
        const filtered = accountsState.filter((ak) => {
            const matchRole = roleFilter === 'all' || String(ak.role) === roleFilter;
            const matchText = q === ''
                || String(ak.nama || '').toLowerCase().includes(q)
                || String(ak.username || '').toLowerCase().includes(q);
            return matchRole && matchText;
        });

        if (filtered.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="4" class="akun-empty-cell">Tidak ada akun yang cocok dengan filter.</td></tr>';
            return;
        }

        tableBody.innerHTML = filtered.map((ak) => {
            const id     = Number(ak.id || 0);
            const nama   = String(ak.nama || '');
            const user   = String(ak.username || '');
            const role   = String(ak.role || 'kasir');
            const isSelf = id === currentUserId;
            const init   = (nama.charAt(0) || 'U').toUpperCase();
            const badge  = role === 'admin'
                ? '<span class="role-badge role-owner">Owner</span>'
                : '<span class="role-badge role-kasir">Kasir</span>';

            return `
                <tr>
                    <td>
                        <div class="akun-user-cell">
                            <span class="akun-mini-avatar">${escapeHtml(init)}</span>
                            <div class="akun-name">${escapeHtml(nama)}${isSelf ? ' <span class="self-tag">(Anda)</span>' : ''}</div>
                        </div>
                    </td>
                    <td><span class="akun-username">@${escapeHtml(user)}</span></td>
                    <td>${badge}</td>
                    <td class="td-actions">
                        <button type="button" class="btn-row-action btn-edit-akun" data-id="${id}">Edit</button>
                        <button type="button" class="btn-row-action btn-delete-akun" data-id="${id}"${isSelf ? ' disabled title="Tidak dapat menghapus akun yang sedang login"' : ''}>Hapus</button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    async function muatDaftarAkun() {
        try {
            const res = await fetch(penggunaApi, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            const json = await parseJsonSafe(res);
            if (res.ok && json && json.success && Array.isArray(json.data)) {
                accountsState = json.data;
                renderAccountsTable();
            }
        } catch (_) {
            // Biarkan data SSR jika gagal sementara
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            searchQuery = searchInput.value || '';
            renderAccountsTable();
        });
    }

    filterPills.forEach((pill) => {
        pill.addEventListener('click', () => {
            roleFilter = pill.dataset.roleFilter || 'all';
            filterPills.forEach((p) => p.classList.toggle('active', p === pill));
            renderAccountsTable();
        });
    });

    /* ---------- Modal Tambah / Edit Akun ---------- */
    const modalAkun     = document.getElementById('modalAkun');
    const formModalAkun = document.getElementById('formModalAkun');
    const inputAkunId   = document.getElementById('modalAkunId');
    const inputAkunNama = document.getElementById('modalAkunNama');
    const inputAkunUser = document.getElementById('modalAkunUsername');
    const inputAkunRole = document.getElementById('modalAkunRole');
    const inputAkunPass = document.getElementById('modalAkunPassword');
    const labelPass     = document.getElementById('labelModalAkunPassword');
    const titleModal    = document.getElementById('modalAkunTitle');
    const subModal      = document.getElementById('modalAkunSub');

    function openAkunModal(akun) {
        if (!modalAkun) return;
        const isEdit = Boolean(akun);
        const isSelf = isEdit && Number(akun.id) === currentUserId;
        if (inputAkunId) inputAkunId.value = isEdit ? String(akun.id) : '';
        if (inputAkunNama) inputAkunNama.value = isEdit ? String(akun.nama || '') : '';
        if (inputAkunUser) inputAkunUser.value = isEdit ? String(akun.username || '') : '';
        if (inputAkunRole) {
            inputAkunRole.value = isEdit ? String(akun.role || 'kasir') : 'kasir';
            inputAkunRole.disabled = isSelf;
            inputAkunRole.title = isSelf ? 'Peran akun yang sedang login tidak dapat diubah.' : '';
        }
        if (inputAkunPass) {
            inputAkunPass.value = '';
            inputAkunPass.placeholder = isEdit ? 'Kosongkan jika tidak ingin mengubah password' : 'Minimal 8 karakter';
            inputAkunPass.required = !isEdit;
        }
        if (labelPass) labelPass.textContent = isEdit ? 'Password Baru (Opsional)' : 'Password';
        if (titleModal) titleModal.textContent = isEdit ? 'Edit Akun' : 'Tambah Akun';
        if (subModal) subModal.textContent = isEdit
            ? 'Perbarui data akun atau reset password bila diperlukan.'
            : 'Buat akun staf baru untuk akses Kasir atau Owner.';

        modalAkun.hidden = false;
        modalAkun.setAttribute('aria-hidden', 'false');
        if (inputAkunNama) inputAkunNama.focus();
    }

    function closeAkunModal() {
        if (!modalAkun) return;
        modalAkun.hidden = true;
        modalAkun.setAttribute('aria-hidden', 'true');
    }

    const btnTambahAkun = document.getElementById('btnTambahAkun');
    if (btnTambahAkun) btnTambahAkun.addEventListener('click', () => openAkunModal(null));
    const btnCloseModalAkun = document.getElementById('btnCloseModalAkun');
    if (btnCloseModalAkun) btnCloseModalAkun.addEventListener('click', closeAkunModal);
    const btnBatalModalAkun = document.getElementById('btnBatalModalAkun');
    if (btnBatalModalAkun) btnBatalModalAkun.addEventListener('click', closeAkunModal);
    if (modalAkun) {
        modalAkun.addEventListener('click', (e) => {
            if (e.target === modalAkun) closeAkunModal();
        });
    }

    if (formModalAkun) {
        formModalAkun.addEventListener('submit', async (e) => {
            e.preventDefault();
            const id       = Number(inputAkunId ? inputAkunId.value : 0);
            const nama     = (inputAkunNama ? inputAkunNama.value : '').trim();
            const username = (inputAkunUser ? inputAkunUser.value : '').trim();
            const role     = inputAkunRole ? inputAkunRole.value : 'kasir';
            const password = inputAkunPass ? inputAkunPass.value : '';
            const btnSave  = document.getElementById('btnSimpanModalAkun');

            if (nama.length < 2 || username.length < 3) {
                showToast('error', 'Nama (min 2 karakter) dan username (min 3 karakter) wajib diisi.');
                return;
            }
            if (id <= 0 && password.length < 8) {
                showToast('error', 'Password akun baru minimal 8 karakter.');
                return;
            }
            if (id > 0 && password !== '' && password.length < 8) {
                showToast('error', 'Password baru minimal 8 karakter.');
                return;
            }

            if (btnSave) btnSave.disabled = true;
            try {
                const isEdit = id > 0;
                const url    = isEdit
                    ? penggunaApi + '?action=update&id=' + encodeURIComponent(id)
                    : penggunaApi;
                const payload = { nama, username, role };
                if (password !== '') payload.password = password;

                const res = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': csrfToken,
                    },
                    body: JSON.stringify(payload),
                });
                const json = await parseJsonSafe(res);
                if (!res.ok || !json || !json.success) {
                    showToast('error', (json && json.message) || 'Gagal menyimpan akun.');
                    return;
                }

                if (isEdit && id === currentUserId) {
                    const topbarName   = document.getElementById('topbarOwnerName');
                    const topbarAvatar = document.getElementById('topbarAvatarInitial');
                    const profilNamaIn = document.getElementById('profilNama');
                    const profilUserIn = document.getElementById('profilUsername');
                    const initial      = nama.charAt(0).toUpperCase() || 'O';
                    if (topbarName) topbarName.textContent = nama;
                    if (topbarAvatar) topbarAvatar.textContent = initial;
                    if (avatarInitial) avatarInitial.textContent = initial;
                    if (profilNamaIn) profilNamaIn.value = nama;
                    if (profilUserIn) profilUserIn.value = username;
                }

                closeAkunModal();
                await muatDaftarAkun();
                showToast('success', json.message || 'Data akun berhasil disimpan.');
            } catch (_) {
                showToast('error', 'Gagal menghubungi server.');
            } finally {
                if (btnSave) btnSave.disabled = false;
            }
        });
    }

    /* ---------- Modal Hapus Akun ---------- */
    const modalHapus = document.getElementById('modalHapusAkun');
    const descHapus  = document.getElementById('modalHapusDesc');

    function openHapusModal(akun) {
        if (!modalHapus || !akun) return;
        deleteTargetId = Number(akun.id || 0);
        if (descHapus) {
            descHapus.textContent = 'Akun "' + (akun.nama || '') + '" (@' + (akun.username || '') + ') akan dihapus permanen.';
        }
        modalHapus.hidden = false;
        modalHapus.setAttribute('aria-hidden', 'false');
    }

    function closeHapusModal() {
        if (!modalHapus) return;
        deleteTargetId = 0;
        modalHapus.hidden = true;
        modalHapus.setAttribute('aria-hidden', 'true');
    }

    const btnCloseHapus = document.getElementById('btnCloseModalHapus');
    if (btnCloseHapus) btnCloseHapus.addEventListener('click', closeHapusModal);
    const btnBatalHapus = document.getElementById('btnBatalHapusAkun');
    if (btnBatalHapus) btnBatalHapus.addEventListener('click', closeHapusModal);
    if (modalHapus) {
        modalHapus.addEventListener('click', (e) => {
            if (e.target === modalHapus) closeHapusModal();
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (modalAkun && !modalAkun.hidden) {
            closeAkunModal();
            return;
        }
        if (modalHapus && !modalHapus.hidden) {
            closeHapusModal();
            return;
        }
        if (sidebar && sidebar.classList.contains('open')) {
            closeSidebar();
        }
    });

    const btnKonfirmasiHapus = document.getElementById('btnKonfirmasiHapusAkun');
    if (btnKonfirmasiHapus) {
        btnKonfirmasiHapus.addEventListener('click', async () => {
            if (deleteTargetId <= 0) return;
            btnKonfirmasiHapus.disabled = true;
            try {
                const res = await fetch(penggunaApi + '?action=delete&id=' + encodeURIComponent(deleteTargetId), {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': csrfToken,
                    },
                });
                const json = await parseJsonSafe(res);
                if (!res.ok || !json || !json.success) {
                    showToast('error', (json && json.message) || 'Gagal menghapus akun.');
                    return;
                }
                closeHapusModal();
                await muatDaftarAkun();
                showToast('success', json.message || 'Akun berhasil dihapus.');
            } catch (_) {
                showToast('error', 'Gagal menghubungi server.');
            } finally {
                btnKonfirmasiHapus.disabled = false;
            }
        });
    }

    if (tableBody) {
        tableBody.addEventListener('click', (e) => {
            const editBtn = e.target.closest('.btn-edit-akun');
            if (editBtn) {
                const id = Number(editBtn.dataset.id || 0);
                const ak = accountsState.find((item) => Number(item.id) === id);
                if (ak) openAkunModal(ak);
                return;
            }
            const delBtn = e.target.closest('.btn-delete-akun');
            if (delBtn && !delBtn.disabled) {
                const id = Number(delBtn.dataset.id || 0);
                const ak = accountsState.find((item) => Number(item.id) === id);
                if (ak) openHapusModal(ak);
            }
        });
    }
})();
