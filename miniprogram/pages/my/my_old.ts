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

  // 测试授权弹窗
  testAuth() {
    console.log('=== 测试授权弹窗 ===');
    wx.getUserProfile({
      desc: '测试获取用户头像和昵称',
      success: (res) => {
        console.log('授权成功:', res);
        wx.showModal({
          title: '授权成功',
          content: `昵称: ${res.userInfo.nickName}
头像: ${res.userInfo.avatarUrl.slice(-20)}`,
          showCancel: false
        });
      },
      fail: (err) => {
        console.log('授权失败:', err);
        wx.showModal({
          title: '授权失败',
          content: `错误信息: ${err.errMsg}`,
          showCancel: false
        });
      }
    });
  },

  // 跳转到订单页面
  goToOrders() {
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
      // 开始正确的登录流程
      this.startLogin()
    }
  },

  // 开始登录流程 - 第一步：获取 code
  startLogin() {
    console.log('=== 开始正确的登录流程 ===')
    console.log('第一步：wx.login 获取 code')
    
    wx.showLoading({
      title: '准备登录...',
    });

    // 第一步：先用 wx.login 获取 code
    wx.login({
      success: (res) => {
        wx.hideLoading();
        if (res.code) {
          console.log('获取 code 成功:', res.code)
          // 第二步：用 code 登录后端（获取默认用户信息）
          this.loginWithCode(res.code)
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

  // 第二步：用 code 登录后端
  loginWithCode(code: string) {
    console.log('第二步：用 code 登录后端，获取 token 和默认用户信息')
    
    wx.showLoading({
      title: '登录中...',
    });

    const request = require('../../utils/request.js');
    const config = require('../../config/api.js');
    
    request.request({
      url: config.api.wechatLogin,
      method: 'POST',
      data: {
        code: code    // 只发送 code
      }
    })
    .then((response: any) => {
      wx.hideLoading();
      console.log('后端登录成功:', response);
      
      const { token, user_id, nickname, avatar, is_new } = response.data;
      
      // 保存登录信息
      wx.setStorageSync('token', token);
      
      // 构造用户信息对象
      const userInfo = {
        nickName: nickname,
        avatarUrl: avatar,
        userId: user_id
      };
      
      wx.setStorageSync('userInfo', userInfo);
      
      this.setData({
        userInfo: userInfo,
        isLoggedIn: true
      });

      wx.showToast({
        title: '登录成功',
        icon: 'success'
      });

      // 第三步：如果是新用户，提示获取真实微信信息
      if (is_new) {
        setTimeout(() => {
          this.promptGetRealUserInfo();
        }, 1000);
      }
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

  // 第三步：提示获取真实微信信息
  promptGetRealUserInfo() {
    console.log('第三步：提示用户获取真实微信头像和昵称')
    
    wx.showModal({
      title: '完善个人资料',
      content: '为了提供更好的服务，建议使用您的微信头像和昵称。是否获取？',
      confirmText: '获取微信信息',
      cancelText: '稍后再说',
      success: (modalRes) => {
        if (modalRes.confirm) {
          // 用户同意，获取真实微信信息
          this.getRealUserInfo()
        }
        // 如果用户取消，就保持默认信息，不做任何操作
      }
    });
  },

  // 第四步：获取真实微信信息
  getRealUserInfo() {
    console.log('第四步：调用 wx.getUserProfile 获取真实微信信息')
    
    wx.getUserProfile({
      desc: '用于个性化显示您的头像和昵称',
      success: (res) => {
        console.log('获取真实微信信息成功:', res.userInfo)
        console.log('真实昵称:', res.userInfo.nickName)
        console.log('真实头像:', res.userInfo.avatarUrl)
        
        // 第五步：上传真实信息到后端
        this.updateRealUserInfo(res.userInfo)
      },
      fail: (err) => {
        console.error('用户拒绝授权或获取失败:', err)
        wx.showToast({
          title: '获取微信信息失败',
          icon: 'none'
        });
      }
    });
  },

  // 第五步：上传真实信息到后端
  updateRealUserInfo(wechatUserInfo: any) {
    console.log('第五步：上传真实微信信息到后端')
    
    wx.showLoading({
      title: '更新资料中...',
    });

    const request = require('../../utils/request.js');
    const config = require('../../config/api.js');
    const token = wx.getStorageSync('token');
    
    request.request({
      url: config.api.updateUserInfo,
      method: 'POST',
      header: { 
        'Authorization': 'Bearer ' + token 
      },
      data: {
        nickname: wechatUserInfo.nickName,
        avatar: wechatUserInfo.avatarUrl,
        gender: wechatUserInfo.gender,
        country: wechatUserInfo.country,
        province: wechatUserInfo.province,
        city: wechatUserInfo.city
      }
    })
    .then((response: any) => {
      wx.hideLoading();
      console.log('真实用户信息上传成功:', response);
      
      // 更新本地存储的用户信息
      const currentUserInfo = wx.getStorageSync('userInfo');
      const updatedUserInfo = {
        ...currentUserInfo,
        nickName: wechatUserInfo.nickName,
        avatarUrl: wechatUserInfo.avatarUrl
      };
      
      wx.setStorageSync('userInfo', updatedUserInfo);
      
      this.setData({
        userInfo: updatedUserInfo
      });

      wx.showToast({
        title: '资料更新成功',
        icon: 'success'
      });
    })
    .catch((error: any) => {
      wx.hideLoading();
      console.error('更新用户信息失败:', error);
      wx.showToast({
        title: '资料更新失败',
        icon: 'none'
      });
    });
  },

  // 第三步：获取用户头像昵称
  getUserInfo(code: string) {
    console.log('第三步：调用 wx.getUserProfile 获取用户信息')
    
    // 必须在用户点击事件中调用 wx.getUserProfile
    wx.getUserProfile({
      desc: '用于完善个人资料',
      success: (res) => {
        console.log('===== wx.getUserProfile 完整返回数据 =====')
        console.log('完整响应:', res)
        console.log('userInfo:', res.userInfo)
        console.log('昵称:', res.userInfo.nickName)
        console.log('头像:', res.userInfo.avatarUrl)
        console.log('性别:', res.userInfo.gender)
        console.log('国家:', res.userInfo.country)
        console.log('省份:', res.userInfo.province)
        console.log('城市:', res.userInfo.city)
        console.log('============================================')
        
        // 检查是否获取到真实信息
        if (res.userInfo.nickName === '微信用户' || res.userInfo.avatarUrl.includes('/132')) {
          console.log('⚠️ 获取到的是默认信息，不是真实微信信息')
          
          // 提示用户手动设置
          wx.showModal({
            title: '提示',
            content: '微信已启用隐私保护，无法直接获取您的真实头像和昵称。您可以手动设置个性化头像和昵称。',
            confirmText: '去设置',
            cancelText: '使用默认',
            success: (modalRes) => {
              if (modalRes.confirm) {
                // 跳转到手动设置页面
                wx.navigateTo({
                  url: '/pages/profile/profile'
                });
              } else {
                // 使用默认信息继续登录
                this.loginWithCode(code, res.userInfo)
              }
            }
          });
        } else {
          console.log('✅ 获取到真实微信信息')
          // 先用 code 登录获取 token，再更新用户信息
          this.loginWithCode(code, res.userInfo)
        }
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
      url: config.api.updateUserInfo, // 需要添加这个API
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
        isLoggedIn: true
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
        isLoggedIn: true
      });

      wx.showToast({
        title: '登录成功',
        icon: 'success'
      });
    });
  },

  // 原来的 doLogin 改名，保留测试用
  doLogin() {
    console.log('开始登录流程 - 强制授权')
    
    // 重要：wx.getUserProfile 必须在用户交互事件中调用
    // 如果用户之前已经授权过，这里仍然会弹出授权弹窗
    wx.getUserProfile({
      desc: '获取您的头像和昵称，用于个性化显示',
      success: (res) => {
        console.log('用户授权成功，获取到用户信息:', res);
        console.log('昵称:', res.userInfo.nickName);
        console.log('头像:', res.userInfo.avatarUrl);
        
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
      itemList: ['编辑资料', '重置授权状态', '退出登录'],
      success: (res) => {
        if (res.tapIndex === 0) {
          // 编辑资料
          wx.navigateTo({
            url: '/pages/profile/profile'
          });
        } else if (res.tapIndex === 1) {
          // 重置授权状态（清除缓存）
          this.resetAuthStatus();
        } else if (res.tapIndex === 2) {
          // 退出登录
          this.logout();
        }
      }
    });
  },

  // 重置授权状态
  resetAuthStatus() {
    wx.showModal({
      title: '重置授权',
      content: '这将清除本地存储的登录信息，下次登录时会重新弹出授权弹窗',
      confirmText: '确定重置',
      cancelText: '取消',
      success: (res) => {
        if (res.confirm) {
          // 清除本地存储
          wx.removeStorageSync('token');
          wx.removeStorageSync('userInfo');
          
          this.setData({
            isLoggedIn: false,
            userInfo: null
          });
          
          wx.showToast({
            title: '授权状态已重置',
            icon: 'success'
          });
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
