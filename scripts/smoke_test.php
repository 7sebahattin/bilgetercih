<?php
/**
 * Temel Modül ve Rota Duman Testi (DB bağlantısı gerektirmez)
 * Kullanım: php scripts/smoke_test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['SCRIPT_NAME'] = '/panel/index.php';

define('APP_ROOT', dirname(__DIR__));
define('APP_BASE', '');
define('APP_DEBUG', true);

require_once APP_ROOT . '/config/version.php';
require_once APP_ROOT . '/config/database.php';
require_once APP_ROOT . '/core/BurslulukDatabase.php';
require_once APP_ROOT . '/core/Auth.php';
require_once APP_ROOT . '/core/Router.php';
require_once APP_ROOT . '/core/PanelController.php';
require_once APP_ROOT . '/config/routes.php';
require_once APP_ROOT . '/config/navigation.php';
require_once APP_ROOT . '/app/panel/controllers/BurslulukController.php';

$errors = [];

// 1. Repoda DB şifresi boş olmalı
if (DB_PASS !== '') {
    $errors[] = 'config/database.php içinde DB_PASS boş değil!';
}

// 2. Sürüm & SW cache senkronu
$swContent = (string) file_get_contents(APP_ROOT . '/sw.js');
$expectedCache = "bilgetercih-" . APP_VERSION;
if (!str_contains($swContent, $expectedCache)) {
    $errors[] = "sw.js CACHE_NAME ({$expectedCache}) ile APP_VERSION (" . APP_VERSION . ") uyuşmuyor!";
}

// 3. BurslulukController tüm metodları mevcut olmalı
$requiredMethods = [
    'index', 'search', 'show', 'handleAction', 'reports',
    'students', 'bulkUpdatePrices', 'edit', 'update',
    'importForm', 'importUpload', 'downloadTemplate',
    'classesForm', 'renameClass',
];
foreach ($requiredMethods as $m) {
    if (!method_exists(BurslulukController::class, $m)) {
        $errors[] = "BurslulukController::{$m}() eksik!";
    }
}

// 4. Navigasyon ikon ve menü kontrolü
if (!str_contains(nav_icon('bursluluk'), '<svg')) {
    $errors[] = 'nav_icon("bursluluk") eksik!';
}
$adminNav = get_navigation('admin');
$foundAdminBurs = false;
foreach ($adminNav as $sec) {
    if (($sec['section'] ?? '') === 'Bursluluk') {
        $foundAdminBurs = true;
        break;
    }
}
if (!$foundAdminBurs) {
    $errors[] = "'admin' rolünde Bursluluk menüsü eksik!";
}
$navFileSrc = (string) file_get_contents(APP_ROOT . '/config/navigation.php');
foreach (['yonetici', 'rehberlik', 'ogretmen', 'kurucu'] as $r) {
    // Oturum/yetki yokken Bursluluk menüsü gizlenmeli (v59 RBAC)
    foreach (get_navigation($r) as $sec) {
        if (($sec['section'] ?? '') === 'Bursluluk') {
            $errors[] = "'{$r}' rolünde bursluluk_read yetkisi yokken Bursluluk menüsü görünmemeli!";
        }
    }
    if (!preg_match("/'{$r}'\s*=>.*?'section'\s*=>\s*'Bursluluk'.*?'perm'\s*=>\s*'bursluluk_read'/s", $navFileSrc)) {
        $errors[] = "'{$r}' rolünde Bursluluk menüsü veya bursluluk_read yetki tanımı eksik!";
    }
}

// 5. Tüm Bursluluk view dosyaları ve varlıkları mevcut olmalı
$views = ['_subnav', 'db_error', 'index', 'search', 'student_view', 'reports', 'students', 'student_edit', 'import', 'classes'];
foreach ($views as $v) {
    if (!file_exists(APP_ROOT . "/app/panel/views/bursluluk/{$v}.php")) {
        $errors[] = "View eksik: bursluluk/{$v}.php";
    }
}
if (!file_exists(APP_ROOT . '/assets/bursluluk/bilge.png')) {
    $errors[] = 'assets/bursluluk/bilge.png eksik!';
}
if (!file_exists(APP_ROOT . '/assets/panel/css/bursluluk.css')) {
    $errors[] = 'assets/panel/css/bursluluk.css eksik!';
}

// 6. Deploy webhook şablonunda secret boş ve config/database.php korumalı olmalı
$webhookSrc = (string) file_get_contents(APP_ROOT . '/scripts/deploy_webhook.php');
if (!str_contains($webhookSrc, "const DEPLOY_SECRET = '';")) {
    $errors[] = 'scripts/deploy_webhook.php içinde DEPLOY_SECRET boş bırakılmalı!';
}
if (!str_contains($webhookSrc, "'config/database.php'")) {
    $errors[] = 'scripts/deploy_webhook.php koruma listesinde config/database.php eksik!';
}

// 7. Faz 0 regresyon korumaları
require_once APP_ROOT . '/core/FinanceHelper.php';
if (FinanceHelper::paymentMethodLabel('nakit') !== 'Nakit' || FinanceHelper::paymentMethodLabel('credit_card') !== 'Kredi Kartı') {
    $errors[] = 'FinanceHelper::paymentMethodLabel() beklenen sonucu vermedi!';
}
$profileSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/ProfileController.php');
if (str_contains($profileSrc, 'SELECT password FROM') || str_contains($profileSrc, 'SET password =')) {
    $errors[] = 'ProfileController.php eski password kolonuna dönmüş (password_hash olmalı)!';
}
$authSrc = (string) file_get_contents(APP_ROOT . '/core/Auth.php');
if (!str_contains($authSrc, 'expires_at IS NULL OR up.expires_at > NOW()')) {
    $errors[] = 'core/Auth.php expires_at kontrolü eksik!';
}
$printSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/PrintController.php');
if (str_contains($printSrc, 'i.is_partial')) {
    $errors[] = 'PrintController.php içinde hatalı i.is_partial kalmış (p.is_partial olmalı)!';
}
if (file_exists(APP_ROOT . '/app/panel/views/admin/branches.php')) {
    $errors[] = 'Yetim admin/branches.php dosyası geri gelmiş!';
}

// 8. Faz 1 doğrulamaları (4+1 Portal, AuditService, Impersonate, Süper Admin Kontrol Kulesi)
require_once APP_ROOT . '/core/Portal.php';
require_once APP_ROOT . '/core/AuditService.php';
require_once APP_ROOT . '/app/panel/controllers/SuperAdminController.php';
require_once APP_ROOT . '/app/panel/controllers/AdminController.php';

if (Portal::forRole('admin') !== 'super_admin' || Portal::forRole('kurucu') !== 'idareci' || Portal::forRole('ogretmen') !== 'ogretmen') {
    $errors[] = 'Portal::forRole() eşlemesi hatalı!';
}
$masked = AuditService::maskSensitive(['user' => 'test', 'password_hash' => 'secret123', 'nested' => ['_csrf_token' => 'abc']]);
if (($masked['password_hash'] ?? '') !== '[MASKED]' || ($masked['nested']['_csrf_token'] ?? '') !== '[MASKED]') {
    $errors[] = 'AuditService::maskSensitive() hassas alanları maskelemedi!';
}
foreach (['isImpersonating', 'impersonator', 'startImpersonation', 'stopImpersonation', 'portal'] as $am) {
    if (!method_exists(Auth::class, $am)) {
        $errors[] = "Auth::{$am}() eksik!";
    }
}
foreach (['index', 'health', 'clearOpcache', 'clearErrorLog', 'toggleMaintenance', 'migrations', 'appliedMigrations', 'runMigration', 'backups', 'downloadBackup', 'trash', 'restoreTrash', 'purgeTrash', 'sessions', 'revokeSession', 'revokeAllSessions', 'startImpersonate', 'stopImpersonate'] as $sm) {
    if (!method_exists(SuperAdminController::class, $sm)) {
        $errors[] = "SuperAdminController::{$sm}() eksik!";
    }
}
if (!method_exists(AdminController::class, 'createRole')) {
    $errors[] = 'AdminController::createRole() eksik!';
}
foreach (['_nav', 'index', 'health', 'migrations', 'migrations_applied', 'backups', 'trash', 'sessions'] as $sv) {
    if (!file_exists(APP_ROOT . "/app/panel/views/super_admin/{$sv}.php")) {
        $errors[] = "View eksik: super_admin/{$sv}.php";
    }
}

// 9. Faz 2 mobil-öncelikli CSS/JS doğrulamaları
$cssSrc = (string) file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');
foreach (['.btn-xs', '.toast-success', '.alert-error', '.stats-grid-4', '.bt-responsive-table', '.sch-day-tabs'] as $cls) {
    if (!str_contains($cssSrc, $cls)) {
        $errors[] = "panel.css içinde {$cls} sınıfı eksik!";
    }
}
if (preg_match('/^\s*safe-area-inset-bottom\s*:/m', $cssSrc)) {
    $errors[] = 'panel.css içinde geçersiz safe-area-inset-bottom CSS özelliği kalmış!';
}
$jsSrc = (string) file_get_contents(APP_ROOT . '/assets/panel/js/panel.js');
if (!str_contains($jsSrc, 'window.btModal')) {
    $errors[] = 'panel.js içinde window.btModal standardı eksik!';
}

// 10. Faz 3 Öğrenci & Veli ekranları doğrulamaları
require_once APP_ROOT . '/app/panel/controllers/OgrenciController.php';
require_once APP_ROOT . '/app/panel/controllers/VeliController.php';
foreach (['attendance', 'myClass', 'guidance'] as $om) {
    if (!method_exists(OgrenciController::class, $om)) {
        $errors[] = "OgrenciController::{$om}() eksik!";
    }
}
foreach (['schedule', 'attendance', 'guidance'] as $vm) {
    if (!method_exists(VeliController::class, $vm)) {
        $errors[] = "VeliController::{$vm}() eksik!";
    }
}
$faz3Views = [
    'ogrenci/attendance', 'ogrenci/my_class', 'ogrenci/guidance',
    'veli/_child_switcher', 'veli/schedule', 'veli/attendance', 'veli/guidance',
];
foreach ($faz3Views as $fv) {
    if (!file_exists(APP_ROOT . "/app/panel/views/{$fv}.php")) {
        $errors[] = "View eksik: {$fv}.php";
    }
}

// 11. Faz 4 + Chrome İndirilebilir PWA doğrulamaları
$manifest = json_decode((string) file_get_contents(APP_ROOT . '/manifest.json'), true);
if (!is_array($manifest) || ($manifest['display'] ?? '') !== 'standalone' || count($manifest['icons'] ?? []) < 4) {
    $errors[] = 'manifest.json Chrome PWA kriterlerini karşılamıyor!';
}
foreach (['icon-192.png', 'icon-512.png', 'icon-maskable-192.png', 'icon-maskable-512.png', 'apple-touch-icon-180.png'] as $ico) {
    if (!file_exists(APP_ROOT . "/assets/icons/{$ico}")) {
        $errors[] = "PWA ikonu eksik: assets/icons/{$ico}";
    }
}
foreach (['offline.html', 'assets/panel/js/pwa-install.js', 'app/panel/views/bursluluk/convert_form.php'] as $reqFile) {
    if (!file_exists(APP_ROOT . "/{$reqFile}")) {
        $errors[] = "Faz 4 dosyası eksik: {$reqFile}";
    }
}
require_once APP_ROOT . '/app/panel/controllers/AttendanceController.php';
require_once APP_ROOT . '/app/panel/controllers/AssignmentController.php';
require_once APP_ROOT . '/app/panel/controllers/ClassController.php';
require_once APP_ROOT . '/app/panel/controllers/ContractController.php';
require_once APP_ROOT . '/app/panel/controllers/ExpenseController.php';
require_once APP_ROOT . '/app/panel/controllers/SalaryController.php';
if (!method_exists(AttendanceController::class, 'notifyParent')) $errors[] = 'AttendanceController::notifyParent() eksik!';
if (!method_exists(AssignmentController::class, 'gradeSubmission')) $errors[] = 'AssignmentController::gradeSubmission() eksik!';
if (!method_exists(BurslulukController::class, 'convertSubmit')) $errors[] = 'BurslulukController::convertSubmit() eksik!';
if (!method_exists(ClassController::class, 'destroy')) $errors[] = 'ClassController::destroy() eksik!';
if (!method_exists(ContractController::class, 'updateInstallment')) $errors[] = 'ContractController::updateInstallment() eksik!';
if (!method_exists(ExpenseController::class, 'destroy')) $errors[] = 'ExpenseController::destroy() eksik!';
if (!method_exists(SalaryController::class, 'markPaid')) $errors[] = 'SalaryController::markPaid() eksik!';

if (!empty($errors)) {
    foreach ($errors as $err) {
        fwrite(STDERR, "FAIL: {$err}\n");
    }
    exit(1);
}

echo "OK: Tüm modül, rota, navigasyon, sürüm (" . APP_VERSION . ") ve güvenlik duman testleri geçti.\n";
