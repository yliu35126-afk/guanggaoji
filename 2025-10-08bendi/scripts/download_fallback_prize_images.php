<?php
// 下载兜底设备（DEV_TEST_DEFAULT）16张占位测试图片到 public/assets/fallback_prizes/
// 运行：php scripts/download_fallback_prize_images.php

function println($msg){ echo $msg . PHP_EOL; }

$root = __DIR__ . '/../public/assets/fallback_prizes';
if (!is_dir($root)) {
    if (!mkdir($root, 0777, true)) {
        die("❌ 创建目录失败: {$root}\n");
    }
}

$count = 16;
$downloaded = 0;
$errors = 0;

for ($i = 1; $i <= $count; $i++) {
    $idx = str_pad((string)$i, 2, '0', STR_PAD_LEFT);
    // 使用 placehold.co 生成带有标识性的测试图片，避免与真实业务混淆
    // 512x512 PNG，浅灰底，深色字，包含“TEST PRIZE”和金额 0.01 元
    $url = "https://placehold.co/512x512/EEEEEE/333333/png?text=TEST+PRIZE+{$idx}+%E2%86%92+%C2%A50.01";
    $target = $root . "/fallback_prize_{$idx}.png";

    try {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 20,
                'header' => "User-Agent: FallbackImageDownloader/1.0\r\n"
            ]
        ]);
        $img = @file_get_contents($url, false, $ctx);
        if ($img === false) {
            $errors++;
            println("⚠️ 下载失败: {$url}");
            continue;
        }
        if (@file_put_contents($target, $img) === false) {
            $errors++;
            println("⚠️ 保存失败: {$target}");
            continue;
        }
        $downloaded++;
        println("✅ 已保存: {$target}");
    } catch (Throwable $e) {
        $errors++;
        println('异常: ' . $e->getMessage());
    }
}

println("完成：下载 {$downloaded} 张，占位图片目录：/assets/fallback_prizes/");
if ($errors > 0) {
    println("有 {$errors} 项失败，建议重试或检查网络。");
}

?>