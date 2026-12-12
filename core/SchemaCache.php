<?php
/**
 * SchemaCache — «bu tablo / kolon var mı?» yoklamalarının önbelleği (Aşama 4).
 *
 * Panel her istekte migrasyon öncesi/sonrası davranışı seçmek için information_schema'ya
 * soruyordu (PIN kilidi, oturum doğrulama, dönem kolonları…). Bu sınıf:
 *   - istek içinde her soruyu bir kez sorar (statik önbellek),
 *   - OLUMLU cevabı oturumda da saklar: migrasyon kartları yalnızca tablo/kolon EKLER,
 *     dolayısıyla «var» cevabı sonraki isteklerde değişmez. «Yok» cevabı oturuma yazılmaz,
 *     yani kart çalıştırılır çalıştırılmaz bir sonraki istekte yeni yapı görülür.
 * Ana veritabanı (config/database.php) içindir; Bursluluk DB'si için kullanılmaz.
 */
final class SchemaCache
{
    private const SESSION_KEY = '_bt_schema_ok';

    /** @var array<string,bool> */
    private static array $memo = [];

    public static function tableExists(\PDO $db, string $table): bool
    {
        return self::remember('t:' . $table, static function () use ($db, $table): bool {
            $st = $db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
            $st->execute([$table]);
            return (int) $st->fetchColumn() > 0;
        });
    }

    public static function columnExists(\PDO $db, string $table, string $column): bool
    {
        return self::remember('c:' . $table . '.' . $column, static function () use ($db, $table, $column): bool {
            $st = $db->prepare("
                SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
            ");
            $st->execute([$table, $column]);
            return (int) $st->fetchColumn() > 0;
        });
    }

    /** Bu istekteki ve bu oturumdaki önbelleği temizler (migrasyon çalıştırıldıktan sonra). */
    public static function forget(): void
    {
        self::$memo = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[self::SESSION_KEY]);
        }
    }

    private static function remember(string $key, callable $probe): bool
    {
        $key = self::dbPrefix() . $key;
        if (array_key_exists($key, self::$memo)) {
            return self::$memo[$key];
        }
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION[self::SESSION_KEY][$key])) {
            return self::$memo[$key] = true;
        }
        try {
            $ok = (bool) $probe();
        } catch (\Throwable $e) {
            // Hata: bu istekte «yok» say, kalıcı yazma
            return self::$memo[$key] = false;
        }
        self::$memo[$key] = $ok;
        if ($ok && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::SESSION_KEY][$key] = true;
        }
        return $ok;
    }

    private static function dbPrefix(): string
    {
        return (defined('DB_NAME') ? DB_NAME : '') . '|';
    }
}
