<?php

use think\Env;

/**
 * 微信小程序配置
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
    // 更新为本机项目中的证书路径（Windows）
    'cert_path' => 'F:\\fuwuqi09-26\\extracted\\cert\\apiclient_cert.pem',
    'key_path' => 'F:\\fuwuqi09-26\\extracted\\cert\\apiclient_key.pem',
    'serial_no' => '',
    'apiv3_key' => '',
    // 启用需用户确认收款的V3模式，避免“升级前功能”报错
    'transfer_mode' => 'confirm_v3',
    // 生产环境支付回调地址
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
