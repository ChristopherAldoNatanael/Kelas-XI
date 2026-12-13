package com.christopheraldoo.petheal.ui.screens.payment

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Cancel
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Schedule
import androidx.compose.material.icons.filled.WarningAmber
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.christopheraldoo.petheal.data.model.Booking
import com.christopheraldoo.petheal.data.model.MedicalRecord
import com.christopheraldoo.petheal.ui.components.PaymentReceiptPreviewCard
import com.christopheraldoo.petheal.ui.components.PaymentReceiptSheet
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.util.formatRupiah
import com.christopheraldoo.petheal.util.toExtraPaymentReceipt
import com.christopheraldoo.petheal.util.toPaymentReceipt
import java.util.Locale

/**
 * Layar dan dialog hasil pembayaran.
 *
 * Berkas terpisah dari `PaymentScreen.kt` (yang menangani WebView Snap) supaya
 * presentasi hasil tidak tercampur dengan logika pembayaran. Kontrak parameter
 * sama dengan pemanggil di `PaymentScreen` dan `PetHealNavHost`.
 *
 * Prinsip yang dipegang: status pada semua komponen di sini berasal dari
 * verifikasi backend (`PaymentViewModel.resolveFinalStatus`), tidak pernah dari
 * parameter URL Midtrans. `onRefreshBooking` dipakai untuk meminta status
 * terbaru selama masih "pending".
 */

/** Layar galat ketika token pembayaran belum sempat dibuat. */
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
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Brand.page)
            .statusBarsPadding()
            .navigationBarsPadding()
            .padding(24.dp),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(20.dp),
            color = Brand.card,
            border = BorderStroke(1.dp, Brand.border),
            modifier = Modifier.fillMaxWidth()
        ) {
            Column(
                modifier = Modifier.padding(20.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Box(
                    modifier = Modifier
                        .size(52.dp)
                        .clip(CircleShape)
                        .background(Brand.roseSoft),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        imageVector = Icons.Filled.WarningAmber,
                        contentDescription = null,
                        tint = Brand.rose,
                        modifier = Modifier.size(26.dp)
                    )
                }
                Spacer(Modifier.height(12.dp))
                Text(
                    text = title,
                    fontSize = 17.sp,
                    fontWeight = FontWeight.Bold,
                    color = textPrimary,
                    textAlign = TextAlign.Center
                )
                if (subtitle.isNotBlank()) {
                    Spacer(Modifier.height(2.dp))
                    Text(
                        text = subtitle,
                        fontSize = 12.sp,
                        color = textSecondary,
                        textAlign = TextAlign.Center
                    )
                }
                Spacer(Modifier.height(12.dp))
                Text(
                    text = error,
                    fontSize = 13.sp,
                    color = textPrimary,
                    textAlign = TextAlign.Center
                )
                Spacer(Modifier.height(20.dp))
                Button(
                    onClick = onRetry,
                    modifier = Modifier
                        .fillMaxWidth()
                        .heightIn(min = 48.dp)
                        .testTag(PaymentTestTags.Retry),
                    shape = RoundedCornerShape(12.dp),
                    colors = ButtonDefaults.buttonColors(
                        containerColor = Brand.primary,
                        contentColor = Color.White
                    )
                ) {
                    Text("Coba lagi", fontWeight = FontWeight.SemiBold)
                }
                Spacer(Modifier.height(4.dp))
                TextButton(
                    onClick = onNavigateBack,
                    modifier = Modifier
                        .fillMaxWidth()
                        .testTag(PaymentTestTags.Back)
                ) {
                    Text("Kembali", color = textSecondary, fontWeight = FontWeight.Medium)
                }
            }
        }
    }
}

/** Dialog hasil pembayaran di atas WebView (setelah verifikasi backend). */
@Composable
fun PaymentResultDialog(
    status: String,
    orderId: String?,
    paymentType: String?,
    titleOverride: String,
    onDismiss: () -> Unit,
    modifier: Modifier = Modifier
) {
    val isSuccess = status.equals("success", ignoreCase = true)
    val isPending = status.equals("pending", ignoreCase = true)
    val accent = when {
        isSuccess -> Brand.success
        isPending -> Brand.amber
        else -> Brand.rose
    }
    val icon: ImageVector = when {
        isSuccess -> Icons.Filled.CheckCircle
        isPending -> Icons.Filled.Schedule
        else -> Icons.Filled.Cancel
    }
    val headline = when {
        isSuccess -> "Pembayaran berhasil"
        isPending -> "Menunggu pembayaran"
        else -> "Pembayaran belum selesai"
    }

    Surface(
        modifier = modifier
            .padding(24.dp)
            .fillMaxWidth(),
        shape = RoundedCornerShape(20.dp),
        color = Brand.card,
        shadowElevation = 8.dp
    ) {
        Column(
            modifier = Modifier.padding(20.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Icon(icon, contentDescription = null, tint = accent, modifier = Modifier.size(40.dp))
            Spacer(Modifier.height(10.dp))
            Text(headline, fontSize = 17.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
            Spacer(Modifier.height(2.dp))
            Text(
                titleOverride,
                fontSize = 12.sp,
                color = Brand.textSecondary,
                textAlign = TextAlign.Center
            )
            if (!orderId.isNullOrBlank()) {
                Spacer(Modifier.height(10.dp))
                Text(
                    "No. transaksi: $orderId",
                    fontSize = 11.sp,
                    color = Brand.textTertiary,
                    textAlign = TextAlign.Center
                )
            }
            if (!paymentType.isNullOrBlank()) {
                Text(
                    "Metode: ${paymentType.uppercase(Locale.US)}",
                    fontSize = 11.sp,
                    color = Brand.textTertiary
                )
            }
            Spacer(Modifier.height(16.dp))
            Button(
                onClick = onDismiss,
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(min = 48.dp),
                shape = RoundedCornerShape(12.dp),
                colors = ButtonDefaults.buttonColors(
                    containerColor = Brand.primary,
                    contentColor = Color.White
                )
            ) {
                Text("Lihat detail", fontWeight = FontWeight.SemiBold)
            }
        }
    }
}

/**
 * Layar hasil pembayaran penuh (setelah kembali dari Snap).
 *
 * Status "pending" memicu permintaan status ke backend setiap 5 detik
 * (maksimal 12 kali / ±1 menit). Pengguna tidak dibiarkan menatap status
 * "menunggu" yang tidak pernah berubah tanpa usaha.
 */
@Composable
fun PaymentResultScreen(
    orderId: String,
    status: String,
    message: String,
    booking: Booking?,
    clinicName: String?,
    clinicAddress: String?,
    clinicColor: String?,
    medicalRecord: MedicalRecord?,
    paymentMethodLabel: String?,
    bookingId: Int?,
    onRefreshBooking: () -> Unit,
    onNavigateToBookings: () -> Unit,
    onNavigateBack: () -> Unit
) {
    val isSuccess = status.equals("success", ignoreCase = true)
    val isPending = status.equals("pending", ignoreCase = true)
    val accent = when {
        isSuccess -> Brand.success
        isPending -> Brand.amber
        else -> Brand.rose
    }
    val icon: ImageVector = when {
        isSuccess -> Icons.Filled.CheckCircle
        isPending -> Icons.Filled.Schedule
        else -> Icons.Filled.Cancel
    }
    val headline = when {
        isSuccess -> "Pembayaran berhasil"
        isPending -> "Menunggu penyelesaian"
        else -> "Pembayaran belum berhasil"
    }

    var showReceipt by rememberSaveable { mutableStateOf(false) }

    val receipt = remember(booking, medicalRecord, clinicName, clinicAddress, orderId, paymentMethodLabel) {
        when {
            medicalRecord != null -> medicalRecord.toExtraPaymentReceipt(
                clinicName = clinicName,
                clinicAddress = clinicAddress,
                referenceOrderId = orderId,
                paymentMethodLabel = paymentMethodLabel
            )
            booking != null -> booking.toPaymentReceipt(
                clinicName = clinicName,
                clinicAddress = clinicAddress,
                reference = orderId
            )
            else -> null
        }
    }

    LaunchedEffect(isPending, bookingId) {
        if (!isPending || bookingId == null) return@LaunchedEffect
        repeat(12) {
            kotlinx.coroutines.delay(5_000)
            onRefreshBooking()
        }
    }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(Brand.page)
            .verticalScroll(rememberScrollState())
            .statusBarsPadding()
            .navigationBarsPadding()
            .padding(horizontal = 20.dp, vertical = 24.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Box(
            modifier = Modifier
                .size(64.dp)
                .clip(CircleShape)
                .background(accent.copy(alpha = 0.12f)),
            contentAlignment = Alignment.Center
        ) {
            Icon(icon, contentDescription = null, tint = accent, modifier = Modifier.size(32.dp))
        }
        Spacer(Modifier.height(14.dp))
        Text(
            text = headline,
            modifier = Modifier.testTag(PaymentTestTags.Headline),
            fontSize = 19.sp,
            fontWeight = FontWeight.Bold,
            color = Brand.textPrimary,
            textAlign = TextAlign.Center
        )
        if (message.isNotBlank()) {
            Spacer(Modifier.height(6.dp))
            Text(
                text = message,
                fontSize = 13.sp,
                color = Brand.textSecondary,
                textAlign = TextAlign.Center
            )
        }
        Spacer(Modifier.height(16.dp))

        Surface(
            shape = RoundedCornerShape(16.dp),
            color = Brand.card,
            border = BorderStroke(1.dp, Brand.border),
            modifier = Modifier.fillMaxWidth()
        ) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                ResultRow("No. transaksi", orderId)
                receipt?.let { ResultRow("Total", formatRupiah(it.totalAmount)) }
                if (!paymentMethodLabel.isNullOrBlank()) {
                    ResultRow("Metode", paymentMethodLabel.uppercase(Locale.US))
                }
                if (!clinicName.isNullOrBlank()) {
                    ResultRow("Klinik", clinicName)
                }
            }
        }

        if (isPending) {
            Spacer(Modifier.height(12.dp))
            Text(
                text = "Status diperbarui otomatis. Anda juga dapat memeriksanya kembali dari detail booking.",
                fontSize = 12.sp,
                color = Brand.textSecondary,
                textAlign = TextAlign.Center
            )
        }

        if (receipt != null) {
            Spacer(Modifier.height(16.dp))
            PaymentReceiptPreviewCard(
                receipt = receipt,
                clinicColor = clinicColor,
                onOpen = { showReceipt = true }
            )
        }

        Spacer(Modifier.height(20.dp))
        Button(
            onClick = onNavigateToBookings,
            modifier = Modifier
                .fillMaxWidth()
                .heightIn(min = 50.dp)
                .testTag(PaymentTestTags.PrimaryAction),
            shape = RoundedCornerShape(12.dp),
            colors = ButtonDefaults.buttonColors(
                containerColor = Brand.primary,
                contentColor = Color.White
            )
        ) {
            Text("Lihat booking saya", fontWeight = FontWeight.SemiBold)
        }
        Spacer(Modifier.height(6.dp))
        TextButton(onClick = onNavigateBack, modifier = Modifier.fillMaxWidth()) {
            Text("Kembali ke Beranda", color = Brand.textSecondary, fontWeight = FontWeight.Medium)
        }
    }

    if (showReceipt && receipt != null) {
        PaymentReceiptSheet(
            receipt = receipt,
            clinicColor = clinicColor,
            onDismiss = { showReceipt = false }
        )
    }
}

@Composable
private fun ResultRow(label: String, value: String) {
    Row(
        modifier = Modifier.fillMaxWidth(),
        horizontalArrangement = Arrangement.SpaceBetween,
        verticalAlignment = Alignment.Top
    ) {
        Text(label, fontSize = 12.sp, color = Brand.textSecondary)
        Spacer(Modifier.width(12.dp))
        Text(
            text = value,
            fontSize = 12.5.sp,
            fontWeight = FontWeight.SemiBold,
            color = Brand.textPrimary,
            textAlign = TextAlign.End,
            modifier = Modifier.weight(1f, fill = false)
        )
    }
}

/**
 * Tag stabil untuk UI test hasil pembayaran. Jangan diganti tanpa
 * memperbarui `PaymentResultUiTest`.
 */
internal object PaymentTestTags {
    const val Headline = "payment_result_headline"
    const val PrimaryAction = "payment_result_primary_action"
    const val Retry = "payment_error_retry"
    const val Back = "payment_error_back"
}
