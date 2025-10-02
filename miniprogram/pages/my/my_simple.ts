// pages/my/my.ts - 简化版登录
Page({
  data: {
    userInfo: null as any,
    isLoggedIn: false
  },

  onLoad() {
    console.log('我的页面加载')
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
        userInfo: userInfo
      });
    } else {
      this.setData({
        isLoggedIn: false,
        userInfo: null
      });
    }
  },

  // 处理登录
  handleLogin() {
    if (this.data.isLoggedIn) {
      this.showUserProfile()
    } else {
      this.doLogin()
    }
  },

  // 执行登录 - 最简单直接的方式
  doLogin() {
    console.log('开始登录流程')
    
    // 直接获取用户信息
    wx.getUserProfile({
      desc: '用于显示用户头像和昵称',
      success: (res) => {
        console.log('获取用户信息成功:', res);
        
        wx.showLoading({
          title: '登录中...',
        });
        
        // 获取登录凭证
        wx.login({
          success: (loginRes) => {
            if (loginRes.code) {
              // 调用后端登录接口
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
        isLoggedIn: true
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

  // 显示用户资料
  showUserProfile() {
    wx.showActionSheet({
      itemList: ['编辑资料', '退出登录'],
      success: (res) => {
        if (res.tapIndex === 0) {
          // 编辑资料
          wx.navigateTo({
            url: '/pages/profile/profile'
          });
        } else if (res.tapIndex === 1) {
          // 退出登录
          this.logout();
        }
      }
    });
  },

  // 退出登录
  logout() {
    wx.showModal({
      title: '确认退出',
      content: '确定要退出登录吗？',
      success: (res) => {
        if (res.confirm) {
          wx.removeStorageSync('token');
          wx.removeStorageSync('userInfo');
          this.setData({
            isLoggedIn: false,
            userInfo: null
          });
          wx.showToast({
            title: '已退出登录',
            icon: 'success'
          });
        }
      }
    });
  }
});
