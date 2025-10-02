// pages/test-scan/test-scan.ts
Page({
  data: {
    // 参数相关
    hasParams: false,
    paramsList: [] as Array<{key: string, value: string}>,
    
    // 设备相关
    isConnected: false,
    deviceCode: '',
    deviceStatus: '',
    
    // 实时数据
    realtimeData: [] as Array<{
      dataType: string,
      value: number,
      unit: string,
      time: string
    }>
  },

  onLoad(options: any) {
    console.log('扫码测试页面加载', options);
    this.refreshParams();
    this.checkDeviceStatus();
  },

  onShow() {
    this.refreshParams();
    this.checkDeviceStatus();
  },

  // 模拟设备扫码
  mockDeviceScan() {
    console.log('🎭 模拟设备扫码');
    
    // 模拟扫码参数
    const mockParams = {
      scene: 1047, // 扫描小程序码
      query: {
        scene: 'd=DEVICE_TEST_001'
      }
    };
    
    // 模拟 app.handleScanEntry
    const app = getApp<IAppOption>();
    if (app.handleScanEntry) {
      app.handleScanEntry(mockParams);
    }
    
    // 刷新页面参数显示
    setTimeout(() => {
      this.refreshParams();
      this.checkDeviceStatus();
    }, 500);
    
    wx.showToast({
      title: '模拟设备扫码成功',
      icon: 'success'
    });
  },

  // 模拟商品扫码
  mockProductScan() {
    console.log('🎭 模拟商品扫码');
    
    const mockParams = {
      scene: 1011, // 扫描二维码
      query: {
        id: 'PROD_12345',
        type: 'product',
        source: 'share'
      }
    };
    
    const app = getApp<IAppOption>();
    if (app.handleScanEntry) {
      app.handleScanEntry(mockParams);
    }
    
    setTimeout(() => {
      this.refreshParams();
    }, 500);
    
    wx.showToast({
      title: '模拟商品扫码成功',
      icon: 'success'
    });
  },

  // 模拟用户扫码
  mockUserScan() {
    console.log('🎭 模拟用户扫码');
    
    const mockParams = {
      scene: 1012, // 长按图片识别二维码
      query: {
        uid: 'USER_789',
        action: 'profile',
        from: 'share'
      }
    };
    
    const app = getApp<IAppOption>();
    if (app.handleScanEntry) {
      app.handleScanEntry(mockParams);
    }
    
    setTimeout(() => {
      this.refreshParams();
    }, 500);
    
    wx.showToast({
      title: '模拟用户扫码成功',
      icon: 'success'
    });
  },

  // 模拟活动扫码
  mockEventScan() {
    console.log('🎭 模拟活动扫码');
    
    const mockParams = {
      scene: 1013, // 手机相册选取二维码
      query: {
        eventId: 'EVENT_456',
        type: 'promotion',
        source: 'poster'
      }
    };
    
    const app = getApp<IAppOption>();
    if (app.handleScanEntry) {
      app.handleScanEntry(mockParams);
    }
    
    setTimeout(() => {
      this.refreshParams();
    }, 500);
    
    wx.showToast({
      title: '模拟活动扫码成功',
      icon: 'success'
    });
  },

  // 刷新参数显示
  refreshParams() {
    const app = getApp<IAppOption>();
    const scanParams = app.globalData.scanParams || {};
    
    const paramsList = Object.keys(scanParams).map(key => ({
      key: key,
      value: String(scanParams[key])
    }));

    this.setData({
      hasParams: paramsList.length > 0,
      paramsList: paramsList
    });
  },

  // 检查设备状态
  checkDeviceStatus() {
    const app = getApp<IAppOption>();
    const isConnected = !!app.globalData.socketTask;
    const deviceCode = app.globalData.currentDeviceCode || '';
    const deviceStatus = app.globalData.deviceStatus || '';

    this.setData({
      isConnected: isConnected,
      deviceCode: deviceCode,
      deviceStatus: deviceStatus
    });
  },

  // 连接设备
  connectDevice() {
    const { deviceCode } = this.data;
    if (!deviceCode) {
      // 如果没有设备码，先模拟设备扫码
      this.mockDeviceScan();
      return;
    }
    
    const app = getApp<IAppOption>();
    if (app.connectWebSocket) {
      app.connectWebSocket(deviceCode);
      
      setTimeout(() => {
        this.checkDeviceStatus();
      }, 1000);
    }
  },

  // 断开设备
  disconnectDevice() {
    const app = getApp<IAppOption>();
    if (app.globalData.socketTask) {
      app.globalData.socketTask.close({
        code: 1000,
        reason: '用户主动断开'
      });
      
      // 清理状态
      app.globalData.socketTask = undefined;
      app.globalData.currentDeviceCode = undefined;
      app.globalData.deviceStatus = undefined;
      
      this.setData({
        isConnected: false,
        deviceCode: '',
        deviceStatus: '',
        realtimeData: []
      });
      
      wx.showToast({
        title: '设备已断开',
        icon: 'success'
      });
    }
  },

  // 测试设备
  testDevice() {
    const app = getApp<IAppOption>();
    if (app.globalData.socketTask) {
      const commands = ['start', 'status', 'stop'];
      let commandIndex = 0;
      
      const sendCommand = () => {
        if (commandIndex < commands.length) {
          const command = commands[commandIndex];
          const message = {
            type: 'command',
            command: command,
            timestamp: Date.now()
          };
          
          if (app.globalData.socketTask) {
            app.globalData.socketTask.send({
              data: JSON.stringify(message),
              success: () => {
                console.log(`发送测试命令: ${command}`);
                commandIndex++;
                setTimeout(sendCommand, 2000); // 2秒后发送下一个命令
              }
            });
          }
        }
      };
      
      sendCommand();
      
      wx.showToast({
        title: '开始设备测试',
        icon: 'success'
      });
    }
  },

  // 处理设备数据（由app.js调用）
  onDeviceData(data: any) {
    console.log('测试页面收到设备数据:', data);
    
    if (data.dataType && data.value !== undefined) {
      const now = new Date();
      const timeString = `${now.getHours().toString().padStart(2, '0')}:${now.getMinutes().toString().padStart(2, '0')}:${now.getSeconds().toString().padStart(2, '0')}`;
      
      const newData = {
        dataType: data.dataType,
        value: data.value,
        unit: data.unit || '',
        time: timeString
      };
      
      // 添加到实时数据列表
      const realtimeData = [newData, ...this.data.realtimeData];
      
      // 只保留最近10条数据
      if (realtimeData.length > 10) {
        realtimeData.splice(10);
      }
      
      this.setData({
        realtimeData: realtimeData
      });
    }
  },

  // 导航到设备页面
  goToDevice() {
    wx.navigateTo({
      url: '/pages/device/device'
    });
  },

  // 导航到扫码示例页面
  goToScanDemo() {
    wx.navigateTo({
      url: '/pages/scan-demo/scan-demo'
    });
  },

  // 返回首页
  goHome() {
    wx.switchTab({
      url: '/pages/index/index'
    });
  }
});
