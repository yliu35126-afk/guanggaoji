/// <reference path="./types/index.d.ts" />

interface IAppOption {
  globalData: {
    userInfo?: WechatMiniprogram.UserInfo, // 用户信息
    isLoggedIn: boolean, // 登录状态
    scanParams: any, // 扫码进入的参数
    socketTask?: WechatMiniprogram.SocketTask, // WebSocket任务
    currentDeviceCode?: string, // 当前设备码
    deviceStatus?: any, // 设备状态
    isSimulationMode?: boolean, // 模拟模式标志
    heartbeatTimer?: number, // 心跳定时器
  }
  userInfoReadyCallback?: WechatMiniprogram.GetUserInfoSuccessCallback,
  handleScanEntry?: (options: any) => void,
  parseSceneParams?: (scene: string) => any,
  parsePathParams?: (path: string) => any,
  parseScene?: (scene: string) => any,
  connectWebSocket?: (deviceCode: string) => void,
  connectMockDevice?: (deviceCode: string) => void,
  connectRealWebSocket?: (deviceCode: string) => void,
  handleDeviceMessage?: (data: any) => void,
  reconnectWebSocket?: (deviceCode: string, retryCount?: number) => void,
  triggerGlobalEvent?: (eventName: string, data: any) => void,
  startHeartbeat?: (socketTask: WechatMiniprogram.SocketTask) => void,
  stopHeartbeat?: () => void,
}

// 扩展微信小程序API类型定义
declare namespace WechatMiniprogram {
  interface RequestMerchantTransferOption {
    /** 商户号 */
    mchId: string
    /** 商户AppID */
    appId: string  
    /** package信息 */
    package: string
    /** 接口调用成功的回调函数 */
    success?: (result: any) => void
    /** 接口调用失败的回调函数 */
    fail?: (result: any) => void
    /** 接口调用结束的回调函数（调用成功、失败都会执行） */
    complete?: (result: any) => void
  }

  interface Wx {
    /** 商家转账用户确认收款 */
    requestMerchantTransfer(option: RequestMerchantTransferOption): void
  }
}