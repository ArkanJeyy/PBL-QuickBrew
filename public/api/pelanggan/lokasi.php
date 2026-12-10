<?php

require_once __DIR__ . '/../../../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/LokasiCafeModel.php';
require_once APP_ROOT . '/app/Services/GeofenceService.php';
require_once APP_ROOT . '/app/Controllers/Pelanggan/LokasiController.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

kirim_header_keamanan();

$controller = new LokasiController();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $controller->index();
} elseif ($method === 'POST') {
    $controller->verifikasi();
} else {
    header('Allow: GET, POST');
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Method tidak diizinkan.',
        'data'    => null,
    ], JSON_UNESCAPED_UNICODE);
}