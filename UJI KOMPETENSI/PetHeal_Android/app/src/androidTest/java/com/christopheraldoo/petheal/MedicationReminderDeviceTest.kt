package com.christopheraldoo.petheal

import android.app.AlarmManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import com.christopheraldoo.petheal.service.MedicationReminderReceiver
import com.christopheraldoo.petheal.service.MedicationReminderScheduler
import com.christopheraldoo.petheal.service.MedicationReminderStore
import java.time.LocalTime
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import org.junit.runner.RunWith

/**
 * Verifikasi pengingat obat di perangkat (audit FUN-03/FUN-04).
 *
 * Sebelumnya "pemulihan setelah reboot" hanya diklaim dari pembacaan kode.
 * Test ini membuktikan tiga hal pada Android sungguhan:
 *  1. `schedule()` benar-benar mendaftarkan alarm ke AlarmManager sistem.
 *  2. Catatan lokal bertahan (dasar pemulihan setelah reboot).
 *  3. `rescheduleAll()` memasang kembali alarm dari catatan itu ketika alarm
 *     sistem hilang (kondisi setelah reboot/pembaruan aplikasi).
 */
@RunWith(AndroidJUnit4::class)
class MedicationReminderDeviceTest {

    private val instrumentation = InstrumentationRegistry.getInstrumentation()
    private val context: Context = instrumentation.targetContext

    private val recordId = 990_171
    private val medicine = "Amoksisilin 500mg"
    private val petName = "Milo"

    private fun pendingIntentOrNull(requestCode: Int): PendingIntent? =
        PendingIntent.getBroadcast(
            context,
            requestCode,
            Intent(context, MedicationReminderReceiver::class.java),
            PendingIntent.FLAG_NO_CREATE or PendingIntent.FLAG_IMMUTABLE
        )

    private fun alarmDump(): String {
        val pfd = instrumentation.uiAutomation.executeShellCommand("dumpsys alarm")
        return pfd.fileDescriptor.let { fd ->
            java.io.FileInputStream(fd).bufferedReader().use { it.readText() }
        }
    }

    private fun occurencesOfPackage(text: String): Int =
        Regex("com\\.christopheraldoo\\.petheal").findAll(text).count()

    @Before
    fun cleanBefore() {
        MedicationReminderScheduler.cancel(context, recordId, medicine)
        MedicationReminderStore.all(context)
            .filter { it.recordId == recordId }
            .forEach { MedicationReminderStore.remove(context, recordId, it.medicineName) }
    }

    @After
    fun cleanAfter() {
        MedicationReminderStore.all(context)
            .filter { it.recordId == recordId }
            .forEach {
                MedicationReminderScheduler.cancel(context, recordId, it.medicineName)
            }
        MedicationReminderScheduler.cancel(context, recordId, medicine)
    }

    @Test
    fun scheduleRegistersSystemAlarmAndPersistsRecord() {
        val before = occurencesOfPackage(alarmDump())

        val scheduled = MedicationReminderScheduler.schedule(
            context = context,
            recordId = recordId,
            petName = petName,
            medicineName = medicine,
            dose = "3x1 sesudah makan",
            time = LocalTime.now().plusMinutes(3).withSecond(0).withNano(0)
        )

        assertTrue("schedule() harus berhasil di perangkat uji", scheduled)

        val requestCode = MedicationReminderStore.requestCode(recordId, medicine)
        assertNotNull(
            "PendingIntent alarm harus terdaftar",
            pendingIntentOrNull(requestCode)
        )
        assertTrue(
            "AlarmManager sistem harus memuat alarm milik paket ini",
            occurencesOfPackage(alarmDump()) > before
        )

        val stored = MedicationReminderStore.all(context).filter { it.recordId == recordId }
        assertEquals(1, stored.size)
        assertEquals(medicine, stored.first().medicineName)
        assertEquals(petName, stored.first().petName)
    }

    @Test
    fun duplicateSchedulesDoNotDuplicateRecords() {
        repeat(3) {
            MedicationReminderScheduler.schedule(
                context = context,
                recordId = recordId,
                petName = petName,
                medicineName = medicine,
                dose = null,
                time = LocalTime.of(8, 0)
            )
        }

        // Satu obat = satu catatan = satu request code, walau dijadwalkan ulang.
        assertEquals(
            1,
            MedicationReminderStore.all(context).count { it.recordId == recordId }
        )
    }

    @Test
    fun rescheduleAllRestoresAlarmFromPersistedRecord() {
        MedicationReminderScheduler.schedule(
            context = context,
            recordId = recordId,
            petName = petName,
            medicineName = medicine,
            dose = null,
            time = LocalTime.of(7, 30)
        )
        val requestCode = MedicationReminderStore.requestCode(recordId, medicine)
        assertNotNull(pendingIntentOrNull(requestCode))

        // Simulasi reboot: alarm sistem hilang, catatan lokal tetap ada.
        val pending = pendingIntentOrNull(requestCode)!!
        val manager = context.getSystemService(Context.ALARM_SERVICE) as AlarmManager
        manager.cancel(pending)
        val afterCancel = occurencesOfPackage(alarmDump())

        // Proses baru memulihkan dari catatan (yang dilakukan BootReceiver).
        assertTrue(MedicationReminderStore.all(context).any { it.recordId == recordId })
        MedicationReminderScheduler.rescheduleAll(context)

        assertTrue(
            "rescheduleAll harus memasang kembali alarm ke sistem",
            occurencesOfPackage(alarmDump()) > afterCancel
        )
        assertNotNull(pendingIntentOrNull(requestCode))
    }

    @Test
    fun cancelRemovesAlarmAndRecord() {
        MedicationReminderScheduler.schedule(
            context = context,
            recordId = recordId,
            petName = petName,
            medicineName = medicine,
            dose = null,
            time = LocalTime.of(9, 15)
        )
        val requestCode = MedicationReminderStore.requestCode(recordId, medicine)

        MedicationReminderScheduler.cancel(context, recordId, medicine)

        assertNull(pendingIntentOrNull(requestCode))
        assertFalse(MedicationReminderStore.all(context).any { it.recordId == recordId })
    }

    @Test
    fun differentMedicinesOnSameRecordUseDifferentRequestCodes() {
        val first = MedicationReminderStore.requestCode(recordId, "Obat A")
        val second = MedicationReminderStore.requestCode(recordId, "Obat B")

        assertTrue(first != second)
        assertTrue(
            MedicationReminderStore.notificationId(recordId, "Obat A") !=
                MedicationReminderStore.notificationId(recordId, "Obat B")
        )
    }
}
