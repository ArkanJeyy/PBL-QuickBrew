<?php

/**
 * Controller API laporan penjualan khusus admin.
 * Menggunakan LaporanModel untuk pengolahan data penjualan.
 */
final class AdminLaporanController
{
    public function index(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        // Hanya admin yang dapat mengakses laporan.
        if (!wajib_admin_api()) {
            return;
        }

        // API laporan bersifat read-only.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            header('Allow: GET');

            $this->kirim(
                405,
                false,
                'Method tidak diizinkan, gunakan GET.'
            );
            return;
        }

        try {
            $action = $_GET['action'] ?? 'dashboard';
            $dari = $_GET['dari'] ?? '';
            $sampai = $_GET['sampai'] ?? '';

            $actions = [
                'ringkasan',
                'harian',
                'menu_terlaris',
                'per_jam',
                'per_metode',
                'per_kategori',
                'dashboard',
            ];

            if (!is_string($action)
                || !in_array($action, $actions, true)) {
                throw new InvalidArgumentException(
                    'Action laporan tidak valid.'
                );
            }

            if (!is_string($dari) || !is_string($sampai)
                || $dari === '' || $sampai === '') {
                throw new InvalidArgumentException(
                    'Parameter dari dan sampai wajib diisi.'
                );
            }

            // Filter khusus laporan menu terlaris.
            $limit = 10;
            $kategoriId = null;

            if (in_array($action, ['menu_terlaris', 'dashboard'], true)) {
                if (isset($_GET['limit'])) {
                    $limit = filter_var(
                        $_GET['limit'],
                        FILTER_VALIDATE_INT,
                        [
                            'options' => [
                                'min_range' => 1,
                                'max_range' => LaporanModel::MAKS_LIMIT_MENU,
                            ],
                        ]
                    );

                    if ($limit === false) {
                        throw new InvalidArgumentException(
                            'Limit harus berupa bilangan bulat antara 1 dan 100.'
                        );
                    }
                }

                if (isset($_GET['kategori_id'])) {
                    $kategoriId = filter_var(
                        $_GET['kategori_id'],
                        FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 1]]
                    );

                    if ($kategoriId === false) {
                        throw new InvalidArgumentException(
                            'Kategori ID harus berupa bilangan bulat positif.'
                        );
                    }
                }
            }

            // Ambil laporan sesuai action.
            $data = match ($action) {
                'ringkasan' => LaporanModel::ringkasanPeriode(
                    $dari, $sampai
                ),

                'harian' => LaporanModel::harian(
                    $dari, $sampai
                ),

                'menu_terlaris' => LaporanModel::menuTerlaris(
                    $dari, $sampai, $limit, $kategoriId
                ),

                'per_jam' => LaporanModel::perJam(
                    $dari, $sampai
                ),

                'per_metode' => LaporanModel::perMetode(
                    $dari, $sampai
                ),

                'per_kategori' => LaporanModel::perKategori(
                    $dari, $sampai
                ),

                'dashboard' => [
                    'ringkasan' => LaporanModel::ringkasanPeriode(
                        $dari, $sampai
                    ),
                    'harian' => LaporanModel::harian(
                        $dari, $sampai
                    ),
                    'menu_terlaris' => LaporanModel::menuTerlaris(
                        $dari, $sampai, $limit, $kategoriId
                    ),
                    'per_jam' => LaporanModel::perJam(
                        $dari, $sampai
                    ),
                    'per_metode' => LaporanModel::perMetode(
                        $dari, $sampai
                    ),
                    'per_kategori' => LaporanModel::perKategori(
                        $dari, $sampai
                    ),
                ],
            };

            $this->kirim(
                200,
                true,
                'Laporan penjualan berhasil diambil.',
                $data
            );

        } catch (InvalidArgumentException $e) {
            $this->kirim(400, false, $e->getMessage());

        } catch (Throwable $e) {
            error_log(
                '[QuickBrew API Laporan] ' . $e->getMessage()
            );

            $this->kirim(
                500,
                false,
                'Terjadi kesalahan pada server.'
            );
        }
    }

    /**
     * Mengirim response JSON API.
     */
    private function kirim(
        int $status,
        bool $success,
        string $message,
        ?array $data = null
    ): void {
        http_response_code($status);

        echo json_encode([
            'success' => $success,
            'message' => $message,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
