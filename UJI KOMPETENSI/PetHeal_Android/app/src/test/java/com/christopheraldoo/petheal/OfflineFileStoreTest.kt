package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.data.local.OfflineFileStore
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder

/**
 * Cache offline menyimpan snapshot JSON terakhir per layar.
 *
 * Yang dijaga:
 * - data bisa dibaca kembali persis seperti saat disimpan,
 * - waktu simpan ikut tercatat (untuk label "terakhir diperbarui"),
 * - berkas rusak tidak membuat aplikasi crash (dianggap tidak ada),
 * - kunci aneh tidak bisa keluar dari folder cache.
 */
class OfflineFileStoreTest {

    @get:Rule
    val temporaryFolder = TemporaryFolder()

    @Test
    fun `data yang disimpan dapat dibaca kembali`() {
        val store = OfflineFileStore(temporaryFolder.root)
        val json = """[{"id":1,"name":"Bulu"}]"""

        store.put("pets", json)

        val entry = store.read("pets")
        assertNotNull(entry)
        assertEquals(json, entry!!.first)
    }

    @Test
    fun `waktu simpan tercatat oleh clock`() {
        var now = 1_700_000_000_000L
        val store = OfflineFileStore(temporaryFolder.root) { now }

        store.put("pets", "[]")
        assertEquals(now, store.read("pets")!!.second)

        now += 60_000
        store.put("pets", "[]")
        assertEquals(now, store.read("pets")!!.second)
    }

    @Test
    fun `berkas rusak dianggap kosong`() {
        val store = OfflineFileStore(temporaryFolder.root)
        store.put("pets", "[]")

        // Rusak total (bukan JSON).
        java.io.File(temporaryFolder.root, "pets.json").writeText("bukan json")

        assertNull(store.read("pets"))
    }

    @Test
    fun `forget menghapus satu kunci saja`() {
        val store = OfflineFileStore(temporaryFolder.root)

        store.put("pets", "[]")
        store.put("bookings", "[]")

        store.forget("pets")

        assertNull(store.read("pets"))
        assertNotNull(store.read("bookings"))
    }

    @Test
    fun `kunci aneh tidak keluar dari folder cache`() {
        val store = OfflineFileStore(temporaryFolder.root)

        store.put("../../rahasia", "[]")

        val files = temporaryFolder.root.listFiles() ?: emptyArray()
        assertEquals(1, files.size)
        assertTrue(files[0].name.endsWith(".json"))
        assertTrue(temporaryFolder.root.parentFile!!.listFiles()!!.none { it.name == "rahasia.json" })
    }
}
