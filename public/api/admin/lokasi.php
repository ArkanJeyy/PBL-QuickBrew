<?php

require_once __DIR__ . '/../../../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/LokasiCafeModel.php';
require_once APP_ROOT . '/app/Controllers/Admin/LokasiController.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

kirim_header_keamanan();

// Hanya admin yang dapat mengakses endpoint ini.
$admin = wajib_admin_api();

if (!$admin) {
    exit;
}

$controller = new AdminLokasiController();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $controller->index();
} elseif ($method === 'PUT') {
    $controller->update((int) $admin['id']);
} else {
    header('Allow: GET, PUT');
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Method tidak diizinkan.',
        'data'    => null,
    ], JSON_UNESCAPED_UNICODE);
}