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

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                dropdownWrapper.classList.remove('active');
                dropdownBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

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
