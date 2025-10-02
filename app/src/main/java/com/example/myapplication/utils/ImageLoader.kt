package com.example.myapplication.utils

import android.widget.ImageView
import com.bumptech.glide.Glide
import com.bumptech.glide.load.engine.DiskCacheStrategy
import com.bumptech.glide.request.RequestOptions
import com.bumptech.glide.request.target.Target
import com.bumptech.glide.request.transition.Transition
import com.bumptech.glide.request.target.CustomTarget
import android.graphics.drawable.Drawable
import com.example.myapplication.R

/**
 * 图片加载工具类
 */
object ImageLoader {
    
    // 后端图片基础URL
    private const val BASE_IMAGE_URL = "https://yiqilishi.com.cn"
    
    /**
     * 加载奖品图片
     * @param imageView 目标ImageView
     * @param imagePath 图片路径（来自API）
     * @param placeholder 占位图资源ID
     */
    fun loadPrizeImage(
        imageView: ImageView,
        imagePath: String?,
        placeholder: Int = R.drawable.prize_default
    ) {
        // 检查Context是否有效，防止在Activity销毁时加载图片
        val context = imageView.context
        if (context is android.app.Activity && (context.isFinishing || context.isDestroyed)) {
            return
        }
        
        val fullUrl = if (imagePath?.startsWith("http") == true) {
            imagePath
        } else {
            "$BASE_IMAGE_URL$imagePath"
        }
        
        val requestOptions = RequestOptions()
            .placeholder(placeholder)
            .error(placeholder)
            .diskCacheStrategy(DiskCacheStrategy.ALL)
            .centerCrop()
        
        try {
            Glide.with(imageView.context)
                .load(fullUrl)
                .apply(requestOptions)
                .into(imageView)
        } catch (e: IllegalArgumentException) {
            // Activity已销毁，忽略加载
            android.util.Log.w("ImageLoader", "Activity已销毁，跳过图片加载: ${e.message}")
        }
    }
    
    /**
     * 加载奖品图片（带加载完成回调）
     * @param imageView 目标ImageView
     * @param imageUrl 图片URL
     * @param placeholder 占位图资源ID
     * @param onLoadComplete 加载完成回调
     */
    fun loadPrizeImageWithCallback(
        imageView: ImageView,
        imageUrl: String?,
        placeholder: Int = R.drawable.prize_default,
        onLoadComplete: () -> Unit
    ) {
        // 检查Context是否有效
        val context = imageView.context
        if (context is android.app.Activity && (context.isFinishing || context.isDestroyed)) {
            return
        }
        
        val fullUrl = if (imageUrl?.startsWith("http") == true) {
            imageUrl
        } else {
            "$BASE_IMAGE_URL$imageUrl"
        }
        
        try {
            Glide.with(imageView.context)
                .load(fullUrl)
                .placeholder(placeholder)
                .error(placeholder)
                .diskCacheStrategy(DiskCacheStrategy.ALL)
                .centerCrop()
                .into(object : CustomTarget<Drawable>() {
                    override fun onResourceReady(resource: Drawable, transition: Transition<in Drawable>?) {
                        imageView.setImageDrawable(resource)
                        onLoadComplete()
                    }
                    
                    override fun onLoadFailed(errorDrawable: Drawable?) {
                        imageView.setImageDrawable(errorDrawable)
                        onLoadComplete() // 即使失败也算加载完成
                    }
                    
                    override fun onLoadCleared(placeholder: Drawable?) {
                        // Do nothing
                    }
                })
        } catch (e: IllegalArgumentException) {
            // Activity已销毁，忽略加载
            android.util.Log.w("ImageLoader", "Activity已销毁，跳过图片加载: ${e.message}")
        }
    }
    
    /**
     * 加载圆形奖品图片
     */
    fun loadCirclePrizeImage(
        imageView: ImageView,
        imagePath: String?,
        placeholder: Int = R.drawable.prize_default
    ) {
        // 检查Context是否有效
        val context = imageView.context
        if (context is android.app.Activity && (context.isFinishing || context.isDestroyed)) {
            return
        }
        
        val fullUrl = if (imagePath?.startsWith("http") == true) {
            imagePath
        } else {
            "$BASE_IMAGE_URL$imagePath"
        }
        
        val requestOptions = RequestOptions()
            .placeholder(placeholder)
            .error(placeholder)
            .diskCacheStrategy(DiskCacheStrategy.ALL)
            .circleCrop()
        
        try {
            Glide.with(imageView.context)
                .load(fullUrl)
                .apply(requestOptions)
                .into(imageView)
        } catch (e: IllegalArgumentException) {
            // Activity已销毁，忽略加载
            android.util.Log.w("ImageLoader", "Activity已销毁，跳过图片加载: ${e.message}")
        }
    }
}
