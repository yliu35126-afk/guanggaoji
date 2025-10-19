《WSL 环境下 FastAdmin 三端联动配置模板.md》固定版（仅含通过项，不得更改；新增条目须先验证）

> 固定规则：HTTP统一 `index.php/api/`；WebSocket统一 `/socket.io/`；管理入口 `gWRGDVqZTd.php` 不用于API。

# ===== FastAdmin 环境配置头 =====
ENV_MODE: local
# 说明：仅记录已验证可用的 local 条目；未验证内容不写入规范
# =================================

一、已验证访问路径（local）
- API 基址：`http://localhost:8000/index.php/api/`
- WebSocket：`ws://localhost:3001/socket.io/`

二、已验证接口与端点（local）
- `POST /index.php/api/device/register` → 200 OK（`device_id=DEV_TEST_DEFAULT`）
- `GET /index.php/api/device/profitconfig?device_id=DEV_TEST_DEFAULT` → 200 OK
- `GET http://localhost:3001/health` → 200 OK
- `GET http://localhost:3001/socket.io/?EIO=4&transport=polling` → 200 OK（返回 `sid`、`pingInterval`）

三、验证命令示例与返回摘要
- 注册：`Invoke-WebRequest -Method POST http://localhost:8000/index.php/api/device/register -Body (@{ device_id = "DEV_TEST_DEFAULT" } | ConvertTo-Json) -ContentType application/json` → 200 JSON
- 分润：`Invoke-WebRequest -Method GET http://localhost:8000/index.php/api/device/profitconfig?device_id=DEV_TEST_DEFAULT` → 200 JSON
- WS健康：`Invoke-WebRequest -Method GET http://localhost:3001/health` → 200 JSON
- WS握手：`Invoke-WebRequest -Method GET http://localhost:3001/socket.io/?EIO=4&transport=polling` → 200 text（含 `sid`）

四、统一规则（仅限已验证项）
- 本地 HTTP 入口统一使用 `index.php/api/`
- WebSocket 路径固定 `/socket.io/`，与 HTTP API 分离

五、补充与扩展流程
- 新增条目必须先在本地或线上验证通过，再追加到第二节“已验证接口与端点”
- 线上环境条目（如域名、反代路径）仅在验证后写入；当前未收录

版本：v2.1（已验证版）
更新时间：2025-10-18
维护人：控局者（大哥）