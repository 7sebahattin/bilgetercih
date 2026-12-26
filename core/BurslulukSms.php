<?php
/**
 * BurslulukSms — Online bursluluk başvurusu ve seans değişikliği otomatik SMS servisi.
 *
 * Kurallar:
 *   - Ayarlar ve düzenlenebilir şablonlar ana veritabanındaki `system_settings` tablosunda saklanır
 *     (yeni tablo/kolon migrasyonu gerektirmez; ayar henüz kaydedilmediyse varsayılanlar geçerlidir).
 *   - Yeni başvuruda hem veliye hem öğrenciye giriş kartı linkli SMS gider (panelden ayrı ayrı açılıp kapatılabilir).
 *   - Öğrenci ve veli aynı numarayı girdiyse çift mesaj/kredi gitmemesi için yalnız tek mesaj (veli metni) gider.
 *   - Mükerrer TC denemelerinde bu sınıf ÇAĞRILMAZ; yalnız yeni başvuru ve gerçek seans değişikliğinde çağrılır.
 *   - Aynı numaraya 24 saat içinde en fazla DAILY_PHONE_LIMIT (3) bursluluk SMS'i gönderilir (spam/kredi koruması).
 *   - SMS gönderimindeki olası ağ/API/kredi hatası başvuruyu ASLA engellemez (`Throwable` yutulur ve loglanır).
 */

require_once __DIR__ . '/Phone.php';

final class BurslulukSms
{
    public const DAILY_PHONE_LIMIT = 3;
    public const MAX_TEMPLATE_LEN  = 500;

    public const DEFAULT_VELI_TPL    = 'Sayın {veli}, {ogrenci} Bilge Tercih bursluluk başvurusu alındı. {seans}. Kart: {link}';
    public const DEFAULT_OGRENCI_TPL = 'Merhaba {ogrenci}, Bilge Tercih bursluluk başvurunuz alındı. {seans}. Kartın: {link} Başarılar!';
    public const DEFAULT_SEANS_TPL   = 'Bilge Tercih: {ogrenci} seansınız "{seans}" olarak güncellendi. Kartınız: {link}';

    /** system_settings anahtar eşlemesi: dahili ad => setting_key */
    public const SETTING_KEYS = [
        'sms_veli_enabled'    => 'bursluluk_sms_veli_enabled',
        'sms_ogrenci_enabled' => 'bursluluk_sms_ogrenci_enabled',
        'sms_seans_enabled'   => 'bursluluk_sms_seans_enabled',
        'sms_veli_tpl'        => 'bursluluk_sms_veli_tpl',
        'sms_ogrenci_tpl'     => 'bursluluk_sms_ogrenci_tpl',
        'sms_seans_tpl'       => 'bursluluk_sms_seans_tpl',
    ];

    /** Şablon düzenleyicide tek tıkla eklenebilen alanlar: kod => [etiket, örnek] */
    public const VARS = [
        'ogrenci'   => ['Öğrenci adı', 'ALİ YILMAZ'],
        'veli'      => ['Veli adı', 'AYŞE YILMAZ'],
        'seans'     => ['Kısa seans', '20 Şub Cmt 10:00'],
        'seans_tam' => ['Tam seans', '20 Şubat 2027 Cumartesi — 10:00 (1. Seans)'],
        'kod'       => ['Başvuru no', 'BTB-26-A1B2C3'],
        'sinif'     => ['Sınıf', '10.SINIF'],
        'link'      => ['Giriş kartı linki', 'bilgetercih.com/bursluluk?kod=BTB-26-A1B2C3'],
    ];

    private const MONTH_SHORT = [
        'ocak'     => 'Oca',
        'şubat'    => 'Şub',
        'subat'    => 'Şub',
        'mart'     => 'Mar',
        'nisan'    => 'Nis',
        'mayıs'    => 'May',
        'mayis'    => 'May',
        'haziran'  => 'Haz',
        'temmuz'   => 'Tem',
        'ağustos'  => 'Ağu',
        'agustos'  => 'Ağu',
        'eylül'    => 'Eyl',
        'eylul'    => 'Eyl',
        'ekim'     => 'Eki',
        'kasım'    => 'Kas',
        'kasim'    => 'Kas',
        'aralık'   => 'Ara',
        'aralik'   => 'Ara',
    ];

    private const DAY_SHORT = [
        'pazartesi' => 'Pzt',
        'salı'      => 'Sal',
        'sali'      => 'Sal',
        'çarşamba'  => 'Çar',
        'carsamba'  => 'Çar',
        'perşembe'  => 'Per',
        'persembe'  => 'Per',
        'cuma'      => 'Cum',
        'cumartesi' => 'Cmt',
        'pazar'     => 'Paz',
    ];

    /** Varsayılan ayar dizisi. */
    public static function defaults(): array
    {
        return [
            'sms_veli_enabled'    => '1',
            'sms_ogrenci_enabled' => '1',
            'sms_seans_enabled'   => '1',
            'sms_veli_tpl'        => self::DEFAULT_VELI_TPL,
            'sms_ogrenci_tpl'     => self::DEFAULT_OGRENCI_TPL,
            'sms_seans_tpl'       => self::DEFAULT_SEANS_TPL,
        ];
    }

    /** system_settings tablosundan bursluluk oto-SMS ayarlarını okur; eksik veya boş şablonlarda varsayılana düşer. */
    public static function loadSettings(\PDO $db): array
    {
        $cfg = self::defaults();
        try {
            $keys = array_values(self::SETTING_KEYS);
            $ph   = implode(',', array_fill(0, count($keys), '?'));
            $stmt = $db->prepare("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ({$ph})");
            $stmt->execute($keys);
            $rows = $stmt->fetchAll(\PDO::FETCH_KEY_PAIR);

            foreach (self::SETTING_KEYS as $local => $key) {
                if (!array_key_exists($key, $rows)) {
                    continue;
                }
                $val = trim((string) $rows[$key]);
                if (str_ends_with($local, '_enabled')) {
                    $cfg[$local] = ($val === '1') ? '1' : '0';
                } elseif ($val !== '') {
                    $cfg[$local] = mb_substr($val, 0, self::MAX_TEMPLATE_LEN, 'UTF-8');
                }
            }
        } catch (\Throwable $e) {
            // Varsayılan ayarlarla devam et
        }
        return $cfg;
    }

    /** Panel ayar kaydetme için system_settings satırlarını hazırlar. */
    public static function settingsForSave(array $post): array
    {
        $veliOn   = !empty($post['bursluluk_sms_veli_enabled']) ? '1' : '0';
        $ogrOn    = !empty($post['bursluluk_sms_ogrenci_enabled']) ? '1' : '0';
        $seansOn  = !empty($post['bursluluk_sms_seans_enabled']) ? '1' : '0';
        $veliTpl  = self::cleanTemplate((string) ($post['bursluluk_sms_veli_tpl'] ?? ''), self::DEFAULT_VELI_TPL);
        $ogrTpl   = self::cleanTemplate((string) ($post['bursluluk_sms_ogrenci_tpl'] ?? ''), self::DEFAULT_OGRENCI_TPL);
        $seansTpl = self::cleanTemplate((string) ($post['bursluluk_sms_seans_tpl'] ?? ''), self::DEFAULT_SEANS_TPL);

        return [
            'bursluluk_sms_veli_enabled'    => [$veliOn, 'Bursluluk Başvurusunda Veliye Otomatik SMS', 'checkbox'],
            'bursluluk_sms_ogrenci_enabled' => [$ogrOn, 'Bursluluk Başvurusunda Öğrenciye Otomatik SMS', 'checkbox'],
            'bursluluk_sms_seans_enabled'   => [$seansOn, 'Bursluluk Seans Değişikliğinde Otomatik SMS', 'checkbox'],
            'bursluluk_sms_veli_tpl'        => [$veliTpl, 'Bursluluk Veli SMS Şablonu', 'textarea'],
            'bursluluk_sms_ogrenci_tpl'     => [$ogrTpl, 'Bursluluk Öğrenci SMS Şablonu', 'textarea'],
            'bursluluk_sms_seans_tpl'       => [$seansTpl, 'Bursluluk Seans Değişikliği SMS Şablonu', 'textarea'],
        ];
    }

    /** Şablondaki satır sonlarını tek boşluğa indirir, uzunluğu sınırlar, boşsa varsayılana döner. */
    public static function cleanTemplate(string $raw, string $fallback): string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', $raw));
        if ($t === '') {
            return $fallback;
        }
        return mb_substr($t, 0, self::MAX_TEMPLATE_LEN, 'UTF-8');
    }

    /**
     * SMS içine sığan kısa giriş kartı linki (protokolsüz: bilgetercih.com/bursluluk?kod=BTB-...).
     * Modern telefonlarda doğrudan tıklanır ve "https://" kadar (8 kar) SMS kredisi tasarrufu sağlar.
     */
    public static function cardLink(string $appNo, ?string $host = null, string $basePath = ''): string
    {
        $code = strtoupper(trim($appNo));
        $h    = trim((string) ($host ?? ($_SERVER['HTTP_HOST'] ?? '')));
        $h    = (string) preg_replace('/^www\./i', '', $h);
        if ($h === '' || str_starts_with($h, 'localhost') || str_starts_with($h, '127.')) {
            $h = 'bilgetercih.com';
        }
        $h  = (string) preg_replace('/:\d+$/', '', $h);
        $bp = rtrim(trim($basePath), '/');
        return $h . $bp . '/bursluluk?kod=' . rawurlencode($code);
    }

    /**
     * Uzun seans etiketini 1 SMS (155 kar) hedefine uygun okunaklı kısa biçime çevirir.
     *   "20 Şubat 2027 Cumartesi — 10:00 (1. Seans)" → "20 Şub Cmt 10:00"
     *   "1. Gün — Cumartesi 10:00 (1. Seans)"        → "Cumartesi 10:00"
     */
    public static function shortSession(string $seans): string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', $seans));
        if ($s === '') {
            return '';
        }

        // Tarih + ay + yıl + gün + saat kalıbı: "20 Şubat 2027 Cumartesi — 10:00 (1. Seans)"
        if (preg_match('/^(\d{1,2})\s+([A-Za-zÇĞİÖŞÜçğıöşü]+)\s+\d{4}\s+([A-Za-zÇĞİÖŞÜçğıöşü]+).*?(\d{1,2}:\d{2})/u', $s, $m)) {
            $monthKey = mb_strtolower($m[2], 'UTF-8');
            $dayKey   = mb_strtolower($m[3], 'UTF-8');
            $mon      = self::MONTH_SHORT[$monthKey] ?? mb_substr($m[2], 0, 3, 'UTF-8');
            $day      = self::DAY_SHORT[$dayKey] ?? mb_substr($m[3], 0, 3, 'UTF-8');
            return $m[1] . ' ' . $mon . ' ' . $day . ' ' . $m[4];
        }

        // "1. Gün — Cumartesi 10:00 (1. Seans)" kalıbı
        if (preg_match('/([A-Za-zÇĞİÖŞÜçğıöşü]+)\s*[—–\-]?\s*(\d{1,2}:\d{2})/u', $s, $m)) {
            $dayKey = mb_strtolower($m[1], 'UTF-8');
            if (isset(self::DAY_SHORT[$dayKey])) {
                return $m[1] . ' ' . $m[2];
            }
        }

        // Genel kısaltma: parantez içi "(1. Seans)" ve başındaki "1. Gün —" atılır
        $clean = (string) preg_replace('/\s*\([^)]*\)\s*/u', ' ', $s);
        $clean = (string) preg_replace('/^\d+\.\s*G[üu]n\s*[—–\-]\s*/iu', '', $clean);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));
        if ($clean === '') {
            $clean = $s;
        }
        return mb_strlen($clean, 'UTF-8') > 36 ? mb_substr($clean, 0, 36, 'UTF-8') : $clean;
    }

    /** Şablondaki yer tutucuları başvuru verileriyle doldurur. */
    public static function render(string $template, array $app, ?string $host = null, string $basePath = ''): string
    {
        $seansFull = trim((string) ($app['seans'] ?? ''));
        $appNo     = strtoupper(trim((string) ($app['application_no'] ?? '')));
        $map       = [
            '{ogrenci}'   => trim((string) ($app['ad_soyad'] ?? '')),
            '{veli}'      => trim((string) ($app['veli_ad_soyad'] ?? '')),
            '{seans}'     => self::shortSession($seansFull),
            '{seans_tam}' => $seansFull,
            '{kod}'       => $appNo,
            '{sinif}'     => trim((string) ($app['sinif'] ?? '')),
            '{link}'      => self::cardLink($appNo, $host, $basePath),
        ];
        $msg = strtr($template, $map);
        return trim((string) preg_replace('/\s+/u', ' ', $msg));
    }

    /**
     * Gönderilecek alıcı/mesaj listesini kurar.
     * Veli ve öğrenci aynı numarayı girdiyse çift mesajı engeller (yalnız veli metni eklenir).
     *
     * @return array<int,array{role:string,phone:string,message:string}>
     */
    public static function buildRecipients(
        array $app,
        array $settings,
        string $event = 'apply',
        ?string $host = null,
        string $basePath = ''
    ): array {
        $veliOn  = ($settings['sms_veli_enabled'] ?? '1') === '1';
        $ogrOn   = ($settings['sms_ogrenci_enabled'] ?? '1') === '1';
        $seansOn = ($settings['sms_seans_enabled'] ?? '1') === '1';

        if ($event === 'change_session' && !$seansOn) {
            return [];
        }

        $veliPhone = Phone::normalize((string) ($app['veli_telefon'] ?? ''));
        $ogrPhone  = Phone::normalize((string) ($app['ogrenci_telefon'] ?? ''));

        $veliTpl = ($event === 'change_session')
            ? (string) ($settings['sms_seans_tpl'] ?? self::DEFAULT_SEANS_TPL)
            : (string) ($settings['sms_veli_tpl'] ?? self::DEFAULT_VELI_TPL);
        $ogrTpl = ($event === 'change_session')
            ? (string) ($settings['sms_seans_tpl'] ?? self::DEFAULT_SEANS_TPL)
            : (string) ($settings['sms_ogrenci_tpl'] ?? self::DEFAULT_OGRENCI_TPL);

        $list = [];
        $used = [];

        if ($veliOn && $veliPhone !== null) {
            $msg = self::render($veliTpl, $app, $host, $basePath);
            if ($msg !== '') {
                $list[]           = ['role' => 'veli', 'phone' => $veliPhone, 'message' => $msg];
                $used[$veliPhone] = true;
            }
        }

        if ($ogrOn && $ogrPhone !== null && !isset($used[$ogrPhone])) {
            $msg = self::render($ogrTpl, $app, $host, $basePath);
            if ($msg !== '') {
                $list[]          = ['role' => 'ogrenci', 'phone' => $ogrPhone, 'message' => $msg];
                $used[$ogrPhone] = true;
            }
        }

        return $list;
    }

    /**
     * Aynı numaraya son 24 saatte bursluluk oto-SMS limiti (DAILY_PHONE_LIMIT) doldu mu?
     * sms_logs tablosu yoksa veya sorgu hata verirse false döner (gönderimi bozmaz).
     */
    public static function isDailyLimitReached(\PDO $db, string $phone10, int $limit = self::DAILY_PHONE_LIMIT): bool
    {
        if ($limit <= 0) {
            return false;
        }
        $variants = Phone::variants($phone10);
        if (!$variants) {
            return false;
        }
        try {
            $since = date('Y-m-d H:i:s', time() - 86400);
            $ph    = implode(',', array_fill(0, count($variants), '?'));
            $sql   = "SELECT COUNT(*) FROM sms_logs
                      WHERE phone IN ({$ph})
                        AND status = 'sent'
                        AND created_at >= ?
                        AND (message LIKE '%BTB-%' OR message LIKE '%Bursluluk%' OR message LIKE '%bursluluk%')";
            $params = array_merge($variants, [$since]);
            $stmt   = $db->prepare($sql);
            $stmt->execute($params);
            return ((int) $stmt->fetchColumn()) >= $limit;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Yeni başvuru kaydı tamamlandığında otomatik SMS gönderir (asla istisna fırlatmaz). */
    public static function sendForApplication(
        \PDO $db,
        array $app,
        ?callable $sender = null,
        ?string $host = null,
        string $basePath = ''
    ): array {
        return self::dispatch($db, $app, 'apply', $sender, $host, $basePath);
    }

    /** Başvuru seansı değiştirildiğinde otomatik güncelleme SMS'i gönderir (asla istisna fırlatmaz). */
    public static function sendForSessionChange(
        \PDO $db,
        array $app,
        ?callable $sender = null,
        ?string $host = null,
        string $basePath = ''
    ): array {
        return self::dispatch($db, $app, 'change_session', $sender, $host, $basePath);
    }

    /** Ortak gönderim motoru. */
    private static function dispatch(
        \PDO $db,
        array $app,
        string $event,
        ?callable $sender = null,
        ?string $host = null,
        string $basePath = ''
    ): array {
        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'reason' => 'ok'];
        try {
            $settings   = self::loadSettings($db);
            $recipients = self::buildRecipients($app, $settings, $event, $host, $basePath);
            if (!$recipients) {
                $result['reason'] = 'disabled_or_no_recipient';
                return $result;
            }

            if ($sender === null) {
                // Halka açık web sayfasında Auth yüklü olmayabilir; SmsService::logMany() Auth::id() çağırır.
                if (!class_exists('Auth', false) && file_exists(__DIR__ . '/Auth.php')) {
                    require_once __DIR__ . '/Auth.php';
                }
                if (!class_exists('SmsService', false)) {
                    require_once __DIR__ . '/SmsService.php';
                }
                $sms = SmsService::getInstance();
                if (!$sms->isReady()) {
                    $result['skipped'] = count($recipients);
                    $result['reason']  = 'sms_not_ready';
                    return $result;
                }
                $sender = static fn(string $phone, string $message): array => $sms->send($phone, $message);
            }

            foreach ($recipients as $rcpt) {
                if (self::isDailyLimitReached($db, $rcpt['phone'])) {
                    $result['skipped']++;
                    continue;
                }
                $res = $sender($rcpt['phone'], $rcpt['message']);
                if (!empty($res['success'])) {
                    $result['sent']++;
                } else {
                    $result['failed']++;
                    error_log('BurslulukSms send failed (' . $event . ', ' . $rcpt['role'] . '): ' . (string) ($res['message'] ?? 'unknown'));
                }
            }
        } catch (\Throwable $e) {
            error_log('BurslulukSms::dispatch error (' . $event . '): ' . $e->getMessage());
            $result['reason'] = 'exception';
        }
        return $result;
    }

    /** Mesajın karakter ve 1 SMS (Türkçe 155 / normal 160) parça sayısını hesaplar. */
    public static function smsParts(string $text): array
    {
        $len       = mb_strlen($text, 'UTF-8');
        $isTurkish = (bool) preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $text);
        $single    = $isTurkish ? 155 : 160;
        $multi     = $isTurkish ? 149 : 153;
        if ($len === 0) {
            $parts = 0;
        } elseif ($len <= $single) {
            $parts = 1;
        } else {
            $parts = (int) ceil($len / $multi);
        }
        return ['length' => $len, 'parts' => $parts, 'single_limit' => $single, 'turkish' => $isTurkish];
    }
}
