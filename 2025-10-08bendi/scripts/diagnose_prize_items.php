<?php
// 快速诊断：检查“擦弹”类奖品是否存在、是否被隐藏
// 使用与 restore_menu_direct.php 相同的数据库连接信息

$host = '127.0.0.1';
$database = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

echo "🔎 开始检查奖品数据中的‘擦弹’...\n";
echo "连接数据库: {$host}:{$port}/{$database}\n";

$mysqli = new mysqli($host, $username, $password, $database, $port);
if ($mysqli->connect_error) {
    die("数据库连接失败: " . $mysqli->connect_error . "\n");
}
$mysqli->set_charset("utf8mb4");

// 判断表前缀
$tablePrize = null;
$res = $mysqli->query("SHOW TABLES LIKE 'fa_prize'");
if ($res && $res->num_rows > 0) {
    $tablePrize = 'fa_prize';
} else {
    $res2 = $mysqli->query("SHOW TABLES LIKE 'prize'");
    if ($res2 && $res2->num_rows > 0) {
        $tablePrize = 'prize';
    }
}

if (!$tablePrize) {
    die("未找到奖品表(prize/fa_prize)，请确认数据库结构。\n");
}

echo "使用奖品表: {$tablePrize}\n";

// 总数统计
$total = 0;
$res = $mysqli->query("SELECT COUNT(*) AS c FROM {$tablePrize}");
if ($res) {
    $row = $res->fetch_assoc();
    $total = intval($row['c'] ?? 0);
}
echo "当前奖品总数: {$total}\n";

// 查询包含‘擦弹’关键词的奖品
$keyword = '擦弹';
$sql = "SELECT id, prize_name, status FROM {$tablePrize} WHERE prize_name LIKE ? ORDER BY id DESC LIMIT 50";
$stmt = $mysqli->prepare($sql);
$like = "%" . $keyword . "%";
$stmt->bind_param('s', $like);
$stmt->execute();
$result = $stmt->get_result();

$found = [];
while ($row = $result->fetch_assoc()) {
    $found[] = $row;
}
$stmt->close();

echo "包含‘擦弹’关键词的奖品数量: " . count($found) . "\n";
foreach ($found as $item) {
    $statusText = (intval($item['status']) === 1) ? '正常' : '禁用';
    echo "- ID={$item['id']}, 名称={$item['prize_name']}, 状态={$statusText}\n";
}

// 如果关键词未找到，给出常见原因提示检查
if (count($found) === 0) {
    echo "\n❗ 未在奖品表中找到包含‘擦弹’的记录。可能原因：\n";
    echo "1) ‘擦弹’并非奖品名称，而是分类/标签或前端文案；\n";
    echo "2) 数据被删除或状态被设为禁用；\n";
    echo "3) 当前登录角色权限过滤导致列表不显示；\n";
}

// 简单权限/过滤检查：统计禁用与删除的数量
$sqlStatus = "SELECT SUM(status=0) AS disabled FROM {$tablePrize}";
$res = $mysqli->query($sqlStatus);
if ($res) {
    $row = $res->fetch_assoc();
    $disabled = intval($row['disabled'] ?? 0);
    echo "\n汇总：禁用奖品数量={$disabled}\n";
}

// 输出最近10条奖品用于快速肉眼核查
$sqlRecent = "SELECT id, prize_name, status FROM {$tablePrize} ORDER BY id DESC LIMIT 10";
$res = $mysqli->query($sqlRecent);
echo "\n最近10条奖品：\n";
while ($row = $res->fetch_assoc()) {
    $statusText = ($row['status'] == 1) ? '正常' : '禁用';
    echo "- ID={$row['id']}, 名称={$row['prize_name']}, 状态={$statusText}\n";
}

$mysqli->close();
echo "\n✅ 诊断完成。\n";