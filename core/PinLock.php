<?php
require_once __DIR__ . '/SchemaCache.php';
/**
 * PinLock — Masaüstü PIN Kilidi (v20)
 *
 * Kurallar:
 *  - Yalnızca personel (öğrenci/veli portalları hariç) ve yalnızca masaüstü cihazlar.
 *    Telefon/tablet kendi ekran kilidine sahip olduğu için uygulanmaz.
 *  - Cihaz sınıfı şifreyle girişte bir kez belirlenir ve oturumda saklanır:
 *    tarayıcı kimliği (User-Agent) mobil ise veya giriş formu dokunmatik ekran bildirirse "mobil".
 *    "Beni hatırla" çereziyle açılan oturumda yalnızca User-Agent kullanılır ve oturum kilitli başlar.
 *  - 5 dk boşta kalınca (istemci) tüm panel kilitlenir; sunucu 6 dk'da kendisi de kilitler.
 *  - Finans ekranları aynı PIN ile korunur: kilit açıldıktan / PIN girildikten sonra
 *    bir sonraki kilide kadar geçerlidir.
 *  - Öğrenci kartının Finans / Sözleşme sayfaları (v117, kullanıcı kararı): her öğrenci için oturumda
 *    bir kez ayrıca PIN sorulur (`fin_st`); başka öğrenciye geçince yeniden sorulur.
 *  - PIN 4-6 hane, users.pin_hash içinde password_hash ile saklanır.
 *  - 5 hatalı PIN → oturum kapanır. PIN unutulursa sıfırlanır, şifreyle girişte yenisi belirlenir.
 *  - Migrasyon (`security_login_pin`) çalışmadıysa hiçbir şey yapmaz (eski davranış).
 */
class PinLock
{
    public const CLIENT_IDLE_SECONDS = 300;
    public const SERVER_IDLE_SECONDS = 360;

    /** Sistem Ayarları › Güvenlik › PIN kilidi süresi (v32, dakika); yoksa sabit. */
    public static function clientIdleSeconds(): int
    {
        if (!class_exists('SystemSettings')) {
            return self::CLIENT_IDLE_SECONDS;
        }
        return SystemSettings::int('security_pin_idle_minutes', (int) (self::CLIENT_IDLE_SECONDS / 60)) * 60;
    }

    /** Sunucu kilidi istemciden 1 dk sonra düşer (sekme kapalı/uyuyorsa). */
    public static function serverIdleSeconds(): int
    {
        return self::clientIdleSeconds() + (self::SERVER_IDLE_SECONDS - self::CLIENT_IDLE_SECONDS);
    }
    public const MAX_FAILS           = 5;

    private const KEY = 'bt_pin';

    private const OPEN_PATHS = [
        '/panel/cikis',
        '/panel/impersonate/cikis',
        '/panel/yetkisiz',
        '/panel/sifre-degistir',
        '/panel/kilit',
        '/panel/kilit/ac',
        '/panel/kilit/kilitle',
        '/panel/kilit/nabiz',
        '/panel/kilit/unuttum',
        '/panel/pin-belirle',
    ];

    private const FINANCE_PATTERN = '#^/panel/(sozlesmeler|sozlesme|taksitler|taksit|odeme|makbuz|giderler|gider|maaslar|maas|raporlar|finans|kasa|ogrenci/\d+/(finans|sozlesme)|kurucu/gelir-gider|admin/gider-kategori(leri)?)(/|$)#';

    private static ?bool $schemaReady = null;

    // ----------------------------------------------------------------
    // Saf yardımcılar (test edilebilir)
    // ----------------------------------------------------------------

    /**
     * Bu oturum masaüstünden mi açıldı? (girişte kaydedilen cihaz bilgisi; yoksa tarayıcı kimliği)
     * PIN migrasyonundan bağımsızdır; yedek indirme penceresi (v67) kullanır.
     */
    public static function isDesktopSession(): bool
    {
        $st = self::state();
        if ($st !== null && array_key_exists('desktop', $st)) {
            return !empty($st['desktop']);
        }
        return !self::isMobileUserAgent((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    }

    /** Tarayıcı kimliği telefon/tablet mi? */
    public static function isMobileUserAgent(string $ua): bool
    {
        return (bool) preg_match('/Mobi|Android|iPhone|iPad|iPod|Windows Phone|webOS|BlackBerry|Opera Mini|IEMobile|Silk|Kindle/i', $ua);
    }

    /** Masaüstü mü? (mobil UA değil ve form dokunmatik ekran bildirmedi) */
    public static function isDesktop(string $ua, bool $touchReported): bool
    {
        return !$touchReported && !self::isMobileUserAgent($ua);
    }

    /** PIN biçimi: yalnızca rakam, 4-6 hane. */
    public static function isValidPinFormat(string $pin): bool
    {
        return (bool) preg_match('/^\d{4,6}$/', $pin);
    }

    /** Çok basit PIN'ler (1111, 1234, 4321 ...) reddedilir. */
    public static function isWeakPin(string $pin): bool
    {
        if (preg_match('/^(\d)\1+$/', $pin)) {
            return true;
        }
        return str_contains('0123456789', $pin) || str_contains('9876543210', $pin);
    }

    public static function isFinancePath(string $path): bool
    {
        return (bool) preg_match(self::FINANCE_PATTERN, $path);
    }

    /** Öğrenci kartının finans/sözleşme yoluysa öğrenci kimliği, değilse 0. */
    public static function financeStudentId(string $path): int
    {
        return preg_match('#^/panel/ogrenci/(\d+)/(?:finans|sozlesme)(?:[/?]|$)#', $path, $m) ? (int) $m[1] : 0;
    }

    /**
     * Bu istek için finans PIN'i sorulmalı mı? Öğrenci bazlı kural yalnız görüntülemede (GET) uygulanır:
     * formdan gelen kayıt (ör. Düzenle penceresindeki «Kaydı kapat») yönlendirilip kaybolmasın.
     */
    public static function financePinNeeded(string $path, bool $isGet): bool
    {
        if (!self::isFinancePath($path)) {
            return false;
        }
        $sid = self::financeStudentId($path);
        return !self::financeUnlocked() || ($isGet && $sid > 0 && empty(self::state()['fin_st'][$sid]));
    }

    /** PIN bu öğrenci için girildi. */
    public static function allowStudent(int $studentId): void
    {
        if ($studentId > 0 && isset($_SESSION[self::KEY])) {
            $_SESSION[self::KEY]['fin_st'][$studentId] = true;
        }
    }

    public static function isOpenPath(string $path): bool
    {
        return in_array($path, self::OPEN_PATHS, true);
    }

    /** Portal personel mi? (öğrenci/veli değil) */
    public static function isStaffPortal(string $portal): bool
    {
        return !in_array($portal, [Portal::OGRENCI, Portal::VELI], true);
    }

    // ----------------------------------------------------------------
    // Giriş kancaları (Auth)
    // ----------------------------------------------------------------

    public static function onPasswordLogin(array $user): void
    {
        $ua    = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $touch = (string) ($_POST['bt_touch'] ?? '0') === '1';
        $_SESSION[self::KEY] = [
            'uid'     => (int) ($user['id'] ?? 0),
            'desktop' => self::isDesktop($ua, $touch),
            'locked'  => false,
            'last'    => time(),
            'fin_ok'  => false,
            'failed'  => 0,
        ];
    }

    public static function onCookieLogin(array $user): void
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $_SESSION[self::KEY] = [
            'uid'     => (int) ($user['id'] ?? 0),
            'desktop' => !self::isMobileUserAgent($ua),
            'locked'  => true, // kaydedilmiş oturum masaüstünde yeniden açılınca PIN sorulur
            'last'    => time(),
            'fin_ok'  => false,
            'failed'  => 0,
        ];
    }

    // ----------------------------------------------------------------
    // Durum
    // ----------------------------------------------------------------

    /** Bu istekte PIN kilidi uygulanıyor mu? */
    public static function applies(): bool
    {
        if (!Auth::check() || Auth::isImpersonating() || !self::schemaReady()) {
            return false;
        }
        if (!self::isStaffPortal(Auth::portal())) {
            return false;
        }
        $st = self::state();
        if ($st === null) {
            // v20 öncesinden kalan açık oturum: cihazı tarayıcı kimliğinden belirle
            $_SESSION[self::KEY] = [
                'uid'     => (int) Auth::id(),
                'desktop' => !self::isMobileUserAgent((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')),
                'locked'  => false,
                'last'    => time(),
                'fin_ok'  => false,
                'failed'  => 0,
            ];
            $st = $_SESSION[self::KEY];
        }
        return !empty($st['desktop']);
    }

    public static function hasPin(): bool
    {
        $st = self::state();
        if ($st === null) {
            return false;
        }
        if (!array_key_exists('has_pin', $st)) {
            try {
                $q = Database::getInstance()->getConnection()
                    ->prepare("SELECT pin_hash IS NOT NULL AND pin_hash <> '' FROM users WHERE id = ?");
                $q->execute([(int) Auth::id()]);
                $_SESSION[self::KEY]['has_pin'] = (bool) $q->fetchColumn();
            } catch (\Throwable $e) {
                $_SESSION[self::KEY]['has_pin'] = false;
            }
        }
        return !empty($_SESSION[self::KEY]['has_pin']);
    }

    public static function isLocked(): bool
    {
        $st = self::state();
        if ($st === null) {
            return false;
        }
        if (!empty($st['locked'])) {
            return true;
        }
        if (time() - (int) ($st['last'] ?? 0) > self::serverIdleSeconds()) {
            $_SESSION[self::KEY]['locked'] = true;
            return true;
        }
        return false;
    }

    public static function financeUnlocked(): bool
    {
        return !empty(self::state()['fin_ok']);
    }

    public static function touch(): void
    {
        if (isset($_SESSION[self::KEY]) && empty($_SESSION[self::KEY]['locked'])) {
            $_SESSION[self::KEY]['last'] = time();
        }
    }

    public static function lock(): void
    {
        if (isset($_SESSION[self::KEY])) {
            $_SESSION[self::KEY]['locked'] = true;
            $_SESSION[self::KEY]['fin_ok'] = false;
        }
    }

    /** Hatalı PIN/şifre denemesini sayar (kilit ekranı ve profil formu ortak sınır). */
    public static function registerFailure(): int
    {
        if (!isset($_SESSION[self::KEY]) || !is_array($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = ['uid' => (int) Auth::id(), 'desktop' => false, 'locked' => false,
                                    'last' => time(), 'fin_ok' => false, 'failed' => 0];
        }
        $_SESSION[self::KEY]['failed'] = (int) ($_SESSION[self::KEY]['failed'] ?? 0) + 1;
        AuditService::log('PIN_FAILED', 'auth', 'user', (int) Auth::id());
        return $_SESSION[self::KEY]['failed'];
    }

    public static function failedCount(): int
    {
        return (int) (self::state()['failed'] ?? 0);
    }

    // ----------------------------------------------------------------
    // PIN doğrulama / kaydetme
    // ----------------------------------------------------------------

    /**
     * @return 'ok'|'wrong'|'too_many'
     */
    public static function verify(string $pin): string
    {
        $hash = null;
        try {
            $q = Database::getInstance()->getConnection()->prepare("SELECT pin_hash FROM users WHERE id = ?");
            $q->execute([(int) Auth::id()]);
            $hash = $q->fetchColumn() ?: null;
        } catch (\Throwable $e) {
            $hash = null;
        }

        if ($hash !== null && self::isValidPinFormat($pin) && password_verify($pin, (string) $hash)) {
            $_SESSION[self::KEY]['locked'] = false;
            $_SESSION[self::KEY]['fin_ok'] = true;
            $_SESSION[self::KEY]['failed'] = 0;
            $_SESSION[self::KEY]['last']   = time();
            return 'ok';
        }

        $_SESSION[self::KEY]['failed'] = self::failedCount() + 1;
        AuditService::log('PIN_FAILED', 'auth', 'user', (int) Auth::id());
        return $_SESSION[self::KEY]['failed'] >= self::MAX_FAILS ? 'too_many' : 'wrong';
    }

    /** Yeni PIN kaydeder ve oturumu açık hale getirir. */
    public static function save(int $userId, string $pin): bool
    {
        try {
            Database::getInstance()->getConnection()
                ->prepare("UPDATE users SET pin_hash = ?, pin_set_at = NOW() WHERE id = ?")
                ->execute([password_hash($pin, PASSWORD_DEFAULT), $userId]);
        } catch (\Throwable $e) {
            return false;
        }
        if (isset($_SESSION[self::KEY])) {
            $_SESSION[self::KEY]['has_pin'] = true;
            $_SESSION[self::KEY]['locked']  = false;
            $_SESSION[self::KEY]['fin_ok']  = true;
            $_SESSION[self::KEY]['failed']  = 0;
            $_SESSION[self::KEY]['last']    = time();
        }
        return true;
    }

    public static function clearPin(int $userId): void
    {
        try {
            Database::getInstance()->getConnection()
                ->prepare("UPDATE users SET pin_hash = NULL, pin_set_at = NULL WHERE id = ?")
                ->execute([$userId]);
        } catch (\Throwable $e) { /* devam */ }
    }

    // ----------------------------------------------------------------
    // Middleware kancası
    // ----------------------------------------------------------------

    /**
     * v52: Tarayıcının önceden yükleme isteği mi (Speculation Rules / prefetch)?
     * Öğrenci kartı sekmeleri fareyle üzerine gelince önceden hazırlanır; bu istekler
     * kullanıcı tıklamadan gelir, kilit/PIN durumunu ya da etkinlik zamanını değiştirmemeli.
     */
    public static function isSpeculative(): bool
    {
        $p = strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? ''));
        return $p !== '' && str_contains($p, 'prefetch');
    }

    /** Önceden yüklemeyi iptal ettir: yönlendirme yerine 503 (tarayıcı tıklamada normal ister). */
    public static function refuseSpeculative(): void
    {
        http_response_code(503);
        header('Cache-Control: no-store');
        exit;
    }

    /** AuthMiddleware'den çağrılır: kilit, PIN belirleme ve finans korumasını uygular. */
    public static function guard(): void
    {
        if (!self::applies()) {
            return;
        }

        $url    = trim((string) ($_GET['url'] ?? ''), '/');
        $path   = '/panel' . ($url !== '' ? '/' . $url : '');
        $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        $base   = defined('APP_BASE') ? APP_BASE : '';
        $isGet  = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';

        if (self::isOpenPath($path)) {
            return;
        }

        // 1) PIN henüz belirlenmemiş → belirleme ekranı
        if (!self::hasPin()) {
            if (self::isSpeculative()) {
                self::refuseSpeculative();
            }
            if ($isAjax) {
                self::jsonBlock(['pin_setup' => true, 'redirect' => $base . '/panel/pin-belirle', 'error' => 'Önce PIN belirlemelisiniz.']);
            }
            if ($isGet) {
                $_SESSION['pin_intended'] = $_SERVER['REQUEST_URI'] ?? '';
            }
            header('Location: ' . $base . '/panel/pin-belirle');
            exit;
        }

        // 2) Kilitli → kilit ekranı
        if (self::isLocked()) {
            if (self::isSpeculative()) {
                self::refuseSpeculative();
            }
            if ($isAjax) {
                self::jsonBlock(['locked' => true, 'redirect' => $base . '/panel/kilit', 'error' => 'Panel kilitli.']);
            }
            if ($isGet) {
                $_SESSION['pin_intended'] = $_SERVER['REQUEST_URI'] ?? '';
            }
            header('Location: ' . $base . '/panel/kilit');
            exit;
        }

        // 3) Finans ekranı → PIN bu kilit döneminde (öğrenci kartında: o öğrenci için) girilmiş olmalı
        if (self::financePinNeeded($path, $isGet)) {
            $sid  = self::financeStudentId($path);
            $lock = $base . '/panel/kilit?neden=finans' . ($sid > 0 ? '&ogrenci=' . $sid : '');
            if (self::isSpeculative()) {
                self::refuseSpeculative();
            }
            if ($isAjax) {
                self::jsonBlock(['pin_required' => 'finance', 'redirect' => $lock, 'error' => 'Finans ekranı için PIN gerekli.']);
            }
            if ($isGet) {
                $_SESSION['pin_intended'] = $_SERVER['REQUEST_URI'] ?? '';
            }
            header('Location: ' . $lock);
            exit;
        }

        // 4) Etkinlik: yalnızca sayfa yüklemeleri (bildirim yoklaması gibi AJAX istekleri sayılmaz)
        if (!$isAjax && !self::isSpeculative()) {
            self::touch();
        }
    }

    /** Ana şablonun kilit katmanını basıp basmayacağı. */
    public static function overlayActive(): bool
    {
        return self::applies() && self::hasPin();
    }

    /** Kilit sonrası gidilecek güvenli adres (APP_BASE'siz, /panel ile başlar). */
    public static function takeIntended(string $fallback): string
    {
        $intended = (string) ($_SESSION['pin_intended'] ?? '');
        unset($_SESSION['pin_intended']);
        $base = defined('APP_BASE') ? APP_BASE : '';
        if ($base !== '' && str_starts_with($intended, $base . '/')) {
            $intended = substr($intended, strlen($base));
        }
        // Yalnızca panel içi göreli yol (açık yönlendirme yok); kilit/PIN sayfalarına geri dönülmez
        if (preg_match('#^/panel(/|$|\?)#', $intended) && !str_contains($intended, '//')
            && !str_contains($intended, '/panel/kilit') && !str_contains($intended, '/panel/pin-belirle')) {
            return $intended;
        }
        return $fallback;
    }

    // ----------------------------------------------------------------

    private static function state(): ?array
    {
        $st = $_SESSION[self::KEY] ?? null;
        if (!is_array($st)) {
            return null;
        }
        // Başka kullanıcıya ait durum (ör. eski oturum kalıntısı) geçersiz
        if ((int) ($st['uid'] ?? 0) !== (int) ($_SESSION['auth']['id'] ?? -1)) {
            return null;
        }
        return $st;
    }

    private static function jsonBlock(array $payload): never
    {
        http_response_code(423);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false] + $payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function schemaReady(): bool
    {
        if (self::$schemaReady !== null) {
            return self::$schemaReady;
        }
        try {
            self::$schemaReady = SchemaCache::columnExists(Database::getInstance()->getConnection(), 'users', 'pin_hash');
        } catch (\Throwable $e) {
            self::$schemaReady = false;
        }
        return self::$schemaReady;
    }
}
