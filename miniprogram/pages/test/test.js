// pages/test/test.js
const scanner = require('../../utils/scanner.js');
const request = require('../../utils/request.js');
const config = require('../../config/api.js');

Page({
  data: {
    testResults: [],
    isLoading: false,
    scanResult: null,
    apiTestResults: []
  },

  onLoad: function (options) {
    console.log('测试页面加载');
    this.setData({
      testResults: []
    });
  },

  // 测试扫码功能
  testScanCode: function() {
    console.log('开始测试扫码功能');
    this.setData({ isLoading: true });
    
    scanner.scanCode()
      .then(result => {
        console.log('扫码测试成功:', result);
        this.addTestResult('扫码功能', '成功', result);
        this.setData({ 
          scanResult: result,
          isLoading: false 
        });
      })
      .catch(error => {
        console.error('扫码测试失败:', error);
        this.addTestResult('扫码功能', '失败', error.message);
        this.setData({ isLoading: false });
      });
  },

  // 模拟扫码测试（使用测试数据）
  testMockScan: function() {
    console.log('开始模拟扫码测试');
    this.setData({ isLoading: true });
    
    const testCode = 'TEST_VERIFICATION_CODE_' + Date.now();
    
    // 直接调用扫码处理API
    request.request({
      url: config.api.scanCode,
      method: 'POST',
      data: { code: testCode },
      needAuth: false,
      showLoading: false
    })
    .then(result => {
      console.log('模拟扫码测试成功:', result);
      this.addTestResult('模拟扫码', '成功', result);
      this.setData({ 
        scanResult: result,
        isLoading: false 
      });
    })
    .catch(error => {
      console.error('模拟扫码测试失败:', error);
      this.addTestResult('模拟扫码', '失败', error.message);
      this.setData({ isLoading: false });
    });
  },

  // 测试API连通性
  testApiConnectivity: function() {
    console.log('开始测试API连通性');
    this.setData({ 
      isLoading: true,
      apiTestResults: []
    });

    const apiTests = [
      {
        name: '扫码API',
        url: config.api.scanCode,
        method: 'POST',
        data: { code: 'TEST_CODE' }
      },
      {
        name: '核销API',
        url: config.api.verifyOrder,
        method: 'POST',
        data: { verification_code: 'TEST_CODE', agent_id: 1 }
      },
      {
        name: '抽奖结果API',
        url: config.api.getLotteryResult,
        method: 'GET',
        data: { order_id: 1 }
      }
    ];

    let completedTests = 0;
    const totalTests = apiTests.length;

    apiTests.forEach(test => {
      request.request({
        url: test.url,
        method: test.method,
        data: test.data,
        needAuth: false,
        showLoading: false
      })
      .then(result => {
        console.log(`${test.name} 测试成功:`, result);
        this.addApiTestResult(test.name, '成功', result);
      })
      .catch(error => {
        console.error(`${test.name} 测试失败:`, error);
        this.addApiTestResult(test.name, '失败', error.message);
      })
      .finally(() => {
        completedTests++;
        if (completedTests === totalTests) {
          this.setData({ isLoading: false });
        }
      });
    });
  },

  // 测试微信登录
  testWechatLogin: function() {
    console.log('开始测试微信登录');
    this.setData({ isLoading: true });

    wx.login({
      success: (res) => {
        if (res.code) {
          // 调用登录API
          request.request({
            url: config.api.wechatLogin,
            method: 'POST',
            data: { code: res.code },
            needAuth: false,
            showLoading: false
          })
          .then(result => {
            console.log('微信登录测试成功:', result);
            this.addTestResult('微信登录', '成功', result);
            
            // 保存token
            if (result.data && result.data.token) {
              wx.setStorageSync('token', result.data.token);
            }
            
            this.setData({ isLoading: false });
          })
          .catch(error => {
            console.error('微信登录测试失败:', error);
            this.addTestResult('微信登录', '失败', error.message);
            this.setData({ isLoading: false });
          });
        } else {
          console.error('获取微信code失败');
          this.addTestResult('微信登录', '失败', '获取微信code失败');
          this.setData({ isLoading: false });
        }
      },
      fail: (error) => {
        console.error('微信登录失败:', error);
        this.addTestResult('微信登录', '失败', error.errMsg);
        this.setData({ isLoading: false });
      }
    });
  },

  // 添加测试结果
  addTestResult: function(testName, status, result) {
    const testResults = this.data.testResults;
    testResults.push({
      name: testName,
      status: status,
      result: typeof result === 'object' ? JSON.stringify(result, null, 2) : result,
      time: new Date().toLocaleTimeString()
    });
    this.setData({ testResults });
  },

  // 添加API测试结果
  addApiTestResult: function(testName, status, result) {
    const apiTestResults = this.data.apiTestResults;
    apiTestResults.push({
      name: testName,
      status: status,
      result: typeof result === 'object' ? JSON.stringify(result, null, 2) : result,
      time: new Date().toLocaleTimeString()
    });
    this.setData({ apiTestResults });
  },

  // 清空测试结果
  clearResults: function() {
    this.setData({ 
      testResults: [],
      apiTestResults: [],
      scanResult: null
    });
  },

  // 复制结果到剪贴板
  copyResult: function(e) {
    const result = e.currentTarget.dataset.result;
    wx.setClipboardData({
      data: result,
      success: function () {
        wx.showToast({
          title: '已复制到剪贴板',
          icon: 'success'
        });
      }
    });
  },

  // 查看详细结果
  viewDetail: function(e) {
    const result = e.currentTarget.dataset.result;
    wx.showModal({
      title: '详细结果',
      content: result,
      showCancel: false,
      confirmText: '确定'
    });
  }
});