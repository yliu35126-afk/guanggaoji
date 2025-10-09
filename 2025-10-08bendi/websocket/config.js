// 🎯 线上环境配置 - 三端统一
const PORT = parseInt(process.env.PORT || '3001', 10);

// 允许通过环境变量追加或覆盖 CORS Origin，用于联调/测试
const EXTRA_ORIGIN = (process.env.EXTRA_CORS_ORIGIN || '').trim();
const CORS_ORIGINS_ENV = (process.env.CORS_ORIGINS || '').trim(); // 逗号分隔覆盖

// 线上环境统一配置
const config = {
  port: PORT,
  // 开发环境：API 模块走 index.php 入口（admin 入口 gWRGDVqZTd.php 仅用于后台）
  apiBaseUrl: 'https://yiqilishi.com.cn/index.php/api',
  // 默认允许的来源，可通过 CORS_ORIGINS 覆盖或 EXTRA_CORS_ORIGIN 追加
  corsOrigins: (() => {
    let list = [
      'https://yiqilishi.com.cn',
      'http://localhost:8000',
      'http://127.0.0.1:8000',
      // 本地联调：允许通过局域网IP访问
      'http://192.168.1.2:8000',
      'http://192.168.1.2:3001',
      // 微信小程序调试端的默认 Origin
      'https://servicewechat.com'
    ];

    if (CORS_ORIGINS_ENV) {
      list = CORS_ORIGINS_ENV.split(',').map(s => s.trim()).filter(Boolean);
    }
    if (EXTRA_ORIGIN) {
      list.push(EXTRA_ORIGIN);
    }
    // 去重
    return Array.from(new Set(list));
  })(),
  database: {
    host: '127.0.0.1',
    user: '202510042239',
    password: '202510042239',
    // 本地环境指向已有的 FastAdmin 数据库
    database: '202510042239'
  },
  // Socket.IO 稳定性参数（可用环境变量覆盖）
  socketOptions: {
    pingInterval: parseInt(process.env.PING_INTERVAL_MS || '25000', 10),
    pingTimeout: parseInt(process.env.PING_TIMEOUT_MS || '120000', 10),
    transports: ['websocket', 'polling'],
    allowEIO3: true,
    perMessageDeflate: false,
    connectionStateRecovery: {
      maxDisconnectionDuration: parseInt(process.env.RECOVERY_MAX_MS || '120000', 10),
      skipMiddlewares: true
    }
  },
  // 是否启用向 PHP 接口的心跳/上线/离线回调
  enablePhpHeartbeatCallback: true,
  // 是否启用 Node 直连数据库的心跳/上线/离线写库
  enableNodeDirectHeartbeatWrite: (
    process.env.ENABLE_NODE_HEARTBEAT_WRITE === 'true' ||
    process.env.ENABLE_NODE_HEARTBEAT_WRITE === '1' ||
    true // 默认开启，做到“即装即见”，可由环境变量关闭
  ),
  // PHP 心跳接口路径（基于 apiBaseUrl）
  heartbeatEndpoint: '/device/heartbeat',
  // 心跳最小写库间隔（秒），用于降低数据库压力
  heartbeatMinWriteIntervalSeconds: parseInt(process.env.HEARTBEAT_WRITE_INTERVAL || '30', 10),
  // 心跳离线判定阈值（秒），超过阈值视为离线，用于巡检清理
  heartbeatOfflineTimeoutSeconds: parseInt(process.env.HEARTBEAT_OFFLINE_TIMEOUT || '300', 10),
  // 巡检间隔（秒），周期性扫描长时间无心跳的连接
  heartbeatSweepIntervalSeconds: parseInt(process.env.HEARTBEAT_SWEEP_INTERVAL || '60', 10),
  // 心跳超时是否强制断开：生产默认开启，开发默认关闭，可被环境变量覆盖
  heartbeatEnforceDisconnect: (
    process.env.HEARTBEAT_ENFORCE_DISCONNECT === 'true' ||
    process.env.HEARTBEAT_ENFORCE_DISCONNECT === '1' ||
    (
      (typeof process.env.HEARTBEAT_ENFORCE_DISCONNECT === 'undefined' || process.env.HEARTBEAT_ENFORCE_DISCONNECT === '') &&
      (process.env.NODE_ENV && process.env.NODE_ENV !== 'development')
    )
  )
};

console.log('🌍 WebSocket服务器环境: 线上');
console.log(`🚀 端口: ${config.port}`);
console.log(`🔗 API地址: ${config.apiBaseUrl}`);
console.log(`✅ 允许的Origin: ${config.corsOrigins.join(', ')}`);

module.exports = {
  port: config.port,
  apiBaseUrl: config.apiBaseUrl,
  corsOrigins: config.corsOrigins,
  database: config.database,
  socketOptions: config.socketOptions,
  enablePhpHeartbeatCallback: config.enablePhpHeartbeatCallback,
  enableNodeDirectHeartbeatWrite: config.enableNodeDirectHeartbeatWrite,
  heartbeatEndpoint: config.heartbeatEndpoint
  ,
  heartbeatMinWriteIntervalSeconds: config.heartbeatMinWriteIntervalSeconds,
  heartbeatOfflineTimeoutSeconds: config.heartbeatOfflineTimeoutSeconds,
  heartbeatSweepIntervalSeconds: config.heartbeatSweepIntervalSeconds,
  heartbeatEnforceDisconnect: config.heartbeatEnforceDisconnect
};