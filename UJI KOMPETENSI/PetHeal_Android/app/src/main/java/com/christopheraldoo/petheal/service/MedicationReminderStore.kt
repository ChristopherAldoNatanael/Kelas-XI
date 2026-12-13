package com.christopheraldoo.petheal.service

import android.content.Context
import org.json.JSONArray
import org.json.JSONObject

/**
 * Penyimpanan jadwal pengingat obat di perangkat.
 *
 * **Masalah yang diselesaikan (audit FUN-03/FUN-04).** Sebelumnya jadwal hanya
 * hidup di `AlarmManager`: tidak ada salinan yang bisa dibaca ulang. Dua
 * akibatnya nyata:
 * 1. Semua alarm hilang setelah perangkat di-reboot atau aplikasi diperbarui,
 *    sehingga pengingat obat berhenti tanpa pesan apa pun.
 * 2. Nomor notifikasi memakai `recordId` saja, jadi dua obat dalam satu resep
 *    saling menimpa kartu notifikasi.
 *
 * Data yang disimpan hanya jadwal yang memang sudah ditampilkan di perangkat
 * (nama hewan, nama obat, dosis, jam). Tidak ada data medis lain yang ditulis.
 */
object MedicationReminderStore {

    private const val PREFS = "petheal_medication_reminders"
    private const val KEY = "reminders"

    data class Reminder(
        val recordId: Int,
        val petName: String,
        val medicineName: String,
        val dose: String?,
        val hour: Int,
        val minute: Int
    )

    fun upsert(context: Context, reminder: Reminder) {
        val current = all(context)
            .filterNot { it.recordId == reminder.recordId && it.medicineName == reminder.medicineName }
        write(context, current + reminder)
    }

    fun remove(context: Context, recordId: Int, medicineName: String) {
        write(context, all(context).filterNot {
            it.recordId == recordId && it.medicineName == medicineName
        })
    }

    fun all(context: Context): List<Reminder> {
        val raw = prefs(context).getString(KEY, null) ?: return emptyList()
        return decode(raw)
    }

    fun replaceAll(context: Context, reminders: List<Reminder>) = write(context, reminders)

    private fun write(context: Context, reminders: List<Reminder>) {
        prefs(context).edit().putString(KEY, encode(reminders)).apply()
    }

    private fun prefs(context: Context) =
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)

    // ── Serialisasi (dipisah agar bisa diuji tanpa Android) ─────────────────

    internal fun encode(reminders: List<Reminder>): String {
        val array = JSONArray()
        reminders.forEach { reminder ->
            array.put(
                JSONObject().apply {
                    put("record_id", reminder.recordId)
                    put("pet_name", reminder.petName)
                    put("medicine_name", reminder.medicineName)
                    put("dose", reminder.dose ?: "")
                    put("hour", reminder.hour)
                    put("minute", reminder.minute)
                }
            )
        }
        return array.toString()
    }

    internal fun decode(raw: String?): List<Reminder> {
        if (raw.isNullOrBlank()) return emptyList()
        return runCatching {
            val array = JSONArray(raw)
            (0 until array.length()).mapNotNull { index ->
                val obj = array.optJSONObject(index) ?: return@mapNotNull null
                val recordId = obj.optInt("record_id", -1)
                val medicine = obj.optString("medicine_name")
                if (recordId <= 0 || medicine.isBlank()) return@mapNotNull null
                Reminder(
                    recordId = recordId,
                    petName = obj.optString("pet_name"),
                    medicineName = medicine,
                    dose = obj.optString("dose").takeIf { it.isNotBlank() },
                    hour = obj.optInt("hour", 8).coerceIn(0, 23),
                    minute = obj.optInt("minute", 0).coerceIn(0, 59)
                )
            }
        }.getOrDefault(emptyList())
    }

    /**
     * Nomor notifikasi stabil per (resep, obat) sehingga dua obat berbeda
     * dalam satu resep tampil sebagai dua kartu, sedangkan pengingat ulang
     * untuk obat yang sama memperbarui kartu yang sama.
     */
    fun notificationId(recordId: Int, medicineName: String): Int =
        900_000 + stableHash(recordId, medicineName)

    /** Request code PendingIntent alarm; harus unik per (resep, obat). */
    fun requestCode(recordId: Int, medicineName: String): Int =
        720_000 + stableHash(recordId, medicineName)

    private fun stableHash(recordId: Int, medicineName: String): Int =
        (recordId * 31 + medicineName.hashCode()).and(0x7fffffff) % 100_000
}
