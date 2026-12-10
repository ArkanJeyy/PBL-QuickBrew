<?php

final class MenuController
{
    /**
     * GET /api/pelanggan/menu.php
     * Mengambil seluruh menu aktif dalam format JSON.
     */
    public function index(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        // Pastikan endpoint hanya menerima GET.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            header('Allow: GET');
            http_response_code(405);

            echo json_encode([
                'success' => false,
                'message' => 'Method tidak diizinkan.',
                'data' => null,
            ]);

            return;
        }

        try {
            // Guard verifikasi lokasi pelanggan.
            if (!GeofenceService::sesiValid()) {
                http_response_code(403);

                echo json_encode([
                    'success' => false,
                    'message' => 'Verifikasi lokasi diperlukan sebelum melihat menu.',
                    'data' => [
                        'kode' => 'lokasi_belum_terverifikasi',
                    ],
                ], JSON_UNESCAPED_UNICODE);

                return;
            }

            if (isset($_GET['id'])) {
                $id = (int) $_GET['id'];
                $menus = MenuModel::findByIds([$id]);
            } elseif (isset($_GET['category'])) {
                $categorySlug = slugify($_GET['category']);
                $allMenus = MenuModel::allForApi();

                $menus = array_values(array_filter(
                    $allMenus,
                    fn($m) => $m['category'] === $categorySlug
                ));
            } else {
                $menus = MenuModel::allForApi();
            }

            $options = customization_options();

            http_response_code(200);

            echo json_encode([
                'success' => true,
                'message' => 'Data menu berhasil diambil.',
                'data' => $menus,
                'customization_options' => $options,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        } catch (Throwable $e) {
            error_log('[QuickBrew API Menu] ' . $e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'data' => null,
            ]);
        }
    }
}