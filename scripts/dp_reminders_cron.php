<?php
/**
 * Ders Programı — 5. aşama: ders öncesi öğretmen bildirimi ve ileri tarihli yayının açılması (cron)
 *
 * Hosting panelinde (cPanel → Cron Jobs) HER DAKİKA çalıştırın; gerçek yol Ders Programı → Ayarlar ekranında yazar:
 *   Common Settings: Once Per Minute (* * * * *)  (zaman cPanel formunun Minute…Weekday kutularındadır)
 *   Command kutusuna YALNIZ: php /home/KULLANICI/public_html/scripts/dp_reminders_cron.php >/dev/null 2>&1
 *   (Command kutusuna yıldız yazılmaz; ekrandaki kurulum kutusu ikisini ayrı kopyalatır — core/CronLine.php)
 *
 * Her çalışmada «zamanlayıcı görüldü» damgası atılır, uygulama tarihi gelen yayın açılır ve yayındaki programa göre
 * dersi birkaç dakika sonra başlayacak öğretmenlere panel bildirimi (ve izin verdiyse anlık bildirim) yazılır.
 * Aynı ders için ikinci kez bildirim gitmez (dp_reminder_log). Şifre/anahtar gerekmez; scripts/ klasörü web'e kapalıdır
 * ve betik yalnız komut satırından çalışır. Çıktıda kişi adı yoktur.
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
require_once APP_ROOT . '/core/TermIsolation.php';
require_once APP_ROOT . '/core/WebPush.php';
require_once APP_ROOT . '/core/DersProgrami.php';
require_once APP_ROOT . '/core/DersProgramiYayin.php';
require_once APP_ROOT . '/core/AttendanceReminders.php';
SystemSettings::applyTimezone();

try {
    $db = Database::getInstance()->getConnection();
    try { $db->exec("SET time_zone = '" . date('P') . "'"); } catch (\Throwable $e) { /* saat dilimi ayarlanamadı; devam */ }
    $res = DersProgramiYayin::runReminders($db);
    // v75: alınmayan yoklama hatırlatmaları (hatası ders öncesi bildirimi etkilemez)
    try {
        $att = AttendanceReminders::run($db);
    } catch (\Throwable $e) {
        error_log('[attendance_reminders] ' . get_class($e) . ': ' . $e->getMessage());
        $att = ['state' => 'hata', 'sent' => 0];
    }
    WebPush::flush();
    echo date('Y-m-d H:i') . sprintf(' %s (bildirim %d, açılan yayın %d) yoklama: %s (bildirim %d)', $res['state'], (int) $res['sent'], (int) $res['activated'], $att['state'], (int) $att['sent']) . "\n";
    exit(0);
} catch (\Throwable $e) {
    error_log('[dp_reminders_cron] ' . get_class($e) . ': ' . $e->getMessage());
    echo date('Y-m-d H:i') . " hata: çalışma tamamlanamadı (ayrıntı hata günlüğünde).\n";
    exit(1);
}
