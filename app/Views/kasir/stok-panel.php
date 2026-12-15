<section id="bahan-baku" data-stok-panel="bahan-baku" aria-labelledby="bahan-heading" hidden>
    <div class="stok-section-header">
        <h2 id="bahan-heading">Bahan Baku</h2>
        <div class="stok-aksi-bahan">
            <button type="button" class="stok-button" data-stok-muat-ulang>Muat Ulang</button>
            <button type="button" class="stok-button stok-button--primary" data-stok-open="stok-tambah" disabled>Tambah Bahan</button>
        </div>
    </div>
    <p class="stok-feedback" role="status" data-stok-bahan-pesan></p>
    <dl class="stok-summary" data-stok-bahan-ringkasan hidden>
        <div><dt>Tersedia</dt><dd data-stok-count="tersedia"></dd></div>
        <div><dt>Menipis</dt><dd data-stok-count="menipis"></dd></div>
        <div><dt>Habis</dt><dd data-stok-count="habis"></dd></div>
    </dl>
    <div class="stok-table-wrap" tabindex="0" role="region" aria-label="Daftar bahan baku" data-stok-bahan-tabel hidden>
        <table class="stok-table" aria-labelledby="bahan-heading">
            <thead>
                <tr><th scope="col">Bahan</th><th scope="col">Satuan</th><th scope="col">Stok</th><th scope="col">Stok Minimum</th><th scope="col">Status</th><th scope="col">Aksi</th></tr>
            </thead>
            <tbody data-stok-bahan></tbody>
        </table>
    </div>
</section>

<dialog class="stok-dialog stok-dialog--bahan" id="stok-detail-bahan" aria-labelledby="stok-detail-bahan-judul">
    <div class="stok-detail-bahan-header">
        <img class="stok-detail-bahan-ikon" src="<?= e(asset('images/icons/icon-status-cup.svg')) ?>" alt="" width="44" height="44" data-stok-detail-bahan-ikon hidden>
        <div class="stok-detail-bahan-identitas">
            <h2 id="stok-detail-bahan-judul" data-stok-detail-bahan-nama></h2>
            <p data-stok-detail-bahan-satuan></p>
        </div>
        <span class="stok-badge" data-stok-detail-bahan-status></span>
    </div>
    <dl class="stok-detail-bahan-angka">
        <div>
            <dt>Stok saat ini</dt>
            <dd data-stok-detail-bahan-stok></dd>
        </div>
        <div>
            <dt>Stok minimum</dt>
            <dd data-stok-detail-bahan-minimum></dd>
        </div>
    </dl>
    <section class="stok-detail-kuota" aria-labelledby="stok-detail-kuota-judul">
        <h3 id="stok-detail-kuota-judul">Kuota restok harian</h3>
        <p data-stok-kuota-kosong>Data kuota belum tersedia untuk bahan ini.</p>
        <div data-stok-kuota-isi hidden>
            <progress class="stok-detail-kuota-progres" value="0" max="1" aria-labelledby="stok-detail-kuota-judul" aria-describedby="stok-detail-kuota-pemakaian stok-detail-kuota-sisa" data-stok-kuota-progres></progress>
            <div class="stok-detail-kuota-angka">
                <p id="stok-detail-kuota-pemakaian" data-stok-kuota-pemakaian></p>
                <p id="stok-detail-kuota-sisa" data-stok-kuota-sisa></p>
            </div>
            <p>Kuota diperbarui pukul 00.00 WIB.</p>
        </div>
    </section>
    <div class="stok-actions">
        <button type="button" class="stok-button" data-stok-close autofocus>Tutup</button>
    </div>
</dialog>

<section id="riwayat-mutasi" data-stok-panel="riwayat-mutasi" aria-labelledby="mutasi-heading" hidden>
    <div class="stok-section-header">
        <h2 id="mutasi-heading">Riwayat Mutasi</h2>
        <button type="button" class="stok-button" data-stok-muat-ulang>Muat Ulang</button>
    </div>
    <p class="stok-feedback" role="status" data-stok-mutasi-pesan></p>
    <div class="stok-table-wrap" tabindex="0" role="region" aria-label="Daftar riwayat mutasi" data-stok-mutasi-tabel hidden>
        <table class="stok-table" aria-labelledby="mutasi-heading">
            <thead>
                <tr><th scope="col">Waktu (WIB)</th><th scope="col">Bahan</th><th scope="col">Jenis</th><th scope="col">Perubahan</th><th scope="col">Sebelum</th><th scope="col">Sesudah</th><th scope="col">Petugas</th><th scope="col">Catatan</th></tr>
            </thead>
            <tbody data-stok-mutasi></tbody>
        </table>
    </div>
</section>

<section id="stok-opname" data-stok-panel="stok-opname" data-stok-api-opname="<?= e(BASE_URL . '/api/kasir/opname.php') ?>" aria-labelledby="opname-heading" hidden>
    <div class="stok-section-header">
        <div>
            <h2 id="opname-heading">Form Stok Opname</h2>
            <p data-stok-opname-jam></p>
        </div>
        <div class="stok-aksi-bahan">
            <button type="button" class="stok-button" data-stok-opname-muat>Muat Ulang</button>
            <button type="button" class="stok-button stok-button--primary" data-stok-mulai disabled>Mulai Opname</button>
        </div>
    </div>
    <p class="stok-feedback" role="status" data-stok-opname-pesan></p>
    <div data-stok-editor hidden>
        <div class="stok-section-header">
            <h3 data-stok-opname-judul></h3>
            <span class="stok-badge" data-stok-opname-status></span>
        </div>
        <label class="stok-field">
            Catatan sesi (opsional)
            <input type="text" maxlength="1000" data-stok-catatan>
        </label>
        <div class="stok-opname-toolbar">
            <label class="stok-opname-filter">
                <input type="checkbox" data-stok-opname-filter>
                Belum Diisi
            </label>
            <p class="stok-feedback" data-stok-opname-jumlah></p>
        </div>
        <p class="stok-opname-kosong" role="status" data-stok-opname-kosong hidden>Semua bahan sudah diisi.</p>
        <div class="stok-table-wrap" tabindex="0" role="region" aria-label="Daftar hitung fisik" data-stok-opname-tabel>
            <table class="stok-table stok-opname-table" aria-label="Hitung fisik bahan baku">
                <thead>
                    <tr><th scope="col">Bahan</th><th scope="col">Satuan</th><th scope="col">Stok Sistem</th><th scope="col">Stok Fisik</th><th scope="col">Selisih</th></tr>
                </thead>
                <tbody data-stok-opname-item></tbody>
            </table>
        </div>
        <div class="stok-actions stok-opname-actions">
            <button type="button" class="stok-button" data-stok-open="stok-batal-opname" aria-haspopup="dialog">Batalkan Draft</button>
            <button type="button" class="stok-button" data-stok-simpan>Simpan Draft</button>
            <button type="button" class="stok-button stok-button--primary" data-stok-open="stok-konfirmasi" aria-haspopup="dialog" disabled>Selesaikan Opname</button>
        </div>
    </div>
    <section class="stok-riwayat-opname" aria-labelledby="riwayat-opname-heading">
        <div class="stok-section-header"><h3 id="riwayat-opname-heading">Riwayat Sesi Opname</h3></div>
        <p class="stok-opname-kosong" data-stok-riwayat-kosong hidden>Belum ada sesi opname yang selesai atau dibatalkan.</p>
        <div class="stok-table-wrap" tabindex="0" role="region" aria-label="Daftar sesi opname" data-stok-riwayat-tabel hidden>
            <table class="stok-table stok-riwayat-table" aria-labelledby="riwayat-opname-heading">
                <thead>
                    <tr><th scope="col">Mulai (WIB)</th><th scope="col">Selesai (WIB)</th><th scope="col">Status</th><th scope="col">Bahan</th><th scope="col">Ada Selisih</th><th scope="col">Aksi</th></tr>
                </thead>
                <tbody data-stok-riwayat-opname></tbody>
            </table>
        </div>
    </section>
</section>

<dialog class="stok-dialog" id="stok-tambah" aria-labelledby="stok-tambah-judul">
    <form data-stok-tambah-form>
        <h2 id="stok-tambah-judul">Tambah Bahan</h2>
        <label class="stok-field">Nama bahan<input name="nama" type="text" maxlength="120" required autofocus></label>
        <label class="stok-field">
            Satuan
            <select name="satuan" required>
                <option value="">Pilih satuan</option>
                <option value="gram">gram</option>
                <option value="ml">ml</option>
                <option value="pcs">pcs</option>
                <option value="loyang">loyang</option>
            </select>
        </label>
        <label class="stok-field">Stok awal<input name="stok" type="number" min="0" max="9999999999.99" step="0.01" value="0" required></label>
        <label class="stok-field">Stok minimum<input name="minimum" type="number" min="0" max="9999999999.99" step="0.01" value="0" required></label>
        <p class="stok-form-error" role="alert" data-stok-form-error hidden></p>
        <div class="stok-actions">
            <button type="button" class="stok-button" data-stok-close>Batal</button>
            <button type="submit" class="stok-button stok-button--primary">Tambah Bahan</button>
        </div>
    </form>
</dialog>

<dialog class="stok-dialog" id="stok-restok" aria-labelledby="stok-restok-judul">
    <form data-stok-restok-form>
        <h2 id="stok-restok-judul">Restok Bahan</h2>
        <p data-stok-restok-bahan></p>
        <p data-stok-restok-kuota></p>
        <label class="stok-field">Jumlah masuk<input name="jumlah" type="number" min="0.01" step="0.01" inputmode="decimal" required autofocus></label>
        <label class="stok-field">Catatan (opsional)<input name="catatan" type="text" maxlength="255"></label>
        <p class="stok-form-error" role="alert" data-stok-form-error hidden></p>
        <div class="stok-actions">
            <button type="button" class="stok-button" data-stok-close>Batal</button>
            <button type="submit" class="stok-button stok-button--primary">Simpan Restok</button>
        </div>
    </form>
</dialog>

<dialog class="stok-dialog" id="stok-konfirmasi" aria-labelledby="stok-konfirmasi-judul">
    <form method="dialog">
        <h2 id="stok-konfirmasi-judul">Selesaikan stok opname?</h2>
        <p>Stok bahan baku akan disesuaikan dengan hasil hitung fisik. Sesi yang selesai tidak bisa diedit kembali.</p>
        <div class="stok-actions">
            <button type="submit" class="stok-button" value="batal" autofocus>Batal</button>
            <button type="submit" class="stok-button stok-button--primary" value="selesai">Selesaikan Opname</button>
        </div>
    </form>
</dialog>

<dialog class="stok-dialog" id="stok-batal-opname" aria-labelledby="stok-batal-opname-judul">
    <form method="dialog">
        <h2 id="stok-batal-opname-judul">Batalkan draft opname?</h2>
        <p>Sesi akan masuk ke riwayat dengan status Dibatalkan. Stok bahan baku tetap seperti semula.</p>
        <div class="stok-actions">
            <button type="submit" class="stok-button" value="kembali" autofocus>Kembali</button>
            <button type="submit" class="stok-button stok-button--primary" value="batal">Batalkan Draft</button>
        </div>
    </form>
</dialog>

<dialog class="stok-dialog stok-dialog--riwayat" id="stok-detail-opname" aria-labelledby="stok-detail-opname-heading">
    <div class="stok-section-header">
        <h2 id="stok-detail-opname-heading">Detail Stok Opname</h2>
        <button type="button" class="stok-button" data-stok-close autofocus>Tutup</button>
    </div>
    <p data-stok-detail-status></p>
    <p data-stok-detail-waktu></p>
    <p class="stok-detail-catatan" data-stok-detail-catatan></p>
    <div class="stok-table-wrap" tabindex="0" role="region" aria-label="Rincian hasil hitung fisik">
        <table class="stok-table stok-opname-table" aria-label="Hasil hitung fisik per bahan">
            <thead>
                <tr><th scope="col">Bahan</th><th scope="col">Satuan</th><th scope="col">Stok Sistem</th><th scope="col">Stok Fisik</th><th scope="col">Selisih</th></tr>
            </thead>
            <tbody data-stok-detail-opname></tbody>
        </table>
    </div>
</dialog>
