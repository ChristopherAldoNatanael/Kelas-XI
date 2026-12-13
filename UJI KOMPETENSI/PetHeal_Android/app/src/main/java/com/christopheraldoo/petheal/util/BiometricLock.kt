package com.christopheraldoo.petheal.util

import android.content.Context
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricPrompt
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity
import androidx.lifecycle.Lifecycle
import java.util.concurrent.atomic.AtomicBoolean

/**
 * Kunci rekam medis memakai biometrik perangkat atau PIN/pola/password.
 *
 * Tidak ada kunci buatan aplikasi dan tidak ada data biometrik yang disimpan.
 * Perangkat tanpa sidik jari tetap bisa memakai kredensial layar kunci; bila
 * keduanya tidak tersedia, saklar di Pengaturan dinonaktifkan dan gerbang
 * menampilkan panduan (bukan melewati kunci).
 *
 * Perbaikan yang dibawa versi ini (laporan "kunci sidik jari tidak berfungsi"):
 * 1. `authenticate()` dibungkus try/catch — sebagian perangkat melempar
 *    `IllegalArgumentException`/`IllegalStateException` saat fragment transaksi
 *    belum siap. Dulu exception ini mematikan alur tanpa pesan.
 * 2. Prompt ditolak bila Activity belum RESUMED (penyebab paling umum dialog
 *    tidak muncul ketika layar baru dibuka).
 * 3. Hanya satu prompt aktif pada satu waktu, sehingga prompt otomatis dan
 *    tombol manual tidak saling menumpuk.
 * 4. Setiap kode kesalahan dipetakan menjadi pesan yang bisa ditindaklanjuti
 *    pengguna, dan pembatalan pengguna TIDAK pernah membuka kunci.
 */
object BiometricLock {

    /** Biometrik lemah (cukup untuk sekadar membuka layar) + kredensial layar kunci. */
    private const val ALLOWED =
        BiometricManager.Authenticators.BIOMETRIC_WEAK or
            BiometricManager.Authenticators.DEVICE_CREDENTIAL

    /** Biometrik saja — jalur cadangan bila kredensial perangkat ditolak OEM. */
    private const val BIOMETRIC_ONLY = BiometricManager.Authenticators.BIOMETRIC_WEAK

    private val promptActive = AtomicBoolean(false)

    enum class Availability {
        Available,
        NoHardware,
        NotEnrolled,
        HardwareUnavailable,
        SecurityUpdateRequired,
        Unsupported,
        Unknown
    }

    fun availability(context: Context): Availability =
        when (BiometricManager.from(context).canAuthenticate(ALLOWED)) {
            BiometricManager.BIOMETRIC_SUCCESS -> Availability.Available
            BiometricManager.BIOMETRIC_ERROR_NO_HARDWARE -> Availability.NoHardware
            BiometricManager.BIOMETRIC_ERROR_NONE_ENROLLED -> Availability.NotEnrolled
            BiometricManager.BIOMETRIC_ERROR_HW_UNAVAILABLE -> Availability.HardwareUnavailable
            BiometricManager.BIOMETRIC_ERROR_SECURITY_UPDATE_REQUIRED -> Availability.SecurityUpdateRequired
            BiometricManager.BIOMETRIC_ERROR_UNSUPPORTED -> Availability.Unsupported
            else -> Availability.Unknown
        }

    fun canAuthenticate(context: Context): Boolean = availability(context) == Availability.Available

    /** Pesan bantuan untuk perangkat yang tidak bisa diverifikasi. */
    fun availabilityMessage(availability: Availability): String = when (availability) {
        Availability.Available -> ""
        Availability.NoHardware ->
            "Perangkat ini tidak punya sensor sidik jari. Atur PIN, pola, atau kata sandi layar kunci untuk membuka rekam medis."
        Availability.NotEnrolled ->
            "Belum ada sidik jari yang terdaftar di perangkat ini. Daftarkan sidik jari, atau atur PIN/pola layar kunci, lalu coba lagi."
        Availability.HardwareUnavailable ->
            "Sensor sidik jari sedang tidak tersedia (mis. terlalu banyak percobaan gagal). Gunakan PIN layar kunci atau coba lagi nanti."
        Availability.SecurityUpdateRequired ->
            "Pembaruan keamanan perangkat diperlukan sebelum sidik jari bisa dipakai."
        Availability.Unsupported ->
            "Perangkat ini tidak mendukung verifikasi sidik jari untuk aplikasi. Gunakan PIN/pola layar kunci."
        Availability.Unknown ->
            "Verifikasi sidik jari tidak dapat dimulai. Pastikan kunci layar perangkat sudah diatur."
    }

    /**
     * @return true bila prompt benar-benar ditampilkan.
     */
    fun prompt(
        activity: FragmentActivity?,
        onSuccess: () -> Unit,
        onError: (String) -> Unit,
        onCancel: () -> Unit = {},
        onAttemptFailed: () -> Unit = {}
    ): Boolean {
        if (activity == null) {
            onError("Layar belum siap. Coba lagi sebentar.")
            return false
        }

        // FragmentActivity yang belum RESUMED tidak bisa menampilkan dialog
        // (FragmentManager belum menerima transaksi). Ini penyebab dialog
        // "hilang" tanpa pesan pada percobaan sebelumnya.
        if (!activity.lifecycle.currentState.isAtLeast(Lifecycle.State.RESUMED)) {
            onError("Layar belum siap dibuka. Coba lagi.")
            return false
        }

        if (!promptActive.compareAndSet(false, true)) {
            // Prompt lain masih terbuka: jangan menumpuk dialog kedua.
            return false
        }

        val callback = object : BiometricPrompt.AuthenticationCallback() {
            override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                promptActive.set(false)
                onSuccess()
            }

            override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                promptActive.set(false)

                when (errorCode) {
                    BiometricPrompt.ERROR_CANCELED,
                    BiometricPrompt.ERROR_NEGATIVE_BUTTON,
                    BiometricPrompt.ERROR_USER_CANCELED -> onCancel()

                    else -> onError(messageFor(errorCode))
                }
            }

            override fun onAuthenticationFailed() {
                // Satu sidik jari tidak dikenali: prompt TETAP terbuka agar
                // pengguna bisa mencoba lagi; layar tetap terkunci.
                onAttemptFailed()
            }
        }

        val executor = ContextCompat.getMainExecutor(activity)

        return try {
            val prompt = BiometricPrompt(activity, executor, callback)
            prompt.authenticate(buildPromptInfo(ALLOWED))
            true
        } catch (illegalArgument: IllegalArgumentException) {
            // Kombinasi autentikator tidak didukung OEM tertentu: coba jalur
            // biometrik saja sebelum menyatakan gagal.
            try {
                val prompt = BiometricPrompt(activity, executor, callback)
                prompt.authenticate(buildPromptInfo(BIOMETRIC_ONLY))
                true
            } catch (fallbackError: Throwable) {
                promptActive.set(false)
                onError(messageForFallback(fallbackError))
                false
            }
        } catch (error: Throwable) {
            promptActive.set(false)
            onError(messageForFallback(error))
            false
        }
    }

    private fun buildPromptInfo(authenticators: Int): BiometricPrompt.PromptInfo =
        BiometricPrompt.PromptInfo.Builder()
            .setTitle("Buka rekam medis")
            .setSubtitle("Gunakan sidik jari atau PIN perangkat")
            .setAllowedAuthenticators(authenticators)
            .build()

    private fun messageFor(errorCode: Int): String = when (errorCode) {
        BiometricPrompt.ERROR_LOCKOUT ->
            "Terlalu banyak percobaan. Tunggu 30 detik, lalu gunakan sidik jari atau PIN perangkat."
        BiometricPrompt.ERROR_LOCKOUT_PERMANENT ->
            "Sidik jari dikunci karena terlalu banyak percobaan. Buka kunci perangkat dengan PIN/pola, lalu coba lagi."
        BiometricPrompt.ERROR_NO_BIOMETRICS ->
            "Belum ada sidik jari terdaftar. Daftarkan sidik jari atau gunakan PIN layar kunci."
        BiometricPrompt.ERROR_HW_NOT_PRESENT ->
            "Perangkat ini tidak memiliki sensor sidik jari. Gunakan PIN/pola layar kunci."
        BiometricPrompt.ERROR_HW_UNAVAILABLE ->
            "Sensor sidik jari sedang tidak tersedia. Coba lagi nanti atau gunakan PIN layar kunci."
        BiometricPrompt.ERROR_UNABLE_TO_PROCESS ->
            "Sensor tidak dapat membaca sidik jari. Bersihkan sensor lalu coba lagi."
        BiometricPrompt.ERROR_TIMEOUT ->
            "Waktu verifikasi habis. Tekan tombol buka untuk mencoba lagi."
        BiometricPrompt.ERROR_NO_SPACE ->
            "Penyimpanan perangkat penuh sehingga verifikasi tidak bisa dijalankan."
        BiometricPrompt.ERROR_SECURITY_UPDATE_REQUIRED ->
            "Pembaruan keamanan perangkat diperlukan sebelum sidik jari bisa dipakai."
        else ->
            "Verifikasi tidak berhasil (kode $errorCode). Coba lagi atau gunakan PIN layar kunci."
    }

    private fun messageForFallback(error: Throwable): String =
        if (error is IllegalStateException) {
            "Layar belum siap menampilkan verifikasi. Coba lagi."
        } else {
            "Verifikasi sidik jari tidak dapat dimulai. Coba lagi atau gunakan PIN layar kunci."
        }
}
