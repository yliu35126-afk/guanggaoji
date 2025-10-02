// pages/index/index.ts - 2025年正确的登录方式
Page({
  data: {
    userInfo: null as any,
    isLoggedIn: false,
    showLoginCard: true
  },

  onLoad() {
    console.log('首页加载')
    this.checkLoginStatus()
  },

  onShow() {
    this.checkLoginStatus()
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

  // 处理登录
  handleLogin() {
    console.log('首页handleLogin called')
    if (this.data.isLoggedIn) {
      // 已登录，直接扫码
      this.startScan()
    } else {
      // 2025年正确的登录方式：无感登录
      this.silentLogin()
    }
  },

  // 2025年推荐：无感登录
  silentLogin() {
    console.log('=== 首页无感登录流程 ===')
    
    wx.showLoading({
      title: '登录中...',
    });

    // wx.login 获取 code
    wx.login({
      success: (res) => {
        if (res.code) {
          console.log('获取 code 成功:', res.code)
          this.loginWithCode(res.code)
        } else {
          wx.hideLoading();
          wx.showToast({
            title: '获取登录凭证失败',
            icon: 'none'
          });
        }
      },
      fail: (err) => {
        wx.hideLoading();
        console.error('wx.login 失败:', err);
        wx.showToast({
          title: '登录失败',
          icon: 'none'
        });
      }
    });
  },

  // 用 code 登录后端
  loginWithCode(code: string) {
    const request = require('../../utils/request.js');
    const config = require('../../config/api.js');
    
    request.request({
      url: config.api.wechatLogin,
      method: 'POST',
      data: {
        code: code
      }
    })
    .then((response: any) => {
      wx.hideLoading();
      console.log('首页登录成功:', response);
      
      const { token, user_id, nickname, avatar } = response.data;
      
      // 保存登录信息
      wx.setStorageSync('token', token);
      
      const userInfo = {
        nickName: nickname,
        avatarUrl: avatar,
        userId: user_id
      };
      
      wx.setStorageSync('userInfo', userInfo);
      
      this.setData({
        userInfo: userInfo,
        isLoggedIn: true,
        showLoginCard: false
      });

      wx.showToast({
        title: '登录成功',
        icon: 'success'
      });
    })
    .catch((error: any) => {
      wx.hideLoading();
      console.error('登录失败:', error);
      wx.showToast({
        title: '登录失败，请重试',
        icon: 'none'
      });
    });
  },

  // 开始扫码
  startScan() {
    wx.scanCode({
      success: (res) => {
        console.log('扫码成功:', res.result);
        wx.showToast({
          title: '扫码成功: ' + res.result,
          icon: 'none',
          duration: 2000
        });
      },
      fail: (err) => {
        console.error('扫码失败:', err);
        wx.showToast({
          title: '扫码失败',
          icon: 'none'
        });
      }
    });
  },

  // 分享小程序
  onShareAppMessage() {
    return {
      title: '分享小程序',
      path: '/pages/index/index'
    }
  }
});
