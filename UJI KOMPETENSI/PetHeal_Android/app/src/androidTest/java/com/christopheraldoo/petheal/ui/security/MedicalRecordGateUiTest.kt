package com.christopheraldoo.petheal.ui.security

import androidx.compose.foundation.layout.Box
import androidx.compose.material3.Text
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.test.assertIsDisplayed
import androidx.activity.ComponentActivity
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import com.christopheraldoo.petheal.ui.theme.PetHealTheme
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test

/**
 * UI test gerbang rekam medis (audit SEC-03).
 *
 * Yang dijaga: konten sensitif TIDAK PERNAH dirender sebelum sesi dibuka.
 * Test memanggil [MedicalRecordGateContent] langsung (stateless) sehingga
 * tidak butuh Hilt, sensor sidik jari, atau backend.
 */
class MedicalRecordGateUiTest {

    @get:Rule
    val compose = createAndroidComposeRule<ComponentActivity>()

    private val secret = "Diagnosis: dermatitis alergi"

    private fun setContent(state: MedicalRecordGateUiState, onUnlock: () -> Unit = {}) {
        compose.setContent {
            PetHealTheme {
                MedicalRecordGateContent(state = state, onUnlock = onUnlock) {
                    Box(Modifier.testTag(MedicalRecordGateTags.Content)) {
                        Text(secret)
                    }
                }
            }
        }
    }

        @Test
    fun unknownLockStateRendersNeitherContentNorLock() {
        setContent(MedicalRecordGateUiState(loading = true))

        compose.onNodeWithTag(MedicalRecordGateTags.Loading).assertIsDisplayed()
        compose.onNodeWithTag(MedicalRecordGateTags.Locked).assertDoesNotExist()
        compose.onNodeWithTag(MedicalRecordGateTags.Content).assertDoesNotExist()
        compose.onNodeWithText(secret).assertDoesNotExist()
    }

        @Test
    fun lockedHidesDiagnosisAndShowsUnlockButton() {
        setContent(
            MedicalRecordGateUiState(loading = false, locked = true, canAuthenticate = true)
        )

        compose.onNodeWithTag(MedicalRecordGateTags.Locked).assertIsDisplayed()
        compose.onNodeWithTag(MedicalRecordGateTags.UnlockButton).assertIsDisplayed()
        // Inti kontrol keamanan: teks rekam medis tidak boleh ada di tree.
        compose.onNodeWithText(secret).assertDoesNotExist()
        compose.onNodeWithTag(MedicalRecordGateTags.Content).assertDoesNotExist()
    }

        @Test
    fun lockedWithoutBiometricDoesNotOfferButton() {
        setContent(
            MedicalRecordGateUiState(loading = false, locked = true, canAuthenticate = false)
        )

        compose.onNodeWithTag(MedicalRecordGateTags.UnlockButton).assertDoesNotExist()
        compose.onNodeWithText("Rekam medis terkunci").assertIsDisplayed()
        compose.onNodeWithText(secret).assertDoesNotExist()
    }

        @Test
    fun unlockButtonTriggersAuthentication() {
        var unlocks = 0
        setContent(
            MedicalRecordGateUiState(loading = false, locked = true, canAuthenticate = true),
            onUnlock = { unlocks++ }
        )

        compose.onNodeWithTag(MedicalRecordGateTags.UnlockButton).performClick()
        compose.waitForIdle()

        assertEquals(1, unlocks)
    }

        @Test
    fun unlockedShowsContentAndRemovesLock() {
        setContent(
            MedicalRecordGateUiState(loading = false, locked = false, canAuthenticate = true)
        )

        compose.onNodeWithTag(MedicalRecordGateTags.Content).assertIsDisplayed()
        compose.onNodeWithText(secret).assertIsDisplayed()
        compose.onNodeWithTag(MedicalRecordGateTags.Locked).assertDoesNotExist()
    }

        @Test
    fun disabledLockShowsContent() {
        setContent(
            MedicalRecordGateUiState(loading = false, locked = false, canAuthenticate = false)
        )

        compose.onNodeWithText(secret).assertIsDisplayed()
        compose.onNodeWithTag(MedicalRecordGateTags.UnlockButton).assertDoesNotExist()
    }

    /**
     * Kegagalan verifikasi (sidik jari tidak dikenali, kunci terkunci, sensor
     * sibuk) harus terlihat pengguna. Sebelumnya callback gagal tidak melakukan
     * apa pun sehingga tombol tampak "tidak berfungsi".
     */
        @Test
    fun authenticationErrorIsShownAndContentStaysHidden() {
        setContent(
            MedicalRecordGateUiState(
                loading = false,
                locked = true,
                canAuthenticate = true,
                errorMessage = "Sidik jari tidak dikenali. Coba lagi."
            )
        )

        compose.onNodeWithTag(MedicalRecordGateTags.Error).assertIsDisplayed()
        compose.onNodeWithText("Coba lagi").assertIsDisplayed()
        compose.onNodeWithText(secret).assertDoesNotExist()
        compose.onNodeWithTag(MedicalRecordGateTags.Content).assertDoesNotExist()
    }

    /**
     * Tidak ada sidik jari/PIN terdaftar: gerbang menampilkan panduan +
     * tautan pengaturan keamanan, dan tetap TIDAK merender rekam medis.
     */
        @Test
    fun missingEnrollmentShowsGuidanceWithoutUnlocking() {
        val guidance = "Belum ada sidik jari yang terdaftar di perangkat ini."

        setContent(
            MedicalRecordGateUiState(
                loading = false,
                locked = true,
                canAuthenticate = false,
                availabilityMessage = guidance
            )
        )

        compose.onNodeWithText(guidance).assertIsDisplayed()
        compose.onNodeWithTag(MedicalRecordGateTags.SettingsButton).assertIsDisplayed()
        compose.onNodeWithTag(MedicalRecordGateTags.UnlockButton).assertDoesNotExist()
        compose.onNodeWithText(secret).assertDoesNotExist()
    }
}
