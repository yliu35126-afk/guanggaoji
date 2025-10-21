<?php
declare(strict_types=1);

$candidates = [
    __DIR__ . '/apk',
    dirname(__DIR__) . '/apk',
    dirname(__DIR__, 2) . '/apk'
];

$apkDir = null;
foreach ($candidates as $dir) {
    if (is_dir($dir)) { $apkDir = realpath($dir); break; }
}

function respondNotFound(string $msg = 'File not found.', bool $html = false): void {
    http_response_code(404);
    if ($html) {
        echo '<!doctype html><html><head><meta charset="utf-8"><title>异起趣玩 · 下载中心</title><style>body{font-family:-apple-system,BlinkMacSystemFont,\"Segoe UI\",Roboto,\"Helvetica Neue\",Arial,\"Noto Sans\",\"PingFang SC\",\"Hiragino Sans GB\",\"Microsoft YaHei\",sans-serif;margin:0;background:#0f172a;color:#0b1020} .wrap{max-width:920px;margin:0 auto;padding:40px 20px} .card{background:#fff;border-radius:16px;box-shadow:0 10px 25px rgba(2,6,23,.15);padding:24px} h1{font-size:24px;margin:0 0 12px;color:#fff} .sub{color:#cbd5e1;margin-bottom:16px} .msg{font-size:16px;color:#0f172a}</style></head><body><div class="wrap"><h1>异起趣玩 · 下载中心</h1><div class="sub">很抱歉，当前暂不可用</div><div class="card"><div class="msg>' . htmlspecialchars($msg) . '</div></div></div></body></html>';
    } else {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (!$apkDir) {
    respondNotFound('APK目录不存在，请联系管理员在服务器创建 /apk 并上传安装包', true);
}

$fileParam = isset($_GET['file']) ? trim((string)$_GET['file']) : '';
$channel   = isset($_GET['channel']) ? strtolower(trim((string)$_GET['channel'])) : '';
$download  = isset($_GET['download']) && $_GET['download'] !== '0';

$filesRoot = glob($apkDir . DIRECTORY_SEPARATOR . '*.apk');
$filesReleases = glob($apkDir . DIRECTORY_SEPARATOR . 'releases' . DIRECTORY_SEPARATOR . '*.apk');
$files = array_merge($filesRoot ?: [], $filesReleases ?: []);
if (!$files || count($files) === 0) {
    respondNotFound('未找到任何安装包，请联系管理员上传最新APK到：' . $apkDir, true);
}

if ($channel) {
    $files = array_values(array_filter($files, function ($p) use ($channel) {
        $name = strtolower(basename($p));
        return strpos($name, $channel) !== false;
    }));
    if (count($files) === 0) {
        respondNotFound('没有匹配到渠道 “' . $channel . '” 的安装包', true);
    }
}

if ($fileParam !== '' && $download) {
    // 支持子目录（仅允许 releases/ 之下）或根目录文件名
    $rel = ltrim(str_replace('\\', '/', $fileParam), '/');
    if (strpos($rel, 'releases/') === 0) {
        $candidate = $apkDir . DIRECTORY_SEPARATOR . $rel;
    } else {
        $candidate = $apkDir . DIRECTORY_SEPARATOR . basename($rel);
    }
    if (!is_file($candidate)) {
        respondNotFound('指定的文件不存在：' . $rel);
    }
    $targetFile = realpath($candidate);
    $filename = basename($targetFile);
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . (int)(filesize($targetFile) ?: 0));
    header('Cache-Control: no-cache');
    $fp = fopen($targetFile, 'rb');
    if (!$fp) { respondNotFound('文件打开失败：' . $filename); }
    while (!feof($fp)) { echo fread($fp, 8192); flush(); }
    fclose($fp);
    exit;
}

usort($files, function ($a, $b) { return filemtime($b) <=> filemtime($a); });

function fmtSize(int $bytes): string {
    $units = ['B','KB','MB','GB']; $i = 0;
    while ($bytes >= 1024 && $i < count($units)-1) { $bytes /= 1024; $i++; }
    return sprintf('%.2f %s', $bytes, $units[$i]);
}

function cleanChannel(string $name): string {
    $lower = strtolower($name);
    foreach (['xianshang','portable','bendi'] as $c) {
        if (strpos($lower, $c) !== false) return $c;
    }
    return '未知渠道';
}

function isDebug(string $name): bool { return stripos($name, 'debug') !== false; }

function parseVersion(string $name): string {
    if (preg_match('/-(\d{8}-\d{4})\.apk$/', $name, $m)) return $m[1];
    return '未知版本';
}

function pickRecommended(array $files): string {
    // 返回完整路径，避免 releases 目录下的文件被错误拼接
    $prefer = ['xianshang','portable','bendi'];
    foreach ($prefer as $ch) {
        foreach ($files as $p) {
            $n = strtolower(basename($p));
            if (strpos($n, $ch) !== false && stripos($n, 'debug') === false) return $p;
        }
    }
    foreach ($files as $p) {
        if (stripos(basename($p), 'debug') === false) return $p;
    }
    return $files[0];
}

$recommendedPath = pickRecommended($files);
$recommendedName = basename($recommendedPath);
$recommendedSize = fmtSize((int)(@filesize($recommendedPath) ?: 0));
$recommendedTime = date('Y-m-d H:i', @filemtime($recommendedPath) ?: time());
$recommendedChannel = cleanChannel($recommendedName);
$recommendedVersion = parseVersion($recommendedName);

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$scheme = $isHttps ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1:8001';
$basePath = rtrim(dirname($_SERVER['PHP_SELF'] ?? '/download.php'), '/\\');
$baseUrl = $scheme . $host . ($basePath ? $basePath . '/' : '/');
// 读取manifest.json，优先使用latest/update.apk作为推荐下载
$manifestFile = $apkDir . DIRECTORY_SEPARATOR . 'manifest.json';
$latestLocal = $apkDir . DIRECTORY_SEPARATOR . 'latest' . DIRECTORY_SEPARATOR . 'update.apk';
$recommendedFromManifest = null;
if (is_file($manifestFile)) {
    $m = json_decode(@file_get_contents($manifestFile), true);
    if (is_array($m) && isset($m['latest'])) {
        $recommendedFromManifest = $m['latest'];
    }
}
if ($recommendedFromManifest) {
    $recommendedChannel = '正式版';
    $recommendedVersion = $recommendedFromManifest['version_name'] ?? $recommendedVersion;
    if (is_file($latestLocal)) {
        $recommendedName = 'latest/update.apk';
        $recommendedPath = $latestLocal;
        $recommendedSize = fmtSize((int)(@filesize($latestLocal) ?: 0));
        $recommendedTime = $recommendedFromManifest['release_time'] ?? date('Y-m-d H:i', @filemtime($latestLocal) ?: time());
    }
}
$directUrl = $scheme . $host . '/apk/latest/update.apk';
$title = '异起趣玩 · 下载中心';
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= htmlspecialchars($title) ?></title>
  <style>
    :root{
      --bg:#0f172a; --fg:#0b1020; --primary:#6366f1; --primary-2:#7c3aed; --text:#111827; --muted:#6b7280; --card:#ffffff; --border:#e5e7eb;
    }
    body{margin:0;background:linear-gradient(135deg, var(--bg) 0%, #1e293b 100%);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,"Noto Sans","PingFang SC","Hiragino Sans GB","Microsoft YaHei",sans-serif;color:var(--text)}
    .wrap{max-width:980px;margin:0 auto;padding:32px 16px}
    .hero{color:#fff;margin-bottom:16px}
    .hero h1{font-size:28px;margin:0 0 8px}
    .hero p{margin:0;color:#cbd5e1}
    .card{background:var(--card);border-radius:16px;box-shadow:0 10px 30px rgba(2,6,23,.18);padding:20px;margin-bottom:16px}
    .btn{display:inline-block;background:linear-gradient(90deg,var(--primary),var(--primary-2));color:#fff;text-decoration:none;border-radius:10px;padding:12px 18px;font-weight:600;box-shadow:0 8px 20px rgba(99,102,241,.35)}
    .btn:hover{filter:brightness(1.05)}
    .meta{display:flex;flex-wrap:wrap;gap:10px;margin-top:10px;color:#374151}
    .badge{display:inline-block;background:#eef2ff;color:#3730a3;border:1px solid #e0e7ff;border-radius:8px;padding:4px 8px;font-size:12px}
    .grid{display:grid;grid-template-columns:1fr;gap:10px}
    @media(min-width:760px){.grid{grid-template-columns:1.1fr .9fr}}
    table{border-collapse:collapse;width:100%}
    th,td{border:1px solid var(--border);padding:10px;text-align:left}
    th{background:#f8fafc}
    .name{font-weight:600}
    .muted{color:#6b7280;font-size:12px}
    .filters{margin:8px 0 12px}
    .filters a{display:inline-block;margin-right:8px;color:#2563eb;text-decoration:none}
    .filters a.active{font-weight:700}
    .copy{margin-left:8px;background:#f1f5f9;color:#111827;border-radius:8px;padding:8px 10px;text-decoration:none;border:1px solid #e5e7eb}
    .qr{margin-top:12px}
  </style>
</head>
<body>
  <div class="wrap">
    <div class="hero">
      <h1>异起趣玩 · 下载中心</h1>
      <p>一键安装，极速体验。</p>
    </div>

    <div class="grid">
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
          <div>
            <div style="font-size:18px;font-weight:700">推荐下载（<?= htmlspecialchars($recommendedChannel) ?>）</div>
            <div class="meta">
              <span class="badge">版本：<?= htmlspecialchars($recommendedVersion) ?></span>
              <span class="badge">大小：<?= htmlspecialchars($recommendedSize) ?></span>
              <span class="badge">更新：<?= htmlspecialchars($recommendedTime) ?></span>
            </div>
          </div>
          <div>
            <a class="btn" href="<?= htmlspecialchars($directUrl) ?>">立即下载</a>
            <a class="copy" href="#" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($directUrl) ?>');alert('下载链接已复制');return false;">复制链接</a>
          </div>
        </div>
        <div class="qr">
          <div class="muted">扫码在手机直接下载：</div>
          <img alt="二维码" width="160" height="160" src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=<?= urlencode($directUrl) ?>" />
        </div>
      </div>

      <div class="card">
        <div style="font-weight:700;margin-bottom:6px">按渠道筛选</div>
        <div class="filters">
          <a href="download.php" class="<?= $channel === '' ? 'active' : '' ?>">全部</a>
          <a href="download.php?channel=portable" class="<?= $channel === 'portable' ? 'active' : '' ?>">portable</a>
          <a href="download.php?channel=xianshang" class="<?= $channel === 'xianshang' ? 'active' : '' ?>">xianshang</a>
          <a href="download.php?channel=bendi" class="<?= $channel === 'bendi' ? 'active' : '' ?>">bendi</a>
        </div>
        <div class="muted">提示：若不清楚选择，优先使用上方“推荐下载”。</div>
      </div>
    </div>

    <div class="card">
      <div style="font-weight:700;margin-bottom:8px">其他版本</div>
      <table>
        <thead>
          <tr><th>文件名</th><th>渠道</th><th>大小</th><th>更新时间</th><th>操作</th></tr>
        </thead>
        <tbody>
        <?php foreach ($files as $path): $name = basename($path); $ch = cleanChannel($name); $rel = (strpos($path, $apkDir . DIRECTORY_SEPARATOR . 'releases') === 0) ? ('apk/releases/' . basename($path)) : ('apk/' . basename($path)); ?>
          <tr>
            <td class="name"><?= htmlspecialchars($name) ?></td>
            <td><?= htmlspecialchars($ch) ?></td>
            <td><?= htmlspecialchars(fmtSize((int)(@filesize($path) ?: 0))) ?></td>
            <td><?= htmlspecialchars(date('Y-m-d H:i', @filemtime($path) ?: time())) ?></td>
            <td>
              <a href="<?= htmlspecialchars($rel) ?>">下载</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <p class="muted">安装提示：下载完成后，点击APK进行安装，若提示未授权，请到设置允许“安装未知来源应用”。</p>
    </div>
  </div>
</body>
</html>