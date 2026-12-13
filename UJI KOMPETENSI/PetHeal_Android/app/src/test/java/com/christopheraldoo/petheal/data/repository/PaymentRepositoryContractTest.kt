package com.christopheraldoo.petheal.data.repository

import com.christopheraldoo.petheal.data.model.ItemDetail
import com.christopheraldoo.petheal.data.model.SnapTokenRequest
import com.christopheraldoo.petheal.data.model.SnapTokenResponse
import com.christopheraldoo.petheal.data.model.TransactionDetails
import com.christopheraldoo.petheal.data.model.TransactionStatusResponse
import com.christopheraldoo.petheal.data.remote.ApiService
import java.lang.reflect.Proxy
import kotlinx.coroutines.test.runTest
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.ResponseBody.Companion.toResponseBody
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test
import retrofit2.Response

/**
 * Kontrak PaymentRepository terhadap ApiService.
 *
 * Yang diuji adalah perilaku yang menentukan uang pengguna:
 *  - amplop `success/data` dipetakan dengan benar,
 *  - token kosong dianggap gagal (jangan membuka WebView kosong),
 *  - error HTTP dipetakan ke pesan yang dapat ditindaklanjuti,
 *  - exception jaringan menjadi pesan, bukan crash.
 *
 * ApiService dipalsukan dengan `java.lang.reflect.Proxy` sehingga tidak perlu
 * mengimplementasikan 139 method Retrofit.
 */
class PaymentRepositoryContractTest {

    private val request = SnapTokenRequest(
        transactionDetails = TransactionDetails(orderId = "BOOKING-88-1", grossAmount = 300000),
        itemDetails = listOf(
            ItemDetail(id = "BOOKING-88", price = 300000, quantity = 1, name = "Full Payment")
        )
    )

    /** Definisi perilaku per nama method ApiService. */
    private fun api(handler: (String) -> Any?): ApiService {
        val proxy = Proxy.newProxyInstance(
            ApiService::class.java.classLoader,
            arrayOf(ApiService::class.java)
        ) { _, method, _ ->
            when (method.name) {
                "toString" -> "FakeApiService"
                "hashCode" -> 0
                "equals" -> false
                else -> handler(method.name)
            }
        }
        return proxy as ApiService
    }

    private fun repositoryReturning(handler: (String) -> Any?): PaymentRepository =
        PaymentRepository(api(handler))

    @Test
    fun snapTokenSuccessMapsTokenAndServerOrderId() = runTest {
        val repository = repositoryReturning {
            Response.success(
                SnapTokenResponse(
                    success = true,
                    data = com.christopheraldoo.petheal.data.model.SnapTokenData(
                        token = "tok-123",
                        redirectUrl = "https://app.midtrans.com/snap/v4/redirection/tok-123",
                        orderId = "BOOKING-88-SERVER"
                    )
                )
            )
        }

        val result = repository.createSnapToken(request)

        assertTrue(result is Result.Success)
        val data = (result as Result.Success).data
        assertEquals("tok-123", data.token)
        assertEquals("BOOKING-88-SERVER", data.orderId)
    }

    @Test
    fun emptyPayloadIsRejectedRatherThanOpeningEmptyWebView() = runTest {
        val repository = repositoryReturning {
            Response.success(SnapTokenResponse(success = true, data = null))
        }

        val result = repository.createSnapToken(request)

        assertTrue("data kosong harus menjadi Error", result is Result.Error)
    }

    @Test
    fun backendRefusalSurfacesBackendMessage() = runTest {
        val repository = repositoryReturning {
            Response.success(
                SnapTokenResponse(success = false, message = "Klinik belum mengaktifkan pembayaran online.")
            )
        }

        val result = repository.createSnapToken(request)

        assertEquals(
            "Klinik belum mengaktifkan pembayaran online.",
            (result as Result.Error).message
        )
    }

    @Test
    fun httpUnauthorizedGivesActionableMessage() = runTest {
        val repository = repositoryReturning {
            Response.error<SnapTokenResponse>(401, "{}".toResponseBody("application/json".toMediaType()))
        }

        val result = repository.createSnapToken(request)

        assertEquals(
            "Authentication failed. Please login again.",
            (result as Result.Error).message
        )
    }

    @Test
    fun httpValidationErrorUsesReadableMessageNotRawJson() = runTest {
        val repository = repositoryReturning {
            Response.error<SnapTokenResponse>(422, "{}".toResponseBody("application/json".toMediaType()))
        }

        val result = repository.createSnapToken(request)

        assertEquals(
            "Invalid payment data. Please check your booking details.",
            (result as Result.Error).message
        )
    }

    /**
     * Catatan jujur: `java.lang.reflect.Proxy` membungkus checked exception
     * (SocketTimeoutException/UnknownHostException) menjadi
     * `UndeclaredThrowableException`, berbeda dari Retrofit asli yang
     * melempar IOException apa adanya. Jadi yang dibuktikan di sini adalah
     * "exception apa pun -> pesan ramah, bukan crash", bukan pemetaan khusus
     * timeout. Pemetaan timeout/offline yang spesifik bergantung pada
     * interceptor dan diverifikasi lewat tes perangkat.
     */
    @Test
    fun unexpectedExceptionBecomesFriendlyMessageInsteadOfCrash() = runTest {
        val repository = repositoryReturning {
            throw java.net.SocketTimeoutException("timeout")
        }

        val message = (repository.createSnapToken(request) as Result.Error).message
        assertTrue("harus ada pesan untuk pengguna", message.isNotBlank())
        assertTrue(
            "pesan tidak boleh membocorkan nama kelas exception",
            !message.contains("Exception") && !message.contains("SocketTimeout")
        )
    }

    @Test
    fun offlineFailureNeverLeaksInternalDetails() = runTest {
        val repository = repositoryReturning {
            throw java.net.UnknownHostException("offline")
        }

        val message = (repository.createSnapToken(request) as Result.Error).message
        assertTrue(message.isNotBlank())
        assertTrue(!message.contains("UnknownHost"))
    }

    @Test
    fun transactionStatusIsReadFromBodyAndEmptyBodyIsAnError() = runTest {
        var body: Any? = Response.success(TransactionStatusResponse(transactionStatus = "settlement"))
        val repository = repositoryReturning { body }

        val ok = repository.getTransactionStatus("ORDER-1")
        assertEquals("settlement", (ok as Result.Success).data.transactionStatus)

        // 200 OK tanpa body = tidak ada jawaban nyata, bukan "sukses".
        body = Response.success<TransactionStatusResponse>(null)
        val empty = repository.getTransactionStatus("ORDER-1")
        assertTrue(empty is Result.Error)
    }

    @Test
    fun paymentStatusMappingIsServerAuthoritative() {
        val repository = PaymentRepository(api { null })

        // Status yang berarti uang sudah diterima.
        assertTrue(repository.isPaymentSuccessful("settlement"))
        assertTrue(repository.isPaymentSuccessful("capture"))
        // Status menunggu TIDAK boleh dianggap berhasil.
        assertTrue(repository.isPaymentPending("pending"))
        assertEquals("failed", repository.mapTransactionStatus("deny"))
        assertEquals("failed", repository.mapTransactionStatus("expire"))
        assertEquals("unknown", repository.mapTransactionStatus("sesuatu"))
        assertEquals("unknown", repository.mapTransactionStatus(null))
    }
}
