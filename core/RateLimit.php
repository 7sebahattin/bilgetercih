<?php
/**
 * RateLimit — Brute-Force Koruması
 *
 * Aynı IP'den MAX_ATTEMPTS kez hatalı giriş yapılırsa
 * DECAY_MINUTES boyunca giriş engellenir.
 *
 * Depolama: PHP Session (basit ve portable).
 * Üretim ortamında APCu veya Redis ile değiştirilebilir.
 */
class RateLimit
{
    private const MAX_ATTEMPTS   = 5;
    private const DECAY_MINUTES  = 15;

    // ----------------------------------------------------------------

    public static function isBlocked(string $ip): bool
    {
        $data = self::getData($ip);
        if ($data === null) {
            return false;
        }

        if ($data['attempts'] >= self::MAX_ATTEMPTS) {
            $elapsed = time() - $data['first_at'];
            if ($elapsed < self::DECAY_MINUTES * 60) {
                return true;
            }
            // Süre doldu — temizle
            self::clear($ip);
        }

        return false;
    }

    public static function recordFail(string $ip): void
    {
        $key = self::key($ip);
        if (empty($_SESSION[$key])) {
            $_SESSION[$key] = ['attempts' => 0, 'first_at' => time()];
        }
        $_SESSION[$key]['attempts']++;
    }

    public static function clearFails(string $ip): void
    {
        self::clear($ip);
    }

    public static function maxAttempts(): int
    {
        return self::MAX_ATTEMPTS;
    }

    /** Kalan deneme sayısı */
    public static function remaining(string $ip): int
    {
        $data = self::getData($ip);
        if ($data === null) {
            return self::MAX_ATTEMPTS;
        }
        return max(0, self::MAX_ATTEMPTS - $data['attempts']);
    }

    /** Engel kalkana kadar kalan saniye */
    public static function retryAfter(string $ip): int
    {
        $data = self::getData($ip);
        if ($data === null) {
            return 0;
        }
        $elapsed = time() - $data['first_at'];
        return max(0, (self::DECAY_MINUTES * 60) - $elapsed);
    }

    // ----------------------------------------------------------------

    private static function key(string $ip): string
    {
        return '_rl_' . md5($ip);
    }

    private static function getData(string $ip): ?array
    {
        return $_SESSION[self::key($ip)] ?? null;
    }

    private static function clear(string $ip): void
    {
        unset($_SESSION[self::key($ip)]);
    }
}
