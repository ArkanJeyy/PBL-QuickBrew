<?php

require_once __DIR__ . '/../../../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/LaporanModel.php';
require_once APP_ROOT . '/app/Controllers/Admin/LaporanController.php';

header('Cache-Control: no-store');
kirim_header_keamanan();

$controller = new AdminLaporanController();
$controller->index();
