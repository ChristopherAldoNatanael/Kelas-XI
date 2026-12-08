package com.christopheraldoo.petheal.debug

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

/**
 * Hanya ada di build debug. Dipakai untuk membuktikan bahwa crash Android
 * benar-benar sampai ke Sentry tanpa perlu menunggu bug asli:
 *
 *   adb shell am broadcast -a com.christopheraldoo.petheal.DEBUG_CRASH
 *
 * Build release tidak memuat kelas ini (source set debug).
 */
class DebugCrashReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        throw RuntimeException(
            "PetHeal Android debug crash test (${System.currentTimeMillis()})"
        )
    }
}
