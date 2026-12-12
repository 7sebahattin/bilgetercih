<?php
/**
 * WebPush — Panel bildirimlerini cihaz bildirimi olarak gönderir (v32)
 *
 * Kütüphanesiz VAPID (RFC 8292) + aes128gcm şifreleme (RFC 8291), yalnız OpenSSL ve cURL.
 *   - Anahtar çifti Sistem Ayarları'ndan bir kez üretilir: genel anahtar `web_push_public_key`,
 *     özel anahtar (gizli) `web_push_private_key` — ikisi base64url, P-256.
 *   - Abonelikler `push_subscriptions` tablosunda (PushController abone/iptal).
 *   - `queue()` ile istek içinde toplanan bildirimler yanıt kullanıcıya gittikten sonra gönderilir.
 *   - 404/410 dönen (süresi dolmuş) abonelik silinir.
 * Bildirim gövdesi kısa tutulur (başlık + 1 satır + adres); özel anahtar hiçbir yere yazılmaz.
 */
require_once __DIR__ . '/SystemSettings.php';
require_once __DIR__ . '/SchemaCache.php';

final class WebPush
{
    private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
    private const SEC1_PREFIX = '30770201010420';
    private const SEC1_MIDDLE = 'a00a06082a8648ce3d030107a144034200';
    private const MAX_PER_REQUEST = 300;

    /** @var array<int, array{users:int[],title:string,body:string,url:string}> */
    private static array $queue = [];
    private static bool $shutdownRegistered = false;

    // ----------------------------------------------------------------
    // Durum
    // ----------------------------------------------------------------

    public static function supported(): bool
    {
        return function_exists('openssl_pkey_new') && function_exists('openssl_pkey_derive')
            && function_exists('hash_hkdf') && function_exists('curl_init');
    }

    public static function hasKeys(): bool
    {
        return strlen(self::b64d(SystemSettings::get('web_push_public_key', ''))) === 65
            && strlen(self::b64d(SystemSettings::get('web_push_private_key', ''))) === 32;
    }

    public static function tableReady(?\PDO $db = null): bool
    {
        try {
            return SchemaCache::tableExists($db ?? Database::getInstance()->getConnection(), 'push_subscriptions');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Migrasyon kartı «web_push»: cihaz abonelik tablosu. Var olan tabloyu silmez,
     * yalnız eksik kolonları ekler. Tekrar çalıştırılabilir.
     */
    public static function applySchema(\PDO $db): string
    {
        $actions = [];
        if (!SchemaCache::tableExists($db, 'push_subscriptions')) {
            $db->exec("
                CREATE TABLE IF NOT EXISTS push_subscriptions (
                    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    user_id      INT UNSIGNED NOT NULL,
                    endpoint     VARCHAR(500) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                    p256dh_key   VARCHAR(255) NOT NULL,
                    auth_key     VARCHAR(100) NOT NULL,
                    user_agent   VARCHAR(500) NULL DEFAULT NULL,
                    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    last_used_at DATETIME NULL DEFAULT NULL,
                    UNIQUE KEY uq_push_endpoint (endpoint),
                    KEY idx_push_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $actions[] = 'push_subscriptions tablosu oluşturuldu';
        } else {
            $cols = [
                'p256dh_key'   => 'VARCHAR(255) NULL DEFAULT NULL',
                'auth_key'     => 'VARCHAR(100) NULL DEFAULT NULL',
                'user_agent'   => 'VARCHAR(500) NULL DEFAULT NULL',
                'created_at'   => 'DATETIME NULL DEFAULT NULL',
                'last_used_at' => 'DATETIME NULL DEFAULT NULL',
            ];
            foreach ($cols as $c => $def) {
                if (!SchemaCache::columnExists($db, 'push_subscriptions', $c)) {
                    $db->exec("ALTER TABLE push_subscriptions ADD COLUMN {$c} {$def}");
                    $actions[] = "push_subscriptions.{$c} eklendi";
                }
            }
            if (!$actions) {
                $actions[] = 'push_subscriptions tablosu zaten hazır';
            }
        }
        SchemaCache::forget();
        return implode(', ', $actions) . '.';
    }

    /** Bildirimler gerçekten gidebilir mi? */
    public static function active(): bool
    {
        return SystemSettings::bool('web_push_enabled') && self::hasKeys() && self::supported() && self::tableReady();
    }

    /** Tarayıcıya verilecek genel anahtar (etkin değilse boş). */
    public static function publicKeyForClient(): string
    {
        return self::active() ? SystemSettings::get('web_push_public_key', '') : '';
    }

    // ----------------------------------------------------------------
    // Anahtar
    // ----------------------------------------------------------------

    /** Yeni P-256 anahtar çifti: ['public' => b64url(65), 'private' => b64url(32)] */
    public static function generateKeys(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            throw new \RuntimeException('Sunucu anahtar üretemedi (OpenSSL).');
        }
        $d = openssl_pkey_get_details($key);
        $x = str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $p = str_pad($d['ec']['d'], 32, "\0", STR_PAD_LEFT);
        return ['public' => self::b64e("\x04" . $x . $y), 'private' => self::b64e($p)];
    }

    // ----------------------------------------------------------------
    // Kuyruk
    // ----------------------------------------------------------------

    /**
     * Bildirimi kullanıcılara kuyruğa alır; yanıt gittikten sonra gönderilir.
     * Etkin değilse hiçbir şey yapmaz (çağıran tarafın hata yönetimi gerekmez).
     */
    public static function queue(array $userIds, string $title, string $body = '', string $url = '/panel/bildirimler'): void
    {
        try {
            $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
            if (!$userIds || !self::active()) return;
        } catch (\Throwable $e) {
            return;
        }
        self::$queue[] = [
            'users' => $userIds,
            'title' => mb_substr(trim($title), 0, 120),
            'body'  => mb_substr(trim($body), 0, 240),
            'url'   => self::localUrl($url),
        ];
        if (self::$shutdownRegistered) return;
        self::$shutdownRegistered = true;
        register_shutdown_function(static function (): void {
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            try {
                self::flush();
            } catch (\Throwable $e) {
                error_log('[webpush] ' . $e->getMessage());
            }
        });
    }

    /** Kuyruktakileri gönderir. Dönen: gönderilen bildirim sayısı. */
    public static function flush(): int
    {
        $items = self::$queue;
        self::$queue = [];
        if (!$items) return 0;
        $db   = Database::getInstance()->getConnection();
        $sent = 0;
        $budget = self::MAX_PER_REQUEST;
        foreach ($items as $it) {
            $ph = implode(',', array_fill(0, count($it['users']), '?'));
            $st = $db->prepare("SELECT id, endpoint, p256dh_key, auth_key FROM push_subscriptions WHERE user_id IN ({$ph})");
            $st->execute($it['users']);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $sub) {
                if ($budget-- <= 0) break 2;
                $r = self::send($sub, ['title' => $it['title'], 'body' => $it['body'], 'url' => $it['url'], 'tag' => 'bt-' . substr(md5($it['url'] . $it['title']), 0, 10)]);
                if ($r['ok']) {
                    $sent++;
                } elseif (!empty($r['gone'])) {
                    $db->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([(int) $sub['id']]);
                }
            }
        }
        return $sent;
    }

    // ----------------------------------------------------------------
    // Gönderim
    // ----------------------------------------------------------------

    /**
     * Tek aboneliğe gönderir. $sub: endpoint, p256dh_key, auth_key.
     * Dönen: ['ok'=>bool, 'status'=>int, 'gone'=>bool, 'error'=>string]
     */
    public static function send(array $sub, array $payload): array
    {
        try {
            $endpoint = (string) ($sub['endpoint'] ?? '');
            if (!preg_match('#^https://#i', $endpoint)) {
                return ['ok' => false, 'status' => 0, 'gone' => true, 'error' => 'Geçersiz abonelik adresi.'];
            }
            $body = self::encrypt(
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                self::b64d((string) ($sub['p256dh_key'] ?? '')),
                self::b64d((string) ($sub['auth_key'] ?? ''))
            );
            $parts    = parse_url($endpoint);
            $audience = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
            $jwt      = self::vapidJwt($audience);
            $pub      = SystemSettings::get('web_push_public_key', '');

            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/octet-stream',
                    'Content-Encoding: aes128gcm',
                    'TTL: 86400',
                    'Urgency: normal',
                    'Authorization: vapid t=' . $jwt . ', k=' . $pub,
                ],
            ]);
            curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err    = curl_error($ch);
            curl_close($ch);
            if ($status >= 200 && $status < 300) {
                return ['ok' => true, 'status' => $status, 'gone' => false, 'error' => ''];
            }
            return [
                'ok' => false, 'status' => $status, 'gone' => in_array($status, [404, 410], true),
                'error' => $status ? "Bildirim servisi {$status} döndürdü." : ('Bağlantı hatası: ' . mb_substr($err, 0, 120)),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'status' => 0, 'gone' => false, 'error' => $e->getMessage()];
        }
    }

    /** RFC 8291 aes128gcm gövdesi. */
    public static function encrypt(string $plain, string $uaPublic, string $authSecret): string
    {
        if (strlen($uaPublic) !== 65 || strlen($authSecret) !== 16) {
            throw new \RuntimeException('Abonelik anahtarları geçersiz.');
        }
        $eph = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($eph === false) throw new \RuntimeException('Geçici anahtar üretilemedi.');
        $d = openssl_pkey_get_details($eph);
        $asPublic = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);

        $peer   = openssl_pkey_get_public(self::publicPem($uaPublic));
        $shared = $peer ? openssl_pkey_derive($peer, $eph, 32) : false;
        if ($shared === false) throw new \RuntimeException('Ortak anahtar hesaplanamadı.');

        $ikm   = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPublic . $asPublic, $authSecret);
        $salt  = random_bytes(16);
        $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $tag   = '';
        $ct    = openssl_encrypt($plain . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($ct === false) throw new \RuntimeException('Şifreleme başarısız.');
        return $salt . pack('N', 4096) . chr(65) . $asPublic . $ct . $tag;
    }

    /** VAPID JWT (ES256, 12 saat). */
    public static function vapidJwt(string $audience): string
    {
        $subject = SystemSettings::get('contact_email', '') ?: SystemSettings::get('institution_email', '');
        $sub     = filter_var($subject, FILTER_VALIDATE_EMAIL) ? 'mailto:' . $subject : 'https://bilgetercih.com';
        $head    = self::b64e(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims  = self::b64e(json_encode(['aud' => $audience, 'exp' => time() + 43200, 'sub' => $sub], JSON_UNESCAPED_SLASHES));
        $input   = $head . '.' . $claims;
        $pkey    = openssl_pkey_get_private(self::privatePem(
            self::b64d(SystemSettings::get('web_push_private_key', '')),
            self::b64d(SystemSettings::get('web_push_public_key', ''))
        ));
        if ($pkey === false || !openssl_sign($input, $der, $pkey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('VAPID imzası oluşturulamadı.');
        }
        return $input . '.' . self::b64e(self::derToRaw($der));
    }

    // ----------------------------------------------------------------
    // Yardımcılar
    // ----------------------------------------------------------------

    public static function b64e(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    public static function b64d(string $s): string
    {
        $s = strtr(trim($s), '-_', '+/');
        $r = base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        return $r === false ? '' : $r;
    }

    public static function publicPem(string $raw65): string
    {
        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode(hex2bin(self::SPKI_PREFIX) . $raw65), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    public static function privatePem(string $d32, string $pub65): string
    {
        $der = hex2bin(self::SEC1_PREFIX) . $d32 . hex2bin(self::SEC1_MIDDLE) . $pub65;
        return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    }

    /** DER ECDSA imzası → 64 bayt r||s */
    public static function derToRaw(string $der): string
    {
        $pos = 2;
        if (ord($der[1]) & 0x80) $pos += ord($der[1]) & 0x7f;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $pos++; // 0x02
            $len = ord($der[$pos++]);
            $int = substr($der, $pos, $len);
            $pos += $len;
            $out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
        }
        return $out;
    }

    /** Yalnız panel içi göreli adres (dış bağlantı bildirime girmez). */
    private static function localUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || !str_starts_with($url, '/') || str_starts_with($url, '//')) {
            $url = '/panel/bildirimler';
        }
        $base = defined('APP_BASE') ? APP_BASE : '';
        return ($base !== '' && !str_starts_with($url, $base . '/')) ? $base . $url : $url;
    }
}
