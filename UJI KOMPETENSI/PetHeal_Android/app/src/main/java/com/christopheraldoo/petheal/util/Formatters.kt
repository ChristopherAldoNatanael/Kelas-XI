package com.christopheraldoo.petheal.util

import java.util.Locale

import java.time.LocalDate
import java.time.LocalDateTime
import java.time.format.DateTimeFormatter

/**
 * Helper tampilan bersama.
 *
 * Dulu setiap layar menulis versinya sendiri sehingga nilai yang sama tampil
 * berbeda (mis. Home memotong "Rp 12.345.678+" sementara Rekam Medis menulis
 * "Rp 12,3 jt"). Semua layar WAJIB memakai helper di sini.
 */

/** Label jumlah ulasan: "1 ulasan" / "3 ulasan". */
fun reviewCountLabel(total: Int): String =
    if (total == 1) "1 ulasan" else "$total ulasan"

/** Rating satu desimal, mis. 4.8 */
fun formatAvgRating(avg: Double): String = String.format(Locale.US, "%.1f", avg)

/** Uang penuh: "Rp 1.234.567" */
fun formatRupiah(value: Double): String =
    "Rp " + String.format(Locale.US, "%,.0f", value).replace(',', '.')

/**
 * Uang ringkas untuk kartu metrik: nilai pendek tetap penuh ("Rp 1.234.567"),
 * nilai panjang diringkas ("Rp 1,2 jt" / "Rp 1,5 M") supaya tidak terpotong
 * di tengah angka.
 */
fun formatRupiahCompact(value: Double): String {
    val plain = String.format(Locale.US, "%,.0f", value).replace(',', '.')
    if (plain.length <= 10) return "Rp $plain"
    return when {
        value >= 1_000_000_000 -> "Rp ${String.format(Locale.US, "%.1f", value / 1_000_000_000)} M"
        value >= 1_000_000 -> "Rp ${String.format(Locale.US, "%.1f", value / 1_000_000)} jt"
        else -> "Rp $plain"
    }
}

/**
 * Tanggal/waktu ISO dari backend → pola tampilan. Input null atau rusak tidak
 * pernah melempar exception: jatuh ke "-" atau potongan tanggalnya.
 */
fun formatDateSafe(value: String?, pattern: String): String {
    if (value.isNullOrBlank()) return "-"
    return try {
        LocalDateTime.parse(value.replace(" ", "T").take(19))
            .format(DateTimeFormatter.ofPattern(pattern))
    } catch (_: Exception) {
        try {
            LocalDate.parse(value.take(10)).format(DateTimeFormatter.ofPattern(pattern))
        } catch (_: Exception) {
            value.take(10)
        }
    }
}

/**
 * Waktu relatif untuk aktivitas keamanan: "baru saja", "5 menit lalu",
 * "2 jam lalu", "3 hari lalu", lalu tanggal untuk yang lebih lama.
 *
 * Menerima ISO-8601 dari server (dengan zona waktu) maupun datetime lokal
 * (format lama tanpa zona). Nilai rusak/kosong tidak pernah melempar exception.
 */
fun formatRelativeTime(
    value: String?,
    now: java.time.LocalDateTime = java.time.LocalDateTime.now()
): String {
    if (value.isNullOrBlank()) return "-"

    val moment: java.time.LocalDateTime? = try {
        java.time.OffsetDateTime.parse(value)
            .atZoneSameInstant(java.time.ZoneId.systemDefault())
            .toLocalDateTime()
    } catch (_: Exception) {
        try {
            java.time.LocalDateTime.parse(value.replace(" ", "T").take(19))
        } catch (_: Exception) {
            null
        }
    }

    // Nilai yang tidak bisa dibaca lebih baik ditampilkan sebagai "-" daripada
    // potongan teks acak di riwayat keamanan.
    if (moment == null) return "-"

    val minutes = java.time.Duration.between(moment, now).toMinutes()

    return when {
        minutes < 1L -> "baru saja"
        minutes < 60L -> "$minutes menit lalu"
        minutes < 24L * 60L -> "${minutes / 60} jam lalu"
        minutes < 7L * 24L * 60L -> "${minutes / (24 * 60)} hari lalu"
        else -> formatDateSafe(value, "d MMM yyyy")
    }
}
