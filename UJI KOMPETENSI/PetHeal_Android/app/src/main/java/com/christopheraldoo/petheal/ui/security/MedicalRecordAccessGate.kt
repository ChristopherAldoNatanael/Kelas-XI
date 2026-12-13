package com.christopheraldoo.petheal.ui.security

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material3.Button
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.fragment.app.FragmentActivity
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.util.BiometricLock

/**
 * Gerbang akses rekam medis untuk SEMUA jalur masuk (audit SEC-03).
 *
 * Aturan:
 * 1. Selama status saklar belum terbaca, konten tidak dirender.
 * 2. Bila saklar aktif dan sesi belum dibuka, hanya tampilan terkunci + tombol
 *    "Buka dengan sidik jari / PIN" yang muncul.
 * 3. Sesudah autentikasi berhasil, sesi ditandai terbuka dan seluruh layar
 *    rekam medis lain langsung dapat diakses tanpa prompt berulang.
 *
 * Pemakaian: bungkus konten layar di NavHost, mis.
 * `MedicalRecordAccessGate { MedicalRecordDetailScreen(...) }`.
 */
@Composable
fun MedicalRecordAccessGate(
    modifier: Modifier = Modifier,
    viewModel: MedicalRecordLockViewModel = hiltViewModel(),
    content: @Composable () -> Unit
) {
    val lockEnabled by viewModel.lockEnabled.collectAsStateLifecycleAware()
    val unlocked by viewModel.unlocked.collectAsStateLifecycleAware()
    val context = LocalContext.current
    val activity = context as? FragmentActivity

    val canAuthenticate = remember(context) { BiometricLock.canAuthenticate(context) }
    val state = MedicalRecordGateUiState(
        loading = lockEnabled == null,
        locked = lockEnabled == true && !unlocked,
        canAuthenticate = canAuthenticate
    )

    // Prompt otomatis sekali saat layar dibuka; pengguna tetap punya tombol
    // untuk mencoba lagi bila menutup prompt.
    LaunchedEffect(state.locked, lockEnabled) {
        if (state.locked) {
            BiometricLock.prompt(
                activity = activity,
                onSuccess = viewModel::onUnlocked,
                onFailed = { /* tetap terkunci; tombol manual tersedia */ }
            )
        }
    }

    MedicalRecordGateContent(
        state = state,
        onUnlock = {
            BiometricLock.prompt(
                activity = activity,
                onSuccess = viewModel::onUnlocked,
                onFailed = { }
            )
        },
        modifier = modifier,
        content = content
    )
}

/**
 * Status gerbang sebagai data, bukan cabang `when` di dalam composable.
 * Dipisah supaya UI test bisa memanggil [MedicalRecordGateContent] langsung
 * tanpa Hilt, biometrik, atau perangkat yang punya sensor.
 */
internal data class MedicalRecordGateUiState(
    val loading: Boolean = true,
    val locked: Boolean = false,
    val canAuthenticate: Boolean = false
)

/**
 * Inti gerbang yang stateless: satu-satunya tempat yang memutuskan apakah
 * konten sensitif boleh dirender. `content` TIDAK PERNAH dipanggil kecuali
 * [MedicalRecordGateUiState.locked] dan `loading` keduanya false.
 */
@Composable
internal fun MedicalRecordGateContent(
    state: MedicalRecordGateUiState,
    onUnlock: () -> Unit,
    modifier: Modifier = Modifier,
    content: @Composable () -> Unit
) {
    when {
        state.loading -> Box(modifier.fillMaxSize().testTag(MedicalRecordGateTags.Loading))
        state.locked -> LockedRecordScreen(
            modifier = modifier,
            canAuthenticate = state.canAuthenticate,
            onUnlock = onUnlock
        )
        else -> content()
    }
}

/** Tag stabil untuk UI test (jangan diganti tanpa memperbarui tes). */
internal object MedicalRecordGateTags {
    const val Loading = "medical_record_gate_loading"
    const val Locked = "medical_record_gate_locked"
    const val UnlockButton = "medical_record_unlock_button"
    const val Content = "medical_record_gate_content"
}

@Composable
private fun LockedRecordScreen(
    modifier: Modifier,
    canAuthenticate: Boolean,
    onUnlock: () -> Unit
) {
    Box(
        modifier = modifier.fillMaxSize().testTag(MedicalRecordGateTags.Locked),
        contentAlignment = Alignment.Center
    ) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(12.dp),
            modifier = Modifier.padding(horizontal = 32.dp)
        ) {
            Box(
                modifier = Modifier
                    .size(64.dp)
                    .clip(CircleShape)
                    .background(Brand.primarySoft),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = Icons.Filled.Lock,
                    contentDescription = null,
                    tint = Brand.primary,
                    modifier = Modifier.size(28.dp)
                )
            }
            Text(
                text = "Rekam medis terkunci",
                fontSize = 17.sp,
                fontWeight = FontWeight.Bold,
                color = Brand.textPrimary,
                textAlign = TextAlign.Center
            )
            Text(
                text = if (canAuthenticate) {
                    "Buka dengan sidik jari atau PIN perangkat untuk melihat rekam medis hewan Anda."
                } else {
                    "Perangkat ini belum memiliki sidik jari atau PIN. Aktifkan kunci layar lalu coba lagi."
                },
                fontSize = 13.sp,
                color = Brand.textSecondary,
                textAlign = TextAlign.Center,
                style = MaterialTheme.typography.bodyMedium
            )
            if (canAuthenticate) {
                Button(
                    onClick = onUnlock,
                    modifier = Modifier
                        .widthIn(min = 200.dp)
                        .testTag(MedicalRecordGateTags.UnlockButton)
                ) {
                    Text("Buka rekam medis", fontWeight = FontWeight.SemiBold)
                }
            }
        }
    }
}
