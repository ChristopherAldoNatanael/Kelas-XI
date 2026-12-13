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

// ── Brand tokens ──────────────────────────────────────────────────────────────

// ══════════════════════════════════════════════════════════════════════════════
//  PETS LIST SCREEN
// ══════════════════════════════════════════════════════════════════════════════
@Composable
fun PetsScreen(
    onNavigateBack: () -> Unit,
    onNavigateToPetDetail: (Int) -> Unit,
    onNavigateToAddPet: () -> Unit,
    onTabSelected: (com.christopheraldoo.petheal.ui.components.PetHealTab) -> Unit = {},
    viewModel: PetsViewModel = hiltViewModel()
) {
    val uiState by viewModel.uiState.collectAsStateLifecycleAware()
    val bgColor      = Brand.page
    val surfaceColor = Brand.card
    val textPrimary  = OnBackground
    val textMuted    = Brand.textSecondary

    var showSearch by remember { mutableStateOf(false) }

    val filteredPets = remember(uiState.pets, uiState.searchQuery) {
        if (uiState.searchQuery.isBlank()) uiState.pets
        else uiState.pets.filter {
            it.name?.contains(uiState.searchQuery, ignoreCase = true) == true ||
            it.species?.contains(uiState.searchQuery, ignoreCase = true) == true ||
            speciesLabelOf(it.species).contains(uiState.searchQuery, ignoreCase = true) ||
            it.breed?.contains(uiState.searchQuery, ignoreCase = true) == true
        }
    }

    // Angka hero hanya dari data yang benar-benar ada di daftar.
    val speciesCount = remember(uiState.pets) {
        uiState.pets.mapNotNull { it.species?.takeIf { s -> s.isNotBlank() } }
            .map { it.trim().lowercase() }
            .distinct()
            .size
    }

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(bgColor)
    ) {
        Column(modifier = Modifier.fillMaxSize()) {

            PetsHero(
                petCount = uiState.pets.size,
                speciesCount = speciesCount,
                showSearch = showSearch,
                searchQuery = uiState.searchQuery,
                onSearchQuery = viewModel::setSearchQuery,
                onNavigateBack = onNavigateBack,
                onToggleSearch = {
                    if (showSearch) viewModel.setSearchQuery("")
                    showSearch = !showSearch
                },
                onRefresh = { viewModel.loadPets(forceRefresh = true) }
            )

            // ── Content ────────────────────────────────────────────────
            if (uiState.isLoading) {
                Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = Brand.primary)
                }
            } else {
                LazyColumn(
                    modifier = Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(start = 20.dp, top = 14.dp, end = 20.dp, bottom = 130.dp),
                    verticalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    // Snapshot offline: tampil paling atas supaya jelas bahwa
                    // daftar mungkin belum diperbarui.
                    if (uiState.isFromCache) {
                        item {
                            OfflineCacheBanner(cachedAtMillis = uiState.cachedAt)
                        }
                    }

                    // Error banner
                    uiState.error?.let { errorMessage ->
                        item {
                            Surface(
                                shape = RoundedCornerShape(16.dp),
                                color = ErrorStrong.copy(alpha = 0.10f)
                            ) {
                                Row(
                                    modifier = Modifier.padding(12.dp),
                                    verticalAlignment = Alignment.CenterVertically,
                                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                                ) {
                                    Icon(Icons.Filled.Warning, null, tint = ErrorStrong, modifier = Modifier.size(18.dp))
                                    Text(errorMessage, color = ErrorStrong, fontSize = 12.5.sp)
                                }
                            }
                        }
                    }

                    // Empty state
                    if (filteredPets.isEmpty() && !uiState.isLoading) {
                        item {
                            if (uiState.searchQuery.isNotBlank()) {
                                EmptySearchState(
                                    query = uiState.searchQuery,
                                    modifier = Modifier.fillMaxWidth().height(460.dp)
                                )
                            } else {
                                EmptyPetsState(
                                    onAddPet = onNavigateToAddPet,
                                    modifier = Modifier.fillMaxWidth().height(460.dp)
                                )
                            }
                        }
                    }

                    if (filteredPets.isNotEmpty()) {
                        item(key = "pets-header") {
                            Row(
                                modifier = Modifier.fillMaxWidth().padding(top = 6.dp, bottom = 2.dp),
                                horizontalArrangement = Arrangement.spacedBy(8.dp),
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Text(
                                    text = if (uiState.searchQuery.isBlank()) "Daftar Hewan" else "Hasil pencarian",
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
                                        text = filteredPets.size.toString(),
                                        fontSize = 10.5.sp,
                                        fontWeight = FontWeight.Bold,
                                        color = Brand.primaryDeep
                                    )
                                }
                            }
                        }
                    }

                    items(filteredPets, key = { it.id ?: it.hashCode() }) { pet ->
                        PetListCard(
                            pet = pet,
                            surfaceColor = surfaceColor,
                            textPrimary = textPrimary,
                            textMuted = textMuted,
                            onClick = { pet.id?.let { onNavigateToPetDetail(it) } }
                        )
                    }

                    // Add New Pet card di bawah daftar. Disembunyikan saat daftar
                    // kosong karena empty state sudah punya tombol utama untuk
                    // aksi yang sama (audit FUN-07: dua CTA kembar).
                    if (filteredPets.isNotEmpty()) {
                        item(key = "add-pet-card") {
                            AddNewPetCard(onClick = onNavigateToAddPet)
                        }
                    }
                }
            }
        }

        // ── Bottom Nav (unified floating, PHASE 9) ─────────────────────
        com.christopheraldoo.petheal.ui.components.PetHealFloatingBottomNav(
            selected = com.christopheraldoo.petheal.ui.components.PetHealTab.Pets,
            onSelect = onTabSelected,
            modifier = Modifier.align(Alignment.BottomCenter)
        )
    }
}

// ── Hero ──────────────────────────────────────────────────────────────────────
@Composable
private fun PetsHero(
    petCount: Int,
    speciesCount: Int,
    showSearch: Boolean,
    searchQuery: String,
    onSearchQuery: (String) -> Unit,
    onNavigateBack: () -> Unit,
    onToggleSearch: () -> Unit,
    onRefresh: () -> Unit
) {
    // Warna brand solid, sama dengan kepala layar lain (tanpa gradasi).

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
                .padding(start = 20.dp, end = 20.dp, top = 10.dp, bottom = 20.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                PetHeroIconButton(
                    onClick = onNavigateBack,
                    icon = Icons.Filled.ArrowBack,
                    description = "Kembali"
                )
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        text = "Hewan Saya",
                        color = Color.White,
                        fontSize = 20.sp,
                        fontWeight = FontWeight.Bold,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    Text(
                        text = "Profil dan riwayat kesehatan",
                        color = Color.White.copy(alpha = 0.82f),
                        fontSize = 12.sp,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
                PetHeroIconButton(
                    onClick = onToggleSearch,
                    icon = if (showSearch) Icons.Filled.Close else Icons.Filled.Search,
                    description = if (showSearch) "Tutup pencarian" else "Cari hewan"
                )
                PetHeroIconButton(
                    onClick = onRefresh,
                    icon = Icons.Filled.Refresh,
                    description = "Segarkan"
                )
            }

            if (petCount > 0) {
                Spacer(Modifier.height(14.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    PetHeroStat("Hewan", petCount.toString(), Modifier.weight(1f))
                    PetHeroStat("Jenis", speciesCount.toString(), Modifier.weight(1f))
                }
            }

            AnimatedVisibility(visible = showSearch) {
                val focusManager = LocalFocusManager.current
                OutlinedTextField(
                    value = searchQuery,
                    onValueChange = onSearchQuery,
                    placeholder = { Text("Cari nama, jenis, atau ras…", color = Brand.textSecondary, fontSize = 13.sp) },
                    leadingIcon = {
                        Icon(Icons.Filled.Search, null, tint = Brand.textSecondary, modifier = Modifier.size(18.dp))
                    },
                    trailingIcon = {
                        if (searchQuery.isNotBlank()) {
                            IconButton(onClick = { onSearchQuery("") }) {
                                Icon(Icons.Filled.Close, null, tint = Brand.textSecondary, modifier = Modifier.size(16.dp))
                            }
                        }
                    },
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(top = 12.dp),
                    shape = RoundedCornerShape(14.dp),
                    singleLine = true,
                    keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
                    keyboardActions = KeyboardActions(onSearch = { focusManager.clearFocus() }),
                    colors = OutlinedTextFieldDefaults.colors(
                        focusedBorderColor = Color.Transparent,
                        unfocusedBorderColor = Color.Transparent,
                        focusedContainerColor = Color.White,
                        unfocusedContainerColor = Color.White,
                        focusedTextColor = OnBackground,
                        unfocusedTextColor = OnBackground,
                        cursorColor = Brand.primaryDeep
                    )
                )
            }
        }
    }
}

/** Tombol bulat translusen di atas gradasi hero. */
@Composable
// Dipakai juga oleh PetDetailScreen (file terpisah, paket sama).
internal fun PetHeroIconButton(
    onClick: () -> Unit,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    description: String
) {
    Box(
        modifier = Modifier
            // 48dp = area sentuh minimum yang nyaman (sebelumnya 42dp).
            .size(Dimens.MinTouchTarget)
            .clip(CircleShape)
            .background(Color.White.copy(alpha = 0.18f))
            .clickable(onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
        Icon(icon, contentDescription = description, tint = Color.White, modifier = Modifier.size(19.dp))
    }
}

/** Angka ringkas di atas hero. */
@Composable
private fun PetHeroStat(label: String, value: String, modifier: Modifier = Modifier) {
    Column(
        modifier = modifier
            .clip(RoundedCornerShape(14.dp))
            .background(Color.White.copy(alpha = 0.16f))
            .padding(horizontal = 10.dp, vertical = 9.dp),
        verticalArrangement = Arrangement.spacedBy(2.dp)
    ) {
        Text(
            text = label,
            color = Color.White.copy(alpha = 0.80f),
            fontSize = 10.sp,
            fontWeight = FontWeight.Medium,
            maxLines = 1
        )
        Text(
            text = value,
            color = Color.White,
            fontSize = 13.sp,
            fontWeight = FontWeight.Bold,
            maxLines = 1
        )
    }
}

// ── Pet List Card ─────────────────────────────────────────────────────────────
@Composable
private fun PetListCard(
    pet: Pet,
    surfaceColor: Color,
    textPrimary: Color,
    textMuted: Color,
    onClick: () -> Unit
) {
    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(22.dp))
            .clickable(onClick = onClick),
        shape = RoundedCornerShape(22.dp),
        color = surfaceColor,
        shadowElevation = 2.dp
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(12.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Box(
                modifier = Modifier
                    .size(54.dp)
                    .clip(CircleShape)
                    .background(Brand.primarySoft)
            ) {
                val photoUrl = buildPhotoUrl(pet.photo)
                if (photoUrl != null) {
                    // ThumbnailImage memperkecil gambar sebelum decode.
                    ThumbnailImage(
                        model = photoUrl,
                        contentDescription = pet.name,
                        modifier = Modifier.fillMaxSize()
                    )
                } else {
                    Icon(
                        Icons.Filled.Pets, null,
                        tint = Brand.primaryDeep,
                        modifier = Modifier.size(26.dp).align(Alignment.Center)
                    )
                }
            }

            Column(
                modifier = Modifier.weight(1f),
                verticalArrangement = Arrangement.spacedBy(3.dp)
            ) {
                Text(
                    text = pet.name ?: "Hewan",
                    fontSize = 15.sp,
                    fontWeight = FontWeight.Bold,
                    color = textPrimary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    text = if (pet.isCaregiver) {
                        "Milik ${pet.ownerName?.takeIf { it.isNotBlank() } ?: "pemilik hewan"}"
                    } else {
                        listOfNotNull(
                            pet.species?.takeIf { it.isNotBlank() },
                            pet.breed?.takeIf { it.isNotBlank() }
                        ).joinToString(" · ").ifBlank { "Detail belum lengkap" }
                    },
                    fontSize = 12.sp,
                    color = textMuted,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                if (pet.isCaregiver) {
                    Box(
                        modifier = Modifier
                            .clip(RoundedCornerShape(999.dp))
                            .background(Brand.primaryWash)
                            .padding(horizontal = 8.dp, vertical = 3.dp)
                    ) {
                        Text(
                            text = if (pet.caregiverPermission == "schedule_and_care") "Akses keluarga · jadwal & perawatan" else "Akses keluarga · jadwal",
                            fontSize = 9.5.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = Brand.primaryDeep,
                            maxLines = 1
                        )
                    }
                }
                // Chip kecil: hanya data yang tersedia di server.
                val chips = listOfNotNull(
                    genderLabelOf(pet.gender).takeIf { it.isNotBlank() },
                    pet.age?.let { "$it tahun" },
                    pet.weight?.let { "${formatPetWeight(it)} kg" }
                )
                if (chips.isNotEmpty()) {
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        chips.forEach { chip ->
                            Box(
                                modifier = Modifier
                                    .clip(RoundedCornerShape(999.dp))
                                    .background(SurfaceVariant)
                                    .padding(horizontal = 8.dp, vertical = 3.dp)
                            ) {
                                Text(
                                    text = chip,
                                    fontSize = 10.5.sp,
                                    fontWeight = FontWeight.Medium,
                                    color = TextSecondary,
                                    maxLines = 1
                                )
                            }
                        }
                    }
                }
            }

            Box(
                modifier = Modifier
                    .size(28.dp)
                    .clip(CircleShape)
                    .background(Brand.primarySoft),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    Icons.Filled.ChevronRight, null,
                    tint = Brand.primaryDeep,
                    modifier = Modifier.size(17.dp)
                )
            }
        }
    }
}

/** Berat dari server bisa bulat ("4.0") — tampilkan tanpa nol berlebih. */
// Dipakai juga oleh PetDetailScreen.
internal fun formatPetWeight(value: Double): String {
    val rounded = Math.round(value * 10.0) / 10.0
    return if (rounded % 1.0 == 0.0) rounded.toInt().toString() else rounded.toString()
}

// ── Add New Pet Card ──────────────────────────────────────────────────────────
@Composable
private fun AddNewPetCard(onClick: () -> Unit) {
    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(22.dp))
            .clickable(onClick = onClick),
        shape = RoundedCornerShape(22.dp),
        color = Brand.primarySoft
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
                    .clip(CircleShape)
                    .background(Color.White),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    Icons.Filled.Add, null,
                    tint = Brand.primaryDeep,
                    modifier = Modifier.size(22.dp)
                )
            }

            Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(1.dp)) {
                Text(
                    "Tambah Hewan Baru",
                    fontSize = 14.sp, fontWeight = FontWeight.Bold,
                    color = Brand.primaryDeep
                )
                Text(
                    "Daftarkan sahabat baru Anda",
                    fontSize = 11.5.sp, color = Brand.primaryDeep.copy(alpha = 0.72f)
                )
            }

            Box(
                modifier = Modifier
                    .size(30.dp)
                    .clip(CircleShape)
                    .background(Color.White.copy(alpha = 0.72f)),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    Icons.Filled.ChevronRight, null,
                    tint = Brand.primaryDeep,
                    modifier = Modifier.size(18.dp)
                )
            }
        }
    }
}
