package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.data.local.PhotoVersionStore
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/**
 * Cache-buster foto (KNOWN_ISSUES #4).
 *
 * Yang dijaga: setelah foto diganti, URL gambar berubah sehingga Coil tidak
 * menampilkan gambar lama, tetapi URL lain tidak ikut berubah (cache tetap
 * efisien).
 */
class PhotoVersionStoreTest {

    @Test
    fun normalizeTreatsRelativePathAndFullUrlAsSameKey() {
        assertEquals(
            PhotoVersionStore.normalize("pets/milo.jpg"),
            PhotoVersionStore.normalize(
                "https://contoh.test/storage/pets/milo.jpg?x=1#frag"
            )
        )
    }

    @Test
    fun normalizeIgnoresQuerySoNewVersionKeepsSameIdentity() {
        assertEquals(
            "pets/milo.jpg",
            PhotoVersionStore.normalize("pets/milo.jpg?v=123")
        )
    }

    @Test
    fun normalizeRejectsBlank() {
        assertNull(PhotoVersionStore.normalize(null))
        assertNull(PhotoVersionStore.normalize("   "))
    }

    @Test
    fun appendVersionAddsQueryParameter() {
        assertEquals(
            "https://contoh.test/storage/pets/milo.jpg?v=99",
            PhotoVersionStore.appendVersion(
                "https://contoh.test/storage/pets/milo.jpg",
                "99"
            )
        )
    }

    @Test
    fun appendVersionKeepsExistingQuery() {
        assertEquals(
            "https://contoh.test/a.jpg?w=200&v=99",
            PhotoVersionStore.appendVersion("https://contoh.test/a.jpg?w=200", "99")
        )
    }

    @Test
    fun appendVersionIsIdempotent() {
        val once = PhotoVersionStore.appendVersion("https://contoh.test/a.jpg", "99")
        assertEquals(once, PhotoVersionStore.appendVersion(once, "99"))
    }

    @Test
    fun appendVersionWithoutVersionReturnsUrlUnchanged() {
        assertEquals(
            "https://contoh.test/a.jpg",
            PhotoVersionStore.appendVersion("https://contoh.test/a.jpg", null)
        )
        assertNull(PhotoVersionStore.appendVersion(null, "99"))
    }
}
