<?php
require_once __DIR__ . '/../../../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Helpers/MenuImageHelper.php';
require_once APP_ROOT . '/app/Models/MenuModel.php';
require_once APP_ROOT . '/app/Controllers/Admin/MenuController.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

kirim_header_keamanan();

if (!wajib_admin_api()) {
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? null;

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
    'store' => [
        'methods' => ['POST'],
        'handler' => 'store',
    ],
    'upload' => [
        'methods' => ['POST'],
        'handler' => 'upload',
    ],
    'update' => [
        'methods' => ['PUT', 'PATCH'],
        'handler' => 'update',
    ],
    'delete' => [
        'methods' => ['DELETE'],
        'handler' => 'destroy',
    ],
];

if ($action === null) {
    $action = $method === 'POST' ? 'store' : 'list';
}

if (!is_string($action) || !isset($routes[$action])) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Action tidak valid.',
        'data' => null,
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
        'data' => null,
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$controller = new AdminMenuController();
$handler = $route['handler'];

$controller->$handler();
