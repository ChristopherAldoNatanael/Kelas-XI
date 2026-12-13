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
//  PET DETAIL SCREEN - Updated UI
// ══════════════════════════════════════════════════════════════════════════════
@Composable

fun PetDetailScreen(
    petId: Int,
    onNavigateBack: () -> Unit,
    onNavigateToEdit: () -> Unit,
    onNavigateToMedicalRecords: () -> Unit,
    onManageCaregivers: (() -> Unit)? = null,
    viewModel: PetsViewModel = hiltViewModel()
) {
    val state by viewModel.detailState.collectAsStateLifecycleAware()
    val context = LocalContext.current

    LaunchedEffect(state.certificateBytes) {
        val bytes = state.certificateBytes ?: return@LaunchedEffect
        when (val result = saveVaccinationCertificate(context, bytes, petId, state.pet?.name)) {
            is MedicalRecordPdfResult.Saved -> Toast.makeText(
                context,
                if (result.notificationShown) {
                    "Sertifikat tersimpan. Ketuk notifikasi untuk membuka atau membagikan."
                } else {
                    "Sertifikat tersimpan di Downloads/PetHeal: ${result.displayName}"
                },
                Toast.LENGTH_LONG
            ).show()
            MedicalRecordPdfResult.Opened -> Unit
            MedicalRecordPdfResult.Failed -> Toast.makeText(
                context,
                "Sertifikat gagal disimpan. Coba lagi.",
                Toast.LENGTH_LONG
            ).show()
        }
        viewModel.consumeVaccinationCertificate()
    }

    // Pengasuh hanya boleh melihat profil dan panduan perawatan. Semua aksi
    // yang mengubah data atau membuka rekam medis penuh adalah hak pemilik.
    val isCaregiver = state.pet?.isCaregiver == true
    val bgColor      = Brand.page
    val surfaceColor = Brand.card
    val textPrimary  = OnBackground
    val textMuted    = Brand.textSecondary

    // Selalu ambil ulang dari server saat layar ini dibuka kembali: setelah
    // edit/simpan, kembali ke sini harus menampilkan data terbaru — bukan state
    // lama yang dilewatkan guard `loadPetDetail()`. Data yang masih di memori
    // tetap tampil selama refresh berjalan (tanpa kedip).
    LaunchedEffect(petId) { viewModel.loadPetDetail(petId, forceRefresh = true) }
    LaunchedEffect(state.isDeleted) { if (state.isDeleted) onNavigateBack() }

    var showDeleteDialog by remember { mutableStateOf(false) }
    var showWeightDialog by remember { mutableStateOf(false) }
    var showVaccinationDialog by remember { mutableStateOf(false) }

    if (showWeightDialog) {
        AddWeightDialog(
            isLoading = state.isHealthActionLoading,
            onDismiss = { showWeightDialog = false },
            onSubmit = { weight, notes ->
                viewModel.addWeightRecord(petId, weight, notes)
                showWeightDialog = false
            }
        )
    }

    if (showVaccinationDialog) {
        AddVaccinationDialog(
            isLoading = state.isHealthActionLoading,
            onDismiss = { showVaccinationDialog = false },
            onSubmit = { name, date, nextDue, vet, notes ->
                viewModel.addVaccination(petId, name, date, nextDue, vet, notes)
                showVaccinationDialog = false
            }
        )
    }

    if (showDeleteDialog) {
        AlertDialog(
            onDismissRequest = { showDeleteDialog = false },
            title = { Text("Hapus Hewan", fontWeight = FontWeight.Bold) },
            text = { Text("Yakin ingin menghapus ${state.pet?.name}? Tindakan ini tidak dapat dibatalkan.") },
            confirmButton = {
                TextButton(onClick = { viewModel.deletePet(petId); showDeleteDialog = false },
                    colors = ButtonDefaults.textButtonColors(contentColor = ErrorStrong)
                ) { Text("Hapus", fontWeight = FontWeight.Bold) }
            },
            dismissButton = {
                TextButton(onClick = { showDeleteDialog = false }) { Text("Batal") }
            },
            containerColor = surfaceColor
        )
    }

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(bgColor)
    ) {
        if (state.isLoading) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(color = Brand.primary)
            }
        } else {
            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .navigationBarsPadding()
                    .verticalScroll(rememberScrollState())
                    .padding(bottom = 24.dp)
            ) {
                val pet = state.pet

                // ── Hero (warna brand solid) ─────────────────────────────────
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clip(RoundedCornerShape(bottomStart = 28.dp, bottomEnd = 28.dp))
                        .background(Brand.primaryDeep)
                ) {

                    Column(
                        modifier = Modifier
                            .fillMaxWidth()
                            .statusBarsPadding()
                            .padding(start = 20.dp, end = 20.dp, top = 10.dp, bottom = 20.dp),
                        horizontalAlignment = Alignment.CenterHorizontally
                    ) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            PetHeroIconButton(
                                onClick = onNavigateBack,
                                icon = Icons.Filled.ArrowBack,
                                description = "Kembali"
                            )
                            Text(
                                text = "Profil Hewan",
                                modifier = Modifier.weight(1f),
                                textAlign = TextAlign.Center,
                                fontSize = 16.sp,
                                fontWeight = FontWeight.Bold,
                                color = Color.White
                            )
                            if (!isCaregiver) {
                                PetHeroIconButton(
                                    onClick = onNavigateToEdit,
                                    icon = Icons.Filled.Edit,
                                    description = "Ubah hewan"
                                )
                            } else {
                                Spacer(Modifier.size(48.dp))
                            }
                        }

                        Spacer(Modifier.height(18.dp))

                        Box(contentAlignment = Alignment.BottomEnd) {
                            Box(
                                modifier = Modifier
                                    .size(104.dp)
                                    .clip(CircleShape)
                                    .background(Brand.primarySoft)
                                    .border(3.dp, Color.White.copy(alpha = 0.5f), CircleShape)
                            ) {
                                val photoUrl = buildPhotoUrl(pet?.photo)
                                if (photoUrl != null) {
                                    // MediumImage memperkecil gambar sebelum decode.
                                    MediumImage(
                                        model = photoUrl,
                                        contentDescription = pet?.name,
                                        modifier = Modifier.fillMaxSize()
                                    )
                                } else {
                                    Icon(
                                        Icons.Filled.Pets, null,
                                        tint = Brand.primaryDeep,
                                        modifier = Modifier
                                            .size(44.dp)
                                            .align(Alignment.Center)
                                    )
                                }
                            }
                            // Badge hanya bila ada rekam medis nyata — aplikasi
                            // tidak mengklaim "sehat" dari ketiadaan data.
                            if (state.medicalRecords.isNotEmpty()) {
                                Box(
                                    modifier = Modifier
                                        .size(28.dp)
                                        .clip(CircleShape)
                                        .background(Color.White),
                                    contentAlignment = Alignment.Center
                                ) {
                                    Icon(
                                        Icons.Filled.Check,
                                        contentDescription = "Pemeriksaan terakhir tercatat",
                                        tint = Brand.primaryDeep,
                                        modifier = Modifier.size(17.dp)
                                    )
                                }
                            }
                        }

                        Spacer(Modifier.height(12.dp))

                        Text(
                            text = pet?.name ?: "–",
                            fontSize = 24.sp,
                            fontWeight = FontWeight.ExtraBold,
                            color = Color.White,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )

                        val metaText = listOfNotNull(
                            speciesLabelOf(pet?.species).takeIf { it.isNotBlank() },
                            genderLabelOf(pet?.gender).takeIf { it.isNotBlank() },
                            pet?.age?.let { "$it tahun" }
                        ).joinToString(" · ")
                        if (metaText.isNotBlank()) {
                            Spacer(Modifier.height(4.dp))
                            Text(
                                text = metaText,
                                fontSize = 12.5.sp,
                                color = Color.White.copy(alpha = 0.86f),
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                        }

                        Spacer(Modifier.height(14.dp))

                        val hasVisitRecord = state.medicalRecords.isNotEmpty()
                        Row(
                            modifier = Modifier
                                .clip(RoundedCornerShape(999.dp))
                                .background(Color.White.copy(alpha = 0.18f))
                                .padding(horizontal = 12.dp, vertical = 6.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(6.dp)
                        ) {
                            Box(
                                modifier = Modifier
                                    .size(7.dp)
                                    .clip(CircleShape)
                                    .background(Color.White.copy(alpha = if (hasVisitRecord) 0.95f else 0.55f))
                            )
                            Text(
                                text = if (hasVisitRecord) {
                                    "Pemeriksaan terakhir tercatat"
                                } else {
                                    "Status belum tersedia"
                                },
                                fontSize = 11.5.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = Color.White.copy(alpha = 0.92f)
                            )
                        }
                    }
                }

                Spacer(Modifier.height(16.dp))

                // ── Action Buttons ────────────────────────────────────────────
                if (!isCaregiver) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 20.dp),
                        horizontalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        Button(
                            onClick = onNavigateToEdit,
                            modifier = Modifier
                                .weight(1f)
                                .height(48.dp),
                            shape = RoundedCornerShape(14.dp),
                            colors = ButtonDefaults.buttonColors(
                                containerColor = Brand.primary,
                                contentColor = Color.White
                            )
                        ) {
                            Icon(Icons.Filled.Edit, null, modifier = Modifier.size(17.dp))
                            Spacer(Modifier.width(7.dp))
                            Text("Ubah Profil", fontWeight = FontWeight.Bold, fontSize = 13.sp)
                        }

                        OutlinedButton(
                            onClick = onNavigateToMedicalRecords,
                            modifier = Modifier
                                .weight(1f)
                                .height(48.dp),
                            shape = RoundedCornerShape(14.dp),
                            border = BorderStroke(1.dp, Outline),
                            colors = ButtonDefaults.outlinedButtonColors(contentColor = OnBackground)
                        ) {
                            Icon(Icons.Filled.History, null, modifier = Modifier.size(17.dp))
                            Spacer(Modifier.width(7.dp))
                            Text("Riwayat", fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
                        }
                    }

                    if (onManageCaregivers != null) {
                        Spacer(Modifier.height(10.dp))
                        OutlinedButton(
                            onClick = onManageCaregivers,
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(horizontal = 20.dp)
                                .height(46.dp),
                            shape = RoundedCornerShape(14.dp),
                            border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.35f)),
                            colors = ButtonDefaults.outlinedButtonColors(contentColor = Brand.primaryDeep)
                        ) {
                            Icon(Icons.Filled.FamilyRestroom, null, modifier = Modifier.size(17.dp))
                            Spacer(Modifier.width(7.dp))
                            Text("Akses Keluarga", fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
                        }
                    }
                } else {
                    Surface(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 20.dp),
                        shape = RoundedCornerShape(16.dp),
                        color = Brand.primaryWash
                    ) {
                        Row(
                            modifier = Modifier.padding(14.dp),
                            horizontalArrangement = Arrangement.spacedBy(9.dp)
                        ) {
                            Icon(
                                Icons.Filled.FamilyRestroom,
                                contentDescription = null,
                                tint = Brand.primaryDeep,
                                modifier = Modifier.size(19.dp)
                            )
                            Text(
                                "Anda terdaftar sebagai pengasuh. Profil hewan dan panduan perawatan bisa dilihat; rekam medis penuh dan data pembayaran hanya untuk pemilik.",
                                fontSize = 11.sp,
                                lineHeight = 16.sp,
                                color = OnBackground.copy(alpha = 0.8f)
                            )
                        }
                    }
                }

                state.careSummary?.let { summary ->
                    Spacer(Modifier.height(14.dp))
                    CarePlanCard(
                        summary = summary,
                        modifier = Modifier.padding(horizontal = 20.dp)
                    )
                }

                Spacer(Modifier.height(18.dp))

                // ── Quick Stats Cards ───────────────────────────────────────────
                // Hanya tanggal rekam medis yang NYATA. updated-at profil
                // hewan bukan aktivitas klinis — mengedit profil tidak boleh
                // terbaca sebagai kunjungan.
                val lastVisitLabel = remember(state.medicalRecords) {
                    val latest = state.medicalRecords.firstOrNull()?.createdAt
                    if (latest.isNullOrBlank()) "Belum ada" else latest.take(10)
                }
                val vaccinationCount = state.vaccinations.size
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 20.dp),
                    horizontalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    // Weight Card
                    StatCard(
                        label = "Berat",
                        value = pet?.weight?.let { "${it} kg" } ?: "–",
                        icon = Icons.Filled.FitnessCenter,
                        modifier = Modifier.weight(1f),
                        surfaceColor = surfaceColor,
                        textPrimary = textPrimary,
                        textMuted = textMuted
                    )
                    // Vaccination count
                    StatCard(
                        label = "Vaksin",
                        value = vaccinationCount.toString(),
                        icon = Icons.Filled.Vaccines,
                        modifier = Modifier.weight(1f),
                        surfaceColor = surfaceColor,
                        textPrimary = textPrimary,
                        textMuted = textMuted
                    )
                    // Last Visit Card
                    StatCard(
                        label = "Kunjungan",
                        value = lastVisitLabel,
                        icon = Icons.Filled.CalendarMonth,
                        modifier = Modifier.weight(1f),
                        surfaceColor = surfaceColor,
                        textPrimary = textPrimary,
                        textMuted = textMuted
                    )
                }

                Spacer(modifier = Modifier.height(24.dp))

                // ── Rekam Medis ───────────────────────────────────────────────
                val medicalRecords = state.medicalRecords

                Column(modifier = Modifier.padding(horizontal = 20.dp)) {
                    HealthTrackingSection(
                        weightRecords = state.weightRecords,
                        vaccinations = state.vaccinations,
                        upcomingVaccinations = state.upcomingVaccinations,
                        currentWeight = state.pet?.weight,
                        weightTrend = state.weightChange?.trend,
                        canEdit = !isCaregiver,
                        onAddWeight = { showWeightDialog = true },
                        onAddVaccination = { showVaccinationDialog = true },
                        onDownloadVaccinationCertificate = {
                            viewModel.downloadVaccinationCertificate(petId)
                        },
                        // PHASE 7: delete affordances (declared endpoints).
                        onDeleteWeight = { recordId ->
                            viewModel.deleteWeightRecord(petId, recordId)
                        },
                        onDeleteVaccination = { vaccinationId ->
                            viewModel.deleteVaccination(petId, vaccinationId)
                        },
                        surfaceColor = surfaceColor,
                        textPrimary = textPrimary,
                        textMuted = textMuted,
                        modifier = Modifier.padding(bottom = 20.dp)
                    )

                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Text(
                            "Rekam Medis",
                            fontSize = 16.sp,
                            fontWeight = FontWeight.Bold,
                            color = textPrimary
                        )
                        Box(
                            modifier = Modifier
                                .clip(RoundedCornerShape(999.dp))
                                .background(Brand.primarySoft)
                                .padding(horizontal = 7.dp, vertical = 2.dp)
                        ) {
                            Text(
                                text = medicalRecords.size.toString(),
                                fontSize = 10.5.sp,
                                fontWeight = FontWeight.Bold,
                                color = Brand.primaryDeep
                            )
                        }
                        Spacer(Modifier.weight(1f))
                        Row(
                            modifier = Modifier
                                .clip(RoundedCornerShape(10.dp))
                                .clickable(onClick = onNavigateToMedicalRecords)
                                .padding(horizontal = 6.dp, vertical = 8.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Text(
                                "Lihat semua",
                                fontSize = 11.5.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = Brand.primaryDeep
                            )
                            Icon(
                                Icons.Filled.ChevronRight, null,
                                tint = Brand.primaryDeep,
                                modifier = Modifier.size(14.dp)
                            )
                        }
                    }

                    Spacer(Modifier.height(10.dp))

                    if (medicalRecords.isEmpty()) {
                        Surface(
                            modifier = Modifier.fillMaxWidth(),
                            shape = RoundedCornerShape(22.dp),
                            color = surfaceColor,
                            shadowElevation = 2.dp
                        ) {
                            Column(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .padding(horizontal = 20.dp, vertical = 24.dp),
                                horizontalAlignment = Alignment.CenterHorizontally,
                                verticalArrangement = Arrangement.spacedBy(8.dp)
                            ) {
                                Box(
                                    modifier = Modifier
                                        .size(56.dp)
                                        .clip(RoundedCornerShape(18.dp))
                                        .background(SurfaceMuted),
                                    contentAlignment = Alignment.Center
                                ) {
                                    Icon(
                                        Icons.Filled.MedicalServices,
                                        contentDescription = null,
                                        tint = TextTertiary,
                                        modifier = Modifier.size(26.dp)
                                    )
                                }
                                Text(
                                    "Belum ada rekam medis",
                                    fontSize = 14.sp,
                                    fontWeight = FontWeight.SemiBold,
                                    color = textPrimary
                                )
                                Text(
                                    "Rekam medis muncul otomatis setelah hewan selesai diperiksa di klinik.",
                                    fontSize = 12.sp,
                                    color = textMuted,
                                    textAlign = TextAlign.Center
                                )
                            }
                        }
                    } else {
                        medicalRecords.forEachIndexed { index, record ->
                            if (index > 0) {
                                Spacer(Modifier.height(10.dp))
                            }

                            val recordTitle = record.diagnosis?.takeIf { it.isNotBlank() }
                                ?: "Pemeriksaan umum"
                            val recordSubtitle = buildString {
                                record.treatment?.takeIf { it.isNotBlank() }?.let { append(it) }
                                record.medicine?.takeIf { it.isNotBlank() }?.let {
                                    if (isNotEmpty()) append(" · ")
                                    append(it)
                                }
                            }.ifBlank { "Ketuk untuk melihat ringkasan klinis dan terapi." }

                            val recordMeta = buildString {
                                append(formatMedicalRecordDate(record.createdAt))
                                if (!record.nextVisitDate.isNullOrBlank()) {
                                    append(" · Kontrol ")
                                    append(record.nextVisitDate)
                                }
                            }

                            val isActive = !record.nextVisitDate.isNullOrBlank()

                            HealthRecordCard(
                                icon = Icons.Filled.LocalHospital,
                                title = recordTitle,
                                subtitle = recordSubtitle,
                                meta = recordMeta,
                                isActive = isActive,
                                showChevron = true,
                                surfaceColor = surfaceColor,
                                textPrimary = textPrimary,
                                textMuted = textMuted,
                                onClick = onNavigateToMedicalRecords
                            )
                        }
                    }
                }

                Spacer(Modifier.height(20.dp))

                // ── Delete Button (pemilik saja) ────────────────────────────────
                if (!isCaregiver)
                Button(
                    onClick = { showDeleteDialog = true },
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 20.dp)
                        .height(48.dp),
                    shape = RoundedCornerShape(14.dp),
                    colors = ButtonDefaults.buttonColors(
                        containerColor = ErrorSoft,
                        contentColor = ErrorStrong
                    )
                ) {
                    Icon(Icons.Filled.Delete, null, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(8.dp))
                    Text("Hapus Hewan", fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
                }
            }
        }
    }
}

@Composable
private fun CarePlanCard(
    summary: com.christopheraldoo.petheal.data.model.CareSummaryData,
    modifier: Modifier = Modifier
) {
    val nextVisit = listOfNotNull(
        summary.nextVisitDate?.takeIf { it.isNotBlank() },
        summary.nextVisitTime?.takeIf { it.isNotBlank() }
    ).joinToString(" · ")

    Surface(
        modifier = modifier.fillMaxWidth(),
        shape = RoundedCornerShape(20.dp),
        color = Brand.card,
        border = BorderStroke(1.dp, Outline)
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(
                horizontalArrangement = Arrangement.spacedBy(10.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Box(
                    modifier = Modifier
                        .size(38.dp)
                        .clip(RoundedCornerShape(12.dp))
                        .background(Brand.primaryWash),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        Icons.Filled.HealthAndSafety,
                        contentDescription = null,
                        tint = Brand.primaryDeep,
                        modifier = Modifier.size(20.dp)
                    )
                }
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    Text(
                        "Panduan perawatan",
                        fontSize = 14.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground
                    )
                    Text(
                        listOfNotNull(
                            summary.doctorName?.takeIf { it.isNotBlank() },
                            summary.clinic?.name?.takeIf { it.isNotBlank() }
                        ).joinToString(" · ").ifBlank { "Dari klinik" },
                        fontSize = 10.5.sp,
                        color = TextSecondary,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
            }

            if (nextVisit.isNotBlank()) {
                Surface(shape = RoundedCornerShape(12.dp), color = InfoSoft) {
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(horizontal = 10.dp, vertical = 8.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Icon(
                            Icons.Filled.Schedule,
                            contentDescription = null,
                            tint = InfoStrong,
                            modifier = Modifier.size(15.dp)
                        )
                        Spacer(Modifier.width(7.dp))
                        Text(
                            "Kontrol berikutnya $nextVisit",
                            fontSize = 11.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = InfoStrong
                        )
                    }
                }
            }

            if (summary.prescriptions.isNotEmpty()) {
                Text(
                    "Obat yang perlu diberikan",
                    fontSize = 11.5.sp,
                    fontWeight = FontWeight.Bold,
                    color = OnBackground
                )
                summary.prescriptions.forEach { medicine ->
                    Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                        Text(
                            medicine.medicineName ?: "Obat",
                            fontSize = 12.5.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = OnBackground
                        )
                        val detail = listOfNotNull(
                            medicine.dose?.takeIf { it.isNotBlank() },
                            medicine.frequency?.takeIf { it.isNotBlank() },
                            medicine.durationDays?.let { "$it hari" }
                        ).joinToString(" · ")
                        if (detail.isNotBlank()) {
                            Text(detail, fontSize = 10.5.sp, color = TextSecondary)
                        }
                        medicine.instruction?.takeIf { it.isNotBlank() }?.let {
                            Text(it, fontSize = 10.5.sp, lineHeight = 15.sp, color = TextTertiary)
                        }
                    }
                }
            } else {
                Text(
                    "Belum ada obat aktif dari kunjungan terakhir.",
                    fontSize = 11.sp,
                    color = TextSecondary
                )
            }

            Divider(color = Outline.copy(alpha = 0.7f))
            Text(
                "Panduan ini bukan diagnosis. Hubungi klinik bila kondisi hewan berubah.",
                fontSize = 10.sp,
                lineHeight = 14.sp,
                color = TextTertiary
            )
        }
    }
}

@Composable
private fun HealthTrackingSection(
    weightRecords: List<WeightRecord>,
    vaccinations: List<Vaccination>,
    upcomingVaccinations: List<Vaccination>,
    currentWeight: Double?,
    weightTrend: String?,
    canEdit: Boolean = true,
    onAddWeight: () -> Unit,
    onAddVaccination: () -> Unit,
    onDownloadVaccinationCertificate: () -> Unit = {},
    onDeleteWeight: (Int) -> Unit = {},
    onDeleteVaccination: (Int) -> Unit = {},
    surfaceColor: Color,
    textPrimary: Color,
    textMuted: Color,
    modifier: Modifier = Modifier
) {
    Column(modifier = modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.spacedBy(8.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text(
                "Pantauan Kesehatan",
                fontSize = 16.sp,
                fontWeight = FontWeight.Bold,
                color = textPrimary
            )
            Spacer(Modifier.weight(1f))
            Text(
                "Berat & vaksinasi",
                fontSize = 11.sp,
                color = textMuted
            )
        }

        // ── Kartu berat badan ────────────────────────────────────────────
        Surface(
            modifier = Modifier.fillMaxWidth(),
            shape = RoundedCornerShape(22.dp),
            color = surfaceColor,
            shadowElevation = 2.dp
        ) {
            Column(
                modifier = Modifier.padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Box(
                        modifier = Modifier
                            .size(40.dp)
                            .clip(RoundedCornerShape(13.dp))
                            .background(Brand.primarySoft),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(Icons.Filled.FitnessCenter, null, tint = Brand.primaryDeep, modifier = Modifier.size(20.dp))
                    }
                    Spacer(Modifier.width(11.dp))
                    Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(1.dp)) {
                        Text(
                            "Pelacak Berat",
                            fontSize = 14.sp,
                            fontWeight = FontWeight.Bold,
                            color = textPrimary
                        )
                        Text(
                            currentWeight?.let { "Berat terakhir ${formatPetWeight(it)} kg" }
                                ?: "Belum ada catatan berat",
                            fontSize = 11.5.sp,
                            color = textMuted
                        )
                    }
                    if (canEdit) {
                        PetSoftAction(label = "Tambah", icon = Icons.Filled.Add, onClick = onAddWeight)
                    }
                }

                weightTrend?.let {
                    Row(
                        modifier = Modifier
                            .clip(RoundedCornerShape(999.dp))
                            .background(Brand.primarySoft)
                            .padding(horizontal = 10.dp, vertical = 5.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(5.dp)
                    ) {
                        Icon(
                            imageVector = Icons.Filled.TrendingUp,
                            contentDescription = null,
                            tint = Brand.primaryDeep,
                            modifier = Modifier.size(13.dp)
                        )
                        Text(
                            text = "Tren ${it.replaceFirstChar { c -> c.lowercaseChar() }}",
                            color = Brand.primaryDeep,
                            fontSize = 11.sp,
                            fontWeight = FontWeight.SemiBold
                        )
                    }
                }

                // Grafik hanya bila ada minimal dua pengukuran bertanggal.
                val chartPoints = remember(weightRecords) {
                    weightRecords
                        .filter { it.weight != null && !it.recordedAt.isNullOrBlank() }
                        .sortedBy { it.recordedAt }
                        .takeLast(8)
                        .map {
                            WeightPoint(
                                label = formatDateSafe(it.recordedAt, "d MMM"),
                                value = it.weight ?: 0.0
                            )
                        }
                }
                if (chartPoints.size >= 2) {
                    WeightTrendChart(
                        points = chartPoints,
                        lineColor = Brand.primary,
                        fillColor = Brand.primary.copy(alpha = 0.10f),
                        gridColor = textMuted.copy(alpha = 0.18f),
                        labelColor = textMuted,
                        surfaceColor = surfaceColor,
                        modifier = Modifier.padding(top = 2.dp)
                    )
                }

                if (weightRecords.isEmpty()) {
                    Text(
                        "Catat berat badan secara rutin supaya pertumbuhan dan pemulihan mudah dipantau.",
                        fontSize = 12.5.sp,
                        lineHeight = 19.sp,
                        color = textMuted
                    )
                } else {
                    weightRecords.take(3).forEach { record ->
                        HealthMiniRow(
                            title = "${formatPetWeight(record.weight ?: 0.0)} kg",
                            subtitle = listOfNotNull(
                                (record.recordedAt ?: "").takeIf { it.isNotBlank() },
                                record.notes?.takeIf { it.isNotBlank() }
                            ).joinToString(" · ").ifBlank { "Catatan berat" },
                            textPrimary = textPrimary,
                            textMuted = textMuted,
                            onDelete = record.id?.let { id -> { onDeleteWeight(id) } }
                        )
                    }
                }
            }
        }

        // ── Kartu vaksinasi ──────────────────────────────────────────────
        Surface(
            modifier = Modifier.fillMaxWidth(),
            shape = RoundedCornerShape(22.dp),
            color = surfaceColor,
            shadowElevation = 2.dp
        ) {
            Column(
                modifier = Modifier.padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Box(
                        modifier = Modifier
                            .size(40.dp)
                            .clip(RoundedCornerShape(13.dp))
                            .background(Brand.primarySoft),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(Icons.Filled.Vaccines, null, tint = Brand.primaryDeep, modifier = Modifier.size(20.dp))
                    }
                    Spacer(Modifier.width(11.dp))
                    Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(1.dp)) {
                        Text(
                            "Vaksinasi",
                            fontSize = 14.sp,
                            fontWeight = FontWeight.Bold,
                            color = textPrimary
                        )
                        Text(
                            if (upcomingVaccinations.isNotEmpty()) {
                                "${upcomingVaccinations.size} pengingat jatuh tempo"
                            } else {
                                "Tidak ada vaksinasi mendatang"
                            },
                            fontSize = 11.5.sp,
                            color = textMuted
                        )
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                        if (vaccinations.isNotEmpty()) {
                            PetSoftAction(
                                label = "Sertifikat",
                                icon = Icons.Filled.PictureAsPdf,
                                onClick = onDownloadVaccinationCertificate
                            )
                        }
                        if (canEdit) {
                            PetSoftAction(label = "Tambah", icon = Icons.Filled.Add, onClick = onAddVaccination)
                        }
                    }
                }

                val preview = upcomingVaccinations.ifEmpty { vaccinations }.take(3)
                if (preview.isEmpty()) {
                    Text(
                        "Simpan riwayat vaksinasi di sini agar pengingat dan linimasa medis tetap lengkap.",
                        fontSize = 12.5.sp,
                        lineHeight = 19.sp,
                        color = textMuted
                    )
                } else {
                    preview.forEach { vaccine ->
                        val dueStatus = vaccinationDueStatus(vaccine.nextDueDate)
                        HealthMiniRow(
                            title = vaccine.vaccineName ?: "Vaksinasi",
                            subtitle = buildString {
                                vaccine.dateAdministered?.let { append("Diberikan $it") }
                                vaccine.nextDueDate?.let {
                                    if (isNotEmpty()) append(" · ")
                                    append("Jatuh tempo $it")
                                }
                            }.ifBlank { vaccine.veterinarian ?: "Catatan vaksinasi" },
                            textPrimary = textPrimary,
                            textMuted = textMuted,
                            badgeText = dueStatus?.label,
                            badgeColor = dueStatus?.color,
                            onDelete = vaccine.id?.let { id -> { onDeleteVaccination(id) } }
                        )
                    }
                }
            }
        }
    }
}

/** Tombol kecil "Tambah" bergaya pil di header kartu. */
@Composable
private fun PetSoftAction(
    label: String,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    onClick: () -> Unit
) {
    Row(
        modifier = Modifier
            .clip(RoundedCornerShape(999.dp))
            .background(Brand.primarySoft)
            .clickable(onClick = onClick)
            .padding(horizontal = 10.dp, vertical = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(3.dp)
    ) {
        Icon(icon, contentDescription = null, tint = Brand.primaryDeep, modifier = Modifier.size(13.dp))
        Text(
            text = label,
            fontSize = 11.sp,
            fontWeight = FontWeight.SemiBold,
            color = Brand.primaryDeep
        )
    }
}

private data class VaccinationDueStatus(val label: String, val color: Color)

private fun vaccinationDueStatus(nextDueDate: String?): VaccinationDueStatus? {
    if (nextDueDate.isNullOrBlank()) return null
    val dueDate = runCatching { LocalDate.parse(nextDueDate.take(10)) }.getOrNull() ?: return null
    val daysUntilDue = ChronoUnit.DAYS.between(LocalDate.now(), dueDate)
    return when {
        daysUntilDue < 0 -> VaccinationDueStatus("Terlambat", ErrorStrong)
        daysUntilDue <= 30 -> VaccinationDueStatus("Jatuh tempo", Tertiary)
        else -> VaccinationDueStatus("Terjadwal", Info)
    }
}

@Composable
private fun HealthMiniRow(
    title: String,
    subtitle: String,
    textPrimary: Color,
    textMuted: Color,
    badgeText: String? = null,
    badgeColor: Color? = null,
    // PHASE 7: optional delete (wires the declared DELETE endpoints).
    onDelete: (() -> Unit)? = null
) {
    var showDeleteConfirm by remember { mutableStateOf(false) }
    if (showDeleteConfirm) {
        AlertDialog(
            onDismissRequest = { showDeleteConfirm = false },
            title = { Text("Hapus Data?", fontWeight = FontWeight.Bold) },
            text = { Text("Data \"$title\" akan dihapus permanen dan tidak bisa dikembalikan.") },
            confirmButton = {
                TextButton(
                    onClick = { showDeleteConfirm = false; onDelete?.invoke() },
                    colors = ButtonDefaults.textButtonColors(contentColor = ErrorStrong)
                ) { Text("Hapus", fontWeight = FontWeight.Bold) }
            },
            dismissButton = {
                TextButton(onClick = { showDeleteConfirm = false }) { Text("Batal") }
            },
            containerColor = Surface
        )
    }
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(14.dp))
            .background(SurfaceMuted)
            .padding(horizontal = 12.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Box(
            modifier = Modifier
                .size(7.dp)
                .clip(CircleShape)
                .background(Brand.primaryDeep)
        )
        Spacer(Modifier.width(10.dp))
        Column(modifier = Modifier.weight(1f)) {
            Text(title, fontSize = 13.sp, fontWeight = FontWeight.Bold, color = textPrimary)
            Text(subtitle, fontSize = 11.5.sp, color = textMuted, maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        if (badgeText != null && badgeColor != null) {
            Text(
                text = badgeText,
                fontSize = 10.sp,
                fontWeight = FontWeight.Bold,
                color = badgeColor,
                modifier = Modifier
                    .clip(RoundedCornerShape(999.dp))
                    .background(badgeColor.copy(alpha = 0.12f))
                    .padding(horizontal = 8.dp, vertical = 4.dp)
            )
            Spacer(Modifier.width(6.dp))
        }
        if (onDelete != null) {
            IconButton(onClick = { showDeleteConfirm = true }, modifier = Modifier.size(40.dp)) {
                Icon(
                    imageVector = Icons.Filled.DeleteOutline,
                    contentDescription = "Hapus $title",
                    tint = ErrorStrong,
                    modifier = Modifier.size(20.dp)
                )
            }
        }
    }
}

@Composable
private fun AddWeightDialog(
    isLoading: Boolean,
    onDismiss: () -> Unit,
    onSubmit: (weight: Double, notes: String?) -> Unit
) {
    var weight by remember { mutableStateOf("") }
    var notes by remember { mutableStateOf("") }
    // Parser yang sama dengan form utama — menerima "5,8" maupun "5.8".
    val parsedWeight = parseDecimalInput(weight)

    AlertDialog(
        onDismissRequest = onDismiss,
        containerColor = Color.White,
        shape = RoundedCornerShape(24.dp),
        title = {
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Text("Catat Berat", fontWeight = FontWeight.Bold, color = OnBackground)
                Text(
                    "Simpan berat terbaru agar progres hewan Anda tetap terpantau dengan baik.",
                    fontSize = 13.sp,
                    color = Brand.textSecondary,
                    lineHeight = 18.sp
                )
            }
        },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
                HealthDialogHintCard(
                    icon = Icons.Filled.MonitorWeight,
                    title = "Catatan singkat",
                    body = "Gunakan kilogram agar konsisten. Tambahkan catatan hanya bila hasil timbangan ini perlu konteks ekstra."
                )
                HealthDialogField(
                    value = weight,
                    onValueChange = { weight = it },
                    label = "Berat (kg)",
                    placeholder = "Contoh: 5,8",
                    keyboardType = KeyboardType.Decimal
                )
                HealthDialogField(
                    value = notes,
                    onValueChange = { notes = it },
                    label = "Catatan",
                    placeholder = "Observasi opsional setelah menimbang",
                    minLines = 3,
                    singleLine = false
                )
            }
        },
        confirmButton = {
            Button(
                enabled = !isLoading && parsedWeight != null,
                onClick = { parsedWeight?.let { onSubmit(it, notes.trim().ifBlank { null }) } },
                shape = RoundedCornerShape(14.dp),
                colors = ButtonDefaults.buttonColors(containerColor = Brand.primary, contentColor = Background)
            ) { Text(if (isLoading) "Menyimpan..." else "Simpan Berat") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Tutup") } }
    )
}

@Composable
private fun AddVaccinationDialog(
    isLoading: Boolean,
    onDismiss: () -> Unit,
    onSubmit: (name: String, date: String, nextDue: String?, veterinarian: String?, notes: String?) -> Unit
) {
    val context = LocalContext.current
    val today = remember { SimpleDateFormat("yyyy-MM-dd", Locale.getDefault()).format(Date()) }
    var name by remember { mutableStateOf("") }
    var dateAdministered by remember { mutableStateOf(today) }
    var nextDueDate by remember { mutableStateOf("") }
    var veterinarian by remember { mutableStateOf("") }
    var notes by remember { mutableStateOf("") }

    AlertDialog(
        onDismissRequest = onDismiss,
        containerColor = Color.White,
        shape = RoundedCornerShape(24.dp),
        title = {
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Text("Tambah Vaksinasi", fontWeight = FontWeight.Bold, color = OnBackground)
                Text(
                    "Catat detail vaksin dan jadwal tindak lanjut (jika ada).",
                    fontSize = 13.sp,
                    color = Brand.textSecondary,
                    lineHeight = 18.sp
                )
            }
        },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
                HealthDialogHintCard(
                    icon = Icons.Filled.Vaccines,
                    title = "Pengingat",
                    body = "Gunakan tanggal pemberian untuk vaksin hari ini. Tambahkan tanggal jatuh tempo bila vaksin perlu lanjutan."
                )
                HealthDialogField(
                    value = name,
                    onValueChange = { name = it },
                    label = "Nama vaksin",
                    placeholder = "Contoh: Rabies Booster"
                )
                HealthDialogDateField(
                    value = dateAdministered,
                    label = "Tanggal pemberian",
                    placeholder = "Pilih tanggal",
                    onClick = {
                        showPetDatePicker(context, dateAdministered.ifBlank { today }) {
                            dateAdministered = it
                        }
                    }
                )
                HealthDialogDateField(
                    value = nextDueDate,
                    label = "Jatuh tempo berikutnya",
                    placeholder = "Tanggal lanjutan (opsional)",
                    onClick = {
                        showPetDatePicker(context, nextDueDate.ifBlank { dateAdministered }) {
                            nextDueDate = it
                        }
                    },
                    onClear = {
                        nextDueDate = ""
                    }
                )
                HealthDialogField(
                    value = veterinarian,
                    onValueChange = { veterinarian = it },
                    label = "Dokter hewan",
                    placeholder = "Nama dokter atau klinik (opsional)"
                )
                HealthDialogField(
                    value = notes,
                    onValueChange = { notes = it },
                    label = "Catatan",
                    placeholder = "Catatan pemulihan atau observasi (opsional)",
                    minLines = 3,
                    singleLine = false
                )
            }
        },
        confirmButton = {
            Button(
                enabled = !isLoading && name.isNotBlank() && dateAdministered.isNotBlank(),
                onClick = {
                    onSubmit(
                        name.trim(),
                        dateAdministered.trim(),
                        nextDueDate.trim().ifBlank { null },
                        veterinarian.trim().ifBlank { null },
                        notes.trim().ifBlank { null }
                    )
                },
                shape = RoundedCornerShape(14.dp),
                colors = ButtonDefaults.buttonColors(containerColor = Brand.primary, contentColor = Background)
            ) { Text(if (isLoading) "Menyimpan..." else "Simpan Vaksinasi") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Tutup") } }
    )
}

@Composable
private fun HealthDialogHintCard(
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    title: String,
    body: String
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(16.dp))
            .background(Brand.primary.copy(alpha = 0.08f))
            .border(1.dp, Brand.primary.copy(alpha = 0.14f), RoundedCornerShape(16.dp))
            .padding(14.dp),
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        verticalAlignment = Alignment.Top
    ) {
        Box(
            modifier = Modifier
                .size(36.dp)
                .clip(RoundedCornerShape(12.dp))
                .background(Brand.primary.copy(alpha = 0.12f)),
            contentAlignment = Alignment.Center
        ) {
            Icon(icon, contentDescription = null, tint = Brand.primary, modifier = Modifier.size(18.dp))
        }
        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text(title, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = OnBackground)
            Text(body, fontSize = 12.sp, color = Brand.textSecondary, lineHeight = 18.sp)
        }
    }
}

@Composable
private fun HealthDialogField(
    value: String,
    onValueChange: (String) -> Unit,
    label: String,
    placeholder: String,
    keyboardType: KeyboardType = KeyboardType.Text,
    minLines: Int = 1,
    singleLine: Boolean = true
) {
    OutlinedTextField(
        value = value,
        onValueChange = onValueChange,
        label = { Text(label) },
        placeholder = { Text(placeholder) },
        modifier = Modifier.fillMaxWidth(),
        minLines = minLines,
        singleLine = singleLine,
        shape = RoundedCornerShape(16.dp),
        keyboardOptions = KeyboardOptions(
            keyboardType = keyboardType,
            imeAction = if (singleLine) ImeAction.Done else ImeAction.Default
        ),
        colors = OutlinedTextFieldDefaults.colors(
            focusedBorderColor = Brand.primary,
            unfocusedBorderColor = Outline,
            focusedContainerColor = Color.White,
            unfocusedContainerColor = Color.White
        )
    )
}

@Composable
private fun HealthDialogDateField(
    value: String,
    label: String,
    placeholder: String,
    onClick: () -> Unit,
    onClear: (() -> Unit)? = null
) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Text(label, fontSize = 12.sp, fontWeight = FontWeight.Medium, color = Brand.textSecondary)
        Surface(
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(16.dp))
                .clickable(onClick = onClick),
            shape = RoundedCornerShape(16.dp),
            color = Color.White,
            border = BorderStroke(1.dp, Outline)
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 14.dp),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Row(
                    modifier = Modifier.weight(1f),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    Icon(Icons.Filled.CalendarMonth, contentDescription = null, tint = Brand.primary, modifier = Modifier.size(18.dp))
                    Text(
                        text = value.ifBlank { placeholder },
                        fontSize = 14.sp,
                        color = if (value.isBlank()) Brand.textSecondary else OnBackground
                    )
                }
                if (onClear != null && value.isNotBlank()) {
                    TextButton(onClick = onClear, contentPadding = PaddingValues(0.dp)) {
                        Text("Hapus", color = Brand.textSecondary)
                    }
                }
            }
        }
    }
}

private fun showPetDatePicker(
    context: Context,
    initialDate: String,
    onDateSelected: (String) -> Unit
) {
    val calendar = Calendar.getInstance()
    initialDate.split("-").takeIf { it.size == 3 }?.let { parts ->
        runCatching {
            calendar.set(parts[0].toInt(), parts[1].toInt() - 1, parts[2].toInt())
        }
    }

    android.app.DatePickerDialog(
        context,
        { _, year, month, dayOfMonth ->
            onDateSelected(String.format(Locale.US, "%04d-%02d-%02d", year, month + 1, dayOfMonth))
        },
        calendar.get(Calendar.YEAR),
        calendar.get(Calendar.MONTH),
        calendar.get(Calendar.DAY_OF_MONTH)
    ).show()
}

@Composable
private fun StatCard(
    label: String,
    value: String,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    modifier: Modifier = Modifier,
    surfaceColor: Color,
    textPrimary: Color,
    textMuted: Color
) {
    Surface(
        modifier = modifier,
        shape = RoundedCornerShape(18.dp),
        color = surfaceColor,
        shadowElevation = 2.dp
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 8.dp, vertical = 10.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(4.dp)
        ) {
            Box(
                modifier = Modifier
                    .size(30.dp)
                    .clip(RoundedCornerShape(10.dp))
                    .background(Brand.primarySoft),
                contentAlignment = Alignment.Center
            ) {
                Icon(icon, null, tint = Brand.primaryDeep, modifier = Modifier.size(16.dp))
            }
            Text(
                value,
                fontSize = 14.5.sp,
                fontWeight = FontWeight.Bold,
                color = textPrimary,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis
            )
            Text(
                label,
                fontSize = 10.sp,
                fontWeight = FontWeight.Medium,
                color = textMuted,
                maxLines = 1
            )
        }
    }
}

@Composable
private fun HealthRecordCard(
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    title: String,
    subtitle: String,
    meta: String,
    isActive: Boolean,
    modifier: Modifier = Modifier,
    showChevron: Boolean = false,
    surfaceColor: Color,
    textPrimary: Color,
    textMuted: Color,
    onClick: (() -> Unit)? = null
) {
    val cardModifier = modifier
        .fillMaxWidth()
        .clip(RoundedCornerShape(22.dp))
        .then(if (onClick != null) Modifier.clickable { onClick() } else Modifier)

    Surface(
        modifier = cardModifier,
        shape = RoundedCornerShape(22.dp),
        color = surfaceColor,
        shadowElevation = 2.dp
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(14.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Box(
                modifier = Modifier
                    .size(46.dp)
                    .clip(RoundedCornerShape(14.dp))
                    .background(Brand.primarySoft),
                contentAlignment = Alignment.Center
            ) {
                Icon(icon, null, tint = Brand.primaryDeep, modifier = Modifier.size(22.dp))
            }

            Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Text(
                    title,
                    fontSize = 14.sp,
                    fontWeight = FontWeight.Bold,
                    color = textPrimary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    subtitle,
                    fontSize = 12.sp,
                    color = textMuted,
                    lineHeight = 17.sp,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    meta,
                    fontSize = 10.5.sp,
                    fontWeight = FontWeight.Medium,
                    color = TextTertiary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
            }

            if (isActive) {
                Box(
                    modifier = Modifier
                        .clip(RoundedCornerShape(999.dp))
                        .background(Brand.primarySoft)
                        .padding(horizontal = 9.dp, vertical = 4.dp)
                ) {
                    Text(
                        "Kontrol",
                        fontSize = 10.sp,
                        fontWeight = FontWeight.Bold,
                        color = Brand.primaryDeep
                    )
                }
            } else if (showChevron) {
                Icon(
                    Icons.Filled.ChevronRight,
                    null,
                    tint = TextTertiary,
                    modifier = Modifier.size(18.dp)
                )
            } else {
                Icon(
                    Icons.Filled.Verified,
                    null,
                    tint = Brand.primary,
                    modifier = Modifier.size(20.dp)
                )
            }
        }
    }
}

private fun formatMedicalRecordDate(value: String?): String {
    if (value.isNullOrBlank()) return "Baru dicatat"
    return try {
        "Dicatat ${formatDateSafe(value.take(10), "d MMM yyyy")}"
    } catch (_: Exception) {
        "Baru dicatat"
    }
}

@Composable
private fun PetStatCard(
    label: String,
    value: String,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    surfaceColor: Color,
    textPrimary: Color,
    textMuted: Color,
    modifier: Modifier = Modifier
) {
    Surface(
        modifier = modifier,
        shape = RoundedCornerShape(16.dp),
        color = surfaceColor,
        shadowElevation = 2.dp
    ) {
        Column(
            modifier = Modifier.padding(12.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(4.dp)
        ) {
            Icon(icon, null, tint = Brand.primary, modifier = Modifier.size(22.dp))
            Text(value, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = textPrimary, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(label, fontSize = 11.sp, color = textMuted)
        }
    }
}
