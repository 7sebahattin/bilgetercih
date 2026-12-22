<?php
/**
 * SmsService — ilksms.com API Entegrasyonu
 *
 * SMS mesajları göndermek ve hesap bilgisi/grup sorgulamak için merkezi servis.
 * Resmi dokümantasyon: https://www.ilksms.com/okul-toplu-sms-api-entegre-dokumani
 * Tüm servisler HTTP POST + Content-Type: application/json gövdesiyle çağrılır.
 *
 * Kullanım:
 *   $sms = SmsService::getInstance();
 *   $sms->send('05xxxxxxxxx', 'Mesaj metni');
 *   $sms->sendBulk([['phone' => '05xx', 'message' => 'Mesaj 1'], ...]);
 *   $sms->sendBySchoolNumbers(['17', '245'], 'Veli toplantısı vardır.');
 *   $sms->getBalance();
 *   $sms->getGroups();
 */
require_once __DIR__ . '/Phone.php';
require_once __DIR__ . '/SmsBatches.php';

class SmsService
{
    private static ?SmsService $instance = null;

    private string $apiUsername = '';
    private string $apiPassword = '';
    private string $senderTitle = '';
    private bool   $smsEnabled  = false;
    private bool   $wpEnabled   = false;
    private string $baseUrl     = 'https://app.ilksms.com/api/';

    /** Toplu gönderimde tek API çağrısındaki en fazla alıcı (Aşama 4). */
    private const BULK_CHUNK = 250;

    /** Sunucuya ulaşmadan biten bağlantı hataları (vekil/ad çözümleme/bağlantı/TLS). */
    private const NOT_SENT_ERRNO = [5, 6, 7, 35, 60, 77];

    // ----------------------------------------------------------------
    // SINGLETON
    // ----------------------------------------------------------------

    private function __construct()
    {
        $this->loadSettings();
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    // ----------------------------------------------------------------
    // AYARLARI YÜKLE (system_settings tablosundan)
    // ----------------------------------------------------------------

    private function loadSettings(): void
    {
        try {
            $db   = Database::getInstance()->getConnection();
            $stmt = $db->query("
                SELECT setting_key, setting_value
                FROM system_settings
                WHERE setting_key IN (
                    'sms_api_username','sms_api_password','sms_sender_title',
                    'sms_enabled','whatsapp_enabled'
                )
            ");
            $settings = [];
            while ($row = $stmt->fetch()) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }

            $this->apiUsername = trim((string) ($settings['sms_api_username'] ?? ''));
            $this->apiPassword = trim((string) ($settings['sms_api_password'] ?? ''));
            $this->senderTitle = trim((string) ($settings['sms_sender_title'] ?? ''));
            $this->smsEnabled  = ($settings['sms_enabled']      ?? '0') === '1';
            $this->wpEnabled   = ($settings['whatsapp_enabled'] ?? '0') === '1';

        } catch (\Exception $e) {
            error_log('SmsService::loadSettings error: ' . $e->getMessage());
        }
    }

    // ----------------------------------------------------------------
    // TEK SMS GÖNDER (/api/ntonsms)
    // ----------------------------------------------------------------

    /**
     * Tek kişiye SMS gönder.
     *
     * @param string      $phone   5xxxxxxxxx veya 05xxxxxxxxx formatında
     * @param string      $message Mesaj metni
     * @param string|null $type    'normal' (160 kar) veya 'turkce' (155 kar)
     * @param array       $who     kayıt için isteğe bağlı: batch_id, student_id, user_id
     * @param string|null $tarih   Opsiyonel ileri tarih ("gg/aa/yyyy", örn. "30/01/2026")
     * @param string|null $saat    Opsiyonel ileri saat ("SS:dd", örn. "17:05")
     * @return array       ['success' => bool, 'message' => string, 'raw' => mixed]
     */
    public function send(
        string $phone,
        string $message,
        ?string $type = null,
        array $who = [],
        ?string $tarih = null,
        ?string $saat = null
    ): array {
        if (!$this->smsEnabled) {
            return ['success' => false, 'message' => 'SMS servisi devre dışı.', 'raw' => null];
        }

        if (!$this->hasCredentials()) {
            return ['success' => false, 'message' => 'SMS API bilgileri eksik.', 'raw' => null];
        }

        if ($this->senderTitle === '') {
            return ['success' => false, 'message' => 'Onaylı gönderici başlığı eksik. SMS Ayarları ekranından başlık girin.', 'raw' => null];
        }

        $phone = $this->normalizePhone($phone);
        if (!$phone) {
            return ['success' => false, 'message' => 'Geçersiz telefon numarası.', 'raw' => null];
        }

        if (trim($message) === '') {
            return ['success' => false, 'message' => 'Mesaj metni boş olamaz.', 'raw' => null];
        }

        $type = $type ?? $this->detectType($message);

        $payload = [
            ['mesaj' => $message, 'telefon' => $phone],
        ];

        $result = $this->apiCall('ntonsms', self::buildNtonPayload(
            $this->apiUsername,
            $this->apiPassword,
            $this->senderTitle,
            $payload,
            $type,
            $tarih,
            $saat
        ));

        $success = self::isApiSuccess($result);

        // Log
        $this->log($phone, $message, 'sms', $success, $result, $who);

        return [
            'success' => $success,
            'message' => $success ? 'SMS gönderildi.' : self::extractMessage($result, 'Gönderim başarısız.'),
            'raw'     => $result,
        ];
    }

    // ----------------------------------------------------------------
    // TOPLU SMS GÖNDER (N-to-N, /api/ntonsms)
    // ----------------------------------------------------------------

    /**
     * Farklı kişilere farklı mesajlar gönder.
     *
     * @param array       $recipients [['phone' => '05xx', 'message' => 'Mesaj'], ...] (kayıt için isteğe bağlı: batch_id, student_id, user_id)
     * @param string|null $tarih      Opsiyonel ileri tarih ("gg/aa/yyyy")
     * @param string|null $saat       Opsiyonel ileri saat ("SS:dd")
     * @return array      ['success' => bool, 'sent' => int, 'failed' => int, 'message' => string, 'raw' => mixed]
     */
    public function sendBulk(array $recipients, ?string $tarih = null, ?string $saat = null): array
    {
        if (!$this->smsEnabled) {
            return ['success' => false, 'sent' => 0, 'failed' => count($recipients), 'message' => 'SMS servisi devre dışı.', 'raw' => null];
        }
        if (!$this->hasCredentials()) {
            return ['success' => false, 'sent' => 0, 'failed' => count($recipients), 'message' => 'SMS API bilgileri eksik.', 'raw' => null];
        }
        if ($this->senderTitle === '') {
            return ['success' => false, 'sent' => 0, 'failed' => count($recipients), 'message' => 'Onaylı gönderici başlığı eksik.', 'raw' => null];
        }

        $payload = [];
        $who     = []; // yalnız bizim kaydımız için; sağlayıcıya gönderilmez
        foreach ($recipients as $r) {
            $phone = $this->normalizePhone((string) ($r['phone'] ?? ''));
            $msg   = (string) ($r['message'] ?? '');
            if (!$phone || trim($msg) === '') {
                continue;
            }
            $payload[] = ['mesaj' => $msg, 'telefon' => $phone];
            $who[]     = $r;
        }

        if (empty($payload)) {
            return ['success' => false, 'sent' => 0, 'failed' => count($recipients), 'message' => 'Geçerli alıcı bulunamadı.', 'raw' => null];
        }

        // Aşama 4: 1000+ alıcı tek API çağrısında 30 sn sınırına takılıyordu → parçalı gönderim.
        // Her parça ayrı çağrı; bir parçanın hatası diğerlerini durdurmaz. Loglar parça başına tek INSERT.
        @set_time_limit(max(60, 30 * (int) ceil(count($payload) / self::BULK_CHUNK) + 30));

        $sent      = 0;
        $results   = [];
        $lastError = '';
        foreach (array_chunk($payload, self::BULK_CHUNK) as $n => $chunk) {
            $chunkType = 'normal';
            foreach ($chunk as $item) {
                if ($this->detectType($item['mesaj']) === 'turkce') {
                    $chunkType = 'turkce';
                    break;
                }
            }

            $result = $this->apiCall('ntonsms', self::buildNtonPayload(
                $this->apiUsername,
                $this->apiPassword,
                $this->senderTitle,
                $chunk,
                $chunkType,
                $tarih,
                $saat
            ));
            $ok = self::isApiSuccess($result);
            if ($ok) {
                $sent += count($chunk);
            } elseif ($lastError === '') {
                $lastError = self::extractMessage($result, 'Gönderim başarısız.');
            }
            $results[] = $result;
            $this->logMany($chunk, 'sms', $ok, $result, array_slice($who, $n * self::BULK_CHUNK, self::BULK_CHUNK));
        }

        return [
            'success' => $sent > 0,
            'sent'    => $sent,
            'failed'  => count($recipients) - $sent,
            'message' => $sent > 0 ? "{$sent} SMS gönderildi." : ($lastError !== '' ? $lastError : 'Gönderim başarısız.'),
            'raw'     => count($results) === 1 ? $results[0] : $results,
        ];
    }

    // ----------------------------------------------------------------
    // AYNI MESAJI BİRDEN FAZLA KİŞİYE GÖNDER
    // ----------------------------------------------------------------

    /**
     * Aynı mesajı birden fazla kişiye gönder (toplu bildirim).
     *
     * @param array       $phones  ['05xxx', '05yyy', ...]
     * @param string      $message Tek mesaj metni
     * @param string|null $tarih   Opsiyonel ileri tarih ("gg/aa/yyyy")
     * @param string|null $saat    Opsiyonel ileri saat ("SS:dd")
     * @return array
     */
    public function sendSame(array $phones, string $message, ?string $tarih = null, ?string $saat = null): array
    {
        // Aynı numaraya aynı mesaj bir kez gider (ör. iki çocuğu aynı şubede olan veli)
        $recipients = [];
        $seen       = [];
        foreach ($phones as $phone) {
            $key = $this->normalizePhone((string) $phone) ?: (string) $phone;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key]   = true;
            $recipients[] = ['phone' => $phone, 'message' => $message];
        }
        return $this->sendBulk($recipients, $tarih, $saat);
    }

    // ----------------------------------------------------------------
    // OKUL NUMARALARINA SMS (/api/okulnosms)
    // ----------------------------------------------------------------

    /**
     * İlkSMS rehberindeki öğrenci okul numaralarına göre velilere toplu SMS gönder.
     *
     * @param array|string $schoolNumbers Okul numaraları dizisi veya virgüllü metin ("17,245,602")
     * @param string       $message       Gönderilecek mesaj içeriği
     * @param string       $veliTur       "1": 1. veli, "2": 2. veli, "12": 1. ve 2. veli
     * @param string|null  $type          'normal' veya 'turkce' (null → otomatik)
     * @param string       $rehberTur     Varsayılan "0"
     * @param string|null  $tarih         Opsiyonel ileri tarih ("gg/aa/yyyy")
     * @param string|null  $saat          Opsiyonel ileri saat ("SS:dd")
     * @return array       ['success' => bool, 'message' => string, 'raw' => mixed]
     */
    public function sendBySchoolNumbers(
        array|string $schoolNumbers,
        string $message,
        string $veliTur = '1',
        ?string $type = null,
        string $rehberTur = '0',
        ?string $tarih = null,
        ?string $saat = null
    ): array {
        if (!$this->smsEnabled) {
            return ['success' => false, 'message' => 'SMS servisi devre dışı.', 'raw' => null];
        }
        if (!$this->hasCredentials()) {
            return ['success' => false, 'message' => 'SMS API bilgileri eksik.', 'raw' => null];
        }
        if ($this->senderTitle === '') {
            return ['success' => false, 'message' => 'Onaylı gönderici başlığı eksik.', 'raw' => null];
        }
        if (trim($message) === '') {
            return ['success' => false, 'message' => 'Mesaj metni boş olamaz.', 'raw' => null];
        }

        $body = self::buildOkulNoPayload(
            $this->apiUsername,
            $this->apiPassword,
            $this->senderTitle,
            $message,
            $schoolNumbers,
            $veliTur,
            $type ?? $this->detectType($message),
            $rehberTur,
            $tarih,
            $saat
        );
        if ($body['okulNumaralari'] === '') {
            return ['success' => false, 'message' => 'En az bir geçerli okul numarası gerekir.', 'raw' => null];
        }

        $result  = $this->apiCall('okulnosms', $body);
        $success = self::isApiSuccess($result);

        return [
            'success' => $success,
            'message' => $success ? 'SMS gönderildi.' : self::extractMessage($result, 'Gönderim başarısız.'),
            'raw'     => $result,
        ];
    }

    // ----------------------------------------------------------------
    // WHATSAPP MESAJI GÖNDER
    // ----------------------------------------------------------------

    /**
     * WhatsApp mesajı gönder.
     * Not: İlkSMS'in güncel genel API dokümantasyonunda yalnız SMS servisleri yer alır;
     * /api/whatsapp uç noktası HTTP 404 döndüğünde kullanıcıya açık bir uyarı verilir.
     *
     * @param string $phone   5xxxxxxxxx veya 05xxxxxxxxx formatında
     * @param string $message Mesaj metni
     * @return array
     */
    public function sendWhatsApp(string $phone, string $message, array $who = []): array
    {
        if (!$this->wpEnabled) {
            return ['success' => false, 'message' => 'WhatsApp servisi devre dışı.', 'raw' => null];
        }

        if (!$this->hasCredentials()) {
            return ['success' => false, 'message' => 'API bilgileri eksik.', 'raw' => null];
        }

        $phone = $this->normalizePhone($phone);
        if (!$phone) {
            return ['success' => false, 'message' => 'Geçersiz telefon numarası.', 'raw' => null];
        }

        $result = $this->apiCall('whatsapp', [
            'apiUsername' => $this->apiUsername,
            'apiPassword' => $this->apiPassword,
            'telefon'     => $phone,
            'mesaj'       => $message,
        ]);

        if (($result['http_code'] ?? 0) === 404) {
            $result['message'] = 'İlkSMS API\'sinde WhatsApp uç noktası (/api/whatsapp) bulunamadı (HTTP 404). İlkSMS API dokümantasyonu yalnızca SMS servislerini destekler.';
        }

        $success = self::isApiSuccess($result);
        $this->log($phone, $message, 'whatsapp', $success, $result, $who);

        return [
            'success' => $success,
            'message' => $success ? 'WhatsApp mesajı gönderildi.' : self::extractMessage($result, 'Gönderim başarısız.'),
            'raw'     => $result,
        ];
    }

    // ----------------------------------------------------------------
    // BAKİYE SORGULA (/api/kullanicibilgi)
    // ----------------------------------------------------------------

    /**
     * @return array ['success' => bool, 'sms_credit' => int, 'wp_credit' => int, 'wp_credit_known' => bool, 'titles' => string[], 'message' => string, 'raw' => mixed]
     */
    public function getBalance(): array
    {
        if (!$this->hasCredentials()) {
            return ['success' => false, 'message' => 'API bilgileri eksik.'];
        }

        $result = $this->apiCall('kullanicibilgi', [
            'apiUsername' => $this->apiUsername,
            'apiPassword' => $this->apiPassword,
        ], 10);

        $bal     = self::extractBalance($result);
        $success = self::isApiSuccess($result, $bal['sms_credit_known'] || $bal['titles'] !== [] || $bal['account_name'] !== '');

        return [
            'success'         => $success,
            'sms_credit'      => $bal['sms_credit'],
            'sms_credit_known'=> $bal['sms_credit_known'],
            'wp_credit'       => $bal['wp_credit'],
            'wp_credit_known' => $bal['wp_credit_known'],
            'titles'          => $bal['titles'],
            'account_name'    => $bal['account_name'],
            'message'         => $success ? 'Hesap bilgisi alındı.' : self::extractMessage($result, 'Bakiye sorgulanamadı.'),
            'raw'             => $result,
        ];
    }

    // ----------------------------------------------------------------
    // GRUP / SINIF LİSTESİ (/api/gruplar)
    // ----------------------------------------------------------------

    /**
     * İlkSMS hesabına tanımlı grup ve sınıf listesini döndürür.
     *
     * @return array ['success' => bool, 'groups' => array, 'message' => string, 'raw' => mixed]
     */
    public function getGroups(): array
    {
        if (!$this->hasCredentials()) {
            return ['success' => false, 'groups' => [], 'message' => 'API bilgileri eksik.', 'raw' => null];
        }

        $result  = $this->apiCall('gruplar', [
            'apiUsername' => $this->apiUsername,
            'apiPassword' => $this->apiPassword,
        ], 10);

        $groups = [];
        if (isset($result['gruplar']) && is_array($result['gruplar'])) {
            $groups = $result['gruplar'];
        } elseif (isset($result['data']) && is_array($result['data'])) {
            $groups = $result['data'];
        } elseif (array_is_list($result) && $result !== []) {
            $groups = $result;
        }

        $success = self::isApiSuccess($result, $groups !== []);

        return [
            'success' => $success,
            'groups'  => $success ? $groups : [],
            'message' => $success ? 'Grup listesi alındı.' : self::extractMessage($result, 'Grup listesi alınamadı.'),
            'raw'     => $result,
        ];
    }

    // ----------------------------------------------------------------
    // ŞABLON MESAJLAR
    // ----------------------------------------------------------------

    /**
     * Şablon mesajı değişkenlerle doldur.
     *
     * Desteklenen değişkenler:
     *   {ogrenci}   → Öğrenci adı soyadı
     *   {veli}      → Veli adı soyadı
     *   {sinav}     → Sınav adı
     *   {tarih}     → Tarih
     *   {tutar}     → Tutar (₺)
     *   {sonuc}     → Sonuç/puan
     *   {sinif}     → Sınıf adı
     *   {kurum}     → Kurum adı
     */
    public static function template(string $template, array $vars): string
    {
        foreach ($vars as $key => $value) {
            $template = str_replace('{' . $key . '}', (string) $value, $template);
        }
        return $template;
    }

    // ----------------------------------------------------------------
    // SAF YARDIMCILAR (PROTOKOL & YANIT AYRIŞTIRMA — TEST EDİLEBİLİR)
    // ----------------------------------------------------------------

    /**
     * İlkSMS JSON istek gövdesini oluşturur (UTF-8 Türkçe karakter ve "/" korunur).
     */
    public static function encodePayload(array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return $json === false ? '{}' : $json;
    }

    /**
     * /api/ntonsms için dokümantasyona uygun JSON gövde dizisi üretir.
     * telMesajlar doğrudan PHP dizisidir; JSON kodlandığında gerçek JSON dizisi olur.
     *
     * @param array<int,array{mesaj:string,telefon:string}> $telMesajlar
     */
    public static function buildNtonPayload(
        string $username,
        string $password,
        string $title,
        array $telMesajlar,
        string $type = 'normal',
        ?string $tarih = null,
        ?string $saat = null
    ): array {
        $body = [
            'apiUsername' => trim($username),
            'apiPassword' => trim($password),
            'baslik'      => trim($title),
            'tur'         => $type === 'turkce' ? 'turkce' : 'normal',
            'telMesajlar' => array_values($telMesajlar),
        ];
        if ($tarih !== null && preg_match('/^\d{2}\/\d{2}\/\d{4}$/', trim($tarih))) {
            $body['tarih'] = trim($tarih);
        }
        if ($saat !== null && preg_match('/^\d{2}:\d{2}$/', trim($saat))) {
            $body['saat'] = trim($saat);
        }
        return $body;
    }

    /**
     * /api/okulnosms için dokümantasyona uygun JSON gövde dizisi üretir.
     *
     * @param array|string $schoolNumbers
     */
    public static function buildOkulNoPayload(
        string $username,
        string $password,
        string $title,
        string $message,
        array|string $schoolNumbers,
        string $veliTur = '1',
        string $type = 'normal',
        string $rehberTur = '0',
        ?string $tarih = null,
        ?string $saat = null
    ): array {
        $nums = is_array($schoolNumbers) ? $schoolNumbers : explode(',', $schoolNumbers);
        $cleanNums = [];
        foreach ($nums as $n) {
            $s = trim((string) $n);
            if ($s !== '') {
                $cleanNums[] = $s;
            }
        }
        $veliTur = in_array($veliTur, ['1', '2', '12'], true) ? $veliTur : '1';
        $body = [
            'apiUsername'    => trim($username),
            'apiPassword'    => trim($password),
            'baslik'         => trim($title),
            'mesaj'          => $message,
            'veliTur'        => $veliTur,
            'tur'            => $type === 'turkce' ? 'turkce' : 'normal',
            'okulNumaralari' => implode(',', array_values(array_unique($cleanNums))),
            'rehberTur'      => $rehberTur !== '' ? $rehberTur : '0',
        ];
        if ($tarih !== null && preg_match('/^\d{2}\/\d{2}\/\d{4}$/', trim($tarih))) {
            $body['tarih'] = trim($tarih);
        }
        if ($saat !== null && preg_match('/^\d{2}:\d{2}$/', trim($saat))) {
            $body['saat'] = trim($saat);
        }
        return $body;
    }

    /**
     * Mesajda Türkçe karakter varsa 'turkce', yoksa 'normal' döndürür (UTF-8 /u uyumlu).
     */
    public static function detectTypeStatic(string $message): string
    {
        return preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $message) === 1 ? 'turkce' : 'normal';
    }

    /**
     * İlkSMS yanıtının başarılı olup olmadığını çözümler.
     * İlkSMS canlı yanıtı {"state":"true"|"false","code":...,"description":"..."} biçimindedir.
     */
    public static function isApiSuccess(array $result, bool $allowDataPresence = false): bool
    {
        if (isset($result['http_code'])) {
            $http = (int) $result['http_code'];
            if ($http < 200 || $http >= 300) {
                return false;
            }
        }

        $parseBool = static function ($v): ?bool {
            if (is_bool($v)) {
                return $v;
            }
            if (is_int($v) || is_float($v)) {
                return (int) $v === 1 ? true : ((int) $v === 0 ? false : null);
            }
            if (is_string($v)) {
                $s = strtolower(trim($v));
                if (in_array($s, ['true', '1', 'ok', 'success', 'basarili', 'başarılı'], true)) {
                    return true;
                }
                if (in_array($s, ['false', '0', 'error', 'fail', 'failed', 'hata', 'basarisiz', 'başarısız', ''], true)) {
                    return false;
                }
            }
            return null;
        };

        foreach (['state', 'status', 'success'] as $k) {
            if (array_key_exists($k, $result)) {
                $parsed = $parseBool($result[$k]);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }

        if ($allowDataPresence && empty($result['error']) && empty($result['hata']) && empty($result['uncertain'])) {
            return true;
        }

        return false;
    }

    /**
     * İlkSMS yanıtından kullanıcıya gösterilecek hata/açıklama metnini çıkarır.
     */
    public static function extractMessage(array $result, string $fallback = 'Gönderim başarısız.'): string
    {
        $candidates = [$result];
        foreach (['data', 'error', 'result'] as $sub) {
            if (isset($result[$sub]) && is_array($result[$sub])) {
                $candidates[] = $result[$sub];
            }
        }

        $msg = '';
        foreach ($candidates as $bag) {
            foreach (['description', 'message', 'mesaj', 'aciklama', 'error', 'hata', 'detail'] as $key) {
                if (isset($bag[$key]) && is_string($bag[$key]) && trim($bag[$key]) !== '') {
                    $msg = trim($bag[$key]);
                    break 2;
                }
            }
        }

        if ($msg === '') {
            $msg = $fallback;
        }

        if (isset($result['code']) && (is_int($result['code']) || (is_string($result['code']) && ctype_digit($result['code'])))) {
            $code = (string) $result['code'];
            if ($code !== '' && $code !== '200' && $code !== '0' && !str_contains($msg, $code)) {
                $msg .= " (Kod: {$code})";
            }
        }

        return $msg;
    }

    /**
     * /api/kullanicibilgi yanıtından SMS/WP kredisi, onaylı başlıklar ve hesap adını çıkarır.
     *
     * @return array{sms_credit:int,sms_credit_known:bool,wp_credit:int,wp_credit_known:bool,titles:string[],account_name:string}
     */
    public static function extractBalance(array $result): array
    {
        $bags = [$result];
        foreach (['data', 'user', 'kullanici', 'hesap', 'result', 'info'] as $sub) {
            if (isset($result[$sub]) && is_array($result[$sub])) {
                if (array_is_list($result[$sub]) && isset($result[$sub][0]) && is_array($result[$sub][0])) {
                    $bags[] = $result[$sub][0];
                } else {
                    $bags[] = $result[$sub];
                }
            }
        }

        $normKey = static fn (string $k): string => strtolower(str_replace(['_', '-', ' '], '', $k));
        $parseCredit = static function ($v): ?int {
            if (is_int($v) || is_float($v)) {
                return (int) round((float) $v);
            }
            if (!is_string($v)) {
                return null;
            }
            $s = trim($v);
            if ($s === '') {
                return null;
            }
            if (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $s)) {
                return (int) str_replace('.', '', $s);
            }
            $s = str_replace(',', '.', $s);
            return is_numeric($s) ? (int) round((float) $s) : null;
        };

        $smsKeys   = ['smskredi', 'kredi', 'kalankredi', 'smsbakiye', 'bakiye', 'kalanbakiye', 'smscredit', 'credit', 'remainingcredit', 'smskontor', 'kontor', 'kalankontor', 'balance', 'smsbalance'];
        $wpKeys    = ['wpkredi', 'whatsappkredi', 'wakredi', 'wpbakiye', 'whatsappbakiye', 'wpcredit', 'whatsappcredit', 'wpkontor', 'whatsappkontor'];
        $titleKeys = ['basliklar', 'baslik', 'titles', 'sendertitles', 'originators', 'gondericibasliklari'];
        $nameKeys  = ['kurumadi', 'okuladi', 'adsoyad', 'unvan', 'company', 'kullaniciadi'];

        $smsCredit   = null;
        $wpCredit    = null;
        $titles      = [];
        $accountName = '';

        foreach ($bags as $bag) {
            foreach ($bag as $k => $v) {
                if (!is_string($k)) {
                    continue;
                }
                $nk = $normKey($k);
                if ($smsCredit === null && in_array($nk, $smsKeys, true)) {
                    $c = $parseCredit($v);
                    if ($c !== null) {
                        $smsCredit = $c;
                    }
                } elseif ($wpCredit === null && in_array($nk, $wpKeys, true)) {
                    $c = $parseCredit($v);
                    if ($c !== null) {
                        $wpCredit = $c;
                    }
                } elseif ($titles === [] && in_array($nk, $titleKeys, true)) {
                    if (is_string($v) && trim($v) !== '') {
                        $titles[] = trim($v);
                    } elseif (is_array($v)) {
                        foreach ($v as $item) {
                            if (is_string($item) && trim($item) !== '') {
                                $titles[] = trim($item);
                            } elseif (is_array($item)) {
                                foreach (['baslik', 'title', 'name', 'ad', 'originator'] as $tk) {
                                    if (isset($item[$tk]) && is_string($item[$tk]) && trim($item[$tk]) !== '') {
                                        $titles[] = trim($item[$tk]);
                                        break;
                                    }
                                }
                            }
                        }
                    }
                } elseif ($accountName === '' && in_array($nk, $nameKeys, true) && is_string($v) && trim($v) !== '') {
                    $accountName = trim($v);
                }
            }
        }

        return [
            'sms_credit'       => $smsCredit ?? 0,
            'sms_credit_known' => $smsCredit !== null,
            'wp_credit'        => $wpCredit ?? 0,
            'wp_credit_known'  => $wpCredit !== null,
            'titles'           => array_values(array_unique($titles)),
            'account_name'     => $accountName,
        ];
    }

    // ----------------------------------------------------------------
    // YARDIMCI — PRIVATE
    // ----------------------------------------------------------------

    public function hasCredentials(): bool
    {
        return $this->apiUsername !== '' && $this->apiPassword !== '';
    }

    /**
     * Telefon numarasını normalize et: 05xxxxxxxxx formatına çevir.
     */
    private function normalizePhone(string $phone): string
    {
        // Sistem 5XXXXXXXXX saklar (core/Phone.php); ilksms 05XXXXXXXXX bekler
        return Phone::local($phone);
    }

    /**
     * Mesajda Türkçe karakter varsa 'turkce', yoksa 'normal' döndür.
     */
    private function detectType(string $message): string
    {
        return self::detectTypeStatic($message);
    }

    /**
     * ilksms API çağrısı yap (HTTP POST + JSON gövde).
     */
    private function apiCall(string $endpoint, array $data, int $timeout = 30): array
    {
        $url  = $this->baseUrl . ltrim($endpoint, '/');
        $json = self::encodePayload($data);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json; charset=utf-8',
                'Accept: application/json',
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        $errno    = curl_errno($ch);
        curl_close($ch);

        if ($error) {
            error_log("SmsService API error ($endpoint): $error");
            // Bağlantı hiç kurulamadıysa mesaj kesin gitmedi; yanıt beklenirken koptuysa gitmiş olabilir (v97)
            return ['status' => false, 'state' => false, 'message' => 'API bağlantı hatası: ' . $error]
                + (in_array($errno, self::NOT_SENT_ERRNO, true) ? [] : ['uncertain' => true]);
        }

        $decoded = is_string($response) ? json_decode($response, true) : null;

        if ($httpCode === 404) {
            error_log("SmsService API HTTP 404 ($endpoint)");
            return [
                'status'    => false,
                'state'     => false,
                'http_code' => 404,
                'message'   => "API uç noktası bulunamadı (/api/{$endpoint}, HTTP 404).",
            ];
        }

        if ($httpCode >= 400 && $httpCode < 500) {
            $errMsg = is_array($decoded)
                ? self::extractMessage($decoded, "API isteği reddedildi (HTTP {$httpCode}).")
                : "API isteği reddedildi (HTTP {$httpCode}).";
            error_log("SmsService API HTTP {$httpCode} ($endpoint): {$errMsg}");
            return array_merge(is_array($decoded) ? $decoded : [], [
                'status'    => false,
                'state'     => false,
                'http_code' => $httpCode,
                'message'   => $errMsg,
            ]);
        }

        if ($httpCode >= 500 || $httpCode === 0) {
            $snippet = mb_substr(trim((string) $response), 0, 500);
            error_log("SmsService API HTTP {$httpCode} ($endpoint): {$snippet}");
            $errMsg = is_array($decoded)
                ? self::extractMessage($decoded, "İlkSMS sunucu hatası (HTTP {$httpCode}).")
                : "İlkSMS sunucu hatası (HTTP {$httpCode}).";
            return array_merge(is_array($decoded) ? $decoded : [], [
                'status'    => false,
                'state'     => false,
                'http_code' => $httpCode,
                'message'   => $errMsg,
                'uncertain' => true,
            ]);
        }

        if (!is_array($decoded)) {
            $snippet = mb_substr(trim((string) $response), 0, 500);
            error_log("SmsService API invalid JSON ($endpoint, HTTP {$httpCode}): {$snippet}");
            return ['status' => false, 'state' => false, 'http_code' => $httpCode, 'message' => 'Geçersiz API yanıtı.', 'uncertain' => true];
        }

        return $decoded;
    }

    /** Tek mesajın kaydı. */
    private function log(string $phone, string $message, string $channel, bool $success, ?array $apiResponse = null, array $who = []): void
    {
        $this->logMany([['telefon' => $phone, 'mesaj' => $message]], $channel, $success, $apiResponse, [$who]);
    }

    /** Gönderim kaydı: parça başına tek çok-satırlı INSERT. $who: satır sırasıyla batch_id / student_id / user_id. */
    private function logMany(array $chunk, string $channel, bool $success, ?array $apiResponse = null, array $who = []): void
    {
        if (!$chunk) {
            return;
        }
        try {
            $db     = Database::getInstance()->getConnection();
            $linked = SmsBatches::ready($db);
            $resp   = json_encode($apiResponse, JSON_UNESCAPED_UNICODE);
            $status = $success ? 'sent' : 'failed';
            $by     = Auth::id();
            $rows   = [];
            $vals   = [];
            foreach (array_values($chunk) as $i => $p) {
                $rows[] = '(?, ?, ?, ?, ?, ?, NOW()' . ($linked ? ', ?, ?, ?' : '') . ')';
                array_push($vals, $p['telefon'], $linked ? $p['mesaj'] : mb_substr($p['mesaj'], 0, 500), $channel, $status, $resp, $by);
                if ($linked) {
                    $w = $who[$i] ?? [];
                    array_push($vals, $w['batch_id'] ?? null, $w['student_id'] ?? null, $w['user_id'] ?? null);
                }
            }
            $db->prepare('INSERT INTO sms_logs (phone, message, channel, status, api_response, sent_by, created_at'
                . ($linked ? ', batch_id, student_id, user_id' : '') . ') VALUES ' . implode(', ', $rows))->execute($vals);
        } catch (\Exception $e) {
            error_log('SmsService::logMany error: ' . $e->getMessage());
        }
    }

    // ----------------------------------------------------------------
    // DURUM
    // ----------------------------------------------------------------

    public function isEnabled(): bool     { return $this->smsEnabled; }
    /** SMS açık, API bilgileri ve onaylı gönderici başlığı tam mı? */
    public function isReady(): bool       { return $this->smsEnabled && $this->hasCredentials() && $this->senderTitle !== ''; }
    public function isWpEnabled(): bool   { return $this->wpEnabled; }
    public function getSenderTitle(): string { return $this->senderTitle; }

    /**
     * Singleton cache temizle (ayarlar değiştiğinde).
     */
    public static function resetInstance(): void
    {
        self::$instance = null;
    }
}

