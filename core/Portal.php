<?php
/**
 * Portal — 4+1 Portal Altyapısı Yardımcı Sınıfı
 *
 * Sistemdeki 4+1 portal tiplerini (Süper Admin + İdareci, Öğretmen, Öğrenci, Veli),
 * rol→portal eşlemelerini ve varsayılan dashboard yollarını merkezi olarak yönetir.
 */
class Portal
{
    public const SUPER_ADMIN = 'super_admin';
    public const IDARECI     = 'idareci';
    public const OGRETMEN    = 'ogretmen';
    public const OGRENCI     = 'ogrenci';
    public const VELI        = 'veli';

    /** @var array<string, string> */
    private const PORTALS = [
        self::SUPER_ADMIN => 'Süper Admin',
        self::IDARECI     => 'İdareci Ekranı',
        self::OGRETMEN    => 'Öğretmen Ekranı',
        self::OGRENCI     => 'Öğrenci Ekranı',
        self::VELI        => 'Veli Ekranı',
    ];

    /** @var array<string, string> */
    private const KNOWN_DASHBOARDS = [
        'admin'     => '/panel/super-admin',
        'yonetici'  => '/panel/yonetici',
        'muhasebe'  => '/panel/muhasebe',
        'kurucu'    => '/panel/kurucu',
        'ortak'     => '/panel/kurucu', // geçiş uyumluluğu (merge_ortak_kurucu migrasyonu öncesi)
        'rehberlik' => '/panel/rehberlik',
        'ogretmen'  => '/panel/ogretmen',
        'ogrenci'   => '/panel/ogrenci-panel',
        'veli'      => '/panel/veli',
    ];

    /**
     * Sistemde tanımlı tüm portalları [slug => label] biçiminde döndürür.
     *
     * @return array<string, string>
     */
    public static function allPortals(): array
    {
        return self::PORTALS;
    }

    /**
     * Verilen portal slug'ının geçerli olup olmadığını kontrol eder.
     */
    public static function isValid(?string $portal): bool
    {
        return $portal !== null && $portal !== '' && array_key_exists($portal, self::PORTALS);
    }

    /**
     * Rol adı (ve varsa DB'den gelen portal_type) için aktif portal tipini belirler.
     * DB sütunu henüz yoksa veya geçersizse rol adından geriye uyumlu türetir.
     */
    public static function forRole(string $role, ?string $dbPortalType = null): string
    {
        if (self::isValid($dbPortalType)) {
            return $dbPortalType;
        }

        return match ($role) {
            'admin'    => self::SUPER_ADMIN,
            'ogretmen' => self::OGRETMEN,
            'ogrenci'  => self::OGRENCI,
            'veli'     => self::VELI,
            default    => self::IDARECI,
        };
    }

    /**
     * Portal slug'ı için okunabilir Türkçe etiket döndürür.
     */
    public static function label(string $portal): string
    {
        return self::PORTALS[$portal] ?? $portal;
    }

    /**
     * Rol ve portal tipine göre varsayılan dashboard URL yolunu döndürür.
     */
    public static function defaultDashboard(string $role, ?string $portalType = null): string
    {
        if (isset(self::KNOWN_DASHBOARDS[$role])) {
            return self::KNOWN_DASHBOARDS[$role];
        }

        $resolvedPortal = self::forRole($role, $portalType);

        return match ($resolvedPortal) {
            self::SUPER_ADMIN => '/panel/super-admin',
            self::OGRETMEN    => '/panel/ogretmen',
            self::OGRENCI     => '/panel/ogrenci-panel',
            self::VELI        => '/panel/veli',
            default           => '/panel/yonetici',
        };
    }
}
