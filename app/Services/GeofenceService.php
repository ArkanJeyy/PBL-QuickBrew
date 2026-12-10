<?php
require_once APP_ROOT . '/app/Models/LokasiCafeModel.php';

/**
 * Layanan Geofencing berbasis PostgreSQL + PostGIS (ST_DWithin & ST_Distance).
 * Mengelola validasi jarak pelanggan terhadap radius lokasi kafe (default 50 meter)
 * serta status verifikasi lokasi dalam session pelanggan.
 */
final class GeofenceService
{
    public const SESSION_KEY          = 'geofence_verified';
    public const SESSION_REDIRECT_KEY = 'geofence_redirect';
    public const SESSION_TTL_SECONDS  = 1800; // 30 menit

    /** Apakah pembatasan geofence sedang aktif (GEOFENCE_ENABLED=true). */
    public static function aktif(): bool
    {
        return strtolower(trim((string) env('GEOFENCE_ENABLED', 'true'))) === 'true';
    }

    /**
     * Parsing aman koordinat dari input API/form.
     *
     * @param  mixed $lat
     * @param  mixed $lng
     * @return array{latitude:float, longitude:float}|null Null bila kosong atau di luar rentang valid
     */
    public static function parseKoordinat($lat, $lng): ?array
    {
        try {
            return LokasiCafeModel::validasiKoordinat($lat, $lng);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Evaluasi apakah titik pelanggan berada di dalam radius kafe memakai PostGIS.
     *
     * @return array{
     *   diizinkan:bool,
     *   jarak_meter:float,
     *   radius_meter:float,
     *   nama_lokasi:string,
     *   source:string,
     *   pesan:string
     * }
     * @throws InvalidArgumentException bila latitude/longitude di luar rentang WGS84
     */
    public static function evaluasi(float $lat, float $lng): array
    {
        $koord  = LokasiCafeModel::validasiKoordinat($lat, $lng);
        $lokasi = LokasiCafeModel::aktif();
        $pdo    = db();

        $row = false;
        if (!$lokasi['locked_by_env'] && $lokasi['id'] !== null) {
            $stmt = $pdo->prepare(
                'SELECT nama_lokasi,
                        radius_meter,
                        ST_DWithin(
                            koordinat,
                            ST_SetSRID(ST_MakePoint(:user_lng, :user_lat), 4326)::geography,
                            radius_meter
                        ) AS dalam_radius,
                        ROUND(ST_Distance(
                            koordinat,
                            ST_SetSRID(ST_MakePoint(:user_lng, :user_lat), 4326)::geography
                        )::numeric, 2) AS jarak_meter
                   FROM lokasi_cafe
                  WHERE aktif = TRUE
                  ORDER BY id
                  LIMIT 1'
            );
            $stmt->execute([
                ':user_lng' => $koord['longitude'],
                ':user_lat' => $koord['latitude'],
            ]);
            $row = $stmt->fetch();
        }

        if ($row === false) {
            // Mode production (.env) atau fallback bila baris tabel belum ada
            $stmt = $pdo->prepare(
                'SELECT :nama_lokasi AS nama_lokasi,
                        :radius_meter::numeric AS radius_meter,
                        ST_DWithin(
                            ST_SetSRID(ST_MakePoint(:cafe_lng, :cafe_lat), 4326)::geography,
                            ST_SetSRID(ST_MakePoint(:user_lng, :user_lat), 4326)::geography,
                            :radius_meter
                        ) AS dalam_radius,
                        ROUND(ST_Distance(
                            ST_SetSRID(ST_MakePoint(:cafe_lng, :cafe_lat), 4326)::geography,
                            ST_SetSRID(ST_MakePoint(:user_lng, :user_lat), 4326)::geography
                        )::numeric, 2) AS jarak_meter'
            );
            $stmt->execute([
                ':nama_lokasi'  => $lokasi['nama_lokasi'],
                ':radius_meter' => $lokasi['radius_meter'],
                ':cafe_lng'     => $lokasi['longitude'],
                ':cafe_lat'     => $lokasi['latitude'],
                ':user_lng'     => $koord['longitude'],
                ':user_lat'     => $koord['latitude'],
            ]);
            $row = $stmt->fetch();
        }

        $diizinkan   = filter_var($row['dalam_radius'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $jarakMeter  = round((float) ($row['jarak_meter'] ?? 0.0), 2);
        $radiusMeter = round((float) ($row['radius_meter'] ?? $lokasi['radius_meter']), 2);
        $namaLokasi  = (string) ($row['nama_lokasi'] ?? $lokasi['nama_lokasi']);

        $pesan = $diizinkan
            ? sprintf('Lokasi terverifikasi (jarak %.1f m dari %s).', $jarakMeter, $namaLokasi)
            : sprintf(
                'Anda berada %.1f m dari lokasi kafe. Pemesanan hanya tersedia dalam radius %.0f m.',
                $jarakMeter,
                $radiusMeter
            );

        return [
            'diizinkan'    => $diizinkan,
            'jarak_meter'  => $jarakMeter,
            'radius_meter' => $radiusMeter,
            'nama_lokasi'  => $namaLokasi,
            'source'       => $lokasi['source'],
            'pesan'        => $pesan,
        ];
    }

    /**
     * Evaluasi koordinat dan simpan bukti verifikasi ke session bila lolos radius.
     * Bila gagal (di luar radius), status verifikasi sebelumnya dihapus.
     */
    public static function verifikasiDanSimpanSesi(float $lat, float $lng): array
    {
        if (!self::aktif()) {
            LokasiCafeModel::validasiKoordinat($lat, $lng);
            return [
                'diizinkan'    => true,
                'jarak_meter'  => 0.0,
                'radius_meter' => LokasiCafeModel::DEFAULT_RADIUS_METER,
                'nama_lokasi'  => LokasiCafeModel::DEFAULT_NAMA,
                'source'       => 'disabled',
                'pesan'        => 'Verifikasi lokasi sedang dinonaktifkan.',
            ];
        }

        $hasil = self::evaluasi($lat, $lng);
        if ($hasil['diizinkan']) {
            $_SESSION[self::SESSION_KEY] = [
                'verified_at'  => time(),
                'jarak_meter'  => $hasil['jarak_meter'],
                'radius_meter' => $hasil['radius_meter'],
                'latitude'     => $lat,
                'longitude'    => $lng,
                'source'       => $hasil['source'],
            ];
        } else {
            unset($_SESSION[self::SESSION_KEY]);
        }

        return $hasil;
    }

    /** Cek apakah session pelanggan memiliki verifikasi lokasi yang belum kedaluwarsa. */
    public static function sesiValid(): bool
    {
        if (!self::aktif()) {
            return true;
        }

        $sesi = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($sesi)) {
            return false;
        }

        $verifiedAt = (int) ($sesi['verified_at'] ?? 0);
        if ($verifiedAt <= 0 || (time() - $verifiedAt) > self::SESSION_TTL_SECONDS) {
            unset($_SESSION[self::SESSION_KEY]);
            return false;
        }

        return true;
    }

    /** Hapus tanda verifikasi lokasi dan redirect tujuan di session. */
    public static function resetSesi(): void
    {
        unset($_SESSION[self::SESSION_KEY], $_SESSION[self::SESSION_REDIRECT_KEY]);
    }

    /** Simpan URL tujuan internal aman sebelum dialihkan ke Geofence Gate. */
    public static function simpanRedirectTujuan(?string $requestUri): void
    {
        $aman = function_exists('tujuan_balik_aman') ? tujuan_balik_aman($requestUri) : null;
        if ($aman === null) {
            return;
        }

        $queryStr = (string) parse_url($aman, PHP_URL_QUERY);
        parse_str($queryStr, $queryParams);
        if (($queryParams['page'] ?? '') === 'lokasi-gate') {
            return;
        }

        $_SESSION[self::SESSION_REDIRECT_KEY] = $aman;
    }

    /**
     * URL Beranda QuickBrew (folder public/) yang aman dipanggil dari front controller maupun endpoint /api/*.
     * Mempertahankan prefix subfolder (mis. /PBL/PBL-QuickBrew/public/) dan mengembalikan '/' bila di root.
     */
    public static function urlBerandaPublik(?string $baseUrl = null): string
    {
        $base   = $baseUrl ?? (defined('BASE_URL') ? (string) BASE_URL : '');
        $base   = str_replace('\\', '/', trim($base));
        $publik = (string) preg_replace('#/api(?:/.*)?$#i', '', $base);
        $publik = rtrim($publik, '/');
        if ($publik === '' || $publik === '.' || !str_starts_with($publik, '/')) {
            return '/';
        }

        return $publik . '/';
    }

    /** Ambil URL tujuan setelah lolos Geofence Gate. */
    public static function ambilRedirectTujuan(string $fallback = ''): string
    {
        $raw  = $_SESSION[self::SESSION_REDIRECT_KEY] ?? null;
        $aman = is_string($raw) && function_exists('tujuan_balik_aman') ? tujuan_balik_aman($raw) : null;
        if ($aman !== null) {
            return $aman;
        }

        if ($fallback !== '') {
            $fallbackAman = function_exists('tujuan_balik_aman') ? tujuan_balik_aman($fallback) : $fallback;
            if ($fallbackAman !== null) {
                return $fallbackAman;
            }
        }

        return self::urlBerandaPublik();
    }

    /** Ringkasan status geofence sesi saat ini (untuk endpoint API status & halaman Gate). */
    public static function statusSesi(): array
    {
        if (!self::aktif()) {
            return [
                'geofence_enabled' => false,
                'verified'         => true,
                'radius_meter'     => LokasiCafeModel::DEFAULT_RADIUS_METER,
                'nama_lokasi'      => LokasiCafeModel::DEFAULT_NAMA,
                'jarak_meter'      => null,
                'redirect'         => self::ambilRedirectTujuan(),
            ];
        }

        $lokasi   = LokasiCafeModel::aktif();
        $verified = self::sesiValid();
        $sesi     = $_SESSION[self::SESSION_KEY] ?? null;

        return [
            'geofence_enabled' => true,
            'verified'         => $verified,
            'radius_meter'     => $lokasi['radius_meter'],
            'nama_lokasi'      => $lokasi['nama_lokasi'],
            'jarak_meter'      => ($verified && is_array($sesi) && isset($sesi['jarak_meter']))
                ? (float) $sesi['jarak_meter']
                : null,
            'redirect'         => self::ambilRedirectTujuan(),
        ];
    }
}
