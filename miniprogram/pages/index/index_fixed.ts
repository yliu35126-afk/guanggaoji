// pages/index/index.ts - 抽奖页面
Page({
  data: {
    userInfo: null,
    isLoggedIn: false,
    showLoginCard: true
  },

  onLoad(options) {
    console.log('首页加载', options)
    
    // 处理扫码进入的参数
    this.handleScanParams(options);
    
    this.checkLoginStatus()
  },

  onShow() {
    this.checkLoginStatus()
  },

  // 处理扫码参数
  handleScanParams(options) {
    console.log('首页处理扫码参数:', options);
    
    // 获取 app 中的扫码参数
    const app = getApp();
    const scanParams = app.globalData.scanParams || {};
    
    // 合并页面参数和 app 参数
    const allParams = { ...scanParams, ...options };
    
    console.log('首页合并后的参数:', allParams);
    
    // 处理具体的业务逻辑
    if (allParams.id) {
      console.log('检测到ID参数:', allParams.id);
    }
    
    if (allParams.type) {
      console.log('检测到类型参数:', allParams.type);
    }
    
    // 可以显示扫码进入的提示
    if (Object.keys(allParams).length > 0) {
      wx.showToast({
        title: '扫码进入成功',
        icon: 'success',
        duration: 2000
      });
    }
  },

  // 检查登录状态
  checkLoginStatus() {
    const token = wx.getStorageSync('token');
    const userInfo = wx.getStorageSync('userInfo');
    
    if (token && userInfo) {
      this.setData({
        isLoggedIn: true,
        userInfo: userInfo,
        showLoginCard: false
      });
    } else {
      this.setData({
        isLoggedIn: false,
        userInfo: null,
        showLoginCard: true
      });
    }
  },

  // 微信登录
  wxLogin() {
    // 先获取登录code
    wx.login({
      success: (res) => {
        if (res.code) {
          console.log('获取code成功:', res.code);
          
          // 获取用户信息
          wx.getUserProfile({
            desc: '用于完善用户资料',
            success: (userRes) => {
              console.log('获取用户信息成功:', userRes);
              
              // 调用登录接口
              this.doLogin(res.code, userRes.userInfo);
            },
            fail: (err) => {
              console.error('获取用户信息失败:', err);
              wx.showToast({
                title: '需要授权才能使用',
                icon: 'none'
              });
            }
          });
        } else {
          console.error('获取code失败:', res);
        }
      },
      fail: (err) => {
        console.error('微信登录失败:', err);
      }
    });
  },

  // 执行登录
  doLogin(code, userInfo) {
    wx.showLoading({ title: '登录中...' });
    
    // 模拟登录成功
    setTimeout(() => {
      wx.hideLoading();
      
      const mockToken = 'mock_token_' + Date.now();
      
      wx.setStorageSync('token', mockToken);
      wx.setStorageSync('userInfo', userInfo);
      
      this.setData({
        isLoggedIn: true,
        userInfo: userInfo,
        showLoginCard: false
      });
      
      wx.showToast({
        title: '登录成功',
        icon: 'success',
        success: () => {
          // 登录成功后自动开始抽奖
          setTimeout(() => {
            this.startLottery();
          }, 1000);
        }
      });
    }, 1500);
  },

  // 启动抽奖 - 主要功能
  startLottery() {
    console.log('付款抽奖按钮被点击');
    
    // 检查登录状态
    if (!this.data.isLoggedIn) {
      // 没有登录，执行登录流程
      console.log('用户未登录，开始登录流程');
      this.wxLogin();
      return;
    }
    
    // 已登录，开始抽奖
    wx.showModal({
      title: '开始抽奖',
      content: '确定要开始抽奖吗？',
      success: (res) => {
        if (res.confirm) {
          wx.showLoading({ title: '抽奖中...' });
          
          // 模拟抽奖过程
          setTimeout(() => {
            wx.hideLoading();
            
            const prizes = ['一等奖', '二等奖', '三等奖', '谢谢参与'];
            const randomPrize = prizes[Math.floor(Math.random() * prizes.length)];
            
            wx.showModal({
              title: '抽奖结果',
              content: `恭喜您抽中了：${randomPrize}`,
              showCancel: false
            });
          }, 2000);
        }
      }
    });
  },

  // 跳转到游戏启动器
  goToGameLauncher() {
    wx.navigateTo({
      url: '/pages/game-launcher/game-launcher'
    });
  },

  // 分享功能
  onShareAppMessage() {
    return {
      title: '异企趣玩 - 抽奖啦！',
      path: '/pages/index/index'
    };
  }
});
