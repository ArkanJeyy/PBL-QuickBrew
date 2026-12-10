<?php

/**
 * Pengujian awal API PostGIS Geofencing.
 *
 * Menjalankan pemeriksaan syntax seluruh file API
 * dan memeriksa kesiapan dependensi backend.
 *
 * Jalankan:
 * php tests/geofence_api_test.php
 */

$root = dirname(__DIR__);

$lulus = 0;
$gagal = 0;
$tertunda = 0;

function cek(
    string $nama,
    bool $kondisi
): void {
    global $lulus, $gagal;

    if ($kondisi) {
        $lulus++;
        echo "[PASS] $nama\n";
    } else {
        $gagal++;
        echo "[FAIL] $nama\n";
    }
}

echo "========================================\n";
echo " QUICKBREW - GEOFENCE API TEST\n";
echo "========================================\n\n";

$files = [
    'app/Controllers/Pelanggan/LokasiController.php',
    'app/Controllers/Admin/LokasiController.php',
    'public/api/pelanggan/lokasi.php',
    'public/api/admin/lokasi.php',
    'app/Controllers/Pelanggan/MenuController.php',
    'public/api/pelanggan/menu.php',
    'app/Controllers/Pelanggan/PemesananController.php',
];

echo "--- Pemeriksaan file API ---\n";

foreach ($files as $file) {
    cek(
        "File tersedia: $file",
        is_file($root . '/' . $file)
    );
}

echo "\n--- Pemeriksaan syntax PHP ---\n";

foreach ($files as $file) {
    $path = $root . '/' . $file;

    if (!is_file($path)) {
        continue;
    }

    $output = [];
    $exitCode = 0;

    exec(
        escapeshellarg(PHP_BINARY)
        . ' -l '
        . escapeshellarg($path)
        . ' 2>&1',
        $output,
        $exitCode
    );

    cek(
        "Syntax valid: $file",
        $exitCode === 0
    );

    if ($exitCode !== 0) {
        echo implode("\n", $output) . "\n";
    }
}

echo "\n--- Kesiapan dependensi backend ---\n";

$dependencies = [
    'app/Models/LokasiCafeModel.php',
    'app/Services/GeofenceService.php',
];

foreach ($dependencies as $file) {
    if (is_file($root . '/' . $file)) {
        cek("Dependensi tersedia: $file", true);
    } else {
        $tertunda++;
        echo "[PENDING] $file belum tersedia\n";
    }
}

echo "\n========================================\n";
echo " Lulus    : $lulus\n";
echo " Gagal    : $gagal\n";
echo " Tertunda : $tertunda\n";
echo "========================================\n";

echo "Pengujian HTTP dan PostGIS belum dijalankan.\n";

exit($gagal > 0 ? 1 : 0);