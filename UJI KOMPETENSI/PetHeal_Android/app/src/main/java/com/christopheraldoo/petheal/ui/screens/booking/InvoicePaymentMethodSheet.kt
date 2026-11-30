package com.christopheraldoo.petheal.ui.screens.booking

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ChevronRight
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Payments
import androidx.compose.material3.BottomSheetDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.christopheraldoo.petheal.data.model.Booking
import com.christopheraldoo.petheal.data.model.PaymentMethod
import com.christopheraldoo.petheal.ui.theme.AccentViolet
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.theme.ErrorSoft
import com.christopheraldoo.petheal.ui.theme.ErrorStrong
import com.christopheraldoo.petheal.ui.theme.InfoStrong
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.OutlineStrong
import com.christopheraldoo.petheal.ui.theme.Surface
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.TextTertiary
import com.christopheraldoo.petheal.ui.theme.WarningDeep
import com.christopheraldoo.petheal.ui.theme.WarningSoft
import com.christopheraldoo.petheal.ui.theme.WarningText
import com.christopheraldoo.petheal.util.formatRupiah

/**
 * Lembar pemilihan metode pelunasan.
 *
 * Memakai pengelompokan dan gaya kartu yang sama dengan halaman Buat Booking
 * agar pengguna mengenali pilihannya. Metode online langsung membuka Snap
 * pada kanal tersebut; opsi tunai hanya mencatat niat dan menunggu
 * konfirmasi kasir.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun InvoicePaymentMethodSheet(
    booking: Booking,
    methods: List<PaymentMethod>,
    isLoading: Boolean,
    error: String?,
    onRetry: () -> Unit,
    onDismiss: () -> Unit,
    onOnline: (PaymentMethod) -> Unit,
    onCash: () -> Unit,
    // Tunai hanya masuk akal saat DP sudah dibayar. Saat DP belum dibayar,
    // klinik belum mengamankan slot, jadi opsi kasir tidak ditampilkan.
    allowCash: Boolean = true
) {
    val paidAmount = booking.paidAmount ?: 0.0
    val isDpUnpaid = booking.paymentType == "dp" && paidAmount <= 0.0
    val remaining = booking.remainingAmount
        ?: ((booking.totalAmount ?: 0.0) - paidAmount)
    val amountDue = if (isDpUnpaid) {
        booking.dpAmount ?: ((booking.totalAmount ?: 0.0) * 0.5)
    } else remaining

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        containerColor = Surface,
        dragHandle = { BottomSheetDefaults.DragHandle(color = OutlineStrong) }
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .verticalScroll(rememberScrollState())
                .padding(horizontal = 20.dp)
                .padding(bottom = 32.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text(
                            if (isDpUnpaid) "Pilih metode pembayaran DP" else "Pilih metode pelunasan",
                            fontSize = 21.sp,
                            fontWeight = FontWeight.Bold,
                            color = OnBackground
                        )
                        Text(
                            "${booking.pet?.name ?: "Hewan"} · ${booking.doctor?.name ?: "Dokter"}",
                            fontSize = 13.sp,
                            color = TextSecondary,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )
                    }
                    // Selalu bisa ditutup, termasuk saat pemuatan gagal / 429.
                    IconButton(onClick = onDismiss, modifier = Modifier.size(36.dp)) {
                        Icon(
                            Icons.Filled.Close,
                            contentDescription = "Tutup pilihan metode",
                            tint = TextSecondary,
                            modifier = Modifier.size(20.dp)
                        )
                    }
                }
            }

            Surface(shape = RoundedCornerShape(16.dp), color = Brand.primaryWash) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 14.dp, vertical = 12.dp),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text(if (isDpUnpaid) "Uang muka (50%)" else "Sisa tagihan", fontSize = 13.sp, color = TextSecondary)
                    Text(
                        formatRupiah(amountDue),
                        fontSize = 20.sp,
                        fontWeight = FontWeight.ExtraBold,
                        color = Brand.primaryDeep
                    )
                }
            }

            if (isLoading) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(vertical = 24.dp),
                    horizontalArrangement = Arrangement.Center,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    CircularProgressIndicator(
                        modifier = Modifier.size(20.dp),
                        strokeWidth = 2.dp,
                        color = Brand.primary
                    )
                    Spacer(Modifier.width(10.dp))
                    Text("Memuat metode pembayaran...", fontSize = 13.sp, color = TextSecondary)
                }
            } else if (methods.isEmpty()) {
                Surface(shape = RoundedCornerShape(14.dp), color = ErrorSoft) {
                    Column(
                        modifier = Modifier.padding(14.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        Text(
                            error ?: "Metode pembayaran online belum tersedia untuk klinik ini.",
                            fontSize = 13.sp,
                            color = ErrorStrong
                        )
                        TextButton(onClick = onRetry) {
                            Text("Coba Lagi", fontWeight = FontWeight.SemiBold, color = ErrorStrong)
                        }
                    }
                }
            } else {
                val qrisMethods = methods.filter { it.type == "qris" }
                val bankMethods = methods.filter { it.type == "bank" }
                val ewalletMethods = methods.filter { it.type == "ewallet" }

                if (qrisMethods.isNotEmpty()) {
                    PaymentMethodGroup(
                        title = "QRIS",
                        methods = qrisMethods,
                        selectedMethod = null,
                        surface = Surface,
                        textPrimary = OnBackground,
                        textSecondary = TextSecondary,
                        accentColor = Brand.primary,
                        onSelect = onOnline
                    )
                }
                if (bankMethods.isNotEmpty()) {
                    PaymentMethodGroup(
                        title = "BANK TRANSFER",
                        methods = bankMethods,
                        selectedMethod = null,
                        surface = Surface,
                        textPrimary = OnBackground,
                        textSecondary = TextSecondary,
                        accentColor = InfoStrong,
                        onSelect = onOnline
                    )
                }
                if (ewalletMethods.isNotEmpty()) {
                    PaymentMethodGroup(
                        title = "E-WALLET",
                        methods = ewalletMethods,
                        selectedMethod = null,
                        surface = Surface,
                        textPrimary = OnBackground,
                        textSecondary = TextSecondary,
                        accentColor = AccentViolet,
                        onSelect = onOnline
                    )
                }
            }

            if (allowCash) {
                Surface(
                    onClick = onCash,
                    shape = RoundedCornerShape(16.dp),
                    color = WarningSoft,
                    border = BorderStroke(1.dp, WarningText.copy(alpha = 0.22f))
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(14.dp),
                        horizontalArrangement = Arrangement.spacedBy(12.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Box(
                            modifier = Modifier
                                .size(42.dp)
                                .clip(RoundedCornerShape(12.dp))
                                .background(Color.White.copy(alpha = 0.72f)),
                            contentAlignment = Alignment.Center
                        ) {
                            Icon(
                                Icons.Filled.Payments,
                                contentDescription = null,
                                tint = WarningDeep,
                                modifier = Modifier.size(22.dp)
                            )
                        }
                        Column(
                            modifier = Modifier.weight(1f),
                            verticalArrangement = Arrangement.spacedBy(2.dp)
                        ) {
                            Text(
                                "Bayar di tempat (tunai)",
                                fontSize = 14.sp,
                                fontWeight = FontWeight.Bold,
                                color = WarningText
                            )
                            Text(
                                "Bayar ke kasir saat tiba. Status lunas setelah dikonfirmasi.",
                                fontSize = 11.5.sp,
                                lineHeight = 16.sp,
                                color = WarningText.copy(alpha = 0.82f)
                            )
                        }
                        Icon(
                            Icons.Filled.ChevronRight,
                            contentDescription = null,
                            tint = WarningText,
                            modifier = Modifier.size(20.dp)
                        )
                    }
                }
            } else {
                Text(
                    "Pembayaran tunai tersedia setelah DP dikonfirmasi klinik.",
                    fontSize = 11.5.sp,
                    lineHeight = 17.sp,
                    color = TextTertiary
                )
            }

            TextButton(
                onClick = onDismiss,
                modifier = Modifier.fillMaxWidth()
            ) {
                Text(
                    "Tutup",
                    fontSize = 13.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = TextSecondary
                )
            }

            Text(
                "Untuk pembayaran online, Midtrans langsung membuka metode yang Anda pilih.",
                fontSize = 11.5.sp,
                lineHeight = 17.sp,
                color = TextTertiary
            )
        }
    }
}
