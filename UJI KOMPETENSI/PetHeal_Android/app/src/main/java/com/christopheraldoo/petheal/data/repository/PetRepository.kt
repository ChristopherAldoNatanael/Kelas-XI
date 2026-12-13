package com.christopheraldoo.petheal.data.repository

import com.christopheraldoo.petheal.data.local.PhotoVersionStore
import com.christopheraldoo.petheal.data.remote.userFriendlyExceptionMessage
import android.util.Log
import com.christopheraldoo.petheal.data.model.*
import com.christopheraldoo.petheal.data.remote.ApiService
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONObject
import retrofit2.Response
import java.io.File
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class PetRepository @Inject constructor(
    private val apiService: ApiService,
    private val offlineCache: com.christopheraldoo.petheal.data.local.OfflineCache
) {
    companion object {
        private const val TAG = "PetRepository"
    }

    /** Extracts a human-readable error message from a failed Retrofit Response. */
    private fun <T> Response<T>.errorMessage(fallback: String): String {
        return try {
            val errJson = errorBody()?.string()
            if (!errJson.isNullOrBlank()) {
                // PHASE 7: also surface the first field error from frozen
                // 422 {success:false,message,errors:{field:[msg]}}.
                val json = JSONObject(errJson)
                val fromErrors = json.optJSONObject("errors")
                    ?.keys()?.asSequence()
                    ?.mapNotNull { key ->
                        json.optJSONObject("errors")?.optJSONArray(key)?.optString(0)
                    }?.firstOrNull { !it.isNullOrBlank() }
                fromErrors?.takeIf { it.isNotBlank() }
                    ?: json.optString("message", fallback).ifBlank { fallback }
            } else {
                fallback
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            fallback
        }
    }

    private fun logError(operation: String, code: Int, message: String?) {
        Log.e(TAG, "$operation failed: $message (HTTP $code)")
    }

    suspend fun getPets(): Result<List<Pet>> {
        return try {
            val response = apiService.getPets()
            if (response.isSuccessful && response.body()?.success == true) {
                val pets = response.body()?.data ?: emptyList()
                // Simpan snapshot untuk mode offline / sinyal lemah.
                offlineCache.save(com.christopheraldoo.petheal.data.local.OfflineCache.KEY_PETS, pets)
                Result.Success(pets)
            } else {
                logError("getPets", response.code(), response.body()?.message)
                cachedPets() ?: Result.Error(response.errorMessage("Failed to get pets"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "getPets exception", e)
            cachedPets() ?: Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    /**
     * Data hewan terakhir yang berhasil dimuat.
     *
     * Ditandai `fromCache = true` agar layar bisa menampilkan banner
     * "data tersimpan" dan tidak menyamar sebagai data baru.
     */
    private fun cachedPets(): Result<List<Pet>>? {
        val cached = offlineCache.load<List<Pet>>(
            com.christopheraldoo.petheal.data.local.OfflineCache.KEY_PETS,
            object : com.google.gson.reflect.TypeToken<List<Pet>>() {}.type
        ) ?: return null

        return Result.Success(cached.value, fromCache = true, cachedAt = cached.savedAt)
    }

    suspend fun getPet(id: Int): Result<Pet> {
        return try {
            val response = apiService.getPet(id)
            if (response.isSuccessful && response.body()?.success == true) {
                val pet = response.body()?.data
                if (pet != null) Result.Success(pet) else Result.Error("Pet not found")
            } else {
                logError("getPet($id)", response.code(), response.body()?.message)
                Result.Error(response.errorMessage("Failed to get pet"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "getPet($id) exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun createPet(pet: PetRequest, photoFile: File? = null): Result<Pet> {
        return try {
            if (photoFile != null && photoFile.exists()) {
                val photoPart = MultipartBody.Part.createFormData(
                    "photo", photoFile.name,
                    photoFile.asRequestBody("image/*".toMediaTypeOrNull())
                )
                val nameBody = pet.name.toRequestBody("text/plain".toMediaTypeOrNull())
                val speciesBody = pet.species.toRequestBody("text/plain".toMediaTypeOrNull())
                val breedBody = pet.breed?.toRequestBody("text/plain".toMediaTypeOrNull())
                val genderBody = pet.gender?.toRequestBody("text/plain".toMediaTypeOrNull())
                val dobBody = pet.dateOfBirth?.toRequestBody("text/plain".toMediaTypeOrNull())
                val ageBody = pet.age?.toString()?.toRequestBody("text/plain".toMediaTypeOrNull())
                val weightBody = pet.weight?.toString()?.toRequestBody("text/plain".toMediaTypeOrNull())

                val response = apiService.createPetWithPhoto(
                    nameBody, speciesBody, breedBody, genderBody, dobBody, ageBody, weightBody, photoPart
                )
                if (response.isSuccessful && response.body()?.success == true) {
                    val createdPet = response.body()?.data
                    if (createdPet != null) Result.Success(createdPet) else Result.Error("Failed to create pet")
                } else {
                    logError("createPet", response.code(), response.body()?.message)
                    Result.Error(response.errorMessage("Failed to create pet"))
                }
            } else {
                val response = apiService.createPet(pet)
                if (response.isSuccessful && response.body()?.success == true) {
                    val createdPet = response.body()?.data
                    if (createdPet != null) Result.Success(createdPet) else Result.Error("Failed to create pet")
                } else {
                    logError("createPet", response.code(), response.body()?.message)
                    Result.Error(response.errorMessage("Failed to create pet"))
                }
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "createPet exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun updatePet(id: Int, pet: PetRequest): Result<Pet> {
        return try {
            val response = apiService.updatePet(id, pet)
            if (response.isSuccessful && response.body()?.success == true) {
                val updatedPet = response.body()?.data
                if (updatedPet != null) Result.Success(updatedPet) else Result.Error("Failed to update pet")
            } else {
                logError("updatePet($id)", response.code(), response.body()?.message)
                Result.Error(response.errorMessage("Failed to update pet"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "updatePet($id) exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    /**
     * Update pet with photo upload
     */
    suspend fun updatePet(id: Int, pet: PetRequest, photoFile: File?): Result<Pet> {
        return try {
            if (photoFile != null && photoFile.exists()) {
                // First update pet info, then upload photo
                val response = apiService.updatePet(id, pet)
                if (response.isSuccessful && response.body()?.success == true) {
                    val photoResp = apiService.uploadPetPhoto(id, MultipartBody.Part.createFormData(
                        "photo", photoFile.name, photoFile.asRequestBody("image/*".toMediaTypeOrNull())
                    ))
                    if (photoResp.isSuccessful && photoResp.body()?.success == true) {
                        val updatedPet = response.body()?.data
                        if (updatedPet != null) Result.Success(updatedPet) else Result.Error("Failed to update pet")
                    } else {
                        val photoError = photoResp.body()?.message ?: "Failed to upload pet photo"
                        logError("uploadPetPhoto($id)", photoResp.code(), photoResp.body()?.message)
                        Result.Error(photoError)
                    }
                } else {
                    logError("updatePet($id)", response.code(), response.body()?.message)
                    Result.Error(response.errorMessage("Failed to update pet"))
                }
            } else {
                updatePet(id, pet)
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "updatePet($id) with photo exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun uploadPetPhoto(id: Int, photoFile: File): Result<PhotoUploadResponse> {
        return try {
            val photoPart = MultipartBody.Part.createFormData(
                "photo", photoFile.name,
                photoFile.asRequestBody("image/*".toMediaTypeOrNull())
            )
            val response = apiService.uploadPetPhoto(id, photoPart)
            if (response.isSuccessful) {
                response.body()?.let {
                    // Foto berubah pada path yang sama: naikkan versi supaya
                    // Coil tidak menampilkan gambar lama (KNOWN_ISSUES #4).
                    PhotoVersionStore.bump(it.data?.photoUrl)
                    Result.Success(it)
                } ?: Result.Error("Failed to upload photo")
            } else {
                logError("uploadPetPhoto($id)", response.code(), response.body()?.message)
                Result.Error(response.errorMessage("Failed to upload photo"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "uploadPetPhoto($id) exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun deletePet(id: Int): Result<Unit> {
        return try {
            val response = apiService.deletePet(id)
            if (response.isSuccessful) {
                Result.Success(Unit)
            } else {
                logError("deletePet($id)", response.code(), response.body()?.message)
                Result.Error(response.errorMessage("Failed to delete pet"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "deletePet($id) exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun getWeightHistory(petId: Int): Result<WeightHistoryData> {
        return try {
            val response = apiService.getWeightHistory(petId)
            if (response.isSuccessful && response.body()?.success == true) {
                response.body()?.data?.let { Result.Success(it) }
                    ?: Result.Error("Weight history not found")
            } else {
                logError("getWeightHistory($petId)", response.code(), response.body()?.message)
                Result.Error(response.errorMessage("Failed to get weight history"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "getWeightHistory($petId) exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun addWeightRecord(
        petId: Int,
        weight: Double,
        recordedAt: String? = null,
        notes: String? = null
    ): Result<WeightRecord> {
        return try {
            val request = WeightRecordRequest(weight = weight, recordedAt = recordedAt, notes = notes)
            val response = apiService.addWeightRecord(petId, request)
            if (response.isSuccessful && response.body()?.success == true) {
                response.body()?.data?.let { Result.Success(it) }
                    ?: Result.Error("Failed to save weight record")
            } else {
                logError("addWeightRecord($petId)", response.code(), response.body()?.message)
                Result.Error(response.errorMessage("Failed to save weight record"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "addWeightRecord($petId) exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun getVaccinations(petId: Int): Result<VaccinationData> {
        return try {
            val response = apiService.getVaccinations(petId)
            if (response.isSuccessful && response.body()?.success == true) {
                response.body()?.data?.let { Result.Success(it) }
                    ?: Result.Error("Vaccination history not found")
            } else {
                logError("getVaccinations($petId)", response.code(), response.body()?.message)
                Result.Error(response.errorMessage("Failed to get vaccinations"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "getVaccinations($petId) exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }


    /**
     * Sertifikat vaksinasi satu klik. Server mengembalikan PDF; nama file
     * dibuat ulang di perangkat agar tidak bergantung header Content-Disposition.
     */
    suspend fun downloadVaccinationCertificate(petId: Int): Result<ByteArray> {
        return try {
            val response = apiService.downloadVaccinationCertificate(petId)
            if (response.isSuccessful) {
                val bytes = response.body()?.bytes()
                if (bytes != null && bytes.isNotEmpty()) {
                    Result.Success(bytes)
                } else {
                    Result.Error("Sertifikat vaksinasi kosong. Coba lagi.")
                }
            } else {
                logError("downloadVaccinationCertificate($petId)", response.code(), null)
                val message = when (response.code()) {
                    422 -> "Belum ada data vaksinasi untuk membuat sertifikat."
                    404 -> "Data hewan tidak ditemukan."
                    else -> "Sertifikat vaksinasi belum dapat diunduh."
                }
                Result.Error(message)
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "downloadVaccinationCertificate($petId) exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun addVaccination(
        petId: Int,
        vaccineName: String,
        dateAdministered: String,
        nextDueDate: String? = null,
        veterinarian: String? = null,
        notes: String? = null
    ): Result<Vaccination> {
        return try {
            val request = VaccinationRequest(
                vaccineName = vaccineName,
                dateAdministered = dateAdministered,
                nextDueDate = nextDueDate,
                veterinarian = veterinarian,
                notes = notes
            )
            val response = apiService.addVaccination(petId, request)
            if (response.isSuccessful && response.body()?.success == true) {
                response.body()?.data?.let { Result.Success(it) }
                    ?: Result.Error("Failed to save vaccination")
            } else {
                logError("addVaccination($petId)", response.code(), response.body()?.message)
                Result.Error(response.errorMessage("Failed to save vaccination"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "addVaccination($petId) exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    /** PHASE 7: wire the declared DELETE endpoints (were endpoint mati). */
    suspend fun deleteWeightRecord(petId: Int, recordId: Int): Result<Unit> {
        return try {
            val response = apiService.deleteWeightRecord(petId, recordId)
            if (response.isSuccessful && response.body()?.success == true) {
                Result.Success(Unit)
            } else {
                logError("deleteWeightRecord($petId,$recordId)", response.code(), response.body()?.message)
                Result.Error(response.errorMessage("Failed to delete weight record"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "deleteWeightRecord exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun deleteVaccination(petId: Int, vaccinationId: Int): Result<Unit> {
        return try {
            val response = apiService.deleteVaccination(petId, vaccinationId)
            if (response.isSuccessful && response.body()?.success == true) {
                Result.Success(Unit)
            } else {
                logError("deleteVaccination($petId,$vaccinationId)", response.code(), response.body()?.message)
                Result.Error(response.errorMessage("Failed to delete vaccination"))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "deleteVaccination exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }
}
