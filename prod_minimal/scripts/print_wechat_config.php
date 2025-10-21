<?php
// 打印当前微信支付证书路径与可读性（用于服务器自检）
require __DIR__ . '/../thinkphp/base.php';
$cfgFile = __DIR__ . '/../application/extra/wechat.php';
if (!file_exists($cfgFile)) { fwrite(STDERR, "wechat.php not found\n"); exit(1); }
$cfg = include $cfgFile;
$cert = isset($cfg['pay']['cert_path']) ? $cfg['pay']['cert_path'] : '';
$key  = isset($cfg['pay']['key_path'])  ? $cfg['pay']['key_path']  : '';
$out = [
  'cert_path'     => $cert,
  'key_path'      => $key,
  'cert_exists'   => $cert ? file_exists($cert) : false,
  'key_exists'    => $key  ? file_exists($key)  : false,
  'cert_realpath' => ($cert && file_exists($cert)) ? realpath($cert) : null,
  'key_realpath'  => ($key  && file_exists($key))  ? realpath($key)  : null,
];
header('Content-Type: application/json');
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";