package com.christopheraldoo.petheal.data.repository

import android.util.Log
import com.christopheraldoo.petheal.data.model.BankDto
import com.christopheraldoo.petheal.data.model.BankListData
import com.christopheraldoo.petheal.data.model.RefundAccountData
import com.christopheraldoo.petheal.data.model.RefundAccountListData
import com.christopheraldoo.petheal.data.model.SaveRefundAccountRequest
import com.christopheraldoo.petheal.data.model.ValidateRefundAccountRequest
import com.christopheraldoo.petheal.data.model.ValidationData
import com.christopheraldoo.petheal.data.remote.ApiService
import com.christopheraldoo.petheal.data.remote.userFriendlyExceptionMessage
import org.json.JSONObject
import retrofit2.Response
import javax.inject.Inject
import javax.inject.Singleton

/**
 * Rekening pengembalian dana.
 *
 * Semua keputusan validasi diambil server. Aplikasi hanya menampilkan hasil
 * dan tidak pernah menyimpulkan bahwa rekening aktif atau nama pemilik cocok
 * dengan data bank.
 */
@Singleton
class RefundAccountRepository @Inject constructor(
    private val apiService: ApiService
) {
    companion object {
        private const val TAG = "RefundAccountRepo"
    }

    suspend fun getBanks(search: String? = null): Result<BankListData> {
        return call(fallback = "Daftar bank tidak dapat dimuat.") {
            val response = apiService.getBanks(search?.takeIf { it.isNotBlank() })
            val body = response.body()

            if (response.isSuccessful && body?.success == true && body.data != null) {
                Result.Success(body.data)
            } else {
                Result.Error(errorMessage(response, "Daftar bank tidak dapat dimuat."))
            }
        }
    }

    suspend fun validate(
        bank: BankDto,
        accountNumber: String,
        holderName: String,
        ownershipConfirmed: Boolean
    ): Result<ValidationData> {
        return call(fallback = "Rekening tidak dapat diperiksa.") {
            val response = apiService.validateRefundAccount(
                ValidateRefundAccountRequest(
                    bankId = bank.id.takeIf { it > 0 },
                    bankCode = bank.code,
                    accountNumber = accountNumber,
                    accountHolderName = holderName,
                    ownershipConfirmed = ownershipConfirmed
                )
            )
            val body = response.body()

            if (response.isSuccessful && body?.success == true && body.data != null) {
                Result.Success(body.data)
            } else {
                Result.Error(errorMessage(response, "Rekening tidak dapat diperiksa."))
            }
        }
    }

    suspend fun getAccounts(): Result<RefundAccountListData> {
        return call(fallback = "Rekening tersimpan tidak dapat dimuat.") {
            val response = apiService.getRefundAccounts()
            val body = response.body()

            if (response.isSuccessful && body?.success == true && body.data != null) {
                Result.Success(body.data)
            } else {
                Result.Error(errorMessage(response, "Rekening tersimpan tidak dapat dimuat."))
            }
        }
    }

    suspend fun create(
        bank: BankDto,
        accountNumber: String,
        holderName: String,
        ownershipConfirmed: Boolean,
        isPrimary: Boolean
    ): Result<RefundAccountData> {
        return call(fallback = "Rekening tidak dapat disimpan.") {
            val response = apiService.createRefundAccount(
                SaveRefundAccountRequest(
                    bankId = bank.id,
                    accountNumber = accountNumber,
                    accountHolderName = holderName,
                    ownershipConfirmed = ownershipConfirmed,
                    isPrimary = isPrimary
                )
            )
            val body = response.body()

            if (response.isSuccessful && body?.success == true && body.data != null) {
                Result.Success(body.data)
            } else {
                Result.Error(errorMessage(response, "Rekening tidak dapat disimpan."))
            }
        }
    }

    suspend fun update(
        accountId: Long,
        bank: BankDto,
        accountNumber: String,
        holderName: String,
        ownershipConfirmed: Boolean,
        isPrimary: Boolean
    ): Result<RefundAccountData> {
        return call(fallback = "Rekening tidak dapat diperbarui.") {
            val response = apiService.updateRefundAccount(
                accountId,
                SaveRefundAccountRequest(
                    bankId = bank.id,
                    accountNumber = accountNumber,
                    accountHolderName = holderName,
                    ownershipConfirmed = ownershipConfirmed,
                    isPrimary = isPrimary
                )
            )
            val body = response.body()

            if (response.isSuccessful && body?.success == true && body.data != null) {
                Result.Success(body.data)
            } else {
                Result.Error(errorMessage(response, "Rekening tidak dapat diperbarui."))
            }
        }
    }

    suspend fun delete(accountId: Long): Result<Unit> {
        return call(fallback = "Rekening tidak dapat dihapus.") {
            val response = apiService.deleteRefundAccount(accountId)

            if (response.isSuccessful) {
                Result.Success(Unit)
            } else {
                Result.Error(errorMessage(response, "Rekening tidak dapat dihapus."))
            }
        }
    }

    suspend fun setPrimary(accountId: Long): Result<RefundAccountData> {
        return call(fallback = "Rekening utama tidak dapat diubah.") {
            val response = apiService.setPrimaryRefundAccount(accountId)
            val body = response.body()

            if (response.isSuccessful && body?.success == true && body.data != null) {
                Result.Success(body.data)
            } else {
                Result.Error(errorMessage(response, "Rekening utama tidak dapat diubah."))
            }
        }
    }

    private suspend fun <T> call(fallback: String, block: suspend () -> Result<T>): Result<T> {
        return try {
            block()
        } catch (e: kotlinx.coroutines.CancellationException) {
            throw e
        } catch (e: Exception) {
            Log.e(TAG, "request failed", e)
            Result.Error(userFriendlyExceptionMessage(e).ifBlank { fallback })
        }
    }

    private fun errorMessage(response: Response<*>, fallback: String): String {
        return try {
            val raw = response.errorBody()?.string()
            if (raw.isNullOrBlank()) {
                fallback
            } else {
                val json = JSONObject(raw)
                val errors = json.optJSONObject("errors")
                val fieldError = errors?.keys()?.asSequence()
                    ?.mapNotNull { key -> errors.optJSONArray(key)?.optString(0) }
                    ?.firstOrNull { it.isNotBlank() }

                fieldError
                    ?: json.optString("message", fallback).ifBlank { fallback }
            }
        } catch (e: Exception) {
            fallback
        }
    }
}
