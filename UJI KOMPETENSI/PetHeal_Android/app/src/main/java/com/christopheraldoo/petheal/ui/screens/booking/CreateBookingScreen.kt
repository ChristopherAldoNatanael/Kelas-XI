package com.christopheraldoo.petheal.ui.screens.booking

import android.content.Intent
import android.provider.CalendarContract.Events as CalendarEntry
import android.net.Uri
import android.util.Log
import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material.icons.filled.Info
import androidx.compose.material3.*
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.compose.ui.platform.LocalLifecycleOwner
import kotlinx.coroutines.delay
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import coil.compose.AsyncImage
import coil.request.CachePolicy
import coil.request.ImageRequest
import com.christopheraldoo.petheal.data.model.Booking
import com.christopheraldoo.petheal.data.model.PaymentMethod
import com.christopheraldoo.petheal.ui.components.BookingDateRail
import com.christopheraldoo.petheal.ui.components.BookingShareData
import com.christopheraldoo.petheal.ui.components.BookingTimeSlots
import com.christopheraldoo.petheal.ui.components.ClinicHelpSheet
import com.christopheraldoo.petheal.ui.components.Dimens
import com.christopheraldoo.petheal.ui.components.EmptyBookingsState
import com.christopheraldoo.petheal.ui.components.PaymentReceiptSheet
import com.christopheraldoo.petheal.ui.components.SkeletonBookingList
import com.christopheraldoo.petheal.ui.components.shareBookingCard
import com.christopheraldoo.petheal.ui.screens.payment.toMidtransCodes
import com.christopheraldoo.petheal.ui.theme.AccentViolet
import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.Error
import com.christopheraldoo.petheal.ui.theme.ErrorSoft
import com.christopheraldoo.petheal.ui.theme.ErrorStrong
import com.christopheraldoo.petheal.ui.theme.InfoSoft
import com.christopheraldoo.petheal.ui.theme.InfoStrong
import com.christopheraldoo.petheal.ui.theme.Neutral
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.OnPrimaryStrong
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.OutlineStrong
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.PrimaryDark
import com.christopheraldoo.petheal.ui.theme.PrimaryLight
import com.christopheraldoo.petheal.ui.theme.Star
import com.christopheraldoo.petheal.ui.theme.Success
import com.christopheraldoo.petheal.ui.theme.SuccessDeep
import com.christopheraldoo.petheal.ui.theme.SuccessSoft
import com.christopheraldoo.petheal.ui.theme.Surface
import com.christopheraldoo.petheal.ui.theme.SurfaceMuted
import com.christopheraldoo.petheal.ui.theme.SurfaceVariant
import com.christopheraldoo.petheal.ui.theme.Tertiary
import com.christopheraldoo.petheal.ui.theme.TertiaryLight
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.TextTertiary
import com.christopheraldoo.petheal.ui.theme.WarningDeep
import com.christopheraldoo.petheal.ui.theme.WarningSoft
import com.christopheraldoo.petheal.ui.theme.WarningText
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import com.christopheraldoo.petheal.util.HapticFeedback
import com.christopheraldoo.petheal.util.buildPhotoUrl
import com.christopheraldoo.petheal.util.firstDoctorWorkingDate
import com.christopheraldoo.petheal.util.formatRupiah
import com.christopheraldoo.petheal.util.openWhatsApp
import com.christopheraldoo.petheal.util.isDoctorWorkingDay
import com.christopheraldoo.petheal.util.speciesLabelOf
import com.christopheraldoo.petheal.util.toCustomHoursDates
import com.christopheraldoo.petheal.util.toLeaveDates
import java.time.LocalDate
import java.time.LocalTime
import java.util.Calendar
import java.time.format.DateTimeFormatter
import java.util.Locale
import com.christopheraldoo.petheal.ui.theme.PetHealRadius
import com.christopheraldoo.petheal.ui.theme.Brand

// ══════════════════════════════════════════════════════════════════════════════
//  CREATE BOOKING SCREEN  ← matches the HTML design exactly
// ══════════════════════════════════════════════════════════════════════════════
@Composable

fun CreateBookingScreen(
    doctorId: Int,
    petId: Int,
    onNavigateBack: () -> Unit,
    onBookingCreated: (Int, Boolean, Double, String, Boolean) -> Unit,  // (bookingId, isDp, amount, midtransMethodsCsv, isCaregiver)
    medicalRecordId: Int? = null,
    onRequestOtherService: (clinicSlug: String?, petId: Int?) -> Unit = { _, _ -> },
    viewModel: BookingViewModel = hiltViewModel()
) {
    val state by viewModel.createState.collectAsStateLifecycleAware()
    val supportState by viewModel.supportState.collectAsStateLifecycleAware()
    var showHelpSheet by remember { mutableStateOf(false) }
    val bg      = Brand.page
    val surface = Brand.card
    val textPrimary   = OnBackground
    val textSecondary = TextSecondary
    val dividerColor  = Outline

    LaunchedEffect(Unit) {
        viewModel.loadCreateBookingData(doctorId, petId, medicalRecordId)
        // MULTI-CLINIC: klinik transaksi = klinik dokter yang dipilih di
        // langkah 2. Tanpa ini header X-Clinic-Slug masih menunjuk klinik
        // favorit dan booking ke klinik lain bisa ditolak server.
        viewModel.applySelectedClinicAsActive()
    }
    LaunchedEffect(state.isCreated) {
        val createdId = state.createdBookingId
        if (state.isCreated && createdId != null) {
            val amount = if (state.selectedPaymentType == "dp") state.dpAmount else state.totalAmount
            val isDp = state.selectedPaymentType == "dp"
            // Teruskan pilihan metode ke Midtrans agar Snap langsung membuka
            // metode tersebut. "" = daftar lengkap (perilaku lama).
            val methodsCsv = state.selectedPaymentMethod?.toMidtransCodes()?.joinToString(",").orEmpty()
            Log.d("CreateBooking", "Booking created: id=$createdId, isDp=$isDp, amount=$amount, methods=$methodsCsv")
            val isCaregiverBooking = state.pets
                .firstOrNull { it.id == state.selectedPetId }
                ?.isCaregiver == true
            viewModel.clearCreateState()
            onBookingCreated(createdId, isDp, amount, methodsCsv, isCaregiverBooking)
        }
    }

    // Layar ini adalah lanjutan langsung dari pemilihan dokter. Nomor langkah
    // memakai 3 sub-langkah milik halaman ini (layanan → jadwal → pembayaran),
    // bukan mengulang langkah hewan/klinik/dokter yang sudah selesai.
    val subStep = when {
        state.selectedServiceId == null -> 1
        state.selectedTime == null -> 2
        else -> 3
    }

    val canProceed = !state.isLoading && state.selectedPetId != null &&
        state.selectedServiceId != null && state.selectedTime != null &&
        state.selectedPaymentMethod != null && state.totalAmount > 0.0

    // Alasan CTA mati ditulis apa adanya; tombol abu-abu tanpa penjelasan
    // membuat user mengira aplikasi rusak.
    val missingSteps = buildList {
        if (state.selectedPetId == null) add("hewan")
        if (state.selectedServiceId == null) add("layanan")
        if (state.selectedTime == null) add("jam")
        if (state.selectedPaymentMethod == null) add("metode bayar")
    }.joinToString(", ")

    Box(Modifier.fillMaxSize().background(bg)) {
        Column(Modifier.fillMaxSize()) {

            // ── Sticky header + progress ──────────────────────────────
            Surface(
                color = bg.copy(alpha = 0.95f),
                shadowElevation = 0.dp,
                tonalElevation = 0.dp
            ) {
                Column(Modifier.fillMaxWidth()) {
                    Row(
                        Modifier.fillMaxWidth().statusBarsPadding().padding(horizontal = 8.dp).padding(top = 6.dp, bottom = 2.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Box(Modifier.size(48.dp).clip(CircleShape).clickable { onNavigateBack() }, contentAlignment = Alignment.Center) {
                            Icon(Icons.Filled.ArrowBack, "Kembali", tint = textPrimary, modifier = Modifier.size(24.dp))
                        }
                        Column(Modifier.weight(1f).padding(start = 2.dp)) {
                            Text("Detail kunjungan", fontSize = 17.sp, fontWeight = FontWeight.Bold, color = textPrimary)
                            Text(
                                "Langkah $subStep dari 3 · ${bookingStepLabel(subStep)}",
                                fontSize = 11.sp, color = textSecondary, fontWeight = FontWeight.Medium
                            )
                        }
                        TextButton(onClick = {
                            showHelpSheet = true
                            viewModel.loadSupportContact()
                        }) {
                            Icon(Icons.Filled.SupportAgent, null, tint = Brand.primary, modifier = Modifier.size(18.dp))
                            Spacer(Modifier.width(6.dp))
                            Text("Bantuan", color = Brand.primary, fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
                        }
                    }
                    // Langkah memakai pola yang sama dengan halaman sebelumnya
                    // (lingkaran bernomor + label), bukan garis progres yang
                    // berbeda gaya.
                    Row(
                        Modifier.fillMaxWidth().padding(start = 20.dp, end = 20.dp, bottom = 12.dp),
                        horizontalArrangement = Arrangement.spacedBy(6.dp)
                    ) {
                        repeat(3) { i ->
                            Box(
                                Modifier.weight(1f).height(4.dp).clip(RoundedCornerShape(2.dp))
                                    .background(if ((i + 1) <= subStep) Brand.primary else OutlineStrong)
                            )
                        }
                    }
                    Divider(color = dividerColor, thickness = 1.dp)
                }
            }

            // ── Scrollable content ────────────────────────────────────
            Column(
                Modifier
                    .weight(1f)
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 16.dp)
                    .padding(top = 16.dp, bottom = 210.dp),
                verticalArrangement = Arrangement.spacedBy(28.dp)
            ) {                // ── Doctor Info Card ───────────────────────────────────
                state.doctor?.let { doc ->
                    Surface(
                        shape = RoundedCornerShape(18.dp),
                        color = surface,
                        border = androidx.compose.foundation.BorderStroke(1.dp, dividerColor),
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Column {
                            Row(
                                Modifier.padding(12.dp),
                                verticalAlignment = Alignment.Top,
                                horizontalArrangement = Arrangement.spacedBy(12.dp)
                            ) {
                                Box(
                                    modifier = Modifier
                                        .size(48.dp)
                                        .clip(RoundedCornerShape(14.dp))
                                        .background(SuccessSoft),
                                    contentAlignment = Alignment.Center
                                ) {
                                    val createBookingPhoto = buildPhotoUrl(doc.photo)
                                    if (!createBookingPhoto.isNullOrBlank()) {
                                        val context = LocalContext.current
                                        var hasError by remember { mutableStateOf(false) }

                                        LaunchedEffect(createBookingPhoto) {
                                            Log.d(TAG, "Loading create booking doctor photo from URL: $createBookingPhoto")
                                        }
                                        if (!hasError) {
                                            AsyncImage(
                                                model = ImageRequest.Builder(context)
                                                    .data(createBookingPhoto)
                                                    .memoryCachePolicy(CachePolicy.ENABLED)
                                                    .diskCachePolicy(CachePolicy.ENABLED)
                                                    .memoryCacheKey(createBookingPhoto)
                                                    .diskCacheKey(createBookingPhoto)
                                                    .crossfade(200)
                                                    .build(),
                                                contentDescription = "Foto ${doc.name ?: "dokter"}",
                                                contentScale = ContentScale.Crop,
                                                modifier = Modifier.fillMaxSize().clip(RoundedCornerShape(14.dp)),
                                                onError = { state ->
                                                    Log.e(TAG, "Failed to load create booking doctor photo from: $createBookingPhoto, error: ${state.result.throwable.message}")
                                                    hasError = true
                                                },
                                                onSuccess = {
                                                    Log.d(TAG, "Successfully loaded create booking doctor photo from: $createBookingPhoto")
                                                }
                                            )
                                        } else {
                                            Icon(Icons.Filled.Person, null, tint = Brand.primary, modifier = Modifier.size(28.dp))
                                        }
                                    } else {
                                        Icon(Icons.Filled.Person, null, tint = Brand.primary, modifier = Modifier.size(28.dp))
                                    }
                                }

                                Column(modifier = Modifier.weight(1f)) {
                                    Text(
                                        doc.name ?: "–",
                                        fontSize = 15.sp,
                                        fontWeight = FontWeight.Bold,
                                        color = textPrimary,
                                        maxLines = 1,
                                        overflow = TextOverflow.Ellipsis
                                    )
                                    Spacer(Modifier.height(4.dp))
                                    Row(
                                        verticalAlignment = Alignment.CenterVertically,
                                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                                    ) {
                                        Surface(
                                            shape = RoundedCornerShape(6.dp),
                                            color = Brand.primary.copy(alpha = 0.10f)
                                        ) {
                                            Text(
                                                doc.specialization ?: "Dokter hewan",
                                                fontSize = 10.sp,
                                                fontWeight = FontWeight.SemiBold,
                                                color = Brand.primary,
                                                modifier = Modifier.padding(horizontal = 8.dp, vertical = 3.dp)
                                            )
                                        }
                                        val createAvg = doc.averageRating
                                        val createReviewTotal = doc.reviewsCount ?: 0
                                        if (createAvg != null && createAvg > 0) {
                                            Row(verticalAlignment = Alignment.CenterVertically) {
                                                Icon(Icons.Filled.Star, null, tint = Star, modifier = Modifier.size(13.dp))
                                                Spacer(Modifier.width(3.dp))
                                                Text(
                                                    "%.1f".format(createAvg) +
                                                        if (createReviewTotal > 0) " · " + if (createReviewTotal == 1) "1 ulasan" else "$createReviewTotal ulasan" else "",
                                                    fontSize = 11.sp, color = textSecondary, fontWeight = FontWeight.Medium
                                                )
                                            }
                                        }
                                    }
                                    doc.availableTime?.let { rawHours ->
                                        Spacer(Modifier.height(8.dp))
                                        Row(verticalAlignment = Alignment.CenterVertically) {
                                            Icon(
                                                Icons.Filled.CalendarMonth, null,
                                                tint = textSecondary, modifier = Modifier.size(14.dp)
                                            )
                                            Spacer(Modifier.width(5.dp))
                                            Text(
                                                formatScheduleHours(rawHours),
                                                fontSize = 11.sp, color = textSecondary, fontWeight = FontWeight.Medium
                                            )
                                        }
                                    }
                                }
                            }

                            // Tujuan transaksi dibaca sebagai satu baris kaki kartu,
                            // bukan ikon silang yang mengambang di antara alamat.
                            if (!state.clinicName.isNullOrBlank()) {
                                Divider(color = dividerColor, thickness = 0.7.dp)
                                Row(
                                    Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp),
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Icon(
                                        Icons.Filled.LocationOn, null,
                                        tint = Brand.primary, modifier = Modifier.size(15.dp)
                                    )
                                    Spacer(Modifier.width(8.dp))
                                    Column(Modifier.weight(1f)) {
                                        Text(
                                            state.clinicName ?: "",
                                            fontSize = 12.sp, fontWeight = FontWeight.SemiBold,
                                            color = textPrimary, maxLines = 1, overflow = TextOverflow.Ellipsis
                                        )
                                        if (!state.clinicAddress.isNullOrBlank()) {
                                            Text(
                                                state.clinicAddress ?: "",
                                                fontSize = 11.sp, color = textSecondary,
                                                maxLines = 1, overflow = TextOverflow.Ellipsis
                                            )
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                // ── Gagal memuat dokter: jelaskan + tawarkan retry ──────
                // Sebelumnya kegagalan ini hanya membuat kartu dokter hilang,
                // layanan kosong, dan CTA mati tanpa satu pun penjelasan —
                // user melihat layar yang "setengah jadi" tanpa jalan keluar.
                state.doctorError?.let { doctorError ->
                    Surface(
                        shape = RoundedCornerShape(16.dp),
                        color = ErrorSoft,
                        border = androidx.compose.foundation.BorderStroke(1.dp, Error.copy(alpha = 0.35f)),
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Column(
                            modifier = Modifier.padding(16.dp),
                            verticalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Icon(
                                    Icons.Filled.ErrorOutline, null,
                                    tint = Error, modifier = Modifier.size(18.dp)
                                )
                                Spacer(Modifier.width(8.dp))
                                Text(
                                    "Data dokter belum bisa dimuat",
                                    fontSize = 14.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = textPrimary
                                )
                            }
                            Text(
                                doctorError,
                                fontSize = 12.sp,
                                color = textSecondary,
                                lineHeight = 17.sp
                            )
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                Button(
                                    onClick = { viewModel.loadCreateBookingData(doctorId, petId, state.sourceMedicalRecordId) },
                                    shape = RoundedCornerShape(10.dp),
                                    colors = ButtonDefaults.buttonColors(
                                        containerColor = Brand.primary, contentColor = Color.White
                                    )
                                ) {
                                    Icon(Icons.Filled.Refresh, null, modifier = Modifier.size(16.dp))
                                    Spacer(Modifier.width(6.dp))
                                    Text("Coba Lagi", fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
                                }
                                TextButton(onClick = onNavigateBack) {
                                    Text("Pilih dokter lain", fontSize = 13.sp, color = textSecondary)
                                }
                            }
                        }
                    }
                }

                // ── Ringkasan hewan (bukan pilihan ulang) ────────────────
                // Hewan sudah dipilih di halaman sebelumnya. Menampilkan
                // deretan chip pilihan lagi membuat alur terasa berulang.
                val currentPet = state.pets.firstOrNull { it.id == state.selectedPetId }
                Card(
                    modifier = Modifier.fillMaxWidth(),
                    shape = RoundedCornerShape(14.dp),
                    colors = CardDefaults.cardColors(containerColor = surface),
                    border = BorderStroke(1.dp, dividerColor)
                ) {
                    Row(
                        Modifier.padding(horizontal = 14.dp, vertical = 10.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Icon(
                            Icons.Filled.Pets, null,
                            tint = Brand.primary, modifier = Modifier.size(18.dp)
                        )
                        Spacer(Modifier.width(10.dp))
                        Column(Modifier.weight(1f)) {
                            Text(
                                "Untuk ${currentPet?.name ?: "hewan ini"}",
                                fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = textPrimary,
                                maxLines = 1, overflow = TextOverflow.Ellipsis
                            )
                            currentPet?.species?.takeIf { it.isNotBlank() }?.let {
                                Text(
                                    speciesLabelOf(it), fontSize = 11.sp, color = textSecondary,
                                    fontWeight = FontWeight.Medium
                                )
                            }
                        }
                        TextButton(onClick = onNavigateBack) {
                            Text("Ubah", color = Brand.primary, fontWeight = FontWeight.SemiBold, fontSize = 12.sp)
                        }
                    }
                }

                // ── Section 2: Category Grid ───────────────────────────
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    CreateBookingSectionHeader(
                        title = "Pilih layanan",
                        subtitle = "Harga di bawah adalah tarif resmi klinik, bukan perkiraan."
                    )
                    if (state.services.isEmpty()) {
                        // Bedakan loading / gagal muat / memang kosong — dulu
                        // SEMUA kondisi tampil "Loading services..." sehingga
                        // kegagalan tidak pernah terlihat.
                        Column(
                            Modifier.fillMaxWidth().padding(vertical = 16.dp),
                            horizontalAlignment = Alignment.CenterHorizontally,
                            verticalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Text(
                                text = if (state.isLoading) "Memuat layanan..."
                                else state.servicesError
                                    ?: "Belum ada layanan yang tersedia di klinik ini.",
                                fontSize = 14.sp,
                                color = textSecondary,
                                textAlign = TextAlign.Center
                            )
                            if (!state.isLoading && state.servicesError != null) {
                                TextButton(onClick = { viewModel.loadCreateBookingData(doctorId, petId, state.sourceMedicalRecordId) }) {
                                    Text("Coba Lagi", color = Brand.primary, fontWeight = FontWeight.SemiBold)
                                }
                            }
                        }
                    } else {
                        val serviceRows = state.services.chunked(2)
                        serviceRows.forEachIndexed { rowIdx, rowServices ->
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                                rowServices.forEachIndexed { colIdx, service ->
                                    val selected = state.selectedServiceId == service.id
                                    val paletteIndex = (rowIdx * 2 + colIdx) % 4
                                    val (bgLight, _) = when (paletteIndex) {
                                        0 -> Pair(SuccessSoft, Success.copy(alpha = 0.13f))
                                        1 -> Pair(InfoSoft, InfoStrong.copy(alpha = 0.13f))
                                        2 -> Pair(WarningSoft, WarningDeep.copy(alpha = 0.13f))
                                        else -> Pair(ErrorSoft, ErrorStrong.copy(alpha = 0.13f))
                                    }
                                    Card(
                                        modifier = Modifier
                                            .weight(1f)
                                            .clip(RoundedCornerShape(16.dp))
                                            .clickable { viewModel.selectService(service) }
                                            .then(if (selected) Modifier.border(2.dp, Brand.primary, RoundedCornerShape(16.dp)) else Modifier),
                                        shape = RoundedCornerShape(16.dp),
                                        colors = CardDefaults.cardColors(
                                            containerColor = if (selected) Brand.primary.copy(alpha = 0.1f) else Brand.card
                                        ),
                                        elevation = CardDefaults.cardElevation(if (selected) 0.dp else 2.dp)
                                    ) {
                                        Box {
                                            Column(
                                                Modifier.padding(14.dp),
                                                verticalArrangement = Arrangement.spacedBy(8.dp)
                                            ) {
                                                Row(
                                                    Modifier.fillMaxWidth(),
                                                    horizontalArrangement = Arrangement.SpaceBetween,
                                                    verticalAlignment = Alignment.CenterVertically
                                                ) {
                                                    Box(
                                                        Modifier.size(40.dp).clip(RoundedCornerShape(12.dp)).background(bgLight),
                                                        contentAlignment = Alignment.Center
                                                    ) {
                                                        Icon(
                                                            Icons.Filled.MedicalServices, null,
                                                            tint = Brand.primary, modifier = Modifier.size(21.dp)
                                                        )
                                                    }
                                                    if (selected) {
                                                        Surface(
                                                            shape = RoundedCornerShape(6.dp),
                                                            color = Brand.primary
                                                        ) {
                                                            Text(
                                                                "DIPILIH",
                                                                fontSize = 8.sp,
                                                                fontWeight = FontWeight.Bold,
                                                                color = Color.White,
                                                                letterSpacing = 0.6.sp,
                                                                modifier = Modifier.padding(horizontal = 6.dp, vertical = 3.dp)
                                                            )
                                                        }
                                                    }
                                                }
                                                Text(
                                                    service.name ?: "Layanan",
                                                    fontSize = 14.sp,
                                                    fontWeight = FontWeight.Bold,
                                                    color = textPrimary,
                                                    lineHeight = 19.sp,
                                                    minLines = 2,
                                                    maxLines = 2,
                                                    overflow = TextOverflow.Ellipsis
                                                )
                                                Text(
                                                    service.description
                                                        ?: (service.category?.takeIf { it.isNotBlank() }
                                                            ?: "Layanan perawatan hewan"),
                                                    fontSize = 11.sp,
                                                    color = textSecondary,
                                                    lineHeight = 15.sp,
                                                    maxLines = 3,
                                                    overflow = TextOverflow.Ellipsis
                                                )
                                                Divider(color = dividerColor, thickness = 0.6.dp)
                                                Text(
                                                    formatRupiah(service.price ?: 0.0),
                                                    fontSize = 13.sp,
                                                    fontWeight = FontWeight.ExtraBold,
                                                    color = if (selected) Brand.primary else textPrimary
                                                )
                                            }
                                        }
                                    }
                                }
                                repeat(2 - rowServices.size) { Box(modifier = Modifier.weight(1f)) }
                            }
                        }
                    }

                    // Layanan khusus / kontrol tidak selalu ada di katalog.
                    // Ini membuka pengajuan, BUKAN membuat booking langsung.
                    Surface(
                        shape = RoundedCornerShape(16.dp),
                        color = Brand.card,
                        border = androidx.compose.foundation.BorderStroke(1.dp, dividerColor),
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Row(
                            Modifier.padding(horizontal = 14.dp, vertical = 12.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(12.dp)
                        ) {
                            Icon(Icons.Filled.SupportAgent, null, tint = Brand.primary, modifier = Modifier.size(22.dp))
                            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                                Text("Tidak menemukan layanan yang cocok?", fontSize = 13.sp, fontWeight = FontWeight.Bold, color = textPrimary)
                                Text(
                                    "Ajukan permintaan layanan — klinik akan meninjau dan mengirim penawaran.",
                                    fontSize = 11.sp,
                                    color = textSecondary,
                                    lineHeight = 16.sp
                                )
                            }
                            TextButton(onClick = { onRequestOtherService(state.clinicSlug, state.selectedPetId) }) {
                                Text("Ajukan", color = Brand.primary, fontWeight = FontWeight.Bold, fontSize = 12.sp)
                            }
                        }
                    }
                }

                // ── Section 3: Date picker ─────────────────────────────
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                        CreateBookingSectionHeader(
                            title = "Pilih tanggal",
                            subtitle = "Hari libur dokter otomatis tidak bisa dipilih."
                        )
                        Text(
                            state.selectedDate.format(DateTimeFormatter.ofPattern("MMMM yyyy", Locale("id", "ID"))),
                            fontSize = 13.sp,
                            fontWeight = FontWeight.Bold,
                            color = Brand.primary
                        )
                    }
                    BookingDateRail(
                        selectedDate = state.selectedDate,
                        availableDays = state.doctor?.availableDays,
                        onDateSelected = { viewModel.selectDate(it, doctorId) },
                        leaveDates = state.doctor?.scheduleExceptions.toLeaveDates(),
                        extraWorkingDates = state.doctor?.scheduleExceptions.toCustomHoursDates()
                    )
                }

                // ── Section 4: Time slots ──────────────────────────────
                Column(verticalArrangement = Arrangement.spacedBy(16.dp)) {
                    CreateBookingSectionHeader(
                        title = "Waktu tersedia",
                        subtitle = null
                    )

                    BookingTimeSlots(
                        slots = state.slots,
                        selectedTime = state.selectedTime,
                        isLoading = state.isSlotsLoading,
                        error = state.slotsError,
                        isWorkingDay = isDoctorWorkingDay(
                            availableDays = state.doctor?.availableDays,
                            date = state.selectedDate
                        ),
                        onRetry = { viewModel.retrySlots(doctorId) },
                        onSelect = { viewModel.selectTime(it) },
                        date = state.selectedDate,
                        slotMeta = state.slotMeta
                    )
                }

                // ── Section 5: Payment Method ──────────────────────────────
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    CreateBookingSectionHeader(
                        title = "Metode pembayaran",
                        subtitle = "Pilih satu. Midtrans akan membuka metode ini saat membayar."
                    )

                    if (state.paymentMethods.isEmpty()) {
                        // Sama seperti layanan: gagal muat ≠ memuat selamanya.
                        Column(
                            Modifier.fillMaxWidth().padding(vertical = 20.dp),
                            horizontalAlignment = Alignment.CenterHorizontally,
                            verticalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Text(
                                text = if (state.isLoading) "Memuat metode pembayaran..."
                                else state.paymentMethodsError
                                    ?: state.clinicName?.let {
                                        "Metode pembayaran $it belum tersedia. Hubungi klinik tujuan."
                                    } ?: "Metode pembayaran belum tersedia. Hubungi klinik tujuan.",
                                fontSize = 14.sp,
                                color = textSecondary,
                                textAlign = TextAlign.Center
                            )
                            if (!state.isLoading && state.paymentMethodsError != null) {
                                TextButton(onClick = { viewModel.loadCreateBookingData(doctorId, petId, state.sourceMedicalRecordId) }) {
                                    Text("Coba Lagi", color = Brand.primary, fontWeight = FontWeight.SemiBold)
                                }
                            }
                        }
                    } else {
                        // Group payment methods by type
                        val qrisMethods = state.paymentMethods.filter { it.type == "qris" }
                        val bankMethods = state.paymentMethods.filter { it.type == "bank" }
                        val ewalletMethods = state.paymentMethods.filter { it.type == "ewallet" }

                        // QRIS
                        if (qrisMethods.isNotEmpty()) {
                            PaymentMethodGroup("QRIS", qrisMethods, state.selectedPaymentMethod, surface, textPrimary, textSecondary, Brand.primary) {
                                viewModel.selectPaymentMethod(it)
                            }
                        }

                        // Bank
                        if (bankMethods.isNotEmpty()) {
                            PaymentMethodGroup("Bank Transfer", bankMethods, state.selectedPaymentMethod, surface, textPrimary, textSecondary, InfoStrong) {
                                viewModel.selectPaymentMethod(it)
                            }
                        }

                        // E-Wallet
                        if (ewalletMethods.isNotEmpty()) {
                            PaymentMethodGroup("E-Wallet", ewalletMethods, state.selectedPaymentMethod, surface, textPrimary, textSecondary, AccentViolet) {
                                viewModel.selectPaymentMethod(it)
                            }
                        }
                    }
                    // Konfirmasi: Midtrans langsung membuka metode terpilih.
                    state.selectedPaymentMethod?.let { chosen ->
                        Card(
                            shape = RoundedCornerShape(12.dp),
                            colors = CardDefaults.cardColors(containerColor = Brand.primary.copy(alpha = 0.08f))
                        ) {
                            Row(
                                Modifier.padding(12.dp),
                                horizontalArrangement = Arrangement.spacedBy(8.dp),
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Icon(Icons.Filled.CheckCircle, null, tint = Brand.primary, modifier = Modifier.size(18.dp))
                                Text(
                                    "Saat bayar, Midtrans langsung membuka ${chosen.name ?: "metode ini"}.",
                                    fontSize = 12.sp, color = textSecondary
                                )
                            }
                        }
                    }
                }

                // ── Section 6: Payment Type (DP/Full) ──────────────────────────────
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    CreateBookingSectionHeader(
                        title = "Tipe pembayaran",
                        subtitle = "Bayar penuh sekarang, atau DP 50% untuk mengunci jadwal."
                    )
                    
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                        // Full Payment Option
                        val isFullSelected = state.selectedPaymentType == "full"
                        Card(
                            modifier = Modifier
                                .weight(1f)
                                .clip(RoundedCornerShape(16.dp))
                                .clickable { viewModel.selectPaymentType("full") }
                                .then(if (isFullSelected) Modifier.border(2.dp, Brand.primary, RoundedCornerShape(16.dp)) else Modifier),
                            shape = RoundedCornerShape(16.dp),
                            colors = CardDefaults.cardColors(
                                containerColor = if (isFullSelected) Brand.primary.copy(alpha = 0.1f) else surface
                            ),
                            elevation = CardDefaults.cardElevation(if (isFullSelected) 0.dp else 2.dp)
                        ) {
                            Column(
                                Modifier.padding(16.dp),
                                horizontalAlignment = Alignment.CenterHorizontally,
                                verticalArrangement = Arrangement.spacedBy(8.dp)
                            ) {
                                Icon(
                                    Icons.Filled.Payment,
                                    contentDescription = null,
                                    tint = if (isFullSelected) Brand.primary else textSecondary,
                                    modifier = Modifier.size(32.dp)
                                )
                                Text(
                                    "Bayar penuh",
                                    fontSize = 14.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = textPrimary
                                )
                                Text(
                                    formatRupiah(state.totalAmount),
                                    fontSize = 16.sp,
                                    fontWeight = FontWeight.ExtraBold,
                                    color = if (isFullSelected) Brand.primary else textPrimary
                                )
                                Text(
                                    "Sekali bayar",
                                    fontSize = 10.sp,
                                    color = textSecondary
                                )
                                if (isFullSelected) {
                                    Icon(
                                        Icons.Filled.CheckCircle,
                                        contentDescription = null,
                                        tint = Brand.primary,
                                        modifier = Modifier.size(20.dp)
                                    )
                                }
                            }
                        }
                        
                        // DP Option
                        val isDpSelected = state.selectedPaymentType == "dp"
                        Card(
                            modifier = Modifier
                                .weight(1f)
                                .clip(RoundedCornerShape(16.dp))
                                .clickable { viewModel.selectPaymentType("dp") }
                                .then(if (isDpSelected) Modifier.border(2.dp, Tertiary, RoundedCornerShape(16.dp)) else Modifier),
                            shape = RoundedCornerShape(16.dp),
                            colors = CardDefaults.cardColors(
                                containerColor = if (isDpSelected) Tertiary.copy(alpha = 0.1f) else surface
                            ),
                            elevation = CardDefaults.cardElevation(if (isDpSelected) 0.dp else 2.dp)
                        ) {
                            Column(
                                Modifier.padding(16.dp),
                                horizontalAlignment = Alignment.CenterHorizontally,
                                verticalArrangement = Arrangement.spacedBy(8.dp)
                            ) {
                                Icon(
                                    Icons.Filled.Savings,
                                    contentDescription = null,
                                    tint = if (isDpSelected) Tertiary else textSecondary,
                                    modifier = Modifier.size(32.dp)
                                )
                                Text(
                                    "DP 50%",
                                    fontSize = 14.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = textPrimary
                                )
                                Text(
                                    formatRupiah(state.dpAmount),
                                    fontSize = 16.sp,
                                    fontWeight = FontWeight.ExtraBold,
                                    color = if (isDpSelected) Tertiary else textPrimary
                                )
                                Text(
                                    "Sisa dibayar di klinik",
                                    fontSize = 10.sp,
                                    color = textSecondary
                                )
                                if (isDpSelected) {
                                    Icon(
                                        Icons.Filled.CheckCircle,
                                        contentDescription = null,
                                        tint = Tertiary,
                                        modifier = Modifier.size(20.dp)
                                    )
                                }
                            }
                        }
                    }
                    
                    // Info text
                    Card(
                        shape = RoundedCornerShape(12.dp),
                        colors = CardDefaults.cardColors(containerColor = Brand.primary.copy(alpha = 0.08f))
                    ) {
                        Row(
                            Modifier.padding(12.dp),
                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Icon(
                                Icons.Filled.Info,
                                contentDescription = null,
                                tint = Brand.primary,
                                modifier = Modifier.size(18.dp)
                            )
                            Text(
                                if (state.selectedPaymentType == "dp")
                                    "Uang muka 50% dibayar sekarang, sisanya dibayar kemudian"
                                else
                                    "Pelunasan dibayar sekarang untuk mengunci jadwal",
                                fontSize = 12.sp,
                                color = textSecondary
                            )
                        }
                    }
                }

                // Error
                state.error?.let { createError -> ErrorBanner(createError) }
            }
        }

        // ── Sticky bottom bar ─────────────────────────────────────────
        // Opaque (bukan transparan): sebelumnya kartu layanan di belakangnya
        // menembus panel sehingga nominal terlihat dobel dan berantakan.
        Surface(
            modifier = Modifier.align(Alignment.BottomCenter).fillMaxWidth().navigationBarsPadding(),
            color = surface,
            shadowElevation = 12.dp
        ) {
            Column(Modifier.fillMaxWidth()) {
                Divider(color = dividerColor, thickness = 1.dp)
                Column(
                    Modifier.padding(horizontal = 16.dp, vertical = 12.dp).padding(bottom = 6.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    if (!state.clinicName.isNullOrBlank()) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Icon(
                                Icons.Filled.LocationOn, null,
                                tint = textSecondary, modifier = Modifier.size(13.dp)
                            )
                            Spacer(Modifier.width(5.dp))
                            Text(
                                "Tujuan: ${state.clinicName}",
                                fontSize = 11.sp,
                                fontWeight = FontWeight.Medium,
                                color = textSecondary,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                        }
                    }

                    state.services.firstOrNull { it.id == state.selectedServiceId }?.let { chosen ->
                        Text(
                            "Layanan: ${chosen.name ?: "—"}",
                            fontSize = 11.sp,
                            color = textSecondary,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )
                    }

                    Row(
                        Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                            Text(
                                "Dibayar sekarang",
                                fontSize = 12.sp,
                                color = textSecondary
                            )
                            Text(
                                if (state.selectedPaymentType == "dp") "DP 50% · sisa di klinik" else "Pelunasan penuh",
                                fontSize = 10.sp,
                                color = if (state.selectedPaymentType == "dp") Tertiary else textSecondary,
                                fontWeight = FontWeight.SemiBold
                            )
                        }
                        Text(
                            // Nominal 0 = belum tervalidasi backend.
                            if (state.totalAmount <= 0.0) "—"
                            else if (state.selectedPaymentType == "dp") formatRupiah(state.dpAmount)
                            else formatRupiah(state.totalAmount),
                            fontSize = 21.sp,
                            fontWeight = FontWeight.ExtraBold,
                            color = if (state.selectedPaymentType == "dp") Tertiary else textPrimary
                        )
                    }

                    if (!canProceed && missingSteps.isNotEmpty()) {
                        Text(
                            "Lengkapi dulu: $missingSteps",
                            fontSize = 11.sp,
                            color = textSecondary
                        )
                    }

                    Button(
                        onClick = { viewModel.createBooking(doctorId) },
                        modifier = Modifier.fillMaxWidth().heightIn(min = 54.dp),
                        shape = RoundedCornerShape(PetHealRadius.lg),
                        // isLoading WAJIB ikut: tanpa ini tombol tetap bisa
                        // ditekan saat permintaan berjalan (audit FUN-01).
                        enabled = BookingSubmitPolicy.isButtonEnabled(
                            canProceed = canProceed,
                            isLoading = state.isLoading,
                            isCreated = state.isCreated
                        ),
                        colors = ButtonDefaults.buttonColors(
                            containerColor = Brand.primary,
                            contentColor = Color.White,
                            disabledContainerColor = OutlineStrong.copy(alpha = 0.40f),
                            disabledContentColor = textSecondary
                        ),
                        elevation = ButtonDefaults.buttonElevation(defaultElevation = 4.dp, pressedElevation = 1.dp)
                    ) {
                        if (state.isLoading) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(22.dp), color = Color.White, strokeWidth = 2.5.dp
                            )
                        } else {
                            Text(
                                if (state.selectedPaymentType == "dp") "Lanjut & bayar DP" else "Lanjut ke pembayaran",
                                fontSize = 15.sp,
                                fontWeight = FontWeight.Bold
                            )
                            Spacer(Modifier.width(8.dp))
                            Icon(Icons.Filled.ArrowForward, null, modifier = Modifier.size(20.dp))
                        }
                    }
                }
            }
        }

        if (showHelpSheet) {
            ClinicHelpSheet(
                contact = supportState.contact,
                message = supportState.message,
                isLoading = supportState.isLoading,
                error = supportState.error,
                onRetry = { viewModel.loadSupportContact(forceRefresh = true) },
                onDismiss = { showHelpSheet = false }
            )
        }
    }
}

// ── Bagian header & util layar booking ───────────────────────────────────────

/** Label sub-langkah halaman Detail kunjungan. */
private fun bookingStepLabel(step: Int): String = when (step) {
    1 -> "Layanan"
    2 -> "Jadwal"
    else -> "Pembayaran"
}

/** "09:00:00 - 17:00:00" → "09.00 – 17.00" agar tidak terlihat seperti data mentah. */
private fun formatScheduleHours(raw: String): String =
    raw.trim()
        .replace(Regex("(\\d{2}:\\d{2}):\\d{2}"), "$1")
        .replace(" - ", " – ")
        .replace(":", ".")

/**
 * Header bagian seragam dengan halaman pemilihan dokter: lingkaran nomor,
 * judul, dan penjelasan satu baris. Step `null` untuk sub-bagian.
 */
@Composable
private fun CreateBookingSectionHeader(title: String, subtitle: String?) {
    Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
        Text(
            title,
            fontSize = 16.sp,
            fontWeight = FontWeight.Bold,
            color = OnBackground
        )
        subtitle?.let {
            Text(it, fontSize = 11.5.sp, color = TextSecondary, lineHeight = 16.sp)
        }
    }
}


// ── Error banner ───────────────────────────────────────────────────────────────
@Composable
fun ErrorBanner(message: String, onRetry: (() -> Unit)? = null) {
    Card(
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = ErrorStrong.copy(alpha = 0.1f))
    ) {
        Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            Icon(Icons.Filled.Warning, null, tint = ErrorStrong, modifier = Modifier.size(20.dp))
            Text(message, color = ErrorStrong, fontSize = 13.sp, modifier = Modifier.weight(1f))
            if (onRetry != null) {
                // Retry memakai mekanisme load yang sudah ada di ViewModel.
                TextButton(onClick = onRetry) {
                    Text("Coba Lagi", color = ErrorStrong, fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
                }
            }
        }
    }
}

// ── Payment method group ────────────────────────────────────────────────────────────
@Composable
internal fun PaymentMethodGroup(
    title: String,
    methods: List<PaymentMethod>,
    selectedMethod: PaymentMethod?,
    surface: Color,
    textPrimary: Color,
    textSecondary: Color,
    accentColor: Color,
    onSelect: (PaymentMethod) -> Unit
) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Text(
            title, fontSize = 12.sp,
            fontWeight = FontWeight.Bold, letterSpacing = 0.5.sp,
            color = accentColor
        )
        methods.forEach { method ->
            val selected = method.id == selectedMethod?.id
            Card(
                modifier = Modifier
                    .fillMaxWidth()
                    .clip(RoundedCornerShape(12.dp))
                    .clickable { onSelect(method) }
                    .then(if (selected) Modifier.border(2.dp, accentColor, RoundedCornerShape(12.dp)) else Modifier),
                shape = RoundedCornerShape(12.dp),
                colors = CardDefaults.cardColors(
                    containerColor = if (selected) accentColor.copy(alpha = 0.1f) else surface
                ),
                elevation = CardDefaults.cardElevation(if (selected) 0.dp else 1.dp)
            ) {
                Row(
                    Modifier
                        .fillMaxWidth()
                        .padding(12.dp),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Row(
                        horizontalArrangement = Arrangement.spacedBy(12.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        // Icon based on type
                        Box(
                            modifier = Modifier
                                .size(40.dp)
                                .clip(RoundedCornerShape(8.dp))
                                .background(accentColor.copy(alpha = 0.15f)),
                            contentAlignment = Alignment.Center
                        ) {
                            Icon(
                                imageVector = when (method.type) {
                                    "qris" -> Icons.Filled.QrCode
                                    "bank" -> Icons.Filled.AccountBalance
                                    "ewallet" -> Icons.Filled.AccountBalanceWallet
                                    else -> Icons.Filled.Payment
                                },
                                contentDescription = null,
                                tint = accentColor,
                                modifier = Modifier.size(20.dp)
                            )
                        }
                        Column {
                            Text(
                                method.name ?: "",
                                fontSize = 14.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = textPrimary
                            )
                            method.description?.let {
                                Text(
                                    it,
                                    fontSize = 11.sp,
                                    color = textSecondary
                                )
                            }
                        }
                    }
                    if (selected) {
                        Icon(
                            Icons.Filled.CheckCircle,
                            contentDescription = null,
                            tint = accentColor,
                            modifier = Modifier.size(24.dp)
                        )
                    }
                }
            }
        }
    }
}
