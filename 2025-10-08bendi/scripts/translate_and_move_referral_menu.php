<?php
// 将后台左侧“Referral Management”英文菜单翻译为中文并上移到“会员管理”之前
// 1) 备份 fa_auth_rule 表到 fix_history
// 2) 更新顶级与子菜单标题为中文
// 3) 调整顶级菜单排序（weigh）到“会员管理”之前
// 4) 清理缓存

error_reporting(E_ALL);
ini_set('display_errors', '1');

function logx($msg){ echo $msg . "\n"; }

try {
    // 提供 Env 桩以兼容 application/database.php
    if (!class_exists('EnvShim')) {
        class EnvShim {
            protected static $loaded = false;
            protected static $kv = [];
            protected static function bootstrap($baseDir){
                if (self::$loaded) return;
                $envPath = $baseDir . '/.env';
                if (is_file($envPath)) {
                    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                    foreach ($lines as $line) {
                        if (strpos(trim($line),'#') === 0) continue;
                        $parts = explode('=', $line, 2);
                        if (count($parts) === 2) {
                            $k = trim($parts[0]);
                            $v = trim($parts[1]);
                            self::$kv[$k] = $v;
                        }
                    }
                }
                self::$loaded = true;
            }
            public static function get($name, $default=null){
                self::bootstrap(dirname(__DIR__));
                $val = getenv($name);
                if ($val === false || $val === null || $val === '') {
                    if (isset(self::$kv[$name])) return self::$kv[$name];
                    return $default;
                }
                return $val;
            }
        }
    }
    if (!class_exists('think\\Env')) {
        class_alias('EnvShim', 'think\\Env');
    }

    // 从 application/database.php 读取数据库配置
    $configPath = __DIR__ . '/../application/database.php';
    if (!file_exists($configPath)) { throw new Exception('找不到数据库配置文件: ' . $configPath); }
    $dbConfig = include $configPath;
    if (!isset($dbConfig['hostname'])) {
        $dbConfig = $dbConfig['connections']['mysql'] ?? $dbConfig;
    }

    // 建立 PDO 连接
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $dbConfig['hostname'], (int)($dbConfig['hostport'] ?? 3306), $dbConfig['database'], $dbConfig['charset']
    );
    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // 备份 fa_auth_rule
    $stmt = $pdo->query('SELECT * FROM fa_auth_rule ORDER BY id ASC');
    $rows = $stmt->fetchAll();
    $backupDir = __DIR__ . '/../fix_history';
    if (!is_dir($backupDir)) @mkdir($backupDir, 0777, true);
    $ts = date('Ymd_His');
    $backupFile = $backupDir . "/auth_rule_backup_{$ts}.json";
    file_put_contents($backupFile, json_encode($rows, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
    logx("✅ 已备份 fa_auth_rule 至: {$backupFile}");

    // 查找顶级 Referral 菜单
    $topReferral = null;
    $stmt = $pdo->prepare("SELECT * FROM fa_auth_rule WHERE pid=0 AND ismenu=1 AND (title=? OR name LIKE 'referral%') LIMIT 1");
    $stmt->execute(['Referral Management']);
    $topReferral = $stmt->fetch();
    if (!$topReferral) {
        $stmt = $pdo->prepare("SELECT * FROM fa_auth_rule WHERE pid=0 AND ismenu=1 AND title LIKE '%Referral%' LIMIT 1");
        $stmt->execute();
        $topReferral = $stmt->fetch();
    }
    if (!$topReferral) { logx('⚠️ 未找到顶级 Referral 菜单，取消更新'); exit(0); }

    $referralTopId = (int)$topReferral['id'];
    // 更新顶级菜单标题为中文
    $stmt = $pdo->prepare("UPDATE fa_auth_rule SET title=?, status='normal', ismenu=1 WHERE id=?");
    $stmt->execute(['推荐管理', $referralTopId]);
    logx("✅ 顶级菜单(ID={$referralTopId}) 标题改为 中文: 推荐管理");

    // 更新子菜单标题映射
    $map = [
        'Referral Relations' => '推荐关系',
        'Referral Rewards'   => '推荐奖励',
        'Referral Statistics'=> '推荐统计',
        'Referral Config'    => '推荐配置',
    ];
    $stmt = $pdo->prepare("SELECT id,title FROM fa_auth_rule WHERE pid=? AND ismenu=1");
    $stmt->execute([$referralTopId]);
    $children = $stmt->fetchAll();
    foreach ($children as $c) {
        $newTitle = $map[$c['title']] ?? null;
        if ($newTitle) {
            $up = $pdo->prepare("UPDATE fa_auth_rule SET title=?, status='normal', ismenu=1 WHERE id=?");
            $up->execute([$newTitle, (int)$c['id']]);
            logx("  - 子菜单(ID={$c['id']}) {$c['title']} -> {$newTitle}");
        }
    }

    // 调整顺序到“会员管理”之前
    $userTop = null;
    $stmt = $pdo->prepare("SELECT * FROM fa_auth_rule WHERE pid=0 AND ismenu=1 AND (title=? OR name LIKE 'user%') LIMIT 1");
    $stmt->execute(['会员管理']);
    $userTop = $stmt->fetch();
    if ($userTop && isset($userTop['weigh'])) {
        $targetWeigh = ((int)$userTop['weigh']) + 1; // weigh 越大越靠前
        $up = $pdo->prepare("UPDATE fa_auth_rule SET weigh=? WHERE id=?");
        $up->execute([$targetWeigh, $referralTopId]);
        logx("✅ 已将 推荐管理(顶级ID={$referralTopId}) weigh 设置为 {$targetWeigh}，位于会员管理之前");
    } else {
        $up = $pdo->prepare("UPDATE fa_auth_rule SET weigh=? WHERE id=?");
        $up->execute([9999, $referralTopId]);
        logx('ℹ️ 未获取到会员管理 weigh，已将 推荐管理 weigh 设为 9999 以靠前显示');
    }

    logx('🎉 菜单翻译与顺序调整完成');
} catch (Throwable $e) {
    logx('❌ 执行失败: ' . $e->getMessage());
    exit(1);
}

?>