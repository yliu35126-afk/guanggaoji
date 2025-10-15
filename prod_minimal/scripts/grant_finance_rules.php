<?php
// 将财务相关菜单与权限节点的规则ID，追加到所有非"*"分组（fa_auth_group.rules）
// 用法：php scripts/grant_finance_rules.php

function parseEnvFile($path){
    $env=[]; if(!file_exists($path)) return $env;
    foreach(file($path, FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line){
        $line=trim($line); if($line===''||$line[0]==='#') continue;
        $pos=strpos($line,'='); if($pos===false) continue;
        $k=trim(substr($line,0,$pos)); $v=trim(substr($line,$pos+1));
        $env[$k]=$v;
    } return $env;
}

function getDbConfig(){
    $base=__DIR__.'/../'; $env=[];
    foreach([$base.'.env',$base.'.env.prod',$base.'.env.prod.example',$base.'.env.example'] as $p){
        $env = parseEnvFile($p) + $env;
    }
    // 优先 ThinkPHP 的 database.*，其次 DB_*
    $host = $env['database.hostname'] ?? ($env['DB_HOST'] ?? '127.0.0.1');
    $name = $env['database.database'] ?? ($env['DB_NAME'] ?? 'beifenxianshang');
    $user = $env['database.username'] ?? ($env['DB_USER'] ?? 'beifenxianshang');
    $pass = $env['database.password'] ?? ($env['DB_PASS'] ?? 'beifenxianshang');
    $port = $env['database.hostport'] ?? ($env['DB_PORT'] ?? '3306');
    $charset = $env['database.charset'] ?? ($env['DB_CHARSET'] ?? 'utf8');
    $prefix = $env['database.prefix'] ?? ($env['DB_PREFIX'] ?? 'fa_');
    return compact('host','name','user','pass','port','charset','prefix');
}

function pdoConnect($cfg){
    $dsn="mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['name']};charset={$cfg['charset']}";
    return new PDO($dsn,$cfg['user'],$cfg['pass'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
}

function getRuleIdsByNames(PDO $pdo,$prefix,$names){
    $inPlace = implode(',', array_fill(0, count($names), '?'));
    $stmt = $pdo->prepare("SELECT id,name FROM `{$prefix}auth_rule` WHERE name IN ($inPlace)");
    $stmt->execute($names);
    $map=[]; foreach($stmt->fetchAll() as $r){ $map[$r['name']]=(int)$r['id']; }
    return $map;
}

function getChildrenRuleIds(PDO $pdo,$prefix,$pid){
    $stmt=$pdo->prepare("SELECT id,name FROM `{$prefix}auth_rule` WHERE pid=?");
    $stmt->execute([$pid]);
    $ids=[]; foreach($stmt->fetchAll() as $r){ $ids[]=(int)$r['id']; }
    return $ids;
}

function updateGroupRules(PDO $pdo,$prefix,$gid,$newIds){
    $stmt=$pdo->prepare("SELECT rules FROM `{$prefix}auth_group` WHERE id=? LIMIT 1");
    $stmt->execute([$gid]); $row=$stmt->fetch(); if(!$row) return false;
    $rules=trim((string)$row['rules']); if($rules==='*'){ return 'star'; }
    $old = array_filter(array_map('intval', array_filter(explode(',', $rules))));
    $merged = array_values(array_unique(array_merge($old,$newIds)));
    sort($merged);
    $newStr = implode(',', $merged);
    $upd=$pdo->prepare("UPDATE `{$prefix}auth_group` SET rules=? WHERE id=?");
    $upd->execute([$newStr,$gid]);
    return $newStr;
}

try{
    $cfg=getDbConfig(); $pdo=pdoConnect($cfg); $prefix=$cfg['prefix'];
    echo "连接库: {$cfg['name']} (prefix={$prefix})".PHP_EOL;

    // 关键菜单名（包含结算与分润）
    $controllerNames=['finance','withdraw','financeledger','settlement','profitrecord'];
    $map=getRuleIdsByNames($pdo,$prefix,$controllerNames);
    // 如果父级 finance 不存在，直接失败提示
    if(!isset($map['finance'])){ throw new RuntimeException('未找到 finance 父菜单，请先执行 organize_finance_menus.php'); }

    $needIds=[];
    foreach(['finance','withdraw','financeledger','settlement','profitrecord'] as $n){ if(isset($map[$n])) $needIds[]=$map[$n]; }
    // 子节点：withdraw 与 financelogger/financeledger 的CRUD
    if(isset($map['withdraw'])){ $needIds = array_merge($needIds, getChildrenRuleIds($pdo,$prefix,$map['withdraw'])); }
    if(isset($map['financeledger'])){ $needIds = array_merge($needIds, getChildrenRuleIds($pdo,$prefix,$map['financeledger'])); }
    if(isset($map['settlement'])){ $needIds = array_merge($needIds, getChildrenRuleIds($pdo,$prefix,$map['settlement'])); }
    if(isset($map['profitrecord'])){ $needIds = array_merge($needIds, getChildrenRuleIds($pdo,$prefix,$map['profitrecord'])); }

    $needIds = array_values(array_unique(array_map('intval',$needIds)));
    sort($needIds);
    echo '需要追加的规则ID: '.implode(',',$needIds).PHP_EOL;

    // 选取非星号分组
    $groups=$pdo->query("SELECT id,name,rules,status FROM `{$prefix}auth_group` WHERE status='normal'")->fetchAll();
    foreach($groups as $g){
        $gid=(int)$g['id']; $name=$g['name']; $cur=trim((string)$g['rules']);
        $res=updateGroupRules($pdo,$prefix,$gid,$needIds);
        if($res==='star'){
            echo "跳过分组[{$gid} {$name}]，rules='*'".PHP_EOL; continue;
        }
        echo "更新分组[{$gid} {$name}] rules: {$cur} -> {$res}".PHP_EOL;
    }
    echo "完成。请执行: php think clear 然后刷新后台。".PHP_EOL;
}catch(Throwable $e){
    fwrite(STDERR,'Error: '.$e->getMessage().PHP_EOL); exit(1);
}