<?php
/**
 * PHP Built-in Server Router
 * Mimics .htaccess mod_rewrite rules for local development.
 * Usage: php -S localhost:8080 router.php
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Serve real files/directories directly (assets, uploads, etc.)
$filePath = __DIR__ . $uri;
if ($uri !== '/' && file_exists($filePath) && !is_dir($filePath)) {
    return false; // let built-in server handle it
}

// Block dot-files (mirrors: RewriteRule (^|/)\. - [F])
if (preg_match('/(^|\/)\./', $uri)) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

// Strip leading slash
$path = ltrim($uri, '/');

// Panel routing: panel/* → panel/index.php?url=...
if ($path === 'panel' || $path === 'panel/' || str_starts_with($path, 'panel/')) {
    $sub = preg_replace('#^panel/?#', '', $path);
    $_GET['url'] = $sub;
    $_SERVER['QUERY_STRING'] = 'url=' . $sub;
    require __DIR__ . '/panel/index.php';
    return true;
}

// Public routing: everything else → index.php?url=...
$_GET['url'] = $path;
$_SERVER['QUERY_STRING'] = 'url=' . $path;
require __DIR__ . '/index.php';
return true;
