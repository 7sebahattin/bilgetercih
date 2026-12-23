<?php
/**
 * MobileAccess — Kullanıcı başına telefondan kullanım ayarı (v118, kullanıcı kararı).
 *
 * Süper Admin › Kullanıcılar › Düzenle › «Telefondan kullanım»:
 *   - Serbest  : her cihazdan (varsayılan, kolon NULL)
 *   - Kısıtlı  : telefondan girer, işaretlenen bölümler menüde yoktur ve adresle de açılmaz
 *   - Kapalı   : telefondan giriş yapılamaz, açık telefon oturumu kapanır
 *
 * Saklama: tek kolon `users.mobile_access` = NULL | 'kapali' | 'kisitli:finans,raporlar'.
 * Süper Admin hesabına ve «Gözüyle Gör» oturumuna uygulanmaz. Bilgisayarda hiçbir etkisi yoktur.
 *
 * Kapatılan bölüm iki yerden kapanır: adres (AuthMiddleware::handle → closesPath) ve o bölümün yetkileri
 * (Auth::can → closesPermission); böylece panolardaki kutular, öğrenci kartı sekmeleri ve düğmeler de kapanır.
 *
 * Cihaz ayrımı tarayıcının bildirdiğine dayanır (kesin güvenlik kilidi değildir): tarayıcı kimliği, girişte
 * formun bildirdiği dokunmatik ekran (PinLock) ve `bt_dokunmatik` çerezi («masaüstü sitesi» ve iPad için).
 * Tablet telefon sayılır.
 *
 * Migrasyon kartı `mobile_access` (veri değiştirmez); çalışana kadar herkes serbesttir.
 */
require_once __DIR__ . '/SchemaCache.php';

final class MobileAccess
{
    public const COLUMN = 'mobile_access';
    public const COOKIE = 'bt_dokunmatik';

    public const FREE    = 'serbest';
    public const LIMITED = 'kisitli';
    public const CLOSED  = 'kapali';

    public const MODES = [
        self::FREE    => 'Serbest: telefondan da her yere girer',
        self::LIMITED => 'Kısıtlı: telefonda bazı bölümler kapalı',
        self::CLOSED  => 'Kapalı: telefondan giremez',
    ];

    public const LOGIN_MESSAGE = 'Bu hesap yalnız bilgisayardan kullanılabilir. Telefondan girmeniz gerekiyorsa yöneticinize başvurun.';

    /**
     * Bölümler: anahtar => [ad, adres kalıbı (/panel/ sonrası), yetki modülleri, öğrenci/veli portalında da var mı].
     * Bir adres birden çok kalıba uyarsa ilk eşleşen bölüm geçerlidir. Yeni ekran eklerken buraya da ekleyin
     * (test_all.php 98. bölüm bölümü belli olmayan adresi yakalar).
     */
    public const SECTIONS = [
        'finans'     => ['Finans (kasa, ödemeler, giderler, maaşlar)',
            'finans|kasa|sozlesmeler|sozlesme|taksitler|taksit|odeme|makbuz|giderler|gider|maaslar|maas|kurucu/gelir-gider|kurucu(?!/)|admin/gider-kategori(leri)?|ogrenci/[^/]+/(finans|sozlesme)|veli/finans',
            ['finance', 'expenses', 'salaries'], ['veli']],
        'raporlar'   => ['Raporlar ve sınav sonuçları', 'raporlar|kurucu/istatistikler|notlarim', ['reports', 'exams'], ['ogrenci']],
        'yoklama'    => ['Yoklama ve devamsızlık', 'yoklama|devamsizlik|ogrenci-devamsizlik|veli/ogrenci/[^/]+/devamsizlik', ['attendance'], ['ogrenci', 'veli']],
        'program'    => ['Ders programı', 'program|derslerim|ders-programi|veli/ogrenci/[^/]+/program', ['schedule', 'dp'], ['ogrenci', 'veli']],
        'rehberlik'  => ['Rehberlik', 'rehberlik|rehberlik-kosem|veli/ogrenci/[^/]+/rehberlik', ['guidance'], ['ogrenci', 'veli']],
        'ogrenciler' => ['Öğrenciler ve öğrenci kartı', 'ogrenciler|ogrenci/.+', ['students'], []],
        'on_kayit'   => ['Ön kayıt', 'on-kayit', ['on_kayit'], []],
        'siniflar'   => ['Sınıflar', 'siniflar|sinif|sinifim', ['classes'], ['ogrenci']],
        'ogretmenler' => ['Öğretmenler ve şifre paylaşma', 'ogretmenler|kullanici', ['teachers'], []],
        'odevler'    => ['Ödevler', 'odevler|odev', ['assignments'], ['ogrenci']],
        'etut'       => ['Birebir / Etüt', 'etut', ['etut'], ['ogrenci', 'veli']],
        'sms'        => ['SMS', 'sms', ['sms'], []],
        'duyurular'  => ['Duyurular', 'duyurular|duyuru|mesajlar|mesaj', ['announcements', 'messages'], ['ogrenci', 'veli']],
        'bursluluk'  => ['Bursluluk', 'bursluluk', ['bursluluk'], []],
        'website'    => ['Web sitesi', 'website', ['website'], []],
        'ayarlar'    => ['Dönem, ders ve öğrenci tanımları', 'admin/(donemler|donem|dersler|ders|ogrenci-tanimlari)', ['settings'], []],
    ];

    // ── Saf yardımcılar ─────────────────────────────────────────────

    /** @return array{mode:string,sections:list<string>} */
    public static function parse(?string $value, string $roleName = ''): array
    {
        $free  = ['mode' => self::FREE, 'sections' => []];
        $value = trim((string) $value);
        if ($value === '' || $roleName === 'admin') {
            return $free;
        }
        if ($value === self::CLOSED) {
            return ['mode' => self::CLOSED, 'sections' => []];
        }
        if (!str_starts_with($value, self::LIMITED . ':')) {
            return $free;
        }
        $keys = array_values(array_intersect(array_keys(self::SECTIONS), explode(',', substr($value, strlen(self::LIMITED) + 1))));
        return $keys ? ['mode' => self::LIMITED, 'sections' => $keys] : $free;
    }

    /** Bu rol ailesinde anlamı olan bölümler. @return list<string> */
    public static function sectionsFor(string $family): array
    {
        if (!in_array($family, ['ogrenci', 'veli'], true)) {
            return array_keys(self::SECTIONS);
        }
        return array_keys(array_filter(self::SECTIONS, static fn (array $s): bool => in_array($family, $s[3], true)));
    }

    /**
     * Form girdisi → saklanacak değer.
     * @return array{0:?string,1:?string} [kolon değeri, hata]
     */
    public static function fromInput(string $mode, array $sections, string $family): array
    {
        if ($family === 'admin' || $mode === self::FREE || $mode === '') {
            return [null, null];
        }
        if ($mode === self::CLOSED) {
            return [self::CLOSED, null];
        }
        if ($mode !== self::LIMITED) {
            return [null, 'Telefondan kullanım seçeneği geçersiz.'];
        }
        $keys = array_values(array_intersect(self::sectionsFor($family), array_map('strval', array_filter($sections, 'is_scalar'))));
        return $keys
            ? [self::LIMITED . ':' . implode(',', $keys), null]
            : [null, 'Telefondan kullanım «Kısıtlı» için telefonda kapatılacak en az bir bölüm işaretleyin.'];
    }

    /** Adresin bölümü (/panel/... biçiminde, sorgu dizesiz); bölümü yoksa null (her zaman açık). */
    public static function sectionOf(string $path): ?string
    {
        $path = '/' . trim((string) strtok($path, '?'), '/');
        foreach (self::SECTIONS as $key => $s) {
            if (preg_match('#^/panel/(?:' . $s[1] . ')(?:/|$)#u', $path)) {
                return $key;
            }
        }
        return null;
    }

    /** Yetkinin bölümü (ör. finance_read → finans). */
    public static function sectionOfPermission(string $slug): ?string
    {
        foreach (self::SECTIONS as $key => $s) {
            foreach ($s[2] as $module) {
                if (str_starts_with($slug, $module . '_')) {
                    return $key;
                }
            }
        }
        return null;
    }

    /** Telefon/tablet mi? (biri bile telefon diyorsa evet) */
    public static function looksMobile(string $userAgent, bool $touch): bool
    {
        return $touch || PinLock::isMobileUserAgent($userAgent);
    }

    /** Listede gösterilecek kısa metin; serbestse null. */
    public static function badge(?string $value, string $roleName = ''): ?string
    {
        $p = self::parse($value, $roleName);
        return match ($p['mode']) {
            self::CLOSED  => 'Telefon kapalı',
            self::LIMITED => 'Telefonda kısıtlı',
            default       => null,
        };
    }

    /** @return list<string> kapalı bölümlerin adları */
    public static function sectionLabels(array $keys): array
    {
        return array_map(static fn (string $k): string => self::SECTIONS[$k][0], $keys);
    }

    // ── İstek durumu ────────────────────────────────────────────────

    /** Bu istek telefondan/tabletten mi geliyor? */
    public static function isMobileRequest(): bool
    {
        return self::looksMobile((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), ($_COOKIE[self::COOKIE] ?? '') === '1')
            || !PinLock::isDesktopSession();
    }

    /** Oturumdaki kullanıcının ayarı (cihazdan bağımsız); taklit oturumunda her zaman serbest. */
    public static function setting(): array
    {
        $a = $_SESSION['auth'] ?? [];
        if (!is_array($a) || !empty($_SESSION['impersonator']['id'])) {
            return ['mode' => self::FREE, 'sections' => []];
        }
        return self::parse($a['mobile_access'] ?? null, (string) ($a['role_name'] ?? ''));
    }

    public static function isRestricted(): bool
    {
        return self::setting()['mode'] !== self::FREE;
    }

    /** Giriş anında: bu hesap bu cihazdan giremez mi? (çerez değil, formun o anda bildirdiği dokunmatik bilgisi) */
    public static function blocksLogin(array $user): bool
    {
        return self::parse($user[self::COLUMN] ?? null, (string) ($user['role_name'] ?? ''))['mode'] === self::CLOSED
            && self::looksMobile((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), (string) ($_POST['bt_touch'] ?? '0') === '1');
    }

    /** Açık oturum bu cihazda kapatılmalı mı? */
    public static function blocksSession(): bool
    {
        return self::setting()['mode'] === self::CLOSED && self::isMobileRequest();
    }

    public static function closesSection(?string $section): bool
    {
        if ($section === null) {
            return false;
        }
        $s = self::setting();
        return $s['mode'] === self::LIMITED && in_array($section, $s['sections'], true) && self::isMobileRequest();
    }

    public static function closesPath(string $path): bool
    {
        return self::isRestricted() && self::closesSection(self::sectionOf($path));
    }

    public static function closesPermission(string $slug): bool
    {
        return self::isRestricted() && self::closesSection(self::sectionOfPermission($slug));
    }

    // ── AuthMiddleware kancası ──────────────────────────────────────

    /** Kapalı hesabın telefon oturumunu bitirir, kapalı bölüme gelen isteği geri çevirir. */
    public static function guard(): void
    {
        if (!self::isRestricted()) {
            return;
        }
        $url  = trim((string) ($_GET['url'] ?? ''), '/');
        $path = '/panel' . ($url !== '' ? '/' . $url : '');
        $base = defined('APP_BASE') ? APP_BASE : '';

        if (self::blocksSession()) {
            if ($path === '/panel/cikis') {
                return;
            }
            if (PinLock::isSpeculative()) {
                PinLock::refuseSpeculative();
            }
            AuditService::log('MOBILE_BLOCKED', 'auth', 'user', (int) ($_SESSION['auth']['id'] ?? 0));
            Auth::logout();
            self::reject(401, self::LOGIN_MESSAGE, $base . '/panel/giris?mobil=1');
        }
        if (self::closesPath($path)) {
            self::reject(403, 'Bu bölüm telefondan kapalı; bilgisayardan açabilirsiniz.', $base . '/panel/yetkisiz?neden=mobil', false);
        }
    }

    private static function reject(int $status, string $message, string $redirect, bool $jsonRedirect = true): never
    {
        if (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $message, 'message' => $message] + ($jsonRedirect ? ['redirect' => $redirect] : []), JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: ' . $redirect);
        exit;
    }

    // ── Migrasyon ───────────────────────────────────────────────────

    public static function ready(\PDO $db): bool
    {
        try {
            return SchemaCache::columnExists($db, 'users', self::COLUMN);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function apply(\PDO $db): string
    {
        if (self::ready($db)) {
            return 'Telefondan kullanım ayarı zaten hazır.';
        }
        $db->exec('ALTER TABLE users ADD COLUMN ' . self::COLUMN . ' VARCHAR(300) NULL DEFAULT NULL');
        SchemaCache::forget();
        return 'users.' . self::COLUMN . ' kolonu eklendi; bütün hesaplar «Serbest» başlar.';
    }
}
