<?php
require_once __DIR__ . '/component/pesanan-helper.php';

$ringkas           = is_array($ringkas ?? null) ? $ringkas : ['belum_bayar' => 0, 'lunas_hari_ini' => 0, 'pendapatan_hari_ini' => 0, 'per_status' => []];
$paginasi          = is_array($paginasi ?? null) ? $paginasi : ['items' => [], 'total' => 0, 'halaman' => 1, 'per_halaman' => 10, 'total_halaman' => 1, 'dari' => 0, 'sampai' => 0];
$antrean           = is_array($antrean ?? null) ? $antrean : ($paginasi['items'] ?? []);
$flash             = is_array($flash ?? null) ? $flash : null;
$statusFilter      = is_string($statusFilter ?? null) ? $statusFilter : 'semua';
$cari              = is_string($cari ?? null) ? $cari : '';
$perHalaman        = max(5, (int) ($perHalaman ?? ($paginasi['per_halaman'] ?? 10)));
$perHalamanOptions = is_array($perHalamanOptions ?? null) && $perHalamanOptions !== [] ? array_map('intval', $perHalamanOptions) : [5, 10, 15, 20, 25, 50, 100];
if (!in_array($perHalaman, $perHalamanOptions, true)) {
    $perHalamanOptions[] = $perHalaman;
    sort($perHalamanOptions);
}

$namaStaf      = (string) ($user['nama'] ?? 'Kasir');
$roleStaf      = ucfirst((string) ($user['role'] ?? 'kasir'));
$inisial       = strtoupper(substr($namaStaf !== '' ? $namaStaf : 'K', 0, 1));
$belumBayarCnt = (int) ($ringkas['belum_bayar'] ?? 0);

$pesananUrl    = url('kasir-pesanan');
$detailBaseUrl = url('kasir-pesanan-detail');

$hariIniIso     = date('Y-m-d');
$kemarinIso     = date('Y-m-d', strtotime('-1 day'));
$minTanggalIso  = kasir_batas_tanggal_min();
$tanggalAktif   = is_string($tanggalDipilih ?? null) && $tanggalDipilih !== '' ? $tanggalDipilih : $hariIniIso;
$isHariIni      = ($tanggalAktif === $hariIniIso);
$isKemarin      = ($tanggalAktif === $kemarinIso);
$inputDateValue = $tanggalAktif;

$tabCounts = kasir_hitung_tab($ringkas);

$pesananTabUrl = static fn (string $status, string $q = '', int $hal = 1, ?int $per = null, ?string $tgl = null): string
    => kasir_url_antrean('kasir-pesanan', $status, $q, $hal, $per ?? $perHalaman, $tgl ?? $tanggalAktif);

$halAktif     = max(1, (int) ($paginasi['halaman'] ?? 1));
$totalHalaman = max(1, (int) ($paginasi['total_halaman'] ?? 1));
$totalData    = max(0, (int) ($paginasi['total'] ?? 0));
$dariBaris    = max(0, (int) ($paginasi['dari'] ?? 0));
$sampaiBaris  = max(0, (int) ($paginasi['sampai'] ?? 0));

$pageSlots = kasir_slot_paginasi($halAktif, $totalHalaman);

$bulanIndo = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
    7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];
$formatTglIndo = static function (string $iso) use ($bulanIndo): string {
    $ts = strtotime($iso);
    if (!$ts) {
        return $iso;
    }
    $d = date('d', $ts);
    $m = (int) date('n', $ts);
    $y = date('Y', $ts);
    return $d . ' ' . ($bulanIndo[$m] ?? date('M', $ts)) . ' ' . $y;
};

if ($isHariIni) {
    $labelTombolTanggal = 'Hari Ini, ' . $formatTglIndo($tanggalAktif);
} elseif ($isKemarin) {
    $labelTombolTanggal = 'Kemarin, ' . $formatTglIndo($tanggalAktif);
} else {
    $labelTombolTanggal = $formatTglIndo($tanggalAktif);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan - QuickBrew</title>
    <link rel="icon" href="<?= e(asset('images/logo.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/css-kasir/dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/css-kasir/pesanan.css')) ?>">

    <!-- Tailwind CDN dengan prefix tw- -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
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
                        sans: ['Poppins', 'sans-serif'],
                    },
                },
            },
            corePlugins: {
                preflight: false,
            },
        }
    </script>
</head>
<body>

    <!-- ==================== SIDEBAR ==================== -->
    <aside class="kasir-sidebar">
        <div class="sidebar-brand">
            <img src="<?= e(asset('images/logo.png')) ?>" alt="QuickBrew Logo" class="brand-logo-img">
            <span class="brand-title">QuickBrew</span>
        </div>

        <nav class="sidebar-nav">
            <a href="<?= e(url('kasir')) ?>" class="nav-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                    <polyline points="9 22 9 12 15 12 15 22"></polyline>
                </svg>
                <span>Dashboard</span>
            </a>
            <a href="<?= e(url('kasir-pesanan')) ?>" class="nav-link active">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="16" y1="13" x2="8" y2="13"></line>
                    <line x1="16" y1="17" x2="8" y2="17"></line>
                    <polyline points="10 9 9 9 8 9"></polyline>
                </svg>
                <span>Pesanan</span>
            </a>
            <a href="<?= e(url('kasir-menu')) ?>" class="nav-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"></path>
                    <path d="M7 2v20"></path>
                    <path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"></path>
                </svg>
                <span>Menu</span>
            </a>
            <a href="<?= e(url('kasir-stok')) ?>" class="nav-link">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                    <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                    <line x1="12" y1="22.08" x2="12" y2="12"></line>
                </svg>
                <span>Stok</span>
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
    <main class="kasir-main">

        <!-- ===== Top Header ===== -->
        <header class="top-header">
            <div class="top-header-left">
                <h1>Pesanan</h1>
                <p>Kelola pembayaran dan pengantaran pesanan ke meja.</p>
            </div>
            <div class="top-header-right">
                <div class="header-top-row">
                    <a href="<?= e($pesananTabUrl('menunggu', '', 1)) ?>" class="btn-icon-bell" id="btnBellPending" title="<?= $belumBayarCnt > 0 ? e($belumBayarCnt . ' pesanan menunggu pembayaran') : 'Tidak ada pesanan menunggu pembayaran' ?>">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                        </svg>
                        <?php if ($belumBayarCnt > 0): ?>
                            <span class="bell-badge"></span>
                        <?php else: ?>
                            <span class="bell-badge" style="display:none;"></span>
                        <?php endif; ?>
                    </a>

                    <!-- Profil Kasir dengan Dropdown -->
                    <div class="profile-dropdown-wrapper" id="profileDropdownWrapper">
                        <button type="button" class="profile-card" id="profileDropdownBtn" aria-expanded="false" title="Menu Profil Kasir">
                            <div class="profile-avatar">
                                <?= e($inisial) ?>
                            </div>
                            <div class="profile-info">
                                <span class="profile-name"><?= e($namaStaf) ?></span>
                                <span class="profile-role"><?= e($roleStaf) ?></span>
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

                <!-- Baris Bawah: Komponen Pintasan Tanggal Realtime -->
                <div class="date-dropdown-wrapper" id="dateDropdownWrapper">
                    <button type="button" class="date-badge pesanan-date-filter" id="dateFilterBtn" data-live-date="<?= $isHariIni ? '1' : '0' ?>" aria-expanded="false" title="Pilih tanggal pesanan">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                        <span><?= e($labelTombolTanggal) ?></span>
                        <svg class="date-chevron-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>

                    <div class="date-dropdown-menu" id="dateDropdownMenu">
                        <div class="date-dropdown-label">Pintasan Tanggal</div>
                        <a href="<?= e($pesananUrl) ?>" class="date-preset-item <?= $isHariIni ? 'active' : '' ?>" data-date-preset="hari_ini" data-date-value="<?= e($hariIniIso) ?>">
                            <span>Hari Ini</span>
                            <small><?= e($formatTglIndo($hariIniIso)) ?></small>
                        </a>
                        <a href="<?= e(url('kasir-pesanan', ['tanggal' => $kemarinIso])) ?>" class="date-preset-item <?= $isKemarin ? 'active' : '' ?>" data-date-preset="kemarin" data-date-value="<?= e($kemarinIso) ?>">
                            <span>Kemarin</span>
                            <small><?= e($formatTglIndo($kemarinIso)) ?></small>
                        </a>

                        <div class="date-dropdown-divider"></div>

                        <form action="<?= e($pesananUrl) ?>" method="GET" class="date-picker-form">
                            <input type="hidden" name="page" value="kasir-pesanan">
                            <label for="inputFilterTanggal" class="date-dropdown-label">Pilih Tanggal (maks. <?= KASIR_BATAS_RIWAYAT_HARI ?> hari)</label>
                            <input
                                type="date"
                                id="inputFilterTanggal"
                                name="tanggal"
                                class="date-picker-input"
                                value="<?= e($inputDateValue) ?>"
                                min="<?= e($minTanggalIso) ?>"
                                max="<?= e($hariIniIso) ?>"
                            >
                            <button type="submit" class="btn-apply-date">Tampilkan Pesanan</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <?php if ($flash !== null && !empty($flash['pesan'])): ?>
            <div class="kasir-flash kasir-flash--<?= e((string) ($flash['tipe'] ?? 'info')) ?>" role="status">
                <?= e((string) $flash['pesan']) ?>
            </div>
        <?php endif; ?>
        <div id="apiToastContainer" aria-live="polite"></div>

        <!-- ===== Card Antrean Pesanan ===== -->
        <section class="section-card"
                 id="antreanSection"
                 data-page-route="kasir-pesanan"
                 data-page-url="<?= e($pesananUrl) ?>"
                 data-detail-url="<?= e($detailBaseUrl) ?>"
                 data-api-url="<?= e(BASE_URL . '/api/kasir/pemesanan.php') ?>"
                 data-assets-url="<?= e(asset('')) ?>"
                 data-status="<?= e($statusFilter) ?>"
                 data-q="<?= e($cari) ?>"
                 data-tanggal="<?= e($tanggalAktif) ?>"
                 data-hari-ini="<?= e($hariIniIso) ?>"
                 data-per="<?= $perHalaman ?>"
                 data-hal="<?= $halAktif ?>"
                 data-counts="<?= e(json_encode($tabCounts, JSON_UNESCAPED_UNICODE) ?: '{}') ?>">
            <div class="antrean-header">
                <div>
                    <h2 class="antrean-title">Antrean Pesanan</h2>
                    <p class="antrean-subtitle">Kelola seluruh pesanan dalam satu tempat.</p>
                </div>
                <form class="per-page-control" id="perPageForm" method="GET" action="<?= e(BASE_URL . '/') ?>#antreanSection">
                    <input type="hidden" name="page" value="kasir-pesanan">
                    <?php if (!$isHariIni): ?>
                        <input type="hidden" name="tanggal" value="<?= e($tanggalAktif) ?>">
                    <?php endif; ?>
                    <?php if ($statusFilter !== 'semua'): ?>
                        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
                    <?php endif; ?>
                    <?php if ($cari !== ''): ?>
                        <input type="hidden" name="q" value="<?= e($cari) ?>">
                    <?php endif; ?>
                    <label for="perPageSelect">Tampilkan</label>
                    <select name="per" id="perPageSelect" class="per-page-select" aria-label="Jumlah transaksi per halaman">
                        <?php foreach ($perHalamanOptions as $opsi): ?>
                            <option value="<?= (int) $opsi ?>"<?= (int) $opsi === $perHalaman ? ' selected' : '' ?>><?= (int) $opsi ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span>transaksi</span>
                </form>
            </div>

            <!-- Search & Filter Toolbar -->
            <div class="antrean-toolbar">
                <form class="search-wrapper" method="GET" action="<?= e(BASE_URL . '/') ?>#antreanSection" id="searchPesananForm">
                    <input type="hidden" name="page" value="kasir-pesanan">
                    <?php if (!$isHariIni): ?>
                        <input type="hidden" name="tanggal" value="<?= e($tanggalAktif) ?>">
                    <?php endif; ?>
                    <?php if ($statusFilter !== 'semua'): ?>
                        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
                    <?php endif; ?>
                    <?php if ($perHalaman !== 10): ?>
                        <input type="hidden" name="per" value="<?= $perHalaman ?>">
                    <?php endif; ?>
                    <button type="submit" class="search-submit-btn" title="Cari pesanan" aria-label="Cari pesanan">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2D231C" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                    </button>
                    <input type="text" id="searchPesanan" name="q" value="<?= e($cari) ?>" class="search-input" placeholder="Cari ID, meja, atau nama..">
                    <?php if ($cari !== ''): ?>
                        <a href="<?= e($pesananTabUrl($statusFilter, '', 1)) ?>" class="search-clear-btn" title="Hapus pencarian" aria-label="Hapus pencarian">&times;</a>
                    <?php endif; ?>
                </form>
                <div class="filter-tabs">
                    <a href="<?= e($pesananTabUrl('semua', $cari, 1)) ?>" class="filter-tab<?= $statusFilter === 'semua' ? ' active' : '' ?>" data-filter-key="semua">Semua (<?= $tabCounts['semua'] ?>)</a>
                    <a href="<?= e($pesananTabUrl('menunggu', $cari, 1)) ?>" class="filter-tab<?= $statusFilter === 'menunggu' ? ' active' : '' ?>" data-filter-key="menunggu">Menunggu (<?= $tabCounts['menunggu'] ?>)</a>
                    <a href="<?= e($pesananTabUrl('diproses', $cari, 1)) ?>" class="filter-tab<?= $statusFilter === 'diproses' ? ' active' : '' ?>" data-filter-key="diproses">Diproses (<?= $tabCounts['diproses'] ?>)</a>
                    <a href="<?= e($pesananTabUrl('siap', $cari, 1)) ?>" class="filter-tab<?= $statusFilter === 'siap' ? ' active' : '' ?>" data-filter-key="siap">Siap (<?= $tabCounts['siap'] ?>)</a>
                    <a href="<?= e($pesananTabUrl('selesai', $cari, 1)) ?>" class="filter-tab<?= $statusFilter === 'selesai' ? ' active' : '' ?>" data-filter-key="selesai">Selesai (<?= $tabCounts['selesai'] ?>)</a>
                    <a href="<?= e($pesananTabUrl('batal', $cari, 1)) ?>" class="filter-tab<?= $statusFilter === 'batal' ? ' active' : '' ?>" data-filter-key="batal"<?= ($tabCounts['batal'] > 0 || $statusFilter === 'batal') ? '' : ' style="display:none;"' ?>>Batal (<?= $tabCounts['batal'] ?>)</a>
                </div>
            </div>

            <!-- Tabel Antrean (8 Kolom Tetap Dipertahankan) -->
            <div class="table-container-card">
                <div class="table-responsive">
                    <table class="custom-table" id="tabelPesanan">
                        <thead>
                            <tr>
                                <th class="th-id">ID Pesanan</th>
                                <th class="th-meja">Meja</th>
                                <th class="th-item">Item</th>
                                <th class="th-total">Total</th>
                                <th class="th-metode">Metode</th>
                                <th class="th-bayar">Pembayaran</th>
                                <th class="th-status">Status</th>
                                <th class="th-aksi">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="antreanTbody">
                            <?php if ($antrean === []): ?>
                                <tr id="emptyServerRow">
                                    <td colspan="8" class="empty-table-cell">
                                        <?= ($statusFilter !== 'semua' || $cari !== '')
                                            ? 'Tidak ada pesanan yang cocok dengan filter atau pencarian ini.'
                                            : 'Belum ada pesanan pada tanggal ini.' ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($antrean as $row): ?>
                                    <?php $m = kasir_map_baris_pesanan($row); ?>
                                    <tr data-status="<?= e($m['data_filter']) ?>">
                                        <td class="td-id">
                                            <div class="order-code"><?= e($m['nomor']) ?></div>
                                            <div class="order-item-count"><?= $m['jumlah_item'] ?> item</div>
                                        </td>
                                        <td class="td-meja"><span class="meja-num"><?= e($m['no_meja']) ?></span></td>
                                        <td class="td-item">
                                            <div class="item-list"><?= e($m['ringkasan_item'] !== '' ? $m['ringkasan_item'] : '-') ?></div>
                                            <?php if ($m['nama_pelanggan'] !== ''): ?>
                                                <div class="order-item-count"><?= e($m['nama_pelanggan']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="td-total"><span class="order-total"><?= e(format_rupiah($m['total_harga'])) ?></span></td>
                                        <td class="td-metode">
                                            <span class="metode-badge <?= $m['is_qris'] ? 'metode-qris' : 'metode-tunai' ?>"><?= e($m['metode_label']) ?></span>
                                        </td>
                                        <td class="td-bayar"><span class="badge-pill <?= e($m['badge_bayar_class']) ?>"><?= e($m['badge_bayar_text']) ?></span></td>
                                        <td class="td-status"><span class="badge-pill <?= e($m['badge_status_class']) ?>"><?= e($m['badge_status_text']) ?></span></td>
                                        <td class="td-aksi">
                                            <div class="action-buttons">
                                                <a href="<?= e(url('kasir-pesanan-detail', ['id' => $m['id']])) ?>" class="btn-action-solid">Detail</a>
                                                <?php kasir_render_aksi_sekunder($m); ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Bar Pagination (sama dengan dashboard) -->
            <div class="pagination-bar" id="paginationBar">
                <div class="pagination-info" id="paginationInfo">
                    <?php if ($totalData > 0): ?>
                        Menampilkan <strong><?= $dariBaris ?>&ndash;<?= $sampaiBaris ?></strong> dari <strong><?= $totalData ?></strong> transaksi
                    <?php else: ?>
                        Menampilkan <strong>0</strong> dari <strong>0</strong> transaksi
                    <?php endif; ?>
                </div>
                <nav class="pagination-controls" id="paginationControls" aria-label="Navigasi halaman antrean pesanan"<?= $totalHalaman > 1 ? '' : ' style="display:none;"' ?>>
                    <?php if ($totalHalaman > 1): ?>
                        <?php if ($halAktif > 1): ?>
                            <a href="<?= e($pesananTabUrl($statusFilter, $cari, $halAktif - 1)) ?>" class="page-btn" data-page-target="<?= $halAktif - 1 ?>">&lsaquo; Sebelumnya</a>
                        <?php else: ?>
                            <span class="page-btn disabled" aria-disabled="true">&lsaquo; Sebelumnya</span>
                        <?php endif; ?>

                        <?php foreach ($pageSlots as $slot): ?>
                            <?php if ($slot === '...'): ?>
                                <span class="page-ellipsis" aria-hidden="true">&hellip;</span>
                            <?php elseif ((int) $slot === $halAktif): ?>
                                <span class="page-btn active" aria-current="page"><?= (int) $slot ?></span>
                            <?php else: ?>
                                <a href="<?= e($pesananTabUrl($statusFilter, $cari, (int) $slot)) ?>" class="page-btn" data-page-target="<?= (int) $slot ?>"><?= (int) $slot ?></a>
                            <?php endif; ?>
                        <?php endforeach; ?>

                        <?php if ($halAktif < $totalHalaman): ?>
                            <a href="<?= e($pesananTabUrl($statusFilter, $cari, $halAktif + 1)) ?>" class="page-btn" data-page-target="<?= $halAktif + 1 ?>">Berikutnya &rsaquo;</a>
                        <?php else: ?>
                            <span class="page-btn disabled" aria-disabled="true">Berikutnya &rsaquo;</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </nav>
            </div>
        </section>

    </main>

    <!-- ==================== MODAL 1: KONFIRMASI PEMBAYARAN TUNAI (POST + CSRF) ==================== -->
    <div class="modal-overlay" id="tunaiVerifyModal">
        <div class="verify-modal-box">
            <div class="verify-modal-header">
                <div>
                    <h3 class="verify-modal-title">Konfirmasi Pembayaran Tunai</h3>
                    <p class="verify-modal-subtitle">Periksa ulang total sebelum konfirmasi.</p>
                </div>
                <button type="button" class="verify-modal-close" id="btnCloseTunaiModal" aria-label="Tutup">&times;</button>
            </div>

            <div class="verify-modal-grid">
                <!-- Kolom Kiri: Info Pesanan & Item (diisi dari API show) -->
                <div class="verify-col-left">
                    <div class="verify-order-title">ID Pesanan <span id="tvOrderId">-</span></div>
                    <div class="verify-info-list">
                        <div class="verify-info-line" id="tvCustomer">-</div>
                        <div class="verify-info-line">Nomor Meja: <span id="tvMeja">-</span></div>
                        <div class="verify-info-line">Nama / Jumlah Item: <span id="tvItemSummary">-</span></div>
                        <div class="verify-info-line">Metode Pembayaran: <strong>Tunai</strong></div>
                    </div>

                    <div class="verify-badge-rows">
                        <div class="verify-badge-row">
                            <span>Status Pembayaran</span>
                            <span class="badge-pill badge-belum-bayar" id="tvBadgeBayar">Belum Bayar</span>
                        </div>
                        <div class="verify-badge-row">
                            <span>Status Pesanan</span>
                            <span class="badge-pill badge-menunggu" id="tvBadgeStatus">Menunggu Pembayaran</span>
                        </div>
                    </div>

                    <div class="verify-info-line verify-duration">Waktu Pesanan: <span id="tvDurasi">-</span></div>

                    <div class="verify-divider"></div>

                    <div class="verify-items-wrap" id="tvItemsList"></div>
                </div>

                <!-- Kolom Kanan: Ringkasan Pembayaran, Kalkulator Kembalian, & Form POST -->
                <form class="verify-col-right" id="tunaiVerifyForm" method="POST" action="<?= e($pesananUrl) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="aksi" value="bayar_tunai">
                    <input type="hidden" name="pesanan_id" id="tunaiPesananId" value="">
                    <input type="hidden" name="uang_diterima" id="tunaiUangDiterimaHidden" value="">
                    <input type="hidden" name="return_status" value="<?= e($statusFilter) ?>">
                    <input type="hidden" name="return_q" value="<?= e($cari) ?>">
                    <input type="hidden" name="return_hal" value="<?= $halAktif ?>">
                    <input type="hidden" name="return_per" value="<?= $perHalaman ?>">
                    <input type="hidden" name="return_tanggal" value="<?= e($tanggalAktif) ?>">

                    <h4 class="verify-section-heading">Ringkasan Pembayaran</h4>
                    <div class="verify-note-line">Catatan: <span id="tvCatatan">Tidak ada</span></div>

                    <div class="verify-summary-rows">
                        <div class="verify-summary-row">
                            <span>Subtotal</span>
                            <span id="tvSubtotal">Rp 0</span>
                        </div>
                        <div class="verify-summary-row">
                            <span>Pajak (10%)</span>
                            <span id="tvPajak">Rp 0</span>
                        </div>
                    </div>

                    <div class="verify-divider"></div>

                    <div class="verify-total-row">
                        <span>Total Pembayaran</span>
                        <span id="tvTotal">Rp 0</span>
                    </div>

                    <!-- Input Uang Diterima (tampilan kalkulator kembalian klien saja) -->
                    <div class="cash-input-group">
                        <div class="cash-input-row">
                            <label for="inputUangDiterima" class="cash-input-label">Uang Diterima</label>
                            <div class="cash-field-wrap">
                                <span class="cash-prefix">Rp</span>
                                <input type="text" id="inputUangDiterima" class="cash-field-input" value="0" inputmode="numeric" autocomplete="off">
                            </div>
                        </div>
                        <div class="cash-quick-chips">
                            <button type="button" class="cash-chip" data-nominal="pas">Uang Pas</button>
                            <button type="button" class="cash-chip" data-nominal="30000">Rp 30.000</button>
                            <button type="button" class="cash-chip" data-nominal="50000">Rp 50.000</button>
                            <button type="button" class="cash-chip" data-nominal="100000">Rp 100.000</button>
                        </div>
                        <div class="cash-error-msg" id="cashErrorMsg" style="display: none;">Nominal uang diterima kurang dari total pembayaran.</div>
                    </div>

                    <div class="verify-kembalian-row">
                        <span>Kembalian</span>
                        <strong id="tvKembalian">Rp 0</strong>
                    </div>

                    <div class="verify-modal-actions">
                        <button type="submit" class="btn-verify-primary" id="btnSubmitTunaiSuccess">Konfirmasi Pembayaran</button>
                        <button type="button" class="btn-verify-outline" id="btnCancelTunaiModal">Batal</button>
                        <button type="button" class="btn-simulasi-link" id="btnCancelOrderFromTunai">Batalkan Pesanan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==================== MODAL 2: VERIFIKASI PEMBAYARAN QRIS (POST + CSRF) ==================== -->
    <div class="modal-overlay" id="qrisVerifyModal">
        <div class="verify-modal-box">
            <div class="verify-modal-header">
                <div>
                    <h3 class="verify-modal-title">Verifikasi Pembayaran QRIS</h3>
                    <p class="verify-modal-subtitle">Sinkronkan status pembayaran digital pelanggan.</p>
                </div>
                <button type="button" class="verify-modal-close" id="btnCloseQrisModal" aria-label="Tutup">&times;</button>
            </div>

            <div class="verify-modal-grid">
                <!-- Kolom Kiri: Info Pesanan QRIS -->
                <div class="verify-col-left">
                    <div class="verify-order-title">ID Pesanan <span id="qvOrderId">-</span></div>
                    <div class="verify-info-list">
                        <div class="verify-info-line" id="qvCustomer">-</div>
                        <div class="verify-info-line">Nomor Meja: <span id="qvMeja">-</span></div>
                        <div class="verify-info-line">Nama / Jumlah Item: <span id="qvItemSummary">-</span></div>
                        <div class="verify-info-line">Metode Pembayaran: <strong>QRIS</strong></div>
                    </div>

                    <div class="verify-badge-rows">
                        <div class="verify-badge-row">
                            <span>Status Pembayaran</span>
                            <span class="badge-pill badge-belum-bayar" id="qvBadgeBayar">Belum Bayar</span>
                        </div>
                        <div class="verify-badge-row">
                            <span>Status Pesanan</span>
                            <span class="badge-pill badge-menunggu" id="qvBadgeStatus">Menunggu Pembayaran</span>
                        </div>
                    </div>

                    <div class="verify-info-line verify-duration">Waktu Pesanan: <span id="qvDurasi">-</span></div>
                    <div class="verify-info-line verify-duration">Batas Waktu QRIS: <strong id="qvBatasBayar">-</strong></div>

                    <div class="verify-divider"></div>

                    <div class="verify-items-wrap" id="qvItemsList"></div>
                </div>

                <!-- Kolom Kanan: Info Gateway QRIS & Form POST cek_qris -->
                <form class="verify-col-right" id="qrisVerifyForm" method="POST" action="<?= e($pesananUrl) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="aksi" value="cek_qris">
                    <input type="hidden" name="pesanan_id" id="qrisPesananId" value="">
                    <input type="hidden" name="return_status" value="<?= e($statusFilter) ?>">
                    <input type="hidden" name="return_q" value="<?= e($cari) ?>">
                    <input type="hidden" name="return_hal" value="<?= $halAktif ?>">
                    <input type="hidden" name="return_per" value="<?= $perHalaman ?>">
                    <input type="hidden" name="return_tanggal" value="<?= e($tanggalAktif) ?>">

                    <h4 class="verify-section-heading">Detail Tagihan QRIS</h4>
                    <div class="verify-note-line">Catatan: <span id="qvCatatan">Tidak ada</span></div>

                    <div class="qris-info-box">
                        <div class="qris-info-title">Pembayaran Non-Tunai (Masa Aktif 15 Menit)</div>
                        <div class="qris-info-desc">Sistem mengecek status pembayaran dari Midtrans. Hasil pengecekan ditampilkan pada notifikasi halaman setelah sinkronisasi.</div>
                        <div class="qris-ref-code">ID Referensi: <strong id="qvRef">-</strong></div>
                    </div>

                    <div class="verify-summary-rows">
                        <div class="verify-summary-row">
                            <span>Subtotal</span>
                            <span id="qvSubtotal">Rp 0</span>
                        </div>
                        <div class="verify-summary-row">
                            <span>Pajak (10%)</span>
                            <span id="qvPajak">Rp 0</span>
                        </div>
                    </div>

                    <div class="verify-divider"></div>

                    <div class="verify-total-row">
                        <span>Total Tagihan QRIS</span>
                        <span id="qvTotal">Rp 0</span>
                    </div>

                    <div class="verify-modal-actions" style="margin-top: 22px;">
                        <button type="submit" class="btn-verify-primary" id="btnSubmitQrisCheck">Cek Status QRIS</button>
                        <button type="button" class="btn-verify-outline" id="btnCancelQrisModal">Tutup</button>
                        <button type="button" class="btn-simulasi-link" id="btnCancelOrderFromQris">Batalkan Pesanan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==================== MODAL 3: CETAK STRUK DAPUR (TANPA HARGA) ==================== -->
    <div class="modal-overlay" id="strukModal">
        <div class="verify-modal-box struk-modal-box">
            <div class="verify-modal-header">
                <div>
                    <h3 class="verify-modal-title">Cetak Struk</h3>
                </div>
                <button type="button" class="verify-modal-close" id="btnCloseStrukModal" aria-label="Tutup">&times;</button>
            </div>

            <div class="verify-modal-grid">
                <!-- Kolom Kiri: Info Pesanan & Daftar Menu untuk Dapur -->
                <div class="verify-col-left">
                    <div class="verify-order-title">ID Pesanan <span id="smOrderId">-</span></div>
                    <div class="verify-info-list">
                        <div class="verify-info-line">Nama: <span id="smCustomer">-</span></div>
                        <div class="verify-info-line">Nomor Meja: <span id="smMeja">-</span></div>
                        <div class="verify-info-line">Menu / Jumlah Item: <span id="smItemSummary">-</span></div>
                        <div class="verify-info-line">Kasir Pemroses: <span id="smKasir">-</span></div>
                    </div>

                    <div class="verify-badge-rows">
                        <div class="verify-badge-row">
                            <span>Status Pesanan</span>
                            <span class="badge-pill badge-selesai" id="smBadgeStatus">Selesai</span>
                        </div>
                    </div>

                    <div class="verify-divider"></div>

                    <div class="verify-items-wrap" id="smItemsList"></div>
                </div>

                <!-- Kolom Kanan: Catatan Pelanggan & Tombol Cetak / Tutup -->
                <div class="verify-col-right">
                    <h4 class="verify-section-heading">Catatan Pesanan</h4>
                    <div class="verify-note-line" style="margin-bottom: 18px;">Catatan: <span id="smCatatan">Tidak ada</span></div>

                    <div class="verify-modal-actions" id="strukActionsConfirm">
                        <button type="button" class="btn-verify-primary" id="btnConfirmCetakStruk">Cetak Struk</button>
                        <button type="button" class="btn-verify-outline" id="btnCancelStrukModal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ==================== MODAL KONFIRMASI AKSI STATUS (SIAP / SELESAI / BATAL) ==================== -->
    <div class="modal-overlay" id="confirmModal">
        <form class="modal-box" id="confirmModalForm" method="POST" action="<?= e($pesananUrl) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="pesanan_id" id="confirmOrderId" value="">
            <input type="hidden" name="aksi" id="confirmOrderAction" value="">
            <input type="hidden" name="return_status" value="<?= e($statusFilter) ?>">
            <input type="hidden" name="return_q" value="<?= e($cari) ?>">
            <input type="hidden" name="return_hal" value="<?= $halAktif ?>">
            <input type="hidden" name="return_per" value="<?= $perHalaman ?>">
            <input type="hidden" name="return_tanggal" value="<?= e($tanggalAktif) ?>">
            <div class="modal-icon-wrapper">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polyline points="16 10 11 15 8 12"></polyline>
                </svg>
            </div>
            <h3 class="modal-title" id="confirmModalTitle">Konfirmasi Aksi</h3>
            <p class="modal-desc" id="confirmModalDesc">Pastikan tindakan pada pesanan sudah benar.</p>
            <div class="modal-actions">
                <button type="button" class="btn-modal-cancel" id="btnCancelModal">Batal</button>
                <button type="submit" class="btn-modal-confirm" id="btnConfirmModal">Lanjutkan</button>
            </div>
        </form>
    </div>

    <script src="<?= e(asset('js/js-kasir/kasir-common.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-kasir/kasir-common.js')) ?>"></script>
    <script src="<?= e(asset('js/js-kasir/pesanan.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-kasir/pesanan.js')) ?>"></script>

</body>
</html>
