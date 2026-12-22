<?php
/**
 * Finans v2 — 5d: SMS ödeme hatırlatmaları için zamanlanmış görev (cron)
 *
 * Hosting panelinde (cPanel → Cron Jobs) SAATTE BİR çalıştırın; gerçek yol Finans → Ayarlar → SMS Hatırlatma
 * ekranında yazar:
 *   Common Settings: Once Per Hour (0 * * * *)  (zaman cPanel formunun Minute…Weekday kutularındadır)
 *   Command kutusuna YALNIZ: php /home/KULLANICI/public_html/scripts/finance_reminders_cron.php >/dev/null 2>&1
 *   (Command kutusuna yıldız yazılmaz; ekrandaki kurulum kutusu ikisini ayrı kopyalatır — core/CronLine.php)
 *
 * Her çalışmada «cron görüldü» damgası atılır. Otomatik gönderim kapalıysa, gönderim saati gelmediyse ya da o gün
 * zaten gönderildiyse hiçbir şey yapmaz. Şifre/anahtar gerekmez; scripts/ klasörü web'e kapalıdır ve betik yalnız
 * komut satırından çalışır. Çıktıda telefon numarası ya da mesaj metni yoktur.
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
require_once APP_ROOT . '/core/SchemaCache.php';
require_once APP_ROOT . '/core/AuditService.php';
require_once APP_ROOT . '/core/Auth.php';
require_once APP_ROOT . '/core/SmsService.php';
require_once APP_ROOT . '/core/FinanceV2.php';
require_once APP_ROOT . '/core/FinanceReminders.php';
require_once APP_ROOT . '/core/SystemSettings.php';
SystemSettings::applyTimezone();

try {
    $db = Database::getInstance()->getConnection();
    try { $db->exec("SET time_zone = '" . date('P') . "'"); } catch (\Throwable $e) { /* saat dilimi ayarlanamadı; devam */ }
    if (!FinanceReminders::ready($db)) {
        echo date('Y-m-d H:i') . " Finans v2 kartı yeniden çalıştırılmalı; gönderim yapılmadı.\n";
        exit(0);
    }
    FinanceReminders::heartbeat($db);
    $res = FinanceReminders::runScheduled($db, 'cron');
    $r = $res['result'] ?? [];
    echo date('Y-m-d H:i') . ' ' . $res['state'] . ': ' . $res['message']
        . ($r ? sprintf(' (gönderildi %d, hata %d, atlandı %d, ertelendi %d)',
            (int) ($r['sent'] ?? 0), (int) ($r['failed'] ?? 0), (int) ($r['skipped'] ?? 0), (int) ($r['deferred'] ?? 0)) : '')
        . "\n";
    exit(0);
} catch (\Throwable $e) {
    error_log('[finance_reminders_cron] ' . get_class($e) . ': ' . $e->getMessage());
    echo date('Y-m-d H:i') . " hata: çalışma tamamlanamadı (ayrıntı hata günlüğünde).\n";
    exit(1);
}
