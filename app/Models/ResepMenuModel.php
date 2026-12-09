<?php
require_once APP_ROOT . '/app/Models/BahanBakuModel.php';

/**
 * Model komposisi resep bahan mentah per serving menu (standar ukuran L) & add-on minuman.
 */
final class ResepMenuModel
{
    private const MAKS_TAKARAN = 99999999.99;

    /**
     * Daftar komponen bahan mentah untuk satu menu.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function untukMenu(int $menuId): array
    {
        if ($menuId <= 0) {
            return [];
        }

        $stmt = db()->prepare("
            SELECT r.id,
                   r.menu_id,
                   r.bahan_baku_id,
                   r.takaran,
                   b.nama_bahan,
                   b.satuan,
                   b.stok,
                   b.aktif
              FROM resep_menu r
              JOIN bahan_baku b ON b.id = r.bahan_baku_id
             WHERE r.menu_id = ?
             ORDER BY b.nama_bahan ASC, r.id ASC
        ");
        $stmt->execute([$menuId]);

        return array_map(static fn (array $r): array => [
            'id'            => (int) $r['id'],
            'menu_id'       => (int) $r['menu_id'],
            'bahan_baku_id' => (int) $r['bahan_baku_id'],
            'nama_bahan'    => (string) $r['nama_bahan'],
            'satuan'        => (string) $r['satuan'],
            'stok'          => round((float) $r['stok'], 2),
            'takaran'       => round((float) $r['takaran'], 2),
            'aktif'         => (bool) $r['aktif'],
        ], $stmt->fetchAll());
    }

    /**
     * Semua resep menu dalam 1 query, dikelompokkan per menu_id.
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function semuaResepMenu(): array
    {
        $rows = db()->query("
            SELECT r.id,
                   r.menu_id,
                   r.bahan_baku_id,
                   r.takaran,
                   b.nama_bahan,
                   b.satuan,
                   b.stok,
                   b.aktif
              FROM resep_menu r
              JOIN bahan_baku b ON b.id = r.bahan_baku_id
             ORDER BY r.menu_id ASC, b.nama_bahan ASC
        ")->fetchAll();

        $peta = [];
        foreach ($rows as $r) {
            $mid = (int) $r['menu_id'];
            $peta[$mid][] = [
                'id'            => (int) $r['id'],
                'menu_id'       => $mid,
                'bahan_baku_id' => (int) $r['bahan_baku_id'],
                'nama_bahan'    => (string) $r['nama_bahan'],
                'satuan'        => (string) $r['satuan'],
                'stok'          => round((float) $r['stok'], 2),
                'takaran'       => round((float) $r['takaran'], 2),
                'aktif'         => (bool) $r['aktif'],
            ];
        }
        return $peta;
    }

    /**
     * Ganti seluruh daftar resep bahan untuk satu menu secara atomik.
     *
     * @param array<int, array{bahan_baku_id:int|string, takaran:int|float|string}> $items
     */
    public static function simpanResepMenu(int $menuId, array $items): void
    {
        if ($menuId <= 0) {
            throw new InvalidArgumentException('ID menu tidak valid.');
        }

        $normalised = self::normalisasiDaftarTakaran($items);

        $db    = db();
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }

        try {
            $cekMenu = $db->prepare('SELECT id FROM menu WHERE id = ? FOR UPDATE');
            $cekMenu->execute([$menuId]);
            if (!$cekMenu->fetchColumn()) {
                throw new RuntimeException('Menu tidak ditemukan.');
            }

            if ($normalised !== []) {
                $tersedia = BahanBakuModel::findByIds(array_keys($normalised));
                if (count($tersedia) !== count($normalised)) {
                    throw new InvalidArgumentException('Ada bahan baku di resep yang tidak ditemukan.');
                }
            }

            $db->prepare('DELETE FROM resep_menu WHERE menu_id = ?')->execute([$menuId]);
            $stmtIns = $db->prepare('INSERT INTO resep_menu (menu_id, bahan_baku_id, takaran) VALUES (?, ?, ?)');
            foreach ($normalised as $bahanId => $takaran) {
                $stmtIns->execute([$menuId, $bahanId, number_format($takaran, 2, '.', '')]);
            }

            if ($ownTx) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Daftar resep seluruh add-on minuman, dikelompokkan per addon_id.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function semuaAddon(): array
    {
        $opts = customization_options(true);
        $meta = [];
        foreach ($opts['addons']['items'] as $a) {
            $meta[$a['id']] = $a;
        }

        $rows = db()->query("
            SELECT ra.id,
                   ra.addon_id,
                   ra.bahan_baku_id,
                   ra.takaran,
                   b.nama_bahan,
                   b.satuan,
                   b.stok,
                   b.aktif
              FROM resep_addon ra
              JOIN bahan_baku b ON b.id = ra.bahan_baku_id
             ORDER BY ra.addon_id ASC, b.nama_bahan ASC
        ")->fetchAll();

        $peta = [];
        foreach (array_keys($meta) as $aid) {
            $peta[$aid] = [];
        }
        foreach ($rows as $r) {
            $aid = (string) $r['addon_id'];
            $peta[$aid][] = [
                'id'            => (int) $r['id'],
                'addon_id'      => $aid,
                'label'         => (string) ($meta[$aid]['label'] ?? $aid),
                'price'         => (int) ($meta[$aid]['price'] ?? 0),
                'bahan_baku_id' => (int) $r['bahan_baku_id'],
                'nama_bahan'    => (string) $r['nama_bahan'],
                'satuan'        => (string) $r['satuan'],
                'stok'          => round((float) $r['stok'], 2),
                'takaran'       => round((float) $r['takaran'], 2),
                'aktif'         => (bool) $r['aktif'],
            ];
        }
        return $peta;
    }

    /**
     * Ganti daftar bahan untuk satu add-on (mis. 'extra-shot', 'grass-jelly', 'boba').
     *
     * @param array<int, array{bahan_baku_id:int|string, takaran:int|float|string}> $items
     */
    public static function simpanResepAddon(string $addonId, array $items): void
    {
        $addonId = trim($addonId);
        $validIds = array_column(customization_options(true)['addons']['items'], 'id');
        if ($addonId === '' || !in_array($addonId, $validIds, true)) {
            throw new InvalidArgumentException('ID add-on tidak dikenal.');
        }

        $normalised = self::normalisasiDaftarTakaran($items);

        $db    = db();
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }

        try {
            // Mencegah penyimpanan resep add-on yang sama secara bersamaan.
            $stmtLock = $db->prepare(
                'SELECT pg_advisory_xact_lock(71001, hashtext(CAST(? AS text)))'
            );

            $stmtLock->execute([$addonId]);
            $stmtLock->closeCursor();
            if ($normalised !== []) {
                $tersedia = BahanBakuModel::findByIds(array_keys($normalised));
                if (count($tersedia) !== count($normalised)) {
                    throw new InvalidArgumentException('Ada bahan baku di resep add-on yang tidak ditemukan.');
                }
            }

            $db->prepare('DELETE FROM resep_addon WHERE addon_id = ?')->execute([$addonId]);
            $stmtIns = $db->prepare('INSERT INTO resep_addon (addon_id, bahan_baku_id, takaran) VALUES (?, ?, ?)');
            foreach ($normalised as $bahanId => $takaran) {
                $stmtIns->execute([$addonId, $bahanId, number_format($takaran, 2, '.', '')]);
            }

            if ($ownTx) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Peta ketersediaan tiap add-on [addon_id => bool] berdasarkan stok bahan baku saat ini.
     *
     * @return array<string, bool>
     */
    public static function ketersediaanAddon(): array
    {
        $semua = self::semuaAddon();
        $hasil = [];
        foreach ($semua as $addonId => $komponen) {
            $cukup = true;
            foreach ($komponen as $k) {
                if (!$k['aktif'] || (int) round($k['stok'] * 100) < (int) round($k['takaran'] * 100)) {
                    $cukup = false;
                    break;
                }
            }
            $hasil[$addonId] = $cukup;
        }
        return $hasil;
    }

    /**
     * Ekstrak daftar addon_id dari string detail_pemesanan.catatan
     * (format: "L, Ice, Normal Sugar, Normal Ice, Extra Shot, Boba").
     *
     * @return string[]
     */
    public static function ekstrakAddonIds(?string $catatan): array
    {
        if ($catatan === null || trim($catatan) === '') {
            return [];
        }

        $opts = customization_options(true);
        $labelToId = [];
        $validIds  = [];
        foreach ($opts['addons']['items'] as $addon) {
            $labelToId[strtolower(trim((string) $addon['label']))] = (string) $addon['id'];
            $validIds[(string) $addon['id']] = true;
        }

        $parts = array_map('trim', explode(',', $catatan));
        $addonIds = [];
        foreach ($parts as $part) {
            $key = strtolower($part);
            if (isset($labelToId[$key])) {
                $addonIds[] = $labelToId[$key];
            } elseif (isset($validIds[$part])) {
                $addonIds[] = $part;
            }
        }
        return array_values(array_unique($addonIds));
    }

    /**
     * Mengambil ID add-on dari snapshot pesanan.
     * Pesanan lama tetap menggunakan catatan kustomisasi.
     */
    private static function addonIdsDariLine(array $line): array
    {
        $snapshot = $line['kustomisasi_snapshot'] ?? null;

        if (is_string($snapshot)) {
            $snapshot = json_decode(
                $snapshot,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        }

        $ids = [];

        if (is_array($snapshot)) {
            foreach ($snapshot['addons'] ?? [] as $addon) {
                if (
                    isset($addon['id'])
                    && is_string($addon['id'])
                ) {
                    $ids[] = $addon['id'];
                }
            }

            return array_values(array_unique($ids));
        }

        // Kompatibilitas format lines lama.
        foreach ($line['addons'] ?? [] as $id) {
            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }
        }

        if (
            isset($line['catatan'])
            && is_string($line['catatan'])
        ) {
            foreach (self::ekstrakAddonIds($line['catatan']) as $id) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Hitung kebutuhan agregat bahan baku untuk seluruh baris pesanan (dasar menu + add-on).
     * Peta kebutuhan selalu diurutkan menaik (ksort) berdasarkan bahan_baku_id untuk mencegah deadlock FOR UPDATE.
     *
     * @param  array<int, array<string, mixed>> $lines Elemen berisi menu_id, jumlah/quantity, catatan, opsional nama_menu & addons
     * @return array{kebutuhan:array<int, float>, label_menu:array<int, string[]>}
     */
    public static function hitungKebutuhanPesanan(array $lines): array
    {
        if ($lines === []) {
            return ['kebutuhan' => [], 'label_menu' => []];
        }

        $menuIds  = [];
        $addonIds = [];
        foreach ($lines as $line) {
            $mid = (int) ($line['menu_id'] ?? 0);
            if ($mid > 0) {
                $menuIds[] = $mid;
            }
            foreach (self::addonIdsDariLine($line) as $aid) {
                $addonIds[] = $aid;
            }
        }

        $menuIds  = array_values(array_unique($menuIds));
        $addonIds = array_values(array_unique($addonIds));

        $resepPerMenu = [];
        if ($menuIds !== []) {
            $ph = implode(', ', array_fill(0, count($menuIds), '?'));
            $stmt = db()->prepare(
                "SELECT menu_id, bahan_baku_id, takaran
                   FROM resep_menu
                  WHERE menu_id IN ({$ph})"
            );
            $stmt->execute($menuIds);
            foreach ($stmt->fetchAll() as $r) {
                $resepPerMenu[(int) $r['menu_id']][] = [
                    'bahan_baku_id' => (int) $r['bahan_baku_id'],
                    'takaran'       => (float) $r['takaran'],
                ];
            }
        }

        $resepPerAddon = [];
        if ($addonIds !== []) {
            $ph = implode(', ', array_fill(0, count($addonIds), '?'));
            $stmt = db()->prepare(
                "SELECT addon_id, bahan_baku_id, takaran
                   FROM resep_addon
                  WHERE addon_id IN ({$ph})"
            );
            $stmt->execute($addonIds);
            foreach ($stmt->fetchAll() as $r) {
                $resepPerAddon[(string) $r['addon_id']][] = [
                    'bahan_baku_id' => (int) $r['bahan_baku_id'],
                    'takaran'       => (float) $r['takaran'],
                ];
            }
        }

        $kebutuhanCenti = []; // hitung dalam integer * 100 agar presisi 0.20 * 5 = 100 exact
        $labelMenu      = [];

        foreach ($lines as $line) {
            $mid      = (int) ($line['menu_id'] ?? 0);
            $qty      = max(0, (int) ($line['jumlah'] ?? $line['quantity'] ?? 0));
            $namaMenu = trim((string) ($line['nama_menu'] ?? ''));
            if ($mid <= 0 || $qty <= 0) {
                continue;
            }

            foreach ($resepPerMenu[$mid] ?? [] as $komp) {
                $bid = $komp['bahan_baku_id'];
                $kebutuhanCenti[$bid] = ($kebutuhanCenti[$bid] ?? 0) + ((int) round($komp['takaran'] * 100) * $qty);
                if ($namaMenu !== '') {
                    $labelMenu[$bid][$namaMenu] = $namaMenu;
                }
            }

            $itemAddons = self::addonIdsDariLine($line);

            foreach ($itemAddons as $aid) {
                foreach ($resepPerAddon[$aid] ?? [] as $komp) {
                    $bid = $komp['bahan_baku_id'];
                    $kebutuhanCenti[$bid] = ($kebutuhanCenti[$bid] ?? 0) + ((int) round($komp['takaran'] * 100) * $qty);
                    if ($namaMenu !== '') {
                        $labelMenu[$bid][$namaMenu] = $namaMenu;
                    }
                }
            }
        }

        ksort($kebutuhanCenti, SORT_NUMERIC);
        $kebutuhan = [];
        $labelOut  = [];
        foreach ($kebutuhanCenti as $bid => $centi) {
            $kebutuhan[$bid] = round($centi / 100, 2);
            $labelOut[$bid]  = array_values($labelMenu[$bid] ?? []);
        }

        return ['kebutuhan' => $kebutuhan, 'label_menu' => $labelOut];
    }

    /**
     * Validasi apakah seluruh bahan baku untuk daftar item pesanan masih mencukupi.
     *
     * @param  array<int, array<string, mixed>> $lines
     * @return array{cukup:bool, kekurangan:array<int, array<string, mixed>>, kebutuhan:array<int, float>}
     */
    public static function cekKetersediaanUntukLines(array $lines): array
    {
        $agregat   = self::hitungKebutuhanPesanan($lines);
        $kebutuhan = $agregat['kebutuhan'];
        $labelMenu = $agregat['label_menu'];

        if ($kebutuhan === []) {
            return ['cukup' => true, 'kekurangan' => [], 'kebutuhan' => []];
        }

        $bahanMap   = BahanBakuModel::findByIds(array_keys($kebutuhan));
        $kekurangan = [];

        foreach ($kebutuhan as $bid => $butuh) {
            $b = $bahanMap[$bid] ?? null;
            if (!$b) {
                $kekurangan[] = [
                    'bahan_baku_id' => $bid,
                    'nama_bahan'    => 'Bahan #' . $bid,
                    'satuan'        => '',
                    'dibutuhkan'    => $butuh,
                    'tersedia'      => 0.0,
                    'menu'          => $labelMenu[$bid] ?? [],
                ];
                continue;
            }

            $tersediaCenti = (bool) $b['aktif'] ? (int) round($b['stok'] * 100) : 0;
            $butuhCenti    = (int) round($butuh * 100);
            if ($tersediaCenti < $butuhCenti) {
                $kekurangan[] = [
                    'bahan_baku_id' => $bid,
                    'nama_bahan'    => $b['nama_bahan'],
                    'satuan'        => $b['satuan'],
                    'dibutuhkan'    => $butuh,
                    'tersedia'      => (bool) $b['aktif'] ? $b['stok'] : 0.0,
                    'menu'          => $labelMenu[$bid] ?? [],
                ];
            }
        }

        return [
            'cukup'      => $kekurangan === [],
            'kekurangan' => $kekurangan,
            'kebutuhan'  => $kebutuhan,
        ];
    }

    /**
     * Normalisasi daftar [bahan_baku_id => takaran] dan tolak nilai <= 0 atau duplikat bahan.
     *
     * @return array<int, float>
     */
    private static function normalisasiDaftarTakaran(array $items): array
    {
        $hasil = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException(
                    'Format komponen resep tidak valid.'
                );
            }

            // Validasi ID bahan baku.
            $idInput = $item['bahan_baku_id'] ?? null;

            if (!is_int($idInput) && !is_string($idInput)) {
                throw new InvalidArgumentException(
                    'ID bahan baku wajib valid.'
                );
            }

            $bahanId = filter_var(
                $idInput,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                        'max_range' => 2147483647,
                    ],
                ]
            );

            if ($bahanId === false) {
                throw new InvalidArgumentException(
                    'ID bahan baku wajib valid.'
                );
            }

            // Validasi takaran bahan baku.
            $takaranInput = $item['takaran'] ?? null;

            if (
                !is_int($takaranInput)
                && !is_float($takaranInput)
                && !(
                    is_string($takaranInput)
                    && is_numeric($takaranInput)
                )
            ) {
                throw new InvalidArgumentException(
                    'Takaran bahan baku harus berupa angka.'
                );
            }

            $takaran = (float) $takaranInput;

            if (
                !is_finite($takaran)
                || $takaran <= 0
                || $takaran > self::MAKS_TAKARAN
            ) {
                throw new InvalidArgumentException(
                    'Takaran bahan baku berada di luar batas yang diizinkan.'
                );
            }

            if (abs($takaran - round($takaran, 2)) > 0.000000001) {
                throw new InvalidArgumentException(
                    'Takaran bahan baku maksimal dua angka desimal.'
                );
            }

            $takaran = round($takaran, 2);

            if ($takaran <= 0) {
                throw new InvalidArgumentException(
                    'Takaran per serving harus lebih besar dari 0.'
                );
            }

            // Mencegah bahan baku duplikat.
            if (isset($hasil[$bahanId])) {
                throw new InvalidArgumentException(
                    'Bahan baku tidak boleh duplikat dalam satu resep.'
                );
            }

            $hasil[$bahanId] = $takaran;
        }

        return $hasil;
    }
}
