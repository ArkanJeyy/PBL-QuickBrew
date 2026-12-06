<?php
require_once __DIR__ . '/../../../config/config.php';
require_once APP_ROOT . '/app/Helpers/helpers.php';
require_once APP_ROOT . '/app/Models/BahanBakuModel.php';
require_once APP_ROOT . '/app/Models/ResepMenuModel.php';
require_once APP_ROOT . '/app/Controllers/Kasir/ResepMenuController.php';

$controller = new ResepMenuController();
$controller->index();