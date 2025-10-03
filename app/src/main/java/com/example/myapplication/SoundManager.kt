package com.example.myapplication

import android.content.Context
import android.media.MediaPlayer
import android.util.Log

/**
 * 简单的三段音乐播放管理：前奏/加速(中段循环)/收尾
 * 需在 res/raw 放置：lottery_intro、lottery_mid、lottery_outro（mp3/ogg均可）
 */
class SoundManager(private val context: Context) {
    private var intro: MediaPlayer? = null
    private var mid: MediaPlayer? = null
    private var outro: MediaPlayer? = null

    fun init() {
        try {
            intro = safeCreate(R.raw.lottery_intro)
            mid = safeCreate(R.raw.lottery_mid)?.apply { isLooping = true }
            outro = safeCreate(R.raw.lottery_outro)
        } catch (e: Exception) {
            Log.e("SoundManager", "init error", e)
        }
    }

    private fun safeCreate(resId: Int): MediaPlayer? {
        return try { MediaPlayer.create(context, resId) } catch (e: Exception) { null }
    }

    fun startSequence(totalDurationMs: Long) {
        // 前奏 25%，中段 60%，收尾 15%
        val introMs = (totalDurationMs * 0.25).toLong()
        val midMs = (totalDurationMs * 0.60).toLong()
        val outroMs = (totalDurationMs * 0.15).toLong()

        playIntro()
        android.os.Handler(android.os.Looper.getMainLooper()).postDelayed({
            playMid()
        }, introMs)

        android.os.Handler(android.os.Looper.getMainLooper()).postDelayed({
            playOutro()
        }, introMs + midMs)
    }

    fun playIntro() { try { intro?.seekTo(0); intro?.start() } catch (_: Exception) {} }
    fun playMid() { try { mid?.seekTo(0); mid?.start() } catch (_: Exception) {} }
    fun playOutro() { try { mid?.pause(); outro?.seekTo(0); outro?.start() } catch (_: Exception) {} }

    fun isReady(): Boolean = (intro != null || mid != null || outro != null)

    fun stopAll() {
        try { intro?.pause() } catch (_: Exception) {}
        try { mid?.pause() } catch (_: Exception) {}
        try { outro?.pause() } catch (_: Exception) {}
    }

    fun release() {
        listOf(intro, mid, outro).forEach { mp ->
            try { mp?.stop(); mp?.release() } catch (_: Exception) {}
        }
        intro = null; mid = null; outro = null
    }
}