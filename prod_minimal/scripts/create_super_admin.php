<?php
// CLI脚本：创建或更新超级管理员账号并加入超管组
// 用法示例：
//   php scripts/create_super_admin.php --username=22 --password=123456
// 可选参数：
//   --email=22@admin.local   设置邮箱（默认：username@admin.local）
//   --group=1                绑定的分组ID（默认：1）
//   --ensure-star=1          确保分组rules='*'且状态normal（默认：1）
//   --force=1                若已存在则更新密码与状态（默认：0）

define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Db;
use think\Config;

// 强制加载数据库配置
try { Config::load(APP_PATH . 'database.php', 'database'); } catch (\Throwable $ignore) {}

function parseArgs($argv)
{
    $args = [
        'username' => '22',
        'password' => '123456',
        'email'    => null,
        'group'    => 1,
        'ensure_star' => 1,
        'force'    => 0,
    ];
    foreach ($argv as $arg) {
        if (strpos($arg, '--username=') === 0) $args['username'] = substr($arg, 11);
        elseif (strpos($arg, '--password=') === 0) $args['password'] = substr($arg, 11);
        elseif (strpos($arg, '--email=') === 0) $args['email'] = substr($arg, 8);
        elseif (strpos($arg, '--group=') === 0) $args['group'] = intval(substr($arg, 8));
        elseif (strpos($arg, '--ensure-star=') === 0) $args['ensure_star'] = intval(substr($arg, 14));
        elseif (strpos($arg, '--force=') === 0) $args['force'] = intval(substr($arg, 8));
    }
    if ($args['email'] === null) {
        $args['email'] = $args['username'] . '@admin.local';
    }
    return $args;
}

function ensureGroupStar($groupId)
{
    try {
        $group = Db::name('auth_group')->where('id', $groupId)->find();
        if (!$group) {
            echo "[WARN] 分组ID={$groupId} 不存在，跳过 ensure-star\n";
            return;
        }
        $needUpdate = false;
        $update = [];
        if (!isset($group['rules']) || $group['rules'] !== '*') { $update['rules'] = '*'; $needUpdate = true; }
        if (!isset($group['status']) || $group['status'] !== 'normal') { $update['status'] = 'normal'; $needUpdate = true; }
        if ($needUpdate) {
            $update['updatetime'] = time();
            Db::name('auth_group')->where('id', $groupId)->update($update);
            echo "[OK] 已确保分组ID={$groupId} 的 rules='*' 且 status='normal'\n";
        } else {
            echo "[OK] 分组ID={$groupId} 已满足 rules='*' 与 status='normal'\n";
        }
    } catch (\Throwable $e) {
        echo "[ERR] ensureGroupStar 异常: " . $e->getMessage() . "\n";
    }
}

function hashPassword($password, $salt)
{
    // 复用后台 Auth 加密算法：md5(md5(password) . salt)
    return md5(md5($password) . $salt);
}

function createOrUpdateAdmin($username, $password, $email, $force)
{
    $now = time();
    $exists = Db::name('admin')->where('username', $username)->find();
    if ($exists) {
        if ($force) {
            $salt = \fast\Random::alnum();
            $hashed = hashPassword($password, $salt);
            Db::name('admin')->where('id', $exists['id'])->update([
                'password' => $hashed,
                'salt' => $salt,
                'status' => 'normal',
                'updatetime' => $now,
            ]);
            echo "[OK] 已更新管理员 '{$username}' 的密码与状态\n";
        } else {
            echo "[SKIP] 管理员 '{$username}' 已存在；如需更新请加 --force=1\n";
        }
        return (int)$exists['id'];
    }

    $salt = \fast\Random::alnum();
    $hashed = hashPassword($password, $salt);
    $data = [
        'username' => $username,
        'nickname' => $username,
        'password' => $hashed,
        'salt'     => $salt,
        'email'    => $email,
        'mobile'   => '',
        'avatar'   => '/assets/img/avatar.png',
        'status'   => 'normal',
        'loginfailure' => 0,
        'logintime' => 0,
        'loginip' => '',
        'token' => '',
        'createtime' => $now,
        'updatetime' => $now,
    ];
    $uid = Db::name('admin')->insertGetId($data);
    echo "[OK] 已创建管理员 '{$username}' (UID={$uid})\n";
    return (int)$uid;
}

function bindGroup($uid, $groupId)
{
    $exists = Db::name('auth_group_access')->where(['uid' => $uid, 'group_id' => $groupId])->find();
    if ($exists) {
        echo "[OK] 账号 UID={$uid} 已在分组 group_id={$groupId}\n";
        return;
    }
    Db::name('auth_group_access')->insert([
        'uid' => $uid,
        'group_id' => $groupId,
    ]);
    echo "[OK] 已将 UID={$uid} 加入分组 group_id={$groupId}\n";
}

// 主流程
$args = parseArgs($argv);

echo "\n== Create Super Admin ==\n";
foreach ($args as $k=>$v) { echo "$k: $v\n"; }

$uid = createOrUpdateAdmin($args['username'], $args['password'], $args['email'], $args['force']);

if ($args['ensure_star']) ensureGroupStar($args['group']);
bindGroup($uid, $args['group']);

// 诊断输出：
$admin = Db::name('admin')->where('id',$uid)->find();
$groups = Db::name('auth_group_access')->where('uid',$uid)->column('group_id');
$groupRows = !empty($groups) ? Db::name('auth_group')->where('id','in',$groups)->select() : [];

echo "\nSummary:\n";
echo json_encode(['admin'=>$admin,'groups'=>$groups,'groupRows'=>$groupRows], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT) . "\n";

echo "\n[DONE] 现在可以用 '{$args['username']}' 登录后台；该账号为超管组成员。\n";