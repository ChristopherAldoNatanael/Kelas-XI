package com.christopheraldoo.petheal.service

import android.app.NotificationManager
import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import androidx.core.app.NotificationCompat
import com.christopheraldoo.petheal.MainActivity
import com.christopheraldoo.petheal.R

/**
 * Menampilkan pengingat obat yang dijadwalkan di perangkat.
 * Tap notifikasi membuka aplikasi; detail rekam medis dibuka dari tab Rekam
 * Medis karena notifikasi lokal tidak memiliki router Compose.
 */
class MedicationReminderReceiver : BroadcastReceiver() {

    companion object {
        const val EXTRA_TITLE = "medication_title"
        const val EXTRA_BODY = "medication_body"
        const val EXTRA_RECORD_ID = "medical_record_id"
    }

    override fun onReceive(context: Context, intent: Intent) {
        NotificationChannels.ensureCreated(context)

        val title = intent.getStringExtra(EXTRA_TITLE) ?: "Waktunya obat"
        val body = intent.getStringExtra(EXTRA_BODY) ?: "Jangan lupa memberi obat sesuai resep."
        val recordId = intent.getIntExtra(EXTRA_RECORD_ID, 0)

        val openIntent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
            if (recordId > 0) putExtra("medical_record_id", recordId)
        }
        val pending = PendingIntent.getActivity(
            context,
            recordId,
            openIntent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        val notification = NotificationCompat.Builder(context, NotificationChannels.REMINDERS)
            .setSmallIcon(R.drawable.ic_notification)
            .setContentTitle(title)
            .setContentText(body)
            .setStyle(NotificationCompat.BigTextStyle().bigText(body))
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setCategory(NotificationCompat.CATEGORY_REMINDER)
            .setAutoCancel(true)
            .setContentIntent(pending)
            .build()

        val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        manager.notify(10_000 + recordId, notification)
    }
}
