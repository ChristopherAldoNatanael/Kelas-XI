package com.christopheraldoo.petheal.ui.screens.settings

import androidx.compose.material3.MaterialTheme
import androidx.compose.ui.res.stringResource
import com.christopheraldoo.petheal.R
import com.christopheraldoo.petheal.data.local.ExportLedger
import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.TextSecondary

import android.widget.Toast
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.Badge
import androidx.compose.material.icons.filled.CleaningServices
import androidx.compose.material.icons.filled.DeleteSweep
import androidx.compose.material.icons.filled.Devices
import androidx.compose.material.icons.filled.Fingerprint
import androidx.compose.material.icons.filled.Key
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material.icons.filled.PhotoCamera
import androidx.compose.material.icons.filled.RecordVoiceOver
import androidx.compose.material.icons.filled.Security
import androidx.compose.material.icons.filled.SwitchLeft
import androidx.compose.material.icons.filled.Wifi
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Divider
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.data.local.PreferencesManager
import com.christopheraldoo.petheal.util.BiometricLock
import com.christopheraldoo.petheal.ui.theme.Error
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.SuccessDeep
import com.christopheraldoo.petheal.ui.theme.SurfaceVariant

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PrivacySecurityScreen(
    onNavigateBack: () -> Unit,
    onNavigateToDevices: () -> Unit,
    viewModel: SettingsViewModel = hiltViewModel()
) {
    val uiState by viewModel.uiState.collectAsStateLifecycleAware()
    val bgColor = Background
    val textColor = OnBackground
    val secondaryColor = TextSecondary
    val context = LocalContext.current

    val isGoogleAccount = uiState.authProvider == PreferencesManager.AUTH_PROVIDER_GOOGLE
    var showPasswordDialog by remember { mutableStateOf(false) }
    var showPermissionsDialog by remember { mutableStateOf(false) }

    if (showPasswordDialog) {
        AlertDialog(
            onDismissRequest = {
                viewModel.clearMessages()
                showPasswordDialog = false
            },
            title = {
                Text(
                    if (isGoogleAccount) "Keamanan Akun Google" else "Reset Password",
                    fontWeight = FontWeight.Bold
                )
            },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    if (isGoogleAccount) {
                        Text("Akun ini masuk menggunakan Google. Pengaturan password dan perlindungan akun dikelola dari akun Google Anda.")
                    } else {
                        Text("Kirim kode reset ke email yang terdaftar, lalu selesaikan penggantian password dari halaman login.")
                        AccountInfoCard(
                            label = "Email reset",
                            value = uiState.userEmail ?: "Email akun tidak ditemukan"
                        )
                    }

                    uiState.resetMessage?.let {
                        Text(it, color = SuccessDeep, fontSize = 13.sp)
                    }

                    uiState.error?.let {
                        Text(it, color = Error, fontSize = 13.sp)
                    }
                }
            },
            confirmButton = {
                if (isGoogleAccount) {
                    // Dialog informatif: SATU kontrol penutupan saja.
                    // confirmButton + dismissButton keduanya berlabel
                    // "Tutup" sebelumnya → dua tombol kembar.
                    TextButton(onClick = {
                        viewModel.clearMessages()
                        showPasswordDialog = false
                    }) { Text("Tutup") }
                } else {
                    TextButton(
                        enabled = !uiState.isSendingReset && !uiState.userEmail.isNullOrBlank(),
                        onClick = { viewModel.sendPasswordReset(uiState.userEmail.orEmpty()) }
                    ) {
                        Text(if (uiState.isSendingReset) "Mengirim..." else "Kirim Kode Reset")
                    }
                }
            },
            // Untuk akun Google tidak ada tombol kedua; dismissal via Back
            // atau sentuhan luar dialog tetap aktif (onDismissRequest).
            dismissButton = if (isGoogleAccount) null else {
                {
                    TextButton(onClick = {
                        viewModel.clearMessages()
                        showPasswordDialog = false
                    }) { Text("Tutup") }
                }
            }
        )
    }

    if (showPermissionsDialog) {
        AlertDialog(
            onDismissRequest = { showPermissionsDialog = false },
            title = { Text("Informasi & Pengaturan Izin Data", fontWeight = FontWeight.Bold) },
            text = {
                // Konten panjang pernah bertabrakan dengan tombol pada
                // layar kecil: dua paragraf padat tanpa hierarki dan
                // tanpa scroll. Kini: pengantar -> daftar izin (ikon +
                // judul + deskripsi) -> catatan, semuanya di Column yang
                // bisa di-scroll bila tinggi layar tidak cukup.
                Column(
                    modifier = Modifier.verticalScroll(rememberScrollState()),
                    verticalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    Text(
                        "Aplikasi meminta izin berikut hanya untuk fitur inti PetHeal:",
                        fontSize = 14.sp,
                        lineHeight = 20.sp,
                        color = OnBackground
                    )
                    PermissionInfoRow(
                        icon = Icons.Default.PhotoCamera,
                        title = "Kamera & Galeri",
                        description = "Mengambil dan memperbarui foto hewan peliharaan serta foto profil."
                    )
                    PermissionInfoRow(
                        icon = Icons.Default.Notifications,
                        title = "Notifikasi",
                        description = "Mengirim pengingat jadwal booking dan tindak lanjut (follow-up)."
                    )
                    PermissionInfoRow(
                        icon = Icons.Default.Wifi,
                        title = "Jaringan",
                        description = "Sinkronisasi booking, pembayaran, dan rekam medis dengan layanan klinik."
                    )
                    Text(
                        "PetHeal hanya menampilkan informasi ini — pencabutan atau pengaturan ulang izin dilakukan lewat sistem Android, bukan dari dialog ini.",
                        fontSize = 13.sp,
                        lineHeight = 18.sp,
                        color = TextSecondary
                    )
                }
            },
            confirmButton = {
                // Tindakan NYATA: membuka halaman izin aplikasi di sistem.
                TextButton(onClick = {
                    showPermissionsDialog = false
                    runCatching {
                        context.startActivity(
                            android.content.Intent(
                                android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS,
                                android.net.Uri.fromParts("package", context.packageName, null)
                            )
                        )
                    }
                }) { Text("Buka Pengaturan Aplikasi") }
            },
            dismissButton = {
                TextButton(onClick = { showPermissionsDialog = false }) { Text("Tutup") }
            }
        )
    }

    var showDeleteExportsDialog by remember { mutableStateOf(false) }
    if (showDeleteExportsDialog) {
        AlertDialog(
            onDismissRequest = { showDeleteExportsDialog = false },
            title = {
                Text(
                    stringResource(R.string.privacy_delete_exports_title),
                    fontWeight = FontWeight.Bold
                )
            },
            text = { Text(stringResource(R.string.privacy_delete_exports_body)) },
            confirmButton = {
                TextButton(onClick = {
                    val removed = ExportLedger.deleteAll(context)
                    showDeleteExportsDialog = false
                    val message = if (removed > 0) {
                        context.getString(R.string.privacy_delete_exports_done, removed)
                    } else {
                        context.getString(R.string.privacy_delete_exports_none)
                    }
                    Toast.makeText(context, message, Toast.LENGTH_SHORT).show()
                }) { Text(stringResource(R.string.refund_delete)) }
            },
            dismissButton = {
                TextButton(onClick = { showDeleteExportsDialog = false }) {
                    Text(stringResource(R.string.common_cancel))
                }
            }
        )
    }

    var showClearCacheDialog by remember { mutableStateOf(false) }
    if (showClearCacheDialog) {
        AlertDialog(
            onDismissRequest = { showClearCacheDialog = false },
            title = { Text("Bersihkan Cache?", fontWeight = FontWeight.Bold) },
            text = {
                Text("File sementara (seperti gambar yang tersimpan) akan dihapus. Data akun Anda tidak ikut terhapus.")
            },
            confirmButton = {
                TextButton(onClick = {
                    runCatching {
                        context.cacheDir.deleteRecursively()
                        context.externalCacheDir?.deleteRecursively()
                    }
                    showClearCacheDialog = false
                    Toast.makeText(context, "Cache sementara dibersihkan", Toast.LENGTH_SHORT).show()
                }) { Text("Bersihkan") }
            },
            dismissButton = {
                TextButton(onClick = { showClearCacheDialog = false }) { Text("Batal") }
            }
        )
    }

    Scaffold(
        containerColor = bgColor,
        topBar = {
            TopAppBar(
                title = {
                    Text(
                        "Privasi & Keamanan",
                        color = textColor,
                        fontSize = 18.sp,
                        fontWeight = FontWeight.Bold
                    )
                },
                navigationIcon = {
                    IconButton(onClick = onNavigateBack) {
                        Icon(Icons.Default.ArrowBack, contentDescription = "Kembali", tint = textColor)
                    }
                },
                colors = TopAppBarDefaults.topAppBarColors(containerColor = bgColor)
            )
        }
    ) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
                .padding(16.dp)
                .verticalScroll(rememberScrollState()),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            SettingsSectionCard(title = "Keamanan Akun") {
                SettingsActionRow(
                    icon = Icons.Default.Badge,
                    label = "Metode Masuk",
                    showChevron = false,
                    enabled = false,
                    trailing = {
                        Text(
                            if (isGoogleAccount) "Google" else "Email",
                            color = secondaryColor,
                            fontSize = 12.sp,
                            fontWeight = FontWeight.SemiBold
                        )
                    }
                )
                Divider(color = secondaryColor.copy(alpha = 0.2f))
                SettingsActionRow(
                    icon = Icons.Default.Key,
                    label = if (isGoogleAccount) "Keamanan Akun Google" else "Reset Password",
                    onClick = { showPasswordDialog = true }
                )
                Divider(color = secondaryColor.copy(alpha = 0.2f))
                // Satu pintu untuk dua pertanyaan: "masuk di mana saja?" dan
                // "ada aktivitas mencurigakan?". Daftar + pemantauan berasal
                // dari server, bukan perkiraan aplikasi.
                SettingsActionRow(
                    icon = Icons.Default.Devices,
                    label = "Perangkat & Keamanan",
                    onClick = onNavigateToDevices
                )
            }

            SettingsSectionCard(title = "Privasi") {
                SettingsActionRow(
                    icon = Icons.Default.RecordVoiceOver,
                    label = "Pengumuman suara antrian",
                    showChevron = false,
                    onClick = { viewModel.setQueueVoiceEnabled(!uiState.queueVoiceEnabled) },
                    trailing = {
                        // Baris di atas sudah menangani tap; switch hanya
                        // menampilkan nilai agar satu tap tidak men-toggle dua
                        // kali (row + switch) dan mengembalikan nilai semula.
                        Switch(
                            checked = uiState.queueVoiceEnabled,
                            onCheckedChange = null,
                            colors = SwitchDefaults.colors(checkedTrackColor = Primary)
                        )
                    }
                )
                Text(
                    "Saat aplikasi terbuka, panggilan dokter dibacakan dengan suara. " +
                        "Di background, panggilan tetap masuk lewat notifikasi. " +
                        "Suara otomatis diam ketika ponsel silent atau Do Not Disturb.",
                    fontSize = 12.sp,
                    lineHeight = 18.sp,
                    color = secondaryColor,
                    modifier = Modifier.padding(start = 40.dp, end = 4.dp, bottom = 4.dp)
                )
                Divider(color = secondaryColor.copy(alpha = 0.2f))
                val biometricAvailable = remember { BiometricLock.canAuthenticate(context) }
                SettingsActionRow(
                    icon = Icons.Default.Fingerprint,
                    label = "Kunci rekam medis",
                    showChevron = false,
                    onClick = {
                        if (!biometricAvailable) {
                            Toast.makeText(
                                context,
                                "Atur sidik jari atau PIN layar kunci terlebih dahulu di pengaturan Android.",
                                Toast.LENGTH_LONG
                            ).show()
                        } else {
                            viewModel.setMedicalRecordLockEnabled(!uiState.medicalRecordLockEnabled)
                        }
                    },
                    trailing = {
                        Switch(
                            checked = uiState.medicalRecordLockEnabled,
                            onCheckedChange = null,
                            enabled = biometricAvailable,
                            colors = SwitchDefaults.colors(checkedTrackColor = Primary)
                        )
                    }
                )
                Text(
                    if (biometricAvailable) {
                        "Minta sidik jari atau PIN perangkat setiap membuka rekam medis. Data rekam medis tetap tidak disimpan di perangkat."
                    } else {
                        "Belum ada sidik jari atau PIN layar kunci di perangkat ini. Atur dulu di pengaturan Android."
                    },
                    fontSize = 12.sp,
                    lineHeight = 18.sp,
                    color = secondaryColor,
                    modifier = Modifier.padding(start = 40.dp, end = 4.dp, bottom = 4.dp)
                )
                Divider(color = secondaryColor.copy(alpha = 0.2f))
                SettingsActionRow(
                    icon = Icons.Default.SwitchLeft,
                    // Label jujur: layar ini menjelaskan izin lalu membawa
                    // user ke pengaturan sistem — bukan mengelola izin sendiri.
                    label = "Informasi & Pengaturan Izin Data",
                    onClick = { showPermissionsDialog = true }
                )
                Divider(color = secondaryColor.copy(alpha = 0.2f))
                SettingsActionRow(
                    icon = Icons.Default.CleaningServices,
                    label = "Bersihkan Cache",
                    onClick = { showClearCacheDialog = true }
                )
                Divider(color = secondaryColor.copy(alpha = 0.2f))
                // Dokumen ekspor (bukti pembayaran / salinan rekam medis)
                // tersimpan di folder publik milik pengguna. Aplikasi tidak
                // menghapusnya diam-diam, tetapi pengguna harus bisa
                // menghapusnya di sini — termasuk di perangkat bersama.
                SettingsActionRow(
                    icon = Icons.Default.DeleteSweep,
                    label = stringResource(R.string.privacy_delete_exports),
                    onClick = { showDeleteExportsDialog = true }
                )
                Text(
                    stringResource(R.string.privacy_delete_exports_hint),
                    style = MaterialTheme.typography.bodySmall,
                    color = secondaryColor,
                    modifier = Modifier.padding(start = 40.dp, end = 4.dp, bottom = 4.dp)
                )
            }

            Card(
                colors = CardDefaults.cardColors(containerColor = Color.White)
            ) {
                Column(
                    modifier = Modifier.padding(18.dp),
                    verticalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    Box(
                        modifier = Modifier
                            .clip(CircleShape)
                            .padding(2.dp),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(Icons.Default.Security, contentDescription = null, tint = Primary)
                    }
                    Text("Hanya pengaturan yang benar-benar aktif yang ditampilkan di sini.", color = textColor, fontWeight = FontWeight.SemiBold)
                    Text(
                        "Kunci rekam medis memakai sidik jari atau PIN perangkat. " +
                            "Sesi, perangkat yang masuk, dan aktivitas mencurigakan dipantau di server — " +
                            "buka Perangkat & Keamanan untuk memeriksa dan mengeluarkan sesi lain.",
                        color = secondaryColor,
                        fontSize = 13.sp,
                        lineHeight = 20.sp,
                        textAlign = TextAlign.Start
                    )
                }
            }
        }
    }
}

/**
 * Satu baris informasi izin dalam dialog: ikon kecil + judul + deskripsi.
 * Dipakai agar daftar izin punya hierarki visual yang konsisten dan
 * tidak menumpuk jadi satu paragraf panjang yang sulit dibaca.
 */
@Composable
private fun PermissionInfoRow(
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    title: String,
    description: String
) {
    Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
        Box(
            modifier = Modifier
                .size(34.dp)
                .clip(CircleShape)
                .background(SurfaceVariant),
            contentAlignment = Alignment.Center
        ) {
            Icon(icon, contentDescription = null, tint = Primary, modifier = Modifier.size(18.dp))
        }
        Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(title, fontSize = 14.sp, fontWeight = FontWeight.SemiBold, color = OnBackground)
            Text(description, fontSize = 13.sp, lineHeight = 18.sp, color = TextSecondary)
        }
    }
}

@Composable
private fun AccountInfoCard(label: String, value: String) {
    Card(colors = CardDefaults.cardColors(containerColor = SurfaceVariant)) {
        Column(modifier = Modifier.padding(horizontal = 14.dp, vertical = 12.dp)) {
            Text(label, color = TextSecondary, fontSize = 11.sp, fontWeight = FontWeight.SemiBold)
            Text(value, color = OnBackground, fontSize = 14.sp, fontWeight = FontWeight.Medium)
        }
    }
}
