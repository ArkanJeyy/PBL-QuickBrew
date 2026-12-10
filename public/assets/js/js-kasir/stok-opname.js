const STATUS = { draft: 'Draft', selesai: 'Selesai', batal: 'Dibatalkan' };
const ANGKA = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const SELISIH = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2, signDisplay: 'exceptZero' });
const TANGGAL = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeZone: 'Asia/Jakarta' });
const WAKTU = new Intl.DateTimeFormat('id-ID', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Jakarta' });

function formatWaktu(nilai) {
    return nilai ? WAKTU.format(new Date(nilai.replace(' ', 'T') + '+07:00')) : '—';
}

function nilaiFisik(input) {
    return input.value !== '' && input.validity.valid ? input.valueAsNumber : null;
}

export function siapkanStokOpname(halaman, buatBaris, beriTanda) {
    const cari = (selector) => halaman.querySelector(selector);
    const panel = cari('[data-stok-api-opname]');
    const pesan = cari('[data-stok-opname-pesan]');
    const editor = cari('[data-stok-editor]');
    const catatan = cari('[data-stok-catatan]');
    const filter = cari('[data-stok-opname-filter]');
    const daftar = cari('[data-stok-opname-item]');
    const daftarRiwayat = cari('[data-stok-riwayat-opname]');
    const tombolMuat = cari('[data-stok-opname-muat]');
    const tombolMulai = cari('[data-stok-mulai]');
    const tombolSimpan = cari('[data-stok-simpan]');
    const tombolBatal = cari('[data-stok-open="stok-batal-opname"]');
    const tombolSelesai = cari('[data-stok-open="stok-konfirmasi"]');
    const dialogSelesai = cari('#stok-konfirmasi');
    const dialogBatal = cari('#stok-batal-opname');
    const dialogDetail = cari('#stok-detail-opname');
    const selisihText = (nilai) => nilai === null ? '—' : SELISIH.format(nilai);
    let csrfToken = '';
    let sibuk = false;
    let draft = null;
    let barisEditor = [];
    let riwayat = [];

    async function mintaApi(action, id, body) {
        const url = new URL(panel.dataset.stokApiOpname, window.location.href);
        url.searchParams.set('action', action);
        if (id !== undefined) url.searchParams.set('id', id);
        const opsi = { credentials: 'same-origin' };
        if (body !== undefined) {
            opsi.method = 'POST';
            opsi.headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken };
            opsi.body = JSON.stringify(body);
        }
        const respons = await fetch(url, opsi).catch(() => {
            throw new Error('Koneksi ke server terputus. Muat ulang untuk memeriksa status terakhir.');
        });
        const hasil = await respons.json().catch(() => null);
        if (!respons.ok || !hasil?.success) {
            throw new Error(hasil?.message || 'Server tidak dapat memproses stok opname.');
        }
        return hasil;
    }

    function perbaruiEditor(inputAktif = null) {
        let terisi = 0;
        let tampil = 0;
        barisEditor.forEach(({ item, input, baris }) => {
            const fisik = nilaiFisik(input);
            const selisih = fisik === null ? null : Math.round((fisik - item.stok_sistem) * 100) / 100;
            const sel = baris.cells[4];
            sel.textContent = selisihText(selisih);
            beriTanda(sel, selisih);
            // Biarkan baris yang sedang diedit terlihat sampai fokus berpindah.
            baris.hidden = filter.checked && fisik !== null && input !== inputAktif;
            if (fisik !== null) terisi++;
            if (!baris.hidden) tampil++;
        });
        const filterKosong = filter.checked && tampil === 0;
        cari('[data-stok-opname-tabel]').hidden = filterKosong;
        cari('[data-stok-opname-kosong]').hidden = !filterKosong;
        cari('[data-stok-opname-jumlah]').textContent = terisi + ' dari ' + barisEditor.length + ' bahan sudah dihitung.';
        tombolSelesai.disabled = sibuk || !csrfToken || terisi === 0 || terisi !== barisEditor.length;
    }

    function aturKontrol() {
        tombolMuat.disabled = sibuk;
        tombolMulai.disabled = sibuk || !csrfToken;
        tombolSimpan.disabled = sibuk || !csrfToken;
        tombolBatal.disabled = sibuk || !csrfToken;
        catatan.readOnly = sibuk;
        barisEditor.forEach(({ input }) => { input.readOnly = sibuk; });
        perbaruiEditor(document.activeElement);
    }

    async function jalankan(pesanProses, tugas) {
        if (sibuk) return false;
        sibuk = true;
        aturKontrol();
        pesan.textContent = pesanProses;
        try {
            pesan.textContent = await tugas();
            return true;
        } catch (error) {
            pesan.textContent = error.message;
            return false;
        } finally {
            sibuk = false;
            aturKontrol();
        }
    }

    function renderDraft(sesi) {
        if (draft?.id !== sesi?.id) filter.checked = false;
        draft = sesi;
        editor.hidden = !sesi;
        tombolMulai.hidden = Boolean(sesi);
        daftar.replaceChildren();
        barisEditor = [];
        if (!sesi) return;

        cari('[data-stok-opname-judul]').textContent = 'Opname ' + TANGGAL.format(new Date(sesi.tanggal_opname + 'T00:00:00+07:00'));
        cari('[data-stok-opname-status]').textContent = STATUS[sesi.status];
        catatan.value = sesi.catatan ?? '';
        barisEditor = sesi.items.map((item) => {
            const baris = buatBaris([item.nama_bahan, item.satuan, ANGKA.format(item.stok_sistem), '', '']);
            const input = document.createElement('input');
            input.type = 'number';
            input.inputMode = 'decimal';
            input.min = '0';
            input.max = '9999999999.99';
            input.step = '0.01';
            input.value = item.stok_fisik ?? '';
            input.setAttribute('aria-label', 'Stok fisik ' + item.nama_bahan);
            baris.cells[3].append(input);
            daftar.append(baris);
            return { item, input, baris };
        });
    }

    function renderRiwayat() {
        daftarRiwayat.replaceChildren();
        cari('[data-stok-riwayat-kosong]').hidden = riwayat.length > 0;
        cari('[data-stok-riwayat-tabel]').hidden = riwayat.length === 0;
        riwayat.forEach((sesi) => {
            const mulai = formatWaktu(sesi.dibuat_pada);
            const baris = buatBaris([
                mulai, formatWaktu(sesi.diselesaikan_pada), STATUS[sesi.status],
                ANGKA.format(sesi.jumlah_item), ANGKA.format(sesi.jumlah_selisih), ''
            ]);
            const tombol = document.createElement('button');
            tombol.type = 'button';
            tombol.className = 'stok-button';
            tombol.textContent = 'Lihat Detail';
            tombol.dataset.stokDetailSesi = sesi.id;
            tombol.setAttribute('aria-label', 'Lihat detail opname ' + mulai + ' WIB');
            tombol.setAttribute('aria-haspopup', 'dialog');
            baris.cells[5].append(tombol);
            daftarRiwayat.append(baris);
        });
    }

    function tampilkanDetail(sesi) {
        cari('[data-stok-detail-status]').textContent = STATUS[sesi.status] + ' · ' + sesi.nama_pengguna;
        const waktuSelesai = sesi.diselesaikan_pada ? ' · Selesai ' + formatWaktu(sesi.diselesaikan_pada) + ' WIB' : '';
        cari('[data-stok-detail-waktu]').textContent = 'Mulai ' + formatWaktu(sesi.dibuat_pada) + ' WIB' + waktuSelesai;
        cari('[data-stok-detail-catatan]').textContent = sesi.catatan || 'Tidak ada catatan sesi.';
        const detail = cari('[data-stok-detail-opname]');
        detail.replaceChildren();
        sesi.items.forEach((item) => {
            const baris = buatBaris([
                item.nama_bahan, item.satuan, ANGKA.format(item.stok_sistem),
                item.stok_fisik === null ? '—' : ANGKA.format(item.stok_fisik), selisihText(item.selisih)
            ]);
            beriTanda(baris.cells[4], item.selisih);
            detail.append(baris);
        });
        dialogDetail.showModal();
    }

    function payloadDraft() {
        const payload = {};
        const teks = catatan.value.trim() || null;
        if (teks !== draft.catatan) payload.catatan = teks;
        const items = barisEditor.filter(({ item, input }) => nilaiFisik(input) !== item.stok_fisik);
        if (items.length) {
            payload.items = items.map(({ item, input }) => ({
                bahan_baku_id: item.bahan_baku_id,
                stok_fisik: nilaiFisik(input),
                keterangan: item.keterangan
            }));
        }
        return payload;
    }

    async function muatDashboard() {
        if (sibuk) return;
        const belumDisimpan = draft && (Object.keys(payloadDraft()).length > 0 ||
            barisEditor.some(({ input }) => !input.validity.valid));
        await jalankan('Memuat stok opname…', async () => {
            const { data } = await mintaApi('dashboard');
            csrfToken = data.csrf_token;
            cari('[data-stok-opname-jam]').textContent =
                'Opname dilakukan setelah tutup pesanan pukul ' + data.jam_closed_order.replace(':', '.') + ' WIB.';
            const draftSama = draft?.id === data.draft_aktif?.id;
            if (!belumDisimpan || !draftSama) renderDraft(data.draft_aktif);
            riwayat = data.riwayat.filter((sesi) => sesi.status !== 'draft');
            renderRiwayat();
            if (!belumDisimpan) return '';
            return draftSama ? 'Perubahan di form masih belum disimpan.' : 'Draft sebelumnya sudah ditutup. Perubahan yang belum disimpan tidak tercatat.';
        });
    }

    async function simpanPerubahan(payload) {
        const hasil = await mintaApi('save', draft.id, payload);
        renderDraft(hasil.data);
        return hasil.message;
    }

    function arsipkan(sesi) {
        riwayat = riwayat.filter((item) => item.id !== sesi.id);
        riwayat.push({
            ...sesi,
            jumlah_item: sesi.items.length,
            jumlah_selisih: sesi.items.filter((item) => item.selisih !== null && item.selisih !== 0).length
        });
        riwayat.sort((a, b) => b.tanggal_opname.localeCompare(a.tanggal_opname) || b.id - a.id);
        renderRiwayat();
        renderDraft(null);
    }

    tombolMuat.addEventListener('click', muatDashboard);
    tombolMulai.addEventListener('click', async () => {
        const berhasil = await jalankan('Membuka draft opname…', async () => {
            const hasil = await mintaApi('create', undefined, {});
            renderDraft(hasil.data);
            return hasil.message;
        });
        if (berhasil && !panel.hidden) catatan.focus();
    });
    daftar.addEventListener('input', (event) => perbaruiEditor(event.target));
    daftar.addEventListener('focusout', (event) => {
        if (filter.checked) perbaruiEditor(event.relatedTarget);
    });
    filter.addEventListener('change', () => perbaruiEditor());
    tombolSimpan.addEventListener('click', () => {
        if (!draft || sibuk) return;
        const salah = barisEditor.find(({ input }) => !input.validity.valid);
        if (salah) {
            salah.input.reportValidity();
            return;
        }
        const payload = payloadDraft();
        if (Object.keys(payload).length === 0) {
            pesan.textContent = 'Belum ada perubahan untuk disimpan.';
            return;
        }
        jalankan('Menyimpan draft opname…', () => simpanPerubahan(payload));
    });
    dialogSelesai.addEventListener('close', async () => {
        if (dialogSelesai.returnValue !== 'selesai' || !draft || tombolSelesai.disabled) return;
        const payload = payloadDraft();
        const berhasil = await jalankan('Menyelesaikan stok opname…', async () => {
            if (Object.keys(payload).length > 0) await simpanPerubahan(payload);
            const hasil = await mintaApi('complete', draft.id, {});
            arsipkan(hasil.data.opname);
            return hasil.message;
        });
        if (berhasil && !panel.hidden) tombolMulai.focus();
    });
    dialogBatal.addEventListener('close', async () => {
        if (dialogBatal.returnValue !== 'batal' || !draft || tombolBatal.disabled) return;
        const berhasil = await jalankan('Membatalkan draft opname…', async () => {
            const hasil = await mintaApi('cancel', draft.id, {});
            arsipkan(hasil.data);
            return hasil.message;
        });
        if (berhasil && !panel.hidden) tombolMulai.focus();
    });
    daftarRiwayat.addEventListener('click', (event) => {
        const tombol = event.target.closest('[data-stok-detail-sesi]');
        if (!tombol) return;
        jalankan('Memuat detail opname…', async () => {
            const { data } = await mintaApi('show', tombol.dataset.stokDetailSesi);
            if (!panel.hidden) tampilkanDetail(data);
            return '';
        });
    });

    return muatDashboard;
}
