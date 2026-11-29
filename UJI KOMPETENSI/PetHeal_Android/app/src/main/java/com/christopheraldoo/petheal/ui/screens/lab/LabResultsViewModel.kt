package com.christopheraldoo.petheal.ui.screens.lab

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.model.LabResultOrder
import com.christopheraldoo.petheal.data.repository.LabResultRepository
import com.christopheraldoo.petheal.data.repository.Result
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import javax.inject.Inject

data class LabResultsUiState(
    val isLoading: Boolean = true,
    val orders: List<LabResultOrder> = emptyList(),
    val error: String? = null,
    val refreshing: Boolean = false
)

@HiltViewModel
class LabResultsViewModel @Inject constructor(
    private val repository: LabResultRepository
) : ViewModel() {

    private val _state = MutableStateFlow(LabResultsUiState())
    val state: StateFlow<LabResultsUiState> = _state.asStateFlow()

    init {
        load()
    }

    fun load(force: Boolean = false) {
        if (_state.value.refreshing) return
        viewModelScope.launch {
            _state.value = _state.value.copy(
                isLoading = _state.value.orders.isEmpty(),
                refreshing = _state.value.orders.isNotEmpty(),
                error = null
            )
            when (val result = repository.getResults()) {
                is Result.Success -> _state.value = _state.value.copy(
                    isLoading = false,
                    refreshing = false,
                    orders = result.data,
                    error = null
                )
                is Result.Error -> _state.value = _state.value.copy(
                    isLoading = false,
                    refreshing = false,
                    error = result.message
                )
                Result.Loading -> Unit
            }
        }
    }
}
