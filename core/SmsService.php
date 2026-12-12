<?php
/**
 * SmsService — ilksms.com API Entegrasyonu
 *
 * SMS ve WhatsApp mesajları göndermek için merkezi servis.
 * Tüm API çağrıları bu sınıf üzerinden yapılır.
 *
 * Kullanım:
 *   $sms = SmsService::getInstance();
 *   $sms->send('05xxxxxxxxx', 'Mesaj metni');
 *   $sms->sendBulk(['05xx' => 'Mesaj 1', '05yy' => 'Mesaj 2']);
 *   $sms->sendWhatsApp('05xxxxxxxxx', 'WhatsApp mesajı');
 *   $sms->getBalance();
 */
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

            $this->apiUsername  = $settings['sms_api_username']  ?? '';
            $this->apiPassword = $settings['sms_api_password']  ?? '';
            $this->senderTitle = $settings['sms_sender_title']  ?? '';
            $this->smsEnabled  = ($settings['sms_enabled']      ?? '0') === '1';
            $this->wpEnabled   = ($settings['whatsapp_enabled'] ?? '0') === '1';

        } catch (\Exception $e) {
            error_log('SmsService::loadSettings error: ' . $e->getMessage());
        }
    }

    // ----------------------------------------------------------------
    // TEK SMS GÖNDER
    // ----------------------------------------------------------------

    /**
     * Tek kişiye SMS gönder.
     *
     * @param string      $phone   05xxxxxxxxx formatında
     * @param string      $message Mesaj metni
     * @param string|null $type    'normal' (160 kar) veya 'turkce' (155 kar)
     * @return array       ['success' => bool, 'message' => string, 'raw' => mixed]
     */
    public function send(string $phone, string $message, ?string $type = null): array
    {
        if (!$this->smsEnabled) {
            return ['success' => false, 'message' => 'SMS servisi devre dışı.', 'raw' => null];
        }

        if (!$this->hasCredentials()) {
            return ['success' => false, 'message' => 'SMS API bilgileri eksik.', 'raw' => null];
        }

        $phone = $this->normalizePhone($phone);
        if (!$phone) {
            return ['success' => false, 'message' => 'Geçersiz telefon numarası.', 'raw' => null];
        }

        $type = $type ?? $this->detectType($message);

        $payload = [
            ['mesaj' => $message, 'telefon' => $phone],
        ];

        $result = $this->apiCall('ntonsms', [
            'apiUsername'  => $this->apiUsername,
            'apiPassword'  => $this->apiPassword,
            'baslik'       => $this->senderTitle,
            'tur'          => $type,
            'telMesajlar'  => json_encode($payload),
        ]);

        $success = isset($result['status']) && $result['status'] === true;

        // Log
        $this->log($phone, $message, 'sms', $success, $result);

        return [
            'success' => $success,
            'message' => $success ? 'SMS gönderildi.' : ($result['message'] ?? 'Gönderim başarısız.'),
            'raw'     => $result,
        ];
    }

    // ----------------------------------------------------------------
    // TOPLU SMS GÖNDER (N-to-N)
    // ----------------------------------------------------------------

    /**
     * Farklı kişilere farklı mesajlar gönder.
     *
     * @param array $recipients [['phone' => '05xx', 'message' => 'Mesaj'], ...]
     * @return array ['success' => bool, 'sent' => int, 'failed' => int, 'raw' => mixed]
     */
    public function sendBulk(array $recipients): array
    {
        if (!$this->smsEnabled || !$this->hasCredentials()) {
            return ['success' => false, 'sent' => 0, 'failed' => count($recipients), 'raw' => null];
        }

        $payload = [];
        foreach ($recipients as $r) {
            $phone = $this->normalizePhone($r['phone'] ?? '');
            if (!$phone) continue;
            $payload[] = ['mesaj' => $r['message'], 'telefon' => $phone];
        }

        if (empty($payload)) {
            return ['success' => false, 'sent' => 0, 'failed' => count($recipients), 'raw' => null];
        }

        // Aşama 4: 1000+ alıcı tek API çağrısında 30 sn sınırına takılıyordu → parçalı gönderim.
        // Her parça ayrı çağrı; bir parçanın hatası diğerlerini durdurmaz. Loglar parça başına tek INSERT.
        @set_time_limit(max(60, 30 * (int) ceil(count($payload) / self::BULK_CHUNK) + 30));

        $sent    = 0;
        $results = [];
        foreach (array_chunk($payload, self::BULK_CHUNK) as $chunk) {
            $result = $this->apiCall('ntonsms', [
                'apiUsername'  => $this->apiUsername,
                'apiPassword'  => $this->apiPassword,
                'baslik'       => $this->senderTitle,
                'tur'          => 'turkce',
                'telMesajlar'  => json_encode($chunk),
            ]);
            $ok = isset($result['status']) && $result['status'] === true;
            if ($ok) {
                $sent += count($chunk);
            }
            $results[] = $result;
            $this->logMany($chunk, 'sms', $ok, $result);
        }

        return [
            'success' => $sent > 0,
            'sent'    => $sent,
            'failed'  => count($recipients) - $sent,
            'raw'     => count($results) === 1 ? $results[0] : $results,
        ];
    }

    // ----------------------------------------------------------------
    // AYNI MESAJI BİRDEN FAZLA KİŞİYE GÖNDER
    // ----------------------------------------------------------------

    /**
     * Aynı mesajı birden fazla kişiye gönder (toplu bildirim).
     *
     * @param array  $phones  ['05xxx', '05yyy', ...]
     * @param string $message Tek mesaj metni
     * @return array
     */
    public function sendSame(array $phones, string $message): array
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
        return $this->sendBulk($recipients);
    }

    // ----------------------------------------------------------------
    // WHATSAPP MESAJI GÖNDER
    // ----------------------------------------------------------------

    /**
     * WhatsApp mesajı gönder (ilksms WhatsApp API üzerinden).
     *
     * @param string $phone   05xxxxxxxxx formatında
     * @param string $message Mesaj metni
     * @return array
     */
    public function sendWhatsApp(string $phone, string $message): array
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

        $success = isset($result['status']) && $result['status'] === true;
        $this->log($phone, $message, 'whatsapp', $success, $result);

        return [
            'success' => $success,
            'message' => $success ? 'WhatsApp mesajı gönderildi.' : ($result['message'] ?? 'Gönderim başarısız.'),
            'raw'     => $result,
        ];
    }

    // ----------------------------------------------------------------
    // BAKİYE SORGULA
    // ----------------------------------------------------------------

    /**
     * @return array ['success' => bool, 'sms_credit' => int, 'wp_credit' => int, ...]
     */
    public function getBalance(): array
    {
        if (!$this->hasCredentials()) {
            return ['success' => false, 'message' => 'API bilgileri eksik.'];
        }

        $result = $this->apiCall('kullanicibilgi', [
            'apiUsername' => $this->apiUsername,
            'apiPassword' => $this->apiPassword,
        ]);

        return [
            'success'    => isset($result['status']) && $result['status'] === true,
            'sms_credit' => (int) ($result['smsKredi']  ?? 0),
            'wp_credit'  => (int) ($result['wpKredi']   ?? 0),
            'raw'        => $result,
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
    // YARDIMCI — PRIVATE
    // ----------------------------------------------------------------

    private function hasCredentials(): bool
    {
        return $this->apiUsername !== '' && $this->apiPassword !== '';
    }

    /**
     * Telefon numarasını normalize et: 05xxxxxxxxx formatına çevir.
     */
    private function normalizePhone(string $phone): string
    {
        // Boşluk, tire, parantez temizle
        $phone = preg_replace('/[\s\-\(\)\+]/', '', $phone);

        // +90 veya 90 ile başlıyorsa kaldır ve 0 ekle
        if (str_starts_with($phone, '90') && strlen($phone) === 12) {
            $phone = '0' . substr($phone, 2);
        }

        // 5xx ile başlıyorsa 0 ekle
        if (str_starts_with($phone, '5') && strlen($phone) === 10) {
            $phone = '0' . $phone;
        }

        // Doğrulama: 05xxxxxxxxx (11 hane)
        if (preg_match('/^05\d{9}$/', $phone)) {
            return $phone;
        }

        return '';
    }

    /**
     * Mesajda Türkçe karakter varsa 'turkce', yoksa 'normal' döndür.
     */
    private function detectType(string $message): string
    {
        return preg_match('/[çğıöşüÇĞİÖŞÜ]/', $message) ? 'turkce' : 'normal';
    }

    /**
     * ilksms API çağrısı yap.
     */
    private function apiCall(string $endpoint, array $data): array
    {
        $url = $this->baseUrl . $endpoint;

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json',
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            error_log("SmsService API error ($endpoint): $error");
            return ['status' => false, 'message' => 'API bağlantı hatası: ' . $error];
        }

        $decoded = json_decode($response, true);
        if ($decoded === null) {
            error_log("SmsService API invalid JSON ($endpoint): $response");
            return ['status' => false, 'message' => 'Geçersiz API yanıtı.'];
        }

        return $decoded;
    }

    /**
     * SMS/WhatsApp logunu veritabanına kaydet.
     */
    private function log(string $phone, string $message, string $channel, bool $success, ?array $apiResponse = null): void
    {
        try {
            $db = Database::getInstance()->getConnection();
            $db->prepare("
                INSERT INTO sms_logs (phone, message, channel, status, api_response, sent_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ")->execute([
                $phone,
                mb_substr($message, 0, 500),
                $channel,
                $success ? 'sent' : 'failed',
                json_encode($apiResponse, JSON_UNESCAPED_UNICODE),
                Auth::id(),
            ]);
        } catch (\Exception $e) {
            error_log('SmsService::log error: ' . $e->getMessage());
        }
    }

    /** Toplu gönderim logu: parça başına tek çok-satırlı INSERT (satır başına sorgu yerine). */
    private function logMany(array $chunk, string $channel, bool $success, ?array $apiResponse = null): void
    {
        if (!$chunk) {
            return;
        }
        try {
            $db     = Database::getInstance()->getConnection();
            $resp   = json_encode($apiResponse, JSON_UNESCAPED_UNICODE);
            $status = $success ? 'sent' : 'failed';
            $by     = Auth::id();
            $rows   = [];
            $vals   = [];
            foreach ($chunk as $p) {
                $rows[] = '(?, ?, ?, ?, ?, ?, NOW())';
                array_push($vals, $p['telefon'], mb_substr($p['mesaj'], 0, 500), $channel, $status, $resp, $by);
            }
            $db->prepare("
                INSERT INTO sms_logs (phone, message, channel, status, api_response, sent_by, created_at)
                VALUES " . implode(', ', $rows)
            )->execute($vals);
        } catch (\Exception $e) {
            error_log('SmsService::logMany error: ' . $e->getMessage());
        }
    }

    // ----------------------------------------------------------------
    // DURUM
    // ----------------------------------------------------------------

    public function isEnabled(): bool     { return $this->smsEnabled; }
    /** SMS açık ve API bilgileri tam mı? (Finans 5d hatırlatma ön denetimi) */
    public function isReady(): bool       { return $this->smsEnabled && $this->hasCredentials(); }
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
