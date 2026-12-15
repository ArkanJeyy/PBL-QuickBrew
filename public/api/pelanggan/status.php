<?php

require_once __DIR__ . '/../../../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/MenuModel.php';
require_once APP_ROOT . '/app/Models/MejaModel.php';
require_once APP_ROOT . '/app/Models/PemesananModel.php';
require_once APP_ROOT . '/app/Controllers/Pelanggan/StatusController.php';

header('Cache-Control: no-store');
kirim_header_keamanan();

$controller = new StatusController();
$controller->show();