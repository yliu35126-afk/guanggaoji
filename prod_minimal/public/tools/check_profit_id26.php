<?php
// 校验脚本：查询并输出 profit_config 中 ID=26 的记录
define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Config;
use think\Db;

header('Content-Type: text/plain; charset=utf-8');
try { Config::load(APP_PATH . 'config.php'); } catch (\Throwable $e) {}
// 关键：确保数据库配置加载到 "database" 分组
try { Config::load(APP_PATH . 'database.php', 'database'); } catch (\Throwable $e) {}
try { \think\Db::setConfig(Config::get('database')); } catch (\Throwable $e) {}

try {
    $row = Db::name('profit_config')->where('id', 26)->find();
    if ($row) {
        echo "存在 ID=26\n";
        echo "config_name: " . ($row['config_name'] ?? '') . "\n";
        echo "lottery_amount: " . ($row['lottery_amount'] ?? '') . "\n";
        echo "status: " . ($row['status'] ?? '') . "\n";
        echo "updatetime: " . ($row['updatetime'] ?? '') . "\n";
    } else {
        echo "不存在 ID=26\n";
    }
} catch (\Throwable $e) {
    echo '查询异常：' . $e->getMessage();
}