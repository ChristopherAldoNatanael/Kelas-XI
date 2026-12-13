package com.christopheraldoo.petheal.data.repository

import android.util.Log
import com.christopheraldoo.petheal.data.model.AuthDeviceDto
import com.christopheraldoo.petheal.data.model.DeviceListData
import com.christopheraldoo.petheal.data.model.RenameDeviceRequest
import com.christopheraldoo.petheal.data.model.SecurityEventsResponse
import com.christopheraldoo.petheal.data.remote.ApiService
import com.christopheraldoo.petheal.data.remote.userFriendlyExceptionMessage
import org.json.JSONObject
import retrofit2.Response
import javax.inject.Inject
import javax.inject.Singleton

/**
 * Sumber tunggal data "Perangkat & Keamanan".
 *
 * Semua keputusan (perangkat mana yang aktif, apa yang mencurigakan) dibuat
 * server. Repository hanya meneruskan dan menormalkan pesan kesalahan supaya
 * layar tidak menampilkan pesan teknis.
 */
@Singleton
class SecurityRepository @Inject constructor(
    private val apiService: ApiService
) {
    companion object {
        private const val TAG = "SecurityRepository"
    }

    suspend fun getDevices(): Result<DeviceListData> {
        return try {
            val response = apiService.getDevices()
            val body = response.body()

            if (response.isSuccessful && body?.success == true && body.data != null) {
                Result.Success(body.data)
            } else {
                Result.Error(errorMessage(response, "Data perangkat tidak dapat dimuat."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) {
            throw e
        } catch (e: Exception) {
            Log.e(TAG, "getDevices exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun getSecurityEvents(perPage: Int = 20): Result<SecurityEventsResponse> {
        return try {
            val response = apiService.getSecurityEvents(perPage = perPage)
            val body = response.body()

            if (response.isSuccessful && body?.success == true) {
                Result.Success(body)
            } else {
                Result.Error(errorMessage(response, "Aktivitas keamanan tidak dapat dimuat."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) {
            throw e
        } catch (e: Exception) {
            Log.e(TAG, "getSecurityEvents exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun renameDevice(id: Int, name: String): Result<AuthDeviceDto> {
        return try {
            val response = apiService.renameDevice(id, RenameDeviceRequest(name.trim()))
            val body = response.body()

            if (response.isSuccessful && body?.success == true && body.data != null) {
                Result.Success(body.data)
            } else {
                Result.Error(errorMessage(response, "Nama perangkat gagal disimpan."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) {
            throw e
        } catch (e: Exception) {
            Log.e(TAG, "renameDevice exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun revokeDevice(id: Int): Result<Unit> {
        return try {
            val response = apiService.revokeDevice(id)

            if (response.isSuccessful) Result.Success(Unit)
            else Result.Error(errorMessage(response, "Perangkat gagal dikeluarkan."))
        } catch (e: kotlinx.coroutines.CancellationException) {
            throw e
        } catch (e: Exception) {
            Log.e(TAG, "revokeDevice exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun revokeOtherSessions(): Result<Unit> {
        return try {
            val response = apiService.revokeOtherSessions()

            if (response.isSuccessful) Result.Success(Unit)
            else Result.Error(errorMessage(response, "Sesi lain gagal dikeluarkan."))
        } catch (e: kotlinx.coroutines.CancellationException) {
            throw e
        } catch (e: Exception) {
            Log.e(TAG, "revokeOtherSessions exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    suspend fun markEventsRead(): Result<Int> {
        return try {
            val response = apiService.markSecurityEventsRead()
            val body = response.body()

            if (response.isSuccessful && body?.success == true) {
                Result.Success(body.data?.updated ?: 0)
            } else {
                Result.Error(errorMessage(response, "Gagal menandai aktivitas."))
            }
        } catch (e: kotlinx.coroutines.CancellationException) {
            throw e
        } catch (e: Exception) {
            Log.e(TAG, "markEventsRead exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }

    /**
     * Pesan kesalahan: pakai `message` dari envelope, lalu error validasi
     * pertama bila ada. Tidak pernah menampilkan stack trace/HTML.
     */
    private fun errorMessage(response: Response<*>, fallback: String): String {
        return try {
            val raw = response.errorBody()?.string()
            if (raw.isNullOrBlank()) {
                fallback
            } else {
                val json = JSONObject(raw)
                val fieldError = json.optJSONObject("errors")
                    ?.keys()?.asSequence()
                    ?.mapNotNull { key -> json.optJSONObject("errors")?.optJSONArray(key)?.optString(0) }
                    ?.firstOrNull { it.isNotBlank() }

                fieldError
                    ?: json.optString("message", fallback).ifBlank { fallback }
            }
        } catch (e: Exception) {
            fallback
        }
    }
}
