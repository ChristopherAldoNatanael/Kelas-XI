package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.data.model.BookingPaymentStatusData
import com.christopheraldoo.petheal.ui.screens.payment.PaymentIntent
import com.christopheraldoo.petheal.ui.screens.payment.bookingTargetReached
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * Regresi: status booking `dp_paid`/`partial` berarti "sudah pernah bayar",
 * BUKAN "tagihan lunas". Halaman pelunasan tidak boleh langsung dianggap
 * sukses hanya karena DP sudah masuk — user masih harus membayar sisanya.
 */
class PaymentSettlementTest {

    private fun status(
        paymentStatus: String,
        total: Double,
        dp: Double,
        paid: Double,
        remaining: Double
    ) = BookingPaymentStatusData(
        id = 1,
        paymentType = "dp",
        paymentStatus = paymentStatus,
        totalAmount = total,
        dpAmount = dp,
        paidAmount = paid,
        remainingAmount = remaining
    )

    /** DP sudah masuk, sisa 70.000 belum dibayar. */
    private val dpPaid = status("dp_paid", 100_000.0, 30_000.0, 30_000.0, 70_000.0)

    /** Sisa sudah dilunasi. */
    private val fullyPaid = status("paid", 100_000.0, 30_000.0, 100_000.0, 0.0)

    @Test
    fun remaining_payment_is_not_success_only_because_dp_was_paid() {
        assertFalse(bookingTargetReached(PaymentIntent.REMAINING, dpPaid))
    }

    @Test
    fun remaining_payment_is_success_when_nothing_is_left_to_pay() {
        assertTrue(bookingTargetReached(PaymentIntent.REMAINING, fullyPaid))
    }

    @Test
    fun partial_status_is_not_success_for_remaining_payment() {
        val partial = status("partial", 100_000.0, 30_000.0, 40_000.0, 60_000.0)
        assertFalse(bookingTargetReached(PaymentIntent.REMAINING, partial))
    }

    @Test
    fun dp_payment_is_success_once_dp_is_recorded() {
        assertTrue(bookingTargetReached(PaymentIntent.DP, dpPaid))
        assertFalse(bookingTargetReached(PaymentIntent.DP, status("pending", 100_000.0, 30_000.0, 0.0, 100_000.0)))
    }

    @Test
    fun full_payment_is_not_success_while_balance_remains() {
        assertFalse(bookingTargetReached(PaymentIntent.FULL, dpPaid))
        assertTrue(bookingTargetReached(PaymentIntent.FULL, fullyPaid))
    }

    @Test
    fun medical_extra_payment_never_uses_booking_status_as_success() {
        assertFalse(bookingTargetReached(PaymentIntent.MEDICAL, dpPaid))
        assertFalse(bookingTargetReached(PaymentIntent.MEDICAL, fullyPaid))
    }

    @Test
    fun unknown_intent_keeps_legacy_behavior() {
        assertTrue(bookingTargetReached(null, dpPaid))
        assertFalse(bookingTargetReached(null, status("pending", 100_000.0, 30_000.0, 0.0, 100_000.0)))
    }
}
