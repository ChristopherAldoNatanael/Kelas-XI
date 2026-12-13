package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.ui.screens.booking.BookingSubmitPolicy
import com.christopheraldoo.petheal.ui.security.MedicalRecordAccessSession
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * Regresi untuk audit FUN-01 dan SEC-03.
 *
 * Sebelum perbaikan:
 * - tombol booking tetap aktif saat `isLoading` (dua POST /bookings mungkin),
 * - status "sudah dibuka" rekam medis hanya hidup di dalam satu layar sehingga
 *   jalur lain melewati biometrik.
 */
class BookingSubmitPolicyTest {

    @Test
    fun tombolAktifHanyaSaatSyaratTerpenuhiDanTidakSibuk() {
        assertTrue(BookingSubmitPolicy.isButtonEnabled(canProceed = true, isLoading = false, isCreated = false))
        assertFalse(BookingSubmitPolicy.isButtonEnabled(canProceed = false, isLoading = false, isCreated = false))
        assertFalse(BookingSubmitPolicy.isButtonEnabled(canProceed = true, isLoading = true, isCreated = false))
        assertFalse(BookingSubmitPolicy.isButtonEnabled(canProceed = true, isLoading = false, isCreated = true))
    }

    @Test
    fun permintaanKeduaDiabaikanSaatMasihBerjalanAtauSudahDibuat() {
        assertTrue(BookingSubmitPolicy.shouldIgnoreSubmit(isLoading = true, isCreated = false))
        assertTrue(BookingSubmitPolicy.shouldIgnoreSubmit(isLoading = false, isCreated = true))
        assertFalse(BookingSubmitPolicy.shouldIgnoreSubmit(isLoading = false, isCreated = false))
    }

    @Test
    fun sesiRekamMedisTerbukaSetelahSatuKaliAutentikasi() {
        MedicalRecordAccessSession.lock()
        assertFalse(MedicalRecordAccessSession.isUnlocked())

        MedicalRecordAccessSession.unlock()
        assertTrue(MedicalRecordAccessSession.isUnlocked())

        // Logout / sesi kedaluwarsa harus menutupnya kembali.
        MedicalRecordAccessSession.lock()
        assertFalse(MedicalRecordAccessSession.isUnlocked())
    }
}
