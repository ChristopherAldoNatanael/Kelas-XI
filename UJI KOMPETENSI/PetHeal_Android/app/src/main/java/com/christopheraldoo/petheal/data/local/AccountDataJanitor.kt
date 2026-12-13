package com.christopheraldoo.petheal.data.local

import android.content.Context
import com.christopheraldoo.petheal.ui.security.MedicalRecordAccessSession
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.File
import javax.inject.Inject
import javax.inject.Singleton

/**
 * Menghapus SELURUH data milik akun yang sedang berakhir sesinya.
 *
 * **Masalah yang diselesaikan (audit SEC-02).** Sebelumnya pembersihan data
 * akun hanya terjadi saat pengguna menekan "Keluar". Ketika sesi berakhir
 * karena backend menjawab 401, `NetworkInterceptor` hanya menghapus preferensi
 * sesi. Akibatnya snapshot offline (`pets`, `bookings_upcoming`,
 * `medical_records`), cache HTTP API, dan cache gambar tetap tersimpan. Pada
 * perangkat yang dipakai bergantian, akun berikutnya yang membuka aplikasi
 * tanpa jaringan bisa melihat data hewan dan rekam medis akun sebelumnya.
 *
 * Kelas ini adalah satu-satunya tempat pembersihan tersebut, sehingga jalur
 * "keluar" dan jalur "sesi kedaluwarsa" tidak bisa lagi berbeda perilaku.
 *
 * Catatan: kelas ini sengaja HANYA bergantung pada Context, PreferencesManager,
 * dan OfflineCache. Bergantung pada repository jaringan akan membentuk siklus
 * DI (repository -> ApiService -> OkHttp -> NetworkInterceptor -> janitor).
 * Cache di memori milik repository dibersihkan oleh pemanggil
 * (lihat `AuthRepository` dan `NavigationViewModel`).
 */
@Singleton
class AccountDataJanitor @Inject constructor(
    @ApplicationContext private val context: Context,
    private val preferencesManager: PreferencesManager,
    private val offlineCache: OfflineCache
) {

    /**
     * Hapus semua data yang terikat pada akun: sesi, snapshot offline, cache
     * HTTP API, cache gambar, dan berkas ekspor sementara.
     *
     * Aman dipanggil berulang (idempoten).
     */
    suspend fun clearAccountScopedData() = withContext(Dispatchers.IO) {
        // Sesi "rekam medis terbuka" hanya hidup di memori proses. Tanpa
        // penutupan di sini, akun berikutnya pada perangkat yang sama akan
        // mewarisi status terbuka dari akun sebelumnya. Objek ini murni flag
        // (tanpa Context/DI), jadi tidak membentuk siklus dependensi.
        MedicalRecordAccessSession.lock()

        deleteDirectories()
        deleteTemporaryExports()
        offlineCache.clear()
        // Versi foto milik akun sebelumnya tidak boleh dipakai akun berikutnya
        // (path antar akun bisa sama, mis. "profile/avatar.jpg").
        PhotoVersionStore.clear()
        // Catatan dokumen yang pernah diekspor hanya metadata: berkas fisiknya
        // milik pengguna dan TIDAK dihapus otomatis (bisa berisi bukti medis
        // yang masih dibutuhkan). Yang wajib adalah akun berikutnya tidak
        // melihat daftar dokumen akun sebelumnya — lihat ExportLedger.
        ExportLedger.clear(context)
        // Sesi dihapus paling akhir supaya proses di atas tidak bergantung
        // pada token yang masih ada.
        preferencesManager.clearSession()
    }

    /**
     * Hanya berkas di disk (cache HTTP, cache gambar, berkas ekspor sementara).
     * Dipisah dari [clearAccountScopedData] agar dapat diuji instrumentasi
     * tanpa menyentuh sesi pengguna yang sedang aktif di perangkat uji.
     */
    suspend fun clearDiskCaches() = withContext(Dispatchers.IO) {
        deleteDirectories()
        deleteTemporaryExports()
    }

    /** Direktori cache yang isinya milik akun (respons API & gambar). */
    private fun deleteDirectories() {
        CACHE_DIRECTORIES.forEach { name ->
            runCatching { File(context.cacheDir, name).deleteRecursively() }
        }
    }

    /**
     * Berkas sementara yang bisa memuat data pribadi: foto terkompresi
     * (sebelum upload), kartu jadwal, bukti pembayaran, dan foto kamera
     * yang tersimpan di `getExternalFilesDir("Pictures")`.
     */
    private fun deleteTemporaryExports() {
        runCatching {
            context.cacheDir.listFiles()?.forEach { file ->
                if (file.name.startsWith("compressed_") || file.name.startsWith("petheal-")) {
                    file.delete()
                }
            }
        }
        runCatching {
            context.getExternalFilesDir("Pictures")?.listFiles()?.forEach { it.delete() }
        }
    }

    private companion object {
        val CACHE_DIRECTORIES = listOf(
            "http_responses",   // cache HTTP OkHttp (respons API)
            "image_http_cache", // cache HTTP yang dipakai Coil
            "coil_image_cache", // cache gambar terdekode di disk
            "bookings",         // kartu jadwal yang dibagikan
            "receipts"          // bukti pembayaran PNG/PDF
        )
    }
}
