package com.christopheraldoo.petheal.ui.screens.pet

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.model.CareSummaryData
import com.christopheraldoo.petheal.data.model.Pet
import com.christopheraldoo.petheal.data.model.PetRequest
import com.christopheraldoo.petheal.data.model.MedicalRecord
import com.christopheraldoo.petheal.data.model.Vaccination
import com.christopheraldoo.petheal.data.model.WeightChange
import com.christopheraldoo.petheal.data.model.WeightRecord
import com.christopheraldoo.petheal.data.repository.CaregiverRepository
import com.christopheraldoo.petheal.data.repository.PetRepository
import com.christopheraldoo.petheal.data.repository.MedicalRecordRepository
import com.christopheraldoo.petheal.data.repository.Result
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.async
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.supervisorScope
import java.io.File
import javax.inject.Inject

data class PetsUiState(
    val pets: List<Pet> = emptyList(),
    val isLoading: Boolean = false,
    val error: String? = null,
    val searchQuery: String = "",
    // true bila daftar berasal dari cache offline (jaringan gagal).
    val isFromCache: Boolean = false,
    val cachedAt: Long? = null
)

data class PetDetailUiState(
    val pet: Pet? = null,
    val medicalRecords: List<MedicalRecord> = emptyList(),
    val weightRecords: List<WeightRecord> = emptyList(),
    val weightChange: WeightChange? = null,
    val vaccinations: List<Vaccination> = emptyList(),
    val upcomingVaccinations: List<Vaccination> = emptyList(),
    val careSummary: CareSummaryData? = null,
    val isLoading: Boolean = false,
    val isHealthActionLoading: Boolean = false,
    val certificateBytes: ByteArray? = null,
    val error: String? = null,
    val healthMessage: String? = null,
    val isDeleted: Boolean = false
)

data class AddEditPetUiState(
    val isLoading: Boolean = false,
    val isSuccess: Boolean = false,
    // PHASE 7: name of the just-created pet for the success confirmation.
    val createdPetName: String? = null,
    val error: String? = null
)

@HiltViewModel
class PetsViewModel @Inject constructor(
    private val petRepository: PetRepository,
    private val medicalRecordRepository: MedicalRecordRepository,
    private val caregiverRepository: CaregiverRepository
) : ViewModel() {

    private var lastLoadedDetailPetId: Int? = null

    private val _uiState = MutableStateFlow(PetsUiState())
    val uiState: StateFlow<PetsUiState> = _uiState.asStateFlow()

    private val _detailState = MutableStateFlow(PetDetailUiState())
    val detailState: StateFlow<PetDetailUiState> = _detailState.asStateFlow()

    private val _addEditState = MutableStateFlow(AddEditPetUiState())
    val addEditState: StateFlow<AddEditPetUiState> = _addEditState.asStateFlow()

    init {
        loadPets()
    }    fun loadPets(forceRefresh: Boolean = false) {
        viewModelScope.launch {
            // If we already have data and not forced, show cached instantly then refresh silently
            val hasCachedData = _uiState.value.pets.isNotEmpty()
            if (!hasCachedData || forceRefresh) {
                _uiState.value = _uiState.value.copy(isLoading = true, error = null)
            }
            when (val result = petRepository.getPets()) {
                is Result.Success -> _uiState.value = _uiState.value.copy(
                    pets = result.data,
                    isLoading = false,
                    error = null,
                    isFromCache = result.fromCache,
                    cachedAt = result.cachedAt
                )
                is Result.Error -> _uiState.value = _uiState.value.copy(
                    error = result.message, isLoading = false
                )
                else -> Unit
            }
        }
    }

    fun loadPetDetail(id: Int, forceRefresh: Boolean = false) {
        // Data yang sudah ada di memori (detail terakhir atau daftar hewan) dipakai
        // lebih dulu. Sebelumnya layar menampilkan keadaan kosong selama jaringan
        // berjalan, dan satu kegagalan mengosongkan hewan yang sudah tampil.
        val cached = _detailState.value.pet?.takeIf { it.id == id }
            ?: _uiState.value.pets.firstOrNull { it.id == id }

        if (!forceRefresh && lastLoadedDetailPetId == id && cached != null) {
            return
        }

        viewModelScope.launch {
            _detailState.value = _detailState.value.copy(
                pet = cached,
                // `forceRefresh` berarti "ambil ulang dari server", bukan
                // "kosongkan layar": selama masih ada data di memori, layar tetap
                // menampilkannya sementara refresh berjalan di belakang.
                isLoading = cached == null,
                error = null,
                isDeleted = false
            )

            supervisorScope {
                when (val petResult = petRepository.getPet(id)) {
                    is Result.Success -> {
                        lastLoadedDetailPetId = id

                        if (petResult.data.isCaregiver) {
                            // Pengasuh hanya menerima ringkasan perawatan yang
                            // memang diizinkan server. Riwayat medis penuh,
                            // rekam berat, dan vaksinasi tidak diminta sama sekali
                            // agar tidak memicu 404 palsu di layar.
                            val summary = when (val careResult = caregiverRepository.getCareSummary(id)) {
                                is Result.Success -> careResult.data
                                else -> null
                            }

                            _detailState.value = _detailState.value.copy(
                                pet = petResult.data,
                                medicalRecords = emptyList(),
                                weightRecords = emptyList(),
                                weightChange = null,
                                vaccinations = emptyList(),
                                upcomingVaccinations = emptyList(),
                                careSummary = summary,
                                isLoading = false,
                                error = null
                            )
                            return@supervisorScope
                        }

                        val recordsDeferred = async {
                            medicalRecordRepository.getMedicalRecordsByPet(id, forceRefresh = forceRefresh)
                        }
                        val weightDeferred = async { petRepository.getWeightHistory(id) }
                        val vaccinationDeferred = async { petRepository.getVaccinations(id) }

                        val records = when (val recordsResult = recordsDeferred.await()) {
                            is Result.Success -> recordsResult.data
                            else -> _detailState.value.medicalRecords
                        }

                        val weightData = when (val weightResult = weightDeferred.await()) {
                            is Result.Success -> weightResult.data
                            else -> null
                        }

                        val vaccinations = when (val vaccinationResult = vaccinationDeferred.await()) {
                            is Result.Success -> vaccinationResult.data
                            else -> null
                        }

                        _detailState.value = _detailState.value.copy(
                            pet = petResult.data.copy(weight = weightData?.currentWeight ?: petResult.data.weight),
                            medicalRecords = records,
                            weightRecords = weightData?.records.orEmpty(),
                            weightChange = weightData?.weightChange,
                            vaccinations = vaccinations?.vaccinations.orEmpty(),
                            upcomingVaccinations = vaccinations?.upcomingDue.orEmpty(),
                            careSummary = null,
                            isLoading = false
                        )
                    }
                    is Result.Error -> _detailState.value = _detailState.value.copy(
                        // Data lama dipertahankan: kegagalan memuat/refresh tidak
                        // boleh mengubah layar (termasuk form edit) menjadi kosong.
                        isLoading = false,
                        error = petResult.message
                    )
                    else -> _detailState.value = _detailState.value.copy(isLoading = false)
                }
            }
        }
    }

    private fun loadWeightHistory(petId: Int) {
        viewModelScope.launch {
            when (val result = petRepository.getWeightHistory(petId)) {
                is Result.Success -> {
                    _detailState.value = _detailState.value.copy(
                        weightRecords = result.data.records.orEmpty(),
                        weightChange = result.data.weightChange,
                        pet = _detailState.value.pet?.copy(weight = result.data.currentWeight)
                            ?: _detailState.value.pet
                    )
                }
                is Result.Error -> Unit
                else -> Unit
            }
        }
    }

    private fun loadVaccinations(petId: Int) {
        viewModelScope.launch {
            when (val result = petRepository.getVaccinations(petId)) {
                is Result.Success -> {
                    _detailState.value = _detailState.value.copy(
                        vaccinations = result.data.vaccinations.orEmpty(),
                        upcomingVaccinations = result.data.upcomingDue.orEmpty()
                    )
                }
                is Result.Error -> Unit
                else -> Unit
            }
        }
    }

    fun addWeightRecord(petId: Int, weight: Double, notes: String?) {
        viewModelScope.launch {
            _detailState.value = _detailState.value.copy(
                isHealthActionLoading = true,
                error = null,
                healthMessage = null
            )
            when (val result = petRepository.addWeightRecord(petId, weight, notes = notes)) {
                is Result.Success -> {
                    _detailState.value = _detailState.value.copy(
                        isHealthActionLoading = false,
                        healthMessage = "Weight record saved"
                    )
                    loadPetDetail(petId, forceRefresh = true)
                    loadPets(forceRefresh = true)
                }
                is Result.Error -> _detailState.value = _detailState.value.copy(
                    isHealthActionLoading = false,
                    error = result.message
                )
                else -> Unit
            }
        }
    }

    fun addVaccination(
        petId: Int,
        vaccineName: String,
        dateAdministered: String,
        nextDueDate: String?,
        veterinarian: String?,
        notes: String?
    ) {
        viewModelScope.launch {
            _detailState.value = _detailState.value.copy(
                isHealthActionLoading = true,
                error = null,
                healthMessage = null
            )
            when (val result = petRepository.addVaccination(
                petId = petId,
                vaccineName = vaccineName,
                dateAdministered = dateAdministered,
                nextDueDate = nextDueDate,
                veterinarian = veterinarian,
                notes = notes
            )) {
                is Result.Success -> {
                    _detailState.value = _detailState.value.copy(
                        isHealthActionLoading = false,
                        healthMessage = "Vaccination saved"
                    )
                    loadPetDetail(petId, forceRefresh = true)
                }
                is Result.Error -> _detailState.value = _detailState.value.copy(
                    isHealthActionLoading = false,
                    error = result.message
                )
                else -> Unit
            }
        }
    }

    fun deletePet(id: Int) {
        viewModelScope.launch {
            _detailState.value = _detailState.value.copy(isLoading = true)
            when (val result = petRepository.deletePet(id)) {
                is Result.Success -> {
                    _detailState.value = _detailState.value.copy(
                        isLoading = false, isDeleted = true
                    )
                    // Daftar hewan di tab My Pets ikut disegarkan supaya hewan yang
                    // baru dihapus tidak tertinggal di layar berikutnya.
                    loadPets(forceRefresh = true)
                }
                is Result.Error -> _detailState.value = _detailState.value.copy(
                    isLoading = false, error = result.message
                )
                else -> Unit
            }
        }
    }

    /** PHASE 7: wire declared DELETE endpoints (were endpoint mati). */
    fun deleteWeightRecord(petId: Int, recordId: Int) {
        viewModelScope.launch {
            _detailState.value = _detailState.value.copy(
                isHealthActionLoading = true, error = null, healthMessage = null
            )
            when (val result = petRepository.deleteWeightRecord(petId, recordId)) {
                is Result.Success -> {
                    _detailState.value = _detailState.value.copy(
                        isHealthActionLoading = false,
                        healthMessage = "Weight record deleted"
                    )
                    loadPetDetail(petId, forceRefresh = true)
                }
                is Result.Error -> _detailState.value = _detailState.value.copy(
                    isHealthActionLoading = false, error = result.message
                )
                else -> Unit
            }
        }
    }

    /**
     * Unduh sertifikat vaksin. Byte disimpan di state agar layar yang menyimpan
     * ke Downloads; ViewModel tidak memegang Context.
     */
    fun downloadVaccinationCertificate(petId: Int) {
        if (_detailState.value.isHealthActionLoading) return
        viewModelScope.launch {
            _detailState.value = _detailState.value.copy(
                isHealthActionLoading = true,
                healthMessage = null
            )
            when (val result = petRepository.downloadVaccinationCertificate(petId)) {
                is Result.Success -> _detailState.value = _detailState.value.copy(
                    isHealthActionLoading = false,
                    certificateBytes = result.data
                )
                is Result.Error -> _detailState.value = _detailState.value.copy(
                    isHealthActionLoading = false,
                    healthMessage = result.message
                )
                Result.Loading -> Unit
            }
        }
    }

    fun consumeVaccinationCertificate() {
        _detailState.value = _detailState.value.copy(certificateBytes = null)
    }

    fun deleteVaccination(petId: Int, vaccinationId: Int) {
        viewModelScope.launch {
            _detailState.value = _detailState.value.copy(
                isHealthActionLoading = true, error = null, healthMessage = null
            )
            when (val result = petRepository.deleteVaccination(petId, vaccinationId)) {
                is Result.Success -> {
                    _detailState.value = _detailState.value.copy(
                        isHealthActionLoading = false,
                        healthMessage = "Vaccination deleted"
                    )
                    loadPetDetail(petId, forceRefresh = true)
                }
                is Result.Error -> _detailState.value = _detailState.value.copy(
                    isHealthActionLoading = false, error = result.message
                )
                else -> Unit
            }
        }
    }

    fun addPet(
        name: String, species: String, breed: String?,
        gender: String?, dateOfBirth: String?,
        age: Int?, weight: Double?,
        photoFile: File? = null
    ) {
        viewModelScope.launch {
            _addEditState.value = AddEditPetUiState(isLoading = true)
            val request = PetRequest(
                name = name, species = species, breed = breed,
                gender = gender, dateOfBirth = dateOfBirth,
                age = age, weight = weight
            )
            when (val result = petRepository.createPet(request, photoFile)) {
                is Result.Success -> {
                    _addEditState.value = AddEditPetUiState(isSuccess = true, createdPetName = name)
                    loadPets()
                }
                is Result.Error -> _addEditState.value = AddEditPetUiState(error = result.message)
                else -> Unit
            }
        }
    }

    fun editPet(
        id: Int, name: String, species: String, breed: String?,
        gender: String?, dateOfBirth: String?,
        age: Int?, weight: Double?,
        photoFile: File? = null,
        removePhoto: Boolean = false
    ) {
        viewModelScope.launch {
            _addEditState.value = AddEditPetUiState(isLoading = true)
            val request = PetRequest(
                name = name, species = species, breed = breed,
                gender = gender, dateOfBirth = dateOfBirth,
                age = age, weight = weight,
                // File baru menggantikan foto lama (server menghapus file lama
                // saat upload), jadi remove_photo hanya dikirim bila user
                // menekan Hapus Foto TANPA memilih pengganti.
                removePhoto = removePhoto.takeIf { it && photoFile == null }
            )
            when (val result = petRepository.updatePet(id, request, photoFile)) {
                is Result.Success -> {
                    _addEditState.value = AddEditPetUiState(isSuccess = true)

                    // Hasil edit harus terlihat di layar detail & daftar saat pengguna
                    // kembali. Tanpa ini, `loadPetDetail()` melewati pemuatan ulang
                    // (guard `lastLoadedDetailPetId`) sehingga detail tetap menampilkan
                    // data LAMA setelah disimpan.
                    lastLoadedDetailPetId = null
                    _detailState.value = _detailState.value.copy(pet = result.data, error = null)
                    _uiState.value = _uiState.value.copy(
                        pets = _uiState.value.pets.map { if (it.id == id) result.data else it }
                    )
                    loadPets(forceRefresh = true)
                }
                is Result.Error -> _addEditState.value = AddEditPetUiState(error = result.message)
                else -> Unit
            }
        }
    }

    fun setSearchQuery(query: String) {
        _uiState.value = _uiState.value.copy(searchQuery = query)
    }

    fun clearAddEditState() {
        _addEditState.value = AddEditPetUiState()
    }
}
