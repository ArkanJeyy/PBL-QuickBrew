<?php
require_once __DIR__ . '/component/pesanan-helper.php';

$order         = is_array($order ?? null) ? $order : null;
$flash         = is_array($flash ?? null) ? $flash : null;
$belumBayarCnt = max(0, (int) ($belumBayarCnt ?? 0));
$uangDiterima  = max(0, (int) ($uangDiterima ?? 0));

$namaStaf   = (string) ($user['nama'] ?? 'Kasir');
$roleStaf   = ucfirst((string) ($user['role'] ?? 'kasir'));
$inisial    = strtoupper(substr($namaStaf !== '' ? $namaStaf : 'K', 0, 1));
$pesananUrl = url('kasir-pesanan');

$bulanSingkat = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
    7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];
$formatWaktuSingkat = static function (?string $ts) use ($bulanSingkat): string {
    if ($ts === null || $ts === '') {
        return '-';
    }
    $time = strtotime($ts);
    if (!$time) {
        return $ts;
    }
    return date('d', $time) . ' ' . ($bulanSingkat[(int) date('n', $time)] ?? date('M', $time)) . ' ' . date('Y, H:i', $time);
};
$formatJamMenit = static function (?string $ts): string {
    if ($ts === null || $ts === '') {
        return '-';
    }
    $time = strtotime($ts);
    return $time ? date('H:i', $time) : '-';
};

$hariIniDetailIso = date('Y-m-d');
$kemarinDetailIso = date('Y-m-d', strtotime('-1 day'));
$minDetailIso     = kasir_batas_tanggal_min();
$fmtTanggalHeader = static function (string $iso) use ($bulanSingkat): string {
    $ts = strtotime($iso);
    if (!$ts) {
        return $iso;
    }
    return date('d', $ts) . ' ' . ($bulanSingkat[(int) date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
};

if ($order === null) {
    $pid              = 0;
    $orderNumber      = '-';
    $pageHeading      = 'Detail Pesanan';
    $pageSubheading   = 'Pesanan tidak ditemukan';
    $tglPesananDetail = $hariIniDetailIso;
} else {
    $pid              = (int) ($order['id'] ?? 0);
    $orderNumber      = (string) ($order['number'] ?? PemesananModel::displayNumber($pid));
    $detailSelfUrl    = url('kasir-pesanan-detail', ['id' => $pid]);
    $mapped           = kasir_map_baris_pesanan($order);
    $statusPemesanan  = $mapped['status'];
    $statusBayarRaw   = $mapped['status_bayar'];
    $isQris           = $mapped['is_qris'];
    $isPaid           = $mapped['is_paid'];
    $metodeLabel      = $mapped['metode_label'];
    $noMeja           = (string) ($order['no_meja'] ?? '-');
    $pelanggan        = (string) ($order['nama_pelanggan'] ?? '-');
    $email            = (string) ($order['email_pelanggan'] ?? '-');
    $catatan          = trim((string) ($order['catatan'] ?? ''));
    $catatanTampil    = $catatan !== '' ? $catatan : 'Tidak ada';
    $namaKasirOrder   = (string) ($order['nama_kasir'] ?? '-');
    $subtotalNum      = (int) ($order['subtotal'] ?? 0);
    $pajakNum         = (int) ($order['tax'] ?? 0);
    $totalNum         = (int) ($order['total_harga'] ?? 0);
    $subtotalRp       = format_rupiah($subtotalNum);
    $pajakRp          = format_rupiah($pajakNum);
    $totalRp          = format_rupiah($totalNum);
    $qrisRef          = trim((string) ($order['midtrans_order_id'] ?? ''));
    $deadline         = trim((string) ($order['deadline'] ?? ''));
    $batasBayarTeks   = $deadline !== '' ? ($deadline . ' WIB (15 menit)') : '-';
    $items            = is_array($order['items'] ?? null) ? $order['items'] : [];
    $waktuPemesanan   = (string) ($order['waktu_pemesanan'] ?? '');
    $waktuPembayaran  = $order['waktu_pembayaran'] ?? null;
    $diperbaruiPada   = (string) ($order['diperbarui_pada'] ?? '');

    $hasCashReceipt   = $isPaid && !$isQris && $uangDiterima >= $totalNum && $totalNum > 0;
    $kembalianNum     = $hasCashReceipt ? max(0, $uangDiterima - $totalNum) : 0;
    $uangDiterimaRp   = format_rupiah($uangDiterima);
    $kembalianRp      = format_rupiah($kembalianNum);

    $totalItemQty = 0;
    $itemNames    = [];
    foreach ($items as $it) {
        $totalItemQty += (int) ($it['jumlah'] ?? 0);
        if (!empty($it['nama_menu'])) {
            $itemNames[] = (string) $it['nama_menu'];
        }
    }
    $ringkasanItemTeks = $itemNames !== [] ? implode(' + ', $itemNames) : '-';

    $tsOrder          = strtotime($waktuPemesanan);
    $tglPesananDetail = $tsOrder ? date('Y-m-d', $tsOrder) : $hariIniDetailIso;

    if ($statusPemesanan === 'diproses' && $hasCashReceipt) {
        $pageHeading = 'Pembayaran Tunai Berhasil';
    } elseif ($statusPemesanan === 'batal' && $statusBayarRaw === 'expire') {
        $pageHeading = 'QRIS Kedaluwarsa';
    } else {
        $pageHeading = 'Pesanan';
    }
    $pageSubheading = 'Pesanan ' . $orderNumber . ' | ' . $formatWaktuSingkat($waktuPemesanan);
}

if ($tglPesananDetail === $hariIniDetailIso) {
    $lblTglDetail = 'Hari Ini, ' . $fmtTanggalHeader($tglPesananDetail);
} elseif ($tglPesananDetail === $kemarinDetailIso) {
    $lblTglDetail = 'Kemarin, ' . $fmtTanggalHeader($tglPesananDetail);
} else {
    $lblTglDetail = $fmtTanggalHeader($tglPesananDetail);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageHeading) ?> - QuickBrew</title>
    <?php require __DIR__ . '/../layouts/favicon.php'; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/css-kasir/dashboard.css') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/css/css-kasir/dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/css-kasir/pesanan.css') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/css/css-kasir/pesanan.css')) ?>">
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
            <a href="<?= e($pesananUrl) ?>" class="nav-link active">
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
            <?php require __DIR__ . '/sidebar-stok.php'; ?>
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
                <div class="detail-title-row">
                    <button type="button" class="kasir-mobile-menu-btn" id="btnKasirSidebarToggle" aria-label="Buka menu navigasi" aria-expanded="false">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="3" y1="6" x2="21" y2="6"></line>
                            <line x1="3" y1="12" x2="21" y2="12"></line>
                            <line x1="3" y1="18" x2="21" y2="18"></line>
                        </svg>
                    </button>
                    <a href="<?= e($pesananUrl) ?>" class="btn-back-header" title="Kembali ke Daftar Pesanan" aria-label="Kembali ke Daftar Pesanan">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="19" y1="12" x2="5" y2="12"></line>
                            <polyline points="12 19 5 12 12 5"></polyline>
                        </svg>
                    </a>
                    <div>
                        <h1 id="detailPageHeading"><?= e($pageHeading) ?></h1>
                        <p id="detailPageSubheading"><?= e($pageSubheading) ?></p>
                    </div>
                </div>
            </div>
            <div class="top-header-right">
                <div class="header-top-row">
                    <a href="<?= e(url('kasir-pesanan', ['status' => 'menunggu'])) ?>#antreanSection" class="btn-icon-bell" id="btnBellPending" aria-label="<?= $belumBayarCnt > 0 ? e($belumBayarCnt . ' pesanan menunggu pembayaran') : 'Tidak ada pesanan menunggu pembayaran' ?>" title="<?= $belumBayarCnt > 0 ? e($belumBayarCnt . ' pesanan menunggu pembayaran') : 'Tidak ada pesanan menunggu pembayaran' ?>">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                        </svg>
                        <span class="bell-badge"<?= $belumBayarCnt > 0 ? '' : ' style="display:none;"' ?>></span>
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
                    <button type="button" class="date-badge pesanan-date-filter" id="dateFilterBtn" aria-expanded="false" title="Pintasan tanggal pesanan">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                        <span><?= e($lblTglDetail) ?></span>
                        <svg class="date-chevron-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>

                    <div class="date-dropdown-menu" id="dateDropdownMenu">
                        <div class="date-dropdown-label">Pintasan Tanggal</div>
                        <a href="<?= e($pesananUrl) ?>" class="date-preset-item <?= $tglPesananDetail === $hariIniDetailIso ? 'active' : '' ?>">
                            <span>Hari Ini</span>
                            <small><?= e($fmtTanggalHeader($hariIniDetailIso)) ?></small>
                        </a>
                        <a href="<?= e(url('kasir-pesanan', ['tanggal' => $kemarinDetailIso])) ?>" class="date-preset-item <?= $tglPesananDetail === $kemarinDetailIso ? 'active' : '' ?>">
                            <span>Kemarin</span>
                            <small><?= e($fmtTanggalHeader($kemarinDetailIso)) ?></small>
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
                                value="<?= e($tglPesananDetail < $minDetailIso ? $hariIniDetailIso : $tglPesananDetail) ?>"
                                min="<?= e($minDetailIso) ?>"
                                max="<?= e($hariIniDetailIso) ?>"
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

<?php if ($order === null): ?>
        <?php $batasHariTampil = (int) ($batasRiwayat ?? KASIR_BATAS_RIWAYAT_HARI); ?>
        <section class="detail-card" style="max-width: 560px;">
            <h2 class="detail-card-title"><?= !empty($lewatBatasHari) ? 'Riwayat Pesanan Dibatasi' : 'Pesanan tidak ditemukan' ?></h2>
            <p class="ketentuan-text" style="margin-bottom: 18px;">
                <?= !empty($lewatBatasHari)
                    ? ('Riwayat pesanan kasir hanya menampilkan transaksi maksimal ' . $batasHariTampil . ' hari terakhir.')
                    : 'Data pesanan yang diminta tidak tersedia atau ID pesanan tidak valid.' ?>
            </p>
            <a href="<?= e($pesananUrl) ?>" class="btn-detail-primary btn-link-center">Kembali ke Daftar Pesanan</a>
        </section>
    </main>
    <script src="<?= e(asset('js/js-kasir/kasir-common.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-kasir/kasir-common.js')) ?>"></script>
    <script src="<?= e(asset('js/js-kasir/pesanan-detail.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-kasir/pesanan-detail.js')) ?>"></script>
</body>
</html>
<?php return; ?>
<?php endif; ?>

        <!-- ===== Layout 2 Kolom ===== -->
        <div class="detail-grid"
             id="detailPageContainer"
             data-order-id="<?= $pid ?>"
             data-detail-url="<?= e($detailSelfUrl) ?>"
             data-api-url="<?= e(BASE_URL . '/api/kasir/pemesanan.php') ?>"
             data-pesanan-url="<?= e($pesananUrl) ?>"
             data-assets-url="<?= e(asset('')) ?>"
             data-kasir-name="<?= e($namaStaf) ?>"
             data-uang-diterima="<?= $uangDiterima ?>">

            <!-- ==================== KOLOM KIRI: RINCIAN / DETAIL PESANAN ==================== -->
            <section class="detail-card">
                <h2 class="detail-card-title">Detail Pesanan</h2>

                <div class="detail-order-head">
                    <span class="detail-order-id"><?= e($orderNumber) ?></span>
                    <span class="badge-meja-solid">Meja <?= e($noMeja) ?></span>
                </div>

                <div class="detail-meta-list">
                    <div class="detail-meta-row">
                        <span class="meta-label">Pelanggan</span>
                        <span class="meta-value"><?= e($pelanggan) ?></span>
                    </div>
                    <div class="detail-meta-row">
                        <span class="meta-label">Email</span>
                        <span class="meta-value"><?= e($email) ?></span>
                    </div>
                    <div class="detail-meta-row">
                        <span class="meta-label">Metode</span>
                        <span class="meta-value"><?= e($metodeLabel) ?></span>
                    </div>
                    <div class="detail-meta-row">
                        <span class="meta-label">Kasir Pemroses</span>
                        <span class="meta-value" id="detailKasirMeta"><?= e($namaKasirOrder !== '' ? $namaKasirOrder : '-') ?></span>
                    </div>
                    <?php if ($isQris && !$isPaid && $statusPemesanan !== 'batal'): ?>
                        <div class="detail-meta-row" id="detailDeadlineMetaRow">
                            <span class="meta-label">Batas Bayar QRIS</span>
                            <span class="meta-value"><?= e($batasBayarTeks) ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($isQris && $qrisRef !== ''): ?>
                        <div class="detail-meta-row">
                            <span class="meta-label">ID Referensi</span>
                            <span class="meta-value"><?= e($qrisRef) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="detail-status-badges" id="detailStatusBadges">
                    <span class="badge-pill <?= e($mapped['badge_bayar_class']) ?>" id="badgePembayaran"><?= e($mapped['badge_bayar_text']) ?></span>
                    <span class="badge-pill <?= e($mapped['badge_status_class']) ?>" id="badgeStatus"><?= e($mapped['badge_status_text']) ?></span>
                </div>

                <!-- Item Pesanan (Real dari PostgreSQL) -->
                <div class="detail-items-section">
                    <?php foreach ($items as $item): ?>
                        <?php
                        $opt      = is_array($item['options'] ?? null) ? $item['options'] : [];
                        $sizeTxt  = !empty($opt['size']) ? ' (' . $opt['size'] . ')' : '';
                        $imgRel   = (string) ($item['image'] ?? 'images/logo.png');
                        $imgUrl   = preg_match('#^https?://#i', $imgRel) ? $imgRel : asset($imgRel);
                        $varLines = [];
                        if (!empty($opt['variants']) && is_array($opt['variants'])) {
                            $varLines[] = implode(' | ', $opt['variants']);
                        }
                        if (!empty($opt['addons']) && is_array($opt['addons'])) {
                            $addonParts = array_map(static fn (array $a): string =>
                                (string) ($a['label'] ?? '') . (!empty($a['price']) ? ' (+' . format_rupiah((int) $a['price']) . ')' : ''),
                                $opt['addons']
                            );
                            $varLines[] = 'Tambahan: ' . implode(', ', $addonParts);
                        }
                        if ($varLines === [] && (!empty($opt['raw']) || !empty($item['catatan']))) {
                            $varLines[] = (string) ($opt['raw'] ?? $item['catatan']);
                        }
                        $catatanItem = trim((string) ($item['catatan_item'] ?? ''));
                        if ($catatanItem !== '') {
                            $varLines[] = 'Catatan item: ' . $catatanItem;
                        }
                        ?>
                        <div class="detail-item-card">
                            <div class="detail-item-top">
                                <img src="<?= e($imgUrl) ?>" alt="<?= e((string) ($item['nama_menu'] ?? 'Menu')) ?>" class="detail-item-img">
                                <div class="detail-item-info">
                                    <div class="detail-item-name"><?= (int) ($item['jumlah'] ?? 0) ?> &times; <?= e((string) ($item['nama_menu'] ?? '-')) ?><?= e($sizeTxt) ?></div>
                                    <div class="detail-item-price"><?= e(format_rupiah((int) ($item['subtotal'] ?? 0))) ?></div>
                                </div>
                            </div>
                            <?php if ($varLines !== []): ?>
                                <div class="detail-item-variants">
                                    <?php foreach ($varLines as $varLine): ?>
                                        <div><?= e($varLine) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="detail-note">
                    Catatan: <?= e($catatanTampil) ?>
                </div>

                <div class="detail-summary">
                    <div class="detail-summary-row">
                        <span>Subtotal</span>
                        <span><?= e($subtotalRp) ?></span>
                    </div>
                    <div class="detail-summary-row">
                        <span>Pajak (10%)</span>
                        <span><?= e($pajakRp) ?></span>
                    </div>
                    <div class="detail-summary-total">
                        <span>Total Pembayaran</span>
                        <span><?= e($totalRp) ?></span>
                    </div>
                </div>
            </section>

            <!-- ==================== KOLOM KANAN: AKSI BAYAR, STATUS & RIWAYAT ==================== -->
            <aside class="detail-side-col" id="detailSideCol">

                <?php if ($statusPemesanan === 'batal'): ?>
                    <div class="detail-card" id="detailActionCard">
                        <h2 class="detail-card-title"><?= $statusBayarRaw === 'expire' ? 'Transaksi QRIS Kedaluwarsa' : 'Pesanan Dibatalkan' ?></h2>

                        <div class="status-callout callout-danger">
                            <div class="callout-title">
                                <?= $statusBayarRaw === 'expire' ? 'Waktu pembayaran QRIS (15 menit) telah habis' : 'Pesanan ini telah dibatalkan' ?>
                            </div>
                            <div class="callout-desc">
                                <?= $statusBayarRaw === 'expire'
                                    ? 'Transaksi QRIS melewati batas waktu pembayaran sehingga dibatalkan otomatis.'
                                    : 'Pesanan dibatalkan dan tidak dilanjutkan ke dapur.' ?>
                            </div>
                        </div>

                        <div class="payment-result-rows">
                            <div class="payment-result-row">
                                <span>Status Pembayaran</span>
                                <strong><?= e($mapped['badge_bayar_text']) ?></strong>
                            </div>
                            <div class="payment-result-row">
                                <span>Status Pesanan</span>
                                <strong><?= e($mapped['badge_status_text']) ?></strong>
                            </div>
                        </div>

                        <div class="detail-divider"></div>

                        <div class="detail-side-actions">
                            <a href="<?= e($pesananUrl) ?>" class="btn-detail-primary btn-link-center">Kembali ke Daftar Pesanan</a>
                        </div>
                    </div>

                <?php elseif ($statusPemesanan === 'diproses' && $hasCashReceipt): ?>
                    <div class="detail-card" id="detailActionCard">
                        <h2 class="detail-card-title">Pembayaran Tercatat</h2>

                        <div class="status-callout callout-success">
                            <div class="callout-title"><?= e($totalRp) ?> sudah Lunas</div>
                            <div class="callout-desc">Pesanan sekarang diproses.</div>
                        </div>

                        <div class="payment-result-rows">
                            <div class="payment-result-row">
                                <span>Uang diterima</span>
                                <span><?= e($uangDiterimaRp) ?></span>
                            </div>
                            <div class="payment-result-row is-highlight">
                                <span>Kembalian</span>
                                <strong><?= e($kembalianRp) ?></strong>
                            </div>
                        </div>

                        <p class="payment-helper-caption">Serahkan kembalian beserta struk ke pelanggan.</p>

                        <div class="payment-confirmed-by">
                            <span>Dikonfirmasi oleh</span>
                            <strong><?= e($namaKasirOrder !== '-' && $namaKasirOrder !== '' ? $namaKasirOrder : $namaStaf) ?> | Kasir</strong>
                        </div>

                        <div class="detail-side-actions">
                            <button type="button" class="btn-detail-primary btn-detail-status" data-order-id="<?= $pid ?>" data-order-nomor="<?= e($orderNumber) ?>" data-aksi="siap">Siap Antar</button>
                            <button type="button" class="btn-detail-outline btn-open-struk-modal" data-order-id="<?= $pid ?>">Cetak Struk</button>
                            <a href="<?= e($pesananUrl) ?>" class="btn-detail-outline btn-link-center">Kembali ke Pesanan</a>
                        </div>
                    </div>

                <?php else: ?>
                    <div class="detail-card" id="detailActionCard">
                        <h2 class="detail-card-title">Tujuan Pengantaran</h2>

                        <div class="destination-table">Meja <?= e($noMeja) ?></div>
                        <div class="destination-customer"><?= e($pelanggan) ?></div>
                        <div class="destination-phone"><?= e($email) ?></div>

                        <?php if ($isPaid): ?>
                            <div class="detail-divider"></div>
                            <div class="payment-confirmed-by" style="border-top:none;padding-top:0;margin-bottom:14px;">
                                <span>Pembayaran Lunas (<?= e($metodeLabel) ?>)</span>
                                <strong><?= e($namaKasirOrder !== '' && $namaKasirOrder !== '-' ? $namaKasirOrder : 'Sistem') ?></strong>
                            </div>
                        <?php else: ?>
                            <div class="detail-divider"></div>
                        <?php endif; ?>

                        <div class="detail-side-actions">
                            <?php if ($statusPemesanan === 'menunggu_pembayaran' && !$isQris): ?>
                                <button type="button" class="btn-detail-primary btn-open-tunai-modal" data-order-id="<?= $pid ?>">Bayar Tunai</button>
                                <button type="button" class="btn-detail-outline" id="btnOpenCancelModal">Batalkan Pesanan</button>
                            <?php elseif ($statusPemesanan === 'menunggu_pembayaran' && $isQris): ?>
                                <button type="button" class="btn-detail-primary btn-open-qris-modal" data-order-id="<?= $pid ?>">Cek Status QRIS</button>
                                <button type="button" class="btn-detail-outline" id="btnOpenCancelModal">Batalkan Pesanan</button>
                            <?php elseif ($statusPemesanan === 'diproses'): ?>
                                <button type="button" class="btn-detail-primary btn-detail-status" data-order-id="<?= $pid ?>" data-order-nomor="<?= e($orderNumber) ?>" data-aksi="siap">Siap Antar</button>
                                <button type="button" class="btn-detail-outline btn-open-struk-modal" data-order-id="<?= $pid ?>">Cetak Struk</button>
                            <?php elseif ($statusPemesanan === 'siap'): ?>
                                <button type="button" class="btn-detail-primary btn-detail-status" data-order-id="<?= $pid ?>" data-order-nomor="<?= e($orderNumber) ?>" data-aksi="selesai">Selesai</button>
                                <button type="button" class="btn-detail-outline btn-open-struk-modal" data-order-id="<?= $pid ?>">Cetak Struk</button>
                            <?php else: ?>
                                <button type="button" class="btn-detail-primary btn-open-struk-modal" data-order-id="<?= $pid ?>">Cetak Struk</button>
                                <a href="<?= e($pesananUrl) ?>" class="btn-detail-outline btn-link-center">Kembali ke Pesanan</a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($statusPemesanan === 'menunggu_pembayaran' && $isQris): ?>
                        <div class="detail-card" id="detailQrisInfoCard">
                            <h2 class="detail-card-title">Ketentuan Pembayaran QRIS</h2>
                            <p class="ketentuan-text">Kasir tidak menerima uang fisik untuk pesanan QRIS. Cek status QRIS untuk menyinkronkan pembayaran Midtrans, atau batalkan pesanan bila pelanggan ingin memesan ulang dengan Tunai.</p>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <div class="detail-card">
                    <h2 class="detail-card-title">Riwayat Pesanan</h2>
                    <ul class="history-list history-detailed" id="orderHistoryList">
                        <li class="history-item">
                            <span class="history-time"><?= e($formatJamMenit($waktuPemesanan)) ?></span>
                            <span class="history-dot"></span>
                            <div class="history-content">
                                <div class="history-main-text">Pesanan diterima (<?= e($metodeLabel) ?>)</div>
                                <div class="history-sub-text"><?= e($totalItemQty) ?> item &bull; <?= e($totalRp) ?></div>
                            </div>
                        </li>
                        <?php if ($isPaid): ?>
                            <li class="history-item">
                                <span class="history-time"><?= e($formatJamMenit($waktuPembayaran ? (string) $waktuPembayaran : $diperbaruiPada)) ?></span>
                                <span class="history-dot"></span>
                                <div class="history-content">
                                    <div class="history-main-text">Pembayaran diterima &bull; Diproses</div>
                                    <div class="history-sub-text">Metode <?= e($metodeLabel) ?><?= $namaKasirOrder !== '' && $namaKasirOrder !== '-' ? ' &bull; ' . e($namaKasirOrder) : '' ?></div>
                                </div>
                            </li>
                        <?php endif; ?>
                        <?php if ($statusPemesanan === 'siap'): ?>
                            <li class="history-item">
                                <span class="history-time"><?= e($formatJamMenit($diperbaruiPada)) ?></span>
                                <span class="history-dot"></span>
                                <div class="history-content">
                                    <div class="history-main-text">Siap diantar</div>
                                    <div class="history-sub-text">Menuju Meja <?= e($noMeja) ?></div>
                                </div>
                            </li>
                        <?php elseif ($statusPemesanan === 'selesai'): ?>
                            <li class="history-item">
                                <span class="history-time"><?= e($formatJamMenit($diperbaruiPada)) ?></span>
                                <span class="history-dot" style="background-color: #16A34A;"></span>
                                <div class="history-content">
                                    <div class="history-main-text">Pesanan selesai</div>
                                    <div class="history-sub-text">Sudah diterima pelanggan di Meja <?= e($noMeja) ?></div>
                                </div>
                            </li>
                        <?php elseif ($statusPemesanan === 'batal'): ?>
                            <li class="history-item">
                                <span class="history-time"><?= e($formatJamMenit($diperbaruiPada)) ?></span>
                                <span class="history-dot" style="background-color: #DC2626;"></span>
                                <div class="history-content">
                                    <div class="history-main-text"><?= $statusBayarRaw === 'expire' ? 'QRIS kedaluwarsa' : 'Pesanan dibatalkan' ?></div>
                                    <div class="history-sub-text">Status pembayaran: <?= e($mapped['badge_bayar_text']) ?></div>
                                </div>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>

            </aside>

        </div><!-- /detail-grid -->

    </main>

    <!-- ==================== MODAL 1: KONFIRMASI PEMBAYARAN TUNAI (TERINTEGRASI DB) ==================== -->
    <div class="modal-overlay" id="tunaiVerifyModal" role="dialog" aria-modal="true" aria-labelledby="tunaiVerifyModalTitle">
        <div class="verify-modal-box">
            <div class="verify-modal-header">
                <div>
                    <h3 class="verify-modal-title" id="tunaiVerifyModalTitle">Konfirmasi Pembayaran Tunai</h3>
                    <p class="verify-modal-subtitle">Periksa ulang total sebelum konfirmasi.</p>
                </div>
                <button type="button" class="verify-modal-close" id="btnCloseTunaiModal" aria-label="Tutup">&times;</button>
            </div>

            <div class="verify-modal-grid">
                <div class="verify-col-left">
                    <div class="verify-order-title">ID Pesanan <span id="tvOrderId"><?= e($orderNumber) ?></span></div>
                    <div class="verify-info-list">
                        <div class="verify-info-line" id="tvCustomer"><?= e($pelanggan) ?> (<?= e($email) ?>)</div>
                        <div class="verify-info-line">Nomor Meja: <span id="tvMeja"><?= e($noMeja) ?></span></div>
                        <div class="verify-info-line">Nama / Jumlah Item: <span id="tvItemSummary"><?= e($ringkasanItemTeks) ?> (<?= $totalItemQty ?> item)</span></div>
                        <div class="verify-info-line">Metode Pembayaran: <strong>Tunai</strong></div>
                    </div>

                    <div class="verify-badge-rows">
                        <div class="verify-badge-row">
                            <span>Status Pembayaran</span>
                            <span class="badge-pill <?= e($mapped['badge_bayar_class']) ?>" id="tvBadgeBayar"><?= e($mapped['badge_bayar_text']) ?></span>
                        </div>
                        <div class="verify-badge-row">
                            <span>Status Pesanan</span>
                            <span class="badge-pill <?= e($mapped['badge_status_class']) ?>" id="tvBadgeStatus"><?= e($mapped['badge_status_text']) ?></span>
                        </div>
                    </div>

                    <div class="verify-info-line verify-duration">Waktu Pesanan: <span id="tvDurasi"><?= e($waktuPemesanan) ?></span></div>

                    <div class="verify-divider"></div>

                    <div class="verify-items-wrap" id="tvItemsList"></div>
                </div>

                <form class="verify-col-right" id="tunaiVerifyForm" method="POST" action="<?= e($detailSelfUrl) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="aksi" value="bayar_tunai">
                    <input type="hidden" name="pesanan_id" id="tunaiPesananId" value="<?= $pid ?>">
                    <input type="hidden" name="uang_diterima" id="tunaiUangDiterimaHidden" value="">

                    <h4 class="verify-section-heading">Ringkasan Pembayaran</h4>
                    <div class="verify-note-line">Catatan: <span id="tvCatatan"><?= e($catatanTampil) ?></span></div>

                    <div class="verify-summary-rows">
                        <div class="verify-summary-row">
                            <span>Subtotal</span>
                            <span id="tvSubtotal"><?= e($subtotalRp) ?></span>
                        </div>
                        <div class="verify-summary-row">
                            <span>Pajak (10%)</span>
                            <span id="tvPajak"><?= e($pajakRp) ?></span>
                        </div>
                    </div>

                    <div class="verify-divider"></div>

                    <div class="verify-total-row">
                        <span>Total Pembayaran</span>
                        <span id="tvTotal"><?= e($totalRp) ?></span>
                    </div>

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
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==================== MODAL 2: VERIFIKASI PEMBAYARAN QRIS (TERINTEGRASI DB) ==================== -->
    <div class="modal-overlay" id="qrisVerifyModal" role="dialog" aria-modal="true" aria-labelledby="qrisVerifyModalTitle">
        <div class="verify-modal-box">
            <div class="verify-modal-header">
                <div>
                    <h3 class="verify-modal-title" id="qrisVerifyModalTitle">Verifikasi Pembayaran QRIS</h3>
                    <p class="verify-modal-subtitle">Sinkronkan status pembayaran digital pelanggan dari Midtrans.</p>
                </div>
                <button type="button" class="verify-modal-close" id="btnCloseQrisModal" aria-label="Tutup">&times;</button>
            </div>

            <div class="verify-modal-grid">
                <div class="verify-col-left">
                    <div class="verify-order-title">ID Pesanan <span id="qvOrderId"><?= e($orderNumber) ?></span></div>
                    <div class="verify-info-list">
                        <div class="verify-info-line" id="qvCustomer"><?= e($pelanggan) ?> (<?= e($email) ?>)</div>
                        <div class="verify-info-line">Nomor Meja: <span id="qvMeja"><?= e($noMeja) ?></span></div>
                        <div class="verify-info-line">Nama / Jumlah Item: <span id="qvItemSummary"><?= e($ringkasanItemTeks) ?> (<?= $totalItemQty ?> item)</span></div>
                        <div class="verify-info-line">Metode Pembayaran: <strong>QRIS</strong></div>
                    </div>

                    <div class="verify-badge-rows">
                        <div class="verify-badge-row">
                            <span>Status Pembayaran</span>
                            <span class="badge-pill <?= e($mapped['badge_bayar_class']) ?>" id="qvBadgeBayar"><?= e($mapped['badge_bayar_text']) ?></span>
                        </div>
                        <div class="verify-badge-row">
                            <span>Status Pesanan</span>
                            <span class="badge-pill <?= e($mapped['badge_status_class']) ?>" id="qvBadgeStatus"><?= e($mapped['badge_status_text']) ?></span>
                        </div>
                    </div>

                    <div class="verify-info-line verify-duration">Waktu Pesanan: <span id="qvDurasi"><?= e($waktuPemesanan) ?></span></div>
                    <div class="verify-info-line verify-duration">Batas Waktu QRIS: <strong id="qvBatasBayar"><?= e($batasBayarTeks) ?></strong></div>

                    <div class="verify-divider"></div>

                    <div class="verify-items-wrap" id="qvItemsList"></div>
                </div>

                <form class="verify-col-right" id="qrisVerifyForm" method="POST" action="<?= e($detailSelfUrl) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="aksi" value="cek_qris">
                    <input type="hidden" name="pesanan_id" id="qrisPesananId" value="<?= $pid ?>">

                    <h4 class="verify-section-heading">Detail Tagihan QRIS</h4>
                    <div class="verify-note-line">Catatan: <span id="qvCatatan"><?= e($catatanTampil) ?></span></div>

                    <div class="qris-info-box">
                        <div class="qris-info-title">Pembayaran Non-Tunai (Masa Aktif 15 Menit)</div>
                        <div class="qris-info-desc">Sistem mengecek status dana dari Midtrans. Jika sudah settlement, pesanan otomatis diproses dan stok dikurangi.</div>
                        <div class="qris-ref-code">ID Referensi: <strong id="qvRef"><?= e($qrisRef !== '' ? $qrisRef : 'Belum terdaftar') ?></strong></div>
                    </div>

                    <div class="verify-summary-rows">
                        <div class="verify-summary-row">
                            <span>Subtotal</span>
                            <span id="qvSubtotal"><?= e($subtotalRp) ?></span>
                        </div>
                        <div class="verify-summary-row">
                            <span>Pajak (10%)</span>
                            <span id="qvPajak"><?= e($pajakRp) ?></span>
                        </div>
                    </div>

                    <div class="verify-divider"></div>

                    <div class="verify-total-row">
                        <span>Total Tagihan QRIS</span>
                        <span id="qvTotal"><?= e($totalRp) ?></span>
                    </div>

                    <div class="verify-modal-actions" style="margin-top: 22px;">
                        <button type="submit" class="btn-verify-primary" id="btnSubmitQrisCheck">Cek Status QRIS</button>
                        <button type="button" class="btn-verify-outline" id="btnCancelQrisModal">Tutup</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==================== MODAL 3: CETAK STRUK DAPUR (TANPA HARGA) ==================== -->
    <div class="modal-overlay" id="strukModal" role="dialog" aria-modal="true" aria-labelledby="strukModalTitle">
        <div class="verify-modal-box struk-modal-box">
            <div class="verify-modal-header">
                <div>
                    <h3 class="verify-modal-title" id="strukModalTitle">Cetak Struk</h3>
                </div>
                <span class="struk-print-brand">Pesanan - QuickBrew</span>
                <button type="button" class="verify-modal-close" id="btnCloseStrukModal" aria-label="Tutup">&times;</button>
            </div>

            <div class="verify-modal-grid">
                <div class="verify-col-left">
                    <div class="verify-order-title">ID Pesanan <span id="smOrderId"><?= e($orderNumber) ?></span></div>
                    <div class="verify-info-list">
                        <div class="verify-info-line">Nama: <span id="smCustomer"><?= e($pelanggan) ?> (<?= e($email) ?>)</span></div>
                        <div class="verify-info-line">Nomor Meja: <span id="smMeja"><?= e($noMeja) ?></span></div>
                        <div class="verify-info-line">Menu / Jumlah Item: <span id="smItemSummary"><?= e($ringkasanItemTeks) ?> / <?= $totalItemQty ?> item</span></div>
                        <div class="verify-info-line">Kasir Pemroses: <span id="smKasir"><?= e($namaKasirOrder !== '' ? $namaKasirOrder : '-') ?></span></div>
                    </div>

                    <div class="verify-badge-rows">
                        <div class="verify-badge-row">
                            <span>Status Pesanan</span>
                            <span class="badge-pill <?= e($mapped['badge_status_class']) ?>" id="smBadgeStatus"><?= e($mapped['badge_status_text']) ?></span>
                        </div>
                    </div>

                    <div class="verify-divider"></div>

                    <div class="verify-items-wrap" id="smItemsList"></div>
                </div>

                <div class="verify-col-right">
                    <h4 class="verify-section-heading">Catatan Pesanan</h4>
                    <div class="verify-note-line" style="margin-bottom: 18px;">Catatan: <span id="smCatatan"><?= e($catatanTampil) ?></span></div>

                    <div class="verify-modal-actions" id="strukActionsConfirm">
                        <button type="button" class="btn-verify-primary" id="btnConfirmCetakStruk">Cetak Struk</button>
                        <button type="button" class="btn-verify-outline" id="btnCancelStrukModal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ==================== MODAL 4: KONFIRMASI AKSI STATUS (SIAP / SELESAI / BATAL) ==================== -->
    <div class="modal-overlay" id="confirmModal" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
        <form class="modal-box" id="confirmModalForm" method="POST" action="<?= e($detailSelfUrl) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="pesanan_id" id="confirmOrderId" value="<?= $pid ?>">
            <input type="hidden" name="aksi" id="confirmOrderAction" value="">
            <div class="modal-icon-wrapper" id="confirmModalIconWrap">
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
    <script src="<?= e(asset('js/js-kasir/pesanan-detail.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-kasir/pesanan-detail.js')) ?>"></script>

</body>
</html>
