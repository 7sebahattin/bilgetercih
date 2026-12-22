<?php
/**
 * Birebir / Etüt — Etüt Öncesi Hatırlatma & Yanıtsız Talep Süre Dolumu (Cron)
 *
 * Hosting panelinde (cPanel → Cron Jobs) HER DAKİKA çalıştırın:
 *   Common Settings: Once Per Minute (* * * * *)  (zaman cPanel formunun Minute…Weekday kutularındadır)
 *   Command kutusuna YALNIZ: php /home/KULLANICI/public_html/scripts/etut_reminders_cron.php >/dev/null 2>&1
 *   (Command kutusuna yıldız yazılmaz; ekrandaki kurulum kutusu ikisini ayrı kopyalatır — core/CronLine.php)
 *
 * Her çalışmada:
 *  1. etut_settings.cron_last_seen zaman damgası güncellenir.
 *  2. Saati gelip yanıtlanmamış «pending» talepler «expired» yapılır ve öğrenciye bildirim gider.
 *  3. Başlamasına N dakika (varsayılan 15 dk, Etüt Ayarları'ndan değişir) kalan «approved»
 *     etütler için hem öğretmene hem öğrenciye panel bildirimi + WebPush gönderilir.
 *
 * Yalnız komut satırından çalışır; çıktıda kişisel veri yer almaz.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && (!str_starts_with(PHP_SAPI, 'cgi') || isset($_SERVER['REQUEST_METHOD']))) {
    http_response_code(403);
    exit('CLI only');
}

date_default_timezone_set('Europe/Istanbul');
$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'bilgetercih.com';
$_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/panel/index.php';

define('APP_ROOT', dirname(__DIR__));
if (!defined('APP_BASE')) {
    define('APP_BASE', '');
}

require_once APP_ROOT . '/config/version.php';
require_once APP_ROOT . '/config/database.php';
require_once APP_ROOT . '/core/helpers.php';
require_once APP_ROOT . '/core/SchemaCache.php';
require_once APP_ROOT . '/core/SystemSettings.php';
require_once APP_ROOT . '/core/WebPush.php';
require_once APP_ROOT . '/core/EtutTalep.php';
SystemSettings::applyTimezone();

try {
    $db = Database::getInstance()->getConnection();
    try {
        $db->exec("SET time_zone = '" . date('P') . "'");
    } catch (\Throwable $e) {
    }
    $res = EtutTalep::runCron($db);
    WebPush::flush();
    echo date('Y-m-d H:i') . sprintf(' %s (suresi_dolan %d, hatirlatma %d)', $res['state'], (int) $res['expired'], (int) $res['reminded']) . "\n";
    exit(0);
} catch (\Throwable $e) {
    error_log('[etut_reminders_cron] ' . get_class($e) . ': ' . $e->getMessage());
    echo date('Y-m-d H:i') . " hata: çalışma tamamlanamadı (ayrıntı hata günlüğünde).\n";
    exit(1);
}
