<?php
/**
 * Kapsamlı Otomatik Test Paketi (Canlı DB kimlik bilgisi gerektirmez)
 *
 * Kullanım: php scripts/test_all.php
 *
 * 10 modüler denetim bölümü:
 *   1. Router ↔ Controller Parite Testi
 *   2. Güvenlik & CSRF Denetimi
 *   3. 4+1 Portal & AuditService Birim Testleri
 *   4. Finans & Kısmi Ödeme Birim Testleri
 *   5. Navigasyon & 4+1 Ekran Görünüm Testleri
 *   6. Chrome PWA & Mobil UX Denetimi
 *   7. JS Sözdizimi Kontrolü (Node varsa)
 *   8. Dönem (Sezon) Mantığı Testleri
 *   9. Dönem İzolasyonu (term_id) Migrasyonu
 *  10. Dönem Geçiş Sihirbazı (Devir)
 *  11-16. Bursluluk, roller, güvenlik/PIN ve arayüz bölümleri
 *  17. Toplu Öğretmen Ekleme & Şifre Paylaş (v23)
 *  18. Kapasite: 1000 öğrenci performansı (v24)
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
require_once APP_ROOT . '/core/TermIsolation.php';
require_once APP_ROOT . '/core/BurslulukTerm.php';
require_once APP_ROOT . '/app/models/BurslulukPublicModel.php';
require_once APP_ROOT . '/core/BurslulukInternal.php';
require_once APP_ROOT . '/core/TermRollover.php';
require_once APP_ROOT . '/core/TeacherAccounts.php';
require_once APP_ROOT . '/core/SchemaCache.php';
require_once APP_ROOT . '/core/PerfIndexes.php';
require_once APP_ROOT . '/core/FinanceV2.php';
require_once APP_ROOT . '/core/FinancePayments.php';
require_once APP_ROOT . '/core/FinanceCash.php';
require_once APP_ROOT . '/core/CashLedger.php';
require_once APP_ROOT . '/core/FinanceReminders.php';
require_once APP_ROOT . '/core/RateLimit.php';
require_once APP_ROOT . '/core/LoginGuard.php';
require_once APP_ROOT . '/core/AccountPassword.php';
require_once APP_ROOT . '/core/Auth.php';
require_once APP_ROOT . '/core/PinLock.php';
require_once APP_ROOT . '/core/DbBackup.php';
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
 * TermIsolation::apply() testi için bellek-içi sahte şema (information_schema + DDL + UPDATE kaydı).
 */
final class FakeSchemaStatement extends \PDOStatement
{
    public FakeSchemaPDO $pdo;
    public string $sql = '';
    /** @var array<int,mixed> */
    public array $params = [];

    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        $this->pdo->log[] = $this->sql;
        $this->pdo->executed[] = [$this->sql, $this->params];
        return true;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'MIN(i.created_at)')) {
            return $this->pdo->backfillRows;
        }
        return [];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        $sql = $this->sql;
        if (str_contains($sql, 'FROM terms')) {
            return $this->pdo->termForDay[$this->params[0] ?? ''] ?? 0;
        }
        if (str_contains($sql, 'information_schema.TABLES')) {
            return in_array($this->params[0], $this->pdo->tables, true) ? 1 : 0;
        }
        if (str_contains($sql, 'information_schema.COLUMNS')) {
            return isset($this->pdo->columns[$this->params[0]]) ? 1 : 0;
        }
        if (str_contains($sql, 'information_schema.STATISTICS')) {
            return isset($this->pdo->indexes[$this->params[0] . '.' . $this->params[1]]) ? 1 : 0;
        }
        return 0;
    }

    public function rowCount(): int
    {
        return str_starts_with(ltrim($this->sql), 'UPDATE') ? 2 : 0;
    }
}

final class FakeSchemaPDO extends \PDO
{
    /** @var string[] */
    public array $tables = ['terms', 'classes', 'class_schedules', 'exams', 'expenses', 'assignments', 'attendance_sessions', 'bursluluk_applications'];
    /** @var array<string,bool> */
    public array $columns = [];
    /** @var array<string,bool> */
    public array $indexes = [];
    /** @var string[] */
    public array $log = [];
    /** @var string[] */
    public array $ddl = [];
    /** @var array<int,array{0:string,1:array<int,mixed>}> */
    public array $executed = [];
    /** @var array<int,array<string,mixed>> */
    public array $backfillRows = [];
    /** @var array<string,int> gün (Y-m-d) => dönem id */
    public array $termForDay = [];

    public function __construct() {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $st = new FakeSchemaStatement();
        $st->pdo = $this;
        $st->sql = $query;
        return $st;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        return $this->prepare($query);
    }

    public function exec(string $statement): int|false
    {
        $this->ddl[] = $statement;
        if (preg_match('/ALTER TABLE `(\w+)` ADD COLUMN `term_id`/', $statement, $m)) {
            $this->columns[$m[1]] = true;
        }
        if (preg_match('/ALTER TABLE (\w+) ADD COLUMN term_id/', $statement, $m)) {
            $this->columns[$m[1]] = true;
        }
        if (preg_match('/ALTER TABLE (\w+) ADD INDEX (\w+)/', $statement, $m)) {
            $this->indexes[$m[1] . '.' . $m[2]] = true;
        }
        if (preg_match('/ALTER TABLE `(\w+)` ADD INDEX `(\w+)`/', $statement, $m)) {
            $this->indexes[$m[1] . '.' . $m[2]] = true;
        }
        return 0;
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
    // v14: tüm yetkiyi yalnızca Süper Admin verir (yonetici devri kaldırıldı) → uçlar role:admin ile sınırlı
    if (substr_count($adminSrc, "Auth::requireRole('admin'); // Tüm yetkileri yalnızca Süper Admin verir") < 2) {
        $errors[] = 'AdminController.php: userPermissionsJson/saveUserPermissions yalnızca Süper Admin (requireRole admin) olmalı!';
    }
    if (!str_contains($adminSrc, 'Süper Admin zaten tüm yetkilere sahiptir')) {
        $errors[] = 'AdminController.php: Süper Admin hedefine yetki atama engeli eksik!';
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
        ['admin',       null,             '/panel/super-admin'],
        ['yonetici',    null,             '/panel/yonetici'],
        ['muhasebe',    null,             '/panel/muhasebe'],
        ['kurucu',      null,             '/panel/kurucu'],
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
        'admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik', 'ogretmen', 'ogrenci', 'veli',
        'sube_muduru',
    ];

    $origSession = $_SESSION ?? null;

    // 5.1 Oturumsuz (minimum yetki) ve tam yetkili (admin session simülasyonu, DB'siz) modda kontrol
    foreach ([false, true] as $fullPermMode) {
        if ($fullPermMode) {
            $_SESSION = ['auth' => ['id' => 1, 'role_name' => 'admin', 'checked_at' => time()]];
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
        'super_admin' => ['_nav', 'index', 'health', 'logs', 'migrations', 'migrations_applied', 'backups', 'trash', 'sessions'],
        'bursluluk'   => ['_subnav', 'db_error', 'index', 'applications', 'rooms', 'room_print', 'search', 'student_view', 'reports', 'students', 'student_edit', 'import', 'classes', 'convert_form'],
        'ogrenci'     => ['dashboard', 'attendance', 'my_class', 'guidance', 'grades'],
        'veli'        => ['_child_switcher', 'dashboard', 'student', 'schedule', 'attendance', 'guidance', 'finance'],
        'kurucu'      => ['dashboard', 'financials', 'statistics'],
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
        'assets/panel/js/bursluluk-print.js',
        'assets/panel/js/pin-lock.js',
        'assets/panel/js/finance-sms.js',
        'assets/panel/js/auto-filter.js',
        'assets/panel/js/page-heading.js',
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
// 9. Dönem İzolasyonu (term_id) Migrasyon Testleri — DB gerektirmez
// =========================================================================
$runSection(9, 'Dönem İzolasyonu (term_id) Migrasyonu', function (): array {
    $errors = [];

    $expected = ['classes', 'class_schedules', 'exams', 'expenses', 'assignments', 'attendance_sessions', 'bursluluk_applications'];
    if (array_keys(TermIsolation::TABLES) !== $expected) {
        $errors[] = 'TermIsolation::TABLES rapordaki 7 tabloyu bu sırayla içermeli (classes önce: class_schedules ona bağlıdır).';
    }

    // Backfill SQL güvenliği: her ifade yalnızca term_id IS NULL satırlara dokunur, tablo adı kaçışlıdır
    foreach ($expected as $table) {
        $stmts = TermIsolation::backfillStatements($table);
        if (!$stmts) {
            $errors[] = "{$table}: backfill ifadesi üretilmedi.";
        }
        foreach ($stmts as $sql) {
            if (!str_contains($sql, 't.term_id IS NULL')) {
                $errors[] = "{$table}: backfill dolu term_id değerlerini ezebilir (term_id IS NULL şartı yok).";
            }
            if (!str_contains($sql, "UPDATE `{$table}` t SET t.term_id =")) {
                $errors[] = "{$table}: beklenmeyen UPDATE biçimi.";
            }
            if (substr_count($sql, '(') !== substr_count($sql, ')')) {
                $errors[] = "{$table}: backfill SQL parantezleri dengesiz.";
            }
        }
    }
    $yearSql = implode(' ', TermIsolation::backfillStatements('classes'));
    if (!str_contains($yearSql, "LIKE CONCAT('%', t.academic_year, '%')")) {
        $errors[] = "classes backfill akademik yılı terms.name ile LIKE eşleştirmeli (tek '%' — sprintf kaçışı bozulmuş olabilir).";
    }
    $dateSql = implode(' ', TermIsolation::backfillStatements('exams'));
    if (!str_contains($dateSql, 't.date_start BETWEEN tm.start_date AND tm.end_date')) {
        $errors[] = 'exams backfill tarih aralığı eşleşmesi içermeli.';
    }
    if (!str_contains(implode(' ', TermIsolation::backfillStatements('bursluluk_applications')), 'DATE(t.created_at) BETWEEN')) {
        $errors[] = 'bursluluk_applications backfill created_at tarihine göre çalışmalı.';
    }
    if (count(TermIsolation::backfillStatements('class_schedules')) !== 2
        || !str_contains(TermIsolation::backfillStatements('class_schedules')[0], 'FROM classes c WHERE c.id = t.class_id')) {
        $errors[] = 'class_schedules önce şubesinin term_id\'sini miras almalı, sonra academic_year ile eşleşmeli.';
    }

    // apply(): kolon + index ekler, backfill çalıştırır, ikinci çalıştırmada DDL üretmez (idempotent)
    $pdo = new FakeSchemaPDO();
    $r1  = TermIsolation::apply($pdo);
    $addCols = count(array_filter($pdo->ddl, static fn($q) => str_contains($q, 'ADD COLUMN `term_id` INT NULL')));
    $addIdx  = count(array_filter($pdo->ddl, static fn($q) => str_contains($q, 'ADD INDEX `idx_')));
    if ($addCols !== 7 || $addIdx !== 7) {
        $errors[] = "apply(): 7 kolon + 7 index beklenirdi, {$addCols}/{$addIdx} eklendi.";
    }
    if ($r1['errors']) {
        $errors[] = 'apply() hata döndürdü: ' . implode(' | ', $r1['errors']);
    }
    $updates = count(array_filter($pdo->log, static fn($q) => str_starts_with(ltrim($q), 'UPDATE')));
    $expectedUpdates = 0;
    foreach ($expected as $t) {
        $expectedUpdates += count(TermIsolation::backfillStatements($t));
    }
    if ($updates !== $expectedUpdates) {
        $errors[] = "apply(): {$expectedUpdates} backfill UPDATE beklenirdi, {$updates} çalıştı.";
    }
    // Sıra: classes backfill'i class_schedules'ten önce çalışmalı (schedules şubeden miras alır)
    $posClasses = $posSchedules = null;
    foreach ($pdo->log as $i => $q) {
        $q = ltrim($q);
        if ($posClasses === null && str_starts_with($q, 'UPDATE `classes`')) $posClasses = $i;
        if ($posSchedules === null && str_starts_with($q, 'UPDATE `class_schedules`')) $posSchedules = $i;
    }
    if ($posClasses === null || $posSchedules === null || $posClasses > $posSchedules) {
        $errors[] = 'apply(): classes backfill, class_schedules backfill\'inden önce çalışmalı.';
    }

    $ddlBefore = count($pdo->ddl);
    $r2 = TermIsolation::apply($pdo);
    if (count($pdo->ddl) !== $ddlBefore) {
        $errors[] = 'apply() ikinci çalıştırmada yeni DDL üretmemeli (idempotent değil).';
    }
    if (!TermIsolation::isApplied(TermIsolation::inspect($pdo))) {
        $errors[] = 'apply() sonrası inspect() "uygulandı" görünmeli.';
    }

    // Tablo yoksa atlanır; terms yoksa anlamlı hata
    $pdo2 = new FakeSchemaPDO();
    $pdo2->tables = ['terms', 'classes'];
    TermIsolation::resetCache();
    TermIsolation::apply($pdo2);
    if (count(array_filter($pdo2->ddl, static fn($q) => str_contains($q, 'ADD COLUMN'))) !== 1) {
        $errors[] = 'Var olmayan tablolar atlanmalı (yalnızca classes için kolon eklenmeli).';
    }
    $pdo3 = new FakeSchemaPDO();
    $pdo3->tables = ['classes'];
    try {
        TermIsolation::apply($pdo3);
        $errors[] = "terms tablosu yokken apply() istisna fırlatmalı.";
    } catch (\RuntimeException $e) {
    }

    // stamp(): kolon yoksa hiçbir şey yapmaz
    TermIsolation::resetCache();
    $pdo4 = new FakeSchemaPDO();
    TermIsolation::stamp($pdo4, 'exams', 5, 2);
    if (array_filter($pdo4->log, static fn($q) => str_starts_with(ltrim($q), 'UPDATE'))) {
        $errors[] = 'stamp(): kolon yokken UPDATE çalıştırmamalı (migrasyon öncesi uyumluluk).';
    }
    TermIsolation::resetCache();

    // Yazma noktaları ve migrasyon kartı bağlı mı?
    $wire = [
        'app/panel/controllers/ClassController.php'      => ["TermIsolation::stamp(\$db, 'classes'", "TermIsolation::stamp(\$db, 'class_schedules'"],
        'app/panel/controllers/ScheduleController.php'   => ["TermIsolation::stamp(\$db, 'class_schedules'"],
        'app/panel/controllers/AssignmentController.php' => ["TermIsolation::stamp(\$db, 'assignments'"],
        'app/panel/controllers/AttendanceController.php' => ["TermIsolation::stamp(\$db, 'attendance_sessions'"],
        'app/panel/controllers/ExpenseController.php'    => ["TermIsolation::stamp(\$db, 'expenses'"],
        'app/panel/controllers/StudentController.php'    => ["TermIsolation::stamp(\$db, 'classes'"],
        'app/models/BurslulukPublicModel.php'            => ["TermIsolation::stamp(\$this->db, 'bursluluk_applications'"],
        'app/panel/controllers/SuperAdminController.php' => ["'term_isolation'", 'applyTermIsolationMigration'],
    ];
    foreach ($wire as $rel => $needles) {
        $src = (string) file_get_contents(APP_ROOT . '/' . $rel);
        foreach ($needles as $needle) {
            if (!str_contains($src, $needle)) {
                $errors[] = "{$rel}: '{$needle}' bağlantısı eksik.";
            }
        }
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/panel/index.php'), 'core/TermIsolation.php')) {
        $errors[] = 'panel/index.php TermIsolation.php dosyasını yüklemeli.';
    }

    return ['errors' => $errors, 'note' => '7 tablo backfill SQL + sahte şemada apply() idempotentliği + yazma noktaları doğrulandı'];
});

// =========================================================================
// 10. Dönem Geçiş Sihirbazı (Devir) Testleri — DB gerektirmez
// =========================================================================
$runSection(10, 'Dönem Geçiş Sihirbazı (Devir)', function (): array {
    $errors = [];

    // Sınıf seviyesi
    $grades = ['9' => '10', '10' => '11', '11' => '12', '12' => 'Mezun', '11. Sınıf' => '12. Sınıf', '12. Sınıf' => 'Mezun',
               'Mezun' => 'Mezun', 'mezun' => 'Mezun', 'Hazırlık' => 'Hazırlık'];
    foreach ($grades as $in => $out) {
        $in = (string) $in; // sayısal dizi anahtarları PHP'de int'e dönüşür
        if (TermRollover::nextGrade($in) !== $out) {
            $errors[] = "nextGrade('{$in}') = '" . TermRollover::nextGrade($in) . "', beklenen '{$out}'.";
        }
    }
    if (TermRollover::nextGrade(null) !== null || TermRollover::nextGrade('') !== '') {
        $errors[] = 'nextGrade(null/boş) değeri değiştirmemeli.';
    }
    if (!TermRollover::isFinalGrade('12') || !TermRollover::isFinalGrade('12. Sınıf') || TermRollover::isFinalGrade('11') || TermRollover::isFinalGrade('Mezun')) {
        $errors[] = 'isFinalGrade yalnızca 12. sınıfı yakalamalı.';
    }

    // Şube adı
    $names = [['9-A', true, '10-A'], ['11-B', true, '12-B'], ['12-A', true, null], ['12-A', false, '12-A'],
              ['10 Say 1', true, '11 Say 1'], ['Sayısal', true, 'Sayısal'], ['  ', true, null]];
    foreach ($names as [$n, $bump, $exp]) {
        $got = TermRollover::targetClassName($n, $bump);
        if ($got !== $exp) {
            $errors[] = "targetClassName('{$n}', " . ($bump ? 'true' : 'false') . ") = " . var_export($got, true) . ", beklenen " . var_export($exp, true) . '.';
        }
    }

    // Devir kararı
    $d = TermRollover::decide('12', true, 'mezun');
    if (!$d['carry'] || $d['new_grade'] !== 'Mezun' || !$d['graduate'] || $d['deactivate']) {
        $errors[] = '12. sınıf + mezun politikası: Mezun olarak taşınmalı.';
    }
    $d = TermRollover::decide('12', true, 'pasif');
    if ($d['carry'] || $d['new_grade'] !== 'Mezun' || !$d['deactivate']) {
        $errors[] = '12. sınıf + pasif politikası: taşınmamalı, Mezun + pasif olmalı.';
    }
    $d = TermRollover::decide('10', true, 'pasif');
    if (!$d['carry'] || $d['new_grade'] !== '11' || $d['graduate'] || $d['deactivate']) {
        $errors[] = '10. sınıf öğrencisi her politikada 11. sınıfa taşınmalı.';
    }
    $d = TermRollover::decide('12', false, 'mezun');
    if (!$d['carry'] || $d['new_grade'] !== '12') {
        $errors[] = 'Seviye yükseltme kapalıyken sınıf değişmemeli.';
    }

    // Statik denetimler: yazma uçları, rotalar, kayıt yenileme, devreden bakiye
    $roll = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/TermRolloverController.php');
    foreach (['CSRF::verifyOrFail()', 'beginTransaction', 'rollBack', 'TermIsolation::stamp', "AuditService::log('TERM_ROLLOVER_STUDENTS'",
              'NOT EXISTS', 'requireRole'] as $needle) {
        if (!str_contains($roll, $needle)) {
            $errors[] = "TermRolloverController: '{$needle}' eksik.";
        }
    }
    if (preg_match('/DELETE\s+FROM/i', $roll)) {
        $errors[] = 'TermRolloverController hiçbir kaydı silmemeli (kaynak dönem arşivde kalır).';
    }
    $routes = (string) file_get_contents(APP_ROOT . '/config/routes.php');
    foreach (["'/panel/admin/donem/{id}/devir'", "'/panel/admin/donem/{id}/devir/subeler'", "'/panel/admin/donem/{id}/devir/ogrenciler'",
              "'/panel/ogrenci/tc-ara'", "'/panel/ogrenci/{id}/kayit-yenile'"] as $r) {
        if (!str_contains($routes, $r)) {
            $errors[] = "Rota eksik: {$r}";
        }
    }
    $tcPos = strpos($routes, "'/panel/ogrenci/tc-ara'");
    $idPos = strpos($routes, "'/panel/ogrenci/{id}'");
    if ($tcPos === false || $idPos === false || $tcPos > $idPos) {
        $errors[] = "'/panel/ogrenci/tc-ara' rotası '/panel/ogrenci/{id}' rotasından ÖNCE tanımlanmalı.";
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/app/panel/controllers/StudentController.php'), 'function renewEnrollment')) {
        $errors[] = 'StudentController::renewEnrollment eksik.';
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/app/panel/controllers/ContractController.php'), 'carryOverDebt')) {
        $errors[] = 'ContractController::create devreden borcu göstermeli.';
    }

    // FinanceHelper::carryOverDebt — dönem yoksa/öğrenci yoksa boş; sorgu parametreleri doğru
    $pdo = new FakeSchemaPDO();
    $e = FinanceHelper::carryOverDebt($pdo, 5, null);
    if ($e['total'] !== 0.0 || $e['count'] !== 0 || $e['terms'] !== []) {
        $errors[] = 'carryOverDebt(termId=null) boş dönmeli.';
    }
    $q = file_get_contents(APP_ROOT . '/core/FinanceHelper.php');
    if (!str_contains($q, "ct.term_id IS NULL OR ct.term_id <> ?") || !str_contains($q, "ct.status <> 'cancelled'")) {
        $errors[] = 'carryOverDebt: iptal sözleşmeleri hariç tutup dönemsiz eski sözleşmeleri dahil etmeli.';
    }

    return ['errors' => $errors, 'note' => 'sınıf/şube/mezun kuralları + yazma ucu güvenliği + rotalar + devreden bakiye doğrulandı'];
});

// =========================================================================
// 11. Bursluluk Dönem Filtresi (students.term_id + bursluluk_applications kapsamı)
// =========================================================================
$runSection(11, 'Bursluluk Dönem Filtresi', function (): array {
    $errors = [];

    // --- where(): kolon yokken filtre YOK (migrasyon öncesi uyumluluk) ---
    BurslulukTerm::resetCache();
    $pdo = new FakeSchemaPDO();
    $pdo->tables = ['students', 'interviews'];
    [$sql, $par] = BurslulukTerm::where($pdo, 5, 's');
    if ($sql !== '' || $par !== [] || BurslulukTerm::active($pdo, 5)) {
        $errors[] = 'Kolon yokken where() boş dönmeli ve active() false olmalı.';
    }

    // --- migrasyon sonrası: filtre + alias + dönem yoksa filtre yok ---
    $pdo->columns['students'] = true;
    BurslulukTerm::resetCache();
    [$sql, $par] = BurslulukTerm::where($pdo, 7, 's');
    if ($sql !== ' AND s.term_id = ?' || $par !== [7]) {
        $errors[] = "where(alias=s): ' AND s.term_id = ?' + [7] beklenirdi, gelen: '{$sql}'.";
    }
    [$sql] = BurslulukTerm::where($pdo, 7);
    if ($sql !== ' AND term_id = ?') {
        $errors[] = "where() aliassız ' AND term_id = ?' dönmeli.";
    }
    [$sql] = BurslulukTerm::where($pdo, null, 's');
    if ($sql !== '') {
        $errors[] = 'Dönem yokken (null) filtre uygulanmamalı (asla term_id = 0 değil).';
    }
    [$sql] = BurslulukTerm::where($pdo, 7, 's; DROP TABLE x');
    if ($sql !== '') {
        $errors[] = 'Geçersiz alias reddedilmeli (SQL enjeksiyon koruması).';
    }
    if (BurslulukTerm::stampValue($pdo, 7) !== 7 || BurslulukTerm::stampValue($pdo, null) !== null) {
        $errors[] = 'stampValue(): kolon varsa dönem id, dönem yoksa null dönmeli.';
    }
    BurslulukTerm::resetCache();
    $noCol = new FakeSchemaPDO();
    $noCol->tables = ['students'];
    if (BurslulukTerm::stampValue($noCol, 7) !== null) {
        $errors[] = 'stampValue(): kolon yokken null dönmeli (INSERT eski şemada çalışmalı).';
    }

    // --- apply(): kolon+index ekler, ilk görüşme tarihine göre döneme bağlar, tekrar çalıştırılabilir ---
    BurslulukTerm::resetCache();
    $bursDb = new FakeSchemaPDO();
    $bursDb->tables = ['students', 'interviews'];
    $mainDb = new FakeSchemaPDO();
    $mainDb->termForDay = ['2026-04-18' => 4, '2027-02-20' => 5];
    $bursDb->backfillRows = [
        ['student_id' => 1, 'first_contact' => '2026-04-18 10:00:00'],
        ['student_id' => 2, 'first_contact' => '2026-04-18 15:30:00'],
        ['student_id' => 3, 'first_contact' => '2027-02-20 09:00:00'],
        ['student_id' => 4, 'first_contact' => '2031-01-01 09:00:00'], // hiçbir dönemi kapsamıyor → NULL kalmalı
    ];
    $res = BurslulukTerm::apply($bursDb, $mainDb);
    if ($res['errors']) {
        $errors[] = 'apply() hata döndürdü: ' . implode(' | ', $res['errors']);
    }
    $ddl = implode(' ', $bursDb->ddl);
    if (!str_contains($ddl, 'ADD COLUMN term_id INT NULL') || !str_contains($ddl, 'ADD INDEX ' . BurslulukTerm::INDEX)) {
        $errors[] = 'apply(): students.term_id kolonu ve index eklenmeli.';
    }
    $updates = array_values(array_filter($bursDb->executed, static fn($e) => str_starts_with(ltrim($e[0]), 'UPDATE students SET term_id')));
    if (count($updates) !== 2) {
        $errors[] = 'apply(): iki farklı dönem için iki toplu UPDATE beklenirdi, gelen: ' . count($updates);
    } else {
        foreach ($updates as $u) {
            if (!str_contains($u[0], 'term_id IS NULL')) {
                $errors[] = 'apply(): backfill yalnızca term_id IS NULL satırlara dokunmalı.';
            }
        }
        if ($updates[0][1] !== [4, 1, 2] || $updates[1][1] !== [5, 3]) {
            $errors[] = 'apply(): öğrenciler ilk görüşme tarihini kapsayan döneme gruplanmalı: ' . json_encode([$updates[0][1], $updates[1][1]]);
        }
    }
    $ddlBefore = count($bursDb->ddl);
    BurslulukTerm::resetCache();
    BurslulukTerm::apply($bursDb, $mainDb);
    if (count($bursDb->ddl) !== $ddlBefore) {
        $errors[] = 'apply() ikinci çalıştırmada DDL üretmemeli (idempotent).';
    }
    if (!BurslulukTerm::isApplied(BurslulukTerm::inspect($bursDb))) {
        $errors[] = 'apply() sonrası inspect() uygulanmış görünmeli.';
    }

    // students tablosu yoksa hata dönmeli
    BurslulukTerm::resetCache();
    $empty = new FakeSchemaPDO();
    $empty->tables = [];
    if (!BurslulukTerm::apply($empty, $mainDb)['errors']) {
        $errors[] = 'students tablosu yokken apply() hata raporlamalı.';
    }
    BurslulukTerm::resetCache();

    // --- Controller bağlantıları ---
    $ctl = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/BurslulukController.php');
    $needles = [
        'termWhere(' => 'students sorgularında dönem filtresi',
        'appTermWhere(' => 'bursluluk_applications sorgularında dönem filtresi',
        'BurslulukTerm::stampValue(' => 'Excel içe aktarma term_id damgası',
        'function assignUnassignedTerm' => 'dönemsiz kayıtları atama ucu',
        'BURSLULUK_TERM_ASSIGN' => 'atama denetim kaydı',
    ];
    foreach ($needles as $needle => $what) {
        if (!str_contains($ctl, $needle)) {
            $errors[] = "BurslulukController: {$what} ('{$needle}') eksik.";
        }
    }
    // Ham (filtresiz) listeleme sorguları kalmamalı
    foreach (['SELECT COUNT(*) FROM students")', 'SELECT DISTINCT sinif FROM students ORDER BY', 'FROM students GROUP BY sinif'] as $raw) {
        if (str_contains($ctl, $raw)) {
            $errors[] = "BurslulukController: dönem filtresiz ham sorgu kalmış: {$raw}";
        }
    }
    $assign = substr($ctl, (int) strpos($ctl, 'function assignUnassignedTerm'), 1800);
    if (!str_contains($assign, 'CSRF::verifyOrFail()') || !str_contains($assign, 'ADMIN_ROLES')) {
        $errors[] = 'assignUnassignedTerm: CSRF ve yönetici yetkisi zorunlu.';
    }
    $routes = (string) file_get_contents(APP_ROOT . '/config/routes.php');
    if (!preg_match("#Router::post\('/panel/bursluluk/donemsiz-ata',\s+'BurslulukController@assignUnassignedTerm',\s+\\\$bursAdmin\)#", $routes)) {
        $errors[] = "POST /panel/bursluluk/donemsiz-ata rotası \$bursAdmin ile tanımlı olmalı.";
    }
    $sa = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/SuperAdminController.php');
    foreach (["'bursluluk_students_term'", 'applyBurslulukStudentsTermMigration'] as $needle) {
        if (!str_contains($sa, $needle)) {
            $errors[] = "SuperAdminController: '{$needle}' bağlantısı eksik.";
        }
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/panel/index.php'), 'core/BurslulukTerm.php')) {
        $errors[] = 'panel/index.php BurslulukTerm.php dosyasını yüklemeli.';
    }

    // Seans kartı etiketi iki satıra bölünmeli
    $apps = (string) file_get_contents(APP_ROOT . '/app/panel/views/bursluluk/applications.php');
    if (!str_contains($apps, '$snLine2')) {
        $errors[] = 'applications.php: seans kartı etiketi 2 satıra bölünmeli ($snLine1/$snLine2).';
    }

    return ['errors' => $errors, 'note' => 'students.term_id migrasyonu + filtre yardımcıları + başvuru kapsamı + atama ucu doğrulandı'];
});

// =========================================================================
// 12. Bursluluk Halka Açık Başvuru Güvenliği & Yazdırma Şablonları
// =========================================================================
$runSection(12, 'Bursluluk Başvuru Doğrulama & Yazdırma', function (): array {
    $errors = [];

    // --- Telefon doğrulaması (veli VEYA öğrenci telefonu, biçimden bağımsız) ---
    $app = ['veli_telefon' => '0553 827 51 07', 'ogrenci_telefon' => '0532 111 22 33'];
    $cases = [
        ['05538275107', true], ['0553 827 51 07', true], ['553 827 51 07', true], ['+90 553 827 51 07', true],
        ['0532-111-22-33', true],
        ['05550000000', false], ['', false], ['123', false], ['05538275108', false],
    ];
    foreach ($cases as [$in, $want]) {
        if (BurslulukPublicModel::phoneMatches($app, $in) !== $want) {
            $errors[] = "phoneMatches('{$in}') " . ($want ? 'true' : 'false') . ' olmalı.';
        }
    }
    if (BurslulukPublicModel::phoneMatches(['veli_telefon' => '', 'ogrenci_telefon' => null], '05538275107')) {
        $errors[] = 'Kayıtlı telefon boşken eşleşme sayılmamalı.';
    }

    $model = (string) file_get_contents(APP_ROOT . '/app/models/BurslulukPublicModel.php');
    if (!str_contains($model, "1, 'onaylandi', ?)")) {
        $errors[] = "createApplication: yeni online başvuru otomatik 'onaylandi' olmalı.";
    }
    if (str_contains($model, "1, 'yeni', ?)")) {
        $errors[] = "createApplication hâlâ 'yeni' durumuyla kayıt açıyor.";
    }

    $home = (string) file_get_contents(APP_ROOT . '/app/controllers/HomeController.php');
    if (!str_contains($home, 'lookupVerified($lookupQuery, $lookupPhone)') || str_contains($home, '$model->lookup($lookupQuery)')) {
        $errors[] = 'HomeController: sorgulama telefonla doğrulamalı lookupVerified() kullanmalı (doğrulamasız lookup() kalmamalı).';
    }
    if (!str_contains($home, 'bursluluk_lookup_fail')) {
        $errors[] = 'HomeController: hatalı doğrulama denemeleri sınırlanmalı (bursluluk_lookup_fail).';
    }
    if (substr_count($home, 'BurslulukPublicModel::phoneMatches(') < 2) {
        $errors[] = 'HomeController: aynı TC ile mükerrer başvuruda kart erişimi telefon doğrulaması istemeli.';
    }

    $view = (string) file_get_contents(APP_ROOT . '/app/views/bursluluk.php');
    foreach ([
        '(Yoksa Veli Telefonu yazınız)' => 'öğrenci telefonu notu',
        'name="lookup_phone"'           => 'sorgulamada doğrulama telefonu alanı',
    ] as $needle => $what) {
        if (!str_contains($view, $needle)) {
            $errors[] = "app/views/bursluluk.php: {$what} eksik.";
        }
    }
    if (substr_count($view, '$btbSeansHtml((string)') < 2) {
        $errors[] = 'app/views/bursluluk.php: hem başvuru hem seans değiştirme kartları 2 satırlı etiket kullanmalı.';
    }

    // Seans etiketi bölme düzenli ifadesi (panel ile aynı)
    $split = static function (string $l): array {
        return preg_match('/^(.*?)[\s—–-]*(\d{1,2}:\d{2}.*)$/u', $l, $m) && trim($m[1]) !== '' ? [trim($m[1]), trim($m[2])] : [$l, ''];
    };
    if ($split('20 Şubat 2027 Cumartesi — 10:00 (1. Seans)') !== ['20 Şubat 2027 Cumartesi', '10:00 (1. Seans)']) {
        $errors[] = 'Seans etiketi gün / saat olarak iki satıra bölünmeli.';
    }

    // --- Panel: üst sekme çubuğu kaldırıldı, yazdırma şablonları ---
    $sub = (string) file_get_contents(APP_ROOT . '/app/panel/views/bursluluk/_subnav.php');
    if (str_contains($sub, 'burs-subnav-link')) {
        $errors[] = '_subnav.php: sol sidebar varken üst sekme çubuğu tekrar edilmemeli.';
    }
    $js = APP_ROOT . '/assets/panel/js/bursluluk-print.js';
    if (!is_file($js) || !str_contains((string) file_get_contents($js), 'window.bursPrintTable')) {
        $errors[] = 'assets/panel/js/bursluluk-print.js (bursPrint / bursPrintTable) eksik.';
    }
    foreach (['applications.php' => 'bursPrintApplications', 'room_print.php' => 'bursPrintRoom', 'index.php' => 'bursPrintTable', 'reports.php' => 'bursPrintTable'] as $f => $needle) {
        $src = (string) file_get_contents(APP_ROOT . '/app/panel/views/bursluluk/' . $f);
        if (!str_contains($src, $needle)) {
            $errors[] = "bursluluk/{$f}: Excel tarzı yazdırma ({$needle}) bağlı değil.";
        }
        if (in_array($f, ['applications.php', 'room_print.php'], true) && str_contains($src, 'window.print()')) {
            $errors[] = "bursluluk/{$f}: tüm sayfayı basan window.print() kalmamalı (bildirimler çıktıya girer).";
        }
    }

    return ['errors' => $errors, 'note' => 'telefon doğrulama + otomatik onay + 2 satır seans + sekme kaldırma + yazdırma şablonları doğrulandı'];
});

$runSection(13, 'Bursluluk Kurum İçi Öğrenci Atama', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/BurslulukInternal.php';

    // --- Sınıf normalizasyonu ---
    foreach ([
        '8' => '8.SINIF', '8. Sınıf' => '8.SINIF', '9.SINIF' => '9.SINIF', '10' => '10.SINIF',
        '11 Sayısal' => '11SAY', '11SAY' => '11SAY', '11. Sınıf SAY' => '11SAY', '11TM' => '11TM', '11 Eşit Ağırlık' => '11TM', '11 EA' => '11TM',
    ] as $in => $exp) {
        $got = BurslulukInternal::normalizeSinif((string) $in);
        if ($got !== $exp) {
            $errors[] = "normalizeSinif('{$in}') = " . var_export($got, true) . " (beklenen {$exp})";
        }
    }
    foreach (['11', '7', '12', '12. Sınıf', '12SAY1', '13', '', 'abc'] as $bad) {
        if (BurslulukInternal::normalizeSinif($bad) !== null) {
            $errors[] = "normalizeSinif('{$bad}') null dönmeli (11. sınıfta alan belirtilmeli, 12. sınıf bursluluğa girmez).";
        }
    }

    // --- Başlık eşleme ---
    foreach ([
        'Ad Soyad' => 'ad_soyad', 'ÖĞRENCİ ADI SOYADI' => 'ad_soyad', 'TC Kimlik No' => 'tc_no', 'T.C.' => 'tc_no', 'Sınıf' => 'sinif', 'Şube' => 'sube',
        'Okul' => 'okul_adi', 'Öğrenci Telefon' => 'ogrenci_telefon', 'Veli Ad Soyad' => 'veli_ad_soyad', 'Veli Telefonu' => 'veli_telefon', 'Veli Cep' => 'veli_telefon',
    ] as $h => $f) {
        if (BurslulukInternal::fieldForHeader($h) !== $f) {
            $errors[] = "fieldForHeader('{$h}') = " . var_export(BurslulukInternal::fieldForHeader($h), true) . " (beklenen {$f})";
        }
    }

    // --- Şablon .xlsx dosyası geri okunabilmeli ve geçerli satırları üretmeli ---
    $tplFile = tempnam(sys_get_temp_dir(), 'bit');
    file_put_contents($tplFile, BurslulukInternal::templateXlsx());
    $parsed = BurslulukInternal::parseRows(BurslulukInternal::readXlsxFirstSheet($tplFile));
    @unlink($tplFile);
    if (count($parsed['records']) !== 2 || !empty($parsed['errors'])) {
        $errors[] = 'Şablon .xlsx 2 geçerli kayıt üretmeli: ' . json_encode($parsed['errors'], JSON_UNESCAPED_UNICODE);
    } else {
        $r0 = $parsed['records'][0];
        if ($r0['sinif'] !== '11SAY' || $r0['sube'] !== '11SAY1' || $r0['ogrenci_telefon'] !== '5321112233') {
            $errors[] = 'Şablon ilk kayıt alanları yanlış normalize edildi: ' . json_encode($r0, JSON_UNESCAPED_UNICODE);
        }
        if ($parsed['records'][1]['okul_adi'] !== BurslulukInternal::DEFAULT_SCHOOL) {
            $errors[] = 'Okul boşsa varsayılan okul adı yazılmalı.';
        }
    }

    // --- Hatalı satırlar atlanır, tekrar eden TC bildirilir, boş satır sayılmaz ---
    $rows = [
        ['Başlık satırından önceki not'],
        ['Ad Soyad', 'TC', 'Sınıf', 'Şube', 'Veli Tel'],
        ['Ali Veli', '10000000146', '9', '9A', '0532 000 00 01'],
        ['Kısa', '10000000146', '9', '', ''],              // ad < 3 ... "Kısa" 4 harf; TC tekrar
        ['Ayşe Kaya', '12345', '9', '', '05320000002'],    // geçersiz TC
        ['Can Er', '11111111110', '11', '', '05320000003'], // 11. sınıf alan yok
        ['Zeynep Ak', '10000000146', '12', '', '05320000005'], // 12. sınıf bursluluğa girmez
        ['Deniz Su', '12345678950', '10', '', ''],          // telefon yok
        ['', '', '', '', ''],
        ['Efe Dağ', '12345678950', '10', '10B', '5320000004'], // telefon 10 haneli (Excel baştaki 0'ı atar)
    ];
    $p = BurslulukInternal::parseRows($rows);
    if (count($p['records']) !== 2) {
        $errors[] = 'parseRows 2 geçerli kayıt üretmeli, üretilen: ' . count($p['records']) . ' / ' . json_encode($p['errors'], JSON_UNESCAPED_UNICODE);
    }
    if (count($p['errors']) !== 5 || $p['skipped'] !== 1) {
        $errors[] = 'parseRows 5 hata ve 1 boş satır bildirmeli, bildirilen: ' . count($p['errors']) . ' hata / ' . $p['skipped'] . ' boş. ' . json_encode($p['errors'], JSON_UNESCAPED_UNICODE);
    }
    if (($p['records'][1]['veli_telefon'] ?? '') !== '5320000004') {
        $errors[] = 'Telefon 0 olmadan 10 rakam (5320000004) saklanmalı (v36).';
    }
    $none = BurslulukInternal::parseRows([['Foo', 'Bar'], ['1', '2']]);
    if (!empty($none['records']) || empty($none['errors'])) {
        $errors[] = 'Başlıksız dosya hata vermeli.';
    }

    // --- Gerçek bir .xlsx (sharedStrings + sayısal hücre) okunabilmeli ---
    if (class_exists('ZipArchive')) {
        $tmp = tempnam(sys_get_temp_dir(), 'bix');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sayfa1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="x" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Ad Soyad</t></si><si><t>TC Kimlik No</t></si><si><t>Sınıf</t></si><si><t>Veli Telefon</t></si><si><t>Mert Aslan</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c></row>'
            . '<row r="2"><c r="A2" t="s"><v>4</v></c><c r="B2"><v>10000000146</v></c><c r="C2"><v>10</v></c><c r="D2"><v>5321112233</v></c></row>'
            . '</sheetData></worksheet>');
        $zip->close();
        try {
            $x = BurslulukInternal::parseRows(BurslulukInternal::readXlsxFirstSheet($tmp));
            if (count($x['records']) !== 1 || $x['records'][0]['ad_soyad'] !== 'MERT ASLAN' || $x['records'][0]['sinif'] !== '10.SINIF' || $x['records'][0]['veli_telefon'] !== '5321112233') {
                $errors[] = '.xlsx okuma/aktarım beklenen kaydı üretmedi: ' . json_encode($x, JSON_UNESCAPED_UNICODE);
            }
        } catch (Throwable $e) {
            $errors[] = '.xlsx okuma hatası: ' . $e->getMessage();
        }
        @unlink($tmp);
    }

    // --- Rastgele & dengeli dağıtım ---
    $seansA = 'Cumartesi 10:00'; $seansB = 'Cumartesi 14:00'; $seansC = 'Pazar 10:00';
    for ($t = 0; $t < 30; $t++) {
        $ids  = range(1, 23);
        $plan = BurslulukInternal::distribute($ids, [$seansA => 0, $seansB => 10, $seansC => 4]);
        if (count($plan) !== 23 || array_keys($plan) !== array_keys($plan) || array_diff($ids, array_keys($plan)) !== []) {
            $errors[] = 'distribute her öğrenciyi tam bir kez atamalı.';
            break;
        }
        $final = [$seansA => 0, $seansB => 10, $seansC => 4];
        foreach ($plan as $sn) {
            if (!isset($final[$sn])) {
                $errors[] = "distribute seçili olmayan seansa atadı: {$sn}";
                break 2;
            }
            $final[$sn]++;
        }
        // 23 kişi: en boş seanslar önce dolar → son durum 12/12/13 (en fazla 1 fark)
        if (max($final) - min($final) > 1) {
            $errors[] = 'distribute dengeli olmalı (en dolu-en boş farkı ≤ 1): ' . json_encode($final);
            break;
        }
    }
    if (BurslulukInternal::distribute([], [$seansA => 0]) !== [] || BurslulukInternal::distribute([1, 2], []) !== []) {
        $errors[] = 'distribute boş girdide boş dönmeli.';
    }
    $orders = [];
    for ($t = 0; $t < 40; $t++) {
        $orders[json_encode(BurslulukInternal::distribute(range(1, 8), [$seansA => 0, $seansB => 0]))] = true;
    }
    if (count($orders) < 2) {
        $errors[] = 'distribute rastgele olmalı (40 denemede hep aynı dağılım).';
    }

    // --- has(): kolon denetimi ---
    $mk = static function (array $cols): \PDO {
        return new class($cols) extends \PDO {
            public function __construct(private array $cols) {}
            public function query(string $q, ?int $m = null, mixed ...$a): \PDOStatement|false
            {
                $st = new class extends \PDOStatement {
                    public array $cols = [];
                    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->cols; }
                };
                $st->cols = $this->cols;
                return $st;
            }
        };
    };
    BurslulukInternal::resetCache();
    if (BurslulukInternal::has($mk(['id', 'seans']))) {
        $errors[] = 'has(): kolonlar yokken false dönmeli.';
    }
    BurslulukInternal::resetCache();
    if (!BurslulukInternal::has($mk(['id', 'is_internal', 'sube']))) {
        $errors[] = 'has(): kolonlar varken true dönmeli.';
    }
    BurslulukInternal::resetCache();

    // --- Halka açık mesajlar ---
    if (!str_contains(BurslulukInternal::PENDING_NOTICE, 'Bilge Tercih öğrencisi olduğunuz için kaydınız zaten var')
        || !str_contains(BurslulukInternal::PENDING_NOTICE, 'giriş kartınızı alabilirsiniz')) {
        $errors[] = 'PENDING_NOTICE metni istenen bilgilendirmeyi içermeli.';
    }

    // --- Rotalar, menü, migrasyon, güvenlik (statik denetim) ---
    $routes = (string) file_get_contents(APP_ROOT . '/config/routes.php');
    foreach (['kurum-ogrencileri\'', 'kurum-ogrencileri/ekle', 'kurum-ogrencileri/excel-yukle', 'kurum-ogrencileri/sablon', 'kurum-ogrencileri/seans-ata', 'kurum-ogrencileri/{id}/guncelle', 'kurum-ogrencileri/{id}/sil'] as $needle) {
        if (!str_contains($routes, $needle)) {
            $errors[] = "routes.php: {$needle} rotası eksik.";
        }
    }
    $adminUrls = [];
    foreach (get_navigation('admin') as $sec) {
        foreach ($sec['items'] ?? [] as $it) {
            $adminUrls[] = $it['url'] ?? '';
        }
    }
    if (!in_array('/panel/bursluluk/kurum-ogrencileri', $adminUrls, true)) {
        $errors[] = "get_navigation('admin') sidebar'ında Kurum İçi Öğrenci sayfası yok.";
    }
    $navSrc13 = (string) file_get_contents(APP_ROOT . '/config/navigation.php');
    if (!preg_match("~'yonetici'\s*=>.*?'/panel/bursluluk/kurum-ogrencileri'[^\]]*'perm'\s*=>\s*'bursluluk_update'~s", $navSrc13)) {
        $errors[] = "navigation.php yonetici sidebar'ında Kurum İçi Öğrenci sayfası (bursluluk_update ile) yok.";
    }

    $ctl = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/BurslulukController.php');
    foreach (['internalStore', 'internalUpdate', 'internalDelete', 'internalImport', 'internalAssign'] as $fn) {
        if (!preg_match('/function ' . $fn . '\(.*?\n    \}\n/s', $ctl, $m) || !str_contains($m[0], 'CSRF::verifyOrFail()') || !str_contains($m[0], 'requireBursPermission(')) {
            $errors[] = "BurslulukController::{$fn}: CSRF ve yetki denetimi zorunlu.";
        }
    }
    if (str_contains($ctl, '12.SINIF') || isset(BurslulukInternal::SINIFLAR['12.SINIF'])) {
        $errors[] = '12. sınıflar bursluluğa girmez: 12.SINIF hiçbir sınıf listesinde olmamalı.';
    }
    if (str_contains($ctl, 'parseCsv') || str_contains($ctl, 'templateCsv') || !str_contains($ctl, 'templateXlsx')) {
        $errors[] = 'Kurum öğrencisi aktarımı yalnızca .xlsx olmalı (CSV yok, şablon .xlsx).';
    }
    if (!str_contains($home_src = (string) file_get_contents(APP_ROOT . '/app/controllers/HomeController.php'), 'BurslulukInternal::EXISTS_NOTICE') || substr_count($home_src, 'BurslulukInternal::EXISTS_NOTICE') < 2) {
        $errors[] = 'HomeController: telefon eşleşmese de kurum öğrencisine "kaydınız zaten var" uyarısı hem başvuruda hem sorgulamada gösterilmeli.';
    }

    $sa = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/SuperAdminController.php');
    foreach (["'bursluluk_internal'", 'applyBurslulukInternalMigration', 'is_internal', 'idx_ba_internal'] as $needle) {
        if (!str_contains($sa, $needle)) {
            $errors[] = "SuperAdminController: {$needle} eksik (migrasyon kartı).";
        }
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/panel/index.php'), 'core/BurslulukInternal.php')) {
        $errors[] = 'panel/index.php BurslulukInternal.php dosyasını yüklemeli.';
    }

    $home = (string) file_get_contents(APP_ROOT . '/app/controllers/HomeController.php');
    foreach (['findInternalApplicant', 'BurslulukInternal::FIXED_NOTICE', 'core/BurslulukInternal.php'] as $needle) {
        if (!str_contains($home, $needle)) {
            $errors[] = "HomeController: kurum öğrencisi akışı ({$needle}) eksik.";
        }
    }
    $pubView = (string) file_get_contents(APP_ROOT . '/app/views/bursluluk.php');
    if (!str_contains($pubView, 'BurslulukInternal::PENDING_NOTICE') || !str_contains($pubView, '!$isInternal && $canApply')) {
        $errors[] = 'app/views/bursluluk.php: kurum öğrencisi için bilgilendirme kartı ve seans değiştirme engeli eksik.';
    }

    // --- Migrasyon Merkezi: yalnızca bekleyenler; uygulananlar ayrı ekranda ---
    $saCtl = $sa;
    if (!str_contains($saCtl, 'function appliedMigrations') || !str_contains($saCtl, "'cards'             => \$pending")) {
        $errors[] = 'SuperAdminController: Migrasyon Merkezi yalnızca bekleyen kartları, appliedMigrations ise uygulananları göstermeli.';
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/config/routes.php'), '/panel/super-admin/migrasyon/uygulanan')) {
        $errors[] = 'routes.php: /panel/super-admin/migrasyon/uygulanan rotası eksik.';
    }
    foreach (['migrations_applied', '_migration_card'] as $v) {
        if (!is_file(APP_ROOT . '/app/panel/views/super_admin/' . $v . '.php')) {
            $errors[] = "super_admin/{$v}.php eksik.";
        }
    }

    // --- Üst dönem rozeti yalnızca aktif olmayan dönemde ---
    $sub = (string) file_get_contents(APP_ROOT . '/app/panel/views/bursluluk/_subnav.php');
    if (!str_contains($sub, '&& !$bTermIsActive')) {
        $errors[] = '_subnav.php: dönem rozeti aktif dönem seçiliyken gizlenmeli.';
    }
    if (substr_count($ctl, "'burs_term_is_active'") < 2) {
        $errors[] = 'BurslulukController: termViewData ve appTermViewData burs_term_is_active vermeli.';
    }

    return ['errors' => $errors, 'note' => 'sınıf/başlık eşleme + XLSX aktarım/şablon + dengeli rastgele dağıtım + rota/menü/migrasyon/CSRF + halka açık akış doğrulandı'];
});

// =========================================================================
// 14. Roller, Yetkiler & Kullanıcılar (v14): Kurucu birleşimi, özel rol ailesi, oturum güvenliği
// =========================================================================
$runSection(14, 'Roller, Yetkiler & Kullanıcılar (v14)', function (): array {
    $errors = [];
    $read = static fn(string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);

    if (!class_exists('Auth', false)) {
        require_once APP_ROOT . '/core/Auth.php';
    }
    if (!class_exists('RoleMiddleware', false)) {
        require_once APP_ROOT . '/middleware/RoleMiddleware.php';
        require_once APP_ROOT . '/middleware/AuthMiddleware.php';
    }
    $origSession = $_SESSION ?? null;
    $fresh = static fn(array $a): array => ['auth' => $a + ['checked_at' => time(), 'id' => 5]];

    // 14.1 Rol ailesi: özel rol base_role üzerinden rol kapısından geçer; admin'e asla
    $_SESSION = $fresh(['role_name' => 'sube_muduru', 'base_role' => 'yonetici']);
    if (!Auth::hasRole(['admin', 'yonetici']) || Auth::hasRole('admin') || Auth::hasRole('muhasebe')) {
        $errors[] = 'Auth::hasRole(): özel rol base_role ailesi (yonetici) eşleşmeli, başka role/admin\'e eşleşmemeli.';
    }
    if (!Auth::isCustomRole()) {
        $errors[] = 'Auth::isCustomRole(): sistem dışı rol özel sayılmalı.';
    }
    $_SESSION = $fresh(['role_name' => 'hileli', 'base_role' => 'admin']);
    if (Auth::hasRole('admin')) {
        $errors[] = 'Auth::hasRole(): base_role=admin ailesi ASLA admin sayılmamalı (yetki yükseltme).';
    }

    // 14.2 Süper Admin her şeyde yetkili (kişisel öğrenci/veli işlemleri hariç)
    $_SESSION = $fresh(['role_name' => 'admin', 'base_role' => '']);
    if (!Auth::roleGate(['kurucu']) || !Auth::roleGate(['yonetici', 'muhasebe']) || Auth::roleGate(['ogrenci'])) {
        $errors[] = 'Auth::roleGate(): admin tüm personel kapılarından geçmeli, yalnızca ogrenci/veli kapısından geçmemeli.';
    }
    $_SESSION = $fresh(['role_name' => 'kurucu', 'base_role' => '']);
    if (Auth::isCustomRole() || !Auth::roleGate(['kurucu']) || Auth::roleGate(['admin'])) {
        $errors[] = 'Auth::roleGate(): kurucu sistem rolüdür; yalnızca kendi kapısından geçmeli.';
    }
    foreach (['ortak'] as $gone) {
        if (in_array($gone, Auth::SYSTEM_ROLES, true)) {
            $errors[] = "Auth::SYSTEM_ROLES içinde '{$gone}' kalmamalı (Ortak → Kurucu birleşti).";
        }
    }

    // 14.3 Özel rol modül kapısı (yalnızca özel roller için; sistem rolleri etkilenmez)
    $ref = new ReflectionMethod('RoleMiddleware', 'modulePermission');
    $ref->setAccessible(true);
    $cases = ['/panel/bursluluk/ara' => 'bursluluk_read', '/panel/sms/gonder' => 'sms_send', '/panel/sms/loglar' => 'sms_read',
              '/panel/kurucu/gelir-gider' => 'finance_read', '/panel/maaslar' => 'salaries_read', '/panel/taksitler' => 'finance_read',
              '/panel/ogrenciler' => 'students_read'];
    foreach ($cases as $path => $expected) {
        $got = $ref->invoke(null, $path);
        if ($got !== $expected) {
            $errors[] = "RoleMiddleware::modulePermission('{$path}') => " . var_export($got, true) . ', beklenen ' . var_export($expected, true);
        }
    }

    if ($origSession === null) { unset($_SESSION); } else { $_SESSION = $origSession; }

    // 14.4 Rotalar: Ortak kalktı, Kurucu route'ları, yetki atama yalnızca admin, eski adresler 301
    $routes = $read('config/routes.php');
    if (preg_match("/role:[^']*\bortak\b/", $routes)) {
        $errors[] = "routes.php: 'ortak' rolü route listelerinde kalmamalı.";
    }
    foreach (["'/panel/kurucu'", "'/panel/kurucu/gelir-gider'", "'/panel/kurucu/istatistikler'", "'KurucuController@legacyRedirect'",
              "'/panel/super-admin/kullanicilar'", "'/panel/super-admin/roller'", "'/panel/super-admin/loglar'", "'/panel/super-admin/ayarlar'",
              "'/panel/super-admin/rol/{id}/sil'", "'LegacyController@adminRedirect'"] as $needle) {
        if (!str_contains($routes, $needle)) {
            $errors[] = "routes.php: {$needle} eksik.";
        }
    }
    foreach (['/panel/super-admin/kullanici/{id}/yetkiler', '/panel/super-admin/rol/{id}/yetkiler'] as $permRoute) {
        if (!preg_match('#' . preg_quote($permRoute, '#') . "'[^\n]*\['auth', 'role:admin'\]#", $routes)) {
            $errors[] = "routes.php: {$permRoute} yalnızca Süper Admin'e (role:admin) açık olmalı.";
        }
    }
    foreach (['KurucuController', 'LegacyController', 'AdminController', 'SuperAdminController'] as $c) {
        if (!is_file(APP_ROOT . "/app/panel/controllers/{$c}.php")) {
            $errors[] = "{$c}.php eksik.";
        }
    }
    if (is_file(APP_ROOT . '/app/panel/controllers/OrtakController.php') || is_dir(APP_ROOT . '/app/panel/views/ortak')) {
        $errors[] = 'OrtakController / views/ortak kalmamalı (KurucuController / views/kurucu).';
    }

    // 14.5 Kod tabanında 'ortak' rol adı kalmamalı
    foreach (['app/panel/controllers', 'config', 'core', 'middleware'] as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT . '/' . $dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() !== 'php') continue;
            $src = (string) file_get_contents($f->getPathname());
            $rel = str_replace(APP_ROOT . '/', '', $f->getPathname());
            // Yalnızca birleştirme migrasyonu ve eski adres yönlendirmesi 'ortak' adını anabilir
            if (in_array($rel, ['app/panel/controllers/SuperAdminController.php', 'app/panel/controllers/KurucuController.php', 'app/panel/controllers/AdminController.php', 'config/routes.php', 'config/navigation.php', 'core/Portal.php', 'core/Auth.php'], true)) continue;
            if (preg_match("/'ortak'/", $src)) {
                $errors[] = "{$rel}: 'ortak' rol adı kalmamalı (kurucu kullanın).";
            }
        }
    }

    // 14.6 Migrasyonlar: birleştirme + oturum güvenliği; portal migrasyonu özel rolleri ezmez
    $sa = $read('app/panel/controllers/SuperAdminController.php');
    foreach (["'auth_hardening'", "'merge_ortak_kurucu'", "'clear_user_exceptions'", 'function applyAuthHardeningMigration', 'function applyMergeOrtakKurucuMigration', 'function applyClearUserExceptionsMigration', '$exApplied = ($exTotal === 0);',
              'INSERT IGNORE INTO role_permissions', "name IN ('admin','ogretmen','ogrenci','veli','yonetici','muhasebe','kurucu','rehberlik','ortak')"] as $needle) {
        if (!str_contains($sa, $needle)) {
            $errors[] = "SuperAdminController: {$needle} eksik.";
        }
    }

    // 14.7 Kullanıcı yönetimi güvenliği
    $adm = $read('app/panel/controllers/AdminController.php');
    foreach (['validateUserInput', 'otherActiveAdmins', 'Auth::revokeUserSessions', 'son aktif Süper Admin', "in_array(\$f['status'], ['active', 'passive', 'suspended'], true)",
              'expires_at', 'function updateRole', 'function deleteRole'] as $needle) {
        if (!str_contains($adm, $needle)) {
            $errors[] = "AdminController: {$needle} eksik.";
        }
    }
    if (preg_match('/requireRole\(\[.admin., .yonetici.\]\)/', $adm)) {
        $errors[] = 'AdminController: yetki/rol atama uçlarında yonetici bulunmamalı (yalnızca Süper Admin).';
    }
    $auth = $read('core/Auth.php');
    foreach (['revalidateSession', 'revokeUserSessions', 'session_version', 'auth_sessions', 'roleGate'] as $needle) {
        if (!str_contains($auth, $needle)) {
            $errors[] = "Auth.php: {$needle} eksik.";
        }
    }
    if (!str_contains($read('middleware/AuthMiddleware.php'), '/panel/sifre-degistir')) {
        $errors[] = 'AuthMiddleware: zorunlu şifre değişimi denetimi eksik.';
    }
    if (preg_match('/role_id\s+IN\s*\(3,\s*4,\s*5,\s*6\)/', $read('app/panel/controllers/SalaryController.php'))) {
        $errors[] = 'SalaryController: sabit role_id listesi kalmamalı.';
    }

    // 14.8 Genel ↔ Süper Admin birleşimi: tek menü bölümü, eski sayfalar kalktı
    foreach (['admin/dashboard', 'admin/logs', 'admin/passive_users'] as $gone) {
        if (is_file(APP_ROOT . "/app/panel/views/{$gone}.php")) {
            $errors[] = "app/panel/views/{$gone}.php kalkmalı (Kontrol Kulesi / Loglar & Denetim / Kullanıcılar'da birleşti).";
        }
    }
    $nav = get_navigation('admin');
    $secs = array_column($nav, 'section');
    if (in_array('Genel', $secs, true) || in_array('Kullanıcı & Erişim', $secs, true) || !in_array('Sistem', $secs, true)) {
        $errors[] = "admin navigasyonu: 'Genel' ve 'Kullanıcı & Erişim' bölümleri kalkmalı; tümü 'Sistem' altında olmalı (" . implode(', ', $secs) . ').';
    }
    $sistemItems = [];
    foreach ($nav as $sec) {
        if (($sec['section'] ?? '') === 'Sistem') {
            $sistemItems = array_column($sec['items'] ?? [], 'url');
            break;
        }
    }
    foreach (['/panel/super-admin/kullanicilar', '/panel/super-admin/roller', '/panel/super-admin/oturumlar'] as $reqUrl) {
        if (!in_array($reqUrl, $sistemItems, true)) {
            $errors[] = "admin 'Sistem' bölümü '{$reqUrl}' öğesini içermeli.";
        }
    }
    // v85: kurucu panosu finance_read ister; yetkileri açık görünüm için admin oturumu taklit edilir
    $sess14 = $_SESSION ?? null;
    $_SESSION = ['auth' => ['id' => 1, 'role_name' => 'admin', 'checked_at' => time()]];
    $kn = get_navigation('kurucu');
    $_SESSION = $sess14 ?? [];
    if (empty($kn) || strpos(json_encode($kn, JSON_UNESCAPED_SLASHES), '/panel/kurucu') === false) {
        $errors[] = 'kurucu navigasyonu /panel/kurucu bağlantılarını içermeli.';
    }

    return ['errors' => $errors, 'note' => 'Kurucu birleşimi + özel rol ailesi + admin bypass + oturum güvenliği + migrasyonlar + menü birleşimi doğrulandı'];
});

// =========================================================================
// 15. Aşama 1 Güvenlik & Mobil (v20) — bot koruması, PIN kilidi, mobil alt bar
// =========================================================================
$runSection(15, 'Bot Koruması, Masaüstü PIN Kilidi & Mobil Alt Bar (v20)', function (): array {
    $errors = [];
    $read = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);
    require_once APP_ROOT . '/app/panel/controllers/PinController.php';

    // 15.1 Matematik sorusu: üretim + doğrulama (DB gerektirmez)
    for ($i = 0; $i < 200; $i++) {
        $c = LoginGuard::newChallenge(1000);
        if (!preg_match('/^(\d) ([+−]) (\d)$/u', $c['question'], $m)) {
            $errors[] = 'LoginGuard::newChallenge biçimi hatalı: ' . $c['question'];
            break;
        }
        $expected = $m[2] === '+' ? (int) $m[1] + (int) $m[3] : (int) $m[1] - (int) $m[3];
        if ($expected !== $c['answer'] || $c['answer'] < 0 || $c['expires'] !== 1000 + LoginGuard::CHALLENGE_TTL) {
            $errors[] = 'LoginGuard::newChallenge cevabı/süresi hatalı: ' . json_encode($c, JSON_UNESCAPED_UNICODE);
            break;
        }
    }
    $ch = ['question' => '4 + 3', 'answer' => 7, 'expires' => 2000];
    if (!LoginGuard::checkAnswer($ch, '7', 1500) || !LoginGuard::checkAnswer($ch, ' 7 ', 1500)) {
        $errors[] = 'LoginGuard::checkAnswer doğru cevabı kabul etmeli.';
    }
    if (LoginGuard::checkAnswer($ch, '8', 1500) || LoginGuard::checkAnswer($ch, '', 1500)
        || LoginGuard::checkAnswer($ch, '7', 2001) || LoginGuard::checkAnswer(null, '7', 1500)
        || LoginGuard::checkAnswer($ch, '7abc', 1500)) {
        $errors[] = 'LoginGuard::checkAnswer yanlış/süresi dolmuş/boş cevabı reddetmeli.';
    }
    if (LoginGuard::identifierHash(' Ali ') !== LoginGuard::identifierHash('ali') || strlen(LoginGuard::identifierHash('x')) !== 64) {
        $errors[] = 'LoginGuard::identifierHash küçük harf + kırpılmış SHA-256 olmalı.';
    }

    // 15.2 Giriş akışı: soru şifreden önce, sayaç DB'de
    $authCtl = $read('app/panel/controllers/AuthController.php');
    $posQ = strpos($authCtl, 'LoginGuard::challengeRequired($ip, $identifier)');
    $posA = strpos($authCtl, 'Auth::attempt(');
    if ($posQ === false || $posA === false || $posQ > $posA || !str_contains($authCtl, 'verifyAndConsume')) {
        $errors[] = 'AuthController::login: matematik sorusu şifre denemesinden ÖNCE doğrulanmalı.';
    }
    $authSrc = $read('core/Auth.php');
    foreach (['LoginGuard::isBlocked', 'LoginGuard::recordFail', 'LoginGuard::clear', 'PinLock::onPasswordLogin', 'PinLock::onCookieLogin'] as $needle) {
        if (!str_contains($authSrc, $needle)) {
            $errors[] = "core/Auth.php içinde {$needle} çağrısı eksik.";
        }
    }
    $login = $read('app/panel/views/auth/login.php');
    foreach (['name="bt_check"', 'name="bt_touch"', '$question', '$info'] as $needle) {
        if (!str_contains($login, $needle)) {
            $errors[] = "auth/login.php içinde {$needle} eksik.";
        }
    }

    // 15.3 PIN yardımcıları
    if (!PinLock::isMobileUserAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148')
        || !PinLock::isMobileUserAgent('Mozilla/5.0 (Linux; Android 14; SM-S911B) Mobile Safari/537.36')
        || PinLock::isMobileUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0 Safari/537.36')) {
        $errors[] = 'PinLock::isMobileUserAgent telefon/masaüstü ayrımı hatalı.';
    }
    if (PinLock::isDesktop('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Safari/605.1.15', true)
        || !PinLock::isDesktop('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Safari/605.1.15', false)) {
        $errors[] = 'PinLock::isDesktop dokunmatik bildirimini (iPad masaüstü UA) dikkate almalı.';
    }
    foreach (['1234' => false, '12345' => false, '9081' => true, '908172' => true, '1111' => false, 'abcd' => false, '123' => false, '1234567' => false] as $pin => $valid) {
        $ok = PinLock::isValidPinFormat((string) $pin) && !PinLock::isWeakPin((string) $pin);
        if ($ok !== $valid) {
            $errors[] = "PIN kontrolü hatalı: '{$pin}' " . ($valid ? 'kabul edilmeli' : 'reddedilmeli');
        }
    }
    if (PinLock::isValidPinFormat('1111') !== true || PinLock::isWeakPin('1111') !== true) {
        $errors[] = 'PinLock: 1111 biçimce geçerli ama zayıf sayılmalı.';
    }
    foreach (['/panel/sozlesme/5', '/panel/sozlesmeler', '/panel/taksitler', '/panel/taksit/7/guncelle', '/panel/odeme/kaydet',
              '/panel/makbuz/3', '/panel/giderler', '/panel/maaslar', '/panel/maas/2/ode', '/panel/raporlar',
              '/panel/kurucu/gelir-gider', '/panel/admin/gider-kategorileri'] as $fp) {
        if (!PinLock::isFinancePath($fp)) {
            $errors[] = "PinLock::isFinancePath finans yolunu tanımalı: {$fp}";
        }
    }
    foreach (['/panel/ogrenciler', '/panel/muhasebe', '/panel/muhasebeci', '/panel/profil', '/panel/kurucu', '/panel/giris'] as $np) {
        if (PinLock::isFinancePath($np)) {
            $errors[] = "PinLock::isFinancePath finans dışı yolu yakalamamalı: {$np}";
        }
    }
    if (PinLock::isStaffPortal(Portal::OGRENCI) || PinLock::isStaffPortal(Portal::VELI)
        || !PinLock::isStaffPortal(Portal::IDARECI) || !PinLock::isStaffPortal(Portal::OGRETMEN) || !PinLock::isStaffPortal(Portal::SUPER_ADMIN)) {
        $errors[] = 'PinLock::isStaffPortal yalnızca öğrenci/veli dışını personel saymalı.';
    }
    foreach (['/panel/cikis', '/panel/kilit', '/panel/kilit/ac', '/panel/pin-belirle', '/panel/sifre-degistir'] as $op) {
        if (!PinLock::isOpenPath($op)) {
            $errors[] = "Kilitliyken açık kalmalı: {$op}";
        }
    }
    if (PinLock::isOpenPath('/panel/kasa')) {
        $errors[] = 'Kilitliyken finans açık kalmamalı.';
    }
    if (PinLock::CLIENT_IDLE_SECONDS !== 300 || PinLock::SERVER_IDLE_SECONDS <= PinLock::CLIENT_IDLE_SECONDS || PinLock::MAX_FAILS !== 5) {
        $errors[] = 'PIN süreleri: istemci 5 dk, sunucu biraz daha uzun, 5 hatalı deneme olmalı.';
    }

    // 15.4 Rotalar, middleware, migrasyon, profil
    $routes = $read('config/routes.php');
    foreach (["'/panel/kilit'", "'/panel/kilit/ac'", "'/panel/kilit/kilitle'", "'/panel/kilit/nabiz'", "'/panel/kilit/unuttum'", "'/panel/pin-belirle'", "'/panel/profil/pin'"] as $r) {
        if (!str_contains($routes, $r)) {
            $errors[] = "routes.php içinde {$r} rotası eksik.";
        }
    }
    if (!str_contains($read('middleware/AuthMiddleware.php'), 'PinLock::guard()')) {
        $errors[] = 'AuthMiddleware PinLock::guard() çağırmalı.';
    }
    $idx = $read('panel/index.php');
    foreach (['core/LoginGuard.php', 'core/PinLock.php'] as $f) {
        if (!str_contains($idx, $f)) {
            $errors[] = "panel/index.php {$f} dosyasını yüklemeli.";
        }
    }
    $sa = $read('app/panel/controllers/SuperAdminController.php');
    foreach (["'security_login_pin'", 'applySecurityLoginPinMigration', 'login_attempts', 'pin_hash', 'pin_set_at'] as $needle) {
        if (!str_contains($sa, $needle)) {
            $errors[] = "SuperAdminController: security_login_pin migrasyonu eksik ({$needle}).";
        }
    }
    $prof = $read('app/panel/views/profile/index.php');
    foreach (['/panel/profil/pin', 'id="pin"', 'PIN Belirle', 'PIN Değiştir', 'name="current_secret"', '$pinReady', 'Migrasyon Merkezi'] as $needle) {
        if (!str_contains($prof, $needle)) {
            $errors[] = "Profil PIN bölümü eksik: {$needle} (belirle/değiştir + migrasyon öncesi bilgi notu olmalı).";
        }
    }
    $pinCtl = $read('app/panel/controllers/PinController.php');
    if (!str_contains($pinCtl, 'PinLock::registerFailure()') || !str_contains($pinCtl, "'current_secret'")) {
        $errors[] = 'PinController::change: mevcut PIN veya şifre kabul etmeli ve hatalı denemeleri 5 sınırına saymalı.';
    }
    if (!str_contains($read('app/panel/views/auth/pin.php'), '/panel/kilit/unuttum')) {
        $errors[] = "PIN ekranında 'PIN'imi unuttum' formu eksik.";
    }
    if (PinController::pinError('9081', '9081') !== null || PinController::pinError('9081', '9082') === null || PinController::pinError('1234', '1234') === null) {
        $errors[] = 'PinController::pinError doğrulaması hatalı.';
    }

    // 15.5 Mobil alt bar: sol menü butonu + çentik payları
    $layout = $read('app/panel/views/layouts/main.php');
    $navPos = strpos($layout, 'class="bottom-nav');
    $menuPos = strpos($layout, 'id="bnMenuBtn"');
    if ($navPos === false || $menuPos === false || $menuPos < $navPos || !str_contains($layout, 'array_slice($bottomNav, 0, 5)')) {
        $errors[] = 'Mobil alt bar: en solda menü butonu (bnMenuBtn) + en fazla 5 kısayol olmalı.';
    }
    if (!str_contains($layout, 'PinLock::overlayActive()') || !str_contains($layout, 'pin-lock.js')) {
        $errors[] = 'Ana şablon PIN kilit katmanını yalnızca PinLock::overlayActive() iken yüklemeli.';
    }
    $js = $read('assets/panel/js/panel.js');
    if (!str_contains($js, 'bnMenuBtn') || !str_contains($js, 'aria-expanded')) {
        $errors[] = 'panel.js alt bar menü butonunu sidebar açma/kapamaya bağlamalı.';
    }
    $css = $read('assets/panel/css/panel.css');
    foreach (['env(safe-area-inset-top', '.bn-menu', '.pin-overlay'] as $needle) {
        if (!str_contains($css, $needle)) {
            $errors[] = "panel.css içinde {$needle} eksik.";
        }
    }

    return ['errors' => $errors, 'note' => 'Matematik sorusu, DB sayaç, PIN kuralları, finans koruması, rotalar, migrasyon ve mobil alt bar doğrulandı'];
});

// =========================================================================
// 16. Aşama 2 Arayüz (v22) — hızlı arama, menü, öğrenci sekmeleri, tema, yüzen alt bar
// =========================================================================
$runSection(16, 'Arayüz: Hızlı Arama, Menü, Öğrenci Sekmeleri, Tema & Yüzen Alt Bar (v22)', function (): array {
    $errors = [];
    $read = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);

    // 16.1 Hızlı arama: rota + metot + yetki + Türkçe eşleştirme
    $routes = $read('config/routes.php');
    if (!preg_match("#Router::get\(\s*'/panel/ogrenciler/hizli-ara',\s*'StudentController@quickSearch',\s*\['auth',\s*'role:admin,yonetici,rehberlik,ogretmen,muhasebe,kurucu'\]#", $routes)) {
        $errors[] = 'Hızlı arama rotası (GET /panel/ogrenciler/hizli-ara) yetkili rollerle tanımlı olmalı.';
    }
    $ctrl = $read('app/panel/controllers/StudentController.php');
    if (!str_contains($ctrl, 'function quickSearch') || !str_contains($ctrl, "Auth::can('students_read')") || !str_contains($ctrl, 'LIMIT 8')) {
        $errors[] = 'quickSearch students_read yetkisini denetlemeli ve en fazla 8 sonuç dönmeli.';
    }
    if (!str_contains($ctrl, 'utf8mb4_turkish_ci')) {
        $errors[] = 'Hızlı arama Türkçe harf eşleşmesi (utf8mb4_turkish_ci) kullanmalı.';
    }
    require_once APP_ROOT . '/app/panel/controllers/StudentController.php';
    if (class_exists('StudentController')) {
        if (StudentController::normalizeQuickSearch("  ŞEYMA   yılmaz ") !== 'ŞEYMA yılmaz') {
            $errors[] = 'normalizeQuickSearch boşlukları sadeleştirmeli.';
        }
        [$w, $b] = StudentController::quickSearchWhere('şeyma');
        if (!str_contains($w, 'COLLATE utf8mb4_turkish_ci') || !in_array('şeyma%', $b, true)) {
            $errors[] = 'quickSearchWhere harf araması önek eşleşmesi + Türkçe karşılaştırma üretmeli.';
        }
        [$w2, $b2] = StudentController::quickSearchWhere('0532');
        if (!str_contains($w2, 'student_number') || !str_contains($w2, 'phone')) {
            $errors[] = 'quickSearchWhere rakamla öğrenci no / telefon araması yapmalı.';
        }
        [, $b3] = StudentController::quickSearchWhere('a%_');
        if (in_array('a%_%', $b3, true) || !in_array('a\\%\\_%', $b3, true)) {
            $errors[] = 'quickSearchWhere LIKE joker karakterlerini kaçırmalı.';
        }
    }

    // 16.2 Menü: her rolde en fazla 7 bölüm, rol içinde tekrar eden adres yok, "Bildirimler" menü satırı yok
    $navFile = APP_ROOT . '/config/navigation.php';
    if (is_file($navFile)) {
        require_once $navFile;
    }
    if (function_exists('get_navigation')) {
        foreach (['admin', 'yonetici', 'muhasebe', 'rehberlik', 'ogretmen', 'ogrenci', 'veli'] as $role) {
            try {
                $nav = get_navigation($role);
            } catch (\Throwable $e) {
                continue;
            }
            if (!is_array($nav)) {
                continue;
            }
            $sections = array_filter($nav, static fn($s) => is_array($s) && isset($s['items']));
            if (count($sections) > 7) {
                $errors[] = "Menü ({$role}): en fazla 7 bölüm olmalı, " . count($sections) . ' var.';
            }
            $seen = [];
            foreach ($sections as $sec) {
                foreach ($sec['items'] as $it) {
                    $u = $it['url'] ?? '';
                    if ($u === '') {
                        continue;
                    }
                    if (isset($seen[$u])) {
                        $errors[] = "Menü ({$role}): {$u} iki kez geçiyor.";
                    }
                    $seen[$u] = true;
                    if (($it['url'] ?? '') === '/panel/bildirimler') {
                        $errors[] = "Menü ({$role}): Bildirimler profil menüsünde ve profil resmi baloncuğunda zaten var.";
                    }
                }
            }
        }
    }

    // 16.3 Şablon: tema betiği, tema düğmesi, hızlı arama, bölüm hafızası, yüzen alt bar
    $layout = $read('app/panel/views/layouts/main.php');
    foreach (['data-theme=', "bt_theme", 'theme.css', 'id="themeToggle"', 'id="tbSearch"', 'hizli-ara', 'bt_nav_open', 'bn-floating'] as $needle) {
        if (!str_contains($layout, $needle)) {
            $errors[] = "Ana şablonda {$needle} eksik.";
        }
    }
    // v42: Bildirimler / Hata Bildir yalnız profil menüsünde; sayı profil resmi baloncuğunda
    if (str_contains($layout, 'sb-quick-actions') || str_contains($layout, 'sb-qa-btn')) {
        $errors[] = 'Sol menü altındaki Bildirimler / Hata Bildir düğmeleri kaldırılmış olmalı (profil menüsünde var).';
    }
    if (!str_contains($layout, 'sb-avatar-badge notif-count')) {
        $errors[] = 'Profil resminde okunmamış bildirim baloncuğu (sb-avatar-badge notif-count) eksik.';
    }
    if (!preg_match('/sb-popover-item"\s+href="<\?= \$base \?>\/panel\/bildirimler"/', $layout) || !str_contains($layout, 'Hata / Öneri Bildir')) {
        $errors[] = 'Profil menüsünde Bildirimler ve Hata / Öneri Bildir bulunmalı.';
    }
    $js = $read('assets/panel/js/panel.js');
    foreach (['bt_theme', 'prefers-color-scheme', 'tbSearchInput', 'AbortController'] as $needle) {
        if (!str_contains($js, $needle)) {
            $errors[] = "panel.js içinde {$needle} eksik.";
        }
    }

    // 16.4 Tema dosyası: koyu token'lar, yazdırma açık
    $theme = $read('assets/panel/css/theme.css');
    if ($theme === '' || !str_contains($theme, '[data-theme="dark"]') || !str_contains($theme, '@media print') || !str_contains($theme, '@media screen')) {
        $errors[] = 'theme.css koyu temayı yalnızca ekranda uygulamalı, yazdırma açık kalmalı.';
    }
    if (substr_count($theme, '{') !== substr_count($theme, '}')) {
        $errors[] = 'theme.css süslü parantezleri dengesiz.';
    }
    $css = $read('assets/panel/css/panel.css');
    foreach (['.bn-floating', 'backdrop-filter', '.tb-search-box', '.sp-tabs', '.card-head-color', '--brand-navy'] as $needle) {
        if (!str_contains($css, $needle) && !($needle === '.bn-floating' && str_contains($css, 'yüzen cam bar'))) {
            $errors[] = "panel.css içinde {$needle} eksik.";
        }
    }

    // 16.5 Öğrenci profili: satır içi renk kalmamalı, sekmeler sınıfla
    $show = $read('app/panel/views/students/show.php');
    if (preg_match('/#[0-9a-fA-F]{3,6}\b/', $show)) {
        $errors[] = 'students/show.php içinde satır içi renk kodu kalmamalı.';
    }
    if (!str_contains($show, 'sp-tabs') || !str_contains($show, 'card-head-color')) {
        $errors[] = 'students/show.php sekmeleri ve renkli kart başlıkları CSS sınıflarıyla çizmeli.';
    }

    // 16.6 SW önbelleği tema dosyasını içermeli
    if (!str_contains($read('sw.js'), 'theme.css')) {
        $errors[] = 'sw.js STATIC_ASSETS içinde theme.css olmalı.';
    }

    return ['errors' => $errors, 'note' => 'Hızlı arama (Türkçe eşleşme), menü düzeni, tema, öğrenci sekmeleri ve yüzen alt bar doğrulandı'];
});

$runSection(17, 'Toplu Öğretmen Ekleme & Şifre Paylaş (v23)', function (): array {
    $errors = [];
    $read = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);
    $eq = static function ($got, $want, string $label) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = $label . ': beklenen ' . var_export($want, true) . ', gelen ' . var_export($got, true);
        }
    };

    // 17.1 Telefon normalizasyonu
    foreach (['0532 123 45 67', '5321234567', '+90 532 123 45 67', '905321234567', '(0532) 123-45-67'] as $p) {
        $eq(TeacherAccounts::normalizePhone($p), '5321234567', "normalizePhone({$p})");
    }
    foreach (['', '123', '0212 123 45 67', '0532 123 45 6a', '05321234567890'] as $p) {
        $eq(TeacherAccounts::normalizePhone($p), null, "normalizePhone({$p}) geçersiz olmalı");
    }
    $eq(TeacherAccounts::intlPhone('0532 123 45 67'), '905321234567', 'intlPhone');
    $eq(TeacherAccounts::displayPhone('05321234567'), '532 123 45 67', 'displayPhone');

    // 17.2 Ad soyad ayırma (son kelime soyad)
    $eq(TeacherAccounts::splitName('  Ayşe   Nur Yılmaz '), ['Ayşe Nur', 'Yılmaz'], 'splitName üç kelime');
    $eq(TeacherAccounts::splitName('Ahmet'), ['Ahmet', ''], 'splitName tek kelime');

    // 17.3 Branş eşleştirme (Dersler tanımı, Türkçe büyük/küçük harf, kod)
    $courses = [
        ['id' => 1, 'name' => 'Matematik', 'code' => 'MAT'],
        ['id' => 2, 'name' => 'Türk Dili ve Edebiyatı', 'code' => 'TDE'],
        ['id' => 3, 'name' => 'İngilizce', 'code' => ''],
    ];
    $lookup = TeacherAccounts::branchLookup($courses);
    $r = TeacherAccounts::resolveBranches('matematik; tde / İNGİLİZCE, Fizik', $lookup);
    $eq($r['ids'], [1, 2, 3], 'resolveBranches ids');
    $eq($r['unknown'], ['Fizik'], 'resolveBranches unknown');

    // 17.4 Excel satırları: başlık algısı (sütun sırası farklı olabilir)
    $sheet = [
        ['Telefon', 'Branş', 'Ad Soyad'],
        ['0532 123 45 67', 'Matematik', 'Ali Veli'],
        ['', '', ''],
        ['0533 111 22 33', 'MAT, TDE', 'Zeynep Kaya'],
    ];
    $rows = TeacherAccounts::rowsFromSheet($sheet);
    $eq(count($rows), 2, 'rowsFromSheet satır sayısı (boş satır atlanır)');
    $eq($rows[0]['name'] ?? null, 'Ali Veli', 'rowsFromSheet başlığa göre ad sütunu');
    $eq($rows[1]['branches'] ?? null, 'MAT, TDE', 'rowsFromSheet branş sütunu');
    $noHeader = TeacherAccounts::rowsFromSheet([['Ali Veli', '05321234567', 'Matematik']]);
    $eq($noHeader[0]['phone'] ?? null, '05321234567', 'rowsFromSheet başlıksız A/B/C');

    // 17.5 Ekran tablosu POST'u (branş id dizisi)
    $post = ['name' => [0 => 'Ali Veli', 3 => 'Can Demir', 4 => ''], 'phone' => [0 => '05321234567', 3 => '05331112233', 4 => ''], 'branches' => [0 => ['1', '99'], 3 => ['2']]];
    $pr = TeacherAccounts::rowsFromPost($post, [1 => 'Matematik', 2 => 'Türk Dili ve Edebiyatı']);
    $eq(count($pr), 2, 'rowsFromPost boş satırı atlar');
    $eq($pr[0]['branches'] ?? null, 'Matematik', 'rowsFromPost bilinmeyen id atılır');

    // 17.6 Doğrulama: tekrar eden / kayıtlı telefon, eksik ad, bilinmeyen ve boş branş
    $check = TeacherAccounts::validateRows([
        ['name' => 'Ali Veli',    'phone' => '0532 123 45 67', 'branches' => 'Matematik'],
        ['name' => 'Ayşe Kaya',   'phone' => '05321234567',    'branches' => 'TDE'],
        ['name' => 'Mehmet',      'phone' => '05331112233',    'branches' => 'Matematik'],
        ['name' => 'Can Demir',   'phone' => '05441112233',    'branches' => 'Fizik'],
        ['name' => 'Ece Ak',      'phone' => '05551112233',    'branches' => ''],
        ['name' => 'Deniz Su',    'phone' => '05061112233',    'branches' => 'ingilizce'],
    ], $lookup, ['05061112233' => true]);
    $eq($check['valid'], 1, 'validateRows geçerli sayısı');
    $eq($check['invalid'], 5, 'validateRows hatalı sayısı');
    $eq($check['rows'][0]['branch_ids'], [1], 'validateRows branch_ids');
    $eq($check['rows'][0]['phone_norm'], '5321234567', 'validateRows phone_norm');
    $expectErr = [1 => 'birden fazla', 2 => 'Ad ve soyad', 3 => 'Tanımlı olmayan branş', 4 => 'En az bir branş', 5 => 'zaten var'];
    foreach ($expectErr as $i => $needle) {
        if (!str_contains(implode(' ', $check['rows'][$i]['errors'] ?? []), $needle)) {
            $errors[] = "validateRows satır " . ($i + 1) . ": «{$needle}» hatası bekleniyordu.";
        }
    }

    // 17.7 Geçici şifre (v32): 4 rakam, aynı rakam / ardışık dizi yok, dağılım rastgele
    $seen = [];
    for ($i = 0; $i < 400; $i++) {
        $pw = TeacherAccounts::generateTempPassword();
        if (!preg_match('/^\d{4}$/', $pw) || TeacherAccounts::weakDigits($pw)) {
            $errors[] = "generateTempPassword kurala uymayan şifre üretti: 4 rakam bekleniyordu.";
            break;
        }
        $seen[$pw] = true;
    }
    if (count($seen) < 300) {
        $errors[] = 'generateTempPassword yeterince rastgele değil.';
    }
    foreach (['0000', '7777', '1234', '0123', '9876', '3210'] as $weak) {
        $eq(TeacherAccounts::weakDigits($weak), true, "zayıf geçici şifre {$weak}");
    }
    foreach (['4082', '1235', '9081'] as $ok) {
        $eq(TeacherAccounts::weakDigits($ok), false, "geçerli geçici şifre {$ok}");
    }

    // 17.7b Şifre kuralı (v32): en az 6 karakter, en az bir harf ve bir rakam; başka şart yok
    $eq(Auth::passwordProblem('abc123'), null, 'abc123 kabul');
    $eq(Auth::passwordProblem('Şeyma2026'), null, 'Türkçe harfli şifre kabul');
    $eq(Auth::passwordProblem('ali12') !== null, true, '5 karakter reddedilir');
    $eq(Auth::passwordProblem('123456') !== null, true, 'yalnız rakam reddedilir');
    $eq(Auth::passwordProblem('abcdef') !== null, true, 'yalnız harf reddedilir');
    $eq(LoginGuard::accountKey(5) !== LoginGuard::accountKey(6), true, 'hesap sayacı anahtarı hesaba özel');
    if (Auth::TEMP_PASSWORD_MAX_FAILS > 10 || Auth::TEMP_PASSWORD_MAX_FAILS < 3) {
        $errors[] = 'Geçici şifre hatalı deneme sınırı 3..10 aralığında olmalı.';
    }
    $authSrc = (string) file_get_contents(APP_ROOT . '/core/Auth.php');
    if (!str_contains($authSrc, 'self::guardTempPassword($db, $user)')) {
        $errors[] = 'Auth::attempt hatalı girişte geçici şifre korumasını çağırmıyor.';
    }
    foreach (['app/panel/controllers/ProfileController.php', 'app/panel/controllers/AdminController.php'] as $f) {
        if (substr_count((string) file_get_contents(APP_ROOT . '/' . $f), 'Auth::passwordProblem(') < ($f === 'app/panel/controllers/ProfileController.php' ? 2 : 2)) {
            $errors[] = "{$f}: şifre kuralı Auth::passwordProblem ile denetlenmiyor.";
        }
    }

    // 17.7c Kayıtlı öğretmeni düzenle (v32)
    $ed = TeacherAccounts::validateEdit(
        ['name' => 'servet  aydın', 'phone' => '+90 532 111 22 33', 'phone_username' => true, 'status' => 'active', 'branches' => [1, 99]],
        'SERVET', [], [1, 2], true
    );
    $eq($ed['errors'], [], 'validateEdit geçerli');
    $eq([$ed['first_name'], $ed['last_name']], ['SERVET', 'AYDIN'], 'validateEdit ad soyad büyük harf');
    $eq($ed['username'], '5321112233', 'validateEdit kullanıcı adı telefon olur');
    $eq($ed['branch_ids'], [1], 'validateEdit yalnız tanımlı branşlar');
    $ed2 = TeacherAccounts::validateEdit(['name' => 'Ali Veli', 'phone' => '', 'phone_username' => false, 'status' => 'passive', 'branches' => [2]], 'ALI', [], [1, 2], true);
    $eq([$ed2['errors'], $ed2['username'], $ed2['status'], $ed2['phone']], [[], 'ALI', 'passive', null], 'validateEdit telefonsuz, kullanıcı adı korunur, pasif');
    $ed3 = TeacherAccounts::validateEdit(['name' => 'Ali', 'phone' => '0532 111 22 33', 'phone_username' => true, 'status' => 'x', 'branches' => []], 'ALI', ['05321112233' => true], [1], true);
    foreach (['Ad ve soyad', 'başka bir kullanıcı', 'Geçersiz durum', 'En az bir branş'] as $needle) {
        if (!str_contains(implode(' ', $ed3['errors']), $needle)) {
            $errors[] = "validateEdit: «{$needle}» hatası bekleniyordu.";
        }
    }
    $teachSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/TeacherController.php');
    if (!preg_match('/function update\(.*?CSRF::verifyOrFail\(\)/s', $teachSrc) || !str_contains($teachSrc, "AuditService::log('TEACHER_UPDATE'")) {
        $errors[] = 'TeacherController::update CSRF ya da denetim kaydı eksik.';
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/config/routes.php'), "'/panel/ogretmenler/{id}/duzenle',  'TeacherController@update'")) {
        $errors[] = 'Öğretmen düzenle route eksik.';
    }

    // 17.8 Paylaşma kuralları
    $eq(TeacherAccounts::shareDenyReason('admin', 'ogretmen', true, 'active') !== null, true, 'kendi şifresi paylaşılamaz');
    $eq(TeacherAccounts::shareDenyReason('admin', 'ogretmen', false, 'passive') !== null, true, 'pasif hesaba paylaşılamaz');
    $eq(TeacherAccounts::shareDenyReason('admin', 'admin', false, 'active'), null, 'admin başka admine paylaşabilir');
    foreach (['ogretmen', 'rehberlik', 'muhasebe', 'ogrenci', 'veli'] as $fam) {
        $eq(TeacherAccounts::shareDenyReason('yonetici', $fam, false, 'active'), null, "yönetici → {$fam}");
    }
    foreach (['admin', 'yonetici', 'kurucu'] as $fam) {
        $eq(TeacherAccounts::shareDenyReason('yonetici', $fam, false, 'active') !== null, true, "yönetici → {$fam} engellenmeli");
    }
    $eq(TeacherAccounts::shareDenyReason('ogretmen', 'muhasebe', false, 'active') !== null, true, 'öğretmen muhasebeye paylaşamaz (yetki verilse de)');
    $eq(TeacherAccounts::shareDenyReason('ogrenci', 'ogrenci', false, 'active') !== null, true, 'öğrenci paylaşamaz');
    $eq(TeacherAccounts::roleFamily('ozel_rol', null), 'yonetici', 'bilinmeyen özel rol temkinli aile');
    $eq(TeacherAccounts::roleFamily('ozel_ogretmen', 'ogretmen'), 'ogretmen', 'özel rol base_role ailesi');

    // 17.9 WhatsApp bağlantıları (API yok, manuel)
    $msg = TeacherAccounts::shareMessage('Ali', '05321234567', 'Ab3xYz9k', 'https://bilgetercih.com/panel');
    if (!str_contains($msg, 'Ab3xYz9k') || !str_contains($msg, '05321234567') || !str_contains($msg, 'İlk girişte')) {
        $errors[] = 'shareMessage kullanıcı adı, şifre ve ilk giriş notunu içermeli.';
    }
    $wa = (string) TeacherAccounts::whatsappUrl('0532 123 45 67', $msg);
    if (!str_starts_with($wa, 'https://wa.me/905321234567?text=') || str_contains($wa, ' ')) {
        $errors[] = 'whatsappUrl wa.me/90… biçiminde ve kodlanmış olmalı.';
    }
    if (!str_starts_with((string) TeacherAccounts::whatsappWebUrl('05321234567', $msg), 'https://web.whatsapp.com/send?phone=905321234567&text=')) {
        $errors[] = 'whatsappWebUrl web.whatsapp.com/send biçiminde olmalı.';
    }
    $eq(TeacherAccounts::whatsappUrl('', $msg), null, 'telefonsuz kullanıcıda WhatsApp bağlantısı yok');

    // 17.10 Geçici şifre süresi
    $now = strtotime('2026-12-12 12:00:00');
    $eq(TeacherAccounts::tempPasswordExpired(['must_change_password' => 1, 'temp_password_expires_at' => '2026-12-12 11:59:00'], $now), true, 'süresi dolmuş');
    $eq(TeacherAccounts::tempPasswordExpired(['must_change_password' => 1, 'temp_password_expires_at' => '2026-12-13 11:00:00'], $now), false, 'süresi dolmamış');
    $eq(TeacherAccounts::tempPasswordExpired(['must_change_password' => 0, 'temp_password_expires_at' => '2026-12-01 11:00:00'], $now), false, 'şifre değiştirilmişse süre önemsiz');
    $eq(TeacherAccounts::tempPasswordExpired(['must_change_password' => 1], $now), false, 'migrasyon öncesi süre yok');

    // 17.11 Excel şablonu gerçek .xlsx ve tekrar okunabilir
    if (class_exists('ZipArchive')) {
        $bytes = TeacherAccounts::templateXlsx(['Matematik', 'Fizik']);
        $tmp = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($tmp, $bytes);
        try {
            $back = BurslulukInternal::readXlsxFirstSheet($tmp);
            $eq(array_slice(array_values($back[0] ?? []), 0, 3), TeacherAccounts::HEADERS, 'şablon başlıkları');
            if (count(TeacherAccounts::rowsFromSheet($back)) < 1) {
                $errors[] = 'Şablondaki örnek satırlar okunamadı.';
            }
        } catch (\Throwable $e) {
            $errors[] = 'Şablon okunamadı: ' . $e->getMessage();
        }
        @unlink($tmp);
    }

    // 17.12 Rotalar, yetki, CSRF, menü, migrasyon, giriş
    $routes = $read('config/routes.php');
    foreach ([
        "get( '/panel/ogretmenler'," => 'TeacherController@index',
        "get( '/panel/ogretmenler/sablon'," => 'TeacherController@template',
        "post('/panel/ogretmenler/excel'," => 'TeacherController@excel',
        "post('/panel/ogretmenler/onizle'," => 'TeacherController@preview',
        "post('/panel/ogretmenler/kaydet'," => 'TeacherController@store',
        "post('/panel/ogretmenler/{id}/brans'," => 'TeacherController@updateBranches',
        "post('/panel/kullanici/{id}/sifre-paylas'," => 'TeacherController@sharePassword',
    ] as $needle => $action) {
        if (!preg_match('#Router::' . preg_quote($needle, '#') . "\s*'" . preg_quote($action, '#') . "',\s*\['auth', 'role:admin,yonetici'\]#", $routes)) {
            $errors[] = "routes.php: {$action} yalnızca admin/yönetici rolüne açık tanımlı olmalı.";
        }
    }
    $ctrl = $read('app/panel/controllers/TeacherController.php');
    foreach (['excel', 'preview', 'store', 'updateBranches', 'sharePassword'] as $m) {
        if (!preg_match('/function ' . $m . '\(.*?\{(.*?)\n    \}/s', $ctrl, $mm) || !str_contains($mm[1], 'CSRF::verifyOrFail()')) {
            $errors[] = "TeacherController::{$m} CSRF::verifyOrFail() çağırmalı.";
        }
    }
    if (preg_match("/AuditService::log\('USER_PASSWORD_SHARE'.*?\]\);/s", $ctrl, $am) && str_contains($am[0], '$password')) {
        $errors[] = 'Şifre paylaşımı denetim günlüğüne şifreyi yazmamalı.';
    }
    if (str_contains($ctrl, 'SmsService') || str_contains($ctrl, 'sms_logs')) {
        $errors[] = 'Şifre paylaş SMS/WhatsApp API kullanmamalı (manuel wa.me).';
    }
    if (!str_contains($ctrl, 'Auth::revokeUserSessions($uid)') || !str_contains($ctrl, 'must_change_password = 1')) {
        $errors[] = 'Şifre paylaş açık oturumları kapatmalı ve ilk girişte şifre değişimini zorunlu kılmalı.';
    }
    if (!str_contains($read('middleware/RoleMiddleware.php'), "'/panel/ogretmenler'")) {
        $errors[] = 'RoleMiddleware: /panel/ogretmenler özel rol yetki eşlemesinde olmalı.';
    }
    $adminTUrls = [];
    foreach (get_navigation('admin') as $sec) {
        foreach ($sec['items'] ?? [] as $it) {
            $adminTUrls[] = $it['url'] ?? '';
        }
    }
    if (!in_array('/panel/ogretmenler', $adminTUrls, true)) {
        $errors[] = "admin menüsünde Öğretmenler olmalı.";
    }
    if (!preg_match("~'yonetici'\s*=>.*?'/panel/ogretmenler'[^\]]*'perm'\s*=>\s*'teachers_read'~s", $read('config/navigation.php'))) {
        $errors[] = "yonetici menüsünde Öğretmenler (teachers_read ile) olmalı.";
    }
    $sa = $read('app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'teacher_bulk'") || !str_contains($sa, 'applyTeacherBulkMigration') || !str_contains($sa, 'CREATE TABLE IF NOT EXISTS teacher_branches')) {
        $errors[] = 'Migrasyon Merkezi teacher_bulk kartını içermeli.';
    }
    $auth = $read('core/Auth.php');
    if (!str_contains($auth, "'temp_expired'") || !str_contains($read('app/panel/controllers/AuthController.php'), "'temp_expired'")) {
        $errors[] = 'Süresi dolan geçici şifre girişte reddedilmeli (temp_expired).';
    }
    $users = $read('app/panel/views/admin/users.php');
    if (!str_contains($users, 'data-share-user') || !str_contains($users, '_password_share.php')) {
        $errors[] = 'Kullanıcılar listesinde «Şifre paylaş» butonu olmalı.';
    }
    $js = $read('assets/panel/js/password-share.js');
    if (!str_contains($js, 'wipe()') || str_contains($js, 'localStorage') || str_contains($js, 'sessionStorage')) {
        $errors[] = 'password-share.js şifreyi pencere kapanınca silmeli ve tarayıcıda saklamamalı.';
    }

    return ['errors' => $errors, 'note' => 'Telefon/ad/branş doğrulama, Excel şablonu, geçici şifre, paylaşma kuralları, WhatsApp bağlantıları, rotalar ve migrasyon doğrulandı'];
});

$runSection(18, 'Kapasite: 1000 Öğrenci Performansı (v24)', function (): array {
    $errors = [];
    $read = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);

    // Sahte information_schema (SQLite) — sorgu sayacıyla
    $fakeSchema = static function (array $columns, array $stats = []): \PDO {
        $pdo = new class('sqlite::memory:') extends \PDO {
            public int $prepares = 0;
            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                $this->prepares++;
                return parent::prepare($query, $options);
            }
        };
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->sqliteCreateFunction('DATABASE', static fn(): string => 'bt', 0);
        $pdo->exec("ATTACH DATABASE ':memory:' AS information_schema");
        $pdo->exec('CREATE TABLE information_schema.TABLES (TABLE_SCHEMA TEXT, TABLE_NAME TEXT)');
        $pdo->exec('CREATE TABLE information_schema.COLUMNS (TABLE_SCHEMA TEXT, TABLE_NAME TEXT, COLUMN_NAME TEXT)');
        $pdo->exec('CREATE TABLE information_schema.STATISTICS (TABLE_SCHEMA TEXT, TABLE_NAME TEXT, INDEX_NAME TEXT, SEQ_IN_INDEX INT, COLUMN_NAME TEXT)');
        $tables = [];
        foreach ($columns as $t => $cols) {
            $tables[$t] = true;
            foreach ($cols as $c) {
                $pdo->prepare("INSERT INTO information_schema.COLUMNS VALUES ('bt', ?, ?)")->execute([$t, $c]);
            }
        }
        foreach (array_keys($tables) as $t) {
            $pdo->prepare("INSERT INTO information_schema.TABLES VALUES ('bt', ?)")->execute([$t]);
        }
        foreach ($stats as [$t, $idx, $seq, $c]) {
            $pdo->prepare("INSERT INTO information_schema.STATISTICS VALUES ('bt', ?, ?, ?, ?)")->execute([$t, $idx, $seq, $c]);
        }
        $pdo->prepares = 0;
        return $pdo;
    };

    // 18.1 Index adayları: geçerli ad, ≤ 64 karakter, tekrar yok
    $names = [];
    foreach (PerfIndexes::CANDIDATES as [$t, $cols, $why]) {
        $n = PerfIndexes::indexName($t, $cols);
        if (strlen($n) > 64 || !preg_match('/^[a-z0-9_]+$/', $n)) {
            $errors[] = "Geçersiz index adı: {$n}";
        }
        if (isset($names[$n])) {
            $errors[] = "Tekrarlanan index adayı: {$n}";
        }
        $names[$n] = true;
        foreach (array_merge([$t], $cols) as $ident) {
            if (!preg_match('/^[a-z_]+$/', $ident)) {
                $errors[] = "Geçersiz tanımlayıcı: {$ident}";
            }
        }
        if (trim((string) $why) === '') {
            $errors[] = "Index adayının açıklaması yok: {$n}";
        }
    }
    if (count(PerfIndexes::CANDIDATES) < 20) {
        $errors[] = 'Performans index adayları eksik görünüyor.';
    }

    // 18.2 inspect: tablo/kolon yoksa atla, kapsayan index varsa (PK/UNIQUE dahil) tekrar ekleme
    $db = $fakeSchema(
        [
            'users'              => ['id', 'role_id', 'status'],          // phone yok → atlanır
            'attendance_records' => ['id', 'session_id', 'student_id'],
        ],
        [
            ['attendance_records', 'uq_sess_stu', 1, 'session_id'],
            ['attendance_records', 'uq_sess_stu', 2, 'student_id'],
            ['users', 'idx_status_role', 1, 'status'],                   // ters sıra kapsamaz
            ['users', 'idx_status_role', 2, 'role_id'],
        ]
    );
    $byKey = [];
    foreach (PerfIndexes::inspect($db) as $r) {
        $byKey[$r['table'] . '(' . implode(',', $r['cols']) . ')'] = $r['state'];
    }
    $want = [
        'users(role_id,status)'          => 'missing',
        'users(phone)'                   => 'skipped',
        'attendance_records(session_id)' => 'present',
        'attendance_records(student_id)' => 'missing',
        'installments(contract_id)'      => 'skipped',
    ];
    foreach ($want as $k => $st) {
        if (($byKey[$k] ?? null) !== $st) {
            $errors[] = "PerfIndexes::inspect {$k}: beklenen {$st}, gelen " . var_export($byKey[$k] ?? null, true);
        }
    }
    if ($db->prepares > 2) {
        $errors[] = 'PerfIndexes::inspect information_schema\'ya en çok 2 sorgu atmalı (atılan: ' . $db->prepares . ').';
    }
    if (PerfIndexes::isApplied(PerfIndexes::inspect($db))) {
        $errors[] = 'Eksik index varken kart uygulanmış görünmemeli.';
    }

    // 18.3 SchemaCache: istek içinde bir kez sorar, «yok» cevabı kalıcı değildir
    SchemaCache::forget();
    $db = $fakeSchema(['users' => ['id', 'pin_hash']]);
    $a = SchemaCache::columnExists($db, 'users', 'pin_hash');
    $b = SchemaCache::columnExists($db, 'users', 'pin_hash');
    $c = SchemaCache::tableExists($db, 'users');
    $d = SchemaCache::columnExists($db, 'users', 'session_version');
    if (!$a || !$b || !$c || $d) {
        $errors[] = 'SchemaCache yanlış sonuç döndürdü.';
    }
    if ($db->prepares !== 3) {
        $errors[] = 'SchemaCache aynı soruyu istek içinde tekrar sormamalı (sorgu: ' . $db->prepares . ').';
    }
    $db->exec("INSERT INTO information_schema.COLUMNS VALUES ('bt', 'users', 'session_version')");
    SchemaCache::forget();
    if (!SchemaCache::columnExists($db, 'users', 'session_version')) {
        $errors[] = 'SchemaCache::forget sonrası migrasyonla eklenen kolon görülmeli.';
    }
    SchemaCache::forget();
    foreach (['core/Auth.php', 'core/PinLock.php', 'core/LoginGuard.php', 'core/TermIsolation.php', 'core/TeacherAccounts.php'] as $f) {
        $src = $read($f);
        if (!str_contains($src, 'SchemaCache::')) {
            $errors[] = "{$f} şema yoklamasını SchemaCache ile yapmalı.";
        }
    }
    if (preg_match('/SHOW COLUMNS|SHOW TABLES|information_schema/', $read('core/Auth.php') . $read('core/PinLock.php') . $read('core/LoginGuard.php'))) {
        $errors[] = 'Her istekte çalışan Auth/PinLock/LoginGuard doğrudan şema sorgusu yapmamalı.';
    }

    // 18.4 Öğrenci listesi: dönem filtresi satır başına alt sorgu değil tek JOIN
    $sc = $read('app/panel/controllers/StudentController.php');
    if (!preg_match('/public function index\(.*?\n    \}/s', $sc, $mIdx)) {
        $errors[] = 'StudentController::index bulunamadı.';
    } else {
        if (str_contains($mIdx[0], 'ce2.student_id = u.id')) {
            $errors[] = 'Öğrenci listesi dönem filtresi ilişkili alt sorgu kullanmamalı.';
        }
        if (!str_contains($mIdx[0], 'GROUP BY student_id') || !str_contains($mIdx[0], 'LIMIT :limit OFFSET :offset')) {
            $errors[] = 'Öğrenci listesi dönem kayıtlarını tek seferde gruplayıp sayfalamalı.';
        }
        if (!str_contains($mIdx[0], 'addcslashes($search')) {
            $errors[] = 'Öğrenci listesi araması LIKE jokerlerini kaçırmalı.';
        }
    }
    if (preg_match('/function downloadSyncSample\(.*?\n    \}/s', $sc, $mDl) && preg_match('/foreach \(\$students as \$s\).*->prepare\(/s', $mDl[0])) {
        $errors[] = 'Eşleştirme şablonu veli bilgisini öğrenci başına sorguyla çekmemeli.';
    }
    if (preg_match('/foreach \(\$examResults as &\$er\) \{\s*\$s = \$db->prepare/', $sc)) {
        $errors[] = 'Öğrenci profili sınav netlerini sınav başına sorguyla çekmemeli.';
    }

    // 18.5 Raporlar: ekranda sayfalı, Excel tümü
    $rc = $read('app/panel/controllers/ReportController.php');
    if (!str_contains($rc, 'PAGE_SIZE') || !str_contains($rc, 'tabOgrenciler($db, false)') || !str_contains($rc, 'tabAlacaklar($db, false)') || !str_contains($rc, 'tabDevamsizlik($db, false)')) {
        $errors[] = 'Raporlar ekranda sayfalanmalı, Excel İndir tüm satırları vermeli.';
    }
    if (substr_count($read('app/panel/views/reports/index.php'), '$reportPager()') < 3) {
        $errors[] = 'Rapor görünümü uzun sekmelerde sayfa geçişi göstermeli.';
    }

    // 18.6 Toplu SMS parçalı gönderilir, log tek INSERT
    $sms = $read('core/SmsService.php');
    if (!str_contains($sms, 'array_chunk($payload, self::BULK_CHUNK)') || !str_contains($sms, 'function logMany(')) {
        $errors[] = 'SmsService::sendBulk alıcıları parçalara bölmeli ve logları toplu yazmalı.';
    }

    // 18.7 Migrasyon kartı
    $sa = $read('app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'performance_indexes'    => PerfIndexes::apply(\$db)") || substr_count($sa, "'performance_indexes'") < 3) {
        $errors[] = 'Migrasyon Merkezi performance_indexes kartını içermeli.';
    }
    if (!str_contains($sa, 'SchemaCache::forget();')) {
        $errors[] = 'Migrasyon çalıştırıldıktan sonra şema önbelleği temizlenmeli.';
    }
    if (!str_contains($read('panel/index.php'), "core/SchemaCache.php") || !str_contains($read('panel/index.php'), "core/PerfIndexes.php")) {
        $errors[] = 'panel/index.php SchemaCache ve PerfIndexes dosyalarını yüklemeli.';
    }

    return ['errors' => $errors, 'note' => 'Index kartı (kapsama/atlama), şema önbelleği, öğrenci listesi tek JOIN, N+1 temizliği, rapor sayfalama ve parçalı SMS doğrulandı'];
});

// =========================================================================
// 19. Finans v2 — Aşama 5a (v25): tanımlar, anlaşılan fiyat, peşinat + taksit planı, sözleşme yükleme
// =========================================================================
$runSection(19, 'Finans v2 — Tanımlar & Öğrenci Kartında Taksit Planı (v25)', function (): array {
    $errors = [];
    $read = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);

    // 19.1 Tam lira ayrıştırma
    foreach (['85.000' => 85000, '85000' => 85000, '85.000,00' => 85000, '85000,4' => 85000, '85,000.50' => 85001, '1.250 ₺' => 1250, '' => 0, 'abc' => 0, '-5' => -5] as $in => $want) {
        $got = FinanceV2::parseLira($in);
        if ($got !== $want) {
            $errors[] = "parseLira('{$in}') = {$got}, beklenen {$want}";
        }
    }

    // 19.2 Eşit bölme: lira farkı son satıra
    if (FinanceV2::splitEven(100000, 3) !== [33333, 33333, 33334]) {
        $errors[] = 'splitEven(100000, 3) lira farkını son satıra eklemeli.';
    }
    if (array_sum(FinanceV2::splitEven(55001, 7)) !== 55001 || FinanceV2::splitEven(10, 0) !== []) {
        $errors[] = 'splitEven toplamı korumalı, 0 satırda boş dönmeli.';
    }

    // 19.3 Taksitlendir: peşinat sabit, taksitler aylık, ay sonu kırpma, ilk tarih aynen
    $plan = FinanceV2::buildPlan(85000, 30000, '2026-12-12', 4, '2027-01-31', 0);
    if (!$plan || count($plan) !== 5 || $plan[0]['kind'] !== 'pesinat' || !$plan[0]['pinned'] || $plan[0]['amount'] !== 30000) {
        $errors[] = 'buildPlan peşinatı ilk ve sabit satır olarak koymalı.';
    } else {
        $dates = array_column(array_slice($plan, 1), 'due_date');
        if ($dates !== ['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30']) {
            $errors[] = 'buildPlan vadeleri ay sonuna kırpmalı: ' . implode(',', $dates);
        }
        if (array_sum(array_column($plan, 'amount')) !== 85000 || array_column(array_slice($plan, 1), 'amount') !== [13750, 13750, 13750, 13750]) {
            $errors[] = 'buildPlan kalan tutarı taksitlere tam lira bölmeli.';
        }
    }
    if (FinanceV2::dueDate('2027-01-15', 0, 5) !== '2027-01-15' || FinanceV2::dueDate('2027-01-15', 1, 5) !== '2027-02-05') {
        $errors[] = 'dueDate ilk taksiti seçilen tarihte bırakmalı, sonrakileri ödeme gününe koymalı.';
    }
    if (FinanceV2::buildPlan(1000, 2000, null, 2, '2027-01-01') !== null || FinanceV2::buildPlan(1000, 0, null, 0, '2027-01-01') !== null) {
        $errors[] = 'buildPlan geçersiz peşinat / sıfır taksitte null dönmeli.';
    }

    // 19.4 Tekrar hesapla: sabit satırlar korunur
    $rows = [['amount' => 40000, 'pinned' => true], ['amount' => 0, 'pinned' => false], ['amount' => 0, 'pinned' => false], ['amount' => 5000, 'pinned' => true]];
    $re = FinanceV2::recalc(85000, $rows);
    if (!$re || array_column($re, 'amount') !== [40000, 20000, 20000, 5000]) {
        $errors[] = 'recalc kalan tutarı yalnızca sabit olmayan satırlara bölmeli.';
    }
    if (FinanceV2::recalc(10000, [['amount' => 12000, 'pinned' => true], ['amount' => 0, 'pinned' => false]]) !== null) {
        $errors[] = 'recalc sabitler anlaşılan fiyatı aşınca null dönmeli.';
    }

    // 19.5 Plan doğrulama
    $ok = FinanceV2::validatePlan(1000, [
        ['kind' => 'taksit', 'due_date' => '2027-02-01', 'amount' => 600],
        ['kind' => 'pesinat', 'due_date' => '2027-03-01', 'amount' => '400'],
    ]);
    if (!$ok['ok'] || $ok['rows'][0]['kind'] !== 'pesinat') {
        $errors[] = 'validatePlan geçerli planı kabul edip peşinatı başa almalı.';
    }
    $cases = [
        'toplam farklı'   => [1000, [['kind' => 'taksit', 'due_date' => '2027-02-01', 'amount' => 900]], []],
        'iki peşinat'     => [1000, [['kind' => 'pesinat', 'due_date' => '2027-02-01', 'amount' => 500], ['kind' => 'pesinat', 'due_date' => '2027-02-01', 'amount' => 500]], []],
        'geçersiz tarih'  => [1000, [['kind' => 'taksit', 'due_date' => '2027-02-30', 'amount' => 1000]], []],
        'sıfır tutar'     => [1000, [['kind' => 'taksit', 'due_date' => '2027-02-01', 'amount' => 1000], ['kind' => 'taksit', 'due_date' => '2027-03-01', 'amount' => 0]], []],
        'yabancı id'      => [1000, [['id' => 99, 'kind' => 'taksit', 'due_date' => '2027-02-01', 'amount' => 1000]], [5 => 0.0]],
        'ödenen altında'  => [1000, [['id' => 5, 'kind' => 'taksit', 'due_date' => '2027-02-01', 'amount' => 300], ['kind' => 'taksit', 'due_date' => '2027-03-01', 'amount' => 700]], [5 => 400.0]],
        'ödenmiş silindi' => [1000, [['kind' => 'taksit', 'due_date' => '2027-02-01', 'amount' => 1000]], [5 => 100.0]],
    ];
    foreach ($cases as $name => [$ag, $rs, $paid]) {
        if (FinanceV2::validatePlan($ag, $rs, $paid)['ok']) {
            $errors[] = "validatePlan reddetmeli: {$name}";
        }
    }
    $tooMany = array_fill(0, FinanceV2::MAX_ROWS + 1, ['kind' => 'taksit', 'due_date' => '2027-02-01', 'amount' => 1]);
    if (FinanceV2::validatePlan(FinanceV2::MAX_ROWS + 1, $tooMany)['ok']) {
        $errors[] = 'validatePlan satır sınırını uygulamalı.';
    }

    // 19.6 Durum rozetleri
    $t = '2027-03-10';
    $badge = static fn(array $r): string => FinanceV2::badge($r, $t)['label'];
    $checks = [
        [['amount' => 1000, 'paid_amount' => 0, 'due_date' => '2027-04-30', 'status' => 'pending'], 'Bekliyor'],
        [['amount' => 1000, 'paid_amount' => 0, 'due_date' => '2027-03-15', 'status' => 'pending'], 'Yaklaşıyor'],
        [['amount' => 1000, 'paid_amount' => 0, 'due_date' => '2027-03-01', 'status' => 'overdue'], 'Gecikmiş · 9 gün'],
        [['amount' => 1000, 'paid_amount' => 400, 'due_date' => '2027-03-20', 'status' => 'partial'], 'Kısmi ödendi · 400 / 1.000'],
        [['amount' => 1000, 'paid_amount' => 1000, 'due_date' => '2027-03-01', 'status' => 'paid', 'last_payment_date' => '2027-02-27'], 'Ödendi · 27.02.2027'],
        [['amount' => 1000, 'paid_amount' => 0, 'due_date' => '2027-03-01', 'status' => 'cancelled'], 'İptal'],
    ];
    foreach ($checks as [$r, $want]) {
        if ($badge($r) !== $want) {
            $errors[] = "badge: beklenen «{$want}», gelen «" . $badge($r) . '»';
        }
    }
    if (FinanceV2::money(85000) !== '85.000 ₺' || FinanceV2::normalizeIban('tr12 0006 2000 0000 0000 0000 01') !== 'TR120006200000000000000001' || FinanceV2::normalizeIban('DE1234') !== null) {
        $errors[] = 'money / normalizeIban biçimi hatalı.';
    }

    // 19.7 Özet şerit
    $sum = FinanceV2::summary(['agreed_amount' => 10000], [
        ['amount' => 4000, 'paid_amount' => 4000, 'due_date' => '2027-01-01'],
        ['amount' => 3000, 'paid_amount' => 1000, 'due_date' => '2027-02-01'],
        ['amount' => 3000, 'paid_amount' => 0, 'due_date' => '2027-12-01'],
    ], '2027-03-01');
    if ($sum !== ['agreed' => 10000.0, 'paid' => 5000.0, 'remaining' => 5000.0, 'overdue' => 2000.0]) {
        $errors[] = 'summary Anlaşılan/Ödenen/Kalan/Geciken yanlış: ' . json_encode($sum);
    }

    // 19.8 Rotalar, yetkiler, CSRF, PIN
    $routes = $read('config/routes.php');
    foreach ([
        "'/panel/ogrenci/{id}/finans',      'StudentController@finance'",
        "'/panel/ogrenci/{id}/sozlesme',    'StudentController@contract'",
        "'/panel/ogrenci/{id}/finans/plan',  'FinanceCardController@savePlan'",
        "'/panel/ogrenci/{id}/finans/fiyat', 'FinanceCardController@savePrice'",
        "'/panel/ogrenci/{id}/sozlesme/yukle', 'FinanceCardController@uploadDocument'",
        "'/panel/finans/ayarlar',                  'FinanceSettingsController@index'",
        "'/panel/super-admin/migrasyon/finans-temizle', 'SuperAdminController@wipeFinanceRecords', ['auth', 'role:admin']",
    ] as $needle) {
        if (!str_contains($routes, $needle)) {
            $errors[] = "Rota eksik: {$needle}";
        }
    }
    foreach (['/panel/ogrenci/12/finans', '/panel/ogrenci/12/finans/plan', '/panel/ogrenci/12/sozlesme', '/panel/ogrenci/12/sozlesme/dosya/3', '/panel/finans/ayarlar'] as $fp) {
        if (!PinLock::isFinancePath($fp)) {
            $errors[] = "Finans PIN'i bu yolu korumalı: {$fp}";
        }
    }
    foreach (['/panel/ogrenci/12', '/panel/ogrenciler', '/panel/ogrenci/yeni', '/panel/ogrenci/12/duzenle'] as $np) {
        if (PinLock::isFinancePath($np)) {
            $errors[] = "Finans dışı öğrenci yolu PIN istememeli: {$np}";
        }
    }
    $fc = $read('app/panel/controllers/FinanceCardController.php');
    if (!str_contains($fc, "Auth::requirePermission('finance_price_edit')") || !str_contains($fc, 'gerekçe') || !str_contains($fc, 'FINANCE_PRICE_CHANGE')) {
        $errors[] = 'Fiyat değişikliği finance_price_edit + gerekçe istemeli ve denetime yazılmalı.';
    }
    foreach (['FINANCE_PLAN_FINALIZE', 'FINANCE_PLAN_EDIT', 'FINANCE_EARSIV_TOGGLE', "'finance_update'", 'FinanceV2::validatePlan', 'finfo_file', 'DOC_MAX_BYTES', 'move_uploaded_file', 'realpath'] as $needle) {
        if (!str_contains($fc, $needle)) {
            $errors[] = "FinanceCardController eksik: {$needle}";
        }
    }
    if (str_contains($read('core/FinanceV2.php'), "/uploads/") || !str_contains($read('core/FinanceV2.php'), "/storage/contract_docs")) {
        $errors[] = 'İmzalı sözleşmeler web dışı storage/contract_docs klasöründe tutulmalı.';
    }
    if (!str_contains($read('storage/.htaccess'), 'Deny') && !str_contains($read('storage/.htaccess'), 'denied')) {
        $errors[] = 'storage/ web erişimine kapalı olmalı.';
    }

    // 19.9 Migrasyon kartı + onaylı boşaltma
    $sa = $read('app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'finance_v2'             => FinanceV2::apply(\$db)") || !str_contains($sa, 'financeV2Card(')) {
        $errors[] = 'Migrasyon Merkezi finance_v2 kartını içermeli.';
    }
    if (!preg_match('/function wipeFinanceRecords\(.*?\n    \}/s', $sa, $mw)
        || !str_contains($mw[0], "Auth::requireRole('admin')") || !str_contains($mw[0], 'CSRF::verifyOrFail()')
        || !str_contains($mw[0], 'recentBackupAt') || !str_contains($mw[0], "'BOŞALT'") || !str_contains($mw[0], 'confirm_backup')) {
        $errors[] = 'Finans kayıt boşaltma yalnızca admin + CSRF + yedek + onay kutusu + BOŞALT yazısıyla çalışmalı.';
    }
    if (preg_match('/function apply\(.*?\n    \}/s', $read('core/FinanceV2.php'), $ma) && preg_match('/\b(DELETE|TRUNCATE|DROP)\b/', $ma[0])) {
        $errors[] = 'finance_v2 apply() veri silmemeli.';
    }
    $perms = array_map(static fn(array $p): string => $p[0] . '_' . $p[1], FinanceV2::NEW_PERMS);
    foreach (['finance_price_edit', 'finance_payment_void', 'finance_refund', 'finance_cash_close', 'finance_cash_reopen', 'finance_settings'] as $pn) {
        if (!in_array($pn, $perms, true)) {
            $errors[] = "Yeni yetki eksik: {$pn}";
        }
    }
    if (!str_contains($read('panel/index.php'), 'core/FinanceV2.php')) {
        $errors[] = 'panel/index.php FinanceV2 dosyasını yüklemeli.';
    }

    // 19.10 Görünüm ve menü
    $show = $read('app/panel/views/students/show.php');
    if (!str_contains($show, "_finance_v2.php") || !str_contains($show, "_contract_v2.php") || !str_contains($show, '$cardTabs')) {
        $errors[] = 'Öğrenci kartı Finans v2 ve Sözleşme sekmelerini göstermeli.';
    }
    $fv = $read('app/panel/views/students/_finance_v2.php');
    foreach (['Ücret', 'Ödenen', 'Kalan', 'Geciken', 'Taksitlendir', 'Tekrar hesapla', 'Kesinleştir', 'Taksitleri düzenle', 'e-Arşiv'] as $needle) {
        if (!str_contains($fv, $needle)) {
            $errors[] = "Finans sekmesinde eksik: {$needle}";
        }
    }
    // v68: yer tutucu yerine doldurulmuş kayıt sözleşmesi (57. bölüm ayrıntılı denetler)
    if (!str_contains($read('app/panel/views/students/_contract_v2.php'), '/sozlesme/yazdir')) {
        $errors[] = 'Sözleşme sekmesi sözleşme çıktısına bağlanmalı.';
    }
    if (substr_count($read('config/navigation.php'), "'/panel/finans/ayarlar'") < 3) {
        $errors[] = 'Finans Ayarları menüsü admin, yönetici ve muhasebe Finans bölümünde olmalı.';
    }
    $js = $read('assets/panel/js/finance-plan.js');
    if (!str_contains($js, 'function splitEven') || !str_contains($js, 'function recalc') || !str_contains($js, '_csrf_token')) {
        $errors[] = 'finance-plan.js bölme/yeniden hesaplama ve CSRF içermeli.';
    }

    return ['errors' => $errors, 'note' => 'Tam lira bölme, peşinat, sabit satır, plan doğrulama, rozetler, özet, rotalar/PIN, migrasyon kartı ve onaylı boşaltma doğrulandı'];
});

$runSection(20, 'Finans v2 — 5b: Ödemeler, Makbuz, İade & Kaydı Kapat (v26)', function (): array {
    $errors = [];
    $read = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);

    // 20.1 Otomatik dağıtım: sıra korunur, fazlası avans
    $open = [['id' => 11, 'remaining' => 30000], ['id' => 12, 'remaining' => 13750], ['id' => 13, 'remaining' => 13750]];
    $a = FinancePayments::allocate(40000, $open);
    if (!$a['ok'] || $a['allocs'] !== [11 => 30000, 12 => 10000] || $a['credit'] !== 0) {
        $errors[] = 'allocate otomatik: en eski satırdan başlayıp sırayla kapatmalı.';
    }
    $a = FinancePayments::allocate(60000, $open);
    if (!$a['ok'] || array_sum($a['allocs']) !== 57500 || $a['credit'] !== 2500) {
        $errors[] = 'allocate otomatik: kalan borçtan fazlası avans olmalı.';
    }
    $a = FinancePayments::allocate(5000, []);
    if (!$a['ok'] || $a['allocs'] !== [] || $a['credit'] !== 5000) {
        $errors[] = 'allocate: açık satır yoksa tamamı avans olmalı.';
    }
    if (FinancePayments::allocate(0, $open)['ok'] || FinancePayments::allocate(-5, $open)['ok']) {
        $errors[] = 'allocate: sıfır/eksi tutar reddedilmeli.';
    }

    // 20.2 Elle dağıtım: satır kalanını, toplam tutarı aşamaz; yabancı satır yok
    $m = FinancePayments::allocate(20000, $open, [13 => '5.000', 11 => '10000', 12 => '']);
    if (!$m['ok'] || $m['allocs'] !== [11 => 10000, 13 => 5000] || $m['credit'] !== 5000) {
        $errors[] = 'allocate elle: plan sırasını korumalı, boşları atlamalı, artanı avans yapmalı.';
    }
    foreach ([[20000, [12 => 14000]], [10000, [11 => 6000, 12 => 6000]], [10000, [99 => 1000]], [10000, [11 => '-5']]] as [$amt, $man]) {
        if (FinancePayments::allocate($amt, $open, $man)['ok']) {
            $errors[] = 'allocate elle: geçersiz dağıtım reddedilmeli (' . json_encode($man) . ').';
        }
    }

    // 20.3 Tutar yazısı, iade no, telefon, dağıtım özeti
    foreach ([12500 => 'On iki bin beş yüz Türk Lirası', 1000 => 'Bin Türk Lirası', 0 => 'Sıfır Türk Lirası', 1001 => 'Bin bir Türk Lirası', 2300000 => 'İki milyon üç yüz bin Türk Lirası', 85000 => 'Seksen beş bin Türk Lirası'] as $n => $w) {
        $got = FinancePayments::amountToWords($n);
        if ($got !== $w) {
            $errors[] = "amountToWords({$n}) = {$got}, beklenen {$w}";
        }
    }
    if (FinancePayments::upper('ilk ödeme ışık') !== 'İLK ÖDEME IŞIK') {
        $errors[] = 'upper Türkçe büyük harf yapmalı (i→İ, ı→I).';
    }
    if (FinancePayments::refundNumber('MKB-202612-00012') !== 'IAD-202612-00012') {
        $errors[] = 'refundNumber MKB- önekini IAD- yapmalı.';
    }
    foreach (['0532 123 45 67' => '905321234567', '5321234567' => '905321234567', '+90 532 123 45 67' => '905321234567', '00905321234567' => '905321234567', '0212 123 45 67' => null, '' => null] as $in => $want) {
        if (FinancePayments::waPhone((string) $in) !== $want) {
            $errors[] = "waPhone('{$in}') beklenen " . var_export($want, true);
        }
    }
    $txt = FinancePayments::allocationText('pesinat:0:30000|taksit:1:1000');
    if (!str_contains($txt, 'Peşinat') || !str_contains($txt, '1. Taksit') || substr_count($txt, '₺') !== 2) {
        $errors[] = 'allocationText satır adlarını ve tutarları yazmalı: ' . $txt;
    }

    // 20.4 Ekstre: aynı gün borç→ödeme→iade, yürüyen bakiye, avans eksi
    $st = FinancePayments::buildStatement([
        ['date' => '2026-12-12', 'type' => 'odeme', 'label' => 'Ödeme', 'debit' => 0, 'credit' => 35000],
        ['date' => '2026-12-12', 'type' => 'borc', 'label' => 'Peşinat', 'debit' => 30000, 'credit' => 0],
        ['date' => '2027-01-31', 'type' => 'borc', 'label' => '1. Taksit', 'debit' => 13750, 'credit' => 0],
        ['date' => '2026-12-20', 'type' => 'iade', 'label' => 'Geri ödeme', 'debit' => 1000, 'credit' => 0],
    ]);
    if (array_column($st['rows'], 'balance') !== [30000.0, -5000.0, -4000.0, 9750.0] || $st['balance'] !== 9750.0 || $st['debit'] !== 44750.0 || $st['credit'] !== 35000.0) {
        $errors[] = 'buildStatement sıralama/yürüyen bakiye hatalı: ' . json_encode(array_column($st['rows'], 'balance'));
    }

    // 20.5 Defter: iptal, avans, iade etiketi, en yeni önce
    $lg = FinancePayments::ledger(
        [['id' => 1, 'payment_date' => '2026-12-10', 'created_at' => '', 'receipt_number' => 'MKB-1', 'receipt_no' => '', 'amount_paid' => 5000, 'allocated' => 4000, 'is_void' => 1, 'void_reason' => 'yanlış']],
        [['id' => 2, 'refund_date' => '2026-12-11', 'created_at' => '', 'receipt_number' => 'IAD-1', 'amount' => 500, 'is_close' => 1, 'is_void' => 0, 'void_reason' => '', 'reason' => 'ayrıldı']]
    );
    if (count($lg) !== 2 || $lg[0]['kind'] !== 'iade' || $lg[0]['rows'] !== 'Kayıt kapatma iadesi' || !$lg[1]['void'] || $lg[1]['avans'] !== 1000.0) {
        $errors[] = 'ledger ödeme/iade birleşimi, iptal ve avans alanları hatalı.';
    }

    // 20.6 Rotalar + yetkiler + CSRF
    $routes = $read('config/routes.php');
    foreach ([
        "post('/panel/ogrenci/{id}/finans/odeme'", "post('/panel/ogrenci/{id}/finans/odeme/{pid}/iptal'", "post('/panel/ogrenci/{id}/finans/iade'",
        "post('/panel/ogrenci/{id}/finans/iade/{rid}/iptal'", "post('/panel/ogrenci/{id}/finans/kapat'", "get( '/panel/ogrenci/{id}/finans/makbuz/{pid}'",
        "get( '/panel/ogrenci/{id}/finans/iade-makbuz/{rid}'", "post('/panel/ogrenci/{id}/finans/paylas-kayit'", "get( '/panel/ogrenci/{id}/finans/ekstre'",
    ] as $r) {
        if (!str_contains($routes, $r)) {
            $errors[] = "Rota eksik: {$r}";
        }
    }
    $pc = $read('app/panel/controllers/FinancePaymentController.php');
    foreach (['storePayment' => 'finance_create', 'voidPayment' => 'finance_payment_void', 'storeRefund' => 'finance_refund', 'voidRefund' => 'finance_payment_void', 'close' => 'finance_close'] as $fn => $perm) {
        if (!preg_match('/function ' . $fn . '\(.*?\n    \}/s', $pc, $mm) || !str_contains($mm[0], 'CSRF::verifyOrFail()') || !str_contains($mm[0], $perm)) {
            $errors[] = "FinancePaymentController::{$fn} CSRF + {$perm} denetlemeli.";
        }
    }
    foreach (['FINANCE_PAYMENT', 'FINANCE_PAYMENT_VOID', 'FINANCE_REFUND', 'FINANCE_CLOSE', 'FINANCE_SHARE'] as $ev) {
        if (!str_contains($pc, "'{$ev}'")) {
            $errors[] = "Denetim günlüğü olayı eksik: {$ev}";
        }
    }
    foreach (['/panel/ogrenci/7/finans/odeme', '/panel/ogrenci/7/finans/makbuz/3', '/panel/ogrenci/7/finans/ekstre', '/panel/ogrenci/7/finans/kapat'] as $fp) {
        if (!PinLock::isFinancePath($fp)) {
            $errors[] = "Finans PIN'i bu yolu korumalı: {$fp}";
        }
    }

    // 20.7 Migrasyon: 5b eksikleri kartı «uygulanmadı» gösterir; veri silmez; boşaltma sırası
    $fp5 = $read('core/FinancePayments.php');
    if (!preg_match('/function applySchema\(.*?\n    \}/s', $fp5, $ma) || preg_match('/\b(DELETE|TRUNCATE|DROP)\b/', $ma[0])) {
        $errors[] = 'FinancePayments::applySchema veri silmemeli.';
    }
    foreach (['payment_allocations', 'refunds', 'cash_movements', 'finance_share_logs', 'is_void', 'balance_after', 'closed_at'] as $needle) {
        if (!str_contains($fp5, $needle)) {
            $errors[] = "5b şeması eksik: {$needle}";
        }
    }
    $f2 = $read('core/FinanceV2.php');
    if (!str_contains($f2, 'missing_5b') || !str_contains($f2, 'FinancePayments::applySchema')) {
        $errors[] = 'finance_v2 kartı 5b tablolarını da kurmalı ve eksiklerini göstermeli.';
    }
    $wt = array_keys(FinanceV2::WIPE_TABLES);
    foreach (['payment_allocations', 'refunds', 'cash_movements'] as $t) {
        $pi = array_search('payments', $wt, true);
        $ti = array_search($t, $wt, true);
        if ($ti === false || $pi === false || $ti > $pi) {
            $errors[] = "Boşaltma listesinde {$t}, payments'tan önce olmalı.";
        }
    }
    if (!str_contains($read('panel/index.php'), 'core/FinancePayments.php')) {
        $errors[] = 'panel/index.php FinancePayments dosyasını yüklemeli.';
    }
    if (!str_contains($fp5, 'FOR UPDATE') || !str_contains($fp5, 'beginTransaction')) {
        $errors[] = 'Ödeme kaydı işlem + satır kilidiyle yazılmalı.';
    }
    if (str_contains($read('app/panel/controllers/PaymentController.php'), 'FinancePayments::ready') === false) {
        $errors[] = 'Eski ödeme ekranı v2 planlarına ödeme almamalı.';
    }

    // 20.8 Görünümler
    // v35: «Kaydı kapat» Ödemeler başlığından öğrenci Düzenle formuna taşındı (_finance_close_modal.php)
    $v = $read('app/panel/views/students/_finance_payments.php') . $read('app/panel/views/students/_finance_close_modal.php');
    foreach (['Ödeme al', 'Geri ödeme', 'Kaydı kapat', 'Hesap ekstresi', 'finPayModal', 'finCloseModal', 'finVoidModal', 'WhatsApp', 'CSRF::field()'] as $needle) {
        if (!str_contains($v, $needle)) {
            $errors[] = "Ödemeler bölümünde eksik: {$needle}";
        }
    }
    foreach (['app/panel/views/finance/receipt_v2.php', 'app/panel/views/finance/statement.php', 'app/panel/views/students/_finance_refund_fields.php'] as $f) {
        if (!is_file(APP_ROOT . '/' . $f)) {
            $errors[] = "Görünüm eksik: {$f}";
        }
    }
    $js = $read('assets/panel/js/finance-payments.js');
    if (!str_contains($js, 'wa.me') || !str_contains($js, 'toBlob') || !str_contains($js, 'paylas-kayit')) {
        $errors[] = 'finance-payments.js makbuz resmini üretip WhatsApp ile paylaşmalı ve paylaşımı kaydetmeli.';
    }
    if (preg_match('/sms_logs|password/i', $pc . $fp5)) {
        $errors[] = 'Ödeme kodu sms_logs veya şifre alanlarına dokunmamalı.';
    }

    return ['errors' => $errors, 'note' => 'Otomatik/elle dağıtım, avans, tutar yazısı, ekstre bakiyesi, defter, rotalar/yetki/CSRF/PIN, migrasyon ve görünümler doğrulandı'];
});

// =========================================================================
// 21. Türkçe BÜYÜK HARF veri girişi (v27): TrUpper, istek normalizasyonu, istemci betiği, migrasyon kartı
// =========================================================================
$runSection(21, 'Türkçe BÜYÜK HARF Veri Girişi (v27)', function (): array {
    $errors = [];
    $read = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);
    require_once APP_ROOT . '/core/TrUpper.php';

    // 20.1 Türkçe dönüşüm
    $cases = [
        ['istanbul ılgaz', false, 'İSTANBUL ILGAZ'],
        ['şeyma çağrı öğün ülkü', false, 'ŞEYMA ÇAĞRI ÖĞÜN ÜLKÜ'],
        ['  ali   veli  ', false, 'ALİ VELİ'],
        ["satır bir\nsatır  iki ", true, "SATIR BİR\nSATIR İKİ"],
        ["i\u{0307}lk", false, 'İLK'],
        ['İZMİR', false, 'İZMİR'],
    ];
    foreach ($cases as [$in, $multi, $want]) {
        $got = TrUpper::text($in, $multi);
        if ($got !== $want) {
            $errors[] = 'TrUpper::text(' . var_export($in, true) . ') = ' . var_export($got, true) . " (beklenen {$want})";
        }
    }
    if (TrUpper::text(null) !== '' || TrUpper::text(12) !== '12' || TrUpper::nullable(null) !== null || TrUpper::nullable(' ali ') !== 'ALİ') {
        $errors[] = 'TrUpper::text/nullable boş ve sayı değerlerini doğru işlemeli.';
    }

    // 20.2 POST normalizasyonu: yalnız serbest metin anahtarları
    $post = [
        'first_name' => 'ılayda', 'last_name' => 'işık', 'email' => 'ali@ornek.com', 'password' => 'gizliSifre',
        'username' => 'ali.veli', 'phone' => '0532', 'seans' => 'cumartesi 10:00', 'school_grade' => 'lise',
        'notes' => "not bir\nnot iki", 'pin' => 'abcd', 'teacher_note' => 'iyi',
        'rows' => [['first_name' => 'mehmet', 'email' => 'x@y.com'], ['first_name' => 'ayşe']],
    ];
    $n = TrUpper::normalizePost($post, '/panel/ogrenci/kaydet');
    $want = ['first_name' => 'ILAYDA', 'last_name' => 'İŞIK', 'email' => 'ali@ornek.com', 'password' => 'gizliSifre',
             'username' => 'ali.veli', 'seans' => 'cumartesi 10:00', 'school_grade' => 'lise',
             'notes' => "NOT BİR\nNOT İKİ", 'pin' => 'abcd', 'teacher_note' => 'İYİ'];
    foreach ($want as $k => $v) {
        if (($n[$k] ?? null) !== $v) {
            $errors[] = "normalizePost[{$k}] = " . var_export($n[$k] ?? null, true) . ' (beklenen ' . var_export($v, true) . ')';
        }
    }
    if (($n['rows'][0]['first_name'] ?? '') !== 'MEHMET' || ($n['rows'][1]['first_name'] ?? '') !== 'AYŞE' || ($n['rows'][0]['email'] ?? '') !== 'x@y.com') {
        $errors[] = 'İç içe dizilerde (rows[0][first_name]) büyütme yapılmalı, e-posta korunmalı.';
    }
    foreach (['/panel/giris', '/panel/sifre-degistir', '/panel/profil/sifre', '/panel/mesaj/gonder', '/panel/duyuru/kaydet',
              '/panel/website/kaydet', '/panel/sms/gonder', '/panel/super-admin/rol/ekle', '/panel/feedback'] as $skip) {
        if (TrUpper::normalizePost(['name' => 'deneme', 'content' => 'metin'], $skip) !== ['name' => 'deneme', 'content' => 'metin']) {
            $errors[] = "Muaf yol büyütülmemeli: {$skip}";
        }
    }
    foreach (['/panel/ogrenci/5/guncelle', '/panel/ogretmenler/toplu', '/panel/kayit'] as $p) {
        if (TrUpper::pathSkipped($p)) {
            $errors[] = "Veri giriş yolu muaf olmamalı: {$p}";
        }
    }

    // 20.3 Mevcut veri hedefleri kritik kolon içermemeli
    foreach ([TrUpper::DB_TARGETS, TrUpper::BURS_TARGETS] as $targets) {
        foreach ($targets as $table => $cols) {
            foreach (array_keys($cols) as $col) {
                if (preg_match('/(pass|sifre|pin|email|username|token|phone|telefon|tc_no|seans|sinif|url)/i', $col)) {
                    $errors[] = "Dönüşüm hedefinde kritik kolon: {$table}.{$col}";
                }
            }
        }
    }
    if (isset(TrUpper::DB_TARGETS['users']['username']) || isset(TrUpper::DB_TARGETS['announcements']) || isset(TrUpper::DB_TARGETS['messages'])) {
        $errors[] = 'Kullanıcı adı, duyuru ve mesajlar dönüştürülmemeli.';
    }

    // 20.4 Kablolama: ön denetleyici, istemci betiği, muaf formlar
    if (!str_contains($read('panel/index.php'), 'TrUpper::normalizeRequest(')) {
        $errors[] = 'panel/index.php POST verisini TrUpper::normalizeRequest ile büyütmeli.';
    }
    $js = $read('assets/panel/js/tr-upper.js');
    if (!str_contains($js, "toLocaleUpperCase('tr-TR')") || !str_contains($js, 'data-buyuk-harf') || !str_contains($js, "'formdata'")) {
        $errors[] = 'tr-upper.js Türkçe büyütme, data-buyuk-harf istisnası ve formdata yakalaması içermeli.';
    }
    foreach (['app/panel/views/layouts/main.php', 'app/views/bursluluk.php', 'app/panel/views/auth/register.php'] as $v) {
        if (!str_contains($read($v), 'tr-upper.js')) {
            $errors[] = "{$v} tr-upper.js yüklemeli.";
        }
    }
    foreach (['app/panel/views/auth/login.php', 'app/panel/views/website/index.php', 'app/panel/views/messages/compose.php',
              'app/panel/views/sms/compose.php', 'app/panel/views/admin/roles.php', 'app/panel/views/announcements/form.php'] as $v) {
        if (!str_contains($read($v), 'data-buyuk-harf="hayir"')) {
            $errors[] = "{$v} formu büyük harf kuralından muaf olmalı (data-buyuk-harf=\"hayir\").";
        }
    }
    $stu = $read('app/panel/controllers/StudentController.php');
    if (preg_match_all('/(?<![_\w])strtoupper\(/', $stu) > 1) {
        $errors[] = 'StudentController: Türkçe metinde strtoupper yerine TrUpper::text kullanılmalı (yalnız kan grubu istisna).';
    }

    // 20.5 Migrasyon kartı: yedek şartı
    $sa = $read('app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'uppercase_data'         => \$this->applyUppercaseDataMigration(\$db)") || !str_contains($sa, 'uppercaseDataCard(')) {
        $errors[] = 'Migrasyon Merkezi uppercase_data kartını içermeli.';
    }
    if (!preg_match('/function applyUppercaseDataMigration\(.*?\n    \}/s', $sa, $m)
        || substr_count($m[0], 'recentBackupAt') < 2) {
        $errors[] = 'uppercase_data yalnızca son 24 saatte indirilmiş yedekle çalışmalı (ana + bursluluk).';
    }

    return ['errors' => $errors, 'note' => 'Türkçe dönüşüm, anahtar beyaz listesi, muaf yollar, istemci betiği, muaf formlar ve yedek şartlı migrasyon kartı doğrulandı'];
});

// =========================================================================
// 22. Finans v2 — 5c: kasa ekranı, gün sonu kapanışı, transfer, borçlular, tahsilatlar, menü
// =========================================================================
$runSection(22, 'Finans v2 — 5c: Kasa, Gün Sonu, Borçlular & Tahsilatlar (v28)', function (): array {
    $errors = [];
    $read = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);

    // 22.1 Gün özeti: devreden + giriş − çıkış
    $s = FinanceCash::daySummary([1 => 1000, 2 => 0], [
        ['account_id' => 1, 'direction' => 'giris', 'amount' => 500],
        ['account_id' => 1, 'direction' => 'cikis', 'amount' => 200],
        ['account_id' => 2, 'direction' => 'giris', 'amount' => 300],
        ['account_id' => 3, 'direction' => 'cikis', 'amount' => 50],
    ]);
    if (($s[1]['closing'] ?? null) !== 1300.0 || ($s[2]['closing'] ?? null) !== 300.0 || ($s[3]['closing'] ?? null) !== -50.0) {
        $errors[] = 'daySummary: kapanış = devreden + giriş − çıkış olmalı (devri olmayan hesap 0 ile başlar).';
    }
    if (FinanceCash::signed('giris', 10) !== 10.0 || FinanceCash::signed('cikis', 10) !== -10.0) {
        $errors[] = 'signed: giriş artı, çıkış eksi olmalı.';
    }

    // 22.2 Kapanış satırları: boş sayım beklenen kabul edilir, fark mutlak toplanır
    $c = FinanceCash::closingLines([1 => ['closing' => 1300.0], 2 => ['closing' => 300.0]], [1 => '1.250', 2 => '']);
    if (($c['lines'][1]['difference'] ?? null) !== -50.0 || ($c['lines'][2]['counted'] ?? null) !== 300.0 || $c['diff'] !== 50.0) {
        $errors[] = 'closingLines: sayılan − beklenen farkı ve boş sayım = beklenen olmalı.';
    }

    // 22.3 Ödeme sorgu parçaları: v2 ödemesi (installment_id NULL) ve iptaller
    $p = FinanceCash::paySqlParts('p', true, true);
    if (!str_contains($p['join'], 'LEFT JOIN installments p_i') || !str_contains($p['contract'], 'COALESCE(p.contract_id') || $p['active'] !== 'p.is_void = 0') {
        $errors[] = 'paySqlParts (v2): LEFT JOIN, COALESCE sözleşme ve iptal filtresi olmalı.';
    }
    $p = FinanceCash::paySqlParts('x', false, false);
    if ($p['contract'] !== 'x_i.contract_id' || $p['active'] !== '1=1') {
        $errors[] = 'paySqlParts (eski şema): taksit üzerinden sözleşme, filtre yok olmalı.';
    }

    // 22.4 Tahsilat ve borçlu toplamları
    $t = FinanceCash::collectionTotals([
        ['kind' => 'odeme', 'amount' => 1000, 'method_name' => 'NAKİT', 'account_name' => 'KASA', 'user_name' => 'A'],
        ['kind' => 'odeme', 'amount' => 500, 'method_name' => 'KART', 'account_name' => 'POS', 'user_name' => 'A', 'is_void' => 1],
        ['kind' => 'iade', 'amount' => 200, 'method_name' => 'NAKİT', 'account_name' => 'KASA', 'user_name' => 'B'],
    ]);
    if ($t['totals']['in'] !== 1000.0 || $t['totals']['out'] !== 200.0 || $t['totals']['net'] !== 800.0
        || $t['totals']['void_count'] !== 1 || ($t['by_method']['NAKİT'] ?? null) !== 800.0 || isset($t['by_method']['KART'])) {
        $errors[] = 'collectionTotals: iptal sayılmamalı, iade eksi yazılmalı.';
    }
    $d = FinanceCash::debtorTotals([['remaining' => 5000, 'overdue' => 0], ['remaining' => 3000, 'overdue' => 1500]]);
    if ($d['remaining'] !== 8000.0 || $d['overdue'] !== 1500.0 || $d['overdue_count'] !== 1 || $d['count'] !== 2) {
        $errors[] = 'debtorTotals: kalan, geciken ve geciken öğrenci sayısı yanlış.';
    }
    if (trim(FinanceCash::sourceLabel('gider')) === '' || FinanceCash::sourceLabel('bilinmeyen_kaynak') === '') {
        $errors[] = 'sourceLabel: kaynak etiketi boş olmamalı.';
    }

    // 22.5 Şema: veri silmez, boşaltma sırası doğru
    $src = $read('core/FinanceCash.php');
    if (preg_match('/function applySchema.*?\n    }\n/s', $src, $mm) && preg_match('/\b(DELETE|TRUNCATE|DROP)\b/i', $mm[0])) {
        $errors[] = 'FinanceCash::applySchema veri silen/tablo düşüren komut içermemeli.';
    }
    $keys = array_keys(FinanceV2::WIPE_TABLES);
    $pos = array_flip($keys);
    foreach (['cash_closing_lines', 'cash_closings', 'cash_transfers', 'cash_movements'] as $tbl) {
        if (!isset($pos[$tbl])) {
            $errors[] = "FinanceV2::WIPE_TABLES '{$tbl}' içermeli.";
        }
    }
    if (isset($pos['cash_closing_lines'], $pos['cash_closings'], $pos['cash_movements'])
        && !($pos['cash_closing_lines'] < $pos['cash_closings'] && $pos['cash_closings'] < $pos['cash_movements'])) {
        $errors[] = 'WIPE_TABLES: kapanış satırları → kapanışlar → hareketler sırasıyla boşaltılmalı.';
    }
    if (!str_contains($read('core/FinanceV2.php'), 'FinanceCash::applySchema')) {
        $errors[] = 'Finans v2 kartı FinanceCash::applySchema çağırmalı.';
    }
    if (!str_contains($read('core/FinancePayments.php'), 'FinanceCash::assertOpen')) {
        $errors[] = 'Ödeme kasa hareketi kapalı güne yazılmamalı (assertOpen).';
    }

    // 22.6 Rotalar, PIN ve modül yetkisi
    $routes = $read('config/routes.php');
    foreach (["'/panel/kasa'", "'/panel/kasa/kapat'", "'/panel/kasa/kapanis/{id}/ac'", "'/panel/kasa/transfer'", "'/panel/finans/borclular'", "'/panel/finans/tahsilatlar'"] as $r) {
        if (!str_contains($routes, $r)) {
            $errors[] = "Rota eksik: {$r}";
        }
    }
    if (!PinLock::isFinancePath('/panel/kasa') || !PinLock::isFinancePath('/panel/kasa/kapat')) {
        $errors[] = 'Kasa yolları PIN finans kalıbında olmalı.';
    }
    if (!str_contains($read('middleware/RoleMiddleware.php'), "'/panel/kasa'")) {
        $errors[] = "RoleMiddleware::modulePermission '/panel/kasa' içermeli.";
    }

    // 22.7 Yazma uçları: CSRF + doğru yetki
    $ctl = $read('app/panel/controllers/FinanceCashController.php');
    $need = [
        'storeManual' => 'finance_create', 'voidManual' => 'finance_payment_void',
        'storeTransfer' => 'finance_create', 'voidTransfer' => 'finance_payment_void',
        'close' => 'finance_cash_close', 'reopen' => 'finance_cash_reopen',
    ];
    foreach ($need as $m => $perm) {
        if (!preg_match('/function ' . $m . '\(.*?(?=\n    (?:public|private|protected) function|\z)/s', $ctl, $mm)) {
            $errors[] = "FinanceCashController::{$m} bulunamadı.";
            continue;
        }
        if (!str_contains($mm[0], 'CSRF::verifyOrFail()') || !str_contains($mm[0], "requirePermission('{$perm}')")) {
            $errors[] = "FinanceCashController::{$m} CSRF ve '{$perm}' yetkisi denetlemeli.";
        }
    }

    // 22.8 Gider/maaş kasa bağı
    foreach (['app/panel/controllers/ExpenseController.php', 'app/panel/controllers/SalaryController.php'] as $f) {
        $x = $read($f);
        if (!str_contains($x, 'FinanceCash::syncSource') || !str_contains($x, 'FinanceCash::voidSource')) {
            $errors[] = "{$f} kasa hareketini senkronlamalı (syncSource/voidSource).";
        }
    }
    foreach (['core/FrontDesk', 'app/panel/controllers/KurucuController'] as $cn) { // v95: Önbüro panosu FrontDesk'te
        if (!str_contains($read("{$cn}.php"), 'FinanceCash::paySql')) {
            $errors[] = "{$cn} pano toplamları iptalleri dışlamalı ve v2 ödemelerini saymalı (paySql).";
        }
    }

    // 22.9 Menü: kart çalışınca Kasa/Borçlular gelir, eski Sözleşmeler/Taksitler gizlenir
    $flat = static function (array $sections): array {
        $u = [];
        foreach ($sections as $sec) {
            foreach ($sec['items'] ?? [] as $it) {
                $u[] = $it['url'] ?? '';
            }
        }
        return $u;
    };
    FinanceCash::$navReady = true;
    $on = $flat(get_navigation('admin'));
    FinanceCash::$navReady = false;
    $off = $flat(get_navigation('admin'));
    FinanceCash::$navReady = null;
    $has = static fn(array $u, string $needle): bool => (bool) array_filter($u, static fn($x) => str_contains((string) $x, $needle));
    if (!$has($on, '/panel/kasa') || !$has($on, '/panel/finans/borclular') || $has($on, '/panel/sozlesmeler')) {
        $errors[] = 'Menü (kart sonrası): Kasa ve Borçlular görünmeli, eski Sözleşmeler gizlenmeli.';
    }
    if ($has($off, '/panel/kasa') || !$has($off, '/panel/sozlesmeler')) {
        $errors[] = 'Menü (kart öncesi): eski Sözleşmeler kalmalı, Kasa görünmemeli.';
    }

    foreach (['finance/cash.php', 'finance/cash_closing_print.php', 'finance/debtors.php', 'finance/collections.php'] as $v) {
        if (!is_file(APP_ROOT . '/app/panel/views/' . $v)) {
            $errors[] = "Görünüm eksik: {$v}";
        }
    }

    return ['errors' => $errors, 'note' => 'gün özeti, kapanış farkı, tahsilat/borçlu toplamları, rotalar, yetkiler, menü'];
});

// =========================================================================
// 23. Finans v2 — 5d: SMS ödeme hatırlatmaları (kurallar, plan, cron, yedek yol, elle SMS)
// =========================================================================
$runSection(23, 'Finans v2 — 5d: SMS Ödeme Hatırlatmaları (v29)', function (): array {
    $errors = [];
    $read = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);

    // 23.1 Varsayılanlar: otomatik gönderim kapalı, örnek kurallar kapalı eklenir
    if (FinanceReminders::DEFAULTS['auto_enabled'] !== '0') {
        $errors[] = 'Otomatik SMS gönderimi varsayılan olarak KAPALI olmalı.';
    }
    if (!preg_match('/INSERT INTO finance_reminder_rules[^;]*VALUES \(\?, \?, \?, \?, 0,/', $read('core/FinanceReminders.php'))) {
        $errors[] = 'Örnek hatırlatma kuralları kapalı (is_active=0) eklenmeli.';
    }

    // 23.2 Saf yardımcılar
    if (FinanceReminders::normalizePhone('+90 532 111 22 33') !== '05321112233'
        || FinanceReminders::normalizePhone('5321112233') !== '05321112233'
        || FinanceReminders::normalizePhone('0212 111 22 33') !== '') {
        $errors[] = 'normalizePhone: yalnız Türk cep numarası 05XXXXXXXXX biçimine çevrilmeli.';
    }
    if (FinanceReminders::smsMoney(1250.4) !== '1.250 TL') {
        $errors[] = 'smsMoney: «1.250 TL» biçiminde tam lira olmalı.';
    }
    if (FinanceReminders::render('Sayın {veli}, {tutar} {bilinmeyen}', ['veli' => 'AYŞE', 'tutar' => '5 TL']) !== 'Sayın AYŞE, 5 TL {bilinmeyen}') {
        $errors[] = 'render: değişkenler doldurulmalı, bilinmeyen değişken olduğu gibi kalmalı.';
    }
    $p1 = FinanceReminders::smsParts(str_repeat('a', 160));
    $p2 = FinanceReminders::smsParts(str_repeat('ş', 156));
    if ($p1['parts'] !== 1 || $p2['parts'] !== 2 || !$p2['turkish']) {
        $errors[] = 'smsParts: 160 Latin karakter tek SMS, 156 Türkçe karakter iki SMS sayılmalı.';
    }

    // 23.3 Kural eşleşmesi ve telafi penceresi
    $due = '2027-01-10';
    $m = [
        ['once', 3, '2027-01-07', true], ['once', 3, '2027-01-09', true], ['once', 3, '2027-01-10', false], ['once', 3, '2027-01-06', false],
        ['gun', 0, '2027-01-10', true], ['gun', 0, '2027-01-11', false],
        ['sonra', 3, '2027-01-13', true], ['sonra', 3, '2027-01-15', true], ['sonra', 3, '2027-01-16', false],
    ];
    foreach ($m as [$t, $d, $today, $want]) {
        if (FinanceReminders::ruleMatches($t, $d, $due, $today) !== $want) {
            $errors[] = "ruleMatches({$t}, {$d}) {$today}: " . ($want ? 'uymalı' : 'uymamalı') . '.';
        }
    }

    // 23.4 Plan: tek kural seçimi, birleştirme, günlük sınır, telefonsuz satır
    $rules = [
        ['id' => 1, 'trigger_type' => 'once', 'days' => 3, 'template' => 'Sayın {veli}, {ogrenci} {taksit} {tutar} {vade} {kurum}'],
        ['id' => 2, 'trigger_type' => 'sonra', 'days' => 3, 'template' => 'GECİKME {veli} {ogrenci} {tutar} {gecikme_gun} {kalan_borc}'],
    ];
    $g = [['name' => 'AYŞE YILMAZ', 'phone' => '0532 111 22 33'], ['name' => 'ALİ YILMAZ', 'phone' => '05441112233']];
    $cands = [
        ['installment_id' => 10, 'contract_id' => 1, 'student_id' => 1, 'student_name' => 'ECE YILMAZ', 'due_date' => '2027-01-10',
         'remaining' => 1000, 'kind' => 'taksit', 'installment_no' => 2, 'contract_remaining' => 5000, 'guardians' => $g, 'rules' => [$rules[0]]],
        ['installment_id' => 20, 'contract_id' => 2, 'student_id' => 2, 'student_name' => 'CAN YILMAZ', 'due_date' => '2027-01-04',
         'remaining' => 500, 'kind' => 'taksit', 'installment_no' => 1, 'contract_remaining' => 2000, 'guardians' => $g, 'rules' => [$rules[1], $rules[0]]],
        ['installment_id' => 30, 'contract_id' => 3, 'student_id' => 3, 'student_name' => 'TELEFONSUZ', 'due_date' => '2027-01-10',
         'remaining' => 100, 'kind' => 'taksit', 'installment_no' => 1, 'contract_remaining' => 100, 'guardians' => [], 'rules' => [$rules[0]]],
    ];
    $s = FinanceReminders::DEFAULTS;
    $pl = FinanceReminders::plan($cands, $s, '2027-01-07');
    if (count($pl['messages']) !== 1 || ($pl['messages'][0]['phone'] ?? '') !== '05321112233' || $pl['deferred'] !== 1) {
        $errors[] = 'plan: birincil veliye günde 1 mesaj gitmeli, en geç hedefli (gecikme) kuralı önce gelmeli, diğeri ertelenmeli.';
    } else {
        $msg = $pl['messages'][0]['message'];
        if (!str_starts_with($msg, 'GECİKME AYŞE YILMAZ CAN YILMAZ 500 TL 3 2.000 TL') || str_contains($msg, 'ECE YILMAZ')) {
            $errors[] = 'plan: farklı kuralların satırları tek mesajda karışmamalı.';
        }
    }
    $same = $cands;
    $same[1]['rules'] = [$rules[0]];
    $same[1]['due_date'] = '2027-01-09';
    $pl2 = FinanceReminders::plan($same, $s, '2027-01-07');
    $msg2 = $pl2['messages'][0]['message'] ?? '';
    if (count($pl2['messages']) !== 1 || !str_contains($msg2, 'ECE YILMAZ, CAN YILMAZ') && !str_contains($msg2, 'CAN YILMAZ, ECE YILMAZ') || !str_contains($msg2, '1.500 TL') || !str_contains($msg2, '09.01.2027')) {
        $errors[] = 'plan: aynı kuralın aynı numaraya giden satırları tek mesajda birleşmeli (toplam tutar, en yakın vade).';
    }
    if (count($pl['skipped']) !== 1 || ($pl['skipped'][0]['reason'] ?? '') !== 'veli telefonu yok') {
        $errors[] = 'plan: telefonu olmayan satır «veli telefonu yok» ile atlanmalı.';
    }
    if (count($pl['superseded']) !== 1 || (int) $pl['superseded'][0]['rule_id'] !== 1) {
        $errors[] = 'plan: aynı satıra aynı gün uyan ikinci kural tekrar gönderilmemeli (superseded).';
    }
    $pl = FinanceReminders::plan($cands, ['merge' => '0', 'recipients' => 'tum', 'max_per_day' => '1'] + $s, '2027-01-07');
    if (count($pl['messages']) !== 2 || $pl['deferred'] !== 2) {
        $errors[] = 'plan: günlük sınır (1) aşan mesajlar ertelenmeli, «tüm veliler» seçiliyken iki veliye de gitmeli.';
    }
    $pl = FinanceReminders::plan($cands, $s, '2027-01-07', ['05321112233' => 1]);
    if ($pl['messages'] !== [] || $pl['deferred'] !== 2) {
        $errors[] = 'plan: bugün sınıra ulaşmış numaraya yeni mesaj gitmemeli.';
    }

    // 23.5 Çalışma zamanı ve doğrulama
    $now = new DateTimeImmutable('2027-01-07 10:30:00');
    $on = ['auto_enabled' => '1', 'send_hour' => '10'] + $s;
    if (FinanceReminders::isDue($s, $now) || !FinanceReminders::isDue($on, $now) || FinanceReminders::isDue($on, $now, 60)
        || FinanceReminders::isDue(['last_run_date' => '2027-01-07'] + $on, $now)) {
        $errors[] = 'isDue: kapalıyken, yedek payı dolmadan ve o gün çalıştıysa false olmalı.';
    }
    if (FinanceReminders::validateRule(['name' => 'X', 'trigger_type' => 'once', 'days' => 3, 'template' => str_repeat('a', 20)])[1] === null
        || FinanceReminders::validateRule(['name' => 'KURAL', 'trigger_type' => 'once', 'days' => 0, 'template' => str_repeat('a', 20)])[1] === null
        || FinanceReminders::validateRule(['name' => 'KURAL', 'trigger_type' => 'gun', 'days' => 0, 'template' => str_repeat('a', 20)])[1] !== null) {
        $errors[] = 'validateRule: kısa ad ve 0 günlük «önce» reddedilmeli, vade günü kuralı kabul edilmeli.';
    }
    if (FinanceReminders::validateSettings(['send_hour' => 3])[1] === null || FinanceReminders::validateSettings(['send_hour' => 10, 'max_per_day' => 9])[1] === null
        || FinanceReminders::validateSettings(['send_hour' => 10, 'max_per_day' => 1, 'recipients' => 'birincil'])[0]['auto_enabled'] !== '0') {
        $errors[] = 'validateSettings: saat 07–21, sınır 1–5 olmalı; kutu işaretlenmezse otomatik kapalı kalmalı.';
    }
    $st = FinanceReminders::statusLines(['auto_enabled' => '1', 'cron_seen_at' => '2027-01-05 10:00:00'], strtotime('2027-01-07 10:00:00'));
    if ($st['warn'] === null || FinanceReminders::statusLines(['auto_enabled' => '1'], time())['warn'] === null) {
        $errors[] = 'statusLines: cron 26 saattir çalışmadıysa ya da hiç görülmediyse uyarı vermeli.';
    }
    if (FinanceReminders::maskPhone('05321112233') === '05321112233') {
        $errors[] = 'maskPhone: telefon numarası maskelenmeli.';
    }
    $cmd = FinanceReminders::cronCommand();
    if (!str_starts_with($cmd, '0 * * * * php ') || !str_contains($cmd, 'scripts/finance_reminders_cron.php') || preg_match('/token|secret|key=/i', $cmd)) {
        $errors[] = 'cronCommand: saatlik, anahtar/şifre içermeyen komut olmalı.';
    }

    // 23.6 Cron betiği: yalnız komut satırı, gizli bilgi yok
    $cron = $read('scripts/finance_reminders_cron.php');
    if (!str_contains($cron, "PHP_SAPI !== 'cli'") || !str_contains($cron, 'runScheduled($db, \'cron\')') || !str_contains($cron, 'heartbeat(')) {
        $errors[] = 'Cron betiği yalnız CLI çalışmalı, damga atmalı ve runScheduled(cron) çağırmalı.';
    }

    // 23.7 Şema: Finans v2 kartı 5d'yi kurar, veri silmez
    $src = $read('core/FinanceReminders.php');
    if (preg_match('/function applySchema.*?\n    }\n/s', $src, $mm) && preg_match('/\b(DELETE|TRUNCATE|DROP)\b/i', $mm[0])) {
        $errors[] = 'FinanceReminders::applySchema veri silen/tablo düşüren komut içermemeli.';
    }
    if (!str_contains($read('core/FinanceV2.php'), 'FinanceReminders::applySchema') || !str_contains($read('core/FinanceV2.php'), 'missing_5d')) {
        $errors[] = 'Finans v2 kartı FinanceReminders::applySchema çağırmalı ve eksik 5d tablolarını göstermeli.';
    }
    if (!str_contains($src, 'UNIQUE KEY') || !str_contains($src, 'GET_LOCK')) {
        $errors[] = 'Hatırlatma günlüğü kural+satır başına tekil olmalı ve çalışma kilitle korunmalı.';
    }

    // 23.8 Rotalar, yetkiler, CSRF, BÜYÜK HARF muafiyeti
    $routes = $read('config/routes.php');
    foreach (["'/panel/finans/sms-hatirlatma'", "'/panel/finans/sms-hatirlatma/kural/kaydet'", "'/panel/finans/sms-hatirlatma/calistir'",
              "'/panel/finans/sms/hazirla'", "'/panel/finans/sms/gonder'", "'/panel/hatirlatma/yedek'"] as $r) {
        if (!str_contains($routes, $r)) {
            $errors[] = "Rota eksik: {$r}";
        }
    }
    $ctl = $read('app/panel/controllers/FinanceReminderController.php');
    foreach (['saveSettings', 'saveRule', 'toggleRule', 'deleteRule', 'testSend', 'runNow', 'manualPreview', 'manualSend', 'fallback'] as $fn) {
        if (!preg_match('/function ' . $fn . '\(.*?(?=\n    (?:public|private|protected) function|\z)/s', $ctl, $mm) || !str_contains($mm[0], 'CSRF::verifyOrFail()')) {
            $errors[] = "FinanceReminderController::{$fn} CSRF denetlemeli.";
        }
    }
    if (substr_count($ctl, "requirePermission('finance_settings')") < 2 || !str_contains($ctl, "requirePermission('finance_sms')")) {
        $errors[] = 'SMS ayarları finance_settings, elle SMS finance_sms yetkisi istemeli.';
    }
    if (preg_match('/AuditService::log\([^;]*\$phone/s', $ctl)) {
        $errors[] = 'Denetim günlüğüne telefon numarası yazılmamalı.';
    }
    if (!TrUpper::pathSkipped('/panel/finans/sms-hatirlatma/kural/kaydet') || !TrUpper::pathSkipped('/panel/finans/sms/gonder')) {
        $errors[] = 'SMS metinleri BÜYÜK HARF kuralından muaf olmalı.';
    }
    if (!PinLock::isFinancePath('/panel/finans/sms-hatirlatma')) {
        $errors[] = 'SMS hatırlatma ekranı finans PIN kalıbında olmalı.';
    }
    if (!str_contains($read('middleware/RoleMiddleware.php'), "'/panel/hatirlatma'")) {
        $errors[] = "RoleMiddleware::modulePermission '/panel/hatirlatma' içermeli.";
    }
    if (!str_contains($read('app/panel/views/layouts/main.php'), 'FinanceReminders::fallbackDue')) {
        $errors[] = 'Yedek yol: panel düzeni FinanceReminders::fallbackDue ile tetiklemeli.';
    }

    // 23.9 Görünümler ve istemci
    foreach (['finance/sms_reminders.php', 'finance/_sms_modal.php'] as $v) {
        if (!is_file(APP_ROOT . '/app/panel/views/' . $v)) {
            $errors[] = "Görünüm eksik: {$v}";
        }
    }
    $js = $read('assets/panel/js/finance-sms.js');
    if (!str_contains($js, '/panel/finans/sms/hazirla') || !str_contains($js, 'expected') || !str_contains($js, 'confirm(')) {
        $errors[] = 'finance-sms.js önizleme, sayı doğrulaması ve onayla göndermeli.';
    }
    if (!str_contains($read('app/panel/views/finance/debtors.php'), 'debt-pick') || !str_contains($read('app/panel/views/students/_finance_payments.php'), '_sms_modal.php')) {
        $errors[] = 'Borçlular listesi ve öğrenci kartı elle SMS seçeneği sunmalı.';
    }

    return ['errors' => $errors, 'note' => 'kural eşleşmesi, birleştirme/günlük sınır, varsayılan kapalı, cron/yedek yol, rotalar, CSRF/yetki, BÜYÜK HARF muafiyeti'];
});

// =========================================================================
// 24. Çekirdek sınıf yükleme denetimi (v30: ReceiptService yüklenmediği için ödeme kaydedilemiyordu)
// =========================================================================
$runSection(24, 'Çekirdek Sınıf Yükleme, İade ve Gün Sonu Düzeltmeleri (v30–v31)', function (): array {
    $errors = [];
    $idx = (string) @file_get_contents(APP_ROOT . '/panel/index.php');
    preg_match_all("#require_once\s+APP_ROOT\s*\.\s*'/core/([A-Za-z0-9_]+)\.php'#", $idx, $m);
    $global  = array_flip($m[1]);
    $classes = [];
    foreach (glob(APP_ROOT . '/core/*.php') ?: [] as $f) {
        $classes[basename($f, '.php')] = true;
    }
    $files = array_merge(
        glob(APP_ROOT . '/core/*.php') ?: [],
        glob(APP_ROOT . '/app/panel/controllers/*.php') ?: [],
        glob(APP_ROOT . '/app/panel/views/*.php') ?: [],
        glob(APP_ROOT . '/app/panel/views/*/*.php') ?: [],
        glob(APP_ROOT . '/middleware/*.php') ?: []
    );
    $checked = 0;
    foreach ($files as $f) {
        $src  = (string) file_get_contents($f);
        $self = basename($f, '.php');
        foreach (array_keys($classes) as $c) {
            if (isset($global[$c]) || $c === $self) {
                continue;
            }
            if (!preg_match('/(?<![\w$\\\\>])\\\\?' . $c . '::|new\s+\\\\?' . $c . '\b/', $src)) {
                continue;
            }
            $checked++;
            if (preg_match("#require(_once)?[^;]*['\"/]" . $c . "\.php#", $src)
                || preg_match("#class_exists\(\s*['\"]\\\\?" . $c . "['\"]#", $src)) {
                continue;
            }
            $errors[] = str_replace(APP_ROOT . '/', '', $f) . " dosyası {$c} sınıfını kullanıyor ama ne panel/index.php ne de kendisi core/{$c}.php dosyasını yüklüyor (sınıf bulunamaz).";
        }
    }
    if (!str_contains((string) @file_get_contents(APP_ROOT . '/core/FinancePayments.php'), "require_once __DIR__ . '/ReceiptService.php'")) {
        $errors[] = 'FinancePayments makbuz numarası için ReceiptService.php dosyasını kendisi yüklemeli (cron/CLI dahil).';
    }
    $pc = (string) @file_get_contents(APP_ROOT . '/core/PanelController.php');
    if (!str_contains($pc, 'function errorDetail') || !str_contains($pc, "Auth::role() !== 'admin'")) {
        $errors[] = 'PanelController::errorDetail gerçek hatayı loglamalı, teknik ayrıntıyı yalnız süper admin görmeli.';
    }
    // 24.2 (v31) İade avanstan fazlaysa son ödenen satırlar yeniden borç olur; makbuz metni net tutarı yazar
    $fp = (string) @file_get_contents(APP_ROOT . '/core/FinancePayments.php');
    if (!str_contains($fp, 'function releaseForRefunds')
        || substr_count($fp, 'self::releaseForRefunds($db, $contractId)') < 2) {
        $errors[] = 'recordRefund ve refresh, iade avansı aşınca releaseForRefunds ile satırları yeniden açmalı.';
    }
    if (!str_contains($fp, 'Önce ilgili geri ödemeyi iptal edin.')) {
        $errors[] = 'İadesi olan ödeme, iadeler alınan ödemeyi aşacaksa iptal edilememeli.';
    }
    $txt = FinancePayments::allocationText('taksit:1:10625|taksit:1:-3000|taksit:2:500|taksit:2:-500');
    if ($txt !== FinanceV2::rowLabel('taksit', 1) . ' (' . FinanceV2::money(7625) . ')') {
        $errors[] = 'allocationText aynı satırın parçalarını toplamalı, sıfırlanan satırı yazmamalı: ' . $txt;
    }
    $lg = FinancePayments::ledger(
        [['id' => 1, 'payment_date' => '2026-12-10', 'created_at' => '', 'receipt_number' => 'MKB-1', 'receipt_no' => '', 'amount_paid' => 10625, 'allocated' => 7625, 'is_void' => 0, 'void_reason' => '']],
        [],
        0.0
    );
    if ($lg[0]['avans'] !== 0.0) {
        $errors[] = 'ledger: planın avansı 0 iken ödeme satırında avans rozeti çıkmamalı.';
    }

    // 24.3 (v31) Gün sonu sayım farkı, günü kapatan işlemin içinde yazılabilmeli
    $fc = (string) @file_get_contents(APP_ROOT . '/core/FinanceCash.php');
    if (!preg_match('/if \(\$closingId === null\) \{\s*self::assertOpen\(\$db, \$date\);/', $fc)) {
        $errors[] = 'FinanceCash::addMovement kapanışın kendi fark hareketinde gün kilidine takılmamalı.';
    }

    return ['errors' => $errors, 'note' => "{$checked} koşullu sınıf kullanımı, iade→taksit geri açma, gün sonu farkı denetlendi"];
});

// =========================================================================
// 25. Öğrenci kartı finans düzeni (v32)
// =========================================================================
$runSection(25, 'Öğrenci Kartı Finans Düzeni, Makbuz Paylaşımı & Belirgin Kapat Düğmesi (v33)', function (): array {
    $errors = [];
    $fv   = (string) @file_get_contents(APP_ROOT . '/app/panel/views/students/_finance_v2.php');
    $fp   = (string) @file_get_contents(APP_ROOT . '/app/panel/views/students/_finance_payments.php');
    $show = (string) @file_get_contents(APP_ROOT . '/app/panel/views/students/show.php');
    $js   = (string) @file_get_contents(APP_ROOT . '/assets/panel/js/finance-payments.js');
    $css  = (string) @file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');
    $cc   = (string) @file_get_contents(APP_ROOT . '/app/panel/controllers/FinanceCardController.php');

    // Ücret kartı pencere açar; ayrı «Anlaşılan fiyat» kartı yok
    if (!str_contains($fv, 'data-modal-open="finFeeModal"') || !str_contains($fv, 'id="finFeeModal"')) {
        $errors[] = 'Özet şeritteki Ücret kartı tıklanınca ücret penceresini (finFeeModal) açmalı.';
    }
    foreach (['Ücret değiştir', 'Ücret geçmişi', '/finans/fiyat'] as $n) {
        if (!str_contains($fv, $n)) {
            $errors[] = "Ücret penceresinde eksik: {$n}";
        }
    }
    if (str_contains($fv, 'fin-price-card') || str_contains($fv, 'Anlaşılan fiyat')) {
        $errors[] = 'Ayrı «Anlaşılan fiyat · dönem» kartı kaldırılmalı.';
    }
    if (!str_contains($fv, '$can[\'price_edit\']')) {
        $errors[] = 'Ücret değiştirme yine finance_price_edit yetkisine bağlı olmalı.';
    }
    // Taksitler + Ödemeler yan yana
    if (!str_contains($fv, '<div class="fin-cols">') || !preg_match('/@media \(min-width: 1200px\) \{\s*\.fin-cols \{ display: grid;/', $css)) {
        $errors[] = 'Masaüstünde Taksitler ve Ödemeler .fin-cols ızgarasında yan yana olmalı.';
    }
    // e-Arşiv aç-kapa başlıkta, Düzenle'nin altında
    $pe = strpos($show, 'Düzenle');
    $ps = strpos($show, 'class="bt-switch"');
    if ($ps === false || $pe === false || $ps < $pe || !str_contains($show, '/finans/earsiv')) {
        $errors[] = 'e-Arşiv aç-kapa düğmesi öğrenci başlığında Düzenle düğmesinin altında olmalı.';
    }
    if (str_contains($fv, 'fin-earsiv-btn')) {
        $errors[] = 'Eski «e-Arşiv açık/kapalı» düğmesi kaldırılmalı.';
    }
    if (!str_contains($cc, "jsonSuccess(\$msg, ['enabled' => \$new])")) {
        $errors[] = 'e-Arşiv uç noktası sayfa yenilemeden çalışmak için JSON yanıt vermeli.';
    }
    // Makbuz: 80 mm yok, «Makbuz yazdır»
    if (str_contains($fp, 'bicim=80') || str_contains($fp, '80mm') || str_contains($fp, '80 mm yazdır')) {
        $errors[] = 'Ödemelerde 80 mm makbuz seçeneği kaldırılmalı.';
    }
    if (substr_count($fp, 'Makbuz yazdır') < 2 || str_contains($fp, '>A5<') || str_contains($fp, 'A5 yazdır')) {
        $errors[] = 'A5 makbuz düğmesinin adı «Makbuz yazdır» olmalı.';
    }
    // WhatsApp penceresi: yalnız Paylaş · Resmi kopyala · Kapat
    foreach (['data-share-send', 'data-share-copy'] as $n) {
        if (!str_contains($fp, $n)) {
            $errors[] = "Paylaşım penceresinde eksik düğme: {$n}";
        }
    }
    foreach (['data-share-native', 'data-share-download', 'data-share-web', 'data-share-wa'] as $n) {
        if (str_contains($fp, $n . ' ') || str_contains($fp, $n . '>')) {
            $errors[] = "Paylaşım penceresinde kaldırılması gereken düğme var: {$n}";
        }
    }
    if (!str_contains($js, "toDataURL('image/png')") || str_contains($js, 'data-share-img]\').src = url')) {
        $errors[] = 'Makbuz önizlemesi data: adresiyle gösterilmeli (CSP blob: resimlere izin vermiyor).';
    }
    if (!str_contains($js, 'https://web.whatsapp.com/send?') || !str_contains($js, 'navigator.share({ files: [current.file]')
        || !str_contains($js, 'navigator.clipboard.write')) {
        $errors[] = 'Paylaş: telefonda paylaş menüsü, bilgisayarda pano + WhatsApp Web akışı olmalı.';
    }
    // Kapat (×) düğmesi her pencerede belirgin
    if (!preg_match('/\.modal-close \{[^}]*background: #dc2626;[^}]*color: #fff;[^}]*width: 36px;/s', $css)
        || !str_contains($css, '[data-theme="dark"] .modal-close')) {
        $errors[] = 'Pencerelerin kapat (×) düğmesi kırmızı zeminli, beyaz ve en az 36px olmalı (açık/koyu tema).';
    }
    // Kurum adı Sistem Ayarları › Genel'den (anahtar adı farklı olsa da etiketten bulunur)
    if (extension_loaded('pdo_sqlite')) {
        $db = new \PDO('sqlite::memory:');
        $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        $db->exec("CREATE TABLE system_settings (setting_key TEXT, setting_value TEXT, label TEXT, is_secret INT)");
        $db->exec("INSERT INTO system_settings VALUES ('kurum_ismi_x', 'Bilge Tercih Eğitim Kurumu', 'Kurum Adı', 0), ('kurum_tel_x', '0242 000 00 00', 'Kurum Telefonu', 0)");
        $inst = FinancePayments::institution($db);
        if ($inst['name'] !== 'Bilge Tercih Eğitim Kurumu' || $inst['phone'] !== '0242 000 00 00') {
            $errors[] = 'Makbuzdaki kurum adı/telefonu Sistem Ayarları › Genel etiketinden okunmalı: ' . $inst['name'];
        }
        $db->exec("INSERT INTO system_settings VALUES ('institution_name', 'Anahtarlı Ad', '', 0)");
        if (FinancePayments::institution($db)['name'] !== 'Anahtarlı Ad') {
            $errors[] = 'institution_name anahtarı varsa önce o kullanılmalı.';
        }
    }
    $fb = (string) @file_get_contents(APP_ROOT . '/core/FinancePayments.php');
    if (str_contains($fb, "'Bilge Tercih Eğitim'")) {
        $errors[] = 'Kurum adı varsayılanı «Bilge Tercih Eğitim Kurumu» olmalı.';
    }

    return ['errors' => $errors, 'note' => 'Ücret penceresi, yan yana kartlar, e-Arşiv aç-kapa, makbuz yazdır, WhatsApp paylaşımı, kurum adı, kırmızı kapat düğmesi'];
});

$runSection(26, 'İşlem Tarih + Saati «12.12.2026 17:28» (v33)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/helpers.php';
    if (!function_exists('dt_tr') || !function_exists('op_stamp')) {
        return ['errors' => ['core/helpers.php içinde dt_tr() / op_stamp() yok.'], 'note' => ''];
    }
    $cases = [
        [dt_tr('2026-12-12 17:28:41'), '12.12.2026 17:28'],
        [dt_tr(''), ''],
        [dt_tr('0000-00-00 00:00:00'), ''],
        [op_stamp('2026-12-12', '2026-12-12 17:28:05'), '12.12.2026 17:28'],
        [op_stamp('2026-12-10', '2026-12-12 17:28:05'), '10.12.2026 (kayıt 12.12.2026 17:28)'],
        [op_stamp('2026-12-12', ''), '12.12.2026'],
        [op_stamp('', '2026-12-12 09:05:00'), '12.12.2026 09:05'],
        [op_stamp('2026-12-12 08:15:00', '2026-12-12 17:28:00'), '12.12.2026 08:15'],
    ];
    foreach ($cases as $i => [$got, $want]) {
        if ($got !== $want) {
            $errors[] = "Biçim #{$i}: «{$got}» yerine «{$want}» bekleniyordu.";
        }
    }
    $need = [
        'app/panel/views/students/_finance_payments.php' => "op_stamp(\$l['date'], \$l['created'])",
        'app/panel/views/finance/cash.php'               => "op_stamp((string) \$m['movement_date'], (string) \$m['created_at'])",
        'app/panel/views/finance/collections.php'        => 'op_stamp(',
        'app/panel/views/finance/statement.php'          => 'op_stamp(',
        'app/panel/views/finance/receipt_v2.php'         => "\$r['stamp']",
        'app/panel/controllers/FinanceCashController.php' => 'op_stamp(',
        'assets/panel/js/finance-payments.js'            => 'r.stamp',
        'panel/index.php'                                => 'SET time_zone',
        'scripts/finance_reminders_cron.php'             => 'SET time_zone',
    ];
    foreach ($need as $f => $n) {
        if (!str_contains((string) @file_get_contents(APP_ROOT . '/' . $f), $n)) {
            $errors[] = "{$f}: işlem saati gösterimi eksik ({$n}).";
        }
    }
    $fp = (string) @file_get_contents(APP_ROOT . '/core/FinancePayments.php');
    if (!str_contains($fp, "'stamp'") || !str_contains($fp, "'voided'")) {
        $errors[] = 'FinancePayments: makbuz «stamp» ve ödeme listesi «voided» alanları eksik.';
    }
    // Vade tarihleri yalnız tarih kalır
    $fv = (string) @file_get_contents(APP_ROOT . '/app/panel/views/students/_finance_v2.php');
    if (!str_contains($fv, "date('d.m.Y', strtotime((string) \$r['due_date']))")) {
        $errors[] = 'Taksit vadesi yalnız tarih (gg.aa.yyyy) gösterilmeli.';
    }
    return ['errors' => $errors, 'note' => count($cases) . ' biçim örneği, ' . count($need) . ' ekran denetlendi'];
});

$runSection(27, 'Sistem Ayarları: çalışan alanlar, e-posta & anlık bildirim (v34)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/SystemSettings.php';
    require_once APP_ROOT . '/core/Mailer.php';
    require_once APP_ROOT . '/core/WebPush.php';
    $row = static fn(string $v, string $label = '', string $group = '', bool $secret = false): array
        => ['value' => $v, 'label' => $label, 'group' => $group, 'secret' => $secret];

    // 1) Eski adlı / etiketli kayıtlar aynı ayara bağlanır; boşsa varsayılan
    SystemSettings::forget([
        'site_name'     => $row('Eski Ad Kurumu'),
        'kurum_tel_x'   => $row('0242 111 22 33', 'Kurum Telefonu', 'genel'),
        'sms_api_key'   => $row('gizli', 'SMS API', 'sms', true),
        'para_birimi'   => $row('TRY', 'Para Birimi', 'finans'),
        'eski_alan'     => $row('x', 'Eski Alan', 'genel'),
    ]);
    if (SystemSettings::get('institution_name') !== 'Eski Ad Kurumu') $errors[] = 'Takma ad (site_name) kurum adına bağlanmalı.';
    if (SystemSettings::get('institution_phone') !== '0242 111 22 33') $errors[] = 'Etiketi «Kurum Telefonu» olan kayıt telefona bağlanmalı.';
    $unknown = SystemSettings::unknownRows();
    if (!isset($unknown['eski_alan']) || isset($unknown['sms_api_key']) || isset($unknown['para_birimi']) || isset($unknown['site_name'])) {
        $errors[] = 'Tanınmayan kayıt listesi: SMS/para birimi/bağlı kayıtlar hariç, yalnız gerçekten kullanılmayanlar olmalı.';
    }
    SystemSettings::forget([]);
    if (SystemSettings::get('institution_name') !== 'Bilge Tercih Eğitim Kurumu') $errors[] = 'Kurum adı varsayılanı «Bilge Tercih Eğitim Kurumu» olmalı.';
    if (SystemSettings::timezone() !== 'Europe/Istanbul') $errors[] = 'Saat dilimi varsayılanı Europe/Istanbul olmalı.';
    if (LoginGuard::windowMinutes() !== LoginGuard::WINDOW_MINUTES || LoginGuard::maxIpFails() !== LoginGuard::MAX_IP_FAILS
        || LoginGuard::maxIdentifierFails() !== LoginGuard::MAX_IDENTIFIER_FAILS) {
        $errors[] = 'Ayar yokken giriş sınırları eski sabitlerle aynı kalmalı.';
    }
    if (PinLock::clientIdleSeconds() !== PinLock::CLIENT_IDLE_SECONDS || PinLock::serverIdleSeconds() !== PinLock::SERVER_IDLE_SECONDS) {
        $errors[] = 'Ayar yokken PIN kilidi süreleri eski sabitlerle aynı kalmalı.';
    }
    SystemSettings::forget(['security_pin_idle_minutes' => $row('10'), 'security_login_max_ip_fails' => $row('999')]);
    if (PinLock::clientIdleSeconds() !== 600 || PinLock::serverIdleSeconds() !== 660) $errors[] = 'PIN kilidi süresi ayardan okunmalı (10 dk → 600/660 sn).';
    if (LoginGuard::maxIpFails() !== LoginGuard::MAX_IP_FAILS) $errors[] = 'Sınır dışı ayar değeri yok sayılmalı.';

    // 2) Doğrulama
    SystemSettings::forget([]);
    [$clean, $errs] = SystemSettings::validate([
        'institution_name' => '', 'institution_email' => 'bozuk', 'smtp_port' => '70000',
        'timezone' => 'Mars/Olympus', 'smtp_secure' => 'xyz', 'smtp_pass' => '',
    ]);
    if (count($errs) < 5) $errors[] = 'Boş kurum adı, bozuk e-posta, port sınırı, saat dilimi ve seçim hataları yakalanmalı.';
    [$clean] = SystemSettings::validate(['institution_name' => 'Kurum', 'smtp_pass' => '', 'timezone' => 'Europe/Istanbul']);
    if (array_key_exists('smtp_pass', $clean)) $errors[] = 'Boş gönderilen SMTP şifresi eski değeri silmemeli.';
    if (($clean['mail_notify_feedback'] ?? null) !== '0') $errors[] = 'İşaretsiz açma/kapama «0» kaydedilmeli.';
    if (array_key_exists('web_push_private_key', $clean)) $errors[] = 'Gizli push anahtarı formdan alınmamalı.';

    // 3) E-posta başlık enjeksiyonu
    if (str_contains(Mailer::oneLine("a\r\nBcc: x@y.z"), "\n") || str_contains(Mailer::encodeHeader("Konu\r\nBcc: x@y.z"), "\n")) {
        $errors[] = 'E-posta başlıkları satır sonu içermemeli.';
    }
    $msg = Mailer::buildMessage('a@b.co', 'Kurum', 'c@d.co', 'Deneme ğüş', "Merhaba\n.nokta");
    if (!str_contains($msg, 'Content-Type: text/plain; charset=UTF-8') || !str_contains($msg, 'To: <c@d.co>')) {
        $errors[] = 'E-posta iletisi UTF-8 düz metin olmalı.';
    }

    // 4) Web Push: VAPID imzası ve şifreleme gidiş-dönüş
    if (WebPush::supported()) {
        $k = WebPush::generateKeys();
        SystemSettings::forget([
            'web_push_public_key'  => $row($k['public']),
            'web_push_private_key' => $row($k['private'], '', 'push', true),
            'contact_email'        => $row('a@b.co'),
        ]);
        [$h, $c, $sig] = explode('.', WebPush::vapidJwt('https://fcm.googleapis.com'));
        $raw = WebPush::b64d($sig);
        $int = static function (string $i): string { $i = ltrim($i, "\0"); if (ord($i[0]) & 0x80) $i = "\0" . $i; return "\x02" . chr(strlen($i)) . $i; };
        $der = $int(substr($raw, 0, 32)) . $int(substr($raw, 32));
        $der = "\x30" . chr(strlen($der)) . $der;
        $pub = openssl_pkey_get_public(WebPush::publicPem(WebPush::b64d($k['public'])));
        if (openssl_verify("{$h}.{$c}", $der, $pub, OPENSSL_ALGO_SHA256) !== 1) $errors[] = 'VAPID imzası doğrulanamadı.';
        $ua  = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $d   = openssl_pkey_get_details($ua);
        $uaPub = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $auth  = random_bytes(16);
        $body  = WebPush::encrypt('{"title":"Deneme ğüş"}', $uaPub, $auth);
        $salt  = substr($body, 0, 16);
        $idLen = ord($body[20]);
        $asPub = substr($body, 21, $idLen);
        $ct    = substr($body, 21 + $idLen);
        $shared = openssl_pkey_derive(openssl_pkey_get_public(WebPush::publicPem($asPub)), $ua, 32);
        $ikm   = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
        $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $plain = openssl_decrypt(substr($ct, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($ct, -16));
        if (!is_string($plain) || !str_starts_with($plain, '{"title":"Deneme ğüş"}')) $errors[] = 'Bildirim şifrelemesi (aes128gcm) çözülemedi.';
    }
    SystemSettings::forget(null);

    // 5) Rotalar, yükleme, ekran
    $routes = (string) file_get_contents(APP_ROOT . '/config/routes.php');
    foreach (['ayarlar/test-eposta' => 'testMail', 'ayarlar/push-anahtar' => 'generatePushKeys', 'ayarlar/push-test' => 'testPush'] as $path => $m) {
        if (!preg_match("#'/panel/super-admin/" . preg_quote($path, '#') . "',\\s*'AdminController@{$m}',\\s*\\['auth', 'role:admin'\\]#", $routes)) {
            $errors[] = "Rota eksik ya da yetkisiz: {$path}";
        }
    }
    $idx = (string) file_get_contents(APP_ROOT . '/panel/index.php');
    foreach (['SystemSettings', 'Mailer', 'WebPush'] as $c) {
        if (!str_contains($idx, "core/{$c}.php")) $errors[] = "panel/index.php {$c} sınıfını yüklemeli.";
    }
    if (strpos($idx, 'SystemSettings::applyTimezone()') > strpos($idx, "SET time_zone")) {
        $errors[] = 'Saat dilimi, MySQL eşitlemesinden önce uygulanmalı.';
    }
    $view = (string) file_get_contents(APP_ROOT . '/app/panel/views/admin/settings.php');
    if (!str_contains($view, 'type="password"') || !preg_match('/type="password".{0,200}value=""/s', $view) || !str_contains($view, 'data-buyuk-harf="hayir"')) {
        $errors[] = 'Şifre alanı değer basmamalı; form büyük harf kuralından muaf olmalı.';
    }
    $sa = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'web_push'") || !str_contains($sa, 'WebPush::applySchema($db)')) $errors[] = 'web_push migrasyon kartı eksik.';
    $layout = (string) file_get_contents(APP_ROOT . '/app/panel/views/layouts/main.php');
    if (!str_contains($layout, 'bt-push-key') || !str_contains($layout, 'push.js') || !str_contains($layout, 'PinLock::clientIdleSeconds()')) {
        $errors[] = 'Layout push anahtarı/betiği ve ayarlı PIN süresini kullanmalı.';
    }
    $notifySites = ['AnnouncementController', 'MessageController', 'AssignmentController', 'AttendanceController', 'EtutController', 'TermController'];
    foreach ($notifySites as $c) {
        // Yoklama bildirimleri v82'de core/AttendanceNotify.php'ye taşındı
        $notifySrc = $c === 'AttendanceController' ? 'core/AttendanceNotify.php' : "app/panel/controllers/{$c}.php";
        if (!str_contains((string) file_get_contents(APP_ROOT . '/' . $notifySrc), 'WebPush::queue(')) {
            $errors[] = "{$c}: uygulama içi bildirim anlık bildirime de gitmeli.";
        }
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/app/panel/controllers/FeedbackController.php'), "Mailer::notifyLater(\n                'mail_notify_feedback'")) {
        $errors[] = 'Geri bildirim e-posta bildirimi eksik.';
    }
    $burs = (string) file_get_contents(APP_ROOT . '/app/models/BurslulukPublicModel.php');
    if (!str_contains($burs, "'mail_notify_bursluluk'") || preg_match('/notifyStaff\([^)]*tc_no/', $burs)) {
        $errors[] = 'Bursluluk e-posta bildirimi TC yazmadan gönderilmeli.';
    }
    foreach (['core/Mailer.php', 'core/WebPush.php', 'app/panel/controllers/AdminController.php'] as $f) {
        $src = (string) file_get_contents(APP_ROOT . '/' . $f);
        if (preg_match('/error_log\([^;]*(smtp_pass|private_key|\$pass\b)/', $src)) $errors[] = "{$f}: gizli değer log'a yazılmamalı.";
    }
    return ['errors' => $errors, 'note' => 'Takma ad/etiket eşleşmesi, doğrulama, gizli alan koruması, güvenlik süreleri, e-posta başlıkları, VAPID imzası + şifreleme, rotalar, kart, bildirim bağlantıları'];
});

$runSection(28, 'Tutar Kutuları «10.000,00», Tıklanabilir Ödeme Satırları & Düzenle\'de Kaydı Kapat (v35)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/helpers.php';
    require_once APP_ROOT . '/core/FinanceV2.php';
    if (!function_exists('money_in')) {
        return ['errors' => ['core/helpers.php içinde money_in() yok.'], 'note' => ''];
    }
    $cases = [
        ['10.000,00', 10000.0], ['10000', 10000.0], ['10000,5', 10000.5], ['10.000', 10000.0],
        ['1.234.567,89', 1234567.89], ['10,000.50', 10000.5], ['₺ 1.500,25', 1500.25], ['', 0.0],
        ['-2.500,00', -2500.0], ['10000.5', 10000.5], ['abc', 0.0], ['0,50', 0.5], ['10.000,', 10000.0],
    ];
    foreach ($cases as [$in, $want]) {
        $got = money_in($in);
        if (abs($got - $want) > 0.001) $errors[] = "money_in('{$in}') = {$got}, beklenen {$want}.";
    }
    foreach ([['10.000,00', 10000], ['10.000,50', 10001], ['85000', 85000], ['1.500', 1500], ['10000,4', 10000]] as [$in, $want]) {
        if (FinanceV2::parseLira($in) !== $want) $errors[] = "FinanceV2::parseLira('{$in}') {$want} olmalı.";
    }
    // Sunucu: ham str_replace(',', '.') ile tutar okunmaz
    foreach (['ExpenseController', 'SalaryController', 'ContractController', 'PaymentController'] as $c) {
        $src = (string) file_get_contents(APP_ROOT . "/app/panel/controllers/{$c}.php");
        if (preg_match("/str_replace\\(',', '\\.',[^;]*\\\$_POST/", $src)) $errors[] = "{$c}: tutar money_in() ile okunmalı.";
    }
    // İstemci: merkezi biçimlendirici yüklü ve tutar kutuları işaretli
    $js = (string) @file_get_contents(APP_ROOT . '/assets/panel/js/money-input.js');
    if ($js === '' || !str_contains($js, 'window.btMoney') || !str_contains($js, 'data-money')) {
        $errors[] = 'assets/panel/js/money-input.js (window.btMoney, data-money) eksik.';
    }
    $layout = (string) file_get_contents(APP_ROOT . '/app/panel/views/layouts/main.php');
    $headEnd = strpos($layout, '</head>');
    $pos = strpos($layout, 'money-input.js');
    if ($pos === false || $headEnd === false || $pos > $headEnd) $errors[] = 'money-input.js layout başlığında (sayfa betiklerinden önce) yüklenmeli.';
    $views = [
        'students/_finance_v2.php' => 3, 'students/_finance_payments.php' => 1, 'students/_finance_refund_fields.php' => 1,
        'finance/cash.php' => 4, 'finance/settings.php' => 2, 'finance/expenses/index.php' => 2, 'finance/salaries/index.php' => 6,
    ];
    foreach ($views as $v => $min) {
        $src = (string) file_get_contents(APP_ROOT . '/app/panel/views/' . $v);
        if (substr_count($src, 'data-money') < $min) $errors[] = "{$v}: tutar kutuları data-money ile işaretli olmalı.";
        if (preg_match('/<input type="number"[^>]*name="(amount|base_salary|bonus|deduction|opening_balance)"/', $src)) {
            $errors[] = "{$v}: tutar kutusu type=number kalmamalı (biçim «10.000,00»).";
        }
    }
    foreach (['finance-plan.js', 'finance-payments.js', 'finance-cash.js'] as $f) {
        $src = (string) file_get_contents(APP_ROOT . '/assets/panel/js/' . $f);
        if (!str_contains($src, 'btMoney')) $errors[] = "{$f}: tutarları btMoney ile okumalı.";
    }
    foreach (['finance/salaries/index.php', 'finance/expenses/index.php'] as $v) {
        $src = (string) file_get_contents(APP_ROOT . '/app/panel/views/' . $v);
        if (preg_match("/parseFloat\\([^)]*(base_salary|bonus|deduction|editSal\\w+|editExpAmount)[^)]*\\.value\\)/", $src)) {
            $errors[] = "{$v}: «10.000,00» parseFloat ile okunmaz; btMoney.parse kullanın.";
        }
    }
    // Ödemeler: satır tıklanır, satırda düğme yok; Makbuz yazdır + İptal makbuz penceresinde simgeli düğme
    $fp = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/_finance_payments.php');
    if (str_contains($fp, 'fin-ledger-btns') || str_contains($fp, 'fin-wa-btn')) $errors[] = 'Ödeme satırında düğme kalmamalı.';
    foreach (['class="<?= $h($cls) ?>" tabindex="0" role="button"', 'data-receipt-url=', 'data-void-url=', 'data-share-print', 'data-share-void', 'data-share-voided'] as $n) {
        if (!str_contains($fp, $n)) $errors[] = "Ödemeler: «{$n}» eksik.";
    }
    $mStart = strpos($fp, 'id="finShareModal"');
    $modal = $mStart === false ? '' : substr($fp, $mStart);
    if (!preg_match('/data-share-print[^>]*>\s*<svg/', $modal) || !preg_match('/data-share-void[^>]*>\s*<svg/', $modal)) {
        $errors[] = 'Makbuz yazdır ve İptal pencerede simgeli düğme olmalı.';
    }
    // v38: «Ödemeyi iptal et» en solda, ardından Makbuz yazdır; masaüstünde tek satır, pencere geniş
    $ftp = strpos($modal, 'fin-share-actions');
    $vp = strpos($modal, 'data-share-void', (int) $ftp);
    $pp = strpos($modal, 'data-share-print', (int) $ftp);
    $sp = strpos($modal, 'data-share-send', (int) $ftp);
    if ($ftp === false || $vp === false || $pp === false || $sp === false || !($vp < $pp && $pp < $sp)) {
        $errors[] = 'Makbuz penceresinde sıra: Ödemeyi iptal et · Makbuz yazdır · Paylaş olmalı.';
    }
    // v41: Kapat düğmesi yok (sağ üstteki ×); sağda Makbuz yazdır · Resmi kopyala · Paylaş, hepsi simgeli
    $footer = $ftp === false ? '' : substr($modal, $ftp, (int) strpos($modal, '</div>', $ftp) - $ftp);
    if (str_contains($footer, 'data-modal-close')) $errors[] = 'Makbuz penceresinin altında Kapat düğmesi olmamalı.';
    $cp = strpos($footer, 'data-share-copy');
    $sp2 = strpos($footer, 'data-share-send');
    $pp2 = strpos($footer, 'data-share-print');
    $spc = strpos($footer, 'fin-share-spacer');
    if ($cp === false || $sp2 === false || $pp2 === false || $spc === false || !($spc < $pp2 && $pp2 < $cp && $cp < $sp2)) {
        $errors[] = 'Makbuz penceresinde sağdaki sıra: Makbuz yazdır · Resmi kopyala · Paylaş olmalı.';
    }
    if (!preg_match('/data-share-copy[^>]*>\s*<svg/', $footer) || !preg_match('/data-share-send[^>]*>\s*<svg/', $footer)) {
        $errors[] = 'Resmi kopyala ve Paylaş simgeli olmalı.';
    }
    if (!str_contains($modal, 'data-share-next') || !str_contains((string) file_get_contents(APP_ROOT . '/assets/panel/js/finance-payments.js'), "nextNote.hidden = !(opened && copied)")) {
        $errors[] = 'Bilgisayarda Paylaş sonrası Ctrl+V hatırlatması pencerede görünmeli.';
    }
    if (!str_contains($modal, '<span>Ödemeyi iptal et</span>') || !str_contains($modal, 'max-width:740px')) {
        $errors[] = 'İptal düğmesi «Ödemeyi iptal et» adını almalı, pencere 740px olmalı.';
    }
    $pcss = (string) file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');
    if (!preg_match('/@media \(min-width: 760px\) \{\s*\.fin-share-actions \{ flex-wrap: nowrap; \}/', $pcss)) {
        $errors[] = 'Makbuz penceresi düğmeleri masaüstünde tek satır olmalı.';
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/assets/panel/js/finance-payments.js'), "'İadeyi iptal et' : 'Ödemeyi iptal et'")) {
        $errors[] = 'İade satırında düğme «İadeyi iptal et» olmalı.';
    }
    if (!preg_match("/if \\(\\\$can\\['void'\\] && !\\\$isClosed\\): \\?>\s*<button[^>]*data-share-void/", $modal)) {
        $errors[] = 'Pencerede İptal yalnız iptal yetkisi olan ve kapanmamış kayıtta çizilmeli.';
    }
    if (!str_contains($fp, "\$can['void'] && !\$isClosed && !\$l['void']): ?>data-void-url=")) {
        $errors[] = 'İptal edilmiş satıra iptal adresi verilmemeli.';
    }
    $pj = (string) file_get_contents(APP_ROOT . '/assets/panel/js/finance-payments.js');
    foreach (["e.key !== 'Enter'", 'setRowActions', "btModal.close('finShareModal')", "voidBtn.setAttribute('data-fin-void'"] as $n) {
        if (!str_contains($pj, $n)) $errors[] = "finance-payments.js: «{$n}» eksik.";
    }
    $css = (string) file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');
    if (!str_contains($css, '.fin-ledger tr.fin-row-open { cursor: pointer;')) $errors[] = 'Tıklanabilir satır imleci/hover yok.';
    // Kaydı kapat: Ödemeler başlığında yok; öğrenci Düzenle formunun sol altında kırmızı, sağda İptal + yeşil Kaydet
    if (str_contains($fp, 'data-modal-open="finCloseModal"') || str_contains($fp, 'id="finCloseModal"')) {
        $errors[] = 'Kaydı kapat Ödemeler kartında kalmamalı (öğrenci Düzenle formunda).';
    }
    $sf = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/form.php');
    $l  = strpos($sf, 'sf-actions-left');
    $r  = strpos($sf, 'sf-actions-right');
    $cb = strpos($sf, '<button type="button" class="btn btn-danger" data-modal-open="finCloseModal">');
    if ($l === false || $r === false || $cb === false || !($l < $cb && $cb < $r)) $errors[] = 'Düzenle formu: Kaydı kapat sol altta kırmızı düğme olmalı.';
    if (!preg_match('/sf-actions-right">.*class="btn btn-secondary">İptal<\/a>.*class="btn btn-success" id="submitBtn"/s', $sf)) {
        $errors[] = 'Düzenle formu: sağda İptal ve yeşil Kaydet olmalı.';
    }
    $formEnd = strpos($sf, '</form>');
    $incl    = strpos($sf, "require __DIR__ . '/_finance_close_modal.php'");
    if ($incl === false || $formEnd === false || $incl < $formEnd) $errors[] = 'Kaydı kapat penceresi öğrenci formunun dışında olmalı (iç içe form olmaz).';
    if (!str_contains($sf, 'finance-close.js')) $errors[] = 'Düzenle formu finance-close.js yüklemeli.';
    $sc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/StudentController.php');
    if (!preg_match("/'finClose'\s*=>\s*\\\$this->finCloseData\(/", $sc) || !preg_match("/function finCloseData.*Auth::can\('finance_close'\).*plan_status.*kapali/s", $sc)) {
        $errors[] = 'Kaydı kapat yalnız finance_close yetkisi ve açık v2 kaydında gösterilmeli.';
    }
    $cj = (string) @file_get_contents(APP_ROOT . '/assets/panel/js/finance-close.js');
    if (!str_contains($cj, 'iade_var') || !str_contains($cj, 'finConfirm')) $errors[] = 'finance-close.js iade seçimi ve onay içermeli.';
    return ['errors' => $errors, 'note' => 'money_in/parseLira biçimleri, merkezi biçimlendirici, işaretli kutular, tıklanabilir ödeme satırı, penceredeki simgeli düğmeler'];
});

// =========================================================================
// 29. Telefon biçimi: 0 olmadan 10 rakam, «5xx xxx xx xx» (v36)
// =========================================================================
$runSection(29, 'Telefon Biçimi 5xx xxx xx xx (v36)', function (): array {
    require_once APP_ROOT . '/core/Phone.php';
    $errors = [];
    $eq = function ($got, $want, string $label) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = $label . ': beklenen ' . var_export($want, true) . ', gelen ' . var_export($got, true);
        }
    };
    foreach (['0532 123 45 67', '5321234567', '+90 532 123 45 67', '905321234567', '00905321234567', '(0532) 123-45-67', '532.123.45.67'] as $in) {
        $eq(Phone::normalize($in), '5321234567', "normalize({$in})");
    }
    foreach (['', '123', '0212 123 45 67', '4321234567', '0532 123 45 6a', '05321234567890', 'abc'] as $in) {
        $eq(Phone::normalize($in), null, "normalize({$in}) geçersiz olmalı");
    }
    $eq(Phone::display('05321234567'), '532 123 45 67', 'display');
    $eq(Phone::display('0212 123 45 67'), '0212 123 45 67', 'display sabit hat olduğu gibi kalır');
    $eq(Phone::intl('0532 123 45 67'), '905321234567', 'intl');
    $eq(Phone::local('5321234567'), '05321234567', 'local (SMS)');
    $eq(Phone::local('0212 123 45 67'), '', 'local geçersiz boş');
    $eq(Phone::telHref('532 123 45 67'), '+905321234567', 'telHref');
    $eq(Phone::variants('0532 123 45 67'), ['5321234567', '05321234567'], 'variants (eski kayıtla eşleşme)');
    $eq(Phone::searchDigits('0532'), '532', 'searchDigits baştaki 0');
    $eq(Phone::migratedValue('0532 123 45 67'), '5321234567', 'migratedValue');
    $eq(Phone::migratedValue('5321234567'), null, 'migratedValue zaten doğruysa değişmez');
    $eq(Phone::migratedValue('0212 123 45 67'), null, 'migratedValue sabit hat değişmez');
    if (!str_contains(Phone::mask('05321234567'), '***') || str_contains(Phone::mask('05321234567'), '1234567')) {
        $errors[] = 'mask numarayı gizlemeli.';
    }

    // POST normalizasyonu: geçerli numara 10 rakama iner, geçersiz cep numarası reddedilir.
    [$post, $err] = Phone::normalizePost(['phone' => '0532 123 45 67', 'guardian_phone' => '+90 533 111 22 33', 'note' => '0532']);
    $eq([$post['phone'], $post['guardian_phone'], $post['note']], ['5321234567', '5331112233', '0532'], 'normalizePost');
    $eq($err, null, 'normalizePost geçerli hata yok');
    [, $err2] = Phone::normalizePost(['phone' => '0532 123']);
    if ($err2 === null) {
        $errors[] = 'normalizePost eksik numarayı reddetmeli.';
    }
    [$post3, $err3] = Phone::normalizePost(['phone' => '']);
    $eq([$post3['phone'], $err3], ['', null], 'normalizePost boş alan serbest');
    [$post4] = Phone::normalizePost(['veli_phone' => ['0532 123 45 67', '']]);
    $eq($post4['veli_phone'], ['5321234567', ''], 'normalizePost dizi alanı');

    // Panel ön denetleyicisi ve servisler merkezi yardımcıyı kullanmalı.
    $idx = (string) @file_get_contents(APP_ROOT . '/panel/index.php');
    if (!str_contains($idx, "require_once APP_ROOT . '/core/Phone.php'") || !str_contains($idx, 'Phone::normalizeRequest(')) {
        $errors[] = 'panel/index.php Phone.php yüklemeli ve Phone::normalizeRequest çağırmalı.';
    }
    foreach (['core/SmsService.php', 'core/FinanceReminders.php', 'core/FinancePayments.php', 'core/TeacherAccounts.php', 'core/BurslulukInternal.php', 'app/models/BurslulukPublicModel.php', 'app/controllers/HomeController.php'] as $f) {
        if (!str_contains((string) @file_get_contents(APP_ROOT . '/' . $f), 'Phone.php')) {
            $errors[] = "{$f} core/Phone.php dosyasını kendisi yüklemeli.";
        }
    }
    $sa = (string) @file_get_contents(APP_ROOT . '/app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'phone_format'") || !str_contains($sa, 'applyPhoneFormatMigration')) {
        $errors[] = 'Migrasyon Merkezi phone_format kartını içermeli.';
    }
    $auth = (string) @file_get_contents(APP_ROOT . '/core/Auth.php');
    if (!str_contains($auth, 'Phone::variants(')) {
        $errors[] = 'Auth::attempt telefonla girişte 0 ile ve 0 olmadan yazılan numarayı kabul etmeli.';
    }
    $js = (string) @file_get_contents(APP_ROOT . '/assets/panel/js/phone-input.js');
    if (!str_contains($js, 'window.btPhone') || !str_contains($js, 'data-telefon')) {
        $errors[] = 'phone-input.js maske ve window.btPhone sağlamalı.';
    }
    foreach (['app/panel/views/layouts/main.php', 'app/panel/views/auth/register.php', 'app/views/bursluluk.php'] as $f) {
        if (!str_contains((string) @file_get_contents(APP_ROOT . '/' . $f), 'phone-input.js')) {
            $errors[] = "{$f} phone-input.js dosyasını yüklemeli.";
        }
    }

    return ['errors' => $errors, 'note' => 'Biçimleme, POST normalizasyonu, SMS/WhatsApp biçimleri, giriş eşleşmesi ve migrasyon kartı denetlendi'];
});

// =========================================================================
// 30. Öğrenci işlem geçmişi, muhasebe öğrenci düzenleme & sade Düzenle ekranı (v37)
// =========================================================================
$runSection(30, 'Öğrenci İşlem Geçmişi & Muhasebe Düzenleme (v37)', function (): array {
    require_once APP_ROOT . '/core/StudentHistory.php';
    $errors = [];

    // Fark: yalnız değişen alanlar, telefon biçimden bağımsız, TC maskeli
    $before = ['first_name' => 'AYŞE', 'phone' => '05321234567', 'tc_no' => '12345678901', 'city' => 'ANKARA'];
    $after  = ['first_name' => 'AYŞE', 'phone' => '5321234567',  'tc_no' => '12345678902', 'city' => 'İZMİR'];
    $d = StudentHistory::diff($before, $after);
    if (isset($d['first_name']) || isset($d['phone'])) {
        $errors[] = 'diff değişmeyen alanı (ad / biçimi farklı telefon) yazmamalı.';
    }
    if (($d['city'] ?? null) !== ['ANKARA', 'İZMİR']) {
        $errors[] = 'diff il değişikliğini eski → yeni vermeli.';
    }
    if (!isset($d['tc_no']) || str_contains(json_encode($d['tc_no'], JSON_UNESCAPED_UNICODE), '12345678901')) {
        $errors[] = 'diff TC değişikliğini maskeli yazmalı.';
    }
    if (StudentHistory::maskTc('12345678901') !== '123******01' && !preg_match('/^123\*+01$/', StudentHistory::maskTc('12345678901'))) {
        $errors[] = 'maskTc ilk 3 ve son 2 haneyi göstermeli.';
    }

    // Okunur satır: düzenleme ve finans olayı
    $row = StudentHistory::describe([
        'action' => 'STUDENT_UPDATE', 'old_values' => json_encode(['city' => 'ANKARA']),
        'new_values' => json_encode(['city' => 'İZMİR', 'source' => 'form']),
        'created_at' => '2026-12-12 17:28:00', 'first_name' => 'ALİ', 'last_name' => 'VELİ', 'role_name' => 'muhasebe',
    ]);
    if (!in_array('İl: ANKARA → İZMİR', $row['lines'] ?? [], true)) {
        $errors[] = 'describe düzenlemeyi «İl: eski → yeni» yazmalı: ' . json_encode($row['lines'] ?? [], JSON_UNESCAPED_UNICODE);
    }
    if (($row['at'] ?? '') !== '12.12.2026 17:28') {
        $errors[] = 'describe tarihi «12.12.2026 17:28» vermeli, gelen: ' . ($row['at'] ?? '');
    }
    $pw = StudentHistory::describe([
        'action' => 'USER_UPDATE', 'old_values' => json_encode(['password' => '***']),
        'new_values' => json_encode(['password' => '***']), 'created_at' => '2026-12-12 10:00:00',
    ]);
    foreach ($pw['lines'] ?? [] as $ln) {
        if (stripos($ln, 'şifre') !== false || stripos($ln, 'password') !== false) {
            $errors[] = 'describe şifre alanını satıra yazmamalı.';
        }
    }

    // Bağlantılar: yükleme, rota, migrasyon kartı, yetki
    $idx = (string) @file_get_contents(APP_ROOT . '/panel/index.php');
    if (!str_contains($idx, "require_once APP_ROOT . '/core/StudentHistory.php'")) {
        $errors[] = 'panel/index.php core/StudentHistory.php yüklemeli.';
    }
    $routes = (string) @file_get_contents(APP_ROOT . '/config/routes.php');
    if (!str_contains($routes, "/panel/ogrenci/{id}/gecmis")) {
        $errors[] = 'İşlem geçmişi rotası /panel/ogrenci/{id}/gecmis tanımlı olmalı.';
    }
    if (!preg_match("#/panel/ogrenci/\{id\}/guncelle'[^\n]*muhasebe#", $routes)) {
        $errors[] = 'Öğrenci güncelle rotası muhasebeye açık olmalı.';
    }
    $sa = (string) @file_get_contents(APP_ROOT . '/app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'student_history'") || !str_contains($sa, 'StudentHistory::apply(')) {
        $errors[] = 'Migrasyon Merkezi student_history kartını içermeli.';
    }
    $sc = (string) @file_get_contents(APP_ROOT . '/app/panel/controllers/StudentController.php');
    foreach (['StudentHistory::logUpdate(', 'StudentHistory::logCreate(', 'requireStudent(', 'EDIT_ROLES'] as $needle) {
        if (!str_contains($sc, $needle)) {
            $errors[] = "StudentController {$needle} kullanmalı.";
        }
    }

    // Sade Düzenle ekranı: renkli kartlar, alttaki düğmeler, CSS text-transform yok (Okul Şubesi v56'da kaldırıldı)
    $form = (string) @file_get_contents(APP_ROOT . '/app/panel/views/students/form.php');
    foreach (['class="sf-grid"', 'ns-card-head blue', 'Kurum Şubesi', 'sf-actions-sticky', 'id="addGuardianBtn"', 'id="guardianCardTpl"', 'data-modal-open="finCloseModal"'] as $needle) {
        if (!str_contains($form, $needle)) {
            $errors[] = "students/form.php «{$needle}» içermeli.";
        }
    }
    if (str_contains($form, 'text-transform')) {
        $errors[] = 'students/form.php CSS text-transform ile büyütmemeli (TrUpper kuralı).';
    }
    if (preg_match('/\.toUpperCase\(\)/', $form)) {
        $errors[] = 'students/form.php Türkçe metinde .toUpperCase() kullanmamalı.';
    }

    return ['errors' => $errors, 'note' => 'Alan farkı, maskeleme, okunur satır, rota/yetki, migrasyon kartı ve sade form denetlendi'];
});

$runSection(31, 'Finans Özet Kartları: Ödenen · Kalan · Geciken Dökümleri (v39)', function (): array {
    require_once APP_ROOT . '/core/helpers.php';
    require_once APP_ROOT . '/core/FinanceV2.php';
    $errors = [];

    $v2 = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/_finance_v2.php');
    foreach (['data-modal-open="finPaidModal"', 'data-modal-open="finRemainModal"', 'data-modal-open="finLateModal"', "require __DIR__ . '/_finance_summary_modals.php'"] as $n) {
        if (!str_contains($v2, $n)) {
            $errors[] = "_finance_v2.php «{$n}» içermeli.";
        }
    }

    // Partial'ı sahte verilerle çiz: geçerli ödeme + iade, iptal edilen ödeme dışarıda, açık/geciken satırlar
    $today = '2026-12-12';
    $h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $money = static fn($v): string => FinanceV2::money((float) $v);
    $base = '';
    $isClosed = false;
    $student = ['first_name' => 'AHMET', 'last_name' => 'YILMAZ', 'student_number' => '1001'];
    $fin = ['termName' => '2026-2027 DÖNEM'];
    $finInstName = 'DENEME KURUMU';
    $contract = ['agreed_amount' => 30000, 'plan_status' => 'kesin'];
    $rows = [
        ['id' => 1, 'kind' => 'pesinat', 'installment_no' => 0, 'due_date' => '2026-11-01', 'amount' => 10000, 'paid_amount' => 10000, 'status' => 'paid'],
        ['id' => 2, 'kind' => 'taksit', 'installment_no' => 1, 'due_date' => '2026-12-01', 'amount' => 10000, 'paid_amount' => 4000, 'status' => 'partial'],
        ['id' => 3, 'kind' => 'taksit', 'installment_no' => 2, 'due_date' => '2027-01-01', 'amount' => 10000, 'paid_amount' => 0, 'status' => 'pending'],
    ];
    $sum = FinanceV2::summary($contract, $rows, $today);
    $mk = static fn(string $kind, int $id, float $amt, bool $void, string $no): array => [
        'kind' => $kind, 'id' => $id, 'date' => '2026-12-01', 'created' => '2026-12-01 10:15:00', 'number' => $no, 'amount' => $amt,
        'method' => 'NAKİT', 'account' => 'ANA KASA', 'rows' => $kind === 'odeme' ? 'Peşinat' : '', 'avans' => 0.0,
        'void' => $void, 'reason' => '', 'voided' => '', 'note' => '',
    ];
    $pay = ['ready' => true, 'totals' => ['credit' => 0.0], 'ledger' => [
        $mk('odeme', 1, 15000, false, 'MKB-1'), $mk('odeme', 2, 9999, true, 'MKB-2'), $mk('iade', 1, 1000, false, 'IAD-1'),
    ]];
    ob_start();
    try {
        include APP_ROOT . '/app/panel/views/students/_finance_summary_modals.php';
    } catch (\Throwable $e) {
        $errors[] = 'Döküm pencereleri çizilemedi: ' . $e->getMessage();
    }
    $html = (string) ob_get_clean();

    foreach (['id="finPaidModal"', 'id="finRemainModal"', 'id="finLateModal"', 'data-fin-doc-print="finPaidDoc"', 'data-fin-doc-print="finRemainDoc"',
              'data-fin-doc-print="finLateDoc"', 'data-print-stamp', 'DENEME KURUMU', 'AHMET YILMAZ', '2026-2027 DÖNEM', 'finance-summary.js'] as $n) {
        if (!str_contains($html, $n)) {
            $errors[] = "Döküm çıktısı «{$n}» içermeli.";
        }
    }
    if (str_contains($html, 'MKB-2')) {
        $errors[] = 'İptal edilen ödeme Ödenen dökümünde görünmemeli.';
    }
    if (!str_contains($html, 'MKB-1') || !str_contains($html, 'IAD-1') || !str_contains($html, 'Net ödenen</td><td>14.000 ₺')) {
        $errors[] = 'Ödenen dökümü ödeme − iade = net 14.000 ₺ göstermeli.';
    }
    $late = substr($html, (int) strpos($html, 'id="finLateModal"'));
    if (!str_contains($late, '11 gün') || !str_contains($late, 'Geciken toplam</td><td>6.000 ₺') || str_contains($late, '2. Taksit')) {
        $errors[] = 'Geciken dökümü yalnız vadesi geçmiş açık satırı (1. Taksit, 11 gün, 6.000 ₺) göstermeli.';
    }
    $rem = substr($html, (int) strpos($html, 'id="finRemainModal"'), (int) strpos($html, 'id="finLateModal"') - (int) strpos($html, 'id="finRemainModal"'));
    if (str_contains($rem, 'Peşinat') || !str_contains($rem, '2. Taksit') || !str_contains($rem, 'Kalan</td><td>16.000 ₺')) {
        $errors[] = 'Kalan dökümü açık satırları ve 16.000 ₺ kalanı göstermeli (ödenmiş satır yok).';
    }
    if (substr_count($html, 'class="modal-close"') !== 3) {
        $errors[] = 'Her döküm penceresinde kırmızı × kapat olmalı.';
    }

    $js = (string) file_get_contents(APP_ROOT . '/assets/panel/js/finance-summary.js');
    foreach (['size:A4', 'data-fin-doc-print', 'data-print-stamp', 'win.print()'] as $n) {
        if (!str_contains($js, $n)) {
            $errors[] = "finance-summary.js «{$n}» içermeli.";
        }
    }

    return ['errors' => $errors, 'note' => 'Tıklanır kartlar, iptalin dışlanması, net/kalan/geciken toplamları ve A4 yazdırma denetlendi'];
});

// =========================================================================
// 32. Telefon migrasyonu «id» kolonu olmayan tablolarda (v40)
// =========================================================================
$runSection(32, 'Telefon Kartı id Olmayan Tablolarda (v40)', function (): array {
    require_once APP_ROOT . '/core/Phone.php';
    $errors = [];
    $db = new PDO('sqlite::memory:');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->sqliteCreateFunction('REGEXP', fn($p, $v) => (int) preg_match('/' . $p . '/u', (string) $v), 2);
    // Canlıdaki gibi: student_profiles birincil anahtarı user_id, «id» yok
    $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT UNIQUE, phone TEXT)');
    $db->exec('CREATE TABLE student_profiles (user_id INTEGER PRIMARY KEY, anne_tlf TEXT, baba_tlf TEXT)');
    $db->exec("INSERT INTO users VALUES (1,'05321112233','0532 111 22 33'),(2,'05321112244',NULL),(3,'admin','5329998877')");
    $db->exec("INSERT INTO student_profiles VALUES (10,'0532 444 55 66','+90 533 777 88 99'),(11,'0532 444 55 66','0312 123 45'),(12,'',NULL)");
    try {
        $r = Phone::migrateDb($db, Phone::DB_TARGETS);
        $u = Phone::migrateUsernames($db);
    } catch (\Throwable $e) {
        return ['errors' => ['migrateDb hata verdi: ' . $e->getMessage()], 'note' => ''];
    }
    $sp = $db->query('SELECT user_id, anne_tlf, baba_tlf FROM student_profiles ORDER BY user_id')->fetchAll(PDO::FETCH_NUM);
    if ($sp[0] !== [10, '5324445566', '5337778899'] || $sp[1][1] !== '5324445566' || $sp[1][2] !== '0312 123 45') {
        $errors[] = 'student_profiles telefonları yanlış çevrildi: ' . json_encode($sp);
    }
    if ($r['changed'] !== 4 || $r['invalid'] !== 1 || $r['skipped'] !== 2) {
        $errors[] = 'migrateDb sayıları beklenmedik: ' . json_encode($r);
    }
    $us = $db->query('SELECT username, phone FROM users ORDER BY id')->fetchAll(PDO::FETCH_NUM);
    if ($us[0] !== ['5321112233', '5321112233'] || $us[1][0] !== '5321112244' || $us[2] !== ['admin', '5329998877'] || $u['changed'] !== 2) {
        $errors[] = 'Kullanıcı adı/telefon çevrimi yanlış: ' . json_encode($us);
    }
    // Bursluluk «students» tablosu da id'siz olabilir
    $b = new PDO('sqlite::memory:');
    $b->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $b->exec('CREATE TABLE students (tc TEXT PRIMARY KEY, telefon TEXT)');
    $b->exec("INSERT INTO students VALUES ('1','05551234567')");
    Phone::migrateDb($b, Phone::BURS_TARGETS);
    if ($b->query('SELECT telefon FROM students')->fetchColumn() !== '5551234567') {
        $errors[] = 'Bursluluk students telefonu çevrilmedi.';
    }
    if (preg_match('/SELECT id, `\{\$col\}`/', (string) file_get_contents(APP_ROOT . '/core/Phone.php'))) {
        $errors[] = 'Phone::migrateDb «id» kolonu varsaymamalı.';
    }
    return ['errors' => $errors, 'note' => 'user_id/tc anahtarlı tablolar, aynı numaralı satırlar, sabit hat ve kullanıcı adları'];
});

// =========================================================================
// 33. Ödeme al penceresi mobil, yöntem düğmeleri, e-Arşiv & «Toplam borç göster» (v43)
// =========================================================================
$runSection(33, 'Ödeme Al Mobil, Yöntem Düğmeleri, e-Arşiv & Toplam Borç Tiki (v43)', function (): array {
    $errors = [];
    $css  = (string) file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');
    $view = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/_finance_payments.php');
    $js   = (string) file_get_contents(APP_ROOT . '/assets/panel/js/finance-payments.js');
    $rcpt = (string) file_get_contents(APP_ROOT . '/app/panel/views/finance/receipt_v2.php');
    $fp   = (string) file_get_contents(APP_ROOT . '/core/FinancePayments.php');

    // 1) Pencere içindeki <form> esnek: gövde kayar, alt çubuk telefonda erişilir
    if (!preg_match('/\.modal\s*>\s*form\s*\{[^}]*display:\s*flex;[^}]*flex-direction:\s*column;[^}]*min-height:\s*0/', $css)) {
        $errors[] = '.modal > form esnek sütun (min-height:0) kuralı yok: telefonda Ödemeyi kaydet görünmez.';
    }
    if (!preg_match('/\.modal-body\s*\{[^}]*overflow-y:\s*auto;[^}]*min-height:\s*0/', $css)) {
        $errors[] = '.modal-body min-height:0 almalı.';
    }
    // 2) Finans kutularında örnek yazı yok
    foreach (glob(APP_ROOT . '/app/panel/views/students/_finance*.php') as $f) {
        if (strpos((string) file_get_contents($f), 'placeholder=') !== false) {
            $errors[] = basename($f) . ' içinde kutu örnek yazısı (placeholder) kaldı.';
        }
    }
    if (strpos($view, 'data-share-phone data-ornek="hayir"') === false
        || strpos((string) file_get_contents(APP_ROOT . '/assets/panel/js/phone-input.js'), "getAttribute('data-ornek') !== 'hayir'") === false) {
        $errors[] = 'Veli telefonu kutusuna telefon betiği örnek yazı koymamalı.';
    }
    // 3) Ödeme yöntemi düğmeler, Nakit seçili, kart/havalede e-Arşiv
    if (preg_match('/<select[^>]*name="payment_method_id"/', $view)) {
        $errors[] = 'Ödeme yöntemi hâlâ seçmeli kutu.';
    }
    if (strpos($view, 'type="radio" name="payment_method_id"') === false || strpos($view, "=== 'nakit'") === false || strpos($view, "' checked'") === false) {
        $errors[] = 'Ödeme yöntemi radyo düğmeleri / Nakit varsayılanı yok.';
    }
    if (strpos($view, 'data-fin-earsiv-box hidden') === false || strpos($view, '/earsiv"') === false || strpos($view, "\$can['create']") === false) {
        $errors[] = 'Ödeme penceresinde yetkili e-Arşiv düğmesi yok.';
    }
    if (strpos($js, "code === 'kart' || code === 'havale'") === false || strpos($js, "getElementById('spEarsiv')") === false) {
        $errors[] = 'e-Arşiv yalnız kart/havalede görünmeli ve başlıktaki düğmeyle eşlenmeli.';
    }
    if (strpos($css, '.fin-method-btn input:checked + span') === false) {
        $errors[] = 'Seçili yöntem düğmesi belirgin değil.';
    }
    // İade alanları seçmeli kutuyu kullanmaya devam eder
    if (strpos($view, '$selectOptions = static function') === false) {
        $errors[] = '$selectOptions (iade/kapat alanları) kaldırılmamalı.';
    }
    // 4) Pencere adı
    if (strpos($view, '<h3 class="modal-title">Makbuzu gönder</h3>') === false || strpos($view, "WhatsApp'ta gönder") !== false) {
        $errors[] = 'Makbuz penceresinin adı «Makbuzu gönder» olmalı.';
    }
    // 5) Makbuz resmi: Karşılığı / Kalan borç / hesap adı yok, makbuz no Öğrenci'den önce, tutar ortalı
    $draw = substr($js, (int) strpos($js, 'function draw('), 6000);
    if (strpos($draw, "'Karşılığı'") !== false || strpos($draw, "'Kalan borç'") !== false || strpos($draw, 'r.account') !== false) {
        $errors[] = 'Makbuz resminde Karşılığı / Kalan borç / kasa adı kalmamalı.';
    }
    $pNo = strpos($draw, "['Makbuz no', r.number]");
    $pSt = strpos($draw, "['Öğrenci', r.student]");
    if ($pNo === false || $pSt === false || $pNo > $pSt) {
        $errors[] = 'Makbuz no satırı Öğrenci satırının üstünde olmalı.';
    }
    if (strpos($draw, "ctx.textAlign = 'center'") === false || strpos($draw, 'r.amount_text, W / 2') === false) {
        $errors[] = 'Tutar kutusundaki yazılar ortalı değil.';
    }
    // 6) «Toplam borç göster» tiki: resim, mesaj ve yazdırma
    $pDebt = strpos($view, 'data-share-debt');
    $pPh   = strpos($view, 'for="finSharePhone"');
    if ($pDebt === false || $pPh === false || $pDebt > $pPh || strpos($view, 'Toplam borç göster') === false) {
        $errors[] = '«Toplam borç göster» tiki telefon kutusunun üstünde olmalı.';
    }
    if (substr_count($js, 'showDebt(r)') < 3 || strpos($js, "'borc=1'") === false || strpos($js, 'r.total_debt') === false) {
        $errors[] = 'Toplam borç resim, mesaj ve yazdırma bağlantısına tikle eklenmeli.';
    }
    if (preg_match('/Kalan borç: \' \+ fmt\(r\.balance\)/', $js)) {
        $errors[] = 'Mesaj artık her zaman Kalan borç yazmamalı.';
    }
    if (strpos($rcpt, "(\$_GET['borc'] ?? '') === '1'") === false || strpos($rcpt, 'Karşılığı') !== false
        || strpos($rcpt, "\$r['account']") !== false || strpos($rcpt, "'balance'") !== false) {
        $errors[] = 'Yazdırılan makbuz: borç yalnız tikliyse, Karşılığı ve hesap adı yok.';
    }
    if (strpos($fp, "'total_debt'  => \$totalDebt") === false || strpos($fp, "FinanceV2::summary(\$contract, \$ist->fetchAll())['remaining']") === false) {
        $errors[] = 'receiptData total_debt Finans özetindeki Kalan ile aynı hesaplanmalı.';
    }
    // Kalan hesabı: iptal satırları sayılmaz, kapalı kayıtta 0
    $sumRows = [
        ['status' => 'paid', 'paid_amount' => 3000, 'due_date' => '2026-01-01', 'amount' => 3000],
        ['status' => 'cancelled', 'paid_amount' => 500, 'due_date' => '2026-02-01', 'amount' => 3000],
        ['status' => 'partial', 'paid_amount' => 1000, 'due_date' => '2099-01-01', 'amount' => 4000],
    ];
    if (FinanceV2::summary(['agreed_amount' => 10000, 'plan_status' => 'kesin'], $sumRows)['remaining'] !== 6000.0
        || FinanceV2::summary(['agreed_amount' => 10000, 'plan_status' => 'kapali'], $sumRows)['remaining'] !== 0.0) {
        $errors[] = 'Toplam borç (kalan) hesabı beklenmedik.';
    }
    return ['errors' => $errors, 'note' => 'Pencere formu esnek, örnek yazı yok, yöntem düğmeleri + e-Arşiv, «Makbuzu gönder», makbuz resmi alanları ve toplam borç tiki denetlendi'];
});

$runSection(34, 'İl / İlçe Sabit Listesi & Okul Listesi (v44)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/TrUpper.php';
    require_once APP_ROOT . '/core/IlIlce.php';
    require_once APP_ROOT . '/core/SchoolList.php';
    $prov = IlIlce::provinces();
    $dCount = 0; $seenD = 0;
    foreach (IlIlce::map() as $il => $row) { $dCount += count($row['ilceler']); }
    if (count($prov) !== 81) $errors[] = 'İl sayısı 81 olmalı: ' . count($prov);
    if ($dCount !== 973) $errors[] = 'İlçe sayısı 973 olmalı: ' . $dCount;
    if (!isset($prov[IlIlce::DEFAULT_IL]) || !IlIlce::isDistrict(IlIlce::DEFAULT_IL, IlIlce::DEFAULT_ILCE)) {
        $errors[] = 'Varsayılan ANTALYA / MANAVGAT listede olmalı.';
    }
    if (!IlIlce::isDistrict('antalya', 'manavgat') || IlIlce::isDistrict('ANTALYA', 'ÇANKAYA')) {
        $errors[] = 'İlçe ile eşleşmesi beklenmedik.';
    }
    if (IlIlce::validate('ANTALYA', 'MANAVGAT') !== []) $errors[] = 'Geçerli il/ilçe reddedildi.';
    if (!isset(IlIlce::validate('ATLANTİS', '')['city'])) $errors[] = 'Listede olmayan il kabul edildi.';
    if (!isset(IlIlce::validate('ANTALYA', 'ÇANKAYA')['district'])) $errors[] = 'Başka ilin ilçesi kabul edildi.';
    if (IlIlce::validate('ESKİ İL', 'ESKİ İLÇE', 'ESKİ İL', 'ESKİ İLÇE') !== []) $errors[] = 'Değişmeyen eski değer reddedildi.';
    if (IlIlce::validate('', '') !== []) $errors[] = 'Boş il/ilçe reddedilmemeli.';
    if (json_decode(IlIlce::jsonMap(), true) === null) $errors[] = 'jsonMap geçerli JSON değil.';

    if (count(SchoolList::SEED) !== 148) $errors[] = 'Manavgat okul sayısı 148 olmalı: ' . count(SchoolList::SEED);
    $h = [];
    foreach (SchoolList::SEED as $r) { $h[SchoolList::nameHash($r[1], SchoolList::SEED_IL, SchoolList::SEED_ILCE)] = 1; }
    if (count($h) !== count(SchoolList::SEED)) $errors[] = 'Okul adları tekrarsız olmalı.';
    if (SchoolList::fold('Şehit İlhan Öğüt') !== SchoolList::fold('ŞEHİT ILHAN OGUT')) $errors[] = 'fold Türkçe harfleri eşlemeli.';
    if (SchoolList::nameProblem('AB') === null || SchoolList::nameProblem('MANAVGAT ANADOLU LİSESİ') !== null) $errors[] = 'nameProblem beklenmedik.';

    $routes = (string) file_get_contents(APP_ROOT . '/config/routes.php');
    if (strpos($routes, "'/panel/okullar/liste'") === false || strpos($routes, "'/panel/okullar/ekle'") === false) $errors[] = 'Okul rotaları yok.';
    $idx = (string) file_get_contents(APP_ROOT . '/panel/index.php');
    if (strpos($idx, '/core/IlIlce.php') === false || strpos($idx, '/core/SchoolList.php') === false) $errors[] = 'panel/index.php yeni sınıfları yüklemeli.';
    foreach (['students/form.php', 'students/_new_student_window.php'] as $v) {
        $c = (string) file_get_contents(APP_ROOT . '/app/panel/views/' . $v);
        if (strpos($c, '_il_ilce_fields.php') === false || strpos($c, 'data-okul-sec') === false) $errors[] = $v . ': il/ilçe seçimi ve okul önerisi bağlı değil.';
    }
    $sa = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/SuperAdminController.php');
    if (strpos($sa, "'school_list'") === false) $errors[] = 'school_list migrasyon kartı yok.';
    $sc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/StudentController.php');
    if (substr_count($sc, 'IlIlce::validate(') < 2) $errors[] = 'Öğrenci kaydet/güncelle il/ilçeyi sunucuda denetlemeli.';
    $lay = (string) file_get_contents(APP_ROOT . '/app/panel/views/layouts/main.php');
    if (strpos($lay, 'school-picker.js') === false) $errors[] = 'Layout school-picker.js yüklemeli.';
    foreach (['school-picker.js', 'il-ilce.js'] as $js) {
        if (!is_file(APP_ROOT . '/assets/panel/js/' . $js)) $errors[] = $js . ' yok.';
    }
    foreach (['app/views/bursluluk.php', 'app/panel/views/auth/register.php'] as $v) {
        $c = (string) file_get_contents(APP_ROOT . '/' . $v);
        if (strpos($c, "'can_add' => false") === false) $errors[] = $v . ': halka açık sayfada ekleme kapalı olmalı.';
    }
    return ['errors' => $errors, 'note' => '81 il / 973 ilçe, varsayılan Antalya/Manavgat, 148 Manavgat okulu, rotalar, formlar ve kart denetlendi'];
});

$runSection(35, 'Koyu Tema Renk Denetimi & Mobil Taşma (v45)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/scripts/theme_check.php';
    $all = ThemeLint::run(APP_ROOT);
    $n = 0;
    foreach ($all as $file => $issues) {
        foreach ($issues as $i) {
            if (++$n <= 8) $errors[] = "{$file}:{$i['line']} {$i['prop']}: {$i['value']} — {$i['why']}";
        }
    }
    if ($n > 8) $errors[] = '… toplam ' . $n . ' sabit renk (php scripts/theme_check.php)';
    foreach (ThemeLint::undefinedTokens(APP_ROOT) as $k => $u) {
        if ($k < 5) $errors[] = "{$u['file']}:{$u['line']} tanımsız token var({$u['token']})";
    }
    // Denetleyicinin kendisi: bilinen kötü örnekleri yakalamalı, token ve işaretli sabiti geçmeli
    $bad = ThemeLint::scan('<div style="background:#fff;color:#111">', false);
    if (count($bad) !== 2) $errors[] = 'theme_check açık zemin + koyu yazıyı yakalamalı (' . count($bad) . ').';
    if (ThemeLint::scan('<div style="background:var(--card-bg);color:var(--text-primary)">', false) !== []) $errors[] = 'Token kullanan satır temiz sayılmalı.';
    if (ThemeLint::scan('.logo{background:#fff /*sabit*/}', true) !== []) $errors[] = '/*sabit*/ işareti saygı görmeli.';
    if (count(ThemeLint::scan("<?= \$ok ? '#dcfce7' : '#fef3c7' ?>", false)) !== 2) $errors[] = 'Tırnaklı (PHP ifadesi) açık renk yakalanmalı.';
    if (ThemeLint::scan("@media print { .x { background:#fff } }", true) !== []) $errors[] = '@media print blokları atlanmalı.';

    $panel = (string) file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');
    $theme = (string) file_get_contents(APP_ROOT . '/assets/panel/css/theme.css');
    foreach (['--input-bg', '--on-accent', '--brand-navy-text', '--primary-faint', '--t-blue-bg', '--t-red-fg', '--t-green-bd', '--t-purple-bd', '--t-cyan-bd'] as $t) {
        if (strpos($panel, $t . ':') === false) $errors[] = "panel.css :root {$t} tanımlamalı.";
        if (strpos($theme, $t . ':') === false) $errors[] = "theme.css koyu {$t} tanımlamalı.";
    }
    $burs = (string) file_get_contents(APP_ROOT . '/assets/panel/css/bursluluk.css');
    if (strpos($burs, '[data-theme="dark"] .burs-wrap') === false) $errors[] = 'bursluluk.css koyu tema değişkenleri yok.';
    if (strpos($panel, '.bt-scroll-x') === false) $errors[] = 'panel.css .bt-scroll-x tanımlamalı.';
    $js = (string) file_get_contents(APP_ROOT . '/assets/panel/js/panel.js');
    if (strpos($js, "w.className = 'bt-scroll-x'") === false) $errors[] = 'panel.js kabı olmayan tabloları sarmalı.';
    $md = (string) file_get_contents(APP_ROOT . '/CLAUDE.md');
    if (strpos($md, 'theme_check.php') === false) $errors[] = 'CLAUDE.md koyu tema kuralını anlatmalı.';
    return ['errors' => $errors, 'note' => 'sabit açık zemin/koyu yazı, tırnaklı renk, tanımsız token, koyu token\'lar, bursluluk koyu tema, tablo kaydırma kabı denetlendi'];
});

$runSection(36, 'Ders Programı 1. Aşama: Menü, Tanımlar, Geri Al (v46)', function (): array {
    $errors = [];
    $ctrlFile = APP_ROOT . '/app/panel/controllers/DersProgramiController.php';
    if (!is_file($ctrlFile)) return ['errors' => ['DersProgramiController.php yok.'], 'note' => ''];
    if (!class_exists('PanelController', false)) require_once APP_ROOT . '/core/PanelController.php';
    if (!class_exists('DersProgrami', false)) require_once APP_ROOT . '/core/DersProgrami.php';
    require_once $ctrlFile;

    // Menü: 3 grup, 11 düğme, sıra sabit; 1. aşama düğmeleri pencere açar
    $slugs = [];
    $stage1 = [];
    foreach (DersProgramiController::SECTIONS as $g) {
        foreach ($g['items'] as $slug => $s) {
            $slugs[] = $slug;
            if ($s['stage'] === 1) $stage1[] = $slug;
            if (!isset(DersProgramiController::ICONS[$s['icon']])) $errors[] = "{$slug}: simge tanımlı değil.";
            if (!in_array($s['tone'], ['blue', 'green', 'amber', 'red', 'purple', 'cyan'], true)) $errors[] = "{$slug}: ton geçersiz.";
            if (implode(' ', $s['lines']) !== $s['title']) $errors[] = "{$slug}: satırlar başlıkla aynı olmalı.";
            if ($s['stage'] < 1 || $s['stage'] > 6) $errors[] = "{$slug}: aşama 1–6 olmalı.";
        }
    }
    $expect = ['dersler', 'siniflar', 'ogretmenler', 'gunluk-ders-sayilari', 'siniflarda-okutulan-dersler',
        'ogretmenlere-ders-atanmasi', 'ders-programi', 'yeni-tablo', 'bilgi-panosu', 'yedekleme'];
    if ($slugs !== $expect) $errors[] = 'Menü düğmeleri/sırası değişmiş (10 düğme bekleniyor; v55: tek «Ders Programı»).';
    if ($stage1 !== ['dersler', 'siniflar', 'ogretmenler', 'gunluk-ders-sayilari']) $errors[] = '1. aşama düğmeleri yanlış.';
    foreach (['derslik', 'nobet', 'ek-ders', 'secmeli'] as $no) {
        foreach ($slugs as $sl) if (str_contains($sl, $no)) $errors[] = "Kullanıcı kararıyla çıkarılan bölüm geri gelmiş: {$sl}";
    }

    // Saf çekirdek denetimleri
    $pp = DersProgrami::parsePattern('2 + 2 + 1', 5, 14);
    if (!$pp['ok'] || $pp['value'] !== '2+2+1') $errors[] = 'parsePattern 2+2+1 kabul etmeli.';
    if (DersProgrami::parsePattern('2+2', 5, 14)['ok']) $errors[] = 'parsePattern toplam HDS tutmazsa reddetmeli.';
    if (DersProgrami::parsePattern('2+a', 4, 14)['ok']) $errors[] = 'parsePattern harf kabul etmemeli.';
    if (!DersProgrami::parsePattern('', 4, 14)['ok']) $errors[] = 'parsePattern boş değeri kabul etmeli.';
    if (DersProgrami::suggestShort('mehmet demir', 6, true) !== 'DEMİR') $errors[] = 'Öğretmen kısa adı soyadı olmalı (DEMİR).';
    if (DersProgrami::suggestShort('Türk Dili ve Edebiyatı', 6) !== 'TÜRKDİ') $errors[] = 'Ders kısa adı önerisi yanlış: ' . DersProgrami::suggestShort('Türk Dili ve Edebiyatı', 6);
    if (DersProgrami::uniqueShort('DEMİR', [DersProgrami::key('DEMİR') => true], 6) !== 'DEMİR2') $errors[] = 'uniqueShort çakışmada sayı eklemeli.';
    foreach (['9.00' => '09:00', '1545' => '15:45', '9' => '09:00', '' => ''] as $in => $out) {
        if (DersProgrami::normTime((string) $in) !== $out) $errors[] = "normTime({$in}) → {$out} olmalı.";
    }
    if (DersProgrami::normTime('25:00') !== null || DersProgrami::normTime('abc') !== null) $errors[] = 'normTime geçersiz saati reddetmeli.';
    if (DersProgrami::addMinutes('09:00', 40) !== '09:40') $errors[] = 'addMinutes yanlış.';
    if (DersProgrami::periodErrors([1 => ['start' => '09:00', 'end' => '09:40'], 2 => ['start' => '09:30', 'end' => '10:10']]) === []) $errors[] = 'periodErrors çakışan saatleri yakalamalı.';
    if (DersProgrami::periodErrors([1 => ['start' => '09:00', 'end' => '09:40'], 2 => ['start' => '09:45', 'end' => '']]) !== []) $errors[] = 'periodErrors boş bitişi kabul etmeli.';
    // Ders süresi: varsayılan 40, ayarlanabilir; bitişler sonraki başlangıçta kesilir, sonuç denetimden geçer
    if (DersProgrami::DEFAULT_LESSON !== 40 || DersProgrami::MIN_LESSON > 30) $errors[] = 'Ders süresi varsayılanı 40 olmalı ve 30 dakikaya inebilmeli.';
    $dpStarts = [];
    foreach (DersProgrami::DEFAULT_STARTS as $i => $st) { $dpStarts[$i + 1] = $st; }
    $dpStarts[15] = '';
    $dpEnds = DersProgrami::fillEnds($dpStarts, 40);
    if (($dpEnds[1] ?? '') !== '09:40' || ($dpEnds[10] ?? '') !== '16:20' || ($dpEnds[14] ?? '') !== '19:10' || ($dpEnds[15] ?? 'x') !== '') {
        $errors[] = 'fillEnds 40 dk: 1. saat 09:40, 10. saat 16:20 (sonraki başlangıçta kesilir), 14. saat 19:10, boş saat boş olmalı.';
    }
    $dpEnds30 = DersProgrami::fillEnds($dpStarts, 30);
    if (($dpEnds30[1] ?? '') !== '09:30' || ($dpEnds30[10] ?? '') !== '16:15') $errors[] = 'fillEnds 30 dk yanlış.';
    $dpChk = [];
    foreach ($dpStarts as $no => $st) { $dpChk[$no] = ['start' => $st, 'end' => $dpEnds[$no]]; }
    if (DersProgrami::periodErrors($dpChk) !== []) $errors[] = 'fillEnds sonucu zil saati denetiminden geçmeli.';
    if (!str_contains((string) file_get_contents(__DIR__ . '/../core/DersProgrami.php'), 'lesson_minutes')) $errors[] = 'dp_tables.lesson_minutes kolonu olmalı.';
    if (DersProgrami::dayRangeError(0, 0, 14) !== null) $errors[] = 'Kapalı gün (0,0) geçerli olmalı.';
    if (DersProgrami::dayRangeError(5, 3, 14) === null || DersProgrami::dayRangeError(1, 15, 14) === null) $errors[] = 'dayRangeError ters/aşan aralığı reddetmeli.';
    if (DersProgrami::openBoxes([1 => [1, 8], 2 => [0, 0]], 3, 14) !== 8 + 0 + 14) $errors[] = 'openBoxes yanlış (eksik gün tam açık sayılır).';
    $op = DersProgrami::diffOp('dp_courses', ['id' => 3], ['sort_order' => 1, 'removed' => 0], ['sort_order' => 1, 'removed' => 1]);
    if ($op === null || $op['a'] !== ['removed' => 1] || $op['b'] !== ['removed' => 0]) $errors[] = 'diffOp yalnız değişen kolonu yazmalı.';
    if (DersProgrami::diffOp('dp_courses', ['id' => 3], ['removed' => 0], ['removed' => 0]) !== null) $errors[] = 'diffOp değişiklik yoksa null dönmeli.';
    $inv = DersProgrami::invertOps([['t' => 'a', 'k' => [], 'b' => ['x' => 1], 'a' => ['x' => 2]], ['t' => 'b', 'k' => [], 'b' => null, 'a' => ['y' => 1]]]);
    if ($inv[0]['t'] !== 'b' || $inv[0]['a'] !== null || $inv[1]['a'] !== ['x' => 1]) $errors[] = 'invertOps sırayı ve önce/sonrayı çevirmeli.';
    try { DersProgrami::validateOp(['t' => 'users', 'k' => ['id' => 1], 'b' => ['password_hash' => 'x'], 'a' => ['password_hash' => 'y']]); $errors[] = 'validateOp şifre kolonunu reddetmeli.'; } catch (\InvalidArgumentException $e) {}
    try { DersProgrami::validateOp(['t' => 'payments', 'k' => ['id' => 1], 'b' => [], 'a' => []]); $errors[] = 'validateOp izinsiz tabloyu reddetmeli.'; } catch (\InvalidArgumentException $e) {}
    try { DersProgrami::validateOp(['t' => 'dp_courses', 'k' => ['id' => 1], 'b' => null, 'a' => ['removed' => 0]]); $errors[] = 'validateOp dp_courses satır eklemeyi reddetmeli.'; } catch (\InvalidArgumentException $e) {}
    try { DersProgrami::validateOp(['t' => 'dp_class_days', 'k' => ['table_id' => 1, 'class_id' => 2, 'day_no' => 3], 'b' => null, 'a' => ['first_period' => 1, 'last_period' => 8]]); } catch (\InvalidArgumentException $e) { $errors[] = 'validateOp dp_class_days eklemeyi kabul etmeli.'; }
    $sql = DersProgrami::schemaSql();
    foreach (DersProgrami::TABLES as $t) {
        if (!isset($sql[$t])) $errors[] = "schemaSql {$t} tablosunu kurmalı.";
    }
    foreach ($sql as $t => $q) {
        if (!str_starts_with($q, 'CREATE TABLE IF NOT EXISTS')) $errors[] = "{$t}: IF NOT EXISTS olmalı.";
        if (stripos($q, 'DROP ') !== false || stripos($q, 'FOREIGN KEY') !== false) $errors[] = "{$t}: DROP/FOREIGN KEY olmamalı.";
    }
    if (array_keys(DersProgrami::PERMISSIONS) !== ['read', 'update', 'publish']) $errors[] = 'Yetkiler dp_read/dp_update/dp_publish olmalı.';

    // Bağlantılar: rotalar, görünümler, betik, yetki, migrasyon kartı, çekirdek yükleme
    $routes = (string) file_get_contents(APP_ROOT . '/config/routes.php');
    foreach (["'/panel/ders-programi',", "'/panel/ders-programi/veri',", "'/panel/ders-programi/islem',", "'/panel/ders-programi/nabiz',", "'/panel/program',"] as $r) {
        if (strpos($routes, $r) === false) $errors[] = "Rota eksik: {$r}";
    }
    if (strpos($routes, "'/panel/ders-programi/{bolum}'") !== false) $errors[] = 'Eski «yapım aşamasında» bölüm rotası kalmamalı.';
    foreach (['menu', 'kurulum'] as $v) {
        if (!is_file(APP_ROOT . "/app/panel/views/ders_programi/{$v}.php")) $errors[] = "Görünüm yok: ders_programi/{$v}";
    }
    $menu = (string) file_get_contents(APP_ROOT . '/app/panel/views/ders_programi/menu.php');
    foreach (['dpWinAyarlar', 'dpWinDersler', 'dpWinSiniflar', 'dpWinOgretmenler', 'dpWinGunluk', 'dpWinSaatler', 'dpWinGecmis', 'id="dpBoot"', 'data-dp-action="geri_al"', 'data-dp-action="yinele"', '/panel/program'] as $m) {
        if (strpos($menu, $m) === false) $errors[] = "Menü görünümünde «{$m}» yok.";
    }
    $js = (string) @file_get_contents(APP_ROOT . '/assets/panel/js/ders-programi.js');
    foreach (["'ders_kaydet'", "'sinif_kaydet'", "'ogretmen_kaydet'", "'gunler_kaydet'", "'saatler_kaydet'", "'geri_don'", "'F4'", "'F7'", "'F5'", '/panel/ders-programi/nabiz', 'esc(msg)'] as $m) {
        if (strpos($js, $m) === false) $errors[] = "ders-programi.js içinde «{$m}» yok.";
    }
    $ctrl = (string) file_get_contents($ctrlFile);
    foreach (["'ayarlar'", "'ders_kaydet'", "'ders_sil'", "'ders_geri'", "'sinif_kaydet'", "'sinif_sira'", "'ogretmen_kaydet'", "'ogretmen_sira'", "'gunler_kaydet'", "'saatler_kaydet'"] as $o) {
        if (strpos($ctrl, $o) === false) $errors[] = "Kayıt ucunda {$o} işlemi yok.";
    }
    if (substr_count($ctrl, 'CSRF::verifyOrFail()') < 2) $errors[] = 'Ders Programı POST uçları CSRF denetlemeli.';
    if (strpos($ctrl, "Auth::can('dp_update')") === false) $errors[] = 'Düzenleme dp_update yetkisi istemeli.';
    if (preg_match('/password_hash\'\s*=>|AuditService::log\([^;]*password/', $ctrl)) $errors[] = 'Denetim kaydına şifre yazılmamalı.';
    $rm = (string) file_get_contents(APP_ROOT . '/middleware/RoleMiddleware.php');
    if (!preg_match("~'/panel/ders-programi'\s*=>\s*'dp_read'~", $rm)) $errors[] = 'RoleMiddleware Ders Programı için dp_read istemeli.';
    $sa = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/SuperAdminController.php');
    if (strpos($sa, "'ders_programi'          => DersProgrami::apply(\$db)") === false || strpos($sa, "'school_list', 'ders_programi'") === false) $errors[] = 'Migrasyon kartı ders_programi bağlı değil.';
    if (strpos($sa, 'dersProgramiCard($db)') === false) $errors[] = 'Migrasyon kartı listede yok.';
    $idx = (string) file_get_contents(APP_ROOT . '/panel/index.php');
    if (strpos($idx, "require_once APP_ROOT . '/core/DersProgrami.php';") === false) $errors[] = 'panel/index.php DersProgrami.php yüklemeli.';
    if (!is_file(APP_ROOT . '/assets/panel/css/ders-programi.css')) $errors[] = 'ders-programi.css yok.';
    if (function_exists('get_navigation')) {
        $found = false;
        foreach (get_navigation('admin') as $sec) {
            foreach ($sec['items'] as $it) {
                if (($it['url'] ?? '') === '/panel/ders-programi' && $sec['section'] === 'Ders Programı') $found = true;
            }
        }
        if (!$found) $errors[] = 'Sol menüde (admin) Ders Programı bölümü yok.';
    }
    return ['errors' => $errors, 'note' => '11 düğme + aşama, kısa ad/yerleşme biçimi/saat denetimleri, geri al op\'ları ve beyaz liste, şema, rotalar, pencereler, CSRF/yetki, migrasyon kartı denetlendi'];
});

$runSection(37, 'Ders Programı 2. Aşama: Ders Dağıtımı (v47)', function (): array {
    $errors = [];
    $ctrlFile = APP_ROOT . '/app/panel/controllers/DersProgramiController.php';
    if (!class_exists('PanelController', false)) require_once APP_ROOT . '/core/PanelController.php';
    if (!class_exists('DersProgrami', false)) require_once APP_ROOT . '/core/DersProgrami.php';
    if (!class_exists('DersProgramiController', false)) require_once $ctrlFile;

    // Açık aşama: 2 → dağıtım düğmeleri pencere açar, sonraki aşamalar «gelecek» der
    if (DersProgramiController::STAGE < 2) $errors[] = 'DersProgramiController::STAGE en az 2 olmalı.';
    $open = [];
    foreach (DersProgramiController::SECTIONS as $g) {
        foreach ($g['items'] as $slug => $s) if ($s['stage'] <= DersProgramiController::STAGE) $open[] = $slug;
    }
    foreach (['siniflarda-okutulan-dersler', 'ogretmenlere-ders-atanmasi'] as $sl) {
        if (!in_array($sl, $open, true)) $errors[] = "{$sl} 2. aşamada açılmalı.";
    }

    // Saf hesaplar
    $L = [
        ['id' => 1, 'class' => 10, 'course' => 5, 'hours' => 4, 'teacher' => 7, 'group' => 0],
        ['id' => 2, 'class' => 10, 'course' => 6, 'hours' => 2, 'teacher' => 7, 'group' => 3],
        ['id' => 3, 'class' => 11, 'course' => 6, 'hours' => 2, 'teacher' => 7, 'group' => 3],
        ['id' => 4, 'class' => 11, 'course' => 5, 'hours' => 4, 'teacher' => 0, 'group' => 0],
    ];
    if (DersProgrami::classTotals($L) !== [10 => 6, 11 => 6]) $errors[] = 'classTotals sınıf başına toplamı vermeli.';
    if ((DersProgrami::teacherTotals($L)[7] ?? null) !== 6) $errors[] = 'teacherTotals ortak dersi bir kez saymalı (4 + 2 = 6).';
    if (isset(DersProgrami::teacherTotals($L)[0])) $errors[] = 'teacherTotals atanmamış dersi saymamalı.';
    if (DersProgrami::teacherArea(5, 8) !== 40 || DersProgrami::teacherArea(5, 8, 3) !== 37) $errors[] = 'teacherArea gün × saat − kapalı olmalı.';
    $plan = DersProgrami::copyPlan([['course' => 5], ['course' => 6], ['course' => 6]], [['course' => 6]]);
    if (array_map(static fn ($r) => $r['course'], $plan) !== [5, 6]) $errors[] = 'copyPlan hedefte olan dersi atlamalı, eksik sayıyı kopyalamalı.';
    $mc = DersProgrami::mergeCheck([$L[1], $L[2]]);
    if ($mc['error'] !== null || $mc['group'] !== 3 || $mc['teacher'] !== 7) $errors[] = 'mergeCheck mevcut grubu ve öğretmeni bulmalı.';
    if (DersProgrami::mergeCheck([$L[0]])['error'] === null) $errors[] = 'mergeCheck tek satırı reddetmeli.';
    if (DersProgrami::mergeCheck([$L[0], $L[1]])['error'] === null) $errors[] = 'mergeCheck farklı dersleri reddetmeli.';
    if (DersProgrami::mergeCheck([$L[0], ['id' => 9, 'class' => 10, 'course' => 5, 'hours' => 4, 'teacher' => 0, 'group' => 0]])['error'] === null) $errors[] = 'mergeCheck aynı sınıfı iki kez reddetmeli.';
    if (DersProgrami::mergeCheck([$L[0], ['id' => 9, 'class' => 12, 'course' => 5, 'hours' => 4, 'teacher' => 8, 'group' => 0]])['error'] === null) $errors[] = 'mergeCheck farklı öğretmenleri reddetmeli.';
    if (!DersProgrami::mergeCheck([$L[3], ['id' => 9, 'class' => 12, 'course' => 5, 'hours' => 3, 'teacher' => 0, 'group' => 0]])['hours_differ']) $errors[] = 'mergeCheck farklı saati uyarmalı.';

    // Beyaz liste: dp_lessons yazılabilir, şifre/başka kolon yazılamaz
    try { DersProgrami::validateOp(['t' => 'dp_lessons', 'k' => ['id' => 1], 'b' => null, 'a' => ['table_id' => 1, 'class_id' => 2, 'course_id' => 3, 'hours' => 2, 'pattern' => '', 'teacher_id' => null, 'group_id' => null, 'sort_order' => 1]]); } catch (\InvalidArgumentException $e) { $errors[] = 'validateOp dp_lessons eklemeyi kabul etmeli: ' . $e->getMessage(); }
    try { DersProgrami::validateOp(['t' => 'dp_lessons', 'k' => ['id' => 1], 'b' => ['hours' => 1], 'a' => ['created_by' => 9]]); $errors[] = 'validateOp dp_lessons dışı kolonu reddetmeli.'; } catch (\InvalidArgumentException $e) {}

    // Uçlar ve pencereler
    $ctrl = (string) file_get_contents($ctrlFile);
    foreach (["'ders_ver'", "'ders_satir_kaydet'", "'ders_cikar'", "'ders_kopyala'", "'ortak_birlestir'", "'ortak_coz'", "'ogretmen_ver'", "'ogretmen_birak'", "'atama_bicimi'"] as $o) {
        if (strpos($ctrl, $o) === false) $errors[] = "Kayıt ucunda {$o} işlemi yok.";
    }
    if (strpos($ctrl, 'programa yerleştirilmiş') === false) $errors[] = 'Yerleştirilmiş ders silinmeden önce uyarı vermeli.';
    $menu = (string) file_get_contents(APP_ROOT . '/app/panel/views/ders_programi/menu.php');
    foreach (['dpWinOkutulan', 'dpWinAtama', 'dpWinKopyala', 'dpWinOrtak', 'dpWinBos', 'DersProgramiController::STAGE'] as $m) {
        if (strpos($menu, $m) === false) $errors[] = "Menü görünümünde «{$m}» yok.";
    }
    $js = (string) file_get_contents(APP_ROOT . '/assets/panel/js/ders-programi.js');
    foreach (["'ders_ver'", "'ders_kopyala'", "'ortak_birlestir'", "'ortak_coz'", "'ogretmen_ver'", "'ogretmen_birak'", "'atama_bicimi'", 'renderOkutulan', 'renderAtama', 'renderBos', 'printOkutulan', 'printAtama', "'F6'", "'F2'", 'tema-sabit-basla', 'tema-sabit-bitir'] as $m) {
        if (strpos($js, $m) === false) $errors[] = "ders-programi.js içinde «{$m}» yok.";
    }
    $css = (string) file_get_contents(APP_ROOT . '/assets/panel/css/ders-programi.css');
    foreach (['.dp-win-xl', '.dp-cols-3', '--puff-face-a'] as $c) {
        if (strpos($css, $c) === false) $errors[] = "ders-programi.css içinde «{$c}» yok.";
    }
    return ['errors' => $errors, 'note' => 'açık aşama, sınıf/öğretmen toplamı (ortak ders bir kez), kopyalama planı, ortak ders kuralları, dp_lessons beyaz listesi, 9 işlem ucu, 5 pencere, yazdırma denetlendi'];
});

$runSection(38, 'Ders Programı 3. Aşama: Program Izgarası (v48)', function (): array {
    $errors = [];
    $ctrlFile = APP_ROOT . '/app/panel/controllers/DersProgramiController.php';
    if (!class_exists('PanelController', false)) require_once APP_ROOT . '/core/PanelController.php';
    if (!class_exists('DersProgrami', false)) require_once APP_ROOT . '/core/DersProgrami.php';
    if (!class_exists('DersProgramiController', false)) require_once $ctrlFile;

    // Açık aşama: 3 → program pencereleri ve Yeni Tablo açılır; Otomat (4) henüz değil
    if (DersProgramiController::STAGE < 3) $errors[] = 'DersProgramiController::STAGE en az 3 olmalı.';
    $open = [];
    $all = [];
    foreach (DersProgramiController::SECTIONS as $g) {
        foreach ($g['items'] as $slug => $it) {
            $all[$slug] = $it['stage'];
            if ($it['stage'] <= DersProgramiController::STAGE) $open[] = $slug;
        }
    }
    foreach (['ders-programi', 'yeni-tablo'] as $sl) {
        if (!in_array($sl, $open, true)) $errors[] = "{$sl} 3. aşamada açılmalı.";
    }
    foreach ($all as $slug => $st) if ($st > DersProgramiController::STAGE && in_array($slug, $open, true)) $errors[] = "{$slug} henüz açılmamalı.";

    // Bloklar
    if (DersProgrami::patternBlocks('2+1', 3) !== [2, 1]) $errors[] = 'patternBlocks 2+1 → [2,1] olmalı.';
    if (DersProgrami::patternBlocks('1+2+2', 5) !== [2, 2, 1]) $errors[] = 'patternBlocks büyükten küçüğe sıralamalı.';
    if (DersProgrami::patternBlocks('2+2', 3) !== [1, 1, 1]) $errors[] = 'patternBlocks toplamı tutmayan biçimde 1\'er saat vermeli.';
    if (DersProgrami::patternBlocks('x', 2) !== [1, 1] || DersProgrami::patternBlocks('', 0) !== []) $errors[] = 'patternBlocks geçersiz biçim/0 saat.';
    if (DersProgrami::remainingBlocks('2+2+1', 5, [2]) !== [2, 1]) $errors[] = 'remainingBlocks yerleşen bloğu düşmeli.';
    if (DersProgrami::remainingBlocks('2+2+1', 5, [2, 2, 1]) !== []) $errors[] = 'remainingBlocks tümü yerleşince boş olmalı.';
    if (DersProgrami::remainingBlocks('2+1', 3, [3]) !== []) $errors[] = 'remainingBlocks eşleşmeyen büyük bloğu küçüklerden düşmeli.';
    if (DersProgrami::remainingBlocks('2+2', 4, [1]) !== [2, 1]) $errors[] = 'remainingBlocks eşleşmeyen 1 saati bir parçadan kırpmalı.';

    // Uygunluk
    $ctx = [
        'days' => 5, 'periods' => 8,
        'teacher' => ['closed' => ['1-1' => true], 'busy' => ['1-2' => true]],
        'classes' => [['name' => '9-A', 'range' => [2 => [0, 0], 3 => [2, 6]], 'closed' => ['1-4' => true], 'busy' => ['1-2' => true, '1-3' => true]]],
    ];
    $want = ['1-1' => 't_closed', '1-2' => 'both', '1-3' => 'c_busy', '1-4' => 'c_closed', '1-5' => 'ok', '2-1' => 'c_closed', '3-1' => 'c_closed', '3-2' => 'ok', '4-8' => 'ok'];
    foreach ($want as $k => $st) {
        [$d, $p] = array_map('intval', explode('-', $k));
        $got = DersProgrami::cellState($ctx, $d, $p);
        if ($got !== $st) $errors[] = "cellState {$k}: {$st} beklendi, {$got} geldi.";
    }
    $ctx2 = $ctx;
    $ctx2['classes'][0]['busy'] = [];
    if (DersProgrami::cellState($ctx2, 1, 2) !== 'one') $errors[] = 'cellState öğretmen dolu, sınıf boş → one olmalı.';
    if (DersProgrami::cellProblem($ctx, 1, 5) !== null) $errors[] = 'cellProblem uygun kutuda null olmalı.';
    if (DersProgrami::cellProblem($ctx, 6, 1) === null || DersProgrami::cellProblem($ctx, 1, 9) === null) $errors[] = 'cellProblem program dışını reddetmeli.';
    if (!DersProgrami::classOpen(['range' => []], 4, 8) || DersProgrami::classOpen(['range' => [4 => [0, 0]]], 4, 1)) $errors[] = 'classOpen: satırsız gün açık, [0,0] kapalı.';
    $f = DersProgrami::fitBlock($ctx, 1, 5, [2, 1]);
    if ($f['size'] !== 2) $errors[] = 'fitBlock sığan en büyük bloğu seçmeli.';
    $f = DersProgrami::fitBlock($ctx, 1, 8, [2, 1]);
    if ($f['size'] !== 1) $errors[] = 'fitBlock gün sonunda küçük bloğa düşmeli.';
    $f = DersProgrami::fitBlock($ctx, 1, 3, [2, 1]);
    if ($f['size'] !== 0 || $f['error'] === null) $errors[] = 'fitBlock dolu kutuda hata vermeli.';
    if (DersProgrami::fitBlock($ctx, 1, 5, [])['error'] === null) $errors[] = 'fitBlock kalan blok yoksa hata vermeli.';

    // Öğretmene özel ayarlar
    $ns = DersProgrami::normTeacherSettings(['bosluk' => 'e', 'farkli_gun' => 'X', 'gunluk_max' => 99], 8);
    if ($ns !== ['bosluk' => 'E', 'farkli_gun' => '', 'gunluk_max' => 8]) $errors[] = 'normTeacherSettings beyaz liste/üst sınır uygulamalı.';
    if (DersProgrami::encodeTeacherSettings(DersProgrami::TEACHER_SETTINGS_DEFAULT) !== null) $errors[] = 'encodeTeacherSettings varsayılanda null dönmeli.';
    if (DersProgrami::decodeTeacherSettings('{bozuk') !== DersProgrami::TEACHER_SETTINGS_DEFAULT) $errors[] = 'decodeTeacherSettings bozuk JSON\'da varsayılan dönmeli.';
    if (DersProgrami::decodeTeacherSettings((string) DersProgrami::encodeTeacherSettings(['bosluk' => 'H', 'gunluk_max' => 5])) !== ['bosluk' => 'H', 'farkli_gun' => '', 'gunluk_max' => 5]) $errors[] = 'Özel ayar JSON gidiş-dönüş bozuk.';

    // Beyaz liste: yerleşim ve kapalı kutu yazılabilir, başka kolon yazılamaz
    try { DersProgrami::validateOp(['t' => 'dp_placements', 'k' => ['lesson_id' => 1, 'day_no' => 1, 'period_no' => 1], 'b' => null, 'a' => ['table_id' => 1, 'block_no' => 1, 'locked' => 0]]); } catch (\InvalidArgumentException $e) { $errors[] = 'validateOp dp_placements eklemeyi kabul etmeli.'; }
    try { DersProgrami::validateOp(['t' => 'dp_closed', 'k' => ['table_id' => 1, 'owner_type' => 'ogretmen', 'owner_id' => 2, 'day_no' => 1, 'period_no' => 1], 'b' => null, 'a' => []]); } catch (\InvalidArgumentException $e) { $errors[] = 'validateOp dp_closed eklemeyi kabul etmeli.'; }
    try { DersProgrami::validateOp(['t' => 'dp_teachers', 'k' => ['id' => 1], 'b' => ['settings' => null], 'a' => ['settings' => '{}']]); } catch (\InvalidArgumentException $e) { $errors[] = 'validateOp dp_teachers.settings yazmayı kabul etmeli.'; }
    try { DersProgrami::validateOp(['t' => 'dp_placements', 'k' => ['lesson_id' => 1, 'day_no' => 1, 'period_no' => 1], 'b' => ['locked' => 0], 'a' => ['created_by' => 9]]); $errors[] = 'validateOp dp_placements dışı kolonu reddetmeli.'; } catch (\InvalidArgumentException $e) {}

    // Uçlar, pencereler, betik, stil
    $ctrl = (string) file_get_contents($ctrlFile);
    foreach (["'yerlestir'", "'kaldir'", "'tasi'", "'kilit'", "'kapat_ac'", "'toplu_sil'", "'ozel_ayar'", "'yeni_tablo'", 'DP_NEW_TABLE', 'Önce bu derse öğretmen atayın'] as $o) {
        if (strpos($ctrl, $o) === false) $errors[] = "Kayıt ucunda «{$o}» yok.";
    }
    $menu = (string) file_get_contents(APP_ROOT . '/app/panel/views/ders_programi/menu.php');
    foreach (['dpWinProgram', 'dpWinYeniTablo', 'dpWinOzel', 'dpWinSil'] as $m) {
        if (strpos($menu, $m) === false) $errors[] = "Menü görünümünde «{$m}» yok.";
    }
    $js = (string) file_get_contents(APP_ROOT . '/assets/panel/js/ders-programi.js');
    foreach (["'yerlestir'", "'kaldir'", "'tasi'", "'kilit'", "'kapat_ac'", "'toplu_sil'", "'ozel_ayar'", "'yeni_tablo'", 'renderProgram', 'renderYeniTablo', 'renderOzel', 'renderSil', 'PROG_KEYS', "'F8'", 'dragstart', "closedCount('ogretmen', tid)"] as $m) {
        if (strpos($js, $m) === false) $errors[] = "ders-programi.js içinde «{$m}» yok.";
    }
    $css = (string) file_get_contents(APP_ROOT . '/assets/panel/css/ders-programi.css');
    foreach (['.dp-pgrid', '.dp-cell[data-state="ok"]', '.dp-cell[data-state="one"]', '.dp-cell[data-state="both"]', '.dp-cell[data-state="t_closed"]', '.dp-cell[data-state="c_busy"]', '.dp-cell[data-state="c_closed"]', '#dpWinOzel'] as $c) {
        if (strpos($css, $c) === false) $errors[] = "ders-programi.css içinde «{$c}» yok.";
    }
    foreach (['panel.css', 'theme.css'] as $f) {
        $t = (string) file_get_contents(APP_ROOT . '/assets/panel/css/' . $f);
        foreach (['--dp-ok-bg', '--dp-tclosed-bg', '--dp-cbusy-bg', '--dp-cclosed-bg', '--dp-stripe', '--dp-pal-8'] as $tok) {
            if (strpos($t, $tok . ':') === false) $errors[] = "{$f} içinde {$tok} token'ı yok.";
        }
    }
    return ['errors' => $errors, 'note' => 'açık aşama, blok/kalan blok, 6 renk durumu, uygun blok seçimi, özel ayarlar, yerleşim beyaz listesi, 8 işlem ucu, 4 pencere, renk token\'ları denetlendi'];
});

$runSection(39, 'Ders Programı 4. Aşama: Otomat (v49)', function (): array {
    $errors = [];
    $ctrlFile = APP_ROOT . '/app/panel/controllers/DersProgramiController.php';
    if (!class_exists('PanelController', false)) require_once APP_ROOT . '/core/PanelController.php';
    if (!class_exists('DersProgrami', false)) require_once APP_ROOT . '/core/DersProgrami.php';
    if (!class_exists('DersProgramiController', false)) require_once $ctrlFile;
    if (DersProgramiController::STAGE < 4) $errors[] = 'DersProgramiController::STAGE en az 4 olmalı.';

    // Otomat ayarları
    $n = DersProgrami::normAutoSettings(['bosluk' => 'e', 'hafta_bosluk' => 99, 'ara_bosluk' => -3, 'farkli_gun' => 'x', 'gunluk_max' => 50, 'grup_farkli' => 'E'], 8);
    if (($n['bosluk'] ?? '') !== 'E' || ($n['gunluk_max'] ?? -1) > 8 || ($n['ara_bosluk'] ?? -1) < 0 || ($n['grup_farkli'] ?? '') !== 'E') $errors[] = 'normAutoSettings beyaz liste/sınır uygulamalı.';
    if (DersProgrami::encodeAutoSettings(DersProgrami::AUTO_DEFAULT, 8) !== null) $errors[] = 'encodeAutoSettings varsayılanda null dönmeli.';
    if (DersProgrami::decodeAutoSettings('{bozuk', 8) !== DersProgrami::AUTO_DEFAULT) $errors[] = 'decodeAutoSettings bozuk JSON\'da varsayılan dönmeli.';
    $rt = DersProgrami::decodeAutoSettings((string) DersProgrami::encodeAutoSettings(['bosluk' => 'E', 'gunluk_max' => 6] + DersProgrami::AUTO_DEFAULT, 8), 8);
    if ($rt['bosluk'] !== 'E' || $rt['gunluk_max'] !== 6) $errors[] = 'Otomat ayarı JSON gidiş-dönüş bozuk.';
    try { DersProgrami::validateOp(['t' => 'dp_tables', 'k' => ['id' => 1], 'b' => ['auto_settings' => null], 'a' => ['auto_settings' => '{}']]); } catch (\InvalidArgumentException $e) { $errors[] = 'validateOp dp_tables.auto_settings yazmayı kabul etmeli.'; }

    // Otomat sonucu sunucu denetimi
    $ctx = [
        'day_count' => 2, 'period_count' => 4,
        'lessons' => [
            1 => ['class' => 10, 'teacher' => 5, 'group' => 0, 'hours' => 2],
            2 => ['class' => 11, 'teacher' => 5, 'group' => 0, 'hours' => 1],
            3 => ['class' => 12, 'teacher' => 0, 'group' => 0, 'hours' => 1],
        ],
        'class_days' => [11 => [2 => [0, 0]]],
        'closed' => ['ogretmen' => [5 => [[1, 4]]], 'sinif' => []],
        'daily_max' => [5 => 0],
        'live_classes' => [10 => true, 11 => true, 12 => true],
        'live_teachers' => [5 => true],
    ];
    $ok = [[1, 1, 1, 1, 0], [1, 1, 2, 1, 0], [2, 1, 3, 2, 0]];
    if (DersProgrami::autoCheck($ctx, [], $ok) !== []) $errors[] = 'autoCheck geçerli planı kabul etmeli: ' . implode(' | ', DersProgrami::autoCheck($ctx, [], $ok));
    $bad = [
        'çift kayıt'       => [[1, 1, 1, 1, 0], [2, 1, 1, 2, 0]],
        'kapalı saat'      => [[2, 1, 4, 1, 0]],
        'sınıf kapalı gün' => [[2, 2, 1, 1, 0]],
        'öğretmensiz'      => [[3, 1, 1, 1, 0]],
        'fazla saat'       => [[2, 1, 1, 1, 0], [2, 1, 2, 2, 0]],
        'yeni kilit'       => [[2, 1, 1, 1, 1]],
        'aralıklı blok'    => [[1, 1, 1, 1, 0], [1, 1, 3, 1, 0]],
        'program dışı'     => [[2, 3, 1, 1, 0]],
    ];
    foreach ($bad as $name => $plan) {
        if (DersProgrami::autoCheck($ctx, [], $plan) === []) $errors[] = "autoCheck «{$name}» planını reddetmeli.";
    }
    $locked = [[1, 2, 1, 1, 1], [1, 2, 2, 1, 1]];
    if (DersProgrami::autoCheck($ctx, $locked, [[2, 1, 1, 1, 0]]) === []) $errors[] = 'autoCheck kilitli yerleşimin silinmesini reddetmeli.';
    if (DersProgrami::autoCheck($ctx, $locked, array_merge($locked, [[2, 1, 1, 1, 0]])) !== []) $errors[] = 'autoCheck kilitliyi koruyan planı kabul etmeli.';
    $ctx['daily_max'][5] = 1;
    if (DersProgrami::autoCheck($ctx, [], [[1, 1, 1, 1, 0], [1, 1, 2, 1, 0]]) === []) $errors[] = 'autoCheck günlük en çok ders sınırını aşan planı reddetmeli.';

    // Uç, pencere, betik, stil
    $ctrl = (string) file_get_contents($ctrlFile);
    foreach (["'otomat_ayar'", "'otomat_uygula'", 'DP_AUTO', 'autoCheck', 'dp-otomat.js'] as $o) {
        if (strpos($ctrl, $o) === false) $errors[] = "Denetleyicide «{$o}» yok.";
    }
    $menu = (string) file_get_contents(APP_ROOT . '/app/panel/views/ders_programi/menu.php');
    foreach (['dpWinOtomat', 'dpWinRapor', 'dpWinOtomatAyar'] as $m) {
        if (strpos($menu, $m) === false) $errors[] = "Menü görünümünde «{$m}» yok.";
    }
    $js = (string) file_get_contents(APP_ROOT . '/assets/panel/js/ders-programi.js');
    foreach (['renderOtomat', 'renderRapor', 'renderOtomatAyar', "'otomat_uygula'", "'otomat_ayar'", 'startAuto', 'goLesson', 'printRapor'] as $m) {
        if (strpos($js, $m) === false) $errors[] = "ders-programi.js içinde «{$m}» yok.";
    }
    if (strpos($js, 'data-dp-later="4"') !== false) $errors[] = '4. aşama düğmeleri artık «sonraki aşama» olmamalı.';
    $eng = APP_ROOT . '/assets/panel/js/dp-otomat.js';
    if (!is_file($eng)) $errors[] = 'assets/panel/js/dp-otomat.js yok.';
    $css = (string) file_get_contents(APP_ROOT . '/assets/panel/css/ders-programi.css');
    foreach (['.dp-o-bar', '.dp-rp', '.dp-oa-row'] as $c) {
        if (strpos($css, $c) === false) $errors[] = "ders-programi.css içinde «{$c}» yok.";
    }

    // Motor testi (Node varsa): Progmatic verisiyle tümü yerleşmeli, kurallar tutmalı
    $note = 'motor testi atlandı (node yok)';
    $node = trim((string) @shell_exec('command -v node 2>/dev/null'));
    if ($node !== '' && is_file(APP_ROOT . '/scripts/dp_otomat_test.js')) {
        $out = [];
        $code = 0;
        exec(escapeshellarg($node) . ' ' . escapeshellarg(APP_ROOT . '/scripts/dp_otomat_test.js') . ' 2>&1', $out, $code);
        if ($code !== 0) $errors[] = 'dp_otomat_test.js başarısız: ' . implode(' / ', array_slice($out, -5));
        else $note = 'motor testi geçti';
    }
    return ['errors' => $errors, 'note' => 'otomat ayarları, sunucu denetimi (çift kayıt, kapalı saat, kilit, blok, günlük sınır), uçlar, 3 pencere; ' . $note];
});

$runSection(40, 'Öğrenci Düzenle Penceresi & İki Sütun (v51)', function (): array {
    $errors = [];
    $form = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/form.php');
    $show = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/show.php');
    $ctrl = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/StudentController.php');
    $css  = (string) file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');

    // Pencere kabı: statik arka plan (kaydedilmemiş veri Esc/arka tıkla kaybolmasın), gövde + alt çubuk
    foreach (['id="studentEditModal" class="modal-backdrop sf-window-backdrop" data-static-backdrop="1"', 'class="modal sf-window"',
              'modal-body sf-window-body', 'modal-footer sf-window-foot', 'name="_pencere"', 'data-modal-close="studentEditModal">İptal</button>'] as $n) {
        if (strpos($form, $n) === false) $errors[] = "form.php içinde «{$n}» yok.";
    }
    // Satır içi onclick işlevleri betik kapsamına alınınca window'a verilmeli
    foreach (['addGuardianCard', 'removeGuardianCard', 'setPrimary', 'lookupGuardian'] as $fn) {
        if (!preg_match('/window\.' . $fn . '\s*=\s*' . $fn . ';/', $form)) $errors[] = "form.php: window.{$fn} verilmiyor.";
    }
    if (strpos($form, "addEventListener('DOMContentLoaded', openWin)") === false) {
        $errors[] = 'form.php: hata dönüşünde pencere sayfa hazır olunca açılmalı (panel.js sonra yüklenir).';
    }
    // Masaüstü iki sütun: solda Kişisel + Okul, sağda Adres & Sağlık + Veli
    $order = ['ns-card-head blue', 'ns-card-head teal', 'ns-card-head orange', 'ns-card-head purple'];
    $pos = array_map(fn($n) => strpos($form, $n), $order);
    if (in_array(false, $pos, true) || $pos !== array_values(array_filter($pos)) || $pos[0] > $pos[1] || $pos[1] > $pos[2] || $pos[2] > $pos[3]) {
        $errors[] = 'form.php: kart sırası Kişisel → Okul → Adres & Sağlık → Veli olmalı.';
    }
    if (substr_count($form, '<div class="sf-col">') !== 2) $errors[] = 'form.php: tam iki .sf-col olmalı.';
    elseif (!preg_match('/<div class="sf-col">.*?ns-card-head blue.*?ns-card-head teal.*?<div class="sf-col">.*?ns-card-head orange.*?ns-card-head purple/s', $form)) {
        $errors[] = 'form.php: sol sütunda Kişisel + Okul, sağ sütunda Adres & Sağlık + Veli olmalı.';
    }
    if (strpos($css, 'grid-template-columns: 1.05fr 1fr .95fr') !== false) $errors[] = 'panel.css: eski üç sütun kuralı kalmış.';
    foreach (['.modal.sf-window', '.sf-in-window > form', '.sf-window-body', '.sf-window-foot'] as $c) {
        if (strpos($css, $c) === false) $errors[] = "panel.css içinde «{$c}» yok.";
    }
    // Öğrenci kartı: üç düğme pencereyi açar, bağlantı (/duzenle) yedek; form kendi kapsamında çizilir
    if (substr_count($show, '/duzenle"<?= $editOpenAttr ?>') !== 3) $errors[] = 'show.php: Düzenle / Veli Düzenle / + Veli Ekle pencereyi açmalı.';
    if (strpos($show, "require __DIR__ . '/form.php';") === false || strpos($show, '})($editForm, (string) $base);') === false) {
        $errors[] = 'show.php: form.php ayrı kapsamda $editForm ile çizilmeli.';
    }
    // Denetleyici: kart sayfaları pencere verisi alır; kayıt sonrası aynı sekmeye döner
    foreach (['function editFormData(', 'function editWindow(', 'EDIT_WINDOW_TABS', '$errorUrl', '$doneUrl'] as $n) {
        if (strpos($ctrl, $n) === false) $errors[] = "StudentController içinde «{$n}» yok.";
    }
    if (substr_count($ctrl, '$this->editWindow($db, $id, $student,') < 3) $errors[] = 'StudentController: show/finans/geçmiş pencere verisi almalı.';
    if (!class_exists('PanelController', false)) require_once APP_ROOT . '/core/PanelController.php';
    if (!class_exists('StudentController', false)) require_once APP_ROOT . '/app/panel/controllers/StudentController.php';
    $cases = [
        [12, 'genel', false, '/panel/ogrenci/12'], [12, 'genel', true, '/panel/ogrenci/12?duzenle=1'],
        [12, 'odevler', false, '/panel/ogrenci/12?sekme=odevler'], [12, 'odevler', true, '/panel/ogrenci/12?sekme=odevler&duzenle=1'],
        [12, 'finans', true, '/panel/ogrenci/12/finans?duzenle=1'], [12, 'gecmis', false, '/panel/ogrenci/12/gecmis'],
    ];
    foreach ($cases as [$id, $tab, $open, $want]) {
        $got = StudentController::cardTabPath($id, $tab, $open);
        if ($got !== $want) $errors[] = "cardTabPath({$id}, {$tab}): «{$got}» (beklenen «{$want}»).";
    }
    return ['errors' => $errors, 'note' => 'pencere kabı, window işlevleri, iki sütun sırası, kart düğmeleri, kayıt dönüş adresleri denetlendi'];
});

$runSection(41, 'Öğrenci Kartı Sekmeleri: Büyük Düğme, Kayan Hap & Hızlı Geçiş (v52)', function (): array {
    $errors = [];
    $show = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/show.php');
    $css  = (string) file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');
    $dark = (string) file_get_contents(APP_ROOT . '/assets/panel/css/theme.css');
    $js   = (string) file_get_contents(APP_ROOT . '/assets/panel/js/panel.js');
    $sw   = (string) file_get_contents(APP_ROOT . '/sw.js');
    $pin  = (string) file_get_contents(APP_ROOT . '/core/PinLock.php');
    $auth = (string) file_get_contents(APP_ROOT . '/middleware/AuthMiddleware.php');
    $ntf  = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/NotificationController.php');

    // Sekmeler: simge + ad, hap, içerik kabı; her sekme için simge tanımlı
    foreach (['class="sp-tabs-pill"', 'class="sp-tab-ico"', 'class="sp-tab-label"', 'data-sekme=', 'id="spBody"',
              "'bt_sp_tab'", 'prerenderingchange', "'speculationrules'", "prefers-reduced-motion: reduce", 'pageshow'] as $n) {
        if (strpos($show, $n) === false) $errors[] = "show.php içinde «{$n}» yok.";
    }
    foreach (['genel', 'devamsizlik', 'program', 'odevler', 'sinavlar', 'rehberlik', 'finans', 'sozlesme', 'gecmis'] as $k) {
        if (!preg_match("/'{$k}'\s*=>\s*'</", $show)) $errors[] = "show.php: «{$k}» sekmesinin simgesi yok.";
    }
    // İçerik kabı sekme içeriğinin tamamını sarmalı, Düzenle penceresi dışarıda kalmalı (kayan kap fixed pencereyi bozmasın)
    $b = strpos($show, 'id="spBody"'); $g = strpos($show, "<?php if (\$tab === 'genel'): ?>");
    $e = strpos($show, '</div><!-- /#spBody -->'); $f = strpos($show, "require __DIR__ . '/form.php';");
    if ($b === false || $g === false || $e === false || $f === false || !($b < $g && $g < $e && $e < $f)) {
        $errors[] = 'show.php: #spBody sekme içeriğini sarmalı, Düzenle penceresi kabın dışında olmalı.';
    }
    // Boyut: en az 60px yükseklik (eskisi ~32px), simge 20-22px; telefonda yatay kayma korunur
    if (!preg_match('/\.sp-tab \{[^}]*min-height:\s*64px/s', $css)) $errors[] = 'panel.css: .sp-tab min-height 64px olmalı.';
    if (!preg_match('/\.sp-tabs \{[^}]*overflow-x:\s*auto/s', $css)) $errors[] = 'panel.css: .sp-tabs yatay kaymalı.';
    foreach (['.sp-tabs-pill', '.sp-tabs.js-pill .sp-tab.is-on', 'html.sp-cikis', '@keyframes sp-in-ileri', '@keyframes sp-in-geri', 'html.sp-giris.sp-ileri .sp-body'] as $n) {
        if (strpos($css, $n) === false) $errors[] = "panel.css içinde «{$n}» yok.";
    }
    if (!preg_match('/@media \(prefers-reduced-motion: reduce\) \{[^@]*\.sp-tabs-pill/s', $css)) $errors[] = 'panel.css: hareket azaltma tercihinde hap/animasyon kapanmalı.';
    // Giriş animasyonu kalıcı transform bırakmamalı (fill: backwards; forwards/both yasak)
    if (preg_match('/animation:\s*sp-in-[a-z]+[^;]*(forwards|both)/', $css)) $errors[] = 'panel.css: sp-in animasyonu forwards/both kullanmamalı.';
    foreach (['--sp-pill-bg', '--sp-pill-ring', '--sp-pill-shadow'] as $t) {
        if (strpos($css, $t . ':') === false) $errors[] = "panel.css :root içinde {$t} yok.";
        if (strpos($dark, $t . ':') === false) $errors[] = "theme.css içinde {$t} (koyu) yok.";
    }
    // Hız: açılışta bildirim isteği yok, sayaç isteği oturum kilidini bırakır
    if (preg_match('/\n\s*fetch_notifs\(\);\s*\n\s*setInterval\(fetch_notifs/', $js)) $errors[] = 'panel.js: bildirim sayısı sayfa açılır açılmaz istenmemeli.';
    if (strpos($js, 'visibilitychange') === false) $errors[] = 'panel.js: bildirim yoklaması görünürlüğe bağlı olmalı.';
    if (!preg_match("/'count'\) \{\s*\/\/[^\n]*\n\s*if \(session_status\(\) === PHP_SESSION_ACTIVE\) \{\s*session_write_close\(\);/", $ntf)) {
        $errors[] = 'NotificationController: ?ajax=count sorgudan önce session_write_close() çağırmalı.';
    }
    // Service worker: navigation preload + sürümlü dosyalar ağa gitmeden önbellekten
    foreach (['navigationPreload', 'event.preloadResponse', "url.searchParams.has('v')", 'if (cached && versioned) return cached;'] as $n) {
        if (strpos($sw, $n) === false) $errors[] = "sw.js içinde «{$n}» yok.";
    }
    // Önceden yükleme istekleri PIN/kilit/giriş durumunu değiştirmemeli
    if (strpos($pin, 'function isSpeculative()') === false || substr_count($pin, 'self::refuseSpeculative();') < 3) {
        $errors[] = 'PinLock: önceden yükleme isteği PIN/kilit yönlendirmesinde 503 ile reddedilmeli (3 yer).';
    }
    if (strpos($pin, '!$isAjax && !self::isSpeculative()') === false) $errors[] = 'PinLock: önceden yükleme etkinlik zamanını uzatmamalı.';
    $ip = strpos($auth, 'HTTP_SEC_PURPOSE'); $iu = strpos($auth, "\$_SESSION['intended_url']");
    if ($ip === false || $iu === false || $ip > $iu) $errors[] = 'AuthMiddleware: önceden yükleme isteği intended_url yazmadan reddedilmeli.';

    if (!class_exists('PinLock', false)) require_once APP_ROOT . '/core/PinLock.php';
    $keep = $_SERVER['HTTP_SEC_PURPOSE'] ?? null;
    $_SERVER['HTTP_SEC_PURPOSE'] = 'prefetch;prerender';
    if (!PinLock::isSpeculative()) $errors[] = 'PinLock::isSpeculative: «prefetch;prerender» tanınmadı.';
    unset($_SERVER['HTTP_SEC_PURPOSE']);
    if (PinLock::isSpeculative()) $errors[] = 'PinLock::isSpeculative: başlık yokken true döndü.';
    if ($keep !== null) $_SERVER['HTTP_SEC_PURPOSE'] = $keep;

    return ['errors' => $errors, 'note' => 'büyük sekme + simge, kayan hap, yönlü geçiş, koyu tema token, hareket azaltma, bildirim yoklaması, SW önbellek, önceden yükleme koruması'];
});

$runSection(42, 'Ders Programı — 5. Aşama: Yayınlama, Yedekleme & Ders Öncesi Bildirim (v53)', function (): array {
    $errors = [];
    if (!class_exists('DersProgrami', false)) require_once APP_ROOT . '/core/DersProgrami.php';
    if (!class_exists('DersProgramiYayin', false)) require_once APP_ROOT . '/core/DersProgramiYayin.php';
    $Y = 'DersProgramiYayin';

    // Hatırlatma ayarı: varsayılan açık 5 dk, sınır 1–60, varsayılansa kolon boş (null)
    if ($Y::normRemind([]) !== ['on' => true, 'minutes' => 5]) $errors[] = 'normRemind varsayılanı açık / 5 dk olmalı.';
    if ($Y::normRemind(['on' => '0', 'minutes' => 999]) !== ['on' => false, 'minutes' => 60]) $errors[] = 'normRemind: kapalı + üst sınır 60.';
    if ($Y::normRemind(['minutes' => 0])['minutes'] !== 1) $errors[] = 'normRemind: alt sınır 1.';
    if ($Y::encodeRemind(['on' => true, 'minutes' => 5]) !== null) $errors[] = 'encodeRemind: varsayılan null yazılmalı.';
    if ($Y::decodeRemind((string) $Y::encodeRemind(['on' => false, 'minutes' => 10])) !== ['on' => false, 'minutes' => 10]) $errors[] = 'encode/decodeRemind gidiş-dönüş tutmuyor.';

    // Türkçe saat eki ve bildirim metni
    $suffix = ['09:00' => "'da", '13:40' => "'ta", '10:00' => "'da", '12:00' => "'de", '14:00' => "'te", '16:00' => "'da",
               '11:15' => "'te", '08:20' => "'de", '10:30' => "'da", '13:50' => "'de", '13:00' => "'te", '00:00' => "'da"];
    foreach ($suffix as $t => $want) {
        if ($Y::timeSuffix($t) !== $want) $errors[] = "timeSuffix({$t}) = " . $Y::timeSuffix($t) . " (beklenen {$want}).";
    }
    if ($Y::reminderText('09:00', ['12-A'], 'MATEMATİK') !== "09:00'da 12-A sınıfıyla MATEMATİK dersiniz var") $errors[] = 'reminderText tek sınıf metni yanlış.';
    if ($Y::reminderText('13:40', ['11-A', '11-B', '11-A'], 'FİZİK') !== "13:40'ta 11-A, 11-B sınıflarıyla FİZİK dersiniz var") $errors[] = 'reminderText ortak ders metni yanlış.';

    // Yaklaşan dersler: (şimdi, şimdi+N] aralığı; aynı öğretmen+sınıf+dersin ardışık saati atlanır
    $rows = [
        ['id' => 1, 'class' => 1, 'course' => 5, 'teacher' => 9, 'start' => '09:00', 'end' => '09:40'],
        ['id' => 2, 'class' => 1, 'course' => 5, 'teacher' => 9, 'start' => '09:50', 'end' => '10:30'],
        ['id' => 3, 'class' => 2, 'course' => 6, 'teacher' => 9, 'start' => '10:40', 'end' => '11:20'],
        ['id' => 4, 'class' => 3, 'course' => 7, 'teacher' => 8, 'start' => '09:50', 'end' => '10:30'],
    ];
    $ids = static fn (array $r) => array_map(static fn ($x) => $x['id'], $r);
    if ($ids($Y::dueReminders($rows, '08:55', 5)) !== [1]) $errors[] = 'dueReminders: 08:55 + 5 dk → yalnız 09:00 dersi.';
    if ($ids($Y::dueReminders($rows, '08:54', 5)) !== []) $errors[] = 'dueReminders: 6 dk kala bildirim gitmemeli.';
    if ($ids($Y::dueReminders($rows, '09:00', 5)) !== []) $errors[] = 'dueReminders: başlamış derse bildirim gitmemeli.';
    if ($ids($Y::dueReminders($rows, '09:45', 5)) !== [4]) $errors[] = 'dueReminders: blok devamı (2. saat) atlanmalı, başka öğretmenin dersi gitmeli.';
    if ($ids($Y::dueReminders($rows, '10:35', 5)) !== [3]) $errors[] = 'dueReminders: aynı öğretmenin başka sınıf dersi ayrı bildirim almalı.';

    // Satır farkı (yalnız değişen kişilere bildirim)
    $a = ['class' => 1, 'course' => 5, 'teacher' => 9, 'day' => 1, 'start' => '09:00', 'end' => '09:40'];
    $b = ['class' => 1, 'course' => 5, 'teacher' => 9, 'day' => 2, 'start' => '09:00', 'end' => '09:40'];
    $d = $Y::diffRows([$a, $a], [$a, $b]);
    if (count($d['added']) !== 1 || count($d['removed']) !== 1 || $d['added'][0]['day'] !== 2) $errors[] = 'diffRows tekrarlı satırları saymıyor.';

    // Kopya: biçim denetimi, satır üretimi, yayın denetimi
    try { $Y::normalizeSnapshot(['format' => 'baska']); $errors[] = 'normalizeSnapshot yabancı dosyayı kabul etti.'; } catch (\InvalidArgumentException $e) { /* beklenen */ }
    $snap = $Y::normalizeSnapshot([
        'format' => $Y::FORMAT, 'v' => $Y::FORMAT_V,
        'settings' => ['day_count' => 5, 'period_count' => 3, 'lesson_minutes' => 40],
        'periods' => [['no' => 1, 'start' => '09:00', 'end' => '09:40'], ['no' => 2, 'start' => '09:50', 'end' => '10:30'], ['no' => 3, 'start' => '', 'end' => '']],
        'classes' => [['id' => 1, 'name' => '12-A'], ['id' => 2, 'name' => '12-B', 'removed' => true]],
        'courses' => [['id' => 5, 'name' => 'MATEMATİK']],
        'teachers' => [['id' => 9, 'name' => 'AYŞE YILMAZ', 'short' => 'YILMAZ']],
        'lessons' => [['id' => 100, 'class' => 1, 'course' => 5, 'hours' => 3, 'teacher' => 9], ['id' => 101, 'class' => 2, 'course' => 5, 'hours' => 1, 'teacher' => 9],
                      ['id' => 102, 'class' => 1, 'course' => 5, 'hours' => 1, 'teacher' => 0]],
        'placements' => [[100, 1, 1, 1, 0], [100, 1, 2, 1, 0], [101, 2, 1, 1, 0], [102, 3, 1, 1, 0], [999, 1, 1, 1, 0], [100, 9, 1, 1, 0]],
    ]);
    if (count($snap['placements']) !== 4) $errors[] = 'normalizeSnapshot: bilinmeyen ders / tablo dışı gün ayıklanmalı (' . count($snap['placements']) . ').';
    $sr = $Y::scheduleRows($snap);
    if (count($sr) !== 2 || $sr[0]['start'] !== '09:00' || $sr[1]['end'] !== '10:30') $errors[] = 'scheduleRows: çıkarılmış sınıf ve öğretmensiz ders atlanmalı (' . count($sr) . ').';
    $chk = $Y::checkSnapshot($snap);
    if ($chk['errors'] !== []) $errors[] = 'checkSnapshot: bu kopya yayınlanabilir olmalı: ' . implode(' / ', $chk['errors']);
    if ($chk['warnings'] === []) $errors[] = 'checkSnapshot: yerleşmeyen saat / öğretmensiz ders uyarısı vermeli.';
    $empty = $Y::normalizeSnapshot(['format' => $Y::FORMAT, 'v' => $Y::FORMAT_V]);
    if ($Y::checkSnapshot($empty)['errors'] === []) $errors[] = 'checkSnapshot: yerleşimsiz program yayınlanamamalı.';

    // Kod bağlantıları
    $files = [
        'ctrl'  => '/app/panel/controllers/DersProgramiController.php', 'js' => '/assets/panel/js/ders-programi.js',
        'menu'  => '/app/panel/views/ders_programi/menu.php', 'routes' => '/config/routes.php', 'idx' => '/panel/index.php',
        'cron'  => '/scripts/dp_reminders_cron.php', 'sched' => '/app/panel/controllers/ScheduleController.php',
        'cls'   => '/app/panel/controllers/ClassController.php', 'core' => '/core/DersProgrami.php', 'clsv' => '/app/panel/views/classes/show.php',
    ];
    $f = [];
    foreach ($files as $k => $path) {
        $f[$k] = (string) @file_get_contents(APP_ROOT . $path);
        if ($f[$k] === '') $errors[] = "{$path} okunamadı.";
    }
    if (!preg_match('/public const STAGE = (\d+);/', $f['ctrl'], $m) || (int) $m[1] < 5) $errors[] = 'DersProgramiController::STAGE en az 5 olmalı.';
    if (!preg_match("/'surum_geri_yukle'\\s*=>\\s*'opRestoreVersion'/", $f['ctrl'])) $errors[] = 'DersProgramiController: surum_geri_yukle op\'u yok.';
    foreach (['function surumler(', 'function surum(', 'function surumIndir(', 'WebPush::flush()', "'dp_publish'"] as $n) {
        if (strpos($f['ctrl'], $n) === false) $errors[] = "DersProgramiController içinde «{$n}» yok.";
    }
    foreach (["'/panel/ders-programi/surumler'", "'/panel/ders-programi/surum'", "'/panel/ders-programi/surum/{id}/indir'"] as $n) {
        if (strpos($f['routes'], $n) === false) $errors[] = "routes.php içinde {$n} yok.";
    }
    if (strpos($f['idx'], "require_once APP_ROOT . '/core/DersProgramiYayin.php';") === false) $errors[] = 'panel/index.php DersProgramiYayin.php yüklemeli.';
    if (strpos($f['core'], 'DersProgramiYayin::applySchema($db)') === false) $errors[] = 'DersProgrami::apply yayın şemasını kurmalı (aynı kart).';
    foreach (["yayinla: 'dpWinYayinla'", "yedekleme: 'dpWinYedekleme'", 'function renderYayinla(', 'function renderYedekleme(', 'function fillRemind(', "'/panel/ders-programi/surum'"] as $n) {
        if (strpos($f['js'], $n) === false) $errors[] = "ders-programi.js içinde «{$n}» yok.";
    }
    foreach (["\$window('dpWinYayinla'", "\$window('dpWinYedekleme'", 'data-dp-open="yayinla"'] as $n) {
        if (strpos($f['menu'], $n) === false) $errors[] = "menu.php içinde «{$n}» yok.";
    }
    foreach (["PHP_SAPI !== 'cli'", 'DersProgramiYayin::runReminders($db)', 'WebPush::flush()', "require_once APP_ROOT . '/core/WebPush.php';"] as $n) {
        if (strpos($f['cron'], $n) === false) $errors[] = "dp_reminders_cron.php içinde «{$n}» yok.";
    }
    if (substr_count($f['sched'], 'DersProgramiYayin::legacyLocked(') < 3) $errors[] = 'ScheduleController: liste + ekle + sil yayından sonra kapanmalı.';
    if (substr_count($f['cls'], 'DersProgramiYayin::legacyLocked(') < 3) $errors[] = 'ClassController: şube kartı ekle/sil yayından sonra kapanmalı.';
    if (substr_count($f['clsv'], 'empty($dpLocked)') < 2) $errors[] = 'classes/show.php: Ders Ekle ve sil düğmesi yayından sonra gizlenmeli.';
    if (strpos($Y::cronCommand(), 'scripts/dp_reminders_cron.php') === false || !str_starts_with($Y::cronCommand(), '* * * * * ')) $errors[] = 'cronCommand her dakika dp_reminders_cron.php çalıştırmalı.';

    return ['errors' => $errors, 'note' => 'hatırlatma ayarı, Türkçe saat eki, yaklaşan ders + blok devamı, satır farkı, kopya denetimi, uçlar, pencereler, cron, eski giriş kapanışı denetlendi'];
});

$runSection(43, 'Ders Programı — 6. Aşama: Baskı Önizleme, Excel & Bilgi Panosu (v54)', function (): array {
    $errors = [];
    if (!class_exists('DersProgrami', false)) require_once APP_ROOT . '/core/DersProgrami.php';
    if (!class_exists('DersProgramiYayin', false)) require_once APP_ROOT . '/core/DersProgramiYayin.php';
    if (!class_exists('DpExcel', false)) require_once APP_ROOT . '/core/DpExcel.php';
    $fx = APP_ROOT . '/scripts/fixtures/dp_cikti_ornek.json';
    $data = json_decode((string) @file_get_contents($fx), true);
    if (!is_array($data)) return ['errors' => ['scripts/fixtures/dp_cikti_ornek.json okunamadı.']];

    // Seçenekler: sınırlar ve varsayılanlar
    $o = DpExcel::options([]);
    if ($o['satir'] !== DpExcel::ROW_DEFAULT || $o['sutun'] !== DpExcel::COL_DEFAULT || $o['font'] !== DpExcel::FONT_DEFAULT || $o['yon'] !== 'yatay') $errors[] = 'DpExcel::options varsayılanları yanlış.';
    $o = DpExcel::options(['satir' => '999', 'sutun' => '0', 'font' => 'x', 'yon' => 'dikey', 'carsaf' => '0', 'ogretmen' => '1', 'sinif' => '0']);
    if ($o['satir'] !== DpExcel::ROW_MAX || $o['sutun'] !== DpExcel::COL_MIN || $o['font'] !== DpExcel::FONT_DEFAULT || $o['yon'] !== 'dikey' || $o['carsaf'] || !$o['ogretmen'] || $o['sinif']) $errors[] = 'DpExcel::options sınırlamayı yapmalı.';

    // Model: yerleşen saat ≤ toplam, hücre metni ders kısa adı / sınıf
    $m = DpExcel::model($data);
    if ($m['D'] !== 6 || $m['P'] !== 11 || count($m['teachers']) === 0 || count($m['classes']) === 0) $errors[] = 'DpExcel::model örnek veriyi okumalı.';
    foreach ($m['teachers'] as $t) {
        if ($t['placed'] > $t['total']) { $errors[] = "model: {$t['name']} yerleşen saat toplamı aşıyor."; break; }
    }

    // Excel dosyası: 4 sayfa, geçerli zip, öğretmen adı ve sayfa başlıkları içeride
    $note = '';
    if (class_exists('ZipArchive')) {
        $out = DpExcel::build($data, DpExcel::options(['carsaf' => '1', 'ogretmen' => '1', 'sinif' => '1']), '15.12.2026');
        if (count($out['sheets']) !== 4) $errors[] = 'DpExcel::build tüm seçimle 4 sayfa üretmeli (' . count($out['sheets']) . ').';
        $tmp = tempnam(sys_get_temp_dir(), 'dpx');
        file_put_contents($tmp, $out['bytes']);
        $z = new ZipArchive();
        if ($z->open($tmp) !== true) {
            $errors[] = 'DpExcel::build geçerli .xlsx (zip) üretmeli.';
        } else {
            $wb = (string) $z->getFromName('xl/workbook.xml');
            foreach (DpExcel::SHEETS as $name) {
                if (strpos($wb, htmlspecialchars($name, ENT_XML1)) === false) { $errors[] = "Excel: «{$name}» sayfası yok."; }
            }
            $all = '';
            for ($i = 1; $i <= 4; $i++) $all .= (string) $z->getFromName("xl/worksheets/sheet{$i}.xml");
            $first = $m['teachers'][0]['name'] ?? '';
            if ($first !== '' && strpos($all, htmlspecialchars($first, ENT_XML1)) === false) $errors[] = 'Excel: öğretmen adı sayfada yok.';
            if (strpos($all, '<mergeCell ') === false) $errors[] = 'Excel: başlıklar birleştirilmiş olmalı.';
            $z->close();
        }
        @unlink($tmp);
        $one = DpExcel::build($data, DpExcel::options(['carsaf' => '0', 'ogretmen' => '1', 'sinif' => '0']));
        if (count($one['sheets']) !== 1) $errors[] = 'DpExcel::build yalnız seçilen sayfayı üretmeli.';
        try {
            DpExcel::build($data, DpExcel::options(['carsaf' => '0', 'ogretmen' => '0', 'sinif' => '0']));
            $errors[] = 'DpExcel::build hiçbir liste seçilmeden hata vermeli.';
        } catch (\InvalidArgumentException $e) { /* beklenen */ }
    } else {
        $note = '; ZipArchive yok, dosya testi atlandı';
    }

    // Yayındaki kopyadan pano verisi: aynı program aynı modeli vermeli
    $codes = [];
    foreach ($data['courses'] as $c) $codes[(int) $c['id']] = (string) $c['code'];
    $snap = DersProgramiYayin::normalizeSnapshot([
        'format' => DersProgramiYayin::FORMAT, 'v' => DersProgramiYayin::FORMAT_V, 'settings' => $data['settings'],
        'days' => $data['days'], 'periods' => $data['periods'],
        'courses' => array_map(static fn ($c) => ['id' => $c['id'], 'name' => $c['name'], 'removed' => !empty($c['removed'])], $data['courses']),
        'classes' => array_map(static fn ($c) => ['id' => $c['id'], 'name' => $c['name'], 'removed' => !empty($c['removed'])], $data['classes']),
        'teachers' => array_map(static fn ($t) => ['id' => $t['id'], 'name' => trim($t['first'] . ' ' . $t['last']), 'short' => $t['short'], 'removed' => !empty($t['removed'])], $data['teachers']),
        'lessons' => $data['lessons'],
        'placements' => array_map(static fn ($p) => [$p['lesson'], $p['day'], $p['period'], $p['block'] ?? 1, !empty($p['locked']) ? 1 : 0], $data['placements']),
    ]);
    $ms = DpExcel::model(DpExcel::fromSnapshot($snap, $codes));
    $sum = static fn (array $x) => array_map(static fn ($o) => [$o['id'], $o['name'], $o['total'], $o['placed']], $x);
    if ($sum($ms['teachers']) !== $sum($m['teachers']) || $sum($ms['classes']) !== $sum($m['classes'])) $errors[] = 'DpExcel::fromSnapshot yayın kopyasından aynı öğretmen/sınıf özetini üretmeli.';
    if (json_encode($ms['teachers'][0]['cells'] ?? null) !== json_encode($m['teachers'][0]['cells'] ?? null)) $errors[] = 'DpExcel::fromSnapshot hücreleri (ders kısa adı) korumalı.';

    // Tarayıcı modeli (dp-cikti.js) ile sunucu modeli birebir aynı; pano/konum testleri
    $node = trim((string) @shell_exec('command -v node 2>/dev/null'));
    if ($node !== '') {
        $js = (string) @shell_exec(escapeshellarg($node) . ' ' . escapeshellarg(APP_ROOT . '/scripts/dp_cikti_test.js') . ' --model ' . escapeshellarg($fx) . ' 2>&1');
        if ($js !== json_encode($m, JSON_UNESCAPED_UNICODE)) $errors[] = 'dp-cikti.js model() DpExcel::model ile aynı çıktıyı vermeli.';
        $out = [];
        $code = 0;
        exec(escapeshellarg($node) . ' ' . escapeshellarg(APP_ROOT . '/scripts/dp_cikti_test.js') . ' 2>&1', $out, $code);
        if ($code !== 0) $errors[] = 'dp_cikti_test.js başarısız: ' . implode(' / ', array_slice($out, -5));
        $note .= '; tarayıcı modeli ve pano testi geçti';
    } else {
        $note .= '; node yok, tarayıcı testleri atlandı';
    }

    // Kod bağlantıları
    $ctrl = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/DersProgramiController.php');
    $routes = (string) file_get_contents(APP_ROOT . '/config/routes.php');
    $menu = (string) file_get_contents(APP_ROOT . '/app/panel/views/ders_programi/menu.php');
    $js = (string) file_get_contents(APP_ROOT . '/assets/panel/js/ders-programi.js');
    $ck = (string) file_get_contents(APP_ROOT . '/assets/panel/js/dp-cikti.js');
    if (!preg_match('/public const STAGE = (\d+);/', $ctrl, $mm) || (int) $mm[1] < 6) $errors[] = 'DersProgramiController::STAGE en az 6 olmalı.';
    foreach (["require_once APP_ROOT . '/core/DpExcel.php';", 'function excel(', 'function pano(', "'DP_EXCEL'", 'dp-cikti.js', 'dp-cikti.css'] as $n) {
        if (strpos($ctrl, $n) === false) $errors[] = "DersProgramiController içinde «{$n}» yok.";
    }
    foreach (["'/panel/ders-programi/excel'", "'/panel/ders-programi/pano'"] as $n) {
        if (strpos($routes, $n) === false) $errors[] = "routes.php içinde {$n} yok.";
    }
    foreach (["\$window('dpWinBaski'", "\$window('dpWinExcel'", "\$window('dpWinPano'"] as $n) {
        if (strpos($menu, $n) === false) $errors[] = "menu.php içinde «{$n}» yok.";
    }
    foreach (["baski: 'dpWinBaski'", "excel: 'dpWinExcel'", "'bilgi-panosu': 'dpWinPano'", 'window.dpCikti(', 'CK.openBaski(', 'CK.keys(name, e)', "'bilgi-panosu']"] as $n) {
        if (strpos($js, $n) === false) $errors[] = "ders-programi.js içinde «{$n}» yok.";
    }
    if (strpos($js, 'data-dp-later="6"') !== false || strpos($js, '6. aşamada gelecek') !== false) $errors[] = 'Yazdır / F2 artık «6. aşamada» uyarısı vermemeli.';
    if (strpos($ck, 'tema-sabit-basla') === false || strpos($ck, 'tema-sabit-bitir') === false) $errors[] = 'dp-cikti.js kâğıt renkleri tema-sabit işaretli olmalı.';
    if (!is_file(APP_ROOT . '/assets/panel/css/dp-cikti.css')) $errors[] = 'assets/panel/css/dp-cikti.css yok.';

    return ['errors' => $errors, 'note' => 'Excel seçenekleri, 4 sayfalık .xlsx, yayın kopyasından pano verisi, uçlar ve pencereler denetlendi' . $note];
});

$runSection(44, 'Ders Programı — Tek Pencere, Üst Düğmeler & Tümünü Temizle (v55)', function (): array {
    $errors = [];
    $menu = (string) file_get_contents(APP_ROOT . '/app/panel/views/ders_programi/menu.php');
    $js   = (string) file_get_contents(APP_ROOT . '/assets/panel/js/ders-programi.js');
    $css  = (string) file_get_contents(APP_ROOT . '/assets/panel/css/ders-programi.css');
    $ctrl = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/DersProgramiController.php');

    // 1) Ana ekranda tek «Ders Programı» düğmesi; eski iki düğme yok
    $slugs = [];
    foreach (DersProgramiController::SECTIONS as $g) foreach ($g['items'] as $sl => $it) $slugs[$sl] = $it;
    if (!isset($slugs['ders-programi']) || $slugs['ders-programi']['title'] !== 'Ders Programı') $errors[] = 'Ana ekranda tek «Ders Programı» düğmesi olmalı.';
    if (isset($slugs['ogretmen-programlari']) || isset($slugs['sinif-programlari'])) $errors[] = 'Öğretmenlerin / Sınıfların Ders Programı ayrı düğmeleri kalkmalı.';
    if (strpos($js, "'ders-programi': ''") === false) $errors[] = 'ders-programi düğmesi program penceresini açmalı (PROG_OPEN).';

    // 2) Menüde başlık yazısı ve Geri al / Yinele / İşlem geçmişi yok; bunlar program penceresinin başlığında
    if (strpos($menu, 'HAFTALIK DERS PROGRAMI') !== false || strpos($menu, 'class="dp-heading"') !== false) $errors[] = 'Ana menüde «HAFTALIK DERS PROGRAMI» başlığı kaldırılmalı.';
    $top = substr($menu, (int) strpos($menu, 'class="dp-topbar"'), 2000);
    $top = substr($top, 0, (int) strpos($top, 'dp-presence'));
    if (strpos($top, 'data-dp-action="geri_al"') !== false || strpos($top, 'data-dp-open="gecmis"') !== false) $errors[] = 'Geri al / İşlem geçmişi ana ekrandan kaldırılmalı.';
    $pw = (int) strpos($menu, "\$window('dpWinProgram'");
    $tools = substr($menu, (int) strpos($menu, '$progTools'), max(0, $pw - (int) strpos($menu, '$progTools')));
    foreach (['data-dp-action="geri_al"', 'data-dp-action="yinele"', 'data-dp-open="gecmis"'] as $n) {
        if (strpos($tools, $n) === false) $errors[] = "Ders Programı penceresi başlığında «{$n}» olmalı.";
    }
    if (strpos($menu, 'dp-win-head-tools') === false || strpos($menu, '$headTools') === false) $errors[] = 'Pencere kabuğu başlık araçlarını × yanında çizmeli.';
    if (strpos($js, ".dp-win-head-tools [data-dp-action]") === false) $errors[] = 'Başlıktaki Geri al / Yinele düğmeleri pencere dışında da tıklanmalı.';
    if (strpos($js, "document.querySelectorAll('[data-dp-action=\"geri_al\"]')") === false) $errors[] = 'refreshTools başlıktaki düğmeleri de güncellemeli.';

    // 3) Düğmeler üst satırda; alt çubukta Tümünü temizle
    $rp = substr($js, (int) strpos($js, 'function renderProgram('), 20000);
    $rp = substr($rp, 0, (int) strpos($rp, 'function focusGrid('));
    $barAt  = (int) strpos($rp, 'const acts = [];');
    $footAt = (int) strpos($rp, '${footer(');
    if (!$barAt || !$footAt) $errors[] = 'renderProgram üst düğme satırı ve alt çubuk bulunamadı.';
    $barPart = substr($rp, $barAt, max(0, (int) strpos($rp, 'const bar = ') - $barAt));
    foreach (['data-a="lock"', 'data-a="unplace"', 'data-a="f8"', 'data-a="auto-t"', 'data-a="auto"', 'data-a="rapor"', 'data-a="auto-set"', 'data-a="ozel"'] as $n) {
        if (strpos($barPart, $n) === false) $errors[] = "Üst düğme satırında «{$n}» olmalı.";
    }
    $foot = substr($rp, $footAt);
    $foot = substr($foot, 0, (int) (strpos($foot, '`;') ?: strlen($foot)));
    foreach (['data-a="auto"', 'data-a="rapor"', 'data-a="f8"', 'data-a="ozel"'] as $n) {
        if (strpos($foot, $n) !== false) $errors[] = "Alt çubukta «{$n}» kalmamalı.";
    }
    if (strpos($foot, 'Tümünü temizle') === false || preg_match('/data-a="sil"[^`]*>\$\{icon\(I\.out\)\} Sil</', $foot)) $errors[] = 'Alt çubuktaki Sil düğmesinin adı «Tümünü temizle» olmalı.';
    if (strpos($css, '.dp-pg-mode') === false || strpos($css, 'var(--sp-pill-bg)') === false) $errors[] = 'Öğretmen / Sınıf geçiş sekmesi belirgin ve geniş olmalı (.dp-pg-mode).';

    // 4) Tümünü temizle: uyarı + tüm program
    $sil = substr($js, (int) strpos($js, 'function renderSil('), 4000);
    if (strpos($sil, 'Tüm program temizlenecek') === false) $errors[] = 'Tümünü temizle penceresi «Tüm program temizlenecek» uyarısı göstermeli.';
    if (strpos($sil, "post('toplu_sil', { with_locked: wl })") === false) $errors[] = 'Tümünü temizle sahip göndermeden tüm programı temizlemeli.';
    $op = substr($ctrl, (int) strpos($ctrl, 'private function opClearProgram('), 3000);
    if (strpos($op, '$this->owner(') !== false) $errors[] = 'opClearProgram öğretmen/şube seçimine bağlı olmamalı (tüm program).';
    if (strpos($op, "WHERE l.table_id = ?") === false || strpos($op, 'with_locked') === false) $errors[] = 'opClearProgram tablonun tüm yerleşimlerini kilit seçeneğiyle temizlemeli.';
    if (strpos($menu, "\$window('dpWinSil', 'Tümünü Temizle'") === false) $errors[] = 'Sil penceresinin adı «Tümünü Temizle» olmalı.';

    // 5) Sınıf programında öğretmeni atanmamış dersler gösterilmez
    if (strpos($rp, 'l.class === u.cls && l.teacher') === false) $errors[] = 'Sınıfın dersleri listesi öğretmeni atanmamış dersleri göstermemeli.';
    if (strpos($rp, 'classTopAssigned(') === false) $errors[] = 'Sınıf toplamları program penceresinde yalnız atanmış dersleri saymalı.';
    if (strpos($js, "if (!l.teacher) return; // öğretmeni atanmamış") === false) $errors[] = 'Tüm program toplamı atanmamış dersleri saymamalı.';

    return ['errors' => $errors, 'note' => 'Tek Ders Programı düğmesi, başlıkta Geri al/Yinele/İşlem geçmişi, üst düğme satırı, Tümünü temizle uyarısı ve atanmamış derslerin gizlenmesi denetlendi'];
});

// =========================================================================
// 45. ÖĞRENCİ TANIMLARI, PROFİL EK ALANLARI, VELİ ÖDEME İKAZI & DP DÜĞMELERİ (v56)
// =========================================================================
$runSection(45, 'Öğrenci Tanımları, Profil Ek Alanları & DP Düğmeleri (v56)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/TrUpper.php';
    require_once APP_ROOT . '/core/StudentDefinitions.php';

    // 1) Kategoriler & Türkçe büyük harf normalizasyonu
    foreach (['referans', 'kurs_tipi', 'alan_bolum_dal'] as $cat) {
        if (!StudentDefinitions::isValidCategory($cat)) {
            $errors[] = "StudentDefinitions kategorisi eksik: {$cat}";
        }
    }
    if (StudentDefinitions::normalizeName('  veli tavsiyesi  ') !== 'VELİ TAVSİYESİ') {
        $errors[] = 'StudentDefinitions::normalizeName Türkçe büyük harf dönüşümü hatalı.';
    }
    if (StudentDefinitions::normalizeName('   ') !== null) {
        $errors[] = 'Boş tanım adı reddedilmeli.';
    }

    // 2) Rotalar, sidebar, RoleMiddleware, panel/index.php, migrasyon kartı
    $routes = (string) file_get_contents(APP_ROOT . '/config/routes.php');
    foreach (['/panel/admin/ogrenci-tanimlari', 'StudentDefinitionController@index', 'StudentDefinitionController@store'] as $n) {
        if (!str_contains($routes, $n)) $errors[] = "routes.php «{$n}» içermeli.";
    }
    $nav = (string) file_get_contents(APP_ROOT . '/config/navigation.php');
    if (!str_contains($nav, '/panel/admin/ogrenci-tanimlari')) $errors[] = 'navigation.php Öğrenci Tanımları bağlantısı içermeli.';
    $idx = (string) file_get_contents(APP_ROOT . '/panel/index.php');
    if (!str_contains($idx, "require_once APP_ROOT . '/core/StudentDefinitions.php';")) $errors[] = 'panel/index.php StudentDefinitions.php yüklemeli.';
    $sa = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'student_definitions'    => StudentDefinitions::apply(\$db)") || !str_contains($sa, 'studentDefinitionsCard($db)')) {
        $errors[] = 'SuperAdminController student_definitions migrasyon kartını içermeli.';
    }

    // 3) Öğrenci formları: yeni alanlar var, Okul Şubesi kaldırıldı
    foreach (['app/panel/views/students/form.php', 'app/panel/views/students/_new_student_window.php'] as $rel) {
        $src = (string) file_get_contents(APP_ROOT . '/' . $rel);
        foreach (['name="reference_source"', 'name="course_type"', 'name="advisor_teacher_id"', 'name="department_field"', 'veli_no_payment_reminder[]', 'Veli Ödeme ikazı gönderilmesin'] as $n) {
            if (!str_contains($src, $n)) $errors[] = "{$rel} «{$n}» içermeli.";
        }
        if (str_contains($src, 'Okul Şubesi')) $errors[] = "{$rel} içinde Okul Şubesi kaldırılmış olmalı.";
    }

    // 4) Öğrenci kartı (show.php) & FinanceReminders
    $show = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/show.php');
    foreach (['reference_source', 'course_type', 'advisor_teacher_name', 'department_field', 'no_payment_reminder', 'Ödeme ikazı gönderilmesin'] as $n) {
        if (!str_contains($show, $n)) $errors[] = "students/show.php «{$n}» içermeli.";
    }
    $rem = (string) file_get_contents(APP_ROOT . '/core/FinanceReminders.php');
    if (!str_contains($rem, 'no_payment_reminder')) {
        $errors[] = 'FinanceReminders::guardians() no_payment_reminder alanını kontrol etmeli.';
    }

    // 5) Ders Programı büyütülmüş düğmeler
    $dpCss = (string) file_get_contents(APP_ROOT . '/assets/panel/css/ders-programi.css');
    if (!str_contains($dpCss, 'min-height: 216px') || !str_contains($dpCss, 'min-width: 112px')) {
        $errors[] = 'ders-programi.css büyütülmüş düğme ölçülerini içermeli.';
    }

    return ['errors' => $errors, 'note' => 'Öğrenci Tanımları, Referans/Kurs Tipi/Danışman/Alan Bölüm Dal, Veli ödeme ikazı tiki, Okul Şubesi kaldırılması ve DP düğmeleri denetlendi'];
});

// =========================================================================
// 46. DERS PROGRAMI STRES TESTİ DÜZELTMELERİ (v57)
// =========================================================================
$runSection(46, 'Ders Programı — Otomat, Parity, Kapasite, Yayın & Excel Düzeltmeleri (v57)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/DersProgrami.php';
    require_once APP_ROOT . '/core/DersProgramiYayin.php';
    require_once APP_ROOT . '/core/DpExcel.php';

    // 1) parsePattern gün sayısı sınırı
    $p5 = DersProgrami::parsePattern('1+1+1+1+1+1', 6, 8, 5);
    if ($p5['ok']) $errors[] = 'parsePattern 5 günlük tabloda 6 parçayı reddetmeli.';
    $p6 = DersProgrami::parsePattern('1+1+1+1+1+1', 6, 8, 6);
    if (!$p6['ok']) $errors[] = 'parsePattern 6 günlük tabloda 6 parçayı kabul etmeli.';

    // 2) periodErrors: sıralama hatasında $prev bozulmamalı
    $pe = DersProgrami::periodErrors([
        1 => ['start' => '10:00', 'end' => '10:40'],
        2 => ['start' => '09:00', 'end' => '09:40'],
        3 => ['start' => '09:45', 'end' => '10:25'],
    ]);
    if (!isset($pe[2]) || !isset($pe[3])) $errors[] = 'periodErrors 2. ve 3. saatlerin ikisini de hatalı bildirmeli.';

    // 3) autoCheck: kısmi silme, ortak ders yarım silme, tek öğretmen kapsamı ve bozuk blok parity
    $ctx = [
        'day_count' => 5, 'period_count' => 8,
        'lessons' => [
            1 => ['class' => 10, 'teacher' => 100, 'hours' => 3, 'group' => 0],
            2 => ['class' => 10, 'teacher' => 200, 'hours' => 2, 'group' => 1],
            3 => ['class' => 20, 'teacher' => 200, 'hours' => 2, 'group' => 1],
            4 => ['class' => 20, 'teacher' => 100, 'hours' => 4, 'group' => 0],
        ],
        'class_days' => [10 => [], 20 => []],
        'closed' => ['ogretmen' => [], 'sinif' => []],
        'daily_max' => [],
    ];
    // a) 3 saatlik bloğun ortasını silme yakalanmalı
    $eMid = DersProgrami::autoCheck($ctx, [[1, 1, 1, 1, 0], [1, 1, 2, 1, 0], [1, 1, 3, 1, 0]], [[1, 1, 1, 1, 0], [1, 1, 3, 1, 0]]);
    if (!$eMid) $errors[] = 'autoCheck 3 saatlik bloğun ortadaki saatini silmeyi yakalamalı.';
    // b) Ortak dersin tek sınıfını silme yakalanmalı
    $eJoint = DersProgrami::autoCheck($ctx, [[2, 2, 1, 1, 0], [3, 2, 1, 1, 0]], [[3, 2, 1, 1, 0]]);
    if (!$eJoint) $errors[] = 'autoCheck ortak dersin yarım silinmesini yakalamalı.';
    // c) Tek öğretmen kipinde başka öğretmene dokunma yakalanmalı
    $ctxScope = $ctx + ['scope_teacher' => 200];
    $eScope = DersProgrami::autoCheck($ctxScope, [[1, 1, 1, 1, 0]], []);
    if (!$eScope) $errors[] = 'autoCheck tek öğretmen kipinde başka öğretmenin dersinin silinmesini engellemeli.';
    // d) Önceden bozuk blok varken yeni blok eklenmesine izin verilmeli (parity)
    $eBrokenOk = DersProgrami::autoCheck($ctx, [[4, 1, 1, 1, 0], [4, 1, 3, 1, 0]], [[4, 1, 1, 1, 0], [4, 1, 3, 1, 0], [4, 2, 1, 2, 0], [4, 2, 2, 2, 0]]);
    if ($eBrokenOk) $errors[] = 'autoCheck önceden kalma dokunulmamış bozuk blok varken yeni blok eklemeye izin vermeli: ' . implode('; ', $eBrokenOk);

    // 4) DersProgramiYayin: öğretmensiz yerleşimlerle boş yayın engeli, timeSuffix(:00) ve dueReminders(geçersiz now)
    $snapNoTeacher = DersProgramiYayin::normalizeSnapshot([
        'format' => DersProgramiYayin::FORMAT, 'v' => DersProgramiYayin::FORMAT_V,
        'settings' => ['day_count' => 5, 'period_count' => 8],
        'days' => [], 'periods' => [['no' => 1, 'start' => '09:00', 'end' => '09:40']],
        'courses' => [['id' => 1, 'name' => 'MAT', 'removed' => false]],
        'classes' => [['id' => 10, 'name' => '9-A', 'removed' => false]],
        'teachers' => [],
        'lessons' => [['id' => 1, 'class' => 10, 'course' => 1, 'hours' => 1, 'teacher' => 0, 'group' => 0]],
        'placements' => [[1, 1, 1, 1, 0]],
    ]);
    $chk = DersProgramiYayin::checkSnapshot($snapNoTeacher);
    if (empty($chk['errors'])) $errors[] = 'checkSnapshot öğretmensiz yerleşimlerle 0 satırlık yayını engellemeli.';
    if (DersProgramiYayin::timeSuffix('09:00:00') !== "'da") $errors[] = 'timeSuffix saniyeli 09:00:00 biçiminde \'da döndürmeli.';
    $dueBad = DersProgramiYayin::dueReminders([['id' => 1, 'class' => 10, 'course' => 1, 'teacher' => 1, 'start' => '00:02', 'end' => '00:42']], 'gecersiz', 5);
    if (!empty($dueBad)) $errors[] = 'dueReminders geçersiz $now ile boş dizi döndürmeli.';

    // 5) DpExcel: removed ders filtresi & el_sinif birleştirme
    $xlData = [
        'settings' => ['day_count' => 5, 'period_count' => 1],
        'days' => [['no' => 1, 'long' => 'Pazartesi', 'short' => 'Pzt']],
        'periods' => [['no' => 1, 'start' => '09:00', 'end' => '09:40']],
        'courses' => [['id' => 1, 'name' => 'AKTİF', 'code' => 'AKT', 'removed' => false], ['id' => 2, 'name' => 'SİLİNDİ', 'code' => 'SİL', 'removed' => true]],
        'classes' => [['id' => 10, 'name' => '9-A', 'removed' => false]],
        'teachers' => [['id' => 100, 'first' => 'ALİ', 'last' => 'VELİ', 'short' => 'VELİ', 'removed' => false]],
        'lessons' => [
            ['id' => 1, 'class' => 10, 'course' => 1, 'hours' => 1, 'teacher' => 100, 'group' => 0],
            ['id' => 2, 'class' => 10, 'course' => 2, 'hours' => 1, 'teacher' => 100, 'group' => 0],
        ],
        'placements' => [[ 'lesson' => 1, 'day' => 1, 'period' => 1 ], [ 'lesson' => 2, 'day' => 1, 'period' => 1 ]],
    ];
    $xm = DpExcel::model($xlData);
    if (($xm['teachers'][0]['total'] ?? -1) !== 1 || ($xm['classes'][0]['total'] ?? -1) !== 1) {
        $errors[] = 'DpExcel::model çıkarılmış (removed) dersleri hariç tutmalı.';
    }

    // 6) JS & CSS kontrolleri
    $autoJs = (string) file_get_contents(APP_ROOT . '/assets/panel/js/dp-otomat.js');
    foreach (['u.blocks.length + 1 <= D', 'sweepDead()', 'rowLocked'] as $n) {
        if (!str_contains($autoJs, $n)) $errors[] = "dp-otomat.js «{$n}» içermeli.";
    }
    $dpJs = (string) file_get_contents(APP_ROOT . '/assets/panel/js/ders-programi.js');
    foreach (['invalidatePano', 'prevScroll', "is-floating"] as $n) {
        if (!str_contains($dpJs, $n)) $errors[] = "ders-programi.js «{$n}» içermeli.";
    }

    return ['errors' => $errors, 'note' => 'Otomat split/sweep/parity, autoCheck kısmi silme/kapsam, boş yayın engeli, DpExcel removed filtresi ve UX iyileştirmeleri denetlendi'];
});

// =========================================================================
// 47. ÖĞRENCİ KARTI MOBİL BAŞLIK, CİNSİYET RENGİ, LOGO AVATAR & TELEFON LİNKİ (v58)
// =========================================================================
$runSection(47, 'Öğrenci Kartı Mobil Başlık, Cinsiyet Rengi, Logo Avatar & Telefon (v58)', function (): array {
    $errors = [];
    $show = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/show.php');
    $idx  = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/index.php');
    $css  = (string) file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');

    foreach (['sp-hero-female', 'sp-hero-info', 'sp-avatar-logo', 'assets/Logo.png', 'Phone::telHref($val)'] as $n) {
        if (!str_contains($show, $n)) $errors[] = "students/show.php «{$n}» içermeli.";
    }
    foreach (['sp-list-avatar-logo', 'assets/Logo.png', "Phone::telHref(\$s['phone'])"] as $n) {
        if (!str_contains($idx, $n)) $errors[] = "students/index.php «{$n}» içermeli.";
    }
    foreach (['.sp-hero.sp-hero-female', '.sp-hero-info', 'img.sp-avatar.sp-avatar-logo', '.sp-list-avatar-logo'] as $n) {
        if (!str_contains($css, $n)) $errors[] = "panel.css «{$n}» içermeli.";
    }
    if (!is_file(APP_ROOT . '/assets/Logo.png')) {
        $errors[] = 'assets/Logo.png dosyası mevcut olmalı.';
    }

    return ['errors' => $errors, 'note' => 'Mobil başlık düzeni, kız bordo geçişi, varsayılan logo avatarı ve tıklanabilir telefon bağlantıları denetlendi'];
});

// =========================================================================
// 48. TC MASKELEME, MENÜ YETKİ SENKRONU & GRANÜLER RBAC (v59)
// =========================================================================
$runSection(48, 'TC Maskeleme, Menü Yetki Senkronu & Granüler RBAC (v59)', function (): array {
    $errors = [];

    require_once APP_ROOT . '/core/helpers.php';
    require_once APP_ROOT . '/core/AuditService.php';
    require_once APP_ROOT . '/core/PermissionCatalog.php';

    // 1) TC Maskeleme & AuditService
    if (mask_tc('12345678901') !== '123******01') {
        $errors[] = 'mask_tc("12345678901") → "123******01" dönmeli.';
    }
    if (tc_display('12345678901', false) !== '123******01' || tc_display('12345678901', true) !== '12345678901') {
        $errors[] = 'tc_display allowFull bayrağına göre maskelemeli/tam göstermeli.';
    }
    $auditMasked = AuditService::maskSensitive(['tc_no' => '57486246358', 'nested' => ['tc' => '18514643241']]);
    if (($auditMasked['tc_no'] ?? '') !== '574******58' || ($auditMasked['nested']['tc'] ?? '') !== '185******41') {
        $errors[] = 'AuditService::maskSensitive tc_no / tc alanlarını maskelemeli.';
    }

    // 2) View & export TC maskeleme noktaları
    $tcChecks = [
        'app/panel/views/students/index.php'              => "tc_display(\$s['tc_no'])",
        'app/panel/views/students/show.php'               => "tc_display(\$student['tc_no'] ?? null)",
        'app/panel/views/bursluluk/applications.php'      => "tc_display((string) \$a['tc_no'])",
        'app/panel/views/bursluluk/room_print.php'        => "mask_tc((string) \$st['tc_no'])",
        'app/panel/views/bursluluk/kurum_ogrencileri.php' => "tc_display((string) \$r['tc_no'])",
        'app/panel/controllers/StudentController.php'     => "tc_display(\$s['tc_no'] ?? null)",
        'app/panel/controllers/BurslulukController.php'   => "tc_display((string) (\$r['tc_no'] ?? ''))",
    ];
    foreach ($tcChecks as $rel => $needle) {
        $src = (string) file_get_contents(APP_ROOT . '/' . $rel);
        if (!str_contains($src, $needle)) {
            $errors[] = "{$rel} TC maskelemesi («{$needle}») içermeli.";
        }
    }

    // 3) PermissionCatalog eksiksiz Türkçe etiketler ve yeni granüler izinler
    $cat = PermissionCatalog::catalog();
    $slugs = array_map(static fn($r) => $r[0] . '_' . $r[1], $cat);
    foreach ([
        'students_export', 'students_import',
        'teachers_read', 'teachers_create', 'teachers_update', 'teachers_password_share',
        'sms_read', 'sms_send', 'sms_templates', 'sms_settings',
        'bursluluk_export', 'finance_close', 'finance_export', 'finance_receipt',
        'etut_read', 'etut_create', 'etut_update', 'etut_delete',
    ] as $reqSlug) {
        if (!in_array($reqSlug, $slugs, true)) {
            $errors[] = "PermissionCatalog::catalog() «{$reqSlug}» içermeli.";
        }
    }
    foreach (['teachers', 'sms', 'etut', 'dp'] as $reqMod) {
        if (empty(PermissionCatalog::MODULE_LABELS[$reqMod])) {
            $errors[] = "PermissionCatalog::MODULE_LABELS «{$reqMod}» içermeli.";
        }
    }
    foreach (['price_edit', 'payment_void', 'refund', 'cash_close', 'cash_reopen', 'close', 'settings', 'history', 'password_share', 'templates', 'send'] as $reqAct) {
        if (empty(PermissionCatalog::ACTION_LABELS[$reqAct])) {
            $errors[] = "PermissionCatalog::ACTION_LABELS «{$reqAct}» içermeli.";
        }
    }

    // 4) Sidebar & bottom nav: admin dışı rollerde Bursluluk/Etüt/SMS/Öğretmenler/Portal öğeleri perm taşımalı
    $navSrc = (string) file_get_contents(APP_ROOT . '/config/navigation.php');
    $yoneticiPos = strpos($navSrc, "'yonetici' =>");
    if ($yoneticiPos === false) {
        $errors[] = 'config/navigation.php yonetici bloğu bulunamadı.';
    } else {
        $nonAdminNav = substr($navSrc, $yoneticiPos);
        // get_bottom_nav() içindeki admin bloğunu hariç tut
        $nonAdminNav = (string) preg_replace("~'admin'\s*=>\s*\[.*?\n        \],~s", '', $nonAdminNav);
        foreach (['/panel/bursluluk', '/panel/etut', '/panel/ogretmenler', '/panel/sms/gonder', '/panel/sms/sablonlar', '/panel/sms/loglar', '/panel/sms/ayarlar'] as $url) {
            if (preg_match_all("~\[[^\]]*'url'\s*=>\s*'" . preg_quote($url, '~') . "[^']*'[^\]]*\]~", $nonAdminNav, $m)) {
                foreach ($m[0] as $itemDef) {
                    if (!str_contains($itemDef, "'perm'")) {
                        $errors[] = "navigation.php admin dışı «{$url}» öğesinde 'perm' eksik: {$itemDef}";
                    }
                }
            }
        }
    }

    // 5) Kritik controller güvenlik kontrolleri
    $ctrlChecks = [
        'app/panel/controllers/PrintController.php'          => ["Auth::requirePermission('finance_receipt')", "Auth::requirePermission('finance_read')", "Auth::requirePermission('attendance_read')"],
        'app/panel/controllers/AssignmentController.php'     => ["Auth::requirePermission('assignments_update')", "Auth::requirePermission('assignments_delete')"],
        'app/panel/controllers/AttendanceController.php'     => ["Auth::requirePermission('attendance_sms')"],
        'app/panel/controllers/ReportController.php'         => ["Auth::requirePermission('reports_export')"],
        'app/panel/controllers/RehberlikController.php'      => ["Auth::can('guidance_confidential')", "Auth::requirePermission('guidance_create')"],
        'app/panel/controllers/EtutController.php'           => ["\$this->requireEtut('etut_read')", "\$this->requireEtut('etut_create')", "\$this->requireEtut('etut_update')", "Auth::requirePermission('etut_create')", "Auth::requirePermission('etut_update')", "Auth::requirePermission('etut_delete')"],
        'app/panel/controllers/TeacherController.php'        => ["Auth::requirePermission('teachers_read')", "Auth::requirePermission('teachers_create')", "Auth::requirePermission('teachers_update')", "Auth::requirePermission('teachers_password_share')"],
        'app/panel/controllers/SmsController.php'            => ["Auth::requirePermission('sms_read')", "Auth::requirePermission('sms_send')", "Auth::requirePermission('sms_templates')", "Auth::requirePermission('sms_settings')"],
        'app/panel/controllers/FinancePaymentController.php' => ["Auth::requirePermission('finance_close')", "Auth::requirePermission('finance_receipt')"],
        'app/panel/controllers/FinanceCashController.php'    => ["Auth::requirePermission('finance_export')"],
        'app/panel/controllers/AnnouncementController.php'   => ["'kurucu'"],
    ];
    foreach ($ctrlChecks as $rel => $needles) {
        $src = (string) file_get_contents(APP_ROOT . '/' . $rel);
        foreach ($needles as $n) {
            if (!str_contains($src, $n)) {
                $errors[] = "{$rel} «{$n}» içermeli.";
            }
        }
    }
    $bursSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/BurslulukController.php');
    if (str_contains($bursSrc, 'isPermissionManaged')) {
        $errors[] = 'BurslulukController isPermissionManaged fallback tuzağı kaldırılmış olmalı.';
    }

    return ['errors' => $errors, 'note' => 'TC maskeleme, PermissionCatalog, sidebar perm senkronu ve tüm kritik controller/buton yetkileri denetlendi'];
});

// =========================================================================
// 49. PIN Şifre Yöneticisi Uyarısını Engelleme (v60)
// =========================================================================
$runSection(49, 'PIN Şifre Yöneticisi Uyarısını Engelleme (v60)', function (): array {
    $errors = [];

    // 1) auth/pin.php — type="password" kullanmamalı, CSS maskeli type="text" + ignore öznitelikleri olmalı
    $pinView = (string) file_get_contents(APP_ROOT . '/app/panel/views/auth/pin.php');
    if (str_contains($pinView, 'type="password"')) {
        $errors[] = 'auth/pin.php: PIN alanlarında type="password" kullanılmamalı (tarayıcı "Şifre güncellensin mi?" uyarısını tetikler).';
    }
    foreach (['-webkit-text-security: disc', 'type="text"', 'data-lpignore="true"', 'data-1p-ignore="true"', 'data-bwignore="true"'] as $needle) {
        if (!str_contains($pinView, $needle)) {
            $errors[] = "auth/pin.php içinde «{$needle}» bulunmalı.";
        }
    }

    // 2) layouts/main.php — #pinOverlayInput type="text" + ignore öznitelikleri
    $layoutSrc = (string) file_get_contents(APP_ROOT . '/app/panel/views/layouts/main.php');
    if (!preg_match('/<input[^>]*id="pinOverlayInput"[^>]*>/s', $layoutSrc, $m)) {
        $errors[] = 'layouts/main.php içinde #pinOverlayInput bulunamadı.';
    } else {
        if (str_contains($m[0], 'type="password"')) {
            $errors[] = 'layouts/main.php #pinOverlayInput type="password" olmamalı.';
        }
        if (!str_contains($m[0], 'type="text"') || !str_contains($m[0], 'data-lpignore="true"')) {
            $errors[] = 'layouts/main.php #pinOverlayInput type="text" ve data-lpignore="true" içermeli.';
        }
    }

    // 3) profile/index.php — /panel/profil/pin formunda type="password" olmamalı, data-buyuk-harf="hayir" ve pin-masked olmalı
    $profSrc = (string) file_get_contents(APP_ROOT . '/app/panel/views/profile/index.php');
    if (!preg_match('~<form[^>]*action="[^"]*/panel/profil/pin"[^>]*>.*?</form>~s', $profSrc, $pm)) {
        $errors[] = 'profile/index.php içinde /panel/profil/pin formu bulunamadı.';
    } else {
        if (str_contains($pm[0], 'type="password"')) {
            $errors[] = 'profile/index.php /panel/profil/pin formunda type="password" kullanılmamalı.';
        }
        foreach (['data-buyuk-harf="hayir"', 'pin-masked', 'data-lpignore="true"'] as $needle) {
            if (!str_contains($pm[0], $needle)) {
                $errors[] = "profile/index.php PIN formunda «{$needle}» bulunmalı.";
            }
        }
    }

    // 4) panel.css — .pin-overlay-input ve .pin-masked maskelemesi
    $cssSrc = (string) file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');
    if (!preg_match('/\.pin-overlay-input\s*\{[^}]*-webkit-text-security\s*:\s*disc/s', $cssSrc)) {
        $errors[] = 'panel.css .pin-overlay-input -webkit-text-security: disc içermeli.';
    }
    if (!preg_match('/\.pin-masked\s*\{[^}]*-webkit-text-security\s*:\s*disc/s', $cssSrc)) {
        $errors[] = 'panel.css .pin-masked -webkit-text-security: disc içermeli.';
    }

    return ['errors' => $errors, 'note' => 'PIN kilit, finans PIN ve profil PIN alanları CSS maskeli type="text" ile şifre yöneticisi uyarısından izole edildi'];
});

// =========================================================================
// 50. Yoklama Dönem Uyumu, Yayın Aktivasyonu ve Program Damgalaması (v61)
// =========================================================================
$runSection(50, 'Yoklama Dönem Uyumu, Yayın Aktivasyonu ve Program Damgalaması (v61)', function (): array {
    $errors = [];

    // 1) ScheduleController::resolveTermIdForAcademicYear — eski şubeye yeni yılda ders ekleme testi
    require_once APP_ROOT . '/app/panel/controllers/ScheduleController.php';
    $savedSession = $_SESSION ?? [];
    $ref = new \ReflectionProperty(TermController::class, 'termCache');
    $ref->setAccessible(true);
    $savedCache = $ref->getValue(null);

    $t25 = ['id' => 1, 'name' => '2025-2026 DÖNEM', 'start_date' => '2025-09-01', 'end_date' => '2026-06-30', 'is_active' => 0];
    $t26 = ['id' => 2, 'name' => '2026-2027 DÖNEM', 'start_date' => '2026-09-01', 'end_date' => '2027-06-30', 'is_active' => 1];
    $ref->setValue(null, [2 => $t26, 1 => $t25]);
    $_SESSION = ['active_term_id' => 2];

    if (ScheduleController::resolveTermIdForAcademicYear('2026-2027') !== 2) {
        $errors[] = 'resolveTermIdForAcademicYear("2026-2027") aktif 2026-2027 dönemini (2) döndürmeli.';
    }
    if (ScheduleController::resolveTermIdForAcademicYear('2025-2026') !== 1) {
        $errors[] = 'resolveTermIdForAcademicYear("2025-2026") 2025-2026 dönemini (1) döndürmeli.';
    }
    if (ScheduleController::resolveTermIdForAcademicYear('2030-2031') !== null) {
        $errors[] = 'resolveTermIdForAcademicYear() eşleşmeyen yıl için null dönmeli.';
    }
    $_SESSION = ['active_term_id' => 1];
    if (ScheduleController::resolveTermIdForAcademicYear('2025-2026') !== 1) {
        $errors[] = 'Arşiv dönem seçiliyken resolveTermIdForAcademicYear("2025-2026") 1 dönmeli.';
    }

    $_SESSION = $savedSession;
    $ref->setValue(null, $savedCache);

    // 2) AttendanceController ve OgretmenController: seçili dönem + activateDue
    $attSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/AttendanceController.php');
    $ogrSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/OgretmenController.php');
    $schSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/ScheduleController.php');
    $lstSrc = (string) file_get_contents(APP_ROOT . '/app/panel/views/attendance/list.php');

    if (!str_contains($attSrc, 'DersProgramiYayin::activateDue($db)')) {
        $errors[] = 'AttendanceController::index() bekleyen ders programı yayınını activateDue($db) ile açmalı.';
    }
    if (!str_contains($ogrSrc, 'DersProgramiYayin::activateDue($db)')) {
        $errors[] = 'OgretmenController::index() bekleyen ders programı yayınını activateDue($db) ile açmalı.';
    }
    if (str_contains($attSrc, 'TermController::realActiveTermId()')) {
        $errors[] = 'AttendanceController seçili dönemi yok sayan realActiveTermId() yerine activeTermId() kullanmalı.';
    }
    if (str_contains($ogrSrc, 'TermController::realActiveTermId()')) {
        $errors[] = 'OgretmenController seçili dönemi yok sayan realActiveTermId() yerine activeTermId() kullanmalı.';
    }
    if (!str_contains($schSrc, 'self::resolveTermIdForAcademicYear($academicYear)')) {
        $errors[] = 'ScheduleController::store() akademik yıla karşılık gelen dönem ID\'sini çözmeli.';
    }
    if (!str_contains($lstSrc, '$unpublishedDraftCount') || !str_contains($lstSrc, '$otherTermNames') || !str_contains($lstSrc, '$scheduledDays')) {
        $errors[] = 'attendance/list.php boş ekranda ders günleri, diğer dönem ve yayınlanmamış taslak ipuçlarını göstermeli.';
    }

    return ['errors' => $errors, 'note' => 'ScheduleController akademik yıl→dönem çözümü, Attendance/Ogretmen seçili dönem uyumu, activateDue ve boş ekran ipuçları doğrulandı'];
});

// =========================================================================
// 51. Öğrenci/Veli Varsayılan Şifresi & Herkese Açık Kayıt Başvurusu (v63)
// =========================================================================
$runSection(51, 'Öğrenci/Veli Varsayılan Şifresi & Herkese Açık Kayıt Başvurusu (v63)', function (): array {
    $errors = [];

    // 1) Saf yardımcılar
    $defs = AccountPassword::legacyDefaults('5321234567');
    if ($defs !== ['1234', '4567']) {
        $errors[] = 'legacyDefaults("5321234567") ["1234","4567"] olmalı: ' . json_encode($defs);
    }
    if (AccountPassword::legacyDefaults('0532 123 45 67') !== ['1234', '4567'] || AccountPassword::legacyDefaults(null) !== ['1234']) {
        $errors[] = 'legacyDefaults() telefonun yazılışından bağımsız son 4 rakamı (ve telefonsuzda yalnız 1234) vermeli.';
    }
    if (!AccountPassword::isLegacyDefault('4567', '5321234567') || !AccountPassword::isLegacyDefault('1234', '') || AccountPassword::isLegacyDefault('Abc123', '5321234567')) {
        $errors[] = 'isLegacyDefault() son 4 hane / 1234 için true, güçlü şifre için false olmalı.';
    }
    $now = strtotime('2026-12-21 12:00:00');
    $legacy = ['phone' => '5321234567', 'must_change_password' => 0, 'temp_password_expires_at' => null];
    if (!AccountPassword::blocksLogin($legacy, '4567', true, $now)) {
        $errors[] = 'blocksLogin(): eski varsayılan şifreyle giriş reddedilmeli.';
    }
    if (AccountPassword::blocksLogin($legacy, 'Guclu2026', true, $now)) {
        $errors[] = 'blocksLogin(): kullanıcının kendi şifresi reddedilmemeli.';
    }
    $shared = ['phone' => '5321234567', 'must_change_password' => 1, 'temp_password_expires_at' => '2026-12-22 08:00:00'];
    if (AccountPassword::blocksLogin($shared, '4567', true, $now)) {
        $errors[] = 'blocksLogin(): süresi işleyen paylaşılmış geçici şifre reddedilmemeli.';
    }
    $expired = ['phone' => '5321234567', 'must_change_password' => 1, 'temp_password_expires_at' => '2026-12-20 08:00:00'];
    if (!AccountPassword::blocksLogin($expired, '4567', true, $now)) {
        $errors[] = 'blocksLogin(): süresi geçmiş geçici şifre işaretli hesapta eski varsayılan reddedilmeli.';
    }
    $seq = ['4567', '4567', '8193'];
    $gen = static function () use (&$seq) { return array_shift($seq); };
    if (AccountPassword::tempPasswordFor('5321234567', $gen) !== '8193') {
        $errors[] = 'tempPasswordFor() telefonun son 4 hanesine denk gelen geçici şifreyi yeniden üretmeli.';
    }
    $h = AccountPassword::unknownHash();
    if (!str_starts_with($h, '$') || password_verify('1234', $h) || password_verify('', $h)) {
        $errors[] = 'unknownHash() tahmin edilemeyen bir şifre özeti vermeli.';
    }

    // 2) Kaynak denetimi: tahmin edilebilir varsayılan şifre kalmamalı
    $files = [
        'app/panel/controllers/StudentController.php',
        'app/panel/controllers/PublicRegistrationController.php',
    ];
    foreach ($files as $f) {
        $src = (string) file_get_contents(APP_ROOT . '/' . $f);
        if (preg_match('/password_hash\(\s*substr\(/', $src) || preg_match('/substr\(\$\w*phone\w*\s*(\?:\s*\'1234\')?\s*,\s*-4\)/i', $src)) {
            $errors[] = "{$f}: telefonun son 4 hanesinden şifre üretilmemeli (AccountPassword::unknownHash()).";
        }
    }
    $stu = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/StudentController.php');
    if (substr_count($stu, 'AccountPassword::unknownHash()') < 5) {
        $errors[] = 'StudentController: öğrenci (form, Excel, eşitleme) ve veli (form, Excel) hesapları AccountPassword::unknownHash() ile açılmalı.';
    }
    $auth = (string) file_get_contents(APP_ROOT . '/core/Auth.php');
    if (!str_contains($auth, 'AccountPassword::blocksLogin(') || !str_contains($auth, "'weak_default'")) {
        $errors[] = 'Auth::attempt() eski varsayılan şifreyi AccountPassword::blocksLogin() ile reddedip weak_default dönmeli.';
    }
    $ac = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/AuthController.php');
    if (!str_contains($ac, "'weak_default'")) {
        $errors[] = 'AuthController weak_default sonucuna mesaj göstermeli.';
    }
    $idx = (string) file_get_contents(APP_ROOT . '/panel/index.php');
    if (!str_contains($idx, "/core/AccountPassword.php'")) {
        $errors[] = 'panel/index.php core/AccountPassword.php dosyasını yüklemeli.';
    }
    $tc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/TeacherController.php');
    if (!str_contains($tc, 'AccountPassword::tempPasswordFor(')) {
        $errors[] = 'TeacherController::sharePassword() geçici şifreyi AccountPassword::tempPasswordFor() ile üretmeli.';
    }
    $show = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/show.php');
    if (substr_count($show, 'data-share-user=') < 2 || !str_contains($show, '_password_share.php')) {
        $errors[] = 'Öğrenci kartı öğrenci ve veliler için «Şifre paylaş» düğmesi ve penceresi içermeli.';
    }

    // 3) Herkese açık kayıt: hesap açmaz, veli bağlamaz, otomatik giriş yok
    $pr = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/PublicRegistrationController.php');
    if (str_contains($pr, 'Auth::attempt(')) {
        $errors[] = 'PublicRegistrationController otomatik giriş yapmamalı.';
    }
    if (str_contains($pr, 'student_guardian_links') || preg_match('/role_id\s*=\s*8/', $pr) || preg_match('/VALUES\s*\(\s*8\b/', $pr)) {
        $errors[] = 'PublicRegistrationController veli hesabı açmamalı / mevcut veliye bağlamamalı.';
    }
    if (!str_contains($pr, "'passive', 1)") || !str_contains($pr, 'AccountPassword::unknownHash()')) {
        $errors[] = 'Herkese açık kayıt öğrenciyi pasif ve rastgele şifreyle kaydetmeli.';
    }
    if (!str_contains($pr, 'tooManyRequests(') || !str_contains($pr, 'WebPush::queue(')) {
        $errors[] = 'Herkese açık kayıt IP sınırı uygulamalı ve personele bildirim (WebPush dahil) göndermeli.';
    }
    require_once APP_ROOT . '/app/panel/controllers/PublicRegistrationController.php';
    $note = PublicRegistrationController::applicationNote('ayşe yılmaz', '5321234567', '21.12.2026 17:28');
    if ($note !== 'WEB SİTESİNDEN KAYIT BAŞVURUSU (21.12.2026 17:28) · VELİ: AYŞE YILMAZ · VELİ TEL: 532 123 45 67') {
        $errors[] = 'applicationNote() veli adını BÜYÜK HARF ve telefonu 532 123 45 67 biçiminde yazmalı: ' . $note;
    }
    $reg = (string) file_get_contents(APP_ROOT . '/app/panel/views/auth/register.php');
    if (str_contains($reg, 'son 4 hanesi') || str_contains($reg, 'mevcut veli hesabına bağlanır')) {
        $errors[] = 'Kayıt formu eski şifre / veli bağlama ipuçlarını göstermemeli.';
    }
    foreach (['app/panel/views/students/index.php', 'app/panel/views/students/_new_student_window.php', 'app/panel/views/students/form.php', 'app/panel/views/bursluluk/convert_form.php'] as $f) {
        if (str_contains((string) file_get_contents(APP_ROOT . '/' . $f), 'son 4 hanesi')) {
            $errors[] = "{$f}: «Şifre: telefonun son 4 hanesi» ipucu kalmamalı.";
        }
    }

    return ['errors' => $errors, 'note' => 'Varsayılan şifre yok, eski varsayılanla giriş reddi, öğrenci kartında Şifre paylaş, kayıt formu pasif başvuru (veli bağlamaz, otomatik giriş yok) doğrulandı'];
});

// =========================================================================
// 52. Yüksek Öncelikli Güvenlik Düzeltmeleri (v64)
// =========================================================================
$runSection(52, 'Yüksek Öncelikli Güvenlik Düzeltmeleri: XSS, IDOR, Mesaj, Yoklama, Profil, Bursluluk, Deploy (v64)', function (): array {
    $errors = [];
    $src = static fn(string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);

    // YÜKSEK-01: Maaşlar «ay» parametresi
    require_once APP_ROOT . '/app/panel/controllers/SalaryController.php';
    foreach (['2026-12' => '2026-12', '2026-1' => null, '2026-13' => null, '<script>alert(1)</script>' => null, "2026-12\"><svg onload=x>" => null, '2026-00' => null] as $in => $want) {
        if (SalaryController::validMonth((string) $in) !== $want) {
            $errors[] = 'SalaryController::validMonth(' . json_encode($in) . ') ' . json_encode($want) . ' olmalı.';
        }
    }
    $sal = $src('app/panel/views/finance/salaries/index.php');
    if (preg_match('/<\?=\s*\$month\s*\?>/', $sal)) {
        $errors[] = 'maaslar görünümü $month değerini kaçışsız basmamalı.';
    }
    $idx = $src('panel/index.php');
    foreach (["object-src 'none'", "base-uri 'self'", "form-action 'self'"] as $csp) {
        if (!str_contains($idx, $csp)) {
            $errors[] = "CSP {$csp} içermeli.";
        }
    }

    // YÜKSEK-02: Duyuru görünürlüğü
    require_once APP_ROOT . '/core/AnnouncementTargets.php';
    require_once APP_ROOT . '/app/panel/controllers/AnnouncementController.php';
    foreach ([['veli', false], ['veli', true], ['muhasebe', true]] as [$visFam, $visMulti]) {
    [$visSql, $visBinds] = AnnouncementController::visibilityCondition(55, 8, $visFam, $visMulti);
    foreach (['a.published_at <= NOW()', 'a.expires_at', 'a.target_role_id', 'a.target_class_id', 'class_enrollments', 'student_guardian_links', 'class_schedules', 'a.author_id'] as $part) {
        if (!str_contains($visSql, $part)) {
            $errors[] = "Duyuru görünürlük koşulu «{$part}» içermeli.";
        }
    }
    preg_match_all('/:[a-z_]+/', $visSql, $mm);
    if (count($mm[0]) !== count(array_unique($mm[0])) || array_diff($mm[0], array_keys($visBinds))) {
        $errors[] = 'Duyuru görünürlük koşulundaki bağlama adları benzersiz ve tanımlı olmalı.';
    }
    if (array_diff(array_keys($visBinds), $mm[0])) {
        $errors[] = "Duyuru görünürlük koşulunda kullanılmayan bağlama var ({$visFam}).";
    }
    }
    $ann = $src('app/panel/controllers/AnnouncementController.php');
    if (!str_contains($ann, 'self::canView(') || substr_count($ann, 'self::visibilityCondition(') < 2) {
        $errors[] = 'AnnouncementController show() canView(), index() visibilityCondition() kullanmalı.';
    }
    if (!str_contains($src('app/panel/controllers/VeliController.php'), 'AnnouncementController::visibilityCondition(')) {
        $errors[] = 'Veli panosu duyuruları da aynı görünürlük kuralını kullanmalı.';
    }

    // YÜKSEK-03: Mesaj gizliliği
    $msg = $src('app/panel/controllers/MessageController.php');
    if (!str_contains($msg, '$isSender') || !str_contains($msg, "AND mr.recipient_id = ?") || !str_contains($msg, 'rr.recipient_id = ?')) {
        $errors[] = 'MessageController::show() alıcıya yalnız kendini ve kendisine gelen/kendi yanıtlarını göstermeli.';
    }
    if (!str_contains($msg, 'self::replyTargets(')) {
        $errors[] = 'MessageController::reply() alıcıları replyTargets() ile belirlemeli.';
    }
    if (!str_contains($src('app/panel/views/messages/show.php'), "!empty(\$isSender)")) {
        $errors[] = 'Mesaj görünümü alıcı listesini yalnız gönderene göstermeli.';
    }

    // YÜKSEK-04: Yoklama doğrulaması
    require_once APP_ROOT . '/app/panel/controllers/AttendanceController.php';
    $today = '2026-12-21';
    $dateCases = ['2026-12-21' => null, '2026-12-01' => null, '2026-12-22' => 'İleri', '2026-02-30' => 'Geçersiz', 'dün' => 'Geçersiz', "2026-12-21' OR 1=1" => 'Geçersiz'];
    foreach ($dateCases as $d => $want) {
        $got = AttendanceController::dateProblem((string) $d, $today);
        if (($want === null) !== ($got === null) || ($want !== null && !str_starts_with((string) $got, $want))) {
            $errors[] = 'AttendanceController::dateProblem(' . json_encode($d) . ') beklenen sonucu vermedi: ' . json_encode($got);
        }
    }
    if (AttendanceController::normStatus('hacked') !== 'present' || AttendanceController::normStatus('absent') !== 'absent') {
        $errors[] = 'normStatus() bilinmeyen durumu present yapmalı.';
    }
    $att = $src('app/panel/controllers/AttendanceController.php');
    if (!str_contains($att, 'self::rosterIds(') || !str_contains($att, 'isset($rosterIds[$studentId])')) {
        $errors[] = 'Yoklama yalnız şubeye kayıtlı öğrencileri yazmalı (rosterIds).';
    }
    if (!str_contains($att, "r.status IN ('absent', 'late')")) {
        $errors[] = 'Veliye devamsızlık bildirimi gerçek bir devamsızlık/geç kaydına dayanmalı.';
    }

    // YÜKSEK-05: Profil ve giriş çakışması
    $prof = $src('app/panel/controllers/ProfileController.php');
    if (!str_contains($prof, 'FILTER_VALIDATE_EMAIL') || !str_contains($prof, '(email = ? OR username = ? OR tc_no = ?)') || !str_contains($prof, 'username IN (?, ?)')) {
        $errors[] = 'Profil e-postayı doğrulamalı ve e-posta/telefon başka hesabın giriş kimliğiyle çakışmamalı.';
    }
    $hash = password_hash('Dogru123', PASSWORD_DEFAULT);
    $other = password_hash('Saldiri99', PASSWORD_DEFAULT);
    $cands = [['id' => 9, 'password_hash' => $other], ['id' => 3, 'password_hash' => $hash]];
    $pick = Auth::pickLoginCandidate($cands, 'Dogru123');
    if (!$pick || (int) $pick['id'] !== 3 || empty($pick['_password_ok'])) {
        $errors[] = 'pickLoginCandidate() şifresi uyan hesabı seçmeli (çakışan hesap asıl sahibini kilitleyememeli).';
    }
    $miss = Auth::pickLoginCandidate($cands, 'Yanlis000');
    if (!$miss || (int) $miss['id'] !== 9 || !empty($miss['_password_ok']) || Auth::pickLoginCandidate([], 'x') !== null) {
        $errors[] = 'pickLoginCandidate() eşleşme yoksa öncelikli adayı _password_ok=false ile vermeli, aday yoksa null.';
    }
    $auth = $src('core/Auth.php');
    if (!str_contains($auth, 'ORDER BY (u.username = :o1') || !str_contains($auth, 'LIMIT 5')) {
        $errors[] = 'Auth::attempt() adayları kullanıcı adı > TC > e-posta önceliğiyle sıralamalı.';
    }

    // YÜKSEK-06: Bursluluk arama kolonları
    require_once APP_ROOT . '/app/panel/controllers/BurslulukController.php';
    $cols = BurslulukController::filterColumns('a');
    if (($cols['veli_ad_soyad'] ?? '') !== 'a.veli_ad_soyad' || ($cols['ad_soyad'] ?? '') !== 'a.ad_soyad' || (BurslulukController::filterColumns('')['sinif'] ?? '') !== 'sinif'
        || (BurslulukController::filterColumns('a; DROP')['sinif'] ?? '') !== 'sinif') {
        $errors[] = 'BurslulukController::filterColumns() takma adı doğru eklemeli (veli_ad_soyad → a.veli_ad_soyad).';
    }
    $burs = $src('app/panel/controllers/BurslulukController.php');
    if (str_contains($burs, "'veli_ad_soyad LIKE ?'") || str_contains($burs, 'veli_a.')) {
        $errors[] = 'Bursluluk aramasında str_replace ile takma ad ekleme kalmamalı.';
    }

    // YÜKSEK-07: Geliştirme dosyaları web'e kapalı
    $ht = $src('.htaccess');
    if (!preg_match('/# >>> BT-GUVENLIK-BASLA.*FilesMatch.*md.*ya\?ml.*lock.*json.*manifest\.json.*# <<< BT-GUVENLIK-BITIR <<</s', $ht)) {
        $errors[] = '.htaccess BT-GUVENLIK bloğunda .md/.yml/.lock/.json engeli (manifest.json hariç) olmalı.';
    }
    $blocks = [];
    foreach (['scripts/deploy.php', 'scripts/deploy_webhook.php'] as $f) {
        if (!preg_match('#// BT-DEPLOY-KURAL-BASLA.*?// BT-DEPLOY-KURAL-BITIR#s', $src($f), $bm)) {
            $errors[] = "{$f}: BT-DEPLOY-KURAL bloğu yok.";
            continue;
        }
        $blocks[$f] = $bm[0];
        if (!str_contains($src($f), 'bt_deploy_skip($rel)') || !str_contains($src($f), 'bt_htaccess_sync(')) {
            $errors[] = "{$f}: yazma döngüsü bt_deploy_skip() ve bt_htaccess_sync() kullanmalı.";
        }
    }
    if (count($blocks) === 2 && count(array_unique($blocks)) !== 1) {
        $errors[] = 'deploy.php ve deploy_webhook.php içindeki BT-DEPLOY-KURAL blokları birebir aynı olmalı.';
    }
    if ($blocks && !function_exists('bt_deploy_skip')) {
        eval(reset($blocks));
    }
    if (function_exists('bt_deploy_skip')) {
        $cases = ['CLAUDE.md' => true, 'docs/DEPLOY_WORKFLOW.md' => true, '.github/workflows/ci.yml' => true, 'composer.lock' => true,
                  'scripts/fixtures/dp_otomat_progmatic.json' => true, 'manifest.json' => false, 'index.php' => false,
                  'docs/.htaccess' => false, '.htaccess' => false, 'assets/panel/js/panel.js' => false, 'robots.txt' => false];
        foreach ($cases as $rel => $want) {
            if (bt_deploy_skip($rel) !== $want) {
                $errors[] = "bt_deploy_skip('{$rel}') " . ($want ? 'true' : 'false') . ' olmalı.';
            }
        }
        $server = "# özel kural\nRewriteEngine On\n";
        $once = bt_htaccess_sync($server, $ht);
        if ($once === null || !str_contains($once, '# özel kural') || !str_contains($once, 'BT-GUVENLIK-BASLA')) {
            $errors[] = 'bt_htaccess_sync() sunucudaki kuralları koruyup güvenlik bloğunu eklemeli.';
        } elseif (bt_htaccess_sync($once, $ht) !== null) {
            $errors[] = 'bt_htaccess_sync() blok güncelken değişiklik üretmemeli.';
        } else {
            $old = str_replace('json', 'jsonx', $once);
            $re  = bt_htaccess_sync($old, $ht);
            if ($re === null || substr_count($re, 'BT-GUVENLIK-BASLA') !== 1 || !str_contains($re, '# özel kural')) {
                $errors[] = 'bt_htaccess_sync() eski bloğu tek blokla değiştirmeli.';
            }
        }
    }

    return ['errors' => $errors, 'note' => 'Maaş ay doğrulaması + CSP, duyuru görünürlüğü, mesaj BCC, yoklama şube/tarih/dakika, profil/giriş çakışması, bursluluk arama, deploy dosya engeli denetlendi'];
});

// =========================================================================
// 53. Orta & Düşük Öncelikli Güvenlik / Bütünlük Düzeltmeleri (v65)
// =========================================================================
$runSection(53, 'Orta & Düşük Öncelikli Düzeltmeler: Çift Gönderim, Ödev, Öğretmen Kapsamı, Yetkiler, Mesaj, Jeton Özeti (v65)', function (): array {
    $errors = [];
    $src = static fn(string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    foreach (['CSRF', 'SchemaCache', 'Roles', 'SubmitGuard', 'TeacherScope', 'SecurityV65', 'PermissionCatalog', 'PanelController'] as $c) {
        if (!class_exists($c, false)) {
            require_once APP_ROOT . '/core/' . $c . '.php';
        }
    }
    $idx = $src('panel/index.php');
    foreach (['Roles', 'SubmitGuard', 'TeacherScope', 'SecurityV65'] as $c) {
        if (!str_contains($idx, "require_once APP_ROOT . '/core/{$c}.php';")) {
            $errors[] = "panel/index.php core/{$c}.php dosyasını yüklemeli.";
        }
    }

    // ORTA-01: çift gönderim
    $seen = [];
    $now  = 1_000_000;
    if (SubmitGuard::claim($seen, 'abcdefabcdefabcd', $now) !== false || SubmitGuard::claim($seen, 'abcdefabcdefabcd', $now + 5) !== true) {
        $errors[] = 'SubmitGuard::claim ilk jetonu kabul etmeli, aynı jetonu ikinci kez tekrar saymalı.';
    }
    if (SubmitGuard::claim($seen, 'abcdefabcdefabcd', $now + 7201) !== false) {
        $errors[] = 'SubmitGuard::claim süresi dolmuş (2 saat) jetonu yeniden kabul etmeli.';
    }
    for ($i = 0; $i < 400; $i++) {
        SubmitGuard::claim($seen, sprintf('tok%016d', $i), $now + 7300 + $i);
    }
    if (count($seen) > 300) {
        $errors[] = 'SubmitGuard en çok 300 jeton tutmalı.';
    }
    foreach (['abcdefabcdefabcd' => true, str_repeat('a', 64) => true, 'kisa' => false, '<x>aaaaaaaaaaaaaaaa' => false, str_repeat('a', 65) => false] as $id => $want) {
        if (SubmitGuard::validId($id) !== $want) {
            $errors[] = 'SubmitGuard::validId(' . json_encode($id) . ') ' . ($want ? 'true' : 'false') . ' olmalı.';
        }
    }
    if (SubmitGuard::validId(['x']) !== false) {
        $errors[] = 'SubmitGuard::validId dizi değeri reddetmeli.';
    }
    $_SESSION = $_SESSION ?? [];
    if (!preg_match('/name="_csrf_token".*name="_submit_id" value="[a-f0-9]{32}"/', CSRF::field())) {
        $errors[] = 'CSRF::field() panelde tek kullanımlık _submit_id alanı da basmalı.';
    }
    $guarded = [
        'FinancePaymentController' => ['storePayment', 'storeRefund', 'close'],
        'FinanceCashController'    => ['storeManual', 'storeTransfer', 'close'],
        'PaymentController'        => ['store'], 'ContractController' => ['store'], 'ExpenseController' => ['store'],
        'SalaryController'         => ['store', 'markPaid'], 'AssignmentController' => ['store', 'submit'],
        'StudentController'        => ['store'], 'MessageController' => ['send', 'reply'],
        'AnnouncementController'   => ['store'], 'EtutController' => ['book'], 'TeacherController' => ['store'],
    ];
    foreach ($guarded as $cls => $methods) {
        $code = $src("app/panel/controllers/{$cls}.php");
        foreach ($methods as $m) {
            if (!preg_match('/public function ' . $m . '\s*\(.*?CSRF::verifyOrFail\(\);\s*\n\s*SubmitGuard::once\(\);/s', $code, $mm)
                || preg_match('/\n    (public|private|protected) (static )?function /', substr($mm[0], 20))) {
                $errors[] = "{$cls}::{$m} CSRF denetiminden hemen sonra SubmitGuard::once() çağırmalı.";
            }
        }
    }
    $pjs = $src('assets/panel/js/panel.js');
    foreach (["const FIELD = '_submit_id'", 'stopImmediatePropagation', 'e.defaultPrevented', "addEventListener('pageshow'", 'data-tekrar-gonder', 'MutationObserver'] as $needle) {
        if (!str_contains($pjs, $needle)) {
            $errors[] = "panel.js çift gönderim kilidi «{$needle}» içermeli.";
        }
    }
    if (preg_match('/ÇİFT GÖNDERİM KORUMASI.*?\}\)\(\);/s', $pjs, $jm) && str_contains($jm[0], '.disabled = true')) {
        $errors[] = 'panel.js genel kilit düğmeyi disabled yapmamalı (basılan düğmenin değeri gönderimden düşer).';
    }

    // ORTA-02: ödev doğrulaması
    require_once APP_ROOT . '/app/panel/controllers/AssignmentController.php';
    foreach (['2026-12-31' => '2026-12-31', '2026-02-30' => null, '2026-2-3' => null, '1999-01-01' => null, "2026-12-31'" => null, '' => null] as $in => $want) {
        if (AssignmentController::normDueDate((string) $in) !== $want) {
            $errors[] = 'AssignmentController::normDueDate(' . json_encode($in) . ') ' . json_encode($want) . ' olmalı.';
        }
    }
    foreach (['' => 100, '50' => 50, '1000' => 1000, '0' => null, '-50' => null, '1001' => null, '10.5' => null, 'abc' => null] as $in => $want) {
        if (AssignmentController::normMaxScore((string) $in) !== $want) {
            $errors[] = 'AssignmentController::normMaxScore(' . json_encode((string) $in) . ') ' . json_encode($want) . ' olmalı.';
        }
    }
    if (in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $pdo  = new \PDO('sqlite::memory:');
        $base = ['title' => 'ÖDEV', 'class_id' => 1, 'course_id' => 1, 'due_date' => '2026-12-31', 'max_score' => '100'];
        $cases = [
            [['title' => ''] + $base, 'zorunludur', null],
            [['due_date' => '2026-02-30'] + $base, 'Geçersiz son tarih', null],
            [['due_date' => '2026-01-01'] + $base, 'geçmiş', null],
            [['max_score' => '-50'] + $base, 'Puan 1 ile', null],
            [['due_date' => ['x']] + $base, 'zorunludur', null],
        ];
        foreach ($cases as [$in, $needle, $keep]) {
            $r = AssignmentController::validateInput($pdo, $in, 6, true, '2026-06-01', $keep);
            if (!is_string($r['error']) || !str_contains($r['error'], $needle)) {
                $errors[] = 'Ödev doğrulaması «' . $needle . '» hatası vermeli: ' . json_encode($in, JSON_UNESCAPED_UNICODE);
            }
        }
    }
    $asg = $src('app/panel/controllers/AssignmentController.php');
    if (substr_count($asg, 'self::validateInput(') < 2 || !str_contains($asg, 'TeacherScope::canSeeClass($db, $userId, $classId)')) {
        $errors[] = 'Ödev kaydet ve güncelle validateInput() kullanmalı; öğretmen yalnız kendi şubesine ödev verebilmeli.';
    }

    // ORTA-03: öğretmen kapsamı
    [$sq, $sb] = TeacherScope::classCondition('c.id', 6);
    if (!str_contains($sq, 'class_schedules') || !str_contains($sq, 'is_active = 1') || $sb !== [':tc_t' => 6]) {
        $errors[] = 'TeacherScope::classCondition aktif ders programına bağlı olmalı.';
    }
    try {
        TeacherScope::classCondition('c.id; DROP TABLE x', 6);
        $errors[] = 'TeacherScope geçersiz sütun adını reddetmeli.';
    } catch (\InvalidArgumentException $e) {
    }
    $stc = $src('app/panel/controllers/StudentController.php');
    if (substr_count($stc, 'TeacherScope::studentCondition(') < 2 || !str_contains($stc, 'TeacherScope::canSeeStudent(')) {
        $errors[] = 'Öğrenci listesi, hızlı arama ve öğrenci kartı öğretmen kapsamını uygulamalı.';
    }
    if (!str_contains($src('app/panel/controllers/ClassController.php'), 'TeacherScope::canSeeClass(')) {
        $errors[] = 'Şube sayfası öğretmen kapsamını uygulamalı.';
    }

    // ORTA-04: temiz kurulum personel yetkileri
    $catalog = [];
    foreach (PermissionCatalog::catalog() as [$m, $a]) {
        $catalog[$m . '_' . $a] = true;
    }
    foreach (PermissionCatalog::STAFF_BASELINE as $role => $slugs) {
        foreach ($slugs as $slug) {
            if (!isset($catalog[$slug])) {
                $errors[] = "STAFF_BASELINE[{$role}] katalogda olmayan yetki içeriyor: {$slug}";
            }
        }
    }
    if (isset(PermissionCatalog::STAFF_BASELINE['admin']) || array_diff(['yonetici', 'ogretmen', 'muhasebe', 'rehberlik', 'kurucu'], array_keys(PermissionCatalog::STAFF_BASELINE))) {
        $errors[] = 'STAFF_BASELINE beş personel rolünü içermeli, admin içermemeli.';
    }
    $plan = PermissionCatalog::staffBaselinePlan([
        'yonetici' => ['students_read'], 'ogretmen' => ['etut_read'], 'muhasebe' => [], 'admin' => [], 'veli' => [],
    ]);
    if (array_keys($plan) !== ['ogretmen', 'muhasebe']) {
        $errors[] = 'staffBaselinePlan yalnız yapılandırılmamış personel rollerini seçmeli (yapılandırılmış yönetici, tabloda olmayan rol hariç): ' . json_encode(array_keys($plan));
    }

    // ORTA-05: GET isteklerinde DDL / yetki INSERT'i yok
    foreach (['WebsiteController', 'MessageController'] as $c) {
        $code = $src("app/panel/controllers/{$c}.php");
        if (str_contains($code, 'INSERT IGNORE INTO permissions') || preg_match('/CREATE\s+TABLE/i', $code) || str_contains($code, 'ensurePermissions(')) {
            $errors[] = "{$c} sayfa açılışında DDL / yetki INSERT'i çalıştırmamalı.";
        }
    }
    if (!str_contains(SecurityV65::yksTableSql(), 'CREATE TABLE IF NOT EXISTS yks_content')) {
        $errors[] = 'yks_content tablosu security_v65 migrasyon kartında kurulmalı.';
    }
    $sa = $src('app/panel/controllers/SuperAdminController.php');
    foreach (["'security_v65'", "'security_v65'           => SecurityV65::apply(\$db)", '$this->securityV65Card($db)', 'PermissionCatalog::isStaffBaselineApplied($db)'] as $needle) {
        if (!str_contains($sa, $needle)) {
            $errors[] = "SuperAdminController migrasyon merkezi «{$needle}» içermeli.";
        }
    }

    // ORTA-06: öğrenci/veli alıcı kapsamı
    $msg = $src('app/panel/controllers/MessageController.php');
    if (substr_count($msg, 'self::recipientScope($db') < 2) {
        $errors[] = 'Mesaj oluşturma ekranı ve gönderim aynı recipientScope() kuralını kullanmalı.';
    }
    require_once APP_ROOT . '/app/panel/controllers/MessageController.php';
    if (in_array('admin', MessageController::RESTRICTED_STAFF_ROLES, true) || in_array('ogretmen', MessageController::RESTRICTED_STAFF_ROLES, true)) {
        $errors[] = 'Öğrenci/velinin her zaman yazabildiği roller yalnız idare olmalı (öğretmen şubeye bağlı).';
    }
    if (str_contains($msg, "r.name IN ('admin', 'yonetici', 'rehberlik', 'ogretmen', 'muhasebe')")) {
        $errors[] = 'Öğrenci/veliye tüm personel listesi açılmamalı.';
    }

    // ORTA-07: «Beni hatırla» jetonu özeti
    $tok = str_repeat('ab', 32);
    if (Auth::rememberDigest($tok) !== 'h$' . hash('sha256', $tok) || Auth::rememberLookup($tok) !== ['h$' . hash('sha256', $tok), $tok]) {
        $errors[] = 'Auth::rememberDigest/rememberLookup özet + eski düz değer döndürmeli.';
    }
    if (!Auth::isRememberToken($tok) || Auth::isRememberToken('x') || Auth::isRememberToken(strtoupper($tok))) {
        $errors[] = 'Auth::isRememberToken yalnız 64 küçük onaltılık karakteri kabul etmeli.';
    }
    $auth = $src('core/Auth.php');
    if (!str_contains($auth, 'self::rememberDigest($token), // v65') || substr_count($auth, 'session_token IN (?, ?)') < 4
        || preg_match('/session_token = \?"\)\s*->execute\(\[\$_COOKIE/', $auth)) {
        $errors[] = 'Beni hatırla kaydı özetle yazılmalı; arama/silme özet + eski değerle yapılmalı.';
    }
    if (!str_contains(SecurityV65::legacyTokenWhere(), "NOT LIKE 'h$%'")) {
        $errors[] = 'security_v65 kartı yalnız öneksiz (eski) kayıtları özete çevirmeli.';
    }

    // D-01: dizi biçimli CSRF jetonu
    $_SESSION['_csrf_token'] = str_repeat('c', 64);
    $_POST['_csrf_token'] = ['x'];
    try {
        if (CSRF::verify() !== false) {
            $errors[] = 'CSRF::verify dizi jetonu reddetmeli.';
        }
    } catch (\Throwable $e) {
        $errors[] = 'CSRF::verify dizi jetonda hata fırlatmamalı: ' . $e->getMessage();
    }
    unset($_POST['_csrf_token']);

    // D-02: bildirim bağlantısı
    require_once APP_ROOT . '/app/panel/controllers/NotificationController.php';
    foreach (['/panel/mesaj/5' => '/panel/mesaj/5', 'https://evil.example' => '/panel/bildirimler', '//evil.example' => '/panel/bildirimler',
              '/\\evil' => '/panel/bildirimler', '' => '/panel/bildirimler', "/panel\r\nX: y" => '/panel/bildirimler'] as $in => $want) {
        if (NotificationController::safeActionUrl($in) !== $want) {
            $errors[] = 'NotificationController::safeActionUrl(' . json_encode($in) . ') ' . $want . ' olmalı.';
        }
    }
    if (!str_contains($src('app/panel/controllers/NotificationController.php'), 'SELECT action_url FROM notifications WHERE id=? AND user_id=?')) {
        $errors[] = 'Bildirim yönlendirmesi yalnız kullanıcının kendi bildirimini okumalı.';
    }

    // D-05: sabit rol kimliği yok
    Roles::reset(['ogrenci' => 17, 'veli' => 18, 'ogretmen' => 16]);
    if (Roles::student() !== 17 || Roles::guardian() !== 18 || Roles::teacher() !== 16 || Roles::id('yok') !== 0) {
        $errors[] = 'Roles kimliği rol adından okumalı; tabloda olmayan rol 0 dönmeli.';
    }
    Roles::reset();
    $files = array_merge(glob(APP_ROOT . '/app/panel/controllers/*.php') ?: [], glob(APP_ROOT . '/core/*.php') ?: [], glob(APP_ROOT . '/middleware/*.php') ?: []);
    foreach ($files as $f) {
        foreach (token_get_all((string) file_get_contents($f)) as $t) {
            if (is_array($t) && in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)
                && preg_match('/role_id\s*(=|IN|<>|!=)\s*\(?\s*[0-9]|VALUES \([678],/', $t[1])) {
                $errors[] = basename($f) . ':' . $t[2] . ' sabit rol kimliği içeriyor (Roles::id() kullanın).';
            }
        }
    }

    // D-06 + D-07
    if (str_contains($src('app/panel/views/messages/index.php'), "<?php if (\$m['is_broadcast']): ?>")) {
        $errors[] = 'messages/index.php is_broadcast yoksa uyarı vermemeli.';
    }
    $home = $src('app/controllers/HomeController.php');
    if (!str_contains($home, '$model->recentCountByIp(') || !str_contains($home, 'BURS_IP_LIMIT')
        || !method_exists('BurslulukPublicModel', 'recentCountByIp')) {
        $errors[] = 'Bursluluk başvuru hız sınırı IP bazlı da olmalı.';
    }

    return ['errors' => $errors, 'note' => 'Çift gönderim jetonu + kilit, ödev doğrulaması, öğretmen şube kapsamı, temiz kurulum yetkileri, GET DDL kaldırma, mesaj alıcı kapsamı, jeton özeti, CSRF dizi, bildirim bağlantısı, rol kimliği, bursluluk IP sınırı denetlendi'];
});

$runSection(54, 'Bursluluk Menüsü, Tek Şablon & Kesin Kayda Aktar = Yeni Öğrenci Penceresi (v66)', function (): array {
    $errors = [];
    $src = static fn(string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    if (!class_exists('BurslulukController', false)) {
        require_once APP_ROOT . '/app/panel/controllers/BurslulukController.php';
    }

    // Menü: «Bursluluk Özet» her rolde bursluluk bölümünün en altında, «Sınıf Adı Düzenle» menüde yok
    $nav = $src('config/navigation.php');
    if (str_contains($nav, "'Sınıf Adı Düzenle'")) {
        $errors[] = 'Sınıf Adı Düzenle menüde olmamalı (Excel Yükle sayfasından açılır).';
    }
    if (preg_match_all('/\[[^\[\]]*\/panel\/bursluluk[^\[\]]*\]/u', $nav, $m, PREG_OFFSET_CAPTURE)) {
        $groups = [];
        $prevEnd = -1;
        foreach ($m[0] as [$txt, $off]) {
            $between = $prevEnd >= 0 ? substr($nav, $prevEnd, $off - $prevEnd) : '';
            if ($prevEnd < 0 || trim(str_replace([',', "\n", "\r", ' '], '', $between)) !== '') {
                $groups[] = [];
            }
            $groups[count($groups) - 1][] = $txt;
            $prevEnd = $off + strlen($txt);
        }
        $groups = array_values(array_filter($groups, static fn(array $g): bool => count($g) > 1)); // alt bar tek kısayolları hariç
        if (count($groups) < 4) {
            $errors[] = 'Bursluluk menü grupları bulunamadı.';
        }
        foreach ($groups as $i => $g) {
            $last = end($g);
            if (!str_contains($last, "'Bursluluk Özet'")) {
                $errors[] = 'Bursluluk menü grubu #' . ($i + 1) . ' «Bursluluk Özet» ile bitmeli.';
            }
            foreach ($g as $line) {
                if (str_contains($line, "'Öğrenci Listesi'") && str_contains($line, "'perm'") && !str_contains($line, "'bursluluk_update'")) {
                    $errors[] = 'Bursluluk «Öğrenci Listesi» menüde yalnız bursluluk_update ile görünmeli.';
                }
            }
        }
    } else {
        $errors[] = 'navigation.php bursluluk menüsü okunamadı.';
    }

    // Excel Yükle: tek «Şablonu indir» düğmesi, sınıf başına sayfa; Sınıf Adı Düzenle bağlantısı
    $imp = $src('app/panel/views/bursluluk/import.php');
    if (substr_count($imp, '/panel/bursluluk/sablon-indir') !== 1 || !str_contains($imp, 'Şablonu indir')) {
        $errors[] = 'Excel Yükle sayfasında tek «Şablonu indir» düğmesi olmalı.';
    }
    if (!str_contains($imp, '/panel/bursluluk/sinif-duzenle')) {
        $errors[] = 'Excel Yükle sayfası Sınıf Adı Düzenle ekranına bağlanmalı.';
    }
    $ctl = $src('app/panel/controllers/BurslulukController.php');
    if (!str_contains($ctl, 'TEMPLATE_SHEET_ORDER') || !str_contains($ctl, 'buildTemplateXlsx')) {
        $errors[] = 'Şablon tüm sınıfları ayrı sayfa olarak üretmeli (TEMPLATE_SHEET_ORDER).';
    }

    // Kesin Kayda Aktar: Yeni Öğrenci penceresi + StudentController kayıt yolu
    $form = $src('app/panel/views/bursluluk/convert_form.php');
    if (!str_contains($form, "students/_new_student_window.php") || !str_contains($form, 'kesin-kayit')) {
        $errors[] = 'convert_form.php Yeni Öğrenci penceresini (_new_student_window.php) kullanmalı.';
    }
    $idx = $src('app/panel/views/students/index.php');
    if (!str_contains($idx, "_new_student_window.php")) {
        $errors[] = 'students/index.php yeni öğrenci penceresini ortak parçadan almalı.';
    }
    $win = $src('app/panel/views/students/_new_student_window.php');
    if (!str_contains($win, 'function renewSubmitId') || !str_contains($win, 'data-err-for')) {
        $errors[] = 'Yeni öğrenci penceresi hatalı gönderimden sonra _submit_id yenilemeli ve alan hatalarını göstermeli.';
    }
    if (!preg_match('/function convertSubmit\(.*?CSRF::verifyOrFail\(\);\s*SubmitGuard::once\(\);/s', $ctl)) {
        $errors[] = 'convertSubmit CSRF + SubmitGuard::once() kullanmalı.';
    }
    if (!str_contains($ctl, '->storeFromBursluluk(') || !str_contains($ctl, "'/finans'")) {
        $errors[] = 'convertSubmit StudentController::storeFromBursluluk ile kaydedip Finans sekmesine gitmeli.';
    }
    $conv = '';
    if (preg_match('/function convertForm\(.*?(?=\n    \/\/ =+\n|\n}\s*$)/s', $ctl, $cm)) {
        $conv = $cm[0];
    }
    foreach (['generateTempPassword', 'password_hash(', 'INSERT INTO contracts', 'INSERT INTO installments', 'son 4 hane'] as $bad) {
        if ($conv !== '' && str_contains($conv, $bad)) {
            $errors[] = "Kesin Kayda Aktar artık «{$bad}» kullanmamalı (görünür şifre / eski sözleşme yok).";
        }
    }
    $stu = $src('app/panel/controllers/StudentController.php');
    if (!str_contains($stu, 'public function storeFromBursluluk(') || !str_contains($stu, 'private function createStudentFromPost(')) {
        $errors[] = 'StudentController ortak createStudentFromPost + storeFromBursluluk içermeli.';
    }

    // Okul sınıfı = yeni dönem sınıfı; ücret talep türüne göre
    $grades = ['8.SINIF' => '9. Sınıf', '9.SINIF' => '10. Sınıf', '10.SINIF' => '11. Sınıf', '11SAY' => '12. Sınıf', '11TM' => '12. Sınıf', '' => ''];
    foreach ($grades as $in => $want) {
        $got = BurslulukController::nextSchoolGrade($in);
        if ($got !== $want) {
            $errors[] = "nextSchoolGrade('{$in}') {$want} olmalı, {$got} döndü.";
        }
    }
    $s = ['ucret_hepsi' => 60000, 'ucret_kis' => 45000, 'yaz_ucreti' => 15000, 'yayin_ucreti' => 3000, 'kayit_ucreti' => 0, 'kayit_turu' => ''];
    $fees = ['YAZ+KIŞ' => 60000.0, 'SADECE KIŞ' => 45000.0, 'SADECE YAZ' => 15000.0, 'SADECE YAYIN' => 3000.0, 'SADECE DENEME' => 0.0];
    foreach ($fees as $tur => $want) {
        $got = BurslulukController::kesinKayitUcreti($s, $tur);
        if (abs($got - $want) > 0.001) {
            $errors[] = "kesinKayitUcreti({$tur}) {$want} olmalı, {$got} döndü.";
        }
    }
    if (abs(BurslulukController::kesinKayitUcreti(['kayit_ucreti' => 50000, 'kayit_turu' => 'YAZ+KIŞ', 'ucret_hepsi' => 60000], 'YAZ+KIŞ') - 50000.0) > 0.001) {
        $errors[] = 'Kayıtlı kayıt ücreti aynı kayıt türünde öncelikli olmalı.';
    }

    // Finans: ?ucret= yalnız kutuyu doldurur
    $fin = $src('app/panel/views/students/_finance_v2.php');
    if (!str_contains($fin, "\$_GET['ucret']") || !str_contains($fin, 'ctype_digit(')) {
        $errors[] = '_finance_v2.php önerilen ücreti (?ucret=) yalnız rakamsa kutuya yazmalı.';
    }

    return ['errors' => $errors, 'note' => 'Bursluluk menü sırası, tek şablon, Kesin Kayda Aktar → Yeni Öğrenci penceresi, yeni dönem sınıfı, ücret eşlemesi ve Finans ücret önerisi denetlendi'];
});

// =========================================================================
// 55. EXCEL EŞLEŞTİR: SÜTUN KAYMASI, VELİLER, OKUL SINIFI & DOĞUM TARİHİ (v67)
// =========================================================================
$runSection(55, 'Excel Eşleştir: Sütun Kayması, Veliler, Okul Sınıfı & Doğum Tarihi (v67)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/TrUpper.php';
    require_once APP_ROOT . '/core/Phone.php';
    require_once APP_ROOT . '/core/StudentExcel.php';
    require_once APP_ROOT . '/core/XlsxHelper.php';

    // Okul sınıfı: «12», «12.SINIF», «10. sınıf» → formdaki seçenek
    foreach (['12' => '12. Sınıf', '12.SINIF' => '12. Sınıf', '10. sınıf' => '10. Sınıf', '5' => '5. Sınıf', 'MEZUN' => 'Mezun', '' => ''] as $in => $want) {
        if (StudentExcel::schoolGrade((string) $in) !== $want) {
            $errors[] = "schoolGrade('{$in}') «{$want}» olmalı, «" . StudentExcel::schoolGrade((string) $in) . '» döndü.';
        }
    }
    // Doğum tarihi: Excel seri no, 30.11.2001, 2001-11-30; okunamayan null
    foreach (['37225' => '2001-11-30', '30.11.2001' => '2001-11-30', '30/11/2001' => '2001-11-30', '2001-11-30' => '2001-11-30', '' => ''] as $in => $want) {
        if (StudentExcel::birthDate((string) $in) !== $want) {
            $errors[] = "birthDate('{$in}') {$want} olmalı.";
        }
    }
    foreach (['2001', '31.02.2001', 'abc'] as $bad) {
        if (StudentExcel::birthDate($bad) !== null) {
            $errors[] = "birthDate('{$bad}') okunamaz sayılmalı (null).";
        }
    }
    foreach (['Anne' => 'anne', 'BABA' => 'baba', '1. Derece' => '1derece', 'Kardeş' => 'kardes', 'DAYI' => 'diger', '' => ''] as $in => $want) {
        if (StudentExcel::relationship((string) $in) !== $want) {
            $errors[] = "relationship('{$in}') {$want} olmalı.";
        }
    }
    $col = ['veli1_phone' => 0, 'veli1_first' => 1, 'veli1_last' => 2, 'veli1_rel' => 3,
            'veli2_phone' => 4, 'veli2_first' => 5, 'veli2_last' => 6, 'veli2_rel' => 7,
            'veli3_phone' => 9999, 'veli3_first' => 9999, 'veli3_last' => 9999, 'veli3_rel' => 9999];
    $g = StudentExcel::guardiansFromRow(['0532 111 22 33', 'ayşe', 'yılmaz', 'Anne', '123', '', '', ''], $col);
    if (count($g) !== 2 || $g[0]['phone'] !== '5321112233' || $g[0]['first'] !== 'AYŞE' || !$g[0]['phone_ok'] || $g[1]['phone_ok']) {
        $errors[] = 'guardiansFromRow veli telefonunu 10 rakama, adı BÜYÜK HARFE çevirmeli; geçersiz telefonu işaretlemeli.';
    }

    // XlsxHelper: SpreadsheetML (Excel 2003 XML) boş hücreyi atlayıp ss:Index ile sonrakine geçer
    $tmp = sys_get_temp_dir() . '/bt_xlsx_test_' . getmypid();
    @mkdir($tmp);
    $xml = '<?xml version="1.0"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="S"><Table>'
         . '<Row><Cell><Data ss:Type="String">TC</Data></Cell><Cell><Data ss:Type="String">Ad</Data></Cell><Cell><Data ss:Type="String">Doğum</Data></Cell><Cell><Data ss:Type="String">Tel</Data></Cell></Row>'
         . '<Row><Cell><Data ss:Type="String">12345678901</Data></Cell><Cell ss:Index="4"><Data ss:Type="String">5321234567</Data></Cell></Row>'
         . '<Row ss:Index="4"><Cell ss:MergeAcross="1"><Data ss:Type="String">X</Data></Cell><Cell><Data ss:Type="String">Y</Data></Cell></Row>'
         . '</Table></Worksheet></Workbook>';
    file_put_contents($tmp . '/phpSML', $xml); // yüklenen dosya gibi uzantısız
    try {
        $r = XlsxHelper::read($tmp . '/phpSML', 100);
        if (($r[1][3] ?? null) !== '5321234567' || ($r[1][1] ?? 'x') !== '') {
            $errors[] = 'SpreadsheetML: ss:Index ile atlanan hücreler boş kalmalı, değer kendi sütununa yazılmalı (sütun kayması).';
        }
        if (($r[3][2] ?? null) !== 'Y') {
            $errors[] = 'SpreadsheetML: Row ss:Index ve MergeAcross sütunları kaydırmamalı.';
        }
    } catch (\Throwable $e) {
        $errors[] = 'SpreadsheetML okunamadı: ' . $e->getMessage();
    }

    // .xlsx: paylaşılan metin (zengin metin), satır içi metin, r'siz hücre, uzantısız geçici dosya
    if (class_exists('ZipArchive')) {
        $z = new ZipArchive();
        $zf = $tmp . '/t.zip';
        @unlink($zf);
        if ($z->open($zf, ZipArchive::CREATE) === true) {
            $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
            $z->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="A" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
            $z->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><r><t>TC </t></r><r><t>Kimlik</t></r></si><si><t>Ad</t></si></sst>');
            $z->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
                . '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row>'
                . '<row r="2"><c r="A2" t="inlineStr"><is><t>12345678901</t></is></c><c r="C2"><v>37225</v></c></row>'
                . '</sheetData></worksheet>');
            $z->close();
            copy($zf, $tmp . '/phpXLSX');
            try {
                $r = XlsxHelper::read($tmp . '/phpXLSX', 100);
                if (($r[0][0] ?? '') !== 'TC Kimlik' || ($r[0][1] ?? '') !== 'Ad') {
                    $errors[] = '.xlsx paylaşılan metinler (sharedStrings, zengin metin) okunmalı: ' . json_encode($r[0] ?? null, JSON_UNESCAPED_UNICODE);
                }
                if (($r[1][0] ?? '') !== '12345678901' || ($r[1][2] ?? '') !== '37225' || ($r[1][1] ?? 'x') !== '') {
                    $errors[] = '.xlsx satır içi metin ve hücre konumu (r) doğru okunmalı.';
                }
            } catch (\Throwable $e) {
                $errors[] = '.xlsx (uzantısız geçici dosya) okunamadı: ' . $e->getMessage();
            }
        }
    }
    file_put_contents($tmp . '/phpCSV', "TC;Ad\n12345678901;ALİ\n");
    try {
        $r = XlsxHelper::read($tmp . '/phpCSV', 100);
        if (($r[1][1] ?? '') !== 'ALİ') $errors[] = 'Uzantısız CSV içerikten tanınıp okunmalı.';
    } catch (\Throwable $e) {
        $errors[] = 'Uzantısız CSV okunamadı: ' . $e->getMessage();
    }
    foreach (glob($tmp . '/*') ?: [] as $f) @unlink($f);
    @rmdir($tmp);
    if (str_contains((string) file_get_contents(APP_ROOT . '/core/XlsxHelper.php'), 'LIBXML_NOENT')) {
        $errors[] = 'XlsxHelper LIBXML_NOENT kullanmamalı (dış varlık genişletme).';
    }

    // Denetleyici: önizleme/uygulama yeni yardımcıları ve velileri kullanmalı
    $ctl = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/StudentController.php');
    $apply = preg_match('/public function excelSyncApply\(.*?(?=\n    private const SYNC_FIELDS)/s', $ctl, $m) ? $m[0] : '';
    foreach (['StudentExcel::birthDate(', 'StudentExcel::schoolGrade(', 'syncGuardianFromExcel(', "last_name=COALESCE(NULLIF(?,''),last_name)"] as $need) {
        if (!str_contains($apply, $need)) $errors[] = "excelSyncApply «{$need}» kullanmalı.";
    }
    // Kullanıcı kararı: sistemde olmayan şube açılmaz, şube ataması atlanır
    if (str_contains($apply, 'resolveClassId(') || !str_contains($apply, 'findClassId(')) {
        $errors[] = 'excelSyncApply yeni şube AÇMAMALI: resolveClassId yerine findClassId kullanmalı (olmayan şube atlanır).';
    }
    $prev = preg_match('/public function excelSyncPreview\(.*?(?=\n    public function excelSyncApply)/s', $ctl, $m) ? $m[0] : '';
    foreach (["'skipped'", "'warnings'", "'missing_cols'", 'StudentExcel::guardiansFromRow(', 'findClassId('] as $need) {
        if (!str_contains($prev, $need)) $errors[] = "excelSyncPreview «{$need}» içermeli (atlanan satırlar / uyarılar / veliler).";
    }
    $view = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/excel_sync.php');
    if (str_contains($view, 'Kurum No') || str_contains($view, 'text-transform:uppercase') || !str_contains($view, 'renderNotices')) {
        $errors[] = 'excel_sync.php: «Kurum No» yazmamalı, CSS büyük harf kullanmamalı, atlanan satırları göstermeli.';
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/panel/index.php'), "/core/StudentExcel.php'")) {
        $errors[] = 'panel/index.php StudentExcel.php dosyasını yüklemeli.';
    }

    return ['errors' => $errors, 'note' => 'Okul sınıfı, doğum tarihi, yakınlık, veli satırları, SpreadsheetML ss:Index, .xlsx paylaşılan metin, uzantısız dosya ve Excel Eşleştir önizleme/uygulama denetlendi'];
});

// =========================================================================
// 56. VERİTABANI YEDEKLEME & GÜNLÜK İNDİRME PENCERESİ (v67)
// =========================================================================
$runSection(56, 'Veritabanı yedekleme & günlük indirme penceresi (v67)', function (): array {
    $errors = [];
    $src = static fn(string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);

    if (DbBackup::KEEP_DAYS !== 15 || DbBackup::AUTO_HOUR !== 17 || DbBackup::MAX_POSTPONE !== 2 || DbBackup::POSTPONE_MIN !== 30) {
        $errors[] = 'Yedek sabitleri: 15 gün, 17:00, günde 2 erteleme, 30 dk olmalı.';
    }
    $roles = DbBackup::WINDOW_ROLES;
    sort($roles);
    if ($roles !== ['admin', 'kurucu', 'muhasebe', 'yonetici']) {
        $errors[] = 'Pencere rolleri yalnız admin, yönetici, muhasebe, kurucu olmalı (rehberlik yok).';
    }
    if (DbBackup::FOLDER_NAME !== 'BilgeTercihYedek' || !str_contains(DbBackup::FOLDER_HINT, 'BilgeTercihYedek')) {
        $errors[] = 'Sabit klasör adı BilgeTercihYedek olmalı.';
    }

    // Şifre kuralı
    if (DbBackup::passwordProblem('kisa1') === null || DbBackup::passwordProblem('sadeceharf') === null
        || DbBackup::passwordProblem('12345678') === null || DbBackup::passwordProblem('Tatbikat2026') !== null) {
        $errors[] = 'passwordProblem: en az 8 karakter, harf + rakam kuralı tutmuyor.';
    }

    // Dosya adı güvenliği
    foreach (['../etc/passwd', 'bilgetercih-main-2026-12-21-1700.zip/../x', 'x.zip', 'bilgetercih-baska-2026-12-21-1700.zip'] as $bad) {
        if (DbBackup::validFileName($bad)) {
            $errors[] = "validFileName kötü adı kabul etti: {$bad}";
        }
    }
    foreach (['bilgetercih-main-2026-12-21-1700.zip', 'bilgetercih-bursluluk-2026-12-21-1705-2.zip', 'bilgetercih-main-2026-12-21-1700.sql.gz'] as $good) {
        if (!DbBackup::validFileName($good)) {
            $errors[] = "validFileName geçerli adı reddetti: {$good}";
        }
    }
    $ts = mktime(17, 0, 0, 12, 21, 2026);
    $nm = DbBackup::newFileName('main', 'zip', $ts);
    if (!DbBackup::validFileName($nm) || !str_starts_with($nm, 'bilgetercih-main-2026-12-21-1700')) {
        $errors[] = "newFileName beklenen biçimde değil: {$nm}";
    }

    // Saat sınırı ve test saati
    if (DbBackup::afterAutoHour(mktime(16, 59, 0, 12, 21, 2026)) || !DbBackup::afterAutoHour($ts)) {
        $errors[] = 'afterAutoHour 16:59 hayır, 17:00 evet olmalı.';
    }
    DbBackup::$nowOverride = $ts;
    $okInt = DbBackup::now() === $ts && DbBackup::today() === '2026-12-21';
    DbBackup::$nowOverride = '2026-12-21 16:30:00';
    $okStr = !DbBackup::afterAutoHour();
    DbBackup::$nowOverride = null;
    if (!$okInt || !$okStr) {
        $errors[] = 'DbBackup::$nowOverride sayı ve tarih metniyle çalışmalı.';
    }
    if (DbBackup::autoStart('2026-12-21') !== '2026-12-21 17:00:00') {
        $errors[] = 'autoStart 17:00:00 döndürmeli.';
    }

    $core = $src('core/DbBackup.php');
    if (substr_count($core, 'self::password($db)') !== 2) {
        $errors[] = 'Yedek şifresi yalnız create() ve hasPassword() içinde okunmalı.';
    }
    foreach (["'sürüyor'", 'GET_LOCK', 'information_schema', 'self::FOOTER', 'WebPush::queue', 'desktopSession()'] as $needle) {
        if (!str_contains($core, $needle)) {
            $errors[] = "core/DbBackup.php beklenen parçayı içermiyor: {$needle}";
        }
    }

    // Rotalar
    $routes = $src('config/routes.php');
    foreach (['/panel/yedek/pencere/hazirla', '/panel/yedek/pencere/ertele', '/panel/yedek/pencere/{id}/dosya', '/panel/yedek/pencere/{id}/tamam', '/panel/yedek/oto', '/panel/super-admin/yedek/sifre', '/panel/super-admin/yedek/al'] as $r) {
        if (!str_contains($routes, "'" . $r . "'")) {
            $errors[] = "Rota eksik: {$r}";
        }
    }
    if (preg_match("~'/panel/yedek/[^']+',\s*'[^']+',\s*\[[^\]]*rehberlik~", $routes)) {
        $errors[] = 'Yedek penceresi rotaları rehberliğe açık olmamalı.';
    }

    // Denetleyici: indirme doğrulaması ve eski denetim kaydı uyumu
    $bc = $src('app/panel/controllers/BackupController.php');
    if (!str_contains($bc, 'hash_equals(') || !str_contains($bc, "'DB_BACKUP_DOWNLOAD'") || !str_contains($bc, 'CSRF::verifyOrFail')) {
        $errors[] = 'BackupController: SHA-256 hash_equals, CSRF ve DB_BACKUP_DOWNLOAD denetimi olmalı.';
    }

    // Pencere & betik: şifre yok, sayfaya bağlı
    $js = $src('assets/panel/js/backup-window.js');
    $part = $src('app/panel/views/layouts/_backup_window.php');
    foreach (['showDirectoryPicker', 'indexedDB', 'sha256', '/panel/yedek/pencere/'] as $needle) {
        if (!str_contains($js, $needle)) {
            $errors[] = "backup-window.js beklenen parçayı içermiyor: {$needle}";
        }
    }
    if (preg_match('/password|sifre|şifre/i', preg_replace('~/\*.*?\*/|//[^\n]*~s', '', $js))) {
        $errors[] = 'backup-window.js içinde şifre geçmemeli.';
    }
    if (str_contains($part, 'password(')) {
        $errors[] = '_backup_window.php yedek şifresini okumamalı.';
    }
    if (!str_contains($src('app/panel/views/layouts/main.php'), '_backup_window.php')) {
        $errors[] = 'layouts/main.php pencereyi içermeli.';
    }
    if (!str_contains($src('panel/index.php'), "core/DbBackup.php")) {
        $errors[] = 'panel/index.php core/DbBackup.php dosyasını yüklemeli.';
    }

    // Cron yalnız CLI
    $cron = $src('scripts/db_backup_cron.php');
    if (!str_contains($cron, "PHP_SAPI !== 'cli'") || !str_contains($cron, "runAuto(") ) {
        $errors[] = 'scripts/db_backup_cron.php yalnız CLI çalışmalı ve runAuto çağırmalı.';
    }

    // Migrasyon kartı
    if (!str_contains($src('app/panel/controllers/SuperAdminController.php'), "'db_backup'")) {
        $errors[] = "SuperAdminController migrasyon kartı 'db_backup' eksik.";
    }

    return ['errors' => $errors, 'note' => 'Yedek sabitleri, şifre kuralı, dosya adı güvenliği, 17:00 sınırı, rotalar, SHA-256 doğrulaması, pencere betiği ve CLI cron denetlendi'];
});

// =========================================================================
// 57. ÖĞRENCİ KAYIT SÖZLEŞMESİ ÇIKTISI (v68)
// =========================================================================
$runSection(57, 'Öğrenci Kayıt Sözleşmesi çıktısı & Kaynak Bedeli (v68–v69, v76)', function (): array {
    $errors = [];
    $src = static fn(string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    require_once APP_ROOT . '/core/helpers.php';
    require_once APP_ROOT . '/core/Phone.php';
    require_once APP_ROOT . '/core/StudentContract.php';

    // Dönem işareti Kurs Tipi'nden (kullanıcı kararı)
    $cases = [
        'YAZ+KIŞ' => [true, true], 'SADECE YAZ' => [true, false], 'SADECE KIŞ' => [false, true],
        'kış dönemi' => [false, true], 'YAZ / KIS' => [true, true], 'YKS' => [false, false],
        'YAZILI HAZIRLIK' => [false, false], 'KISA DÖNEM' => [false, false], '' => [false, false],
    ];
    foreach ($cases as $in => [$y, $k]) {
        $m = StudentContract::seasonMarks($in);
        if ($m['yaz'] !== $y || $m['kis'] !== $k) {
            $errors[] = "Kurs Tipi «{$in}» YAZ/KIŞ işareti yanlış.";
        }
    }

    // Veli TC denetimi: boş geçerli, 11 rakam (öğrenci TC kuralıyla aynı)
    if (StudentContract::tcProblem('') !== null || StudentContract::tcProblem('12345678901') !== null
        || StudentContract::tcProblem('1234') === null
        || StudentContract::tcProblem('1234567890a') === null) {
        $errors[] = 'Veli TC denetimi (tcProblem) hatalı.';
    }
    if (StudentContract::dateText('0000-00-00') !== '' || StudentContract::dateText('2026-09-03 14:22:00') !== '03.09.2026' || StudentContract::dateText(null) !== '') {
        $errors[] = 'dateText geçersiz tarihi boş bırakmalı, geçerliyi GG.AA.YYYY yazmalı.';
    }
    if (preg_match('/function guardianTcErrors.*?array_slice\(\$phones, 0, 3\)/s', $src('app/panel/controllers/StudentController.php')) !== 1) {
        $errors[] = 'guardianTcErrors, handleGuardians ile aynı sırayla (ilk 3 telefonlu kart) denetlemeli.';
    }
    if (StudentContract::gradeText('11') !== '11. Sınıf' || StudentContract::gradeText('Mezun') !== 'Mezun') {
        $errors[] = 'gradeText «11» → «11. Sınıf» yapmalı.';
    }

    // Anne/Baba adı: profil önce, yoksa yakınlığı uyan veli
    $pn = StudentContract::parentNames(['anne_adi' => '', 'baba_adi' => 'ALİ VELİ'], [
        ['first_name' => 'AYŞE', 'last_name' => 'KAYA', 'relationship' => 'anne'],
        ['first_name' => 'HASAN', 'last_name' => 'KAYA', 'relationship' => 'baba'],
    ]);
    if ($pn !== ['anne' => 'AYŞE KAYA', 'baba' => 'ALİ VELİ']) {
        $errors[] = 'parentNames: profildeki ad önce, boşsa velinin adı kullanılmalı.';
    }

    // Taksit sayısı: peşinat ve iptal satırı sayılmaz; plan yoksa boş
    $rows = [['kind' => 'pesinat', 'status' => 'paid'], ['kind' => 'taksit', 'status' => 'pending'],
             ['kind' => 'taksit', 'status' => 'cancelled'], ['kind' => 'taksit', 'status' => 'paid']];
    if (StudentContract::installmentCount($rows) !== 2 || StudentContract::installmentCount([]) !== null) {
        $errors[] = 'installmentCount peşinatı ve iptal satırları saymamalı.';
    }

    // Tam veri
    $d = StudentContract::data(
        ['tc_no' => '', 'first_name' => 'ŞEYMA', 'last_name' => 'KAYA', 'birth_date' => '2009-04-17', 'phone' => '5321234567',
         'school_grade' => '11', 'department_field' => 'SAYISAL', 'course_type' => 'YAZ+KIŞ', 'address' => 'YENİ MAH. 5 SK.',
         'city' => 'ANTALYA', 'district' => 'MANAVGAT', 'created_at' => '2026-06-01 10:00:00'],
        [['first_name' => 'AYŞE', 'last_name' => 'KAYA', 'phone' => '5339876543', 'tc_no' => '', 'relationship' => 'anne'],
         ['first_name' => 'HASAN', 'last_name' => 'KAYA', 'phone' => '5441112233', 'tc_no' => '', 'relationship' => 'baba']],
        ['agreed_amount' => 45000, 'created_at' => '2026-09-03 14:22:00'],
        $rows, '2026-2027', ['name' => '', 'address' => '', 'phone' => '']
    );
    if ($d['fee']['kaynak'] !== '' || $d['fee']['kurs'] !== $d['fee']['total'] || $d['fee']['kurs'] !== FinanceV2::money(45000)) {
        $errors[] = 'Kaynak yokken Kurs Ücreti = Toplam Tutar = Ücret olmalı.';
    }

    // v69: Ücret = Kaynak + Kurs; kayıtlı değer > bursluluk YAYIN Ücreti; Ücret'i aşan kaynak uygulanmaz
    $k = StudentContract::kaynakSplit(45000.0, null, 5000.0);
    if ($k['value'] !== 5000.0 || $k['source'] !== 'bursluluk' || $k['kurs'] !== 40000.0 || $k['total'] !== 45000.0) {
        $errors[] = 'kaynakSplit: bursluluk YAYIN Ücreti önerisi Kurs = Ücret − Kaynak yapmalı.';
    }
    $k = StudentContract::kaynakSplit(45000.0, '3000.00', 5000.0);
    if ($k['value'] !== 3000.0 || $k['source'] !== 'kayit' || $k['kurs'] !== 42000.0) {
        $errors[] = 'kaynakSplit: kayıtlı Kaynak Bedeli bursluluk önerisinden önce gelmeli.';
    }
    $k = StudentContract::kaynakSplit(45000.0, '0.00', 5000.0);
    if ($k['value'] !== 0.0 || $k['kurs'] !== 45000.0) {
        $errors[] = 'kaynakSplit: kayıtlı 0 bursluluk önerisini ezmeli.';
    }
    $k = StudentContract::kaynakSplit(4000.0, null, 5000.0);
    if ($k['value'] !== null || $k['problem'] === '' || $k['kurs'] !== 4000.0) {
        $errors[] = 'kaynakSplit: Ücret\'i aşan kaynak uygulanmamalı.';
    }
    $dk = StudentContract::data(['tc_no' => '12345678901'], [['tc_no' => '98765432109', 'relationship' => 'anne', 'phone' => '5339876543']],
        ['agreed_amount' => 45000, 'kaynak_bedeli' => '5000.00', 'created_at' => '2026-09-03'], [], null, [], 7000.0);
    if ($dk['fee']['kaynak'] !== FinanceV2::money(5000) || $dk['fee']['kurs'] !== FinanceV2::money(40000) || $dk['fee']['total'] !== FinanceV2::money(45000)) {
        $errors[] = 'Sözleşme: Kaynak 5.000, Kurs 40.000, Toplam 45.000 olmalı.';
    }
    // v69: imzalı evrak, TC maskesiz
    if ($dk['student']['tc'] !== '12345678901' || $dk['guardian']['tc'] !== '98765432109' || $dk['guardian']['phone'] !== Phone::display('5339876543')) {
        $errors[] = 'Sözleşmede TC ve telefon maskesiz olmalı.';
    }
    if ($d['fee']['installments'] !== '2') {
        $errors[] = 'Sözleşmede taksit sayısı satırlardan gelmeli.';
    }
    if ($d['date'] !== '01.06.2026') {
        $errors[] = 'Tarih, öğrencinin sisteme ilk kaydedildiği gün olmalı (v76).';
    }
    $dd = StudentContract::data([], [], ['agreed_amount' => 1000, 'created_at' => '2026-09-03 14:22:00'], [], null, []);
    if ($dd['date'] !== '03.09.2026') {
        $errors[] = 'Öğrenci kayıt günü okunamazsa Tarih sözleşme günü olmalı.';
    }
    if ($d['guardian']['phone'] !== Phone::display('5339876543') || !str_starts_with($d['guardian']['phone2'], Phone::display('5441112233'))) {
        $errors[] = 'Veli Telefon = öncelikli veli, Veli Telefon 2 = 2. veli olmalı.';
    }
    if ($d['student']['grade'] !== '11. Sınıf / SAYISAL' || $d['guardian']['address'] !== 'YENİ MAH. 5 SK. MANAVGAT / ANTALYA') {
        $errors[] = 'Sınıfı / Alan ya da adres biçimi yanlış.';
    }
    if ($d['institution']['address'] !== StudentContract::PAPER_ADDRESS || $d['institution']['line1'] !== 'BİLGE TERCİH'
        || $d['institution']['line2'] !== 'EĞİTİM KURUMU') {
        $errors[] = 'Kurum başlığı: ayar boşsa kâğıttaki adres; ad «BİLGE TERCİH» / «EĞİTİM KURUMU».';
    }
    $miss = StudentContract::missing($d);
    if (!in_array('TC No', $miss, true) || !in_array('Veli TC No', $miss, true) || in_array('Kurs Ücreti', $miss, true)) {
        $errors[] = 'missing() eksik alanları doğru listelemeli.';
    }
    $empty = StudentContract::data([], [], null, [], null, []);
    if ($empty['fee']['kurs'] !== '' || $empty['date'] !== '' || $empty['season']['yaz']) {
        $errors[] = 'Verisiz öğrencide alanlar boş kalmalı.';
    }

    // Rota, yetki, PIN, denetim
    if (!str_contains($src('config/routes.php'), "'/panel/ogrenci/{id}/sozlesme/yazdir', 'StudentController@contractPrint', ['auth', 'role:admin,yonetici,muhasebe,kurucu']")) {
        $errors[] = 'Sözleşme çıktısı rotası eksik ya da rolleri yanlış.';
    }
    if (!str_contains($src('config/routes.php'), "'/panel/ogrenci/{id}/sozlesme/kaynak', 'StudentController@saveKaynak', ['auth', 'role:admin,yonetici,muhasebe']")) {
        $errors[] = 'Kaynak Bedeli kayıt rotası eksik ya da rolleri yanlış.';
    }
    if (!preg_match('/function saveKaynak.*?CSRF::verifyOrFail\(\).*?kapali.*?> \$fee.*?AUDIT_KAYNAK/s', $src('app/panel/controllers/StudentController.php'))) {
        $errors[] = 'saveKaynak: CSRF, kapalı kayıt, Ücret üst sınırı ve denetim olmalı.';
    }
    foreach (['/panel/ogrenci/12/sozlesme', '/panel/ogrenci/12/sozlesme/yazdir', '/panel/ogrenci/12/sozlesme/kaynak'] as $fp) {
        if (!PinLock::isFinancePath($fp)) {
            $errors[] = "Sözleşme yolu finans PIN'i ile korunmalı: {$fp}";
        }
    }
    if (!PinLock::isFinancePath('/panel/ogrenci/12/sozlesme/yazdir')) {
        $errors[] = 'Sözleşme çıktısı finans PIN\'i ile korunmalı.';
    }
    $sc = $src('app/panel/controllers/StudentController.php');
    if (!preg_match('/function contractPrint.*?requirePermission\(\'finance_read\'\).*?AuditService::log\(StudentContract::AUDIT_PRINT.*?print\/student_contract/s', $sc)) {
        $errors[] = 'contractPrint finance_read istemeli, denetime yazmalı ve print/student_contract çizmeli.';
    }
    if (!str_contains($sc, 'guardianTcErrors(') || !str_contains($sc, "'veli_tc_no'") || !str_contains($sc, 'StudentContract::PROFILE_COLUMNS')) {
        $errors[] = 'StudentController veli TC ve Anne/Baba Adı alanlarını kaydetmeli.';
    }

    // Görünümler
    $tab = $src('app/panel/views/students/_contract_v2.php');
    if (!str_contains($tab, '/sozlesme/kaynak') || !str_contains($tab, 'name="kaynak_bedeli"') || !str_contains($tab, 'data-money="lira"')) {
        $errors[] = 'Sözleşme sekmesinde Kaynak Bedeli kutusu (tam lira) olmalı.';
    }
    if (str_contains($src('core/StudentContract.php'), 'tc_display(')) {
        $errors[] = 'Sözleşme TC\'yi maskelememeli (tc_display kullanılmamalı).';
    }
    if (!str_contains($src('core/StudentContract.php'), "'BURSLULUK_CONVERT'") || !str_contains($src('core/StudentContract.php'), 'yayin_ucreti')) {
        $errors[] = 'Kaynak Bedeli önerisi Kesin Kayda Aktar bağından bursluluk YAYIN Ücreti\'ni okumalı.';
    }
    if (!str_contains($tab, '/sozlesme/yazdir') || !str_contains($tab, '?otomatik=1') || str_contains($tab, 'sozlesme/yukle')) {
        $errors[] = 'Sözleşme sekmesi: Yazdır/Önizle olmalı, imzalı sözleşme yükleme kartı olmamalı.';
    }
    $pv = $src('app/panel/views/print/student_contract.php');
    foreach (['ÖĞRENCİ KAYIT SÖZLEŞMESİ', 'KAYNAK BEDELİ', 'TAKSİT SAYISI', 'VELİ TELEFON 2', '5580 Sayılı', '7 (yedi) maddeden', '@page { size: A4 portrait', 'window.print()'] as $needle) {
        if (!str_contains($pv, $needle)) {
            $errors[] = "Sözleşme çıktısında eksik: {$needle}";
        }
    }
    foreach (['app/panel/views/students/form.php', 'app/panel/views/students/_new_student_window.php'] as $f) {
        $v = $src($f);
        if (!str_contains($v, 'name="veli_tc_no[]"') || !str_contains($v, 'name="anne_adi"') || !str_contains($v, 'name="baba_adi"') || !str_contains($v, '$parentNamesReady')) {
            $errors[] = "{$f}: veli TC ve Anne/Baba Adı alanları olmalı (Anne/Baba yalnız kart çalışınca).";
        }
    }

    // Büyük harf, geçmiş, migrasyon, yükleme
    require_once APP_ROOT . '/core/TrUpper.php';
    if (!in_array('anne_adi', TrUpper::LINE_KEYS, true) || !isset(TrUpper::DB_TARGETS['student_profiles']['baba_adi'])) {
        $errors[] = 'Anne/Baba Adı TrUpper LINE_KEYS ve DB_TARGETS içinde olmalı.';
    }
    if (!str_contains($src('core/StudentHistory.php'), "'anne_adi'           => 'Anne Adı'")) {
        $errors[] = 'StudentHistory::FIELDS Anne Adı / Baba Adı içermeli.';
    }
    $sa = $src('app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'student_contract'") || !str_contains($sa, 'StudentContract::apply(')) {
        $errors[] = "Migrasyon Merkezi 'student_contract' kartını içermeli.";
    }
    if (!str_contains($src('panel/index.php'), "core/StudentContract.php")) {
        $errors[] = 'panel/index.php core/StudentContract.php dosyasını yüklemeli.';
    }

    return ['errors' => $errors, 'note' => 'Dönem (Kurs Tipi), veli TC, Anne/Baba adı, taksit sayısı, ücret alanları, tarih, rota/PIN/denetim, sekme ve A4 çıktı denetlendi'];
});

// =========================================================================
// 58. Bursluluk Kurum İçi Öğrenci Eşitleme (Önizleme + Onay) (v70–v71)
// =========================================================================
$runSection(58, 'Bursluluk Kurum İçi Öğrenci Eşitleme (v70–v71)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/BurslulukInternal.php';
    $src = static fn(string $rel): string => (string) file_get_contents(APP_ROOT . '/' . ltrim($rel, '/'));

    // 1) Sınıf ve 11. sınıf alan çözümleme (önce department_field, boşsa şube adı)
    $gradeCases = [
        ['8. Sınıf',  null,           '8-A',     '8.SINIF',  false],
        ['9. Sınıf',  '',             '9A',      '9.SINIF',  false],
        ['10',        null,           '10-B',    '10.SINIF', false],
        ['',          null,           '9-C',     '9.SINIF',  false],
        ['11. Sınıf', 'Sayısal',      '11-A',    '11SAY',    false],
        ['11. Sınıf', 'Eşit Ağırlık', '11SAY1',  '11TM',     false], // department_field şubeden öncelikli
        ['11. Sınıf', '',             '11SAY1',  '11SAY',    false],
        ['11. Sınıf', null,           '11-EA-2', '11TM',     false],
        ['11. Sınıf', null,           '11TM1',   '11TM',     false],
        ['11. Sınıf', 'Sözel',        '11-B',    '11TM',     false],
        ['11. Sınıf', '',             '11-A',    null,       false], // alan belirsiz → atlanır
        ['11. Sınıf', '',             '311',     '11SAY',    false], // 3xx şube kodu: orta 1 = sayısal
        ['11. Sınıf', null,           '322',     '11TM',     false], // 3xx şube kodu: orta 2 = eşit ağırlık
        ['11. Sınıf', '',             '331',     '11TM',     false], // 3xx şube kodu: orta 3 = sözel (11TM)
        ['11. Sınıf', 'Eşit Ağırlık', '311',     '11TM',     false], // department_field 3xx şube kodundan öncelikli
        ['11. Sınıf', '',             '311 EA',  '11TM',     false], // şube adındaki EA yazısı 3xx kodundan öncelikli
        ['11. Sınıf', '',             '341',     null,       false], // orta rakam 1/2/3 dışında → belirsiz (atlanır)
        ['9. Sınıf',  '',             '311',     '9.SINIF',  false], // okul sınıfı öncelikli, 9. sınıfta alan kullanılmaz
        ['10. Sınıf', '',             '322',     '10.SINIF', false], // okul sınıfı öncelikli, 10. sınıfta alan kullanılmaz
        ['',          null,           '903',     '9.SINIF',  false], // okul sınıfı boş + 9xx → 9.SINIF
        ['',          null,           '101',     '10.SINIF', false], // okul sınıfı boş + 10x → 10.SINIF
        ['',          null,           '311',     '11SAY',    false], // okul sınıfı boş + 311 → 11SAY
        ['',          null,           '312',     '11SAY',    false], // okul sınıfı boş + 312 → 11SAY
        ['',          '',             '322',     '11TM',     false], // okul sınıfı boş + 322 → 11TM
        ['',          null,           '331',     '11TM',     false], // okul sınıfı boş + 331 → 11TM
        ['',          null,           '541',     null,       false], // bilinmeyen 3 rakamlı kod → sınıf eksik (kapsam dışı değil)
        ['12. Sınıf', 'Sayısal',      '12SAY1',  null,       true],  // kapsam dışı
        ['Mezun',     null,           'MEZUN-1', null,       true],  // kapsam dışı
        ['7. Sınıf',  null,           '7-A',     null,       true],  // kapsam dışı
        ['',          null,           '',        null,       false], // sınıf eksik → atlanır
    ];
    foreach ($gradeCases as [$g, $d, $c, $wantSinif, $wantExcl]) {
        $res = BurslulukInternal::resolveSinifFromSystem($g, $d, $c);
        if ($res['sinif'] !== $wantSinif || $res['excluded'] !== $wantExcl) {
            $errors[] = "resolveSinifFromSystem({$g}, {$d}, {$c}) beklenen=(" . var_export($wantSinif, true) . "," . var_export($wantExcl, true) . ") gelen=(" . var_export($res['sinif'], true) . "," . var_export($res['excluded'], true) . ")";
        }
    }
    $empty541 = BurslulukInternal::resolveSinifFromSystem('', null, '541');
    if ($empty541['excluded'] !== false || $empty541['reason'] !== 'Sınıf bilgisi eksik.') {
        $errors[] = 'Okul sınıfı boş + 541 şube: "Sınıf bilgisi eksik." olarak atlanmalı, kapsam dışı sayılmamalı.';
    }

    // 2) Veli seçimi (öncelikli veli → diğer telefonlu veli → anne/baba fallback)
    $g1 = BurslulukInternal::pickGuardianFromSystem([
        ['first_name' => 'Ayşe', 'last_name' => 'Kaya', 'phone' => ''],
        ['first_name' => 'Ali',  'last_name' => 'Kaya', 'phone' => '0532 111 22 33'],
    ]);
    if ($g1['veli_ad_soyad'] !== 'Ali Kaya' || $g1['veli_telefon'] !== '5321112233') {
        $errors[] = 'pickGuardianFromSystem: ilk geçerli telefonlu veli seçilmeli.';
    }
    $g2 = BurslulukInternal::pickGuardianFromSystem([], ['anne_adi' => 'Fatma', 'anne_tlf' => '533 444 55 66']);
    if ($g2['veli_ad_soyad'] !== 'Fatma' || $g2['veli_telefon'] !== '5334445566') {
        $errors[] = 'pickGuardianFromSystem: veli yoksa anne_tlf fallback çalışmalı.';
    }

    // 3) buildSyncPlan (ekle, online→kurum, güncelle, güncel, kapsam dışı, atlanan; boş veri mevcut doluyu silmez; seans korunur)
    $systemRows = [
        // Yeni eklenecek (11SAY şube adından)
        [
            'user_id' => 1, 'first_name' => 'Zeynep', 'last_name' => 'Yılmaz', 'tc_no' => '10000000146',
            'phone' => '5321002030', 'school_grade' => '11. Sınıf', 'department_field' => '', 'class_name' => '11SAY1',
            'school_name' => 'Manavgat Anadolu Lisesi',
            'guardians' => [['first_name' => 'Mehmet', 'last_name' => 'Yılmaz', 'phone' => '5332003040']],
        ],
        // Online başvuru → kurum öğrencisine çevrilecek (seans korunur)
        [
            'user_id' => 2, 'first_name' => 'Ali', 'last_name' => 'Demir', 'tc_no' => '11111111110',
            'phone' => '', 'school_grade' => '9. Sınıf', 'department_field' => null, 'class_name' => '9-A',
            'school_name' => '',
            'guardians' => [['first_name' => 'Hasan', 'last_name' => 'Demir', 'phone' => '0535 777 88 99']],
        ],
        // Mevcut kurum öğrencisi güncellenecek (şube değişti, boş okul mevcut gerçek okulu silmemeli)
        [
            'user_id' => 3, 'first_name' => 'Deniz', 'last_name' => 'Çelik', 'tc_no' => '22222222220',
            'phone' => '5361112233', 'school_grade' => '10. Sınıf', 'department_field' => null, 'class_name' => '10-B',
            'school_name' => '',
            'guardians' => [],
        ],
        // Zaten güncel (0537... biçimindeki aynı telefon gereksiz güncelleme üretmemeli)
        [
            'user_id' => 4, 'first_name' => 'Ece', 'last_name' => 'Aydın', 'tc_no' => '33333333330',
            'phone' => '5371234567', 'school_grade' => '8. Sınıf', 'department_field' => null, 'class_name' => '8-A',
            'school_name' => 'Örnek Ortaokulu',
            'guardians' => [['first_name' => 'Selin', 'last_name' => 'Aydın', 'phone' => '5381234567']],
        ],
        // 12. sınıf → kapsam dışı
        [
            'user_id' => 5, 'first_name' => 'Kerem', 'last_name' => 'Şahin', 'tc_no' => '44444444440',
            'phone' => '5391112233', 'school_grade' => '12. Sınıf', 'department_field' => 'Sayısal', 'class_name' => '12SAY1',
            'school_name' => 'Lise', 'guardians' => [],
        ],
        // 11. sınıf alanı belirsiz → atlanan
        [
            'user_id' => 6, 'first_name' => 'Can', 'last_name' => 'Koç', 'tc_no' => '55555555550',
            'phone' => '5301112233', 'school_grade' => '11. Sınıf', 'department_field' => '', 'class_name' => '11-A',
            'school_name' => '', 'guardians' => [],
        ],
        // Tekrar eden TC → atlanan
        [
            'user_id' => 7, 'first_name' => 'Zeynep', 'last_name' => 'Tekrar', 'tc_no' => '10000000146',
            'phone' => '5321002030', 'school_grade' => '10. Sınıf', 'department_field' => '', 'class_name' => '10-A',
            'school_name' => '', 'guardians' => [],
        ],
    ];
    $existingByTc = [
        '11111111110' => [
            'id' => 102, 'tc_no' => '11111111110', 'ad_soyad' => 'ALİ DEMİR', 'sinif' => '9.SINIF', 'sube' => null,
            'okul_adi' => 'CUMHURİYET LİSESİ', 'ogrenci_telefon' => '', 'veli_ad_soyad' => 'HASAN DEMİR',
            'veli_telefon' => '5357778899', 'seans' => '1. Gün — Cumartesi 10:00 (1. Seans)', 'is_internal' => 0,
        ],
        '22222222220' => [
            'id' => 103, 'tc_no' => '22222222220', 'ad_soyad' => 'DENİZ ÇELİK', 'sinif' => '10.SINIF', 'sube' => '10-A',
            'okul_adi' => 'ATATÜRK LİSESİ', 'ogrenci_telefon' => '5361112233', 'veli_ad_soyad' => 'VELİ ÇELİK',
            'veli_telefon' => '5349998877', 'seans' => '1. Gün — Cumartesi 14:00 (2. Seans)', 'is_internal' => 1,
        ],
        '33333333330' => [
            'id' => 104, 'tc_no' => '33333333330', 'ad_soyad' => 'ECE AYDIN', 'sinif' => '8.SINIF', 'sube' => '8-A',
            'okul_adi' => 'ÖRNEK ORTAOKULU', 'ogrenci_telefon' => '0537 123 45 67', 'veli_ad_soyad' => 'SELİN AYDIN',
            'veli_telefon' => '0538 123 45 67', 'seans' => '', 'is_internal' => 1,
        ],
    ];

    $plan = BurslulukInternal::buildSyncPlan($systemRows, $existingByTc);
    if (count($plan['add']) !== 1 || $plan['add'][0]['record']['sinif'] !== '11SAY' || $plan['add'][0]['record']['sube'] !== '11SAY1') {
        $errors[] = 'buildSyncPlan: 1 yeni kayıt (11SAY / 11SAY1) eklenmeli.';
    }
    if (count($plan['convert']) !== 1 || $plan['convert'][0]['seans'] !== '1. Gün — Cumartesi 10:00 (1. Seans)' || $plan['convert'][0]['merged']['okul_adi'] !== 'CUMHURİYET LİSESİ') {
        $errors[] = 'buildSyncPlan: online başvuru kurum öğrencisine çevrilirken seans ve mevcut okul korunmalı.';
    }
    if (count($plan['update']) !== 1
        || $plan['update'][0]['merged']['sube'] !== '10-B'
        || $plan['update'][0]['merged']['okul_adi'] !== 'ATATÜRK LİSESİ'
        || $plan['update'][0]['merged']['veli_telefon'] !== '5349998877'
        || !isset($plan['update'][0]['changes']['sube'])
        || count($plan['update'][0]['changes']) !== 1
    ) {
        $errors[] = 'buildSyncPlan: güncellemede yalnız şube değişmeli; boş sistem alanları mevcut okul/veli bilgilerini silmemeli.';
    }
    if ($plan['unchanged'] !== 1) {
        $errors[] = 'buildSyncPlan: eski telefon formatlı aynı kayıt unchanged=1 olmalı (gelen: ' . $plan['unchanged'] . ').';
    }
    if ($plan['excluded'] !== 1) {
        $errors[] = 'buildSyncPlan: 12. sınıf excluded=1 olmalı (gelen: ' . $plan['excluded'] . ').';
    }
    if (count($plan['skipped']) !== 2) {
        $errors[] = 'buildSyncPlan: belirsiz 11. sınıf + tekrar eden TC → 2 atlanan olmalı (gelen: ' . count($plan['skipped']) . ').';
    }

    // 4) Rota, denetleyici güvenliği ve görünüm (statik denetim)
    $routes = $src('config/routes.php');
    foreach (['/panel/bursluluk/kurum-ogrencileri/esitle-onizle', '/panel/bursluluk/kurum-ogrencileri/esitle'] as $rNeedle) {
        if (!str_contains($routes, $rNeedle)) {
            $errors[] = "config/routes.php: {$rNeedle} rotası eksik.";
        }
    }
    $ctl = $src('app/panel/controllers/BurslulukController.php');
    if (!preg_match('/function internalSyncPreview\(.*?\n    \}\n/s', $ctl, $mPrev)
        || !str_contains($mPrev[0], "requireBursPermission('bursluluk_update'")
        || !str_contains($mPrev[0], 'tc_display(')
    ) {
        $errors[] = 'BurslulukController::internalSyncPreview: bursluluk_update yetkisi ve tc_display maskelemesi zorunlu.';
    }
    if (!preg_match('/function internalSyncApply\(.*?\n    \}\n/s', $ctl, $mApp)
        || !str_contains($mApp[0], "requireBursPermission('bursluluk_update'")
        || !str_contains($mApp[0], 'CSRF::verifyOrFail()')
        || !str_contains($mApp[0], 'SubmitGuard::once()')
        || !str_contains($mApp[0], "'BURSLULUK_INTERNAL_SYNC'")
        || str_contains($mApp[0], 'DELETE FROM')
        || str_contains($mApp[0], 'seans =')
    ) {
        $errors[] = 'BurslulukController::internalSyncApply: yetki, CSRF, SubmitGuard, denetim olmalı; seans değiştirmemeli ve kayıt silmemeli.';
    }
    if (!preg_match('/function buildInternalSyncPlan\(.*?\n    \}\n/s', $ctl, $mPlan)
        || !str_contains($mPlan[0], 'Roles::student(')
        || !str_contains($mPlan[0], 'SchemaCache::columnExists(')
    ) {
        $errors[] = 'BurslulukController::buildInternalSyncPlan: Roles::student ve SchemaCache kullanmalı.';
    }
    $view = $src('app/panel/views/bursluluk/kurum_ogrencileri.php');
    foreach (['btbInternalSyncOpen', 'internalSyncModal', '/panel/bursluluk/kurum-ogrencileri/esitle-onizle', '/panel/bursluluk/kurum-ogrencileri/esitle'] as $vNeedle) {
        if (!str_contains($view, $vNeedle)) {
            $errors[] = "kurum_ogrencileri.php: {$vNeedle} eksik.";
        }
    }

    return ['errors' => $errors, 'note' => 'Sınıf/11. sınıf alan çözümleme, veli seçimi, eşitleme planı (seans koruma + boş alan koruması), rotalar, CSRF/SubmitGuard/denetim ve önizleme penceresi denetlendi'];
});

// =========================================================================
// 59. Kasa Raporları: gün özeti, açık/fazla geçmişi & Excel (v72)
// =========================================================================
$runSection(59, 'Kasa raporları: yönteme göre gün özeti, açık/fazla geçmişi, rapor + Excel (v72)', function (): array {
    $errors = [];
    $src = static fn(string $rel): string => (string) file_get_contents(APP_ROOT . '/' . ltrim($rel, '/'));
    require_once APP_ROOT . '/core/helpers.php';
    require_once APP_ROOT . '/core/FinanceCashReport.php';
    if (!class_exists('FinanceCashReport')) {
        return ['errors' => ['core/FinanceCashReport.php yüklenemedi.'], 'note' => ''];
    }
    $mv = static fn(string $src, string $dir, float $amt, array $x = []): array => array_merge(
        ['source_type' => $src, 'direction' => $dir, 'amount' => $amt, 'is_void' => 0, 'movement_date' => '2026-12-20', 'created_at' => '2026-12-20 10:15:00'],
        $x
    );
    $moves = [
        $mv('odeme', 'giris', 1000, ['method_id' => 1, 'method_name' => 'NAKİT']),
        $mv('odeme', 'giris', 500, ['method_id' => 2, 'method_name' => 'KART']),
        $mv('odeme', 'giris', 250, ['method_id' => 1, 'method_name' => 'NAKİT']),
        $mv('iade', 'cikis', 100, ['method_id' => 1, 'method_name' => 'NAKİT']),
        $mv('odeme', 'giris', 50, []), // yöntemi bilinmeyen
        $mv('gider', 'cikis', 300, ['category_id' => 4, 'category_name' => 'KIRTASİYE']),
        $mv('gider', 'cikis', 80, []),
        $mv('manuel', 'giris', 40),
        $mv('kapanis_farki', 'cikis', 10),
        $mv('odeme', 'giris', 999, ['method_id' => 2, 'method_name' => 'KART', 'is_void' => 1]),
    ];
    $b = FinanceCashReport::breakdown($moves);
    $t = $b['totals'];
    if (abs($t['in'] - 1840) > 0.001 || abs($t['out'] - 490) > 0.001 || abs($t['net'] - 1350) > 0.001) {
        $errors[] = 'breakdown: toplam giriş/çıkış/net yanlış (' . $t['in'] . '/' . $t['out'] . '/' . $t['net'] . ').';
    }
    if ($t['count'] !== 9 || $t['void_count'] !== 1 || abs($t['void_amount'] - 999) > 0.001) {
        $errors[] = 'breakdown: iptal edilen hareket toplama girmemeli, ayrı sayılmalı.';
    }
    $m = $b['methods'];
    if (!isset($m['NAKİT'], $m['KART'], $m['Belirsiz']) || abs($m['NAKİT']['net'] - 1150) > 0.001 || $m['NAKİT']['count'] !== 3
        || abs($m['KART']['in'] - 500) > 0.001 || abs($m['Belirsiz']['in'] - 50) > 0.001) {
        $errors[] = 'breakdown: ödeme yöntemine göre kırılım yanlış (iptal kart ödemesi sayılmamalı).';
    }
    if (array_key_first($m) !== 'NAKİT') {
        $errors[] = 'breakdown: yöntemler en büyük net tutardan sıralanmalı.';
    }
    if (isset($m['KIRTASİYE']) || count($m) !== 3) {
        $errors[] = 'breakdown: gider/elle/kapanış farkı yöntem kırılımına girmemeli.';
    }
    $srcKeys = array_keys($b['sources']);
    if ($srcKeys !== ['odeme', 'iade', 'gider', 'manuel', 'kapanis_farki']) {
        $errors[] = 'breakdown: işlem türleri SOURCE_ORDER sırasında olmalı (' . implode(',', $srcKeys) . ').';
    }
    if (($b['sources']['odeme']['label'] ?? '') !== (FinanceCash::SOURCE_LABELS['odeme'] ?? '?')) {
        $errors[] = 'breakdown: işlem türü etiketi FinanceCash::SOURCE_LABELS\'tan gelmeli.';
    }
    if (!isset($b['categories']['KIRTASİYE'], $b['categories']['Kategorisiz']) || array_key_first($b['categories']) !== 'KIRTASİYE') {
        $errors[] = 'breakdown: gider kategorisi kırılımı (Kategorisiz dahil, en büyük üstte) yanlış.';
    }
    $empty = FinanceCashReport::breakdown([]);
    if ($empty['totals']['count'] !== 0 || $empty['methods'] !== []) {
        $errors[] = 'breakdown: boş liste boş özet vermeli.';
    }

    $nf = FinanceCashReport::normFilters(['source' => 'yok', 'iptal' => 'hepsi', 'account_id' => '3', 'method_id' => 'x']);
    if ($nf['source'] !== '' || $nf['iptal'] !== '' || $nf['account_id'] !== 3 || $nf['method_id'] !== 0) {
        $errors[] = 'normFilters: geçersiz tür/iptal boşa düşmeli, kimlikler tam sayı olmalı.';
    }
    $nf2 = FinanceCashReport::normFilters(['source' => 'gider', 'iptal' => 'yalniz']);
    if ($nf2['source'] !== 'gider' || $nf2['iptal'] !== 'yalniz') {
        $errors[] = 'normFilters: geçerli tür/iptal korunmalı.';
    }
    $fr = FinanceCashReport::filterRows($moves, ['method_id' => 1]);
    if (count($fr) !== 3) {
        $errors[] = 'filterRows: yöntem süzgeci yalnız o yöntemin hareketlerini bırakmalı (' . count($fr) . ').';
    }
    $fc = FinanceCashReport::filterRows($moves, ['category_id' => 4]);
    if (count($fc) !== 1) {
        $errors[] = 'filterRows: kategori süzgeci yanlış.';
    }

    $xl = FinanceCashReport::excelRows([
        $mv('odeme', 'giris', 1500.5, ['account_name' => 'ANA KASA', 'method_name' => 'NAKİT', 'user_name' => 'A B']),
        $mv('gider', 'cikis', 200, ['is_void' => 1, 'void_reason' => 'YANLIŞ KAYIT']),
    ]);
    if (count($xl) !== 3 || ($xl[0][7] ?? '') !== 'Giriş' || ($xl[0][9] ?? '') !== 'Durum') {
        $errors[] = 'excelRows: başlık satırı yanlış.';
    }
    if (($xl[1][7] ?? null) !== 1500.5 || ($xl[1][8] ?? null) !== '' || ($xl[1][3] ?? '') !== 'NAKİT') {
        $errors[] = 'excelRows: giriş tutarı ve yöntem sütunu yanlış.';
    }
    if (($xl[2][8] ?? null) != 200 || ($xl[2][9] ?? '') !== 'İPTAL' || ($xl[2][10] ?? '') !== 'YANLIŞ KAYIT') {
        $errors[] = 'excelRows: iptal edilen satır «İPTAL» + gerekçe ile yazılmalı.';
    }
    if (!str_contains((string) ($xl[1][0] ?? ''), '20.12.2026')) {
        $errors[] = 'excelRows: tarih op_stamp ile «gg.aa.yyyy» yazılmalı.';
    }

    $diffs = [
        ['close_date' => '2026-12-19', 'account_name' => 'ANA KASA', 'expected' => 1000, 'counted' => 950, 'difference' => -50, 'closed_at' => '2026-12-19 18:00:00', 'reopened_at' => null],
        ['close_date' => '2026-12-19', 'account_name' => 'BANKA', 'expected' => 500, 'counted' => 520, 'difference' => 20, 'closed_at' => '2026-12-19 18:00:00', 'reopened_at' => null],
        ['close_date' => '2026-12-20', 'account_name' => 'ANA KASA', 'expected' => 300, 'counted' => 330, 'difference' => 30, 'closed_at' => '2026-12-20 18:00:00', 'reopened_at' => null],
        ['close_date' => '2026-12-18', 'account_name' => 'ANA KASA', 'expected' => 100, 'counted' => 0, 'difference' => -100, 'closed_at' => '2026-12-18 18:00:00', 'reopened_at' => '2026-12-19 09:00:00'],
    ];
    $dt = FinanceCashReport::diffTotals($diffs);
    if (abs($dt['short'] - 50) > 0.001 || abs($dt['over'] - 50) > 0.001 || abs($dt['net']) > 0.001
        || $dt['short_count'] !== 1 || $dt['over_count'] !== 2 || $dt['reopened_count'] !== 1 || $dt['days'] !== 2) {
        $errors[] = 'diffTotals: açık/fazla toplamı yanlış (yeniden açılan kapanış toplama girmemeli).';
    }
    if (abs(($dt['by_account']['ANA KASA']['net'] ?? 99) + 20) > 0.001 || ($dt['by_account']['BANKA']['count'] ?? 0) !== 1) {
        $errors[] = 'diffTotals: hesaba göre kırılım yanlış.';
    }
    $dx = FinanceCashReport::diffExcelRows($diffs);
    if (count($dx) !== 5 || ($dx[0][4] ?? '') !== 'Fark' || ($dx[1][5] ?? '') !== 'Açık' || ($dx[2][5] ?? '') !== 'Fazla'
        || ($dx[4][9] ?? '') !== 'YENİDEN AÇILDI' || ($dx[1][0] ?? '') !== '19.12.2026') {
        $errors[] = 'diffExcelRows: satırlar yanlış.';
    }

    // Statik: rotalar, yükleme, yetki, denetim, görünümler, menü
    $routes = $src('config/routes.php');
    foreach (["'/panel/kasa/rapor'", "'/panel/kasa/farklar'"] as $r) {
        if (!str_contains($routes, $r)) {
            $errors[] = "config/routes.php: {$r} rotası yok.";
        }
    }
    if (!str_contains($src('panel/index.php'), "core/FinanceCashReport.php")) {
        $errors[] = 'panel/index.php: FinanceCashReport require_once edilmeli.';
    }
    $ctl = $src('app/panel/controllers/FinanceCashController.php');
    foreach (['function report(', 'function diffs(', "'finance_export'", 'FINANCE_CASH_REPORT_EXPORT', 'FINANCE_CASH_DIFF_EXPORT', 'FinanceCashReport::breakdown('] as $needle) {
        if (!str_contains($ctl, $needle)) {
            $errors[] = "FinanceCashController: {$needle} eksik.";
        }
    }
    if (!preg_match("/'\\/panel\\/kasa'\\s*=>\\s*'finance_read'/", $src('middleware/RoleMiddleware.php'))) {
        $errors[] = 'RoleMiddleware: /panel/kasa → finance_read eşlemesi rapor yollarını da kapsamalı.';
    }
    $finPat = preg_match("/FINANCE_PATTERN = '([^']+)'/", $src('core/PinLock.php'), $pm) ? $pm[1] : '#^$#';
    if (!preg_match($finPat, '/panel/kasa/rapor') || !preg_match($finPat, '/panel/kasa/farklar')) {
        $errors[] = 'PinLock::FINANCE_PATTERN kasa rapor yollarını kapsamalı.';
    }
    foreach (['app/panel/views/finance/cash_report.php', 'app/panel/views/finance/cash_diffs.php'] as $v) {
        if (!is_file(APP_ROOT . '/' . $v)) {
            $errors[] = "{$v} yok.";
        }
    }
    if (!str_contains($src('app/panel/views/finance/cash.php'), 'kasa-dayreport')) {
        $errors[] = 'Kasa ekranında gün özeti (kasa-dayreport) yok.';
    }
    if (!str_contains($src('app/panel/views/finance/cash_closing_print.php'), 'Ödeme yöntemine göre')) {
        $errors[] = 'Kapanış fişinde ödeme yöntemine göre özet yok.';
    }
    if (substr_count($src('config/navigation.php'), "'/panel/kasa/rapor'") < 1) {
        $errors[] = 'config/navigation.php: «Kasa Raporu» menü girişi yok.';
    }

    return ['errors' => $errors, 'note' => 'Yöntem/tür/kategori kırılımı (iptaller ayrı), süzgeçler, Excel satırları, açık/fazla toplamları (yeniden açılan hariç), rotalar, yetki/PIN, denetim ve görünümler denetlendi'];
});

// =========================================================================
// 60. Öğretmen «Ders Programım»: yalnız kendi şubeleri (v73)
// =========================================================================
$runSection(60, 'Öğretmen «Ders Programım»: yalnız programda dersine girdiği şubeler (v73)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/app/panel/controllers/ScheduleController.php';

    $db = new \PDO('sqlite::memory:');
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    if (method_exists($db, 'sqliteCreateFunction')) {
        $db->sqliteCreateFunction('CONCAT', static fn (...$a): string => implode('', $a));
    }
    $db->exec("CREATE TABLE classes (id INT, name TEXT, is_active INT);
        CREATE TABLE courses (id INT, name TEXT, color_hex TEXT);
        CREATE TABLE users (id INT, first_name TEXT, last_name TEXT);
        CREATE TABLE class_schedules (id INTEGER PRIMARY KEY, class_id INT, course_id INT, teacher_id INT, day_of_week INT, time_start TEXT, time_end TEXT, academic_year TEXT, is_active INT);
        INSERT INTO classes VALUES (1,'101',1),(2,'901',1),(3,'1201',1),(4,'ESKI',1),(5,'PASIF',0);
        INSERT INTO courses VALUES (1,'MATEMATİK','#2563eb');
        INSERT INTO users VALUES (2,'FATİH','HOCA'),(3,'DİĞER','HOCA');
        INSERT INTO class_schedules (class_id,course_id,teacher_id,day_of_week,time_start,time_end,academic_year,is_active) VALUES
            (3,1,2,3,'11:00','11:40','2026-2027',1),(2,1,2,1,'09:00','09:40','2026-2027',1),(2,1,2,1,'09:50','10:30','2026-2027',1),
            (1,1,3,1,'09:00','09:40','2026-2027',1),(4,1,2,1,'13:00','13:40','2025-2026',1),(1,1,2,5,'15:00','15:40','2026-2027',0),(5,1,2,5,'16:00','16:40','2026-2027',1)");
    $rows = ScheduleController::teacherRows($db, 2, null, '2026-2027');
    if (array_column($rows, 'time_start') !== ['09:00', '09:50', '11:00']) {
        $errors[] = 'teacherRows yalnız öğretmenin bu dönemdeki aktif derslerini gün/saat sırasıyla vermeli.';
    }
    if (ScheduleController::classesOf($rows) !== [['id' => 2, 'name' => '901'], ['id' => 3, 'name' => '1201']]) {
        $errors[] = 'classesOf yalnız dersine girilen şubeleri tekil ve sıralı vermeli.';
    }
    if (ScheduleController::teacherRows($db, 9, null, '2026-2027') !== []) {
        $errors[] = 'Programda dersi olmayan öğretmen boş liste görmeli.';
    }

    $c = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/ScheduleController.php');
    if (!str_contains($c, "\$ownView = TeacherScope::ownOnly('schedule_read') || \$this->mine;") || !str_contains($c, "in_array(\$classId, array_column(\$classes, 'id'), true)")) {
        $errors[] = 'ScheduleController::index öğretmende şube seçimini kendi şubeleriyle sınırlamalı.';
    }
    $v = (string) file_get_contents(APP_ROOT . '/app/panel/views/schedule/index.php');
    if (!str_contains($v, 'Tüm sınıflarım') || !str_contains($v, 'Programda dersiniz yok')) {
        $errors[] = 'schedule/index.php öğretmen görünümü (Tüm sınıflarım + boş durum) eksik.';
    }

    return ['errors' => $errors, 'note' => 'Başka öğretmenin, eski dönemin, pasif satır ve pasif şubenin dersi görünmez; şube listesi yalnız kendi şubeleri'];
});

// =========================================================================
// 61. Geçici ders yoklaması (v74)
// =========================================================================
$runSection(61, 'Geçici ders yoklaması: boş saatte başka öğretmenin dersi (v74)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/SubstituteAttendance.php';
    $S = 'SubstituteAttendance';
    $db = new \PDO('sqlite::memory:');
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $db->exec("CREATE TABLE classes (id INT, name TEXT, is_active INT);
        CREATE TABLE courses (id INT, name TEXT, color_hex TEXT);
        CREATE TABLE users (id INT, first_name TEXT, last_name TEXT);
        CREATE TABLE attendance_sessions (id INTEGER PRIMARY KEY, schedule_id INT, teacher_id INT, session_date TEXT);
        CREATE TABLE class_schedules (id INT, class_id INT, course_id INT, teacher_id INT, day_of_week INT, time_start TEXT, time_end TEXT, academic_year TEXT, is_active INT);
        INSERT INTO classes VALUES (1,'101',1),(2,'901',1),(3,'PASIF',0);
        INSERT INTO courses VALUES (1,'MATEMATİK',NULL);
        INSERT INTO users VALUES (2,'A','HOCA'),(3,'B','HOCA'),(4,'C','HOCA');
        INSERT INTO class_schedules VALUES
            (10,1,1,2,1,'09:00:00','09:40:00','2026-2027',1),
            (11,2,1,3,1,'09:00:00','09:40:00','2026-2027',1),
            (12,2,1,3,1,'09:50:00','10:30:00','2026-2027',1),
            (13,1,1,4,1,'09:50:00','10:30:00','2026-2027',1),
            (14,1,1,3,1,'09:50:00','10:30:00','2025-2026',1),
            (15,3,1,3,1,'09:50:00','10:30:00','2026-2027',1),
            (16,1,1,3,2,'09:50:00','10:30:00','2026-2027',1),
            (17,2,1,3,1,'09:50:00','10:30:00','2026-2027',0);
        INSERT INTO attendance_sessions (schedule_id,teacher_id,session_date) VALUES (13,4,'2026-12-21'),(12,4,'2026-12-14')");
    $load = static fn (): array => $S::lessons($db, '2026-12-21', null, '2026-2027'); // Pazartesi
    $ids  = static fn (array $r): array => array_map('intval', array_column($r, 'schedule_id'));
    $at   = static fn (string $t): int => $S::minutes($t);
    $L    = $load();

    if ($ids($L) !== [10, 11, 13, 12]) {
        $errors[] = 'lessons: yalnız o günün, dönemin, aktif satır ve şubenin dersleri gelmeli: ' . json_encode($ids($L));
    }
    $own = $S::own($L, 2);
    if (!$S::busyNow($own, $at('09:00')) || $S::busyNow($own, $at('09:40')) || $S::busyNow($own, $at('08:59'))) {
        $errors[] = 'busyNow: ders başlangıcı dahil, bitişi hariç olmalı.';
    }
    if ($ids($S::candidates($L, 2, $at('10:00'))) !== [13, 12]) {
        $errors[] = 'Boş saatte o anda dersi olan sınıflar listelenmeli.';
    }
    if ($ids($S::candidates($L, 2, $at('09:45'))) !== [13, 12]) {
        $errors[] = 'Kendi dersiyle çakışan (az önce biten) ders listelenmemeli.';
    }
    if ($S::candidates($L, 2, $at('10:41')) !== [] || count($S::candidates($L, 2, $at('10:40'))) !== 2 || $S::candidates($L, 2, $at('08:00')) !== []) {
        $errors[] = 'Ders ±10 dakika payı dışında listelenmemeli.';
    }
    if ($S::problem($L, 2, 12, $at('10:00')) !== null || $S::problem($L, 2, 13, $at('10:00')) === null
        || $S::problem($L, 2, 11, $at('09:10')) === null || $S::problem($L, 2, 14, $at('10:00')) === null) {
        $errors[] = 'problem: uygun ders açılmalı; alınmış, çakışan ve başka dönemin dersi reddedilmeli.';
    }
    if ($S::problem($L, 2, 12, $at('11:00')) === null || $S::problem($L, 2, 12, $at('11:00'), true) !== null || $S::problem($L, 2, 12, $at('11:11'), true) === null) {
        $errors[] = 'Kayıtta yalnız 30 dakika ek pay olmalı.';
    }
    $db->exec("INSERT INTO attendance_sessions (schedule_id,teacher_id,session_date) VALUES (12,2,'2026-12-21')");
    if ($S::problem($load(), 2, 12, $at('17:00'), true) !== null || $S::problem($load(), 3, 13, $at('17:00')) === null) {
        $errors[] = 'Geçici öğretmen yalnız kendi aldığı yoklamayı gün içinde düzeltebilmeli.';
    }

    $ctl = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/AttendanceController.php');
    if (substr_count($ctl, '$this->requireSubstitute($db') !== 2) {
        $errors[] = 'Form ve kayıt requireSubstitute ile denetlenmeli.';
    }
    if (!str_contains((string) file_get_contents(APP_ROOT . '/config/routes.php'), "'/panel/yoklama/gecici'")
        || !str_contains((string) file_get_contents(APP_ROOT . '/panel/index.php'), 'core/SubstituteAttendance.php')) {
        $errors[] = 'Rota ya da panel/index.php require eksik.';
    }
    return ['errors' => $errors, 'note' => 'Boş saat, çakışma, süre payı, alınmış yoklama, dönem/şube süzgeci ve kayıt denetimi'];
});

// =========================================================================
// 62. Alınmayan yoklama bildirimleri (v75)
// =========================================================================
$runSection(62, 'Alınmayan yoklama: öğretmene 4 hatırlatma, yönetime bildirim, kopyalama (v75)', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/AttendanceReminders.php';
    $R = 'AttendanceReminders';
    $eq = static function ($got, $want, string $msg) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = $msg . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };
    // 09:00–09:40, sonraki ders 09:50
    $steps = $R::steps(540, 580, 590);
    $eq($steps, [1 => 560, 2 => 578, 3 => 585, 4 => 595, 5 => 605], 'Adımlar +20 / −2 / +5 / sonraki +5 / sonraki +15 olmalı');
    $eq($R::steps(540, 580, null), [1 => 560, 2 => 578, 3 => 585, 5 => 610], 'Son derste yönetim bildirimi bitiş +30 olmalı');
    $eq(isset($R::steps(540, 560, null)[1]), false, 'Kısa derste 1. adım bitiş uyarısından sonra kalmamalı');
    $eq($R::nextStart(580, [540, 590, 640]), 590, 'Sonraki ders saati');
    $eq($R::nextStart(580, [540, 700]), null, 'Uzak ders sonraki ders sayılmamalı');
    $got = [];
    foreach ([559, 560, 564, 565, 578, 584, 585, 595, 604, 605, 619, 620] as $n) {
        $got[$n] = $R::dueStep($steps, $n);
    }
    $eq($got, [559 => null, 560 => 1, 564 => 1, 565 => null, 578 => 2, 584 => null, 585 => 3, 595 => 4, 604 => null, 605 => 5, 619 => 5, 620 => null], 'dueStep zaman pencereleri');
    $eq($R::dueStep($R::steps(540, 580, 580), 585), 4, 'Teneffüssüz derste aynı dakikaya düşen adımlardan yalnız sonuncusu gitmeli');

    $L = static fn (int $id, int $class, int $teacher, string $s, string $e, ?int $sess = null): array => [
        'schedule_id' => $id, 'class_id' => $class, 'teacher_id' => $teacher, 'time_start' => $s . ':00', 'time_end' => $e . ':00',
        'class_name' => '90' . $class, 'course_name' => 'MATEMATİK', 'session_id' => $sess];
    $day = [$L(1, 1, 5, '09:00', '09:40'), $L(2, 2, 5, '09:00', '09:40'), $L(3, 3, 6, '09:00', '09:40', 77), $L(4, 1, 6, '09:50', '10:30', 78), $L(5, 1, 5, '10:40', '11:20')];
    $due = $R::due($day, 560);
    $eq([count($due), array_column($due[0]['lessons'] ?? [], 'schedule_id')], [1, [1, 2]], 'Ortak ders tek bildirim olmalı, alınmış ders bildirilmemeli');
    $eq($R::nextLesson($day, 1)['schedule_id'] ?? null, 4, 'Aynı şubenin hemen sonraki dersi (öğretmen fark etmez)');
    $eq($R::nextLesson($day, 2), null, 'Başka şubenin dersi kopyalanmamalı');
    $eq(array_column($R::missing($day, '2026-12-21', '2026-12-21', 600), 'schedule_id'), [1, 2], 'Yönetim listesi: bitmiş ve alınmamış');
    $eq(count($R::missing($day, '2026-12-20', '2026-12-21', 0)), 3, 'Geçmiş günün tüm alınmayanları');
    $eq($R::missing($day, '2026-12-22', '2026-12-21', 1400), [], 'İleri tarih boş');
    $eq(str_contains($R::teacherText(4, [$day[0]], true), 'Sonraki dersin yoklamasını kullanabilirsiniz'), true, '4. bildirim kopyalamayı söylemeli');

    if (!str_contains((string) file_get_contents(APP_ROOT . '/core/AttendanceReminders.php'), "SystemSettings::get(self::SETTING) !== '1'")) {
        $errors[] = 'Ayar kaydı yokken hatırlatmalar açık olmalı (SystemSettings::bool varsayılanı okumaz).';
    }
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    foreach ([
        'panel/index.php' => 'core/AttendanceReminders.php',
        'scripts/dp_reminders_cron.php' => 'AttendanceReminders::run($db)',
        'config/routes.php' => "'/panel/yoklama/uyar'",
        'core/SystemSettings.php' => "'attendance_reminders' => [",
        'app/panel/controllers/SuperAdminController.php' => 'AttendanceReminders::apply($db)',
        'app/panel/views/attendance/form.php' => 'copyNextBtn',
    ] as $f => $needle) {
        if (!str_contains($src($f), $needle)) {
            $errors[] = "{$f}: {$needle} eksik.";
        }
    }
    $sidebarNav = explode('function get_bottom_nav', $src('config/navigation.php'))[0];
    $eq(substr_count($sidebarNav, "'/panel/yoklama/alinmayan'"), 5, 'Menü: admin, yönetici, muhasebe, kurucu, özel idareci');
    if (!preg_match('/function warnTeacher.*?CSRF::verifyOrFail\(\);\s*SubmitGuard::once\(\);/s', $src('app/panel/controllers/AttendanceController.php'))) {
        $errors[] = 'warnTeacher CSRF + çift gönderim koruması olmalı.';
    }
    return ['errors' => $errors, 'note' => 'Adım zamanları, telafi, ortak ders, son ders, kopyalama kaynağı, yönetim listesi, cron/rota/menü denetlendi'];
});

// =========================================================================
// 63. Ödev Ekle/Düzenle: ders süzgeci, yönetici yetkisi & pasif ders koruması
// =========================================================================
$runSection(63, 'Ödev Ekle/Düzenle: ders süzgeci, yönetici yetkisi & pasif ders koruması', function (): array {
    $errors = [];
    $src = static fn(string $rel): string => (string) file_get_contents(APP_ROOT . '/' . ltrim($rel, '/'));
    require_once APP_ROOT . '/core/TeacherScope.php';
    require_once APP_ROOT . '/core/TrUpper.php';
    require_once APP_ROOT . '/app/panel/controllers/AssignmentController.php';

    if (in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec("
            CREATE TABLE classes (id INTEGER PRIMARY KEY, name TEXT NOT NULL, is_active INTEGER NOT NULL);
            CREATE TABLE courses (id INTEGER PRIMARY KEY, name TEXT NOT NULL, is_active INTEGER NOT NULL);
            CREATE TABLE class_schedules (id INTEGER PRIMARY KEY, class_id INTEGER NOT NULL, course_id INTEGER NOT NULL, teacher_id INTEGER NOT NULL, is_active INTEGER NOT NULL);
        ");
        $pdo->exec("
            INSERT INTO classes (id, name, is_active) VALUES
                (1, '9-A', 1),
                (2, '10-A', 1),
                (3, '11-A', 0);
            INSERT INTO courses (id, name, is_active) VALUES
                (1, 'MATEMATİK', 1),
                (2, 'FİZİK', 1),
                (3, 'ESKİ DERS', 0);
            INSERT INTO class_schedules (id, class_id, course_id, teacher_id, is_active) VALUES
                (1, 1, 1, 6, 1),
                (2, 1, 2, 7, 1),
                (3, 1, 3, 6, 1),
                (4, 1, 2, 6, 0);
        ");

        // 1) TeacherScope::coursesByClass: öğretmen yalnız o şubede girdiği aktif dersleri görür
        $mapTeacher = TeacherScope::coursesByClass($pdo, [1, 2], 6);
        $t1Ids = array_column($mapTeacher[1] ?? [], 'id');
        if ($t1Ids !== [1] || ($mapTeacher[2] ?? null) !== []) {
            $errors[] = 'TeacherScope::coursesByClass öğretmen için yalnız kendi girdiği aktif dersi döndürmeli: ' . json_encode($mapTeacher);
        }

        // 2) TeacherScope::coursesByClass: admin/yönetici şubedeki tüm aktif dersleri görür, pasif ders ve programsız şube boş
        $mapAdmin = TeacherScope::coursesByClass($pdo, [1, 2], null);
        $a1Ids = array_column($mapAdmin[1] ?? [], 'id');
        sort($a1Ids);
        if ($a1Ids !== [1, 2] || ($mapAdmin[2] ?? null) !== []) {
            $errors[] = 'TeacherScope::coursesByClass idare için yalnız şubenin aktif derslerini döndürmeli: ' . json_encode($mapAdmin);
        }

        // 3) TeacherScope::classHasCourse kontrolleri
        if (!TeacherScope::classHasCourse($pdo, 1, 1, 6)
            || TeacherScope::classHasCourse($pdo, 1, 2, 6)
            || TeacherScope::classHasCourse($pdo, 1, 3, 6)
            || !TeacherScope::classHasCourse($pdo, 1, 2, 7)
            || !TeacherScope::classHasCourse($pdo, 1, 2, null)
            || TeacherScope::classHasCourse($pdo, 1, 3, null)
            || TeacherScope::classHasCourse($pdo, 2, 1, null)
        ) {
            $errors[] = 'TeacherScope::classHasCourse aktif ders / şube / öğretmen kurallarını doğru uygulamalı.';
        }

        // 4) validateInput — Öğretmen geçerli kayıt + Türkçe BÜYÜK HARF
        $okTeacher = AssignmentController::validateInput($pdo, [
            'title'       => 'türev çalışma kağıdı',
            'description' => "ilk 5 soru\nişlenecek",
            'class_id'    => 1,
            'course_id'   => 1,
            'due_date'    => '2026-06-15',
            'max_score'   => '100',
        ], 6, true, '2026-06-01');
        if ($okTeacher['error'] !== null
            || ($okTeacher['data']['title'] ?? '') !== 'TÜREV ÇALIŞMA KAĞIDI'
            || ($okTeacher['data']['desc'] ?? '') !== "İLK 5 SORU\nİŞLENECEK"
        ) {
            $errors[] = 'validateInput: geçerli öğretmen ödevi kabul edilmeli ve Başlık/Açıklama Türkçe BÜYÜK HARF olmalı: ' . json_encode($okTeacher, JSON_UNESCAPED_UNICODE);
        }

        // 5) validateInput — Öğretmen o şubede girmediği dersi seçemez
        $wrongCourse = AssignmentController::validateInput($pdo, [
            'title' => 'FİZİK ÖDEVİ', 'class_id' => 1, 'course_id' => 2, 'due_date' => '2026-06-15', 'max_score' => '100',
        ], 6, true, '2026-06-01');
        if (!is_string($wrongCourse['error']) || !str_contains($wrongCourse['error'], 'bu şubede girdiğiniz dersler')) {
            $errors[] = 'validateInput: öğretmen o şubede girmediği dersi seçememeli: ' . json_encode($wrongCourse, JSON_UNESCAPED_UNICODE);
        }

        // 6) validateInput — Pasif ders hem öğretmen hem idare için reddedilmeli
        foreach ([true, false] as $scoped) {
            $inactiveCourse = AssignmentController::validateInput($pdo, [
                'title' => 'ESKİ DERS ÖDEVİ', 'class_id' => 1, 'course_id' => 3, 'due_date' => '2026-06-15', 'max_score' => '100',
            ], 6, $scoped, '2026-06-01');
            if (!is_string($inactiveCourse['error']) || !str_contains($inactiveCourse['error'], 'aktif değil')) {
                $errors[] = 'validateInput: pasif ders reddedilmeli (scoped=' . ($scoped ? '1' : '0') . ').';
            }
        }

        // 7) validateInput — Admin/Yönetici şubedeki aktif derse verebilir, programsız şubede reddedilir
        $okAdmin = AssignmentController::validateInput($pdo, [
            'title' => 'FİZİK ÖDEVİ', 'class_id' => 1, 'course_id' => 2, 'due_date' => '2026-06-15', 'max_score' => '1000',
        ], 1, false, '2026-06-01');
        if ($okAdmin['error'] !== null || ($okAdmin['data']['max_score'] ?? 0) !== 1000) {
            $errors[] = 'validateInput: admin/yönetici şubede okutulan aktif derse ödev verebilmeli: ' . json_encode($okAdmin, JSON_UNESCAPED_UNICODE);
        }
        $noSched = AssignmentController::validateInput($pdo, [
            'title' => 'ÖDEV', 'class_id' => 2, 'course_id' => 1, 'due_date' => '2026-06-15', 'max_score' => '100',
        ], 1, false, '2026-06-01');
        if (!is_string($noSched['error']) || !str_contains($noSched['error'], 'aktif ders programında tanımlı değil')) {
            $errors[] = 'validateInput: şubede ders programı yoksa admin/yönetici de ödev verememeli: ' . json_encode($noSched, JSON_UNESCAPED_UNICODE);
        }

        // 8) validateInput — Güncelleme: mevcut (class, course) ve geçmiş tarih değişmeden korunabilmeli, ama öğretmen başka derse taşıyamamalı
        $keepEdit = AssignmentController::validateInput($pdo, [
            'title' => 'güncel başlık', 'class_id' => 1, 'course_id' => 3, 'due_date' => '2026-01-10', 'max_score' => '1',
        ], 6, true, '2026-06-01', '2026-01-10', 1, 3);
        if ($keepEdit['error'] !== null || ($keepEdit['data']['title'] ?? '') !== 'GÜNCEL BAŞLIK') {
            $errors[] = 'validateInput: güncellemede değişmeyen mevcut ders ve tarih korunabilmeli: ' . json_encode($keepEdit, JSON_UNESCAPED_UNICODE);
        }
        $badSwitch = AssignmentController::validateInput($pdo, [
            'title' => 'GÜNCEL', 'class_id' => 1, 'course_id' => 2, 'due_date' => '2026-06-15', 'max_score' => '100',
        ], 6, true, '2026-06-01', '2026-06-15', 1, 1);
        if (!is_string($badSwitch['error'])) {
            $errors[] = 'validateInput: güncellemede öğretmen aynı şubede girmediği derse geçiş yapamamalı.';
        }
        $tooLong = AssignmentController::validateInput($pdo, [
            'title' => str_repeat('A', 256), 'class_id' => 1, 'course_id' => 1, 'due_date' => '2026-06-15', 'max_score' => '100',
        ], 6, true, '2026-06-01');
        if (!is_string($tooLong['error']) || !str_contains($tooLong['error'], '255')) {
            $errors[] = 'validateInput: 255 karakter üstü başlık reddedilmeli.';
        }
    }

    // Statik kontroller: yönetici yetki tutarlılığı, ders süzgeci, görünümler
    $routes = $src('config/routes.php');
    if (!preg_match("#Router::post\\('/panel/odev/kaydet'[^\\n]+role:admin,yonetici,ogretmen#", $routes)) {
        $errors[] = 'config/routes.php: /panel/odev/kaydet rotası admin,yonetici,ogretmen rollerini içermeli.';
    }
    $ctl = $src('app/panel/controllers/AssignmentController.php');
    if (!preg_match("/function store\\(.*?Auth::requireRole\\(\\['admin',\\s*'yonetici',\\s*'ogretmen'\\]\\);/s", $ctl)) {
        $errors[] = 'AssignmentController::store() admin, yonetici ve ogretmen rollerini kabul etmeli.';
    }
    if (substr_count($ctl, 'TeacherScope::coursesByClass(') < 2) {
        $errors[] = 'AssignmentController index() ve show() şube→ders haritasını TeacherScope::coursesByClass() ile üretmeli.';
    }
    if (!str_contains($ctl, 'TeacherScope::classHasCourse(')) {
        $errors[] = 'AssignmentController::validateInput() ders-şube-öğretmen eşleşmesini TeacherScope::classHasCourse() ile doğrulamalı.';
    }
    $idxView = $src('app/panel/views/assignments/index.php');
    foreach (['id="addCourseSelect" name="course_id" class="form-control" required disabled', 'Önce sınıf seçin', 'Bu şubede tanımlı aktif ders yok', 'maxlength="255"', 'max="1000"', 'min="<?= $todayStr ?>"', 'asg-modal-backdrop'] as $needle) {
        if (!str_contains($idxView, $needle)) {
            $errors[] = "app/panel/views/assignments/index.php: «{$needle}» eksik.";
        }
    }
    $showView = $src('app/panel/views/assignments/show.php');
    foreach (['id="editCourseSelect"', 'Bu şubede tanımlı aktif ders yok', 'maxlength="255"', 'max="1000"', 'asg-modal-backdrop', 'if (!empty($canUpdate))'] as $needle) {
        if (!str_contains($showView, $needle)) {
            $errors[] = "app/panel/views/assignments/show.php: «{$needle}» eksik.";
        }
    }

    return ['errors' => $errors, 'note' => 'Şube→ders süzgeci (TeacherScope), pasif ders/programsız şube engeli, yönetici ödev oluşturma tutarlılığı, TrUpper, tarih/puan/255 sınırları ve mobil pencere denetlendi'];
});

// =========================================================================
// 64. Kasa Defteri — Müdüre Devir, Kısıtlı Muhasebeci & Aylık Döküm
// =========================================================================
$runSection(64, 'Kasa Defteri — Müdüre Devir & Aylık Döküm', function (): array {
    $errors = [];
    $src = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);

    // 60.1 daySummary: devir / devir_farki açılışa katılır, giriş/çıkış sayılmaz
    $ds = FinanceCash::daySummary([1 => 5000.0, 9 => 0.0], [
        ['account_id' => 1, 'direction' => 'cikis', 'amount' => 4500.0, 'source_type' => 'devir'],
        ['account_id' => 9, 'direction' => 'giris', 'amount' => 4500.0, 'source_type' => 'devir'],
        ['account_id' => 9, 'direction' => 'cikis', 'amount' => 100.0,  'source_type' => 'devir_farki'],
        ['account_id' => 1, 'direction' => 'giris', 'amount' => 1200.0, 'source_type' => 'odeme'],
    ]);
    if (($ds[1]['opening'] ?? null) !== 500.0 || ($ds[1]['in'] ?? null) !== 1200.0 || ($ds[1]['out'] ?? null) !== 0.0 || ($ds[1]['closing'] ?? null) !== 1700.0) {
        $errors[] = 'daySummary devir sonrası ana kasa açılışı bozukluk (500) olmalı, devir çıkış sayılmamalı.';
    }
    if (($ds[9]['opening'] ?? null) !== 4400.0 || ($ds[9]['in'] ?? null) !== 0.0 || ($ds[9]['out'] ?? null) !== 0.0) {
        $errors[] = 'daySummary müdür kasası devir + devir_farki açılışa katılmalı.';
    }

    // 60.2 handoverPlan: normal, bozukluk, fark, fazla bozukluk hatası
    $p1 = CashLedger::handoverPlan([1 => 5000, 2 => 1000], 5800.0, 500.0);
    if ($p1['total'] !== 6000.0 || $p1['moved'] !== 5500.0 || $p1['float'] !== 500.0 || $p1['diff'] !== 200.0 || ($p1['transfers'][1] ?? null) !== 4500.0 || ($p1['transfers'][2] ?? null) !== 1000.0) {
        $errors[] = 'handoverPlan: toplam/aktarım/bozukluk/fark hesabı hatalı.';
    }
    $threw = false;
    try {
        CashLedger::handoverPlan([1 => 300], 300.0, 500.0);
    } catch (\DomainException $e) {
        $threw = true;
    }
    if (!$threw) {
        $errors[] = 'handoverPlan: bozukluk ilk nakit kasadan büyükse DomainException atmalı.';
    }

    // 60.3 Tarih ve hareket süzgeçleri
    if (CashLedger::nextOpenDate('2026-12-20', '2026-12-21') !== '2026-12-21' || CashLedger::nextOpenDate('2026-12-21', '2026-12-21') !== '2026-12-22') {
        $errors[] = 'nextOpenDate yanlış gün döndü.';
    }
    if (!CashLedger::accountantDateAllowed('2026-12-21', '2026-12-20', '2026-12-21')
        || CashLedger::accountantDateAllowed('2026-12-20', '2026-12-20', '2026-12-21')
        || CashLedger::accountantDateAllowed('2026-12-22', '2026-12-20', '2026-12-21')) {
        $errors[] = 'accountantDateAllowed kilitli veya ileri günü yanlış değerlendirdi.';
    }
    if (CashLedger::accountantDefaultDate('2026-12-21', '2026-12-21') !== null || CashLedger::accountantDefaultDate('2026-12-20', '2026-12-21') !== '2026-12-21') {
        $errors[] = 'accountantDefaultDate hatalı.';
    }
    $fm = CashLedger::filterMovesForAccountant([
        ['account_id' => 1, 'source_type' => 'odeme'],
        ['account_id' => 1, 'source_type' => 'devir'],
        ['account_id' => 9, 'source_type' => 'devir_farki'],
        ['account_id' => 9, 'source_type' => 'manuel'],
    ], 9);
    if (count($fm) !== 1 || $fm[0]['source_type'] !== 'odeme') {
        $errors[] = 'filterMovesForAccountant devir ve müdür kasası hareketlerini gizlemeli.';
    }

    // 60.4 Aylık döküm yardımcıları
    if (CashLedger::monthRange('2026-02') !== ['2026-02-01', '2026-02-28'] || CashLedger::monthRange('2026-13') !== null) {
        $errors[] = 'monthRange geçerli/geçersiz ay ayrımı hatalı.';
    }
    if (CashLedger::monthLabel('2026-12') !== 'Aralık 2026') {
        $errors[] = 'monthLabel hatalı.';
    }
    if (!CashLedger::monthClosable('2026-11', '2026-11-30') || CashLedger::monthClosable('2026-12', '2026-12-20')) {
        $errors[] = 'monthClosable ayın son günü kapanış şartını yanlış denetledi.';
    }
    $pl = CashLedger::buildPayload(
        '2026-12',
        [
            'methods'    => ['NAKİT' => ['in' => 10000, 'out' => 500, 'net' => 9500, 'count' => 2]],
            'categories' => ['KİRA' => ['in' => 0, 'out' => 4000, 'count' => 1]],
            'sources'    => ['maas' => ['in' => 0, 'out' => 3000, 'count' => 1], 'manuel' => ['in' => 200, 'out' => 0, 'count' => 1]],
        ],
        [['name' => 'ANA KASA', 'type' => 'kasa', 'opening' => 0, 'closing' => 2700]],
        ['count' => 1, 'received' => 2500, 'float' => 200, 'diff_short' => 0, 'diff_over' => 0],
        ['short' => 0, 'over' => 50, 'days' => 1],
        ['remaining' => 50000, 'overdue' => 12000, 'count' => 15, 'overdue_count' => 4],
        20
    );
    $xrows = CashLedger::payloadRows($pl);
    if ($pl['tahsilat_top'] !== 10000.0 || $pl['iade_top'] !== 500.0 || $pl['gider_top'] !== 4000.0 || $pl['maas_top'] !== 3000.0 || count($xrows) < 10) {
        $errors[] = 'buildPayload / payloadRows aylık döküm toplamları hatalı.';
    }

    // 60.5 Rotalar, migrasyon kartı, görünümler ve güvenlik
    $routes = $src('config/routes.php');
    foreach (['/panel/kasa/devir', '/panel/kasa/kor-sayim', '/panel/kasa/aylik', '/panel/kasa/aylik/{ym}', '/panel/kasa/aylik/{ym}/kapat', '/panel/kasa/aylik/{ym}/ac', '/panel/kasa/aylik/{ym}/yazdir'] as $r) {
        if (!str_contains($routes, $r)) {
            $errors[] = "config/routes.php: {$r} rotası yok.";
        }
    }
    $sa = $src('app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'cash_ledger'") || !str_contains($sa, 'CashLedger::apply($db)')) {
        $errors[] = 'SuperAdminController: cash_ledger migrasyon kartı yok.';
    }
    foreach (['app/panel/views/finance/cash_closed_today.php', 'app/panel/views/finance/cash_monthly.php', 'app/panel/views/finance/cash_monthly_print.php'] as $v) {
        if (!is_file(APP_ROOT . '/' . $v)) {
            $errors[] = "Eksik görünüm: {$v}";
        }
    }
    if (!str_contains($src('panel/index.php'), 'core/CashLedger.php')) {
        $errors[] = 'panel/index.php: CashLedger.php yüklenmemiş.';
    }
    if (!str_contains($src('config/navigation.php'), "'/panel/kasa/aylik'")) {
        $errors[] = 'config/navigation.php: Aylık Döküm menü girişi yok.';
    }

    return ['errors' => $errors, 'note' => 'daySummary devir, handoverPlan, tarih/hareket kısıtları, aylık döküm payload/Excel, rotalar, migrasyon kartı ve görünümler denetlendi'];
});

// =========================================================================
// 65. Öğrenci & Veli Ders Programı kararlılık testleri
// =========================================================================
$runSection(65, 'Öğrenci & Veli Ders Programı: dönem/şube çözümü, kapsam, boş hücreler, tema ve mobil', function (): array {
    require_once APP_ROOT . '/core/ScheduleGrid.php';
    // Kurum adı veritabanından okunmasın
    require_once APP_ROOT . '/core/SystemSettings.php';
    $ssRows = new \ReflectionProperty(SystemSettings::class, 'rows');
    $ssRows->setAccessible(true);
    $ssRows->setValue(null, []);
    $errors = [];
    require_once APP_ROOT . '/app/panel/controllers/ScheduleController.php';
    require_once APP_ROOT . '/core/DersProgramiYayin.php';

    $db = new \PDO('sqlite::memory:');
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    if (method_exists($db, 'sqliteCreateFunction')) {
        $db->sqliteCreateFunction('CONCAT', static fn (...$a): string => implode('', $a));
    }
    $db->exec("
        CREATE TABLE classes (id INT, name TEXT, academic_year TEXT, is_active INT);
        CREATE TABLE class_enrollments (id INT, student_id INT, class_id INT, term_id INT, enrolled_at TEXT, left_at TEXT);
        CREATE TABLE courses (id INT, name TEXT, color_hex TEXT);
        CREATE TABLE users (id INT, first_name TEXT, last_name TEXT);
        CREATE TABLE class_schedules (id INTEGER PRIMARY KEY, class_id INT, course_id INT, teacher_id INT, day_of_week INT, time_start TEXT, time_end TEXT, classroom TEXT, academic_year TEXT, is_active INT);

        INSERT INTO classes VALUES
            (10,'11-A','2025-2026',1),
            (11,'11-B','2025-2026',1),
            (20,'12-A','2026-2027',1),
            (30,'PASIF','2025-2026',0);

        -- Öğrenci 100: aktif dönem (term 1, 11-A) + erken kayıt (term 2, 12-A, daha yeni tarihli)
        -- Öğrenci 101: yalnız eski/pasif kayıtları var
        -- Öğrenci 102: yalnız gelecek dönem kaydı var (tercih edilen dönemde kaydı yok → yedek dönüş)
        -- Öğrenci 103: şube kaydı yok
        INSERT INTO class_enrollments VALUES
            (1, 100, 10, 1, '2025-09-01', NULL),
            (2, 100, 20, 2, '2026-04-01', NULL),
            (3, 101, 30, 1, '2025-09-01', NULL),
            (4, 101, 10, 1, '2025-08-01', '2025-08-15'),
            (5, 102, 20, 2, '2026-04-01', NULL);

        INSERT INTO courses VALUES (1,'MATEMATİK','#1e3a8a'),(2,'','#f00');
        INSERT INTO users VALUES (5,'ALİ','VELİ'),(6,NULL,NULL);

        -- 11-A (2025-2026): normal ders, ortak ders (11-B ile aynı saat), öğretmensiz/ders adı boş satır, eski yıl satırı, pasif satır
        INSERT INTO class_schedules (id,class_id,course_id,teacher_id,day_of_week,time_start,time_end,classroom,academic_year,is_active) VALUES
            (1, 10, 1, 5, 1, '09:00:00', '09:40:00', 'B-12', '2025-2026', 1),
            (2, 11, 1, 5, 1, '09:00:00', '09:40:00', 'B-12', '2025-2026', 1),
            (3, 10, 2, 0, 1, '09:00',    '09:40',    '',     '2025-2026', 1),
            (4, 10, 99, 6, 2, '10:00:00', '10:40:00', NULL,  '2025-2026', 1),
            (5, 10, 1, 5, 1, '11:00:00', '11:40:00', NULL,   '2024-2025', 1),
            (6, 10, 1, 5, 1, '12:00:00', '12:40:00', NULL,   '2025-2026', 0);
    ");

    // 1. Aktif şube çözümü (erken kayıt koruması + pasif şube/ayrılmış kayıt elemesi)
    $c100 = ScheduleController::resolveStudentClass($db, 100, 1);
    if (($c100['class_id'] ?? 0) !== 10 || ($c100['term_id'] ?? 0) !== 1) {
        $errors[] = 'Erken kayıtlı öğrenci tercih edilen aktif dönemin şubesini (11-A) almalı: ' . json_encode($c100);
    }
    if (ScheduleController::resolveStudentClass($db, 101, 1) !== null) {
        $errors[] = 'Pasif şube veya left_at dolu kayıt aktif şube sayılmamalı.';
    }
    $c102 = ScheduleController::resolveStudentClass($db, 102, 1);
    if (($c102['class_id'] ?? 0) !== 20) {
        $errors[] = 'Tercih edilen dönemde kaydı olmayan öğrenci en son aktif şubesine düşmeli.';
    }
    if (ScheduleController::resolveStudentClass($db, 103, 1) !== null) {
        $errors[] = 'Şube kaydı olmayan öğrenci null dönmeli.';
    }

    // 2. Öğrenci/Veli ortak program satırları (dönem süzgeci, ortak ders tekilliği, LEFT JOIN)
    $rows = ScheduleController::studentRows($db, 10, null, '2025-2026');
    $ids  = array_map('intval', array_column($rows, 'id'));
    if ($ids !== [1, 3, 4]) {
        $errors[] = 'studentRows yalnız şubenin ilgili dönemdeki aktif satırlarını (eksik öğretmen/ders dahil) döndürmeli: ' . json_encode($ids);
    }
    $day1 = ScheduleController::studentRows($db, 10, null, '2025-2026', 1);
    if (array_map('intval', array_column($day1, 'id')) !== [1, 3]) {
        $errors[] = 'studentRows gün filtresi yalnız o günün derslerini döndürmeli.';
    }
    foreach ($rows as $r) {
        if (!is_string($r['course_name']) || !is_string($r['teacher_name'])) {
            $errors[] = 'studentRows course_name/teacher_name asla NULL olmamalı.';
            break;
        }
    }

    // 3. Güvenli hex renk normalizasyonu
    if (ScheduleController::normalizeHex('#2563EB') !== '#2563eb'
        || ScheduleController::normalizeHex('#f0A') !== '#ff00aa'
        || ScheduleController::normalizeHex('') !== '#2563eb'
        || ScheduleController::normalizeHex(null, '#0d6efd') !== '#0d6efd'
        || ScheduleController::normalizeHex('not-a-color') !== '#2563eb') {
        $errors[] = 'normalizeHex 6 hane, 3 hane genişletme ve geçersiz/boş yedek davranışını sağlamalı.';
    }

    // 4. Görünüm render testi (PHP 8.3 uyarısı yok, saat biçimi farkında hücre kaybı yok, tema & mobil kuralları)
    $phpWarns = [];
    $prevHandler = set_error_handler(static function (int $no, string $str, string $file, int $line) use (&$phpWarns): bool {
        $phpWarns[] = "[$no] $str ($file:$line)";
        return true;
    });
    try {
        $schedule = [];
        foreach ($rows as $r) {
            $schedule[(int) $r['day_of_week']][] = $r;
        }
        $dayNames = [1=>'Pazartesi',2=>'Salı',3=>'Çarşamba',4=>'Perşembe',5=>'Cuma',6=>'Cumartesi',7=>'Pazar'];
        $base = '';
        $render = static function (string $file, array $vars): string {
            extract($vars, EXTR_SKIP);
            $base = '';
            ob_start();
            include $file;
            return (string) ob_get_clean();
        };

        $stuHtml = $render(APP_ROOT . '/app/panel/views/schedule/index.php', [
            'ownView' => false, 'studentView' => true, 'studentClassName' => '11-A',
            'pendingVersion' => ['applies' => '01.02.2027'],
            'classes' => [], 'teachers' => [], 'courses' => [],
            'schedule' => $schedule, 'dayNames' => $dayNames,
            'classId' => 10, 'teacherId' => 0, 'academicYear' => '2025-2026',
            'conflicts' => 0, 'canManage' => false, 'canCreate' => false, 'canDelete' => false,
            'dpLocked' => true, 'dpCanOpen' => false,
        ]);
        if (str_contains($stuHtml, '— Sınıf Seçin —') || str_contains($stuHtml, 'Ders Programı</strong> modülünden')) {
            $errors[] = 'Öğrenci görünümünde yönetici filtre formu veya dpLocked uyarısı görünmemeli.';
        }
        if (!str_contains($stuHtml, 'Ders Programım') || !str_contains($stuHtml, '01.02.2027')) {
            $errors[] = 'Öğrenci görünümünde «Ders Programım» başlığı ve bekleyen yayın tarihi bandı olmalı.';
        }
        $gPos = strpos($stuHtml, 'class="sch-desktop-grid"');
        if ($gPos === false || str_contains($stuHtml, 'Ders Listesi') || preg_match_all('/class="schedule-cell[ "]/', $stuHtml) !== 3) {
            $errors[] = 'Masaüstü tabloda 09:00:00 ve 09:00 biçimli tüm ders hücreleri (3 adet) görünmeli.';
        }
        if (str_contains($stuHtml, 'background:18') || str_contains($stuHtml, '#f0018')) {
            $errors[] = 'Boş veya 3 haneli color_hex bozuk CSS üretmemeli.';
        }
        if (!str_contains($stuHtml, '[data-theme="dark"] .sch-course-title')) {
            $errors[] = 'schedule/index.php koyu tema kontrast kuralını içermeli.';
        }

        // Şubesiz ve boş program durumları
        $noClassHtml = $render(APP_ROOT . '/app/panel/views/schedule/index.php', [
            'ownView' => false, 'studentView' => true, 'studentClassName' => '', 'pendingVersion' => null,
            'classes' => [], 'teachers' => [], 'courses' => [], 'schedule' => [], 'dayNames' => $dayNames,
            'classId' => 0, 'teacherId' => 0, 'academicYear' => '2025-2026',
            'conflicts' => 0, 'canManage' => false, 'canCreate' => false, 'canDelete' => false,
            'dpLocked' => true, 'dpCanOpen' => false,
        ]);
        if (!str_contains($noClassHtml, 'Aktif şube kaydı bulunamadı') || str_contains($noClassHtml, 'Sınıf veya öğretmen seçin')) {
            $errors[] = 'Şubesiz öğrenci «Sınıf veya öğretmen seçin» yerine aktif şube kaydı yok mesajı görmeli.';
        }

        $veliHtml = $render(APP_ROOT . '/app/panel/views/veli/schedule.php', [
            'student' => ['id' => 100, 'first_name' => 'AYŞE', 'last_name' => 'YILMAZ', 'class_id' => 10, 'class_name' => '11-A'],
            'linkedChildren' => [], 'activeChildId' => 100,
            'schedule' => $schedule, 'dayNames' => $dayNames, 'totalLessons' => count($rows),
            'academicYear' => '2025-2026', 'pendingVersion' => ['applies' => '01.02.2027'],
        ]);
        $vgPos = strpos($veliHtml, 'class="sch-desktop-grid"');
        if ($vgPos === false || str_contains($veliHtml, 'Tüm Haftalık Dersler') || preg_match_all('/class="schedule-cell[ "]/', $veliHtml) !== 3) {
            $errors[] = 'Veli masaüstü tablosunda 3 ders hücresinin tamamı görünmeli.';
        }
        if (!str_contains($veliHtml, '01.02.2027') || !str_contains($veliHtml, '[data-theme="dark"] .sch-course-title')) {
            $errors[] = 'veli/schedule.php bekleyen yayın bandı ve koyu tema kontrast kurallarını içermeli.';
        }
    } finally {
        restore_error_handler();
    }
    if ($phpWarns) {
        $errors[] = 'Görünüm render sırasında PHP uyarısı: ' . implode(' | ', $phpWarns);
    }

    // 5. Denetleyici tutarlılığı
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    foreach ([
        'app/panel/controllers/ScheduleController.php' => 'self::resolveStudentClass(',
        'app/panel/controllers/VeliController.php'     => 'DersProgramiYayin::activateDue($db)',
        'app/panel/controllers/OgrenciController.php'  => 'ScheduleController::resolveStudentClass(',
        'core/DersProgramiYayin.php'                   => 'function pendingForTerm(',
    ] as $f => $needle) {
        if (!str_contains($src($f), $needle)) {
            $errors[] = "{$f}: {$needle} eksik.";
        }
    }

    return ['errors' => $errors, 'note' => 'Aktif dönem şube seçimi, ortak ders/boş hücre, bekleyen yayın bandı, koyu tema, mobil liste gizleme ve veli eşitlemesi denetlendi'];
});

// =========================================================================
// 66. Haftalık Ders Programı: Admin/Yönetici Sınıf & Öğretmen Sekmeleri
// =========================================================================
$runSection(66, 'Haftalık Ders Programı: Sınıf/Öğretmen sekmeleri, sol liste, mobil seçici ve dönem kapsamı', function (): array {
    $errors = [];
    require_once APP_ROOT . '/app/panel/controllers/ScheduleController.php';

    $db = new \PDO('sqlite::memory:');
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    if (method_exists($db, 'sqliteCreateFunction')) {
        $db->sqliteCreateFunction('CONCAT', static fn (...$a): string => implode('', $a));
    }
    $db->exec("
        CREATE TABLE roles (id INT, name TEXT);
        CREATE TABLE users (id INT, role_id INT, first_name TEXT, last_name TEXT, status TEXT);
        CREATE TABLE classes (id INT, name TEXT, academic_year TEXT, is_active INT);
        CREATE TABLE courses (id INT, name TEXT, color_hex TEXT);
        CREATE TABLE class_schedules (id INTEGER PRIMARY KEY, class_id INT, course_id INT, teacher_id INT, day_of_week INT, time_start TEXT, time_end TEXT, classroom TEXT, academic_year TEXT, is_active INT);

        INSERT INTO roles VALUES (1,'admin'),(3,'ogretmen'),(5,'ogrenci');
        INSERT INTO users VALUES
            (10,3,'ZEYNEP','KAYA','active'),
            (11,3,'AHMET','DEMİR','active'),
            (12,3,'PASİF','HOCA','inactive'),
            (13,5,'ALİ','ÖĞRENCİ','active');
        INSERT INTO classes VALUES
            (1,'10-A','2025-2026',1),
            (2,'9-A','2025-2026',1),
            (3,'11-BOŞ','2025-2026',1),
            (4,'12-ESKİ','2024-2025',1),
            (5,'9-PASİF','2025-2026',0);
        INSERT INTO courses VALUES (1,'MATEMATİK','#2563EB'),(2,'FİZİK','#f0a');
        INSERT INTO class_schedules (class_id,course_id,teacher_id,day_of_week,time_start,time_end,classroom,academic_year,is_active) VALUES
            (2,1,10,1,'09:00:00','09:40:00','A-101','2025-2026',1),
            (1,2,10,2,'10:00','10:40','','2025-2026',1),
            (4,1,11,1,'09:00','09:40','B-1','2024-2025',1),
            (2,1,11,3,'11:00','11:40','','2025-2026',0),
            (5,1,11,4,'12:00','12:40','','2025-2026',1);
    ");

    // 1. adminClasses: yalnız aktif ve dönem içi şubeler, doğal sıralı (9-A < 10-A < 11-BOŞ)
    $cls = ScheduleController::adminClasses($db, null, '2025-2026');
    if (array_column($cls, 'name') !== ['9-A', '10-A', '11-BOŞ']) {
        $errors[] = 'adminClasses yalnız çalışılan dönemdeki aktif şubeleri doğal sırada vermeli.';
    }

    // 2. adminTeachers: yalnız aktif ogretmen rolü
    $tchs = ScheduleController::adminTeachers($db);
    if (array_column($tchs, 'id') !== [11, 10]) {
        $errors[] = 'adminTeachers yalnız aktif öğretmenleri ad sırasıyla vermeli.';
    }

    // 3. adminRows & buildAdminCatalog
    $rows = ScheduleController::adminRows($db, null, '2025-2026');
    if (count($rows) !== 2) {
        $errors[] = 'adminRows yalnız çalışılan dönemdeki aktif ve aktif şubeli 2 dersi döndürmeli.';
    }
    $cat = ScheduleController::buildAdminCatalog($cls, $tchs, $rows);
    $clsById = [];
    foreach ($cat['classes'] as $c) {
        $clsById[$c['id']] = $c;
    }
    if (($clsById[2]['lesson_count'] ?? -1) !== 1 || empty($clsById[2]['has_schedule'])) {
        $errors[] = 'buildAdminCatalog 9-A için lesson_count=1 ve has_schedule=true vermeli.';
    }
    if (($clsById[3]['lesson_count'] ?? -1) !== 0 || !empty($clsById[3]['has_schedule'])) {
        $errors[] = 'buildAdminCatalog 11-BOŞ için lesson_count=0 ve has_schedule=false vermeli.';
    }
    $tById = [];
    foreach ($cat['teachers'] as $t) {
        $tById[$t['id']] = $t;
    }
    if (($tById[10]['lesson_count'] ?? -1) !== 2 || ($tById[11]['lesson_count'] ?? -1) !== 0 || !empty($tById[11]['has_schedule'])) {
        $errors[] = 'buildAdminCatalog öğretmen ders sayılarını (Zeynep=2, Ahmet=0) doğru hesaplamalı.';
    }
    if (($cat['rows'][1]['color_hex'] ?? '') !== '#ff00aa' || ($cat['rows'][0]['time_start'] ?? '') !== '09:00') {
        $errors[] = 'buildAdminCatalog renk hex (#rgb -> #rrggbb) ve saat (HH:MM) biçimini standartlaştırmalı.';
    }

    // 4. resolveAdminSelection
    $defSel = ScheduleController::resolveAdminSelection($cat['classes'], $cat['teachers'], 0, 0);
    if ($defSel !== ['tab' => 'class', 'classId' => 2, 'teacherId' => 0, 'explicit' => false]) {
        $errors[] = 'Parametresiz açılışta Sınıf sekmesi ve ilk şube (9-A, id=2) seçilmeli.';
    }
    $tSel = ScheduleController::resolveAdminSelection($cat['classes'], $cat['teachers'], 0, 10);
    if ($tSel !== ['tab' => 'teacher', 'classId' => 0, 'teacherId' => 10, 'explicit' => true]) {
        $errors[] = '?ogretmen=10 parametresi Öğretmen sekmesini açık seçimle açmalı.';
    }
    $invSel = ScheduleController::resolveAdminSelection($cat['classes'], $cat['teachers'], 999, 0);
    if ($invSel['tab'] !== 'class' || $invSel['classId'] !== 2 || $invSel['explicit'] !== false) {
        $errors[] = 'Geçersiz ?sinif=999 parametresi ilk şubeye düşmeli.';
    }

    // 5. Görünüm render (admin dolu, şube boş, öğretmen boş) + PHP uyarısı yok
    $phpWarns = [];
    set_error_handler(static function (int $no, string $str) use (&$phpWarns): bool {
        $phpWarns[] = "{$no}: {$str}";
        return true;
    });
    try {
        $dayNames = [1=>'Pazartesi',2=>'Salı',3=>'Çarşamba',4=>'Perşembe',5=>'Cuma',6=>'Cumartesi',7=>'Pazar'];
        $render = static function (string $file, array $vars): string {
            extract($vars, EXTR_SKIP);
            $base = '';
            ob_start();
            include $file;
            return (string) ob_get_clean();
        };

        $admHtml = $render(APP_ROOT . '/app/panel/views/schedule/index.php', [
            'ownView' => false, 'studentView' => false, 'studentClassName' => '', 'pendingVersion' => null,
            'classes' => $cat['classes'], 'teachers' => $cat['teachers'], 'courses' => [],
            'schedule' => [1 => [$cat['rows'][0]]], 'dayNames' => $dayNames,
            'classId' => 2, 'teacherId' => 0, 'academicYear' => '2025-2026', 'workingTermId' => 1,
            'activeTab' => 'class', 'hasExplicitQuery' => false, 'adminCatalog' => $cat,
            'conflicts' => 0, 'canManage' => false, 'canCreate' => false, 'canDelete' => false,
            'dpLocked' => true, 'dpCanOpen' => true,
        ]);
        if (!str_contains($admHtml, 'data-sch-tab="class"') || !str_contains($admHtml, 'data-sch-tab="teacher"')) {
            $errors[] = 'Admin görünümünde Sınıf ve Öğretmen sekmeleri olmalı.';
        }
        if (!str_contains($admHtml, 'id="schSidebarList"') || !str_contains($admHtml, 'id="schMobilePicker"') || !str_contains($admHtml, 'is-empty')) {
            $errors[] = 'Admin görünümünde sol liste, mobil açılır kutu ve programsız kayıt için is-empty sınıfı olmalı.';
        }
        if (str_contains($admHtml, '— Sınıf Seçin —') || str_contains($admHtml, 'name="yil"') || str_contains($admHtml, '>Göster</button>')) {
            $errors[] = 'Admin görünümünde eski açılır kutular, Akademik Yıl girişi ve Göster düğmesi kaldırılmış olmalı.';
        }
        if (!str_contains($admHtml, 'Ders Programı</strong> modülünden') || !str_contains($admHtml, 'id="schAdminData"') || !str_contains($admHtml, 'schedule-tabs.js')) {
            $errors[] = 'Admin görünümünde bilgi bandı, JSON veri bloğu ve schedule-tabs.js olmalı.';
        }

        $emptyClsHtml = $render(APP_ROOT . '/app/panel/views/schedule/index.php', [
            'ownView' => false, 'studentView' => false, 'studentClassName' => '', 'pendingVersion' => null,
            'classes' => $cat['classes'], 'teachers' => $cat['teachers'], 'courses' => [],
            'schedule' => [], 'dayNames' => $dayNames,
            'classId' => 3, 'teacherId' => 0, 'academicYear' => '2025-2026', 'workingTermId' => 1,
            'activeTab' => 'class', 'hasExplicitQuery' => true, 'adminCatalog' => $cat,
            'conflicts' => 0, 'canManage' => false, 'canCreate' => false, 'canDelete' => false,
            'dpLocked' => true, 'dpCanOpen' => true,
        ]);
        if (!str_contains($emptyClsHtml, 'Bu şubenin yayında programı yok')) {
            $errors[] = 'Programı olmayan şubede «Bu şubenin yayında programı yok» mesajı görünmeli.';
        }

        $emptyTchHtml = $render(APP_ROOT . '/app/panel/views/schedule/index.php', [
            'ownView' => false, 'studentView' => false, 'studentClassName' => '', 'pendingVersion' => null,
            'classes' => $cat['classes'], 'teachers' => $cat['teachers'], 'courses' => [],
            'schedule' => [], 'dayNames' => $dayNames,
            'classId' => 0, 'teacherId' => 11, 'academicYear' => '2025-2026', 'workingTermId' => 1,
            'activeTab' => 'teacher', 'hasExplicitQuery' => true, 'adminCatalog' => $cat,
            'conflicts' => 0, 'canManage' => false, 'canCreate' => false, 'canDelete' => false,
            'dpLocked' => true, 'dpCanOpen' => true,
        ]);
        if (!str_contains($emptyTchHtml, 'Bu öğretmenin yayında programı yok')) {
            $errors[] = 'Programı olmayan öğretmende «Bu öğretmenin yayında programı yok» mesajı görünmeli.';
        }
    } finally {
        restore_error_handler();
    }
    if ($phpWarns) {
        $errors[] = 'Admin görünümü render sırasında PHP uyarısı: ' . implode(' | ', $phpWarns);
    }

    // 6. JS/CSS statik kontrolleri
    $jsFile  = APP_ROOT . '/assets/panel/js/schedule-tabs.js';
    $cssFile = APP_ROOT . '/assets/panel/css/schedule-tabs.css';
    if (!is_file($jsFile) || !is_file($cssFile)) {
        $errors[] = 'assets/panel/js/schedule-tabs.js veya schedule-tabs.css eksik.';
    } else {
        $jsSrc = (string) file_get_contents($jsFile);
        if (str_contains($jsSrc, '.toUpperCase(')) {
            $errors[] = 'schedule-tabs.js Türkçe büyük harf kuralı gereği ham .toUpperCase() kullanmamalı.';
        }
        if (!str_contains($jsSrc, 'btTrUpper') || !str_contains($jsSrc, 'bt_schedule_admin_sel') || !str_contains($jsSrc, 'pushState')) {
            $errors[] = 'schedule-tabs.js btTrUpper, localStorage hatırlama ve URL senkronu (pushState) içermeli.';
        }
    }

    return ['errors' => $errors, 'note' => 'Admin Sınıf/Öğretmen sekmeleri, dönem kapsamlı katalog, sol/mobil liste, boş durum, URL ve localStorage denetlendi'];
});

// =========================================================================
// 67. Birebir / Etüt 20 Dakikalık Talep & Randevu Sistemi (core/EtutTalep)
// =========================================================================
$runSection(67, 'Birebir / Etüt 20 Dakikalık Talep & Randevu Sistemi', function (): array {
    $errors = [];
    $src = static fn(string $rel): string => (string) file_get_contents(APP_ROOT . '/' . ltrim($rel, '/'));
    require_once APP_ROOT . '/core/EtutTalep.php';

    // 1. Saf 20 dk parçalama, kapalı saat ve meşgul çakışma testi
    $periods = [
        ['no' => 1, 'start' => '09:00', 'end' => '09:40'], // 2 parça: 09:00-09:20, 09:20-09:40
        ['no' => 2, 'start' => '09:45', 'end' => '10:30'], // 2 parça: 09:45-10:05, 10:05-10:25
        ['no' => 3, 'start' => '10:35', 'end' => '11:15'], // kapalı olacak
    ];
    $open = EtutTalep::computeOpenSlots(
        $periods,
        [3],
        [['start' => '09:20', 'end' => '09:40']],
        '2026-12-23',
        '2026-12-22',
        '10:00'
    );
    $starts = array_column($open, 'start');
    if ($starts !== ['09:00', '09:45', '10:05']) {
        $errors[] = 'computeOpenSlots beklenen [09:00, 09:45, 10:05], gelen: ' . implode(',', $starts);
    }

    // Bugün geçmiş saatler elenmeli
    $openToday = EtutTalep::computeOpenSlots($periods, [3], [], '2026-12-22', '2026-12-22', '09:25');
    $startsToday = array_column($openToday, 'start');
    if ($startsToday !== ['09:45', '10:05']) {
        $errors[] = 'Bugün geçmiş saatler elenmeliydi; gelen: ' . implode(',', $startsToday);
    }

    // Geçmiş tarih boş dönmeli
    if (EtutTalep::computeOpenSlots($periods, [], [], '2026-12-21', '2026-12-22', '08:00') !== []) {
        $errors[] = 'Geçmiş tarih için açık saat dönmemeli.';
    }

    // 2. İptal 1 saat kuralı
    $nowTs = strtotime('2026-12-23 09:30:00');
    $c1 = EtutTalep::canCancel('2026-12-23', '10:00:00', 60, false, $nowTs);
    $c2 = EtutTalep::canCancel('2026-12-23', '11:00:00', 60, false, $nowTs);
    $c3 = EtutTalep::canCancel('2026-12-23', '10:00:00', 60, true, $nowTs);
    if ($c1['ok'] || !$c2['ok'] || !$c3['ok']) {
        $errors[] = 'canCancel 1 saat / yönetici istisnası hatalı.';
    }

    // 3. Veli Gelmedi metni & WhatsApp URL (core/Phone::intl)
    $smsTxt = EtutTalep::absentSmsText('ALİ YILMAZ', '2026-12-23', '10:00:00', '10:20:00', 'AYŞE KAYA');
    if (!str_contains($smsTxt, 'ALİ YILMAZ') || !str_contains($smsTxt, '23.12.2026 10:00–10:20') || !str_contains($smsTxt, 'AYŞE KAYA') || !str_contains($smsTxt, 'katılmamıştır')) {
        $errors[] = 'absentSmsText beklenen şablona uymuyor.';
    }
    $waValid = EtutTalep::whatsappUrl('0532 123 45 67', $smsTxt);
    if ($waValid === null || !str_starts_with($waValid, 'https://wa.me/905321234567?text=') || !str_contains($waValid, rawurlencode('ALİ YILMAZ'))) {
        $errors[] = 'whatsappUrl 905321234567?text=... biçiminde üretilmeliydi.';
    }
    if (EtutTalep::whatsappUrl('', $smsTxt) !== null || EtutTalep::whatsappUrl('123', $smsTxt) !== null) {
        $errors[] = 'Geçersiz veya boş telefon için whatsappUrl null dönmeliydi.';
    }

    // 4. SQLite bellek veritabanı ile uçtan uca akış
    if (in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec("
            CREATE TABLE users (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, phone TEXT, status TEXT);
            CREATE TABLE student_guardian_links (id INTEGER PRIMARY KEY, student_id INTEGER, guardian_id INTEGER, is_primary INTEGER);
            CREATE TABLE system_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT);
            CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, type TEXT, title TEXT, body TEXT, action_url TEXT);
            CREATE TABLE dp_tables (id INTEGER PRIMARY KEY, term_id INTEGER, day_count INTEGER, period_count INTEGER);
            CREATE TABLE dp_periods (id INTEGER PRIMARY KEY, table_id INTEGER, kind TEXT, no INTEGER, start_time TEXT, end_time TEXT);
            CREATE TABLE dp_closed (table_id INTEGER, owner_type TEXT, owner_id INTEGER, day_no INTEGER, period_no INTEGER);
            CREATE TABLE class_enrollments (id INTEGER PRIMARY KEY, student_id INTEGER, class_id INTEGER, left_at TEXT);
            CREATE TABLE class_schedules (id INTEGER PRIMARY KEY, class_id INTEGER, course_id INTEGER, teacher_id INTEGER, day_of_week INTEGER, time_start TEXT, time_end TEXT, is_active INTEGER, dp_table_id INTEGER);
            CREATE TABLE etut_requests (
                id INTEGER PRIMARY KEY AUTOINCREMENT, term_id INTEGER, teacher_id INTEGER, student_id INTEGER, course_id INTEGER,
                etut_date TEXT, start_time TEXT, end_time TEXT, status TEXT, requested_by TEXT, created_by INTEGER,
                topic TEXT, teacher_note TEXT, reject_reason TEXT, cancel_reason TEXT, cancelled_by INTEGER, cancelled_at TEXT,
                decided_by INTEGER, decided_at TEXT, reminder_sent_at TEXT, absent_sms_sent_at TEXT, absent_sms_status TEXT,
                created_at TEXT, updated_at TEXT
            );
            CREATE TABLE etut_settings (k TEXT PRIMARY KEY, v TEXT, updated_by INTEGER, updated_at TEXT);
        ");
        $pdo->exec("
            INSERT INTO users VALUES
                (10, 'AYŞE', 'KAYA', '5321112233', 'active'),
                (20, 'ALİ', 'YILMAZ', '5331112233', 'active'),
                (21, 'VELİ', 'DEMİR', '5341112233', 'active'),
                (30, 'FATMA', 'YILMAZ', '05321234567', 'active'),
                (31, 'MEHMET', 'YILMAZ', '', 'active');
            INSERT INTO student_guardian_links VALUES (1, 20, 30, 1), (2, 20, 31, 0);
            INSERT INTO dp_tables VALUES (1, 1, 6, 3);
            INSERT INTO dp_periods VALUES (1, 1, 'saat', 1, '09:00', '09:40'), (2, 1, 'saat', 2, '10:00', '10:40'), (3, 1, 'saat', 3, '11:00', '11:40');
            INSERT INTO dp_closed VALUES (1, 'ogretmen', 10, 3, 3);
            INSERT INTO class_enrollments VALUES (1, 20, 5, NULL);
            INSERT INTO class_schedules VALUES (1, 5, 1, 99, 3, '09:00:00', '09:40:00', 1, 1);
        ");

        // 2026-12-23 Çarşamba (day_no=3): 1. ders öğrencinin dersi var, 3. ders öğretmene kapalı → yalnız 2. ders açık
        $av = EtutTalep::getAvailableSlots($pdo, 10, 20, '2026-12-23', 1, '2026-12-22', '08:00');
        $avStarts = array_column($av['slots'] ?? [], 'start');
        if ($avStarts !== ['10:00', '10:20']) {
            $errors[] = 'SQLite getAvailableSlots beklenen [10:00, 10:20], gelen: ' . implode(',', $avStarts);
        }

        // Öğrenci talebi: pending + TrUpper
        $r1 = EtutTalep::createRequest($pdo, [
            'teacher_id' => 10, 'student_id' => 20, 'etut_date' => '2026-12-23', 'start_time' => '10:00',
            'topic' => 'türev soru çözümü', 'requested_by' => 'student', 'created_by' => 20, 'term_id' => 1,
            'today' => '2026-12-22', 'now_hm' => '08:00',
        ]);
        if (empty($r1['ok']) || ($r1['status'] ?? '') !== 'pending') {
            $errors[] = 'Öğrenci talebi pending oluşmalıydı.';
        }
        $savedTopic = (string) $pdo->query("SELECT topic FROM etut_requests WHERE id = " . (int) ($r1['id'] ?? 0))->fetchColumn();
        if ($savedTopic !== 'TÜREV SORU ÇÖZÜMÜ') {
            $errors[] = 'Konu Türkçe BÜYÜK HARF kaydedilmedi: ' . $savedTopic;
        }

        // Aynı saate ikinci öğrenci çakışma engeli
        $rDup = EtutTalep::createRequest($pdo, [
            'teacher_id' => 10, 'student_id' => 21, 'etut_date' => '2026-12-23', 'start_time' => '10:00',
            'requested_by' => 'student', 'created_by' => 21, 'term_id' => 1,
            'today' => '2026-12-22', 'now_hm' => '08:00',
        ]);
        if (!empty($rDup['ok'])) {
            $errors[] = 'Aynı 20 dk saate ikinci talep engellenmeliydi.';
        }

        // Öğretmen oluşturunca doğrudan onaylı
        $rT = EtutTalep::createRequest($pdo, [
            'teacher_id' => 10, 'student_id' => 20, 'etut_date' => '2026-12-23', 'start_time' => '10:20',
            'requested_by' => 'teacher', 'created_by' => 10, 'term_id' => 1,
            'today' => '2026-12-22', 'now_hm' => '08:00',
        ]);
        if (empty($rT['ok']) || ($rT['status'] ?? '') !== 'approved') {
            $errors[] = 'Öğretmen oluşturduğu etüt doğrudan approved olmalıydı.';
        }

        // Günlük sınır (2) aşımı engeli
        $pdo->exec("DELETE FROM dp_closed");
        $rLim = EtutTalep::createRequest($pdo, [
            'teacher_id' => 10, 'student_id' => 20, 'etut_date' => '2026-12-23', 'start_time' => '11:00',
            'requested_by' => 'student', 'created_by' => 20, 'term_id' => 1,
            'today' => '2026-12-22', 'now_hm' => '08:00',
        ]);
        if (!empty($rLim['ok'])) {
            $errors[] = 'Öğrenci günlük 2 etüt sınırı aşılmamalıydı.';
        }

        // Birden çok veli için WhatsApp bağlantıları (telefonlu → wa.me, telefonsuz → null)
        $gLinks = EtutTalep::guardianWhatsAppLinks($pdo, [
            'id' => (int) ($rT['id'] ?? 0), 'student_id' => 20, 'student_name' => 'ALİ YILMAZ',
            'teacher_name' => 'AYŞE KAYA', 'etut_date' => '2026-12-23', 'start_time' => '10:20:00', 'end_time' => '10:40:00',
        ]);
        if (count($gLinks) !== 2
            || !str_starts_with((string) ($gLinks[0]['wa_url'] ?? ''), 'https://wa.me/905321234567?text=')
            || $gLinks[1]['wa_url'] !== null
        ) {
            $errors[] = 'guardianWhatsAppLinks 2 veli (1 wa.me, 1 null) döndürmeliydi.';
        }

        // SMS kurulu/etkin değilken sendAbsentSms sessizce atlamalı (skipped=true, uyarı yok)
        $smsSkip = EtutTalep::sendAbsentSms($pdo, [
            'id' => (int) ($rT['id'] ?? 0), 'student_id' => 20, 'student_name' => 'ALİ YILMAZ',
            'teacher_name' => 'AYŞE KAYA', 'etut_date' => '2026-12-23', 'start_time' => '10:20:00', 'end_time' => '10:40:00',
        ]);
        if (empty($smsSkip['skipped']) || !empty($smsSkip['ok'])) {
            $errors[] = 'SMS kurulu değilken sendAbsentSms skipped=true dönmeliydi.';
        }

        // Süresi dolan pending otomatik expired + öğrenciye bildirim
        $expCnt = EtutTalep::expireOverduePending($pdo, '2026-12-23', '10:01:00');
        if ($expCnt !== 1) {
            $errors[] = 'expireOverduePending 1 beklerken: ' . $expCnt;
        }
        $expStatus = (string) $pdo->query("SELECT status FROM etut_requests WHERE id = " . (int) ($r1['id'] ?? 0))->fetchColumn();
        if ($expStatus !== 'expired') {
            $errors[] = 'Yanıtsız talep expired olmalıydı; gelen: ' . $expStatus;
        }

        // 15 dk öncesi hatırlatma: iki tarafa da bildirim, ikinci çalışmada tekrar etmez
        $rem1 = EtutTalep::sendDueReminders($pdo, '2026-12-23', '10:10');
        $rem2 = EtutTalep::sendDueReminders($pdo, '2026-12-23', '10:11');
        if ($rem1 !== 1 || $rem2 !== 0) {
            $errors[] = "sendDueReminders beklenen (1, 0), gelen ({$rem1}, {$rem2}).";
        }
        $notifTotal = (int) $pdo->query("SELECT COUNT(*) FROM notifications")->fetchColumn();
        if ($notifTotal < 3) {
            $errors[] = 'Bildirim sayısı yetersiz (beklenen >=3): ' . $notifTotal;
        }

        // Ayarlar sınırlandırma
        $savedCfg = EtutTalep::saveSettings($pdo, ['remind_enabled' => '1', 'remind_minutes' => 30, 'daily_limit' => 3, 'pending_limit' => 4, 'cancel_before_minutes' => 90], 1);
        if ($savedCfg['remind_minutes'] !== 30 || $savedCfg['daily_limit'] !== 3 || $savedCfg['cancel_before_minutes'] !== 90) {
            $errors[] = 'saveSettings değerleri doğru kaydedilmedi.';
        }
    }

    // 5. Statik rota, yetki, migrasyon, CSRF/SubmitGuard, WhatsApp kartı, cron ve görünüm denetimleri
    $routesSrc = $src('config/routes.php');
    foreach (['/panel/etut/acik-saatler', '/panel/etut/talep-olustur', '/panel/etut/talep/{id}/onayla', '/panel/etut/talep/{id}/reddet', '/panel/etut/talep/{id}/gelmedi-sms', '/panel/etut/talep/{id}/iptal', '/panel/etut/ayarlar'] as $r) {
        if (!str_contains($routesSrc, "'{$r}'")) {
            $errors[] = "config/routes.php: {$r} rotası eksik.";
        }
    }
    if (!str_contains($src('core/PermissionCatalog.php'), "'etut_settings'")) {
        $errors[] = 'core/PermissionCatalog.php: etut_settings yetkisi eksik.';
    }
    if (!str_contains($src('app/panel/controllers/SuperAdminController.php'), "'etut_talep'")) {
        $errors[] = 'SuperAdminController.php: etut_talep migrasyon kartı eksik.';
    }
    $ctrlSrc = $src('app/panel/controllers/EtutController.php');
    if (!preg_match('/function createRequest.*?CSRF::verifyOrFail\(\);\s*SubmitGuard::once\(\);/s', $ctrlSrc)) {
        $errors[] = 'EtutController::createRequest içinde CSRF + SubmitGuard::once() olmalı.';
    }
    if (!str_contains($ctrlSrc, "'/panel/etut?gelmedi_id='")) {
        $errors[] = 'EtutController: Gelmedi sonrası WhatsApp kartı için ?gelmedi_id= yönlendirmesi eksik.';
    }
    $mgrSrc = $src('app/panel/views/etut/talep_manage.php');
    if (!str_contains($mgrSrc, 'etutAbsentWaCard') || !str_contains($mgrSrc, 'Velinin telefonu kayıtlı değil')) {
        $errors[] = 'talep_manage.php: kalıcı WhatsApp kartı veya telefonsuz veli metni eksik.';
    }
    if (!file_exists(APP_ROOT . '/scripts/etut_reminders_cron.php') || !str_contains($src('scripts/etut_reminders_cron.php'), 'EtutTalep::runCron')) {
        $errors[] = 'scripts/etut_reminders_cron.php eksik veya EtutTalep::runCron çağırmıyor.';
    }
    foreach (['app/panel/views/etut/talep_student.php', 'app/panel/views/etut/talep_manage.php', 'app/panel/views/etut/talep_parent.php'] as $vf) {
        if (!file_exists(APP_ROOT . '/' . $vf)) {
            $errors[] = "{$vf} görünüm dosyası eksik.";
        }
    }

    return ['errors' => $errors, 'note' => '20 dk parçalama, kapalı saat/ders çakışması, kilitli talep, sınırlar, süre dolumu, hatırlatma, WhatsApp düğmesi, koşullu SMS, rotalar, kart ve görünümler denetlendi'];
});

// =========================================================================
// 68. Devamsızlık modülü denetimi (v82)
// =========================================================================
$runSection(68, 'Devamsızlık: yinelenmeyen bildirim, doğru sayım, sekme gizliliği (v82)', function (): array {
    require_once APP_ROOT . '/core/AttendanceNotify.php';
    require_once APP_ROOT . '/app/panel/controllers/AttendanceController.php';
    $errors = [];
    $eq = static function (string $what, mixed $got, mixed $want) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = $what . ': beklenen ' . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };
    $subj = AttendanceNotify::subject('ALİ ŞAHİN', '2026-12-22', '09:00:00', 'MATEMATİK');
    $eq('konu', $subj, 'ALİ ŞAHİN, 22.12.2026 09:00 MATEMATİK');
    foreach (['absent', 'late'] as $st) {
        $eq("SMS türü {$st}", AttendanceNotify::kindOf(AttendanceNotify::smsText(AttendanceNotify::message('ALİ ŞAHİN', $subj, $st)['body'])), $st);
    }
    $eq('SMS türü (v110 öncesi düzeltme)', AttendanceNotify::kindOf('Sayın Veli, ALİ ŞAHİN, 22.12.2026 09:00 MATEMATİK ders kaydı düzeltildi: derse katılmıştır.'), 'ok');
    // Bildirim: yalnız durum değişince
    foreach ([[null, 'absent', true], ['absent', 'absent', false], ['late', 'late', false], ['late', 'absent', true], ['absent', 'present', false],
              ['absent', 'excused', false], ['excused', 'absent', true], [null, 'present', false], ['present', 'excused', false]] as [$o, $n, $w]) {
        $eq('bildirim ' . ($o ?? '-') . "→{$n}", AttendanceNotify::needsNotice($o, $n), $w);
    }
    // SMS: aynı durum bir kez; gitmemiş SMS yeniden denenir; «katıldı» için hiç gitmez (v110)
    foreach ([[null, 'absent', true], ['absent', 'absent', false], ['ok', 'absent', true], ['late', 'absent', true], ['absent', 'present', false], [null, 'present', false], [null, 'excused', false]] as [$l, $n, $w]) {
        $eq('sms ' . ($l ?? '-') . "→{$n}", AttendanceNotify::needsSms($l, $n), $w);
    }
    $sms = AttendanceNotify::smsText(AttendanceNotify::message('ALİ ŞAHİN', $subj, 'absent')['body']);
    $log = [['phone' => '05321234567', 'message' => $sms, 'created_at' => '2026-12-22 09:15:00']];
    $eq('son SMS (aynı ders)', AttendanceNotify::lastSent($log, '5321234567', $subj)['created_at'] ?? null, '2026-12-22 09:15:00');
    $eq('son SMS (aynı adlı öteki ders)', AttendanceNotify::lastSent($log, '5321234567', AttendanceNotify::subject('ALİ ŞAHİN', '2026-12-22', '10:40:00', 'MATEMATİK')), null);
    $eq('SMS velisi', AttendanceNotify::smsGuardian([['id' => 1, 'phone' => '02421112233'], ['id' => 2, 'phone' => '5321234567']])['id'] ?? null, 2);
    // Oran: geç gelen katılmış sayılır
    $eq('oran', attendance_rate(7, 2, 10), 90);
    $eq('oran ondalık', attendance_rate(1, 1, 3, 1), 66.7);
    $eq('oran kayıtsız', attendance_rate(0, 0, 0), null);
    // Kayıt mesajı ulaşılamayan veliyi gizlemez
    $msg = AttendanceController::saveMessage(['present' => 3, 'absent' => 2, 'late' => 0, 'excused' => 1],
        ['notified' => 1, 'sms' => 0, 'sms_wanted' => 1, 'no_phone' => ['ALİ ŞAHİN'], 'no_guardian' => ['AYŞE KAYA'], 'reason' => 'Servis kapalı.']);
    foreach (['3 katıldı', '2 gelmedi', '1 mazeretli', '1 SMS gönderilemedi (Servis kapalı)', 'cep telefonu kayıtlı değil: ALİ ŞAHİN', 'aktif velisi yok: AYŞE KAYA'] as $needle) {
        if (!str_contains($msg, $needle)) {
            $errors[] = "Kayıt mesajında «{$needle}» yok: {$msg}";
        }
    }
    // Bir günde birden çok ders: çizelge son dersin durumuyla ötekileri ezmemeli
    $printSrc = (string) file_get_contents(APP_ROOT . '/app/panel/views/print/yoklama.php');
    if (!str_contains($printSrc, "\$day['absent']") || str_contains($printSrc, "=== 'absent') \$absCount++")) {
        $errors[] = 'Yoklama çizelgesi günün tüm derslerini saymalı.';
    }
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    foreach ([
        ['app/panel/controllers/StudentController.php', "isset(\$this->cardTabs()[\$tab])", 'gizli sekme adresle açılmamalı'],
        ['app/panel/controllers/AttendanceController.php', 'GET_LOCK', 'aynı anda kayıt kilidi'],
        ['app/panel/controllers/AttendanceController.php', 'COUNT(DISTINCT CASE WHEN ar.status', 'risk gün sayısıyla ölçülmeli'],
        ['app/panel/controllers/RehberlikController.php', 'COUNT(DISTINCT s.session_date) AS absent_days', 'rehberlik riski gün sayısıyla ölçülmeli'],
        ['app/panel/views/attendance/form.php', 'name="session_version"', 'form sürümü gönderilmeli'],
        ['app/panel/views/attendance/summary.php', 'name="record_id"', 'SMS Bildir tıklanan dersi göndermeli'],
        ['middleware/RoleMiddleware.php', '/panel/yoklama/uyar', 'muhasebe tabanlı özel rol muafiyeti'],
        ['panel/index.php', 'AttendanceNotify.php', 'sınıf yüklenmeli'],
    ] as [$f, $needle, $why]) {
        if (!str_contains($src($f), $needle)) {
            $errors[] = "{$f}: {$why}.";
        }
    }
    return ['errors' => $errors, 'note' => 'Bildirim/SMS tekrar kuralı, oran, kayıt mesajı ve gizlilik denetlendi'];
});

// =========================================================================
// 69. Çöp Kutusu: pasif kullanıcıyı kalıcı silme & anonimleştirme
// =========================================================================
$runSection(69, 'Çöp Kutusu: pasif kullanıcı kalıcı silme (bağlı kayıt yoksa) ve anonimleştirme', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/UserPurge.php';

    // 1. Saf yardımcılar
    foreach (['user_id', 'student_id', 'teacher_id', 'guardian_id', 'advisor_teacher_id', 'counselor_id',
              'sender_id', 'recipient_id', 'author_id', 'created_by', 'warned_by', 'finalized_by', 'payer_user_id'] as $c) {
        if (!UserPurge::columnLooksLikeUserRef($c)) {
            $errors[] = "{$c} kullanıcı bağı sayılmalı.";
        }
    }
    foreach (['id', 'class_id', 'course_id', 'term_id', 'parent_id', 'role_id', 'schedule_id', 'installment_id', 'nearby'] as $c) {
        if (UserPurge::columnLooksLikeUserRef($c)) {
            $errors[] = "{$c} kullanıcı bağı sayılmamalı.";
        }
    }
    if (UserPurge::anonUsername(42) !== 'silinmis_42' || !UserPurge::isAnonymized(['id' => 42, 'username' => 'silinmis_42'])
        || UserPurge::isAnonymized(['id' => 43, 'username' => 'silinmis_42'])) {
        $errors[] = 'Anonim kullanıcı adı / tanıma hatalı.';
    }
    if (!UserPurge::isAuthAction('LOGIN_SUCCESS') || !UserPurge::isAuthAction('password_change') || UserPurge::isAuthAction('FINANCE_PAYMENT')) {
        $errors[] = 'Oturum/şifre olayları ayrılmalı, iş olayları ayrılmamalı.';
    }
    if (UserPurge::photoFile('uploads/students/stu_1_ab.jpg', '/k') !== '/k/uploads/students/stu_1_ab.jpg'
        || UserPurge::photoFile('../config/database.php', '/k') !== null
        || UserPurge::photoFile('uploads/students/../x.php', '/k') !== null
        || UserPurge::photoFile('uploads/other/a.jpg', '/k') !== null) {
        $errors[] = 'Fotoğraf yolu yalnız uploads/students altındaki tek dosyayı kabul etmeli.';
    }
    if (UserPurge::blankValue(['nullable' => true], 5) !== null
        || UserPurge::blankValue(['nullable' => false, 'type' => 'varchar'], 5) !== ''
        || UserPurge::blankValue(['nullable' => false, 'type' => 'varchar', 'unique' => true, 'len' => 20], 5) !== 'x5'
        || UserPurge::blankValue(['nullable' => false, 'type' => 'date'], 5) !== false) {
        $errors[] = 'Temizlenen kolon değeri (NULL / boş / tekil işaret / atla) hatalı.';
    }
    $sum = UserPurge::summarize([
        ['table' => 'payments', 'column' => 'student_id', 'label' => 'Ödemeler', 'count' => 2, 'own' => false],
        ['table' => 'payments', 'column' => 'created_by', 'label' => 'Ödemeler', 'count' => 1, 'own' => false],
        ['table' => 'notifications', 'column' => 'user_id', 'label' => 'notifications', 'count' => 9, 'own' => true],
    ]);
    if (count($sum['blocking']) !== 1 || $sum['blocking'][0]['count'] !== 3 || count($sum['own']) !== 1
        || UserPurge::reasonText($sum['blocking']) !== 'Ödemeler (3)') {
        $errors[] = 'Bağlı kayıt özeti aynı tabloyu tek satırda toplamalı, kişisel satırları engel saymamalı.';
    }

    // 2. SQLite ile silme / anonimleştirme
    $db = new \PDO('sqlite::memory:');
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $db->exec("
        CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT UNIQUE, first_name TEXT, last_name TEXT, email TEXT,
                            phone TEXT, tc_no TEXT, password_hash TEXT, status TEXT, session_version INT DEFAULT 1,
                            pin_hash TEXT, created_by INT);
        CREATE TABLE student_profiles (user_id INT, anne_adi TEXT, address TEXT, photo_path TEXT, school_grade TEXT);
        CREATE TABLE notifications (id INTEGER PRIMARY KEY, user_id INT);
        CREATE TABLE payments (id INTEGER PRIMARY KEY, student_id INT, payer_name TEXT);
        CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, user_id INT, action TEXT);
        INSERT INTO users (id, username, first_name, last_name, email, phone, tc_no, password_hash, status, created_by) VALUES
            (1,'admin','ADMİN','YÖNETİCİ','a@x','5320000001',NULL,'h','active',NULL),
            (2,'5320000002','ALİ','VELİ','b@x','5320000002','12345678901','h','passive',1),
            (3,'5320000003','AYŞE','KAYA','c@x','5320000003','10987654321','h','passive',1),
            (4,'5320000004','CAN','AK',NULL,'5320000004',NULL,'h','active',NULL),
            (5,'5320000005','DEFNE','SU',NULL,'5320000005',NULL,'h','passive',5);
        INSERT INTO student_profiles VALUES (2,'FATMA','MANAVGAT','uploads/students/stu_2.jpg','10'),
                                            (3,'ZEYNEP','SİDE','uploads/students/stu_3.jpg','11');
        INSERT INTO notifications (user_id) VALUES (2),(2),(3);
        INSERT INTO payments (student_id, payer_name) VALUES (3,'AYŞE KAYA');
        INSERT INTO audit_logs (user_id, action) VALUES (2,'LOGIN_SUCCESS'),(5,'LOGIN_FAILED');
    ");
    $refs = [
        UserPurge::ref('users', 'created_by'),
        UserPurge::ref('student_profiles', 'user_id'),
        UserPurge::ref('notifications', 'user_id'),
        UserPurge::ref('payments', 'student_id'),
        UserPurge::ref('audit_logs', 'user_id'),
    ];
    $counts = UserPurge::counts($db, $refs, [2, 3, 5]);
    if (UserPurge::summarize($counts[2])['blocking'] !== []) {
        $errors[] = 'Yalnız kişisel satırları ve giriş kaydı olan kullanıcı engelsiz sayılmalı.';
    }
    if (UserPurge::reasonText(UserPurge::summarize($counts[3])['blocking']) !== 'Ödemeler (1)') {
        $errors[] = 'Ödemesi olan kullanıcı «Ödemeler (1)» ile engellenmeli.';
    }
    if (UserPurge::summarize($counts[5])['blocking'] !== []) {
        $errors[] = 'Kullanıcının kendine işaret eden created_by satırı engel sayılmamalı.';
    }
    $bad = UserPurge::counts($db, [['table' => 'olmayan_tablo', 'column' => 'user_id', 'label' => 'X', 'own' => false, 'where' => '']], [2]);
    if (UserPurge::reasonText(UserPurge::summarize($bad[2])['blocking']) !== 'X (denetlenemedi)') {
        $errors[] = 'Sorgusu çalışmayan bağ silmeyi engellemeli.';
    }

    $r3 = UserPurge::purge($db, 3, $refs);
    if ($r3['ok'] || (int) $db->query('SELECT COUNT(*) FROM users WHERE id = 3')->fetchColumn() !== 1
        || (int) $db->query('SELECT COUNT(*) FROM notifications WHERE user_id = 3')->fetchColumn() !== 1) {
        $errors[] = 'Bağlı kaydı olan kullanıcı ve satırları silinmemeli.';
    }
    $r4 = UserPurge::purge($db, 4, $refs);
    if ($r4['ok'] || (int) $db->query('SELECT COUNT(*) FROM users WHERE id = 4')->fetchColumn() !== 1) {
        $errors[] = 'Aktif kullanıcı kalıcı silinmemeli.';
    }
    $r2 = UserPurge::purge($db, 2, $refs);
    if (!$r2['ok'] || $r2['photo'] !== 'uploads/students/stu_2.jpg'
        || (int) $db->query('SELECT COUNT(*) FROM users WHERE id = 2')->fetchColumn() !== 0
        || (int) $db->query('SELECT COUNT(*) FROM notifications WHERE user_id = 2')->fetchColumn() !== 0
        || (int) $db->query('SELECT COUNT(*) FROM student_profiles WHERE user_id = 2')->fetchColumn() !== 0
        || (int) $db->query('SELECT COUNT(*) FROM audit_logs WHERE user_id = 2')->fetchColumn() !== 1) {
        $errors[] = 'Bağlı kaydı olmayan pasif kullanıcı kişisel satırlarıyla silinmeli, işlem geçmişi kalmalı.';
    }

    $userMeta = [];
    foreach (['username', 'first_name', 'last_name', 'password_hash', 'status', 'session_version'] as $c) {
        $userMeta[$c] = ['nullable' => false, 'type' => 'varchar'];
    }
    $userMeta['email']   = ['nullable' => true, 'type' => 'varchar'];
    $userMeta['phone']   = ['nullable' => false, 'type' => 'varchar', 'unique' => true, 'len' => 20];
    $userMeta['tc_no']   = ['nullable' => true, 'type' => 'varchar'];
    $userMeta['pin_hash'] = ['nullable' => true, 'type' => 'varchar'];
    $profMeta = [
        'anne_adi'   => ['nullable' => true, 'type' => 'varchar'],
        'address'    => ['nullable' => false, 'type' => 'text'],
        'photo_path' => ['nullable' => true, 'type' => 'varchar'],
    ];
    $ra = UserPurge::anonymize($db, 3, $refs, $userMeta, $profMeta, 'YENI_HASH');
    $u = $db->query('SELECT * FROM users WHERE id = 3')->fetch(\PDO::FETCH_ASSOC);
    $p = $db->query('SELECT * FROM student_profiles WHERE user_id = 3')->fetch(\PDO::FETCH_ASSOC);
    if ($u['username'] !== 'silinmis_3' || $u['first_name'] !== 'SİLİNMİŞ' || $u['last_name'] !== 'KULLANICI'
        || $u['email'] !== null || $u['phone'] !== 'x3' || $u['tc_no'] !== null || $u['password_hash'] !== 'YENI_HASH'
        || $u['status'] !== 'passive' || (int) $u['session_version'] !== 2) {
        $errors[] = 'Anonimleştirme kullanıcı satırını temizlememiş: ' . json_encode($u, JSON_UNESCAPED_UNICODE);
    }
    if (!$p || $p['anne_adi'] !== null || $p['address'] !== '' || $p['photo_path'] !== null || $p['school_grade'] !== '11'
        || $ra['photo'] !== 'uploads/students/stu_3.jpg') {
        $errors[] = 'Anonimleştirme öğrenci profilinde kişisel alanları temizlemeli, sınıf bilgisini korumalı.';
    }
    if ((int) $db->query('SELECT COUNT(*) FROM payments WHERE student_id = 3')->fetchColumn() !== 1
        || (int) $db->query('SELECT COUNT(*) FROM notifications WHERE user_id = 3')->fetchColumn() !== 0) {
        $errors[] = 'Anonimleştirme ödemeleri korumalı, bildirimleri silmeli.';
    }
    try {
        UserPurge::anonymize($db, 4, $refs, $userMeta, $profMeta, 'H');
        $errors[] = 'Aktif kullanıcı anonimleştirilmemeli.';
    } catch (\RuntimeException $e) {
        // beklenen
    }
    if ($db->query("SELECT username FROM users WHERE id = 4")->fetchColumn() !== '5320000004') {
        $errors[] = 'Reddedilen anonimleştirme kullanıcı satırını değiştirmemeli.';
    }

    // 3. Denetleyici, rota ve görünüm
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    $ctl = $src('app/panel/controllers/SuperAdminController.php');
    $routes = $src('config/routes.php');
    $view = $src('app/panel/views/super_admin/trash.php');
    if (str_contains($ctl, 'kalıcı olarak silinemez.')) {
        $errors[] = 'Eski «kullanıcı silinemez» engeli kaldırılmalı.';
    }
    foreach (['private function purgeUser(', 'public function anonymizeUser(', 'UserPurge::isAnonymized($row)',
              'Auth::revokeUserSessions($id)', "'USER_ANONYMIZE'", 'AccountPassword::unknownHash()'] as $needle) {
        if (!str_contains($ctl, $needle)) {
            $errors[] = "SuperAdminController: {$needle} eksik.";
        }
    }
    if (preg_match('/function anonymizeUser\(.*?\{\s*Auth::requireRole\(\'admin\'\);\s*CSRF::verifyOrFail\(\);/s', $ctl) !== 1) {
        $errors[] = 'anonymizeUser önce admin rolünü ve CSRF jetonunu denetlemeli.';
    }
    if (!preg_match("#/panel/super-admin/cop/kullanici-anonim',\s*'SuperAdminController@anonymizeUser',\s*\['auth', 'role:admin'\]#", $routes)) {
        $errors[] = 'Anonimleştirme rotası role:admin ile tanımlı olmalı.';
    }
    foreach (['cop/kullanici-anonim', 'Anonimleştir', 'Bağlı Kayıtlar', 'disabled', 'UserPurge::reasonText', 'confirm('] as $needle) {
        if (!str_contains($view, $needle)) {
            $errors[] = "trash.php: {$needle} eksik.";
        }
    }
    if (!str_contains($src('panel/index.php'), "core/UserPurge.php")) {
        $errors[] = 'panel/index.php UserPurge.php dosyasını yüklemeli.';
    }

    return ['errors' => $errors, 'note' => 'Bağlı kayıt sayımı, kalıcı silme, anonimleştirme, foto yolu ve rota/yetki denetlendi'];
});

// =========================================================================
// 70. Yazarak aranan öğrenci seçimi (Birebir / Etüt)
// =========================================================================
$runSection(70, 'Birebir / Etüt: öğretmen ve öğrenci kutuları yazılabilir ve listeden seçilebilir', function (): array {
    $errors = [];
    $view = (string) file_get_contents(APP_ROOT . '/app/panel/views/etut/talep_manage.php');
    $js = (string) @file_get_contents(APP_ROOT . '/assets/panel/js/searchable-select.js');
    if (preg_match('/<select name="student_id" id="etutMgrStudent"[^>]*data-aranabilir/', $view) !== 1) {
        $errors[] = 'talep_manage.php: öğrenci seçimi data-aranabilir olmalı.';
    }
    if (preg_match('/<select name="teacher_id" id="etutMgrTeacher"[^>]*data-aranabilir/', $view) !== 1) {
        $errors[] = 'talep_manage.php: öğretmen seçimi data-aranabilir olmalı.';
    }
    if (!str_contains($view, 'searchable-select.js')) {
        $errors[] = 'talep_manage.php searchable-select.js betiğini yüklemeli.';
    }
    foreach (["select.dispatchEvent(new Event('change'", 'setCustomValidity', 'select.required = false', "'data-buyuk-harf', 'hayir'"] as $needle) {
        if (!str_contains($js, $needle)) {
            $errors[] = "searchable-select.js: {$needle} eksik.";
        }
    }

    return ['errors' => $errors, 'note' => 'Arama kutusu bağlantısı ve seçim davranışı denetlendi'];
});

// =========================================================================
// 71. Roller & Yetkiler tutarlılığı: rota × rol × yetki × menü (v85)
// =========================================================================
$runSection(71, 'Roller & Yetkiler Tutarlılığı: Rota × Rol × Yetki × Menü (v85)', function (): array {
    $errors = [];
    $src = static fn(string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);
    require_once APP_ROOT . '/core/PermissionCatalog.php';
    require_once APP_ROOT . '/core/Roles.php';
    require_once APP_ROOT . '/middleware/RoleMiddleware.php';
    require_once APP_ROOT . '/app/panel/controllers/ReportController.php';
    $eq = static function ($got, $want, string $what) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = "{$what}: beklenen " . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };
    $families = ['yonetici', 'muhasebe', 'kurucu', 'rehberlik', 'ogretmen', 'ogrenci', 'veli'];

    // 1. Rol ailesi
    $eq(Auth::familyOf('muhasebe'), 'muhasebe', 'Sistem rolü kendi ailesidir');
    $eq(Auth::familyOf('gece_ogretmeni', 'ogretmen', 'ogretmen'), 'ogretmen', 'Özel rol base_role ailesindedir');
    $eq(Auth::familyOf('gece_ogretmeni', null, 'ogretmen'), 'ogretmen', 'base_role yoksa portal ailesi');
    $eq(Auth::familyOf('sahte', 'admin', 'idareci'), 'sahte', 'base_role=admin asla admin ailesi vermez');
    $eq(Auth::familyOf('ortak'), 'kurucu', 'Eski ortak rolü kurucu ailesidir');

    // 2. PermissionCatalog::EFFECTIVE gerçek kodla uyuşuyor mu?
    //    alt sınır: uç yetkiyi kendi gövdesinde istiyorsa o ucun rolleri listede olmalı
    //    üst sınır: listedeki her rol, yetkiyi anan bir uca gerçekten girebilmeli
    $methods = static function (string $file): array {
        $t = token_get_all((string) file_get_contents($file));
        $n = count($t);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            if (!is_array($t[$i]) || $t[$i][0] !== T_FUNCTION) continue;
            $j = $i + 1;
            while (is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) $j++;
            if (!is_array($t[$j]) || $t[$j][0] !== T_STRING) continue;
            $body = '';
            $depth = 0;
            for ($k = $j; $k < $n; $k++) {
                if (is_array($t[$k]) && in_array($t[$k][0], [T_COMMENT, T_DOC_COMMENT], true)) continue;
                $x = is_array($t[$k]) ? $t[$k][1] : $t[$k];
                $body .= $x;
                if ($x === '{' || $x === '${') $depth++;
                if ($x === '}' && --$depth === 0) break;
                if ($x === ';' && $depth === 0) break;
            }
            $out[$t[$j][1]] = $body;
        }
        return $out;
    };
    $cache = [];
    $min = [];
    $max = [];
    $openRoutes = [];
    foreach (Router::all() as $verb => $routes) {
        foreach ($routes as $r) {
            [$ctrl, $method] = explode('@', $r['handler']);
            $cache[$ctrl] ??= $methods(APP_ROOT . "/app/panel/controllers/{$ctrl}.php");
            $own   = $cache[$ctrl][$method] ?? '';
            $roles = array_values(array_intersect($families, Router::rolesFor($r['path'], $verb) ?: $families));
            $roles = array_values(array_intersect($families, Auth::gateRoles($roles)));
            // PrintController rolleri `type`'a göre ayırır; alt sınıra girmez
            $branching = $ctrl === 'PrintController';
            if (!$branching && preg_match_all("/Auth::requireRole\((\[[^\]]*\]|'\w+')\)/s", $own, $q)) {
                foreach ($q[1] as $list) {
                    preg_match_all("/'(\w+)'/", $list, $w);
                    $roles = array_values(array_intersect($roles, Auth::gateRoles($w[1])));
                }
            }
            if (!$branching && preg_match_all("/(?:requirePermission|requireNew|requireOwnOr|requireEtut)\('([a-z_]+)'/", $own, $p)) {
                foreach ($p[1] as $slug) {
                    foreach ($roles as $role) $min[$slug][$role] = "{$verb} {$r['path']}";
                }
            }
            $seen = [];
            $todo = [$method];
            $text = '';
            while ($todo) {
                $m = array_pop($todo);
                if (isset($seen[$m]) || !isset($cache[$ctrl][$m])) continue;
                $seen[$m] = true;
                $text .= $cache[$ctrl][$m];
                preg_match_all('/(?:\$this->|self::|static::)(\w+)\(/', $cache[$ctrl][$m], $q);
                array_push($todo, ...$q[1]);
            }
            preg_match_all("/'([a-z]+_[a-z_]+)'/", $text, $p);
            foreach (array_unique($p[1]) as $slug) {
                foreach ($roles as $role) $max[$slug][$role] = true;
            }
            // Rol kapılı uç hiçbir yetki anmıyorsa bilinçli istisna olmalı
            if (Router::rolesFor($r['path'], $verb) && array_diff($roles, ['admin']) !== [] && !array_intersect(array_unique($p[1]), array_keys(PermissionCatalog::EFFECTIVE))) {
                $openRoutes["{$ctrl}@{$method}"] = true;
            }
        }
    }
    // Yetkiyi denetleyici değil çekirdek sınıf / görünüm okuyor
    foreach (Auth::STAFF_FAMILIES as $role) $max['students_history'][$role] = true;
    $max['exams_read']['ogrenci'] = true;
    foreach ([['core/StudentHistory.php', 'students_history'], ['app/panel/views/ogrenci/dashboard.php', 'exams_read']] as [$file, $slug]) {
        if (!str_contains($src($file), "'{$slug}'")) $errors[] = "{$file} artık {$slug} okumuyor; EFFECTIVE listesini güncelleyin.";
    }
    foreach (PermissionCatalog::EFFECTIVE as $slug => $list) {
        $list = Auth::gateRoles($list);
        foreach (array_diff(array_keys($min[$slug] ?? []), $list) as $role) {
            $errors[] = "PermissionCatalog::EFFECTIVE['{$slug}'] «{$role}» içermeli ({$min[$slug][$role]} bu yetkiyi istiyor).";
        }
        foreach (array_diff($list, array_keys($max[$slug] ?? [])) as $role) {
            $errors[] = "PermissionCatalog::EFFECTIVE['{$slug}'] «{$role}» içermemeli (bu rolün girebildiği hiçbir uç yetkiyi okumuyor).";
        }
    }
    foreach (array_keys($min) as $slug) {
        if (!isset(PermissionCatalog::EFFECTIVE[$slug])) $errors[] = "PermissionCatalog::EFFECTIVE «{$slug}» yetkisini içermiyor.";
    }
    foreach (PermissionCatalog::catalog() as [$mod, $act]) {
        if (!isset(PermissionCatalog::EFFECTIVE["{$mod}_{$act}"])) $errors[] = "PermissionCatalog::EFFECTIVE katalogdaki «{$mod}_{$act}» yetkisini içermiyor.";
        if (empty(PermissionCatalog::ACTION_LABELS[$act])) $errors[] = "ACTION_LABELS «{$act}» içermiyor.";
    }

    // 2b. Yöneticide çalışan her yetki bütün personel rollerinde çalışır (v91, kullanıcı kararı); öğrenci/veliye açılmaz
    foreach (PermissionCatalog::EFFECTIVE as $slug => $list) {
        foreach (Auth::STAFF_FAMILIES as $fam) {
            if (in_array('yonetici', $list, true) && !PermissionCatalog::isEffective($slug, $fam)) $errors[] = "«{$slug}» {$fam} rolünde de çalışmalı.";
        }
        foreach (['ogrenci', 'veli'] as $fam) {
            if (PermissionCatalog::isEffective($slug, $fam) && !in_array($fam, $list, true)) $errors[] = "«{$slug}» {$fam} rolüne açılmamalı.";
        }
    }
    $eq(array_diff(Auth::gateRoles(['admin', 'yonetici']), ['admin', ...Auth::STAFF_FAMILIES]), [], 'Kapı yalnız personele açılır');
    $eq(Auth::gateRoles(['admin']), ['admin'], 'Süper Admin kapısı kimseye açılmaz');
    $eq(Auth::gateRoles(['admin', 'ogrenci']), ['admin', 'ogrenci'], 'Öğrenci kapısı personele açılmaz');
    $eq(TeacherAccounts::shareDenyReason('muhasebe', 'ogrenci', false, 'active'), null, 'Yetkili muhasebe öğrenciye şifre paylaşır');
    foreach (['yonetici', 'kurucu', 'muhasebe', 'rehberlik', 'admin'] as $fam) {
        if (TeacherAccounts::shareDenyReason('muhasebe', $fam, false, 'active') === null) $errors[] = "Muhasebe {$fam} şifresi paylaşamamalı.";
    }
    $eq(Auth::expandRoles(['admin', 'yonetici']), ['admin', 'yonetici', 'kurucu'], 'Yönetici kapısı kurucuya açık');
    $eq(Auth::expandRoles(['admin', 'rehberlik']), ['admin', 'rehberlik'], 'Rehberlik kapısı kurucuya açılmaz');
    $eq(TeacherAccounts::shareDenyReason('kurucu', 'ogretmen', false, 'active'), null, 'Kurucu (yetkiliyse) şifre paylaşır');
    if (TeacherAccounts::shareDenyReason('kurucu', 'yonetici', false, 'active') === null) $errors[] = 'Kurucu yönetici şifresi paylaşamamalı.';
    if (preg_match('/data-idle|(?<!y)etkisiz/iu', $src('app/panel/views/admin/roles.php') . $src('app/panel/views/admin/users.php'))) {
        $errors[] = 'Roller/Kullanıcılar ekranında «etkisiz» kutu olmamalı (ekranı olmayan yetki «—»).';
    }
    foreach ([['StudentController', 'contractPrint', 'finance_contract_print'], ['TermRolloverController', 'index', 'settings_rollover'],
        ['TermRolloverController', 'copyClasses', 'settings_rollover'], ['TermRolloverController', 'carryStudents', 'settings_rollover'],
        ['TermController', 'migrateStudents', 'settings_rollover']] as [$c, $fn, $slug]) {
        if (!str_contains($cache[$c][$fn] ?? '', "requireNew('{$slug}')")) $errors[] = "{$c}@{$fn} {$slug} aramalı.";
    }

    // 3. Yetki aramayan rol kapılı uçlar: yalnız bilinçli istisnalar
    $allowedOpen = [
        'BackupController@prepare', 'BackupController@postpone', 'BackupController@file', 'BackupController@done', 'BackupController@fallback', // yedek penceresi rolle açılır (v67 kararı)
        'SchoolController@list', 'OgretmenController@index', 'OgrenciController@index', 'VeliController@index', 'YoneticiController@index',
        'StudentController@history', // StudentHistory::canView
        'FinanceReminderController@fallback', // arka plan yedek yolu
        'KurucuController@legacyRedirect', 'LegacyController@adminRedirect',
        'MuhasebeController@index', // Önbüro Anasayfa: her kutu kendi yetkisini arar (FrontDesk::BOXES, v95)
    ];
    foreach (array_diff(array_keys($openRoutes), $allowedOpen) as $h) {
        $errors[] = "{$h}: rol kapısı var ama hiçbir granüler yetki aranmıyor (Auth::requirePermission ekleyin ya da bilinçliyse 71. bölümün istisna listesine yazın).";
    }

    // 4. Menü: her öğe tanımlı bir rotaya gider; özel rol açamayacağı bağlantıyı görmez
    $sess = $_SESSION ?? null;
    $cacheProp = new ReflectionProperty(Auth::class, '_permCache');
    $cacheProp->setAccessible(true);
    $oldCache = $cacheProp->getValue();
    $allPerms = array_fill_keys(array_keys(PermissionCatalog::EFFECTIVE), true);
    TeacherScope::resetTeaches([990 => false]);
    $as = static function (string $role, string $base, string $portal, array $perms) use ($cacheProp): void {
        $_SESSION = ['auth' => ['id' => 990, 'role_name' => $role, 'base_role' => $base, 'portal_type' => $portal, 'checked_at' => time()],
            'perm_rows' => array_fill_keys(array_keys(PermissionCatalog::SPLIT_FROM), true)];
        $cacheProp->setValue(null, [990 => $perms]);
    };
    $portalOf = static fn(string $f): string => in_array($f, ['ogretmen', 'ogrenci', 'veli'], true) ? $f : 'idareci';
    foreach ($families as $family) {
        foreach ([[$family, ''], ["ozel_{$family}", $family]] as [$role, $base]) {
            $as($role, $base, $portalOf($family), $allPerms);
            $urls = [];
            foreach (get_navigation($role, $portalOf($family)) as $sec) {
                foreach ($sec['items'] as $it) $urls[] = $it['url'];
            }
            if (count($urls) !== count(array_unique($urls))) $errors[] = "{$role} menüsünde aynı adres iki kez var.";
            foreach (array_merge($urls, array_column(get_bottom_nav($role, $portalOf($family)), 'url')) as $url) {
                $gate = Router::rolesFor($url);
                if ($gate === null) {
                    $errors[] = "{$role} menüsü: «{$url}» rotası tanımlı değil.";
                } elseif ($gate && !Auth::roleGate($gate)) {
                    $errors[] = "{$role} menüsü: «{$url}» bu role kapalı ama menüde görünüyor.";
                }
            }
            $home = Portal::defaultDashboard($family, $portalOf($family));
            $eq(nav_landing($role, $portalOf($family), $home), $home, "{$role} tam yetkiyle kendi panosuna gider");
        }
    }
    // Kapı açılır ama kimlik değişmez (v91): müdür kasası, yedek penceresi, öğretmen kapsamı
    $as('muhasebe', '', 'idareci', ['classes_read' => true]);
    $eq([Auth::roleGate(['admin', 'yonetici']), Auth::hasRole(['admin', 'yonetici']), Auth::roleGate('admin'), Auth::roleGate(['admin', 'veli'])], [true, false, false, false], 'Muhasebe yönetici kapısından geçer, yönetici sayılmaz');
    $eq(CashLedger::mode(), 'accountant', 'Muhasebe kasada muhasebeci kalır');
    $eq(array_map(static fn(array $x): array => [$x['section'], array_column($x['items'], 'url')], get_navigation('muhasebe', 'idareci')), [['Anasayfa', ['/panel/muhasebe']], ['Akademik', ['/panel/siniflar']]], 'Ek yetkinin ekranı kendi başlığında çıkar');
    $heads = [
        'muhasebe'  => ['Anasayfa', 'Akademik', 'Finans', 'Ders Programı', 'Bursluluk', 'İletişim', 'Ayarlar'],
        'kurucu'    => ['Akademik', 'Analiz', 'Ders Programı', 'Bursluluk', 'İletişim', 'Ayarlar'],
        'rehberlik' => ['Rehberlik', 'Akademik', 'Finans', 'Bursluluk', 'İletişim', 'Ayarlar'],
        'ogretmen'  => ['Derslerim', 'Akademik', 'Finans', 'Bursluluk', 'İletişim', 'Ayarlar'],
    ];
    foreach ($heads as $fam => $want) {
        $as($fam, '', $portalOf($fam), $allPerms);
        $menu = get_navigation($fam, $portalOf($fam));
        $eq(array_column($menu, 'section'), $want, "{$fam} tam yetkili menü başlıkları");
        $urls = array_column(array_merge(...array_column($menu, 'items')), 'url');
        $eq(count($urls), count(array_unique($urls)), "{$fam} menüsünde aynı adres iki kez yok");
    }
    $as('muhasebe', '', 'idareci', ['finance_cash_handover' => true]);
    $eq(CashLedger::mode(), 'manager', 'Kasa devri yetkisi muhasebeye verilirse çalışır');
    $as('rehberlik', '', 'idareci', $allPerms);
    $eq([DbBackup::windowRole(), TeacherScope::applies(), Auth::isOffice()], [false, false, true], 'Rehberlik: yedek penceresi yok');
    $as('ogretmen', '', 'ogretmen', $allPerms);
    $eq([DbBackup::windowRole(), TeacherScope::applies(), Auth::isOffice()], [false, true, false], 'Öğretmen tam yetkiyle de kendi kapsamında');
    $as('ogrenci', '', 'ogrenci', $allPerms);
    $eq(Auth::roleGate(['admin', 'yonetici']), false, 'Öğrenci personel ekranına giremez');
    // Panosu kapatılan rol «yetkisiz»de kalmaz
    $as('muhasebe', '', 'idareci', ['expenses_read' => true]);
    $eq(nav_landing('muhasebe', 'idareci', '/panel/muhasebe'), '/panel/muhasebe', 'Önbüro finance_read olmadan da Anasayfa\'ya gider (kutular yetkiye göre)');
    $as('muhasebe', '', 'idareci', []);
    $eq(nav_landing('muhasebe', 'idareci', '/panel/muhasebe'), '/panel/muhasebe', 'Yetkisi olmayan Önbüro boş Anasayfa\'da kalır');
    $as('rehberlik', '', 'idareci', []);
    $eq(nav_landing('rehberlik', 'idareci', '/panel/rehberlik'), '/panel/profil', 'Hiç yetkisi olmayan rol profile gider');

    // 5. Özel rolün modül kapısı
    foreach ([
        '/panel/ogrenci/5/finans' => 'finance_read', '/panel/ogrenci/5/sozlesme/yazdir' => 'finance_read', '/panel/ogrenci/5' => 'students_read',
        '/panel/ogrenci/5/gecmis' => null, '/panel/ogrenci' => null, '/panel/yoklama/alinmayan' => null, '/panel/yoklama' => 'attendance_read',
        '/panel/sinif/3' => 'classes_read', '/panel/odev/3' => 'assignments_read', '/panel/duyuru/3' => 'announcements_read', '/panel/mesaj/3' => 'messages_read',
    ] as $path => $want) {
        $eq(RoleMiddleware::modulePermission($path), $want, "modulePermission({$path})");
    }

    // 6. Sonradan ayrılan yetkiler: kart çalışana kadar eski kural; kart yalnız bugün erişeni yetkilendirir
    $has = static fn(string ...$p): callable => static fn(string $x): bool => in_array($x, $p, true);
    $eq(PermissionCatalog::legacyAllows('attendance_missing', 'muhasebe', $has()), true, 'Eski kural: muhasebe rolüyle');
    $eq(PermissionCatalog::legacyAllows('attendance_missing', 'yonetici', $has()), false, 'Eski kural: yönetici attendance_read ister');
    $eq(PermissionCatalog::legacyAllows('finance_cash_month', 'muhasebe', $has('finance_read')), false, 'Ay kapatma muhasebeye açılmaz');
    $eq(PermissionCatalog::splitGrantRoles('attendance_missing', [
        ['id' => 1, 'name' => 'admin'], ['id' => 2, 'name' => 'yonetici'], ['id' => 3, 'name' => 'muhasebe'], ['id' => 6, 'name' => 'ogretmen'],
        ['id' => 11, 'name' => 'sube_mudur', 'base_role' => 'yonetici'], ['id' => 12, 'name' => 'kasiyer', 'base_role' => 'muhasebe'],
    ], ['yonetici' => ['attendance_read'], 'sube_mudur' => ['students_read']]), [2, 3, 12], 'Kart yalnız bugün erişen rollere verir');
    foreach (array_keys(PermissionCatalog::SPLIT_FROM) as $slug) {
        if (empty(PermissionCatalog::NEW_PERM_DEFAULTS[$slug])) $errors[] = "NEW_PERM_DEFAULTS «{$slug}» eksik.";
    }

    $cacheProp->setValue(null, $oldCache);
    $_SESSION = $sess ?? [];

    // 7. Raporlar: finans sekmeleri finance_read ister, Kasa Defteri'nde muhasebeciye kasa kapalı
    $eq(ReportController::visibleTabs(true, false), ['kasa', 'alacaklar', 'ogrenciler', 'devamsizlik'], 'Raporlar: tam görünüm');
    $eq(ReportController::visibleTabs(true, true), ['alacaklar', 'ogrenciler', 'devamsizlik'], 'Raporlar: kısıtlı muhasebe');
    $eq(ReportController::visibleTabs(false, false), ['ogrenciler', 'devamsizlik'], 'Raporlar: finance_read yok');

    // 8. Kaynak denetimleri
    foreach (glob(APP_ROOT . '/app/panel/controllers/*.php') as $f) {
        $code = (string) file_get_contents($f);
        if (preg_match("/Auth::role\(\)\s*[!=]==?\s*'(?!admin')/", $code)) {
            $errors[] = basename($f) . ": Auth::role() === '…' özel rolleri atlar; Auth::family() ya da Auth::hasRole() kullanın.";
        }
        if (preg_match("/r\.name\s*=\s*'(ogretmen|rehberlik|muhasebe|kurucu|yonetici)'/", $code) && !str_contains($code, 'base_role')) {
            $errors[] = basename($f) . ": r.name = '…' özel rolleri atlar; Roles::familySql() kullanın.";
        }
    }
    if (preg_match('/public function roles\(.*?\n    \}/s', $src('app/panel/controllers/AdminController.php'), $m) && str_contains($m[0], 'syncMissing(')) {
        $errors[] = 'AdminController::roles (GET) yetki satırı EKLEMEMELİ (syncMissing yalnız migrasyon kartında).';
    }
    foreach ([
        ['app/panel/controllers/KurucuController.php', "/function index\(.*?requirePermission\('finance_read'\);.*?denyLedgerLimited/s"],
        ['app/panel/controllers/KurucuController.php', "/function financials\(.*?requirePermission\('finance_read'\);.*?denyLedgerLimited/s"],
        ['app/panel/controllers/PrintController.php', '/case \'kasa\':.*?CashLedger::limited/s'],
        ['app/panel/controllers/PrintController.php', '/function dataYoklama\(.*?TeacherScope::canSeeClass/s'],
        ['app/panel/controllers/RehberlikController.php', '/function storeNote\(.*?TeacherScope::canSeeStudent/s'],
        ['app/panel/controllers/FinanceCashController.php', "/function receiveHandover\(.{0,260}requireNew\('finance_cash_handover'\)/s"],
        ['app/panel/controllers/FinanceCashController.php', "/function setBlind\(.{0,260}requireNew\('finance_cash_handover'\)/s"],
        ['app/panel/controllers/FinanceCashController.php', "/function monthlyClose\(.{0,260}requireNew\('finance_cash_month'\)/s"],
        ['app/panel/controllers/FinanceCashController.php', "/function monthlyReopen\(.{0,260}requireNew\('finance_cash_month'\)/s"],
    ] as [$file, $re]) {
        if (!preg_match($re, $src($file))) $errors[] = "{$file}: beklenen yetki denetimi yok ({$re}).";
    }

    return ['errors' => $errors, 'note' => count($max) . ' anahtar, ' . array_sum(array_map('count', Router::all())) . ' rota: etkili yetki listesi, menü ↔ rol kapısı, özel roller, ayrılan yetkiler, kasa kısıtı doğrulandı'];
});

// =========================================================================
// 72. Rehberlik öğrenci sayfası: görüşme türü düğmeleri & not penceresi
// =========================================================================
$runSection(72, 'Rehberlik: görüşme türü düğmeleri Yeni Görüşme Notu penceresini açar', function (): array {
    $errors = [];
    $view = (string) file_get_contents(APP_ROOT . '/app/panel/views/rehberlik/student.php');
    $css  = (string) file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');
    foreach (['data-modal-open="guidanceNoteModal"', 'id="guidanceNoteModal"', 'type="hidden" name="session_type"', "<?= \$base ?>/<?= htmlspecialchars(\$student['photo_path'])", 'assets/Logo.png'] as $needle) {
        if (!str_contains($view, $needle)) {
            $errors[] = "rehberlik/student.php: {$needle} eksik.";
        }
    }
    if (str_contains($view, '<select name="session_type"')) {
        $errors[] = 'Pencerede görüşme türü ikinci kez sorulmamalı.';
    }
    foreach (['bireysel', 'grup', 'veli_gorusmesi', 'telefon'] as $type) {
        if (!str_contains($css, ".rg-type-{$type} {")) {
            $errors[] = "panel.css: .rg-type-{$type} rengi eksik.";
        }
    }

    return ['errors' => $errors, 'note' => 'Düğmeler, pencere, öğrenci resmi ve renkler denetlendi'];
});

// =========================================================================
// 73. Çöp Kutusu: silinenler 30 gün (geri al / kalıcı sil / otomatik temizlik)
// =========================================================================
$runSection(73, 'Çöp Kutusu: silinen kayıtlar 30 gün tutulur, geri alınır, kalıcı silinir', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/TrashBin.php';

    // 1. Saf yardımcılar
    $now = strtotime('2026-12-22 10:00:00');
    if (TrashBin::daysLeft('2027-01-21 10:00:00', $now) !== 30 || TrashBin::daysLeft('2026-12-22 11:00:00', $now) !== 1
        || TrashBin::daysLeft('2026-12-21 10:00:00', $now) !== 0 || TrashBin::daysLeft('bozuk', $now) !== 0) {
        $errors[] = 'daysLeft yanlış hesaplıyor.';
    }
    if (TrashBin::expiresFrom('2026-12-22 10:00:00') !== '2027-01-21 10:00:00') {
        $errors[] = 'expiresFrom 30 gün eklemeli.';
    }
    foreach (['uploads/website/a.jpg' => true, '/uploads/x.png' => true, 'uploads/../config/database.php' => false,
              'config/database.php' => false, '' => false, 'storage/backups/x.zip' => false] as $path => $ok) {
        if (TrashBin::safeFile($path) !== $ok) {
            $errors[] = "safeFile «{$path}» " . ($ok ? 'kabul' : 'red') . ' etmeli.';
        }
    }
    $g = TrashBin::group([['module' => 'gider', 'id' => 1], ['module' => 'duyuru', 'id' => 2], ['module' => 'bilinmeyen', 'id' => 3]]);
    if (array_keys($g) !== ['duyuru', 'gider', 'bilinmeyen'] || $g['duyuru']['label'] !== 'Duyurular' || count($g['gider']['rows']) !== 1) {
        $errors[] = 'group modülleri MODULES sırasıyla ve boşları atarak gruplamalı: ' . json_encode(array_keys($g));
    }
    if (TrashBin::cleanTitle("  A\n  B  ") !== 'A B' || TrashBin::cleanTitle('') !== 'Kayıt') {
        $errors[] = 'cleanTitle tek satıra indirmeli.';
    }
    foreach (TrashBin::LEGACY_TABLES as $t => $m) {
        if (!isset(TrashBin::MODULES[$m])) {
            $errors[] = "LEGACY_TABLES {$t} → {$m} modülü MODULES'ta yok.";
        }
    }

    // 2. Uçtan uca (SQLite)
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        return ['errors' => $errors, 'note' => 'pdo_sqlite yok; yalnız saf yardımcılar denetlendi'];
    }
    $db = new PDO('sqlite::memory:');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('CREATE TABLE assignments (id INTEGER PRIMARY KEY, title TEXT)');
    $db->exec('CREATE TABLE assignment_submissions (id INTEGER PRIMARY KEY, assignment_id INT, note TEXT)');
    $db->exec("INSERT INTO assignments VALUES (5, 'ÖDEV 1')");
    $db->exec("INSERT INTO assignment_submissions VALUES (11, 5, 'A'), (12, 5, 'B'), (13, 6, 'C')");
    $parts = [['assignments', 'id = ?', [5]], ['assignment_submissions', 'assignment_id = ?', [5]]];

    // Kart çalışmadan: doğrudan silinir, çöpe yazılmaz.
    $db->exec("INSERT INTO assignments VALUES (7, 'ESKİ')");
    if (TrashBin::ready($db) || TrashBin::remove($db, 'odev', 'ESKİ', [['assignments', 'id = ?', [7]]]) !== null
        || (int) $db->query('SELECT COUNT(*) FROM assignments WHERE id = 7')->fetchColumn() !== 0) {
        $errors[] = 'Kart çalışmadan remove() yalnız silmeli.';
    }

    $db->exec("CREATE TABLE trash_items (id INTEGER PRIMARY KEY AUTOINCREMENT, module TEXT, title TEXT, main_table TEXT, main_id INT,
               payload TEXT, meta TEXT, deleted_by INT, deleted_at TEXT, expires_at TEXT)");
    $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT)");
    $db->exec("INSERT INTO users VALUES (1, 'SÜPER', 'ADMİN')");
    $tid = TrashBin::remove($db, 'odev', "ÖDEV 1\n", $parts, [], 1);
    if (!$tid || (int) $db->query('SELECT COUNT(*) FROM assignments')->fetchColumn() !== 0
        || (int) $db->query('SELECT COUNT(*) FROM assignment_submissions')->fetchColumn() !== 1) {
        $errors[] = 'remove() ana kaydı ve alt satırları silmeli, ilgisiz satıra dokunmamalı.';
    }
    $items = TrashBin::items($db);
    if (count($items) !== 1 || $items[0]['title'] !== 'ÖDEV 1' || $items[0]['deleted_by_name'] !== 'SÜPER ADMİN'
        || (int) $items[0]['main_id'] !== 5 || TrashBin::count($db) !== 1) {
        $errors[] = 'Çöp satırı başlık/silen/ana kayıt bilgisini tutmalı: ' . json_encode($items, JSON_UNESCAPED_UNICODE);
    }
    TrashBin::restore($db, $tid);
    if ($db->query('SELECT title FROM assignments WHERE id = 5')->fetchColumn() !== 'ÖDEV 1'
        || (int) $db->query('SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = 5')->fetchColumn() !== 2
        || TrashBin::count($db) !== 0) {
        $errors[] = 'restore() aynı id ile ana kaydı ve alt satırları geri yazmalı, çöpten çıkarmalı.';
    }

    // Aynı id yeniden doluysa geri alma reddedilir, hiçbir şey yazılmaz.
    $tid = TrashBin::remove($db, 'odev', 'ÖDEV 1', $parts, [], 1);
    $db->exec("INSERT INTO assignments VALUES (5, 'YENİ')");
    try {
        TrashBin::restore($db, $tid);
        $errors[] = 'Aynı id varken geri alma reddedilmeli.';
    } catch (\DomainException $e) {
        // beklenen
    }
    if ((int) $db->query('SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = 5')->fetchColumn() !== 0 || TrashBin::count($db) !== 1) {
        $errors[] = 'Reddedilen geri alma yarım satır yazmamalı, çöp kaydı kalmalı.';
    }

    // Dış işlem içinde DELETE başarısızsa çöp satırı geride kalmaz.
    $db->exec('CREATE TABLE kilitli (id INTEGER PRIMARY KEY)');
    $db->exec('INSERT INTO kilitli VALUES (1)');
    $db->exec("CREATE TRIGGER kilitli_sil BEFORE DELETE ON kilitli BEGIN SELECT RAISE(ABORT, 'bagli'); END");
    $before = TrashBin::count($db);
    $db->beginTransaction();
    try {
        TrashBin::remove($db, 'sube', 'KİLİTLİ', [['kilitli', 'id = ?', [1]]]);
        $errors[] = 'Silinemeyen kayıt hata vermeli.';
    } catch (\Throwable $e) {
        // beklenen
    }
    if (TrashBin::count($db) !== $before) {
        $errors[] = 'Silinemeyen kayıt için çöp satırı geride kalmamalı.';
    }
    $db->commit();

    // Kalıcı sil + dosya
    $dir = APP_ROOT . '/uploads/trash_test_' . getmypid();
    @mkdir($dir, 0775, true);
    $file = $dir . '/r.txt';
    file_put_contents($file, 'x');
    $rel = 'uploads/' . basename($dir) . '/r.txt';
    $db->exec("INSERT INTO assignments VALUES (9, 'DOSYALI')");
    $pid = TrashBin::remove($db, 'website', 'DOSYALI', [['assignments', 'id = ?', [9]]], ['files' => [$rel, '../config/database.php']], 1);
    if (!is_file($file)) {
        $errors[] = 'Çöpteyken dosya silinmemeli.';
    }
    TrashBin::purge($db, (int) $pid);
    if (is_file($file) || TrashBin::find($db, (int) $pid) !== null) {
        $errors[] = 'purge() çöp satırını ve dosyasını silmeli.';
    }
    @unlink($file);
    @rmdir($dir);

    // Süresi dolanlar + eski soft-delete satırları
    $db->exec("UPDATE trash_items SET expires_at = '2000-01-01 00:00:00'");
    $db->exec("CREATE TABLE announcements (id INTEGER PRIMARY KEY, title TEXT, deleted_at TEXT)");
    $db->exec("INSERT INTO announcements VALUES (1, 'ESKİ', '2000-01-01 00:00:00'), (2, 'YENİ', '" . date('Y-m-d H:i:s') . "'), (3, 'AKTİF', NULL)");
    $db->exec("CREATE TABLE contracts (id INTEGER PRIMARY KEY, deleted_at TEXT)");
    $db->exec("CREATE TABLE payments (id INTEGER PRIMARY KEY, contract_id INT)");
    $db->exec("INSERT INTO contracts VALUES (1, '2000-01-01 00:00:00'), (2, '2000-01-01 00:00:00')");
    $db->exec("INSERT INTO payments VALUES (1, 1)");
    $res = TrashBin::purgeExpired($db);
    if ($res['items'] < 1 || TrashBin::count($db) !== 0) {
        $errors[] = 'purgeExpired süresi dolan çöp kayıtlarını silmeli: ' . json_encode($res);
    }
    if ($db->query('SELECT GROUP_CONCAT(id) FROM announcements ORDER BY id')->fetchColumn() !== '2,3') {
        $errors[] = 'purgeExpired 30 günü dolan eski soft-delete satırını silmeli, yenisine ve aktife dokunmamalı.';
    }
    if ($db->query('SELECT GROUP_CONCAT(id) FROM contracts')->fetchColumn() !== '1') {
        $errors[] = 'Ödemesi olan eski sözleşme kendiliğinden silinmemeli, ödemesizi silinmeli.';
    }

    // Kasa hareketi: silinince iptal, geri alınca yeniden etkin
    $db->exec("CREATE TABLE cash_movements (id INTEGER PRIMARY KEY, source_type TEXT, source_id INT, movement_date TEXT,
               is_void INT, voided_by INT, voided_at TEXT, void_reason TEXT)");
    $db->exec("INSERT INTO cash_movements VALUES (1, 'maas', 4, '2026-12-01', 0, NULL, NULL, NULL), (2, 'maas', 4, '2026-11-01', 1, 1, '2026-11-02', 'ESKİ')");
    $db->exec("CREATE TABLE staff_salaries (id INTEGER PRIMARY KEY, amount INT)");
    $db->exec("INSERT INTO staff_salaries VALUES (4, 1000)");
    $cash = TrashBin::activeCashIds($db, 'maas', 4);
    $db->exec("UPDATE cash_movements SET is_void = 1, void_reason = 'MAAŞ SİLİNDİ' WHERE id = 1");
    $sid = TrashBin::remove($db, 'maas', 'MAAŞ', [['staff_salaries', 'id = ?', [4]]], ['cash' => $cash], 1);
    TrashBin::restore($db, (int) $sid);
    if ($cash !== [1] || (int) $db->query('SELECT is_void FROM cash_movements WHERE id = 1')->fetchColumn() !== 0
        || (int) $db->query('SELECT is_void FROM cash_movements WHERE id = 2')->fetchColumn() !== 1
        || (int) $db->query('SELECT COUNT(*) FROM staff_salaries')->fetchColumn() !== 1) {
        $errors[] = 'Geri almada yalnız silmede iptal edilen kasa hareketi yeniden etkin olmalı.';
    }

    // 3. Silme noktaları, rotalar, kart, görünüm, cron
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    $sites = [
        'AnnouncementController' => 'duyuru', 'RehberlikController' => 'rehberlik', 'AssignmentController' => 'odev',
        'ClassController' => 'sube', 'ScheduleController' => 'program_satiri', 'AdminController' => 'rol',
        'TermController' => 'donem', 'SalaryController' => 'maas', 'ExpenseController' => 'gider', 'EtutController' => 'etut',
        'WebsiteController' => 'website', 'StudentDefinitionController' => 'ogrenci_tanim', 'FinanceReminderController' => 'sms_kural',
        'DersProgramiController' => 'dp_surum',
    ];
    foreach ($sites as $ctl => $mod) {
        if (!preg_match("/TrashBin::remove\(\\\$[A-Za-z>-]+, '{$mod}'/", $src("app/panel/controllers/{$ctl}.php"))) {
            $errors[] = "{$ctl}: silme TrashBin::remove(…, '{$mod}', …) ile çöpe gitmeli.";
        }
    }
    if (!preg_match("/TrashBin::remove\(\\\$[A-Za-z>-]+, 'ders'/", $src('app/panel/controllers/AdminController.php'))) {
        $errors[] = 'AdminController: ders silme çöpe gitmeli.';
    }
    if (str_contains($src('app/panel/controllers/MessageController.php'), 'TrashBin::')) {
        $errors[] = 'Silinen mesajlar çöpe düşmemeli (kullanıcı kararı).';
    }
    $routes = $src('config/routes.php');
    foreach (['oge-geri-al' => 'restoreTrashItem', 'oge-sil' => 'purgeTrashItem'] as $path => $m) {
        if (!preg_match("#/panel/super-admin/cop/{$path}',\s*'SuperAdminController@{$m}',\s*\['auth', 'role:admin'\]#", $routes)) {
            $errors[] = "Rota /cop/{$path} role:admin ile tanımlı olmalı.";
        }
    }
    $sa = $src('app/panel/controllers/SuperAdminController.php');
    if (!preg_match("/'trash_bin'\s*=>\s*TrashBin::apply\(\\\$db\)/", $sa)) {
        $errors[] = 'SuperAdminController: trash_bin kartı TrashBin::apply çağırmalı.';
    }
    foreach (['trashBinCard($db)', 'TrashBin::purgeExpired($db)', "'TRASH_RESTORE'",
              'reviveLegacyExpenseCash', 'TrashBin::group('] as $needle) {
        if (!str_contains($sa, $needle)) {
            $errors[] = "SuperAdminController: {$needle} eksik.";
        }
    }
    foreach (['restoreTrashItem', 'purgeTrashItem'] as $m) {
        if (preg_match('/function ' . $m . '\(.*?\{\s*Auth::requireRole\(\'admin\'\);\s*CSRF::verifyOrFail\(\);/s', $sa) !== 1) {
            $errors[] = "{$m} önce admin rolünü ve CSRF jetonunu denetlemeli.";
        }
    }
    $view = $src('app/panel/views/super_admin/trash.php');
    foreach (['$deletedGroups', 'cop/oge-geri-al', 'cop/oge-sil', 'name="item"', 'Geri Al', 'Kalıcı Sil', '30 gün', 'confirm('] as $needle) {
        if (!str_contains($view, $needle)) {
            $errors[] = "trash.php: {$needle} eksik.";
        }
    }
    if (!str_contains($src('scripts/db_backup_cron.php'), 'TrashBin::purgeExpired($db)')) {
        $errors[] = 'Saatlik cron süresi dolan çöp kayıtlarını temizlemeli.';
    }
    if (!str_contains($src('panel/index.php'), 'core/TrashBin.php')) {
        $errors[] = 'panel/index.php TrashBin.php dosyasını yüklemeli.';
    }

    return ['errors' => $errors, 'note' => 'Çöpe taşıma, geri alma, kalıcı silme, 30 gün temizliği, kasa hareketi ve rota/yetki denetlendi'];
});

// =========================================================================
// 74. Bursluluk Silmeleri — Çöp Kutusu Bağlantısı
// =========================================================================
$runSection(74, 'Bursluluk Silmeleri — Çöp Kutusu Bağlantısı', function (): array {
    $errors = [];
    require_once APP_ROOT . '/core/TrashBin.php';

    foreach (['bursluluk_basvuru', 'bursluluk_salon', 'bursluluk_kurum'] as $mod) {
        if (!isset(TrashBin::MODULES[$mod])) {
            $errors[] = "TrashBin::MODULES içinde «{$mod}» tanımlı olmalı.";
        }
    }

    $bursSrc = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/BurslulukController.php');
    $extractMethod = static function (string $src, string $name): string {
        if (!preg_match('/public function ' . preg_quote($name, '/') . '\b.*?(?=\n    (?:public|private|protected)\s+function\s|\z)/s', $src, $m)) {
            return '';
        }
        return $m[0];
    };

    $mApp  = $extractMethod($bursSrc, 'deleteApplication');
    $mRoom = $extractMethod($bursSrc, 'deleteRoom');
    $mInt  = $extractMethod($bursSrc, 'internalDelete');

    if ($mApp === '') {
        $errors[] = 'BurslulukController::deleteApplication() bulunamadı.';
    } else {
        if (!str_contains($mApp, "TrashBin::remove(\$mainDb, 'bursluluk_basvuru', \$baslik, [['bursluluk_applications', 'id = ?', [\$id]]], [], Auth::id());")) {
            $errors[] = 'deleteApplication() TrashBin::remove(..., \'bursluluk_basvuru\', ...) çağırmalı.';
        }
        if (str_contains($mApp, 'DELETE FROM bursluluk_applications')) {
            $errors[] = 'deleteApplication() doğrudan DELETE FROM bursluluk_applications çalıştırmamalı.';
        }
        if (str_contains($mApp, 'tc_no')) {
            $errors[] = 'deleteApplication() çöp başlığına TC kimlik no yazmamalı.';
        }
    }

    if ($mRoom === '') {
        $errors[] = 'BurslulukController::deleteRoom() bulunamadı.';
    } else {
        if (!str_contains($mRoom, 'SELECT * FROM bursluluk_rooms WHERE id = ?')) {
            $errors[] = 'deleteRoom() silmeden önce bursluluk_rooms kaydını okumalı.';
        }
        if (!str_contains($mRoom, "TrashBin::remove(\$mainDb, 'bursluluk_salon', \$baslik, [['bursluluk_rooms', 'id = ?', [\$id]]], [], Auth::id());")) {
            $errors[] = 'deleteRoom() TrashBin::remove(..., \'bursluluk_salon\', ...) çağırmalı.';
        }
        if (str_contains($mRoom, 'DELETE FROM bursluluk_rooms')) {
            $errors[] = 'deleteRoom() doğrudan DELETE FROM bursluluk_rooms çalıştırmamalı.';
        }
    }

    if ($mInt === '') {
        $errors[] = 'BurslulukController::internalDelete() bulunamadı.';
    } else {
        if (!str_contains($mInt, "TrashBin::remove(\$mainDb, 'bursluluk_kurum', \$baslik, [['bursluluk_applications', 'id = ? AND is_internal = 1', [\$id]]], [], Auth::id());")) {
            $errors[] = 'internalDelete() TrashBin::remove(..., \'bursluluk_kurum\', ...) çağırmalı.';
        }
        if (str_contains($mInt, 'DELETE FROM bursluluk_applications')) {
            $errors[] = 'internalDelete() doğrudan DELETE FROM bursluluk_applications çalıştırmamalı.';
        }
        if (str_contains($mInt, 'tc_no')) {
            $errors[] = 'internalDelete() çöp başlığına TC kimlik no yazmamalı.';
        }
    }

    // Bursluluk veritabanı tabloları (students, interviews) TrashBin'e bağlanmamalı
    if (preg_match("/TrashBin::(?:remove|stash)\([^;]*['\"](?:students|interviews)['\"]/", $bursSrc)) {
        $errors[] = 'Bursluluk DB tabloları (students, interviews) TrashBin\'e bağlanmamalı.';
    }

    // SQLite bellek veritabanında 3 modülün çöpe taşıma + geri alma döngüsü
    if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec("CREATE TABLE trash_items (id INTEGER PRIMARY KEY AUTOINCREMENT, module TEXT, title TEXT, main_table TEXT, main_id INT,
                   payload TEXT, meta TEXT, deleted_by INT, deleted_at TEXT, expires_at TEXT)");
        $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT)");
        $db->exec("INSERT INTO users VALUES (1, 'ADMİN', 'TEST')");
        $db->exec("CREATE TABLE bursluluk_applications (id INTEGER PRIMARY KEY, application_no TEXT, ad_soyad TEXT, tc_no TEXT, is_internal INT)");
        $db->exec("CREATE TABLE bursluluk_rooms (id INTEGER PRIMARY KEY, floor TEXT, name TEXT)");
        $db->exec("INSERT INTO bursluluk_applications VALUES (10, 'B-101', 'ALİ YILMAZ', '12345678901', 0), (11, 'K-202', 'AYŞE DEMİR', '10987654321', 1)");
        $db->exec("INSERT INTO bursluluk_rooms VALUES (3, '1. KAT', 'SALON A')");

        $t1 = TrashBin::remove($db, 'bursluluk_basvuru', 'ALİ YILMAZ — BAŞVURU NO B-101', [['bursluluk_applications', 'id = ?', [10]]], [], 1);
        $t2 = TrashBin::remove($db, 'bursluluk_salon', '1. KAT — SALON A', [['bursluluk_rooms', 'id = ?', [3]]], [], 1);
        $t3 = TrashBin::remove($db, 'bursluluk_kurum', 'AYŞE DEMİR — BAŞVURU NO K-202', [['bursluluk_applications', 'id = ? AND is_internal = 1', [11]]], [], 1);

        if (!$t1 || !$t2 || !$t3 || TrashBin::count($db) !== 3) {
            $errors[] = 'Bursluluk başvuru, salon ve kurum içi öğrenci kayıtları çöpe taşınmalı.';
        }
        foreach (TrashBin::items($db) as $it) {
            if (preg_match('/\b\d{11}\b/', (string) $it['title'])) {
                $errors[] = 'Çöp kutusu başlığı 11 haneli TC içermemeli: ' . $it['title'];
            }
        }
        TrashBin::restore($db, (int) $t1);
        TrashBin::restore($db, (int) $t2);
        TrashBin::restore($db, (int) $t3);
        if ((int) $db->query('SELECT COUNT(*) FROM bursluluk_applications')->fetchColumn() !== 2
            || (int) $db->query('SELECT COUNT(*) FROM bursluluk_rooms')->fetchColumn() !== 1
            || TrashBin::count($db) !== 0) {
            $errors[] = 'Bursluluk çöp kayıtları aynı id ile geri alınabilmeli.';
        }
    }

    return ['errors' => $errors, 'note' => 'deleteApplication, deleteRoom, internalDelete TrashBin::remove çağrıları, TC koruması ve bursluluk DB izolasyonu denetlendi'];
});

// =========================================================================
// 75. Anlık Filtre & Üst Bar Başlığı (v94, kullanıcı kararı)
// =========================================================================
$runSection(75, 'Anlık Filtre & Üst Bar Başlığı', function (): array {
    $errors = [];
    $views = APP_ROOT . '/app/panel/views';
    $forms = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() !== 'php') continue;
        $rel = substr($f->getPathname(), strlen(APP_ROOT) + 1);
        if (strpos($rel, '/bursluluk/') !== false) continue; // Antigravity'nin alanı
        $src = file_get_contents($f->getPathname());
        // Filtre formlarında «Filtrele» / «Temizle» düğmesi kalmamalı
        if (preg_match('/>\s*(?:<[^>]+>\s*)*(Filtrele|Temizle)\s*</u', $src, $m)) {
            $errors[] = "{$rel}: «{$m[1]}» düğmesi kaldırılmalı (filtre yazarken/seçince çalışır).";
        }
        $forms += preg_match_all('/<form\b[^>]*\bdata-anlik-filtre\b/', $src);
    }
    if ($forms < 25) {
        $errors[] = "data-anlik-filtre taşıyan filtre formu sayısı az: {$forms} (en az 25 beklenir).";
    }

    $layout = file_get_contents($views . '/layouts/main.php');
    foreach (['auto-filter.js', 'page-heading.js', 'id="topbarPageActions"', 'id="topbarSub"', 'class="tb-center"', 'class="tb-heading"'] as $needle) {
        if (strpos($layout, $needle) === false) {
            $errors[] = "layouts/main.php «{$needle}» içermeli.";
        }
    }
    // Tema düğmesi sol menüde logonun satırında, üst barda değil
    $brandPos = strpos($layout, 'class="sb-brand"');
    $themePos = strpos($layout, 'id="themeToggle"');
    $navPos   = strpos($layout, '<nav', (int) $brandPos);
    if ($brandPos === false || $themePos === false || $themePos < $brandPos || ($navPos !== false && $themePos > $navPos)) {
        $errors[] = 'Tema düğmesi (#themeToggle) sol menüde .sb-brand içinde olmalı.';
    }
    $topbarPos = strpos($layout, 'class="topbar"');
    if ($topbarPos !== false && strpos($layout, 'themeToggle', (int) $topbarPos) !== false) {
        $errors[] = 'Üst barda ikinci bir tema düğmesi kalmamalı.';
    }
    // Arama kutusu ortadaki bölümde
    $center = strpos($layout, 'class="tb-center"');
    $search = strpos($layout, 'id="tbSearch"');
    if ($center === false || $search === false || $search < $center) {
        $errors[] = 'Hızlı arama (#tbSearch) .tb-center içinde olmalı.';
    }
    // page-heading.js içerik yazıldıktan sonra yüklenmeli (h1'i görebilsin)
    $incPos = strpos($layout, 'include $content_view');
    $phPos  = strpos($layout, 'page-heading.js');
    if ($incPos === false || $phPos === false || $phPos < $incPos) {
        $errors[] = 'page-heading.js sayfa içeriğinden sonra yüklenmeli.';
    }

    $af = file_get_contents(APP_ROOT . '/assets/panel/js/auto-filter.js');
    foreach (['data-anlik-filtre', 'location.replace', 'sessionStorage', '_submit_id', 'compositionstart'] as $needle) {
        if (strpos($af, $needle) === false) {
            $errors[] = "auto-filter.js «{$needle}» içermeli (gecikmeli arama, adres, imleç koruma).";
        }
    }
    $ph = file_get_contents(APP_ROOT . '/assets/panel/js/page-heading.js');
    foreach (['data-baslik-koru', '.burs-wrap', 'topbarPageActions', 'pageActionsMobile', 'scrollWidth'] as $needle) {
        if (strpos($ph, $needle) === false) {
            $errors[] = "page-heading.js «{$needle}» içermeli.";
        }
    }
    $css = file_get_contents(APP_ROOT . '/assets/panel/css/panel.css');
    foreach (['.sb-theme', '.tb-center', '.page-actions-m', '.topbar-sub'] as $needle) {
        if (strpos($css, $needle) === false) {
            $errors[] = "panel.css «{$needle}» kuralını içermeli.";
        }
    }

    return ['errors' => $errors, 'note' => "{$forms} anlık filtre formu; üst bar başlık/düğme/arama/tema yerleşimi denetlendi"];
});

// =========================================================================
// 76. Önbüro Rolü, Anasayfa, Çok Hedefli Duyuru, SMS Şablonları & Bildirim Silme (v95, kullanıcı kararı)
// =========================================================================
$runSection(76, 'Önbüro: Anasayfa, silme yetkisi müdürde, işaretlemeli duyuru, SMS alan düğmeleri, bildirim silme', function (): array {
    $errors = [];
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    $eq  = static function ($got, $want, string $what) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = $what . ': beklenen ' . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };
    foreach (['PermissionCatalog', 'AnnouncementTargets', 'SmsTemplates', 'OnburoSetup', 'FrontDesk'] as $c) {
        require_once APP_ROOT . "/core/{$c}.php";
    }

    // 1. Yetki dağıtımı: silme / iptal Önbüro'ya verilmez, müdürde vardır
    $grant = OnburoSetup::grantList();
    $del   = OnburoSetup::deleteList();
    $eq(array_values(array_filter($grant, static fn (string $s): bool => str_ends_with($s, '_delete') || str_ends_with($s, '_void'))), [], 'Önbüro\'ya silme/iptal yetkisi verilmez');
    foreach (['students_delete', 'finance_delete', 'finance_payment_void', 'announcements_delete', 'dp_delete', 'sms_delete', 'expenses_delete'] as $s) {
        if (!in_array($s, $del, true)) $errors[] = "{$s} müdürün silme listesinde olmalı.";
    }
    foreach (['students_read', 'students_update', 'attendance_read', 'announcements_create', 'sms_send', 'sms_templates', 'guidance_read', 'finance_create', 'bursluluk_update'] as $s) {
        if (!in_array($s, $grant, true)) $errors[] = "{$s} Önbüro'ya verilmeli.";
    }
    foreach (OnburoSetup::LEAVE_AS_IS as $s) {
        if (!isset(PermissionCatalog::EFFECTIVE[$s])) $errors[] = "LEAVE_AS_IS içinde bilinmeyen yetki: {$s}";
        if (in_array($s, $grant, true)) $errors[] = "{$s} kendiliğinden açılmamalı.";
    }
    foreach (PermissionCatalog::STAFF_BASELINE['muhasebe'] as $s) {
        if (OnburoSetup::isDelete($s)) $errors[] = "Temel listede Önbüro silme yetkisi olmamalı: {$s}";
    }
    foreach ([['StudentDefinitionController', 'students_delete'], ['FinanceReminderController', 'finance_delete'], ['FinanceCardController', 'finance_delete'],
        ['DersProgramiController', 'dp_delete'], ['SmsController', 'sms_delete']] as [$c, $slug]) {
        if (!str_contains($src("app/panel/controllers/{$c}.php"), "('{$slug}')")) $errors[] = "{$c} silmede {$slug} aramalı.";
    }

    // 2. Anasayfa: tutar yok, her kutu yetkili, finans PIN'i istemez
    $fd = $src('core/FrontDesk.php') . $src('app/panel/views/muhasebe/_boxes.php') . $src('app/panel/views/muhasebe/dashboard.php');
    if (preg_match('/₺|amount_paid|number_format|\[\'(remaining|overdue|paid)\'\]/', $fd)) $errors[] = 'Anasayfa\'da tutar gösterilmemeli.';
    foreach (FrontDesk::BOXES as $k => $b) {
        if (!in_array('yonetici', PermissionCatalog::EFFECTIVE[$b[1]] ?? [], true)) $errors[] = "Anasayfa kutusu {$k}: yetki {$b[1]} tanınmıyor.";
    }
    $rows = FrontDesk::absenceRows([
        ['student_id' => 1, 'name' => 'A', 'class_name' => '9-A', 'status' => 'late'],
        ['student_id' => 2, 'name' => 'B', 'class_name' => '9-A', 'status' => 'absent'],
        ['student_id' => 2, 'name' => 'B', 'class_name' => '9-A', 'status' => 'late'],
    ]);
    $eq(array_column($rows, 'student_id'), [2, 1], 'Gelmeyen öğrenci geç kalandan önce');
    $eq(FrontDesk::absenceText($rows[0]), 'Gelmedi: 1 ders · Geç: 1 ders', 'Devamsızlık satırı');
    $l = static fn (int $c, string $n, string $t): array => ['class_id' => $c, 'class_name' => $n, 'time_start' => $t, 'course_name' => 'MAT', 'teacher_first' => 'ALİ', 'teacher_last' => 'VELİ'];
    $eq(array_map(static fn (array $r): array => [$r['name'], $r['count']], FrontDesk::missingByClass([$l(1, '9-A', '09:00'), $l(2, '9-B', '09:00'), $l(2, '9-B', '10:00')])),
        [['9-B', 2], ['9-A', 1]], 'Yoklama alınmayan dersler sınıfa toplanır');

    // 3. Duyuru hedefleri
    $eq(AnnouncementTargets::parseRoles(['veli', 'admin', 'ogretmen', ['x']]), ['ogretmen', 'veli'], 'Yalnız üç rol kabul edilir');
    $eq(AnnouncementTargets::parseClasses(['5', '0', 'x', '5', '7'], [5]), [5], 'Yalnız izinli sınıflar');
    $ids = ['ogretmen' => 6, 'ogrenci' => 7, 'veli' => 8];
    $eq(AnnouncementTargets::columns(['ogretmen', 'veli'], [3, 4], true, $ids), ['target_role_id' => null, 'target_class_id' => null, 'target_roles' => 'ogretmen,veli', 'target_class_ids' => '3,4'], 'Çok hedef kolonları');
    $eq(AnnouncementTargets::columns(['ogretmen', 'veli'], [], false, $ids), null, 'Kart çalışmadan iki rol yazılamaz');
    $eq(AnnouncementTargets::columns(['veli'], [3], false, $ids), ['target_role_id' => 8, 'target_class_id' => 3], 'Kart çalışmadan tek hedef eski kolonlara');
    $eq(AnnouncementTargets::fromRow(['target_role_id' => 8, 'target_class_id' => 3], [8 => 'veli']), ['roles' => ['veli'], 'classes' => [3], 'legacy' => null], 'Eski satır okunur');
    $eq(AnnouncementTargets::fromRow(['target_role_id' => 4], [4 => 'rehberlik']), ['roles' => [], 'classes' => [], 'legacy' => 'rehberlik'], 'Eski personel hedefi');
    $annCtl = $src('app/panel/controllers/AnnouncementController.php');
    foreach (['name="roles[]"', 'name="classes[]"'] as $n) {
        if (!str_contains($src('app/panel/views/announcements/form.php'), $n)) $errors[] = "Duyuru formunda {$n} olmalı.";
    }
    if (!str_contains($annCtl, 'count($classes) !== count($sent)')) $errors[] = 'Geçersiz sınıf «bütün sınıflar» sayılmamalı.';

    // 4. SMS şablonları
    foreach (SmsTemplates::DEFAULTS as $slug => [$label, $body]) {
        if (SmsTemplates::unknown($body, $slug)) $errors[] = "Hazır şablon «{$label}» bilinmeyen alan içeriyor.";
    }
    if (count(SmsTemplates::DEFAULTS) < 15) $errors[] = 'En az 15 hazır şablon olmalı.';
    $aud = [['phone' => '1', 'veli' => 'AYŞE', 'ogrenci' => 'ALİ', 'sinif' => '9-A'], ['phone' => '1', 'veli' => 'AYŞE', 'ogrenci' => 'CAN', 'sinif' => '9-B'], ['phone' => '2', 'veli' => 'FATMA', 'ogrenci' => null, 'sinif' => null]];
    $m = SmsTemplates::messages('Sayın {veli}, {ogrenci} {saat}', $aud, ['saat' => '14:00']);
    $eq([array_column($m['messages'], 'message'), $m['skipped']], [['Sayın AYŞE, ALİ 14:00', 'Sayın AYŞE, CAN 14:00'], 1], 'Kişiye özel mesaj; eksik bilgili alıcı atlanır');
    $eq(count(SmsTemplates::messages('Merhaba {veli}', $aud, [])['messages']), 2, 'İki çocuklu veliye aynı metin bir kez gider');
    $m = SmsTemplates::messages('Tutar {tutar}', $aud, []);
    $eq([$m['messages'], $m['blank']], [[], ['tutar']], 'Boş alanı kalan mesaj gönderilmez');
    $eq(SmsTemplates::fill('{veli} {saat}', ['veli' => '{saat}', 'saat' => '9']), '{saat} 9', 'Değerin içindeki parantez yeniden doldurulmaz');

    // 5. Mesajlar yalnız Süper Admin; bildirim silme; şifre paylaş
    preg_match_all("/Router::(?:get|post)\\( ?'\\/panel\\/mesaj[^\\n]*/", $src('config/routes.php'), $mr);
    foreach ($mr[0] as $line) {
        if (!str_contains($line, '$messageRoles')) $errors[] = 'Mesaj rotası yalnız Süper Admin\'e açık olmalı: ' . $line;
    }
    $eq(count($mr[0]), 6, 'Mesaj rotaları');
    $eq(substr_count($src('config/navigation.php'), "'/panel/mesajlar'"), 1, 'Mesajlar yalnız Süper Admin menüsünde');
    foreach (glob(APP_ROOT . '/app/panel/views/{ogrenci,veli}/*.php', GLOB_BRACE) as $f) {
        if (str_contains((string) file_get_contents($f), '/panel/mesaj')) $errors[] = basename(dirname($f)) . '/' . basename($f) . ' kapalı mesaj ekranına bağlantı vermemeli.';
    }
    $nc = $src('app/panel/controllers/NotificationController.php');
    if (substr_count($nc, 'DELETE FROM notifications WHERE') !== 2 || !str_contains($nc, 'WHERE id = ? AND user_id = ?')) $errors[] = 'Bildirim silme yalnız kullanıcının kendi satırlarında olmalı.';
    $pw = $src('app/panel/views/admin/_password_share.php');
    $foot = substr($pw, (int) strpos($pw, 'modal-footer'));
    $eq([substr_count($foot, 'class="btn'), str_contains($foot, '>Paylaş<'), str_contains($foot, 'data-pw-web')], [3, true, false], 'Şifre penceresi: Şifre oluştur · Mesajı kopyala · Paylaş');
    if (!str_contains($src('assets/panel/css/panel.css'), '.btn[hidden]')) $errors[] = 'Gizli düğme (.btn[hidden]) gerçekten gizlenmeli.';

    return ['errors' => $errors, 'note' => 'Yetki dağıtımı, tutar içermeyen Anasayfa kutuları, duyuru hedefleri, kişiye özel SMS, mesaj kapatma, bildirim silme ve tek satır düğmeler denetlendi'];
});


// =========================================================================
// 77. Ön Kayıt (v96, kullanıcı kararı)
// =========================================================================
$runSection(77, 'Ön Kayıt: tek kullanımlık link, form doğrulama, resmi kayda çevirme, web başvurusu (v96, v98)', function (): array {
    $errors = [];
    $eq = static function (string $what, mixed $got, mixed $want) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = $what . ': beklenen ' . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };
    $read = static fn (string $p): string => (string) file_get_contents(APP_ROOT . '/' . $p);
    foreach (['Phone', 'TrUpper', 'IlIlce', 'SchemaCache', 'helpers', 'OnKayit'] as $c) {
        require_once APP_ROOT . "/core/{$c}.php";
    }

    // ── Link ────────────────────────────────────────────────────
    $token = OnKayit::newToken();
    $eq('jeton biçimi', OnKayit::isToken($token), true);
    $eq('jetonlar farklı', $token !== OnKayit::newToken(), true);
    $eq('bozuk jeton', OnKayit::isToken($token . "\n") || OnKayit::isToken('../x'), false);
    $now  = strtotime('2026-12-22 12:00:00');
    $link = ['used_at' => null, 'revoked_at' => null, 'expires_at' => '2026-12-22 12:30:00'];
    $eq('açık link', OnKayit::linkState($link, $now), 'ok');
    $eq('olmayan link', OnKayit::linkState(null, $now), 'yok');
    $eq('kullanılmış link', OnKayit::linkState(['used_at' => '2026-12-22 11:00:00'] + $link, $now), 'kullanildi');
    $eq('iptal link', OnKayit::linkState(['revoked_at' => '2026-12-22 11:00:00'] + $link, $now), 'iptal');
    $eq('süresi dolan link açılmaz', OnKayit::linkState($link, $now + 3000), 'suresi_doldu');
    $eq('açık formu gönderme toleransı', OnKayit::linkState($link, $now + 3000, true), 'ok');
    $eq('tolerans da biter', OnKayit::linkState($link, $now + 7200, true), 'suresi_doldu');
    $eq('geçersiz süre varsayılana düşer', OnKayit::normHours('9999'), OnKayit::DEFAULT_LINK_HOURS);
    $msg = OnKayit::shareMessage('KURUM', '{link}', '25 Aralık');
    $eq('mesajda link yeri', substr_count($msg, '{link}'), 1);

    // ── Form ────────────────────────────────────────────────────
    $post = [
        'first_name' => 'ışıl nida', 'last_name' => 'çiçek', 'tc_no' => '10000000146', 'phone' => '0532 111 22 33',
        'birth_date' => '2009-05-12', 'school_grade' => '11. Sınıf', 'city' => 'ANTALYA', 'district' => 'MANAVGAT',
        'veli_relationship' => ['anne', 'baba'], 'veli_first_name' => ['ayşe', ''], 'veli_last_name' => ['çiçek', ''],
        'veli_phone' => ['544 111 22 33', ''], 'kvkk_onay' => '1',
        'class_id' => '7', 'notes' => 'gizli', 'advisor_teacher_id' => '3', 'status' => 'resmi',
    ];
    $data = OnKayit::collect($post, true);
    $eq('BÜYÜK HARF', $data['first_name'] . ' ' . $data['last_name'], 'IŞIL NİDA ÇİÇEK');
    $eq('telefon', $data['phone'], '5321112233');
    $eq('boş veli kartı atılır', $data['veli_phone'], ['5441112233']);
    $eq('personel alanı halka açık formdan alınmaz', array_intersect(['class_id', 'notes', 'advisor_teacher_id', 'status'], array_keys($data)), []);
    $eq('geçerli form', OnKayit::validate($data, true, $post, []), []);
    foreach (['first_name', 'last_name', 'tc_no', 'phone', 'birth_date', 'school_grade'] as $k) {
        $eq("{$k} zorunlu", array_keys(OnKayit::validate(OnKayit::collect([$k => ''] + $post, true), true, $post, [])), [$k]);
    }
    foreach (['veli_first_name', 'veli_last_name', 'veli_phone'] as $k) {
        $eq("{$k} zorunlu", array_keys(OnKayit::validate(OnKayit::collect([$k => ['']] + $post, false), false, $post)), ['guardians']);
    }
    // Kısa ön kayıt (v98): ad, soyad, telefon, sınıf yeter; gerisi yalnız resmi kayıtta istenir
    $short = ['first_name' => 'ali', 'last_name' => 'can', 'phone' => '5321112233', 'school_grade' => '9. Sınıf',
              'veli_relationship' => ['anne'], 'veli_phone' => [''], 'veli_first_name' => [''], 'veli_last_name' => ['']];
    $quick = static fn (array $p): array => array_keys(OnKayit::validate(OnKayit::collect($p, false), false, $p, null, false));
    $eq('kısa ön kayıt yeterli', $quick($short), []);
    foreach (['first_name', 'last_name', 'phone', 'school_grade'] as $k) {
        $eq("kısa ön kayıtta {$k} zorunlu", $quick([$k => ''] + $short), [$k]);
    }
    $eq('yazılan isteğe bağlı alan yine denetlenir', $quick(['tc_no' => '123', 'birth_date' => '2030-01-01', 'veli_phone' => ['12']] + $short), ['tc_no', 'birth_date', 'guardians']);
    $eq('yarım veli bilgisi kaydedilebilir', $quick(['veli_first_name' => ['ayşe']] + $short), []);
    $eq('resmi kayıt tam bilgi ister', array_keys(OnKayit::validate(OnKayit::collect($short, false), false, $short)), ['tc_no', 'birth_date', 'guardians']);
    $eq('eksik listesi', OnKayit::missingForRegistration(OnKayit::collect($short, false)), ['TC Kimlik No', 'doğum tarihi', 'veli bilgileri']);
    $eq('KVKK onayı', array_keys(OnKayit::validate($data, true, ['kvkk_onay' => ''] + $post, [])), ['kvkk_onay']);
    $eq('sağlık notu ayrı onay ister', array_keys(OnKayit::validate(['health_notes' => 'ALERJİ'] + $data, true, $post, [])), ['saglik_onay']);
    $eq('dizi gönderilen alan', OnKayit::collect(['first_name' => ['x']], true)['first_name'], '');
    $eq('takip bugün', OnKayit::followUpState('2026-12-22', '2026-12-22'), 'bugun');
    $eq('takip gecikti', OnKayit::followUpState('2026-12-21', '2026-12-22'), 'gecikti');
    [$where] = OnKayit::whereFor(['ara' => '', 'durum' => 'hepsi', 'sinif' => '', 'donem' => 0, 'takip' => '']);
    $eq('taslak listeye karışmaz', $where, "p.status <> 'taslak'");

    // ── Uçlar ───────────────────────────────────────────────────
    $routes = $read('config/routes.php');
    $ctl    = $read('app/panel/controllers/OnKayitController.php');
    foreach (['store' => 'create', 'update' => 'update', 'convert' => 'convert', 'delete' => 'delete',
              'createLink' => 'create', 'linkDuration' => 'create', 'linkShared' => 'create', 'linkRevoke' => 'create'] as $m => $perm) {
        if (!preg_match('/function ' . $m . '\(.*?\n    \}/s', $ctl, $b)
            || !str_contains($b[0], "requirePermission('on_kayit_{$perm}')") || !str_contains($b[0], 'CSRF::verifyOrFail()')) {
            $errors[] = "OnKayitController::{$m} CSRF ve on_kayit_{$perm} yetkisi aramalı.";
        }
        if (!str_contains($routes, "'OnKayitController@{$m}'")) {
            $errors[] = "OnKayitController@{$m} rotası yok.";
        }
    }
    if (!preg_match('/function convert\(.*?\n    \}/s', $ctl, $b) || !str_contains($b[0], 'readForm($row, $back, true)')) {
        $errors[] = 'Resmi kayıt, TC / doğum tarihi / veli bilgisi olmadan açılmamalı.';
    }
    $form = $read('app/panel/controllers/OnKayitFormController.php');
    if (!preg_match('/function show\(.*?\n    \}/s', $form, $b) || str_contains($b[0], 'consumeLink')) {
        $errors[] = 'Linkin açılması (GET) linki tüketmemeli: WhatsApp önizlemesi de sayfayı açar.';
    }
    if (!(strpos($form, 'beginTransaction') < strpos($form, 'consumeLink(') && strpos($form, 'consumeLink(') < strpos($form, 'OnKayit::insert'))) {
        $errors[] = 'Link, kayıtla aynı transaction içinde ve kayıttan önce tüketilmeli.';
    }
    foreach (['no-store', 'no-referrer', 'noindex'] as $n) {
        if (!str_contains($form, $n)) {
            $errors[] = "Halka açık form «{$n}» başlığını göndermeli.";
        }
    }
    if (str_contains($read('core/OnKayit.php'), 'token VARCHAR') || !str_contains($read('core/OnKayit.php'), 'token_hash CHAR(64)')) {
        $errors[] = 'Link jetonu veritabanında yalnız özet olarak saklanmalı.';
    }
    if (!str_contains($read('panel/index.php'), 'on-kayit(?:-formu)?')) {
        $errors[] = 'Hata günlüğünde link jetonu gizlenmeli.';
    }
    $student = $read('app/panel/controllers/StudentController.php');
    if (!(strpos($student, "(\$opt['before_commit'])(") < strpos($student, "StudentHistory::logCreate(\$userId, StudentHistory::snapshot(\$db, \$userId), (string)"))) {
        $errors[] = 'Ön kayıt, öğrenci kaydıyla aynı transaction içinde «resmi» yapılmalı (before_commit).';
    }
    if (!str_contains($read('index.php'), "'on-kayit-formu'") || !is_file(APP_ROOT . '/assets/on-kayit/og.png')) {
        $errors[] = '/on-kayit/{jeton} yönlendirmesi ve önizleme görseli olmalı.';
    }

    // ── Web sitesindeki kayıt formu → taslak (v98) ──────────────
    $pub = $read('app/panel/controllers/PublicRegistrationController.php');
    foreach (['showForm' => 'webShow', 'register' => 'webSubmit'] as $m => $to) {
        if (!preg_match('/function ' . $m . '\(.*?\n    \}/s', $pub, $b) || !str_contains($b[0], "->{$to}()")) {
            $errors[] = "/panel/kayit ({$m}) Ön Kayıt kuruluyken OnKayitFormController::{$to} ile çalışmalı.";
        }
    }
    if (!preg_match('/function webSubmit\(.*?\n    \}/s', $form, $b)) {
        $errors[] = 'OnKayitFormController::webSubmit yok.';
    } else {
        foreach (['CSRF::verifyOrFail()', 'SubmitGuard::isDuplicate()', 'tooManyRequests(', 'recordRequest(', '$this->readForm($db)', "'source' => 'web'"] as $n) {
            if (!str_contains($b[0], $n)) {
                $errors[] = "webSubmit «{$n}» içermeli.";
            }
        }
        if (preg_match('/INSERT INTO users|Auth::attempt/', $form)) {
            $errors[] = 'Halka açık form öğrenci hesabı açmamalı; hesap yalnız personel onayıyla açılır.';
        }
    }
    $eq('taslak durumu', (bool) preg_match("/function draftExtra\(.*?'status'\s*=> 'taslak'/s", $form), true);
    $eq('kaynak adı', [OnKayit::sourceLabel('web'), OnKayit::sourceLabel('link'), OnKayit::sourceLabel('panel')], ['Web sitesinden geldi', 'Link ile geldi', '']);
    if (!str_contains($read('app/panel/views/on_kayit/_pencere.php'), 'Onayla ve Kaydı Aç')) {
        $errors[] = 'Taslak penceresinde «Onayla ve Kaydı Aç» düğmesi olmalı.';
    }
    if (!str_contains($read('core/FrontDesk.php'), 'OnKayit::drafts(')) {
        $errors[] = 'Anasayfa «Kayıt Bekleyen Başvurular» kutusu ön kayıt taslaklarını göstermeli.';
    }

    return ['errors' => $errors, 'note' => 'link durumları, zorunlu alanlar, KVKK, yetki/CSRF, transaction sırası ve web başvurusunun taslağa düşmesi denetlendi'];
});

// 78. SMS Aşama 1-2 (v97)
$runSection(78, 'SMS gönderim özeti, alıcı seçimi, gönderim geçmişi ve başarısızlara tekrar gönderme', function (): array {
    $errors = [];
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    $eq  = static function ($got, $want, string $what) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = $what . ': beklenen ' . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };
    foreach (['SmsTemplates', 'SmsBatches', 'SmsAudience'] as $c) {
        require_once APP_ROOT . "/core/{$c}.php";
    }

    // 1. Alıcı seçimi
    $sel = SmsAudience::parse(['who' => 'students', 'roles' => ['veli', 'ogretmen', 'admin'], 'students' => '5,7,5,x,0', 'classes' => ['3', ['4']]]);
    $eq([$sel['who'], $sel['roles'], $sel['students'], $sel['classes']], ['students', ['veli'], [5, 7], [3]], 'Seçim ayıklanır; öğrenci seçerken öğretmen düşer');
    $eq(count(SmsAudience::parse(['who' => 'students', 'students' => implode(',', range(1, 1500))])['students']), 1500, '1000\'den çok öğrenci kesilmez');
    $eq(SmsAudience::parse(['who' => 'hepsi'])['who'], '', 'Bilinmeyen seçim kabul edilmez');
    $eq(SmsAudience::problem(SmsAudience::parse(['who' => 'classes', 'roles' => ['veli']])), 'En az bir sınıf işaretleyin.', 'Sınıfsız gönderim herkese gitmez');
    $eq(SmsAudience::problem(SmsAudience::parse(['who' => 'all'])), 'Veli, öğrenci ya da öğretmenden en az birini işaretleyin.', 'Rol zorunlu');
    $eq(SmsAudience::problem(SmsAudience::parse(['who' => 'manual', 'manual_phones' => '532'])), null, 'Elle numarada rol istenmez');
    $m = SmsAudience::manual("0532 111 22 33\n5321112233, 12345");
    $eq([array_column($m['rows'], 'phone'), $m['bad']], [['5321112233'], ['12345']], 'Elle numara tekilleşir, hatalı ayrılır');
    $stu = [['id' => 1, 'name' => 'ALİ', 'phone' => '', 'class_name' => '9-A'], ['id' => 2, 'name' => 'CAN', 'phone' => '05420000001', 'class_name' => '9-B'], ['id' => 3, 'name' => 'ECE', 'phone' => null, 'class_name' => null]];
    $g   = static fn (int $id, string $n, string $p): array => ['id' => $id, 'first_name' => $n, 'last_name' => 'ÖZ', 'phone' => $p];
    $gs  = [1 => [$g(11, 'AYŞE', '5320000001'), $g(12, 'VELİ', '5320000002')], 2 => [$g(11, 'AYŞE', '5320000001')]];
    $r   = SmsAudience::fromStudents($stu, $gs, ['ogrenci', 'veli'], true);
    $eq([array_column($r['rows'], 'user_id'), $r['no_phone']], [[11, 11, 2], ['ALİ', 'ECE (veli)', 'ECE']], 'Öncelikli veli + öğrenci; telefonu olmayanlar listelenir');
    $eq(count(SmsAudience::fromStudents($stu, $gs, ['veli'], false)['rows']), 3, 'Öncelikli işaretsizse bütün veliler');

    // 2. Mesajlar öğrenciye bağlanır; iki çocuğa ortak tek mesaj öğrencisiz kalır
    $b = SmsTemplates::messages('Merhaba {ad}', SmsAudience::fromStudents($stu, $gs, ['veli'], true)['rows'], []);
    $eq([count($b['messages']), $b['messages'][0]['student_id'], $b['messages'][0]['user_id']], [1, null, 11], 'Ortak mesaj bir kez gider');
    $b = SmsTemplates::messages('{ogrenci}', SmsAudience::fromStudents($stu, $gs, ['veli'], true)['rows'], []);
    $eq(array_column($b['messages'], 'student_id'), [1, 2], 'Kişiye özel mesaj öğrencisine bağlı');
    $b = SmsTemplates::messages('Sayın {veli}', $r['rows'], []);
    $eq([$b['skipped'], $b['skipped_names'], $b['blank']], [1, ['CAN'], ['veli']], 'Veli adı boş kalan öğrenci atlanır ve adı gösterilir');
    $eq(SmsTemplates::readable('Merhaba {ad}'), 'Merhaba (Alıcının adı)', 'Geçmişte kod görünmez');

    // 3. Durumlar ve tekrar gönderme
    $log  = static fn (string $st, string $resp = '{"status":false}', ?string $re = null): array => ['status' => $st, 'api_response' => $resp, 'retried_at' => $re];
    $logs = [$log('sent'), $log('failed'), $log('failed', '{"status":false,"uncertain":true}'), $log('failed', '{}', '2026-12-22 10:00:00')];
    $rt   = SmsBatches::retryable($logs);
    $eq([count($rt['sure']), count($rt['maybe'])], [1, 1], 'Gönderilen ve daha önce tekrarlanan yeniden gitmez; belirsiz ayrı');
    $eq(array_map(static fn (array $l): string => SmsBatches::statusLabel($l)[0], $logs), ['Gönderildi', 'Gönderilemedi', 'Belirsiz', 'Tekrar gönderildi'], 'Durum adları');
    $now = strtotime('2026-12-22 12:00:00');
    $bt  = static fn (?string $fin, int $s, int $f): string => SmsBatches::batchLabel(['created_at' => '2026-12-22 11:00:00', 'finished_at' => $fin, 'sent' => $s, 'failed' => $f], $now)[0];
    $eq([$bt('x', 3, 0), $bt('x', 2, 1), $bt('x', 0, 3), $bt(null, 0, 0)], ['Tamam', 'Eksik gitti', 'Gönderilemedi', 'Yarıda kaldı'], 'Gönderim durumu');
    $eq(SmsBatches::phoneForms(['05321112233', '5321112233', 'x']), ['5321112233', '05321112233'], 'Eski ve yeni telefon yazımı');

    // 4. Uçlar: yetki, CSRF, çift gönderim, özet anahtarı
    $ctl  = $src('app/panel/controllers/SmsController.php');
    $body = static function (string $fn) use ($ctl): string {
        $i = (int) strpos($ctl, "function {$fn}(");
        return substr($ctl, $i, (int) strpos($ctl, "\n    }\n", $i) - $i);
    };
    foreach (['send' => ["requirePermission('sms_send')", 'CSRF::verifyOrFail()', 'SubmitGuard::once()', "hash_equals(\$p['key']", 'closedReason(', "AuditService::log('SMS_SEND'"],
        'retry' => ["requirePermission('sms_send')", 'CSRF::verifyOrFail()', 'SubmitGuard::once()', 'closedReason(', 'requireBatch('],
        'preview' => ["requirePermission('sms_send')", 'CSRF::verifyOrFail()'], 'batch' => ["requirePermission('sms_read')", 'requireBatch('],
        'studentList' => ["requirePermission('sms_send')", 'SmsAudience::lists()'], 'logs' => ["requirePermission('sms_read')", 'TeacherScope::applies()']] as $fn => $needs) {
        foreach ($needs as $n) {
            if (!str_contains($body($fn), $n)) $errors[] = "SmsController::{$fn} içinde {$n} olmalı.";
        }
    }
    if (str_contains($body('preview'), 'SmsBatches::run') || str_contains($body('preview'), 'sendBulk')) $errors[] = 'Özet mesaj göndermemeli.';
    foreach (SmsAudience::LISTS as $k => [$l, $perm]) {
        if (!isset(PermissionCatalog::EFFECTIVE[$perm])) $errors[] = "Hazır liste {$k}: yetki {$perm} tanınmıyor.";
    }
    foreach (["'/panel/sms/gonder/onizle'", "'/panel/sms/gonder/liste'", "'/panel/sms/loglar/{id}'", "'/panel/sms/loglar/{id}/tekrar'"] as $r2) {
        if (!str_contains($src('config/routes.php'), $r2)) $errors[] = "Rota yok: {$r2}";
    }

    // 5. API şifresi ekrana basılmaz, boş kutu eskisini korur; Anasayfa'dan gelen listelerde tutar yok
    if (preg_match('/value="[^"]*sms_api_password/', $src('app/panel/views/sms/settings.php'))) $errors[] = 'API şifresi sayfaya yazılmamalı.';
    if (!str_contains($body('saveSettings'), "\$key === 'sms_api_password'")) $errors[] = 'Boş API şifresi eskisini silmemeli.';

    // 6. Kart, öğrenci kartı sekmesi, SMS kaydı eski şemada da çalışır
    if (substr_count($src('app/panel/controllers/SuperAdminController.php'), "'sms_batches'") < 3) $errors[] = 'sms_batches migrasyon kartı bağlı değil.';
    if (!str_contains($src('app/panel/controllers/StudentController.php'), "\$tabs['mesajlar']") || !str_contains($src('app/panel/views/students/show.php'), "\$tab === 'mesajlar'")) $errors[] = 'Öğrenci kartında Mesajlar sekmesi olmalı.';
    $svc = $src('core/SmsService.php');
    if (!str_contains($svc, 'SmsBatches::ready($db)') || !str_contains($svc, "'uncertain' => true")) $errors[] = 'SmsService kart yokken eski kolonlara yazmalı ve belirsiz sonucu ayırmalı.';
    if (preg_match('/DROP |DELETE FROM|TRUNCATE/', $src('core/SmsBatches.php'))) $errors[] = 'Gönderim geçmişi veri silmemeli.';
    if (!str_contains($src('assets/panel/js/sms-compose.js'), '/panel/sms/gonder/onizle')) $errors[] = 'Gönderim ekranı önce özet göstermeli.';

    return ['errors' => $errors, 'note' => 'Alıcı seçimi, özet anahtarı, öğrenciye bağlama, durumlar, tekrar gönderme, yetkiler ve API şifresi gizliliği doğrulandı'];
});

// =========================================================================
// 79. Öğrenci Kartı — İdareci Notları (v98)
// =========================================================================
$runSection(79, 'Öğrenci Kartı — İdareci Notları (erişim, doğrulama, çöp kutusu, geçmiş)', function (): array {
    $errors = [];
    $src = static fn(string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);
    require_once APP_ROOT . '/core/StudentNotes.php';
    require_once APP_ROOT . '/core/TrashBin.php';
    require_once APP_ROOT . '/core/TrUpper.php';
    require_once APP_ROOT . '/core/UserPurge.php';
    require_once APP_ROOT . '/core/StudentHistory.php';

    $eq = static function ($got, $want, string $what) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = "{$what}: beklenen " . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };

    // 1. Rol ailesi kapısı: yalnız Süper Admin, Müdür, Kurucu, Önbüro
    foreach (['admin', 'yonetici', 'kurucu', 'muhasebe'] as $okFam) {
        $eq(StudentNotes::isAllowedFamily($okFam), true, "{$okFam} idareci notu ailesinde olmalı");
    }
    foreach (['rehberlik', 'ogretmen', 'ogrenci', 'veli', '', 'ozel_bilinmeyen'] as $noFam) {
        $eq(StudentNotes::isAllowedFamily($noFam), false, "{$noFam} idareci notu görmemeli");
    }

    // 2. Oturum + yetki matrisi (özel roller dahil)
    $oldSess = $_SESSION ?? null;
    $cacheProp = new ReflectionProperty(Auth::class, '_permCache');
    $cacheProp->setAccessible(true);
    $oldCache = $cacheProp->getValue();
    $setUser = static function (string $role, ?string $base, string $portal, array $perms) use ($cacheProp): void {
        $_SESSION = ['auth' => ['id' => 991, 'role_name' => $role, 'base_role' => $base, 'portal_type' => $portal, 'checked_at' => time()]];
        $cacheProp->setValue(null, [991 => $perms]);
    };
    $allStudent = ['students_read' => true, 'students_update' => true, 'students_delete' => true];
    $onburoPerm = ['students_read' => true, 'students_update' => true, 'students_delete' => false];

    $setUser('admin', null, 'super_admin', []);
    $eq([StudentNotes::canView(), StudentNotes::canCreate(), StudentNotes::canUpdate(), StudentNotes::canDelete()], [true, true, true, true], 'Süper Admin tam yetkili');

    $setUser('yonetici', null, 'idareci', $allStudent);
    $eq([StudentNotes::canView(), StudentNotes::canCreate(), StudentNotes::canUpdate(), StudentNotes::canDelete()], [true, true, true, true], 'Müdür tam yetkili');

    $setUser('muhasebe', null, 'idareci', $onburoPerm);
    $eq([StudentNotes::canView(), StudentNotes::canCreate(), StudentNotes::canUpdate(), StudentNotes::canDelete()], [true, true, true, true], 'Önbüro students_delete olmadan da notu görür/ekler/düzenler/siler');

    $setUser('kurucu', null, 'idareci', ['students_read' => true]);
    $eq([StudentNotes::canView(), StudentNotes::canCreate(), StudentNotes::canUpdate(), StudentNotes::canDelete()], [true, false, false, false], 'Kurucu salt okuma ile yalnız görür');

    $setUser('ozel_idare', 'yonetici', 'idareci', $onburoPerm);
    $eq([StudentNotes::canView(), StudentNotes::canCreate(), StudentNotes::canDelete()], [true, true, true], 'Yönetici tabanlı özel rol ekleme/düzenleme yetkisiyle silebilir');

    foreach ([['rehberlik', null, 'idareci'], ['ogretmen', null, 'ogretmen'], ['ozel_rehb', 'rehberlik', 'idareci'], ['ozel_ogr', 'ogretmen', 'ogretmen'], ['ogrenci', null, 'ogrenci'], ['veli', null, 'veli']] as [$r, $b, $p]) {
        $setUser($r, $b, $p, $allStudent);
        $eq([StudentNotes::canView(), StudentNotes::canCreate(), StudentNotes::canUpdate(), StudentNotes::canDelete()], [false, false, false, false], "{$r} öğrenci yetkisi olsa bile notu görmemeli");
    }

    $_SESSION = $oldSess;
    $cacheProp->setValue(null, $oldCache);

    // 3. Normalizasyon & doğrulama (Türkçe BÜYÜK HARF + satır sonu koruma + sınırlar)
    $eq(StudentNotes::normalize("  veli ile  görüşüldü\nısparta / istanbul  "), "VELİ İLE GÖRÜŞÜLDÜ\nISPARTA / İSTANBUL", 'Türkçe BÜYÜK HARF ve satır sonu korunur');
    $eq(StudentNotes::validate(''), 'Not metni boş olamaz.', 'Boş not reddedilir');
    $eq(StudentNotes::validate(str_repeat('A', StudentNotes::MAX_LENGTH)), null, 'Üst sınır kabul edilir');
    if (StudentNotes::validate(str_repeat('A', StudentNotes::MAX_LENGTH + 1)) === null) {
        $errors[] = 'Üst sınırı aşan not reddedilmeli.';
    }

    // 4. Satır biçimleme & Çöp Kutusu başlığı
    $fmt = StudentNotes::formatRow([
        'id' => 12, 'student_id' => 55, 'note' => 'VELİ ARANDI',
        'created_by' => 3, 'updated_by' => 4,
        'author_first' => 'AHMET', 'author_last' => 'YILMAZ',
        'editor_first' => 'AYŞE', 'editor_last' => 'KAYA',
        'created_at' => '2026-12-22 10:30:00', 'updated_at' => '2026-12-22 11:45:00',
    ]);
    $eq([$fmt['id'], $fmt['author_name'], $fmt['editor_name'], $fmt['is_edited']], [12, 'AHMET YILMAZ', 'AYŞE KAYA', true], 'formatRow alanları');
    $tTitle = StudentNotes::trashTitle('ELİF ÖNER', str_repeat('NOT ', 30));
    if (!str_starts_with($tTitle, 'ELİF ÖNER — ') || !str_ends_with($tTitle, '…')) {
        $errors[] = 'trashTitle uzun notu kısaltmalı: ' . $tTitle;
    }

    // 5. Şema & sistem entegrasyonları
    $ddl = StudentNotes::schemaSql();
    foreach (['CREATE TABLE IF NOT EXISTS student_admin_notes', 'student_id', 'note', 'created_by', 'updated_by', 'created_at', 'updated_at'] as $tok) {
        if (!str_contains($ddl, $tok)) $errors[] = "schemaSql eksik: {$tok}";
    }
    if (!isset(TrashBin::MODULES[StudentNotes::TRASH_MODULE])) $errors[] = 'TrashBin::MODULES ogrenci_idareci_not içermeli.';
    if (($tgt = TrUpper::DB_TARGETS[StudentNotes::TABLE] ?? null) !== ['note' => true]) $errors[] = 'TrUpper::DB_TARGETS student_admin_notes içermeli.';
    if (!isset(UserPurge::LABELS[StudentNotes::TABLE])) $errors[] = 'UserPurge::LABELS student_admin_notes içermeli.';

    foreach (['STUDENT_ADMIN_NOTE_CREATE', 'STUDENT_ADMIN_NOTE_UPDATE', 'STUDENT_ADMIN_NOTE_DELETE'] as $act) {
        if (!isset(StudentHistory::ACTIONS[$act])) $errors[] = "StudentHistory::ACTIONS {$act} içermeli.";
    }
    $descAdd = StudentHistory::describe(['action' => 'STUDENT_ADMIN_NOTE_CREATE', 'new_values' => json_encode(['note' => 'DENEME']), 'created_at' => '2026-12-22 12:00:00']);
    $eq($descAdd['lines'], ['Not: DENEME'], 'StudentHistory ekleme satırı');
    $descUpd = StudentHistory::describe(['action' => 'STUDENT_ADMIN_NOTE_UPDATE', 'old_values' => json_encode(['note' => 'ESKİ']), 'new_values' => json_encode(['note' => 'YENİ']), 'created_at' => '2026-12-22 12:00:00']);
    $eq($descUpd['lines'], ['Not: ESKİ → YENİ'], 'StudentHistory düzenleme satırı');
    $descDel = StudentHistory::describe(['action' => 'STUDENT_ADMIN_NOTE_DELETE', 'old_values' => json_encode(['note' => 'SİL']), 'created_at' => '2026-12-22 12:00:00']);
    $eq($descDel['lines'], ['Silinen not: SİL'], 'StudentHistory silme satırı');

    // 6. Rotalar, denetleyici, görünüm ve migrasyon kartı kontrolleri
    $routes = $src('config/routes.php');
    foreach ([
        "'/panel/ogrenci/{id}/not/ekle'",
        "'/panel/ogrenci/{id}/not/{nid}/guncelle'",
        "'/panel/ogrenci/{id}/not/{nid}/sil'",
    ] as $path) {
        if (!str_contains($routes, $path)) $errors[] = "config/routes.php eksik: {$path}";
    }
    if (!str_contains($src('panel/index.php'), "/core/StudentNotes.php")) $errors[] = 'panel/index.php StudentNotes.php yüklemeli.';
    $sa = $src('app/panel/controllers/SuperAdminController.php');
    foreach (["'student_admin_notes'", 'StudentNotes::apply($db)', 'studentAdminNotesCard'] as $tok) {
        if (!str_contains($sa, $tok)) $errors[] = "SuperAdminController migrasyon kartı eksik: {$tok}";
    }
    $sc = $src('app/panel/controllers/StudentController.php');
    foreach (['function storeAdminNote', 'function updateAdminNote', 'function deleteAdminNote', 'StudentNotes::requireManager()', 'SubmitGuard::once("/panel/ogrenci/{$id}")'] as $tok) {
        if (!str_contains($sc, $tok)) $errors[] = "StudentController eksik: {$tok}";
    }
    if (preg_match('/function deleteAdminNote\b.*?students_delete/s', $sc)) {
        $errors[] = 'StudentController::deleteAdminNote students_delete değil students_update aramalı.';
    }
    if (!str_contains($src('app/panel/views/students/show.php'), "_admin_notes.php")) $errors[] = 'students/show.php _admin_notes.php içermeli.';
    $view = $src('app/panel/views/students/_admin_notes.php');
    foreach (['spAdminNoteAddForm', 'data-anote-edit-form', 'data-anote-delete-form', 'CSRF::field()', 'student-notes.js'] as $tok) {
        if (!str_contains($view, $tok)) $errors[] = "_admin_notes.php eksik: {$tok}";
    }

    return ['errors' => $errors, 'note' => 'İdareci notu rol ailesi/yetki matrisi, BÜYÜK HARF doğrulama, Çöp Kutusu, İşlem Geçmişi ve migrasyon kartı denetlendi'];
});

// =========================================================================
// 80. Cron Kurulum Kutusu — zaman ve komut ayrı (v99)
// =========================================================================
$runSection(80, 'Cron Kurulum Kutusu (cPanel: zaman ve komut ayrı, ayrı Kopyala)', function (): array {
    $errors = [];
    $src = static fn(string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);
    require_once APP_ROOT . '/core/CronLine.php';
    require_once APP_ROOT . '/core/FinanceReminders.php';
    require_once APP_ROOT . '/core/DersProgramiYayin.php';

    // 1. Saf çekirdek
    $boxes = [
        'etut_reminders_cron.php'    => ['minute', CronLine::build('etut_reminders_cron.php', 'minute')],
        'dp_reminders_cron.php'      => ['minute', DersProgramiYayin::cronBox()],
        'finance_reminders_cron.php' => ['hour', FinanceReminders::cronBox()],
        'db_backup_cron.php'         => ['hour', CronLine::build('db_backup_cron.php', 'hour')],
    ];
    $want = [
        'minute' => ['* * * * *', 'Once Per Minute (* * * * *)', ['minute' => '*', 'hour' => '*', 'day' => '*', 'month' => '*', 'weekday' => '*']],
        'hour'   => ['0 * * * *', 'Once Per Hour (0 * * * *)', ['minute' => '0', 'hour' => '*', 'day' => '*', 'month' => '*', 'weekday' => '*']],
    ];
    foreach ($boxes as $script => [$every, $b]) {
        [$sched, $preset, $fields] = $want[$every];
        if (($b['every'] ?? '') !== $every) $errors[] = "{$script}: sıklık {$every} olmalı.";
        if (($b['schedule'] ?? '') !== $sched) $errors[] = "{$script}: zaman «{$sched}» olmalı.";
        if (($b['preset'] ?? '') !== $preset) $errors[] = "{$script}: Common Settings adı «{$preset}» olmalı.";
        if (($b['fields'] ?? null) !== $fields) $errors[] = "{$script}: Minute…Weekday kutuları hatalı.";
        if (array_keys($b['field_labels'] ?? []) !== array_keys($fields)) $errors[] = "{$script}: kutu adları sırası hatalı.";
        $cmd = (string) ($b['command'] ?? '');
        if (!str_starts_with($cmd, 'php /') || !str_ends_with($cmd, '/scripts/' . $script . ' >/dev/null 2>&1')) {
            $errors[] = "{$script}: komut «php <gerçek yol> >/dev/null 2>&1» olmalı: {$cmd}";
        }
        if (str_contains($cmd, '*')) $errors[] = "{$script}: komutta yıldız olmamalı (cPanel Command kutusu).";
        $real = realpath(APP_ROOT . '/scripts/' . $script);
        if ($real === false || !str_contains($cmd, $real)) $errors[] = "{$script}: komut betiğin gerçek yolunu kullanmalı.";
        if (($b['line'] ?? '') !== $sched . ' ' . $cmd) $errors[] = "{$script}: tek satır = zaman + komut olmalı.";
        if (preg_match('/token|secret|key=|pass/i', $cmd)) $errors[] = "{$script}: komutta anahtar/şifre olmamalı.";
    }
    try { CronLine::build('x.php', 'gun'); $errors[] = 'Bilinmeyen sıklık reddedilmeli.'; } catch (InvalidArgumentException $e) {}
    if (CronLine::command('../../etc/x.php') !== 'php ' . APP_ROOT . '/scripts/x.php >/dev/null 2>&1') $errors[] = 'Betik adı scripts/ dışına çıkmamalı.';

    // 2. Görünüm parçası: 5 zaman kutusu + komut, her biri kendi Kopyala düğmesiyle
    foreach ($boxes as $script => [$every, $cronBox]) {
        ob_start();
        require APP_ROOT . '/app/panel/views/partials/_cron_box.php';
        $html = (string) ob_get_clean();
        preg_match_all('/data-cron-copy="([^"]*)"/', $html, $m);
        $vals = array_map(static fn($v) => html_entity_decode($v, ENT_QUOTES, 'UTF-8'), $m[1]);
        $expect = array_merge(array_values($cronBox['fields']), [$cronBox['command']]);
        if ($vals !== $expect) $errors[] = "{$script}: kutuda 5 zaman + 1 komut Kopyala düğmesi olmalı.";
        foreach (['Minute', 'Hour', 'Day', 'Month', 'Weekday', 'Command', 'Common Settings', $cronBox['preset']] as $tok) {
            if (!str_contains($html, htmlspecialchars($tok, ENT_QUOTES, 'UTF-8'))) $errors[] = "{$script}: kutuda «{$tok}» yazmalı.";
        }
        if (preg_match('/\*\s+\*\s+\*\s+\*\s*\*?\s*php\s/', $html) || str_contains($html, '0 * * * * php')) {
            $errors[] = "{$script}: kutu yıldızlı tek satırı göstermemeli.";
        }
    }
    $cronBox = null;
    ob_start();
    require APP_ROOT . '/app/panel/views/partials/_cron_box.php';
    if (trim((string) ob_get_clean()) !== '') $errors[] = 'Kutu bilgisi yoksa parça boş çizmeli.';

    // 3. Dört ekran kutuyu kullanır; eski yıldızlı satır kalmadı
    $screens = [
        'app/panel/views/etut/talep_manage.php'     => ["CronLine::build('etut_reminders_cron.php', 'minute')", 'partials/_cron_box.php'],
        'app/panel/views/finance/sms_reminders.php' => ['partials/_cron_box.php'],
        'app/panel/views/super_admin/backups.php'   => ["\$bk['cron_box']", 'partials/_cron_box.php'],
        'assets/panel/js/ders-programi.js'          => ['cronBoxHtml(r.cron)', 'data-cron-copy', 'Common Settings'],
        'core/DbBackup.php'                         => ["CronLine::build('db_backup_cron.php', 'hour')", "'cron_box'"],
        'core/DersProgramiYayin.php'                => ["'cron'      => self::cronBox()"],
        'app/panel/controllers/FinanceReminderController.php' => ["'cronBox'"],
        'assets/panel/js/panel.js'                  => ['[data-cron-copy]', 'navigator.clipboard'],
        'panel/index.php'                           => ['/core/CronLine.php'],
    ];
    foreach ($screens as $rel => $toks) {
        $code = $src($rel);
        foreach ($toks as $tok) if (!str_contains($code, $tok)) $errors[] = "{$rel} eksik: {$tok}";
    }
    if (str_contains($src('app/panel/views/etut/talep_manage.php'), '* * * * * php')) $errors[] = 'Etüt ekranında yıldızlı tek satır kalmamalı.';
    if (str_contains($src('app/panel/views/finance/sms_reminders.php'), '$h($cronCommand)')) $errors[] = 'SMS ekranı tek satırı göstermemeli.';
    if (str_contains($src('app/panel/views/super_admin/backups.php'), "\$e(\$bk['cron_line'])")) $errors[] = 'Yedek ekranı tek satırı göstermemeli.';
    if (str_contains($src('assets/panel/js/ders-programi.js'), 'esc(r.cron_cmd')) $errors[] = 'Ders programı ekranı eski komut satırını göstermemeli.';

    // 4. JS kutusu PHP kutusuyla aynı düğmeleri üretir (Node varsa)
    $note = 'Node yok, JS kutusu atlandı';
    $node = trim((string) @shell_exec('command -v node 2>/dev/null'));
    if ($node !== '') {
        $js = $src('assets/panel/js/ders-programi.js');
        $start = strpos($js, 'function cronBoxHtml(c)');
        $end = $start === false ? false : strpos($js, "\n  }\n", $start);
        if ($start === false || $end === false) {
            $errors[] = 'ders-programi.js cronBoxHtml bulunamadı.';
        } else {
            $fn = substr($js, $start, $end - $start + 4);
            $b = DersProgramiYayin::cronBox();
            $tmp = tempnam(sys_get_temp_dir(), 'cron') . '.js';
            file_put_contents($tmp, "const esc = (s) => String(s ?? '').replace(/[&<>\"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '\"': '&quot;', \"'\": '&#39;' }[c]));\n"
                . $fn . "\nprocess.stdout.write(cronBoxHtml(" . json_encode($b) . ") + '\\n@@' + cronBoxHtml(null));\n");
            $out = (string) @shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($tmp) . ' 2>&1');
            @unlink($tmp);
            [$html, $empty] = array_pad(explode("\n@@", $out, 2), 2, 'x');
            preg_match_all('/data-cron-copy="([^"]*)"/', $html, $m);
            $vals = array_map(static fn($v) => html_entity_decode($v, ENT_QUOTES, 'UTF-8'), $m[1]);
            if ($vals !== array_merge(array_values($b['fields']), [$b['command']])) $errors[] = 'JS kutusu 5 zaman + 1 komut düğmesi üretmeli: ' . substr($out, 0, 200);
            if (!str_contains($html, 'Once Per Minute (* * * * *)')) $errors[] = 'JS kutusu Common Settings adını yazmalı.';
            if (trim($empty) !== '') $errors[] = 'JS kutusu bilgi yoksa boş dönmeli.';
            $note = 'JS kutusu Node ile denetlendi';
        }
    }

    return ['errors' => $errors, 'note' => 'Dört ekranın cron kutusu (zaman + komut ayrı), gerçek yol ve kopyalama denetlendi; ' . $note];
});

// =========================================================================
// 81. Bursluluk Karekod Büyütme & İdareci Karekod Giriş Sistemi
// =========================================================================
$runSection(81, 'Bursluluk Karekod Büyütme & İdareci Karekod Giriş Sistemi', function (): array {
    $errors = [];
    $read   = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);

    require_once APP_ROOT . '/core/BurslulukCheckin.php';
    if (!class_exists('QrCodeSvg')) {
        require_once APP_ROOT . '/core/QrCodeSvg.php';
    }

    // 81.1 parseScanInput saf birim testleri
    $parseCases = [
        ['https://bilgetercih.com/bursluluk?kod=BTB-26-ABC123', 'qr', 'BTB-26-ABC123'],
        ['http://bilgetercih.com/bursluluk?sekme=sorgula&kod=btb-26-xyz789', 'qr', 'BTB-26-XYZ789'],
        ['kod=BTB-26-QRCODE', 'qr', 'BTB-26-QRCODE'],
        ['BTB-26-ABC123', 'kod', 'BTB-26-ABC123'],
        ['  btb-26-7k4m9p  ', 'kod', 'BTB-26-7K4M9P'],
        ['10000000146', 'tc', '10000000146'],
        ['12345678901', 'invalid', '12345678901'],
        ['', 'invalid', ''],
        ['   ', 'invalid', ''],
        ['BTB-1', 'invalid', ''],
        ['https://bilgetercih.com/bursluluk?kod=GECERSIZ', 'invalid', ''],
        ['merhaba dunya', 'invalid', ''],
    ];
    foreach ($parseCases as [$raw, $wantType, $wantVal]) {
        $got = BurslulukCheckin::parseScanInput($raw);
        if (($got['type'] ?? null) !== $wantType || ($got['value'] ?? null) !== $wantVal) {
            $errors[] = "parseScanInput('{$raw}'): beklenen ({$wantType}, {$wantVal}), gelen ("
                . ($got['type'] ?? 'null') . ', ' . ($got['value'] ?? 'null') . ')';
        }
        if ($wantType === 'invalid' && empty($got['error'])) {
            $errors[] = "parseScanInput('{$raw}'): invalid durumda hata mesajı dönmeli.";
        }
    }

    // 81.2 evaluateEntry karar motoru testleri
    $seansA = '1. Gün — Cumartesi 10:00 (1. Seans)';
    $seansB = '2. Gün — Pazar 14:00 (4. Seans)';

    $eAllow = BurslulukCheckin::evaluateEntry(['status' => 'onaylandi', 'seans' => $seansA], $seansA, false);
    if ($eAllow['decision'] !== 'allow' || !$eAllow['can_confirm'] || !empty($eAllow['needs_force'])) {
        $errors[] = 'evaluateEntry: aynı seanstaki onaylı öğrenci allow dönmeli.';
    }

    $eYeni = BurslulukCheckin::evaluateEntry(['status' => 'yeni', 'seans' => $seansA], '', false);
    if ($eYeni['decision'] !== 'allow' || !$eYeni['can_confirm']) {
        $errors[] = 'evaluateEntry: seans seçilmemişken yeni başvuru allow dönmeli.';
    }

    $eAlready = BurslulukCheckin::evaluateEntry(['status' => 'sinava_girdi', 'seans' => $seansA], $seansA, true);
    if ($eAlready['decision'] !== 'already' || $eAlready['can_confirm']) {
        $errors[] = 'evaluateEntry: sinava_girdi kaydı already dönmeli ve tekrar onaylanamamalı.';
    }

    $eCancelled = BurslulukCheckin::evaluateEntry(['status' => 'iptal', 'seans' => $seansA], $seansA, true);
    if ($eCancelled['decision'] !== 'cancelled' || $eCancelled['can_confirm']) {
        $errors[] = 'evaluateEntry: iptal kaydı cancelled dönmeli ve onaylanamamalı.';
    }

    $eMismatch = BurslulukCheckin::evaluateEntry(['status' => 'onaylandi', 'seans' => $seansA], $seansB, false);
    if ($eMismatch['decision'] !== 'session_mismatch' || !$eMismatch['can_confirm'] || empty($eMismatch['needs_force'])) {
        $errors[] = 'evaluateEntry: farklı seans session_mismatch + needs_force=true dönmeli.';
    }

    $eForce = BurslulukCheckin::evaluateEntry(['status' => 'onaylandi', 'seans' => $seansA], $seansB, true);
    if ($eForce['decision'] !== 'allow' || !$eForce['can_confirm']) {
        $errors[] = 'evaluateEntry: forceSession=true iken farklı seans allow dönmeli.';
    }

    $eNoSeans = BurslulukCheckin::evaluateEntry(['status' => 'onaylandi', 'is_internal' => 1, 'seans' => ''], '', false);
    if ($eNoSeans['decision'] !== 'no_session' || !$eNoSeans['can_confirm'] || empty($eNoSeans['needs_force'])) {
        $errors[] = 'evaluateEntry: seansı boş kurum içi öğrenci no_session + needs_force=true dönmeli.';
    }

    $eNoSeansForce = BurslulukCheckin::evaluateEntry(['status' => 'onaylandi', 'is_internal' => 1, 'seans' => ''], '', true);
    if ($eNoSeansForce['decision'] !== 'allow') {
        $errors[] = 'evaluateEntry: forceSession=true iken seansı boş kurum içi öğrenci allow dönmeli.';
    }

    // 81.3 Migrasyon yardımcı fonksiyonları & SchemaCache metodu
    $fullStatus = ['table' => true, 'checked_in_at' => true, 'checked_in_by' => true, 'checkin_method' => true, 'idx_ba_checkin' => true];
    $missStatus = ['table' => true, 'checked_in_at' => true, 'checked_in_by' => false, 'checkin_method' => false, 'idx_ba_checkin' => false];
    if (!BurslulukCheckin::isApplied($fullStatus) || BurslulukCheckin::isApplied($missStatus)) {
        $errors[] = 'BurslulukCheckin::isApplied() beklenen sonucu döndürmüyor.';
    }
    if (!str_contains(BurslulukCheckin::describe($missStatus), 'checked_in_by')) {
        $errors[] = 'BurslulukCheckin::describe() eksik kolonları listelemeli.';
    }
    $checkinClassSrc = $read('core/BurslulukCheckin.php');
    if (str_contains($checkinClassSrc, 'SchemaCache::hasColumn') || !str_contains($checkinClassSrc, 'SchemaCache::columnExists')) {
        $errors[] = 'core/BurslulukCheckin.php SchemaCache::columnExists kullanmalı.';
    }

    // 81.4 Rotalar, RoleMiddleware, menü, Migrasyon Merkezi, panel/index.php
    $routes = $read('config/routes.php');
    foreach ([
        "get( '/panel/bursluluk/karekod-giris',"         => 'BurslulukController@qrCheckin',
        "post('/panel/bursluluk/karekod-giris/sorgula'," => 'BurslulukController@qrCheckinLookup',
        "post('/panel/bursluluk/karekod-giris/onayla',"  => 'BurslulukController@qrCheckinConfirm',
        "post('/panel/bursluluk/karekod-giris/geri-al'," => 'BurslulukController@qrCheckinUndo',
    ] as $path => $action) {
        if (!preg_match('#Router::' . preg_quote($path, '#') . "\s*'" . preg_quote($action, '#') . "',\s*\\\$bursAction#", $routes)) {
            $errors[] = "config/routes.php: {$action} \$bursAction ile tanımlı olmalı.";
        }
    }

    $mw = $read('middleware/RoleMiddleware.php');
    $posQr = strpos($mw, "'/panel/bursluluk/karekod-giris'");
    $posFb = strpos($mw, "'/panel/bursluluk'                   => 'bursluluk_read'");
    if ($posQr === false || !preg_match("~'/panel/bursluluk/karekod-giris'\s*=>\s*'bursluluk_update'~", $mw)) {
        $errors[] = "RoleMiddleware: /panel/bursluluk/karekod-giris => bursluluk_update eşlemesi olmalı.";
    } elseif ($posFb !== false && $posQr > $posFb) {
        $errors[] = 'RoleMiddleware: karekod-giris eşlemesi genel /panel/bursluluk satırından önce gelmeli.';
    }

    $navSrc = $read('config/navigation.php');
    if (substr_count($navSrc, '/panel/bursluluk/karekod-giris') < 4) {
        $errors[] = 'config/navigation.php: Karekod Giriş bağlantısı admin, yonetici, kurucu ve özel idareci menülerinde olmalı.';
    }

    $sa = $read('app/panel/controllers/SuperAdminController.php');
    if (!str_contains($sa, "'bursluluk_checkin'") || !str_contains($sa, 'BurslulukCheckin::apply($db)') || !str_contains($sa, 'burslulukCheckinCard')) {
        $errors[] = 'SuperAdminController: bursluluk_checkin migrasyon kartı eksik.';
    }
    if (!str_contains($read('panel/index.php'), 'core/BurslulukCheckin.php')) {
        $errors[] = 'panel/index.php core/BurslulukCheckin.php dosyasını require_once ile yüklemeli.';
    }

    // 81.5 Controller güvenlik & kural denetimi
    $ctrl = $read('app/panel/controllers/BurslulukController.php');
    foreach (['qrCheckin', 'qrCheckinLookup', 'qrCheckinConfirm', 'qrCheckinUndo'] as $fn) {
        if (!preg_match('/public function ' . $fn . '\(.*?\n    \}/s', $ctrl, $mm)) {
            $errors[] = "BurslulukController::{$fn}() bulunamadı.";
            continue;
        }
        if (!str_contains($mm[0], "requireBursPermission('bursluluk_update'")) {
            $errors[] = "BurslulukController::{$fn}() bursluluk_update yetkisi istemeli.";
        }
        if ($fn !== 'qrCheckin' && !str_contains($mm[0], 'CSRF::verifyOrFail()')) {
            $errors[] = "BurslulukController::{$fn}() CSRF::verifyOrFail() çağırmalı.";
        }
        if ($fn !== 'qrCheckin' && !str_contains($mm[0], 'PinLock::touch()')) {
            $errors[] = "BurslulukController::{$fn}() PIN kilidini yenilemek için PinLock::touch() çağırmalı.";
        }
        if (in_array($fn, ['qrCheckinConfirm', 'qrCheckinUndo'], true)
            && !str_contains($mm[0], 'aktif çalışma dönemine ait değil')) {
            $errors[] = "BurslulukController::{$fn}() aktif dönem kontrolü yapmalı.";
        }
        if ($fn === 'qrCheckinUndo' && !str_contains($mm[0], '$upd->rowCount() === 0')) {
            $errors[] = 'BurslulukController::qrCheckinUndo() ikinci kez audit yazmamak için rowCount() denetlemeli.';
        }
        if ($fn === 'qrCheckinConfirm' && !str_contains($mm[0], 'öğrenci kendi seansı olan')) {
            $errors[] = 'BurslulukController::qrCheckinConfirm() force_session durumunda kendi seans bilgisini mesaja eklemeli.';
        }
        if (str_contains($mm[0], 'SubmitGuard::once()')) {
            $errors[] = "BurslulukController::{$fn}() AJAX çoklu okutmada SubmitGuard::once() çağırmamalı.";
        }
        if (str_contains($mm[0], 'AuditService::log') && preg_match("/AuditService::log\(.*?'tc_no'/s", $mm[0])) {
            $errors[] = "BurslulukController::{$fn}() denetim günlüğüne tc_no yazmamalı.";
        }
    }

    // 81.6 Halka açık belge tam ekran karekod modalı & panel görünümü
    $pubView = $read('app/views/bursluluk.php');
    foreach (['id="btbQrModal"', 'btb-qr-trigger', 'btb-qr-modal-box', 'aria-modal="true"', 'data-app-no=', 'data-student=', 'data-seans=', 'data-room=', "addEventListener('beforeprint'"] as $needle) {
        if (!str_contains($pubView, $needle)) {
            $errors[] = "app/views/bursluluk.php «{$needle}» içermeli.";
        }
    }
    if (!preg_match('/@media\s+print\s*\{.*#btbQrModal\s*\{[^}]*display\s*:\s*none\s*!important/s', $pubView)) {
        $errors[] = 'app/views/bursluluk.php yazdırma modunda (@media print) #btbQrModal gizlenmeli.';
    }
    if (!preg_match('/@media\s+print\s*\{.*overflow\s*:\s*visible\s*!important/s', $pubView)) {
        $errors[] = 'app/views/bursluluk.php yazdırma modunda (@media print) body overflow: visible !important olmalı.';
    }

    $panelView = $read('app/panel/views/bursluluk/karekod_giris.php');
    foreach (['<h1', 'data-buyuk-harf="hayir"', 'table-wrap', 'jsQR.min.js', 'qr-checkin.js', 'bursQrConfig', 'heartbeatUrl'] as $needle) {
        if (!str_contains($panelView, $needle)) {
            $errors[] = "app/panel/views/bursluluk/karekod_giris.php «{$needle}» içermeli.";
        }
    }
    foreach (['app/panel/views/bursluluk/applications.php', 'app/panel/views/bursluluk/rooms.php'] as $sv) {
        if (!str_contains($read($sv), '/panel/bursluluk/karekod-giris')) {
            $errors[] = "{$sv} Karekod Giriş kısayol bağlantısını içermeli.";
        }
    }

    // 81.7 JS dosyaları, CSP & QR SVG çıktısı
    $jsQrPath  = APP_ROOT . '/assets/bursluluk/jsQR.min.js';
    $scannerJs = $read('assets/bursluluk/qr-checkin.js');
    if (!is_file($jsQrPath) || filesize($jsQrPath) < 50000) {
        $errors[] = 'assets/bursluluk/jsQR.min.js lokal olarak bulunmalı.';
    }
    foreach (['BarcodeDetector', 'window.jsQR', '/panel/kilit/nabiz', 'resp.redirected', 'resp.status === 423', 'resp.status === 401', 'resp.status === 503', 'queuedScan'] as $needle) {
        if ($scannerJs === '' || !str_contains($scannerJs, $needle)) {
            $errors[] = "assets/bursluluk/qr-checkin.js «{$needle}» içermeli.";
        }
    }
    if (preg_match('#https?://#', $scannerJs)) {
        $errors[] = 'assets/bursluluk/qr-checkin.js harici URL (CDN) içermemeli.';
    }

    $svg = QrCodeSvg::render('https://bilgetercih.com/bursluluk?kod=BTB-26-TEST99');
    if (!str_starts_with($svg, '<svg ') || !str_contains($svg, 'viewBox=') || !str_contains($svg, '<path ') || !str_ends_with($svg, '</svg>')) {
        $errors[] = 'QrCodeSvg::render() geçerli bir vektörel SVG karekod döndürmeli.';
    }

    // Node.js mevcutsa JS sözdizimi denetimi
    $nodeBin = trim((string) @shell_exec('command -v node 2>/dev/null'));
    if ($nodeBin !== '') {
        foreach (['assets/bursluluk/jsQR.min.js', 'assets/bursluluk/qr-checkin.js'] as $jf) {
            $cmd = escapeshellarg($nodeBin) . ' --check ' . escapeshellarg(APP_ROOT . '/' . $jf) . ' 2>&1';
            exec($cmd, $out, $rc);
            if ($rc !== 0) {
                $errors[] = "node --check başarısız ({$jf}): " . implode(' ', $out);
            }
            $out = [];
        }
    }

    return ['errors' => $errors, 'note' => 'parseScanInput, evaluateEntry, PinLock, dönem/atomik undo, 423/401/302/kuyruk, modal ve lokal jsQR doğrulandı'];
});

// =========================================================================
// 82. Bursluluk Güvenlik, Dönem İzolasyonu & Veri Bütünlüğü Sertleştirmeleri
// =========================================================================
$runSection(82, 'Bursluluk Güvenlik, Dönem İzolasyonu & Veri Bütünlüğü Sertleştirmeleri', function (): array {
    $errors = [];
    $read   = static fn(string $rel): string => (string) @file_get_contents(APP_ROOT . '/' . $rel);

    require_once APP_ROOT . '/core/BurslulukInternal.php';
    require_once APP_ROOT . '/app/models/BurslulukPublicModel.php';

    // 82.1 BurslulukInternal::fieldForHeader() canlı testleri
    $headerCases = [
        'Öğrenci No'     => null,
        'Okul No'        => null,
        'Veli TC'        => null,
        'Veli Kimlik No' => null,
        'Ad Soyad'       => 'ad_soyad',
        'Veli Ad Soyad'  => 'veli_ad_soyad',
        'Veli Tel'       => 'veli_telefon',
        'TC Kimlik No'   => 'tc_no',
    ];
    foreach ($headerCases as $hdr => $want) {
        $got = BurslulukInternal::fieldForHeader($hdr);
        if ($got !== $want) {
            $errors[] = "fieldForHeader('{$hdr}'): beklenen " . var_export($want, true) . ', gelen ' . var_export($got, true);
        }
    }

    // 82.2 BurslulukInternal::resolve11Field() canlı testleri
    foreach (['11-EA-A' => '11TM', '11-MF-A' => '11SAY', '11-TS-A' => '11TM'] as $raw => $want) {
        $got = BurslulukInternal::resolve11Field($raw);
        if ($got !== $want) {
            $errors[] = "resolve11Field('{$raw}'): beklenen {$want}, gelen " . var_export($got, true);
        }
    }

    // 82.3 BurslulukInternal::validateRecord() harfli telefon reddi
    [$badRec, $badErr] = BurslulukInternal::validateRecord([
        'ad_soyad'        => 'Deneme Öğrenci',
        'tc_no'           => '10000000146',
        'sinif'           => '9',
        'sube'            => '9A',
        'okul_adi'        => 'Test Lisesi',
        'ogrenci_telefon' => '5321234567abc',
        'veli_ad_soyad'   => 'Test Veli',
        'veli_telefon'    => '',
    ]);
    if ($badRec !== null || $badErr === null) {
        $errors[] = "validateRecord(): '5321234567abc' harfli telefon reddedilmeli.";
    }

    // 82.4 BurslulukPublicModel SQLite bellek içi canlı testleri
    if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        $mem = new PDO('sqlite::memory:');
        $mem->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $mem->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'), 0);
        $mem->exec("CREATE TABLE system_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)");
        $mem->exec("CREATE TABLE bursluluk_applications (id INTEGER PRIMARY KEY, seans TEXT, status TEXT, room_id INT, seat_no INT, updated_at TEXT)");
        $mem->exec("INSERT INTO bursluluk_applications VALUES (1, 'Seans A', 'onaylandi', 5, 12, '2026-12-22 10:00:00')");
        $mem->exec("INSERT INTO bursluluk_applications VALUES (2, 'Seans A', 'sinava_girdi', 5, 13, '2026-12-22 10:00:00')");

        $pubModel = new class($mem) extends BurslulukPublicModel {
            public function __construct(PDO $pdo)
            {
                $this->db = $pdo;
            }
            public function isRoomsReady(): bool
            {
                return true;
            }
        };

        // Anahtar yok → varsayılan 4 seans
        $defSet = $pubModel->getSettings();
        if (count($defSet['sessions'] ?? []) !== 4) {
            $errors[] = 'getSettings(): bursluluk_exam_sessions anahtarı yokken varsayılan 4 seans dönmeli.';
        }

        // Boş string → boş dizi
        $mem->exec("INSERT INTO system_settings VALUES ('bursluluk_exam_sessions', '')");
        $emptySet = $pubModel->getSettings();
        if (($emptySet['sessions'] ?? null) !== []) {
            $errors[] = "getSettings(): bursluluk_exam_sessions='' iken sessions === [] dönmeli.";
        }

        // updateSession(): aynı seans → false, salon korunur
        if ($pubModel->updateSession(1, 'Seans A') !== false) {
            $errors[] = 'updateSession(): aynı seansa çağrıda false dönmeli.';
        }
        $r1 = $mem->query('SELECT room_id, seat_no FROM bursluluk_applications WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        if ((int) ($r1['room_id'] ?? 0) !== 5 || (int) ($r1['seat_no'] ?? 0) !== 12) {
            $errors[] = 'updateSession(): aynı seansa çağrıda room_id/seat_no korunmalı.';
        }

        // updateSession(): sinava_girdi → false, değişmez
        if ($pubModel->updateSession(2, 'Seans B') !== false) {
            $errors[] = 'updateSession(): sinava_girdi kaydında false dönmeli.';
        }
        $r2 = $mem->query('SELECT seans, room_id, seat_no FROM bursluluk_applications WHERE id = 2')->fetch(PDO::FETCH_ASSOC);
        if (($r2['seans'] ?? '') !== 'Seans A' || (int) ($r2['room_id'] ?? 0) !== 5) {
            $errors[] = 'updateSession(): sinava_girdi kaydının seansı ve salonu değişmemeli.';
        }

        // updateSession(): farklı seans → true ve salon temizlenir
        if ($pubModel->updateSession(1, 'Seans B') !== true) {
            $errors[] = 'updateSession(): farklı seansa geçişte true dönmeli.';
        }
        $r1b = $mem->query('SELECT seans, room_id, seat_no FROM bursluluk_applications WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        if (($r1b['seans'] ?? '') !== 'Seans B' || $r1b['room_id'] !== null || $r1b['seat_no'] !== null) {
            $errors[] = 'updateSession(): farklı seansa geçişte seans güncellenmeli ve room_id/seat_no temizlenmeli.';
        }
    }

    // 82.5 BurslulukPublicModel statik kontroller
    $pmSrc = $read('app/models/BurslulukPublicModel.php');
    foreach (['activeTermWhere', 'acquireTcLock', 'releaseTcLock', 'GET_LOCK', "status NOT IN ('iptal', 'sinava_girdi')"] as $needle) {
        if (!str_contains($pmSrc, $needle)) {
            $errors[] = "BurslulukPublicModel.php «{$needle}» içermeli.";
        }
    }

    // 82.6 HomeController statik güvenlik kontrolleri
    $hcSrc = $read('app/controllers/HomeController.php');
    if (preg_match('/if\s*\(!empty\(\$_GET\[\'kod\'\]\).*?(?=\/\/ Başvuru veya seans)/s', $hcSrc, $qrBlock)) {
        if (str_contains($qrBlock[0], "['bursluluk_verified_apps'][]")) {
            $errors[] = 'HomeController: ?kod= bloğu bursluluk_verified_apps içine ekleme yapmamalı.';
        }
        if (!str_contains($qrBlock[0], 'bursluluk_qr_fail')) {
            $errors[] = 'HomeController: ?kod= bloğu bursluluk_qr_fail hız sınırı içermeli.';
        }
    } else {
        $errors[] = 'HomeController: ?kod= bloğu bulunamadı.';
    }
    foreach (['acquireTcLock', 'releaseTcLock', 'bursluluk_lookup_fail'] as $needle) {
        if (!str_contains($hcSrc, $needle)) {
            $errors[] = "HomeController.php «{$needle}» içermeli.";
        }
    }
    if (substr_count($hcSrc, 'bursluluk_lookup_fail') < 6) {
        $errors[] = 'HomeController.php hem lookup hem dup_unverified yollarında bursluluk_lookup_fail sayacı kullanmalı.';
    }
    $posApply = strpos($hcSrc, "elseif (\$action === 'apply')");
    if ($posApply !== false) {
        $posHoney = strpos($hcSrc, "website_url", $posApply);
        $posCan   = strpos($hcSrc, '!$canApply', $posApply);
        $posFind  = strpos($hcSrc, '$this->findInternalApplicant(', $posApply);
        if ($posHoney === false || $posCan === false || $posFind === false || $posHoney > $posFind || $posCan > $posFind) {
            $errors[] = 'HomeController: honeypot (website_url) ve !$canApply kontrolleri findInternalApplicant öncesinde olmalı.';
        }
    }
    if (preg_match('/function findInternalApplicant\(.*?\n    \}/s', $hcSrc, $fiMatch)) {
        if (!str_contains($fiMatch[0], 'BTB-')) {
            $errors[] = 'HomeController::findInternalApplicant() BTB- başvuru kodunu desteklemeli.';
        }
    }

    // 82.7 app/views/bursluluk.php maskeleme & proxy HTTPS kontrolleri
    $pubView = $read('app/views/bursluluk.php');
    foreach (['Phone::mask', 'maxlength="20"', 'HTTP_X_FORWARDED_PROTO'] as $needle) {
        if (!str_contains($pubView, $needle)) {
            $errors[] = "app/views/bursluluk.php «{$needle}» içermeli.";
        }
    }

    // 82.8 BurslulukController statik sertleştirme kontrolleri
    $bcSrc = $read('app/panel/controllers/BurslulukController.php');
    $bcChecks = [
        'autoAssignRooms'         => "GET_LOCK('bt_burs_rooms_assign'",
        'exportApplicationsCsv'   => 'BURSLULUK_EXPORT',
        'importUpload'            => '$siraCol !== 0',
        'updateApplicationStatus' => 'room_id = NULL',
        'deleteApplication'       => 'sinava_girdi',
        'findActiveByTc'          => 'appTermWhere',
        'buildInternalSyncPlan'   => 'MAX(c.name)',
        'clearRoomAssignments'    => "status <> 'sinava_girdi'",
        'readXlsx'                => 'inlineStr',
        'handleAction'            => 'money_in(',
    ];
    foreach ($bcChecks as $fn => $needle) {
        if (!preg_match('/function ' . $fn . '\(.*?\n    \}/s', $bcSrc, $fm)) {
            $errors[] = "BurslulukController::{$fn}() bulunamadı.";
            continue;
        }
        if (!str_contains($fm[0], $needle)) {
            $errors[] = "BurslulukController::{$fn}() «{$needle}» içermeli.";
        }
    }
    if (!str_contains($bcSrc, 'function csvSafe(') || !str_contains($bcSrc, 'GORULDU')) {
        $errors[] = 'BurslulukController: csvSafe() yardımcısı ve GORULDU başlık kontrolü bulunmalı.';
    }
    if (preg_match('/function buildInternalSyncPlan\(.*?\n    \}/s', $bcSrc, $spMatch) && !str_contains($spMatch[0], "g.status = 'active'")) {
        $errors[] = "BurslulukController::buildInternalSyncPlan() veli sorgusunda g.status = 'active' filtresi içermeli.";
    }

    // 82.9 Görünüm onay metinleri & sinava_girdi silme gizleme
    if (!str_contains($read('app/panel/views/bursluluk/applications.php'), 'Çöp Kutusu')) {
        $errors[] = 'applications.php silme onay metni Çöp Kutusu bilgisini içermeli.';
    }
    $koView = $read('app/panel/views/bursluluk/kurum_ogrencileri.php');
    if (!str_contains($koView, "\$stCode !== 'sinava_girdi'")) {
        $errors[] = 'kurum_ogrencileri.php sinava_girdi satırlarında Sil düğmesini gizlemeli.';
    }

    return ['errors' => $errors, 'note' => 'BurslulukInternal, BurslulukPublicModel SQLite testleri, HomeController, maskeleme ve panel sertleştirmeleri doğrulandı'];
});

// =========================================================================
// 83. İlkSMS API Entegrasyonu (JSON gövde, telMesajlar dizisi, state/description ayrıştırma)
// =========================================================================
$runSection(83, 'İlkSMS API Entegrasyonu (JSON protokolü, yanıt ayrıştırma, ayar güvenliği)', function (): array {
    $errors = [];
    $read = static fn (string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);
    require_once APP_ROOT . '/core/SmsService.php';

    $eq = static function ($got, $want, string $what) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = "{$what}: beklenen " . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };

    // 83.1 apiCall JSON gönderir, form-urlencoded kullanmaz
    $svc = $read('core/SmsService.php');
    if (str_contains($svc, 'http_build_query') || str_contains($svc, 'application/x-www-form-urlencoded')) {
        $errors[] = 'SmsService::apiCall application/x-www-form-urlencoded değil application/json göndermeli.';
    }
    if (!str_contains($svc, 'Content-Type: application/json')) {
        $errors[] = 'SmsService::apiCall Content-Type: application/json başlığını göndermeli.';
    }
    if (preg_match("/'telMesajlar'\s*=>\s*json_encode/", $svc)) {
        $errors[] = 'telMesajlar çift kodlanmış JSON dizgesi değil doğrudan JSON dizisi olmalı.';
    }

    // 83.2 buildNtonPayload & encodePayload: telMesajlar gerçek JSON dizisi, tarih/saat slash kaçışı yok
    $nton = SmsService::buildNtonPayload(
        ' USER1 ',
        ' PASS1 ',
        ' ILKTRCH EGT ',
        [['mesaj' => 'Sayın velimiz, toplantı 30/01/2026.', 'telefon' => '05321234567']],
        'turkce',
        '30/01/2026',
        '17:05'
    );
    $eq($nton['apiUsername'], 'USER1', 'ntonsms apiUsername kırpılmalı');
    $eq($nton['baslik'], 'ILKTRCH EGT', 'ntonsms baslik kırpılmalı');
    $eq($nton['tarih'] ?? null, '30/01/2026', 'ntonsms geçerli tarih eklenmeli');
    $eq($nton['saat'] ?? null, '17:05', 'ntonsms geçerli saat eklenmeli');
    $json = SmsService::encodePayload($nton);
    if (!str_contains($json, '"telMesajlar":[{"mesaj":"Sayın velimiz, toplantı 30/01/2026.","telefon":"05321234567"}]')) {
        $errors[] = 'ntonsms JSON gövdesinde telMesajlar gerçek dizi ve Türkçe/slash kaçışsız olmalı: ' . $json;
    }
    $ntonBadDate = SmsService::buildNtonPayload('u', 'p', 't', [], 'normal', '2026-01-30', '99');
    if (isset($ntonBadDate['tarih']) || isset($ntonBadDate['saat'])) {
        $errors[] = 'Geçersiz tarih/saat biçimi gövdeye eklenmemeli.';
    }

    // 83.3 buildOkulNoPayload: /api/okulnosms dokümantasyon uyumu
    $okul = SmsService::buildOkulNoPayload('u', 'p', 'OKUL', 'Veli toplantısı', ['17', ' 245 ', '17', '602'], '12', 'turkce', '0', '30/01/2026', '17:05');
    $eq($okul['okulNumaralari'], '17,245,602', 'okulNumaralari tekil virgüllü olmalı');
    $eq($okul['veliTur'], '12', 'veliTur 12 kabul edilmeli');
    $okulDef = SmsService::buildOkulNoPayload('u', 'p', 'OKUL', 'Test', '17', '99');
    $eq($okulDef['veliTur'], '1', 'Geçersiz veliTur varsayılan 1 olmalı');

    // 83.4 detectTypeStatic: UTF-8 /u düzeltmesi
    $eq(SmsService::detectTypeStatic('Merhaba veli 123'), 'normal', 'ASCII metin normal olmalı');
    $eq(SmsService::detectTypeStatic('Sayın velimiz, öğrenci gelmedi.'), 'turkce', 'Türkçe harfli metin turkce olmalı');
    $eq(SmsService::detectTypeStatic('Cafe resume 20°'), 'normal', 'Türkçe harf içermeyen UTF-8 metin (/u) yanlışlıkla turkce olmamalı');

    // 83.5 isApiSuccess & extractMessage: İlkSMS canlı yanıt biçimi (state + code + description)
    $eq(SmsService::isApiSuccess(['state' => 'false', 'code' => 199, 'description' => 'Kullanici bulunamadi!']), false, 'state:"false" başarısız olmalı');
    $eq(SmsService::isApiSuccess(['state' => 'true', 'code' => 200]), true, 'state:"true" başarılı olmalı');
    $eq(SmsService::isApiSuccess(['state' => true]), true, 'state:true başarılı olmalı');
    $eq(SmsService::isApiSuccess(['status' => true]), true, 'status:true geriye uyumlu başarılı olmalı');
    $eq(SmsService::isApiSuccess(['status' => false]), false, 'status:false başarısız olmalı');
    $eq(SmsService::isApiSuccess(['state' => 'true', 'http_code' => 404]), false, 'HTTP 404 her zaman başarısız olmalı');
    $eq(SmsService::isApiSuccess(['kredi' => 500], true), true, 'kullanicibilgi sarmalayıcısız veriyle başarılı olmalı');
    $eq(SmsService::extractMessage(['state' => 'false', 'code' => 199, 'description' => 'Kullanici bulunamadi!']), 'Kullanici bulunamadi! (Kod: 199)', 'description + code okunmalı');

    // 83.6 extractBalance: farklı alan adları, iç içe data ve başlıklar
    $b1 = SmsService::extractBalance(['state' => 'true', 'smsKredi' => 1250, 'wpKredi' => 40]);
    $eq([$b1['sms_credit'], $b1['sms_credit_known'], $b1['wp_credit'], $b1['wp_credit_known']], [1250, true, 40, true], 'smsKredi/wpKredi okunmalı');
    $b2 = SmsService::extractBalance(['state' => 'true', 'data' => ['kalan_kredi' => '2.450', 'basliklar' => [['baslik' => 'ILKTRCH EGT']]]]);
    $eq([$b2['sms_credit'], $b2['wp_credit_known'], $b2['titles']], [2450, false, ['ILKTRCH EGT']], 'data.kalan_kredi ve basliklar okunmalı');

    // 83.7 isReady başlık kontrolü, SmsController ve settings.php güvenliği
    if (!str_contains($svc, "\$this->senderTitle !== ''")) {
        $errors[] = 'SmsService::isReady() onaylı gönderici başlığını (senderTitle) denetlemeli.';
    }
    $ctl = $read('app/panel/controllers/SmsController.php');
    if (!str_contains($ctl, '$sms->hasCredentials()') || !str_contains($ctl, "AuditService::log('SMS_SETTINGS_UPDATE'")) {
        $errors[] = 'SmsController::balance() hasCredentials() kullanmalı ve saveSettings() denetim kaydı yazmalı.';
    }
    $view = $read('app/panel/views/sms/settings.php');
    if (!str_contains($view, 'type="tel" id="testPhone"') || str_contains($view, 'el.innerHTML')) {
        $errors[] = 'sms/settings.php testPhone için type="tel" kullanmalı ve el.innerHTML ile XSS riski bırakmamalı.';
    }
    if (!str_contains($read('core/AttendanceNotify.php'), "\$res['raw']['description']")) {
        $errors[] = 'AttendanceNotify::sms() İlkSMS hata açıklamasını (description/message) okumalı.';
    }

    return ['errors' => $errors, 'note' => 'İlkSMS JSON gövde, telMesajlar dizisi, okulnosms, UTF-8 /u, state/description/bakiye ayrıştırma ve ayar güvenliği doğrulandı'];
});

// =========================================================================
// 84. Çoklu Öncelikli Veli SMS Kuralı, Ödeme İkazı Tiki & WhatsApp API Temizliği
// =========================================================================
$runSection(84, 'Çoklu Öncelikli Veli SMS, Ödeme İkazı Tiki & WhatsApp API Temizliği', function (): array {
    $errors = [];
    $read = static fn (string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);
    $eq = static function ($got, $want, string $what) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = "{$what}: beklenen " . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };

    require_once APP_ROOT . '/core/AttendanceNotify.php';
    require_once APP_ROOT . '/core/SmsAudience.php';
    require_once APP_ROOT . '/core/FinanceReminders.php';
    require_once APP_ROOT . '/core/SmsService.php';

    // 84.1 AttendanceNotify::smsGuardians(): çoklu öncelikli destekler, önceliksize sızmaz
    $g1 = ['id' => 1, 'first_name' => 'ANNE', 'last_name' => 'TEST', 'phone' => '5321112233', 'is_primary' => 1];
    $g2 = ['id' => 2, 'first_name' => 'BABA', 'last_name' => 'TEST', 'phone' => '5441112233', 'is_primary' => 0];
    $g3 = ['id' => 3, 'first_name' => 'BABA2', 'last_name' => 'TEST', 'phone' => '5551112233', 'is_primary' => 1];
    $gNoPhone = ['id' => 4, 'first_name' => 'BOS', 'last_name' => 'TEST', 'phone' => '', 'is_primary' => 1];

    $eq(array_column(AttendanceNotify::smsGuardians([$g1, $g2]), 'id'), [1], 'Tek öncelikli varsa yalnız ona gider');
    $eq(array_column(AttendanceNotify::smsGuardians([$g1, $g2, $g3]), 'id'), [1, 3], 'İki öncelikli varsa ikisine birden gider, önceliksize gitmez');
    $eq(array_column(AttendanceNotify::smsGuardians([$gNoPhone, $g2]), 'id'), [], 'Öncelikli velinin telefonu boşsa önceliksiz veliye sızmaz');

    // 84.2 SmsAudience::fromStudents(..., true): çoklu öncelikli veliye gider
    $stu = [['id' => 10, 'name' => 'ÖĞRENCİ', 'phone' => '', 'class_name' => '10-A']];
    $aud1 = SmsAudience::fromStudents($stu, [10 => [$g1, $g2]], ['veli'], true);
    $eq(array_column($aud1['rows'], 'user_id'), [1], 'SmsAudience tek öncelikli');
    $aud2 = SmsAudience::fromStudents($stu, [10 => [$g1, $g2, $g3]], ['veli'], true);
    $eq(array_column($aud2['rows'], 'user_id'), [1, 3], 'SmsAudience çift öncelikli');

    // 84.3 FinanceReminders::pickGuardians() & plan(): no_payment_reminder önceliksiz veliye ASLA sızmaz
    $fgPriOff = ['name' => 'ANNE', 'phone' => '5321112233', 'is_primary' => 1, 'no_payment_reminder' => 1];
    $fgPriOn  = ['name' => 'BABA', 'phone' => '5441112233', 'is_primary' => 1, 'no_payment_reminder' => 0];
    $fgSecOn  = ['name' => 'AMCA', 'phone' => '5551112233', 'is_primary' => 0, 'no_payment_reminder' => 0];

    $p1 = FinanceReminders::pickGuardians([$fgPriOff, $fgSecOn], false);
    $eq([$p1['phones'], $p1['opted_out']], [[], true], 'Önceliklide ikaz kapalıysa önceliksiz veliye sızmamalı');

    $p2 = FinanceReminders::pickGuardians([$fgPriOff, $fgPriOn, $fgSecOn], false);
    $eq([array_keys($p2['phones']), $p2['opted_out']], [['05441112233'], false], 'İki öncelikliden biri ikaz kapalıysa yalnız açık olana gider');

    $p3 = FinanceReminders::pickGuardians([
        ['name' => 'ANNE', 'phone' => '5321112233', 'is_primary' => 1, 'no_payment_reminder' => 0],
        $fgPriOn,
        $fgSecOn,
    ], false);
    $eq(array_keys($p3['phones']), ['05321112233', '05441112233'], 'İki öncelikli de açıkken ikisine de gider, önceliksize gitmez');

    $rule = ['id' => 1, 'trigger_type' => 'once', 'days' => 3, 'template' => 'Sayın {veli}, {ogrenci} {tutar}'];
    $cand = [[
        'installment_id' => 1, 'contract_id' => 1, 'student_id' => 1, 'student_name' => 'ALİ',
        'due_date' => '2027-01-10', 'remaining' => 1000, 'kind' => 'taksit', 'installment_no' => 1,
        'contract_remaining' => 1000, 'guardians' => [$fgPriOff, $fgSecOn], 'rules' => [$rule],
    ]];
    $plOpt = FinanceReminders::plan($cand, FinanceReminders::DEFAULTS, '2027-01-07');
    $eq([count($plOpt['messages']), $plOpt['skipped'][0]['reason'] ?? ''], [0, 'ödeme ikazı kapalı'], 'İkaz kapalı öğrenci «ödeme ikazı kapalı» nedeniyle atlanmalı');

    // 84.4 Veli kartı çoklu öncelikli toggle (eski tekil temizleme yok)
    $form = $read('app/panel/views/students/form.php');
    $win  = $read('app/panel/views/students/_new_student_window.php');
    if (str_contains($form, 'Tüm kartlardan önceliği kaldır') || !str_contains($form, 'unmarkPrimary(')) {
        $errors[] = 'students/form.php birden fazla veliyi öncelikli işaretlemeye izin vermeli.';
    }
    if (!str_contains($win, 'setGPrimaryState(')) {
        $errors[] = 'students/_new_student_window.php birden fazla veliyi öncelikli işaretlemeye izin vermeli.';
    }

    // 84.5 WhatsApp API sistemi kaldırılmış, manuel WhatsApp köprüleri korunmuş olmalı
    if (method_exists(SmsService::class, 'sendWhatsApp') || method_exists(SmsService::class, 'isWpEnabled')) {
        $errors[] = 'SmsService içinde sendWhatsApp / isWpEnabled kaldırılmış olmalı.';
    }
    $setView = $read('app/panel/views/sms/settings.php');
    foreach (['whatsapp_enabled', 'sms_default_channel', 'WhatsApp Test'] as $gone) {
        if (str_contains($setView, $gone)) {
            $errors[] = "sms/settings.php içinde API WhatsApp öğesi kalmamalı: {$gone}";
        }
    }
    $cmpView = $read('app/panel/views/sms/compose.php');
    if (str_contains($cmpView, 'value="whatsapp"') || !str_contains($cmpView, 'name="primary_only" value="1"')) {
        $errors[] = 'sms/compose.php WhatsApp kanal seçicisini içermemeli ve primary_only=1 göndermeli.';
    }
    if (str_contains($read('app/panel/views/sms/templates.php'), 'name="wp_body"')) {
        $errors[] = 'sms/templates.php wp_body kutusunu göstermemeli.';
    }
    foreach (['core/SmsBatches.php', 'core/AttendanceNotify.php', 'app/panel/controllers/PaymentController.php'] as $f) {
        if (str_contains($read($f), 'sendWhatsApp')) {
            $errors[] = "{$f} sendWhatsApp çağırmamalı.";
        }
    }
    if (!str_contains($read('app/panel/controllers/PaymentController.php'), 'FinanceReminders::pickGuardians')) {
        $errors[] = 'PaymentController::reminder() öncelikli veli ve no_payment_reminder denetimi yapmalı.';
    }
    // Manuel WhatsApp köprü linklerine dokunulmadı
    foreach ([
        ['core/TeacherAccounts.php', 'wa.me/'],
        ['core/EtutTalep.php', 'wa.me/'],
        ['app/panel/views/students/_finance_payments.php', 'WhatsApp Web'],
        ['app/panel/views/on_kayit/state.php', '$waUrl'],
    ] as [$f, $needle]) {
        if (!str_contains($read($f), $needle)) {
            $errors[] = "Manuel WhatsApp köprüsü korunmalı: {$f} ({$needle})";
        }
    }

    return ['errors' => $errors, 'note' => 'Çoklu öncelikli veli SMS, ödeme ikazı tiki izolasyonu, WhatsApp API temizliği ve manuel WhatsApp köprü koruması doğrulandı'];
});

// =========================================================================
// 85. Şube Sınıf Seviyesi Filtresi, Tek Şube Garantisi & Toplu İşlemler
// =========================================================================
$runSection(85, 'Şube sınıf seviyesi filtresi, tek şube kaydı & toplu işlem', function (): array {
    $errors = [];
    $read = static fn (string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);
    require_once APP_ROOT . '/core/ClassGrade.php';

    $eq = function ($got, $exp, string $label) use (&$errors): void {
        if ($got !== $exp) {
            $errors[] = "{$label}: beklenen=" . json_encode($exp, JSON_UNESCAPED_UNICODE)
                . ' gelen=' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };

    // 85.1 normalize & matches & findMismatched
    $eq(ClassGrade::normalize('10'), '10. Sınıf', '10 -> 10. Sınıf');
    $eq(ClassGrade::normalize('10. SINIF'), '10. Sınıf', '10. SINIF -> 10. Sınıf');
    $eq(ClassGrade::normalize('MEZUN'), 'Mezun', 'MEZUN -> Mezun');
    $eq(ClassGrade::normalize(''), null, 'boş -> null');
    $eq(ClassGrade::normalize('Geçersiz'), null, 'geçersiz sınıf -> null');

    $eq(ClassGrade::matches(null, '10. Sınıf'), true, 'şube sınıfı boşsa her öğrenci uygun');
    $eq(ClassGrade::matches('10. Sınıf', '10. SINIF'), true, 'aynı sınıf (farklı büyük/küçük) uygun');
    $eq(ClassGrade::matches('10. Sınıf', '11. Sınıf'), false, 'farklı sınıf reddedilmeli');
    $eq(ClassGrade::matches('10. Sınıf', null), false, 'sınıfı boş öğrenci filtreli şubede reddedilmeli');

    $mismatch = ClassGrade::findMismatched([
        ['id' => 1, 'name' => 'ALİ', 'school_grade' => '10. Sınıf'],
        ['id' => 2, 'name' => 'VELİ', 'school_grade' => '11. Sınıf'],
        ['id' => 3, 'name' => 'AYŞE', 'school_grade' => null],
    ], '10. Sınıf');
    $eq(array_column($mismatch, 'id'), [2, 3], 'uyumsuz öğrenciler doğru bulunmalı');

    // 85.2 SQLite bellek içi DB: migrasyon + tek şube garantisi + farklı dönem korunması
    if (in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec("
            CREATE TABLE classes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                academic_year TEXT,
                capacity INTEGER DEFAULT 0,
                is_active INTEGER DEFAULT 1,
                term_id INTEGER DEFAULT NULL
            );
            CREATE TABLE class_enrollments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                class_id INTEGER DEFAULT NULL,
                term_id INTEGER DEFAULT NULL,
                student_id INTEGER NOT NULL,
                enrolled_at TEXT,
                left_at TEXT DEFAULT NULL,
                UNIQUE (class_id, student_id)
            );
        ");

        $eq(ClassGrade::ready($pdo), false, 'migrasyon öncesi school_grade olmamalı');
        ClassGrade::apply($pdo);
        $eq(ClassGrade::ready($pdo), true, 'migrasyon sonrası school_grade olmalı');
        $eq(ClassGrade::apply($pdo), 'classes.school_grade kolonu zaten mevcut.', 'migrasyon tekrar çalıştırılabilir olmalı');

        // 2 şube aynı dönem (term_id=5), 1 şube gelecek dönem (term_id=6)
        $pdo->exec("
            INSERT INTO classes (id, name, academic_year, term_id, school_grade) VALUES
                (1, '101', '2026-2027', 5, '10. Sınıf'),
                (2, '102', '2026-2027', 5, '10. Sınıf'),
                (3, '201', '2027-2028', 6, '11. Sınıf');
            INSERT INTO class_enrollments (class_id, term_id, student_id, enrolled_at) VALUES
                (2, 5, 100, '2026-09-01'),
                (3, 6, 100, '2026-12-01');
        ");

        // activeOtherClassesMap: şube 1 için öğrenci 100 aynı dönemdeki 102'de görünmeli, 201 görünmemeli
        $otherMap = ClassGrade::activeOtherClassesMap($pdo, 1, 5, '2026-2027');
        $eq($otherMap[100]['class_name'] ?? null, '102', 'aynı dönemdeki mevcut şube 102 görünmeli');

        // Transfer: öğrenci 100 şube 1'e eklenince 102 kapanmalı, 201 (farklı dönem) AÇIK kalmalı
        $wasTransfer = ClassGrade::enrollStudent($pdo, 100, 1, 5, '2026-2027', '2026-12-22');
        $eq($wasTransfer, true, 'mevcut şubesi olan öğrenci transfer=true dönmeli');

        $activeForTerm5 = $pdo->query("SELECT class_id FROM class_enrollments WHERE student_id=100 AND term_id=5 AND left_at IS NULL")->fetchAll(\PDO::FETCH_COLUMN);
        $eq(array_map('intval', $activeForTerm5), [1], 'aynı dönemde yalnız 1 aktif şube olmalı');

        $activeForTerm6 = $pdo->query("SELECT class_id FROM class_enrollments WHERE student_id=100 AND term_id=6 AND left_at IS NULL")->fetchAll(\PDO::FETCH_COLUMN);
        $eq(array_map('intval', $activeForTerm6), [3], 'farklı dönem erken kayıt şubesi korunmalı');

        // Tekrar 102'ye geri transfer (UNIQUE constraint re-enroll senaryosu)
        $reTransfer = ClassGrade::enrollStudent($pdo, 100, 2, 5, '2026-2027', '2026-12-23');
        $eq($reTransfer, true, 'geri transfer de true dönmeli');
        $activeAfterBack = $pdo->query("SELECT class_id FROM class_enrollments WHERE student_id=100 AND term_id=5 AND left_at IS NULL")->fetchAll(\PDO::FETCH_COLUMN);
        $eq(array_map('intval', $activeAfterBack), [2], 'geri transfer sonrası yalnız 102 aktif olmalı');

        // Şubesiz yeni öğrenci (101) → transfer=false
        $fresh = ClassGrade::enrollStudent($pdo, 101, 1, 5, '2026-2027', '2026-12-23');
        $eq($fresh, false, 'şubesiz öğrenci için transfer=false dönmeli');
    }

    // 85.3 Statik kontroller: sıra, tıklanabilirlik, toplu seçim, geniş modal, migrasyon ve rota
    $showView = $read('app/panel/views/classes/show.php');
    $posProg  = strpos($showView, '<!-- Ders Programı');
    $posStu   = strpos($showView, '<!-- Öğrenci Listesi');
    if ($posProg === false || $posStu === false || $posProg > $posStu) {
        $errors[] = 'classes/show.php içinde Ders Programı kartı Öğrenciler kartının üstünde olmalı.';
    }
    foreach ([
        'student-row-clickable'  => 'tıklanabilir öğrenci satırı',
        'toggleStudentSelectBtn' => 'üstte silme/seçim aktif etme butonu',
        'bulkStudentForm'        => 'toplu işlem formu',
        'bulkTargetClass'        => 'toplu şube değiştirme seçimi',
        'modal-enroll'           => 'PC için geniş öğrenci ekle penceresi',
        'ce-sube-badge'          => 'kayıtlı öğrencinin şube rozeti',
        'ce-transfer-badge'      => 'seçilince görünen transfer etiketi',
        'name="school_grade"'    => 'şube ayarlarında sınıf seçimi',
    ] as $needle => $desc) {
        if (!str_contains($showView, $needle)) {
            $errors[] = "classes/show.php eksik ({$desc}): {$needle}";
        }
    }

    $ctl = $read('app/panel/controllers/ClassController.php');
    foreach (['ClassGrade::findMismatched', 'ClassGrade::enrollStudent', 'function bulkAction', 'SubmitGuard::once()'] as $needle) {
        if (!str_contains($ctl, $needle)) {
            $errors[] = "ClassController.php eksik: {$needle}";
        }
    }
    if (!str_contains($read('config/routes.php'), '/panel/sinif/{id}/ogrenci-toplu')) {
        $errors[] = 'config/routes.php içinde /panel/sinif/{id}/ogrenci-toplu rotası eksik.';
    }
    if (!str_contains($read('app/panel/controllers/SuperAdminController.php'), "'class_school_grade'")) {
        $errors[] = 'SuperAdminController.php içinde class_school_grade migrasyon kartı eksik.';
    }
    if (!str_contains($read('panel/index.php'), "core/ClassGrade.php")) {
        $errors[] = 'panel/index.php içinde core/ClassGrade.php yüklemesi eksik.';
    }

    return ['errors' => $errors, 'note' => 'Şube sınıf seviyesi filtresi, tek şube garantisi, transfer rozeti, toplu işlem ve kart sıralaması doğrulandı'];
});

// =========================================================================
// 86. Ders Programı: Sürükle-Bırak, Branş Kuralı & Teneffüslü Saat Hesabı (v104)
// =========================================================================
$runSection(86, 'Ders Programı Sürükle-Bırak, Branş Kuralı & Teneffüslü Saat Hesabı (v104)', function (): array {
    $errors = [];
    $read = static fn (string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);
    $js   = $read('assets/panel/js/ders-programi.js');
    $ctrl = $read('app/panel/controllers/DersProgramiController.php');

    // Sürükle-bırak: ders → sınıfın listesi, ders → öğretmen satırı / okuttuğu dersler
    foreach (["dragRows(b, 'crs', 'ders'", "dropTarget(lesPane, 'ders'", "dragRows(b, 'ar', 'atama'", "dropTarget(minePane, 'atama'", '!dnd && !ui.program.drag'] as $m) {
        if (!str_contains($js, $m)) $errors[] = "ders-programi.js içinde «{$m}» yok.";
    }
    // Ortada «Dersin okutulduğu sınıflar», sağda «Dersler»
    if (!str_contains($js, '${left}${right}${middle}')) $errors[] = 'Öğretmenlere Ders Atanması: dersin okutulduğu sınıflar ortada olmalı.';

    // Branş kuralı sunucuda da denetlenir
    $from = (int) strpos($ctrl, 'function opAssign(');
    $body = substr($ctrl, $from, (int) strpos($ctrl, 'function opUnassign(') - $from);
    foreach (['TeacherAccounts::branchesFor($db, [$uid])', "isset(\$branches[\$lesson['course']])"] as $m) {
        if (!str_contains($body, $m)) $errors[] = "opAssign branş denetimi eksik: {$m}";
    }
    if (!str_contains($js, 'const canTeach = (t, courseId) => !S.branches_ready')) $errors[] = 'İstemci canTeach kuralı sunucuyla aynı olmalı.';

    // Saat hesabı: dosya yüklenir (ders-programi.js'ten önce), kullanılan ders süresi kaydedilir
    $a = strpos($ctrl, "asset('assets/panel/js/dp-saat.js')");
    $b = strpos($ctrl, "asset('assets/panel/js/ders-programi.js')");
    if ($a === false || $b === false || $a > $b) $errors[] = 'dp-saat.js, ders-programi.js\'ten önce yüklenmeli.';
    foreach (['id="dpGap"', 'data-fill-from', 'data-fill-all', 'window.dpSaat.fill(', "e.key === 'F6' && name === 'saatler'"] as $m) {
        if (!str_contains($js, $m)) $errors[] = "Günler ve Saatler: «{$m}» yok.";
    }

    $note = 'saat hesabı testi atlandı (node yok)';
    $node = trim((string) @shell_exec('command -v node 2>/dev/null'));
    if ($node !== '') {
        $out = [];
        $code = 0;
        exec(escapeshellarg($node) . ' ' . escapeshellarg(APP_ROOT . '/scripts/dp_saat_test.js') . ' 2>&1', $out, $code);
        if ($code !== 0) $errors[] = 'dp_saat_test.js başarısız: ' . implode(' / ', array_slice($out, -5));
        else $note = 'saat hesabı testi geçti';
    }
    return ['errors' => $errors, 'note' => 'sürükle-bırak bağları, sütun sırası, branş kuralı (istemci + sunucu); ' . $note];
});

// =========================================================================
// 87. Ders Programı: Yerleşme Biçimini Toplu Uygulama (v106)
// =========================================================================
$runSection(87, 'Ders Programı: Yerleşme Biçimini Toplu Uygulama (v106)', function (): array {
    $errors = [];
    if (!class_exists('DersProgrami', false)) require_once APP_ROOT . '/core/DersProgrami.php';
    foreach ([1 => '1', 2 => '2', 3 => '2+1', 4 => '2+2', 5 => '2+2+1', 6 => '2+2+2'] as $h => $want) {
        if (DersProgrami::pairPattern($h) !== $want) $errors[] = "pairPattern({$h}) «{$want}» olmalı.";
    }
    if (DersProgrami::pairPattern(0) !== '') $errors[] = 'pairPattern(0) boş olmalı.';
    $ctrl = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/DersProgramiController.php');
    $js   = (string) file_get_contents(APP_ROOT . '/assets/panel/js/ders-programi.js');
    foreach (["'bicim_uygula'   => 'opPatternBulk'", 'private function opPatternBulk(', 'SELECT COUNT(DISTINCT lesson_id) FROM dp_placements'] as $m) {
        if (!str_contains($ctrl, $m)) $errors[] = "Denetleyici: «{$m}» yok.";
    }
    foreach (['data-bulk="ders"', 'data-bulk="ikili"', "post('bicim_uygula'", 'window.confirm'] as $m) {
        if (!str_contains($js, $m)) $errors[] = "Dersler penceresi: «{$m}» yok.";
    }
    return ['errors' => $errors, 'note' => '2\'li blok biçimi, toplu uygulama ucu ve Dersler penceresi düğmeleri'];
});

// =========================================================================
// 88. Derse de giren kurucu / idari personel (v107)
// =========================================================================
$runSection(88, 'Derse de Giren Kurucu ve İdari Personel (v107)', function (): array {
    $errors = [];
    $src = static fn(string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    $eq = static function ($got, $want, string $what) use (&$errors): void {
        if ($got !== $want) $errors[] = $what . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ' ≠ ' . json_encode($want, JSON_UNESCAPED_UNICODE);
    };

    // 1. Öğretmen havuzu: öğretmen ailesi + branşı olan personel; öğrenci/veli ve branşsız personel girmez
    $memo = new ReflectionProperty(SchemaCache::class, 'memo');
    $memo->setAccessible(true);
    $old = $memo->getValue();
    $pre = (defined('DB_NAME') ? DB_NAME : '') . '|';
    $db  = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec("CREATE TABLE roles(id INTEGER, name TEXT, base_role TEXT); CREATE TABLE users(id INTEGER, role_id INTEGER); CREATE TABLE teacher_branches(user_id INTEGER, course_id INTEGER);
        INSERT INTO roles VALUES(1,'ogretmen',NULL),(2,'kurucu',NULL),(3,'ogrenci',NULL),(4,'ozel_o','ogretmen'),(5,'ozel_k','kurucu'),(6,'ozel_v','veli'),(7,'rehberlik',NULL);
        INSERT INTO users VALUES(1,1),(2,2),(3,2),(4,3),(5,4),(6,5),(7,6),(8,7); INSERT INTO teacher_branches VALUES(2,9),(2,10),(4,9),(6,9),(7,9);");
    $ids = static fn(string $w): array => array_map('intval', $db->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE {$w} ORDER BY u.id")->fetchAll(PDO::FETCH_COLUMN));
    $memo->setValue(null, [$pre . 'c:roles.base_role' => true, $pre . 't:teacher_branches' => true]);
    $eq($ids(Roles::teacherSql($db)), [1, 2, 5, 6], 'Öğretmen havuzu');
    $eq($ids(Roles::teacherSql($db, ['rehberlik'])), [1, 2, 5, 6, 8], 'Etüt havuzu rehberlikle');
    $memo->setValue(null, [$pre . 'c:roles.base_role' => true, $pre . 't:teacher_branches' => false]);
    $eq($ids(Roles::teacherSql($db)), [1, 5], 'Branş tablosu yokken eski davranış');
    $memo->setValue(null, $old);

    // 2. Havuzu kullanan listeler
    foreach (['core/DersProgrami.php', 'app/panel/controllers/ScheduleController.php', 'app/panel/controllers/TeacherController.php', 'app/panel/controllers/ClassController.php',
        'app/panel/controllers/EtutController.php', 'app/panel/controllers/KurucuController.php', 'core/StudentDefinitions.php', 'core/AnnouncementTargets.php'] as $f) {
        if (!str_contains($src($f), 'Roles::teacherSql($db')) $errors[] = "{$f}: öğretmen listesi Roles::teacherSql kullanmalı.";
    }

    // 3. Kurucu: yetkisi olmadan yalnız kendi dersleri; yetkileri ve kimliği değişmez
    $sess = $_SESSION ?? null;
    $cache = new ReflectionProperty(Auth::class, '_permCache');
    $cache->setAccessible(true);
    $oldCache = $cache->getValue();
    $as = static function (string $role, array $perms, bool $teaches) use ($cache): void {
        $_SESSION = ['auth' => ['id' => 991, 'role_name' => $role, 'base_role' => '', 'portal_type' => 'idareci', 'checked_at' => time()],
            'perm_rows' => array_fill_keys(array_keys(PermissionCatalog::SPLIT_FROM), true)];
        $cache->setValue(null, [991 => $perms]);
        TeacherScope::resetTeaches([991 => $teaches]);
    };
    $first = static function (): array {
        $menu = get_navigation(Auth::role(), 'idareci');
        foreach ($menu as $sec) if ($sec['section'] === 'Akademik') return array_column($sec['items'], 'url');
        return [];
    };
    $own = ['/panel/derslerim', '/panel/yoklama', '/panel/etut'];
    $as('kurucu', ['finance_read' => true], true);
    $eq([TeacherScope::teaches(), TeacherScope::applies(), TeacherScope::ownOnly('attendance_create'), Auth::isOffice()], [true, false, true, true], 'Derse giren kurucu');
    $eq($first(), $own, 'Derse giren kurucunun menüsü');
    $as('kurucu', ['finance_read' => true, 'attendance_create' => true, 'attendance_read' => true, 'etut_read' => true], true);
    $eq(TeacherScope::ownOnly('attendance_create'), false, 'Yoklama yetkisi olan kurucu tüm dersleri alır');
    $menu = $first();
    $eq([array_diff($own, $menu), count(array_unique($menu))], [[], count($menu)], 'Yetkili kurucuda üç ekran da var, adres tekrarı yok');
    $as('kurucu', ['finance_read' => true], false);
    $eq([TeacherScope::ownOnly('attendance_create'), $first()], [false, []], 'Derse girmeyen kurucuda değişiklik yok');
    $as('ogrenci', [], true);
    $eq(TeacherScope::teaches(), false, 'Öğrenci öğretmen sayılmaz');
    $_SESSION = $sess;
    $cache->setValue(null, $oldCache);
    TeacherScope::resetTeaches();
    foreach (['/panel/yoklama' => true, '/panel/yoklama/kaydet' => true, '/panel/yoklama/gecici' => false, '/panel/yoklama/alinmayan' => false, '/panel/program' => true,
        '/panel/program/kaydet' => false, '/panel/etut/talep-olustur' => true, '/panel/finans' => false, '/panel/ders-programi' => false] as $p => $want) {
        $eq(TeacherScope::ownPath($p), $want, "Kendi dersi yolu {$p}");
    }

    // 4. Uçlarda kendi dersi denetimi, form ve ders programı penceresi
    foreach (['app/panel/controllers/AttendanceController.php' => ["requireOwnOr('attendance_create')", "TeacherScope::ownOnly('attendance_create')", "TeacherScope::ownOnly('attendance_read')"],
        'app/panel/controllers/AdminController.php' => ["'also_teaches'", 'assignedLessons($db, $userId)', 'en az bir branş seçin'],
        'app/panel/views/admin/user_form.php' => ['name="also_teaches"', 'Derse de giriyor'],
        'app/panel/controllers/DersProgramiController.php' => ["if (!(int) \$cur['is_teacher'])", 'Kullanıcılar ekranından değişir'],
        'core/DersProgramiYayin.php' => ["'/panel/derslerim'"], 'config/routes.php' => ['ScheduleController@mine']] as $f => $needles) {
        foreach ($needles as $n) if (!str_contains($src($f), $n)) $errors[] = "{$f}: «{$n}» yok.";
    }
    if (substr_count($src('app/panel/controllers/EtutController.php'), "TeacherScope::ownOnly('etut_update') && (int) \$req['teacher_id']") !== 4) $errors[] = 'Etüt: dört işlemde de kendi etüdü denetimi olmalı.';
    return ['errors' => $errors, 'note' => 'öğretmen havuzu, kendi dersleri kapsamı, menü, uç denetimleri ve kullanıcı formu'];
});

// =========================================================================
// 89. Ders Programı: Listelerde Kaydırma Yeri (v108)
// =========================================================================
$runSection(89, 'Ders Programı: Listelerde Kaydırma Yeri (v108)', function (): array {
    $errors = [];
    $js = (string) file_get_contents(APP_ROOT . '/assets/panel/js/ders-programi.js');
    foreach (["const CENTER_COLS = new Set(['at', 'ac', 'cls', 'po']);", 'const kept = keepScroll(b);', 'restoreScroll(b, kept);'] as $m) {
        if (!str_contains($js, $m)) $errors[] = "ders-programi.js: «{$m}» yok.";
    }
    return ['errors' => $errors, 'note' => 'yeniden çizimde kaydırma yeri korunur, seçili satır ortaya alınır'];
});

// =========================================================================
// 90. Ders Programı: Shift ile Tek Saat (v109)
// =========================================================================
$runSection(90, 'Ders Programı: Shift ile Tek Saat (v109)', function (): array {
    $errors = [];
    if (!class_exists('DersProgrami', false)) require_once APP_ROOT . '/core/DersProgrami.php';
    // Tek saat konunca kalan bloklar doğru hesaplanmalı
    foreach ([['2', 2, [1], [1]], ['2+2', 4, [1], [2, 1]], ['2+2', 4, [1, 1], [2]], ['3', 3, [1], [2]]] as [$pat, $h, $placed, $want]) {
        $got = DersProgrami::remainingBlocks($pat, $h, $placed);
        if ($got !== $want) $errors[] = "remainingBlocks({$pat}, " . implode(',', $placed) . '): ' . implode('+', $got);
    }
    $js = (string) file_get_contents(APP_ROOT . '/assets/panel/js/ders-programi.js');
    foreach (['single ? { tek: 1 } : {}', 'placeAt(dr.lesson, d, p, e.shiftKey)', 'cellAct(d, p, e.shiftKey)', 'cellAct(u.cur.d, u.cur.p, e.shiftKey)', "txt.className = 'dp-drag-txt';"] as $m) {
        if (!str_contains($js, $m)) $errors[] = "ders-programi.js: «{$m}» yok.";
    }
    $c = (string) file_get_contents(APP_ROOT . '/app/panel/controllers/DersProgramiController.php');
    if (!str_contains($c, "\$single = !empty(\$_POST['tek']);")) $errors[] = 'opPlace «tek» parametresini okumuyor.';
    return ['errors' => $errors, 'note' => 'Shift ile bloktan tek saat konur, kalan bloklar doğru'];
});

// =========================================================================
// 91. Program Tablosu & Paylaş, Sade Yoklama, Dönemin Şubeleri, Derse Giden SMS (v110)
// =========================================================================
$runSection(91, 'Program Tablosu & Paylaş, Sade Yoklama, Dönemin Şubeleri, Derse Giden SMS (v110)', function (): array {
    $errors = [];
    foreach (['SystemSettings', 'ScheduleGrid', 'SchemaCache', 'TermIsolation', 'AttendanceNotify'] as $c) {
        if (!class_exists($c, false)) require_once APP_ROOT . "/core/{$c}.php";
    }
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    $eq  = static function (mixed $got, mixed $want, string $what) use (&$errors): void {
        if ($got !== $want) $errors[] = $what . ': beklenen ' . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
    };

    // 1. Program tablosu: saat üstte, gün solda; öğretmende sınıf üstte; sınıfta öğretmenin kısa adı (v111)
    $rows = [
        1 => [['id' => 5, 'time_start' => '09:00:00', 'time_end' => '09:40:00', 'course_name' => 'MATEMATİK "1"', 'class_name' => '101', 'teacher_name' => 'BURAK KUTLU', 'teacher_short' => 'BUR', 'classroom' => 'A<1', 'color_hex' => '#f0A']],
        3 => [['id' => 6, 'time_start' => '08:00:00', 'time_end' => '08:40:00', 'course_name' => 'FİZİK', 'class_name' => '102', 'teacher_name' => '', 'classroom' => null, 'color_hex' => null],
              ['id' => 7, 'time_start' => '09:00', 'time_end' => '09:40', 'course_name' => 'KİMYA', 'class_name' => '103', 'teacher_name' => 'AYŞE NUR YILMAZ', 'classroom' => '', 'color_hex' => 'bozuk']],
    ];
    $cls = ScheduleGrid::html($rows, ['mode' => 'class', 'title' => '101', 'sub' => '2026-2027', 'inst' => 'BİLGE & TERCİH', 'today' => 3]);
    $tch = ScheduleGrid::html($rows, ['mode' => 'teacher', 'title' => 'BURAK KUTLU', 'today' => 0]);
    $head = substr($cls, 0, (int) strpos($cls, '</thead>'));
    if (!str_contains($head, '08:00') || strpos($head, '08:00') > strpos($head, '09:00') || str_contains($head, 'Pazartesi')) $errors[] = 'Saatler üst satırda ve sıralı olmalı, günler olmamalı.';
    if (substr_count($cls, 'class="sg-day" scope="row"') !== 6) $errors[] = 'Pazartesi–cumartesi sol sütunda olmalı (pazar yalnız programda varsa).';
    if (!str_contains($cls, '>BUR<') || str_contains(strip_tags($cls), 'BURAK KUTLU') || !str_contains($cls, '>AYŞE NUR YILMAZ<')) $errors[] = 'Sınıf programında kısa ad, kısa adı yoksa tam ad yazmalı.';
    if (!preg_match('~sg-top[^>]*>101</div><div class="sg-bottom">MATEMATİK~u', $tch)) $errors[] = 'Öğretmen programında sınıf üstte, ders altta olmalı.';
    $node = trim((string) shell_exec('command -v node 2>/dev/null'));
    if ($node !== '') {
        foreach (['class' => $cls, 'teacher' => $tch] as $mode => $php) {
            $opt = $mode === 'class' ? ['mode' => 'class', 'title' => '101', 'sub' => '2026-2027', 'inst' => 'BİLGE & TERCİH', 'today' => 3] : ['mode' => 'teacher', 'title' => 'BURAK KUTLU', 'today' => 0];
            $code = 'process.stdout.write(require(' . json_encode(APP_ROOT . '/assets/panel/js/schedule-grid.js') . ').html(' . json_encode($rows) . ',' . json_encode($opt) . '))';
            if ((string) shell_exec(escapeshellarg($node) . ' -e ' . escapeshellarg($code) . ' 2>&1') !== $php) $errors[] = "schedule-grid.js ({$mode}) PHP tablosuyla aynı çıktıyı vermiyor.";
        }
    }
    foreach (['app/panel/views/schedule/index.php', 'app/panel/views/classes/show.php', 'app/panel/views/veli/schedule.php', 'app/panel/views/students/show.php'] as $f) {
        $v = $src($f);
        foreach (['ScheduleGrid::html(', 'ScheduleGrid::shareButton('] as $n) if (!str_contains($v, $n)) $errors[] = "{$f}: «{$n}» yok.";
        if (str_contains($v, 'Ders Listesi')) $errors[] = "{$f}: «Ders Listesi» kaldırılmalı.";
    }

    // 2. Yoklama formu: üç durum, Gelmedi en sağda, yalnız liste, kaydet altta sabit
    $form = $src('app/panel/views/attendance/form.php');
    if (!str_contains($form, "\$statDef = ['present' => 'Katıldı', 'late' => 'Geç', 'absent' => 'Gelmedi'];")) $errors[] = 'Yoklama seçenekleri Katıldı · Geç · Gelmedi olmalı.';
    foreach (['send_parent_sms', 'late_minutes[', 'student_note', 'name="topic"', 'name="notes"', 'Ders Bilgisi'] as $n) if (str_contains($form, $n)) $errors[] = "Yoklama formunda «{$n}» kalmamalı.";
    if (!preg_match('/\.att-savebar \{\s*position: sticky; bottom: 0;/', $form) || !str_contains($form, 'var(--bn-height)')) $errors[] = 'Kaydet çubuğu altta sabit olmalı.';
    foreach (['present', 'late', 'absent'] as $st) if (!str_contains($form, ".student-row[data-status=\"{$st}\"]")) $errors[] = "Kart rengi {$st} için tanımlı değil.";
    $ctl = $src('app/panel/controllers/AttendanceController.php');
    foreach (['send_parent_sms', "'student_note'", "_POST['late_minutes']"] as $n) if (str_contains($ctl, $n)) $errors[] = "AttendanceController «{$n}» okumamalı.";
    if (!preg_match('/note\s+= IF\(status = VALUES\(status\), note, NULL\),\s+status\s+= VALUES\(status\)/', $ctl)) $errors[] = 'Eski not/dakika durum değişmedikçe korunmalı (status en sonda).';
    if (isset(SystemSettings::catalog()['attendance_auto_sms'])) $errors[] = 'attendance_auto_sms ayarı kaldırılmalı.';
    $eq(AttendanceController::unreached(['sms' => 1, 'sms_wanted' => 1, 'no_phone' => [], 'no_guardian' => [], 'reason' => '']), false, 'Herkese ulaşıldı');
    $eq(AttendanceController::unreached(['sms' => 0, 'sms_wanted' => 0, 'no_phone' => ['ALİ'], 'no_guardian' => [], 'reason' => '']), true, 'Telefonsuz veli uyarısı');

    // 3. Öğrenci kartı: derse giden SMS (kardeş ve öteki ders karışmaz)
    $txt = static fn (string $n, string $t, string $st): string => AttendanceNotify::smsText(AttendanceNotify::message($n, AttendanceNotify::subject($n, '2026-12-22', $t, 'MATEMATİK'), $st)['body']);
    $logs = [
        ['id' => 4, 'message' => $txt('ALİ KAYA', '09:00:00', 'absent'), 'status' => 'sent', 'student_id' => 1],
        ['id' => 3, 'message' => $txt('ALİ KAYA', '10:00:00', 'absent'), 'status' => 'sent', 'student_id' => 1],
        ['id' => 2, 'message' => $txt('CAN KAYA', '09:00:00', 'absent'), 'status' => 'sent', 'student_id' => null],
        ['id' => 1, 'message' => $txt('ALİ KAYA', '09:00:00', 'late'), 'status' => 'failed', 'student_id' => null],
    ];
    $eq(array_column(AttendanceNotify::forLesson($logs, 1, 'ALİ KAYA', '2026-12-22', '09:00:00', 'MATEMATİK'), 'id'), [4, 1], 'Derse giden SMS');
    $show = $src('app/panel/views/students/show.php');
    $show .= $src('assets/panel/js/student-attendance.js');
    foreach (['Veliye giden SMS', 'data-att-sms', 'SMS gitmedi', 'Devamsızlık Gün Sayısı'] as $n) if (!str_contains($show, $n)) $errors[] = "students/show.php: «{$n}» yok.";
    if (!str_contains($src('app/panel/controllers/StudentController.php'), "COUNT(DISTINCT s.session_date) FROM attendance_records")) $errors[] = 'Devamsızlık gün sayısı farklı günleri saymalı.';

    require_once APP_ROOT . '/app/panel/controllers/StudentController.php';
    $eq(StudentController::absenceByCourse([['course_id' => 1, 'course_name' => 'MATEMATİK'], ['course_id' => 1, 'course_name' => 'MATEMATİK'], ['course_id' => 2, 'course_name' => 'FİZİK']],
        [['course_id' => 1, 'name' => 'MATEMATİK', 'n' => 2], ['course_id' => 9, 'name' => 'KİMYA', 'n' => 1]]),
        [['id' => 1, 'name' => 'MATEMATİK', 'count' => 2], ['id' => 9, 'name' => 'KİMYA', 'count' => 1], ['id' => 2, 'name' => 'FİZİK', 'count' => 0]], 'Ders bazlı devamsızlık');

    // 4. Kurum Şubesi: aynı adlı şube iki dönemde → liste dönemine göre
    $db = new \PDO('sqlite::memory:');
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $db->exec("CREATE TABLE classes (id INTEGER PRIMARY KEY, name TEXT, academic_year TEXT, is_active INT, term_id INT);
        INSERT INTO classes VALUES (1,'101','2025-2026',1,1),(2,'101','2026-2027',1,2),(3,'102','2026-2027',1,NULL),(4,'103','2026-2027',0,2)");
    $cache = new \ReflectionProperty(TermIsolation::class, 'colCache');
    $cache->setAccessible(true);
    $old = $cache->getValue();
    $cache->setValue(null, ['classes.term_id' => true]);
    try {
        $eq(array_map('intval', array_column(TermIsolation::classOptions($db, 2, '2026-2027'), 'id')), [2, 3], 'Dönemin şubeleri');
        $opts = TermIsolation::classFormOptions($db, [['id' => 1, 'name' => '2025-2026 Dönemi'], ['id' => 2, 'name' => '2026-2027 Dönemi']]);
        $eq(array_column($opts, 'term_id', 'id'), [1 => 1, 2 => 2, 3 => 2], 'Form şubelerinin dönemi');
        $eq(TermIsolation::classTermProblem($db, 1, 1), null, 'Kendi döneminin şubesi');
        if (TermIsolation::classTermProblem($db, 1, 2) === null) $errors[] = 'Başka dönemin şubesi reddedilmeli.';
    } finally {
        $cache->setValue(null, $old);
    }
    foreach (glob(APP_ROOT . '/app/panel/controllers/*.php') as $f) {
        if (preg_match('/FROM classes WHERE is_active\s*=\s*1(?! AND)/', (string) file_get_contents($f))) $errors[] = basename($f) . ': şube listesi dönemsiz (TermIsolation::classOptions/classFormOptions kullanın).';
    }
    if (str_contains($src('app/panel/views/ogretmen/dashboard.php'), 'Puantaj')) $errors[] = 'Öğretmen ekranında puantaj kartı kalmamalı.';
    return ['errors' => $errors, 'note' => 'tablo (PHP = JS), kısaltma, paylaş, yoklama formu ve mesaj kuralları, dönem şubeleri, derse giden SMS denetlendi'];
});

// =========================================================================
// 92. Program: Hafta Sonu Saatleri & Kısa Adlar; Devamsızlık Dökümü & Süzgeç (v111)
// =========================================================================
$runSection(92, 'Program: Hafta Sonu Saatleri & Kısa Adlar; Devamsızlık Dökümü & Süzgeç (v111)', function (): array {
    $errors = [];
    foreach (['ScheduleGrid', 'Phone', 'AttendanceNotify', 'SmsBatches', 'helpers'] as $c) require_once APP_ROOT . "/core/{$c}.php";
    require_once APP_ROOT . '/app/panel/controllers/StudentController.php';
    $eq  = static function (mixed $got, mixed $want, string $what) use (&$errors): void {
        if ($got !== $want) $errors[] = $what . ': beklenen ' . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
    };
    $l   = static fn (string $s, string $e): array => ['time_start' => $s . ':00', 'time_end' => $e . ':00', 'course_name' => 'TARİH', 'class_name' => '301', 'teacher_name' => 'BAHAR KUTLU', 'teacher_short' => 'BAH'];
    $wk  = [3 => [$l('16:20', '17:00'), $l('17:05', '17:45')], 5 => [$l('18:30', '19:10')]];
    $cases = [
        'akşamcı'     => $wk + [6 => [$l('13:30', '14:10'), $l('14:15', '14:55'), $l('15:00', '15:40'), $l('16:20', '17:00')]],
        'aynı saat'   => $wk + [6 => [$l('16:20', '17:00')]],
        'yalnız hs'   => [6 => [$l('09:00', '09:40')], 7 => [$l('10:00', '10:40')]],
        'hs yok'      => $wk,
    ];
    // v114: bütün günler aynı sabit sütunları kullanır, hafta sonunun ayrı saat başlığı yoktur
    $frame = ScheduleGrid::frameOf(array_map(static fn (int $i, string $t): array => ['no' => $i + 1, 'start' => $t, 'end' => '19:59'], array_keys($t14 = ['09:00', '09:45', '10:30', '11:15', '12:00', '12:45', '13:30', '14:15', '15:00', '15:45', '16:20', '17:05', '17:50', '18:30', '19:15']), $t14), 14, 6);
    $eq([count($frame['hours']), $frame['hours'][13], $frame['days']], [14, [14, '18:30', '19:59'], 6], 'Saat iskeleti');
    $own  = ['akşamcı' => ['13:30', '14:15', '15:00', '16:20', '17:05', '18:30'], 'aynı saat' => ['16:20', '17:05', '18:30'], 'yalnız hs' => ['09:00', '10:00'], 'hs yok' => ['16:20', '17:05', '18:30']];
    $node = trim((string) shell_exec('command -v node 2>/dev/null'));
    foreach ($cases as $name => $sch) {
        foreach (['iskeletli' => $frame, 'iskeletsiz' => null] as $kind => $f) {
            $php = ScheduleGrid::html($sch, ['mode' => 'class', 'today' => 6, 'frame' => $f]);
            preg_match_all('~data-no="(\d*)" data-start="([\d:]+)"~', $php, $m);
            $want = $f ? ($name === 'yalnız hs' ? [...array_slice($t14, 0, 2), '10:00', ...array_slice($t14, 2, 12)] : array_slice($t14, 0, 14)) : $own[$name];
            $eq($m[2], $want, "{$name} ({$kind}): sütunlar");
            if ($f && $name === 'yalnız hs') $eq($m[1][2], '', 'Programda olmayan saatin sütunu numarasız');
            $eq(substr_count($php, '<thead>') . substr_count($php, 'sg-corner') . substr_count($php, 'class="sg-split"'), '111', "{$name} ({$kind}): tek saat başlığı, tek kalın çizgi");
            $eq(preg_match_all('~class="sg-day"~', $php), $name === 'yalnız hs' ? 7 : 6, "{$name} ({$kind}): gün sayısı");
            preg_match_all('~<tr[^>]* data-day=[^>]*>(.*?)</tr>~s', $php, $tr);
            $eq(array_values(array_unique(array_map(static fn (string $x): int => preg_match_all('~<t[hd][ >]~', $x), $tr[1]))), [count($want) + 1], "{$name} ({$kind}): satırların hücre sayısı eşit");
            if ($node !== '') {
                $code = 'process.stdout.write(require(' . json_encode(APP_ROOT . '/assets/panel/js/schedule-grid.js') . ').html(' . json_encode($sch) . ',{mode:"class",today:6,frame:' . json_encode($f) . '}))';
                if ((string) shell_exec(escapeshellarg($node) . ' -e ' . escapeshellarg($code) . ' 2>&1') !== $php) $errors[] = "schedule-grid.js ({$name}, {$kind}) PHP tablosuyla aynı değil.";
            }
        }
    }

    // Kısa ad: yayındaki programın kısa adı, yoksa en son programınki; tablo yoksa satırlar aynen döner
    $db = new \PDO('sqlite::memory:');
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $eq(ScheduleGrid::withShort($db, [['teacher_id' => 7]])[0]['teacher_short'] ?? '', '', 'dp_teachers yokken');

    // Devamsızlık verisi: ders bilgisi programdan, kalkmış derste yoklama kaydından
    $lesson = static fn (int $c, int $d, string $s, string $e): array => ['course_id' => $c, 'course_name' => 'TARİH', 'teacher_id' => 7, 'teacher_name' => 'BAHAR KUTLU', 'teacher_short' => 'BAH', 'day_of_week' => $d, 'time_start' => $s, 'time_end' => $e];
    $rec    = static fn (int $c, string $dt, string $st, array $x = []): array => $x + ['course_id' => $c, 'course_name' => $c === 9 ? 'KİMYA' : 'TARİH', 'teacher_id' => $c === 9 ? 8 : 7, 'teacher_name' => $c === 9 ? 'ÖZLEM ÜNAL' : 'BAHAR KUTLU', 'session_date' => $dt, 'class_name' => '301', 'time_start' => '16:20:00', 'time_end' => '17:00:00', 'status' => $st, 'note' => null, 'late_minutes' => 0];
    $data   = StudentController::attendanceData([
        $rec(1, '2026-12-22', 'absent', ['sms' => [['message' => 'Sayın Veli', 'status' => 'sent', 'created_at' => '2026-12-22 16:30:00']]]),
        $rec(1, '2026-12-22', 'present'), $rec(9, '2026-12-21', 'absent'), $rec(1, '2026-12-18', 'late', ['late_minutes' => 12]),
    ], [$lesson(1, 5, '16:20:00', '17:00:00'), $lesson(1, 5, '17:05:00', '17:45:00')], [7 => '5321234567']);
    $eq($data['courses'][1], ['name' => 'TARİH', 'teachers' => [['name' => 'BAHAR KUTLU', 'short' => 'BAH', 'phone' => '532 123 45 67', 'tel' => '+905321234567']], 'times' => [['day' => 'Cuma', 'hours' => ['16:20–17:00', '17:05–17:45']]]], 'Programdaki ders bilgisi');
    $eq($data['courses'][9], ['name' => 'KİMYA', 'teachers' => [['name' => 'ÖZLEM ÜNAL', 'short' => '']], 'times' => []], 'Programdan kalkmış ders');
    $eq($data['rows'][0]['sms'][0]['label'] ?? '', 'Gönderildi', 'Kayıttaki SMS');
    if ($node !== '') {
        $code = 'const a=require(' . json_encode(APP_ROOT . '/assets/panel/js/student-attendance.js') . '),r=' . json_encode($data['rows']) . ';'
            . 'process.stdout.write(JSON.stringify([a.count(r),a.filter(r,"1","absent").length,a.filter(r,"","").length,a.dayName("2026-12-22")]))';
        $eq(json_decode((string) shell_exec(escapeshellarg($node) . ' -e ' . escapeshellarg($code) . ' 2>&1'), true),
            [['total' => 4, 'present' => 1, 'late' => 1, 'absent' => 2, 'excused' => 0, 'days' => 2, 'rate' => attendance_rate(1, 1, 4)], 1, 4, 'Salı'], 'Tarayıcı sayımı');
    }
    $show = (string) file_get_contents(APP_ROOT . '/app/panel/views/students/show.php');
    foreach (['data-att-open="course"', 'id="attCourse"', 'id="attStatus"', 'JSON_HEX_TAG'] as $n) if (!str_contains($show, $n)) $errors[] = "students/show.php: «{$n}» yok.";
    return ['errors' => $errors, 'note' => 'hafta sonu saat blokları (PHP = JS), kalın çizgi, kısa ad, ders bilgisi, döküm sayımı ve süzgeç denetlendi'];
});

// =========================================================================
// 93. Mobil alt bar — tüm roller için 6 düğmeli (Menü + 5 kısayol) sıralama
// =========================================================================
$runSection(93, 'Mobil Alt Bar — Tüm Roller İçin 6 Düğmeli Sıralama', function (): array {
    $errors = [];
    $eq = static function ($got, $want, string $label) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = "{$label}: beklenen " . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };

    $origSession = $_SESSION ?? null;
    $origNavReady = FinanceCash::$navReady;
    FinanceCash::$navReady = true;
    $cacheProp = new ReflectionProperty(Auth::class, '_permCache');
    $cacheProp->setAccessible(true);
    $oldCache = $cacheProp->getValue();
    $allPerms = array_fill_keys(array_keys(PermissionCatalog::EFFECTIVE), true);

    $top5 = static function (string $role, string $portal) use ($cacheProp, $allPerms): array {
        $_SESSION = [
            'auth'      => ['id' => 993, 'role_name' => $role, 'base_role' => '', 'portal_type' => $portal, 'checked_at' => time()],
            'perm_rows' => array_fill_keys(array_keys(PermissionCatalog::SPLIT_FROM), true),
        ];
        $cacheProp->setValue(null, [993 => $allPerms]);
        return array_column(array_slice(get_bottom_nav($role, $portal), 0, 5), 'url');
    };

    $eq($top5('muhasebe', 'idareci'),  ['/panel/muhasebe', '/panel/ogrenciler', '/panel/yoklama', '/panel/yoklama/alinmayan', '/panel/sms/gonder'], 'Önbüro altbar ilk 5');
    $eq($top5('yonetici', 'idareci'),  ['/panel/yonetici', '/panel/ogrenciler', '/panel/yoklama', '/panel/yoklama/alinmayan', '/panel/sms/gonder'], 'Yönetici altbar ilk 5');
    $eq($top5('ogretmen', 'ogretmen'), ['/panel/ogretmen', '/panel/yoklama', '/panel/program', '/panel/etut', '/panel/odevler'], 'Öğretmen altbar ilk 5');
    $eq($top5('ogrenci',  'ogrenci'),  ['/panel/ogrenci-panel', '/panel/program', '/panel/etut', '/panel/ogrenci-devamsizlik', '/panel/odevler'], 'Öğrenci altbar ilk 5');
    $eq($top5('veli',     'veli'),     ['/panel/veli', '/panel/veli/ogrenci/0/devamsizlik', '/panel/veli/ogrenci/0/program', '/panel/veli/finans', '/panel/duyurular'], 'Veli altbar ilk 5');
    $eq($top5('rehberlik','idareci'),  ['/panel/rehberlik', '/panel/ogrenciler', '/panel/devamsizlik', '/panel/etut', '/panel/rehberlik/notlar'], 'Rehberlik altbar ilk 5');
    $eq($top5('kurucu',   'idareci'),  ['/panel/kurucu', '/panel/kasa', '/panel/finans/borclular', '/panel/ogrenciler', '/panel/kurucu/istatistikler'], 'Kurucu altbar ilk 5');
    $eq($top5('admin',    'idareci'),  ['/panel/super-admin', '/panel/ogrenciler', '/panel/kasa', '/panel/yoklama/alinmayan', '/panel/sms/gonder'], 'Admin altbar ilk 5');

    // Alınmayan yoklamalar ikonu tanımlı olmalı
    if (!str_contains(nav_icon('missing'), '<circle')) {
        $errors[] = "nav_icon('missing') geçerli SVG döndürmeli.";
    }

    // Geri yükle
    $cacheProp->setValue(null, $oldCache);
    FinanceCash::$navReady = $origNavReady;
    if ($origSession === null) {
        unset($_SESSION);
    } else {
        $_SESSION = $origSession;
    }

    return ['errors' => $errors, 'note' => 'tüm roller için 5 kısayol (Menü + 5 = 6 düğme) sıralaması ve missing ikonu doğrulandı'];
});

// =========================================================================
// 94. Günlük SMS Takibi, Akşam Saatlerinin Tonu, Derssiz Öğretmen Sonda, Şube Kartında Silme (v113)
// =========================================================================
$runSection(94, 'Günlük SMS Takibi, Akşam Saati Tonu, Derssiz Öğretmen Sonda, Mobilde Şubeden Çıkarma (v113)', function (): array {
    $errors = [];
    foreach (['ScheduleGrid', 'SmsBatches', 'AttendanceNotify', 'EtutTalep'] as $c) require_once APP_ROOT . "/core/{$c}.php";
    require_once APP_ROOT . '/app/panel/controllers/ScheduleController.php';
    $eq  = static function (mixed $got, mixed $want, string $what) use (&$errors): void {
        if ($got !== $want) $errors[] = $what . ': beklenen ' . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
    };
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);

    // 1. Mesaj türü: gerçek metin üreticileriyle
    $subj = AttendanceNotify::subject('ALİ KAYA', '2026-12-22', '16:20:00', 'KİMYA2');
    foreach (['absent', 'late'] as $st) $eq(SmsBatches::kind(['message' => AttendanceNotify::smsText(AttendanceNotify::message('ALİ KAYA', $subj, $st)['body'])]), 'yoklama', "Yoklama SMS'i ({$st})");
    $eq(SmsBatches::kind(['message' => EtutTalep::absentSmsText('ALİ KAYA', '2026-12-22', '16:20', '16:40', 'BAHAR KUTLU')]), 'etut', 'Etüt SMS\'i');
    $eq(SmsBatches::kind(['message' => 'Sayın Veli, 3. taksit ödemeniz gecikmiştir.']), 'taksit', 'Ödeme SMS\'i');
    $eq(SmsBatches::kind(['message' => 'Yarın dersine katılmamıştır', 'source' => 'duyuru']), 'duyuru', 'Toplu gönderimin kaynağı metinden önce gelir');
    $eq(SmsBatches::kind(['message' => 'Deneme']), 'diger', 'Tanınmayan mesaj');
    $eq(array_diff_key(SmsBatches::SOURCES, SmsBatches::KINDS), [], 'Her gönderim kaynağının türü olmalı');

    // 2. Gün özeti
    $m    = static fn (string $st, string $src, string $who, string $ph): array => ['status' => $st, 'source' => $src, 'recipient' => $who, 'student' => '', 'phone' => $ph, 'message' => 'Merhaba', 'api_response' => '{"message":"Geçersiz numara"}'];
    $logs = [$m('sent', 'elle', 'ŞEYMA IŞIK', '05321112233'), $m('failed', 'elle', 'ALİ KAYA', '05330000000'), $m('sent', 'duyuru', 'ALİ KAYA', '05330000000')];
    $sum  = static function (array $v): array { $v['rows'] = count($v['rows']); return $v; };
    $eq($sum(SmsBatches::dayView($logs)), ['rows' => 3, 'total' => 3, 'sent' => 2, 'failed' => 1, 'kinds' => ['duyuru' => 1, 'elle' => 2]], 'Gün özeti');
    $eq($sum(SmsBatches::dayView($logs, '', 'failed')), ['rows' => 1, 'total' => 3, 'sent' => 2, 'failed' => 1, 'kinds' => ['elle' => 1]], 'Gönderilemeyenler');
    $eq($sum(SmsBatches::dayView($logs, 'şeyma ışık'))['rows'], 1, 'Türkçe ad araması');
    $eq($sum(SmsBatches::dayView($logs, '0533 000'))['rows'], 2, 'Telefon araması');
    $eq($sum(SmsBatches::dayView($logs, '', '', 'duyuru'))['rows'], 1, 'Tür süzgeci');
    $eq(array_map([SmsBatches::class, 'failReason'], array_slice($logs, 0, 2)), ['', 'Geçersiz numara'], 'Gönderilememe nedeni');

    // 3. Günler ve gün sınırı (SQLite), öğretmen yalnız kendininkiler
    $db = new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    $db->exec("CREATE TABLE sms_logs(id INTEGER PRIMARY KEY, status TEXT, sent_by INT, created_at TEXT);
        INSERT INTO sms_logs(status, sent_by, created_at) VALUES('sent',1,'2026-11-30 23:59:59'),('sent',1,'2026-12-01 00:00:00'),('failed',2,'2026-12-01 23:59:59'),('sent',2,'2026-12-22 09:00:00'),('sent',1,'2027-01-01 00:00:00')");
    $eq(SmsBatches::monthDays($db, '2026-12'), [['day' => '2026-12-22', 'total' => 1, 'failed' => 0], ['day' => '2026-12-01', 'total' => 2, 'failed' => 1]], 'Ayın günleri');
    $eq(array_column(SmsBatches::monthDays($db, '2026-12', 1), 'day'), ['2026-12-01'], 'Öğretmenin günleri');
    $ctl = $src('app/panel/controllers/SmsController.php');
    if (!preg_match('/function daily\(.*?TeacherScope::applies\(\).*?monthDays\(\$db, \$ay, \$by\).*?dayLogs\(\$db, \$day, \$by\)/s', $ctl)) $errors[] = 'Günlük takip öğretmeni kendi gönderdikleriyle sınırlamalı.';

    // 4. Üst satırda 16:20 ve sonrası farklı tonda (v115: sınıf programında da), JS aynı
    $l   = static fn (string $s, string $e): array => ['time_start' => $s . ':00', 'time_end' => $e . ':00', 'course_name' => 'KİMYA2', 'class_name' => '511', 'teacher_name' => 'BAHAR KUTLU'];
    $sch = [3 => [$l('10:30', '11:10'), $l('16:20', '17:00')], 4 => [$l('17:05', '17:45')], 6 => [$l('12:00', '12:40'), $l('16:20', '17:00')]];
    $php = ScheduleGrid::html($sch, ['mode' => 'teacher']);
    $eq(substr_count($php, 'sg-eve'), 2, 'Üst satırda 16:20 ve 17:05 kutusu');
    $eq(substr_count(ScheduleGrid::html($sch, ['mode' => 'class']), 'sg-eve'), 2, 'Sınıf programında da aynı ton');
    $node = trim((string) shell_exec('command -v node 2>/dev/null'));
    if ($node !== '') {
        $code = 'process.stdout.write(require(' . json_encode(APP_ROOT . '/assets/panel/js/schedule-grid.js') . ').html(' . json_encode($sch) . ',{mode:"teacher"}))';
        if ((string) shell_exec(escapeshellarg($node) . ' -e ' . escapeshellarg($code) . ' 2>&1') !== $php) $errors[] = 'schedule-grid.js öğretmen tablosu PHP ile aynı değil.';
    }

    // 5. Dersi olmayan öğretmen sonda
    $cat = ScheduleController::buildAdminCatalog([], [['id' => 1, 'name' => 'ALİ BİO'], ['id' => 2, 'name' => 'BAHAR KUTLU'], ['id' => 3, 'name' => 'EREN MİDİLLİ'], ['id' => 4, 'name' => 'FATMA YILMAZ']],
        [['id' => 9, 'class_id' => 1, 'teacher_id' => 4, 'day_of_week' => 1] + $l('09:00', '09:40'), ['id' => 10, 'class_id' => 1, 'teacher_id' => 2, 'day_of_week' => 1] + $l('09:45', '10:25')]);
    $eq(array_column($cat['teachers'], 'id'), [2, 4, 1, 3], 'Öğretmen sırası');

    // 6. Şube kartında × ve seçim kutusu telefonda da yalnız «Şube Değiştir / Sil» açıkken
    if (!preg_match('/\.cs-card:not\(\.cs-select-mode\) \.cs-select-col \{\s*display: none;/', $src('assets/panel/css/panel.css'))) $errors[] = 'Şube kartında silme düğmesi seçim kipi dışında gizli olmalı.';

    return ['errors' => $errors, 'note' => 'mesaj türü, gün özeti, arama, ay günleri, öğretmen kapsamı, akşam tonu (PHP = JS), öğretmen sırası ve şube kartı denetlendi'];
});

// =========================================================================
// 95. HAFTALIK TABLO BAŞLIĞI, BİLGİ PANOSU SAYFASI & DERS PROGRAMI MENÜSÜ (v114)
// =========================================================================
$runSection(95, 'Saat Başlığı, Bilgi Panosu Sayfası & Ders Programı Menüsü (v114)', function (): array {
    $errors = [];
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);
    require_once APP_ROOT . '/core/ScheduleGrid.php';

    // 1. Başlık kutusu: solda numara, sağda başlangıç, altında bitiş; boş saatler de sütundur
    $periods = [];
    foreach ([1 => ['09:00', '09:40'], 2 => ['09:45', '10:25'], 3 => ['16:20', '17:00']] as $no => [$s, $e]) $periods[] = ['no' => $no, 'start' => $s, 'end' => $e];
    $html = ScheduleGrid::html([6 => [['time_start' => '09:45:00', 'time_end' => '10:25:00', 'course_name' => 'KİMYA', 'course_short' => 'KİM', 'class_name' => '511', 'teacher_name' => 'BAHAR KUTLU']]],
        ['mode' => 'class', 'frame' => ['hours' => array_map('array_values', $periods), 'days' => 6]]);
    if (!preg_match('~<div class="sg-h"><b>1</b><span>09:00<small>09:40</small></span></div>~', $html)) $errors[] = 'Saat kutusu: numara | başlangıç / bitiş düzeni bozuk.';
    if (substr_count($html, 'data-no="') !== 3) $errors[] = 'Dersi olmayan saatler de sütun olmalı (sabit kutu).';
    if (substr_count($html, 'class="sg-split"') !== 1) $errors[] = 'Cuma ile cumartesi arasında tek kalın çizgi olmalı.';
    if (substr_count($html, '09:45<small>') !== 1) $errors[] = 'Cumartesi için ayrı saat başlığı yazılmamalı.';
    if (!str_contains($html, 'KİM')) $errors[] = 'Kutuda dersin kısa adı yazmalı.';

    // 2. Bilgi Panosu sayfası: rota, yetki, menü (Ders Programı başlığı altında), ortak çizim kodu
    if (!preg_match("~'/panel/ders-programi/bilgi-panosu',\s*'DersProgramiController@panoPage',\s*\['auth', 'role:admin,yonetici'\]~", $src('config/routes.php'))) $errors[] = 'Bilgi Panosu rotası yok.';
    if (!preg_match("~function panoPage\(.*?requirePermission\('dp_read'\).*?ders_programi/pano~s", $src('app/panel/controllers/DersProgramiController.php'))) $errors[] = 'Bilgi Panosu sayfası dp_read istemeli.';
    $nav = $src('config/navigation.php');
    if (substr_count($nav, "'/panel/ders-programi/bilgi-panosu'") !== substr_count($nav, "'label' => 'Ders Programı Menüsü'")) $errors[] = 'Bilgi Panosu, Ders Programı Menüsü olan her menüde bulunmalı.';
    if (preg_match("~'url' => '/panel/ders-programi', 'icon' => 'calendar'(?!, 'exact' => true)~", $nav)) $errors[] = 'Pano açıkken Ders Programı Menüsü seçili görünmemeli (exact).';
    require_once APP_ROOT . '/config/navigation.php';
    $found = false;
    foreach (get_navigation('admin') as $g) {
        foreach ($g['items'] as $it) if (($it['url'] ?? '') === '/panel/ders-programi/bilgi-panosu' && $g['section'] === 'Ders Programı') $found = true;
    }
    if (!$found) $errors[] = 'Bilgi Panosu, «Ders Programı» başlığı altında olmalı.';
    if (!str_contains($src('assets/panel/js/dp-pano.js'), "pano.render['bilgi-panosu'](host)")) $errors[] = 'Sayfa, penceredeki panoyla aynı kodu kullanmalı.';

    // 3. Menü: Araçlar üst çubukta Kaydet ile Ayarlar arasında, aşağıda ayrı bölüm yok
    $menu = $src('app/panel/views/ders_programi/menu.php');
    $pos  = array_map(static fn (string $n) => strpos($menu, $n), ['data-dp-open="yayinla"', "\$sections['araclar']['items']", 'data-dp-open="ayarlar"', "\$key === 'araclar'"]);
    $sorted = $pos;
    sort($sorted);
    if (in_array(false, $pos, true) || $pos !== $sorted) $errors[] = 'Araçlar «Kaydet ve yayınla» ile «Ayarlar» arasında olmalı ve aşağıda yeniden çizilmemeli.';

    // Bilgi kutusu panelin ölçeğini (--ui-zoom) hesaba katar; yoksa dersten uzakta çıkar (v115)
    if (!str_contains($src('assets/panel/js/schedule-grid.js'), 'k = t.left / 100')) $errors[] = 'Ders bilgi kutusu konumu ölçeğe bölünmeli.';

    // 4. Ders Programı penceresinde ders kutusu 3B; bloğun saatleri birlikte yükselir
    if (!str_contains($src('assets/panel/css/ders-programi.css'), '.dp-cell.is-placed.is-up {') || !str_contains($src('assets/panel/js/ders-programi.js'), "classList.toggle('is-up'")) $errors[] = 'Ders Programı penceresinde ders kutusu üzerine gelince yükselmeli.';

    return ['errors' => $errors, 'note' => 'saat kutusu, sabit sütunlar, hafta sonu çizgisi, Bilgi Panosu sayfası ve menü düzeni denetlendi'];
});

// =========================================================================
// 96. ÜCRET KALEMLERİ, SINIF ÜCRET TANIMLARI & YÖNETİLEN OKUL SINIFI (v116)
// =========================================================================
$runSection(96, 'Ücret Kalemleri (Yaz · Kış · Yayın), Sınıf Ücretleri & Yönetilen Okul Sınıfı (v116)', function () {
    require_once APP_ROOT . '/core/GradeFees.php';
    $errors = [];
    $src = static fn (string $f): string => (string) file_get_contents(APP_ROOT . '/' . $f);

    // 1. Toplam − (Yaz + Yayın) = Kış
    if (GradeFees::split(100000, 20000, 15000)['kis'] !== 65000) $errors[] = 'Kış Kursu toplamdan hesaplanmalı.';
    if (GradeFees::split(90000, null, null)['kis'] !== 90000) $errors[] = 'Kalem yoksa tamamı Kış sayılmalı.';
    if (GradeFees::split(30000, 20000, 15000)['problem'] === '') $errors[] = 'Sabit kalemler toplamı aşamaz.';

    // 2. Sınıf adı ve liste: hazır adlar korunur, pasif / eski değer formda silinmez
    foreach (['12' => '12. Sınıf', '4. SINIF' => '4. Sınıf', 'mezun' => 'Mezun', 'hazırlık' => 'HAZIRLIK'] as $in => $out) {
        if (GradeFees::normalizeName((string) $in) !== $out) $errors[] = "Sınıf adı «{$in}» → «{$out}» olmalı.";
    }
    StudentExcel::useGradeLoader(static fn () => ['active' => ['11. Sınıf', 'HAZIRLIK'], 'all' => ['11. Sınıf', '12. Sınıf', 'HAZIRLIK']]);
    if (!str_contains(StudentExcel::gradeOptionTags('12. Sınıf'), 'value="12. Sınıf" selected>12. Sınıf (eski kayıt)')) $errors[] = 'Pasif sınıf kayıtta korunmalı.';
    if (!str_contains(StudentExcel::gradeOptionTags('11'), 'value="11. Sınıf" selected')) $errors[] = 'Eski «11» değeri «11. Sınıf» seçili gelmeli.';
    if (!StudentExcel::gradeKnown('HAZIRLIK') || !StudentExcel::gradeKnown('5. Sınıf')) $errors[] = 'Tanımlı ve hazır sınıflar geçerli sayılmalı.';
    StudentExcel::useGradeLoader(null);
    if (StudentExcel::grades() !== StudentExcel::GRADES) $errors[] = 'Tanım yokken hazır liste kullanılmalı.';

    // 3. Hazır sınıflar bir kez yazılır
    if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE student_definitions (id INTEGER PRIMARY KEY, category TEXT, name TEXT, sort_order INT, is_active INT)');
        if (GradeFees::seed($db) !== count(StudentExcel::GRADES) || GradeFees::seed($db) !== 0) $errors[] = 'Sınıf listesi yalnız boşken yazılmalı.';
    }

    // 4. Tarayıcı hesabı
    if (trim((string) shell_exec('command -v node')) !== '') {
        $js = 'const c=require(' . json_encode(APP_ROOT . '/assets/panel/js/fee-split.js') . ').calc;'
            . 'const a=c({yaz:20000,kis:50000,yayin:10000,total:100000},"total",false);'
            . 'const b=c({yaz:25000,kis:70000,yayin:10000,total:100000},"yaz",true);'
            . 'const d=c({yaz:20000,kis:30000,yayin:10000,total:null},"kis",false);'
            . 'process.stdout.write([a.kis,b.kis,b.total,d.total].join(","))';
        if (trim((string) shell_exec('node -e ' . escapeshellarg($js))) !== '70000,65000,100000,60000') $errors[] = 'fee-split.js hesabı yanlış.';
    }

    // 5. Bağlantılar: kart, rotalar, yetki, form sırası
    if (!str_contains($src('app/panel/controllers/SuperAdminController.php'), "'grade_fees'             => GradeFees::apply(")) $errors[] = 'grade_fees migrasyon kartı bağlı olmalı.';
    foreach (['sinif-ekle', 'siniflar'] as $r) {
        if (!str_contains($src('config/routes.php'), "/panel/admin/ogrenci-tanimlari/{$r}'")) $errors[] = "Rota eksik: {$r}";
    }
    if (!str_contains($src('app/panel/controllers/StudentDefinitionController.php'), "Auth::can('finance_settings')")) $errors[] = 'Ücret tanımı finance_settings istemeli.';
    $form = $src('app/panel/views/students/form.php');
    if (!(strpos($form, 'name="birth_date"') < strpos($form, 'name="email"') && strpos($form, 'name="email"') < strpos($form, 'name="baba_adi"') && strpos($form, 'name="baba_adi"') < strpos($form, 'name="anne_adi"'))) {
        $errors[] = 'Düzenle formunda E-posta ile Anne Adı yer değiştirmiş olmalı.';
    }

    return ['errors' => $errors, 'note' => 'kış dengelemesi, sınıf listesi, hazır sınıflar, tarayıcı hesabı, kart/rota/yetki ve form sırası'];
});

// =========================================================================
// 97. ÖN KAYIT FORMU GÖRÜNÜMÜ, REFERANS SEÇENEKLERİ & ÖĞRENCİ BAŞINA FİNANS PIN'İ (v117)
// =========================================================================
$runSection(97, "Ön Kayıt Formu Seçenekleri & Öğrenci Başına Finans PIN'i (v117)", function (): array {
    $errors = [];
    $eq = static function (string $what, mixed $got, mixed $want) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = $what . ': beklenen ' . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };
    $src = static fn (string $p): string => (string) file_get_contents(APP_ROOT . '/' . $p);
    foreach (['Phone', 'TrUpper', 'IlIlce', 'SchemaCache', 'helpers', 'OnKayit', 'PinLock'] as $c) {
        require_once APP_ROOT . "/core/{$c}.php";
    }

    // 1. Referans: sabit liste, arkadaş adı zorunlu, ek yazı referansa katılır
    $eq('seçenekler', array_values(OnKayit::PUBLIC_REFERENCES), ['Sosyal Medya', 'İnternet', 'Reklam', 'Arkadaş Tavsiyesi', 'Diğer']);
    $post = ['first_name' => 'ali', 'last_name' => 'can', 'tc_no' => '10000000146', 'phone' => '5321112233', 'birth_date' => '2009-05-12',
             'school_grade' => '11. Sınıf', 'veli_relationship' => ['anne'], 'veli_first_name' => ['ayşe'], 'veli_last_name' => ['can'],
             'veli_phone' => ['5441112233'], 'kvkk_onay' => '1'];
    $check = static fn (array $p): array => array_keys(OnKayit::validate(OnKayit::collect($p + $post, true), true, $p + $post, []));
    $fold  = static fn (array $p): string => (string) (OnKayit::foldReference(OnKayit::collect($p, true))['reference_source'] ?? '');
    $eq('seçimsiz', $check([]), []);
    $eq('listede olmayan', $check(['reference_source' => 'BİR PERSONEL']), ['reference_source']);
    $eq('arkadaş adı zorunlu', $check(['reference_source' => 'ARKADAŞ TAVSİYESİ', 'reference_detail' => ' ']), ['reference_detail']);
    $eq('diğer yazısı isteğe bağlı', $check(['reference_source' => 'DİĞER', 'reference_detail' => '']), []);
    $eq('arkadaş referansa eklenir', $fold(['reference_source' => 'ARKADAŞ TAVSİYESİ', 'reference_detail' => 'ahmet yılmaz']), 'ARKADAŞ TAVSİYESİ: AHMET YILMAZ');
    $eq('ilgisiz ek atılır', $fold(['reference_source' => 'REKLAM', 'reference_detail' => 'x']), 'REKLAM');
    $eq('ek alan saklanmaz', array_key_exists('reference_detail', OnKayit::foldReference(['reference_detail' => 'X'])), false);
    if (!str_contains($src('app/panel/controllers/OnKayitFormController.php'), 'OnKayit::foldReference($data)')) $errors[] = 'Halka açık form ek yazıyı referansa katmalı.';

    // 2. Form: program sorusu yok, telefon 0 ile
    $form = $src('app/panel/views/on_kayit/form.php');
    if (str_contains($form, 'course_type')) $errors[] = '«İlgilendiğiniz program» halka açık formda olmamalı.';
    $eq('kurum telefonu', [Phone::displayWithZero('5538275107'), Phone::display('5538275107'), Phone::displayWithZero('0242 111 22 33')], ['0553 827 51 07', '553 827 51 07', '0242 111 22 33']);
    foreach (['form', 'state'] as $v) {
        if (str_contains($src("app/panel/views/on_kayit/{$v}.php"), 'Phone::display($tel)')) $errors[] = "on_kayit/{$v}.php kurum telefonunu 0 ile yazmalı.";
    }

    // 3. PIN: her öğrencinin finansı bir kez
    $eq('öğrenci yolu', array_map([PinLock::class, 'financeStudentId'],
        ['/panel/ogrenci/12/finans', '/panel/ogrenci/12/finans?ucret=5', '/panel/ogrenci/7/sozlesme/yazdir', '/panel/ogrenci/12', '/panel/ogrenci/12/finansal', '/panel/kasa']), [12, 12, 7, 0, 0, 0]);
    $keep = $_SESSION ?? null;
    $_SESSION = ['auth' => ['id' => 1], 'bt_pin' => ['uid' => 1, 'fin_ok' => false]];
    $eq('PIN girilmeden', [PinLock::financePinNeeded('/panel/kasa', true), PinLock::financePinNeeded('/panel/ogrenci/1/finans', false)], [true, true]);
    $_SESSION['bt_pin']['fin_ok'] = true;
    PinLock::allowStudent(1);
    $eq('aynı öğrenci sorulmaz', PinLock::financePinNeeded('/panel/ogrenci/1/finans/ekstre', true), false);
    $eq('başka öğrenci sorulur', PinLock::financePinNeeded('/panel/ogrenci/2/finans', true), true);
    $eq('formdan gelen kayıt kaybolmaz', PinLock::financePinNeeded('/panel/ogrenci/2/finans/kapat', false), false);
    $eq('öteki finans ekranları', PinLock::financePinNeeded('/panel/kasa', true), false);
    $eq('finans dışı', PinLock::financePinNeeded('/panel/ogrenci/2', true), false);
    if ($keep === null) unset($_SESSION); else $_SESSION = $keep;

    return ['errors' => $errors, 'note' => "referans seçenekleri ve ek yazı, program sorusu, 0'lı telefon ve öğrenci başına PIN"];
});

// =========================================================================
// 98. TELEFONDAN KULLANIM AYARI: SERBEST / KISITLI / KAPALI (v118)
// =========================================================================
$runSection(98, 'Telefondan Kullanım Ayarı: Serbest / Kısıtlı / Kapalı (v118)', function (): array {
    $errors = [];
    $eq = static function (string $what, mixed $got, mixed $want) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = $what . ': beklenen ' . json_encode($want, JSON_UNESCAPED_UNICODE) . ', gelen ' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };
    $src = static fn (string $p): string => (string) file_get_contents(APP_ROOT . '/' . $p);
    foreach (['SchemaCache', 'PermissionCatalog', 'PinLock', 'MobileAccess', 'Router'] as $c) {
        require_once APP_ROOT . "/core/{$c}.php";
    }
    $M = MobileAccess::class;

    // 1. Saklama ve form
    $free = ['mode' => 'serbest', 'sections' => []];
    $eq('boş', $M::parse(null), $free);
    $eq('bozuk değer serbest', $M::parse('kisitli:yok'), $free);
    $eq('kapalı', $M::parse('kapali')['mode'], 'kapali');
    $eq('kısıtlı', $M::parse('kisitli:finans,yok,sms'), ['mode' => 'kisitli', 'sections' => ['finans', 'sms']]);
    $eq('Süper Admin hep serbest', $M::parse('kapali', 'admin'), $free);
    $eq('form: kısıtlı', $M::fromInput('kisitli', ['sms', 'finans', 'x', ['y']], 'muhasebe'), ['kisitli:finans,sms', null]);
    $eq('form: bölümsüz kısıtlı hata', $M::fromInput('kisitli', [], 'muhasebe')[1] !== null, true);
    $eq('form: veli yalnız kendi bölümleri', $M::fromInput('kisitli', ['finans', 'sms'], 'veli'), ['kisitli:finans', null]);
    $eq('form: admin yazılmaz', $M::fromInput('kapali', [], 'admin'), [null, null]);
    $eq('form: geçersiz seçenek', $M::fromInput('x', [], 'muhasebe')[1] !== null, true);
    $eq('en uzun değer kolona sığar', strlen('kisitli:' . implode(',', array_keys($M::SECTIONS))) <= 300, true);

    // 2. Adres → bölüm
    foreach ([
        '/panel/kasa/rapor' => 'finans', '/panel/kurucu' => 'finans', '/panel/kurucu/istatistikler' => 'raporlar', '/panel/ogrenci/5/finans/plan' => 'finans',
        '/panel/ogrenci/5/sozlesme' => 'finans', '/panel/ogrenci/5' => 'ogrenciler', '/panel/ogrenci/5/gecmis' => 'ogrenciler', '/panel/ogrenciler/hizli-ara' => 'ogrenciler',
        '/panel/ogrenci' => null, '/panel/ogrenci-panel' => null, '/panel/ogrenci-devamsizlik' => 'yoklama', '/panel/on-kayit/3' => 'on_kayit',
        '/panel/veli/finans' => 'finans', '/panel/veli/ogrenci/0' => null, '/panel/veli/ogrenci/7/program' => 'program', '/panel/derslerim' => 'program',
        '/panel/profil' => null, '/panel/bildirimler' => null, '/panel/muhasebe' => null, '/panel' => null, '/panel/kasa?tarih=1' => 'finans',
        '/panel/admin/donem/3/devir' => 'ayarlar', '/panel/admin/gider-kategorileri' => 'finans', '/panel/bursluluk/raporlar' => 'bursluluk',
    ] as $path => $want) {
        $eq("bölüm {$path}", $M::sectionOf($path), $want);
    }

    // 3. Her ekranın bölümü belli: yeni rota ya bir bölüme girer ya da bilerek her zaman açıktır
    if (Router::all() === []) {
        require APP_ROOT . '/config/routes.php';
    }
    $open = '#^/panel($|/(giris|cikis|kayit|yetkisiz|profil|bildirim|bildirimler|push|feedback|kilit|pin-belirle|sifre-degistir|impersonate|donem-degistir|okullar|yedek|hatirlatma|yazdir|on-kayit-formu|super-admin|ogretmen|muhasebe|yonetici|ogrenci-panel|ogrenci$|veli$|veli/ogrenci/\{id\}$|ortak|admin($|/(ayarlar|kullanici|kullanicilar|pasif-kullanicilar|loglar|roller|geribildirimler)))(/|$))#';
    foreach (Router::all() as $routes) {
        foreach ($routes as $r) {
            if ($M::sectionOf($r['path']) === null && !preg_match($open, $r['path'])) {
                $errors[] = "{$r['path']} hiçbir telefon bölümünde değil: MobileAccess::SECTIONS'a ekleyin.";
            }
        }
    }
    foreach (array_keys(PermissionCatalog::EFFECTIVE) as $slug) {
        if ($M::sectionOfPermission($slug) === null && !preg_match('/^(users|roles)_/', $slug)) {
            $errors[] = "{$slug} yetkisinin telefon bölümü yok (MobileAccess::SECTIONS).";
        }
    }
    $eq('yetki', [$M::sectionOfPermission('finance_cash_close'), $M::sectionOfPermission('on_kayit_read'), $M::sectionOfPermission('students_read')], ['finans', 'on_kayit', 'ogrenciler']);

    // 4. Cihaz + ayar birlikte
    $keep = [$_SESSION ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null, $_COOKIE, $_POST];
    $pc   = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0 Safari/537.36';
    $tel  = 'Mozilla/5.0 (Linux; Android 14; SM-S911B) Chrome/120.0 Mobile Safari/537.36';
    $case = static function (string $set, string $ua, bool $cookie = false, bool $desktop = true, bool $imp = false, string $role = 'muhasebe') use ($M): array {
        $_SESSION = ['auth' => ['id' => 9, 'role_name' => $role, 'mobile_access' => $set], 'bt_pin' => ['uid' => 9, 'desktop' => $desktop]];
        if ($imp) $_SESSION['impersonator'] = ['id' => 1];
        $_SERVER['HTTP_USER_AGENT'] = $ua;
        $_COOKIE = $cookie ? ['bt_dokunmatik' => '1'] : [];
        return [$M::blocksSession(), $M::closesPath('/panel/kasa'), $M::closesPermission('finance_read'), $M::closesPath('/panel/yoklama')];
    };
    $no = [false, false, false, false];
    $eq('kısıtlı + bilgisayar', $case('kisitli:finans', $pc), $no);
    $eq('kısıtlı + telefon', $case('kisitli:finans', $tel), [false, true, true, false]);
    $eq('kısıtlı + masaüstü sitesi (girişte dokunmatik)', $case('kisitli:finans', $pc, false, false), [false, true, true, false]);
    $eq('kısıtlı + iPad çerezi', $case('kisitli:finans', $pc, true), [false, true, true, false]);
    $eq('kapalı + bilgisayar', $case('kapali', $pc), $no);
    $eq('kapalı + telefon', $case('kapali', $tel), [true, false, false, false]);
    $eq('gözüyle gör etkilenmez', $case('kapali', $tel, false, true, true), $no);
    $eq('Süper Admin etkilenmez', $case('kapali', $tel, false, true, false, 'admin'), $no);
    $_POST = ['bt_touch' => '1'];
    $_SERVER['HTTP_USER_AGENT'] = $pc;
    $eq('giriş: dokunmatik', $M::blocksLogin(['mobile_access' => 'kapali', 'role_name' => 'ogretmen']), true);
    $eq('giriş: admin', $M::blocksLogin(['mobile_access' => 'kapali', 'role_name' => 'admin']), false);
    $_POST = ['bt_touch' => '0'];
    $eq('giriş: bilgisayar', $M::blocksLogin(['mobile_access' => 'kapali', 'role_name' => 'ogretmen']), false);
    $eq('giriş: kolon yok', $M::blocksLogin(['role_name' => 'ogretmen']), false);
    if ($keep[0] === null) unset($_SESSION); else $_SESSION = $keep[0];
    if ($keep[1] === null) unset($_SERVER['HTTP_USER_AGENT']); else $_SERVER['HTTP_USER_AGENT'] = $keep[1];
    [, , $_COOKIE, $_POST] = $keep;

    // 5. Bağlantılar
    $auth = $src('core/Auth.php');
    if (!(strpos($auth, 'MobileAccess::blocksLogin($user)') < strpos($auth, "\$_SESSION['auth'] = self::buildSessionAuth(\$db, \$user);"))) $errors[] = 'Kapalı hesap denetimi oturum açılmadan önce yapılmalı.';
    foreach (["', u.mobile_access'", "'mobile_access'        =>", 'MobileAccess::closesPermission($permission)'] as $n) {
        if (!str_contains($auth, $n)) $errors[] = "Auth.php eksik: {$n}";
    }
    $mw = $src('middleware/AuthMiddleware.php');
    if (!str_contains($mw, 'MobileAccess::guard()') || strpos($mw, 'MobileAccess::guard()') > strpos($mw, 'PinLock::guard()')) $errors[] = 'AuthMiddleware telefon denetimini PIN\'den önce yapmalı.';
    if (!str_contains($src('app/panel/controllers/SuperAdminController.php'), "'mobile_access'          => MobileAccess::apply(")) $errors[] = 'mobile_access migrasyon kartı bağlı olmalı.';
    if (!str_contains($src('config/navigation.php'), "MobileAccess::closesPath((string) \$item['url'])")) $errors[] = 'Menü telefonda kapalı bölümü göstermemeli.';
    if (!str_contains($src('app/panel/controllers/AuthController.php'), "'mobile_blocked'")) $errors[] = 'Giriş ekranı kapalı hesap mesajını göstermeli.';
    foreach (['name="mobile_mode"', 'name="mobile_closed[]"'] as $n) {
        if (!str_contains($src('app/panel/views/admin/user_form.php'), $n)) $errors[] = "Kullanıcı formunda eksik: {$n}";
    }

    return ['errors' => $errors, 'note' => 'saklama, form, adres/yetki → bölüm (tüm rotalar), cihaz ayrımı, giriş, menü ve migrasyon kartı'];
});

// =========================================================================
// 99. BURSLULUK OTOMATİK SMS (VELİ + ÖĞRENCİ + SEANS, DÜZENLENEBİLİR ŞABLONLAR)
// =========================================================================
$runSection(99, 'Bursluluk: Başvuru & Seans Değişikliği Otomatik SMS (Veli + Öğrenci)', function (): array {
    require_once APP_ROOT . '/core/BurslulukSms.php';
    $errors = [];
    $src    = static fn (string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);
    $eq     = static function (string $label, $got, $want) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = "{$label}: beklenen=" . json_encode($want, JSON_UNESCAPED_UNICODE)
                . ' gelen=' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };

    // 1. Kısa seans ve giriş kartı linki (tüm biçimler)
    $eq('tarihli seans kısaltma', BurslulukSms::shortSession('20 Şubat 2027 Cumartesi — 10:00 (1. Seans)'), '20 Şub Cmt 10:00');
    $eq('tarihli kısa tire', BurslulukSms::shortSession('18 Nisan 2026 Pazar - 14:00 (4. Seans)'), '18 Nis Paz 14:00');
    $eq('günlü seans kısaltma', BurslulukSms::shortSession('1. Gün — Cumartesi 14:00 (2. Seans)'), 'Cumartesi 14:00');
    $eq('özel ek seans', BurslulukSms::shortSession('2. Gün — Salı 16:30 (Ek Seans)'), 'Salı 16:30');
    $eq('boş seans', BurslulukSms::shortSession('   '), '');
    $eq('çok uzun özel seans kesilir', mb_strlen(BurslulukSms::shortSession(str_repeat('Özel Sınav ', 10)), 'UTF-8') <= 36, true);
    $eq('kart linki (localhost)', BurslulukSms::cardLink('btb-26-a1b2c3', 'localhost:8080'), 'bilgetercih.com/bursluluk?kod=BTB-26-A1B2C3');
    $eq('kart linki (127.0.0.1)', BurslulukSms::cardLink('BTB-26-A1B2C3', '127.0.0.1:8000'), 'bilgetercih.com/bursluluk?kod=BTB-26-A1B2C3');
    $eq('kart linki (www + port)', BurslulukSms::cardLink('BTB-26-A1B2C3', 'www.bilgetercih.com:443'), 'bilgetercih.com/bursluluk?kod=BTB-26-A1B2C3');
    $eq('kart linki (alt klasör)', BurslulukSms::cardLink('BTB-26-A1B2C3', 'bilgetercih.com', '/alt'), 'bilgetercih.com/alt/bursluluk?kod=BTB-26-A1B2C3');

    // 2. Varsayılan şablonlar 1 SMS (<=155 kar) ve giriş kartı linki içerir
    $sampleApp = [
        'application_no'  => 'BTB-26-A1B2C3',
        'ad_soyad'        => 'ALİ YILMAZ',
        'veli_ad_soyad'   => 'AYŞE YILMAZ',
        'ogrenci_telefon' => '5321112233',
        'veli_telefon'    => '5334445566',
        'seans'           => '20 Şubat 2027 Cumartesi — 10:00 (1. Seans)',
        'sinif'           => '10.SINIF',
    ];
    foreach ([
        'veli'    => BurslulukSms::DEFAULT_VELI_TPL,
        'ogrenci' => BurslulukSms::DEFAULT_OGRENCI_TPL,
        'seans'   => BurslulukSms::DEFAULT_SEANS_TPL,
    ] as $kind => $tpl) {
        $msg   = BurslulukSms::render($tpl, $sampleApp, 'bilgetercih.com');
        $parts = BurslulukSms::smsParts($msg);
        if (!str_contains($msg, 'bilgetercih.com/bursluluk?kod=BTB-26-A1B2C3')) {
            $errors[] = "Varsayılan {$kind} şablonu giriş kartı linkini içermeli: {$msg}";
        }
        if ($parts['parts'] !== 1) {
            $errors[] = "Varsayılan {$kind} şablonu standart örnekte 1 SMS olmalı ({$parts['length']} kar / {$parts['parts']} SMS): {$msg}";
        }
    }
    $eq('ASCII 160 sınırında 1 SMS', BurslulukSms::smsParts(str_repeat('A', 160))['parts'], 1);
    $eq('ASCII 161 sınırında 2 SMS', BurslulukSms::smsParts(str_repeat('A', 161))['parts'], 2);
    $eq('Türkçe 155 sınırında 1 SMS', BurslulukSms::smsParts('Ş' . str_repeat('A', 154))['parts'], 1);
    $eq('Türkçe 156 sınırında 2 SMS', BurslulukSms::smsParts('Ş' . str_repeat('A', 155))['parts'], 2);

    // 3. Alıcı kurgusu matrisi (tüm telefon formatları + aç/kapa kombinasyonları)
    $defaults = BurslulukSms::defaults();
    $both     = BurslulukSms::buildRecipients($sampleApp, $defaults, 'apply', 'bilgetercih.com');
    $eq('farklı tel → 2 alıcı', array_column($both, 'role'), ['veli', 'ogrenci']);
    $eq('farklı tel numaraları', array_column($both, 'phone'), ['5334445566', '5321112233']);

    foreach (['0533 444 55 66', '+90 533 444 5566', '905334445566', '5334445566'] as $fmtPhone) {
        $dedup = BurslulukSms::buildRecipients(array_merge($sampleApp, ['ogrenci_telefon' => $fmtPhone]), $defaults, 'apply', 'bilgetercih.com');
        $eq("aynı tel ({$fmtPhone}) → tek (veli)", array_column($dedup, 'role'), ['veli']);
    }

    // Veli kapalı, öğrenci açık ve aynı numara → öğrenciye gitmeli
    $sameStudentOnly = BurslulukSms::buildRecipients(
        array_merge($sampleApp, ['ogrenci_telefon' => '0533 444 55 66']),
        array_merge($defaults, ['sms_veli_enabled' => '0', 'sms_ogrenci_enabled' => '1']),
        'apply',
        'bilgetercih.com'
    );
    $eq('veli kapalı + aynı tel → öğrenciye gider', array_column($sameStudentOnly, 'role'), ['ogrenci']);

    $onlyVeli = BurslulukSms::buildRecipients($sampleApp, array_merge($defaults, ['sms_ogrenci_enabled' => '0']), 'apply', 'bilgetercih.com');
    $eq('sadece veli açık', array_column($onlyVeli, 'role'), ['veli']);

    $noneApply = BurslulukSms::buildRecipients($sampleApp, array_merge($defaults, ['sms_veli_enabled' => '0', 'sms_ogrenci_enabled' => '0']), 'apply', 'bilgetercih.com');
    $eq('ikisi de kapalı → başvuru boş', count($noneApply), 0);

    $noneSeans = BurslulukSms::buildRecipients($sampleApp, array_merge($defaults, ['sms_veli_enabled' => '0', 'sms_ogrenci_enabled' => '0', 'sms_seans_enabled' => '1']), 'change_session', 'bilgetercih.com');
    $eq('ikisi de kapalı → seans boş', count($noneSeans), 0);

    $seansOff = BurslulukSms::buildRecipients($sampleApp, array_merge($defaults, ['sms_seans_enabled' => '0']), 'change_session', 'bilgetercih.com');
    $eq('seans SMS kapalı → boş', count($seansOff), 0);

    $seansOn = BurslulukSms::buildRecipients($sampleApp, $defaults, 'change_session', 'bilgetercih.com');
    $eq('seans SMS açık → 2 alıcı', array_column($seansOn, 'role'), ['veli', 'ogrenci']);

    $seansSame = BurslulukSms::buildRecipients(array_merge($sampleApp, ['ogrenci_telefon' => '5334445566']), $defaults, 'change_session', 'bilgetercih.com');
    $eq('seans SMS aynı tel → tek alıcı', array_column($seansSame, 'role'), ['veli']);

    $badVeliPhone = BurslulukSms::buildRecipients(array_merge($sampleApp, ['veli_telefon' => '123']), $defaults, 'apply', 'bilgetercih.com');
    $eq('bozuk veli tel → öğrenciye gider', array_column($badVeliPhone, 'role'), ['ogrenci']);

    // 4. Ayar okuma/kaydetme + günlük spam limiti + zaman penceresi + kısmi hata + eksik tablo (SQLite)
    $db = new PDO('sqlite::memory:');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('CREATE TABLE system_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)');

    // Ayar satırı ve sms_logs tablosu henüz yokken bile varsayılanlarla çalışır
    $freshSettings = BurslulukSms::loadSettings($db);
    $eq('temiz DB varsayılanları', [$freshSettings['sms_veli_enabled'], $freshSettings['sms_ogrenci_enabled'], $freshSettings['sms_seans_enabled']], ['1', '1', '1']);
    $eq('sms_logs yokken limit false', BurslulukSms::isDailyLimitReached($db, '5334445566'), false);

    $db->exec('CREATE TABLE sms_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, phone TEXT, message TEXT, status TEXT, created_at TEXT)');

    $saved = BurslulukSms::settingsForSave([
        'bursluluk_sms_veli_enabled'    => '1',
        'bursluluk_sms_ogrenci_enabled' => '1',
        'bursluluk_sms_seans_enabled'   => '1',
        'bursluluk_sms_veli_tpl'        => "Özel veli:\r\n{ogrenci} ({sinif}) {kod} {link}",
        'bursluluk_sms_ogrenci_tpl'     => '   ', // boş → varsayılana düşmeli
        'bursluluk_sms_seans_tpl'       => str_repeat('X', 600), // 500 kar sınırı
    ]);
    $ins = $db->prepare('INSERT OR REPLACE INTO system_settings (setting_key, setting_value) VALUES (?, ?)');
    foreach ($saved as $k => $tuple) {
        $ins->execute([$k, $tuple[0]]);
    }
    $loaded = BurslulukSms::loadSettings($db);
    $eq('özel veli şablonu tek satır', $loaded['sms_veli_tpl'], 'Özel veli: {ogrenci} ({sinif}) {kod} {link}');
    $eq('boş öğrenci şablonu varsayılana döndü', $loaded['sms_ogrenci_tpl'], BurslulukSms::DEFAULT_OGRENCI_TPL);
    $eq('600 kar şablon 500 ile kesildi', mb_strlen($loaded['sms_seans_tpl'], 'UTF-8'), BurslulukSms::MAX_TEMPLATE_LEN);

    // 24 saatten eski + failed + devamsızlık SMS'leri limiti DOLDURMAZ
    $logIns = $db->prepare('INSERT INTO sms_logs (phone, message, status, created_at) VALUES (?, ?, ?, ?)');
    $nowStr = date('Y-m-d H:i:s');
    $oldStr = date('Y-m-d H:i:s', time() - 90000);
    for ($i = 0; $i < 5; $i++) {
        $logIns->execute(['05321112233', 'Bilge Tercih Bursluluk ?kod=BTB-26-OLD00' . $i, 'sent', $oldStr]);
        $logIns->execute(['05321112233', 'Bilge Tercih Bursluluk ?kod=BTB-26-ERR00' . $i, 'failed', $nowStr]);
        $logIns->execute(['05321112233', 'Sayın Veli, ALİ derse katılmamıştır.', 'sent', $nowStr]);
    }
    $eq('eski/failed/başka SMS limiti doldurmaz', BurslulukSms::isDailyLimitReached($db, '5321112233'), false);

    // Son 24 saatte 3 başarılı bursluluk SMS'i (biri yalnız BTB- kodlu özel şablon) → limiti DOLDURUR
    $logIns->execute(['05334445566', 'Bilge Tercih Bursluluk ?kod=BTB-26-000001', 'sent', $nowStr]);
    $logIns->execute(['5334445566', 'Sınav kaydınız tamam, kodunuz: BTB-26-000002', 'sent', $nowStr]);
    $logIns->execute(['05334445566', 'Bilge Tercih Bursluluk başvurunuz alındı.', 'sent', $nowStr]);
    $eq('limit dolan numara', BurslulukSms::isDailyLimitReached($db, '5334445566'), true);

    $sentLog = [];
    $res = BurslulukSms::sendForApplication($db, $sampleApp, static function (string $phone, string $msg) use (&$sentLog): array {
        $sentLog[] = [$phone, $msg];
        return ['success' => true, 'message' => 'ok'];
    }, 'bilgetercih.com');
    $eq('limit sonrası gönderim', [$res['sent'], $res['skipped']], [1, 1]);
    $eq('sadece öğrenciye gitti', $sentLog[0][0] ?? '', '5321112233');

    // Kısmi hata: ilk alıcı başarısız olsa bile ikinci alıcı yine gönderilir
    $db->exec('DELETE FROM sms_logs');
    $callCount = 0;
    $partial = BurslulukSms::sendForApplication($db, $sampleApp, static function (string $phone, string $msg) use (&$callCount): array {
        $callCount++;
        return $callCount === 1
            ? ['success' => false, 'message' => 'Geçici hata']
            : ['success' => true, 'message' => 'ok'];
    }, 'bilgetercih.com');
    $eq('kısmi hata ikinciyi kesmez', [$partial['sent'], $partial['failed']], [1, 1]);

    // Seans değişikliği gönderimi
    $seansLog = [];
    $seansRes = BurslulukSms::sendForSessionChange($db, $sampleApp, static function (string $phone, string $msg) use (&$seansLog): array {
        $seansLog[] = [$phone, $msg];
        return ['success' => true, 'message' => 'ok'];
    }, 'bilgetercih.com');
    $eq('seans değişikliği 2 SMS', $seansRes['sent'], 2);

    // Gönderici istisna fırlatsa bile başvuru akışı kırılmaz
    $errRes = BurslulukSms::sendForApplication($db, $sampleApp, static function (): array {
        throw new RuntimeException('API timeout');
    }, 'bilgetercih.com');
    $eq('istisna yutulur', $errRes['reason'], 'exception');

    // 5. Bağlantılar (mükerrer TC / aynı seans dallarında SMS çağrılmaz; TC kilidinden sonra çağrılır)
    $hc = $src('app/controllers/HomeController.php');
    $eq('sendForApplication sayısı = 1', substr_count($hc, 'BurslulukSms::sendForApplication('), 1);
    $eq('sendForSessionChange sayısı = 1', substr_count($hc, 'BurslulukSms::sendForSessionChange('), 1);
    $applyPos = strpos($hc, '$created = $model->createApplication(');
    $relPos   = $applyPos !== false ? strpos($hc, '$model->releaseTcLock(', $applyPos) : false;
    $smsPos   = strpos($hc, 'BurslulukSms::sendForApplication(');
    if ($applyPos === false || $relPos === false || $smsPos === false || $smsPos < $relPos) {
        $errors[] = 'Otomatik SMS, yeni başvuru oluşturulduktan ve TC kilidi bırakıldıktan sonra gönderilmeli.';
    }
    $bc = $src('app/panel/controllers/BurslulukController.php');
    foreach (['BurslulukSms::loadSettings(', 'BurslulukSms::settingsForSave('] as $needle) {
        if (!str_contains($bc, $needle)) {
            $errors[] = "BurslulukController.php eksik: {$needle}";
        }
    }
    $view = $src('app/panel/views/bursluluk/applications.php');
    foreach ([
        'name="bursluluk_sms_veli_enabled"',
        'name="bursluluk_sms_ogrenci_enabled"',
        'name="bursluluk_sms_seans_enabled"',
        'name="bursluluk_sms_veli_tpl"',
        'name="bursluluk_sms_ogrenci_tpl"',
        'name="bursluluk_sms_seans_tpl"',
        'btbSmsUpdatePreview',
    ] as $needle) {
        if (!str_contains($view, $needle)) {
            $errors[] = "bursluluk/applications.php eksik: {$needle}";
        }
    }
    if (!str_contains($src('core/TrUpper.php'), "'/panel/bursluluk/basvurular/ayarlar'")) {
        $errors[] = 'TrUpper::SKIP_PATHS içinde /panel/bursluluk/basvurular/ayarlar olmalı (SMS şablonları büyütülmez).';
    }

    return ['errors' => $errors, 'note' => 'kısa seans/link, 1 SMS uzunluğu, tüm telefon/aç-kapa/seans matrisi, 24 saat limiti, kısmi hata, izolasyon ve panel şablon düzenleyici'];
});

// =========================================================================
// 100. BURSLULUK AKTİF BAŞVURU AYRIMI (ONLINE BAŞVURU / KURUM ÖĞRENCİSİ)
// =========================================================================
$runSection(100, 'Bursluluk: Aktif Başvuru Kartında Online Başvuru & Kurum Öğrencisi Ayrımı', function (): array {
    $errors = [];
    $src    = static fn (string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);
    $eq     = static function (string $label, $got, $want) use (&$errors): void {
        if ($got !== $want) {
            $errors[] = "{$label}: beklenen=" . json_encode($want, JSON_UNESCAPED_UNICODE)
                . ' gelen=' . json_encode($got, JSON_UNESCAPED_UNICODE);
        }
    };

    // 1. SQLite üzerinde COALESCE(is_internal, 0) ile sayım tutarlılığı
    $db = new PDO('sqlite::memory:');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('CREATE TABLE bursluluk_applications (id INTEGER PRIMARY KEY AUTOINCREMENT, status TEXT, is_internal INTEGER)');
    $ins = $db->prepare('INSERT INTO bursluluk_applications (status, is_internal) VALUES (?, ?)');
    foreach ([
        ['onaylandi', 0],
        ['yeni', 0],
        ['sinava_girdi', null],  // eski/NULL kayıt → online başvuru sayılır
        ['iptal', 0],            // iptal sayılmaz
        ['onaylandi', 1],
        ['sinava_girdi', 1],
        ['iptal', 1],            // iptal kurum öğrencisi sayılmaz
    ] as [$st, $int]) {
        $ins->execute([$st, $int]);
    }
    $row = $db->query("
        SELECT
            SUM(CASE WHEN status <> 'iptal' THEN 1 ELSE 0 END) AS aktif,
            SUM(CASE WHEN status <> 'iptal' AND COALESCE(is_internal, 0) = 0 THEN 1 ELSE 0 END) AS external_aktif,
            SUM(CASE WHEN status <> 'iptal' AND COALESCE(is_internal, 0) = 1 THEN 1 ELSE 0 END) AS internal_aktif
        FROM bursluluk_applications
    ")->fetch(PDO::FETCH_ASSOC);

    $aktif = (int) ($row['aktif'] ?? 0);
    $ext   = (int) ($row['external_aktif'] ?? 0);
    $intC  = (int) ($row['internal_aktif'] ?? 0);
    $eq('aktif toplam', $aktif, 5);
    $eq('online başvuru (external)', $ext, 3);
    $eq('kurum öğrencisi (internal)', $intC, 2);
    $eq('parçalar toplama eşit', $ext + $intC, $aktif);

    // 2. Controller ve görünüm bağlantıları
    $bc = $src('app/panel/controllers/BurslulukController.php');
    foreach ([
        "SchemaCache::columnExists(\$mainDb, 'bursluluk_applications', 'is_internal')",
        'AS external_aktif',
        'AS internal_aktif',
        "'external_aktif' =>",
        "'internal_aktif' =>",
    ] as $needle) {
        if (!str_contains($bc, $needle)) {
            $errors[] = "BurslulukController.php eksik: {$needle}";
        }
    }

    $view = $src('app/panel/views/bursluluk/applications.php');
    foreach (['Online Başvuru:', 'Kurum Öğrencisi:', "stats['external_aktif']", "stats['internal_aktif']"] as $needle) {
        if (!str_contains($view, $needle)) {
            $errors[] = "bursluluk/applications.php eksik: {$needle}";
        }
    }

    return ['errors' => $errors, 'note' => 'iptal hariç online/kurum ayrımı, NULL güvenli sayım, SchemaCache uyumu ve kart görünümü'];
});

// =========================================================================
// 101. ANASAYFA BURSLULUK AÇILIŞ AFİŞİ POPUP & ANİMASYONLU BAŞVUR BUTONU
// =========================================================================
$runSection(101, 'Bursluluk: Anasayfa Açılış Afişi Popup & Animasyonlu Başvur Butonu', function (): array {
    $errors = [];
    $src    = static fn (string $rel): string => (string) file_get_contents(APP_ROOT . '/' . $rel);

    // 1. Afiş görseli mevcut ve geçerli PNG (724x1024)
    $poster = APP_ROOT . '/assets/bursluluk/afis-2027.png';
    if (!is_file($poster)) {
        $errors[] = 'assets/bursluluk/afis-2027.png bulunamadı.';
    } else {
        $info = @getimagesize($poster);
        if (!$info || $info[0] !== 724 || $info[1] !== 1024 || ($info['mime'] ?? '') !== 'image/png') {
            $errors[] = 'afis-2027.png beklenen 724x1024 PNG biçiminde değil.';
        }
    }

    // 2. HomeController::index() bursPopup bağlantısı (can_apply)
    $hc = $src('app/controllers/HomeController.php');
    foreach (["'bursPopup'", "'assets/bursluluk/afis-2027.png'", "bSettings['can_apply']"] as $needle) {
        if (!str_contains($hc, $needle)) {
            $errors[] = "HomeController.php eksik: {$needle}";
        }
    }

    // 3. app/views/home.php açık ve kapalı render kontrolü
    $home = $src('app/views/home.php');
    foreach (['id="btbAfisModal"', 'btbAfisPulse', 'btb-afis-cta', 'id="btbAfisClose"', 'HEMEN BAŞVUR', 'prefers-reduced-motion'] as $needle) {
        if (!str_contains($home, $needle)) {
            $errors[] = "app/views/home.php eksik: {$needle}";
        }
    }

    $renderHome = static function (bool $enabled): string {
        $data = [
            'students'     => [],
            'testimonials' => [],
            'bursPopup'    => ['enabled' => $enabled, 'poster' => 'assets/bursluluk/afis-2027.png'],
        ];
        ob_start();
        require APP_ROOT . '/app/views/home.php';
        return (string) ob_get_clean();
    };
    $htmlOn  = $renderHome(true);
    $htmlOff = $renderHome(false);
    if (!str_contains($htmlOn, 'id="btbAfisModal"') || !str_contains($htmlOn, '/bursluluk')) {
        $errors[] = 'bursPopup.enabled=true iken açılış afişi ve /bursluluk bağlantısı üretilmeli.';
    }
    if (str_contains($htmlOff, 'id="btbAfisModal"')) {
        $errors[] = 'bursPopup.enabled=false iken (başvurular kapalı/süresi dolmuş) açılış afişi gösterilmemeli.';
    }

    return ['errors' => $errors, 'note' => '724x1024 afiş PNG, can_apply otomatik aç/kapa, pulse/shine buton ve mobil/PC responsive modal'];
});

// =========================================================================
// ÖZET
// =========================================================================
echo "\nTOPLAM: {$passed} geçti, {$failed} başarısız (APP_VERSION=" . APP_VERSION . ")\n";

exit($failed > 0 ? 1 : 0);

