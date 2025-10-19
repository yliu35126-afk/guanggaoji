// 加载环境变量配置
require('dotenv').config();

// 环境模式（local/test/prod），默认为 prod（线上环境）
const ENV_MODE = (process.env.ENV_MODE || 'prod').trim();

// 🎯 本地/线上环境配置 - 三端统一
// 优先使用 WS_PORT，避免与其他进程使用的通用 PORT 变量（如 [cache] 的 6379）发生冲突
const WS_PORT = parseInt(process.env.WS_PORT || process.env.PORT || (ENV_MODE === 'local' ? '3001' : '3001'), 10);
const API_HOST = process.env.API_HOST || '127.0.0.1';
const API_PORT = process.env.API_PORT || '8000';
// 统一使用 index.php/api 入口，避免未配置重写时 404/端口错误
const API_BASE_URL = process.env.API_BASE_URL || (
  ENV_MODE === 'local'
    ? `http://${API_HOST}:${API_PORT}/index.php/api`
    : 'https://yiqilishi.com.cn/index.php/api'
);

// 允许通过环境变量追加或覆盖 CORS Origin，用于联调/测试
const EXTRA_ORIGIN = (process.env.EXTRA_CORS_ORIGIN || '').trim();
const CORS_ORIGINS_ENV = (process.env.CORS_ORIGINS || '').trim(); // 逗号分隔覆盖

// 统一配置
const config = {
  port: WS_PORT,
  // API地址：优先使用环境变量，本地开发时回退到默认值
  apiBaseUrl: API_BASE_URL,
  // 默认允许的来源：本地模式仅允许本机与局域网；可用环境变量覆盖
  corsOrigins: (() => {
    // 如果通过环境变量明确指定，则完全覆盖
    if (CORS_ORIGINS_ENV) {
      return Array.from(new Set(CORS_ORIGINS_ENV.split(',').map(s => s.trim()).filter(Boolean)));
    }
    let list;
    if (ENV_MODE === 'local') {
      list = [
        `http://localhost:${API_PORT}`,
        `http://127.0.0.1:${API_PORT}`,
        `http://192.168.1.3:${API_PORT}`,
        // 微信小程序调试端的默认 Origin
        'https://servicewechat.com'
      ];
    } else {
      // 非local模式：允许 3 子域与主域，兼容 http/https
      list = [
        'https://3.yiqilishi.com.cn',
        'http://3.yiqilishi.com.cn',
        'https://yiqilishi.com.cn',
        'https://servicewechat.com'
      ];
    }
    if (EXTRA_ORIGIN) {
      list.push(EXTRA_ORIGIN);
    }
    return Array.from(new Set(list));
  })(),
  database: {
    host: process.env.DB_HOST || '127.0.0.1',
    user: process.env.DB_USER || 'beifenxianshang',
    password: process.env.DB_PASSWORD || 'beifenxianshang',
    // 修正数据库名称
    database: process.env.DB_NAME || 'beifenxianshang'
  },
  // Socket.IO 稳定性参数（可用环境变量覆盖）
  socketOptions: {
    pingInterval: parseInt(process.env.PING_INTERVAL_MS || '25000', 10),
    pingTimeout: parseInt(process.env.PING_TIMEOUT_MS || '120000', 10),
    transports: ['websocket'],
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
  // 抽奖结果统一回调接口路径（基于 apiBaseUrl）
  lotteryCallbackEndpoint: '/lottery/callback',
  // 预约占位时长（秒）
  reservationSeconds: parseInt(process.env.RESERVATION_SECONDS || '30', 10),
  // 进度态超时（秒），用于前端展示“超时”并提供重试/退款
  progressTimeoutSeconds: parseInt(process.env.PROGRESS_TIMEOUT_SECONDS || '60', 10),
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
      (ENV_MODE !== 'local')
    )
  )
};

console.log(`🌍 WebSocket服务器环境: ${ENV_MODE}`);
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
  heartbeatEndpoint: config.heartbeatEndpoint,
  lotteryCallbackEndpoint: config.lotteryCallbackEndpoint,
  reservationSeconds: config.reservationSeconds,
  progressTimeoutSeconds: config.progressTimeoutSeconds,
  heartbeatMinWriteIntervalSeconds: config.heartbeatMinWriteIntervalSeconds,
  heartbeatOfflineTimeoutSeconds: config.heartbeatOfflineTimeoutSeconds,
  heartbeatSweepIntervalSeconds: config.heartbeatSweepIntervalSeconds,
  heartbeatEnforceDisconnect: config.heartbeatEnforceDisconnect,
  // 新设备自动绑定：local 默认开启，prod 通过环境变量控制
  autoBindNewDevice: (
    process.env.AUTO_BIND_NEW_DEVICE === 'true' ||
    process.env.AUTO_BIND_NEW_DEVICE === '1' ||
    (ENV_MODE === 'local')
  ),
  autoBindDefaultConfigId: parseInt(process.env.AUTO_BIND_CONFIG_ID || '26', 10)
};