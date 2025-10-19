<?php
require dirname(__DIR__) . '/../thinkphp/base.php';
$dbConfigFile = dirname(__DIR__) . '/../application/database.php';
$dbConfig = include $dbConfigFile;
\think\Db::setConfig($dbConfig);

function getParam($key, $default=null){
  $val = $default;
  if (isset($_GET[$key])) { $val = $_GET[$key]; }
  foreach ($GLOBALS['argv'] ?? [] as $arg) {
    if (strpos($arg, "--{$key}=") === 0) { $val = substr($arg, strlen($key)+3); }
    elseif (strpos($arg, "{$key}=") === 0) { $val = substr($arg, strlen($key)+1); }
  }
  return $val;
}

$cfg = \think\Config::get();
if (isset($cfg['database'])) {
  if (getParam('dbname')) $cfg['database']['database']=getParam('dbname');
  if (getParam('dbuser')) $cfg['database']['username']=getParam('dbuser');
  if (getParam('dbpass')) $cfg['database']['password']=getParam('dbpass');
  if (getParam('dbhost')) $cfg['database']['hostname']=getParam('dbhost');
  if (getParam('dbport')) $cfg['database']['hostport']=(int)getParam('dbport');
  if (empty($cfg['database']['prefix'])) $cfg['database']['prefix']='fa_';
  \think\Db::setConfig($cfg['database']);
}

$defaultId = (int)getParam('default_config_id',26);
$targetId = (int)getParam('target_config_id',41);

$def = \think\Db::name('profit_config')->where('id',$defaultId)->field('id,status,config_data')->find();
$tar = \think\Db::name('profit_config')->where('id',$targetId)->field('id,status,config_data')->find();
$devCnt = \think\Db::name('device')->where('config_id',$targetId)->count();
$merchantCnt = 0; $supplierCnt = -1;
if ($tar && !empty($tar['config_data'])){
  $cfgData = json_decode($tar['config_data'], true);
  if (isset($cfgData['prizes']['merchant']['data'])) $merchantCnt = count($cfgData['prizes']['merchant']['data']);
  if (isset($cfgData['prizes']['supplier']['data'])) $supplierCnt = count($cfgData['prizes']['supplier']['data']);
}

header('Content-Type: text/plain; charset=utf-8');
echo "[DB VERIFY] db=".$cfg['database']['database']."\n";
echo "[DEFAULT CONFIG] id={$defaultId} status=".($def['status']??'null')."\n";
echo "[TARGET CONFIG] id={$targetId} status=".($tar['status']??'null')." merchant_count={$merchantCnt} supplier_count={$supplierCnt}\n";
echo "[DEVICES] bound_to_target={$devCnt}\n";