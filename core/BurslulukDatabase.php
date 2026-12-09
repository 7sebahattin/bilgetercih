<?php
/**
 * BurslulukDatabase — Bursluluk Sonuç & Görüşme Sistemi Veritabanı Bağlantısı
 *
 * Varsayılan olarak bilgetercih.derspros.com.tr veritabanına (derspros_bilgetercih)
 * bağlanır ve canlı sunucudaki mevcut config/database.php içindeki DB_HOST / DB_USER /
 * DB_PASS kimlik bilgilerini aynen devralır (aynı MySQL kullanıcısı: derspros_sebo).
 *
 * Farklı bir kullanıcı/şifre/veritabanı gerekirse sunucuda isteğe bağlı olarak
 * config/bursluluk.local.php dosyası oluşturulabilir (deploy tarafından ezilmez):
 *   define('BURSLULUK_DB_HOST', 'localhost');
 *   define('BURSLULUK_DB_USER', 'derspros_sebo');
 *   define('BURSLULUK_DB_PASS', '...');
 *   define('BURSLULUK_DB_NAME', 'derspros_bilgetercih');
 */

class BurslulukDatabase
{
    private static ?BurslulukDatabase $instance = null;
    private PDO $conn;

    private function __construct()
    {
        $localCfg = dirname(__DIR__) . '/config/bursluluk.local.php';
        if (file_exists($localCfg)) {
            require_once $localCfg;
        }

        $host = defined('BURSLULUK_DB_HOST')
            ? (string) BURSLULUK_DB_HOST
            : (defined('DB_HOST') ? (string) DB_HOST : 'localhost');

        $user = defined('BURSLULUK_DB_USER')
            ? (string) BURSLULUK_DB_USER
            : (defined('DB_USER') ? (string) DB_USER : 'derspros_sebo');

        $pass = defined('BURSLULUK_DB_PASS')
            ? (string) BURSLULUK_DB_PASS
            : (defined('DB_PASS') ? (string) DB_PASS : '');

        $name = defined('BURSLULUK_DB_NAME')
            ? (string) BURSLULUK_DB_NAME
            : 'derspros_bilgetercih';

        try {
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ];

            $this->conn = new PDO(
                "mysql:host={$host};dbname={$name};charset=utf8mb4",
                $user,
                $pass,
                $options
            );
        } catch (PDOException $e) {
            error_log('Bursluluk DB Connection Error: ' . $e->getMessage());
            throw new RuntimeException('Bursluluk veritabanına bağlanılamadı.');
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection(): PDO
    {
        return $this->conn;
    }
}
