// 小程序API配置文件
// 严格按照API接口文档规范配置
// 动态环境切换：读取 environment.js 的开关，自动使用本地或线上地址
const env = require('./environment.js');
const IS_ONLINE = !!(env && env.IS_ONLINE);

const dynamic = IS_ONLINE ? {
  baseUrl: 'https://yiqilishi.com.cn/',
  apiUrl: 'https://yiqilishi.com.cn/api/',
  adminUrl: 'https://yiqilishi.com.cn/index.php/api',
  resourceDomain: 'https://yiqilishi.com.cn',
  // 线上域名走 Nginx 反向代理到 3001 端口的 /socket.io/
  // 注意：app.ts 会在此基础上自动拼接 /socket.io
  wsUrl: 'wss://yiqilishi.com.cn/socket.io'
} : {
  // 本地开发地址
  baseUrl: 'http://127.0.0.1:8000/',
  apiUrl: 'http://127.0.0.1:8000/api/',
  adminUrl: 'http://127.0.0.1:8000/index.php/api',
  resourceDomain: 'http://127.0.0.1:8000',
  // 直连本地 Socket.IO 服务（无需带 /socket.io 前缀）
  wsUrl: 'ws://127.0.0.1:3001'
};

const config = {
  // 基础配置（根据环境动态设置）
  baseUrl: dynamic.baseUrl,
  apiUrl: dynamic.apiUrl,
  adminUrl: dynamic.adminUrl,
  // 资源域名配置（用于图片、媒体等静态资源）
  resourceDomain: dynamic.resourceDomain,
  
  // 统一提供 wsUrl，供 App/小程序直接引用
  // 注意：app.ts 会自动拼接 /socket.io，因此此处不应包含该段
  wsUrl: dynamic.wsUrl,
  
  // API接口路径配置（严格按照接口文档）
  api: {
    // 微信登录相关 - 使用API模块
    wechatLogin: 'wechat/login',                    // POST - 微信登录获取Token
    
    // 用户信息相关接口 - 使用API模块
    getUserInfo: 'wechat/getUserInfo',              // GET - 获取用户信息
    updateUserInfo: 'wechat/updateUserInfo',        // POST - 更新用户信息
    
    // 设备相关接口 - 使用API模块
    deviceRegister: 'device/register',              // POST - 设备注册
    getDeviceConfig: 'device/profitconfig',         // GET - 获取设备分润配置

    // 支付相关接口 - 使用API模块
    createPayOrder: 'pay/create',                   // POST - 创建支付订单
    payNotify: 'pay/notify',                        // POST - 支付结果通知
    queryPayOrder: 'pay/query',                     // POST - 查询并同步支付状态
    
    // 订单相关接口 - 使用API模块
    getOrderList: 'orders/list',                    // GET - 获取订单列表
    
    // 奖品相关接口 - 使用API模块
    getPrizeList: 'prizeapi/list',                  // GET - 获取奖品列表
    
    // 抽奖相关接口 - 使用API模块
    smartLottery: 'device/smartLottery',            // POST - 智能抽奖
    getLotteryRecords: 'orders/getLotteryRecords',  // GET - 获取抽奖记录
    getDevicePrizes: 'device/profitprizes',         // GET - 获取指定金额奖品（API接口）
    
    // 二维码相关接口 - 使用API模块
    generateQrcode: 'qrcode/generate',              // POST - 生成二维码
    generateMinicode: 'minicode/generate',          // POST - 生成小程序码

    // Token管理接口 - 使用API模块
    checkToken: 'token/check',                      // GET - 检测Token状态
    refreshToken: 'token/refresh',                  // POST - 刷新Token
    
    // 分享相关接口 - 使用API模块
    getShareContent: 'device/shareContent',                      // GET - 获取分享内容
    
    // 核销相关接口
    scanCode: 'lottery/scan',                       // POST - 扫码处理接口
    getLotteryResult: 'lottery/result',             // GET - 获取抽奖结果
    getUserOrders: 'orders/getList',                // GET - 获取用户订单列表
    verifyOrder: 'agent/verifyOrder',               // POST - 核销订单接口
    
    // 代理商相关接口
    getRoleByOpenId: 'agent/getRoleByOpenId',       // GET - 根据openid获取角色信息
    
    // 提现相关接口
    getWithdrawRecords: 'withdraw/records',         // GET - 获取提现记录
    updateWithdrawStatus: 'withdraw/updatestatus',  // POST - 更新提现状态
    
    // 订单详情和操作
    getOrderDetail: 'orders/detail',                // GET - 获取订单详情
    orderAction: 'orders/action',                   // POST - 订单操作（退款、取消等）
    verifyOrderCode: 'orders/verify',               // POST - 验证订单核销码
    
    },
  
  // 响应格式配置
  responseFormat: {
    successCode: 1,        // 成功状态码
    failCode: 0,          // 失败状态码
    paramErrorCode: -1,   // 参数错误状态码
    authErrorCode: -2,    // 权限不足状态码
    tokenExpiredCode: 401 // Token过期状态码
  },
  
  // 请求头配置
  headers: {
    'Content-Type': 'application/json',
    'User-Agent': 'MiniProgram/1.0'
  },
  
  // 超时配置
  timeout: 10000, // 10秒超时
  
  // WebSocket配置（保持与 wsUrl 一致，供可能的旧代码引用）
  websocket: {
    url: dynamic.wsUrl,
    reconnectInterval: 3000,
    maxReconnectAttempts: 5
  }
};

module.exports = config;
