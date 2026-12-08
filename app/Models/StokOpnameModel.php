<?php
require_once APP_ROOT . '/app/Models/BahanBakuModel.php';

/**
 * Model sesi Stok Opname bahan mentah (tabel: stok_opname, detail_stok_opname, mutasi_stok_bahan).
 * Prosedur operasional: dilakukan setelah closed order pukul 21.30 WIB, sehingga
 * finalisasi langsung menyetel bahan_baku.stok = stok_fisik dan mencatat selisihnya.
 */
final class StokOpnameModel
{
    /** Jam operasional standar closed order sebelum kasir memulai stok opname. */
    public const JAM_CLOSED_ORDER = '21:30';
    private const MAKS_STOK = 9999999999.99;
    private const MAKS_CATATAN = 1000;
    private const MAKS_KETERANGAN = 255;
    private const LOCK_DRAFT = 71002;

    /**
     * Daftar sesi stok opname terbaru beserta jumlah item & statusnya.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function daftar(int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        $stmt = db()->prepare("
            SELECT o.id,
                   o.tanggal_opname,
                   o.pengguna_id,
                   u.nama AS nama_pengguna,
                   o.status,
                   o.catatan,
                   o.dibuat_pada,
                   o.diselesaikan_pada,
                   COUNT(d.id)::int AS jumlah_item,
                   COUNT(d.id) FILTER (WHERE d.stok_fisik IS NOT NULL)::int AS jumlah_terisi,
                   COUNT(d.id) FILTER (WHERE d.selisih IS NOT NULL AND d.selisih <> 0)::int AS jumlah_selisih
              FROM stok_opname o
              JOIN pengguna u ON u.id = o.pengguna_id
              LEFT JOIN detail_stok_opname d ON d.stok_opname_id = o.id
             GROUP BY o.id, u.nama
             ORDER BY o.tanggal_opname DESC, o.id DESC
             LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(static fn (array $r): array => [
            'id'                => (int) $r['id'],
            'tanggal_opname'    => (string) $r['tanggal_opname'],
            'pengguna_id'       => (int) $r['pengguna_id'],
            'nama_pengguna'     => (string) $r['nama_pengguna'],
            'status'            => (string) $r['status'],
            'catatan'           => $r['catatan'],
            'dibuat_pada'       => (string) $r['dibuat_pada'],
            'diselesaikan_pada' => $r['diselesaikan_pada'],
            'jumlah_item'       => (int) $r['jumlah_item'],
            'jumlah_terisi'     => (int) $r['jumlah_terisi'],
            'jumlah_selisih'    => (int) $r['jumlah_selisih'],
        ], $stmt->fetchAll());
    }

    /**
     * Detail lengkap satu sesi stok opname beserta seluruh baris detail bahan bakunya.
     */
    public static function detail(int $opnameId): ?array
    {
        if ($opnameId <= 0) {
            return null;
        }

        $db = db();
        $stmtHeader = $db->prepare("
            SELECT o.id,
                   o.tanggal_opname,
                   o.pengguna_id,
                   u.nama AS nama_pengguna,
                   o.status,
                   o.catatan,
                   o.dibuat_pada,
                   o.diselesaikan_pada
              FROM stok_opname o
              JOIN pengguna u ON u.id = o.pengguna_id
             WHERE o.id = ?
        ");
        $stmtHeader->execute([$opnameId]);
        $h = $stmtHeader->fetch();
        if (!$h) {
            return null;
        }

        $stmtItems = $db->prepare("
            SELECT d.id,
                   d.stok_opname_id,
                   d.bahan_baku_id,
                   b.nama_bahan,
                   b.satuan,
                   d.stok_sistem,
                   d.stok_fisik,
                   d.selisih,
                   d.keterangan
              FROM detail_stok_opname d
              JOIN bahan_baku b ON b.id = d.bahan_baku_id
             WHERE d.stok_opname_id = ?
             ORDER BY b.nama_bahan ASC, d.id ASC
        ");
        $stmtItems->execute([$opnameId]);

        $items = array_map(static fn (array $r): array => [
            'id'             => (int) $r['id'],
            'stok_opname_id' => (int) $r['stok_opname_id'],
            'bahan_baku_id'  => (int) $r['bahan_baku_id'],
            'nama_bahan'     => (string) $r['nama_bahan'],
            'satuan'         => (string) $r['satuan'],
            'stok_sistem'    => round((float) $r['stok_sistem'], 2),
            'stok_fisik'     => $r['stok_fisik'] !== null ? round((float) $r['stok_fisik'], 2) : null,
            'selisih'        => $r['selisih'] !== null ? round((float) $r['selisih'], 2) : null,
            'keterangan'     => $r['keterangan'],
        ], $stmtItems->fetchAll());

        return [
            'id'                => (int) $h['id'],
            'tanggal_opname'    => (string) $h['tanggal_opname'],
            'pengguna_id'       => (int) $h['pengguna_id'],
            'nama_pengguna'     => (string) $h['nama_pengguna'],
            'status'            => (string) $h['status'],
            'catatan'           => $h['catatan'],
            'dibuat_pada'       => (string) $h['dibuat_pada'],
            'diselesaikan_pada' => $h['diselesaikan_pada'],
            'items'             => $items,
        ];
    }

    /**
     * Mengambil sesi stok opname yang masih berstatus draft.
     */
    public static function draftAktif(): ?array
    {
        $stmt = db()->query("
            SELECT id
            FROM stok_opname
            WHERE status = 'draft'
            ORDER BY id DESC
            LIMIT 1
        ");

        $id = $stmt->fetchColumn();

        return $id !== false
            ? self::detail((int) $id)
            : null;
    }

    /**
     * Membuat sesi draft dan snapshot seluruh bahan baku aktif.
     * Hanya satu sesi draft yang dapat aktif pada satu waktu.
     */
    public static function buatDraft(
        int $penggunaId,
        ?string $catatan = null,
        ?string $tanggal = null
    ): int {
        if ($penggunaId <= 0) {
            throw new InvalidArgumentException(
                'ID pengguna pelaksana stok opname tidak valid.'
            );
        }

        $catatan = self::validasiTeks(
            $catatan,
            self::MAKS_CATATAN,
            'Catatan'
        );

        if ($tanggal !== null && trim($tanggal) !== '') {
            $tanggal = trim($tanggal);

            $dt = DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $tanggal
            );

            if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
                throw new InvalidArgumentException(
                    'Format tanggal opname harus Y-m-d.'
                );
            }

            $tanggalVal = $dt->format('Y-m-d');
        } else {
            $tanggalVal = date('Y-m-d');
        }

        if ($tanggalVal > date('Y-m-d')) {
            throw new InvalidArgumentException(
                'Tanggal opname tidak boleh melebihi hari ini.'
            );
        }

        $db = db();
        $ownTx = !$db->inTransaction();

        if ($ownTx) {
            $db->beginTransaction();
        }

        try {
            // Mencegah pembuatan draft secara bersamaan.
            $stmtLock = $db->prepare(
                'SELECT pg_advisory_xact_lock(CAST(? AS bigint))'
            );

            $stmtLock->execute([self::LOCK_DRAFT]);
            $stmtLock->closeCursor();

            $stmtDraft = $db->query("
                SELECT id
                FROM stok_opname
                WHERE status = 'draft'
                LIMIT 1
            ");

            if ($stmtDraft->fetchColumn() !== false) {
                throw new DomainException(
                    'Masih terdapat sesi stok opname berstatus draft.'
                );
            }

            $stmtHdr = $db->prepare("
                INSERT INTO stok_opname
                    (tanggal_opname, pengguna_id, status, catatan)
                VALUES (?, ?, 'draft', ?)
                RETURNING id
            ");

            $stmtHdr->execute([
                $tanggalVal,
                $penggunaId,
                $catatan,
            ]);

            $opnameId = (int) $stmtHdr->fetchColumn();

            $stmtItems = $db->prepare("
                INSERT INTO detail_stok_opname
                    (stok_opname_id, bahan_baku_id, stok_sistem)
                SELECT ?, id, stok
                FROM bahan_baku
                WHERE aktif = TRUE
                ORDER BY id ASC
            ");

            $stmtItems->execute([$opnameId]);

            if ($stmtItems->rowCount() === 0) {
                throw new DomainException(
                    'Tidak terdapat bahan baku aktif untuk stok opname.'
                );
            }

            if ($ownTx) {
                $db->commit();
            }

            return $opnameId;
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Menyimpan hasil hitung fisik dan catatan sesi draft.
     *
     * Penyimpanan dapat dilakukan secara bertahap.
     * Stok fisik null berarti bahan belum dihitung.
     */
    public static function simpanHitungFisik(
        int $opnameId,
        array $entries,
        ?string $catatan = null,
        bool $ubahCatatan = false
    ): array {
        if ($opnameId <= 0) {
            throw new InvalidArgumentException(
                'ID stok opname tidak valid.'
            );
        }

        if ($entries === [] && !$ubahCatatan) {
            throw new InvalidArgumentException(
                'Daftar hitung fisik tidak boleh kosong.'
            );
        }

        $entries = self::normalisasiHitungFisik($entries);

        if ($ubahCatatan) {
            $catatan = self::validasiTeks(
                $catatan,
                self::MAKS_CATATAN,
                'Catatan'
            );
        }

        $db = db();
        $ownTx = !$db->inTransaction();

        if ($ownTx) {
            $db->beginTransaction();
        }

        try {
            $stmtLock = $db->prepare("
                SELECT id, status
                FROM stok_opname
                WHERE id = ?
                FOR UPDATE
            ");

            $stmtLock->execute([$opnameId]);
            $hdr = $stmtLock->fetch();

            if (!$hdr) {
                throw new RuntimeException(
                    'Sesi stok opname tidak ditemukan.'
                );
            }

            if ((string) $hdr['status'] !== 'draft') {
                throw new DomainException(
                    'Hanya stok opname berstatus draft yang dapat diubah.'
                );
            }

            $stmtUpd = $db->prepare("
                UPDATE detail_stok_opname
                SET stok_fisik = ?,
                    selisih = ROUND((?::numeric - stok_sistem), 2),
                    keterangan = ?
                WHERE stok_opname_id = ?
                AND bahan_baku_id = ?
            ");

            foreach ($entries as $entry) {
                $bahanId = $entry['bahan_baku_id'];

                $fisikStr = $entry['stok_fisik'] !== null
                    ? number_format(
                        $entry['stok_fisik'],
                        2,
                        '.',
                        ''
                    )
                    : null;

                $stmtUpd->execute([
                    $fisikStr,
                    $fisikStr,
                    $entry['keterangan'],
                    $opnameId,
                    $bahanId,
                ]);

                if ($stmtUpd->rowCount() === 0) {
                    throw new InvalidArgumentException(
                        "Bahan #{$bahanId} tidak terdaftar pada sesi opname ini."
                    );
                }
            }

            if ($ubahCatatan) {
                $stmtCatatan = $db->prepare("
                    UPDATE stok_opname
                    SET catatan = ?
                    WHERE id = ?
                ");

                $stmtCatatan->execute([
                    $catatan,
                    $opnameId,
                ]);
            }

            $hasil = self::detail($opnameId) ?? [];

            if ($ownTx) {
                $db->commit();
            }

            return $hasil;
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Batalkan sesi draft stok opname tanpa mengubah stok bahan baku.
     */
    public static function batalkan(int $opnameId): bool
    {
        if ($opnameId <= 0) {
            return false;
        }
        $stmt = db()->prepare("
            UPDATE stok_opname
               SET status = 'batal'
             WHERE id = ?
               AND status = 'draft'
        ");
        $stmt->execute([$opnameId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Finalisasi stok opname (prosedur pasca-closed order 21.30 WIB):
     * menyetel bahan_baku.stok = stok_fisik dan mencatat mutasi 'opname' untuk bahan berselisih.
     *
     * @return array{opname_id:int, status:string, total_item:int, item_disesuaikan:int}
     */
    public static function selesaikan(int $opnameId, int $penggunaId): array
    {
        if ($opnameId <= 0 || $penggunaId <= 0) {
            throw new InvalidArgumentException('ID stok opname dan ID pengguna harus valid.');
        }

        $db    = db();
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }

        try {
            $stmtLockHdr = $db->prepare('SELECT id, status FROM stok_opname WHERE id = ? FOR UPDATE');
            $stmtLockHdr->execute([$opnameId]);
            $hdr = $stmtLockHdr->fetch();
            if (!$hdr) {
                throw new RuntimeException('Sesi stok opname tidak ditemukan.');
            }
            if ((string) $hdr['status'] !== 'draft') {
                throw new DomainException('Sesi stok opname ini sudah difinalisasi atau dibatalkan.');
            }

            // Ambil terurut berdasarkan bahan_baku_id agar lock baris bahan_baku bebas deadlock
            $stmtItems = $db->prepare("
                SELECT d.id, d.bahan_baku_id, d.stok_sistem, d.stok_fisik, d.keterangan
                  FROM detail_stok_opname d
                 WHERE d.stok_opname_id = ?
                 ORDER BY d.bahan_baku_id ASC
            ");
            $stmtItems->execute([$opnameId]);
            $items = $stmtItems->fetchAll();

            if ($items === []) {
                throw new InvalidArgumentException('Sesi stok opname tidak memiliki item bahan.');
            }

            foreach ($items as $item) {
                if ($item['stok_fisik'] === null) {
                    throw new InvalidArgumentException('Semua bahan pada sesi stok opname harus sudah diisi stok fisiknya sebelum difinalisasi.');
                }
            }

            $stmtLockBahan = $db->prepare('SELECT id, stok FROM bahan_baku WHERE id = ? FOR UPDATE');
            $stmtUpdBahan  = $db->prepare('UPDATE bahan_baku SET stok = ? WHERE id = ?');
            $stmtUpdDetail = $db->prepare('UPDATE detail_stok_opname SET stok_sistem = ?, selisih = ? WHERE id = ?');
            $stmtMutasi    = $db->prepare("
                INSERT INTO mutasi_stok_bahan
                    (bahan_baku_id, jenis, perubahan, stok_sebelum, stok_sesudah, stok_opname_id, pengguna_id, catatan)
                VALUES (?, 'opname', ?, ?, ?, ?, ?, ?)
            ");

            $disesuaikan = 0;
            foreach ($items as $item) {
                $bahanId   = (int) $item['bahan_baku_id'];
                $stokFisik = round((float) $item['stok_fisik'], 2);

                $stmtLockBahan->execute([$bahanId]);
                $bahanRow = $stmtLockBahan->fetch();
                if (!$bahanRow) {
                    throw new DomainException(
                        "Bahan #{$bahanId} tidak ditemukan saat finalisasi."
                    );
                }

                $stokSebelum = round((float) $bahanRow['stok'], 2);
                $stokSnapshot = round((float) $item['stok_sistem'], 2);

                // Tolak finalisasi apabila stok berubah sejak draft dibuat.
                if (
                    (int) round($stokSebelum * 100)
                    !== (int) round($stokSnapshot * 100)
                ) {
                    throw new DomainException(
                        "Stok bahan #{$bahanId} telah berubah sejak draft dibuat. "
                        . 'Batalkan sesi dan lakukan penghitungan ulang.'
                    );
                }

                $selisih = round($stokFisik - $stokSebelum, 2);

                $stmtUpdDetail->execute([
                    number_format($stokSebelum, 2, '.', ''),
                    number_format($selisih, 2, '.', ''),
                    (int) $item['id'],
                ]);

                if ((int) round($stokFisik * 100) !== (int) round($stokSebelum * 100)) {
                    $stmtUpdBahan->execute([number_format($stokFisik, 2, '.', ''), $bahanId]);
                    $catatanMutasi = $item['keterangan'] !== null && trim((string) $item['keterangan']) !== ''
                        ? trim((string) $item['keterangan'])
                        : 'Penyesuaian stok opname pasca-closed order ' . self::JAM_CLOSED_ORDER;

                    $stmtMutasi->execute([
                        $bahanId,
                        number_format($selisih, 2, '.', ''),
                        number_format($stokSebelum, 2, '.', ''),
                        number_format($stokFisik, 2, '.', ''),
                        $opnameId,
                        $penggunaId,
                        text_cut($catatanMutasi, 255),
                    ]);
                    $disesuaikan++;
                }
            }

            $db->prepare("
                UPDATE stok_opname
                   SET status = 'selesai',
                       diselesaikan_pada = CURRENT_TIMESTAMP
                 WHERE id = ?
            ")->execute([$opnameId]);

            if ($ownTx) {
                $db->commit();
            }

            return [
                'opname_id'        => $opnameId,
                'status'           => 'selesai',
                'total_item'       => count($items),
                'item_disesuaikan' => $disesuaikan,
            ];
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Memvalidasi dan menormalisasi daftar hitung fisik.
     */
    private static function normalisasiHitungFisik(
        array $entries
    ): array {
        $hasil = [];
        $seen = [];

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                throw new InvalidArgumentException(
                    'Format entri hitung fisik tidak valid.'
                );
            }

            $id = $entry['bahan_baku_id'] ?? null;

            if (!is_int($id) && !is_string($id)) {
                throw new InvalidArgumentException(
                    'ID bahan baku wajib valid.'
                );
            }

            $bahanId = filter_var(
                $id,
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

            if (isset($seen[$bahanId])) {
                throw new InvalidArgumentException(
                    "Bahan #{$bahanId} tidak boleh duplikat."
                );
            }

            if (!array_key_exists('stok_fisik', $entry)) {
                throw new InvalidArgumentException(
                    'Field stok_fisik wajib tersedia.'
                );
            }

            $stokFisik = $entry['stok_fisik'];

            if ($stokFisik !== null) {
                if (
                    !is_int($stokFisik)
                    && !is_float($stokFisik)
                    && !(
                        is_string($stokFisik)
                        && is_numeric($stokFisik)
                    )
                ) {
                    throw new InvalidArgumentException(
                        'Stok fisik harus berupa angka atau null.'
                    );
                }

                $stokFisik = (float) $stokFisik;

                if (
                    !is_finite($stokFisik)
                    || $stokFisik < 0
                    || $stokFisik > self::MAKS_STOK
                ) {
                    throw new InvalidArgumentException(
                        'Nilai stok fisik berada di luar batas valid.'
                    );
                }

                if (
                    abs($stokFisik - round($stokFisik, 2))
                    > 0.000000001
                ) {
                    throw new InvalidArgumentException(
                        'Stok fisik maksimal dua angka desimal.'
                    );
                }

                $stokFisik = round($stokFisik, 2);
            }

            $keterangan = self::validasiTeks(
                $entry['keterangan'] ?? null,
                self::MAKS_KETERANGAN,
                'Keterangan'
            );

            $seen[$bahanId] = true;

            $hasil[] = [
                'bahan_baku_id' => $bahanId,
                'stok_fisik' => $stokFisik,
                'keterangan' => $keterangan,
            ];
        }

        return $hasil;
    }

    /**
     * Memvalidasi teks opsional tanpa pemotongan otomatis.
     */
    private static function validasiTeks(
        $nilai,
        int $maksPanjang,
        string $label
    ): ?string {
        if ($nilai === null) {
            return null;
        }

        if (!is_string($nilai)) {
            throw new InvalidArgumentException(
                "{$label} harus berupa teks."
            );
        }

        if (strpos($nilai, "\0") !== false) {
            throw new InvalidArgumentException(
                "{$label} mengandung karakter tidak valid."
            );
        }

        $nilai = trim($nilai);

        if ($nilai === '') {
            return null;
        }

        $panjang = function_exists('mb_strlen')
            ? mb_strlen($nilai, 'UTF-8')
            : strlen($nilai);

        if ($panjang > $maksPanjang) {
            throw new InvalidArgumentException(
                "{$label} maksimal {$maksPanjang} karakter."
            );
        }

        return $nilai;
    }
}
