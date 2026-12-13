package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.util.SecurityInputs
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * Kebijakan sandi di aplikasi harus sama dengan server:
 * minimal 8 karakter, ada huruf besar, huruf kecil, angka, dan bukan kata
 * sandi umum. Urutan kunci dipakai PasswordStrengthMeter untuk checklist.
 */
class PasswordRulesTest {

    @Test
    fun `lima syarat tampil dengan urutan yang sama seperti web`() {
        val keys = SecurityInputs.passwordRules("HarimauTerbang7").map { it.key }

        assertEquals(listOf("length", "upper", "lower", "digit", "common"), keys)
    }

    @Test
    fun `sandi yang memenuhi semua syarat lolos`() {
        assertNull(SecurityInputs.passwordError("HarimauTerbang7"))
        assertTrue(SecurityInputs.isPasswordStrong("HarimauTerbang7"))
    }

    @Test
    fun `setiap syarat yang gagal punya pesan sendiri`() {
        val cases = mapOf(
            "Pendek1" to "minimal",
            "tanpabesar1" to "huruf besar",
            "TANPAKECIL1" to "huruf kecil",
            "TanpaAngka" to "angka",
            "Password123" to "umum"
        )

        cases.forEach { (password, expected) ->
            val message = SecurityInputs.passwordError(password)
            assertNotNull("Sandi '$password' seharusnya ditolak.", message)
            assertTrue(
                "Pesan untuk '$password' tidak sesuai: $message",
                message!!.contains(expected, ignoreCase = true)
            )
        }
    }

    @Test
    fun `indikator kekuatan naik seiring syarat terpenuhi`() {
        assertEquals(0f, SecurityInputs.passwordStrength(""), 0.001f)
        assertTrue(
            SecurityInputs.passwordStrength("harimau") < SecurityInputs.passwordStrength("HarimauTerbang7")
        )
    }
}
