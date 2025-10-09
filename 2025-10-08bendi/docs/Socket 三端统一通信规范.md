一、总体架构说明
模块	说明
服务端	backend/websocket/server.js 提供 Socket.IO 服务，监听端口 3001，路径固定 /socket.io/，支持 CORS。
Nginx 反向代理	对外暴露统一入口 wss://yiqilishi.com.cn/im/socket.io/，反代至本地 http://127.0.0.1:3001/socket.io/。
Android 设备端	使用 io.socket:socket.io-client:2.1.0，通过配置常量控制连接路径。
后台管理端（Web）	通过 Socket.IO JS 客户端连接同一地址，监听设备状态与抽奖事件。
微信小程序端	使用原生 wx.connectSocket 或第三方封装，维持 WebSocket 连接与事件交互。
二、统一通信地址规范
环境	协议	地址	端口	路径	说明
本地调试	ws	127.0.0.1	3001	/socket.io/	直连 Node 服务，不经 Nginx
线上生产	wss	yiqilishi.com.cn	443	/im/socket.io/	经 Nginx 转发至 3001 端口

⚠️ 线上仅通过 Nginx 反代暴露 /im/socket.io/，Node 不启用 SSL。

三、各端配置规范
1️⃣ Android 端

文件位置：

app/src/main/java/.../NetworkConfig.kt


示例：

object NetworkConfig {
    // 生产环境
    const val SOCKET_BASE_URL = "wss://yiqilishi.com.cn"
    const val SOCKET_PATH = "/im/socket.io/"

    // 本地调试（仅开发时启用）
    // const val SOCKET_BASE_URL = "http://127.0.0.1:3001"
    // const val SOCKET_PATH = "/socket.io/"
}


初始化示例：

val opts = IO.Options().apply {
    path = NetworkConfig.SOCKET_PATH
    reconnection = true
}
socket = IO.socket(NetworkConfig.SOCKET_BASE_URL, opts)

2️⃣ 微信小程序端

文件位置：

weixin/miniprogram/config/environment.js


配置示例：

module.exports = {
  // 生产环境
  websocketUrl: "wss://yiqilishi.com.cn/im/socket.io/",
  // 本地调试
  // websocketUrl: "ws://127.0.0.1:3001/socket.io/"
};


连接示例：

const socketTask = wx.connectSocket({
  url: environment.websocketUrl,
  protocols: ['websocket'],
});


心跳机制：
保持每 30 秒发送 "2" 并监听 "3" 响应。

3️⃣ 后台管理 Web 端

文件位置：

test/test_websocket_device_register.js


示例：

const io = require('socket.io-client');
const socket = io('wss://yiqilishi.com.cn', {
  path: '/im/socket.io/',
  transports: ['websocket', 'polling']
});

socket.on('connect', () => console.log('connected'));
socket.on('device_status_update', data => console.log(data));

四、Nginx 配置规范

配置文件：

/www/server/panel/vhost/nginx/yiqilishi.com.cn.conf


核心段：

# WebSocket 反代配置
location /im/socket.io/ {
    proxy_pass http://127.0.0.1:3001/socket.io/;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_cache_bypass $http_upgrade;
    proxy_read_timeout 86400;
    proxy_send_timeout 86400;
}


验证命令：

curl -I https://yiqilishi.com.cn/im/socket.io/


返回 400 Bad Request 属正常行为（说明反代通畅）。

五、服务端关键逻辑

文件： backend/websocket/server.js

const io = require('socket.io')(server, {
  cors: {
    origin: '*',
    methods: ['GET', 'POST']
  },
  path: '/socket.io/' // 固定，Nginx反代时不改
});

// 房间按设备划分
io.on('connection', socket => {
  socket.on('device_register', data => {
    const room = `device_${data.device_id}`;
    socket.join(room);
    socket.emit('device_registered', { ok: true });
  });
});

六、统一事件流规范
来源	事件	方向	说明
设备端	device_register	→ 服务端	注册设备，进入房间
服务端	device_registered	← 设备端	返回注册成功状态
小程序端	user_join	→ 服务端	用户加入设备房间
服务端	joined_device	← 用户端	确认加入成功
服务端广播	lottery_result / device_status_update	→ 所有房间成员	广播状态、结果
后台管理	order_update	→ 指定设备房间	通知设备同步数据
七、调试与联调建议（更新）
操作	方法
查看当前连接数	curl http://127.0.0.1:3001/status
启动本地设备模拟	$env:WS_URL='http://127.0.0.1:3001'; node websocket/self_test.js
小程序模拟连接	通过 app.ts 中 environment.websocketUrl
后台监听广播	查看浏览器控制台或 pm2 logs websocket
本地测试地址	http://127.0.0.1:3001/socket.io/
线上测试地址	https://yiqilishi.com.cn/im/socket.io/
八、统一规则与注意事项

路径统一：所有线上环境使用 /im/socket.io/，本地使用 /socket.io/。

协议区分：线上 wss://，本地 ws://。

Node 不启用 SSL，SSL 仅由 Nginx 终止。

Nginx 必须反代到 /socket.io/ 路径，不可改为 /im/socket.io/。

设备端与用户端事件命名 全部小写、下划线分隔。

广播房间命名规则：device_<device_id>，服务端统一维护。

测试 400 返回属正常：curl /socket.io/ 只触发握手校验。

本地 API 路径说明：
- 内置 PHP Server 使用 `index.php/api` 作为入口；`api.php/*` 在本地会返回 404。
- 统一推荐在本地与文档中使用 `http://127.0.0.1:8000/index.php/api` 作为 HTTP 基址。

跨域 (CORS)：origin: * 已在服务端允许。

数据库错误不影响 socket 连接，仅影响业务数据交互。

日志位置：pm2 logs websocket。

九、健康检测接口（建议）

添加到 server.js：

app.get('/status', (req, res) => {
  res.json({ status: 'ok', clients: io.engine.clientsCount });
});


命令验证：

curl http://127.0.0.1:3001/status


返回：

{"status":"ok","clients":5}

十、版本与参考
模块	版本	路径
Node.js	≥ v18	/usr/bin/node
Socket.IO Server	4.x	backend/websocket/server.js
Socket.IO Client (Android)	2.1.0	io.socket:socket.io-client:2.1.0
PM2	5.x	全局进程守护
Nginx	1.24+	/www/server/nginx

最后更新： 2025-10-06
作者： 控局者（大哥）
用途： 本规范适用于 “一起来识” 平台全端 Socket 通信统一标准。