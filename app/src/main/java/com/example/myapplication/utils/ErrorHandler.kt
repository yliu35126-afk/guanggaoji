package com.example.myapplication.utils

import android.util.Log
import retrofit2.Response
import java.net.ConnectException
import java.net.SocketTimeoutException
import java.net.UnknownHostException

/**
 * 统一错误处理工具类
 * 提供网络请求错误的统一处理和用户友好的错误信息
 */
object ErrorHandler {
    
    private const val TAG = "ErrorHandler"
    
    /**
     * 处理网络请求异常
     * @param throwable 异常对象
     * @return 用户友好的错误信息
     */
    fun handleNetworkError(throwable: Throwable): String {
        Log.e(TAG, "网络请求异常", throwable)
        
        return when (throwable) {
            is ConnectException -> "网络连接失败，请检查网络设置"
            is SocketTimeoutException -> "网络请求超时，请稍后重试"
            is UnknownHostException -> "无法连接到服务器，请检查网络连接"
            else -> "网络请求失败：${throwable.message ?: "未知错误"}"
        }
    }
    
    /**
     * 处理API响应错误
     * @param response HTTP响应对象
     * @return 用户友好的错误信息
     */
    fun handleApiError(response: Response<*>): String {
        Log.e(TAG, "API响应错误: ${response.code()} - ${response.message()}")
        
        return when (response.code()) {
            400 -> "请求参数错误"
            401 -> "未授权访问，请重新登录"
            403 -> "访问被拒绝，权限不足"
            404 -> "请求的资源不存在"
            500 -> "服务器内部错误，请稍后重试"
            502 -> "网关错误，请稍后重试"
            503 -> "服务暂时不可用，请稍后重试"
            else -> "请求失败（${response.code()}），请稍后重试"
        }
    }
    
    /**
     * 处理业务逻辑错误
     * @param code 业务错误码
     * @param message 错误信息
     * @return 处理后的错误信息
     */
    fun handleBusinessError(code: Int, message: String?): String {
        Log.w(TAG, "业务逻辑错误: code=$code, message=$message")
        
        return when (code) {
            0 -> message ?: "操作失败"
            -1 -> "参数错误：${message ?: "请检查输入参数"}"
            -2 -> "权限不足：${message ?: "您没有执行此操作的权限"}"
            404 -> "资源不存在：${message ?: "请求的资源未找到"}"
            else -> message ?: "未知错误（错误码：$code）"
        }
    }
    
    /**
     * 记录错误日志
     * @param tag 日志标签
     * @param message 错误信息
     * @param throwable 异常对象（可选）
     */
    fun logError(tag: String, message: String, throwable: Throwable? = null) {
        if (throwable != null) {
            Log.e(tag, message, throwable)
        } else {
            Log.e(tag, message)
        }
    }
    
    /**
     * 检查响应是否成功
     * @param response HTTP响应对象
     * @return 是否成功
     */
    fun isResponseSuccessful(response: Response<*>): Boolean {
        return response.isSuccessful && response.body() != null
    }
}