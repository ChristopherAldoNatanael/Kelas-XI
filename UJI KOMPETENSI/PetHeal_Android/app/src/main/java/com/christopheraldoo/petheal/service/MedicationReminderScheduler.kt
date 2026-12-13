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
 *
 * **Audit FUN-03:** setiap jadwal juga dicatat di [MedicationReminderStore].
 * Tanpa catatan itu, seluruh alarm hilang setelah reboot/perbarui aplikasi dan
 * pengingat berhenti tanpa pemberitahuan. [MedicationReminderBootReceiver]
 * memulihkan semuanya dari catatan tersebut.
 */
object MedicationReminderScheduler {

    fun schedule(
        context: Context,
        recordId: Int,
        petName: String,
        medicineName: String,
        dose: String?,
        time: LocalTime
    ): Boolean {
        val manager = context.getSystemService(Context.ALARM_SERVICE) as? AlarmManager ?: return false
        val requestCode = MedicationReminderStore.requestCode(recordId, medicineName)
        val pending = pendingIntent(context, requestCode, recordId, petName, medicineName, dose)

        val first = Calendar.getInstance().apply {
            set(Calendar.HOUR_OF_DAY, time.hour)
            set(Calendar.MINUTE, time.minute)
            set(Calendar.SECOND, 0)
            set(Calendar.MILLISECOND, 0)
            if (timeInMillis <= System.currentTimeMillis()) {
                add(Calendar.DAY_OF_YEAR, 1)
            }
        }

        val scheduled = runCatching {
            manager.setInexactRepeating(
                AlarmManager.RTC_WAKEUP,
                first.timeInMillis,
                AlarmManager.INTERVAL_DAY,
                pending
            )
            true
        }.getOrDefault(false)

        // Dicatat hanya bila alarm benar-benar terpasang, supaya pemulihan
        // setelah reboot tidak membuat alarm untuk jadwal yang gagal dibuat.
        if (scheduled) {
            MedicationReminderStore.upsert(
                context,
                MedicationReminderStore.Reminder(
                    recordId = recordId,
                    petName = petName,
                    medicineName = medicineName,
                    dose = dose,
                    hour = time.hour,
                    minute = time.minute
                )
            )
        }
        return scheduled
    }

    fun cancel(context: Context, recordId: Int, medicineName: String) {
        val manager = context.getSystemService(Context.ALARM_SERVICE) as? AlarmManager ?: return
        val pending = PendingIntent.getBroadcast(
            context,
            MedicationReminderStore.requestCode(recordId, medicineName),
            Intent(context, MedicationReminderReceiver::class.java),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
        manager.cancel(pending)
        pending.cancel()
        MedicationReminderStore.remove(context, recordId, medicineName)
    }

    /**
     * Memasang ulang SEMUA pengingat dari catatan lokal.
     *
     * Dipanggil setelah reboot, setelah aplikasi diperbarui, dan setelah zona
     * waktu berubah — tiga peristiwa yang menghapus alarm yang sudah terpasang.
     */
    fun rescheduleAll(context: Context) {
        val manager = context.getSystemService(Context.ALARM_SERVICE) as? AlarmManager ?: return
        MedicationReminderStore.all(context).forEach { reminder ->
            val pending = pendingIntent(
                context,
                MedicationReminderStore.requestCode(reminder.recordId, reminder.medicineName),
                reminder.recordId,
                reminder.petName,
                reminder.medicineName,
                reminder.dose
            )
            val first = nextOccurrence(reminder.hour, reminder.minute)
            runCatching {
                manager.setInexactRepeating(
                    AlarmManager.RTC_WAKEUP,
                    first,
                    AlarmManager.INTERVAL_DAY,
                    pending
                )
            }
        }
    }

    private fun nextOccurrence(hour: Int, minute: Int): Long {
        val calendar = Calendar.getInstance().apply {
            set(Calendar.HOUR_OF_DAY, hour)
            set(Calendar.MINUTE, minute)
            set(Calendar.SECOND, 0)
            set(Calendar.MILLISECOND, 0)
            if (timeInMillis <= System.currentTimeMillis()) add(Calendar.DAY_OF_YEAR, 1)
        }
        return calendar.timeInMillis
    }

    private fun pendingIntent(
        context: Context,
        requestCode: Int,
        recordId: Int,
        petName: String,
        medicineName: String,
        dose: String?
    ): PendingIntent {
        val intent = Intent(context, MedicationReminderReceiver::class.java).apply {
            putExtra(MedicationReminderReceiver.EXTRA_TITLE, "Waktunya obat $petName")
            putExtra(
                MedicationReminderReceiver.EXTRA_BODY,
                listOfNotNull(medicineName, dose?.takeIf { it.isNotBlank() })
                    .joinToString(" · ")
            )
            putExtra(MedicationReminderReceiver.EXTRA_RECORD_ID, recordId)
            putExtra(MedicationReminderReceiver.EXTRA_MEDICINE, medicineName)
        }
        return PendingIntent.getBroadcast(
            context,
            requestCode,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
    }
}
