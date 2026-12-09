<?php
/**
 * =====================================================================
 *  deploy_webhook.php — GitHub push webhook alıcısı (bilgetercih.com)
 * =====================================================================
 *
 *  BU DOSYA BİR ŞABLONDUR. scripts/ klasörü .htaccess ile web'e kapalıdır.
 *
 *  KURULUM (cPanel Dosya Yöneticisinden, tek seferlik):
 *    1. Bu dosyanın içeriğini /home/derspros/bilgetercih.com/deploy.php
 *       olarak kaydedin.
 *    2. Aşağıdaki DEPLOY_SECRET sabitine uzun rastgele bir değer yazın.
 *    3. GitHub → 7sebahattin/bilgetercih → Settings → Webhooks → Add webhook:
 *       - Payload URL : https://bilgetercih.com/deploy.php
 *       - Content type: application/json
 *       - Secret      : 2. adımdaki değerin AYNISI
 *       - Events      : Just the push event
 *       - Active      : İşaretli
 *    4. Kaydettiğinizde GitHub ping atar; yanıt 200 "pong" olmalıdır.
 *
 *  VERİTABANI ŞİFRE KORUMASI:
 *    - config/database.php ve config/bursluluk.local.php sunucuda zaten
 *      varsa KESİNLİKLE üzerine yazılmaz (mevcut şifreler korunur).
 *    - Kökteki deploy.php, .htaccess ve uploads/ dosyaları korunur.
 * =====================================================================
 */

declare(strict_types=1);

// ── AYARLAR ──────────────────────────────────────────────────────────
// GitHub webhook'undaki Secret ile BİREBİR aynı olmalı.
const DEPLOY_SECRET = '';

// Repo ve branch sabit (payload'dan okunmaz).
const DEPLOY_REPO   = '7sebahattin/bilgetercih';
const DEPLOY_BRANCH = 'main';

// Deploy'un ÜZERİNE YAZMAYACAĞI dosyalar (depo köküne göre).
const DEPLOY_PROTECTED = [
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
// ─────────────────────────────────────────────────────────────────────

$work_dir = __DIR__;
$log_dir  = $work_dir . '/storage';
$logfile  = (is_dir($log_dir) || @mkdir($log_dir, 0755, true))
    ? $log_dir . '/deploy.log'
    : $work_dir . '/deploy.log';

function log_msg(string $msg): void {
    global $logfile;
    @file_put_contents($logfile, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
}

function cikis(int $kod, string $mesaj, bool $logla = true): never {
    if ($logla) log_msg("[$kod] $mesaj");
    http_response_code($kod);
    header('Content-Type: text/plain; charset=utf-8');
    echo $mesaj . "\n";
    exit;
}

// ── 1) Sadece web POST ───────────────────────────────────────────────
if (PHP_SAPI === 'cli') {
    fwrite(STDERR, "Bu dosya webhook alıcısıdır. Elle deploy için:\n"
                 . "  php scripts/deploy.php " . DEPLOY_REPO . " " . DEPLOY_BRANCH . "\n");
    exit(1);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    cikis(405, 'Yalnızca POST kabul edilir.', false);
}

// ── 2) İmza doğrulama ────────────────────────────────────────────────
if (DEPLOY_SECRET === '') {
    cikis(500, 'Yapılandırma hatası: DEPLOY_SECRET boş. Kurulum adımlarına bakın.');
}
$imza  = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
$govde = file_get_contents('php://input');
if ($govde === false) $govde = '';
$beklenen = 'sha256=' . hash_hmac('sha256', $govde, DEPLOY_SECRET);
if ($imza === '' || !hash_equals($beklenen, $imza)) {
    cikis(401, 'İmza doğrulanamadı.');
}

// ── 3) Olay ve branch süzgeci ────────────────────────────────────────
$olay = $_SERVER['HTTP_X_GITHUB_EVENT'] ?? '';
if ($olay === 'ping') {
    cikis(200, 'pong — webhook bağlantısı çalışıyor.', false);
}
if ($olay !== 'push') {
    cikis(200, "Olay '$olay' yoksayıldı (yalnız push).", false);
}
$payload = json_decode($govde, true);
$ref     = is_array($payload) ? (string) ($payload['ref'] ?? '') : '';
if ($ref !== 'refs/heads/' . DEPLOY_BRANCH) {
    cikis(200, "Branch '$ref' yoksayıldı (yalnız " . DEPLOY_BRANCH . ").", false);
}

// ── 4) Eşzamanlılık kilidi ───────────────────────────────────────────
$kilit_yolu = is_dir($log_dir) ? ($log_dir . '/.deploy.lock') : ($work_dir . '/.deploy.lock');
$kilit = @fopen($kilit_yolu, 'c');
if ($kilit === false || !flock($kilit, LOCK_EX | LOCK_NB)) {
    cikis(409, 'Başka bir deploy sürüyor, bu istek atlandı.');
}

$tetikleyen = is_array($payload) ? (string) ($payload['head_commit']['id'] ?? '') : '';
log_msg('=== Webhook deploy === repo=' . DEPLOY_REPO . ' branch=' . DEPLOY_BRANCH
        . ($tetikleyen !== '' ? ' commit=' . substr($tetikleyen, 0, 7) : ''));

// ── 5) ZIP indir ─────────────────────────────────────────────────────
$zip_url     = 'https://github.com/' . DEPLOY_REPO . '/archive/refs/heads/' . DEPLOY_BRANCH . '.zip';
$zip_content = false;
if (function_exists('curl_init')) {
    $ch = curl_init($zip_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'BilgeTercih-Deploy-Webhook/1.0',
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
    cikis(502, 'ZIP indirilemedi.');
}
log_msg('ZIP indirildi: ' . strlen($zip_content) . ' bayt');

$tmp = sys_get_temp_dir() . '/deploy_bt_' . getmypid() . '_' . time() . '.zip';
if (file_put_contents($tmp, $zip_content) === false) {
    cikis(500, 'Geçici dosya yazılamadı.');
}
unset($zip_content);

if (!class_exists('ZipArchive')) {
    @unlink($tmp);
    cikis(500, 'ZipArchive eklentisi yok.');
}
$zip = new ZipArchive();
if ($zip->open($tmp) !== true) {
    @unlink($tmp);
    cikis(500, 'ZIP açılamadı.');
}

// ── 6) Dosyaları yaz ─────────────────────────────────────────────────
$prefix  = basename(DEPLOY_REPO) . '-' . DEPLOY_BRANCH . '/';
$updated = 0;
$skipped = 0;

for ($i = 0; $i < $zip->numFiles; $i++) {
    $entry = $zip->getNameIndex($i);
    if (strpos($entry, $prefix) !== 0) continue;
    $rel = substr($entry, strlen($prefix));
    if ($rel === '') continue;

    // Zip-slip koruması
    if (strpos($rel, '..') !== false || $rel[0] === '/' || strpos($rel, "\0") !== false) {
        log_msg("  ŞÜPHELİ YOL atlandı: $rel");
        $skipped++;
        continue;
    }

    if (substr($rel, -1) === '/') {
        $dir = $work_dir . '/' . rtrim($rel, '/');
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        continue;
    }

    $dest = $work_dir . '/' . $rel;

    // Korunan dosyalar (sunucuda zaten varsa ASLA ezilmez — DB şifreleri korunur)
    if (in_array($rel, DEPLOY_PROTECTED, true)) {
        if (file_exists($dest) || $rel === 'deploy.php' || $rel === 'deploy.log' || $rel === 'storage/deploy.log') {
            log_msg("  KORUMA: $rel atlandı");
            $skipped++;
            continue;
        }
    }

    // uploads/ altındaki mevcut kullanıcı dosyalarına dokunma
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
flock($kilit, LOCK_UN);
fclose($kilit);
if (function_exists('opcache_reset')) {
    @opcache_reset();
}

cikis(200, "Deploy tamamlandı: $updated güncellendi, $skipped atlandı");
