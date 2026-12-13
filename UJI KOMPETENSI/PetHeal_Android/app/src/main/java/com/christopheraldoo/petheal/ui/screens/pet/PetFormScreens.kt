package com.christopheraldoo.petheal.ui.screens.pet
import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.PrimaryDark
import com.christopheraldoo.petheal.ui.theme.PrimaryLight
import com.christopheraldoo.petheal.ui.theme.Surface
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.slideInVertically
import androidx.compose.foundation.background
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.focus.FocusDirection
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import androidx.hilt.navigation.compose.hiltViewModel
import coil.compose.AsyncImage
import coil.request.CachePolicy
import coil.request.ImageRequest
import com.christopheraldoo.petheal.data.model.Pet
import com.christopheraldoo.petheal.data.model.Vaccination
import com.christopheraldoo.petheal.data.model.WeightRecord
import com.christopheraldoo.petheal.ui.components.EmptyPetsState
import com.christopheraldoo.petheal.ui.components.EmptySearchState
import com.christopheraldoo.petheal.ui.components.OfflineCacheBanner
import com.christopheraldoo.petheal.ui.components.WeightPoint
import com.christopheraldoo.petheal.ui.components.WeightTrendChart
import android.widget.Toast
import com.christopheraldoo.petheal.util.MedicalRecordPdfResult
import com.christopheraldoo.petheal.util.buildPhotoUrl
import com.christopheraldoo.petheal.util.saveVaccinationCertificate
import com.christopheraldoo.petheal.util.compressImageFile
import com.christopheraldoo.petheal.util.parseDecimalInput
import com.christopheraldoo.petheal.util.formatDateSafe
import com.christopheraldoo.petheal.util.ThumbnailImage
import com.christopheraldoo.petheal.util.MediumImage
import java.io.File
import java.io.FileOutputStream
import java.text.SimpleDateFormat
import java.time.LocalDate
import java.time.temporal.ChronoUnit
import java.util.Calendar
import java.util.Date
import java.util.Locale
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import com.christopheraldoo.petheal.ui.theme.ErrorSoft
import com.christopheraldoo.petheal.ui.theme.ErrorStrong
import com.christopheraldoo.petheal.ui.theme.Info
import com.christopheraldoo.petheal.ui.theme.InfoSoft
import com.christopheraldoo.petheal.ui.theme.InfoStrong
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.SurfaceMuted
import com.christopheraldoo.petheal.ui.theme.SurfaceVariant
import com.christopheraldoo.petheal.ui.theme.Tertiary
import com.christopheraldoo.petheal.ui.theme.TextTertiary
import com.christopheraldoo.petheal.util.speciesLabelOf
import com.christopheraldoo.petheal.util.genderLabelOf
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import com.christopheraldoo.petheal.ui.components.Dimens
import com.christopheraldoo.petheal.ui.theme.Brand

// ══════════════════════════════════════════════════════════════════════════════
//  ADD PET SCREEN
// ══════════════════════════════════════════════════════════════════════════════
@Composable

fun AddPetScreen(
    onNavigateBack: () -> Unit,
    onPetAdded: () -> Unit,
    viewModel: PetsViewModel = hiltViewModel()
) {
    val state by viewModel.addEditState.collectAsStateLifecycleAware()
    // PHASE 7: confirm success explicitly instead of silently popping back.
    var showSuccessDialog by remember { mutableStateOf(false) }
    var formKey by remember { mutableStateOf(0) }
    LaunchedEffect(state.isSuccess) {
        if (state.isSuccess) showSuccessDialog = true
    }

    if (showSuccessDialog) {
        val petName = state.createdPetName.orEmpty()
        AlertDialog(
            onDismissRequest = { /* force an explicit choice */ },
            icon = {
                Box(
                    modifier = Modifier
                        .size(56.dp)
                        .clip(CircleShape)
                        .background(Brand.primary.copy(alpha = 0.12f)),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        imageVector = Icons.Filled.CheckCircle,
                        contentDescription = null,
                        tint = Brand.primary,
                        modifier = Modifier.size(30.dp)
                    )
                }
            },
            title = {
                Text(
                    "Hewan Berhasil Ditambahkan",
                    fontWeight = FontWeight.Bold,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.fillMaxWidth()
                )
            },
            text = {
                Text(
                    if (petName.isNotBlank()) {
                        "$petName sudah masuk ke daftar My Pets dan siap untuk dibuatkan janji konsultasi."
                    } else {
                        "Data hewan baru sudah masuk ke daftar My Pets."
                    },
                    fontSize = 14.sp,
                    lineHeight = 20.sp,
                    textAlign = TextAlign.Center,
                    color = Brand.textSecondary,
                    modifier = Modifier.fillMaxWidth()
                )
            },
            confirmButton = {
                Button(
                    onClick = {
                        showSuccessDialog = false
                        viewModel.clearAddEditState()
                        onPetAdded()
                    },
                    shape = RoundedCornerShape(12.dp),
                    colors = ButtonDefaults.buttonColors(
                        containerColor = Brand.primary,
                        contentColor = Background
                    )
                ) {
                    Text("Lihat Daftar", fontWeight = FontWeight.SemiBold)
                }
            },
            dismissButton = {
                TextButton(
                    onClick = {
                        showSuccessDialog = false
                        viewModel.clearAddEditState()
                        formKey++
                    }
                ) {
                    Text("Tambah Lagi", color = Brand.primary, fontWeight = FontWeight.SemiBold)
                }
            }
        )
    }

    key(formKey) {
        PetFormScreen(
            title = "Tambah Hewan Baru",
            submitLabel = "Simpan Profil Hewan",
            isLoading = state.isLoading,
            error = state.error,
            onNavigateBack = onNavigateBack,
            onSubmit = { name, species, breed, gender, dateOfBirth, age, weight, photoFile, _ ->
                viewModel.addPet(name, species, breed, gender, dateOfBirth, age, weight, photoFile)
            }
        )
    }
}

// ══════════════════════════════════════════════════════════════════════════════
//  EDIT PET SCREEN
// ══════════════════════════════════════════════════════════════════════════════
@Composable
fun EditPetScreen(
    petId: Int,
    onNavigateBack: () -> Unit,
    onPetUpdated: () -> Unit,
    viewModel: PetsViewModel = hiltViewModel()
) {
    val state       by viewModel.addEditState.collectAsStateLifecycleAware()
    val detailState by viewModel.detailState.collectAsStateLifecycleAware()
    val listState   by viewModel.uiState.collectAsStateLifecycleAware()

    // `forceRefresh = true`: layar ini harus SELALU memuat ulang data hewan yang
    // akan diedit. Sebelumnya pemanggilan biasa bisa dilewati guard di
    // `loadPetDetail()` (state sudah memuat hewan yang sama) sehingga form
    // dirender sebelum datanya ada dan tampak kosong seperti tambah hewan baru.
    LaunchedEffect(petId) { viewModel.loadPetDetail(petId, forceRefresh = true) }
    LaunchedEffect(state.isSuccess) { if (state.isSuccess) { viewModel.clearAddEditState(); onPetUpdated() } }

    // Sumber data form, berurutan dari yang paling murah:
    //  1. detail yang baru dimuat,
    //  2. daftar hewan yang sudah di-cache ViewModel (`init` layar ini memanggil
    //     `loadPets()`), supaya form tetap terisi walau detail gagal/lambat.
    val pet = resolveEditablePet(petId, detailState.pet, listState.pets)

    val isLoadingPet = shouldWaitForPet(pet, detailState.isLoading, listState.isLoading)
    val loadError    = detailState.error ?: listState.error

    when {
        // Data siap: `key(pet.id)` memastikan seluruh state form dibuat ulang tepat
        // sekali dari data hewan ini, bukan dari nilai default kosong.
        pet != null -> key(pet.id) {
            PetFormScreen(
                title = "Edit Hewan",
                submitLabel = "Simpan Perubahan",
                isLoading = state.isLoading,
                error = state.error,
                initialName        = pet.name ?: "",
                initialSpecies     = pet.species ?: "",
                initialBreed       = pet.breed ?: "",
                initialGender      = pet.gender?.let {
                    it.replaceFirstChar { c -> c.uppercaseChar() }
                } ?: "Male",
                initialDateOfBirth = pet.dateOfBirth ?: "",
                initialWeight      = pet.weight?.toString() ?: "",
                existingPhotoUrl   = pet.photo,
                onNavigateBack = onNavigateBack,
                onSubmit = { name, species, breed, gender, dateOfBirth, age, weight, photoFile, removePhoto ->
                    viewModel.editPet(petId, name, species, breed, gender, dateOfBirth, age, weight, photoFile, removePhoto)
                }
            )
        }

        // Belum ada data dan masih memuat: tampilkan progres, JANGAN form kosong.
        // Form kosong membuat pengguna merasa harus mengisi ulang hewan lama.
        isLoadingPet -> PetFormPlaceholder {
            CircularProgressIndicator(color = Brand.primary)
            Spacer(Modifier.height(16.dp))
            Text("Memuat data hewan…", fontSize = 14.sp, color = Brand.textSecondary)
        }

        // Gagal memuat dan tidak ada cache: beri tahu apa yang salah + bisa ulangi.
        // Sebelumnya kegagalan ini tidak terlihat sama sekali karena form hanya
        // membaca `detailState` tanpa menampilkan `error`-nya.
        else -> PetFormPlaceholder {
            Icon(Icons.Filled.Warning, null, tint = ErrorStrong, modifier = Modifier.size(32.dp))
            Spacer(Modifier.height(12.dp))
            Text("Data hewan gagal dimuat", fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = OnBackground)
            Spacer(Modifier.height(6.dp))
            Text(
                loadError ?: "Data hewan tidak ditemukan. Coba muat ulang.",
                fontSize = 13.sp,
                color = Brand.textSecondary,
                textAlign = TextAlign.Center
            )
            Spacer(Modifier.height(16.dp))
            Button(
                onClick = { viewModel.loadPetDetail(petId, forceRefresh = true) },
                shape = RoundedCornerShape(12.dp),
                colors = ButtonDefaults.buttonColors(
                    containerColor = Brand.primary,
                    contentColor = Color.White
                )
            ) { Text("Coba Lagi", fontWeight = FontWeight.SemiBold) }
        }
    }
}

/** Wadah layar penuh untuk status memuat/gagal di layar edit hewan. */
@Composable
private fun PetFormPlaceholder(content: @Composable ColumnScope.() -> Unit) {
    Box(modifier = Modifier.fillMaxSize().background(Brand.page)) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(32.dp),
            verticalArrangement = Arrangement.Center,
            horizontalAlignment = Alignment.CenterHorizontally,
            content = content
        )
    }
}

// ── Helper: create a temp file URI for the camera ────────────────────────────
private fun createImageUri(context: Context): Pair<Uri, File> {
    val timeStamp = SimpleDateFormat("yyyyMMdd_HHmmss", Locale.getDefault()).format(Date())
    val dir = File(context.getExternalFilesDir("Pictures"), "").also { it.mkdirs() }
    val file = File(dir, "PET_${timeStamp}.jpg")
    val uri = FileProvider.getUriForFile(context, "${context.packageName}.fileprovider", file)
    return Pair(uri, file)
}

// ── Helper: copy a gallery URI into a local cache file ───────────────────────
private fun uriToFile(context: Context, uri: Uri): File? {
    return try {
        val timeStamp = SimpleDateFormat("yyyyMMdd_HHmmss", Locale.getDefault()).format(Date())
        val cacheFile = File(context.cacheDir, "pet_pick_${timeStamp}.jpg")
        context.contentResolver.openInputStream(uri)?.use { input ->
            FileOutputStream(cacheFile).use { output -> input.copyTo(output) }
        }
        cacheFile
    } catch (e: Exception) { null }
}

// ── Shared Form Screen ────────────────────────────────────────────────────────
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun PetFormScreen(
    title: String,
    submitLabel: String,
    isLoading: Boolean,
    error: String?,
    initialName: String = "",
    initialSpecies: String = "",
    initialBreed: String = "",
    initialGender: String = "Male",
    initialDateOfBirth: String = "",
    initialWeight: String = "",
    existingPhotoUrl: String? = null,
    onNavigateBack: () -> Unit,
    onSubmit: (name: String, species: String, breed: String?, gender: String?,
               dateOfBirth: String?, age: Int?, weight: Double?, photoFile: File?,
               removePhoto: Boolean) -> Unit
) {    val context      = LocalContext.current
    val bgColor      = Brand.page
    val surfaceColor = Color.White
    val textPrimary  = OnBackground
    val textMuted    = Brand.textSecondary
    val borderColor  = Outline
    val focusManager = LocalFocusManager.current

    // Foto LAMA (remote) baru benar-benar dihapus setelah user menekan
    // Simpan. Membatalkan edit tidak mengubah apa pun di server.
    var removeExistingPhoto by remember { mutableStateOf(false) }
    var name          by remember(initialName)        { mutableStateOf(initialName) }
    var species       by remember(initialSpecies)     { mutableStateOf(initialSpecies) }
    // PHASE 7: "Other" reveals a free-text species field. If an existing
    // record already holds a custom value, restore it into that field.
    val speciesOptions = listOf("Dog", "Cat", "Bird", "Rabbit", "Other")
    var customSpecies by remember(initialSpecies) {
        mutableStateOf(
            if (initialSpecies.isNotBlank() && initialSpecies !in speciesOptions) initialSpecies else ""
        )
    }
    // Normalize legacy/custom values to the Other branch (edit flow).
    LaunchedEffect(initialSpecies) {
        if (initialSpecies.isNotBlank() && initialSpecies !in speciesOptions) {
            species = "Other"
        }
    }
    var breed         by remember(initialBreed)       { mutableStateOf(initialBreed) }
    var gender        by remember(initialGender)      { mutableStateOf(initialGender) }
    var dateOfBirth   by remember(initialDateOfBirth) { mutableStateOf(initialDateOfBirth) }
    var weight        by remember(initialWeight)      { mutableStateOf(initialWeight) }
    var expandSpecies by remember { mutableStateOf(false) }
    var showDatePicker by remember { mutableStateOf(false) }    // ── Photo state ───────────────────────────────────────────────────────
    var selectedPhotoUri  by remember { mutableStateOf<Uri?>(null) }
    var selectedPhotoFile by remember { mutableStateOf<File?>(null) }
    var showPhotoSheet    by remember { mutableStateOf(false) }

    // Temp URI/file for camera capture (created before launching camera)
    var cameraUri  by remember { mutableStateOf<Uri?>(null) }
    var cameraFile by remember { mutableStateOf<File?>(null) }

    // Pending launch action — executed AFTER ModalBottomSheet fully dismisses
    // so the camera Activity can open cleanly (no conflict with sheet animation)
    var pendingLaunch by remember { mutableStateOf<String?>(null) } // "camera" | "gallery"

    // ── Permission state ──────────────────────────────────────────────────
    var pendingAction by remember { mutableStateOf<String?>(null) } // "camera" or "gallery"

    // Kompresi + copy file itu I/O berat — wajib di background agar UI tidak
    // freeze/ANR (decode foto 12MP di main thread bisa bikin jank).
    val photoScope = rememberCoroutineScope()
    var isProcessingPhoto by remember { mutableStateOf(false) }

    /** Salin (galeri) / ambil (kamera) lalu kompres di background. */
    fun processPickedPhoto(rawFileProvider: () -> File?) {
        isProcessingPhoto = true
        photoScope.launch(Dispatchers.Default) {
            val result = try {
                val raw = rawFileProvider()
                if (raw != null) compressImageFile(context, raw) ?: raw else null
            } catch (_: Exception) { null }
            withContext(Dispatchers.Main) {
                selectedPhotoFile = result
                isProcessingPhoto = false
            }
        }
    }

    // ── Activity Result Launchers ─────────────────────────────────────────

    // Gallery picker
    val galleryLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.GetContent()
    ) { uri: Uri? ->
        if (uri != null) {
            selectedPhotoUri = uri
            // Kompres sebelum upload: file galeri bisa > 4MB (batas backend 4096KB).
            processPickedPhoto { uriToFile(context, uri) }
        }
    }

    // Camera capture
    val cameraLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.TakePicture()
    ) { success: Boolean ->
        if (success && cameraUri != null) {
            selectedPhotoUri = cameraUri
            // Foto kamera resolusi penuh (8-20MB) wajib dikompres agar
            // tidak ditolak backend ("must not be greater than 4096 kilobytes").
            val captured = cameraFile
            processPickedPhoto { captured }
        }
    }

    // Camera permission
    val cameraPermissionLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (granted) {
            val (uri, file) = createImageUri(context)
            cameraUri = uri; cameraFile = file
            cameraLauncher.launch(uri)
        }
        pendingAction = null
    }

    // Local functions for camera and gallery
    fun launchCamera() {
        if (ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA)
            == PackageManager.PERMISSION_GRANTED) {
            val (uri, file) = createImageUri(context)
            cameraUri = uri; cameraFile = file
            cameraLauncher.launch(uri)
        } else {
            cameraPermissionLauncher.launch(Manifest.permission.CAMERA)
        }
    }

    fun launchGallery() {
        // GetContent memakai pemilih dokumen sistem (Photo Picker / SAF) yang
        // TIDAK membutuhkan izin baca media. Permintaan READ_MEDIA_IMAGES
        // sebelumnya tidak perlu dan mengurangi kepercayaan pengguna.
        galleryLauncher.launch("image/*")
    }

    // Without this delay, the camera Activity launch conflicts with the
    // sheet's exit animation and silently fails on many devices.
    LaunchedEffect(showPhotoSheet) {
        if (!showPhotoSheet && pendingLaunch != null) {
            // One frame is enough for the sheet to fully detach
            kotlinx.coroutines.delay(150)
            when (pendingLaunch) {
                "camera"  -> launchCamera()
                "gallery" -> launchGallery()
            }
            pendingLaunch = null
        }
    }

    // ── Native DatePickerDialog ───────────────────────────────────────────
    if (showDatePicker) {
        val calendar = Calendar.getInstance()
        // Pre-fill picker with existing value if valid (YYYY-MM-DD)
        if (dateOfBirth.matches(Regex("\\d{4}-\\d{2}-\\d{2}"))) {
            runCatching {
                val parts = dateOfBirth.split("-")
                calendar.set(parts[0].toInt(), parts[1].toInt() - 1, parts[2].toInt())
            }
        }
        DisposableEffect(Unit) {
            val dialog = android.app.DatePickerDialog(
                context,
                { _, year, month, day ->
                    dateOfBirth = "%04d-%02d-%02d".format(year, month + 1, day)
                    showDatePicker = false
                },
                calendar.get(Calendar.YEAR),
                calendar.get(Calendar.MONTH),
                calendar.get(Calendar.DAY_OF_MONTH)
            ).apply {
                datePicker.maxDate = System.currentTimeMillis()
                setOnCancelListener { showDatePicker = false }
                setOnDismissListener { showDatePicker = false }
                show()
            }
            onDispose { dialog.dismiss() }
        }
    }

    // ── Photo source bottom sheet ─────────────────────────────────────────
    if (showPhotoSheet) {
        ModalBottomSheet(
            onDismissRequest = { showPhotoSheet = false },
            containerColor = surfaceColor,
            tonalElevation = 0.dp
        ) {
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 24.dp)
                    .padding(bottom = 40.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                Text(
                    "Pilih Foto",
                    fontSize = 18.sp,
                    fontWeight = FontWeight.Bold,
                    color = textPrimary,
                    modifier = Modifier.padding(bottom = 4.dp)
                )                // Camera option
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clip(RoundedCornerShape(14.dp))
                        .background(SurfaceMuted)
                        .clickable {
                            pendingLaunch = "camera"
                            showPhotoSheet = false   // LaunchedEffect fires launchCamera() after dismiss
                        }
                        .padding(16.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(16.dp)
                ) {
                    Box(
                        modifier = Modifier
                            .size(44.dp)
                            .clip(CircleShape)
                            .background(Brand.primary.copy(alpha = 0.15f)),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(Icons.Filled.CameraAlt, null, tint = Brand.primary, modifier = Modifier.size(22.dp))
                    }
                    Column {
                        Text("Ambil Foto", fontWeight = FontWeight.SemiBold, color = textPrimary, fontSize = 15.sp)
                        Text("Gunakan kamera", color = textMuted, fontSize = 12.sp)
                    }
                }                // Gallery option
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clip(RoundedCornerShape(14.dp))
                        .background(SurfaceMuted)
                        .clickable {
                            pendingLaunch = "gallery"
                            showPhotoSheet = false   // LaunchedEffect fires launchGallery() after dismiss
                        }
                        .padding(16.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(16.dp)
                ) {
                    Box(
                        modifier = Modifier
                            .size(44.dp)
                            .clip(CircleShape)
                            .background(Brand.primary.copy(alpha = 0.15f)),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(Icons.Filled.PhotoLibrary, null, tint = Brand.primary, modifier = Modifier.size(22.dp))
                    }
                    Column {
                        Text("Pilih dari Galeri", fontWeight = FontWeight.SemiBold, color = textPrimary, fontSize = 15.sp)
                        Text("Ambil dari foto Anda", color = textMuted, fontSize = 12.sp)
                    }
                }
                // Remove photo (if one is set)
                if (selectedPhotoUri != null || (buildPhotoUrl(existingPhotoUrl) != null && !removeExistingPhoto)) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(14.dp))
                            .background(ErrorStrong.copy(alpha = 0.08f))
                            .clickable {
                                showPhotoSheet = false
                                if (selectedPhotoUri != null) {
                                    // Foto lokal yang belum disimpan: cukup
                                    // batalkan pilihan.
                                    selectedPhotoUri = null
                                    selectedPhotoFile = null
                                } else {
                                    // Foto lama remote: tandai untuk dihapus
                                    // saat Simpan (server yang menghapus file).
                                    removeExistingPhoto = true
                                }
                            }
                            .padding(16.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(16.dp)
                    ) {
                        Box(
                            modifier = Modifier
                                .size(44.dp)
                                .clip(CircleShape)
                                .background(ErrorStrong.copy(alpha = 0.1f)),
                            contentAlignment = Alignment.Center
                        ) {
                            Icon(Icons.Filled.Delete, null, tint = ErrorStrong, modifier = Modifier.size(22.dp))
                        }
                        Text("Hapus Foto", fontWeight = FontWeight.SemiBold, color = ErrorStrong, fontSize = 15.sp)
                    }
                }
            }
        }
    }

    Box(modifier = Modifier.fillMaxSize().background(bgColor)) {
        Column(modifier = Modifier.fillMaxSize()) {

            // ── Top Navigation Bar ──────────────────────────────────────────
            Surface(
                color = surfaceColor.copy(alpha = 0.92f),
                shadowElevation = 0.dp,
                tonalElevation = 0.dp
            ) {
                Column(modifier = Modifier.fillMaxWidth()) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 8.dp)
                            .statusBarsPadding()
                            .padding(top = 8.dp, bottom = 12.dp),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Box(
                            modifier = Modifier
                                .size(40.dp)
                                .clip(CircleShape)
                                .background(Brand.primary.copy(alpha = 0.1f))
                                .clickable(onClick = onNavigateBack),
                            contentAlignment = Alignment.Center
                        ) {
                            Icon(Icons.Filled.ArrowBackIosNew, "Kembali", tint = Brand.primary, modifier = Modifier.size(18.dp))
                        }
                        Text(title, fontSize = 17.sp, fontWeight = FontWeight.Bold,
                            color = textPrimary, modifier = Modifier.weight(1f), textAlign = TextAlign.Center)
                        Box(modifier = Modifier.size(40.dp))
                    }
                    Divider(color = borderColor, thickness = 1.dp)
                }
            }

            // ── Scrollable Content ──────────────────────────────────────────
            Column(
                modifier = Modifier
                    .weight(1f)
                    .verticalScroll(rememberScrollState())
                    .padding(bottom = 100.dp)
            ) {
                // ── Photo Upload Area ─────────────────────────────────────
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 16.dp, vertical = 24.dp),
                    contentAlignment = Alignment.Center
                ) {
                    Box(
                        modifier = Modifier
                            .size(220.dp)
                            .clip(RoundedCornerShape(24.dp))
                            .background(SurfaceMuted)
                            .border(
                                width = if (selectedPhotoUri != null) 3.dp else 2.dp,
                                color = if (selectedPhotoUri != null) Brand.primary else Brand.primary.copy(alpha = 0.4f),
                                shape = RoundedCornerShape(24.dp)
                            )
                            .clickable { showPhotoSheet = true },
                        contentAlignment = Alignment.Center                    ) {
                        // Show: newly selected local URI > existing remote photo > nothing
                        val existingFullUrl =
                            if (removeExistingPhoto) null else buildPhotoUrl(existingPhotoUrl)
                        val hasPhoto = selectedPhotoUri != null || existingFullUrl != null
                        // Memilih foto baru membatalkan penanda hapus.
                        LaunchedEffect(selectedPhotoUri) {
                            if (selectedPhotoUri != null) removeExistingPhoto = false
                        }
                        var photoFailed by remember(selectedPhotoUri, existingFullUrl) { mutableStateOf(false) }

                        if (hasPhoto && !photoFailed) {
                            // If user picked a new photo, show local URI; otherwise show remote URL.
                            // Decode dibatasi 600px (preview hanya 220dp) agar tidak makan memori.
                            val imageModel: Any = selectedPhotoUri ?: existingFullUrl.orEmpty()
                            AsyncImage(
                                model = ImageRequest.Builder(context)
                                    .data(imageModel)
                                    .memoryCachePolicy(CachePolicy.ENABLED)
                                    .diskCachePolicy(CachePolicy.ENABLED)
                                    .size(600)
                                    .crossfade(200)
                                    .build(),
                                contentDescription = "Foto hewan",
                                modifier = Modifier
                                    .fillMaxSize()
                                    .clip(RoundedCornerShape(24.dp)),
                                contentScale = ContentScale.Crop,
                                onError = { photoFailed = true }
                            )
                            // Edit overlay badge
                            Box(
                                modifier = Modifier
                                    .align(Alignment.BottomEnd)
                                    .padding(10.dp)
                                    .size(36.dp)
                                    .clip(CircleShape)
                                    .background(Brand.primaryDeep),
                                contentAlignment = Alignment.Center
                            ) {
                                Icon(Icons.Filled.Edit, null, tint = Background, modifier = Modifier.size(18.dp))
                            }
                        } else {
                            Column(
                                horizontalAlignment = Alignment.CenterHorizontally,
                                verticalArrangement = Arrangement.spacedBy(12.dp)
                            ) {
                                Box(
                                    modifier = Modifier
                                        .size(64.dp)
                                        .clip(CircleShape)
                                        .background(Brand.primary.copy(alpha = 0.2f)),
                                    contentAlignment = Alignment.Center
                                ) {
                                    Icon(Icons.Filled.CameraAlt, null, tint = Brand.primary, modifier = Modifier.size(32.dp))
                                }
                                Text("Unggah Foto Hewan", fontSize = 13.sp,
                                    fontWeight = FontWeight.SemiBold, color = textMuted)
                                Text("Kamera atau Galeri", fontSize = 11.sp, color = textMuted.copy(alpha = 0.7f))
                            }
                        }
                        // Overlay saat foto sedang diproses di background.
                        if (isProcessingPhoto) {
                            Box(
                                modifier = Modifier
                                    .fillMaxSize()
                                    .clip(RoundedCornerShape(24.dp))
                                    .background(Color.Black.copy(alpha = 0.35f)),
                                contentAlignment = Alignment.Center
                            ) {
                                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                                    CircularProgressIndicator(
                                        color = Color.White,
                                        strokeWidth = 3.dp,
                                        modifier = Modifier.size(36.dp)
                                    )
                                    Spacer(Modifier.height(8.dp))
                                    Text(
                                        "Memproses foto...",
                                        color = Color.White,
                                        fontSize = 12.sp,
                                        fontWeight = FontWeight.Medium
                                    )
                                }
                            }
                        }
                    }
                }

                // Peringatan dini bila file masih melebihi batas backend (4096KB)
                // — kompresi otomatis di atas seharusnya sudah mencegahnya.
                val photoSizeKB = remember(selectedPhotoFile) {
                    selectedPhotoFile?.takeIf { it.exists() }?.length()?.div(1024) ?: 0L
                }
                if (photoSizeKB > 4096) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 24.dp)
                            .clip(RoundedCornerShape(12.dp))
                            .background(ErrorStrong.copy(alpha = 0.1f))
                            .padding(12.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        Icon(Icons.Filled.Warning, null, tint = ErrorStrong, modifier = Modifier.size(18.dp))
                        Text(
                            "Ukuran foto terlalu besar (${photoSizeKB / 1024}MB). Pilih foto lain atau ulangi pengambilan gambar.",
                            color = ErrorStrong, fontSize = 13.sp
                        )
                    }
                }

                // ── Form Fields ───────────────────────────────────────────
                Column(
                    modifier = Modifier.padding(horizontal = 24.dp),
                    verticalArrangement = Arrangement.spacedBy(20.dp)
                ) {
                    // Error
                    if (error != null) {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .clip(RoundedCornerShape(12.dp))
                                .background(ErrorStrong.copy(alpha = 0.1f))
                                .padding(12.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Icon(Icons.Filled.Warning, null, tint = ErrorStrong, modifier = Modifier.size(18.dp))
                            Text(error, color = ErrorStrong, fontSize = 13.sp)
                        }
                    }

                    // Pet Name
                    FormSection(label = "NAMA HEWAN") {
                        PetTextField(value = name, onValueChange = { name = it },
                            placeholder = "Contoh: Buddy",
                            surfaceColor = surfaceColor, textPrimary = textPrimary,
                            textMuted = textMuted, borderColor = borderColor, imeAction = ImeAction.Next)
                    }

                    // Species & Gender Row
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                        // Species Dropdown
                        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Text("JENIS", fontSize = 11.sp, fontWeight = FontWeight.Bold,
                                color = textMuted, letterSpacing = 0.8.sp)
                            Box {
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .clip(RoundedCornerShape(12.dp))
                                        .border(1.dp, borderColor, RoundedCornerShape(12.dp))
                                        .background(surfaceColor)
                                        .clickable { expandSpecies = true }
                                        .padding(horizontal = 16.dp, vertical = 14.dp),
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    // PHASE 7: show the typed value once Other is specified.
                                    // Nilai tersimpan tetap kanonik ("Dog", "Cat", …)
                                    // agar ikon & data lama tidak berubah; yang
                                    // diterjemahkan hanya yang dilihat pengguna.
                                    val speciesLabel = when {
                                        species == "Other" && customSpecies.isNotBlank() -> customSpecies
                                        species == "Other" -> "Lainnya…"
                                        species.isBlank() -> "Pilih jenis"
                                        else -> speciesLabelOf(species)
                                    }
                                    Text(speciesLabel, fontSize = 14.sp,
                                        color = if (species.isBlank()) textMuted else textPrimary,
                                        maxLines = 1, overflow = TextOverflow.Ellipsis)
                                    Icon(Icons.Filled.ExpandMore, null, tint = textMuted, modifier = Modifier.size(20.dp))
                                }
                                DropdownMenu(expanded = expandSpecies,
                                    onDismissRequest = { expandSpecies = false },
                                    modifier = Modifier.background(surfaceColor)) {
                                    speciesOptions.forEach { option ->
                                        DropdownMenuItem(
                                            text = { Text(speciesLabelOf(option), color = textPrimary, fontSize = 14.sp) },
                                            onClick = { species = option; expandSpecies = false }
                                        )
                                    }
                                }
                            }
                            // PHASE 7: free-text species for "Other" (e.g. Hamster,
                            // Iguana). Sent as-is; backend accepts any string ≤100.
                            AnimatedVisibility(
                                visible = species == "Other",
                                enter = fadeIn(animationSpec = tween(200)) +
                                    slideInVertically(animationSpec = tween(200)) { it / 3 },
                            ) {
                                PetTextField(
                                    value = customSpecies,
                                    onValueChange = { customSpecies = it.take(100) },
                                    placeholder = "Tulis jenis hewan…",
                                    surfaceColor = surfaceColor,
                                    textPrimary = textPrimary,
                                    textMuted = textMuted,
                                    borderColor = borderColor,
                                    imeAction = ImeAction.Next
                                )
                            }
                        }

                        // Gender Toggle
                        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Text("KELAMIN", fontSize = 11.sp, fontWeight = FontWeight.Bold,
                                color = textMuted, letterSpacing = 0.8.sp)
                            Row(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .clip(RoundedCornerShape(12.dp))
                                    .border(1.dp, borderColor, RoundedCornerShape(12.dp))
                                    .background(surfaceColor)
                                    .padding(4.dp),
                                horizontalArrangement = Arrangement.spacedBy(4.dp)
                            ) {
                                listOf("Male" to "Jantan", "Female" to "Betina").forEach { (g, gLabel) ->
                                    val isSelected = gender == g
                                    Box(
                                        modifier = Modifier
                                            .weight(1f)
                                            .clip(RoundedCornerShape(8.dp))
                                            .background(if (isSelected) Brand.primary else Color.Transparent)
                                            .clickable { gender = g }
                                            .padding(vertical = 8.dp),
                                        contentAlignment = Alignment.Center
                                    ) {
                                        Text(gLabel, fontSize = 12.sp, fontWeight = FontWeight.Bold,
                                            color = if (isSelected) Background else textMuted)
                                    }
                                }
                            }
                        }
                    }

                    // Breed
                    FormSection(label = "RAS") {
                        PetTextField(value = breed, onValueChange = { breed = it },
                            placeholder = "Contoh: Golden Retriever",
                            surfaceColor = surfaceColor, textPrimary = textPrimary,
                            textMuted = textMuted, borderColor = borderColor, imeAction = ImeAction.Next)
                    }

                    // Weight
                    FormSection(label = "BERAT (KG)") {
                        PetTextField(
                            value = weight,
                            onValueChange = { weight = it },
                            placeholder = "Contoh: 5,8",
                            surfaceColor = surfaceColor,
                            textPrimary = textPrimary,
                            textMuted = textMuted,
                            borderColor = borderColor,
                            keyboardType = KeyboardType.Decimal,
                            imeAction = ImeAction.Next
                        )
                        if (weight.isNotBlank() && parseDecimalInput(weight) == null) {
                            Text(
                                "Format berat tidak valid. Gunakan angka, contoh: 5,8",
                                fontSize = 12.sp,
                                color = ErrorStrong
                            )
                        }
                    }

                    // Date of Birth — tappable calendar picker
                    FormSection(label = "TANGGAL LAHIR") {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .clip(RoundedCornerShape(12.dp))
                                .border(1.dp, borderColor, RoundedCornerShape(12.dp))
                                .background(surfaceColor)
                                .clickable { showDatePicker = true }
                                .padding(horizontal = 16.dp, vertical = 15.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.SpaceBetween
                        ) {
                            Text(
                                text = if (dateOfBirth.isBlank()) "Pilih tanggal lahir"
                                       else {
                                           // Pretty-print: "15 Jan 2022"
                                           runCatching {
                                               val parts = dateOfBirth.split("-")
                                               val months = listOf("","Jan","Feb","Mar","Apr","Mei","Jun",
                                                   "Jul","Agu","Sep","Okt","Nov","Des")
                                               "${parts[2].toInt()} ${months[parts[1].toInt()]} ${parts[0]}"
                                           }.getOrDefault(dateOfBirth)
                                       },
                                fontSize = 14.sp,
                                color = if (dateOfBirth.isBlank()) textMuted else textPrimary
                            )
                            Icon(
                                Icons.Filled.CalendarMonth,
                                contentDescription = "Pilih tanggal",
                                tint = Brand.primary,
                                modifier = Modifier.size(20.dp)
                            )
                        }
                    }

                    // Info box
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(16.dp))
                            .background(Brand.primary.copy(alpha = 0.05f))
                            .border(1.dp, Brand.primary.copy(alpha = 0.2f), RoundedCornerShape(16.dp))
                            .padding(16.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(12.dp)
                    ) {
                        Icon(Icons.Filled.Info, null, tint = Brand.primary, modifier = Modifier.size(20.dp))
                        Text("Data yang akurat membuat rekomendasi kesehatan untuk hewan Anda lebih tepat.",
                            fontSize = 12.sp, color = textMuted, lineHeight = 18.sp, modifier = Modifier.weight(1f))
                    }
                }
            }
        }

        // ── Fixed Bottom Action Bar ─────────────────────────────────────────
        Box(
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .fillMaxWidth()
                .background(bgColor.copy(alpha = 0.95f))
                .border(width = 1.dp, color = borderColor, shape = RoundedCornerShape(topStart = 0.dp, topEnd = 0.dp))
                .navigationBarsPadding()
                .imePadding()
                .padding(horizontal = 24.dp, vertical = 20.dp)
        ) {
            // PHASE 7: "Other" submits the typed value; blank custom blocks.
            val effectiveSpecies =
                if (species == "Other") customSpecies.trim() else species.trim()
            val isSpeciesValid = effectiveSpecies.isNotBlank()
            // Parsing terpusat: "5,8" dan "5.8" sama-sama valid. Nilai yang
            // tidak bisa dibaca TIDAK dikirim diam-diam sebagai null — tombol
            // dikunci sampai input benar, supaya berat lama tidak terhapus
            // tanpa sengaja.
            val parsedWeight = parseDecimalInput(weight)
            val isWeightValid = weight.isBlank() || parsedWeight != null
            val isPhotoTooLarge = (selectedPhotoFile?.takeIf { it.exists() }?.length() ?: 0L) > 4096L * 1024L
            Button(
                onClick = {
                    if (isPhotoTooLarge || isProcessingPhoto) return@Button
                    focusManager.clearFocus()
                    onSubmit(
                        name.trim(),
                        effectiveSpecies,
                        breed.trim().ifBlank { null },
                        gender.lowercase(),
                        dateOfBirth.trim().ifBlank { null },
                        null, // age
                        parsedWeight,
                        selectedPhotoFile,
                        removeExistingPhoto && selectedPhotoFile == null
                    )
                },
                modifier = Modifier.fillMaxWidth().height(56.dp),
                shape = RoundedCornerShape(16.dp),
                enabled = !isLoading && name.isNotBlank() && isSpeciesValid && isWeightValid && !isPhotoTooLarge && !isProcessingPhoto,
                colors = ButtonDefaults.buttonColors(
                    containerColor = Brand.primary,
                    contentColor = Background,
                    disabledContainerColor = Brand.primary.copy(alpha = 0.4f),
                    disabledContentColor = Background.copy(alpha = 0.5f)
                ),
                elevation = ButtonDefaults.buttonElevation(defaultElevation = 4.dp)
            ) {
                if (isLoading) {
                    CircularProgressIndicator(modifier = Modifier.size(22.dp),
                        color = Background, strokeWidth = 2.5.dp)
                } else {
                    Icon(Icons.Filled.Pets, null, modifier = Modifier.size(20.dp))
                    Spacer(Modifier.width(8.dp))
                    Text(submitLabel, fontSize = 16.sp, fontWeight = FontWeight.Bold)
                }
            }
        }
    }
}

@Composable
private fun FormSection(
    label: String,
    content: @Composable () -> Unit
) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Text(
            label,
            fontSize = 11.sp,
            fontWeight = FontWeight.Bold,
            color = Brand.textSecondary,
            letterSpacing = 0.8.sp
        )
        content()
    }
}

@Composable
private fun PetTextField(
    value: String,
    onValueChange: (String) -> Unit,
    placeholder: String,
    surfaceColor: Color,
    textPrimary: Color,
    textMuted: Color,
    borderColor: Color,
    keyboardType: KeyboardType = KeyboardType.Text,
    imeAction: ImeAction = ImeAction.Next,
    onImeAction: (() -> Unit)? = null,
    trailingIcon: (@Composable () -> Unit)? = null
) {
    val focusManager = LocalFocusManager.current
    OutlinedTextField(
        value = value,
        onValueChange = onValueChange,
        placeholder = { Text(placeholder, color = textMuted, fontSize = 14.sp) },
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(12.dp),
        singleLine = true,
        trailingIcon = trailingIcon,
        keyboardOptions = KeyboardOptions(
            keyboardType = keyboardType,
            imeAction = imeAction,
            capitalization = if (keyboardType == KeyboardType.Text) KeyboardCapitalization.Words else KeyboardCapitalization.None
        ),
        keyboardActions = KeyboardActions(
            onNext = { onImeAction?.invoke() ?: focusManager.moveFocus(FocusDirection.Down) },
            onDone = { onImeAction?.invoke() ?: focusManager.clearFocus() }
        ),
        colors = OutlinedTextFieldDefaults.colors(
            focusedBorderColor   = Brand.primary,
            unfocusedBorderColor = borderColor,
            focusedContainerColor   = surfaceColor,
            unfocusedContainerColor = surfaceColor,
            focusedTextColor   = textPrimary,
            unfocusedTextColor = textPrimary,
            cursorColor = Brand.primary        )
    )
}

// PHASE 9: bottom navigation terpusat di
// ui.components.PetHealFloatingBottomNav (5 tab Indonesia, floating).
