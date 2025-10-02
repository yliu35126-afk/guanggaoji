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
      // 未登录，开始正确的登录流程
      this.startLogin()
    }
  },

  // 开始登录流程 - 第一步：获取 code
  startLogin() {
    console.log('=== 首页开始登录流程 ===')
    console.log('第一步：获取微信登录 code')
    
    wx.showLoading({
      title: '准备登录...',
    });

    // 第一步：先用 wx.login 获取 code
    wx.login({
      success: (res) => {
        wx.hideLoading();
        if (res.code) {
          console.log('获取 code 成功:', res.code)
          // 第二步：提示用户授权获取头像昵称
          this.promptUserAuth(res.code)
        } else {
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

  // 第二步：提示用户授权
  promptUserAuth(code: string) {
    console.log('第二步：提示用户授权获取头像昵称')
    
    wx.showModal({
      title: '授权提示',
      content: '为了提供更好的服务，需要获取您的头像和昵称信息',
      confirmText: '授权登录',
      cancelText: '暂不授权',
      success: (modalRes) => {
        if (modalRes.confirm) {
          // 用户同意，开始获取用户信息
          this.getUserInfo(code)
        } else {
          // 用户拒绝授权
          wx.showToast({
            title: '取消授权',
            icon: 'none'
          });
        }
      }
    });
  },

  // 第三步：获取用户头像昵称
  getUserInfo(code: string) {
    console.log('第三步：调用 wx.getUserProfile 获取用户信息')
    
    wx.getUserProfile({
      desc: '用于完善个人资料',
      success: (res) => {
        console.log('获取用户信息成功:', res.userInfo)
        
        // 先用 code 登录获取 token，再更新用户信息
        this.loginWithCode(code, res.userInfo)
      },
      fail: (err) => {
        console.error('用户拒绝授权或获取失败:', err)
        wx.showToast({
          title: '获取用户信息失败',
          icon: 'none'
        });
      }
    });
  },

  // 第四步：先用 code 登录
  loginWithCode(code: string, userInfo: any) {
    console.log('第四步：先用 code 登录获取 token')
    
    wx.showLoading({
      title: '登录中...',
    });

    const request = require('../../utils/request.js');
    const config = require('../../config/api.js');
    
    // 第一次请求：只用 code 登录
    request.request({
      url: config.api.wechatLogin,
      method: 'POST',
      data: {
        code: code    // 只发送 code
      }
    })
    .then((response: any) => {
      console.log('code 登录成功:', response);
      
      const { token } = response.data;
      
      // 保存 token
      wx.setStorageSync('token', token);
      
      // 第五步：用 token 更新用户信息
      this.updateUserInfo(token, userInfo)
    })
    .catch((error: any) => {
      wx.hideLoading();
      console.error('code 登录失败:', error);
      wx.showToast({
        title: '登录失败，请重试',
        icon: 'none'
      });
    });
  },

  // 第五步：更新用户信息
  updateUserInfo(token: string, userInfo: any) {
    console.log('第五步：更新用户头像和昵称')
    
    const request = require('../../utils/request.js');
    const config = require('../../config/api.js');
    
    // 第二次请求：更新用户信息
    request.request({
      url: config.api.updateUserInfo,
      method: 'POST',
      header: { 
        Authorization: 'Bearer ' + token 
      },
      data: {
        nickname: userInfo.nickName,
        avatar: userInfo.avatarUrl,
        gender: userInfo.gender,
        country: userInfo.country,
        province: userInfo.province,
        city: userInfo.city
      }
    })
    .then((response: any) => {
      wx.hideLoading();
      console.log('用户信息更新成功:', response);
      
      // 保存完整的用户信息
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
      console.error('更新用户信息失败:', error);
      
      // 即使更新失败，也算登录成功，只是用默认信息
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
    });
  },

  // 保留原来的 doLogin 方法作为备用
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
