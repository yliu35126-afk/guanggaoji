# 生产环境 API 入口统一为 index.php/api

为避免 `api.php` 与 `index.php/api` 双入口导致混淆与 404，建议按以下方式配置 Nginx。

## 目标
- 前端/小程序/APP 只访问：`https://your-domain/index.php/api/...`
- 服务器保留 `api.php` 文件，但不对外提供入口（可直接禁用）。

## 推荐配置（屏蔽对外 api.php）

```
server {
    listen 443 ssl;
    server_name yiqilishi.com.cn;
    root /path/to/project/public;

    # 仅示例，按需配置证书
    ssl_certificate     /path/to/fullchain.pem;
    ssl_certificate_key /path/to/privkey.pem;

    # 屏蔽对外访问 api.php（避免双入口）
    location ~* ^/api.php($|/) {
        return 410; # Gone
    }

    # 前端资源
    location /assets/ {
        expires 30d;
        add_header Cache-Control "public";
    }

    # 统一入口：index.php 作为前端控制器
    location / {
        try_files $uri /index.php?$query_string;
    }

    # PHP 处理
    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock; # 按实际版本调整
        fastcgi_read_timeout 120s;
    }
}
```

## 备选配置（保留 api.php 仅内部路由）

如果必须保留 `api.php`，可在内部将其重写到 `index.php/api`，同时阻止直接路径访问：

```
location ~* ^/api.php($|/) {
    # 拒绝直接访问
    if ($request_uri ~* ^/api.php/) { return 410; }
    # 兼容旧请求（不带尾部路径），重写到标准入口
    return 302 /index.php/api;
}
```

## 验证

```
# 期望 200
curl -i "https://yiqilishi.com.cn/index.php/api/device/shareContent?device_id=DEV_107E8AF6ABC78E5B"

# 期望 410（或 302，根据选择的方案）
curl -i "https://yiqilishi.com.cn/api.php/device/shareContent?device_id=DEV_107E8AF6ABC78E5B"
```

## 注意事项
- 确保 `public/index.php` 入口路由正常（ThinkPHP）。
- 如需兼容旧客户端请求，请优先使用 302 跳转到标准入口，避免长期保留双入口。
- 更新后清理 CDN/浏览器缓存，重新验证关键接口。