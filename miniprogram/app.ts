// app.ts
// @ts-ignore
const deviceSimulator = require('./utils/mock-device.js');

App<IAppOption>({
  globalData: {
    userInfo: undefined, // 用户信息
    isLoggedIn: false, // 登录状态
    scanParams: {}, // 扫码进入的参数
    socketTask: undefined, // WebSocket任务
    currentDeviceCode: undefined, // 当前设备码
    deviceStatus: undefined, // 设备状态
    isSimulationMode: false, // 模拟模式标志 - 改为false启用真实连接
    heartbeatTimer: undefined, // 心跳定时器
  },

  onLaunch(options) {
    console.log('App onLaunch - options:', options);
    
    // 处理扫码入口
    if (this.handleScanEntry) {
      this.handleScanEntry(options);
    }
    
    // 展示本地存储能力
    const logs = wx.getStorageSync('logs') || []
    logs.unshift(Date.now())
    wx.setStorageSync('logs', logs)

    // 登录
    wx.login({
      success: res => {
        console.log(res.code)
        // 发送 res.code 到后台换取 openId, sessionKey, unionId
      },
    })
  },

  onShow(options) {
    console.log('App onShow - options:', options);
    // 如果是从后台切回前台，也可能携带新的扫码参数
    if (this.handleScanEntry) {
      this.handleScanEntry(options);
    }
  },

  // 处理扫码进入
  handleScanEntry(options: any) {
    console.log('处理扫码进入 - options:', options);
    
    // 检查是否是扫码进入 (包括小程序码)
    if (options.scene === 1011 || options.scene === 1012 || options.scene === 1013 || options.scene === 1047 || options.scene === 1048 || options.scene === 1049) {
      console.log('用户通过扫码进入小程序，场景值:', options.scene);
      
      // 特殊处理扫描小程序码的情况
      if (options.scene === 1047) {
        console.log('扫描小程序码进入');
        const scene = decodeURIComponent((options.query && options.query.scene) ? options.query.scene : '');
        console.log('扫码参数:', scene); // 例如: d=DEVICE_001
        
        // 解析设备码
        const params = this.parseScene ? this.parseScene(scene) : {};
        if (params.d) {
          console.log('检测到设备码:', params.d);
          // 存储设备码到全局数据
          this.globalData.scanParams = { ...this.globalData.scanParams, deviceCode: params.d };
          // 自动连接WebSocket
          if (this.connectWebSocket) {
            this.connectWebSocket(params.d);
          }
        } else {
          // 普通小程序码参数处理
          const sceneParams = this.parseSceneParams ? this.parseSceneParams(scene) : {};
          console.log('普通小程序码参数:', sceneParams);
          this.globalData.scanParams = { ...this.globalData.scanParams, ...sceneParams };
        }
      } else {
        // 处理其他扫码场景
        
        // 处理 scene 参数（方式一）
        if (options.query && options.query.scene && this.parseSceneParams) {
          const sceneParams = this.parseSceneParams(options.query.scene);
          console.log('Scene 参数:', sceneParams);
          this.globalData.scanParams = { ...this.globalData.scanParams, ...sceneParams };
        }
        
        // 处理直接的 query 参数（方式二）
        if (options.query) {
          console.log('Query 参数:', options.query);
          this.globalData.scanParams = { ...this.globalData.scanParams, ...options.query };
        }
        
        // 处理路径参数
        if (options.path && this.parsePathParams) {
          const pathParams = this.parsePathParams(options.path);
          console.log('Path 参数:', pathParams);
          this.globalData.scanParams = { ...this.globalData.scanParams, ...pathParams };
        }
      }
      
      console.log('最终扫码参数:', this.globalData.scanParams);
    }
  },

  // 解析场景参数 (专门用于设备码等简单参数)
  parseScene(scene: string): any {
    const params: any = {};
    if (scene) {
      scene.split('&').forEach(item => {
        const parts = item.split('=');
        const key = parts[0];
        const value = parts[1];
        if (key && value) {
          params[key] = value;
        }
      });
    }
    return params;
  },

  // WebSocket连接设备
  connectWebSocket(deviceCode: string) {
    console.log('开始连接设备WebSocket:', deviceCode);
    
    // 检查是否为模拟模式
    if (this.globalData.isSimulationMode) {
      console.log('🔄 启用模拟模式');
      if (this.connectMockDevice) {
        this.connectMockDevice(deviceCode);
      }
      return;
    }
    
    // 实际的WebSocket连接代码（真实环境使用）
    if (this.connectRealWebSocket) {
      this.connectRealWebSocket(deviceCode);
    }
  },

  // 连接模拟设备
  connectMockDevice(deviceCode: string) {
    console.log('🎭 连接模拟设备:', deviceCode);
    
    // 模拟 socketTask 对象
    const mockSocketTask = {
      send: (options: any) => {
        console.log('📤 模拟发送数据:', options.data);
        try {
          let message: any = {};
          const data = options.data;
          
          // 处理Socket.IO格式消息 (42[event, data])
          if (typeof data === 'string' && data.startsWith('42')) {
            const jsonPart = data.substring(2); // 移除 "42" 前缀
            const socketIOMessage = JSON.parse(jsonPart);
            const event = socketIOMessage[0];
            const eventData = socketIOMessage[1];
            
            console.log('🎮 Socket.IO事件:', event, eventData);
            
            // 根据事件类型处理
            if (event === 'start_lottery') {
              console.log('🎲 开始模拟抽奖...');
              console.log('📝 接收到的游戏参数:', eventData);
              
              const self = this;
              
              // 1. 立即发送确认指令已发送
              setTimeout(() => {
                const sentConfirm = {
                  event: 'lottery_sent',
                  data: {
                    device_id: eventData.device_id,
                    message: '抽奖指令已发送到设备'
                  }
                };
                console.log('📤 发送lottery_sent事件:', sentConfirm);
                if (self.handleDeviceMessage) {
                  self.handleDeviceMessage(sentConfirm);
                }
              }, 500);
              
              // 2. 1秒后发送游戏开始通知
              setTimeout(() => {
                const gameStarted = {
                  event: 'game_started', 
                  data: {
                    device_id: eventData.device_id,
                    game_type: eventData.game_type,
                    message: '游戏已在设备上开始'
                  }
                };
                console.log('🎮 发送game_started事件:', gameStarted);
                if (self.handleDeviceMessage) {
                  self.handleDeviceMessage(gameStarted);
                }
              }, 1500);
              
              // 3. 5秒后发送抽奖结果
              setTimeout(() => {
                const lotteryResult = {
                  event: 'lottery_result',
                  data: {
                    device_id: eventData.device_id,
                    result: '一等奖',
                    prize_name: '华为Mate60 Pro',
                    prize_value: '6999元',
                    lottery_id: 'LOTTERY_' + Date.now(),
                    user_id: eventData.user_id,
                    openid: eventData.openid,
                    timestamp: Date.now()
                  }
                };
                console.log('🎉 发送lottery_result事件:', lotteryResult);
                if (self.handleDeviceMessage) {
                  self.handleDeviceMessage(lotteryResult);
                }
              }, 5000);
            }
            
            if (options.success) options.success();
          } else {
            // 处理普通JSON消息
            message = JSON.parse(data);
            deviceSimulator.simulateCommand(message.command);
            if (options.success) options.success();
          }
        } catch (error) {
          console.error('模拟发送失败:', error);
          if (options.fail) options.fail(error);
        }
      },
      close: (options: any) => {
        console.log('🔌 模拟关闭连接');
        deviceSimulator.stopSimulation();
        this.globalData.socketTask = undefined;
        this.globalData.currentDeviceCode = undefined;
        this.globalData.deviceStatus = undefined;
        if (options && options.success) options.success();
      }
    };
    
    // 存储模拟连接
    this.globalData.socketTask = mockSocketTask as any;
    this.globalData.currentDeviceCode = deviceCode;
    
    // 启动模拟器
    deviceSimulator.startSimulation(deviceCode);
  },

  // 连接真实WebSocket（生产环境使用）
  connectRealWebSocket(deviceCode: string) {
    console.log('🌐 连接真实WebSocket设备:', deviceCode);
    
    // 关闭之前的连接
    if (this.globalData.socketTask) {
      this.globalData.socketTask.close({
        code: 1000,
        reason: '主动关闭'
      });
    }
    
    // 从配置文件获取WebSocket地址
    const config = require('./config/api.js');
    const wsUrl = `${config.wsUrl}socket.io/?EIO=4&transport=websocket&deviceCode=${deviceCode}`;
    
    console.log('WebSocket连接地址:', wsUrl);
    
    const socketTask = wx.connectSocket({
      url: wsUrl,
      protocols: ['websocket'],
      success: () => {
        console.log('WebSocket连接请求发送成功');
      },
      fail: (error) => {
        console.error('WebSocket连接失败:', error);
        wx.showToast({
          title: '设备连接失败',
          icon: 'none'
        });
        // 连接失败时启用模拟模式
        console.log('连接失败，启用模拟模式');
        this.globalData.isSimulationMode = true;
        if (this.connectMockDevice) {
          this.connectMockDevice(deviceCode);
        }
      }
    });

    // 监听WebSocket事件
    socketTask.onOpen(() => {
      console.log('✅ WebSocket连接已打开');
      this.globalData.socketTask = socketTask;
      this.globalData.currentDeviceCode = deviceCode;
      
      wx.showToast({
        title: '设备连接成功',
        icon: 'success'
      });
      
      // Socket.IO握手不需要立即发送认证消息，等待服务器握手
    });

    socketTask.onMessage((res) => {
      console.log('📨 收到WebSocket消息:', res.data);
      
      try {
        const data = res.data as string;
        
        // 处理Socket.IO协议消息
        if (data.startsWith('0')) {
          // Engine.IO连接消息
          const engineData = JSON.parse(data.substring(1));
          console.log('🤝 Engine.IO握手:', engineData.sid);
          
          // 发送Socket.IO连接消息
          socketTask.send({
            data: '40',
            success: () => {
              console.log('📤 Socket.IO连接消息发送成功');
            }
          });
        } else if (data === '2') {
          // Engine.IO ping消息，需要响应pong
          console.log('💓 收到服务器ping，立即发送pong响应');
          socketTask.send({
            data: '3',
            success: () => {
              console.log('💓 pong响应发送成功 ✅ (保持连接活跃)');
            },
            fail: (error) => {
              console.error('💓 pong响应发送失败 ❌:', error);
            }
          });
        } else if (data === '3') {
          // Engine.IO pong消息
          console.log('💓 收到服务器pong确认 ✅ (连接状态良好)');
        } else if (data.startsWith('40')) {
          // Socket.IO连接确认
          console.log('🔗 Socket.IO连接已建立');
          
          // 启动心跳保持连接
          if (this.startHeartbeat) {
            this.startHeartbeat(socketTask);
          }
          
          // 发送设备认证消息
          const authMessage = `42${JSON.stringify(['device_auth', {
            device_id: deviceCode,
            type: 'client',
            timestamp: Date.now()
          }])}`;
          
          socketTask.send({
            data: authMessage,
            success: () => {
              console.log('🔐 设备认证消息已发送');
            }
          });
        } else if (data.startsWith('42')) {
          // Socket.IO事件消息
          const eventData = JSON.parse(data.substring(2));
          const event = eventData[0];
          const eventPayload = eventData[1];
          
          console.log('🎯 收到Socket.IO事件:', event, eventPayload);
          
          // 转发给消息处理器
          if (this.handleDeviceMessage) {
            this.handleDeviceMessage({
              event: event,
              data: eventPayload
            });
          }
        } else {
          // 其他消息类型
          console.log('ℹ️ 其他消息:', data);
          
          // 检查是否是数字字符串的心跳消息
          if (data === '2') {
            // 这是ping消息，上面已经处理了，但防止遗漏
            console.log('💓 收到ping（其他分支）');
          } else if (data === '3') {
            // 这是pong消息
            console.log('💓 收到pong（其他分支）');
          }
        }
      } catch (error) {
        console.error('❌ 解析WebSocket消息失败:', error, '原始数据:', res.data);
      }
    });

    socketTask.onError((error) => {
      console.error('❌ WebSocket错误:', error);
      wx.showToast({
        title: '设备连接异常',
        icon: 'none'
      });
      
      // 清理连接状态
      this.globalData.socketTask = undefined;
      this.globalData.currentDeviceCode = undefined;
    });

    socketTask.onClose((res) => {
      console.log('🔌 WebSocket连接已关闭:', res);
      console.log('🔌 断开原因分析:');
      console.log('  - code:', res.code);
      console.log('  - reason:', res.reason);
      console.log('  - 是否主动关闭:', res.reason.includes('主动关闭'));
      
      // 分析断开原因
      if (res.code === 1005) {
        console.log('💡 分析: 可能是心跳超时导致的断开');
      } else if (res.code === 1006) {
        console.log('💡 分析: 可能是网络异常导致的断开');
      } else {
        console.log('💡 分析: 其他原因导致的断开');
      }
      
      // 停止心跳
      if (this.stopHeartbeat) {
        this.stopHeartbeat();
      }
      
      // 清理连接状态
      this.globalData.socketTask = undefined;
      this.globalData.currentDeviceCode = undefined;
      
      // 禁用自动重连，改为提示用户手动重新连接
      console.log('⚠️ WebSocket连接已断开，不进行自动重连');
      wx.showToast({
        title: '设备连接已断开',
        icon: 'none',
        duration: 3000
      });
      
      // 不再自动重连
      // if (!res.reason.includes('主动关闭') && this.reconnectWebSocket) {
      //   console.log('🔄 准备重连...');
      //   this.reconnectWebSocket(deviceCode);
      // }
    });

    // 保存socketTask到全局（在连接打开时会再次设置）
    this.globalData.socketTask = socketTask;
    this.globalData.currentDeviceCode = deviceCode;
  },

  // 处理设备消息
  handleDeviceMessage(data: any) {
    console.log('处理设备消息:', data);
    
    // 处理新的事件格式
    if (data.event) {
      console.log('📨 处理WebSocket事件:', data.event, data.data);
      
      // 将事件转发给当前页面处理
      const pages = getCurrentPages();
      const currentPage = pages[pages.length - 1];
      
      if (currentPage && currentPage.handleLotteryMessage) {
        currentPage.handleLotteryMessage(data.event, data.data);
      }
      return;
    }
    
    // 处理旧的消息格式
    switch (data.type) {
      case 'status':
        // 设备状态更新
        this.globalData.deviceStatus = data.status;
        console.log('设备状态更新:', data.status);
        
        // 显示状态提示
        if (data.message) {
          wx.showToast({
            title: data.message,
            icon: 'none',
            duration: 2000
          });
        }
        break;
        
      case 'data':
        // 设备数据
        console.log('收到设备数据:', data.payload);
        // 触发全局事件，页面可以监听
        if (this.triggerGlobalEvent) {
          this.triggerGlobalEvent('deviceData', data.payload);
        }
        break;
        
      case 'error':
        // 设备错误
        console.error('设备错误:', data.message);
        wx.showToast({
          title: data.message || '设备错误',
          icon: 'none'
        });
        break;
        
      default:
        console.log('未知设备消息类型:', data.type);
    }
  },

  // 重连WebSocket
  reconnectWebSocket(deviceCode: string, retryCount = 0) {
    const maxRetries = 3;
    if (retryCount >= maxRetries) {
      console.log('WebSocket重连次数已达上限，启用模拟模式');
      this.globalData.isSimulationMode = true;
      if (this.connectMockDevice) {
        this.connectMockDevice(deviceCode);
      }
      return;
    }

    console.log(`尝试重连WebSocket，第${retryCount + 1}次`);
    setTimeout(() => {
      if (this.connectWebSocket) {
        this.connectWebSocket(deviceCode);
      }
    }, (retryCount + 1) * 2000);
  },

  // 触发全局事件
  triggerGlobalEvent(eventName: string, data: any) {
    // 可以通过全局事件总线或者直接调用页面方法
    const pages = getCurrentPages();
    if (pages.length > 0) {
      const currentPage = pages[pages.length - 1];
      const methodName = `on${eventName.charAt(0).toUpperCase() + eventName.slice(1)}`;
      if (currentPage && typeof (currentPage as any)[methodName] === 'function') {
        (currentPage as any)[methodName](data);
      }
    }
  },

  // 解析扫码参数
  parseSceneParams(scene: string): any {
    const params: any = {};
    if (scene) {
      const pairs = scene.split('&');
      pairs.forEach(pair => {
        const parts = pair.split('=');
        const key = parts[0];
        const value = parts[1];
        if (key && value) {
          params[key] = decodeURIComponent(value);
        }
      });
    }
    return params;
  },

  // 解析路径参数
  parsePathParams(path: string): any {
    const params: any = {};
    const queryIndex = path.indexOf('?');
    if (queryIndex !== -1) {
      const query = path.substring(queryIndex + 1);
      const pairs = query.split('&');
      pairs.forEach(pair => {
        const [key, value] = pair.split('=');
        if (key && value) {
          params[key] = decodeURIComponent(value);
        }
      });
    }
    return params;
  },

  // 启动心跳
  startHeartbeat(socketTask: WechatMiniprogram.SocketTask) {
    // 清除之前的心跳定时器
    if (this.stopHeartbeat) {
      this.stopHeartbeat();
    }
    
    console.log('💓 启动心跳定时器 (间隔12秒，确保在20秒超时前响应)');
    
    // 每12秒发送一次心跳，确保远小于20秒的pingTimeout
    this.globalData.heartbeatTimer = setInterval(() => {
      if (socketTask && this.globalData.socketTask) {
        console.log('💓 发送主动心跳ping (保持连接活跃)');
        socketTask.send({
          data: '2', // Engine.IO ping消息
          success: () => {
            console.log('💓 主动心跳ping发送成功 ✅');
          },
          fail: (error) => {
            console.error('💓 主动心跳ping发送失败 ❌:', error);
            console.log('💓 心跳失败，可能连接已断开');
            if (this.stopHeartbeat) {
              this.stopHeartbeat();
            }
          }
        });
      } else {
        console.log('💓 WebSocket已断开，停止心跳定时器');
        if (this.stopHeartbeat) {
          this.stopHeartbeat();
        }
      }
    }, 12000); // 12秒间隔，远小于20秒超时
  },

  // 停止心跳
  stopHeartbeat() {
    if (this.globalData.heartbeatTimer) {
      console.log('💓 停止心跳定时器');
      clearInterval(this.globalData.heartbeatTimer);
      this.globalData.heartbeatTimer = undefined;
    }
  }
});
