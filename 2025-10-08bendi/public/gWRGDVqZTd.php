<?php

// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2016 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------
// [ 后台入口文件 ]
// 使用此文件可以达到隐藏admin模块的效果
// 为了你的安全，强烈不建议将此文件名修改成admin.php
// 定义应用目录
define('APP_PATH', __DIR__ . '/../application/');

// 记录后台入口请求参数与PATHINFO，便于排查不可访问问题（含原始请求体摘要）
try {
    $dir = __DIR__ . '/../runtime/log/' . date('Ym');
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    $log = $dir . '/' . date('d') . '.log';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '-';
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    $s  = isset($_GET['s']) ? $_GET['s'] : '';
    $cl = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    $raw = '';
    if ($method === 'POST') {
        $raw = @file_get_contents('php://input');
        if ($raw === false || $raw === null) { $raw = ''; }
        // 截断，避免日志过大
        if (strlen($raw) > 512) { $raw = substr($raw, 0, 512) . '...'; }
    }
    $line = sprintf("[ %s ] %s %s ENTER gWRGDVqZTd.php s=%s path=%s qs=%s cl=%d ct=%s raw=%s\n",
        date('c'), $ip, $method, $s, $uri, $qs, $cl, $ct, $raw
    );
    @file_put_contents($log, "---------------------------------------------------------------\n" . $line, FILE_APPEND);
} catch (\Throwable $e) { /* ignore */ }

// 判断是否安装
if (!is_file(APP_PATH . 'admin/command/Install/install.lock')) {
    header("location:./install.php");
    exit;
}

// 加载框架引导文件
require __DIR__ . '/../thinkphp/base.php';

// 绑定到admin模块
\think\Route::bind('admin');

// 启用路由（允许使用 application/route.php 的兼容映射）
// \think\App::route(false);

// 设置根url
\think\Url::root('');

// 注册全局关机错误记录器：在脚本结束时捕获最后一个错误（包含 Warning），写入入口日志
try {
    $dir = __DIR__ . '/../runtime/log/' . date('Ym');
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    $log = $dir . '/' . date('d') . '.log';
    // 注册实时错误处理器：捕获运行期的 Warning/Notice 并记录具体 file:line
    set_error_handler(function($severity, $message, $file, $line) use ($log) {
        $types = [
            E_ERROR => 'E_ERROR', E_WARNING => 'E_WARNING', E_PARSE => 'E_PARSE', E_NOTICE => 'E_NOTICE',
            E_CORE_ERROR => 'E_CORE_ERROR', E_CORE_WARNING => 'E_CORE_WARNING', E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING => 'E_COMPILE_WARNING', E_USER_ERROR => 'E_USER_ERROR', E_USER_WARNING => 'E_USER_WARNING',
            E_USER_NOTICE => 'E_USER_NOTICE', E_STRICT => 'E_STRICT', E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED => 'E_DEPRECATED', E_USER_DEPRECATED => 'E_USER_DEPRECATED'
        ];
        $typeName = isset($types[$severity]) ? $types[$severity] : (string)$severity;
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '-';
        $postSummary = '';
        if ($method === 'POST') {
            // 注意：php://input 在入口处可能已被读取，这里若为空属正常
            $raw = @file_get_contents('php://input');
            if ($raw === false || $raw === null) { $raw = ''; }
            if (strlen($raw) > 256) { $raw = substr($raw, 0, 256) . '...'; }
            $postSummary = $raw;
        }
        $lineOut = sprintf("[ %s ] %s %s REALTIME_ERROR type=%s msg=%s file=%s line=%d raw=%s\n",
            date('c'), $ip, $method, $typeName, (string)$message, (string)$file, (int)$line, $postSummary
        );
        @file_put_contents($log, "---------------------------------------------------------------\n" . $lineOut, FILE_APPEND);
        // 返回 false 让框架的默认处理继续（不打断原有日志与流程）
        return false;
    });
    register_shutdown_function(function() use ($log) {
        $err = error_get_last();
        if ($err && isset($err['type'])) {
            $types = [
                E_ERROR => 'E_ERROR', E_WARNING => 'E_WARNING', E_PARSE => 'E_PARSE', E_NOTICE => 'E_NOTICE',
                E_CORE_ERROR => 'E_CORE_ERROR', E_CORE_WARNING => 'E_CORE_WARNING', E_COMPILE_ERROR => 'E_COMPILE_ERROR',
                E_COMPILE_WARNING => 'E_COMPILE_WARNING', E_USER_ERROR => 'E_USER_ERROR', E_USER_WARNING => 'E_USER_WARNING',
                E_USER_NOTICE => 'E_USER_NOTICE', E_STRICT => 'E_STRICT', E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
                E_DEPRECATED => 'E_DEPRECATED', E_USER_DEPRECATED => 'E_USER_DEPRECATED'
            ];
            $typeName = isset($types[$err['type']]) ? $types[$err['type']] : (string)$err['type'];
            $msg = isset($err['message']) ? $err['message'] : '';
            $file = isset($err['file']) ? $err['file'] : '';
            $line = isset($err['line']) ? $err['line'] : 0;
            $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
            $uri = $_SERVER['REQUEST_URI'] ?? '';
            $ip = $_SERVER['REMOTE_ADDR'] ?? '-';
            $postSummary = '';
            if ($method === 'POST') {
                // 简要记录POST体，避免过大
                $raw = @file_get_contents('php://input');
                if ($raw === false || $raw === null) { $raw = ''; }
                if (strlen($raw) > 256) { $raw = substr($raw, 0, 256) . '...'; }
                $postSummary = $raw;
            }
            $lineOut = sprintf("[ %s ] %s %s LAST_ERROR type=%s msg=%s file=%s line=%d raw=%s\n",
                date('c'), $ip, $method, $typeName, $msg, $file, $line, $postSummary
            );
            @file_put_contents($log, "---------------------------------------------------------------\n" . $lineOut, FILE_APPEND);
        }
    });
} catch (\Throwable $e) { /* ignore */ }

// 执行应用
\think\App::run()->send();
