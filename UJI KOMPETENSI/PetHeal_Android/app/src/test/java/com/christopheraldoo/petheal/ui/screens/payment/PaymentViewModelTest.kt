package com.christopheraldoo.petheal.ui.screens.payment

import com.christopheraldoo.petheal.data.model.Booking
import com.christopheraldoo.petheal.data.model.SnapTokenData
import com.christopheraldoo.petheal.data.model.User
import com.christopheraldoo.petheal.data.repository.PaymentRepository
import com.christopheraldoo.petheal.data.repository.Result
import io.mockk.coEvery
import io.mockk.coVerify
import io.mockk.mockk
import io.mockk.spyk
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.StandardTestDispatcher
import kotlinx.coroutines.test.advanceUntilIdle
import kotlinx.coroutines.test.resetMain
import kotlinx.coroutines.test.runCurrent
import kotlinx.coroutines.test.runTest
import kotlinx.coroutines.test.setMain
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test

/**
 * Perilaku PaymentViewModel.
 *
 * Aturan yang dijaga: aplikasi TIDAK PERNAH menyimpulkan pembayaran lunas dari
 * URL atau dari klik pengguna. Status akhir hanya boleh berasal dari status
 * transaksi yang dipetakan server/Midtrans.
 *
 * `PaymentRepository` dipalsukan dengan `spyk` di atas instance nyata sehingga
 * fungsi pemetaan status (`mapTransactionStatus`, `isPaymentSuccessful`)
 * dijalankan oleh KODE PRODUKSI, bukan oleh stub tes.
 */
@OptIn(ExperimentalCoroutinesApi::class)
class PaymentViewModelTest {

    private val dispatcher = StandardTestDispatcher()
    private val repository = spyk(PaymentRepository(mockk(relaxed = true)))

    private val booking = Booking(
        id = 88,
        bookingDate = "2026-12-20",
        bookingTime = "09:00",
        status = "pending",
        totalAmount = 300000.0,
        dpAmount = 150000.0
    )
    private val user = User(id = 7, name = "Rani", email = "rani@contoh.test", phone = "0812")

    private fun newViewModel() = PaymentViewModel(repository)

    private fun initiate(vm: PaymentViewModel, amount: Double = 300000.0) {
        vm.initiatePayment(
            booking = booking,
            user = user,
            isDpPayment = false,
            totalAmount = amount,
            bookingId = booking.id!!
        )
    }

    @Before
    fun setUp() {
        Dispatchers.setMain(dispatcher)
        coEvery { repository.checkPaymentPreflight() } returns Result.Error("preflight belum siap")
    }

    @After
    fun tearDown() {
        Dispatchers.resetMain()
    }

    @Test
    fun tokenCreatedExposesSnapUrlAndClearsSpinner() = runTest(dispatcher) {
        coEvery { repository.createSnapToken(any()) } returns Result.Success(
            SnapTokenData(
                token = "snap-token",
                redirectUrl = "https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token",
                transactionId = "trx-1",
                orderId = "BOOKING-88-SERVER"
            )
        )

        val vm = newViewModel()
        initiate(vm)
        advanceUntilIdle()

        val state = vm.uiState.value
        assertFalse(state.isLoading)
        assertEquals("snap-token", state.snapToken)
        assertNotNull(state.snapRedirectUrl)
        // Order id dari backend yang dipakai, bukan id yang dibuat lokal.
        assertEquals("BOOKING-88-SERVER", state.orderId)
        assertNull(state.error)
        assertFalse("token dibuat ≠ pembayaran lunas", state.isPaymentCompleted)
    }

    @Test
    fun preflightFailureDoesNotBlockPayment() = runTest(dispatcher) {
        // Preflight adalah informasi; penolakan routing muncul dari Snap.
        coEvery { repository.createSnapToken(any()) } returns Result.Success(
            SnapTokenData(token = "snap-token", orderId = "ORDER-1")
        )

        val vm = newViewModel()
        initiate(vm)
        advanceUntilIdle()

        assertEquals("snap-token", vm.uiState.value.snapToken)
        assertNull(vm.uiState.value.error)
    }

    @Test
    fun tokenErrorShowsMessageAndNeverMarksPaid() = runTest(dispatcher) {
        coEvery { repository.createSnapToken(any()) } returns
            Result.Error("Gagal menyiapkan pembayaran. Coba lagi.")

        val vm = newViewModel()
        initiate(vm)
        advanceUntilIdle()

        val state = vm.uiState.value
        assertEquals("Gagal menyiapkan pembayaran. Coba lagi.", state.error)
        assertNull(state.snapToken)
        assertFalse(state.isPaymentCompleted)
        assertFalse(state.isLoading)
    }

    @Test
    fun duplicateInitiationCreatesOnlyOneSnapToken() = runTest(dispatcher) {
        val gate = CompletableDeferred<Unit>()
        coEvery { repository.createSnapToken(any()) } coAnswers {
            gate.await()
            Result.Success(SnapTokenData(token = "snap-token", orderId = "ORDER-1"))
        }

        val vm = newViewModel()
        initiate(vm)
        runCurrent()
        assertTrue(vm.uiState.value.isLoading)

        initiate(vm)
        initiate(vm)
        gate.complete(Unit)
        advanceUntilIdle()

        coVerify(exactly = 1) { repository.createSnapToken(any()) }
    }

    @Test
    fun settlementFromMidtransIsReportedAsSuccess() = runTest(dispatcher) {
        coEvery { repository.syncBookingPaymentStatus(any()) } returns Result.Error("offline")

        val vm = newViewModel()
        vm.handlePaymentResult(
            orderId = "ORDER-1",
            transactionStatus = "settlement",
            paymentType = "qris",
            bookingId = 88
        )
        advanceUntilIdle()

        val state = vm.uiState.value
        assertTrue(state.isPaymentCompleted)
        assertEquals("success", state.paymentResult?.status)
        assertEquals("ORDER-1", state.paymentResult?.orderId)
    }

    @Test
    fun pendingFromMidtransStaysPendingWhenServerStillPending() = runTest(dispatcher) {
        coEvery { repository.getBookingPaymentStatus(88) } returns
            Result.Error("belum tercatat")
        coEvery { repository.getTransactionStatus(any()) } returns
            Result.Error("belum tersedia")

        val vm = newViewModel()
        vm.handlePaymentResult(
            orderId = "ORDER-1",
            transactionStatus = "pending",
            paymentType = "bank_transfer",
            bookingId = 88
        )
        advanceUntilIdle()

        val state = vm.uiState.value
        assertEquals("pending", state.paymentResult?.status)
        assertFalse("pending tidak boleh tampil sebagai lunas", state.isPaymentCanceled)
    }

    @Test
    fun denyAndExpireAreMappedToFailed() = runTest(dispatcher) {
        val vm = newViewModel()
        vm.handlePaymentResult(
            orderId = "ORDER-1",
            transactionStatus = "deny",
            paymentType = "credit_card",
            bookingId = 88
        )
        advanceUntilIdle()
        assertEquals("failed", vm.uiState.value.paymentResult?.status)

        val expired = newViewModel()
        expired.handlePaymentResult(
            orderId = "ORDER-2",
            transactionStatus = "expire",
            paymentType = null,
            bookingId = 88
        )
        advanceUntilIdle()
        assertEquals("failed", expired.uiState.value.paymentResult?.status)
    }

    @Test
    fun userCancelIsFlaggedAndNotCountedAsCompletedPayment() = runTest(dispatcher) {
        val vm = newViewModel()
        vm.cancelPayment()

        assertTrue(vm.uiState.value.isPaymentCanceled)
        assertFalse(vm.uiState.value.isPaymentCompleted)
    }

    @Test
    fun unknownStatusNeverBecomesSuccess() = runTest(dispatcher) {
        coEvery { repository.getTransactionStatus(any()) } returns
            Result.Error("tidak ada status")

        val vm = newViewModel()
        vm.handlePaymentResult(
            orderId = "ORDER-9",
            transactionStatus = "status_aneh",
            paymentType = null,
            bookingId = null
        )
        advanceUntilIdle()

        val state = vm.uiState.value
        // Status tak dikenal → server ditanya ulang; bila tetap tidak jelas,
        // hasil akhirnya "failed" (dengan pesan untuk memeriksa daftar booking),
        // bukan "success".
        assertEquals("failed", state.paymentResult?.status)
        assertTrue(state.isPaymentCompleted)
    }

    @Test
    fun snapTokenOlderThanSafetyWindowIsRenewed() {
        val now = 1_700_000_000_000L
        val fresh = PaymentUiState(
            snapToken = "snap-token",
            snapCreatedAtMillis = now - 5 * 60 * 1000L
        )
        val almostExpired = fresh.copy(snapCreatedAtMillis = now - 26 * 60 * 1000L)

        assertFalse("token 5 menit belum perlu diperbarui", snapNeedsRenewal(fresh, now))
        assertTrue("token 26 menit mendekati kedaluwarsa", snapNeedsRenewal(almostExpired, now))
    }

    @Test
    fun renewalIsSkippedWhenPaymentAlreadyFinishedOrHasNoToken() {
        val now = 1_700_000_000_000L
        val base = PaymentUiState(
            snapToken = "snap-token",
            snapCreatedAtMillis = now - 60 * 60 * 1000L
        )

        assertFalse("tanpa token tidak ada yang perlu diperbarui", snapNeedsRenewal(PaymentUiState(), now))
        assertFalse(
            "pembayaran selesai tidak boleh memicu token baru",
            snapNeedsRenewal(base.copy(isPaymentCompleted = true), now)
        )
        assertFalse(
            "pembayaran dibatalkan tidak boleh memicu token baru",
            snapNeedsRenewal(base.copy(isPaymentCanceled = true), now)
        )
    }
}
