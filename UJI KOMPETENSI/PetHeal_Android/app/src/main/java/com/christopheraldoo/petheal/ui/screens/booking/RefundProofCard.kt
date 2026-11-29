package com.christopheraldoo.petheal.ui.screens.booking

import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.widget.Toast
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
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.FactCheck
import androidx.compose.material.icons.filled.OpenInNew
import androidx.compose.material.icons.filled.PictureAsPdf
import androidx.compose.material.icons.filled.ReceiptLong
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import coil.compose.AsyncImage
import com.christopheraldoo.petheal.data.model.RefundProof
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.theme.InfoStrong
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.Surface as SurfaceColor
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.TextTertiary
import com.christopheraldoo.petheal.util.formatRupiah

/**
 * Bukti transfer pengembalian dana dari kasir.
 *
 * Hanya ditampilkan bila server mengirim `refund_proofs`. Server sengaja tidak
 * mengirim path disk mentah; yang dipakai adalah URL publik yang sudah siap
 * dibuka aplikasi.
 *
 * Gambar dibuka di dalam aplikasi agar pemilik bisa mencocokkan nominal tanpa
 * keluar ke browser. PDF dibuka lewat aplikasi penampil dokumen perangkat.
 */
@Composable
fun RefundProofCard(
    proofs: List<RefundProof>,
    modifier: Modifier = Modifier
) {
    val visibleProofs = proofs.filter { !it.proofUrl.isNullOrBlank() }
    if (visibleProofs.isEmpty()) return

    val context = LocalContext.current
    var preview by remember { mutableStateOf<RefundProof?>(null) }

    Surface(
        modifier = modifier.fillMaxWidth(),
        shape = RoundedCornerShape(18.dp),
        color = SurfaceColor,
        border = BorderStroke(1.dp, Outline)
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(
                horizontalArrangement = Arrangement.spacedBy(10.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Box(
                    modifier = Modifier
                        .size(38.dp)
                        .clip(RoundedCornerShape(12.dp))
                        .background(Brand.primaryWash),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        Icons.Filled.FactCheck,
                        contentDescription = null,
                        tint = Brand.primaryDeep,
                        modifier = Modifier.size(20.dp)
                    )
                }
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    Text(
                        "Bukti transfer dari klinik",
                        fontSize = 13.5.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground
                    )
                    Text(
                        "Cocokkan nominal dan tanggal dengan mutasi rekening Anda.",
                        fontSize = 10.5.sp,
                        lineHeight = 15.sp,
                        color = TextSecondary
                    )
                }
            }

            visibleProofs.forEach { proof ->
                ProofRow(
                    proof = proof,
                    onOpen = {
                        if (proof.proofType == "pdf") {
                            openRefundProof(context, proof)
                        } else {
                            preview = proof
                        }
                    }
                )
            }

            Text(
                "Bukti diunggah oleh kasir klinik. Hubungi klinik bila nominal tidak sesuai.",
                fontSize = 10.sp,
                lineHeight = 14.sp,
                color = TextTertiary
            )
        }
    }

    preview?.let { proof ->
        RefundProofPreview(
            proof = proof,
            onDismiss = { preview = null },
            onOpenExternal = { openRefundProof(context, proof) }
        )
    }
}

@Composable
private fun ProofRow(
    proof: RefundProof,
    onOpen: () -> Unit
) {
    Surface(
        shape = RoundedCornerShape(14.dp),
        color = Brand.page,
        border = BorderStroke(1.dp, Outline.copy(alpha = 0.7f)),
        modifier = Modifier.fillMaxWidth()
    ) {
        Row(
            modifier = Modifier.padding(10.dp),
            horizontalArrangement = Arrangement.spacedBy(11.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            ProofThumbnail(proof)

            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Text(
                    formatRupiah(proof.amount ?: 0.0),
                    fontSize = 13.sp,
                    fontWeight = FontWeight.Bold,
                    color = InfoStrong
                )
                Text(
                    proof.methodLabel ?: "Transfer bank",
                    fontSize = 10.5.sp,
                    color = TextSecondary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                proof.reference?.takeIf { it.isNotBlank() }?.let { reference ->
                    Text(
                        "Ref. $reference",
                        fontSize = 9.5.sp,
                        color = TextTertiary,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
            }

            Surface(
                onClick = onOpen,
                shape = RoundedCornerShape(50),
                color = Brand.primaryWash,
                modifier = Modifier.heightIn(min = 40.dp)
            ) {
                Row(
                    modifier = Modifier.padding(horizontal = 10.dp, vertical = 8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Icon(
                        Icons.Filled.OpenInNew,
                        contentDescription = null,
                        tint = Brand.primaryDeep,
                        modifier = Modifier.size(14.dp)
                    )
                    Spacer(Modifier.width(4.dp))
                    Text(
                        if (proof.proofType == "pdf") "Buka" else "Lihat",
                        fontSize = 10.5.sp,
                        fontWeight = FontWeight.Bold,
                        color = Brand.primaryDeep
                    )
                }
            }
        }
    }
}

@Composable
private fun ProofThumbnail(proof: RefundProof) {
    Box(
        modifier = Modifier
            .size(56.dp)
            .clip(RoundedCornerShape(11.dp))
            .background(Brand.primaryWash),
        contentAlignment = Alignment.Center
    ) {
        if (proof.proofType == "pdf") {
            Icon(
                Icons.Filled.PictureAsPdf,
                contentDescription = "Dokumen bukti transfer",
                tint = Brand.primaryDeep,
                modifier = Modifier.size(26.dp)
            )
        } else {
            AsyncImage(
                model = proof.proofUrl,
                contentDescription = "Bukti transfer ${formatRupiah(proof.amount ?: 0.0)}",
                contentScale = ContentScale.Crop,
                modifier = Modifier.fillMaxSize()
            )
        }
    }
}

@Composable
private fun RefundProofPreview(
    proof: RefundProof,
    onDismiss: () -> Unit,
    onOpenExternal: () -> Unit
) {
    Dialog(
        onDismissRequest = onDismiss,
        properties = DialogProperties(usePlatformDefaultWidth = false)
    ) {
        Box(
            modifier = Modifier
                .fillMaxSize()
                .background(Color.Black)
                .statusBarsPadding()
                .navigationBarsPadding()
        ) {
            AsyncImage(
                model = proof.proofUrl,
                contentDescription = "Pratinjau bukti transfer",
                contentScale = ContentScale.Fit,
                modifier = Modifier
                    .fillMaxWidth()
                    .fillMaxSize()
                    .padding(horizontal = 16.dp, vertical = 72.dp)
            )

            Row(
                modifier = Modifier
                    .align(Alignment.TopStart)
                    .fillMaxWidth()
                    .padding(12.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Icon(
                    Icons.Filled.ReceiptLong,
                    contentDescription = null,
                    tint = Color.White,
                    modifier = Modifier.size(19.dp)
                )
                Spacer(Modifier.width(8.dp))
                Text(
                    "Bukti transfer",
                    color = Color.White,
                    fontSize = 14.sp,
                    fontWeight = FontWeight.Bold,
                    modifier = Modifier.weight(1f)
                )
                IconButton(onClick = onDismiss) {
                    Icon(
                        Icons.Filled.Close,
                        contentDescription = "Tutup pratinjau",
                        tint = Color.White
                    )
                }
            }

            Column(
                modifier = Modifier
                    .align(Alignment.BottomCenter)
                    .fillMaxWidth()
                    .padding(horizontal = 20.dp, vertical = 16.dp),
                verticalArrangement = Arrangement.spacedBy(4.dp)
            ) {
                Text(
                    formatRupiah(proof.amount ?: 0.0),
                    color = Color.White,
                    fontSize = 18.sp,
                    fontWeight = FontWeight.Bold
                )
                Text(
                    proof.methodLabel ?: "Transfer bank",
                    color = Color.White.copy(alpha = 0.78f),
                    fontSize = 12.sp
                )
                proof.reference?.takeIf { it.isNotBlank() }?.let {
                    Text(
                        "Referensi $it",
                        color = Color.White.copy(alpha = 0.62f),
                        fontSize = 11.sp
                    )
                }
                Spacer(Modifier.height(6.dp))
                TextButton(onClick = onOpenExternal) {
                    Icon(
                        Icons.Filled.OpenInNew,
                        contentDescription = null,
                        tint = Color.White,
                        modifier = Modifier.size(16.dp)
                    )
                    Spacer(Modifier.width(6.dp))
                    Text("Buka di browser", color = Color.White, fontSize = 12.sp)
                }
            }
        }
    }
}

private fun openRefundProof(context: Context, proof: RefundProof) {
    val url = proof.proofUrl?.takeIf { it.isNotBlank() } ?: return
    val intent = Intent(Intent.ACTION_VIEW, Uri.parse(url))
        .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)

    try {
        context.startActivity(intent)
    } catch (e: ActivityNotFoundException) {
        Toast.makeText(
            context,
            "Tidak ada aplikasi untuk membuka bukti transfer ini.",
            Toast.LENGTH_LONG
        ).show()
    }
}
