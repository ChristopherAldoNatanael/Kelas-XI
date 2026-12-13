package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.data.model.SecurityEventDto
import com.christopheraldoo.petheal.util.formatRelativeTime
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.LocalDateTime
import java.time.ZoneOffset

/**
 * Format waktu relatif & klasifikasi keparahan aktivitas keamanan.
 *
 * Nilai ini tampil langsung ke pengguna ("2 jam lalu"), jadi salah hitung
 * membuat aktivitas keamanan terlihat lebih lama/lebih baru dari seharusnya.
 */
class DeviceSecurityFormattingTest {

    private val now = LocalDateTime.of(2026, 12, 8, 12, 0)

    /** Waktu di zona perangkat (bukan UTC) supaya selisih jam tidak menggeser.
     *  `formatRelativeTime` mengonversi ISO ke zona sistem sebelum menghitung. */
    private fun isoAt(minutesAgo: Long): String =
        now.minusMinutes(minutesAgo)
            .atZone(java.time.ZoneId.systemDefault())
            .toOffsetDateTime()
            .toString()

    @Test
    fun `kurang dari satu menit disebut baru saja`() {
        assertEquals("baru saja", formatRelativeTime(isoAt(0), now))
    }

    @Test
    fun `menit jam dan hari memakai satuan yang benar`() {
        assertEquals("5 menit lalu", formatRelativeTime(isoAt(5), now))
        assertEquals("2 jam lalu", formatRelativeTime(isoAt(2 * 60), now))
        assertEquals("3 hari lalu", formatRelativeTime(isoAt(3 * 24 * 60), now))
    }

    @Test
    fun `lebih dari seminggu memakai tanggal`() {
        val result = formatRelativeTime(isoAt(10L * 24 * 60), now)

        assertTrue("Harus berisi tahun: $result", result.contains("2026"))
    }

    @Test
    fun `nilai kosong atau rusak tidak melempar exception`() {
        assertEquals("-", formatRelativeTime(null, now))
        assertEquals("-", formatRelativeTime("", now))
        assertEquals("-", formatRelativeTime("bukan-tanggal", now))
    }

    @Test
    fun `peringatan dan kritis dianggap perlu perhatian`() {
        assertTrue(event("warning").isWarning)
        assertTrue(event("critical").isWarning)
        assertFalse(event("info").isWarning)
    }

    private fun event(severity: String) = SecurityEventDto(
        id = 1,
        type = "test",
        severity = severity,
        title = "Uji",
        createdAt = null
    )
}
