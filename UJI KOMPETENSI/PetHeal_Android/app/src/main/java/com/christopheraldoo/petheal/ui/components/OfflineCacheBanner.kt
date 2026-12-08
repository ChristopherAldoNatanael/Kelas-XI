package com.christopheraldoo.petheal.ui.components

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CloudOff
import androidx.compose.material3.Icon
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.christopheraldoo.petheal.ui.theme.WarningDeep
import com.christopheraldoo.petheal.ui.theme.WarningSoft
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/**
 * Penanda bahwa data di layar berasal dari cache lokal.
 *
 * Aturan produk: aplikasi tidak boleh menampilkan data lama seolah-olah baru.
 * Saat repository mengembalikan `fromCache = true`, layar menampilkan banner ini
 * beserta waktu snapshot terakhir supaya pengguna tahu koneksi sedang bermasalah
 * dan data mungkin belum diperbarui.
 */
@Composable
fun OfflineCacheBanner(
    cachedAtMillis: Long?,
    modifier: Modifier = Modifier
) {
    val timestamp = remember(cachedAtMillis) { formatSnapshotTime(cachedAtMillis) }

    Surface(
        modifier = modifier.fillMaxWidth(),
        shape = RoundedCornerShape(14.dp),
        color = WarningSoft
    ) {
        Row(
            modifier = Modifier.padding(horizontal = 12.dp, vertical = 10.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            Icon(
                imageVector = Icons.Filled.CloudOff,
                contentDescription = null,
                tint = WarningDeep,
                modifier = Modifier.size(18.dp)
            )
            Text(
                text = if (timestamp == null) {
                    "Menampilkan data tersimpan. Sambungkan internet untuk memperbarui."
                } else {
                    "Menampilkan data tersimpan per $timestamp. Sambungkan internet untuk memperbarui."
                },
                color = WarningDeep,
                fontSize = 12.5.sp,
                fontWeight = FontWeight.Medium
            )
        }
    }
}

private fun formatSnapshotTime(millis: Long?): String? {
    if (millis == null || millis <= 0L) return null

    return runCatching {
        SimpleDateFormat("d MMM yyyy, HH:mm", Locale("id", "ID")).format(Date(millis))
    }.getOrNull()
}
