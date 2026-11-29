package com.christopheraldoo.petheal.ui.screens.caregiver

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.model.CaregiverInvitationsData
import com.christopheraldoo.petheal.data.repository.CaregiverRepository
import com.christopheraldoo.petheal.data.repository.Result
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import javax.inject.Inject

data class CaregiverHubUiState(
    val data: CaregiverInvitationsData = CaregiverInvitationsData(),
    val isLoading: Boolean = true,
    val actionId: Int? = null,
    val error: String? = null,
    val message: String? = null
)

@HiltViewModel
class CaregiverHubViewModel @Inject constructor(
    private val repository: CaregiverRepository
) : ViewModel() {

    private val _state = MutableStateFlow(CaregiverHubUiState())
    val state: StateFlow<CaregiverHubUiState> = _state.asStateFlow()

    fun load() {
        viewModelScope.launch {
            _state.update { it.copy(isLoading = it.data.invitations.isEmpty() && it.data.active.isEmpty(), error = null) }
            when (val result = repository.getInvitations()) {
                is Result.Success -> _state.update {
                    it.copy(isLoading = false, data = result.data, error = null)
                }
                is Result.Error -> _state.update {
                    it.copy(isLoading = false, error = result.message)
                }
                else -> _state.update { it.copy(isLoading = false) }
            }
        }
    }

    fun accept(id: Int) {
        act(id, "Undangan diterima. Hewan sekarang muncul di daftar Anda.") {
            repository.accept(id)
        }
    }

    fun decline(id: Int) {
        act(id, "Undangan ditolak.") {
            repository.decline(id)
        }
    }

    fun leave(id: Int) {
        act(id, "Akses pengasuh sudah dihentikan.") {
            repository.leave(id)
        }
    }

    private fun act(id: Int, successMessage: String, call: suspend () -> Result<Unit>) {
        if (_state.value.actionId != null) return
        viewModelScope.launch {
            _state.update { it.copy(actionId = id, error = null, message = null) }
            when (val result = call()) {
                is Result.Success -> {
                    _state.update { it.copy(actionId = null, message = successMessage) }
                    load()
                }
                is Result.Error -> _state.update {
                    it.copy(actionId = null, error = result.message)
                }
                else -> _state.update { it.copy(actionId = null) }
            }
        }
    }

    fun clearNotice() {
        _state.update { it.copy(message = null, error = null) }
    }
}
