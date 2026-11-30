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
import com.christopheraldoo.petheal.ui.theme.Brand

private const val TAG = "BookingPhoto"

private enum class BookingTab { SCHEDULE, INVOICES }

/**
 * Nomor antrian bisa diambil pasien bila booking HARI INI sudah dikonfirmasi
 * dan belum punya nomor. Satu definisi untuk kartu dan daftar, supaya tombol
 * tidak pernah hilang karena gerbangnya berbeda-beda.
 */
private fun canCheckInNow(booking: com.christopheraldoo.petheal.data.model.Booking): Boolean =
    booking.id != null &&
        isConfirmedLike(booking.status) &&
        booking.queueNumber == null &&
        isToday(booking.bookingDate)

/**
 * Booking yang jatuh pada hari ini, apa pun status antriannya.
 *
 * Section "Hari ini di klinik" memakai ini — bukan `canCheckInNow` — supaya
 * booking yang SUDAH check-in atau masih menunggu konfirmasi tetap terlihat
 * sebagai kunjungan hari ini, bukan tenggelam ke daftar bawah.
 */
private fun isTodayBooking(booking: com.christopheraldoo.petheal.data.model.Booking): Boolean =
    booking.id != null && isToday(booking.bookingDate)

// ── Brand tokens ───────────────────────────────────────────────────────────────

// ── Helper: load doctor photo with ngrok header ─────────────────────────────
@Composable
private fun BkDocPhoto(url: String?, size: androidx.compose.ui.unit.Dp) {
    val context = LocalContext.current

    // Build the full URL using PhotoUtils
    val fullUrl = remember(url) { buildPhotoUrl(url) }

    // Keyed by URL so a recycled composable never shows another doctor's
    // error state when the photo changes.
    var hasError by remember(fullUrl) { mutableStateOf(false) }
    
    // Log URL for debugging
    LaunchedEffect(fullUrl) {
        if (!fullUrl.isNullOrBlank()) {
            Log.d(TAG, "Loading doctor photo from URL: $fullUrl")
        }
    }
      if (!fullUrl.isNullOrBlank() && !hasError) {
        AsyncImage(
            model = ImageRequest.Builder(context)
                .data(fullUrl)
                .memoryCachePolicy(CachePolicy.ENABLED)
                .diskCachePolicy(CachePolicy.ENABLED)
                .memoryCacheKey(fullUrl)
                .diskCacheKey(fullUrl)
                .crossfade(200)
                .build(),
            contentDescription = "Foto dokter",
            contentScale = ContentScale.Crop,
            modifier = Modifier.fillMaxSize().clip(CircleShape),
            onError = { state ->
                Log.e(TAG, "Failed to load doctor photo from: $fullUrl, error: ${state.result.throwable.message}")
                hasError = true
            },
            onSuccess = {
                Log.d(TAG, "Successfully loaded doctor photo from: $fullUrl")
            }
        )
    } else {
        Icon(Icons.Filled.Person, null, tint = Brand.primary, modifier = Modifier.size(size * 0.5f))
    }
}

// ══════════════════════════════════════════════════════════════════════════════
//  BOOKINGS LIST SCREEN
// ══════════════════════════════════════════════════════════════════════════════
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun BookingsScreen(
    onNavigateBack: () -> Unit,
    onNavigateToDoctors: () -> Unit,
    onNavigateToBookingDetail: (Int) -> Unit,
    onNavigateToPayment: (Int, Boolean, Double, Boolean, String) -> Unit, // (bookingId, isDp, amount, isRemaining, methodsCsv)
    onNavigateToBookingStart: (() -> Unit)? = null,
    onTabSelected: (com.christopheraldoo.petheal.ui.components.PetHealTab) -> Unit = {},
    viewModel: BookingViewModel = hiltViewModel()
) {
    val state by viewModel.listState.collectAsStateLifecycleAware()
    val bg      = Brand.page
    val surface = Brand.card
    val textPrimary   = OnBackground
    val textSecondary = TextSecondary

    LaunchedEffect(Unit) { viewModel.loadBookings() }

    // State for filter/sort bottom sheet
    var showFilterSheet by remember { mutableStateOf(false) }
    var receiptBooking by remember { mutableStateOf<Booking?>(null) }
    var invoicePaymentBooking by remember { mutableStateOf<Booking?>(null) }
    var showCashConfirmation by remember { mutableStateOf(false) }
    var selectedTab by rememberSaveable { mutableStateOf(BookingTab.SCHEDULE) }
    val view = LocalView.current

    fun openInvoicePayment(booking: Booking) {
        HapticFeedback.performClick(view)
        invoicePaymentBooking = booking
        viewModel.loadPaymentMethodsForInvoice()
    }

    LaunchedEffect(state.payAtClinicMessage) {
        if (state.payAtClinicMessage != null) {
            showCashConfirmation = false
            invoicePaymentBooking = null
        }
    }
    // Ringkasan dihitung dari SEMUA booking (bukan hasil filter) agar angka
    // tidak melompat dan section tidak hilang saat filter menghasilkan kosong.
    val activeBookingsCount = remember(state.allBookings) {
        state.allBookings.count { it.status == "pending" || it.status == "confirmed" }
    }
    val completedBookingsCount = remember(state.allBookings) {
        state.allBookings.count { it.status == "completed" }
    }
    val paymentAttentionCount = remember(state.allBookings) {
        state.allBookings.count {
            val paymentStatus = it.paymentStatus?.lowercase()
            paymentStatus != null && paymentStatus !in setOf("paid", "not_required")
        }
    }
    val outstandingInvoiceCount = remember(state.allBookings) {
        state.allBookings.count { booking ->
            val remaining = booking.remainingAmount
                ?: ((booking.totalAmount ?: 0.0) - (booking.paidAmount ?: 0.0))
            val status = booking.paymentStatus?.lowercase()
            remaining > 0.01 && status !in setOf("paid", "not_required")
        }
    }
    // Filter aktif (dipakai empty-state agar pesan + reset kontekstual).
    val isDateFiltered = state.dateFilter != BookingDateFilter.ALL

    Box(Modifier.fillMaxSize().background(bg)) {
        Column(Modifier.fillMaxSize()) {
            BookingHero(
                selectedTab = selectedTab,
                activeCount = activeBookingsCount,
                completedCount = completedBookingsCount,
                paymentAttentionCount = paymentAttentionCount,
                outstandingCount = outstandingInvoiceCount,
                hasBookings = state.allBookings.isNotEmpty(),
                onNavigateBack = onNavigateBack,
                onOpenFilter = { showFilterSheet = true },
                onSelectTab = { selectedTab = it }
            )

            if (state.isLoading && state.allBookings.isEmpty()) {
                // Show skeleton loading on initial load
                SkeletonBookingList(count = 3)
            } else if (selectedTab == BookingTab.SCHEDULE) {
                val listState = rememberLazyListState()

                androidx.compose.runtime.LaunchedEffect(
                    listState,
                    state.hasMore,
                    state.isLoadingMore,
                    state.currentPage
                ) {
                    androidx.compose.runtime.snapshotFlow {
                        listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: -1
                    }.collect { lastVisible ->
                        val totalItems = listState.layoutInfo.totalItemsCount
                        if (
                            state.hasMore &&
                            !state.isLoadingMore &&
                            totalItems > 0 &&
                            lastVisible >= totalItems - 3
                        ) {
                            viewModel.loadMoreBookings()
                        }
                    }
                }

                LazyColumn(
                    state = listState,
                    modifier = Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(start = 20.dp, top = 10.dp, end = 20.dp, bottom = 132.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    if (state.error != null) {
                        val listError = state.error
                        item {
                            ErrorBanner(
                                listError ?: "Gagal memuat booking",
                                onRetry = { viewModel.loadBookings(forceRefresh = true) }
                            )
                        }
                    }

                    // Filter aktif tampil sebagai chip ringkas, bukan blok
                    // header tetap — supaya layar tidak terasa seperti form web.
                    if (state.sortOrder != BookingSortOrder.NEWEST_FIRST ||
                        state.dateFilter != BookingDateFilter.ALL
                    ) {
                        item(key = "active-filters") {
                            ActiveFilterChips(
                                dateLabel = state.dateFilter
                                    .takeIf { it != BookingDateFilter.ALL }
                                    ?.let { getDateFilterLabel(it) },
                                sortLabel = if (state.sortOrder == BookingSortOrder.OLDEST_FIRST) "Terlama" else null,
                                onClearDate = { viewModel.setDateFilter(BookingDateFilter.ALL) },
                                onClearSort = { viewModel.setSortOrder(BookingSortOrder.NEWEST_FIRST) },
                                onResetAll = { viewModel.resetFilters() }
                            )
                        }
                    }
                    // Error TANPA data ≠ akun kosong: empty state tidak boleh
                    // ikut tampil saat muat gagal (koneksi putus akan terlihat
                    // seperti "belum pernah booking").
                    if (state.bookings.isEmpty() && state.error == null) {
                        item {
                            if (isDateFiltered && state.allBookings.isNotEmpty()) {
                                FilteredBookingsEmptyState(
                                    filterLabel = getDateFilterLabel(state.dateFilter),
                                    onClearFilter = { viewModel.setDateFilter(BookingDateFilter.ALL) },
                                    onResetAll = { viewModel.resetFilters() }
                                )
                            } else {
                                EmptyBookingsState(
                                    // Alur transaksi langsung; discovery tetap
                                    // tersedia via tab/beranda bila dibutuhkan.
                                    onBookNow = { onNavigateToBookingStart?.invoke() ?: onNavigateToDoctors() }
                                )
                            }
                        }
                    } else {
                        // "Hari ini" lebih dulu. Tanpa ini, booking hari ini
                        // tenggelam di bawah booking mendatang dan tombol
                        // check-in terasa tidak ada meski kodenya jalan.
                        val todayItems = state.bookings.filter { isTodayBooking(it) }
                        val restItems = state.bookings.filterNot { isTodayBooking(it) }

                        if (todayItems.isNotEmpty()) {
                            item(key = "queue-today-header") {
                                Row(
                                    Modifier.fillMaxWidth().padding(top = 14.dp, bottom = 2.dp),
                                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Text(
                                        "Hari ini di klinik",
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
                                            todayItems.size.toString(),
                                            fontSize = 10.5.sp,
                                            fontWeight = FontWeight.Bold,
                                            color = Brand.primaryDeep
                                        )
                                    }
                                }
                            }
                        }

                        items(
                            items = todayItems + restItems,
                            key = { booking -> booking.id ?: booking.hashCode() }
                        ) { booking ->
                            BookingCard(
                                booking = booking,
                                surface = surface,
                                textPrimary = textPrimary,
                                textSecondary = textSecondary,
                                onClick = { 
                                    HapticFeedback.performClick(view)
                                    booking.id?.let { onNavigateToBookingDetail(it) } 
                                },
                                onPayRemaining = { openInvoicePayment(booking) },
                                onCheckIn = { bookingId ->
                                    // Check-in memakai endpoint booking, bukan
                                    // detail layar; hasilnya langsung terlihat
                                    // di kartu setelah daftar disegarkan.
                                    viewModel.checkInBooking(bookingId)
                                },
                                isCheckingIn = state.checkInLoadingId == booking.id
                            )
                        }

                        if (state.isLoadingMore) {
                            item(key = "booking-load-more") {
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
                                        "Memuat booking berikutnya...",
                                        fontSize = 12.sp,
                                        color = textSecondary
                                    )
                                }
                            }
                        }
                    }
                }
            } else {
                InvoiceCenter(
                    bookings = state.allBookings,
                    isLoading = state.isLoading,
                    error = state.error,
                    onRetry = { viewModel.loadBookings(forceRefresh = true) },
                    onOpenBooking = { bookingId ->
                        HapticFeedback.performClick(view)
                        onNavigateToBookingDetail(bookingId)
                    },
                    onPay = { booking -> openInvoicePayment(booking) },
                    onOpenReceipt = { booking ->
                        HapticFeedback.performClick(view)
                        receiptBooking = booking
                    }
                )
            }
        }

        // Pesan check-in: sukses menampilkan nomor antrian, gagal menampilkan
        // alasan dari server (mis. jadwal bukan hari ini). Dulu pesan ini
        // ditulis ke detailState sehingga layar daftar tidak pernah melihatnya.
        val checkInNotice = state.checkInMessage ?: state.checkInError
        val isCheckInError = state.checkInError != null
        if (checkInNotice != null) {
            Snackbar(
                modifier = Modifier
                    .align(Alignment.BottomCenter)
                    .navigationBarsPadding()
                    .padding(horizontal = 16.dp)
                    .padding(bottom = 96.dp),
                containerColor = if (isCheckInError) ErrorSoft else SuccessSoft,
                contentColor = if (isCheckInError) ErrorStrong else Success,
                dismissAction = {
                    IconButton(onClick = viewModel::clearCheckInNotice) {
                        Icon(
                            Icons.Filled.Close,
                            contentDescription = "Tutup pesan",
                            tint = if (isCheckInError) ErrorStrong else Success
                        )
                    }
                }
            ) {
                Text(checkInNotice)
            }
        }

        // Filter/Sort Bottom Sheet — memilih tanggal langsung menutup sheet
        // agar daftar yang terfilter segera terlihat (UI langsung memperbarui).
        if (showFilterSheet) {
            BookingFilterBottomSheet(
                currentSortOrder = state.sortOrder,
                currentDateFilter = state.dateFilter,
                onSortOrderChanged = { viewModel.setSortOrder(it) },
                onDateFilterChanged = {
                    viewModel.setDateFilter(it)
                    showFilterSheet = false
                },
                onResetFilters = { viewModel.resetFilters() },
                onDismiss = { showFilterSheet = false }
            )
        }

        receiptBooking?.let { booking ->
            // MULTI-CLINIC (2026-11-11): struk WAJIB membaca klinik milik
            // booking itu sendiri untuk ketiga field. Versi sebelumnya
            // mengambil nama dari booking tetapi alamat dari preferensi,
            // sehingga struk bisa berisi nama Klinik A + alamat Klinik B.
            PaymentReceiptSheet(
                booking = booking,
                clinicName = booking.clinic?.name,
                clinicAddress = booking.clinic?.address,
                clinicColor = booking.clinic?.primaryColor,
                onDismiss = { receiptBooking = null }
            )
        }

        // Hasil permintaan bayar tunai di klinik. Pesan tidak menutup
        // tagihan: status lunas tetap menunggu konfirmasi kasir.
        val payAtClinicNotice = state.payAtClinicMessage ?: state.payAtClinicError
        PayAtClinicNoticeCard(
            message = payAtClinicNotice,
            isError = state.payAtClinicError != null,
            onDismiss = viewModel::clearPayAtClinicNotice,
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .navigationBarsPadding()
                .padding(horizontal = 16.dp)
                .padding(bottom = 92.dp)
        )

        invoicePaymentBooking?.let { booking ->
            InvoicePaymentMethodSheet(
                booking = booking,
                methods = state.paymentMethods,
                isLoading = state.isLoadingPaymentMethods,
                error = state.paymentMethodsError,
                onRetry = { viewModel.loadPaymentMethodsForInvoice(force = true) },
                onDismiss = { invoicePaymentBooking = null },
                allowCash = !(booking.paymentType == "dp" && (booking.paidAmount ?: 0.0) <= 0.0),
                onOnline = { method ->
                    booking.id?.let { bookingId ->
                        val paid = booking.paidAmount ?: 0.0
                        val total = booking.totalAmount ?: 0.0
                        val isDpUnpaid = booking.paymentType == "dp" && paid <= 0.0
                        val remaining = booking.remainingAmount ?: (total - paid)
                        val amount = if (isDpUnpaid) {
                            booking.dpAmount ?: (total * 0.5)
                        } else remaining
                        val isRemaining = !isDpUnpaid &&
                            (booking.paymentStatus in setOf("dp_paid", "partial") ||
                                (paid > 0.0 && remaining < total - 0.01))
                        val methodsCsv = method.toMidtransCodes()?.joinToString(",").orEmpty()
                        invoicePaymentBooking = null
                        onNavigateToPayment(
                            bookingId,
                            isDpUnpaid,
                            amount,
                            isRemaining,
                            methodsCsv
                        )
                    }
                },
                onCash = { if (booking.paymentType != "dp" || (booking.paidAmount ?: 0.0) > 0.0) showCashConfirmation = true }
            )
        }

        if (showCashConfirmation) {
            val booking = invoicePaymentBooking
            if (booking != null) {
                val remaining = booking.remainingAmount
                    ?: ((booking.totalAmount ?: 0.0) - (booking.paidAmount ?: 0.0))
                val isSubmitting = state.payAtClinicLoadingId == booking.id

                AlertDialog(
                    onDismissRequest = { if (!isSubmitting) showCashConfirmation = false },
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
                                "Status baru menjadi lunas setelah kasir mengonfirmasi uang diterima. Tunjukkan halaman ini saat tiba.",
                                fontSize = 12.sp,
                                lineHeight = 18.sp,
                                color = TextSecondary
                            )
                        }
                    },
                    confirmButton = {
                        Button(
                            onClick = { booking.id?.let(viewModel::requestPayAtClinic) },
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
                            onClick = { showCashConfirmation = false },
                            enabled = !isSubmitting
                        ) {
                            Text("Batal", color = Brand.primaryDeep, fontWeight = FontWeight.SemiBold)
                        }
                    }
                )
            }
        }

        // ── Unified floating bottom nav (PHASE 9) ──────────────────────
        com.christopheraldoo.petheal.ui.components.PetHealFloatingBottomNav(
            selected = com.christopheraldoo.petheal.ui.components.PetHealTab.Bookings,
            onSelect = onTabSelected,
            modifier = Modifier.align(Alignment.BottomCenter)
        )
    }
}

@Composable
private fun BookingHero(
    selectedTab: BookingTab,
    activeCount: Int,
    completedCount: Int,
    paymentAttentionCount: Int,
    outstandingCount: Int,
    hasBookings: Boolean,
    onNavigateBack: () -> Unit,
    onOpenFilter: () -> Unit,
    onSelectTab: (BookingTab) -> Unit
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
                horizontalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                BkHeroCircleButton(
                    onClick = onNavigateBack,
                    icon = Icons.Filled.ArrowBack,
                    description = "Kembali"
                )
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        text = "Booking Saya",
                        color = Color.White,
                        fontSize = 20.sp,
                        fontWeight = FontWeight.Bold,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    Text(
                        text = if (selectedTab == BookingTab.SCHEDULE) {
                            "Jadwal, antrian, dan pembayaran"
                        } else {
                            "Tagihan, DP, dan riwayat pembayaran"
                        },
                        color = Color.White.copy(alpha = 0.82f),
                        fontSize = 12.sp,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
                if (selectedTab == BookingTab.SCHEDULE) {
                    BkHeroCircleButton(
                        onClick = onOpenFilter,
                        icon = Icons.Filled.FilterList,
                        description = "Filter dan urutan"
                    )
                }
            }

            Spacer(Modifier.height(16.dp))

            BookingTabRow(
                selectedTab = selectedTab,
                outstandingCount = outstandingCount,
                onSelect = onSelectTab
            )

            if (selectedTab == BookingTab.SCHEDULE && hasBookings) {
                Spacer(Modifier.height(14.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    BkHeroStat("Aktif", activeCount.toString(), Modifier.weight(1f))
                    BkHeroStat("Selesai", completedCount.toString(), Modifier.weight(1f))
                    BkHeroStat("Perlu bayar", paymentAttentionCount.toString(), Modifier.weight(1f))
                }
            }
        }
    }
}

/** Tombol bulat translusen di atas gradasi hero. */
@Composable
private fun BkHeroCircleButton(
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
        Icon(icon, contentDescription = description, tint = Color.White, modifier = Modifier.size(20.dp))
    }
}

/** Angka ringkas di atas hero — bentuk sama dengan Beranda & Rekam Medis. */
@Composable
private fun BkHeroStat(label: String, value: String, modifier: Modifier = Modifier) {
    Column(
        modifier = modifier
            .clip(RoundedCornerShape(14.dp))
            .background(Color.White.copy(alpha = 0.16f))
            .padding(horizontal = 10.dp, vertical = 9.dp),
        verticalArrangement = Arrangement.spacedBy(2.dp)
    ) {
        Text(
            text = label,
            color = Color.White.copy(alpha = 0.88f),
            fontSize = 9.5.sp,
            fontWeight = FontWeight.Medium,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis
        )
        Text(
            text = value,
            color = Color.White,
            fontSize = 15.sp,
            fontWeight = FontWeight.Bold,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis
        )
    }
}

@Composable
private fun BookingTabRow(
    selectedTab: BookingTab,
    outstandingCount: Int,
    onSelect: (BookingTab) -> Unit
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(16.dp))
            .background(Color.White.copy(alpha = 0.22f))
            .padding(4.dp),
        horizontalArrangement = Arrangement.spacedBy(4.dp)
    ) {
        BookingTabItem(
            label = "Jadwal",
            selected = selectedTab == BookingTab.SCHEDULE,
            badgeCount = null,
            onClick = { onSelect(BookingTab.SCHEDULE) },
            modifier = Modifier.weight(1f)
        )
        BookingTabItem(
            label = "Tagihan",
            selected = selectedTab == BookingTab.INVOICES,
            badgeCount = outstandingCount.takeIf { it > 0 },
            onClick = { onSelect(BookingTab.INVOICES) },
            modifier = Modifier.weight(1f)
        )
    }
}

@Composable
private fun BookingTabItem(
    label: String,
    selected: Boolean,
    badgeCount: Int?,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    val background by animateColorAsState(
        targetValue = if (selected) Color.White else Color.Transparent,
        animationSpec = tween(180)
    )
    val contentColor = if (selected) Brand.primaryDeep else Color.White.copy(alpha = 0.98f)

    Box(
        modifier = modifier
            .heightIn(min = 40.dp)
            .clip(RoundedCornerShape(13.dp))
            .background(background)
            .clickable(onClick = onClick)
            .padding(vertical = 9.dp),
        contentAlignment = Alignment.Center
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(
                text = label,
                fontSize = 13.sp,
                fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
                color = contentColor
            )
            badgeCount?.let { count ->
                Spacer(Modifier.width(6.dp))
                Box(
                    modifier = Modifier
                        .size(18.dp)
                        .clip(CircleShape)
                        .background(if (selected) WarningSoft else Color.White.copy(alpha = 0.25f)),
                    contentAlignment = Alignment.Center
                ) {
                    Text(
                        text = if (count > 9) "9+" else count.toString(),
                        fontSize = 9.sp,
                        fontWeight = FontWeight.Bold,
                        color = if (selected) WarningDeep else Color.White
                    )
                }
            }
        }
    }
}

/** Chip filter yang sedang aktif — ketuk untuk melepas. */
@Composable
private fun ActiveFilterChips(
    dateLabel: String?,
    sortLabel: String?,
    onClearDate: () -> Unit,
    onClearSort: () -> Unit,
    onResetAll: () -> Unit
) {
    Row(
        modifier = Modifier.fillMaxWidth(),
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        dateLabel?.let { ActiveFilterPill(label = it, onClear = onClearDate) }
        sortLabel?.let { ActiveFilterPill(label = it, onClear = onClearSort) }
        if (dateLabel == null && sortLabel == null) return@Row
        Spacer(Modifier.weight(1f))
        Text(
            text = "Atur ulang",
            fontSize = 11.5.sp,
            fontWeight = FontWeight.SemiBold,
            color = Brand.primaryDeep,
            modifier = Modifier
                .clip(RoundedCornerShape(10.dp))
                .clickable(onClick = onResetAll)
                .padding(horizontal = 6.dp, vertical = 8.dp)
        )
    }
}

@Composable
private fun ActiveFilterPill(label: String, onClear: () -> Unit) {
    Row(
        modifier = Modifier
            .clip(RoundedCornerShape(999.dp))
            .background(Brand.primarySoft)
            .clickable(onClick = onClear)
            .padding(start = 10.dp, end = 8.dp, top = 6.dp, bottom = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(4.dp)
    ) {
        Text(label, fontSize = 11.sp, fontWeight = FontWeight.SemiBold, color = Brand.primaryDeep)
        Icon(
            imageVector = Icons.Filled.Close,
            contentDescription = "Hapus filter",
            tint = Brand.primaryDeep,
            modifier = Modifier.size(13.dp)
        )
    }
}

/**
 * Get display label for date filter
 */
private fun getDateFilterLabel(filter: BookingDateFilter): String {
    return when (filter) {
        BookingDateFilter.ALL -> "Semua"
        BookingDateFilter.TODAY -> "Hari Ini"
        BookingDateFilter.TOMORROW -> "Besok"
        BookingDateFilter.THIS_WEEK -> "Minggu Ini"
        BookingDateFilter.THIS_MONTH -> "Bulan Ini"
    }
}

/**
 * Empty state khusus saat filter tanggal menghasilkan nol booking:
 * menegaskan filter yang aktif + selected date terlihat + reset jelas.
 * Mengikuti token warna/huruf layar ini (tanpa style baru).
 */
@Composable
private fun FilteredBookingsEmptyState(
    filterLabel: String,
    onClearFilter: () -> Unit,
    onResetAll: () -> Unit
) {
    Surface(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(22.dp),
        color = Surface,
        shadowElevation = 2.dp
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(20.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Box(
                modifier = Modifier
                    .size(56.dp)
                    .clip(CircleShape)
                    .background(Brand.primary.copy(alpha = 0.12f)),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    Icons.Filled.CalendarMonth,
                    contentDescription = null,
                    tint = Brand.primary,
                    modifier = Modifier.size(28.dp)
                )
            }
            Text(
                text = "Tidak ada booking ($filterLabel)",
                fontSize = 16.sp,
                fontWeight = FontWeight.Bold,
                color = OnBackground,
                textAlign = TextAlign.Center
            )
            Text(
                text = "Coba pilih tanggal lain atau atur ulang filter untuk melihat semua booking.",
                fontSize = 13.sp,
                lineHeight = 19.sp,
                color = TextSecondary,
                textAlign = TextAlign.Center
            )
            Button(
                onClick = onClearFilter,
                modifier = Modifier.heightIn(min = Dimens.MinTouchTarget),
                shape = RoundedCornerShape(14.dp),
                colors = ButtonDefaults.buttonColors(
                    containerColor = Brand.primary,
                    contentColor = Color.White
                )
            ) {
                Text("Tampilkan Semua", fontWeight = FontWeight.SemiBold, fontSize = 13.sp)
            }
            TextButton(onClick = onResetAll) {
                Text("Atur Ulang Filter", fontSize = 12.sp, color = Brand.primary)
            }
        }
    }
}

/**
 * Bottom sheet for filter and sort options
 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
private fun BookingFilterBottomSheet(
    currentSortOrder: BookingSortOrder,
    currentDateFilter: BookingDateFilter,
    onSortOrderChanged: (BookingSortOrder) -> Unit,
    onDateFilterChanged: (BookingDateFilter) -> Unit,
    onResetFilters: () -> Unit,
    onDismiss: () -> Unit
) {
    val bgColor = Color.White
    val textPrimary = OnBackground
    val textSecondary = TextSecondary

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        containerColor = bgColor
    ) {
        Column(
            modifier = Modifier.fillMaxWidth().padding(24.dp).padding(bottom = 32.dp),
            verticalArrangement = Arrangement.spacedBy(24.dp)
        ) {
            // Header
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text("Filter & Urutkan", fontSize = 18.sp, fontWeight = FontWeight.Bold, color = textPrimary)
                IconButton(onClick = onDismiss) {
                    Icon(Icons.Filled.Close, contentDescription = "Tutup", tint = textSecondary)
                }
            }

            // Sort Options
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Text("Urutkan", fontSize = 14.sp, fontWeight = FontWeight.SemiBold, color = textSecondary)
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    // Terbaru button
                    FilterChip(
                        selected = currentSortOrder == BookingSortOrder.NEWEST_FIRST,
                        onClick = { onSortOrderChanged(BookingSortOrder.NEWEST_FIRST) },
                        label = { Text("Terbaru", fontSize = 13.sp) },
                        leadingIcon = if (currentSortOrder == BookingSortOrder.NEWEST_FIRST) {
                            { Icon(Icons.Filled.Check, contentDescription = null, modifier = Modifier.size(16.dp)) }
                        } else null,
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = Brand.primary,
                            selectedLabelColor = OnPrimaryStrong,
                            selectedLeadingIconColor = OnPrimaryStrong
                        )
                    )
                    // Terlama button
                    FilterChip(
                        selected = currentSortOrder == BookingSortOrder.OLDEST_FIRST,
                        onClick = { onSortOrderChanged(BookingSortOrder.OLDEST_FIRST) },
                        label = { Text("Terlama", fontSize = 13.sp) },
                        leadingIcon = if (currentSortOrder == BookingSortOrder.OLDEST_FIRST) {
                            { Icon(Icons.Filled.Check, contentDescription = null, modifier = Modifier.size(16.dp)) }
                        } else null,
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = Brand.primary,
                            selectedLabelColor = OnPrimaryStrong,
                            selectedLeadingIconColor = OnPrimaryStrong
                        )
                    )
                }
            }

            // Date Filter Options
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Text("Filter Tanggal", fontSize = 14.sp, fontWeight = FontWeight.SemiBold, color = textSecondary)
                FlowRow(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    val dateFilters = listOf(
                        BookingDateFilter.ALL to "Semua",
                        BookingDateFilter.TODAY to "Hari Ini",
                        BookingDateFilter.TOMORROW to "Besok",
                        BookingDateFilter.THIS_WEEK to "Minggu Ini",
                        BookingDateFilter.THIS_MONTH to "Bulan Ini"
                    )
                    dateFilters.forEach { (filter, label) ->
                        FilterChip(
                            selected = currentDateFilter == filter,
                            onClick = { onDateFilterChanged(filter) },
                            label = { Text(label, fontSize = 13.sp) },
                            leadingIcon = if (currentDateFilter == filter) {
                                { Icon(Icons.Filled.Check, contentDescription = null, modifier = Modifier.size(16.dp)) }
                            } else null,
                            colors = FilterChipDefaults.filterChipColors(
                                selectedContainerColor = Brand.primary,
                                selectedLabelColor = OnPrimaryStrong,
                                selectedLeadingIconColor = OnPrimaryStrong
                            )
                        )
                    }
                }
            }

            // Reset Button
            OutlinedButton(
                onClick = {
                    onResetFilters()
                    onDismiss()
                },
                modifier = Modifier.fillMaxWidth().height(48.dp),
                shape = RoundedCornerShape(12.dp),
                border = BorderStroke(1.dp, ErrorStrong),
                colors = ButtonDefaults.outlinedButtonColors(contentColor = ErrorStrong)
            ) {
                Icon(Icons.Filled.Refresh, contentDescription = null, modifier = Modifier.size(18.dp))
                Spacer(Modifier.width(8.dp))
                Text("Reset Filter", fontWeight = FontWeight.Medium)
            }
        }
    }
}

@Composable
private fun BookingCard(
    booking: Booking,
    surface: Color,
    textPrimary: Color,
    textSecondary: Color,
    onClick: () -> Unit,
    onPayRemaining: ((Int) -> Unit)? = null, // Callback for paying remaining amount
    onCheckIn: ((Int) -> Unit)? = null,      // Ambil nomor antrian hari ini
    isCheckingIn: Boolean = false            // Request check-in sedang berjalan
) {
    val statusColor = when (booking.status?.lowercase()) {
        "confirmed" -> Brand.primaryDeep
        "pending" -> WarningDeep
        "cancelled" -> ErrorStrong
        "completed" -> InfoStrong
        else -> Neutral
    }
    val statusLabel = booking.status?.replaceFirstChar { it.uppercase() } ?: "—"

    // Check-in mandiri: hanya muncul pada hari jadwal untuk booking yang sudah
    // dikonfirmasi dan belum punya nomor antrian.
    val canCheckIn = onCheckIn != null && canCheckInNow(booking)

    // Booking hari ini yang belum bisa check-in: sebut alasannya di tempat
    // yang sama, bukan membiarkan pasien menebak.
    val todayWhyBlocked = when {
        onCheckIn == null || booking.id == null -> null
        booking.queueNumber != null -> null
        !isToday(booking.bookingDate) -> null
        !isConfirmedLike(booking.status) -> "Menunggu konfirmasi klinik sebelum bisa check-in."
        else -> null
    }

    val hasPaymentInfo = booking.paymentMethodId != null || booking.paymentStatus != null
    val hasRemainingBalance = (booking.totalAmount ?: 0.0) > (booking.paidAmount ?: 0.0)
    val shouldShowPayRemaining = booking.paymentType == "dp" &&
        (booking.paymentStatus == "dp_paid" || booking.paymentStatus == "partial") &&
        hasRemainingBalance &&
        booking.id != null &&
        onPayRemaining != null

    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(22.dp))
            .clickable(onClick = onClick),
        shape = RoundedCornerShape(22.dp),
        color = surface,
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
                BkDateTile(isoDate = booking.bookingDate)

                Column(
                    modifier = Modifier.weight(1f),
                    verticalArrangement = Arrangement.spacedBy(1.dp)
                ) {
                    Text(
                        text = listOfNotNull(
                            booking.pet?.name?.takeIf { it.isNotBlank() },
                            speciesLabelOf(booking.pet?.species).takeIf { it.isNotBlank() }
                        ).joinToString(" · ").ifBlank { "Hewan" },
                        fontSize = 14.5.sp,
                        fontWeight = FontWeight.Bold,
                        color = textPrimary,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    Text(
                        text = booking.doctor?.name ?: "Dokter",
                        fontSize = 12.sp,
                        color = textSecondary,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    // MULTI-CLINIC: klinik transaksi. Pasien bisa booking di
                    // beberapa klinik, jadi baris ini yang membedakan kartu
                    // satu dengan lainnya. Hilang bila server tidak mengirim
                    // klinik — tidak diganti klinik lain.
                    booking.clinic?.name?.takeIf { it.isNotBlank() }?.let { clinicName ->
                        Row(
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(4.dp)
                        ) {
                            Icon(
                                imageVector = Icons.Filled.Business,
                                contentDescription = null,
                                tint = TextTertiary,
                                modifier = Modifier.size(11.dp)
                            )
                            Text(
                                text = clinicName,
                                fontSize = 11.sp,
                                fontWeight = FontWeight.Medium,
                                color = Brand.primaryDeep,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                        }
                    }
                }

                Surface(
                    shape = RoundedCornerShape(999.dp),
                    color = statusColor.copy(alpha = 0.12f)
                ) {
                    Text(
                        text = statusLabel,
                        color = statusColor,
                        fontSize = 10.5.sp,
                        fontWeight = FontWeight.Bold,
                        modifier = Modifier.padding(horizontal = 10.dp, vertical = 5.dp),
                        maxLines = 1
                    )
                }
            }

            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                BkMetaPill(
                    icon = Icons.Filled.Schedule,
                    label = booking.bookingTime?.takeIf { it.isNotBlank() } ?: "Jam menyusul"
                )
                if (booking.paymentType != null) {
                    BkMetaPill(
                        icon = if (booking.paymentType == "dp") Icons.Filled.Savings else Icons.Filled.Payment,
                        label = if (booking.paymentType == "dp") "DP" else "Bayar penuh"
                    )
                }
                Spacer(Modifier.weight(1f))
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        text = "Detail",
                        fontSize = 11.5.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = Brand.primaryDeep
                    )
                    Icon(
                        imageVector = Icons.Filled.ChevronRight,
                        contentDescription = null,
                        tint = Brand.primaryDeep,
                        modifier = Modifier.size(14.dp)
                    )
                }
            }

            // Antrian hanya ditampilkan bila pasien SUDAH punya nomor.
            // Tanpa nomor, tidak ada angka yang dikarang.
            if (booking.queueNumber != null) {
                QueueStrip(booking = booking, textSecondary = textSecondary)
            }

            if (hasPaymentInfo) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    val (paymentStatusText, paymentStatusColor) = when (booking.paymentStatus?.lowercase()) {
                        "paid" -> "Lunas" to SuccessDeep
                        "dp_paid" -> "DP dibayar" to WarningDeep
                        "dp_pending" -> "Menunggu DP" to InfoStrong
                        "partial" -> "Dibayar sebagian" to WarningDeep
                        "pending" -> "Belum dibayar" to ErrorStrong
                        "failed" -> "Gagal" to ErrorStrong
                        else -> (booking.paymentStatus?.replaceFirstChar { it.uppercase() }
                            ?: "Tidak diketahui") to Neutral
                    }
                    Text(
                        text = (booking.totalAmount ?: 0.0)
                            .takeIf { it > 0 }
                            ?.let { formatRupiah(it) }
                            ?: "Biaya belum ditetapkan",
                        fontSize = 12.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = textPrimary,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.weight(1f)
                    )
                    Surface(
                        shape = RoundedCornerShape(999.dp),
                        color = paymentStatusColor.copy(alpha = 0.12f)
                    ) {
                        Text(
                            text = paymentStatusText,
                            color = paymentStatusColor,
                            fontSize = 10.5.sp,
                            fontWeight = FontWeight.Bold,
                            modifier = Modifier.padding(horizontal = 10.dp, vertical = 5.dp)
                        )
                    }
                }
            }

            if (canCheckIn) {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Button(
                        onClick = { booking.id?.let { id -> onCheckIn?.invoke(id) } },
                        enabled = !isCheckingIn,
                        modifier = Modifier
                            .fillMaxWidth()
                            .heightIn(min = Dimens.MinTouchTarget),
                        colors = ButtonDefaults.buttonColors(
                            containerColor = Brand.primary,
                            contentColor = Color.White
                        ),
                        shape = RoundedCornerShape(14.dp)
                    ) {
                        Icon(
                            imageVector = Icons.Filled.HowToReg,
                            contentDescription = null,
                            modifier = Modifier.size(17.dp)
                        )
                        Spacer(Modifier.width(8.dp))
                        Text(
                            text = if (isCheckingIn) "Memproses check-in…" else "Check-in & ambil nomor antrian",
                            fontWeight = FontWeight.Bold,
                            fontSize = 13.sp
                        )
                    }
                    Text(
                        text = "Check-in hanya bisa dilakukan pada hari jadwal.",
                        fontSize = 11.sp,
                        color = textSecondary
                    )
                }
            }

            if (todayWhyBlocked != null) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Icon(
                        imageVector = Icons.Filled.Info,
                        contentDescription = null,
                        tint = TextTertiary,
                        modifier = Modifier.size(14.dp)
                    )
                    Text(todayWhyBlocked, fontSize = 11.sp, color = textSecondary)
                }
            }

            if (shouldShowPayRemaining) {
                Button(
                    onClick = { booking.id?.let { id -> onPayRemaining?.invoke(id) } },
                    modifier = Modifier
                        .fillMaxWidth()
                        .heightIn(min = Dimens.MinTouchTarget),
                    colors = ButtonDefaults.buttonColors(
                        containerColor = InfoStrong,
                        contentColor = Color.White
                    ),
                    shape = RoundedCornerShape(14.dp)
                ) {
                    Icon(
                        imageVector = Icons.Filled.Payment,
                        contentDescription = null,
                        modifier = Modifier.size(16.dp)
                    )
                    Spacer(Modifier.width(6.dp))
                    Text("Bayar sisa (lunas)", fontWeight = FontWeight.Bold, fontSize = 13.sp)
                }
            }
        }
    }
}

/** Blok tanggal ringkas: angka hari + bulan singkat. */
@Composable
private fun BkDateTile(isoDate: String?) {
    val date = remember(isoDate) {
        runCatching { LocalDate.parse(isoDate?.take(10)) }.getOrNull()
    }
    Column(
        modifier = Modifier
            .size(52.dp)
            .clip(RoundedCornerShape(15.dp))
            .background(Brand.primarySoft),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Text(
            text = date?.dayOfMonth?.toString() ?: "—",
            color = Brand.primaryDeep,
            fontSize = 18.sp,
            fontWeight = FontWeight.Bold,
            maxLines = 1
        )
        Text(
            text = date?.format(DateTimeFormatter.ofPattern("MMM", Locale("id", "ID"))) ?: "tgl",
            color = Brand.primaryDeep.copy(alpha = 0.85f),
            fontSize = 10.sp,
            fontWeight = FontWeight.SemiBold,
            maxLines = 1
        )
    }
}

/** Chip kecil (jam / tipe pembayaran) di dalam kartu booking. */
@Composable
private fun BkMetaPill(icon: androidx.compose.ui.graphics.vector.ImageVector, label: String) {
    Row(
        modifier = Modifier
            .clip(RoundedCornerShape(999.dp))
            .background(SurfaceVariant)
            .padding(horizontal = 9.dp, vertical = 5.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(4.dp)
    ) {
        Icon(icon, contentDescription = null, tint = Brand.primaryDeep, modifier = Modifier.size(12.dp))
        Text(
            text = label,
            fontSize = 10.5.sp,
            fontWeight = FontWeight.SemiBold,
            color = TextSecondary,
            maxLines = 1
        )
    }
}

/**
 * Apakah tanggal booking (format server `Y-m-d`) adalah hari ini?
 *
 * Perbandingan dilakukan pada tanggal yang sudah dinormalisasi: nilai null,
 * "", atau format dengan jam di belakangnya tidak boleh membuat tombol
 * check-in hilang tanpa penjelasan.
 */
private fun isToday(date: String?): Boolean {
    val raw = date?.trim().orEmpty()
    if (raw.isBlank()) return false

    return try {
        // Ambil bagian tanggal saja (server bisa mengirim "2026-11-11" atau
        // ISO lengkap "2026-11-11T00:00:00.000000Z").
        LocalDate.parse(raw.take(10)) == LocalDate.now()
    } catch (_: Exception) {
        false
    }
}

/**
 * Status booking dianggap "sudah dikonfirmasi" meski staf menyimpannya dengan
 * huruf besar, spasi, atau garis bawah. Sebelumnya hanya `== "confirmed"` yang
 * lolos, sehingga tombol check-in bisa tidak pernah tampil.
 */
private fun isConfirmedLike(status: String?): Boolean =
    status?.trim()?.lowercase()?.replace(" ", "_") == "confirmed"

/**
 * Warna & teks status antrian.
 *
 * Status punya nada berbeda karena maknanya berbeda: hanya "Dipanggil" yang
 * menuntut tindakan pasien. Status lain sengaja lebih kalem supaya "Dipanggil"
 * tidak tenggelam di antara status biasa.
 */
private data class QueueTone(
    val label: String,
    val hint: String,
    val accent: Color,
    val container: Color,
    val textColor: Color = accent,
)

/**
 * Nomor antrian pasien + posisi tunggu.
 *
 * Hanya dirender bila pasien sudah punya nomor. Ketika posisi null (sudah
 * dipanggil/ditangani/selesai), angka "di depan Anda" disembunyikan supaya
 * tidak menampilkan "0 antrian" yang menyesatkan.
 */
@Composable
private fun QueueStrip(booking: Booking, textSecondary: Color) {
    val doctorName = booking.doctor?.name?.takeIf { it.isNotBlank() }

    val tone = when (booking.queueStatus) {
        "waiting" -> QueueTone(
            label = "Menunggu",
            hint = "Nomor antrian sudah terbit. Tunggu panggilan dokter.",
            accent = Brand.primary,
            container = Brand.primary.copy(alpha = 0.08f),
            textColor = Brand.primaryDeep
        )
        "called" -> QueueTone(
            label = "Dipanggil",
            hint = if (doctorName != null) {
                "Giliran Anda. Silakan menuju ruang dokter $doctorName."
            } else {
                "Giliran Anda. Silakan menuju ruang dokter."
            },
            accent = Tertiary,
            container = TertiaryLight,
            textColor = Brand.amberText
        )
        "in_service" -> QueueTone(
            label = "Sedang diperiksa dokter",
            hint = "Pemeriksaan sedang berlangsung.",
            accent = InfoStrong,
            container = InfoSoft,
            textColor = Brand.skyDeep
        )
        "done" -> QueueTone(
            label = "Selesai",
            hint = "Pemeriksaan selesai. Hasil rekam medis tersedia di aplikasi.",
            accent = Success,
            container = SuccessSoft
        )
        "no_show" -> QueueTone(
            label = "Tidak datang",
            hint = "Pasien tidak merespons panggilan. Hubungi klinik bila perlu dipanggil ulang.",
            accent = Neutral,
            container = SurfaceMuted
        )
        else -> QueueTone(
            label = "Menunggu",
            hint = "Nomor antrian sudah terbit. Tunggu panggilan dokter.",
            accent = Brand.primary,
            container = Brand.primary.copy(alpha = 0.08f),
            textColor = Brand.primaryDeep
        )
    }

    // Label format dari backend (mis. "A-01"). Format ulang di app hanya
    // sebagai cadangan bila server belum mengirim `queue_label`.
    val queueLabel = booking.queueLabel
        ?: booking.queueNumber?.let { String.format("A-%02d", it) }
        ?: "-"

    Surface(
        shape = RoundedCornerShape(14.dp),
        color = tone.container
    ) {
        Column(
            Modifier.fillMaxWidth().padding(horizontal = 14.dp, vertical = 10.dp),
            verticalArrangement = Arrangement.spacedBy(6.dp)
        ) {
            Row(
                Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.CenterVertically) {
                    Box(
                        Modifier.size(36.dp).clip(RoundedCornerShape(12.dp)).background(tone.accent),
                        contentAlignment = Alignment.Center
                    ) {
                        Text(
                            queueLabel,
                            color = Color.White,
                            fontSize = 13.sp,
                            fontWeight = FontWeight.Bold
                        )
                    }
                    Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                        Text("Nomor antrian", fontSize = 11.sp, color = textSecondary)
                        Text(tone.label, fontSize = 13.sp, fontWeight = FontWeight.Bold, color = tone.textColor)
                    }
                }

                booking.queuePosition?.let { position ->
                    Column(horizontalAlignment = Alignment.End, verticalArrangement = Arrangement.spacedBy(2.dp)) {
                        Text("Di depan Anda", fontSize = 11.sp, color = textSecondary)
                        Text(
                            if (position == 0) "Giliran Anda" else "$position antrian lagi",
                            fontSize = 13.sp,
                            fontWeight = FontWeight.Bold,
                            color = tone.textColor
                        )
                    }
                }
            }

            Text(
                tone.hint,
                fontSize = 11.sp,
                lineHeight = 16.sp,
                color = textSecondary
            )
        }
    }
}

// ══════════════════════════════════════════════════════════════════════════════
//  BOOKING DETAIL SCREEN
// ══════════════════════════════════════════════════════════════════════════════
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
                        shape = RoundedCornerShape(14.dp),
                        enabled = canProceed,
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
