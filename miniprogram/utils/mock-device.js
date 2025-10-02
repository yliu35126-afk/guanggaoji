// 模拟设备连接和数据传输
class MockDeviceSimulator {
  constructor() {
    this.isRunning = false;
    this.deviceCode = '';
    this.dataInterval = null;
    this.mockData = [
      { type: 'temperature', value: 25.6, unit: '°C' },
      { type: 'humidity', value: 68.2, unit: '%' },
      { type: 'pressure', value: 1013.25, unit: 'hPa' },
      { type: 'voltage', value: 3.7, unit: 'V' },
      { type: 'current', value: 0.85, unit: 'A' }
    ];
  }

  // 开始模拟设备连接
  startSimulation(deviceCode) {
    this.deviceCode = deviceCode;
    this.isRunning = true;
    
    console.log(`[模拟器] 开始模拟设备 ${deviceCode} 的连接`);
    
    // 模拟连接成功
    setTimeout(() => {
      this.triggerConnectionSuccess();
    }, 1000);
    
    // 开始发送模拟数据
    this.startSendingData();
  }

  // 触发连接成功事件
  triggerConnectionSuccess() {
    const app = getApp();
    
    // 模拟 WebSocket 连接成功
    wx.showToast({
      title: '设备连接成功',
      icon: 'success'
    });
    
    // 模拟设备状态更新
    if (app.handleDeviceMessage) {
      app.handleDeviceMessage({
        type: 'status',
        status: 'online',
        deviceCode: this.deviceCode,
        message: '设备已上线'
      });
    }
  }

  // 开始发送模拟数据
  startSendingData() {
    if (this.dataInterval) {
      clearInterval(this.dataInterval);
    }
    
    this.dataInterval = setInterval(() => {
      if (!this.isRunning) return;
      
      // 随机选择一个数据类型
      const randomData = this.mockData[Math.floor(Math.random() * this.mockData.length)];
      
      // 添加随机波动
      const value = randomData.value + (Math.random() - 0.5) * randomData.value * 0.1;
      
      const mockMessage = {
        type: 'data',
        payload: {
          deviceCode: this.deviceCode,
          dataType: randomData.type,
          value: Number(value.toFixed(2)),
          unit: randomData.unit,
          timestamp: Date.now()
        }
      };
      
      console.log('[模拟器] 发送数据:', mockMessage);
      
      // 触发数据处理
      const app = getApp();
      if (app.handleDeviceMessage) {
        app.handleDeviceMessage(mockMessage);
      }
      
    }, 3000); // 每3秒发送一次数据
  }

  // 停止模拟
  stopSimulation() {
    this.isRunning = false;
    if (this.dataInterval) {
      clearInterval(this.dataInterval);
      this.dataInterval = null;
    }
    
    console.log(`[模拟器] 停止模拟设备 ${this.deviceCode}`);
    
    // 模拟断开连接
    wx.showToast({
      title: '设备已断开',
      icon: 'none'
    });
  }

  // 模拟接收命令
  simulateCommand(command) {
    console.log(`[模拟器] 接收到命令: ${command}`);
    
    const app = getApp();
    let response = {};
    
    switch (command) {
      case 'start':
        response = {
          type: 'status',
          status: 'running',
          message: '设备已启动'
        };
        break;
        
      case 'stop':
        response = {
          type: 'status',
          status: 'stopped',
          message: '设备已停止'
        };
        break;
        
      case 'status':
        response = {
          type: 'data',
          payload: {
            deviceCode: this.deviceCode,
            status: this.isRunning ? 'running' : 'stopped',
            uptime: Math.floor(Date.now() / 1000) % 86400, // 模拟运行时间
            temperature: 25.6,
            humidity: 68.2,
            timestamp: Date.now()
          }
        };
        break;
        
      default:
        response = {
          type: 'error',
          message: `未知命令: ${command}`
        };
    }
    
    // 模拟延迟响应
    setTimeout(() => {
      if (app.handleDeviceMessage) {
        app.handleDeviceMessage(response);
      }
    }, 500);
  }
}

// 全局模拟器实例
const mockSimulator = new MockDeviceSimulator();

module.exports = mockSimulator;
