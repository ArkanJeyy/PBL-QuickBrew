<?php

/**
 * Controller API stok opname untuk kasir dan admin.
 */
final class StokOpnameController
{
    private const MAKS_STOK = 9999999999.99;
    private const MAKS_CATATAN = 1000;
    private const MAKS_KETERANGAN = 255;

    public function index(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $staf = wajib_role_api(['kasir', 'admin']);

        if (!$staf) {
            return;
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (!in_array($method, ['GET', 'POST'], true)) {
            header('Allow: GET, POST');

            $this->kirim(
                405,
                false,
                'Method tidak diizinkan, gunakan GET atau POST.'
            );

            return;
        }

        try {
            $action = $_GET['action']
                ?? ($method === 'GET' ? 'dashboard' : '');

            if (!is_string($action)) {
                throw new InvalidArgumentException(
                    'Action tidak valid.'
                );
            }

            $methodPerAction = [
                'dashboard' => 'GET',
                'list'      => 'GET',
                'show'      => 'GET',
                'create'    => 'POST',
                'save'      => 'POST',
                'cancel'    => 'POST',
                'complete'  => 'POST',
            ];

            if (!array_key_exists($action, $methodPerAction)) {
                throw new InvalidArgumentException(
                    'Action tidak valid.'
                );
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

            if ($method === 'GET') {
                $this->baca($action);
            } else {
                $this->tulis($action, (int) $staf['id']);
            }

        } catch (InvalidArgumentException $e) {
            $this->kirim(400, false, $e->getMessage());

        } catch (DomainException $e) {
            $this->kirim(409, false, $e->getMessage());

        } catch (PDOException $e) {
            if ((string) $e->getCode() === '22003') {
                $this->kirim(
                    400,
                    false,
                    'Nilai stok melebihi batas yang diizinkan.'
                );

                return;
            }

            if (in_array(
                (string) $e->getCode(),
                ['23503', '23505', '40001', '40P01'],
                true
            )) {
                $this->kirim(
                    409,
                    false,
                    'Terjadi konflik data. Silakan muat ulang dan coba kembali.'
                );

                return;
            }

            error_log(
                '[QuickBrew API Stok Opname] ' . $e->getMessage()
            );

            $this->kirim(
                500,
                false,
                'Terjadi kesalahan pada server.'
            );

        } catch (RuntimeException $e) {
            if (
                $e->getMessage()
                === 'Sesi stok opname tidak ditemukan.'
            ) {
                $this->kirim(404, false, $e->getMessage());

                return;
            }

            error_log(
                '[QuickBrew API Stok Opname] ' . $e->getMessage()
            );

            $this->kirim(
                500,
                false,
                'Terjadi kesalahan pada server.'
            );

        } catch (Throwable $e) {
            error_log(
                '[QuickBrew API Stok Opname] ' . $e->getMessage()
            );

            $this->kirim(
                500,
                false,
                'Terjadi kesalahan pada server.'
            );
        }
    }

    /**
     * Menangani seluruh action GET.
     */
    private function baca(string $action): void
    {
        switch ($action) {
            case 'dashboard':
                $limit = $this->validasiLimit(
                    $_GET['limit'] ?? 30
                );

                $data = [
                    'draft_aktif' => StokOpnameModel::draftAktif(),
                    'riwayat' => StokOpnameModel::daftar($limit),
                    'jam_closed_order' =>
                        StokOpnameModel::JAM_CLOSED_ORDER,
                    'csrf_token' => csrf_token(),
                ];

                $this->kirim(
                    200,
                    true,
                    'Dashboard stok opname berhasil diambil.',
                    $data
                );
                break;

            case 'list':
                $limit = $this->validasiLimit(
                    $_GET['limit'] ?? 30
                );

                $this->kirim(
                    200,
                    true,
                    'Daftar stok opname berhasil diambil.',
                    StokOpnameModel::daftar($limit)
                );
                break;

            case 'show':
                $id = $this->validasiId(
                    $_GET['id'] ?? null,
                    'id'
                );

                $data = $this->ambilSesi($id);

                $this->kirim(
                    200,
                    true,
                    'Detail stok opname berhasil diambil.',
                    $data
                );
                break;
        }
    }

    /**
     * Menangani seluruh action POST.
     */
    private function tulis(
        string $action,
        int $penggunaId
    ): void {
        $contentType = strtolower(
            trim(
                explode(
                    ';',
                    $_SERVER['CONTENT_TYPE'] ?? ''
                )[0]
            )
        );

        if ($contentType !== 'application/json') {
            $this->kirim(
                415,
                false,
                'Content-Type harus application/json.'
            );

            return;
        }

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
            throw new InvalidArgumentException(
                'Body JSON tidak valid.'
            );
        }

        switch ($action) {
            case 'create':
                $this->buatDraft($payload, $penggunaId);
                break;

            case 'save':
                $id = $this->validasiId(
                    $_GET['id'] ?? null,
                    'id'
                );

                $this->simpanDraft($id, $payload);
                break;

            case 'cancel':
                $id = $this->validasiId(
                    $_GET['id'] ?? null,
                    'id'
                );

                $this->batalkanDraft($id);
                break;

            case 'complete':
                $id = $this->validasiId(
                    $_GET['id'] ?? null,
                    'id'
                );

                $this->selesaikanDraft($id, $penggunaId);
                break;
        }
    }

    /**
     * Membuat sesi draft baru.
     */
    private function buatDraft(
        stdClass $payload,
        int $penggunaId
    ): void {
        $catatan = $this->validasiTeks(
            $payload->catatan ?? null,
            self::MAKS_CATATAN,
            'catatan'
        );

        $tanggal = $this->validasiTanggal(
            $payload->tanggal_opname ?? null
        );

        $id = StokOpnameModel::buatDraft(
            $penggunaId,
            $catatan,
            $tanggal
        );

        $this->kirim(
            201,
            true,
            'Draft stok opname berhasil dibuat.',
            $this->ambilSesi($id)
        );
    }

    /**
     * Menyimpan hasil hitung fisik dan catatan sesi.
     */
    private function simpanDraft(
        int $id,
        stdClass $payload
    ): void {
        $this->pastikanDraft($id);

        $ubahCatatan = property_exists(
            $payload,
            'catatan'
        );

        $catatan = $ubahCatatan
            ? $this->validasiTeks(
                $payload->catatan,
                self::MAKS_CATATAN,
                'catatan'
            )
            : null;

        $items = property_exists($payload, 'items')
            ? $this->validasiItems($payload->items)
            : [];

        if ($items === [] && !$ubahCatatan) {
            throw new InvalidArgumentException(
                'Items atau catatan wajib tersedia.'
            );
        }

        $data = StokOpnameModel::simpanHitungFisik(
            $id,
            $items,
            $catatan,
            $ubahCatatan
        );

        $this->kirim(
            200,
            true,
            'Draft stok opname berhasil disimpan.',
            $data
        );
    }

    /**
     * Membatalkan sesi draft.
     */
    private function batalkanDraft(int $id): void
    {
        $this->pastikanDraft($id);

        if (!StokOpnameModel::batalkan($id)) {
            throw new DomainException(
                'Sesi stok opname tidak dapat dibatalkan.'
            );
        }

        $this->kirim(
            200,
            true,
            'Draft stok opname berhasil dibatalkan.',
            $this->ambilSesi($id)
        );
    }

    /**
     * Menyelesaikan sesi dan menyesuaikan stok bahan.
     */
    private function selesaikanDraft(
        int $id,
        int $penggunaId
    ): void {
        $this->pastikanDraft($id);

        $hasil = StokOpnameModel::selesaikan(
            $id,
            $penggunaId
        );

        $this->kirim(
            200,
            true,
            'Stok opname berhasil diselesaikan.',
            [
                'ringkasan' => $hasil,
                'opname' => $this->ambilSesi($id),
            ]
        );
    }

    /**
     * Mengambil sesi berdasarkan ID.
     */
    private function ambilSesi(int $id): array
    {
        $data = StokOpnameModel::detail($id);

        if ($data === null) {
            throw new RuntimeException(
                'Sesi stok opname tidak ditemukan.'
            );
        }

        return $data;
    }

    /**
     * Memastikan sesi masih berstatus draft.
     */
    private function pastikanDraft(int $id): void
    {
        $data = $this->ambilSesi($id);

        if ($data['status'] !== 'draft') {
            throw new DomainException(
                'Hanya stok opname berstatus draft yang dapat diubah.'
            );
        }
    }

    /**
     * Memvalidasi ID sesi dan bahan baku.
     */
    private function validasiId(
        $value,
        string $field
    ): int {
        if (!is_int($value) && !is_string($value)) {
            throw new InvalidArgumentException(
                "Parameter {$field} tidak valid."
            );
        }

        $id = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 2147483647,
                ],
            ]
        );

        if ($id === false) {
            throw new InvalidArgumentException(
                "Parameter {$field} tidak valid."
            );
        }

        return $id;
    }

    /**
     * Memvalidasi limit daftar sesi.
     */
    private function validasiLimit($value): int
    {
        $limit = $this->validasiId($value, 'limit');

        if ($limit > 100) {
            throw new InvalidArgumentException(
                'Limit harus berada antara 1 sampai 100.'
            );
        }

        return $limit;
    }

    /**
     * Memvalidasi tanggal stok opname.
     */
    private function validasiTanggal($value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (
            !is_string($value)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
        ) {
            throw new InvalidArgumentException(
                'Format tanggal_opname harus Y-m-d.'
            );
        }

        $tanggal = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value
        );

        if (
            !$tanggal
            || $tanggal->format('Y-m-d') !== $value
            || (int) $tanggal->format('Y') < 1
        ) {
            throw new InvalidArgumentException(
                'Tanggal opname tidak valid.'
            );
        }

        if ($value > date('Y-m-d')) {
            throw new InvalidArgumentException(
                'Tanggal opname tidak boleh melebihi hari ini.'
            );
        }

        return $value;
    }

    /**
     * Memvalidasi daftar hasil hitung fisik.
     */
    private function validasiItems($items): array
    {
        if (!is_array($items)) {
            throw new InvalidArgumentException(
                'Field items harus berupa array.'
            );
        }

        $hasil = [];
        $bahanIds = [];

        foreach ($items as $item) {
            if (!$item instanceof stdClass) {
                throw new InvalidArgumentException(
                    'Format item hitung fisik tidak valid.'
                );
            }

            if (!is_int($item->bahan_baku_id ?? null)) {
                throw new InvalidArgumentException(
                    'Field bahan_baku_id harus berupa integer.'
                );
            }

            $bahanId = $this->validasiId(
                $item->bahan_baku_id,
                'bahan_baku_id'
            );

            if (isset($bahanIds[$bahanId])) {
                throw new InvalidArgumentException(
                    'Bahan baku tidak boleh duplikat.'
                );
            }

            if (!property_exists($item, 'stok_fisik')) {
                throw new InvalidArgumentException(
                    'Field stok_fisik wajib tersedia.'
                );
            }

            $stokFisik = $this->validasiStokFisik(
                $item->stok_fisik
            );

            $keterangan = $this->validasiTeks(
                $item->keterangan ?? null,
                self::MAKS_KETERANGAN,
                'keterangan'
            );

            $bahanIds[$bahanId] = true;

            $hasil[] = [
                'bahan_baku_id' => $bahanId,
                'stok_fisik' => $stokFisik,
                'keterangan' => $keterangan,
            ];
        }

        return $hasil;
    }

    /**
     * Memvalidasi stok fisik berupa angka atau null.
     */
    private function validasiStokFisik($value): ?float
    {
        if ($value === null) {
            return null;
        }

        if (!is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException(
                'Field stok_fisik harus berupa angka atau null.'
            );
        }

        $stok = (float) $value;

        if (
            !is_finite($stok)
            || $stok < 0
            || $stok > self::MAKS_STOK
        ) {
            throw new InvalidArgumentException(
                'Stok fisik berada di luar batas yang diizinkan.'
            );
        }

        if (abs($stok - round($stok, 2)) > 0.000000001) {
            throw new InvalidArgumentException(
                'Stok fisik maksimal dua angka desimal.'
            );
        }

        return round($stok, 2);
    }

    /**
     * Memvalidasi teks opsional.
     */
    private function validasiTeks(
        $value,
        int $maksPanjang,
        string $field
    ): ?string {
        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException(
                "Field {$field} harus berupa teks."
            );
        }

        if (strpos($value, "\0") !== false) {
            throw new InvalidArgumentException(
                "Field {$field} mengandung karakter tidak valid."
            );
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $panjang = function_exists('mb_strlen')
            ? mb_strlen($value, 'UTF-8')
            : strlen($value);

        if ($panjang > $maksPanjang) {
            throw new InvalidArgumentException(
                "Field {$field} maksimal {$maksPanjang} karakter."
            );
        }

        return $value;
    }

    /**
     * Mengirim respons JSON.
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
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
        );
    }
}
