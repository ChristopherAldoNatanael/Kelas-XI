package com.christopheraldoo.petheal.ui.screens.profile

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.model.BankDto
import com.christopheraldoo.petheal.data.model.RefundAccountData
import com.christopheraldoo.petheal.data.model.ValidationData
import com.christopheraldoo.petheal.data.repository.RefundAccountRepository
import com.christopheraldoo.petheal.data.repository.Result
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import javax.inject.Inject

/**
 * State layar rekening pengembalian dana.
 *
 * Aturan penting:
 * - validasi dan penyimpanan selalu diputuskan server;
 * - nama pemilik diketik pengguna, bukan diambil dari bank;
 * - tombol simpan hanya aktif setelah server menyatakan format valid DAN
 *   pengguna mencentang konfirmasi kepemilikan;
 * - hasil validasi hanya berlaku untuk bank + nomor + nama yang benar-benar
 *   diperiksa.
 */
data class RefundAccountUiState(
    val isLoadingBanks: Boolean = true,
    val banks: List<BankDto> = emptyList(),
    val banksError: String? = null,
    val policyNote: String = "",
    val accounts: List<RefundAccountData> = emptyList(),
    val isLoadingAccounts: Boolean = true,
    val accountsError: String? = null,
    val selectedBank: BankDto? = null,
    val accountNumber: String = "",
    val holderName: String = "",
    val ownershipConfirmed: Boolean = false,
    val isValidating: Boolean = false,
    val validation: ValidationData? = null,
    val validationError: String? = null,
    val checkedBankCode: String? = null,
    val checkedNumber: String? = null,
    val checkedHolder: String? = null,
    val isSaving: Boolean = false,
    val saveError: String? = null,
    val actionError: String? = null,
    val busyAccountId: Long? = null,
    val editingId: Long? = null,
    val saved: Boolean = false,
    val profileName: String? = null
) {
    val hasAccounts: Boolean get() = accounts.isNotEmpty()

    val primaryAccount: RefundAccountData? get() = accounts.firstOrNull { it.isPrimary } ?: accounts.firstOrNull()

    /** Kesalahan format yang bisa diketahui tanpa memanggil server. */
    val localNumberError: String?
        get() {
            if (accountNumber.isEmpty()) return null
            if (accountNumber.any { !it.isDigit() }) return "Nomor rekening hanya boleh berisi angka."

            val bank = selectedBank ?: return null
            if (accountNumber.length < bank.minLength || accountNumber.length > bank.maxLength) {
                return "Nomor rekening ${bank.shortName ?: bank.name} harus ${bank.lengthHint}."
            }

            return null
        }

    val holderError: String?
        get() = if (holderName.isBlank() || holderName.none { it.isLetter() }) {
            "Nama pemilik rekening wajib diisi."
        } else {
            null
        }

    val canValidate: Boolean
        get() = selectedBank != null &&
            accountNumber.isNotEmpty() &&
            localNumberError == null &&
            holderError == null &&
            !isValidating &&
            !isSaving

    /** Validasi hanya berlaku untuk input yang benar-benar dikirim ke server. */
    val validationMatchesInput: Boolean
        get() = validation?.valid == true &&
            checkedBankCode == selectedBank?.code &&
            checkedNumber == accountNumber &&
            checkedHolder == holderName.trim()

    val showNameWarning: Boolean
        get() = validationMatchesInput && validation?.nameMatchesProfile == false

    val canSave: Boolean
        get() = validationMatchesInput && ownershipConfirmed && !isSaving

    val isEditing: Boolean get() = editingId != null
}

@HiltViewModel
class RefundAccountViewModel @Inject constructor(
    private val repository: RefundAccountRepository
) : ViewModel() {

    private val _state = MutableStateFlow(RefundAccountUiState())
    val state: StateFlow<RefundAccountUiState> = _state.asStateFlow()

    private var initialized = false

    fun start(profileName: String?) {
        if (initialized) return
        initialized = true

        _state.value = _state.value.copy(profileName = profileName)
        loadBanks()
        loadAccounts()
    }

    fun reloadBanks() {
        _state.value = _state.value.copy(isLoadingBanks = true, banksError = null)
        loadBanks()
    }

    private fun loadBanks() {
        viewModelScope.launch {
            when (val result = repository.getBanks()) {
                is Result.Success -> _state.value = _state.value.copy(
                    isLoadingBanks = false,
                    banks = result.data.banks,
                    banksError = null,
                    policyNote = result.data.policy.note
                )
                is Result.Error -> _state.value = _state.value.copy(
                    isLoadingBanks = false,
                    banksError = result.message
                )
                Result.Loading -> Unit
            }
        }
    }

    private fun loadAccounts(showLoading: Boolean = true) {
        if (showLoading) {
            _state.value = _state.value.copy(isLoadingAccounts = true, accountsError = null)
        }

        viewModelScope.launch {
            when (val result = repository.getAccounts()) {
                is Result.Success -> _state.value = _state.value.copy(
                    isLoadingAccounts = false,
                    accounts = result.data.accounts,
                    accountsError = null
                )
                is Result.Error -> _state.value = _state.value.copy(
                    isLoadingAccounts = false,
                    accountsError = result.message
                )
                Result.Loading -> Unit
            }
        }
    }

    fun selectBank(bank: BankDto) {
        if (_state.value.selectedBank?.code == bank.code) return

        _state.value = _state.value.copy(
            selectedBank = bank,
            validation = null,
            validationError = null,
            checkedBankCode = null,
            checkedNumber = null,
            checkedHolder = null,
            saveError = null
        )
    }

    fun updateAccountNumber(raw: String) {
        val bank = _state.value.selectedBank
        val digits = raw.filter { it.isDigit() }.take((bank?.maxLength ?: 20).coerceAtMost(34))
        invalidateValidationIfChanged(number = digits)
    }

    fun updateHolderName(raw: String) {
        val name = raw.filter { it.isLetterOrDigit() || it in " .'-" }.take(150)
        invalidateValidationIfChanged(holder = name)
    }

    fun setOwnershipConfirmed(confirmed: Boolean) {
        _state.value = _state.value.copy(ownershipConfirmed = confirmed, saveError = null)
    }

    private fun invalidateValidationIfChanged(number: String? = null, holder: String? = null) {
        val current = _state.value
        val newNumber = number ?: current.accountNumber
        val newHolder = holder ?: current.holderName
        val stillMatches = current.checkedNumber == newNumber && current.checkedHolder == newHolder.trim()

        _state.value = current.copy(
            accountNumber = newNumber,
            holderName = newHolder,
            validation = if (stillMatches) current.validation else null,
            validationError = null,
            saveError = null
        )
    }

    fun validate() {
        val current = _state.value
        val bank = current.selectedBank ?: return
        if (!current.canValidate) return

        _state.value = current.copy(isValidating = true, validationError = null, saveError = null)

        viewModelScope.launch {
            when (val result = repository.validate(
                bank = bank,
                accountNumber = current.accountNumber,
                holderName = current.holderName.trim(),
                ownershipConfirmed = current.ownershipConfirmed
            )) {
                is Result.Success -> _state.value = _state.value.copy(
                    isValidating = false,
                    validation = result.data,
                    checkedBankCode = bank.code,
                    checkedNumber = current.accountNumber,
                    checkedHolder = current.holderName.trim(),
                    validationError = if (result.data.valid) null else result.data.errors.values.firstOrNull()
                )
                is Result.Error -> _state.value = _state.value.copy(
                    isValidating = false,
                    validation = null,
                    validationError = result.message
                )
                Result.Loading -> Unit
            }
        }
    }

    fun save() {
        val current = _state.value
        val bank = current.selectedBank ?: return
        if (!current.canSave) return

        _state.value = current.copy(isSaving = true, saveError = null)

        viewModelScope.launch {
            val editingId = current.editingId
            val result = if (editingId == null) {
                repository.create(
                    bank = bank,
                    accountNumber = current.accountNumber,
                    holderName = current.holderName.trim(),
                    ownershipConfirmed = current.ownershipConfirmed,
                    isPrimary = !current.hasAccounts
                )
            } else {
                repository.update(
                    accountId = editingId,
                    bank = bank,
                    accountNumber = current.accountNumber,
                    holderName = current.holderName.trim(),
                    ownershipConfirmed = current.ownershipConfirmed,
                    isPrimary = current.accounts.firstOrNull { it.id == editingId }?.isPrimary == true
                )
            }

            when (result) {
                is Result.Success -> {
                    _state.value = resetForm(_state.value.copy(isSaving = false, saved = true))
                    loadAccounts(showLoading = false)
                }
                is Result.Error -> _state.value = _state.value.copy(
                    isSaving = false,
                    saveError = result.message
                )
                Result.Loading -> Unit
            }
        }
    }

    /** Mode ubah: nomor tidak dapat diambil dari server (hanya tersamar). */
    fun startEdit(account: RefundAccountData) {
        val bankCode = account.bank?.bankCode
        val bank = _state.value.banks.firstOrNull { it.code == bankCode }

        _state.value = _state.value.copy(
            editingId = account.id,
            selectedBank = bank,
            accountNumber = "",
            holderName = account.accountHolderName.orEmpty(),
            ownershipConfirmed = false,
            validation = null,
            validationError = null,
            checkedBankCode = null,
            checkedNumber = null,
            checkedHolder = null,
            saveError = null,
            actionError = null
        )
    }

    fun cancelEdit() {
        _state.value = resetForm(_state.value)
    }

    fun delete(account: RefundAccountData) {
        if (_state.value.busyAccountId != null) return

        _state.value = _state.value.copy(busyAccountId = account.id, actionError = null)

        viewModelScope.launch {
            when (val result = repository.delete(account.id)) {
                is Result.Success -> {
                    val current = _state.value
                    _state.value = if (current.editingId == account.id) {
                        resetForm(current.copy(busyAccountId = null))
                    } else {
                        current.copy(busyAccountId = null)
                    }
                    loadAccounts(showLoading = false)
                }
                is Result.Error -> _state.value = _state.value.copy(
                    busyAccountId = null,
                    actionError = result.message
                )
                Result.Loading -> Unit
            }
        }
    }

    fun setPrimary(account: RefundAccountData) {
        if (account.isPrimary || _state.value.busyAccountId != null) return

        _state.value = _state.value.copy(busyAccountId = account.id, actionError = null)

        viewModelScope.launch {
            when (val result = repository.setPrimary(account.id)) {
                is Result.Success -> {
                    _state.value = _state.value.copy(busyAccountId = null)
                    loadAccounts(showLoading = false)
                }
                is Result.Error -> _state.value = _state.value.copy(
                    busyAccountId = null,
                    actionError = result.message
                )
                Result.Loading -> Unit
            }
        }
    }

    fun retryAccounts() {
        loadAccounts()
    }

    fun clearSavedFlag() {
        _state.value = _state.value.copy(saved = false)
    }

    fun clearActionError() {
        _state.value = _state.value.copy(actionError = null)
    }

    private fun resetForm(state: RefundAccountUiState): RefundAccountUiState = state.copy(
        editingId = null,
        selectedBank = null,
        accountNumber = "",
        holderName = "",
        ownershipConfirmed = false,
        validation = null,
        validationError = null,
        checkedBankCode = null,
        checkedNumber = null,
        checkedHolder = null,
        saveError = null
    )
}
