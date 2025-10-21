<?php
// Combined router: keep PATH_INFO routing for ThinkPHP AND enforce UTF-8 for static assets
// Start with: php -S 127.0.0.1:18000 -t <docroot> router.php

$docRoot = __DIR__;
$uri     = $_SERVER['REQUEST_URI'] ?? '/';
$path    = parse_url($uri, PHP_URL_PATH) ?? '/';

// If requesting an existing file, serve static with UTF-8 charset for text assets
$fsPath = realpath($docRoot . $path);
if ($path !== '/' && $fsPath && strpos($fsPath, $docRoot) === 0 && is_file($fsPath)) {
    $ext = strtolower(pathinfo($fsPath, PATHINFO_EXTENSION));
    switch ($ext) {
        case 'js':
            header('Content-Type: application/javascript; charset=UTF-8');
            readfile($fsPath);
            return true;
        case 'css':
            header('Content-Type: text/css; charset=UTF-8');
            readfile($fsPath);
            return true;
        case 'json':
            header('Content-Type: application/json; charset=UTF-8');
            readfile($fsPath);
            return true;
        case 'txt':
            header('Content-Type: text/plain; charset=UTF-8');
            readfile($fsPath);
            return true;
        default:
            // Let built-in server handle other static or direct php files
            return false;
    }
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
