package com.example.myapplication.repository

import android.util.Log
import com.example.myapplication.model.Prize
import com.example.myapplication.model.PrizeDetailResponse
import com.example.myapplication.model.PrizeListResponse
import com.example.myapplication.network.ApiManager
import com.example.myapplication.network.ApiResponse
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

/**
 * 奖品数据仓库 - 管理奖品相关的API调用
 */
class PrizeRepository {
    
    private val TAG = "PrizeRepository"
    
    /**
     * 获取奖品列表
     * @param page 页码
     * @param limit 每页数量
     * @param deviceId 设备ID
     * @param onSuccess 成功回调
     * @param onError 错误回调
     * @param onDeviceNotBound 设备未绑定供应商回调 - 传递设备ID用于显示
     */
    fun getPrizeList(
        page: Int = 1,
        limit: Int = 16, // 获取16个奖品用于填满格子
        deviceId: String,
        onSuccess: (List<Prize>) -> Unit,
        onError: (String) -> Unit,
        onDeviceNotBound: ((String) -> Unit)? = null
    ) {
        Log.d(TAG, "正在获取奖品列表: page=$page, limit=$limit")
        Log.d(TAG, "deviceId参数: '$deviceId'")
        Log.d(TAG, "deviceId是否为空: ${deviceId.isEmpty()}")
        
        ApiManager.apiService.getPrizeList(page, limit, 1, deviceId)
            .enqueue(object : Callback<ApiResponse<PrizeListResponse>> {
                override fun onResponse(
                    call: Call<ApiResponse<PrizeListResponse>>,
                    response: Response<ApiResponse<PrizeListResponse>>
                ) {
                    if (response.isSuccessful) {
                        val apiResponse = response.body()
                        if (apiResponse?.isSuccess() == true && apiResponse.data != null) {
                            Log.d(TAG, "获取奖品列表成功: ${apiResponse.data.data.size}个奖品")
                            onSuccess(apiResponse.data.data)
                        } else {
                            val errorMsg = apiResponse?.msg ?: "获取奖品列表失败"
                            Log.e(TAG, "API返回错误: $errorMsg")
                            
                            // 检查是否是设备相关的错误，需要显示设备初始化状态
                            if (errorMsg.contains("该设备未绑定奖品供应商") || 
                                errorMsg.contains("无法获取奖品") ||
                                errorMsg.contains("设备不存在") ||
                                errorMsg.contains("设备未注册")) {
                                Log.w(TAG, "设备相关错误，设备ID: $deviceId, 错误: $errorMsg")
                                onDeviceNotBound?.invoke(deviceId) ?: onError(errorMsg)
                            } else {
                                onError(errorMsg)
                            }
                        }
                    } else {
                        val errorMsg = "网络请求失败: ${response.code()}"
                        Log.e(TAG, errorMsg)
                        onError(errorMsg)
                    }
                }
                
                override fun onFailure(call: Call<PrizeListResponse>, t: Throwable) {
                    val errorMsg = "网络连接失败: ${t.message}"
                    Log.e(TAG, errorMsg, t)
                    onError(errorMsg)
                }
            })
    }
    
    /**
     * 获取奖品详情
     * @param id 奖品ID
     * @param onSuccess 成功回调
     * @param onError 错误回调
     */
    fun getPrizeDetail(
        id: Int,
        onSuccess: (Prize) -> Unit,
        onError: (String) -> Unit
    ) {
        Log.d(TAG, "正在获取奖品详情: id=$id")
        
        ApiManager.apiService.getPrizeDetail(id)
            .enqueue(object : Callback<PrizeDetailResponse> {
                override fun onResponse(
                    call: Call<PrizeDetailResponse>,
                    response: Response<PrizeDetailResponse>
                ) {
                    if (response.isSuccessful) {
                        val result = response.body()
                        if (result != null && result.code == 1) {
                            Log.d(TAG, "获取奖品详情成功: ${result.data.prizeName}")
                            onSuccess(result.data)
                        } else {
                            val errorMsg = result?.msg ?: "获取奖品详情失败"
                            Log.e(TAG, "API返回错误: $errorMsg")
                            onError(errorMsg)
                        }
                    } else {
                        val errorMsg = "网络请求失败: ${response.code()}"
                        Log.e(TAG, errorMsg)
                        onError(errorMsg)
                    }
                }
                
                override fun onFailure(call: Call<PrizeDetailResponse>, t: Throwable) {
                    val errorMsg = "网络连接失败: ${t.message}"
                    Log.e(TAG, errorMsg, t)
                    onError(errorMsg)
                }
            })
    }
    
    /**
     * 根据设备ID和配置ID获取分润奖品数据
     * @param deviceId 设备ID
     * @param configId 分润配置ID
     * @param onSuccess 成功回调
     * @param onError 错误回调
     */
    fun getProfitPrizes(
        deviceId: String,
        configId: String,
        onSuccess: (List<Prize>) -> Unit,
        onError: (String) -> Unit
    ) {
        Log.d(TAG, "正在获取分润奖品数据: deviceId=$deviceId, configId=$configId")
        
        ApiManager.apiService.getProfitPrizes(deviceId, configId, 16)
            .enqueue(object : Callback<PrizeListResponse> {
                override fun onResponse(
                    call: Call<PrizeListResponse>,
                    response: Response<PrizeListResponse>
                ) {
                    if (response.isSuccessful) {
                        val result = response.body()
                        if (result != null && result.code == 1) {
                            // 直接使用返回的奖品列表，添加完整URL前缀
                            val prizeList = result.data.list.map { prize ->
                                prize.copy(
                                    prizeImage = "https://yiqilishi.com.cn${prize.prizeImage}"
                                )
                            }
                            
                            Log.d(TAG, "获取分润奖品数据成功: ${prizeList.size}个奖品")
                            Log.d(TAG, "奖品详情: ${prizeList.map { "${it.prizeName}(sort:${it.sort}, type:${it.type})" }}")
                            onSuccess(prizeList)
                        } else {
                            val errorMsg = result?.msg ?: "获取分润奖品数据失败"
                            Log.e(TAG, "API返回错误: $errorMsg")
                            onError(errorMsg)
                        }
                    } else {
                        val errorMsg = "网络请求失败: ${response.code()}"
                        Log.e(TAG, errorMsg)
                        onError(errorMsg)
                    }
                }
                
                override fun onFailure(call: Call<PrizeListResponse>, t: Throwable) {
                    val errorMsg = "网络连接失败: ${t.message}"
                    Log.e(TAG, errorMsg, t)
                    onError(errorMsg)
                }
            })
    }
}
