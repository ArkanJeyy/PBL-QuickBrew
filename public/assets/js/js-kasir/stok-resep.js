// Data contoh mengikuti SQL/migrations/005_bahan_baku_resep_opname.sql.
const resepAwalMenu = new Map([
    ['Americano', [['Biji Kopi Espresso', 18], ['Cup Gelas L + Lid', 1]]],
    ['Hazelnut Latte', [['Biji Kopi Espresso', 18], ['Susu UHT Full Cream', 180], ['Sirup Hazelnut', 25], ['Cup Gelas L + Lid', 1]]],
    ['Matcha Latte', [['Bubuk Matcha', 12], ['Susu UHT Full Cream', 200], ['Cup Gelas L + Lid', 1]]],
    ['Thai Tea Original', [['Daun Teh Hitam', 10], ['Susu Kental Manis', 35], ['Susu UHT Full Cream', 120], ['Cup Gelas L + Lid', 1]]],
    ['Strawberry Milk', [['Sirup Strawberry', 35], ['Susu UHT Full Cream', 200], ['Cup Gelas L + Lid', 1]]],
    ['Mocha Latte', [['Biji Kopi Espresso', 18], ['Saus Cokelat', 25], ['Susu UHT Full Cream', 170], ['Cup Gelas L + Lid', 1]]],
    ['Choco Latte', [['Saus Cokelat', 35], ['Susu UHT Full Cream', 200], ['Cup Gelas L + Lid', 1]]],
    ['Caramel Frappe', [['Biji Kopi Espresso', 18], ['Saus Karamel', 30], ['Susu UHT Full Cream', 160], ['Cup Gelas L + Lid', 1]]],
    ['Caramel Macchiato', [['Biji Kopi Espresso', 18], ['Saus Karamel', 25], ['Susu UHT Full Cream', 180], ['Cup Gelas L + Lid', 1]]],
    ['Caffè Latte', [['Biji Kopi Espresso', 18], ['Susu UHT Full Cream', 200], ['Cup Gelas L + Lid', 1]]],
    ['Cappuccino', [['Biji Kopi Espresso', 18], ['Susu UHT Full Cream', 170], ['Cup Gelas L + Lid', 1]]],
    ['Peach Tea', [['Daun Teh Hitam', 8], ['Sirup Peach', 30], ['Cup Gelas L + Lid', 1]]],
    ['Lychee Tea', [['Daun Teh Hitam', 8], ['Sirup Lychee & Buah', 35], ['Cup Gelas L + Lid', 1]]],
    ['French Fries', [['Kentang Beku', 150]]],
    ['Spaghetti Carbonara', [['Pasta Kering', 110], ['Susu UHT Full Cream', 100]]],
    ['Chicken Pasta', [['Pasta Kering', 110], ['Daging Ayam Olahan', 80]]],
    ['Chicken Croffle', [['Adonan Waffle / Pancake', 90], ['Daging Ayam Olahan', 70]]],
    ['Beef Toast', [['Roti Tawar / Sandwich', 2], ['Daging Sapi Iris', 70]]],
    ['Chicken Sandwich', [['Roti Tawar / Sandwich', 2], ['Daging Ayam Olahan', 80]]],
    ['Croissant Butter', [['Croissant Mentah', 1]]],
    ['Waffle Berry', [['Adonan Waffle / Pancake', 120], ['Saus Berry & Pisang', 40]]],
    ['Banana Pancake', [['Adonan Waffle / Pancake', 120], ['Saus Berry & Pisang', 60]]],
    ['Choco Waffle', [['Adonan Waffle / Pancake', 120], ['Saus Cokelat', 35]]],
    ['Tiramisu', [['Loyang Tiramisu', 0.2]]],
    ['Brownies', [['Loyang Brownies', 0.2]]],
    ['Cheesecake', [['Loyang Cheesecake', 0.2]]],
    ['Red Velvet Cake', [['Loyang Red Velvet Cake', 0.2]]],
    ['Choco Cake', [['Loyang Choco Cake', 0.2]]],
]);

const resepAwalAddon = new Map([
    ['extra-shot', [['Biji Kopi Espresso', 9]]],
    ['grass-jelly', [['Topping Grass Jelly', 40]]],
    ['boba', [['Topping Boba', 45]]],
]);

export function siapkanEditorResep(panel, bahan, resepTersimpan, simpan) {
    const cari = (selector) => panel.querySelector(selector);
    const pilihan = cari('[data-resep-pilih]');
    const daftar = cari('[data-resep-baris]');
    const template = cari('[data-resep-template]');
    const tombolTambah = cari('[data-resep-tambah]');
    const pesan = cari('[data-resep-pesan]');
    const draft = new Map();

    function perbaruiSatuan(pilihBahan) {
        const satuan = bahan.find((item) => item.nama === pilihBahan.value)?.satuan ?? '—';
        pilihBahan.closest('tr').querySelector('[data-resep-satuan]').textContent = satuan;
    }

    function buatBaris(nama = '', takaran = '') {
        const baris = template.content.firstElementChild.cloneNode(true);
        const pilihBahan = baris.querySelector('[data-resep-bahan]');
        pilihBahan.add(new Option('Pilih bahan', ''));
        bahan.forEach((item) => pilihBahan.add(new Option(item.nama, item.nama)));
        pilihBahan.value = nama;
        baris.querySelector('[data-resep-takaran]').value = takaran;
        perbaruiSatuan(pilihBahan);
        return baris;
    }

    function tampilkanTabel() {
        const kosong = daftar.rows.length === 0;
        cari('[data-resep-kosong]').hidden = !kosong;
        cari('[data-resep-tabel]').hidden = kosong;
    }

    function periksaBahanGanda() {
        const terpilih = new Set();
        daftar.querySelectorAll('[data-resep-bahan]').forEach((pilihBahan) => {
            const nama = pilihBahan.value;
            pilihBahan.setCustomValidity(terpilih.has(nama) ? 'Bahan ini sudah ada di resep.' : '');
            if (nama) terpilih.add(nama);
        });
    }

    function bacaBaris() {
        return Array.from(daftar.rows, (baris) => [
            baris.querySelector('[data-resep-bahan]').value,
            baris.querySelector('[data-resep-takaran]').value
        ]);
    }

    function simpanDraft() {
        draft.set(pilihan.value, bacaBaris());
        pesan.textContent = 'Perubahan resep belum disimpan.';
    }

    function tampilkanResep() {
        const opsi = pilihan.selectedOptions[0];
        const bawaan = opsi.dataset.namaMenu === undefined
            ? resepAwalAddon.get(opsi.value.slice('addon:'.length))
            : resepAwalMenu.get(opsi.dataset.namaMenu);
        const isian = draft.get(opsi.value) ?? resepTersimpan[opsi.value] ?? bawaan ?? [];
        daftar.replaceChildren(...isian.map(([nama, takaran]) => buatBaris(nama, takaran)));
        periksaBahanGanda();
        tampilkanTabel();
        pesan.textContent = draft.has(opsi.value) ? 'Perubahan resep belum disimpan.' : '';
    }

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
        const barisBerikut = baris.nextElementSibling ?? baris.previousElementSibling;
        baris.remove();
        periksaBahanGanda();
        tampilkanTabel();
        simpanDraft();
        (barisBerikut?.querySelector('[data-resep-hapus]') ?? tombolTambah).focus();
    });
    cari('[data-resep-form]').addEventListener('submit', (event) => {
        event.preventDefault();
        resepTersimpan[pilihan.value] = bacaBaris().map(([nama, takaran]) => [nama, Number(takaran)]);
        draft.delete(pilihan.value);
        simpan();
        pesan.textContent = 'Resep ' + pilihan.selectedOptions[0].textContent + ' disimpan di data simulasi.';
    });

    return tampilkanResep;
}
