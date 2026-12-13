package com.christopheraldoo.petheal.util

import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.provider.Settings

/**
 * Membuka layar pengaturan sistem yang berkaitan dengan izin aplikasi.
 *
 * `Settings.ACTION_APP_NOTIFICATION_SETTINGS` baru ada sejak API 26. Pada
 * perangkat API 24-25 intent tersebut tidak dapat diselesaikan; sebelumnya
 * pemanggilannya dibungkus `runCatching` sehingga pengguna hanya melihat
 * "tidak terjadi apa-apa". Helper ini memilih intent yang benar sesuai versi
 * dan selalu mengembalikan hasil boolean agar UI dapat memberi umpan balik.
 */
object AppSettings {

    fun openNotificationSettings(context: Context): Boolean {
        val intent = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS)
                .putExtra(Settings.EXTRA_APP_PACKAGE, context.packageName)
        } else {
            Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS)
                .setData(Uri.fromParts("package", context.packageName, null))
        }
        return startSafely(context, intent)
    }

    fun openAppDetails(context: Context): Boolean =
        startSafely(
            context,
            Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS)
                .setData(Uri.fromParts("package", context.packageName, null))
        )

    private fun startSafely(context: Context, intent: Intent): Boolean = runCatching {
        context.startActivity(intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
        true
    }.getOrDefault(false)
}
