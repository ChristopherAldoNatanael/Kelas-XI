package com.christopheraldoo.petheal.util

import android.Manifest
import android.app.PendingIntent
import android.content.ContentValues
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Environment
import android.provider.MediaStore
import androidx.annotation.RequiresApi
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import com.christopheraldoo.petheal.R
import com.christopheraldoo.petheal.service.NotificationChannels
import java.io.File
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

sealed class MedicalRecordPdfResult {
    data class Saved(
        val displayName: String,
        val uri: Uri? = null,
        /** True bila notifikasi "buka / bagikan" berhasil ditampilkan. */
        val notificationShown: Boolean = false
    ) : MedicalRecordPdfResult()

    data object Opened : MedicalRecordPdfResult()
    data object Failed : MedicalRecordPdfResult()
}

/**
 * Nama berkas dibuat unik dan berurutan waktu.
 *
 * - Nama hewan membantu pemilik mengenali berkas di file manager / WhatsApp.
 * - Stempel waktu mencegah MediaStore memakai nama lama yang sudah ada, dan
 *   memastikan berkas baru tercatat sebagai berkas terbaru.
 */
internal fun medicalRecordPdfFileName(
    recordId: Int,
    petName: String?,
    now: Date = Date()
): String {
    val stamp = SimpleDateFormat("yyyyMMdd-HHmm", Locale.US).format(now)
    val petSlug = petName
        ?.replace(Regex("[^A-Za-z0-9]+"), "-")
        ?.trim('-')
        ?.take(24)
        .orEmpty()

    val subject = petSlug.ifBlank { "Rekam-$recordId" }
    return "RekamMedis-$subject-$stamp.pdf"
}

/**
 * Simpan salinan rekam medis ke Downloads/PetHeal pada Android 10+.
 *
 * Setelah tersimpan, aplikasi menampilkan notifikasi dengan aksi **Buka** dan
 * **Bagikan**. Pemilik tidak perlu mencari berkas di folder Downloads, dan
 * berkas langsung tersedia di pemilih "berkas terbaru" WhatsApp / email.
 *
 * Android 7–9 membuka PDF dari cache lewat FileProvider karena MediaStore
 * Downloads belum tersedia. Tidak ada izin storage lebar yang diminta.
 */
fun saveOrOpenMedicalRecordPdf(
    context: Context,
    bytes: ByteArray,
    recordId: Int,
    petName: String? = null
): MedicalRecordPdfResult {
    val fileName = medicalRecordPdfFileName(recordId, petName)
    val saved = saveOrOpenPdf(context, bytes, fileName)
    if (saved !is MedicalRecordPdfResult.Saved) return saved

    val notified = notifyMedicalRecordDownloaded(
        context = context,
        uri = saved.uri,
        displayName = saved.displayName,
        recordId = recordId
    )

    return saved.copy(notificationShown = notified)
}

/**
 * Simpan/buka PDF generik (mis. salinan data PDP) tanpa izin storage lebar.
 */
fun saveOrOpenPdf(
    context: Context,
    bytes: ByteArray,
    fileName: String
): MedicalRecordPdfResult {
    if (bytes.isEmpty()) return MedicalRecordPdfResult.Failed

    val name = fileName.takeIf { it.endsWith(".pdf", ignoreCase = true) } ?: "$fileName.pdf"

    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
        val uri = savePdfToDownloads(context, bytes, name)
            ?: return MedicalRecordPdfResult.Failed

        return MedicalRecordPdfResult.Saved(name, uri)
    }

    return try {
        val dir = File(context.cacheDir, "medical-records").apply { mkdirs() }
        val file = File(dir, name)
        file.writeBytes(bytes)
        val uri = FileProvider.getUriForFile(
            context,
            "${context.packageName}.fileprovider",
            file
        )
        val intent = Intent(Intent.ACTION_VIEW).apply {
            setDataAndType(uri, "application/pdf")
            addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
            addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        }
        context.startActivity(intent)
        MedicalRecordPdfResult.Opened
    } catch (_: Exception) {
        MedicalRecordPdfResult.Failed
    }
}

@RequiresApi(Build.VERSION_CODES.Q)
private fun savePdfToDownloads(
    context: Context,
    bytes: ByteArray,
    name: String
): Uri? {
    val resolver = context.contentResolver
    val values = ContentValues().apply {
        put(MediaStore.Downloads.DISPLAY_NAME, name)
        put(MediaStore.Downloads.MIME_TYPE, "application/pdf")
        put(MediaStore.Downloads.RELATIVE_PATH, "${Environment.DIRECTORY_DOWNLOADS}/PetHeal")
        put(MediaStore.Downloads.IS_PENDING, 1)
    }
    val uri = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values)
        ?: return null

    return try {
        resolver.openOutputStream(uri)?.use { it.write(bytes) }
            ?: throw IllegalStateException("Gagal membuka berkas")
        values.clear()
        values.put(MediaStore.Downloads.IS_PENDING, 0)
        resolver.update(uri, values, null, null)
        uri
    } catch (_: Exception) {
        resolver.delete(uri, null, null)
        null
    }
}

/**
 * Notifikasi lokal setelah unduhan. Bukan push: tidak butuh server dan tetap
 * muncul meskipun aplikasi ditutup setelah berkas tersimpan.
 *
 * @return true bila notifikasi benar-benar ditampilkan (izin tersedia).
 */
private fun notifyMedicalRecordDownloaded(
    context: Context,
    uri: Uri?,
    displayName: String,
    recordId: Int
): Boolean {
    if (uri == null) return false
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
        ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) !=
        PackageManager.PERMISSION_GRANTED
    ) {
        return false
    }
    if (!NotificationManagerCompat.from(context).areNotificationsEnabled()) return false

    NotificationChannels.ensureCreated(context)

    val openIntent = Intent(Intent.ACTION_VIEW).apply {
        setDataAndType(uri, "application/pdf")
        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
        addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
    }
    val shareIntent = Intent(Intent.ACTION_SEND).apply {
        type = "application/pdf"
        putExtra(Intent.EXTRA_STREAM, uri)
        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    }
    val chooser = Intent.createChooser(shareIntent, "Bagikan rekam medis")
        .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)

    val flags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
    val notificationId = 30_000 + recordId
    val openPending = PendingIntent.getActivity(context, notificationId, openIntent, flags)
    val sharePending = PendingIntent.getActivity(context, notificationId + 1, chooser, flags)

    val publicVersion = NotificationCompat.Builder(context, NotificationChannels.DOCUMENTS)
        .setSmallIcon(R.drawable.ic_notification)
        .setContentTitle("Rekam medis tersedia")
        .setContentText("Ketuk untuk membuka salinan PDF.")
        .build()

    val notification = NotificationCompat.Builder(context, NotificationChannels.DOCUMENTS)
        .setSmallIcon(R.drawable.ic_notification)
        .setContentTitle("Rekam medis siap dibuka")
        .setContentText("Tersimpan di Downloads/PetHeal · $displayName")
        .setStyle(NotificationCompat.BigTextStyle().bigText(
            "Salinan PDF tersimpan di Downloads/PetHeal. " +
                "Ketuk untuk membuka atau bagikan langsung ke WhatsApp."
        ))
        .setPriority(NotificationCompat.PRIORITY_DEFAULT)
        .setCategory(NotificationCompat.CATEGORY_STATUS)
        .setVisibility(NotificationCompat.VISIBILITY_PRIVATE)
        .setPublicVersion(publicVersion)
        .setAutoCancel(true)
        .setContentIntent(openPending)
        .addAction(android.R.drawable.ic_menu_view, "Buka", openPending)
        .addAction(android.R.drawable.ic_menu_share, "Bagikan", sharePending)
        .build()

    return try {
        NotificationManagerCompat.from(context).notify(notificationId, notification)
        true
    } catch (_: SecurityException) {
        false
    }
}

/** Ekspos hanya untuk pengujian/utility tanpa membuka file picker. */
fun medicalRecordPdfCacheUri(context: Context, recordId: Int): Uri? = try {
    val dir = File(context.cacheDir, "medical-records").apply { mkdirs() }
    val file = File(dir, "rekam-medis-$recordId.pdf")
    FileProvider.getUriForFile(context, "${context.packageName}.fileprovider", file)
} catch (_: Exception) {
    null
}

/** Nama berkas sertifikat vaksin, unik per unduhan. */
internal fun vaccinationCertificateFileName(
    petId: Int,
    petName: String?,
    now: Date = Date()
): String {
    val stamp = SimpleDateFormat("yyyyMMdd-HHmm", Locale.US).format(now)
    val slug = petName
        ?.replace(Regex("[^A-Za-z0-9]+"), "-")
        ?.trim('-')
        ?.take(24)
        .orEmpty()
        .ifBlank { "Hewan-$petId" }
    return "SertifikatVaksin-$slug-$stamp.pdf"
}

/**
 * Sertifikat vaksinasi satu klik: simpan ke Downloads/PetHeal, lalu tampilkan
 * notifikasi dengan aksi Buka dan Bagikan.
 */
fun saveVaccinationCertificate(
    context: Context,
    bytes: ByteArray,
    petId: Int,
    petName: String?
): MedicalRecordPdfResult {
    val fileName = vaccinationCertificateFileName(petId, petName)
    val saved = saveOrOpenPdf(context, bytes, fileName)
    if (saved !is MedicalRecordPdfResult.Saved) return saved

    val notified = notifyVaccinationCertificateDownloaded(
        context = context,
        uri = saved.uri,
        displayName = saved.displayName,
        petId = petId
    )
    return saved.copy(notificationShown = notified)
}

private fun notifyVaccinationCertificateDownloaded(
    context: Context,
    uri: Uri?,
    displayName: String,
    petId: Int
): Boolean {
    if (uri == null) return false
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
        ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) !=
        PackageManager.PERMISSION_GRANTED
    ) {
        return false
    }
    if (!NotificationManagerCompat.from(context).areNotificationsEnabled()) return false

    NotificationChannels.ensureCreated(context)

    val openIntent = Intent(Intent.ACTION_VIEW).apply {
        setDataAndType(uri, "application/pdf")
        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
        addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
    }
    val shareIntent = Intent(Intent.ACTION_SEND).apply {
        type = "application/pdf"
        putExtra(Intent.EXTRA_STREAM, uri)
        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    }
    val chooser = Intent.createChooser(shareIntent, "Bagikan sertifikat vaksin")
        .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)

    val flags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
    val notificationId = 40_000 + petId
    val openPending = PendingIntent.getActivity(context, notificationId, openIntent, flags)
    val sharePending = PendingIntent.getActivity(context, notificationId + 1, chooser, flags)

    val notification = NotificationCompat.Builder(context, NotificationChannels.DOCUMENTS)
        .setSmallIcon(R.drawable.ic_notification)
        .setContentTitle("Sertifikat vaksin siap dibuka")
        .setContentText("Tersimpan di Downloads/PetHeal · $displayName")
        .setStyle(NotificationCompat.BigTextStyle().bigText(
            "Sertifikat vaksinasi tersimpan di Downloads/PetHeal. " +
                "Ketuk untuk membuka atau bagikan."
        ))
        .setPriority(NotificationCompat.PRIORITY_DEFAULT)
        .setCategory(NotificationCompat.CATEGORY_STATUS)
        .setVisibility(NotificationCompat.VISIBILITY_PRIVATE)
        .setAutoCancel(true)
        .setContentIntent(openPending)
        .addAction(android.R.drawable.ic_menu_view, "Buka", openPending)
        .addAction(android.R.drawable.ic_menu_share, "Bagikan", sharePending)
        .build()

    return try {
        NotificationManagerCompat.from(context).notify(notificationId, notification)
        true
    } catch (_: SecurityException) {
        false
    }
}
