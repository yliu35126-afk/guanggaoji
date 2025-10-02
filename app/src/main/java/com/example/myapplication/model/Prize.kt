package com.example.myapplication.model

import com.google.gson.annotations.SerializedName

/**
 * 奖品数据模型
 */
data class Prize(
    @SerializedName("id")
    val id: Int,
    
    @SerializedName("supplier")
    val supplier: String,
    
    @SerializedName("name")
    val prizeName: String,
    
    @SerializedName("image")
    val prizeImage: String,
    
    @SerializedName("status")
    val status: Int,
    
    @SerializedName("sort")
    val sort: Int,
    
    @SerializedName("price")
    val price: Double,
    
    @SerializedName("original_price")
    val originalPrice: String?,
    
    @SerializedName("activity_price")
    val activityPrice: String?,
    
    @SerializedName("type")
    val type: String,
    
    @SerializedName("probability")
    val probability: Double,
    
    @SerializedName("status_text")
    val statusText: String
)

/**
 * 奖品列表响应
 */
data class PrizeListResponse(
    @SerializedName("code")
    val code: Int,
    
    @SerializedName("msg")
    val msg: String,
    
    @SerializedName("data")
    val data: PrizeListData
)

data class PrizeListData(
    @SerializedName("total")
    val total: Int,
    
    @SerializedName("list")
    val list: List<Prize>,
    
    @SerializedName("page")
    val page: Int,
    
    @SerializedName("limit")
    val limit: Int
)

/**
 * 奖品详情响应
 */
data class PrizeDetailResponse(
    @SerializedName("code")
    val code: Int,
    
    @SerializedName("msg")
    val msg: String,
    
    @SerializedName("data")
    val data: Prize
)

/**
 * 分润奖品响应
 */
data class ProfitPrizesResponse(
    @SerializedName("code")
    val code: Int,
    
    @SerializedName("msg")
    val msg: String,
    
    @SerializedName("time")
    val time: Long,
    
    @SerializedName("data")
    val data: ProfitPrizesData
)

data class ProfitPrizesData(
    @SerializedName("device_id")
    val deviceId: String,
    
    @SerializedName("lottery_amount")
    val lotteryAmount: Double,
    
    @SerializedName("config_id")
    val configId: Int,
    
    @SerializedName("config_name")
    val configName: String,
    
    @SerializedName("supplier_prizes")
    val supplierPrizes: List<SupplierPrize>,
    
    @SerializedName("merchant_prizes")
    val merchantPrizes: List<MerchantPrize>,
    
    @SerializedName("total_supplier_prizes")
    val totalSupplierPrizes: Int,
    
    @SerializedName("total_merchant_prizes")
    val totalMerchantPrizes: Int,
    
    @SerializedName("total_prizes")
    val totalPrizes: Int
)

/**
 * 供应商奖品
 */
data class SupplierPrize(
    @SerializedName("id")
    val id: Int,
    
    @SerializedName("name")
    val name: String,
    
    @SerializedName("price")
    val price: Double,
    
    @SerializedName("original_price")
    val originalPrice: String?,
    
    @SerializedName("activity_price")
    val activityPrice: String?,
    
    @SerializedName("image")
    val image: String,
    
    @SerializedName("description")
    val description: String
)

/**
 * 商家奖品
 */
data class MerchantPrize(
    @SerializedName("id")
    val id: Int,
    
    @SerializedName("name")
    val name: String,
    
    @SerializedName("price")
    val price: Double,
    
    @SerializedName("original_price")
    val originalPrice: String?,
    
    @SerializedName("activity_price")
    val activityPrice: String?,
    
    @SerializedName("image")
    val image: String,
    
    @SerializedName("description")
    val description: String
)
