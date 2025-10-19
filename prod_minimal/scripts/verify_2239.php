<?php
// 快速验证 202510042239 结构与配置绑定状态
// 用法（CLI）：php scripts/verify_2239.php dbname=202510042239 dbuser=202510042239 dbpass=202510042239 dbhost=127.0.0.1 dbport=3306 default_config_id=26 target_config_id=41

function parseArgs($argv){
    $args=[]; foreach($argv as $i=>$a){ if($i===0) continue; $p=strpos($a,'='); if($p!==false){ $k=substr($a,0,$p); $v=substr($a,$p+1); $args[$k]=$v; } }
    return $args;
}

function connect($cfg){
    $host=$cfg['dbhost']??'127.0.0.1'; $port=$cfg['dbport']??'3306'; $db=$cfg['dbname']??'202510042239'; $user=$cfg['dbuser']??$db; $pass=$cfg['dbpass']??$db; $charset='utf8mb4';
    $dsn="mysql:host=$host;port=$port;dbname=$db;charset=$charset";
    $pdo=new PDO($dsn,$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    return $pdo;
}

function countPrizesFromConfigData($json){
    $merchant=0; $supplier=0; if(!$json) return [0,0];
    $obj=json_decode($json,true); if(!$obj) return [0,0];
    $p=$obj['prizes']??null; if(!$p) return [0,0];
    foreach(['merchant','supplier'] as $k){ if(isset($p[$k]['data']) && is_array($p[$k]['data'])){ ${$k}=count($p[$k]['data']); } }
    return [$merchant,$supplier];
}

try{
    $args=parseArgs($argv); $pdo=connect($args);
    $defaultId=isset($args['default_config_id'])?intval($args['default_config_id']):26;
    $targetIdArg=isset($args['target_config_id'])?intval($args['target_config_id']):null;

    $row=$pdo->query("SELECT id,status,config_data FROM fa_profit_config WHERE id=$defaultId")->fetch();
    $defStatus=$row?intval($row['status']):null; list($defMer,$defSup)=countPrizesFromConfigData($row['config_data'] ?? null);
    $boundDefault=intval($pdo->query("SELECT COUNT(*) AS c FROM fa_device WHERE config_id=$defaultId")->fetch()['c']);

    if($targetIdArg){
        $trow=$pdo->query("SELECT id,status,config_data FROM fa_profit_config WHERE id=$targetIdArg")->fetch();
        $targetId=$trow?intval($trow['id']):null; $targetStatus=$trow?intval($trow['status']):null;
        list($targetMer,$targetSup)=countPrizesFromConfigData($trow['config_data'] ?? null);
        $boundTarget=$targetId?intval($pdo->query("SELECT COUNT(*) AS c FROM fa_device WHERE config_id=$targetId")->fetch()['c']):0;
    } else {
        $trow=$pdo->query("SELECT id,status,config_data FROM fa_profit_config WHERE id<>$defaultId ORDER BY status DESC, id DESC LIMIT 1")->fetch();
        $targetId=$trow?intval($trow['id']):null; $targetStatus=$trow?intval($trow['status']):null;
        list($targetMer,$targetSup)=countPrizesFromConfigData($trow['config_data'] ?? null);
        $boundTarget=$targetId?intval($pdo->query("SELECT COUNT(*) AS c FROM fa_device WHERE config_id=$targetId")->fetch()['c']):0;
    }

    echo "DB=".($args['dbname']??'202510042239')."\n";
    echo "default_config_id=$defaultId status=".($defStatus===null?'N/A':$defStatus)." merchant=".$defMer." supplier=".$defSup." devices_bound_to_default=".$boundDefault."\n";
    echo "target_config_id=".($targetId??'N/A')." status=".($targetStatus===null?'N/A':$targetStatus)." merchant=".$targetMer." supplier=".$targetSup." devices_bound_to_target=".$boundTarget."\n";
}catch(Exception $e){
    fwrite(STDERR, "Error: ".$e->getMessage()."\n"); exit(1);
}