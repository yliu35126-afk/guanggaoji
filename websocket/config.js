// 🎯 线上环境配置 - 三端统一
const PORT = parseInt(process.env.PORT || '3001', 10);

// 线上环境统一配置
const config = {
  port: PORT,
  apiBaseUrl: 'https://yiqilishi.com.cn/api',
  corsOrigins: [
    'https://yiqilishi.com.cn',
    'http://localhost:8000',
    'http://127.0.0.1:8000',
    'https://servicewechat.com'
  ],
  database: {
    host: '127.0.0.1',
    user: '202510042239',
    password: '202510042239',
    database: '202510042239'
  }
};

console.log(`🌍 WebSocket服务器环境: 线上`);
console.log(`🚀 端口: ${config.port}`);
console.log(`🔗 API地址: ${config.apiBaseUrl}`);

module.exports = {
  port: config.port,
  apiBaseUrl: config.apiBaseUrl,
  corsOrigins: config.corsOrigins,
  database: config.database
};