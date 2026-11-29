package com.christopheraldoo.petheal.ui.screens.caregiver

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.model.CaregiverPetRef
import com.christopheraldoo.petheal.data.model.PetCaregiverLink
import com.christopheraldoo.petheal.data.repository.CaregiverRepository
import com.christopheraldoo.petheal.data.repository.Result
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import javax.inject.Inject

data class PetCaregiversUiState(
    val pet: CaregiverPetRef? = null,
    val caregivers: List<PetCaregiverLink> = emptyList(),
    val maxCaregivers: Int = 5,
    val isLoading: Boolean = true,
    val isSubmitting: Boolean = false,
    val error: String? = null,
    val permission: String = "schedule_only",
    val email: String = "",
    val message: String? = null
) {
    val active: List<PetCaregiverLink>
        get() = caregivers.filter { it.status == "active" }

    val pending: List<PetCaregiverLink>
        get() = caregivers.filter { it.status == "invited" }

    val canInvite: Boolean
        get() = email.trim().isNotEmpty() && !isSubmitting
}

@HiltViewModel
class PetCaregiversViewModel @Inject constructor(
    private val repository: CaregiverRepository
) : ViewModel() {

    private val _state = MutableStateFlow(PetCaregiversUiState())
    val state: StateFlow<PetCaregiversUiState> = _state.asStateFlow()

    fun load(petId: Int) {
        viewModelScope.launch {
            _state.update { it.copy(isLoading = it.pet == null, error = null) }
            when (val result = repository.getPetCaregivers(petId)) {
                is Result.Success -> _state.update {
                    it.copy(
                        isLoading = false,
                        pet = result.data.pet,
                        caregivers = result.data.caregivers,
                        maxCaregivers = result.data.maxCaregivers,
                        error = null
                    )
                }
                is Result.Error -> _state.update {
                    it.copy(isLoading = false, error = result.message)
                }
                else -> _state.update { it.copy(isLoading = false) }
            }
        }
    }

    fun setEmail(value: String) {
        _state.update { it.copy(email = value.take(255), message = null) }
    }

    fun setPermission(value: String) {
        _state.update { it.copy(permission = value) }
    }

    fun invite(petId: Int) {
        val current = _state.value
        if (!current.canInvite) return

        viewModelScope.launch {
            _state.update { it.copy(isSubmitting = true, error = null, message = null) }
            when (val result = repository.invite(petId, current.email, current.permission)) {
                is Result.Success -> {
                    _state.update {
                        it.copy(
                            isSubmitting = false,
                            email = "",
                            message = "Undangan dikirim. Pengasuh perlu menyetujuinya dari akunnya."
                        )
                    }
                    load(petId)
                }
                is Result.Error -> _state.update {
                    it.copy(isSubmitting = false, error = result.message)
                }
                else -> _state.update { it.copy(isSubmitting = false) }
            }
        }
    }

    fun updatePermission(petId: Int, id: Int, permission: String) {
        viewModelScope.launch {
            _state.update { it.copy(isSubmitting = true, message = null) }
            when (val result = repository.updatePermission(petId, id, permission)) {
                is Result.Success -> {
                    _state.update {
                        it.copy(isSubmitting = false, message = "Izin pengasuh diperbarui.")
                    }
                    load(petId)
                }
                is Result.Error -> _state.update {
                    it.copy(isSubmitting = false, error = result.message)
                }
                else -> _state.update { it.copy(isSubmitting = false) }
            }
        }
    }

    fun resend(petId: Int, id: Int) {
        if (_state.value.isSubmitting) return
        viewModelScope.launch {
            _state.update { it.copy(isSubmitting = true, message = null, error = null) }
            when (val result = repository.resend(petId, id)) {
                is Result.Success -> {
                    _state.update { it.copy(isSubmitting = false, message = "Undangan dikirim ulang.") }
                    load(petId)
                }
                is Result.Error -> _state.update {
                    it.copy(isSubmitting = false, error = result.message)
                }
                else -> _state.update { it.copy(isSubmitting = false) }
            }
        }
    }

    fun revoke(petId: Int, id: Int) {
        viewModelScope.launch {
            _state.update { it.copy(isSubmitting = true, message = null) }
            when (val result = repository.revoke(petId, id)) {
                is Result.Success -> {
                    _state.update {
                        it.copy(isSubmitting = false, message = "Akses pengasuh sudah dicabut.")
                    }
                    load(petId)
                }
                is Result.Error -> _state.update {
                    it.copy(isSubmitting = false, error = result.message)
                }
                else -> _state.update { it.copy(isSubmitting = false) }
            }
        }
    }

    fun clearNotice() {
        _state.update { it.copy(message = null, error = null) }
    }
}
