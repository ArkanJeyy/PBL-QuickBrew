<?php

require_once __DIR__ . '/../../../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/KustomisasiModel.php';
require_once APP_ROOT . '/app/Controllers/Admin/KustomisasiController.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

kirim_header_keamanan();

if (!wajib_admin_api()) {
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? 'list';

$routes = [
    'list' => [
        'methods' => ['GET'],
        'handler' => 'index',
    ],
    'show' => [
        'methods' => ['GET'],
        'handler' => 'show',
    ],
    'csrf' => [
        'methods' => ['GET'],
        'handler' => 'csrf',
    ],
    'update' => [
        'methods' => ['PATCH'],
        'handler' => 'update',
    ],
];

if (!is_string($action) || !isset($routes[$action])) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Action tidak valid.',
        'data'    => null,
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$route = $routes[$action];

if (!in_array($method, $route['methods'], true)) {
    header('Allow: ' . implode(', ', $route['methods']));

    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Method tidak diizinkan.',
        'data'    => null,
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$controller = new AdminKustomisasiController();
$handler = $route['handler'];

$controller->$handler();