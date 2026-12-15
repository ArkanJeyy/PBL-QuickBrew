<?php

/**
 * API pengelolaan kustomisasi menu khusus admin.
 */
final class AdminKustomisasiController
{
    /**
     * Mengambil seluruh grup dan opsi kustomisasi.
     */
    public function index(): void
    {
        try {
            $this->response(
                200,
                true,
                'Daftar kustomisasi berhasil diambil.',
                KustomisasiModel::all(true)
            );
        } catch (Throwable $e) {
            $this->serverError($e);
        }
    }

    /**
     * Mengambil detail satu opsi kustomisasi.
     */
    public function show(): void
    {
        $id = $this->validasiId();

        if ($id === null) {
            return;
        }

        try {
            $item = KustomisasiModel::find($id);

            if ($item === null) {
                $this->response(
                    404,
                    false,
                    'Opsi kustomisasi tidak ditemukan.'
                );
                return;
            }

            $this->response(
                200,
                true,
                'Detail kustomisasi berhasil diambil.',
                $item
            );
        } catch (Throwable $e) {
            $this->serverError($e);
        }
    }

    /**
     * Mengambil token CSRF.
     */
    public function csrf(): void
    {
        $this->response(
            200,
            true,
            'Token CSRF berhasil diambil.',
            [
                'csrf_token' => csrf_token(),
            ]
        );
    }

    /**
     * Memperbarui harga dan status aktif opsi.
     */
    public function update(): void
    {
        if (!csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $this->response(
                403,
                false,
                'Token CSRF tidak valid.'
            );
            return;
        }

        $id = $this->validasiId();

        if ($id === null) {
            return;
        }

        $input = $this->bacaJson();

        if ($input === null) {
            return;
        }

        try {
            $current = KustomisasiModel::find($id);

            if ($current === null) {
                $this->response(
                    404,
                    false,
                    'Opsi kustomisasi tidak ditemukan.'
                );
                return;
            }

            // Harga tambahan hanya berlaku untuk
            // ukuran dan add-on.
            if (
                array_key_exists('harga_tambahan', $input)
                && !in_array(
                    $current['grup_kode'],
                    ['size', 'addons'],
                    true
                )
                && $input['harga_tambahan'] !== 0
            ) {
                throw new InvalidArgumentException(
                    'Harga tambahan hanya berlaku untuk ukuran dan add-on.'
                );
            }

            $item = KustomisasiModel::update($id, $input);

            if ($item === null) {
                $this->response(
                    404,
                    false,
                    'Opsi kustomisasi tidak ditemukan.'
                );
                return;
            }

            $this->response(
                200,
                true,
                'Kustomisasi berhasil diperbarui.',
                $item
            );

        } catch (InvalidArgumentException $e) {
            $this->response(
                422,
                false,
                $e->getMessage()
            );

        } catch (Throwable $e) {
            $this->serverError($e);
        }
    }

    /**
     * Memvalidasi parameter ID opsi.
     */
    private function validasiId(): ?string
    {
        $id = $_GET['id'] ?? null;

        if (
            !is_string($id)
            || !preg_match('/\A[a-z0-9-]{1,50}\z/', $id)
        ) {
            $this->response(
                400,
                false,
                'Parameter id tidak valid.'
            );
            return null;
        }

        return $id;
    }

    /**
     * Membaca request body JSON.
     */
    private function bacaJson(): ?array
    {
        $contentType = strtolower(
            trim(
                explode(
                    ';',
                    $_SERVER['CONTENT_TYPE'] ?? ''
                )[0]
            )
        );

        if ($contentType !== 'application/json') {
            $this->response(
                415,
                false,
                'Content-Type harus application/json.'
            );
            return null;
        }

        $raw = file_get_contents('php://input');

        if ($raw === false) {
            $this->response(
                400,
                false,
                'Request body tidak dapat dibaca.'
            );
            return null;
        }

        $decoded = json_decode($raw);

        if (
            json_last_error() !== JSON_ERROR_NONE
            || !($decoded instanceof stdClass)
        ) {
            $this->response(
                400,
                false,
                'Request body harus berupa objek JSON yang valid.'
            );
            return null;
        }

        return (array) $decoded;
    }

    /**
     * Mengirim respons JSON.
     */
    private function response(
        int $status,
        bool $success,
        string $message,
        $data = null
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
            '[QuickBrew API AdminKustomisasi] '
            . $e->getMessage()
        );

        $this->response(
            500,
            false,
            'Terjadi kesalahan pada server.'
        );
    }
}