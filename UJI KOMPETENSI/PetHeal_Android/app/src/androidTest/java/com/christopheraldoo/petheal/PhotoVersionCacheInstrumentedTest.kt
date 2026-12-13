package com.christopheraldoo.petheal

import android.content.Context
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import com.christopheraldoo.petheal.data.local.PhotoVersionStore
import org.junit.After
import org.junit.Before
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith

/**
 * Cache-buster foto pada penyimpanan nyata (KNOWN_ISSUES #4).
 *
 * Membuktikan versi yang dicatat SETELAH unggah bertahan di SharedPreferences,
 * sehingga gambar lama tidak muncul lagi setelah aplikasi ditutup — dan bahwa
 * `buildPhotoUrl` menghasilkan URL berbeda untuk foto yang baru diganti.
 */
@RunWith(AndroidJUnit4::class)
class PhotoVersionCacheInstrumentedTest {

    private val context: Context = InstrumentationRegistry.getInstrumentation().targetContext
    private val path = "pets/uji-cache.jpg"

    @Before
    fun install() = PhotoVersionStore.init(context)

    @After
    fun clean() = PhotoVersionStore.clear()

    @Test
    fun versionSurvivesProcessRestartBecauseItIsPersisted() {
        assertNull(PhotoVersionStore.versionFor(path))

        PhotoVersionStore.bump(path, nowMillis = 1_700_000_000_000)

        assertEquals("1700000000000", PhotoVersionStore.versionFor(path))

        // Baca langsung dari SharedPreferences: bukti nilainya tidak hanya di memori.
        val prefs = context.getSharedPreferences("petheal_photo_versions", Context.MODE_PRIVATE)
        assertEquals("1700000000000", prefs.getString(path, null))
    }

    @Test
    fun newVersionChangesUrlSoCoilRefetches() {
        val base = "https://contoh.test/storage/$path"
        assertEquals(base, PhotoVersionStore.appendVersion(base, PhotoVersionStore.versionFor(path)))

        PhotoVersionStore.bump(path, nowMillis = 42)
        val withVersion = PhotoVersionStore.appendVersion(base, PhotoVersionStore.versionFor(path))

        assertEquals("$base?v=42", withVersion)
        assertTrue(withVersion != base)
    }

    @Test
    fun fullUrlAndRelativePathShareOneVersion() {
        PhotoVersionStore.bump("https://contoh.test/storage/$path", nowMillis = 7)

        assertNotNull(PhotoVersionStore.versionFor(path))
        assertEquals("7", PhotoVersionStore.versionFor(path))
    }

    @Test
    fun clearRemovesVersionsOnLogout() {
        PhotoVersionStore.bump(path, nowMillis = 9)
        PhotoVersionStore.clear()

        assertNull(PhotoVersionStore.versionFor(path))
        val prefs = context.getSharedPreferences("petheal_photo_versions", Context.MODE_PRIVATE)
        assertTrue(prefs.all.isEmpty())
    }
}
