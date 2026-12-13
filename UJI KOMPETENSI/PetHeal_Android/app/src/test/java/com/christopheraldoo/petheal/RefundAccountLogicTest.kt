package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.data.model.BankDto
import com.christopheraldoo.petheal.data.model.RefundAccountBankDto
import com.christopheraldoo.petheal.data.model.RefundAccountData
import com.christopheraldoo.petheal.data.model.ValidationData
import com.christopheraldoo.petheal.ui.screens.profile.RefundAccountUiState
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * Aturan layar rekening refund yang tidak boleh berubah:
 * batas panjang mengikuti bank, validasi hanya berlaku untuk input yang sama,
 * simpan wajib konfirmasi kepemilikan, dan tidak ada klaim verifikasi bank.
 */
class RefundAccountLogicTest {

    private val bca = BankDto(
        code = "bca",
        name = "Bank Central Asia (BCA)",
        shortName = "BCA",
        category = "swasta_nasional",
        categoryLabel = "Bank swasta nasional",
        minLength = 10,
        maxLength = 10,
        lengthLabel = "10 digit",
        ruleStatus = "fallback",
        ruleLabel = "Kebijakan format internal PetHeal"
    )

    private val bpd = BankDto(
        code = "bpd",
        name = "Bank Pembangunan Daerah",
        shortName = "BPD",
        minLength = 6,
        maxLength = 20,
        lengthLabel = "6–20 digit"
    )

    private fun validation(holder: String = "Budi Santoso", matches: Boolean = true) = ValidationData(
        valid = true,
        bank = bca,
        accountNumberMasked = "••••••7890",
        accountHolderName = holder,
        nameMatchesProfile = matches
    )

    @Test
    fun petunjukPanjangMengikutiBank() {
        assertEquals("10 digit", bca.lengthHint)
        assertEquals("6–20 digit", bpd.lengthHint)
        assertTrue(bca.usesFallbackRule)
        assertEquals("BC", bca.initials)
    }

    @Test
    fun panjangNomorDiperiksaSesuaiBankTerpilih() {
        assertNull(
            RefundAccountUiState(selectedBank = bca, accountNumber = "1234567890", holderName = "Budi")
                .localNumberError
        )
        assertEquals(
            "Nomor rekening BCA harus 10 digit.",
            RefundAccountUiState(selectedBank = bca, accountNumber = "123456789012", holderName = "Budi")
                .localNumberError
        )
    }

    @Test
    fun bankBerbedaBolehPanjangBerbeda() {
        val ok = RefundAccountUiState(selectedBank = bpd, accountNumber = "123456789012", holderName = "Budi")
        assertNull(ok.localNumberError)

        val short = RefundAccountUiState(selectedBank = bpd, accountNumber = "12345", holderName = "Budi")
        assertEquals("Nomor rekening BPD harus 6–20 digit.", short.localNumberError)
    }

    @Test
    fun tombolPeriksaButuhBankNomorDanNama() {
        assertFalse(RefundAccountUiState(selectedBank = null, accountNumber = "").canValidate)
        assertFalse(RefundAccountUiState(selectedBank = bca, accountNumber = "12345", holderName = "Budi").canValidate)
        assertFalse(RefundAccountUiState(selectedBank = bca, accountNumber = "1234567890", holderName = "").canValidate)
        assertTrue(RefundAccountUiState(selectedBank = bca, accountNumber = "1234567890", holderName = "Budi").canValidate)
    }

    @Test
    fun simpanButuhHasilValidasiInputYangSamaDanKonfirmasiKepemilikan() {
        val state = RefundAccountUiState(
            selectedBank = bca,
            accountNumber = "1234567890",
            holderName = "Budi Santoso",
            validation = validation(),
            checkedBankCode = "bca",
            checkedNumber = "1234567890",
            checkedHolder = "Budi Santoso",
            ownershipConfirmed = false
        )

        assertTrue(state.validationMatchesInput)
        assertFalse(state.canSave)

        assertTrue(state.copy(ownershipConfirmed = true).canSave)

        // Nomor diubah setelah validasi → hasil lama tidak berlaku.
        val edited = state.copy(accountNumber = "1234567899", ownershipConfirmed = true)
        assertFalse(edited.validationMatchesInput)
        assertFalse(edited.canSave)

        // Bank diganti setelah validasi.
        assertFalse(state.copy(selectedBank = bpd, ownershipConfirmed = true).validationMatchesInput)
    }

    @Test
    fun peringatanNamaHanyaMunculSaatValidasiCocok() {
        val mismatch = validation(matches = false).copy(nameWarning = "Nama berbeda dari profil.")
        val state = RefundAccountUiState(
            selectedBank = bca,
            accountNumber = "1234567890",
            holderName = "Nama Berbeda",
            validation = mismatch,
            checkedBankCode = "bca",
            checkedNumber = "1234567890",
            checkedHolder = "Nama Berbeda"
        )

        assertTrue(state.showNameWarning)

        val edited = state.copy(accountNumber = "1234567899")
        assertFalse(edited.showNameWarning)
    }

    @Test
    fun rekeningTersimpanDanStatusTidakMengklaimVerifikasiBank() {
        val account = RefundAccountData(
            id = 7,
            bank = RefundAccountBankDto(bankCode = "bca", bankName = "BCA", shortName = "BCA"),
            accountNumberMasked = "••••••7890",
            accountHolderName = "Budi Santoso",
            verificationStatus = "format_valid_unverified",
            verificationStatusLabel = "Format sesuai, belum diverifikasi bank",
            isPrimary = true
        )

        val state = RefundAccountUiState(accounts = listOf(account))
        assertTrue(state.hasAccounts)
        assertEquals(7L, state.primaryAccount?.id)
        assertTrue(account.verificationStatusLabel.orEmpty().contains("belum diverifikasi"))
    }

    @Test
    fun modeUbahTidakMengisiNomorDariDataTersamar() {
        val state = RefundAccountUiState(editingId = 12, holderName = "Budi")

        assertTrue(state.isEditing)
        assertTrue(state.accountNumber.isEmpty())
        assertFalse(state.canValidate)
    }
}
