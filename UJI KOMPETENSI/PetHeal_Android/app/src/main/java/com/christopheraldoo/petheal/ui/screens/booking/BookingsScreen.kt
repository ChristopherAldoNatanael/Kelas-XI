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
import androidx.compose.ui.platform.testTag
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

internal const val TAG = "BookingPhoto"

/** Tag stabil untuk UI test layar booking. */
internal object BookingTestTags {
    const val Screen = "bookings_screen"
    const val List = "bookings_list"
    const val EmptyState = "bookings_empty_state"
    const val SubmitButton = "booking_submit_button"
    fun card(id: Int?): String = "booking_card_${id ?: "new"}"
}

private enum class BookingTab { SCHEDULE, INVOICES }

/**
 * Nomor antrian bisa diambil pasien bila booking HARI INI sudah dikonfirmasi
 * dan belum punya nomor. Satu definisi untuk kartu dan daftar, supaya tombol
 * tidak pernah hilang karena gerbangnya berbeda-beda.
 */
// Dipakai juga oleh BookingDetailScreen (file terpisah, paket sama).
internal fun canCheckInNow(booking: com.christopheraldoo.petheal.data.model.Booking): Boolean =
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
// internal (bukan private) supaya UI test bisa merender kartu satu buah tanpa
// seluruh layar; lihat app/src/androidTest/.../BookingCardUiTest.kt.
internal fun BookingCard(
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
            .testTag(BookingTestTags.card(booking.id))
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
// Dipakai juga oleh BookingDetailScreen.
internal fun isToday(date: String?): Boolean {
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

internal data class QueueTone(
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
// Dipakai juga oleh BookingDetailScreen (file terpisah, paket sama).
internal fun QueueStrip(booking: Booking, textSecondary: Color) {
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
        ?: booking.queueNumber?.let { String.format(java.util.Locale.US, "A-%02d", it) }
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
