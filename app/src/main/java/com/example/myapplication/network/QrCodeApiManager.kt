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
    private val BASE_URL = NetworkConfig.baseUrl()

    private val okHttpClient = OkHttpClient.Builder()
        .connectTimeout(30, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .writeTimeout(30, TimeUnit.SECONDS)
        .addInterceptor(HttpLoggingInterceptor().apply {
            level = HttpLoggingInterceptor.Level.BODY
        })
        .build()

    // 主 Retrofit（通常 /index.php/api/ 或 /api/）
    private val retrofit = Retrofit.Builder()
        .baseUrl(BASE_URL)
        .client(okHttpClient)
        .addConverterFactory(GsonConverterFactory.create())
        .build()

    val apiService: QrCodeApiService = retrofit.create(QrCodeApiService::class.java)

    // 备用 Retrofit：切换 /index.php/api/ 与 /api/
    private val fallbackBaseUrl: String = NetworkConfig.alternateBaseUrl()

    private val fallbackRetrofit = Retrofit.Builder()
        .baseUrl(fallbackBaseUrl)
        .client(okHttpClient)
        .addConverterFactory(GsonConverterFactory.create())
        .build()

    val fallbackApiService: QrCodeApiService = fallbackRetrofit.create(QrCodeApiService::class.java)

    // 第二层备用 Retrofit：回退到 /api.php/
    private val fallbackApiPhpBaseUrl: String = NetworkConfig.fallbackApiPhpBaseUrl()

    private val fallbackApiPhpRetrofit = Retrofit.Builder()
        .baseUrl(fallbackApiPhpBaseUrl)
        .client(okHttpClient)
        .addConverterFactory(GsonConverterFactory.create())
        .build()

    val fallbackApiPhpService: QrCodeApiService = fallbackApiPhpRetrofit.create(QrCodeApiService::class.java)
}
