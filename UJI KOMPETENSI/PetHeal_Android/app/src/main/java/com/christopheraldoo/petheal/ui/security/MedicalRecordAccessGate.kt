package com.christopheraldoo.petheal.ui.security

import android.content.Intent
import android.provider.Settings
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
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.fragment.app.FragmentActivity
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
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
 * 4. Prompt baru diminta saat Activity benar-benar RESUMED. Meminta lebih awal
 *    (mis. tepat setelah navigasi) membuat FragmentManager menolak dialog dan
 *    pengguna melihat layar terkunci tanpa apa pun terjadi — akar masalah
 *    laporan "kunci sidik jari tidak berfungsi".
 * 5. Setiap kegagalan (tidak ada sidik jari, kunci terkunci, sensor sibuk,
 *    dibatalkan) menghasilkan pesan; kunci TIDAK PERNAH dibuka tanpa bukti
 *    autentikasi sukses.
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
    val lifecycleOwner = LocalLifecycleOwner.current

    var availability by remember { mutableStateOf(BiometricLock.availability(context)) }
    var resumed by remember {
        mutableStateOf(lifecycleOwner.lifecycle.currentState.isAtLeast(Lifecycle.State.RESUMED))
    }
    var errorMessage by remember { mutableStateOf<String?>(null) }
    var promptShown by remember { mutableStateOf(false) }
    var manualPromptInFlight by remember { mutableStateOf(false) }

    // Ketersediaan biometrik bisa berubah saat aplikasi berjalan (pengguna
    // mendaftarkan sidik jari). Periksa ulang setiap layar kembali aktif.
    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            val nowResumed = lifecycleOwner.lifecycle.currentState
                .isAtLeast(Lifecycle.State.RESUMED)
            resumed = nowResumed

            if (event == Lifecycle.Event.ON_RESUME) {
                availability = BiometricLock.availability(context)
                viewModel.refreshLockState()
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    val state = MedicalRecordGateUiState(
        loading = lockEnabled == null,
        locked = lockEnabled == true && !unlocked,
        canAuthenticate = availability == BiometricLock.Availability.Available,
        errorMessage = errorMessage,
        availabilityMessage = if (availability == BiometricLock.Availability.Available) {
            null
        } else {
            BiometricLock.availabilityMessage(availability)
        }
    )

    fun startPrompt() {
        if (manualPromptInFlight) return
        manualPromptInFlight = true
        errorMessage = null

        val started = BiometricLock.prompt(
            activity = activity,
            onSuccess = {
                manualPromptInFlight = false
                errorMessage = null
                viewModel.onUnlocked()
            },
            onError = { message ->
                manualPromptInFlight = false
                errorMessage = message
            },
            onCancel = {
                manualPromptInFlight = false
                errorMessage = null
            },
            onAttemptFailed = {
                errorMessage = "Sidik jari tidak dikenali. Coba lagi."
            }
        )

        if (!started) {
            manualPromptInFlight = false
            if (errorMessage == null && activity == null) {
                errorMessage = "Verifikasi hanya bisa dibuka dari layar aplikasi."
            }
        }
    }

    // Prompt otomatis sekali per masuk layar, dan hanya setelah RESUMED.
    LaunchedEffect(state.locked, resumed, lockEnabled) {
        if (!state.locked || !resumed || promptShown) return@LaunchedEffect
        promptShown = true

        if (availability == BiometricLock.Availability.Available) {
            startPrompt()
        }
    }

    MedicalRecordGateContent(
        state = state,
        onUnlock = { startPrompt() },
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
    val canAuthenticate: Boolean = false,
    val errorMessage: String? = null,
    val availabilityMessage: String? = null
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
            errorMessage = state.errorMessage,
            availabilityMessage = state.availabilityMessage,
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
    const val SettingsButton = "medical_record_settings_button"
    const val Error = "medical_record_gate_error"
    const val Content = "medical_record_gate_content"
}

@Composable
private fun LockedRecordScreen(
    modifier: Modifier,
    canAuthenticate: Boolean,
    errorMessage: String?,
    availabilityMessage: String?,
    onUnlock: () -> Unit
) {
    val context = LocalContext.current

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
                    availabilityMessage
                        ?: "Perangkat ini belum memiliki sidik jari atau PIN. Aktifkan kunci layar lalu coba lagi."
                },
                fontSize = 13.sp,
                color = Brand.textSecondary,
                textAlign = TextAlign.Center,
                style = MaterialTheme.typography.bodyMedium
            )

            if (!errorMessage.isNullOrBlank()) {
                Text(
                    text = errorMessage,
                    style = MaterialTheme.typography.bodySmall,
                    fontWeight = FontWeight.Medium,
                    color = Brand.danger,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.testTag(MedicalRecordGateTags.Error)
                )
            }

            if (canAuthenticate) {
                Button(
                    onClick = onUnlock,
                    modifier = Modifier
                        .widthIn(min = 200.dp)
                        .testTag(MedicalRecordGateTags.UnlockButton)
                ) {
                    Text(
                        text = if (errorMessage.isNullOrBlank()) {
                            "Buka rekam medis"
                        } else {
                            "Coba lagi"
                        },
                        fontWeight = FontWeight.SemiBold
                    )
                }
            } else {
                // Tidak ada jalan pintas: pengguna diarahkan menyiapkan kunci
                // layar, bukan dibiarkan masuk tanpa verifikasi.
                TextButton(
                    onClick = {
                        val intent = Intent(Settings.ACTION_SECURITY_SETTINGS)
                            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
                        runCatching { context.startActivity(intent) }
                    },
                    modifier = Modifier.testTag(MedicalRecordGateTags.SettingsButton)
                ) {
                    Text("Buka pengaturan keamanan perangkat")
                }
            }
        }
    }
}
