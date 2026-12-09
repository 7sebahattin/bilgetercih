<?php
/**
 * PHP Sözdizimi Kontrol Aracı (php -l)
 * Kullanım: php scripts/lint.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$root = dirname(__DIR__);
$it   = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);

$checked = 0;
$failed  = [];

foreach ($it as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $path = $file->getPathname();
    if (str_contains($path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR) ||
        str_contains($path, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
        continue;
    }
    $checked++;
    $cmd = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1';
    $out = [];
    $ret = 0;
    exec($cmd, $out, $ret);
    if ($ret !== 0) {
        $failed[$path] = implode("\n", $out);
    }
}

if (!empty($failed)) {
    foreach ($failed as $f => $err) {
        fwrite(STDERR, "HATA: $f\n$err\n\n");
    }
    fwrite(STDERR, "Başarısız: " . count($failed) . " / {$checked} PHP dosyasında sözdizimi hatası var.\n");
    exit(1);
}

echo "OK: {$checked} PHP dosyası sözdizimi kontrolünden geçti.\n";
