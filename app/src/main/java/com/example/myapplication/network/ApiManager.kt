package com.example.myapplication.network

import com.example.myapplication.api.PrizeApiService
import com.google.gson.GsonBuilder
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

/**
 * 网络管理器 - 负责API配置和调用
 */
object ApiManager {
    
    // 统一使用 NetworkConfig 解析出的 BASE_URL
    val baseUrl: String = NetworkConfig.baseUrl()
    
    // Gson配置
    private val gson = GsonBuilder()
        .setLenient()
        .create()
    
    // OkHttp客户端配置
    private val okHttpClient = OkHttpClient.Builder()
        .connectTimeout(30, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .writeTimeout(30, TimeUnit.SECONDS)
        .addInterceptor(HttpLoggingInterceptor().apply {
            level = HttpLoggingInterceptor.Level.BODY
        })
        .build()
    
    // Retrofit实例
    private val retrofit = Retrofit.Builder()
        .baseUrl(baseUrl)
        .client(okHttpClient)
        .addConverterFactory(GsonConverterFactory.create(gson))
        .build()
    
    // API服务
    val apiService: PrizeApiService = retrofit.create(PrizeApiService::class.java)
}
