package com.example.myapplication.network

import com.example.myapplication.config.ApiConfig
import okhttp3.OkHttpClient
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

/**
 * 网络请求管理器 - 使用统一API配置
 */
object ApiManager {
    
    // 使用统一配置的BASE_URL
    private const val BASE_URL = ApiConfig.API_URL
    
    // OkHttpClient配置 - 使用统一的超时和请求头配置
    private val okHttpClient = OkHttpClient.Builder()
        .connectTimeout(ApiConfig.Timeout.CONNECT_TIMEOUT, TimeUnit.SECONDS)
        .readTimeout(ApiConfig.Timeout.READ_TIMEOUT, TimeUnit.SECONDS)
        .writeTimeout(ApiConfig.Timeout.WRITE_TIMEOUT, TimeUnit.SECONDS)
        .retryOnConnectionFailure(true)
        .addInterceptor { chain ->
            val original = chain.request()
            val requestBuilder = original.newBuilder()
                .header("Content-Type", ApiConfig.Headers.CONTENT_TYPE)
                .header("Accept", ApiConfig.Headers.ACCEPT)
                .header("User-Agent", ApiConfig.Headers.USER_AGENT)
            val request = requestBuilder.build()
            chain.proceed(request)
        }
        .build()
    
    // Retrofit实例
    private val retrofit = Retrofit.Builder()
        .baseUrl(BASE_URL)
        .client(okHttpClient)
        .addConverterFactory(GsonConverterFactory.create())
        .build()
    
    // API服务实例
    val apiService: ApiService = retrofit.create(ApiService::class.java)
}
