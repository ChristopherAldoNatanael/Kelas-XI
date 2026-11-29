package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.util.medicalRecordPdfFileName
import com.christopheraldoo.petheal.util.vaccinationCertificateFileName
import org.junit.Assert.assertNotEquals
import org.junit.Assert.assertTrue
import org.junit.Test
import java.util.Date

/**
 * Nama berkas harus unik per unduhan dan tetap mudah dikenali.
 *
 * Ini yang membuat berkas muncul sebagai entri baru di pemilih berkas
 * WhatsApp/email, bukan menimpa nama lama.
 */
class MedicalRecordPdfNameTest {

    @Test
    fun `name uses sanitized pet name and pdf extension`() {
        val name = medicalRecordPdfFileName(42, "Mochi QA", Date(0))

        assertTrue(name.startsWith("RekamMedis-Mochi-QA-"))
        assertTrue(name.endsWith(".pdf"))
    }

    @Test
    fun `different download times produce different names`() {
        val first = medicalRecordPdfFileName(42, "Mochi QA", Date(0))
        val second = medicalRecordPdfFileName(42, "Mochi QA", Date(60_000))

        assertNotEquals(first, second)
    }

    @Test
    fun `vaccination certificate name is unique and readable`() {
        val name = vaccinationCertificateFileName(9, "Mochi QA", Date(0))

        assertTrue(name.startsWith("SertifikatVaksin-Mochi-QA-"))
        assertTrue(name.endsWith(".pdf"))
        assertNotEquals(
            name,
            vaccinationCertificateFileName(9, "Mochi QA", Date(60_000))
        )
    }

    @Test
    fun `empty or unsafe pet name falls back to record id`() {
        assertTrue(medicalRecordPdfFileName(77, null, Date(0)).startsWith("RekamMedis-Rekam-77-"))
        assertTrue(medicalRecordPdfFileName(77, "   ", Date(0)).startsWith("RekamMedis-Rekam-77-"))
        assertTrue(medicalRecordPdfFileName(77, "Buddy / Max", Date(0)).startsWith("RekamMedis-Buddy-Max-"))
    }
}
