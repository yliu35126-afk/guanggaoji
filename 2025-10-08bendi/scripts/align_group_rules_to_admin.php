<?php

// 将所有角色组的 rules 统一为 id=1 的 rules
// 安全措施：
// 1) 先完整备份当前 auth_group 的 id/name/rules 到 fix_history
// 2) 仅更新 rules 字段，不改动其他字段
// 使用：php scripts/align_group_rules_to_admin.php

use think\Db;

define('APP_PATH', dirname(__DIR__) . '/application/');
require dirname(__DIR__) . '/thinkphp/base.php';
\think\App::initCommon();

function out($msg)
{
    echo date('[Y-m-d H:i:s] ') . $msg . "\n";
}

// 读取 id=1 管理员组的 rules
$adminGroup = Db::name('auth_group')->where('id', 1)->find();
if (!$adminGroup) {
    out('未找到 id=1 的管理员组，脚本终止。');
    return;
}
$targetRules = (string)$adminGroup['rules'];
out('管理员组(id=1)规则：' . $targetRules);

// 备份当前所有组的规则
$groups = Db::name('auth_group')->order('id', 'asc')->select();
$backup = [];
foreach ($groups as $g) {
    $backup[] = [
        'id'    => $g['id'],
        'name'  => $g['name'],
        'rules' => $g['rules'],
    ];
}
$backupDir = dirname(__DIR__) . '/fix_history';
if (!is_dir($backupDir)) {
    @mkdir($backupDir, 0777, true);
}
$backupFile = $backupDir . '/auth_group_rules_backup_' . date('Ymd_His') . '.json';
file_put_contents($backupFile, json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
out('已备份当前规则到：' . $backupFile);

// 执行规则统一（排除 id=1 本身）
$updated = 0;
foreach ($groups as $g) {
    if ((int)$g['id'] === 1) {
        continue;
    }
    Db::name('auth_group')
        ->where('id', $g['id'])
        ->update(['rules' => $targetRules, 'updatetime' => time()]);
    $updated++;
}

out('统一完成，更新组数：' . $updated);