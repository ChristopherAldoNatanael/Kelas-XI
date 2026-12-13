package com.christopheraldoo.petheal.data.local

import android.content.Context
import android.net.Uri
import android.util.Log
import org.json.JSONArray
import org.json.JSONObject

/**
 * Daftar berkas yang PERNAH diekspor aplikasi ke penyimpanan bersama
 * (Pictures/PetHeal, Downloads/PetHeal).
 *
 * Latar belakang (KNOWN_ISSUES #6): dokumen rekam medis dan bukti pembayaran
 * yang disimpan ke MediaStore adalah milik pengguna, jadi aplikasi TIDAK boleh
 * menghapusnya diam-diam saat logout. Tetapi pengguna juga harus bisa
 * menghapusnya dengan sadar — terutama di perangkat yang dipakai bergantian.
 *
 * Ledger ini hanya menyimpan metadata (URI + nama + waktu). Berkas fisik tetap
 * di penyimpanan pengguna sampai pengguna memilih "Hapus dokumen yang pernah
 * diekspor" di Privasi & Keamanan.
 *
 * Catatan keamanan:
 *  - Ledger dikosongkan saat logout ([clear]) supaya akun berikutnya tidak
 *    melihat daftar dokumen akun sebelumnya.
 *  - Penghapusan hanya menyentuh URI yang tercatat di sini (dibuat aplikasi
 *    sendiri), bukan berkas lain di folder yang sama.
 */
object ExportLedger {

    private const val TAG = "ExportLedger"
    private const val PREFS = "petheal_export_ledger"
    private const val KEY_ENTRIES = "entries"

    /** Batas entri agar preferensi tidak tumbuh tanpa batas. */
    private const val MAX_ENTRIES = 100

    data class Entry(
        val uri: String,
        val displayName: String,
        val kind: String,
        val exportedAt: Long
    )

    private fun prefs(context: Context) =
        context.applicationContext.getSharedPreferences(PREFS, Context.MODE_PRIVATE)

    @Synchronized
    fun record(context: Context, uri: Uri?, displayName: String, kind: String) {
        if (uri == null) return
        val entries = all(context).toMutableList()
        entries.removeAll { it.uri == uri.toString() }
        entries.add(0, Entry(uri.toString(), displayName, kind, System.currentTimeMillis()))
        while (entries.size > MAX_ENTRIES) entries.removeAt(entries.size - 1)
        write(context, entries)
    }

    @Synchronized
    fun all(context: Context): List<Entry> {
        val raw = prefs(context).getString(KEY_ENTRIES, null) ?: return emptyList()
        return runCatching {
            val array = JSONArray(raw)
            (0 until array.length()).mapNotNull { index ->
                val obj = array.optJSONObject(index) ?: return@mapNotNull null
                val uri = obj.optString("uri").takeIf { it.isNotBlank() } ?: return@mapNotNull null
                Entry(
                    uri = uri,
                    displayName = obj.optString("name"),
                    kind = obj.optString("kind"),
                    exportedAt = obj.optLong("at")
                )
            }
        }.getOrElse {
            Log.w(TAG, "ledger rusak, diabaikan", it)
            emptyList()
        }
    }

    /**
     * Hapus berkas yang tercatat DAN masih dapat dihapus aplikasi.
     *
     * @return jumlah berkas yang benar-benar terhapus.
     */
    @Synchronized
    fun deleteAll(context: Context): Int {
        val resolver = context.contentResolver
        var deleted = 0
        all(context).forEach { entry ->
            val uri = runCatching { Uri.parse(entry.uri) }.getOrNull() ?: return@forEach
            val removed = runCatching { resolver.delete(uri, null, null) }.getOrDefault(0)
            if (removed > 0) deleted++
        }
        write(context, emptyList())
        Log.d(TAG, "hapus ekspor: $deleted berkas")
        return deleted
    }

    /** Lupakan catatan tanpa menghapus berkas (dipakai saat logout). */
    @Synchronized
    fun clear(context: Context) = write(context, emptyList())

    private fun write(context: Context, entries: List<Entry>) {
        val array = JSONArray()
        entries.forEach { entry ->
            array.put(
                JSONObject().apply {
                    put("uri", entry.uri)
                    put("name", entry.displayName)
                    put("kind", entry.kind)
                    put("at", entry.exportedAt)
                }
            )
        }
        prefs(context).edit().putString(KEY_ENTRIES, array.toString()).apply()
    }
}
