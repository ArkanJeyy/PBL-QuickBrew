export function siapkanEditorResep(panel) {
    const cari = (selector) => panel.querySelector(selector);
    const pilihan = cari('[data-resep-pilih]');
    const form = cari('[data-resep-form]');
    const daftar = cari('[data-resep-baris]');
    const template = cari('[data-resep-template]');
    const tombolTambah = cari('[data-resep-tambah]');
    const tombolSimpan = form.querySelector('[type="submit"]');
    const tombolUlang = cari('[data-resep-muat-ulang]');
    const pesan = cari('[data-resep-pesan]');
    const status = cari('[data-resep-status]');
    const resep = new Map();
    const draft = new Map();
    const angka = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
    let bahan = new Map();
    let csrfToken = '';
    let sibuk = false;

    async function mintaResep(action, parameter = {}, items) {
        const url = new URL(panel.dataset.resepApi, window.location.href);
        url.search = new URLSearchParams({ action, ...parameter });
        const options = { credentials: 'same-origin', headers: { Accept: 'application/json' } };
        if (items !== undefined) {
            options.method = 'PUT';
            options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-Token'] = csrfToken;
            options.body = JSON.stringify({ items });
        }
        const response = await fetch(url, options).catch(() => {
            throw new Error('Koneksi ke server terputus. Muat ulang untuk memeriksa resep terakhir.');
        });
        const hasil = await response.json().catch(() => null);
        if (!response.ok || !hasil?.success) {
            throw new Error(hasil?.message || 'Server tidak dapat memproses permintaan resep.');
        }
        return hasil;
    }

    function beriPesan(teks, gagal = false) {
        pesan.textContent = teks;
        pesan.toggleAttribute('data-gagal', gagal);
    }

    function perbaruiKontrol() {
        pilihan.disabled = sibuk || resep.size === 0;
        tombolUlang.disabled = sibuk;
        form.querySelectorAll('input, select, button').forEach((kontrol) => { kontrol.disabled = sibuk; });
        tombolSimpan.disabled = sibuk || daftar.rows.length === 0;
        panel.setAttribute('aria-busy', String(sibuk));
    }

    function perbaruiSatuan(pilihBahan) {
        const bahanPilihan = bahan.get(pilihBahan.value);
        const baris = pilihBahan.closest('tr');
        baris.querySelector('[data-resep-satuan]').textContent = bahanPilihan?.satuan ?? '—';
        const stok = baris.querySelector('[data-resep-stok]');
        stok.hidden = !bahanPilihan;
        stok.textContent = bahanPilihan ? 'Stok: ' + angka.format(bahanPilihan.stok) : '';
    }

    function buatBaris({ bahan_baku_id = '', takaran = '' } = {}) {
        const baris = template.content.firstElementChild.cloneNode(true);
        const pilihBahan = baris.querySelector('[data-resep-bahan]');
        pilihBahan.add(new Option('Pilih bahan', ''));
        bahan.forEach((item) => {
            const label = item.nama_bahan + (item.aktif ? '' : ' (nonaktif)');
            pilihBahan.add(new Option(label, item.id));
        });
        pilihBahan.value = String(bahan_baku_id);
        baris.querySelector('[data-resep-takaran]').value = takaran;
        perbaruiSatuan(pilihBahan);
        return baris;
    }

    function tampilkanTabel() {
        const kosong = daftar.rows.length === 0;
        cari('[data-resep-kosong]').hidden = !kosong;
        cari('[data-resep-tabel]').hidden = kosong;
        perbaruiKontrol();
    }

    function periksaBahanGanda() {
        const terpilih = new Set();
        daftar.querySelectorAll('[data-resep-bahan]').forEach((pilihBahan) => {
            const id = pilihBahan.value;
            pilihBahan.setCustomValidity(terpilih.has(id) ? 'Bahan ini sudah ada di resep.' : '');
            if (id) terpilih.add(id);
        });
    }

    function bacaBaris() {
        return Array.from(daftar.rows, (baris) => ({
            bahan_baku_id: baris.querySelector('[data-resep-bahan]').value,
            takaran: baris.querySelector('[data-resep-takaran]').value
        }));
    }

    function simpanDraft() {
        draft.set(pilihan.value, bacaBaris());
        beriPesan('Perubahan resep belum disimpan.');
    }

    function tampilkanResep() {
        const entri = resep.get(pilihan.value);
        form.hidden = !entri;
        status.hidden = entri?.jenis !== 'addon';
        if (!entri) {
            beriPesan('Belum ada menu atau add-on.');
            return;
        }
        if (entri.jenis === 'addon') {
            status.textContent = entri.data.tersedia ? 'Add-on tersedia' : 'Add-on habis';
            status.dataset.status = entri.data.tersedia ? 'tersedia' : 'habis';
        }
        const isian = draft.get(pilihan.value) ?? entri.data.items;
        daftar.replaceChildren(...isian.map((item) => buatBaris(item)));
        periksaBahanGanda();
        tampilkanTabel();
        beriPesan(draft.has(pilihan.value) ? 'Perubahan resep belum disimpan.' : '');
    }

    function tampilkanPilihan(data) {
        const kunciAktif = pilihan.value;
        resep.clear();
        pilihan.replaceChildren();
        [
            { jenis: 'menu', label: 'Menu', items: data.resep_menu, parameter: 'menu_id', nama: 'nama_menu' },
            { jenis: 'addon', label: 'Add-on', items: data.resep_addon, parameter: 'addon_id', nama: 'label' }
        ].forEach((kelompok) => {
            if (kelompok.items.length === 0) return;
            const grup = document.createElement('optgroup');
            grup.label = kelompok.label;
            kelompok.items.forEach((item) => {
                const id = item[kelompok.parameter];
                const kunci = kelompok.jenis + ':' + id;
                resep.set(kunci, { jenis: kelompok.jenis, parameter: { [kelompok.parameter]: id }, data: item });
                grup.append(new Option(item[kelompok.nama], kunci));
            });
            pilihan.append(grup);
        });
        if (resep.has(kunciAktif)) pilihan.value = kunciAktif;
        tampilkanResep();
    }

    async function muatDashboard() {
        if (sibuk) return;
        sibuk = true;
        perbaruiKontrol();
        beriPesan('Memuat resep dan bahan baku…');
        try {
            const { data } = await mintaResep('dashboard');
            if (!Array.isArray(data?.resep_menu) || !Array.isArray(data.resep_addon) || !Array.isArray(data.bahan_baku) || !data.csrf_token) {
                throw new Error('Data resep dari server tidak lengkap.');
            }
            csrfToken = data.csrf_token;
            bahan = new Map(data.bahan_baku.map((item) => [String(item.id), item]));
            tampilkanPilihan(data);
        } catch (error) {
            beriPesan('Gagal memuat resep. ' + error.message, true);
        } finally {
            sibuk = false;
            perbaruiKontrol();
        }
    }

    tombolUlang.addEventListener('click', muatDashboard);
    pilihan.addEventListener('change', tampilkanResep);
    tombolTambah.addEventListener('click', () => {
        const baris = buatBaris();
        daftar.append(baris);
        tampilkanTabel();
        simpanDraft();
        baris.querySelector('[data-resep-bahan]').focus();
    });
    daftar.addEventListener('input', (event) => {
        if (event.target.matches('[data-resep-bahan]')) {
            perbaruiSatuan(event.target);
            periksaBahanGanda();
        }
        simpanDraft();
    });
    daftar.addEventListener('click', (event) => {
        const tombol = event.target.closest('[data-resep-hapus]');
        if (!tombol) return;
        const baris = tombol.closest('tr');
        const berikut = baris.nextElementSibling ?? baris.previousElementSibling;
        baris.remove();
        periksaBahanGanda();
        tampilkanTabel();
        simpanDraft();
        (berikut?.querySelector('[data-resep-hapus]') ?? tombolTambah).focus();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const kunci = pilihan.value;
        const entri = resep.get(kunci);
        if (sibuk || !entri || !csrfToken || daftar.rows.length === 0 || !form.reportValidity()) return;

        const items = bacaBaris().map((item) => ({
            bahan_baku_id: Number(item.bahan_baku_id), takaran: Number(item.takaran)
        }));
        sibuk = true;
        perbaruiKontrol();
        beriPesan('Menyimpan resep…');
        try {
            const hasil = await mintaResep('update_' + entri.jenis, entri.parameter, items);
            entri.data = hasil.data;
            draft.delete(kunci);
            tampilkanResep();
            beriPesan(hasil.message);
        } catch (error) {
            beriPesan('Gagal menyimpan resep. ' + error.message, true);
        } finally {
            sibuk = false;
            perbaruiKontrol();
        }
    });

    return muatDashboard;
}
