package com.christopheraldoo.petheal.data.local

import android.content.Context
import com.google.gson.Gson
import com.google.gson.JsonSyntaxException
import dagger.hilt.android.qualifiers.ApplicationContext
import java.io.File
import java.lang.reflect.Type
import javax.inject.Inject
import javax.inject.Singleton

/**
 * Data yang dibaca dari cache lokal (bukan dari server).
 *
 * `savedAt` dipakai UI untuk menulis "terakhir diperbarui …", supaya pengguna
 * tahu data mungkin sudah tidak segar — bukan diam-diam menampilkan data lama
 * seolah-olah baru.
 */
data class CachedEntry<T>(val value: T, val savedAt: Long)

/**
 * Penyimpanan berkas JSON sederhana untuk layar baca-saja.
 *
 * Kenapa bukan Room:
 * - Kebutuhan offline PetHeal hanya "tampilkan snapshot terakhir" untuk daftar
 *   hewan, booking terdekat, dan rekam medis ringkas — bukan query relasional.
 * - Satu berkas per layar membuat migrasi skema tidak diperlukan: bila bentuk
 *   JSON berubah, entri lama otomatis dianggap tidak valid lalu dibuang.
 * - Room tetap pilihan bila nanti butuh filter/pencarian offline.
 *
 * Ditulis atomik (tulis .tmp lalu rename) supaya cache tidak pernah setengah
 * jadi bila proses mati di tengah penulisan.
 */
class OfflineFileStore(
    private val dir: File,
    private val clock: () -> Long = System::currentTimeMillis
) {
    /** Bentuk berkas di disk: waktu simpan + payload JSON apa adanya. */
    private data class Envelope(val savedAt: Long, val body: String)

    private val gson = Gson()

    fun put(key: String, json: String) {
        if (!dir.exists() && !dir.mkdirs()) return

        val payload = gson.toJson(Envelope(savedAt = clock(), body = json))

        val target = fileFor(key)
        val temporary = File(dir, target.name + ".tmp")

        runCatching {
            temporary.writeText(payload)
            if (!temporary.renameTo(target)) {
                target.writeText(payload)
                temporary.delete()
            }
        }.onFailure {
            temporary.delete()
        }
    }

    /** @return pasangan (json, waktu simpan) atau null bila tidak ada/rusak. */
    fun read(key: String): Pair<String, Long>? {
        val file = fileFor(key)
        if (!file.isFile) return null

        return runCatching {
            val envelope = gson.fromJson(file.readText(), Envelope::class.java) ?: return null
            if (envelope.body.isBlank() || envelope.savedAt <= 0L) null else envelope.body to envelope.savedAt
        }.getOrNull()
    }

    fun forget(key: String) {
        fileFor(key).delete()
    }

    fun clear() {
        dir.listFiles()?.forEach { it.delete() }
    }

    private fun fileFor(key: String): File {
        val safe = key.replace(Regex("[^a-zA-Z0-9_-]"), "_").take(80)
        return File(dir, "$safe.json")
    }
}

/**
 * Cache offline tingkat aplikasi (satu instance per proses).
 *
 * Dipakai repository saat permintaan jaringan gagal: data terakhir yang
 * berhasil dimuat dikembalikan dengan penanda `fromCache` supaya UI bisa
 * memberi tahu pengguna.
 */
@Singleton
class OfflineCache @Inject constructor(
    @ApplicationContext context: Context
) {
    private val store = OfflineFileStore(File(context.filesDir, "offline-cache"))
    private val gson = Gson()

    fun <T> save(key: String, value: T) {
        runCatching { store.put(key, gson.toJson(value)) }
    }

    fun <T> load(key: String, type: Type): CachedEntry<T>? {
        val (json, savedAt) = store.read(key) ?: return null

        return try {
            val value = gson.fromJson<T>(json, type) ?: return null
            CachedEntry(value, savedAt)
        } catch (e: JsonSyntaxException) {
            // Bentuk data berubah (versi lama) — buang agar tidak dipakai lagi.
            store.forget(key)
            null
        }
    }

    fun savedAt(key: String): Long? = store.read(key)?.second

    fun forget(key: String) = store.forget(key)

    /** Dipanggil saat logout supaya data klinik sebelumnya tidak terbaca akun lain. */
    fun clear() = store.clear()

    companion object {
        const val KEY_PETS = "pets"
        const val KEY_UPCOMING_BOOKINGS = "bookings_upcoming"
        const val KEY_MEDICAL_RECORDS = "medical_records"
    }
}
