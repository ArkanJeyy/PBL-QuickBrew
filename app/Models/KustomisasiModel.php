<?php

/**
 * Model pengelolaan opsi kustomisasi menu.
 */
final class KustomisasiModel
{
    /**
     * Mengambil seluruh grup beserta opsi kustomisasi.
     */
    public static function all(bool $includeInactive = true): array
    {
        $sql = "
            SELECT
                g.kode AS grup_kode,
                g.label AS grup_label,
                g.layout,
                g.urutan AS grup_urutan,
                o.id,
                o.nilai,
                o.label,
                o.harga_tambahan,
                o.aktif,
                o.urutan
            FROM grup_kustomisasi g
            LEFT JOIN opsi_kustomisasi o
                ON o.grup_kode = g.kode
        ";

        if (!$includeInactive) {
            $sql .= " AND o.aktif = TRUE";
        }

        $sql .= "
            ORDER BY
                g.urutan ASC,
                g.kode ASC,
                o.urutan ASC,
                o.id ASC
        ";

        $rows = db()->query($sql)->fetchAll();
        $groups = [];

        foreach ($rows as $row) {
            $kode = $row['grup_kode'];

            if (!isset($groups[$kode])) {
                $groups[$kode] = [
                    'kode'   => $kode,
                    'label'  => $row['grup_label'],
                    'layout' => $row['layout'],
                    'urutan' => (int) $row['grup_urutan'],
                    'items'  => [],
                ];
            }

            if ($row['id'] !== null) {
                $groups[$kode]['items'][] = self::map($row);
            }
        }

        return array_values($groups);
    }

    /**
     * Mengambil satu opsi berdasarkan ID.
     */
    public static function find(string $id): ?array
    {
        $stmt = db()->prepare("
            SELECT
                id,
                grup_kode,
                nilai,
                label,
                harga_tambahan,
                aktif,
                urutan
            FROM opsi_kustomisasi
            WHERE id = ?
        ");

        $stmt->execute([$id]);

        $row = $stmt->fetch();

        return $row ? self::map($row) : null;
    }

    /**
     * Menghasilkan format konfigurasi yang kompatibel
     * dengan customization-options.php.
     */
    public static function options(
        bool $includeInactive = false
    ): array {
        $groups = self::all($includeInactive);
        $result = [];

        foreach ($groups as $group) {
            $kode = $group['kode'];

            if ($kode === 'addons') {
                $result[$kode] = [
                    'label' => $group['label'],
                    'items' => [],
                ];

                foreach ($group['items'] as $item) {
                    $result[$kode]['items'][] = [
                        'id'    => $item['id'],
                        'label' => $item['label'],
                        'price' => $item['harga_tambahan'],
                    ];
                }

                continue;
            }

            $result[$kode] = [
                'label'   => $group['label'],
                'layout'  => $group['layout'],
                'options' => [],
                'prices'  => [],
            ];

            foreach ($group['items'] as $item) {
                $nilai = $item['nilai'];

                $result[$kode]['options'][] = $nilai;

                if ($item['harga_tambahan'] > 0) {
                    $result[$kode]['prices'][$nilai] =
                        $item['harga_tambahan'];
                }
            }
        }

        return $result;
    }

    /**
     * Memperbarui harga tambahan dan status aktif opsi.
     */
    public static function update(
        string $id,
        array $data
    ): ?array {
        $allowed = ['harga_tambahan', 'aktif'];

        if ($data === []) {
            throw new InvalidArgumentException(
                'Data perubahan tidak boleh kosong.'
            );
        }

        foreach (array_keys($data) as $field) {
            if (!in_array($field, $allowed, true)) {
                throw new InvalidArgumentException(
                    'Field ' . $field . ' tidak dapat diubah.'
                );
            }
        }

        $fields = [];
        $params = [];

        if (array_key_exists('harga_tambahan', $data)) {
            $harga = $data['harga_tambahan'];

            if (
                !is_int($harga)
                || $harga < 0
                || $harga > 2147483647
            ) {
                throw new InvalidArgumentException(
                    'Harga tambahan harus berupa bilangan bulat yang valid.'
                );
            }

            $fields[] = 'harga_tambahan = ?';
            $params[] = $harga;
        }

        if (array_key_exists('aktif', $data)) {
            if (!is_bool($data['aktif'])) {
                throw new InvalidArgumentException(
                    'Status aktif harus berupa boolean.'
                );
            }

            $fields[] = 'aktif = CAST(? AS BOOLEAN)';
            $params[] = $data['aktif'] ? 'true' : 'false';
        }

        $db = db();
        $ownTransaction = !$db->inTransaction();

        if ($ownTransaction) {
            $db->beginTransaction();
        }

        try {
            // Cari grup opsi yang akan diperbarui.
            $current = self::find($id);

            if ($current === null) {
                if ($ownTransaction) {
                    $db->commit();
                }

                return null;
            }

            // Kunci grup agar perubahan opsi dalam grup
            // yang sama tidak saling bertabrakan.
            $lock = $db->prepare("
                SELECT kode
                FROM grup_kustomisasi
                WHERE kode = ?
                FOR UPDATE
            ");

            $lock->execute([$current['grup_kode']]);
            $lock->closeCursor();

            // Baca ulang setelah memperoleh lock.
            $current = self::find($id);

            if ($current === null) {
                if ($ownTransaction) {
                    $db->commit();
                }

                return null;
            }

            // Grup wajib harus memiliki minimal satu opsi aktif.
            if (
                array_key_exists('aktif', $data)
                && $data['aktif'] === false
                && $current['aktif']
                && $current['grup_kode'] !== 'addons'
            ) {
                $count = $db->prepare("
                    SELECT COUNT(*)
                    FROM opsi_kustomisasi
                    WHERE grup_kode = ?
                      AND aktif = TRUE
                ");

                $count->execute([$current['grup_kode']]);

                if ((int) $count->fetchColumn() <= 1) {
                    throw new InvalidArgumentException(
                        'Grup kustomisasi wajib memiliki minimal satu opsi aktif.'
                    );
                }
            }

            $params[] = $id;

            $sql = "
                UPDATE opsi_kustomisasi
                SET " . implode(', ', $fields) . "
                WHERE id = ?
                RETURNING
                    id,
                    grup_kode,
                    nilai,
                    label,
                    harga_tambahan,
                    aktif,
                    urutan
            ";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            $row = $stmt->fetch();
            $stmt->closeCursor();

            if ($ownTransaction) {
                $db->commit();
            }

            return $row ? self::map($row) : null;

        } catch (Throwable $e) {
            if ($ownTransaction && $db->inTransaction()) {
                $db->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Menyeragamkan tipe data hasil query.
     */
    private static function map(array $row): array
    {
        return [
            'id'             => (string) $row['id'],
            'grup_kode'      => (string) $row['grup_kode'],
            'nilai'          => (string) $row['nilai'],
            'label'          => (string) $row['label'],
            'harga_tambahan' => (int) $row['harga_tambahan'],
            'aktif'          => in_array(
                $row['aktif'],
                [true, 1, '1', 't', 'true'],
                true
            ),
            'urutan'         => (int) $row['urutan'],
        ];
    }
}