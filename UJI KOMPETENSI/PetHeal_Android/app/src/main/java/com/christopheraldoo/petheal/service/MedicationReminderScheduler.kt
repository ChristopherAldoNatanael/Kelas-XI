package com.christopheraldoo.petheal.service

import android.app.AlarmManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import java.time.LocalTime
import java.util.Calendar

/**
 * Pengingat obat harian yang disimpan di perangkat.
 *
 * Jadwal dibuat dari resep yang sudah difinalkan dokter. Sengaja memakai
 * `setInexactRepeating`: pengingat obat tidak membutuhkan ketepatan detik,
 * sehingga aplikasi tidak perlu meminta izin alarm eksak yang memberatkan
 * pengguna. Setiap obat memiliki PendingIntent sendiri agar satu obat tidak
 * membatalkan pengingat obat lain.
 */
object MedicationReminderScheduler {

    private const val REQUEST_BASE = 720_000

    fun schedule(
        context: Context,
        recordId: Int,
        petName: String,
        medicineName: String,
        dose: String?,
        time: LocalTime
    ): Boolean {
        val manager = context.getSystemService(Context.ALARM_SERVICE) as? AlarmManager ?: return false
        val requestCode = requestCode(recordId, medicineName)
        val intent = Intent(context, MedicationReminderReceiver::class.java).apply {
            putExtra(MedicationReminderReceiver.EXTRA_TITLE, "Waktunya obat $petName")
            putExtra(
                MedicationReminderReceiver.EXTRA_BODY,
                listOfNotNull(medicineName, dose?.takeIf { it.isNotBlank() })
                    .joinToString(" · ")
            )
            putExtra(MedicationReminderReceiver.EXTRA_RECORD_ID, recordId)
        }

        val pending = PendingIntent.getBroadcast(
            context,
            requestCode,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        val first = Calendar.getInstance().apply {
            set(Calendar.HOUR_OF_DAY, time.hour)
            set(Calendar.MINUTE, time.minute)
            set(Calendar.SECOND, 0)
            set(Calendar.MILLISECOND, 0)
            if (timeInMillis <= System.currentTimeMillis()) {
                add(Calendar.DAY_OF_YEAR, 1)
            }
        }

        return runCatching {
            manager.setInexactRepeating(
                AlarmManager.RTC_WAKEUP,
                first.timeInMillis,
                AlarmManager.INTERVAL_DAY,
                pending
            )
            true
        }.getOrDefault(false)
    }

    fun cancel(context: Context, recordId: Int, medicineName: String) {
        val manager = context.getSystemService(Context.ALARM_SERVICE) as? AlarmManager ?: return
        val pending = PendingIntent.getBroadcast(
            context,
            requestCode(recordId, medicineName),
            Intent(context, MedicationReminderReceiver::class.java),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
        manager.cancel(pending)
        pending.cancel()
    }

    private fun requestCode(recordId: Int, medicineName: String): Int =
        REQUEST_BASE + (recordId * 31 + medicineName.hashCode()).and(0x7fffffff)
}
