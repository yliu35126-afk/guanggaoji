<?php
// 管理员密码重置脚本：将 admin 密码重置为 123456
// 仅用于本地开发调试，请勿在生产环境暴露

use fast\Random;
use think\Db;

header('Content-Type: application/json; charset=utf-8');

// 简单保护：需要提供 key=dev 才执行
$key = isset($_GET['key']) ? $_GET['key'] : '';
if ($key !== 'dev') {
    echo json_encode(['ok' => false, 'error' => 'forbidden', 'hint' => 'add ?key=dev'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/../thinkphp/base.php';
\think\App::initCommon();

try {
    $salt = Random::alnum();
    $hashed = md5(md5('123456') . $salt);

    // 优先使用 ThinkPHP 的 Db
    try {
        $admin = Db::name('admin')->where('username', 'admin')->find();
        if (!$admin || !isset($admin['id'])) {
            throw new \RuntimeException('admin_not_found');
        }
        Db::name('admin')
            ->where('id', $admin['id'])
            ->update([
                'salt' => $salt,
                'password' => $hashed,
                'loginfailure' => 0,
                'token' => ''
            ]);
        echo json_encode([
            'ok' => true,
            'method' => 'think_db',
            'id' => $admin['id'],
            'username' => $admin['username'],
            'salt_len' => strlen($salt),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    } catch (\Throwable $inner) {
        // 退回到 PDO 直连方式
        $host = '127.0.0.1';
        $dbname = 'tv923';
        $user = 'root';
        $pass = '123456';
        $charset = 'utf8mb4';
        $prefix = 'fa_';
        $dsn = "mysql:host=$host;dbname=$dbname;charset=$charset";
        $pdo = new \PDO($dsn, $user, $pass, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $stmt = $pdo->prepare("SELECT id,username FROM {$prefix}admin WHERE username = 'admin' LIMIT 1");
        $stmt->execute();
        $admin = $stmt->fetch();
        if (!$admin || !isset($admin['id'])) {
            throw new \RuntimeException('admin_not_found');
        }
        $up = $pdo->prepare("UPDATE {$prefix}admin SET salt = :salt, password = :password, loginfailure = 0, token = '' WHERE id = :id");
        $up->execute([':salt' => $salt, ':password' => $hashed, ':id' => $admin['id']]);
        echo json_encode([
            'ok' => true,
            'method' => 'pdo',
            'id' => $admin['id'],
            'username' => $admin['username'],
            'salt_len' => strlen($salt),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'exception', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}