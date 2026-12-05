<?php
/**
 * Model bahan baku mentah & audit mutasi stok (tabel: bahan_baku, mutasi_stok_bahan).
 */
final class BahanBakuModel
{
    public const JENIS_MUTASI = [
        'masuk',
        'keluar_penjualan',
        'opname',
        'koreksi',
        'rusak',
    ];

    public const BATAS_RESTOK_HARIAN = [
        'gram'   => 5000.00,
        'ml'     => 5000.00,
        'pcs'    => 200.00,
        'loyang' => 10.00,
    ];

    public static function batasRestokHarian(string $satuan): float
    {
        $satuan = strtolower(trim($satuan));

        if (!array_key_exists($satuan, self::BATAS_RESTOK_HARIAN)) {
            throw new InvalidArgumentException(
                'Satuan bahan baku harus gram, ml, pcs, atau loyang.'
            );
        }

        return self::BATAS_RESTOK_HARIAN[$satuan];
    }

    /**
     * Hitung total penambahan stok bahan baku pada hari ini (WIB).
     * Stok awal bahan baru juga termasuk dalam perhitungan.
     */
    public static function totalRestokHariIni(int $bahanId): float
    {
        if ($bahanId <= 0) {
            throw new InvalidArgumentException(
                'ID bahan baku tidak valid.'
            );
        }

        $stmt = db()->prepare("
            SELECT COALESCE(SUM(perubahan), 0)
            FROM mutasi_stok_bahan
            WHERE bahan_baku_id = ?
            AND jenis = 'masuk'
            AND perubahan > 0
            AND waktu >= CURRENT_DATE
            AND waktu < CURRENT_DATE + INTERVAL '1 day'
        ");

        $stmt->execute([$bahanId]);

        return round((float) $stmt->fetchColumn(), 2);
    }

    /**
     * Hitung status ketersediaan bahan baku: 'habis' | 'menipis' | 'tersedia'.
     */
    public static function hitungStatus(float $stok, float $stokMinimum, bool $aktif = true): string
    {
        if (!$aktif || (int) round($stok * 100) <= 0) {
            return 'habis';
        }
        if ((int) round($stok * 100) <= (int) round($stokMinimum * 100)) {
            return 'menipis';
        }
        return 'tersedia';
    }

    /**
     * Petakan satu baris hasil query bahan_baku ke tipe PHP yang konsisten.
     *
     * @return array{
     *   id:int,
     *   nama_bahan:string,
     *   satuan:string,
     *   stok:float,
     *   stok_minimum:float,
     *   aktif:bool,
     *   status:string,
     *   diperbarui_pada:string,
     *   batas_restok_harian?:float,
     *   restok_hari_ini?:float,
     *   sisa_restok_harian?:float
     * }
     */
    private static function mapRow(array $row): array
    {
        $stok    = round((float) $row['stok'], 2);
        $stokMin = round((float) $row['stok_minimum'], 2);
        $aktif   = (bool) $row['aktif'];

        $hasil = [
            'id'              => (int) $row['id'],
            'nama_bahan'      => (string) $row['nama_bahan'],
            'satuan'          => (string) $row['satuan'],
            'stok'            => $stok,
            'stok_minimum'    => $stokMin,
            'aktif'           => $aktif,
            'status'          => self::hitungStatus($stok, $stokMin, $aktif),
            'diperbarui_pada' => (string) ($row['diperbarui_pada'] ?? ''),
        ];

        // Tambahkan informasi kuota jika tersedia dari query.
        if (array_key_exists('restok_hari_ini', $row)) {
            $batasRestok = self::batasRestokHarian($hasil['satuan']);
            $restokHariIni = round((float) $row['restok_hari_ini'], 2);

            $hasil['batas_restok_harian'] = $batasRestok;
            $hasil['restok_hari_ini'] = $restokHariIni;
            $hasil['sisa_restok_harian'] = max(
                0,
                round($batasRestok - $restokHariIni, 2)
            );
        }

        return $hasil;
    }

    /**
     * Daftar seluruh bahan baku, diurutkan berdasarkan nama_bahan.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(bool $hanyaAktif = false): array
    {
        $where = $hanyaAktif ? 'WHERE b.aktif = TRUE' : '';

        $rows = db()->query(
            "SELECT b.id,
                    b.nama_bahan,
                    b.satuan,
                    b.stok,
                    b.stok_minimum,
                    b.aktif,
                    b.diperbarui_pada,
                    COALESCE(m.total_restok, 0) AS restok_hari_ini
            FROM bahan_baku b
            LEFT JOIN (
                SELECT bahan_baku_id,
                        SUM(perubahan) AS total_restok
                    FROM mutasi_stok_bahan
                    WHERE jenis = 'masuk'
                    AND perubahan > 0
                    AND waktu >= CURRENT_DATE
                    AND waktu < CURRENT_DATE + INTERVAL '1 day'
                    GROUP BY bahan_baku_id
            ) m ON m.bahan_baku_id = b.id
            {$where}
            ORDER BY b.nama_bahan ASC, b.id ASC"
        )->fetchAll();

        return array_map([self::class, 'mapRow'], $rows);
    }

    /**
     * Ambil satu bahan baku berdasarkan ID; null bila tidak ditemukan.
     */
    public static function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $stmt = db()->prepare(
            "SELECT b.id,
                    b.nama_bahan,
                    b.satuan,
                    b.stok,
                    b.stok_minimum,
                    b.aktif,
                    b.diperbarui_pada,
                    (
                        SELECT COALESCE(SUM(m.perubahan), 0)
                        FROM mutasi_stok_bahan m
                        WHERE m.bahan_baku_id = b.id
                        AND m.jenis = 'masuk'
                        AND m.perubahan > 0
                        AND m.waktu >= CURRENT_DATE
                        AND m.waktu < CURRENT_DATE + INTERVAL '1 day'
                    ) AS restok_hari_ini
            FROM bahan_baku b
            WHERE b.id = ?"
        );

        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ? self::mapRow($row) : null;
    }
    /**
     * Ambil beberapa bahan baku sekaligus dalam satu query (key = id).
     *
     * @param  int[] $ids
     * @return array<int, array<string, mixed>>
     */
    public static function findByIds(array $ids): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
        if ($cleanIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
        $stmt = db()->prepare(
            "SELECT id, nama_bahan, satuan, stok, stok_minimum, aktif, diperbarui_pada
               FROM bahan_baku
              WHERE id IN ({$placeholders})
              ORDER BY id ASC"
        );
        $stmt->execute($cleanIds);

        $hasil = [];
        foreach ($stmt->fetchAll() as $row) {
            $mapped = self::mapRow($row);
            $hasil[$mapped['id']] = $mapped;
        }
        return $hasil;
    }

    /**
     * Tambah master bahan baku baru (stok awal > 0 dicatat di mutasi_stok_bahan jenis 'masuk').
     */
    public static function create(array $data, ?int $penggunaId = null): int
    {
        $nama    = trim((string) ($data['nama_bahan'] ?? ''));
        $satuan  = strtolower(trim((string) ($data['satuan'] ?? '')));
        $stok    = round((float) ($data['stok'] ?? 0), 2);
        $stokMin = round((float) ($data['stok_minimum'] ?? 0), 2);
        $aktif   = array_key_exists('aktif', $data) ? (bool) $data['aktif'] : true;

        if ($nama === '' || text_length($nama) > 120) {
            throw new InvalidArgumentException('Nama bahan baku wajib diisi (maksimal 120 karakter).');
        }
        if ($satuan === '' || text_length($satuan) > 20) {
            throw new InvalidArgumentException('Satuan bahan baku wajib diisi (maksimal 20 karakter).');
        }
        if ($stok < 0 || $stokMin < 0) {
            throw new InvalidArgumentException('Stok dan stok minimum tidak boleh bernilai negatif.');
        }

        $batasRestok = self::batasRestokHarian($satuan);

        if ($stok > $batasRestok) {
            throw new InvalidArgumentException(sprintf(
                'Stok awal tidak boleh melebihi batas restok harian %.2f %s.',
                $batasRestok,
                $satuan
            ));
        }

        $db    = db();
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }

        try {
            $stmt = $db->prepare(
                "INSERT INTO bahan_baku (nama_bahan, satuan, stok, stok_minimum, aktif)
                 VALUES (?, ?, ?, ?, ?)
                 RETURNING id"
            );
            $stmt->execute([$nama, $satuan, number_format($stok, 2, '.', ''), number_format($stokMin, 2, '.', ''), $aktif ? 1 : 0]);
            $id = (int) $stmt->fetchColumn();

            if ((int) round($stok * 100) > 0) {
                $db->prepare(
                    "INSERT INTO mutasi_stok_bahan
                        (bahan_baku_id, jenis, perubahan, stok_sebelum, stok_sesudah, pengguna_id, catatan)
                     VALUES (?, 'masuk', ?, 0.00, ?, ?, ?)"
                )->execute([
                    $id,
                    number_format($stok, 2, '.', ''),
                    number_format($stok, 2, '.', ''),
                    $penggunaId,
                    'Stok awal master bahan baku',
                ]);
            }

            if ($ownTx) {
                $db->commit();
            }
            return $id;
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Perbarui metadata bahan baku (nama, satuan, stok_minimum, aktif).
     * Perubahan angka stok dilakukan lewat restok(), koreksi(), atau StokOpnameModel::selesaikan().
     */
    public static function update(int $id, array $data): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID bahan baku tidak valid.');
        }

        $saatIni = self::find($id);
        if (!$saatIni) {
            return false;
        }

        $nama    = array_key_exists('nama_bahan', $data) ? trim((string) $data['nama_bahan']) : $saatIni['nama_bahan'];
        $satuan = array_key_exists('satuan', $data)
            ? strtolower(trim((string) $data['satuan']))
            : $saatIni['satuan'];

        self::batasRestokHarian($satuan);

        if ($satuan !== $saatIni['satuan']) {
            throw new InvalidArgumentException(
                'Satuan bahan baku yang sudah terdaftar tidak dapat diubah.'
            );
        }
        $stokMin = array_key_exists('stok_minimum', $data) ? round((float) $data['stok_minimum'], 2) : $saatIni['stok_minimum'];
        $aktif   = array_key_exists('aktif', $data) ? (bool) $data['aktif'] : $saatIni['aktif'];

        if ($nama === '' || text_length($nama) > 120) {
            throw new InvalidArgumentException('Nama bahan baku wajib diisi (maksimal 120 karakter).');
        }
        if ($satuan === '' || text_length($satuan) > 20) {
            throw new InvalidArgumentException('Satuan bahan baku wajib diisi (maksimal 20 karakter).');
        }
        if ($stokMin < 0) {
            throw new InvalidArgumentException('Stok minimum tidak boleh negatif.');
        }

        $stmt = db()->prepare(
            "UPDATE bahan_baku
                SET nama_bahan = ?, satuan = ?, stok_minimum = ?, aktif = ?
              WHERE id = ?"
        );
        $stmt->execute([$nama, $satuan, number_format($stokMin, 2, '.', ''), $aktif ? 1 : 0, $id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Tambah stok bahan baku masuk secara atomik dan catat mutasi jenis 'masuk'.
     *
     * @return array<string, mixed> Data bahan baku terbaru
     */
    public static function restok(
        int $bahanId,
        float $jumlahTambah,
        ?int $penggunaId = null,
        ?string $catatan = null
    ): array {
        $jumlahTambah = round($jumlahTambah, 2);
        if ((int) round($jumlahTambah * 100) <= 0) {
            throw new InvalidArgumentException('Jumlah penambahan restok harus lebih besar dari 0.');
        }

        return self::terapkanMutasi(
            $bahanId,
            $jumlahTambah,
            'masuk',
            $penggunaId,
            $catatan ?? 'Restok bahan masuk'
        );
    }

    /**
     * Koreksi manual / catat bahan rusak secara atomik (menjaga stok >= 0).
     *
     * @return array<string, mixed> Data bahan baku terbaru
     */
    public static function koreksi(
        int $bahanId,
        float $perubahan,
        string $jenis = 'koreksi',
        ?int $penggunaId = null,
        ?string $catatan = null
    ): array {
        if (!in_array($jenis, ['koreksi', 'rusak'], true)) {
            throw new InvalidArgumentException('Jenis koreksi hanya boleh "koreksi" atau "rusak".');
        }

        $delta = round($perubahan, 2);
        if ($jenis === 'rusak' && $delta > 0) {
            $delta = -$delta;
        }
        if ((int) round($delta * 100) === 0) {
            throw new InvalidArgumentException('Nilai perubahan stok tidak boleh 0.');
        }

        return self::terapkanMutasi($bahanId, $delta, $jenis, $penggunaId, $catatan);
    }

    /**
     * Eksekutor transaksi pengubah stok + pencatatan mutasi_stok_bahan.
     *
     * @return array<string, mixed>
     */
    private static function terapkanMutasi(
        int $bahanId,
        float $delta,
        string $jenis,
        ?int $penggunaId,
        ?string $catatan
    ): array {
        if ($bahanId <= 0) {
            throw new InvalidArgumentException('ID bahan baku tidak valid.');
        }

        $db    = db();
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }

        try {
            $stmtLock = $db->prepare("SELECT * FROM bahan_baku WHERE id = ? FOR UPDATE");
            $stmtLock->execute([$bahanId]);
            $row = $stmtLock->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                throw new RuntimeException('Bahan baku tidak ditemukan.');
            }

            // Validasi batas restok harian.
            if ($jenis === 'masuk') {
                $satuan = (string) $row['satuan'];
                $batasRestok = self::batasRestokHarian($satuan);
                $restokHariIni = self::totalRestokHariIni($bahanId);

                $sisaRestok = max(
                    0,
                    round($batasRestok - $restokHariIni, 2)
                );

                if ((int) round($delta * 100) > (int) round($sisaRestok * 100)) {
                    throw new InvalidArgumentException(sprintf(
                        'Restok melebihi batas harian. Batas: %.2f %s, '
                        . 'restok hari ini: %.2f %s, sisa kuota: %.2f %s.',
                        $batasRestok,
                        $satuan,
                        $restokHariIni,
                        $satuan,
                        $sisaRestok,
                        $satuan
                    ));
                }
            }

            $stokSebelum = round((float) $row['stok'], 2);
            $stokSesudah = round($stokSebelum + $delta, 2);
            if ((int) round($stokSesudah * 100) < 0) {
                throw new InvalidArgumentException(sprintf(
                    'Stok %s tidak mencukupi (tersedia %.2f %s).',
                    (string) $row['nama_bahan'],
                    $stokSebelum,
                    (string) $row['satuan']
                ));
            }

            $db->prepare("UPDATE bahan_baku SET stok = ? WHERE id = ?")
               ->execute([number_format($stokSesudah, 2, '.', ''), $bahanId]);

            $catatanCut = $catatan !== null && trim($catatan) !== '' ? text_cut(trim($catatan), 255) : null;
            $db->prepare(
                "INSERT INTO mutasi_stok_bahan
                    (bahan_baku_id, jenis, perubahan, stok_sebelum, stok_sesudah, pengguna_id, catatan)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $bahanId,
                $jenis,
                number_format($delta, 2, '.', ''),
                number_format($stokSebelum, 2, '.', ''),
                number_format($stokSesudah, 2, '.', ''),
                $penggunaId,
                $catatanCut,
            ]);

            if ($ownTx) {
                $db->commit();
            }

            return self::find($bahanId) ?? self::mapRow($row);
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Ringkasan status seluruh bahan baku untuk kartu statistik halaman Stok Kasir.
     *
     * @return array{total:int, tersedia:int, menipis:int, habis:int}
     */
    public static function ringkasan(): array
    {
        $row = db()->query("
            SELECT COUNT(*)::int AS total,
                   COUNT(*) FILTER (WHERE aktif = FALSE OR stok <= 0)::int AS habis,
                   COUNT(*) FILTER (WHERE aktif = TRUE AND stok > 0 AND stok <= stok_minimum)::int AS menipis,
                   COUNT(*) FILTER (WHERE aktif = TRUE AND stok > stok_minimum)::int AS tersedia
              FROM bahan_baku
        ")->fetch() ?: [];

        return [
            'total'    => (int) ($row['total'] ?? 0),
            'tersedia' => (int) ($row['tersedia'] ?? 0),
            'menipis'  => (int) ($row['menipis'] ?? 0),
            'habis'    => (int) ($row['habis'] ?? 0),
        ];
    }

    /**
     * Riwayat mutasi stok bahan terbaru (opsional filter per bahan_baku_id).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function mutasiTerbaru(?int $bahanId = null, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $where = $bahanId !== null && $bahanId > 0 ? 'WHERE m.bahan_baku_id = :bahan_id' : '';

        $stmt = db()->prepare("
            SELECT m.id,
                   m.bahan_baku_id,
                   b.nama_bahan,
                   b.satuan,
                   m.jenis,
                   m.perubahan,
                   m.stok_sebelum,
                   m.stok_sesudah,
                   m.pemesanan_id,
                   m.stok_opname_id,
                   m.pengguna_id,
                   u.nama AS nama_pengguna,
                   m.catatan,
                   m.waktu
              FROM mutasi_stok_bahan m
              JOIN bahan_baku b ON b.id = m.bahan_baku_id
              LEFT JOIN pengguna u ON u.id = m.pengguna_id
             {$where}
             ORDER BY m.waktu DESC, m.id DESC
             LIMIT :limit
        ");

        if ($bahanId !== null && $bahanId > 0) {
            $stmt->bindValue(':bahan_id', $bahanId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(static fn (array $r): array => [
            'id'             => (int) $r['id'],
            'bahan_baku_id'  => (int) $r['bahan_baku_id'],
            'nama_bahan'     => (string) $r['nama_bahan'],
            'satuan'         => (string) $r['satuan'],
            'jenis'          => (string) $r['jenis'],
            'perubahan'      => round((float) $r['perubahan'], 2),
            'stok_sebelum'   => round((float) $r['stok_sebelum'], 2),
            'stok_sesudah'   => round((float) $r['stok_sesudah'], 2),
            'pemesanan_id'   => $r['pemesanan_id'] !== null ? (int) $r['pemesanan_id'] : null,
            'stok_opname_id' => $r['stok_opname_id'] !== null ? (int) $r['stok_opname_id'] : null,
            'pengguna_id'    => $r['pengguna_id'] !== null ? (int) $r['pengguna_id'] : null,
            'nama_pengguna'  => $r['nama_pengguna'],
            'catatan'        => $r['catatan'],
            'waktu'          => (string) $r['waktu'],
        ], $stmt->fetchAll());
    }
}
