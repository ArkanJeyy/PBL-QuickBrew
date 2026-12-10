<section class="section-card owner-lokasi" id="lokasi-kafe" aria-labelledby="owner-lokasi-judul"
         data-lokasi-kafe="<?= e(BASE_URL . '/api/admin/lokasi.php') ?>"
         data-csrf-token="<?= e(csrf_token()) ?>">
    <header class="section-header owner-lokasi__header">
        <div>
            <h2 id="owner-lokasi-judul">Lokasi Kafe</h2>
            <p>Atur titik kafe dan jarak maksimum pelanggan untuk memesan.</p>
        </div>
        <span class="owner-lokasi__badge" data-lokasi-terkunci hidden>Terkunci</span>
    </header>

    <form method="post" data-lokasi-form hidden>
        <fieldset class="owner-lokasi__fields" disabled aria-label="Pengaturan lokasi kafe">
            <label class="owner-lokasi__field owner-lokasi__field--nama">
                Nama lokasi
                <input name="nama_lokasi" type="text" maxlength="120" required>
            </label>
            <label class="owner-lokasi__field">
                Latitude
                <input name="latitude" type="number" min="-90" max="90" step="any" required>
            </label>
            <label class="owner-lokasi__field">
                Longitude
                <input name="longitude" type="number" min="-180" max="180" step="any" required>
            </label>
            <label class="owner-lokasi__field">
                Radius (meter)
                <input name="radius_meter" type="number" min="5" max="5000" step="any" required>
            </label>
            <div class="owner-lokasi__actions" data-lokasi-aksi>
                <button class="btn-action-outline" type="button" data-lokasi-perangkat>Gunakan Lokasi Saat Ini</button>
                <button class="btn-action-solid" type="submit" data-lokasi-simpan>Simpan</button>
            </div>
        </fieldset>
    </form>
    <p class="owner-lokasi__status" data-lokasi-status role="status">Memuat pengaturan lokasi…</p>
    <button class="btn-action-outline owner-lokasi__ulang" type="button" data-lokasi-ulang hidden>Coba Lagi</button>
    <noscript>Aktifkan JavaScript untuk membuka pengaturan lokasi kafe.</noscript>
</section>
