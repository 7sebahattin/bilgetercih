<?php
/**
 * SystemSettings — Sistem Ayarları kataloğu ve tek okuma noktası (v32)
 *
 * `system_settings` tablosundaki ayarlar eskiden yalnız metin olarak saklanıyor, kodun büyük
 * bölümü onları hiç okumuyordu. Bu sınıf:
 *   - Sistem Ayarları ekranındaki her alanı tek katalogda tanımlar (tür, sınır, açıklama,
 *     nerede kullanıldığı),
 *   - eski kurulumdan gelen farklı adlı kayıtları (ör. "site_name" + etiket «Kurum Adı»)
 *     takma ad (alias) ya da etiket eşleşmesiyle aynı ayara bağlar — mevcut değer kaybolmaz,
 *   - `get()` ile tüm sisteme tek okuma noktası verir (istek içinde bir kez sorgulanır),
 *   - kaydetmeyi doğrulama + gizli alan (şifre/anahtar) koruması ile yapar.
 *
 * Gizli alanların (SMTP şifresi, Web Push özel anahtarı) değeri ekrana basılmaz, denetim
 * günlüğüne «***» yazılır; boş gönderilirse eski değer korunur.
 */
require_once __DIR__ . '/SchemaCache.php';

final class SystemSettings
{
    public const DEFAULT_INSTITUTION = 'Bilge Tercih Eğitim Kurumu';
    public const DEFAULT_TIMEZONE    = 'Europe/Istanbul';

    /** Kart sırası ve başlıkları */
    public const GROUPS = [
        'genel'    => ['Genel', 'Kurum bilgileri; makbuz, ekstre, yazdırma başlıkları, duyuru ve SMS metinlerinde kullanılır.'],
        'guvenlik' => ['Güvenlik', 'Giriş denemesi sınırı, PIN kilidi süresi ve «Beni hatırla» süresi.'],
        'mail'     => ['E-posta (SMTP)', 'Sistemin e-posta gönderebilmesi için SMTP hesabı ve bildirim adresi.'],
        'push'     => ['Anlık Bildirim (Web Push)', 'Panel bildirimlerinin telefona/bilgisayara da düşmesi.'],
        'yoklama'  => ['Yoklama', 'Veliye otomatik bildirim ve alınmayan yoklama hatırlatmaları.'],
    ];

    private static ?array $rows = null;
    private static ?array $sourceCache = null;

    // ----------------------------------------------------------------
    // KATALOG
    // ----------------------------------------------------------------

    /**
     * Ekranda yönetilen ayarlar.
     * type: text|tel|email|textarea|number|select|toggle|password|timezone|hidden
     */
    public static function catalog(): array
    {
        return [
            // ── Genel ───────────────────────────────────────────────
            'institution_name' => [
                'group' => 'genel', 'type' => 'text', 'label' => 'Kurum Adı',
                'default' => self::DEFAULT_INSTITUTION, 'max' => 150, 'required' => true,
                'help' => 'Makbuz, hesap ekstresi, yazdırılan belgeler, duyuru ve SMS hatırlatmalarında ({kurum}) görünür.',
                'aliases' => ['site_name', 'school_name', 'kurum_adi', 'app_name', 'company_name', 'institution_title', 'site_title'],
                'labels'  => ['kurum adı', 'kurum adi', 'okul adı', 'site adı', 'kurum ismi'],
            ],
            'institution_phone' => [
                'group' => 'genel', 'type' => 'tel', 'label' => 'Kurum Telefonu',
                'default' => '', 'max' => 30, 'placeholder' => '0242 000 00 00',
                'help' => 'Makbuz ve yazdırma başlıklarında görünür.',
                'aliases' => ['site_phone', 'school_phone', 'contact_phone', 'phone', 'kurum_telefonu', 'kurum_telefon'],
                'labels'  => ['kurum telefonu', 'telefon', 'iletişim telefonu'],
            ],
            'institution_email' => [
                'group' => 'genel', 'type' => 'email', 'label' => 'Kurum E-postası',
                'default' => '', 'max' => 150,
                'help' => 'Makbuz ve yazdırma başlıklarında görünür.',
                'aliases' => ['site_email', 'school_email', 'kurum_eposta'],
                'labels'  => ['kurum e-postası', 'kurum eposta', 'kurum e-posta'],
            ],
            'institution_address' => [
                'group' => 'genel', 'type' => 'textarea', 'label' => 'Kurum Adresi',
                'default' => '', 'max' => 300,
                'help' => 'Makbuz ve yazdırma başlıklarında görünür.',
                'aliases' => ['site_address', 'school_address', 'address', 'kurum_adresi'],
                'labels'  => ['adres', 'kurum adresi'],
            ],
            'institution_website' => [
                'group' => 'genel', 'type' => 'text', 'label' => 'Web Sitesi',
                'default' => 'bilgetercih.com', 'max' => 120,
                'help' => 'Yazdırılan belgelerin alt bilgisinde görünür.',
                'aliases' => ['site_url', 'website', 'web_site'],
                'labels'  => ['web sitesi', 'site adresi'],
            ],
            'timezone' => [
                'group' => 'genel', 'type' => 'timezone', 'label' => 'Saat Dilimi',
                'default' => self::DEFAULT_TIMEZONE,
                'help' => 'Panelde ve cron işlerinde tarih/saat bu dilime göre hesaplanır.',
                'aliases' => ['app_timezone', 'site_timezone', 'saat_dilimi', 'time_zone'],
                'labels'  => ['saat dilimi', 'zaman dilimi'],
            ],

            // ── Güvenlik ────────────────────────────────────────────
            'security_login_max_ip_fails' => [
                'group' => 'guvenlik', 'type' => 'number', 'label' => 'Aynı cihazdan en çok hatalı giriş',
                'default' => '5', 'min' => 3, 'max' => 50, 'suffix' => 'deneme',
                'help' => 'Aynı internet adresinden bu kadar hatalı denemeden sonra giriş geçici olarak engellenir.',
                'aliases' => ['max_login_attempts', 'login_max_attempts'],
                'labels'  => ['maksimum giriş denemesi', 'en fazla giriş denemesi', 'giriş deneme sınırı'],
            ],
            'security_login_max_user_fails' => [
                'group' => 'guvenlik', 'type' => 'number', 'label' => 'Aynı kullanıcı adına en çok hatalı giriş',
                'default' => '10', 'min' => 3, 'max' => 50, 'suffix' => 'deneme',
                'help' => 'Farklı cihazlardan da olsa aynı kullanıcı adına bu kadar hatalı denemede hesap geçici kilitlenir.',
            ],
            'security_login_window_minutes' => [
                'group' => 'guvenlik', 'type' => 'number', 'label' => 'Engel süresi',
                'default' => '15', 'min' => 5, 'max' => 240, 'suffix' => 'dakika',
                'help' => 'Hatalı denemeler bu süre içinde sayılır; engel de bu kadar sürer.',
                'aliases' => ['login_lockout_minutes', 'lockout_duration', 'lockout_minutes'],
                'labels'  => ['kilitlenme süresi', 'engel süresi'],
            ],
            'security_pin_idle_minutes' => [
                'group' => 'guvenlik', 'type' => 'number', 'label' => 'PIN kilidi için boşta kalma süresi',
                'default' => '5', 'min' => 2, 'max' => 60, 'suffix' => 'dakika',
                'help' => 'Masaüstünde personel paneli bu kadar süre kullanmazsa ekran PIN ile kilitlenir.',
                'aliases' => ['session_timeout', 'idle_timeout'],
                'labels'  => ['oturum zaman aşımı', 'boşta kalma süresi'],
            ],
            'security_remember_days' => [
                'group' => 'guvenlik', 'type' => 'number', 'label' => '«Beni hatırla» süresi',
                'default' => '30', 'min' => 1, 'max' => 90, 'suffix' => 'gün',
                'help' => 'Girişte «Beni hatırla» seçilirse cihaz bu kadar gün açık kalır. Yeni girişlerden itibaren geçerlidir.',
                'aliases' => ['remember_days', 'remember_me_days'],
            ],

            // ── E-posta ─────────────────────────────────────────────
            'contact_email' => [
                'group' => 'mail', 'type' => 'email', 'label' => 'Bildirim E-postası',
                'default' => '', 'max' => 150,
                'help' => 'Aşağıda açtığınız bildirimler (yeni geri bildirim, yeni bursluluk başvurusu) bu adrese gider.',
                'aliases' => ['admin_email', 'iletisim_eposta', 'notification_email'],
                'labels'  => ['iletişim e-postası', 'iletisim e-postasi', 'iletişim eposta', 'bildirim e-postası'],
            ],
            'smtp_host' => [
                'group' => 'mail', 'type' => 'text', 'label' => 'SMTP Sunucu',
                'default' => '', 'max' => 150, 'placeholder' => 'mail.bilgetercih.com',
                'aliases' => ['smtp_server', 'mail_host'],
                'labels'  => ['smtp sunucu', 'smtp sunucusu', 'smtp host'],
            ],
            'smtp_port' => [
                'group' => 'mail', 'type' => 'number', 'label' => 'SMTP Port',
                'default' => '587', 'min' => 1, 'max' => 65535,
                'help' => 'Genelde 587 (TLS) ya da 465 (SSL).',
                'aliases' => ['mail_port'],
                'labels'  => ['smtp port', 'smtp portu'],
            ],
            'smtp_secure' => [
                'group' => 'mail', 'type' => 'select', 'label' => 'Bağlantı Güvenliği',
                'default' => 'tls', 'options' => ['tls' => 'TLS (STARTTLS, port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'Şifresiz (önerilmez)'],
                'aliases' => ['smtp_encryption', 'mail_encryption'],
                'labels'  => ['smtp güvenlik', 'smtp şifreleme'],
            ],
            'smtp_user' => [
                'group' => 'mail', 'type' => 'text', 'label' => 'SMTP Kullanıcı',
                'default' => '', 'max' => 150, 'placeholder' => 'bilgi@bilgetercih.com',
                'aliases' => ['smtp_username', 'mail_username'],
                'labels'  => ['smtp kullanıcı', 'smtp kullanici', 'smtp kullanıcı adı'],
            ],
            'smtp_pass' => [
                'group' => 'mail', 'type' => 'password', 'label' => 'SMTP Şifresi', 'secret' => true,
                'default' => '', 'max' => 200,
                'help' => 'Güvenlik için ekranda gösterilmez. Değiştirmek için yeni şifreyi yazın; boş bırakırsanız eskisi kalır.',
                'aliases' => ['smtp_password', 'mail_password'],
                'labels'  => ['smtp şifre', 'smtp şifresi', 'smtp parola'],
            ],
            'smtp_from_email' => [
                'group' => 'mail', 'type' => 'email', 'label' => 'Gönderen Adresi',
                'default' => '', 'max' => 150,
                'help' => 'Boşsa SMTP kullanıcısı kullanılır.',
                'aliases' => ['mail_from', 'from_email'],
            ],
            'smtp_from_name' => [
                'group' => 'mail', 'type' => 'text', 'label' => 'Gönderen Adı',
                'default' => '', 'max' => 100,
                'help' => 'Boşsa kurum adı kullanılır.',
                'aliases' => ['mail_from_name', 'from_name'],
            ],
            'mail_notify_feedback' => [
                'group' => 'mail', 'type' => 'toggle', 'label' => 'Yeni geri bildirimi e-postayla bildir',
                'default' => '0',
            ],
            'mail_notify_bursluluk' => [
                'group' => 'mail', 'type' => 'toggle', 'label' => 'Yeni bursluluk başvurusunu e-postayla bildir',
                'default' => '0',
            ],

            // ── Web Push ────────────────────────────────────────────
            'web_push_enabled' => [
                'group' => 'push', 'type' => 'toggle', 'label' => 'Anlık bildirimleri aç',
                'default' => '0',
                'help' => 'Açıkken duyuru, mesaj, devamsızlık, ödev ve etüt bildirimleri, cihazında bildirime izin veren kullanıcıya telefon/bilgisayar bildirimi olarak da gider.',
            ],
            'web_push_public_key' => [
                'group' => 'push', 'type' => 'hidden', 'label' => 'Web Push Genel Anahtarı',
                'default' => '',
                'aliases' => ['vapid_public_key', 'push_public_key', 'webpush_public_key'],
                'labels'  => ['web push public key', 'web push genel anahtarı', 'vapid public key'],
            ],
            'web_push_private_key' => [
                'group' => 'push', 'type' => 'hidden', 'label' => 'Web Push Özel Anahtarı', 'secret' => true,
                'default' => '',
                'aliases' => ['vapid_private_key', 'push_private_key', 'webpush_private_key'],
                'labels'  => ['web push private key', 'web push özel anahtarı', 'vapid private key'],
            ],

            // ── Yoklama ─────────────────────────────────────────────
            'attendance_auto_sms' => [
                'group' => 'yoklama', 'type' => 'toggle', 'label' => 'Yoklamada veli SMS kutusu işaretli gelsin',
                'default' => '0',
                'help' => 'Açıkken yoklama formundaki «velilere SMS gönder» kutusu işaretli gelir; öğretmen kaldırmazsa «gelmedi» ve «geç» öğrencilerin velisine SMS gider (SMS servisi açık olmalı).',
            ],
            'attendance_reminders' => [
                'group' => 'yoklama', 'type' => 'toggle', 'label' => 'Alınmayan yoklama bildirimleri',
                'default' => '1',
                'help' => 'Yoklama alınmadıkça öğretmene 4 hatırlatma, sonra yönetici ve muhasebeye bildirim gider. Tatil günlerinde kapatın.',
            ],
        ];
    }

    /**
     * Başka ekranda yönetilen ya da sabit olan eski kayıtlar: Sistem Ayarları'nda alan olarak
     * gösterilmez, yönetildiği yere bağlantı verilir.
     */
    public static function isManagedElsewhere(string $key, string $group, string $label = ''): ?string
    {
        $g = strtolower($group);
        if ($g === 'sms' || str_starts_with($key, 'sms_') || str_starts_with($key, 'whatsapp_')) {
            return 'sms';
        }
        if ($g === 'bursluluk' || str_starts_with($key, 'bursluluk_')) {
            return 'bursluluk';
        }
        if ($key === 'academic_year') {
            return 'donem';
        }
        if (in_array($key, ['currency', 'default_currency', 'para_birimi', 'site_currency'], true)
            || self::normLabel($label) === 'para birimi') {
            return 'currency';
        }
        return null;
    }

    // ----------------------------------------------------------------
    // OKUMA
    // ----------------------------------------------------------------

    /** Tüm kayıtlar: key => ['value','label','group','secret'] (istek içinde bir kez). */
    public static function rows(?\PDO $db = null): array
    {
        if (self::$rows !== null) {
            return self::$rows;
        }
        self::$rows = [];
        try {
            $db = $db ?? Database::getInstance()->getConnection();
            // SELECT *: kurulumdan kuruluma kolonlar (setting_group, label, is_secret) değişebilir
            $st = $db->query('SELECT * FROM system_settings');
            foreach ($st ? $st->fetchAll(\PDO::FETCH_ASSOC) : [] as $r) {
                $k = (string) ($r['setting_key'] ?? '');
                if ($k === '') continue;
                self::$rows[$k] = [
                    'value'  => (string) ($r['setting_value'] ?? ''),
                    'label'  => (string) ($r['label'] ?? ''),
                    'group'  => (string) ($r['setting_group'] ?? ''),
                    'secret' => !empty($r['is_secret']),
                ];
            }
        } catch (\Throwable $e) {
            self::$rows = [];
        }
        return self::$rows;
    }

    /** Testler ve kayıt sonrası için önbelleği temizler (ya da elle doldurur). */
    public static function forget(?array $rows = null): void
    {
        self::$rows        = $rows;
        self::$sourceCache = null;
    }

    /** Türkçe duyarlı, noktalamasız küçük harf etiket. */
    public static function normLabel(string $s): string
    {
        $s = str_replace(['İ', 'I'], ['i', 'ı'], $s);
        $s = mb_strtolower($s, 'UTF-8');
        $s = str_replace(['_', '-', '.', ':', '/'], ' ', $s);
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        return trim($s);
    }

    /**
     * Bir katalog ayarının değerini hangi kayıttan okuduğumuzu bulur:
     * kendi adı → takma adlar → etiket eşleşmesi. Yoksa null.
     */
    public static function source(string $key): ?string
    {
        if (self::$sourceCache === null) {
            self::$sourceCache = self::buildSources();
        }
        return self::$sourceCache[$key] ?? null;
    }

    /** Katalog anahtarı → kaynak kayıt eşlemesi ve «emilen» (bir ayara bağlanan) kayıtlar. */
    private static function buildSources(): array
    {
        $rows    = self::rows();
        $catalog = self::catalog();
        $map     = [];
        foreach ($catalog as $key => $meta) {
            if (isset($rows[$key])) {
                $map[$key] = $key;
                continue;
            }
            foreach ($meta['aliases'] ?? [] as $a) {
                if (isset($rows[$a]) && !isset($catalog[$a])) {
                    $map[$key] = $a;
                    continue 2;
                }
            }
            $labels = $meta['labels'] ?? [];
            if ($labels) {
                foreach ($rows as $rk => $r) {
                    if (isset($catalog[$rk]) || $r['label'] === '') continue;
                    if (in_array(self::normLabel($r['label']), $labels, true)) {
                        $map[$key] = $rk;
                        continue 2;
                    }
                }
            }
        }
        return $map;
    }

    /**
     * Bir katalog ayarına bağlı (kendisi, takma adı ya da etiketi tutan) tüm eski kayıtlar.
     * Kayıtta hepsi aynı değere güncellenir; ekranda «tanınmayan» listesine düşmezler.
     */
    public static function linkedRows(string $key): array
    {
        $rows    = self::rows();
        $catalog = self::catalog();
        $meta    = $catalog[$key] ?? [];
        $out     = [];
        foreach ($rows as $rk => $r) {
            if ($rk === $key) { $out[] = $rk; continue; }
            if (isset($catalog[$rk])) continue;
            if (in_array($rk, $meta['aliases'] ?? [], true)
                || ($r['label'] !== '' && in_array(self::normLabel($r['label']), $meta['labels'] ?? [], true))) {
                $out[] = $rk;
            }
        }
        return $out;
    }

    /** Ayar değeri; boşsa varsayılan. */
    public static function get(string $key, ?string $default = null): string
    {
        $src = self::source($key);
        if ($src !== null) {
            $v = trim((string) (self::rows()[$src]['value'] ?? ''));
            if ($v !== '') {
                return $v;
            }
        }
        if ($default !== null) {
            return $default;
        }
        return (string) (self::catalog()[$key]['default'] ?? '');
    }

    /** Sayısal ayar, katalog sınırları içinde. */
    public static function int(string $key, ?int $default = null): int
    {
        $meta = self::catalog()[$key] ?? [];
        $def  = $default ?? (int) ($meta['default'] ?? 0);
        $raw  = self::get($key, (string) $def);
        if (!preg_match('/^\d+$/', $raw)) {
            return $def;
        }
        $v = (int) $raw;
        if (isset($meta['min']) && $v < (int) $meta['min']) return $def;
        if (isset($meta['max']) && $v > (int) $meta['max']) return $def;
        return $v;
    }

    public static function bool(string $key): bool
    {
        return in_array(strtolower(self::get($key, '0')), ['1', 'on', 'true', 'evet'], true);
    }

    /** Kurum bilgileri — makbuz, ekstre ve yazdırma başlıkları için tek kaynak. */
    public static function institution(): array
    {
        return [
            'name'    => self::get('institution_name'),
            'phone'   => self::get('institution_phone'),
            'email'   => self::get('institution_email'),
            'address' => self::get('institution_address'),
            'web'     => self::get('institution_website'),
        ];
    }

    /** Yazdırma şablonlarının kullandığı key=>value dizisine çözülmüş kurum bilgisini ekler. */
    public static function withInstitution(array $settings): array
    {
        $i = self::institution();
        $settings['institution_name']    = $i['name'];
        $settings['institution_phone']   = $i['phone'];
        $settings['institution_email']   = $i['email'];
        $settings['institution_address'] = $i['address'];
        $settings['institution_website'] = $i['web'];
        return $settings;
    }

    // ----------------------------------------------------------------
    // SAAT DİLİMİ
    // ----------------------------------------------------------------

    public static function timezone(): string
    {
        $tz = self::get('timezone', self::DEFAULT_TIMEZONE);
        return self::validTimezone($tz) ? $tz : self::DEFAULT_TIMEZONE;
    }

    public static function validTimezone(string $tz): bool
    {
        return $tz !== '' && in_array($tz, \DateTimeZone::listIdentifiers(), true);
    }

    /** PHP saat dilimini ayardan uygular; istenirse MySQL oturumunu da eşitler. Hata yutulur. */
    /**
     * PHP saat dilimini ayara çeker. MySQL oturum saati panel/index.php ve cron'da hemen
     * ardından `SET time_zone = date('P')` ile bu dilime eşitlenir (v33).
     */
    public static function applyTimezone(?\PDO $db = null): void
    {
        try {
            date_default_timezone_set(self::timezone());
        } catch (\Throwable $e) {
            // ayar okunamazsa çağıranın koyduğu varsayılan dilim kalır
        }
    }

    // ----------------------------------------------------------------
    // DOĞRULAMA & KAYIT
    // ----------------------------------------------------------------

    /**
     * Formdan gelen değerleri doğrular. Dönen: [temiz değerler, hatalar].
     * Gizli alan boş gelirse temiz dizide yer almaz (eski değer korunur).
     * Yalnız formda gösterilen (hidden olmayan) alanlar alınır.
     */
    public static function validate(array $input): array
    {
        $clean  = [];
        $errors = [];
        foreach (self::catalog() as $key => $m) {
            $type = $m['type'];
            if ($type === 'hidden') continue;

            if ($type === 'toggle') {
                $clean[$key] = !empty($input[$key]) && (string) $input[$key] !== '0' ? '1' : '0';
                continue;
            }
            if (!array_key_exists($key, $input)) continue;

            $v = trim(str_replace("\0", '', (string) $input[$key]));
            if ($type !== 'textarea') {
                $v = preg_replace('/[\r\n\t]+/', ' ', $v) ?? $v;
            }
            $label = $m['label'];

            if (!empty($m['secret'])) {
                if ($v === '') continue; // eskisi kalsın
            }
            if (isset($m['max']) && $type !== 'number' && mb_strlen($v) > (int) $m['max']) {
                $errors[] = "{$label} en fazla {$m['max']} karakter olabilir.";
                continue;
            }
            if (!empty($m['required']) && $v === '') {
                $errors[] = "{$label} boş bırakılamaz.";
                continue;
            }
            switch ($type) {
                case 'email':
                    if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                        $errors[] = "{$label} geçerli bir e-posta adresi değil.";
                        continue 2;
                    }
                    break;
                case 'tel':
                    if ($v !== '' && !preg_match('/^[0-9+()\s\-]{7,30}$/', $v)) {
                        $errors[] = "{$label} yalnız rakam, boşluk, +, ( ) ve - içerebilir.";
                        continue 2;
                    }
                    break;
                case 'number':
                    if (!preg_match('/^\d+$/', $v)) {
                        $errors[] = "{$label} bir tam sayı olmalı.";
                        continue 2;
                    }
                    $n = (int) $v;
                    if ((isset($m['min']) && $n < $m['min']) || (isset($m['max']) && $n > $m['max'])) {
                        $errors[] = "{$label} {$m['min']} ile {$m['max']} arasında olmalı.";
                        continue 2;
                    }
                    $v = (string) $n;
                    break;
                case 'select':
                    if (!array_key_exists($v, $m['options'] ?? [])) {
                        $errors[] = "{$label} için geçersiz seçim.";
                        continue 2;
                    }
                    break;
                case 'timezone':
                    if (!self::validTimezone($v)) {
                        $errors[] = "{$label} geçerli bir saat dilimi değil.";
                        continue 2;
                    }
                    break;
            }
            $clean[$key] = $v;
        }
        return [$clean, $errors];
    }

    /**
     * Doğrulanmış değerleri yazar. Ayara bağlı eski kayıtlar da aynı değere çekilir.
     * Dönen: [eski değerler, yeni değerler] (gizli alanlarda «***»), yalnız değişenler.
     */
    public static function save(\PDO $db, array $clean, ?int $userId = null): array
    {
        $catalog = self::catalog();
        $rows    = self::rows($db);
        $cols    = [];
        foreach (['setting_group', 'label', 'description', 'input_type', 'is_secret', 'updated_by'] as $c) {
            if (SchemaCache::columnExists($db, 'system_settings', $c)) {
                $cols[$c] = true;
            }
        }
        $old = [];
        $new = [];

        foreach ($clean as $key => $val) {
            if (!isset($catalog[$key])) continue;
            $m      = $catalog[$key];
            $secret = !empty($m['secret']);
            $prev   = self::get($key, '');
            if ($prev === $val && isset($rows[$key])) continue;

            self::writeRow($db, $key, $val, $m, $cols, $userId);
            foreach (self::linkedRows($key) as $rk) {
                if ($rk === $key) continue;
                $db->prepare('UPDATE system_settings SET setting_value = ? WHERE setting_key = ?')->execute([$val, $rk]);
            }
            if ($prev !== $val) {
                $old[$key] = $secret ? ($prev === '' ? '' : '***') : $prev;
                $new[$key] = $secret ? '***' : $val;
            }
        }
        self::forget();
        return [$old, $new];
    }

    /** Tek kaydı yazar (varsa günceller, yoksa ekler; tabloda olmayan kolon atlanır). */
    public static function writeRow(\PDO $db, string $key, string $val, array $meta, ?array $cols = null, ?int $userId = null): void
    {
        if ($cols === null) {
            $cols = [];
            foreach (['setting_group', 'label', 'description', 'input_type', 'is_secret', 'updated_by'] as $c) {
                if (SchemaCache::columnExists($db, 'system_settings', $c)) $cols[$c] = true;
            }
        }
        $chk = $db->prepare('SELECT COUNT(*) FROM system_settings WHERE setting_key = ?');
        $chk->execute([$key]);
        if ((int) $chk->fetchColumn() > 0) {
            $set  = ['setting_value = ?'];
            $vals = [$val];
            if (isset($cols['is_secret'])) { $set[] = 'is_secret = ?'; $vals[] = !empty($meta['secret']) ? 1 : 0; }
            if (isset($cols['updated_by']) && $userId) { $set[] = 'updated_by = ?'; $vals[] = $userId; }
            $vals[] = $key;
            $db->prepare('UPDATE system_settings SET ' . implode(', ', $set) . ' WHERE setting_key = ?')->execute($vals);
            return;
        }
        $data = [
            'setting_key'   => $key,
            'setting_value' => $val,
            'setting_group' => $meta['group'] ?? 'genel',
            'label'         => $meta['label'] ?? $key,
            'description'   => $meta['help'] ?? '',
            'input_type'    => $meta['type'] ?? 'text',
            'is_secret'     => !empty($meta['secret']) ? 1 : 0,
            'updated_by'    => $userId,
        ];
        $insCols = ['`setting_key`', '`setting_value`'];
        $insVals = [$key, $val];
        foreach ($data as $c => $v) {
            if ($c === 'setting_key' || $c === 'setting_value' || !isset($cols[$c])) continue;
            if ($c === 'updated_by' && !$userId) continue;
            $insCols[] = "`{$c}`";
            $insVals[] = $v;
        }
        $ph = implode(', ', array_fill(0, count($insCols), '?'));
        $db->prepare('INSERT INTO system_settings (' . implode(', ', $insCols) . ") VALUES ({$ph})")->execute($insVals);
    }

    /**
     * Hiçbir ayara bağlanmayan, başka ekranda yönetilmeyen ve kodda okunmayan eski kayıtlar
     * (ekranda yalnız bilgi olarak listelenir; gizli olanların değeri gösterilmez).
     */
    public static function unknownRows(): array
    {
        $rows    = self::rows();
        $catalog = self::catalog();
        $linked  = [];
        foreach (array_keys($catalog) as $k) {
            foreach (self::linkedRows($k) as $rk) $linked[$rk] = true;
        }
        $out = [];
        foreach ($rows as $rk => $r) {
            if (isset($linked[$rk]) || isset($catalog[$rk])) continue;
            if (self::isManagedElsewhere($rk, $r['group'], $r['label']) !== null) continue;
            $out[$rk] = $r;
        }
        return $out;
    }
}
