<?php
// Simple router for PHP built-in server to support PATH_INFO style like
// /gWRGDVqZTd.php/index/login and fallback to index.php routing.

$docRoot = __DIR__;
$uri     = $_SERVER['REQUEST_URI'] ?? '/';
$path    = parse_url($uri, PHP_URL_PATH) ?? '/';

// Serve existing files directly
$fsPath = realpath($docRoot . $path);
if ($path !== '/' && $fsPath && strpos($fsPath, $docRoot) === 0 && is_file($fsPath)) {
    return false; // Let the built-in server handle static or direct php files
}

// Handle admin entry with PATH_INFO: /gWRGDVqZTd.php/...
if (preg_match('#^/gWRGDVqZTd\.php(?:/(.*))?$#', $path, $m)) {
    $_SERVER['SCRIPT_NAME']     = '/gWRGDVqZTd.php';
    $_SERVER['SCRIPT_FILENAME'] = $docRoot . '/gWRGDVqZTd.php';
    $_SERVER['PATH_INFO']       = isset($m[1]) ? '/' . $m[1] : '';
    include $docRoot . '/gWRGDVqZTd.php';
    return;
}

// Handle front entry with PATH_INFO: /index.php/...
if (preg_match('#^/index\.php(?:/(.*))?$#', $path, $m)) {
    $_SERVER['SCRIPT_NAME']     = '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $docRoot . '/index.php';
    $_SERVER['PATH_INFO']       = isset($m[1]) ? '/' . $m[1] : '';
    include $docRoot . '/index.php';
    return;
}

// Fallback: convert non-file paths to ThinkPHP style `?s=` and use index.php
$_GET['s'] = ltrim($path, '/');
include $docRoot . '/index.php';
