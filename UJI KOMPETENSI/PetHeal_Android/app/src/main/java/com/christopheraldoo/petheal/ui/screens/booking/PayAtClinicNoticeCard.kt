package com.christopheraldoo.petheal.ui.screens.booking

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.ErrorOutline
import androidx.compose.material.icons.filled.Payments
import androidx.compose.material.icons.filled.Schedule
import androidx.compose.material.icons.rounded.Check
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.christopheraldoo.petheal.ui.theme.Brand

private val SuccessCardTop = Color(0xFF0B3D2B)
private val SuccessCardBottom = Color(0xFF075E36)
private val SuccessAccent = Color(0xFFA7FFD0)
private val ErrorCardTop = Color(0xFF4A0D1B)
private val ErrorCardBottom = Color(0xFF7F1D2E)
private val ErrorAccent = Color(0xFFFFB4C0)
private val NoticeChipBg = Color(0xFFF6C453)
private val NoticeChipText = Color(0xFF3A2500)

/**
 * Kartu status mengambang untuk permintaan bayar tunai.
 *
 * Bukan Snackbar biasa: kartu ini tetap terlihat sampai pengguna menutupnya,
 * karena pemilik perlu menunjukkan status "menunggu kasir" saat tiba. Latar
 * emerald gelap memberi bobot visual yang jelas tanpa menutupi seluruh layar.
 */
@Composable
internal fun PayAtClinicNoticeCard(
    message: String?,
    isError: Boolean,
    onDismiss: () -> Unit,
    modifier: Modifier = Modifier
) {
    var lastMessage by remember { mutableStateOf(message) }
    LaunchedEffect(message) {
        if (message != null) lastMessage = message
    }

    AnimatedVisibility(
        visible = message != null,
        enter = fadeIn(tween(220)) + slideInVertically(tween(320)) { it / 2 },
        exit = fadeOut(tween(160)) + slideOutVertically(tween(220)) { it / 2 },
        modifier = modifier
    ) {
        val body = lastMessage.orEmpty()
        val shape = RoundedCornerShape(22.dp)
        val top = if (isError) ErrorCardTop else SuccessCardTop
        val bottom = if (isError) ErrorCardBottom else SuccessCardBottom
        val accent = if (isError) ErrorAccent else SuccessAccent

        Box(
            modifier = Modifier
                .fillMaxWidth()
                .shadow(18.dp, shape, clip = false)
                .clip(shape)
                .background(Brush.linearGradient(listOf(top, bottom)))
                .border(1.dp, Color.White.copy(alpha = 0.12f), shape)
                .semantics { liveRegion = LiveRegionMode.Polite }
        ) {
            // Aksen dekoratif tipis agar kartu terasa seperti lapisan UI,
            // bukan kotak warna datar.
            Box(
                modifier = Modifier
                    .align(Alignment.TopEnd)
                    .offset(x = 28.dp, y = (-38).dp)
                    .size(132.dp)
                    .background(accent.copy(alpha = 0.10f), CircleShape)
            )
            Box(
                modifier = Modifier
                    .align(Alignment.BottomEnd)
                    .offset(x = 42.dp, y = 52.dp)
                    .size(98.dp)
                    .background(Color.White.copy(alpha = 0.05f), CircleShape)
            )

            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(start = 14.dp, end = 8.dp, top = 14.dp, bottom = 14.dp),
                horizontalArrangement = Arrangement.spacedBy(12.dp),
                verticalAlignment = Alignment.Top
            ) {
                Box(
                    modifier = Modifier
                        .size(44.dp)
                        .clip(CircleShape)
                        .background(Color.White.copy(alpha = 0.12f))
                        .border(1.dp, Color.White.copy(alpha = 0.16f), CircleShape),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        imageVector = if (isError) {
                            Icons.Filled.ErrorOutline
                        } else {
                            Icons.Rounded.Check
                        },
                        contentDescription = null,
                        tint = accent,
                        modifier = Modifier.size(24.dp)
                    )
                }

                Column(
                    modifier = Modifier.weight(1f),
                    verticalArrangement = Arrangement.spacedBy(3.dp)
                ) {
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(6.dp)
                    ) {
                        Icon(
                            Icons.Filled.Payments,
                            contentDescription = null,
                            tint = accent.copy(alpha = 0.9f),
                            modifier = Modifier.size(13.dp)
                        )
                        Text(
                            if (isError) "GAGAL DICATAT" else "BAYAR DI TEMPAT",
                            fontSize = 9.5.sp,
                            fontWeight = FontWeight.Bold,
                            letterSpacing = 1.4.sp,
                            color = accent
                        )
                    }
                    Text(
                        if (isError) "Permintaan belum tercatat" else "Permintaan tunai tercatat",
                        fontSize = 15.sp,
                        fontWeight = FontWeight.Bold,
                        lineHeight = 19.sp,
                        color = Color.White
                    )
                    Text(
                        body,
                        fontSize = 11.5.sp,
                        lineHeight = 16.sp,
                        color = Color.White.copy(alpha = 0.78f)
                    )

                    if (!isError) {
                        Spacer(Modifier.size(3.dp))
                        Row(
                            modifier = Modifier
                                .clip(RoundedCornerShape(50))
                                .background(NoticeChipBg)
                                .padding(horizontal = 8.dp, vertical = 4.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(5.dp)
                        ) {
                            Icon(
                                Icons.Filled.Schedule,
                                contentDescription = null,
                                tint = NoticeChipText,
                                modifier = Modifier.size(11.dp)
                            )
                            Text(
                                "MENUNGGU KONFIRMASI KASIR",
                                fontSize = 8.sp,
                                fontWeight = FontWeight.Bold,
                                letterSpacing = 0.5.sp,
                                color = NoticeChipText
                            )
                        }
                    }
                }

                IconButton(
                    onClick = onDismiss,
                    modifier = Modifier
                        .size(34.dp)
                        .clip(CircleShape)
                        .background(Color.White.copy(alpha = 0.18f))
                        .border(1.dp, Color.White.copy(alpha = 0.28f), CircleShape)
                ) {
                    Icon(
                        Icons.Filled.Close,
                        contentDescription = "Tutup pemberitahuan",
                        tint = Color.White,
                        modifier = Modifier.size(18.dp)
                    )
                }
            }
        }
    }
}
