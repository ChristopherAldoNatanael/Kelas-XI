package com.christopheraldoo.petheal.data.repository

import com.christopheraldoo.petheal.data.model.LabResultOrder
import com.christopheraldoo.petheal.data.remote.ApiService
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class LabResultRepository @Inject constructor(
    private val apiService: ApiService
) {
    suspend fun getResults(): Result<List<LabResultOrder>> {
        return try {
            val response = apiService.getLabResults()
            if (response.isSuccessful && response.body()?.success == true) {
                Result.Success(response.body()?.data.orEmpty())
            } else {
                Result.Error(response.body()?.let { "Hasil laboratorium belum dapat dimuat." }
                    ?: "Gagal memuat hasil laboratorium.")
            }
        } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
            Result.Error(e.message ?: "Tidak dapat terhubung ke server.")
        }
    }
}
