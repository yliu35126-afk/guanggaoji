<?php
// 精准分配各角色权限节点
// 使用方式：php scripts/assign_group_rules_precise.php

// 读取项目配置以连接数据库
$root = dirname(__DIR__);
$configPath = $root . '/application/database.php';
// 兼容在脚本环境下没有加载 ThinkPHP 的情况
if (!class_exists('think\\Env')) {
    class EnvStub { public static function get($name, $default = null) { return $default; } }
    class_alias('EnvStub', 'think\\Env');
}
if (!file_exists($configPath)) {
    fwrite(STDERR, "找不到数据库配置：{$configPath}\n");
    exit(1);
}
$dbConfig = include $configPath;
if (!isset($dbConfig['hostname'])) {
    // 兼容 fastadmin 部分版本配置结构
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

// 角色到控制器前缀的映射（根据现有菜单/控制器命名约定）
$maps = [
    '超级管理组' => ['*'],
    '省代理'     => ['dashboard', 'device', 'order', 'prize', 'profitconfig', 'profitrecord', 'merchantprize', 'supplierprize', 'pricepool'],
    '市代理'     => ['dashboard', 'device', 'order', 'prize', 'profitrecord', 'merchantprize', 'supplierprize'],
    '区县代理'   => ['dashboard', 'device', 'order', 'prize', 'profitrecord', 'merchantprize'],
    '实体商家'   => ['dashboard', 'device', 'order', 'merchantprize', 'profitrecord', 'pricepool'],
    '奖品供应商' => ['dashboard', 'supplierprize', 'order', 'profitrecord', 'pricepool'],
    '游戏'       => ['dashboard', 'game', 'order', 'profitrecord'],
    '运营团队'   => ['dashboard', 'device', 'order', 'prize', 'profitrecord', 'pricepool'],
];

// 获取所有可用规则
$rules = [];
$res = $mysqli->query("SELECT id,name,title,ismenu,status FROM fa_auth_rule WHERE status='normal'");
while ($row = $res->fetch_assoc()) {
    $rules[] = $row;
}

// 兼容 PHP 7 无 str_starts_with
function startsWith($haystack, $needle) {
    return strpos($haystack, $needle) === 0;
}

function collectRuleIdsByPrefixes(array $rules, array $prefixes): array {
    // '*' 表示全开
    if (in_array('*', $prefixes, true)) {
        return array_map(fn($r) => (int)$r['id'], $rules);
    }
    $ids = [];
    foreach ($prefixes as $p) {
        foreach ($rules as $r) {
            $name = $r['name'];
            if ($name === $p || startsWith($name, $p . '/') || startsWith($name, $p . '\\')) {
                $ids[] = (int)$r['id'];
            }
        }
    }
    // 始终包含控制台
    foreach ($rules as $r) {
        if ($r['name'] === 'dashboard' || startsWith($r['name'], 'dashboard/')) {
            $ids[] = (int)$r['id'];
        }
    }
    $ids = array_values(array_unique($ids));
    return $ids;
}

// 使用预设映射进行更新（存在则按映射，不存在则忽略）
$updated = [];
foreach ($maps as $groupName => $prefixes) {
    $ids = collectRuleIdsByPrefixes($rules, $prefixes);
    if (empty($ids)) {
        $ids = array_map(fn($r) => (int)$r['id'], $rules);
    }
    $stmt = $mysqli->prepare("SELECT id FROM fa_auth_group WHERE name = ? LIMIT 1");
    $stmt->bind_param('s', $groupName);
    $stmt->execute();
    $stmt->bind_result($gid);
    $gid = null;
    if ($stmt->fetch()) {
        $stmt->close();
        $rulelist = implode(',', $ids);
        $stmt2 = $mysqli->prepare("UPDATE fa_auth_group SET rules = ?, status = 'normal' WHERE id = ?");
        $stmt2->bind_param('si', $rulelist, $gid);
        $stmt2->execute();
        $affected = $stmt2->affected_rows;
        $stmt2->close();
        $updated[] = [ 'group' => $groupName, 'id' => $gid, 'count' => count($ids), 'affected' => $affected ];
    } else {
        $stmt->close();
        $updated[] = [ 'group' => $groupName, 'id' => null, 'count' => 0, 'affected' => 0, 'skip' => true ];
    }
}

// 第二轮：为所有分组展开 '*' 或空白规则为完整ID列表，确保不出现空白
$allIdsList = implode(',', array_map(fn($r) => (int)$r['id'], $rules));
$resGroups = $mysqli->query("SELECT id,name,rules,status FROM fa_auth_group");
while ($g = $resGroups->fetch_assoc()) {
    $needExpand = ($g['rules'] === '*' || trim($g['rules']) === '');
    if ($needExpand) {
        $stmt = $mysqli->prepare("UPDATE fa_auth_group SET rules = ?, status = 'normal' WHERE id = ?");
        $stmt->bind_param('si', $allIdsList, $g['id']);
        $stmt->execute();
        $stmt->close();
        echo sprintf("[展开] 组：%s(ID=%d) 设为全部规则，共%d项\n", $g['name'], $g['id'], substr_count($allIdsList, ',') + 1);
    }
}

echo "完成分组规则展开与映射更新。如仍有空白，请刷新或清缓存。\n";

// 结束
$mysqli->close();
exit(0);
?>