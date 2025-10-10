<?php
// 将指定前缀的权限节点复制一份到每个角色组，并确保不影响左侧导航（复制品全部 ismenu=0）
// 用法示例：
//   php scripts/duplicate_auth_rule_for_all_groups.php --prefix=prize
//   php scripts/duplicate_auth_rule_for_all_groups.php --prefix=device --dry-run

$root = dirname(__DIR__);
$configPath = $root . '/application/database.php';

// 兼容脚本环境下未加载 ThinkPHP 的情况
if (!class_exists('think\\Env')) {
    class EnvStub { public static function get($name, $default = null) { return $default; } }
    class_alias('EnvStub', 'think\\Env');
}

// 解析命令行参数
$prefix = null;
$dryRun = false;
foreach ($argv as $arg) {
    if (strpos($arg, '--prefix=') === 0) { $prefix = trim(substr($arg, 9)); }
    if ($arg === '--dry-run') { $dryRun = true; }
}
if (!$prefix) {
    fwrite(STDERR, "必须通过 --prefix 指定需要复制的权限前缀（如 prize、device、order）。\n");
    exit(1);
}

if (!file_exists($configPath)) {
    fwrite(STDERR, "找不到数据库配置：{$configPath}\n");
    exit(1);
}
$dbConfig = include $configPath;
if (!isset($dbConfig['hostname'])) {
    $dbConfig = $dbConfig['connections']['mysql'] ?? $dbConfig;
}

$mysqli = new mysqli(
    $dbConfig['hostname'],
    $dbConfig['username'],
    $dbConfig['password'],
    $dbConfig['database'],
    isset($dbConfig['hostport']) ? (int)$dbConfig['hostport'] : 3306
);
if ($mysqli->connect_errno) {
    fwrite(STDERR, "数据库连接失败：{$mysqli->connect_error}\n");
    exit(1);
}
$mysqli->set_charset('utf8mb4');

function fetchAllAssoc($mysqli, $sql) {
    $rows = [];
    $res = $mysqli->query($sql);
    if ($res) { while ($row = $res->fetch_assoc()) { $rows[] = $row; } $res->free(); }
    return $rows;
}

// 找到要复制的节点集（前缀匹配 name 与其子级）
$prefixEsc = $mysqli->real_escape_string($prefix);
$rulesToCopy = fetchAllAssoc($mysqli, "SELECT * FROM fa_auth_rule WHERE status='normal' AND (name='{$prefixEsc}' OR name LIKE '{$prefixEsc}/%' OR name LIKE '{$prefixEsc}\\%') ORDER BY pid ASC, id ASC");
if (empty($rulesToCopy)) {
    fwrite(STDERR, "未找到匹配前缀 '{$prefix}' 的权限节点。\n");
    exit(2);
}
echo sprintf("准备复制 %d 个节点，前缀：%s\n", count($rulesToCopy), $prefix);

// 读取所有角色组（排除超级管理组）
$groups = fetchAllAssoc($mysqli, "SELECT id,name,rules FROM fa_auth_group WHERE name NOT LIKE '%超级%' ORDER BY id ASC");
if (empty($groups)) {
    fwrite(STDERR, "未发现需要处理的角色组。\n");
    exit(3);
}

// 复制逻辑：为每个组创建一份节点副本，副本 ismenu=0，name 后缀 .g{gid}，title 后缀（{groupName}专用）
$report = [ 'prefix' => $prefix, 'dry_run' => $dryRun, 'groups' => [] ];

foreach ($groups as $g) {
    $gid = (int)$g['id'];
    $gname = $g['name'];
    $newIds = [];
    foreach ($rulesToCopy as $r) {
        $new = $r; // 基于原始行复制
        $new['name'] = $r['name'] . '.g' . $gid;
        $new['title'] = ($r['title'] ?: $r['name']) . '（' . $gname . '专用）';
        $new['ismenu'] = '0';
        $new['status'] = 'normal';
        // 插入副本
        if ($dryRun) {
            $newIds[] = 0; // 占位
            continue;
        }
        $stmt = $mysqli->prepare("INSERT INTO fa_auth_rule (pid,name,title,ismenu,condition,status,weigh,remark) VALUES (?,?,?,?,?,?,?,?)");
        $pid = (int)$r['pid'];
        $name = $new['name'];
        $title = $new['title'];
        $ismenu = '0';
        $condition = $r['condition'] ?? '';
        $status = 'normal';
        $weigh = isset($r['weigh']) ? (int)$r['weigh'] : 0;
        $remark = $r['remark'] ?? '';
        $stmt->bind_param('isssssis', $pid, $name, $title, $ismenu, $condition, $status, $weigh, $remark);
        $stmt->execute();
        $newId = $stmt->insert_id;
        $stmt->close();
        $newIds[] = $newId;
    }
    // 更新组的 rules 字段，追加副本 ID
    if (!$dryRun && !empty($newIds)) {
        $existing = array_filter(array_map('intval', explode(',', (string)$g['rules'])));
        $merged = array_values(array_unique(array_merge($existing, $newIds)));
        $rulelist = implode(',', $merged);
        $stmt = $mysqli->prepare("UPDATE fa_auth_group SET rules = ? WHERE id = ?");
        $stmt->bind_param('si', $rulelist, $gid);
        $stmt->execute();
        $stmt->close();
    }
    $report['groups'][] = [ 'group_id' => $gid, 'group_name' => $gname, 'copied_count' => count($newIds), 'new_ids' => $newIds ];
    echo sprintf("[OK] 组：%s(ID=%d) 复制副本：%d\n", $gname, $gid, count($newIds));
}

// 写入报告
$fixDir = $root . '/fix_history';
if (!is_dir($fixDir)) { mkdir($fixDir, 0777, true); }
$outfile = $fixDir . '/duplicate_report_' . $prefix . '_' . date('Ymd_His') . '.json';
file_put_contents($outfile, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "复制完成，报告：{$outfile}\n";

$mysqli->close();
exit(0);
?>