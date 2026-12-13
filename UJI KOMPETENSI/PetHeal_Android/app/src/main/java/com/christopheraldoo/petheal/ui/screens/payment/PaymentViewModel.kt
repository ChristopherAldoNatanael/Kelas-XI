package com.christopheraldoo.petheal.ui.screens.payment

import android.util.Log
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.BuildConfig
import com.christopheraldoo.petheal.data.model.*
import com.christopheraldoo.petheal.data.repository.PaymentRepository
import com.christopheraldoo.petheal.data.repository.Result
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import javax.inject.Inject

private const val TAG = "PaymentViewModel"

data class PaymentUiState(
    val isLoading: Boolean = false,
    val snapToken: String? = null,
    val snapRedirectUrl: String? = null,
    val transactionId: String? = null,
    val orderId: String? = null, // Store the order ID when Snap token is created
    val error: String? = null,
    val paymentResult: PaymentResult? = null,
    val isPaymentCompleted: Boolean = false,
    val isPaymentCanceled: Boolean = false,
    // Waktu token Snap dibuat. Dipakai untuk memperbarui token yang mendekati
    // kedaluwarsa saat pengguna kembali dari background, bukan menampilkan
    // halaman "transaction has expired".
    val snapCreatedAtMillis: Long? = null,
    // Bertambah tiap poll diam-diam yang hasilnya masih pending — sinyal
    // bagi WebView untuk membuka kembali deteksi tanpa mengganggu user.
    val quietPollTick: Int = 0
)

/**
 * Tagihan yang sedang dibayar pada layar pembayaran.
 *
 * Status booking saja TIDAK cukup untuk menyimpulkan "pembayaran berhasil":
 * booking yang sudah DP punya status `dp_paid`/`partial` padahal sisa
 * tagihannya belum dibayar. Tanpa niat pembayaran ini, membuka halaman
 * PELUNASAN langsung dianggap sukses (booking tampak lunas padahal user belum
 * membayar).
 */
internal enum class PaymentIntent { DP, FULL, REMAINING, MEDICAL }

/**
 * Apakah token Snap perlu dibuat ulang.
 *
 * Dipisahkan dari ViewModel sebagai fungsi murni supaya batas waktu dapat
 * diuji tanpa memalsukan jam perangkat: layar yang dibuka kembali setelah
 * 25 menit tidak boleh menampilkan "transaction has expired".
 */
internal fun snapNeedsRenewal(state: PaymentUiState, nowMillis: Long): Boolean {
    val created = state.snapCreatedAtMillis ?: return false
    if (state.isPaymentCompleted || state.isPaymentCanceled) return false
    if (state.snapToken == null && state.snapRedirectUrl == null) return false
    return nowMillis - created >= PaymentViewModel.SNAP_RENEW_AFTER_MS
}

/**
 * True hanya bila status booking sudah mencapai target tagihan yang sedang
 * dibayar — bukan sekadar "sudah pernah bayar".
 */
internal fun bookingTargetReached(
    intent: PaymentIntent?,
    data: BookingPaymentStatusData?
): Boolean {
    if (data == null) return false

    val status = data.paymentStatus?.lowercase()
    val paid = data.paidAmount ?: 0.0
    val remaining = data.remainingAmount
        ?: ((data.totalAmount ?: 0.0) - paid)

    return when (intent) {
        // DP lunas bila DP tercatat, atau tagihan sudah lunas seluruhnya.
        PaymentIntent.DP -> {
            val dp = data.dpAmount ?: 0.0
            status == "paid" || status == "dp_paid" ||
                (dp > 0.0 && paid >= dp - 0.01)
        }
        // Lunas penuh: status paid ATAU tidak ada sisa tagihan.
        PaymentIntent.FULL -> status == "paid" || remaining <= 0.01
        // PELUNASAN: hanya berhasil bila sisa tagihan benar-benar 0.
        // `dp_paid`/`partial` berarti masih ada sisa → belum lunas.
        PaymentIntent.REMAINING -> status == "paid" || remaining <= 0.01
        // Biaya tambahan rekam medis tidak pernah disimpulkan dari status
        // booking; gunakan status transaksi MEDREC.
        PaymentIntent.MEDICAL -> false
        null -> paid > 0.0 && status in setOf("paid", "dp_paid", "partial")
    }
}

@HiltViewModel
class PaymentViewModel @Inject constructor(
    private val paymentRepository: PaymentRepository
) : ViewModel() {

    private val _uiState = MutableStateFlow(PaymentUiState())
    val uiState: StateFlow<PaymentUiState> = _uiState.asStateFlow()

    private var paymentIntent: PaymentIntent? = null

    private var currentOrderId: String? = null
    private var retryCount: Int = 0
    private var isSilentPolling = false

    internal companion object {
        /** Batas aman sebelum masa berlaku Snap 30 menit habis. */
        const val SNAP_RENEW_AFTER_MS = 25 * 60 * 1000L
    }

    private suspend fun syncPaymentStatus(orderId: String, maxRetries: Int = 2) {
        repeat(maxRetries + 1) { attempt ->
            when (val result = paymentRepository.syncBookingPaymentStatus(orderId)) {
                is Result.Success -> {
                    Log.d(TAG, "Backend payment status synced for orderId=$orderId")
                    return
                }
                is Result.Error -> {
                    Log.w(TAG, "Backend payment sync failed for orderId=$orderId (attempt ${attempt + 1}/${maxRetries + 1}): ${result.message}")
                    if (attempt < maxRetries) {
                        kotlinx.coroutines.delay(1200)
                    }
                }
                else -> Unit
            }
        }
    }

    /**
     * Initiate payment by creating a Midtrans Snap token.
     * @param booking The booking to pay for
     * @param user The current user
     * @param isDpPayment Whether this is a DP (Down Payment) or full payment
     * @param totalAmount The amount to charge (in IDR)
     * @param bookingId The booking ID for the order ID
     * @param enabledPayments Kode metode Midtrans dari pilihan user di Buat
     * Booking (mis. ["qris"]). Null/empty = daftar lengkap default.
     */
    fun initiatePayment(
        booking: Booking,
        user: User?,
        isDpPayment: Boolean,
        totalAmount: Double,
        bookingId: Int,
        enabledPayments: List<String>? = null
    ) {
        viewModelScope.launch {
            // Anti kirim-ganda: satu layar hanya boleh membuat satu token Snap.
            if (_uiState.value.isLoading) return@launch
            // Target tagihan ditentukan SEBELUM status apa pun dibaca.
            paymentIntent = if (isDpPayment) PaymentIntent.DP else PaymentIntent.FULL
            _uiState.value = _uiState.value.copy(isLoading = true, error = null)

            // Preflight hanya informasi: sejak kredensial Midtrans per klinik,
            // akun yang dipakai ditentukan backend per transaksi. Jangan blokir
            // pembayaran di sini — penolakan routing muncul dari snap-token
            // dengan pesan yang spesifik.
            when (val preflight = paymentRepository.checkPaymentPreflight()) {
                is Result.Error -> Log.w(TAG, "Payment preflight not ready: ${preflight.message}")
                else -> Unit
            }

            // Generate order ID
            val orderId = "BOOKING-${bookingId}-${System.currentTimeMillis()}"

            // Calculate gross amount (ensure minimum 1 IDR for Midtrans)
            val grossAmount = totalAmount.toLong().coerceAtLeast(1)

            // DEBUG LOGGING - Remove after testing
            if (BuildConfig.DEBUG) {
                Log.d(TAG, "========== PAYMENT INITIATED ==========")
                Log.d(TAG, "Booking ID: $bookingId")
                Log.d(TAG, "Payment Type: ${if (isDpPayment) "DP (50%)" else "FULL (100%)"}")
                Log.d(TAG, "totalAmount parameter: $totalAmount")
                Log.d(TAG, "booking.dpAmount: ${booking.dpAmount}")
                Log.d(TAG, "booking.totalAmount: ${booking.totalAmount}")
                Log.d(TAG, "grossAmount sent to Midtrans: $grossAmount")
                Log.d(TAG, "=======================================")
            }

            // Build item details
            val paymentLabel = if (isDpPayment) "Down Payment - ${booking.pet?.name ?: "Pet"}" else "Full Payment - ${booking.pet?.name ?: "Pet"}"
            val itemDetails = listOf(
                ItemDetail(
                    id = "BOOKING-$bookingId",
                    price = grossAmount,
                    quantity = 1,
                    name = paymentLabel
                )
            )

            // Build customer details
            val customerDetails = CustomerDetails(
                firstName = user?.name ?: "Customer",
                email = user?.email,
                phone = user?.phone
            )

            // Build snap token request
            // Pilihan user membatasi daftar di Snap (QRIS → hanya QRIS, dst).
            // Tanpa pilihan (sisa/medical) tampilkan semua seperti dulu.
            val requestedPayments = enabledPayments?.filter { it.isNotBlank() }.orEmpty()
            val snapPayments = if (requestedPayments.isEmpty()) {
                listOf(
                    "credit_card",
                    "gopay",
                    "shopeepay",
                    "bca_va",
                    "bni_va",
                    "bri_va",
                    "echannel",
                    "permata_va",
                    "cimb_va",
                    "other_qris"
                )
            } else requestedPayments
            Log.d(TAG, "enabled_payments for booking $bookingId: $snapPayments")
            val request = SnapTokenRequest(
                transactionDetails = TransactionDetails(
                    orderId = orderId,
                    grossAmount = grossAmount
                ),
                customerDetails = customerDetails,
                itemDetails = itemDetails,
                enabledPayments = snapPayments,
                creditCard = CreditCardConfig(secure = true)
            )

            Log.d(TAG, "Creating snap token for booking $bookingId, amount: $grossAmount, orderId: $orderId")

            when (val result = paymentRepository.createSnapToken(request)) {
                is Result.Success -> {
                    val token = result.data.token
                    val redirectUrl = result.data.redirectUrl
                    val transactionId = result.data.transactionId
                    // Backend adalah sumber kebenaran order id (dipakai untuk
                    // webhook & sinkronisasi status), bukan id lokal.
                    val backendOrderId = result.data.orderId ?: orderId
                    Log.d(TAG, "Snap token created for orderId: $backendOrderId")

                    // Store the order ID so it can be used when the payment callback is received
                    currentOrderId = backendOrderId
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        snapToken = token,
                        snapRedirectUrl = redirectUrl,
                        transactionId = transactionId,
                        orderId = backendOrderId, // Store in UI state for WebView to use
                        snapCreatedAtMillis = System.currentTimeMillis()
                    )
                }
                is Result.Error -> {
                    Log.e(TAG, "Failed to create snap token: ${result.message}")
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        error = result.message
                    )
                }
                else -> Unit
            }
        }
    }

    /**
     * True bila token Snap sudah terlalu tua untuk dipakai lagi.
     *
     * Backend memberi masa berlaku 30 menit; 25 menit dipakai sebagai batas
     * aman supaya pengguna tidak melihat "transaction has expired" tepat saat
     * halaman pembayaran dibuka kembali dari background.
     */
    fun shouldRenewSnap(): Boolean =
        snapNeedsRenewal(_uiState.value, System.currentTimeMillis())

    /** Kosongkan token lama agar layar dapat meminta token baru. */
    fun clearSnapForRenewal() {
        currentOrderId = null
        _uiState.value = _uiState.value.copy(
            snapToken = null,
            snapRedirectUrl = null,
            transactionId = null,
            orderId = null,
            snapCreatedAtMillis = null,
            error = null
        )
    }

    fun initiateMedicalRecordExtraPayment(recordId: Int) {
        viewModelScope.launch {
            if (_uiState.value.isLoading) return@launch
            paymentIntent = PaymentIntent.MEDICAL
            _uiState.value = _uiState.value.copy(isLoading = true, error = null)

            // Preflight bersifat informasi (lihat initiatePayment).
            when (val preflight = paymentRepository.checkPaymentPreflight()) {
                is Result.Error -> Log.w(TAG, "Payment preflight not ready: ${preflight.message}")
                else -> Unit
            }

            Log.d(TAG, "Creating snap token for medical record extra payment, record: $recordId")
            when (val result = paymentRepository.createMedicalRecordExtraPayment(recordId)) {
                is Result.Success -> {
                    val snapData = result.data
                    val orderId = snapData.orderId ?: "MEDREC-$recordId"
                    currentOrderId = orderId

                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        snapToken = snapData.token,
                        snapRedirectUrl = snapData.redirectUrl,
                        transactionId = snapData.transactionId,
                        orderId = orderId,
                        snapCreatedAtMillis = System.currentTimeMillis()
                    )
                }
                is Result.Error -> {
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        error = result.message
                    )
                }
                else -> Unit
            }
        }
    }

    /**
     * Tentukan status akhir dari SERVER, bukan dari callback Midtrans.
     *
     * Callback sering mengirim "pending" padahal transaksi sudah settlement
     * (QRIS, e-wallet, VA). Tanpa penantian ini layar hasil langsung
     * menampilkan "Pembayaran Tertunda" dan tidak pernah berubah, meski daftar
     * booking sudah lunas.
     *
     * @return "success", "failed", atau null bila masih pending/unknown
     *         setelah semua percobaan.
     */
    private suspend fun resolveFinalStatus(
        orderId: String,
        bookingId: Int? = null,
        attempts: Int = 6,
        delayMs: Long = 2_000
    ): String? {
        repeat(attempts) { attempt ->
            // 0) Status booking di database adalah bukti tercepat setelah
            // webhook masuk. Jangan menunggu API Midtrans yang bisa tertinggal
            // beberapa detik (QRIS/e-wallet) — itu yang membuat UI tetap
            // "Tertunda" padahal pembayaran sudah tercatat.
            if (bookingId != null) {
                when (val status = paymentRepository.getBookingPaymentStatus(bookingId)) {
                    is Result.Success -> {
                        if (bookingTargetReached(paymentIntent, status.data.data)) {
                            return "success"
                        }
                    }
                    else -> Unit
                }
            }

            // 1) Minta server menyinkronkan status langsung ke Midtrans.
            when (val sync = paymentRepository.syncBookingPaymentStatus(orderId)) {
                is Result.Success -> {
                    if (bookingTargetReached(paymentIntent, sync.data.data)) return "success"
                }
                else -> Unit
            }

            // 2) Cek transaksi mentah sebagai pembanding.
            when (val tx = paymentRepository.getTransactionStatus(orderId)) {
                is Result.Success -> {
                    if (paymentRepository.isPaymentSuccessful(tx.data.transactionStatus)) return "success"
                    if (!paymentRepository.isPaymentPending(tx.data.transactionStatus)) return "failed"
                }
                else -> Unit
            }

            if (attempt < attempts - 1) {
                kotlinx.coroutines.delay(delayMs)
            }
        }

        return null
    }

    /**
     * Handle the payment result from Midtrans.
     * @param orderId The order ID of the transaction
     * @param transactionStatus The status returned by Midtrans
     * @param paymentType The payment type used
     * @param background True bila dipicu deteksi otomatis WebView (bukan aksi
     * user). Hasil pending TIDAK menutup checkout — user tetap di halaman.
     */
    fun handlePaymentResult(
        orderId: String,
        transactionStatus: String?,
        paymentType: String?,
        background: Boolean = false,
        bookingId: Int? = null
    ) {
        currentOrderId = orderId
        retryCount = 0
        
        viewModelScope.launch {
            val mappedStatus = paymentRepository.mapTransactionStatus(transactionStatus)
            val isSuccess = paymentRepository.isPaymentSuccessful(transactionStatus)
            val isPending = paymentRepository.isPaymentPending(transactionStatus)

            Log.d(TAG, "Payment result - orderId: $orderId, status: $transactionStatus, mapped: $mappedStatus")

            val appStatus = when {
                isSuccess -> "success"
                isPending -> resolveFinalStatus(orderId, bookingId) ?: "pending"
                else -> "failed"
            }

            // Callback "settlement" kadang datang tanpa webhook; pastikan
            // server juga mencatat status yang sama.
            if (appStatus == "success") {
                syncPaymentStatus(orderId)
            }

            // If status is unknown, poll the backend for transaction status
            if (transactionStatus == null || mappedStatus == "unknown") {
                Log.w(TAG, "Transaction status unknown, polling backend for orderId: $orderId")
                checkTransactionStatusWithFallback(orderId, background = background, bookingId = bookingId)
                return@launch
            }

            _uiState.value = _uiState.value.copy(
                paymentResult = PaymentResult(
                    orderId = orderId,
                    transactionId = null,
                    status = appStatus,
                    paymentType = paymentType,
                    grossAmount = 0,
                    message = when (appStatus) {
                        "success" -> "Pembayaran berhasil. Booking Anda sudah dikonfirmasi."
                        "pending" -> "Pembayaran masih menunggu. Segera selesaikan pembayaran."
                        else -> "Pembayaran gagal. Silakan coba lagi."
                    }
                ),
                isPaymentCompleted = true
            )
        }
    }

    /**
     * Poll diam-diam selama halaman pembayaran masih terbuka.
     *
     * Dipakai untuk semua metode Midtrans, bukan hanya e-wallet yang
     * mengembalikan user lewat deeplink. VA/QRIS/transfer bank sering tidak
     * memicu redirect /finish; status tetap terdeteksi saat server mencatat
     * settlement, lalu aplikasi menutup halaman pembayaran sendiri.
     */
    fun pollPaymentStatusSilently(orderId: String, bookingId: Int? = null) {
        if (orderId.isBlank() || isSilentPolling || _uiState.value.isPaymentCompleted) return
        isSilentPolling = true

        viewModelScope.launch {
            try {
                // Webhook database sering lebih cepat daripada API Midtrans.
                if (bookingId != null) {
                    when (val local = paymentRepository.getBookingPaymentStatus(bookingId)) {
                        is Result.Success -> {
                            if (bookingTargetReached(paymentIntent, local.data.data)) {
                                _uiState.value = _uiState.value.copy(
                                    isLoading = false,
                                    paymentResult = PaymentResult(
                                        orderId = orderId,
                                        transactionId = null,
                                        status = "success",
                                        paymentType = null,
                                        grossAmount = 0,
                                        message = "Pembayaran berhasil. Booking Anda sudah dikonfirmasi."
                                    ),
                                    isPaymentCompleted = true
                                )
                                return@launch
                            }
                        }
                        else -> Unit
                    }
                }

                when (val result = paymentRepository.getTransactionStatus(orderId)) {
                    is Result.Success -> {
                        if (!paymentRepository.isPaymentSuccessful(result.data.transactionStatus)) {
                            return@launch
                        }

                        syncPaymentStatus(orderId)
                        _uiState.value = _uiState.value.copy(
                            isLoading = false,
                            paymentResult = PaymentResult(
                                orderId = orderId,
                                transactionId = result.data.transactionId,
                                status = "success",
                                paymentType = result.data.paymentType,
                                grossAmount = result.data.grossAmount?.toLongOrNull() ?: 0,
                                message = "Pembayaran berhasil. Booking Anda sudah dikonfirmasi."
                            ),
                            isPaymentCompleted = true
                        )
                    }
                    is Result.Error -> Log.d(TAG, "Silent payment poll failed: ${result.message}")
                    else -> Unit
                }
            } finally {
                isSilentPolling = false
            }
        }
    }

    /**
     * Check transaction status with automatic retry on failure.
     * Used as fallback when payment result doesn't contain status.
     * @param orderId The order ID to check
     * @param retryCount Current retry count (default: 3)
     */
    private fun checkTransactionStatusWithFallback(
        orderId: String,
        retryCount: Int = 0,
        background: Boolean = false,
        bookingId: Int? = null
    ) {
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isLoading = true, error = null)

            // Database booking lebih dulu: webhook biasanya sudah mencatat
            // settlement sebelum API status Midtrans ikut berubah.
            if (bookingId != null) {
                when (val local = paymentRepository.getBookingPaymentStatus(bookingId)) {
                    is Result.Success -> {
                        if (bookingTargetReached(paymentIntent, local.data.data)) {
                            _uiState.value = _uiState.value.copy(
                                isLoading = false,
                                paymentResult = PaymentResult(
                                    orderId = orderId,
                                    transactionId = null,
                                    status = "success",
                                    paymentType = null,
                                    grossAmount = 0,
                                    message = "Pembayaran berhasil. Booking Anda sudah dikonfirmasi."
                                ),
                                isPaymentCompleted = true
                            )
                            return@launch
                        }
                    }
                    else -> Unit
                }
            }

            when (val result = paymentRepository.getTransactionStatus(orderId)) {
                is Result.Success -> {
                    val status = result.data.transactionStatus
                    val isSuccess = paymentRepository.isPaymentSuccessful(status)
                    val isPending = paymentRepository.isPaymentPending(status)

                    val appStatus = when {
                        isSuccess -> "success"
                        isPending -> "pending"
                        else -> "failed"
                    }

                    if (isSuccess || isPending) {
                        syncPaymentStatus(orderId)
                    }

                    Log.d(TAG, "Transaction status poll success - status: $status, appStatus: $appStatus")

                    // Poll diam-diam yang ternyata masih pending = user belum
                    // selesai bayar. Tetap di WebView, beri sinyal agar
                    // deteksi dibuka lagi untuk penyelesaian berikutnya.
                    if (background && appStatus == "pending") {
                        _uiState.value = _uiState.value.copy(
                            isLoading = false,
                            quietPollTick = _uiState.value.quietPollTick + 1
                        )
                        return@launch
                    }

                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        paymentResult = PaymentResult(
                            orderId = orderId,
                            transactionId = result.data.transactionId,
                            status = appStatus,
                            paymentType = result.data.paymentType,
                            grossAmount = result.data.grossAmount?.toLongOrNull() ?: 0,
                            message = when (appStatus) {
                                "success" -> "Pembayaran berhasil. Booking Anda sudah dikonfirmasi."
                                "pending" -> "Pembayaran masih menunggu. Segera selesaikan pembayaran."
                                else -> "Pembayaran gagal atau sudah kedaluwarsa."
                            }
                        ),
                        isPaymentCompleted = true
                    )
                }
                is Result.Error -> {
                    if (retryCount < 3) {
                        Log.w(TAG, "Transaction status check failed, retrying ($retryCount/3): ${result.message}")
                        // Retry after 2 seconds
                        kotlinx.coroutines.delay(2000)
                        checkTransactionStatusWithFallback(orderId, retryCount + 1, background)
                    } else {
                        Log.e(TAG, "Transaction status check failed after retries: ${result.message}")
                        if (background) {
                            _uiState.value = _uiState.value.copy(
                                isLoading = false,
                                quietPollTick = _uiState.value.quietPollTick + 1
                            )
                            return@launch
                        }
                        _uiState.value = _uiState.value.copy(
                            isLoading = false,
                            paymentResult = PaymentResult(
                                orderId = orderId,
                                transactionId = null,
                                status = "failed",
                                paymentType = null,
                                grossAmount = 0,
                                message = "Status pembayaran belum dapat dipastikan. Periksa daftar booking Anda."
                            ),
                            isPaymentCompleted = true
                        )
                    }
                }
                else -> Unit
            }
        }
    }

    /**
     * Check the transaction status from Midtrans.
     * @param orderId The order ID to check
     */
    fun checkTransactionStatus(orderId: String) {
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isLoading = true, error = null)

            when (val result = paymentRepository.getTransactionStatus(orderId)) {
                is Result.Success -> {
                    val status = result.data.transactionStatus
                    val isSuccess = paymentRepository.isPaymentSuccessful(status)
                    val isPending = paymentRepository.isPaymentPending(status)

                    val appStatus = when {
                        isSuccess -> "success"
                        isPending -> "pending"
                        else -> "failed"
                    }

                    if (isSuccess || isPending) {
                        syncPaymentStatus(orderId)
                    }

                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        paymentResult = PaymentResult(
                            orderId = orderId,
                            transactionId = result.data.transactionId,
                            status = appStatus,
                            paymentType = result.data.paymentType,
                            grossAmount = result.data.grossAmount?.toLongOrNull() ?: 0,
                            message = when (appStatus) {
                                "success" -> "Pembayaran berhasil. Booking Anda sudah dikonfirmasi."
                                "pending" -> "Pembayaran masih menunggu. Segera selesaikan pembayaran."
                                else -> "Pembayaran gagal atau sudah kedaluwarsa."
                            }
                        ),
                        isPaymentCompleted = true
                    )
                }
                is Result.Error -> {
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        error = result.message
                    )
                }
                else -> Unit
            }
        }
    }

    /**
     * Clear the payment state and reset the UI.
     */
    fun clearPaymentState() {
        _uiState.value = PaymentUiState()
        currentOrderId = null
        retryCount = 0
        paymentIntent = null
    }

    /**
     * Dismiss the error message.
     */
    fun dismissError() {
        _uiState.value = _uiState.value.copy(error = null)
    }
    
    /**
     * Cancel payment (user pressed back during payment).
     */
    fun cancelPayment() {
        Log.d(TAG, "Payment canceled by user")
        _uiState.value = _uiState.value.copy(
            isPaymentCanceled = true,
            isPaymentCompleted = false
        )
    }
    
    /**
     * Check payment status when user exits Midtrans (presses back/exit button).
     * This polls the backend to detect if payment was completed successfully.
     * @param bookingId The booking ID to construct order ID
     */
    fun checkPaymentStatusOnExit(bookingId: Int) {
        val orderId = currentOrderId ?: run {
            Log.w(TAG, "No order ID found, navigating back")
            return
        }
        
        Log.d(TAG, "Checking payment status on exit for orderId: $orderId")
        viewModelScope.launch {
            // Show loading while checking
            _uiState.value = _uiState.value.copy(isLoading = true)
            
            // Poll backend for transaction status
            when (val result = paymentRepository.getTransactionStatus(orderId)) {
                is Result.Success -> {
                    val status = result.data.transactionStatus
                    val isSuccess = paymentRepository.isPaymentSuccessful(status)
                    val isPending = paymentRepository.isPaymentPending(status)
                    
                    Log.d(TAG, "Payment status on exit: $status, success=$isSuccess, pending=$isPending")
                    
                    val appStatus = when {
                        isSuccess -> "success"
                        // Jangan langsung percaya "pending" dari callback:
                        // tunggu server mencatat settlement.
                        isPending -> resolveFinalStatus(orderId) ?: "pending"
                        else -> "failed"
                    }

                    if (appStatus == "success") {
                        syncPaymentStatus(orderId)
                    }

                    // Show result dialog with the detected status
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        paymentResult = PaymentResult(
                            orderId = orderId,
                            transactionId = result.data.transactionId,
                            status = appStatus,
                            paymentType = result.data.paymentType,
                            grossAmount = result.data.grossAmount?.toLongOrNull() ?: 0,
                            message = when (appStatus) {
                                "success" -> "Pembayaran berhasil. Booking Anda sudah dikonfirmasi."
                                "pending" -> "Pembayaran masih menunggu. Segera selesaikan pembayaran."
                                else -> "Pembayaran belum selesai. Anda bisa mencoba lagi."
                            }
                        ),
                        isPaymentCompleted = true
                    )
                }
                is Result.Error -> {
                    Log.e(TAG, "Failed to get payment status: ${result.message}")
                    // If we can't check status, assume failed
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        paymentResult = PaymentResult(
                            orderId = orderId,
                            transactionId = null,
                            status = "failed",
                            paymentType = null,
                            grossAmount = 0,
                            message = "Status pembayaran belum dapat dipastikan. Periksa daftar booking Anda."
                        ),
                        isPaymentCompleted = true
                    )
                }
                else -> Unit
            }
        }
    }
    
    /**
     * Manually refresh booking status after payment by polling backend.
     * Use this when callback doesn't contain transaction status.
     */
    fun refreshBookingStatus(bookingId: Int) {
        val orderId = currentOrderId ?: "BOOKING-$bookingId"
        Log.d(TAG, "Refreshing booking status for orderId: $orderId")
        checkTransactionStatusWithFallback(orderId, retryCount = 0)
    }
    
    /**
     * Fallback method for WebView-based payment flow.
     * Used when Midtrans SDK fails or is unavailable.
     */
    fun initiatePaymentFallback(
        booking: Booking,
        user: User?,
        isDpPayment: Boolean,
        totalAmount: Double,
        bookingId: Int
    ) {
        // Reuse the same initiatePayment logic
        initiatePayment(booking, user, isDpPayment, totalAmount, bookingId)
    }

    /**
     * Initiate payment for remaining balance (after DP).
     * @param bookingId The booking ID to pay remaining amount for
     * @param user The current user
     * @param enabledPayments Kode kanal Midtrans dari pilihan user di UI
     *        (mis. ["other_qris"]). Null/kosong = daftar lengkap default.
     */
    fun initiateRemainingPayment(
        bookingId: Int,
        user: User?,
        enabledPayments: List<String>? = null
    ) {
        viewModelScope.launch {
            // Pelunasan hanya boleh dinyatakan sukses bila SISA TAGIHAN habis.
            paymentIntent = PaymentIntent.REMAINING
            _uiState.value = _uiState.value.copy(isLoading = true, error = null)

            // Preflight hanya informasi (lihat initiatePayment). Routing akun
            // diputuskan backend per transaksi, jadi kegagalan preflight tidak
            // boleh memblokir pelunasan — penolakan nyata muncul dari
            // snap-token dengan pesan yang spesifik.
            when (val preflight = paymentRepository.checkPaymentPreflight()) {
                is Result.Error -> Log.w(TAG, "Payment preflight not ready: ${preflight.message}")
                else -> Unit
            }

            Log.d(TAG, "Creating snap token for remaining payment, booking: $bookingId")

            when (val result = paymentRepository.createRemainingPaymentSnapToken(bookingId, enabledPayments)) {
                is Result.Success -> {
                    val snapData = result.data
                    // Backend mints the authoritative order id
                    // (BOOKING-{id}-REMAINING-{ms}); the app must use THAT id
                    // for every later sync/status call. A locally generated id
                    // never exists at Midtrans, so verification always failed.
                    val backendOrderId = snapData.orderId
                        ?: "BOOKING-$bookingId-REMAINING-${System.currentTimeMillis()}"
                    val token = snapData.token
                    val redirectUrl = snapData.redirectUrl
                    val transactionId = snapData.transactionId
                    Log.d(TAG, "Snap token created for remaining payment, orderId: $backendOrderId")

                    // Store the order ID so it can be used when the payment callback is received
                    currentOrderId = backendOrderId
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        snapToken = token,
                        snapRedirectUrl = redirectUrl,
                        transactionId = transactionId,
                        orderId = backendOrderId,
                        snapCreatedAtMillis = System.currentTimeMillis()
                    )
                }
                is Result.Error -> {
                    Log.e(TAG, "Failed to create snap token for remaining payment: ${result.message}")
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        error = result.message
                    )
                }
                else -> Unit
            }
        }
    }
}
