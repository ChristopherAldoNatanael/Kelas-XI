package com.christopheraldoo.petheal.ui.screens.lab

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.Biotech
import androidx.compose.material.icons.filled.Description
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Divider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.data.model.LabResultItem
import com.christopheraldoo.petheal.data.model.LabResultOrder
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.theme.Error
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.SurfaceMuted
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.WarningSoft
import com.christopheraldoo.petheal.ui.theme.WarningText
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware

/**
 * Hasil laboratorium untuk pemilik.
 *
 * Hanya hasil final dari dokter yang tampil. Nilai abnormal diberi label yang
 * bisa dibaca awam, bukan kode lab mentah. Tidak ada tombol yang berpura-pura
 * mengunduh sesuatu yang belum tersedia.
 */
@Composable
fun LabResultsScreen(
    onNavigateBack: () -> Unit,
    onOpenMedicalRecords: () -> Unit,
    viewModel: LabResultsViewModel = hiltViewModel()
) {
    val state by viewModel.state.collectAsStateLifecycleAware()

    Box(Modifier.fillMaxSize().background(Brand.page)) {
        Column(Modifier.fillMaxSize().statusBarsPadding()) {
            Row(
                Modifier.fillMaxWidth().padding(start = 4.dp, end = 12.dp, top = 8.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                IconButton(onClick = onNavigateBack) {
                    Icon(Icons.Filled.ArrowBack, contentDescription = "Kembali", tint = OnBackground)
                }
                Column(Modifier.weight(1f)) {
                    Text(
                        "Hasil laboratorium",
                        fontSize = 19.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground
                    )
                    Text(
                        "Hanya hasil yang sudah diverifikasi dokter",
                        fontSize = 11.5.sp,
                        color = TextSecondary
                    )
                }
                IconButton(onClick = { viewModel.load(force = true) }) {
                    Icon(Icons.Filled.Refresh, contentDescription = "Muat ulang", tint = Primary)
                }
            }

            when {
                state.isLoading -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = Primary)
                }

                state.error != null && state.orders.isEmpty() -> EmptyOrError(
                    title = "Hasil belum bisa dimuat",
                    message = state.error.orEmpty(),
                    actionLabel = "Coba lagi",
                    onAction = { viewModel.load(force = true) }
                )

                state.orders.isEmpty() -> EmptyOrError(
                    title = "Belum ada hasil laboratorium",
                    message = "Hasil akan muncul di sini setelah dokter memverifikasi pemeriksaan laboratorium hewan Anda.",
                    actionLabel = "Lihat rekam medis",
                    onAction = onOpenMedicalRecords
                )

                else -> LazyColumn(
                    Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 28.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    item {
                        Text(
                            "${state.orders.size} pemeriksaan terverifikasi",
                            fontSize = 12.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = TextSecondary,
                            modifier = Modifier.padding(bottom = 2.dp)
                        )
                    }
                    items(state.orders, key = { "${it.orderId ?: "r"}-${it.recordId}-${it.verifiedAt}" }) { order ->
                        LabOrderCard(order)
                    }
                }
            }
        }
    }
}

@Composable
private fun LabOrderCard(order: LabResultOrder) {
    Surface(
        shape = RoundedCornerShape(18.dp),
        color = Brand.card,
        shadowElevation = 1.dp,
        modifier = Modifier.fillMaxWidth()
    ) {
        Column(Modifier.padding(16.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(
                    Modifier.size(38.dp).background(Primary.copy(alpha = 0.10f), RoundedCornerShape(12.dp)),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(Icons.Filled.Biotech, contentDescription = null, tint = Primary, modifier = Modifier.size(21.dp))
                }
                Spacer(Modifier.size(10.dp))
                Column(Modifier.weight(1f)) {
                    Text(
                        order.pet?.name ?: "Hewan",
                        fontSize = 15.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground
                    )
                    Text(
                        listOfNotNull(order.visitDate, order.clinic?.name).joinToString(" · "),
                        fontSize = 11.5.sp,
                        color = TextSecondary
                    )
                }
                if (order.hasAbnormal) {
                    Text(
                        "Perlu perhatian",
                        fontSize = 10.sp,
                        fontWeight = FontWeight.Bold,
                        color = WarningText,
                        modifier = Modifier
                            .background(WarningSoft, RoundedCornerShape(8.dp))
                            .padding(horizontal = 7.dp, vertical = 3.dp)
                    )
                }
            }

            if (!order.doctorName.isNullOrBlank()) {
                Text(
                    "Diverifikasi dr. ${order.doctorName}",
                    fontSize = 11.sp,
                    color = TextSecondary,
                    modifier = Modifier.padding(top = 8.dp)
                )
            }

            Divider(Modifier.padding(vertical = 12.dp), color = Outline.copy(alpha = 0.7f))

            order.items.forEachIndexed { index, item ->
                LabItemRow(item)
                if (index != order.items.lastIndex) {
                    Spacer(Modifier.height(10.dp))
                }
            }
        }
    }
}

@Composable
private fun LabItemRow(item: LabResultItem) {
    val flag = item.flag?.lowercase().orEmpty()
    val abnormal = flag in setOf("high", "critical_high", "low", "critical_low", "abnormal")
    val label = when (flag) {
        "high", "critical_high" -> "Tinggi"
        "low", "critical_low" -> "Rendah"
        "abnormal" -> "Abnormal"
        else -> null
    }
    val labelColor = when (flag) {
        "high", "critical_high", "abnormal" -> Error
        "low", "critical_low" -> WarningText
        else -> Primary
    }
    val labelBg = when (flag) {
        "high", "critical_high", "abnormal" -> Error.copy(alpha = 0.09f)
        "low", "critical_low" -> WarningSoft
        else -> SurfaceMuted
    }

    Column {
        Row(verticalAlignment = Alignment.Top) {
            Column(Modifier.weight(1f)) {
                Text(
                    item.testName ?: "Pemeriksaan",
                    fontSize = 10.5.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = TextSecondary
                )
                Text(
                    item.parameter ?: "-",
                    fontSize = 14.sp,
                    fontWeight = FontWeight.Bold,
                    color = OnBackground
                )
            }
            Column(horizontalAlignment = Alignment.End) {
                Text(
                    listOfNotNull(item.value, item.unit).joinToString(" ").ifBlank { "-" },
                    fontSize = 15.sp,
                    fontWeight = FontWeight.Bold,
                    color = if (abnormal) labelColor else OnBackground
                )
                if (label != null) {
                    Text(
                        label,
                        fontSize = 9.5.sp,
                        fontWeight = FontWeight.Bold,
                        color = labelColor,
                        modifier = Modifier
                            .padding(top = 3.dp)
                            .background(labelBg, RoundedCornerShape(6.dp))
                            .padding(horizontal = 6.dp, vertical = 2.dp)
                    )
                }
            }
        }
        if (!item.referenceRange.isNullOrBlank()) {
            Text(
                "Rujukan ${item.referenceRange}",
                fontSize = 10.5.sp,
                color = TextSecondary,
                modifier = Modifier.padding(top = 3.dp)
            )
        }
        if (!item.notes.isNullOrBlank()) {
            Text(
                item.notes,
                fontSize = 10.5.sp,
                color = TextSecondary,
                modifier = Modifier.padding(top = 3.dp)
            )
        }
    }
}

@Composable
private fun EmptyOrError(
    title: String,
    message: String,
    actionLabel: String,
    onAction: () -> Unit
) {
    Column(
        Modifier.fillMaxSize().padding(horizontal = 32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Box(
            Modifier.size(62.dp).background(Primary.copy(alpha = 0.10f), RoundedCornerShape(20.dp)),
            contentAlignment = Alignment.Center
        ) {
            Icon(Icons.Filled.Description, contentDescription = null, tint = Primary, modifier = Modifier.size(30.dp))
        }
        Text(
            title,
            fontSize = 16.sp,
            fontWeight = FontWeight.Bold,
            color = OnBackground,
            textAlign = TextAlign.Center,
            modifier = Modifier.padding(top = 16.dp)
        )
        Text(
            message,
            fontSize = 12.5.sp,
            color = TextSecondary,
            textAlign = TextAlign.Center,
            modifier = Modifier.padding(top = 8.dp)
        )
        OutlinedButton(onClick = onAction, modifier = Modifier.padding(top = 18.dp)) {
            Text(actionLabel)
        }
    }
}
