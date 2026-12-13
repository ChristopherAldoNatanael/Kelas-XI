package com.christopheraldoo.petheal.util

import com.christopheraldoo.petheal.data.local.PhotoVersionStore
import com.christopheraldoo.petheal.di.AppModule

/**
 * Convert any photo value returned by the backend into a fully-qualified URL
 * that Coil (AsyncImage) can load on the device.
 *
 * Backend now stores relative paths like "pets/filename.jpg".
 * This function prepends STORAGE_URL so the full URL becomes:
 *   https://<host-backend>/storage/pets/filename.jpg
 *
 * If the value is already a full URL (starts with http), it is returned as-is.
 * If null / blank, returns null so callers can show a placeholder.
 */
fun buildPhotoUrl(photo: String?): String? {
    if (photo.isNullOrBlank()) return null
    val base = if (photo.startsWith("http://") || photo.startsWith("https://")) {
        photo
    } else {
        // Relative path stored by backend (e.g. "pets/abc.jpg")
        "${AppModule.STORAGE_URL}${photo}"
    }
    // Cache-buster: setelah foto diganti, path-nya sama tetapi versinya naik,
    // sehingga Coil mengambil gambar baru tanpa membersihkan cache global.
    return PhotoVersionStore.appendVersion(base, PhotoVersionStore.versionFor(photo))
}
