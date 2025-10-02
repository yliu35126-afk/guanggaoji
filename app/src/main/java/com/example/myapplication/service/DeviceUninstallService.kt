package com.example.myapplication.service

import android.content.Context
import android.util.Log
import com.example.myapplication.network.ApiManager
import com.example.myapplication.utils.DeviceUtils
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

/**
 * 设备卸载服务
 * 处理应用卸载时的设备ID清理
 */
class DeviceUninstallService {
    
    companion object {
        private const val TAG = "DeviceUninstallService"
        
        /**
         * 通知后端设备即将卸载
         * @param context 上下文
         * @param onComplete 完成回调
         */
        fun notifyDeviceUninstall(
            context: Context,
            onComplete: ((Boolean, String) -> Unit)? = null
        ) {
            val deviceId = DeviceUtils.getDeviceId(context)
            Log.d(TAG, "通知后端设备即将卸载: $deviceId")
            
            try {
                // 调用后端API通知设备卸载
                ApiManager.apiService.registerDevice(
                    deviceId = deviceId,
                    installLocation = "UNINSTALLING",
                    merchant = "APP_UNINSTALL",
                    purchaseInfo = "应用卸载清理",
                    isDebug = 0
                ).enqueue(object : Callback<com.example.myapplication.model.DeviceRegisterResponse> {
                    override fun onResponse(
                        call: Call<com.example.myapplication.model.DeviceRegisterResponse>,
                        response: Response<com.example.myapplication.model.DeviceRegisterResponse>
                    ) {
                        if (response.isSuccessful) {
                            val result = response.body()
                            if (result != null && result.code == 1) {
                                Log.d(TAG, "设备卸载通知成功: ${result.msg}")
                                onComplete?.invoke(true, "设备卸载通知成功")
                            } else {
                                val errorMsg = result?.msg ?: "设备卸载通知失败"
                                Log.e(TAG, "API返回错误: $errorMsg")
                                onComplete?.invoke(false, errorMsg)
                            }
                        } else {
                            val errorMsg = "网络请求失败: ${response.code()}"
                            Log.e(TAG, errorMsg)
                            onComplete?.invoke(false, errorMsg)
                        }
                    }
                    
                    override fun onFailure(call: Call<com.example.myapplication.model.DeviceRegisterResponse>, t: Throwable) {
                        val errorMsg = "设备卸载通知失败: ${t.message}"
                        Log.e(TAG, errorMsg, t)
                        onComplete?.invoke(false, errorMsg)
                    }
                })
                
            } catch (e: Exception) {
                Log.e(TAG, "设备卸载通知异常", e)
                onComplete?.invoke(false, "设备卸载通知异常: ${e.message}")
            }
        }
        
        /**
         * 清理本地设备数据
         * @param context 上下文
         */
        fun clearLocalDeviceData(context: Context) {
            try {
                Log.d(TAG, "清理本地设备数据")
                
                // 清理SharedPreferences中的设备相关数据
                val prefs = context.getSharedPreferences("device_prefs", Context.MODE_PRIVATE)
                prefs.edit().clear().apply()
                
                // 清理其他可能的本地缓存
                val appPrefs = context.getSharedPreferences("app_prefs", Context.MODE_PRIVATE)
                appPrefs.edit()
                    .remove("device_id")
                    .remove("device_token")
                    .remove("last_register_time")
                    .apply()
                
                Log.d(TAG, "本地设备数据清理完成")
                
            } catch (e: Exception) {
                Log.e(TAG, "清理本地设备数据异常", e)
            }
        }
        
        /**
         * 执行完整的设备卸载清理流程
         * @param context 上下文
         * @param onComplete 完成回调
         */
        fun performUninstallCleanup(
            context: Context,
            onComplete: ((Boolean, String) -> Unit)? = null
        ) {
            Log.d(TAG, "开始执行设备卸载清理流程")
            
            // 1. 通知后端设备卸载
            notifyDeviceUninstall(context) { success, message ->
                // 2. 清理本地数据（无论后端通知是否成功都要清理）
                clearLocalDeviceData(context)
                
                // 3. 回调结果
                val finalMessage = if (success) {
                    "设备卸载清理完成: $message"
                } else {
                    "设备卸载清理完成（后端通知失败: $message）"
                }
                
                Log.d(TAG, finalMessage)
                onComplete?.invoke(true, finalMessage)
            }
        }
    }
}