package com.christopheraldoo.petheal

import android.content.Context
import android.net.Uri
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import com.christopheraldoo.petheal.data.local.ExportLedger
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import org.junit.runner.RunWith

/**
 * Daftar dokumen ekspor (KNOWN_ISSUES #6).
 *
 * Membuktikan: catatan bertahan, tidak ada duplikat, dan `clear()` (dipanggil
 * saat logout) membuat akun berikutnya tidak melihat daftar dokumen akun
 * sebelumnya. Berkas fisik TIDAK dihapus di sini — itu keputusan pengguna.
 */
@RunWith(AndroidJUnit4::class)
class ExportLedgerInstrumentedTest {

    private val context: Context = InstrumentationRegistry.getInstrumentation().targetContext

    @Before
    fun clean() = ExportLedger.clear(context)

    @After
    fun cleanUp() = ExportLedger.clear(context)

    @Test
    fun recordsArePersistedAndNewestFirst() {
        val first = Uri.parse("content://media/external/images/media/1")
        val second = Uri.parse("content://media/external/downloads/2")

        ExportLedger.record(context, first, "Bukti-Pembayaran-1.png", "image")
        ExportLedger.record(context, second, "Bukti-Pembayaran-2.pdf", "pdf")

        val entries = ExportLedger.all(context)
        assertEquals(2, entries.size)
        assertEquals(second.toString(), entries.first().uri)
        assertEquals("pdf", entries.first().kind)
    }

    @Test
    fun recordingSameUriTwiceDoesNotDuplicate() {
        val uri = Uri.parse("content://media/external/images/media/9")

        ExportLedger.record(context, uri, "file.png", "image")
        ExportLedger.record(context, uri, "file.png", "image")

        assertEquals(1, ExportLedger.all(context).size)
    }

    @Test
    fun nullUriIsIgnored() {
        ExportLedger.record(context, null, "tidak-tersimpan.png", "image")
        assertTrue(ExportLedger.all(context).isEmpty())
    }

    @Test
    fun clearingOnLogoutRemovesMetadataButKeepsFlowSafe() {
        ExportLedger.record(
            context,
            Uri.parse("content://media/external/downloads/3"),
            "salinan-rekam-medis.pdf",
            "pdf"
        )
        assertTrue(ExportLedger.all(context).isNotEmpty())

        // Dipanggil AccountDataJanitor saat logout.
        ExportLedger.clear(context)

        assertTrue("akun berikutnya tidak boleh melihat daftar dokumen lama", ExportLedger.all(context).isEmpty())
    }

    @Test
    fun brokenLedgerDoesNotCrashTheApp() {
        context.getSharedPreferences("petheal_export_ledger", Context.MODE_PRIVATE)
            .edit()
            .putString("entries", "{bukan json array")
            .commit()

        // Preferensi rusak (mis. versi lama) harus dianggap kosong, bukan crash.
        assertTrue(ExportLedger.all(context).isEmpty())
    }
}
