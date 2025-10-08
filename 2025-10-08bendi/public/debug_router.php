<?php
// 调试版本的router.php
echo "=== ROUTER CALLED ===\n";

// 静态资源文件直接交给内置服务器处理
if (is_file($_SERVER["DOCUMENT_ROOT"] . $_SERVER["SCRIPT_NAME"])) {
    echo "=== STATIC FILE, RETURNING FALSE ===\n";
    return false;
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
$path = parse_url($uri, PHP_URL_PATH) ?: '';

// 调试输出
echo "DEBUG ROUTER: URI=$uri, PATH=$path\n";
error_log("DEBUG ROUTER: URI=$uri, PATH=$path");

// 全局CORS，避免跨域干扰（开发环境）
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
if ($method === 'OPTIONS') {
    http_response_code(204);
    return;
}

// 以 /gWRGDVqZTd.php 开头的请求（显式后台入口）强制走后台入口文件
if (preg_match('#^/gWRGDVqZTd\.php\b#i', $path)) {
    echo "DEBUG ROUTER: Matched gWRGDVqZTd.php pattern\n";
    error_log("DEBUG ROUTER: Matched gWRGDVqZTd.php pattern");
    $_SERVER["SCRIPT_FILENAME"] = __DIR__ . '/gWRGDVqZTd.php';
    require __DIR__ . '/gWRGDVqZTd.php';
    return;
}

// 以 /admin 开头的请求统一走 gWRGDVqZTd.php（后台入口）
if (preg_match('#^/admin\b#i', $path)) {
    echo "DEBUG ROUTER: Matched /admin pattern\n";
    error_log("DEBUG ROUTER: Matched /admin pattern");
    // 为非重写环境补齐 PATHINFO 变量 s=admin/...
    $s = ltrim($path, '/'); // 形如 admin/general/config/index
    if (!isset($_GET['s']) || !$_GET['s']) {
        $_GET['s'] = $s;
        // 同步 QUERY_STRING 以兼容依赖它的逻辑
        $_SERVER['QUERY_STRING'] = 's=' . $_GET['s'];
    }
    $_SERVER["SCRIPT_FILENAME"] = __DIR__ . '/gWRGDVqZTd.php';
    require __DIR__ . '/gWRGDVqZTd.php';
    return;
}

// 兼容 Addtabs 等场景：/dashboard、/general/... 等未显式带 /admin 的后台路由
// 判断首段是否为现有的后台控制器或其子目录，若是则交给后台入口处理
try {
    $segments = array_values(array_filter(explode('/', trim($path, '/'))));
    $first = isset($segments[0]) ? $segments[0] : '';
    echo "DEBUG ROUTER: First segment = '$first'\n";
    error_log("DEBUG ROUTER: First segment = '$first'");
    
    if ($first && preg_match('/^[A-Za-z0-9_]+$/', $first)) {
        $adminCtrlDir = __DIR__ . '/../application/admin/controller';
        $maybeFile = $adminCtrlDir . '/' . ucfirst($first) . '.php';
        $maybeDir  = $adminCtrlDir . '/' . $first;
        
        echo "DEBUG ROUTER: Checking file: $maybeFile\n";
        echo "DEBUG ROUTER: Checking dir: $maybeDir\n";
        echo "DEBUG ROUTER: File exists: " . (is_file($maybeFile) ? 'YES' : 'NO') . "\n";
        echo "DEBUG ROUTER: Dir exists: " . (is_dir($maybeDir) ? 'YES' : 'NO') . "\n";
        
        error_log("DEBUG ROUTER: Checking file: $maybeFile");
        error_log("DEBUG ROUTER: Checking dir: $maybeDir");
        error_log("DEBUG ROUTER: File exists: " . (is_file($maybeFile) ? 'YES' : 'NO'));
        error_log("DEBUG ROUTER: Dir exists: " . (is_dir($maybeDir) ? 'YES' : 'NO'));
        
        if (is_file($maybeFile) || is_dir($maybeDir)) {
            // 为非重写环境补齐 PATHINFO：统一转为 s=admin/<path>
            $rel = trim($path, '/');
            $s = 'admin/' . $rel; // 形如 admin/dashboard 或 admin/general/config/index
            echo "DEBUG ROUTER: Setting s=$s\n";
            error_log("DEBUG ROUTER: Setting s=$s");
            
            if (!isset($_GET['s']) || !$_GET['s']) {
                $_GET['s'] = $s;
                $_SERVER['QUERY_STRING'] = 's=' . $_GET['s'];
            }
            $_SERVER["SCRIPT_FILENAME"] = __DIR__ . '/gWRGDVqZTd.php';
            require __DIR__ . '/gWRGDVqZTd.php';
            return;
        }
    }
} catch (\Throwable $e) {
    echo "DEBUG ROUTER: Exception: " . $e->getMessage() . "\n";
    error_log("DEBUG ROUTER: Exception: " . $e->getMessage());
}

// 以 /api.php 开头的请求走 api.php（API模块入口）
if (preg_match('#^/api\.php\b#i', $path)) {
    echo "DEBUG ROUTER: Matched api.php pattern\n";
    error_log("DEBUG ROUTER: Matched api.php pattern");
    $_SERVER["SCRIPT_FILENAME"] = __DIR__ . '/api.php';
    require __DIR__ . '/api.php';
    return;
}

// 其他请求保持默认 index.php 入口
echo "DEBUG ROUTER: Fallback to index.php\n";
error_log("DEBUG ROUTER: Fallback to index.php");
$_SERVER["SCRIPT_FILENAME"] = __DIR__ . '/index.php';
require __DIR__ . "/index.php";