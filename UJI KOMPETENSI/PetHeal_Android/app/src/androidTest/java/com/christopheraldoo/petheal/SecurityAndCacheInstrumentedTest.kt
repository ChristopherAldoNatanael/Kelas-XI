package com.christopheraldoo.petheal

import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import com.christopheraldoo.petheal.data.local.OfflineFileStore
import com.christopheraldoo.petheal.data.local.TokenCipher
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import java.io.File

/**
 * Test INSTRUMENTASI (dijalankan di perangkat/emulator, bukan JVM).
 *
 * Yang diuji hanya hal yang memang butuh Android sungguhan:
 * 1. TokenCipher — memakai Android Keystore, tidak tersedia di JVM.
 * 2. OfflineFileStore — menulis ke folder `filesDir` aplikasi.
 *
 * Cara menjalankan:
 *   .\gradlew connectedDebugAndroidTest
 *
 * Di CI, test ini tidak dijalankan otomatis (emulator menambah ±15 menit).
 * Lihat docs/CI_CD.md bagian 5.
 */
@RunWith(AndroidJUnit4::class)
class SecurityAndCacheInstrumentedTest {

    // ---------------------------------------------------------------- token

    @Test
    fun token_dienkripsi_dan_didekripsi_kembali_sama() {
        val original = "token-sesi-yang-sangat-rahasia-1234567890"

        val encrypted = TokenCipher.encrypt(original)

        assertNotNull(encrypted)
        assertTrue("Hasil enkripsi harus bertanda enc1:", encrypted!!.startsWith("enc1:"))
        assertNotEquals("Token tidak boleh tersimpan apa adanya", original, encrypted)
        assertEquals(original, TokenCipher.decrypt(encrypted))
    }

    @Test
    fun dua_enkripsi_menghasilkan_teks_berbeda_karena_iv_acak() {
        val original = "token-sama"

        val first = TokenCipher.encrypt(original)
        val second = TokenCipher.encrypt(original)

        assertNotEquals("IV harus acak per enkripsi", first, second)
    }

    @Test
    fun nilai_lama_tanpa_awalan_dibaca_apa_adanya() {
        // Pengguna yang sudah login sebelum fitur ini tidak boleh ter-logout.
        assertEquals("token-lama", TokenCipher.decrypt("token-lama"))
    }

    @Test
    fun payload_yang_dirusak_ditolak() {
        val encrypted = TokenCipher.encrypt("token-asli")!!

        // Ubah satu karakter body supaya tag GCM tidak cocok.
        val tampered = encrypted.dropLast(4) + "AAAA"

        assertNull(TokenCipher.decrypt(tampered))
    }

    @Test
    fun teks_kosong_tidak_dienkripsi() {
        assertNull(TokenCipher.encrypt(null))
        assertEquals("", TokenCipher.encrypt(""))
    }

    // ---------------------------------------------------------------- cache

    @Test
    fun cache_offline_menulis_dan_membaca_di_files_dir() {
        val context = InstrumentationRegistry.getInstrumentation().targetContext
        val dir = File(context.filesDir, "offline-cache-test")
        dir.deleteRecursively()

        val store = OfflineFileStore(dir)
        store.put("pets", """[{"id":1,"name":"Bulu"}]""")

        val entry = store.read("pets")

        assertNotNull(entry)
        assertEquals("""[{"id":1,"name":"Bulu"}]""", entry!!.first)
        assertTrue(entry.second > 0L)
        assertTrue("Berkas harus benar-benar ada di disk", File(dir, "pets.json").isFile)

        store.forget("pets")
        assertNull(store.read("pets"))

        dir.deleteRecursively()
    }

    @Test
    fun cache_offline_tidak_membocorkan_folder_lain() {
        val context = InstrumentationRegistry.getInstrumentation().targetContext
        val dir = File(context.filesDir, "offline-cache-test")
        dir.deleteRecursively()

        val store = OfflineFileStore(dir)
        store.put("../../evil", "[]")

        val files = dir.listFiles() ?: emptyArray()
        assertEquals(1, files.size)
        assertFalse(files[0].name.contains(".."))

        dir.deleteRecursively()
    }
}
