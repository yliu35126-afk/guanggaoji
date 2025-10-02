<?php
/**
 * 批量更新API控制器响应格式脚本
 * 将所有API控制器的响应格式统一为UnifiedResponse
 */

// 设置脚本执行目录
$rootPath = dirname(__DIR__);
$apiControllerPath = $rootPath . '/application/api/controller/';

// 需要处理的控制器文件
$controllers = [
    'User.php',
    'Device.php', 
    'Orders.php',
    'Prize.php',
    'Wechat.php',
    'Agent.php',
    'Common.php',
    'Debug.php',
    'Qrcode.php',
    'Token.php'
];

// 响应格式替换规则
$replacements = [
    // 成功响应
    '$this->success(' => 'return UnifiedResponse::success(',
    
    // 错误响应
    '$this->error(' => 'return UnifiedResponse::error(',
    
    // 参数错误（特殊处理）
    '$this->error(\'参数' => 'return UnifiedResponse::paramError(\'参数',
    '$this->error("参数' => 'return UnifiedResponse::paramError("参数',
    '$this->error(\'缺少' => 'return UnifiedResponse::paramError(\'缺少',
    '$this->error("缺少' => 'return UnifiedResponse::paramError("缺少',
    '$this->error(\'无效' => 'return UnifiedResponse::paramError(\'无效',
    '$this->error("无效' => 'return UnifiedResponse::paramError("无效',
    
    // 认证错误（特殊处理）
    '$this->error(\'token' => 'return UnifiedResponse::authError(\'token',
    '$this->error("token' => 'return UnifiedResponse::authError("token',
    '$this->error(\'登录' => 'return UnifiedResponse::authError(\'登录',
    '$this->error("登录' => 'return UnifiedResponse::authError("登录',
    '$this->error(\'权限' => 'return UnifiedResponse::authError(\'权限',
    '$this->error("权限' => 'return UnifiedResponse::authError("权限',
    '$this->error(\'无权' => 'return UnifiedResponse::authError(\'无权',
    '$this->error("无权' => 'return UnifiedResponse::authError("无权',
];

echo "开始批量更新API控制器响应格式...\n";

foreach ($controllers as $controller) {
    $filePath = $apiControllerPath . $controller;
    
    if (!file_exists($filePath)) {
        echo "跳过不存在的文件: {$controller}\n";
        continue;
    }
    
    echo "处理文件: {$controller}\n";
    
    // 读取文件内容
    $content = file_get_contents($filePath);
    
    // 检查是否已经引入UnifiedResponse
    if (strpos($content, 'use app\common\library\UnifiedResponse;') === false) {
        // 在namespace后添加use语句
        $content = preg_replace(
            '/(namespace\s+[^;]+;\s*\n\n?use\s+[^;]+;)/s',
            '$1' . "\nuse app\\common\\library\\UnifiedResponse;",
            $content
        );
        echo "  - 添加UnifiedResponse引用\n";
    }
    
    // 应用替换规则
    $changeCount = 0;
    foreach ($replacements as $search => $replace) {
        $newContent = str_replace($search, $replace, $content);
        if ($newContent !== $content) {
            $changeCount += substr_count($content, $search);
            $content = $newContent;
        }
    }
    
    // 移除多余的return语句
    $content = preg_replace('/return UnifiedResponse::(success|error|paramError|authError)\([^)]+\);\s*return;/s', 
                           'return UnifiedResponse::$1($2);', $content);
    
    // 写回文件
    file_put_contents($filePath, $content);
    
    echo "  - 完成更新，共修改 {$changeCount} 处响应\n";
}

echo "批量更新完成！\n";
echo "请手动检查以下文件确保语法正确：\n";
foreach ($controllers as $controller) {
    echo "- {$controller}\n";
}