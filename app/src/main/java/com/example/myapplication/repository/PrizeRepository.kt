package com.example.myapplication.repository

import android.util.Log
import com.example.myapplication.model.Prize
import com.example.myapplication.model.PrizeDetailResponse
import com.example.myapplication.model.PrizeListResponse
import com.example.myapplication.network.ApiManager
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

/**
 * 奖品数据仓库 - 管理奖品相关的API调用
 */
class PrizeRepository {
    
    private val TAG = "PrizeRepository"
    
    /**
     * 获取奖品列表（含分润优先与降级回退）
     * @param page 页码
     * @param limit 每页数量
     * @param deviceId 设备ID
     * @param configId 分润配置ID
     * @param onSuccess 成功回调
     * @param onError 错误回调
     * @param onDeviceNotBound 设备未绑定供应商回调 - 传递设备ID用于显示
     */
    fun getPrizeList(
        page: Int = 1,
        limit: Int = 16, // 获取16个奖品用于填满格子
        deviceId: String,
        configId: String,
        onSuccess: (List<Prize>) -> Unit,
        onError: (String) -> Unit,
        onDeviceNotBound: ((String) -> Unit)? = null
    ) {
        Log.d(TAG, "正在获取奖品列表: page=$page, limit=$limit, deviceId=$deviceId, configId=$configId")
        
        // 优先走支持分润的接口
        ApiManager.apiService.getProfitPrizes(deviceId, configId, limit)
            .enqueue(object : Callback<PrizeListResponse> {
                override fun onResponse(
                    call: Call<PrizeListResponse>,
                    response: Response<PrizeListResponse>
                ) {
                    if (response.isSuccessful) {
                        val result = response.body()
                        if (result != null && result.code == 1) {
                            Log.d(TAG, "获取奖品列表成功(分润): ${result.data.list.size}个奖品")
                            val normalized = normalizePrizes(result.data.list)
                            onSuccess(normalized)
                        } else {
                            val msg = result?.msg ?: "获取奖品列表失败"
                            Log.w(TAG, "分润接口返回错误: $msg, 尝试通用列表回退")
                            // 分润配置不存在/设备未绑定 -> 回退到通用列表
                            if (shouldFallback(msg)) {
                                fetchPrizeListFallback(page, limit, deviceId, configId, onSuccess, onError, onDeviceNotBound)
                            } else {
                                onError(msg)
                            }
                        }
                    } else {
                        val code = response.code()
                        val errorMsg = "网络请求失败: $code"
                        Log.e(TAG, errorMsg)
                        if (code == 404) {
                            Log.w(TAG, "分润接口路径 404，尝试入口路径回退重试")
                            // 使用备用入口路径重试一次分润接口
                            ApiManager.fallbackApiService.getProfitPrizes(deviceId, configId, limit)
                                .enqueue(object : Callback<PrizeListResponse> {
                                    override fun onResponse(
                                        call2: Call<PrizeListResponse>,
                                        resp2: Response<PrizeListResponse>
                                    ) {
                                        if (resp2.isSuccessful) {
                                            val result2 = resp2.body()
                                            if (result2 != null && result2.code == 1) {
                                                val normalized = normalizePrizes(result2.data.list)
                                                Log.d(TAG, "备用入口成功(分润): ${normalized.size}个奖品")
                                                onSuccess(normalized)
                                            } else {
                                                val msg2 = result2?.msg ?: "获取分润奖品数据失败"
                                                if (shouldFallback(msg2)) {
                                                    fetchPrizeListFallback(page, limit, deviceId, configId, onSuccess, onError, onDeviceNotBound)
                                                } else {
                                                    onError(msg2)
                                                }
                                            }
                                        } else {
                                            val code2 = resp2.code()
                                            Log.e(TAG, "备用入口响应失败(分润): $code2")
                                            if (code2 == 404) {
                                                Log.w(TAG, "备用入口也 404，尝试 /api.php/ 回退(分润)")
                                                ApiManager.fallbackApiPhpService.getProfitPrizes(deviceId, configId, limit)
                                                    .enqueue(object : Callback<PrizeListResponse> {
                                                        override fun onResponse(
                                                            call3: Call<PrizeListResponse>,
                                                            resp3: Response<PrizeListResponse>
                                                        ) {
                                                            if (resp3.isSuccessful) {
                                                                val result3 = resp3.body()
                                                                if (result3 != null && result3.code == 1) {
                                                                    val normalized = normalizePrizes(result3.data.list)
                                                                    Log.d(TAG, "api.php 入口成功(分润): ${normalized.size}个奖品")
                                                                    onSuccess(normalized)
                                                                } else {
                                                                    val msg3 = result3?.msg ?: "获取分润奖品数据失败"
                                                                    if (shouldFallback(msg3)) {
                                                                        Log.w(TAG, "api.php 分润失败，触发通用列表回退")
                                                                        fetchPrizeListFallback(1, 16, deviceId, configId, onSuccess, onError, null)
                                                                    } else {
                                                                        onError(msg3)
                                                                    }
                                                                }
                                                            } else {
                                                                onError("网络请求失败(api.php 分润): ${resp3.code()}")
                                                            }
                                                        }
                                                        override fun onFailure(call3: Call<PrizeListResponse>, t3: Throwable) {
                                                            onError("网络请求异常(api.php 分润): ${t3.message}")
                                                        }
                                                    })
                                            } else {
                                                fetchPrizeListFallback(page, limit, deviceId, configId, onSuccess, onError, onDeviceNotBound)
                                            }
                                        }
                                    }

                                    override fun onFailure(call2: Call<PrizeListResponse>, t2: Throwable) {
                                        Log.e(TAG, "备用入口请求异常(分润): ${t2.message}")
                                        fetchPrizeListFallback(page, limit, deviceId, configId, onSuccess, onError, onDeviceNotBound)
                                    }
                                })
                        } else {
                            // 网络层错误也尝试一次通用列表回退
                            fetchPrizeListFallback(page, limit, deviceId, configId, onSuccess, onError, onDeviceNotBound)
                        }
                    }
                }
                
                override fun onFailure(call: Call<PrizeListResponse>, t: Throwable) {
                    val errorMsg = "网络连接失败: ${t.message}"
                    Log.e(TAG, errorMsg, t)
                    // 连接失败时回退到通用列表
                    fetchPrizeListFallback(page, limit, deviceId, configId, onSuccess, onError, onDeviceNotBound)
                }
            })
    }

    private fun shouldFallback(msg: String): Boolean {
        val m = msg.ifBlank { "" }
        return m.contains("分润配置不存在") ||
                m.contains("设备未绑定") ||
                m.contains("无法获取奖品") ||
                m.contains("设备不存在") ||
                m.contains("设备未注册")
    }

    private fun normalizePrizes(list: List<Prize>): List<Prize> {
        return list.map { p ->
            val supplierName = p.supplier?.takeIf { it.isNotBlank() } ?: "系统默认"
            val stock = p.stockQuantity
            val depleted = if (stock <= 0) 1 else p.isDepleted
            p.copy(supplier = supplierName, stockQuantity = stock, isDepleted = depleted)
        }
    }

    private fun fetchPrizeListFallback(
        page: Int,
        limit: Int,
        deviceId: String,
        configId: String,
        onSuccess: (List<Prize>) -> Unit,
        onError: (String) -> Unit,
        onDeviceNotBound: ((String) -> Unit)?
    ) {
        Log.d(TAG, "进入通用列表回退: deviceId=$deviceId, configId=$configId")
        ApiManager.apiService.getPrizeList(page, limit, 1, deviceId, configId)
            .enqueue(object : Callback<PrizeListResponse> {
                override fun onResponse(
                    call: Call<PrizeListResponse>,
                    response: Response<PrizeListResponse>
                ) {
                    if (response.isSuccessful) {
                        val result = response.body()
                        if (result != null && result.code == 1) {
                            Log.d(TAG, "获取奖品列表成功(通用): ${result.data.list.size}个奖品")
                            val normalized = normalizePrizes(result.data.list)
                            onSuccess(normalized)
                        } else {
                            val errorMsg = result?.msg ?: "获取奖品列表失败"
                            Log.e(TAG, "回退接口返回错误: $errorMsg")
                            // 仍是设备相关错误则透传设备未绑定回调
                            if (shouldFallback(errorMsg)) {
                                onDeviceNotBound?.invoke(deviceId) ?: onError(errorMsg)
                            } else {
                                onError(errorMsg)
                            }
                        }
                    } else {
                        val code = response.code()
                        val errorMsg = "网络请求失败(回退): $code"
                        Log.e(TAG, errorMsg)
                        if (code == 404) {
                            Log.w(TAG, "通用列表路径 404，尝试入口路径回退重试")
                            ApiManager.fallbackApiService.getPrizeList(page, limit, 1, deviceId, configId)
                                .enqueue(object : Callback<PrizeListResponse> {
                                    override fun onResponse(
                                        call2: Call<PrizeListResponse>,
                                        resp2: Response<PrizeListResponse>
                                    ) {
                                        if (resp2.isSuccessful) {
                                            val result2 = resp2.body()
                                            if (result2 != null && result2.code == 1) {
                                                val normalized = normalizePrizes(result2.data.list)
                                                Log.d(TAG, "备用入口成功(通用): ${normalized.size}个奖品")
                                                onSuccess(normalized)
                                            } else {
                                                val msg2 = result2?.msg ?: "获取奖品列表失败"
                                                if (shouldFallback(msg2)) {
                                                    onDeviceNotBound?.invoke(deviceId) ?: onError(msg2)
                                                } else {
                                                    onError(msg2)
                                                }
                                            }
                                        } else {
                                            val code2 = resp2.code()
                                            Log.e(TAG, "备用入口响应失败(通用): $code2")
                                            if (code2 == 404) {
                                                Log.w(TAG, "备用入口也 404，尝试 /api.php/ 回退(通用)")
                                                ApiManager.fallbackApiPhpService.getPrizeList(page, limit, 1, deviceId, configId)
                                                    .enqueue(object : Callback<PrizeListResponse> {
                                                        override fun onResponse(
                                                            call3: Call<PrizeListResponse>,
                                                            resp3: Response<PrizeListResponse>
                                                        ) {
                                                            if (resp3.isSuccessful) {
                                                                val result3 = resp3.body()
                                                                if (result3 != null && result3.code == 1) {
                                                                    val normalized = normalizePrizes(result3.data.list)
                                                                    Log.d(TAG, "api.php 入口成功(通用): ${normalized.size}个奖品")
                                                                    onSuccess(normalized)
                                                                } else {
                                                                    val msg3 = result3?.msg ?: "获取奖品列表失败"
                                                                    onError(msg3)
                                                                }
                                                            } else {
                                                                onError("网络请求失败(api.php 通用): ${resp3.code()}")
                                                            }
                                                        }
                                                        override fun onFailure(call3: Call<PrizeListResponse>, t3: Throwable) {
                                                            onError("网络请求异常(api.php 通用): ${t3.message}")
                                                        }
                                                    })
                                            } else {
                                                onError("网络请求失败(备用通用): $code2")
                                            }
                                        }
                                    }

                                    override fun onFailure(call2: Call<PrizeListResponse>, t2: Throwable) {
                                        onError("网络请求异常(备用通用): ${t2.message}")
                                    }
                                })
                        } else {
                            onError(errorMsg)
                        }
                    }
                }

                override fun onFailure(call: Call<PrizeListResponse>, t: Throwable) {
                    val errorMsg = "网络连接失败(回退): ${t.message}"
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
     * 根据设备ID和配置ID获取分润奖品数据（保留原方法，供直接调用）
     */
    fun getProfitPrizes(
        deviceId: String,
        configId: String,
        onSuccess: (List<Prize>) -> Unit,
        onError: (String) -> Unit
    ) {
        Log.d(TAG, "正在获取分润奖品数据: deviceId=$deviceId, configId=$configId")
        // 新增：打印实际使用的 BaseUrl 与备用入口，便于排查 404 或路径错误
        Log.d(TAG, "BaseUrl=${ApiManager.baseUrl}")
        Log.d(TAG, "FallbackBaseUrl=${ApiManager.fallbackBaseUrl}")
        Log.d(TAG, "FallbackApiPhpBaseUrl=${ApiManager.fallbackApiPhpBaseUrl}")
        
        ApiManager.apiService.getProfitPrizes(deviceId, configId, 16)
            .enqueue(object : Callback<PrizeListResponse> {
                override fun onResponse(
                    call: Call<PrizeListResponse>,
                    response: Response<PrizeListResponse>
                ) {
                    if (response.isSuccessful) {
                        val result = response.body()
                        val size = result?.data?.list?.size ?: -1
                        Log.d(TAG, "分润接口返回: code=${result?.code}, msg=${result?.msg}, size=$size")
                        if (result != null && result.code == 1) {
                            val normalized = normalizePrizes(result.data.list)
                            Log.d(TAG, "normalize 后数量: ${normalized.size}")
                            onSuccess(normalized)
                        } else {
                            val msg = result?.msg ?: "获取分润奖品数据失败"
                            if (shouldFallback(msg)) {
                                Log.w(TAG, "分润接口返回失败，触发通用列表回退")
                                fetchPrizeListFallback(1, 16, deviceId, configId, onSuccess, onError, null)
                            } else {
                                onError(msg)
                            }
                        }
                    } else {
                        val code = response.code()
                        Log.e(TAG, "分润接口响应失败: HTTP $code")
                        if (code == 404) {
                            Log.w(TAG, "分润接口路径 404，尝试入口路径回退重试")
                            ApiManager.fallbackApiService.getProfitPrizes(deviceId, configId, 16)
                                .enqueue(object : Callback<PrizeListResponse> {
                                    override fun onResponse(
                                        call2: Call<PrizeListResponse>,
                                        resp2: Response<PrizeListResponse>
                                    ) {
                                        if (resp2.isSuccessful) {
                                            val result2 = resp2.body()
                                            val size2 = result2?.data?.list?.size ?: -1
                                            Log.d(TAG, "备用入口分润返回: code=${result2?.code}, msg=${result2?.msg}, size=$size2")
                                            if (result2 != null && result2.code == 1) {
                                                val normalized = normalizePrizes(result2.data.list)
                                                Log.d(TAG, "备用入口 normalize 后数量: ${normalized.size}")
                                                onSuccess(normalized)
                                            } else {
                                                val msg2 = result2?.msg ?: "获取分润奖品数据失败"
                                                if (shouldFallback(msg2)) {
                                                    Log.w(TAG, "备用入口分润失败，触发通用列表回退")
                                                    fetchPrizeListFallback(1, 16, deviceId, configId, onSuccess, onError, null)
                                                } else {
                                                    onError(msg2)
                                                }
                                            }
                                        } else {
                                            val code2 = resp2.code()
                                            Log.e(TAG, "备用入口响应失败(分润): HTTP $code2")
                                            if (code2 == 404) {
                                                Log.w(TAG, "备用入口也 404，尝试 /api.php/ 回退(分润-直接)")
                                                ApiManager.fallbackApiPhpService.getProfitPrizes(deviceId, configId, 16)
                                                    .enqueue(object : Callback<PrizeListResponse> {
                                                        override fun onResponse(
                                                            call3: Call<PrizeListResponse>,
                                                            resp3: Response<PrizeListResponse>
                                                        ) {
                                                            if (resp3.isSuccessful) {
                                                                val result3 = resp3.body()
                                                                val size3 = result3?.data?.list?.size ?: -1
                                                                Log.d(TAG, "api.php 分润返回: code=${result3?.code}, msg=${result3?.msg}, size=$size3")
                                                                if (result3 != null && result3.code == 1) {
                                                                    val normalized = normalizePrizes(result3.data.list)
                                                                    Log.d(TAG, "api.php normalize 后数量: ${normalized.size}")
                                                                    onSuccess(normalized)
                                                                } else {
                                                                    val msg3 = result3?.msg ?: "获取分润奖品数据失败"
                                                                    onError(msg3)
                                                                }
                                                            } else {
                                                                onError("网络请求失败(api.php 分润): ${resp3.code()}")
                                                            }
                                                        }
                                                        override fun onFailure(call3: Call<PrizeListResponse>, t3: Throwable) {
                                                            onError("网络请求异常(api.php 分润): ${t3.message}")
                                                        }
                                                    })
                                            } else {
                                                Log.w(TAG, "备用入口分润HTTP错误: $code2，触发通用列表回退")
                                                fetchPrizeListFallback(1, 16, deviceId, configId, onSuccess, onError, null)
                                            }
                                        }
                                    }
                                    override fun onFailure(call2: Call<PrizeListResponse>, t2: Throwable) {
                                        Log.e(TAG, "备用入口请求异常(分润): ${t2.message}")
                                        onError("网络请求异常(备用入口 分润): ${t2.message}")
                                    }
                                })
                        } else {
                            Log.w(TAG, "分润HTTP错误: $code，触发通用列表回退")
                            fetchPrizeListFallback(1, 16, deviceId, configId, onSuccess, onError, null)
                        }
                    }
                }
                override fun onFailure(call: Call<PrizeListResponse>, t: Throwable) {
                    Log.e(TAG, "网络连接失败(分润): ${t.message}", t)
                    Log.w(TAG, "分润接口异常，触发通用列表回退")
                    fetchPrizeListFallback(1, 16, deviceId, configId, onSuccess, onError, null)
                }
            })
    }
}
