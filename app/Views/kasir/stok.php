<?php
/** @var array $stok Menu aktif beserta stok jadi dan stok efektif. */
/** @var array $user Staf kasir atau admin yang sedang masuk. */
/** @var bool $untukOwner Halaman stok dibuka dari area Owner. */
$namaStaf = (string) $user['nama'];
$labelPeran = $untukOwner ? 'Owner' : 'Kasir';

// Perhitungan Nilai Ringkasan Stok
$totalMenu = count($stok);
$totalTersedia = 0;
$totalMenipis = 0;
$totalHabis = 0;

foreach ($stok as $item) {
    $qty = (int) $item['stok_efektif'];
    if ($qty === 0) {
        $totalHabis++;
    } elseif ($qty <= 5) {
        $totalMenipis++;
    } else {
        $totalTersedia++;
    }
}

// Format Tanggal Hari Ini dalam Bahasa Indonesia
$bulanIndo = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$tanggalHariIni = 'Hari ini, ' . date('d') . ' ' . ($bulanIndo[(int)date('n')] ?? date('M')) . ' ' . date('Y');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stok <?= e($labelPeran) ?> - QuickBrew</title>
    <?php require __DIR__ . '/../layouts/favicon.php'; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <?php if ($untukOwner): ?>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <?php else: ?>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= e(asset('css/css-kasir/dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/css-kasir/stok.css') . '?v=' . (int) filemtime(APP_ROOT . '/public/assets/css/css-kasir/stok.css')) ?>">
    <?php if ($untukOwner): ?>
        <link rel="stylesheet" href="<?= e(asset('css/css-owner/layout.css') . '?v=' . (int) filemtime(APP_ROOT . '/public/assets/css/css-owner/layout.css')) ?>">
    <?php endif; ?>

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            /* Prefix 'tw-' supaya class Tailwind tidak bentrok dengan class CSS lama */
            prefix: 'tw-',
            theme: {
                extend: {
                    colors: {
                        brand: {
                            DEFAULT: '#5A3E2B',
                            hover:   '#452E1E',
                            light:   '#F4ECE1',
                        },
                        page:    '#FBF8F3',
                        card:    '#FFFFFF',
                        border:  '#EFE8DF',
                        muted:   '#8C7E74',
                        main:    '#2D231C',
                    },
                    fontFamily: {
                        sans: <?= $untukOwner ? "['Plus Jakarta Sans', 'Poppins', 'sans-serif']" : "['Poppins', 'sans-serif']" ?>,
                    },
                    borderRadius: {
                        'xl2': '1rem',
                        'xl3': '1.5rem',
                    },
                },
            },
            /* Cegah Tailwind reset/preflight bertabrakan dgn CSS lama */
            corePlugins: {
                preflight: false,
            },
        }
    </script>
    <style>
        .top-header-divider {
            border-bottom: 1px solid #D9C8B0 !important;
        }
        header.top-header-divider {
            border-top: 0 !important;
            border-left: 0 !important;
            border-right: 0 !important;
            outline: 0 !important;
            box-shadow: none !important;
        }
    </style>
</head>
<body class="halaman-stok <?= $untukOwner ? 'owner-body' : 'tw-font-sans' ?>">
    <?php if ($untukOwner): ?>
        <?php $halamanOwner = 'owner-stok'; require __DIR__ . '/../owner/sidebar.php'; ?>
    <?php else: ?>
    <!-- ==================== SIDEBAR ==================== -->
    <aside class="kasir-sidebar stok-sidebar" aria-label="Navigasi kasir">
        <div class="sidebar-brand">
            <img src="<?= e(asset('images/logo.png')) ?>" alt="QuickBrew Logo" class="brand-logo-img">
            <span class="brand-title">QuickBrew</span>
        </div>

        <nav class="sidebar-nav">
            <a href="<?= e(url('kasir')) ?>" class="nav-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                    <polyline points="9 22 9 12 15 12 15 22"></polyline>
                </svg>
                <span>Dashboard</span>
            </a>
            <a href="<?= e(url('kasir-pesanan')) ?>" class="nav-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="16" y1="13" x2="8" y2="13"></line>
                    <line x1="16" y1="17" x2="8" y2="17"></line>
                    <polyline points="10 9 9 9 8 9"></polyline>
                </svg>
                <span>Pesanan</span>
            </a>
            <a href="<?= e(url('kasir-menu')) ?>" class="nav-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"></path>
                    <path d="M7 2v20"></path>
                    <path d="M21 15V2v0a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"></path>
                </svg>
                <span>Menu</span>
            </a>
            <?php $submenuStokAktif = true; ?>
            <?php require __DIR__ . '/sidebar-stok.php'; ?>
        </nav>

        <div class="sidebar-footer">
            <form action="<?= e(url('logout')) ?>" method="POST" style="margin: 0; width: 100%;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="nav-link logout-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" style="width: 20px; height: 20px;" aria-hidden="true">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                        <polyline points="16 17 21 12 16 7"></polyline>
                        <line x1="21" y1="12" x2="9" y2="12"></line>
                    </svg>
                    <span>Keluar</span>
                </button>
            </form>
        </div>
    </aside>
    <?php endif; ?>

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="kasir-main <?= $untukOwner ? 'owner-main' : 'tw-ml-0 tw-w-full tw-max-w-none !tw-p-0 md:tw-ml-[240px]' ?>">
        <!-- ===== Top Header Bar ===== -->
        <?php if ($untukOwner): ?>
        <header class="owner-topbar">
            <div class="owner-topbar-left">
                <button type="button" class="owner-mobile-menu-btn" id="btnOwnerSidebarToggle"
                        aria-label="Buka menu navigasi" aria-controls="owner-sidebar" aria-expanded="false">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                        <path d="M3 6h18M3 12h18M3 18h18"></path>
                    </svg>
                </button>
            </div>
        <?php else: ?>
        <header class="top-header-divider tw-relative tw-z-30 tw-flex tw-h-16 tw-w-full tw-items-center tw-justify-end !tw-border-b !tw-border-solid !tw-border-[#D9C8B0] tw-bg-page tw-px-8 tw-overflow-visible" style="border-bottom: 1px solid #D9C8B0 !important;">
            <button type="button" class="kasir-mobile-menu-btn" id="btnKasirSidebarToggle" aria-label="Buka menu navigasi" aria-expanded="false">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>
        <?php endif; ?>
            <div class="header-top-row tw-flex tw-items-center tw-gap-4">
                <button type="button" class="btn-icon-bell" title="Notifikasi" aria-label="Notifikasi">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                    <span class="bell-badge"></span>
                </button>

                <!-- Profil staf dengan dropdown -->
                <div class="profile-dropdown-wrapper tw-relative" id="profileDropdownWrapper">
                    <button type="button" class="profile-card" id="profileDropdownBtn" aria-expanded="false" title="Menu Profil <?= e($labelPeran) ?>">
                        <div class="profile-avatar" aria-hidden="true">
                            <?= e(strtoupper(substr($namaStaf, 0, 1))) ?>
                        </div>
                        <div class="profile-info">
                            <span class="profile-name"><?= e($namaStaf) ?></span>
                            <span class="profile-role"><?= e($labelPeran) ?></span>
                        </div>
                        <svg class="chevron-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#8C7E74" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>

                    <div class="profile-dropdown-menu" id="profileDropdownMenu">
                        <?php if (!$untukOwner): ?>
                        <a href="<?= e(url('kasir-profil')) ?>" class="dropdown-item">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <span>Profil Akun</span>
                        </a>
                        <?php endif; ?>
                        <form action="<?= e(url('logout')) ?>" method="POST" style="margin: 0; width: 100%;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button type="submit" class="dropdown-item logout-item">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <line x1="19" y1="12" x2="5" y2="12"></line>
                                    <polyline points="12 19 5 12 12 5"></polyline>
                                </svg>
                                <span>Keluar</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <!-- ===== Area Konten Halaman ===== -->
        <div class="stok-content <?= $untukOwner ? 'owner-content-wrap' : 'tw-px-8 tw-pt-6 tw-pb-10' ?>" data-stok-kasir data-stok-api-bahan="<?= e(BASE_URL . '/api/kasir/bahan.php') ?>">
            <div class="stok-section-header">
                <h1 id="stok-heading" class="stok-page-title <?= $untukOwner ? 'owner-page-title' : 'tw-m-0 tw-text-2xl tw-font-bold tw-text-main' ?>">Stok</h1>
                <?php if (!$untukOwner): ?>
                <?php
                    $stokHariIniIso = date('Y-m-d');
                    $stokKemarinIso = date('Y-m-d', strtotime('-1 day'));
                    $stokMinTglIso  = date('Y-m-d', strtotime('-13 days'));
                    $stokBulanSingk = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
                    $stokFmtTgl = static function (string $iso) use ($stokBulanSingk): string {
                        $ts = strtotime($iso);
                        return $ts ? (date('d', $ts) . ' ' . ($stokBulanSingk[(int) date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts)) : $iso;
                    };
                ?>
                <div class="tw-self-start sm:tw-self-auto">
                    <div class="date-dropdown-wrapper" id="dateDropdownWrapper">
                        <button type="button" class="date-badge pesanan-date-filter" id="dateFilterBtn" data-live-date="1" aria-expanded="false" title="Pintasan tanggal pesanan">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                            <span><?= e($tanggalHariIni) ?></span>
                            <svg class="date-chevron-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="6 9 12 15 18 9"></polyline>
                            </svg>
                        </button>

                        <div class="date-dropdown-menu" id="dateDropdownMenu">
                            <div class="date-dropdown-label">Pintasan Tanggal Pesanan</div>
                            <a href="<?= e(url('kasir-pesanan')) ?>" class="date-preset-item active">
                                <span>Hari Ini</span>
                                <small><?= e($stokFmtTgl($stokHariIniIso)) ?></small>
                            </a>
                            <a href="<?= e(url('kasir-pesanan', ['tanggal' => $stokKemarinIso])) ?>" class="date-preset-item">
                                <span>Kemarin</span>
                                <small><?= e($stokFmtTgl($stokKemarinIso)) ?></small>
                            </a>

                            <div class="date-dropdown-divider"></div>

                            <form action="<?= e(url('kasir-pesanan')) ?>" method="GET" class="date-picker-form">
                                <input type="hidden" name="page" value="kasir-pesanan">
                                <label for="inputFilterTanggal" class="date-dropdown-label">Lihat Pesanan (maks. 14 hari)</label>
                                <input
                                    type="date"
                                    id="inputFilterTanggal"
                                    name="tanggal"
                                    class="date-picker-input"
                                    value="<?= e($stokHariIniIso) ?>"
                                    min="<?= e($stokMinTglIso) ?>"
                                    max="<?= e($stokHariIniIso) ?>"
                                >
                                <button type="submit" class="btn-apply-date">Tampilkan Pesanan</button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($untukOwner): ?>
                <div id="apiToastContainer" aria-live="polite"></div>
            <?php endif; ?>

            <div id="stok-jadi" data-stok-panel="stok-jadi">
            <p class="tw-mb-4 tw-text-sm tw-text-muted">Stok unit jual per menu</p>
            <!-- Empat Kartu Ringkasan -->
            <section class="tw-grid tw-grid-cols-1 sm:tw-grid-cols-2 md:tw-grid-cols-2 lg:tw-grid-cols-4 tw-gap-4 tw-mb-6" aria-label="Ringkasan Stok">
                <!-- Total Menu -->
                <article class="tw-rounded-2xl tw-border tw-border-border tw-bg-white tw-p-5 tw-shadow-sm">
                    <div class="tw-flex tw-items-start tw-gap-3">
                        <div class="tw-flex tw-h-10 tw-w-10 tw-shrink-0 tw-items-center tw-justify-center tw-rounded-full tw-bg-[#5A3E2B] tw-text-white" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="16.5" y1="9.4" x2="7.5" y2="4.21"></line>
                                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                                <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                                <line x1="12" y1="22.08" x2="12" y2="12"></line>
                            </svg>
                        </div>
                        <div class="tw-min-w-0 tw-flex-1">
                            <div class="tw-flex tw-h-10 tw-items-center">
                                <span class="tw-text-sm tw-font-medium tw-text-[#5A3E2B]">Total Menu</span>
                            </div>
                            <div class="tw-mt-3 tw-text-3xl sm:tw-text-4xl tw-font-semibold tw-text-[#5A3E2B]"><?= e($totalMenu) ?></div>
                        </div>
                    </div>
                </article>

                <!-- Tersedia -->
                <article class="tw-rounded-2xl tw-border tw-border-border tw-bg-white tw-p-5 tw-shadow-sm">
                    <div class="tw-flex tw-items-start tw-gap-3">
                        <div class="tw-flex tw-h-10 tw-w-10 tw-shrink-0 tw-items-center tw-justify-center tw-rounded-full tw-bg-[#5A3E2B] tw-text-white" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"></circle>
                                <polyline points="9 12 12 15 16 10"></polyline>
                            </svg>
                        </div>
                        <div class="tw-min-w-0 tw-flex-1">
                            <div class="tw-flex tw-h-10 tw-items-center">
                                <span class="tw-text-sm tw-font-medium tw-text-[#5A3E2B]">Tersedia</span>
                            </div>
                            <div class="tw-mt-3 tw-text-3xl sm:tw-text-4xl tw-font-semibold tw-text-[#5A3E2B]"><?= e($totalTersedia) ?></div>
                        </div>
                    </div>
                </article>

                <!-- Stok Menipis -->
                <article class="tw-rounded-2xl tw-border tw-border-border tw-bg-white tw-p-5 tw-shadow-sm">
                    <div class="tw-flex tw-items-start tw-gap-3">
                        <div class="tw-flex tw-h-10 tw-w-10 tw-shrink-0 tw-items-center tw-justify-center tw-rounded-full tw-bg-[#5A3E2B] tw-text-white" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                                <line x1="12" y1="9" x2="12" y2="13"></line>
                                <line x1="12" y1="17" x2="12.01" y2="17"></line>
                            </svg>
                        </div>
                        <div class="tw-min-w-0 tw-flex-1">
                            <div class="tw-flex tw-h-10 tw-items-center">
                                <span class="tw-text-sm tw-font-medium tw-text-[#5A3E2B]">Stok Menipis</span>
                            </div>
                            <div class="tw-mt-3 tw-text-3xl sm:tw-text-4xl tw-font-semibold tw-text-[#5A3E2B]"><?= e($totalMenipis) ?></div>
                        </div>
                    </div>
                </article>

                <!-- Stok Habis -->
                <article class="tw-rounded-2xl tw-border tw-border-border tw-bg-white tw-p-5 tw-shadow-sm">
                    <div class="tw-flex tw-items-start tw-gap-3">
                        <div class="tw-flex tw-h-10 tw-w-10 tw-shrink-0 tw-items-center tw-justify-center tw-rounded-full tw-bg-[#5A3E2B] tw-text-white" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="15" y1="9" x2="9" y2="15"></line>
                                <line x1="9" y1="9" x2="15" y2="15"></line>
                            </svg>
                        </div>
                        <div class="tw-min-w-0 tw-flex-1">
                            <div class="tw-flex tw-h-10 tw-items-center">
                                <span class="tw-text-sm tw-font-medium tw-text-[#5A3E2B]">Stok Habis</span>
                            </div>
                            <div class="tw-mt-3 tw-text-3xl sm:tw-text-4xl tw-font-semibold tw-text-[#5A3E2B]"><?= e($totalHabis) ?></div>
                        </div>
                    </div>
                </article>
            </section>

            <!-- Kartu Putih Ketersediaan Menu -->
            <section class="tw-rounded-2xl tw-border tw-border-border tw-bg-white tw-p-5 sm:tw-p-6 tw-shadow-sm" aria-labelledby="ketersediaan-heading">
                <div class="tw-mb-4">
                    <h2 id="ketersediaan-heading" class="tw-m-0 tw-text-base sm:tw-text-lg tw-font-bold tw-text-main">Ketersediaan Menu</h2>
                </div>

                <div class="tw-grid tw-grid-cols-1 md:tw-grid-cols-2 tw-gap-3">
                    <?php foreach ($stok as $item): ?>
                        <?php
                        $namaMenu = (string) $item['nama_menu'];
                        $hargaMenu = (float) $item['harga'];
                        $stokMenu = (int) $item['stok_efektif'];
                        $stokJadi = (int) $item['stok_jadi'];
                        $gambarMenu = (string) $item['gambar'];
                        $urlGambar = preg_match('#^https?://#i', $gambarMenu) ? $gambarMenu : asset($gambarMenu);

                        // Status stok: 0 Habis, 1-5 Menipis, selain itu Tersedia
                        if ($stokMenu === 0) {
                            $statusLabel = 'Habis';
                            $statusClass = 'tw-bg-red-100 tw-text-red-500';
                        } elseif ($stokMenu <= 5) {
                            $statusLabel = 'Menipis';
                            $statusClass = 'tw-bg-amber-100 tw-text-amber-700';
                        } else {
                            $statusLabel = 'Tersedia';
                            $statusClass = 'tw-bg-green-100 tw-text-green-600';
                        }
                        ?>
                        <article class="tw-relative tw-flex tw-items-center tw-gap-3 tw-rounded-xl tw-border tw-border-[#EFE6DA] tw-bg-white tw-p-3 tw-shadow-sm<?= $stokMenu === 0 ? ' stok-menu-habis' : '' ?>">
                            <!-- Foto Menu (56x56 object-contain tanpa latar) -->
                            <div class="tw-h-[56px] tw-w-[56px] tw-shrink-0 tw-flex tw-items-center tw-justify-center tw-bg-transparent">
                                <img src="<?= e($urlGambar) ?>" alt="" class="tw-h-[56px] tw-w-[56px] tw-object-contain tw-bg-transparent" loading="lazy">
                            </div>

                            <!-- Detail: Nama, Harga, Jumlah Pcs -->
                            <div class="tw-min-w-0 tw-flex-1 tw-pr-14">
                                <h3 class="tw-truncate tw-text-sm tw-font-semibold tw-text-[#2B1B12]"><?= e($namaMenu) ?></h3>
                                <p class="tw-mt-0.5 tw-text-xs tw-font-semibold tw-text-[#2B1B12]">Rp <?= e(number_format($hargaMenu, 0, ',', '.')) ?></p>
                                <p class="tw-mt-0.5 tw-text-xs tw-text-muted">Stok jadi: <?= e($stokJadi) ?> porsi</p>
                                <p class="tw-mt-0.5 tw-text-xs tw-text-muted">Stok efektif: <?= e($stokMenu) ?> porsi</p>
                                <?php if ($stokJadi > 0 && $stokMenu === 0): ?>
                                    <p class="tw-mt-0.5 tw-text-xs tw-text-muted">Bahan baku tidak mencukupi.</p>
                                <?php endif; ?>
                            </div>

                            <!-- Badge Status (Kanan Atas) -->
                            <span class="tw-absolute tw-right-3 tw-top-3 tw-shrink-0 tw-rounded-full tw-px-2 tw-py-0.5 tw-text-[9px] tw-font-medium <?= e($statusClass) ?>">
                                <?= e($statusLabel) ?>
                            </span>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
            </div>
            <?php require __DIR__ . '/stok-panel.php'; ?>
            <?php require __DIR__ . '/stok-resep.php'; ?>
        </div>
    </main>

    <?php if ($untukOwner): ?>
        <script src="<?= e(asset('js/js-kasir/kasir-common.js')) ?>"></script>
    <?php endif; ?>
    <script type="module" src="<?= e(asset('js/js-kasir/stok.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-kasir/stok.js')) ?>"></script>
</body>
</html>
