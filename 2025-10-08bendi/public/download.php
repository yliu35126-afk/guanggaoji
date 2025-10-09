<?php
// 前台安装包下载页：自动列出 public/apk 目录下的安装文件
// 支持扩展名：apk、aab、zip
// 你只需把安装包放到 public/apk/，页面会自动展示下载链接

declare(strict_types=1);

$apkDir = __DIR__ . DIRECTORY_SEPARATOR . 'apk';
if (!is_dir($apkDir)) {
    @mkdir($apkDir, 0777, true);
}

$allowedExt = ['apk', 'aab', 'zip'];
$files = [];

if (is_dir($apkDir)) {
    $dh = opendir($apkDir);
    if ($dh !== false) {
        while (($file = readdir($dh)) !== false) {
            if ($file === '.' || $file === '..') { continue; }
            $path = $apkDir . DIRECTORY_SEPARATOR . $file;
            if (!is_file($path)) { continue; }
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) { continue; }
            $files[] = [
                'name' => $file,
                'size' => filesize($path),
                'mtime' => filemtime($path),
                'sha256' => @hash_file('sha256', $path) ?: '',
                'url' => 'apk/' . rawurlencode($file),
            ];
        }
        closedir($dh);
    }
}

// 按更新时间倒序
usort($files, function ($a, $b) { return $b['mtime'] <=> $a['mtime']; });

function fmtSize(int $bytes): string {
    $units = ['B','KB','MB','GB','TB'];
    $i = 0;
    $size = $bytes;
    while ($size >= 1024 && $i < count($units) - 1) { $size /= 1024; $i++; }
    return sprintf('%.2f %s', $size, $units[$i]);
}

?><!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>异起趣玩 · 安装包下载</title>
    <meta name="theme-color" content="#5b7bff" />
    <style>
        :root {
            --brand: #5b7bff;
            --brand-dark: #4159ee;
            --bg: #f6f8fb;
            --text: #1f2d3d;
            --muted: #6b7280;
            --border: #e5e9f2;
        }
        html, body { height: 100%; }
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, 'Noto Sans', 'PingFang SC', 'Microsoft YaHei', sans-serif; background: linear-gradient(135deg,#f7f9ff 0%,#f0f5ff 100%); color: var(--text); }
        .brandbar { background: linear-gradient(90deg, var(--brand) 0%, #7c9cff 100%); color: #fff; padding: 14px 0; box-shadow: 0 2px 12px rgba(91,123,255,.25); }
        .brandbar .inner { max-width: 1060px; margin: 0 auto; padding: 0 20px; display: flex; align-items: center; justify-content: space-between; }
        .brand { font-size: 18px; font-weight: 700; letter-spacing: .5px; }
        .tagline { font-size: 13px; opacity: .9; }

        .container { max-width: 1060px; margin: 28px auto; background: #fff; border: 1px solid var(--border); border-radius: 14px; box-shadow: 0 10px 24px rgba(25,41,77,.06); overflow: hidden; }
        header { padding: 22px 24px; border-bottom: 1px solid #eef2f7; display: flex; align-items: center; justify-content: space-between; }
        header h1 { margin: 0; font-size: 20px; }
        .hint { font-size: 13px; color: var(--muted); }

        .hero { padding: 24px; background: linear-gradient(90deg,#f9fbff,#f7faff); border-bottom: 1px solid #f0f3f8; }
        .hero p { margin: 6px 0 0; color: #4b5563; font-size: 14px; }

        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 14px 16px; border-bottom: 1px solid #f1f5f9; text-align: left; font-size: 14px; }
        th { background: #fafcff; color: #334155; font-weight: 600; }
        tr:hover { background: #fbfcff; }
        .empty { padding: 32px; text-align: center; color: #64748b; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; background: #eef2ff; color: #4338ca; font-size: 12px; }
        .copy { cursor: pointer; color: var(--brand); margin-left: 8px; }
        footer { padding: 16px 18px; font-size: 12px; color: #94a3b8; }
        a.btn { display: inline-block; padding: 8px 12px; background: var(--brand); color: #fff; border-radius: 8px; text-decoration: none; box-shadow: 0 4px 12px rgba(91,123,255,.25); }
        a.btn:hover { background: var(--brand-dark); }
        .type { font-size: 12px; color: #475569; }
        .name { display: flex; align-items: center; gap: 8px; }
        .icon { width: 26px; height: 26px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; background: #eef2ff; color: #334155; }
        @media (max-width: 720px) {
            th:nth-child(3), td:nth-child(3), th:nth-child(4), td:nth-child(4) { display:none; }
            header { flex-direction: column; gap: 8px; align-items: flex-start; }
        }
    </style>
    <script>
        function copyToClipboard(text) {
            if (!navigator.clipboard) {
                const ta = document.createElement('textarea');
                ta.value = text; document.body.appendChild(ta); ta.select();
                try { document.execCommand('copy'); alert('已复制到剪贴板'); } catch(e) { alert('复制失败'); }
                document.body.removeChild(ta); return;
            }
            navigator.clipboard.writeText(text).then(() => alert('已复制到剪贴板')).catch(() => alert('复制失败'));
        }
    </script>
</head>
<body>
<div class="brandbar">
    <div class="inner">
        <div class="brand">异起趣玩</div>
        <div class="tagline">官方安装包下载站</div>
    </div>
</div>
<div class="container">
    <header>
        <h1>安装包下载</h1>
    </header>
    <div class="hero">
        <strong>欢迎使用异起趣玩</strong>
        <p>下载安卓客户端或相关资源包，快速开始体验。</p>
    </div>
    <?php if (empty($files)): ?>
        <div class="empty">当前暂无可下载安装包。</div>
    <?php else: ?>
        <table>
            <thead>
            <tr>
                <th>文件</th>
                <th>大小</th>
                <th>更新时间</th>
                <th>校验值（SHA256）</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($files as $f): ?>
                <?php 
                    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                    $icon = '📦';
                    if ($ext === 'apk') $icon = '📱';
                    elseif ($ext === 'aab') $icon = '🧩';
                ?>
                <tr>
                    <td class="name"><span class="icon" aria-hidden="true"><?php echo $icon; ?></span><?php echo htmlspecialchars($f['name'], ENT_QUOTES, 'UTF-8'); ?> <span class="type">.<?php echo $ext; ?></span></td>
                    <td><?php echo fmtSize((int)$f['size']); ?></td>
                    <td><?php echo date('Y-m-d H:i:s', (int)$f['mtime']); ?></td>
                    <td>
                        <?php if ($f['sha256']): ?>
                            <span class="badge"><?php echo substr($f['sha256'], 0, 12); ?>…</span>
                            <span class="copy" onclick="copyToClipboard('<?php echo $f['sha256']; ?>')">复制</span>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td>
                        <a class="btn" href="<?php echo $f['url']; ?>" download>下载</a>
                        <a style="margin-left:8px" href="<?php echo $f['url']; ?>" target="_blank">打开</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <footer></footer>
</div>
</body>
</html>