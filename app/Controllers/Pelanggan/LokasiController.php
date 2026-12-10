<?php

final class LokasiController
{
    /**
     * GET: Mengambil status verifikasi lokasi pelanggan.
     */
    public function index(): void
    {
        try {
            $status = GeofenceService::statusSesi();

            $this->respons(
                200,
                true,
                'Status lokasi berhasil diambil.',
                $status
            );
        } catch (Throwable $e) {
            $this->serverError($e);
        }
    }

    /**
     * POST: Memverifikasi koordinat pelanggan.
     */
    public function verifikasi(): void
    {
        try {
            // Maksimal 30 percobaan dalam 5 menit per IP.
            if (!batasi_laju('geofence:' . ip_klien(), 30, 300)) {
                header('Retry-After: 300');

                $this->respons(
                    429,
                    false,
                    'Terlalu banyak percobaan. Silakan coba lagi nanti.'
                );
                return;
            }

            $contentType = strtolower(trim(
                explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]
            ));

            if ($contentType !== 'application/json') {
                $this->respons(
                    415,
                    false,
                    'Content-Type harus application/json.'
                );
                return;
            }

            $body = json_decode(
                file_get_contents('php://input')
            );

            if (json_last_error() !== JSON_ERROR_NONE
                || !($body instanceof stdClass)) {
                $this->respons(
                    400,
                    false,
                    'Format JSON tidak valid.'
                );
                return;
            }

            $lat = $body->latitude ?? null;
            $lng = $body->longitude ?? null;

            // Validasi koordinat sebelum diteruskan ke service.
            if (!$this->koordinatValid($lat, $lng)) {
                $this->respons(
                    422,
                    false,
                    'Latitude atau longitude tidak valid.'
                );
                return;
            }

            // Evaluasi lokasi menggunakan service PostGIS.
            $hasil = GeofenceService::verifikasiDanSimpanSesi(
                (float) $lat,
                (float) $lng
            );

            $diizinkan = $hasil['diizinkan'];

            $data = [
                'verified'     => $diizinkan,
                'jarak_meter'  => $hasil['jarak_meter'],
                'radius_meter' => $hasil['radius_meter'],
                'nama_lokasi'  => $hasil['nama_lokasi'],
            ];

            if (!$diizinkan) {
                $data['kode'] = 'diluar_radius';

                $this->respons(
                    403,
                    false,
                    $hasil['pesan'],
                    $data
                );
                return;
            }

            $status = GeofenceService::statusSesi();

            $redirect = $status['redirect'] ?? null;

            $data['redirect'] = is_string($redirect)
                ? tujuan_balik_aman($redirect)
                : null;

            $this->respons(
                200,
                true,
                $hasil['pesan'],
                $data
            );
        } catch (Throwable $e) {
            $this->serverError($e);
        }
    }

    /**
     * Validasi tipe dan rentang koordinat GPS.
     */
    private function koordinatValid($lat, $lng): bool
    {
        if ((!is_int($lat) && !is_float($lat))
            || (!is_int($lng) && !is_float($lng))) {
            return false;
        }

        return is_finite((float) $lat)
            && is_finite((float) $lng)
            && $lat >= -90
            && $lat <= 90
            && $lng >= -180
            && $lng <= 180;
    }

    /**
     * Mengirim respons JSON.
     */
    private function respons(
        int $status,
        bool $success,
        string $message,
        ?array $data = null
    ): void {
        http_response_code($status);

        echo json_encode([
            'success' => $success,
            'message' => $message,
            'data'    => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Menangani kesalahan internal server.
     */
    private function serverError(Throwable $e): void
    {
        error_log(
            '[QuickBrew API Lokasi Pelanggan] '
            . $e->getMessage()
        );

        $this->respons(
            500,
            false,
            'Terjadi kesalahan pada server.'
        );
    }
}