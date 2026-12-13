package com.christopheraldoo.petheal.ui.security

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.local.PreferencesManager
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.launch
import javax.inject.Inject

/**
 * Sesi "sudah dibuka" untuk rekam medis, berlaku selama proses aplikasi hidup.
 *
 * Sebelumnya status terbuka disimpan sebagai `remember { mutableStateOf(false) }`
 * hanya di dalam `MedicalRecordsScreen`. Akibatnya membuka rekam medis lewat
 * notifikasi, tautan booking, atau layar detail rekam medis tidak pernah
 * meminta biometrik walaupun saklar "Kunci rekam medis" aktif (audit SEC-03).
 *
 * Status di sini dipakai bersama oleh SEMUA jalur masuk rekam medis, sehingga
 * satu kali autentikasi membuka seluruh sesi (pola yang sama dengan aplikasi
 * perbankan), dan logout/sesi berakhir menutupnya kembali.
 */
object MedicalRecordAccessSession {

    @Volatile
    private var unlocked = false

    fun isUnlocked(): Boolean = unlocked

    fun unlock() {
        unlocked = true
    }

    fun lock() {
        unlocked = false
    }
}

/**
 * Sumber tunggal status kunci rekam medis untuk UI.
 *
 * `lockEnabled == null` berarti status belum terbaca (jangan menampilkan
 * konten, jangan memunculkan prompt).
 */
@HiltViewModel
class MedicalRecordLockViewModel @Inject constructor(
    private val preferencesManager: PreferencesManager
) : ViewModel() {

    private val _lockEnabled = MutableStateFlow<Boolean?>(null)
    val lockEnabled: StateFlow<Boolean?> = _lockEnabled.asStateFlow()

    private val _unlocked = MutableStateFlow(MedicalRecordAccessSession.isUnlocked())
    val unlocked: StateFlow<Boolean> = _unlocked.asStateFlow()

    init {
        refreshLockState()
    }

    /** Diperlukan karena saklar bisa berubah saat aplikasi berjalan. */
    fun refreshLockState() {
        viewModelScope.launch {
            _lockEnabled.value = runCatching {
                preferencesManager.medicalRecordLockEnabled.first()
            }.getOrDefault(false)
        }
    }

    fun onUnlocked() {
        MedicalRecordAccessSession.unlock()
        _unlocked.value = true
    }
}
