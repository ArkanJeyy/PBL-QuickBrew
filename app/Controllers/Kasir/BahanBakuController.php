<?php
/**
 * Controller API bahan baku dan restok untuk kasir dan admin.
 */
final class BahanBakuController
{
    private const MAKS_STOK = 9999999999.99;

    public function index(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $staf = wajib_role_api(['kasir', 'admin']);

        if (!$staf) {
            return;
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (!in_array($method, ['GET', 'POST', 'PATCH'], true)) {
            header('Allow: GET, POST, PATCH');
            $this->kirim(405, false, 'Method tidak diizinkan, gunakan GET, POST, atau PATCH.');
            return;
        }

        try {
            $defaultAction = match ($method) {
                'GET'   => 'dashboard',
                'POST'  => 'create',
                'PATCH' => 'update',
            };

            $action = $_GET['action'] ?? $defaultAction;

            if (!is_string($action)) {
                throw new InvalidArgumentException('Action tidak valid.');
            }

            if ($method === 'GET') {
                $this->baca($action);
            } else {
                $this->tulis($action, $staf['id'], $method);
            }
        } catch (InvalidArgumentException $e) {
            $this->kirim(400, false, $e->getMessage());
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23505') {
                $this->kirim(409, false, 'Nama bahan baku sudah digunakan.');
                return;
            }

            if ((string) $e->getCode() === '22003') {
                $this->kirim(400, false, 'Nilai stok melebihi batas yang diizinkan.');
                return;
            }

            error_log('[QuickBrew API Bahan Baku] ' . $e->getMessage());
            $this->kirim(500, false, 'Terjadi kesalahan pada server.');
        } catch (Throwable $e) {
            error_log('[QuickBrew API Bahan Baku] ' . $e->getMessage());
            $this->kirim(500, false, 'Terjadi kesalahan pada server.');
        }
    }

    /**
     * Menangani seluruh action GET.
     */
    private function baca(string $action): void
    {
        switch ($action) {
            case 'list':
                $data = BahanBakuModel::all($this->hanyaAktif());

                $this->kirim(
                    200,
                    true,
                    'Daftar bahan baku berhasil diambil.',
                    $data
                );
                break;

            case 'show':
                $id = $this->validasiId($_GET['id'] ?? null);
                $data = BahanBakuModel::find($id);

                if ($data === null) {
                    $this->kirim(404, false, 'Bahan baku tidak ditemukan.');
                    return;
                }

                $this->kirim(
                    200,
                    true,
                    'Detail bahan baku berhasil diambil.',
                    $data
                );
                break;

            case 'ringkasan':
                $this->kirim(
                    200,
                    true,
                    'Ringkasan bahan baku berhasil diambil.',
                    BahanBakuModel::ringkasan()
                );
                break;

            case 'mutasi':
                $id = isset($_GET['id'])
                    ? $this->validasiId($_GET['id'])
                    : null;

                $limit = $this->validasiLimit();

                if ($id !== null && BahanBakuModel::find($id) === null) {
                    $this->kirim(404, false, 'Bahan baku tidak ditemukan.');
                    return;
                }

                $this->kirim(
                    200,
                    true,
                    'Riwayat mutasi berhasil diambil.',
                    BahanBakuModel::mutasiTerbaru($id, $limit)
                );
                break;

            case 'dashboard':
                $data = [
                    'bahan_baku' => BahanBakuModel::all($this->hanyaAktif()),
                    'ringkasan' => BahanBakuModel::ringkasan(),
                    'mutasi' => BahanBakuModel::mutasiTerbaru(
                        null,
                        $this->validasiLimit()
                    ),
                    'csrf_token' => csrf_token(),
                ];

                $this->kirim(
                    200,
                    true,
                    'Dashboard bahan baku berhasil diambil.',
                    $data
                );
                break;

            default:
                throw new InvalidArgumentException('Action GET tidak valid.');
        }
    }

    /**
     * Menangani seluruh action POST dan PATCH.
     */
    private function tulis(string $action, int $penggunaId, string $method): void
    {
        $methodPerAction = [
            'create' => 'POST',
            'update' => 'PATCH',
            'restok' => 'POST',
        ];

        if (!array_key_exists($action, $methodPerAction)) {
            throw new InvalidArgumentException('Action tidak valid.');
        }

        if ($method !== $methodPerAction[$action]) {
            header('Allow: ' . $methodPerAction[$action]);

            $this->kirim(
                405,
                false,
                sprintf(
                    'Action %s harus menggunakan method %s.',
                    $action,
                    $methodPerAction[$action]
                )
            );

            return;
        }

        $contentType = strtolower(
            trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])
        );

        if ($contentType !== 'application/json') {
            $this->kirim(415, false, 'Content-Type harus application/json.');
            return;
        }

        // Validasi token CSRF untuk request perubahan data.
        $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

        if (!csrf_check($csrfToken)) {
            $this->kirim(
                403,
                false,
                'Token CSRF tidak valid atau tidak tersedia.'
            );

            return;
        }

        $payload = json_decode(
            (string) file_get_contents('php://input')
        );

        if (!$payload instanceof stdClass) {
            throw new InvalidArgumentException('Body JSON tidak valid.');
        }

        $data = (array) $payload;

        switch ($action) {
            case 'create':
                $data = $this->validasiMetadata($data, true);

                $id = BahanBakuModel::create($data, $penggunaId);

                $this->kirim(
                    201,
                    true,
                    'Bahan baku berhasil ditambahkan.',
                    BahanBakuModel::find($id)
                );
                break;

            case 'update':
                $id = $this->validasiId($_GET['id'] ?? null);

                if (BahanBakuModel::find($id) === null) {
                    $this->kirim(404, false, 'Bahan baku tidak ditemukan.');
                    return;
                }

                $data = $this->validasiMetadata($data, false);

                if (!BahanBakuModel::update($id, $data)) {
                    $this->kirim(404, false, 'Bahan baku tidak ditemukan.');
                    return;
                }

                $this->kirim(
                    200,
                    true,
                    'Bahan baku berhasil diperbarui.',
                    BahanBakuModel::find($id)
                );
                break;

            case 'restok':
                $id = $this->validasiId($_GET['id'] ?? null);

                if (BahanBakuModel::find($id) === null) {
                    $this->kirim(404, false, 'Bahan baku tidak ditemukan.');
                    return;
                }

                $jumlah = $this->validasiAngka(
                    $data['jumlah_tambah'] ?? null,
                    'jumlah_tambah',
                    true
                );

                $catatan = $data['catatan'] ?? null;

                if ($catatan !== null) {
                    $catatan = $this->validasiTeks(
                        $catatan,
                        'catatan',
                        255,
                        true
                    );

                    if ($catatan === '') {
                        $catatan = null;
                    }
                }

                $hasil = BahanBakuModel::restok(
                    $id,
                    $jumlah,
                    $penggunaId,
                    $catatan
                );

                $this->kirim(
                    200,
                    true,
                    'Restok bahan baku berhasil.',
                    $hasil
                );
                break;
        }
    }

    /**
     * Validasi metadata bahan baku untuk create dan update.
     */
    private function validasiMetadata(array $data, bool $buatBaru): array
    {
        $fields = ['nama_bahan', 'satuan', 'stok_minimum', 'aktif'];

        if ($buatBaru) {
            $fields[] = 'stok';
        } elseif (array_key_exists('stok', $data)) {
            throw new InvalidArgumentException(
                'Stok tidak dapat diubah langsung. Gunakan restok atau stok opname.'
            );
        }

        $hasil = [];

        foreach ($fields as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }

            switch ($field) {
                case 'nama_bahan':
                    $hasil[$field] = $this->validasiTeks(
                        $data[$field],
                        $field,
                        120
                    );
                    break;

                case 'satuan':
                    $satuan = strtolower(
                        $this->validasiTeks($data[$field], $field, 20)
                    );

                    BahanBakuModel::batasRestokHarian($satuan);

                    $hasil[$field] = $satuan;
                    break;

                case 'stok':
                case 'stok_minimum':
                    $hasil[$field] = $this->validasiAngka(
                        $data[$field],
                        $field
                    );
                    break;

                case 'aktif':
                    if (!is_bool($data[$field])) {
                        throw new InvalidArgumentException(
                            'Field aktif harus berupa boolean.'
                        );
                    }

                    $hasil[$field] = $data[$field];
                    break;
            }
        }

        if ($buatBaru) {
            if (!isset($hasil['nama_bahan'], $hasil['satuan'])) {
                throw new InvalidArgumentException(
                    'Nama bahan dan satuan wajib diisi.'
                );
            }
        } elseif ($hasil === []) {
            throw new InvalidArgumentException(
                'Tidak ada data bahan baku untuk diperbarui.'
            );
        }

        return $hasil;
    }

    /**
     * Validasi ID bahan baku.
     */
    private function validasiId($value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException('Parameter id tidak valid.');
        }

        $id = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 2147483647]]
        );

        if ($id === false) {
            throw new InvalidArgumentException('Parameter id tidak valid.');
        }

        return $id;
    }

    /**
     * Validasi limit riwayat mutasi.
     */
    private function validasiLimit(): int
    {
        $value = $_GET['limit'] ?? 50;

        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException('Limit tidak valid.');
        }

        $limit = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 200]]
        );

        if ($limit === false) {
            throw new InvalidArgumentException(
                'Limit harus berupa bilangan bulat antara 1 dan 200.'
            );
        }

        return $limit;
    }

    /**
     * Filter bahan baku aktif.
     */
    private function hanyaAktif(): bool
    {
        $value = $_GET['hanya_aktif'] ?? 'false';

        if (!is_string($value) || !in_array(
            $value,
            ['true', 'false', '1', '0'],
            true
        )) {
            throw new InvalidArgumentException(
                'Parameter hanya_aktif harus true, false, 1, atau 0.'
            );
        }

        return in_array($value, ['true', '1'], true);
    }

    /**
     * Validasi input teks.
     */
    private function validasiTeks(
        $value,
        string $field,
        int $maks,
        bool $bolehKosong = false
    ): string {
        if (!is_string($value) || str_contains($value, "\0")) {
            throw new InvalidArgumentException(
                "Field {$field} harus berupa teks yang valid."
            );
        }

        $value = trim($value);

        if (!$bolehKosong && $value === '') {
            throw new InvalidArgumentException(
                "Field {$field} wajib diisi."
            );
        }

        if (text_length($value) > $maks) {
            throw new InvalidArgumentException(
                "Field {$field} maksimal {$maks} karakter."
            );
        }

        return $value;
    }

    /**
     * Validasi stok dengan maksimal dua angka desimal.
     */
    private function validasiAngka(
        $value,
        string $field,
        bool $harusPositif = false
    ): float {
        if (!is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException(
                "Field {$field} harus berupa angka."
            );
        }

        $angka = (float) $value;

        if (!is_finite($angka) || $angka < 0 || $angka > self::MAKS_STOK) {
            throw new InvalidArgumentException(
                "Nilai {$field} berada di luar batas yang diizinkan."
            );
        }

        if (abs($angka - round($angka, 2)) > 0.000000001) {
            throw new InvalidArgumentException(
                "Field {$field} maksimal dua angka desimal."
            );
        }

        if ($harusPositif && round($angka, 2) <= 0) {
            throw new InvalidArgumentException(
                "Field {$field} harus lebih besar dari 0."
            );
        }

        return round($angka, 2);
    }

    /**
     * Mengirim respons JSON dengan format standar QuickBrew.
     */
    private function kirim(
        int $status,
        bool $success,
        string $message,
        ?array $data = null
    ): void {
        http_response_code($status);

        echo json_encode(
            [
                'success' => $success,
                'message' => $message,
                'data' => $data,
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }
}
