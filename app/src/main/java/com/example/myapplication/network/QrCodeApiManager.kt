package com.example.myapplication.network

import com.example.myapplication.api.QrCodeApiService
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

/**
 * 二维码API管理器
 */
object QrCodeApiManager {
    private const val BASE_URL = "https://yiqilishi.com.cn/"

    private val okHttpClient = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)  // 连接超时15秒
        .readTimeout(30, TimeUnit.SECONDS)     // 读取超时30秒
        .writeTimeout(30, TimeUnit.SECONDS)    // 写入超时30秒
        .retryOnConnectionFailure(true)        // 连接失败时重试
        .addInterceptor(HttpLoggingInterceptor().apply {
            level = HttpLoggingInterceptor.Level.BODY
        })
        .addInterceptor { chain ->
            // 添加通用请求头
            val request = chain.request().newBuilder()
                .addHeader("Content-Type", "application/json; charset=utf-8")
                .addHeader("Accept", "application/json")
                .addHeader("User-Agent", "LotteryApp/1.0 Android")
                .build()
            chain.proceed(request)
        }
        .build()

    private val retrofit = Retrofit.Builder()
        .baseUrl(BASE_URL)
        .client(okHttpClient)
        .addConverterFactory(GsonConverterFactory.create())
        .build()

    val apiService: QrCodeApiService = retrofit.create(QrCodeApiService::class.java)
}
