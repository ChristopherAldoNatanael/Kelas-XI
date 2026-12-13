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
 *
 * Perubahan hasil audit FUN-02/FUN-04:
 * - Tap notifikasi sekarang membawa `navigate_to=notification_target` dan
 *   `medical_record_id`, sehingga `MainActivity` membuka rekam medis yang
 *   dimaksud. Sebelumnya extra `medical_record_id` diabaikan karena
 *   `MainActivity` hanya memproses intent yang punya `navigate_to`.
 * - Nomor notifikasi unik per obat (bukan per resep), sehingga dua obat dalam
 *   satu resep tidak saling menimpa.
 */
class MedicationReminderReceiver : BroadcastReceiver() {

    companion object {
        const val EXTRA_TITLE = "medication_title"
        const val EXTRA_BODY = "medication_body"
        const val EXTRA_RECORD_ID = "medical_record_id"
        const val EXTRA_MEDICINE = "medication_medicine"
    }

    override fun onReceive(context: Context, intent: Intent) {
        NotificationChannels.ensureCreated(context)

        val title = intent.getStringExtra(EXTRA_TITLE) ?: "Waktunya obat"
        val body = intent.getStringExtra(EXTRA_BODY) ?: "Jangan lupa memberi obat sesuai resep."
        val recordId = intent.getIntExtra(EXTRA_RECORD_ID, 0)
        val medicine = intent.getStringExtra(EXTRA_MEDICINE).orEmpty()

        val openIntent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
            if (recordId > 0) {
                // Kontrak yang sama dengan notifikasi push: dibaca oleh
                // MainActivity.handleNavigationIntent().
                putExtra("navigate_to", "notification_target")
                putExtra("notification_type", "medication_reminder")
                putExtra("medical_record_id", recordId)
            }
        }
        val pending = PendingIntent.getActivity(
            context,
            MedicationReminderStore.requestCode(recordId, medicine),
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
            // Pengingat obat adalah data kesehatan: sembunyikan isi di layar kunci.
            .setVisibility(NotificationCompat.VISIBILITY_PRIVATE)
            .setPublicVersion(
                NotificationCompat.Builder(context, NotificationChannels.REMINDERS)
                    .setSmallIcon(R.drawable.ic_notification)
                    .setContentTitle("Pengingat obat")
                    .setContentText("Buka PetHeal untuk melihat jadwal obat.")
                    .build()
            )
            .setAutoCancel(true)
            .setContentIntent(pending)
            .build()

        val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        manager.notify(MedicationReminderStore.notificationId(recordId, medicine), notification)
    }
}

/**
 * Memulihkan pengingat obat setelah perangkat reboot, aplikasi diperbarui,
 * atau zona waktu berubah.
 *
 * `AlarmManager` menghapus seluruh alarm pada ketiga peristiwa tersebut. Tanpa
 * penerima ini, pengingat obat berhenti diam-diam setelah ponsel dinyalakan
 * ulang (audit FUN-03). Broadcast ini hanya membaca catatan lokal
 * ([MedicationReminderStore]) — tidak ada jaringan dan tidak ada data pengguna
 * yang dikirim keluar.
 */
class MedicationReminderBootReceiver : BroadcastReceiver() {

    override fun onReceive(context: Context, intent: Intent?) {
        when (intent?.action) {
            Intent.ACTION_BOOT_COMPLETED,
            Intent.ACTION_MY_PACKAGE_REPLACED,
            Intent.ACTION_TIME_CHANGED,
            Intent.ACTION_TIMEZONE_CHANGED,
            Intent.ACTION_LOCKED_BOOT_COMPLETED -> MedicationReminderScheduler.rescheduleAll(context)
            else -> Unit
        }
    }
}
