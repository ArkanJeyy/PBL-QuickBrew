<?php

final class AdminLokasiController
{
    /**
     * GET: Mengambil pengaturan lokasi kafe.
     */
    public function index(): void
    {
        try {
            $lokasi = LokasiCafeModel::aktif();

            $this->respons(
                200,
                true,
                'Pengaturan lokasi kafe berhasil diambil.',
                $lokasi
            );
        } catch (Throwable $e) {
            $this->serverError($e);
        }
    }

    /**
     * PUT: Memperbarui pengaturan lokasi kafe.
     */
    public function update(int $adminId): void
    {
        try {
            // Validasi CSRF.
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

            if (!csrf_check($token)) {
                $this->respons(
                    403,
                    false,
                    'Token CSRF tidak valid.'
                );
                return;
            }

            // Lokasi tidak dapat diubah pada mode production.
            $lokasi = LokasiCafeModel::aktif();

            if ($lokasi['locked_by_env']) {
                $this->respons(
                    403,
                    false,
                    'Lokasi kafe dikunci melalui konfigurasi server (.env) pada mode production.',
                    ['locked_by_env' => true]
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

            $input = (array) $body;

            $allowed = [
                'nama_lokasi',
                'latitude',
                'longitude',
                'radius_meter',
            ];

            // Tolak field yang tidak dikenal.
            if (array_diff(array_keys($input), $allowed)) {
                $this->respons(
                    422,
                    false,
                    'Terdapat field yang tidak diizinkan.'
                );
                return;
            }

            $nama = $input['nama_lokasi'] ?? null;
            $lat = $input['latitude'] ?? null;
            $lng = $input['longitude'] ?? null;

            $radius = array_key_exists('radius_meter', $input)
                ? $input['radius_meter']
                : 50;

            // Validasi nama lokasi.
            if (!is_string($nama)
                || strpos($nama, "\0") !== false
                || trim($nama) === ''
                || preg_match('/\A.{1,120}\z/us', trim($nama)) !== 1) {
                $this->respons(
                    422,
                    false,
                    'Nama lokasi wajib diisi dan maksimal 120 karakter.'
                );
                return;
            }

            // Validasi latitude.
            if (!$this->angkaValid($lat, -90, 90)) {
                $this->respons(
                    422,
                    false,
                    'Latitude harus berada antara -90 dan 90.'
                );
                return;
            }

            // Validasi longitude.
            if (!$this->angkaValid($lng, -180, 180)) {
                $this->respons(
                    422,
                    false,
                    'Longitude harus berada antara -180 dan 180.'
                );
                return;
            }

            // Validasi radius sesuai kontrak backend.
            if (!$this->angkaValid($radius, 5, 5000)) {
                $this->respons(
                    422,
                    false,
                    'Radius harus berada antara 5 dan 5000 meter.'
                );
                return;
            }

            $data = [
                'nama_lokasi'  => trim($nama),
                'latitude'     => (float) $lat,
                'longitude'    => (float) $lng,
                'radius_meter' => (float) $radius,
            ];

            // Simpan melalui model backend.
            $hasil = LokasiCafeModel::simpan(
                $data,
                $adminId
            );

            $this->respons(
                200,
                true,
                'Pengaturan lokasi kafe berhasil diperbarui.',
                $hasil
            );
        } catch (InvalidArgumentException $e) {
            $this->respons(
                422,
                false,
                $e->getMessage()
            );
        } catch (RuntimeException $e) {
            if ($e->getCode() === 403) {
                $this->respons(
                    403,
                    false,
                    'Lokasi kafe dikunci melalui konfigurasi server (.env) pada mode production.',
                    ['locked_by_env' => true]
                );
                return;
            }

            $this->serverError($e);
        } catch (Throwable $e) {
            $this->serverError($e);
        }
    }

    /**
     * Validasi angka dan rentang nilai.
     */
    private function angkaValid(
        $nilai,
        float $min,
        float $max
    ): bool {
        if (!is_int($nilai) && !is_float($nilai)) {
            return false;
        }

        return is_finite((float) $nilai)
            && $nilai >= $min
            && $nilai <= $max;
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
            '[QuickBrew API Lokasi Admin] '
            . $e->getMessage()
        );

        $this->respons(
            500,
            false,
            'Terjadi kesalahan pada server.'
        );
    }
}