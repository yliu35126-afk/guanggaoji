<?php
/**
 * 自动生成 API 文档附录
 * 用法：
 *   php scripts/generate_api_docs.php [--include-debug] [--write]
 * - 默认隐藏调试/测试接口；传入 --include-debug 可显示
 * - 传入 --write 则回写到 docs/API接口文档.md 的自动生成区块
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);
$routeFiles = [
    $root . '/application/route.php',
    $root . '/application/api/route.php',
];
$docFile = $root . '/docs/API接口文档.md';

$args = $argv;
array_shift($args);
$includeDebug = in_array('--include-debug', $args, true);
$doWrite = in_array('--write', $args, true);

function readFileSafe($path) {
    return file_exists($path) ? file_get_contents($path) : '';
}

function normalizePath($base, $p) {
    $base = rtrim($base, '/');
    $p = ltrim($p, '/');
    return $base ? ($base . '/' . $p) : $p;
}

function parseRoutes($code) {
    $lines = preg_split('/\r?\n/', $code);
    $routes = [];
    $groupStack = [];
    $debugStack = [];
    $testStack = [];
    foreach ($lines as $line) {
        $trim = trim($line);
        if (preg_match("/Route::group\(\'([^']+)\'/", $trim, $m)) {
            array_push($groupStack, $m[1]);
            continue;
        }
        if (strpos($trim, 'if') !== false && strpos($trim, "config('app_debug')") !== false) {
            array_push($debugStack, true);
        }
        if (strpos($trim, 'if') !== false && (strpos($trim, "config('pay.test_mode')") !== false || strpos($trim, "config('app_debug')") !== false)) {
            array_push($testStack, true);
        }
        if ($trim === '});' || $trim === '}' ) {
            // 出栈：粗略匹配闭合
            if (!empty($groupStack)) array_pop($groupStack);
            if (!empty($debugStack)) array_pop($debugStack);
            if (!empty($testStack)) array_pop($testStack);
            continue;
        }
        if (preg_match("/Route::(get|post)\(\'([^']+)\'\s*,\s*\'([^']+)\'/", $trim, $m)) {
            $method = strtoupper($m[1]);
            $path = $m[2];
            $target = $m[3];
            // 组前缀
            $prefix = implode('/', $groupStack);
            if (!empty($prefix)) {
                $path = normalizePath($prefix, $path);
            }
            $route = [
                'method' => $method,
                'path' => $path,
                'target' => $target,
                'is_debug' => !empty($debugStack) || stripos($path, 'debug/') !== false,
                'is_test' => !empty($testStack) || stripos($path, 'mock') !== false || stripos($path, 'test') !== false,
                'category' => explode('/', $path)[0],
            ];
            $routes[] = $route;
        }
    }
    return $routes;
}

$allRoutes = [];
foreach ($routeFiles as $f) {
    $code = readFileSafe($f);
    if ($code) {
        $allRoutes = array_merge($allRoutes, parseRoutes($code));
    }
}

// 过滤调试/测试接口（默认隐藏）
if (!$includeDebug) {
    $allRoutes = array_values(array_filter($allRoutes, function($r) {
        return !$r['is_debug'] && !$r['is_test'];
    }));
}

// 分类
$byCategory = [];
foreach ($allRoutes as $r) {
    $cat = $r['category'] ?: 'misc';
    if (!isset($byCategory[$cat])) $byCategory[$cat] = [];
    $byCategory[$cat][] = $r;
}

// 生成Markdown
$total = count($allRoutes);
$md = [];
$md[] = "<!-- AUTO_GENERATED_API_START -->";
$md[] = "### 附录A（自动生成）API接口清单";
$md[] = "- 总数: {$total}（已根据参数隐藏调试/测试接口）";
$md[] = "- 生成时间: " . date('Y-m-d H:i:s');
$md[] = "";
ksort($byCategory);
foreach ($byCategory as $cat => $list) {
    $md[] = "- 分类 `{$cat}`（{$cat}）：共 " . count($list) . " 个";
    foreach ($list as $r) {
        $md[] = "  - `{$r['method']}` `{$r['path']}` -> `{$r['target']}`";
    }
}
$md[] = "";
$md[] = "> 说明：本清单由脚本自动生成。传入 \`--include-debug\` 可包含调试/测试接口。";
$md[] = "<!-- AUTO_GENERATED_API_END -->";
$mdText = implode("\n", $md);

if ($doWrite) {
    $doc = readFileSafe($docFile);
    if (!$doc) $doc = "";
    if (strpos($doc, '<!-- AUTO_GENERATED_API_START -->') !== false) {
        // 替换现有区块
        $doc = preg_replace(
            '/<!-- AUTO_GENERATED_API_START -->[\s\S]*<!-- AUTO_GENERATED_API_END -->/m',
            $mdText,
            $doc
        );
    } else {
        // 追加到文末
        $doc .= "\n\n" . $mdText . "\n";
    }
    file_put_contents($docFile, $doc);
    echo "已写入自动生成清单到: {$docFile}\n";
} else {
    echo $mdText . "\n";
}