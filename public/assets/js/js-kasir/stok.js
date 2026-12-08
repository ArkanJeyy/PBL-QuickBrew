/**
 * Navigasi panel Stok Kasir.
 */
import { siapkanEditorResep } from './stok-resep.js';
import { siapkanStokBahan } from './stok-bahan.js';
import { siapkanStokOpname } from './stok-opname.js';

document.addEventListener('DOMContentLoaded', () => {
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
    const kunci = 'quickbrew.stok-demo.v1.' + halaman.dataset.stokKasir;
    const contoh = {
        bahan: [
            { nama: 'Biji Kopi Espresso', satuan: 'gram', stok: 3000, minimum: 200 },
            { nama: 'Susu UHT Full Cream', satuan: 'ml', stok: 1250, minimum: 1500 },
            { nama: 'Bubuk Matcha', satuan: 'gram', stok: 0, minimum: 100 },
            { nama: 'Loyang Brownies', satuan: 'loyang', stok: 2.5, minimum: 2 },
            { nama: 'Daun Teh Hitam', satuan: 'gram', stok: 1000, minimum: 100 },
            { nama: 'Sirup Hazelnut', satuan: 'ml', stok: 1500, minimum: 150 },
            { nama: 'Saus Karamel', satuan: 'ml', stok: 1800, minimum: 150 },
            { nama: 'Saus Cokelat', satuan: 'ml', stok: 2000, minimum: 200 },
            { nama: 'Sirup Strawberry', satuan: 'ml', stok: 2000, minimum: 150 },
            { nama: 'Sirup Peach', satuan: 'ml', stok: 1800, minimum: 150 },
            { nama: 'Sirup Lychee & Buah', satuan: 'ml', stok: 2000, minimum: 150 },
            { nama: 'Susu Kental Manis', satuan: 'ml', stok: 2000, minimum: 200 },
            { nama: 'Cup Gelas L + Lid', satuan: 'pcs', stok: 500, minimum: 50 },
            { nama: 'Topping Grass Jelly', satuan: 'gram', stok: 2500, minimum: 150 },
            { nama: 'Topping Boba', satuan: 'gram', stok: 2500, minimum: 150 },
            { nama: 'Kentang Beku', satuan: 'gram', stok: 8000, minimum: 600 },
            { nama: 'Pasta Kering', satuan: 'gram', stok: 6000, minimum: 500 },
            { nama: 'Daging Ayam Olahan', satuan: 'gram', stok: 5000, minimum: 500 },
            { nama: 'Daging Sapi Iris', satuan: 'gram', stok: 4000, minimum: 300 },
            { nama: 'Roti Tawar / Sandwich', satuan: 'pcs', stok: 120, minimum: 15 },
            { nama: 'Croissant Mentah', satuan: 'pcs', stok: 80, minimum: 10 },
            { nama: 'Adonan Waffle / Pancake', satuan: 'gram', stok: 7000, minimum: 800 },
            { nama: 'Saus Berry & Pisang', satuan: 'gram', stok: 3500, minimum: 250 },
            { nama: 'Loyang Tiramisu', satuan: 'loyang', stok: 10, minimum: 2 },
            { nama: 'Loyang Cheesecake', satuan: 'loyang', stok: 10, minimum: 2 },
            { nama: 'Loyang Red Velvet Cake', satuan: 'loyang', stok: 10, minimum: 2 },
            { nama: 'Loyang Choco Cake', satuan: 'loyang', stok: 10, minimum: 2 }
        ]
    };
    let data = contoh;
    try {
        data = JSON.parse(window.sessionStorage.getItem(kunci)) || contoh;
    } catch {
        // Resep contoh tetap bisa dibuka saat penyimpanan browser tidak tersedia.
    }

    function simpan() {
        try {
            window.sessionStorage.setItem(kunci, JSON.stringify(data));
        } catch {
            cari('[data-stok-demo]').textContent = 'Data contoh. Perubahan hanya berlaku selama halaman ini terbuka.';
        }
    }

    // Lengkapi daftar bahan untuk editor resep contoh.
    const namaTersimpan = new Set(data.bahan.map((bahan) => bahan.nama.toLowerCase()));
    const bahanBaru = contoh.bahan.filter((bahan) => !namaTersimpan.has(bahan.nama.toLowerCase()));
    if (bahanBaru.length > 0) {
        data.bahan.push(...bahanBaru);
        simpan();
    }

    const bukaEditorResep = siapkanEditorResep(cari('#resep-menu'), data.bahan, data.resep ??= {}, simpan);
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
        cari('[data-stok-demo]').hidden = aktif !== 'stok-opname' && aktif !== 'resep-menu';
        if (aktif === 'bahan-baku' || aktif === 'riwayat-mutasi') muatDashboardBahan();
        if (aktif === 'resep-menu') bukaEditorResep();
        if (aktif === 'stok-opname') {
            cari('[data-stok-demo]').hidden = true;
            muatDashboardOpname();
        }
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
