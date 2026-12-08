/**
 * Navigasi Stok Kasir dan simulasi bahan, mutasi, serta opname di browser.
 */
import { siapkanEditorResep } from './stok-resep.js';
import { siapkanStokBahan } from './stok-bahan.js';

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
    const daftarOpname = cari('[data-stok-opname-item]');
    const daftarRiwayatOpname = cari('[data-stok-riwayat-opname]');
    const dialogDetailOpname = cari('#stok-detail-opname');
    const pesanOpname = cari('[data-stok-opname-pesan]');
    const tombolMulai = cari('[data-stok-mulai]');
    const tombolSelesai = cari('[data-stok-open="stok-konfirmasi"]');
    const catatanOpname = cari('[data-stok-catatan]');
    const filterOpname = cari('[data-stok-opname-filter]');
    const tabelOpname = cari('[data-stok-opname-tabel]');
    const pesanFilterOpname = cari('[data-stok-opname-kosong]');
    const kunci = 'quickbrew.stok-demo.v1.' + halaman.dataset.stokKasir;
    const angka = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
    const angkaBersign = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2, signDisplay: 'exceptZero' });
    const hari = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeZone: 'Asia/Jakarta' });
    const waktu = new Intl.DateTimeFormat('id-ID', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Jakarta' });
    const bulatkan = (nilai) => Math.round(nilai * 100) / 100;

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
        ],
        opname: null,
        riwayatOpname: []
    };
    let data = contoh;
    try {
        data = JSON.parse(window.sessionStorage.getItem(kunci)) || contoh;
    } catch {
        // Simulasi tetap bisa dijalankan saat penyimpanan browser tidak tersedia.
    }

    function simpan() {
        try {
            window.sessionStorage.setItem(kunci, JSON.stringify(data));
        } catch {
            cari('[data-stok-demo]').textContent = 'Data contoh. Perubahan hanya berlaku selama halaman ini terbuka.';
        }
    }

    // Lengkapi data contoh lama tanpa menggeser indeks bahan di draft yang tersimpan.
    const namaTersimpan = new Set(data.bahan.map((bahan) => bahan.nama.toLowerCase()));
    const bahanBaru = contoh.bahan.filter((bahan) => !namaTersimpan.has(bahan.nama.toLowerCase()));
    if (bahanBaru.length > 0) {
        const indeksAwal = data.bahan.length;
        data.bahan.push(...bahanBaru);
        if (data.opname?.status === 'Draft') {
            data.opname.items.push(...bahanBaru.map((bahan, offset) => ({
                indeks: indeksAwal + offset, sistem: bahan.stok, fisik: null
            })));
        }
        simpan();
    }

    function arsipOpname(opname, selesaiPada = null) {
        return {
            waktu: opname.waktu,
            selesaiPada,
            catatan: opname.catatan,
            items: opname.items.map((item) => {
                const bahan = data.bahan[item.indeks];
                return {nama: bahan.nama, satuan: bahan.satuan, sistem: item.sistem, fisik: item.fisik};
            })
        };
    }

    if (!Array.isArray(data.riwayatOpname)) {
        data.riwayatOpname = data.opname?.status === 'Selesai' ? [arsipOpname(data.opname)] : [];
        simpan();
    }

    const bukaEditorResep = siapkanEditorResep(cari('#resep-menu'), data.bahan, data.resep ??= {}, simpan);
    const muatDashboardBahan = siapkanStokBahan(halaman, buatBaris, beriTanda);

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

    function renderRiwayatOpname() {
        const kosong = data.riwayatOpname.length === 0;
        cari('[data-stok-riwayat-kosong]').hidden = !kosong;
        cari('[data-stok-riwayat-tabel]').hidden = kosong;
        daftarRiwayatOpname.replaceChildren();
        data.riwayatOpname.forEach((sesi, indeks) => {
            const mulai = waktu.format(new Date(sesi.waktu));
            const selesai = sesi.selesaiPada ? waktu.format(new Date(sesi.selesaiPada)) : '—';
            const beda = sesi.items.filter((item) => item.sistem !== item.fisik).length;
            const baris = buatBaris([mulai, selesai, sesi.items.length, beda, '']);
            const tombol = document.createElement('button');
            tombol.type = 'button';
            tombol.className = 'stok-button';
            tombol.dataset.stokDetailSesi = indeks;
            tombol.textContent = 'Lihat Detail';
            tombol.setAttribute('aria-label', 'Lihat detail opname ' + mulai + ' WIB');
            baris.cells[4].append(tombol);
            daftarRiwayatOpname.append(baris);
        });
    }

    daftarRiwayatOpname.addEventListener('click', (event) => {
        const tombol = event.target.closest('[data-stok-detail-sesi]');
        if (!tombol) return;
        const sesi = data.riwayatOpname[Number(tombol.dataset.stokDetailSesi)];
        cari('[data-stok-detail-waktu]').textContent = 'Mulai ' + waktu.format(new Date(sesi.waktu)) + ' WIB';
        cari('[data-stok-detail-catatan]').textContent = sesi.catatan || 'Tidak ada catatan sesi.';
        const daftarDetail = cari('[data-stok-detail-opname]');
        daftarDetail.replaceChildren();
        sesi.items.forEach((item) => {
            const selisih = bulatkan(item.fisik - item.sistem);
            const baris = buatBaris([item.nama, item.satuan, angka.format(item.sistem), angka.format(item.fisik), angkaBersign.format(selisih)]);
            beriTanda(baris.cells[4], selisih);
            daftarDetail.append(baris);
        });
        dialogDetailOpname.showModal();
    });

    const dialogKonfirmasi = cari('#stok-konfirmasi');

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

    function nilaiFisik(input) {
        return input.value !== '' && input.validity.valid ? input.valueAsNumber : null;
    }

    function perbaruiSelisih(inputAktif = null) {
        let jumlah = 0;
        let jumlahTampil = 0;
        daftarOpname.querySelectorAll('input').forEach((input, indeks) => {
            const fisik = nilaiFisik(input);
            const sistem = data.opname.items[indeks].sistem;
            const selisih = fisik === null ? null : bulatkan(fisik - sistem);
            const baris = input.closest('tr');
            const sel = baris.cells[4];
            sel.textContent = selisih === null ? '—' : angkaBersign.format(selisih);
            beriTanda(sel, selisih);
            // Biarkan baris aktif terlihat sampai kasir selesai mengetik.
            baris.hidden = filterOpname.checked && fisik !== null && input !== inputAktif;
            if (!baris.hidden) jumlahTampil++;
            if (fisik !== null) jumlah++;
        });
        const filterKosong = filterOpname.checked && jumlahTampil === 0;
        tabelOpname.hidden = filterKosong;
        pesanFilterOpname.hidden = !filterKosong;
        tombolSelesai.disabled = jumlah !== data.opname.items.length;
        cari('[data-stok-opname-jumlah]').textContent = jumlah + ' dari ' + data.opname.items.length + ' bahan sudah dihitung.';
    }

    function renderOpname() {
        const opname = data.opname;
        if (!opname) return;
        const selesai = opname.status === 'Selesai';
        cari('[data-stok-editor]').hidden = false;
        tombolMulai.hidden = !selesai;
        cari('[data-stok-opname-aksi]').hidden = selesai;
        cari('[data-stok-opname-filter-wrap]').hidden = selesai;
        if (selesai) filterOpname.checked = false;
        cari('[data-stok-opname-judul]').textContent = 'Opname ' + hari.format(new Date(opname.waktu));
        cari('[data-stok-opname-status]').textContent = opname.status;
        catatanOpname.value = opname.catatan;
        catatanOpname.readOnly = selesai;
        daftarOpname.replaceChildren();
        opname.items.forEach((item) => {
            const bahan = data.bahan[item.indeks];
            const baris = buatBaris([bahan.nama, bahan.satuan, angka.format(item.sistem), '', '—']);
            const input = document.createElement('input');
            input.type = 'number';
            input.inputMode = 'decimal';
            input.min = '0';
            input.max = '9999999999.99';
            input.step = '0.01';
            input.value = item.fisik ?? '';
            input.readOnly = selesai;
            input.setAttribute('aria-label', 'Stok fisik ' + bahan.nama);
            baris.cells[3].append(input);
            daftarOpname.append(baris);
        });
        perbaruiSelisih();
    }

    function bacaOpname() {
        const inputs = Array.from(daftarOpname.querySelectorAll('input'));
        const tidakValid = inputs.find((input) => !input.validity.valid);
        if (tidakValid) {
            tidakValid.reportValidity();
            return false;
        }
        data.opname.catatan = catatanOpname.value.trim();
        data.opname.items.forEach((item, indeks) => { item.fisik = nilaiFisik(inputs[indeks]); });
        return true;
    }

    tombolMulai.addEventListener('click', () => {
        data.opname = {
            waktu: new Date().toISOString(), status: 'Draft', catatan: '',
            items: data.bahan.map((bahan, indeks) => ({ indeks, sistem: bahan.stok, fisik: null }))
        };
        renderOpname();
        simpan();
        pesanOpname.textContent = 'Draft dibuka. Isi hasil hitung fisik tiap bahan.';
        catatanOpname.focus();
    });
    daftarOpname.addEventListener('input', (event) => perbaruiSelisih(event.target));
    daftarOpname.addEventListener('focusout', (event) => {
        if (filterOpname.checked) perbaruiSelisih(event.relatedTarget);
    });
    filterOpname.addEventListener('change', () => perbaruiSelisih());
    cari('[data-stok-simpan]').addEventListener('click', () => {
        if (!bacaOpname()) return;
        simpan();
        pesanOpname.textContent = 'Draft disimpan di tab ini.';
    });
    dialogKonfirmasi.addEventListener('close', () => {
        if (dialogKonfirmasi.returnValue !== 'selesai' || data.opname?.status !== 'Draft' || !bacaOpname()) return;
        if (data.opname.items.some((item) => item.fisik === null)) return;
        data.opname.items.forEach((item) => {
            data.bahan[item.indeks].stok = item.fisik;
        });
        data.opname.status = 'Selesai';
        data.riwayatOpname.unshift(arsipOpname(data.opname, new Date().toISOString()));
        simpan();
        renderOpname();
        renderRiwayatOpname();
        pesanOpname.textContent = 'Opname selesai pada data contoh.';
        tombolMulai.focus();
    });

    window.addEventListener('hashchange', gantiTampilan);
    gantiTampilan();
    renderOpname();
    renderRiwayatOpname();
});
