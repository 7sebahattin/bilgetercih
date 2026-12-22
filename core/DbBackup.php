<?php
declare(strict_types=1);

/**
 * Veritabanı yedekleme (v67).
 *
 * - Her gün 17:00'den sonra ana ve bursluluk veritabanının sunucu yedeği alınır
 *   (hosting cron'u saatte bir `scripts/db_backup_cron.php`; cron çalışmazsa personelin
 *   ilk panel açılışı arka planda tetikler).
 * - Yedekler web'e kapalı `storage/backups/` altında, şifreli (AES-256) .zip olarak tutulur;
 *   her veritabanı için son 15 gün saklanır, eskiler silinir.
 * - Dosya akışla yazılır (bellek şişmez), tutarlı anlık görüntüyle okunur, yazıldıktan sonra
 *   açılıp sonundaki imza satırına kadar doğrulanır.
 * - 17:00'den sonra yönetici / muhasebe / kurucu / Süper Admin'in masaüstündeki ilk panel
 *   açılışında «Yedeği indir» penceresi çıkar (o gün biri indirince başkasına çıkmaz).
 *
 * Geri yükleme panelde YOK: .zip 7-Zip ile şifreyle açılır, içindeki .sql phpMyAdmin'den içe aktarılır.
 */
final class DbBackup
{
    public const TARGETS = [
        'main'      => 'Ana veritabanı',
        'bursluluk' => 'Bursluluk veritabanı',
    ];
    public const KEEP_DAYS      = 15;
    public const AUTO_HOUR      = 17;
    public const MAX_POSTPONE   = 2;
    public const POSTPONE_MIN   = 30;
    public const WINDOW_ROLES   = ['admin', 'yonetici', 'muhasebe', 'kurucu'];
    public const FOLDER_HINT    = 'D:\\BilgeTercihYedek';
    public const FOLDER_NAME    = 'BilgeTercihYedek';
    public const FOOTER         = '-- BT-YEDEK-SONU';
    public const LOCK           = 'bt_db_backup';
    public const RETRY_MINUTES  = 30;
    public const MAX_TRIES      = 3;
    public const CRON_STALE_HOURS = 26;
    public const FALLBACK_EVERY = 900;   // personel açılışında oturum başına en sık 15 dk'da bir denetim
    public const PASS_MIN       = 8;

    private const TABLES = ['db_backups', 'db_backup_events', 'db_backup_meta'];

    /** Test için saat ezme (Y-m-d H:i:s). */
    /** Yalnız testler için: zaman damgası (int) ya da tarih metni. */
    public static int|string|null $nowOverride = null;

    // ----------------------------------------------------------------
    // ŞEMA (migrasyon kartı `db_backup`)
    // ----------------------------------------------------------------

    public static function inspect(\PDO $db): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = SchemaCache::tableExists($db, $t);
        }
        return $out;
    }

    public static function ready(?\PDO $db = null): bool
    {
        try {
            $db ??= Database::getInstance()->getConnection();
            foreach (self::TABLES as $t) {
                if (!SchemaCache::tableExists($db, $t)) {
                    return false;
                }
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function apply(\PDO $db): string
    {
        $done = [];
        $db->exec("CREATE TABLE IF NOT EXISTS db_backups (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            target VARCHAR(20) NOT NULL,
            kind VARCHAR(20) NOT NULL DEFAULT 'auto',
            file_name VARCHAR(190) NULL,
            bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
            sql_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
            sha256 CHAR(64) NULL,
            tables_count INT UNSIGNED NOT NULL DEFAULT 0,
            rows_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            encrypted TINYINT(1) NOT NULL DEFAULT 0,
            app_version VARCHAR(20) NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'ok',
            error VARCHAR(500) NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            finished_at DATETIME NULL,
            removed_at DATETIME NULL,
            KEY idx_dbb_target (target, status, created_at),
            KEY idx_dbb_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done[] = 'db_backups';

        $db->exec("CREATE TABLE IF NOT EXISTS db_backup_events (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            backup_id INT UNSIGNED NULL,
            user_id INT UNSIGNED NOT NULL,
            event VARCHAR(20) NOT NULL,
            day DATE NOT NULL,
            until_at DATETIME NULL,
            method VARCHAR(20) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_dbe_day (day, event),
            KEY idx_dbe_user (user_id, day)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done[] = 'db_backup_events';

        $db->exec("CREATE TABLE IF NOT EXISTS db_backup_meta (
            meta_key VARCHAR(64) NOT NULL PRIMARY KEY,
            meta_value TEXT NULL,
            updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done[] = 'db_backup_meta';

        SchemaCache::forget();
        $dirNote = self::ensureDir() ? 'yedek klasörü hazır' : 'UYARI: storage/backups klasörü yazılamıyor';
        return 'Tablolar hazır: ' . implode(', ', $done) . '; ' . $dirNote . '.';
    }

    // ----------------------------------------------------------------
    // ZAMAN & KLASÖR
    // ----------------------------------------------------------------

    public static function now(): int
    {
        $o = self::$nowOverride;
        if (is_int($o)) {
            return $o;
        }
        if (is_string($o) && ($t = strtotime($o)) !== false) {
            return $t;
        }
        return time();
    }

    public static function nowSql(): string
    {
        return date('Y-m-d H:i:s', self::now());
    }

    public static function today(): string
    {
        return date('Y-m-d', self::now());
    }

    /** Bugünkü otomatik yedek saati geçti mi? */
    public static function afterAutoHour(?int $ts = null): bool
    {
        return (int) date('G', $ts ?? self::now()) >= self::AUTO_HOUR;
    }

    public static function autoStart(?string $day = null): string
    {
        return ($day ?? self::today()) . sprintf(' %02d:00:00', self::AUTO_HOUR);
    }

    public static function dir(): string
    {
        $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__);
        return $root . '/storage/backups';
    }

    public static function ensureDir(): bool
    {
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return false;
        }
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "# Yedekler web'e kapalıdır\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        }
        if (!is_file($dir . '/index.html')) {
            @file_put_contents($dir . '/index.html', '');
        }
        return is_writable($dir);
    }

    public static function aesSupported(): bool
    {
        return class_exists('ZipArchive')
            && method_exists('ZipArchive', 'setEncryptionName')
            && defined('ZipArchive::EM_AES_256')
            && (!method_exists('ZipArchive', 'isEncryptionMethodSupported')
                || \ZipArchive::isEncryptionMethodSupported(\ZipArchive::EM_AES_256, true));
    }

    /** Dosya adı yalnız kendi biçimimizde ve klasörün içinde kalır. */
    public static function validFileName(string $name): bool
    {
        return (bool) preg_match('/^bilgetercih-(main|bursluluk)-\d{4}-\d{2}-\d{2}-\d{4}(-\d+)?\.(zip|sql\.gz)$/', $name);
    }

    public static function filePath(string $name): ?string
    {
        if (!self::validFileName($name)) {
            return null;
        }
        $p = self::dir() . '/' . $name;
        return is_file($p) ? $p : null;
    }

    public static function newFileName(string $target, string $ext, ?int $ts = null): string
    {
        $ts ??= self::now();
        $base = 'bilgetercih-' . $target . '-' . date('Y-m-d-Hi', $ts);
        $name = $base . '.' . $ext;
        $n = 2;
        while (is_file(self::dir() . '/' . $name)) {
            $name = $base . '-' . $n . '.' . $ext;
            $n++;
        }
        return $name;
    }

    // ----------------------------------------------------------------
    // META (anahtar / değer)
    // ----------------------------------------------------------------

    public static function meta(\PDO $db, string $key): ?string
    {
        try {
            $st = $db->prepare("SELECT meta_value FROM db_backup_meta WHERE meta_key = ?");
            $st->execute([$key]);
            $v = $st->fetchColumn();
            return $v === false ? null : (string) $v;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function setMeta(\PDO $db, string $key, ?string $value): void
    {
        $st = $db->prepare("INSERT INTO db_backup_meta (meta_key, meta_value, updated_at) VALUES (?, ?, ?)
                            ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value), updated_at = VALUES(updated_at)");
        $st->execute([$key, $value, self::nowSql()]);
    }

    // ----------------------------------------------------------------
    // YEDEK ŞİFRESİ (zip şifresi)
    // ----------------------------------------------------------------

    /** Şifre kuralı: en az 8 karakter, en az bir harf ve bir rakam. */
    public static function passwordProblem(string $pass): ?string
    {
        if (mb_strlen($pass) < self::PASS_MIN) {
            return 'Yedek şifresi en az ' . self::PASS_MIN . ' karakter olmalı.';
        }
        if (!preg_match('/\p{L}/u', $pass) || !preg_match('/\d/', $pass)) {
            return 'Yedek şifresinde en az bir harf ve bir rakam olmalı.';
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $pass)) {
            return 'Yedek şifresinde görünmeyen karakter olamaz.';
        }
        return null;
    }

    /** Şifreyi sunucudaki anahtar dosyasıyla şifreleyip saklar. */
    public static function setPassword(\PDO $db, string $pass): void
    {
        $key = self::keyMaterial(true);
        if ($key === null) {
            throw new \RuntimeException('Yedek klasörüne (storage/backups) yazılamadığı için şifre saklanamadı.');
        }
        $iv  = random_bytes(12);
        $tag = '';
        $ct  = openssl_encrypt($pass, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) {
            throw new \RuntimeException('Şifre saklanamadı (OpenSSL).');
        }
        self::setMeta($db, 'zip_password', 'v1:' . base64_encode($iv . $tag . $ct));
        self::setMeta($db, 'password_set_at', self::nowSql());
    }

    public static function password(\PDO $db): ?string
    {
        $raw = self::meta($db, 'zip_password');
        if ($raw === null || !str_starts_with($raw, 'v1:')) {
            return null;
        }
        $key = self::keyMaterial(false);
        if ($key === null) {
            return null;
        }
        $bin = base64_decode(substr($raw, 3), true);
        if ($bin === false || strlen($bin) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($bin, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
        return ($plain === false || $plain === '') ? null : $plain;
    }

    public static function hasPassword(\PDO $db): bool
    {
        return self::password($db) !== null;
    }

    /** storage/backups/.anahtar — 32 baytlık rastgele anahtar (yalnız sunucuda). */
    private static function keyMaterial(bool $create): ?string
    {
        $file = self::dir() . '/.anahtar';
        if (is_file($file)) {
            $k = base64_decode(trim((string) @file_get_contents($file)), true);
            return ($k !== false && strlen($k) === 32) ? $k : null;
        }
        if (!$create || !self::ensureDir()) {
            return null;
        }
        $k = random_bytes(32);
        if (@file_put_contents($file, base64_encode($k), LOCK_EX) === false) {
            return null;
        }
        @chmod($file, 0600);
        return $k;
    }

    // ----------------------------------------------------------------
    // BAĞLANTI
    // ----------------------------------------------------------------

    public static function connection(string $target): ?\PDO
    {
        if ($target === 'main') {
            return Database::getInstance()->getConnection();
        }
        if ($target === 'bursluluk') {
            try {
                if (!class_exists('BurslulukDatabase')) {
                    require_once __DIR__ . '/BurslulukDatabase.php';
                }
                return BurslulukDatabase::getInstance()->getConnection();
            } catch (\Throwable $e) {
                return null;
            }
        }
        return null;
    }

    // ----------------------------------------------------------------
    // SQL DÖKÜMÜ (akışla dosyaya)
    // ----------------------------------------------------------------

    /**
     * Veritabanının tamamını (tüm tablolar, o anki yapılarıyla) dosyaya yazar.
     * @return array{tables:int, rows:int, bytes:int, sha256:string, views:int, triggers:int}
     */
    public static function dumpToFile(\PDO $pdo, string $target, string $path, ?\PDO $mainDb = null): array
    {
        $fh = @fopen($path, 'wb');
        if ($fh === false) {
            throw new \RuntimeException('Geçici yedek dosyası açılamadı.');
        }
        $hash  = hash_init('sha256');
        $bytes = 0;
        $write = static function (string $s) use ($fh, $hash, &$bytes): void {
            $s .= "\n";
            if (fwrite($fh, $s) !== strlen($s)) {
                throw new \RuntimeException('Yedek dosyası yazılamadı (disk dolu olabilir).');
            }
            hash_update($hash, $s);
            $bytes += strlen($s);
        };

        $prevTz  = null;
        $prevBuf = null;
        $inTx    = false;
        $isMysql = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql';
        $tables = $views = [];
        $rowsTotal = 0;
        $triggers = 0;
        try {
            if ($isMysql) {
                $prevTz = (string) $pdo->query("SELECT @@session.time_zone")->fetchColumn();
                $pdo->exec("SET SESSION time_zone = '+00:00'");
                $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ");
                $pdo->exec("START TRANSACTION WITH CONSISTENT SNAPSHOT");
                $inTx = true;
            }
            $dbName = (string) ($pdo->query("SELECT DATABASE()")->fetchColumn() ?: $target);

            $st = $pdo->query('SHOW FULL TABLES');
            while ($row = $st->fetch(\PDO::FETCH_NUM)) {
                $type = strtoupper((string) ($row[1] ?? 'BASE TABLE'));
                if (str_contains($type, 'VIEW')) {
                    $views[] = (string) $row[0];
                } else {
                    $tables[] = (string) $row[0];
                }
            }
            $st->closeCursor();
            try {
                $triggers = count($pdo->query('SHOW TRIGGERS')->fetchAll());
            } catch (\Throwable $e) {
                $triggers = 0;
            }

            $write('-- ================================================================');
            $write('-- Bilge Tercih Veritabanı Yedeği');
            $write('-- Hedef            : ' . $target . ' (' . self::safeComment($dbName) . ')');
            $write('-- Oluşturma        : ' . date('d.m.Y H:i:s', self::now()) . ' (' . date_default_timezone_get() . ')');
            $write('-- Uygulama sürümü  : ' . (defined('APP_VERSION') ? APP_VERSION : '?'));
            $write('-- Tablo sayısı     : ' . count($tables) . ($views ? ' (+' . count($views) . ' görünüm)' : ''));
            foreach (self::migrationLines($mainDb ?? ($target === 'main' ? $pdo : null)) as $ml) {
                $write('-- ' . $ml);
            }
            if ($triggers > 0) {
                $write('-- UYARI: veritabanında ' . $triggers . ' tetikleyici var, bu yedeğe alınmadı.');
            }
            $write('-- Geri yükleme     : .zip 7-Zip ile yedek şifresiyle açılır, bu .sql phpMyAdmin > İçe aktar ile yüklenir.');
            $write('-- ================================================================');
            $write('');
            $write('SET NAMES utf8mb4;');
            $write('SET FOREIGN_KEY_CHECKS = 0;');
            $write('SET UNIQUE_CHECKS = 0;');
            $write("SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';");
            $write("SET time_zone = '+00:00';");
            $write('');

            if ($isMysql) {
                $prevBuf = $pdo->getAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
            }

            foreach ($tables as $table) {
                $q = self::qi($table);
                $write('-- ----------------------------------------------------------------');
                $write('-- Tablo: ' . self::safeComment($table));
                $write('-- ----------------------------------------------------------------');
                $write("DROP TABLE IF EXISTS {$q};");
                $create = $pdo->query("SHOW CREATE TABLE {$q}")->fetch(\PDO::FETCH_NUM);
                $createSql = (string) ($create[1] ?? '');
                if ($createSql === '') {
                    throw new \RuntimeException("Tablo yapısı okunamadı: {$table}");
                }
                $write($createSql . ';');
                $write('');

                $cols = [];
                $bin  = [];
                $cst = $pdo->query("SHOW COLUMNS FROM {$q}");
                while ($c = $cst->fetch(\PDO::FETCH_ASSOC)) {
                    $extra = strtoupper((string) ($c['Extra'] ?? ''));
                    if (str_contains($extra, 'GENERATED')) {
                        continue;
                    }
                    $cols[] = (string) $c['Field'];
                    $bin[]  = self::isBinaryType((string) ($c['Type'] ?? ''));
                }
                $cst->closeCursor();
                if (!$cols) {
                    continue;
                }
                $colSql = implode(', ', array_map([self::class, 'qi'], $cols));

                if ($isMysql) {
                    $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                }
                $tableRows = 0;
                try {
                    $data = $pdo->query("SELECT {$colSql} FROM {$q}");
                    $batch = [];
                    $len = 0;
                    while ($r = $data->fetch(\PDO::FETCH_NUM)) {
                        $vals = [];
                        foreach ($r as $i => $v) {
                            $vals[] = self::literal($pdo, $v, $bin[$i] ?? false);
                        }
                        $tuple = '(' . implode(',', $vals) . ')';
                        $batch[] = $tuple;
                        $len += strlen($tuple);
                        $tableRows++;
                        if (count($batch) >= 150 || $len >= 524288) {
                            $write("INSERT INTO {$q} ({$colSql}) VALUES\n" . implode(",\n", $batch) . ';');
                            $batch = [];
                            $len = 0;
                        }
                    }
                    $data->closeCursor();
                    if ($batch) {
                        $write("INSERT INTO {$q} ({$colSql}) VALUES\n" . implode(",\n", $batch) . ';');
                    }
                } finally {
                    if ($isMysql && $prevBuf !== null) {
                        $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $prevBuf);
                    }
                }
                $rowsTotal += $tableRows;
                $write('');
            }

            foreach ($views as $view) {
                $q = self::qi($view);
                $write('-- Görünüm: ' . self::safeComment($view));
                $write("DROP VIEW IF EXISTS {$q};");
                $row = $pdo->query("SHOW CREATE VIEW {$q}")->fetch(\PDO::FETCH_NUM);
                if (!empty($row[1])) {
                    $write(preg_replace('/\sDEFINER=`[^`]*`@`[^`]*`/', '', (string) $row[1]) . ';');
                }
                $write('');
            }

            $write('SET UNIQUE_CHECKS = 1;');
            $write('SET FOREIGN_KEY_CHECKS = 1;');
            $write(self::FOOTER . ' tablolar=' . count($tables) . ' satirlar=' . $rowsTotal);

            if ($inTx) {
                $pdo->exec('COMMIT');
                $inTx = false;
            }
        } finally {
            if ($inTx) {
                try { $pdo->exec('ROLLBACK'); } catch (\Throwable $e) {}
            }
            if ($isMysql && $prevBuf !== null) {
                try { $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $prevBuf); } catch (\Throwable $e) {}
            }
            if ($prevTz !== null && $prevTz !== '') {
                try { $pdo->exec('SET SESSION time_zone = ' . $pdo->quote($prevTz)); } catch (\Throwable $e) {}
            }
            fclose($fh);
        }

        return [
            'tables' => count($tables), 'rows' => $rowsTotal, 'bytes' => $bytes,
            'sha256' => hash_final($hash), 'views' => count($views), 'triggers' => $triggers,
        ];
    }

    public static function qi(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    public static function isBinaryType(string $type): bool
    {
        $t = strtolower($type);
        return str_contains($t, 'blob') || str_contains($t, 'binary') || str_starts_with($t, 'bit');
    }

    /** Bir değerin SQL karşılığı (ikili veri 0x… olarak, karakter kodlamasından bağımsız). */
    public static function literal(\PDO $pdo, mixed $v, bool $binary): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        $s = (string) $v;
        if ($binary) {
            return $s === '' ? "''" : '0x' . bin2hex($s);
        }
        $q = $pdo->quote($s);
        return $q !== false ? $q : "'" . addslashes($s) . "'";
    }

    private static function safeComment(string $s): string
    {
        return preg_replace('/[\r\n]+/', ' ', $s) ?? '';
    }

    /** Başlığa yazılacak «son uygulanan migrasyon» satırları (denetim günlüğünden). */
    private static function migrationLines(?\PDO $db): array
    {
        if ($db === null) {
            return [];
        }
        try {
            $rows = $db->query("SELECT target_type, MAX(created_at) AS t FROM audit_logs
                                WHERE action = 'MIGRATION_RUN' AND target_type IS NOT NULL
                                GROUP BY target_type ORDER BY t DESC")->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
        if (!$rows) {
            return ['Migrasyonlar     : kayıt yok'];
        }
        $parts = [];
        foreach ($rows as $r) {
            $key = preg_replace('/[^a-z0-9_]/i', '', (string) $r['target_type']);
            if ($key === '') {
                continue;
            }
            $parts[] = $key . ' ' . date('d.m.Y', strtotime((string) $r['t']));
        }
        $out = ['Migrasyonlar     : ' . count($parts) . ' kart çalıştırılmış (en yeni önce)'];
        foreach (array_chunk($parts, 6) as $chunk) {
            $out[] = '                   ' . implode(', ', $chunk);
        }
        return $out;
    }

    // ----------------------------------------------------------------
    // YEDEK OLUŞTURMA
    // ----------------------------------------------------------------

    /**
     * Bir veritabanının yedeğini alır, şifreli zip'e koyar, doğrular, kaydeder ve eskileri siler.
     * @return array{ok:bool, id:?int, error:?string, file:?string}
     */
    public static function create(\PDO $db, string $target, string $kind, ?int $userId = null): array
    {
        if (!isset(self::TARGETS[$target])) {
            return ['ok' => false, 'id' => null, 'error' => 'Bilinmeyen hedef.', 'file' => null];
        }
        @set_time_limit(600);
        $started = self::nowSql();
        $locked = self::lock($db);
        if (!$locked) {
            return ['ok' => false, 'id' => null, 'error' => 'Şu anda başka bir yedek alınıyor, birazdan tekrar deneyin.', 'file' => null, 'busy' => true];
        }
        $tmp = null;
        $part = null;
        try {
            if (!self::ensureDir()) {
                throw new \RuntimeException('Yedek klasörüne (storage/backups) yazılamıyor.');
            }
            $src = self::connection($target);
            if ($src === null) {
                throw new \RuntimeException(self::TARGETS[$target] . ' bağlantısı kurulamadı.');
            }
            $password = self::password($db);
            $aes = self::aesSupported();
            $ts = self::now();
            $tmp = self::dir() . '/.tmp-' . $target . '-' . bin2hex(random_bytes(6)) . '.sql';
            $stats = self::dumpToFile($src, $target, $tmp, $target === 'main' ? $src : $db);

            $sqlName = 'bilgetercih-' . $target . '-' . date('Y-m-d-Hi', $ts) . '.sql';
            $encrypted = false;
            if (class_exists('ZipArchive')) {
                $name = self::newFileName($target, 'zip', $ts);
                $part = self::dir() . '/.' . $name . '.part';
                $zip = new \ZipArchive();
                if ($zip->open($part, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                    throw new \RuntimeException('Zip dosyası oluşturulamadı.');
                }
                if (!$zip->addFile($tmp, $sqlName)) {
                    $zip->close();
                    throw new \RuntimeException('Yedek zip dosyasına eklenemedi.');
                }
                $zip->setCompressionName($sqlName, \ZipArchive::CM_DEFLATE);
                if ($password !== null && $aes) {
                    if (!$zip->setEncryptionName($sqlName, \ZipArchive::EM_AES_256, $password)) {
                        $zip->close();
                        throw new \RuntimeException('Zip şifrelenemedi.');
                    }
                    $encrypted = true;
                }
                $zip->setArchiveComment('Bilge Tercih ' . self::TARGETS[$target] . ' yedegi ' . date('d.m.Y H:i', $ts)
                    . ($encrypted ? ' - sifreli (AES-256), 7-Zip ile acin' : ''));
                if (!$zip->close()) {
                    throw new \RuntimeException('Zip dosyası kapatılamadı (disk dolu olabilir).');
                }
            } else {
                $name = self::newFileName($target, 'sql.gz', $ts);
                $part = self::dir() . '/.' . $name . '.part';
                $in = fopen($tmp, 'rb');
                $out = gzopen($part, 'wb6');
                if ($in === false || $out === false) {
                    throw new \RuntimeException('Sıkıştırılmış yedek yazılamadı.');
                }
                while (!feof($in)) {
                    gzwrite($out, (string) fread($in, 1048576));
                }
                fclose($in);
                gzclose($out);
            }

            self::verify($part, $sqlName, $password, $encrypted, $stats);
            $final = self::dir() . '/' . $name;
            if (!@rename($part, $final)) {
                throw new \RuntimeException('Yedek dosyası yerine taşınamadı.');
            }
            $part = null;
            @chmod($final, 0640);
            @unlink($tmp);
            $tmp = null;

            $ins = $db->prepare("INSERT INTO db_backups (target, kind, file_name, bytes, sql_bytes, sha256, tables_count, rows_count,
                                    encrypted, app_version, status, created_by, created_at, finished_at)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ok', ?, ?, ?)");
            $ins->execute([
                $target, $kind, $name, (int) filesize($final), $stats['bytes'], hash_file('sha256', $final),
                $stats['tables'], $stats['rows'], $encrypted ? 1 : 0, defined('APP_VERSION') ? APP_VERSION : null,
                $userId, $started, self::nowSql(),
            ]);
            $id = (int) $db->lastInsertId();
            self::prune($db);
            return ['ok' => true, 'id' => $id, 'error' => null, 'file' => $name];
        } catch (\Throwable $e) {
            $msg = mb_substr($e->getMessage(), 0, 450);
            error_log('[DbBackup] ' . $target . ': ' . $e->getMessage());
            try {
                $db->prepare("INSERT INTO db_backups (target, kind, status, error, created_by, created_at, finished_at, app_version)
                              VALUES (?, ?, 'hata', ?, ?, ?, ?, ?)")
                   ->execute([$target, $kind, $msg, $userId, $started, self::nowSql(), defined('APP_VERSION') ? APP_VERSION : null]);
            } catch (\Throwable $e2) {
            }
            return ['ok' => false, 'id' => null, 'error' => $msg, 'file' => null];
        } finally {
            if ($tmp !== null) {
                @unlink($tmp);
            }
            if ($part !== null) {
                @unlink($part);
            }
            self::unlock($db);
        }
    }

    /** Yazılan dosyayı yeniden açar: içerik sonuna kadar okunur, imza satırı ve özet tutmalı. */
    public static function verify(string $file, string $sqlName, ?string $password, bool $encrypted, array $stats): void
    {
        if (str_ends_with($file, '.gz') || str_ends_with($file, '.gz.part')) {
            $in = gzopen($file, 'rb');
        } else {
            $zip = new \ZipArchive();
            if ($zip->open($file) !== true) {
                throw new \RuntimeException('Doğrulama: zip açılamadı.');
            }
            if ($encrypted && $password !== null) {
                $zip->setPassword($password);
            }
            $in = $zip->getStream($sqlName);
        }
        if ($in === false || $in === null) {
            throw new \RuntimeException('Doğrulama: yedek içeriği okunamadı.');
        }
        $h = hash_init('sha256');
        $n = 0;
        $tail = '';
        while (!feof($in)) {
            $chunk = fread($in, 1048576);
            if ($chunk === false) {
                break;
            }
            hash_update($h, $chunk);
            $n += strlen($chunk);
            $tail = substr($tail . $chunk, -400);
        }
        fclose($in);
        if (isset($zip)) {
            $zip->close();
        }
        if ($n !== (int) $stats['bytes'] || !hash_equals((string) $stats['sha256'], hash_final($h))) {
            throw new \RuntimeException('Doğrulama: yedek içeriği yazılanla aynı değil.');
        }
        if (!str_contains($tail, self::FOOTER)) {
            throw new \RuntimeException('Doğrulama: yedeğin son satırı bulunamadı (eksik yedek).');
        }
    }

    private static function lock(\PDO $db): bool
    {
        try {
            if ($db->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'mysql') {
                return true;
            }
            $st = $db->prepare("SELECT GET_LOCK(?, 5)");
            $st->execute([self::lockName($db)]);
            return (int) $st->fetchColumn() === 1;
        } catch (\Throwable $e) {
            return true;
        }
    }

    private static function unlock(\PDO $db): void
    {
        try {
            if ($db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $db->prepare("SELECT RELEASE_LOCK(?)")->execute([self::lockName($db)]);
            }
        } catch (\Throwable $e) {
        }
    }

    private static function lockName(\PDO $db): string
    {
        return substr(self::LOCK . '_' . (defined('DB_NAME') ? DB_NAME : 'db'), 0, 64);
    }

    // ----------------------------------------------------------------
    // SAKLAMA (son 15 gün)
    // ----------------------------------------------------------------

    /** Son 15 günden eski dosyaları siler; her hedefin en yeni 15 sağlam yedeği her durumda kalır. */
    public static function prune(\PDO $db): int
    {
        $removed = 0;
        $cutoff = date('Y-m-d 00:00:00', self::now() - (self::KEEP_DAYS - 1) * 86400);
        foreach (array_keys(self::TARGETS) as $t) {
            $st = $db->prepare("SELECT id, file_name, created_at FROM db_backups
                                WHERE target = ? AND status = 'ok' AND removed_at IS NULL ORDER BY created_at DESC, id DESC");
            $st->execute([$t]);
            $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $i => $r) {
                if ($i < self::KEEP_DAYS || (string) $r['created_at'] >= $cutoff) {
                    continue;
                }
                $p = self::filePath((string) $r['file_name']);
                if ($p !== null) {
                    @unlink($p);
                }
                $db->prepare("UPDATE db_backups SET removed_at = ? WHERE id = ?")->execute([self::nowSql(), (int) $r['id']]);
                $removed++;
            }
        }
        // Yarım kalmış geçici dosyalar (bir saatten eski)
        foreach (glob(self::dir() . '/.{tmp-*,*.part}', GLOB_BRACE) ?: [] as $f) {
            if (is_file($f) && filemtime($f) < self::now() - 3600) {
                @unlink($f);
            }
        }
        // Eski kayıt satırları (60 gün)
        try {
            $old = date('Y-m-d H:i:s', self::now() - 60 * 86400);
            $db->prepare("DELETE FROM db_backups WHERE created_at < ? AND (removed_at IS NOT NULL OR status <> 'ok')")->execute([$old]);
            $db->prepare("DELETE FROM db_backup_events WHERE created_at < ?")->execute([$old]);
        } catch (\Throwable $e) {
        }
        return $removed;
    }

    // ----------------------------------------------------------------
    // OTOMATİK YEDEK (17:00)
    // ----------------------------------------------------------------

    /** Bugün 17:00'den sonra bu hedefin sağlam yedeği var mı? */
    public static function hasTodayAuto(\PDO $db, string $target): bool
    {
        $st = $db->prepare("SELECT 1 FROM db_backups WHERE target = ? AND status = 'ok' AND removed_at IS NULL
                            AND created_at >= ? LIMIT 1");
        $st->execute([$target, self::autoStart()]);
        return (bool) $st->fetchColumn();
    }

    /** Bu hedef için şimdi otomatik yedek alınmalı mı? (hata sonrası 30 dk'da bir, günde en çok 3 deneme) */
    public static function dueAuto(\PDO $db, string $target): bool
    {
        if (!self::afterAutoHour() || self::hasTodayAuto($db, $target)) {
            return false;
        }
        $st = $db->prepare("SELECT COUNT(*) AS n, MAX(created_at) AS last FROM db_backups
                            WHERE target = ? AND kind = 'auto' AND status = 'hata' AND created_at >= ?");
        $st->execute([$target, self::autoStart()]);
        $f = $st->fetch(\PDO::FETCH_ASSOC) ?: ['n' => 0, 'last' => null];
        if ((int) $f['n'] >= self::MAX_TRIES) {
            return false;
        }
        if (!empty($f['last']) && strtotime((string) $f['last']) > self::now() - self::RETRY_MINUTES * 60) {
            return false;
        }
        return true;
    }

    public static function anyDue(\PDO $db): bool
    {
        if (!self::ready($db)) {
            return false;
        }
        foreach (array_keys(self::TARGETS) as $t) {
            if (self::dueAuto($db, $t)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Sırası gelen otomatik yedekleri alır (cron ya da yedek yol).
     * @return array<string,string> hedef => 'alindi' | 'hata: …' | 'gerek yok'
     */
    public static function runAuto(\PDO $db, string $source): array
    {
        $out = [];
        if ($source === 'cron') {
            self::setMeta($db, 'cron_seen_at', self::nowSql());
        }
        foreach (array_keys(self::TARGETS) as $t) {
            if (!self::dueAuto($db, $t)) {
                $out[$t] = 'gerek yok';
                continue;
            }
            $r = self::create($db, $t, 'auto', null);
            if (!$r['ok'] && !empty($r['busy'])) {
                // Aynı anda başka bir yedek alınıyor (pencere ya da cron): hata sayılmaz, sonraki turda bakılır
                $out[$t] = 'sürüyor';
                continue;
            }
            $out[$t] = $r['ok'] ? 'alindi' : 'hata: ' . (string) $r['error'];
            if (!$r['ok']) {
                // Yöneticilere bildir (hedef başına günde bir kez; sonraki denemeler 30 dk arayla sürer)
                self::notifyFailure($db, $t, (string) $r['error']);
            }
        }
        if ($out && in_array('alindi', $out, true)) {
            AuditService::log('DB_BACKUP_AUTO', 'super_admin', 'yedek', null, null, ['kaynak' => $source] + $out);
        }
        return $out;
    }

    /** Personel panel açılışında yedek yol tetiklensin mi? (oturumda 15 dk'da bir denetim) */
    public static function fallbackDue(\PDO $db): bool
    {
        if (!self::afterAutoHour()) {
            return false;
        }
        $last = (int) ($_SESSION['bt_dbb_fb'] ?? 0);
        if ($last > self::now() - self::FALLBACK_EVERY) {
            return false;
        }
        $_SESSION['bt_dbb_fb'] = self::now();
        try {
            return self::anyDue($db);
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ----------------------------------------------------------------
    // BİLDİRİM (yedek alınamadı)
    // ----------------------------------------------------------------

    /** Süper Admin ve yöneticilere bildirim (+ anlık bildirim, SMTP varsa e-posta); hedef başına günde bir. */
    public static function notifyFailure(\PDO $db, string $target, string $error): void
    {
        try {
            $key = 'fail_notified_' . $target;
            if (self::meta($db, $key) === self::today()) {
                return;
            }
            self::setMeta($db, $key, self::today());
            $ids = [];
            foreach (['admin', 'yonetici'] as $role) {
                $rid = Roles::id($role, $db);
                if ($rid <= 0) {
                    continue;
                }
                $st = $db->prepare("SELECT id FROM users WHERE role_id = ? AND status = 'active'");
                $st->execute([$rid]);
                foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $u) {
                    $ids[(int) $u] = true;
                }
            }
            $title = 'Otomatik yedek alınamadı';
            $body = self::TARGETS[$target] . ' için bugünkü otomatik yedek alınamadı. Süper Admin > Yedek ekranından elle yedek alın.';
            $url = '/panel/super-admin/yedek';
            if ($ids) {
                $type = self::notifType($db);
                $ins = $db->prepare("INSERT INTO notifications (user_id, type, title, body, action_url) VALUES (?, ?, ?, ?, ?)");
                foreach (array_keys($ids) as $uid) {
                    $ins->execute([$uid, $type, $title, $body, $url]);
                }
                if (class_exists('WebPush')) {
                    WebPush::queue(array_keys($ids), $title, $body, $url);
                }
            }
            self::mailFailure($title, $body . "\n\nHata: " . mb_substr($error, 0, 300));
        } catch (\Throwable $e) {
            error_log('[DbBackup] bildirim: ' . $e->getMessage());
        }
    }

    private static function mailFailure(string $subject, string $body): void
    {
        if (!class_exists('Mailer') || !class_exists('SystemSettings') || !Mailer::configured()) {
            return;
        }
        $to = trim(SystemSettings::get('contact_email', ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $send = static function () use ($to, $subject, $body): void {
            try {
                Mailer::send($to, $subject, $body);
            } catch (\Throwable $e) {
                error_log('[DbBackup] e-posta: ' . $e->getMessage());
            }
        };
        if (PHP_SAPI === 'cli') {
            $send();
        } else {
            register_shutdown_function($send);
        }
    }

    public static function notifType(\PDO $db): string
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $st = $db->prepare("SELECT DATA_TYPE, COLUMN_TYPE FROM information_schema.COLUMNS
                                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'type'");
            $st->execute();
            $c = $st->fetch(\PDO::FETCH_ASSOC);
            if ($c && strtolower((string) $c['DATA_TYPE']) === 'enum') {
                $col = (string) $c['COLUMN_TYPE'];
                foreach (['system', 'info', 'announcement'] as $want) {
                    if (str_contains($col, "'{$want}'")) {
                        return $cache = $want;
                    }
                }
                return $cache = preg_match("/'([^']+)'/", $col, $m) ? $m[1] : 'system';
            }
        } catch (\Throwable $e) {
        }
        return $cache = 'system';
    }

    // ----------------------------------------------------------------
    // İNDİRME PENCERESİ
    // ----------------------------------------------------------------

    /** Kullanıcı bu pencereyi görebilecek rolde mi? (özel roller taban rolüyle) */
    public static function windowRole(): bool
    {
        return Auth::check() && Auth::hasRole(self::WINDOW_ROLES); // kimlik: rehberlik/öğretmen yok (kullanıcı kararı)
    }

    /** Bugün herhangi biri ana yedeği indirdi mi? */
    public static function downloadedToday(\PDO $db): bool
    {
        $st = $db->prepare("SELECT 1 FROM db_backup_events WHERE day = ? AND event = 'indirme' LIMIT 1");
        $st->execute([self::today()]);
        return (bool) $st->fetchColumn();
    }

    public static function postponeCount(\PDO $db, int $uid): int
    {
        $st = $db->prepare("SELECT COUNT(*) FROM db_backup_events WHERE user_id = ? AND day = ? AND event = 'ertele'");
        $st->execute([$uid, self::today()]);
        return (int) $st->fetchColumn();
    }

    public static function postponedUntil(\PDO $db, int $uid): ?int
    {
        $st = $db->prepare("SELECT MAX(until_at) FROM db_backup_events WHERE user_id = ? AND day = ? AND event = 'ertele'");
        $st->execute([$uid, self::today()]);
        $v = $st->fetchColumn();
        return $v ? (int) strtotime((string) $v) : null;
    }

    /** Bugünkü (17:00 sonrası) en yeni sağlam ana yedek. */
    public static function todayMain(\PDO $db): ?array
    {
        $st = $db->prepare("SELECT * FROM db_backups WHERE target = 'main' AND status = 'ok' AND removed_at IS NULL
                            AND encrypted = 1 AND created_at >= ? ORDER BY created_at DESC, id DESC LIMIT 1");
        $st->execute([self::autoStart()]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$r || self::filePath((string) $r['file_name']) === null) {
            return null;
        }
        return $r;
    }

    public static function failedToday(\PDO $db, string $target = 'main'): bool
    {
        $st = $db->prepare("SELECT 1 FROM db_backups WHERE target = ? AND kind = 'auto' AND status = 'hata' AND created_at >= ? LIMIT 1");
        $st->execute([$target, self::autoStart()]);
        return (bool) $st->fetchColumn() && !self::hasTodayAuto($db, $target);
    }

    /** Masaüstü oturumu mu? (PIN durumundaki cihaz bilgisi; yoksa tarayıcı kimliği) */
    public static function desktopSession(): bool
    {
        if (class_exists('PinLock')) {
            return PinLock::isDesktopSession();
        }
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return !preg_match('/Android|iPhone|iPad|iPod|Mobile|Tablet|Silk|Kindle|Opera Mini/i', $ua);
    }

    /**
     * Pencere bu sayfa açılışında gösterilsin mi? Gösterilecekse ayrıntıları döner.
     * @return array|null ['postpone_left'=>int, 'failed'=>bool, 'setup'=>bool]
     */
    public static function windowFor(\PDO $db, string $path = ''): ?array
    {
        if (!self::afterAutoHour() || !self::windowRole() || Auth::isImpersonating() || !self::desktopSession()) {
            return null;
        }
        if (str_contains($path, '/panel/super-admin/yedek') || str_contains($path, '/panel/kilit')) {
            return null;
        }
        $uid = (int) Auth::id();
        $sessKey = 'bt_dbb_done';
        if (($_SESSION[$sessKey] ?? '') === self::today()) {
            return null;
        }
        if (!self::ready($db)) {
            return null;
        }
        if (self::downloadedToday($db)) {
            $_SESSION[$sessKey] = self::today();
            return null;
        }
        $until = self::postponedUntil($db, $uid);
        if ($until !== null && $until > self::now()) {
            return null;
        }
        $setup = !self::hasPassword($db) || !self::aesSupported();
        $isAdmin = Auth::hasRole('admin');
        if ($setup && !$isAdmin) {
            // Şifre belirlenmeden şifresiz yedek dağıtılmaz; yalnız Süper Admin'e kurulum hatırlatılır.
            return null;
        }
        return [
            'postpone_left' => max(0, self::MAX_POSTPONE - self::postponeCount($db, $uid)),
            'failed'        => self::failedToday($db, 'main'),
            'setup'         => $setup,
        ];
    }

    public static function addEvent(\PDO $db, int $uid, string $event, ?int $backupId = null, ?string $method = null, ?string $until = null): void
    {
        $db->prepare("INSERT INTO db_backup_events (backup_id, user_id, event, day, until_at, method, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
           ->execute([$backupId, $uid, $event, self::today(), $until, $method, self::nowSql()]);
    }

    // ----------------------------------------------------------------
    // LİSTELER & DURUM
    // ----------------------------------------------------------------

    public static function listBackups(\PDO $db, int $limit = 60): array
    {
        $st = $db->prepare("SELECT b.*, CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,'')) AS user_name
                            FROM db_backups b LEFT JOIN users u ON u.id = b.created_by
                            WHERE b.removed_at IS NULL ORDER BY b.created_at DESC, b.id DESC LIMIT " . max(1, min(200, $limit)));
        $st->execute();
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['file_ok'] = $r['status'] === 'ok' && self::filePath((string) $r['file_name']) !== null;
        }
        return $rows;
    }

    public static function listEvents(\PDO $db, int $limit = 30): array
    {
        $st = $db->prepare("SELECT e.*, CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,'')) AS user_name, b.file_name
                            FROM db_backup_events e LEFT JOIN users u ON u.id = e.user_id LEFT JOIN db_backups b ON b.id = e.backup_id
                            ORDER BY e.created_at DESC, e.id DESC LIMIT " . max(1, min(200, $limit)));
        $st->execute();
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function find(\PDO $db, int $id): ?array
    {
        $st = $db->prepare("SELECT * FROM db_backups WHERE id = ? AND status = 'ok' AND removed_at IS NULL");
        $st->execute([$id]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public static function status(\PDO $db): array
    {
        $cron = self::meta($db, 'cron_seen_at');
        $cronTs = $cron ? (int) strtotime($cron) : null;
        $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__);
        $script = (realpath($root . '/scripts/db_backup_cron.php') ?: $root . '/scripts/db_backup_cron.php');
        return [
            'ready'        => self::ready($db),
            'dir_ok'       => self::ensureDir(),
            'aes'          => self::aesSupported(),
            'zip'          => class_exists('ZipArchive'),
            'password'     => self::hasPassword($db),
            'password_at'  => self::meta($db, 'password_set_at'),
            'cron_seen_at' => $cron,
            'cron_stale'   => $cronTs === null || $cronTs < self::now() - self::CRON_STALE_HOURS * 3600,
            'cron_line'    => '0 * * * * php ' . $script . ' >/dev/null 2>&1',
            'today_main'   => self::hasTodayAuto($db, 'main'),
            'today_burs'   => self::hasTodayAuto($db, 'bursluluk'),
            'downloaded'   => self::downloadedToday($db),
        ];
    }

    /** İndirme yanıtı: dosyayı parça parça gönderir. */
    public static function stream(string $path, string $downloadName): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $size = (int) filesize($path);
        $ctype = str_ends_with($downloadName, '.zip') ? 'application/zip' : 'application/gzip';
        header('Content-Type: ' . $ctype);
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . $size);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        $fh = fopen($path, 'rb');
        if ($fh !== false) {
            while (!feof($fh)) {
                echo fread($fh, 1048576);
                flush();
            }
            fclose($fh);
        }
    }
}
