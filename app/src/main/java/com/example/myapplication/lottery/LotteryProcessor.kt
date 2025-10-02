package com.example.myapplication.lottery

import android.util.Log
import com.example.myapplication.network.ApiManager
import com.example.myapplication.network.ApiResponse
import com.example.myapplication.model.*
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response
import kotlin.random.Random

/**
 * 抽奖逻辑处理器
 */
class LotteryProcessor {
    
    companion object {
        private const val TAG = "LotteryProcessor"
    }
    
    /**
     * 处理抽奖逻辑 - 使用智能抽奖接口获取中奖信息
     * @param command 抽奖指令
     * @param prizeList 奖品列表
     * @param onSuccess 成功回调
     * @param onError 失败回调
     */
    fun processLottery(
        command: LotteryCommand, 
        prizeList: List<Prize>,
        onSuccess: (LotteryResult) -> Unit,
        onError: (String) -> Unit
    ) {
        Log.d(TAG, "处理抽奖请求: $command")
        Log.d(TAG, "奖品池共${prizeList.size}个奖品")
        
        if (prizeList.isEmpty()) {
            Log.e(TAG, "奖品列表为空！")
            onError("奖品列表为空")
            return
        }
        
        // 调用智能抽奖接口
        val request = SmartLotteryRequest(
            deviceId = command.deviceId,
            configId = command.configId
        )
        
        Log.d(TAG, "调用智能抽奖接口: deviceId=${request.deviceId}, configId=${request.configId}")
        
        ApiManager.apiService.smartLottery(request).enqueue(object : Callback<ApiResponse<SmartLotteryResult>> {
            override fun onResponse(
                call: Call<ApiResponse<SmartLotteryResult>>,
                response: Response<ApiResponse<SmartLotteryResult>>
            ) {
                if (response.isSuccessful) {
                    val apiResponse = response.body()
                    if (apiResponse?.isSuccess() == true && apiResponse.data != null) {
                        val data = apiResponse.data
                        
                        // 根据智能抽奖返回的prize_id查找对应的奖品
                        val selectedPrize = prizeList.find { it.id == data.prizeId }
                        
                        if (selectedPrize != null) {
                            val prizeInfo = PrizeInfo(
                                id = selectedPrize.id,
                                name = selectedPrize.prizeName,
                                image = selectedPrize.prizeImage
                            )
                            
                            Log.d(TAG, "✓ 智能抽奖成功: ${selectedPrize.prizeName} (ID: ${selectedPrize.id})")
                            Log.d(TAG, "✓ 中奖状态: ${if (data.isWin) "中奖" else "未中奖"}")
                            if (data.orderNo != null) {
                                Log.d(TAG, "✓ 订单号: ${data.orderNo}")
                            }
                            
                            val result = LotteryResult(
                                userId = command.userId,
                                result = if (data.isWin) "win" else "lose",
                                prizeInfo = prizeInfo,
                                lotteryRecordId = generateLotteryRecordId()
                            )
                            onSuccess(result)
                        } else {
                            Log.e(TAG, "智能抽奖返回的奖品ID ${data.prizeId} 在奖品列表中未找到")
                            onError("中奖奖品信息不匹配")
                        }
                    } else {
                        Log.e(TAG, "智能抽奖接口返回错误: ${smartLotteryResponse?.msg}")
                        onError(smartLotteryResponse?.msg ?: "智能抽奖失败")
                    }
                } else {
                    Log.e(TAG, "智能抽奖接口请求失败: ${response.code()}")
                    onError("网络请求失败")
                }
            }
            
            override fun onFailure(call: Call<SmartLotteryResponse>, t: Throwable) {
                Log.e(TAG, "智能抽奖接口调用失败", t)
                onError("网络连接失败: ${t.message}")
            }
        })
    }
    
    /**
     * 生成抽奖记录ID
     */
    private fun generateLotteryRecordId(): String {
        return "LR_${System.currentTimeMillis()}_${Random.nextInt(1000, 9999)}"
    }
    
    /**
     * 获取抽奖类型描述
     */
    fun getLotteryTypeDescription(type: Int): String {
        return when (type) {
            1 -> "投币抽奖"
            2 -> "扫码抽奖"
            3 -> "免费抽奖"
            else -> "未知类型"
        }
    }
    
    /**
     * 验证抽奖指令
     */
    fun validateLotteryCommand(command: LotteryCommand): Boolean {
        return command.userId.isNotBlank() && 
               command.deviceId.isNotBlank() &&
               command.configId.isNotBlank() &&
               command.lotteryType in 1..3
    }
}
