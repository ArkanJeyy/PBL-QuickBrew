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
     * Buat sesi draft stok opname baru dan snapshot seluruh bahan_baku aktif ke detail_stok_opname.
     */
    public static function buatDraft(int $penggunaId, ?string $catatan = null, ?string $tanggal = null): int
    {
        if ($penggunaId <= 0) {
            throw new InvalidArgumentException('ID pengguna pelaksana stok opname tidak valid.');
        }
        if ($tanggal !== null && trim($tanggal) !== '') {
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', trim($tanggal));
            if (!$dt || $dt->format('Y-m-d') !== trim($tanggal)) {
                throw new InvalidArgumentException('Format tanggal opname harus Y-m-d.');
            }
            $tanggalVal = $dt->format('Y-m-d');
        } else {
            $tanggalVal = date('Y-m-d');
        }

        $db    = db();
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }

        try {
            $stmtHdr = $db->prepare("
                INSERT INTO stok_opname (tanggal_opname, pengguna_id, status, catatan)
                VALUES (?, ?, 'draft', ?)
                RETURNING id
            ");
            $stmtHdr->execute([
                $tanggalVal,
                $penggunaId,
                $catatan !== null && trim($catatan) !== '' ? trim($catatan) : null,
            ]);
            $opnameId = (int) $stmtHdr->fetchColumn();

            $db->prepare("
                INSERT INTO detail_stok_opname (stok_opname_id, bahan_baku_id, stok_sistem)
                SELECT ?, id, stok
                  FROM bahan_baku
                 WHERE aktif = TRUE
                 ORDER BY id ASC
            ")->execute([$opnameId]);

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
     * Simpan hasil hitung fisik sementara pada draft stok opname.
     *
     * @param  array<int, array{bahan_baku_id:int|string, stok_fisik:int|float|string, keterangan?:?string}> $entries
     * @return array<string, mixed>
     */
    public static function simpanHitungFisik(int $opnameId, array $entries): array
    {
        if ($opnameId <= 0) {
            throw new InvalidArgumentException('ID stok opname tidak valid.');
        }
        if ($entries === []) {
            throw new InvalidArgumentException('Daftar hitung fisik tidak boleh kosong.');
        }

        $db    = db();
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }

        try {
            $stmtLock = $db->prepare('SELECT id, status FROM stok_opname WHERE id = ? FOR UPDATE');
            $stmtLock->execute([$opnameId]);
            $hdr = $stmtLock->fetch();
            if (!$hdr) {
                throw new RuntimeException('Sesi stok opname tidak ditemukan.');
            }
            if ((string) $hdr['status'] !== 'draft') {
                throw new InvalidArgumentException('Hanya stok opname berstatus draft yang dapat diubah.');
            }

            $stmtUpd = $db->prepare("
                UPDATE detail_stok_opname
                   SET stok_fisik = ?,
                       selisih    = ROUND((?::numeric - stok_sistem), 2),
                       keterangan = ?
                 WHERE stok_opname_id = ?
                   AND bahan_baku_id = ?
            ");

            foreach ($entries as $entry) {
                if (!is_array($entry)) {
                    throw new InvalidArgumentException('Format entri hitung fisik tidak valid.');
                }
                $bahanId   = (int) ($entry['bahan_baku_id'] ?? 0);
                $stokFisik = round((float) ($entry['stok_fisik'] ?? -1), 2);
                $ket       = isset($entry['keterangan']) && trim((string) $entry['keterangan']) !== ''
                    ? text_cut(trim((string) $entry['keterangan']), 255)
                    : null;

                if ($bahanId <= 0) {
                    throw new InvalidArgumentException('ID bahan baku wajib valid.');
                }
                if ((int) round($stokFisik * 100) < 0) {
                    throw new InvalidArgumentException('Stok fisik tidak boleh kurang dari 0.');
                }

                $fisikStr = number_format($stokFisik, 2, '.', '');
                $stmtUpd->execute([$fisikStr, $fisikStr, $ket, $opnameId, $bahanId]);
                if ($stmtUpd->rowCount() === 0) {
                    throw new InvalidArgumentException("Bahan #{$bahanId} tidak terdaftar pada sesi opname ini.");
                }
            }

            if ($ownTx) {
                $db->commit();
            }

            return self::detail($opnameId) ?? [];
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
                throw new InvalidArgumentException('Sesi stok opname ini sudah difinalisasi atau dibatalkan.');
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
                    continue;
                }

                $stokSebelum = round((float) $bahanRow['stok'], 2);
                $selisih     = round($stokFisik - $stokSebelum, 2);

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
}
