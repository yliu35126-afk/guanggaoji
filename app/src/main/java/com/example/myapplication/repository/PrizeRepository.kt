package com.example.myapplication.repository

import android.util.Log
import com.example.myapplication.model.Prize
import com.example.myapplication.model.PrizeDetailResponse
import com.example.myapplication.model.PrizeListResponse
import com.example.myapplication.model.CurrentConfigResponse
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
        Log.d(TAG, "BaseUrl=${ApiManager.baseUrl}")
        Log.d(TAG, "FallbackBaseUrl=${ApiManager.fallbackBaseUrl}")
        Log.d(TAG, "FallbackApiPhpBaseUrl=${ApiManager.fallbackApiPhpBaseUrl}")
        
        fun fetchByConfig(effectiveConfigId: String) {
            // 优先走支持分润的接口
            ApiManager.apiService.getProfitPrizes(deviceId, effectiveConfigId, limit)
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
                                Log.w(TAG, "分润接口返回错误: $msg -> 启用通用列表兜底")
                                onDeviceNotBound?.invoke(deviceId)
                                requestGenericPrizeList(deviceId, effectiveConfigId, limit, onSuccess, onError)
                            }
                        } else {
                            val code = response.code()
                            Log.e(TAG, "网络请求失败: $code -> 启用通用列表兜底")
                            requestGenericPrizeList(deviceId, effectiveConfigId, limit, onSuccess, onError)
                        }
                    }
                    
                    override fun onFailure(call: Call<PrizeListResponse>, t: Throwable) {
                        val errorMsg = "网络连接失败: ${t.message} -> 启用通用列表兜底"
                        Log.e(TAG, errorMsg, t)
                        requestGenericPrizeList(deviceId, effectiveConfigId, limit, onSuccess, onError)
                    }
                })
        }
        
        // 新增：先询问后端 currentConfig，确保与后台高亮一致
        ApiManager.apiService.currentConfig(deviceId)
            .enqueue(object : Callback<CurrentConfigResponse> {
                override fun onResponse(call: Call<CurrentConfigResponse>, response: Response<CurrentConfigResponse>) {
                    val effectiveConfigId = if (response.isSuccessful) {
                        val body = response.body()
                        if (body != null && body.code == 1) {
                            val cid = body.data?.configId
                            if (cid != null && cid > 0) cid.toString() else null
                        } else null
                    } else null
                    if (effectiveConfigId != null) {
                        Log.d(TAG, "currentConfig 命中: 使用 config_id=$effectiveConfigId")
                        fetchByConfig(effectiveConfigId)
                    } else {
                        Log.w(TAG, "currentConfig 未命中或失败，回退到入参 configId=$configId")
                        fetchByConfig(configId)
                    }
                }
                override fun onFailure(call: Call<CurrentConfigResponse>, t: Throwable) {
                    Log.w(TAG, "currentConfig 请求失败: ${t.message}，回退到入参 configId=$configId")
                    fetchByConfig(configId)
                }
            })
    }

    private fun normalizePrizes(list: List<Prize>): List<Prize> {
        return list.map { p ->
            val supplierName = p.supplier?.takeIf { it.isNotBlank() } ?: "系统默认"
            val stock = p.stockQuantity
            val depleted = if (stock <= 0) 1 else p.isDepleted
            p.copy(supplier = supplierName, stockQuantity = stock, isDepleted = depleted)
        }
    }

    // 通用列表兜底：当分润接口失败或为空时调用（新增路径级回退：prize/list）
    private fun requestGenericPrizeList(
        deviceId: String,
        configId: String,
        limit: Int,
        onSuccess: (List<Prize>) -> Unit,
        onError: (String) -> Unit
    ) {
        Log.w(TAG, "启用通用列表兜底: deviceId=$deviceId, configId=$configId, limit=$limit")
        // 主入口：prizeapi/list
        ApiManager.apiService.getPrizeList(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
            .enqueue(object : Callback<PrizeListResponse> {
                override fun onResponse(call: Call<PrizeListResponse>, response: Response<PrizeListResponse>) {
                    if (response.isSuccessful) {
                        val result = response.body()
                        if (result != null && result.code == 1) {
                            val normalized = normalizePrizes(result.data.list)
                            Log.d(TAG, "通用列表成功: ${normalized.size}个奖品")
                            onSuccess(normalized)
                        } else {
                            val msg = result?.msg ?: "通用列表获取失败"
                            Log.w(TAG, "主入口返回错误: $msg -> 尝试主入口路径回退 prize/list")
                            // 路径级回退（同域同前缀）：prize/list
                            ApiManager.apiService.getPrizeListAlt(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
                                .enqueue(object : Callback<PrizeListResponse> {
                                    override fun onResponse(callAlt: Call<PrizeListResponse>, respAlt: Response<PrizeListResponse>) {
                                        if (respAlt.isSuccessful) {
                                            val rAlt = respAlt.body()
                                            if (rAlt != null && rAlt.code == 1) {
                                                val nAlt = normalizePrizes(rAlt.data.list)
                                                Log.d(TAG, "通用列表主入口路径回退成功: ${nAlt.size}个奖品")
                                                onSuccess(nAlt)
                                            } else {
                                                Log.w(TAG, "主入口路径回退失败 -> 尝试备用入口 prizeapi/list")
                                                // 备用入口：alternateBaseUrl + prizeapi/list
                                                ApiManager.fallbackApiService.getPrizeList(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
                                                    .enqueue(object : Callback<PrizeListResponse> {
                                                        override fun onResponse(call2: Call<PrizeListResponse>, resp2: Response<PrizeListResponse>) {
                                                            if (resp2.isSuccessful) {
                                                                val result2 = resp2.body()
                                                                if (result2 != null && result2.code == 1) {
                                                                    val normalized2 = normalizePrizes(result2.data.list)
                                                                    Log.d(TAG, "通用列表备用入口成功: ${normalized2.size}个奖品")
                                                                    onSuccess(normalized2)
                                                                } else {
                                                                    Log.w(TAG, "备用入口返回失败 -> 尝试备用入口路径回退 prize/list")
                                                                    // 备用入口路径回退：prize/list
                                                                    ApiManager.fallbackApiService.getPrizeListAlt(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
                                                                        .enqueue(object : Callback<PrizeListResponse> {
                                                                            override fun onResponse(call2Alt: Call<PrizeListResponse>, resp2Alt: Response<PrizeListResponse>) {
                                                                                if (resp2Alt.isSuccessful) {
                                                                                    val r2Alt = resp2Alt.body()
                                                                                    if (r2Alt != null && r2Alt.code == 1) {
                                                                                        val n2Alt = normalizePrizes(r2Alt.data.list)
                                                                                        Log.d(TAG, "通用列表备用入口路径回退成功: ${n2Alt.size}个奖品")
                                                                                        onSuccess(n2Alt)
                                                                                    } else {
                                                                                        Log.w(TAG, "备用入口路径回退失败 -> 尝试 api.php 入口 prizeapi/list")
                                                                                        // api.php 入口：prizeapi/list
                                                                                        ApiManager.fallbackApiPhpService.getPrizeList(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
                                                                                            .enqueue(object : Callback<PrizeListResponse> {
                                                                                                override fun onResponse(call3: Call<PrizeListResponse>, resp3: Response<PrizeListResponse>) {
                                                                                                    if (resp3.isSuccessful) {
                                                                                                        val result3 = resp3.body()
                                                                                                        if (result3 != null && result3.code == 1) {
                                                                                                            val normalized3 = normalizePrizes(result3.data.list)
                                                                                                            Log.d(TAG, "通用列表 api.php 成功: ${normalized3.size}个奖品")
                                                                                                            onSuccess(normalized3)
                                                                                                        } else {
                                                                                                            Log.w(TAG, "api.php 主路径失败 -> 尝试 api.php 路径回退 prize/list")
                                                                                                            // api.php 路径回退：prize/list
                                                                                                            ApiManager.fallbackApiPhpService.getPrizeListAlt(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
                                                                                                                .enqueue(object : Callback<PrizeListResponse> {
                                                                                                                    override fun onResponse(call3Alt: Call<PrizeListResponse>, resp3Alt: Response<PrizeListResponse>) {
                                                                                                                        if (resp3Alt.isSuccessful) {
                                                                                                                            val r3Alt = resp3Alt.body()
                                                                                                                            if (r3Alt != null && r3Alt.code == 1) {
                                                                                                                                val n3Alt = normalizePrizes(r3Alt.data.list)
                                                                                                                                Log.d(TAG, "通用列表 api.php 路径回退成功: ${n3Alt.size}个奖品")
                                                                                                                                onSuccess(n3Alt)
                                                                                                                            } else {
                                                                                                                                val msgFinal = r3Alt?.msg ?: "通用列表 api.php 路径回退失败"
                                                                                                                                onError(msgFinal)
                                                                                                                            }
                                                                                                                        } else {
                                                                                                                            onError("通用列表 api.php 路径回退响应失败: HTTP ${resp3Alt.code()}")
                                                                                                                        }
                                                                                                                    }
                                                                                                                    override fun onFailure(call3Alt: Call<PrizeListResponse>, t3Alt: Throwable) {
                                                                                                                        onError("通用列表 api.php 路径回退请求异常: ${t3Alt.message}")
                                                                                                                    }
                                                                                                                })
                                                                                                        }
                                                                                                    } else {
                                                                                                        onError("通用列表 api.php 响应失败: HTTP ${resp3.code()}")
                                                                                                    }
                                                                                                }
                                                                                                override fun onFailure(call3: Call<PrizeListResponse>, t3: Throwable) {
                                                                                                    onError("通用列表 api.php 请求异常: ${t3.message}")
                                                                                                }
                                                                                            })
                                                                                    }
                                                                                } else {
                                                                                    onError("通用列表备用入口路径回退响应失败: HTTP ${resp2Alt.code()}")
                                                                                }
                                                                            }
                                                                            override fun onFailure(call2Alt: Call<PrizeListResponse>, t2Alt: Throwable) {
                                                                                onError("通用列表备用入口路径回退请求异常: ${t2Alt.message}")
                                                                            }
                                                                        })
                                                                }
                                                            } else {
                                                                onError("通用列表备用入口响应失败: HTTP ${resp2.code()}")
                                                            }
                                                        }
                                                        override fun onFailure(call2: Call<PrizeListResponse>, t2: Throwable) {
                                                            onError("通用列表备用入口请求异常: ${t2.message}")
                                                        }
                                                    })
                                            }
                                        } else {
                                            onError("通用列表主入口路径回退响应失败: HTTP ${respAlt.code()}")
                                        }
                                    }
                                    override fun onFailure(callAlt: Call<PrizeListResponse>, tAlt: Throwable) {
                                        onError("通用列表主入口路径回退请求异常: ${tAlt.message}")
                                    }
                                })
                        }
                    } else {
                        val code = response.code()
                        Log.e(TAG, "通用列表响应失败: HTTP $code，先尝试主入口路径回退 prize/list")
                        ApiManager.apiService.getPrizeListAlt(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
                            .enqueue(object : Callback<PrizeListResponse> {
                                override fun onResponse(callAlt: Call<PrizeListResponse>, respAlt: Response<PrizeListResponse>) {
                                    if (respAlt.isSuccessful) {
                                        val rAlt = respAlt.body()
                                        if (rAlt != null && rAlt.code == 1) {
                                            val nAlt = normalizePrizes(rAlt.data.list)
                                            Log.d(TAG, "通用列表主入口路径回退成功: ${nAlt.size}个奖品")
                                            onSuccess(nAlt)
                                        } else {
                                            Log.w(TAG, "主入口路径回退失败 -> 尝试备用入口 prizeapi/list")
                                            ApiManager.fallbackApiService.getPrizeList(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
                                                .enqueue(object : Callback<PrizeListResponse> {
                                                    override fun onResponse(call2: Call<PrizeListResponse>, resp2: Response<PrizeListResponse>) {
                                                        if (resp2.isSuccessful) {
                                                            val result2 = resp2.body()
                                                            if (result2 != null && result2.code == 1) {
                                                                val normalized2 = normalizePrizes(result2.data.list)
                                                                Log.d(TAG, "通用列表备用入口成功: ${normalized2.size}个奖品")
                                                                onSuccess(normalized2)
                                                            } else {
                                                                Log.w(TAG, "备用入口返回失败 -> 尝试备用入口路径回退 prize/list")
                                                                ApiManager.fallbackApiService.getPrizeListAlt(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
                                                                    .enqueue(object : Callback<PrizeListResponse> {
                                                                        override fun onResponse(call2Alt: Call<PrizeListResponse>, resp2Alt: Response<PrizeListResponse>) {
                                                                            if (resp2Alt.isSuccessful) {
                                                                                val r2Alt = resp2Alt.body()
                                                                                if (r2Alt != null && r2Alt.code == 1) {
                                                                                    val n2Alt = normalizePrizes(r2Alt.data.list)
                                                                                    Log.d(TAG, "通用列表备用入口路径回退成功: ${n2Alt.size}个奖品")
                                                                                    onSuccess(n2Alt)
                                                                                } else {
                                                                                    Log.w(TAG, "备用入口路径回退失败 -> 尝试 api.php 入口 prizeapi/list")
                                                                                    ApiManager.fallbackApiPhpService.getPrizeList(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
                                                                                        .enqueue(object : Callback<PrizeListResponse> {
                                                                                            override fun onResponse(call3: Call<PrizeListResponse>, resp3: Response<PrizeListResponse>) {
                                                                                                if (resp3.isSuccessful) {
                                                                                                    val result3 = resp3.body()
                                                                                                    if (result3 != null && result3.code == 1) {
                                                                                                        val normalized3 = normalizePrizes(result3.data.list)
                                                                                                        Log.d(TAG, "通用列表 api.php 成功: ${normalized3.size}个奖品")
                                                                                                        onSuccess(normalized3)
                                                                                                    } else {
                                                                                                        Log.w(TAG, "api.php 主路径失败 -> 尝试 api.php 路径回退 prize/list")
                                                                                                        ApiManager.fallbackApiPhpService.getPrizeListAlt(page = 1, limit = limit, status = 1, deviceId = deviceId, configId = configId)
                                                                                                            .enqueue(object : Callback<PrizeListResponse> {
                                                                                                                override fun onResponse(call3Alt: Call<PrizeListResponse>, resp3Alt: Response<PrizeListResponse>) {
                                                                                                                    if (resp3Alt.isSuccessful) {
                                                                                                                        val r3Alt = resp3Alt.body()
                                                                                                                        if (r3Alt != null && r3Alt.code == 1) {
                                                                                                                            val n3Alt = normalizePrizes(r3Alt.data.list)
                                                                                                                            Log.d(TAG, "通用列表 api.php 路径回退成功: ${n3Alt.size}个奖品")
                                                                                                                            onSuccess(n3Alt)
                                                                                                                        } else {
                                                                                                                            val msgFinal = r3Alt?.msg ?: "通用列表 api.php 路径回退失败"
                                                                                                                            onError(msgFinal)
                                                                                                                        }
                                                                                                                    } else {
                                                                                                                        onError("通用列表 api.php 路径回退响应失败: HTTP ${resp3Alt.code()}")
                                                                                                                    }
                                                                                                                }
                                                                                                                override fun onFailure(call3Alt: Call<PrizeListResponse>, t3Alt: Throwable) {
                                                                                                                    onError("通用列表 api.php 路径回退请求异常: ${t3Alt.message}")
                                                                                                                }
                                                                                                            })
                                                                                                    }
                                                                                                } else {
                                                                                                    onError("通用列表 api.php 响应失败: HTTP ${resp3.code()}")
                                                                                                }
                                                                                            }
                                                                                            override fun onFailure(call3: Call<PrizeListResponse>, t3: Throwable) {
                                                                                                onError("通用列表 api.php 请求异常: ${t3.message}")
                                                                                            }
                                                                                        })
                                                                                }
                                                                            } else {
                                                                                onError("通用列表备用入口路径回退响应失败: HTTP ${resp2Alt.code()}")
                                                                            }
                                                                        }
                                                                        override fun onFailure(call2Alt: Call<PrizeListResponse>, t2Alt: Throwable) {
                                                                            onError("通用列表备用入口路径回退请求异常: ${t2Alt.message}")
                                                                        }
                                                                    })
                                                            }
                                                        } else {
                                                            onError("通用列表备用入口响应失败: HTTP ${resp2.code()}")
                                                        }
                                                    }
                                                    override fun onFailure(call2: Call<PrizeListResponse>, t2: Throwable) {
                                                        onError("通用列表备用入口请求异常: ${t2.message}")
                                                    }
                                                })
                                        }
                                    } else {
                                        onError("通用列表主入口路径回退响应失败: HTTP ${respAlt.code()}")
                                    }
                                }
                                override fun onFailure(callAlt: Call<PrizeListResponse>, tAlt: Throwable) {
                                    onError("通用列表主入口路径回退请求异常: ${tAlt.message}")
                                }
                            })
                    }
                }
                override fun onFailure(call: Call<PrizeListResponse>, t: Throwable) {
                    Log.e(TAG, "通用列表网络异常: ${t.message}")
                    onError("通用列表网络异常: ${t.message}")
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
        
        // 首次请求：主入口（通常为 /index.php/api/ 或 /api/）
        ApiManager.apiService.getProfitPrizes(deviceId, configId, 16)
            .enqueue(object : Callback<PrizeListResponse> {
                override fun onResponse(
                    call: Call<PrizeListResponse>,
                    response: Response<PrizeListResponse>
                ) {
                    if (response.isSuccessful) {
                        val result = response.body()
                        if (result != null && result.code == 1) {
                            val normalized = normalizePrizes(result.data.list)
                            Log.d(TAG, "分润奖品列表成功: ${normalized.size}个奖品")
                            onSuccess(normalized)
                        } else {
                            Log.w(TAG, "分润返回失败，直接启用通用列表兜底")
                            requestGenericPrizeList(deviceId, configId, 16, onSuccess, onError)
                        }
                    } else {
                        Log.e(TAG, "分润HTTP失败: ${response.code()} -> 启用通用列表兜底或路径级回退")
                        // 优先尝试主入口的路径回退（prize/list_fenrun）
                        ApiManager.apiService.getProfitPrizesAlt(deviceId, configId, 16)
                            .enqueue(object : Callback<PrizeListResponse> {
                                override fun onResponse(call2: Call<PrizeListResponse>, resp2: Response<PrizeListResponse>) {
                                    if (resp2.isSuccessful) {
                                        val r2 = resp2.body()
                                        if (r2 != null && r2.code == 1) {
                                            val n2 = normalizePrizes(r2.data.list)
                                            Log.d(TAG, "分润路径回退 prize/list_fenrun 成功: ${n2.size}个奖品")
                                            onSuccess(n2)
                                        } else {
                                            Log.w(TAG, "分润路径回退返回失败，启用通用列表兜底")
                                            requestGenericPrizeList(deviceId, configId, 16, onSuccess, onError)
                                        }
                                    } else {
                                        Log.w(TAG, "分润路径回退响应失败: HTTP ${resp2.code()}，启用通用列表兜底")
                                        requestGenericPrizeList(deviceId, configId, 16, onSuccess, onError)
                                    }
                                }
                                override fun onFailure(call2: Call<PrizeListResponse>, t2: Throwable) {
                                    Log.w(TAG, "分润路径回退请求异常: ${t2.message}，启用通用列表兜底")
                                    requestGenericPrizeList(deviceId, configId, 16, onSuccess, onError)
                                }
                            })
                    }
                }
                override fun onFailure(call: Call<PrizeListResponse>, t: Throwable) {
                    Log.e(TAG, "分润网络异常: ${t.message} -> 启用通用列表兜底")
                    requestGenericPrizeList(deviceId, configId, 16, onSuccess, onError)
                }
            })
    }
}
