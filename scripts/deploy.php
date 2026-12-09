<?php
/**
 * Bilge Tercih — CLI Yedek Deploy Betiği
 * WEB ERİŞİMİ KAPALI (scripts/.htaccess).
 *
 * Kullanım (SSH varsa):
 *   php scripts/deploy.php 7sebahattin/bilgetercih main
 *
 * Korunan dosyalar (mevcutsa ezilmez):
 *   deploy.php, deploy.log, config/database.php, config/bursluluk.local.php, .htaccess
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('Bu script yalnızca CLI üzerinden çalıştırılabilir.');
}

$work_dir = dirname(__DIR__);
$log_dir  = $work_dir . '/storage';
$logfile  = (is_dir($log_dir) || @mkdir($log_dir, 0755, true))
    ? $log_dir . '/deploy.log'
    : $work_dir . '/deploy.log';

function log_msg(string $msg): void {
    global $logfile;
    @file_put_contents($logfile, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
}

$repo   = $argv[1] ?? '7sebahattin/bilgetercih';
$branch = $argv[2] ?? 'main';

log_msg("=== Manuel CLI deploy === repo=$repo branch=$branch");

$zip_url     = "https://github.com/{$repo}/archive/refs/heads/{$branch}.zip";
$zip_content = false;

if (function_exists('curl_init')) {
    $ch = curl_init($zip_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'BilgeTercih-Deploy-CLI/1.0',
        CURLOPT_TIMEOUT        => 120,
    ]);
    $zip_content = curl_exec($ch);
    $curl_err    = curl_error($ch);
    curl_close($ch);
    if (!$zip_content) {
        log_msg("curl ERROR: $curl_err");
        $zip_content = false;
    }
}

if (!$zip_content) {
    fwrite(STDERR, "HATA: ZIP indirilemedi ($zip_url)\n");
    exit(1);
}

$tmp = sys_get_temp_dir() . '/deploy_bt_cli_' . getmypid() . '_' . time() . '.zip';
if (file_put_contents($tmp, $zip_content) === false) {
    fwrite(STDERR, "HATA: Geçici dosya yazılamadı\n");
    exit(1);
}
unset($zip_content);

if (!class_exists('ZipArchive')) {
    @unlink($tmp);
    fwrite(STDERR, "HATA: ZipArchive eklentisi yüklü değil\n");
    exit(1);
}

$zip = new ZipArchive();
if ($zip->open($tmp) !== true) {
    @unlink($tmp);
    fwrite(STDERR, "HATA: ZIP açılamadı\n");
    exit(1);
}

$prefix    = basename($repo) . '-' . $branch . '/';
$protected = [
    'deploy.php',
    'deploy.log',
    'storage/deploy.log',
    '.htaccess',
    'scripts/.htaccess',
    'docs/.htaccess',
    'storage/.htaccess',
    '.github/.htaccess',
    '.claude/.htaccess',
    'uploads/.htaccess',
    'config/database.php',
    'config/bursluluk.local.php',
];

$updated = 0;
$skipped = 0;

for ($i = 0; $i < $zip->numFiles; $i++) {
    $entry = $zip->getNameIndex($i);
    if (strpos($entry, $prefix) !== 0) continue;
    $rel = substr($entry, strlen($prefix));
    if ($rel === '') continue;

    if (strpos($rel, '..') !== false || $rel[0] === '/' || strpos($rel, "\0") !== false) {
        $skipped++;
        continue;
    }

    if (substr($rel, -1) === '/') {
        $dir = $work_dir . '/' . rtrim($rel, '/');
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        continue;
    }

    $dest = $work_dir . '/' . $rel;
    if (in_array($rel, $protected, true)) {
        if (file_exists($dest) || $rel === 'deploy.php' || $rel === 'deploy.log' || $rel === 'storage/deploy.log') {
            log_msg("  KORUMA: $rel atlandı");
            $skipped++;
            continue;
        }
    }

    if (strpos($rel, 'uploads/') === 0 && file_exists($dest)) {
        $skipped++;
        continue;
    }

    $dest_dir = dirname($dest);
    if (!is_dir($dest_dir)) @mkdir($dest_dir, 0755, true);
    if (file_put_contents($dest, $zip->getFromIndex($i)) !== false) {
        $updated++;
    } else {
        log_msg("  HATA: $rel yazılamadı");
    }
}

$zip->close();
@unlink($tmp);
if (function_exists('opcache_reset')) {
    @opcache_reset();
}

log_msg("Deploy tamamlandı: $updated güncellendi, $skipped atlandı");
echo "Deploy tamamlandı: $updated güncellendi, $skipped atlandı\n";
