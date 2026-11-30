package com.christopheraldoo.petheal.data.repository

import android.util.Log
import com.christopheraldoo.petheal.data.model.CareSummaryData
import com.christopheraldoo.petheal.data.model.CaregiverInvitationsData
import com.christopheraldoo.petheal.data.model.CaregiverInviteRequest
import com.christopheraldoo.petheal.data.model.CaregiverPermissionRequest
import com.christopheraldoo.petheal.data.model.PetCaregiverLink
import com.christopheraldoo.petheal.data.model.PetCaregiverListData
import com.christopheraldoo.petheal.data.remote.ApiService
import com.christopheraldoo.petheal.data.remote.userFriendlyExceptionMessage
import org.json.JSONObject
import retrofit2.Response
import javax.inject.Inject
import javax.inject.Singleton

/**
 * Izin caregiver per hewan.
 *
 * Server adalah sumber kebenaran status/izin. Repo tidak menyimpan cache
 * keputusan, sehingga pencabutan akses langsung berlaku pada request berikutnya.
 */
@Singleton
class CaregiverRepository @Inject constructor(
    private val apiService: ApiService
) {
    companion object {
        private const val TAG = "CaregiverRepository"
    }

    private fun <T> Response<T>.errorMessage(fallback: String): String {
        return try {
            val raw = errorBody()?.string()
            val json = raw?.let { JSONObject(it) }
            json?.optString("message")?.takeIf { it.isNotBlank() }
                ?: fallback
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            fallback
        }
    }

    suspend fun getPetCaregivers(petId: Int): Result<PetCaregiverListData> {
        return try {
            val response = apiService.getPetCaregivers(petId)
            val data = response.body()?.data
            if (response.isSuccessful && response.body()?.success == true && data != null) {
                Result.Success(data)
            } else {
                Result.Error(response.errorMessage("Gagal memuat akses keluarga."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "getPetCaregivers($petId)", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun invite(petId: Int, email: String, permission: String): Result<PetCaregiverLink> {
        return try {
            val response = apiService.invitePetCaregiver(
                petId,
                CaregiverInviteRequest(email = email.trim(), permission = permission)
            )
            val data = response.body()?.data
            if (response.isSuccessful && response.body()?.success == true && data != null) {
                Result.Success(data)
            } else {
                Result.Error(response.errorMessage("Undangan gagal dikirim."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "invite($petId)", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun updatePermission(petId: Int, id: Int, permission: String): Result<Unit> {
        return try {
            val response = apiService.updatePetCaregiverPermission(
                petId,
                id,
                CaregiverPermissionRequest(permission)
            )
            if (response.isSuccessful && response.body()?.success == true) {
                Result.Success(Unit)
            } else {
                Result.Error(response.errorMessage("Izin gagal diperbarui."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "updatePermission($petId,$id)", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun resend(petId: Int, id: Int): Result<Unit> {
        return try {
            val response = apiService.resendCaregiverInvitation(petId, id)
            if (response.isSuccessful && response.body()?.success == true) {
                Result.Success(Unit)
            } else {
                Result.Error(response.errorMessage("Undangan gagal dikirim ulang."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "resend($petId,$id)", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun revoke(petId: Int, id: Int): Result<Unit> {
        return try {
            val response = apiService.revokePetCaregiver(petId, id)
            if (response.isSuccessful && response.body()?.success == true) {
                Result.Success(Unit)
            } else {
                Result.Error(response.errorMessage("Akses gagal dicabut."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "revoke($petId,$id)", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun getInvitations(): Result<CaregiverInvitationsData> {
        return try {
            val response = apiService.getCaregiverInvitations()
            val data = response.body()?.data
            if (response.isSuccessful && response.body()?.success == true && data != null) {
                Result.Success(data)
            } else {
                Result.Error(response.errorMessage("Gagal memuat undangan pengasuh."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "getInvitations", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun accept(id: Int): Result<Unit> = action {
        val response = apiService.acceptCaregiverInvitation(id)
        response.isSuccessful && response.body()?.success == true
    }

    suspend fun decline(id: Int): Result<Unit> = action {
        val response = apiService.declineCaregiverInvitation(id)
        response.isSuccessful && response.body()?.success == true
    }

    suspend fun leave(id: Int): Result<Unit> = action {
        val response = apiService.leaveCaregiverAccess(id)
        response.isSuccessful && response.body()?.success == true
    }

    suspend fun getCareSummary(petId: Int): Result<CareSummaryData> {
        return try {
            val response = apiService.getCareSummary(petId)
            val data = response.body()?.data
            if (response.isSuccessful && response.body()?.success == true && data != null) {
                Result.Success(data)
            } else {
                Result.Error(response.errorMessage("Panduan perawatan belum tersedia."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "getCareSummary($petId)", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    private suspend fun action(call: suspend () -> Boolean): Result<Unit> {
        return try {
            if (call()) Result.Success(Unit) else Result.Error("Tindakan gagal diproses.")
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Log.e(TAG, "caregiver action", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }
}
