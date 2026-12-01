package com.christopheraldoo.petheal.data.local

import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import android.util.Log
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/**
 * Enkripsi token sesi di perangkat (audit B1).
 *
 * Sebelumnya token disimpan apa adanya di DataStore dan SharedPreferences.
 * Pada perangkat root atau lewat adb, token 30 hari itu bisa disalin dan
 * dipakai dari komputer lain.
 *
 * Solusi: kunci AES dibuat di Android Keystore (tidak pernah keluar dari
 * perangkat) dan token dienkripsi dengan AES/GCM. Tidak ada dependency baru.
 *
 * Kompatibilitas: nilai lama tanpa awalan `enc1:` dibaca apa adanya, jadi
 * pengguna yang sudah login tidak ter-logout setelah pembaruan ini.
 */
object TokenCipher {

    private const val TAG = "TokenCipher"
    private const val KEYSTORE = "AndroidKeyStore"
    private const val ALIAS = "petheal.session.v1"
    private const val PREFIX = "enc1:"
    private const val TRANSFORMATION = "AES/GCM/NoPadding"
    private const val IV_BYTES = 12
    private const val TAG_BITS = 128

    fun encrypt(value: String?): String? {
        if (value.isNullOrEmpty()) return value

        return try {
            val cipher = Cipher.getInstance(TRANSFORMATION)
            cipher.init(Cipher.ENCRYPT_MODE, secretKey())

            val payload = cipher.iv + cipher.doFinal(value.toByteArray(Charsets.UTF_8))
            PREFIX + Base64.encodeToString(payload, Base64.NO_WRAP)
        } catch (e: Exception) {
            // Jangan pernah membuat aplikasi gagal karena keystore bermasalah
            // (mis. perangkat tanpa secure lock). Simpan apa adanya dan catat.
            Log.w(TAG, "Enkripsi token gagal: ${e.javaClass.simpleName}")
            value
        }
    }

    fun decrypt(value: String?): String? {
        if (value.isNullOrEmpty() || !value.startsWith(PREFIX)) return value

        return try {
            val payload = Base64.decode(value.removePrefix(PREFIX), Base64.NO_WRAP)

            if (payload.size <= IV_BYTES) return null

            val iv = payload.copyOfRange(0, IV_BYTES)
            val body = payload.copyOfRange(IV_BYTES, payload.size)

            val cipher = Cipher.getInstance(TRANSFORMATION)
            cipher.init(Cipher.DECRYPT_MODE, secretKey(), GCMParameterSpec(TAG_BITS, iv))

            String(cipher.doFinal(body), Charsets.UTF_8)
        } catch (e: Exception) {
            // Kunci bisa hilang setelah reset keamanan perangkat. Perlakukan
            // sebagai sesi tidak valid supaya pengguna diminta login ulang.
            Log.w(TAG, "Dekripsi token gagal: ${e.javaClass.simpleName}")
            null
        }
    }

    private fun secretKey(): SecretKey {
        val keyStore = KeyStore.getInstance(KEYSTORE).apply { load(null) }

        (keyStore.getEntry(ALIAS, null) as? KeyStore.SecretKeyEntry)?.secretKey?.let { return it }

        val generator = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, KEYSTORE)
        generator.init(
            KeyGenParameterSpec.Builder(
                ALIAS,
                KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT
            )
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .setRandomizedEncryptionRequired(true)
                .build()
        )

        return generator.generateKey()
    }
}
