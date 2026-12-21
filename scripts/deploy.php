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
 *   (.htaccess'in yalnız «BT-GUVENLIK» bloğu depodan eşitlenir; .md/.yml/.lock/.json gibi
 *   geliştirme dosyaları web köküne yazılmaz, eski kopyaları silinir — v64)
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

// BT-DEPLOY-KURAL-BASLA (v64 — scripts/deploy.php ile scripts/deploy_webhook.php'de BİREBİR aynı; test_all.php 52. bölüm denetler)
/**
 * Web köküne yazılmayan geliştirme dosyaları: belgeler (.md), CI/ayar (.yml/.yaml), kilit (.lock/.dist)
 * dosyaları, .github/.claude/docs klasörleri ve manifest.json + assets/ dışındaki .json dosyaları.
 * Klasörlerin kendi .htaccess dosyası (web'e kapalı) her zaman yazılabilir.
 */
function bt_deploy_skip(string $rel): bool
{
    if (basename($rel) === '.htaccess') {
        return false;
    }
    if (preg_match('#^(\.github|\.claude|docs)/#', $rel)) {
        return true;
    }
    if (preg_match('#\.(md|markdown|ya?ml|lock|dist)$#i', $rel)) {
        return true;
    }
    if (preg_match('#\.json$#i', $rel) && $rel !== 'manifest.json' && strpos($rel, 'assets/') !== 0) {
        return true;
    }
    return false;
}

/**
 * Sunucudaki kök .htaccess korunur (elle eklenmiş kurallar kaybolmasın); yalnız depodaki
 * «BT-GUVENLIK» bloğu sunucudakinin yerine yazılır, sunucuda blok yoksa dosyanın başına eklenir.
 * Depoda blok yoksa ya da değişiklik yoksa null döner (yazma yapılmaz).
 */
function bt_htaccess_sync(string $server, string $repo): ?string
{
    $re = '/# >>> BT-GUVENLIK-BASLA.*?# <<< BT-GUVENLIK-BITIR <<<\R?/s';
    if (!preg_match($re, $repo, $m)) {
        return null;
    }
    $block = rtrim($m[0]) . "\n";
    $next  = preg_match($re, $server)
        ? (string) preg_replace_callback($re, static fn() => $block, $server, 1)
        : $block . "\n" . $server;
    return $next === $server ? null : $next;
}
// BT-DEPLOY-KURAL-BITIR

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

    // v64: geliştirme dosyaları (belge, CI, kilit, ayar .json) web köküne yazılmaz; eski kopyası silinir
    if (bt_deploy_skip($rel)) {
        if (is_file($dest) && @unlink($dest)) {
            log_msg("  TEMİZLENDİ: $rel");
        }
        $skipped++;
        continue;
    }

    // v64: kök .htaccess korunur, yalnız güvenlik bloğu depodan eşitlenir
    if ($rel === '.htaccess' && is_file($dest)) {
        $synced = bt_htaccess_sync((string) file_get_contents($dest), (string) $zip->getFromIndex($i));
        if ($synced !== null && @file_put_contents($dest, $synced) !== false) {
            log_msg("  .htaccess güvenlik bloğu güncellendi");
            $updated++;
        } else {
            $skipped++;
        }
        continue;
    }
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
