package com.christopheraldoo.petheal.ui.screens.auth

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.model.CaptchaChallenge
import com.christopheraldoo.petheal.data.model.CaptchaConfig
import com.christopheraldoo.petheal.data.repository.AuthRepository
import com.christopheraldoo.petheal.data.repository.Result
import com.google.firebase.messaging.FirebaseMessaging
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.tasks.await
import javax.inject.Inject

data class RegisterUiState(
    val isLoading: Boolean = false,
    val isSuccess: Boolean = false,
    /**
     * Email tujuan kode OTP — non-null berarti kode terkirim dan layar harus
     * pindah ke [OtpVerificationScreen]. Akun belum dibuat sampai kode benar.
     */
    val otpSentEmail: String? = null,
    // PHASE 7: same safety net as login (defensive; email register requires
    // a slug upfront so this should rarely trigger).
    val needsClinicSetup: Boolean = false,
    /**
     * Akun Google yang nomornya belum tercatat. Server menerima akun seperti ini
     * apa adanya, tetapi klinik tidak punya jalan menghubungi pasien — jadi
     * aplikasi meminta nomornya sekali di awal, bukan membiarkannya kosong
     * sampai admin klinik menyadarinya saat memproses refund.
     */
    val needsPhone: Boolean = false,
    val error: String? = null,
    /** Soal captcha aktif (audit A1). Null = belum dimuat / tidak diperlukan. */
    val captcha: CaptchaChallenge? = null,
    val captchaError: String? = null,
    val isRefreshingCaptcha: Boolean = false,
    /** Provider aktif: Turnstile (Cloudflare) atau captcha mandiri. */
    val captchaConfig: CaptchaConfig = CaptchaConfig(),
    val turnstileToken: String? = null,
    val turnstileError: String? = null,
    val showNativeFallback: Boolean = false
)

@HiltViewModel
class RegisterViewModel @Inject constructor(
    private val authRepository: AuthRepository
) : ViewModel() {

    private val _uiState = MutableStateFlow(RegisterUiState())
    val uiState: StateFlow<RegisterUiState> = _uiState.asStateFlow()

    init {
        refreshCaptcha()
    }

    /** Ambil provider verifikasi + soal cadangan (juga untuk tombol "soal lain"). */
    fun refreshCaptcha() {
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(
                isRefreshingCaptcha = true,
                captchaError = null,
                turnstileError = null
            )

            // Provider dan soal diambil bersamaan: bila Cloudflare diblokir
            // jaringan, tombol "verifikasi alternatif" sudah siap dipakai.
            val config = when (val result = authRepository.fetchCaptchaConfig()) {
                is Result.Success -> result.data
                else -> CaptchaConfig()
            }

            val challenge = when (val result = authRepository.fetchCaptcha()) {
                is Result.Success -> result.data
                else -> null
            }

            _uiState.value = _uiState.value.copy(
                captchaConfig = config,
                captcha = challenge,
                turnstileToken = null,
                showNativeFallback = !config.isTurnstile,
                isRefreshingCaptcha = false,
                captchaError = if (!config.isTurnstile && challenge == null) {
                    "Verifikasi keamanan gagal dimuat. Periksa koneksi lalu coba lagi."
                } else null
            )
        }
    }

    fun onTurnstileToken(token: String) {
        _uiState.value = _uiState.value.copy(turnstileToken = token, turnstileError = null)
    }

    fun onTurnstileError(reason: String) {
        _uiState.value = _uiState.value.copy(
            turnstileToken = null,
            turnstileError = if (reason == "unreachable") {
                "Verifikasi Cloudflare tidak dapat dimuat. Pakai verifikasi alternatif di bawah."
            } else {
                "Verifikasi Cloudflare gagal. Coba lagi atau pakai verifikasi alternatif."
            },
            showNativeFallback = true
        )
    }

    fun useNativeFallback() {
        _uiState.value = _uiState.value.copy(showNativeFallback = true, turnstileError = null)
    }

    /**
     * Langkah 1 pendaftaran email: minta kode OTP. Akun baru dibuat backend
     * setelah kode diverifikasi (lihat `OtpVerificationViewModel`).
     *
     * [phone] adalah nomor WhatsApp yang diisi di form; ikut dikirim sekarang
     * karena akun baru dibuat dari payload yang tersimpan di server.
     */
    fun requestOtp(
        name: String,
        email: String,
        password: String,
        phone: String? = null,
        clinicSlug: String? = null,
        captchaAnswer: String = "",
        turnstileToken: String? = null
    ) {
        val state = _uiState.value
        val config = state.captchaConfig

        if (!config.isTurnstile) {
            if (state.captcha == null) {
                _uiState.value = state.copy(
                    error = "Verifikasi keamanan belum siap. Muat ulang lalu coba lagi.",
                    captchaError = "Verifikasi keamanan belum dimuat."
                )
                refreshCaptcha()
                return
            }

            if (captchaAnswer.isBlank()) {
                _uiState.value = state.copy(captchaError = "Jawab soal verifikasi terlebih dahulu.")
                return
            }
        } else if (!state.showNativeFallback && turnstileToken.isNullOrBlank()) {
            _uiState.value = state.copy(turnstileError = "Selesaikan verifikasi Cloudflare terlebih dahulu.")
            return
        } else if (state.showNativeFallback && captchaAnswer.isBlank()) {
            _uiState.value = state.copy(captchaError = "Jawab soal verifikasi terlebih dahulu.")
            return
        }

        viewModelScope.launch {
            _uiState.value = state.copy(
                isLoading = true,
                error = null,
                captchaError = null,
                turnstileError = null
            )

            when (
                val result = authRepository.requestRegisterOtp(
                    name = name,
                    email = email,
                    password = password,
                    phone = phone,
                    clinicSlug = clinicSlug,
                    captchaId = state.captcha?.captchaId,
                    captchaAnswer = captchaAnswer.ifBlank { null },
                    turnstileToken = turnstileToken
                )
            ) {
                is Result.Success -> {
                    val body = result.data
                    if (body.mailSent == false) {
                        _uiState.value = RegisterUiState(
                            error = body.message
                                ?: "Kode sudah dibuat, tetapi email gagal dikirim. Coba lagi beberapa saat lagi.",
                            captcha = state.captcha,
                            captchaConfig = config
                        )
                        refreshCaptcha()
                    } else {
                        _uiState.value = RegisterUiState(otpSentEmail = body.data?.email ?: email)
                    }
                }
                is Result.Error -> {
                    // Token Turnstile & soal captcha hanya berlaku sekali.
                    val isCaptchaIssue = result.code?.startsWith("captcha") == true
                    val isTurnstileIssue = result.code?.startsWith("turnstile") == true

                    _uiState.value = state.copy(
                        isLoading = false,
                        error = if (isCaptchaIssue || isTurnstileIssue) null else result.message,
                        captchaError = if (isCaptchaIssue) result.message else null,
                        turnstileError = if (isTurnstileIssue) result.message else null,
                        captcha = result.captcha ?: state.captcha,
                        turnstileToken = null,
                        showNativeFallback = if (result.captcha != null) true else state.showNativeFallback
                    )
                }
                else -> Unit
            }
        }
    }

    fun registerWithGoogleIdToken(
        idToken: String,
        name: String,
        clinicSlug: String? = null,
        turnstileToken: String? = null
    ) {
        viewModelScope.launch {
            _uiState.value = RegisterUiState(isLoading = true)
            val fcmToken = try { FirebaseMessaging.getInstance().token.await() } catch (e: Exception) { null }
            when (
                val result = authRepository.registerWithGoogle(
                    idToken, name, null, fcmToken, clinicSlug, turnstileToken
                )
            ) {
                // MULTI-CLINIC DISCOVERY: akun Google tanpa klinik langsung valid.
                // Nomor WhatsApp tetap diminta sekali bila Google tidak membawa
                // nomor — lihat [RegisterScreen] → `onNavigateToPhoneSetup`.
                is Result.Success -> _uiState.value = RegisterUiState(
                    isSuccess = true,
                    needsPhone = result.data.user.phone.isNullOrBlank()
                )
                is Result.Error  -> _uiState.value = RegisterUiState(error = result.message)
                else             -> Unit
            }
        }
    }

    fun clearError() {
        _uiState.value = _uiState.value.copy(error = null)
    }

    /**
     * Dipanggil layar SETELAH pindah ke layar OTP. Tanpa ini, kembali dari
     * layar OTP ke form daftar akan langsung melempar user ke layar OTP lagi
     * (efek navigasi ikut jalan ulang saat form masuk komposisi kembali).
     */
    fun consumeOtpSent() {
        if (_uiState.value.otpSentEmail != null) {
            _uiState.value = _uiState.value.copy(otpSentEmail = null)
        }
    }

    fun setError(message: String) {
        _uiState.value = RegisterUiState(isLoading = false, error = message)
    }
}
