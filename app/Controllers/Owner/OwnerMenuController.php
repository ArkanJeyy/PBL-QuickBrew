<?php
/**
 * Controller Halaman Menu & Kustomisasi Owner (?page=owner-menu).
 * Khusus lapisan Frontend Owner (role: 'admin'):
 *  - Merender halaman manajemen menu & kustomisasi sesuai desain Figma.
 *  - Menyediakan helper upload foto menu ke public/assets/images/menu/ dengan validasi MIME & CSRF
 *    agar terintegrasi mulus dengan endpoint JSON /api/admin/menu.php di semua perangkat.
 */
final class OwnerMenuController
{
    /** Ukuran maksimal file foto menu (2 MB). */
    private const MAKS_UKURAN_FOTO = 2097152;

    /** Pemetaan MIME asli ke ekstensi file yang diizinkan. */
    private const MIME_FOTO_VALID = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    private function kirimJson(int $kode, array $payload): void
    {
        http_response_code($kode);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Ambil jumlah pesanan menunggu pembayaran hari ini untuk indikator lonceng topbar Owner.
     */
    private function hitungBelumBayarHariIni(): int
    {
        try {
            $stmt = db()->query("
                SELECT COUNT(*)::int
                  FROM pemesanan
                 WHERE status_pemesanan = 'menunggu_pembayaran'
                   AND waktu_pemesanan >= CURRENT_DATE
                   AND waktu_pemesanan < CURRENT_DATE + INTERVAL '1 day'
            ");
            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Handler upload file foto menu dari perangkat pengguna (POST ?page=owner-menu&action=upload-foto).
     */
    private function uploadFoto(): void
    {
        $staf = wajib_role_api(['admin'], false);
        if (empty($staf)) {
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->kirimJson(405, [
                'success' => false,
                'message' => 'Metode tidak diizinkan, gunakan POST.',
            ]);
            return;
        }

        $token = (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!csrf_check($token)) {
            $this->kirimJson(403, [
                'success' => false,
                'message' => 'Sesi keamanan kedaluwarsa. Muat ulang halaman lalu coba lagi.',
            ]);
            return;
        }

        if (empty($_FILES['photo']) || !is_array($_FILES['photo'])) {
            $this->kirimJson(422, [
                'success' => false,
                'message' => 'File foto belum dipilih.',
            ]);
            return;
        }

        $file  = $_FILES['photo'];
        $err   = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $size  = (int) ($file['size'] ?? 0);
        $tmp   = (string) ($file['tmp_name'] ?? '');

        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || $size > self::MAKS_UKURAN_FOTO) {
            $this->kirimJson(422, [
                'success' => false,
                'message' => 'Ukuran foto maksimal 2 MB.',
            ]);
            return;
        }

        if ($err !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
            $this->kirimJson(422, [
                'success' => false,
                'message' => 'Gagal mengunggah file foto. Silakan pilih ulang gambar.',
            ]);
            return;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) $finfo->file($tmp);
        if (!isset(self::MIME_FOTO_VALID[$mime])) {
            $this->kirimJson(422, [
                'success' => false,
                'message' => 'Format foto harus JPG, PNG, atau WEBP.',
            ]);
            return;
        }

        $targetDir = APP_ROOT . '/public/assets/images/menu';
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            $this->kirimJson(500, [
                'success' => false,
                'message' => 'Direktori penyimpanan foto tidak tersedia di server.',
            ]);
            return;
        }

        $namaDasar = slugify((string) ($_POST['menu_name'] ?? 'menu'));
        if ($namaDasar === '') {
            $namaDasar = 'menu';
        }
        $namaDasar = substr($namaDasar, 0, 48);
        $ext       = self::MIME_FOTO_VALID[$mime];
        $filename  = $namaDasar . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destPath  = $targetDir . '/' . $filename;

        if (!move_uploaded_file($tmp, $destPath)) {
            $this->kirimJson(500, [
                'success' => false,
                'message' => 'Gagal menyimpan file foto ke server.',
            ]);
            return;
        }

        $relPath = 'images/menu/' . $filename;
        $this->kirimJson(200, [
            'success'  => true,
            'message'  => 'Foto menu berhasil diunggah.',
            'data'     => [
                'filename' => $filename,
                'image'    => $relPath,
                'url'      => asset($relPath),
            ],
        ]);
    }

    /**
     * Halaman utama Menu & Kustomisasi Owner (?page=owner-menu).
     */
    public function index(): void
    {
        $action = (string) ($_GET['action'] ?? '');
        if ($action === 'upload-foto') {
            $this->uploadFoto();
            return;
        }

        $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
            || (($_GET['ajax'] ?? '') === '1');

        $staf = $isAjax ? wajib_role_api(['admin'], false) : wajib_staf(['admin']);
        if (empty($staf)) {
            return;
        }

        $menus             = MenuModel::allForAdmin();
        $categoriesMap     = MenuModel::categories();
        $customizations    = customization_options();
        $kustomisasiGroups = class_exists('KustomisasiModel', false) ? KustomisasiModel::all(true) : [];
        $belumBayarCnt     = $this->hitungBelumBayarHariIni();

        if ($isAjax) {
            $this->kirimJson(200, [
                'success'        => true,
                'menus'          => $menus,
                'categories'     => $categoriesMap,
                'customizations' => $customizations,
                'kustomisasi'    => $kustomisasiGroups,
            ]);
            return;
        }

        view('owner/menu', [
            'user'              => $staf,
            'menus'             => $menus,
            'categoriesMap'     => $categoriesMap,
            'customizations'    => $customizations,
            'kustomisasiGroups' => $kustomisasiGroups,
            'belumBayarCnt'     => $belumBayarCnt,
        ]);
    }
}
