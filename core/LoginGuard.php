<?php
require_once __DIR__ . '/SchemaCache.php';
/**
 * LoginGuard — Giriş Bot Koruması (v20)
 *
 * 1) Hatalı giriş sayacı: `login_attempts` tablosunda IP ve kullanıcı adı (SHA-256 özeti) bazında
 *    tutulur; çerez/oturum silmek sayacı sıfırlamaz. Tablo yoksa (migrasyon öncesi) eski
 *    oturum tabanlı RateLimit'e düşer.
 *      - Aynı IP'den 15 dk içinde 5 hata  → 15 dk engel
 *      - Aynı kullanıcı adına 15 dk içinde 10 hata → 15 dk engel
 * 2) Matematik sorusu: ilk hatalı girişten sonra (IP, kullanıcı adı veya oturum bazında)
 *    giriş formunda sunucuda üretilen basit bir soru çıkar. Cevap oturumda tutulur, tek
 *    kullanımlıktır ve 5 dakikada geçersiz olur. Soru yanlışsa şifre hiç denenmez.
 *
 * Saf fonksiyonlar (newChallenge / checkAnswer / identifierHash) DB'siz test edilebilir.
 */
class LoginGuard
{
    public const WINDOW_MINUTES       = 15;
    public const MAX_IP_FAILS         = 5;
    public const MAX_IDENTIFIER_FAILS = 10;
    public const CHALLENGE_TTL        = 300;

    private const SESSION_CHALLENGE = '_login_challenge';

    /** Sistem Ayarları › Güvenlik (v32); ayar yoksa yukarıdaki sabitler. */
    public static function windowMinutes(): int
    {
        return class_exists('SystemSettings')
            ? SystemSettings::int('security_login_window_minutes', self::WINDOW_MINUTES)
            : self::WINDOW_MINUTES;
    }

    public static function maxIpFails(): int
    {
        return class_exists('SystemSettings')
            ? SystemSettings::int('security_login_max_ip_fails', self::MAX_IP_FAILS)
            : self::MAX_IP_FAILS;
    }

    public static function maxIdentifierFails(): int
    {
        return class_exists('SystemSettings')
            ? SystemSettings::int('security_login_max_user_fails', self::MAX_IDENTIFIER_FAILS)
            : self::MAX_IDENTIFIER_FAILS;
    }
    private const SESSION_REQUIRED  = '_login_challenge_required';

    private static ?bool $tableReady = null;

    // ----------------------------------------------------------------
    // Saf yardımcılar (test edilebilir)
    // ----------------------------------------------------------------

    /** Kullanıcı adı/TC/e-posta değeri açık saklanmaz: küçük harf + boşluksuz SHA-256. */
    public static function identifierHash(string $identifier): string
    {
        // Telefonla girişte «0532…», «532…», «+90 532…» aynı kimlik sayılır (v33)
        $phone = class_exists('Phone') ? Phone::normalize($identifier) : null;
        return hash('sha256', $phone ?? mb_strtolower(trim($identifier), 'UTF-8'));
    }

    /**
     * Yeni matematik sorusu üretir: toplama (1-9 + 1-9) veya çıkarma (sonuç negatif olmaz).
     *
     * @return array{question:string, answer:int, expires:int}
     */
    public static function newChallenge(?int $now = null): array
    {
        $now = $now ?? time();
        $a = random_int(2, 9);
        $b = random_int(1, 9);
        if (random_int(0, 1) === 1 && $a > $b) {
            return ['question' => "{$a} − {$b}", 'answer' => $a - $b, 'expires' => $now + self::CHALLENGE_TTL];
        }
        return ['question' => "{$a} + {$b}", 'answer' => $a + $b, 'expires' => $now + self::CHALLENGE_TTL];
    }

    /** Verilen cevap soruyla eşleşiyor ve süresi dolmamış mı? */
    public static function checkAnswer(?array $challenge, string $given, ?int $now = null): bool
    {
        $now = $now ?? time();
        if (!is_array($challenge) || !isset($challenge['answer'], $challenge['expires'])) {
            return false;
        }
        if ($now > (int) $challenge['expires']) {
            return false;
        }
        $given = trim($given);
        if ($given === '' || !preg_match('/^-?\d{1,3}$/', $given)) {
            return false;
        }
        return (int) $given === (int) $challenge['answer'];
    }

    // ----------------------------------------------------------------
    // Oturumdaki soru
    // ----------------------------------------------------------------

    /** Giriş formunda gösterilecek soru (yoksa veya süresi dolduysa yenisi üretilir). */
    public static function currentQuestion(): string
    {
        $c = $_SESSION[self::SESSION_CHALLENGE] ?? null;
        if (!is_array($c) || time() > (int) ($c['expires'] ?? 0) - 30) {
            $c = self::newChallenge();
            $_SESSION[self::SESSION_CHALLENGE] = $c;
        }
        return (string) $c['question'];
    }

    /** Gönderilen cevabı doğrular ve soruyu tüketir (tek kullanımlık). */
    public static function verifyAndConsume(string $given): bool
    {
        $c  = $_SESSION[self::SESSION_CHALLENGE] ?? null;
        unset($_SESSION[self::SESSION_CHALLENGE]);
        return self::checkAnswer(is_array($c) ? $c : null, $given);
    }

    /** Bu oturumda bir hata olduysa soru gösterilmeye devam eder. */
    public static function markRequired(): void
    {
        $_SESSION[self::SESSION_REQUIRED] = time();
    }

    /** Soru gerekli mi? (oturumda hata, IP'de veya bu kullanıcı adında son 15 dk içinde hata) */
    public static function challengeRequired(string $ip, ?string $identifier = null): bool
    {
        $mark = (int) ($_SESSION[self::SESSION_REQUIRED] ?? 0);
        if ($mark > 0 && time() - $mark < self::windowMinutes() * 60) {
            return true;
        }
        if (!self::tableReady()) {
            return RateLimit::remaining($ip) < RateLimit::maxAttempts();
        }
        if (self::countFails('ip_address', $ip) > 0) {
            return true;
        }
        return $identifier !== null && $identifier !== ''
            && self::countFails('identifier_hash', self::identifierHash($identifier)) > 0;
    }

    // ----------------------------------------------------------------
    // Hatalı deneme sayacı
    // ----------------------------------------------------------------

    public static function isBlocked(string $ip, string $identifier): bool
    {
        if (!self::tableReady()) {
            return RateLimit::isBlocked($ip);
        }
        return self::countFails('ip_address', $ip) >= self::maxIpFails()
            || ($identifier !== '' && self::countFails('identifier_hash', self::identifierHash($identifier)) >= self::maxIdentifierFails());
    }

    public static function recordFail(string $ip, string $identifier): void
    {
        self::markRequired();
        if (!self::tableReady()) {
            RateLimit::recordFail($ip);
            return;
        }
        try {
            $db = Database::getInstance()->getConnection();
            $db->prepare("INSERT INTO login_attempts (ip_address, identifier_hash, attempted_at) VALUES (?, ?, NOW())")
               ->execute([mb_substr($ip, 0, 64), self::identifierHash($identifier)]);
            // Ara sıra eski kayıtları temizle
            if (random_int(1, 50) === 1) {
                $db->exec("DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)");
            }
        } catch (\Throwable $e) {
            RateLimit::recordFail($ip);
        }
    }

    /** Başarılı girişte bu kullanıcı adının sayacı ve oturum işareti temizlenir. */
    public static function clear(string $ip, string $identifier): void
    {
        unset($_SESSION[self::SESSION_REQUIRED], $_SESSION[self::SESSION_CHALLENGE]);
        RateLimit::clearFails($ip);
        if (!self::tableReady()) {
            return;
        }
        try {
            Database::getInstance()->getConnection()
                ->prepare("DELETE FROM login_attempts WHERE identifier_hash = ?")
                ->execute([self::identifierHash($identifier)]);
        } catch (\Throwable $e) { /* devam */ }
    }

    // ----------------------------------------------------------------
    // Hesap bazında sayaç (v32: 4 rakamlı geçici şifre koruması)
    // ----------------------------------------------------------------

    /** Hesap sayacı anahtarı: kullanıcı adının yazılışından bağımsız (telefon «0532…», «+90 532…» aynı hesap). */
    public static function accountKey(int $userId): string
    {
        return hash('sha256', 'account#' . $userId);
    }

    /**
     * Hesaba bir hatalı deneme yazar ve son $hours saatteki hatalı deneme sayısını döndürür.
     * Tablo yoksa (migrasyon öncesi) 0 döner: koruma yalnız IP/kullanıcı adı sınırıyla çalışır.
     */
    public static function recordAccountFail(int $userId, int $hours = 24): int
    {
        if ($userId < 1 || !self::tableReady()) {
            return 0;
        }
        try {
            $db = Database::getInstance()->getConnection();
            $key = self::accountKey($userId);
            $db->prepare("INSERT INTO login_attempts (ip_address, identifier_hash, attempted_at) VALUES ('hesap', ?, NOW())")
               ->execute([$key]);
            $hours = max(1, min(24, $hours)); // eski kayıtlar 1 günde temizlenir
            $st = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE identifier_hash = ? AND attempted_at > (NOW() - INTERVAL {$hours} HOUR)");
            $st->execute([$key]);
            return (int) $st->fetchColumn();
        } catch (\Throwable $e) {
            error_log('LoginGuard::recordAccountFail: ' . $e->getMessage());
            return 0;
        }
    }

    /** Hesap sayacını sıfırlar (başarılı giriş ya da yeni geçici şifre paylaşımı). */
    public static function clearAccountFails(int $userId): void
    {
        if ($userId < 1 || !self::tableReady()) {
            return;
        }
        try {
            Database::getInstance()->getConnection()
                ->prepare("DELETE FROM login_attempts WHERE identifier_hash = ?")
                ->execute([self::accountKey($userId)]);
        } catch (\Throwable $e) { /* devam */ }
    }

    /** IP için kalan deneme hakkı (mesajda gösterilir). */
    public static function remaining(string $ip): int
    {
        if (!self::tableReady()) {
            return RateLimit::remaining($ip);
        }
        return max(0, self::maxIpFails() - self::countFails('ip_address', $ip));
    }

    /** Engelin kalkmasına kalan saniye (IP veya kullanıcı adı). */
    public static function retryAfter(string $ip, string $identifier): int
    {
        if (!self::tableReady()) {
            return RateLimit::retryAfter($ip);
        }
        $wait = 0;
        try {
            $db = Database::getInstance()->getConnection();
            $checks = [['ip_address', $ip, self::maxIpFails()]];
            if ($identifier !== '') {
                $checks[] = ['identifier_hash', self::identifierHash($identifier), self::maxIdentifierFails()];
            }
            foreach ($checks as [$col, $val, $max]) {
                // Penceredeki en yeni $max kaydın en eskisi düşünce engel kalkar
                $st = $db->prepare("
                    SELECT TIMESTAMPDIFF(SECOND, NOW(), attempted_at + INTERVAL " . self::windowMinutes() . " MINUTE)
                    FROM login_attempts
                    WHERE {$col} = ? AND attempted_at > (NOW() - INTERVAL " . self::windowMinutes() . " MINUTE)
                    ORDER BY attempted_at DESC
                    LIMIT 1 OFFSET " . ((int) $max - 1)
                );
                $st->execute([$val]);
                $sec = $st->fetchColumn();
                if ($sec !== false) {
                    $wait = max($wait, (int) $sec);
                }
            }
        } catch (\Throwable $e) {
            return self::windowMinutes() * 60;
        }
        return max(60, $wait);
    }

    // ----------------------------------------------------------------

    private static function countFails(string $column, string $value): int
    {
        if (!in_array($column, ['ip_address', 'identifier_hash'], true)) {
            return 0;
        }
        try {
            $st = Database::getInstance()->getConnection()->prepare("
                SELECT COUNT(*) FROM login_attempts
                WHERE {$column} = ? AND attempted_at > (NOW() - INTERVAL " . self::windowMinutes() . " MINUTE)
            ");
            $st->execute([$column === 'ip_address' ? mb_substr($value, 0, 64) : $value]);
            return (int) $st->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** `login_attempts` tablosu var mı? (migrasyon kartı `security_login_pin`) */
    public static function tableReady(): bool
    {
        if (self::$tableReady !== null) {
            return self::$tableReady;
        }
        try {
            self::$tableReady = SchemaCache::tableExists(Database::getInstance()->getConnection(), 'login_attempts');
        } catch (\Throwable $e) {
            self::$tableReady = false;
        }
        return self::$tableReady;
    }
}
