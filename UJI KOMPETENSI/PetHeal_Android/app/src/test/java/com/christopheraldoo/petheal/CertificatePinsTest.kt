package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.data.remote.CertificatePins
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * Konfigurasi certificate pinning.
 *
 * Yang dijaga: salah konfigurasi tidak boleh menghasilkan pinner "setengah
 * jadi" (host kosong dengan pin, atau pin tanpa awalan sha256/) yang membuat
 * aplikasi gagal terhubung ke SEMUA server tanpa penjelasan.
 */
class CertificatePinsTest {

    private val pinA = "sha256/AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA="
    private val pinB = "sha256/BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB="

    @Test
    fun emptyConfigurationDisablesPinning() {
        assertNull(CertificatePins.buildPinner("api.contoh.id", ""))
        assertNull(CertificatePins.buildPinner("api.contoh.id", null))
        assertTrue(CertificatePins.parse(null).isEmpty())
        assertTrue(CertificatePins.parse("   ").isEmpty())
    }

    @Test
    fun pinsAreParsedFromCommaAndNewlineLists() {
        val raw = "$pinA,\n $pinB ;"
        assertEquals(listOf(pinA, pinB), CertificatePins.parse(raw))
    }

    @Test
    fun entriesWithoutSha256PrefixAreIgnored() {
        val raw = "AAA=,$pinA,sha256/"
        assertEquals(listOf(pinA), CertificatePins.parse(raw))
    }

    @Test
    fun duplicatePinsAreCollapsed() {
        assertEquals(listOf(pinA), CertificatePins.parse("$pinA,$pinA"))
    }

    @Test
    fun hostIsRequiredForPinningToActivate() {
        assertNull("host kosong = jangan pin", CertificatePins.buildPinner(null, pinA))
        assertNull(CertificatePins.buildPinner("", pinA))
        assertNull(CertificatePins.buildPinner("   ", pinA))
    }

    @Test
    fun validHostAndPinsProducePinner() {
        val pinner = CertificatePins.buildPinner("  API.Contoh.ID ", "$pinA,$pinB")
        assertNotNull(pinner)

        // Perilaku nyata: host terdaftar tidak punya sertifikat yang cocok di
        // daftar kosong → OkHttp menolak koneksi. Host lain tidak dipin.
        val pinned = runCatching {
            pinner!!.check("api.contoh.id", emptyList())
        }.exceptionOrNull()
        assertTrue(
            "host terdaftar harus diperiksa pinnya",
            pinned is javax.net.ssl.SSLPeerUnverifiedException
        )

        val otherHostAllowed = runCatching {
            pinner!!.check("cdn.contoh.id", emptyList())
        }.exceptionOrNull()
        assertNull("host yang tidak dipin tidak boleh diblokir", otherHostAllowed)
    }

    @Test
    fun invalidPinNeverReachesOkHttpBuilder() {
        // OkHttp melempar IllegalArgumentException untuk pin yang tidak valid,
        // dan exception saat start akan membuat aplikasi crash di semua build.
        assertNull(CertificatePins.buildPinner("api.contoh.id", "bukan-pin"))
    }
}
