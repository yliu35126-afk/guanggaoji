package com.example.myapplication.api

import com.example.myapplication.model.DeviceInitResponse
import com.example.myapplication.model.DeviceRegisterResponse
import com.example.myapplication.model.PrizeDetailResponse
import com.example.myapplication.model.PrizeListResponse
import com.example.myapplication.model.SmartLotteryRequest
import com.example.myapplication.model.SmartLotteryResponse
import com.example.myapplication.model.CurrentConfigResponse
import retrofit2.Call
import retrofit2.http.*

/**
 * API接口
 * 后端地址：http://127.0.0.1:8000/
 * API模块路径：使用 api/ 前缀
 */
interface PrizeApiService {
    
    /**
     * 获取奖品列表（主路径：prizeapi/list）
     */
    @GET("prizeapi/list")
    fun getPrizeList(
        @Query("page") page: Int = 1,
        @Query("limit") limit: Int = 5,
        @Query("status") status: Int = 1,
        @Query("device_id") deviceId: String,
        @Query("config_id") configId: String
    ): Call<PrizeListResponse>

    /**
     * 获取奖品列表（备用路径：prize/list，用于线上仅暴露旧路由时兜底）
     */
    @GET("prize/list")
    fun getPrizeListAlt(
        @Query("page") page: Int = 1,
        @Query("limit") limit: Int = 5,
        @Query("status") status: Int = 1,
        @Query("device_id") deviceId: String,
        @Query("config_id") configId: String
    ): Call<PrizeListResponse>
    
    /**
     * 获取奖品详情（主路径）
     */
    @GET("prizeapi/detail")
    fun getPrizeDetail(
        @Query("id") id: Int
    ): Call<PrizeDetailResponse>

    /**
     * 设备注册/更新
     */
    @FormUrlEncoded
    @POST("device/register")
    fun registerDevice(
        @Field("device_id") deviceId: String,
        @Field("install_location") installLocation: String? = null,
        @Field("merchant") merchant: String? = null,
        @Field("purchase_info") purchaseInfo: String? = null,
        @Field("is_debug") isDebug: Int = 0
    ): Call<DeviceRegisterResponse>
    
    /**
     * 设备初始化状态检测
     */
    @FormUrlEncoded
    @POST("device/init")
    fun initDevice(
        @Field("device_id") deviceId: String
    ): Call<DeviceInitResponse>

    /**
     * 查询设备当前展示的分润配置
     */
    @GET("device/currentConfig")
    fun currentConfig(
        @Query("device_id") deviceId: String
    ): Call<CurrentConfigResponse>

    /**
     * 更新设备安装位置
     */
    @FormUrlEncoded
    @POST("device/updateLocation")
    fun updateInstallLocation(
        @Field("device_id") deviceId: String,
        @Field("install_location") installLocation: String
    ): Call<DeviceRegisterResponse>
    
    /**
     * 根据设备ID和配置ID获取分润奖品数据（主路径：prizeapi/list_fenrun）
     */
    @GET("prizeapi/list_fenrun")
    fun getProfitPrizes(
        @Query("device_id") deviceId: String,
        @Query("config_id") configId: String,
        @Query("limit") limit: Int = 16
    ): Call<PrizeListResponse>

    /**
     * 根据设备ID和配置ID获取分润奖品数据（备用路径：prize/list_fenrun）
     */
    @GET("prize/list_fenrun")
    fun getProfitPrizesAlt(
        @Query("device_id") deviceId: String,
        @Query("config_id") configId: String,
        @Query("limit") limit: Int = 16
    ): Call<PrizeListResponse>
    
    /**
     * 智能抽奖接口
     */
    @POST("device/smartLottery")
    fun smartLottery(
        @Body request: SmartLotteryRequest
    ): Call<SmartLotteryResponse>
}
