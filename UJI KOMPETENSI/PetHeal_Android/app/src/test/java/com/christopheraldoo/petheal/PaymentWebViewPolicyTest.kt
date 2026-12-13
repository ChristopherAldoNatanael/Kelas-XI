package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.ui.screens.payment.PaymentWebViewPolicy
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * Regresi untuk audit SEC-06: klasifikasi URL WebView pembayaran.
 *
 * Yang dijaga:
 * - Hanya https + host Midtrans yang dianggap "trusted".
 * - Skema berbahaya diblokir.
 * - Status selesai HANYA dari parameter query eksplisit, bukan kata "success"
 *   yang kebetulan muncul di path/host.
 */
class PaymentWebViewPolicyTest {

    @Test
    fun snapProduksiDanSandboxDipercaya() {
        assertTrue(PaymentWebViewPolicy.isTrustedNavigation("https://app.midtrans.com/snap/v2/some-token"))
        assertTrue(PaymentWebViewPolicy.isTrustedNavigation("https://app.sandbox.midtrans.com/snap/v2/token"))
        assertTrue(PaymentWebViewPolicy.isTrustedNavigation("https://api.midtrans.com/v2/charge"))
    }

    @Test
    fun hostLainDanHttpDitolak() {
        assertFalse(PaymentWebViewPolicy.isTrustedNavigation("https://midtrans.com.evil.example/snap"))
        assertFalse(PaymentWebViewPolicy.isTrustedNavigation("http://app.midtrans.com/snap/v2/token"))
        assertFalse(PaymentWebViewPolicy.isTrustedNavigation("https://evil.example/success"))
        assertFalse(PaymentWebViewPolicy.isTrustedNavigation(null))
        assertFalse(PaymentWebViewPolicy.isTrustedNavigation(""))
    }

    @Test
    fun skemaBerbahayaDiblokir() {
        assertTrue(PaymentWebViewPolicy.isBlockedScheme("javascript:alert(1)"))
        assertTrue(PaymentWebViewPolicy.isBlockedScheme("file:///etc/passwd"))
        assertTrue(PaymentWebViewPolicy.isBlockedScheme("content://com.example/x"))
        assertTrue(PaymentWebViewPolicy.isBlockedScheme("intent://scan/#Intent;scheme=zxing;end"))
        assertFalse(PaymentWebViewPolicy.isBlockedScheme("https://app.midtrans.com/snap/v2/token"))
        // Deeplink dompet digital harus tetap boleh keluar dari WebView.
        assertFalse(PaymentWebViewPolicy.isBlockedScheme("gojek://gopay/pay?x=1"))
        assertFalse(PaymentWebViewPolicy.isBlockedScheme("dana://pay"))
    }

    @Test
    fun halamanFinishMidtransDikenali() {
        assertTrue(PaymentWebViewPolicy.isFinishUrl("https://app.midtrans.com/snap/v2/finish?order_id=BOOKING-1"))
        assertTrue(PaymentWebViewPolicy.isFinishUrl("petheal://payment/finish"))
        assertFalse(PaymentWebViewPolicy.isFinishUrl("https://app.midtrans.com/snap/v2/vtweb/abc"))
        assertFalse(PaymentWebViewPolicy.isFinishUrl("https://evil.example/finish"))
    }

    @Test
    fun statusSettlementHanyaDariParameterEksplisit() {
        assertTrue(
            PaymentWebViewPolicy.isSettledUrl(
                "https://app.midtrans.com/snap/v2/finish?transaction_status=settlement&order_id=BOOKING-1"
            )
        )
        assertTrue(
            PaymentWebViewPolicy.isSettledUrl(
                "https://app.midtrans.com/snap/v2/finish?status_code=200&transaction_status=capture"
            )
        )
        // Kata "success"/"berhasil" di path TIDAK boleh dianggap selesai.
        assertFalse(PaymentWebViewPolicy.isSettledUrl("https://app.midtrans.com/snap/v2/success"))
        assertFalse(PaymentWebViewPolicy.isSettledUrl("https://app.midtrans.com/berhasil"))
        assertFalse(PaymentWebViewPolicy.isSettledUrl("https://app.midtrans.com/finish"))
        // Pending bukan selesai.
        assertFalse(
            PaymentWebViewPolicy.isSettledUrl(
                "https://app.midtrans.com/snap/v2/finish?transaction_status=pending"
            )
        )
    }

    @Test
    fun parameterDiambilDenganBenar() {
        val url = "https://app.midtrans.com/snap/v2/finish" +
            "?order_id=BOOKING-77-1734000000000&transaction_status=settlement&payment_type=qris"
        assertEquals("settlement", PaymentWebViewPolicy.transactionStatus(url))
        assertEquals("BOOKING-77-1734000000000", PaymentWebViewPolicy.orderId(url))
        assertEquals("qris", PaymentWebViewPolicy.paymentType(url))
    }

    @Test
    fun parameterTerEncodeTetapTerbaca() {
        val url = "https://app.midtrans.com/snap/v2/finish?order_id=BOOKING-1%2D2&transaction_status=settlement"
        assertEquals("BOOKING-1-2", PaymentWebViewPolicy.orderId(url))
    }

    @Test
    fun urlKosongAman() {
        assertFalse(PaymentWebViewPolicy.isSettledUrl(null))
        assertFalse(PaymentWebViewPolicy.isFinishUrl(""))
        assertEquals(null, PaymentWebViewPolicy.transactionStatus(null))
    }
}
