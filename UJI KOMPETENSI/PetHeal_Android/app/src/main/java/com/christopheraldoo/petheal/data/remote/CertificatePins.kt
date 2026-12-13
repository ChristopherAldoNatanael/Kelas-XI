package com.christopheraldoo.petheal.data.remote

import okhttp3.CertificatePinner

/**
 * Certificate pinning opsional untuk host API.
 *
 * **Kenapa opsional dan kosong secara default.** Backend PetHeal di-deploy di
 * belakang tunnel HTTPS (ngrok) dan/atau domain klinik yang dapat berubah.
 * Pinning yang salah akan mengunci SEMUA pengguna keluar (aplikasi tidak bisa
 * menghubungi server sama sekali) dan hanya bisa diperbaiki lewat rilis baru —
 * itulah alasan pinning tidak diaktifkan tanpa strategi rotasi.
 *
 * Cara mengaktifkan (hanya setelah domain stabil):
 *  1. Ambil dua pin SHA-256 dari rantai sertifikat: sertifikat aktif **dan**
 *     CA penerbitnya (backup pin). Contoh:
 *     `openssl s_client -connect api.contoh.id:443 | openssl x509 -pubkey -noout | openssl pkey -pubin -outform der | openssl dgst -sha256 -binary | openssl enc -base64`
 *  2. Isi `CERTIFICATE_PINS` di `local.properties`:
 *     `CERTIFICATE_PINS=sha256/AAA...=,sha256/BBB...=`
 *     dan `CERTIFICATE_PIN_HOST=api.contoh.id`
 *  3. Uji rilis pada perangkat dengan jaringan nyata SEBELUM dibagikan.
 *  4. Ganti pin minimal 60 hari sebelum sertifikat diperbarui, rilis lebih
 *     dulu dengan pin lama+baru, baru perbarui sertifikat.
 *
 * Bila daftar pin kosong, tidak ada pinning (perilaku default).
 */
object CertificatePins {

    /**
     * Baris pin menjadi daftar `sha256/...` yang valid.
     *
     * Toleran terhadap spasi, baris baru, dan pemisah koma; entri yang tidak
     * diawali `sha256/` dibuang karena OkHttp akan melempar saat dibuat.
     */
    fun parse(raw: String?): List<String> {
        if (raw.isNullOrBlank()) return emptyList()
        return raw.split(',', '\n', ';')
            .map { it.trim() }
            .filter { it.startsWith("sha256/") && it.length > "sha256/".length }
            .distinct()
    }

    /**
     * Bangun pinner untuk [host]. Mengembalikan null bila tidak ada pin valid
     * atau host kosong.
     *
     * Host kosong berarti "jangan pin apa pun": salah menebak host berarti
     * tidak ada perlindungan sama sekali, lebih buruk daripada tidak pinning
     * karena memberi rasa aman palsu.
     */
    fun buildPinner(host: String?, rawPins: String?): CertificatePinner? {
        val normalizedHost = host?.trim()?.lowercase()?.takeIf { it.isNotEmpty() } ?: return null
        val pins = parse(rawPins)
        if (pins.isEmpty()) return null
        return CertificatePinner.Builder().apply {
            pins.forEach { add(normalizedHost, it) }
        }.build()
    }
}
