package com.christopheraldoo.petheal.ui.screens.settings

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.local.PreferencesManager
import com.christopheraldoo.petheal.data.repository.ClinicRepository
import com.christopheraldoo.petheal.data.repository.DiscoveryRepository
import com.christopheraldoo.petheal.data.repository.Result
import com.christopheraldoo.petheal.util.ClinicContact
import com.christopheraldoo.petheal.util.buildClinicHelpMessage
import com.christopheraldoo.petheal.util.buildClinicReportMessage
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.launch
import javax.inject.Inject

/**
 * State halaman Bantuan & Dukungan.
 *
 * Kontak bersumber dari Clinic Profile lewat [ClinicRepository], sama seperti
 * sheet Bantuan di alur booking — jadi admin hanya mengelola nomor di satu
 * tempat dan seluruh aplikasi ikut berubah.
 */
data class HelpSupportUiState(
    val contact: ClinicContact? = null,
    // Klinik terdekat dari titik lokasi pengguna. Dipakai halaman ini sebagai
    // kontak utama — termasuk tombol darurat — karena pengguna baru belum
    // tentu punya klinik transaksi, sedangkan bantuan tetap harus tersedia.
    val nearestClinic: ClinicContact? = null,
    val nearestAddress: String? = null,
    val nearestDistanceText: String? = null,
    val nearestIsOpen: Boolean? = null,
    val locationMissing: Boolean = false,
    val helpMessage: String = "",
    val reportMessage: String = "",
    val isLoading: Boolean = false,
    val isLocating: Boolean = false,
    val error: String? = null
)

@HiltViewModel
class HelpSupportViewModel @Inject constructor(
    private val clinicRepository: ClinicRepository,
    private val discoveryRepository: DiscoveryRepository,
    private val preferencesManager: PreferencesManager
) : ViewModel() {

    private val _state = MutableStateFlow(HelpSupportUiState())
    val state: StateFlow<HelpSupportUiState> = _state.asStateFlow()

    fun loadSupportContact(forceRefresh: Boolean = false) {
        if (_state.value.isLoading) return
        viewModelScope.launch {
            val userName = preferencesManager.userName.first()
            val clinicName = preferencesManager.clinicName.first()
            val helpMessage = buildClinicHelpMessage(
                clinicName = clinicName,
                userName = userName,
                doctorName = null,
                serviceName = null,
                date = null,
                time = null,
                topic = "layanan klinik"
            )
            val reportMessage = buildClinicReportMessage(clinicName, userName)

            val current = _state.value
            _state.value = current.copy(
                helpMessage = helpMessage,
                reportMessage = reportMessage,
                isLoading = current.contact == null,
                error = null
            )

            when (val result = clinicRepository.getSupportContact(forceRefresh)) {
                is Result.Success -> _state.value = _state.value.copy(
                    contact = result.data,
                    isLoading = false,
                    error = null
                )
                is Result.Error -> _state.value = _state.value.copy(
                    isLoading = false,
                    // Kontak klinik transaksi bersifat cadangan: kegagalannya
                    // tidak boleh menutup halaman. Error utama hanya berasal
                    // dari pemuatan klinik terdekat di bawah.
                    error = null
                )
                else -> _state.value = _state.value.copy(isLoading = false)
            }
        }
    }

    /**
     * Muat klinik terdekat memakai titik lokasi tersimpan.
     *
     * Bila lokasi belum ada, daftar tetap diminta tanpa `lat`/`lng`: backend
     * mengembalikan klinik aktif (urut nama) sehingga nomor telepon masih bisa
     * dipakai. UI menandai bahwa jarak belum tersedia, bukan menampilkan 0 km.
     */
    fun loadNearestClinic(forceRefresh: Boolean = false) {
        if (_state.value.isLocating) return
        viewModelScope.launch {
            _state.value = _state.value.copy(
                isLocating = true,
                isLoading = _state.value.nearestClinic == null,
                error = null
            )
            val location = runCatching { discoveryRepository.currentLocation() }.getOrNull()
            val query = DiscoveryRepository.ClinicQuery(
                sort = DiscoveryRepository.DiscoverySort.NEAREST
            )
            when (val result = discoveryRepository.loadClinics(query, forceRefresh)) {
                is Result.Success -> {
                    val candidates = result.data
                    val clinic = candidates.firstOrNull {
                        !it.phone.isNullOrBlank()
                    } ?: candidates.firstOrNull()
                    if (clinic == null) {
                        _state.value = _state.value.copy(
                            isLocating = false,
                            isLoading = false,
                            locationMissing = location == null,
                            error = "Belum ada klinik yang bisa dihubungi saat ini."
                        )
                        return@launch
                    }
                    // Email tidak ikut di kartu daftar; ambil detail hanya bila
                    // nomor tidak ada sebagai cadangan kontak tertulis.
                    val detail = if (clinic.slug.isNullOrBlank()) null else {
                        runCatching {
                            discoveryRepository.loadClinicDetail(clinic.slug)
                        }.getOrNull()
                    }
                    val detailData = when (val d = detail) {
                        is Result.Success -> d.data
                        else -> null
                    }
                    val email = detailData?.email
                    val phone = clinic.phone ?: detailData?.phone
                    _state.value = _state.value.copy(
                        nearestClinic = ClinicContact(
                            clinicName = clinic.name ?: detailData?.name,
                            phone = phone,
                            email = email
                        ),
                        nearestAddress = clinic.address ?: detailData?.address,
                        nearestDistanceText = clinic.distanceText
                            ?: (clinic.distanceKm?.let { formatDistance(it) }),
                        nearestIsOpen = clinic.isOpenNow ?: detailData?.isOpenNow,
                        locationMissing = location == null,
                        isLocating = false,
                        isLoading = false,
                        error = null
                    )
                }
                is Result.Error -> _state.value = _state.value.copy(
                    isLocating = false,
                    isLoading = false,
                    locationMissing = location == null,
                    error = if (_state.value.contact == null) {
                        result.message.ifBlank { "Kontak klinik belum bisa dimuat." }
                    } else null
                )
                else -> _state.value = _state.value.copy(isLocating = false, isLoading = false)
            }
        }
    }

    private fun formatDistance(km: Double): String =
        if (km < 1.0) "${(km * 1000).toInt()} m" else String.format(java.util.Locale.US, "%.1f km", km)
}
