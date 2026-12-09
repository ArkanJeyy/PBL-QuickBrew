// profil.js — QuickBrew Kasir
// Menangani: Dropdown Kasir, Modal Ubah Password, dan Interaksi Profil

document.addEventListener('DOMContentLoaded', function () {
    /* ===================== SIDEBAR DRAWER MOBILE ===================== */
    const sidebarToggle = document.getElementById('btnKasirSidebarToggle');
    const kasirSidebar  = document.querySelector('.kasir-sidebar:not(.owner-sidebar)');
    if (sidebarToggle && kasirSidebar) {
        let backdrop = document.querySelector('.kasir-sidebar-backdrop');
        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.className = 'kasir-sidebar-backdrop';
            document.body.appendChild(backdrop);
        }
        const closeSidebar = function () {
            kasirSidebar.classList.remove('open');
            backdrop.classList.remove('active');
            sidebarToggle.setAttribute('aria-expanded', 'false');
        };
        const brandHeader = kasirSidebar.querySelector('.sidebar-brand');
        if (brandHeader && !brandHeader.querySelector('.kasir-sidebar-close-btn')) {
            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'kasir-sidebar-close-btn';
            closeBtn.setAttribute('aria-label', 'Tutup menu navigasi');
            closeBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>';
            closeBtn.addEventListener('click', closeSidebar);
            brandHeader.insertBefore(closeBtn, brandHeader.firstChild);
        }
        sidebarToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            const opened = kasirSidebar.classList.toggle('open');
            backdrop.classList.toggle('active', opened);
            sidebarToggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
        });
        backdrop.addEventListener('click', closeSidebar);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeSidebar();
        });
    }

    /* ===================== DROPDOWN PROFIL KASIR ===================== */
    const dropdownWrapper = document.getElementById('profileDropdownWrapper');
    const dropdownBtn     = document.getElementById('profileDropdownBtn');

    if (dropdownBtn && dropdownWrapper) {
        dropdownBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            const isActive = dropdownWrapper.classList.toggle('active');
            dropdownBtn.setAttribute('aria-expanded', isActive ? 'true' : 'false');
        });

        document.addEventListener('click', function (e) {
            if (!dropdownWrapper.contains(e.target)) {
                dropdownWrapper.classList.remove('active');
                dropdownBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    /* ===================== MODAL UBAH PASSWORD ===================== */
    const modalOverlay = document.getElementById('passwordModalOverlay');
    const btnOpenModal = document.getElementById('btnOpenPasswordModal');
    const btnCancel    = document.getElementById('btnCancelPasswordModal');
    const btnSave      = document.getElementById('btnSavePassword');
    const formPassword = document.getElementById('formChangePassword');

    function openPasswordModal() {
        if (modalOverlay) {
            modalOverlay.classList.add('active');
            const currentPassInput = document.getElementById('currentPassword');
            if (currentPassInput) currentPassInput.focus();
        }
    }

    function closePasswordModal() {
        if (modalOverlay) {
            modalOverlay.classList.remove('active');
            if (formPassword) formPassword.reset();
        }
    }

    if (btnOpenModal) btnOpenModal.addEventListener('click', openPasswordModal);
    if (btnCancel)    btnCancel.addEventListener('click', closePasswordModal);

    if (btnSave) {
        btnSave.addEventListener('click', function () {
            const currentPassword = document.getElementById('currentPassword');
            const newPassword     = document.getElementById('newPassword');
            const confirmPassword = document.getElementById('confirmPassword');

            if (!currentPassword.value || !newPassword.value || !confirmPassword.value) {
                alert('Silakan lengkapi semua kolom password.');
                return;
            }

            if (newPassword.value.length < 8) {
                alert('Password baru minimal 8 karakter.');
                return;
            }

            if (newPassword.value !== confirmPassword.value) {
                alert('Konfirmasi password baru tidak cocok.');
                return;
            }

            alert('Password berhasil diperbarui (Simulasi tampilan).');
            closePasswordModal();
        });
    }

    // Tutup modal jika klik di luar area box
    if (modalOverlay) {
        modalOverlay.addEventListener('click', function (e) {
            if (e.target === modalOverlay) closePasswordModal();
        });
    }

    // Tutup modal dengan tombol Escape
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modalOverlay && modalOverlay.classList.contains('active')) {
            closePasswordModal();
        }
    });

    /* ===================== SIMPAN PERUBAHAN PROFIL ===================== */
    const btnSaveProfile = document.querySelector('.btn-save-profile');
    if (btnSaveProfile) {
        btnSaveProfile.addEventListener('click', function () {
            const nama = document.getElementById('inputNama')?.value.trim();
            if (!nama) {
                alert('Nama lengkap tidak boleh kosong.');
                return;
            }
            alert('Perubahan profil berhasil disimpan (Simulasi tampilan).');
        });
    }

    /* ===================== UBAH FOTO PROFIL ===================== */
    const btnChangePhoto = document.querySelector('.btn-change-photo');
    if (btnChangePhoto) {
        btnChangePhoto.addEventListener('click', function () {
            alert('Fitur unggah foto profil (Simulasi tampilan).');
        });
    }
});
