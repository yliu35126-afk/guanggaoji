// 小程序API配置文件
// 严格按照API接口文档规范配置

const config = {
  // 基础配置
  baseUrl: 'http://localhost:8080/',
  apiUrl: 'http://localhost:8080/api/',
  adminUrl: 'http://localhost:8080/gWRGDVqZTd.php',
  
  // API接口路径配置（严格按照接口文档）
  api: {
    // 微信登录相关
    wechatLogin: 'api/wechat/login',                    // POST - 微信登录获取Token
    
    // 用户信息相关接口
    getUserInfo: 'api/wechat/getUserInfo',              // GET - 获取用户信息
    updateUserInfo: 'api/wechat/updateUserInfo',        // POST - 更新用户信息
    
    // 设备相关接口
    deviceRegister: 'api/device/register',              // POST - 设备注册
    getDeviceConfig: 'api/device/profitconfig',         // GET - 获取设备分润配置

    // 支付相关接口  
    createPayOrder: 'api/pay/create',                   // POST - 创建支付订单
    payNotify: 'api/pay/notify',                        // POST - 支付结果通知
    
    // 订单相关接口（使用管理后台路径）
    getOrderList: '?addons=&controller=Orders&action=getList',        // GET - 获取订单列表
    
    // 奖品相关接口
    getPrizeList: 'prizeapi/list',                  // GET - 获取奖品列表
    
    // 抽奖相关接口（使用管理后台路径）
    smartLottery: '?addons=&controller=Device&action=smartLottery',   // POST - 智能抽奖
    getLotteryRecords: '?addons=&controller=Orders&action=getLotteryRecords', // GET - 获取抽奖记录
    getDevicePrizes: 'device/profitprizes', // GET - 获取指定金额奖品
    
    // 二维码相关接口
    generateQrcode: 'api/qrcode/generate',              // POST - 生成二维码
    generateMinicode: 'api/minicode/generate',          // POST - 生成小程序码

    // Token管理接口（使用管理后台路径）
    checkToken: '?addons=&controller=Token&action=check',             // GET - 检测Token状态
    refreshToken: '?addons=&controller=Token&action=refresh',         // POST - 刷新Token
    
    // 分享相关接口（使用API模块路径）
    getShareContent: 'api/device/shareContent',                      // GET - 获取分享内容
    
    // 扫码核销相关接口
    scanCode: 'lottery/scan',                       // POST - 扫码处理接口
    getLotteryResult: 'lottery/result',             // GET - 获取抽奖结果
    getUserOrders: 'orders/getList',                // GET - 获取用户订单列表
    verifyOrder: 'agent/verifyOrder'                // POST - 核销订单接口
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
  
  // WebSocket配置
  websocket: {
    url: 'ws://localhost:2346',
    reconnectInterval: 3000,
    maxReconnectAttempts: 5
  }
};

module.exports = config;
