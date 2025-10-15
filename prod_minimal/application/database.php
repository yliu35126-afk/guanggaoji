<?php
// 本地数据库配置（ThinkPHP/FastAdmin）
// 注意：此文件被 .gitignore 忽略，仅用于本地开发环境
use think\Env;

// 新增：根据运行环境动态选择数据库主机名
$hostname = Env::get('database.hostname', '127.0.0.1');
if (file_exists('/.dockerenv') || Env::get('ENV_MODE', '') === 'docker') {
    // 在 Docker 容器中访问宿主机 MySQL
    $hostname = Env::get('database.hostname_docker', 'host.docker.internal');
}

return [
    // 兼容多数脚本直接读取的顶层键
    'type'      => 'mysql',
    'hostname'  => $hostname,
    'database'  => Env::get('database.database', 'beifenxianshang'),
    'username'  => Env::get('database.username', 'beifenxianshang'),
    'password'  => Env::get('database.password', 'beifenxianshang'),
    'hostport'  => (int)Env::get('database.hostport', 3306),
    'charset'   => Env::get('database.charset', 'utf8mb4'),
    'prefix'    => Env::get('database.prefix', 'fa_'),
    'debug'     => Env::get('app.debug', true),

    // 兼容 TP5 的多连接结构，供部分脚本优先读取
    'connections' => [
        'mysql' => [
            'type'      => 'mysql',
            'hostname'  => $hostname,
            'database'  => Env::get('database.database', 'beifenxianshang'),
            'username'  => Env::get('database.username', 'beifenxianshang'),
            'password'  => Env::get('database.password', 'beifenxianshang'),
            'hostport'  => (int)Env::get('database.hostport', 3306),
            'charset'   => Env::get('database.charset', 'utf8'),
            'prefix'    => Env::get('database.prefix', 'fa_'),
        ],
    ],
];
