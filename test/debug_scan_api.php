<?php
// 调试扫码API的核销码验证问题
try {
    $pdo = new PDO(
        "mysql:host=localhost;dbname=tv923;charset=utf8mb4",
        "tv923",
        "8CaYtyeTrX3At4Wx"
    );
    
    echo "=== 调试扫码API核销码验证问题 ===\n\n";
    
    // 1. 检查测试订单是否存在
    echo "1. 检查测试订单:\n";
    $stmt = $pdo->prepare('SELECT * FROM fa_order WHERE verification_code = ?');
    $stmt->execute(['TEST_CODE_323033']);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($order) {
        echo "✓ 找到测试订单:\n";
        echo "  ID: " . $order['id'] . "\n";
        echo "  订单号: " . $order['order_id'] . "\n";
        echo "  核销码: " . $order['verification_code'] . "\n";
        echo "  支付状态: " . $order['pay_status'] . "\n";
        echo "  核销状态: " . $order['verification_status'] . "\n";
        echo "  设备ID: " . $order['device_id'] . "\n";
        echo "  奖品ID: " . ($order['prize_id'] ?? 'NULL') . "\n";
        echo "  奖品名称: " . ($order['prize_name'] ?? 'NULL') . "\n";
    } else {
        echo "✗ 未找到测试订单\n";
        return;
    }
    
    echo "\n2. 测试核销码提取逻辑:\n";
    
    // 模拟extractVerificationCode方法
    function extractVerificationCode($raw) {
        if (!is_string($raw)) {
            return '';
        }
        $text = trim($raw);
        if ($text === '') {
            return '';
        }

        // 尝试解析 URL
        $decoded = urldecode($text);
        try {
            if (stripos($decoded, 'http://') === 0 || stripos($decoded, 'https://') === 0 || strpos($decoded, '?') !== false) {
                $parts = parse_url($decoded);
                $query = isset($parts['query']) ? $parts['query'] : (strpos($decoded, '?') !== false ? substr($decoded, strpos($decoded, '?') + 1) : '');
                $params = [];
                parse_str($query, $params);
                if (!empty($params['verification'])) {
                    return strtoupper(trim($params['verification']));
                }
                if (!empty($params['code'])) {
                    return strtoupper(trim($params['code']));
                }
                if (!empty($params['v'])) {
                    return strtoupper(trim($params['v']));
                }
                if (!empty($params['scene'])) {
                    $scene = urldecode($params['scene']);
                    $sceneParams = [];
                    parse_str($scene, $sceneParams);
                    if (!empty($sceneParams['verification'])) {
                        return strtoupper(trim($sceneParams['verification']));
                    }
                    if (!empty($sceneParams['code'])) {
                        return strtoupper(trim($sceneParams['code']));
                    }
                    if (!empty($sceneParams['v'])) {
                        return strtoupper(trim($sceneParams['v']));
                    }
                }
            }

            // k=v 形式
            if (strpos($decoded, '=') !== false) {
                $tmp = [];
                parse_str($decoded, $tmp);
                if (!empty($tmp['verification'])) {
                    return strtoupper(trim($tmp['verification']));
                }
                if (!empty($tmp['code'])) {
                    return strtoupper(trim($tmp['code']));
                }
                if (!empty($tmp['v'])) {
                    return strtoupper(trim($tmp['v']));
                }
            }

            // 默认返回原始内容（可能就是核销码）
            return strtoupper($decoded);
        } catch (\Throwable $e) {
            return '';
        }
    }
    
    $testCode = 'TEST_CODE_323033';
    $extractedCode = extractVerificationCode($testCode);
    echo "  输入: '$testCode'\n";
    echo "  提取结果: '$extractedCode'\n";
    echo "  是否匹配: " . ($extractedCode === $testCode ? '✓' : '✗') . "\n";
    
    echo "\n3. 模拟API调用:\n";
    
    // 模拟scan方法的核心逻辑
    $code = 'TEST_CODE_323033';
    echo "  接收到的code参数: '$code'\n";
    
    $verificationCode = extractVerificationCode($code);
    echo "  提取的核销码: '$verificationCode'\n";
    
    if ($verificationCode === '') {
        echo "  ✗ 未识别到有效核销码\n";
        return;
    }
    
    $stmt2 = $pdo->prepare('SELECT * FROM fa_order WHERE verification_code = ?');
    $stmt2->execute([$verificationCode]);
    $foundOrder = $stmt2->fetch(PDO::FETCH_ASSOC);
    
    if (!$foundOrder) {
        echo "  ✗ 数据库中未找到匹配的订单\n";
        
        // 检查是否有大小写问题
        $stmt3 = $pdo->prepare('SELECT * FROM fa_order WHERE UPPER(verification_code) = ?');
        $stmt3->execute([strtoupper($verificationCode)]);
        $upperOrder = $stmt3->fetch(PDO::FETCH_ASSOC);
        
        if ($upperOrder) {
            echo "  ! 发现大小写问题，数据库中的核销码: '" . $upperOrder['verification_code'] . "'\n";
        }
    } else {
        echo "  ✓ 找到匹配的订单\n";
        echo "  订单状态检查:\n";
        
        if (intval($foundOrder['verification_status']) === 1) {
            echo "    - 核销状态: 已核销\n";
        } elseif (($foundOrder['pay_status'] ?? '') !== 'paid') {
            echo "    - 支付状态: 未支付 (当前: " . ($foundOrder['pay_status'] ?? 'NULL') . ")\n";
        } elseif (intval($foundOrder['prize_id'] ?? 0) <= 0) {
            echo "    - 奖品状态: 无奖品 (prize_id: " . ($foundOrder['prize_id'] ?? 'NULL') . ")\n";
        } else {
            echo "    - ✓ 订单状态正常，可以核销\n";
        }
    }
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}