package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.service.MedicationReminderScheduler
import com.christopheraldoo.petheal.service.MedicationReminderStore
import com.christopheraldoo.petheal.service.MedicationReminderStore.Reminder
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotEquals
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * Regresi untuk audit FUN-03/FUN-04: catatan pengingat obat lokal.
 *
 * Penyimpanan diuji tanpa Android karena serialisasi/ID dipisah dari
 * SharedPreferences.
 */
class MedicationReminderStoreTest {

    private val paracetamol = Reminder(
        recordId = 12,
        petName = "Milo",
        medicineName = "Paracetamol",
        dose = "0.5 ml",
        hour = 8,
        minute = 30
    )

    private val antibiotic = Reminder(
        recordId = 12,
        petName = "Milo",
        medicineName = "Amoxicillin",
        dose = null,
        hour = 20,
        minute = 0
    )

    @Test
    fun encodeLaluDecodeMengembalikanDataYangSama() {
        val json = MedicationReminderStore.encode(listOf(paracetamol, antibiotic))
        val decoded = MedicationReminderStore.decode(json)

        assertEquals(2, decoded.size)
        assertEquals(paracetamol, decoded[0])
        assertEquals(antibiotic, decoded[1])
        // Dosis null harus tetap null (bukan string "null").
        assertEquals(null, decoded[1].dose)
    }

    @Test
    fun jsonRusakMenghasilkanDaftarKosong() {
        assertEquals(emptyList<Reminder>(), MedicationReminderStore.decode("{bukan json"))
        assertEquals(emptyList<Reminder>(), MedicationReminderStore.decode(null))
        assertEquals(emptyList<Reminder>(), MedicationReminderStore.decode(""))
    }

    @Test
    fun entriTidakValidDilewati() {
        val json = """[{"record_id":0,"medicine_name":"Tanpa resep"},{"record_id":5,"medicine_name":"Valid","hour":7,"minute":15}]"""
        val decoded = MedicationReminderStore.decode(json)
        assertEquals(1, decoded.size)
        assertEquals("Valid", decoded.first().medicineName)
    }

    @Test
    fun jamDanMenitDibatasiKeRentangSah() {
        val json = """[{"record_id":3,"medicine_name":"Obat","hour":99,"minute":-5}]"""
        val decoded = MedicationReminderStore.decode(json).single()
        assertEquals(23, decoded.hour)
        assertEquals(0, decoded.minute)
    }

    @Test
    fun duaObatDalamSatuResepTidakSalingMenimpa() {
        val idA = MedicationReminderStore.notificationId(12, "Paracetamol")
        val idB = MedicationReminderStore.notificationId(12, "Amoxicillin")
        assertNotEquals(idA, idB)

        // Stabil: dipanggil ulang menghasilkan id yang sama.
        assertEquals(idA, MedicationReminderStore.notificationId(12, "Paracetamol"))
    }

    @Test
    fun requestCodeAlarmUnikPerObat() {
        val a = MedicationReminderStore.requestCode(12, "Paracetamol")
        val b = MedicationReminderStore.requestCode(12, "Amoxicillin")
        assertNotEquals(a, b)
        assertTrue(a > 0 && b > 0)
    }

    @Test
    fun penjadwalTersediaUntukPemulihanSetelahReboot() {
        // Kompilasi menjamin MedicationReminderScheduler.rescheduleAll(context)
        // ada; pengujian perilaku alarm membutuhkan perangkat (instrumented).
        assertTrue(MedicationReminderScheduler::class.java.declaredMethods.any { it.name == "rescheduleAll" })
    }
}
