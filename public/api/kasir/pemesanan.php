<?php
require_once __DIR__ . '/../../../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/MenuModel.php'; 
require_once APP_ROOT . '/app/Models/PemesananModel.php';
require_once APP_ROOT . '/app/Controllers/Kasir/KasirPemesananController.php';

header('Cache-Control: no-store');
kirim_header_keamanan();

$controller = new KasirPemesananController();

$action = $_GET['action'] ?? null;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Routing
if ($method === 'GET' && $action === null) {
    $controller->index();
} elseif ($method === 'GET' && $action === 'list') {
    $controller->list();
} elseif ($method === 'GET' && $action === 'show') {
    $controller->show();
} elseif (in_array($method, ['PUT', 'PATCH'], true) && $action === 'update') {
    $controller->updateStatus();
} else {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Method tidak diizinkan.',
        'data'    => null,
    ], JSON_UNESCAPED_UNICODE);
}
?>