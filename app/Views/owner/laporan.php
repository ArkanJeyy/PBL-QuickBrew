<?php
/**
 * View: Laporan Penjualan Owner (?page=owner-laporan)
 * Mengacu pada desain Figma "Laporan Owner - Ringkasan" & "Laporan Owner - Ekspor Laporan":
 *  - Header Laporan + Filter Periode + Tombol Ekspor Laporan
 *  - 3 KPI Cards (Pendapatan, Jumlah Pesanan, Pendapatan per Pesanan)
 *  - 2 Grafik (Pesanan per Jam & Item Lunas per Kategori)
 *  - Tabel Transaksi Lengkap
 *  - Menu Terlaris + Pesanan Masuk
 *  - Modal Detail Pesanan (read-only) & Modal Ekspor Laporan (PDF / Excel)
 *
 * Variabel dari OwnerLaporanController::index():
 *   $user, $snapshot, $dari, $sampai
 */
require_once APP_ROOT . '/app/Views/kasir/component/pesanan-helper.php';

$ownerUser  = is_array($user ?? null) ? $user : [];
$namaOwner  = trim((string) ($ownerUser['nama'] ?? 'Owner')) ?: 'Owner';
$inisial    = strtoupper(substr($namaOwner, 0, 1));
$snapshot   = is_array($snapshot ?? null) ? $snapshot : [];
$kpi        = is_array($snapshot['kpi'] ?? null) ? $snapshot['kpi'] : [];
$perJam     = is_array($snapshot['per_jam'] ?? null) ? $snapshot['per_jam'] : [];
$kategori   = is_array($snapshot['item_per_kategori'] ?? null) ? $snapshot['item_per_kategori'] : [];
$transaksi  = is_array($snapshot['transaksi'] ?? null) ? $snapshot['transaksi'] : [];
$terlaris   = is_array($snapshot['menu_terlaris'] ?? null) ? $snapshot['menu_terlaris'] : [];
$masuk      = is_array($snapshot['pesanan_masuk'] ?? null) ? $snapshot['pesanan_masuk'] : [];

$hariIniIso   = date('Y-m-d');
$tujuhHariIso = date('Y-m-d', strtotime('-6 days'));
$tigaPuluhIso = date('Y-m-d', strtotime('-29 days'));
$dariAktif    = is_string($dari ?? null) && $dari !== '' ? $dari : $hariIniIso;
$sampaiAktif  = is_string($sampai ?? null) && $sampai !== '' ? $sampai : $hariIniIso;

$totalPesanan    = (int) ($kpi['total_pesanan'] ?? 0);
$totalPendapatan = (int) ($kpi['total_pendapatan'] ?? 0);
$belumBayarCnt   = (int) ($kpi['belum_bayar'] ?? 0);
$avgPerPesanan   = (int) ($kpi['pendapatan_per_pesanan'] ?? 0);

$bulanIndo = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$fmtTanggalIndo = static function (string $iso) use ($bulanIndo): string {
    $ts = strtotime($iso);
    if (!$ts) {
        return $iso;
    }
    return date('d', $ts) . ' ' . ($bulanIndo[(int) date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
};

$isHariIni = ($dariAktif === $hariIniIso && $sampaiAktif === $hariIniIso);
if ($isHariIni) {
    $labelFilterTanggal = 'Hari ini, ' . $fmtTanggalIndo($hariIniIso);
    $subJudulLaporan    = 'Ringkasan penjualan, menu terlaris, dan transaksi QuickBrew hari ini.';
} elseif ($dariAktif === $sampaiAktif) {
    $labelFilterTanggal = $fmtTanggalIndo($dariAktif);
    $subJudulLaporan    = 'Ringkasan penjualan, menu terlaris, dan transaksi QuickBrew tanggal ' . $fmtTanggalIndo($dariAktif) . '.';
} else {
    $labelFilterTanggal = $fmtTanggalIndo($dariAktif) . ' - ' . $fmtTanggalIndo($sampaiAktif);
    $subJudulLaporan    = 'Ringkasan penjualan, menu terlaris, dan transaksi QuickBrew periode ' . $labelFilterTanggal . '.';
}

$labelPeriodeSub = $dariAktif === $sampaiAktif
    ? $fmtTanggalIndo($dariAktif)
    : ($fmtTanggalIndo($dariAktif) . ' - ' . $fmtTanggalIndo($sampaiAktif));

// Persiapan skala SVG "Pesanan per Jam"
if ($perJam === []) {
    for ($j = 8; $j <= 16; $j++) {
        $perJam[] = ['jam' => $j, 'label' => sprintf('%02d.00', $j), 'jumlah' => 0, 'pendapatan' => 0];
    }
}
$maxPerJam = 0;
foreach ($perJam as $pj) {
    $maxPerJam = max($maxPerJam, (int) ($pj['jumlah'] ?? 0));
}
$yStep   = max(2, (int) (ceil(max($maxPerJam, 14) / 7 / 2) * 2));
$yMax    = $yStep * 7;
$xStart  = 40.0;
$xEnd    = 400.0;
$xSpan   = $xEnd - $xStart;
$yTop    = 16.0;
$yBottom = 148.0;
$ySpan   = $yBottom - $yTop;

$chartPoints = [];
$slotCount   = max(1, count($perJam) - 1);
foreach ($perJam as $idx => $pj) {
    $val = (int) ($pj['jumlah'] ?? 0);
    $x   = round($xStart + ($idx / $slotCount) * $xSpan, 1);
    $y   = round($yBottom - ($yMax > 0 ? ($val / $yMax) * $ySpan : 0), 1);
    $chartPoints[] = [
        'x'     => $x,
        'y'     => $y,
        'val'   => $val,
        'label' => (string) ($pj['label'] ?? ''),
    ];
}
$polylineStr = implode(' ', array_map(static fn (array $pt): string => $pt['x'] . ',' . $pt['y'], $chartPoints));

// Persiapan SVG Donut "Item Lunas per Kategori" (selaras proporsi Figma)
$totalItemLunas = (int) ($snapshot['total_item_lunas'] ?? 0);
$donutRadius    = 46.0;
$donutCircum    = 2 * M_PI * $donutRadius;
$warnaKategori  = [
    'Makanan' => '#5A3E2B',
    'Minuman' => '#C4A882',
    'Dessert' => '#E8D5BC',
];
$paletteCadangan = ['#5A3E2B', '#C4A882', '#E8D5BC', '#8C7E74', '#D97706'];
$urutanKategori  = ['Makanan' => 0, 'Minuman' => 1, 'Dessert' => 2];
usort($kategori, static function (array $a, array $b) use ($urutanKategori): int {
    return ($urutanKategori[(string) ($a['nama_kategori'] ?? '')] ?? 99)
       <=> ($urutanKategori[(string) ($b['nama_kategori'] ?? '')] ?? 99);
});
$segmenTerisi  = count(array_filter($kategori, static fn (array $k): bool => (int) ($k['jumlah_item'] ?? 0) > 0));
$donutTumpang  = $segmenTerisi > 1 ? 0.35 : 0.0;
$donutSegments = [];
$offsetAkum    = 0.0;
foreach ($kategori as $idx => $kat) {
    $namaKat = (string) ($kat['nama_kategori'] ?? '');
    $jumlah  = (int) ($kat['jumlah_item'] ?? 0);
    $persen  = (int) ($kat['persen'] ?? 0);
    $warna   = $warnaKategori[$namaKat] ?? $paletteCadangan[$idx % count($paletteCadangan)];
    $dashLen = ($totalItemLunas > 0 && $jumlah > 0) ? ($jumlah / $totalItemLunas) * $donutCircum : 0.0;

    $donutSegments[] = [
        'nama'       => $namaKat,
        'jumlah'     => $jumlah,
        'persen'     => $persen,
        'warna'      => $warna,
        'dash_len'   => $dashLen > 0 ? min($donutCircum, $dashLen + $donutTumpang) : 0.0,
        'dash_gap'   => max(0.0, $donutCircum - min($donutCircum, $dashLen + $donutTumpang)),
        'dashoffset' => $offsetAkum,
    ];
    $offsetAkum += $dashLen;
}

$fmtLamaMenunggu = static function (int $menit): string {
    if ($menit < 60) {
        return $menit . ' menit';
    }
    if ($menit < 1440) {
        $jam  = intdiv($menit, 60);
        $sisa = $menit % 60;
        return $sisa > 0 ? ($jam . ' jam ' . $sisa . ' menit') : ($jam . ' jam');
    }
    return intdiv($menit, 1440) . ' hari';
};

$fmtStatusTransaksi = static function (array $row): array {
    $stPesanan = (string) ($row['status_pemesanan'] ?? 'menunggu_pembayaran');
    $stBayar   = (string) ($row['status_pembayaran'] ?? 'pending');
    if ($stPesanan === 'batal' || in_array($stBayar, ['cancel', 'expire', 'deny', 'failure'], true)) {
        return ['text' => 'Batal', 'class' => 'badge-cancel'];
    }
    if ($stBayar === 'paid' || in_array($stPesanan, ['dibayar', 'diproses', 'siap', 'selesai'], true)) {
        return ['text' => 'Lunas', 'class' => 'badge-paid'];
    }
    return ['text' => 'Belum Bayar', 'class' => 'badge-unpaid'];
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Owner - QuickBrew</title>
    <link rel="icon" type="image/png" href="<?= e(asset('images/logo.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/css-kasir/dashboard.css') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/css/css-kasir/dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/css-owner/dashboard.css') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/css/css-owner/dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/css-owner/laporan.css') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/css/css-owner/laporan.css')) ?>">
</head>
<body class="owner-body">

    <!-- ==================== SIDEBAR OWNER ==================== -->
    <aside class="kasir-sidebar owner-sidebar" aria-label="Navigasi Owner">
        <div class="sidebar-brand">
            <img src="<?= e(asset('images/logo.png')) ?>" alt="QuickBrew Logo" class="brand-logo-img">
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
            <a href="<?= e(url('owner-menu')) ?>" class="nav-link">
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
            <a href="<?= e(url('owner-laporan')) ?>" class="nav-link active" aria-current="page">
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
          id="ownerLaporanRoot"
          data-page-url="<?= e(url('owner-laporan')) ?>"
          data-api-url="<?= e(BASE_URL . '/api/kasir/pemesanan.php') ?>"
          data-dari="<?= e($dariAktif) ?>"
          data-sampai="<?= e($sampaiAktif) ?>"
          data-hari-ini="<?= e($hariIniIso) ?>">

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
                <button type="button" class="btn-icon-bell" id="btnOwnerBell" title="<?= $belumBayarCnt > 0 ? e($belumBayarCnt . ' pesanan belum dibayar') : 'Tidak ada pesanan menunggu pembayaran' ?>">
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
            <!-- Header Halaman Laporan + Filter Periode + Tombol Ekspor Laporan -->
            <div class="owner-title-row laporan-header-row">
                <div>
                    <h1 class="owner-page-title">Laporan</h1>
                    <p class="owner-page-sub" id="laporanPageSub"><?= e($subJudulLaporan) ?></p>
                </div>

                <div class="laporan-header-actions">
                    <div class="date-dropdown-wrapper" id="dateDropdownWrapper">
                        <button type="button" class="date-badge pesanan-date-filter" id="dateFilterBtn" aria-expanded="false" title="Filter periode Laporan Owner">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                            <span id="ownerDateBtnText"><?= e($labelFilterTanggal) ?></span>
                            <svg class="date-chevron-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="6 9 12 15 18 9"></polyline>
                            </svg>
                        </button>

                        <div class="date-dropdown-menu owner-date-menu" id="dateDropdownMenu">
                            <div class="date-dropdown-label">Pilih Periode Laporan</div>
                            <button type="button" class="date-preset-item<?= ($dariAktif === $hariIniIso && $sampaiAktif === $hariIniIso) ? ' active' : '' ?>" data-dari="<?= e($hariIniIso) ?>" data-sampai="<?= e($hariIniIso) ?>">
                                <span>Hari Ini</span>
                                <small><?= e($fmtTanggalIndo($hariIniIso)) ?></small>
                            </button>
                            <button type="button" class="date-preset-item<?= ($dariAktif === $tujuhHariIso && $sampaiAktif === $hariIniIso) ? ' active' : '' ?>" data-dari="<?= e($tujuhHariIso) ?>" data-sampai="<?= e($hariIniIso) ?>">
                                <span>7 Hari Terakhir</span>
                                <small><?= e($fmtTanggalIndo($tujuhHariIso)) ?></small>
                            </button>
                            <button type="button" class="date-preset-item<?= ($dariAktif === $tigaPuluhIso && $sampaiAktif === $hariIniIso) ? ' active' : '' ?>" data-dari="<?= e($tigaPuluhIso) ?>" data-sampai="<?= e($hariIniIso) ?>">
                                <span>30 Hari Terakhir</span>
                                <small><?= e($fmtTanggalIndo($tigaPuluhIso)) ?></small>
                            </button>

                            <div class="date-dropdown-divider"></div>

                            <form action="<?= e(url('owner-laporan')) ?>" method="GET" class="date-picker-form" id="ownerDateRangeForm">
                                <input type="hidden" name="page" value="owner-laporan">
                                <label for="ownerInputDari" class="date-dropdown-label">Rentang Kustom</label>
                                <input type="date" id="ownerInputDari" name="dari" class="date-picker-input" value="<?= e($dariAktif) ?>" max="<?= e($hariIniIso) ?>">
                                <input type="date" id="ownerInputSampai" name="sampai" class="date-picker-input" value="<?= e($sampaiAktif) ?>" max="<?= e($hariIniIso) ?>">
                                <button type="submit" class="btn-apply-date">Terapkan Periode</button>
                            </form>
                        </div>
                    </div>

                    <button type="button" class="btn-ekspor-laporan" id="btnOpenExportModal">
                        Ekspor Laporan
                    </button>
                </div>
            </div>

            <div id="apiToastContainer" aria-live="polite"></div>

            <!-- 1. 3 KPI Summary Cards (Sesuai Figma: Pendapatan, Jumlah Pesanan, Pendapatan per Pesanan) -->
            <section class="laporan-kpi-grid" aria-label="Ringkasan Laporan">
                <article class="owner-kpi-card">
                    <div class="owner-kpi-top">
                        <div class="owner-kpi-icon warm">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="6" width="20" height="12" rx="2"></rect>
                                <circle cx="12" cy="12" r="2.5"></circle>
                                <path d="M6 12h.01M18 12h.01"></path>
                            </svg>
                        </div>
                        <span class="owner-kpi-label">Pendapatan</span>
                    </div>
                    <strong class="owner-kpi-value" id="kpiTotalPendapatan"><?= e(format_rupiah($totalPendapatan)) ?></strong>
                </article>

                <article class="owner-kpi-card">
                    <div class="owner-kpi-top">
                        <div class="owner-kpi-icon dark">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <line x1="16" y1="13" x2="8" y2="13"></line>
                                <line x1="16" y1="17" x2="8" y2="17"></line>
                                <line x1="10" y1="9" x2="8" y2="9"></line>
                            </svg>
                        </div>
                        <span class="owner-kpi-label">Jumlah Pesanan</span>
                    </div>
                    <strong class="owner-kpi-value" id="kpiTotalPesanan"><?= $totalPesanan ?></strong>
                </article>

                <article class="owner-kpi-card">
                    <div class="owner-kpi-top">
                        <div class="owner-kpi-icon dark">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
                            </svg>
                        </div>
                        <span class="owner-kpi-label">Pendapatan per Pesanan</span>
                    </div>
                    <strong class="owner-kpi-value" id="kpiAvgPesanan"><?= e(format_rupiah($avgPerPesanan)) ?></strong>
                </article>
            </section>

            <!-- 2. Charts Grid (Pesanan per Jam & Item Lunas per Kategori) -->
            <section class="owner-charts-grid" aria-label="Grafik Laporan">
                <article class="card owner-panel-card">
                    <h2 class="bottom-card-title">Pesanan per Jam</h2>
                    <svg class="owner-line-svg" id="ownerPerJamSvg" viewBox="0 0 430 185" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Grafik jumlah pesanan lunas per jam">
                        <?php for ($g = 0; $g <= 7; $g++):
                            $tickVal = $yMax - ($g * $yStep);
                            $gy      = round($yTop + ($g / 7) * $ySpan, 1);
                        ?>
                            <line x1="36" y1="<?= $gy ?>" x2="408" y2="<?= $gy ?>" stroke="#EFE8DF" stroke-width="1"></line>
                            <text x="28" y="<?= $gy + 3.5 ?>" fill="#8C7E74" font-size="9.5" text-anchor="end"><?= $tickVal ?></text>
                        <?php endfor; ?>

                        <?php foreach ($chartPoints as $pt): ?>
                            <line x1="<?= $pt['x'] ?>" y1="<?= $yTop ?>" x2="<?= $pt['x'] ?>" y2="<?= $yBottom ?>" stroke="#F5EFE8" stroke-width="1"></line>
                        <?php endforeach; ?>

                        <polyline id="ownerLinePolyline" fill="none" stroke="#5A3E2B" stroke-width="2" points="<?= e($polylineStr) ?>"></polyline>

                        <?php foreach ($chartPoints as $idx => $pt): ?>
                            <circle cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="3.4" fill="#5A3E2B"></circle>
                            <text x="<?= $pt['x'] ?>" y="<?= max(11.0, $pt['y'] - 7) ?>" fill="#2D231C" font-size="9.5" font-weight="600" text-anchor="middle"><?= (int) $pt['val'] ?></text>
                            <?php if ($idx % 2 === 0 || $idx === count($chartPoints) - 1): ?>
                                <text x="<?= $pt['x'] ?>" y="170" fill="#8C7E74" font-size="9.5" text-anchor="middle"><?= e($pt['label']) ?></text>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </svg>
                </article>

                <article class="card owner-panel-card">
                    <h2 class="bottom-card-title">Item Lunas per Kategori</h2>
                    <div class="donut-chart-container owner-donut-wrap">
                        <div class="donut-visual">
                            <svg id="ownerDonutSvg" width="172" height="172" viewBox="0 0 120 120" shape-rendering="geometricPrecision">
                                <circle class="donut-track" cx="60" cy="60" r="46" fill="none" stroke="#F4ECE1" stroke-width="14"<?= $totalItemLunas > 0 ? ' style="display:none;"' : '' ?>></circle>
                                <?php foreach ($donutSegments as $seg): ?>
                                    <?php if ($seg['dash_len'] > 0): ?>
                                        <circle class="donut-seg-circle" cx="60" cy="60" r="46" fill="none"
                                                stroke="<?= e($seg['warna']) ?>" stroke-width="14" stroke-linecap="butt"
                                                stroke-dasharray="<?= number_format($seg['dash_len'], 2, '.', '') ?> <?= number_format($seg['dash_gap'], 2, '.', '') ?>"
                                                stroke-dashoffset="-<?= number_format($seg['dashoffset'], 2, '.', '') ?>"
                                                transform="rotate(-90 60 60)"></circle>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <text id="ownerDonutTotalText" x="60" y="57" text-anchor="middle" font-size="14" font-weight="700" fill="#2D231C"><?= $totalItemLunas ?></text>
                                <text x="60" y="69" text-anchor="middle" font-size="7.5" fill="#8C7E74">Item Lunas</text>
                            </svg>
                        </div>

                        <div class="donut-legends owner-donut-legends" id="ownerDonutLegends">
                            <?php if ($donutSegments === []): ?>
                                <div class="legend-item">
                                    <span class="legend-dot" style="background: #E8D5BC;"></span>
                                    <div class="legend-text">
                                        <span class="legend-name">Belum ada data</span>
                                        <span class="legend-val">0 item | 0%</span>
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php foreach ($donutSegments as $seg): ?>
                                    <div class="legend-item">
                                        <span class="legend-dot" style="background: <?= e($seg['warna']) ?>;"></span>
                                        <div class="legend-text">
                                            <span class="legend-name"><?= e($seg['nama']) ?></span>
                                            <span class="legend-val"><?= (int) $seg['jumlah'] ?> item | <?= (int) $seg['persen'] ?>%</span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            </section>

            <!-- 3. Kartu Tabel Transaksi Lengkap (Sesuai Figma) -->
            <section class="card owner-panel-card laporan-trx-card" aria-label="Daftar Transaksi">
                <div class="laporan-trx-header">
                    <h2 class="bottom-card-title" style="margin-bottom: 2px;">Transaksi</h2>
                    <p class="laporan-trx-subtitle" id="laporanTrxSubtitle">
                        <?= e(count($transaksi) . ' dari ' . $totalPesanan . ' Pesanan, ' . $labelPeriodeSub . ' | ' . date('H:i')) ?>
                    </p>
                </div>

                <div class="laporan-trx-table-wrap">
                    <table class="laporan-trx-table">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>ID Pesanan</th>
                                <th>Meja</th>
                                <th>Menu</th>
                                <th class="text-center">Jumlah</th>
                                <th>Total</th>
                                <th>Metode Pembayaran</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody id="laporanTrxTbody">
                            <?php if ($transaksi === []): ?>
                                <tr>
                                    <td colspan="8" class="bs-empty-td">Belum ada transaksi pada periode terpilih.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($transaksi as $idx => $trx):
                                    $stBadge = $fmtStatusTransaksi($trx);
                                    $metodeLbl = strtoupper((string) ($trx['metode_pembayaran'] ?? 'tunai')) === 'QRIS' ? 'QRIS' : 'Tunai';
                                ?>
                                    <tr>
                                        <td><?= $idx + 1 ?></td>
                                        <td class="trx-id-cell"><?= e((string) ($trx['nomor'] ?? '-')) ?></td>
                                        <td><?= e((string) ($trx['no_meja'] ?? '-')) ?></td>
                                        <td class="trx-menu-cell"><?= e((string) (($trx['ringkasan_item'] ?? '') !== '' ? $trx['ringkasan_item'] : '-')) ?></td>
                                        <td class="text-center"><?= (int) ($trx['jumlah_item'] ?? 0) ?></td>
                                        <td class="trx-total-cell"><?= e(format_rupiah((int) ($trx['total_harga'] ?? 0))) ?></td>
                                        <td><?= e($metodeLbl) ?></td>
                                        <td class="text-center">
                                            <span class="trx-status-pill <?= e($stBadge['class']) ?>"><?= e($stBadge['text']) ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- 4. Bottom Grid: Menu Terlaris (Kiri) + Pesanan Masuk (Kanan) -->
            <section class="owner-bottom-grid" aria-label="Menu Terlaris dan Pesanan Masuk">
                <article class="card owner-panel-card owner-bestseller-card">
                    <h2 class="bottom-card-title">Menu Terlaris</h2>

                    <div class="best-seller-cards<?= $terlaris === [] ? ' is-empty' : '' ?>" id="ownerBestSellerCards">
                        <?php if ($terlaris === []): ?>
                            <div class="owner-empty-box">Belum ada data penjualan lunas pada periode terpilih.</div>
                        <?php else: ?>
                            <?php foreach (array_slice($terlaris, 0, 5) as $m): ?>
                                <div class="best-seller-item">
                                    <span class="bs-status-pill <?= !empty($m['tersedia']) ? 'bs-available' : 'bs-soldout' ?>">
                                        <?= !empty($m['tersedia']) ? 'Tersedia' : 'Habis' ?>
                                    </span>
                                    <div class="bs-thumb-wrap">
                                        <img src="<?= e($m['gambar_url']) ?>" alt="<?= e($m['nama_menu']) ?>" class="bs-thumb">
                                    </div>
                                    <h3 class="bs-name"><?= e($m['nama_menu']) ?></h3>
                                    <p class="bs-desc"><?= e($m['deskripsi'] !== '' ? $m['deskripsi'] : $m['kategori']) ?></p>
                                    <div class="bs-price"><?= e(format_rupiah($m['harga'] > 0 ? $m['harga'] : $m['pendapatan_menu'])) ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="bs-table-wrap">
                        <table class="bs-table">
                            <thead>
                                <tr>
                                    <th>Menu</th>
                                    <th class="text-center">Terjual</th>
                                    <th class="text-right">Pendapatan</th>
                                </tr>
                            </thead>
                            <tbody id="ownerBestSellerTbody">
                                <?php if ($terlaris === []): ?>
                                    <tr>
                                        <td colspan="3" class="bs-empty-td">Belum ada data penjualan lunas pada periode terpilih.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($terlaris as $m): ?>
                                        <tr>
                                            <td class="bs-td-name"><?= e($m['nama_menu']) ?></td>
                                            <td class="text-center"><?= (int) $m['total_terjual'] ?> item</td>
                                            <td class="text-right bs-td-rev"><?= e(format_rupiah($m['pendapatan_menu'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </article>

                <aside class="card owner-panel-card owner-incoming-card" id="ownerIncomingSection">
                    <div class="incoming-header">
                        <h2 class="bottom-card-title" style="margin-bottom: 2px;">Pesanan Masuk</h2>
                        <p class="incoming-subtitle" id="ownerIncomingSubtitle">
                            <?= e($labelPeriodeSub . ' | ' . count($masuk) . ' dari ' . $totalPesanan . ' pesanan') ?>
                        </p>
                    </div>

                    <div class="incoming-list-shell">
                        <div class="incoming-list" id="ownerIncomingList">
                            <?php if ($masuk === []): ?>
                                <div class="owner-empty-box">Belum ada pesanan masuk pada periode ini.</div>
                            <?php else: ?>
                                <?php foreach ($masuk as $row):
                                    $mapped   = kasir_map_baris_pesanan($row);
                                    $namaPel  = trim((string) ($row['nama_pelanggan'] ?? ''));
                                    $emailPel = trim((string) ($row['email_pelanggan'] ?? ''));
                                    $namaLine = $namaPel !== '' ? $namaPel : 'Tanpa nama';
                                    if ($emailPel !== '') {
                                        $namaLine .= ' (' . $emailPel . ')';
                                    }
                                ?>
                                    <div class="incoming-order-item">
                                        <div class="incoming-order-code"><?= e($mapped['nomor']) ?></div>
                                        <div class="incoming-order-lines">
                                            <div>Nama: <?= e($namaLine) ?></div>
                                            <div>Nomor Meja: <?= e($mapped['no_meja']) ?></div>
                                            <div>Menu: <?= e(($mapped['ringkasan_item'] !== '' ? $mapped['ringkasan_item'] : '-') . ' | ' . $mapped['jumlah_item'] . ' item') ?></div>
                                            <div>Metode Pembayaran: <?= e($mapped['metode_label']) ?></div>
                                            <div>Total: <?= e(format_rupiah($mapped['total_harga'])) ?></div>
                                        </div>
                                        <div class="incoming-badges">
                                            <div class="incoming-badge-row">
                                                <span>Status Pembayaran</span>
                                                <span class="badge-pill <?= e($mapped['badge_bayar_class']) ?>"><?= e($mapped['badge_bayar_text']) ?></span>
                                            </div>
                                            <div class="incoming-badge-row">
                                                <span>Status Pesanan</span>
                                                <span class="badge-pill <?= e($mapped['badge_status_class']) ?>"><?= e($mapped['badge_status_text']) ?></span>
                                            </div>
                                        </div>
                                        <div class="incoming-wait-line">
                                            Lama Menunggu: <?= e($fmtLamaMenunggu((int) ($row['menit_sejak_dipesan'] ?? 0))) ?>
                                        </div>
                                        <div class="incoming-actions">
                                            <button type="button" class="btn-lihat-detail btn-owner-detail" data-order-id="<?= (int) $row['id'] ?>">Lihat Detail</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </aside>
            </section>
        </div>
    </main>

    <!-- ==================== MODAL EKSPOR LAPORAN (SESUAI FIGMA) ==================== -->
    <div class="modal-overlay" id="ownerExportModal" role="dialog" aria-modal="true" aria-labelledby="exportModalTitle">
        <div class="modal-box export-modal-box">
            <div class="export-modal-header">
                <div>
                    <h3 class="export-modal-title" id="exportModalTitle">Ekspor Laporan</h3>
                    <p class="export-modal-subtitle">Pilih periode dan format file yang diinginkan.</p>
                </div>
                <button type="button" class="detail-modal-close" id="btnCloseExportModal" aria-label="Tutup modal">&times;</button>
            </div>

            <form id="ownerExportForm" class="export-form">
                <div class="export-field">
                    <label for="exportPeriodSelect" class="export-label">Periode</label>
                    <select id="exportPeriodSelect" class="export-select">
                        <option value="active" id="exportOptActive">Periode Aktif (<?= e($labelFilterTanggal) ?>)</option>
                        <option value="today" data-dari="<?= e($hariIniIso) ?>" data-sampai="<?= e($hariIniIso) ?>">Hari Ini (<?= e($fmtTanggalIndo($hariIniIso)) ?>)</option>
                        <option value="7days" data-dari="<?= e($tujuhHariIso) ?>" data-sampai="<?= e($hariIniIso) ?>">7 Hari Terakhir (<?= e($fmtTanggalIndo($tujuhHariIso)) ?> - <?= e($fmtTanggalIndo($hariIniIso)) ?>)</option>
                        <option value="30days" data-dari="<?= e($tigaPuluhIso) ?>" data-sampai="<?= e($hariIniIso) ?>">30 Hari Terakhir (<?= e($fmtTanggalIndo($tigaPuluhIso)) ?> - <?= e($fmtTanggalIndo($hariIniIso)) ?>)</option>
                    </select>
                </div>

                <div class="export-field">
                    <span class="export-label">Format File</span>
                    <div class="export-format-row">
                        <label class="export-radio-label">
                            <input type="radio" name="export_format" value="pdf" checked>
                            <span>PDF</span>
                        </label>
                        <label class="export-radio-label">
                            <input type="radio" name="export_format" value="excel">
                            <span>Excel (.XLSX)</span>
                        </label>
                    </div>
                </div>

                <div class="export-modal-footer">
                    <button type="button" class="btn-export-cancel" id="btnCancelExportModal">Batal</button>
                    <button type="submit" class="btn-export-submit" id="btnConfirmExport">Unduh</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ==================== MODAL DETAIL PESANAN OWNER ==================== -->
    <div class="modal-overlay" id="ownerDetailModal">
        <div class="modal-box detail-modal-box">
            <div class="detail-modal-header">
                <div>
                    <h3 class="modal-title" id="detailOrderTitle" style="margin-bottom:2px;">Detail Pesanan</h3>
                    <p class="antrean-subtitle" id="detailOrderSubtitle"></p>
                </div>
                <button type="button" class="detail-modal-close" id="btnCloseOwnerDetail" aria-label="Tutup">&times;</button>
            </div>

            <div class="detail-meta-grid">
                <div>
                    <span class="detail-meta-label">Pelanggan</span>
                    <span class="detail-meta-value" id="detailPelanggan">-</span>
                </div>
                <div>
                    <span class="detail-meta-label">Meja</span>
                    <span class="detail-meta-value" id="detailMeja">-</span>
                </div>
                <div class="detail-meta-payment">
                    <span class="detail-meta-label">Pembayaran</span>
                    <span class="detail-meta-value" id="detailPembayaran">-</span>
                </div>
                <div>
                    <span class="detail-meta-label">Status</span>
                    <span class="detail-meta-value" id="detailStatus">-</span>
                </div>
                <div>
                    <span class="detail-meta-label">Kasir Pemroses</span>
                    <span class="detail-meta-value" id="detailKasir">-</span>
                </div>
            </div>

            <div class="detail-note-box" id="detailNoteBox" style="display:none;"></div>
            <div class="detail-items-list" id="detailItemsList"></div>

            <div class="detail-sub-row">
                <span>Subtotal</span>
                <span id="detailSubtotal">Rp 0</span>
            </div>
            <div class="detail-sub-row">
                <span>Pajak (10%)</span>
                <span id="detailPajak">Rp 0</span>
            </div>
            <div class="detail-total-row">
                <span>Total (termasuk pajak)</span>
                <span id="detailTotalHarga">Rp 0</span>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-modal-cancel" id="btnCloseOwnerDetailFooter">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Area Cetak Khusus Ekspor PDF (Hanya Muncul Saat Print / Save as PDF) -->
    <section id="laporanPrintArea" class="laporan-print-area" aria-hidden="true"></section>

    <script id="ownerLaporanSnapshotJson" type="application/json"><?= json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>

    <script src="<?= e(asset('js/js-kasir/kasir-common.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-kasir/kasir-common.js')) ?>"></script>
    <script src="<?= e(asset('js/js-owner/laporan.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-owner/laporan.js')) ?>"></script>
</body>
</html>
