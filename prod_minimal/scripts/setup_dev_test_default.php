<?php
// /scripts/setup_dev_test_default.php
// 校准并修复系统预览设备 DEV_TEST_DEFAULT 及默认奖池配置（PDO直连版，带自适应列修复）

function parseEnvFile($path){
    if(!file_exists($path)){return [];} $res=[];
    foreach(file($path) as $line){
        $line=trim($line); if($line===''||$line[0]==='#'){continue;}
        $parts=explode('=', $line, 2); if(count($parts)<2){continue;}
        $key=trim($parts[0]); $val=trim($parts[1]);
        $res[$key]=$val;
    }
    return $res;
}

function getDbConfig(){
    $base=__DIR__.'/../'; $env=[];
    foreach([$base.'.env',$base.'.env.prod',$base.'.env.prod.example',$base.'.env.example'] as $p){
        $env = parseEnvFile($p) + $env;
    }
    $host = $env['database.hostname'] ?? ($env['DB_HOST'] ?? '127.0.0.1');
    $name = $env['database.database'] ?? ($env['DB_NAME'] ?? 'beifenxianshang');
    $user = $env['database.username'] ?? ($env['DB_USER'] ?? 'beifenxianshang');
    $pass = $env['database.password'] ?? ($env['DB_PASS'] ?? 'beifenxianshang');
    $port = $env['database.hostport'] ?? ($env['DB_PORT'] ?? '3306');
    $charset = $env['database.charset'] ?? ($env['DB_CHARSET'] ?? 'utf8mb4');
    $prefix = $env['database.prefix'] ?? ($env['DB_PREFIX'] ?? 'fa_');
    return compact('host','name','user','pass','port','charset','prefix');
}

function connect(PDO &$pdo=null){
    $cfg=getDbConfig();
    $dsn="mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['name']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    return $cfg;
}

function logInfo($msg){ echo $msg."\n"; }

try{
    $cfg=connect($pdo);
    $dbName=$cfg['name'];
    $prefix=$cfg['prefix'] ?? 'fa_';
    $tDevice = $prefix.'device';
    $tPrize = $prefix.'prize';

    // 1) 创建或更新系统设备 DEV_TEST_DEFAULT（兼容 status 为整型）
    $sql1 = "INSERT INTO `$tDevice` (device_id, config_id, shiti_shangjia_id, jiangpin_gongyingshang_id, jiangpin_gongyingshang_ids, status)
             VALUES ('DEV_TEST_DEFAULT', 26, 0, 1, '[1]', 1)
             ON DUPLICATE KEY UPDATE
               config_id = VALUES(config_id),
               shiti_shangjia_id = VALUES(shiti_shangjia_id),
               jiangpin_gongyingshang_id = VALUES(jiangpin_gongyingshang_id),
               jiangpin_gongyingshang_ids = VALUES(jiangpin_gongyingshang_ids),
               status = VALUES(status)";
    $pdo->exec($sql1);
    logInfo('✅ 系统设备 DEV_TEST_DEFAULT 已校验或修复');

    // 显示设备记录
    $stmt = $pdo->prepare("SELECT device_id, config_id, shiti_shangjia_id, jiangpin_gongyingshang_id, jiangpin_gongyingshang_ids, status FROM `$tDevice` WHERE device_id='DEV_TEST_DEFAULT' LIMIT 1");
    $stmt->execute(); $dev=$stmt->fetch();
    if($dev){ logInfo('设备记录: '.json_encode($dev, JSON_UNESCAPED_UNICODE)); }

    // 2) 检查并修复 prize 表必要列
    $needCols = [
        ['name'=>'config_id', 'ddl'=>"ALTER TABLE `$tPrize` ADD COLUMN `config_id` INT(11) DEFAULT 26 COMMENT '奖池配置ID'"],
        ['name'=>'supplier_id', 'ddl'=>"ALTER TABLE `$tPrize` ADD COLUMN `supplier_id` INT(11) DEFAULT 1 COMMENT '供应商ID'"],
        ['name'=>'activity_price', 'ddl'=>"ALTER TABLE `$tPrize` ADD COLUMN `activity_price` DECIMAL(10,2) DEFAULT 0.01 COMMENT '活动价(演示价)'"],
    ];
    foreach($needCols as $col){
        $colName=$col['name'];
        $stmt=$pdo->prepare("SELECT COUNT(*) AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME=?");
        $stmt->execute([$dbName, $tPrize, $colName]);
        $exists = (int)$stmt->fetch()['c']>0;
        if(!$exists){
            $pdo->exec($col['ddl']);
            logInfo("🛠 已为 $tPrize 添加列: $colName");
        }
    }

    // 3) 奖品归属修复
    $affectedA = $pdo->exec("UPDATE `$tPrize` SET config_id=26, supplier_id=1, activity_price='0.01' WHERE (config_id IS NULL OR config_id=0)");
    logInfo('✅ 修复空/0 奖品归属到 26，受影响行数: '.intval($affectedA));

    $affectedB = $pdo->exec("UPDATE `$tPrize` SET supplier_id=1, activity_price='0.01' WHERE config_id=26");
    logInfo('✅ 统一设置默认奖池(26)奖品 supplier_id/activity_price，受影响行数: '.intval($affectedB));

    $count26 = (int)$pdo->query("SELECT COUNT(*) AS c FROM `$tPrize` WHERE config_id=26")->fetch()['c'];
    logInfo('📊 当前默认奖池(26)奖品数量: '.$count26);

    logInfo('🎉 完成：系统设备与奖池修复已执行');
    exit(0);
} catch(Throwable $e){
    logInfo('❌ 执行失败: '.$e->getMessage());
    exit(1);
}