<?php
// Dosya: /index.php (Ana dizin)

date_default_timezone_set('Europe/Istanbul');
session_start();

// Subdirectory desteği: /bilgetercih.com veya / olabilir
$_scriptBase = dirname($_SERVER['SCRIPT_NAME'] ?? '');
define('BASE_URL', rtrim($_scriptBase === '/' ? '' : $_scriptBase, '/'));

require_once __DIR__ . '/core/Controller.php';
require_once __DIR__ . '/app/controllers/HomeController.php';

$url = isset($_GET['url']) ? rtrim($_GET['url'], '/') : 'anasayfa';

$controller = new HomeController();


if ($url == 'anasayfa' || $url == '') {
    $controller->index();
} elseif ($url == 'galeri') {
    $controller->gallery();
} elseif ($url == 'yks-hazirlik') {
    $controller->yks();
} elseif ($url == 'iletisim') {
    $controller->iletisim();
} elseif ($url == 'kvkk' || $url == 'gizlilik-politikasi') {
    $controller->kvkk();
} elseif ($url == 'bursluluk' || str_starts_with($url, 'bursluluk/')) {
    $controller->bursluluk();
} else {
    http_response_code(404);
    echo "Sayfa bulunamadı.";
}