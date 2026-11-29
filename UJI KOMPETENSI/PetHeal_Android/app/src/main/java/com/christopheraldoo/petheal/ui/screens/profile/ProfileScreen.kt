package com.christopheraldoo.petheal.ui.screens.profile

import com.christopheraldoo.petheal.R
import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.OnPrimaryStrong
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.Surface
import com.christopheraldoo.petheal.ui.theme.TextSecondary

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.widget.Toast
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.util.MediumImage
import com.christopheraldoo.petheal.util.buildPhotoUrl
import com.christopheraldoo.petheal.util.compressImageFile
import com.christopheraldoo.petheal.util.formatPhoneForDisplay
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File
import java.io.FileOutputStream
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import com.christopheraldoo.petheal.ui.theme.Error
import com.christopheraldoo.petheal.ui.theme.ErrorSoft
import com.christopheraldoo.petheal.ui.theme.SuccessDeep
import com.christopheraldoo.petheal.ui.theme.SuccessSoft
import com.christopheraldoo.petheal.ui.theme.WarningText
import com.christopheraldoo.petheal.ui.components.OtpInput
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware

// ─── Brand tokens → satu sumber: ui/theme/Color.kt ───────────────────────────
private val PrimaryFg     = OnPrimaryStrong
private val BgDark        = Background
private val SurfaceDark   = Surface
private val BorderDark    = Outline
private val TextPrimary   = OnBackground
private val TextSecDark   = TextSecondary

// ─── ProfileScreen ─────────────────────────────────────────────────────────────
@Composable
fun ProfileScreen(
    onNavigateBack: () -> Unit,
    onNavigateToEdit: () -> Unit,
    onLogout: () -> Unit,
    onNavigateToNotifications: () -> Unit,
    onNavigateToServiceRequests: () -> Unit = {},
    onNavigateToChats: () -> Unit = {},
    onNavigateToLabResults: () -> Unit = {},
    onNavigateToCaregivers: () -> Unit = {},
    onNavigateToPrivacy: () -> Unit,
    onNavigateToHelp: () -> Unit,
    onNavigateToAbout: () -> Unit,
    onTabSelected: (com.christopheraldoo.petheal.ui.components.PetHealTab) -> Unit = {},
    viewModel: ProfileViewModel = hiltViewModel()
) {
    val state by viewModel.profileState.collectAsStateLifecycleAware()
    var showLogoutDialog by remember { mutableStateOf(false) }
    // PHASE 7: two-step verified deletion (anti-kepencet).
    var showDeleteDialog by remember { mutableStateOf(false) }
    var deleteStep by remember { mutableStateOf(1) }
    var deleteUnderstood by remember { mutableStateOf(false) }
    var deleteConfirmText by remember { mutableStateOf("") }
    var deleteCode by remember { mutableStateOf("") }

    // ── Ganti foto profil (badge kamera) ──────────────────────────────────
    // Alur sama seperti form hewan: kamera/galeri → kompres background
    // (batas backend 4096KB) → upload otomatis.
    val context = LocalContext.current
    var showPhotoSheet by remember { mutableStateOf(false) }
    var showRefundAccountDialog by remember { mutableStateOf(false) }
    var pendingLaunch by remember { mutableStateOf<String?>(null) } // "camera" | "gallery"
    var previewPhotoUri by remember { mutableStateOf<Uri?>(null) }
    var isProcessingPhoto by remember { mutableStateOf(false) }
    var cameraUri by remember { mutableStateOf<Uri?>(null) }
    var cameraFile by remember { mutableStateOf<File?>(null) }
    val photoScope = rememberCoroutineScope()

    fun processAndUpload(rawFileProvider: () -> File?) {
        isProcessingPhoto = true
        photoScope.launch(Dispatchers.Default) {
            val compressed = try {
                val raw = rawFileProvider()
                if (raw != null) compressImageFile(context, raw) ?: raw else null
            } catch (_: Exception) { null }
            withContext(Dispatchers.Main) {
                isProcessingPhoto = false
                if (compressed != null && compressed.exists()) {
                    viewModel.uploadProfilePhoto(compressed)
                }
            }
        }
    }

    val galleryLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.GetContent()
    ) { uri: Uri? ->
        if (uri != null) {
            previewPhotoUri = uri
            processAndUpload { copyUriToFile(context, uri) }
        }
    }

    val cameraLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.TakePicture()
    ) { success: Boolean ->
        if (success && cameraUri != null) {
            previewPhotoUri = cameraUri
            val captured = cameraFile
            processAndUpload { captured }
        }
    }

    val cameraPermissionLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (granted) {
            val (uri, file) = createProfileImageFile(context)
            cameraUri = uri; cameraFile = file
            cameraLauncher.launch(uri)
        }
    }

    val storagePermissionLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (granted) galleryLauncher.launch("image/*")
    }

    fun launchCamera() {
        if (ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) ==
            PackageManager.PERMISSION_GRANTED
        ) {
            val (uri, file) = createProfileImageFile(context)
            cameraUri = uri; cameraFile = file
            cameraLauncher.launch(uri)
        } else {
            cameraPermissionLauncher.launch(Manifest.permission.CAMERA)
        }
    }

    fun launchGallery() {
        val storagePermission = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            Manifest.permission.READ_MEDIA_IMAGES
        } else {
            Manifest.permission.READ_EXTERNAL_STORAGE
        }
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU ||
            ContextCompat.checkSelfPermission(context, storagePermission) ==
            PackageManager.PERMISSION_GRANTED
        ) {
            galleryLauncher.launch("image/*")
        } else {
            storagePermissionLauncher.launch(storagePermission)
        }
    }

    // Sheet harus tertutup penuh dulu sebelum kamera dibuka (pola form hewan).
    LaunchedEffect(showPhotoSheet) {
        if (!showPhotoSheet && pendingLaunch != null) {
            kotlinx.coroutines.delay(150)
            when (pendingLaunch) {
                "camera" -> launchCamera()
                "gallery" -> launchGallery()
            }
            pendingLaunch = null
        }
    }

    // Preview lokal dibersihkan setelah upload selesai (sukses pakai URL baru,
    // gagal kembali ke foto lama + snackbar error yang sudah ada).
    LaunchedEffect(state.isUploadingPhoto) {
        if (!state.isUploadingPhoto && state.error == null && state.photoMessage != null) {
            previewPhotoUri = null
        }
    }
    LaunchedEffect(state.error) {
        if (state.error != null) previewPhotoUri = null
    }

    // Logout confirmation dialog
    if (showLogoutDialog) {
        AlertDialog(
            onDismissRequest = { showLogoutDialog = false },
            containerColor = SurfaceDark,
            titleContentColor = TextPrimary,
            textContentColor = TextSecDark,
            title = { Text("Keluar", fontWeight = FontWeight.Bold) },
            text = { Text("Yakin ingin keluar dari akun Anda?") },
            confirmButton = {
                TextButton(
                    onClick = {
                        showLogoutDialog = false
                        viewModel.logout(onLoggedOut = onLogout)
                    }
                ) {
                    Text("Keluar", color = Error, fontWeight = FontWeight.SemiBold)
                }
            },
            dismissButton = {
                TextButton(onClick = { showLogoutDialog = false }) {
                    Text("Batal", color = Primary)
                }
            }
        )
    }

    // Delete-account dialog: step 1 = consequences + checklist,
    // step 2 = type HAPUS, step 3 = email OTP. Nothing fires by tap alone and
    // the server only deletes after the code is verified.
    fun resetDeleteDialog() {
        showDeleteDialog = false
        deleteStep = 1
        deleteUnderstood = false
        deleteConfirmText = ""
        deleteCode = ""
        viewModel.resetDeleteOtp()
    }

    if (showDeleteDialog) {
        val busy = state.isDeleting
        val deleteOtp = state.deleteOtp
        AlertDialog(
            onDismissRequest = { if (!busy) resetDeleteDialog() },
            containerColor = SurfaceDark,
            titleContentColor = TextPrimary,
            textContentColor = TextSecDark,
            title = { Text("Hapus Akun Permanen", fontWeight = FontWeight.Bold) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    when (deleteStep) {
                        1 -> {
                            Text(
                                "Tindakan ini menghapus akun Anda secara permanen, " +
                                    "termasuk seluruh data hewan, booking, dan riwayat medis. " +
                                    "Data yang terhapus tidak dapat dikembalikan.",
                                fontSize = 13.sp,
                                lineHeight = 19.sp
                            )
                            Row(
                                verticalAlignment = Alignment.CenterVertically,
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .clickable(enabled = !busy) {
                                        deleteUnderstood = !deleteUnderstood
                                    }
                            ) {
                                Checkbox(
                                    checked = deleteUnderstood,
                                    onCheckedChange = { deleteUnderstood = it },
                                    enabled = !busy
                                )
                                Spacer(Modifier.width(8.dp))
                                Text(
                                    "Saya memahami dan tetap ingin menghapus akun",
                                    fontSize = 13.sp
                                )
                            }
                        }

                        2 -> {
                            Text(
                                "Langkah terakhir: ketik HAPUS (huruf kapital semua) " +
                                    "untuk mengonfirmasi.",
                                fontSize = 13.sp,
                                lineHeight = 19.sp
                            )
                            OutlinedTextField(
                                value = deleteConfirmText,
                                onValueChange = { deleteConfirmText = it },
                                singleLine = true,
                                enabled = !busy,
                                placeholder = { Text("Ketik HAPUS") },
                                keyboardOptions = KeyboardOptions(
                                    capitalization = KeyboardCapitalization.Characters,
                                    keyboardType = KeyboardType.Text
                                ),
                                modifier = Modifier.fillMaxWidth()
                            )
                        }

                        else -> {
                            Text(
                                "Masukkan 6 digit kode yang dikirim ke email akun Anda. " +
                                    "Kode ini membuktikan bahwa permintaan memang dari pemilik akun.",
                                fontSize = 13.sp,
                                lineHeight = 19.sp
                            )

                            when {
                                deleteOtp.isSending -> {
                                    Row(
                                        verticalAlignment = Alignment.CenterVertically,
                                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                                    ) {
                                        CircularProgressIndicator(
                                            modifier = Modifier.size(16.dp),
                                            strokeWidth = 2.dp,
                                            color = Primary
                                        )
                                        Text("Mengirim kode...", fontSize = 13.sp)
                                    }
                                }

                                deleteOtp.sentTo != null -> {
                                    Text(
                                        "Kode dikirim ke ${deleteOtp.sentTo}. " +
                                            "Berlaku ${deleteOtp.expiresInMinutes} menit.",
                                        fontSize = 12.sp,
                                        color = TextSecDark
                                    )
                                    OtpInput(
                                        value = deleteCode,
                                        onValueChange = { deleteCode = it },
                                        enabled = !busy,
                                        isError = deleteOtp.error != null
                                    )
                                    if (!deleteOtp.mailSent) {
                                        Text(
                                            stringResource(R.string.otp_mail_delayed_hint),
                                            fontSize = 12.sp,
                                            color = WarningText
                                        )
                                    }
                                    deleteOtp.error?.let { message ->
                                        Text(message, color = Error, fontSize = 12.sp)
                                    }
                                    Row(
                                        verticalAlignment = Alignment.CenterVertically,
                                        horizontalArrangement = Arrangement.End,
                                        modifier = Modifier.fillMaxWidth()
                                    ) {
                                        Text("Tidak menerima kode?", fontSize = 12.sp, color = TextSecDark)
                                        TextButton(
                                            enabled = !busy,
                                            onClick = {
                                                deleteCode = ""
                                                viewModel.requestDeleteOtp()
                                            }
                                        ) {
                                            Text("Kirim Ulang", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                                        }
                                    }
                                }

                                else -> {
                                    Text(
                                        "Kode belum terkirim. Periksa koneksi lalu coba lagi.",
                                        fontSize = 12.sp,
                                        color = TextSecDark
                                    )
                                    deleteOtp.error?.let { message ->
                                        Text(message, color = Error, fontSize = 12.sp)
                                    }
                                    TextButton(
                                        enabled = !deleteOtp.isSending,
                                        onClick = { viewModel.requestDeleteOtp() }
                                    ) {
                                        Text("Coba Kirim Kode", fontWeight = FontWeight.SemiBold)
                                    }
                                }
                            }
                        }
                    }
                }
            },
            confirmButton = {
                when (deleteStep) {
                    1 -> TextButton(
                        enabled = deleteUnderstood && !busy,
                        onClick = { deleteStep = 2 }
                    ) {
                        Text("Lanjutkan", fontWeight = FontWeight.SemiBold)
                    }

                    2 -> TextButton(
                        enabled = deleteConfirmText.trim() == "HAPUS" && !busy,
                        onClick = {
                            deleteStep = 3
                            deleteCode = ""
                            viewModel.requestDeleteOtp()
                        },
                        colors = ButtonDefaults.textButtonColors(contentColor = Error)
                    ) {
                        Text("Kirim Kode Verifikasi", fontWeight = FontWeight.Bold)
                    }

                    else -> TextButton(
                        enabled = deleteCode.length == 6 && !busy && !deleteOtp.isSending,
                        onClick = {
                            viewModel.verifyDeleteOtpAndDelete(
                                code = deleteCode,
                                onDeleted = {
                                    Toast.makeText(
                                        context,
                                        "Akun dan seluruh datanya berhasil dihapus permanen.",
                                        Toast.LENGTH_LONG
                                    ).show()
                                    onLogout()
                                }
                            )
                        },
                        colors = ButtonDefaults.textButtonColors(contentColor = Error)
                    ) {
                        if (busy) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(18.dp),
                                strokeWidth = 2.dp,
                                color = Error
                            )
                        } else {
                            Text("Verifikasi & Hapus", fontWeight = FontWeight.Bold)
                        }
                    }
                }
            },
            dismissButton = {
                TextButton(
                    enabled = !busy,
                    onClick = {
                        if (deleteStep == 3 && deleteOtp.sentTo != null) {
                            deleteStep = 2
                            deleteCode = ""
                            viewModel.resetDeleteOtp()
                        } else {
                            resetDeleteDialog()
                        }
                    }
                ) {
                    Text(if (deleteStep == 1) "Batal" else "Kembali", color = Primary)
                }
            }
        )
    }

    if (showRefundAccountDialog) {
        RefundAccountDialog(
            bankName = state.user?.refundBankName.orEmpty(),
            accountNumber = state.user?.refundAccountNumber.orEmpty(),
            accountHolder = state.user?.refundAccountHolder.orEmpty(),
            isSaving = state.isSavingRefundAccount,
            error = state.refundAccountError,
            message = state.refundAccountMessage,
            onDismiss = {
                if (!state.isSavingRefundAccount) {
                    showRefundAccountDialog = false
                    viewModel.clearRefundAccountNotice()
                }
            },
            onSave = { bank, number, holder ->
                viewModel.saveRefundAccount(bank, number, holder)
            }
        )
    }

    // ── Photo source sheet (gaya sama seperti form hewan) ───────────────
    if (showPhotoSheet) {
        ProfilePhotoSheet(
            onCamera = { pendingLaunch = "camera"; showPhotoSheet = false },
            onGallery = { pendingLaunch = "gallery"; showPhotoSheet = false },
            onDismiss = { showPhotoSheet = false }
        )
    }

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(BgDark)
    ) {
        Column(modifier = Modifier.fillMaxSize()) {

            // ── Hero Header ──────────────────────────────────────────────────
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .background(SurfaceDark)
                    .padding(top = 48.dp, bottom = 28.dp, start = 20.dp, end = 20.dp)
            ) {
                Column(
                    horizontalAlignment = Alignment.CenterHorizontally,
                    modifier = Modifier.fillMaxWidth()
                ) {
                    // Avatar (ketuk badge kamera untuk ganti foto)
                    val isPhotoBusy = isProcessingPhoto || state.isUploadingPhoto
                    Box(contentAlignment = Alignment.BottomEnd) {
                        Box(
                            modifier = Modifier
                                .size(96.dp)
                                .clip(CircleShape)
                                .border(3.dp, Primary, CircleShape)
                                .background(BorderDark),
                            contentAlignment = Alignment.Center
                        ) {
                            val preview = previewPhotoUri
                            val photo = buildPhotoUrl(state.user?.photo)
                            if (preview != null) {
                                MediumImage(
                                    model = preview,
                                    contentDescription = "Pratinjau foto profil",
                                    contentScale = ContentScale.Crop,
                                    modifier = Modifier.fillMaxSize().clip(CircleShape)
                                )
                            } else if (!photo.isNullOrBlank()) {
                                MediumImage(
                                    model = photo,
                                    contentDescription = "Profile Photo",
                                    contentScale = ContentScale.Crop,
                                    modifier = Modifier.fillMaxSize().clip(CircleShape)
                                )
                            } else {
                                Icon(
                                    imageVector = Icons.Filled.Person,
                                    contentDescription = null,
                                    tint = TextSecDark,
                                    modifier = Modifier.size(48.dp)
                                )
                            }
                            if (isPhotoBusy) {
                                Box(
                                    modifier = Modifier
                                        .fillMaxSize()
                                        .clip(CircleShape)
                                        .background(Color.Black.copy(alpha = 0.45f)),
                                    contentAlignment = Alignment.Center
                                ) {
                                    CircularProgressIndicator(
                                        color = Color.White,
                                        strokeWidth = 3.dp,
                                        modifier = Modifier.size(28.dp)
                                    )
                                }
                            }
                        }
                        // Camera badge — kini fungsional.
                        Box(
                            modifier = Modifier
                                .size(32.dp)
                                .clip(CircleShape)
                                .background(if (isPhotoBusy) TextSecDark else Primary)
                                .border(2.dp, BgDark, CircleShape)
                                .clickable(enabled = !isPhotoBusy) { showPhotoSheet = true },
                            contentAlignment = Alignment.Center
                        ) {
                            Icon(
                                imageVector = Icons.Filled.CameraAlt,
                                contentDescription = "Ganti foto profil",
                                tint = PrimaryFg,
                                modifier = Modifier.size(16.dp)
                            )
                        }
                    }

                    Spacer(Modifier.height(12.dp))

                    // Name
                    if (state.isLoading) {
                        Box(
                            modifier = Modifier
                                .width(140.dp)
                                .height(20.dp)
                                .clip(RoundedCornerShape(4.dp))
                                .background(BorderDark)
                        )
                        Spacer(Modifier.height(8.dp))
                        Box(
                            modifier = Modifier
                                .width(180.dp)
                                .height(14.dp)
                                .clip(RoundedCornerShape(4.dp))
                                .background(BorderDark)
                        )
                    } else {
                        Text(
                            text = state.user?.name ?: "—",
                            color = TextPrimary,
                            fontSize = 20.sp,
                            fontWeight = FontWeight.Bold
                        )
                        Spacer(Modifier.height(4.dp))
                        Text(
                            text = state.user?.email ?: "",
                            color = TextSecDark,
                            fontSize = 13.sp
                        )
                    }

                    Spacer(Modifier.height(16.dp))

                    // Edit Profile button
                    Button(
                        onClick = onNavigateToEdit,
                        shape = RoundedCornerShape(18.dp),
                        colors = ButtonDefaults.buttonColors(
                            containerColor = Primary,
                            contentColor = Color.White
                        ),
                        contentPadding = PaddingValues(horizontal = 24.dp, vertical = 10.dp)
                    ) {
                        Icon(
                            imageVector = Icons.Filled.Edit,
                            contentDescription = null,
                            modifier = Modifier.size(16.dp)
                        )
                        Spacer(Modifier.width(6.dp))
                        Text("Ubah Profil", fontWeight = FontWeight.SemiBold, fontSize = 14.sp)
                    }

                    // (Trust pill "Secure Account" / "Support Ready" dihapus —
                    // klaim statis tanpa sumber data nyata; bukan fitur, hanya
                    // dekorasi yang bisa ditanya penguji.)
                    Spacer(Modifier.height(16.dp))
                }
            }

            // ── Body ─────────────────────────────────────────────────────────
            Column(
            modifier = Modifier
                .fillMaxSize()
                .verticalScroll(rememberScrollState())
                .padding(horizontal = 20.dp)
                .padding(bottom = 132.dp)
        ) {
                Spacer(Modifier.height(16.dp))

                // Account section
                ProfileSectionCard(title = "Informasi Profil") {
                    ProfileInfoRow(
                        icon = Icons.Outlined.Person,
                        label = "Nama Lengkap",
                        value = state.user?.name ?: "—"
                    )
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileInfoRow(
                        icon = Icons.Outlined.Email,
                        label = "Email",
                        value = state.user?.email ?: "—"
                    )
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileInfoRow(
                        icon = Icons.Outlined.Phone,
                        label = "Telepon",
                        value = state.user?.phone?.takeIf { it.isNotBlank() }
                            ?.let(::formatPhoneForDisplay)
                            ?: "Belum diisi"
                    )
                    // Tanpa nomor, klinik tidak bisa menghubungi pasien saat
                    // jadwal berubah atau dana harus dikembalikan. Baris ini
                    // memberi jalan isi tanpa harus mencari menu Edit Profil.
                    if (state.user?.phone.isNullOrBlank() && state.user?.id != null) {
                        Divider(color = BorderDark, thickness = 0.5.dp)
                        ProfileActionRow(
                            icon = Icons.Outlined.Chat,
                            label = "Lengkapi nomor WhatsApp",
                            onClick = onNavigateToEdit
                        )
                    }
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileInfoRow(
                        icon = Icons.Outlined.Shield,
                        label = "Tipe Akun",
                        value = when (state.user?.role?.lowercase()) {
                            "doctor" -> "Dokter"
                            "admin", "clinic_admin" -> "Admin Klinik"
                            "super_admin" -> "Super Admin"
                            else -> "Pemilik Hewan"
                        }
                    )
                }

                Spacer(Modifier.height(16.dp))

                // App section
                ProfileSectionCard(title = "Pengaturan Akun") {
                    ProfileActionRow(
                        icon = Icons.Outlined.Notifications,
                        label = "Notifikasi",
                        onClick = onNavigateToNotifications
                    )
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileActionRow(
                        icon = Icons.Outlined.Chat,
                        label = "Pesan dokter",
                        subtitle = "Percakapan dengan dokter klinik",
                        onClick = onNavigateToChats
                    )
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileActionRow(
                        icon = Icons.Outlined.SupportAgent,
                        label = "Permintaan Layanan",
                        onClick = onNavigateToServiceRequests
                    )
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileActionRow(
                        icon = Icons.Outlined.Biotech,
                        label = "Hasil laboratorium",
                        subtitle = "Hasil pemeriksaan yang sudah diverifikasi dokter",
                        onClick = onNavigateToLabResults
                    )
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileActionRow(
                        icon = Icons.Outlined.AccountBalance,
                        label = "Rekening pengembalian dana",
                        subtitle = refundAccountSummary(state.user),
                        onClick = { showRefundAccountDialog = true }
                    )
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileActionRow(
                        icon = Icons.Outlined.FamilyRestroom,
                        label = "Akses Keluarga",
                        onClick = onNavigateToCaregivers
                    )
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileActionRow(
                        icon = Icons.Outlined.Lock,
                        label = "Privasi & Keamanan",
                        onClick = onNavigateToPrivacy
                    )
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileActionRow(
                        icon = Icons.Outlined.HelpOutline,
                        label = "Bantuan & Dukungan",
                        onClick = onNavigateToHelp
                    )
                    Divider(color = BorderDark, thickness = 0.5.dp)
                    ProfileActionRow(
                        icon = Icons.Outlined.Info,
                        label = "Tentang Aplikasi",
                        onClick = onNavigateToAbout
                    )
                }

                Spacer(Modifier.height(24.dp))

                // Logout button
                OutlinedButton(
                    onClick = { showLogoutDialog = true },
                    shape = RoundedCornerShape(18.dp),
                    colors = ButtonDefaults.outlinedButtonColors(
                        contentColor = Error
                    ),
                    border = androidx.compose.foundation.BorderStroke(1.dp, ErrorSoft),
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(52.dp)
                ) {
                    Icon(
                        imageVector = Icons.Outlined.Logout,
                        contentDescription = null,
                        modifier = Modifier.size(18.dp)
                    )
                    Spacer(Modifier.width(8.dp))
                    Text("Keluar", fontWeight = FontWeight.SemiBold, fontSize = 15.sp)
                }

                Spacer(Modifier.height(12.dp))

                // PHASE 7: danger zone — verified two-step deletion.
                OutlinedButton(
                    onClick = {
                        deleteStep = 1
                        deleteUnderstood = false
                        deleteConfirmText = ""
                        deleteCode = ""
                        viewModel.resetDeleteOtp()
                        showDeleteDialog = true
                    },
                    shape = RoundedCornerShape(18.dp),
                    colors = ButtonDefaults.outlinedButtonColors(
                        contentColor = Error
                    ),
                    border = androidx.compose.foundation.BorderStroke(1.dp, Error.copy(alpha = 0.35f)),
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(52.dp)
                ) {
                    Icon(
                        imageVector = Icons.Filled.DeleteForever,
                        contentDescription = null,
                        modifier = Modifier.size(18.dp)
                    )
                    Spacer(Modifier.width(8.dp))
                    Text("Hapus Akun", fontWeight = FontWeight.SemiBold, fontSize = 15.sp)
                }
                Text(
                    "Menghapus seluruh data Anda secara permanen",
                    fontSize = 12.sp,
                    color = TextSecDark,
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(top = 8.dp),
                    textAlign = androidx.compose.ui.text.style.TextAlign.Center
                )
            }
        }

        // Error snackbar (lifted above the floating nav)
        state.error?.let { err ->
            Snackbar(
                modifier = Modifier
                    .align(Alignment.BottomCenter)
                    .padding(start = 16.dp, end = 16.dp, bottom = 110.dp),
                containerColor = ErrorSoft,
                contentColor = Error,
                dismissAction = {
                    IconButton(onClick = { viewModel.clearError() }) {
                        Icon(Icons.Filled.Close, contentDescription = "Tutup", tint = Error)
                    }
                }
            ) {
                Text(err)
            }
        }

        // Success snackbar untuk upload foto profil
        state.photoMessage?.let { msg ->
            Snackbar(
                modifier = Modifier
                    .align(Alignment.BottomCenter)
                    .padding(start = 16.dp, end = 16.dp, bottom = 110.dp),
                containerColor = SuccessSoft,
                contentColor = SuccessDeep,
                dismissAction = {
                    IconButton(onClick = { viewModel.clearPhotoMessage() }) {
                        Icon(Icons.Filled.Close, contentDescription = "Tutup", tint = SuccessDeep)
                    }
                }
            ) {
                Text(msg)
            }
        }

        // ── Unified floating bottom nav (PHASE 9) ──────────────────────
        com.christopheraldoo.petheal.ui.components.PetHealFloatingBottomNav(
            selected = com.christopheraldoo.petheal.ui.components.PetHealTab.Profile,
            onSelect = onTabSelected,
            modifier = Modifier.align(Alignment.BottomCenter)
        )
    }
}

// ─── EditProfileScreen ────────────────────────────────────────────────────────
@Composable
fun EditProfileScreen(
    onNavigateBack: () -> Unit,
    onProfileUpdated: () -> Unit,
    viewModel: ProfileViewModel = hiltViewModel()
) {
    val state by viewModel.editState.collectAsStateLifecycleAware()
    val profileState by viewModel.profileState.collectAsStateLifecycleAware()

    var showEmailDialog by remember { mutableStateOf(false) }

    // Dialog ditutup otomatis setelah kode email baru terverifikasi; pesan
    // sukses tetap tampil sebagai snackbar di layar ini.
    LaunchedEffect(profileState.emailOtp.isVerified) {
        if (profileState.emailOtp.isVerified) {
            showEmailDialog = false
            viewModel.resetEmailChangeOtp()
        }
    }

    if (showEmailDialog) {
        EmailChangeDialog(
            currentEmail = state.email,
            otp = profileState.emailOtp,
            onRequestCode = viewModel::requestEmailChangeOtp,
            onVerify = viewModel::verifyEmailChangeOtp,
            onDismiss = {
                showEmailDialog = false
                viewModel.resetEmailChangeOtp()
            }
        )
    }

    // Navigate back on success
    LaunchedEffect(state.isSuccess) {
        if (state.isSuccess) {
            viewModel.clearEditSuccess()
            onProfileUpdated()
        }
    }

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(BgDark)
    ) {
        Column(modifier = Modifier.fillMaxSize()) {

            // ── Top Bar ──────────────────────────────────────────────────────
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .background(SurfaceDark)
                    .statusBarsPadding()
                    .padding(top = 8.dp, start = 8.dp, end = 20.dp, bottom = 14.dp)
            ) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    modifier = Modifier.fillMaxWidth()
                ) {
                    IconButton(onClick = onNavigateBack) {
                        Icon(
                            imageVector = Icons.Filled.ArrowBack,
                            contentDescription = "Back",
                            tint = TextPrimary
                        )
                    }
                    Spacer(Modifier.width(4.dp))
                    Text(
                        text = "Edit Profile",
                        color = TextPrimary,
                        fontSize = 18.sp,
                        fontWeight = FontWeight.Bold
                    )
                }
            }

            // ── Form ─────────────────────────────────────────────────────────
            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .navigationBarsPadding()
                    .verticalScroll(rememberScrollState())
                    .imePadding()
                    .padding(horizontal = 20.dp)
                    .padding(top = 28.dp, bottom = 40.dp),
                verticalArrangement = Arrangement.spacedBy(18.dp)
            ) {
                // Name field (read-only)
                EditField(
                    label = "Nama Lengkap",
                    value = state.name,
                    onValueChange = {},
                    placeholder = state.name,
                    leadingIcon = Icons.Outlined.Person,
                    readOnly = true,
                    keyboardOptions = KeyboardOptions(
                        capitalization = KeyboardCapitalization.Words
                    )
                )

                // Email field (read-only) — perubahan wajib lewat OTP ke alamat baru.
                EditField(
                    label = "Email",
                    value = state.email,
                    onValueChange = {},
                    placeholder = state.email,
                    leadingIcon = Icons.Outlined.Email,
                    readOnly = true,
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email)
                )

                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.End,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    TextButton(
                        onClick = {
                            viewModel.resetEmailChangeOtp()
                            showEmailDialog = true
                        }
                    ) {
                        Icon(
                            imageVector = Icons.Filled.Edit,
                            contentDescription = null,
                            modifier = Modifier.size(16.dp)
                        )
                        Spacer(Modifier.width(6.dp))
                        Text("Ubah alamat email", fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
                    }
                }

                // Phone field — nomor WhatsApp, dipakai klinik untuk konfirmasi
                // jadwal dan pengembalian dana.
                EditField(
                    label = "Nomor WhatsApp",
                    value = state.phone,
                    onValueChange = viewModel::onPhoneChange,
                    placeholder = "Contoh: 0812 3456 7890",
                    leadingIcon = Icons.Outlined.Phone,
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone)
                )
                Text(
                    text = "Pastikan nomor ini aktif di WhatsApp. Klinik memakainya untuk " +
                        "mengabari jadwal dan pengembalian dana.",
                    fontSize = 12.sp,
                    lineHeight = 17.sp,
                    color = TextSecDark,
                    modifier = Modifier.padding(start = 2.dp, bottom = 4.dp)
                )

                // Error message
                state.error?.let { err ->
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(10.dp))
                            .background(ErrorSoft)
                            .padding(12.dp)
                    ) {
                        Icon(
                            imageVector = Icons.Filled.ErrorOutline,
                            contentDescription = null,
                            tint = Error,
                            modifier = Modifier.size(16.dp)
                        )
                        Spacer(Modifier.width(8.dp))
                        Text(err, color = Error, fontSize = 13.sp)
                    }
                }

                Spacer(Modifier.height(4.dp))

                // Save button
                Button(
                    onClick = viewModel::updateProfile,
                    enabled = !state.isLoading,
                    shape = RoundedCornerShape(14.dp),
                    colors = ButtonDefaults.buttonColors(
                        containerColor = Primary,
                        contentColor = Color.White,
                        disabledContainerColor = BorderDark,
                        disabledContentColor = TextSecDark
                    ),
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(52.dp)
                ) {
                    if (state.isLoading) {
                        CircularProgressIndicator(
                            color = Color.White,
                            strokeWidth = 2.dp,
                            modifier = Modifier.size(20.dp)
                        )
                    } else {
                        Icon(
                            imageVector = Icons.Filled.Save,
                            contentDescription = null,
                            modifier = Modifier.size(18.dp)
                        )
                        Spacer(Modifier.width(8.dp))
                        Text("Simpan Perubahan", fontWeight = FontWeight.SemiBold, fontSize = 15.sp)
                    }
                }
            }
        }

        profileState.emailChangeMessage?.let { message ->
            Snackbar(
                modifier = Modifier
                    .align(Alignment.BottomCenter)
                    .padding(20.dp),
                containerColor = SuccessSoft,
                contentColor = SuccessDeep,
                dismissAction = {
                    IconButton(onClick = viewModel::clearEmailChangeMessage) {
                        Icon(Icons.Filled.Close, contentDescription = "Tutup", tint = SuccessDeep)
                    }
                }
            ) {
                Text(message)
            }
        }
    }
}

// ─── Email change dialog ──────────────────────────────────────────────────────
/**
 * Dua langkah: masukkan alamat baru → kirim kode → verifikasi. Alamat baru
 * hanya disimpan setelah kode terbukti diterima, jadi salah ketik tidak
 * mengubah akun. Kode dikirim ke alamat baru, bukan alamat lama.
 */
@Composable
private fun EmailChangeDialog(
    currentEmail: String,
    otp: OtpFlowState,
    onRequestCode: (String) -> Unit,
    onVerify: (String, String) -> Unit,
    onDismiss: () -> Unit
) {
    var newEmail by remember { mutableStateOf("") }
    var code by remember { mutableStateOf("") }
    var step by remember { mutableStateOf(1) }
    val busy = otp.isSending || otp.isVerifying
    val emailValid = android.util.Patterns.EMAIL_ADDRESS.matcher(newEmail.trim()).matches() &&
        !newEmail.trim().equals(currentEmail.trim(), ignoreCase = true)

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        containerColor = SurfaceDark,
        titleContentColor = TextPrimary,
        textContentColor = TextSecDark,
        title = {
            Text(
                if (step == 1) "Ubah Alamat Email" else "Verifikasi Email Baru",
                fontWeight = FontWeight.Bold
            )
        },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                if (step == 1) {
                    Text("Email saat ini", fontSize = 11.sp, color = TextSecDark)
                    Text(
                        currentEmail.ifBlank { "—" },
                        fontSize = 14.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = TextPrimary
                    )
                    OutlinedTextField(
                        value = newEmail,
                        onValueChange = { newEmail = it.trim() },
                        singleLine = true,
                        enabled = !busy,
                        label = { Text("Email baru") },
                        placeholder = { Text("nama@email.com") },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email),
                        modifier = Modifier.fillMaxWidth()
                    )
                    Text(
                        "Kami mengirim kode 6 digit ke alamat baru. Email baru aktif " +
                            "setelah kode diverifikasi.",
                        fontSize = 12.sp,
                        lineHeight = 18.sp,
                        color = TextSecDark
                    )
                    otp.error?.let { message ->
                        Text(message, color = Error, fontSize = 12.sp)
                    }
                } else {
                    Text(
                        "Masukkan 6 digit kode yang dikirim ke " +
                            "${otp.sentTo ?: newEmail}. Berlaku ${otp.expiresInMinutes} menit.",
                        fontSize = 13.sp,
                        lineHeight = 19.sp
                    )
                    OtpInput(
                        value = code,
                        onValueChange = { code = it },
                        enabled = !busy,
                        isError = otp.error != null
                    )
                    when {
                        otp.isSending -> Row(
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(16.dp),
                                strokeWidth = 2.dp,
                                color = Primary
                            )
                            Text("Mengirim kode...", fontSize = 13.sp)
                        }

                        !otp.mailSent -> Text(
                            stringResource(R.string.otp_mail_delayed_hint),
                            fontSize = 12.sp,
                            color = WarningText
                        )
                    }
                    otp.error?.let { message ->
                        Text(message, color = Error, fontSize = 12.sp)
                    }
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.End,
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Text("Tidak menerima kode?", fontSize = 12.sp, color = TextSecDark)
                        TextButton(
                            enabled = !busy,
                            onClick = {
                                code = ""
                                onRequestCode(newEmail.trim())
                            }
                        ) {
                            Text("Kirim Ulang", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
            }
        },
        confirmButton = {
            if (step == 1) {
                TextButton(
                    enabled = emailValid && !busy,
                    onClick = {
                        step = 2
                        code = ""
                        onRequestCode(newEmail.trim())
                    }
                ) {
                    Text("Kirim Kode", fontWeight = FontWeight.Bold)
                }
            } else {
                TextButton(
                    enabled = code.length == 6 && !busy,
                    onClick = { onVerify(newEmail.trim(), code) }
                ) {
                    if (otp.isVerifying) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(18.dp),
                            strokeWidth = 2.dp,
                            color = Primary
                        )
                    } else {
                        Text("Simpan Email", fontWeight = FontWeight.Bold)
                    }
                }
            }
        },
        dismissButton = {
            TextButton(
                enabled = !busy,
                onClick = {
                    if (step == 2) {
                        step = 1
                        code = ""
                    } else {
                        onDismiss()
                    }
                }
            ) {
                Text(if (step == 2) "Kembali" else "Batal", color = Primary)
            }
        }
    )
}

@Composable
private fun ProfileSectionCard(
    title: String,
    content: @Composable ColumnScope.() -> Unit
) {
    Column(modifier = Modifier.fillMaxWidth()) {
        Text(
            text = title.uppercase(),
            color = TextSecDark,
            fontSize = 11.sp,
            fontWeight = FontWeight.SemiBold,
            letterSpacing = 1.2.sp,
            modifier = Modifier.padding(start = 4.dp, bottom = 8.dp)
        )
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(24.dp))
                .background(SurfaceDark)
                .border(1.dp, BorderDark, RoundedCornerShape(24.dp))
        ) {
            content()
        }
    }
}

@Composable
private fun ProfileInfoRow(
    icon: ImageVector,
    label: String,
    value: String
) {
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 14.dp)
    ) {
        Box(
            modifier = Modifier
                .size(36.dp)
                .clip(RoundedCornerShape(14.dp))
                .background(Primary.copy(alpha = 0.10f)),
            contentAlignment = Alignment.Center
        ) {
            Icon(icon, contentDescription = null, tint = Primary, modifier = Modifier.size(18.dp))
        }
        Spacer(Modifier.width(12.dp))
        Column(modifier = Modifier.weight(1f)) {
            Text(label, color = TextSecDark, fontSize = 11.sp, fontWeight = FontWeight.Medium)
            Spacer(Modifier.height(2.dp))
            Text(value, color = TextPrimary, fontSize = 14.sp, fontWeight = FontWeight.Medium)
        }
    }
}

@Composable
private fun ProfileActionRow(
    icon: ImageVector,
    label: String,
    subtitle: String? = null,
    onClick: () -> Unit
) {
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier
            .fillMaxWidth()
            .clickable(onClick = onClick)
            .padding(horizontal = 16.dp, vertical = 14.dp)
    ) {
        Box(
            modifier = Modifier
                .size(36.dp)
                .clip(RoundedCornerShape(14.dp))
                .background(Primary.copy(alpha = 0.10f)),
            contentAlignment = Alignment.Center
        ) {
            Icon(icon, contentDescription = null, tint = Primary, modifier = Modifier.size(18.dp))
        }
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(label, color = TextPrimary, fontSize = 14.sp, fontWeight = FontWeight.Medium)
            subtitle?.takeIf { it.isNotBlank() }?.let {
                Text(it, color = TextSecDark, fontSize = 11.sp, maxLines = 1)
            }
        }
        Icon(
            imageVector = Icons.Filled.ChevronRight,
            contentDescription = null,
            tint = TextSecDark,
            modifier = Modifier.size(20.dp)
        )
    }
}

@Composable
private fun EditField(
    label: String,
    value: String,
    onValueChange: (String) -> Unit,
    placeholder: String,
    leadingIcon: ImageVector,
    keyboardOptions: KeyboardOptions = KeyboardOptions.Default,
    readOnly: Boolean = false
) {
    Column(modifier = Modifier.fillMaxWidth()) {
        Text(
            text = label,
            color = TextSecDark,
            fontSize = 12.sp,
            fontWeight = FontWeight.SemiBold,
            modifier = Modifier.padding(start = 2.dp, bottom = 6.dp)
        )
        OutlinedTextField(
            value = value,
            onValueChange = onValueChange,
            placeholder = { Text(placeholder, color = TextSecDark, fontSize = 14.sp) },
            leadingIcon = {
                Icon(leadingIcon, contentDescription = null, tint = TextSecDark, modifier = Modifier.size(18.dp))
            },
            keyboardOptions = keyboardOptions,
            readOnly = readOnly,
            enabled = !readOnly,
            singleLine = true,
            shape = RoundedCornerShape(14.dp),
            colors = OutlinedTextFieldDefaults.colors(
                focusedTextColor = TextPrimary,
                unfocusedTextColor = TextPrimary,
                focusedBorderColor = Primary,
                unfocusedBorderColor = BorderDark,
                cursorColor = Primary,
                focusedContainerColor = SurfaceDark,
                unfocusedContainerColor = SurfaceDark,
                disabledTextColor = if (readOnly) TextSecDark else TextPrimary,
                disabledBorderColor = BorderDark,
                disabledLeadingIconColor = TextSecDark
            ),
            modifier = Modifier.fillMaxWidth()
        )
    }
}

// ── Helper: file sementara untuk kamera (pola sama seperti form hewan) ─────
private fun createProfileImageFile(context: Context): Pair<Uri, File> {
    val timeStamp = SimpleDateFormat("yyyyMMdd_HHmmss", Locale.getDefault()).format(Date())
    val dir = File(context.getExternalFilesDir("Pictures"), "").also { it.mkdirs() }
    val file = File(dir, "PROFILE_${timeStamp}.jpg")
    val uri = FileProvider.getUriForFile(context, "${context.packageName}.fileprovider", file)
    return Pair(uri, file)
}

// ── Helper: salin URI galeri ke file cache (kompresi dilakukan terpisah) ───
private fun copyUriToFile(context: Context, uri: Uri): File? {
    return try {
        val timeStamp = SimpleDateFormat("yyyyMMdd_HHmmss", Locale.getDefault()).format(Date())
        val cacheFile = File(context.cacheDir, "profile_pick_${timeStamp}.jpg")
        context.contentResolver.openInputStream(uri)?.use { input ->
            FileOutputStream(cacheFile).use { output -> input.copyTo(output) }
        }
        cacheFile
    } catch (_: Exception) { null }
}

// ── Bottom sheet sumber foto (gaya sama seperti form hewan) ─────────────────
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun ProfilePhotoSheet(
    onCamera: () -> Unit,
    onGallery: () -> Unit,
    onDismiss: () -> Unit
) {
    ModalBottomSheet(
        onDismissRequest = onDismiss,
        containerColor = SurfaceDark
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 24.dp)
                .padding(bottom = 40.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Text(
                "Ganti Foto Profil",
                fontSize = 18.sp,
                fontWeight = FontWeight.Bold,
                color = TextPrimary,
                modifier = Modifier.padding(bottom = 4.dp)
            )
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .clip(RoundedCornerShape(14.dp))
                    .background(BgDark)
                    .clickable(onClick = onCamera)
                    .padding(16.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(16.dp)
            ) {
                Box(
                    modifier = Modifier
                        .size(44.dp)
                        .clip(CircleShape)
                        .background(Primary.copy(alpha = 0.15f)),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(Icons.Filled.CameraAlt, null, tint = Primary, modifier = Modifier.size(22.dp))
                }
                Column {
                    Text("Ambil Foto", fontWeight = FontWeight.SemiBold, color = TextPrimary, fontSize = 15.sp)
                    Text("Gunakan kamera", color = TextSecDark, fontSize = 12.sp)
                }
            }
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .clip(RoundedCornerShape(14.dp))
                    .background(BgDark)
                    .clickable(onClick = onGallery)
                    .padding(16.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(16.dp)
            ) {
                Box(
                    modifier = Modifier
                        .size(44.dp)
                        .clip(CircleShape)
                        .background(Primary.copy(alpha = 0.15f)),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(Icons.Filled.PhotoLibrary, null, tint = Primary, modifier = Modifier.size(22.dp))
                }
                Column {
                    Text("Pilih dari Galeri", fontWeight = FontWeight.SemiBold, color = TextPrimary, fontSize = 15.sp)
                    Text("Ambil dari foto Anda", color = TextSecDark, fontSize = 12.sp)
                }
            }
        }
    }
}


/** Ringkasan singkat tanpa menampilkan nomor rekening penuh. */
private fun refundAccountSummary(user: com.christopheraldoo.petheal.data.model.User?): String {
    val bank = user?.refundBankName?.takeIf { it.isNotBlank() }
    val number = user?.refundAccountNumber?.takeIf { it.isNotBlank() }
    if (bank == null || number == null) {
        return "Belum diatur · diperlukan untuk refund transfer"
    }
    val masked = if (number.length > 4) "•••• " + number.takeLast(4) else number
    return "$bank · $masked"
}

@Composable
private fun RefundAccountDialog(
    bankName: String,
    accountNumber: String,
    accountHolder: String,
    isSaving: Boolean,
    error: String?,
    message: String?,
    onDismiss: () -> Unit,
    onSave: (String, String, String) -> Unit
) {
    var bank by remember { mutableStateOf(bankName) }
    var number by remember { mutableStateOf(accountNumber) }
    var holder by remember { mutableStateOf(accountHolder) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = {
            Column(verticalArrangement = Arrangement.spacedBy(3.dp)) {
                Text("Rekening pengembalian dana", fontWeight = FontWeight.Bold, fontSize = 18.sp)
                Text(
                    "Dipakai klinik saat mengembalikan pembayaran melalui transfer bank.",
                    fontSize = 11.sp,
                    lineHeight = 16.sp,
                    color = TextSecDark
                )
            }
        },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                OutlinedTextField(
                    value = bank,
                    onValueChange = { bank = it.take(100) },
                    label = { Text("Nama bank") },
                    placeholder = { Text("mis. BCA / Mandiri") },
                    singleLine = true,
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = number,
                    onValueChange = { number = it.filter { ch -> ch.isDigit() }.take(50) },
                    label = { Text("Nomor rekening") },
                    singleLine = true,
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = holder,
                    onValueChange = { holder = it.take(150) },
                    label = { Text("Nama pemilik rekening") },
                    singleLine = true,
                    keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Words),
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.fillMaxWidth()
                )
                error?.let {
                    Text(it, fontSize = 11.sp, lineHeight = 15.sp, color = Error)
                }
                message?.let {
                    Text(it, fontSize = 11.sp, lineHeight = 15.sp, color = SuccessDeep)
                }
                Text(
                    "Pastikan nama pemilik rekening sama dengan nama pasien agar refund tidak tertahan.",
                    fontSize = 10.5.sp,
                    lineHeight = 15.sp,
                    color = TextSecDark
                )
            }
        },
        confirmButton = {
            Button(
                onClick = { onSave(bank, number, holder) },
                enabled = !isSaving,
                colors = ButtonDefaults.buttonColors(containerColor = Primary)
            ) {
                if (isSaving) {
                    CircularProgressIndicator(
                        modifier = Modifier.size(16.dp),
                        color = Color.White,
                        strokeWidth = 2.dp
                    )
                } else {
                    Text("Simpan", fontWeight = FontWeight.Bold)
                }
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss, enabled = !isSaving) {
                Text("Tutup", color = TextSecDark)
            }
        }
    )
}
