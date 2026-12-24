<?php
require_once __DIR__ . '/SchemaCache.php';
/**
 * Auth — Kimlik Doğrulama ve Yetkilendirme
 *
 * Kullanım:
 *   Auth::attempt($identifier, $password)  → giriş dene
 *   Auth::check()                          → oturum var mı?
 *   Auth::user()                           → mevcut kullanıcı dizisi
 *   Auth::role()                           → rol adı (string)
 *   Auth::hasRole(['admin','yonetici'])     → rol kontrolü
 *   Auth::id()                             → kullanıcı ID'si
 *   Auth::portal()                         → aktif portal tipi
 *   Auth::require()                        → giriş yoksa /panel/giris'e yönlendir
 *   Auth::requireRole('admin')             → rol yoksa /panel/yetkisiz'e yönlendir
 *   Auth::logout()                         → çıkış + token sil
 */
if (!class_exists('Portal', false) && file_exists(__DIR__ . '/Portal.php')) {
    require_once __DIR__ . '/Portal.php';
}
if (!class_exists('AuditService', false) && file_exists(__DIR__ . '/AuditService.php')) {
    require_once __DIR__ . '/AuditService.php';
}

class Auth
{
    // ----------------------------------------------------------------
    // ACL — Request-scope permission cache
    // ----------------------------------------------------------------

    /** [userId => ['module_action' => bool]] */
    private static array $_permCache = [];

    /** Sistem (yerleşik) roller — bunların dışındaki roller "özel rol"dür ve base_role ailesine dahildir. */
    public const SYSTEM_ROLES = ['admin', 'yonetici', 'muhasebe', 'kurucu', 'rehberlik', 'ogretmen', 'ogrenci', 'veli'];

    /** Oturum doğrulama aralığı (sn): rol/durum/oturum sürümü DB'den bu sıklıkla yeniden okunur. */
    private const REVALIDATE_EVERY = 60;

    /** Kullanıcının belirlediği şifre için en az uzunluk (v32: harf + rakam yeterli, özel karakter/büyük harf istenmez). */
    public const PASSWORD_MIN_LENGTH = 6;

    /**
     * Geçici şifre (Şifre paylaş, 4 rakam) için hatalı deneme sınırı (v32). Bu kadar hatalı denemede
     * geçici şifre geçersiz olur; yönetici yeniden paylaşır. Kullanıcı adının yazılışından bağımsız
     * (hesap bazında) sayılır.
     */
    public const TEMP_PASSWORD_MAX_FAILS = 5;

    /**
     * Şifre kuralı (v32): en az PASSWORD_MIN_LENGTH karakter, en az bir harf ve bir rakam.
     * Dönüş: null = uygun, string = kullanıcıya gösterilecek neden.
     */
    public static function passwordProblem(string $password): ?string
    {
        if (mb_strlen($password, 'UTF-8') < self::PASSWORD_MIN_LENGTH) {
            return 'Şifre en az ' . self::PASSWORD_MIN_LENGTH . ' karakter olmalı (harf ve rakam).';
        }
        if (!preg_match('/\p{L}/u', $password) || !preg_match('/\d/', $password)) {
            return 'Şifrede en az bir harf ve bir rakam olmalı.';
        }
        return null;
    }

    /** Şifre kutuları için HTML pattern (sunucu kuralının istemci eşi). */
    public static function passwordPattern(): string
    {
        return '(?=.*\p{L})(?=.*\d).{' . self::PASSWORD_MIN_LENGTH . ',}';
    }

    /** Şifre kutusu altındaki kısa açıklama. */
    public static function passwordHint(): string
    {
        return 'En az ' . self::PASSWORD_MIN_LENGTH . ' karakter; en az bir harf ve bir rakam yeterli.';
    }

    // ----------------------------------------------------------------
    // GİRİŞ DENEME
    // ----------------------------------------------------------------

    /**
     * @return true|false|string true, false ya da neden: rate_limited, weak_default, temp_expired, mobile_blocked
     */
    public static function attempt(string $identifier, string $password, bool $remember = false): bool|string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        if (LoginGuard::isBlocked($ip, $identifier)) {
            return 'rate_limited';
        }

        $db   = Database::getInstance()->getConnection();
        $stmt = $db->prepare("
            SELECT u.*, r.name AS role_name, r.label AS role_label, r.dashboard_path" . self::roleBaseSelect($db) . "
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE (u.tc_no = :id OR u.username = :id2 OR u.email = :id3 OR u.username = :id4 OR u.username = :id5)
              AND u.status = 'active'
            ORDER BY (u.username = :o1 OR u.username = :o2 OR u.username = :o3) DESC, (u.tc_no = :o4) DESC, u.id ASC
            LIMIT 5
        ");
        // Kullanıcı adı telefon olabilir (öğretmen/veli): «0532 111 22 33», «532…», «+90 …» yazımları
        // hem yeni (5XXXXXXXXX, v33) hem eski (05XXXXXXXXX) saklama biçimiyle eşleşir
        $phoneIds = class_exists('Phone') ? Phone::variants($identifier) : [];
        $stmt->execute([
            ':id'  => $identifier, ':id2' => $identifier, ':id3' => $identifier,
            ':id4' => $phoneIds[0] ?? $identifier, ':id5' => $phoneIds[1] ?? $identifier,
            ':o1'  => $identifier, ':o2' => $phoneIds[0] ?? $identifier, ':o3' => $phoneIds[1] ?? $identifier,
            ':o4'  => $identifier,
        ]);
        // v64: aynı kimlik (kullanıcı adı / TC / e-posta) birden çok hesaba denk gelirse öncelik
        // kullanıcı adı > TC > e-posta; şifre hangisine uyuyorsa o hesap açılır (çakışan bir hesap
        // asıl sahibini kilitleyemez).
        $user = self::pickLoginCandidate($stmt->fetchAll(), $password);

        if (!$user || empty($user['_password_ok'])) {
            AuditService::log('LOGIN_FAILED', 'auth', mb_substr($identifier, 0, 100));
            LoginGuard::recordFail($ip, $identifier);
            if ($user) {
                self::guardTempPassword($db, $user);
            }
            return false;
        }

        // Eski varsayılan şifre (telefonun son 4 hanesi / «1234») doğru olsa da kabul edilmez (v63):
        // veli kullanıcı adı telefon olduğundan telefonu bilen herkes hesaba girebiliyordu.
        // Veri değiştirilmez; kullanıcı kurumdan «Şifre paylaş» ile yeni giriş bilgisi alır.
        if (class_exists('AccountPassword') && AccountPassword::blocksLogin(
            $user, $password, class_exists('TeacherAccounts') && TeacherAccounts::hasTempExpiry($db)
        )) {
            AuditService::log('LOGIN_WEAK_DEFAULT', 'auth', $user['role_name'], (int) $user['id']);
            LoginGuard::recordFail($ip, $identifier);
            return 'weak_default';
        }

        // «Şifre paylaş» ile verilen geçici şifrenin süresi dolduysa giriş yapılmaz (v23)
        if (class_exists('TeacherAccounts') && TeacherAccounts::tempPasswordExpired($user)) {
            AuditService::log('LOGIN_TEMP_EXPIRED', 'auth', $user['role_name'], (int) $user['id']);
            return 'temp_expired';
        }

        // Telefondan kullanımı kapalı hesap (v118): şifre doğru olsa da telefonda oturum açılmaz
        if (class_exists('MobileAccess') && MobileAccess::blocksLogin($user)) {
            AuditService::log('LOGIN_MOBILE_BLOCKED', 'auth', $user['role_name'], (int) $user['id']);
            return 'mobile_blocked';
        }

        // Oturum sabitleme saldırısını engelle
        session_regenerate_id(true);

        $_SESSION['auth'] = self::buildSessionAuth($db, $user);
        self::touchAuthSession((int) $user['id']);

        // "Beni Hatırla" token
        if ($remember) {
            self::createRememberToken((int) $user['id']);
        }

        // Son giriş güncelle
        $db->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")
           ->execute([$user['id']]);

        AuditService::log('LOGIN', 'auth', $user['role_name'], (int) $user['id']);
        LoginGuard::clear($ip, $identifier);
        LoginGuard::clearAccountFails((int) $user['id']);

        // PIN kilidi: cihaz sınıfı şifreyle girişte bir kez belirlenir (v20)
        PinLock::onPasswordLogin($user);

        return true;
    }

    /**
     * Giriş adayları içinden şifresi uyan ilk hesap (öncelik sırasıyla gelir). Hiçbiri uymazsa ilk
     * aday döner (geçici şifre sayacı için) ve `_password_ok` false olur. Aday yoksa null.
     */
    public static function pickLoginCandidate(array $candidates, string $password): ?array
    {
        foreach ($candidates as $row) {
            if (isset($row['password_hash']) && password_verify($password, (string) $row['password_hash'])) {
                $row['_password_ok'] = true;
                return $row;
            }
        }
        if (!$candidates) {
            return null;
        }
        $first = reset($candidates);
        $first['_password_ok'] = false;
        return $first;
    }

    /**
     * Geçici şifreli (ilk girişte değişim zorunlu) hesapta hatalı denemeyi hesap bazında sayar;
     * TEMP_PASSWORD_MAX_FAILS'e ulaşınca geçici şifreyi geçersiz kılar (v32). 4 rakamlı geçici şifre
     * tahminle bulunamasın diye: süre kolonu varsa süresi hemen dolar (doğru şifreyle girişte
     * «süresi doldu» mesajı çıkar), yoksa şifre özeti kimsenin bilmediği rastgele bir değerle değişir.
     * Şifre veya deneme metni hiçbir yere yazılmaz.
     */
    private static function guardTempPassword(\PDO $db, array $user): void
    {
        if (empty($user['must_change_password'])) {
            return;
        }
        if (!class_exists('TeacherAccounts') || !class_exists('LoginGuard')) {
            return;
        }
        $uid = (int) $user['id'];
        $hasExpiry = TeacherAccounts::hasTempExpiry($db);
        if ($hasExpiry && (($user['temp_password_expires_at'] ?? null) === null || TeacherAccounts::tempPasswordExpired($user))) {
            return; // paylaşılmış, süresi işleyen bir geçici şifre yok
        }
        $fails = LoginGuard::recordAccountFail($uid, TeacherAccounts::TEMP_HOURS);
        if ($fails < self::TEMP_PASSWORD_MAX_FAILS) {
            return;
        }
        try {
            if ($hasExpiry) {
                $db->prepare("UPDATE users SET temp_password_expires_at = (NOW() - INTERVAL 1 SECOND) WHERE id = ? AND must_change_password = 1")
                   ->execute([$uid]);
            } else {
                $db->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND must_change_password = 1")
                   ->execute([password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $uid]);
            }
            LoginGuard::clearAccountFails($uid);
            AuditService::log('TEMP_PASSWORD_LOCKED', 'auth', 'user', $uid, null, ['fails' => $fails]);
        } catch (\Throwable $e) {
            error_log('Auth::guardTempPassword: ' . $e->getMessage());
        }
    }

    // ----------------------------------------------------------------
    // OTURUM KONTROL
    // ----------------------------------------------------------------

    public static function check(): bool
    {
        if (isset($_SESSION['auth']['id'])) {
            if (
                self::isImpersonating()
                && !empty($_SESSION['impersonate_expires_at'])
                && time() >= (int) $_SESSION['impersonate_expires_at']
            ) {
                self::stopImpersonation();
            }
            if (!isset($_SESSION['auth']['id'])) {
                return false;
            }
            return self::revalidateSession();
        }

        // "Beni Hatırla" cookie kontrolü
        if (!empty($_COOKIE['bt_remember'])) {
            return self::loginFromCookie($_COOKIE['bt_remember']);
        }

        return false;
    }

    /** Mevcut kullanıcı verisini döndürür (check() çağrısından sonra güvenli) */
    public static function user(): ?array
    {
        return self::check() ? ($_SESSION['auth'] ?? null) : null;
    }

    public static function id(): ?int
    {
        return self::check() ? (int) $_SESSION['auth']['id'] : null;
    }

    public static function role(): ?string
    {
        return self::check() ? ($_SESSION['auth']['role_name'] ?? null) : null;
    }

    /**
     * Aktif oturumdaki kullanıcının portal tipini döndürür.
     */
    public static function portal(): string
    {
        if (!self::check()) {
            return Portal::OGRENCI;
        }
        $sessionPortal = $_SESSION['auth']['portal_type'] ?? null;
        if (is_string($sessionPortal) && $sessionPortal !== '') {
            return Portal::forRole((string) ($_SESSION['auth']['role_name'] ?? ''), $sessionPortal);
        }
        return Portal::forRole((string) ($_SESSION['auth']['role_name'] ?? ''));
    }

    // ----------------------------------------------------------------
    // IMPERSONATE ("Kullanıcı Gözüyle Gör")
    // ----------------------------------------------------------------

    public static function isImpersonating(): bool
    {
        return !empty($_SESSION['impersonator']['id']);
    }

    public static function impersonator(): ?array
    {
        return self::isImpersonating() ? $_SESSION['impersonator'] : null;
    }

    public static function startImpersonation(int $targetUserId, string $reason = ''): bool
    {
        if (self::role() !== 'admin' || self::isImpersonating()) {
            return false;
        }

        $adminId = self::id();
        if (!$adminId || $targetUserId <= 0 || $targetUserId === $adminId) {
            return false;
        }

        try {
            $db   = Database::getInstance()->getConnection();
            $stmt = $db->prepare("
                SELECT u.*, r.name AS role_name, r.label AS role_label, r.dashboard_path" . self::roleBaseSelect($db) . "
                FROM users u
                JOIN roles r ON r.id = u.role_id
                WHERE u.id = ? AND u.status = 'active'
                LIMIT 1
            ");
            $stmt->execute([$targetUserId]);
            $target = $stmt->fetch();
        } catch (\Throwable $e) {
            return false;
        }

        if (!$target || ($target['role_name'] ?? '') === 'admin' || (int) $target['id'] === $adminId) {
            return false;
        }

        $cleanReason = mb_substr(trim($reason), 0, 200);

        $_SESSION['impersonator']           = $_SESSION['auth'];
        $_SESSION['impersonate_expires_at'] = time() + 1800;
        $_SESSION['impersonate_reason']     = $cleanReason;

        // Dönem seçimi kullanıcıya özeldir: yönetici seçimi saklanır, hedef kullanıcı kendi dönem bağlamıyla açılır
        $_SESSION['impersonator_term_id'] = $_SESSION['active_term_id'] ?? null;
        unset($_SESSION['active_term_id']);

        $_SESSION['auth'] = self::buildSessionAuth($db, $target);
        $_SESSION['auth']['must_change_password'] = false;

        self::flushPermissionCache();
        AuditService::log(
            'IMPERSONATE_START',
            'super_admin',
            'user',
            $targetUserId,
            null,
            ['reason' => $cleanReason]
        );

        return true;
    }

    public static function stopImpersonation(): bool
    {
        if (!self::isImpersonating()) {
            return false;
        }

        $oldTargetId = !empty($_SESSION['auth']['id']) ? (int) $_SESSION['auth']['id'] : null;

        $_SESSION['auth'] = $_SESSION['impersonator'];
        AuditService::log('IMPERSONATE_STOP', 'super_admin', 'user', $oldTargetId);

        unset(
            $_SESSION['impersonator'],
            $_SESSION['impersonate_expires_at'],
            $_SESSION['impersonate_reason']
        );

        // Yöneticinin kendi dönem seçimini geri yükle
        unset($_SESSION['active_term_id']);
        if (!empty($_SESSION['impersonator_term_id'])) {
            $_SESSION['active_term_id'] = (int) $_SESSION['impersonator_term_id'];
        }
        unset($_SESSION['impersonator_term_id']);

        self::flushPermissionCache();

        return true;
    }

    /**
     * Kurucu, yöneticiye açık her rol kapısından geçer (v88, kullanıcı kararı); neyi görüp yapacağını yalnız Roller
     * ekranındaki yetkileri belirler. Bu yüzden yöneticiye açık her uç ayrıca bir yetki aramalıdır (test 71).
     * @param string[] $roles @return string[]
     */
    public static function expandRoles(array $roles): array
    {
        return in_array('yonetici', $roles, true) && !in_array('kurucu', $roles, true) ? [...$roles, 'kurucu'] : $roles;
    }

    /** Personel rol aileleri (v91): birinde çalışan yetki hepsinde çalışır. Öğrenci/veli kendi portalındadır. */
    public const STAFF_FAMILIES = ['yonetici', 'muhasebe', 'kurucu', 'rehberlik', 'ogretmen'];

    /**
     * Rol KAPISI listesi (v91, kullanıcı kararı): yöneticiye açık her kapı bütün personel rollerine açıktır; ekranı ve
     * işlemi yalnız Roller ekranında işaretlenen yetki açar. `hasRole` kimlik sorusudur («bu kişi öğretmen mi?») ve
     * genişlemez; erişim kararı için `roleGate` / `requireRole` + `can` kullanın.
     */
    public static function gateRoles(array $roles): array
    {
        return in_array('yonetici', $roles, true) ? array_values(array_unique([...$roles, ...self::STAFF_FAMILIES])) : $roles;
    }

    /**
     * Öğretmen dışındaki personel ya da Süper Admin mi? (v91) Yetkisi olan idari personel bütün kayıtlarda, öğretmen yalnız
     * kendi kaydında (ödevi, duyurusu, dersi) işlem yapar.
     */
    public static function isOffice(): bool
    {
        return self::roleGate(['yonetici']) && self::family() !== 'ogretmen';
    }

    /** Tek veya birden fazla rolü kontrol eder */
    public static function hasRole(string|array $roles): bool
    {
        if (!self::check()) {
            return false;
        }
        $roles = self::expandRoles((array) $roles);
        if (in_array($_SESSION['auth']['role_name'], $roles, true)) {
            return true;
        }
        // Özel rol: klon/portal kaynaklı base_role ailesi (granüler denetim requirePermission/modül kapısında)
        $base = $_SESSION['auth']['base_role'] ?? null;
        return is_string($base) && $base !== '' && $base !== 'admin' && in_array($base, $roles, true);
    }

    /**
     * Rol kapısı: admin (Süper Admin) her şeye yetkilidir. Yalnızca kişisel öğrenci/veli
     * işlemleri (listede yalnızca ogrenci/veli varsa) için bypass uygulanmaz.
     */
    public static function roleGate(string|array $roles): bool
    {
        if (!self::check()) {
            return false;
        }
        $roles = (array) $roles;
        if (($_SESSION['auth']['role_name'] ?? '') === 'admin' && array_diff($roles, ['ogrenci', 'veli']) !== []) {
            return true;
        }
        return self::hasRole(self::gateRoles($roles));
    }

    /** Oturumdaki rol sistem rolü değil (Süper Admin'in oluşturduğu özel rol) mü? */
    public static function isCustomRole(): bool
    {
        // 'ortak': merge_ortak_kurucu migrasyonu öncesi geçiş rolü, özel rol sayılmaz
        return self::check() && !in_array($_SESSION['auth']['role_name'] ?? '', [...self::SYSTEM_ROLES, 'ortak'], true);
    }

    /**
     * Rolün ailesi (v85): sistem rolü kendisidir; özel rol `base_role` (klonlandığı rol), yoksa portalına göre
     * ogretmen/ogrenci/veli. «Bu kayıt benim mi?», «öğretmen kendi dersini mi görüyor?» gibi role göre DALLANAN
     * kod `Auth::role() === 'ogretmen'` yerine bunu kullanır; yoksa özel roller sahiplik kuralını atlar.
     */
    public static function family(): string
    {
        $a = $_SESSION['auth'] ?? [];
        return self::familyOf((string) ($a['role_name'] ?? ''), $a['base_role'] ?? null, $a['portal_type'] ?? null);
    }

    /**
     * Girişten / kilitten sonra gidilecek adres (v85). Süper Admin kendi kulesine, diğerleri `/panel`'e gider:
     * DashboardController panosu kapalıysa kullanıcının açabildiği ilk ekranı seçer.
     */
    public static function home(): string
    {
        return self::role() === 'admin' ? (string) (self::user()['dashboard'] ?? '/panel') : '/panel';
    }

    /** Saf hesap (test edilir; Roller ekranı da bir rol satırı için bunu kullanır). */
    public static function familyOf(string $role, ?string $base = null, ?string $portal = null): string
    {
        if ($role === 'ortak') {
            return 'kurucu'; // geçiş uyumluluğu (merge_ortak_kurucu öncesi)
        }
        if (in_array($role, self::SYSTEM_ROLES, true)) {
            return $role;
        }
        if ($base !== null && $base !== 'admin' && in_array($base, self::SYSTEM_ROLES, true)) {
            return $base; // özel rol asla admin ailesine giremez
        }
        return in_array($portal, ['ogretmen', 'ogrenci', 'veli'], true) ? (string) $portal : $role;
    }

    // ----------------------------------------------------------------
    // GUARD HELPERları (Controller'larda kısa kullanım)
    // ----------------------------------------------------------------

    /** Giriş yoksa login sayfasına yönlendir */
    public static function require(string $redirect = '/panel/giris'): void
    {
        if (!self::check()) {
            if (!self::isAjax()) {
                $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? '';
                header('Location: ' . self::prefixBase($redirect));
            } else {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Oturum süresi doldu.', 'redirect' => $redirect]);
            }
            exit;
        }
    }

    /** Belirli rol(ler) yoksa yetkisiz sayfasına yönlendir */
    public static function requireRole(string|array $roles, string $redirect = '/panel/yetkisiz'): void
    {
        self::require();
        if (!self::roleGate($roles)) {
            if (!self::isAjax()) {
                header('Location: ' . self::prefixBase($redirect));
            } else {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Bu işlem için yetkiniz yok.']);
            }
            exit;
        }
    }

    /**
     * Rol VEYA bireysel GRANT yetkisi varsa erişim izni verir.
     *
     * Kullanım: Admin panelinden belirli bir kullanıcıya ekstra yetki
     * verildiğinde requireRole bloğunu aşmasını sağlar.
     *
     * Örnek: Auth::requireRoleOrGrant(['admin','yonetici'], 'exams_create');
     */
    public static function requireRoleOrGrant(
        string|array $roles,
        string       $permission,
        string       $redirect = '/panel/yetkisiz'
    ): void {
        self::require();
        if (self::roleGate($roles)) return;
        if (self::hasExplicitGrant($permission)) return;

        if (!self::isAjax()) {
            header('Location: ' . self::prefixBase($redirect));
        } else {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Bu işlem için yetkiniz yok.']);
        }
        exit;
    }

    /**
     * Kullanıcının user_permissions tablosunda aktif GRANT kaydı var mı?
     * (Rol bazlı yetkiler sayılmaz — yalnızca bireysel atamalar)
     */
    public static function hasExplicitGrant(string $permission, ?int $userId = null): bool
    {
        $userId ??= self::id();
        if (!$userId) return false;
        if ($userId === self::id() && class_exists('MobileAccess', false) && MobileAccess::closesPermission($permission)) {
            return false;
        }

        try {
            $db   = Database::getInstance()->getConnection();
            $stmt = $db->prepare("
                SELECT COUNT(*) FROM user_permissions up
                JOIN permissions p ON p.id = up.permission_id
                WHERE up.user_id = ?
                  AND CONCAT(p.module,'_',p.action) = ?
                  AND up.type = 'grant'
                  AND (up.expires_at IS NULL OR up.expires_at > NOW())
            ");
            $stmt->execute([$userId, $permission]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Granüler yetki yoksa yetkisiz sayfasına yönlendir.
     * Controller action başında Auth::requireRole() sonrasında kullanılır.
     */
    public static function requirePermission(string $permission, string $redirect = '/panel/yetkisiz'): void
    {
        if (!self::can($permission)) {
            self::denyAccess($redirect);
        }
    }

    /** Yetkisiz sayfasına yönlendirir (AJAX'ta 403 JSON) ve isteği bitirir. */
    public static function denyAccess(string $redirect = '/panel/yetkisiz'): never
    {
        if (!self::isAjax()) {
            header('Location: ' . self::prefixBase($redirect));
        } else {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Bu işlem için yetkiniz yok.']);
        }
        exit;
    }

    // ----------------------------------------------------------------
    // ÇIKIŞ
    // ----------------------------------------------------------------

    public static function logout(): void
    {
        if (self::check()) {
            AuditService::log('LOGOUT', 'auth', null, self::id());
            self::forgetCurrentAuthSession();
        }

        // Remember me token'ı temizle
        if (!empty($_COOKIE['bt_remember'])) {
            try {
                $db = Database::getInstance()->getConnection();
                $db->prepare("DELETE FROM user_sessions WHERE session_token IN (?, ?)")
                   ->execute(self::rememberLookup((string) $_COOKIE['bt_remember']));
            } catch (Exception $e) { /* devam et */ }

            setcookie('bt_remember', '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'],
                $params['secure'], $params['httponly']
            );
        }
        session_destroy();
    }

    // ----------------------------------------------------------------
    // ACL — GRANULAR PERMISSION CHECK
    // ----------------------------------------------------------------

    /**
     * Kullanıcının belirtilen yetkiye sahip olup olmadığını kontrol eder.
     *
     * Değerlendirme sırası:
     *   1. Giriş yoksa                                   → false
     *   2. Rol = 'admin'                                 → true  (God Mode)
     *   3. user_permissions'da DENY kaydı varsa          → false (rol yetki verse bile)
     *   4. user_permissions'da GRANT kaydı varsa         → true  (role bakılmaz)
     *   5. role_permissions'da bu rol yetkisi varsa      → true
     *   6. Hiçbiri                                       → false
     *
     * @param string   $permission  'module_action' biçimi, örn: 'finance_delete'
     * @param int|null $userId      NULL ise oturumdaki kullanıcı
     */
    public static function can(string $permission, ?int $userId = null): bool
    {
        $userId ??= self::id();
        if (!$userId) return false;

        // Admin her zaman yetkili (DB sorgusu yok)
        $role = ($userId === self::id())
            ? self::role()
            : self::roleOf($userId);

        if ($role === 'admin') return true;

        // Telefonda kapatılan bölümün yetkileri de o cihazda yok sayılır (v118)
        if ($userId === self::id() && class_exists('MobileAccess', false) && MobileAccess::closesPermission($permission)) {
            return false;
        }

        // Cache hit
        if (array_key_exists($permission, self::$_permCache[$userId] ?? [])) {
            return self::$_permCache[$userId][$permission];
        }

        // Tüm yetkileri yükle (request başına 1 kez)
        self::loadPermissions($userId);

        return self::$_permCache[$userId][$permission] ?? false;
    }

    /** Alias — view template'lerinde daha okunabilir */
    public static function hasPermission(string $permission, ?int $userId = null): bool
    {
        return self::can($permission, $userId);
    }

    /**
     * Tam 11 haneli TC Kimlik No görme yetkisi (v59 KVKK):
     * Yalnızca Süper Admin veya öğrenci ekleme/düzenleme yetkisi olanlar tam TC görür.
     */
    public static function canViewFullTc(?int $userId = null): bool
    {
        return self::can('students_create', $userId) || self::can('students_update', $userId);
    }

    /**
     * Kullanıcının tüm yetkilerini tek bir DB turu ile cache'e yükler.
     * Aynı request içinde aynı userId için en fazla 1 kez çalışır.
     */
    public static function loadPermissions(int $userId): void
    {
        if (isset(self::$_permCache[$userId])) return;

        self::$_permCache[$userId] = [];

        try {
            $db = Database::getInstance()->getConnection();

            // 1. Rol bazlı yetkiler
            $stmt = $db->prepare("
                SELECT CONCAT(p.module,'_',p.action) AS slug
                FROM role_permissions rp
                JOIN permissions p ON p.id = rp.permission_id
                JOIN users u       ON u.role_id = rp.role_id
                WHERE u.id = ?
            ");
            $stmt->execute([$userId]);
            foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $slug) {
                self::$_permCache[$userId][$slug] = true;
            }
        } catch (\Exception $e) {
            error_log('Auth::loadPermissions role query error: ' . $e->getMessage());
        }

        try {
            $db = Database::getInstance()->getConnection();

            // 2. Kullanıcıya özel istisnalar
            $stmt = $db->prepare("
                SELECT CONCAT(p.module,'_',p.action) AS slug, up.type
                FROM user_permissions up
                JOIN permissions p ON p.id = up.permission_id
                WHERE up.user_id = ?
                  AND (up.expires_at IS NULL OR up.expires_at > NOW())
            ");
            $stmt->execute([$userId]);
            foreach ($stmt->fetchAll() as $row) {
                self::$_permCache[$userId][$row['slug']] = ($row['type'] === 'grant');
            }
        } catch (\Exception $e) {
            error_log('Auth::loadPermissions user_permissions query error: ' . $e->getMessage());
        }
    }

    /**
     * Permission cache'ini temizle.
     * Yetki kaydet/sil/rol-değişikliği sonrası çağrılmalı.
     *
     * @param int|null $userId  NULL = tüm cache temizle
     */
    public static function flushPermissionCache(?int $userId = null): void
    {
        if ($userId !== null) {
            unset(self::$_permCache[$userId]);
        } else {
            self::$_permCache = [];
        }
    }

    /**
     * Kullanıcı başka bir kullanıcının rolünü kontrol etmek için.
     * (Örn: Admin bir öğretmenin yetkisini sorgularken)
     */
    private static function roleOf(int $userId): ?string
    {
        try {
            $db   = Database::getInstance()->getConnection();
            $stmt = $db->prepare(
                "SELECT r.name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1"
            );
            $stmt->execute([$userId]);
            return $stmt->fetchColumn() ?: null;
        } catch (\Exception $e) {
            return null;
        }
    }

    // ----------------------------------------------------------------
    // PRIVATE — YARDIMCI METODLAR
    // ----------------------------------------------------------------

    /** Veritabanındaki «Beni hatırla» kaydının öneki: jetonun kendisi değil SHA-256 özeti saklanır (v65). */
    public const REMEMBER_PREFIX = 'h$';

    /** Çerezdeki jetondan veritabanında saklanan değer: 'h$' + sha256(jeton). */
    public static function rememberDigest(string $token): string
    {
        return self::REMEMBER_PREFIX . hash('sha256', $token);
    }

    /** Çerez jetonu biçimi: 64 onaltılık karakter (bin2hex(random_bytes(32))). */
    public static function isRememberToken(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }

    /**
     * Arama değerleri [özet, düz]: özet yeni kayıtları, düz değer «remember_token_hash» migrasyon kartı
     * çalışmadan önce açılmış eski kayıtları bulur (eşleşen eski kayıt hemen özete çevrilir).
     * @return array{0:string,1:string}
     */
    public static function rememberLookup(string $token): array
    {
        return [self::rememberDigest($token), $token];
    }

    private static function createRememberToken(int $userId): void
    {
        try {
            $token   = bin2hex(random_bytes(32));
            // Sistem Ayarları › Güvenlik › «Beni hatırla» süresi (v32)
            $days    = class_exists('SystemSettings') ? SystemSettings::int('security_remember_days', 30) : 30;
            $until   = strtotime('+' . $days . ' days');
            $expires = date('Y-m-d H:i:s', $until);

            $db = Database::getInstance()->getConnection();
            $db->prepare("
                INSERT INTO user_sessions (user_id, session_token, ip_address, user_agent, expires_at)
                VALUES (?, ?, ?, ?, ?)
            ")->execute([
                $userId,
                self::rememberDigest($token), // v65: veritabanında jetonun kendisi değil özeti durur
                $_SERVER['REMOTE_ADDR'] ?? '',
                substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
                $expires,
            ]);

            setcookie('bt_remember', $token, [
                'expires'  => $until,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => isset($_SERVER['HTTPS']),
            ]);
        } catch (Exception $e) { /* token oluşturulamazsa devam et */ }
    }

    private static function loginFromCookie(string $token): bool
    {
        if (!self::isRememberToken($token)) {
            return false;
        }
        try {
            $db   = Database::getInstance()->getConnection();
            $stmt = $db->prepare("
                SELECT u.*, r.name AS role_name, r.label AS role_label, r.dashboard_path" . self::roleBaseSelect($db) . ",
                       us.session_token AS remember_stored
                FROM user_sessions us
                JOIN users u ON u.id = us.user_id
                JOIN roles r ON r.id = u.role_id
                WHERE us.session_token IN (?, ?)
                  AND us.expires_at > NOW()
                  AND u.status = 'active'
                LIMIT 1
            ");
            $stmt->execute(self::rememberLookup($token));
            $row = $stmt->fetch();

            if (!$row) {
                return false;
            }
            // Eski (düz metin) kayıt: ilk kullanımda özete çevrilir
            $stored = (string) ($row['remember_stored'] ?? '');
            unset($row['remember_stored']);
            if ($stored !== '' && hash_equals($stored, $token)) {
                $db->prepare("UPDATE user_sessions SET session_token = ? WHERE session_token = ?")
                   ->execute([self::rememberDigest($token), $token]);
            }

            session_regenerate_id(true);
            $_SESSION['auth'] = self::buildSessionAuth($db, $row);
            self::touchAuthSession((int) $row['id']);
            PinLock::onCookieLogin($row);

            $db->prepare("UPDATE user_sessions SET last_used_at = NOW() WHERE session_token IN (?, ?)")
               ->execute(self::rememberLookup($token));
            $db->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")
               ->execute([$row['id']]);

            return true;

        } catch (Exception $e) {
            return false;
        }
    }

    // ----------------------------------------------------------------
    // OTURUM DOĞRULAMA / İPTAL (Süper Admin: pasifleştir, rol/şifre değiştir, oturum iptal)
    // ----------------------------------------------------------------

    /** `, r.base_role AS role_base` (kolon varsa) — SELECT listesine eklenecek parça. */
    private static function roleBaseSelect(\PDO $db): string
    {
        return self::colExists($db, 'roles', 'base_role') ? ', r.base_role AS role_base' : ', NULL AS role_base';
    }

    private static function colExists(\PDO $db, string $table, string $col): bool
    {
        return SchemaCache::columnExists($db, $table, $col);
    }

    private static function tableExists(\PDO $db, string $table): bool
    {
        return SchemaCache::tableExists($db, $table);
    }

    /** users satırı + rol alanlarından oturum dizisini üretir (giriş, çerez, taklit ortak yolu). */
    private static function buildSessionAuth(\PDO $db, array $row): array
    {
        $roleName   = (string) $row['role_name'];
        $portalType = Portal::forRole($roleName, self::fetchRolePortalType($db, (int) $row['role_id']));
        $base       = (string) ($row['role_base'] ?? '');
        if (in_array($roleName, self::SYSTEM_ROLES, true)) {
            $base = '';
        } elseif ($roleName === 'ortak') {
            // Geçiş uyumluluğu: «merge_ortak_kurucu» migrasyonu çalışana kadar eski ortak rolü kurucu gibi davranır
            $base = 'kurucu';
        }

        return [
            'id'                   => (int) $row['id'],
            'role_id'              => (int) $row['role_id'],
            'role_name'            => $roleName,
            'role_label'           => $row['role_label'],
            'base_role'            => $base,
            'portal_type'          => $portalType,
            'first_name'           => $row['first_name'],
            'last_name'            => $row['last_name'],
            'full_name'            => $row['first_name'] . ' ' . $row['last_name'],
            'dashboard'            => $row['dashboard_path'] ?: Portal::defaultDashboard($base !== '' ? $base : $roleName, $portalType),
            'must_change_password' => !empty($row['must_change_password']),
            'session_version'      => isset($row['session_version']) ? (int) $row['session_version'] : null,
            'mobile_access'        => $row['mobile_access'] ?? null,
            'checked_at'           => time(),
        ];
    }

    /** Bu PHP oturumunu auth_sessions tablosuna kaydeder (tablo yoksa sessizce atlar). */
    private static function touchAuthSession(int $userId): void
    {
        try {
            $db = Database::getInstance()->getConnection();
            if (!self::tableExists($db, 'auth_sessions')) {
                return;
            }
            $db->prepare("
                INSERT INTO auth_sessions (sid_hash, user_id, ip_address, user_agent, created_at, last_seen_at)
                VALUES (?, ?, ?, ?, NOW(), NOW())
                ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), revoked_at = NULL, last_seen_at = NOW()
            ")->execute([
                hash('sha256', session_id()),
                $userId,
                $_SERVER['REMOTE_ADDR'] ?? '',
                substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            ]);
        } catch (\Throwable $e) { /* oturum izleme başarısız olsa da giriş sürer */ }
    }

    /**
     * Oturumdaki kullanıcıyı DB ile (en fazla dakikada bir) yeniden doğrular:
     * pasif/silinmiş kullanıcı, değişen oturum sürümü (şifre/rol/iptal) veya iptal edilmiş oturum → çıkış.
     * Rol değişmişse oturumdaki rol/portal/base_role tazelenir. DB hatasında oturum korunur.
     */
    private static function revalidateSession(): bool
    {
        $a = $_SESSION['auth'];
        if (self::isImpersonating() || (int) ($a['checked_at'] ?? 0) + self::REVALIDATE_EVERY > time()) {
            return true;
        }

        try {
            $db  = Database::getInstance()->getConnection();
            $ver = self::colExists($db, 'users', 'session_version') ? ', u.session_version' : '';
            $ver .= self::colExists($db, 'users', 'mobile_access') ? ', u.mobile_access' : '';
            $st  = $db->prepare("
                SELECT u.id, u.status, u.role_id, u.first_name, u.last_name, u.must_change_password{$ver},
                       r.name AS role_name, r.label AS role_label, r.dashboard_path" . self::roleBaseSelect($db) . "
                FROM users u JOIN roles r ON r.id = u.role_id
                WHERE u.id = ? LIMIT 1
            ");
            $st->execute([(int) $a['id']]);
            $row = $st->fetch();

            if (!$row || ($row['status'] ?? '') !== 'active') {
                return self::kick('Hesabınız pasif duruma alındığı için oturumunuz sonlandırıldı.');
            }
            if (isset($row['session_version']) && isset($a['session_version'])
                && (int) $row['session_version'] !== (int) $a['session_version']) {
                return self::kick('Hesabınızda değişiklik yapıldığı için lütfen yeniden giriş yapın.');
            }

            if (self::tableExists($db, 'auth_sessions')) {
                $sid = hash('sha256', session_id());
                $q   = $db->prepare("SELECT revoked_at FROM auth_sessions WHERE sid_hash = ? LIMIT 1");
                $q->execute([$sid]);
                $as = $q->fetch();
                if ($as && !empty($as['revoked_at'])) {
                    return self::kick('Oturumunuz yönetici tarafından sonlandırıldı.');
                }
                if ($as) {
                    $db->prepare("UPDATE auth_sessions SET last_seen_at = NOW() WHERE sid_hash = ?")->execute([$sid]);
                } else {
                    self::touchAuthSession((int) $a['id']);
                }
            }

            $fresh = self::buildSessionAuth($db, $row + ['id' => (int) $a['id']]);
            if ($fresh['role_name'] !== ($a['role_name'] ?? null) || $fresh['base_role'] !== ($a['base_role'] ?? '')) {
                self::flushPermissionCache((int) $a['id']);
            }
            if (!isset($row['session_version'])) {
                $fresh['session_version'] = $a['session_version'] ?? null;
            }
            // Oturum sırasında şifre değiştirilmiş olabilir: zorunlu-değişim bayrağını DB'den al
            $_SESSION['auth'] = $fresh;
        } catch (\Throwable $e) {
            $_SESSION['auth']['checked_at'] = time(); // DB hatasında oturumu düşürme
        }
        return isset($_SESSION['auth']['id']);
    }

    /** Oturumu yerelde sonlandırır; çağırana false döner. */
    private static function kick(string $reason): bool
    {
        $uid = (int) ($_SESSION['auth']['id'] ?? 0);
        try {
            $db = Database::getInstance()->getConnection();
            if (!empty($_COOKIE['bt_remember'])) {
                $db->prepare("DELETE FROM user_sessions WHERE session_token IN (?, ?)")->execute(self::rememberLookup((string) $_COOKIE['bt_remember']));
                setcookie('bt_remember', '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
                unset($_COOKIE['bt_remember']);
            }
            if (self::tableExists($db, 'auth_sessions')) {
                $db->prepare("DELETE FROM auth_sessions WHERE sid_hash = ?")->execute([hash('sha256', session_id())]);
            }
        } catch (\Throwable $e) { /* devam */ }
        unset($_SESSION['auth'], $_SESSION['impersonator'], $_SESSION['impersonate_expires_at'], $_SESSION['impersonate_reason'], $_SESSION['active_term_id']);
        $_SESSION['flash'] = ['type' => 'warning', 'message' => $reason];
        self::flushPermissionCache($uid ?: null);
        return false;
    }

    /**
     * Kullanıcının tüm oturumlarını geçersiz kılar: session_version++ (canlı oturumlar bir sonraki
     * doğrulamada düşer), remember-me token'ları silinir, auth_sessions kayıtları iptal edilir.
     */
    public static function revokeUserSessions(int $userId): void
    {
        try {
            $db = Database::getInstance()->getConnection();
            if (self::colExists($db, 'users', 'session_version')) {
                $db->prepare("UPDATE users SET session_version = session_version + 1 WHERE id = ?")->execute([$userId]);
            }
            $db->prepare("DELETE FROM user_sessions WHERE user_id = ?")->execute([$userId]);
            if (self::tableExists($db, 'auth_sessions')) {
                $db->prepare("UPDATE auth_sessions SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL")->execute([$userId]);
            }
        } catch (\Throwable $e) {
            error_log('Auth::revokeUserSessions: ' . $e->getMessage());
        }
    }

    /** Yalnızca bu tarayıcı oturumunun kaydını (auth_sessions) siler. */
    private static function forgetCurrentAuthSession(): void
    {
        try {
            $db = Database::getInstance()->getConnection();
            if (self::tableExists($db, 'auth_sessions')) {
                $db->prepare("DELETE FROM auth_sessions WHERE sid_hash = ?")->execute([hash('sha256', session_id())]);
            }
        } catch (\Throwable $e) { /* devam */ }
    }

    private static function isAjax(): bool
    {
        return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    }

    private static function prefixBase(string $url): string
    {
        if (str_starts_with($url, '/') && defined('APP_BASE') && APP_BASE !== '') {
            return APP_BASE . $url;
        }
        return $url;
    }

    private static function fetchRolePortalType(\PDO $db, int $roleId): ?string
    {
        try {
            $stmt = $db->prepare("SELECT portal_type FROM roles WHERE id = ? LIMIT 1");
            $stmt->execute([$roleId]);
            $val = $stmt->fetchColumn();
            return is_string($val) && $val !== '' ? $val : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
