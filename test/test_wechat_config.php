<?php
/**
 * 微信小程序配置测试脚本
 * 验证AppID和AppSecret是否正确配置
 */

// 设置环境
define('APP_PATH', dirname(__DIR__) . '/application/');
define('ROOT_PATH', dirname(__DIR__) . '/');

// 引入ThinkPHP框架
require_once ROOT_PATH . 'thinkphp/start.php';

use think\Config;
use think\Env;

echo "=== 微信小程序配置测试 ===\n";
echo "时间: " . date('Y-m-d H:i:s') . "\n\n";

try {
    // 测试环境变量读取
    echo "环境变量配置:\n";
    echo "- wechat.miniprogram_appid: " . Env::get('wechat.miniprogram_appid', '未配置') . "\n";
    echo "- wechat.miniprogram_secret: " . Env::get('wechat.miniprogram_secret', '未配置') . "\n\n";

    // 测试微信配置读取
    $wechatConfig = Config::get('wechat');
    echo "微信配置读取:\n";
    echo "- AppID: " . ($wechatConfig['miniprogram']['appid'] ?? '未配置') . "\n";
    echo "- Secret: " . ($wechatConfig['miniprogram']['secret'] ?? '未配置') . "\n\n";

    // 验证AppID格式
    $appid = $wechatConfig['miniprogram']['appid'] ?? '';
    $secret = $wechatConfig['miniprogram']['secret'] ?? '';
    
    echo "配置验证:\n";
    
    // AppID格式验证 (应该以wx开头，长度18位)
    if (preg_match('/^wx[a-f0-9]{16}$/', $appid)) {
        echo "✓ AppID格式正确: {$appid}\n";
    } else {
        echo "✗ AppID格式错误: {$appid}\n";
    }
    
    // Secret格式验证 (应该是32位字符串)
    if (strlen($secret) === 32 && ctype_alnum($secret)) {
        echo "✓ Secret格式正确: " . substr($secret, 0, 8) . "***" . substr($secret, -4) . "\n";
    } else {
        echo "✗ Secret格式错误或长度不正确\n";
    }

    // 测试微信API连通性 (获取access_token)
    echo "\n微信API连通性测试:\n";
    
    $tokenUrl = "https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid={$appid}&secret={$secret}";
    
    $context = stream_context_create([
        'http' => [
            'timeout' => 10,
            'method' => 'GET'
        ]
    ]);
    
    $response = @file_get_contents($tokenUrl, false, $context);
    
    if ($response) {
        $result = json_decode($response, true);
        
        if (isset($result['access_token'])) {
            echo "✓ 微信API连接成功\n";
            echo "  - Access Token: " . substr($result['access_token'], 0, 20) . "...\n";
            echo "  - 过期时间: {$result['expires_in']}秒\n";
        } else {
            echo "✗ 微信API连接失败\n";
            echo "  - 错误码: " . ($result['errcode'] ?? '未知') . "\n";
            echo "  - 错误信息: " . ($result['errmsg'] ?? '未知错误') . "\n";
        }
    } else {
        echo "✗ 无法连接到微信API服务器\n";
    }

    // 测试支付配置
    echo "\n微信支付配置:\n";
    $payConfig = $wechatConfig['pay'] ?? [];
    echo "- 商户号: " . ($payConfig['mch_id'] ?? '未配置') . "\n";
    echo "- 测试模式: " . ($payConfig['test_mode'] ? '是' : '否') . "\n";
    echo "- 证书路径: " . ($payConfig['cert_path'] ?? '未配置') . "\n";
    echo "- 私钥路径: " . ($payConfig['key_path'] ?? '未配置') . "\n";
    
    // 检查证书文件是否存在
    if (isset($payConfig['cert_path']) && file_exists($payConfig['cert_path'])) {
        echo "✓ 证书文件存在\n";
    } else {
        echo "✗ 证书文件不存在或路径错误\n";
    }
    
    if (isset($payConfig['key_path']) && file_exists($payConfig['key_path'])) {
        echo "✓ 私钥文件存在\n";
    } else {
        echo "✗ 私钥文件不存在或路径错误\n";
    }

    echo "\n=== 测试完成 ===\n";

} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
    echo "文件: " . $e->getFile() . "\n";
    echo "行号: " . $e->getLine() . "\n";
}