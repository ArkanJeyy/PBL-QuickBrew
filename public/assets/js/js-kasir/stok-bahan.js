const STATUS = { tersedia: 'Tersedia', menipis: 'Menipis', habis: 'Habis' };
const JENIS_MUTASI = {
    masuk: 'Stok Masuk', keluar_penjualan: 'Penjualan', opname: 'Stok Opname',
    koreksi: 'Koreksi', rusak: 'Rusak'
};
const MAKS_STOK = 9999999999.99;

export function siapkanStokBahan(halaman, buatBaris, beriTanda) {
    const cari = (selector) => halaman.querySelector(selector);
    const daftarBahan = cari('[data-stok-bahan]');
    const daftarMutasi = cari('[data-stok-mutasi]');
    const pesanBahan = cari('[data-stok-bahan-pesan]');
    const pesanMutasi = cari('[data-stok-mutasi-pesan]');
    const tambahBahan = cari('[data-stok-open="stok-tambah"]');
    const tombolMuat = halaman.querySelectorAll('[data-stok-muat-ulang]');
    const dialogDetail = cari('#stok-detail-bahan');
    const dialogTambah = cari('#stok-tambah');
    const formTambah = cari('[data-stok-tambah-form]');
    const dialogRestok = cari('#stok-restok');
    const formRestok = cari('[data-stok-restok-form]');
    const submitRestok = formRestok.querySelector('[type="submit"]');
    const angka = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
    const selisih = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2, signDisplay: 'exceptZero' });
    const waktu = new Intl.DateTimeFormat('id-ID', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Jakarta' });
    const formatStok = (nilai, satuan) => angka.format(nilai) + ' ' + satuan;
    let bahan = new Map();
    let csrfToken = '';
    let sedangMuat;
    let sedangSimpan = false;
    let idRestok;
    let idDetail;

    async function mintaApi(action, id, body) {
        const url = new URL(halaman.dataset.stokApiBahan, window.location.href);
        url.searchParams.set('action', action);
        if (id !== undefined) url.searchParams.set('id', id);
        const options = { credentials: 'same-origin' };
        if (body !== undefined) {
            options.method = 'POST';
            options.headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken };
            options.body = JSON.stringify(body);
        }
        const response = await fetch(url, options).catch(() => {
            throw new Error('Koneksi ke server terputus. Muat ulang data untuk memeriksa status terakhir.');
        });
        const hasil = await response.json().catch(() => null);
        if (!response.ok || !hasil?.success) {
            throw new Error(hasil?.message || 'Server tidak dapat memproses permintaan.');
        }
        return hasil;
    }

    function isiStatus(badge, status) {
        badge.dataset.status = status;
        badge.textContent = STATUS[status] ?? '—';
    }

    function tombolAksi(label, bahanBaku, atribut) {
        const tombol = document.createElement('button');
        tombol.type = 'button';
        tombol.className = 'stok-button';
        tombol.textContent = label;
        tombol.dataset[atribut] = bahanBaku.id;
        tombol.setAttribute('aria-label', label + ' ' + bahanBaku.nama_bahan);
        tombol.setAttribute('aria-haspopup', 'dialog');
        return tombol;
    }

    function renderBahan(ringkasan) {
        daftarBahan.replaceChildren();
        bahan.forEach((item) => {
            const baris = buatBaris([item.nama_bahan, item.satuan, angka.format(item.stok), angka.format(item.stok_minimum), '', '']);
            const badge = document.createElement('span');
            badge.className = 'stok-badge';
            isiStatus(badge, item.status);
            baris.cells[4].append(badge);

            const aksi = document.createElement('div');
            aksi.className = 'stok-aksi-bahan';
            aksi.append(tombolAksi('Lihat Detail', item, 'stokDetailBahan'), tombolAksi('Restok', item, 'stokRestok'));
            baris.cells[5].append(aksi);
            daftarBahan.append(baris);
        });
        halaman.querySelectorAll('[data-stok-count]').forEach((sel) => {
            sel.textContent = angka.format(ringkasan[sel.dataset.stokCount] ?? 0);
        });
        cari('[data-stok-bahan-ringkasan]').hidden = false;
        cari('[data-stok-bahan-tabel]').hidden = bahan.size === 0;
        pesanBahan.textContent = bahan.size === 0 ? 'Belum ada bahan baku.' : '';
    }

    function renderMutasi(mutasi) {
        daftarMutasi.replaceChildren();
        mutasi.forEach((item) => {
            const tanggal = new Date(item.waktu.slice(0, 19).replace(' ', 'T') + '+07:00');
            const baris = buatBaris([
                waktu.format(tanggal), item.nama_bahan, JENIS_MUTASI[item.jenis] ?? item.jenis,
                selisih.format(item.perubahan) + ' ' + item.satuan,
                formatStok(item.stok_sebelum, item.satuan), formatStok(item.stok_sesudah, item.satuan),
                item.nama_pengguna || '—', item.catatan || '—'
            ]);
            beriTanda(baris.cells[3], item.perubahan);
            daftarMutasi.append(baris);
        });
        cari('[data-stok-mutasi-tabel]').hidden = mutasi.length === 0;
        pesanMutasi.textContent = mutasi.length === 0 ? 'Belum ada mutasi stok.' : '';
    }

    function muatDashboard() {
        if (sedangMuat) return sedangMuat;
        pesanBahan.textContent = 'Memuat bahan baku…';
        pesanMutasi.textContent = 'Memuat riwayat mutasi…';
        tombolMuat.forEach((tombol) => { tombol.disabled = true; });
        sedangMuat = mintaApi('dashboard').then(({ data }) => {
            if (!Array.isArray(data?.bahan_baku) || !Array.isArray(data.mutasi) || !data.ringkasan || !data.csrf_token) {
                throw new Error('Data stok dari server tidak lengkap.');
            }
            bahan = new Map(data.bahan_baku.map((item) => [item.id, item]));
            csrfToken = data.csrf_token;
            tambahBahan.disabled = false;
            renderBahan(data.ringkasan);
            renderMutasi(data.mutasi);
            return true;
        }).catch((error) => {
            pesanBahan.textContent = 'Gagal memuat bahan baku. ' + error.message;
            pesanMutasi.textContent = 'Gagal memuat riwayat mutasi. ' + error.message;
            return false;
        }).finally(() => {
            sedangMuat = null;
            tombolMuat.forEach((tombol) => { tombol.disabled = false; });
        });
        return sedangMuat;
    }

    function tampilkanDetail(item) {
        const satuan = item.satuan === 'gram' ? 'g' : item.satuan;
        isiStatus(cari('[data-stok-detail-bahan-status]'), item.status);
        cari('[data-stok-detail-bahan-ikon]').hidden = item.nama_bahan !== 'Biji Kopi Espresso';
        cari('[data-stok-detail-bahan-nama]').textContent = item.nama_bahan;
        cari('[data-stok-detail-bahan-satuan]').textContent = 'Bahan baku · ' + item.satuan;
        cari('[data-stok-detail-bahan-stok]').textContent = formatStok(item.stok, satuan);
        cari('[data-stok-detail-bahan-minimum]').textContent = formatStok(item.stok_minimum, satuan);

        const batas = item.batas_restok_harian;
        cari('[data-stok-kuota-kosong]').hidden = batas > 0;
        cari('[data-stok-kuota-isi]').hidden = !(batas > 0);
        if (batas > 0) {
            const progres = cari('[data-stok-kuota-progres]');
            progres.max = batas;
            progres.value = Math.min(batas, item.restok_hari_ini);
            cari('[data-stok-kuota-pemakaian]').textContent = angka.format(item.restok_hari_ini) + ' / ' + formatStok(batas, satuan);
            cari('[data-stok-kuota-sisa]').textContent = 'Sisa ' + formatStok(item.sisa_restok_harian, satuan);
        }
        idDetail = item.id;
        dialogDetail.showModal();
    }

    function isiRestok(item) {
        cari('[data-stok-restok-bahan]').textContent = item.nama_bahan + ' · Stok saat ini ' + formatStok(item.stok, item.satuan);
        const sisa = item.sisa_restok_harian;
        cari('[data-stok-restok-kuota]').textContent = 'Sisa kuota hari ini: ' + formatStok(sisa, item.satuan);
        const ruangStok = Math.round((MAKS_STOK - item.stok) * 100) / 100;
        const maksimum = Math.max(0, Math.min(sisa, ruangStok));
        formRestok.elements.jumlah.max = maksimum;
        submitRestok.disabled = maksimum === 0;
    }

    function pesanForm(form, teks) {
        const pesan = form.querySelector('[data-stok-form-error]');
        pesan.textContent = teks;
        pesan.hidden = teks === '';
    }

    async function simpanBahan(form, dialog, action, body, id) {
        if (sedangSimpan || !csrfToken) return;
        sedangSimpan = true;
        const tombol = form.querySelectorAll('button');
        tombol.forEach((item) => { item.disabled = true; });
        form.setAttribute('aria-busy', 'true');
        pesanForm(form, '');
        try {
            if (sedangMuat) await sedangMuat;
            const hasil = await mintaApi(action, id, body);
            dialog.close();
            const dataTerbaru = await muatDashboard();
            pesanBahan.textContent = hasil.message + (dataTerbaru ? '' : ' Muat ulang untuk melihat daftar terbaru.');
            if (id !== undefined) cari('[data-stok-restok="' + id + '"]')?.focus();
        } catch (error) {
            pesanForm(form, error.message);
            if (id !== undefined) await muatDashboard();
        } finally {
            sedangSimpan = false;
            form.removeAttribute('aria-busy');
            tombol.forEach((item) => { item.disabled = false; });
            if (dialog === dialogRestok && dialog.open && bahan.has(id)) isiRestok(bahan.get(id));
        }
    }

    daftarBahan.addEventListener('click', (event) => {
        const detail = event.target.closest('[data-stok-detail-bahan]');
        if (detail) {
            tampilkanDetail(bahan.get(Number(detail.dataset.stokDetailBahan)));
            return;
        }
        const restok = event.target.closest('[data-stok-restok]');
        if (!restok) return;
        idRestok = Number(restok.dataset.stokRestok);
        formRestok.reset();
        isiRestok(bahan.get(idRestok));
        dialogRestok.showModal();
    });
    dialogDetail.addEventListener('close', () => cari('[data-stok-detail-bahan="' + idDetail + '"]')?.focus());

    [dialogTambah, dialogRestok].forEach((dialog) => {
        dialog.addEventListener('cancel', (event) => {
            if (sedangSimpan) event.preventDefault();
        });
        dialog.addEventListener('close', () => {
            const form = dialog.querySelector('form');
            form.reset();
            pesanForm(form, '');
            if (dialog === dialogRestok) cari('[data-stok-restok="' + idRestok + '"]')?.focus();
        });
    });
    formTambah.addEventListener('submit', (event) => {
        event.preventDefault();
        const { nama, satuan, stok, minimum } = formTambah.elements;
        simpanBahan(formTambah, dialogTambah, 'create', {
            nama_bahan: nama.value.trim(), satuan: satuan.value,
            stok: stok.valueAsNumber, stok_minimum: minimum.valueAsNumber
        });
    });
    formRestok.addEventListener('submit', (event) => {
        event.preventDefault();
        const { jumlah, catatan } = formRestok.elements;
        simpanBahan(formRestok, dialogRestok, 'restok', {
            jumlah_tambah: jumlah.valueAsNumber, catatan: catatan.value.trim()
        }, idRestok);
    });
    tombolMuat.forEach((tombol) => tombol.addEventListener('click', muatDashboard));
    return muatDashboard;
}
