// 🎯 线上环境配置 - 三端统一

// 线上环境统一配置
const config = {
  name: '线上环境',
  websocketUrl: 'wss://yiqilishi.com.cn/im/socket.io/',
  apiBaseUrl: 'https://yiqilishi.com.cn/api'
};

console.log(`🌍 当前环境: ${config.name}`);
console.log(`🔗 WebSocket: ${config.websocketUrl}`);
console.log(`🔗 API地址: ${config.apiBaseUrl}`);

// 生成用于 Socket.IO 握手的完整 wsUrl（与 app.ts 的格式一致）
function getWebSocketUrl(deviceCode) {
  // 保留末尾斜杠，兼容 Engine.IO 握手路径 '/socket.io/'
  const base = config.websocketUrl || '';
  const dc = deviceCode ? `&deviceCode=${encodeURIComponent(deviceCode)}` : '';
  return `${base}?EIO=4&transport=websocket${dc}`;
}

function getCurrentConfig() {
  return {
    name: config.name,
    websocketUrl: config.websocketUrl,
    apiBaseUrl: config.apiBaseUrl,
    getWebSocketUrl
  };
}

module.exports = {
  CURRENT_ENV: 'online',
  websocketUrl: config.websocketUrl,
  apiBaseUrl: config.apiBaseUrl,
  getWebSocketUrl,
  getCurrentConfig
};
