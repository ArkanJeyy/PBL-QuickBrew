<?php
/**
 * Model titik lokasi kafe & radius geofencing (tabel: lokasi_cafe, PostGIS GEOGRAPHY).
 *
 * Mode environment:
 *   - APP_ENV=development : koordinat & radius dibaca dari tabel `lokasi_cafe` dan dapat diubah Admin.
 *   - APP_ENV=production  : koordinat & radius dikunci dari `config/.env` (CAFE_*); update DB ditolak (403).
 */
final class LokasiCafeModel
{
    public const DEFAULT_NAMA         = 'QuickBrew — Gedung Teknik Sipil Polinema';
    public const DEFAULT_LAT          = -7.943972;
    public const DEFAULT_LNG          = 112.614585;
    public const DEFAULT_RADIUS_METER = 50.0;
    public const MIN_RADIUS_METER     = 5.0;
    public const MAX_RADIUS_METER     = 5000.0;

    /**
     * Cek apakah pengaturan lokasi dikunci oleh .env (mode production).
     * Memakai env() agar perubahan dinamis di pengujian ikut terbaca.
     */
    public static function isLockedByEnv(): bool
    {
        $appEnv = (string) env('APP_ENV', defined('APP_ENV') ? APP_ENV : 'production');
        return strtolower(trim($appEnv)) === 'production';
    }

    /**
     * Ambil konfigurasi lokasi aktif sesuai mode environment saat ini.
     *
     * @return array{
     *   id:int|null,
     *   nama_lokasi:string,
     *   latitude:float,
     *   longitude:float,
     *   radius_meter:float,
     *   source:string,
     *   locked_by_env:bool,
     *   diperbarui_pada:?string
     * }
     */
    public static function aktif(): array
    {
        if (self::isLockedByEnv()) {
            return self::dariEnv();
        }

        $row = db()->query(
            "SELECT id,
                    nama_lokasi,
                    ST_Y(koordinat::geometry) AS latitude,
                    ST_X(koordinat::geometry) AS longitude,
                    radius_meter,
                    diperbarui_pada
               FROM lokasi_cafe
              WHERE aktif = TRUE
              ORDER BY id
              LIMIT 1"
        )->fetch();

        if (!$row) {
            return [
                'id'              => null,
                'nama_lokasi'     => self::DEFAULT_NAMA,
                'latitude'        => self::DEFAULT_LAT,
                'longitude'       => self::DEFAULT_LNG,
                'radius_meter'    => self::DEFAULT_RADIUS_METER,
                'source'          => 'database',
                'locked_by_env'   => false,
                'diperbarui_pada' => null,
            ];
        }

        return [
            'id'              => (int) $row['id'],
            'nama_lokasi'     => (string) $row['nama_lokasi'],
            'latitude'        => (float) $row['latitude'],
            'longitude'       => (float) $row['longitude'],
            'radius_meter'    => (float) $row['radius_meter'],
            'source'          => 'database',
            'locked_by_env'   => false,
            'diperbarui_pada' => $row['diperbarui_pada'] !== null ? (string) $row['diperbarui_pada'] : null,
        ];
    }

    /**
     * Validasi koordinat geografis WGS84 (latitude -90..90, longitude -180..180).
     *
     * @param  mixed $lat
     * @param  mixed $lng
     * @return array{latitude:float, longitude:float}
     * @throws InvalidArgumentException bila nilai kosong, non-numerik, atau di luar rentang bumi
     */
    public static function validasiKoordinat($lat, $lng): array
    {
        if (!is_scalar($lat) || !is_scalar($lng)) {
            throw new InvalidArgumentException('Koordinat latitude dan longitude wajib berupa angka.');
        }

        $latStr = trim((string) $lat);
        $lngStr = trim((string) $lng);
        if ($latStr === '' || $lngStr === '' || !is_numeric($latStr) || !is_numeric($lngStr)) {
            throw new InvalidArgumentException('Koordinat latitude dan longitude harus berupa angka yang valid.');
        }

        $latVal = (float) $latStr;
        $lngVal = (float) $lngStr;
        if (!is_finite($latVal) || !is_finite($lngVal)) {
            throw new InvalidArgumentException('Koordinat tidak boleh bernilai NaN atau Infinity.');
        }
        if ($latVal < -90.0 || $latVal > 90.0) {
            throw new InvalidArgumentException('Latitude harus berada di antara -90 dan 90 derajat.');
        }
        if ($lngVal < -180.0 || $lngVal > 180.0) {
            throw new InvalidArgumentException('Longitude harus berada di antara -180 dan 180 derajat.');
        }

        return [
            'latitude'  => $latVal,
            'longitude' => $lngVal,
        ];
    }

    /**
     * Simpan perubahan titik lokasi kafe di tabel `lokasi_cafe` (hanya mode non-production).
     *
     * @param  array{nama_lokasi?:mixed, latitude?:mixed, longitude?:mixed, radius_meter?:mixed} $data
     * @return array Konfigurasi lokasi terbaru setelah disimpan
     * @throws RuntimeException         kode 403 bila APP_ENV=production (terkunci di .env)
     * @throws InvalidArgumentException bila input nama, koordinat, atau radius tidak valid
     */
    public static function simpan(array $data, ?int $adminId = null): array
    {
        if (self::isLockedByEnv()) {
            throw new RuntimeException(
                'Lokasi kafe dikunci melalui konfigurasi server (.env) pada mode production.',
                403
            );
        }

        $namaRaw = $data['nama_lokasi'] ?? '';
        if (!is_scalar($namaRaw)) {
            throw new InvalidArgumentException('Nama lokasi harus berupa teks.');
        }
        $nama = trim((string) $namaRaw);
        $panjangNama = function_exists('text_length') ? text_length($nama) : strlen($nama);
        if ($nama === '' || $panjangNama > 120) {
            throw new InvalidArgumentException('Nama lokasi wajib diisi (maksimal 120 karakter).');
        }

        $koord = self::validasiKoordinat($data['latitude'] ?? null, $data['longitude'] ?? null);

        $radiusRaw = $data['radius_meter'] ?? self::DEFAULT_RADIUS_METER;
        if ($radiusRaw === '' || $radiusRaw === null) {
            $radiusRaw = self::DEFAULT_RADIUS_METER;
        }
        if (!is_scalar($radiusRaw) || !is_numeric((string) $radiusRaw)) {
            throw new InvalidArgumentException('Radius harus berupa angka dalam satuan meter.');
        }
        $radius = round((float) $radiusRaw, 2);
        if (!is_finite($radius) || $radius < self::MIN_RADIUS_METER || $radius > self::MAX_RADIUS_METER) {
            throw new InvalidArgumentException(
                sprintf(
                    'Radius harus berada di antara %.0f hingga %.0f meter.',
                    self::MIN_RADIUS_METER,
                    self::MAX_RADIUS_METER
                )
            );
        }

        $pdo       = db();
        $adminRef  = ($adminId !== null && $adminId > 0) ? $adminId : null;
        $transBaru = !$pdo->inTransaction();
        if ($transBaru) {
            $pdo->beginTransaction();
        }

        try {
            $idAktif = $pdo->query(
                'SELECT id FROM lokasi_cafe WHERE aktif = TRUE ORDER BY id LIMIT 1 FOR UPDATE'
            )->fetchColumn();

            if ($idAktif !== false) {
                // Urutan ST_MakePoint PostGIS wajib (longitude, latitude)
                $stmt = $pdo->prepare(
                    'UPDATE lokasi_cafe
                        SET nama_lokasi     = ?,
                            koordinat       = ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography,
                            radius_meter    = ?,
                            diperbarui_oleh = ?
                      WHERE id = ?'
                );
                $stmt->execute([
                    $nama,
                    $koord['longitude'],
                    $koord['latitude'],
                    $radius,
                    $adminRef,
                    (int) $idAktif,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO lokasi_cafe (nama_lokasi, koordinat, radius_meter, aktif, diperbarui_oleh)
                     VALUES (?, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?, TRUE, ?)'
                );
                $stmt->execute([
                    $nama,
                    $koord['longitude'],
                    $koord['latitude'],
                    $radius,
                    $adminRef,
                ]);
            }

            if ($transBaru) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($transBaru && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return self::aktif();
    }

    /** Baca konfigurasi titik lokasi terkunci dari variabel environment (.env). */
    private static function dariEnv(): array
    {
        $nama = trim((string) env('CAFE_LOCATION_NAME', self::DEFAULT_NAMA));
        if ($nama === '') {
            $nama = self::DEFAULT_NAMA;
        }

        try {
            $koord = self::validasiKoordinat(
                env('CAFE_LAT', (string) self::DEFAULT_LAT),
                env('CAFE_LNG', (string) self::DEFAULT_LNG)
            );
        } catch (InvalidArgumentException) {
            $koord = [
                'latitude'  => self::DEFAULT_LAT,
                'longitude' => self::DEFAULT_LNG,
            ];
        }

        $radiusRaw = env('CAFE_RADIUS_METER', (string) self::DEFAULT_RADIUS_METER);
        $radius    = is_numeric((string) $radiusRaw) ? round((float) $radiusRaw, 2) : self::DEFAULT_RADIUS_METER;
        if (!is_finite($radius) || $radius < self::MIN_RADIUS_METER || $radius > self::MAX_RADIUS_METER) {
            $radius = self::DEFAULT_RADIUS_METER;
        }

        return [
            'id'              => null,
            'nama_lokasi'     => $nama,
            'latitude'        => $koord['latitude'],
            'longitude'       => $koord['longitude'],
            'radius_meter'    => $radius,
            'source'          => 'env',
            'locked_by_env'   => true,
            'diperbarui_pada' => null,
        ];
    }
}
