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

@Composable
fun BookingDetailScreen(
    bookingId: Int,
    onNavigateBack: () -> Unit,
    onNavigateToPayment: ((Int, Boolean, Double, Boolean, String) -> Unit)? = null, // bookingId, isDp, amount, isRemaining, methodsCsv
    onNavigateToMedicalRecord: ((Int) -> Unit)? = null,
    onNavigateToMedicalExtraPayment: ((Int, Int, Double) -> Unit)? = null,
    onBookReplacement: ((clinicSlug: String?, petId: Int?) -> Unit)? = null,
    onChatDoctor: ((bookingId: Int, doctorId: Int, petId: Int) -> Unit)? = null,
    viewModel: BookingViewModel = hiltViewModel()
) {
    val state by viewModel.detailState.collectAsStateLifecycleAware()
    // Daftar metode pembayaran dipakai sheet DP/pelunasan di layar ini.
    val paymentMethodsState by viewModel.listState.collectAsStateLifecycleAware()
    val bg      = Brand.page
    val surface = Brand.card
    val textPrimary   = OnBackground
    val textSecondary = TextSecondary
    val dividerColor  = Outline

    LaunchedEffect(bookingId) { viewModel.loadBookingDetail(bookingId) }
    LaunchedEffect(state.isCancelled) { if (state.isCancelled) onNavigateBack() }
    LaunchedEffect(state.isRescheduled) { if (state.isRescheduled) { viewModel.loadBookingDetail(bookingId, forceRefresh = true) } }

    var showCancelDialog by remember { mutableStateOf(false) }
    var showRescheduleDialog by remember { mutableStateOf(false) }
    var invoicePaymentBooking by remember { mutableStateOf<Booking?>(null) }
    var detailCashBooking by remember { mutableStateOf<Booking?>(null) }
    var showClinicReviewDialog by remember { mutableStateOf(false) }
    var clinicRating by remember { mutableStateOf(5) }
    var clinicReviewText by remember { mutableStateOf("") }

    LaunchedEffect(state.clinicReviewMessage) {
        if (state.clinicReviewMessage != null) {
            showClinicReviewDialog = false
            clinicReviewText = ""
        }
    }
    var cancelReason by remember { mutableStateOf("") }
    val cancelPaidAmount = (state.booking?.paidAmount ?: 0.0)
    val focusManager = LocalFocusManager.current

    // Jangan tutup dialog sebelum request benar-benar sukses. Kalau API
    // menolak (mis. 422/409), pilihan tanggal/jam pengguna tetap terlihat.
    LaunchedEffect(state.isRescheduled) {
        if (state.isRescheduled) showRescheduleDialog = false
    }

    LaunchedEffect(paymentMethodsState.payAtClinicMessage) {
        if (paymentMethodsState.payAtClinicMessage != null) detailCashBooking = null
    }

    if (showCancelDialog) {
        AlertDialog(
            onDismissRequest = { showCancelDialog = false },
            title = { Text("Batalkan Booking", fontWeight = FontWeight.Bold) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Text("Yakin ingin membatalkan janji temu ini?")
                    if (cancelPaidAmount > 0.0) {
                        Surface(
                            shape = RoundedCornerShape(12.dp),
                            color = WarningSoft,
                            modifier = Modifier.fillMaxWidth()
                        ) {
                            Column(
                                modifier = Modifier.padding(horizontal = 12.dp, vertical = 10.dp),
                                verticalArrangement = Arrangement.spacedBy(3.dp)
                            ) {
                                Text(
                                    "Booking ini sudah dibayar ${formatRupiah(cancelPaidAmount)}.",
                                    fontSize = 12.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = WarningText
                                )
                                Text(
                                    "Setelah dibatalkan, klinik akan memproses pengembalian dana. " +
                                        "Pastikan rekening pengembalian dana sudah diisi di Profil.",
                                    fontSize = 10.5.sp,
                                    lineHeight = 15.sp,
                                    color = WarningText.copy(alpha = 0.92f)
                                )
                            }
                        }
                    }
                    OutlinedTextField(
                        value = cancelReason,
                        onValueChange = { cancelReason = it },
                        placeholder = { Text("Alasan (opsional)") },
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(12.dp),
                        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Done),
                        keyboardActions = KeyboardActions(onDone = { focusManager.clearFocus() }),
                        colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = Brand.primary)
                    )
                }
            },
            confirmButton = {
                TextButton(
                    enabled = !state.isLoading,
                    onClick = { viewModel.cancelBooking(bookingId, cancelReason); showCancelDialog = false },
                    colors = ButtonDefaults.textButtonColors(contentColor = ErrorStrong)
                ) { Text("Batalkan Booking", fontWeight = FontWeight.Bold) }
            },
            dismissButton = {
                TextButton(onClick = { showCancelDialog = false }) { Text("Tetap Booking") }
            },
            containerColor = surface
        )
    }

    // Reschedule dialog
    if (showRescheduleDialog) {
        val rescheduleDoctorId = state.booking?.doctorId
        val initialDate = remember(rescheduleDoctorId) {
            firstDoctorWorkingDate(
                availableDays = state.booking?.doctor?.availableDays,
                from = LocalDate.now()
            ) ?: LocalDate.now()
        }
        var selectedDate by remember { mutableStateOf(initialDate) }
        var selectedTime by remember { mutableStateOf<String?>(null) }

        LaunchedEffect(selectedDate, rescheduleDoctorId) {
            selectedTime = null
            if (rescheduleDoctorId != null) {
                viewModel.loadRescheduleSlots(rescheduleDoctorId, selectedDate)
            }
        }

        // 409 artinya slot baru saja diambil orang lain. Muat ulang
        // ketersediaan tanpa menutup dialog agar pengguna bisa langsung
        // memilih jam pengganti.
        LaunchedEffect(state.rescheduleConflict, state.rescheduleUnavailable) {
            if ((state.rescheduleConflict || state.rescheduleUnavailable) && rescheduleDoctorId != null) {
                viewModel.loadRescheduleSlots(rescheduleDoctorId, selectedDate)
            }
        }

        val selectedTimeAvailable = selectedTime == null || state.rescheduleSlots.any {
            it.time == selectedTime && it.available
        }

        AlertDialog(
            onDismissRequest = { showRescheduleDialog = false },
            title = { Text("Jadwalkan Ulang Booking", fontWeight = FontWeight.Bold) },
            text = {
                Column(
                    modifier = Modifier
                        .heightIn(max = 440.dp)
                        .verticalScroll(rememberScrollState()),
                    verticalArrangement = Arrangement.spacedBy(14.dp)
                ) {
                    Text(
                        "Pilih tanggal dan jam baru. Slot yang tampil adalah ketersediaan terbaru dokter.",
                        fontSize = 12.sp,
                        color = textSecondary
                    )

                    BookingDateRail(
                        selectedDate = selectedDate,
                        availableDays = state.booking?.doctor?.availableDays,
                        onDateSelected = { selectedDate = it },
                        dayCount = 14,
                        leaveDates = state.booking?.doctor?.scheduleExceptions.toLeaveDates(),
                        extraWorkingDates = state.booking?.doctor?.scheduleExceptions.toCustomHoursDates()
                    )

                    BookingTimeSlots(
                        slots = state.rescheduleSlots,
                        selectedTime = selectedTime,
                        isLoading = state.isSlotsLoading,
                        error = state.rescheduleSlotsError,
                        isWorkingDay = isDoctorWorkingDay(
                            availableDays = state.booking?.doctor?.availableDays,
                            date = selectedDate
                        ),
                        onRetry = {
                            rescheduleDoctorId?.let {
                                viewModel.loadRescheduleSlots(it, selectedDate)
                            }
                        },
                        onSelect = {
                            selectedTime = it
                            viewModel.clearDetailError()
                        },
                        date = selectedDate,
                        slotMeta = state.rescheduleSlotMeta
                    )

                    state.error?.let { rescheduleError ->
                        Surface(
                            color = ErrorSoft,
                            shape = RoundedCornerShape(10.dp),
                            modifier = Modifier.fillMaxWidth()
                        ) {
                            Row(
                                modifier = Modifier.padding(10.dp),
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(8.dp)
                            ) {
                                Icon(
                                    Icons.Filled.Warning,
                                    contentDescription = null,
                                    tint = ErrorStrong,
                                    modifier = Modifier.size(18.dp)
                                )
                                Text(rescheduleError, color = ErrorStrong, fontSize = 12.sp)
                            }
                        }
                    }
                }
            },
            confirmButton = {
                TextButton(
                    enabled = !state.isLoading && !state.isSlotsLoading &&
                        selectedTime != null && selectedTimeAvailable,
                    onClick = {
                        viewModel.rescheduleBooking(
                            bookingId,
                            selectedDate.format(DateTimeFormatter.ISO_LOCAL_DATE),
                            selectedTime ?: return@TextButton
                        )
                    }
                ) { Text("Jadwalkan Ulang", fontWeight = FontWeight.Bold, color = Brand.primary) }
            },
            dismissButton = {
                TextButton(onClick = { showRescheduleDialog = false }) { Text("Batal") }
            },
            containerColor = surface
        )
    }

    Box(Modifier.fillMaxSize().background(bg)) {
        if (state.isLoading) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(color = Brand.primary)
            }
        } else if (state.booking == null) {
            // Error (or missing data) state with retry — never a blank screen.
            Column(
                Modifier.fillMaxSize().padding(24.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.Center
            ) {
                Text(
                    text = state.error ?: "Data booking tidak ditemukan.",
                    fontSize = 14.sp,
                    color = textSecondary,
                    textAlign = TextAlign.Center
                )
                Spacer(Modifier.height(16.dp))
                Button(
                    onClick = { viewModel.loadBookingDetail(bookingId, forceRefresh = true) },
                    colors = ButtonDefaults.buttonColors(containerColor = Brand.primary)
                ) { Text("Coba Lagi") }
                Spacer(Modifier.height(8.dp))
                TextButton(onClick = onNavigateBack) { Text("Kembali", color = textSecondary) }
            }
        } else {
            val booking = state.booking
            Column(Modifier.fillMaxSize().navigationBarsPadding().verticalScroll(rememberScrollState()).padding(bottom = 24.dp)) {                // Hero
                Box(Modifier.fillMaxWidth().height(220.dp)) {
                    val photo = buildPhotoUrl(booking?.doctor?.photo)
                    val context = LocalContext.current
                    var hasError by remember(photo) { mutableStateOf(false) }
                    
                    // Log URL for debugging
                    LaunchedEffect(photo) {
                        if (!photo.isNullOrBlank()) {
                            Log.d(TAG, "Loading booking detail hero photo from URL: $photo")
                        }
                    }
                      if (!photo.isNullOrBlank() && !hasError) {
                        AsyncImage(
                            model = ImageRequest.Builder(context)
                                .data(photo)
                                .memoryCachePolicy(CachePolicy.ENABLED)
                                .diskCachePolicy(CachePolicy.ENABLED)
                                .memoryCacheKey(photo)
                                .diskCacheKey(photo)
                                .size(800)
                                .crossfade(200)
                                .build(),
                            contentDescription = "Foto dokter",
                            modifier = Modifier.fillMaxSize(),
                            contentScale = ContentScale.Crop,
                            onError = { state ->
                                Log.e(TAG, "Failed to load booking detail hero photo from: $photo, error: ${state.result.throwable.message}")
                                hasError = true
                            },
                            onSuccess = {
                                Log.d(TAG, "Successfully loaded booking detail hero photo from: $photo")
                            }
                        )
                        Box(Modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Color.Transparent, bg.copy(alpha = 0.85f)), startY = 80f)))
                    } else {
                        Box(Modifier.fillMaxSize().background(SuccessSoft)) {
                            Icon(Icons.Filled.Person, null, tint = Brand.primary.copy(0.25f), modifier = Modifier.size(80.dp).align(Alignment.Center))
                        }
                    }
                    // Back
                    Box(
                        Modifier.statusBarsPadding().padding(top = 8.dp, start = 16.dp).size(40.dp).clip(CircleShape).background(Color.Black.copy(0.3f)).clickable { onNavigateBack() },
                        contentAlignment = Alignment.Center
                    ) { Icon(Icons.Filled.ArrowBack, "Kembali", tint = Color.White, modifier = Modifier.size(22.dp)) }

                    // Status badge
                    val statusColor = when (booking?.status?.lowercase()) {
                        "confirmed" -> Brand.primary; "pending" -> Tertiary
                        "cancelled" -> ErrorStrong; "completed" -> InfoStrong
                        else -> Neutral
                    }
                    Surface(
                        modifier = Modifier.align(Alignment.TopEnd).statusBarsPadding().padding(top = 12.dp, end = 16.dp),
                        shape = RoundedCornerShape(20.dp), color = statusColor.copy(alpha = 0.9f)
                    ) {
                        Text(
                            bookingStatusLabel(booking?.status),
                            color = Color.White, fontWeight = FontWeight.Bold, fontSize = 12.sp,
                            modifier = Modifier.padding(horizontal = 12.dp, vertical = 5.dp)
                        )
                    }
                }

                Column(Modifier.padding(24.dp), verticalArrangement = Arrangement.spacedBy(20.dp)) {
                    // Doctor info
                    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text(booking?.doctor?.name ?: "–", fontSize = 24.sp, fontWeight = FontWeight.Bold, color = textPrimary)
                        Text(booking?.doctor?.specialization ?: "Dokter hewan", fontSize = 15.sp, color = textSecondary)
                    }

                    // MULTI-CLINIC: klinik tempat janji temu ini berlangsung.
                    // Tanpa baris ini pasien yang berobat di beberapa klinik
                    // harus mengingat sendiri tujuan kedatangannya.
                    booking?.clinic?.name?.takeIf { it.isNotBlank() }?.let { clinicName ->
                        Surface(
                            shape = RoundedCornerShape(14.dp),
                            color = Brand.primary.copy(alpha = 0.08f),
                            modifier = Modifier.fillMaxWidth()
                        ) {
                            Row(
                                modifier = Modifier.padding(horizontal = 14.dp, vertical = 12.dp),
                                horizontalArrangement = Arrangement.spacedBy(10.dp),
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Icon(
                                    Icons.Filled.LocalHospital,
                                    contentDescription = null,
                                    tint = Brand.primary,
                                    modifier = Modifier.size(18.dp)
                                )
                                Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                                    Text(
                                        text = clinicName,
                                        fontSize = 14.sp,
                                        fontWeight = FontWeight.SemiBold,
                                        color = textPrimary,
                                        maxLines = 1,
                                        overflow = TextOverflow.Ellipsis
                                    )
                                    booking.clinic.address?.takeIf { it.isNotBlank() }?.let { address ->
                                        Text(
                                            text = address,
                                            fontSize = 12.sp,
                                            color = textSecondary,
                                            maxLines = 2,
                                            overflow = TextOverflow.Ellipsis
                                        )
                                    }
                                }
                            }
                        }
                    }

                    // ── Antrian hari ini ──────────────────────────────────
                    // Detail booking dulu tidak memuat antrean sama sekali,
                    // sehingga pasien yang membuka detail tidak menemukan
                    // tombol check-in. Blok ini menyatukan nomor, status,
                    // posisi, dan aksi check-in di satu tempat.
                    booking?.let { detailBooking ->
                        when {
                            detailBooking.queueNumber != null -> QueueStrip(
                                booking = detailBooking,
                                textSecondary = textSecondary
                            )

                            canCheckInNow(detailBooking) -> Column(
                                verticalArrangement = Arrangement.spacedBy(8.dp)
                            ) {
                                Button(
                                    onClick = {
                                        detailBooking.id?.let { viewModel.checkInBooking(it) }
                                    },
                                    enabled = !state.isCheckInLoading,
                                    modifier = Modifier.fillMaxWidth().height(52.dp),
                                    shape = RoundedCornerShape(14.dp),
                                    colors = ButtonDefaults.buttonColors(containerColor = Brand.primary)
                                ) {
                                    if (state.isCheckInLoading) {
                                        CircularProgressIndicator(
                                            modifier = Modifier.size(18.dp),
                                            color = Color.White,
                                            strokeWidth = 2.dp
                                        )
                                    } else {
                                        Icon(
                                            Icons.Filled.HowToReg,
                                            contentDescription = null,
                                            modifier = Modifier.size(20.dp)
                                        )
                                    }
                                    Spacer(Modifier.width(10.dp))
                                    Text(
                                        if (state.isCheckInLoading) {
                                            "Memproses check-in…"
                                        } else {
                                            "Check-in & ambil nomor antrian"
                                        },
                                        fontWeight = FontWeight.Bold,
                                        fontSize = 14.sp
                                    )
                                }
                                Text(
                                    "Check-in hanya bisa dilakukan pada hari jadwal.",
                                    fontSize = 11.sp,
                                    color = textSecondary
                                )
                            }

                            // Hanya booking hari ini yang masih pending yang
                            // diberi alasan; booking batal/selesai tidak
                            // menampilkan ajakan check-in yang menyesatkan.
                            isToday(detailBooking.bookingDate) &&
                                detailBooking.status?.trim()?.lowercase() == "pending" -> {
                                Surface(
                                    shape = RoundedCornerShape(12.dp),
                                    color = SurfaceVariant,
                                    modifier = Modifier.fillMaxWidth()
                                ) {
                                    Row(
                                        modifier = Modifier.padding(12.dp),
                                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                                        verticalAlignment = Alignment.CenterVertically
                                    ) {
                                        Icon(
                                            Icons.Filled.Info,
                                            contentDescription = null,
                                            tint = textSecondary,
                                            modifier = Modifier.size(16.dp)
                                        )
                                        Text(
                                            "Menunggu konfirmasi klinik sebelum bisa check-in.",
                                            fontSize = 12.sp,
                                            color = textSecondary
                                        )
                                    }
                                }
                            }
                        }
                    }

                    // Pesan hasil check-in (sukses / gagal) di layar detail.
                    (state.checkInMessage ?: state.checkInError)?.let { notice ->
                        val isCheckInError = state.checkInError != null
                        Surface(
                            shape = RoundedCornerShape(12.dp),
                            color = if (isCheckInError) ErrorSoft else SuccessSoft,
                            modifier = Modifier.fillMaxWidth()
                        ) {
                            Row(
                                modifier = Modifier.padding(12.dp),
                                horizontalArrangement = Arrangement.spacedBy(8.dp),
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Icon(
                                    if (isCheckInError) Icons.Filled.Warning else Icons.Filled.CheckCircle,
                                    contentDescription = null,
                                    tint = if (isCheckInError) ErrorStrong else Success,
                                    modifier = Modifier.size(18.dp)
                                )
                                Text(
                                    notice,
                                    fontSize = 12.sp,
                                    color = if (isCheckInError) ErrorStrong else Success,
                                    modifier = Modifier.weight(1f)
                                )
                                IconButton(
                                    onClick = viewModel::clearDetailCheckInNotice,
                                    modifier = Modifier.size(24.dp)
                                ) {
                                    Icon(
                                        Icons.Filled.Close,
                                        contentDescription = "Tutup pesan check-in",
                                        tint = if (isCheckInError) ErrorStrong else Success,
                                        modifier = Modifier.size(16.dp)
                                    )
                                }
                            }
                        }
                    }

                    // Detail cards
                    Text(
                        "Rincian Janji Temu",
                        fontSize = 15.sp,
                        fontWeight = FontWeight.Bold,
                        color = textPrimary
                    )
                    Surface(
                        shape = RoundedCornerShape(18.dp),
                        color = surface,
                        border = BorderStroke(1.dp, dividerColor.copy(alpha = 0.75f))
                    ) {
                        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                            DetailRow(Icons.Filled.Pets,         "Hewan", "${booking?.pet?.name} (${speciesLabelOf(booking?.pet?.species)})", textPrimary, textSecondary)
                            Divider(color = SurfaceMuted)
                            DetailRow(Icons.Filled.CalendarMonth,"Tanggal", formatBookingDetailDate(booking?.bookingDate), textPrimary, textSecondary)
                            Divider(color = SurfaceMuted)
                            DetailRow(Icons.Filled.Schedule,     "Jam", formatBookingDetailTime(booking?.bookingTime), textPrimary, textSecondary)
                            if (!booking?.notes.isNullOrBlank()) {
                                Divider(color = SurfaceMuted)
                                DetailRow(Icons.Filled.Notes, "Catatan", booking?.notes ?: "", textPrimary, textSecondary)
                            }
                            // Payment info
                            if (booking?.paymentMethodId != null || booking?.paymentType != null) {
                                Divider(color = SurfaceMuted)
                                DetailRow(
                                    if (booking.paymentType == "dp") Icons.Filled.Savings else Icons.Filled.Payment,
                                    "Pembayaran",
                                    if (booking.paymentType == "dp") "Uang muka (50%)" else "Bayar penuh",
                                    textPrimary,
                                    textSecondary
                                )
                            }
                            if (booking?.totalAmount != null && booking.totalAmount > 0) {
                                Divider(color = SurfaceMuted)
                                Row(
                                    Modifier.fillMaxWidth().padding(vertical = 4.dp),
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
                                        Box(Modifier.size(36.dp).clip(RoundedCornerShape(10.dp)).background(Brand.primary.copy(alpha = 0.1f)), contentAlignment = Alignment.Center) {
                                            Icon(Icons.Filled.AttachMoney, null, tint = Brand.primary, modifier = Modifier.size(20.dp))
                                        }
                                        Column {
                                            Text("Total Tagihan", fontSize = 11.sp, color = textSecondary)
                                            Text(
                                                formatRupiah(booking.totalAmount),
                                                fontSize = 14.sp,
                                                fontWeight = FontWeight.SemiBold,
                                                color = textPrimary
                                            )
                                        }
                                    }
                                    if (booking.paidAmount != null && booking.paidAmount > 0) {
                                        Surface(
                                            shape = RoundedCornerShape(8.dp),
                                            color = Brand.primary.copy(alpha = 0.1f)
                                        ) {
                                            Column(
                                                modifier = Modifier.padding(horizontal = 12.dp, vertical = 6.dp),
                                                horizontalAlignment = Alignment.End
                                            ) {
                                                Text("Terbayar", fontSize = 10.sp, color = textSecondary)
                                                Text(
                                                    formatRupiah(booking.paidAmount),
                                                    fontSize = 14.sp,
                                                    fontWeight = FontWeight.Bold,
                                                    color = Brand.primary
                                                )
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }

                    Card(
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(22.dp),
                        colors = CardDefaults.cardColors(containerColor = surface),
                        border = BorderStroke(1.dp, dividerColor)
                    ) {
                        Column(
                            modifier = Modifier.padding(18.dp),
                            verticalArrangement = Arrangement.spacedBy(14.dp)
                        ) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.Top
                            ) {
                                Column(
                                    modifier = Modifier.weight(1f),
                                    verticalArrangement = Arrangement.spacedBy(4.dp)
                                ) {
                                    Text("Rekam Medis", fontSize = 18.sp, fontWeight = FontWeight.Bold, color = textPrimary)
                                    Text(
                                        when {
                                            state.isMedicalRecordLoading -> "Checking diagnosis, treatment, and billing details..."
                                            state.medicalRecord == null -> "The medical record is not available for this booking yet."
                                            state.medicalRecord?.canViewFullRecord == true -> "Record is ready to review."
                                            else -> "Extra medical cost still needs to be settled."
                                        },
                                        fontSize = 12.sp,
                                        lineHeight = 18.sp,
                                        color = textSecondary
                                    )
                                }

                                val recordStatusColor = when {
                                    state.medicalRecord == null -> TextTertiary
                                    state.medicalRecord?.canViewFullRecord == true -> Success
                                    else -> Tertiary
                                }
                                Surface(
                                    shape = RoundedCornerShape(999.dp),
                                    color = recordStatusColor.copy(alpha = 0.12f),
                                    border = BorderStroke(1.dp, recordStatusColor.copy(alpha = 0.18f))
                                ) {
                                    Text(
                                        when {
                                            state.medicalRecord == null -> "Not Ready"
                                            state.medicalRecord?.canViewFullRecord == true -> "Available"
                                            else -> "Payment Needed"
                                        },
                                        color = recordStatusColor,
                                        fontSize = 11.sp,
                                        fontWeight = FontWeight.Bold,
                                        modifier = Modifier.padding(horizontal = 12.dp, vertical = 6.dp)
                                    )
                                }
                            }

                            state.medicalRecord?.let { record ->
                                val extraStatus = record.extraPaymentStatus ?: "not_required"
                                val extraAmount = record.extraPaymentAmount ?: 0.0
                                val treatmentCost = record.treatmentCost ?: 0.0
                                val medicineCost = record.medicineCost ?: 0.0
                                val bookingPaymentLabel = if (booking?.paymentStatus == "paid") "Paid" else (booking?.paymentStatus ?: "Pending")
                                val extraPaymentLabel = when (extraStatus) {
                                    "not_required" -> "Not Required"
                                    "paid" -> "Paid"
                                    "partial" -> "Partial"
                                    "pending", "unpaid" -> "Pending"
                                    else -> extraStatus.replaceFirstChar { it.uppercase() }
                                }

                                Row(
                                    modifier = Modifier.fillMaxWidth(),
                                    horizontalArrangement = Arrangement.spacedBy(10.dp)
                                ) {
                                    Surface(
                                        modifier = Modifier.weight(1f),
                                        shape = RoundedCornerShape(18.dp),
                                        color = Brand.primary.copy(alpha = 0.08f),
                                        border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.12f))
                                    ) {
                                        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                            Text("Pembayaran Booking", fontSize = 11.sp, color = textSecondary, fontWeight = FontWeight.Medium)
                                            Text(bookingPaymentLabel, fontSize = 15.sp, color = textPrimary, fontWeight = FontWeight.Bold)
                                        }
                                    }
                                    Surface(
                                        modifier = Modifier.weight(1f),
                                        shape = RoundedCornerShape(18.dp),
                                        color = when (extraStatus) {
                                            "paid", "not_required" -> SuccessSoft
                                            "partial", "pending", "unpaid" -> WarningSoft
                                            else -> SurfaceVariant
                                        },
                                        border = BorderStroke(
                                            1.dp,
                                            when (extraStatus) {
                                                "paid", "not_required" -> Success.copy(alpha = 0.30f)
                                                "partial", "pending", "unpaid" -> WarningSoft
                                                else -> dividerColor
                                            }
                                        )
                                    ) {
                                        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                            Text("Biaya Medis Tambahan", fontSize = 11.sp, color = textSecondary, fontWeight = FontWeight.Medium)
                                            Text(extraPaymentLabel, fontSize = 15.sp, color = textPrimary, fontWeight = FontWeight.Bold)
                                        }
                                    }
                                }

                                if (extraAmount > 0 && record.canViewFullRecord != true) {
                                    Surface(
                                        shape = RoundedCornerShape(18.dp),
                                        color = WarningSoft,
                                        border = BorderStroke(1.dp, WarningSoft)
                                    ) {
                                        Column(
                                            modifier = Modifier.padding(16.dp),
                                            verticalArrangement = Arrangement.spacedBy(10.dp)
                                        ) {
                                            Row(
                                                modifier = Modifier.fillMaxWidth(),
                                                horizontalArrangement = Arrangement.spacedBy(10.dp),
                                                verticalAlignment = Alignment.CenterVertically
                                            ) {
                                                Box(
                                                    modifier = Modifier
                                                        .size(38.dp)
                                                        .clip(RoundedCornerShape(14.dp))
                                                        .background(Tertiary.copy(alpha = 0.12f)),
                                                    contentAlignment = Alignment.Center
                                                ) {
                                                    Icon(Icons.Filled.Payments, null, tint = Tertiary, modifier = Modifier.size(20.dp))
                                                }
                                                Column {
                                                    Text("Perlu pembayaran tambahan", fontSize = 14.sp, fontWeight = FontWeight.Bold, color = WarningText)
                                                    Text("Rekam medis lengkap akan terbuka setelah biaya tambahan dilunasi.", fontSize = 12.sp, lineHeight = 18.sp, color = WarningText)
                                                }
                                            }

                                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                                Text("Biaya tindakan", fontSize = 12.sp, color = textSecondary)
                                                Text(formatRupiah(treatmentCost), fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = textPrimary)
                                            }
                                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                                Text("Biaya obat", fontSize = 12.sp, color = textSecondary)
                                                Text(formatRupiah(medicineCost), fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = textPrimary)
                                            }
                                            Divider(color = WarningSoft)
                                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                                Text("Total tambahan", fontSize = 13.sp, fontWeight = FontWeight.Bold, color = WarningText)
                                                Text(formatRupiah(extraAmount), fontSize = 13.sp, fontWeight = FontWeight.Bold, color = WarningText)
                                            }
                                        }
                                    }

                                    if (record.id != null && onNavigateToMedicalExtraPayment != null) {
                                        Button(
                                            onClick = { onNavigateToMedicalExtraPayment(record.id, bookingId, extraAmount) },
                                            modifier = Modifier.fillMaxWidth().height(52.dp),
                                            shape = RoundedCornerShape(16.dp),
                                            colors = ButtonDefaults.buttonColors(containerColor = Tertiary)
                                        ) {
                                            Icon(Icons.Filled.Payment, null, modifier = Modifier.size(20.dp))
                                            Spacer(Modifier.width(8.dp))
                                            Text("Bayar Biaya Tambahan", fontWeight = FontWeight.Bold)
                                        }
                                    }
                                } else if (record.id != null && onNavigateToMedicalRecord != null) {
                                    Button(
                                        onClick = { onNavigateToMedicalRecord(record.id) },
                                        modifier = Modifier.fillMaxWidth().height(52.dp),
                                        shape = RoundedCornerShape(16.dp),
                                        colors = ButtonDefaults.buttonColors(containerColor = Brand.primary)
                                    ) {
                                        Icon(Icons.Filled.Article, null, modifier = Modifier.size(20.dp))
                                        Spacer(Modifier.width(8.dp))
                                        Text("Lihat Rekam Medis", fontWeight = FontWeight.Bold)
                                    }
                                }
                            }
                        }
                    }

                    // Jejak uang setelah pembatalan. Tanpa kartu ini pemilik
                    // hanya melihat "Dibatalkan" dan tidak tahu refundnya ke mana.
                    val refundState = booking?.paymentStatus?.lowercase()
                    if (refundState == "refund_pending" || refundState == "refunded") {
                        val isRefunded = refundState == "refunded"
                        val refundValue = if (isRefunded) {
                            booking?.refundedAmount ?: booking?.paidAmount ?: 0.0
                        } else {
                            booking?.refundPendingAmount ?: booking?.paidAmount ?: 0.0
                        }
                        Surface(
                            modifier = Modifier.fillMaxWidth(),
                            shape = RoundedCornerShape(18.dp),
                            color = if (isRefunded) InfoSoft else WarningSoft,
                            border = BorderStroke(
                                1.dp,
                                if (isRefunded) InfoStrong.copy(alpha = 0.24f)
                                else WarningText.copy(alpha = 0.22f)
                            )
                        ) {
                            Row(
                                modifier = Modifier.padding(16.dp),
                                horizontalArrangement = Arrangement.spacedBy(12.dp),
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Box(
                                    modifier = Modifier
                                        .size(44.dp)
                                        .clip(RoundedCornerShape(14.dp))
                                        .background(
                                            if (isRefunded) InfoStrong.copy(alpha = 0.12f)
                                            else WarningText.copy(alpha = 0.10f)
                                        ),
                                    contentAlignment = Alignment.Center
                                ) {
                                    Icon(
                                        Icons.Filled.CurrencyExchange,
                                        contentDescription = null,
                                        tint = if (isRefunded) InfoStrong else WarningText,
                                        modifier = Modifier.size(22.dp)
                                    )
                                }
                                Column(
                                    modifier = Modifier.weight(1f),
                                    verticalArrangement = Arrangement.spacedBy(2.dp)
                                ) {
                                    Text(
                                        if (isRefunded) "Dana sudah dikembalikan" else "Pengembalian dana diproses",
                                        fontSize = 14.sp,
                                        fontWeight = FontWeight.Bold,
                                        color = if (isRefunded) InfoStrong else WarningText
                                    )
                                    Text(
                                        if (isRefunded) {
                                            "${formatRupiah(refundValue)} sudah dikembalikan sesuai kebijakan klinik."
                                        } else {
                                            "${formatRupiah(refundValue)} sedang diproses oleh kasir klinik."
                                        },
                                        fontSize = 11.5.sp,
                                        lineHeight = 17.sp,
                                        color = textSecondary
                                    )
                                }
                            }
                        }

                        val refundProofs = booking?.refundProofs.orEmpty()
                        if (isRefunded && refundProofs.isNotEmpty()) {
                            Spacer(Modifier.height(10.dp))
                            RefundProofCard(proofs = refundProofs)
                        }
                        Spacer(Modifier.height(12.dp))
                    }

                    // Chat dokter in-app. Berbeda dari WhatsApp klinik: pesan
                    // tersimpan di riwayat klinik dan dokter membalas dari portal.
                    val chatDoctorId = booking?.doctor?.id
                    val chatPetId = booking?.pet?.id
                    if (chatDoctorId != null && chatPetId != null && onChatDoctor != null) {
                        Surface(
                            modifier = Modifier
                                .fillMaxWidth()
                                .clip(RoundedCornerShape(16.dp))
                                .clickable { onChatDoctor(bookingId, chatDoctorId, chatPetId) },
                            color = Brand.primaryWash,
                            shape = RoundedCornerShape(16.dp)
                        ) {
                            Row(
                                modifier = Modifier.padding(horizontal = 14.dp, vertical = 12.dp),
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Box(
                                    modifier = Modifier
                                        .size(38.dp)
                                        .clip(CircleShape)
                                        .background(Color.White),
                                    contentAlignment = Alignment.Center
                                ) {
                                    Icon(
                                        Icons.Filled.Forum,
                                        contentDescription = null,
                                        tint = Brand.primary,
                                        modifier = Modifier.size(19.dp)
                                    )
                                }
                                Spacer(Modifier.width(12.dp))
                                Column(Modifier.weight(1f)) {
                                    Text(
                                        "Chat dokter",
                                        fontSize = 14.sp,
                                        fontWeight = FontWeight.Bold,
                                        color = Brand.textPrimary
                                    )
                                    Text(
                                        "Tanya jadwal atau hasil pemeriksaan",
                                        fontSize = 11.5.sp,
                                        color = Brand.textSecondary
                                    )
                                }
                                Icon(
                                    Icons.Filled.ChevronRight,
                                    contentDescription = null,
                                    tint = Brand.primary,
                                    modifier = Modifier.size(20.dp)
                                )
                            }
                        }
                        Spacer(Modifier.height(8.dp))
                    }

                    // Kontak klinik dari detail booking: kebutuhan hari-H yang
                    // paling sering (terlambat, tanya lokasi, konfirmasi).
                    if (booking?.status?.lowercase() in listOf("pending", "confirmed") &&
                        !booking?.clinic?.phone.isNullOrBlank()
                    ) {
                        val contactContext = LocalContext.current
                        val clinicName = booking?.clinic?.name ?: "klinik"
                        val petName = booking?.pet?.name ?: "hewan saya"
                        val schedule = listOfNotNull(
                            booking?.bookingDate,
                            booking?.bookingTime
                        ).joinToString(" ")
                        val chatMessage = "Halo $clinicName, saya ingin bertanya tentang booking " +
                            "INV-${booking?.id?.toString()?.padStart(5, '0') ?: ""} untuk $petName" +
                            (if (schedule.isNotBlank()) " pada $schedule" else "") + "."
                        val lateMessage = "Halo $clinicName, saya dalam perjalanan ke klinik " +
                            "untuk booking $petName" +
                            (if (schedule.isNotBlank()) " pada $schedule" else "") +
                            ". Saya mungkin terlambat sedikit. Mohon konfirmasinya."

                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            OutlinedButton(
                                onClick = {
                                    openWhatsApp(
                                        contactContext,
                                        booking?.clinic?.phone,
                                        chatMessage
                                    )
                                },
                                modifier = Modifier.weight(1f).height(46.dp),
                                shape = RoundedCornerShape(12.dp),
                                border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.35f)),
                                colors = ButtonDefaults.outlinedButtonColors(contentColor = Brand.primaryDeep)
                            ) {
                                Icon(Icons.Filled.Chat, null, modifier = Modifier.size(17.dp))
                                Spacer(Modifier.width(6.dp))
                                Text("Hubungi klinik", fontWeight = FontWeight.SemiBold, fontSize = 12.sp)
                            }
                            TextButton(
                                onClick = {
                                    openWhatsApp(
                                        contactContext,
                                        booking?.clinic?.phone,
                                        lateMessage
                                    )
                                },
                                modifier = Modifier.height(46.dp),
                                contentPadding = PaddingValues(horizontal = 10.dp)
                            ) {
                                Text(
                                    "Saya terlambat",
                                    fontWeight = FontWeight.SemiBold,
                                    fontSize = 12.sp,
                                    color = WarningText
                                )
                            }
                        }
                        TextButton(
                            onClick = {
                                onBookReplacement?.invoke(booking?.clinic?.slug, null)
                            },
                            modifier = Modifier.fillMaxWidth(),
                            contentPadding = PaddingValues(vertical = 2.dp)
                        ) {
                            Icon(Icons.Filled.Pets, null, modifier = Modifier.size(16.dp))
                            Spacer(Modifier.width(6.dp))
                            Text(
                                "Bawa hewan lain ke klinik ini",
                                fontSize = 12.sp,
                                fontWeight = FontWeight.SemiBold
                            )
                        }
                        Spacer(Modifier.height(4.dp))
                    }

                    // Simpan ke kalender / bagikan: dua tindakan kecil yang
                    // membuat jadwal tidak hilang di luar aplikasi.
                    if (booking?.status?.lowercase() in listOf("pending", "confirmed")) {
                        val toolContext = LocalContext.current
                        val date = booking?.bookingDate
                        val time = booking?.bookingTime
                        val canCalendar = !date.isNullOrBlank() && !time.isNullOrBlank()

                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            TextButton(
                                onClick = {
                                    runCatching {
                                        if (date == null || time == null) return@TextButton
                                        val start = Calendar.getInstance().apply {
                                            val d = LocalDate.parse(date)
                                            val t = LocalTime.parse(time.take(5))
                                            set(Calendar.YEAR, d.year)
                                            set(Calendar.MONTH, d.monthValue - 1)
                                            set(Calendar.DAY_OF_MONTH, d.dayOfMonth)
                                            set(Calendar.HOUR_OF_DAY, t.hour)
                                            set(Calendar.MINUTE, t.minute)
                                            set(Calendar.SECOND, 0)
                                        }
                                        val end = (start.clone() as Calendar).apply {
                                            add(Calendar.MINUTE, 60)
                                        }
                                        val intent = Intent(Intent.ACTION_INSERT).apply {
                                            data = Uri.parse("content://com.android.calendar/events")
                                            putExtra(android.provider.CalendarContract.EXTRA_EVENT_BEGIN_TIME, start.timeInMillis)
                                            putExtra(android.provider.CalendarContract.EXTRA_EVENT_END_TIME, end.timeInMillis)
                                            putExtra(
                                                android.provider.CalendarContract.EXTRA_EVENT_ALL_DAY,
                                                false
                                            )
                                            putExtra(
                                                CalendarEntry.TITLE,
                                                "PetHeal · ${booking?.pet?.name ?: "Hewan"}"
                                            )
                                            putExtra(
                                                CalendarEntry.EVENT_LOCATION,
                                                booking?.clinic?.name.orEmpty()
                                            )
                                            putExtra(
                                                CalendarEntry.DESCRIPTION,
                                                "Booking dengan ${booking?.doctor?.name ?: "dokter"} di " +
                                                    (booking?.clinic?.name ?: "klinik") +
                                                    ". INV-${booking?.id?.toString()?.padStart(5, '0') ?: ""}"
                                            )
                                        }
                                        toolContext.startActivity(intent)
                                    }
                                },
                                enabled = canCalendar,
                                modifier = Modifier.weight(1f).height(40.dp),
                                contentPadding = PaddingValues(horizontal = 4.dp)
                            ) {
                                Icon(
                                    Icons.Filled.CalendarMonth,
                                    null,
                                    modifier = Modifier.size(17.dp),
                                    tint = Brand.primary
                                )
                                Spacer(Modifier.width(6.dp))
                                Text(
                                    "Simpan ke kalender",
                                    fontSize = 12.sp,
                                    fontWeight = FontWeight.SemiBold,
                                    color = Brand.primaryDeep
                                )
                            }
                            TextButton(
                                onClick = {
                                    val bookingCode = "INV-" +
                                        (booking?.id?.toString()?.padStart(5, '0') ?: "-")
                                    val shareStatus = booking?.status?.lowercase()
                                    val shareAccent = when (shareStatus) {
                                        "confirmed" -> Brand.primary
                                        "pending" -> Tertiary
                                        "cancelled" -> ErrorStrong
                                        "completed" -> InfoStrong
                                        else -> Neutral
                                    }
                                    val data = BookingShareData(
                                        bookingId = booking?.id,
                                        clinicName = booking?.clinic?.name ?: "Klinik PetHeal",
                                        clinicAddress = booking?.clinic?.address,
                                        doctorName = booking?.doctor?.name ?: "Dokter hewan",
                                        doctorSpecialization = booking?.doctor?.specialization,
                                        petName = booking?.pet?.name ?: "Hewan",
                                        petSpecies = booking?.pet?.species?.let { speciesLabelOf(it) },
                                        dateLabel = formatBookingDetailDate(booking?.bookingDate),
                                        timeLabel = formatBookingDetailTime(booking?.bookingTime),
                                        statusLabel = bookingStatusLabel(booking?.status),
                                        statusColor = shareAccent.toArgb(),
                                        bookingCode = bookingCode
                                    )
                                    // Utama: kartu gambar (rapi di WhatsApp/IG). Bila
                                    // renderer gagal, jatuh ke teks agar aksi tetap ada.
                                    val shared = shareBookingCard(toolContext, data)
                                    if (!shared) {
                                        val text = buildString {
                                            appendLine("Jadwal PetHeal")
                                            appendLine("Hewan: ${data.petName}")
                                            appendLine("Dokter: ${data.doctorName}")
                                            appendLine("Klinik: ${data.clinicName}")
                                            appendLine("Tanggal: ${data.dateLabel} ${data.timeLabel}")
                                            append(data.bookingCode)
                                        }
                                        runCatching {
                                            toolContext.startActivity(
                                                Intent.createChooser(
                                                    Intent(Intent.ACTION_SEND).apply {
                                                        type = "text/plain"
                                                        putExtra(Intent.EXTRA_TEXT, text)
                                                    },
                                                    "Bagikan jadwal"
                                                )
                                            )
                                        }
                                    }
                                },
                                modifier = Modifier.weight(1f).height(40.dp),
                                contentPadding = PaddingValues(horizontal = 4.dp)
                            ) {
                                Icon(
                                    Icons.Filled.Share,
                                    null,
                                    modifier = Modifier.size(17.dp),
                                    tint = Brand.primary
                                )
                                Spacer(Modifier.width(6.dp))
                                Text(
                                    "Bagikan",
                                    fontSize = 12.sp,
                                    fontWeight = FontWeight.SemiBold,
                                    color = Brand.primaryDeep
                                )
                            }
                        }
                        Spacer(Modifier.height(12.dp))
                    }

                    if (booking?.status?.lowercase() == "cancelled" && onBookReplacement != null) {
                        OutlinedButton(
                            onClick = {
                                onBookReplacement(
                                    booking?.clinic?.slug,
                                    booking?.petId
                                )
                            },
                            modifier = Modifier.fillMaxWidth().height(52.dp),
                            shape = RoundedCornerShape(14.dp),
                            border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.55f)),
                            colors = ButtonDefaults.outlinedButtonColors(contentColor = Brand.primaryDeep)
                        ) {
                            Icon(Icons.Filled.EventRepeat, null, modifier = Modifier.size(20.dp))
                            Spacer(Modifier.width(8.dp))
                            Text("Cari Jadwal Pengganti", fontWeight = FontWeight.Bold, fontSize = 14.sp)
                        }
                        Spacer(Modifier.height(12.dp))
                    }

                    if (booking?.status?.lowercase() == "completed") {
                        OutlinedButton(
                            onClick = { showClinicReviewDialog = true },
                            modifier = Modifier.fillMaxWidth().height(48.dp),
                            shape = RoundedCornerShape(14.dp),
                            border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.45f)),
                            colors = ButtonDefaults.outlinedButtonColors(contentColor = Brand.primaryDeep)
                        ) {
                            Icon(Icons.Filled.Star, null, modifier = Modifier.size(18.dp))
                            Spacer(Modifier.width(6.dp))
                            Text("Nilai Pengalaman Klinik", fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
                        }
                        Spacer(Modifier.height(12.dp))
                    }

                    // Payment buttons based on payment status
                    if (booking?.status?.lowercase() in listOf("pending", "confirmed")) {
                        // Trust backend payment status as primary condition
                        val paymentStatus = booking?.paymentStatus ?: "pending"
                        val isFullyPaid = paymentStatus == "paid"
                        val hasRemainingBalance = (booking?.totalAmount ?: 0.0) > (booking?.paidAmount ?: 0.0)
                        val isDPPayment = booking?.paymentType == "dp"

                        // Show payment status indicator if fully paid (trust backend status)
                        if (isFullyPaid) {
                            Card(
                                modifier = Modifier.fillMaxWidth(),
                                shape = RoundedCornerShape(12.dp),
                                colors = CardDefaults.cardColors(containerColor = Success.copy(alpha = 0.1f)),
                                border = BorderStroke(1.dp, Success.copy(alpha = 0.3f))
                            ) {
                                Row(
                                    modifier = Modifier.fillMaxWidth().padding(16.dp),
                                    horizontalArrangement = Arrangement.spacedBy(12.dp),
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Box(
                                        modifier = Modifier.size(40.dp).clip(CircleShape).background(Success),
                                        contentAlignment = Alignment.Center
                                    ) {
                                        Icon(
                                            Icons.Filled.CheckCircle,
                                            contentDescription = "Lunas",
                                            tint = Color.White,
                                            modifier = Modifier.size(24.dp)
                                        )
                                    }
                                    Column {
                                        Text(
                                            if (isDPPayment) "DP Lunas" else "Lunas",
                                            fontSize = 16.sp,
                                            fontWeight = FontWeight.Bold,
                                            color = Success
                                        )
                                        Text(
                                            if (isDPPayment) "Down Payment telah dilunasi" else "Pembayaran penuh telah selesai",
                                            fontSize = 12.sp,
                                            color = textSecondary
                                        )
                                    }
                                }
                            }
                            Spacer(Modifier.height(16.dp))
                        }

                        // Show payment button ONLY if NOT fully paid AND has remaining balance
                        // Trust backend paymentStatus - if it says "paid", hide payment buttons
                        if (!isFullyPaid && hasRemainingBalance && onNavigateToPayment != null) {
                            Button(
                                onClick = {
                                    booking?.let {
                                        invoicePaymentBooking = it
                                        viewModel.loadPaymentMethodsForInvoice()
                                    }
                                },
                                modifier = Modifier.fillMaxWidth().height(52.dp),
                                shape = RoundedCornerShape(12.dp),
                                colors = ButtonDefaults.buttonColors(containerColor = Brand.primary)
                            ) {
                                Icon(Icons.Default.Payment, null, modifier = Modifier.size(20.dp))
                                Spacer(Modifier.width(8.dp))
                                Text(
                                    when {
                                        paymentStatus == "dp_paid" || paymentStatus == "partial" -> "Bayar Sisa (Lunas)"
                                        isDPPayment -> "Bayar DP (50%)"
                                        else -> "Bayar Sekarang"
                                    },
                                    fontWeight = FontWeight.Bold,
                                    fontSize = 15.sp
                                )
                            }
                            Spacer(Modifier.height(12.dp))
                        }
                        
                        // Aksi sekunder dikelompokkan sebagai daftar tenang,
                        // bukan dua tombol besar yang bersaing dengan CTA bayar.
                        Spacer(Modifier.height(10.dp))
                        Surface(
                            modifier = Modifier.fillMaxWidth(),
                            shape = RoundedCornerShape(16.dp),
                            color = surface,
                            border = BorderStroke(1.dp, dividerColor.copy(alpha = 0.75f))
                        ) {
                            Column {
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .clickable {
                                            viewModel.clearDetailError()
                                            showRescheduleDialog = true
                                        }
                                        .padding(horizontal = 14.dp, vertical = 13.dp),
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Icon(
                                        Icons.Filled.EventRepeat,
                                        contentDescription = null,
                                        tint = Brand.primary,
                                        modifier = Modifier.size(20.dp)
                                    )
                                    Spacer(Modifier.width(12.dp))
                                    Column(Modifier.weight(1f)) {
                                        Text(
                                            "Jadwalkan ulang",
                                            fontSize = 13.5.sp,
                                            fontWeight = FontWeight.SemiBold,
                                            color = textPrimary
                                        )
                                        Text(
                                            "Pilih tanggal dan jam lain",
                                            fontSize = 11.sp,
                                            color = textSecondary
                                        )
                                    }
                                    Icon(
                                        Icons.Filled.ChevronRight,
                                        contentDescription = null,
                                        tint = textSecondary,
                                        modifier = Modifier.size(18.dp)
                                    )
                                }
                                Divider(color = dividerColor.copy(alpha = 0.6f))
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .clickable { showCancelDialog = true }
                                        .padding(horizontal = 14.dp, vertical = 13.dp),
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Icon(
                                        Icons.Filled.Cancel,
                                        contentDescription = null,
                                        tint = ErrorStrong,
                                        modifier = Modifier.size(20.dp)
                                    )
                                    Spacer(Modifier.width(12.dp))
                                    Column(Modifier.weight(1f)) {
                                        Text(
                                            "Batalkan booking",
                                            fontSize = 13.5.sp,
                                            fontWeight = FontWeight.SemiBold,
                                            color = ErrorStrong
                                        )
                                        Text(
                                            "Tunduk pada kebijakan klinik",
                                            fontSize = 11.sp,
                                            color = textSecondary
                                        )
                                    }
                                    Icon(
                                        Icons.Filled.ChevronRight,
                                        contentDescription = null,
                                        tint = textSecondary,
                                        modifier = Modifier.size(18.dp)
                                    )
                                }
                            }
                        }
                    }
                }
            }
        }

        // Konfirmasi bayar tunai harus terlihat juga saat permintaan dibuat
        // dari layar detail. Sebelumnya pesan hanya tampil di tab Tagihan.
        Box(Modifier.fillMaxSize()) {
            PayAtClinicNoticeCard(
                message = paymentMethodsState.payAtClinicMessage
                    ?: paymentMethodsState.payAtClinicError,
                isError = paymentMethodsState.payAtClinicError != null,
                onDismiss = viewModel::clearPayAtClinicNotice,
                modifier = Modifier
                    .align(Alignment.BottomCenter)
                    .navigationBarsPadding()
                    .padding(horizontal = 16.dp)
                    .padding(bottom = 24.dp)
            )
        }

        invoicePaymentBooking?.let { payBooking ->
            InvoicePaymentMethodSheet(
                booking = payBooking,
                methods = paymentMethodsState.paymentMethods,
                isLoading = paymentMethodsState.isLoadingPaymentMethods,
                error = paymentMethodsState.paymentMethodsError,
                onRetry = { viewModel.loadPaymentMethodsForInvoice(force = true) },
                onDismiss = { invoicePaymentBooking = null },
                allowCash = !(payBooking.paymentType == "dp" && (payBooking.paidAmount ?: 0.0) <= 0.0),
                onOnline = { method ->
                    payBooking.id?.let { payId ->
                        val paid = payBooking.paidAmount ?: 0.0
                        val total = payBooking.totalAmount ?: 0.0
                        val isDpUnpaid = payBooking.paymentType == "dp" && paid <= 0.0
                        val remaining = payBooking.remainingAmount ?: (total - paid)
                        val amount = if (isDpUnpaid) {
                            payBooking.dpAmount ?: (total * 0.5)
                        } else remaining
                        val isRemaining = !isDpUnpaid &&
                            (payBooking.paymentStatus in setOf("dp_paid", "partial") ||
                                (paid > 0.0 && remaining < total - 0.01))
                        val methodsCsv = method.toMidtransCodes()?.joinToString(",").orEmpty()
                        invoicePaymentBooking = null
                        onNavigateToPayment?.invoke(
                            payId,
                            isDpUnpaid,
                            amount,
                            isRemaining,
                            methodsCsv
                        )
                    }
                },
                onCash = {
                    if (payBooking.paymentType != "dp" || (payBooking.paidAmount ?: 0.0) > 0.0) {
                        invoicePaymentBooking = null
                        detailCashBooking = payBooking
                    }
                }
            )
        }

        detailCashBooking?.let { cashBooking ->
            val remaining = cashBooking.remainingAmount
                ?: ((cashBooking.totalAmount ?: 0.0) - (cashBooking.paidAmount ?: 0.0))
            val isSubmitting = paymentMethodsState.payAtClinicLoadingId == cashBooking.id
            AlertDialog(
                onDismissRequest = { if (!isSubmitting) detailCashBooking = null },
                icon = {
                    Icon(
                        Icons.Filled.Payments,
                        contentDescription = null,
                        tint = Brand.primaryDeep
                    )
                },
                title = { Text("Bayar di tempat?", fontWeight = FontWeight.Bold) },
                text = {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Text(
                            "Sisa tagihan ${formatRupiah(remaining)} akan dibayar tunai ke kasir klinik.",
                            fontSize = 14.sp,
                            lineHeight = 20.sp
                        )
                        Text(
                            "Status baru menjadi lunas setelah kasir mengonfirmasi uang diterima.",
                            fontSize = 12.sp,
                            lineHeight = 18.sp,
                            color = textSecondary
                        )
                    }
                },
                confirmButton = {
                    Button(
                        onClick = { cashBooking.id?.let(viewModel::requestPayAtClinic) },
                        enabled = !isSubmitting,
                        colors = ButtonDefaults.buttonColors(containerColor = Brand.primary)
                    ) {
                        if (isSubmitting) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(16.dp),
                                color = Color.White,
                                strokeWidth = 2.dp
                            )
                        } else {
                            Text("Catat Bayar di Tempat")
                        }
                    }
                },
                dismissButton = {
                    TextButton(
                        onClick = { detailCashBooking = null },
                        enabled = !isSubmitting
                    ) {
                        Text("Batal", color = Brand.primaryDeep, fontWeight = FontWeight.SemiBold)
                    }
                }
            )
        }

        if (showClinicReviewDialog) {
            AlertDialog(
                onDismissRequest = {
                    if (!state.isSubmittingClinicReview) showClinicReviewDialog = false
                },
                title = { Text("Nilai pengalaman klinik", fontWeight = FontWeight.Bold) },
                text = {
                    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        Text(
                            "Penilaian ini terpisah dari ulasan dokter dan membantu klinik memperbaiki pelayanan.",
                            fontSize = 12.sp,
                            lineHeight = 18.sp,
                            color = textSecondary
                        )
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.Center
                        ) {
                            (1..5).forEach { value ->
                                IconButton(onClick = { clinicRating = value }) {
                                    Icon(
                                        imageVector = if (value <= clinicRating) {
                                            Icons.Filled.Star
                                        } else {
                                            Icons.Filled.StarBorder
                                        },
                                        contentDescription = "$value bintang",
                                        tint = if (value <= clinicRating) Star else OutlineStrong
                                    )
                                }
                            }
                        }
                        OutlinedTextField(
                            value = clinicReviewText,
                            onValueChange = { clinicReviewText = it.take(1000) },
                            modifier = Modifier.fillMaxWidth(),
                            label = { Text("Ceritakan pengalaman Anda (opsional)") },
                            minLines = 3,
                            shape = RoundedCornerShape(14.dp)
                        )
                    }
                },
                confirmButton = {
                    Button(
                        onClick = {
                            viewModel.submitClinicReview(bookingId, clinicRating, clinicReviewText)
                        },
                        enabled = !state.isSubmittingClinicReview,
                        colors = ButtonDefaults.buttonColors(containerColor = Brand.primary)
                    ) {
                        if (state.isSubmittingClinicReview) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(16.dp),
                                color = Color.White,
                                strokeWidth = 2.dp
                            )
                        } else {
                            Text("Kirim Ulasan")
                        }
                    }
                },
                dismissButton = {
                    TextButton(
                        onClick = { showClinicReviewDialog = false },
                        enabled = !state.isSubmittingClinicReview
                    ) {
                        Text("Batal", color = textSecondary)
                    }
                }
            )
        }

        (state.clinicReviewMessage ?: state.clinicReviewError)?.let { message ->
            val isError = state.clinicReviewError != null
            Snackbar(
                modifier = Modifier
                    .align(Alignment.BottomCenter)
                    .navigationBarsPadding()
                    .padding(16.dp),
                containerColor = if (isError) ErrorSoft else SuccessSoft,
                contentColor = if (isError) ErrorStrong else SuccessDeep,
                dismissAction = {
                    IconButton(onClick = viewModel::clearClinicReviewNotice) {
                        Icon(Icons.Filled.Close, contentDescription = "Tutup", tint = if (isError) ErrorStrong else SuccessDeep)
                    }
                }
            ) {
                Text(message)
            }
        }

        state.error?.let { detailError ->
            Snackbar(
                modifier = Modifier
                    .align(Alignment.BottomCenter)
                    .navigationBarsPadding()
                    .padding(16.dp),
                containerColor = ErrorSoft,
                contentColor = ErrorStrong,
                dismissAction = {
                    IconButton(onClick = viewModel::clearDetailError) {
                        Icon(Icons.Filled.Close, contentDescription = "Tutup pesan", tint = ErrorStrong)
                    }
                }
            ) { Text(detailError) }
        }
    }
}

@Composable
private fun DetailRow(icon: androidx.compose.ui.graphics.vector.ImageVector, label: String, value: String, textPrimary: Color, textSecondary: Color) {
    Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(36.dp).clip(RoundedCornerShape(10.dp)).background(Brand.primary.copy(alpha = 0.1f)), contentAlignment = Alignment.Center) {
            Icon(icon, null, tint = Brand.primary, modifier = Modifier.size(20.dp))
        }
        Column {
            Text(label, fontSize = 11.sp, color = textSecondary)
            Text(value, fontSize = 14.sp, fontWeight = FontWeight.SemiBold, color = textPrimary)
        }
    }
}

/** Label status berbahasa Indonesia untuk badge dan ringkasan booking. */
private fun bookingStatusLabel(status: String?): String = when (status?.trim()?.lowercase()) {
    "pending" -> "Menunggu konfirmasi"
    "confirmed" -> "Terkonfirmasi"
    "completed" -> "Selesai"
    "cancelled" -> "Dibatalkan"
    "rescheduled" -> "Dijadwalkan ulang"
    else -> status?.replaceFirstChar { it.uppercase() } ?: "–"
}

/** Tanggal ISO dari API ditampilkan sebagai "Senin, 1 Desember 2026". */
private fun formatBookingDetailDate(raw: String?): String {
    val value = raw?.take(10) ?: return "–"
    return runCatching {
        java.time.LocalDate.parse(value).format(
            DateTimeFormatter.ofPattern("EEEE, d MMMM yyyy", Locale("id", "ID"))
        )
    }.getOrDefault(value)
}

/** "10:50:00" → "10.50" agar konsisten dengan format jam Indonesia. */
private fun formatBookingDetailTime(raw: String?): String {
    val value = raw?.trim().orEmpty()
    if (value.isBlank()) return "–"
    val short = value.take(5)
    return if (short.length == 5) short.replace(':', '.') else value
}
