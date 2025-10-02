<?php
header('Content-Type: text/html; charset=utf-8');

try {
    // 直接配置微信参数（使用实际配置值）
    $wechatConfig = [
        'miniprogram' => [
            'app_id' => 'wxef836aa4e178fbe2',
            'secret' => '39acf7e10110fe7cea97c7701b4a4aab'
        ],
        'payment' => [
            'mch_id' => '1726343561',
            'key' => 'L20250911SuccessForever123456789'
        ]
    ];
    
    echo "=== 微信配置测试 ===\n";
    echo "小程序AppID: " . $wechatConfig['miniprogram']['app_id'] . "\n";
    echo "小程序AppSecret: " . (strlen($wechatConfig['miniprogram']['secret']) > 0 ? '已配置' : '未配置') . "\n";
    echo "商户号: " . $wechatConfig['payment']['mch_id'] . "\n";
    echo "商户密钥: " . (strlen($wechatConfig['payment']['key']) > 0 ? '已配置' : '未配置') . "\n\n";
    
    // 测试微信API连接
    $appId = $wechatConfig['miniprogram']['app_id'];
    $secret = $wechatConfig['miniprogram']['secret'];
    
    if (empty($appId) || empty($secret)) {
        echo "❌ 微信配置不完整\n";
        exit;
    }
    
    // 测试获取access_token
    $url = "https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid={$appId}&secret={$secret}";
    
    $context = stream_context_create([
        'http' => [
            'timeout' => 10,
            'method' => 'GET'
        ]
    ]);
    
    $response = file_get_contents($url, false, $context);
    
    if ($response === false) {
        echo "❌ 无法连接到微信API服务器\n";
        exit;
    }
    
    $result = json_decode($response, true);
    
    if (isset($result['access_token'])) {
        echo "✅ 微信API连接成功！\n";
        echo "Access Token: " . substr($result['access_token'], 0, 20) . "...\n";
        echo "过期时间: " . $result['expires_in'] . " 秒\n";
    } elseif (isset($result['errcode'])) {
        echo "❌ 微信API返回错误:\n";
        echo "错误代码: " . $result['errcode'] . "\n";
        echo "错误信息: " . $result['errmsg'] . "\n";
    } else {
        echo "❌ 微信API返回异常响应:\n";
        echo $response . "\n";
    }
    
} catch (Exception $e) {
    echo "❌ 微信配置测试失败: " . $e->getMessage() . "\n";
}
?>