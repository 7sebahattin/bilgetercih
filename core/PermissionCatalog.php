<?php
/**
 * PermissionCatalog — Merkezi Yetki Kataloğu, Türkçe Etiketler ve Varsayılan Dağıtım (v59)
 *
 * Roller & Yetkiler, Kullanıcı Yetki İstisnaları ve Migrasyon Merkezi tek kaynaktan beslenir.
 */
class PermissionCatalog
{
    public const SETTINGS_KEY = 'rbac_v59_defaults_applied';

    /** Modüllerin ekrandaki sırası ve Türkçe başlıkları */
    public const MODULE_LABELS = [
        'students'      => 'Öğrenci Yönetimi',
        'on_kayit'      => 'Ön Kayıt',
        'teachers'      => 'Öğretmenler',
        'classes'       => 'Sınıf / Şube Yönetimi',
        'schedule'      => 'Haftalık Ders Programı',
        'dp'            => 'Ders Programı Modülü',
        'etut'          => 'Birebir / Etüt',
        'attendance'    => 'Devamsızlık / Yoklama',
        'assignments'   => 'Ödevler',
        'exams'         => 'Sınavlar',
        'bursluluk'     => 'Bursluluk Sistemi',
        'guidance'      => 'Rehberlik',
        'finance'       => 'Finans & Tahsilat',
        'expenses'      => 'Giderler',
        'salaries'      => 'Maaşlar',
        'reports'       => 'Raporlar',
        'announcements' => 'Duyurular',
        'messages'      => 'Mesajlar',
        'sms'           => 'SMS / WhatsApp',
        'website'       => 'Web Sitesi',
        'users'         => 'Kullanıcı Yönetimi',
        'roles'         => 'Rol Yönetimi',
        'settings'      => 'Dönem Yönetimi',
    ];

    /** Kullanıcı yetki istisnaları modalı için modül ikonları */
    public const MODULE_ICONS = [
        'students'      => '👤',
        'on_kayit'      => '📋',
        'teachers'      => '👨‍🏫',
        'classes'       => '🏫',
        'schedule'      => '📅',
        'dp'            => '🗓️',
        'etut'          => '🎯',
        'attendance'    => '✅',
        'assignments'   => '📚',
        'exams'         => '📝',
        'bursluluk'     => '🎓',
        'guidance'      => '💙',
        'finance'       => '💰',
        'expenses'      => '🧾',
        'salaries'      => '💵',
        'reports'       => '📊',
        'announcements' => '📢',
        'messages'      => '✉️',
        'sms'           => '💬',
        'website'       => '🌐',
        'users'         => '👥',
        'roles'         => '🔒',
        'settings'      => '⚙️',
    ];

    /** Tüm aksiyon anahtarlarının Türkçe karşılıkları */
    public const ACTION_LABELS = [
        'read'           => 'Gör',
        'create'         => 'Ekle',
        'update'         => 'Düzenle',
        'delete'         => 'Sil',
        'export'         => 'Dışa Aktar',
        'import'         => 'Excel Yükle',
        'print'          => 'Yazdır',
        'convert'        => 'Kayda Aktar',
        'sms'            => 'SMS Gönder',
        'send'           => 'Gönder',
        'templates'      => 'Şablonlar',
        'confidential'   => 'Gizli Not',
        'receipt'        => 'Makbuz',
        'publish'        => 'Yayınla',
        'password_share' => 'Şifre Paylaş',
        'history'        => 'İşlem Geçmişi',
        'price_edit'     => 'Fiyat Değiştir',
        'payment_void'   => 'Tahsilat İptal',
        'refund'         => 'İade',
        'cash_close'     => 'Gün Sonu Kapat',
        'cash_reopen'    => 'Gün Sonu Aç',
        'close'          => 'Kayıt Kapat',
        'cash_handover'  => 'Kasa Devri & Kör Sayım',
        'cash_month'     => 'Kasa Ayını Kapat / Aç',
        'contract_print' => 'Sözleşme Yazdır (açık TC)',
        'rollover'       => 'Dönem Devri (toplu aktarma)',
        'missing'        => 'Alınmayan Yoklamalar',
        'settings'       => 'Ayarlar',
    ];

    /** Standart 4 CRUD aksiyonlu modüller */
    private const CRUD_MODULES = [
        'students', 'on_kayit', 'teachers', 'classes', 'schedule', 'etut',
        'attendance', 'assignments', 'exams', 'bursluluk', 'guidance',
        'finance', 'expenses', 'salaries', 'reports', 'announcements',
        'messages', 'website', 'users', 'roles', 'settings',
    ];

    /** Ek / kritik sayfa içi buton yetkileri */
    private const EXTRA_PERMS = [
        ['students',   'export',         'Öğrenci Yönetimi — Excel Dışa Aktar'],
        ['students',   'import',         'Öğrenci Yönetimi — Excel İçe Aktar / Eşleştir'],
        ['on_kayit',   'convert',        'Ön Kayıt — Resmi Kayıt Aç'],
        ['teachers',   'password_share', 'Öğretmenler — Geçici Şifre Paylaş'],
        ['bursluluk',  'import',         'Bursluluk — Excel İçe Aktar'],
        ['bursluluk',  'export',         'Bursluluk — Başvuruları Dışa Aktar'],
        ['bursluluk',  'convert',        'Bursluluk — Kesin Kayda Çevir'],
        ['attendance', 'sms',            'Yoklama — Veliye SMS Gönder'],
        ['attendance', 'missing',        'Yoklama — Alınmayan Yoklamalar & Öğretmeni Uyar'],
        ['guidance',   'confidential',   'Rehberlik — Gizli Notları Gör'],
        ['finance',    'receipt',        'Finans — Makbuz Oluştur / Yazdır'],
        ['finance',    'close',          'Finans — Öğrenci Hesabı / Sözleşme Kapat'],
        ['finance',    'export',         'Finans — Kasa / Borçlu / Tahsilat Dışa Aktar'],
        ['finance',    'cash_handover',  'Finans — Kasa Devrini Teslim Al / Kör Sayım Ayarı'],
        ['finance',    'cash_month',     'Finans — Kasa Ayını Kapat / Yeniden Aç'],
        ['finance',    'contract_print', 'Finans — Kayıt Sözleşmesini Yazdır (TC ve telefon açık görünür)'],
        ['dp',         'delete',         'Ders Programı Modülü — Yedek / Sürüm Sil'],
        ['settings',   'rollover',       'Dönem Yönetimi — Dönem Devri (şube kopyalama, öğrencileri toplu aktarma)'],
        ['reports',    'export',         'Raporlar — Dışa Aktar'],
        ['sms',        'read',           'SMS / WhatsApp — Logları Görüntüle'],
        ['sms',        'send',           'SMS / WhatsApp — Mesaj Gönder'],
        ['sms',        'templates',      'SMS / WhatsApp — Şablon Yönetimi'],
        ['sms',        'delete',         'SMS / WhatsApp — Şablon Sil'],
        ['sms',        'settings',       'SMS / WhatsApp — Sağlayıcı Ayarları'],
        ['etut',       'settings',       'Birebir / Etüt — Ayarlar'],
    ];

    /**
     * Yeni oluşturulan yetkiler için başlangıç rol atamaları.
     * Yalnızca yetki ilk kez eklendiğinde (veya v59 tek seferlik senkronizasyonunda) uygulanır.
     */
    public const NEW_PERM_DEFAULTS = [
        'students_export'         => ['yonetici'],
        'students_import'         => ['yonetici'],
        'on_kayit_read'           => ['yonetici', 'muhasebe'],
        'on_kayit_create'         => ['yonetici', 'muhasebe'],
        'on_kayit_update'         => ['yonetici', 'muhasebe'],
        'on_kayit_delete'         => ['yonetici'],
        'on_kayit_convert'        => ['yonetici', 'muhasebe'],
        'teachers_read'           => ['yonetici'],
        'teachers_create'         => ['yonetici'],
        'teachers_update'         => ['yonetici'],
        'teachers_delete'         => ['yonetici'],
        'teachers_password_share' => ['yonetici'],
        'sms_read'                => ['yonetici'],
        'sms_send'                => ['yonetici'],
        'sms_templates'           => ['yonetici'],
        'sms_settings'            => ['yonetici'],
        'etut_settings'           => ['yonetici'],
        'bursluluk_export'        => ['yonetici', 'kurucu', 'rehberlik'],
        'finance_receipt'         => ['yonetici', 'muhasebe'],
        'finance_close'           => ['yonetici', 'muhasebe'],
        'finance_export'          => ['yonetici', 'muhasebe', 'kurucu'],
        'reports_export'          => ['yonetici', 'muhasebe', 'kurucu'],
        'guidance_confidential'   => ['rehberlik'],
        'attendance_sms'          => ['yonetici'],
        'attendance_missing'      => ['yonetici', 'muhasebe'],
        'finance_cash_handover'   => ['yonetici'],
        'finance_cash_month'      => ['yonetici'],
        'finance_contract_print'  => ['yonetici', 'muhasebe', 'kurucu'],
        'settings_rollover'       => ['yonetici'],
        'dp_delete'               => ['yonetici'],
        'sms_delete'              => ['yonetici'],
    ];

    /**
     * Var olan bir ekranın yetkisi SONRADAN ayrıldıysa eski kural (v85): yetki => [rol ailesi => o ailede eskiden aranan
     * yetki; null = yalnız rol yeterdi]. İki işi vardır: (1) kart çalışıp yetki satırı oluşana kadar allows() eski
     * kuralı uygular, (2) satır oluşurken yalnız o gün erişimi olan rollere (klonlanan özel roller dahil) verilir;
     * böylece kart kimseden erişim almaz, kimseye yeni erişim açmaz.
     */
    public const SPLIT_FROM = [
        'attendance_missing'    => ['yonetici' => 'attendance_read', 'muhasebe' => null],
        'finance_cash_handover' => ['yonetici' => 'finance_read'],
        'finance_cash_month'    => ['yonetici' => 'finance_read'],
        // v88: sayfa içindeki hassas işlemler
        'finance_contract_print' => ['yonetici' => 'finance_read', 'muhasebe' => 'finance_read', 'kurucu' => 'finance_read'],
        'settings_rollover'      => ['yonetici' => 'settings_read'],
        // v95: silme yalnız müdürde (kullanıcı kararı); eskiden yayınlama yetkisiyle siliniyordu
        'dp_delete'              => ['yonetici' => 'dp_publish'],
    ];

    private const ALL_FAMILIES = ['yonetici', 'muhasebe', 'kurucu', 'rehberlik', 'ogretmen', 'ogrenci', 'veli'];
    private const FIN3  = ['yonetici', 'muhasebe', 'kurucu'];
    private const BURS5 = ['yonetici', 'muhasebe', 'rehberlik', 'ogretmen', 'kurucu'];

    /**
     * Yetki hangi rol ailesinde GERÇEKTEN bir şey açar? (v85) Boş liste = kodda hiçbir ekran bu yetkiyi okumaz.
     * Roller ekranı ve kullanıcı istisnaları ekranı olmayan yetkiyi buradan bilip göstermez. «yonetici» yazan her satır
     * bütün personel rollerini kapsar (Auth::gateRoles, v91). Listede olmayan yetki
     * (bilinmeyen) etkili sayılır. test_all.php 71. bölüm listeyi route'lar + denetleyicilerle karşılaştırır.
     */
    public const EFFECTIVE = [
        'students_read' => ['yonetici', 'rehberlik', 'ogretmen', 'muhasebe', 'kurucu', 'veli'],
        'students_create' => ['yonetici', 'muhasebe'],
        'students_update' => ['yonetici', 'muhasebe'],
        'students_delete' => ['yonetici'], // öğrenci tanımı silme (v95)
        'students_export' => ['yonetici'],
        'students_import' => ['yonetici'],
        'students_history' => self::FIN3,
        'on_kayit_read' => ['yonetici'], 'on_kayit_create' => ['yonetici'], 'on_kayit_update' => ['yonetici'],
        'on_kayit_delete' => ['yonetici'], 'on_kayit_convert' => ['yonetici'],
        'teachers_read' => ['yonetici'], 'teachers_create' => ['yonetici'], 'teachers_update' => ['yonetici'],
        'teachers_delete' => [],
        'teachers_password_share' => ['yonetici'],
        'classes_read' => ['yonetici', 'ogretmen', 'ogrenci'],
        'classes_create' => ['yonetici'], 'classes_update' => ['yonetici'], 'classes_delete' => ['yonetici'],
        'schedule_read' => ['yonetici', 'ogretmen', 'ogrenci', 'veli'],
        'schedule_create' => ['yonetici'], 'schedule_delete' => ['yonetici'],
        'schedule_update' => [],
        'dp_read' => ['yonetici'], 'dp_update' => ['yonetici'], 'dp_publish' => ['yonetici'], 'dp_delete' => ['yonetici'],
        'etut_read' => ['yonetici', 'rehberlik', 'ogretmen', 'ogrenci', 'veli', 'kurucu'],
        'etut_create' => ['yonetici', 'rehberlik', 'ogretmen', 'ogrenci'],
        'etut_update' => ['yonetici', 'rehberlik', 'ogretmen'],
        'etut_delete' => ['yonetici', 'rehberlik', 'ogretmen', 'ogrenci'],
        'etut_settings' => ['yonetici'],
        'attendance_read' => ['yonetici', 'rehberlik', 'ogretmen', 'ogrenci', 'veli'],
        'attendance_create' => ['yonetici', 'ogretmen'],
        'attendance_update' => [], 'attendance_delete' => [],
        'attendance_sms' => ['yonetici', 'rehberlik'],
        'attendance_missing' => ['yonetici', 'muhasebe'],
        'assignments_read' => ['yonetici', 'ogretmen', 'ogrenci'],
        'assignments_create' => ['yonetici', 'ogretmen'], 'assignments_update' => ['yonetici', 'ogretmen'],
        'assignments_delete' => ['yonetici', 'ogretmen'],
        'exams_read' => ['ogrenci'],
        'exams_create' => [], 'exams_update' => [], 'exams_delete' => [],
        'bursluluk_read' => self::BURS5, 'bursluluk_update' => self::BURS5, 'bursluluk_delete' => self::BURS5,
        'bursluluk_import' => self::BURS5, 'bursluluk_export' => self::BURS5,
        'bursluluk_create' => [],
        'bursluluk_convert' => ['yonetici', 'muhasebe'],
        'guidance_read' => ['yonetici', 'rehberlik', 'ogrenci', 'veli'],
        'guidance_create' => ['yonetici', 'rehberlik', 'ogretmen'],
        'guidance_update' => ['yonetici', 'rehberlik'], 'guidance_delete' => ['yonetici', 'rehberlik'],
        'guidance_confidential' => ['yonetici', 'rehberlik', 'ogretmen'],
        'finance_read' => ['yonetici', 'muhasebe', 'kurucu', 'veli'],
        'finance_create' => self::FIN3, 'finance_update' => self::FIN3, 'finance_delete' => self::FIN3,
        'finance_receipt' => self::FIN3, 'finance_close' => self::FIN3, 'finance_export' => self::FIN3,
        'finance_price_edit' => self::FIN3, 'finance_payment_void' => self::FIN3, 'finance_refund' => self::FIN3,
        'finance_cash_close' => self::FIN3, 'finance_cash_reopen' => self::FIN3,
        'finance_cash_handover' => ['yonetici'], 'finance_cash_month' => ['yonetici'],
        'finance_contract_print' => self::FIN3,
        'finance_settings' => ['yonetici', 'muhasebe'], 'finance_sms' => self::FIN3,
        'expenses_read' => self::FIN3, 'expenses_create' => self::FIN3, 'expenses_update' => self::FIN3, 'expenses_delete' => self::FIN3,
        'salaries_read' => ['yonetici', 'muhasebe'], 'salaries_create' => ['yonetici', 'muhasebe'],
        'salaries_update' => ['yonetici', 'muhasebe'], 'salaries_delete' => ['yonetici', 'muhasebe'],
        'reports_read' => ['yonetici', 'muhasebe', 'kurucu', 'ogrenci'],
        'reports_create' => [], 'reports_update' => [], 'reports_delete' => [],
        'reports_export' => self::FIN3,
        'announcements_read' => self::ALL_FAMILIES,
        'announcements_create' => ['yonetici', 'ogretmen'], 'announcements_update' => ['yonetici', 'ogretmen'],
        'announcements_delete' => ['yonetici'],
        // Mesajlar yalnız Süper Admin'dedir (v95, kullanıcı kararı)
        'messages_read' => [], 'messages_create' => [], 'messages_update' => [], 'messages_delete' => [],
        'sms_read' => ['yonetici'], 'sms_send' => ['yonetici'], 'sms_templates' => ['yonetici'], 'sms_settings' => ['yonetici'],
        'sms_delete' => ['yonetici'],
        'website_read' => ['yonetici'], 'website_create' => ['yonetici'], 'website_update' => ['yonetici'], 'website_delete' => ['yonetici'],
        // Kullanıcı ve rol yönetimi yalnız Süper Admin'dedir (v14): devredilemez
        'users_read' => [], 'users_create' => [], 'users_update' => [], 'users_delete' => [],
        'roles_read' => [], 'roles_create' => [], 'roles_update' => [], 'roles_delete' => [],
        'settings_rollover' => ['yonetici'],
        'settings_read' => ['yonetici'], 'settings_create' => ['yonetici'], 'settings_update' => ['yonetici'], 'settings_delete' => ['yonetici'],
    ];

    /** Kodda hiçbir ekranın okumadığı yetki mi? (ekranda gösterilmez, kayıtlı ataması korunur) */
    public static function isUnused(string $slug): bool
    {
        return (self::EFFECTIVE[$slug] ?? null) === [];
    }

    public static function isEffective(string $slug, string $family): bool
    {
        return !isset(self::EFFECTIVE[$slug]) || in_array($family, Auth::gateRoles(self::EFFECTIVE[$slug]), true);
    }

    /** Sonradan ayrılan yetki (SPLIT_FROM) var mı / kullanıcıda açık mı? Satır yokken eski kural geçerlidir. */
    public static function allows(string $slug): bool
    {
        if (!isset(self::SPLIT_FROM[$slug]) || !Auth::check() || Auth::role() === 'admin' || self::exists($slug)) {
            return Auth::can($slug);
        }
        return self::legacyAllows($slug, Auth::family(), static fn (string $p): bool => Auth::can($p));
    }

    /** Eski kural (saf; test edilir). @param callable(string):bool $can */
    public static function legacyAllows(string $slug, string $family, callable $can): bool
    {
        if ($family === 'admin') {
            return true;
        }
        $from = self::SPLIT_FROM[$slug] ?? [];
        return array_key_exists($family, $from) && ($from[$family] === null || $can($from[$family]));
    }

    /** allows() değilse yetkisiz sayfası (AJAX'ta 403). */
    public static function requireNew(string $slug): void
    {
        if (!self::allows($slug)) {
            Auth::denyAccess();
        }
    }

    /** Yetki satırı veritabanında var mı? Yalnız olumlu sonuç oturumda saklanır (kart çalışınca hemen görülür). */
    private static function exists(string $slug): bool
    {
        if (!empty($_SESSION['perm_rows'][$slug])) {
            return true;
        }
        static $rows = null;
        if ($rows === null) {
            $rows = [];
            try {
                $in = implode(',', array_fill(0, count(self::SPLIT_FROM), '?'));
                $st = Database::getInstance()->getConnection()->prepare(
                    "SELECT CONCAT(module, '_', action) FROM permissions WHERE CONCAT(module, '_', action) IN ({$in})"
                );
                $st->execute(array_keys(self::SPLIT_FROM));
                $rows = array_flip($st->fetchAll(\PDO::FETCH_COLUMN));
            } catch (\Throwable $e) {
                $rows = [];
            }
        }
        if (isset($rows[$slug])) {
            $_SESSION['perm_rows'][$slug] = true;
            return true;
        }
        return false;
    }

    /** Katalogda olup veritabanında olmayan yetkiler (yalnız okur; Roller ekranı uyarısı). @return string[] */
    public static function missing(\PDO $db): array
    {
        try {
            $have = array_flip($db->query("SELECT CONCAT(module, '_', action) FROM permissions")->fetchAll(\PDO::FETCH_COLUMN));
        } catch (\Throwable $e) {
            return [];
        }
        return array_values(array_filter(
            array_map(static fn (array $c): string => $c[0] . '_' . $c[1], self::catalog()),
            static fn (string $s): bool => !isset($have[$s])
        ));
    }

    /**
     * Sonradan ayrılan yetki ilk oluştuğunda hangi rollere verilir? (saf; test edilir)
     * @param array<int,array{id:int|string,name:string,base_role?:?string,portal_type?:?string}> $roles
     * @param array<string,string[]> $roleSlugs rol adı => yetki kodları
     * @return int[] rol kimlikleri
     */
    public static function splitGrantRoles(string $slug, array $roles, array $roleSlugs): array
    {
        $ids = [];
        foreach ($roles as $r) {
            $name   = (string) $r['name'];
            $family = Auth::familyOf($name, $r['base_role'] ?? null, $r['portal_type'] ?? null);
            if ($family !== 'admin' && self::legacyAllows($slug, $family, static fn (string $p): bool => in_array($p, $roleSlugs[$name] ?? [], true))) {
                $ids[] = (int) $r['id'];
            }
        }
        return $ids;
    }

    /** Personel temel yetkileri bir kez uygulandı işareti (system_settings). */
    public const STAFF_BASELINE_KEY = 'rbac_v65_staff_baseline';

    /**
     * Temiz kurulum personel varsayılanları (v65). YALNIZ yapılandırılmamış (bu listedeki yetkilerin
     * hiçbirine sahip olmayan) personel rolüne ve yalnız bir kez (STAFF_BASELINE_KEY) uygulanır; yapılandırılmış rol değişmez,
     * hiçbir yetki silinmez. Süper Admin (admin) her kapıdan geçtiği için listede yoktur.
     */
    public const STAFF_BASELINE = [
        'yonetici' => [
            'students_read', 'students_create', 'students_update', 'students_delete', 'students_export', 'students_import',
            'teachers_read', 'teachers_create', 'teachers_update', 'teachers_delete', 'teachers_password_share',
            'classes_read', 'classes_create', 'classes_update', 'classes_delete',
            'schedule_read', 'schedule_create', 'schedule_update', 'schedule_delete',
            'attendance_read', 'attendance_create', 'attendance_update', 'attendance_delete', 'attendance_sms',
            'assignments_read', 'assignments_create', 'assignments_update', 'assignments_delete',
            'exams_read', 'exams_create', 'exams_update', 'exams_delete',
            'bursluluk_read', 'bursluluk_create', 'bursluluk_update', 'bursluluk_delete',
            'bursluluk_import', 'bursluluk_export', 'bursluluk_convert',
            'guidance_read', 'guidance_create', 'guidance_update',
            'finance_read', 'finance_create', 'finance_update', 'finance_receipt', 'finance_close', 'finance_export',
            'finance_cash_handover', 'finance_cash_month', 'attendance_missing', 'finance_contract_print', 'settings_rollover',
            'expenses_read', 'expenses_create', 'expenses_update', 'expenses_delete',
            'salaries_read', 'salaries_create', 'salaries_update', 'salaries_delete',
            'reports_read', 'reports_export',
            'announcements_read', 'announcements_create', 'announcements_update', 'announcements_delete',
            'website_read', 'website_create', 'website_update', 'website_delete',
            'sms_read', 'sms_send', 'sms_templates',
        ],
        'ogretmen' => [
            'students_read', 'classes_read', 'schedule_read',
            'attendance_read', 'attendance_create', 'attendance_update',
            'assignments_read', 'assignments_create', 'assignments_update', 'assignments_delete',
            'exams_read', 'announcements_read',
        ],
        'muhasebe' => [
            'students_read', 'students_update',
            'finance_read', 'finance_create', 'finance_update', 'finance_receipt', 'finance_close', 'finance_export',
            'expenses_read', 'expenses_create', 'expenses_update',
            'salaries_read', 'salaries_create', 'salaries_update',
            'reports_read', 'reports_export', 'announcements_read',
            'attendance_missing',
        ],
        'rehberlik' => [
            'students_read', 'classes_read', 'schedule_read', 'attendance_read', 'exams_read',
            'guidance_read', 'guidance_create', 'guidance_update', 'guidance_delete', 'guidance_confidential',
            'bursluluk_read', 'bursluluk_export', 'reports_read',
            'announcements_read',
        ],
        'kurucu' => [
            'students_read', 'finance_read', 'finance_export', 'expenses_read', 'salaries_read',
            'reports_read', 'reports_export', 'bursluluk_read', 'bursluluk_export',
            'announcements_read',
        ],
    ];

    /**
     * Rol başına sahip olunan yetki kodları (module_action). @return array<string,string[]>
     */
    public static function roleSlugs(\PDO $db): array
    {
        $out = [];
        try {
            foreach ($db->query("
                SELECT r.name, CONCAT(p.module, '_', p.action) AS slug
                FROM roles r
                JOIN role_permissions rp ON rp.role_id = r.id
                JOIN permissions p ON p.id = rp.permission_id
            ")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $out[(string) $row['name']][] = (string) $row['slug'];
            }
            foreach ($db->query("SELECT name FROM roles")->fetchAll(\PDO::FETCH_COLUMN) as $name) {
                $out[(string) $name] = $out[(string) $name] ?? [];
            }
        } catch (\Throwable $e) {
            return [];
        }
        return $out;
    }

    /**
     * Temel yetkiler verilecek roller (saf; test edilir). Rol «yapılandırılmamış» sayılır: tabloda var ve
     * temel listesindeki yetkilerin HİÇBİRİNE sahip değil (başka kartın verdiği tek tük yetki, ör. etüt
     * ya da finans v2, rolü yapılandırılmış yapmaz). Tabloda olmayan rol plana girmez.
     * @param array<string,string[]> $roleSlugs rol adı => sahip olunan yetki kodları
     * @return array<string,string[]>
     */
    public static function staffBaselinePlan(array $roleSlugs): array
    {
        $plan = [];
        foreach (self::STAFF_BASELINE as $role => $slugs) {
            if (array_key_exists($role, $roleSlugs) && array_intersect($slugs, $roleSlugs[$role]) === []) {
                $plan[$role] = $slugs;
            }
        }
        return $plan;
    }

    public static function isStaffBaselineApplied(\PDO $db): bool
    {
        try {
            $st = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
            $st->execute([self::STAFF_BASELINE_KEY]);
            return $st->fetchColumn() === '1';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * SQL ORDER BY FIELD(...) için sıralama listesi.
     */
    public static function actionOrderSql(): string
    {
        $ordered = array_keys(self::ACTION_LABELS);
        $quoted  = implode(',', array_map(static fn(string $a): string => "'" . $a . "'", $ordered));
        return "CASE WHEN FIELD(action,{$quoted}) = 0 THEN 999 ELSE FIELD(action,{$quoted}) END, action";
    }

    /**
     * Tüm standart + ek yetkileri [[module, action, label], ...] biçiminde döndürür.
     */
    public static function catalog(): array
    {
        $std = [
            'read'   => 'Görüntüle',
            'create' => 'Ekle',
            'update' => 'Düzenle',
            'delete' => 'Sil',
        ];
        $items = [];
        foreach (self::CRUD_MODULES as $mod) {
            $modLabel = self::MODULE_LABELS[$mod] ?? ucfirst($mod);
            foreach ($std as $act => $actLabel) {
                $items[] = [$mod, $act, "{$modLabel} — {$actLabel}"];
            }
        }
        foreach (self::EXTRA_PERMS as $extra) {
            $items[] = $extra;
        }
        return $items;
    }

    /**
     * permissions tablosundaki eksik satırları ekler (DML-only, try/catch korumalı).
     * Yeni eklenen yetkiler için varsayılan rollere atama yapar.
     *
     * @return int Eklenen yeni izin sayısı
     */
    public static function syncMissing(\PDO $db): int
    {
        $catalog = self::catalog();
        $existingSlugs = [];
        try {
            $existingSlugs = array_flip(
                $db->query("SELECT CONCAT(module, '_', action) FROM permissions")->fetchAll(\PDO::FETCH_COLUMN)
            );
        } catch (\Throwable $e) {
            return 0;
        }

        $roleIds = self::roleIdMap($db);
        $ins     = $db->prepare("INSERT IGNORE INTO permissions (module, action, label) VALUES (?, ?, ?)");
        $find    = $db->prepare("SELECT id FROM permissions WHERE module = ? AND action = ? LIMIT 1");
        $grant   = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
        $added   = 0;

        foreach ($catalog as [$mod, $act, $lbl]) {
            $slug = $mod . '_' . $act;
            if (isset($existingSlugs[$slug])) {
                continue;
            }
            try {
                $ins->execute([$mod, $act, $lbl]);
                if ($ins->rowCount() > 0) {
                    $added++;
                    $find->execute([$mod, $act]);
                    $pid = (int) ($find->fetchColumn() ?: 0);
                    if ($pid > 0 && isset(self::SPLIT_FROM[$slug])) {
                        $roles = $db->query('SELECT * FROM roles')->fetchAll(\PDO::FETCH_ASSOC);
                        foreach (self::splitGrantRoles($slug, $roles, self::roleSlugs($db)) as $rid) {
                            $grant->execute([$rid, $pid]);
                        }
                    } elseif ($pid > 0 && !empty(self::NEW_PERM_DEFAULTS[$slug])) {
                        foreach (self::NEW_PERM_DEFAULTS[$slug] as $rName) {
                            if (!empty($roleIds[$rName])) {
                                $grant->execute([$roleIds[$rName], $pid]);
                            }
                        }
                    }
                }
                $existingSlugs[$slug] = true;
            } catch (\Throwable $e) {
                // Ön-migrasyon şemalarında ENUM uyuşmazlığı varsa atla
            }
        }

        return $added;
    }

    /**
     * Migrasyon kartı (full_permissions) tarafından çalıştırılır:
     * 1) permissions.module / action ENUM ise VARCHAR(50) yapar
     * 2) Tüm katalog izinlerini ekler (+ yeni eklenenlere varsayılan rol ataması)
     * 3) Tek seferlik v59 varsayılanlarını uygular (Etüt, Öğrenci/Veli portal, Kurucu, Öğretmen Bursluluk kapalı)
     */
    public static function applyMigration(\PDO $db): string
    {
        $notes = [];
        // Temiz kurulum tespiti: bu çalıştırma bir şey vermeden ÖNCEKİ rol yetkileri
        $slugsBefore = self::isStaffBaselineApplied($db) ? [] : self::roleSlugs($db);

        // 1. ENUM → VARCHAR(50) dönüşümü (eski kurulumlarla uyumluluk)
        foreach (['module', 'action'] as $colName) {
            try {
                $st = $db->prepare("
                    SELECT DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = ?
                ");
                $st->execute([$colName]);
                $col = $st->fetch(\PDO::FETCH_ASSOC);
                if ($col && strtolower((string) $col['DATA_TYPE']) === 'enum') {
                    $nullSql = ($col['IS_NULLABLE'] ?? '') === 'YES' ? 'NULL' : 'NOT NULL';
                    $db->exec("ALTER TABLE permissions MODIFY `{$colName}` VARCHAR(50) {$nullSql}");
                    $notes[] = "permissions.{$colName} VARCHAR(50) yapıldı";
                }
            } catch (\Throwable $e) {
            }
        }

        // 2. Eksik izinleri ekle
        $added = self::syncMissing($db);
        if ($added > 0) {
            $notes[] = "{$added} yeni izin kaydı eklendi";
        }

        // 3. Tek seferlik v59 rol varsayılanları
        if (!self::isV59DefaultsApplied($db)) {
            $roleIds = self::roleIdMap($db);
            $permIds = self::permIdMap($db);
            $grant   = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");

            $grantList = static function (string $roleName, array $slugs) use ($roleIds, $permIds, $grant): int {
                $rid = $roleIds[$roleName] ?? 0;
                if (!$rid) {
                    return 0;
                }
                $cnt = 0;
                foreach ($slugs as $slug) {
                    $pid = $permIds[$slug] ?? 0;
                    if ($pid) {
                        $grant->execute([$rid, $pid]);
                        if ($grant->rowCount() > 0) {
                            $cnt++;
                        }
                    }
                }
                return $cnt;
            };

            $grantedCount = 0;

            // 3a. Yeni yetkiler için varsayılan roller (izin daha önce eklenmiş ama atanmamışsa)
            foreach (self::NEW_PERM_DEFAULTS as $slug => $rolesForSlug) {
                $pid = $permIds[$slug] ?? 0;
                if (!$pid) {
                    continue;
                }
                $cntStmt = $db->prepare("SELECT COUNT(*) FROM role_permissions WHERE permission_id = ?");
                $cntStmt->execute([$pid]);
                if ((int) $cntStmt->fetchColumn() === 0) {
                    foreach ($rolesForSlug as $rName) {
                        $grantedCount += $grantList($rName, [$slug]);
                    }
                }
            }

            // 3b. Birebir / Etüt — mevcut davranışını koru (henüz kimseye atanmamışsa)
            $etutReadPid = $permIds['etut_read'] ?? 0;
            $etutAssigned = 0;
            if ($etutReadPid > 0) {
                $st = $db->prepare("SELECT COUNT(*) FROM role_permissions WHERE permission_id = ?");
                $st->execute([$etutReadPid]);
                $etutAssigned = (int) $st->fetchColumn();
            }
            if ($etutAssigned === 0) {
                $grantedCount += $grantList('yonetici',  ['etut_read', 'etut_create', 'etut_update', 'etut_delete']);
                $grantedCount += $grantList('ogretmen',  ['etut_read', 'etut_create', 'etut_update', 'etut_delete']);
                $grantedCount += $grantList('rehberlik', ['etut_read', 'etut_create', 'etut_update', 'etut_delete']);
                $grantedCount += $grantList('kurucu',    ['etut_read']);
                $grantedCount += $grantList('ogrenci',   ['etut_read', 'etut_create']);
                $grantedCount += $grantList('veli',      ['etut_read']);
            }

            // 3c. Öğrenci & Veli portal alt sayfaları (varsayılan açık)
            $grantedCount += $grantList('ogrenci', [
                'classes_read', 'schedule_read', 'attendance_read', 'assignments_read',
                'reports_read', 'guidance_read', 'announcements_read', 'messages_read', 'messages_create',
            ]);
            $grantedCount += $grantList('veli', [
                'students_read', 'schedule_read', 'attendance_read', 'guidance_read',
                'finance_read', 'announcements_read', 'messages_read', 'messages_create',
            ]);

            // 3d. Kurucu iletişim (Duyurular & Mesajlar)
            $grantedCount += $grantList('kurucu', ['announcements_read', 'messages_read', 'messages_create']);

            // 3e. Bursluluk öğretmenlerde varsayılan KAPALI
            $ogretmenRid = $roleIds['ogretmen'] ?? 0;
            if ($ogretmenRid > 0) {
                $del = $db->prepare("
                    DELETE rp FROM role_permissions rp
                    JOIN permissions p ON p.id = rp.permission_id
                    WHERE rp.role_id = ? AND p.module = 'bursluluk'
                ");
                $del->execute([$ogretmenRid]);
                if ($del->rowCount() > 0) {
                    $notes[] = 'Öğretmen rolünden varsayılan Bursluluk yetkisi kapatıldı';
                }
            }

            if ($grantedCount > 0) {
                $notes[] = "{$grantedCount} varsayılan rol-yetki eşlemesi eklendi";
            }

            self::markV59DefaultsApplied($db);
            $notes[] = 'v59 yetki senkronizasyonu işaretlendi';
        }

        // 4. Temiz kurulum personel temel yetkileri (v65, tek seferlik; yalnız hiç yetkisi olmayan roller)
        if (!self::isStaffBaselineApplied($db)) {
            $roleIds = self::roleIdMap($db);
            $permIds = self::permIdMap($db);
            $grant   = $db->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
            $given   = [];
            foreach (self::staffBaselinePlan($slugsBefore) as $roleName => $slugs) {
                $rid = $roleIds[$roleName] ?? 0;
                if (!$rid) {
                    continue;
                }
                $cnt = 0;
                foreach ($slugs as $slug) {
                    if (!empty($permIds[$slug])) {
                        $grant->execute([$rid, $permIds[$slug]]);
                        $cnt += $grant->rowCount() > 0 ? 1 : 0;
                    }
                }
                if ($cnt > 0) {
                    $given[] = "{$roleName} ({$cnt})";
                }
            }
            self::markSetting($db, self::STAFF_BASELINE_KEY);
            $notes[] = $given !== []
                ? 'Yetkisi olmayan personel rollerine temel yetkiler verildi: ' . implode(', ', $given)
                : 'Personel temel yetkileri: tüm roller zaten yapılandırılmış, değişiklik yok';
        }

        if (class_exists('Auth', false)) {
            Auth::flushPermissionCache();
        }

        return !empty($notes) ? implode('; ', $notes) . '.' : 'Tüm izinler zaten güncel.';
    }

    public static function isV59DefaultsApplied(\PDO $db): bool
    {
        try {
            $st = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
            $st->execute([self::SETTINGS_KEY]);
            return $st->fetchColumn() === '1';
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function markSetting(\PDO $db, string $key): void
    {
        try {
            $db->prepare("
                INSERT INTO system_settings (setting_key, setting_value)
                VALUES (?, '1')
                ON DUPLICATE KEY UPDATE setting_value = '1'
            ")->execute([$key]);
        } catch (\Throwable $e) {
            error_log('PermissionCatalog::markSetting: ' . $e->getMessage());
        }
    }

    private static function markV59DefaultsApplied(\PDO $db): void
    {
        try {
            $st = $db->prepare("
                INSERT INTO system_settings (setting_key, setting_value)
                VALUES (?, '1')
                ON DUPLICATE KEY UPDATE setting_value = '1'
            ");
            $st->execute([self::SETTINGS_KEY]);
        } catch (\Throwable $e) {
            error_log('PermissionCatalog::markV59DefaultsApplied: ' . $e->getMessage());
        }
    }

    private static function roleIdMap(\PDO $db): array
    {
        $map = [];
        try {
            foreach ($db->query("SELECT id, name FROM roles")->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $map[(string) $r['name']] = (int) $r['id'];
            }
        } catch (\Throwable $e) {
        }
        return $map;
    }

    private static function permIdMap(\PDO $db): array
    {
        $map = [];
        try {
            foreach ($db->query("SELECT id, CONCAT(module, '_', action) AS slug FROM permissions")->fetchAll(\PDO::FETCH_ASSOC) as $p) {
                $map[(string) $p['slug']] = (int) $p['id'];
            }
        } catch (\Throwable $e) {
        }
        return $map;
    }
}
