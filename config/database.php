<?php
// Dosya Yolu: /config/database.php


// Local mi, canlı mı otomatik algıla
if ($_SERVER['HTTP_HOST'] === 'localhost' || str_starts_with($_SERVER['HTTP_HOST'] ?? '', 'localhost')) {
    // LOCAL (XAMPP)
    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'derspros_bilgetercihcom');
} else {
    // CANLI (bilgetercih.com)
    define('DB_HOST', 'localhost');
    define('DB_USER', 'derspros_sebo');
    define('DB_PASS', '');
    define('DB_NAME', 'derspros_bilgetercihcom');
}

class Database {
    private static $instance = null;
    private $conn;

    private function __construct() {
        try {
            // Türkçe karakter sorununu çözen PDO ayarları (utf8mb4 kullanıyoruz)
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Veritabanı ile iletişimi kesin olarak UTF-8 yapıyoruz:
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
            ];
            
            // Bağlantı dizesindeki charset değerini de utf8mb4 yaptık
            $this->conn = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, $options);
            
        } catch(PDOException $e) {
            if (defined('APP_DEBUG') && APP_DEBUG) {
                die("Veritabanı bağlantı hatası: " . $e->getMessage());
            }
            error_log('DB Connection Error: ' . $e->getMessage());
            die("Sunucu hatası oluştu. Lütfen daha sonra tekrar deneyin.");
        }
    }

    public static function getInstance() {
        if (!self::$instance) {
            self::$instance = new Database();
        }
        return self::$instance;
    }

    public function getConnection() {
        return $this->conn;
    }
}