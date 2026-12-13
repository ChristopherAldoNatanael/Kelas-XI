package com.christopheraldoo.petheal.ui.screens.auth

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.local.PreferencesManager
import com.christopheraldoo.petheal.data.model.CaptchaChallenge
import com.christopheraldoo.petheal.data.model.CaptchaConfig
import com.christopheraldoo.petheal.data.repository.AuthRepository
import com.christopheraldoo.petheal.data.repository.Result
import com.google.firebase.messaging.FirebaseMessaging
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.tasks.await
import javax.inject.Inject

data class LoginUiState(
    val isLoading: Boolean = false,
    val isSuccess: Boolean = false,
    // PHASE 7: Google accounts born without a clinic must finish setup first.
    val needsClinicSetup: Boolean = false,
    /**
     * Akun (biasanya Google) yang belum punya nomor WhatsApp. Layar masuk
     * menawarkan pengisian sekali sebelum user masuk ke Beranda, supaya klinik
     * punya nomor untuk konfirmasi jadwal dan pengembalian dana.
     */
    val needsPhone: Boolean = false,
    val error: String? = null,
    /**
     * Audit A1: backend meminta captcha setelah 3x gagal. Non-null berarti
     * layar login harus menampilkan soal + input jawaban sebelum mencoba lagi.
     */
    val captcha: CaptchaChallenge? = null,
    val captchaError: String? = null,
    /** Provider aktif: Turnstile (Cloudflare) atau captcha mandiri. */
    val captchaConfig: CaptchaConfig = CaptchaConfig(),
    val turnstileToken: String? = null,
    val turnstileError: String? = null,
    val showNativeFallback: Boolean = false,
    /** Sisa detik kunci perangkat (salah sandi berulang). 0 = tidak terkunci. */
    val deviceLockSeconds: Int = 0
)

@HiltViewModel
class LoginViewModel @Inject constructor(
    private val authRepository: AuthRepository,
    private val preferencesManager: PreferencesManager
) : ViewModel() {

    private var countdownJob: Job? = null

    private val _uiState = MutableStateFlow(LoginUiState())
    val uiState: StateFlow<LoginUiState> = _uiState.asStateFlow()
    val authProvider: Flow<String?> = preferencesManager.authProvider

    init {
        // Provider + soal diambil sejak layar dibuka, sehingga kartu verifikasi
        // tampil langsung dan tombol masuk menunggu sampai verifikasi selesai.
        refreshCaptcha()
    }

    fun loginWithEmailPassword(
        email: String,
        password: String,
        clinicSlug: String? = null,
        captchaAnswer: String? = null,
        turnstileToken: String? = null
    ) {
        val state = _uiState.value
        val challenge = state.captcha

        // Kunci perangkat masih berjalan: jangan kirim request sama sekali.
        if (state.deviceLockSeconds > 0) {
            _uiState.value = state.copy(
                error = "Terlalu banyak percobaan. Tunggu hitungan selesai sebelum mencoba lagi."
            )
            return
        }

        if (challenge != null) {
            val providerNeedsTurnstile = state.captchaConfig.isTurnstile && !state.showNativeFallback

            if (providerNeedsTurnstile && turnstileToken.isNullOrBlank()) {
                _uiState.value = state.copy(turnstileError = "Selesaikan verifikasi Cloudflare terlebih dahulu.")
                return
            }

            if ((!providerNeedsTurnstile || state.showNativeFallback) && captchaAnswer.isNullOrBlank()) {
                _uiState.value = state.copy(captchaError = "Jawab soal verifikasi terlebih dahulu.")
                return
            }
        }

        viewModelScope.launch {
            _uiState.value = state.copy(isLoading = true, error = null, captchaError = null, turnstileError = null)
            // Fetch the current FCM token — never send null so the server
            // always has an up-to-date device token for push notifications.
            val fcmToken = try {
                FirebaseMessaging.getInstance().token.await()
            } catch (e: Exception) { null }
            // Repository sudah memetakan error jaringan menjadi Result.Error,
            // tetapi exception tak terduga (bug parsing, SecurityException)
            // tidak boleh membuat tombol Masuk berputar selamanya tanpa pesan.
            try {
            when (
                val result = authRepository.loginWithEmailPassword(
                    email = email,
                    password = password,
                    fcmToken = fcmToken,
                    clinicSlug = clinicSlug,
                    captchaId = challenge?.captchaId,
                    captchaAnswer = captchaAnswer,
                    turnstileToken = turnstileToken
                )
            ) {
                // MULTI-CLINIC DISCOVERY: akun pasien tanpa klinik adalah state
                // SAH (bukan error) — langsung masuk Home, klinik dipilih saat
                // booking. `needsClinicSetup` hanya untuk akun lama yang masih
                // belum punya klinik sama sekali DAN tidak akan dipaksa.
                is Result.Success -> {
                    val phoneMissing = result.data.user.phone.isNullOrBlank()
                    _uiState.value = LoginUiState(
                        isSuccess = !phoneMissing,
                        needsPhone = phoneMissing
                    )
                }
                is Result.Error  -> {
                    // Kunci perangkat: tampilkan hitung mundur dan matikan aksi.
                    val lockSeconds = result.retryAfterSeconds
                    if (result.code == "device_locked" && lockSeconds != null && lockSeconds > 0) {
                        _uiState.value = LoginUiState(
                            error = result.message,
                            captcha = state.captcha,
                            captchaConfig = state.captchaConfig,
                            deviceLockSeconds = lockSeconds
                        )
                        startDeviceCountdown()
                        return@launch
                    }

                    // Bila server meminta verifikasi manusia, ambil provider yang
                    // aktif supaya layar menampilkan widget yang benar.
                    val config = if (result.captcha != null) {
                        when (val cfg = authRepository.fetchCaptchaConfig()) {
                            is Result.Success -> cfg.data
                            else -> state.captchaConfig
                        }
                    } else state.captchaConfig

                    _uiState.value = LoginUiState(
                        error = if (result.captcha != null) null else result.message,
                        captcha = result.captcha,
                        captchaError = if (result.captcha != null) result.message else null,
                        captchaConfig = config,
                        showNativeFallback = !config.isTurnstile
                    )
                }
                else             -> Unit
            }
            } catch (t: Throwable) {
                if (t is kotlinx.coroutines.CancellationException) throw t
                _uiState.value = _uiState.value.copy(
                    isLoading = false,
                    error = "Gagal masuk. Periksa koneksi lalu coba lagi."
                )
            }
        }
    }

    /** Ambil soal captcha baru (tombol "ganti soal" di layar login). */
    fun refreshCaptcha() {
        viewModelScope.launch {
            val config = when (val cfg = authRepository.fetchCaptchaConfig()) {
                is Result.Success -> cfg.data
                else -> _uiState.value.captchaConfig
            }

            when (val result = authRepository.fetchCaptcha()) {
                is Result.Success -> _uiState.value = _uiState.value.copy(
                    captcha = result.data,
                    captchaError = null,
                    turnstileToken = null,
                    captchaConfig = config
                )
                is Result.Error -> _uiState.value = _uiState.value.copy(captchaError = result.message)
                else -> Unit
            }
        }
    }

    /**
     * Hitung mundur kunci perangkat. State dikurangi tiap detik supaya UI bisa
     * menampilkan mm:ss dan tombol kembali aktif tepat waktu.
     */
    private fun startDeviceCountdown() {
        countdownJob?.cancel()
        countdownJob = viewModelScope.launch {
            while (_uiState.value.deviceLockSeconds > 0) {
                delay(1_000)
                _uiState.value = _uiState.value.copy(
                    deviceLockSeconds = (_uiState.value.deviceLockSeconds - 1).coerceAtLeast(0)
                )
            }
            // Kunci habis: segarkan soal verifikasi untuk percobaan berikutnya.
            refreshCaptcha()
        }
    }

    fun onTurnstileToken(token: String) {
        _uiState.value = _uiState.value.copy(turnstileToken = token, turnstileError = null)
    }

    fun onTurnstileError(reason: String) {
        _uiState.value = _uiState.value.copy(
            turnstileToken = null,
            turnstileError = if (reason == "unreachable") {
                "Verifikasi Cloudflare tidak dapat dimuat. Pakai verifikasi alternatif."
            } else {
                "Verifikasi Cloudflare gagal. Coba lagi atau pakai verifikasi alternatif."
            },
            showNativeFallback = true
        )

        // Pastikan soal cadangan benar-benar ada, supaya pergantian provider
        // tidak pernah berakhir di kolom kosong.
        if (_uiState.value.captcha == null) refreshCaptcha()
    }

    fun useNativeFallback() {
        _uiState.value = _uiState.value.copy(showNativeFallback = true, turnstileError = null)
    }

    fun loginWithGoogleIdToken(
        idToken: String,
        clinicSlug: String? = null,
        turnstileToken: String? = null
    ) {
        val lockLeft = _uiState.value.deviceLockSeconds
        if (lockLeft > 0) {
            _uiState.value = _uiState.value.copy(
                error = "Terlalu banyak percobaan. Tunggu hitungan selesai sebelum mencoba lagi."
            )
            return
        }

        viewModelScope.launch {
            _uiState.value = LoginUiState(isLoading = true)
            val fcmToken = try {
                FirebaseMessaging.getInstance().token.await()
            } catch (e: Exception) { null }
            when (val result = authRepository.loginWithGoogle(idToken, fcmToken, clinicSlug, turnstileToken)) {
                is Result.Success -> {
                    val phoneMissing = result.data.user.phone.isNullOrBlank()
                    _uiState.value = LoginUiState(
                        isSuccess = !phoneMissing,
                        needsPhone = phoneMissing
                    )
                }
                is Result.Error  -> _uiState.value = LoginUiState(error = result.message)
                else             -> Unit
            }
        }
    }

    fun clearError() {
        _uiState.value = _uiState.value.copy(error = null)
    }

    fun setError(message: String) {
        _uiState.value = LoginUiState(isLoading = false, error = message)
    }

    fun requestForgotPassword(
        email: String,
        turnstileToken: String? = null,
        onResult: (Result<Unit>) -> Unit
    ) {
        viewModelScope.launch {
            onResult(authRepository.requestForgotPassword(email, turnstileToken))
        }
    }

    /** Konfigurasi verifikasi untuk alur lupa sandi (Cloudflare atau captcha mandiri). */
    fun loadVerificationConfig(onLoaded: (CaptchaConfig) -> Unit) {
        viewModelScope.launch {
            val config = when (val result = authRepository.fetchCaptchaConfig()) {
                is Result.Success -> result.data
                else -> CaptchaConfig()
            }
            onLoaded(config)
        }
    }

    /** PHASE 7: code verification step (was endpoint mati). */
    fun verifyResetCode(email: String, code: String, onResult: (Result<Unit>) -> Unit) {
        viewModelScope.launch {
            onResult(authRepository.verifyResetCode(email, code))
        }
    }

    /** PHASE 7: final step of the reset flow (was endpoint mati). */
    fun resetPassword(email: String, code: String, password: String, onResult: (Result<Unit>) -> Unit) {
        viewModelScope.launch {
            onResult(authRepository.resetPassword(email, code, password))
        }
    }
}
