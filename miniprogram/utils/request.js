// utils/request.js
const config = require('../config/api.js');

class Request {
  constructor() {
    this.baseUrl = config.apiUrl;  // 修改为使用apiUrl
  }
  
  // 通用请求方法
  request(options) {
    const { url, method = 'GET', data = {}, needAuth = false, showLoading = true } = options;
    
    return new Promise((resolve, reject) => {
      const header = {
        'Content-Type': 'application/json'
      };
      
      // 如果需要认证，添加token
      if (needAuth) {
        const token = wx.getStorageSync('token');
        if (!token) {
          this.redirectToLogin();
          reject(new Error('未登录'));
          return;
        }
        header['Authorization'] = `Bearer ${token}`;
      }
      
      if (showLoading) {
        wx.showLoading({
          title: '加载中...',
          mask: true
        });
      }
      
      wx.request({
        url: `${this.baseUrl}${url}`,
        method,
        data,
        header,
        success: (response) => {
          if (showLoading) {
            wx.hideLoading();
          }
          
          const { data: responseData } = response;
          
          // 增强错误处理
          if (response.statusCode !== 200) {
            const errorMsg = `网络错误 (${response.statusCode})`;
            console.error('HTTP错误:', response.statusCode, response);
            wx.showToast({
              title: errorMsg,
              icon: 'none'
            });
            reject(new Error(errorMsg));
            return;
          }
          
          if (!responseData) {
            const errorMsg = '服务器返回数据为空';
            console.error('响应数据为空:', response);
            wx.showToast({
              title: errorMsg,
              icon: 'none'
            });
            reject(new Error(errorMsg));
            return;
          }
          
          if (responseData.code === 401) {
            // token过期
            this.handleTokenExpired();
            reject(new Error('token已过期，请重新登录'));
          } else if (responseData.code === 1) {
            resolve(responseData);
          } else {
            const errorMsg = responseData.msg || '请求失败';
            console.error('业务错误:', responseData);
            // 不在这里显示toast，让调用方决定是否显示
            reject(new Error(errorMsg));
          }
        },
        fail: (error) => {
          if (showLoading) {
            wx.hideLoading();
          }
          
          let errorMsg = '网络错误';
          console.error('请求失败:', error);
          
          if (error.errMsg) {
            if (error.errMsg.includes('timeout')) {
              errorMsg = '请求超时，请重试';
            } else if (error.errMsg.includes('fail')) {
              errorMsg = '网络连接失败';
            } else if (error.errMsg.includes('404')) {
              errorMsg = '接口不存在';
            }
          }
          
          // 不在这里显示toast，让调用方决定是否显示
          reject(new Error(errorMsg));
        }
      });
    });
  }
  
  // 处理token过期
  handleTokenExpired() {
    console.log('Token已过期，清理本地存储');
    wx.removeStorageSync('token');
    wx.removeStorageSync('userInfo');
    
    // 不显示弹窗，直接静默处理
    // 让调用方自行处理token过期的情况
  }
  
  // 跳转到登录页
  redirectToLogin() {
    wx.showModal({
      title: '提示',
      content: '登录已过期，请重新登录',
      showCancel: false,
      success: () => {
        wx.switchTab({
          url: '/pages/my/my'
        });
      }
    });
  }
}

module.exports = new Request();
