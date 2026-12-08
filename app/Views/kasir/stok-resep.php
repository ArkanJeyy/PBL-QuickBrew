<section id="resep-menu" data-stok-panel="resep-menu" aria-labelledby="resep-menu-heading" hidden>
    <div class="stok-section-header">
        <div>
            <h2 id="resep-menu-heading">Resep Menu &amp; Add-on</h2>
            <p>Takaran bahan dasar minuman mengikuti standar ukuran L. Add-on punya takaran tambahan per porsi.</p>
        </div>
    </div>

    <label class="stok-field stok-resep-pilih">
        Menu atau add-on
        <select data-resep-pilih>
            <?php if ($stok !== []): ?>
                <optgroup label="Menu">
                    <?php foreach ($stok as $menuResep): ?>
                        <option value="<?= e('menu:' . $menuResep['menu_id']) ?>" data-nama-menu="<?= e($menuResep['nama_menu']) ?>"><?= e($menuResep['nama_menu']) ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endif; ?>
            <optgroup label="Add-on">
                <?php foreach (customization_options()['addons']['items'] as $addonResep): ?>
                    <option value="<?= e('addon:' . $addonResep['id']) ?>"><?= e($addonResep['label']) ?></option>
                <?php endforeach; ?>
            </optgroup>
        </select>
    </label>

    <form data-resep-form>
        <p class="stok-opname-kosong" data-resep-kosong hidden>Belum ada bahan dalam resep ini.</p>
        <div class="stok-table-wrap" tabindex="0" role="region" aria-label="Komposisi resep" data-resep-tabel>
            <table class="stok-table stok-resep-table" aria-label="Takaran bahan per porsi">
                <thead>
                    <tr><th scope="col">Bahan</th><th scope="col">Takaran</th><th scope="col">Satuan</th><th scope="col">Aksi</th></tr>
                </thead>
                <tbody data-resep-baris></tbody>
            </table>
        </div>
        <div class="stok-actions stok-resep-actions">
            <button type="button" class="stok-button" data-resep-tambah>Tambah Bahan</button>
            <button type="submit" class="stok-button stok-button--primary">Simpan Resep</button>
        </div>
        <p class="stok-feedback" role="status" data-resep-pesan></p>
    </form>

    <template data-resep-template>
        <tr>
            <td><select aria-label="Bahan resep" data-resep-bahan required></select></td>
            <td><input type="number" aria-label="Takaran per porsi" min="0.01" max="99999999.99" step="0.01" inputmode="decimal" data-resep-takaran required></td>
            <td data-resep-satuan>—</td>
            <td><button type="button" class="stok-button" data-resep-hapus>Hapus</button></td>
        </tr>
    </template>
</section>
