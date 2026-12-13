package com.christopheraldoo.petheal.data.local

import android.content.Context
import android.util.Log

/**
 * Versi lokal per-path foto, dipakai untuk mengalahkan cache gambar.
 *
 * Masalah yang diselesaikan (KNOWN_ISSUES #4): backend menyimpan foto pada path
 * yang sama setiap kali pengguna mengganti foto (`pets/milo.jpg`), sementara
 * Coil di konfigurasi proyek memakai `respectCacheHeaders(false)`. Tanpa
 * cache-buster, gambar lama tetap tampil sampai cache disk dibersihkan —
 * pengguna melihat "foto tidak berubah".
 *
 * Solusi: setelah unggah sukses, [bump] mencatat versi (epoch millis) untuk
 * path tersebut. [buildPhotoUrl] menambahkan `?v=<versi>` sehingga Coil
 * memakai entri cache baru. Hanya entri URL itu yang berubah — cache gambar
 * lain tidak dibersihkan.
 *
 * Catatan keamanan: nilai versi hanya token waktu, bukan rahasia, dan
 * pencocokan dilakukan per-path (bukan per-akun). Cache gambar tetap dihapus
 * seluruhnya saat logout lewat [AccountDataJanitor].
 */
object PhotoVersionStore {

    private const val TAG = "PhotoVersionStore"
    private const val PREFS = "petheal_photo_versions"

    /** Batas jumlah entri; versi lama dibuang bila melewati batas. */
    private const val MAX_ENTRIES = 200

    @Volatile
    private var prefs: android.content.SharedPreferences? = null

    private val cache = LinkedHashMap<String, String>(32, 0.75f, true)

    /** Dipanggil sekali dari `PetHealApplication`. Aman dipanggil berkali-kali. */
    fun init(context: Context) {
        if (prefs != null) return
        synchronized(this) {
            if (prefs != null) return
            val loaded = context.applicationContext
                .getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            loaded.all.forEach { (key, value) -> (value as? String)?.let { cache[key] = it } }
            prefs = loaded
        }
    }

    /** Versi terakhir yang tercatat untuk [photo], atau null bila belum pernah diganti. */
    fun versionFor(photo: String?): String? {
        val key = normalize(photo) ?: return null
        return synchronized(this) { cache[key] }
    }

    /** Catat bahwa [photo] baru saja diunggah/diganti. */
    fun bump(photo: String?, nowMillis: Long = System.currentTimeMillis()) {
        val key = normalize(photo) ?: return
        val version = nowMillis.toString()
        synchronized(this) {
            cache[key] = version
            val editor = prefs?.edit() ?: return
            editor.putString(key, version)
            if (cache.size > MAX_ENTRIES) {
                val oldest = cache.keys.firstOrNull()
                if (oldest != null && oldest != key) {
                    cache.remove(oldest)
                    editor.remove(oldest)
                }
            }
            editor.apply()
        }
        Log.d(TAG, "versi foto diperbarui untuk $key")
    }

    /** Buang catatan versi (dipakai saat logout agar tidak menumpuk). */
    fun clear() {
        synchronized(this) {
            cache.clear()
            prefs?.edit()?.clear()?.apply()
        }
    }

    /**
     * Key stabil: buang skema/host/query sehingga path relatif ("pets/a.jpg")
     * dan URL penuh ("https://host/storage/pets/a.jpg") menunjuk entri yang sama.
     */
    internal fun normalize(photo: String?): String? {
        val raw = photo?.trim()?.takeIf { it.isNotEmpty() } ?: return null
        val withoutQuery = raw.substringBefore('?').substringBefore('#')
        val marker = "/storage/"
        val idx = withoutQuery.indexOf(marker)
        return if (idx >= 0) withoutQuery.substring(idx + marker.length) else withoutQuery
    }

    /**
     * Tambahkan versi ke URL sebagai query param. Murni: mudah diuji tanpa
     * Android. URL yang sudah punya query tetap ditangani.
     */
    internal fun appendVersion(url: String?, version: String?): String? {
        if (url.isNullOrBlank()) return url
        if (version.isNullOrBlank()) return url
        if (url.contains("v=$version")) return url
        val separator = if (url.contains('?')) '&' else '?'
        return "$url${separator}v=$version"
    }
}
