<?php 
/** 
 * 自动为每个控制器补全基础权限节点 
 */ 
$env = parse_ini_file(__DIR__ . '/../.env', true); 

function tryConnect($host, $user, $pass, $db, $port){
    $conn = @new mysqli($host, $user, $pass, $db, $port);
    if ($conn && !$conn->connect_error){
        $conn->set_charset('utf8mb4');
        return $conn;
    }
    return null;
}

$cfgHost = $env['DATABASE']['hostname'] ?? '127.0.0.1'; 
$cfgUser = $env['DATABASE']['username'] ?? 'root'; 
$cfgPass = $env['DATABASE']['password'] ?? ''; 
$cfgDb   = $env['DATABASE']['database'] ?? '202510042239'; 
$cfgPort = $env['DATABASE']['hostport'] ?? 3306; 

// 优先使用 .env 配置，其次回退到已知凭据
$db = tryConnect($cfgHost, $cfgUser, $cfgPass, $cfgDb, $cfgPort);
if (!$db){
    $db = tryConnect('127.0.0.1', '202510042239', '202510042239', '202510042239', 3306);
}
if (!$db) { 
    exit("数据库连接失败: " . mysqli_connect_error() . PHP_EOL); 
} 

$nodes = ['index' => '查看', 'add' => '添加', 'edit' => '编辑', 'del' => '删除', 'multi' => '批量操作']; 

$res = $db->query("SELECT id,name,title FROM fa_auth_rule WHERE ismenu=1 AND status='normal'"); 
while ($row = $res->fetch_assoc()) { 
    foreach ($nodes as $act => $cn) { 
        $child = $row['name'] . '/' . $act; 
        $title = $row['title'] . '-' . $cn; 
        $check = $db->query("SELECT id FROM fa_auth_rule WHERE name='$child'"); 
        if ($check && $check->num_rows == 0) { 
            $sql = "INSERT INTO fa_auth_rule (pid,name,title,ismenu,status,weigh) 
                    VALUES ({$row['id']},'$child','$title',0,'normal',0)"; 
            $db->query($sql); 
            echo "✅ 添加节点: $child ($title)\n"; 
        } 
    } 
} 
$db->query("UPDATE fa_auth_group SET rules='*' WHERE id=1"); 
echo "🎯 权限节点修复完成，超级管理员已恢复全权限\n"; 
$db->close();