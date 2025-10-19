# 设备中心化抽奖系统 API 接口文档（固定版-统一标准）

> 本文档为固定标准版本。API路径统一使用 `/api/` 或 `/index.php/api/`，管理后台入口 `gWRGDVqZTd.php` 不得用于 API 调用。任何改动需另行发版并在变更记录中注明。

## ⚠️ 重要提醒 - API URL 规范

**正确的API访问格式**：
- ✅ `http://127.0.0.1:8000/api/prizeapi/list` (推荐，使用URL重写)
- ✅ `http://127.0.0.1:8000/index.php/api/prizeapi/list` (完整路径，不依赖URL重写)

**错误的API访问格式**：
- ❌ `http://127.0.0.1:8000/gWRGDVqZTd.php/api/prizeapi/list` (此格式错误！)

**重要说明**：
- `gWRGDVqZTd.php` 仅用于管理后台访问，不能用于API调用
- 所有API接口必须使用 `/api/` 或 `/index.php/api/` 路径
- 混用会导致404错误或认证失败

## TL;DR - 快速规则（一眼看懂）

## 三端统一配置规范（2025-10-18）
- 本地 API 基址：`http://127.0.0.1:8000/index.php/api/`（已通过 device/register 验证）
- 本地 WebSocket：`ws://127.0.0.1:3001/socket.io/`（已通过 Socket.IO 握手与 /health 验证）

## 已验证接口（本地）
- `POST /index.php/api/device/register` → 200 OK（`device_id=DEV_TEST_DEFAULT`）
- `GET /index.php/api/device/profitconfig?device_id=DEV_TEST_DEFAULT` → 200 OK
- `GET http://127.0.0.1:3001/health` → 200 OK
- `GET http://127.0.0.1:3001/socket.io/?EIO=4&transport=polling` → 200 OK（握手返回 `sid`、`pingInterval` 等）

- API接口：只用 `/api/...` 或 `/index.php/api/...`。
- 管理后台入口：`/gWRGDVqZTd.php` 仅用于后台页面，不用于 API、上传、静态资源、图片。
- 上传接口：用 `/ajax/upload`（不要写成 `/gWRGDVqZTd.php/ajax/upload`）。
- 图片与静态资源：用 `/uploads/...` 或 CDN 域名，绝不加 `gWRGDVqZTd.php` 前缀。
- 微信回调：走前端入口 `.../index.php/index/wechat/oauthCallbackForAdmin`。
- WebSocket：与 HTTP API 分离，示例 `ws://localhost:3001/socket.io/` 或生产 `wss://yiqilishi.com.cn/im/socket.io/`。

示例对照：
- ✅ `https://yiqilishi.com.cn/api/prizeapi/list`（正确，API模块）
- ✅ `https://yiqilishi.com.cn/index.php/api/pay/create`（正确，完整路径）
- ✅ `https://yiqilishi.com.cn/uploads/xxx.jpg`（正确，静态资源）
- ❌ `https://yiqilishi.com.cn/gWRGDVqZTd.php/api/prizeapi/list`（错误，把后台入口当API）
- ❌ `https://yiqilishi.com.cn/gWRGDVqZTd.php/ajax/upload`（错误，上传不走后台入口）

## 🚨 其他特别提醒

绝对不能把小程序/APP接口写成 gWRGDVqZTd.php/...

支付和订单类接口必须加 Token，否则返回 401 Unauthorized

所有表、接口、导入导出必须使用 UTF-8 / utf8mb4_general_ci，禁止乱码

WebSocket 用 `ws://localhost:3001/socket.io/`，与 HTTP API 分开



## 🔥 重点备注说明
### 1. URL配置规范 - 核心重点 ✅ 正确的API访问方式：
- 推荐方式 : http://127.0.0.1:8000/api/prizeapi/list (使用URL重写)
- 完整路径 : http://127.0.0.1:8000/index.php/api/prizeapi/list (不依赖URL重写) ❌ 错误的访问方式（已修正）：
- ~~http://127.0.0.1:8000/gWRGDVqZTd.php/api/prizeapi/list~~ (此格式错误，已删除)
- 重要说明 : gWRGDVqZTd.php 仅用于管理后台，不能用于API调用
### 2. 各端配置差异 - 必须注意 Android APP配置：
```
BASE_URL: "http://127.0.0.1:8000/"
API端点: "index.php/api/prizeapi/list"  // 使用
完整路径
``` 微信小程序配置：
```
baseUrl: "http://127.0.0.1:8000/"
apiUrl: "http://127.0.0.1:8000/api/"     // 使
用简化路径
adminUrl: "http://127.0.0.1:8000/index.php/api"
``` 后端管理配置：
```
管理后台: "gWRGDVqZTd.php" 入口（仅用于后台页面访问）
API调用: 直接使用 "/index.php/api/" 或 "/api/" 路径（用于小程序/APP接口）
```
### 3. 认证机制 - 安全关键 Token认证（推荐）：
- 有效期 : 30天（2592000秒）
- 使用方式 : Authorization: Bearer {token}
- 获取接口 : api/wechat/login API Token接口：
- 检测 : index.php/api/token/check
- 刷新 : index.php/api/token/refresh
### 4. 统一响应格式 - 必须遵守
```
{
    "code": 1,          // 1=成功，0=失败，-1=参
    数错误，-2=权限不足
    "msg": "操作成功",   // 返回消息
    "time": "1759304812", // 时间戳（可选）
    "data": {}          // 返回数据
}
```
### 5. 核心API接口分类 🎯 设备相关（无需认证）：
- api/device/register - 设备注册
- api/device/profitconfig - 获取分润配置
- api/device/smartLottery - 智能抽奖 💰 支付相关（需要认证）：
- api/pay/create - 创建支付订单
- api/pay/notify - 支付回调 🎁 奖品相关（无需认证）：
- api/prizeapi/list - 获取奖品列表
- api/prizeapi/detail - 获取奖品详情 📱 二维码相关（无需认证）：
- api/qrcode/generate - 生成设备二维码
- api/minicode/generate - 生成小程序码
### 6. WebSocket实时通信 连接信息：
- 地址 : ws://localhost:3001
- 协议 : Socket.IO
- HTTP状态 : http://localhost:3001/status 关键事件：
- device_register - 设备注册
- user_join - 用户加入
- lottery_result - 抽奖结果广播
### 7. 安全注意事项 - 必须遵守 Token安全：
- ✅ 安全存储，避免明文保存
- ✅ 定期检查有效期并刷新
- ✅ 退出登录时清除Token 网络安全：
- ✅ 生产环境必须使用HTTPS
- ✅ 实施请求频率限制
- ✅ 记录关键操作日志
### 8. 字符编码规范 - 天条级别
- 统一编码 : UTF-8
- 数据库字符集 : utf8mb4_general_ci
- 严禁乱码 : 导入导出时确保字符集一致
### 9. 已验证的API测试结果
根据文档记录，以下接口已通过测试：

- ✅ api/prizeapi/list - 奖品列表
- ✅ api/device/register - 设备注册
- ✅ api/device/profitconfig - 分润配置
- ✅ api/qrcode/generate - 二维码生成
- ✅ api/wechat/login - 微信登录
### 10. 开发环境要求
- PHP : 7.4.3nts
- MySQL : 5.7.26
- 框架 : ThinkPHP 5.1
- WebSocket : Socket.IO + Node.js
- 管理后台入口文件 : gWRGDVqZTd.php（仅用于后台管理）
- API入口文件 : index.php（用于小程序/APP接口）
## 🚨 特别提醒
1. 1.
   路径规范 : 绝对不能将 gWRGDVqZTd.php 用于 API 调用，API 必须使用 index.php/api/ 或 api/ 路径
2. 2.
   认证机制 : 支付相关接口必须使用Token认证
3. 3.
   响应格式 : 所有接口必须遵循统一的JSON响应格式
4. 4.
   字符编码 : 严格使用UTF-8，禁止出现乱码
5. 5.
   WebSocket : 支持实时通信，需要正确处理连接和断线重连

## 1. 系统概述

本系统是一个以设备为中心的抽奖平台，通过WebSocket实时通信、微信支付、分润管理等核心功能，实现设备端与用户端的无缝交互。

### 1.1 接口规范

#### 1.1.1 基础URL配置

**本地开发环境**:
- **基础URL**: `http://127.0.0.1:8000/`
- **API模块URL**: `http://127.0.0.1:8000/api/` (支持URL重写)
- **API模块URL(完整)**: `http://127.0.0.1:8000/index.php/api/` (不依赖URL重写)
- **管理后台URL**: `http://127.0.0.1:8000/gWRGDVqZTd.php/`

**生产环境**:
- **基础URL**: `https://yiqilishi.com.cn/`
- **API模块URL**: `https://yiqilishi.com.cn/api/` (支持URL重写)
- **API模块URL(完整)**: `https://yiqilishi.com.cn/index.php/api/` (不依赖URL重写)
- **管理后台URL**: `https://yiqilishi.com.cn/gWRGDVqZTd.php/`

#### 1.1.2 API访问方式说明

**正确的API访问方式**:
1. **使用URL重写** (推荐): `http://127.0.0.1:8000/api/prizeapi/list`
2. **完整路径访问**: `http://127.0.0.1:8000/index.php/api/prizeapi/list`

**错误的访问方式** (已修正):
- ❌ ~~`http://127.0.0.1:8000/gWRGDVqZTd.php/api/prizeapi/list`~~ (此格式错误，gWRGDVqZTd.php仅用于管理后台，不能用于API调用)

#### 1.1.3 各端配置说明

**Android APP配置**:
- BASE_URL: `http://127.0.0.1:8000/`
- API端点: 使用 `index.php/api/` 前缀，如 `index.php/api/prizeapi/list`

**微信小程序配置**:
- baseUrl: `http://127.0.0.1:8000/`
- apiUrl: `http://127.0.0.1:8000/api/`
- adminUrl: `http://127.0.0.1:8000/index.php/api`

**后端管理配置**:
- 管理后台: 使用 `gWRGDVqZTd.php` 入口
- API调用: 直接使用 `/api/` 路径

#### 1.1.4 其他规范

- **请求方式**: GET/POST
- **响应格式**: JSON
- **字符编码**: UTF-8

### 1.2 统一响应格式

```json
{
    "code": 1,          // 状态码：1=成功，0=失败，-1=参数错误，-2=权限不足
    "msg": "操作成功",   // 返回消息
    "time": 1640995200, // 时间戳（可选）
    "data": {}          // 返回数据
}
```

## 2. 第三方APP对接认证机制

### 2.1 认证方式

系统支持两种认证方式：

#### 2.1.1 Token认证（推荐）
- **适用场景**: 第三方APP、移动端应用
- **认证方式**: Bearer Token
- **Token有效期**: 30天（2592000秒）

#### 2.1.2 微信小程序认证
- **适用场景**: 微信小程序
- **认证方式**: 微信code换取openid

### 2.2 Token获取流程

#### 步骤1: 微信登录获取Token

**接口地址**: `index.php/api/wechat/login` 或 `api/wechat/login`

**请求方式**: POST

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| code | string | 是 | 微信临时凭证 |
| userInfo | object | 否 | 用户信息 |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "登录成功",
    "data": {
        "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
        "expires_in": 2592000,
        "user": {
            "id": 1,
            "openid": "wx_openid_123",
            "nickname": "用户昵称",
            "avatar": "头像URL"
        }
    }
}
```

#### 步骤2: Token验证

**请求头设置**:
```
Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...
```

或通过参数传递:
```
?token=eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...
```

### 2.3 Token管理接口

#### 检测Token状态

**接口地址**: `index.php/api/token/check`

**请求方式**: GET

**请求头**: `Authorization: Bearer {token}`

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "操作成功",
    "data": {
        "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
        "expires_in": 2591999
    }
}
```

#### 刷新Token

**接口地址**: `index.php/api/token/refresh`

**请求方式**: POST

**请求头**: `Authorization: Bearer {token}`

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "操作成功",
    "data": {
        "token": "new_token_here...",
        "expires_in": 2592000
    }
}
```

## 3. 设备相关API

### 3.1 获取设备分润配置金额

**接口地址**: `index.php/api/device/profitconfig` 或 `api/device/profitconfig`

**请求方式**: GET

**认证要求**: 无需认证

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| device_id | string | 是 | 设备ID |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "获取成功",
    "time": 1640995200,
    "data": {
        "device_id": "DEV_D10CC325258AF761",
        "lottery_amounts": [20, 29.9, 99.9]
    }
}
```

### 3.2 获取指定金额的奖品详情

**接口地址**: `index.php/api/device/profitprizes` 或 `api/device/profitprizes`

**请求方式**: GET

**认证要求**: 无需认证

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| device_id | string | 是 | 设备ID |
| lottery_amount | float | 是 | 抽奖金额 |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "获取成功",
    "time": 1640995200,
    "data": {
        "device_id": "DEV_D10CC325258AF761",
        "lottery_amount": 0.01,
        "config_id": 1,
        "config_name": "0.01元档位",
        "prizes": [
            {
                "id": 1,
                "name": "iPhone 15",
                "image": "/uploads/prize1.jpg",
                "original_price": "6999.00",
                "activity_price": "6999.00",
                "probability": 0.1,
                "stock": 10,
                "type": "supplier"
            }
        ]
    }
}
```

### 3.3 智能抽奖接口

**接口地址**: `index.php/api/device/smartLottery` 或 `api/device/smartLottery`

**请求方式**: POST

**认证要求**: 无需认证

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| device_id | string | 是 | 设备ID |
| config_id | int | 是 | 分润配置ID |
| user_openid | string | 否 | 用户openid |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "抽奖成功",
    "time": 1640995200,
    "data": {
        "result": "win",
        "prize": {
            "id": 1,
            "name": "iPhone 15",
            "image": "/uploads/prize1.jpg",
            "original_price": "6999.00",
            "activity_price": "6999.00"
        },
        "lottery_record_id": 12345,
        "probability_type": 0,
        "strict_random": 1
    }
}
```

### 3.4 设备注册接口

**接口地址**: `index.php/api/device/register` 或 `api/device/register`

**请求方式**: POST

**认证要求**: 无需认证

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| device_id | string | 是 | 设备ID |
| install_location | string | 否 | 安装位置 |
| merchant | string | 否 | 商户信息 |
| is_debug | int | 否 | 是否调试模式 |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "设备访问记录成功",
    "data": {
        "device_id": "DEV_D10CC325258AF761",
        "status": "updated",
        "message": "更新设备访问时间"
    }
}
```

## 4. 支付相关API

### 4.1 创建支付订单

**接口地址**: `index.php/api/pay/create` 或 `api/pay/create`

**请求方式**: POST

**认证要求**: 需要Token认证

**请求头**: `Authorization: Bearer {token}`

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| device_id | string | 是 | 设备ID |
| amount | float | 是 | 支付金额 |
| config_id | int | 是 | 分润配置ID |
| prize_id | int | 否 | 奖品ID（中奖时） |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "订单创建成功",
    "data": {
        "order_id": "ORDER_20231231235959",
        "pay_params": {
            "appId": "wx1234567890",
            "timeStamp": "1640995200",
            "nonceStr": "random_string",
            "package": "prepay_id=wx_prepay_id",
            "signType": "RSA",
            "paySign": "signature"
        }
    }
}
```

### 4.2 支付结果通知

**接口地址**: `index.php/api/pay/notify` 或 `api/pay/notify`

**请求方式**: POST

**认证要求**: 微信签名验证

**说明**: 微信支付回调接口，用于处理支付结果

## 5. 订单相关API

### 5.1 获取订单列表

**接口地址**: `index.php/api/orders/getList` 或 `api/orders/getList`

**请求方式**: GET

**认证要求**: 无需认证（通过openid验证）

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| openid | string | 是 | 用户openid |
| page | int | 否 | 页码，默认1 |
| page_size | int | 否 | 每页数量，默认10 |
| status | string | 否 | 状态筛选：all/pending/paid/cancelled/refunded |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "获取成功",
    "data": {
        "list": [
            {
                "id": 1,
                "order_no": "ORDER_20231231235959",
                "device_id": "DEV_D10CC325258AF761",
                "amount": 20.00,
                "pay_status": "paid",
                "prize_name": "iPhone 15",
                "result": "win",
                "createtime": "2023-12-31 23:59:59"
            }
        ],
        "total": 100,
        "page": 1,
        "page_size": 10
    }
}
```

## 6. 奖品相关API

### 6.1 获取奖品列表

**接口地址**: `index.php/api/prizeapi/list` 或 `api/prizeapi/list`

**请求方式**: GET

**认证要求**: 无需认证

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| device_id | string | 是 | 设备ID |
| config_id | int | 是 | 分润配置ID |
| page | int | 否 | 页码，默认1 |
| limit | int | 否 | 每页数量，默认10 |
| status | int | 否 | 状态筛选，0=禁用，1=启用 |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "获取成功",
    "data": {
        "list": [
            {
                "id": 1,
                "name": "iPhone 15",
                "image": "/uploads/prize1.jpg",
                "original_price": "6999.00",
                "activity_price": "6999.00",
                "probability": 10.0,
                "stock": 100,
                "status_text": "启用",
                "sort": 1,
                "type": "supplier"
            }
        ],
        "total": 50,
        "page": 1,
        "limit": 10
    }
}
```

### 6.2 获取抽奖记录

**接口地址**: `index.php/api/lottery/records` 或 `api/lottery/records`

**请求方式**: GET

**认证要求**: 无需认证

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| device_id | string | 否 | 设备ID |
| user_id | string | 否 | 用户ID |
| page | int | 否 | 页码，默认1 |
| limit | int | 否 | 每页数量，默认10 |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "获取成功",
    "data": {
        "list": [
            {
                "id": 1,
                "device_id": "DEV_D10CC325258AF761",
                "user_id": "user123",
                "prize_name": "iPhone 15",
                "result": "win",
                "lottery_time": "2023-12-31 23:59:59",
                "order_amount": 20.00
            }
        ],
        "total": 100,
        "page": 1,
        "limit": 10
    }
}
```

## 7. 二维码生成API

### 7.1 生成设备二维码

**接口地址**: `index.php/api/qrcode/generate` 或 `api/qrcode/generate`

**请求方式**: POST

**认证要求**: 无需认证

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| device_code | string | 是 | 设备码 |
| type | string | 否 | 二维码类型，默认device，可选值：device/verification/referral |
| page | string | 否 | 小程序页面路径，默认pages/index/index |
| scene_data | string | 否 | 额外场景数据 |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "二维码生成成功",
    "time": "1759304812",
    "data": {
        "device_code": "DEV_D10CC325258AF761",
        "qrcode_url": "https://tvdemo.jiandunyun.com/uploads/qrcode/2025/09/13/qrcode_xxx.jpg",
        "scene": "device=DEV_D10CC325258AF761",
        "expire_time": 1759305112
    }
}
```

### 7.2 生成小程序码

**接口地址**: `index.php/api/minicode/generate` 或 `api/minicode/generate`

**请求方式**: POST

**认证要求**: 无需认证

**请求参数**:
| 参数名 | 类型 | 必填 | 说明 |
|--------|------|------|------|
| device_code | string | 是 | 设备码 |
| page | string | 否 | 小程序页面路径 |

**成功响应示例**:
```json
{
    "code": 1,
    "msg": "小程序码生成成功",
    "data": {
        "device_code": "DEV_001",
        "qrcode_url": "/uploads/minicode/minicode_DEV_001_20231231235959.jpg"
    }
}
```

**异常响应示例**:
```json
{
    "code": 0,
    "msg": "生成小程序码异常：微信小程序配置不完整",
    "time": "1759304834",
    "data": null
}
```

**说明**: 此接口需要配置微信小程序的AppID和AppSecret才能正常使用。

## 8. WebSocket 实时通信接口

### 8.1 连接信息

**WebSocket地址**: `ws://localhost:3001/socket.io/`（已通过 Socket.IO 握手验证）

**连接协议**: Socket.IO

### 8.2 设备注册事件

**事件名**: `device_register`

**发送数据**:
```json
{
    "device_id": "DEV_D10CC325258AF761",
    "device_name": "抽奖设备001",
    "device_type": "android"
}
```

**响应事件**: `device_registered`

**响应数据**:
```json
{
    "success": true,
    "message": "设备注册成功",
    "device_id": "DEV_D10CC325258AF761",
    "room": "device_DEV_D10CC325258AF761"
}
```

### 8.3 用户加入设备房间

**事件名**: `user_join`

**发送数据**:
```json
{
    "device_id": "DEV_D10CC325258AF761",
    "user_id": "user123",
    "user_name": "张三",
    "openid": "wx_openid_123",
    "game_type": "lottery"
}
```

**响应事件**: `joined_device`

**响应数据**:
```json
{
    "success": true,
    "message": "加入成功",
    "device_id": "DEV_D10CC325258AF761",
    "room": "device_DEV_D10CC325258AF761"
}
```

### 8.4 抽奖结果广播

**事件名**: `lottery_result`

**广播数据**:
```json
{
    "device_id": "DEV_D10CC325258AF761",
    "user_id": "user123",
    "user_name": "张三",
    "result": "win",
    "prize": {
        "id": 1,
        "name": "iPhone 15",
        "image": "/uploads/prize1.jpg"
    },
    "timestamp": "2023-12-31T23:59:59.000Z"
}
```

## 9. WebSocket HTTP状态接口

### 9.1 服务器状态

**接口地址**: `http://localhost:3001/status`

**请求方式**: GET

**响应示例**:
```json
{
    "success": true,
    "server": "TV Demo WebSocket Server",
    "timestamp": "2023-12-31T23:59:59.000Z",
    "connections": {
        "total": 10,
        "devices": 5,
        "users": 5
    },
    "rooms": ["device_DEV_001", "device_DEV_002"]
}
```

### 9.2 在线设备列表

**接口地址**: `http://localhost:3001/devices`

**请求方式**: GET

**响应示例**:
```json
{
    "success": true,
    "devices": [
        {
            "device_id": "DEV_D10CC325258AF761",
            "device_type": "android",
            "connected_at": "2023-12-31T23:59:59.000Z",
            "last_heartbeat": "2023-12-31T23:59:59.000Z"
        }
    ],
    "total": 1
}
```

## 10. 第三方APP集成指南

### 10.1 集成流程

1. **获取微信小程序配置**
   - 申请微信小程序AppID和AppSecret
   - 配置服务器域名白名单

2. **实现用户登录**
   - 调用微信登录接口获取Token
   - 保存Token用于后续API调用

3. **设备交互**
   - 扫描设备二维码获取device_id
   - 调用设备相关API获取奖品信息

4. **支付流程**
   - 创建支付订单
   - 调用微信支付
   - 处理支付回调

5. **实时通信**
   - 建立WebSocket连接
   - 监听抽奖结果广播

### 10.2 移动端最佳实践

#### 10.2.1 网络请求封装

```javascript
// 请求拦截器
const request = {
    baseURL: 'https://yiqilishi.com.cn/',
    apiURL: 'https://yiqilishi.com.cn/api/',
    adminURL: 'https://yiqilishi.com.cn/gWRGDVqZTd.php',
    
    // 通用请求方法
    async call(params, needAuth = false) {
        const url = `${this.adminURL}?${new URLSearchParams(params)}`;
        const headers = {
            'Content-Type': 'application/json'
        };
        
        // 添加认证头
        if (needAuth) {
            const token = this.getToken();
            if (token) {
                headers['Authorization'] = `Bearer ${token}`;
            }
        }
        
        const response = await fetch(url, {
            method: 'POST',
            headers,
            body: JSON.stringify(data)
        });
        
        return response.json();
    },
    
    // API模块请求方法
    async apiCall(endpoint, data = {}, method = 'GET') {
        const url = `${this.apiURL}${endpoint}`;
        const options = {
            method,
            headers: {
                'Content-Type': 'application/json'
            }
        };
        
        if (method === 'POST') {
            options.body = JSON.stringify(data);
        } else if (method === 'GET' && Object.keys(data).length > 0) {
            url += '?' + new URLSearchParams(data);
        }
        
        const response = await fetch(url, options);
        return response.json();
    },
    
    // Token管理
    getToken() {
        return localStorage.getItem('api_token');
    },
    
    setToken(token) {
        localStorage.setItem('api_token', token);
    }
};
```

#### 10.2.2 错误处理

```javascript
// 统一错误处理
function handleApiError(response) {
    switch(response.code) {
        case 1:
            return response.data;
        case 0:
            throw new Error(response.msg || '操作失败');
        case -1:
            throw new Error('参数错误');
        case -2:
            // Token过期，重新登录
            this.redirectToLogin();
            throw new Error('登录已过期');
        default:
            throw new Error('未知错误');
    }
}
```

#### 10.2.3 WebSocket连接管理

```javascript
class WebSocketManager {
    constructor(url) {
        this.url = url;
        this.socket = null;
        this.reconnectAttempts = 0;
        this.maxReconnectAttempts = 5;
    }
    
    connect() {
        this.socket = io(this.url);
        
        this.socket.on('connect', () => {
            console.log('WebSocket连接成功');
            this.reconnectAttempts = 0;
        });
        
        this.socket.on('disconnect', () => {
            console.log('WebSocket连接断开');
            this.reconnect();
        });
        
        this.socket.on('lottery_result', (data) => {
            // 处理抽奖结果
            this.handleLotteryResult(data);
        });
    }
    
    reconnect() {
        if (this.reconnectAttempts < this.maxReconnectAttempts) {
            this.reconnectAttempts++;
            setTimeout(() => {
                this.connect();
            }, 1000 * this.reconnectAttempts);
        }
    }
}
```

### 10.3 安全注意事项

1. **Token安全**
   - Token应安全存储，避免明文保存
   - 定期检查Token有效期并刷新
   - 退出登录时清除Token

2. **数据验证**
   - 客户端和服务端都要进行参数验证
   - 敏感操作需要二次验证

3. **网络安全**
   - 生产环境必须使用HTTPS
   - 实施请求频率限制
   - 记录关键操作日志

## 11. API响应格式规范

### 11.1 统一响应格式

所有API接口都遵循统一的响应格式：

```json
{
    "code": 1,           // 状态码：1=成功，0=失败，-1=参数错误，-2=权限不足
    "msg": "操作成功",    // 响应消息
    "time": "1759304812", // 服务器时间戳（可选）
    "data": {}           // 响应数据，失败时为null
}
```

### 11.2 状态码说明

| 状态码 | 说明 |
|--------|------|
| 1 | 操作成功 |
| 0 | 操作失败 |
| -1 | 参数错误 |
| -2 | 权限不足 |
| 401 | 未授权（需要登录） |

### 11.3 实际测试结果

根据API测试，以下接口已验证响应格式正确：

1. **奖品列表接口** (`api/prizeapi/list`)
   - 正确返回统一格式
   - 设备未绑定配置时返回code=0的错误信息

2. **设备注册接口** (`api/device/register`)
   - 正确返回统一格式
   - 成功时返回code=1

3. **设备分润配置接口** (`api/device/profitconfig`)
   - 正确返回统一格式
   - 成功时返回lottery_amounts数组

4. **微信登录接口** (`api/wechat/login`)
   - 正确返回统一格式
   - 参数无效时返回code=0的错误信息

5. **二维码生成接口** (`api/qrcode/generate`)
   - 正确返回统一格式
   - 成功时返回完整的二维码信息

6. **支付订单创建接口** (`api/pay/create`)
   - 需要授权，未授权时返回401状态码

### 11.4 错误处理示例

```json
// 参数错误
{
    "code": 0,
    "msg": "缺少设备码/核销码参数",
    "time": "1759304773",
    "data": null
}

// 业务逻辑错误
{
    "code": 0,
    "msg": "该设备未绑定默认分润配置（0.01元专区），无法获取奖品",
    "data": null
}

// 授权错误
HTTP 401 Unauthorized
```

## 12. 注意事项

### 12.1 字符编码
- 所有接口统一使用UTF-8编码
- 数据库字符集：utf8mb4_general_ci
- 确保导入导出时字符集一致

### 12.2 安全规范
- 所有用户输入必须进行验证和过滤
- 敏感信息通过环境变量获取
- 使用事务处理确保数据一致性

### 12.3 性能优化
- 合理使用缓存机制
- 避免N+1查询问题
- 大数据量查询使用分页

### 12.4 WebSocket连接
- 支持断线重连机制
- 定期发送心跳包保持连接
- 异常断开时及时清理资源

## 13. 开发环境

- **PHP版本**: 7.4.3nts
- **MySQL版本**: 5.7.26
- **框架**: ThinkPHP 5.1
- **WebSocket**: Socket.IO + Node.js
- **入口文件**: gWRGDVqZTd.php

## 14. 联系方式

如有问题请参考系统开发规范文档或联系开发团队。

---

**更新日志**:
- 2024-01-01: 添加第三方APP对接认证机制
- 2024-01-01: 补充支付、订单、二维码生成等API接口
- 2024-01-01: 添加移动端集成指南和最佳实践
- 2024-01-01: 完善错误处理和安全注意事项
 
---

## 附录A：代码生成的 API 列表与分类（同步线上/本地差异）

本附录基于当前代码路由自动汇总，来源于 `application/route.php` 与 `application/api/route.php`，用于避免文档与代码不一致导致的混淆。

- 统计时间：以当前仓库版本为准
- 路由总数：65（含条件/调试路由）

**路径基准**
- 本地 API：`http://127.0.0.1:8000/index.php/api/`
- 线上 API：`https://yiqilishi.com.cn/index.php/api/`
- 后台固定入口：`https://yiqilishi.com.cn/gWRGDVqZTd.php/index/login`（仅后台；请勿用于 API）

**分类与接口（带计数）**
- WeChat（2）
  - `api/wechat/login` POST
  - `api/wechat/userinfo` GET
- MiniQrcode（5，含兼容/调试）
  - `api/minicode/generate` POST（标准）
  - `minicode/generate` POST（兼容，无前缀）
  - `api/minicode/test` GET（调试，仅 `app_debug`）
  - `minicode/test` GET（兼容+调试，仅 `app_debug`）
  - `minicode/demo` POST（旧版演示，兼容保留）
- Pay（4，含条件）
  - `api/pay/create` POST
  - `api/pay/query` POST
  - `api/pay/notify` POST（无需Token）
  - `api/pay/mockNotify` POST（条件：`pay.test_mode` 或 `app_debug`）
- Debug（4，仅调试）
  - `api/debug/profits` GET
  - `api/debug/orders` GET
  - `api/debug/createorder` POST
  - `api/debug/ordercolumns` GET
- QrBind（3）
  - `api/qrbind/list` GET
  - `api/qrbind/bind` POST
  - `api/qrbind/unbind` POST
- Agent（9，含兼容别名）
  - 直达：`api/setAgent` POST，`api/getAgentInfo` GET，`api/verifyOrder` POST，`api/getVerificationRecords` GET
  - 兼容：`api/agent/setAgent` POST，`api/agent/getAgentInfo` GET，`api/agent/verifyOrder` POST，`api/agent/getVerificationRecords` GET
  - 管理员接口：`api/admin/bindwechat` POST
- Orders（1，历史兼容）
  - `api/orders/verify` POST（兼容 `/index.php/api/orders/verify`）
- Device（18，含多别名）
  - `api/device/register` POST
  - `api/device/info/:device_id` GET
  - `api/device/list` GET
  - `api/device/start_game` POST
  - `api/device/init` GET
  - `api/device/heartbeat` POST
  - `api/device/profitconfig` GET
  - `api/device/profitconfigdetail` GET
  - `api/device/currentConfig` GET
  - `api/device/profitprizes` GET
  - `api/device/smartLottery` POST
  - `api/device/roundLottery` POST
  - `api/device/randomLottery` POST
  - 分享内容多别名（均映射至 `Device/shareContent`）：
    - `api/device/shareContent` GET
    - `api/device/sharecontent` GET
    - `api/device/share_content` GET
    - `api/device/ShareContent` GET
- Withdraw（3）
  - `api/withdraw/records` GET
  - `api/withdraw/pending` GET
  - `api/withdraw/updateStatus` POST
- Transfer（3，含条件）
  - `api/transfer/health` GET
  - `api/transfertest/create` POST（条件：`pay.test_mode` 或 `app_debug`）
  - `api/transfertest/query` POST（条件：`pay.test_mode` 或 `app_debug`）
- Lottery（5）
  - `api/lottery/scan` POST
  - `api/lottery/result` GET
  - `api/lottery/records` GET
  - `api/lottery/stats` GET
  - `api/lottery/recent` GET
- Qrcode（4，含重复/别名）
  - `api/Qrcode/generate` POST（api前缀）
  - `api/Qrcode/getDeviceQr` GET（api前缀）
  - `api/Qrcode/verify` GET（api前缀）
  - `Qrcode/generate` POST（无前缀兼容，重复映射）
- Prizeapi（5）
  - `api/prizeapi/list` GET
  - `api/prizeapi/list_fenrun` GET
  - `api/prizeapi/detail` GET
  - `api/prizeapi/random` GET
  - `api/prizeapi/stats` GET
- Jiangpin（1）
  - `api/jiangpin/getJiangpinList` GET

**别名/重复说明**
- `agent/*` 与无前缀的 `setAgent/getAgentInfo/...` 为同功能兼容映射。
- `minicode/generate` 与 `api/minicode/generate` 互为兼容；`minicode/test` 为调试专用。
- `Qrcode/generate` 与 `api/Qrcode/generate` 为重复（兼容访问）；推荐使用 `api/` 版本。
- `device/shareContent` 系列提供大小写/下划线兼容的多路由别名，均指向同一控制器方法。

**访问规范（再次强调）**
- 后台固定入口仅用于后台：`/gWRGDVqZTd.php/index/login`
- API 必须走：`/index.php/api/...`（或经重写 `/api/...`）
- 调试/测试接口仅在 `app_debug=true` 或 `pay.test_mode=true` 时开放。

<!-- AUTO_GENERATED_API_START -->
### 附录A（自动生成）API接口清单
- 总数: 109（已根据参数隐藏调试/测试接口）
- 生成时间: 2025-10-10 07:28:23

- 分类 `admin`（admin）：共 2 个
  - `POST` `admin/bindwechat` -> `Agent/bindwechat`
  - `POST` `admin/bindwechat` -> `Agent/bindwechat`
- 分类 `agent`（agent）：共 8 个
  - `POST` `agent/setAgent` -> `Agent/setAgent`
  - `GET` `agent/getAgentInfo` -> `Agent/getAgentInfo`
  - `POST` `agent/verifyOrder` -> `Agent/verifyOrder`
  - `GET` `agent/getVerificationRecords` -> `Agent/getVerificationRecords`
  - `POST` `agent/setAgent` -> `Agent/setAgent`
  - `GET` `agent/getAgentInfo` -> `Agent/getAgentInfo`
  - `POST` `agent/verifyOrder` -> `Agent/verifyOrder`
  - `GET` `agent/getVerificationRecords` -> `Agent/getVerificationRecords`
- 分类 `api`（api）：共 1 个
  - `POST` `api/minicode/generate` -> `api/MiniQrcode/generate`
- 分类 `device`（device）：共 34 个
  - `POST` `device/register` -> `device/register`
  - `GET` `device/info/:device_id` -> `device/info`
  - `GET` `device/list` -> `api/device/lists`
  - `POST` `device/start_game` -> `api/device/start_game`
  - `GET` `device/init` -> `Device/init`
  - `POST` `device/heartbeat` -> `Device/heartbeat`
  - `GET` `device/profitconfig` -> `Device/profitconfig`
  - `GET` `device/profitconfigdetail` -> `Device/profitconfigdetail`
  - `GET` `device/currentConfig` -> `Device/currentConfig`
  - `GET` `device/profitprizes` -> `Device/profitprizes`
  - `POST` `device/smartLottery` -> `Device/smartLottery`
  - `POST` `device/roundLottery` -> `Device/roundLottery`
  - `POST` `device/randomLottery` -> `Device/randomLottery`
  - `GET` `device/shareContent` -> `Device/shareContent`
  - `GET` `device/sharecontent` -> `Device/shareContent`
  - `GET` `device/share_content` -> `Device/shareContent`
  - `GET` `device/ShareContent` -> `Device/shareContent`
  - `POST` `device/register` -> `device/register`
  - `GET` `device/info/:device_id` -> `device/info`
  - `GET` `device/list` -> `api/device/lists`
  - `POST` `device/start_game` -> `api/device/start_game`
  - `GET` `device/init` -> `Device/init`
  - `POST` `device/heartbeat` -> `Device/heartbeat`
  - `GET` `device/profitconfig` -> `Device/profitconfig`
  - `GET` `device/profitconfigdetail` -> `Device/profitconfigdetail`
  - `GET` `device/currentConfig` -> `Device/currentConfig`
  - `GET` `device/profitprizes` -> `Device/profitprizes`
  - `POST` `device/smartLottery` -> `Device/smartLottery`
  - `POST` `device/roundLottery` -> `Device/roundLottery`
  - `POST` `device/randomLottery` -> `Device/randomLottery`
  - `GET` `device/shareContent` -> `Device/shareContent`
  - `GET` `device/sharecontent` -> `Device/shareContent`
  - `GET` `device/share_content` -> `Device/shareContent`
  - `GET` `device/ShareContent` -> `Device/shareContent`
- 分类 `getAgentInfo`（getAgentInfo）：共 2 个
  - `GET` `getAgentInfo` -> `Agent/getAgentInfo`
  - `GET` `getAgentInfo` -> `Agent/getAgentInfo`
- 分类 `getVerificationRecords`（getVerificationRecords）：共 2 个
  - `GET` `getVerificationRecords` -> `Agent/getVerificationRecords`
  - `GET` `getVerificationRecords` -> `Agent/getVerificationRecords`
- 分类 `jiangpin`（jiangpin）：共 1 个
  - `GET` `jiangpin/getJiangpinList` -> `Jiangpin/getJiangpinList`
- 分类 `lottery`（lottery）：共 10 个
  - `POST` `lottery/scan` -> `Lottery/scan`
  - `GET` `lottery/result` -> `Lottery/result`
  - `GET` `lottery/records` -> `Lottery/records`
  - `GET` `lottery/stats` -> `Lottery/stats`
  - `GET` `lottery/recent` -> `Lottery/recent`
  - `POST` `lottery/scan` -> `Lottery/scan`
  - `GET` `lottery/result` -> `Lottery/result`
  - `GET` `lottery/records` -> `Lottery/records`
  - `GET` `lottery/stats` -> `Lottery/stats`
  - `GET` `lottery/recent` -> `Lottery/recent`
- 分类 `minicode`（minicode）：共 3 个
  - `POST` `minicode/demo` -> `minicode/demo`
  - `POST` `minicode/generate` -> `api/MiniQrcode/generate`
  - `POST` `minicode/generate` -> `MiniQrcode/generate`
- 分类 `orders`（orders）：共 2 个
  - `POST` `orders/verify` -> `Orders/verify`
  - `POST` `orders/verify` -> `Orders/verify`
- 分类 `pay`（pay）：共 6 个
  - `POST` `pay/create` -> `pay/create`
  - `POST` `pay/query` -> `pay/query`
  - `POST` `pay/notify` -> `pay/notify`
  - `POST` `pay/create` -> `pay/create`
  - `POST` `pay/query` -> `pay/query`
  - `POST` `pay/notify` -> `pay/notify`
- 分类 `prizeapi`（prizeapi）：共 10 个
  - `GET` `prizeapi/list` -> `Prizeapi/list`
  - `GET` `prizeapi/list_fenrun` -> `Prizeapi/list_fenrun`
  - `GET` `prizeapi/detail` -> `Prizeapi/detail`
  - `GET` `prizeapi/random` -> `Prizeapi/random`
  - `GET` `prizeapi/stats` -> `Prizeapi/stats`
  - `GET` `prizeapi/list` -> `Prizeapi/list`
  - `GET` `prizeapi/list_fenrun` -> `Prizeapi/list_fenrun`
  - `GET` `prizeapi/detail` -> `Prizeapi/detail`
  - `GET` `prizeapi/random` -> `Prizeapi/random`
  - `GET` `prizeapi/stats` -> `Prizeapi/stats`
- 分类 `qrbind`（qrbind）：共 6 个
  - `GET` `qrbind/list` -> `api/QrBind/listWechatUsers`
  - `POST` `qrbind/bind` -> `api/QrBind/bindByAdminId`
  - `POST` `qrbind/unbind` -> `api/QrBind/unbindByAdminId`
  - `GET` `qrbind/list` -> `api/QrBind/listWechatUsers`
  - `POST` `qrbind/bind` -> `api/QrBind/bindByAdminId`
  - `POST` `qrbind/unbind` -> `api/QrBind/unbindByAdminId`
- 分类 `qrcode`（qrcode）：共 8 个
  - `POST` `qrcode/generate` -> `api/Qrcode/generate`
  - `GET` `qrcode/getDeviceQr` -> `api/Qrcode/getDeviceQr`
  - `POST` `qrcode/generate` -> `Qrcode/generate`
  - `GET` `qrcode/verify` -> `Qrcode/verify`
  - `POST` `qrcode/generate` -> `Qrcode/generate`
  - `GET` `qrcode/getDeviceQr` -> `Qrcode/getDeviceQr`
  - `POST` `qrcode/generate` -> `Qrcode/generate`
  - `GET` `qrcode/verify` -> `Qrcode/verify`
- 分类 `setAgent`（setAgent）：共 2 个
  - `POST` `setAgent` -> `Agent/setAgent`
  - `POST` `setAgent` -> `Agent/setAgent`
- 分类 `transfer`（transfer）：共 2 个
  - `GET` `transfer/health` -> `transferhealth/status`
  - `GET` `transfer/health` -> `transferhealth/status`
- 分类 `verifyOrder`（verifyOrder）：共 2 个
  - `POST` `verifyOrder` -> `Agent/verifyOrder`
  - `POST` `verifyOrder` -> `Agent/verifyOrder`
- 分类 `wechat`（wechat）：共 4 个
  - `POST` `wechat/login` -> `wechat/login`
  - `GET` `wechat/userinfo` -> `wechat/userinfo`
  - `POST` `wechat/login` -> `wechat/login`
  - `GET` `wechat/userinfo` -> `wechat/userinfo`
- 分类 `withdraw`（withdraw）：共 4 个
  - `GET` `withdraw/records` -> `Withdraw/records`
  - `GET` `withdraw/pending` -> `Withdraw/pending`
  - `GET` `withdraw/records` -> `Withdraw/records`
  - `GET` `withdraw/pending` -> `Withdraw/pending`

> 说明：本清单由脚本自动生成。传入 \`--include-debug\` 可包含调试/测试接口。
<!-- AUTO_GENERATED_API_END -->
