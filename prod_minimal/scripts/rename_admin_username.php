<?php
// CLI脚本：重命名管理员用户名
// 用法示例：
//   php scripts/rename_admin_username.php --from=22 --to=222
// 可选：
//   --uid=1032               指定UID而不是 --from
// 说明：仅更新 fa_admin 的 username 和 nickname，不影响分组绑定或密码

define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Db;
use think\Config;

// 强制加载数据库配置
try { Config::load(APP_PATH . 'database.php', 'database'); } catch (\Throwable $ignore) {}

function parseArgs($argv)
{
    $args = ['from' => '22', 'to' => '222', 'uid' => null];
    foreach ($argv as $arg) {
        if (strpos($arg, '--from=') === 0) $args['from'] = substr($arg, 7);
        elseif (strpos($arg, '--to=') === 0) $args['to'] = substr($arg, 5);
        elseif (strpos($arg, '--uid=') === 0) $args['uid'] = intval(substr($arg, 6));
    }
    return $args;
}

function validateUsername($u)
{
    $len = strlen($u);
    if ($len < 3 || $len > 30) return false;
    return preg_match('/^[A-Za-z0-9_]+$/', $u) === 1;
}

function findUidByArgs($args)
{
    if (!empty($args['uid'])) return (int)$args['uid'];
    $row = Db::name('admin')->where('username', $args['from'])->find();
    if (!$row) {
        echo "[ERR] 未找到原用户名 '{$args['from']}' 的管理员\n";
        exit(2);
    }
    return (int)$row['id'];
}

$args = parseArgs($argv);
$uid = findUidByArgs($args);
$to  = $args['to'];

if (!validateUsername($to)) {
    echo "[ERR] 目标用户名 '{$to}' 不符合 3~30 位 数字/字母/下划线 规则\n";
    exit(3);
}

$existsTo = Db::name('admin')->where('username',$to)->find();
if ($existsTo && (int)$existsTo['id'] !== $uid) {
    echo "[ERR] 目标用户名 '{$to}' 已被其他账号占用 (UID={$existsTo['id']})\n";
    exit(4);
}

$now = time();
$before = Db::name('admin')->where('id',$uid)->find();
if (!$before) { echo "[ERR] UID={$uid} 不存在\n"; exit(5); }

Db::name('admin')->where('id',$uid)->update([
    'username' => $to,
    'nickname' => $to,
    'updatetime' => $now,
]);

$after = Db::name('admin')->where('id',$uid)->find();

echo "\n[OK] 已将管理员 UID={$uid} 用户名从 '{$before['username']}' 改为 '{$after['username']}'\n";

// 诊断输出
$groups = Db::name('auth_group_access')->where('uid',$uid)->column('group_id');
$groupRows = !empty($groups) ? Db::name('auth_group')->where('id','in',$groups)->select() : [];

echo "\nSummary:\n";
echo json_encode(['admin'=>$after,'groups'=>$groups,'groupRows'=>$groupRows], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT) . "\n";

echo "\n[DONE] 现在可以用 '{$to}' 登录后台（密码保持不变）。\n";