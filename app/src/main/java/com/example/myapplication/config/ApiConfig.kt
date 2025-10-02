package com.example.myapplication.config

/**
 * 统一API配置类
 * 基于unified_api_config.json标准化接口调用
 */
object ApiConfig {
    
    // 基础配置
    const val BASE_URL = "https://yiqilishi.com.cn/"
    const val API_BASE = "api/"
    const val ADMIN_BASE = "gWRGDVqZTd.php"
    
    // 完整API地址
    const val API_URL = BASE_URL + API_BASE
    
    // 统一接口端点
    object Endpoints {
        // 认证相关
        const val WECHAT_LOGIN = "wechat/login"
        const val GET_USERINFO = "wechat/userinfo"
        
        // 支付相关
        const val CREATE_ORDER = "pay/create"
        const val QUERY_ORDER = "pay/query"
        const val PAY_NOTIFY = "pay/notify"
        
        // 抽奖相关
        const val GET_PRIZES = "lottery/prizes"
        const val DRAW = "lottery/draw"
        
        // 设备相关
        const val GET_DEVICE_INFO = "device/info"
        const val GET_DEVICE_CONFIG = "device/config"
        
        // 二维码相关
        const val GENERATE_QRCODE = "qrcode/generate"
    }
    
    // 统一响应格式
    object ResponseFormat {
        const val SUCCESS_CODE = 1
        const val ERROR_CODE = 0
        const val SUCCESS_MSG = "操作成功"
    }
    
    // 通用请求头
    object Headers {
        const val CONTENT_TYPE = "application/json"
        const val ACCEPT = "application/json"
        const val USER_AGENT = "YiQiLiShi-Android/1.0"
    }
    
    // 超时配置
    object Timeout {
        const val CONNECT_TIMEOUT = 10L // 秒
        const val READ_TIMEOUT = 30L // 秒
        const val WRITE_TIMEOUT = 30L // 秒
    }
    
    // 构建完整URL
    fun buildUrl(endpoint: String): String {
        return API_URL + endpoint
    }
    
    // 检查响应是否成功
    fun isSuccess(code: Int): Boolean {
        return code == ResponseFormat.SUCCESS_CODE
    }
}