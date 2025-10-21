package com.example.myapplication.repository

import android.util.Log
import com.example.myapplication.network.QrCodeApiManager
import com.example.myapplication.model.QrCodeGenerateResponse
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

class QrCodeRepository {
    companion object {
        private const val TAG = "QrCodeRepository"
    }

    /**
     * 生成通用二维码（后端 qrcode/generate）
     */
    fun generateQrCode(
        deviceCode: String,
        page: String? = null,
        onSuccess: (String) -> Unit,
        onError: (String) -> Unit
    ) {
        // 前置校验：设备码为空或无效时直接报错
        val dc = deviceCode.trim()
        if (dc.isEmpty() || dc.equals("DEV_ANDROID_ID_INVALID", ignoreCase = true) || dc.equals("DEV_ANDROID_ID_ERROR", ignoreCase = true)) {
            Log.w(TAG, "设备码无效，无法生成二维码: '$deviceCode'")
            onError("设备码不能为空或无效，请先完成设备注册")
            return
        }
        val effectivePage = page ?: "pages/index/index"
        val params = mutableMapOf<String, Any>(
            "device_code" to dc,
            "page" to effectivePage
        )
        Log.d(TAG, "准备生成通用二维码: device_code='$dc', page='$effectivePage'")
        // 主入口：/api/qrcode/generate 或 /index.php/api/qrcode/generate
        QrCodeApiManager.apiService.generateQrCode(params)
            .enqueue(object : Callback<QrCodeGenerateResponse> {
                override fun onResponse(
                    call: Call<QrCodeGenerateResponse>,
                    response: Response<QrCodeGenerateResponse>
                ) {
                    if (response.isSuccessful) {
                        val result = response.body()
                        if (result != null && result.code == 1) {
                            val d = result.data
                            val payload = d?.qrcodeBase64 ?: d?.qrcodeUrl
                            if (!payload.isNullOrBlank()) {
                                Log.d(TAG, "通用二维码生成成功: $payload")
                                onSuccess(payload!!)
                            } else {
                                val errMsg = if (result.msg != null && result.msg.isJsonPrimitive) result.msg.asString else "二维码生成失败"
                                Log.w(TAG, "返回成功但内容为空: $errMsg")
                                onError(errMsg)
                            }
                        } else {
                            val errMsg = if (result?.msg != null && result.msg.isJsonPrimitive) result.msg.asString else "二维码生成失败"
                            Log.w(TAG, "通用二维码返回失败: code=${result?.code}, msg='$errMsg'，尝试备用入口")
                            val nonRetryable = errMsg.contains("设备码不能为空") || errMsg.contains("参数错误")
                            if (nonRetryable) {
                                onError(errMsg)
                            } else {
                                // 备用入口：切换 /index.php/api 与 /api
                                QrCodeApiManager.fallbackApiService.generateQrCode(params)
                                    .enqueue(object : Callback<QrCodeGenerateResponse> {
                                        override fun onResponse(
                                            call2: Call<QrCodeGenerateResponse>,
                                            resp2: Response<QrCodeGenerateResponse>
                                        ) {
                                            if (resp2.isSuccessful) {
                                                val r2 = resp2.body()
                                                if (r2 != null && r2.code == 1) {
                                                    val d2 = r2.data
                                                    val p2 = d2?.qrcodeBase64 ?: d2?.qrcodeUrl
                                                    if (!p2.isNullOrBlank()) {
                                                        Log.d(TAG, "备用入口二维码成功: $p2")
                                                        onSuccess(p2!!)
                                                    } else {
                                                        Log.w(TAG, "备用入口返回成功但内容为空")
                                                        onError("二维码生成失败")
                                                    }
                                                } else {
                                                    Log.w(TAG, "备用入口返回失败，回退 api.php")
                                                    QrCodeApiManager.fallbackApiPhpService.generateQrCode(params)
                                                        .enqueue(object : Callback<QrCodeGenerateResponse> {
                                                            override fun onResponse(
                                                                call3: Call<QrCodeGenerateResponse>,
                                                                resp3: Response<QrCodeGenerateResponse>
                                                            ) {
                                                                if (resp3.isSuccessful && resp3.body()?.code == 1) {
                                                                    val d3 = resp3.body()?.data
                                                                    val p3 = d3?.qrcodeBase64 ?: d3?.qrcodeUrl
                                                                    if (!p3.isNullOrBlank()) onSuccess(p3!!) else onError("二维码生成失败")
                                                                } else {
                                                                    onError("网络请求失败: ${resp3.code()}")
                                                                }
                                                            }
                                                            override fun onFailure(call3: Call<QrCodeGenerateResponse>, t3: Throwable) {
                                                                onError("网络连接失败: ${t3.message}")
                                                            }
                                                        })
                                                }
                                            } else {
                                                Log.e(TAG, "备用入口HTTP失败: ${resp2.code()}，回退 api.php")
                                                QrCodeApiManager.fallbackApiPhpService.generateQrCode(params)
                                                    .enqueue(object : Callback<QrCodeGenerateResponse> {
                                                        override fun onResponse(call3: Call<QrCodeGenerateResponse>, resp3: Response<QrCodeGenerateResponse>) {
                                                            if (resp3.isSuccessful && resp3.body()?.code == 1) {
                                                                val d3 = resp3.body()?.data
                                                                val p3 = d3?.qrcodeBase64 ?: d3?.qrcodeUrl
                                                                if (!p3.isNullOrBlank()) onSuccess(p3!!) else onError("二维码生成失败")
                                                            } else {
                                                                onError("网络请求失败: ${resp3.code()}")
                                                            }
                                                        }
                                                        override fun onFailure(call3: Call<QrCodeGenerateResponse>, t3: Throwable) {
                                                            onError("网络连接失败: ${t3.message}")
                                                        }
                                                    })
                                            }
                                        }

                                        override fun onFailure(call2: Call<QrCodeGenerateResponse>, t2: Throwable) {
                                            Log.e(TAG, "备用入口网络连接失败: ${t2.message}")
                                            // 回退到 /api.php/
                                            QrCodeApiManager.fallbackApiPhpService.generateQrCode(params)
                                                .enqueue(object : Callback<QrCodeGenerateResponse> {
                                                    override fun onResponse(call3: Call<QrCodeGenerateResponse>, resp3: Response<QrCodeGenerateResponse>) {
                                                        if (resp3.isSuccessful && resp3.body()?.code == 1) {
                                                            val d3 = resp3.body()?.data
                                                            val p3 = d3?.qrcodeBase64 ?: d3?.qrcodeUrl
                                                            if (!p3.isNullOrBlank()) onSuccess(p3!!) else onError("二维码生成失败")
                                                        } else {
                                                            onError("网络请求失败: ${resp3.code()}")
                                                        }
                                                    }
                                                    override fun onFailure(call3: Call<QrCodeGenerateResponse>, t3: Throwable) {
                                                        onError("网络连接失败: ${t3.message}")
                                                    }
                                                })
                                        }
                                    })
                            }
                        }
                    } else {
                        // HTTP失败 -> 切换备用入口，再失败回退 api.php
                        Log.e(TAG, "主入口HTTP失败: ${response.code()}，切换备用入口")
                        QrCodeApiManager.fallbackApiService.generateQrCode(params)
                            .enqueue(object : Callback<QrCodeGenerateResponse> {
                                override fun onResponse(call2: Call<QrCodeGenerateResponse>, resp2: Response<QrCodeGenerateResponse>) {
                                    if (resp2.isSuccessful && resp2.body()?.code == 1) {
                                        val d = resp2.body()?.data
                                        val p = d?.qrcodeBase64 ?: d?.qrcodeUrl
                                        if (!p.isNullOrBlank()) onSuccess(p!!) else onError("二维码生成失败")
                                    } else {
                                        Log.e(TAG, "备用入口HTTP失败: ${resp2.code()}，回退 api.php")
                                        QrCodeApiManager.fallbackApiPhpService.generateQrCode(params)
                                            .enqueue(object : Callback<QrCodeGenerateResponse> {
                                                override fun onResponse(call3: Call<QrCodeGenerateResponse>, resp3: Response<QrCodeGenerateResponse>) {
                                                    if (resp3.isSuccessful && resp3.body()?.code == 1) {
                                                        val d3 = resp3.body()?.data
                                                        val p3 = d3?.qrcodeBase64 ?: d3?.qrcodeUrl
                                                        if (!p3.isNullOrBlank()) onSuccess(p3!!) else onError("二维码生成失败")
                                                    } else {
                                                        onError("网络请求失败: ${resp3.code()}")
                                                    }
                                                }
                                                override fun onFailure(call3: Call<QrCodeGenerateResponse>, t3: Throwable) {
                                                    onError("网络连接失败: ${t3.message}")
                                                }
                                            })
                                    }
                                }
                                override fun onFailure(call2: Call<QrCodeGenerateResponse>, t2: Throwable) {
                                    onError("网络连接失败: ${t2.message}")
                                }
                            })
                    }
                }

                override fun onFailure(call: Call<QrCodeGenerateResponse>, t: Throwable) {
                    onError("网络连接失败: ${t.message}")
                }
            })
    }

    /**
     * 生成小程序码（优先使用后端 minicode/generate）
     */
    fun generateMiniCode(
        deviceCode: String,
        page: String? = null,
        onSuccess: (String) -> Unit,
        onError: (String) -> Unit
    ) {
        // 前置校验：设备码为空或无效时直接报错，避免无意义请求
        val dc = deviceCode.trim()
        if (dc.isEmpty() || dc.equals("DEV_ANDROID_ID_INVALID", ignoreCase = true) || dc.equals("DEV_ANDROID_ID_ERROR", ignoreCase = true)) {
            Log.w(TAG, "设备码无效，无法生成小程序码: '$deviceCode'")
            onError("设备码不能为空或无效，请先完成设备注册")
            return
        }
        // 默认页面：按照接口文档，首页为 pages/index/index
        val effectivePage = page ?: "pages/index/index"
        val params = mutableMapOf<String, Any>(
            "device_code" to dc,
            "page" to effectivePage
        )
        Log.d(TAG, "准备生成小程序码: device_code='$dc', page='$effectivePage'")
        // 先尝试 /api/minicode/generate
        QrCodeApiManager.apiService.generateMiniCode(params)
            .enqueue(object : Callback<QrCodeGenerateResponse> {
                override fun onResponse(
                    call: Call<QrCodeGenerateResponse>,
                    response: Response<QrCodeGenerateResponse>
                ) {
                    if (response.isSuccessful) {
                        val result = response.body()
                        if (result != null && result.code == 1) {
                            val urlFromData = result.data?.qrcodeUrl
                            val urlFromMsg = if (result.msg != null && result.msg.isJsonObject) {
                                result.msg.asJsonObject.get("qrcode_url")?.asString
                            } else null
                            val b64FromData = result.data?.qrcodeBase64
                            val b64FromMsg = if (result.msg != null && result.msg.isJsonObject) {
                                result.msg.asJsonObject.get("qrcode_base64")?.asString
                            } else null
                            val payload = b64FromData ?: b64FromMsg ?: urlFromData ?: urlFromMsg

                            if (!payload.isNullOrBlank()) {
                                Log.d(TAG, "小程序码生成成功: $payload")
                                onSuccess(payload)
                            } else {
                                val err = if (result.msg != null && result.msg.isJsonPrimitive) {
                                    result.msg.asString
                                } else {
                                    "小程序码生成失败"
                                }
                                Log.w(TAG, "返回成功但URL为空，错误: $err")
                                onError(err)
                            }
                        } else {
                            val errMsg = if (result?.msg != null && result.msg.isJsonPrimitive) {
                                result.msg.asString
                            } else {
                                "小程序码生成失败"
                            }
                            Log.w(TAG, "小程序码生成返回失败: code=${result?.code}, msg='$errMsg'，尝试备用入口")
                            val nonRetryable = errMsg.contains("设备码不能为空") || errMsg.contains("参数错误")
                            if (nonRetryable) {
                                onError(errMsg)
                            } else {
                                // 第一次备用：/index.php/api 或 /api（互切）
                                QrCodeApiManager.fallbackApiService.generateMiniCode(params)
                                    .enqueue(object : Callback<QrCodeGenerateResponse> {
                                        override fun onResponse(
                                            call2: Call<QrCodeGenerateResponse>,
                                            resp2: Response<QrCodeGenerateResponse>
                                        ) {
                                            if (resp2.isSuccessful) {
                                                val result2 = resp2.body()
                                                if (result2 != null && result2.code == 1) {
                                                    val d = result2.data
                                                    val payload2 = d?.qrcodeBase64 ?: d?.qrcodeUrl
                                                    if (!payload2.isNullOrBlank()) {
                                                        Log.d(TAG, "备用入口小程序码成功: $payload2")
                                                        onSuccess(payload2!!)
                                                    } else {
                                                        Log.w(TAG, "备用入口返回成功但URL为空")
                                                        onError("小程序码生成失败")
                                                    }
                                                } else {
                                                    Log.w(TAG, "备用入口返回失败，回退 api.php")
                                                    QrCodeApiManager.fallbackApiPhpService.generateMiniCode(params)
                                                        .enqueue(object : Callback<QrCodeGenerateResponse> {
                                                            override fun onResponse(
                                                                call3: Call<QrCodeGenerateResponse>,
                                                                resp3: Response<QrCodeGenerateResponse>
                                                            ) {
                                                                if (resp3.isSuccessful && resp3.body()?.code == 1) {
                                                                    val d3 = resp3.body()?.data
                                                                    val p3 = d3?.qrcodeBase64 ?: d3?.qrcodeUrl
                                                                    if (!p3.isNullOrBlank()) onSuccess(p3!!) else onError("小程序码生成失败")
                                                                } else {
                                                                    onError("网络请求失败: ${resp3.code()}")
                                                                }
                                                            }
                                                            override fun onFailure(call3: Call<QrCodeGenerateResponse>, t3: Throwable) {
                                                                onError("网络连接失败: ${t3.message}")
                                                            }
                                                        })
                                                }
                                            } else {
                                                Log.e(TAG, "备用入口HTTP失败: ${resp2.code()}，回退 api.php")
                                                QrCodeApiManager.fallbackApiPhpService.generateMiniCode(params)
                                                    .enqueue(object : Callback<QrCodeGenerateResponse> {
                                                        override fun onResponse(call3: Call<QrCodeGenerateResponse>, resp3: Response<QrCodeGenerateResponse>) {
                                                            if (resp3.isSuccessful && resp3.body()?.code == 1) {
                                                                val d3 = resp3.body()?.data
                                                                val p3 = d3?.qrcodeBase64 ?: d3?.qrcodeUrl
                                                                if (!p3.isNullOrBlank()) onSuccess(p3!!) else onError("小程序码生成失败")
                                                            } else {
                                                                onError("网络请求失败: ${resp3.code()}")
                                                            }
                                                        }
                                                        override fun onFailure(call3: Call<QrCodeGenerateResponse>, t3: Throwable) {
                                                            onError("网络连接失败: ${t3.message}")
                                                        }
                                                    })
                                            }
                                        }

                                        override fun onFailure(call2: Call<QrCodeGenerateResponse>, t2: Throwable) {
                                            Log.e(TAG, "备用入口网络连接失败: ${t2.message}")
                                            // 回退到 /api.php/
                                            QrCodeApiManager.fallbackApiPhpService.generateMiniCode(params)
                                                .enqueue(object : Callback<QrCodeGenerateResponse> {
                                                    override fun onResponse(call3: Call<QrCodeGenerateResponse>, resp3: Response<QrCodeGenerateResponse>) {
                                                        if (resp3.isSuccessful && resp3.body()?.code == 1) {
                                                            val d3 = resp3.body()?.data
                                                            val p3 = d3?.qrcodeBase64 ?: d3?.qrcodeUrl
                                                            if (!p3.isNullOrBlank()) onSuccess(p3!!) else onError("小程序码生成失败")
                                                        } else {
                                                            onError("网络请求失败: ${resp3.code()}")
                                                        }
                                                    }
                                                    override fun onFailure(call3: Call<QrCodeGenerateResponse>, t3: Throwable) {
                                                        onError("网络连接失败: ${t3.message}")
                                                    }
                                                })
                                        }
                                    })
                            }
                        }
                    } else {
                        // HTTP失败 -> 切换备用入口，再失败回退 api.php
                        Log.e(TAG, "主入口HTTP失败: ${response.code()}，切换备用入口")
                        QrCodeApiManager.fallbackApiService.generateMiniCode(params)
                            .enqueue(object : Callback<QrCodeGenerateResponse> {
                                override fun onResponse(call2: Call<QrCodeGenerateResponse>, resp2: Response<QrCodeGenerateResponse>) {
                                    if (resp2.isSuccessful && resp2.body()?.code == 1) {
                                        val d = resp2.body()?.data
                                        val p = d?.qrcodeBase64 ?: d?.qrcodeUrl
                                        if (!p.isNullOrBlank()) onSuccess(p!!) else onError("小程序码生成失败")
                                    } else {
                                        Log.e(TAG, "备用入口HTTP失败: ${resp2.code()}，回退 api.php")
                                        QrCodeApiManager.fallbackApiPhpService.generateMiniCode(params)
                                            .enqueue(object : Callback<QrCodeGenerateResponse> {
                                                override fun onResponse(call3: Call<QrCodeGenerateResponse>, resp3: Response<QrCodeGenerateResponse>) {
                                                    if (resp3.isSuccessful && resp3.body()?.code == 1) {
                                                        val d3 = resp3.body()?.data
                                                        val p3 = d3?.qrcodeBase64 ?: d3?.qrcodeUrl
                                                        if (!p3.isNullOrBlank()) onSuccess(p3!!) else onError("小程序码生成失败")
                                                    } else {
                                                        onError("网络请求失败: ${resp3.code()}")
                                                    }
                                                }
                                                override fun onFailure(call3: Call<QrCodeGenerateResponse>, t3: Throwable) {
                                                    onError("网络连接失败: ${t3.message}")
                                                }
                                            })
                                    }
                                }
                                override fun onFailure(call2: Call<QrCodeGenerateResponse>, t2: Throwable) {
                                    onError("网络连接失败: ${t2.message}")
                                }
                            })
                    }
                }

                override fun onFailure(call: Call<QrCodeGenerateResponse>, t: Throwable) {
                    onError("网络连接失败: ${t.message}")
                }
            })
    }
}
