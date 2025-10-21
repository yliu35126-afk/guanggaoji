package com.example.myapplication.model

import com.google.gson.annotations.SerializedName

/**
 * 当前设备展示的分润配置（用于前端展示与后台高亮一致）
 */
 data class CurrentConfigData(
     @SerializedName("device_id") val deviceId: String,
     @SerializedName("config_id") val configId: Int?,
     @SerializedName("config_name") val configName: String?,
     @SerializedName("lottery_amount") val lotteryAmount: Double?
 )

 data class CurrentConfigResponse(
     @SerializedName("code") val code: Int,
     @SerializedName("msg") val msg: String,
     @SerializedName("data") val data: CurrentConfigData?
 )