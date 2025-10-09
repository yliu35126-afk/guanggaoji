<?php

// 安全地补齐 Prize 控制器的自定义动作到 fa_auth_rule
// 仅插入缺失节点，不修改、删除任何已有节点，不赋予任何角色权限

use think\Db;

// 初始化 ThinkPHP 环境
define('APP_PATH', dirname(__DIR__) . '/application/');
require dirname(__DIR__) . '/thinkphp/base.php';
\think\App::initCommon();

function out($msg)
{
    echo date('[Y-m-d H:i:s] ') . $msg . "\n";
}

// 查找 Prize 控制器父节点
$prizeNode = Db::name('auth_rule')->where(['name' => 'prize'])->find();
if (!$prizeNode) {
    out('未找到 prize 控制器父节点，脚本安全退出（不做任何更改）');
    return;
}

$pid = (int)$prizeNode['id'];

// 独有动作映射：key 为动作名，value 为中文标题（供树形展示）
$actions = [
    'selectpage' => '选择页',
    'supplier_usage' => '供应商商品用量',
    'getSupplierProductUsage' => '获取供应商商品用量',
    'filterByPriceRange' => '按价格区间筛选',
    'getPricePoolConfigs' => '获取价格池配置',
    'batchUpdatePricePool' => '批量更新价格池',
    'batchAssignPool' => '批量分配价格池',
    'previewPricePool' => '预览价格池',
    'getPriceRangeCategories' => '获取价格区间分类',
    'getPriceRangeStats' => '获取价格区间统计',
    'getProfitConfigAssociation' => '获取利润配置关联',
    'batchUpdateProfitAssociation' => '批量更新利润关联',
    'getProfitAssociation' => '获取利润关联',
    'updateProfitAssociation' => '更新利润关联',
    'getBatchProfitManageData' => '获取批量利润管理数据',
    'batchProfitManage' => '批量利润管理',
    'useSupplierProduct' => '使用供应商商品',
    'getProfitConfigs' => '获取利润配置',
    'batchAddToMyProducts' => '批量加入我的商品',
    // 常见扩展动作（继承 Backend 通常有 UI 按钮），同样作为节点补齐
    'recyclebin' => '回收站',
    'restore' => '还原',
    'destroy' => '真实删除',
];

$added = 0;
$skipped = 0;
foreach ($actions as $action => $title) {
    $name = 'prize/' . $action;
    $exists = Db::name('auth_rule')->where(['name' => $name])->find();
    if ($exists) {
        $skipped++;
        continue;
    }
    Db::name('auth_rule')->insert([
        'pid'       => $pid,
        'name'      => $name,
        'title'     => $title,
        'icon'      => '',
        'condition' => '',
        'ismenu'    => 0,
        'status'    => 'normal',
        'type'      => 'file',
        'weigh'     => 0,
    ]);
    $added++;
}

out("Prize 自定义动作补齐完成：新增 {$added}，跳过 {$skipped}");