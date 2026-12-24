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

// ── Üretim Hata Yakalayıcı (ham stack trace ekrana basılmaz) ────
if (PHP_SAPI !== 'cli' && !APP_DEBUG) {
    @ini_set('display_errors', '0');
    @ini_set('log_errors', '1');
    $errLogDir = APP_ROOT . '/storage';
    if (is_dir($errLogDir) || @mkdir($errLogDir, 0755, true)) {
        @ini_set('error_log', $errLogDir . '/error.log');
    }
    set_exception_handler(static function (Throwable $e): void {
        $entry = json_encode([
            'ts'   => date('c'),
            'type' => get_class($e),
            'msg'  => $e->getMessage(),
            'file' => str_replace(APP_ROOT, '', $e->getFile()),
            'line' => $e->getLine(),
            // Ön kayıt linkinin gizli jetonu günlüğe düşmesin
            'uri'  => (string) preg_replace('#(/on-kayit(?:-formu)?/)[A-Za-z0-9_-]{20,}#', '$1***', (string) ($_SERVER['REQUEST_URI'] ?? '')),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        error_log('[uncaught] ' . ($entry ?: $e->getMessage()));

        if (!headers_sent()) {
            http_response_code(500);
            $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
                || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'Sunucu hatası oluştu.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sunucu Hatası — Bilge Tercih</title></head>'
           . '<body style="font-family:system-ui,sans-serif;padding:2rem;max-width:520px;margin:3rem auto;color:#0f172a;background:#f8fafc">'
           . '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:1.5rem">'
           . '<h2 style="margin:0 0 .5rem;color:#dc2626">Beklenmeyen bir hata oluştu</h2>'
           . '<p style="color:#475569;margin:0 0 1rem">İşlem tamamlanamadı ve hata teknik günlüğe kaydedildi. Lütfen geri dönüp tekrar deneyin.</p>'
           . '<a href="javascript:history.back()" style="display:inline-block;padding:.5rem 1rem;background:#2563eb;color:#fff;text-decoration:none;border-radius:8px;font-weight:600">Geri Dön</a>'
           . '</div></body></html>';
    });
}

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
header('X-Robots-Tag: noindex, nofollow');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
// v64: object-src/base-uri/form-action eklendi (enjekte edilen <base>, <object> ve dış adrese form gönderimi kapalı).
// script-src 'unsafe-inline' görünümlerdeki satır içi betikler taşınana kadar kalır; asıl koruma çıktıda kaçış (h()/htmlspecialchars).
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");

// ── Core Sınıflar ───────────────────────────────────────────────
require_once APP_ROOT . '/config/version.php';
require_once APP_ROOT . '/core/helpers.php';
require_once APP_ROOT . '/config/database.php';
// v34: Sistem Ayarları › Genel › Saat Dilimi (okunamazsa üstteki Europe/Istanbul kalır);
// aşağıdaki MySQL eşitlemesi bu dilimin farkını kullanır.
require_once APP_ROOT . '/core/SystemSettings.php';
SystemSettings::applyTimezone();
// v33: MySQL oturum saatini PHP saat dilimine eşitle; NOW() ile yazılan işlem saatleri
// (created_at, closed_at…) ekranda gösterilen «12.12.2026 17:28» ile aynı dilimde olur.
try {
    Database::getInstance()->getConnection()->exec("SET time_zone = '" . date('P') . "'");
} catch (\Throwable $e) {
    error_log('[bilgetercih] MySQL time_zone ayarlanamadı: ' . $e->getMessage());
}
require_once APP_ROOT . '/core/CSRF.php';
require_once APP_ROOT . '/core/SchemaCache.php';
require_once APP_ROOT . '/core/Roles.php';
require_once APP_ROOT . '/core/RateLimit.php';
require_once APP_ROOT . '/core/LoginGuard.php';
require_once APP_ROOT . '/core/Portal.php';
require_once APP_ROOT . '/core/AuditService.php';
require_once APP_ROOT . '/core/AccountPassword.php';
require_once APP_ROOT . '/core/Auth.php';
require_once APP_ROOT . '/core/PermissionCatalog.php';
require_once APP_ROOT . '/core/PinLock.php';
require_once APP_ROOT . '/core/MobileAccess.php';
require_once APP_ROOT . '/core/Router.php';
require_once APP_ROOT . '/core/PanelController.php';
require_once APP_ROOT . '/core/SmsService.php';
require_once APP_ROOT . '/core/TermIsolation.php';
require_once APP_ROOT . '/core/BurslulukTerm.php';
require_once APP_ROOT . '/core/BurslulukInternal.php';
require_once APP_ROOT . '/core/BurslulukCheckin.php';
require_once APP_ROOT . '/core/TermRollover.php';
require_once APP_ROOT . '/core/TeacherAccounts.php';
require_once APP_ROOT . '/core/PerfIndexes.php';
require_once APP_ROOT . '/core/FinanceV2.php';
require_once APP_ROOT . '/core/ReceiptService.php';
require_once APP_ROOT . '/core/FinancePayments.php';
require_once APP_ROOT . '/core/FinanceCash.php';
require_once APP_ROOT . '/core/FinanceCashReport.php';
require_once APP_ROOT . '/core/CashLedger.php';
require_once APP_ROOT . '/core/TrashBin.php';
require_once APP_ROOT . '/core/AnnouncementTargets.php';
require_once APP_ROOT . '/core/SmsTemplates.php';
require_once APP_ROOT . '/core/OnburoSetup.php';
require_once APP_ROOT . '/core/SmsBatches.php';
require_once APP_ROOT . '/core/SmsAudience.php';
require_once APP_ROOT . '/core/FinanceReminders.php';
require_once APP_ROOT . '/core/TrUpper.php';
require_once APP_ROOT . '/core/Phone.php';
require_once APP_ROOT . '/core/Mailer.php';
require_once APP_ROOT . '/core/WebPush.php';
require_once APP_ROOT . '/core/StudentHistory.php';
require_once APP_ROOT . '/core/StudentNotes.php';
require_once APP_ROOT . '/core/StudentContract.php';
require_once APP_ROOT . '/core/IlIlce.php';
require_once APP_ROOT . '/core/StudentExcel.php';
require_once APP_ROOT . '/core/ClassGrade.php';
require_once APP_ROOT . '/core/SchoolList.php';
require_once APP_ROOT . '/core/StudentDefinitions.php';
require_once APP_ROOT . '/core/GradeFees.php';
// v116: Okul Sınıfı listesi Öğrenci Tanımları'ndan okunur (yalnız gerektiğinde sorgulanır)
StudentExcel::useGradeLoader(static fn(): ?array => GradeFees::lists(Database::getInstance()->getConnection()));
require_once APP_ROOT . '/core/OnKayit.php';
require_once APP_ROOT . '/core/DersProgrami.php';
require_once APP_ROOT . '/core/DersProgramiYayin.php';
require_once APP_ROOT . '/core/CronLine.php';
require_once APP_ROOT . '/core/SecurityV65.php';
require_once APP_ROOT . '/core/TeacherScope.php';
require_once APP_ROOT . '/core/SubstituteAttendance.php';
require_once APP_ROOT . '/core/ScheduleGrid.php';
require_once APP_ROOT . '/core/AttendanceReminders.php';
require_once APP_ROOT . '/core/FrontDesk.php';
require_once APP_ROOT . '/core/AttendanceNotify.php';
require_once APP_ROOT . '/core/SubmitGuard.php';
require_once APP_ROOT . '/core/DbBackup.php';
require_once APP_ROOT . '/core/UserPurge.php';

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

// ── Bakım Modu Kontrolü ─────────────────────────────────────────
$maintenanceFile = APP_ROOT . '/storage/maintenance.flag';
if (is_file($maintenanceFile)) {
    $flagRaw      = @file_get_contents($maintenanceFile);
    $flagData     = is_string($flagRaw) ? json_decode($flagRaw, true) : null;
    $maintEnabled = is_array($flagData) ? !empty($flagData['enabled']) : true;

    if ($maintEnabled) {
        $maintPath   = '/panel' . ($rawUrl !== '' ? '/' . $rawUrl : '');
        $bypassPaths = ['/panel/giris', '/panel/cikis', '/panel/impersonate/cikis'];
        $isMaintAdmin = (Auth::role() === 'admin')
            || (Auth::isImpersonating() && (Auth::impersonator()['role_name'] ?? '') === 'admin');

        if (!in_array($maintPath, $bypassPaths, true) && !$isMaintAdmin) {
            $maintMsg = (is_array($flagData) && !empty($flagData['message']))
                ? (string) $flagData['message']
                : 'Sistem şu anda planlı bakım çalışması nedeniyle geçici olarak hizmet dışıdır. Lütfen kısa süre sonra tekrar deneyiniz.';

            if (!headers_sent()) {
                http_response_code(503);
                header('Retry-After: 300');
            }

            $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
                || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

            if ($isAjax) {
                if (!headers_sent()) {
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode([
                    'success'     => false,
                    'error'       => $maintMsg,
                    'maintenance' => true,
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!headers_sent()) {
                header('Content-Type: text/html; charset=utf-8');
            }
            $baseHref = htmlspecialchars((defined('APP_BASE') ? APP_BASE : ''), ENT_QUOTES, 'UTF-8');
            $safeMsg  = nl2br(htmlspecialchars($maintMsg, ENT_QUOTES, 'UTF-8'));
            echo '<!doctype html><html lang="tr"><head><meta charset="utf-8">'
               . '<meta name="viewport" content="width=device-width,initial-scale=1">'
               . '<title>Bakım Çalışması — Bilge Tercih</title>'
               . '<style>body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f1f5f9;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:1.5rem}'
               . '.card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:2rem;max-width:480px;width:100%;box-shadow:0 10px 30px rgba(15,23,42,.08);text-align:center}'
               . '.badge{display:inline-block;padding:.25rem .75rem;border-radius:999px;background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;font-size:.75rem;font-weight:700;margin-bottom:1rem}'
               . 'h1{margin:0 0 .75rem;font-size:1.375rem;color:#0f172a}p{margin:0 0 1.5rem;color:#475569;line-height:1.6;font-size:.9375rem}'
               . '.actions{display:flex;gap:.75rem;justify-content:center;flex-wrap:wrap}'
               . '.btn{display:inline-block;padding:.55rem 1.1rem;border-radius:8px;font-size:.875rem;font-weight:600;text-decoration:none;border:1px solid #cbd5e1;color:#334155;background:#f8fafc}'
               . '.btn-primary{background:#2563eb;border-color:#2563eb;color:#fff}</style></head>'
               . '<body><div class="card">'
               . '<div class="badge">503 &bull; Bakım Modu</div>'
               . '<h1>Sistem Bakımda</h1>'
               . '<p>' . $safeMsg . '</p>'
               . '<div class="actions">'
               . '<a href="javascript:location.reload()" class="btn">Tekrar Dene</a>'
               . '<a href="' . $baseHref . '/panel/giris" class="btn btn-primary">Yönetici Girişi</a>'
               . '</div></div></body></html>';
            exit;
        }
    }
}

// POST override desteği (?_method=DELETE vs.)
if ($method === 'POST' && !empty($_POST['_method'])) {
    $override = strtoupper($_POST['_method']);
    if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
        $method = $override;
    }
}

// Türkçe BÜYÜK HARF kuralı: serbest metin alanları kaydedilmeden önce büyütülür (core/TrUpper.php)
TrUpper::normalizeRequest('/panel/' . $rawUrl, $method);

// Telefon kuralı: cep numaraları 0 olmadan 10 rakam saklanır (core/Phone.php); geçersiz tekil telefon kaydedilmez
$phoneError = Phone::normalizeRequest('/panel/' . $rawUrl, $method);
if ($phoneError !== null) {
    Phone::rejectRequest($phoneError);
}

// Router'a gönder — prefix olarak 'panel/' ekle
Router::dispatch('panel/' . $rawUrl, $method);
