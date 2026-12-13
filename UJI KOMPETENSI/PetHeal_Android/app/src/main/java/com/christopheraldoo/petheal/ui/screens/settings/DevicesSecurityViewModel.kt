package com.christopheraldoo.petheal.ui.screens.settings

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.model.AuthDeviceDto
import com.christopheraldoo.petheal.data.model.SecurityEventDto
import com.christopheraldoo.petheal.data.repository.Result
import com.christopheraldoo.petheal.data.repository.SecurityRepository
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.async
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import javax.inject.Inject

/**
 * State layar "Perangkat & Keamanan".
 *
 * Semua data berasal dari server. ViewModel tidak menebak apakah sebuah
 * perangkat masih aktif: server yang menentukan lewat token yang benar-benar
 * hidup.
 */
@HiltViewModel
class DevicesSecurityViewModel @Inject constructor(
    private val securityRepository: SecurityRepository
) : ViewModel() {

    data class UiState(
        val isLoading: Boolean = true,
        val isRefreshing: Boolean = false,
        val devices: List<AuthDeviceDto> = emptyList(),
        val events: List<SecurityEventDto> = emptyList(),
        val unreadEvents: Int = 0,
        val error: String? = null,
        val notice: String? = null,
        val busyDeviceId: Int? = null,
        val isRevokingAll: Boolean = false,
        val isMarkingRead: Boolean = false,
        val renameTarget: AuthDeviceDto? = null
    ) {
        val currentDevice: AuthDeviceDto? get() = devices.firstOrNull { it.isCurrent }
        val otherDevices: List<AuthDeviceDto> get() = devices.filterNot { it.isCurrent }

        /** Peringatan belum dibaca → header berubah menjadi "perlu dicek". */
        val needsAttention: Boolean get() = events.any { !it.read && it.isWarning }
    }

    private val _uiState = MutableStateFlow(UiState())
    val uiState: StateFlow<UiState> = _uiState.asStateFlow()

    init {
        load()
    }

    fun load(showSpinner: Boolean = true) {
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(
                isLoading = showSpinner && _uiState.value.devices.isEmpty(),
                isRefreshing = !showSpinner,
                error = null
            )

            val devicesDeferred = async { securityRepository.getDevices() }
            val eventsDeferred = async { securityRepository.getSecurityEvents(perPage = 20) }

            val devicesResult = devicesDeferred.await()
            val eventsResult = eventsDeferred.await()

            if (devicesResult is Result.Error) {
                _uiState.value = _uiState.value.copy(
                    isLoading = false,
                    isRefreshing = false,
                    error = devicesResult.message
                )
                return@launch
            }

            val deviceData = (devicesResult as Result.Success).data
            val events = (eventsResult as? Result.Success)?.data

            _uiState.value = _uiState.value.copy(
                isLoading = false,
                isRefreshing = false,
                devices = deviceData.devices,
                events = events?.data ?: _uiState.value.events,
                unreadEvents = events?.meta?.unread ?: deviceData.unreadSecurityEvents,
                error = null
            )
        }
    }

    fun revokeDevice(device: AuthDeviceDto) {
        if (_uiState.value.busyDeviceId != null) return

        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(busyDeviceId = device.id)

            when (val result = securityRepository.revokeDevice(device.id)) {
                is Result.Success -> {
                    _uiState.value = _uiState.value.copy(
                        busyDeviceId = null,
                        notice = "Perangkat berhasil dikeluarkan.",
                        devices = _uiState.value.devices.filterNot { it.id == device.id }
                    )
                    // Riwayat keamanan ikut berubah (event "perangkat dikeluarkan").
                    reloadEvents()
                }

                is Result.Error -> _uiState.value = _uiState.value.copy(
                    busyDeviceId = null,
                    error = result.message
                )

                else -> Unit
            }
        }
    }

    fun revokeAllOtherDevices() {
        if (_uiState.value.isRevokingAll) return

        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isRevokingAll = true)

            when (val result = securityRepository.revokeOtherSessions()) {
                is Result.Success -> {
                    _uiState.value = _uiState.value.copy(
                        isRevokingAll = false,
                        notice = "Semua perangkat lain sudah dikeluarkan.",
                        devices = _uiState.value.devices.filter { it.isCurrent }
                    )
                    reloadEvents()
                }

                is Result.Error -> _uiState.value = _uiState.value.copy(
                    isRevokingAll = false,
                    error = result.message
                )

                else -> Unit
            }
        }
    }

    fun requestRename(device: AuthDeviceDto) {
        _uiState.value = _uiState.value.copy(renameTarget = device)
    }

    fun dismissRename() {
        _uiState.value = _uiState.value.copy(renameTarget = null)
    }

    fun renameDevice(name: String) {
        val target = _uiState.value.renameTarget ?: return
        val clean = name.trim()

        if (clean.length < 2) {
            _uiState.value = _uiState.value.copy(error = "Nama perangkat minimal 2 karakter.")
            return
        }

        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(busyDeviceId = target.id)

            when (val result = securityRepository.renameDevice(target.id, clean)) {
                is Result.Success -> _uiState.value = _uiState.value.copy(
                    busyDeviceId = null,
                    renameTarget = null,
                    notice = "Nama perangkat diperbarui.",
                    devices = _uiState.value.devices.map {
                        if (it.id == result.data.id) result.data else it
                    }
                )

                is Result.Error -> _uiState.value = _uiState.value.copy(
                    busyDeviceId = null,
                    error = result.message
                )

                else -> Unit
            }
        }
    }

    fun markEventsRead() {
        if (_uiState.value.isMarkingRead || _uiState.value.unreadEvents == 0) return

        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isMarkingRead = true)

            when (securityRepository.markEventsRead()) {
                is Result.Success -> _uiState.value = _uiState.value.copy(
                    isMarkingRead = false,
                    unreadEvents = 0,
                    events = _uiState.value.events.map { event ->
                        if (event.read) event else event.copy(read = true)
                    }
                )

                is Result.Error -> _uiState.value = _uiState.value.copy(
                    isMarkingRead = false,
                    error = "Aktivitas gagal ditandai. Coba lagi."
                )

                else -> Unit
            }
        }
    }

    fun consumeNotice() {
        _uiState.value = _uiState.value.copy(notice = null)
    }

    fun consumeError() {
        _uiState.value = _uiState.value.copy(error = null)
    }

    private suspend fun reloadEvents() {
        when (val events = securityRepository.getSecurityEvents(perPage = 20)) {
            is Result.Success -> _uiState.value = _uiState.value.copy(
                events = events.data.data,
                unreadEvents = events.data.meta?.unread ?: _uiState.value.unreadEvents
            )

            else -> Unit
        }
    }
}
