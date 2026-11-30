package com.christopheraldoo.petheal.ui.screens.payment

import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.Surface

import android.annotation.SuppressLint
import android.graphics.Bitmap
import android.util.Log
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.activity.compose.BackHandler
import androidx.compose.animation.*
import androidx.compose.animation.core.*
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.scale
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.data.model.Booking
import com.christopheraldoo.petheal.data.model.MedicalRecord
import com.christopheraldoo.petheal.data.model.User
import com.christopheraldoo.petheal.ui.components.PaymentReceiptPreviewCard
import com.christopheraldoo.petheal.ui.components.PaymentReceiptSheet
import com.christopheraldoo.petheal.ui.theme.Error
import com.christopheraldoo.petheal.ui.theme.ErrorStrong
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.SurfaceMuted
import com.christopheraldoo.petheal.ui.theme.SurfaceVariant
import com.christopheraldoo.petheal.ui.theme.Tertiary
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.TextTertiary
import com.christopheraldoo.petheal.util.formatRupiah
import com.christopheraldoo.petheal.util.toExtraPaymentReceipt
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import com.christopheraldoo.petheal.ui.theme.Brand

private const val TAG = "PaymentScreen"

// Brand tokens

/**
 * Enhanced payment screen with complete post-payment UX.
 * Uses WebView for Midtrans Snap payment with proper callback detection.
 * Features:
 * - Animated success/pending/failed dialogs
 * - Automatic booking status refresh on exit
 * - Proper edge case handling
 */
@Composable
fun PaymentScreen(
    booking: Booking,
    user: User?,
    isDpPayment: Boolean,
    totalAmount: Double,
    // paymentType Midtrans (nullable) ikut dikirim supaya bukti biaya
    // tambahan dapat melabeli "Metode" dengan data nyata; alur booking tidak
    // memakainya (metodenya sudah dari backend).
    onPaymentSuccess: (String, String?) -> Unit,
    onPaymentPending: (String) -> Unit,
    onPaymentFailed: (String) -> Unit,
    onNavigateBack: () -> Unit,
    onBookingUpdated: () -> Unit = {},
    isRemainingPayment: Boolean = false, // NEW: Flag to indicate this is a remaining payment
    medicalRecordId: Int? = null,
    // Kode enabled_payments Midtrans dari pilihan di Buat Booking.
    // Null/empty = daftar lengkap (al Behavior lama untuk sisa/medical).
    enabledPayments: List<String>? = null,
    viewModel: PaymentViewModel = hiltViewModel()
) {
    val state by viewModel.uiState.collectAsStateLifecycleAware()
    val bgColor = Brand.page
    val textPrimary = OnBackground
    val textSecondary = TextSecondary
    val paymentContextTitle = when {
        medicalRecordId != null -> "Pembayaran Rekam Medis"
        isRemainingPayment -> "Pembayaran Sisa Booking"
        else -> "Pembayaran Booking"
    }
    val paymentContextSubtitle = when {
        medicalRecordId != null -> "Lunasi biaya tindakan dan obat tambahan untuk membuka rekam medis lengkap."
        isRemainingPayment -> "Lunasi sisa pembayaran booking ini."
        isDpPayment -> "Amankan jadwal dengan membayar uang muka (DP)."
        else -> "Selesaikan pembayaran booking untuk mengonfirmasi konsultasi."
    }
    // MULTI-CLINIC: pembayaran ini masuk ke klinik milik booking-nya. Pasien
    // yang berobat di beberapa klinik harus bisa memastikan penerimanya
    // sebelum menekan bayar. Hilang bila data klinik tidak ada.
    val payeeClinicName = booking.clinic?.name?.takeIf { it.isNotBlank() }

    var showResultDialog by remember { mutableStateOf(false) }
    var resultDialogType by remember { mutableStateOf<String?>(null) }
    var resultOrderId by remember { mutableStateOf("") }
    // Konfirmasi keluar dari halaman Snap. Tanpa ini tombol X/back terasa
    // mengunci pengguna di WebView pembayaran.
    var showExitDialog by remember { mutableStateOf(false) }

    // Booking id is backend-assigned and nullable in the DTO: never drive the
    // payment flow with a fabricated `0` id.
    val bookingId = booking.id

    // System back harus tetap bisa keluar dari checkout. Status dicek diam-diam
    // di background agar tidak menahan pengguna di halaman pembayaran.
    BackHandler(enabled = !state.isPaymentCompleted) {
        showExitDialog = true
    }

    // Satu pintu untuk meminta token Snap. Dipakai saat pertama dibuka dan
    // saat token lama sudah mendekati kedaluwarsa setelah aplikasi dibuka
    // kembali dari background.
    fun startPayment() {
        val safeBookingId = bookingId ?: 0
        if (medicalRecordId != null) {
            viewModel.initiateMedicalRecordExtraPayment(medicalRecordId)
        } else if (isRemainingPayment) {
            viewModel.initiateRemainingPayment(safeBookingId, user, enabledPayments)
        } else {
            val amount = if (isDpPayment) booking.dpAmount ?: totalAmount else booking.totalAmount ?: totalAmount
            viewModel.initiatePayment(
                booking = booking, user = user, isDpPayment = isDpPayment,
                totalAmount = amount, bookingId = safeBookingId,
                enabledPayments = enabledPayments
            )
        }
    }

    // Initiate payment on first load. Guard: ViewModel selamat dari rotasi,
    // tapi LaunchedEffect(Unit) jalan ulang — tanpa guard ini satu rotasi
    // = satu Snap token/order baru (duplikat order di backend).
    LaunchedEffect(Unit) {
        val s = viewModel.uiState.value
        if (s.snapToken != null || s.snapRedirectUrl != null || s.isLoading || s.isPaymentCompleted) {
            return@LaunchedEffect
        }
        if (bookingId == null && medicalRecordId == null) return@LaunchedEffect
        startPayment()
    }

    // Semua metode pembayaran harus kembali ke aplikasi, bukan hanya
    // ShopeePay. Saat user keluar ke aplikasi bank/e-wallet lalu kembali,
    // aplikasi memeriksa status sekali secara diam-diam.
    val lifecycleOwner = LocalLifecycleOwner.current
    var wasBackgrounded by remember { mutableStateOf(false) }
    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            when (event) {
                Lifecycle.Event.ON_STOP -> {
                    val s = viewModel.uiState.value
                    if (!s.isPaymentCompleted && (s.snapToken != null || s.snapRedirectUrl != null)) {
                        wasBackgrounded = true
                    }
                }
                Lifecycle.Event.ON_RESUME -> {
                    if (wasBackgrounded) {
                        wasBackgrounded = false
                        if (viewModel.shouldRenewSnap()) {
                            // Token Snap mendekati/melewati 30 menit: minta token
                            // baru supaya pengguna tidak melihat halaman
                            // "transaction has expired" dari Midtrans.
                            viewModel.clearSnapForRenewal()
                            startPayment()
                        } else {
                            viewModel.uiState.value.orderId?.let { viewModel.pollPaymentStatusSilently(it, bookingId) }
                        }
                    }
                }
                else -> Unit
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    // VA, QRIS, dan transfer bank tidak selalu memicu redirect /finish.
    // Polling ini membuat status sukses terdeteksi tanpa user harus menekan
    // tombol cek status secara manual.
    LaunchedEffect(state.snapToken, state.snapRedirectUrl, state.isPaymentCompleted) {
        if (state.isPaymentCompleted || (state.snapToken == null && state.snapRedirectUrl == null)) {
            return@LaunchedEffect
        }
        while (!viewModel.uiState.value.isPaymentCompleted) {
            kotlinx.coroutines.delay(8_000)
            val current = viewModel.uiState.value
            current.orderId?.let { viewModel.pollPaymentStatusSilently(it, bookingId) }
        }
    }

    // Handle payment completion with delay for better UX.
    // Guard paymentNavigated: tanpa ini, rotasi selama jeda delay
    // memicu navigasi sukses/pending dua kali (backstack ganda).
    var paymentNavigated by remember { mutableStateOf(false) }
    LaunchedEffect(state.isPaymentCompleted) {
        val result = state.paymentResult
        if (state.isPaymentCompleted && result != null && !showResultDialog && !paymentNavigated) {
            paymentNavigated = true
            resultOrderId = result.orderId
            resultDialogType = result.status
            showResultDialog = true
            
            when (result.status) {
                "success" -> {
                    onBookingUpdated()
                    kotlinx.coroutines.delay(3000)
                    onPaymentSuccess(result.orderId, result.paymentType)
                }
                "pending" -> {
                    onBookingUpdated()
                    kotlinx.coroutines.delay(4000)
                    onPaymentPending(result.orderId)
                }
                else -> {
                    kotlinx.coroutines.delay(3000)
                    onPaymentFailed(result.message ?: "Pembayaran gagal")
                }
            }
        }
    }

    Box(modifier = Modifier.fillMaxSize().background(bgColor)) {
        when {
            bookingId == null && medicalRecordId == null -> {
                // Backend never issued an id for this booking — do not mint
                // payments against a fabricated id.
                PaymentErrorScreen(
                    title = paymentContextTitle,
                    subtitle = paymentContextSubtitle,
                    error = "Data booking tidak valid. Kembali dan coba lagi.",
                    onRetry = onNavigateBack,
                    onNavigateBack = onNavigateBack,
                    textPrimary = textPrimary,
                    textSecondary = textSecondary
                )
            }
            state.isLoading && state.snapToken == null && state.snapRedirectUrl == null -> {
                Box(Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                    Card(
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(28.dp),
                        colors = CardDefaults.cardColors(containerColor = Color.White),
                        elevation = CardDefaults.cardElevation(0.dp),
                        border = BorderStroke(1.dp, Outline)
                    ) {
                    Column(
                        modifier = Modifier.padding(28.dp),
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.spacedBy(16.dp)
                    ) {
                        val infiniteTransition = rememberInfiniteTransition()
                        val scale by infiniteTransition.animateFloat(
                            initialValue = 0.8f, targetValue = 1.2f,
                            animationSpec = infiniteRepeatable(animation = tween(1000), repeatMode = RepeatMode.Reverse)
                        )
                        Box(
                            modifier = Modifier
                                .size(86.dp)
                                .clip(RoundedCornerShape(28.dp))
                                .background(Brand.primary.copy(alpha = 0.10f)),
                            contentAlignment = Alignment.Center
                        ) {
                            CircularProgressIndicator(color = Brand.primary, modifier = Modifier.scale(scale), strokeWidth = 4.dp)
                        }
                        Text(paymentContextTitle, fontSize = 16.sp, fontWeight = FontWeight.SemiBold, color = textPrimary)
                        Text("Menyiapkan pembayaran yang aman", fontSize = 22.sp, fontWeight = FontWeight.Bold, color = textPrimary, textAlign = TextAlign.Center)
                        Text(paymentContextSubtitle, fontSize = 12.sp, color = textSecondary, textAlign = TextAlign.Center)
                        if (payeeClinicName != null) {
                            Text(
                                "Dibayarkan ke $payeeClinicName",
                                fontSize = 12.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = Brand.primary,
                                textAlign = TextAlign.Center
                            )
                        }
                        midtransCodesLabel(enabledPayments)?.let { methodLabel ->
                            Surface(
                                shape = RoundedCornerShape(50),
                                color = Brand.primary.copy(alpha = 0.1f),
                                border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.25f))
                            ) {
                                Row(
                                    modifier = Modifier.padding(horizontal = 14.dp, vertical = 8.dp),
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Icon(Icons.Filled.Payment, null, tint = Brand.primary, modifier = Modifier.size(16.dp))
                                    Spacer(Modifier.width(6.dp))
                                    Text("Midtrans: $methodLabel", fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = Brand.primary)
                                }
                            }
                        }
                        Surface(
                            shape = RoundedCornerShape(18.dp),
                            color = SurfaceVariant,
                            border = BorderStroke(1.dp, Outline)
                        ) {
                            Row(
                                modifier = Modifier.fillMaxWidth().padding(14.dp),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Text("Total", color = textSecondary, fontSize = 13.sp, fontWeight = FontWeight.Medium)
                                Text(
                                    formatRupiah(totalAmount),
                                    color = textPrimary,
                                    fontSize = 17.sp,
                                    fontWeight = FontWeight.Bold
                                )
                            }
                        }
                    }
                    }
                }
            }
            state.error != null && state.snapToken == null && state.snapRedirectUrl == null -> {
                PaymentErrorScreen(
                    title = paymentContextTitle,
                    subtitle = paymentContextSubtitle,
                    error = state.error ?: "Unknown error",
                    // PHASE 7: guard against retry spam — every retry mints a
                    // fresh Snap token server-side.
                    onRetry = {
                        if (!state.isLoading) {
                            when {
                                medicalRecordId != null -> viewModel.initiateMedicalRecordExtraPayment(medicalRecordId)
                                isRemainingPayment -> bookingId?.let { viewModel.initiateRemainingPayment(it, user, enabledPayments) }
                                else -> bookingId?.let { viewModel.initiatePayment(booking, user, isDpPayment, totalAmount, it, enabledPayments) }
                            }
                        }
                    },
                    onNavigateBack = onNavigateBack,
                    textPrimary = textPrimary,
                    textSecondary = textSecondary
                )
            }
            state.snapRedirectUrl != null || state.snapToken != null -> {
                val webBookingId = bookingId
                if (webBookingId == null && medicalRecordId == null) {
                    PaymentErrorScreen(
                        title = paymentContextTitle,
                        subtitle = paymentContextSubtitle,
                        error = "Data booking tidak valid. Kembali dan coba lagi.",
                        onRetry = onNavigateBack,
                        onNavigateBack = onNavigateBack,
                        textPrimary = textPrimary,
                        textSecondary = textSecondary
                    )
                } else {
                    PaymentWebView(
                        redirectUrl = state.snapRedirectUrl,
                        bookingId = webBookingId ?: 0,
                        orderId = state.orderId, // Use the order ID stored when Snap token was created
                        paymentContextTitle = paymentContextTitle,
                        onPaymentResult = { orderId, status, paymentType, background ->
                            Log.d(TAG, "Payment callback: orderId=$orderId, status=$status")
                            viewModel.handlePaymentResult(
                                orderId = orderId,
                                transactionStatus = status,
                                paymentType = paymentType,
                                background = background,
                                bookingId = webBookingId
                            )
                        },
                        onClose = {
                            // Buka konfirmasi; jangan paksa polling yang membuat
                            // pengguna tertahan di halaman pembayaran.
                            showExitDialog = true
                        },
                        onCheckStatus = {
                            Log.d(TAG, "Manual status check requested")
                            webBookingId?.let { viewModel.refreshBookingStatus(it) }
                        },
                        quietTick = state.quietPollTick,
                        onError = { error -> Log.e(TAG, "WebView error: $error") },
                        textPrimary = textPrimary
                    )
                }
            }
            else -> {
                Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = Brand.primary)
                }
            }
        }

        // Konfirmasi keluar dari Snap: transaksi tetap tersimpan dan bisa
        // dilanjutkan dari detail booking. Status dicek diam-diam agar data
        // tidak basi bila ternyata pembayaran sudah settle.
        if (showExitDialog) {
            AlertDialog(
                onDismissRequest = { showExitDialog = false },
                title = { Text("Keluar dari pembayaran?", fontWeight = FontWeight.Bold) },
                text = {
                    Text(
                        "Pembayaran yang belum selesai tidak otomatis dibatalkan. Anda dapat melanjutkannya lagi dari detail booking.",
                        fontSize = 13.sp,
                        lineHeight = 19.sp
                    )
                },
                confirmButton = {
                    TextButton(
                        onClick = {
                            showExitDialog = false
                            state.orderId?.let { viewModel.pollPaymentStatusSilently(it, bookingId) }
                            onNavigateBack()
                        }
                    ) {
                        Text("Keluar", fontWeight = FontWeight.SemiBold, color = ErrorStrong)
                    }
                },
                dismissButton = {
                    TextButton(onClick = { showExitDialog = false }) {
                        Text("Lanjut bayar", fontWeight = FontWeight.SemiBold)
                    }
                }
            )
        }

        // Animated Result Dialog Overlay
        AnimatedVisibility(
            visible = showResultDialog && resultDialogType != null,
            enter = fadeIn(animationSpec = tween(300)) + scaleIn(initialScale = 0.8f, animationSpec = tween(300)),
            exit = fadeOut(animationSpec = tween(300)) + scaleOut(targetScale = 0.8f, animationSpec = tween(300))
        ) {
            PaymentResultDialog(
                status = resultDialogType ?: "failed",
                orderId = resultOrderId,
                paymentType = state.paymentResult?.paymentType,
                titleOverride = paymentContextTitle,
                onDismiss = { showResultDialog = false },
                modifier = Modifier.align(Alignment.Center)
            )
        }
    }
}

/**
 * WebView component with improved callback detection.
 * Header is now properly clickable (fixed z-order issue).
 */
@SuppressLint("SetJavaScriptEnabled")
@Composable
private fun PaymentWebView(
    redirectUrl: String?,
    bookingId: Int,
    orderId: String?,
    paymentContextTitle: String,
    onPaymentResult: (String, String?, String?, Boolean) -> Unit,
    onClose: () -> Unit,
    onCheckStatus: () -> Unit = {},
    onError: (String) -> Unit = {},
    textPrimary: Color,
    quietTick: Int = 0
) {
    val urlToLoad = redirectUrl ?: return
    var hasLoadedUrl by remember { mutableStateOf(false) }
    var isProcessingCallback by remember { mutableStateOf(false) }
    // Poll diam-diam yang masih pending membuka lagi deteksi berikutnya.
    LaunchedEffect(quietTick) {
        if (quietTick > 0) isProcessingCallback = false
    }

    Box(modifier = Modifier.fillMaxSize()) {
        // WebView in background
        AndroidView(
            factory = { context ->
                WebView(context).apply {
                    settings.javaScriptEnabled = true
                    settings.domStorageEnabled = true
                    settings.allowFileAccess = false
                    settings.allowContentAccess = false
                    settings.loadWithOverviewMode = true
                    settings.useWideViewPort = true
                    setPadding(0, 120, 0, 0)

                    webViewClient = object : WebViewClient() {
                        override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                            if (isProcessingCallback) return true
                            val url = request?.url?.toString() ?: return false
                            Log.d(TAG, "WebView navigated to payment URL")

                            // Check for petheal:// custom scheme (finish callback)
                            val isCustomScheme = url.startsWith("petheal://")
                            
                            // Also check for Midtrans finish callbacks with http/https
                            val isFinishCallback = url.contains("/finish", ignoreCase = true) &&
                                (url.contains("midtrans.com") || url.contains("app.sandbox.midtrans.com"))

                            if (isCustomScheme || isFinishCallback) {
                                isProcessingCallback = true
                                
                                // Parse the URL to extract payment result parameters
                                val uri = android.net.Uri.parse(url)
                                
                                // Use the stored order ID from UI state (set when Snap token was created)
                                // This ensures we use the correct order ID even if URL parameters are missing
                                val detectedOrderId = uri.getQueryParameter("order_id")
                                    ?: uri.getQueryParameter("orderId")
                                    ?: orderId ?: "BOOKING-$bookingId"
                                val status = uri.getQueryParameter("transaction_status")
                                val paymentType = uri.getQueryParameter("payment_type")

                                Log.d(TAG, "Payment callback intercepted: orderId=$detectedOrderId, status=$status")
                                
                                // Handle the payment result
                                // This will trigger backend polling if status is unknown
                                onPaymentResult(detectedOrderId, status, paymentType, false)
                                
                                // Don't close WebView immediately - let the result dialog handle navigation
                                // The WebView will be replaced by the dialog overlay
                                
                                return true
                            }
                            return false
                        }

                        override fun onPageFinished(view: WebView?, url: String?) {
                            super.onPageFinished(view, url)
                            hasLoadedUrl = true
                            // Metode yang tidak redirect ke /finish (simulator
                            // GoPay/DANA/QRIS) terdeteksi dari pola URL sukses.
                            // Status null → poll backend untuk kebenarannya.
                            val loaded = url.orEmpty()
                            if (!isProcessingCallback && isCompletionUrl(loaded)) {
                                isProcessingCallback = true
                                val uri = android.net.Uri.parse(loaded)
                                val detectedOrderId = uri.getQueryParameter("order_id")
                                    ?: uri.getQueryParameter("orderId")
                                    ?: orderId ?: "BOOKING-$bookingId"
                                Log.d(TAG, "Completion page detected, polling status for $detectedOrderId")
                                onPaymentResult(
                                    detectedOrderId,
                                    uri.getQueryParameter("transaction_status"),
                                    uri.getQueryParameter("payment_type"),
                                    true
                                )
                            }
                        }

                        override fun onReceivedError(
                            view: WebView?,
                            request: WebResourceRequest?,
                            error: WebResourceError?
                        ) {
                            super.onReceivedError(view, request, error)
                            // Deeplink ke aplikasi eksternal (gojek://, dana://)
                            // gagal dibuka WebView = user diarahkan keluar untuk
                            // bayar. Cek status sekali saat ia kembali.
                            val failing = request?.url?.toString().orEmpty()
                            if (!isProcessingCallback &&
                                request?.isForMainFrame == true &&
                                !(failing.startsWith("http://") || failing.startsWith("https://"))
                            ) {
                                isProcessingCallback = true
                                Log.d(TAG, "External deeplink after payment, polling status: $failing")
                                onPaymentResult(orderId ?: "BOOKING-$bookingId", null, null, true)
                            }
                        }
                    }
                }
            },
            modifier = Modifier.fillMaxSize()
        ) { webView ->
            if (!hasLoadedUrl && !isProcessingCallback) {
                Log.d(TAG, "Loading Midtrans URL")
                webView.loadUrl(urlToLoad)
            }
        }

        // Header overlay (CLICKABLE!)
        Column(modifier = Modifier.fillMaxWidth().align(Alignment.TopCenter)) {
            Row(
                modifier = Modifier.fillMaxWidth().statusBarsPadding().padding(horizontal = 8.dp).padding(top = 8.dp, bottom = 12.dp),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                IconButton(onClick = onClose) {
                    Icon(Icons.Filled.Close, contentDescription = "Tutup pembayaran", tint = textPrimary)
                }
                Text(paymentContextTitle, fontSize = 17.sp, fontWeight = FontWeight.Bold, color = textPrimary)
                // GoPay sandbox tidak selalu redirect balik setelah bayar —
                // tombol ini mem-poll status ke backend lalu lanjut otomatis.
                IconButton(onClick = onCheckStatus) {
                    Icon(Icons.Filled.Sync, contentDescription = "Cek status pembayaran", tint = textPrimary)
                }
            }
            androidx.compose.material3.Divider(color = Outline)
        }
    }
}

/**
 * Pola URL yang menandakan alur bayar selesai di halaman tersebut.
 * Hanya pola kuat (sukses/finish/settlement) — halaman instruksi VA atau
 * QR yang masih menunggu TIDAK mengandung pola ini, jadi tidak ada
 * pengecekan prematur yang mengusir user dari checkout.
 */
private fun isCompletionUrl(url: String): Boolean {
    val u = url.lowercase()
    if (u.startsWith("petheal://")) return true
    if (!u.startsWith("http://") && !u.startsWith("https://")) return false
    // Halaman Snap transaksi (vtweb) tidak pernah mengandung penanda ini.
    val markers = listOf(
        "transaction_status=capture",
        "transaction_status=settlement",
        "/finish", "finish?",
        "payment_success", "payment-success",
        "success", "successful", "settlement", "berhasil"
    )
    return markers.any { u.contains(it) }
}

/**
 * Animated payment result dialog overlay.
 */
@Composable
fun PaymentResultDialog(
    status: String,
    orderId: String,
    paymentType: String?,
    titleOverride: String? = null,
    onDismiss: () -> Unit,
    modifier: Modifier = Modifier
) {
    val bgColor = Color.White
    val textPrimary = OnBackground
    val textSecondary = TextSecondary

    val icon: ImageVector
    val iconColor: Color
    val title: String
    val message: String
    when (status) {
        "success" -> { icon = Icons.Filled.CheckCircle; iconColor = Brand.primary; title = "Pembayaran Selesai"; message = "Pembayaran Anda tercatat. Status booking terbaru akan dimuat ulang otomatis." }
        "pending" -> { icon = Icons.Filled.Schedule; iconColor = Tertiary; title = "Pembayaran Diproses"; message = "Pembayaran Anda sedang diverifikasi. Status booking akan diperbarui otomatis." }
        "cancelled" -> { icon = Icons.Outlined.Cancel; iconColor = TextTertiary; title = "Pembayaran Dibatalkan"; message = "Tidak ada dana yang terpotong. Anda bisa memulai pembayaran lagi dari detail booking." }
        else -> { icon = Icons.Filled.Cancel; iconColor = ErrorStrong; title = "Pembayaran Gagal"; message = "Checkout tidak selesai. Silakan coba lagi." }
    }

    val infiniteTransition = rememberInfiniteTransition()
    val scale by infiniteTransition.animateFloat(
        initialValue = 1f, targetValue = if (status == "success") 1.1f else 1f,
        animationSpec = infiniteRepeatable(animation = tween(800), repeatMode = RepeatMode.Reverse)
    )

    Box(
        modifier = Modifier.fillMaxSize().background(Color.Black.copy(alpha = 0.5f)).clickable(onClick = onDismiss)
    ) {
        Card(
            modifier = modifier.fillMaxWidth().padding(24.dp),
            shape = RoundedCornerShape(24.dp),
            colors = CardDefaults.cardColors(containerColor = bgColor),
            elevation = CardDefaults.cardElevation(defaultElevation = 8.dp)
        ) {
            Column(
                modifier = Modifier.fillMaxWidth().padding(32.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(16.dp)
            ) {
                Box(
                    modifier = Modifier.size(80.dp).clip(CircleShape).background(iconColor.copy(alpha = 0.1f)),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(imageVector = icon, contentDescription = null, tint = iconColor, modifier = Modifier.size(50.dp).scale(scale))
                }
                titleOverride?.let {
                    Text(text = it, fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = textSecondary, textAlign = TextAlign.Center)
                }
                Text(text = title, fontSize = 22.sp, fontWeight = FontWeight.Bold, color = textPrimary, textAlign = TextAlign.Center)
                Text(text = message, fontSize = 14.sp, color = textSecondary, textAlign = TextAlign.Center, lineHeight = 20.sp)
                
                if (orderId.isNotBlank()) {
                    Surface(shape = RoundedCornerShape(8.dp), color = SurfaceMuted) {
                        Text(text = "Order: $orderId", fontSize = 11.sp, color = textSecondary, modifier = Modifier.padding(horizontal = 12.dp, vertical = 6.dp), fontFamily = androidx.compose.ui.text.font.FontFamily.Monospace)
                    }
                }
                
                if (paymentType != null) {
                    Surface(shape = RoundedCornerShape(50), color = Outline) {
                        Row(
                            modifier = Modifier.padding(horizontal = 12.dp, vertical = 7.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Icon(Icons.Filled.Payment, contentDescription = null, modifier = Modifier.size(16.dp), tint = textSecondary)
                            Spacer(Modifier.width(6.dp))
                            Text(text = paymentType.replace("_", " ").uppercase(), fontSize = 11.sp, fontWeight = FontWeight.Medium, color = textSecondary)
                        }
                    }
                }
                
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.Center, modifier = Modifier.padding(top = 8.dp)) {
                    CircularProgressIndicator(strokeWidth = 2.dp, modifier = Modifier.size(16.dp), color = textSecondary.copy(alpha = 0.5f))
                    Spacer(Modifier.width(8.dp))
                    Text(text = "Kembali otomatis...", fontSize = 11.sp, color = textSecondary.copy(alpha = 0.7f))
                }
            }
        }
    }
}

/**
 * Error screen for when snap token creation fails.
 */
@Composable
fun PaymentErrorScreen(
    title: String,
    subtitle: String,
    error: String,
    onRetry: () -> Unit,
    onNavigateBack: () -> Unit,
    textPrimary: Color,
    textSecondary: Color
) {
    Column(modifier = Modifier.fillMaxSize().statusBarsPadding().navigationBarsPadding().padding(24.dp).verticalScroll(rememberScrollState()), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
        Box(modifier = Modifier.size(92.dp).clip(RoundedCornerShape(28.dp)).background(ErrorStrong.copy(alpha = 0.1f)), contentAlignment = Alignment.Center) {
            Icon(Icons.Filled.Error, contentDescription = null, tint = ErrorStrong, modifier = Modifier.size(40.dp))
        }
        Spacer(Modifier.height(24.dp))
        Text(title, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = textSecondary)
        Spacer(Modifier.height(4.dp))
        Text("Pembayaran Gagal Dimulai", fontSize = 24.sp, fontWeight = FontWeight.Bold, color = textPrimary, textAlign = TextAlign.Center)
        Spacer(Modifier.height(8.dp))
        Text(subtitle, fontSize = 13.sp, color = textSecondary, textAlign = TextAlign.Center, lineHeight = 20.sp)
        Spacer(Modifier.height(12.dp))
        Card(
            modifier = Modifier.fillMaxWidth().padding(vertical = 8.dp),
            shape = RoundedCornerShape(20.dp),
            colors = CardDefaults.cardColors(containerColor = ErrorStrong.copy(alpha = 0.05f)),
            border = BorderStroke(1.dp, ErrorStrong.copy(alpha = 0.12f))
        ) {
            Text(error, fontSize = 14.sp, color = Error, textAlign = TextAlign.Center, modifier = Modifier.padding(16.dp))
        }
        Spacer(Modifier.height(24.dp))
        Button(onClick = onRetry, modifier = Modifier.fillMaxWidth().height(48.dp), shape = RoundedCornerShape(12.dp), colors = ButtonDefaults.buttonColors(containerColor = Brand.primary, contentColor = Color.White)) {
            Icon(Icons.Filled.Refresh, null, modifier = Modifier.size(20.dp))
            Spacer(Modifier.width(8.dp))
            Text("Coba Lagi", fontWeight = FontWeight.Bold)
        }
        Spacer(Modifier.height(12.dp))
        OutlinedButton(onClick = onNavigateBack, modifier = Modifier.fillMaxWidth().height(48.dp), shape = RoundedCornerShape(12.dp)) {
            Icon(Icons.Filled.ArrowBack, null, modifier = Modifier.size(20.dp))
            Spacer(Modifier.width(8.dp))
            Text("Kembali", fontWeight = FontWeight.SemiBold)
        }
    }
}

/**
 * Payment result screen shown after the payment flow completes.
 */
@Composable
fun PaymentResultScreen(
    orderId: String,
    status: String,
    message: String?,
    booking: Booking? = null,
    clinicName: String? = null,
    clinicAddress: String? = null,
    clinicColor: String? = null,
    // Pembayaran BIAYA TAMBAHAN rekam medis (record di-refresh setelah bayar):
    // menghasilkan bukti sekualitas bukti booking + rincian tindakan/obat.
    medicalRecord: MedicalRecord? = null,
    // payment_type dari callback Midtrans (nullable; '-' bila tak diketahui).
    paymentMethodLabel: String? = null,
    // Dipakai layar "pending": muat ulang booking dari server sampai
    // pembayaran tercatat, lalu tampilan berubah menjadi sukses.
    bookingId: Int? = null,
    onRefreshBooking: (() -> Unit)? = null,
    onNavigateToBookings: () -> Unit,
    onNavigateBack: () -> Unit
) {
    val bgColor = Brand.page
    val surfaceColor = Brand.card
    val textPrimary = OnBackground
    val textSecondary = TextSecondary
    var showReceipt by rememberSaveable { mutableStateOf(false) }
    var receiptAutoOpened by rememberSaveable { mutableStateOf(false) }

    // MULTI-CLINIC: kop bukti mengikuti klinik milik dokumen yang dicetak.
    // Parameter dari navigasi tetap dipakai bila cocok; record/booking jadi
    // sumber utama supaya tidak pernah tercetak klinik yang salah.
    val effectiveClinicName = medicalRecord?.clinic?.name ?: booking?.clinic?.name ?: clinicName
    val effectiveClinicAddress = medicalRecord?.clinic?.address ?: booking?.clinic?.address ?: clinicAddress
    val effectiveClinicColor = medicalRecord?.clinic?.primaryColor ?: booking?.clinic?.primaryColor ?: clinicColor

    // Sumber kebenaran status adalah server. Callback Midtrans dapat memicu
    // halaman ini dengan "pending" padahal settlement sudah tercatat; begitu
    // booking yang dimuat ulang sudah LUNAS, tampilan ikut berubah.
    //
    // Penting: `dp_paid`/`partial` BUKAN lunas. Status itu berarti booking
    // sudah pernah dibayar sebagian (mis. DP), sedangkan halaman ini bisa
    // sedang menagih PELUNASAN. Menganggapnya lunas membuat layar menampilkan
    // "Pembayaran Berhasil" padahal sisa tagihan belum dibayar.
    val bookingFullyPaid = booking != null && (
        booking.paymentStatus?.lowercase() == "paid" ||
            (booking.remainingAmount
                ?: ((booking.totalAmount ?: 0.0) - (booking.paidAmount ?: 0.0))) <= 0.01
        )
    val effectiveStatus = if (status == "pending" && bookingFullyPaid) "success" else status

    LaunchedEffect(status, bookingId, bookingFullyPaid) {
        if (status != "pending" || bookingId == null || bookingFullyPaid) return@LaunchedEffect

        // ~1 menit, berhenti otomatis saat layar ditutup. Cukup untuk
        // menangkap webhook settlement yang datang beberapa detik kemudian.
        repeat(12) {
            kotlinx.coroutines.delay(5000)
            onRefreshBooking?.invoke()
        }
    }

    // Bukti biaya tambahan HANYA dari data record nyata yang terbayar.
    val extraReceipt = remember(medicalRecord, effectiveStatus, orderId, paymentMethodLabel) {
        if (effectiveStatus == "success" && medicalRecord != null &&
            (medicalRecord.extraPaymentPaidAmount ?: 0.0) > 0.01
        ) {
            medicalRecord.toExtraPaymentReceipt(
                clinicName = medicalRecord.clinic?.name,
                clinicAddress = medicalRecord.clinic?.address,
                referenceOrderId = orderId,
                paymentMethodLabel = paymentMethodLabel
            )
        } else null
    }
    val bookingProof = effectiveStatus == "success" && booking != null &&
        ((booking.paidAmount ?: 0.0) > 0.01 ||
            booking.paymentStatus?.lowercase() in setOf("paid", "dp_paid", "partial"))
    val hasPaymentProof = bookingProof || extraReceipt != null

    LaunchedEffect(hasPaymentProof) {
        if (hasPaymentProof && !receiptAutoOpened) {
            receiptAutoOpened = true
            showReceipt = true
        }
    }

    val icon: ImageVector
    val titleColor: Color
    val subtitle: String
    val eyebrow: String
    when (effectiveStatus) {
        "success" -> {
            icon = Icons.Filled.CheckCircle
            titleColor = Brand.primary
            subtitle = if (hasPaymentProof) {
                "Pembayaran tercatat. Bukti pembayaran siap disimpan atau dibagikan."
            } else {
                "Pembayaran tercatat dan status booking dimuat ulang."
            }
            eyebrow = if (extraReceipt != null) {
                "Biaya tambahan rekam medis"
            } else {
                "Pembayaran booking diperbarui"
            }
        }
        "pending" -> {
            icon = Icons.Filled.Schedule
            titleColor = Tertiary
            subtitle = "Pembayaran sudah dikirim dan sedang diverifikasi. Halaman ini memperbarui status secara otomatis."
            eyebrow = "Menunggu konfirmasi"
        }
        else -> {
            icon = Icons.Filled.Cancel
            titleColor = ErrorStrong
            subtitle = "Pembayaran tidak selesai. Anda bisa mencoba lagi dari detail booking."
            eyebrow = "Checkout perlu perhatian"
        }
    }

    Box(modifier = Modifier.fillMaxSize().background(bgColor)) {
        Column(modifier = Modifier.fillMaxSize().statusBarsPadding().navigationBarsPadding().verticalScroll(rememberScrollState()).padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally) {
            // Status bar sudah ditangani statusBarsPadding(); sisakan napas kecil saja.
            Spacer(Modifier.height(8.dp))
            Surface(
                shape = RoundedCornerShape(32.dp),
                color = titleColor.copy(alpha = 0.1f),
                border = BorderStroke(1.dp, titleColor.copy(alpha = 0.15f))
            ) {
                Box(
                    modifier = Modifier
                        .size(112.dp)
                        .clip(RoundedCornerShape(32.dp)),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(imageVector = icon, contentDescription = null, tint = titleColor, modifier = Modifier.size(60.dp))
                }
            }
            Spacer(Modifier.height(28.dp))
            Surface(
                shape = RoundedCornerShape(999.dp),
                color = surfaceColor,
                border = BorderStroke(1.dp, Outline)
            ) {
                Text(
                    text = eyebrow,
                    modifier = Modifier.padding(horizontal = 14.dp, vertical = 8.dp),
                    fontSize = 11.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = textSecondary
                )
            }
            Spacer(Modifier.height(16.dp))
            Text(text = when (effectiveStatus) { "success" -> "Pembayaran Berhasil"; "pending" -> "Menunggu Konfirmasi"; else -> "Pembayaran Gagal" }, fontSize = 26.sp, fontWeight = FontWeight.Bold, color = textPrimary, textAlign = TextAlign.Center)
            Spacer(Modifier.height(10.dp))
            Text(text = subtitle, fontSize = 14.sp, color = textSecondary, textAlign = TextAlign.Center, lineHeight = 22.sp)
            Spacer(Modifier.height(24.dp))
            Card(
                modifier = Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(20.dp),
                colors = CardDefaults.cardColors(containerColor = surfaceColor),
                elevation = CardDefaults.cardElevation(0.dp)
            ) {
                Column(
                    modifier = Modifier.padding(18.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Text("ID Pesanan", fontSize = 12.sp, color = textSecondary, fontWeight = FontWeight.Medium)
                        Text(orderId, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = textPrimary)
                    }

                    message?.let {
                        Surface(
                            shape = RoundedCornerShape(16.dp),
                            color = when (effectiveStatus) {
                                "success" -> Brand.primary.copy(alpha = 0.08f)
                                "pending" -> Tertiary.copy(alpha = 0.08f)
                                else -> ErrorStrong.copy(alpha = 0.08f)
                            }
                        ) {
                            Text(
                                it,
                                fontSize = 13.sp,
                                color = when (effectiveStatus) {
                                    "success" -> Brand.primary
                                    "pending" -> Tertiary
                                    else -> ErrorStrong
                                },
                                modifier = Modifier.padding(14.dp),
                                lineHeight = 20.sp
                            )
                        }
                    }
                }
            }

            if (extraReceipt != null) {
                // Bukti biaya tambahan: kartu & sheet yang sama persis
                // dengan bukti booking, isinya rincian tindakan/obat.
                Spacer(Modifier.height(20.dp))
                PaymentReceiptPreviewCard(
                    receipt = extraReceipt,
                    clinicColor = effectiveClinicColor,
                    onOpen = { showReceipt = true }
                )
            } else if (hasPaymentProof && booking != null) {
                Spacer(Modifier.height(20.dp))
                PaymentReceiptPreviewCard(
                    booking = booking,
                    clinicName = effectiveClinicName,
                    clinicAddress = effectiveClinicAddress,
                    clinicColor = effectiveClinicColor,
                    orderId = orderId,
                    onOpen = { showReceipt = true }
                )
            }

            Spacer(Modifier.height(32.dp))

            // Status "pending" tidak boleh menjadi jalan buntu: beri aksi
            // manual untuk memeriksa ulang ke server.
            if (status == "pending") {
                OutlinedButton(
                    onClick = { onRefreshBooking?.invoke() },
                    modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp),
                    shape = RoundedCornerShape(14.dp),
                    border = BorderStroke(1.dp, Tertiary.copy(alpha = 0.45f))
                ) {
                    Icon(Icons.Filled.Refresh, null, tint = Tertiary, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(8.dp))
                    Text(
                        "Cek status pembayaran",
                        color = Tertiary,
                        fontWeight = FontWeight.SemiBold,
                        fontSize = 14.sp
                    )
                }
                Spacer(Modifier.height(12.dp))
            }

            Button(onClick = onNavigateToBookings, modifier = Modifier.fillMaxWidth().height(54.dp), shape = RoundedCornerShape(16.dp), colors = ButtonDefaults.buttonColors(containerColor = Brand.primary, contentColor = Color.White)) {
                Icon(Icons.Filled.List, null, modifier = Modifier.size(20.dp))
                Spacer(Modifier.width(8.dp))
                Text("Buka Booking Saya", fontWeight = FontWeight.Bold, fontSize = 16.sp)
            }
            Spacer(Modifier.height(12.dp))
            OutlinedButton(
                onClick = onNavigateBack,
                modifier = Modifier.fillMaxWidth().height(52.dp),
                shape = RoundedCornerShape(16.dp),
                border = BorderStroke(1.dp, Outline)
            ) {
                Text("Kembali ke Beranda", color = textPrimary, fontWeight = FontWeight.SemiBold)
            }
        }
    }

    if (showReceipt && extraReceipt != null) {
        PaymentReceiptSheet(
            receipt = extraReceipt,
            clinicColor = effectiveClinicColor,
            onDismiss = { showReceipt = false }
        )
    } else if (showReceipt && booking != null) {
        PaymentReceiptSheet(
            booking = booking,
            clinicName = effectiveClinicName,
            clinicAddress = effectiveClinicAddress,
            clinicColor = effectiveClinicColor,
            orderId = orderId,
            onDismiss = { showReceipt = false }
        )
    }
}
