/**
 * Navigasi panel Stok Kasir.
 */
import { siapkanEditorResep } from './stok-resep.js';
import { siapkanStokBahan } from './stok-bahan.js';
import { siapkanStokOpname } from './stok-opname.js';

document.addEventListener('DOMContentLoaded', () => {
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
        const closeSidebar = () => {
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
        sidebarToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const opened = kasirSidebar.classList.toggle('open');
            backdrop.classList.toggle('active', opened);
            sidebarToggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
        });
        backdrop.addEventListener('click', closeSidebar);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeSidebar();
        });
    }

    const sidebarOwner = document.getElementById('owner-sidebar');
    const tombolSidebarOwner = document.getElementById('btnOwnerSidebarToggle');
    if (sidebarOwner && tombolSidebarOwner) {
        const aturSidebarOwner = (terbuka) => {
            sidebarOwner.classList.toggle('open', terbuka);
            tombolSidebarOwner.setAttribute('aria-expanded', String(terbuka));
            tombolSidebarOwner.setAttribute('aria-label', terbuka ? 'Tutup menu navigasi' : 'Buka menu navigasi');
        };

        tombolSidebarOwner.addEventListener('click', () => {
            aturSidebarOwner(!sidebarOwner.classList.contains('open'));
        });
        document.addEventListener('click', (event) => {
            if (!sidebarOwner.classList.contains('open') || tombolSidebarOwner.contains(event.target)) return;
            if (!sidebarOwner.contains(event.target)) {
                aturSidebarOwner(false);
            } else if (event.target.closest('[data-stok-link], [data-owner-soon]')) {
                aturSidebarOwner(false);
                tombolSidebarOwner.focus({ preventScroll: true });
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && sidebarOwner.classList.contains('open')) {
                aturSidebarOwner(false);
                tombolSidebarOwner.focus();
            }
        });
    }

    const toastOwner = document.getElementById('apiToastContainer');
    if (toastOwner && window.QuickBrewKasir) {
        document.querySelectorAll('.owner-sidebar [data-owner-soon]').forEach((link) => {
            link.addEventListener('click', (event) => {
                event.preventDefault();
                const label = link.getAttribute('data-owner-soon');
                window.QuickBrewKasir.showToast(
                    toastOwner,
                    'info',
                    'Halaman ' + label + ' Owner akan dibangun pada tahap berikutnya.'
                );
            });
        });
    }

    /* ===================== DROPDOWN PROFIL KASIR & PINTASAN TANGGAL ===================== */
    const dropdownWrapper = document.getElementById('profileDropdownWrapper');
    const dropdownBtn     = document.getElementById('profileDropdownBtn');
    const dateWrapper     = document.getElementById('dateDropdownWrapper');
    const dateFilterBtn   = document.getElementById('dateFilterBtn');

    if (dropdownBtn && dropdownWrapper) {
        dropdownBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (dateWrapper) {
                dateWrapper.classList.remove('active');
                if (dateFilterBtn) dateFilterBtn.setAttribute('aria-expanded', 'false');
            }
            const isActive = dropdownWrapper.classList.toggle('active');
            dropdownBtn.setAttribute('aria-expanded', isActive ? 'true' : 'false');
        });

        document.addEventListener('click', (e) => {
            if (!dropdownWrapper.contains(e.target)) {
                dropdownWrapper.classList.remove('active');
                dropdownBtn.setAttribute('aria-expanded', 'false');
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' || e.key === 'Esc') {
                dropdownWrapper.classList.remove('active');
                dropdownBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    if (dateFilterBtn && dateWrapper) {
        dateFilterBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (dropdownWrapper) {
                dropdownWrapper.classList.remove('active');
                if (dropdownBtn) dropdownBtn.setAttribute('aria-expanded', 'false');
            }
            const isDateActive = dateWrapper.classList.toggle('active');
            dateFilterBtn.setAttribute('aria-expanded', isDateActive ? 'true' : 'false');
        });

        document.addEventListener('click', (e) => {
            if (!dateWrapper.contains(e.target)) {
                dateWrapper.classList.remove('active');
                dateFilterBtn.setAttribute('aria-expanded', 'false');
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' || e.key === 'Esc') {
                dateWrapper.classList.remove('active');
                dateFilterBtn.setAttribute('aria-expanded', 'false');
            }
        });

        const bulanIndo = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        let lastIso = '';
        const pad2 = (n) => String(n).padStart(2, '0');
        const toIso = (d) => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
        const toIndo = (d) => `${pad2(d.getDate())} ${bulanIndo[d.getMonth()]} ${d.getFullYear()}`;

        const tickRealtimeDate = () => {
            const now  = new Date();
            const yest = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
            const tIso = toIso(now);
            const yIso = toIso(yest);
            const hm   = `${pad2(now.getHours())}:${pad2(now.getMinutes())}`;

            if (dateFilterBtn.getAttribute('data-live-date') === '1') {
                const sp = dateFilterBtn.querySelector('span');
                if (sp) sp.textContent = `Hari Ini, ${toIndo(now)} • ${hm}`;
            }
            if (tIso !== lastIso) {
                const presets = dateWrapper.querySelectorAll('.date-preset-item');
                if (presets[0]?.querySelector('small')) presets[0].querySelector('small').textContent = toIndo(now);
                if (presets[1]) {
                    if (presets[1].querySelector('small')) presets[1].querySelector('small').textContent = toIndo(yest);
                    try {
                        const u = new URL(presets[1].href, window.location.origin);
                        u.searchParams.set('tanggal', yIso);
                        presets[1].href = u.pathname + u.search;
                    } catch (err) {}
                }
                const inp = document.getElementById('inputFilterTanggal');
                if (inp) {
                    const minD = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 13);
                    inp.min = toIso(minD);
                    inp.max = tIso;
                    if (lastIso !== '') inp.value = tIso;
                }
                lastIso = tIso;
            }
        };
        tickRealtimeDate();
        setInterval(tickRealtimeDate, 1000);
    }
});

document.addEventListener('DOMContentLoaded', () => {
    const halaman = document.querySelector('[data-stok-kasir]');
    if (!halaman) return;

    const cari = (selector) => halaman.querySelector(selector);
    const panel = halaman.querySelectorAll('[data-stok-panel]');
    const tautan = Array.from(document.querySelectorAll('[data-stok-link]'));
    const bukaEditorResep = siapkanEditorResep(cari('#resep-menu'));
    const muatDashboardBahan = siapkanStokBahan(halaman, buatBaris, beriTanda);
    const muatDashboardOpname = siapkanStokOpname(halaman, buatBaris, beriTanda);

    function gantiTampilan() {
        const dipilih = tautan.find((link) => link.hash === window.location.hash);
        const aktif = dipilih?.dataset.stokLink ?? 'stok-jadi';
        panel.forEach((bagian) => { bagian.hidden = bagian.dataset.stokPanel !== aktif; });
        tautan.forEach((link) => {
            if (link.dataset.stokLink === aktif) {
                link.setAttribute('aria-current', 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        });
        if (aktif === 'stok-opname') muatDashboardOpname();
        if (aktif === 'bahan-baku' || aktif === 'riwayat-mutasi') muatDashboardBahan();
        if (aktif === 'resep-menu') bukaEditorResep();
    }

    function buatBaris(isi) {
        const baris = document.createElement('tr');
        isi.forEach((nilai, indeks) => {
            const sel = document.createElement(indeks === 0 ? 'th' : 'td');
            if (indeks === 0) sel.scope = 'row';
            sel.textContent = nilai;
            baris.append(sel);
        });
        return baris;
    }

    function beriTanda(sel, selisih) {
        sel.dataset.perubahan = selisih < 0 ? 'minus' : selisih > 0 ? 'plus' : 'nol';
    }

    halaman.querySelectorAll('[data-stok-open]').forEach((tombol) => {
        tombol.addEventListener('click', () => {
            const dialog = cari('#' + tombol.dataset.stokOpen);
            dialog.returnValue = '';
            dialog.showModal();
        });
    });
    halaman.querySelectorAll('[data-stok-close]').forEach((tombol) => {
        tombol.addEventListener('click', () => tombol.closest('dialog').close());
    });

    window.addEventListener('hashchange', gantiTampilan);
    gantiTampilan();
});
