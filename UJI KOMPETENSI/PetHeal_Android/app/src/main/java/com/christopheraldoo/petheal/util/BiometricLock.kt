package com.christopheraldoo.petheal.util

import android.content.Context
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricPrompt
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity

/**
 * Kunci rekam medis memakai biometrik perangkat atau PIN/pola/password.
 *
 * Tidak ada kunci buatan aplikasi dan tidak ada data biometrik yang disimpan.
 * Perangkat yang tidak punya biometrik tetap bisa memakai kredensial layar
 * kunci; bila keduanya tidak tersedia, saklar di Pengaturan dinonaktifkan.
 */
object BiometricLock {
    private const val ALLOWED =
        BiometricManager.Authenticators.BIOMETRIC_WEAK or
            BiometricManager.Authenticators.DEVICE_CREDENTIAL

    fun canAuthenticate(context: Context): Boolean {
        return BiometricManager.from(context).canAuthenticate(ALLOWED) ==
            BiometricManager.BIOMETRIC_SUCCESS
    }

    fun prompt(
        activity: FragmentActivity?,
        onSuccess: () -> Unit,
        onFailed: () -> Unit
    ) {
        if (activity == null) {
            onFailed()
            return
        }

        val prompt = BiometricPrompt(
            activity,
            ContextCompat.getMainExecutor(activity),
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                    onSuccess()
                }

                override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                    onFailed()
                }

                override fun onAuthenticationFailed() {
                    // Kesalahan sidik jari tunggal: prompt tetap terbuka agar
                    // pengguna bisa mencoba lagi tanpa kehilangan layar.
                }
            }
        )

        val info = BiometricPrompt.PromptInfo.Builder()
            .setTitle("Buka rekam medis")
            .setSubtitle("Gunakan sidik jari atau PIN perangkat")
            .setAllowedAuthenticators(ALLOWED)
            .build()

        prompt.authenticate(info)
    }
}
