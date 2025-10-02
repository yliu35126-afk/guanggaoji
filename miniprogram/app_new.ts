// app.ts
const mockSimulator = require('./utils/mock-device.js');

App<IAppOption>({
  globalData: {
    userInfo: undefined, // 用户信息
    isLoggedIn: false, // 登录状态
    scanParams: {}, // 扫码进入的参数
    socketTask: undefined, // WebSocket任务
    currentDeviceCode: undefined, // 当前设备码
    deviceStatus: undefined, // 设备状态
    isSimulationMode: true, // 模拟模式标志
  },

  onLaunch(options) {
    console.log('App onLaunch - options:', options);
    
    // 处理扫码进入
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
        const [key, value] = item.split('=');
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
      this.connectMockDevice(deviceCode);
      return;
    }
    
    // 实际的WebSocket连接代码（真实环境使用）
    this.connectRealWebSocket(deviceCode);
  },

  // 连接模拟设备
  connectMockDevice(deviceCode: string) {
    console.log('🎭 连接模拟设备:', deviceCode);
    
    // 模拟 socketTask 对象
    const mockSocketTask = {
      send: (options: any) => {
        console.log('📤 模拟发送数据:', options.data);
        try {
          const message = JSON.parse(options.data);
          // 模拟命令处理
          mockSimulator.simulateCommand(message.command);
          if (options.success) options.success();
        } catch (error) {
          console.error('模拟发送失败:', error);
          if (options.fail) options.fail(error);
        }
      },
      close: (options: any) => {
        console.log('🔌 模拟关闭连接');
        mockSimulator.stopSimulation();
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
    mockSimulator.startSimulation(deviceCode);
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
    
    // WebSocket服务器地址 (需要替换为实际地址)
    const wsUrl = `wss://your-websocket-server.com/device/${deviceCode}`;
    
    const socketTask = wx.connectSocket({
      url: wsUrl,
      protocols: ['protocol1'],
      success: () => {
        console.log('WebSocket连接成功');
        wx.showToast({
          title: '设备连接成功',
          icon: 'success'
        });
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
        this.connectMockDevice(deviceCode);
      }
    });

    // 监听WebSocket事件
    socketTask.onOpen(() => {
      console.log('WebSocket连接已打开');
      socketTask.send({
        data: JSON.stringify({
          type: 'auth',
          deviceCode: deviceCode,
          timestamp: Date.now()
        })
      });
    });

    socketTask.onMessage((res) => {
      console.log('收到WebSocket消息:', res.data);
      try {
        const data = JSON.parse(res.data as string);
        if (this.handleDeviceMessage) {
          this.handleDeviceMessage(data);
        }
      } catch (error) {
        console.error('解析WebSocket消息失败:', error);
      }
    });

    socketTask.onError((error) => {
      console.error('WebSocket错误:', error);
      wx.showToast({
        title: '设备连接异常',
        icon: 'none'
      });
    });

    socketTask.onClose((res) => {
      console.log('WebSocket连接已关闭:', res);
      if (!res.reason.includes('主动关闭') && this.reconnectWebSocket) {
        this.reconnectWebSocket(deviceCode);
      }
    });

    this.globalData.socketTask = socketTask;
    this.globalData.currentDeviceCode = deviceCode;
  },

  // 处理设备消息
  handleDeviceMessage(data: any) {
    console.log('处理设备消息:', data);
    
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
      this.connectMockDevice(deviceCode);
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
        const [key, value] = pair.split('=');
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
  }
});
