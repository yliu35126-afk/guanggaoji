package com.example.myapplication.api

import com.example.myapplication.model.QrCodeGenerateResponse
import retrofit2.Call
import retrofit2.http.Body
import retrofit2.http.POST

/**
 * 二维码相关API
 */
interface QrCodeApiService {
    /**
     * 生成二维码
     */
    @POST("api/qrcode/generate")
    fun generateQrCode(@Body params: Map<String, @JvmSuppressWildcards Any>): Call<QrCodeGenerateResponse>
}
