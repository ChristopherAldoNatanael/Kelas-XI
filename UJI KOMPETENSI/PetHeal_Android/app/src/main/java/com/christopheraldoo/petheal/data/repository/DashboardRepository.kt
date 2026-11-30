package com.christopheraldoo.petheal.data.repository

import com.christopheraldoo.petheal.data.remote.userFriendlyExceptionMessage
import android.util.Log
import com.christopheraldoo.petheal.data.model.DashboardData
import com.christopheraldoo.petheal.data.remote.ApiService
import javax.inject.Inject
import javax.inject.Singleton

/**
 * PHASE 7: dashboard behind the repository layer (was called straight from
 * HomeViewModel). Same envelope discipline as the other repositories.
 */
@Singleton
class DashboardRepository @Inject constructor(
    private val apiService: ApiService
) {
    companion object {
        private const val TAG = "DashboardRepository"
    }

    suspend fun getDashboard(): Result<DashboardData> {
        return try {
            val response = apiService.getDashboard()
            if (response.isSuccessful && response.body()?.success == true) {
                response.body()?.data?.let { Result.Success(it) }
                    ?: Result.Error("Invalid response")
            } else {
                Log.e(TAG, "getDashboard failed (HTTP ${response.code()})")
                val fallback = when {
                    response.code() == 401 -> "Sesi Anda berakhir. Silakan masuk kembali."
                    response.code() == 403 -> "Akun ini tidak memiliki akses ke ringkasan klinik."
                    response.code() == 429 -> "Terlalu banyak permintaan. Coba lagi sebentar lagi."
                    response.code() >= 500 -> "Server sedang sibuk. Coba lagi beberapa saat lagi."
                    else -> "Gagal memuat ringkasan."
                }
                // Pesan server berbahasa Inggris ("Failed to load dashboard")
                // tidak ditampilkan ke pengguna.
                val serverMessage = response.body()?.message
                    ?.takeIf { it.isNotBlank() && !it.contains("Failed", ignoreCase = true) }
                Result.Error(serverMessage ?: fallback)
            }
        } catch (e: kotlinx.coroutines.CancellationException) {
            throw e
        } catch (e: Exception) {
            Log.e(TAG, "getDashboard exception", e)
            Result.Error(userFriendlyExceptionMessage(e))
        }
    }
}
