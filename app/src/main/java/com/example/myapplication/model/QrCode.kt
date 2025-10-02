package com.example.myapplication.model

import com.google.gson.annotations.SerializedName

// 二维码生成请求参数
data class QrCodeGenerateRequest(
    @SerializedName("device_code")
    val deviceCode: String,
    @SerializedName("page")
    val page: String? = null
)

// 二维码生成响应 data 字段
data class QrCodeGenerateData(
    @SerializedName("device_code")
    val deviceCode: String,
    @SerializedName("qrcode_url")
    val qrcodeUrl: String,
    @SerializedName("scene")
    val scene: String,
    @SerializedName("expire_time")
    val expireTime: Long
)

// 二维码生成响应整体
data class QrCodeGenerateResponse(
    @SerializedName("code")
    val code: Int,
    @SerializedName("msg")
    val msg: QrCodeGenerateData,  // msg 实际上是包含二维码信息的对象
    @SerializedName("data")
    val data: String?,            // data 是状态消息字符串
    @SerializedName("timestamp")
    val timestamp: Long?
)
