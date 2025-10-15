<?php

use think\Env;

/**
 * 微信小程序/支付配置（已统一到本地环境）
 */
return array (
  // 微信公众号配置（用于OAuth2.0授权）
  'appid' => Env::get('wechat.appid', 'wxef836aa4e178fbe2'),
  'appsecret' => Env::get('wechat.appsecret', '39acf7e10110fe7cea97c7701b4a4aab'),

  'miniprogram' =>
  array (
    'appid' => Env::get('wechat.miniprogram_appid', 'wxef836aa4e178fbe2'),
    'secret' => Env::get('wechat.miniprogram_secret', '39acf7e10110fe7cea97c7701b4a4aab'),
  ),
  'pay' =>
  array (
    'test_mode' => false,
    'mch_id' => '1726343561',
    'key' => 'L20250911SuccessForever123456789',
    // 证书路径使用 .env 中的 wechat.cert_path / wechat.key_path；Windows 推荐正斜杠
    'cert_path' => Env::get('wechat.cert_path', 'F:/fuwuqi09-26/extracted/backend/prod_minimal/cert/apiclient_cert.pem'),
    'key_path' => Env::get('wechat.key_path', 'F:/fuwuqi09-26/extracted/backend/prod_minimal/cert/apiclient_key.pem'),
    'serial_no' => '',
    'apiv3_key' => '',
    'transfer_mode' => 'confirm_v3',
    // 支付回调地址（统一入口 api.php）改为线上
    'notify_url' => 'https://yiqilishi.com.cn/index.php/api/pay/notify',
  ),
  'token' =>
  array (
    'expire_time' => 31536000,
    'refresh_time' => 86400,
  ),
  'api' =>
  array (
    'jscode2session' => 'https://api.weixin.qq.com/sns/jscode2session',
    'access_token' => 'https://api.weixin.qq.com/cgi-bin/token',
    'stable_access_token' => 'https://api.weixin.qq.com/cgi-bin/stable_token',
    'wxacode_unlimit' => 'https://api.weixin.qq.com/wxa/getwxacodeunlimit',
  ),
);
