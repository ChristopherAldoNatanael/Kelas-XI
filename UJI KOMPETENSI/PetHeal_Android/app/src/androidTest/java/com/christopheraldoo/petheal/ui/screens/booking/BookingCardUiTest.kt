package com.christopheraldoo.petheal.ui.screens.booking

import androidx.compose.ui.test.assertIsDisplayed
import androidx.activity.ComponentActivity
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import com.christopheraldoo.petheal.data.model.Booking
import com.christopheraldoo.petheal.data.model.ClinicRef
import com.christopheraldoo.petheal.data.model.Doctor
import com.christopheraldoo.petheal.data.model.Pet
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.theme.PetHealTheme
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test

/**
 * UI test kartu booking (dipakai daftar booking dan tab "Jadwal").
 *
 * Yang dijaga: identitas transaksi (hewan, dokter, klinik, status) tampil
 * tanpa terpotong, dan menekan kartu membuka detail.
 */
class BookingCardUiTest {

    @get:Rule
    val compose = createAndroidComposeRule<ComponentActivity>()

    private val booking = Booking(
        id = 7,
        bookingDate = "2026-12-20",
        bookingTime = "10:00:00",
        status = "confirmed",
        paymentStatus = "paid",
        totalAmount = 250000.0,
        paidAmount = 250000.0,
        pet = Pet(id = 1, name = "Milo", species = "cat"),
        doctor = Doctor(id = 2, name = "drh. Ani"),
        clinic = ClinicRef(id = 3, name = "Klinik Sehat", address = "Jl. Mawar 1")
    )

    private fun setCard(onClick: () -> Unit = {}) {
        compose.setContent {
            PetHealTheme {
                BookingCard(
                    booking = booking,
                    surface = Brand.card,
                    textPrimary = Brand.textPrimary,
                    textSecondary = Brand.textSecondary,
                    onClick = onClick
                )
            }
        }
    }

        @Test
    fun cardShowsPetDoctorAndClinic() {
        setCard()

        compose.onNodeWithTag(BookingTestTags.card(7)).assertIsDisplayed()
        compose.onNodeWithText("Milo · Kucing", substring = true).assertIsDisplayed()
        compose.onNodeWithText("drh. Ani").assertIsDisplayed()
        compose.onNodeWithText("Klinik Sehat").assertIsDisplayed()
    }

        @Test
    fun cardClickOpensDetail() {
        var opened = 0
        setCard { opened++ }

        compose.onNodeWithTag(BookingTestTags.card(7)).performClick()
        compose.waitForIdle()

        assertEquals(1, opened)
    }

        @Test
    fun cardWithoutClinicDoesNotBorrowAnotherClinic() {
        compose.setContent {
            PetHealTheme {
                BookingCard(
                    booking = booking.copy(clinic = null),
                    surface = Brand.card,
                    textPrimary = Brand.textPrimary,
                    textSecondary = Brand.textSecondary,
                    onClick = {}
                )
            }
        }

        compose.onNodeWithText("Klinik Sehat").assertDoesNotExist()
        compose.onNodeWithText("Milo · Kucing", substring = true).assertIsDisplayed()
    }
}
