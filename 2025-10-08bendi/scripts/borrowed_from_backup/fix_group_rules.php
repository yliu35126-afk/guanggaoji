<?php
/**
 * Fix or initialize AuthGroup rules when permission tree is empty.
 *
 * Usage examples (CLI):
 *  php scripts/fix_group_rules.php --group-name=区县代理 --set=all
 *  php scripts/fix_group_rules.php --group-id=5 --set="*"
 *
 * --set options:
 *  - all : assign all rule IDs from fa_auth_rule
 *  - *   : wildcard (full permission)
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');
set_time_limit(0);

// Provide a minimal Env stub to satisfy ThinkPHP config files when running standalone
if (!class_exists('think\\Env')) {
    class EnvStub {
        public static function get($name, $default = null)
        {
            $val = getenv($name);
            return $val !== false && $val !== null && $val !== '' ? $val : $default;
        }
    }
    class_alias('EnvStub', 'think\\Env');
}

function loadDbConfig()
{
    $cfgPath = __DIR__ . '/../application/database.php';
    if (!is_file($cfgPath)) {
        throw new RuntimeException('database.php not found at ' . $cfgPath);
    }
    $config = include $cfgPath;
    // FastAdmin/ThinkPHP database config keys
    $type = $config['type'] ?? 'mysql';
    $host = $config['hostname'] ?? ($config['host'] ?? '127.0.0.1');
    $name = $config['database'] ?? ($config['name'] ?? '');
    $user = $config['username'] ?? ($config['user'] ?? 'root');
    $pass = $config['password'] ?? ($config['pwd'] ?? '');
    $port = $config['hostport'] ?? ($config['port'] ?? 3306);
    $charset = $config['charset'] ?? 'utf8';
    $prefix = $config['prefix'] ?? '';
    return compact('type', 'host', 'name', 'user', 'pass', 'port', 'charset', 'prefix');
}

function connectPdo($cfg)
{
    $dsn = sprintf('%s:host=%s;port=%d;dbname=%s;charset=%s', $cfg['type'], $cfg['host'], $cfg['port'], $cfg['name'], $cfg['charset']);
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
    ]);
    return $pdo;
}

function getArgs()
{
    $args = getopt('', ['group-id::', 'group-name::', 'set::']);
    $groupId = isset($args['group-id']) ? (int)$args['group-id'] : null;
    $groupName = isset($args['group-name']) ? trim($args['group-name']) : null;
    $set = isset($args['set']) ? trim($args['set']) : 'all';
    if ($set !== 'all' && $set !== '*') {
        throw new InvalidArgumentException('--set must be "all" or "*"');
    }
    if (!$groupId && !$groupName) {
        throw new InvalidArgumentException('Provide --group-id or --group-name');
    }
    return [$groupId, $groupName, $set];
}

function findGroup(PDO $pdo, $prefix, $groupId, $groupName)
{
    $table = $prefix . 'auth_group';
    if ($groupId) {
        $stmt = $pdo->prepare("SELECT id,name,pid,rules FROM {$table} WHERE id = ?");
        $stmt->execute([$groupId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
    // Try exact match, then LIKE
    $stmt = $pdo->prepare("SELECT id,name,pid,rules FROM {$table} WHERE name = ?");
    $stmt->execute([$groupName]);
    $row = $stmt->fetch();
    if ($row) return $row;
    $stmt = $pdo->prepare("SELECT id,name,pid,rules FROM {$table} WHERE name LIKE ? ORDER BY id ASC");
    $stmt->execute(['%' . $groupName . '%']);
    $row = $stmt->fetch();
    return $row ?: null;
}

function fetchAllRuleIds(PDO $pdo, $prefix)
{
    $table = $prefix . 'auth_rule';
    $stmt = $pdo->query("SELECT id FROM {$table} ORDER BY id ASC");
    $ids = [];
    while ($r = $stmt->fetch()) {
        $ids[] = (string)$r['id'];
    }
    return $ids;
}

function updateGroupRules(PDO $pdo, $prefix, $groupId, $rulesString)
{
    $table = $prefix . 'auth_group';
    $stmt = $pdo->prepare("UPDATE {$table} SET rules = ? WHERE id = ?");
    $stmt->execute([$rulesString, $groupId]);
    return $stmt->rowCount();
}

try {
    $cfg = loadDbConfig();
    $pdo = connectPdo($cfg);
    list($groupId, $groupName, $set) = getArgs();

    $group = findGroup($pdo, $cfg['prefix'], $groupId, $groupName);
    if (!$group) {
        throw new RuntimeException('AuthGroup not found for given id/name');
    }

    echo "Target group: ID={$group['id']} Name={$group['name']} PID={$group['pid']}\n";
    echo "Current rules: " . ($group['rules'] === '' ? '[EMPTY]' : $group['rules']) . "\n";

    $newRules = '';
    if ($set === '*') {
        $newRules = '*';
        echo "Setting rules to wildcard '*' (full permission).\n";
    } else { // all
        $ids = fetchAllRuleIds($pdo, $cfg['prefix']);
        if (!$ids) {
            throw new RuntimeException('No rules found in fa_auth_rule; cannot assign');
        }
        $newRules = implode(',', $ids);
        echo "Assigning ALL rule IDs (count=" . count($ids) . ").\n";
    }

    $affected = updateGroupRules($pdo, $cfg['prefix'], (int)$group['id'], $newRules);
    echo "Update completed, affected rows: {$affected}.\n";
    echo "New rules set. Please refresh the role edit page to see the permission tree.\n";
} catch (Throwable $e) {
    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . "\n");
    exit(1);
}