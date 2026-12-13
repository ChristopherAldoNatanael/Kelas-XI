package com.christopheraldoo.petheal

import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import com.christopheraldoo.petheal.data.local.AccountDataJanitor
import com.christopheraldoo.petheal.data.local.OfflineCache
import com.christopheraldoo.petheal.data.local.PreferencesManager
import kotlinx.coroutines.runBlocking
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import org.junit.runner.RunWith
import java.io.File

/**
 * Verifikasi INSTRUMENTASI untuk audit SEC-02.
 *
 * Membuktikan bahwa jejak data akun di disk (cache HTTP API, cache gambar,
 * berkas ekspor sementara) benar-benar terhapus oleh
 * [AccountDataJanitor.clearDiskCaches] — mekanisme yang kini dipakai baik oleh
 * tombol Keluar maupun oleh jalur sesi kedaluwarsa (401).
 *
 * Sengaja memakai `clearDiskCaches` (bukan `clearAccountScopedData`) supaya
 * pengujian tidak menghapus sesi pengguna yang sedang login di perangkat uji.
 */
@RunWith(AndroidJUnit4::class)
class AccountDataJanitorTest {

    private lateinit var context: android.content.Context
    private lateinit var janitor: AccountDataJanitor

    @Before
    fun setUp() {
        context = InstrumentationRegistry.getInstrumentation().targetContext
        janitor = AccountDataJanitor(context, PreferencesManager(context), OfflineCache(context))
    }

    @Test
    fun cacheHttpGambarDanBerkasSementaraTerhapus() = runBlocking {
        val httpCache = File(context.cacheDir, "http_responses").apply { mkdirs() }
        File(httpCache, "respons.json").writeText("{\"pet\":\"akun-lama\"}")

        val imageCache = File(context.cacheDir, "coil_image_cache").apply { mkdirs() }
        File(imageCache, "foto.jpg").writeText("biner")

        val tempPhoto = File(context.cacheDir, "compressed_123.jpg").apply { writeText("foto") }
        val receiptDir = File(context.cacheDir, "receipts").apply { mkdirs() }
        File(receiptDir, "bukti.png").writeText("png")

        assertTrue(httpCache.exists())
        assertTrue(imageCache.exists())
        assertTrue(tempPhoto.exists())

        janitor.clearDiskCaches()

        assertFalse("cache HTTP API harus hilang", httpCache.exists())
        assertFalse("cache gambar harus hilang", imageCache.exists())
        assertFalse("foto sementara harus hilang", tempPhoto.exists())
        assertFalse("folder bukti pembayaran harus hilang", receiptDir.exists())
    }

    @Test
    fun pembersihanIdempotenSaatTidakAdaBerkas() = runBlocking {
        // Tidak boleh melempar exception bila direktori belum pernah dibuat.
        janitor.clearDiskCaches()
        janitor.clearDiskCaches()
    }
}
