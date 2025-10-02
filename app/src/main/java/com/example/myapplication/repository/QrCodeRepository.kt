package com.example.myapplication.repository

import android.util.Log
import com.example.myapplication.model.QrCodeGenerateResponse
import com.example.myapplication.network.QrCodeApiManager
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

/**
 * 二维码仓库 - 管理二维码相关API调用
 */
class QrCodeRepository {
    private val TAG = "QrCodeRepository"

    /**
     * 生成二维码
     * @param deviceCode 设备编码
     * @param page 跳转页面（可选）
     * @param onSuccess 成功回调，返回二维码图片URL
     * @param onError 错误回调
     */
    fun generateQrCode(
        deviceCode: String,
        page: String? = null,
        onSuccess: (String) -> Unit,
        onError: (String) -> Unit
    ) {
        val params = mutableMapOf<String, Any>("device_code" to deviceCode)
        page?.let { params["page"] = it }
        QrCodeApiManager.apiService.generateQrCode(params)
            .enqueue(object : Callback<QrCodeGenerateResponse> {
                override fun onResponse(
                    call: Call<QrCodeGenerateResponse>,
                    response: Response<QrCodeGenerateResponse>
                ) {
                    if (response.isSuccessful) {
                        val result = response.body()
                        if (result != null && result.code == 1) {
                            // 现在二维码信息在 msg 字段中
                            onSuccess(result.msg.qrcodeUrl)
                        } else {
                            onError(result?.data ?: "二维码生成失败")
                        }
                    } else {
                        onError("网络请求失败: ${response.code()}")
                    }
                }

                override fun onFailure(call: Call<QrCodeGenerateResponse>, t: Throwable) {
                    onError("网络连接失败: ${t.message}")
                }
            })
    }
}
