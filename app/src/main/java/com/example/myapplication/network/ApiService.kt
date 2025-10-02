package com.example.myapplication.network

import com.example.myapplication.model.*
import retrofit2.Call
import retrofit2.http.*

/**
 * 统一API服务接口
 * 整合所有后端API调用，确保与后端UnifiedResponse格式一致
 */
interface ApiService {
    
    // ==================== 设备相关 ====================
    
    /**
     * 设备注册
     */
    @POST("device/register")
    fun registerDevice(
        @Body request: Map<String, Any>
    ): Call<ApiResponse<DeviceRegisterResponse>>
    
    /**
     * 设备初始化
     */
    @GET("device/init")
    fun initDevice(
        @Query("device_id") deviceId: String
    ): Call<ApiResponse<DeviceInit>>
    
    /**
     * 获取设备信息
     */
    @GET("device/info")
    fun getDeviceInfo(
        @Query("device_id") deviceId: String
    ): Call<ApiResponse<Device>>
    
    /**
     * 设备访问记录
     */
    @POST("device/access")
    fun deviceAccess(
        @Body request: Map<String, Any>
    ): Call<ApiResponse<Any>>
    
    // ==================== 奖品相关 ====================
    
    /**
     * 获取奖品列表
     */
    @GET("prize/index")
    fun getPrizeList(
        @Query("page") page: Int = 1,
        @Query("limit") limit: Int = 10,
        @Query("status") status: Int = 1,
        @Query("device_id") deviceId: String? = null
    ): Call<ApiResponse<PrizeListResponse>>
    
    /**
     * 获取奖品详情
     */
    @GET("prize/detail")
    fun getPrizeDetail(
        @Query("id") id: Int
    ): Call<ApiResponse<Prize>>
    
    /**
     * 获取分润奖品
     */
    @GET("prize/profit")
    fun getProfitPrizes(
        @Query("device_id") deviceId: String,
        @Query("config_id") configId: Int,
        @Query("limit") limit: Int = 16
    ): Call<ApiResponse<List<Prize>>>
    
    // ==================== 抽奖相关 ====================
    
    /**
     * 智能抽奖
     */
    @POST("lottery/smart")
    fun smartLottery(
        @Body request: SmartLotteryRequest
    ): Call<ApiResponse<SmartLotteryResult>>
    
    // ==================== 支付相关 ====================
    
    /**
     * 创建支付订单
     */
    @POST("pay/create")
    fun createPayOrder(
        @Body request: Map<String, Any>
    ): Call<ApiResponse<PayOrderResponse>>
    
    /**
     * 查询支付状态
     */
    @GET("pay/query")
    fun queryPayStatus(
        @Query("order_no") orderNo: String,
        @Query("token") token: String? = null
    ): Call<ApiResponse<PayStatusResponse>>
    
    /**
     * 继续支付
     */
    @POST("pay/continue")
    fun continuePayment(
        @Body request: Map<String, Any>
    ): Call<ApiResponse<PayOrderResponse>>
    
    // ==================== 用户相关 ====================
    
    /**
     * 微信登录
     */
    @POST("wechat/login")
    fun wechatLogin(
        @Body request: Map<String, Any>
    ): Call<ApiResponse<WechatLoginResponse>>
    
    /**
     * 获取用户信息
     */
    @GET("wechat/userinfo")
    fun getUserInfo(
        @Query("openid") openid: String
    ): Call<ApiResponse<UserInfo>>
    
    // ==================== 订单相关 ====================
    
    /**
     * 获取用户订单列表
     */
    @GET("orders/index")
    fun getUserOrders(
        @Query("openid") openid: String,
        @Query("page") page: Int = 1,
        @Query("limit") limit: Int = 10
    ): Call<ApiResponse<OrderListResponse>>
    
    // ==================== 二维码相关 ====================
    
    /**
     * 生成二维码
     */
    @POST("qrcode/generate")
    fun generateQrCode(
        @Body request: Map<String, Any>
    ): Call<ApiResponse<QrCodeResponse>>
}

/**
 * 统一API响应格式
 * 与后端UnifiedResponse保持一致
 */
data class ApiResponse<T>(
    val code: Int,
    val msg: String,
    val data: T?
) {
    fun isSuccess(): Boolean = code == 1
    fun isError(): Boolean = code == 0
    fun isParamError(): Boolean = code == -1
    fun isAuthError(): Boolean = code == -2
}

// ==================== 响应数据模型 ====================

data class DeviceRegisterResponse(
    val device_id: String,
    val status: String
)

data class PrizeListResponse(
    val total: Int,
    val per_page: Int,
    val current_page: Int,
    val last_page: Int,
    val data: List<Prize>
)

data class SmartLotteryResult(
    val prize_id: Int,
    val prize_name: String,
    val prize_image: String,
    val is_win: Boolean,
    val order_no: String?
)

data class PayOrderResponse(
    val order_no: String,
    val pay_url: String?,
    val qr_code: String?,
    val amount: Double
)

data class PayStatusResponse(
    val order_no: String,
    val status: Int,
    val pay_time: String?,
    val amount: Double
)

data class WechatLoginResponse(
    val openid: String,
    val access_token: String,
    val expires_in: Int
)

data class UserInfo(
    val openid: String,
    val nickname: String,
    val avatar: String,
    val phone: String?
)

data class OrderListResponse(
    val total: Int,
    val per_page: Int,
    val current_page: Int,
    val last_page: Int,
    val data: List<Order>
)

data class Order(
    val id: Int,
    val order_no: String,
    val prize_name: String,
    val amount: Double,
    val status: Int,
    val create_time: String
)

data class QrCodeResponse(
    val qr_code: String,
    val qr_url: String
)