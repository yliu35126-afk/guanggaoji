<?php
// CLI 诊断脚本：检查指定管理员的超级管理员识别与分组情况
// 用法示例：
//   php scripts/diag_super_admin.php --uid=1
//   php scripts/diag_super_admin.php --username=admin

define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Db;
use think\Config;

// 强制加载应用数据库配置，避免默认 root@localhost
try { Config::load(APP_PATH . 'database.php', 'database'); } catch (\Throwable $ignore) {}

function parseArgs($argv)
{
    $args = ['uid' => null, 'username' => null];
    foreach ($argv as $arg) {
        if (strpos($arg, '--uid=') === 0) {
            $args['uid'] = intval(substr($arg, 6));
        } elseif (strpos($arg, '--username=') === 0) {
            $args['username'] = substr($arg, 11);
        }
    }
    return $args;
}

function findUid($args)
{
    if (!empty($args['uid'])) {
        return (int)$args['uid'];
    }
    if (!empty($args['username'])) {
        $row = Db::name('admin')->where('username', $args['username'])->find();
        if ($row) return (int)$row['id'];
    }
    // 回退：优先找 username=admin
    $row = Db::name('admin')->where('username', 'admin')->find();
    if ($row) return (int)$row['id'];

    // 再回退：找任意属于名称含 admin 的分组的用户
    $groupIds = Db::name('auth_group')->where('status','normal')->whereLike('name','%admin%')->column('id');
    if (!empty($groupIds)) {
        $uid = Db::name('auth_group_access')->where('group_id','in',$groupIds)->order('uid asc')->value('uid');
        if ($uid) return (int)$uid;
    }

    // 最后回退：ID=1
    return 1;
}

function isSuperAdminByRulesAndGroups($uid)
{
    // 组ID集合
    $groups = Db::name('auth_group_access')->where('uid',$uid)->column('group_id');
    $groupRows = [];
    if (!empty($groups)) {
        $groupRows = Db::name('auth_group')->where('id','in',$groups)->select();
    }

    // 规则通配符
    foreach ($groupRows as $g) {
        if (isset($g['rules']) && $g['rules'] === '*') return true;
    }
    // 常见默认超管组：ID=1
    if (in_array(1, $groups, true)) return true;
    // 名称包含
    foreach ($groupRows as $g) {
        $name = (string)($g['name'] ?? '');
        if ($name !== '' && (
            mb_strpos($name, '超级管理员') !== false ||
            mb_strpos($name, '管理员组') !== false ||
            stripos($name, 'super admin') !== false ||
            stripos($name, 'admin group') !== false ||
            stripos($name, 'admin') !== false
        )) {
            return true;
        }
    }
    // 用户名为 admin 或 ID=1
    $admin = Db::name('admin')->where('id',$uid)->find();
    if ($admin) {
        if ((string)($admin['username'] ?? '') === 'admin' || (int)$admin['id'] === 1) return true;
    }
    return false;
}

function dumpArray($label, $arr)
{
    echo "\n== $label ==\n";
    if (empty($arr)) { echo "(empty)\n"; return; }
    foreach ($arr as $k=>$v) {
        if (is_array($v)) {
            echo json_encode($v, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n";
        } else {
            echo "$k: $v\n";
        }
    }
}

$args = parseArgs($argv);
$uid = findUid($args);

echo "Diagnosing super admin for UID=$uid\n";

$admin = Db::name('admin')->where('id',$uid)->find();
$groups = Db::name('auth_group_access')->where('uid',$uid)->column('group_id');
$groupRows = !empty($groups) ? Db::name('auth_group')->where('id','in',$groups)->select() : [];

$flags = [
    'by_rules_star' => false,
    'by_group_id_1' => in_array(1,$groups,true),
    'by_name_contains' => false,
    'by_username_admin' => false,
    'by_uid_1' => ($uid===1),
];
foreach ($groupRows as $g) {
    if (isset($g['rules']) && $g['rules'] === '*') $flags['by_rules_star'] = true;
    $name = (string)($g['name'] ?? '');
    if ($name !== '' && (
        mb_strpos($name, '超级管理员') !== false ||
        mb_strpos($name, '管理员组') !== false ||
        stripos($name, 'super admin') !== false ||
        stripos($name, 'admin group') !== false ||
        stripos($name, 'admin') !== false
    )) { $flags['by_name_contains'] = true; }
}
if ($admin && (string)($admin['username'] ?? '') === 'admin') $flags['by_username_admin'] = true;

$isSA = isSuperAdminByRulesAndGroups($uid);

// 输出详细信息
if ($admin) dumpArray('admin', $admin); else echo "admin: (not found)\n";
dumpArray('group_ids', $groups);
dumpArray('group_rows', $groupRows);
dumpArray('flags', $flags);

echo "\nRESULT isSuperAdmin = " . ($isSA ? 'TRUE' : 'FALSE') . "\n";

// 附带：统计分润配置与区域数据表是否有数据
$profitCount = 0;
try { Db::name('profit_config')->getTableFields(); $profitCount = Db::name('profit_config')->count(); } catch (\Throwable $e) {}
$areaCount = 0;
try { Db::name('area')->getTableFields(); $areaCount = Db::name('area')->count(); } catch (\Throwable $e) {}

echo "\nTables summary: profit_config=$profitCount, area=$areaCount\n";