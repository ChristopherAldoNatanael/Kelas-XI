package com.christopheraldoo.petheal.ui.screens.auth

import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CalendarMonth
import androidx.compose.material.icons.filled.ChatBubble
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.ChevronRight
import androidx.compose.material.icons.filled.Description
import androidx.compose.material.icons.filled.LocalHospital
import androidx.compose.material.icons.filled.NotificationsActive
import androidx.compose.material.icons.filled.Pets
import androidx.compose.material.icons.filled.Science
import androidx.compose.material.icons.filled.ShoppingBag
import androidx.compose.material.icons.filled.Star
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.christopheraldoo.petheal.ui.theme.Brand

/*
 * Onboarding artwork.
 *
 * Ilustrasi onboarding digambar langsung dengan Compose — bukan foto stok dari
 * internet. Tiga alasan:
 *  1. Tidak ada kotak kosong / ikon gagal muat saat perangkat offline.
 *  2. Bentuknya ikut warna brand (Brand.*), jadi konsisten dengan sisa aplikasi.
 *  3. Ukurannya ringan: satu APK tanpa aset gambar tambahan.
 *
 * Semua mockup memakai ukuran tetap dan hanya di-scale oleh pemanggil, supaya
 * proporsinya identik di semua layar.
 */

internal enum class OnboardingArt { Welcome, Discover, Booking, Records, Connect }

private val StageW = 236.dp
private val StageH = 320.dp

/** Bingkai "layar aplikasi" kecil: dipakai semua mockup agar terlihat satu keluarga. */
@Composable
private fun AppFrame(
    modifier: Modifier = Modifier,
    spacing: androidx.compose.ui.unit.Dp = 9.dp,
    content: @Composable ColumnScope.() -> Unit
) {
    Column(
        modifier = modifier
            .shadow(18.dp, RoundedCornerShape(24.dp))
            .clip(RoundedCornerShape(24.dp))
            .background(Brand.card)
            .border(1.dp, Brand.border.copy(alpha = 0.75f), RoundedCornerShape(24.dp))
    ) {
        // Bar status mini — memberi kesan "ini tampilan aplikasi", bukan kotak abstrak.
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(start = 14.dp, end = 14.dp, top = 9.dp, bottom = 7.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text("9:41", fontSize = 8.sp, fontWeight = FontWeight.SemiBold, color = Brand.textTertiary)
            Spacer(Modifier.weight(1f))
            repeat(3) { i ->
                Box(
                    Modifier
                        .padding(start = 2.dp)
                        .size(width = 3.dp, height = 3.dp)
                        .clip(CircleShape)
                        .background(if (i == 2) Brand.primary else Brand.borderStrong)
                )
            }
        }
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .weight(1f)
                .padding(horizontal = 14.dp)
                .padding(bottom = 14.dp),
            verticalArrangement = Arrangement.spacedBy(spacing),
            content = content
        )
    }
}

@Composable
private fun MockPill(text: String, bg: Color = Brand.primarySoft, fg: Color = Brand.successDeep) {
    Box(
        modifier = Modifier
            .clip(RoundedCornerShape(50))
            .background(bg)
            .padding(horizontal = 7.dp, vertical = 3.dp)
    ) {
        Text(text, fontSize = 8.sp, fontWeight = FontWeight.Bold, color = fg)
    }
}

@Composable
private fun MockLine(widthFrac: Float, height: Int = 6, color: Color = Brand.border) {
    Box(
        Modifier
            .fillMaxWidth(widthFrac)
            .height(height.dp)
            .clip(RoundedCornerShape(50))
            .background(color)
    )
}

@Composable
private fun MockAvatar(initials: String, tint: Color) {    Box(
        modifier = Modifier
            .size(26.dp)
            .clip(CircleShape)
            .background(tint.copy(alpha = 0.18f))
            .border(1.5.dp, Color.White, CircleShape),
        contentAlignment = Alignment.Center
    ) {
        Text(initials, fontSize = 8.sp, fontWeight = FontWeight.Bold, color = tint)
    }
}

/** Baris label + harga untuk mini-daftar estimasi biaya di mockup klinik. */
@Composable
private fun PriceRow(label: String, price: String) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Text(
            label,
            fontSize = 8.sp,
            fontWeight = FontWeight.Medium,
            color = Brand.textSecondary,
            modifier = Modifier.weight(1f)
        )
        Text(price, fontSize = 8.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
    }
}

/** Panggung ilustrasi: glow lembut + tumpukan kartu di belakang + mockup utama. */
@Composable
internal fun OnboardingStage(art: OnboardingArt, modifier: Modifier = Modifier) {
    val float by rememberInfiniteTransition(label = "stage_float").animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(tween(4200, easing = LinearEasing), RepeatMode.Reverse),
        label = "float"
    )

    Box(
        modifier = modifier.size(width = StageW, height = StageH),
        contentAlignment = Alignment.Center
    ) {
        // Glow di belakang: radial, sangat tipis (bukan gradien dekoratif penuh).
        Box(
            Modifier
                .fillMaxSize()
                .drawBehind {
                    drawCircle(
                        brush = Brush.radialGradient(
                            colors = listOf(Brand.primary.copy(alpha = 0.16f), Color.Transparent),
                            center = center,
                            radius = size.minDimension * 0.62f
                        )
                    )
                }
        )

        if (art == OnboardingArt.Welcome) {
            WelcomeArtwork()
        } else {
            // Dua kartu miring di belakang -> memberi kedalaman tanpa efek berlebihan.
            // Ukuran sama + sudut simetris supaya tidak terbaca sebagai duplikat
            // yang meleset.
            Box(
                Modifier
                    .size(width = 194.dp, height = 264.dp)
                    .offset(x = (-7).dp)
                    .rotate(-5f)
                    .graphicsLayer { alpha = 0.6f }
                    .shadow(6.dp, RoundedCornerShape(24.dp))
                    .clip(RoundedCornerShape(24.dp))
                    .background(Brand.primaryWash)
            )
            Box(
                Modifier
                    .size(width = 194.dp, height = 264.dp)
                    .offset(x = 7.dp)
                    .rotate(5f)
                    .graphicsLayer { alpha = 0.5f }
                    .shadow(6.dp, RoundedCornerShape(24.dp))
                    .clip(RoundedCornerShape(24.dp))
                    .background(Brand.skySoft)
            )
            Box(modifier = Modifier.graphicsLayer { translationY = float * 6f }) {
                when (art) {
                    OnboardingArt.Discover -> ClinicMockup()
                    OnboardingArt.Booking -> BookingMockup()
                    OnboardingArt.Records -> RecordsMockup()
                    OnboardingArt.Connect -> ConnectMockup()
                    OnboardingArt.Welcome -> Unit
                }
            }
        }
    }
}

// ── 1. Welcome: diagram hub (aplikasi sebagai pusat) ────────────────────────
@Composable
private fun WelcomeArtwork() {
    Box(Modifier.fillMaxSize()) {
        // Cincin orbit
        Canvas(Modifier.fillMaxSize()) {
            val r1 = size.minDimension * 0.44f
            val r2 = size.minDimension * 0.34f
            drawCircle(Brand.primary.copy(alpha = 0.18f), r1, center, style = Stroke(width = 1.5.dp.toPx()))
            drawCircle(
                color = Brand.border,
                radius = r2,
                center = center,
                style = Stroke(
                    width = 1.dp.toPx(),
                    pathEffect = PathEffect.dashPathEffect(floatArrayOf(6f, 8f), 0f)
                )
            )
        }

        // Inti: logo aplikasi
        Box(
            modifier = Modifier
                .align(Alignment.Center)
                .size(96.dp)
                .shadow(16.dp, CircleShape)
                .clip(CircleShape)
                .background(Brand.primary),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = Icons.Filled.Pets,
                contentDescription = null,
                tint = Color.White,
                modifier = Modifier.size(46.dp)
            )
        }

        // Satelit fitur — posisi kiri/kanan sengaja simetris supaya terlihat
        // seperti diagram, bukan elemen acak.
        Satellite(
            label = "Klinik",
            icon = Icons.Filled.LocalHospital,
            tint = Brand.skyDeep,
            modifier = Modifier.align(Alignment.TopStart).offset(x = 4.dp, y = 40.dp)
        )
        Satellite(
            label = "Booking",
            icon = Icons.Filled.CalendarMonth,
            tint = Brand.successDeep,
            modifier = Modifier.align(Alignment.TopEnd).offset(x = (-4).dp, y = 40.dp)
        )
        Satellite(
            label = "Rekam",
            icon = Icons.Filled.Description,
            tint = Brand.amberText,
            modifier = Modifier.align(Alignment.BottomStart).offset(x = 4.dp, y = (-40).dp)
        )
        Satellite(
            label = "Chat",
            icon = Icons.Filled.ChatBubble,
            tint = Brand.violet,
            modifier = Modifier.align(Alignment.BottomEnd).offset(x = (-4).dp, y = (-40).dp)
        )
    }
}

@Composable
private fun Satellite(
    label: String,
    icon: ImageVector,
    tint: Color,
    modifier: Modifier = Modifier
) {
    Row(
        modifier = modifier
            .shadow(8.dp, RoundedCornerShape(14.dp))
            .clip(RoundedCornerShape(14.dp))
            .background(Brand.card)
            .padding(horizontal = 8.dp, vertical = 6.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Box(
            modifier = Modifier
                .size(20.dp)
                .clip(RoundedCornerShape(7.dp))
                .background(tint.copy(alpha = 0.14f)),
            contentAlignment = Alignment.Center
        ) {
            Icon(icon, contentDescription = null, tint = tint, modifier = Modifier.size(12.dp))
        }
        Spacer(Modifier.width(5.dp))
        Text(label, fontSize = 9.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
    }
}

// ── 2. Discover: kartu klinik + dokter ──────────────────────────────────────
@Composable
private fun ClinicMockup() {
    AppFrame(Modifier.size(width = 186.dp, height = 268.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(
                modifier = Modifier
                    .size(40.dp)
                    .clip(RoundedCornerShape(12.dp))
                    .background(Brand.skySoft),
                contentAlignment = Alignment.Center
            ) {
                Icon(Icons.Filled.LocalHospital, null, tint = Brand.skyDeep, modifier = Modifier.size(20.dp))
            }
            Spacer(Modifier.width(8.dp))
            Column(Modifier.weight(1f)) {
                Text(
                    "Klinik Sehat",
                    fontSize = 11.sp,
                    fontWeight = FontWeight.Bold,
                    color = Brand.textPrimary
                )
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Filled.Star, null, tint = Brand.star, modifier = Modifier.size(9.dp))
                    Text(
                        " 4.9 · 1,2 km",
                        fontSize = 8.sp,
                        fontWeight = FontWeight.Medium,
                        color = Brand.textSecondary
                    )
                }
            }
            MockPill("Buka")
        }

        Row(horizontalArrangement = Arrangement.spacedBy(5.dp)) {
            MockPill("24 jam", Brand.slateSoft, Brand.textSecondary)
            MockPill("Bedah", Brand.slateSoft, Brand.textSecondary)
            MockPill("Lab", Brand.slateSoft, Brand.textSecondary)
        }

        MockLine(1f, 1, Brand.border)

        Text("Dokter tersedia", fontSize = 8.sp, fontWeight = FontWeight.SemiBold, color = Brand.textTertiary)
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy((-9).dp)
        ) {
            MockAvatar("RA", Brand.skyDeep)
            MockAvatar("DW", Brand.successDeep)
            MockAvatar("NS", Brand.amberText)
            Spacer(Modifier.width(12.dp))
            Text("+3", fontSize = 8.sp, fontWeight = FontWeight.Bold, color = Brand.textSecondary)
        }

        // Estimasi biaya — mengisi bagian tengah kartu sekaligus menjelaskan
        // inti fitur "bandingkan harga".
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(10.dp))
                .background(Brand.cardAlt)
                .padding(horizontal = 8.dp, vertical = 6.dp),
            verticalArrangement = Arrangement.spacedBy(4.dp)
        ) {
            PriceRow("Konsultasi", "Rp 150.000")
            PriceRow("Vaksinasi", "Rp 210.000")
        }

        Spacer(Modifier.weight(1f))

        Row(
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(12.dp))
                .background(Brand.primaryWash)
                .padding(horizontal = 10.dp, vertical = 9.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Icon(Icons.Filled.Science, null, tint = Brand.successDeep, modifier = Modifier.size(13.dp))
            Spacer(Modifier.width(6.dp))
            Text(
                "Bandingkan harga",
                fontSize = 9.sp,
                fontWeight = FontWeight.Bold,
                color = Brand.successDeep,
                modifier = Modifier.weight(1f)
            )
            Icon(Icons.Filled.ChevronRight, null, tint = Brand.successDeep, modifier = Modifier.size(13.dp))
        }
    }
}

// ── 3. Booking: kalender + slot jam ─────────────────────────────────────────
@Composable
private fun BookingMockup() {
    val selected = 13
    // Baris tanggal kedua (minggu berikutnya) dibuat lebih redup supaya kartu
    // terlihat seperti kalender sungguhan, bukan satu baris placeholder.
    AppFrame(Modifier.size(width = 186.dp, height = 268.dp), spacing = 7.dp) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(
                "Juni 2026",
                fontSize = 11.sp,
                fontWeight = FontWeight.Bold,
                color = Brand.textPrimary,
                modifier = Modifier.weight(1f)
            )
            Icon(Icons.Filled.ChevronRight, null, tint = Brand.textTertiary, modifier = Modifier.size(13.dp))
        }

        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
            listOf("S", "S", "R", "K", "J", "S", "M").forEach {
                Text(it, fontSize = 7.5.sp, fontWeight = FontWeight.SemiBold, color = Brand.textTertiary)
            }
        }

        // Dua baris tanggal: 10–16 (pekan ini) dan 17–23 (pekan berikut).
        listOf(10 to false, 17 to true).forEach { (start, muted) ->
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                (start until start + 7).forEach { day ->
                    val isSelected = day == selected
                    Box(
                        modifier = Modifier
                            .size(18.dp)
                            .clip(CircleShape)
                            .background(if (isSelected) Brand.primary else Color.Transparent),
                        contentAlignment = Alignment.Center
                    ) {
                        Text(
                            day.toString(),
                            fontSize = 8.sp,
                            fontWeight = if (isSelected) FontWeight.Bold else FontWeight.Medium,
                            color = when {
                                isSelected -> Color.White
                                muted -> Brand.textTertiary.copy(alpha = 0.65f)
                                else -> Brand.textSecondary
                            }
                        )
                    }
                }
            }
        }

        Text("Pilih jam", fontSize = 8.sp, fontWeight = FontWeight.SemiBold, color = Brand.textTertiary)
        Row(horizontalArrangement = Arrangement.spacedBy(5.dp)) {
            listOf("09:00" to false, "10:30" to false, "13:00" to true).forEach { (time, active) ->
                Box(
                    modifier = Modifier
                        .clip(RoundedCornerShape(9.dp))
                        .background(if (active) Brand.primary else Brand.slateSoft)
                        .padding(horizontal = 7.dp, vertical = 4.dp)
                ) {
                    Text(
                        time,
                        fontSize = 8.sp,
                        fontWeight = FontWeight.Bold,
                        color = if (active) Color.White else Brand.textSecondary
                    )
                }
            }
        }

        // Dokter terpilih — mengisi ruang kosong di tengah kartu.
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(10.dp))
                .background(Brand.cardAlt)
                .padding(horizontal = 7.dp, vertical = 5.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            MockAvatar("RA", Brand.skyDeep)
            Spacer(Modifier.width(7.dp))
            Column(Modifier.weight(1f)) {
                Text("drh. Rani", fontSize = 8.5.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
                Text("Spesialis hewan kecil", fontSize = 7.5.sp, color = Brand.textTertiary)
            }
            Spacer(Modifier.width(4.dp))
            MockPill("Pilih")
        }

        Spacer(Modifier.weight(1f))

        Row(
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(12.dp))
                .background(Brand.primary)
                .padding(vertical = 8.dp),
            horizontalArrangement = Arrangement.Center,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Icon(Icons.Filled.Check, null, tint = Color.White, modifier = Modifier.size(12.dp))
            Spacer(Modifier.width(5.dp))
            Text("Konfirmasi jadwal", fontSize = 9.sp, fontWeight = FontWeight.Bold, color = Color.White)
        }
        Text(
            "DP Rp 50.000 · sisa di klinik",
            fontSize = 8.sp,
            color = Brand.textSecondary,
            textAlign = TextAlign.Center,
            modifier = Modifier.fillMaxWidth()
        )
    }
}

// ── 4. Records: linimasa rekam medis + grafik ───────────────────────────────
@Composable
private fun RecordsMockup() {
    AppFrame(Modifier.size(width = 186.dp, height = 268.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(
                "Rekam medis",
                fontSize = 11.sp,
                fontWeight = FontWeight.Bold,
                color = Brand.textPrimary,
                modifier = Modifier.weight(1f)
            )
            MockPill("PDF")
        }

        RecordRow("Vaksinasi tahunan", "12 Mei · drh. Rani", Brand.primary, first = true)
        RecordRow("Kontrol pasca operasi", "3 Mei · drh. Dian", Brand.skyDeep)
        RecordRow("Resep obat", "28 Apr · 3 item", Brand.amber)

        Spacer(Modifier.weight(1f))

        // Grafik berat badan: sparkline sederhana, tanpa library chart.
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(12.dp))
                .background(Brand.primaryWash)
                .padding(horizontal = 10.dp, vertical = 8.dp)
        ) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(
                    "Berat badan",
                    fontSize = 8.sp,
                    fontWeight = FontWeight.Bold,
                    color = Brand.successDeep,
                    modifier = Modifier.weight(1f)
                )
                Text("+0,8 kg", fontSize = 8.sp, fontWeight = FontWeight.Bold, color = Brand.successDeep)
            }
            Spacer(Modifier.height(6.dp))
            Canvas(Modifier.fillMaxWidth().height(28.dp)) {
                val pts = listOf(0.62f, 0.55f, 0.58f, 0.42f, 0.36f, 0.22f)
                val dx = size.width / (pts.size - 1)
                val path = Path()
                pts.forEachIndexed { i, v ->
                    val x = dx * i
                    val y = size.height * v
                    if (i == 0) path.moveTo(x, y) else path.lineTo(x, y)
                }
                drawPath(
                    path = path,
                    color = Brand.primary,
                    style = Stroke(width = 2.dp.toPx(), cap = StrokeCap.Round)
                )
                pts.forEachIndexed { i, v ->
                    drawCircle(Brand.primary, 2.2.dp.toPx(), Offset(dx * i, size.height * v))
                }
            }
        }
    }
}

@Composable
private fun RecordRow(title: String, meta: String, dot: Color, first: Boolean = false) {
    Row(verticalAlignment = Alignment.Top) {
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            if (!first) {
                Box(Modifier.width(1.dp).height(6.dp).background(Brand.border))
            }
            Box(Modifier.size(7.dp).clip(CircleShape).background(dot))
            Box(Modifier.width(1.dp).height(14.dp).background(Brand.border))
        }
        Spacer(Modifier.width(7.dp))
        Column {
            Text(title, fontSize = 9.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
            Text(meta, fontSize = 7.5.sp, color = Brand.textTertiary)
        }
    }
}

// ── 5. Connect: chat + pengingat + petshop ──────────────────────────────────
@Composable
private fun ConnectMockup() {
    AppFrame(Modifier.size(width = 186.dp, height = 268.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            MockAvatar("RA", Brand.skyDeep)
            Spacer(Modifier.width(6.dp))
            Column(Modifier.weight(1f)) {
                Text("drh. Rani", fontSize = 9.5.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
                Text("Online", fontSize = 7.5.sp, fontWeight = FontWeight.Medium, color = Brand.primary)
            }
            Icon(Icons.Filled.ChatBubble, null, tint = Brand.primary, modifier = Modifier.size(12.dp))
        }

        // Balon chat masuk
        Box(
            Modifier
                .fillMaxWidth(0.82f)
                .clip(RoundedCornerShape(11.dp))
                .background(Brand.slateSoft)
                .padding(horizontal = 8.dp, vertical = 6.dp)
        ) {
            Text("Hasil lab sudah keluar, kondisinya bagus ya.", fontSize = 8.sp, color = Brand.textPrimary)
        }
        // Balon chat keluar
        Box(
            Modifier
                .fillMaxWidth()
                .wrapContentWidth(Alignment.End)
                .widthIn(max = 140.dp)
                .clip(RoundedCornerShape(11.dp))
                .background(Brand.primary)
                .padding(horizontal = 8.dp, vertical = 6.dp)
        ) {
            Text("Siap, terima kasih dok!", fontSize = 8.sp, color = Color.White)
        }

        // Kartu pengingat
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(12.dp))
                .background(Brand.amberSoft)
                .padding(horizontal = 9.dp, vertical = 7.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Icon(Icons.Filled.NotificationsActive, null, tint = Brand.amberText, modifier = Modifier.size(13.dp))
            Spacer(Modifier.width(6.dp))
            Column(Modifier.weight(1f)) {
                Text("Pengingat vaksin", fontSize = 8.5.sp, fontWeight = FontWeight.Bold, color = Brand.amberText)
                Text("Besok · 10:00", fontSize = 8.sp, color = Brand.amberText.copy(alpha = 0.85f))
            }
        }

        Spacer(Modifier.weight(1f))

        // Kartu produk petshop
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(12.dp))
                .background(Brand.card)
                .border(1.dp, Brand.border, RoundedCornerShape(12.dp))
                .padding(6.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Box(
                Modifier
                    .size(28.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .background(Brand.primarySoft),
                contentAlignment = Alignment.Center
            ) {
                Icon(Icons.Filled.ShoppingBag, null, tint = Brand.successDeep, modifier = Modifier.size(14.dp))
            }
            Spacer(Modifier.width(7.dp))
            Column(Modifier.weight(1f)) {
                Text("Vitamin bulu", fontSize = 8.5.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
                Text("Rp 45.000", fontSize = 8.sp, color = Brand.successDeep)
            }
            MockPill("Beli")
        }
    }
}
