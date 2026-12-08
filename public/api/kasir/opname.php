<?php
require_once __DIR__ . '/../../../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/BahanBakuModel.php';
require_once APP_ROOT . '/app/Models/StokOpnameModel.php';
require_once APP_ROOT . '/app/Controllers/Kasir/StokOpnameController.php';

$controller = new StokOpnameController();
$controller->index();