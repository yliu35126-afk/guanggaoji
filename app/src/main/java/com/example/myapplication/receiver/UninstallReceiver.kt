package com.example.myapplication.receiver

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.util.Log
import com.example.myapplication.service.DeviceUninstallService

/**
 * 应用卸载广播接收器
 * 监听应用卸载事件，执行设备清理操作
 */
class UninstallReceiver : BroadcastReceiver() {
    
    companion object {
        private const val TAG = "UninstallReceiver"
    }
    
    override fun onReceive(context: Context?, intent: Intent?) {
        if (context == null || intent == null) return
        
        when (intent.action) {
            Intent.ACTION_PACKAGE_REMOVED,
            Intent.ACTION_PACKAGE_FULLY_REMOVED -> {
                val packageName = intent.data?.schemeSpecificPart
                val currentPackageName = context.packageName
                
                Log.d(TAG, "检测到应用卸载事件: $packageName")
                Log.d(TAG, "当前应用包名: $currentPackageName")
                
                // 检查是否是当前应用被卸载
                if (packageName == currentPackageName) {
                    Log.d(TAG, "当前应用即将被卸载，开始清理设备数据")
                    
                    // 执行设备卸载清理
                    DeviceUninstallService.performUninstallCleanup(context) { success, message ->
                        Log.d(TAG, "设备卸载清理结果: $success - $message")
                    }
                }
            }
            
            Intent.ACTION_MY_PACKAGE_REPLACED,
            Intent.ACTION_PACKAGE_REPLACED -> {
                val packageName = intent.data?.schemeSpecificPart
                val currentPackageName = context.packageName
                
                Log.d(TAG, "检测到应用更新事件: $packageName")
                
                // 应用更新时不需要清理设备数据，只记录日志
                if (packageName == currentPackageName) {
                    Log.d(TAG, "当前应用已更新，无需清理设备数据")
                }
            }
        }
    }
}