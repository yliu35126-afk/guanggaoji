# 微信支付证书配置说明

## 证书文件下载步骤

1. **登录微信商户平台**：https://pay.weixin.qq.com
2. **进入账户中心 > API安全**
3. **下载证书**：
   - 点击"申请证书"或"下载证书"
   - 下载得到压缩包，解压后有以下文件：
     - `apiclient_cert.pem` (商户证书)
     - `apiclient_key.pem` (商户私钥)
     - `rootca.pem` (根证书)

## 证书文件放置

将下载的证书文件放置到本目录：
- `/www/wwwroot/tvdemo.jiandunyun.com/cert/apiclient_cert.pem`
- `/www/wwwroot/tvdemo.jiandunyun.com/cert/apiclient_key.pem`

## 配置文件更新

在 `application/extra/wechat.php` 中更新证书路径：

```php
'pay' => [
    'cert_path' => '/www/wwwroot/tvdemo.jiandunyun.com/cert/apiclient_cert.pem',
    'key_path' => '/www/wwwroot/tvdemo.jiandunyun.com/cert/apiclient_key.pem',
    // ... 其他配置
],
```

## 安全说明

1. 证书文件包含敏感信息，不要提交到代码仓库
2. 建议设置目录权限为 700，文件权限为 600
3. 定期检查证书有效期，及时更新

## 如果没有证书

如果您的商户平台无法下载证书，可能需要：
1. 联系微信支付客服申请
2. 或者考虑升级到微信支付v3（不需要证书）