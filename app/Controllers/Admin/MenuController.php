<?php

/**
 * Admin MenuController - CRUD API for menu management (admin only).
 *
 * Endpoints (access via public/api/admin_menu.php):
 *   GET    /api/admin_menu                     -> index()   (list all menus)
 *   GET    /api/admin_menu?action=show&id=ID   -> show()    (single menu detail)
 *   POST   /api/admin_menu                     -> store()   (create new menu)
 *   PUT    /api/admin_menu?action=update&id=ID -> update() (update existing menu)
 *   DELETE /api/admin_menu?action=delete&id=ID -> destroy() (delete menu)
 *
 * All actions require admin role. Uses wajib_admin_api() guard defined in helpers.php.
 */
final class AdminMenuController
{
    /** List all menus (admin view). */
    public function index(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        // Ensure admin access
        if (!wajib_admin_api()) {
            return; // guard already sent response
        }

        try {
            $menus = MenuModel::allForAdmin();
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'Daftar menu berhasil diambil.',
                'data'    => $menus,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            error_log('[QuickBrew API AdminMenu index] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'data'    => null,
            ], JSON_UNESCAPED_UNICODE);
        }
    }

    /** Mengambil token CSRF untuk operasi perubahan menu. */
    public function csrf(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (!wajib_admin_api()) {
            return;
        }

        http_response_code(200);

        echo json_encode([
            'success' => true,
            'message' => 'Token CSRF berhasil diambil.',
            'data' => [
                'csrf_token' => csrf_token(),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    /** Show single menu detail. */
    public function show(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!wajib_admin_api()) {
            return;
        }

        $id = filter_var(
            $_GET['id'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 2147483647,
                ],
            ]
        );

        if ($id === false) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Parameter id tidak valid.',
                'data'    => null,
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $menu = MenuModel::findByIds([$id]);
            $menu = $menu[$id] ?? null;
            if ($menu === null) {
                http_response_code(404);
                echo json_encode([
                    'success' => false,
                    'message' => 'Menu tidak ditemukan.',
                    'data'    => null,
                ], JSON_UNESCAPED_UNICODE);
                return;
            }
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'Detail menu berhasil diambil.',
                'data'    => $menu,
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            error_log('[QuickBrew API AdminMenu show] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'data'    => null,
            ], JSON_UNESCAPED_UNICODE);
        }
    }

    /** Create new menu entry. */
    public function store(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!wajib_admin_api()) {
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode([
                'success' => false,
                'message' => 'Method tidak diizinkan, gunakan POST.',
                'data'    => null,
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!$this->validasiCsrf()) {
            return;
        }

        $input = $this->bacaJson();

        if ($input === null) {
            return;
        }

        if (!$this->validasiInput($input, true)) {
            return;
        }

        $name        = trim((string) $input['name']);
        $price       = (int) $input['price'];
        $category    = trim((string) $input['category']); // slug or name
        $description = trim((string) ($input['description'] ?? ''));
        $image       = trim((string) ($input['image'] ?? ''));
        $stock       = isset($input['stock']) ? (int) $input['stock'] : 0;
        $active      = $input['active'] ?? true;

        try {
            // Resolve category id using MenuModel::categories() (slug => name)
            $categoryMap = MenuModel::categories(); // slug => name
            $catSlug = slugify($category);
            $categoryId = null;
            foreach ($categoryMap as $slug => $catName) {
                if ($slug === $catSlug) {
                    // Find id by name
                    $stmt = db()->prepare('SELECT id FROM kategori WHERE nama_kategori = ?');
                    $stmt->execute([$catName]);
                    $row = $stmt->fetch();
                    if ($row) {
                        $categoryId = (int) $row['id'];
                    }
                    break;
                }
            }
            if ($categoryId === null) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => "Kategori '{$category}' tidak ditemukan.",
                    'data'    => null,
                ], JSON_UNESCAPED_UNICODE);
                return;
            }

            $stmt = db()->prepare(
                'INSERT INTO menu (kategori_id, nama_menu, harga, gambar, deskripsi, stok, aktif) VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id'
            );
            $stmt->execute([
                $categoryId,
                $name,
                $price,
                $image,
                $description,
                $stock,
                $active ? 'TRUE' : 'FALSE',
            ]);
            $newId = (int) $stmt->fetchColumn();

            http_response_code(201);
            echo json_encode([
                'success' => true,
                'message' => 'Menu berhasil dibuat.',
                'data'    => ['id' => $newId],
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            error_log('[QuickBrew API AdminMenu store] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'data'    => null,
            ], JSON_UNESCAPED_UNICODE);
        }
    }

    /** Update existing menu. */
    public function update(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!wajib_admin_api()) {
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'PUT' && $_SERVER['REQUEST_METHOD'] !== 'PATCH') {
            http_response_code(405);
            echo json_encode([
                'success' => false,
                'message' => 'Method tidak diizinkan, gunakan PUT/PATCH.',
                'data'    => null,
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!$this->validasiCsrf()) {
            return;
        }

        $id = isset($_GET['id']) ? (int) $_GET['id'] : null;
        if ($id === null || $id <= 0) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Parameter id tidak valid.',
                'data'    => null,
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $input = $this->bacaJson();

        if ($input === null) {
            return;
        }

        if (!$this->validasiInput($input)) {
            return;
        }

        // Build dynamic SET clause
        $fields = [];
        $params = [];
        $allowed = ['name' => 'nama_menu', 'price' => 'harga', 'category' => 'kategori_id', 'description' => 'deskripsi', 'image' => 'gambar', 'stock' => 'stok', 'active' => 'aktif'];
        foreach ($allowed as $key => $col) {
            if (array_key_exists($key, $input)) {
                if ($key === 'category') {
                    // Resolve category id lewat PHP (bukan di dalam SQL)
                    $categoryMap = MenuModel::categories();
                    $catSlug     = slugify((string) $input[$key]);
                    $categoryId  = null;

                    foreach ($categoryMap as $slug => $catName) {
                        if ($slug === $catSlug) {
                            $stmtCat = db()->prepare('SELECT id FROM kategori WHERE nama_kategori = ?');
                            $stmtCat->execute([$catName]);
                            $catRow = $stmtCat->fetch();
                            if ($catRow) {
                                $categoryId = (int) $catRow['id'];
                            }
                            break;
                        }
                    }

                    if ($categoryId === null) {
                        http_response_code(400);
                        echo json_encode([
                            'success' => false,
                            'message' => "Kategori '{$catSlug}' tidak ditemukan.",
                            'data'    => null,
                        ], JSON_UNESCAPED_UNICODE);
                        return;
                    }
                    $value = $categoryId;
                } elseif ($key === 'price' || $key === 'stock') {
                    $value = (int) $input[$key];
                } elseif ($key === 'active') {
                    $value = $input[$key] ? 'TRUE' : 'FALSE';
                } else {
                    $value = trim((string) $input[$key]);
                }
                $fields[] = "$col = ?";
                $params[] = $value;
            }
        }
        if (empty($fields)) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Tidak ada field yang dapat diupdate.',
                'data'    => null,
            ], JSON_UNESCAPED_UNICODE);
            return;
        }
        $params[] = $id; // WHERE id = ?

        $sql = 'UPDATE menu SET ' . implode(', ', $fields) . ' WHERE id = ?';
        try {
            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            if ($stmt->rowCount() === 0) {
                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Menu tidak ditemukan.',
                    'data' => null,
                ], JSON_UNESCAPED_UNICODE);

                return;
            }
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'Menu berhasil diupdate.',
                'data'    => ['id' => $id],
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            error_log('[QuickBrew API AdminMenu update] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'data'    => null,
            ], JSON_UNESCAPED_UNICODE);
        }
    }

    /** Menghapus menu yang belum memiliki riwayat transaksi. */
    public function destroy(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (!wajib_admin_api()) {
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
            header('Allow: DELETE');
            http_response_code(405);

            echo json_encode([
                'success' => false,
                'message' => 'Method tidak diizinkan, gunakan DELETE.',
                'data' => null,
            ], JSON_UNESCAPED_UNICODE);

            return;
        }

        if (!$this->validasiCsrf()) {
            return;
        }

        $id = filter_var(
            $_GET['id'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 2147483647,
                ],
            ]
        );

        if ($id === false) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Parameter id tidak valid.',
                'data' => null,
            ], JSON_UNESCAPED_UNICODE);

            return;
        }

        try {
            $stmt = db()->prepare(
                'DELETE FROM menu WHERE id = ?'
            );

            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Menu tidak ditemukan.',
                    'data' => null,
                ], JSON_UNESCAPED_UNICODE);

                return;
            }

            http_response_code(200);

            echo json_encode([
                'success' => true,
                'message' => 'Menu berhasil dihapus.',
                'data' => ['id' => $id],
            ], JSON_UNESCAPED_UNICODE);

        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23503') {
                http_response_code(409);

                echo json_encode([
                    'success' => false,
                    'message' => 'Menu tidak dapat dihapus karena masih memiliki data terkait. Silakan nonaktifkan menu.',
                    'data' => null,
                ], JSON_UNESCAPED_UNICODE);

                return;
            }

            error_log(
                '[QuickBrew API AdminMenu destroy] '
                . $e->getMessage()
            );

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'data' => null,
            ], JSON_UNESCAPED_UNICODE);

        } catch (Throwable $e) {
            error_log(
                '[QuickBrew API AdminMenu destroy] '
                . $e->getMessage()
            );

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'data' => null,
            ], JSON_UNESCAPED_UNICODE);
        }
    }

    /** Mengunggah foto menu baru. */
    public function upload(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (!wajib_admin_api()) {
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Allow: POST');

            $this->kirimError(
                405,
                'Method tidak diizinkan, gunakan POST.'
            );

            return;
        }

        if (!$this->validasiCsrf()) {
            return;
        }

        // Upload foto wajib menggunakan multipart/form-data.
        $contentType = strtolower(trim(explode(
            ';',
            $_SERVER['CONTENT_TYPE'] ?? ''
        )[0]));

        if ($contentType !== 'multipart/form-data') {
            $this->kirimError(
                415,
                'Content-Type harus multipart/form-data.'
            );

            return;
        }

        // Memastikan field image tersedia.
        $file = $_FILES['image'] ?? null;

        if (!is_array($file)) {
            $this->kirimError(
                400,
                'Foto menu wajib diunggah melalui field image.'
            );

            return;
        }

        try {
            $data = MenuImageHelper::upload($file);

            http_response_code(201);

            echo json_encode([
                'success' => true,
                'message' => 'Foto menu berhasil diunggah.',
                'data'    => $data,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        } catch (InvalidArgumentException $e) {
            $status = (int) $e->getCode();

            if (!in_array($status, [400, 413, 415], true)) {
                $status = 400;
            }

            $this->kirimError($status, $e->getMessage());

        } catch (Throwable $e) {
            error_log(
                '[QuickBrew API AdminMenu upload] '
                . $e->getMessage()
            );

            $this->kirimError(
                500,
                'Terjadi kesalahan saat mengunggah foto menu.'
            );
        }
    }

    /** Memvalidasi token CSRF untuk request perubahan menu. */
    private function validasiCsrf(): bool
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

        if (!csrf_check($token)) {
            http_response_code(403);

            echo json_encode([
                'success' => false,
                'message' => 'Token CSRF tidak valid.',
                'data' => null,
            ], JSON_UNESCAPED_UNICODE);

            return false;
        }

        return true;
    }

    /** Membaca body JSON untuk operasi tambah dan update menu. */
    private function bacaJson(): ?array
    {
        $contentType = strtolower(trim(explode(
            ';',
            $_SERVER['CONTENT_TYPE'] ?? ''
        )[0]));

        if ($contentType !== 'application/json') {
            $this->kirimError(415, 'Content-Type harus application/json.');
            return null;
        }

        $input = json_decode(
            (string) file_get_contents('php://input')
        );

        if (json_last_error() !== JSON_ERROR_NONE
            || !($input instanceof stdClass)) {
            $this->kirimError(400, 'Body JSON tidak valid.');
            return null;
        }

        return (array) $input;
    }

    /** Mengirim respons error JSON. */
    private function kirimError(int $status, string $message): void
    {
        http_response_code($status);

        echo json_encode([
            'success' => false,
            'message' => $message,
            'data' => null,
        ], JSON_UNESCAPED_UNICODE);
    }


    /** Memvalidasi field menu sebelum disimpan ke database. */
    private function validasiInput(
        array $input,
        bool $isCreate = false
    ): bool {
        $allowed = [
            'name',
            'price',
            'category',
            'description',
            'image',
            'stock',
            'active',
        ];

        if ($isCreate) {
            foreach (['name', 'price', 'category'] as $field) {
                if (!array_key_exists($field, $input)) {
                    $this->kirimError(
                        422,
                        "Field '{$field}' wajib diisi."
                    );
                    return false;
                }
            }
        }

        if ($input === []) {
            $this->kirimError(422, 'Data menu tidak boleh kosong.');
            return false;
        }

        foreach ($input as $field => $value) {
            if (!in_array($field, $allowed, true)) {
                $this->kirimError(
                    422,
                    "Field '{$field}' tidak dikenali."
                );
                return false;
            }

            if (in_array($field, ['price', 'stock'], true)) {
                if (!is_int($value)
                    || $value < 0
                    || $value > 2147483647) {
                    $this->kirimError(
                        422,
                        "Field '{$field}' harus berupa integer yang valid."
                    );
                    return false;
                }

                continue;
            }

            if ($field === 'active') {
                if (!is_bool($value)) {
                    $this->kirimError(
                        422,
                        'Field active harus berupa boolean.'
                    );
                    return false;
                }

                continue;
            }

            if (!is_string($value)
                || strpos($value, "\0") !== false) {
                $this->kirimError(
                    422,
                    "Field '{$field}' harus berupa string yang valid."
                );
                return false;
            }

            $value = trim($value);

            if (in_array($field, ['name', 'category'], true)
                && $value === '') {
                $this->kirimError(
                    422,
                    "Field '{$field}' tidak boleh kosong."
                );
                return false;
            }

            $limits = [
                'name' => 150,
                'image' => 255,
            ];

            if (isset($limits[$field])
                && text_cut($value, $limits[$field]) !== $value) {
                $this->kirimError(
                    422,
                    "Field '{$field}' terlalu panjang."
                );
                return false;
            }
        }

        return true;
    }
}
