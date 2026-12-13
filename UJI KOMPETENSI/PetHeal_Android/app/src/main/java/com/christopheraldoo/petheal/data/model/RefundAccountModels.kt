package com.christopheraldoo.petheal.data.model

import com.google.gson.annotations.SerializedName

/**
 * Rekening pengembalian dana — validasi LOKAL di server PetHeal.
 *
 * Tidak ada pemeriksaan ke bank. Nama pemilik diketik pengguna dan server
 * hanya memeriksa format. Status "terverifikasi bank" tidak pernah dipakai.
 */

data class BankDto(
    val id: Long = 0,
    @SerializedName("bank_code") val code: String,
    @SerializedName("bank_name") val name: String,
    @SerializedName("short_name") val shortName: String? = null,
    @SerializedName("bank_category") val category: String = "swasta_nasional",
    @SerializedName("bank_category_label") val categoryLabel: String? = null,
    @SerializedName("account_number_min_length") val minLength: Int = 6,
    @SerializedName("account_number_max_length") val maxLength: Int = 20,
    @SerializedName("length_label") val lengthLabel: String = "",
    @SerializedName("validation_rule_status") val ruleStatus: String = "fallback",
    @SerializedName("validation_rule_label") val ruleLabel: String = "",
    @SerializedName("validation_source") val validationSource: String? = null,
    @SerializedName("is_active") val isActive: Boolean = true
) {
    val isEwallet: Boolean get() = category == "ewallet"

    /** Contoh "10 digit" atau "13–16 digit" untuk petunjuk di kolom nomor. */
    val lengthHint: String
        get() = lengthLabel.ifBlank {
            if (minLength == maxLength) "$minLength digit" else "$minLength–$maxLength digit"
        }

    /** Aturan panjang berasal dari kebijakan internal, bukan aturan bank. */
    val usesFallbackRule: Boolean get() = ruleStatus != "verified"

    /** Huruf awal untuk chip bank tanpa logo. */
    val initials: String
        get() {
            val source = shortName?.takeIf { it.isNotBlank() } ?: name
            val words = source
                .replace(Regex("[^A-Za-z0-9 ]"), " ")
                .split(" ")
                .filter { it.isNotBlank() }

            return when {
                words.isEmpty() -> "BK"
                words.size == 1 -> words.first().take(2).uppercase()
                else -> words.take(2).joinToString("") { it.take(1).uppercase() }
            }
        }
}

data class BankPolicyDto(
    @SerializedName("official_bank_verification") val officialBankVerification: Boolean = false,
    @SerializedName("fallback_min_length") val fallbackMinLength: Int = 6,
    @SerializedName("fallback_max_length") val fallbackMaxLength: Int = 20,
    val note: String = ""
)

data class BankListData(
    val banks: List<BankDto> = emptyList(),
    val total: Int = 0,
    val policy: BankPolicyDto = BankPolicyDto()
)

data class BanksResponse(
    val success: Boolean,
    val data: BankListData? = null,
    val message: String? = null
)

data class ValidateRefundAccountRequest(
    @SerializedName("bank_id") val bankId: Long? = null,
    @SerializedName("bank_code") val bankCode: String? = null,
    @SerializedName("account_number") val accountNumber: String,
    @SerializedName("account_holder_name") val accountHolderName: String,
    @SerializedName("ownership_confirmed") val ownershipConfirmed: Boolean = false
)

data class ValidationData(
    val valid: Boolean = false,
    val errors: Map<String, String> = emptyMap(),
    val bank: BankDto? = null,
    @SerializedName("account_number_masked") val accountNumberMasked: String? = null,
    @SerializedName("account_holder_name") val accountHolderName: String? = null,
    @SerializedName("name_matches_profile") val nameMatchesProfile: Boolean = true,
    @SerializedName("name_warning") val nameWarning: String? = null,
    val note: String? = null
)

data class ValidateRefundAccountResponse(
    val success: Boolean,
    val data: ValidationData? = null,
    val message: String? = null
)

data class SaveRefundAccountRequest(
    @SerializedName("bank_id") val bankId: Long,
    @SerializedName("account_number") val accountNumber: String,
    @SerializedName("account_holder_name") val accountHolderName: String,
    @SerializedName("ownership_confirmed") val ownershipConfirmed: Boolean,
    @SerializedName("is_primary") val isPrimary: Boolean = false
)

data class RefundAccountBankDto(
    @SerializedName("bank_code") val bankCode: String? = null,
    @SerializedName("bank_name") val bankName: String? = null,
    @SerializedName("short_name") val shortName: String? = null,
    @SerializedName("bank_category_label") val categoryLabel: String? = null
)

data class RefundAccountData(
    val id: Long = 0,
    val bank: RefundAccountBankDto? = null,
    @SerializedName("account_number_masked") val accountNumberMasked: String? = null,
    @SerializedName("account_holder_name") val accountHolderName: String? = null,
    @SerializedName("verification_status") val verificationStatus: String? = null,
    @SerializedName("verification_status_label") val verificationStatusLabel: String? = null,
    @SerializedName("is_primary") val isPrimary: Boolean = false,
    @SerializedName("ownership_confirmed") val ownershipConfirmed: Boolean = false,
    @SerializedName("review_note") val reviewNote: String? = null
)

data class RefundAccountListData(
    val accounts: List<RefundAccountData> = emptyList(),
    val total: Int = 0,
    @SerializedName("has_primary") val hasPrimary: Boolean = false
)

data class RefundAccountsResponse(
    val success: Boolean,
    val data: RefundAccountListData? = null,
    val message: String? = null
)

data class RefundAccountResponse(
    val success: Boolean,
    val data: RefundAccountData? = null,
    val message: String? = null
)
