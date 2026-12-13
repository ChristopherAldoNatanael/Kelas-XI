package com.christopheraldoo.petheal.ui.screens.payment

import androidx.compose.ui.test.assertIsDisplayed
import androidx.activity.ComponentActivity
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import com.christopheraldoo.petheal.data.model.Booking
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.theme.PetHealTheme
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test

/**
 * UI test hasil pembayaran.
 *
 * Yang dijaga: status `pending`/gagal TIDAK boleh tampil seperti sukses, dan
 * membuka layar ini tidak pernah menandai pembayaran lunas sendiri — status
 * tetap berasal dari `status` yang dikirim backend.
 */
class PaymentResultUiTest {

    @get:Rule
    val compose = createAndroidComposeRule<ComponentActivity>()

    private val booking = Booking(
        id = 42,
        bookingDate = "2026-12-20",
        bookingTime = "10:00:00",
        status = "confirmed",
        paymentStatus = "paid",
        totalAmount = 150000.0,
        paidAmount = 150000.0
    )

    private fun setResult(status: String, message: String = "Status dari server") {
        compose.setContent {
            PetHealTheme {
                PaymentResultScreen(
                    orderId = "ORDER-42",
                    status = status,
                    message = message,
                    booking = booking,
                    clinicName = "Klinik Sehat",
                    clinicAddress = "Jl. Mawar 1",
                    clinicColor = null,
                    medicalRecord = null,
                    paymentMethodLabel = "QRIS",
                    bookingId = 42,
                    onRefreshBooking = {},
                    onNavigateToBookings = {},
                    onNavigateBack = {}
                )
            }
        }
    }

        @Test
    fun successStatusShowsSuccessHeadline() {
        setResult("success")
        compose.onNodeWithTag(PaymentTestTags.Headline).assertIsDisplayed()
        compose.onNodeWithText("Pembayaran berhasil").assertIsDisplayed()
        compose.onNodeWithText("ORDER-42").assertIsDisplayed()
    }

        @Test
    fun pendingStatusNeverShowsSuccessHeadline() {
        setResult("pending")
        compose.onNodeWithText("Menunggu penyelesaian").assertIsDisplayed()
        compose.onNodeWithText("Pembayaran berhasil").assertDoesNotExist()
    }

        @Test
    fun failedStatusShowsNotSuccessfulHeadline() {
        setResult("failed")
        compose.onNodeWithText("Pembayaran belum berhasil").assertIsDisplayed()
        compose.onNodeWithText("Pembayaran berhasil").assertDoesNotExist()
    }

        @Test
    fun unknownStatusTreatedAsNotSuccessful() {
        setResult("weird_status_from_url")
        compose.onNodeWithText("Pembayaran belum berhasil").assertIsDisplayed()
        compose.onNodeWithText("Pembayaran berhasil").assertDoesNotExist()
    }

        @Test
    fun primaryActionNavigatesToBookings() {
        var bookings = 0
        compose.setContent {
            PetHealTheme {
                PaymentResultScreen(
                    orderId = "ORDER-42",
                    status = "success",
                    message = "",
                    booking = booking,
                    clinicName = null,
                    clinicAddress = null,
                    clinicColor = null,
                    medicalRecord = null,
                    paymentMethodLabel = null,
                    bookingId = 42,
                    onRefreshBooking = {},
                    onNavigateToBookings = { bookings++ },
                    onNavigateBack = {}
                )
            }
        }

        compose.onNodeWithTag(PaymentTestTags.PrimaryAction).performClick()
        compose.waitForIdle()

        assertEquals(1, bookings)
    }

        @Test
    fun errorScreenShowsMessageAndForwardsActions() {
        var retries = 0
        var backs = 0
        compose.setContent {
            PetHealTheme {
                PaymentErrorScreen(
                    title = "Pembayaran gagal",
                    subtitle = "Transaksi dibatalkan",
                    error = "Midtrans menolak transaksi",
                    onRetry = { retries++ },
                    onNavigateBack = { backs++ },
                    textPrimary = Brand.textPrimary,
                    textSecondary = Brand.textSecondary
                )
            }
        }

        compose.onNodeWithText("Midtrans menolak transaksi").assertIsDisplayed()
        compose.onNodeWithTag(PaymentTestTags.Retry).performClick()
        compose.onNodeWithTag(PaymentTestTags.Back).performClick()
        compose.waitForIdle()

        assertEquals(1, retries)
        assertEquals(1, backs)
    }
}
