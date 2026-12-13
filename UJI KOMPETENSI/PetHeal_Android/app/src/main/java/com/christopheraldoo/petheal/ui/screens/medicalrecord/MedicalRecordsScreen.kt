package com.christopheraldoo.petheal.ui.screens.medicalrecord
import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import android.widget.Toast
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.core.content.ContextCompat
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.asPaddingValues
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBars
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.Fingerprint
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Article
import androidx.compose.material.icons.filled.Business
import androidx.compose.material.icons.filled.CalendarMonth
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.ChevronRight
import androidx.compose.material.icons.filled.Description
import androidx.compose.material.icons.filled.ErrorOutline
import androidx.compose.material.icons.filled.FilterAlt
import androidx.compose.material.icons.filled.FolderShared
import androidx.compose.material.icons.filled.HealthAndSafety
import androidx.compose.material.icons.filled.LocalHospital
import androidx.compose.material.icons.filled.MedicalServices
import androidx.compose.material.icons.filled.Medication
import androidx.compose.material.icons.filled.NotificationsActive
import androidx.compose.material.icons.filled.SupportAgent
import androidx.compose.material.icons.filled.OpenInNew
import androidx.compose.material.icons.filled.Payments
import androidx.compose.material.icons.filled.Pets
import androidx.compose.material.icons.filled.Photo
import androidx.compose.material.icons.filled.ReceiptLong
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Schedule
import androidx.compose.material.icons.filled.Star
import androidx.compose.material.icons.filled.Vaccines
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Checkbox
import androidx.compose.material3.Divider
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.snapshotFlow
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.fragment.app.FragmentActivity
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.data.model.MedicalRecord
import com.christopheraldoo.petheal.data.model.MedicalRecordAmendmentSummary
import com.christopheraldoo.petheal.data.model.MedicalRecordAttachment
import com.christopheraldoo.petheal.data.model.PrivacyRequest
import com.christopheraldoo.petheal.ui.components.Dimens
import com.christopheraldoo.petheal.ui.components.OfflineCacheBanner
import com.christopheraldoo.petheal.ui.components.PaymentReceiptSheet
import com.christopheraldoo.petheal.ui.components.PetHealTopAppBar
import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.ErrorSoft
import com.christopheraldoo.petheal.ui.theme.ErrorStrong
import com.christopheraldoo.petheal.ui.theme.Info
import com.christopheraldoo.petheal.ui.theme.InfoSoft
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.OnPrimaryStrong
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.PrimaryDark
import com.christopheraldoo.petheal.ui.theme.PrimaryLight
import com.christopheraldoo.petheal.ui.theme.Surface
import com.christopheraldoo.petheal.ui.theme.SurfaceMuted
import com.christopheraldoo.petheal.ui.theme.SurfaceVariant
import com.christopheraldoo.petheal.ui.theme.Tertiary
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.WarningSoft
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import com.christopheraldoo.petheal.util.ThumbnailImage
import com.christopheraldoo.petheal.util.buildPhotoUrl
import com.christopheraldoo.petheal.util.formatDateSafe
import com.christopheraldoo.petheal.util.formatRupiah
import com.christopheraldoo.petheal.util.formatRupiahCompact
import com.christopheraldoo.petheal.util.MedicalRecordPdfResult
import com.christopheraldoo.petheal.util.BiometricLock
import com.christopheraldoo.petheal.ui.security.MedicalRecordLockViewModel
import com.christopheraldoo.petheal.util.saveOrOpenMedicalRecordPdf
import com.christopheraldoo.petheal.util.saveOrOpenPdf
import com.christopheraldoo.petheal.util.speciesLabelOf
import com.christopheraldoo.petheal.util.toExtraPaymentReceipt
import java.time.LocalDate
import java.time.LocalTime
import java.time.format.DateTimeFormatter
import java.util.Locale
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.service.MedicationReminderScheduler

@Composable
fun MedicalRecordsScreen(
    onNavigateBack: () -> Unit,
    onNavigateToRecordDetail: (Int) -> Unit,
    onBookAppointment: () -> Unit = {},
    onTabSelected: (com.christopheraldoo.petheal.ui.components.PetHealTab) -> Unit = {},
    viewModel: MedicalRecordsViewModel = hiltViewModel()
) {
    val state by viewModel.listState.collectAsStateLifecycleAware()
    val context = LocalContext.current
    val activity = context as? FragmentActivity

    // Satu sumber kebenaran untuk sesi terbuka: dipakai bersama layar detail,
    // laboratorium, dan tautan notifikasi (audit SEC-03). Sebelumnya layar ini
    // memakai flag `remember` sendiri sehingga membuka kunci di layar detail
    // tidak berlaku di sini, dan sebaliknya.
    val lockViewModel: MedicalRecordLockViewModel = hiltViewModel()
    val sessionUnlocked by lockViewModel.unlocked.collectAsStateLifecycleAware()

    var unlockError by remember { mutableStateOf<String?>(null) }
    var promptAttempted by remember { mutableStateOf(false) }

    val locked = state.medicalRecordLockEnabled == true && !sessionUnlocked

    LaunchedEffect(Unit) {
        viewModel.loadRecords()
    }

    // Kegagalan verifikasi selalu dilaporkan; kunci tidak pernah dibuka tanpa
    // hasil autentikasi yang sukses.
    fun attemptUnlock() {
        unlockError = null
        val started = BiometricLock.prompt(
            activity = activity,
            onSuccess = {
                unlockError = null
                lockViewModel.onUnlocked()
            },
            onError = { message -> unlockError = message },
            onCancel = { unlockError = null },
            onAttemptFailed = { unlockError = "Sidik jari tidak dikenali. Coba lagi." }
        )

        if (!started && unlockError == null) {
            unlockError = "Verifikasi tidak dapat dimulai. Coba lagi."
        }
    }

    // Prompt otomatis hanya sekali per kunjungan layar. BiometricLock sendiri
    // menolak tampil bila Activity belum RESUMED, jadi tidak ada dialog yang
    // hilang tanpa pesan.
    LaunchedEffect(locked, state.medicalRecordLockEnabled) {
        if (locked && !promptAttempted) {
            promptAttempted = true
            attemptUnlock()
        }
        if (!locked) {
            promptAttempted = false
            unlockError = null
        }
    }

    if (state.medicalRecordLockEnabled == null) {
        MedicalRecordSkeletonList()
        return
    }

    if (locked) {
        MedicalRecordsLocked(
            onUnlock = { attemptUnlock() },
            errorMessage = unlockError
        )
        return
    }

    Surface(
        modifier = Modifier.fillMaxSize(),
        color = Brand.page
    ) {
        Box {
            when {
                state.isLoading -> {
                    MedicalRecordSkeletonList()
                }

                state.error != null -> {
                    MedicalRecordErrorState(
                        message = state.error ?: "Gagal memuat rekam medis",
                        onRetry = { viewModel.loadRecords(forceRefresh = true) }
                    )
                }

                // Arsip memang KOSONG ≠ filter yang tidak ketahuan. Empty
                // state generik hanya untuk kondisi records.isEmpty(); hasil
                // filter kosong tetap menampilkan hero + chip filter agar
                // pengguna bisa kembali ke "Semua".
                state.records.isEmpty() -> {
                    MedicalRecordEmptyState(
                        onNavigateBack = onNavigateBack,
                        onBookAppointment = onBookAppointment
                    )
                }

                else -> {
                    val today = LocalDate.now()
                    val filteredRecords = state.filteredRecords
                    val upcoming = state.filteredRecords.filter { record ->
                        parseLocalDate(record.nextVisitDate)?.let { !it.isBefore(today) } == true
                    }
                    val history = state.filteredRecords.filterNot { record -> upcoming.any { it.id == record.id } }
                    val pendingExtra = state.filteredRecords.count { it.extraPaymentStatus in listOf("unpaid", "pending", "partial") }
                    val totalCost = state.filteredRecords.sumOf { recordTotalCost(it) }

                    val listState = rememberLazyListState()

                    LaunchedEffect(listState, state.hasMore, state.isLoadingMore, state.currentPage) {
                        snapshotFlow {
                            listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: -1
                        }.collect { lastVisible ->
                            val totalItems = listState.layoutInfo.totalItemsCount
                            if (
                                state.hasMore &&
                                !state.isLoadingMore &&
                                totalItems > 0 &&
                                lastVisible >= totalItems - 3
                            ) {
                                viewModel.loadMoreRecords()
                            }
                        }
                    }

                    LazyColumn(
                        state = listState,
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(bottom = 132.dp)
                    ) {
                        item {
                            MedicalRecordListHero(
                                totalRecords = state.filteredRecords.size,
                                pendingExtra = pendingExtra,
                                totalCost = totalCost,
                                isRefreshing = state.isLoading,
                                onNavigateBack = onNavigateBack,
                                onRefresh = { viewModel.refreshRecords() }
                            )
                        }

                        if (state.isFromCache) {
                            item {
                                OfflineCacheBanner(
                                    cachedAtMillis = state.cachedAt,
                                    modifier = Modifier.padding(horizontal = 20.dp, vertical = 6.dp)
                                )
                            }
                        }

                    item {
                        FilterSection(
                            filters = viewModel.filterCategories,
                            selectedFilter = state.selectedFilter,
                            onFilterSelected = viewModel::setFilter,
                            labelFor = viewModel::filterLabel
                        )
                    }

                    if (filteredRecords.isEmpty()) {
                        // Kategori terpilih tidak punya hasil, tapi arsip ada:
                        // tawarkan aksi kontekstual, bukan empty state "belum
                        // pernah ke dokter".
                        item {
                            FilteredRecordsEmptyState(
                                filterLabel = viewModel.filterLabel(state.selectedFilter),
                                onShowAll = { viewModel.setFilter("all") }
                            )
                        }
                    }

                        if (upcoming.isNotEmpty()) {
                            item {
                                SectionHeader(
                                    title = "Kontrol berikutnya",
                                    count = upcoming.size
                                )
                            }

                            items(
                                items = upcoming,
                                key = { record -> record.id ?: record.hashCode() }
                            ) { record ->
                                MedicalRecordListCard(
                                    record = record,
                                    onClick = { record.id?.let(onNavigateToRecordDetail) }
                                )
                            }
                        }

                        if (history.isNotEmpty()) {
                            item {
                                SectionHeader(
                                    title = "Riwayat klinis",
                                    count = history.size
                                )
                            }

                            items(
                                items = history,
                                key = { record -> record.id ?: record.hashCode() }
                            ) { record ->
                                MedicalRecordListCard(
                                    record = record,
                                    onClick = { record.id?.let(onNavigateToRecordDetail) }
                                )
                            }
                        }

                        if (state.isLoadingMore) {
                            item {
                                Row(
                                    modifier = Modifier.fillMaxWidth().padding(vertical = 18.dp),
                                    horizontalArrangement = Arrangement.Center,
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    CircularProgressIndicator(
                                        modifier = Modifier.size(18.dp),
                                        strokeWidth = 2.dp,
                                        color = Brand.primary
                                    )
                                    Spacer(Modifier.width(8.dp))
                                    Text(
                                        "Memuat riwayat berikutnya...",
                                        fontSize = 12.sp,
                                        color = Brand.textSecondary
                                    )
                                }
                            }
                        }
                    }
                }
            }

            // ── Unified floating bottom nav (PHASE 9) ──────────────────
            com.christopheraldoo.petheal.ui.components.PetHealFloatingBottomNav(
                selected = com.christopheraldoo.petheal.ui.components.PetHealTab.Records,
                onSelect = onTabSelected,
                modifier = Modifier.align(Alignment.BottomCenter)
            )
        }
    }
}
@Composable
private fun MedicalRecordSkeletonList() {
    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(top = 36.dp, start = 20.dp, end = 20.dp, bottom = 132.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp)
    ) {
        item {
            Surface(shape = RoundedCornerShape(28.dp), color = Brand.primarySoft) {
                Column(Modifier.padding(20.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                    SkeletonBlock(0.45f, 28.dp)
                    SkeletonBlock(0.85f, 16.dp)
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        repeat(3) { SkeletonMetric(Modifier.weight(1f)) }
                    }
                }
            }
        }
        items(4) {
            Surface(shape = RoundedCornerShape(22.dp), color = Brand.card) {
                Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                    Box(Modifier.size(48.dp).clip(RoundedCornerShape(15.dp)).background(Brand.border))
                    Spacer(Modifier.size(12.dp))
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        SkeletonBlock(0.60f, 18.dp)
                        SkeletonBlock(0.90f, 13.dp)
                        SkeletonBlock(0.36f, 13.dp)
                    }
                }
            }
        }
    }
}
@Composable
internal fun SkeletonMetric(modifier: Modifier = Modifier) {
    Box(
        modifier = modifier
            .height(72.dp)
            .clip(RoundedCornerShape(18.dp))
            .background(Brand.border.copy(alpha = 0.65f))
    )
}
@Composable
internal fun SkeletonBlock(widthFraction: Float, height: Dp) {
    Box(
        modifier = Modifier
            .fillMaxWidth(widthFraction)
            .height(height)
            .clip(RoundedCornerShape(999.dp))
            .background(Brand.border.copy(alpha = 0.75f))
    )
}
@Composable
private fun MedicalRecordListHero(
    totalRecords: Int,
    pendingExtra: Int,
    totalCost: Double,
    isRefreshing: Boolean = false,
    onNavigateBack: () -> Unit,
    onRefresh: () -> Unit = {}
) {
    // Kepala halaman warna brand solid (tanpa gradasi).

    Box(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(bottomStart = 28.dp, bottomEnd = 28.dp))
            .background(Brand.primaryDeep)
    ) {        Box(
            modifier = Modifier
                .align(Alignment.BottomStart)
                .offset(x = (-56).dp, y = 56.dp)
                .size(160.dp)
                .clip(CircleShape)
                .background(Color.White.copy(alpha = 0.06f))
        )

        Column(
            modifier = Modifier
                .fillMaxWidth()
                .statusBarsPadding()
                .padding(start = 20.dp, end = 20.dp, top = 10.dp, bottom = 20.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween
            ) {
                HeroIconButton(
                    onClick = onNavigateBack,
                    icon = Icons.Filled.ArrowBack,
                    description = "Kembali"
                )
                // Fallback manual: muat ulang setelah payment sukses.
                // Cara utama tetap otomatis via MedicalRefreshManager.
                HeroIconButton(
                    onClick = onRefresh,
                    icon = Icons.Filled.Refresh,
                    description = "Muat ulang",
                    enabled = !isRefreshing,
                    isBusy = isRefreshing
                )
            }

            Spacer(Modifier.height(16.dp))

            Text(
                text = "Rekam Medis",
                color = Color.White,
                fontSize = 20.sp,
                fontWeight = FontWeight.Bold
            )
            Text(
                text = "Riwayat diagnosis, tindakan, dan biaya perawatan",
                color = Color.White.copy(alpha = 0.82f),
                fontSize = 12.sp,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis
            )

            Spacer(Modifier.height(16.dp))

            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                HeroStatCard(
                    title = "Rekam",
                    value = totalRecords.toString(),
                    modifier = Modifier.weight(1f)
                )
                HeroStatCard(
                    title = "Perlu aksi",
                    value = pendingExtra.toString(),
                    modifier = Modifier.weight(1f)
                )
                HeroStatCard(
                    title = "Total biaya",
                    value = formatRupiahCompact(totalCost),
                    modifier = Modifier.weight(1f)
                )
            }
        }
    }
}
/** Tombol bulat translusen di atas gradasi hero. */
@Composable
internal fun HeroIconButton(
    onClick: () -> Unit,
    icon: ImageVector,
    description: String,
    enabled: Boolean = true,
    isBusy: Boolean = false
) {
    Box(
        modifier = Modifier
            // 48dp = area sentuh minimum yang nyaman (sebelumnya 42dp).
            .size(Dimens.MinTouchTarget)
            .clip(CircleShape)
            .background(Color.White.copy(alpha = 0.18f))
            .clickable(enabled = enabled, onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
        if (isBusy) {
            CircularProgressIndicator(
                color = Color.White,
                strokeWidth = 2.dp,
                modifier = Modifier.size(18.dp)
            )
        } else {
            Icon(icon, contentDescription = description, tint = Color.White, modifier = Modifier.size(20.dp))
        }
    }
}
/** Angka ringkas di atas hero — bentuk sama dengan Beranda. */
@Composable
internal fun HeroStatCard(
    title: String,
    value: String,
    modifier: Modifier = Modifier
) {
    Column(
        modifier = modifier
            .clip(RoundedCornerShape(14.dp))
            .background(Color.White.copy(alpha = 0.16f))
            .padding(horizontal = 10.dp, vertical = 9.dp),
        verticalArrangement = Arrangement.spacedBy(2.dp)
    ) {
        Text(
            text = title,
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
            maxLines = 1,
            overflow = TextOverflow.Ellipsis
        )
    }
}
@Composable
private fun FilterSection(
    filters: List<String>,
    selectedFilter: String,
    onFilterSelected: (String) -> Unit,
    labelFor: (String) -> String = { it }
) {
    LazyRow(
        modifier = Modifier
            .fillMaxWidth()
            .padding(top = 14.dp, bottom = 2.dp),
        contentPadding = PaddingValues(horizontal = 20.dp),
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        items(filters) { filter ->
            val selected = filter == selectedFilter
            Surface(
                shape = RoundedCornerShape(999.dp),
                color = if (selected) Brand.primary else Brand.card,
                border = if (selected) null else BorderStroke(1.dp, Brand.border),
                modifier = Modifier
                    .heightIn(min = 36.dp)
                    .clip(RoundedCornerShape(999.dp))
                    .clickable { onFilterSelected(filter) }
            ) {
                Row(
                    modifier = Modifier.padding(horizontal = 14.dp, vertical = 8.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(6.dp)
                ) {
                    if (selected) {
                        Icon(
                            imageVector = Icons.Filled.CheckCircle,
                            contentDescription = null,
                            tint = Color.White,
                            modifier = Modifier.size(13.dp)
                        )
                    }
                    Text(
                        text = labelFor(filter),
                        color = if (selected) Color.White else Brand.textSecondary,
                        fontSize = 12.5.sp,
                        fontWeight = if (selected) FontWeight.SemiBold else FontWeight.Medium,
                        maxLines = 1
                    )
                }
            }
        }
    }
}
@Composable
private fun SectionHeader(title: String, count: Int) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 20.dp)
            .padding(top = 18.dp, bottom = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        Text(
            text = title,
            color = Brand.textPrimary,
            fontSize = 16.sp,
            fontWeight = FontWeight.Bold
        )
        if (count > 0) {
            Box(
                modifier = Modifier
                    .clip(RoundedCornerShape(999.dp))
                    .background(Brand.primarySoft)
                    .padding(horizontal = 7.dp, vertical = 2.dp)
            ) {
                Text(
                    text = count.toString(),
                    color = Brand.primaryDeep,
                    fontSize = 10.5.sp,
                    fontWeight = FontWeight.Bold
                )
            }
        }
    }
}
@Composable
private fun MedicalRecordListCard(
    record: MedicalRecord,
    onClick: () -> Unit
) {
    val pet = record.booking?.pet ?: record.pet
    val doctor = record.booking?.doctor ?: record.doctor
    val nextVisit = parseLocalDate(record.nextVisitDate)
    val createdDate = formatDateSafe(record.createdAt, "dd MMM yyyy")
    val totalCost = recordTotalCost(record)
    val extraStatus = record.extraPaymentStatus ?: "not_required"
    val statusPalette = paymentPalette(extraStatus)

    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 20.dp, vertical = 6.dp)
            .clip(RoundedCornerShape(22.dp))
            .clickable(onClick = onClick),
        shape = RoundedCornerShape(22.dp),
        color = Brand.card,
        shadowElevation = 2.dp
    ) {
        Column(
            modifier = Modifier.padding(14.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.spacedBy(12.dp),
                verticalAlignment = Alignment.Top
            ) {
                Box(
                    modifier = Modifier
                        .size(48.dp)
                        .clip(RoundedCornerShape(15.dp))
                        .background(Brand.primarySoft),
                    contentAlignment = Alignment.Center
                ) {
                    if (!pet?.photo.isNullOrBlank()) {
                        ThumbnailImage(
                            model = buildPhotoUrl(pet?.photo),
                            contentDescription = pet?.name,
                            modifier = Modifier
                                .fillMaxSize()
                                .clip(RoundedCornerShape(15.dp))
                        )
                    } else {
                        Icon(
                            imageVector = Icons.Filled.Pets,
                            contentDescription = null,
                            tint = Brand.primary,
                            modifier = Modifier.size(24.dp)
                        )
                    }
                }

                Column(
                    modifier = Modifier.weight(1f),
                    verticalArrangement = Arrangement.spacedBy(1.dp)
                ) {
                    Text(
                        text = pet?.name ?: "Rekam hewan",
                        color = Brand.textPrimary,
                        fontSize = 14.5.sp,
                        fontWeight = FontWeight.Bold,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    Text(
                        text = doctor?.name?.let { "Ditangani oleh $it" } ?: "Rekam dokter hewan",
                        color = Brand.textSecondary,
                        fontSize = 11.5.sp,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    // MULTI-CLINIC: nama klinik penerbit. Tanpa label ini
                    // pasien tidak bisa membedakan rekam dari klinik mana.
                    record.clinic?.name?.takeIf { it.isNotBlank() }?.let { clinicName ->
                        Text(
                            text = clinicName,
                            color = Brand.primaryDeep,
                            fontSize = 11.sp,
                            fontWeight = FontWeight.Medium,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )
                    }
                }

                PaymentStatusChip(
                    label = paymentStatusLabel(extraStatus),
                    accent = statusPalette.first,
                    background = statusPalette.second
                )
            }

            Text(
                text = record.diagnosis?.takeIf { it.isNotBlank() } ?: "Konsultasi umum",
                color = Brand.textPrimary,
                fontSize = 13.5.sp,
                lineHeight = 19.sp,
                fontWeight = FontWeight.SemiBold,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis
            )

            if (!record.treatment.isNullOrBlank()) {
                Text(
                    text = record.treatment.orEmpty(),
                    color = Brand.textSecondary,
                    fontSize = 12.sp,
                    lineHeight = 17.sp,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
            }

            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                InlineInfo(
                    icon = Icons.Filled.ReceiptLong,
                    text = formatRupiahCompact(totalCost)
                )
                InlineInfo(
                    icon = if (nextVisit != null) Icons.Filled.CalendarMonth else Icons.Filled.Schedule,
                    text = if (nextVisit != null) {
                        "Kontrol " + nextVisit.format(DateTimeFormatter.ofPattern("d MMM", Locale("id", "ID")))
                    } else {
                        createdDate
                    }
                )
                Spacer(modifier = Modifier.weight(1f))
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        text = "Lihat detail",
                        color = Brand.primaryDeep,
                        fontSize = 12.sp,
                        fontWeight = FontWeight.SemiBold
                    )
                    Icon(
                        imageVector = Icons.Filled.ChevronRight,
                        contentDescription = null,
                        tint = Brand.primaryDeep,
                        modifier = Modifier.size(15.dp)
                    )
                }
            }
        }
    }
}
/** Chip kecil (biaya / tanggal) di dalam kartu rekam. */
@Composable
private fun InlineInfo(icon: ImageVector, text: String) {
    Row(
        modifier = Modifier
            .clip(RoundedCornerShape(999.dp))
            .background(Brand.primarySoft.copy(alpha = 0.7f))
            .padding(horizontal = 9.dp, vertical = 5.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(4.dp)
    ) {
        Icon(icon, contentDescription = null, tint = Brand.primaryDeep, modifier = Modifier.size(12.dp))
        Text(
            text = text,
            color = Brand.primaryDeep,
            fontSize = 10.5.sp,
            fontWeight = FontWeight.SemiBold,
            maxLines = 1
        )
    }
}
@Composable
internal fun PaymentStatusChip(
    label: String,
    accent: Color,
    background: Color
) {
    Surface(
        shape = RoundedCornerShape(999.dp),
        color = background,
        border = BorderStroke(1.dp, accent.copy(alpha = 0.18f))
    ) {
        Text(
            text = label,
            modifier = Modifier.padding(horizontal = 12.dp, vertical = 7.dp),
            color = accent,
            fontSize = 11.sp,
            fontWeight = FontWeight.SemiBold
        )
    }
}
/**
 * Empty state KONTEKSTUAL untuk filter yang tidak menghasilkan apa pun.
 * Arsip sebenarnya ada — chip filter tetap tampil di atas, jadi pengguna
 * bisa langsung kembali ke "Semua". Jangan pakai empty state generik
 * "Belum ada rekam medis" di sini karena itu informasi yang salah.
 */
@Composable
private fun FilteredRecordsEmptyState(
    filterLabel: String,
    onShowAll: () -> Unit
) {
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .padding(vertical = 32.dp, horizontal = 28.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Box(
            modifier = Modifier
                .size(64.dp)
                .clip(RoundedCornerShape(20.dp))
                .background(Brand.primarySoft),
            contentAlignment = Alignment.Center
        ) {
            Icon(Icons.Filled.FilterAlt, contentDescription = null, tint = Brand.primary, modifier = Modifier.size(30.dp))
        }
        Text(
            text = "Tidak ada rekam medis untuk \u201C$filterLabel\u201D",
            color = Brand.textPrimary,
            fontSize = 16.sp,
            fontWeight = FontWeight.SemiBold,
            textAlign = TextAlign.Center
        )
        Text(
            text = "Rekam medis dengan kategori lain tetap tersimpan di arsip Anda.",
            color = Brand.textSecondary,
            fontSize = 13.sp,
            lineHeight = 20.sp,
            textAlign = TextAlign.Center
        )
        OutlinedButton(
            onClick = onShowAll,
            shape = RoundedCornerShape(14.dp),
            colors = ButtonDefaults.outlinedButtonColors(contentColor = Brand.primary)
        ) {
            Text("Lihat Semua Rekam Medis", fontWeight = FontWeight.SemiBold)
        }
    }
}
@Composable
private fun MedicalRecordEmptyState(
    onNavigateBack: () -> Unit,
    onBookAppointment: () -> Unit
) {
    Column(modifier = Modifier.fillMaxSize()) {
        PetHealTopAppBar(
            title = "Rekam Medis",
            onNavigateBack = onNavigateBack
        )
        Box(
            modifier = Modifier
                .weight(1f)
                .fillMaxWidth()
                .padding(horizontal = 28.dp)
                .padding(bottom = 100.dp),
            contentAlignment = Alignment.Center
        ) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(14.dp)
        ) {
            Box(
                modifier = Modifier
                    .size(88.dp)
                    .clip(RoundedCornerShape(30.dp))
                    .background(Brand.primarySoft),
                contentAlignment = Alignment.Center
            ) {
                Icon(Icons.Filled.FolderShared, contentDescription = null, tint = Brand.primary, modifier = Modifier.size(42.dp))
            }

            Text(
                text = "Belum ada rekam medis",
                color = Brand.textPrimary,
                fontSize = 20.sp,
                fontWeight = FontWeight.Bold
            )
            Text(
                text = "Riwayat perawatan hewan akan tampil di sini setelah konsultasi selesai.",
                color = Brand.textSecondary,
                fontSize = 14.sp,
                lineHeight = 22.sp,
                textAlign = TextAlign.Center
            )
            Button(
                onClick = onBookAppointment,
                modifier = Modifier.heightIn(min = Dimens.MinTouchTarget),
                shape = RoundedCornerShape(14.dp),
                colors = ButtonDefaults.buttonColors(containerColor = Brand.primary, contentColor = Color.White)
            ) {
                Text("Buat Jadwal", fontWeight = FontWeight.SemiBold)
            }
            TextButton(onClick = onNavigateBack) {
                Text("Kembali ke Beranda", color = Brand.textSecondary, fontWeight = FontWeight.Medium)
            }
        }
        }
    }
}
@Composable
internal fun MedicalRecordErrorState(
    message: String,
    onRetry: () -> Unit,
    onBack: (() -> Unit)? = null
) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .padding(horizontal = 28.dp),
        contentAlignment = Alignment.Center
    ) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(14.dp)
        ) {
            Box(
                modifier = Modifier
                    .size(88.dp)
                    .clip(RoundedCornerShape(30.dp))
                    .background(Brand.roseSoft),
                contentAlignment = Alignment.Center
            ) {
                Icon(Icons.Filled.ErrorOutline, contentDescription = null, tint = Brand.rose, modifier = Modifier.size(42.dp))
            }

            Text(
                text = "Rekam medis tidak bisa dibuka",
                color = Brand.textPrimary,
                fontSize = 20.sp,
                fontWeight = FontWeight.Bold,
                textAlign = TextAlign.Center
            )
            Text(
                text = message,
                color = Brand.textSecondary,
                fontSize = 14.sp,
                lineHeight = 22.sp,
                textAlign = TextAlign.Center
            )

            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                OutlinedButton(
                    onClick = onRetry,
                    modifier = Modifier.heightIn(min = Dimens.MinTouchTarget),
                    shape = RoundedCornerShape(14.dp),
                    border = BorderStroke(1.dp, Brand.border)
                ) {
                    Text("Coba lagi", color = Brand.textPrimary, fontWeight = FontWeight.SemiBold)
                }
                if (onBack != null) {
                    Button(
                        onClick = onBack,
                        modifier = Modifier.heightIn(min = Dimens.MinTouchTarget),
                        shape = RoundedCornerShape(14.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = Brand.primary, contentColor = OnPrimaryStrong)
                    ) {
                        Text("Kembali", fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        }
    }
}
internal fun paymentPalette(status: String?): Pair<Color, Color> = when (status) {
    "paid" -> Brand.primaryDeep to Brand.primarySoft
    "partial" -> Brand.sky to Brand.skySoft
    "pending", "unpaid" -> Brand.amber to Brand.amberSoft
    "failed" -> Brand.rose to Brand.roseSoft
    else -> Brand.textSecondary to Brand.slateSoft
}
internal fun paymentStatusLabel(status: String?): String = when (status) {
    "paid" -> "Lunas"
    "partial" -> "Sebagian"
    "pending", "unpaid" -> "Menunggu"
    "failed" -> "Gagal"
    "not_required", null -> "Tanpa Biaya Tambahan"
    else -> status.replaceFirstChar { it.uppercase() }
}
internal fun recordTotalCost(record: MedicalRecord): Double {
    return record.totalMedicalCost
        ?: ((record.cost ?: 0.0) + (record.treatmentCost ?: 0.0) + (record.medicineCost ?: 0.0))
}
internal fun parseLocalDate(value: String?): LocalDate? {
    if (value.isNullOrBlank()) return null
    return try {
        LocalDate.parse(value.take(10))
    } catch (_: Exception) {
        null
    }
}
/**
 * Tirai kunci rekam medis. Bukan sekadar dialog: daftar rekam medis tidak
 * dirender sama sekali sebelum autentikasi berhasil, sehingga tidak ada data
 * yang sempat terlihat di belakang dialog.
 */
@Composable
private fun MedicalRecordsLocked(onUnlock: () -> Unit, errorMessage: String? = null) {
    Surface(modifier = Modifier.fillMaxSize(), color = Brand.page) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(horizontal = 32.dp),
            horizontalAlignment = androidx.compose.ui.Alignment.CenterHorizontally,
            verticalArrangement = androidx.compose.foundation.layout.Arrangement.Center
        ) {
            Box(
                modifier = Modifier
                    .size(72.dp)
                    .background(Primary.copy(alpha = 0.10f), RoundedCornerShape(24.dp)),
                contentAlignment = androidx.compose.ui.Alignment.Center
            ) {
                Icon(
                    Icons.Filled.Lock,
                    contentDescription = null,
                    tint = Primary,
                    modifier = Modifier.size(34.dp)
                )
            }
            Text(
                "Rekam medis terkunci",
                fontSize = 18.sp,
                fontWeight = FontWeight.Bold,
                color = OnBackground,
                textAlign = TextAlign.Center,
                modifier = Modifier.padding(top = 18.dp)
            )
            Text(
                "Buka dengan sidik jari atau PIN perangkat untuk melihat rekam medis hewan.",
                fontSize = 13.sp,
                lineHeight = 20.sp,
                color = TextSecondary,
                textAlign = TextAlign.Center,
                modifier = Modifier.padding(top = 8.dp)
            )
            if (!errorMessage.isNullOrBlank()) {
                Text(
                    errorMessage,
                    style = MaterialTheme.typography.bodySmall,
                    color = com.christopheraldoo.petheal.ui.theme.Brand.danger,
                    textAlign = TextAlign.Center,
                    modifier = Modifier
                        .padding(top = 10.dp)
                        .testTag("medical_records_lock_error")
                )
            }
            Button(
                onClick = onUnlock,
                modifier = Modifier.padding(top = 20.dp),
                colors = ButtonDefaults.buttonColors(containerColor = Primary)
            ) {
                Icon(Icons.Filled.Fingerprint, contentDescription = null, modifier = Modifier.size(18.dp))
                Text(
                    if (errorMessage.isNullOrBlank()) "Buka kunci" else "Coba lagi",
                    modifier = Modifier.padding(start = 8.dp)
                )
            }
        }
    }
}
