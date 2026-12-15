<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

kirim_header_keamanan();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method !== 'GET') {
    header('Allow: GET');
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Method tidak diizinkan.',
        'data' => null,
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

try {
    $result = db()->query('SELECT 1')->fetchColumn();

    if ((int) $result !== 1) {
        throw new RuntimeException(
            'Database healthcheck failed.'
        );
    }

    http_response_code(200);

    echo json_encode([
        'success' => true,
        'message' => 'Service tersedia.',
        'data' => [
            'status' => 'healthy',
            'database' => 'connected',
        ],
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log(
        '[QuickBrew Healthcheck] ' . $e->getMessage()
    );

    http_response_code(503);

    echo json_encode([
        'success' => false,
        'message' => 'Service tidak tersedia.',
        'data' => [
            'status' => 'unhealthy',
            'database' => 'unavailable',
        ],
    ], JSON_UNESCAPED_UNICODE);
}