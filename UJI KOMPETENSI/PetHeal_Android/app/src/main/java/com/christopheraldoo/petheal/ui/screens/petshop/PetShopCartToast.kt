package com.christopheraldoo.petheal.ui.screens.petshop

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Info
import androidx.compose.material.icons.filled.Warning
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.christopheraldoo.petheal.ui.components.Dimens
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.theme.PetHealRadius

/**
 * Notifikasi ringkas milik Pet Shop (pengganti Snackbar bawaan sistem).
 *
 * Kenapa bukan Snackbar: Snackbar Material tampil dengan latar gelap penuh dan
 * satu baris teks panjang — terasa seperti pesan sistem, bukan bagian dari
 * aplikasi, dan menutupi bilah pembelian. Kartu ini:
 *
 * - memakai permukaan putih + garis tipis + bayangan halus (bukan gradasi),
 * - satu ikon status kecil di kotak berwarna lembut, judul singkat, lalu satu
 *   baris konteks (nama produk & jumlah, atau pesan galat),
 * - satu aksi teks "Lihat keranjang" (target sentuh ≥ 48dp) hanya untuk hasil
 *   yang memang bisa ditindaklanjuti,
 * - animasi 170 ms (fade + naik sedikit), tanpa memantul.
 *
 * Bersifat data-driven dan stateless supaya bisa diuji tanpa ViewModel.
 */
enum class PetShopToastTone { Success, Info, Error }

internal data class PetShopToastData(
    val id: Long,
    val title: String,
    val message: String? = null,
    val tone: PetShopToastTone = PetShopToastTone.Success,
    val actionLabel: String? = null
)

/** Palet status memakai token semantik (tidak ada warna baru di layar). */
private data class ToastPalette(val soft: Color, val strong: Color, val icon: ImageVector)

private fun paletteFor(tone: PetShopToastTone): ToastPalette = when (tone) {
    PetShopToastTone.Success -> ToastPalette(Brand.successSoft, Brand.successDeep, Icons.Filled.Check)
    PetShopToastTone.Info -> ToastPalette(Brand.skySoft, Brand.skyDeep, Icons.Filled.Info)
    PetShopToastTone.Error -> ToastPalette(Brand.roseSoft, Brand.rose, Icons.Filled.Warning)
}

/**
 * Pembungkus animasi: menyimpan isi terakhir agar animasi keluar tidak
 * kehilangan teks ketika state sumbernya sudah dikosongkan ViewModel.
 */
@Composable
internal fun PetShopToast(
    data: PetShopToastData?,
    modifier: Modifier = Modifier,
    onAction: () -> Unit = {},
    onDismiss: () -> Unit = {}
) {
    var lastContent by remember { mutableStateOf<PetShopToastData?>(null) }

    LaunchedEffect(data) {
        if (data != null) lastContent = data
    }

    val content = data ?: lastContent

    AnimatedVisibility(
        visible = data != null && content != null,
        enter = fadeIn(tween(170)) + slideInVertically(tween(170)) { full -> full / 3 },
        exit = fadeOut(tween(120)) + slideOutVertically(tween(120)) { full -> full / 4 },
        modifier = modifier
    ) {
        content?.let { PetShopToastContent(data = it, onAction = onAction, onDismiss = onDismiss) }
    }
}

@Composable
internal fun PetShopToastContent(
    data: PetShopToastData,
    modifier: Modifier = Modifier,
    onAction: () -> Unit = {},
    onDismiss: () -> Unit = {}
) {
    val palette = paletteFor(data.tone)

    Surface(
        modifier = modifier
            .fillMaxWidth()
            .testTag(PetShopProductTags.CartToast)
            .semantics { liveRegion = LiveRegionMode.Polite }
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = null,
                onClick = onDismiss
            ),
        shape = RoundedCornerShape(PetHealRadius.lg),
        color = Brand.card,
        border = BorderStroke(1.dp, Brand.border),
        shadowElevation = 6.dp
    ) {
        Row(
            modifier = Modifier.padding(start = 12.dp, end = 6.dp, top = 10.dp, bottom = 10.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Box(
                modifier = Modifier
                    .size(30.dp)
                    .clip(RoundedCornerShape(PetHealRadius.sm))
                    .background(palette.soft),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = palette.icon,
                    contentDescription = null,
                    tint = palette.strong,
                    modifier = Modifier.size(16.dp)
                )
            }

            Spacer(Modifier.width(10.dp))

            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = data.title,
                    style = MaterialTheme.typography.titleSmall,
                    fontWeight = FontWeight.SemiBold,
                    color = Brand.textPrimary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )

                if (!data.message.isNullOrBlank()) {
                    Text(
                        text = data.message,
                        style = MaterialTheme.typography.bodySmall,
                        color = Brand.textSecondary,
                        maxLines = 2,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.padding(top = 1.dp)
                    )
                }
            }

            if (!data.actionLabel.isNullOrBlank()) {
                TextButton(
                    onClick = onAction,
                    contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                    modifier = Modifier
                        .heightIn(min = Dimens.MinTouchTarget)
                        .testTag(PetShopProductTags.CartToastAction)
                ) {
                    Text(
                        text = data.actionLabel,
                        style = MaterialTheme.typography.labelLarge,
                        fontWeight = FontWeight.SemiBold,
                        color = Brand.primary,
                        maxLines = 1
                    )
                }
            } else {
                Spacer(Modifier.width(6.dp))
            }
        }
    }
}
