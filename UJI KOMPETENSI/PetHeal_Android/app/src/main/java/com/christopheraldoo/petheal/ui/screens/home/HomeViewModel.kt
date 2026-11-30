package com.christopheraldoo.petheal.ui.screens.home

import android.content.Context
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.local.PreferencesManager
import com.christopheraldoo.petheal.data.model.Booking
import com.christopheraldoo.petheal.data.model.DashboardData
import com.christopheraldoo.petheal.data.model.MedicalRecord
import com.christopheraldoo.petheal.data.model.Vaccination
import com.christopheraldoo.petheal.data.repository.AuthRepository
import com.christopheraldoo.petheal.data.repository.BookingRepository
import com.christopheraldoo.petheal.data.repository.DashboardRepository
import com.christopheraldoo.petheal.data.repository.DoctorRepository
import com.christopheraldoo.petheal.data.repository.NotificationRepository
import com.christopheraldoo.petheal.data.repository.Result
import com.christopheraldoo.petheal.util.DoctorListing
import com.christopheraldoo.petheal.util.DoctorListingMapper
import com.christopheraldoo.petheal.util.LocationHelper
import dagger.hilt.android.lifecycle.HiltViewModel
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.async
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.launch
import javax.inject.Inject
import kotlinx.coroutines.Job

data class HomeUiState(
    val userName: String = "",
    val userPhoto: String? = null,
    // PHASE 7: dynamic tenant branding (backend-owned, safe fallbacks).
    /**
     * Klinik yang terakhir dipakai — HANYA untuk branding/label, bukan klaim
     * bahwa pasien terikat ke klinik itu. Satu pasien bisa berobat di banyak
     * klinik, jadi Beranda menyebut klinik aktif sebagai "terakhir dipakai".
     */
    val clinicName: String? = null,
    val clinicLogo: String? = null,
    val clinicColor: String? = null,
    val upcomingBooking: Booking? = null,
    val isLoading: Boolean = true,
    val isBookingLoading: Boolean = false,
    val unreadNotificationCount: Int = 0,
    val totalPets: Int = 0,
    val activePets: Int = 0,
    val pendingBookings: Int = 0,
    val confirmedBookings: Int = 0,
    val paymentAttentionCount: Int = 0,
    val outstandingAmount: Double = 0.0,
    val totalVisits: Int = 0,
    val totalSpent: Double = 0.0,
    val followUpDueCount: Int = 0,
    val dueVaccinationCount: Int = 0,
    val overdueVaccinationCount: Int = 0,
    val recentVisits: List<MedicalRecord> = emptyList(),
    val dueSoonVaccinations: List<Vaccination> = emptyList(),
    val dashboardSummary: String = "",
    val loadError: String? = null,
    // PHASE 9: finished visits whose doctor has not been rated yet (max 3).
    // Shown once as a gentle reminder — never a nag.
    val pendingReviews: List<PendingReview> = emptyList(),
    /**
     * MULTI-CLINIC (2026-11-09): dokter terdekat dari lokasi user, sudah
     * membawa nama klinik & jarak. Kosong = belum ada lokasi / belum dimuat —
     * seksi disembunyikan, bukan diisi contoh.
     */
    val nearbyDoctors: List<DoctorListing> = emptyList(),
    val nearbyHasLocation: Boolean = false,
    val nearbyLoadError: String? = null,
    val isNearbyLoading: Boolean = false,
    /**
     * Pesan sekali-tampil untuk aksi "Aktifkan lokasi" di Beranda.
     * Dipakai saat lokasi tetap tidak didapat (GPS mati / tidak ada fix) supaya
     * tombol tidak terasa diam. Dibersihkan lewat [clearNearbyMessage].
     */
    val nearbyMessage: String? = null,
    /**
     * Kartu "Siapkan akun" di Beranda. Nomor telepon & foto dipakai untuk
     * menghitung apa yang belum lengkap; kartu hanya tampil sampai pengguna
     * menutupnya sekali (disimpan per user id).
     */
    val profilePhone: String? = null,
    val hasProfilePhoto: Boolean = false,
    val setupDismissed: Boolean = false
)

/**
 * PHASE 9: one finished visit awaiting a doctor rating.
 */
data class PendingReview(
    val bookingId: Int,
    val doctorId: Int,
    val doctorName: String,
    val doctorPhoto: String?,
    val specialization: String?,
    val visitDate: String?
)

@HiltViewModel
class HomeViewModel @Inject constructor(
    @ApplicationContext private val context: Context,
    private val dashboardRepository: DashboardRepository,
    private val preferencesManager: PreferencesManager,
    private val authRepository: AuthRepository,
    private val notificationRepository: NotificationRepository,
    private val bookingRepository: BookingRepository,
    private val doctorRepository: DoctorRepository
) : ViewModel() {

    private val _uiState = MutableStateFlow(HomeUiState())
    val uiState: StateFlow<HomeUiState> = _uiState.asStateFlow()
    private var lastLoadAt = 0L

    init {
        // 1. Observe DataStore userName live — updates UI the moment it changes (INSTANT)
        viewModelScope.launch {
            preferencesManager.userName.collect { name ->
                if (!name.isNullOrBlank()) {
                    _uiState.value = _uiState.value.copy(
                        userName = name.trim(),
                        isLoading = false // Cache loaded, stop global loading
                    )
                } else if (_uiState.value.isLoading) {
                    // If still loading and name is null, keep loading
                } else {
                    // If loaded and name is null, stop loading
                    _uiState.value = _uiState.value.copy(isLoading = false)
                }
            }
        }
        // ... (photo observer) ...
        viewModelScope.launch {
            preferencesManager.userPhoto.collect { photo ->
                _uiState.value = _uiState.value.copy(
                    userPhoto = photo,
                    hasProfilePhoto = !photo.isNullOrBlank()
                )
            }
        }
        // Kartu persiapan akun: bandingkan pemilik kartu yang sudah menutup
        // dengan user id aktif. Logout membersihkan nilai ini (lihat
        // PreferencesManager.clearSession).
        viewModelScope.launch {
            preferencesManager.userId.collect { id ->
                val dismissedFor = runCatching {
                    preferencesManager.homeSetupDismissedFor.first()
                }.getOrNull()
                _uiState.value = _uiState.value.copy(
                    setupDismissed = id != null && id == dismissedFor
                )
            }
        }
        // ... (notification observer) ...
        viewModelScope.launch {
            notificationRepository.unreadCount.collect { count ->
                _uiState.value = _uiState.value.copy(unreadNotificationCount = count)
            }
        }
        // PHASE 7: tenant branding follows persisted clinic choice.
        viewModelScope.launch {
            preferencesManager.clinicName.collect { name ->
                _uiState.value = _uiState.value.copy(clinicName = name)
            }
        }
        viewModelScope.launch {
            preferencesManager.clinicLogo.collect { logo ->
                _uiState.value = _uiState.value.copy(clinicLogo = logo)
            }
        }
        viewModelScope.launch {
            preferencesManager.clinicColor.collect { color ->
                _uiState.value = _uiState.value.copy(clinicColor = color)
            }
        }

        loadBookingData()
        loadNearbyDoctors()
    }

    // ── MULTI-CLINIC: dokter terdekat dari lokasi user ─────────────────────

    /**
     * Isi seksi "Dokter terdekat".
     *
     * Lokasi diambil dari preferensi (titik yang sudah dipilih user di layar
     * lain). Bila belum ada dan izin lokasi SUDAH diberikan, satu fix GPS
     * dipakai sekali; selain itu seksi tetap kosong — tidak pernah meminta
     * izin dari Beranda dan tidak pernah mengarang jarak.
     */
    private var nearbyJob: Job? = null
    private var lastNearbyLoadAt = 0L
    private var pendingReviewJob: Job? = null
    private var lastPendingReviewCheckAt = 0L

    fun loadNearbyDoctors(forceGps: Boolean = false) {
        // Kembali ke Beranda dalam <2 menit tidak perlu mengulang katalog
        // dokter yang sudah tampil. Tombol lokasi tetap memaksa.
        if (!forceGps &&
            _uiState.value.nearbyDoctors.isNotEmpty() &&
            System.currentTimeMillis() - lastNearbyLoadAt < 120_000
        ) {
            return
        }
        // Muat biasa: jangan tumpuk permintaan. Permintaan dari tombol
        // "Aktifkan lokasi" (forceGps) selalu dijalankan — bila pemuatan
        // sebelumnya masih berjalan, ia diganti supaya tombol tidak terasa
        // diam ketika diketuk berurutan.
        if (nearbyJob?.isActive == true) {
            if (!forceGps) return
            nearbyJob?.cancel()
        }
        nearbyJob = viewModelScope.launch {
            _uiState.value = _uiState.value.copy(
                isNearbyLoading = true,
                nearbyLoadError = null,
                nearbyMessage = null
            )

            val saved = runCatching { preferencesManager.userLocation.first() }.getOrNull()
            var location = saved
            var gpsMessage: String? = null
            if (location == null && forceGps) {
                if (!LocationHelper.hasPermission(context)) {
                    gpsMessage = "Izin lokasi belum diberikan."
                } else if (!LocationHelper.isLocationEnabled(context)) {
                    gpsMessage = "Layanan lokasi (GPS) belum aktif. Nyalakan lalu coba lagi."
                } else {
                    val fix = runCatching { LocationHelper.currentLocation(context) }.getOrNull()
                    if (fix is com.christopheraldoo.petheal.util.LocationResult.Success) {
                        location = com.christopheraldoo.petheal.data.model.UserLocation(
                            latitude = fix.latitude,
                            longitude = fix.longitude,
                            label = "Lokasi GPS"
                        )
                        runCatching { preferencesManager.saveUserLocation(location) }
                    } else {
                        // Izin ada dan GPS menyala, tetapi tidak ada titik dalam
                        // batas waktu: katakan apa adanya, jangan diam.
                        gpsMessage = "Lokasi belum terbaca. Coba lagi di area terbuka."
                    }
                }
            }

            when (val result = doctorRepository.getDoctors(forceRefresh = false)) {
                is Result.Success -> {
                    val listings = DoctorListingMapper.map(result.data, location)
                    val nearby = if (location != null) {
                        DoctorListingMapper.sortByDistance(listings)
                            .filter { it.distanceKm != null }
                            .take(NEARBY_LIMIT)
                    } else {
                        emptyList()
                    }
                    lastNearbyLoadAt = System.currentTimeMillis()
                    _uiState.value = _uiState.value.copy(
                        isNearbyLoading = false,
                        nearbyDoctors = nearby,
                        nearbyHasLocation = location != null,
                        nearbyLoadError = null,
                        nearbyMessage = gpsMessage
                    )
                }
                is Result.Error -> _uiState.value = _uiState.value.copy(
                    isNearbyLoading = false,
                    nearbyLoadError = result.message,
                    nearbyMessage = gpsMessage
                )
                else -> _uiState.value = _uiState.value.copy(
                    isNearbyLoading = false,
                    nearbyMessage = gpsMessage
                )
            }
        }
    }

    /** Pesan "Aktifkan lokasi" sudah ditampilkan; jangan ulang di recompose. */
    fun clearNearbyMessage() {
        if (_uiState.value.nearbyMessage != null) {
            _uiState.value = _uiState.value.copy(nearbyMessage = null)
        }
    }

    /**
     * Tutup kartu persiapan akun. Disimpan per user id supaya tidak muncul
     * lagi setelah aplikasi ditutup, tetapi akun lain tetap mendapatkannya.
     */
    fun dismissSetupCard() {
        viewModelScope.launch {
            val id = runCatching { preferencesManager.userId.first() }.getOrNull()
            preferencesManager.dismissHomeSetup(id)
            _uiState.value = _uiState.value.copy(setupDismissed = true)
        }
    }

    companion object {
        /** Berapa dokter ditampilkan di Beranda; sisanya lewat "Lihat semua". */
        const val NEARBY_LIMIT = 3
    }

    fun loadBookingData(quiet: Boolean = false) {
        viewModelScope.launch {
            // Mode quiet (kembali ke Beranda / aplikasi dibuka lagi): perbarui
            // diam-diam. Kegagalan sementara TIDAK memunculkan banner dan tidak
            // menutupi data lama.
            val silent = quiet
            if (!silent) {
                _uiState.value = _uiState.value.copy(isBookingLoading = true, loadError = null)
            }

            // Fetch fresh profile (in background to update cache) + upcoming bookings
            val profileDeferred = async {
                try {
                    val result = authRepository.getProfile()
                    if (result is Result.Success) {
                        val user = result.data
                        preferencesManager.saveUserInfo(
                            userId = user.id ?: 0,
                            email = user.email ?: "",
                            name = user.name ?: "",
                            photo = user.photo
                        )
                        _uiState.value = _uiState.value.copy(
                            profilePhone = user.phone,
                            hasProfilePhoto = !user.photo.isNullOrBlank()
                        )
                    }
                } catch (e: Exception) { /* silent */ }
            }

            val dashboardDeferred = async {
                // PHASE 7: via repository (VM no longer touches ApiService).
                var result = dashboardRepository.getDashboard()
                // Resume dari background sering menabrak koneksi yang baru
                // bangun (ngrok cold start / Wi-Fi berpindah). Satu percobaan
                // ulang mencegah banner error sesaat; mode manual tetap satu
                // percobaan supaya tombol retry terasa langsung.
                if (result is Result.Error && quiet) {
                    kotlinx.coroutines.delay(700)
                    result = dashboardRepository.getDashboard()
                }
                result
            }

            profileDeferred.await()
            when (val dashboardResult = dashboardDeferred.await()) {
                is Result.Success -> {
                    val dashboard = dashboardResult.data
                    lastLoadAt = System.currentTimeMillis()
                    _uiState.value = _uiState.value.copy(
                    upcomingBooking = dashboard.bookings.upcoming.firstOrNull(),
                    totalPets = dashboard.pets.total,
                    activePets = dashboard.pets.active,
                    pendingBookings = dashboard.bookings.pending,
                    confirmedBookings = dashboard.bookings.confirmed,
                    paymentAttentionCount = dashboard.payments.attentionCount,
                    outstandingAmount = dashboard.payments.outstandingAmount,
                    totalVisits = dashboard.medical.totalVisits,
                    totalSpent = dashboard.medical.totalSpent,
                    followUpDueCount = dashboard.medical.followUpDue,
                    dueVaccinationCount = dashboard.vaccinationAlerts.dueSoon.size,
                    overdueVaccinationCount = dashboard.vaccinationAlerts.overdue.size,
                    recentVisits = dashboard.medical.recentVisits,
                    dueSoonVaccinations = dashboard.vaccinationAlerts.dueSoon,
                    dashboardSummary = dashboard.summary,
                    isBookingLoading = false,
                    loadError = null
                )
            }
            else -> {
                val message = (dashboardResult as? Result.Error)?.message
                    ?: "Gagal memuat ringkasan"
                _uiState.value = _uiState.value.copy(
                    isBookingLoading = false,
                    // Quiet gagal → pertahankan data lama, jangan tampilkan banner.
                    loadError = if (silent) _uiState.value.loadError else message
                )
            }
        }
    }
    }

    // Keep loadHomeData for manual refresh (pull-to-refresh)
    fun refresh() {
        loadBookingData()
    }

    /**
     * Revalidasi ringan saat kembali ke Beranda (mis. setelah kirim review
     * atau buat booking di layar lain): hanya reload bila data lebih tua
     * dari [maxAgeMs], tanpa skeleton, tanpa error banner bila gagal.
     */
    fun refreshIfStale(maxAgeMs: Long = 60_000) {
        if (System.currentTimeMillis() - lastLoadAt < maxAgeMs) return
        loadBookingData(quiet = true)
        loadPendingReviews()
        // Kembali dari layar lain bisa berarti user baru mengatur/mengganti
        // lokasi — jarak dokter ikut diperbarui.
        loadNearbyDoctors()
    }

    /**
     * PHASE 9: find finished visits whose doctor has not been rated yet.
     *
     * Runs quietly once per Home session: completed bookings minus already
     * reviewed ones (via each doctor's review list) minus already nudged
     * ones (persisted). Any failure → no reminder, never an error state.
     */
    fun loadPendingReviews(force: Boolean = false) {
        // Pemeriksaan ini membaca 2 halaman booking + maksimal 5 daftar ulasan.
        // Jangan jalankan pada setiap kembali ke Beranda.
        if (!force && pendingReviewJob?.isActive == true) return
        if (!force && System.currentTimeMillis() - lastPendingReviewCheckAt < 10 * 60_000L) return

        pendingReviewJob = viewModelScope.launch {
            try {
                lastPendingReviewCheckAt = System.currentTimeMillis()
                val bookingsResult = bookingRepository.getBookings(maxPages = 2)
                if (bookingsResult !is Result.Success) return@launch
                val completed = bookingsResult.data.filter {
                    it.status == "completed" && it.id != null && it.doctorId != null
                }
                if (completed.isEmpty()) return@launch

                val prompted = preferencesManager.ratingPromptedIds.first()
                val fresh = completed.filter { it.id.toString() !in prompted }
                if (fresh.isEmpty()) return@launch

                // Bound network fan-out: at most 5 doctors' review lists.
                val doctorIds = fresh.mapNotNull { it.doctorId }.distinct().take(5)
                val reviewedBookingIds = mutableSetOf<Int>()
                for (doctorId in doctorIds) {
                    when (val r = doctorRepository.getDoctorReviews(doctorId)) {
                        is Result.Success ->
                            r.data.reviews?.mapNotNullTo(reviewedBookingIds) { it.bookingId }
                        else -> Unit
                    }
                }

                val pending = fresh
                    .filter { it.id != null && it.id !in reviewedBookingIds }
                    .sortedByDescending { it.bookingDate.orEmpty() }
                    .take(3)
                    .mapNotNull { booking ->
                        val doctorId = booking.doctorId ?: return@mapNotNull null
                        val bookingId = booking.id ?: return@mapNotNull null
                        PendingReview(
                            bookingId = bookingId,
                            doctorId = doctorId,
                            doctorName = booking.doctor?.name ?: "Dokter",
                            doctorPhoto = booking.doctor?.photo,
                            specialization = booking.doctor?.specialization,
                            visitDate = booking.bookingDate
                        )
                    }
                if (pending.isNotEmpty()) {
                    _uiState.value = _uiState.value.copy(pendingReviews = pending)
                }
            } catch (_: Exception) {
                // Silent — the reminder is a courtesy, never a blocker.
            }
        }
    }

    /** Dismiss the reminder (marks these visits as nudged — shown once). */
    fun markReviewsPrompted() {
        val ids = _uiState.value.pendingReviews.map { it.bookingId }
        if (ids.isEmpty()) return
        viewModelScope.launch {
            runCatching { preferencesManager.markRatingPrompted(ids) }
            _uiState.value = _uiState.value.copy(pendingReviews = emptyList())
        }
    }
}
