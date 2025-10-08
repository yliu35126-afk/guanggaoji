<?php
echo "PHP Error Log: " . ini_get('error_log') . "\n";
echo "Log Errors: " . (ini_get('log_errors') ? 'On' : 'Off') . "\n";
echo "Display Errors: " . (ini_get('display_errors') ? 'On' : 'Off') . "\n";
echo "Error Reporting: " . error_reporting() . "\n";
echo "PHP Version: " . PHP_VERSION . "\n";

// 测试错误日志
error_log("Test error log from phpinfo.php");

// 尝试触发一个错误来测试
try {
    $test = 1/0;
} catch (Exception $e) {
    error_log("Division by zero test: " . $e->getMessage());
}

echo "Test completed. Check error logs.";
?>