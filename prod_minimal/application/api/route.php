<?php

use think\Route;

// 微信相关
Route::post('wechat/login', 'wechat/login');
Route::get('wechat/userinfo', 'wechat/userinfo');

// 小程序码生成（移除重复定义，使用下面的正确配置）

// 微信支付
Route::post('pay/create', 'pay/create');        // 创建支付订单
Route::post('pay/query', 'pay/query');          // 查询支付状态
Route::post('pay/notify', 'pay/notify');        // 微信支付回调（无需token）

// 调试辅助接口（仅在调试模式启用）
if (function_exists('config') && config('app_debug') === true) {
    Route::get('debug/profits', 'debug/profits');
    Route::get('debug/orders', 'debug/orders');
    Route::post('debug/createorder', 'debug/createorder');
    Route::get('debug/ordercolumns', 'debug/ordercolumns');
}

// 小程序二维码相关路由
Route::post('qrcode/generate', 'Qrcode/generate');
Route::get('qrcode/getDeviceQr', 'Qrcode/getDeviceQr');

// 小程序码生成（测试，仅在调试模式启用）
if (function_exists('config') && config('app_debug') === true) {
    Route::get('minicode/test', 'MiniQrcode/test');
}
Route::post('minicode/generate', 'MiniQrcode/generate');

// 测试路由
Route::get('test/simple', function() {
    return json(['code' => 1, 'msg' => '简单测试路由工作正常', 'data' => []]);
});

// 微信绑定选择器直达API（免登录，避免 admin 干扰）
Route::get('qrbind/list', 'api/QrBind/listWechatUsers');
Route::post('qrbind/bind', 'api/QrBind/bindByAdminId');
Route::post('qrbind/unbind', 'api/QrBind/unbindByAdminId');

// 代理相关API路由 - 直接路由配置
Route::post('setAgent', 'Agent/setAgent');
Route::get('getAgentInfo', 'Agent/getAgentInfo');
Route::post('verifyOrder', 'Agent/verifyOrder');
Route::get('getVerificationRecords', 'Agent/getVerificationRecords');

// 管理员相关API路由
Route::post('admin/bindwechat', 'Agent/bindwechat');

// 代理相关API路由 - 兼容性路由（支持agent前缀）
Route::post('agent/setAgent', 'Agent/setAgent');
Route::get('agent/getAgentInfo', 'Agent/getAgentInfo');
Route::post('agent/verifyOrder', 'Agent/verifyOrder');
Route::get('agent/getVerificationRecords', 'Agent/getVerificationRecords');

// 历史入口兼容：将 /index.php/api/orders/verify 映射到Orders控制器的薄代理方法
Route::post('orders/verify', 'Orders/verify');

// 设备相关API路由
Route::group('device', function () {
    // 设备注册
    Route::post('register', 'device/register');
    
    // 获取设备信息
    Route::get('info/:device_id', 'device/info');
    
    // 设备列表
    Route::get('list', 'api/device/lists');
    
    // 启动游戏
    Route::post('start_game', 'api/device/start_game');
    
    // 设备初始化
    Route::get('init', 'Device/init');
    
    // 设备心跳
    Route::post('heartbeat', 'Device/heartbeat');
    
    // 获取设备分润配置
    Route::get('profitconfig', 'Device/profitconfig');
    
    // 获取设备分润配置详情
    Route::get('profitconfigdetail', 'Device/profitconfigdetail');
    
    // 获取设备当前配置
    Route::get('currentConfig', 'Device/currentConfig');
    
    // 获取设备分润奖品
    Route::get('profitprizes', 'Device/profitprizes');
    
    // 智能抽奖
    Route::post('smartLottery', 'Device/smartLottery');
    
    // 轮盘抽奖
    Route::post('roundLottery', 'Device/roundLottery');
    
    // 随机抽奖
    Route::post('randomLottery', 'Device/randomLottery');

    // 获取设备分享内容（朋友圈/好友分享文案与媒体）
    // 显式路由映射，修复 /api/device/shareContent 404
    Route::get('shareContent', 'Device/shareContent');
    Route::get('sharecontent', 'Device/shareContent'); // 兼容小写
    Route::get('share_content', 'Device/shareContent'); // 兼容下划线
    Route::get('ShareContent', 'Device/shareContent'); // 兼容首字母大写
});

// 提现记录API路由
Route::group('withdraw', function () {
    // 获取提现记录列表
    Route::get('records', 'Withdraw/records');
    
    // 获取待确认的提现记录
    Route::get('pending', 'Withdraw/pending');
    
    // 更新提现记录状态
Route::post('updateStatus', 'Withdraw/updateStatus');
});

// 商户转账相关（按配置开关启用）
Route::get('transfer/health', 'transferhealth/status');   // 自检转账环境
if (function_exists('config') && (config('pay.test_mode') === true || config('app_debug') === true)) {
    Route::post('transfer/create', 'transfertest/create');    // 创建测试转账（需开启pay.test_mode）
    Route::post('transfer/query', 'transfertest/query');      // 查询测试转账（需开启pay.test_mode）
}

// 抽奖相关API路由
Route::post('lottery/scan', 'Lottery/scan');              // 扫码核销：解析核销码并返回订单信息
Route::get('lottery/result', 'Lottery/result');           // 获取抽奖结果
Route::get('lottery/records', 'Lottery/records');         // 获取抽奖记录列表
Route::get('lottery/stats', 'Lottery/stats');             // 获取抽奖统计信息
Route::get('lottery/recent', 'Lottery/recent');           // 获取最近抽奖记录
Route::post('lottery/deviceConfirm', 'Lottery/deviceConfirm'); // 设备启动确认后再开奖（避免提前开奖）

// 二维码生成相关
Route::post('qrcode/generate', 'Qrcode/generate');        // 通用二维码生成
Route::get('qrcode/verify', 'Qrcode/verify');             // 核销码二维码生成

// 支付调试相关（仅在测试模式或调试模式启用）
if (function_exists('config') && (config('pay.test_mode') === true || config('app_debug') === true)) {
    Route::post('pay/mockNotify', 'Pay/mockNotify');          // 模拟微信支付通知，置订单为已支付并触发后续逻辑
}

// 奖品相关API路由
Route::get('prizeapi/list', 'Prizeapi/list');             // 获取奖品列表
Route::get('prizeapi/list_fenrun', 'Prizeapi/list_fenrun'); // 获取分润配置奖品列表
Route::get('prizeapi/detail', 'Prizeapi/detail');         // 获取奖品详情
Route::get('prizeapi/random', 'Prizeapi/random');         // 随机获取奖品
Route::get('prizeapi/stats', 'Prizeapi/stats');           // 获取奖品统计

// 奖品供应商相关API路由
Route::get('jiangpin/getJiangpinList', 'Jiangpin/getJiangpinList'); // 获取供应商奖品列表

// 注意：TP5 版本路由不支持 group()->middleware 写法，此处保持控制器内 Token 校验
// Pay::create 与 Pay::query 已在方法内自行校验 token，无需在路由层挂载中间件
