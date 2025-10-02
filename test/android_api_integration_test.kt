package com.example.myapplication.test

import android.util.Log
import com.example.myapplication.config.ApiConfig
import com.example.myapplication.network.ApiManager
import com.example.myapplication.network.ApiResponse
import com.example.myapplication.model.*
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

/**
 * Android API集成测试
 * 验证与后端统一API响应格式的兼容性
 */
class AndroidApiIntegrationTest {
    
    companion object {
        private const val TAG = "AndroidApiTest"
        private const val TEST_DEVICE_ID = "TEST_DEVICE_001"
    }
    
    /**
     * 测试设备注册API
     */
    fun testDeviceRegister() {
        Log.d(TAG, "开始测试设备注册API")
        
        val requestMap = mapOf(
            "device_id" to TEST_DEVICE_ID,
            "install_location" to "测试地点",
            "merchant" to "测试商户",
            "purchase_info" to "Android测试应用",
            "is_debug" to 1
        )
        
        ApiManager.apiService.registerDevice(requestMap)
            .enqueue(object : Callback<ApiResponse<DeviceRegisterResponse>> {
                override fun onResponse(
                    call: Call<ApiResponse<DeviceRegisterResponse>>,
                    response: Response<ApiResponse<DeviceRegisterResponse>>
                ) {
                    if (response.isSuccessful) {
                        val apiResponse = response.body()
                        Log.d(TAG, "设备注册响应: code=${apiResponse?.code}, msg=${apiResponse?.msg}")
                        
                        when {
                            apiResponse?.isSuccess() == true -> {
                                Log.d(TAG, "✓ 设备注册成功")
                                testDeviceInit()
                            }
                            apiResponse?.isError() == true -> {
                                Log.e(TAG, "✗ 设备注册失败: ${apiResponse.msg}")
                            }
                            apiResponse?.isParamError() == true -> {
                                Log.e(TAG, "✗ 参数错误: ${apiResponse.msg}")
                            }
                            apiResponse?.isAuthError() == true -> {
                                Log.e(TAG, "✗ 认证错误: ${apiResponse.msg}")
                            }
                        }
                    } else {
                        Log.e(TAG, "✗ 网络请求失败: ${response.code()}")
                    }
                }
                
                override fun onFailure(call: Call<ApiResponse<DeviceRegisterResponse>>, t: Throwable) {
                    Log.e(TAG, "✗ 网络连接失败", t)
                }
            })
    }
    
    /**
     * 测试设备初始化API
     */
    fun testDeviceInit() {
        Log.d(TAG, "开始测试设备初始化API")
        
        ApiManager.apiService.initDevice(TEST_DEVICE_ID)
            .enqueue(object : Callback<ApiResponse<DeviceInit>> {
                override fun onResponse(
                    call: Call<ApiResponse<DeviceInit>>,
                    response: Response<ApiResponse<DeviceInit>>
                ) {
                    if (response.isSuccessful) {
                        val apiResponse = response.body()
                        Log.d(TAG, "设备初始化响应: code=${apiResponse?.code}, msg=${apiResponse?.msg}")
                        
                        if (apiResponse?.isSuccess() == true) {
                            Log.d(TAG, "✓ 设备初始化成功")
                            testGetPrizeList()
                        } else {
                            Log.e(TAG, "✗ 设备初始化失败: ${apiResponse?.msg}")
                        }
                    } else {
                        Log.e(TAG, "✗ 网络请求失败: ${response.code()}")
                    }
                }
                
                override fun onFailure(call: Call<ApiResponse<DeviceInit>>, t: Throwable) {
                    Log.e(TAG, "✗ 网络连接失败", t)
                }
            })
    }
    
    /**
     * 测试获取奖品列表API
     */
    fun testGetPrizeList() {
        Log.d(TAG, "开始测试获取奖品列表API")
        
        ApiManager.apiService.getPrizeList(1, 10, 1, TEST_DEVICE_ID)
            .enqueue(object : Callback<ApiResponse<PrizeListResponse>> {
                override fun onResponse(
                    call: Call<ApiResponse<PrizeListResponse>>,
                    response: Response<ApiResponse<PrizeListResponse>>
                ) {
                    if (response.isSuccessful) {
                        val apiResponse = response.body()
                        Log.d(TAG, "奖品列表响应: code=${apiResponse?.code}, msg=${apiResponse?.msg}")
                        
                        if (apiResponse?.isSuccess() == true && apiResponse.data != null) {
                            Log.d(TAG, "✓ 获取奖品列表成功，共${apiResponse.data.data.size}个奖品")
                            testSmartLottery()
                        } else {
                            Log.e(TAG, "✗ 获取奖品列表失败: ${apiResponse?.msg}")
                        }
                    } else {
                        Log.e(TAG, "✗ 网络请求失败: ${response.code()}")
                    }
                }
                
                override fun onFailure(call: Call<ApiResponse<PrizeListResponse>>, t: Throwable) {
                    Log.e(TAG, "✗ 网络连接失败", t)
                }
            })
    }
    
    /**
     * 测试智能抽奖API
     */
    fun testSmartLottery() {
        Log.d(TAG, "开始测试智能抽奖API")
        
        val request = SmartLotteryRequest(
            deviceId = TEST_DEVICE_ID,
            configId = "1"
        )
        
        ApiManager.apiService.smartLottery(request)
            .enqueue(object : Callback<ApiResponse<SmartLotteryResult>> {
                override fun onResponse(
                    call: Call<ApiResponse<SmartLotteryResult>>,
                    response: Response<ApiResponse<SmartLotteryResult>>
                ) {
                    if (response.isSuccessful) {
                        val apiResponse = response.body()
                        Log.d(TAG, "智能抽奖响应: code=${apiResponse?.code}, msg=${apiResponse?.msg}")
                        
                        if (apiResponse?.isSuccess() == true && apiResponse.data != null) {
                            val result = apiResponse.data
                            Log.d(TAG, "✓ 智能抽奖成功")
                            Log.d(TAG, "  奖品ID: ${result.prizeId}")
                            Log.d(TAG, "  奖品名称: ${result.prizeName}")
                            Log.d(TAG, "  是否中奖: ${result.isWin}")
                            Log.d(TAG, "  订单号: ${result.orderNo}")
                            
                            testComplete()
                        } else {
                            Log.e(TAG, "✗ 智能抽奖失败: ${apiResponse?.msg}")
                        }
                    } else {
                        Log.e(TAG, "✗ 网络请求失败: ${response.code()}")
                    }
                }
                
                override fun onFailure(call: Call<ApiResponse<SmartLotteryResult>>, t: Throwable) {
                    Log.e(TAG, "✗ 网络连接失败", t)
                }
            })
    }
    
    /**
     * 测试完成
     */
    private fun testComplete() {
        Log.d(TAG, "========================================")
        Log.d(TAG, "Android API集成测试完成")
        Log.d(TAG, "统一API响应格式验证通过")
        Log.d(TAG, "后端UnifiedResponse与Android ApiResponse兼容性良好")
        Log.d(TAG, "========================================")
    }
    
    /**
     * 运行所有测试
     */
    fun runAllTests() {
        Log.d(TAG, "========================================")
        Log.d(TAG, "开始Android API集成测试")
        Log.d(TAG, "API基础地址: ${ApiConfig.API_URL}")
        Log.d(TAG, "测试设备ID: $TEST_DEVICE_ID")
        Log.d(TAG, "========================================")
        
        testDeviceRegister()
    }
}

/**
 * 测试结果验证工具
 */
object TestValidator {
    
    /**
     * 验证API响应格式
     */
    fun validateApiResponse(response: ApiResponse<*>): Boolean {
        return when {
            response.code == 1 && response.msg.isNotEmpty() -> {
                Log.d("TestValidator", "✓ 成功响应格式正确")
                true
            }
            response.code == 0 && response.msg.isNotEmpty() -> {
                Log.d("TestValidator", "✓ 错误响应格式正确")
                true
            }
            response.code == -1 && response.msg.isNotEmpty() -> {
                Log.d("TestValidator", "✓ 参数错误响应格式正确")
                true
            }
            response.code == -2 && response.msg.isNotEmpty() -> {
                Log.d("TestValidator", "✓ 认证错误响应格式正确")
                true
            }
            else -> {
                Log.e("TestValidator", "✗ 响应格式不符合规范: code=${response.code}, msg=${response.msg}")
                false
            }
        }
    }
}