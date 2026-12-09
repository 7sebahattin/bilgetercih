<?php
/**
 * Panel Front Controller
 * ─────────────────────────────────────────────────────────────
 * Tüm /panel/... istekleri bu dosyaya yönlendirilir (.htaccess).
 * Görevleri:
 *  1. Güvenli session yapılandırması
 *  2. Core sınıfları yükle
 *  3. Route tanımlarını oku
 *  4. URL'yi parse et → Router::dispatch()
 */

declare(strict_types=1);

date_default_timezone_set('Europe/Istanbul');

// ── Temel sabitleri tanımla ─────────────────────────────────────
define('APP_ROOT',  dirname(__DIR__));
define('APP_DEBUG', false);

// Subdirectory desteği: script /bilgetercihcom/panel/index.php ise
// SCRIPT_NAME = /bilgetercihcom/panel/index.php → base = /bilgetercihcom
$_scriptDir = dirname(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
define('APP_BASE', rtrim($_scriptDir === '/' ? '' : $_scriptDir, '/'));

define('APP_URL',
    (isset($_SERVER['HTTPS']) ? 'https' : 'http')
    . '://'
    . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . APP_BASE
);

// ── Güvenli Session Yapılandırması ──────────────────────────────
// Tüm bu ayarlar session_start() ÖNCESINDE yapılmalı
ini_set('session.cookie_httponly',  '1');   // JS erişimi engelle
ini_set('session.use_only_cookies', '1');   // URL tabanlı session ID yok
ini_set('session.cookie_samesite',  'Lax'); // CSRF'e karşı ek koruma
ini_set('session.gc_maxlifetime',   '7200'); // 2 saat
ini_set('session.use_strict_mode',  '1');   // Bilinen olmayan session ID reddet

if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    ini_set('session.cookie_secure', '1');  // Sadece HTTPS
}

session_name('BT_PANEL');
session_start();

// ── Güvenlik Başlıkları ─────────────────────────────────────────
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; frame-ancestors 'self'");

// ── Core Sınıflar ───────────────────────────────────────────────
require_once APP_ROOT . '/config/version.php';
require_once APP_ROOT . '/core/helpers.php';
require_once APP_ROOT . '/config/database.php';
require_once APP_ROOT . '/core/CSRF.php';
require_once APP_ROOT . '/core/RateLimit.php';
require_once APP_ROOT . '/core/Auth.php';
require_once APP_ROOT . '/core/Router.php';
require_once APP_ROOT . '/core/PanelController.php';
require_once APP_ROOT . '/core/SmsService.php';

// ── Ortak Controller'lar (diğer controller'lar tarafından kullanılır) ──
require_once APP_ROOT . '/app/panel/controllers/TermController.php';

// ── Middleware ──────────────────────────────────────────────────
require_once APP_ROOT . '/middleware/GuestMiddleware.php';
require_once APP_ROOT . '/middleware/AuthMiddleware.php';
require_once APP_ROOT . '/middleware/RoleMiddleware.php';

// ── Route Tanımları ─────────────────────────────────────────────
require_once APP_ROOT . '/config/routes.php';

// ── URL Parse ───────────────────────────────────────────────────
// .htaccess: ^panel(/(.*))?$ → panel/index.php?url=$2
// Örnekler:
//   /panel          → url = ''
//   /panel/giris    → url = 'giris'
//   /panel/ogrenci/5 → url = 'ogrenci/5'

$rawUrl = trim($_GET['url'] ?? '', '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// POST override desteği (?_method=DELETE vs.)
if ($method === 'POST' && !empty($_POST['_method'])) {
    $override = strtoupper($_POST['_method']);
    if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
        $method = $override;
    }
}

// Router'a gönder — prefix olarak 'panel/' ekle
Router::dispatch('panel/' . $rawUrl, $method);
