<?php
/**
 * Kapsamlı Otomatik Test Paketi (Canlı DB kimlik bilgisi gerektirmez)
 *
 * Kullanım: php scripts/test_all.php
 *
 * 8 modüler denetim bölümü:
 *   1. Router ↔ Controller Parite Testi
 *   2. Güvenlik & CSRF Denetimi
 *   3. 4+1 Portal & AuditService Birim Testleri
 *   4. Finans & Kısmi Ödeme Birim Testleri
 *   5. Navigasyon & 4+1 Ekran Görünüm Testleri
 *   6. Chrome PWA & Mobil UX Denetimi
 *   7. JS Sözdizimi Kontrolü (Node varsa)
 *   8. Dönem (Sezon) Mantığı Testleri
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
require_once APP_ROOT . '/core/Portal.php';
require_once APP_ROOT . '/core/AuditService.php';
require_once APP_ROOT . '/core/FinanceHelper.php';
require_once APP_ROOT . '/core/Auth.php';
require_once APP_ROOT . '/core/Router.php';
require_once APP_ROOT . '/core/PanelController.php';
require_once APP_ROOT . '/config/routes.php';
require_once APP_ROOT . '/config/navigation.php';

/**
 * Canlı DB bağlantısı olmadan FinanceHelper::syncOverdueInstallments() testi için Mock PDO.
 */
final class MockOverduePDO extends \PDO
{
    /** @var string[] */
    public array $executedSql = [];
    public int $execCount = 0;

    public function __construct()
    {
        // Bilinçli olarak parent::__construct() çağrılmaz (DB bağlantısı açılmaz).
    }

    public function exec(string $statement): int|false
    {
        $this->execCount++;
        $this->executedSql[] = $statement;

        // İlk sorguda days_overdue kolonu yokmuş gibi hata fırlatarak fallback yolunu test et
        if (str_contains($statement, 'days_overdue')) {
            throw new \PDOException("SQLSTATE[42S22]: Column not found: 1054 Unknown column 'days_overdue' in 'field list'");
        }

        return 1;
    }
}

/**
 * Router üzerinde kayıtlı tüm rotaları Reflection ile okur.
 *
 * @return array<string, array<int, array{path:string, handler:string, middleware:array}>>
 */
function getRegisteredRoutes(): array
{
    $rc   = new ReflectionClass(Router::class);
    $prop = $rc->getProperty('routes');
    $prop->setAccessible(true);
    $val  = $prop->getValue();
    return is_array($val) ? $val : [];
}

$sections = [];
$passed   = 0;
$failed   = 0;

/**
 * Bir test bölümünü çalıştırır, çıktısını yazdırır ve sayaçları günceller.
 *
 * @param callable(): array{errors: string[], note?: string} $fn
 */
$runSection = function (int $num, string $title, callable $fn) use (&$passed, &$failed): void {
    try {
        $result = $fn();
        $errors = $result['errors'] ?? [];
        $note   = $result['note'] ?? '';
    } catch (\Throwable $e) {
        $errors = ['Beklenmeyen istisna: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'];
        $note   = '';
    }

    if (empty($errors)) {
        $passed++;
        $suffix = $note !== '' ? " — {$note}" : '';
        echo "[PASS] {$num}. {$title}{$suffix}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$num}. {$title} (" . count($errors) . " hata)\n");
        foreach ($errors as $err) {
            fwrite(STDERR, "       - {$err}\n");
        }
    }
};

// =========================================================================
// 1. Router ↔ Controller Parite Testi
// =========================================================================
$runSection(1, 'Router ↔ Controller Parite Testi', function (): array {
    $errors  = [];
    $routes  = getRegisteredRoutes();
    $methods = ['GET', 'POST', 'PUT', 'DELETE'];
    $counts  = [];
    $total   = 0;

    foreach ($methods as $httpMethod) {
        $list = $routes[$httpMethod] ?? [];
        $counts[$httpMethod] = count($list);

        foreach ($list as $route) {
            $total++;
            $path    = (string) ($route['path'] ?? '');
            $handler = (string) ($route['handler'] ?? '');

            if (!str_contains($handler, '@')) {
                $errors[] = "{$httpMethod} {$path}: Geçersiz handler formatı '{$handler}'";
                continue;
            }

            [$class, $method] = explode('@', $handler, 2);
            if ($class === '' || $method === '') {
                $errors[] = "{$httpMethod} {$path}: Boş sınıf veya metod '{$handler}'";
                continue;
            }

            $file = APP_ROOT . '/app/panel/controllers/' . $class . '.php';
            if (!is_file($file)) {
                $errors[] = "{$httpMethod} {$path}: Controller dosyası bulunamadı ({$class}.php)";
                continue;
            }

            require_once $file;

            if (!class_exists($class)) {
                $errors[] = "{$httpMethod} {$path}: Sınıf tanımlı değil ({$class})";
                continue;
            }

            if (!method_exists($class, $method)) {
                $errors[] = "{$httpMethod} {$path}: Metod bulunamadı ({$class}::{$method}())";
                continue;
            }

            $rm = new ReflectionMethod($class, $method);
            if (!$rm->isPublic()) {
                $errors[] = "{$httpMethod} {$path}: Metod public değil ({$class}::{$method}())";
            }
        }
    }

    if ($total === 0) {
        $errors[] = 'Router üzerinde hiç kayıtlı rota bulunamadı!';
    }

    $summary = sprintf(
        '%d rota doğrulandı (GET:%d, POST:%d, PUT:%d, DELETE:%d)',
        $total,
        $counts['GET'],
        $counts['POST'],
        $counts['PUT'],
        $counts['DELETE']
    );

    return ['errors' => $errors, 'note' => $summary];
});

// =========================================================================
// 2. Güvenlik & CSRF Denetimi
// =========================================================================
$runSection(2, 'Güvenlik & CSRF Denetimi', function (): array {
    $errors = [];

    // 2.1 DB_PASS repoda boş olmalı
    if (!defined('DB_PASS') || DB_PASS !== '') {
        $errors[] = 'config/database.php içinde DB_PASS boş değil!';
    }

    // 2.2 Deploy betikleri korumaları
    $webhookFile = APP_ROOT . '/scripts/deploy_webhook.php';
    $deployFile  = APP_ROOT . '/scripts/deploy.php';

    $webhookSrc = is_file($webhookFile) ? (string) file_get_contents($webhookFile) : '';
    $deploySrc  = is_file($deployFile) ? (string) file_get_contents($deployFile) : '';

    if (!str_contains($webhookSrc, "'config/database.php'")) {
        $errors[] = "scripts/deploy_webhook.php içinde 'config/database.php' koruması eksik!";
    }
    if (!preg_match("/const\s+DEPLOY_SECRET\s*=\s*''\s*;/", $webhookSrc)) {
        $errors[] = "scripts/deploy_webhook.php içinde DEPLOY_SECRET = '' olmalı!";
    }
    if (!str_contains($deploySrc, "'config/database.php'")) {
        $errors[] = "scripts/deploy.php içinde 'config/database.php' koruması eksik!";
    }

    // 2.3 core/Auth.php kritik güvenlik kontrolleri ve impersonate metodları
    $authSrc = (string) file_get_contents(APP_ROOT . '/core/Auth.php');
    if (!str_contains($authSrc, 'expires_at') || !str_contains($authSrc, 'up.expires_at > NOW()')) {
        $errors[] = 'core/Auth.php içinde user_permissions expires_at süre kontrolü eksik!';
    }
    if (!str_contains($authSrc, 'must_change_password')) {
        $errors[] = 'core/Auth.php içinde must_change_password kontrolü eksik!';
    }
    foreach (['isImpersonating', 'impersonator', 'startImpersonation', 'stopImpersonation', 'portal'] as $authMethod) {
        if (!method_exists(Auth::class, $authMethod)) {
            $errors[] = "core/Auth.php içinde Auth::{$authMethod}() metodu eksik!";
        }
    }

    // 2.4 AdminController.php yönetici yetki yükseltme (privilege escalation) korumaları
    $adminSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/AdminController.php');
    if (!str_contains($adminSrc, "in_array(\$targetUser['role_name'], ['admin', 'yonetici'], true)")
        && !str_contains($adminSrc, "in_array(\$user['role_name'], ['admin', 'yonetici'], true)")) {
        $errors[] = 'AdminController.php içinde yonetici→admin/yonetici yetki düzenleme engeli eksik!';
    }
    if (!str_contains($adminSrc, '!Auth::can($slug)')) {
        $errors[] = 'AdminController.php içinde sahip olunmayan yetkiyi başkasına verme engeli (!Auth::can) eksik!';
    }
    if (!str_contains($adminSrc, 'Kendi yetkilerinizi düzenleyemezsiniz')) {
        $errors[] = 'AdminController.php içinde kendi yetkilerini düzenleme engeli eksik!';
    }

    // 2.5 Tüm POST/PUT/DELETE controller metodlarında statik CSRF::verifyOrFail taraması
    $routes      = getRegisteredRoutes();
    $checkedCsrf = 0;
    $seenMethods = [];

    foreach (['POST', 'PUT', 'DELETE'] as $httpMethod) {
        foreach ($routes[$httpMethod] ?? [] as $route) {
            $handler = (string) ($route['handler'] ?? '');
            if (!str_contains($handler, '@')) {
                continue;
            }
            [$class, $method] = explode('@', $handler, 2);
            $key = "{$class}::{$method}";
            if (isset($seenMethods[$key])) {
                continue;
            }
            $seenMethods[$key] = true;

            $file = APP_ROOT . '/app/panel/controllers/' . $class . '.php';
            if (!is_file($file)) {
                continue;
            }
            require_once $file;
            if (!class_exists($class) || !method_exists($class, $method)) {
                continue;
            }

            $rm    = new ReflectionMethod($class, $method);
            $lines = file($rm->getFileName());
            if (!is_array($lines)) {
                continue;
            }
            $body = implode('', array_slice($lines, $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1));
            $checkedCsrf++;

            if (!str_contains($body, 'CSRF::verifyOrFail')) {
                $errors[] = "{$httpMethod} {$route['path']} ({$key}): CSRF::verifyOrFail() çağrısı eksik!";
            }
        }
    }

    return ['errors' => $errors, 'note' => "{$checkedCsrf} yazma (POST/PUT/DELETE) metodu CSRF denetiminden geçti"];
});

// =========================================================================
// 3. 4+1 Portal & AuditService Birim Testleri
// =========================================================================
$runSection(3, '4+1 Portal & AuditService Birim Testleri', function (): array {
    $errors = [];

    // 3.1 Portal::allPortals()
    $portals         = Portal::allPortals();
    $expectedPortals = ['super_admin', 'idareci', 'ogretmen', 'ogrenci', 'veli'];
    if (array_keys($portals) !== $expectedPortals) {
        $errors[] = 'Portal::allPortals() beklenen 4+1 portal anahtarlarını döndürmedi!';
    }
    foreach ($expectedPortals as $slug) {
        if (!Portal::isValid($slug) || trim((string) ($portals[$slug] ?? '')) === '') {
            $errors[] = "Portal '{$slug}' geçersiz veya etiketi boş!";
        }
    }
    if (Portal::isValid(null) || Portal::isValid('') || Portal::isValid('bilinmeyen_portal')) {
        $errors[] = 'Portal::isValid() geçersiz değerler için false döndürmedi!';
    }

    // 3.2 Portal::forRole()
    $rolePortalCases = [
        ['admin',       null,            Portal::SUPER_ADMIN],
        ['yonetici',    null,            Portal::IDARECI],
        ['muhasebe',    null,            Portal::IDARECI],
        ['ortak',       null,            Portal::IDARECI],
        ['rehberlik',   null,            Portal::IDARECI],
        ['kurucu',      null,            Portal::IDARECI],
        ['sube_muduru', null,            Portal::IDARECI],
        ['ogretmen',    null,            Portal::OGRETMEN],
        ['ogrenci',     null,            Portal::OGRENCI],
        ['veli',        null,            Portal::VELI],
        ['asistan',     Portal::OGRETMEN, Portal::OGRETMEN],
        ['ogrenci',     'gecersiz',      Portal::OGRENCI],
    ];
    foreach ($rolePortalCases as [$role, $dbPortal, $expected]) {
        $actual = Portal::forRole($role, $dbPortal);
        if ($actual !== $expected) {
            $errors[] = "Portal::forRole('{$role}', " . var_export($dbPortal, true) . ") => '{$actual}', beklenen '{$expected}'";
        }
    }

    // 3.3 Portal::defaultDashboard()
    $dashboardCases = [
        ['admin',       null,             '/panel/admin'],
        ['yonetici',    null,             '/panel/yonetici'],
        ['muhasebe',    null,             '/panel/muhasebe'],
        ['ortak',       null,             '/panel/ortak'],
        ['kurucu',      null,             '/panel/ortak'],
        ['rehberlik',   null,             '/panel/rehberlik'],
        ['ogretmen',    null,             '/panel/ogretmen'],
        ['ogrenci',     null,             '/panel/ogrenci-panel'],
        ['veli',        null,             '/panel/veli'],
        ['sube_muduru', null,             '/panel/yonetici'],
        ['asistan',     Portal::OGRETMEN, '/panel/ogretmen'],
        ['misafir_veli', Portal::VELI,    '/panel/veli'],
    ];
    foreach ($dashboardCases as [$role, $portalType, $expectedPath]) {
        $actualPath = Portal::defaultDashboard($role, $portalType);
        if ($actualPath !== $expectedPath) {
            $errors[] = "Portal::defaultDashboard('{$role}') => '{$actualPath}', beklenen '{$expectedPath}'";
        }
    }

    // 3.4 AuditService::maskSensitive()
    $sample = [
        'username'      => 'testuser',
        'password'      => 'plain123',
        'password_hash' => '$2y$10$hashvalue',
        '_csrf_token'   => 'csrf_abc',
        'api_secret'    => 'sk_live_xyz',
        'nested'        => [
            'role'         => 'ogretmen',
            'new_password' => 'yeniSifre',
            'deep'         => [
                'Password_Hash' => 'upperHash',
                'refresh_token' => 'tok_999',
                'API_SECRET'    => 'topsecret',
                'safe_count'    => 12,
            ],
        ],
    ];
    $masked = AuditService::maskSensitive($sample);

    if (($masked['username'] ?? null) !== 'testuser') {
        $errors[] = 'AuditService::maskSensitive() hassas olmayan üst alan (username) değerini bozdu!';
    }
    if (($masked['password'] ?? null) !== '[MASKED]' || ($masked['password_hash'] ?? null) !== '[MASKED]') {
        $errors[] = 'AuditService::maskSensitive() password/password_hash alanlarını maskelemedi!';
    }
    if (($masked['_csrf_token'] ?? null) !== '[MASKED]' || ($masked['api_secret'] ?? null) !== '[MASKED]') {
        $errors[] = 'AuditService::maskSensitive() _csrf_token/api_secret alanlarını maskelemedi!';
    }
    if (($masked['nested']['role'] ?? null) !== 'ogretmen' || ($masked['nested']['new_password'] ?? null) !== '[MASKED]') {
        $errors[] = 'AuditService::maskSensitive() iç içe (1. seviye) maskeleme hatalı!';
    }
    $deep = $masked['nested']['deep'] ?? [];
    if (($deep['Password_Hash'] ?? null) !== '[MASKED]'
        || ($deep['refresh_token'] ?? null) !== '[MASKED]'
        || ($deep['API_SECRET'] ?? null) !== '[MASKED]'
        || ($deep['safe_count'] ?? null) !== 12) {
        $errors[] = 'AuditService::maskSensitive() derin iç içe (2. seviye) maskeleme hatalı!';
    }

    return ['errors' => $errors, 'note' => '4+1 Portal eşlemeleri ve iç içe AuditService maskelemesi doğrulandı'];
});

// =========================================================================
// 4. Finans & Kısmi Ödeme Birim Testleri
// =========================================================================
$runSection(4, 'Finans & Kısmi Ödeme Birim Testleri', function (): array {
    $errors = [];

    // 4.1 FinanceHelper::paymentMethodLabel() tüm TR/EN varyantları
    $methodCases = [
        ['nakit',         'Nakit'],
        ['cash',          'Nakit'],
        ['  CASH  ',      'Nakit'],
        ['kart',          'Kart'],
        ['card',          'Kart'],
        ['credit_card',   'Kredi Kartı'],
        ['CREDIT_CARD',   'Kredi Kartı'],
        ['havale',        'Havale'],
        ['eft',           'EFT'],
        ['bank_transfer', 'Banka Transferi'],
        ['havale_eft',    'Havale / EFT'],
        ['diger',         'Diğer'],
        ['other',         'Diğer'],
        [null,            '—'],
        ['',              '—'],
        ['   ',           '—'],
        ['ozel_yontem',   'ozel_yontem'],
    ];
    foreach ($methodCases as [$input, $expected]) {
        $actual = FinanceHelper::paymentMethodLabel($input);
        if ($actual !== $expected) {
            $errors[] = 'FinanceHelper::paymentMethodLabel(' . var_export($input, true) . ") => '{$actual}', beklenen '{$expected}'";
        }
    }

    // 4.2 FinanceHelper::syncOverdueInstallments() mock PDO ile fallback + tek-çalışım (idempotency)
    $mockPdo = new MockOverduePDO();
    FinanceHelper::syncOverdueInstallments($mockPdo);

    if ($mockPdo->execCount !== 2) {
        $errors[] = "FinanceHelper::syncOverdueInstallments() days_overdue fallback bekleneni yapmadı (execCount={$mockPdo->execCount}, beklenen 2)!";
    } else {
        if (!str_contains($mockPdo->executedSql[0], 'days_overdue')) {
            $errors[] = 'FinanceHelper::syncOverdueInstallments() ilk sorguda days_overdue güncellemesi denemedi!';
        }
        if (str_contains($mockPdo->executedSql[1], 'days_overdue') || !str_contains($mockPdo->executedSql[1], "status = 'overdue'")) {
            $errors[] = 'FinanceHelper::syncOverdueInstallments() fallback sorgusu beklenen biçimde değil!';
        }
    }

    // İkinci çağrı idempotent olmalı (yeni sorgu çalıştırmamalı)
    $countAfterFirst = $mockPdo->execCount;
    FinanceHelper::syncOverdueInstallments($mockPdo);
    if ($mockPdo->execCount !== $countAfterFirst) {
        $errors[] = 'FinanceHelper::syncOverdueInstallments() tek-çalışım (idempotency) kuralını ihlal etti!';
    }

    // 4.3 PrintController & ProfileController regresyon kontrolleri
    $printSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/PrintController.php');
    if (str_contains($printSrc, 'i.is_partial')) {
        $errors[] = 'PrintController.php içinde hatalı i.is_partial regresyonu tespit edildi (p.is_partial olmalı)!';
    }

    $profileSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/ProfileController.php');
    if (str_contains($profileSrc, 'SELECT password ') || str_contains($profileSrc, 'SET password =')) {
        $errors[] = 'ProfileController.php içinde eski password kolonu regresyonu tespit edildi (password_hash olmalı)!';
    }

    return ['errors' => $errors, 'note' => count($methodCases) . ' ödeme etiketi + mock PDO idempotency/fallback + regresyon OK'];
});

// =========================================================================
// 5. Navigasyon & 4+1 Ekran Görünüm Testleri
// =========================================================================
$runSection(5, 'Navigasyon & 4+1 Ekran Görünüm Testleri', function (): array {
    $errors = [];

    $testRoles = [
        'admin', 'yonetici', 'muhasebe', 'ortak', 'rehberlik', 'ogretmen', 'ogrenci', 'veli',
        'kurucu', 'sube_muduru',
    ];

    $origSession = $_SESSION ?? null;

    // 5.1 Oturumsuz (minimum yetki) ve tam yetkili (admin session simülasyonu, DB'siz) modda kontrol
    foreach ([false, true] as $fullPermMode) {
        if ($fullPermMode) {
            $_SESSION = ['auth' => ['id' => 1, 'role_name' => 'admin']];
        } else {
            $_SESSION = [];
        }

        foreach ($testRoles as $role) {
            $nav = get_navigation($role);
            if (empty($nav)) {
                $errors[] = "get_navigation('{$role}') boş döndü (fullPerm=" . ($fullPermMode ? '1' : '0') . ')!';
                continue;
            }
            $itemCount = 0;
            foreach ($nav as $section) {
                $items = $section['items'] ?? [];
                if (empty($items)) {
                    $errors[] = "get_navigation('{$role}') içinde boş bölüm: " . ($section['section'] ?? '?');
                }
                foreach ($items as $item) {
                    $itemCount++;
                    $url   = (string) ($item['url'] ?? '');
                    $label = trim((string) ($item['label'] ?? ''));
                    $icon  = (string) ($item['icon'] ?? '');

                    if ($label === '') {
                        $errors[] = "get_navigation('{$role}'): etiketi boş menü öğesi ({$url})";
                    }
                    if (!str_starts_with($url, '/panel')) {
                        $errors[] = "get_navigation('{$role}'): geçersiz URL '{$url}' ({$label})";
                    }
                    if (!str_contains(nav_icon($icon), '<svg')) {
                        $errors[] = "get_navigation('{$role}'): geçersiz ikon '{$icon}'";
                    }
                }
            }
            if ($itemCount === 0) {
                $errors[] = "get_navigation('{$role}') sıfır öğe döndürdü!";
            }

            $bnav = get_bottom_nav($role);
            if (empty($bnav)) {
                $errors[] = "get_bottom_nav('{$role}') boş döndü (fullPerm=" . ($fullPermMode ? '1' : '0') . ')!';
            } else {
                foreach ($bnav as $bitem) {
                    $burl = (string) ($bitem['url'] ?? '');
                    if (!str_starts_with($burl, '/panel')) {
                        $errors[] = "get_bottom_nav('{$role}'): geçersiz URL '{$burl}'";
                    }
                }
            }
        }
    }

    if ($origSession === null) {
        unset($_SESSION);
    } else {
        $_SESSION = $origSession;
    }

    // 5.2 Temel 4+1 view klasörleri ve dosyaları
    $requiredViews = [
        'super_admin' => ['_nav', 'index', 'health', 'migrations', 'backups', 'trash', 'sessions'],
        'bursluluk'   => ['_subnav', 'db_error', 'index', 'applications', 'search', 'student_view', 'reports', 'students', 'student_edit', 'import', 'classes', 'convert_form'],
        'ogrenci'     => ['dashboard', 'attendance', 'my_class', 'guidance', 'exam_apply', 'exam_results', 'grades'],
        'veli'        => ['_child_switcher', 'dashboard', 'student', 'schedule', 'attendance', 'exams', 'guidance', 'finance'],
        'ortak'       => ['dashboard', 'financials', 'statistics'],
    ];

    $viewCount = 0;
    foreach ($requiredViews as $dir => $files) {
        $dirPath = APP_ROOT . '/app/panel/views/' . $dir;
        if (!is_dir($dirPath)) {
            $errors[] = "View klasörü eksik: app/panel/views/{$dir}";
            continue;
        }
        foreach ($files as $vf) {
            $viewCount++;
            $full = "{$dirPath}/{$vf}.php";
            if (!is_file($full)) {
                $errors[] = "View dosyası eksik: app/panel/views/{$dir}/{$vf}.php";
            }
        }
    }

    return ['errors' => $errors, 'note' => count($testRoles) . " rol navigasyonu + {$viewCount} 4+1 view dosyası doğrulandı"];
});

// =========================================================================
// 6. Chrome PWA & Mobil UX Denetimi
// =========================================================================
$runSection(6, 'Chrome PWA & Mobil UX Denetimi', function (): array {
    $errors = [];

    // 6.1 manifest.json geçerlilik ve ikon boyut doğrulaması
    $manifestPath = APP_ROOT . '/manifest.json';
    if (!is_file($manifestPath)) {
        $errors[] = 'manifest.json bulunamadı!';
    } else {
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        if (!is_array($manifest) || json_last_error() !== JSON_ERROR_NONE) {
            $errors[] = 'manifest.json geçerli JSON değil: ' . json_last_error_msg();
        } else {
            if (($manifest['display'] ?? '') !== 'standalone') {
                $errors[] = "manifest.json display değeri 'standalone' değil!";
            }
            $icons = $manifest['icons'] ?? [];
            if (!is_array($icons) || count($icons) < 4) {
                $errors[] = 'manifest.json içinde en az 4 PNG ikon tanımlı olmalı!';
            } else {
                $verifiedPng = 0;
                foreach ($icons as $icon) {
                    $rawSrc = (string) ($icon['src'] ?? '');
                    $src    = ltrim((string) parse_url($rawSrc, PHP_URL_PATH), '/');
                    $sizes  = (string) ($icon['sizes'] ?? '');
                    $path   = APP_ROOT . '/' . $src;

                    if ($src === '' || !is_file($path)) {
                        $errors[] = "manifest.json ikon dosyası bulunamadı: {$src}";
                        continue;
                    }
                    $info = @getimagesize($path);
                    if ($info === false || ($info['mime'] ?? '') !== 'image/png') {
                        $errors[] = "PWA ikonu geçerli PNG değil: {$src}";
                        continue;
                    }
                    $actualSize = "{$info[0]}x{$info[1]}";
                    if (!in_array($actualSize, ['192x192', '512x512'], true) || ($sizes !== '' && $actualSize !== $sizes)) {
                        $errors[] = "PWA ikonu boyut uyuşmazlığı ({$src}): gerçek={$actualSize}, manifest={$sizes}";
                        continue;
                    }
                    $verifiedPng++;
                }
                if ($verifiedPng < 4) {
                    $errors[] = "Yeterli geçerli 192x192/512x512 PNG ikonu doğrulanamadı ({$verifiedPng}/4)!";
                }
            }
        }
    }

    // 6.2 offline.html, sw.js, pwa-install.js varlığı ve SW CACHE_NAME ↔ APP_VERSION senkronu
    foreach (['offline.html', 'sw.js', 'assets/panel/js/pwa-install.js'] as $pwaFile) {
        $full = APP_ROOT . '/' . $pwaFile;
        if (!is_file($full) || filesize($full) === 0) {
            $errors[] = "PWA dosyası eksik veya boş: {$pwaFile}";
        }
    }

    $swSrc         = is_file(APP_ROOT . '/sw.js') ? (string) file_get_contents(APP_ROOT . '/sw.js') : '';
    $expectedCache = 'bilgetercih-' . APP_VERSION;
    if (!str_contains($swSrc, $expectedCache)) {
        $errors[] = "sw.js CACHE_NAME '{$expectedCache}' ile APP_VERSION (" . APP_VERSION . ') senkron değil!';
    }

    // 6.3 panel.css parantez dengesi, zorunlu mobil/UX sınıfları ve geçersiz özellik taraması
    $cssPath = APP_ROOT . '/assets/panel/css/panel.css';
    if (!is_file($cssPath)) {
        $errors[] = 'assets/panel/css/panel.css bulunamadı!';
    } else {
        $css = (string) file_get_contents($cssPath);
        $openBraces  = substr_count($css, '{');
        $closeBraces = substr_count($css, '}');
        if ($openBraces !== $closeBraces) {
            $errors[] = "panel.css süslü parantez dengesiz ({$openBraces} '{' vs {$closeBraces} '}')!";
        }
        foreach (['.bt-responsive-table', '.btn-xs', '.stats-grid-4'] as $cls) {
            if (!str_contains($css, $cls)) {
                $errors[] = "panel.css içinde zorunlu sınıf eksik: {$cls}";
            }
        }
        if (preg_match('/^\s*safe-area-inset-bottom\s*:/m', $css)) {
            $errors[] = 'panel.css içinde geçersiz safe-area-inset-bottom: CSS özelliği tespit edildi!';
        }
    }

    return ['errors' => $errors, 'note' => "manifest.json + 4 PNG ikon + SW ({$expectedCache}) + panel.css doğrulandı"];
});

// =========================================================================
// 7. JS Sözdizimi Kontrolü (Node varsa)
// =========================================================================
$runSection(7, 'JS Sözdizimi Kontrolü (Node)', function (): array {
    $errors = [];

    $nodeOut = [];
    $nodeRet = 0;
    @exec('node -v 2>&1', $nodeOut, $nodeRet);
    if ($nodeRet !== 0) {
        return ['errors' => [], 'note' => 'Node.js bulunamadı — sözdizimi kontrolü atlandı'];
    }
    $nodeVer = trim((string) ($nodeOut[0] ?? ''));

    $jsFiles = [
        'sw.js',
        'assets/panel/js/panel.js',
        'assets/panel/js/pwa-install.js',
    ];

    foreach ($jsFiles as $rel) {
        $full = APP_ROOT . '/' . $rel;
        if (!is_file($full)) {
            $errors[] = "JS dosyası bulunamadı: {$rel}";
            continue;
        }
        $out = [];
        $ret = 0;
        exec('node --check ' . escapeshellarg($full) . ' 2>&1', $out, $ret);
        if ($ret !== 0) {
            $errors[] = "JS sözdizimi hatası ({$rel}): " . trim(implode(' | ', $out));
        }
    }

    return ['errors' => $errors, 'note' => count($jsFiles) . " JS dosyası doğrulandı (node {$nodeVer})"];
});

// =========================================================================
// 8. Dönem (Sezon) Mantığı Testleri — DB gerektirmez
// =========================================================================
$runSection(8, 'Dönem (Sezon) Mantığı Testleri', function (): array {
    $errors = [];
    require_once APP_ROOT . '/app/panel/controllers/TermController.php';

    $rc    = new ReflectionClass(TermController::class);
    $cache = $rc->getProperty('termCache');
    $cache->setAccessible(true);
    $setTerms = static function (array $rows) use ($cache): void {
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['id']] = $r;
        }
        $cache->setValue(null, $map);
    };

    $t24 = ['id' => 1, 'name' => '2024-2025 Güz',   'start_date' => '2024-09-01', 'end_date' => '2025-06-30', 'is_active' => 0];
    $t25 = ['id' => 2, 'name' => '2025-2026 Güz',   'start_date' => '2025-09-01', 'end_date' => '2026-06-30', 'is_active' => 1];
    $t26 = ['id' => 3, 'name' => '2026-2027 Güz',   'start_date' => '2026-09-01', 'end_date' => '2027-06-30', 'is_active' => 0];

    $savedSession = $_SESSION ?? [];
    $_SESSION = [];

    // 1) Dönem yoksa 0 değil NULL döner
    $setTerms([]);
    if (TermController::activeTermId() !== null) {
        $errors[] = 'Dönem yokken activeTermId() null dönmeli (0 değil).';
    }
    if (TermController::activeTerm() !== null) {
        $errors[] = 'Dönem yokken activeTerm() null dönmeli.';
    }

    // 2) Oturumda seçim yoksa is_active=1 dönem kullanılır
    $setTerms([$t26, $t25, $t24]); // start_date DESC
    $_SESSION = [];
    if (TermController::activeTermId() !== 2) {
        $errors[] = 'Oturum seçimi yokken aktif dönem (is_active=1) dönmeli.';
    }

    // 3) Oturumdaki geçerli seçim önceliklidir
    $_SESSION['active_term_id'] = 1;
    if (TermController::activeTermId() !== 1) {
        $errors[] = 'Oturumda seçili geçerli dönem önceliklidir.';
    }
    if (TermController::viewStatus() !== 'archive') {
        $errors[] = 'Geçmiş dönem seçiliyken viewStatus() "archive" olmalı.';
    }
    $_SESSION['active_term_id'] = 3;
    if (TermController::viewStatus() !== 'future') {
        $errors[] = 'Gelecek dönem seçiliyken viewStatus() "future" olmalı.';
    }
    $_SESSION['active_term_id'] = 2;
    if (TermController::viewStatus() !== null) {
        $errors[] = 'Aktif dönem seçiliyken uyarı bandı (viewStatus) olmamalı.';
    }

    // 4) Silinmiş (artık var olmayan) dönem oturumdan temizlenir ve aktif döneme düşer
    $_SESSION['active_term_id'] = 999;
    if (TermController::activeTermId() !== 2) {
        $errors[] = 'Geçersiz oturum dönemi aktif döneme düşmeli.';
    }
    if (($_SESSION['active_term_id'] ?? null) === 999) {
        $errors[] = 'Geçersiz oturum dönemi temizlenmeli.';
    }
    if (TermController::termById(999) !== null || TermController::termById(0) !== null) {
        $errors[] = 'Var olmayan dönem için termById() null dönmeli.';
    }

    // 5) academic_year / tarih aralığı / tarihe göre dönem
    if (TermController::academicYearFromName('2025-2026 Bahar') !== '2025-2026') {
        $errors[] = 'academicYearFromName() "2025-2026 Bahar" için 2025-2026 dönmeli.';
    }
    if (TermController::academicYearFromName('Yaz Kampı') !== null) {
        $errors[] = 'Yıl içermeyen dönem adı için academicYearFromName() null dönmeli.';
    }
    if (TermController::academicYear(3) !== '2026-2027') {
        $errors[] = 'academicYear(3) 2026-2027 dönmeli.';
    }
    if (TermController::dateRange(2) !== ['2025-09-01', '2026-06-30']) {
        $errors[] = 'dateRange(2) dönem başlangıç/bitiş tarihlerini dönmeli.';
    }
    if (TermController::findTermByDate('2024-10-01') !== 1) {
        $errors[] = 'findTermByDate() tarihi kapsayan dönemi bulmalı.';
    }
    // Çakışan dönemlerde aktif olan tercih edilir (yaz kampı vb.)
    $setTerms([
        ['id' => 5, 'name' => 'Yaz Kampı 2025-2026', 'start_date' => '2026-06-01', 'end_date' => '2026-08-31', 'is_active' => 0],
        $t25,
    ]);
    if (TermController::findTermByDate('2026-06-15') !== 2) {
        $errors[] = 'Çakışan dönemlerde findTermByDate() aktif dönemi tercih etmeli.';
    }

    $_SESSION = $savedSession;
    TermController::resetCache();

    // 6) Statik kaynak denetimi — raporlanan veri bozan kalıpların geri gelmemesi
    $classSrc   = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/ClassController.php');
    $studentSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/StudentController.php');
    $termSrc    = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/TermController.php');

    if (preg_match('/left_at\s*=\s*(?:CURDATE\(\)|NOW\(\))\s+WHERE\s+student_id\s*=\s*\?\s+AND\s+left_at\s+IS\s+NULL["\']/i', $studentSrc)) {
        $errors[] = 'StudentController: dönem filtresiz "UPDATE class_enrollments SET left_at" kalıbı (erken kayıt mevcut dönemi kapatır).';
    }
    if (!str_contains($classSrc, 'term_id <=> ?')) {
        $errors[] = 'ClassController::enroll() eski şube kaydını yalnızca aynı dönemde kapatmalı (term_id <=> ?).';
    }
    if (str_contains($studentSrc, "'2025-2026'")) {
        $errors[] = 'StudentController: sabit (hardcoded) 2025-2026 yılı kalmamalı.';
    }
    if (preg_match('/FROM terms WHERE is_active = 1 LIMIT 1/', $classSrc)) {
        $errors[] = 'ClassController: seçili dönemi yok sayan "is_active = 1" okuması kalmamalı (TermController kullanılmalı).';
    }
    if (!str_contains($termSrc, 'beginTransaction') || !str_contains($termSrc, "academic_year")) {
        $errors[] = 'TermController::activate() transaction + system_settings.academic_year senkronu içermeli.';
    }
    if (!str_contains($termSrc, "FROM `\$tbl` WHERE term_id = ?")) {
        $errors[] = 'TermController::delete() bağlı kayıt koruması içermeli.';
    }

    return ['errors' => $errors, 'note' => 'TermContext davranışı (null/oturum/silinmiş/arşiv/tarih) + veri bozan kalıp regresyonları doğrulandı'];
});

// =========================================================================
// ÖZET
// =========================================================================
echo "\nTOPLAM: {$passed} geçti, {$failed} başarısız (APP_VERSION=" . APP_VERSION . ")\n";

exit($failed > 0 ? 1 : 0);
