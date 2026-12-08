<?php
/**
 * View: Menu & Kustomisasi Owner (?page=owner-menu)
 * Desain mengacu pada Figma "05. Menu & Kustomisasi (Owner)":
 *  - Daftar Menu (Pencarian, Tab Kategori Semua/Makanan/Minuman/Dessert, Grid 4 Kolom, Kebab Edit/Status/Hapus)
 *  - Modal 2 Kolom Tambah / Edit Menu (Informasi Menu + Upload Foto Universal + Kustomisasi Minuman & Topping)
 *  - Modal Konfirmasi Hapus Menu
 *
 * Variabel dari OwnerMenuController::index():
 *   $user, $menus, $categoriesMap, $customizations, $belumBayarCnt
 */
$ownerUser     = is_array($user ?? null) ? $user : [];
$namaOwner     = trim((string) ($ownerUser['nama'] ?? 'Owner')) ?: 'Owner';
$inisial       = strtoupper(substr($namaOwner, 0, 1));
$daftarMenu    = is_array($menus ?? null) ? $menus : [];
$opsiKustom    = is_array($customizations ?? null) ? $customizations : [];
$belumBayarCnt = (int) ($belumBayarCnt ?? 0);

// Susun nilai awal kustomisasi minuman sesuai label & format UI/UX Figma "Tambah Menu"
$sizePrices = is_array($opsiKustom['size']['prices'] ?? null) ? $opsiKustom['size']['prices'] : ['M' => 3000, 'L' => 5000];
$fmtPlusRp  = static fn (int $n): string => '+Rp ' . number_format(max(0, $n), 0, ',', '.');

$defaultSizeStr  = sprintf(
    'S (%s) | M (%s) | L (%s)',
    $fmtPlusRp((int) ($sizePrices['S'] ?? 0)),
    $fmtPlusRp((int) ($sizePrices['M'] ?? 3000)),
    $fmtPlusRp((int) ($sizePrices['L'] ?? 5000))
);
$defaultTypeStr  = 'Dingin | Panas';
$defaultSugarStr = 'Normal Gula | Sedikit Gula | Ekstra Gula';
$defaultIceStr   = 'Normal Es | Sedikit Es | Ekstra Es';

$addonMap = [
    'extra-shot'  => ['label' => 'Extra Shot',  'price' => 4000],
    'grass-jelly' => ['label' => 'Grass Jelly', 'price' => 3000],
    'boba'        => ['label' => 'Boba',        'price' => 3000],
];
foreach (($opsiKustom['addons']['items'] ?? []) as $ad) {
    $aid = (string) ($ad['id'] ?? '');
    if ($aid !== '' && isset($addonMap[$aid])) {
        $addonMap[$aid]['price'] = (int) ($ad['price'] ?? $addonMap[$aid]['price']);
    }
}

$defaultCustomConfig = [
    'size'   => $defaultSizeStr,
    'type'   => $defaultTypeStr,
    'sugar'  => $defaultSugarStr,
    'ice'    => $defaultIceStr,
    'addons' => $addonMap,
];

$fallbackImgUrl = asset('images/logo.png');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu Owner - QuickBrew</title>
    <link rel="icon" type="image/png" href="<?= e($fallbackImgUrl) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/css-kasir/dashboard.css') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/css/css-kasir/dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/css-owner/menu.css') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/css/css-owner/menu.css')) ?>">
</head>
<body class="owner-body">

    <!-- ==================== SIDEBAR OWNER ==================== -->
    <aside class="kasir-sidebar owner-sidebar" aria-label="Navigasi Owner">
        <div class="sidebar-brand">
            <img src="<?= e($fallbackImgUrl) ?>" alt="QuickBrew Logo" class="brand-logo-img">
            <span class="brand-title">QuickBrew</span>
        </div>

        <nav class="sidebar-nav">
            <a href="<?= e(url('owner')) ?>" class="nav-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                    <polyline points="9 22 9 12 15 12 15 22"></polyline>
                </svg>
                <span>Dashboard</span>
            </a>
            <a href="<?= e(url('owner-menu')) ?>" class="nav-link active" aria-current="page">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"></path>
                    <path d="M7 2v20"></path>
                    <path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"></path>
                </svg>
                <span>Menu</span>
            </a>
            <a href="<?= e(url('kasir-stok')) ?>" class="nav-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 8h1a4 4 0 1 1 0 8h-1"></path>
                    <path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z"></path>
                    <line x1="6" y1="2" x2="6" y2="4"></line>
                    <line x1="10" y1="2" x2="10" y2="4"></line>
                    <line x1="14" y1="2" x2="14" y2="4"></line>
                </svg>
                <span>Stok</span>
            </a>
            <a href="#laporan" class="nav-link" data-owner-soon="Laporan">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="16" y1="13" x2="8" y2="13"></line>
                    <line x1="16" y1="17" x2="8" y2="17"></line>
                </svg>
                <span>Laporan</span>
            </a>
            <a href="#pengaturan" class="nav-link" data-owner-soon="Pengaturan">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="3"></circle>
                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                </svg>
                <span>Pengaturan</span>
            </a>
            <a href="#kelola-akun" class="nav-link" data-owner-soon="Kelola Akun">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                </svg>
                <span>Kelola Akun</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <form action="<?= e(url('logout')) ?>" method="POST" style="margin: 0; width: 100%;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="nav-link logout-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" style="width: 20px; height: 20px;">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                        <polyline points="16 17 21 12 16 7"></polyline>
                        <line x1="21" y1="12" x2="9" y2="12"></line>
                    </svg>
                    <span>Keluar</span>
                </button>
            </form>
        </div>
    </aside>

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="kasir-main owner-main"
          id="ownerMenuRoot"
          data-page-url="<?= e(url('owner-menu')) ?>"
          data-upload-url="<?= e(url('owner-menu', ['action' => 'upload-foto'])) ?>"
          data-admin-menu-api="<?= e(BASE_URL . '/api/admin/menu.php') ?>"
          data-assets-base="<?= e(rtrim(asset(''), '/')) ?>"
          data-fallback-img="<?= e($fallbackImgUrl) ?>"
          data-csrf-token="<?= e(csrf_token()) ?>">

        <!-- Top Utility Bar -->
        <header class="owner-topbar">
            <div class="owner-topbar-left">
                <button type="button" class="owner-mobile-menu-btn" id="btnOwnerSidebarToggle" aria-label="Buka menu navigasi">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
            </div>

            <div class="header-top-row">
                <button type="button"
                        class="btn-icon-bell"
                        id="btnOwnerBell"
                        data-pending-count="<?= $belumBayarCnt ?>"
                        title="<?= $belumBayarCnt > 0 ? e($belumBayarCnt . ' pesanan belum dibayar hari ini') : 'Tidak ada pesanan menunggu pembayaran' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                    <span class="bell-badge" id="ownerBellBadge"<?= $belumBayarCnt > 0 ? '' : ' style="display:none;"' ?>></span>
                </button>

                <div class="profile-dropdown-wrapper" id="profileDropdownWrapper">
                    <button type="button" class="profile-card" id="profileDropdownBtn" aria-expanded="false" title="Menu Profil Owner">
                        <div class="profile-avatar"><?= e($inisial) ?></div>
                        <div class="profile-info">
                            <span class="profile-name"><?= e($namaOwner) ?></span>
                            <span class="profile-role">Owner</span>
                        </div>
                        <svg class="chevron-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#8C7E74" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>

                    <div class="profile-dropdown-menu" id="profileDropdownMenu">
                        <a href="<?= e(url('kasir-profil')) ?>" class="dropdown-item">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <span>Profil Akun</span>
                        </a>
                        <a href="<?= e(url('kasir')) ?>" class="dropdown-item">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                                <line x1="8" y1="21" x2="16" y2="21"></line>
                                <line x1="12" y1="17" x2="12" y2="21"></line>
                            </svg>
                            <span>Buka Mode Kasir</span>
                        </a>
                        <form action="<?= e(url('logout')) ?>" method="POST" style="margin: 0; width: 100%;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button type="submit" class="dropdown-item logout-item">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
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

        <div class="owner-content-wrap">
            <!-- Page Header: Judul + Tombol Tambah Menu -->
            <div class="owner-menu-header">
                <div>
                    <h1 class="owner-page-title">Menu</h1>
                    <p class="owner-page-sub">Kelola daftar menu yang tersedia di kafe.</p>
                </div>

                <button type="button" class="btn-owner-add-menu" id="btnOpenAddMenu">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    <span>Tambah Menu</span>
                </button>
            </div>

            <div id="apiToastContainer" aria-live="polite"></div>

            <!-- Toolbar Pencarian & Filter Kategori (Sesuai Figma: Semua, Makanan, Minuman, Dessert) -->
            <section class="owner-menu-toolbar" aria-label="Pencarian dan Filter Kategori">
                <div class="owner-search-box">
                    <svg class="owner-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    <input type="search"
                           id="ownerMenuSearch"
                           class="owner-search-input"
                           placeholder="Cari menu..."
                           autocomplete="off"
                           aria-label="Cari menu">
                </div>

                <div class="owner-category-tabs" id="ownerCategoryTabs" role="tablist" aria-label="Filter kategori menu">
                    <button type="button" class="owner-cat-tab active" data-category="all" role="tab" aria-selected="true">Semua</button>
                    <button type="button" class="owner-cat-tab" data-category="makanan" role="tab" aria-selected="false">Makanan</button>
                    <button type="button" class="owner-cat-tab" data-category="minuman" role="tab" aria-selected="false">Minuman</button>
                    <button type="button" class="owner-cat-tab" data-category="dessert" role="tab" aria-selected="false">Dessert</button>
                </div>
            </section>

            <!-- Grid Daftar Kartu Menu (4 Kolom Desktop) -->
            <section class="owner-menu-grid" id="ownerMenuGrid" aria-label="Daftar Menu">
                <?php if ($daftarMenu === []): ?>
                    <div class="owner-menu-empty">
                        <p class="owner-menu-empty-title">Belum ada menu yang terdaftar.</p>
                        <p class="owner-menu-empty-sub">Klik tombol <strong>+ Tambah Menu</strong> di kanan atas untuk menambahkan menu pertama.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($daftarMenu as $item):
                        $idMenu      = (int) ($item['id'] ?? 0);
                        $namaMenu    = (string) ($item['name'] ?? '');
                        $katSlug     = (string) ($item['category'] ?? 'minuman');
                        $hargaMenu   = (int) ($item['price'] ?? 0);
                        $deskMenu    = (string) ($item['description'] ?? '');
                        $imgRel      = (string) ($item['image'] ?? 'images/logo.png');
                        $imgUrl      = preg_match('#^https?://#i', $imgRel) ? $imgRel : asset($imgRel);
                        $isAvailable = ($item['status'] ?? 'available') === 'available' && !empty($item['active'] ?? true);
                    ?>
                        <article class="owner-menu-card"
                                 data-menu-id="<?= $idMenu ?>"
                                 data-category="<?= e($katSlug) ?>"
                                 data-name="<?= e(strtolower($namaMenu)) ?>">
                            <div class="owner-card-kebab-wrap">
                                <button type="button"
                                        class="owner-kebab-btn"
                                        aria-label="Aksi untuk <?= e($namaMenu) ?>"
                                        aria-haspopup="menu"
                                        aria-expanded="false">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        <circle cx="12" cy="5" r="2"></circle>
                                        <circle cx="12" cy="12" r="2"></circle>
                                        <circle cx="12" cy="19" r="2"></circle>
                                    </svg>
                                </button>
                                <div class="owner-kebab-menu" role="menu">
                                    <button type="button" class="owner-kebab-item act-edit-menu" data-menu-id="<?= $idMenu ?>" role="menuitem">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 20h9"></path>
                                            <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path>
                                        </svg>
                                        <span>Edit Menu</span>
                                    </button>
                                    <button type="button" class="owner-kebab-item act-toggle-status" data-menu-id="<?= $idMenu ?>" role="menuitem">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <polyline points="20 6 9 17 4 12"></polyline>
                                        </svg>
                                        <span><?= $isAvailable ? 'Tandai Habis' : 'Tandai Tersedia' ?></span>
                                    </button>
                                    <button type="button" class="owner-kebab-item is-danger act-delete-menu" data-menu-id="<?= $idMenu ?>" role="menuitem">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <polyline points="3 6 5 6 21 6"></polyline>
                                            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                        </svg>
                                        <span>Hapus Menu</span>
                                    </button>
                                </div>
                            </div>

                            <div class="owner-card-thumb-wrap">
                                <img src="<?= e($imgUrl) ?>"
                                     alt="<?= e($namaMenu) ?>"
                                     class="owner-card-thumb"
                                     loading="lazy"
                                     data-fallback="<?= e($fallbackImgUrl) ?>">
                            </div>

                            <h2 class="owner-card-title"><?= e($namaMenu) ?></h2>
                            <p class="owner-card-desc"><?= e($deskMenu !== '' ? $deskMenu : '-') ?></p>

                            <div class="owner-card-footer">
                                <span class="owner-card-price"><?= e(format_rupiah($hargaMenu)) ?></span>
                                <span class="owner-status-pill <?= $isAvailable ? 'is-available' : 'is-soldout' ?>">
                                    <?= $isAvailable ? 'Tersedia' : 'Habis' ?>
                                </span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <!-- ==================== MODAL TAMBAH / EDIT MENU (2 KOLOM SESUAI FIGMA) ==================== -->
    <div class="modal-overlay owner-modal-overlay" id="ownerMenuModal" role="dialog" aria-modal="true" aria-labelledby="ownerMenuModalTitle">
        <div class="modal-box owner-menu-modal-box">
            <div class="owner-modal-header">
                <div>
                    <h2 class="owner-modal-title" id="ownerMenuModalTitle">Tambah Menu</h2>
                    <p class="owner-modal-subtitle" id="ownerMenuModalSub">Lengkapi informasi menu baru.</p>
                </div>
                <button type="button" class="owner-modal-close" id="btnCloseMenuModal" aria-label="Tutup modal">&times;</button>
            </div>

            <form id="ownerMenuForm" class="owner-menu-form" novalidate>
                <input type="hidden" id="menuFormId" value="">
                <input type="hidden" id="menuExistingImage" value="">
                <input type="hidden" id="menuExistingStock" value="50">

                <div class="owner-form-columns">
                    <!-- KOLOM KIRI: Informasi Menu -->
                    <div class="owner-form-col">
                        <h3 class="owner-col-heading">Informasi Menu</h3>

                        <div class="owner-field">
                            <label for="inputMenuName" class="owner-label">Nama Menu</label>
                            <input type="text"
                                   id="inputMenuName"
                                   class="owner-input"
                                   maxlength="150"
                                   placeholder="Masukkan nama menu"
                                   required>
                        </div>

                        <div class="owner-field">
                            <label for="inputMenuCategory" class="owner-label">Kategori</label>
                            <select id="inputMenuCategory" class="owner-select" required>
                                <option value="">Pilih kategori</option>
                                <option value="minuman">Minuman</option>
                                <option value="makanan">Makanan</option>
                                <option value="dessert">Dessert</option>
                            </select>
                        </div>

                        <div class="owner-field">
                            <label for="inputMenuPrice" class="owner-label">Harga Dasar (Rp)</label>
                            <input type="text"
                                   id="inputMenuPrice"
                                   class="owner-input"
                                   inputmode="numeric"
                                   autocomplete="off"
                                   placeholder="Masukkan harga dasar"
                                   required>
                        </div>

                        <div class="owner-field">
                            <label for="inputMenuDesc" class="owner-label">Deskripsi</label>
                            <input type="text"
                                   id="inputMenuDesc"
                                   class="owner-input"
                                   maxlength="400"
                                   placeholder="Tuliskan deskripsi menu">
                        </div>

                        <div class="owner-field">
                            <span class="owner-label">Foto</span>
                            <div class="owner-photo-dropzone" id="photoUploadDropzone">
                                <input type="file"
                                       id="inputMenuPhoto"
                                       class="sr-only-file"
                                       accept="image/jpeg,image/png,image/webp">

                                <div class="owner-photo-preview" id="photoPreviewWrap" style="display:none;">
                                    <img src="<?= e($fallbackImgUrl) ?>" alt="Pratinjau foto menu" id="photoPreviewImg" class="owner-photo-preview-img">
                                    <div class="owner-photo-preview-meta">
                                        <span class="owner-photo-filename" id="photoPreviewName">foto-menu.png</span>
                                        <button type="button" class="btn-photo-clear" id="btnClearPhoto">Hapus pilihan</button>
                                    </div>
                                </div>

                                <p class="owner-photo-hint" id="photoEmptyHint">Pilih foto menu, JPG / PNG</p>
                                <button type="button" class="btn-pick-photo" id="btnPickPhoto">Pilih Foto</button>
                            </div>
                        </div>

                        <div class="owner-field">
                            <label for="inputMenuStatus" class="owner-label">Ketersediaan</label>
                            <select id="inputMenuStatus" class="owner-select">
                                <option value="">Pilih Status</option>
                                <option value="available">Tersedia</option>
                                <option value="soldout">Habis</option>
                            </select>
                        </div>
                    </div>

                    <!-- KOLOM KANAN: Kustomisasi Minuman & Tambahan / Topping -->
                    <div class="owner-form-col">
                        <div class="owner-custom-head">
                            <h3 class="owner-col-heading">Kustomisasi Minuman</h3>
                            <p class="owner-col-subheading" id="customCategorySub">Konfigurasi ukuran dan tambahan harga untuk minuman.</p>
                        </div>

                        <fieldset id="drinkCustomFieldset" class="owner-custom-fieldset">
                            <!-- 1. Ukuran (Tombol Toggle Pill + Tambahan Harga M & L) -->
                            <div class="owner-field">
                                <span class="owner-label">Ukuran</span>
                                <div class="owner-pill-grid cols-3" role="group" aria-label="Pilihan ukuran minuman">
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="size" data-cust-val="S" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>S</span>
                                    </button>
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="size" data-cust-val="M" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>M</span>
                                    </button>
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="size" data-cust-val="L" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>L</span>
                                    </button>
                                </div>
                                <div class="owner-size-prices-row">
                                    <div class="owner-mini-price-col">
                                        <label for="inputSizePriceM" class="owner-sublabel">Tambahan M</label>
                                        <input type="text"
                                               id="inputSizePriceM"
                                               class="owner-input owner-input-sm owner-addon-price-input"
                                               inputmode="numeric"
                                               autocomplete="off"
                                               value=""
                                               placeholder="<?= e($fmtPlusRp((int) ($sizePrices['M'] ?? 3000))) ?>">
                                    </div>
                                    <div class="owner-mini-price-col">
                                        <label for="inputSizePriceL" class="owner-sublabel">Tambahan L</label>
                                        <input type="text"
                                               id="inputSizePriceL"
                                               class="owner-input owner-input-sm owner-addon-price-input"
                                               inputmode="numeric"
                                               autocomplete="off"
                                               value=""
                                               placeholder="<?= e($fmtPlusRp((int) ($sizePrices['L'] ?? 5000))) ?>">
                                    </div>
                                </div>
                            </div>

                            <!-- 2. Tipe Minuman -->
                            <div class="owner-field">
                                <span class="owner-label">Tipe Minuman</span>
                                <div class="owner-pill-grid cols-2" role="group" aria-label="Pilihan tipe minuman">
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="type" data-cust-val="Hot" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>Hot</span>
                                    </button>
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="type" data-cust-val="Ice" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>Ice</span>
                                    </button>
                                </div>
                            </div>

                            <!-- 3. Level Gula -->
                            <div class="owner-field">
                                <span class="owner-label">Level Gula</span>
                                <div class="owner-pill-grid cols-3" role="group" aria-label="Pilihan level gula">
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="sugar" data-cust-val="Normal Sugar" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>Normal Sugar</span>
                                    </button>
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="sugar" data-cust-val="Less Sugar" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>Less Sugar</span>
                                    </button>
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="sugar" data-cust-val="Extra Sugar" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>Extra Sugar</span>
                                    </button>
                                </div>
                            </div>

                            <!-- 4. Level Ice -->
                            <div class="owner-field" id="iceLevelFieldGroup">
                                <span class="owner-label">Level Ice</span>
                                <div class="owner-pill-grid cols-3" role="group" aria-label="Pilihan level ice">
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="ice" data-cust-val="Normal Ice" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>Normal Ice</span>
                                    </button>
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="ice" data-cust-val="Less Ice" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>Less Ice</span>
                                    </button>
                                    <button type="button" class="owner-opt-pill is-active" data-cust-group="ice" data-cust-val="Extra Ice" aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>Extra Ice</span>
                                    </button>
                                </div>
                            </div>

                            <div class="owner-topping-section">
                                <h4 class="owner-topping-heading">Add-on / Topping</h4>

                                <div class="owner-addon-card" data-addon-card="extra-shot">
                                    <button type="button"
                                            class="owner-addon-toggle is-active"
                                            data-addon-toggle="extra-shot"
                                            aria-pressed="true">
                                        <span class="pill-check" aria-hidden="true">&#10003;</span>
                                        <span>Extra Shot</span>
                                    </button>
                                    <input type="text"
                                           id="inputAddonExtraShot"
                                           class="owner-input owner-input-sm owner-addon-price-input"
                                           aria-label="Harga tambahan Extra Shot"
                                           inputmode="numeric"
                                           autocomplete="off"
                                           value=""
                                           placeholder="<?= e($fmtPlusRp((int) $addonMap['extra-shot']['price'])) ?>">
                                </div>

                                <div class="owner-topping-two-cols">
                                    <div class="owner-addon-card" data-addon-card="grass-jelly">
                                        <button type="button"
                                                class="owner-addon-toggle is-active"
                                                data-addon-toggle="grass-jelly"
                                                aria-pressed="true">
                                            <span class="pill-check" aria-hidden="true">&#10003;</span>
                                            <span>Grass Jelly</span>
                                        </button>
                                        <input type="text"
                                               id="inputAddonJelly"
                                               class="owner-input owner-input-sm owner-addon-price-input"
                                               aria-label="Harga tambahan Grass Jelly"
                                               inputmode="numeric"
                                               autocomplete="off"
                                               value=""
                                               placeholder="<?= e($fmtPlusRp((int) $addonMap['grass-jelly']['price'])) ?>">
                                    </div>

                                    <div class="owner-addon-card" data-addon-card="boba">
                                        <button type="button"
                                                class="owner-addon-toggle is-active"
                                                data-addon-toggle="boba"
                                                aria-pressed="true">
                                            <span class="pill-check" aria-hidden="true">&#10003;</span>
                                            <span>Boba</span>
                                        </button>
                                        <input type="text"
                                               id="inputAddonBoba"
                                               class="owner-input owner-input-sm owner-addon-price-input"
                                               aria-label="Harga tambahan Boba"
                                               inputmode="numeric"
                                               autocomplete="off"
                                               value=""
                                               placeholder="<?= e($fmtPlusRp((int) $addonMap['boba']['price'])) ?>">
                                    </div>
                                </div>
                            </div>
                        </fieldset>
                    </div>
                </div>

                <div class="owner-modal-footer">
                    <button type="button" class="btn-owner-cancel" id="btnCancelMenuModal">Batal</button>
                    <button type="submit" class="btn-owner-save" id="btnSubmitMenuForm">Simpan Menu</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ==================== MODAL KONFIRMASI HAPUS MENU ==================== -->
    <div class="modal-overlay owner-modal-overlay" id="ownerDeleteModal" role="dialog" aria-modal="true" aria-labelledby="ownerDeleteModalTitle">
        <div class="modal-box owner-delete-modal-box">
            <div class="owner-modal-header">
                <div>
                    <h2 class="owner-modal-title" id="ownerDeleteModalTitle">Hapus Menu</h2>
                    <p class="owner-modal-subtitle">Tindakan ini akan menghapus menu dari daftar katalog.</p>
                </div>
                <button type="button" class="detail-modal-close" id="btnCloseDeleteModal" aria-label="Tutup modal">&times;</button>
            </div>

            <p class="owner-delete-body">
                Apakah Anda yakin ingin menghapus menu <strong id="deleteMenuTargetName">-</strong>?
            </p>

            <div class="owner-delete-fallback-box" id="deleteFallbackBox" style="display:none;">
                <p id="deleteFallbackMsg">Menu ini memiliki riwayat pesanan sehingga tidak dapat dihapus permanen. Anda dapat menandainya sebagai <strong>Habis</strong> agar tidak bisa dipesan pelanggan.</p>
                <button type="button" class="btn-owner-secondary" id="btnFallbackSoldout">Tandai Habis Saja</button>
            </div>

            <div class="owner-modal-footer">
                <button type="button" class="btn-owner-cancel" id="btnCancelDeleteModal">Batal</button>
                <button type="button" class="btn-owner-danger" id="btnConfirmDeleteMenu">Hapus Menu</button>
            </div>
        </div>
    </div>

    <!-- Data awal SSR untuk sinkronisasi instan di klien tanpa request ekstra -->
    <script id="ownerInitialMenusJson" type="application/json"><?= json_encode($daftarMenu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
    <script id="ownerDefaultCustomJson" type="application/json"><?= json_encode($defaultCustomConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>

    <script src="<?= e(asset('js/js-kasir/kasir-common.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-kasir/kasir-common.js')) ?>"></script>
    <script src="<?= e(asset('js/js-owner/menu.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-owner/menu.js')) ?>"></script>
</body>
</html>
