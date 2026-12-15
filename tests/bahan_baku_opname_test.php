<?php
/**
 * Suite pengujian Bahan Baku Mentah, Resep per Serving (+ Add-on),
 * Pemotongan Ganda Stok Jadi & Mentah, Penanganan Race Condition, & Stok Opname.
 *   - Hanya menggunakan database `quickbrew_test`.
 *   - Transport Midtrans sepenuhnya di-stub (0 panggilan jaringan keluar).
 */
declare(strict_types=1);

ini_set('session.save_path', sys_get_temp_dir());
ob_start();

$logFile = sys_get_temp_dir() . '/quickbrew_bahan_opname_test_' . getmypid() . '.log';
@unlink($logFile);
ini_set('log_errors', '1');
ini_set('error_log', $logFile);

const TEST_SERVER_KEY = 'DUMMY-Mid-server-UNITTEST-ONLY-000000';
const TEST_CLIENT_KEY = 'DUMMY-Mid-client-UNITTEST-ONLY-000000';
const TEST_APP_SECRET = 'dummy-app-secret-unittest-only-0123456789';

putenv('DB_NAME=quickbrew_test');
putenv('MIDTRANS_SERVER_KEY=' . TEST_SERVER_KEY);
putenv('MIDTRANS_CLIENT_KEY=' . TEST_CLIENT_KEY);
putenv('MIDTRANS_PROD=false');
putenv('APP_SECRET=' . TEST_APP_SECRET);
putenv('GEOFENCE_ENABLED=false');

$root = dirname(__DIR__);
require_once $root . '/config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/MenuModel.php';
require_once APP_ROOT . '/app/Models/MejaModel.php';
require_once APP_ROOT . '/app/Models/BahanBakuModel.php';
require_once APP_ROOT . '/app/Models/ResepMenuModel.php';
require_once APP_ROOT . '/app/Models/StokOpnameModel.php';
require_once APP_ROOT . '/app/Models/PemesananModel.php';
require_once APP_ROOT . '/app/Services/PembayaranService.php';
require_once APP_ROOT . '/app/Controllers/Pelanggan/PelangganController.php';

$pdo = db();
$activeDb = (string) $pdo->query('SELECT current_database()')->fetchColumn();
if ($activeDb !== 'quickbrew_test') {
    fwrite(STDERR, "KEAMANAN: Koneksi aktif bukan quickbrew_test ({$activeDb}). Dibatalkan.\n");
    exit(1);
}

// Reset bersih via SQL/QuickBrew.sql + uji idempotensi migrasi 005 (2x eksekusi)
$pdo->exec((string) file_get_contents(APP_ROOT . '/SQL/QuickBrew.sql'));
$mig005 = (string) file_get_contents(APP_ROOT . '/SQL/migrations/005_bahan_baku_resep_opname.sql');
$pdo->exec($mig005);
$pdo->exec($mig005);

$passed = 0;
$failed = 0;

function check(bool $cond, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

echo "=== Pengujian Bahan Baku Mentah, Resep, & Stok Opname (DB: {$activeDb}) ===\n\n";

$mejaId      = (int) $pdo->query('SELECT id FROM meja ORDER BY id LIMIT 1')->fetchColumn();
$kasirId     = (int) $pdo->query("SELECT id FROM pengguna WHERE role = 'kasir' LIMIT 1")->fetchColumn();
$americanoId = (int) $pdo->query("SELECT id FROM menu WHERE nama_menu = 'Americano'")->fetchColumn();
$caffeLatteId= (int) $pdo->query("SELECT id FROM menu WHERE nama_menu = 'Caffè Latte'")->fetchColumn();
$matchaId    = (int) $pdo->query("SELECT id FROM menu WHERE nama_menu = 'Matcha Latte'")->fetchColumn();
$tiramisuId  = (int) $pdo->query("SELECT id FROM menu WHERE nama_menu = 'Tiramisu'")->fetchColumn();

$idBahanByName = static function (string $nama) use ($pdo): int {
    $s = $pdo->prepare('SELECT id FROM bahan_baku WHERE nama_bahan = ?');
    $s->execute([$nama]);
    return (int) $s->fetchColumn();
};

$kopiId       = $idBahanByName('Biji Kopi Espresso');
$cupId        = $idBahanByName('Cup Gelas L + Lid');
$susuId       = $idBahanByName('Susu UHT Full Cream');
$matchaBhnId  = $idBahanByName('Bubuk Matcha');
$bobaBhnId    = $idBahanByName('Topping Boba');
$jellyBhnId   = $idBahanByName('Topping Grass Jelly');
$tiramisuLyg  = $idBahanByName('Loyang Tiramisu');

// =========================================================================
// 1. Verifikasi Seed Awal 27 Bahan, 28 Menu, & 3 Add-on
// =========================================================================
$semuaBahan = BahanBakuModel::all();
$semuaMenu  = MenuModel::all();
$semuaAddon = ResepMenuModel::semuaAddon();

$semuaStok50 = true;
foreach ($semuaMenu as $m) {
    if ($m['stock'] !== 50 || $m['status'] !== 'available') {
        $semuaStok50 = false;
        break;
    }
}

check(count($semuaBahan) === 27, 'Seed awal memuat 27 bahan baku mentah');
check(count($semuaMenu) === 28 && $semuaStok50, 'Seluruh 28 menu awal memiliki stok_efektif = 50 & status available (termasuk cake loyang 10.00/0.20)');
check(
    count($semuaAddon) === 3
    && isset($semuaAddon['extra-shot'][0], $semuaAddon['grass-jelly'][0], $semuaAddon['boba'][0]),
    'Seed resep_addon memuat takaran untuk extra-shot, grass-jelly, dan boba'
);

// =========================================================================
// 2. Bahan Baku Habis -> Menu Otomatis Soldout (Abu-Abu) Walau menu.stok > 0
// =========================================================================
$pdo->exec("UPDATE bahan_baku SET stok = 10.00 WHERE id = {$kopiId}"); // Americano butuh 18 g
$amLookup = MenuModel::findByIds([$americanoId])[$americanoId] ?? null;
$allMap   = array_column(MenuModel::all(), null, 'id');

check(
    $amLookup !== null
    && $amLookup['finished_stock'] === 50
    && $amLookup['stock'] === 0
    && $amLookup['status'] === 'soldout'
    && ($allMap[$americanoId]['status'] ?? '') === 'soldout'
    && ($allMap[$matchaId]['status'] ?? '') === 'available',
    'Saat Biji Kopi < 18 g, Americano otomatis soldout (stock=0) walau menu.stok=50 sedangkan Matcha tetap available'
);

// Nonaktifkan bahan (aktif=false) juga membuat menu soldout
$pdo->exec("UPDATE bahan_baku SET stok = 3000.00 WHERE id = {$kopiId}");
BahanBakuModel::update($matchaBhnId, ['aktif' => false]);
$matchaLookup = MenuModel::findByIds([$matchaId])[$matchaId] ?? null;
check(
    $matchaLookup !== null && $matchaLookup['stock'] === 0 && $matchaLookup['status'] === 'soldout',
    'Bahan baku berstatus aktif=false membuat menu terkait otomatis soldout'
);
BahanBakuModel::update($matchaBhnId, ['aktif' => true]);

// =========================================================================
// 3. Validasi Agregat Kebutuhan Lintas Item & Add-on di PemesananModel::price()
// =========================================================================
$pdo->exec("UPDATE bahan_baku SET stok = 30.00 WHERE id = {$kopiId}"); // Cukup untuk 1 (18g), tidak cukup untuk 2 menu (36g)
$agregatGagal = PemesananModel::price([
    ['id' => $americanoId, 'quantity' => 1, 'size' => 'S', 'type' => 'Hot', 'sugar' => 'Normal Sugar', 'ice' => 'Normal Ice', 'addons' => []],
    ['id' => $caffeLatteId, 'quantity' => 1, 'size' => 'L', 'type' => 'Ice', 'sugar' => 'Normal Sugar', 'ice' => 'Normal Ice', 'addons' => []],
]);
check(
    $agregatGagal['error'] !== null && str_contains($agregatGagal['error'], 'Biji Kopi Espresso'),
    'PemesananModel::price() menjumlahkan kebutuhan kopi lintas menu (18+18=36g > 30g) dan menolak checkout'
);

// Uji add-on ikut dihitung saat checkout: 1 Americano (18g) + 2x extra-shot -> total 18 + 9 = 27g <= 30g (lolos), tapi 2 Americano + extra-shot = 54g (ditolak)
$pdo->exec("UPDATE bahan_baku SET stok = 25.00 WHERE id = {$kopiId}");
$addonGagal = PemesananModel::price([
    ['id' => $americanoId, 'quantity' => 1, 'size' => 'S', 'type' => 'Ice', 'sugar' => 'Normal Sugar', 'ice' => 'Normal Ice', 'addons' => ['extra-shot']],
]);
check(
    $addonGagal['error'] !== null && str_contains($addonGagal['error'], 'Biji Kopi Espresso'),
    'PemesananModel::price() menghitung tambahan bahan add-on extra-shot (18+9=27g > 25g)'
);

// Kembalikan stok kopi
$pdo->exec("UPDATE bahan_baku SET stok = 3000.00 WHERE id = {$kopiId}");

// =========================================================================
// 4. Pelunasan Memotong Stok Jadi + Bahan Baku (Ukuran S=L + Add-on) & Idempoten
// =========================================================================
$pricedMix = PemesananModel::price([
    ['id' => $americanoId, 'quantity' => 1, 'size' => 'S', 'type' => 'Ice', 'sugar' => 'Normal Sugar', 'ice' => 'Normal Ice', 'addons' => ['extra-shot']],
    ['id' => $matchaId,    'quantity' => 1, 'size' => 'M', 'type' => 'Ice', 'sugar' => 'Less Sugar',   'ice' => 'Less Ice',   'addons' => ['boba', 'grass-jelly']],
    ['id' => $tiramisuId,  'quantity' => 5], // 5 serving * 0.20 loyang = 1.00 loyang
]);
check($pricedMix['error'] === null, 'Checkout campuran ukuran S/M, add-on, & 5 porsi dessert cake berhasil dihitung');

$mixId = PemesananModel::create([
    'meja_id' => $mejaId,
    'nama'    => 'Uji Pemotongan Bahan',
    'email'   => 'uji@example.com',
    'catatan' => null,
    'metode'  => 'tunai',
    'total'   => $pricedMix['total'],
    'lines'   => $pricedMix['lines'],
]);

$bayarMix = PemesananModel::bayarTunai($mixId, $kasirId);
$bayarMixUlang = PemesananModel::bayarTunai($mixId, $kasirId); // idempotent check

$amMenuSetelah    = (int) $pdo->query("SELECT stok FROM menu WHERE id = {$americanoId}")->fetchColumn();
$kopiSetelah      = BahanBakuModel::find($kopiId)['stok'];
$cupSetelah       = BahanBakuModel::find($cupId)['stok'];
$matchaSetelah    = BahanBakuModel::find($matchaBhnId)['stok'];
$susuSetelah      = BahanBakuModel::find($susuId)['stok'];
$bobaSetelah      = BahanBakuModel::find($bobaBhnId)['stok'];
$jellySetelah     = BahanBakuModel::find($jellyBhnId)['stok'];
$tiramisuSetelah  = BahanBakuModel::find($tiramisuLyg)['stok'];
$mutasiCountMix   = (int) $pdo->query("SELECT COUNT(*) FROM mutasi_stok_bahan WHERE pemesanan_id = {$mixId} AND jenis = 'keluar_penjualan'")->fetchColumn();

check(
    $bayarMix['ok'] === true && $bayarMix['kode'] === 'lunas'
    && $bayarMixUlang['ok'] === true && $bayarMixUlang['kode'] === 'sudah_lunas'
    && $amMenuSetelah === 49
    && $kopiSetelah === 2973.00   // 3000 - (18 + 9), ukuran S tetap takaran standar L = 18g
    && $cupSetelah === 498.00     // 500 - 2 cup
    && $matchaSetelah === 988.00  // 1000 - 12
    && $susuSetelah === 14800.00  // 15000 - 200
    && $bobaSetelah === 2455.00   // 2500 - 45
    && $jellySetelah === 2460.00  // 2500 - 40
    && $tiramisuSetelah === 9.00  // 10.00 - (5 * 0.20)
    && $mutasiCountMix === 7,     // tepat 7 baris bahan unik, tidak ganda saat bayar ulang
    'tandaiLunas() memotong menu.stok + bahan_baku (standar L + add-on + cake 0.20 loyang/porsi) tepat 1 kali + mutasi'
);

// =========================================================================
// 5. Race Condition Tunai: Si A Lunas Habiskan Bahan -> Si B Ditolak 'stok_habis'
// =========================================================================
$pdo->exec("UPDATE bahan_baku SET stok = 20.00 WHERE id = {$kopiId}"); // cukup 1 Americano (18g)
$pricedAm1 = PemesananModel::price([
    ['id' => $americanoId, 'quantity' => 1, 'size' => 'L', 'type' => 'Hot', 'sugar' => 'Normal Sugar', 'ice' => 'Normal Ice', 'addons' => []],
]);
$orderATunai = PemesananModel::create([
    'meja_id' => $mejaId, 'nama' => 'Pelanggan A', 'email' => 'a@example.com', 'catatan' => null,
    'metode' => 'tunai', 'total' => $pricedAm1['total'], 'lines' => $pricedAm1['lines'],
]);
$orderBTunai = PemesananModel::create([
    'meja_id' => $mejaId, 'nama' => 'Pelanggan B', 'email' => 'b@example.com', 'catatan' => null,
    'metode' => 'tunai', 'total' => $pricedAm1['total'], 'lines' => $pricedAm1['lines'],
]);

$resA = PemesananModel::bayarTunai($orderATunai, $kasirId);
$resB = PemesananModel::bayarTunai($orderBTunai, $kasirId);
check(
    $resA['ok'] === true && $resA['kode'] === 'lunas'
    && $resB['ok'] === false && $resB['kode'] === 'stok_habis'
    && str_contains($resB['pesan'], 'habis'),
    'Race condition Tunai: Si A lunas -> bayarTunai() Si B ditolak dengan kode stok_habis & pesan arahkan menu lain'
);

// =========================================================================
// 6. Race Condition QRIS Sebelum Scan: statusJson() & pembayaran() Auto-Cancel + Peringatan
// =========================================================================
// Kopi saat ini 2.00 g (< 18 g). Buat 2 pesanan QRIS seolah-olah dibuat sebelum kopi habis
$orderQris1 = PemesananModel::create([
    'meja_id' => $mejaId, 'nama' => 'QRIS Satu', 'email' => 'q1@example.com', 'catatan' => null,
    'metode' => 'qris', 'total' => $pricedAm1['total'], 'lines' => $pricedAm1['lines'],
]);
$oid1 = 'TRX-' . $orderQris1 . '-' . time();
PemesananModel::simpanQris($orderQris1, $oid1, '{"qr_string":"TEST1"}');

$orderQris2 = PemesananModel::create([
    'meja_id' => $mejaId, 'nama' => 'QRIS Dua', 'email' => 'q2@example.com', 'catatan' => null,
    'metode' => 'qris', 'total' => $pricedAm1['total'], 'lines' => $pricedAm1['lines'],
]);
$oid2 = 'TRX-' . $orderQris2 . '-' . (time() + 1);
PemesananModel::simpanQris($orderQris2, $oid2, '{"qr_string":"TEST2"}');

$cancelCalls = [];
$stubService = new PembayaranService(static function (string $method, string $url) use (&$cancelCalls): array {
    if ($method === 'POST' && str_ends_with($url, '/cancel')) {
        $cancelCalls[] = $url;
        return ['httpCode' => 200, 'body' => ['status_code' => '200', 'transaction_status' => 'cancel']];
    }
    return ['httpCode' => 404, 'body' => ['status_code' => '404']];
});

$_SESSION['qris_sync_last_at'] = time(); // tahan throttle sinkron supaya fokus ke cek stok habis
$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
$redirectTujuan = null;
$pelCtrl = new PelangganController($stubService, static function (string $to) use (&$redirectTujuan): void {
    $redirectTujuan = $to;
});

// 6a. Uji statusJson() pada $orderQris1
$_GET = ['id' => (string) $orderQris1, 't' => tok($orderQris1)];
ob_start();
$pelCtrl->statusJson();
$jsonQris1 = json_decode((string) ob_get_clean(), true);
$afterQ1   = PemesananModel::find($orderQris1);

check(
    is_array($jsonQris1)
    && ($jsonQris1['data']['status'] ?? '') === 'batal'
    && ($jsonQris1['data']['stok_habis'] ?? false) === true
    && str_contains((string) ($jsonQris1['data']['pesan'] ?? ''), 'pesan menu lain')
    && $afterQ1['status_pemesanan'] === 'batal'
    && count($cancelCalls) === 1,
    'statusJson() saat bahan habis otomatis /cancel Midtrans, batalkan pesanan, dan beri stok_habis=true'
);

// 6b. Uji pembayaran() pada $orderQris2
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['id' => (string) $orderQris2, 't' => tok($orderQris2)];
$redirectTujuan = null;
ob_start();
$pelCtrl->pembayaran();
ob_end_clean();
$afterQ2 = PemesananModel::find($orderQris2);

check(
    $afterQ2['status_pemesanan'] === 'batal'
    && $redirectTujuan !== null
    && str_contains($redirectTujuan, 'alasan=stok_habis')
    && count($cancelCalls) === 2,
    'pembayaran() saat bahan habis otomatis /cancel Midtrans dan mengarahkan ke status?alasan=stok_habis'
);

// =========================================================================
// 7. Race Condition QRIS Terlanjur Transfer Bersamaan: Clamp ke 0 + Mutasi
// =========================================================================
$pdo->exec("UPDATE bahan_baku SET stok = 5.00 WHERE id = {$kopiId}"); // < 18g, sisa simulasi transfer bersamaan
$orderQrisRace = PemesananModel::create([
    'meja_id' => $mejaId, 'nama' => 'QRIS Bersamaan', 'email' => 'q3@example.com', 'catatan' => null,
    'metode' => 'qris', 'total' => $pricedAm1['total'], 'lines' => $pricedAm1['lines'],
]);
$lunasRace = $stubService->tandaiLunas($orderQrisRace, 'qris');
$kopiAfterRace = BahanBakuModel::find($kopiId)['stok'];
$mutasiRace = $pdo->query("SELECT perubahan, stok_sebelum, stok_sesudah, catatan FROM mutasi_stok_bahan WHERE pemesanan_id = {$orderQrisRace} AND bahan_baku_id = {$kopiId}")->fetch();

check(
    $lunasRace === true
    && $kopiAfterRace === 0.0
    && is_array($mutasiRace)
    && (float) $mutasiRace['stok_sebelum'] === 5.0
    && (float) $mutasiRace['stok_sesudah'] === 0.0
    && str_contains((string) $mutasiRace['catatan'], 'Stok bahan kurang'),
    'QRIS terlanjur transfer di detik bersamaan tetap lunas, bahan di-clamp aman ke 0.00, dan dicatat di mutasi'
);

// =========================================================================
// 8. Siklus Lengkap Stok Opname (Pasca-Closed Order 21.30 WIB)
// =========================================================================
$opnameId = StokOpnameModel::buatDraft($kasirId, 'Opname tutup toko 21.30', date('Y-m-d'));
$draftDetail = StokOpnameModel::detail($opnameId);
check(
    $opnameId > 0
    && $draftDetail !== null
    && $draftDetail['status'] === 'draft'
    && count($draftDetail['items']) === 27,
    'buatDraft() membuat sesi opname dan men-snapshot 27 bahan aktif'
);

// Siapkan stok_fisik: semua sama kecuali Kopi (fisik 2500.00) dan Loyang Tiramisu (fisik 7.50)
$entries = [];
foreach ($draftDetail['items'] as $it) {
    $bid = $it['bahan_baku_id'];
    if ($bid === $kopiId) {
        $entries[] = ['bahan_baku_id' => $bid, 'stok_fisik' => 2500.00, 'keterangan' => 'Tambah stok cadangan gudang'];
    } elseif ($bid === $tiramisuLyg) {
        $entries[] = ['bahan_baku_id' => $bid, 'stok_fisik' => 7.50, 'keterangan' => '1.5 loyang rusak/basi'];
    } else {
        $entries[] = ['bahan_baku_id' => $bid, 'stok_fisik' => $it['stok_sistem']];
    }
}

$simpanOp = StokOpnameModel::simpanHitungFisik($opnameId, $entries);
$selesaiOp = StokOpnameModel::selesaikan($opnameId, $kasirId);

$kopiPascaOpname     = BahanBakuModel::find($kopiId)['stok'];
$tiramisuPascaOpname = BahanBakuModel::find($tiramisuLyg)['stok'];
$mutasiOpnameCount   = (int) $pdo->query("SELECT COUNT(*) FROM mutasi_stok_bahan WHERE stok_opname_id = {$opnameId} AND jenis = 'opname'")->fetchColumn();

$gandaDitolak = false;
try {
    StokOpnameModel::selesaikan($opnameId, $kasirId);
} catch (DomainException $e) {
    $gandaDitolak = true;
}

check(
    $selesaiOp['status'] === 'selesai'
    && $selesaiOp['item_disesuaikan'] === 2
    && $kopiPascaOpname === 2500.00
    && $tiramisuPascaOpname === 7.50
    && $mutasiOpnameCount === 2
    && $gandaDitolak,
    'StokOpnameModel::selesaikan() menyetel bahan_baku.stok=stok_fisik, menulis 2 mutasi opname, dan menolak finalisasi ganda'
);

// =========================================================================
// 9. BahanBakuModel::restok(), koreksi(), create(), ringkasan(), & ResepMenuModel::simpanResepMenu()
// =========================================================================
$bhnBaruId = BahanBakuModel::create([
    'nama_bahan'   => 'Gula Aren Cair',
    'satuan'       => 'ml',
    'stok'         => 500.00,
    'stok_minimum' => 100.00,
], $kasirId);
$setelahRestok  = BahanBakuModel::restok($bhnBaruId, 250.00, $kasirId, 'Kiriman supplier pagi');
$setelahRusak   = BahanBakuModel::koreksi($bhnBaruId, 50.00, 'rusak', $kasirId, 'Botol bocor');
$ringkasanBhn   = BahanBakuModel::ringkasan();
$addonStatus    = ResepMenuModel::ketersediaanAddon();

check(
    $bhnBaruId > 0
    && $setelahRestok['stok'] === 750.00
    && $setelahRusak['stok'] === 700.00
    && $ringkasanBhn['total'] === 28
    && ($addonStatus['extra-shot'] ?? false) === true,
    'BahanBakuModel create/restok/koreksi/ringkasan & ResepMenuModel::ketersediaanAddon() berjalan akurat'
);

@unlink($logFile);
echo "\nRingkasan Bahan Baku & Stok Opname: {$passed} lulus, {$failed} gagal.\n";
exit($failed === 0 ? 0 : 1);
