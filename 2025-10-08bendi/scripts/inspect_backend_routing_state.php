<?php
// 只读检查：菜单URL/权限节点/管理员绑定的现状，用于定位页面不显示的根因
// 运行：php scripts/inspect_backend_routing_state.php

function out($label, $value){
    echo $label . ': ' . $value . "\n";
}

// 简易连接（与现有诊断脚本同风格，带兜底）
$envPath = __DIR__ . '/../.env';
$env = file_exists($envPath) ? parse_ini_file($envPath, true) : [];
$cfgHost = $env['DATABASE']['hostname'] ?? '127.0.0.1';
$cfgUser = $env['DATABASE']['username'] ?? 'root';
$cfgPass = $env['DATABASE']['password'] ?? '';
$cfgDb   = $env['DATABASE']['database'] ?? '202510042239';
$cfgPort = (int)($env['DATABASE']['hostport'] ?? 3306);

function tryConn($h,$u,$p,$d,$port){
    $m = @new mysqli($h,$u,$p,$d,$port);
    if ($m && !$m->connect_error){ $m->set_charset('utf8mb4'); return $m; }
    return null;
}

$db = tryConn($cfgHost,$cfgUser,$cfgPass,$cfgDb,$cfgPort);
if (!$db){
    $db = tryConn('127.0.0.1','202510042239','202510042239','202510042239',3306);
}
if (!$db){
    out('错误','数据库连接失败');
    exit(2);
}

// 1) 核查菜单URL规范与路由匹配（重点：user/user 与常用六个菜单）
out('=== 菜单URL规范检查','开始');
$targets = [
    'general/config'     => '/admin/general/config/index',
    'general/attachment' => '/admin/general/attachment/index',
    'general/profile'    => '/admin/general/profile/index',
    'user/user'          => '/admin/user/user/index',
    'user/group'         => '/admin/user/group/index',
    'user/rule'          => '/admin/user/rule/index',
];
$names = implode("','", array_keys($targets));
$sql = "SELECT id,name,url,ismenu,status FROM fa_auth_rule WHERE ismenu=1 AND name IN ('{$names}') ORDER BY id";
$res = $db->query($sql);
if ($res){
    while($row = $res->fetch_assoc()){
        $id=$row['id']; $name=$row['name']; $url=trim($row['url']??''); $status=$row['status']??'';
        $expect = $targets[$name] ?? '';
        $ok = ($url === $expect) ? 'OK' : '不匹配';
        echo "菜单 id={$id} name={$name} url={$url} 状态={$status} 期望={$expect} 结果={$ok}\n";
    }
    $res->close();
}

// 统计不规范URL的总体情况
$cntAdmin = 0; $cntGphp = 0; $cntEmpty = 0;
if ($r = $db->query("SELECT COUNT(*) AS c FROM fa_auth_rule WHERE ismenu=1 AND url LIKE '/admin/%'")) { $row = $r->fetch_assoc(); $cntAdmin = (int)($row['c'] ?? 0); $r->close(); }
if ($r = $db->query("SELECT COUNT(*) AS c FROM fa_auth_rule WHERE ismenu=1 AND url LIKE '/gWRGDVqZTd.php%'")) { $row = $r->fetch_assoc(); $cntGphp = (int)($row['c'] ?? 0); $r->close(); }
if ($r = $db->query("SELECT COUNT(*) AS c FROM fa_auth_rule WHERE ismenu=1 AND (url='' OR url IS NULL)")) { $row = $r->fetch_assoc(); $cntEmpty = (int)($row['c'] ?? 0); $r->close(); }
out('菜单URL以/admin开头数量',$cntAdmin);
out('菜单URL以/gWRGDVqZTd.php开头数量',$cntGphp);
out('菜单URL为空数量',$cntEmpty);

// 2) 核查 user/user 的动作节点是否齐备
out('=== user/user 动作节点检查','开始');
$res2 = $db->query("SELECT id,name,ismenu,status FROM fa_auth_rule WHERE name LIKE 'user/user%' ORDER BY ismenu DESC, id ASC");
if ($res2){
    $have = ['index'=>false,'add'=>false,'edit'=>false,'del'=>false,'multi'=>false];
    while($r2 = $res2->fetch_assoc()){
        $name = $r2['name'];
        echo "节点 id={$r2['id']} name={$name} ismenu={$r2['ismenu']} status={$r2['status']}\n";
        foreach($have as $k=>$_){ if ($name === 'user/user/'.$k) $have[$k]=true; }
    }
    foreach($have as $k=>$v){ out('缺失节点 '. $k, $v? '否':'是'); }
    $res2->close();
}

// 3) 超管与 admin 绑定现状（只读展示）
out('=== 管理员绑定检查','开始');
$uid = 0; $r3 = $db->query("SELECT id FROM fa_admin WHERE username='admin' LIMIT 1");
if ($r3 && ($row=$r3->fetch_assoc())){ $uid = (int)$row['id']; $r3->close(); }
if ($uid){
    echo "admin uid={$uid}\n";
    $res4 = $db->query("SELECT group_id FROM fa_auth_group_access WHERE uid=".$uid);
    $ids = [];
    if ($res4){ while($x=$res4->fetch_assoc()){ $ids[] = (int)$x['group_id']; } $res4->close(); }
    out('admin绑定的group_id列表', implode(',', $ids));
}

// 展示超级管理组与“打工人”的 rules
$res5 = $db->query("SELECT id,name,rules FROM fa_auth_group WHERE id=1 OR name IN ('超级管理组','Admin','打工人') ORDER BY id");
if ($res5){
    while($g=$res5->fetch_assoc()){
        echo "组 id={$g['id']} name={$g['name']} rules=" . ($g['rules'] ?? '') . "\n";
    }
    $res5->close();
}

out('结论提示','以上为现状数据，供定位路由/权限问题参考');
$db->close();
echo "\n检查完成。\n";