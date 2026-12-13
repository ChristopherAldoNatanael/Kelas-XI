package com.christopheraldoo.petheal.ui.navigation

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.local.PreferencesManager
import com.christopheraldoo.petheal.data.local.SessionEvents
import com.christopheraldoo.petheal.data.repository.AuthRepository
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.SharedFlow
import kotlinx.coroutines.launch
import javax.inject.Inject

@HiltViewModel
class NavigationViewModel @Inject constructor(
    private val preferencesManager: PreferencesManager,
    private val authRepository: AuthRepository
) : ViewModel() {

    val isLoggedIn: Flow<Boolean> = preferencesManager.isLoggedIn

    /** PHASE 7 (§21): collected once in NavHost → navigate to login. */
    val sessionEvents: SharedFlow<Any> = SessionEvents.events

    /**
     * MULTI-CLINIC: slug klinik yang dipakai untuk transaksi (header
     * X-Clinic-Slug). Hanya dibaca oleh NavHost untuk mengarahkan tombol
     * booking — tidak pernah menulis/mengubah klinik.
     */
    val activeClinicSlug: Flow<String?> = preferencesManager.clinicSlug

    /**
     * Membersihkan seluruh data akun setelah sesi berakhir paksa (401).
     *
     * Dipanggil SEBELUM navigasi ke layar masuk. `NetworkInterceptor` hanya
     * menghapus preferensi sesi (operasi cepat di thread jaringan); pembersihan
     * cache offline, rekam medis, cache HTTP, dan berkas sementara dilakukan di
     * sini agar tidak memperlambat permintaan yang gagal (audit SEC-02).
     */
    fun clearExpiredSession() {
        viewModelScope.launch {
            runCatching { authRepository.handleExpiredSession() }
        }
    }
}
