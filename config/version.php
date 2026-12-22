<?php
/**
 * Uygulama Sürümü
 *
 * Her deploy / asset değişikliğinde sw.js içindeki CACHE_NAME ile
 * aynı sürüm numarasına yükseltilir (örn: v2 ↔ bilgetercih-v2).
 * Sidebar altında görünür — canlıya al doğrulaması için kullanılır.
 */

if (!defined('APP_VERSION')) {
    define('APP_VERSION', 'v104');
}
