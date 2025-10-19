<?php
// 线上数据库清理工具：移除默认残留、重绑设备到目标配置、规范化奖品为商家单源
// 用法（HTTP）：/tools/cleanup_config.php?dbname=202510042239&default_config_id=26&target_config_id=auto&rebind_devices=1&commit=1
// 可选覆盖：&dbuser=202510042239&dbpass=******&dbhost=127.0.0.1&dbport=3306
// 用法（CLI）：php public/tools/cleanup_config.php --dbname=202510042239 --default_config_id=26 --target_config_id=auto --rebind_devices=1 --commit=1 --dbuser=202510042239 --dbpass=****** --dbhost=127.0.0.1 --dbport=3306

require dirname(__DIR__) . '/../thinkphp/base.php';
$dbConfigFile = dirname(__DIR__) . '/../application/database.php';
if (!file_exists($dbConfigFile)) { echo "[ERROR] database.php not found: {$dbConfigFile}\n"; exit(1);} 
$dbConfig = include $dbConfigFile;
\think\Db::setConfig($dbConfig);

function getParam($key, $default=null){
    $val = $default;
    if (isset($_GET[$key])) { $val = $_GET[$key]; }
    foreach ($GLOBALS['argv'] ?? [] as $arg) {
        if (strpos($arg, "--{$key}=") === 0) { $val = substr($arg, strlen($key)+3); }
    }
    return $val;
}

$dbname = getParam('dbname');
$dbuser = getParam('dbuser');
$dbpass = getParam('dbpass');
$dbhost = getParam('dbhost');
$dbport = getParam('dbport');
$defaultConfigId = (int)getParam('default_config_id', 26);
$targetConfigIdRaw = getParam('target_config_id', 'auto');
$rebindDevices = (int)getParam('rebind_devices', 1);
$commit = (int)getParam('commit', 0);

$cfg = \think\Config::get();
if (isset($cfg['database'])) {
    if ($dbname) { $cfg['database']['database'] = $dbname; }
    if ($dbuser) { $cfg['database']['username'] = $dbuser; }
    if ($dbpass) { $cfg['database']['password'] = $dbpass; }
    if ($dbhost) { $cfg['database']['hostname'] = $dbhost; }
    if ($dbport) { $cfg['database']['hostport'] = (int)$dbport; }
    if (empty($cfg['database']['prefix'])) { $cfg['database']['prefix'] = 'fa_'; }
    \think\Db::setConfig($cfg['database']);
}

function out($msg){
    if (PHP_SAPI === 'cli') { echo $msg."\n"; } else { echo nl2br($msg."\n"); }
}

try {
    $deviceCount = \think\Db::name('device')->count();
    $configCount = \think\Db::name('profit_config')->count();
    out("[INFO] 当前库设备数={$deviceCount}, 分润配置数={$configCount}, 默认配置ID={$defaultConfigId}");

    // 计算目标配置ID
    $targetConfigId = null;
    if ($targetConfigIdRaw === 'auto') {
        $rows = \think\Db::name('device')
            ->field('config_id, COUNT(*) AS cnt')
            ->where('config_id', 'NEQ', $defaultConfigId)
            ->group('config_id')
            ->order('cnt DESC')
            ->select();
        if ($rows) { $targetConfigId = (int)$rows[0]['config_id']; }
        if (!$targetConfigId) {
            $cand = \think\Db::name('profit_config')
                ->where('id', 'NEQ', $defaultConfigId)
                ->where('status', 1)
                ->order('id DESC')
                ->find();
            if ($cand) { $targetConfigId = (int)$cand['id']; }
        }
        if (!$targetConfigId) {
            $cand2 = \think\Db::name('prize')
                ->field('profit_config_id, COUNT(*) AS cnt')
                ->where('profit_config_id', 'NEQ', $defaultConfigId)
                ->group('profit_config_id')
                ->order('cnt DESC')
                ->find();
            if ($cand2) { $targetConfigId = (int)$cand2['profit_config_id']; }
        }
        if (!$targetConfigId) {
            $any = \think\Db::name('profit_config')
                ->where('id', 'NEQ', $defaultConfigId)
                ->order('id DESC')
                ->find();
            if ($any) { $targetConfigId = (int)$any['id']; }
        }
    } else {
        $targetConfigId = (int)$targetConfigIdRaw;
    }
    if (!$targetConfigId) {
        out("[ERROR] 无法确定 target_config_id（请传入具体ID或确保存在非默认配置）");
        exit(1);
    }
    out("[INFO] 目标配置ID={$targetConfigId}");

    $devicesUsingDefault = \think\Db::name('device')->where('config_id', $defaultConfigId)->field('device_id, config_id')->select();
    out("[INFO] 使用默认配置的设备数=" . count($devicesUsingDefault));
    if (!empty($devicesUsingDefault)) {
        $sample = array_slice($devicesUsingDefault, 0, 5);
        out("[SAMPLE] 默认配置设备示例：" . json_encode($sample, JSON_UNESCAPED_UNICODE));
    }

    // 构造目标配置的商家奖池
    $merchantPrizeRows = \think\Db::name('prize')
        ->where('profit_config_id', $targetConfigId)
        ->where('status', 1)
        ->field('id, prize_name, prize_image, original_price, activity_price, supplier_user_id, merchant_user_id, merchant_id, supplier_id')
        ->select();
    $merchantData = [];
    $pos = 1;
    foreach ($merchantPrizeRows as $p) {
        $isMerchantSide = false;
        if (array_key_exists('merchant_id', $p) || array_key_exists('merchant_user_id', $p)) {
            $isMerchantSide = ((int)($p['merchant_id'] ?? 0) > 0) || ((int)($p['merchant_user_id'] ?? 0) > 0);
        } else {
            $isMerchantSide = true; // 旧库兼容
        }
        if (!$isMerchantSide) { continue; }
        $merchantData[] = [
            'id' => (int)$p['id'],
            'name' => (string)($p['prize_name'] ?? ''),
            'image' => (string)($p['prize_image'] ?? ''),
            'original_price' => (float)($p['original_price'] ?? 0),
            'activity_price' => (float)($p['activity_price'] ?? 0),
            'position' => $pos++,
            'probability' => 10.0,
            'weight' => 1,
            'round_quota' => 0,
            'added_time' => time()
        ];
    }
    // 若目标配置奖池为空，则回退使用默认配置的奖品作为商家单源
    if (count($merchantData) === 0) {
        $fallbackRows = \think\Db::name('prize')
            ->where('profit_config_id', $defaultConfigId)
            ->where('status', 1)
            ->field('id, prize_name, prize_image, original_price, activity_price, supplier_user_id, merchant_user_id, merchant_id, supplier_id')
            ->select();
        $pos = 1;
        foreach ($fallbackRows as $p) {
            $isMerchantSide = false;
            if (array_key_exists('merchant_id', $p) || array_key_exists('merchant_user_id', $p)) {
                $isMerchantSide = ((int)($p['merchant_id'] ?? 0) > 0) || ((int)($p['merchant_user_id'] ?? 0) > 0);
            } else { $isMerchantSide = true; }
            if (!$isMerchantSide) { continue; }
            $merchantData[] = [
                'id' => (int)$p['id'],
                'name' => (string)($p['prize_name'] ?? ''),
                'image' => (string)($p['prize_image'] ?? ''),
                'original_price' => (float)($p['original_price'] ?? 0),
                'activity_price' => (float)($p['activity_price'] ?? 0),
                'position' => $pos++,
                'probability' => 10.0,
                'weight' => 1,
                'round_quota' => 0,
                'added_time' => time()
            ];
        }
        out("[INFO] 目标配置无奖池，已回退使用默认配置的奖品，数量=" . count($merchantData));
    }

    $targetConfig = \think\Db::name('profit_config')->where('id', $targetConfigId)->field('id, config_name, lottery_amount, config_data')->find();
    if (!$targetConfig) { out("[ERROR] 目标配置不存在：{$targetConfigId}"); exit(1);} 
    $cfgData = [];
    if (!empty($targetConfig['config_data'])) { $tmp = json_decode($targetConfig['config_data'], true); if (is_array($tmp)) { $cfgData = $tmp; } }
    if (!isset($cfgData['prizes'])) { $cfgData['prizes'] = []; }
    $cfgData['prizes']['supplier'] = ['type' => 'supplier', 'data' => []];
    $cfgData['prizes']['merchant'] = ['type' => 'merchant', 'data' => $merchantData, 'updated_time' => time()];

    $defaultConfig = \think\Db::name('profit_config')->where('id', $defaultConfigId)->field('id, config_name, lottery_amount, config_data, status')->find();
    $defaultCfgNew = null;
    if ($defaultConfig) {
        $defaultCfgNew = [
            'prizes' => [
                'supplier' => ['type' => 'supplier', 'data' => []],
                'merchant' => ['type' => 'merchant', 'data' => []]
            ],
            'isDefault' => false,
        ];
    }

    out("[PREVIEW] 即将写入目标配置({$targetConfigId}) merchant.data 数量=" . count($cfgData['prizes']['merchant']['data']));
    out("[PREVIEW] 将清空 supplier.data，禁用默认配置({$defaultConfigId})并清空其奖池");

    if (!$commit) {
        out("[DRY-RUN] 预览模式，未对数据库进行修改。传入 commit=1 执行提交。");
        exit(0);
    }

    \think\Db::name('profit_config')->where('id', $targetConfigId)->update([
        'config_data' => json_encode($cfgData, JSON_UNESCAPED_UNICODE),
        'updatetime' => time()
    ]);
    out("[DONE] 已更新目标配置({$targetConfigId})为商家单源");

    if ($defaultConfig) {
        \think\Db::name('profit_config')->where('id', $defaultConfigId)->update([
            'status' => 0,
            'config_data' => json_encode($defaultCfgNew, JSON_UNESCAPED_UNICODE),
            'updatetime' => time()
        ]);
        out("[DONE] 已禁用并清空默认配置({$defaultConfigId})");
    }

    if ($rebindDevices) {
        $affected = \think\Db::name('device')->where('config_id', $defaultConfigId)->update(['config_id' => $targetConfigId, 'updatetime' => time()]);
        out("[DONE] 已将 {$affected} 台设备从默认配置({$defaultConfigId})重绑到目标配置({$targetConfigId})");
    }

    $disabled = \think\Db::name('prize')->where('profit_config_id', $defaultConfigId)->where('status', 1)->update(['status' => 0, 'updatetime' => time()]);
    out("[DONE] 已禁用默认配置奖池下启用中的奖品数量={$disabled}");

    out("[SUCCESS] 全部提交完成。建议随后运行 /tools/post_align_checks.php 做核对。");

} catch (\Exception $e) {
    out('[ERROR] 清理失败：' . $e->getMessage());
    exit(1);
}