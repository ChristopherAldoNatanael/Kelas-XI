package com.christopheraldoo.petheal.ui.components

import com.christopheraldoo.petheal.ui.theme.PetHealRadius
import android.os.Build
import android.widget.Toast
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.Download
import androidx.compose.material.icons.filled.PictureAsPdf
import androidx.compose.material.icons.filled.ReceiptLong
import androidx.compose.material.icons.filled.Share
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.christopheraldoo.petheal.data.model.Booking
import com.christopheraldoo.petheal.ui.components.Dimens
import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.ClinicTheme
import com.christopheraldoo.petheal.ui.theme.InfoStrong
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.OnPrimaryStrong
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.OutlineStrong
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.Success
import com.christopheraldoo.petheal.ui.theme.Surface as SurfaceColor
import com.christopheraldoo.petheal.ui.theme.Tertiary
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.TextTertiary
import com.christopheraldoo.petheal.ui.theme.WarningDeep
import com.christopheraldoo.petheal.util.PaymentReceipt
import com.christopheraldoo.petheal.util.ReceiptStatus
import com.christopheraldoo.petheal.util.formatRupiah
import com.christopheraldoo.petheal.util.toPaymentReceipt

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PaymentReceiptSheet(
    booking: Booking,
    clinicName: String?,
    clinicAddress: String?,
    clinicColor: String?,
    orderId: String? = null,
    onDismiss: () -> Unit
) {
    // Varian booking: sumber data tetap Booking dari backend.
    val receipt = remember(booking, clinicName, clinicAddress, orderId) {
        booking.toPaymentReceipt(clinicName, clinicAddress, orderId)
    }
    PaymentReceiptSheet(
        receipt = receipt,
        clinicColor = clinicColor,
        onDismiss = onDismiss
    )
}

/**
 * Varian inti: bekerja dari PaymentReceipt jadi — bukti biaya tambahan
 * rekam medis memakai sheet, tombol simpan/bagikan, dan teks yang sama
 * persis dengan bukti booking. Tidak ada layout kedua yang bisa menyimpang.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PaymentReceiptSheet(
    receipt: PaymentReceipt,
    clinicColor: String?,
    onDismiss: () -> Unit
) {
    val context = LocalContext.current
    val accent = ClinicTheme.parsePrimaryColor(clinicColor)
    val sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)

    val saveLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.CreateDocument("image/png")
    ) { uri ->
        if (uri != null) {
            val bitmap = createPaymentReceiptBitmap(receipt, accent)
            val saved = writeReceiptToUri(context, bitmap, uri)
            Toast.makeText(
                context,
                if (saved) "Bukti pembayaran disimpan" else "Gagal menyimpan gambar",
                Toast.LENGTH_SHORT
            ).show()
        }
    }

    val savePdfLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.CreateDocument("application/pdf")
    ) { uri ->
        if (uri != null) {
            val bytes = createPaymentReceiptPdf(receipt, accent)
            val saved = bytes != null && writeReceiptPdfToUri(context, bytes, uri)
            Toast.makeText(
                context,
                if (saved) "Bukti pembayaran (PDF) disimpan" else "Gagal menyimpan PDF",
                Toast.LENGTH_SHORT
            ).show()
        }
    }

    fun saveImage() {
        try {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                val bitmap = createPaymentReceiptBitmap(receipt, accent)
                val savedUri = saveReceiptToGallery(context, bitmap, receipt.fileName())
                Toast.makeText(
                    context,
                    if (savedUri != null) {
                        "Bukti pembayaran disimpan ke Galeri/PetHeal"
                    } else {
                        "Gagal menyimpan gambar"
                    },
                    Toast.LENGTH_SHORT
                ).show()
            } else {
                saveLauncher.launch(receipt.fileName())
            }
        } catch (_: Exception) {
            Toast.makeText(context, "Gagal membuat gambar bukti", Toast.LENGTH_SHORT).show()
        }
    }

    fun savePdf() {
        val bytes = createPaymentReceiptPdf(receipt, accent)
        if (bytes == null) {
            Toast.makeText(context, "Gagal membuat PDF bukti", Toast.LENGTH_SHORT).show()
            return
        }
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            val savedUri = saveReceiptPdfToDownloads(context, bytes, receipt.pdfFileName())
            Toast.makeText(
                context,
                if (savedUri != null) {
                    "PDF disimpan ke Downloads/PetHeal"
                } else {
                    "Gagal menyimpan PDF"
                },
                Toast.LENGTH_SHORT
            ).show()
        } else {
            savePdfLauncher.launch(receipt.pdfFileName())
        }
    }

    fun sharePdf() {
        val shared = runCatching {
            val bytes = createPaymentReceiptPdf(receipt, accent)
            bytes != null && shareReceiptPdf(context, bytes, receipt)
        }.getOrDefault(false)

        if (!shared) {
            copyReceiptText(context, receipt)
            Toast.makeText(
                context,
                "PDF tidak dapat dibagikan. Teks bukti sudah disalin.",
                Toast.LENGTH_SHORT
            ).show()
        }
    }

    fun shareImage() {
        val shared = runCatching {
            val bitmap = createPaymentReceiptBitmap(receipt, accent)
            shareReceiptImage(context, bitmap, receipt)
        }.getOrDefault(false)

        if (!shared) {
            copyReceiptText(context, receipt)
            Toast.makeText(
                context,
                "Gambar tidak dapat dibagikan. Teks bukti sudah disalin.",
                Toast.LENGTH_SHORT
            ).show()
        }
    }

    fun copyText() {
        val copied = copyReceiptText(context, receipt)
        Toast.makeText(
            context,
            if (copied) "Teks bukti pembayaran disalin" else "Gagal menyalin teks",
            Toast.LENGTH_SHORT
        ).show()
    }

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        sheetState = sheetState,
        containerColor = Background,
        shape = RoundedCornerShape(topStart = 28.dp, topEnd = 28.dp),
        dragHandle = {
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(top = 10.dp, bottom = 4.dp),
                contentAlignment = Alignment.Center
            ) {
                Box(
                    Modifier
                        .width(40.dp)
                        .height(4.dp)
                        .background(OutlineStrong, RoundedCornerShape(2.dp))
                )
            }
        }
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .fillMaxHeight(0.92f)
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 20.dp, vertical = 8.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        "Bukti pembayaran",
                        fontSize = 20.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground
                    )
                    Text(
                        receipt.invoiceNumber,
                        fontSize = 12.sp,
                        color = TextSecondary
                    )
                }
                IconButton(onClick = ::copyText) {
                    Icon(
                        Icons.Filled.ContentCopy,
                        contentDescription = "Salin teks bukti",
                        tint = TextSecondary
                    )
                }
                IconButton(onClick = onDismiss) {
                    Icon(Icons.Filled.Close, contentDescription = "Tutup", tint = TextSecondary)
                }
            }

            Column(
                modifier = Modifier
                    .weight(1f)
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 16.dp)
            ) {
                ReceiptPaper(receipt = receipt, accent = accent)
                Spacer(Modifier.height(16.dp))
            }

            Surface(
                color = SurfaceColor,
                shadowElevation = 12.dp,
                modifier = Modifier.fillMaxWidth()
            ) {
                Column(
                    modifier = Modifier
                        .navigationBarsPadding()
                        .padding(horizontal = 16.dp, vertical = 12.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Button(
                            onClick = ::shareImage,
                            modifier = Modifier
                                .weight(1f)
                                .height(48.dp),
                            shape = RoundedCornerShape(13.dp),
                            contentPadding = PaddingValues(horizontal = 8.dp),
                            colors = ButtonDefaults.buttonColors(
                                containerColor = Primary,
                                contentColor = OnPrimaryStrong
                            )
                        ) {
                            Icon(Icons.Filled.Share, contentDescription = null, modifier = Modifier.size(17.dp))
                            Spacer(Modifier.width(6.dp))
                            Text("Bagikan gambar", fontWeight = FontWeight.Bold, fontSize = 13.sp)
                        }
                        OutlinedButton(
                            onClick = ::sharePdf,
                            modifier = Modifier
                                .weight(1f)
                                .height(48.dp),
                            shape = RoundedCornerShape(13.dp),
                            contentPadding = PaddingValues(horizontal = 8.dp)
                        ) {
                            Icon(Icons.Filled.PictureAsPdf, contentDescription = null, modifier = Modifier.size(17.dp))
                            Spacer(Modifier.width(6.dp))
                            Text("Bagikan PDF", fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
                        }
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedButton(
                            onClick = ::saveImage,
                            modifier = Modifier
                                .weight(1f)
                                .heightIn(min = Dimens.MinTouchTarget),
                            shape = RoundedCornerShape(13.dp),
                            contentPadding = PaddingValues(horizontal = 8.dp)
                        ) {
                            Icon(Icons.Filled.Download, contentDescription = null, modifier = Modifier.size(16.dp))
                            Spacer(Modifier.width(6.dp))
                            Text("Simpan PNG", fontWeight = FontWeight.SemiBold, fontSize = 12.sp)
                        }
                        OutlinedButton(
                            onClick = ::savePdf,
                            modifier = Modifier
                                .weight(1f)
                                .heightIn(min = Dimens.MinTouchTarget),
                            shape = RoundedCornerShape(13.dp),
                            contentPadding = PaddingValues(horizontal = 8.dp)
                        ) {
                            Icon(Icons.Filled.PictureAsPdf, contentDescription = null, modifier = Modifier.size(16.dp))
                            Spacer(Modifier.width(6.dp))
                            Text("Simpan PDF", fontWeight = FontWeight.SemiBold, fontSize = 12.sp)
                        }
                    }
                    Text(
                        "PNG 1080×1760 untuk galeri • PDF A4 untuk dokumen resmi",
                        modifier = Modifier.fillMaxWidth(),
                        fontSize = 11.sp,
                        color = TextTertiary,
                        textAlign = TextAlign.Center
                    )
                }
            }
        }
    }
}

@Composable
fun PaymentReceiptPreviewCard(
    booking: Booking,
    clinicName: String?,
    clinicAddress: String?,
    clinicColor: String?,
    orderId: String? = null,
    onOpen: () -> Unit,
    modifier: Modifier = Modifier
) {
    val receipt = remember(booking, clinicName, clinicAddress, orderId) {
        booking.toPaymentReceipt(clinicName, clinicAddress, orderId)
    }
    PaymentReceiptPreviewCard(
        receipt = receipt,
        clinicColor = clinicColor,
        onOpen = onOpen,
        modifier = modifier
    )
}

/** Kartu pratinjau berbasis receipt jadi (dipakai bukti booking & biaya tambahan). */
@Composable
fun PaymentReceiptPreviewCard(
    receipt: PaymentReceipt,
    clinicColor: String?,
    onOpen: () -> Unit,
    modifier: Modifier = Modifier
) {
    val accent = ClinicTheme.parsePrimaryColor(clinicColor)
    val statusColor = receiptStatusTone(receipt.status, accent)

    Surface(
        modifier = modifier.fillMaxWidth(),
        shape = RoundedCornerShape(PetHealRadius.xl),
        color = SurfaceColor,
        border = androidx.compose.foundation.BorderStroke(1.dp, Outline)
    ) {
        Column(
            modifier = Modifier.padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Surface(
                    shape = RoundedCornerShape(PetHealRadius.md),
                    color = accent.copy(alpha = 0.12f)
                ) {
                    Box(Modifier.size(40.dp), contentAlignment = Alignment.Center) {
                        Icon(
                            Icons.Filled.ReceiptLong,
                            contentDescription = null,
                            tint = accent,
                            modifier = Modifier.size(22.dp)
                        )
                    }
                }
                Spacer(Modifier.width(10.dp))
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        "Bukti pembayaran",
                        fontSize = 14.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground
                    )
                    Text(
                        receipt.invoiceNumber,
                        fontSize = 11.sp,
                        color = TextSecondary
                    )
                }
                ReceiptStatusPill(receipt.status, statusColor)
            }

            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.Bottom
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text("Dibayar", fontSize = 11.sp, color = TextTertiary)
                    Text(
                        formatRupiah(receipt.paidAmount),
                        fontSize = 22.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground
                    )
                }
                if (receipt.hasOutstanding) {
                    Column(horizontalAlignment = Alignment.End) {
                        Text("Sisa", fontSize = 11.sp, color = TextTertiary)
                        Text(
                            formatRupiah(receipt.remainingAmount),
                            fontSize = 14.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = WarningDeep
                        )
                    }
                }
            }

            Text(
                when {
                    receipt.status == ReceiptStatus.DP ->
                        "Bukti DP tersedia. Unduh atau bagikan sebagai bukti pembayaran resmi."
                    receipt.hasOutstanding ->
                        "Bukti pembayaran sebagian tersedia. Unduh atau bagikan sebagai bukti resmi."
                    else ->
                        "Pembayaran lunas. Unduh atau bagikan bukti pembayaran resmi."
                },
                fontSize = 11.sp,
                color = TextSecondary,
                lineHeight = 16.sp
            )

            OutlinedButton(
                onClick = onOpen,
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(min = Dimens.MinTouchTarget),
                shape = RoundedCornerShape(PetHealRadius.md),
                border = androidx.compose.foundation.BorderStroke(1.dp, accent.copy(alpha = 0.45f)),
                colors = ButtonDefaults.outlinedButtonColors(contentColor = accent)
            ) {
                Text("Lihat bukti pembayaran", fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
            }
        }
    }
}

@Composable
private fun ReceiptPaper(receipt: PaymentReceipt, accent: Color) {
    val statusColor = receiptStatusTone(receipt.status, accent)

    Surface(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(PetHealRadius.xxl),
        color = SurfaceColor,
        border = androidx.compose.foundation.BorderStroke(1.dp, Outline)
    ) {
        Column(
            modifier = Modifier.padding(20.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.Top
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        receipt.clinicName.ifBlank { "Klinik" },
                        fontSize = 16.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    if (receipt.clinicAddress.isNotBlank()) {
                        Text(
                            receipt.clinicAddress,
                            fontSize = 11.sp,
                            color = TextSecondary,
                            maxLines = 2,
                            overflow = TextOverflow.Ellipsis
                        )
                    }
                    Spacer(Modifier.height(8.dp))
                    Text(
                        "BUKTI PEMBAYARAN",
                        fontSize = 11.sp,
                        fontWeight = FontWeight.Bold,
                        color = TextTertiary,
                        letterSpacing = 1.sp
                    )
                    Text(
                        receipt.invoiceNumber,
                        fontSize = 12.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = OnBackground
                    )
                }
                ReceiptStatusPill(receipt.status, statusColor)
            }

            DashedDivider()

            Text(
                if (receipt.status == ReceiptStatus.DP) "DP DIBAYAR" else "TOTAL DIBAYAR",
                fontSize = 11.sp,
                fontWeight = FontWeight.Bold,
                color = TextTertiary,
                letterSpacing = 1.sp
            )
            Text(
                formatRupiah(receipt.paidAmount),
                fontSize = 30.sp,
                fontWeight = FontWeight.Bold,
                color = OnBackground
            )
            Text(
                if (receipt.hasOutstanding) {
                    "Sisa ${formatRupiah(receipt.remainingAmount)}"
                } else {
                    "Pembayaran lunas — terima kasih"
                },
                fontSize = 12.sp,
                color = if (receipt.hasOutstanding) WarningDeep else Success
            )

            DashedDivider()

            ReceiptDetailRow("Hewan", receipt.petName)
            ReceiptDetailRow("Dokter", receipt.doctorName)
            ReceiptDetailRow("Layanan", receipt.serviceName)
            ReceiptDetailRow("Jadwal", receipt.schedule)
            ReceiptDetailRow("Metode", receipt.paymentMethod)
            ReceiptDetailRow("Jenis", receipt.paymentType)

            DashedDivider()

            // Rincian biaya (mis. tindakan & obat) — hanya baris bernilai
            // nyata dari backend; bukti booking normal tidak punya baris ini.
            receipt.itemLines.forEach { (label, value) ->
                ReceiptAmountRow(label, value)
            }
            ReceiptAmountRow(receipt.totalLabel, formatRupiah(receipt.totalAmount))
            if (receipt.dpAmount > 0.01) {
                ReceiptAmountRow("DP awal", formatRupiah(receipt.dpAmount))
            }
            ReceiptAmountRow(
                "Dibayar",
                formatRupiah(receipt.paidAmount),
                valueColor = statusColor,
                bold = true
            )
            ReceiptAmountRow(
                "Sisa",
                formatRupiah(receipt.remainingAmount),
                valueColor = if (receipt.hasOutstanding) WarningDeep else statusColor,
                bold = true
            )

            DashedDivider()

            receipt.reference?.takeIf { it.isNotBlank() }?.let {
                ReceiptDetailRow("Referensi", it)
            }
            ReceiptDetailRow("Diterbitkan", receipt.issuedAt)

            Text(
                "Dokumen ini dibuat otomatis dan tidak memerlukan tanda tangan.",
                fontSize = 11.sp,
                color = TextTertiary,
                lineHeight = 15.sp
            )
        }
    }
}

@Composable
private fun ReceiptStatusPill(status: ReceiptStatus, color: Color) {
    Surface(
        shape = RoundedCornerShape(999.dp),
        color = color.copy(alpha = 0.12f)
    ) {
        Row(
            modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(4.dp)
        ) {
            Icon(
                Icons.Filled.CheckCircle,
                contentDescription = null,
                tint = color,
                modifier = Modifier.size(13.dp)
            )
            Text(
                status.label,
                fontSize = 11.sp,
                fontWeight = FontWeight.Bold,
                color = color
            )
        }
    }
}

@Composable
private fun ReceiptDetailRow(label: String, value: String) {
    Row(modifier = Modifier.fillMaxWidth()) {
        Text(
            label,
            modifier = Modifier.width(82.dp),
            fontSize = 11.sp,
            color = TextTertiary
        )
        Text(
            value,
            modifier = Modifier.weight(1f),
            fontSize = 12.sp,
            fontWeight = FontWeight.Medium,
            color = OnBackground,
            textAlign = TextAlign.End,
            maxLines = 2,
            overflow = TextOverflow.Ellipsis
        )
    }
}

@Composable
private fun ReceiptAmountRow(
    label: String,
    value: String,
    valueColor: Color = OnBackground,
    bold: Boolean = false
) {
    Row(modifier = Modifier.fillMaxWidth()) {
        Text(
            label,
            modifier = Modifier.weight(1f),
            fontSize = 12.sp,
            color = TextSecondary
        )
        Text(
            value,
            fontSize = 12.sp,
            fontWeight = if (bold) FontWeight.Bold else FontWeight.SemiBold,
            color = valueColor
        )
    }
}

@Composable
private fun DashedDivider() {
    Canvas(
        modifier = Modifier
            .fillMaxWidth()
            .height(1.dp)
    ) {
        drawLine(
            color = Outline,
            start = androidx.compose.ui.geometry.Offset(0f, 0f),
            end = androidx.compose.ui.geometry.Offset(size.width, 0f),
            strokeWidth = 1.dp.toPx(),
            pathEffect = PathEffect.dashPathEffect(floatArrayOf(10f, 8f))
        )
    }
}

private fun receiptStatusTone(status: ReceiptStatus, accent: Color): Color = when (status) {
    ReceiptStatus.PAID -> accent
    ReceiptStatus.DP -> Tertiary
    ReceiptStatus.PARTIAL -> InfoStrong
    ReceiptStatus.PENDING -> WarningDeep
}
