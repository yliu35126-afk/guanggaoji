// pages/index/index.ts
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
      // 未登录，先登录
      this.doLogin()
    }
  },

  // 执行登录 - 简单直接的方式
  doLogin() {
    console.log('首页开始登录流程')
    
    wx.getUserProfile({
      desc: '用于显示用户头像和昵称',
      success: (res) => {
        console.log('获取用户信息成功:', res);
        
        wx.showLoading({
          title: '登录中...',
        });
        
        wx.login({
          success: (loginRes) => {
            if (loginRes.code) {
              this.callBackendLogin(loginRes.code, res.userInfo);
            } else {
              wx.hideLoading();
              wx.showToast({
                title: '获取登录凭证失败',
                icon: 'none'
              });
            }
          },
          fail: () => {
            wx.hideLoading();
            wx.showToast({
              title: '登录失败',
              icon: 'none'
            });
          }
        });
      },
      fail: (err) => {
        console.log('用户拒绝授权:', err);
        wx.showModal({
          title: '提示',
          content: '需要获取您的头像和昵称，请授权后继续',
          confirmText: '重新授权',
          cancelText: '取消',
          success: (modalRes) => {
            if (modalRes.confirm) {
              this.doLogin();
            }
          }
        });
      }
    });
  },

  // 调用后端登录接口
  callBackendLogin(code: string, userInfo: any) {
    const request = require('../../utils/request.js');
    const config = require('../../config/api.js');
    
    request.request({
      url: config.api.wechatLogin,
      method: 'POST',
      data: {
        code: code,
        userInfo: userInfo
      }
    })
    .then((response: any) => {
      wx.hideLoading();
      console.log('登录成功:', response);
      
      const { token } = response.data;
      
      // 保存登录信息
      wx.setStorageSync('token', token);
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
