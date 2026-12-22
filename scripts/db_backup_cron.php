<?php
/**
 * Otomatik veritabanı yedeği (v67) — cron
 *
 * Hosting panelinde (cPanel → Cron Jobs) SAATTE BİR çalıştırın; gerçek yol Süper Admin › Yedek ekranında yazar:
 *   Common Settings: Once Per Hour (0 * * * *)  (zaman cPanel formunun Minute…Weekday kutularındadır)
 *   Command kutusuna YALNIZ: php /home/KULLANICI/public_html/scripts/db_backup_cron.php >/dev/null 2>&1
 *   (Command kutusuna yıldız yazılmaz; ekrandaki kurulum kutusu ikisini ayrı kopyalatır — core/CronLine.php)
 *
 * Her gün (hafta sonu dahil) saat 17:00'dan sonraki ilk çalışmada ana veritabanı ve bursluluk veritabanının
 * yedeği storage/backups/ altına (web'e kapalı) alınır; ana yedek şifreli (AES-256) .zip'tir. Aynı gün ikinci kez
 * alınmaz; hata olursa 30 dakika arayla en çok 3 kez yeniden denenir ve Süper Admin + yöneticiye bildirim gider.
 * Son 15 günün yedekleri tutulur, eskiler silinir. Betik yalnız komut satırından çalışır; çıktıda şifre ya da kişi bilgisi yoktur.
 */

declare(strict_types=1);

// Yalnız komut satırı (web'den çağrılamaz)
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
require_once APP_ROOT . '/core/AuditService.php';
require_once APP_ROOT . '/core/SystemSettings.php';
require_once APP_ROOT . '/core/Roles.php';
require_once APP_ROOT . '/core/WebPush.php';
require_once APP_ROOT . '/core/Mailer.php';
require_once APP_ROOT . '/core/BurslulukDatabase.php';
require_once APP_ROOT . '/core/DbBackup.php';
require_once APP_ROOT . '/core/TrashBin.php';
SystemSettings::applyTimezone();

try {
    $db = Database::getInstance()->getConnection();
    try { $db->exec("SET time_zone = '" . date('P') . "'"); } catch (\Throwable $e) { /* saat dilimi ayarlanamadı; devam */ }
    // v84: 30 günü dolan çöp kutusu kayıtları kalıcı silinir (kart çalışmadıysa bir şey yapmaz).
    try {
        $purged = TrashBin::purgeExpired($db);
        if (($purged['items'] ?? 0) + ($purged['legacy'] ?? 0) > 0) {
            echo date('Y-m-d H:i') . ' çöp kutusu: ' . (int) $purged['items'] . ' + ' . (int) $purged['legacy'] . " eski kayıt kalıcı silindi\n";
        }
    } catch (\Throwable $e) {
        error_log('[db_backup_cron] çöp kutusu: ' . get_class($e) . ': ' . $e->getMessage());
    }
    if (!DbBackup::ready($db)) {
        echo date('Y-m-d H:i') . " kurulum yok: Süper Admin › Migrasyon › Otomatik Veritabanı Yedeği kartını çalıştırın.\n";
        exit(0);
    }
    $res = DbBackup::runAuto($db, 'cron');
    WebPush::flush();
    $parts = [];
    foreach ($res as $t => $state) {
        $parts[] = $t . ': ' . (str_starts_with((string) $state, 'hata') ? 'hata' : $state);
    }
    echo date('Y-m-d H:i') . ' ' . implode(', ', $parts) . "\n";
    exit(in_array(true, array_map(fn($s) => str_starts_with((string) $s, 'hata'), $res), true) ? 1 : 0);
} catch (\Throwable $e) {
    error_log('[db_backup_cron] ' . get_class($e) . ': ' . $e->getMessage());
    echo date('Y-m-d H:i') . " hata: çalışma tamamlanamadı (ayrıntı hata günlüğünde).\n";
    exit(1);
}
