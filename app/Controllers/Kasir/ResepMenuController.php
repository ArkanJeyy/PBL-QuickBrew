<?php

/**
 * Controller API resep menu dan add-on untuk kasir dan admin.
 */
final class ResepMenuController
{
    private const MAKS_TAKARAN = 99999999.99;

    public function index(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $staf = wajib_role_api(['kasir', 'admin']);

        if (!$staf) {
            return;
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (!in_array($method, ['GET', 'PUT'], true)) {
            header('Allow: GET, PUT');

            $this->kirim(
                405,
                false,
                'Method tidak diizinkan, gunakan GET atau PUT.'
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
                'dashboard'    => 'GET',
                'list_menu'    => 'GET',
                'show_menu'    => 'GET',
                'list_addon'   => 'GET',
                'show_addon'   => 'GET',
                'update_menu'  => 'PUT',
                'update_addon' => 'PUT',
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
                $this->tulis($action);
            }

        } catch (InvalidArgumentException $e) {
            $this->kirim(400, false, $e->getMessage());

        } catch (PDOException $e) {
            if ((string) $e->getCode() === '22003') {
                $this->kirim(
                    400,
                    false,
                    'Nilai takaran melebihi batas yang diizinkan.'
                );

                return;
            }

            if ((string) $e->getCode() === '23503') {
                $this->kirim(
                    409,
                    false,
                    'Data menu atau bahan baku sudah berubah. Silakan muat ulang data.'
                );

                return;
            }

            error_log(
                '[QuickBrew API Resep] ' . $e->getMessage()
            );

            $this->kirim(
                500,
                false,
                'Terjadi kesalahan pada server.'
            );

        } catch (Throwable $e) {
            error_log(
                '[QuickBrew API Resep] ' . $e->getMessage()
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
                $data = [
                    'resep_menu' => $this->daftarResepMenu(),
                    'resep_addon' => $this->daftarResepAddon(),
                    'bahan_baku' => BahanBakuModel::all(),
                    'csrf_token' => csrf_token(),
                ];

                $this->kirim(
                    200,
                    true,
                    'Dashboard resep berhasil diambil.',
                    $data
                );
                break;

            case 'list_menu':
                $this->kirim(
                    200,
                    true,
                    'Daftar resep menu berhasil diambil.',
                    $this->daftarResepMenu()
                );
                break;

            case 'show_menu':
                $menuId = $this->validasiId(
                    $_GET['menu_id'] ?? null,
                    'menu_id'
                );

                $data = $this->detailResepMenu($menuId);

                if ($data === null) {
                    $this->kirim(
                        404,
                        false,
                        'Menu tidak ditemukan.'
                    );

                    return;
                }

                $this->kirim(
                    200,
                    true,
                    'Detail resep menu berhasil diambil.',
                    $data
                );
                break;

            case 'list_addon':
                $this->kirim(
                    200,
                    true,
                    'Daftar resep add-on berhasil diambil.',
                    $this->daftarResepAddon()
                );
                break;

            case 'show_addon':
                $addonId = $this->validasiAddonId(
                    $_GET['addon_id'] ?? null
                );

                $data = $this->detailResepAddon($addonId);

                $this->kirim(
                    200,
                    true,
                    'Detail resep add-on berhasil diambil.',
                    $data
                );
                break;
        }
    }

    /**
     * Menangani seluruh action PUT.
     */
    private function tulis(string $action): void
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
            $this->kirim(
                415,
                false,
                'Content-Type harus application/json.'
            );

            return;
        }

        // Validasi keamanan CSRF.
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

        $items = $this->validasiItems(
            $payload->items ?? null
        );

        switch ($action) {
            case 'update_menu':
                $menuId = $this->validasiId(
                    $_GET['menu_id'] ?? null,
                    'menu_id'
                );

                if ($this->ambilMenu($menuId) === null) {
                    $this->kirim(
                        404,
                        false,
                        'Menu tidak ditemukan.'
                    );

                    return;
                }

                try {
                    ResepMenuModel::simpanResepMenu(
                        $menuId,
                        $items
                    );
                } catch (RuntimeException $e) {
                    if ($e->getMessage() === 'Menu tidak ditemukan.') {
                        $this->kirim(
                            404,
                            false,
                            'Menu tidak ditemukan.'
                        );

                        return;
                    }

                    throw $e;
                }

                $this->kirim(
                    200,
                    true,
                    'Resep menu berhasil diperbarui.',
                    $this->detailResepMenu($menuId)
                );
                break;

            case 'update_addon':
                $addonId = $this->validasiAddonId(
                    $_GET['addon_id'] ?? null
                );

                ResepMenuModel::simpanResepAddon(
                    $addonId,
                    $items
                );

                $this->kirim(
                    200,
                    true,
                    'Resep add-on berhasil diperbarui.',
                    $this->detailResepAddon($addonId)
                );
                break;
        }
    }

    /**
     * Mengambil seluruh menu beserta komposisi resepnya.
     */
    private function daftarResepMenu(): array
    {
        $rows = db()->query("
            SELECT id, nama_menu
              FROM menu
             ORDER BY nama_menu ASC, id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $resep = ResepMenuModel::semuaResepMenu();

        $hasil = [];

        foreach ($rows as $row) {
            $menuId = (int) $row['id'];
            $items = $resep[$menuId] ?? [];

            $hasil[] = [
                'menu_id' => $menuId,
                'nama_menu' => (string) $row['nama_menu'],
                'jumlah_bahan' => count($items),
                'memiliki_resep' => $items !== [],
                'items' => $items,
            ];
        }

        return $hasil;
    }

    /**
     * Mengambil informasi dasar satu menu.
     */
    private function ambilMenu(int $menuId): ?array
    {
        $stmt = db()->prepare("
            SELECT id, nama_menu
              FROM menu
             WHERE id = ?
        ");

        $stmt->execute([$menuId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return [
            'menu_id' => (int) $row['id'],
            'nama_menu' => (string) $row['nama_menu'],
        ];
    }

    /**
     * Mengambil detail resep satu menu.
     */
    private function detailResepMenu(int $menuId): ?array
    {
        $menu = $this->ambilMenu($menuId);

        if ($menu === null) {
            return null;
        }

        $items = ResepMenuModel::untukMenu($menuId);

        return [
            'menu_id' => $menu['menu_id'],
            'nama_menu' => $menu['nama_menu'],
            'jumlah_bahan' => count($items),
            'memiliki_resep' => $items !== [],
            'items' => $items,
        ];
    }

    /**
     * Mengambil seluruh add-on beserta resep dan ketersediaannya.
     */
    private function daftarResepAddon(): array
    {
        $options = customization_options(true);

        $resep = ResepMenuModel::semuaAddon();

        $hasil = [];

        foreach ($options['addons']['items'] as $addon) {
            $addonId = (string) $addon['id'];
            $items = $resep[$addonId] ?? [];

            $tersedia = true;

            foreach ($items as $item) {
                if (
                    !$item['aktif']
                    || (int) round($item['stok'] * 100)
                        < (int) round($item['takaran'] * 100)
                ) {
                    $tersedia = false;
                    break;
                }
            }

            $hasil[] = [
                'addon_id' => $addonId,
                'label' => (string) $addon['label'],
                'price' => (int) $addon['price'],
                'tersedia' => $tersedia,
                'jumlah_bahan' => count($items),
                'memiliki_resep' => $items !== [],
                'items' => $items,
            ];
        }

        return $hasil;
    }

    /**
     * Mengambil detail resep satu add-on.
     */
    private function detailResepAddon(string $addonId): array
    {
        foreach ($this->daftarResepAddon() as $addon) {
            if ($addon['addon_id'] === $addonId) {
                return $addon;
            }
        }

        throw new InvalidArgumentException(
            'ID add-on tidak dikenal.'
        );
    }

    /**
     * Validasi ID menu dan bahan baku.
     */
    private function validasiId($value, string $field): int
    {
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
     * Validasi ID add-on berdasarkan konfigurasi sistem.
     */
    private function validasiAddonId($value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException(
                'Parameter addon_id tidak valid.'
            );
        }

        $value = trim($value);

        $validIds = array_column(
            customization_options(true)['addons']['items'],
            'id'
        );

        if (!in_array($value, $validIds, true)) {
            throw new InvalidArgumentException(
                'ID add-on tidak dikenal.'
            );
        }

        return $value;
    }

    /**
     * Validasi seluruh komposisi resep dari JSON.
     */
    private function validasiItems($items): array
    {
        if (!is_array($items) || $items === []) {
            throw new InvalidArgumentException(
                'Items wajib berupa array dan minimal berisi satu bahan baku.'
            );
        }

        $hasil = [];
        $bahanIds = [];

        foreach ($items as $item) {
            if (!$item instanceof stdClass) {
                throw new InvalidArgumentException(
                    'Format komponen resep tidak valid.'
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
                    'Bahan baku tidak boleh duplikat dalam satu resep.'
                );
            }

            $takaran = $this->validasiTakaran(
                $item->takaran ?? null
            );

            $bahanIds[$bahanId] = true;

            $hasil[] = [
                'bahan_baku_id' => $bahanId,
                'takaran' => $takaran,
            ];
        }

        $bahanMap = BahanBakuModel::findByIds(
            array_keys($bahanIds)
        );

        if (count($bahanMap) !== count($bahanIds)) {
            throw new InvalidArgumentException(
                'Ada bahan baku di resep yang tidak ditemukan.'
            );
        }

        return $hasil;
    }

    /**
     * Validasi nilai takaran.
     */
    private function validasiTakaran($value): float
    {
        if (!is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException(
                'Field takaran harus berupa angka.'
            );
        }

        $takaran = (float) $value;

        if (
            !is_finite($takaran)
            || $takaran <= 0
            || $takaran > self::MAKS_TAKARAN
        ) {
            throw new InvalidArgumentException(
                'Takaran bahan baku berada di luar batas yang diizinkan.'
            );
        }

        if (abs($takaran - round($takaran, 2)) > 0.000000001) {
            throw new InvalidArgumentException(
                'Takaran bahan baku maksimal dua angka desimal.'
            );
        }

        if (round($takaran, 2) <= 0) {
            throw new InvalidArgumentException(
                'Takaran per serving harus lebih besar dari 0.'
            );
        }

        return round($takaran, 2);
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